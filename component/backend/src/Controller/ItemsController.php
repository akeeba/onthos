<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Controller;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Helper\ActionLogHelper;
use Akeeba\Component\Onthos\Administrator\Model\ItemModel;
use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;
use Joomla\Utilities\ArrayHelper;
use RuntimeException;

/**
 * Controller to display all extensions.
 *
 * @since   1.0.0
 */
class ItemsController extends BaseController
{
	use GetRedirectionTrait;
	use ExceptionMessageTrait;

	/**
	 * Which User Actions Log message each uninstallation mode gets. They differ enough to be worth telling
	 * apart after the fact: only one of them deletes files Joomla! would have refused to touch.
	 *
	 * @var   array<string, string>
	 * @since 1.1.0
	 */
	private const UNINSTALL_ACTION_LOG_KEYS = [
		'joomlaUninstall'  => 'COM_ONTHOS_ACTIONLOG_UNINSTALL',
		'uninstall'        => 'COM_ONTHOS_ACTIONLOG_UNPROTECT_UNINSTALL',
		'uninstallNoScript' => 'COM_ONTHOS_ACTIONLOG_NOSCRIPT_UNINSTALL',
		'uninstallForced'  => 'COM_ONTHOS_ACTIONLOG_FORCED_UNINSTALL',
	];

	/**
	 * Which User Actions Log message each field change gets.
	 *
	 * @var   array<string, array<int, string>>
	 * @since 1.1.0
	 */
	private const FIELD_ACTION_LOG_KEYS = [
		'enabled'   => [0 => 'COM_ONTHOS_ACTIONLOG_UNPUBLISH', 1 => 'COM_ONTHOS_ACTIONLOG_PUBLISH'],
		'protected' => [0 => 'COM_ONTHOS_ACTIONLOG_UNPROTECT', 1 => 'COM_ONTHOS_ACTIONLOG_PROTECT'],
		'locked'    => [0 => 'COM_ONTHOS_ACTIONLOG_UNLOCK', 1 => 'COM_ONTHOS_ACTIONLOG_LOCK'],
	];

	/**
	 * @inheritdoc
	 * @since 1.0.0
	 */
	public function __construct(
		$config = [], ?MVCFactoryInterface $factory = null, ?CMSApplicationInterface $app = null, ?Input $input = null
	)
	{
		parent::__construct(
			array_merge(
				[
					'default_view' => 'items',
					'default_task' => 'default',
				],
				$config
			),
			$factory,
			$app,
			$input
		);
	}

	/**
	 * Default task: display the list of extensions
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function default(): void
	{
		$this->display();
	}

	/**
	 * Publish an extension.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function publish(): void
	{
		$this->setField('enabled', 1);
	}

	/**
	 * Unpublish an extension.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function unpublish(): void
	{
		$this->setField('enabled', 0);
	}

	/**
	 * Protect an extension.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function protect(): void
	{
		$this->setField('protected', 1);
	}

	/**
	 * Unprotect an extension.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function unprotect(): void
	{
		$this->setField('protected', 0);
	}

	/**
	 * Lock an extension.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function lock(): void
	{
		$this->setField('locked', 1);
	}

	/**
	 * Unlock an extension.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function unlock(): void
	{
		$this->setField('locked', 0);
	}

	/**
	 * Regular Joomla! extension uninstallation.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function juninstall(): void
	{
		$this->doUninstall('joomlaUninstall');
	}

	/**
	 * Unprotect and Uninstall.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function uninstall(): void
	{
		$this->doUninstall('uninstall');
	}

	/**
	 * Remove Script and Uninstall.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function noscript(): void
	{
		$this->doUninstall('uninstallNoScript');
	}

	/**
	 * Forced Uninstall.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function forced(): void
	{
		$this->doUninstall('uninstallForced');
	}

	public function menuRebuild(): void
	{
		$this->checkToken('post');

		$cid           = (array) $this->input->get('cid', [], 'int');
		$cid           = ArrayHelper::toInteger(array_filter($cid));
		$redirectUri   = $this->getRedirection();
		$messageType   = null;
		$numExtensions = 0;

		try
		{
			/** @var ItemModel $model */
			$model = $this->getModel();

			foreach ($cid as $eid)
			{
				$extension = $model->getExtensionById($eid);

				if (!$extension)
				{
					throw new RuntimeException(Text::_('COM_ONTHOS_ITEM_ERR_INVALID_ID'), 404);
				}

				if ($extension->type !== 'component')
				{
					throw new RuntimeException(Text::_('COM_ONTHOS_ITEM_ERR_NOT_A_COMPONENT'), 403);
				}

				$model->rebuildMenu($extension);

				$numExtensions++;
			}

