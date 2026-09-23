<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Model;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Helper\DbQuery;
use DirectoryIterator;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Adapter\PackageAdapter;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\MVC\Model\BaseModel;
use Joomla\CMS\Table\Extension;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use RuntimeException;
use Throwable;

/**
 * Everything which has to happen on installation and upgrade, beyond what Joomla!'s installer does.
 *
 * Joomla!'s extensions installer only removes the top-level files and folders named in the XML manifest.
 * Anything deeper, and anything which simply stopped being shipped, stays on disk for ever. It also leaves
 * an extension installed through Discover with no package to belong to. This model closes both gaps.
 *
 * It follows the shape used by the other Akeeba components (ATS, Admin Tools), deliberately: the same method
 * names, the same `runIsolated()` sequencing, and the same `UpgradeHandler` directory for one-off migration
 * steps. Onthos does not need most of it yet — it ships a single component, has no Pro edition and no
 * predecessor package — so those parts are present but empty, and documented as such.
 *
 * @since  1.1.0
 */
#[\AllowDynamicProperties]
class UpgradeModel extends BaseModel implements DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * Relative directory holding the one-off upgrade handlers.
	 *
	 * @since 1.1.0
	 */
	private const CUSTOM_HANDLERS_DIRECTORY = 'UpgradeHandler';

	/**
	 * The name of the package this component ships in.
	 *
	 * @since 1.1.0
	 */
	private const PACKAGE_NAME = 'pkg_onthos';

	/**
	 * Extensions to enable on a NEW INSTALLATION only.
	 *
	 * Empty: the package ships one component and no plugins. Kept so that adding a plugin later is a one-line
	 * change here rather than a new mechanism.
	 *
	 * @var   string[]
	 * @since 1.1.0
	 */
	private const ENABLE_EXTENSIONS = [];

	/**
	 * Extensions to enable on EVERY installation and upgrade.
	 *
	 * @var   string[]
	 * @since 1.1.0
	 */
	private const ALWAYS_ENABLE_EXTENSIONS = [];

	/**
	 * Extensions which must always be uninstalled, whatever the package contains.
	 *
	 * @var   string[]
	 * @since 1.1.0
	 */
	private const REMOVE_EXTENSIONS = [];

	/**
	 * Where the bundled SQL parser is installed, relative to the site's root.
	 *
	 * @since 1.1.0
	 */
	private const PARSER_PATH = 'administrator/components/com_onthos/vendor/greenlion/php-sql-parser/';

	/**
	 * Files and folders which used to ship with Onthos and must be removed from sites which already have them.
	 *
	 * Paths are relative to the site's root.
	 *
	 * @var   array{files: string[], folders: string[]}
	 * @since 1.1.0
	 */
	private const REMOVE_FROM_ALL_VERSIONS = [
		'files'   => [
			/**
			 * A dead error handler template, never reachable, which dumped $_COOKIE, $_REQUEST, the whole
			 * session (including the form token), php_uname() and phpinfo() sections, and invited the user to
			 * send the lot to support. Security audit finding L4.
			 */
			'administrator/components/com_onthos/tmpl/commontemplates/errorhandler.php',

			/**
			 * The development leftovers of greenlion/php-sql-parser, which used to be installed wholesale
			 * with the library. Security audit finding M8; the build now ships an allow-list, but a site
			 * installed before that still has all of it sitting in a web-reachable folder.
			 */
			self::PARSER_PATH . '.buildpath',
			self::PARSER_PATH . '.eclipse-PHP-formatter.xml',
			self::PARSER_PATH . '.gitignore',
			self::PARSER_PATH . '.gitmodules',
			self::PARSER_PATH . '.phpunit.result.cache',
			self::PARSER_PATH . '.project',
			self::PARSER_PATH . '.travis.yml',
			self::PARSER_PATH . 'README.md',
			self::PARSER_PATH . 'composer.json',
			self::PARSER_PATH . 'phpunit.xml',
			self::PARSER_PATH . 'runtest.sh',
		],
		'folders' => [
			// As above. tests/ alone is 476 files, including a bootstrap which unserialize()s fixtures.
			self::PARSER_PATH . 'tests',
			self::PARSER_PATH . 'examples',
			self::PARSER_PATH . 'wiki',
			self::PARSER_PATH . 'libs',
			self::PARSER_PATH . '.github',
			self::PARSER_PATH . '.settings',
		],
	];

	/**
	 * Cache of extension names to IDs, so the database is not asked the same question twice.
	 *
	 * @var   array<string, int|null>
	 * @since 1.1.0
	 */
	private array $extensionIds = [];

	/**
	 * The loaded one-off upgrade handlers, keyed by class name.
	 *
	 * @var   array<string, object>
	 * @since 1.1.0
	 */
	private array $customHandlers = [];

	/**
	 * Prepare the model. Called by the installer script after the database has been set.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	public function init(): void
	{
		$this->loadCustomHandlers();
	}

	/**
	 * Handles the package's post-flight routine.
	 *
	 * @param   string               $type    install, uninstall, discover_install or update.
	 * @param   PackageAdapter|null  $parent  The object responsible for running this script, if any.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	public function postflight(string $type, ?PackageAdapter $parent = null): bool
	{
		switch ($type)
		{
			// Brand new installation (regular or through Discover)
			case 'install':
			case 'discover_install':
				$this->runIsolated(
					[
						'uninstallExtensions',
						'publishExtensionsOnInstall',
						'publishExtensionsAlways',
						'removeObsoleteFiles',
						'adoptMyExtensions',
					]
				);

				$this->runCustomHandlerEvent('onInstall', $type, $parent);
				break;

			// Uninstallation
			case 'uninstall':
				$this->runCustomHandlerEvent('onUninstall', $type, $parent);
				break;

			// Update to a new version
			case 'update':
			default:
				$this->runIsolated(
					[
						'removeObsoleteFiles',
						'publishExtensionsAlways',
						'uninstallExtensions',
						'adoptMyExtensions',
					]
				);

				$this->runCustomHandlerEvent('onUpdate', $type, $parent);
				break;
		}

		return true;
	}

	/**
	 * Runs an event across every loaded upgrade handler.
	 *
	 * Deliberately public, so a handler can call back into it.
	 *
	 * @param   string  $eventName     The name of the event to run.
	 * @param   mixed   ...$arguments  Arguments to the event.
	 *
	 * @return  array  The results of the handlers which implemented it.
	 * @since   1.1.0
	 */
	public function runCustomHandlerEvent(string $eventName, ...$arguments): array
	{
		$result = [];

		foreach ($this->customHandlers as $handler)
		{
			if (!method_exists($handler, $eventName))
			{
				continue;
			}

			try
			{
				$result[] = $handler->{$eventName}(...$arguments);
			}
			catch (Throwable $e)
			{
				if (defined('JDEBUG') && JDEBUG)
				{
					Factory::getApplication()->enqueueMessage($e->getMessage());
				}
			}
		}

		return $result;
	}

	/**
	 * Returns the extension ID for a Joomla! extension, given its name.
	 *
	 * Deliberately public so that upgrade handlers can use it without reimplementing it.
	 *
	 * @param   string  $extension  The extension name, e.g. `plg_system_example`.
	 *
	 * @return  int|null  NULL when there is no such extension.
	 * @since   1.1.0
	 */
	public function getExtensionId(string $extension): ?int
	{
		if (array_key_exists($extension, $this->extensionIds))
		{
			return $this->extensionIds[$extension];
		}

		$this->extensionIds[$extension] = null;

		$criteria = $this->extensionNameToCriteria($extension);

		if (empty($criteria))
		{
			return null;
		}

		$db    = $this->getDatabase();
		$query = DbQuery::create($db)
			->select($db->quoteName('extension_id'))
			->from($db->quoteName('#__extensions'));

		/**
		 * bind() takes its value BY REFERENCE and keeps that reference until the query runs. Binding the
		 * foreach variable directly would make every placeholder alias it, so they would all end up holding
		 * the last value. Each bind therefore gets its own variable, which outlives the loop.
		 */
		$bindValues = [];

		foreach ($criteria as $key => $value)
		{
			$bindValues[$key] = $value;
			$type             = is_int($value) ? ParameterType::INTEGER : ParameterType::STRING;

			$query->where($db->quoteName($key) . ' = :' . $key)
				->bind(':' . $key, $bindValues[$key], $type);
		}

		try
		{
			$this->extensionIds[$extension] = ((int) $db->setQuery($query)->loadResult()) ?: null;
		}
		catch (RuntimeException)
		{
			return null;
		}

		return $this->extensionIds[$extension];
	}

	/**
	 * Make the package adopt the extensions it ships.
	 *
	 * Sets `package_id` on the rows of the extensions this package declares, so that installing one of them
	 * through Discover does not leave it orphaned — the very condition Onthos itself reports.
	 *
	 * @return  void
	 * @since   1.1.0
	 * @noinspection PhpUnused
	 */
	public function adoptMyExtensions(): void
	{
		$packageId = $this->getExtensionId(self::PACKAGE_NAME);

		if (empty($packageId))
		{
			return;
		}

		$extensionIDs = array_values(
			array_filter(array_map($this->getExtensionId(...), $this->getExtensionsFromPackage()))
		);

		if (empty($extensionIDs))
		{
			return;
		}

		$db    = $this->getDatabase();
		$query = DbQuery::create($db)
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('package_id') . ' = :package_id')
			->whereIn($db->quoteName('extension_id'), $extensionIDs, ParameterType::INTEGER)
			->bind(':package_id', $packageId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * Enable the extensions which must be enabled on every installation and upgrade.
	 *
	 * @return  void
	 * @since   1.1.0
	 * @noinspection PhpUnused
	 */
	protected function publishExtensionsAlways(): void
	{
		$this->publishExtensionsOnInstall(self::ALWAYS_ENABLE_EXTENSIONS);
	}

	/**
	 * Enable a list of extensions.
	 *
	 * @param   array<string>|null  $extensionsList  The extensions to enable; the install-time list by default.
	 *
	 * @return  void
	 * @since   1.1.0
	 * @noinspection PhpUnused
	 */
	protected function publishExtensionsOnInstall(?array $extensionsList = null): void
	{
		$extensionsList = $extensionsList ?? self::ENABLE_EXTENSIONS;
		$extensionIDs   = array_values(array_filter(array_map($this->getExtensionId(...), $extensionsList)));

		if (empty($extensionIDs))
		{
			return;
		}

		$db    = $this->getDatabase();
		$query = DbQuery::create($db)
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('enabled') . ' = 1')
			->whereIn($db->quoteName('extension_id'), $extensionIDs, ParameterType::INTEGER);

		try
		{
			$db->setQuery($query)->execute();
		}
		catch (RuntimeException)
		{
			// Not being able to enable an extension is not a reason to fail the installation.
		}
	}

	/**
	 * Uninstall the extensions which must always be removed.
	 *
	 * @return  void
	 * @since   1.1.0
	 * @noinspection PhpUnused
	 */
	protected function uninstallExtensions(): void
	{
		foreach (self::REMOVE_EXTENSIONS as $extension)
		{
			$this->uninstallExtension($extension);
		}
	}

	/**
	 * Remove obsolete files and folders.
	 *
	 * Joomla!'s installer only removes the top-level files and folders named in the XML manifest. Anything
	 * deeper, and anything which has simply stopped being shipped, is left behind for ever.
	 *
	 * @return  void
	 * @since   1.1.0
	 * @noinspection PhpUnused
	 */
	protected function removeObsoleteFiles(): void
	{
		foreach (self::REMOVE_FROM_ALL_VERSIONS['files'] as $relativePath)
		{
			$path = JPATH_ROOT . '/' . $relativePath;

			if (!@is_file($path) || $this->isUnderSymlink($path))
			{
				continue;
			}

			if (function_exists('opcache_invalidate'))
			{
				@opcache_invalidate($path, true);
			}

			try
			{
				File::delete($path);
			}
			catch (Throwable)
			{
				// Swallow: a leftover we could not remove is not a reason to fail the installation.
			}
		}

		foreach (self::REMOVE_FROM_ALL_VERSIONS['folders'] as $relativePath)
		{
			$path = JPATH_ROOT . '/' . $relativePath;

			if (!@is_dir($path) || $this->isUnderSymlink($path))
			{
				continue;
			}

			try
			{
				Folder::delete($path);
			}
			catch (Throwable)
			{
				// Swallow, as above.
			}
		}
	}

	/**
	 * Is there a symbolic link between the site's root and this path?
	 *
	 * Developers symlink extensions from their working copies into test sites. Deleting through such a link
	 * would delete files from the repository itself. The site's root may be a symlink on plenty of hosts, so
	 * the walk stops there.
	 *
	 * @param   string  $path  The path to check.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function isUnderSymlink(string $path): bool
	{
		$root = rtrim(JPATH_ROOT, '/\\');

		for ($current = rtrim($path, '/\\'); strlen($current) > strlen($root); $current = dirname($current))
		{
			if (@is_link($current))
			{
				return true;
			}

			if (dirname($current) === $current)
			{
				break;
			}
		}

		return false;
	}

	/**
	 * The extensions this package declares in its manifest.
	 *
	 * @return  array<string>
	 * @since   1.1.0
	 */
	private function getExtensionsFromPackage(): array
	{
		$manifest = JPATH_MANIFESTS . '/packages/' . self::PACKAGE_NAME . '.xml';

		if (!@is_file($manifest) || !@is_readable($manifest))
		{
			return [];
		}

		try
		{
			$xml = @simplexml_load_file($manifest);
		}
		catch (Throwable)
		{
			return [];
		}

		if (!$xml instanceof \SimpleXMLElement)
		{
			return [];
		}

		$ret = [];

		foreach ($xml->xpath('//files/file') as $fileNode)
		{
			$name = $this->xmlNodeToExtensionName($fileNode);

			if ($name !== null)
			{
				$ret[] = $name;
			}
		}

		return $ret;
	}

	/**
	 * Convert a package manifest's `<file>` node into an extension name.
	 *
	 * @param   \SimpleXMLElement  $fileNode  The node to convert.
	 *
	 * @return  string|null  NULL when the node does not describe a usable extension.
	 * @since   1.1.0
	 */
	private function xmlNodeToExtensionName(\SimpleXMLElement $fileNode): ?string
	{
		$type    = (string) $fileNode->attributes()->type;
		$element = (string) $fileNode->attributes()->id;

		if ($type === '' || $element === '')
		{
			return null;
		}

		return match ($type)
		{
			'component', 'file', 'package' => $element,
			'library'                      => 'lib_' . $element,
			'plugin'                       => 'plg_' . ((string) $fileNode->attributes()->group) . '_' . $element,
			'module'                       => ((string) $fileNode->attributes()->client === 'administrator' ? 'a' : '')
				. $element,
			default                        => null,
		};
	}

	/**
	 * Turn an extension name into the `#__extensions` criteria which identify it.
	 *
	 * @param   string  $extensionName  The extension name, e.g. `plg_system_example` or `amod_foo`.
	 *
	 * @return  array<string, int|string>
	 * @since   1.1.0
	 */
	private function extensionNameToCriteria(string $extensionName): array
	{
		$parts = explode('_', $extensionName, 3);

		return match ($parts[0])
		{
			'pkg'  => ['type' => 'package', 'element' => $extensionName],
			'com'  => ['type' => 'component', 'element' => $extensionName],
			'plg'  => ['type' => 'plugin', 'folder' => $parts[1] ?? '', 'element' => $parts[2] ?? ''],
			'mod'  => ['type' => 'module', 'element' => $extensionName, 'client_id' => 0],
			// That is how an administrator module is written in these lists.
			'amod' => ['type' => 'module', 'element' => substr($extensionName, 1), 'client_id' => 1],
			'file' => ['type' => 'file', 'element' => $extensionName],
			'lib'  => ['type' => 'library', 'element' => $parts[1] ?? ''],
			default => [],
		};
	}

	/**
	 * Uninstall an extension by name.
	 *
	 * @param   string  $extension  The extension to remove.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function uninstallExtension(string $extension): bool
	{
		$eid = $this->getExtensionId($extension);

		if (empty($eid))
		{
			return false;
		}

		$db    = $this->getDatabase();
		$row   = new Extension($db);

		$row->load($eid);

		// Clear the protected and locked flags, or Joomla! will refuse to remove it.
		$row->protected = 0;

		if (property_exists($row, 'locked'))
		{
			$row->locked = 0;
		}

		$row->store();

		try
		{
			return (new Installer())->uninstall($row->type, $eid);
		}
		catch (Throwable)
		{
			return false;
		}
	}

	/**
	 * Load the one-off upgrade handlers from the UpgradeHandler directory.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	private function loadCustomHandlers(): void
	{
		$this->customHandlers = [];

		$handlerNamespace = __NAMESPACE__ . '\\' . self::CUSTOM_HANDLERS_DIRECTORY;
		$targetDirectory  = __DIR__ . '/' . self::CUSTOM_HANDLERS_DIRECTORY;

		if (!@is_dir($targetDirectory))
		{
			return;
		}

		/** @var DirectoryIterator $entry */
		foreach (new DirectoryIterator($targetDirectory) as $entry)
		{
			if ($entry->isDot() || $entry->isDir() || $entry->getExtension() !== 'php')
			{
				continue;
			}

			$bareName = basename($entry->getFilename(), '.php');

			/**
			 * Some hosts rename files with a numeric suffix, turning FooBar.php into FooBar.01.php. Both have
			 * the bare name "FooBar", but only one of them has a canonical one. Renamed files are never loaded.
			 */
			if ($bareName !== preg_replace('/[^A-Z_]/i', '', $bareName))
			{
				continue;
			}

			if (array_key_exists($bareName, $this->customHandlers))
			{
				continue;
			}

			require_once $entry->getPathname();

			$classFQN = $handlerNamespace . '\\' . $bareName;

			if (!class_exists($classFQN, false))
			{
				continue;
			}

			$this->customHandlers[$bareName] = new $classFQN($this, $this->getDatabase());
		}
	}

	/**
	 * Run a list of this object's methods, carrying on past any which throws.
	 *
	 * One failing step must never abort an installation, and must never stop the steps after it from running.
	 *
	 * @param   array<string>  $methodNames  The methods to run, in order.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	private function runIsolated(array $methodNames): void
	{
		foreach ($methodNames as $methodName)
		{
			try
			{
				$this->{$methodName}();
			}
			catch (Throwable)
			{
				// No problem. Move on to the next step.
			}
		}
	}
}
