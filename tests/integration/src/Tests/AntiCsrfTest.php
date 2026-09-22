<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;
use Akeeba\Onthos\IntegrationTest\Engine\Response;
use Akeeba\Onthos\IntegrationTest\Engine\Surfer;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every state-changing task needs a valid anti-CSRF token in the POST body — even for a Super User.
 *
 * The actor here IS allowed to do all of this; only the token is wrong. A forged request riding a
 * Super User's session could otherwise force-uninstall anything on the site. Each refusal asserts the
 * extension is unchanged, and testTheSameRequestWithAValidTokenWorks proves the requests are ones the
 * site would otherwise have honoured.
 */
class AntiCsrfTest extends AbstractE2ETestCase
{
	private ?array $toggleRow = null;

	protected function setUp(): void
	{
		parent::setUp();

		static::$fixtures->provisionIfConsumed();
	}

	protected function tearDown(): void
	{
		if ($this->toggleRow !== null)
		{
			$this->db()->query(
				'UPDATE `#__extensions` SET `enabled` = :enabled WHERE `extension_id` = :id',
				['enabled' => $this->toggleRow['enabled'], 'id' => $this->toggleRow['extension_id']]
			);
		}

		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: array}>
	 */
	public static function provideTasks(): array
	{
		return [
			'enable'           => ['items.publish', 'e2etoggle', []],
			'forced uninstall' => ['items.forced', 'e2eleftover', []],
			'uninstall'        => ['items.juninstall', 'e2ejuninstall', []],
			'fix: adopt'       => ['item.fix', 'e2echild', ['issue' => 'orphaned', 'action' => 'adopt']],
			'rebuild menu'     => ['items.menuRebuild', 'com_e2ecomp', []],
		];
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: array, 3: string}>
	 */
	public static function provideTasksAndTokenProblems(): array
	{
		$cases = [];

		foreach (self::provideTasks() as $name => $case)
		{
			foreach (['no token', 'forged token', 'token in the URL of a GET'] as $problem)
			{
				$cases["$name, $problem"] = array_merge($case, [$problem]);
			}
		}

		return $cases;
	}

	#[DataProvider('provideTasksAndTokenProblems')]
	public function testTheTaskIsRefusedWithoutAValidPostedToken(string $task, string $element, array $extra, string $problem): void
	{
		$id     = $this->fixtureId($element);
		$before = $this->extensionRow($id);

		$this->assertNotNull($before, "Fixture $element is already gone; this case would prove nothing.");
		$surfer = $this->superUser();
		$data   = $this->formData($task, $id, $extra);

		$response = match ($problem)
		{
			'no token'                  => $this->postTask($surfer, $task, $data, false),
			'forged token'              => $this->postTask($surfer, $task, $data, $surfer->corruptToken($this->tokenFor($surfer))),
			'token in the URL of a GET' => $this->getWithToken($surfer, $task, $data),
		};

		$after = $this->extensionRow($id);

		if ($after !== $before)
		{
			// The request got through. Say so, and make sure the next case gets its fixture back.
			$this->consumesFixtures();
		}

		$this->assertRefused($surfer, $response);
		$this->assertSame($before, $after, "$task changed the extension with $problem.");
	}

	/**
	 * The positive control: the very same request, with the token a browser would send.
	 */
	public function testTheSameRequestWithAValidTokenWorks(): void
	{
		$id              = $this->fixtureId('e2etoggle');
		$this->toggleRow = $this->extensionRow($id);
		$surfer          = $this->superUser();

		$this->db()->query('UPDATE `#__extensions` SET `enabled` = 0 WHERE `extension_id` = :id', ['id' => $id]);

		$landing = $this->runListTask($surfer, 'items.publish', [$id]);

		$this->assertSame(1, (int) $this->extensionRow($id)['enabled']);
		$this->assertContains($this->languageString('COM_ONTHOS_ITEM_LBL_ENABLED_SET_N_1'), $this->allSystemMessages($landing));
	}

	private function formData(string $task, int $id, array $extra): array
	{
		return $task === 'item.fix' ? array_merge(['id' => $id], $extra) : ['cid' => [$id]];
	}

	/**
	 * A GET link carrying a perfectly valid token: what a forged <img src> would send. The controllers
	 * check the token with checkToken('post'), so it must not count.
	 */
	private function getWithToken(Surfer $surfer, string $task, array $data): Response
	{
		$token = $this->tokenFor($surfer);

		return $surfer->get(
			'administrator/index.php?' . http_build_query(array_merge(['option' => 'com_onthos', 'task' => $task, $token => 1], $data))
		);
	}
}
