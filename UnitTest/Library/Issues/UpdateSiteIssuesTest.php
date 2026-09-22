<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\DisabledUpdateSite;
use Akeeba\Component\Onthos\Administrator\Library\Issues\WrongUpdateSite;
use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;

/**
 * The two update-site findings, which are defined against each other.
 *
 * The CANONICAL update servers are those the extension's own XML manifest declares; the database holds
 * the update sites Joomla actually polls.
 *
 * - WrongUpdateSite: an ENABLED update site that is not canonical (someone, or an old version, left a
 *   stale URL behind).
 * - DisabledUpdateSite: a canonical update site exists, and none of the canonical ones is enabled (the
 *   extension will never be offered updates).
 */
#[CoversClass(WrongUpdateSite::class)]
#[CoversClass(DisabledUpdateSite::class)]
class UpdateSiteIssuesTest extends IssueTestCase
{
	private const CANONICAL = 'https://example.test/canonical.xml';

	private const STALE = 'https://example.test/stale.xml';

	public function testAnEnabledNonCanonicalUpdateSiteIsWrong(): void
	{
		$issue = new WrongUpdateSite($this->withSites([FakeExtension::updateSite(self::STALE, 1)]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::ERROR, $issue->getSeverity());
		$this->assertSame('issues/rebuild_update_site', $issue->getDetailsTemplate());
	}

	public function testOnlyCanonicalEnabledUpdateSitesAreNotWrong(): void
	{
		$this->assertFalse((new WrongUpdateSite($this->withSites([FakeExtension::updateSite(self::CANONICAL, 1)])))());
	}

	public function testADisabledNonCanonicalUpdateSiteIsNotWrong(): void
	{
		$this->assertFalse(
			(new WrongUpdateSite($this->withSites([FakeExtension::updateSite(self::CANONICAL, 1), FakeExtension::updateSite(self::STALE, 0, 2)])))()
		);
	}

	public function testWithoutCanonicalServersNothingIsWrong(): void
	{
		$this->assertFalse((new WrongUpdateSite($this->withSites([FakeExtension::updateSite(self::STALE, 1)], [])))());
	}

	public function testACoreExtensionNeverHasAWrongUpdateSite(): void
	{
		$extension       = $this->withSites([FakeExtension::updateSite(self::STALE, 1)]);
		$extension->core = true;

		$this->assertFalse((new WrongUpdateSite($extension))());
	}

	public function testADisabledCanonicalUpdateSiteIsReported(): void
	{
		$issue = new DisabledUpdateSite($this->withSites([FakeExtension::updateSite(self::CANONICAL, 0)]));

		$this->assertTrue($issue());
		$this->assertSame(LogLevel::ERROR, $issue->getSeverity());
		$this->assertSame('issues/publish_updatesite', $issue->getDetailsTemplate());
	}

	/**
	 * An enabled STALE site does not make up for the disabled canonical one.
	 */
	public function testADisabledCanonicalUpdateSiteIsReportedEvenWithAnEnabledStaleOne(): void
	{
		$this->assertTrue(
			(new DisabledUpdateSite($this->withSites([FakeExtension::updateSite(self::CANONICAL, 0), FakeExtension::updateSite(self::STALE, 1, 2)])))()
		);
	}

	public function testAnEnabledCanonicalUpdateSiteIsNotReported(): void
	{
		$this->assertFalse((new DisabledUpdateSite($this->withSites([FakeExtension::updateSite(self::CANONICAL, 1)])))());
	}

	public function testWithoutCanonicalServersNothingIsDisabled(): void
	{
		$this->assertFalse((new DisabledUpdateSite($this->withSites([FakeExtension::updateSite(self::CANONICAL, 0)], [])))());
	}

	/**
	 * No canonical site in the database at all is a different problem (rebuild the update sites), not
	 * this one.
	 */
	public function testNoCanonicalSiteInTheDatabaseIsNotReportedAsDisabled(): void
	{
		$this->assertFalse((new DisabledUpdateSite($this->withSites([FakeExtension::updateSite(self::STALE, 0)])))());
		$this->assertFalse((new DisabledUpdateSite($this->withSites([])))());
	}

	private function withSites(array $sites, array $canonical = [self::CANONICAL]): FakeExtension
	{
		return $this->extension([], ['updateSites' => $sites, 'canonicalUpdateServers' => $canonical]);
	}
}
