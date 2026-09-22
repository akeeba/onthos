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
		$this->knownBug(
			'FilesystemOperationsTrait::rebaseToRoot() compares against JPATH_ROOT without a trailing '
			. 'slash, so "' . JPATH_ROOT . '2/x" is rebased to "/x" instead of being left alone.'
		);

		$this->assertSame(JPATH_ROOT . '2/x', $this->harness->callRebaseToRoot(JPATH_ROOT . '2/x'));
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

	private function relativeToScratch(string $pathRelativeToRoot): string
	{
		return substr($pathRelativeToRoot, \strlen($this->site->base()) + 1);
	}
}
