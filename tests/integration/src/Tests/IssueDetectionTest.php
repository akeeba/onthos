<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Onthos reports exactly the defect each fixture was given — no fewer, and no more.
 *
 * Each fixture was installed with Joomla's own installer and then broken in one way (see
 * assets/e2e-provision.php). The issues are read off the extension's page the way an administrator
 * would read them.
 *
 * A standalone third-party extension with no update site is always reported as Orphaned: Onthos
 * cannot tell who it belongs to. That is by design, which is why it appears in the expectations of
 * every standalone fixture.
 */
class IssueDetectionTest extends AbstractE2ETestCase
{
	/**
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public static function provideFixtures(): array
	{
		return [
			'a healthy standalone plugin'          => ['e2etoggle', ['orphaned']],
			'a protected and locked plugin'        => ['e2eprotected', ['noncorelocked', 'noncoreprotected', 'orphaned']],
			'a disabled canonical update site'     => ['e2eupdates', ['disabledupdatesite']],
			'an update site pointing elsewhere'    => ['e2ewrongsite', ['wrongupdatesite']],
			'media, language and script deleted'   => ['e2edamaged', ['missinglanguage', 'missingmedia', 'noscript', 'orphaned']],
			'one of two declared files deleted'    => ['e2epartial', ['orphaned', 'partiallyinstalled']],
			'a declared sub-folder deleted'        => ['e2enofolder', ['orphaned', 'partiallyinstalled']],
			'a row with no files at all'           => ['e2eleftover', ['leftover']],
			'a discovered, uninstalled extension'  => ['e2ediscovered', ['discovered']],
			'a package child detached from it'     => ['e2echild', ['orphaned']],
			'a healthy package child'              => ['e2eotherchild', []],
			'a healthy package'                    => ['pkg_e2eblock', []],
			// e2estray's package_id was pointed at this package, whose manifest does not name it. The
			// child's side of the same fact is WrongParent, tested above.
			'a package with a child not its own'   => ['pkg_e2eother', ['invalidchildren']],
			'a package missing one child'          => ['pkg_e2emissing', ['missingchildren']],
			'a healthy component'                  => ['com_e2ecomp', ['orphaned']],
			'a healthy module'                     => ['mod_e2emod', ['orphaned']],
		];
	}

	#[DataProvider('provideFixtures')]
	public function testTheFixtureIsReportedWithExactlyItsDefects(string $element, array $expected): void
	{
		$this->assertSame($expected, $this->reportedIssues($this->fixtureId($element)));
		$this->assertNoNewOnthosPhpErrors();
	}

	/**
	 * pkg_e2emissing's manifest names two children and only one of them exists on the site.
	 *
	 * Until this was fixed, Package::populateSubExtensions() array_filter()ed the unresolved children away,
	 * so hasMissingSubextensions() — whose entire job is to COUNT them — could never find any, and this
	 * ERROR-severity issue could never fire on any site.
	 */
	public function testAPackageMissingOneOfItsChildrenIsReportedAsSuch(): void
	{
		$this->assertContains('missingchildren', $this->reportedIssues($this->fixtureId('pkg_e2emissing')));
	}

	/**
	 * The same bug, from the other side. getSubextensionsWithMeta() pairs the declared children with the
	 * resolved ones BY INDEX. With the unresolved ones dropped instead of kept as NULLs the two arrays
	 * stopped lining up, and since the absent child is declared FIRST here the list truncated to a single
	 * entry: the real child vanished from the package's contents, and the one entry left described the
	 * absent child while carrying the real one's installation state.
	 *
	 * On a site with a partially installed package — which is Onthos's whole audience — the package
	 * contents list was simply wrong.
	 */
	public function testAPackageListsEveryChildItDeclaresWhicheverAreInstalled(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('pkg_e2emissing')));

		$this->assertBodyContains('e2eabsent', $response, 'The child which is not installed is missing from the contents list.');

		// Case-insensitive: an installed child is shown through getName(), which strtoupper()s the name.
		$this->assertMatchesRegularExpression(
			'#e2emissingchild#i',
			$response->body,
			'The child which IS installed is missing from the contents list.'
		);

		// The installed child is a link to its own item page; the absent one cannot be.
		$this->assertBodyContains(
			'view=item&amp;id=' . $this->fixtureId('e2emissingchild'),
			$response,
			'The installed child is not linked, so it was paired with the wrong entry.'
		);
		$this->assertNoNewOnthosPhpErrors();
	}

	/**
	 * The plugin's folder and service provider are all there; only its XML manifest is gone. Joomla
	 * can no longer update, reinstall or even identify it — the textbook "No XML Manifest".
	 */
	public function testAnExtensionWhoseManifestWasDeletedIsReportedAsHavingNoManifest(): void
	{
		$this->assertContains('noxmlmanifest', $this->reportedIssues($this->fixtureId('e2enomanifest')));
	}

	/**
	 * pkg_e2epkg's manifest lists e2estray, yet e2estray's package_id says it belongs to pkg_e2eother.
	 */
	public function testAnExtensionAssignedToTheWrongPackageIsReportedAsSuch(): void
	{
		$this->assertContains('wrongparent', $this->reportedIssues($this->fixtureId('e2estray')));
	}

	/**
	 * Its table is dropped for the duration of the test and put back afterwards.
	 */
	public function testAComponentWhoseTableWasDroppedIsReportedAsMissingTables(): void
	{
		$id = $this->fixtureId('com_e2ecomp');

		$this->assertNotContains('missingtables', $this->reportedIssues($id), 'Reported before the table was dropped.');

		$this->db()->query('DROP TABLE `#__e2ecomp_items`');

		try
		{
			$this->assertContains('missingtables', $this->reportedIssues($id));
		}
		finally
		{
			$this->db()->query('CREATE TABLE IF NOT EXISTS `#__e2ecomp_items` (`id` int NOT NULL AUTO_INCREMENT, `title` varchar(255) NOT NULL DEFAULT \'\', PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		}
	}

	/**
	 * On a freshly installed Joomla, nothing core may be flagged as something the administrator should
	 * fix (warning and above). Onthos recommends force-uninstalling for several of those issues, so a
	 * false positive on a core extension is an invitation to break the site.
	 *
	 * This is the test that most depends on the Joomla version, and the main reason for the matrix:
	 * Onthos' list of core extensions is a static file, while Joomla's changes with every minor release.
	 * Low-severity notes (info, debug) are allowed; Onthos says outright that core manifests are
	 * unreliable.
	 */
	public function testNoCoreExtensionOfAFreshSiteIsFlaggedAsNeedingAFix(): void
	{
		$surfer   = $this->superUser();
		$response = $surfer->get($this->adminUrl(['view' => 'items', 'filter' => ['isCore' => 1, 'issues' => '*'], 'list' => ['limit' => 100]]));

		$this->assertStatus(200, $response);

		$flagged = [];

		foreach ($this->listedIds($response) as $id)
		{
			foreach ($this->reportedIssueClasses($id, $surfer) as $slug => $class)
			{
				if (str_contains($class, 'text-danger') || str_contains($class, 'fw-semibold'))
				{
					$row       = $this->extensionRow($id);
					$flagged[] = sprintf('%s %s (%s): %s [%s]', $row['type'], $row['element'], $row['folder'] ?: '-', $slug, $class);
				}
			}
		}

		$this->assertSame([], $flagged, 'Core extensions of a fresh Joomla ' . static::$config->getJoomlaVersion() . ' are flagged for fixing.');
	}
}
