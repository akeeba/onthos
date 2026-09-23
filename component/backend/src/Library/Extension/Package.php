<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Extension;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Helper\DbQuery;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;
use SimpleXMLElement;
use Throwable;

class Package extends Extension
{
	/**
	 * Used to return subextension objects
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	private array $subExtensionCriteria = [];

	/**
	 * All subextensions of this package, including NULL values from missing subextensions.
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	private array $subExtensions;

	/**
	 * Get all subextensions, including those not installed, with metadata.
	 *
	 * @return  array<object{type: null|string, element: string, folder: null|string, client_id: null|int, extension:
	 *                             null|ExtensionInterface, installed: bool}>
	 * @since   1.0.0
	 */
	public function getSubextensionsWithMeta(): array
	{
		$this->populateSubExtensions();

		if (empty($this->subExtensions))
		{
			return [];
		}

		$ret = [];

		for ($i = 0; $i < count($this->subExtensions); $i++)
		{
			$o            = (object) [
				'type'      => $this->subExtensionCriteria[$i][0],
				'element'   => $this->subExtensionCriteria[$i][1],
				'folder'    => $this->subExtensionCriteria[$i][2],
				'client_id' => $this->subExtensionCriteria[$i][3],
			];
			$o->extension = $this->subExtensions[$i];
			$o->installed = !empty($o->extension);
			$ret[]        = $o;
		}

		return $ret;
	}

	/**
	 * Gets the subextensions of a package.
	 *
	 * This can be used to re-adopt orphaned extensions without having to re-install the package they came with.
	 *
	 * @return  array<ExtensionInterface>
	 * @since   1.0.0
	 */
	public function getSubextensionObjects(): array
	{
		$this->populateSubExtensions();

		return array_filter($this->subExtensions);
	}

	/**
	 * Is this package missing some of its extensions altogether?
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	public function hasMissingSubextensions(): bool
	{
		$this->populateSubExtensions();

		return !empty(array_filter($this->subExtensions, fn(?ExtensionInterface $extension) => empty($extension)));
	}

	public function hasInvalidChildren(): bool
	{
		$this->populateSubExtensions();

		$subextensionIDs = array_map(
			fn(ExtensionInterface $extension) => $extension->extension_id,
			array_filter($this->subExtensions)
		);
		$invalidChildren = array_filter(
			$this->getChildrenExtensionsInDatabase(),
			fn(ExtensionInterface $extension) => !in_array($extension->extension_id, $subextensionIDs)
		);

		return count($invalidChildren) > 0;
	}

	/**
	 * Do some extensions of this package have no, or the wrong package ID?
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	public function hasExtensionsToAdopt(): bool
	{
		$this->populateSubExtensions();

		$extensions = array_filter($this->subExtensions);

		return array_reduce(
			$extensions,
			fn(bool $carry, ?ExtensionInterface $extension) => $carry || $extension?->package_id != $this->extension_id,
			false
		);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function onAfterManifestFound(SimpleXMLElement $xml)
	{
		$this->subExtensionCriteria = [];

		foreach ($xml->xpath('/extension/files/*') as $subExtensionNode)
		{
			$element = $this->getXMLAttribute($subExtensionNode, 'id', null);

			if (empty($element))
			{
				continue;
			}

			$type = $this->getXMLAttribute($subExtensionNode, 'type', 'component');

			/**
			 * An unknown type is not a sub-extension. It cannot match a row, Extension::make() cannot build it,
			 * and Text::_('COM_INSTALLER_TYPE_' . $type) would simply echo it back to the page.
			 */
			if (!in_array($type, self::KNOWN_TYPES, true))
			{
				continue;
			}

			$folder = null;

			if ($type == 'plugin')
			{
				$folder = $this->getXMLAttribute($subExtensionNode, 'group', 'system');
			}

			$client = $this->getXMLAttribute($subExtensionNode, 'client', null);
			$client = match (true)
			{
				in_array($client, ['site', 0, '0'], true) => 0,
				in_array($client, ['administrator', 'admin', 1, '1'], true) => 1,
				// Joomla! numbers the API client 3. It was never mapped here, so an API extension could only
				// ever be matched by type and element, which is how a site/admin pair resolves to the wrong row.
				in_array($client, ['api', 3, '3'], true) => 3,
				default => null,
			};

