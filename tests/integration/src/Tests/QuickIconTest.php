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
use Akeeba\Onthos\IntegrationTest\Engine\Surfer;

/**
 * The quickicon plugin: an Extensions icon on the dashboard that mirrors Onthos' problem count.
 *
 * The plugin (plg_quickicon_onthos, shipped in the same package) adds an icon to the back-end home
 * dashboard's update quickicons module. It is rendered only for Super Users — the component refuses
 * everyone else, and the icon must not leak its findings either — and its colour and text reflect
 * how many extensions Onthos reports real problems on, cached for the plugin's cachetime parameter
 * minutes (0 = run the detection on every request).
 *
 * These tests never assume the provisioned site is green: the fixture extensions are broken on
 * purpose, so the expected count is always read off Onthos' own list first.
 */
class QuickIconTest extends AbstractE2ETestCase
{
	private const ICON_ID = 'plg_quickicon_onthos';

	/**
	 * Element names of the broken extensions this class plants. They carry "e2e" so the provisioner's
	 * reset removes any a crashed test left behind.
	 */
	private const PLANTED_LEFT  = 'e2equickleft';

	private const PLANTED_CACHE = 'e2equickcache';

	public function testThePluginIsInstalledAndEnabled(): void
	{
		$row = $this->pluginRow();

		$this->assertNotNull($row, 'plg_quickicon_onthos has no row in #__extensions.');

		$params = json_decode($row['params'] ?? '{}', true);

		$this->assertIsArray($params, 'The plugin params are not JSON.');
		$this->assertSame(5, (int) ($params['cachetime'] ?? 0), 'The default cache time must be 5 minutes.');
		$this->assertSame('1', (string) $row['enabled'], 'The plugin must be enabled by default.');
	}

	public function testTheSuperUsersIconMatchesOnthosOwnCount(): void
	{
		$this->enablePlugin();
		$this->setCacheTime(0);

		$surfer = $this->superUser();
		$count  = $this->problemCount($surfer);

		$response = $surfer->get('administrator/index.php');

		$this->assertStatus(200, $response, 'The Super User dashboard did not render.');
		$this->assertBodyContains(self::ICON_ID, $response, 'The Onthos icon is missing from the dashboard.');

		$icon = $this->iconState($response);

		$this->assertSame($count > 0 ? 'danger' : 'success', $icon['class'],
			sprintf('Onthos reports %d problem(s), but the icon disagrees.', $count));
		$this->assertSame($count, $icon['count'],
			sprintf('Onthos reports %d problem(s), but the icon disagrees.', $count));
		$this->assertTrue(
			str_contains($icon['link'], 'option=com_onthos'),
			"The icon does not link into Onthos.\n" . $response->summary()
		);
		$this->assertNoNewOnthosPhpErrors();
	}

	public function testTheManagerDoesNotSeeTheIcon(): void
	{
		$this->enablePlugin();
		$this->setCacheTime(0);

		$response = $this->manager()->get('administrator/index.php');

		$this->assertStatus(200, $response, 'The manager dashboard did not render.');
		$this->assertBodyNotContains(
			self::ICON_ID,
			$response,
			'The icon leaked to a user without the global core.admin permission.'
		);
		$this->assertNoNewOnthosPhpErrors();
	}

	public function testAChangeInTheProblemSetIsReflectedWithoutCaching(): void
	{
		$this->enablePlugin();
		$this->setCacheTime(0);

		$surfer = $this->superUser();
		$before = $this->problemCount($surfer);
		$state  = $this->iconState($surfer->get('administrator/index.php'));

		$this->assertSame($before, $state['count'], 'The icon did not match Onthos before the change.');

		$plantedId = $this->plantLeftover(self::PLANTED_LEFT);

		try
		{
			$this->assertSame(
				$before + 1,
				$this->problemCount($surfer),
				'The planted broken extension is not reported by Onthos itself.'
			);

			$after = $this->iconState($surfer->get('administrator/index.php'));

			$this->assertSame($before + 1, $after['count'], 'The icon did not pick up the new problem.');
			$this->assertSame('danger', $after['class'], 'The icon should be red once there are problems.');
		}
		finally
		{
			$this->removeLeftover($plantedId);
		}

		$this->assertNoNewOnthosPhpErrors();
	}

	public function testWithACacheTimeAboveZeroTheIconStillMatchesOnthos(): void
	{
		$surfer = $this->superUser();

		$this->enablePlugin();

		// A fresh cache, so the request below is what populates it.
		$this->setCacheTime(5);

		$state  = $this->iconState($surfer->get('administrator/index.php'));
		$before = $this->problemCount($surfer);

		$this->assertSame($before, $state['count'], 'The icon did not match Onthos.');
		$this->assertSame($before > 0 ? 'danger' : 'success', $state['class'],
			sprintf('Onthos reports %d problem(s), but the icon disagrees.', $before));
		$this->assertNoNewOnthosPhpErrors();

		$this->setCacheTime(5);
	}

	public function testACacheTimeAboveZeroServesTheCachedResult(): void
	{
		$surfer = $this->superUser();

		$this->enablePlugin();

		// A fresh cache, so the first request below is what populates it.
		$this->setCacheTime(5);

		$first  = $this->iconState($surfer->get('administrator/index.php'));
		$before = $this->problemCount($surfer);

		$this->assertSame($before, $first['count'], 'The icon did not match Onthos before the change.');

		$plantedId = $this->plantLeftover(self::PLANTED_CACHE);

		try
		{
			$this->assertSame(
				$before + 1,
				$this->problemCount($surfer),
				'The planted broken extension is not reported by Onthos itself.'
			);

			// The problem set changed, but the cache has not expired: the dashboard must still show
			// the state the first request cached.
			$second = $this->iconState($surfer->get('administrator/index.php'));

			$this->assertSame($first, $second, 'The icon changed although its result was still cached.');
			$this->assertNoNewOnthosPhpErrors();
		}
		finally
		{
			$this->removeLeftover($plantedId);

			// Put the shipped default back, so the class does not depend on the order its methods
			// run in.
			$this->setCacheTime(5);
		}
	}

