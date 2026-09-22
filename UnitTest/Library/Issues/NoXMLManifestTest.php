<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\NoXMLManifest;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * The XML manifest path is known but the file is gone: a CRITICAL finding.
 */
#[CoversClass(NoXMLManifest::class)]
class NoXMLManifestTest extends IssueTestCase
{
	public function testAMissingManifestIsReported(): void
	{
		$issue = new NoXMLManifest($this->extension([], ['manifestPath' => $this->missing('fake.xml')]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::CRITICAL, $issue->getSeverity());
	}

	public function testAPresentManifestIsNotReported(): void
	{
		$this->assertFalse((new NoXMLManifest($this->extension([], ['manifestPath' => $this->present('fake.xml')])))());
	}

	/**
	 * An unknown manifest path is not the same as a missing manifest: nothing to report.
	 */
	public function testAnUnknownManifestPathIsNotReported(): void
	{
		$this->assertFalse((new NoXMLManifest($this->extension([], ['manifestPath' => null])))());
	}
}
