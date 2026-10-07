<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2025-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library;

use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Joomla\CMS\Version;

defined('_JEXEC') || die;

/**
 * Known issues reported on pristine core extensions, from the generated known_core_issues.json.
 *
 * The file holds one record per core extension per Joomla version family: the issues Onthos reports for
 * that extension on a completely fresh installation of that family. Core manifests only change once per
 * minor version, so the family granularity is exact. It is collected by the collect-known-core-issues
 * Composer command against a disposable Dockerised site; do not hand-edit it.
 *
 * @since   1.2.0
 */
abstract class KnownCoreIssues
{
	/**
	 * The internal cache of known core extension issues, indexed by extension identity and version family.
	 *
	 * @var   array<string,array<string,array>>
	 * @since 1.2.0
	 */
	static array $issues;

	/**
	 * The issue slugs known to be reported on the given extension at the given Joomla version.
	 *
	 * @param   ExtensionInterface  $extension      The extension to look up.
	 * @param   string|null         $joomlaVersion  The Joomla version family (e.g. "6.1"). NULL for the running version.
	 *
	 * @return  array  The known issue slugs; empty when nothing is known.
	 * @since   1.2.0
	 */
	public static function getKnownIssues(ExtensionInterface $extension, ?string $joomlaVersion = null): array
	{
		$issues = self::getKnownCoreIssues();

		return $issues[self::getExtId($extension)][$joomlaVersion ?? self::getCurrentVersionFamily()] ?? [];
	}

	/**
	 * The Joomla version family of the running CMS, in the same "major.minor" form as the data file.
	 *
	 * @return  string
	 * @since   1.2.0
	 */
	private static function getCurrentVersionFamily(): string
	{
		return Version::MAJOR_VERSION . '.' . Version::MINOR_VERSION;
	}

	private static function getExtId(object $extension): string
	{
		$type      = $extension->type;
		$element   = $extension->element;
		$folder    = $extension->folder;
		$client_id = $extension->client_id;

		return md5($type . '#' . $element . '#' . $folder . '#' . $client_id);
	}

	/**
	 * Returns the known issues per extension identity and Joomla version family.
	 *
	 * @return  array<string,array<string,array>>
	 * @since   1.2.0
	 */
	private static function getKnownCoreIssues(): array
	{
		if (isset(self::$issues) && is_array(self::$issues))
		{
			return self::$issues;
		}

		self::$issues = [];

		$json = @file_get_contents(__DIR__ . '/../known_core_issues.json');

		if ($json === false)
		{
			return self::$issues;
		}

		try
		{
			$records = json_decode($json, false, JSON_THROW_ON_ERROR);
		}
		catch (\Exception)
		{
			return self::$issues;
		}

		foreach ($records as $record)
		{
			$id = md5($record->type . '#' . $record->element . '#' . $record->folder . '#' . $record->client_id);

			self::$issues[$id][$record->version] = $record->issues;
		}

		return self::$issues;
	}
}
