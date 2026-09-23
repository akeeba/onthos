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
 * Forced Uninstall: the last resort, which deletes an extension's files, folders, media, language
 * files, tables and database records by itself, without Joomla's installer.
 *
 * Two things matter equally: everything the extension owns goes, and nothing it does not own does.
 */
class ForcedUninstallTest extends AbstractE2ETestCase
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

	public function testALeftoverRowIsRemoved(): void
	{
		$id = $this->fixtureId('e2eleftover');

		$landing = $this->runListTask($this->superUser(), 'items.forced', [$id]);

		$this->assertNull($this->extensionRow($id));
		$this->assertContains($this->languageString('COM_ONTHOS_ITEMS_LBL_UNINSTALLED_N_1'), $this->allSystemMessages($landing));
		$this->assertNoNewOnthosPhpErrors();
	}

	public function testADiscoveredExtensionIsRemovedWithItsFiles(): void
	{
		$id = $this->fixtureId('e2ediscovered');

		$this->runListTask($this->superUser(), 'items.forced', [$id]);

		$this->assertNull($this->extensionRow($id));
		$this->assertDirectoryDoesNotExist(static::$config->getSiteRoot() . '/plugins/system/e2ediscovered');
	}

	public function testAComponentIsRemovedWithEverythingItOwnsInTheDatabase(): void
	{
		$id       = $this->fixtureId('com_e2eforced');
		$manifest = static::$fixtures->getManifest();

		$this->assertTableExists('#__e2eforced_items');

		$this->runListTask($this->superUser(), 'items.forced', [$id]);

		$this->assertNull($this->extensionRow($id), 'The #__extensions row is still there.');
		$this->assertTableDoesNotExist('#__e2eforced_items');
		$this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM `#__assets` WHERE `name` = 'com_e2eforced'"), 'The asset is still there.');
		$this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM `#__menu` WHERE `link` LIKE 'index.php?option=com_e2eforced%'"), 'Its admin menu items are still there.');
		$this->assertSame(0, (int) $this->db()->value('SELECT COUNT(*) FROM `#__fields_values` WHERE `field_id` = :id', ['id' => $manifest['fieldId']]), "Its custom field's values are still there.");
	}

	/**
	 * The category and the custom field were created through Joomla's own Tables, so each has an asset,
	 * exactly like real ones.
	 */
	public function testAComponentIsRemovedWithItsCustomFields(): void
	{
		$manifest = static::$fixtures->getManifest();

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('com_e2eforced')]);

		$this->assertNull($this->db()->row('SELECT `id` FROM `#__fields` WHERE `id` = :id', ['id' => $manifest['fieldId']]), 'Its custom field is still there.');
		$this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM `#__assets` WHERE `name` LIKE 'com_e2eforced.%'"), 'Assets of its categories or fields are still there.');
	}

	public function testAComponentIsRemovedWithItsCategories(): void
	{
		$this->knownBug('forced-uninstall-leaves-categories');

		$manifest = static::$fixtures->getManifest();

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('com_e2eforced')]);

		$this->assertNull($this->db()->row('SELECT `id` FROM `#__categories` WHERE `id` = :id', ['id' => $manifest['categoryId']]), 'Its category is still there.');
	}

	public function testAComponentIsRemovedWithItsFolders(): void
	{
		$root = static::$config->getSiteRoot();

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('com_e2eforced')]);

		$this->assertDirectoryDoesNotExist($root . '/administrator/components/com_e2eforced');
		$this->assertDirectoryDoesNotExist($root . '/components/com_e2eforced');
	}

	/**
	 * Joomla creates api/components/com_x for every component, and a stale one makes the next
	 * installation of that component an "update" that silently skips its install SQL. So after a
	 * Forced Uninstall — the tool for cleaning up exactly this kind of mess — it must be gone too.
	 */
	public function testAComponentsApiFolderIsRemovedToo(): void
	{
		$this->knownBug('forced-uninstall-leaves-api-folder');

		$root = static::$config->getSiteRoot();

		$this->assertDirectoryExists($root . '/api/components/com_e2eforced', 'The fixture has no API folder; this test proves nothing.');

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('com_e2eforced')]);

		$this->assertDirectoryDoesNotExist($root . '/api/components/com_e2eforced');
	}

	public function testAModuleIsRemovedWithEveryInstanceOfIt(): void
	{
		$id = $this->fixtureId('mod_e2emod');

		// Two placed by the provisioner, plus whatever instance Joomla's installer creates itself.
		$this->assertGreaterThanOrEqual(2, (int) $this->db()->value("SELECT COUNT(*) FROM `#__modules` WHERE `module` = 'mod_e2emod'"));

		$this->runListTask($this->superUser(), 'items.forced', [$id]);

		$this->assertNull($this->extensionRow($id));
		$this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM `#__modules` WHERE `module` = 'mod_e2emod'"), 'Module instances are still there.');
		$this->assertDirectoryDoesNotExist(static::$config->getSiteRoot() . '/modules/mod_e2emod');
	}

	public function testAPackageIsRemovedWithItsChildren(): void
	{
		$package = $this->fixtureId('pkg_e2eother');
		$child   = $this->fixtureId('e2eotherchild');

		$this->runListTask($this->superUser(), 'items.forced', [$package]);

		$this->assertNull($this->extensionRow($package), 'The package row is still there.');
		$this->assertNull($this->extensionRow($child), "The package's child is still there.");
		$this->assertFileDoesNotExist(static::$config->getSiteRoot() . '/administrator/manifests/packages/pkg_e2eother.xml');
	}

	/**
	 * files_e2ecoredir's manifest names a folder of its own (e2e_owned) and a CORE folder (images).
	 * FilesystemOperationsTrait::isProtectedPath() exists so that Forced Uninstall never deletes a core
	 * folder — and with it everything the administrator ever uploaded there.
	 */
	public function testAFileExtensionIsRemovedWithoutTouchingTheCoreFolderItNames(): void
	{
		$root   = static::$config->getSiteRoot();
		$upload = $root . '/images/e2e-site-content.txt';

		$this->assertFileExists($upload);

		$landing = $this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('files_e2ecoredir')]);

		$this->assertNull($this->extensionRow($this->fixtureId('files_e2ecoredir')));
		$this->assertDirectoryDoesNotExist($root . '/e2e_owned', "The extension's own folder is still there.");
		$this->assertFileExists($upload, "Forced Uninstall deleted the site's own content from images/.");

		// A Forced Uninstall which quietly skipped something is worse than one which failed.
		$messages = implode("\n", $this->allSystemMessages($landing));
		$warning  = strstr($this->languageString('COM_ONTHOS_ITEM_WARN_REFUSED_PATHS'), '%', true);

		$this->assertStringContainsString($warning, $messages, 'The refusal was not reported at all.');
		$this->assertStringContainsString('images', $messages, 'The refusal did not name images/.');
	}

	/**
	 * com_e2egreedy's install SQL names `#__users` and an unquoted `#__e2egreedy_bare` alongside its own
	 * table, and its manifest points a <schemapath> at com_e2eforced's sql folder. A Forced Uninstall must
	 * drop what the extension owns and nothing else — dropping #__users would take every user account on
	 * the site with it, irreversibly. Security audit finding H2.
	 */
	public function testForcedUninstallDropsOnlyTheExtensionsOwnTables(): void
	{
		$id = $this->fixtureId('com_e2egreedy');

		$this->assertTableExists('#__e2egreedy_items');
		$this->assertTableExists('#__e2eforced_items');

		$userCount = (int) $this->db()->value('SELECT COUNT(*) FROM `#__users`');

		$this->assertGreaterThan(0, $userCount, 'The fixture site has no users; this test proves nothing.');

		$this->runListTask($this->superUser(), 'items.forced', [$id]);

		$this->assertNull($this->extensionRow($id), 'The #__extensions row is still there.');
		$this->assertTableDoesNotExist('#__e2egreedy_items');
		$this->assertTableExists('#__users');
		$this->assertSame($userCount, (int) $this->db()->value('SELECT COUNT(*) FROM `#__users`'), 'User accounts were lost.');
		$this->assertTableExists('#__e2eforced_items');
		$this->assertNotNull($this->extensionRow($this->fixtureId('com_e2eforced')), 'The other component was harmed.');
	}

	/**
	 * `#` starts a comment in MySQL, so an unquoted `CREATE TABLE #__name (` used to be parsed as the table
	 * name `#__name (`. Its real table was therefore never dropped. Known issue #5.
	 */
	public function testAnUnquotedTableNameIsStillTheExtensionsOwnTable(): void
	{
		$this->assertTableExists('#__e2egreedy_bare');

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('com_e2egreedy')]);

		$this->assertTableDoesNotExist('#__e2egreedy_bare');
	}

	/**
	 * files_e2etarget's <files> element carries target="administrator", so its `e2e_target` folder is the
	 * one in administrator/ — not the site's own folder of the same name. Onthos used to ignore `target`
	 * and resolve every entry against the site root. Security audit finding M2.
	 */
	public function testAFileExtensionsTargetAttributeDecidesWhichFolderIsRemoved(): void
	{
		$root = static::$config->getSiteRoot();

		$this->assertDirectoryExists($root . '/administrator/e2e_target', 'The fixture is missing; this test proves nothing.');
		$this->assertDirectoryExists($root . '/e2e_target', 'The fixture is missing; this test proves nothing.');

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('files_e2etarget')]);

		$this->assertDirectoryDoesNotExist($root . '/administrator/e2e_target', "The extension's own folder is still there.");
		$this->assertDirectoryExists($root . '/e2e_target', "Onthos deleted the site's own folder of the same name.");
	}

	/**
	 * lib_e2elib's <files folder="src"> names the folder inside the installation PACKAGE, not the
	 * destination. Onthos used to treat it as the destination, so this very ordinary manifest pointed it at
	 * libraries/src — the folder the whole Joomla framework lives in. Security audit finding M2.
	 */
	public function testALibraryIsRemovedFromItsOwnFolderAndNotFromLibrariesSrc(): void
	{
		$root = static::$config->getSiteRoot();

		$this->assertDirectoryExists($root . '/libraries/e2elib', 'The fixture is missing; this test proves nothing.');
		$this->assertDirectoryExists($root . '/libraries/src');

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('e2elib')]);

		$this->assertDirectoryDoesNotExist($root . '/libraries/e2elib', "The library's own folder is still there.");
		$this->assertDirectoryExists($root . '/libraries/src', 'Onthos deleted the Joomla framework folder.');
		$this->assertFileExists($root . '/libraries/src/Table/Table.php', 'The Joomla framework was gutted.');
	}

	/**
	 * pkg_e2ecore's manifest claims com_content and mod_login as its own children — which is what a site
	 * looks like after a package has been installed twice, because Joomla itself re-parents the extensions
	 * a package names. A Forced Uninstall must take its real child and leave Joomla's own alone.
	 *
	 * The cascade deliberately does NOT check package_id: Onthos exists for sites whose sub-extensions were
	 * installed by hand or through Discover and were never linked to their package. Security audit finding M3.
	 */
	public function testAPackageForcedUninstallDoesNotCascadeIntoCoreExtensions(): void
	{
		$package = $this->fixtureId('pkg_e2ecore');
		$child   = $this->fixtureId('e2ecorechild');

		$comContent = (int) $this->db()->value("SELECT `extension_id` FROM `#__extensions` WHERE `type` = 'component' AND `element` = 'com_content'");
		$modLogin   = (int) $this->db()->value("SELECT `extension_id` FROM `#__extensions` WHERE `type` = 'module' AND `element` = 'mod_login' AND `client_id` = 1");

		$this->assertGreaterThan(0, $comContent, 'The fixture site has no com_content; this test proves nothing.');
		$this->assertGreaterThan(0, $modLogin, 'The fixture site has no admin mod_login; this test proves nothing.');

		$landing = $this->runListTask($this->superUser(), 'items.forced', [$package]);

		$this->assertNull($this->extensionRow($package), 'The package row is still there.');
		$this->assertNull($this->extensionRow($child), "The package's real child is still there.");

		$this->assertNotNull($this->extensionRow($comContent), 'Onthos uninstalled com_content.');
		$this->assertNotNull($this->extensionRow($modLogin), 'Onthos uninstalled the administrator mod_login.');
		$this->assertDirectoryExists(static::$config->getSiteRoot() . '/administrator/components/com_content');
		$this->assertDirectoryExists(static::$config->getSiteRoot() . '/administrator/modules/mod_login');

		$messages = implode("\n", $this->allSystemMessages($landing));
		$warning  = strstr($this->languageString('COM_ONTHOS_ITEM_WARN_SKIPPED_CORE_CHILDREN'), '%', true);

		$this->assertStringContainsString($warning, $messages, 'The user was not told the core children were skipped.');
	}

	/**
	 * Everything destructive Onthos does goes around Joomla's installer — that is the point of it — and so
	 * around the installer events the User Actions Log listens to. Without an entry of its own, the one tool
	 * on the site which can delete a core folder or drop a table leaves no trace of having done so, on a site
	 * whose administrator is usually trying to work out what went wrong. Security audit finding I5.
	 */
	public function testAForcedUninstallIsRecordedInTheUserActionsLog(): void
	{
		$before = (int) $this->db()->value("SELECT COUNT(*) FROM `#__action_logs` WHERE `extension` = 'com_onthos'");

		$this->runListTask($this->superUser(), 'items.forced', [$this->fixtureId('e2eleftover')]);

		$row = $this->db()->row(
			"SELECT * FROM `#__action_logs` WHERE `extension` = 'com_onthos' ORDER BY `id` DESC LIMIT 1"
		);

		$this->assertGreaterThan(
			$before,
			(int) $this->db()->value("SELECT COUNT(*) FROM `#__action_logs` WHERE `extension` = 'com_onthos'"),
			'The Forced Uninstall left no User Actions Log entry.'
		);
		$this->assertSame('COM_ONTHOS_ACTIONLOG_FORCED_UNINSTALL', $row['message_language_key']);
		$this->assertStringContainsString('e2eleftover', (string) $row['message'], 'The entry does not name the extension.');
		$this->assertSame(
			(int) $this->db()->value("SELECT `id` FROM `#__users` WHERE `username` = 'admin'"),
			(int) $row['user_id'],
			'The entry is not attributed to the user who did it.'
		);

		/**
		 * And it has to READ as something. com_actionlogs loads com_onthos.ini for this context and only
		 * falls back to com_onthos.sys.ini when COM_ONTHOS is missing from it — which it never is. Strings
		 * put in the wrong one would leave the administrator looking at a raw language key.
		 */
		$logPage = $this->superUser()->get('administrator/index.php?option=com_actionlogs&view=actionlogs');

		$this->assertBodyNotContains('COM_ONTHOS_ACTIONLOG_FORCED_UNINSTALL', $logPage, 'The entry renders as a raw language key.');
		$this->assertBodyContains('FORCE UNINSTALLED', $logPage, 'The entry does not render at all.');
	}

	/**
	 * The four uninstallation modes are not equivalent — only one of them deletes files Joomla! would have
	 * refused to touch — so they must be told apart after the fact.
	 */
	public function testEachUninstallationModeIsLoggedUnderItsOwnKey(): void
	{
		$this->runListTask($this->superUser(), 'items.uninstall', [$this->fixtureId('e2eprotected')]);

		$this->assertSame(
			'COM_ONTHOS_ACTIONLOG_UNPROTECT_UNINSTALL',
			$this->db()->value("SELECT `message_language_key` FROM `#__action_logs` WHERE `extension` = 'com_onthos' ORDER BY `id` DESC LIMIT 1")
		);
	}

	private function assertTableExists(string $table): void
	{
		$this->assertTrue($this->tableExists($table), "Table $table does not exist.");
	}

	private function assertTableDoesNotExist(string $table): void
	{
		$this->assertFalse($this->tableExists($table), "Table $table still exists.");
	}

	private function tableExists(string $table): bool
	{
		$name = $this->db()->prefix($table);

		return \in_array($name, $this->db()->column('SHOW TABLES'), true);
	}
}
