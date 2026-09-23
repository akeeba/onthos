<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\PartiallyInstalled;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * Some, but not all, of the extension's files or folders are present.
 *
 * The complement of Leftover: when EVERYTHING is missing it is a leftover, not a partial install, and
 * the two must never both be reported for the same reason.
 */
#[CoversClass(PartiallyInstalled::class)]
class PartiallyInstalledTest extends IssueTestCase
{
	public function testSomeFoldersMissingIsAPartialInstallation(): void
	{
		$issue = new PartiallyInstalled(
			$this->extension([], ['directories' => [$this->presentDir('a'), $this->missing('b')], 'files' => []])
		);

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::ERROR, $issue->getSeverity());
	}

	public function testSomeFilesMissingIsAPartialInstallation(): void
	{
		$issue = new PartiallyInstalled(
			$this->extension([], ['directories' => [], 'files' => [$this->present('a.php'), $this->missing('b.php')]])
		);

		$this->assertTrue($issue());
	}

	/**
	 * Known issue #13: files and folders used to be judged separately, and an extension whose only declared
	 * file was missing counted as "missing all files", which made the test inapplicable. It was not Leftover
	 * either, because its folder was there — so nothing at all was reported about it.
	 */
	public function testTheOnlyDeclaredFileMissingIsAPartialInstallation(): void
	{
		$issue = new PartiallyInstalled(
			$this->extension([], ['directories' => [$this->presentDir('a')], 'files' => [$this->missing('a/b.php')]])
		);

		$this->assertTrue($issue());
	}

	public function testEverythingPresentIsNotAPartialInstallation(): void
	{
		$issue = new PartiallyInstalled(
			$this->extension([], ['directories' => [$this->presentDir('a')], 'files' => [$this->present('a.php')]])
		);

		$this->assertFalse($issue());
	}

	public function testEverythingMissingIsNotAPartialInstallation(): void
	{
		$issue = new PartiallyInstalled(
			$this->extension([], ['directories' => [$this->missing('a'), $this->missing('b')], 'files' => [$this->missing('c.php')]])
		);

		$this->assertFalse($issue());
	}

	public function testADiscoveredExtensionIsNotAPartialInstallation(): void
	{
		$issue = new PartiallyInstalled(
			$this->extension(['state' => -1], ['directories' => [$this->presentDir('a'), $this->missing('b')]])
		);

		$this->assertFalse($issue());
	}

	public function testForACoreExtensionTheSeverityIsDebug(): void
	{
		$this->assertSame(LogLevel::DEBUG, (new PartiallyInstalled($this->extension([], ['core' => true])))->getSeverity());
	}
}
