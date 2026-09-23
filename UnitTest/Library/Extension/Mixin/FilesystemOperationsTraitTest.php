<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Extension\Mixin;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\FilesystemOperationsTrait;
use Akeeba\Onthos\UnitTest\Stubs\KnownBugTrait;
use Akeeba\Onthos\UnitTest\Stubs\SiteRoot;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The path helpers every issue detector and every uninstallation step decides on.
 *
 * fileReallyExists() is what separates "installed" from "leftover", so its symlink handling matters: a
 * symlink whose target is gone is NOT an installed file, and must be reported so it can be cleaned up.
 * All fixtures are real files and links inside the disposable fake site root.
 */
#[CoversTrait(FilesystemOperationsTrait::class)]
class FilesystemOperationsTraitTest extends TestCase
{
	use KnownBugTrait;

	private FilesystemOperationsHarness $harness;

	private SiteRoot $site;

	protected function setUp(): void
	{
		parent::setUp();

		$this->harness = new FilesystemOperationsHarness();
		$this->site    = new SiteRoot();
	}

	protected function tearDown(): void
	{
		$this->site->remove();

		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function providePathsToNormalise(): array
	{
		return [
			'double slashes'   => ['/var//www//html', '/var/www/html'],
			'triple slashes'   => ['/var///www', '/var/www'],
			'four slashes'     => ['/var////www', '/var/www'],
			'trailing slash'   => ['/var/www/html/', '/var/www/html'],
			'relative path'    => ['media//com_foo/', 'media/com_foo'],
			'already normal'   => ['/var/www/html', '/var/www/html'],
		];
	}

	#[DataProvider('providePathsToNormalise')]
	public function testPathsAreNormalised(string $input, string $expected): void
	{
		$this->assertSame($expected, $this->harness->callNormalisePath($input));
	}

	public function testAPathInsideTheRootIsRebasedToARelativePath(): void
	{
		$this->assertSame('media/com_foo', $this->harness->callRebaseToRoot(JPATH_ROOT . '/media/com_foo'));
		$this->assertSame('media/com_foo', $this->harness->callRebaseToRoot(JPATH_ROOT . '//media//com_foo/'));
	}

	public function testAPathOutsideTheRootIsLeftAlone(): void
	{
		$this->assertSame('/somewhere/else', $this->harness->callRebaseToRoot('/somewhere/else'));
		$this->assertSame('media/com_foo', $this->harness->callRebaseToRoot('media/com_foo'));
	}

	/**
	 * rebaseToRoot() checks str_starts_with($path, $root) without a trailing separator, so a SIBLING
	 * folder whose name merely begins with the root's name ("/var/www/html2/x" against "/var/www/html")
	 * is treated as inside the root and mangled to "/x". Latent: nothing in the component builds such a
	 * path from the JPATH_* constants today.
	 */
	public function testASiblingFolderSharingTheRootsNamePrefixIsNotInsideTheRoot(): void
	{
		$this->assertSame(JPATH_ROOT . '2/x', $this->harness->callRebaseToRoot(JPATH_ROOT . '2/x'));
	}

	public function testTheRootItselfRebasesToTheEmptyString(): void
	{
		$this->assertSame('', $this->harness->callRebaseToRoot(JPATH_ROOT));
		$this->assertSame('', $this->harness->callRebaseToRoot(JPATH_ROOT . '/'));
	}

	public function testAPlainFileReallyExists(): void
	{
		$this->assertTrue($this->harness->fileReallyExists(JPATH_ROOT . '/' . $this->site->file('a.txt')));
		$this->assertTrue($this->harness->fileReallyExists(JPATH_ROOT . '/' . $this->site->dir('folder')));
	}

	public function testAMissingFileDoesNotExist(): void
	{
		$this->assertFalse($this->harness->fileReallyExists($this->site->absolute('nope.txt')));
	}

	public function testAnAbsoluteSymlinkToAnExistingTargetExists(): void
	{
		$target = $this->site->absolute($this->relativeToScratch($this->site->file('target.txt')));
		$link   = $this->site->symlink($target, 'link.txt');

		$this->assertTrue($this->harness->fileReallyExists(JPATH_ROOT . '/' . $link));
	}

	public function testABrokenAbsoluteSymlinkDoesNotExist(): void
	{
		$link = $this->site->symlink($this->site->absolute('gone.txt'), 'link.txt');

		$this->assertTrue(is_link(JPATH_ROOT . '/' . $link), 'Fixture: the link itself must exist.');
		$this->assertFalse($this->harness->fileReallyExists(JPATH_ROOT . '/' . $link));
	}

	public function testARelativeSymlinkToAnExistingTargetExists(): void
	{
		$this->site->file('sub/target.txt');
		$link = $this->site->symlink('sub/target.txt', 'link.txt');

		$this->assertTrue($this->harness->fileReallyExists(JPATH_ROOT . '/' . $link));
	}

	public function testARelativeSymlinkToAMissingTargetDoesNotExist(): void
	{
		$link = $this->site->symlink('sub/gone.txt', 'link.txt');

		$this->assertTrue(is_link(JPATH_ROOT . '/' . $link), 'Fixture: the link itself must exist.');
		$this->assertFalse($this->harness->fileReallyExists(JPATH_ROOT . '/' . $link));
	}

	public function testFilteringFilesKeepsOnlyExistingFilesRebasedAndDeduplicated(): void
	{
		$file = $this->site->file('a.txt');
		$dir  = $this->site->dir('folder');

		$result = $this->harness->callFilterFilesArray(
			[
				JPATH_ROOT . '/' . $file,
				JPATH_ROOT . '//' . $file,
				JPATH_ROOT . '/' . $dir,
				$this->site->absolute('missing.txt'),
				'',
			]
		);

		$this->assertSame([$file], array_values($result));
	}

	public function testFilteringDirectoriesKeepsOnlyExistingDirectories(): void
	{
		$file = $this->site->file('a.txt');
		$dir  = $this->site->dir('folder');

		$result = $this->harness->callFilterDirectoriesArray(
			[JPATH_ROOT . '/' . $file, JPATH_ROOT . '/' . $dir . '/', $this->site->absolute('missing')]
		);

		$this->assertSame([$dir], array_values($result));
	}

	public function testFilteringWithoutRebasingKeepsAbsolutePaths(): void
	{
		$file = $this->site->file('a.txt');

		$this->assertSame([JPATH_ROOT . '/' . $file], array_values($this->harness->callFilterFilesArray([JPATH_ROOT . '/' . $file], false)));
	}

	public function testAWorkingSymlinkIsKeptWhateverItPointsTo(): void
	{
		$this->site->dir('realdir');
		$link = $this->site->symlink($this->site->absolute('realdir'), 'linkdir');

		// A symlink to a folder is kept even when filtering for FILES: links are not type-checked.
		$this->assertSame([$link], array_values($this->harness->callFilterFilesArray([JPATH_ROOT . '/' . $link])));
		$this->assertSame([$link], array_values($this->harness->callFilterDirectoriesArray([JPATH_ROOT . '/' . $link])));
	}

	/**
	 * The docblock of filterFileOrDirArray() promises: "Symlinks will be reported if they exist, even if
	 * they point to a non-existent location", and its closure says broken links are left for
	 * fileReallyExists() to judge. But the closure's FIRST check is file_exists(), which follows the link
	 * and returns false for a dangling one, so the link is dropped before the is_link() branch is reached.
	 *
	 * Effect: a File extension whose manifest-listed folder is now a dangling symlink loses that entry
	 * from getDirectories(), so a Forced Uninstall leaves the dangling link behind and the leftover checks
	 * never see it.
	 */
	public function testABrokenSymlinkIsKeptSoThatItCanBeCleanedUp(): void
	{
		$this->knownBug(
			'FilesystemOperationsTrait::filterFileOrDirArray() tests file_exists() before is_link(); '
			. 'file_exists() is false for a dangling symlink, so broken links are dropped, contrary to the method\'s '
			. 'documented contract.'
		);

		$link = $this->site->symlink($this->site->absolute('gone'), 'dangling');

		$this->assertSame([$link], array_values($this->harness->callFilterDirectoriesArray([JPATH_ROOT . '/' . $link])));
	}

	public function testAnExistingPathIsCanonicalised(): void
	{
		$file = $this->site->absolute('a.txt');
		$this->site->file('a.txt');

		$this->assertSame(realpath($file), $this->harness->callCanonicalisePath($file));
	}

	public function testRelativeSegmentsAreResolvedAway(): void
	{
		$this->site->file('sub/a.txt');

		$this->assertSame(
			realpath($this->site->absolute('sub/a.txt')),
			$this->harness->callCanonicalisePath($this->site->absolute('sub/./../sub/a.txt'))
		);
	}

	/**
	 * Forced Uninstall deletes paths which may not exist yet (or any more). A missing leaf whose parent is
	 * real must still resolve, or nothing could ever be deleted; a missing parent must NOT, because we
	 * cannot then prove where the path really is.
	 */
	public function testAMissingLeafResolvesAgainstItsRealParent(): void
	{
		$this->site->dir('sub');

		$this->assertSame(
			realpath($this->site->absolute('sub')) . '/gone.txt',
			$this->harness->callCanonicalisePath($this->site->absolute('sub/gone.txt'))
		);
	}

	public function testAPathWhoseParentIsMissingCannotBeCanonicalised(): void
	{
		$this->assertNull($this->harness->callCanonicalisePath($this->site->absolute('nope/nope/a.txt')));
	}

	/**
	 * safeRecursiveUnlink() deletes a symlink itself rather than what it points to, so canonicalising must
	 * not follow the final link — otherwise the guard would judge the link's target instead of the link.
	 */
	public function testTheFinalSymlinkIsNotFollowed(): void
	{
		$this->site->file('target.txt');
		$link = $this->site->absolute('link.txt');
		$this->site->symlink($this->site->absolute('target.txt'), 'link.txt');

		$this->assertSame(
			realpath($this->site->absolute('.')) . '/link.txt',
			$this->harness->callCanonicalisePath($link)
		);
	}

	public function testContainmentIsBoundaryAware(): void
	{
		$this->assertTrue($this->harness->callIsPathInside('/var/www/html/x', '/var/www/html'));
		$this->assertFalse($this->harness->callIsPathInside('/var/www/html2/x', '/var/www/html'));
		$this->assertFalse($this->harness->callIsPathInside('/var/www/html', '/var/www/html'), 'A path is not inside itself.');
		$this->assertFalse($this->harness->callIsPathInside('/var/www/html/x', ''));
	}

	/**
	 * The guard which stands between Forced Uninstall and the site. It used to match nothing at all, so a
	 * `file` extension whose manifest named <folder>images</folder> had that whole folder — uploads and all
	 * — deleted. See known-issues.md #1.
	 */
	public function testTheSiteRootAndTheCoreFoldersAreProtected(): void
	{
		foreach ([JPATH_ROOT, JPATH_ROOT . '/images', JPATH_ROOT . '/media', JPATH_ADMINISTRATOR, JPATH_LIBRARIES] as $path)
		{
			@mkdir($path, 0777, true);

			$this->assertTrue($this->harness->callIsProtectedPath($path), "$path must be protected.");
		}
	}

	public function testCoreFilesInTheRootFoldersAreProtected(): void
	{
		foreach ([JPATH_ROOT . '/configuration.php', JPATH_ROOT . '/index.php', JPATH_ROOT . '/.htaccess', JPATH_ROOT . '/web.config'] as $path)
		{
			$this->assertTrue($this->harness->callIsProtectedPath($path), "$path must be protected.");
		}
	}

	public function testAnExtensionsOwnFolderIsNotProtected(): void
	{
		@mkdir(JPATH_ROOT . '/media', 0777, true);
		@mkdir(JPATH_ADMINISTRATOR . '/components', 0777, true);

		$this->assertFalse($this->harness->callIsProtectedPath(JPATH_ROOT . '/' . $this->site->dir('e2e_owned')));
		$this->assertFalse($this->harness->callIsProtectedPath(JPATH_ROOT . '/media/com_example'));
		$this->assertFalse($this->harness->callIsProtectedPath(JPATH_ADMINISTRATOR . '/components/com_example'));
	}

	/**
	 * A manifest entry of `../../x`, or anything else resolving outside the site, is refused rather than
	 * deleted. The old guard answered "not a core directory, go ahead" for every one of them.
	 */
	public function testAnythingOutsideTheSiteRootIsProtected(): void
	{
		$this->assertTrue($this->harness->callIsProtectedPath(JPATH_ROOT . '/../..'));
		$this->assertTrue($this->harness->callIsProtectedPath(JPATH_ROOT . '/media/../../etc'));
		$this->assertTrue($this->harness->callIsProtectedPath('/etc'));
		$this->assertTrue($this->harness->callIsProtectedPath(JPATH_ROOT . '2/x'), 'A sibling sharing the root name prefix is outside the root.');
	}

	public function testAPathWhichCannotBeResolvedIsProtected(): void
	{
		$this->assertTrue($this->harness->callIsProtectedPath(''));
		$this->assertTrue($this->harness->callIsProtectedPath($this->site->absolute('nope/nope/x')));
	}

	public function testADeletionTargetInsideTheRootResolvesToItsCanonicalPath(): void
	{
		$file = $this->site->absolute('a.txt');
		$this->site->file('a.txt');

		$this->assertSame(realpath($file), $this->harness->callResolveDeletionTarget($file));
	}

	/**
	 * What was checked has to be what is acted on, so the gate hands back the CANONICAL path rather than the
	 * string it was given.
	 */
	public function testADeletionTargetIsReturnedCanonicalised(): void
	{
		$this->site->file('sub/a.txt');

		$this->assertSame(
			realpath($this->site->absolute('sub/a.txt')),
			$this->harness->callResolveDeletionTarget($this->site->absolute('sub/./../sub/a.txt'))
		);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provideRefusedDeletionTargets(): array
	{
		return [
			'the site root'       => [JPATH_ROOT],
			'a core directory'    => [JPATH_ROOT . '/media'],
			'a core file'         => [JPATH_ROOT . '/configuration.php'],
			'traversal out'       => [JPATH_ROOT . '/../..'],
			'traversal mid-path'  => [JPATH_ROOT . '/media/../../etc'],
			'outside the root'    => ['/etc'],
			'sibling prefix'      => [JPATH_ROOT . '2/x'],
			'php stream wrapper'  => ['php://filter/resource=x'],
			'phar stream wrapper' => ['phar:///tmp/x.phar/y'],
			'http stream wrapper' => ['https://example.com/x'],
			'empty'               => [''],
		];
	}

	#[DataProvider('provideRefusedDeletionTargets')]
	public function testDeletionTargetsWhichMustBeRefused(string $path): void
	{
		@mkdir(JPATH_ROOT . '/media', 0777, true);

		$this->assertNull($this->harness->callResolveDeletionTarget($path));
	}

	public function testAPathWithANulByteIsRefused(): void
	{
		$this->assertNull($this->harness->callResolveDeletionTarget(JPATH_ROOT . "/media\0/x"));
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function providePathSegments(): array
	{
		return [
			'a component'        => ['com_example', true],
			'a plugin folder'    => ['system', true],
			'a language tag'     => ['en-GB', true],
			'a dotted name'      => ['files_joomla.v6', true],
			'parent traversal'   => ['..', false],
			'embedded traversal' => ['../../images/uploads', false],
			'dot dot inside'     => ['a..b', false],
			'current directory'  => ['.', false],
			'a separator'        => ['a/b', false],
			'a backslash'        => ['a\\b', false],
			'empty'              => ['', false],
			'a NUL byte'         => ["a\0b", false],
			'a newline'          => ["en-GB\n", false],
			'a stream wrapper'   => ['php://x', false],
		];
	}

	#[DataProvider('providePathSegments')]
	public function testPathSegmentsFromUntrustedSourcesAreValidated(string $segment, bool $expected): void
	{
		$this->assertSame($expected, $this->harness->callIsSafePathSegment($segment));
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function providePathsToResolveLexically(): array
	{
		return [
			'a single dot'         => ['/a/./b', '/a/b'],
			'a parent'             => ['/a/b/../c', '/a/c'],
			'several parents'      => ['/a/b/c/../../d', '/a/d'],
			'trailing parent'      => ['/a/b/..', '/a'],
			'nothing to resolve'   => ['/a/b/c', '/a/b/c'],
			'a relative path'      => ['a/../b', 'b'],
			'climbing past the top' => ['/a/../../b', '/../b'],
		];
	}

	/**
	 * Path lists are built for extensions whose files may be MISSING — that is what the Leftover and
	 * Partially Installed checks look for — so `.` and `..` have to be resolved without touching the disk.
	 */
	#[DataProvider('providePathsToResolveLexically')]
	public function testPathsAreResolvedWithoutTouchingTheFilesystem(string $input, string $expected): void
	{
		$this->assertSame($expected, $this->harness->callLexicalPath($input));
	}

	public function testAManifestPathIsResolvedAgainstItsBase(): void
	{
		$this->assertSame('/site/administrator/templates', $this->harness->callContainedPath('/site/administrator', 'templates'));
		$this->assertSame('/site/media/com_x', $this->harness->callContainedPath('/site/media', 'com_x'));
		$this->assertSame('/site/media/a/b', $this->harness->callContainedPath('/site/media', '/a/b/'));
	}

	/**
	 * `<media destination="">` resolves to the whole of media/. It is deliberately NOT dropped here: it
	 * reaches the deletion gate, which refuses it AND reports the refusal to the user.
	 */
	public function testAManifestPathEqualToItsBaseIsKept(): void
	{
		$this->assertSame('/site/media', $this->harness->callContainedPath('/site/media', ''));
		$this->assertSame('/site/media', $this->harness->callContainedPath('/site/media', '.'));
	}

	public function testAManifestPathEscapingItsBaseIsRefused(): void
	{
		$this->assertNull($this->harness->callContainedPath('/site/media', '../../etc'));
		$this->assertNull($this->harness->callContainedPath('/site/media', '..'));
		$this->assertNull($this->harness->callContainedPath('/site', '../..'));
		$this->assertNull($this->harness->callContainedPath('/site/media', 'a/../../b'));
	}

	public function testAManifestPathIsNotFooledBySiblingNames(): void
	{
		$this->assertNull($this->harness->callContainedPath('/site/media', '../media2/x'));
	}

	private function relativeToScratch(string $pathRelativeToRoot): string
	{
		return substr($pathRelativeToRoot, \strlen($this->site->base()) + 1);
	}
}