	// ---------------------------------------------------------------------------
	// Reading the plugin's state.
	// ---------------------------------------------------------------------------

	/**
	 * Enable the plugin.
	 *
	 * The installer script enables it on first install; this makes the class independent of whatever
	 * state a previous test run left behind.
	 */
	private function enablePlugin(): void
	{
		$this->db()->query(
			"UPDATE `#__extensions` SET `enabled` = 1 WHERE `type` = 'plugin' AND `folder` = 'quickicon' AND `element` = 'onthos'"
		);

		$this->clearPluginListCache();
	}

	/**
	 * The plugin's #__extensions row, or null when it is not installed.
	 */
	private function pluginRow(): ?array
	{
		return $this->db()->row(
			"SELECT * FROM `#__extensions` WHERE `type` = 'plugin' AND `folder` = 'quickicon' AND `element` = 'onthos'"
		);
	}

	/**
	 * Set the plugin's cachetime parameter and drop any cached detection result.
	 *
	 * Each test sets the parameter it needs up front, so the class does not depend on the order
	 * PHPUnit runs its methods in.
	 */
	private function setCacheTime(int $minutes): void
	{
		$this->db()->query(
			"UPDATE `#__extensions` SET `params` = :params WHERE `type` = 'plugin' AND `folder` = 'quickicon' AND `element` = 'onthos'",
			['params' => json_encode(['cachetime' => $minutes])]
		);

		$this->clearPluginCache();
		$this->clearPluginListCache();
	}

	/**
	 * Remove the plugin's cache group. The detection result is cached by Joomla's file cache under
	 * the administrator cache path regardless of the site's global cache setting.
	 */
	private function clearPluginCache(): void
	{
		$this->cli()->run(['rm', '-rf', 'administrator/cache/plg_quickicon_onthos']);
	}

	/**
	 * Remove Joomla's cached plugin list.
	 *
	 * PluginHelper caches the enabled plugins WITH THEIR PARAMS in the com_plugins file cache, so a
	 * params or enabled change written straight to the database — as this class does — is invisible
	 * to the next web request until that cache expires on its own. Tests would then exercise
	 * yesterday's configuration and read like product bugs.
	 */
	private function clearPluginListCache(): void
	{
		$this->cli()->run(['rm', '-rf', 'administrator/cache/com_plugins']);
	}

	/**
	 * How many extensions Onthos reports real problems on — the same count the icon shows.
	 */
	private function problemCount(Surfer $surfer): int
	{
		$response = $surfer->get(
			$this->adminUrl(
				[
					'view'   => 'items',
					'filter' => ['issues' => '*', 'knownIssues' => 1],
					'list'   => ['limit' => 0],
				]
			)
		);

		$this->assertStatus(200, $response, 'Onthos items list did not render.');

		return \count($this->listedIds($response));
	}

	// ---------------------------------------------------------------------------
	// Reading the icon off the dashboard.
	// ---------------------------------------------------------------------------

	/**
	 * The icon's state as rendered: its severity class, the problem count in its text and its link.
	 *
	 * The quickicons layout puts id and class on the anchor, id first:
	 * `<a id="plg_quickicon_onthos" class="danger" href="…">`. The text is "Extensions" when there
	 * are no problems and "Extensions (N problems)" otherwise, so the count is parsed out of the
	 * text rather than assumed from the class.
	 *
	 * @return array{class: string, count: int, link: string}
	 */
	private function iconState(Response $response): array
	{
		if (!preg_match('#<a\s+id="plg_quickicon_onthos"\s+class="(success|danger)"\s+href="([^"]+)"#', $response->body, $match))
		{
			$this->fail(sprintf('The dashboard has no %s icon.', self::ICON_ID) . "\n" . $response->summary());
		}

		$block = substr($response->body, (int) strpos($response->body, $match[0]), 2000);

		preg_match('#Extensions \((\d+) problems\)#', $block, $countMatch);

		return [
			'class' => $match[1],
			'count' => isset($countMatch[1]) ? (int) $countMatch[1] : 0,
			'link'  => html_entity_decode($match[2]),
		];
	}

	// ---------------------------------------------------------------------------
	// A broken extension to plant and remove: an #__extensions row with no files, the
	// same shape the provisioner gives its leftover fixture.
	// ---------------------------------------------------------------------------

	/**
	 * Insert an extension row with no files — Onthos reports it as a leftover.
	 */
	private function plantLeftover(string $element): int
	{
		return $this->db()->insert(
			'#__extensions',
			[
				'package_id'     => 0,
				'name'           => 'plg_system_' . $element,
				'type'           => 'plugin',
				'element'        => $element,
				'folder'         => 'system',
				'client_id'      => 0,
				'enabled'        => 0,
				'access'         => 1,
				'protected'      => 0,
				'locked'         => 0,
				'manifest_cache' => json_encode(
					['name' => 'plg_system_' . $element, 'type' => 'plugin', 'version' => '1.0.0', 'author' => 'Onthos E2E']
				),
				'params'         => '{}',
				'custom_data'    => '',
				'ordering'       => 0,
				'state'          => 0,
			]
		);
	}

	private function removeLeftover(int $extensionId): void
	{
		$this->db()->query('DELETE FROM `#__extensions` WHERE `extension_id` = :id', ['id' => $extensionId]);
	}
}
