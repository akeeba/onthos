<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

// Protect from unauthorized access
defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Model\UpgradeModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

class Pkg_OnthosInstallerScript extends InstallerScript
{
	protected $minimumPhp = '8.1.0';

	protected $maximumPhp = '8.7';

	protected $minimumJoomla = '5.4.0';

	protected $maximumJoomla = '6.3';

	protected $allowDowngrades = true;

	public function preflight($type, $parent)
	{
		if (!parent::preflight($type, $parent))
		{
			return false;
		}

		// Check for the maximum PHP version before continuing
		$maxPhp = !empty($this->maximumPhp) ? trim($this->maximumPhp) : null;

		if (!empty($maxPhp) && version_compare(PHP_VERSION, $maxPhp, 'ge'))
		{
			Log::add(
				sprintf('This extension supports PHP versions lower than %s. Your server has a newer PHP version (%s) which has not been tested with it. The installation cannot proceed.', $maxPhp, PHP_VERSION),
				Log::WARNING,
				'jerror'
			);

			return false;
		}

		// Check for the maximum Joomla version before continuing
		$maxJoomla = !empty($this->maximumJoomla) ? trim($this->maximumJoomla) : null;

		if (!empty($maxJoomla) && version_compare(JVERSION, $maxJoomla, 'ge'))
		{
			Log::add(
				sprintf('This extension supports Joomla! versions lower than %s. Your site has a newer Joomla! version (%s) which has not been tested with it. The installation cannot proceed.', $maxJoomla, JVERSION),
				Log::WARNING,
				'jerror'
			);

			return false;
		}

		return true;
	}

	function postflight($type, $parent)
	{
		// Do not run on uninstall.
		if ($type === 'uninstall')
		{
			return true;
		}

		// Forcibly create the autoload_psr4.php file afresh.
		if (class_exists(JNamespacePsr4Map::class))
		{
			try
			{
				$nsMap = new JNamespacePsr4Map();

				@clearstatcache(JPATH_CACHE . '/autoload_psr4.php');

				if (function_exists('opcache_invalidate'))
				{
					@opcache_invalidate(JPATH_CACHE . '/autoload_psr4.php');
				}

				@clearstatcache(JPATH_CACHE . '/autoload_psr4.php');
				$nsMap->create();

				if (function_exists('opcache_invalidate'))
				{
					@opcache_invalidate(JPATH_CACHE . '/autoload_psr4.php');
				}

				$nsMap->load();
			}
			catch (\Throwable $e)
			{
				// In case of failure, just try to delete the old autoload_psr4.php file
				if (function_exists('opcache_invalidate'))
				{
					@opcache_invalidate(JPATH_CACHE . '/autoload_psr4.php');
				}

				@unlink(JPATH_CACHE . '/autoload_psr4.php');
				@clearstatcache(JPATH_CACHE . '/autoload_psr4.php');
			}
		}

		$this->invalidateFiles();

		// Enable the quick icon plugin on first installation. Joomla installs every non-editor plugin
		// disabled; without this step the dashboard icon would never appear out of the box. On update we
		// respect the user's choice in case they disabled it on purpose.
		if (\in_array($type, ['install', 'discover_install'], true))
		{
			$this->enableQuickIconPlugin();
		}

		$model = $this->getUpgradeModel();

		if ($model === null)
		{
			return true;
		}

		try
		{
			return $model->postflight($type, $parent);
		}
		catch (Throwable)
		{
			// A failing upgrade step must never abort the installation.
			return true;
		}
	}

	/**
	 * Load the component's UpgradeModel, which does everything Joomla!'s installer does not.
	 *
	 * @return  UpgradeModel|null  NULL when it cannot be loaded, e.g. during a first installation whose files
	 *                             are not on disk yet.
	 * @since   1.1.0
	 */
	private function getUpgradeModel(): ?UpgradeModel
	{
		$filePath = JPATH_ADMINISTRATOR . '/components/com_onthos/src/Model/UpgradeModel.php';

		// Make sure the version just installed is the one we load, whatever OPcache thinks.
		if (function_exists('opcache_invalidate'))
		{
			@opcache_invalidate($filePath, true);
		}

		if (!class_exists(UpgradeModel::class))
		{
			if (!@is_file($filePath) || !@is_readable($filePath))
			{
				return null;
			}

			/** @noinspection PhpIncludeInspection */
			include_once $filePath;
		}

		if (!class_exists(UpgradeModel::class))
		{
			return null;
		}

		try
		{
			$model = new UpgradeModel();
			$model->setDatabase(Factory::getContainer()->get(DatabaseInterface::class));
			$model->init();

			return $model;
		}
		catch (Throwable)
		{
			return null;
		}
	}

