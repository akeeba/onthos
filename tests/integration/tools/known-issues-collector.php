<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2025-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Collects the issues Onthos reports on pristine core extensions of this Joomla installation.
 *
 * This script is NOT part of the component. It is copied into a throwaway, freshly installed Joomla
 * site by the collect-known-core-issues Composer command (build/tools/collect-known-core-issues.php),
 * run through the PHP CLI inside the Dockerised E2E stack, and produces one slice of the generated
 * component/backend/src/known_core_issues.json data file. Do not run it by hand against a real site.
 *
 * Usage (inside the container, from the site root):
 *   php cli/known-issues-collector.php 6.1
 *
 * The single argument is the Joomla version family ("major.minor") being collected. The records are
 * emitted on stdout as a JSON array; nothing else may be printed there.
 */

use Akeeba\Component\Onthos\Administrator\Library\CoreExtensions;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Extension;

const _JEXEC = 1;

// Load system defines
if (file_exists(\dirname(__DIR__) . '/defines.php'))
{
	require_once \dirname(__DIR__) . '/defines.php';
}

if (!\defined('_JDEFINES'))
{
	\define('JPATH_BASE', \dirname(__DIR__));
	require_once JPATH_BASE . '/includes/defines.php';
}

// Get the framework.
require_once JPATH_BASE . '/includes/framework.php';

// Boot the DI container, with the CLI session aliases exactly like cli/joomla.php.
$container = \Joomla\CMS\Factory::getContainer();
$container->alias('session', 'session.cli')
	->alias('JSession', 'session.cli')
	->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app                              = $container->get(\Joomla\Console\Application::class);
\Joomla\CMS\Factory::$application = $app;

// Loading the extension namespace map is part of the web bootstrap; without it the core component
// namespaces (com_installer among them) are not autoloadable and issue detection fatals.
$app->createExtensionNamespaceMap();

// The Onthos namespace is registered by the installer in administrator/cache/autoload_psr4.php. Register
// a PSR-4 fallback anyway: this script is the one place the component classes are used from the CLI, and
// a missing or stale namespace map must not silently collect nothing.
spl_autoload_register(
	function (string $class): void
	{
		$prefix = 'Akeeba\\Component\\Onthos\\Administrator\\';

		if (!str_starts_with($class, $prefix))
		{
			return;
		}

		$relative = str_replace('\\', '/', substr($class, \strlen($prefix)));
		$file     = JPATH_ADMINISTRATOR . '/components/com_onthos/src/' . $relative . '.php';

		if (is_file($file))
		{
			require_once $file;
		}
	}
);

$family = $argv[1] ?? '';

if (!preg_match('/^\d+\.\d+$/', $family))
{
	fwrite(STDERR, "Usage: php cli/known-issues-collector.php <major.minor>\n");
	exit(1);
}

$db    = $container->get('DatabaseDriver');
$query = $db->getQuery(true)
	->select('extension_id')
	->from($db->quoteName('#__extensions'));

$ids = $db->setQuery($query)->loadColumn() ?: [];

$records = [];

foreach ($ids as $id)
{
	$row = $db->setQuery(
		$db->getQuery(true)
			->select('*')
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('extension_id') . ' = ' . $db->quote((int) $id))
	)->loadObject();

	if (empty($row))
	{
		continue;
	}

	try
	{
		$extension = Extension::make($row);
	}
	catch (\Throwable $e)
	{
		fwrite(STDERR, sprintf("Skipped extension #%d: %s\n", $id, $e->getMessage()));
		continue;
	}

	if (!CoreExtensions::isCore($extension))
	{
		continue;
	}

	$slugs = array_map(
		static fn($issue): string => $issue->getSlug(),
		$extension->issues->getIssues()
	);

	if (empty($slugs))
	{
		continue;
	}

	$records[] = [
		'type'      => $extension->type,
		'element'   => $extension->element,
		'folder'    => $extension->folder,
		'client_id' => (string) $extension->client_id,
		'version'   => $family,
		'issues'    => array_values(array_unique($slugs)),
	];
}

usort(
	$records,
	static fn(array $a, array $b): int => [$a['type'], $a['element'], $a['folder'], $a['client_id']]
		<=> [$b['type'], $b['element'], $b['folder'], $b['client_id']]
);

echo json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
