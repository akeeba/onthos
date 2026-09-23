<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Extension;

use SimpleXMLElement;

defined('_JEXEC') || die;

class Component extends Extension
{
	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function populateDefaultExtensionPaths(): void
	{
		$this->directories = $this->getDefaultDirectories();
	}

	/**
	 * The three folders Joomla! creates for a component, whatever its manifest says.
	 *
	 * ComponentAdapter::createExtensionRoot() creates all three on installation — site, administrator and API
	 * — and its uninstall removes all three.
	 *
	 * @return  array<string>  The paths, relative to the site's root.
	 * @since   1.1.0
	 */
	private function getDefaultDirectories(): array
	{
		return [
			sprintf("components/%s", $this->element),
			$this->rebaseToRoot(sprintf("%s/components/%s", JPATH_ADMINISTRATOR, $this->element)),
			$this->rebaseToRoot(sprintf("%s/components/%s", JPATH_API, $this->element)),
		];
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
					sprintf("%s/language/%s/%s.ini", JPATH_ROOT, $language, $this->element),
					sprintf("%s/language/%s/%s.sys.ini", JPATH_ROOT, $language, $this->element),
					sprintf("%s/language/%s/%s.ini", JPATH_ADMINISTRATOR, $language, $this->element),
					sprintf("%s/language/%s/%s.sys.ini", JPATH_ADMINISTRATOR, $language, $this->element),
					sprintf("%s/language/%s/%s.ini", JPATH_API, $language, $this->element),
					sprintf("%s/language/%s/%s.sys.ini", JPATH_API, $language, $this->element),
				]
			);
		}
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function populateExtensionPathsFromManifest(SimpleXMLElement $xml): void
	{
		$this->directories = [];
		$this->files = [];

		if ($items = $xml->xpath('/extension/files'))
		{
			$base                = sprintf("%s/components/%s", JPATH_ROOT, $this->element);
			$this->directories[] = $base;

			foreach ($items[0]->children() as $item)
			{
				if ($item->getName() === 'file' || $item->getName() === 'filename')
				{
					$this->files[] = $base . '/' . (string) $item;
				}
				elseif ($item->getName() === 'folder')
				{
					$this->directories[] = $base . '/' . (string) $item;
				}
			}
		}

		if ($items = $xml->xpath('/extension/administration/files'))
		{
			$base                = sprintf("%s/components/%s", JPATH_ADMINISTRATOR, $this->element);
			$this->directories[] = $base;

			foreach ($items[0]->children() as $item)
			{
				if ($item->getName() === 'file' || $item->getName() === 'filename')
				{
					$this->files[] = $base . '/' . (string) $item;
				}
				elseif ($item->getName() === 'folder')
				{
					$this->directories[] = $base . '/' . (string) $item;
				}
			}
		}

		if ($items = $xml->xpath('/extension/api/files'))
		{
			$base                = sprintf("%s/components/%s", JPATH_API, $this->element);
			$this->directories[] = $base;

			foreach ($items[0]->children() as $item)
			{
				if ($item->getName() === 'file' || $item->getName() === 'filename')
				{
					$this->files[] = $base . '/' . (string) $item;
				}
				elseif ($item->getName() === 'folder')
				{
					$this->directories[] = $base . '/' . (string) $item;
				}
			}
		}

		/**
		 * Add the folders Joomla! creates for every component but the manifest does not mention.
		 *
		 * The manifest replaces the default folder list, and only an `<api><files>` section puts
		 * `api/components/com_x` back. Joomla! creates that folder for every component, so a Forced Uninstall
		 * of a component with no API part left it behind — and a stale API folder turns the NEXT installation
		 * of the component into an "update" (ComponentAdapter::checkExtensionInFilesystem()). An update runs
		 * no install SQL, so the component comes back without its tables. Cleaning up after exactly this kind
		 * of failure is what Forced Uninstall is for.
		 *
		 * Only folders which are really there are added. A component installed before Joomla! had an API
		 * application has no `api/components/com_x`, and it must not be reported as Partially Installed over
		 * a folder that was never created.
		 */
		foreach ($this->getDefaultDirectories() as $directory)
		{
			if (!$this->fileReallyExists(JPATH_ROOT . '/' . $directory))
			{
				continue;
			}

			$this->directories[] = $directory;
		}
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function populateLanguagesFromManifest(SimpleXMLElement $xml): void
	{
		$this->languageFiles = [];

		// Admin language files
		foreach ($xml->xpath('/extension/administration/languages') as $adminLangContainer)
		{
			$langFolder = $this->getXMLAttribute($adminLangContainer, 'folder', '');
			$langFolder .= empty($langFolder) ? '' : '/';

			foreach ($adminLangContainer->children() as $node)
			{
				$tag          = $this->getSafeLanguageTag($node);
				$relativePath = (string) $node;

				if ($tag === null)
				{
					continue;
				}

				$this->addAlternativeLanguageFiles(
					'administrator',
					sprintf(
						"%s/language/%s/%s", JPATH_ADMINISTRATOR, $tag, basename($relativePath)
					),
					sprintf(
						"%s/components/%s/%s%s",
						JPATH_ADMINISTRATOR,
						$this->element,
						$langFolder,
						$relativePath
					)
				);
			}
		}

		// API language files
		foreach ($xml->xpath('/extension/api/languages') as $apiLangContainer)
		{
			$langFolder = $this->getXMLAttribute($apiLangContainer, 'folder', '');
			$langFolder .= empty($langFolder) ? '' : '/';

			foreach ($apiLangContainer->children() as $node)
			{
				$tag          = $this->getSafeLanguageTag($node);
				$relativePath = (string) $node;

				if ($tag === null)
				{
					continue;
				}

				$this->addAlternativeLanguageFiles(
					'api',
					sprintf("%s/language/%s/%s", JPATH_API, $tag, basename($relativePath)),
					sprintf(
						"%s/components/%s/%s%s",
						JPATH_API,
						$this->element,
						$langFolder,
						$relativePath
					)
				);
			}
		}

		// Frontend language files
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
					sprintf("%s/language/%s/%s", JPATH_ROOT, $tag, basename($relativePath)),
					sprintf(
						"%s/components/%s/%s%s",
						JPATH_ROOT,
						$this->element,
						$langFolder,
						$relativePath
					)
				);
			}
		}
	}

	/**
	 * Returns the installation script path read from the XML manifest.
	 *
	 * @param   SimpleXMLElement  $xml
	 *
	 * @return  string|null
	 * @since   1.0.0
	 */
	protected function getScriptPathFromManifest(SimpleXMLElement $xml)
	{
		$nodes = $xml->xpath('/extension/scriptfile');

		if (empty($nodes))
		{
			return null;
		}

		$fileName = (string) $nodes[0];

		return $this->rebaseToRoot(JPATH_ADMINISTRATOR . '/components/' . $this->element . '/' . $fileName);
	}

}