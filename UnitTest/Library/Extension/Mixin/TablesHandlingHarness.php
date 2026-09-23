<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Extension\Mixin;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\FilesystemOperationsTrait;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\TablesHandlingTrait;
use SimpleXMLElement;

/**
 * Exposes TablesHandlingTrait's SQL-file and manifest parsing for testing.
 *
 * The trait reads `$this->type` and `$this->element` and calls `$this->getXMLAttribute()`, which the
 * real Extension class provides. The harness supplies the same: plain properties, and a copy of
 * Extension::getXMLAttribute().
 */
final class TablesHandlingHarness
{
	use TablesHandlingTrait;
	use FilesystemOperationsTrait;

	public function __construct(
		public string $type = 'component',
		public string $element = 'com_e2etest',
		public ?string $folder = null,
		public int $client_id = 1,
		private bool $isCore = false,
		private string $prefix = 'jos_'
	) {}

	/**
	 * Provided by the real Extension class.
	 */
	public function isCore(): bool
	{
		return $this->isCore;
	}

	/**
	 * There is no Joomla! application in the unit suite, so the prefix is injected instead.
	 */
	protected function getTablePrefix(): string
	{
		return $this->prefix;
	}

	public function callGetExtensionBasePath(): ?string
	{
		return $this->getExtensionBasePath();
	}

	public function parseSqlFile(string $file): void
	{
		$this->populateTablesFromSQLFile($file);
	}

	public function parseManifest(SimpleXMLElement $xml): void
	{
		$this->populateTablesFromManifest($xml);
	}

	/**
	 * Copied from Extension::getXMLAttribute().
	 */
	protected function getXMLAttribute(SimpleXMLElement $node, string $name, ?string $default = null): ?string
	{
		$attributes = $node->attributes();

		if (isset($attributes[$name]))
		{
			return (string) $attributes[$name];
		}

		return $default;
	}
}
