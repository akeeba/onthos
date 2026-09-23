<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Structure;

defined('_JEXEC') || die;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every PHP file under component/ refuses direct web access, in the canonical spelling.
 *
 * The older `defined('_JEXEC') or die();` is an equivalent guard, and two files used to carry it. Both are
 * gone — the error handler template was deleted, the installer script converted — so the test now requires
 * `defined('_JEXEC') || die;` exactly, which is what stops the old spelling creeping back in. The Composer
 * vendor folder is third-party code and is not scanned.
 */
class JexecGuardTest extends TestCase
{
	private const GUARD_PATTERN = '/defined\(\s*\'_JEXEC\'\s*\)\s*\|\|\s*die;/';

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function providePhpFiles(): array
	{
		$root  = ONTHOS_UNITTEST_REPO . '/component';
		$cases = [];

		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file)
		{
			if (!$file->isFile() || strtolower($file->getExtension()) !== 'php')
			{
				continue;
			}

			$relative = 'component' . str_replace('\\', '/', substr($file->getPathname(), \strlen($root)));

			if (str_starts_with($relative, 'component/backend/vendor/'))
			{
				continue;
			}

			$cases[$relative] = [$relative];
		}

		ksort($cases);

		return $cases;
	}

	#[DataProvider('providePhpFiles')]
	public function testThePhpFileCarriesAJexecGuard(string $relativePath): void
	{
		$this->assertMatchesRegularExpression(
			self::GUARD_PATTERN,
			file_get_contents(ONTHOS_UNITTEST_REPO . '/' . $relativePath),
			"$relativePath is missing the `defined('_JEXEC') || die;` guard."
		);
	}

	/**
	 * Guards the guard: if the scan stopped finding files, every test above would silently vanish.
	 */
	public function testTheScanCoversTheWholeComponent(): void
	{
		$files = array_keys(self::providePhpFiles());

		$this->assertGreaterThanOrEqual(80, \count($files));
		$this->assertContains('component/script.onthos.php', $files);
		$this->assertContains('component/backend/services/provider.php', $files);
		$this->assertContains('component/backend/tmpl/items/default.php', $files);
	}
}
