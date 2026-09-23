<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Helper;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Component\Actionlogs\Administrator\Model\ActionlogModel;
use Throwable;

/**
 * Records what Onthos did in Joomla!'s User Actions Log.
 *
 * Everything destructive Onthos does goes around Joomla!'s installer — that is the point of it — and so
 * around the installer events the User Actions Log listens to. Without this, the one tool on the site which
 * can delete a core folder or drop a table leaves no trace of having done so, on a site whose administrator
 * is usually trying to work out what went wrong. Security audit finding I5.
 *
 * Logging must never be the reason an action fails, so every path here swallows its errors.
 *
 * @since  1.1.0
 */
abstract class ActionLogHelper
{
	/**
	 * The context the log entries are filed under.
	 *
	 * @since 1.1.0
	 */
	private const CONTEXT = 'com_onthos';

	/**
	 * Record something Onthos did to an extension.
	 *
	 * @param   string              $languageKey  The message key, e.g. COM_ONTHOS_ACTIONLOG_FORCED.
	 * @param   ExtensionInterface  $extension    The extension it was done to.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	public static function logExtensionAction(string $languageKey, ExtensionInterface $extension): void
	{
		self::log($languageKey, self::snapshotExtension($extension));
	}

	/**
	 * Describe an extension for the log, without writing anything yet.
	 *
	 * Take the snapshot before a destructive action — a Forced Uninstall deletes the `#__extensions` row, after
	 * which there is nothing left to describe — and write it afterwards, once you know the action happened.
	 *
	 * @param   ExtensionInterface  $extension  The extension to describe.
	 *
	 * @return  array<string, mixed>  The values to substitute into the log message.
	 * @since   1.1.0
	 */
	public static function snapshotExtension(ExtensionInterface $extension): array
	{
		/**
		 * Be defensive: the extension object may already be describing a row which no longer exists.
		 */
		try
		{
			$name = $extension->getName() ?: $extension->element;
		}
		catch (Throwable)
		{
			$name = $extension->element ?? '';
		}

		return [
			'id'      => (int) ($extension->extension_id ?? 0),
			'title'   => (string) $name,
			'type'    => (string) ($extension->type ?? ''),
			'element' => (string) ($extension->element ?? ''),
			'folder'  => (string) ($extension->folder ?? ''),
		];
	}

	/**
	 * Write one entry to the User Actions Log.
	 *
	 * @param   string                $languageKey  The message key.
	 * @param   array<string, mixed>  $message      The values substituted into it.
	 *
	 * @return  void
	 * @since   1.1.0
	 */
	public static function log(string $languageKey, array $message): void
	{
		try
		{
			$model = self::getActionlogModel();

			$model?->addLog([$message], $languageKey, self::CONTEXT);
		}
		catch (Throwable)
		{
			/**
			 * Never let logging break the action it is reporting. com_actionlogs can be uninstalled, its
			 * tables can be missing on a site broken enough to need Onthos, and its notification e-mails can
			 * fail — none of which is a reason for a Forced Uninstall to report failure.
			 */
		}
	}

	/**
	 * Build com_actionlogs' model, if that component is there at all.
	 *
	 * @return  ActionlogModel|null
	 * @since   1.1.0
	 */
	private static function getActionlogModel(): ?ActionlogModel
	{
		if (!class_exists(ActionlogModel::class))
		{
			return null;
		}

		/** @var MVCFactoryInterface $factory */
		$factory = Factory::getApplication()
			->bootComponent('com_actionlogs')
			->getMVCFactory();

		$model = $factory->createModel('Actionlog', 'Administrator', ['ignore_request' => true]);

		return $model instanceof ActionlogModel ? $model : null;
	}
}
