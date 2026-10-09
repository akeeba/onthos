<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\Quickicon\Onthos\Extension;

defined('_JEXEC') || die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\Event\SubscriberInterface;
use Joomla\Module\Quickicon\Administrator\Event\QuickIconsEvent;
use Throwable;

/**
 * Quick icon reflecting the extensions problems Onthos has detected.
 *
 * The icon is green when Onthos finds no real problems and red when it does. It links into Onthos,
 * filtered to the extensions with problems. The detection result is cached; the cache duration is a
 * plugin parameter, and a duration of 0 runs the detection on every request.
 *
 * @since  1.2.0
 */
class Onthos extends CMSPlugin implements SubscriberInterface
{
	/**
	 * Load the language file on instantiation.
	 *
	 * @var    boolean
	 * @since  1.2.0
	 */
	protected $autoloadLanguage = true;

	/**
	 * Returns an array of events this subscriber will listen to.
	 *
	 * @return  array
	 *
	 * @since   1.2.0
	 */
	public static function getSubscribedEvents(): array
	{
		// Only subscribe events if the component is installed and enabled
		if (!ComponentHelper::isEnabled('com_onthos'))
		{
			return [];
		}

		return [
			'onGetIcons' => 'getOnthosStatus',
		];
	}

	/**
	 * This method is called when the Quick Icons module is constructing its set of icons.
	 *
	 * @param   QuickIconsEvent  $event  The event object
	 *
	 * @return  void
	 *
	 * @since   1.2.0
	 */
	public function getOnthosStatus(QuickIconsEvent $event): void
	{
		if ($event->getContext() !== 'update_quickicon')
		{
			return;
		}

		// The component is strictly for Super Users; the icon must not leak its findings to anyone else.
		$user = $this->getApplication()->getIdentity();

		if (!$user?->authorise('core.admin'))
		{
			return;
		}

		$problemCount = $this->countExtensionsWithProblems();

		$ret = [
			'link'  => Route::_(
				'index.php?option=com_onthos&view=items&filter[issues]=*&filter[knownIssues]=1'
			),
			'image' => 'icon-puzzle',
			'icon'  => '',
			'text'  => $problemCount > 0
				? Text::sprintf('PLG_QUICKICON_ONTHOS_PROBLEMS', $problemCount)
				: Text::_('PLG_QUICKICON_ONTHOS_OK'),
			'class' => $problemCount > 0 ? 'danger' : 'success',
			'id'    => 'plg_quickicon_onthos',
			'group' => 'MOD_QUICKICON_MAINTENANCE',
		];

		// Add the icon to the result array
		$result   = $event->getArgument('result', []);
		$result[] = [$ret];

		$event->setArgument('result', $result);
	}

	/**
	 * How many extensions Onthos reports real problems on, cached per the plugin parameters.
	 *
	 * @return  int
	 *
	 * @since   1.2.0
	 */
	private function countExtensionsWithProblems(): int
	{
		$cacheTime = max((int) $this->params->get('cachetime', 5), 0);

		// A cache duration of 0 means running the detection every time.
		if ($cacheTime === 0)
		{
			return $this->doDetection();
		}

		try
		{
			// The handler must be 'callback': an empty handler falls back to the OUTPUT controller, whose
			// get() never invokes the callback and always reports a miss.
			$cache = Factory::getCache('plg_quickicon_onthos', 'callback');
			$cache->setLifetime($cacheTime);

			// The controller inherits the site's global cache setting; this cache must work even when
			// the site itself does not cache.
			$cache->setCaching(true);

			return (int) $cache->get([$this, 'doDetection']);
		}
		catch (Throwable $e)
		{
			// A broken cache must not break the dashboard; fall back to an uncached detection.
			Log::add(sprintf('Quick icon cache unusable (%s); running detection uncached.', $e->getMessage()), Log::WARNING, 'onthos');

			return $this->doDetection();
		}
	}

	/**
	 * Run Onthos' own detection and count the extensions with real problems.
	 *
	 * Issues known to exist on pristine core extensions are removed before counting, mirroring the
	 * "Hide known issues" filter of the Items view.
	 *
	 * @return  int
	 *
	 * @since   1.2.0
	 */
	public function doDetection(): int
	{
		try
		{
			$component = $this->getApplication()->bootComponent('com_onthos');
			$model     = $component->getMVCFactory()->createModel('Items', 'Administrator', ['ignore_request' => true]);

			$model->setState('filter.issues', '*');
			$model->setState('filter.knownIssues', 1);
			$model->setState('list.start', 0);
			$model->setState('list.limit', 0);

			return count($model->getItems());
		}
		catch (Throwable $e)
		{
			// Detection must never take the dashboard down; a failure reads as "no problems found".
			Log::add(sprintf('Quick icon detection failed (%s); showing the icon as green.', $e->getMessage()), Log::WARNING, 'onthos');

			return 0;
		}
	}
}
