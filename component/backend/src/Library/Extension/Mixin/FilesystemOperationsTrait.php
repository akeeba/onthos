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

		if ($this->pathsAreEqual($path, $root))
		{
			return '';
		}

		/**
		 * Boundary-aware on purpose. A plain string prefix test has no idea where a path segment ends, so a
		 * SIBLING folder sharing the root's name — `<root>2/x` against `<root>` — used to be rebased to `/x`,
		 * which the deletion sinks then resolved back to `<root>/x`: a file the extension does not own.
		 */
		if (!$this->isPathInside($path, $root))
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
				/**
				 * Link first, existence second.
				 *
				 * file_exists() FOLLOWS a symlink, so it is false for a dangling one. Asking it first
				 * dropped exactly the broken links this filter promises to keep — and a leftover made of
				 * dangling links was then invisible to the issue detectors and untouched by a Forced
				 * Uninstall, which is the one thing that could have cleaned it up.
				 *
				 * A link is kept whatever it points at. Use fileReallyExists() to judge that.
				 */
				if (@is_link($file))
				{
					return true;
				}

				if (!@file_exists($file))
				{
					return false;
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
	 * Resolve a path Forced Uninstall is about to delete, or refuse it outright.
	 *
	 * This is the single gate every deletion goes through. Joomla's own Folder::delete() and File::delete() run
	 * Path::check() for the same reason; Onthos does not use them, because it has to be able to remove a
	 * directory SYMLINK without following it, so it needs an equivalent of its own.
	 *
	 * A path is refused when it is a stream wrapper, when it cannot be canonicalised, when it resolves outside
	 * the site's root, or when it is a core Joomla! path. Otherwise the CANONICAL path is returned, and that —
	 * not the caller's string — is what gets deleted, so that what was checked is what is acted on.
	 *
	 * @param   string  $path  The path the caller wants to delete.
	 *
	 * @return  string|null  The canonical path to delete, or NULL if it must be refused.
	 * @since   1.1.0
	 */
	private function resolveDeletionTarget(string $path): ?string
	{
		/**
		 * A stream wrapper is never something we installed. realpath() already fails on `phar://` and friends,
		 * so this is belt and braces — but it is the kind of belt worth having in front of a recursive delete.
		 */
		if (preg_match('#^[a-z][a-z0-9+.\-]+://#i', $this->normalisePath($path)) === 1)
		{
			return null;
		}

		$target = $this->canonicalisePath($path);

		if ($target === null || $this->isProtectedCanonicalPath($target))
		{
			return null;
		}

		return $target;
	}

	/**
	 * Resolve `.` and `..` in a path TEXTUALLY, without touching the filesystem.
	 *
	 * canonicalisePath() is the right tool when a path is about to be deleted, but the wrong one while the
	 * extension's path list is being built: it needs the path to exist, and a path which does NOT exist is
	 * exactly what the Leftover and Partially Installed checks are looking for.
	 *
	 * @param   string  $path  The path to resolve.
	 *
	 * @return  string
	 * @since   1.1.0
	 */
	private function lexicalPath(string $path): string
	{
		$path     = $this->normalisePath($path);
		$absolute = str_starts_with($path, '/');
		$out      = [];

		foreach (explode('/', $path) as $segment)
		{
			if ($segment === '' || $segment === '.')
			{
				continue;
			}

			if ($segment !== '..')
			{
				$out[] = $segment;

				continue;
			}

			// A `..` which cannot go any higher is kept, so that the result stays visibly wrong rather than
			// silently becoming a different, valid path.
			if (empty($out) || end($out) === '..')
			{
				$out[] = '..';

				continue;
			}

			array_pop($out);
		}

		return ($absolute ? '/' : '') . implode('/', $out);
	}

	/**
	 * Build an absolute path from a base and a manifest-supplied relative path, refusing it if it escapes.
	 *
	 * Manifest values such as `<folder>../../x</folder>` or `<files target="../..">` are multi-segment paths,
	 * so isSafePathSegment() does not apply to them. They are resolved textually instead and required to stay
	 * within the base. A path EQUAL to the base is allowed through on purpose: `<media destination="">`
	 * resolves to the whole of `media/`, and it is better for that to reach the deletion gate, be refused and
	 * be REPORTED to the user than to disappear silently here.
	 *
	 * @param   string  $base      The folder the value is resolved against.
	 * @param   string  $relative  The manifest-supplied path.
	 *
	 * @return  string|null  The absolute path, or NULL if it escapes the base.
	 * @since   1.1.0
	 */
	final protected function containedPath(string $base, string $relative): ?string
	{
		$base     = $this->lexicalPath($base);
		$relative = trim($this->normalisePath($relative), '/');
		$resolved = $this->lexicalPath($base . '/' . $relative);

		if ($this->pathsAreEqual($resolved, $base) || $this->isPathInside($resolved, $base))
		{
			return $resolved;
		}

		return null;
	}

	/**
	 * Is this a single path segment we are willing to build a filesystem path out of?
	 *
	 * Used on the values Onthos does not control — an extension's `element` and `folder` columns, and a
	 * manifest's language `tag` — before they are interpolated into a path which a Forced Uninstall may later
	 * delete. Refusing them here catches what the deletion gate cannot: a crafted `element` such as
	 * `../../images/uploads` resolves to a path which IS inside the site root, so containment alone says yes.
	 *
	 * @param   string  $segment  The value to check.
	 *
	 * @return  bool
	 * @since   1.1.0
	 */
	private function isSafePathSegment(string $segment): bool
	{
		if ($segment === '' || $segment === '.' || str_contains($segment, '..'))
		{
			return false;
		}

		return preg_match('/^[A-Za-z0-9_.\-]+$/D', $segment) === 1;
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
		$target = $this->canonicalisePath($fileOrDir);

		// We could not work out where this path really is. Refuse it.
		if ($target === null)
		{
			return true;
		}

		return $this->isProtectedCanonicalPath($target);
	}

	/**
	 * The site root, the core directories and the core files, all canonical.
	 *
	 * @return  array{0: array<string>, 1: array<string>, 2: array<string>}
	 * @since   1.1.0
	 */
	private function getProtectedPaths(): array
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

		return [$roots, $coreDirs, $coreFiles];
	}

	/**
	 * The body of isProtectedPath(), for a path which has ALREADY been canonicalised.
	 *
	 * Split out so that resolveDeletionTarget() can canonicalise once instead of twice: a Forced Uninstall
	 * walks every file of an extension, and realpath() is a syscall.
	 *
	 * @param   string  $target  The canonical path to test.
	 *
	 * @return  bool  TRUE if the path must not be deleted.
	 * @since   1.1.0
	 */
	private function isProtectedCanonicalPath(string $target): bool
	{
		[$roots, $coreDirs, $coreFiles] = $this->getProtectedPaths();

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
