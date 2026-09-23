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
 * Only a Super User may use Onthos — at all.
 *
 * Onthos can force-uninstall anything, core Joomla included, so its Dispatcher refuses everyone who is
 * not a Super User, whatever the component's own permissions say. The `manager` fixture holds every
 * permission there is on com_onthos, including core.admin, and must still be refused everything: the
 * pages and every task, even with a perfectly valid anti-CSRF token. Each refused task also asserts
 * that nothing changed.
 *
 * The positive control is the Super User doing the same things, here and in StatusTogglesTest,
 * UninstallTest and FixActionsTest.
 */
class AccessControlTest extends AbstractE2ETestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		static::$fixtures->provisionIfConsumed();
	}

	public function testASuperUserCanOpenTheExtensionsList(): void
	{
		$response = $this->superUser()->get($this->adminUrl());

		$this->assertStatus(200, $response);
		$this->assertNotEmpty($this->listedIds($response), 'The Super User got a list with no extensions in it.');
		$this->assertNoNewOnthosPhpErrors();
	}

	public function testASuperUserCanOpenAnExtensionsPage(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2etoggle')));

		$this->assertStatus(200, $response);
		$this->assertBodyContains('e2etoggle', $response);
	}

	public function testAVisitorWhoIsNotLoggedInGetsTheLoginFormNotTheList(): void
	{
		$response = $this->guest()->get($this->adminUrl());

		$this->assertBodyContains('name="passwd"', $response);
		$this->assertSame([], $this->listedIds($response));
	}

	public function testTheManagerCannotOpenTheExtensionsList(): void
	{
		$surfer   = $this->manager();
		$response = $surfer->get($this->adminUrl());

		$this->assertRefused($surfer, $response);
		$this->assertSame([], $this->listedIds($response), 'The list rendered for a non-Super User.');
	}

	public function testTheManagerCannotOpenAnExtensionsPage(): void
	{
		$surfer   = $this->manager();
		$response = $surfer->get($this->itemUrl($this->fixtureId('e2etoggle')));

		$this->assertRefused($surfer, $response);
		$this->assertBodyNotContains('e2etoggle', $response);
	}

	/**
	 * A permission refusal is not a server error. Reporting it as a 500 puts every non-Super User who
	 * clicks the menu item into the error logs and the monitoring alerts, and buries the real 500s among
	 * them. Security audit finding L15; known issue #18.
	 */
	public function testAPermissionRefusalIsA403AndNotA500(): void
	{
		$this->assertSame(403, $this->manager()->get($this->adminUrl())->code);
		$this->assertSame(403, $this->manager()->get($this->itemUrl($this->fixtureId('e2etoggle')))->code);
	}

	/**
	 * Each task, what it would change, and how to read that back.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array, 3: string}>
	 */
	public static function provideTasks(): array
	{
		return [
			'enable'                 => ['items.publish', 'e2etoggle', [], 'enabled'],
			'protect'                => ['items.protect', 'e2etoggle', [], 'protected'],
			'lock'                   => ['items.lock', 'e2etoggle', [], 'locked'],
			'unprotect'              => ['items.unprotect', 'e2eprotected', [], 'protected'],
			'standard uninstall'     => ['items.juninstall', 'e2ejuninstall', [], 'row'],
			'unprotect & uninstall'  => ['items.uninstall', 'e2eprotected', [], 'row'],
			'remove script & uninst' => ['items.noscript', 'e2enoscript', [], 'row'],
			'forced uninstall'       => ['items.forced', 'e2eleftover', [], 'row'],
			'rebuild menu'           => ['items.menuRebuild', 'com_e2ecomp', [], 'row'],
			'fix: adopt'             => ['item.fix', 'e2echild', ['issue' => 'orphaned', 'action' => 'adopt'], 'package_id'],
		];
	}

	#[DataProvider('provideTasks')]
	public function testTheManagerIsRefusedEveryTaskEvenWithAValidToken(string $task, string $element, array $extra, string $field): void
	{
		$id     = $this->fixtureId($element);
		$before = $this->extensionRow($id);

		$this->assertNotNull($before, "Fixture $element is already gone; this case would prove nothing.");
		$surfer = $this->manager();

		$data = $task === 'item.fix' ? array_merge(['id' => $id], $extra) : ['cid' => [$id]];

		$response = $this->postTask($surfer, $task, $data);

		$after = $this->extensionRow($id);

		if ($after !== $before)
		{
			// The request got through. Say so, and make sure the next case gets its fixture back.
			$this->consumesFixtures();
		}

		$this->assertRefused($surfer, $response);
		$this->assertSame($before, $after, "The manager's $task changed the extension's row.");
		$this->assertDirectoryExistsWhenItDid($element);
	}

	/**
	 * The Dispatcher refuses before it checks the version limits, so a refused user learns nothing
	 * about the server, and refuses before any controller runs, so the task parameter makes no
	 * difference — including tasks that do not exist.
	 */
	public function testTheManagerIsRefusedAnUnknownTaskTheSameWay(): void
	{
		$surfer   = $this->manager();
		$response = $this->postTask($surfer, 'items.nosuchtask', ['cid' => [$this->fixtureId('e2etoggle')]]);

		$this->assertRefused($surfer, $response);
	}

	private function assertDirectoryExistsWhenItDid(string $element): void
	{
		if (str_starts_with($element, 'e2e') && $element !== 'e2eleftover')
		{
			$this->assertDirectoryExists(static::$config->getSiteRoot() . '/plugins/system/' . $element);
		}
	}
}
