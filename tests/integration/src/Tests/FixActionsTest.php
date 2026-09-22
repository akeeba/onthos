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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The item.fix task: the one-click fixes offered on an extension's page.
 *
 * It takes an issue slug and an action name from the request and calls onFix<Action>() on the issue
 * object — so besides "the fix works", what matters is that nothing else can be called through it:
 * only an issue the extension really has, and only an action that issue really offers.
 */
class FixActionsTest extends AbstractE2ETestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		static::$fixtures->provisionIfConsumed();
	}

	public function testAdoptingAnOrphanedPackageChildAssignsItToItsPackage(): void
	{
		$this->consumesFixtures();

		$id      = $this->fixtureId('e2echild');
		$landing = $this->fix($id, 'orphaned', 'adopt');

		$this->assertSame($this->fixtureId('pkg_e2epkg'), (int) $this->extensionRow($id)['package_id']);
		$this->assertContains($this->languageString('COM_ONTHOS_ITEM_LBL_ISSUE_FIXED'), $this->allSystemMessages($landing));
		$this->assertNotContains('orphaned', $this->reportedIssues($id));
		$this->assertNoNewOnthosPhpErrors();
	}

	public function testFixingADisabledUpdateSiteEnablesIt(): void
	{
		$this->consumesFixtures();

		$id = $this->fixtureId('e2eupdates');

		$this->fix($id, 'disabledupdatesite', 'default');

		$this->assertSame(
			1,
			(int) $this->db()->value(
				'SELECT s.`enabled` FROM `#__update_sites` s INNER JOIN `#__update_sites_extensions` x ON x.`update_site_id` = s.`update_site_id` WHERE x.`extension_id` = :id',
				['id' => $id]
			)
		);
		$this->assertNotContains('disabledupdatesite', $this->reportedIssues($id));
	}

	/**
	 * Each case names something the fix task must refuse, and the message it must refuse with.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function provideRefusals(): array
	{
		return [
			'an action the issue does not offer'    => ['e2echild', 'orphaned', 'nosuchaction', 'COM_ONTHOS_ITEM_ERR_NO_SUCH_ACTION'],
			'the default action of an issue without one' => ['e2echild', 'orphaned', 'default', 'COM_ONTHOS_ITEM_ERR_NO_SUCH_ACTION'],
			'an issue the extension does not have' => ['e2echild', 'leftover', 'default', 'COM_ONTHOS_ITEM_ERR_NO_SUCH_ISSUE'],
			'an issue that does not exist'         => ['e2echild', 'nosuchissue', 'default', 'COM_ONTHOS_ITEM_ERR_NO_SUCH_ISSUE'],
			// onFix + ucfirst(action): an action that tries to reach any other method gets nowhere.
			'an action naming another method'      => ['e2echild', 'orphaned', 'Adopt(); //', 'COM_ONTHOS_ITEM_ERR_NO_SUCH_ACTION'],
		];
	}

	#[DataProvider('provideRefusals')]
	public function testTheFixTaskRefuses(string $element, string $issue, string $action, string $messageKey): void
	{
		$id      = $this->fixtureId($element);
		$before  = $this->extensionRow($id);
		$landing = $this->fix($id, $issue, $action);

		$this->assertContains($this->languageString($messageKey), $this->systemMessages($landing)['danger'] ?? []);
		$this->assertSame($before, $this->extensionRow($id));
	}

	public function testFixingAnExtensionThatDoesNotExistIsRefused(): void
	{
		$landing = $this->fix(999999, 'orphaned', 'adopt');

		$this->assertContains($this->languageString('COM_ONTHOS_ITEM_ERR_INVALID_ID'), $this->systemMessages($landing)['danger'] ?? []);
	}

	private function fix(int $id, string $issue, string $action): Response
	{
		$surfer = $this->superUser();

		return $this->followRedirect($surfer, $this->postTask($surfer, 'item.fix', ['id' => $id, 'issue' => $issue, 'action' => $action]));
	}
}
