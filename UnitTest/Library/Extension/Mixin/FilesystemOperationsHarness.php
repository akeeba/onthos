<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Extension\Mixin;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\FilesystemOperationsTrait;

/**
 * Exposes FilesystemOperationsTrait's non-public methods, unchanged, for testing.
 */
final class FilesystemOperationsHarness
{
	use FilesystemOperationsTrait {
		normalisePath as private traitNormalisePath;
		rebaseToRoot as private traitRebaseToRoot;
		filterFilesArray as private traitFilterFilesArray;
		filterDirectoriesArray as private traitFilterDirectoriesArray;
	}

	public function callNormalisePath(string $path): string
	{
		return $this->traitNormalisePath($path);
	}

	public function callRebaseToRoot(string $path): string
	{
		return $this->traitRebaseToRoot($path);
	}

	public function callFilterFilesArray(array $files, bool $rebase = true): array
	{
		return $this->traitFilterFilesArray($files, $rebase);
	}

	public function callFilterDirectoriesArray(array $dirs, bool $rebase = true): array
	{
		return $this->traitFilterDirectoriesArray($dirs, $rebase);
	}
}
