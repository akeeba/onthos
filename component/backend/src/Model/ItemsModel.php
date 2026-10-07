<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Model;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Helper\DbQuery;
use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\FilesystemOperationsTrait;
use Akeeba\Component\Onthos\Administrator\Library\KnownCoreIssues;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;
use Throwable;
use Joomla\CMS\Language\Text;

class ItemsModel extends ListModel
{
	use GetExtensionByIdTrait;
	use UninstallTrait;
	use FilesystemOperationsTrait;

	/**
	 * The total number of available extensions to display after applying all filters.
	 *
	 * @var   int
	 * @since 1.0.0
	 */
	private int $total;

	/**
	 * The filtered extension objects.
	 *
	 * @var   array<ExtensionInterface>
	 * @since 1.0.0
	 */
	private array $extensions;

	/**
	 * The columns this list may be ordered by.
	 *
	 * Joomla's ListModel validates `list.ordering` against `filter_fields`, and `filter_fields` legitimately
	 * contains things which are not columns — `search`, `isCore` and `issues` are filters computed in PHP.
	 * Ordering by one of those produced `ORDER BY \`issues\``, whose SQL error was swallowed by the try/catch
	 * around the query, leaving the administrator staring at an empty list with no explanation.
	 *
	 * `name` is here although the database ordering is not used for it: getItems() sorts by the TRANSLATED
	 * name in PHP afterwards.
	 *
	 * @var   string[]
	 * @since 1.1.0
	 */
	private const ORDERING_COLUMNS = [
		'extension_id',
		'name',
		'package_id',
		'type',
		'element',
		'folder',
		'client_id',
		'enabled',
		'access',
		'protected',
		'locked',
		'state',
	];

	/**
	 * @inheritdoc
	 * @since 1.0.0
	 */
	public function __construct($config = [], ?MVCFactoryInterface $factory = null)
	{
		$config['filter_fields'] = $config['filter_fields'] ?? [];
		$config['filter_fields'] = $config['filter_fields']
			?: [
				'extension_id',
				'name',
				'package_id',
				'type',
				'element',
				'folder',
				'client_id',
				'enabled',
				'access',
				'protected',
				'locked',
				'state',
				'search',
				'isCore',
				'issues',
			];

		parent::__construct($config, $factory);
	}

	/**
	 * @inheritdoc
	 * @since 1.0.0
	 */
	public function getItems()
	{
		if (!isset($this->extensions))
		{
			$this->extensions = $this->processAllExtensions();

			$search = trim($this->getState('filter.search', '') ?: '');

			if (str_starts_with($search, 'author:'))
			{
				$search = substr($search, 7);

				$this->extensions = array_filter(
					$this->extensions,
					fn($extension) => stripos($extension->manifest_cache->get('author'), $search) !== false
				);
			}
			elseif (!empty($search))
			{
				$this->extensions = array_filter(
					$this->extensions,
					fn($extension) => stripos($extension->getName(), $search) !== false
				);
			}

			$isCore = $this->getState('filter.isCore', '');

			if ($isCore !== '')
			{
				$this->extensions = array_filter(
					$this->extensions,
					fn($extension) => $extension->isCore() === boolval($isCore)
				);
			}

			$knownIssues = $this->getState('filter.knownIssues', '');

			/**
			 * "Hide known core issues": strip the issues Onthos is known to report on pristine core
			 * extensions of this Joomla version. This must run before the issues filter below, so an
			 * extension whose remaining issues are all real still matches "Has Issues", and one whose
			 * issues were all known does not. The data only contains core identities, so non-core
			 * extensions never match and need no isCore() guard.
			 */
			if ($knownIssues !== '' && $knownIssues !== 0)
			{
				foreach ($this->extensions as $extension)
				{
					$slugs = KnownCoreIssues::getKnownIssues($extension);

					if (!empty($slugs))
					{
						$extension->issues->removeIssues($slugs);
					}
				}
			}

			$issues = $this->getState('filter.issues', '');

			if ($issues === '*')
			{
				$this->extensions = array_filter(
					$this->extensions,
					fn($extension) => !empty($extension->issues->getIssues())
				);
			}
			elseif ($issues !== '')
			{
				$this->extensions = array_filter(
					$this->extensions,
					fn($extension) => $extension->issues->hasIssue($issues)
				);
			}
		}

		// Update the total
		$this->total = count($this->extensions);

		// Apply ordering in some special cases where the DB ordering does not work.
		$ordering  = $this->getOrderingColumn();
		$direction = $this->getOrderingDirection();

		if ($ordering === 'name')
		{
			uasort(
				$this->extensions, fn(ExtensionInterface $a, ExtensionInterface $b) => $a->getName() <=> $b->getName()
			);

			if ($direction === 'DESC')
			{
				$this->extensions = array_reverse($this->extensions);
			}
		}

		// Apply pagination and return
		$limitStart = max((int) $this->getState('list.start'), 0);
		$length     = max((int) $this->getState('list.limit'), 0);

		/**
		 * A list limit of 0 is Joomla!'s "All". The floor used to be 5, which turned "All" into "the first
		 * five" — while the pagination footer, which asks Joomla! and not this method, went on saying every
		 * extension was on the page.
		 */
		if ($length === 0)
		{
			$this->setState('list.start', 0);

			return $this->extensions;
		}

		if ($limitStart >= count($this->extensions))
		{

			$limitStart = intdiv(count($this->extensions), $length) * $length;

			$this->setState('list.start', $limitStart);
		}

		return array_slice($this->extensions, $limitStart, $length);
	}

