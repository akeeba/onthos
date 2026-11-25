<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2025-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Collects the issues Onthos reports on pristine core extensions of a Joomla version family, and merges
 * them into the generated component/backend/src/known_core_issues.json data file.
 *
 * Usage:
 *   composer collect-known-core-issues 6.2
 *
 * What it does:
 *   1. Resolves the family to a downloadable Joomla release: the newest stable in the family, or — when
 *      none exists yet — the newest pre-release (RC, then beta, then alpha).
 *   2. Downloads the full package into tests/integration/inbox/ (skipped when a matching package is
 *      already there).
 *   3. Provisions a pristine, fixture-free Joomla site in the Dockerised E2E stack.
 *   4. Runs tests/integration/tools/known-issues-collector.php inside the container against that site.
 *   5. Replaces the family's records in known_core_issues.json with what the collector reports.
 *   6. Tears the stack down.
 *
 * Core extension XML manifests only change once per minor version, so one collection per family is exact.
 * The data file is generated: do not hand-edit it; re-run this command instead.
 */

$family = $argv[1] ?? '';

if (!preg_match('/^\d+\.\d+$/', $family))
{
	fwrite(STDERR, "Usage: composer collect-known-core-issues <major.minor>\n");
	exit(1);
}

$repoRoot   = \dirname(__DIR__, 2);
$dockerDir  = $repoRoot . '/tests/integration/docker';
$inboxDir   = $repoRoot . '/tests/integration/inbox';
$dataFile   = $repoRoot . '/component/backend/src/known_core_issues.json';
$collector  = $repoRoot . '/tests/integration/tools/known-issues-collector.php';
$composeYml = $dockerDir . '/docker-compose.yml';

// The PHP to build the stack with, per Joomla family: the same minimums as JOOMLA_MATRIX in run.sh.
$phpForFamily = [
	'5.4' => '8.1',
];

$phpVersion = $phpForFamily[$family] ?? '8.3';

/**
 * Runs a command, streaming its output, and exits with a message + teardown when it fails.
 */
function run(string ...$command): void
{
	echo "\033[0;34m==>\033[0m " . implode(' ', $command) . "\n";

	$process = proc_open(
		$command,
		[
			0 => STDIN,
			1 => STDOUT,
			2 => STDERR,
		],
		$pipes,
		\dirname(__DIR__, 2)
	);

	if (!is_resource($process))
	{
		teardown();
		fwrite(STDERR, "Could not start: {$command[0]}\n");
		exit(1);
	}

	$status = proc_close($process);

	if ($status !== 0)
	{
		teardown();
		fwrite(STDERR, "Command failed with exit code {$status}: " . implode(' ', $command) . "\n");
		exit(1);
	}
}

/**
 * Best-effort tear-down of the Docker stack.
 */
function teardown(): void
{
	global $dockerDir;

	if (!is_dir($dockerDir))
	{
		return;
	}

	echo "\033[0;34m==>\033[0m Tearing the stack down\n";

	$process = proc_open(
		['bash', $dockerDir . '/run.sh', '--host=local', '--down'],
		[0 => STDIN, 1 => STDOUT, 2 => STDERR],
		$pipes,
		$dockerDir
	);

	if (is_resource($process))
	{
		proc_close($process);
	}
}

/**
 * Runs a command and returns its captured stdout. Exits with teardown when it fails.
 */
function capture(string ...$command): string
{
	$process = proc_open(
		$command,
		[
			0 => ['file', '/dev/null', 'r'],
			1 => ['pipe', 'w'],
			2 => ['pipe', 'w'],
		],
		$pipes,
		\dirname(__DIR__, 2)
	);

	if (!is_resource($process))
	{
		teardown();
		fwrite(STDERR, "Could not start: {$command[0]}\n");
		exit(1);
	}

	$stdout = stream_get_contents($pipes[1]);
	$stderr = stream_get_contents($pipes[2]);

	fclose($pipes[1]);
	fclose($pipes[2]);

	$status = proc_close($process);

	if ($status !== 0)
	{
		teardown();
		fwrite(STDERR, "Command failed with exit code {$status}: " . implode(' ', $command) . "\n");
		fwrite(STDERR, $stderr . "\n");
		exit(1);
	}

	return $stdout;
}

/**
 * The GitHub API token, when one is available in the environment.
 */
function githubToken(): ?string
{
	return getenv('GH_TOKEN') ?: (getenv('GITHUB_TOKEN') ?: null);
}

/**
 * Finds a usable full package in the inbox, mirroring find_inbox_package() in run.sh.
 */
function findInboxPackage(string $family): ?string
{
	global $inboxDir;

	$best = null;
	$bestVersion = null;

	foreach (glob($inboxDir . '/Joomla_' . $family . '*Full_Package.zip') ?: [] as $file)
	{
		if (!preg_match('/^Joomla_(\d+\.\d+\.\d+)/', basename($file), $m))
		{
			continue;
		}

		$version = $m[1];

		if ($bestVersion === null || version_compare($bestVersion, $version, '<='))
		{
			$best = $file;
			$bestVersion = $version;
		}
	}

	return $best;
}

/**
 * Resolves the family to the release to collect from: newest stable, else newest pre-release
 * (RC > beta > alpha).
 *
 * @return  array{tag: string, url: string}  The release tag and its full package download URL.
 */
