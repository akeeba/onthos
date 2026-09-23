<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Mixin\ManagementLinkTrait;
use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The item view's toolbar links, which are built by interpolating an extension's `element` into a URL.
 *
 * `element` comes out of #__extensions and is not ours: a discovered module or template is named after a
 * folder somebody put on the disk. Joomla's toolbar link layout prints the href without escaping it, so a
 * value carrying a quote could break out of the attribute. Security audit finding L8.
 */
#[CoversTrait(ManagementLinkTrait::class)]
class ManagementLinkTraitTest extends TestCase
{
	private object $harness;

	protected function setUp(): void
	{
		parent::setUp();

		$this->harness = new class {
			use ManagementLinkTrait;

			public function links(FakeExtension $extension): array
			{
				return $this->getManagementLinks($extension);
			}
		};
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function provideExtensionsWithLinkedElements(): array
	{
		return [
			'a site module'           => [['type' => 'module', 'element' => 'mod_x', 'client_id' => 0], 'deepModuleSite'],
			'an admin module'         => [['type' => 'module', 'element' => 'mod_x', 'client_id' => 1], 'deepModuleAdmin'],
			'a site template'         => [['type' => 'template', 'element' => 'tpl_x', 'client_id' => 0], 'deepTemplateStyleSite'],
			'an admin template'       => [['type' => 'template', 'element' => 'tpl_x', 'client_id' => 1], 'deepTemplateStyleAdmin'],
			'a content language'      => [['type' => 'language', 'element' => 'en-GB', 'client_id' => 0], 'deepContentLanguage'],
		];
	}

	#[DataProvider('provideExtensionsWithLinkedElements')]
	public function testAnElementWithAQuoteCannotBreakOutOfTheHref(array $row, string $linkName): void
	{
		$row['element'] = $row['element'] . '" onmouseover="alert(1)';

		$links = $this->harness->links(FakeExtension::make($row));

		$this->assertArrayHasKey($linkName, $links, 'The fixture produced no such link; this test proves nothing.');

		$url = $links[$linkName]->url;

		$this->assertStringNotContainsString('"', $url, 'A raw quote reached the href.');
		$this->assertStringNotContainsString(' ', $url, 'A raw space reached the href.');
		$this->assertStringContainsString('%22', $url, 'The quote was not percent-encoded.');
	}

	#[DataProvider('provideExtensionsWithLinkedElements')]
	public function testAnOrdinaryElementSurvivesEncodingUnchanged(array $row, string $linkName): void
	{
		$links = $this->harness->links(FakeExtension::make($row));

		$this->assertStringContainsString($row['element'], $links[$linkName]->url);
	}

	/**
	 * The administrator module link deliberately trims a leading "a" from the element. The encoding must not
	 * disturb that.
	 */
	public function testTheAdminModuleLinkStillTrimsItsLeadingLetter(): void
	{
		$links = $this->harness->links(
			FakeExtension::make(['type' => 'module', 'element' => 'amod_x', 'client_id' => 1])
		);

		$this->assertStringContainsString('filter[module]=mod_x', $links['deepModuleAdmin']->url);
	}
}
