<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

// Protect from unauthorized access
defined('_JEXEC') or die();

use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Log\Log;

class Pkg_OnthosInstallerScript extends InstallerScript
{
	protected $minimumPhp = '8.1.0';

	protected $maximumPhp = '8.7';

	protected $minimumJoomla = '5.4.0';

	protected $maximumJoomla = '6.3';

	protected $allowDowngrades = true;

	/**
	 * Files which used to ship with Onthos and must be removed from sites which already have them.
	 *
	 * Joomla!'s installer only removes the top-level files and folders named in the XML manifest; anything
	 * deeper than that, and anything which has simply stopped being shipped, is left on disk for ever.
	 *
	 * Paths are relative to the site's root.
	 *
	 * @var   string[]
	 * @since 1.1.0
	 */
	private const OBSOLETE_FILES = [
		// A dead error handler template, never reachable, which dumped $_COOKIE, $_REQUEST, the whole session
		// (including the form token), php_uname() and phpinfo() sections, and invited the user to send the lot
		// to support. Security audit finding L4.
		'administrator/components/com_onthos/tmpl/commontemplates/errorhandler.php',
	];

	/**
	 * Folders which used to ship with Onthos and must be removed from sites which already have them.
	 *
	 * Paths are relative to the site's root.
	 *
	 * @var   string[]
	 * @since 1.1.0
	 */
	private const OBSOLETE_FOLDERS = [];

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

		$this->removeObsoleteFiles();

		$this->invalidateFiles();

		return true;
	}

	/**
	 * Remove files and folders Onthos used to ship but does not any more.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	private function removeObsoleteFiles(): void
	{
		foreach (self::OBSOLETE_FILES as $relativePath)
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

			@unlink($path);
		}

		foreach (self::OBSOLETE_FOLDERS as $relativePath)
		{
			$path = JPATH_ROOT . '/' . $relativePath;

			if (!@is_dir($path) || $this->isUnderSymlink($path))
			{
				continue;
			}

			$this->recursiveUnlink($path);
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
		$root = realpath(JPATH_ROOT) ?: JPATH_ROOT;
		$path = dirname($path);

		while ($path && $path !== DIRECTORY_SEPARATOR && realpath($path) !== $root)
		{
			if (@is_link($path))
			{
				return true;
			}

			$parent = dirname($path);

			if ($parent === $path)
			{
				break;
			}

			$path = $parent;
		}

		return false;
	}

	/**
	 * Delete a folder and everything in it, without following directory symlinks.
	 *
	 * @param   string  $path  The folder to remove.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	private function recursiveUnlink(string $path): void
	{
		if (@is_link($path))
		{
			@unlink($path);

			return;
		}

		if (!@is_dir($path))
		{
			@unlink($path);

			return;
		}

		foreach (new DirectoryIterator($path) as $fileInfo)
		{
			if ($fileInfo->isDot())
			{
				continue;
			}

			$this->recursiveUnlink($fileInfo->getPathname());
		}

		@rmdir($path);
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
