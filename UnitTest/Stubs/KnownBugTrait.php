<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Stubs;

defined('_JEXEC') || die;

/**
 * Skip a test blocked by a known product bug, with the diagnosis as the skip message.
 *
 * The test body after the call states the CORRECT behaviour; it is never rewritten to match the bug.
 * Remove the call once the bug is fixed. To see whether a bug is still there without editing anything,
 * run the suite with ONTHOS_UNIT_IGNORE_KNOWN_BUGS=1: nothing is skipped, and each such test shows the
 * real behaviour.
 */
trait KnownBugTrait
{
	protected function knownBug(string $diagnosis): void
	{
		if (getenv('ONTHOS_UNIT_IGNORE_KNOWN_BUGS'))
		{
			return;
		}

		$this->markTestSkipped('Known product bug: ' . $diagnosis);
	}
}