	/**
	 * @inheritdoc
	 * @since 1.0.0
	 */
	public function getTotal()
	{
		if (!isset($this->total))
		{
			$this->getItems();
		}

		return $this->total;
	}

	/**
	 * @inheritdoc
	 * @since 1.0.0
	 */
	public function getIsEmptyState(): bool
	{
		$db = $this->getDatabase();
		/** @var DatabaseQuery $query */
		$query = DbQuery::create($db);
		$query
			->select('COUNT(*)')
			->from($db->quoteName('#__extensions'));

		try
		{
			return $db->setQuery($query)->loadResult() ?: 0;
		}
		catch (\Throwable)
		{
			return 0;
		}
	}

	/**
	 * Rebuilds the administrator menu items of a component.
	 *
	 * This is useful if you experienced an error while installing / updating a component, and now you have a fully
	 * installed component without any way to access it in the backend.
	 *
	 * It is also incredibly useful for us developers when we update the menu structure in the XML manifests. We can
	 * then run this on our dev sites to immediately see the results of those changes. No need to build a package and
	 * install it.
	 *
	 * @param   ExtensionInterface|null  $extension
	 *
	 * @return  void
	 * @throws \ReflectionException
	 * @since   1.0.0
	 */
	public function rebuildMenu(?ExtensionInterface $extension = null): void
	{
		// This only works for components
		if ($extension->type !== 'component')
		{
			throw new \RuntimeException(Text::_('COM_ONTHOS_ITEM_ERR_NOT_A_COMPONENT'), 403);
		}

		// Make sure I can find a manifest file
		$manifestPath = $extension->getManifestPath();

		if ($manifestPath === null)
		{
			throw new \RuntimeException(Text::_('COM_ONTHOS_ISSUES_LBL_NOXMLMANIFEST'), 403);
		}

		// Create a parent installer object. This is just to satisfy dependencies; it has no practical use.
		$parentInstaller = Installer::getInstance();
		$parentInstaller->setOverwrite(true);

		// Create the ComponentAdapter object. This has the admin menu methods I need.
		$installerAdapter = $parentInstaller->loadAdapter('component', [
			'currentExtensionId' => $extension->extension_id,
		]);

		// Get the manifest as a SimpleXMLElement object, and push it to the componend installation adapter object.
		$manifest = @$parentInstaller->isManifest(JPATH_ROOT . '/' . ltrim($manifestPath, '/'));

		if (!$manifest instanceof \SimpleXMLElement)
		{
			throw new \RuntimeException(Text::_('COM_ONTHOS_ISSUES_LBL_NOXMLMANIFEST'), 403);
		}

		$installerAdapter->setManifest($manifest);

		// And now, let's use Reflection to use the otherwise protected admin menu handling methods.
		$refAdapter = new \ReflectionObject($installerAdapter);

		$refProp = $refAdapter->getProperty('element');
		$refProp->setValue($installerAdapter, $installerAdapter->getElement());

		// Explicitly remove existing menu items. Otherwise _buildAdminMenus gets confused.
		$refMethod  = $refAdapter->getMethod('_removeAdminMenus');
		$refMethod->invoke($installerAdapter, $extension->extension_id);

		// Rebuild the menu items.
		$refMethod  = $refAdapter->getMethod('_buildAdminMenus');
		$refMethod->invoke($installerAdapter, $extension->extension_id);
	}

