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
use SimpleXMLElement;

/**
 * There is no XML manifest Joomla! can use: a CRITICAL finding.
 */
#[CoversClass(NoXMLManifest::class)]
class NoXMLManifestTest extends IssueTestCase
{
	public function testAMissingManifestIsReported(): void
	{
		$issue = new NoXMLManifest(
			$this->extension(
				[],
				[
					'directories'  => [$this->presentDir('plugins/system/fake')],
					'manifestPath' => $this->missing('fake.xml'),
					'manifest'     => null,
				]
			)
		);

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::CRITICAL, $issue->getSeverity());
	}

	public function testAPresentManifestIsNotReported(): void
	{
		$this->assertFalse(
			(new NoXMLManifest(
				$this->extension(
					[],
					[
						'directories'  => [$this->presentDir('plugins/system/fake')],
						'manifestPath' => $this->present('fake.xml'),
						'manifest'     => new SimpleXMLElement('<extension type="plugin"/>'),
					]
				)
			))()
		);
	}

	/**
	 * An unknown manifest path IS a missing manifest: it means nothing was found where Joomla! looks for
	 * one, which is the situation this issue exists to report.
	 */
	public function testAnUnknownManifestPathIsReported(): void
	{
		$this->assertTrue(
			(new NoXMLManifest(
				$this->extension(
					[],
					['directories' => [$this->presentDir('plugins/system/fake')], 'manifestPath' => null]
				)
			))()
		);
	}

	/**
	 * A Leftover extension has no files on the site at all, so it has no manifest either. Leftover is the
	 * issue which describes that, and says so once.
	 */
	public function testALeftoverExtensionIsNotReported(): void
	{
		$this->assertFalse(
			(new NoXMLManifest($this->extension([], ['directories' => [$this->missing('plugins/system/fake')]])))()
		);
	}
}
