<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Stubs;

defined('_JEXEC') || die;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Builds real files, folders and symlinks inside the disposable fake site root (JPATH_ROOT).
 *
 * Every test gets its own scratch folder, so no test can see another's leftovers. Paths are handled
 * RELATIVE to JPATH_ROOT, because that is how the component stores and compares them.
 */
final class SiteRoot
{
	private string $scratch;

	public function __construct()
	{
		$this->scratch = 'scratch-' . bin2hex(random_bytes(6));

		mkdir(JPATH_ROOT . '/' . $this->scratch, 0777, true);
	}

	/**
	 * The scratch folder, relative to JPATH_ROOT.
	 */
	public function base(): string
	{
		return $this->scratch;
	}

	/**
	 * A path inside the scratch folder, relative to JPATH_ROOT. Nothing is created.
	 */
	public function path(string $relative): string
	{
		return $this->scratch . '/' . ltrim($relative, '/');
	}

	public function absolute(string $relative): string
	{
		return JPATH_ROOT . '/' . $this->path($relative);
	}

	/**
	 * Create a file (and its parent folders). Returns its path relative to JPATH_ROOT.
	 */
	public function file(string $relative, string $contents = 'x'): string
	{
		$absolute = $this->absolute($relative);

		@mkdir(\dirname($absolute), 0777, true);
		file_put_contents($absolute, $contents);

		return $this->path($relative);
	}

	/**
	 * Create a folder. Returns its path relative to JPATH_ROOT.
	 */
	public function dir(string $relative): string
	{
		@mkdir($this->absolute($relative), 0777, true);

		return $this->path($relative);
	}

	/**
	 * Create a symlink at $relative pointing to $target, which is written into the link verbatim (so it
	 * may be absolute or relative). Returns the link's path relative to JPATH_ROOT.
	 */
	public function symlink(string $target, string $relative): string
	{
		$absolute = $this->absolute($relative);

		@mkdir(\dirname($absolute), 0777, true);
		symlink($target, $absolute);

		return $this->path($relative);
	}

	public function remove(): void
	{
		$root = JPATH_ROOT . '/' . $this->scratch;

		if (!is_dir($root))
		{
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $file)
		{
			$file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
		}

		@rmdir($root);
	}
}
