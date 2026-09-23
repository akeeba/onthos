<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin;

defined('_JEXEC') || die;

/**
 * Trait providing various filesystem operations.
 *
 * @since  1.0.0
 */
trait FilesystemOperationsTrait
{
	/**
	 * Does the file or folder **REALLY** exist?
	 *
	 * This takes into consideration symlinks. If the symlink exists, but where it's pointing to does not then we return
	 * false. The idea is that you may have a broken symlinks which does exist as a symlink but it points to nowhere,
	 * therefore it has to be cleaned up.
	 *
	 * @param   string  $file
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	final public function fileReallyExists(string $file): bool
	{
		if (!@file_exists($file))
		{
			return false;
		}

		if (!@is_link($file))
		{
			return true;
		}

		$linkTarget = @readlink($file);

		if ($linkTarget === false)
		{
			return false;
		}

		if (@file_exists($linkTarget))
		{
			return true;
		}

		if (
			// Absolute UNIX path
			str_starts_with($linkTarget, '/')
			// Windows fully qualified local path, with drive letter
			|| (IS_WIN && str_contains(substr($linkTarget, 0, 3), ':'))
			// Windows UNC path
			|| (IS_WIN && str_starts_with($linkTarget, '\\') || str_starts_with($linkTarget, '\\\\'))
		)
		{
			return false;
		}

		// If we are here, we PROBABLY have a relative path.
		$linkTarget = $this->normalisePath(dirname($file) . '/' . $linkTarget);

		return @file_exists($linkTarget);
	}

	/**
	 * Filters an array of files to include only the normalised paths to unique, existing files.
	 *
	 * @param   array  $files   The array of files to filter
	 * @param   bool   $rebase  Should I rebase the array contents to JPATH_ROOT?
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	final protected function filterFilesArray(array $files, bool $rebase = true): array
	{
		return $this->filterFileOrDirArray($files, rebase: $rebase);
	}

	/**
	 * Filters an array of directories to include only the normalised paths to unique, existing directories.
	 *
	 * @param   array  $dirs    The array of directories to filter
	 * @param   bool   $rebase  Should I rebase the array contents to JPATH_ROOT?
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	final protected function filterDirectoriesArray(array $dirs, bool $rebase = true): array
	{
		return $this->filterFileOrDirArray($dirs, isFile: false, rebase: $rebase);
	}

	/**
	 * Rebase a file or folder path as relative to JPATH_ROOT
	 *
	 * @param   string  $path
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	final protected function rebaseToRoot(string $path)
	{
		$path = $this->normalisePath($path);
		$root = $this->normalisePath(JPATH_ROOT);

		if (!str_starts_with($path, $root))
		{
			return $path;
		}

		return substr($path, strlen($root) + 1);
	}

	/**
	 * Filters an array of files or directories for existing elements, returning their relative paths to JPATH_ROOT.
	 *
	 * Symlinks will be reported if they exist, even if they point to a non-existent location.
	 *
	 * @param   array  $files   The files array to scan.
	 * @param   bool   $isFile  Is this an array of files?
	 * @param   bool   $rebase  Should I rebase everything to JPATH_ROOT?
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	private function filterFileOrDirArray(array $files, bool $isFile = true, bool $rebase = true): array
	{
		$files = array_filter($files);
		$files = array_map($this->normalisePath(...), $files);
		$files = array_unique($files);
		$files = array_filter(
			$files,
			function ($file) use ($isFile): bool {
				if (!@file_exists($file))
				{
					return false;
				}

				// Symlinks are not tested here. Use self::fileReallyExists() to test if they are broken.
				if (@is_link($file))
				{
					return true;
				}

				return $isFile ? @is_file($file) : @is_dir($file);
			}
		);

		return $rebase ? array_map($this->rebaseToRoot(...), $files) : $files;
	}

	/**
	 * Normalise the path.
	 *
	 * Makes a Windows path more UNIX-like, by turning backslashes to forward slashes. It takes into account UNC paths,
	 * e.g. \\myserver\some\folder becomes \\myserver/some/folder.
	 *
	 * This function will also fix paths with multiple slashes, e.g. convert /var//www////html to /var/www/html
	 *
	 * @param   string  $path  The path to transform
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	private function normalisePath(string $path): string
	{
		$is_unc = false;

		if (PHP_OS_FAMILY == 'Windows')
		{
			// Is this a UNC path?
			$is_unc = (substr($path, 0, 2) == '\\\\') || (substr($path, 0, 2) == '//');

			// Change potential windows directory separator
			if ((strpos($path, '\\') > 0) || (substr($path, 0, 1) == '\\'))
			{
				$path = strtr($path, '\\', '/');
			}
		}

		// Remove multiple slashes
		$path = str_replace('///', '/', $path);
		$path = str_replace('//', '/', $path);

		// Fix UNC paths
		if ($is_unc)
		{
			$path = '//' . ltrim($path, '/');
		}

		return rtrim($path, '/\\');
	}

	/**
	 * Is the path provided one which Forced Uninstall must never delete?
	 *
	 * A path is protected when it is the site's root, one of the known Joomla! core directories, one of the core
	 * files which live in a root folder, or — crucially — anything we cannot prove to be inside the site's root.
	 * Refusing the unprovable is deliberate: a manifest entry such as `../../x` or a path we cannot canonicalise
	 * has no business being recursively deleted.
	 *
	 * @param   string  $fileOrDir  The path to test.
	 *
	 * @return  bool  TRUE if the path must not be deleted.
	 * @since   1.1.0
	 */
	private function isProtectedPath(string $fileOrDir): bool
	{
		static $roots;
		static $coreDirs;
		static $coreFiles;

		$roots ??= $this->canonicaliseAll(
			[
				JPATH_ROOT,
				defined('JPATH_PUBLIC') ? JPATH_PUBLIC : JPATH_ROOT,
			]
		);

		$coreDirs ??= $this->canonicaliseAll(
			[
				defined('JPATH_PUBLIC') ? JPATH_PUBLIC : JPATH_ROOT,
				JPATH_CONFIGURATION,
				JPATH_ADMINISTRATOR,
				JPATH_LIBRARIES,
				JPATH_PLUGINS,
				JPATH_THEMES,
				JPATH_CACHE,
				JPATH_MANIFESTS,
				JPATH_API,
				JPATH_CLI,
				JPATH_ROOT . '/api',
				JPATH_ROOT . '/cli',
				JPATH_ROOT . '/components',
				JPATH_ROOT . '/images',
				JPATH_ROOT . '/includes',
				JPATH_ROOT . '/language',
				JPATH_ROOT . '/layouts',
				JPATH_ROOT . '/libraries',
				JPATH_ROOT . '/media',
				JPATH_ROOT . '/modules',
				JPATH_ROOT . '/plugins',
				JPATH_ROOT . '/templates',
				JPATH_ROOT . '/tmp',
				JPATH_ADMINISTRATOR . '/cache',
				JPATH_ADMINISTRATOR . '/components',
				JPATH_ADMINISTRATOR . '/help',
				JPATH_ADMINISTRATOR . '/includes',
				JPATH_ADMINISTRATOR . '/language',
				JPATH_ADMINISTRATOR . '/logs',
				JPATH_ADMINISTRATOR . '/manifests',
				JPATH_ADMINISTRATOR . '/modules',
				JPATH_ADMINISTRATOR . '/templates',
			]
		);

		if ($coreFiles === null)
		{
			$candidates = [JPATH_CONFIGURATION . '/configuration.php'];

			foreach ([JPATH_ROOT, defined('JPATH_PUBLIC') ? JPATH_PUBLIC : JPATH_ROOT, JPATH_ADMINISTRATOR, JPATH_API] as $folder)
			{
				foreach (['index.php', '.htaccess', 'htaccess.txt', 'web.config', 'web.config.txt'] as $file)
				{
					$candidates[] = $folder . '/' . $file;
				}
			}

			$coreFiles = $this->canonicaliseAll($candidates);
		}

		$target = $this->canonicalisePath($fileOrDir);

		// We could not work out where this path really is. Refuse it.
		if ($target === null)
		{
			return true;
		}

		$isInsideRoot = false;

		foreach ($roots as $root)
		{
			// The site's root itself. Immediate TRUE, so that it does not fall through the containment test.
			if ($this->pathsAreEqual($target, $root))
			{
				return true;
			}

			$isInsideRoot = $isInsideRoot || $this->isPathInside($target, $root);
		}

		// Anything outside the site's root is refused, whether or not it is a core path.
		if (!$isInsideRoot)
		{
			return true;
		}

		foreach (array_merge($coreDirs, $coreFiles) as $protected)
		{
			if ($this->pathsAreEqual($target, $protected))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Canonicalise a list of paths, dropping duplicates and anything which cannot be resolved.
	 *
	 * @param   array<string>  $paths  The paths to canonicalise.
	 *
	 * @return  array<string>
	 * @since   1.1.0
	 */
	private function canonicaliseAll(array $paths): array
	{
		return array_values(
			array_unique(
				array_filter(
					array_map($this->canonicalisePath(...), $paths),
					fn(?string $x) => $x !== null && $x !== ''
				)
			)
		);
	}

	/**
	 * Canonicalise a path, resolving `.`, `..` and symlinked parent directories.
	 *
	 * The last path segment is deliberately NOT resolved when it is a symlink. This keeps the "delete the link, not
	 * what it points to" semantics of safeRecursiveUnlink() intact, while still making sure the directory the link
	 * lives in is a real, unambiguous location.
	 *
	 * @param   string  $path  The path to canonicalise.
	 *
	 * @return  string|null  The canonical path, or NULL if it cannot be resolved.
	 * @since   1.1.0
	 */
	private function canonicalisePath(string $path): ?string
	{
		$path = $this->normalisePath($path);

		if ($path === '' || str_contains($path, "\0"))
		{
			return null;
		}

		// A symlink is resolved as "canonical parent" + "own name", so that the link itself remains the target.
		if (!@is_link($path))
		{
			$real = @realpath($path);

			if ($real !== false)
			{
				return $this->normalisePath($real);
			}
		}

		$parent = \dirname($path);

		// dirname() is idempotent on filesystem roots; there is nothing left to resolve.
		if ($parent === $path)
		{
			return $path;
		}

		$realParent = @realpath($parent);

		// The parent does not exist. We cannot prove where this path really is, so we refuse to guess.
		if ($realParent === false)
		{
			return null;
		}

		return $this->normalisePath($realParent) . '/' . basename($path);
	}

	/**
	 * Do two canonical paths refer to the same location?
	 *
	 * The comparison is case-insensitive on filesystems which are themselves case-insensitive.
	 *
	 * @param   string  $a  The first path.
	 * @param   string  $b  The second path.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function pathsAreEqual(string $a, string $b): bool
	{
		return $this->isCaseInsensitiveFilesystem() ? strcasecmp($a, $b) === 0 : $a === $b;
	}

	/**
	 * Is the canonical path $path a descendant of the canonical path $root?
	 *
	 * Unlike rebaseToRoot()'s plain string prefix test this is boundary-aware: `/var/www2/x` is not inside
	 * `/var/www`. A path equal to the root is NOT a descendant of it.
	 *
	 * @param   string  $path  The path to test.
	 * @param   string  $root  The root it should be under.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function isPathInside(string $path, string $root): bool
	{
		if ($root === '')
		{
			return false;
		}

		$prefix = rtrim($root, '/') . '/';

		return $this->isCaseInsensitiveFilesystem()
			? strncasecmp($path, $prefix, \strlen($prefix)) === 0
			: str_starts_with($path, $prefix);
	}

	/**
	 * Is the filesystem we are running on case-insensitive?
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function isCaseInsensitiveFilesystem(): bool
	{
		return \in_array(PHP_OS_FAMILY, ['Windows', 'Darwin'], true);
	}
}