	/**
	 * @inheritdoc
	 * @since 1.0.0
	 */
	protected function populateState($ordering = null, $direction = null)
	{
		$app = Factory::getApplication();

		// If we're not under a web application we have nothing to do here.
		if (!$app instanceof CMSApplication)
		{
			return;
		}

		// Filter: extension_id
		$extension_id = $app->getUserStateFromRequest(
			$this->context . 'filter.extension_id', 'filter_extension_id', '', 'string'
		);
		$this->setState('filter.extension_id', $extension_id === '' ? $extension_id : intval($extension_id));

		// Filter: package_id
		$package_id = $app->getUserStateFromRequest(
			$this->context . 'filter.package_id', 'filter_package_id', '', 'string'
		);
		$this->setState('filter.package_id', $package_id === '' ? $package_id : intval($package_id));

		// Filter: type
		$type = $app->getUserStateFromRequest($this->context . 'filter.type', 'filter_type', '', 'string');
		$this->setState('filter.type', $type);

		// Filter: element
		$element = $app->getUserStateFromRequest($this->context . 'filter.element', 'filter_element', '', 'string');
		$this->setState('filter.element', $element);

		// Filter: folder
		$folder = $app->getUserStateFromRequest($this->context . 'filter.folder', 'filter_folder', '', 'string');
		$this->setState('filter.folder', $folder);

		// Filter: client_id
		$client_id = $app->getUserStateFromRequest(
			$this->context . 'filter.client_id', 'filter_client_id', '', 'string'
		);
		$this->setState('filter.client_id', $client_id === '' ? $client_id : intval($client_id));

		// Filter: enabled
		$enabled = $app->getUserStateFromRequest($this->context . 'filter.enabled', 'filter_enabled', '', 'string');
		$this->setState('filter.enabled', $enabled === '' ? $enabled : intval($enabled));

		// Filter: access
		$access = $app->getUserStateFromRequest($this->context . 'filter.access', 'filter_access', '', 'string');
		$this->setState('filter.access', $access === '' ? $access : intval($access));

		// Filter: protected
		$protected = $app->getUserStateFromRequest(
			$this->context . 'filter.protected', 'filter_protected', '', 'string'
		);
		$this->setState('filter.protected', $protected === '' ? $protected : intval($protected));

		// Filter: locked
		$locked = $app->getUserStateFromRequest($this->context . 'filter.locked', 'filter_locked', '', 'string');
		$this->setState('filter.locked', $locked === '' ? $locked : intval($locked));

		// Filter: state
		$state = $app->getUserStateFromRequest($this->context . 'filter.state', 'filter_state', '', 'string');
		$this->setState('filter.state', $state === '' ? $state : intval($state));

		// Filter: search
		$search = $app->getUserStateFromRequest($this->context . 'filter.search', 'filter_search', '', 'string');
		$this->setState('filter.search', $search);

		// Filter: isCore
		$isCore = $app->getUserStateFromRequest($this->context . 'filter.isCore', 'filter_isCore', '', 'string');
		$this->setState('filter.isCore', $isCore === '' ? $isCore : intval($isCore));

		// Filter: issues
		$issues = $app->getUserStateFromRequest($this->context . 'filter.issues', 'filter_issues', '', 'string');
		$this->setState('filter.issues', $issues);

		// Filter: knownIssues (hide the issues Onthos is known to report on pristine core extensions)
		$knownIssues = $app->getUserStateFromRequest(
			$this->context . 'filter.knownIssues', 'filter_knownIssues', '', 'string'
		);
		$this->setState('filter.knownIssues', $knownIssues === '' ? $knownIssues : intval($knownIssues));

		// Side note: this is more elegant than Joomla's way of changing the method signature.
		$ordering  ??= 'extension_id';
		$direction ??= 'asc';

		parent::populateState($ordering, $direction);
	}

	/**
	 * The column to order the list by: whatever was asked for, if we are allowed to order by it.
	 *
	 * @return  string
	 * @since   1.1.0
	 */
	private function getOrderingColumn(): string
	{
		$ordering = $this->getState('list.ordering') ?? 'extension_id';

		return \in_array($ordering, self::ORDERING_COLUMNS, true) ? $ordering : 'extension_id';
	}

	/**
	 * The direction to order the list in.
	 *
	 * @return  string
	 * @since   1.1.0
	 */
	private function getOrderingDirection(): string
	{
		$direction = $this->getState('list.direction') ?? 'ASC';
		$direction = is_string($direction) ? strtoupper($direction) : 'ASC';

		return \in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'ASC';
	}

