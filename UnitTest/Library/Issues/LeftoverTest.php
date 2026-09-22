<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\Leftover;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * A database record whose every file and folder is gone: the leftover of a botched uninstallation.
 *
 * This is the finding that leads a user to Forced Uninstall, so a false positive is expensive. One
 * surviving file or folder is enough to NOT be a leftover.
 */
#[CoversClass(Leftover::class)]
class LeftoverTest extends IssueTestCase
{
	public function testAnExtensionWithAllItsFilesAndFoldersGoneIsALeftover(): void
	{
		$issue = new Leftover(
			$this->extension([], ['directories' => [$this->missing('dir')], 'files' => [$this->missing('file.php')]])
		);

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::CRITICAL, $issue->getSeverity());
		$this->assertSame('issues/force_uninstall', $issue->getDetailsTemplate());
	}

	public function testOneSurvivingFolderMeansItIsNotALeftover(): void
	{
		$issue = new Leftover(
			$this->extension([], ['directories' => [$this->missing('a'), $this->presentDir('b')], 'files' => [$this->missing('file.php')]])
		);

		$this->assertFalse($issue());
	}

	public function testOneSurvivingFileMeansItIsNotALeftover(): void
	{
		$issue = new Leftover(
			$this->extension([], ['directories' => [$this->missing('a')], 'files' => [$this->present('file.php')]])
		);

		$this->assertFalse($issue());
	}

	public function testADiscoveredExtensionIsNeverALeftover(): void
	{
		$issue = new Leftover(
			$this->extension(['state' => -1], ['directories' => [$this->missing('a')], 'files' => [$this->missing('b.php')]])
		);

		$this->assertFalse($issue());
	}

	public function testACoreExtensionIsNeverALeftover(): void
	{
		$issue = new Leftover(
			$this->extension([], ['core' => true, 'directories' => [$this->missing('a')], 'files' => [$this->missing('b.php')]])
		);

		$this->assertFalse($issue());
		$this->assertSame(LogLevel::DEBUG, $issue->getSeverity());
	}
}
