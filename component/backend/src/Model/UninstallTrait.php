<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Model;


use Akeeba\Component\Onthos\Administrator\Helper\DbQuery;
use Akeeba\Component\Onthos\Administrator\Library\CoreExtensions;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Component;
use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Module;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Package;
use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Component\Fields\Administrator\Table\FieldTable;
use Joomla\Component\Fields\Administrator\Table\GroupTable;
use Joomla\Component\Installer\Administrator\Model\ManageModel;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;
use SimpleXMLElement;
use Throwable;

defined('_JEXEC') || die;

trait UninstallTrait
{
	/**
	 * Paths a Forced Uninstall refused to delete, collected so the user can be told about them.
	 *
	 * @var   array<string>
	 * @since 1.1.0
	 */
	private array $refusedDeletionTargets = [];

	/**
	 * Core extensions a package's Forced Uninstall refused to cascade into, for reporting.
	 *
	 * @var   array<string>
	 * @since 1.1.0
	 */
	private array $skippedCoreChildren = [];

	/**
	 * How deep into uninstallForced() we are. A package recurses into its children, and the refusals of the
	 * whole operation belong in ONE message, not one per child.
	 *
	 * @var   int
	 * @since 1.1.0
	 */
	private int $forcedUninstallDepth = 0;

	/**
	 * Regular Joomla! extension uninstallation.
	 *
	 * @param   ExtensionInterface  $extension
	 *
	 * @return  bool  True if the extension was uninstalled; false if Joomla! refused to uninstall it.
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function joomlaUninstall(ExtensionInterface $extension): bool
	{
		/**
		 * @var CMSApplication      $app
		 * @var MVCFactoryInterface $factory
		 * @var ManageModel         $model
		 */
		$app     = Factory::getApplication();
		$factory = $app->bootComponent('com_installer')->getMVCFactory();
		$model   = $factory->createModel('Manage', 'Administrator', ['ignore_request' => true]);

