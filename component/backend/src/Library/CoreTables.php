<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library;

use Joomla\CMS\Version;

defined('_JEXEC') || die;

/**
 * Which database tables belong to Joomla! itself, and in which Joomla! versions.
 *
 * Read from the generated `joomla_tables.json`, the companion of `joomla_extensions.json`. Both come from
 * https://github.com/nikosdion/joomla_core_extensions and are refreshed with `phing update-core-ext`.
 *
 * This exists so that Forced Uninstall never drops a core table which a third party extension's install SQL
 * happens to name — `CREATE TABLE IF NOT EXISTS `#__users`` in a sloppy or hostile manifest would otherwise
 * take the site's user accounts with it, irreversibly.
 *
 * @since  1.1.0
 * @see    CoreExtensions
 */
abstract class CoreTables
{
	/**
	 * The Joomla! version we treat as "for ever", for tables which are still core in the newest version we know of.
	 *
	 * @var   string
	 * @since 1.1.0
	 */
	private const INFINITY = '9999999.9999999.9999999';

	/**
	 * The internal cache of core table information, keyed by the lowercase `#__`-prefixed table name.
	 *
	 * @var   array<string, object>|null
	 * @since 1.1.0
	 */
	private static ?array $tables = null;

	/**
	 * Is the given table one of Joomla!'s own, in the Joomla! version we are running on?
	 *
	 * The name is matched in its `#__` form. A name which carries the site's real prefix instead is converted
	 * first, so that an extension declaring `jos_users` on a site whose prefix is `jos_` is caught just the same.
	 *
	 * A table which was core only in older Joomla! versions (say, up to 3.10) is NOT protected on a newer site:
	 * it is not part of this Joomla! any more, and cleaning such leftovers up is precisely what Onthos is for.
	 *
	 * @param   string  $tableName  The table name, with either the `#__` placeholder or the site's real prefix.
	 * @param   string  $prefix     The site's real table name prefix, from DatabaseDriver::getPrefix().
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	public static function isCore(string $tableName, string $prefix = '#__'): bool
	{
		$normalised = self::normalise($tableName, $prefix);

		if ($normalised === null)
		{
			return false;
		}

		$tables = self::getCoreTables();

		if (!isset($tables[$normalised]))
		{
			return false;
		}

		$info     = $tables[$normalised];
		$jVersion = Version::MAJOR_VERSION . '.' . Version::MINOR_VERSION;

		return version_compare($jVersion, $info->min, 'ge') && version_compare($jVersion, $info->max, 'le');
	}

	/**
	 * Convert a table name to the lowercase `#__` form used as the lookup key.
	 *
	 * @param   string  $tableName  The table name to convert.
	 * @param   string  $prefix     The site's real table name prefix.
	 *
	 * @return  string|null  NULL when the name cannot possibly be a core table.
	 * @since   1.1.0
	 */
	private static function normalise(string $tableName, string $prefix): ?string
	{
		$tableName = strtolower(trim($tableName));

		if ($tableName === '')
		{
			return null;
		}

		if (str_starts_with($tableName, '#__'))
		{
			return $tableName;
		}

		$prefix = strtolower($prefix);

		// An empty prefix would make every table name match, so we refuse to guess.
		if ($prefix === '' || $prefix === '#__' || !str_starts_with($tableName, $prefix))
		{
			return null;
		}

		return '#__' . substr($tableName, \strlen($prefix));
	}

	/**
	 * Returns the core table information, keyed by the lowercase `#__`-prefixed table name.
	 *
	 * @return  array<string, object>
	 * @since   1.1.0
	 */
	private static function getCoreTables(): array
	{
		if (self::$tables !== null)
		{
			return self::$tables;
		}

		self::$tables = [];

		$json = @file_get_contents(__DIR__ . '/../joomla_tables.json');

		if ($json === false)
		{
			return self::$tables;
		}

		try
		{
			$rawTables = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
		}
		catch (\Exception)
		{
			return self::$tables;
		}

		if (!\is_array($rawTables))
		{
			return self::$tables;
		}

		/**
		 * The newest Joomla! version this file knows anything about.
		 *
		 * Every table still core in that version is treated as core for ever after. Without this, running on a
		 * Joomla! version newer than the file would leave every core table unprotected — the exact opposite of
		 * what this class is for.
		 */
		$globalMax = array_reduce(
			$rawTables,
			fn(string $carry, object $item): string => version_compare($carry, $item->max ?? '0.0', 'lt')
				? ($item->max ?? '0.0')
				: $carry,
			'0.0'
		);

		foreach ($rawTables as $item)
		{
			if (!isset($item->table, $item->min, $item->max))
			{
				continue;
			}

			self::$tables[strtolower($item->table)] = (object) [
				'min' => $item->min,
				'max' => $item->max === $globalMax ? self::INFINITY : $item->max,
			];
		}

		return self::$tables;
	}
}
