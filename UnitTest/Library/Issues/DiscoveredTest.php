<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\Discovered;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * An extension Joomla discovered on disk but never installed (state = -1).
 */
#[CoversClass(Discovered::class)]
class DiscoveredTest extends IssueTestCase
{
	public function testADiscoveredExtensionIsReported(): void
	{
		$issue = new Discovered($this->extension(['state' => -1]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::DEBUG, $issue->getSeverity());
		$this->assertSame('issues/discovered', $issue->getDetailsTemplate());
	}

	public function testAnInstalledExtensionIsNotReported(): void
	{
		$this->assertFalse((new Discovered($this->extension(['state' => 0])))());
	}
}