		try
		{
			/**
			 * ManageModel::remove() returns false when Joomla! refuses: the extension is locked, or its own
			 * installation script said no. It queues its own message about that, at info level, and it is the
			 * only thing which tells us the extension is still installed — so we pass it on to the caller
			 * instead of announcing an uninstallation which did not happen.
			 */
			return (bool) $model->remove([$extension->extension_id]);
		}
		finally
		{
			$this->zapInstallerInstance();
		}
	}

	/**
	 * Unprotect and Uninstall.
	 *
	 * Unprotects and unlocks the extension before trying to uninstall it. It will work with most extensions.
	 *
	 * @param   ExtensionInterface  $extension
	 *
	 * @return  bool  True if the extension was uninstalled; false if Joomla! refused to uninstall it.
	 * @throws Exception
	 * @since   1.0.0
	 */
	public function uninstall(ExtensionInterface $extension): bool
	{
		// First, we will unprotect and unlock the extension.
		$extension->setFieldName('protected', 0);
		$extension->setFieldName('locked', 0);

		// Remove blockChildUninstall from the package's manifest.
		if ($extension instanceof Package)
		{
			// I am a package; remove my own <blockChildUninstall> tag
			$this->unblockChildUninstallInPackage($extension);
		}
		elseif ($extension->getParentPackage() instanceof Package)
		{
			// I belong to a package. Remove the parent package's <blockChildUninstall> tag.
			$this->unblockChildUninstallInPackage($extension->getParentPackage());
		}

		// Then, we will call Joomla's ManageModel::remove()
		/**
		 * @var CMSApplication      $app
		 * @var MVCFactoryInterface $factory
		 * @var ManageModel         $model
		 */
		$app     = Factory::getApplication();
		$factory = $app->bootComponent('com_installer')->getMVCFactory();
		$model   = $factory->createModel('Manage', 'Administrator', ['ignore_request' => true]);

		try
		{
			// As in joomlaUninstall(): a refusal comes back as false, and the caller must not call it a success.
			return (bool) $model->remove([$extension->extension_id]);
		}
		finally
		{
			$this->zapInstallerInstance();
		}
	}

	/**
	 * Remove Script and Uninstall.
	 *
	 * First, it removes the script. Then, it unprotects and unlocks the extension before trying to uninstall it. This
	 * is designed to work with leftover installed extensions whose script is no longer compatible with the current
	 * Joomla! version. If you are running a site for more than 5 years you _definitely_ have one of these extensions
	 * lurking around in a dark, damp corner of your dungeon, er, site.
	 *
	 * @param   ExtensionInterface  $extension
	 *
	 * @return  bool  True if the extension was uninstalled; false if Joomla! refused to uninstall it.
	 * @throws Exception
	 * @since   1.0.0
	 */
	public function uninstallNoScript(ExtensionInterface $extension): bool
	{
		$scriptFile = $extension->getScriptPath();

		if (
			!empty($scriptFile)
			&& @is_file(JPATH_ROOT . '/' . $scriptFile)
			&& !$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $scriptFile)
		)
		{
			/**
			 * sprintf(), not _(). Text::_()'s second argument is $jsSafe, not a value to substitute, so the
			 * file name never reached the message: the user was told "Failed to delete %s."
			 *
			 * The name is passed raw on purpose. Everything which turns one of these exceptions into a
			 * system message escapes it (ExceptionMessageTrait::escapeMessage()), and escaping it twice
			 * would print the entities.
			 */
			throw new \RuntimeException(Text::sprintf('COM_ONTHOS_ITEM_ERR_CANNOT_DELETE', $scriptFile));
		}

		return $this->uninstall($extension);
	}

	/**
	 * Forced Uninstall.
	 *
	 * 🚨 DANGER! 🚨 This is the very definition of EXTREMELY DANGEROUS. It should be your last resort, and only ever
	 * used after taking a backup, testing it works, and keeping three copies of it outside your site.
	 *
	 * This little bastard will remove the extension's tables, the script file, the XML manifest, the extension's
	 * media directory, the extension's translation files, and the extension's files and folders. Finally, it will
	 * remove its `#__extensions` record.
	 *
	 * There are SO MANY things which can go wrong. It is marginally safer than doing everything by hand with an SFTP
	 * client and a database client, and only because it will not forget to perform any of these steps. You should
	 * really, REALLY not use it unless you are certifiably insane or absolutely desperate.
	 *
	 * @param   ExtensionInterface  $extension
	 *
	 * @return  bool  Always true; a Forced Uninstall asks nobody's permission.
	 * @throws Exception
	 * @since   1.0.0
	 */
	public function uninstallForced(ExtensionInterface $extension): bool
	{
		$this->forcedUninstallDepth++;

		try
		{
			$this->doUninstallForced($extension);
		}
		finally
		{
			$this->forcedUninstallDepth--;
		}

		if ($this->forcedUninstallDepth === 0)
		{
			$this->reportRefusedDeletionTargets($extension);
		}

		/**
		 * Unlike the other three, this one goes around Joomla! entirely, so there is nobody to refuse it. A
		 * hard failure throws; the paths and core children it declined to touch are reported above.
		 */
		return true;
	}

	/**
	 * The body of uninstallForced(), which recurses into a package's children.
	 *
	 * @param   ExtensionInterface  $extension
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.1.0
	 */
	private function doUninstallForced(ExtensionInterface $extension): void
	{
		// Packages are special. We first need to remove their contained extensions, then the package itself.
		if ($extension instanceof Package)
		{
			foreach ($extension->getSubextensionObjects() as $subExtension)
			{
				/**
				 * Never cascade into a core Joomla! extension.
				 *
				 * A package's children are resolved from its manifest by type and element, which is deliberate:
				 * Onthos exists for sites whose sub-extensions were installed by hand or through Discover and
				 * were never linked to their package, so tying the cascade to `package_id` would defeat the
				 * whole point. Joomla! has the same looseness — install a package twice and it reassigns the
				 * extensions it names to itself, core ones included.
				 *
				 * What we CAN say without trusting anybody is that com_content is not yours. Third party
				 * children named by the manifest are still removed: following what the extension developer
				 * declared is this tool's job.
				 */
				if ($subExtension->isCore() || CoreExtensions::isCore($subExtension))
				{
					$this->skippedCoreChildren[] = $subExtension->getName() ?: $subExtension->element;

					continue;
				}

				$this->uninstallForced($subExtension);
			}
		}

		// Remove database tables
		$this->forcedUninstallDatabaseTables($extension);

		// Remove media files
		$this->forcedUninstallMediaFiles($extension);

		// Remove language files
		$this->forcedUninstallLanguageFiles($extension);

		// Remove extension files and directories
		$this->forcedUninstallFiles($extension);
		$this->forcedUninstallDirectories($extension);

		// Remove script file
		if ($extension->getScriptPath())
		{
			$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $extension->getScriptPath());
		}

		// Remove the manifest
		$manifestPath = $extension->getManifestPath();

		if (!empty($manifestPath) && @is_file(JPATH_ROOT . '/' . $manifestPath))
		{
			$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $manifestPath);
		}

		// Remove the extensions table record
		$this->removeRecord($extension);
	}

	/**
	 * Remove the database record from the `#__extensions` table.
	 *
	 * If this is a module: it will remove all instances of the module.
	 *
	 * If this is a component: it will remove any `#__assets` and `#__menu` records.
	 *
	 * This is only really meant to be used for those cases where you have a pesky leftover database record and don't
	 * want to take your chances messing up your database by removing the `#__extensions` table record improperly.
	 *
	 * @param   ExtensionInterface  $extension
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function removeRecord(ExtensionInterface $extension): void
	{
		// Modules: remove all instances of the module
		if ($extension instanceof Module)
		{
			$this->removeModuleInstances($extension);
		}

		// Component: remove `#__assets` and `#__menu` records.
		if ($extension instanceof Component)
		{
			// Remove field values
			$this->removeComponentFieldValues($extension);

			// Remove fields
			$this->removeComponentFields($extension);

			// Remove field groups
			$this->removeComponentFieldGroups($extension);

			// Remove categories
			$this->removeComponentCategories($extension);

			// Remove menu records
			$this->removeComponentMenuRecords($extension);

			// Remove the component's asset
			$this->removeComponentAsset($extension);
		}

		$this->removeExtensionRecord($extension);
	}

	/**
	 * Removes the <blockChildUninstall> element from a package.
	 *
	 * @param   Package  $package
	 *
	 * @return  void
	 * @throws Exception
	 * @since   1.0.0
	 */
	private function unblockChildUninstallInPackage(Package $package): void
	{
		$filePath = $package->getManifestPath();

		if (empty($filePath))
		{
			return;
		}

		/**
		 * Resolve the manifest path against the site's root, the way Extension::getManifest() and the rest of
		 * this trait do.
		 *
		 * Extension::init() rebases the value to a path RELATIVE to JPATH_ROOT
		 * (administrator/manifests/packages/…). Passed to @is_file() as it stands, PHP resolved it against the
		 * process' working directory — administrator/ during a back-end request — found nothing, and this
		 * method returned having done nothing at all. The tag stayed in the manifest and Joomla! went on
		 * refusing to uninstall the child: exactly the case "Unprotect and Uninstall" exists for.
		 */
		$filePath = JPATH_ROOT . '/' . ltrim($filePath, '/');

		if (!@is_file($filePath) || !@is_readable($filePath))
		{
			return;
		}

		$xmlString = @file_get_contents($filePath);

		if ($xmlString === false)
		{
			return;
		}

		$xml          = new SimpleXMLElement($xmlString);
		$blockElement = $xml->xpath('/extension/blockChildUninstall');

		if (!$blockElement)
		{
			return;
		}

		try
		{
			$dom = dom_import_simplexml($xml)->ownerDocument;
		}
		catch (Throwable)
		{
			return;
		}

		$nodeToRemove = $dom->getElementsByTagName('blockChildUninstall')->item(0);

		if (!$nodeToRemove)
		{
			return;
		}

		$nodeToRemove->parentNode->removeChild($nodeToRemove);

		$xml       = simplexml_import_dom($dom);
		$xmlString = $xml->asXML();

		@file_put_contents($filePath, $xmlString);
	}

	/**
	 * Removes instances of a given module from the database.
	 *
	 * This method identifies and deletes all instances of the module specified by the provided extension object.
	 *
	 * @param   Module  $extension  The module extension object containing the criteria for removal.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function removeModuleInstances(Module $extension): void
	{
		/**
		 * @var DatabaseDriver $db
		 * @var DatabaseQuery  $query
		 */
		$db        = $this->getDatabase();
		$table     = new \Joomla\CMS\Table\Module($db, Factory::getApplication()->getDispatcher());
		$element   = $extension->element;
		$client_id = $extension->client_id;
		$query     = DbQuery::create($db);
		$query
			->select($db->quoteName('id'))
			->from($db->quoteName('#__modules'))
			->where(
				[
					$db->quoteName('module') . ' = :element',
					$db->quoteName('client_id') . ' = :client_id',
				]
			)
			->bind(':element', $element, ParameterType::STRING)
			->bind(':client_id', $client_id, ParameterType::INTEGER);

		$moduleIds = $db->setQuery($query)->loadColumn();

		foreach ($moduleIds as $id)
		{
			$table->delete($id);
		}
	}

	/**
	 * Removes all field values for fields associated with a specific component.
	 *
	 * @param   Component  $extension  The component whose field values need to be removed.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function removeComponentFieldValues(Component $extension): void
	{
		$db = $this->getDatabase();

		/**
		 * @var DatabaseQuery $query
		 * @var DatabaseQuery $subQuery
		 */
		$query    = DbQuery::create($db);
		$subQuery = DbQuery::create($db);

		$subQuery->select('DISTINCT ' . $db->quoteName('id'))
			->from($db->quoteName('#__fields'))
			->where(
				$db->quoteName('context') . ' LIKE '
				// escape(…, true) also escapes % and _, which are LIKE wildcards. Every element has an
				// underscore in it, so `com_foo.%` matched `comXfoo.bar` too — a wider net than intended.
				. $db->quote($db->escape($extension->element, true) . '.%', false)
			);

		$query->delete($db->quoteName('#__fields_values'))
			->where($db->quoteName('field_id') . ' IN (' . $subQuery . ')');

		$db->setQuery($query)->execute();
	}

	/**
	 * Removes all fields associated with the given component.
	 *
	 * @param   Component  $extension  The component whose fields need to be removed.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function removeComponentFields(Component $extension): void
	{
		$db    = $this->getDatabase();
		$query = DbQuery::create($db);
		$query
			->select('DISTINCT ' . $db->quoteName('id'))
			->from($db->quoteName('#__fields'))
			->where(
				$db->quoteName('context') . ' LIKE '
				// escape(…, true) also escapes % and _, which are LIKE wildcards. Every element has an
				// underscore in it, so `com_foo.%` matched `comXfoo.bar` too — a wider net than intended.
				. $db->quote($db->escape($extension->element, true) . '.%', false)
			);

		/**
		 * @var  CMSApplication $app
		 * @var  MVCFactory     $factory
		 * @var  FieldTable     $table
		 */
		$app      = Factory::getApplication();
		$factory  = $app->bootComponent('com_fields')->getMVCFactory();
		$table    = $factory->createTable('Field', 'Administrator');
		$fieldIds = $db->setQuery($query)->loadColumn() ?: [];

		foreach ($fieldIds as $fieldId)
		{
			$table->delete($fieldId);
		}
	}

	/**
	 * Removes all field groups associated with the given component.
	 *
	 * @param   Component  $extension  The component whose field groups need to be removed.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function removeComponentFieldGroups(Component $extension): void
	{
		$db    = $this->getDatabase();
		$query = DbQuery::create($db);
		$query
			->select('DISTINCT ' . $db->quoteName('id'))
			->from($db->quoteName('#__fields_groups'))
			->where(
				$db->quoteName('context') . ' LIKE '
				// escape(…, true) also escapes % and _, which are LIKE wildcards. Every element has an
				// underscore in it, so `com_foo.%` matched `comXfoo.bar` too — a wider net than intended.
				. $db->quote($db->escape($extension->element, true) . '.%', false)
			);

		/**
		 * @var  CMSApplication $app
		 * @var  MVCFactory     $factory
		 * @var  GroupTable     $table
		 */
		$app      = Factory::getApplication();
		$factory  = $app->bootComponent('com_fields')->getMVCFactory();
		$table    = $factory->createTable('Group', 'Administrator');
		$groupIDs = $db->setQuery($query)->loadColumn() ?: [];

		foreach ($groupIDs as $fieldId)
		{
			$table->delete($fieldId);
		}
	}

	/**
	 * Removes all categories associated with the specified component extension.
	 *
	 * @param   Component  $extension  The component extension whose categories need to be removed.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function removeComponentCategories(Component $extension): void
	{
		/** @var DatabaseDriver $db */
		$db      = $this->getDatabase();
		$table   = new \Joomla\CMS\Table\Category($db, Factory::getApplication()->getDispatcher());
		$element = $extension->element;
		$query   = DbQuery::create($db);
		$query
			->select('DISTINCT ' . $db->quoteName('id'))
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('extension') . ' = :element')
			->order($db->quoteName('lft') . ' DESC')
			->bind(':element', $element, ParameterType::STRING);

		$categoryIDs = $db->setQuery($query)->loadColumn() ?: [];
		$failed      = [];

		foreach ($categoryIDs as $id)
		{
			/**
			 * Load the row before deleting it. This is NOT optional.
			 *
			 * Category is a nested table which tracks assets, and Nested::delete() removes the asset first,
			 * working its name out of the row loaded in the table object: `<extension>.category.<id>`. On a
			 * table which was never loaded that is `.category.0`; Asset::loadByName() finds nothing, and
			 * delete() gives up and returns false before touching the category at all.
			 *
			 * A row which is no longer there is not a failure: it was a descendant of a category we have
			 * already deleted, since Nested::delete() takes the whole subtree with it.
			 */
			if (!$table->load($id))
			{
				continue;
			}

			$title = $table->title ?: $id;

			if (!$table->delete($id))
			{
				$failed[] = $title;
			}
		}

		if (empty($failed))
		{
			return;
		}

		/**
		 * Say so. A category we could not delete outlives the component's asset tree, which is removed right
		 * after this method runs — leaving a category row with neither an asset nor an owning extension, which
		 * is exactly the kind of mess Onthos exists to clean up.
		 */
		Factory::getApplication()->enqueueMessage(
			Text::sprintf(
				'COM_ONTHOS_ITEM_WARN_LEFTOVER_CATEGORIES',
				htmlspecialchars($extension->getName(), ENT_COMPAT, 'UTF-8'),
				htmlspecialchars(implode(', ', $failed), ENT_COMPAT, 'UTF-8')
			),
			CMSApplication::MSG_WARNING
		);
	}

	/**
	 * Removes all categories associated with the specified component extension.
	 *
	 * @param   Component  $extension  The component extension whose categories need to be removed.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function removeComponentMenuRecords(Component $extension): void
	{
		/** @var DatabaseDriver $db */
		$db    = $this->getDatabase();
		$table = new \Joomla\CMS\Table\Menu($db, Factory::getApplication()->getDispatcher());
		$query = DbQuery::create($db);
		$query
			->select('DISTINCT ' . $db->quoteName('id'))
			->from($db->quoteName('#__menu'))
			->where(
				[
					// As above: the element is escaped for LIKE, the trailing % stays a real wildcard.
					$db->quoteName('link') . ' LIKE '
					. $db->quote('index.php?option=' . $db->escape($extension->element, true) . '&%', false),
					$db->quoteName('link') . ' = ' . $db->quote('index.php?option=' . $extension->element),
				], 'OR'
			)
			->order($db->quoteName('lft') . ' DESC');

		$menuItemsIDs = $db->setQuery($query)->loadColumn();

		foreach ($menuItemsIDs as $id)
		{
			$table->delete($id);
		}
	}

	/**
	 * Removes the record of the specified extension from the database.
	 *
	 * @param   ExtensionInterface  $extension  The extension whose record is to be removed.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function removeExtensionRecord(ExtensionInterface $extension): void
	{
		/**
		 * @var DatabaseDriver $db
		 * @var DatabaseQuery  $query
		 */
		$db    = $this->getDatabase();
		$table = new \Joomla\CMS\Table\Extension($db, Factory::getApplication()->getDispatcher());

		$table->delete($extension->extension_id);
	}

	/**
	 * Remove an extension's files.
	 *
	 * @param   ExtensionInterface  $extension  The extension we are working with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function forcedUninstallFiles(ExtensionInterface $extension): void
	{
		$extensionFiles = $extension->getFiles();

		if (empty($extensionFiles))
		{
			return;
		}

		foreach ($extensionFiles as $extensionFile)
		{
			$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $extensionFile);
		}
	}

	/**
	 * Remove an extension's directories.
	 *
	 * @param   ExtensionInterface  $extension  The extension we are working with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function forcedUninstallDirectories(ExtensionInterface $extension): void
	{
		$extensionDirs = $extension->getDirectories();

		if (empty($extensionDirs))
		{
			return;
		}

		foreach ($extensionDirs as $extensionDir)
		{
			$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $extensionDir);
		}
	}

	/**
	 * Remove an extension's language files.
	 *
	 * @param   ExtensionInterface  $extension  The extension we are working with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function forcedUninstallLanguageFiles(ExtensionInterface $extension): void
	{
		$languageFiles = $extension->getLanguageFiles();

		if (empty($languageFiles))
		{
			return;
		}

		foreach ($languageFiles as $languageFile)
		{
			$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $languageFile);
		}
	}

	/**
	 * Remove an extension's media files.
	 *
	 * @param   ExtensionInterface  $extension  The extension we are working with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function forcedUninstallMediaFiles(ExtensionInterface $extension): void
	{
		$mediaPaths = $extension->getMediaPaths();

		if (empty($mediaPaths))
		{
			return;
		}

		foreach ($mediaPaths as $mediaPath)
		{
			$this->safeRecursiveUnlink(JPATH_ROOT . '/' . $mediaPath);
		}
	}

	/**
	 * Uninstalls an extension's database tables.
	 *
	 * Only tables the extension can plausibly own get this far: TablesHandlingTrait refuses names qualified with
	 * another database, and Joomla!'s own core tables, as it reads them. Whatever Onthos lists for an extension is
	 * therefore exactly what this method drops.
	 *
	 * Note on PostgreSQL: the CASCADE is deliberate. PostgreSQL has no session-scoped equivalent of MySQL's
	 * FOREIGN_KEY_CHECKS. The nearest thing, `SET session_replication_role = 'replica'`, suppresses ALL user
	 * triggers rather than just the referential-integrity ones, needs superuser rights which a typical shared
	 * host does not grant, and leaks to later work on the connection if an error stops it being reset. CASCADE
	 * is the lesser evil: it is per-statement, needs no special rights, and drops only the objects which depend
	 * on the table being removed. The cost is that a view or another table's foreign key constraint built on top
	 * of the extension's table goes with it, silently. That is an accepted trade-off for an operation whose whole
	 * purpose is to remove an extension Joomla! itself cannot.
	 *
	 * @param   ExtensionInterface  $extension  The extension we are working with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function forcedUninstallDatabaseTables(ExtensionInterface $extension): void
	{
		$tables = $extension->getTables();

		if (empty($tables))
		{
			return;
		}

		$db        = $this->getDatabase();
		$dropTable = match ($db->getServerType())
		{
			'mysql' => function (string $tableName) use ($db) {
				try
				{
					$db->setQuery('SET FOREIGN_KEY_CHECKS = 0;')->execute();
					$db->dropTable($tableName, true);
				}
				catch (Throwable)
				{
					// We can swallow any errors.
				}
				finally
				{
					$db->setQuery('SET FOREIGN_KEY_CHECKS = 1;')->execute();
				}
			},
			'postgresql' => function (string $tableName) use ($db) {
				$query = 'DROP TABLE IF EXISTS ' . $db->quoteName($tableName) . ' CASCADE';
				$db->setQuery($query)->execute();
			},
			default => function (string $tableName) use ($db) {
				throw new \RuntimeException(
					Text::sprintf('COM_ONTHOS_ITEM_ERR_UNSUPPORTED_DB_SERVER', $db->getServerType())
				);
			}
		};

		foreach ($tables as $table)
		{
			$dropTable($table);
		}
	}

	/**
	 * Safely delete a target, no matter if it's a file, directory, or symlink.
	 *
	 * This is especially important for symlinks! You want to delete a directory symlink, not recursively delete the
	 * directory symlink's contents like Joomla! does in Folder::delete().
	 *
	 * Every path goes through resolveDeletionTarget() first, and it is the CANONICAL path it returns which is
	 * deleted — not the string we were handed. A refused path is recorded so the user is told about it, and
	 * reported as a success, because there is nothing left for the caller to do about it.
	 *
	 * @param   string  $fileOrDir
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	private function safeRecursiveUnlink(string $fileOrDir): bool
	{
		$target = $this->resolveDeletionTarget($fileOrDir);

		// A core Joomla! path, something outside the site's root, or something we cannot place at all.
		if ($target === null)
		{
			$this->refusedDeletionTargets[] = $this->rebaseToRoot($this->normalisePath($fileOrDir));

			return true;
		}

		// Handle symlinks gracefully. Especially important for DIRECTORY symlinks!
		if (@is_link($target))
		{
			return @unlink($target);
		}

		// Fake success for non-existent files
		if (!@file_exists($target))
		{
			return true;
		}

		// Delete regular files
		if (@is_file($target))
		{
			return @unlink($target);
		}

		// WTF is it if not a link, file, or folder? An alien?!
		if (!@is_dir($target))
		{
			return false;
		}

		// Directories are removed recursively
		foreach (new \DirectoryIterator($target) as $fileInfo)
		{
			// Skip . and .. to avoid tragic screw-ups.
			if ($fileInfo->isDot())
			{
				continue;
			}

			// Delete the file or folder, but stop if deleting fails!
			if (!$this->safeRecursiveUnlink($fileInfo->getPathname()))
			{
				return false;
			}
		}

		return rmdir($target);
	}

	/**
	 * Tell the user which paths a Forced Uninstall refused to delete, and forget them.
	 *
	 * A Forced Uninstall which quietly skipped something is worse than one which failed: the administrator is
	 * left believing the site was cleaned up when it was not.
	 *
	 * @param   ExtensionInterface  $extension  The extension we were working on.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	private function reportRefusedDeletionTargets(ExtensionInterface $extension): void
	{
		$skipped = array_values(array_unique(array_filter($this->skippedCoreChildren)));

		$this->skippedCoreChildren = [];

		if (!empty($skipped))
		{
			Factory::getApplication()->enqueueMessage(
				Text::sprintf(
					'COM_ONTHOS_ITEM_WARN_SKIPPED_CORE_CHILDREN',
					htmlspecialchars($extension->getName(), ENT_COMPAT, 'UTF-8'),
					htmlspecialchars(implode(', ', $skipped), ENT_COMPAT, 'UTF-8')
				),
				CMSApplication::MSG_WARNING
			);
		}

		$refused = array_values(array_unique(array_filter($this->refusedDeletionTargets)));

		$this->refusedDeletionTargets = [];

		if (empty($refused))
		{
			return;
		}

		Factory::getApplication()->enqueueMessage(
			Text::sprintf(
				'COM_ONTHOS_ITEM_WARN_REFUSED_PATHS',
				htmlspecialchars($extension->getName(), ENT_COMPAT, 'UTF-8'),
				htmlspecialchars(implode(', ', $refused), ENT_COMPAT, 'UTF-8')
			),
			CMSApplication::MSG_WARNING
		);
	}

	/**
	 * Removes the asset record associated with a given component.
	 *
	 * @param   mixed  $extension  The component extension object.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function removeComponentAsset(Component $extension): void
	{
		/** @var DatabaseDriver $db */
		$db      = $this->getDatabase();
		$table   = new \Joomla\CMS\Table\Asset($db, Factory::getApplication()->getDispatcher());
		$element = $extension->element;

		/** @var DatabaseQuery $query */
		$query = DbQuery::create($db);
		$query->select($db->quoteName('id'))
			->from($db->quoteName('#__assets'))
			->where($db->quoteName('name') . ' = :element')
			->bind(':element', $element, ParameterType::STRING);

		$assetId = $db->setQuery($query)->loadResult() ?: 0;

		if ($assetId > 0)
		{
			$table->delete($assetId);
		}
	}
}