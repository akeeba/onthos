<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Helper;

defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Database query factory.
 *
 * `createQuery()` is only declared on `DatabaseInterface` from Joomla 6.0. On the supported
 * Joomla 5.x floor it is only present on the concrete `DatabaseDriver`, which every driver
 * resolved from the DI container actually is at runtime — so calling it here is correct but
 * unprovable to a static analyser on Joomla 5.x. Funnelling every query through this one method
 * confines that analyser complaint to one place instead of every call site.
 *
 * @since  1.0.4
 */
final class DbQuery
{
	/**
	 * Create a new, empty query object.
	 *
	 * @param   DatabaseInterface  $db  The database driver to create the query for.
	 *
	 * @return  QueryInterface
	 * @since   1.0.4
	 */
	public static function create(DatabaseInterface $db): QueryInterface
	{
		return $db->createQuery();
	}
}
