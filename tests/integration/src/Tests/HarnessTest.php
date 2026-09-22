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
 * The fixtures are what the other tests assume they are.
 *
 * Worth a class of its own: every "must be refused" test is only as good as the account it is made
 * with, and every issue-detection test only as good as the damage the provisioner did.
 */
class HarnessTest extends AbstractE2ETestCase
{
	/**
	 * Read from what the site's OWN authorise() reported at provisioning time, not from the rules the
	 * provisioner meant to write. Everything short of Super User: that is what makes the refusals mean
	 * something.
	 */
	public function testTheManagerHoldsEveryComponentPermissionButIsNotASuperUser(): void
	{
		$this->assertSame(
			[
				'core.login.admin'        => true,
				'core.admin (global)'     => false,
				'core.admin (com_onthos)' => true,
				'core.manage'             => true,
			],
			static::$fixtures->authorisation('manager')
		);
	}

	public function testEveryBackEndActorCanReallyLogIn(): void
	{
		$this->assertTrue($this->session->isLoggedInBackend($this->manager()));
		$this->assertTrue($this->session->isLoggedInBackend($this->superUser()));
	}

	public function testThePackageUnderTestIsInstalledAndEnabled(): void
	{
		$this->assertSame(
			1,
			(int) $this->db()->value("SELECT `enabled` FROM `#__extensions` WHERE `element` = 'com_onthos' AND `type` = 'component'")
		);
	}

	public function testEveryFixtureExtensionHasItsRow(): void
	{
		foreach (static::$fixtures->getManifest()['extensions'] as $element => $id)
		{
			$this->assertNotNull($this->extensionRow((int) $id), "Fixture $element has no #__extensions row.");
		}
	}

	/**
	 * The damage the issue tests rely on, checked on disk and in the database rather than through
	 * Onthos: if the provisioner silently failed to break something, a "not reported" assertion would
	 * pass for the wrong reason.
	 */
	public function testTheFixturesAreDamagedTheWayTheProvisionerSays(): void
	{
		$root = static::$config->getSiteRoot();

		$this->assertDirectoryExists($root . '/plugins/system/e2enomanifest');
		$this->assertFileDoesNotExist($root . '/plugins/system/e2enomanifest/e2enomanifest.xml');
		$this->assertFileExists($root . '/plugins/system/e2epartial/kept.php');
		$this->assertFileDoesNotExist($root . '/plugins/system/e2epartial/extra.php');
		$this->assertDirectoryDoesNotExist($root . '/plugins/system/e2eleftover');
		$this->assertSame(-1, (int) $this->extensionRow($this->fixtureId('e2ediscovered'))['state']);
		$this->assertSame(0, (int) $this->extensionRow($this->fixtureId('e2echild'))['package_id']);
		$this->assertSame($this->fixtureId('pkg_e2eother'), (int) $this->extensionRow($this->fixtureId('e2estray'))['package_id']);
		$this->assertSame(
			[$this->db()->prefix('#__e2ecomp_items')],
			$this->db()->column("SHOW TABLES LIKE '" . str_replace('_', '\\_', $this->db()->prefix('#__e2ecomp_items')) . "'"),
			"The fixture component's install SQL did not create its table."
		);
	}
}
