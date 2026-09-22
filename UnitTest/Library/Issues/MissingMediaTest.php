<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\MissingMedia;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * Any one of the extension's media folders is missing.
 */
#[CoversClass(MissingMedia::class)]
class MissingMediaTest extends IssueTestCase
{
	public function testOneMissingMediaFolderIsReported(): void
	{
		$issue = new MissingMedia(
			$this->extension([], ['mediaPaths' => [$this->presentDir('media/a'), $this->missing('media/b')]])
		);

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::INFO, $issue->getSeverity());
	}

	public function testAllMediaFoldersPresentIsNotReported(): void
	{
		$this->assertFalse(
			(new MissingMedia($this->extension([], ['mediaPaths' => [$this->presentDir('media/a'), $this->presentDir('media/b')]])))()
		);
	}

	public function testNoMediaFoldersIsNotReported(): void
	{
		$this->assertFalse((new MissingMedia($this->extension([], ['mediaPaths' => null])))());
		$this->assertFalse((new MissingMedia($this->extension([], ['mediaPaths' => []])))());
	}
}
