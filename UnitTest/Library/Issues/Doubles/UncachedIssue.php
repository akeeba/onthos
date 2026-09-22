<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues\Doubles;

defined('_JEXEC') || die;

/**
 * Same as ScriptedIssue, but asks AbstractIssue not to cache its verdict.
 */
class UncachedIssue extends ScriptedIssue
{
	protected bool $cacheResult = false;
}
