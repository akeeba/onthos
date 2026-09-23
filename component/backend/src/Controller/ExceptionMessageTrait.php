<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Controller;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\Exception\ExecutionFailureException;
use Throwable;

/**
 * Turns a caught exception into something safe to put in the message queue.
 *
 * @since  1.1.0
 */
trait ExceptionMessageTrait
{
	/**
	 * The user-facing text for an exception, escaped, with database errors kept out of the page.
	 *
	 * Two things are going on here.
	 *
	 * Joomla!'s messages.js sanitises what it renders, but the `<noscript>` fallback prints the queued message
	 * raw. An exception message is not ours: it can carry a table name, a file path, or whatever another
	 * extension's code put in it. So it is escaped.
	 *
	 * A database exception's message also carries the failing query. That tells a Super User nothing they can
	 * act on, while putting schema details from other extensions on the page, so it is logged and replaced
	 * with a generic line.
	 *
	 * @param   Throwable  $e  The exception which was caught.
	 *
	 * @return  string
	 * @since   1.1.0
	 */
	protected function getSafeExceptionMessage(Throwable $e): string
	{
		if ($e instanceof ExecutionFailureException)
		{
			try
			{
				Log::add(
					sprintf('%s: %s', $e::class, $e->getMessage()),
					Log::ERROR,
					'com_onthos'
				);
			}
			catch (Throwable)
			{
				// Logging must never be the reason an error page fails to render.
			}

			return Text::_('COM_ONTHOS_ERR_DATABASE_GENERIC');
		}

		return $this->escapeMessage($e->getMessage());
	}

	/**
	 * Escape a string which is about to be queued as a system message.
	 *
	 * @param   string  $message  The message to escape.
	 *
	 * @return  string
	 * @since   1.1.0
	 */
	protected function escapeMessage(string $message): string
	{
		return htmlspecialchars($message, ENT_COMPAT, 'UTF-8');
	}
}