			$message = Text::plural('COM_ONTHOS_ITEMS_LBL_REBUILT_MENU_N', $numExtensions);
		}
		catch (\Throwable $e)
		{
			$message     = Text::sprintf('COM_ONTHOS_ITEMS_ERR_REBUILD_MENU_FAILED', $this->getSafeExceptionMessage($e));
			$messageType = 'error';
		}
		finally
		{
			$this->setRedirect($redirectUri, $message, $messageType);
		}
	}


	/**
	 * Perform the actual uninstallation.
	 *
	 * @param   string  $method  Which uninstallation method should I use?
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function doUninstall(string $method = 'uninstall'): void
	{
		$this->checkToken('post');

		$cid           = (array) $this->input->get('cid', [], 'int');
		$cid           = ArrayHelper::toInteger(array_filter($cid));
		$redirectUri   = $this->getRedirection();
		$messageType   = null;
		$numExtensions = 0;
		$refused       = [];
		$removedIds    = [];

		try
		{
			/** @var ItemModel $model */
			$model = $this->getModel();

			foreach ($cid as $eid)
			{
				$extension = $model->getExtensionById($eid);

				if (!$extension)
				{
					throw new RuntimeException(Text::_('COM_ONTHOS_ITEM_ERR_INVALID_ID'), 404);
				}

				/**
				 * Described BEFORE the call. A Forced Uninstall deletes the #__extensions row, after which
				 * there is nothing left to describe in the log.
				 */
				$logEntry = ActionLogHelper::snapshotExtension($extension);

				/**
				 * Joomla! refuses to uninstall a locked extension, and an extension's own installation script
				 * can refuse as well. The refusal comes back as false — and it means the extension is still
				 * installed, so it must not be counted, and must not be written to the log as removed.
				 */
				if (!$model->{$method}($extension))
				{
					$refused[] = $extension->getName() ?: $extension->element;

					continue;
				}

				ActionLogHelper::log(self::UNINSTALL_ACTION_LOG_KEYS[$method] ?? 'COM_ONTHOS_ACTIONLOG_UNINSTALL', $logEntry);

				$numExtensions++;
				$removedIds[] = (int) $eid;
			}

			$message = Text::plural('COM_ONTHOS_ITEMS_LBL_UNINSTALLED_N', $numExtensions);

			if (!empty($refused))
			{
				$refusalMessage = Text::sprintf(
					'COM_ONTHOS_ITEMS_WARN_UNINSTALL_REFUSED',
					htmlspecialchars(implode(', ', $refused), ENT_COMPAT, 'UTF-8')
				);

				if ($numExtensions === 0)
				{
					// Nothing was uninstalled. The refusal is the only thing which happened; do not dress it up.
					$message     = $refusalMessage;
					$messageType = 'warning';
				}
				else
				{
					$this->app->enqueueMessage($refusalMessage, 'warning');
				}
			}
		}
		catch (\Throwable $e)
		{
			$message     = Text::sprintf('COM_ONTHOS_ITEMS_UNINSTALLATION_FAILED', $this->getSafeExceptionMessage($e));
			$messageType = 'error';
		}
		finally
		{
			/**
			 * Uninstalling from the extension's own page would send us back to a page for an extension which no
			 * longer exists, and "Invalid extension" looks like the uninstallation failed. Go to the list instead.
			 */
			$this->setRedirect($this->redirectAwayFromRemovedItem($redirectUri, $removedIds), $message, $messageType);
		}
	}

	/**
	 * Sets the specified field for a collection of extensions based on the IDs selected in the UI.
	 *
	 * @param   string  $fieldName  The name of the field to set.
	 * @param   int     $value      The value to set for the field.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function setField(string $fieldName, int $value): void
	{
		$this->checkToken('post');

		$cid           = (array) $this->input->get('cid', [], 'int');
		$cid           = ArrayHelper::toInteger(array_filter($cid));
		$redirectUri   = $this->getRedirection();
		$messageType   = null;
		$numExtensions = 0;

		try
		{
			/** @var ItemModel $model */
			$model = $this->getModel();

			foreach ($cid as $eid)
			{
				$extension = $model->getExtensionById($eid);

				if (!$extension)
				{
					throw new RuntimeException(Text::_('COM_ONTHOS_ITEM_ERR_INVALID_ID'), 404);
				}

				if ($extension->setFieldName($fieldName, $value))
				{
					$logKey = self::FIELD_ACTION_LOG_KEYS[$fieldName][$value] ?? null;

					if ($logKey !== null)
					{
						ActionLogHelper::logExtensionAction($logKey, $extension);
					}

					$numExtensions++;
				}
			}

			$message = Text::plural(
				'COM_ONTHOS_ITEM_LBL_' . $fieldName . '_' . ($value ? 'SET' : 'UNSET') . '_N', $numExtensions
			);
		}
		catch (\Throwable $e)
		{
			$message     = $this->getSafeExceptionMessage($e);
			$messageType = 'error';
		}
		finally
		{
			$this->setRedirect($redirectUri, $message, $messageType);
		}
	}
}