function resolveRelease(string $family): array
{
	$token = githubToken();
	$candidates = [];

	for ($page = 1; $page <= 10; $page++)
	{
		$headers = ['Accept: application/vnd.github+json', 'User-Agent: onthos-known-core-issues'];

		if ($token !== null)
		{
			$headers[] = 'Authorization: Bearer ' . $token;
		}

		$curl = ['curl', '-fsSL'];

		foreach ($headers as $header)
		{
			$curl[] = '-H';
			$curl[] = $header;
		}

		$json = capture(
			...array_merge($curl, ['https://api.github.com/repos/joomla/joomla-cms/releases?per_page=100&page=' . $page])
		);

		$releases = json_decode($json, true);

		if (!is_array($releases) || empty($releases))
		{
			break;
		}

		foreach ($releases as $release)
		{
			$tag = ltrim($release['tag_name'] ?? '', 'v');

			if (!str_starts_with($tag, $family . '.'))
			{
				continue;
			}

			// Pre-release priority: stable > RC > beta > alpha.
			$priority = 4;

			if ($release['prerelease'] ?? true)
			{
				$priority = 0;

				if (preg_match('/-rc(\d*)$/i', $tag))
				{
					$priority = 3;
				}
				elseif (preg_match('/-beta(\d*)$/i', $tag))
				{
					$priority = 2;
				}
				elseif (preg_match('/-alpha(\d*)$/i', $tag))
				{
					$priority = 1;
				}
			}

			$url = null;

			foreach ($release['assets'] ?? [] as $asset)
			{
				$name = $asset['name'] ?? '';

				if (stripos($name, 'Full_Package.zip') !== false && stripos($name, 'Update') === false)
				{
					$url = $asset['browser_download_url'] ?? null;
					break;
				}
			}

			if ($url === null)
			{
				continue;
			}

			$candidates[] = [
				'tag'      => $tag,
				'priority' => $priority,
				'url'      => $url,
			];
		}

		// The releases API is ordered newest first; once nothing can match the family anymore, stop.
		$oldestOnPage = (string) end($releases)['tag_name'];

		if ($candidates !== [] && version_compare(ltrim($oldestOnPage, 'v'), $family . '.9999999', 'lt'))
		{
			break;
		}
	}

	if (empty($candidates))
	{
		fwrite(STDERR, "Could not find any release (stable or pre-release) for Joomla {$family} on GitHub.\n");
		exit(1);
	}

	// Newest stability class first (stable > RC > beta > alpha); the highest version within the class.
	usort(
		$candidates,
		static function (array $a, array $b): int
		{
			if ($a['priority'] !== $b['priority'])
			{
				return $b['priority'] <=> $a['priority'];
			}

			return version_compare($b['tag'], $a['tag']);
		}
	);

	$pick = $candidates[0];

	return ['tag' => $pick['tag'], 'url' => $pick['url']];
}

// ---------------------------------------------------------------------------
// 1–2. Resolve the release and make sure its package is in the inbox.
// ---------------------------------------------------------------------------
$package = findInboxPackage($family);

if ($package !== null)
{
	echo "==> Using inbox package " . basename($package) . "\n";
}
else
{
	['tag' => $tag, 'url' => $url] = resolveRelease($family);

	echo "==> Resolved Joomla {$family} to release {$tag}\n";

	$package = $inboxDir . '/Joomla_' . $tag . '-Full_Package.zip';

	run('curl', '-fL', '--progress-bar', '-o', $package, $url);

	echo "==> Downloaded " . basename($package) . "\n";
}

// ---------------------------------------------------------------------------
// 3. Provision a pristine site (no fixtures, no tests).
// ---------------------------------------------------------------------------
// --host=local: the steps after this one drive the stack with docker on this machine.
run('bash', $dockerDir . '/run.sh', '--host=local', '-j', $family, '-p', $phpVersion, '--no-tests', '--no-fixtures', '--keep-containers');

// ---------------------------------------------------------------------------
// 4. Collect.
// ---------------------------------------------------------------------------
run('docker', 'compose', '--project-directory', $dockerDir, '-f', $composeYml, 'cp', $collector, 'php:/var/www/html/cli/known-issues-collector.php');

$json = capture(
	'docker', 'compose', '--project-directory', $dockerDir, '-f', $composeYml,
	'exec', '-T', '-u', 'www-data', 'php', 'php', 'cli/known-issues-collector.php', $family
);

$collected = json_decode($json, true);

if (!is_array($collected))
{
	teardown();
	fwrite(STDERR, "The collector did not emit a JSON array:\n{$json}\n");
	exit(1);
}

// ---------------------------------------------------------------------------
// 5. Merge into the data file: this family's records are replaced wholesale.
// ---------------------------------------------------------------------------
$existing = [];

if (is_file($dataFile))
{
	$decoded = json_decode((string) file_get_contents($dataFile), true);

	if (is_array($decoded))
	{
		$existing = array_values(
			array_filter($decoded, static fn(array $record): bool => $record['version'] !== $family)
		);
	}
}

$merged = array_merge($existing, $collected);

usort(
	$merged,
	static fn(array $a, array $b): int => [$a['type'], $a['element'], $a['folder'], $a['client_id'], $a['version']]
		<=> [$b['type'], $b['element'], $b['folder'], $b['client_id'], $b['version']]
);

file_put_contents($dataFile, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo "==> Wrote " . \count($collected) . " record(s) for Joomla {$family} to component/backend/src/known_core_issues.json\n";

// ---------------------------------------------------------------------------
// 6. Tear down.
// ---------------------------------------------------------------------------
teardown();
