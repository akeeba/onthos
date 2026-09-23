<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Bootstrap for the unit test suite.
 *
 * The suite boots no Joomla and opens no database connection. It registers its own PSR-4 autoloader
 * for the component's namespace, loads the component's own Composer autoloader when it is present
 * (greenlion/php-sql-parser, needed only by the table-name extraction tests), and loads a small set
 * of Joomla symbol stubs.
 *
 * @see UnitTest/Stubs/joomla-stubs.php for what is stubbed, and why the list is deliberately short.
 */

// Required by every component file, each of which guards against direct web access.
define('_JEXEC', 1);

$repositoryRoot = \dirname(__DIR__);

/**
 * A disposable, per-run fake site root.
 *
 * The filesystem helpers under test resolve and test paths relative to JPATH_ROOT, and the tests build
 * real files, folders and symlinks there. They must never point anywhere that matters — least of all
 * at the checkout itself.
 */
$fakeSiteRoot = sys_get_temp_dir() . '/onthos-unittest-' . getmypid();

define('IS_WIN', false);
define('JPATH_ROOT', $fakeSiteRoot);
define('JPATH_BASE', $fakeSiteRoot . '/administrator');
define('JPATH_SITE', $fakeSiteRoot);
define('JPATH_PUBLIC', $fakeSiteRoot);
define('JPATH_ADMINISTRATOR', $fakeSiteRoot . '/administrator');
define('JPATH_API', $fakeSiteRoot . '/api');
define('JPATH_PLUGINS', $fakeSiteRoot . '/plugins');
define('JPATH_LIBRARIES', $fakeSiteRoot . '/libraries');
define('JPATH_CLI', $fakeSiteRoot . '/cli');
define('JPATH_CONFIGURATION', $fakeSiteRoot);
define('JPATH_THEMES', $fakeSiteRoot . '/administrator/templates');
define('JPATH_MANIFESTS', JPATH_ADMINISTRATOR . '/manifests');
define('JPATH_CACHE', $fakeSiteRoot . '/administrator/cache');

// An in-range Joomla version. VersionLimits compares against it; tests move the limits, not this.
define('JVERSION', '6.1.0');
define('JDEBUG', false);

// Where the repository lives, for the structural tests that read the shipped source tree.
define('ONTHOS_UNITTEST_REPO', $repositoryRoot);

@mkdir(JPATH_CACHE, 0777, true);

register_shutdown_function(
	static function () use ($fakeSiteRoot): void {
		if (!is_dir($fakeSiteRoot))
		{
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($fakeSiteRoot, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $file)
		{
			$file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
		}

		@rmdir($fakeSiteRoot);
	}
);

/**
 * PSR-4 autoloader for the component namespace and the suite's own classes.
 *
 * The namespace does not mirror the directory name: `backend/src` maps to `…\Administrator\`.
 */
spl_autoload_register(
	static function (string $class) use ($repositoryRoot): void {
		static $prefixes = [
			'Akeeba\\Component\\Onthos\\Administrator\\' => '/component/backend/src',
			'Akeeba\\Onthos\\UnitTest\\'                 => '/UnitTest',
		];

		foreach ($prefixes as $prefix => $directory)
		{
			if (strncmp($class, $prefix, \strlen($prefix)) !== 0)
			{
				continue;
			}

			$relative = substr($class, \strlen($prefix));
			$file     = $repositoryRoot . $directory . '/' . str_replace('\\', '/', $relative) . '.php';

			if (is_file($file))
			{
				require_once $file;
			}

			return;
		}
	}
);

// The component's own runtime dependency (greenlion/php-sql-parser). Absent until `composer install`.
if (is_file($repositoryRoot . '/component/backend/vendor/autoload.php'))
{
	require_once $repositoryRoot . '/component/backend/vendor/autoload.php';
}

// Minimal Joomla symbol stubs, so component classes that reference the CMS can be loaded.
require_once __DIR__ . '/Stubs/joomla-stubs.php';

ini_set('display_errors', '1');
error_reporting(E_ALL);

@date_default_timezone_set('UTC');
