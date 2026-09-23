<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Fixture provisioner for the Onthos end-to-end test suite.
 *
 * THIS IS A TEST FIXTURE, not production code. SiteProvisioner copies this file into the throwaway
 * site's document root and runs it inside the php container. It is never part of any package.
 *
 * Onthos finds and fixes broken extensions, so its fixtures are extensions: some healthy, most
 * deliberately broken in exactly one way. Every one is installed with Joomla's own installer (the
 * `extension:install` console command) and only THEN damaged, so the damage is the only thing wrong
 * with it. What each fixture is for is stated next to its definition below.
 *
 * Re-running this script is a reset, not a duplication: every trace of every fixture (rows, files,
 * menu items, assets, categories, fields, update sites, tables) is removed first.
 *
 * THE ACL USER MATRIX. Onthos refuses everyone who is not a Super User, whatever the component's own
 * permissions say (the Dispatcher checks core.admin on the ROOT asset). The one non-Super-User account
 * is therefore built to be as close to allowed as possible without being a Super User:
 *
 *    | Role      | core.login.admin | core.manage (com_onthos) | core.admin (com_onthos) | Super User |
 *    |-----------|------------------|--------------------------|-------------------------|------------|
 *    | `manager` | yes              | yes                      | yes                     | NO         |
 *
 * If a component-level grant were ever mistaken for a global one, this account would get in. The
 * manifest records what the site's OWN authorise() says about it, and HarnessTest checks it.
 */

use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Category;
use Joomla\CMS\Table\Usergroup;
use Joomla\CMS\User\User;
use Joomla\Console\Application;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;

const _JEXEC = 1;

// ---------------------------------------------------------------------------
// Bootstrap, mirroring cli/joomla.php.
// ---------------------------------------------------------------------------
if (file_exists(__DIR__ . '/defines.php'))
{
	require_once __DIR__ . '/defines.php';
}

if (!defined('_JDEFINES'))
{
	define('JPATH_BASE', __DIR__);
	require_once JPATH_BASE . '/includes/defines.php';
}

require_once JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();

$container->alias('session', 'session.cli')
	->alias('JSession', 'session.cli')
	->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app                  = $container->get(Application::class);
Factory::$application = $app;

/**
 * Nothing in libraries/bootstrap.php or includes/framework.php registers the extension namespaces;
 * ConsoleApplication only does it from doExecute(), which this script never reaches. Joomla's User and
 * Table classes may trigger plugins that need them.
 */
$app->createExtensionNamespaceMap();

/** @var DatabaseDriver $db */
$db = $container->get(DatabaseInterface::class);

$password = $argv[1] ?? 'test';
$stageDir = JPATH_ROOT . '/tmp/e2e-fixtures';

// ---------------------------------------------------------------------------
// Helpers. insertObject() and updateObject() take their object BY REFERENCE, so every row is
// assigned to a variable before it is passed; bind() does too, so nothing binds a loop variable.
// ---------------------------------------------------------------------------

function db(): DatabaseDriver
{
	return Factory::getContainer()->get(DatabaseInterface::class);
}

function rrmdir(string $path): void
{
	if (is_link($path) || is_file($path))
	{
		@unlink($path);

		return;
	}

	if (!is_dir($path))
	{
		return;
	}

	foreach (new DirectoryIterator($path) as $item)
	{
		if (!$item->isDot())
		{
			rrmdir($item->getPathname());
		}
	}

	@rmdir($path);
}

/**
 * Write a set of files, relative path => contents, under $root.
 */
function writeTree(string $root, array $files): void
{
	foreach ($files as $relative => $contents)
	{
		$target = $root . '/' . $relative;

		if (!is_dir(dirname($target)))
		{
			mkdir(dirname($target), 0755, true);
		}

		file_put_contents($target, $contents);
	}
}

function zipTree(string $sourceDir, string $zipFile): void
{
	$zip = new ZipArchive();

	if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true)
	{
		throw new RuntimeException('Cannot create ' . $zipFile);
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $file)
	{
		$zip->addFile($file->getPathname(), substr($file->getPathname(), strlen($sourceDir) + 1));
	}

	$zip->close();
}

function extensionId(string $type, string $element, ?string $folder = null): int
{
	$db    = db();
	$query = $db->createQuery()
		->select($db->quoteName('extension_id'))
		->from($db->quoteName('#__extensions'))
		->where($db->quoteName('type') . ' = :type')
		->where($db->quoteName('element') . ' = :element')
		->bind(':type', $type)
		->bind(':element', $element);

	if ($folder !== null)
	{
		$query->where($db->quoteName('folder') . ' = :folder')
			->bind(':folder', $folder);
	}

	return (int) $db->setQuery($query)->loadResult();
}

function setExtensionFields(int $extensionId, array $fields): void
{
	$object = (object) array_merge(['extension_id' => $extensionId], $fields);

	db()->updateObject('#__extensions', $object, 'extension_id');
}

/**
 * Install a fixture with Joomla's own `extension:install` console command, exactly as an administrator
 * would from the command line.
 *
 * Not Installer::install() in this process: this script never runs the console application, and an
 * in-process install of a component here skipped the component's install SQL while still reporting
 * success. The console command is the real code path and takes well under a second.
 */
function installFromDirectory(string $directory): void
{
	$zip = $directory . '.zip';
	zipTree($directory, $zip);

	$command = sprintf(
		'%s %s extension:install --path=%s 2>&1',
		escapeshellarg(PHP_BINARY),
		escapeshellarg(JPATH_ROOT . '/cli/joomla.php'),
		escapeshellarg($zip)
	);

	exec($command, $output, $exitCode);

	if ($exitCode !== 0 || !str_contains(implode("\n", $output), 'installed successfully'))
	{
		throw new RuntimeException(sprintf("Installing the fixture %s failed (exit %d):\n%s", basename($directory), $exitCode, implode("\n", $output)));
	}
}

