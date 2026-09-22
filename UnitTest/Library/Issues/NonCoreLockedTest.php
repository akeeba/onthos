<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\NonCoreLocked;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * A locked third-party extension cannot be uninstalled; a locked core one is how Joomla ships it.
 */
#[CoversClass(NonCoreLocked::class)]
class NonCoreLockedTest extends IssueTestCase
{
	public function testALockedNonCoreExtensionIsReported(): void
	{
		$issue = new NonCoreLocked($this->extension(['locked' => 1]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::NOTICE, $issue->getSeverity());
		$this->assertSame('issues/unlock', $issue->getDetailsTemplate());
	}

	public function testALockedCoreExtensionIsNotReported(): void
	{
		$this->assertFalse((new NonCoreLocked($this->extension(['locked' => 1], ['core' => true])))());
	}

	public function testAnUnlockedExtensionIsNotReported(): void
	{
		$this->assertFalse((new NonCoreLocked($this->extension(['locked' => 0])))());
	}
}
