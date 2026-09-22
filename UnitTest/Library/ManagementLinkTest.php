<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\ManagementLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A link to an extension's own management page, as shown in the item view's toolbar.
 */
#[CoversClass(ManagementLink::class)]
class ManagementLinkTest extends TestCase
{
	public function testTheGettersAndMagicPropertiesAgree(): void
	{
		$link = new ManagementLink('index.php?option=com_foo', 'COM_FOO', 'fa fa-cog');

		$this->assertSame('index.php?option=com_foo', $link->getUrl());
		$this->assertSame('COM_FOO', $link->getLabel());
		$this->assertSame('fa fa-cog', $link->getIcon());
		$this->assertSame($link->getUrl(), $link->url);
		$this->assertSame($link->getLabel(), $link->label);
		$this->assertSame($link->getIcon(), $link->icon);
	}

	public function testTheIconDefaultsToALink(): void
	{
		$this->assertSame('fa fa-link', (new ManagementLink('index.php', 'X'))->icon);
	}

	public function testAnUnknownPropertyIsNull(): void
	{
		$this->assertNull((new ManagementLink('index.php', 'X'))->nope);
	}
}