// ---------------------------------------------------------------------------
// Fixture source templates.
// ---------------------------------------------------------------------------

/**
 * A plugin's service provider. The plugin implements PluginInterface directly instead of extending
 * CMSPlugin, whose constructor signature changed between Joomla 5 and 6: this one boots unchanged on
 * every supported version, and listens to nothing.
 */
function pluginProvider(): string
{
	return <<<'PHP'
<?php
defined('_JEXEC') || die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherAwareTrait;

return new class implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			PluginInterface::class,
			fn() => new class implements PluginInterface {
				use DispatcherAwareTrait;

				public function registerListeners(): void
				{
				}
			}
		);
	}
};
PHP;
}

/**
 * The source tree of a system plugin.
 *
 * @param   array  $options  script: installer script body (a class body) | updateServer: URL |
 *                           media: bool | language: bool | extraFile: bool
 */
function pluginSource(string $element, array $options = []): array
{
	$files   = ['services/provider.php' => pluginProvider()];
	$entries = ['<folder plugin="' . $element . '">services</folder>'];
	$extra   = '';

	if ($options['extraFile'] ?? false)
	{
		$files['extra.php'] = "<?php\ndefined('_JEXEC') || die;\n";
		$files['kept.php']  = "<?php\ndefined('_JEXEC') || die;\n";
		$entries[]          = '<filename>extra.php</filename>';
		$entries[]          = '<filename>kept.php</filename>';
	}

	if ($options['extraFolder'] ?? false)
	{
		// A sub-folder named by the manifest. Deleted after installation: PartiallyInstalled.
		$files['sub/thing.php'] = "<?php\ndefined('_JEXEC') || die;\n";
		$entries[]              = '<folder>sub</folder>';
	}

	if (isset($options['script']))
	{
		$class                = 'plgSystem' . ucfirst($element) . 'InstallerScript';
		$files['script.php']  = "<?php\ndefined('_JEXEC') || die;\n\nclass $class\n{\n" . $options['script'] . "\n}\n";
		$extra               .= "\n\t<scriptfile>script.php</scriptfile>";
	}

	if (isset($options['updateServer']))
	{
		$extra .= "\n\t<updateservers>\n\t\t<server type=\"extension\" name=\"E2E $element\">"
			. htmlspecialchars($options['updateServer']) . "</server>\n\t</updateservers>";
	}

	if ($options['media'] ?? false)
	{
		$files['media/css/e2e.css'] = "/* e2e */\n";
		$extra                     .= "\n\t<media destination=\"plg_system_$element\" folder=\"media\">\n\t\t<folder>css</folder>\n\t</media>";
	}

	if ($options['language'] ?? false)
	{
		$files["language/en-GB/plg_system_$element.ini"] = 'PLG_SYSTEM_' . strtoupper($element) . "=\"E2E $element\"\n";
		$extra                                          .= "\n\t<languages folder=\"language\">\n\t\t<language tag=\"en-GB\">en-GB/plg_system_$element.ini</language>\n\t</languages>";
	}

	$entriesXml = implode("\n\t\t", $entries);

	$files["$element.xml"] = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="plugin" group="system" method="upgrade">
	<name>plg_system_$element</name>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<files>
		$entriesXml
	</files>$extra
</extension>
XML;

	return $files;
}

function componentSource(string $element): array
{
	$bare  = substr($element, 4);
	$upper = strtoupper($element);

	return [
		"admin/sql/install.mysql.utf8.sql"   => "CREATE TABLE IF NOT EXISTS `#__{$bare}_items` (\n  `id` int NOT NULL AUTO_INCREMENT,\n  `title` varchar(255) NOT NULL DEFAULT '',\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n",
		"admin/sql/uninstall.mysql.utf8.sql" => "DROP TABLE IF EXISTS `#__{$bare}_items`;\n",
		"admin/$bare.php"                    => "<?php\ndefined('_JEXEC') || die;\necho 'E2E component';\n",
		"site/$bare.php"                     => "<?php\ndefined('_JEXEC') || die;\necho 'E2E component';\n",
		"$bare.xml"                          => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="component" method="upgrade">
	<name>$element</name>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<install>
		<sql>
			<file driver="mysql" charset="utf8">sql/install.mysql.utf8.sql</file>
		</sql>
	</install>
	<uninstall>
		<sql>
			<file driver="mysql" charset="utf8">sql/uninstall.mysql.utf8.sql</file>
		</sql>
	</uninstall>
	<files folder="site">
		<filename>$bare.php</filename>
	</files>
	<administration>
		<menu link="option=$element">$upper</menu>
		<submenu>
			<menu link="option=$element&amp;view=things">{$upper}_THINGS</menu>
		</submenu>
		<files folder="admin">
			<filename>$bare.php</filename>
			<folder>sql</folder>
		</files>
	</administration>
</extension>
XML,
	];
}

function moduleSource(string $element): array
{
	return [
		"$element.php" => "<?php\ndefined('_JEXEC') || die;\necho 'E2E module';\n",
		"$element.xml" => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="module" client="site" method="upgrade">
	<name>$element</name>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<files>
		<filename module="$element">$element.php</filename>
	</files>
</extension>
XML,
	];
}

/**
 * A package. $children: [type, element, group|null, zip file name].
 */
