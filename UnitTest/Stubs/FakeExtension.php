<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Stubs;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\FilesystemOperationsTrait;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Package;
use Akeeba\Component\Onthos\Administrator\Library\Issues\IssueManager;
use LogicException;

/**
 * A configurable extension, for exercising the issue detectors without a database.
 *
 * The real Extension classes discover their files, languages, media and update sites by reading the
 * site's filesystem, XML manifests and database in their constructor. The detectors only ever consume
 * the results through ExtensionInterface, so this double lets a test state those results directly.
 *
 * fileReallyExists() is the REAL implementation (FilesystemOperationsTrait), because every detector
 * decides on it and a fake one would test nothing.
 */
final class FakeExtension implements ExtensionInterface
{
	use FilesystemOperationsTrait;

	public array $files = [];

	public array $directories = [];

	public array $languageFiles = [];

	public ?array $mediaPaths = null;

	public ?string $manifestPath = null;

	/**
	 * The manifest Joomla! would be able to use, if there is one.
	 *
	 * Separate from $manifestPath on purpose: the detectors ask two different questions — where the manifest
	 * should be, and whether there is a usable one there.
	 */
	public ?\SimpleXMLElement $manifest = null;

	public ?string $scriptPath = null;

	public array $tables = [];

	public array $updateSites = [];

	public array $canonicalUpdateServers = [];

	public bool $core = false;

	/**
	 * Every setFieldName() call, as [name, value] pairs.
	 *
	 * @var array<array{0: string, 1: int|string}>
	 */
	public array $setFieldCalls = [];

	private object $row;

	public function __construct(object $extensionRow)
	{
		$this->row = $extensionRow;
	}

	/**
	 * Build one with sensible defaults: an enabled, unprotected, unlocked, installed plugin.
	 */
	public static function make(array $row = [], array $properties = []): self
	{
		$extension = new self(
			(object) array_merge(
				[
					'extension_id' => 100,
					'package_id'   => 0,
					'name'         => 'plg_system_fake',
					'type'         => 'plugin',
					'element'      => 'fake',
					'folder'       => 'system',
					'client_id'    => 0,
					'enabled'      => 1,
					'protected'    => 0,
					'locked'       => 0,
					'state'        => 0,
				],
				$row
			)
		);

		foreach ($properties as $name => $value)
		{
			$extension->{$name} = $value;
		}

		return $extension;
	}

	public function __get(string $name)
	{
		return $this->row->{$name} ?? null;
	}

	public function isInstalled(): bool
	{
		return true;
	}

	public function isDiscovered(): bool
	{
		return $this->row->state == -1;
	}

	public function isCore(): bool
	{
		return $this->core;
	}

	public function getName(): ?string
	{
		return $this->row->name ?? null;
	}

	public function getFiles(): array
	{
		return $this->files;
	}

	public function getDirectories(): array
	{
		return $this->directories;
	}

	public function getLanguageFiles(): array
	{
		return $this->languageFiles;
	}

	public function getTables(): array
	{
		return $this->tables;
	}

	public function getMediaPaths(): ?array
	{
		return $this->mediaPaths;
	}

	public function getManifestPath(): ?string
	{
		return $this->manifestPath;
	}

	public function getManifest(): ?\SimpleXMLElement
	{
		return $this->manifest;
	}

	public function getScriptPath(): ?string
	{
		return $this->scriptPath;
	}

	public function getParentPackage(): ?Package
	{
		return null;
	}

	public function hasSchemasEntry(): bool
	{
		return false;
	}

	public function getSchemasErrors(): array
	{
		return [];
	}

	public function getCanonicalUpdateServers(): array
	{
		return $this->canonicalUpdateServers;
	}

	public function getUpdateSites(): array
	{
		return $this->updateSites;
	}

	public function getIssueManager(): IssueManager
	{
		throw new LogicException('FakeExtension has no issue manager; build an IssueManager explicitly.');
	}

	public function setFieldName(string $name, int|string $value): bool
	{
		$this->setFieldCalls[] = [$name, $value];
		$this->row->{$name}    = $value;

		return true;
	}

	/**
	 * An update site row, shaped like Extension::populateAllUpdateSites() returns them.
	 */
	public static function updateSite(string $location, int $enabled, int $id = 1): object
	{
		return (object) ['extension_id' => 100, 'update_site_id' => $id, 'type' => 'extension', 'location' => $location, 'enabled' => $enabled];
	}
}
