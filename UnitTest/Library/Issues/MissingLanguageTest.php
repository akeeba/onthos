<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\MissingLanguage;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * A language file the manifest declares is missing. Without a manifest nothing can be claimed.
 */
#[CoversClass(MissingLanguage::class)]
class MissingLanguageTest extends IssueTestCase
{
	public function testAMissingDeclaredLanguageFileIsReported(): void
	{
		$issue = new MissingLanguage(
			$this->extension(
				[],
				[
					'manifestPath'  => $this->present('fake.xml'),
					'languageFiles' => [$this->present('en-GB.ini'), $this->missing('de-DE.ini')],
				]
			)
		);

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::INFO, $issue->getSeverity());
	}

	public function testAllLanguageFilesPresentIsNotReported(): void
	{
		$issue = new MissingLanguage(
			$this->extension([], ['manifestPath' => $this->present('fake.xml'), 'languageFiles' => [$this->present('en-GB.ini')]])
		);

		$this->assertFalse($issue());
	}

	public function testWithoutAManifestNothingIsReported(): void
	{
		$issue = new MissingLanguage(
			$this->extension([], ['manifestPath' => null, 'languageFiles' => [$this->missing('de-DE.ini')]])
		);

		$this->assertFalse($issue());
	}

	public function testNoDeclaredLanguageFilesIsNotReported(): void
	{
		$this->assertFalse(
			(new MissingLanguage($this->extension([], ['manifestPath' => $this->present('fake.xml'), 'languageFiles' => []])))()
		);
	}

	/**
	 * Core extensions' language files are Joomla's business; Onthos is uncertain rather than alarmed.
	 */
	public function testForACoreExtensionTheSeverityIsDebug(): void
	{
		$this->assertSame(LogLevel::DEBUG, (new MissingLanguage($this->extension([], ['core' => true])))->getSeverity());
	}
}