			$this->subExtensionCriteria[] = [$type, $element, $folder, $client];
		}
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function populateDefaultExtensionPaths(): void
	{
		// Packages do not install files of their own.
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function populateDefaultLanguages(): void
	{
		foreach ($this->getKnownLanguages() as $language)
		{
			$this->languageFiles = array_merge(
				$this->languageFiles,
				[
					sprintf("%s/language/%s/%s.ini", JPATH_SITE, $language, $this->element),
					sprintf("%s/language/%s/%s.sys.ini", JPATH_SITE, $language, $this->element),
				]
			);
		}
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function populateLanguagesFromManifest(SimpleXMLElement $xml): void
	{
		$this->languageFiles = [];

		foreach ($xml->xpath('/extension/languages') as $siteLangContainer)
		{
			$langFolder = $this->getXMLAttribute($siteLangContainer, 'folder', '');
			$langFolder .= empty($langFolder) ? '' : '/';

			foreach ($siteLangContainer->children() as $node)
			{
				$tag          = $this->getSafeLanguageTag($node);
				$relativePath = (string) $node;

				if ($tag === null)
				{
					continue;
				}

				$this->addAlternativeLanguageFiles(
					'site',
					sprintf(
						"%s/language/%s/%s",
						JPATH_SITE,
						$tag,
						basename($relativePath)
					)
				);
			}
		}
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function getScriptPathFromManifest(SimpleXMLElement $xml)
	{
		$nodes = $xml->xpath('/extension/scriptfile');

		if (empty($nodes))
		{
			return null;
		}

		$fileName = (string) $nodes[0];
		$bareName = str_starts_with($this->element, 'pkg_') ? substr($this->element, 4) : $this->element;

		return dirname($this->manifestPath) . '/' . $bareName . '/' . $fileName;
	}

	/**
	 * Utility method to populate the package's sub-extension objects.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function populateSubExtensions(): void
	{
		/**
		 * NOT filtered. A child which resolves to no #__extensions row is kept as a NULL, in the same position
		 * as the criteria it came from.
		 *
		 * Every caller below already does its own array_filter(), and hasMissingSubextensions() exists to COUNT
		 * these nulls — it could never find any while they were dropped here. Worse, getSubextensionsWithMeta()
		 * walks the two arrays by index: with the nulls removed the criteria no longer lined up with the
		 * extensions, so a package with one uninstalled child silently truncated its own contents list, and
		 * could pair a resolved extension with another child's type, element and client.
		 */
		$this->subExtensions ??= array_map($this->criteriaToExtension(...), $this->subExtensionCriteria);
	}

	/**
	 * Used to convert the found sub-extension names into actual extension objects.
	 *
	 * @param   array  $criteria
	 *
	 * @return  ExtensionInterface|null
	 * @since   1.0.0
	 */
	private function criteriaToExtension(array $criteria): ?ExtensionInterface
	{
		[$type, $element, $folder, $client] = $criteria;

		/** @var DatabaseDriver $db */
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		/** @var DatabaseQuery $query */
		$query = DbQuery::create($db);
		$query->select('*')
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = :type')
			->where($db->quoteName('element') . ' = :element')
			->bind(':type', $type, ParameterType::STRING)
			->bind(':element', $element, ParameterType::STRING);

		if ($folder)
		{
			$query
				->where($db->quoteName('folder') . ' = :folder')
				->bind(':folder', $folder, ParameterType::STRING);
		}

		/**
		 * `!== null`, not a truthiness test. Client 0 is the SITE, and a falsy 0 used to skip the filter
		 * altogether, so a package naming a site module resolved to whichever row the database returned first
		 * — quite possibly the administrator module of the same name.
		 */
		if ($client !== null)
		{
			$query
				->where($db->quoteName('client_id') . ' = :client_id')
				->bind(':client_id', $client, ParameterType::INTEGER);
		}

		try
		{
			$extensionInfo = $db->setQuery($query)->loadObject() ?? null;

			if (empty($extensionInfo))
			{
				return null;
			}

			return self::make($extensionInfo);
		}
		catch (Throwable)
		{
			return null;
		}
	}

	/**
	 * Returns all extensions claiming to be subextensions of this package, as per the `#__extensions` table records.
	 *
	 * @return  array<Extension>
	 * @since   1.0.0
	 */
	private function getChildrenExtensionsInDatabase(): array
	{
		$eid = (int) ($this->extension_id ?? 0);

		/**
		 * A package with no ID of its own would match every extension belonging to no package at all.
		 */
		if ($eid <= 0)
		{
			return [];
		}

		/**
		 * @var DatabaseDriver $db
		 * @var DatabaseQuery  $query
		 */
		$db    = Factory::getContainer()->get(DatabaseInterface::class);
		$query = DbQuery::create($db);
		$query
			->select('*')
			->from($db->quoteName('#__extensions'))
			// `package_id`. There is no `parent_id` column in `#__extensions`; the query threw, the
			// exception was swallowed, and this method always returned an empty array — which is why the
			// Invalid Package Children issue could never fire.
			->where($db->quoteName('package_id') . ' = :package_id')
			->bind(':package_id', $eid, ParameterType::INTEGER);

		try
		{
			// loadObjectList(), not loadObject(): there is one row per child, and array_map() over the
			// single object the latter returns iterated its PROPERTIES.
			$rows = $db->setQuery($query)->loadObjectList() ?: [];
		}
		catch (Throwable)
		{
			return [];
		}

		$children = [];

		foreach ($rows as $row)
		{
			try
			{
				$child = self::make($row);
			}
			catch (Throwable)
			{
				// A row too broken to build an object from is not something we can report on here.
				continue;
			}

			if ($child instanceof ExtensionInterface)
			{
				$children[] = $child;
			}
		}

		return $children;
	}

}