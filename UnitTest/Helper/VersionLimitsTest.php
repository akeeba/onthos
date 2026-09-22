<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Helper;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Helper\VersionLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * VersionLimits refuses to let the component run outside its supported PHP and Joomla range.
 *
 * Minimums are inclusive, maximums are EXCLUSIVE (`>= max` is refused), matching the installer
 * script's preflight(). The class caches its verdict in a private static, so every test resets it, and
 * moves the LIMITS rather than the environment: PHP_VERSION cannot be changed, and JVERSION is fixed
 * by the bootstrap (6.1.0).
 */
#[CoversClass(VersionLimits::class)]
class VersionLimitsTest extends TestCase
{
	private const LIMIT_PROPERTIES = ['minPHPVersion', 'maxPHPVersion', 'minJoomlaVersion', 'maxJoomlaVersion'];

	/** @var array<string,string> */
	private array $originalLimits = [];

	protected function setUp(): void
	{
		parent::setUp();

		foreach (self::LIMIT_PROPERTIES as $name)
		{
			$this->originalLimits[$name] = $this->property($name)->getValue();
		}

		$this->resetVerdict();
	}

	protected function tearDown(): void
	{
		foreach ($this->originalLimits as $name => $value)
		{
			$this->property($name)->setValue(null, $value);
		}

		$this->resetVerdict();

		parent::tearDown();
	}

	public function testTheShippedLimitsAcceptTheTestEnvironment(): void
	{
		$this->assertTrue(VersionLimits::isCompatible());

		VersionLimits::throwIfVersionsIncompatible();
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function provideBoundaries(): array
	{
		$php = self::phpMajorMinorPatch();

		return [
			'PHP equal to the minimum is allowed'        => ['minPHPVersion', $php, true],
			'PHP below the minimum is refused'           => ['minPHPVersion', self::bump($php), false],
			'PHP equal to the maximum is refused'        => ['maxPHPVersion', $php, false],
			'PHP just below the maximum is allowed'      => ['maxPHPVersion', self::bump($php), true],
			'Joomla equal to the minimum is allowed'     => ['minJoomlaVersion', '6.1.0', true],
			'Joomla below the minimum is refused'        => ['minJoomlaVersion', '6.1.1', false],
			'Joomla equal to the maximum is refused'     => ['maxJoomlaVersion', '6.1.0', false],
			'Joomla just below the maximum is allowed'   => ['maxJoomlaVersion', '6.1.1', true],
			'A short maximum covers the whole branch'    => ['maxJoomlaVersion', '6.1', false],
		];
	}

	#[DataProvider('provideBoundaries')]
	public function testTheBoundIsAppliedWithTheRightInclusivity(string $limit, string $value, bool $compatible): void
	{
		$this->property($limit)->setValue(null, $value);

		$this->assertSame($compatible, VersionLimits::isCompatible());
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function provideRefusals(): array
	{
		return [
			'PHP too low'     => ['minPHPVersion', '99.0.0', 'isPHPTooLow', 'requires PHP 99.0.0 or later'],
			'PHP too high'    => ['maxPHPVersion', '5.0', 'isPHPTooHigh', 'PHP versions lower than 5.0'],
			'Joomla too low'  => ['minJoomlaVersion', '99.0.0', 'isJoomlaTooLow', 'requires Joomla 99.0.0 or later'],
			'Joomla too high' => ['maxJoomlaVersion', '4.0', 'isJoomlaTooHigh', 'Joomla versions lower than 4.0'],
		];
	}

	#[DataProvider('provideRefusals')]
	public function testAnUnsupportedEnvironmentIsRefusedWithTheReason(
		string $limit, string $value, string $predicate, string $expectedMessage
	): void
	{
		$this->property($limit)->setValue(null, $value);

		$this->assertFalse(VersionLimits::isCompatible());
		$this->assertTrue(VersionLimits::$predicate());

		try
		{
			VersionLimits::throwIfVersionsIncompatible();

			$this->fail('An unsupported environment was not refused.');
		}
		catch (RuntimeException $e)
		{
			$this->assertStringContainsString('Onthos', $e->getMessage());
			$this->assertStringContainsString($expectedMessage, $e->getMessage());
		}
	}

	public function testOnlyTheFailingPredicateReportsAProblem(): void
	{
		$this->property('maxPHPVersion')->setValue(null, '5.0');

		$this->assertTrue(VersionLimits::isPHPTooHigh());
		$this->assertFalse(VersionLimits::isPHPTooLow());
		$this->assertFalse(VersionLimits::isJoomlaTooLow());
		$this->assertFalse(VersionLimits::isJoomlaTooHigh());
	}

	/**
	 * The PHP message names the running PHP version, the Joomla message the running Joomla version: that
	 * is what the administrator needs to act on.
	 */
	public function testTheMessageNamesTheRunningVersion(): void
	{
		$this->property('maxJoomlaVersion')->setValue(null, '6.0');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('You are currently using Joomla 6.1.0');

		VersionLimits::throwIfVersionsIncompatible();
	}

	private function property(string $name): ReflectionProperty
	{
		return new ReflectionProperty(VersionLimits::class, $name);
	}

	private function resetVerdict(): void
	{
		$this->property('incompatibleReason')->setValue(null, []);
	}

	private static function phpMajorMinorPatch(): string
	{
		return sprintf('%d.%d.%d', PHP_MAJOR_VERSION, PHP_MINOR_VERSION, PHP_RELEASE_VERSION);
	}

	/**
	 * The next patch release after $version, i.e. the smallest version strictly above it.
	 */
	private static function bump(string $version): string
	{
		[$major, $minor, $patch] = array_map('intval', explode('.', $version));

		return sprintf('%d.%d.%d', $major, $minor, $patch + 1);
	}
}
