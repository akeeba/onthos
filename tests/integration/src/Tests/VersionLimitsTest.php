<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;
use Akeeba\Onthos\IntegrationTest\Engine\Surfer;

/**
 * In an unsupported environment Onthos refuses to run — and says exactly why only to a Super User.
 *
 * An unsupported environment is simulated the only way it can be without rebuilding the stack: by
 * lowering the maximum PHP version in the INSTALLED copy of VersionLimits, below the PHP the site is
 * actually running. The original file is always put back.
 */
class VersionLimitsTest extends AbstractE2ETestCase
{
	private string $installedFile;

	private ?string $original = null;

	protected function setUp(): void
	{
		parent::setUp();

		$this->installedFile = static::$config->getSiteRoot() . '/administrator/components/com_onthos/src/Helper/VersionLimits.php';
		$this->original      = (string) file_get_contents($this->installedFile);
	}

	protected function tearDown(): void
	{
		if ($this->original !== null)
		{
			file_put_contents($this->installedFile, $this->original);

			$this->waitUntil(fn(): bool => !$this->onthosRefusesToRun(), 'the site runs the restored VersionLimits');
		}

		parent::tearDown();
	}

	public function testTheSuperUserIsToldExactlyWhy(): void
	{
		$surfer = $this->superUser();

		$this->simulateUnsupportedPhp();

		$response = $surfer->get($this->adminUrl());

		$this->assertGreaterThanOrEqual(400, $response->code, $response->summary());
		$this->assertBodyContains('only compatible with PHP versions lower than 8.0', $response);
		$this->assertBodyContains((string) static::$fixtures->getManifest()['php'], $response);
		$this->assertSame([], $this->listedIds($response), 'Onthos ran anyway.');
	}

	/**
	 * The permission check comes first, so someone who may not use Onthos learns nothing about the
	 * server from it.
	 */
	public function testSomeoneWhoMayNotUseOnthosLearnsNothingAboutTheServer(): void
	{
		$surfer = $this->manager();

		$this->simulateUnsupportedPhp();

		$response = $surfer->get($this->adminUrl());

		$this->assertRefused($surfer, $response);
		$this->assertBodyNotContains('only compatible with PHP', $response);
		$this->assertBodyNotContains((string) static::$fixtures->getManifest()['php'], $response);
	}

	/**
	 * Make the running PHP "too new". Called after any login, so that only the request under test can
	 * trip over it.
	 */
	private function simulateUnsupportedPhp(): void
	{
		$lowered = preg_replace('/(private static string \$maxPHPVersion = )\'[0-9.]+\';/', "\$1'8.0';", $this->original, 1, $count);

		$this->assertSame(1, $count, 'Could not find $maxPHPVersion in the installed VersionLimits.php.');

		file_put_contents($this->installedFile, $lowered);

		$this->waitUntil(fn(): bool => $this->onthosRefusesToRun(), 'the site runs the lowered VersionLimits');
	}

	/**
	 * Probed with a separate Super User session, so the test's own sessions are left alone.
	 */
	private function onthosRefusesToRun(): bool
	{
		[$username, $password] = static::$config->getAdminCredentials();

		$probe = new Surfer(static::$config->getSiteUrl());
		$this->session->loginBackend($probe, $username, $password);

		return str_contains($probe->get($this->adminUrl())->body, 'only compatible with PHP versions lower than');
	}
}
