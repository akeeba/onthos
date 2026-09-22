<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Provision the fixtures against an already-running stack.
 *
 * docker/run.sh calls this after installing the package. You can also run it by hand against a stack
 * left up with --keep-containers, to put the fixtures back the way they started:
 *
 *     php tests/integration/provision.php
 */

require_once __DIR__ . '/autoload.php';

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\Engine\Configuration;
use Akeeba\Onthos\IntegrationTest\SiteProvisioner;

$config = Configuration::getInstance();

fwrite(STDOUT, sprintf("Provisioning fixtures (config: %s)\n", $config->getSourceFile()));

try
{
	$manifest = (new SiteProvisioner($config))->provision();
}
catch (Throwable $e)
{
	fwrite(STDERR, $e->getMessage() . "\n");

	exit(1);
}

fwrite(
	STDOUT,
	sprintf(
		"  %d fixture extensions, %d users (Joomla %s, PHP %s)\n",
		count($manifest['extensions'] ?? []),
		count($manifest['users'] ?? []),
		$manifest['joomla'] ?? '?',
		$manifest['php'] ?? '?'
	)
);

exit(0);