	/**
	 * Clear out the Joomla Installer's object Singleton cache.
	 *
	 * This is VERY important when uninstalling multiple extensions. We have discovered that when uninstalling multiple
	 * extensions of different types the cached installer may try to use the wrong adapter for subsequent
	 * uninstallations, causing them to fail.
	 *
	 * This was reported to Joomla! back in 2022 and is still unfixed at the time of this writing. No worries. I can
	 * summon the Dark Arts of PHP REFLECTION!
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function zapInstallerInstance(): void
	{
		(new \ReflectionClass(Installer::class))->setStaticPropertyValue('instances', []);
	}

	/**
	 * Processes all extensions in Joomla's database
	 *
	 * @return  array<ExtensionInterface>
	 * @since   1.0.0
	 */
	private function processAllExtensions(): array
	{
		$db = $this->getDatabase();
		/** @var DatabaseQuery $query */
		$query = DbQuery::create($db);
		$query
			->select($query->quoteName('extension_id'))
			->from($db->quoteName('#__extensions'));

		// Filter: Extension ID
		$id = $this->getState('filter.extension_id', '');

		if ($id !== '' && intval($id) > 0)
		{
			$query->where($db->quoteName('extension_id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER);
		}

		// Filter: Package ID
		$package_id = $this->getState('filter.package_id', '');

		/**
		 * `=== 0`, not `=== '0'`. populateState() casts this to an int, so the string comparison never matched
		 * and "no package" could not be filtered for — which hid the fact that the SQL below it was missing
		 * its closing parenthesis and would have failed had it ever run.
		 */
		if ($package_id === 0)
		{
			$query->where(
				'(' .
				$db->quoteName('package_id') . ' IS NULL OR ' .
				$db->quoteName('package_id') . ' = 0)'
			);
		}
		elseif ($package_id !== '')
		{
			$query->where($db->quoteName('package_id') . ' = :package_id')
				->bind(':package_id', $package_id, ParameterType::INTEGER);
		}

		// Filter: type
		$type = $this->getState('filter.type', '');

		if (!empty($type))
		{
			$query->where($db->quoteName('type') . ' = :type')
				->bind(':type', $type, ParameterType::STRING);
		}

		// Filter: element
		$element = $this->getState('filter.element', '');

		if (!empty($element))
		{
			$query->where($db->quoteName('element') . ' = :element')
				->bind(':element', $element, ParameterType::STRING);
		}

		// Filter: folder
		$folder = $this->getState('filter.folder', '');

		if (!empty($folder))
		{
			$query->where($db->quoteName('folder') . ' = :folder')
				->bind(':folder', $folder, ParameterType::STRING);
		}

		// Filter: client_id
		$client_id = $this->getState('filter.client_id', '');

		// `!== ''`, not `!empty()`: client 0 is the SITE, and empty() is true for it, so choosing "Site" in
		// the filter used to do nothing at all.
		if ($client_id !== '')
		{
			$query->where($db->quoteName('client_id') . ' = :client_id')
				->bind(':client_id', $client_id, ParameterType::INTEGER);
		}

		// Filter: enabled and discovered
		$enabled = $this->getState('filter.enabled', '');

		if ($enabled !== '')
		{
			$query->where($db->quoteName('enabled') . ' = :enabled')
				->bind(':enabled', $enabled, ParameterType::INTEGER);
		}

		// Filter: access
		$access = $this->getState('filter.access', '');

		if ($access !== '')
		{
			$query->where($db->quoteName('access') . ' = :access')
				->bind(':access', $access, ParameterType::INTEGER);
		}

		// Filter: protected
		$protected = $this->getState('filter.protected', '');

		if ($protected !== '')
		{
			$query->where($db->quoteName('protected') . ' = :protected')
				->bind(':protected', $protected, ParameterType::INTEGER);
		}

		// Filter: locked
		$locked = $this->getState('filter.locked', '');

		if ($locked !== '')
		{
			$query->where($db->quoteName('locked') . ' = :locked')
				->bind(':locked', $locked, ParameterType::INTEGER);
		}

		// Filter: state
		$state = $this->getState('filter.state', '');

		if ($state !== '')
		{
			$query->where($db->quoteName('state') . ' = :state')
				->bind(':state', $state, ParameterType::INTEGER);
		}

		// Apply the order
		$ordering  = $this->getOrderingColumn();
		$direction = $this->getOrderingDirection();

		$query->order($db->quoteName($ordering) . ' ' . $direction);

		try
		{
			$ids = $db->setQuery($query)->loadColumn() ?: [];
		}
		catch (Throwable)
		{
			$ids = [];
		}

		return array_filter(array_map($this->getExtensionById(...), $ids));
	}
}