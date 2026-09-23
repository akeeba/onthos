<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\CoreTables;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\Folder;
use PHPSQLParser\PHPSQLParser;
use SimpleXMLElement;

/**
 * Trait providing functionality to handle tables declared in Joomla extensions.
 *
 * @since  1.0.0
 */
trait TablesHandlingTrait
{
	/**
	 * Possible tables which need checking.
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	protected array $tables = [];

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	final public function getTables(): array
	{
		return $this->tables;
	}

	/**
	 * Populates the extension tables using the Joomla! hardcoded default `sql` directory.
	 *
	 * This DOES NOT read the manifest. It assumes the extension has a directory named `sql` under its main extension
	 * directory (for components it's the extension's admin directory) which has .sql files inside it in some sort of
	 * directory structure. This default is hardcoded in Joomla's Database Fix code where it looks for SQL update files
	 * under the extension's `sql/updates` folder. We are being slightly more flexible here.
	 *
	 * This is meant to be a quick and dirty way to identify extension tables if the manifest is missing or corrupt. It
	 * is not meant as the only, or even preferred, method.
	 *
	 * @return  void
	 * @since   1.0.0
	 * @see     self::populateTablesFromManifest
	 */
	final protected function populateTablesFromDefaultDirectory(): void
	{
		$basePath = $this->getExtensionBasePath();

		if ($basePath === null || !@is_dir($basePath . '/sql'))
		{
			return;
		}

		/**
		 * The /sql subdirectory as the default schema location is a hardcoded default in Joomla.
		 *
		 * @see \Joomla\Component\Installer\Administrator\Model\DatabaseModel::fetchSchemaCache
		 */
		$sqlFiles = Folder::files($basePath . '/sql', '\.sql$', true, true) ?: [];

		foreach ($sqlFiles as $sqlFile)
		{
			try
			{
				$this->populateTablesFromSQLFile($sqlFile);
			}
			catch (\Throwable)
			{
				// It's not the end of the world. Keep going.
			}
		}

		$this->tables = array_unique($this->tables);
	}

	/**
	 * The folder an extension's own files live in, which is what its manifest's SQL paths resolve against.
	 *
	 * @return  string|null  NULL for extension types which have no known SQL location.
	 * @since   1.1.0
	 */
	final protected function getExtensionBasePath(): ?string
	{
		if ($this->type === 'component')
		{
			return JPATH_ADMINISTRATOR . '/components/' . $this->element;
		}

		if ($this->type === 'plugin')
		{
			return JPATH_PLUGINS . '/' . $this->folder . '/' . $this->element;
		}

		if ($this->type === 'module')
		{
			return match ((int) $this->client_id)
			{
				1 => JPATH_ADMINISTRATOR . '/modules/' . $this->element,
				0 => JPATH_SITE . '/modules/' . $this->element,
				// Cannot process modules with an invalid client ID.
				default => null,
			};
		}

		// Specific bodge for the Joomla CMS special database check which points to com_admin
		if ($this->type === 'file' && $this->element === 'com_admin')
		{
			return JPATH_ADMINISTRATOR . '/components/' . $this->element;
		}

		// Unknown extension type, or other type (e.g. library, files etc) which don't have known SQL paths
		return null;
	}

	/**
	 * Populates database tables from the SQL files specified in the extension's XML manifest file.
	 *
	 * This is the most accurate way to do this. Instead of using a hardcoded default, we examine the manifest to locate
	 * the installation SQL file, and the path to the update SQL files. We then read them, parse them, and identify the
	 * created tables.
	 *
	 * @param   SimpleXMLElement  $xml  The XML manifest.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	final protected function populateTablesFromManifest(SimpleXMLElement $xml): void
	{
		$basePath = $this->getExtensionBasePath();

		if ($basePath === null)
		{
			return;
		}

		$sqlFiles = [];

		foreach ($xml->xpath('/extension/install/sql/file') as $fileNode)
		{
			$driver  = $this->getXMLAttribute($fileNode, 'driver', 'mysql');
			$charset = $this->getXMLAttribute($fileNode, 'charset', 'utf8');
			$relPath = (string) $fileNode;

			if ($charset != 'utf8')
			{
				continue;
			}

			if (str_starts_with($driver, 'mysql') || str_starts_with($driver, 'postgres'))
			{
				$absPath = $this->containedExtensionPath($basePath, $relPath);

				if ($absPath !== null)
				{
					$sqlFiles[] = $absPath;
				}
			}
		}

		foreach ($xml->xpath('/extension/update/schemas/schemapath') as $folderNode)
		{
			$type = $this->getXMLAttribute($folderNode, 'type', 'mysql');

			if (!str_starts_with($type, 'mysql') && !str_starts_with($type, 'postgres'))
			{
				continue;
			}

			$absPath = $this->containedExtensionPath($basePath, (string) $folderNode);

			if ($absPath === null || !is_dir($absPath))
			{
				continue;
			}

			$sqlFiles = array_merge(
				$sqlFiles, Folder::files($absPath, '\.sql$', false, true) ?: []
			);
		}

		foreach ($sqlFiles as $sqlFile)
		{
			$this->populateTablesFromSQLFile($sqlFile);
		}

		$this->tables = array_unique($this->tables);
	}

	/**
	 * Resolve a manifest-declared SQL path, and refuse it if it escapes the extension's own folder.
	 *
	 * A manifest is free to say `<schemapath>../com_finder/sql</schemapath>`, and the tables it found there would
	 * then be dropped by Forced Uninstall. The path is therefore canonicalised and required to stay inside the
	 * extension's own folder.
	 *
	 * @param   string  $basePath  The extension's own folder.
	 * @param   string  $relPath   The path as the manifest gives it.
	 *
	 * @return  string|null  The canonical absolute path, or NULL if it is not contained.
	 * @since   1.1.0
	 */
	private function containedExtensionPath(string $basePath, string $relPath): ?string
	{
		$canonicalBase = $this->canonicalisePath($basePath);
		$candidate     = $this->canonicalisePath($basePath . '/' . ltrim($relPath, '/'));

		if ($canonicalBase === null || $candidate === null)
		{
			return null;
		}

		return $this->isPathInside($candidate, $canonicalBase) ? $candidate : null;
	}

