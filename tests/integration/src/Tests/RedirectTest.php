<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;
use Akeeba\Onthos\IntegrationTest\Engine\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * After a task, Onthos redirects to the base64-encoded `redirect` parameter, or the Referer — but only
 * ever to a page of this site. Otherwise any link a Super User clicks could bounce them, fresh from a
 * successful action, to a look-alike login page.
 */
class RedirectTest extends AbstractE2ETestCase
{
	private ?array $saved = null;

	protected function setUp(): void
	{
		parent::setUp();

		$this->saved = $this->extensionRow($this->fixtureId('e2etoggle'));
	}

	protected function tearDown(): void
	{
		$this->db()->query(
			'UPDATE `#__extensions` SET `enabled` = :enabled WHERE `extension_id` = :id',
			['enabled' => $this->saved['enabled'], 'id' => $this->saved['extension_id']]
		);

		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provideExternalTargets(): array
	{
		return [
			'absolute URL'          => ['https://evil.example.test/login'],
			'protocol-relative URL' => ['//evil.example.test/login'],
			'backslash trick'       => ['/\\evil.example.test/login'],
			'javascript: URL'       => ['javascript:alert(document.domain)'],
		];
	}

	#[DataProvider('provideExternalTargets')]
	public function testAnExternalRedirectParameterIsIgnored(string $target): void
	{
		$response = $this->publish(['redirect' => base64_encode($target)]);

		$this->assertRedirectStaysOnSite($response);
	}

	#[DataProvider('provideExternalTargets')]
	public function testAnExternalRefererIsIgnored(string $target): void
	{
		$response = $this->publish([], ['Referer' => $target]);

		$this->assertRedirectStaysOnSite($response);
	}

	/**
	 * The positive control: an internal target is honoured, so the tests above are not passing only
	 * because the parameter is ignored altogether.
	 */
	public function testAnInternalRedirectParameterIsHonoured(): void
	{
		$id       = $this->fixtureId('e2etoggle');
		$response = $this->publish(['redirect' => base64_encode('index.php?option=com_onthos&view=item&id=' . $id)]);

		$this->assertRedirectStaysOnSite($response);
		$this->assertStringContainsString('view=item&id=' . $id, (string) $response->getLocation());
	}

	private function publish(array $extra, array $headers = []): Response
	{
		return $this->postTask(
			$this->superUser(),
			'items.publish',
			array_merge(['cid' => [$this->fixtureId('e2etoggle')]], $extra),
			null,
			$headers
		);
	}

	private function assertRedirectStaysOnSite(Response $response): void
	{
		$this->assertTrue($response->isRedirect(), $response->summary());

		$location = (string) $response->getLocation();
		$site     = parse_url(static::$config->getSiteUrl());
		$target   = parse_url($location);

		$this->assertSame($site['host'], $target['host'] ?? null, "Redirected off-site to $location");
		$this->assertSame($site['scheme'], $target['scheme'] ?? null, "Redirected to $location");
		$this->assertStringNotContainsStringIgnoringCase('evil.example.test', $location);
		$this->assertStringNotContainsStringIgnoringCase('javascript:', $location);
	}
}