	/**
	 * Enable the quick icon plugin which ships with this package.
	 *
	 * @return  void
	 * @since   1.2.0
	 */
	private function enableQuickIconPlugin(): void
	{
		try
		{
			$db    = Factory::getContainer()->get(DatabaseInterface::class);
			$query = $db->getQuery(true)
				->update($db->quoteName('#__extensions'))
				->set($db->quoteName('enabled') . ' = 1')
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('quickicon'))
				->where($db->quoteName('element') . ' = ' . $db->quote('onthos'));

			$db->setQuery($query)->execute();
		}
		catch (Throwable $e)
		{
			// A plugin which starts out disabled is an inconvenience, never a reason to fail the install.
			Log::add(
				sprintf('Could not enable the Onthos quick icon plugin (%s). Enable it manually from System, Plugins.', $e->getMessage()),
				Log::WARNING,
				'jerror'
			);
		}
	}

	private function invalidateFiles()
	{
		$extensionsFromPackage = $this->invF_getExtensionsFromManifest($this->invF_getManifestXML(__CLASS__));

		foreach ($extensionsFromPackage as $element)
		{
			$paths = [];

			if (strpos($element, 'plg_') === 0)
			{
				[$dummy, $folder, $plugin] = explode('_', $element);

				$paths = [
					sprintf('%s/%s/%s/services', JPATH_PLUGINS, $folder, $plugin),
					sprintf('%s/%s/%s/src', JPATH_PLUGINS, $folder, $plugin),
				];
			}
			elseif (strpos($element, 'com_') === 0)
			{
				$paths = [
					sprintf('%s/components/%s/services', JPATH_ADMINISTRATOR, $element),
					sprintf('%s/components/%s/src', JPATH_ADMINISTRATOR, $element),
					sprintf('%s/components/%s/src', JPATH_SITE, $element),
					sprintf('%s/components/%s/src', JPATH_API, $element),
				];
			}
			elseif (strpos($element, 'mod_') === 0)
			{
				$paths = [
					sprintf('%s/modules/%s/services', JPATH_ADMINISTRATOR, $element),
					sprintf('%s/modules/%s/src', JPATH_ADMINISTRATOR, $element),
					sprintf('%s/modules/%s/services', JPATH_SITE, $element),
					sprintf('%s/modules/%s/src', JPATH_SITE, $element),
				];
			}
			else
			{
				continue;
			}

			foreach ($paths as $path)
			{
				$this->invF_recursiveClearCache($path);
			}
		}

		$this->invF_clearFileInOPCache(JPATH_CACHE . '/autoload_psr4.php');
	}

	private function invF_getManifestXML($class): ?SimpleXMLElement
	{
		// Get the package element name
		$myPackage = strtolower(str_replace('InstallerScript', '', $class));

		// Get the package's manifest file
		$filePath = JPATH_MANIFESTS . '/packages/' . $myPackage . '.xml';

		if (!@file_exists($filePath) || !@is_readable($filePath))
		{
			return null;
		}

		$xmlContent = @file_get_contents($filePath);

		if (empty($xmlContent))
		{
			return null;
		}

		return new SimpleXMLElement($xmlContent);
	}

	private function invF_xmlNodeToExtensionName(SimpleXMLElement $fileField): ?string
	{
		$type = (string) $fileField->attributes()->type;
		$id   = (string) $fileField->attributes()->id;

		switch ($type)
		{
			case 'component':
			case 'file':
			case 'library':
				$extension = $id;
				break;

			case 'plugin':
				$group     = (string) $fileField->attributes()->group ?? 'system';
				$extension = 'plg_' . $group . '_' . $id;
				break;

			case 'module':
				$client    = (string) $fileField->attributes()->client ?? 'site';
				$extension = (($client != 'site') ? 'a' : '') . $id;
				break;

			default:
				$extension = null;
				break;
		}

		return $extension;
	}

	private function invF_getExtensionsFromManifest(?SimpleXMLElement $xml): array
	{
		if (empty($xml))
		{
			return [];
		}

		$extensions = [];

		foreach ($xml->xpath('//files/file') as $fileField)
		{
			$extensions[] = $this->invF_xmlNodeToExtensionName($fileField);
		}

		return array_filter($extensions);
	}

	private function invF_clearFileInOPCache(string $file): bool
	{
		static $hasOpCache = null;

		if (is_null($hasOpCache))
		{
			$hasOpCache = ini_get('opcache.enable')
			              && function_exists('opcache_invalidate')
			              && (!ini_get('opcache.restrict_api')
			                  || stripos(
				                     realpath($_SERVER['SCRIPT_FILENAME']), ini_get('opcache.restrict_api')
			                     ) === 0);
		}

		if ($hasOpCache && (strtolower(substr($file, -4)) === '.php'))
		{
			$ret = opcache_invalidate($file, true);

			@clearstatcache($file);

			return $ret;
		}

		return false;
	}

	private function invF_recursiveClearCache(string $path): void
	{
		if (!@is_dir($path))
		{
			return;
		}

		/** @var DirectoryIterator $file */
		foreach (new DirectoryIterator($path) as $file)
		{
			if ($file->isDot() || $file->isLink())
			{
				continue;
			}

			if ($file->isDir())
			{
				$this->invF_recursiveClearCache($file->getPathname());

				continue;
			}

			if (!$file->isFile())
			{
				continue;
			}

			$this->invF_clearFileInOPCache($file->getPathname());
		}
	}
}
