<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\CoreTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which database tables belong to Joomla itself, from the generated joomla_tables.json.
 *
 * This list is the only thing stopping a Forced Uninstall from dropping the site's user accounts when a
 * sloppy or hostile extension's install SQL happens to name `#__users`. Security audit finding H2. The
 * stubbed running version is 6.1 (UnitTest/Stubs/joomla-stubs.php).
 */
#[CoversClass(CoreTables::class)]
class CoreTablesTest extends TestCase
{
	private const REQUIRED_KEYS = ['max', 'min', 'table'];

	public function testTheShippedListIsWellFormed(): void
	{
		$entries = json_decode(
			file_get_contents(ONTHOS_UNITTEST_REPO . '/component/backend/src/joomla_tables.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		$this->assertIsArray($entries);
		$this->assertGreaterThan(50, \count($entries), 'The core table list looks truncated.');

		$names = [];

		foreach ($entries as $i => $entry)
		{
			$keys = array_keys($entry);
			sort($keys);

			$this->assertSame(self::REQUIRED_KEYS, $keys, "Entry #$i has the wrong keys.");
			$this->assertStringStartsWith('#__', $entry['table'], "Entry #$i is not a prefixed table name.");
			$this->assertTrue(
				version_compare($entry['min'], $entry['max'], 'le'),
				"Entry #$i has min newer than max."
			);

			$names[] = $entry['table'];
		}

		$this->assertSame($names, array_unique($names), 'The list has duplicate table names.');
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function provideTableNames(): array
	{
		return [
			'core table, placeholder prefix' => ['#__users', 'jos_', true],
			'core table, real prefix'        => ['jos_users', 'jos_', true],
			'core table, foreign prefix'     => ['jos_users', 'abc_', false],
			'core table, mixed case'         => ['#__USERS', 'jos_', true],
			'another core table'             => ['#__extensions', 'jos_', true],
			'an extension table'             => ['#__akeeba_common', 'jos_', false],
			'an extension table, real prefix' => ['jos_akeeba_common', 'jos_', false],
			'no prefix at all'               => ['users', 'jos_', false],
			'empty name'                     => ['', 'jos_', false],
		];
	}

	#[DataProvider('provideTableNames')]
	public function testCoreTablesAreRecognised(string $table, string $prefix, bool $expected): void
	{
		$this->assertSame($expected, CoreTables::isCore($table, $prefix));
	}

	/**
	 * An empty prefix would make every table name look prefixed, so the real-prefix branch must refuse it
	 * rather than matching `users` against `#__users`.
	 */
	public function testAnEmptyPrefixNeverMatchesByPrefixSubstitution(): void
	{
		$this->assertFalse(CoreTables::isCore('users', ''));
		$this->assertTrue(CoreTables::isCore('#__users', ''), 'The placeholder form must still be recognised.');
	}

	/**
	 * The shipped list stops at some Joomla version. Every table still core in that version has to be
	 * treated as core for ever after, or running on a newer Joomla would leave all of them unprotected.
	 */
	public function testTablesCurrentInTheNewestKnownVersionStayProtected(): void
	{
		$entries = json_decode(
			file_get_contents(ONTHOS_UNITTEST_REPO . '/component/backend/src/joomla_tables.json'),
			false,
			512,
			JSON_THROW_ON_ERROR
		);

		$globalMax = array_reduce(
			$entries,
			fn(string $carry, object $item): string => version_compare($carry, $item->max, 'lt') ? $item->max : $carry,
			'0.0'
		);

		$this->assertTrue(
			version_compare('6.1', $globalMax, 'le'),
			'Fixture assumption: the stubbed Joomla 6.1 is not newer than the list.'
		);

		foreach ($entries as $entry)
		{
			if ($entry->max !== $globalMax || version_compare('6.1', $entry->min, 'lt'))
			{
				continue;
			}

			$this->assertTrue(
				CoreTables::isCore($entry->table),
				"{$entry->table} is current in $globalMax but is not protected."
			);
		}
	}

	/**
	 * A table which was core only in an older Joomla is NOT protected on a newer site. It is not part of
	 * this Joomla any more, and cleaning such leftovers up is what Onthos is for.
	 */
	public function testATableDroppedByAnOlderJoomlaIsNotProtected(): void
	{
		$entries = json_decode(
			file_get_contents(ONTHOS_UNITTEST_REPO . '/component/backend/src/joomla_tables.json'),
			false,
			512,
			JSON_THROW_ON_ERROR
		);

		$obsolete = array_values(array_filter($entries, fn(object $x): bool => version_compare($x->max, '6.1', 'lt')));

		$this->assertNotEmpty($obsolete, 'Fixture assumption: the list contains tables removed before 6.1.');

		foreach ($obsolete as $entry)
		{
			$this->assertFalse(
				CoreTables::isCore($entry->table),
				"{$entry->table} was removed in {$entry->max} but is still protected."
			);
		}
	}
}
