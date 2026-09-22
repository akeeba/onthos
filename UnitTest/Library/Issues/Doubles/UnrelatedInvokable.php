<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues\Doubles;

defined('_JEXEC') || die;

/**
 * Not an issue, but implements an unrelated interface and is invokable, like a stray helper someone might
 * add to the list by mistake.
 */
class UnrelatedInvokable implements \JsonSerializable
{
	public function __construct(...$ignored)
	{
	}

	public function __invoke(): bool
	{
		return true;
	}

	public function jsonSerialize(): mixed
	{
		return [];
	}
}