	/**
	 * Populates the list of table names from an SQL file by parsing CREATE TABLE statements.
	 *
	 * Two kinds of name never make it into the list, because Forced Uninstall drops everything which does:
	 * names qualified with another database, and Joomla!'s own core tables (unless this extension IS core, e.g.
	 * the com_admin bodge, which legitimately owns them).
	 *
	 * @param   mixed  $sqlFile  The file path to the SQL file to be read. Must be a readable file path.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	final protected function populateTablesFromSQLFile(mixed $sqlFile): void
	{
		if (!@file_exists($sqlFile) || !@is_readable($sqlFile))
		{
			return;
		}

		$buffer = @file_get_contents($sqlFile);

		if ($buffer === false)
		{
			return;
		}

		/**
		 * Resolved once per file, not once per statement: this runs for every extension on the list page.
		 */
		$isCoreExtension = $this->isCore();
		$prefix          = $isCoreExtension ? '' : $this->getTablePrefix();

		foreach (DatabaseDriver::splitSql($buffer) as $statement)
		{
			if (!preg_match('/CREATE\s+TABLE/i', $statement))
			{
				continue;
			}

			try
			{
				$parser = new PHPSQLParser($statement, false);
			}
			catch (\Throwable $e)
			{
				continue;
			}

			if (!is_array($parser->parsed) || empty($parser->parsed) || !isset($parser->parsed['TABLE']))
			{
				continue;
			}

			$rawTableName = $parser->parsed['TABLE']['name'] ?? null;

			if (!is_string($rawTableName))
			{
				continue;
			}

			$tableName = $this->cleanUpParsedTableName($rawTableName);

			if ($tableName === null || !$this->isOwnTable($tableName, $isCoreExtension, $prefix))
			{
				continue;
			}

			$this->tables[] = $tableName;
		}
	}

	/**
	 * Turn PHPSQLParser's raw table name into the actual table name.
	 *
	 * MySQL treats `#` as the start of a comment. For an unquoted `CREATE TABLE #__foo (`, PHPSQLParser therefore
	 * hands back `#__foo (` or `#__foo (id INT);` — everything from the first space or parenthesis is junk. A
	 * QUOTED name is taken verbatim instead, because it may legitimately contain spaces, dashes and the like:
	 * `#__` is a Joomla! convention, not a requirement, and MySQL's identifier rules are far wider than it.
	 *
	 * @param   string  $rawTableName  The name as PHPSQLParser reports it.
	 *
	 * @return  string|null  The table name, or NULL if nothing usable is left.
	 * @since   1.1.0
	 */
	private function cleanUpParsedTableName(string $rawTableName): ?string
	{
		$rawTableName = trim($rawTableName);

		if ($rawTableName === '')
		{
			return null;
		}

		$tableName = \in_array($rawTableName[0], ['`', '"', '['], true)
			? $rawTableName
			: (preg_split('/[\s(;]/', $rawTableName, 2)[0] ?? '');

		$tableName = trim($tableName, '`"[]');

		return $tableName === '' ? null : $tableName;
	}

	/**
	 * Is this a table Forced Uninstall may drop as this extension's own?
	 *
	 * @param   string  $tableName        The table name, as written in the extension's SQL.
	 * @param   bool    $isCoreExtension  Is the extension itself one of Joomla!'s own?
	 * @param   string  $prefix           The site's real table name prefix.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function isOwnTable(string $tableName, bool $isCoreExtension, string $prefix): bool
	{
		/**
		 * A name qualified with a database, schema or another site's identifier. Joomla's quoteName() splits on the
		 * dot, so `CREATE TABLE otherdb.victim` would have Forced Uninstall drop a table in a DIFFERENT database.
		 * No legitimate Joomla! extension creates tables outside the site's own database.
		 */
		if (str_contains($tableName, '.'))
		{
			return false;
		}

		/**
		 * A core Joomla! table which this extension merely names. `CREATE TABLE IF NOT EXISTS `#__users`` in a
		 * sloppy or hostile manifest would otherwise take the site's user accounts with it.
		 *
		 * Core extensions are exempt: com_admin (through the `file`/`com_admin` bodge) genuinely owns them, and
		 * the Missing Tables check for Joomla itself depends on seeing them.
		 */
		if (!$isCoreExtension && CoreTables::isCore($tableName, $prefix))
		{
			return false;
		}

		return true;
	}

	/**
	 * The site's database table name prefix.
	 *
	 * Split out so that it can be overridden where there is no Joomla! application to ask, such as the unit tests.
	 *
	 * @return  string
	 * @since   1.1.0
	 */
	protected function getTablePrefix(): string
	{
		try
		{
			/** @var DatabaseDriver $db */
			$db = Factory::getContainer()->get(DatabaseInterface::class);

			return $db->getPrefix();
		}
		catch (\Throwable)
		{
			return '';
		}
	}
}