function packageSource(string $element, array $children, bool $blockChildUninstall = false): array
{
	$bare  = substr($element, 4);
	$files = [];

	foreach ($children as [$type, $id, $group, $zip])
	{
		$groupAttr = $group ? " group=\"$group\"" : '';
		$files[]   = "<file type=\"$type\" id=\"$id\"$groupAttr>$zip</file>";
	}

	$filesXml = implode("\n\t\t", $files);
	$block    = $blockChildUninstall ? "\n\t<blockChildUninstall>true</blockChildUninstall>" : '';

	return [
		"pkg_$bare.xml" => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="package" method="upgrade">
	<name>$element</name>
	<packagename>$bare</packagename>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>$block
	<files folder="packages">
		$filesXml
	</files>
</extension>
XML,
	];
}

// ---------------------------------------------------------------------------
// 0. Remove every trace of a previous run's fixtures.
// ---------------------------------------------------------------------------

$fixturePlugins = [
	'e2etoggle', 'e2ejuninstall', 'e2eprotected', 'e2enoscript', 'e2eupdates', 'e2ewrongsite', 'e2edamaged',
	'e2enomanifest', 'e2epartial', 'e2enofolder', 'e2eleftover', 'e2ediscovered', 'e2echild', 'e2estray', 'e2eotherchild',
	'e2eblocked', 'e2ecorechild', 'e2exss', 'e2emissingchild',
];
$fixtureComponents = ['com_e2ecomp', 'com_e2eforced'];
$fixtureGreedy     = 'com_e2egreedy';
$fixtureModules    = ['mod_e2emod'];
$fixturePackages   = ['pkg_e2epkg', 'pkg_e2eother', 'pkg_e2eblock', 'pkg_e2ecore', 'pkg_e2exss', 'pkg_e2emissing'];
$fixtureFiles      = ['files_e2ecoredir', 'files_e2etarget'];
$fixtureLibraries  = ['e2elib'];

$fixtureIds = $db->setQuery(
	$db->createQuery()
		->select($db->quoteName('extension_id'))
		->from($db->quoteName('#__extensions'))
		->where($db->quoteName('element') . ' LIKE ' . $db->quote('%e2e%'))
)->loadColumn() ?: [];

if ($fixtureIds)
{
	$idList = implode(',', array_map('intval', $fixtureIds));

	$updateSiteIds = $db->setQuery(
		'SELECT ' . $db->quoteName('update_site_id') . ' FROM ' . $db->quoteName('#__update_sites_extensions')
		. ' WHERE ' . $db->quoteName('extension_id') . ' IN (' . $idList . ')'
	)->loadColumn() ?: [];

	if ($updateSiteIds)
	{
		$siteList = implode(',', array_map('intval', $updateSiteIds));
		$db->setQuery('DELETE FROM ' . $db->quoteName('#__update_sites') . ' WHERE ' . $db->quoteName('update_site_id') . ' IN (' . $siteList . ')')->execute();
		$db->setQuery('DELETE FROM ' . $db->quoteName('#__updates') . ' WHERE ' . $db->quoteName('update_site_id') . ' IN (' . $siteList . ')')->execute();
	}

	$db->setQuery('DELETE FROM ' . $db->quoteName('#__update_sites_extensions') . ' WHERE ' . $db->quoteName('extension_id') . ' IN (' . $idList . ')')->execute();
	$db->setQuery('DELETE FROM ' . $db->quoteName('#__schemas') . ' WHERE ' . $db->quoteName('extension_id') . ' IN (' . $idList . ')')->execute();
	$db->setQuery('DELETE FROM ' . $db->quoteName('#__extensions') . ' WHERE ' . $db->quoteName('extension_id') . ' IN (' . $idList . ')')->execute();
}

