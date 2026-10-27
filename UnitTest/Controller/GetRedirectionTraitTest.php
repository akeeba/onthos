<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Controller;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Controller\GetRedirectionTrait;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Uninstalling from an extension's own page must not redirect back to that page: the extension is gone, the page
 * says "Invalid extension", and the user concludes the uninstallation failed.
 */
#[CoversTrait(GetRedirectionTrait::class)]
class GetRedirectionTraitTest extends TestCase
{
	private const LIST = 'index.php?option=com_onthos&view=items';

	public static function redirects(): array
	{
		return [
			'removed item page -> list'      => ['index.php?option=com_onthos&view=item&id=42', [42], self::LIST],
			'removed, other params present'  => ['index.php?option=com_onthos&id=42&view=item&layout=x', [42], self::LIST],
			'removed one of several'         => ['index.php?option=com_onthos&view=item&id=42', [7, 42], self::LIST],
			'nothing removed (refused)'      => ['index.php?option=com_onthos&view=item&id=42', [], 'index.php?option=com_onthos&view=item&id=42'],
			'different item'                 => ['index.php?option=com_onthos&view=item&id=43', [42], 'index.php?option=com_onthos&view=item&id=43'],
			'list stays the list'            => ['index.php?option=com_onthos&view=items&id=42', [42], 'index.php?option=com_onthos&view=items&id=42'],
			'other component'                => ['index.php?option=com_other&view=item&id=42', [42], 'index.php?option=com_other&view=item&id=42'],
			'no query'                       => ['index.php', [42], 'index.php'],
		];
	}

	#[DataProvider('redirects')]
	public function testRedirectAwayFromRemovedItem(string $uri, array $removed, string $expected): void
	{
		$harness = new class {
			use GetRedirectionTrait;

			public function call(string $uri, array $removed): string
			{
				return $this->redirectAwayFromRemovedItem($uri, $removed);
			}
		};

		$this->assertSame($expected, $harness->call($uri, $removed));
	}
}
