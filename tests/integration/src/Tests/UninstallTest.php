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

/**
 * The three installer-based removals: Standard Uninstall, Unprotect and Uninstall, and Remove Script
 * and Uninstall.
 *
 * Each escalation exists because the gentler one fails on a particular kind of extension, so each is
 * tested on exactly that kind: the gentler method is shown to leave the extension in place, and the
 * escalation to remove it. A removal is checked where it matters — the #__extensions row and the
 * files — never by the message alone.
 */
class UninstallTest extends AbstractE2ETestCase
{
	/**
	 * Every test here destroys what it acts on, and several act on the same fixture: each one starts
	 * from freshly provisioned fixtures.
	 */
	protected function setUp(): void
	{
		parent::setUp();

		static::$fixtures->provisionIfConsumed();
		$this->consumesFixtures();
	}

	public function testStandardUninstallRemovesAHealthyExtension(): void
	{
		$id      = $this->fixtureId('e2ejuninstall');
		$landing = $this->runListTask($this->superUser(), 'items.juninstall', [$id]);

		$this->assertNull($this->extensionRow($id), 'The row is still there.');
		$this->assertDirectoryDoesNotExist(static::$config->getSiteRoot() . '/plugins/system/e2ejuninstall');
		$this->assertContains($this->languageString('COM_ONTHOS_ITEMS_LBL_UNINSTALLED_N_1'), $this->allSystemMessages($landing));
		$this->assertNoNewOnthosPhpErrors();
	}

	/**
	 * Joomla refuses to uninstall a protected extension; Onthos must pass that refusal on.
	 */
	public function testStandardUninstallLeavesAProtectedExtensionInPlace(): void
	{
		$id      = $this->fixtureId('e2eprotected');
		$landing = $this->runListTask($this->superUser(), 'items.juninstall', [$id]);

		$this->assertNotNull($this->extensionRow($id), 'Joomla uninstalled a protected extension.');
		// Joomla explains itself at "info" level, not as an error; what matters is that it reaches the user.
		$this->assertNotEmpty(
			array_filter($this->allSystemMessages($landing), static fn(string $m): bool => str_contains($m, 'cannot be uninstalled')),
			"Joomla's reason for refusing did not reach the user."
		);
	}

	/**
	 * When the uninstallation did not happen, Onthos must not ALSO claim it did.
	 */
	public function testAFailedUninstallIsNotReportedAsASuccess(): void
	{
		$this->knownBug('failed-uninstall-reported-as-success');

		$landing = $this->runListTask($this->superUser(), 'items.juninstall', [$this->fixtureId('e2eprotected')]);

		$this->assertNotContains($this->languageString('COM_ONTHOS_ITEMS_LBL_UNINSTALLED_N_1'), $this->allSystemMessages($landing));
	}

	public function testUnprotectAndUninstallRemovesAProtectedLockedExtension(): void
	{
		$id = $this->fixtureId('e2eprotected');

		$this->runListTask($this->superUser(), 'items.uninstall', [$id]);

		$this->assertNull($this->extensionRow($id), 'The row is still there.');
		$this->assertDirectoryDoesNotExist(static::$config->getSiteRoot() . '/plugins/system/e2eprotected');
	}

	/**
	 * e2enoscript's installation script refuses uninstallation, as stale scripts on old sites do.
	 */
	public function testStandardUninstallIsBlockedByAScriptThatRefuses(): void
	{
		$id = $this->fixtureId('e2enoscript');

		$this->runListTask($this->superUser(), 'items.juninstall', [$id]);

		$this->assertNotNull($this->extensionRow($id), "The script's refusal was not honoured; this fixture proves nothing.");
	}

	public function testRemoveScriptAndUninstallRemovesAnExtensionWhoseScriptRefuses(): void
	{
		$id   = $this->fixtureId('e2enoscript');
		$root = static::$config->getSiteRoot();

		$this->assertFileExists($root . '/plugins/system/e2enoscript/script.php');

		$this->runListTask($this->superUser(), 'items.noscript', [$id]);

		$this->assertNull($this->extensionRow($id), 'The row is still there.');
		$this->assertDirectoryDoesNotExist($root . '/plugins/system/e2enoscript');
	}

	/**
	 * pkg_e2eblock declares <blockChildUninstall>, so Joomla refuses to uninstall e2eblocked on its own.
	 */
	public function testStandardUninstallRespectsThePackagesBlockChildUninstall(): void
	{
		$id = $this->fixtureId('e2eblocked');

		$this->runListTask($this->superUser(), 'items.juninstall', [$id]);

		$this->assertNotNull($this->extensionRow($id), 'Joomla ignored <blockChildUninstall>; this fixture proves nothing.');
	}

	/**
	 * "Unprotect and Uninstall" is documented (UninstallTrait::uninstall()) to remove the parent
	 * package's <blockChildUninstall> first, precisely so that this works.
	 */
	public function testUnprotectAndUninstallLiftsBlockChildUninstall(): void
	{
		$this->knownBug('blockchilduninstall-not-removed');

		$id       = $this->fixtureId('e2eblocked');
		$manifest = static::$config->getSiteRoot() . '/administrator/manifests/packages/pkg_e2eblock.xml';

		$this->runListTask($this->superUser(), 'items.uninstall', [$id]);

		$this->assertStringNotContainsString('blockChildUninstall', (string) file_get_contents($manifest));
		$this->assertNull($this->extensionRow($id), 'The row is still there.');
	}

	public function testUninstallingSeveralExtensionsAtOnceRemovesThemAll(): void
	{
		$ids     = [$this->fixtureId('e2ejuninstall'), $this->fixtureId('e2etoggle')];
		$landing = $this->runListTask($this->superUser(), 'items.juninstall', $ids);

		foreach ($ids as $id)
		{
			$this->assertNull($this->extensionRow($id));
		}

		$this->assertContains(sprintf($this->languageString('COM_ONTHOS_ITEMS_LBL_UNINSTALLED_N'), 2), $this->allSystemMessages($landing));
	}
}
