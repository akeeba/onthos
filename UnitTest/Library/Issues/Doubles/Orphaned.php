<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues\Doubles;

defined('_JEXEC') || die;

/**
 * The real Orphaned detector, forced to apply (the real one needs the database). Keeps the short name
 * "Orphaned", and is an instance of the real class, which is what IssueManager tests for.
 */
class Orphaned extends \Akeeba\Component\Onthos\Administrator\Library\Issues\Orphaned
{
	public function doTest(): bool
	{
		return true;
	}
}
