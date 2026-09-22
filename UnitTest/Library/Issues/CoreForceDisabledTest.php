<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\CoreForceDisabled;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * A protected core extension that is disabled cannot be re-enabled from the Extensions manager: a CRITICAL finding.
 */
#[CoversClass(CoreForceDisabled::class)]
class CoreForceDisabledTest extends IssueTestCase
{
	public function testADisabledProtectedCoreExtensionIsReported(): void
	{
		$issue = new CoreForceDisabled($this->extension(['protected' => 1, 'enabled' => 0], ['core' => true]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::CRITICAL, $issue->getSeverity());
		$this->assertSame('issues/publish', $issue->getDetailsTemplate());
	}

	public function testAnEnabledProtectedCoreExtensionIsNotReported(): void
	{
		$this->assertFalse((new CoreForceDisabled($this->extension(['protected' => 1, 'enabled' => 1], ['core' => true])))());
	}

	public function testADisabledUnprotectedCoreExtensionIsNotReported(): void
	{
		$this->assertFalse((new CoreForceDisabled($this->extension(['protected' => 0, 'enabled' => 0], ['core' => true])))());
	}

	public function testADisabledProtectedNonCoreExtensionIsNotReported(): void
	{
		$this->assertFalse((new CoreForceDisabled($this->extension(['protected' => 1, 'enabled' => 0])))());
	}
}
