<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\NonCoreProtected;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * A protected third-party extension cannot be disabled or uninstalled; a protected core one is normal.
 */
#[CoversClass(NonCoreProtected::class)]
class NonCoreProtectedTest extends IssueTestCase
{
	public function testAProtectedNonCoreExtensionIsReported(): void
	{
		$issue = new NonCoreProtected($this->extension(['protected' => 1]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::NOTICE, $issue->getSeverity());
		$this->assertSame('issues/unprotect', $issue->getDetailsTemplate());
	}

	public function testAProtectedCoreExtensionIsNotReported(): void
	{
		$this->assertFalse((new NonCoreProtected($this->extension(['protected' => 1], ['core' => true])))());
	}

	public function testAnUnprotectedExtensionIsNotReported(): void
	{
		$this->assertFalse((new NonCoreProtected($this->extension(['protected' => 0])))());
	}
}
