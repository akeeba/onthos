<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;

/**
 * The extensions list shows what its filters and limit ask for.
 */
class ListingTest extends AbstractE2ETestCase
{
	public function testSearchingByNameFindsTheFixture(): void
	{
		$response = $this->superUser()->get($this->adminUrl(['view' => 'items', 'filter' => ['search' => 'e2etoggle'], 'list' => ['limit' => 20]]));

		$this->assertSame([$this->fixtureId('e2etoggle')], $this->listedIds($response));
	}

	public function testFilteringByAnIssueListsTheAffectedExtensions(): void
	{
		$response = $this->superUser()->get($this->adminUrl(['view' => 'items', 'filter' => ['search' => '', 'issues' => 'leftover'], 'list' => ['limit' => 20]]));

		$this->assertContains($this->fixtureId('e2eleftover'), $this->listedIds($response));
		$this->assertNotContains($this->fixtureId('e2etoggle'), $this->listedIds($response));
	}

	public function testALimitOfTwentyShowsTwenty(): void
	{
		$response = $this->superUser()->get($this->adminUrl(['view' => 'items', 'filter' => ['search' => '', 'issues' => ''], 'list' => ['limit' => 20]]));

		$this->assertCount(20, $this->listedIds($response));
	}

	/**
	 * "All" in the list limit drop-down is limit 0.
	 */
	public function testTheAllLimitShowsEveryExtension(): void
	{
		$this->knownBug('list-limit-all-shows-five');

		$response = $this->superUser()->get($this->adminUrl(['view' => 'items', 'filter' => ['search' => '', 'issues' => ''], 'list' => ['limit' => 0]]));

		$this->assertCount((int) $this->db()->value('SELECT COUNT(*) FROM `#__extensions`'), $this->listedIds($response));
	}
}
