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
 * An issue whose verdict is set by the test, which counts how often it was evaluated and records which
 * fix actions ran.
 */
class ScriptedIssue extends AbstractIssue
{
	public static bool $verdict = true;

	public int $evaluations = 0;

	/** @var string[] */
	public array $fixesRun = [];

	protected function doTest(): bool
	{
		$this->evaluations++;

		return static::$verdict;
	}

	protected function onFixDefault(): void
	{
		$this->fixesRun[] = 'default';
	}

	protected function onFixAdopt(): void
	{
		$this->fixesRun[] = 'adopt';
	}
}
