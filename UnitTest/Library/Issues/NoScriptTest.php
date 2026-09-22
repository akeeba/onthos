<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\NoScript;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * The manifest names an installation script which is not on disk: Joomla's uninstaller will fail.
 */
#[CoversClass(NoScript::class)]
class NoScriptTest extends IssueTestCase
{
	public function testAMissingDeclaredScriptIsReported(): void
	{
		$issue = new NoScript($this->extension([], ['scriptPath' => $this->missing('script.php')]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::INFO, $issue->getSeverity());
		$this->assertSame('issues/reinstall', $issue->getDetailsTemplate());
	}

	public function testAPresentDeclaredScriptIsNotReported(): void
	{
		$this->assertFalse((new NoScript($this->extension([], ['scriptPath' => $this->present('script.php')])))());
	}

	public function testAnExtensionWithoutAScriptIsNotReported(): void
	{
		$this->assertFalse((new NoScript($this->extension([], ['scriptPath' => null])))());
	}
}
