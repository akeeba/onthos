<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;

/**
 * Rebuild Menu recreates a component's administrator menu items from its XML manifest.
 */
class MenuRebuildTest extends AbstractE2ETestCase
{
	private const MENU_SQL = "SELECT `title` FROM `#__menu` WHERE `client_id` = 1 AND `menutype` = 'main' AND `link` LIKE 'index.php?option=com_e2ecomp%' ORDER BY `title`";

	public function testAComponentWhoseMenuItemsWereDeletedGetsThemBack(): void
	{
		$installed = $this->db()->column(self::MENU_SQL);

		$this->assertSame(['COM_E2ECOMP', 'COM_E2ECOMP_THINGS'], $installed, 'The installer did not create the menu items this test expects.');

		$this->db()->query("DELETE FROM `#__menu` WHERE `client_id` = 1 AND `link` LIKE 'index.php?option=com_e2ecomp%'");

		$landing = $this->runListTask($this->superUser(), 'items.menuRebuild', [$this->fixtureId('com_e2ecomp')]);

		$this->assertSame($installed, $this->db()->column(self::MENU_SQL));
		$this->assertContains($this->languageString('COM_ONTHOS_ITEMS_LBL_REBUILT_MENU_N_1'), $this->allSystemMessages($landing));
		$this->assertNoNewOnthosPhpErrors();
	}

	/**
	 * Rebuilding also replaces what is there: running it twice must not duplicate the items.
	 */
	public function testRebuildingAnIntactMenuDoesNotDuplicateIt(): void
	{
		$before = $this->db()->column(self::MENU_SQL);

		$this->runListTask($this->superUser(), 'items.menuRebuild', [$this->fixtureId('com_e2ecomp')]);

		$this->assertSame($before, $this->db()->column(self::MENU_SQL));
	}

	public function testANonComponentIsRefused(): void
	{
		$menuItems = (int) $this->db()->value('SELECT COUNT(*) FROM `#__menu`');
		$landing   = $this->runListTask($this->superUser(), 'items.menuRebuild', [$this->fixtureId('e2etoggle')]);

		$this->assertSame(
			[sprintf($this->languageString('COM_ONTHOS_ITEMS_ERR_REBUILD_MENU_FAILED'), $this->languageString('COM_ONTHOS_ITEM_ERR_NOT_A_COMPONENT'))],
			$this->systemMessages($landing)['danger'] ?? []
		);
		$this->assertSame($menuItems, (int) $this->db()->value('SELECT COUNT(*) FROM `#__menu`'));
	}
}
