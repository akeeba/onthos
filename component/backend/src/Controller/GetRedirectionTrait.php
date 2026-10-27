<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Controller;

defined('_JEXEC') || die;

use Joomla\CMS\Uri\Uri;

/**
 * A trait to implement the getRedirection() controller method.
 *
 * @since  1.0.0
 */
trait GetRedirectionTrait
{
	/**
	 * Get the redirection URL.
	 *
	 * A base64-encoded URL is read from the `redirect` URL parameter. If it's missing, invalid, or not an internal URL
	 * then the HTTP Referer is used. If that's empty, or not an internal URL a hardcoded URL to the component's
	 * default view is used instead.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	private function getRedirection(): string
	{
		$referrer = $this->input->server->getString('HTTP_REFERER');

		if (\is_null($referrer) || !Uri::isInternal($referrer))
		{
			$referrer = 'index.php?option=com_onthos';
		}

		$redirect = $this->input->getBase64('redirect', base64_encode($referrer));

		// Strict decoding. base64_decode() does not throw, so the try/catch which used to be here could never
		// fire; in non-strict mode it silently discards anything it does not recognise and returns a string.
		$redirect = base64_decode($redirect, true);

		if ($redirect === false)
		{
			$redirect = $referrer;
		}

		if (!Uri::isInternal($redirect))
		{
			$redirect = $referrer;
		}

		return $redirect;
	}

	/**
	 * Replace a redirection to the page of an extension that no longer exists with one to the extensions list.
	 *
	 * Uninstalling from an extension's own page redirects back to that page. After a successful uninstallation
	 * the extension is gone, so the page would show "Invalid extension", which reads as the uninstallation
	 * having failed.
	 *
	 * @param   string  $redirectUri  The redirection URL
	 * @param   int[]   $removedIds   The IDs of the extensions which were just uninstalled
	 *
	 * @return  string
	 * @since   1.2.0
	 */
	private function redirectAwayFromRemovedItem(string $redirectUri, array $removedIds): string
	{
		if (empty($removedIds))
		{
			return $redirectUri;
		}

		$query = (string) parse_url($redirectUri, PHP_URL_QUERY);

		parse_str($query, $params);

		if (($params['option'] ?? '') !== 'com_onthos' || ($params['view'] ?? '') !== 'item')
		{
			return $redirectUri;
		}

		if (!in_array((int) ($params['id'] ?? 0), $removedIds, true))
		{
			return $redirectUri;
		}

		return 'index.php?option=com_onthos&view=items';
	}
}
