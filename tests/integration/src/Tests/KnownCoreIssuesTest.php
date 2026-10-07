<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2025-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;

/**
 * The "hide known core issues" filter suppresses exactly the issues Onthos is known to report on pristine
 * core extensions of the running Joomla version (the generated known_core_issues.json), and nothing else.
 *
 * The data is collected per Joomla version family by the collect-known-core-issues Composer command. These
 * tests therefore only pass on a family whose data has been collected — which is every family the E2E
 * matrix runs against.
 */
class KnownCoreIssuesTest extends AbstractE2ETestCase
{
	/**
	 * With the filter on, no core extension of a fresh site may remain in the "Has Issues" list: whatever
	 * Onthos reports on pristine core extensions is, by definition, in the data file.
	 */
	public function testNoCoreExtensionIsFlaggedWhenKnownIssuesAreHidden(): void
	{
		$response = $this->superUser()->get($this->adminUrl([
			'view'   => 'items',
			'filter' => ['isCore' => 1, 'issues' => '*', 'knownIssues' => 1],
			'list'   => ['limit' => 100],
		]));

		$this->assertStatus(200, $response);

		$flagged = [];

		foreach ($this->listedIds($response) as $id)
		{
			$row       = $this->extensionRow($id);
			$flagged[] = sprintf('%s %s (%s)', $row['type'], $row['element'], $row['folder'] ?: '-');
		}

		$this->assertSame(
			[],
			$flagged,
			'Core extensions are still flagged when known issues are hidden. Is known_core_issues.json missing an entry for this Joomla version?'
		);
	}

	/**
	 * Without the filter the same request must still list the known-flagged core extensions: the filter is
	 * opt-in, and an empty data file (or a filter that is always on) would make the test above pass for the
	 * wrong reason.
	 */
	public function testKnownIssuesAreVisibleByDefault(): void
	{
		$response = $this->superUser()->get($this->adminUrl([
			'view'   => 'items',
			'filter' => ['isCore' => 1, 'issues' => '*'],
			'list'   => ['limit' => 100],
		]));

		$this->assertStatus(200, $response);

		$this->assertNotEmpty(
			$this->listedIds($response),
			'No core extension is flagged at all: the known issues data is missing, so the hiding test proves nothing.'
		);
	}
}