$db->setQuery('DELETE FROM ' . $db->quoteName('#__menu') . ' WHERE ' . $db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_e2e%') . ' AND ' . $db->quoteName('client_id') . ' = 1')->execute();
$db->setQuery('DELETE FROM ' . $db->quoteName('#__modules') . ' WHERE ' . $db->quoteName('module') . ' LIKE ' . $db->quote('mod_e2e%'))->execute();
$db->setQuery('DELETE FROM ' . $db->quoteName('#__fields_values') . ' WHERE ' . $db->quoteName('field_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__fields') . ' WHERE ' . $db->quoteName('context') . ' LIKE ' . $db->quote('com_e2e%') . ')')->execute();
$db->setQuery('DELETE FROM ' . $db->quoteName('#__fields') . ' WHERE ' . $db->quoteName('context') . ' LIKE ' . $db->quote('com_e2e%'))->execute();
$db->setQuery('DELETE FROM ' . $db->quoteName('#__assets') . ' WHERE ' . $db->quoteName('name') . ' LIKE ' . $db->quote('com_e2e%'))->execute();

// Categories and menu items are nested sets; after raw deletes, let Joomla fix the tree.
$db->setQuery('DELETE FROM ' . $db->quoteName('#__categories') . ' WHERE ' . $db->quoteName('extension') . ' LIKE ' . $db->quote('com_e2e%'))->execute();
(new Category($db))->rebuild();
(new \Joomla\CMS\Table\Menu($db))->rebuild();
(new \Joomla\CMS\Table\Asset($db))->rebuild();

foreach ($db->getTableList() as $table)
{
	if (str_starts_with($table, $db->getPrefix() . 'e2e'))
	{
		$db->dropTable($table);
	}
}

foreach ($fixturePlugins as $element)
{
	rrmdir(JPATH_PLUGINS . '/system/' . $element);
	rrmdir(JPATH_ROOT . '/media/plg_system_' . $element);
	@unlink(JPATH_ADMINISTRATOR . '/language/en-GB/plg_system_' . $element . '.ini');
	@unlink(JPATH_ADMINISTRATOR . '/language/en-GB/plg_system_' . $element . '.sys.ini');
}

foreach (array_merge($fixtureComponents, [$fixtureGreedy]) as $element)
{
	rrmdir(JPATH_ADMINISTRATOR . '/components/' . $element);
	rrmdir(JPATH_ROOT . '/components/' . $element);
	// Joomla creates this folder even for a component with no API part, and does not remove it on
	// uninstall. Left behind, it makes the next installation an "update" that skips the install SQL.
	rrmdir(JPATH_API . '/components/' . $element);
	rrmdir(JPATH_ROOT . '/media/' . $element);
}

foreach ($fixtureModules as $element)
{
	rrmdir(JPATH_ROOT . '/modules/' . $element);
}

foreach ($fixturePackages as $element)
{
	@unlink(JPATH_MANIFESTS . '/packages/' . $element . '.xml');
	rrmdir(JPATH_MANIFESTS . '/packages/' . substr($element, 4));
}

foreach ($fixtureFiles as $element)
{
	@unlink(JPATH_MANIFESTS . '/files/' . $element . '.xml');
}

foreach ($fixtureLibraries as $element)
{
	@unlink(JPATH_MANIFESTS . '/libraries/' . $element . '.xml');
	rrmdir(JPATH_LIBRARIES . '/' . $element);
}

@unlink(JPATH_ADMINISTRATOR . '/language/overrides/en-GB.override.ini');
rrmdir(JPATH_ROOT . '/e2e_owned');
rrmdir(JPATH_ROOT . '/e2e_target');
rrmdir(JPATH_ADMINISTRATOR . '/e2e_target');
rrmdir(JPATH_ROOT . '/images/e2e_coredir');
rrmdir(JPATH_ROOT . '/tmp/e2e-traversal');
rrmdir(JPATH_ADMINISTRATOR . '/templates/e2eoverride');
rrmdir($stageDir);
mkdir($stageDir, 0755, true);

// ---------------------------------------------------------------------------
// 1. Build and install the fixture extensions.
// ---------------------------------------------------------------------------

$noScriptBody = <<<'PHP'
	public function preflight($type, $parent)
	{
		// Refuses to be uninstalled: the kind of stale script a long-lived site accumulates.
		return $type !== 'uninstall';
	}
PHP;

$plugins = [
	// Healthy. Publish / unpublish / protect / lock, and every refusal test, act on it.
	'e2etoggle'     => [],
	// Healthy. Removed by the standard Joomla uninstaller.
	'e2ejuninstall' => [],
	// Made protected AND locked after installation: NonCoreProtected, NonCoreLocked. Joomla will not
	// uninstall it; "Unprotect and Uninstall" must.
	'e2eprotected'  => [],
	// Its installation script refuses uninstallation. "Remove Script and Uninstall" must still work.
	'e2enoscript'   => ['script' => $noScriptBody],
	// Its canonical update site is disabled after installation: DisabledUpdateSite, fixable.
	'e2eupdates'    => ['updateServer' => 'https://updates.example.test/e2eupdates.xml'],
	// Its update site is pointed somewhere else after installation: WrongUpdateSite.
	'e2ewrongsite'  => ['updateServer' => 'https://updates.example.test/e2ewrongsite.xml'],
	// Media folder, language file and script deleted after installation: MissingMedia, MissingLanguage,
	// NoScript.
	'e2edamaged'    => ['media' => true, 'language' => true, 'script' => "\tpublic function postflight(\$type, \$parent)\n\t{\n\t\treturn true;\n\t}"],
	// XML manifest deleted after installation: NoXMLManifest.
	'e2enomanifest' => [],
	// Declares two files; one is deleted after installation: PartiallyInstalled.
	'e2epartial'    => ['extraFile' => true],
	// Declares a sub-folder; the FOLDER is deleted after installation: PartiallyInstalled. Plugin
	// sub-folders named by the manifest used to be ignored altogether (known issue #14).
	'e2enofolder'   => ['extraFolder' => true],
	// Its manifest is rewritten below to carry markup in several fields: stored XSS.
	'e2exss'        => [],
];

foreach ($plugins as $element => $options)
{
	$dir = "$stageDir/plg_system_$element";
	writeTree($dir, pluginSource($element, $options));
	installFromDirectory($dir);
}

// Packages. Each child plugin is zipped into the package's packages/ folder, as a real package ships.
$packages = [
	// e2echild is detached from it after installation (package_id = 0): Orphaned, adoptable. e2estray
	// is re-parented to pkg_e2eother after installation: WrongParent.
	'pkg_e2epkg'   => [['e2echild', 'e2estray'], false],
	// Exists so that e2estray has a real, wrong, package to belong to.
	'pkg_e2eother' => [['e2eotherchild'], false],
	// <blockChildUninstall>: Joomla refuses to uninstall e2eblocked on its own; "Unprotect and
	// Uninstall" is documented to lift that.
	'pkg_e2eblock' => [['e2eblocked'], true],
	// Its installed manifest is rewritten below to also claim CORE extensions as its own children.
	'pkg_e2ecore'  => [['e2ecorechild'], false],
	// Its child's #__extensions.name and its manifest are rewritten below to carry markup: stored XSS.
	'pkg_e2exss'   => [['e2exsschild'], false],
	// Its manifest is rewritten below to name a child which was never installed: MissingChildren.
	'pkg_e2emissing' => [['e2emissingchild'], false],
];

foreach ($packages as $element => [$children, $block])
{
	$dir      = "$stageDir/$element";
	$manifest = [];

	foreach ($children as $child)
	{
		$childDir = "$stageDir/child_$child";
		writeTree($childDir, pluginSource($child));
		is_dir("$dir/packages") || mkdir("$dir/packages", 0755, true);
		zipTree($childDir, "$dir/packages/plg_system_$child.zip");

		$manifest[] = ['plugin', $child, 'system', "plg_system_$child.zip"];
	}

	writeTree($dir, packageSource($element, $manifest, $block));
	installFromDirectory($dir);
}

// Components. com_e2ecomp has its admin menu rebuilt and its table dropped by tests; com_e2eforced is
// removed by Forced Uninstall, together with the category, custom field and field value it owns.
foreach ($fixtureComponents as $element)
{
	$dir = "$stageDir/$element";
	writeTree($dir, componentSource($element));
	installFromDirectory($dir);

	$table = $db->getPrefix() . substr($element, 4) . '_items';

	if (!in_array($table, $db->getTableList(), true))
	{
		throw new RuntimeException("Installing $element did not create its table $table.");
	}
}

// A component whose install SQL also names a CORE Joomla table (#__users), a table in ANOTHER
// database, and whose manifest points a <schemapath> at a different component's sql folder. Forced
// Uninstall must drop only #__e2egreedy_items. Security audit finding H2.
$dir = "$stageDir/$fixtureGreedy";
writeTree(
	$dir,
	[
		'admin/sql/install.mysql.utf8.sql'   => "CREATE TABLE IF NOT EXISTS `#__e2egreedy_items` (\n  `id` int NOT NULL AUTO_INCREMENT,\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n\nCREATE TABLE IF NOT EXISTS `#__users` (\n  `id` int NOT NULL\n);\n\nCREATE TABLE IF NOT EXISTS #__e2egreedy_bare (\n  `id` int NOT NULL\n);\n",
		'admin/sql/uninstall.mysql.utf8.sql' => "DROP TABLE IF EXISTS `#__e2egreedy_items`;\n",
		'admin/e2egreedy.php'                => "<?php\ndefined('_JEXEC') || die;\necho 'E2E component';\n",
		'site/e2egreedy.php'                 => "<?php\ndefined('_JEXEC') || die;\necho 'E2E component';\n",
		'e2egreedy.xml'                      => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="component" method="upgrade">
	<name>com_e2egreedy</name>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<install>
		<sql>
			<file driver="mysql" charset="utf8">sql/install.mysql.utf8.sql</file>
		</sql>
	</install>
	<update>
		<schemas>
			<schemapath type="mysql">../com_e2eforced/sql</schemapath>
		</schemas>
	</update>
	<files folder="site">
		<filename>e2egreedy.php</filename>
	</files>
	<administration>
		<files folder="admin">
			<filename>e2egreedy.php</filename>
			<folder>sql</folder>
		</files>
	</administration>
</extension>
XML,
	]
);
installFromDirectory($dir);

// A site module, with two instances of it placed by hand below.
$dir = "$stageDir/mod_e2emod";
writeTree($dir, moduleSource('mod_e2emod'));
installFromDirectory($dir);

// A "file" extension that claims a CORE Joomla folder (images) alongside a folder of its own
// (e2e_owned). Forced Uninstall must remove e2e_owned and must never touch images/: that is exactly
// what FilesystemOperationsTrait::isProtectedPath() exists to prevent.
$dir = "$stageDir/files_e2ecoredir";
writeTree(
	$dir,
	[
		'e2e_owned/readme.txt'            => "Owned by files_e2ecoredir\n",
		'images/e2e_coredir/marker.txt'   => "Installed by files_e2ecoredir into a core folder\n",
		'files_e2ecoredir.xml'            => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="file" method="upgrade">
	<name>files_e2ecoredir</name>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<fileset>
		<files>
			<folder>e2e_owned</folder>
			<folder>images</folder>
		</files>
	</fileset>
</extension>
XML,
	]
);
installFromDirectory($dir);

// pkg_e2emissing names a child which does not exist on the site, so one of its children resolves to no
// #__extensions row at all: MissingChildren, which is what hasMissingSubextensions() is for.
//
// The absent child is listed FIRST on purpose. getSubextensionsWithMeta() walks the declared criteria and
// the resolved extensions BY INDEX, so if the unresolved ones are dropped rather than kept as NULLs the two
// arrays stop lining up: the list truncates to one entry and the real child disappears from the package's
// contents altogether.
$missingManifest = JPATH_MANIFESTS . '/packages/pkg_e2emissing.xml';
file_put_contents(
	$missingManifest,
	str_replace(
		'<file type="plugin" id="e2emissingchild"',
		"<file type=\"plugin\" id=\"e2eabsent\" group=\"system\">plg_system_e2eabsent.zip</file>\n\t\t"
		. '<file type="plugin" id="e2emissingchild"',
		file_get_contents($missingManifest)
	)
);

// ---------------------------------------------------------------------------
// Stored XSS fixtures. Everything Onthos prints about an extension comes out of an XML manifest or the
// #__extensions table, and NOTHING filters either on the way in: Joomla's parseXMLInstallFile() does not,
// and Discover stores the manifest <name> verbatim. Security audit findings M5, M6 and M7.
// ---------------------------------------------------------------------------

// Two language overrides. They stand in for any extension's own language files: a manifest value which
// really IS a language key gets translated, and the translation itself can carry markup.
file_put_contents(
	JPATH_ADMINISTRATOR . '/language/overrides/en-GB.override.ini',
	"E2E_XSS_TRANSLATED=\"<script>E2E-XSS-TRANSLATED</script>\"\n"
	. "E2E_XSS_DESC=\"<p>E2E-XSS-DESC-KEPT</p><script>E2E-XSS-DESC</script>\"\n"
);

// The plugin's manifest carries a payload in a plain value, in a value which is a language key, and in the
// <namespace> element's `path` attribute.
$xssManifest = JPATH_PLUGINS . '/system/e2exss/e2exss.xml';
file_put_contents(
	$xssManifest,
	<<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="plugin" group="system" method="upgrade">
	<name>plg_system_e2exss</name>
	<author>E2E_XSS_TRANSLATED</author>
	<creationDate>&lt;script&gt;E2E-XSS-PLAIN&lt;/script&gt;</creationDate>
	<version>1.0.0</version>
	<description>E2E_XSS_DESC</description>
	<namespace path="&lt;script&gt;E2E-XSS-NSPATH&lt;/script&gt;">Acme\E2eXss</namespace>
	<files>
		<filename plugin="e2exss">e2exss.php</filename>
	</files>
</extension>
XML
);

// An unknown <file type>. Text::_('COM_INSTALLER_TYPE_' . $type) echoes an unknown key back verbatim.
$xssPkgManifest = JPATH_MANIFESTS . '/packages/pkg_e2exss.xml';
file_put_contents(
	$xssPkgManifest,
	str_replace(
		'</files>',
		"\t<file type=\"&lt;script&gt;E2E-XSS-TYPE&lt;/script&gt;\" id=\"e2ebogus\">x.zip</file>\n\t</files>",
		file_get_contents($xssPkgManifest)
	)
);

// Make pkg_e2ecore claim core Joomla extensions as its own children, by rewriting the manifest Joomla
// installed. This is what a site looks like after a package has been installed twice, or after a third
// party package listed extensions it does not own: Joomla itself re-parents them. A Forced Uninstall of
// the package must remove its real child and leave the core extensions alone. Security audit finding M3.
$coreClaimManifest = JPATH_MANIFESTS . '/packages/pkg_e2ecore.xml';
$coreClaimXml      = file_get_contents($coreClaimManifest);
$coreClaimXml      = str_replace(
	'</files>',
	"\t<file type=\"component\" id=\"com_content\">com_content.zip</file>\n"
	. "\t\t<file type=\"module\" id=\"mod_login\" client=\"administrator\">mod_login.zip</file>\n"
	. "\t</files>",
	$coreClaimXml
);
file_put_contents($coreClaimManifest, $coreClaimXml);

// A "file" extension whose <files> element carries target="administrator". Its entries belong to the
// ADMINISTRATOR folder, not the site root. Onthos used to ignore `target`, so a manifest like this one
// pointed it at the site's own folder of the same name. Security audit finding M2.
$dir = "$stageDir/files_e2etarget";
writeTree(
	$dir,
	[
		'e2e_target/readme.txt' => "Owned by files_e2etarget, in administrator/\n",
		'files_e2etarget.xml'   => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="file" method="upgrade">
	<name>files_e2etarget</name>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<fileset>
		<files target="administrator">
			<folder>e2e_target</folder>
		</files>
	</fileset>
</extension>
XML,
	]
);
installFromDirectory($dir);

// A same-named folder in the SITE root, which the extension does not own. If Onthos ignores `target`
// again, this is what it deletes instead of the administrator one.
writeTree(JPATH_ROOT . '/e2e_target', ['site-content.txt' => "Belongs to the site, not to files_e2etarget\n"]);

// A library. Its <files folder="src"> names the folder inside the PACKAGE the files come from; Joomla
// installs them into libraries/<libraryname>. Onthos used to treat `folder` as the destination, so this
// very common manifest pointed it at libraries/src — a CORE Joomla folder. Security audit finding M2.
$dir = "$stageDir/lib_e2elib";
writeTree(
	$dir,
	[
		'src/e2elib.php' => "<?php\ndefined('_JEXEC') || die;\n",
		'e2elib.xml'     => <<<XML
<?xml version="1.0" encoding="utf-8"?>
<extension type="library" method="upgrade">
	<name>lib_e2elib</name>
	<libraryname>e2elib</libraryname>
	<author>Onthos E2E</author>
	<creationDate>2026-01-01</creationDate>
	<version>1.0.0</version>
	<description>Onthos end-to-end fixture</description>
	<files folder="src">
		<filename>e2elib.php</filename>
	</files>
</extension>
XML,
	]
);
installFromDirectory($dir);

// Stands for everything an administrator keeps in images/: it belongs to the site, not to any
// extension, and no uninstallation may ever delete it.
writeTree(JPATH_ROOT . '/images', ['e2e-site-content.txt' => "An administrator's own upload\n"]);

// ---------------------------------------------------------------------------
// 2. Damage them, one defect each.
// ---------------------------------------------------------------------------

$ids = [];

foreach (array_merge(array_keys($plugins), ['e2echild', 'e2estray', 'e2eotherchild', 'e2eblocked', 'e2ecorechild', 'e2exsschild', 'e2emissingchild']) as $element)
{
	$ids[$element] = extensionId('plugin', $element, 'system');
}

foreach (array_merge($fixtureComponents, [$fixtureGreedy], $fixtureModules, $fixturePackages) as $element)
{
	$ids[$element] = extensionId(str_starts_with($element, 'com_') ? 'component' : (str_starts_with($element, 'mod_') ? 'module' : 'package'), $element);
}

$ids['files_e2ecoredir'] = extensionId('file', 'files_e2ecoredir');
$ids['files_e2etarget']  = extensionId('file', 'files_e2etarget');
$ids['e2elib']           = extensionId('library', 'e2elib');

foreach ($ids as $element => $id)
{
	if ($id <= 0)
	{
		throw new RuntimeException("Fixture $element was not installed.");
	}
}

setExtensionFields($ids['e2eprotected'], ['protected' => 1, 'locked' => 1]);

// The package child's name comes from #__extensions.name, which Discover writes straight from the XML
// manifest with no filtering at all. Security audit finding M7.
setExtensionFields($ids['e2exsschild'], ['name' => "<script>E2E-XSS-CHILDNAME</script>"]);

// Update sites, found through the extension's link row.
$updateSiteOf = static function (int $extensionId) use ($db): int {
	return (int) $db->setQuery(
		'SELECT ' . $db->quoteName('update_site_id') . ' FROM ' . $db->quoteName('#__update_sites_extensions')
		. ' WHERE ' . $db->quoteName('extension_id') . ' = ' . $extensionId
	)->loadResult();
};

$updatesSiteId = $updateSiteOf($ids['e2eupdates']);
$wrongSiteId   = $updateSiteOf($ids['e2ewrongsite']);

if (!$updatesSiteId || !$wrongSiteId)
{
	throw new RuntimeException('The installer did not register the fixture update sites.');
}

$site = (object) ['update_site_id' => $updatesSiteId, 'enabled' => 0];
$db->updateObject('#__update_sites', $site, 'update_site_id');

$site = (object) ['update_site_id' => $wrongSiteId, 'location' => 'https://attacker.example.test/e2ewrongsite.xml'];
$db->updateObject('#__update_sites', $site, 'update_site_id');

rrmdir(JPATH_ROOT . '/media/plg_system_e2edamaged');
@unlink(JPATH_ADMINISTRATOR . '/language/en-GB/plg_system_e2edamaged.ini');
@unlink(JPATH_PLUGINS . '/system/e2edamaged/language/en-GB/plg_system_e2edamaged.ini');
@unlink(JPATH_PLUGINS . '/system/e2edamaged/script.php');
@unlink(JPATH_PLUGINS . '/system/e2enomanifest/e2enomanifest.xml');
@unlink(JPATH_PLUGINS . '/system/e2epartial/extra.php');
rrmdir(JPATH_PLUGINS . '/system/e2enofolder/sub');

setExtensionFields($ids['e2echild'], ['package_id' => 0]);
setExtensionFields($ids['e2estray'], ['package_id' => $ids['pkg_e2eother']]);

// A Leftover: an #__extensions row whose files never existed.
$leftover = (object) [
	'package_id'     => 0,
	'name'           => 'plg_system_e2eleftover',
	'type'           => 'plugin',
	'element'        => 'e2eleftover',
	'folder'         => 'system',
	'client_id'      => 0,
	'enabled'        => 0,
	'access'         => 1,
	'protected'      => 0,
	'locked'         => 0,
	'manifest_cache' => json_encode(['name' => 'plg_system_e2eleftover', 'type' => 'plugin', 'version' => '1.0.0', 'author' => 'Onthos E2E']),
	'params'         => '{}',
	'custom_data'    => '',
	'ordering'       => 0,
	'state'          => 0,
];
$db->insertObject('#__extensions', $leftover, 'extension_id');
$ids['e2eleftover'] = (int) $leftover->extension_id;

// A Discovered extension: its files are on disk, its row has state -1, exactly what Joomla's Discover
// leaves behind.
writeTree(JPATH_PLUGINS . '/system/e2ediscovered', pluginSource('e2ediscovered'));
$discovered = (object) [
	'package_id'     => 0,
	'name'           => 'plg_system_e2ediscovered',
	'type'           => 'plugin',
	'element'        => 'e2ediscovered',
	'folder'         => 'system',
	'client_id'      => 0,
	'enabled'        => 0,
	'access'         => 1,
	'protected'      => 0,
	'locked'         => 0,
	'manifest_cache' => json_encode(['name' => 'plg_system_e2ediscovered', 'type' => 'plugin', 'version' => '1.0.0']),
	'params'         => '{}',
	'custom_data'    => '',
	'ordering'       => 0,
	'state'          => -1,
];
$db->insertObject('#__extensions', $discovered, 'extension_id');
$ids['e2ediscovered'] = (int) $discovered->extension_id;

// Two instances of the module, unpublished so they never render.
$moduleInstances = [];

foreach (['E2E module instance A', 'E2E module instance B'] as $title)
{
	$module = (object) [
		'title'     => $title,
		'note'      => '',
		'content'   => '',
		'ordering'  => 0,
		'position'  => 'sidebar-right',
		'published' => 0,
		'module'    => 'mod_e2emod',
		'access'    => 1,
		'showtitle' => 1,
		'params'    => '{}',
		'client_id' => 0,
		'language'  => '*',
	];
	$db->insertObject('#__modules', $module, 'id');
	$moduleInstances[] = (int) $module->id;
}

// What com_e2eforced owns beyond its files: a category, a custom field and a value of that field.
$category = new Category($db);
$category->setLocation(1, 'last-child');

if (!$category->save([
	'title'     => 'E2E forced category',
	'alias'     => 'e2e-forced-category',
	'extension' => 'com_e2eforced',
	'published' => 1,
	'access'    => 1,
	'language'  => '*',
	'params'    => '{}',
	'metadata'  => '{}',
	'description' => '',
	'metadesc'  => '',
	'metakey'   => '',
]))
{
	throw new RuntimeException('Could not create the fixture category: ' . $category->getError());
}

// Saved through com_fields' own Table, as the Fields manager would, so it gets its asset like any
// real custom field does.
$field = $app->bootComponent('com_fields')->getMVCFactory()->createTable('Field', 'Administrator');

if (!$field->save([
	'context'       => 'com_e2eforced.thing',
	'group_id'      => 0,
	'title'         => 'E2E forced field',
	'name'          => 'e2e-forced-field',
	'label'         => 'E2E forced field',
	'default_value' => '',
	'type'          => 'text',
	'note'          => '',
	'description'   => '',
	'state'         => 1,
	'required'      => 0,
	'params'        => '{}',
	'fieldparams'   => '{}',
	'language'      => '*',
	'access'        => 1,
]))
{
	throw new RuntimeException('Could not create the fixture custom field: ' . $field->getError());
}

$fieldValue = (object) ['field_id' => (int) $field->id, 'item_id' => '1', 'value' => 'e2e'];
$db->insertObject('#__fields_values', $fieldValue);

// ---------------------------------------------------------------------------
// 3. Files the layout-traversal tests look for. The same sentinel template is planted twice: where
//    a VALID `template:layout` value legitimately makes Joomla look (the positive control), and
//    outside the templates folder, where only a traversal could reach it.
// ---------------------------------------------------------------------------

$sentinel = "<?php\ndefined('_JEXEC') || die;\necho 'E2E-SENTINEL-%s';\n";
writeTree(JPATH_ADMINISTRATOR . '/templates/e2eoverride/html/com_onthos/item', ['default.php' => sprintf($sentinel, 'OVERRIDE')]);
writeTree(JPATH_ROOT . '/tmp/e2e-traversal/html/com_onthos/item', ['default.php' => sprintf($sentinel, 'TRAVERSAL')]);

// ---------------------------------------------------------------------------
// 4. The ACL user matrix.
// ---------------------------------------------------------------------------

function ensureGroup(string $title, int $parentId): int
{
	$db    = db();
	$query = $db->createQuery()
		->select($db->quoteName('id'))
		->from($db->quoteName('#__usergroups'))
		->where($db->quoteName('title') . ' = :title')
		->bind(':title', $title);

	$existing = $db->setQuery($query)->loadResult();

	if ($existing)
	{
		return (int) $existing;
	}

	$table = new Usergroup($db);

	if (!$table->save(['title' => $title, 'parent_id' => $parentId]))
	{
		throw new RuntimeException(sprintf('Could not create user group "%s": %s', $title, $table->getError()));
	}

	return (int) $table->id;
}

function ensureUser(string $username, string $name, string $email, string $password, array $groupIds): int
{
	$db    = db();
	$query = $db->createQuery()
		->select($db->quoteName('id'))
		->from($db->quoteName('#__users'))
		->where($db->quoteName('username') . ' = :username')
		->bind(':username', $username);

	$existing = (int) ($db->setQuery($query)->loadResult() ?: 0);
	$user     = new User($existing ?: null);

	$data = [
		'id'        => $existing,
		'name'      => $name,
		'username'  => $username,
		'email'     => $email,
		'password'  => $password,
		'password2' => $password,
		'groups'    => array_values(array_map('intval', $groupIds)),
		'block'     => 0,
	];

	if (!$user->bind($data) || !$user->save())
	{
		throw new RuntimeException(sprintf('Could not save user "%s": %s', $username, $user->getError()));
	}

	return (int) $user->id;
}

/**
 * Merge an action grant into an asset's rules. Replacing an asset's rules wholesale would silently
 * revoke whatever else it grants — on the root asset, every global privilege on the site.
 */
function grantAction(string $assetName, string $action, int $groupId): void
{
	$db    = db();
	$rules = $db->setQuery(
		$db->createQuery()
			->select($db->quoteName('rules'))
			->from($db->quoteName('#__assets'))
			->where($db->quoteName('name') . ' = :name')
			->bind(':name', $assetName)
	)->loadResult();

	if ($rules === null)
	{
		throw new RuntimeException(sprintf('No asset named "%s". Is the component installed?', $assetName));
	}

	$rules                    = json_decode((string) $rules, true) ?: [];
	$rules[$action]           = $rules[$action] ?? [];
	$rules[$action][$groupId] = 1;

	$encoded = json_encode($rules);

	$db->setQuery(
		$db->createQuery()
			->update($db->quoteName('#__assets'))
			->set($db->quoteName('rules') . ' = :rules')
			->where($db->quoteName('name') . ' = :name')
			->bind(':rules', $encoded)
			->bind(':name', $assetName)
	)->execute();
}

// A child of Registered, which holds no back-end privilege of its own, so nothing is inherited.
$groups = ['managers' => ensureGroup('E2E Onthos Managers', 2)];

grantAction('root.1', 'core.login.admin', $groups['managers']);
grantAction('com_onthos', 'core.manage', $groups['managers']);
grantAction('com_onthos', 'core.admin', $groups['managers']);
grantAction('com_onthos', 'core.options', $groups['managers']);

$users = [
	'manager' => ensureUser('e2e_manager', 'E2E Onthos Manager', 'manager@example.test', $password, [2, $groups['managers']]),
];

// What the site's own ACL now says. Recorded, not assumed: HarnessTest asserts it.
Access::clearStatics();

$authorise = [];

foreach ($users as $role => $id)
{
	$user = new User($id);

	$authorise[$role] = [
		'core.login.admin'        => (bool) $user->authorise('core.login.admin'),
		'core.admin (global)'     => (bool) $user->authorise('core.admin'),
		'core.admin (com_onthos)' => (bool) $user->authorise('core.admin', 'com_onthos'),
		'core.manage'             => (bool) $user->authorise('core.manage', 'com_onthos'),
	];
}

// ---------------------------------------------------------------------------
// Manifest.
// ---------------------------------------------------------------------------

$manifest = [
	'joomla'          => JVERSION,
	'php'             => PHP_VERSION,
	'extensions'      => $ids,
	'moduleInstances' => $moduleInstances,
	'categoryId'      => (int) $category->id,
	'fieldId'         => (int) $field->id,
	'groups'          => $groups,
	'users'           => $users,
	'usernames'       => ['manager' => 'e2e_manager'],
	'authorise'       => $authorise,
];

if (file_put_contents(__DIR__ . '/e2e-manifest.json', json_encode($manifest, JSON_PRETTY_PRINT)) === false)
{
	fwrite(STDERR, "Could not write e2e-manifest.json\n");

	exit(1);
}

rrmdir($stageDir);

echo "Provisioned.\n";
