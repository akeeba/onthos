<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2025-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\KnownCoreIssues;
use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The known issues Onthos reports on pristine core extensions, from the generated known_core_issues.json.
 *
 * The file drives the "hide known core issues" list filter: a core extension whose issues are all in the
 * file must be able to disappear from the "Has Issues" filter. The stubbed running version is 6.1
 * (UnitTest/Stubs/joomla-stubs.php); other families are exercised through the explicit $joomlaVersion
 * parameter.
 */
#[CoversClass(KnownCoreIssues::class)]
class KnownCoreIssuesTest extends TestCase
{
	private const REQUIRED_KEYS = ['client_id', 'element', 'folder', 'issues', 'type', 'version'];

	public function testTheShippedListIsWellFormed(): void
	{
		$entries = json_decode(
			file_get_contents(ONTHOS_UNITTEST_REPO . '/component/backend/src/known_core_issues.json'), true, 512, JSON_THROW_ON_ERROR
		);

		$this->assertIsArray($entries);

		$ids = [];

		foreach ($entries as $i => $entry)
		{
			$keys = array_keys($entry);
			sort($keys);

			$this->assertSame(self::REQUIRED_KEYS, $keys, "Entry #$i");
			$this->assertMatchesRegularExpression('/^\d+\.\d+$/', $entry['version'], "Entry #$i version");
			$this->assertIsArray($entry['issues'], "Entry #$i issues");
			$this->assertNotEmpty($entry['issues'], "Entry #$i has no issues");

			$ids[] = implode('#', [$entry['type'], $entry['element'], $entry['folder'], $entry['client_id'], $entry['version']]);
		}

		$this->assertSame(\count($ids), \count(array_unique($ids)), 'The known core issues list has duplicate entries.');
	}

	public function testANonListedExtensionHasNoKnownIssues(): void
	{
		$extension = FakeExtension::make(['type' => 'plugin', 'element' => 'e2enotcore', 'folder' => 'system', 'client_id' => 0]);

		$this->assertSame([], KnownCoreIssues::getKnownIssues($extension));
		$this->assertSame([], KnownCoreIssues::getKnownIssues($extension, '5.4'));
	}

	public function testTheKnownIssuesOfAListedExtensionMatchItsIdentityAndFamily(): void
	{
		// com_media (administrator) is reported as Partially Installed on pristine Joomla 6.1 sites.
		$extension = FakeExtension::make(['type' => 'component', 'element' => 'com_media', 'folder' => '', 'client_id' => 1]);

		$issues = KnownCoreIssues::getKnownIssues($extension, '6.1');

		$this->assertNotEmpty($issues, 'The shipped data has no record for com_media on 6.1.');
		$this->assertContains('partiallyinstalled', $issues);
	}

	public function testTheSameExtensionHasNoKnownIssuesInAFamilyItWasNotRecordedFor(): void
	{
		$extension = FakeExtension::make(['type' => 'component', 'element' => 'com_media', 'folder' => '', 'client_id' => 1]);

		// The lookup is per family: a record for one family must not leak into a family it was never
		// recorded for, and the runtime lookup on the stubbed 6.1 must find the 6.1 record.
		$this->assertSame([], KnownCoreIssues::getKnownIssues($extension, '9.9'));
		$this->assertNotEmpty(KnownCoreIssues::getKnownIssues($extension));
	}

	public function testTheClientIsPartOfTheIdentity(): void
	{
		// com_media exists on both clients; only the administrator one is known to be flagged on 6.1.
		$siteCopy = FakeExtension::make(['type' => 'component', 'element' => 'com_media', 'folder' => '', 'client_id' => 0]);

		$this->assertSame([], KnownCoreIssues::getKnownIssues($siteCopy, '6.1'));
	}
}
