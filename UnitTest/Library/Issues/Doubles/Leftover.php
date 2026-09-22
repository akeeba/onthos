<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues\Doubles;

defined('_JEXEC') || die;

/**
 * The real Leftover detector, forced to apply. Keeps the short name "Leftover", which is what
 * IssueManager matches on.
 */
class Leftover extends \Akeeba\Component\Onthos\Administrator\Library\Issues\Leftover
{
	public function doTest(): bool
	{
		return true;
	}
}
