<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\Engine\Configuration;
use Akeeba\Onthos\IntegrationTest\Engine\ContainerCli;
use RuntimeException;

/**
 * Creates and reads back the fixtures on the provisioned site.
 *
 * Host-side façade. The work itself happens inside the php container, in assets/e2e-provision.php —
 * see that file's header for what it builds and why. What this class adds is the part tests touch:
 * run or re-run the provisioner, then hand out the ids and usernames it created, by name rather than
 * by magic number.
 *
 * Many Onthos actions destroy their fixture: an uninstalled extension is gone. A test that consumes
 * fixtures says so with {@see markConsumed()}; the next test class to start then re-provisions the
 * site before it runs. A run that consumes nothing pays nothing.
 */
class SiteProvisioner
{
	private const PROVISIONER = 'e2e-provision.php';

	private const MANIFEST = 'e2e-manifest.json';

	/**
	 * Marker file in the site root: some fixture was consumed since the last provisioning. A file, not
	 * a static, so a PHPUnit run against a stack kept up with --keep-containers also sees it.
	 */
	private const CONSUMED_MARKER = 'e2e-fixtures-consumed';

	private static ?self $instance = null;

	private Configuration $config;

	private ContainerCli $cli;

	private ?array $manifest = null;

	public function __construct(?Configuration $config = null)
	{
		$this->config = $config ?? Configuration::getInstance();
		$this->cli    = new ContainerCli($this->config);
	}

	/**
	 * The shared instance, so a whole PHPUnit run reads the manifest once.
	 */
	public static function getInstance(): self
	{
		return self::$instance ??= new self();
	}

	/**
	 * Run the provisioner, creating the fixtures from scratch. Re-running is a reset.
	 *
	 * @return  array  The manifest.
	 */
	public function provision(): array
	{
		$from = \dirname(__DIR__) . '/assets/' . self::PROVISIONER;
		$to   = $this->siteRoot() . '/' . self::PROVISIONER;

		if (!is_file($from) || !copy($from, $to))
		{
			throw new RuntimeException(sprintf('Could not copy %s to %s.', $from, $to));
		}

		[$exitCode, $output] = $this->cli->run(['php', self::PROVISIONER, $this->config->getUserPassword()]);

		if ($exitCode !== 0 || !str_contains($output, 'Provisioned.'))
		{
			throw new RuntimeException(sprintf("Fixture provisioning failed (exit %d):\n%s", $exitCode, $output));
		}

		@unlink($this->siteRoot() . '/' . self::CONSUMED_MARKER);

		return $this->manifest = $this->readManifest();
	}

	/**
	 * Record that a test has consumed (uninstalled, adopted, re-parented…) a fixture.
	 */
	public function markConsumed(): void
	{
		touch($this->siteRoot() . '/' . self::CONSUMED_MARKER);
	}

	/**
	 * Re-provision only if some earlier test consumed a fixture.
	 */
	public function provisionIfConsumed(): void
	{
		if (is_file($this->siteRoot() . '/' . self::CONSUMED_MARKER))
		{
			$this->provision();
		}
	}

	public function getManifest(): array
	{
		return $this->manifest ??= $this->readManifest();
	}

	/**
	 * The extension_id of a fixture extension, by element: 'e2etoggle', 'com_e2ecomp', 'pkg_e2epkg'…
	 */
	public function extensionId(string $element): int
	{
		return (int) $this->lookup('extensions', $element);
	}

	public function userId(string $role): int
	{
		return (int) $this->lookup('users', $role);
	}

	public function username(string $role): string
	{
		return (string) $this->lookup('usernames', $role);
	}

	/**
	 * What the site's own ACL said about a role when it was provisioned.
	 *
	 * @return  array<string, bool>  Action => allowed.
	 */
	public function authorisation(string $role): array
	{
		return (array) $this->lookup('authorise', $role);
	}

	/**
	 * Read a manifest value, failing loudly when it is absent. A missing key means the fixture a test
	 * needs was never created; carrying on with 0 would make a request the site quite correctly
	 * refuses, and the test would pass while proving nothing.
	 */
	private function lookup(string $section, string $key)
	{
		$manifest = $this->getManifest();

		if (!isset($manifest[$section]) || !array_key_exists($key, $manifest[$section]))
		{
			throw new RuntimeException(
				sprintf(
					'The fixture manifest has no %s named "%s". Known: %s',
					rtrim($section, 's'),
					$key,
					implode(', ', array_keys($manifest[$section] ?? [])) ?: '(none)'
				)
			);
		}

		return $manifest[$section][$key];
	}

	private function readManifest(): array
	{
		$file = $this->siteRoot() . '/' . self::MANIFEST;

		if (!is_file($file))
		{
			throw new RuntimeException(sprintf('No fixture manifest at %s. Run tests/integration/docker/run.sh.', $file));
		}

		$data = json_decode((string) file_get_contents($file), true);

		if (!is_array($data))
		{
			throw new RuntimeException(sprintf('The fixture manifest at %s is not valid JSON.', $file));
		}

		return $data;
	}

	private function siteRoot(): string
	{
		$root = rtrim($this->config->getSiteRoot(), '/');

		if (!is_dir($root))
		{
			throw new RuntimeException(sprintf('The site root %s does not exist. Run tests/integration/docker/run.sh first.', $root));
		}

		return $root;
	}
}
