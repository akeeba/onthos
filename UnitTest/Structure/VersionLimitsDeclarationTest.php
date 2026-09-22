<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Structure;

defined('_JEXEC') || die;

use PHPUnit\Framework\TestCase;

/**
 * The supported PHP and Joomla range is declared once and repeated in two enforcing places.
 *
 * composer.json is canonical: `require.php` for PHP, `extra.akcompat.limit` for Joomla, both in the
 * `>=MIN <MAX` form. The package installer script (component/script.onthos.php) refuses to install
 * outside the range; VersionLimits refuses to run outside it. If any copy drifts, the component either
 * installs where it then refuses to run, or runs where it was never meant to.
 */
class VersionLimitsDeclarationTest extends TestCase
{
	public function testTheInstallerScriptMatchesComposerJson(): void
	{
		$script = $this->read('component/script.onthos.php');

		[$phpMin, $phpMax]       = $this->composerRange('php');
		[$joomlaMin, $joomlaMax] = $this->composerRange('joomla');

		$this->assertSame($phpMin, $this->assignment($script, 'minimumPhp'));
		$this->assertSame($phpMax, $this->assignment($script, 'maximumPhp'));
		$this->assertSame($joomlaMin, $this->assignment($script, 'minimumJoomla'));
		$this->assertSame($joomlaMax, $this->assignment($script, 'maximumJoomla'));
	}

	public function testVersionLimitsMatchesComposerJson(): void
	{
		$helper = $this->read('component/backend/src/Helper/VersionLimits.php');

		[$phpMin, $phpMax]       = $this->composerRange('php');
		[$joomlaMin, $joomlaMax] = $this->composerRange('joomla');

		$this->assertSame($phpMin, $this->assignment($helper, 'minPHPVersion'));
		$this->assertSame($phpMax, $this->assignment($helper, 'maxPHPVersion'));
		$this->assertSame($joomlaMin, $this->assignment($helper, 'minJoomlaVersion'));
		$this->assertSame($joomlaMax, $this->assignment($helper, 'maxJoomlaVersion'));
	}

	public function testComposerPlatformPinsTheMinimumPhpBranch(): void
	{
		$composer = json_decode($this->read('composer.json'), true, 512, JSON_THROW_ON_ERROR);
		[$phpMin] = $this->composerRange('php');

		$platform = (string) ($composer['config']['platform']['php'] ?? '');
		$this->assertStringStartsWith(implode('.', \array_slice(explode('.', $phpMin), 0, 2)) . '.', $platform);
	}

	/**
	 * @return array{0: string, 1: string}  [inclusive minimum, exclusive maximum]
	 */
	private function composerRange(string $which): array
	{
		$composer   = json_decode($this->read('composer.json'), true, 512, JSON_THROW_ON_ERROR);
		$constraint = $which === 'php' ? $composer['require']['php'] : $composer['extra']['akcompat']['limit'];

		$this->assertMatchesRegularExpression(
			'/^>=\s*[0-9.]+\s+<\s*[0-9.]+$/', $constraint, "composer.json's $which constraint is not in the >=MIN <MAX form."
		);

		preg_match('/^>=\s*([0-9.]+)\s+<\s*([0-9.]+)$/', $constraint, $m);

		return [$m[1], $m[2]];
	}

	private function assignment(string $source, string $variable): ?string
	{
		if (!preg_match('/\$' . preg_quote($variable, '/') . '\s*=\s*\'([0-9.]+)\'\s*;/', $source, $m))
		{
			$this->fail("No \$$variable = '…'; assignment found.");
		}

		return $m[1];
	}

	private function read(string $relative): string
	{
		return (string) file_get_contents(ONTHOS_UNITTEST_REPO . '/' . $relative);
	}
}
