<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Dispatcher;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Helper\VersionLimits;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Access\Exception\NotAllowed;
use Throwable;

class Dispatcher extends ComponentDispatcher
{
	protected $defaultController = 'items';

	public function dispatch()
	{
		if (!$this->app->getIdentity()?->authorise('core.admin'))
		{
			/**
			 * 403, not 500. A permission refusal is not a server error: reporting it as one puts every
			 * non-Super User who clicks the menu item into the error logs and the monitoring alerts, and
			 * buries the real 500s among them.
			 */
			throw new NotAllowed($this->app->getLanguage()->_('JERROR_ALERTNOAUTHOR'), 403);
		}

		// Check the supported PHP and Joomla version limits
		VersionLimits::throwIfVersionsIncompatible();

		$jLang = $this->app->getLanguage();
		$jLang->load($this->option, JPATH_ADMINISTRATOR, null, true, true);
		$jLang->load($this->option, JPATH_SITE, null, true, true);

		$this->applyViewAndController();

		$this->loadCommonStaticMedia();

		parent::dispatch();
	}

	private function applyViewAndController(): void
	{
		// Handle a custom default controller name
		$view       = $this->input->getCmd('view', $this->defaultController);
		$controller = $this->input->getCmd('controller', $view);
		$task       = $this->input->getCmd('task', 'items');

		// Check for a controller.task command.
		if (str_contains($task, '.'))
		{
			// Explode the controller.task command.
			[$controller, $task] = explode('.', $task);
		}

		$this->input->set('view', $controller);
		$this->input->set('controller', $controller);
		$this->input->set('task', $task);
	}

	/**
	 * Loads static media files common across all backend views
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function loadCommonStaticMedia(): void
	{
		// Make sure we run under a CMS application
		if (!($this->app instanceof CMSApplication))
		{
			return;
		}

		// Make sure the document is HTML
		$document = $this->app->getDocument();

		if (!($document instanceof HtmlDocument))
		{
			return;
		}

		$webAssetManager = $document->getWebAssetManager();
		$webAssetManager->useStyle('com_onthos.backend');
	}

}