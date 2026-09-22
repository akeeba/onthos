<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Enable, disable, protect, unprotect, lock and unlock do what they say, and say what they did.
 *
 * Every test puts the fixtures' flags back the way it found them.
 */
class StatusTogglesTest extends AbstractE2ETestCase
{
	private const TOUCHED = ['e2etoggle', 'e2ejuninstall'];

	/**
	 * @var array<int, array>
	 */
	private array $saved = [];

	protected function setUp(): void
	{
		parent::setUp();

		foreach (self::TOUCHED as $element)
		{
			$id               = $this->fixtureId($element);
			$this->saved[$id] = $this->extensionRow($id);
		}
	}

	protected function tearDown(): void
	{
		foreach ($this->saved as $id => $row)
		{
			$this->db()->query(
				'UPDATE `#__extensions` SET `enabled` = :enabled, `protected` = :protected, `locked` = :locked WHERE `extension_id` = :id',
				['enabled' => $row['enabled'], 'protected' => $row['protected'], 'locked' => $row['locked'], 'id' => $id]
			);
		}

		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: int, 3: int, 4: string}>
	 */
	public static function provideToggles(): array
	{
		return [
			'enable'    => ['items.publish', 'enabled', 0, 1, 'COM_ONTHOS_ITEM_LBL_ENABLED_SET_N'],
			'disable'   => ['items.unpublish', 'enabled', 1, 0, 'COM_ONTHOS_ITEM_LBL_ENABLED_UNSET_N'],
			'protect'   => ['items.protect', 'protected', 0, 1, 'COM_ONTHOS_ITEM_LBL_PROTECTED_SET_N'],
			'unprotect' => ['items.unprotect', 'protected', 1, 0, 'COM_ONTHOS_ITEM_LBL_PROTECTED_UNSET_N'],
			'lock'      => ['items.lock', 'locked', 0, 1, 'COM_ONTHOS_ITEM_LBL_LOCKED_SET_N'],
			'unlock'    => ['items.unlock', 'locked', 1, 0, 'COM_ONTHOS_ITEM_LBL_LOCKED_UNSET_N'],
		];
	}

	#[DataProvider('provideToggles')]
	public function testTheTaskSetsTheFlagOnOneExtension(string $task, string $field, int $from, int $to, string $messageKey): void
	{
		$id = $this->fixtureId('e2etoggle');
		$this->setField($id, $field, $from);

		$landing = $this->runListTask($this->superUser(), $task, [$id]);

		$this->assertSame($to, (int) $this->extensionRow($id)[$field]);
		$this->assertContains($this->languageString($messageKey . '_1'), $this->allSystemMessages($landing));
		$this->assertNoNewOnthosPhpErrors();
	}

	#[DataProvider('provideToggles')]
	public function testTheTaskSetsTheFlagOnSeveralExtensionsAtOnce(string $task, string $field, int $from, int $to, string $messageKey): void
	{
		$ids = array_map($this->fixtureId(...), self::TOUCHED);

		foreach ($ids as $id)
		{
			$this->setField($id, $field, $from);
		}

		$landing = $this->runListTask($this->superUser(), $task, $ids);

		foreach ($ids as $id)
		{
			$this->assertSame($to, (int) $this->extensionRow($id)[$field]);
		}

		$this->assertContains(sprintf($this->languageString($messageKey), 2), $this->allSystemMessages($landing));
	}

	/**
	 * The ids come from the request; one that is not an extension must be reported, not ignored.
	 */
	public function testAnIdThatIsNotAnExtensionIsReportedAsAnError(): void
	{
		$landing = $this->runListTask($this->superUser(), 'items.publish', [999999]);

		$this->assertContains($this->languageString('COM_ONTHOS_ITEM_ERR_INVALID_ID'), $this->systemMessages($landing)['danger'] ?? []);
	}

	private function setField(int $id, string $field, int $value): void
	{
		$this->db()->query("UPDATE `#__extensions` SET `$field` = :value WHERE `extension_id` = :id", ['value' => $value, 'id' => $id]);
	}
}
