<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues\Doubles;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\AbstractIssue;

/**
 * An issue that never applies.
 */
class AbsentIssue extends AbstractIssue
{
	protected function doTest(): bool
	{
		return false;
	}
}
