<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\CoreExtensions;
use Akeeba\Component\Onthos\Administrator\Library\Issues\ObsoleteCore;
use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which extensions ship with which Joomla versions, from the generated joomla_extensions.json.
 *
 * The list decides the Obsolete Core finding, whose fix is a Forced Uninstall. Two properties matter:
 * the shipped data is well-formed, and when the running Joomla is newer than the newest version the
 * list knows about, extensions current in that newest version are NOT all declared obsolete. The stubbed
 * running version is 6.1 (UnitTest/Stubs/joomla-stubs.php).
 */
#[CoversClass(CoreExtensions::class)]
class CoreExtensionsTest extends TestCase
{
	private const REQUIRED_KEYS = ['client_id', 'element', 'folder', 'max', 'min', 'type'];

	public function testTheShippedListIsWellFormed(): void
	{
		$entries = json_decode(
			file_get_contents(ONTHOS_UNITTEST_REPO . '/component/backend/src/joomla_extensions.json'), true, 512, JSON_THROW_ON_ERROR
		);

		$this->assertIsArray($entries);
		$this->assertGreaterThan(200, \count($entries), 'The core extension list looks truncated.');

		$ids = [];

		foreach ($entries as $i => $entry)
		{
			$keys = array_keys($entry);
			sort($keys);

			$this->assertSame(self::REQUIRED_KEYS, $keys, "Entry #$i");
			$this->assertMatchesRegularExpression('/^\d+\.\d+$/', $entry['min'], "Entry #$i min");
			$this->assertMatchesRegularExpression('/^\d+\.\d+$/', $entry['max'], "Entry #$i max");
			$this->assertTrue(version_compare($entry['min'], $entry['max'], 'le'), "Entry #$i has min > max");

			$ids[] = implode('#', [$entry['type'], $entry['element'], $entry['folder'], $entry['client_id']]);
		}

		$this->assertSame(\count($ids), \count(array_unique($ids)), 'The core extension list has duplicate entries.');
	}

	public function testANonCoreExtensionIsNotCore(): void
	{
		$extension = FakeExtension::make(['type' => 'plugin', 'element' => 'e2enotcore', 'folder' => 'system', 'client_id' => 0]);

		$this->assertFalse(CoreExtensions::isCore($extension));
		$this->assertFalse(CoreExtensions::isSupported($extension));
		$this->assertFalse(CoreExtensions::isTooOld($extension));
		$this->assertFalse(CoreExtensions::isTooNew($extension));
		$this->assertSame(['6.1', '6.1'], CoreExtensions::minMaxVersions($extension));
	}

	/**
	 * com_content is in the list with max 6.0, the newest version the list knows. On Joomla 6.1 it must
	 * still be current, not obsolete.
	 */
	public function testACurrentCoreExtensionIsSupportedOnANewerJoomlaThanTheListKnows(): void
	{
		$extension = $this->coreComponent('com_content', 1);

		$this->assertTrue(CoreExtensions::isCore($extension));
		$this->assertTrue(CoreExtensions::isSupported($extension));
		$this->assertFalse(CoreExtensions::isTooOld($extension));
		$this->assertFalse(CoreExtensions::isTooNew($extension));
		$this->assertSame(['1.7', '6.1'], CoreExtensions::minMaxVersions($extension));
		$this->assertSame('6.0', CoreExtensions::getMaxIncludedVersion());
		$this->assertFalse((new ObsoleteCore($extension))());
	}

	/**
	 * com_mailto was removed after Joomla 3.10: an installed copy on 6.1 is an obsolete leftover.
	 */
	public function testACoreExtensionRemovedFromJoomlaIsTooOld(): void
	{
		$extension = $this->coreComponent('com_mailto', 0);

		$this->assertTrue(CoreExtensions::isCore($extension));
		$this->assertTrue(CoreExtensions::isTooOld($extension));
		$this->assertFalse(CoreExtensions::isSupported($extension));
		$this->assertTrue((new ObsoleteCore($extension))());
	}

	/**
	 * The en-GB language can never be removed, whatever the list says.
	 */
	public function testTheEnglishLanguageIsNeverObsolete(): void
	{
		$extension = FakeExtension::make(['type' => 'language', 'element' => 'en-GB', 'folder' => '', 'client_id' => 0]);

		$this->assertFalse((new ObsoleteCore($extension))());
	}

	private function coreComponent(string $element, int $clientId): FakeExtension
	{
		return FakeExtension::make(['type' => 'component', 'element' => $element, 'folder' => '', 'client_id' => $clientId]);
	}
}
