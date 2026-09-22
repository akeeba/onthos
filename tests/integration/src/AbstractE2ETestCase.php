<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\Engine\Configuration;
use Akeeba\Onthos\IntegrationTest\Engine\ContainerCli;
use Akeeba\Onthos\IntegrationTest\Engine\Database;
use Akeeba\Onthos\IntegrationTest\Engine\JoomlaSession;
use Akeeba\Onthos\IntegrationTest\Engine\Response;
use Akeeba\Onthos\IntegrationTest\Engine\Surfer;
use PHPUnit\Framework\TestCase;

/**
 * Base class for the end-to-end tests.
 *
 * Every test drives a real HTTP request against a real Joomla site with a real session. Onthos is a
 * Super User tool whose actions are destructive by design, so the assertions that matter most are the
 * negative ones: a request that should be refused is asserted refused AND without effect.
 *
 * Tests that consume a fixture (uninstall it, adopt it…) call {@see consumesFixtures()}; the next test
 * class re-provisions the site before it starts.
 */
abstract class AbstractE2ETestCase extends TestCase
{
	/**
	 * Product bugs this suite has found and not yet seen fixed, keyed by a short id.
	 *
	 * A test blocked by one calls knownBug('<id>') and is SKIPPED with the diagnosis below, rather than
	 * asserting today's broken behaviour as correct. This list is the one switch:
	 *
	 * - When a bug is fixed, delete its entry. Every test that references it then runs again — and a
	 *   leftover knownBug() call naming a deleted id FAILS, so none can linger unnoticed.
	 * - To check whether a bug is still there without editing anything, run the suite with
	 *   ONTHOS_E2E_IGNORE_KNOWN_BUGS=1: nothing is skipped, and each test shows the real behaviour.
	 *
	 * Every diagnosis was confirmed against a real site, not inferred.
	 */
	protected const KNOWN_BUGS = [
		'noxmlmanifest-never-reported' => 'Extension::init() sets $manifestPath from getManifestXMLPath(), which returns '
			. 'NULL when the manifest file does not exist; NoXMLManifest::doTest() returns false whenever the path is '
			. 'NULL. So the one situation the issue exists for — the manifest is gone — can never be reported.',
		'wrongparent-never-reported'   => "WrongParent::doTest() returns false unless the extension's type IS 'package' "
			. "(`type !== 'package'` looks inverted), but AdoptionHelper::hasWrongPackageId() is only ever true for a "
			. 'package\'s CHILDREN. The `isCore() === null` half of the guard can never be true either (isCore() '
			. 'returns bool). An extension claimed by one package but assigned to another is never reported.',
		'failed-uninstall-reported-as-success' => 'UninstallTrait::joomlaUninstall() and uninstall() ignore the return value '
			. "of com_installer's ManageModel::remove(), which reports a refusal (locked, protected, blocked by the "
			. "package, the extension's own script) by queueing a message and returning false. ItemsController::"
			. 'doUninstall() counts the extension as uninstalled regardless, so the user sees Joomla\'s refusal AND '
			. '"Uninstalled one extension."',
		'blockchilduninstall-not-removed' => 'UninstallTrait::unblockChildUninstallInPackage() reads '
			. '$package->getManifestPath(), which Extension::init() has rebased to a path RELATIVE to JPATH_ROOT '
			. '(administrator/manifests/packages/…). @is_file() resolves it against the working directory '
			. '(administrator/ in a back-end request), finds nothing, and returns silently. The <blockChildUninstall> '
			. 'tag stays, and Joomla still refuses to uninstall the child.',
		'forced-uninstall-leaves-api-folder' => "Component::populateExtensionPathsFromManifest() replaces the default "
			. 'folder list (which includes api/components/com_x) with folders read from the manifest, and adds '
			. 'api/components/com_x only when the manifest has an <api><files> section. Joomla creates that folder '
			. 'for every component, and a stale one makes the next installation of the component an "update" that '
			. 'silently skips its install SQL.',
		'forced-uninstall-leaves-categories' => 'UninstallTrait::removeComponentCategories() calls $table->delete($id) on '
			. 'a Category Table that was never load()ed. Category tracks assets and computes the asset name from the '
			. "loaded row ('.category.0'), Asset::loadByName() finds nothing, and delete() returns false. The return "
			. "value is ignored. The category's asset is then removed along with the component's, leaving an "
			. 'orphaned category row behind while the uninstall reports success.',
		'core-directory-guard-never-matches' => 'ItemsModel::isCoreJoomlaDirectory() returns false for EVERY directory: '
			. '`!@file_exists($f) || !@is_file($f)` is true for any directory (the comment says "or is a file"; '
			. 'the negation of is_file is inverted). Were that fixed, `$root` is built as rtrim(normalised root . '
			. "'/') — a whitespace rtrim that keeps the slash — so `\$fileOrDir === \$root` and "
			. "str_starts_with(\$fileOrDir, \$root . '/') can never match either. Forced Uninstall of an "
			. 'extension whose manifest names a core folder (images, media, administrator…) deletes that whole '
			. "folder, including the site's own content in it.",
		'list-limit-all-shows-five'    => 'ItemsModel::getItems() paginates with `max(list.limit, 5)`. Choosing "All" '
			. '(limit 0) in the list limit drop-down therefore shows only the first 5 extensions, while the pagination '
			. 'footer claims every extension is on the page.',
	];

	protected static Configuration $config;

	protected static SiteProvisioner $fixtures;

	/**
	 * Surfers created during a test, keyed by role, so each test starts from clean sessions.
	 *
	 * @var array<string, Surfer>
	 */
	protected array $surfers = [];

	protected JoomlaSession $session;

	/**
	 * Size of the PHP error log when the test started. See assertNoNewOnthosPhpErrors().
	 */
	private int $phpErrorLogOffset = 0;

	/**
	 * Issue slug => en-GB label, read from the component's own language file.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $issueLabels = null;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		static::$config   = Configuration::getInstance();
		static::$fixtures = SiteProvisioner::getInstance();

		static::$fixtures->provisionIfConsumed();
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->session           = new JoomlaSession();
		$this->phpErrorLogOffset = $this->phpErrorLogSize();
	}

	protected function tearDown(): void
	{
		$this->surfers = [];

		parent::tearDown();
	}

	/**
	 * Skip this test because of a known product bug. See KNOWN_BUGS.
	 */
	protected function knownBug(string $id): void
	{
		if (!\array_key_exists($id, static::KNOWN_BUGS))
		{
			$this->fail(
				"knownBug('$id') names a bug that is no longer in KNOWN_BUGS. If it was fixed, remove this call."
			);
		}

		if (getenv('ONTHOS_E2E_IGNORE_KNOWN_BUGS'))
		{
			return;
		}

		$this->markTestSkipped("Known product bug [$id]: " . static::KNOWN_BUGS[$id]);
	}

	/**
	 * This test uninstalls, adopts or otherwise changes a fixture for good; re-provision before the next
	 * test class. Call it BEFORE the destructive request, so a failing assertion cannot skip it.
	 */
	protected function consumesFixtures(): void
	{
		static::$fixtures->markConsumed();
	}

	// -----------------------------------------------------------------------
	// Actors
	// -----------------------------------------------------------------------

	protected function guest(): Surfer
	{
		return $this->surfers['__guest'] ??= new Surfer(static::$config->getSiteUrl());
	}

	/**
	 * The one non-Super-User account: core.login.admin, plus core.manage and core.admin on com_onthos.
	 */
	protected function manager(): Surfer
	{
		if (isset($this->surfers['manager']))
		{
			return $this->surfers['manager'];
		}

		$surfer = new Surfer(static::$config->getSiteUrl());

		$this->session->loginBackend($surfer, static::$fixtures->username('manager'), static::$config->getUserPassword());

		return $this->surfers['manager'] = $surfer;
	}

	protected function superUser(): Surfer
	{
		if (isset($this->surfers['__super']))
		{
			return $this->surfers['__super'];
		}

		[$username, $password] = static::$config->getAdminCredentials();

		$surfer = new Surfer(static::$config->getSiteUrl());
		$this->session->loginBackend($surfer, $username, $password);

		return $this->surfers['__super'] = $surfer;
	}

	// -----------------------------------------------------------------------
	// Site access
	// -----------------------------------------------------------------------

	protected function db(): Database
	{
		static $db = null;

		return $db ??= new Database(static::$config);
	}

	protected function cli(): ContainerCli
	{
		static $cli = null;

		return $cli ??= new ContainerCli(static::$config);
	}

	protected function adminUrl(array $query = []): string
	{
		return 'administrator/index.php?' . http_build_query(array_merge(['option' => 'com_onthos'], $query));
	}

	protected function itemUrl(int $extensionId, array $query = []): string
	{
		return $this->adminUrl(array_merge(['view' => 'item', 'id' => $extensionId], $query));
	}

	/**
	 * The extension_id of a fixture extension, by element.
	 */
	protected function fixtureId(string $element): int
	{
		return static::$fixtures->extensionId($element);
	}

	/**
	 * A fixture's #__extensions row, or null when there is none.
	 */
	protected function extensionRow(int $extensionId): ?array
	{
		return $this->db()->row('SELECT * FROM `#__extensions` WHERE `extension_id` = :id', ['id' => $extensionId]);
	}

	/**
	 * Get a valid anti-CSRF token for a surfer the way a browser would: from a rendered page.
	 *
	 * The back-end home page carries one (in the user menu's logout link) for any account that may log
	 * into the back-end at all, so this works for actors Onthos itself refuses.
	 */
	protected function tokenFor(Surfer $surfer): string
	{
		return $surfer->fetchToken('administrator/index.php');
	}

	/**
	 * POST a task to Onthos, as the toolbar button or the issue's fix form would.
	 *
	 * @param   Surfer             $surfer  A logged-in back-end surfer.
	 * @param   string             $task    e.g. 'items.publish', 'item.fix'.
	 * @param   array              $data    Extra form fields: cid, id, issue, action, redirect…
	 * @param   string|false|null  $token   null: the surfer's real token; false: no token; a string:
	 *                                      that token instead (e.g. a forged one).
	 * @param   array              $headers Extra request headers (e.g. a Referer).
	 */
	protected function postTask(Surfer $surfer, string $task, array $data = [], $token = null, array $headers = []): Response
	{
		$token ??= $this->tokenFor($surfer);
		$data    = array_merge(['option' => 'com_onthos', 'task' => $task], $data);

		if ($token !== false)
		{
			$data[$token] = 1;
		}

		return $surfer->post('administrator/index.php', $data, $headers);
	}

	/**
	 * POST a list task for some extensions and follow the redirect with the same surfer, so the message
	 * Onthos left in that session is on the returned page.
	 */
	protected function runListTask(Surfer $surfer, string $task, array $extensionIds, array $data = []): Response
	{
		$response = $this->postTask($surfer, $task, array_merge(['cid' => $extensionIds], $data));

		return $this->followRedirect($surfer, $response);
	}

	/**
	 * The issues Onthos reports on an extension's page, as issue slugs ('leftover', 'orphaned'…).
	 *
	 * Read from the page, not from any class: each issue renders as an <h4> carrying its label, and the
	 * label is mapped back to its slug through the component's own en-GB language file.
	 *
	 * @return  string[]
	 */
	protected function reportedIssues(int $extensionId, ?Surfer $surfer = null): array
	{
		$response = ($surfer ?? $this->superUser())->get($this->itemUrl($extensionId));

		$this->assertStatus(200, $response, "The extension's page did not render.");

		$bySlug   = $this->issueLabels();
		$byLabel  = array_flip($bySlug);
		$reported = [];

		if (preg_match_all('#<h4 class="[^"]*">\s*<span class="[^"]*" aria-hidden="true"></span>\s*(.*?)\s*</h4>#s', $response->body, $matches))
		{
			foreach ($matches[1] as $label)
			{
				$label = html_entity_decode(trim($label), ENT_QUOTES | ENT_HTML5);

				if (isset($byLabel[$label]))
				{
					$reported[] = $byLabel[$label];
				}
			}
		}

		sort($reported);

		return $reported;
	}

	/**
	 * The severity CSS class of each issue on an extension's page, keyed by issue slug.
	 *
	 * The item page colours each issue's heading by severity (see tmpl/item/default_issues.php):
	 * text-danger for alert/critical/error, "text-warning fw-semibold" for warning, text-warning for
	 * notice, text-info for info, text-muted for debug.
	 *
	 * @return  array<string, string>
	 */
	protected function reportedIssueClasses(int $extensionId, ?Surfer $surfer = null): array
	{
		$response = ($surfer ?? $this->superUser())->get($this->itemUrl($extensionId));

		$this->assertStatus(200, $response, "The extension's page did not render.");

		$byLabel = array_flip($this->issueLabels());
		$classes = [];

		if (preg_match_all('#<h4 class="([^"]*)">\s*<span class="[^"]*" aria-hidden="true"></span>\s*(.*?)\s*</h4>#s', $response->body, $matches, PREG_SET_ORDER))
		{
			foreach ($matches as [, $class, $label])
			{
				$label = html_entity_decode(trim($label), ENT_QUOTES | ENT_HTML5);

				if (isset($byLabel[$label]))
				{
					$classes[$byLabel[$label]] = $class;
				}
			}
		}

		return $classes;
	}

	/**
	 * The extension ids listed on an Items page, read from the row checkboxes.
	 *
	 * @return  int[]
	 */
	protected function listedIds(Response $response): array
	{
		preg_match_all('#name="cid\[\]" value="(\d+)"#', $response->body, $matches);

		return array_map('intval', $matches[1]);
	}

	/**
	 * Follow a redirect WITH THE SAME SURFER, so the message Joomla left in that session is rendered.
	 */
	protected function followRedirect(Surfer $surfer, Response $response): Response
	{
		$this->assertTrue($response->isRedirect(), "Expected a redirect.\n" . $response->summary());

		return $surfer->get((string) $response->getLocation());
	}

	/**
	 * Poll until $condition returns true, or fail.
	 *
	 * Needed whenever a test edits a file inside the site. The web root is a bind mount, and on a macOS
	 * or Windows host PHP-FPM inside the container can go on seeing the old file for a moment after the
	 * host has written the new one. So edits are confirmed by observing the site, never assumed.
	 */
	protected function waitUntil(callable $condition, string $what, float $timeoutSeconds = 15.0): void
	{
		$deadline = microtime(true) + $timeoutSeconds;

		do
		{
			if ($condition())
			{
				$this->addToAssertionCount(1);

				return;
			}

			usleep(250000);
		}
		while (microtime(true) < $deadline);

		$this->fail(sprintf('Timed out after %.0fs waiting until %s.', $timeoutSeconds, $what));
	}

	/**
	 * The system messages a page carries, by severity: ['danger' => ['…'], 'success' => ['…']].
	 *
	 * Joomla 4+ does not render the message queue as HTML. It hands it to its JavaScript as JSON, under
	 * `joomla.messages` in the page's `joomla-script-options` block, and the browser draws the alerts.
	 * A test that searched the markup for an alert would find nothing, and a refusal would look like a
	 * silent success.
	 *
	 * @return  array<string, string[]>
	 */
	protected function systemMessages(Response $response): array
	{
		if (!preg_match('#<script[^>]*class="joomla-script-options[^"]*"[^>]*>(.*?)</script>#s', $response->body, $match))
		{
			return [];
		}

		$options  = json_decode($match[1], true);
		$messages = [];

		foreach ((array) ($options['joomla.messages'] ?? []) as $batch)
		{
			foreach ((array) $batch as $type => $texts)
			{
				$messages[$type] = array_merge($messages[$type] ?? [], array_values((array) $texts));
			}
		}

		return $messages;
	}

	/**
	 * Every system message on a page, whatever its severity, as one list.
	 *
	 * @return  string[]
	 */
	protected function allSystemMessages(Response $response): array
	{
		return array_merge(...array_values($this->systemMessages($response)) ?: [[]]);
	}

	/**
	 * The en-GB text of a language key, straight from the component's shipped language file.
	 */
	protected function languageString(string $key): string
	{
		$strings = $this->componentLanguageStrings();

		$this->assertArrayHasKey($key, $strings, "No language string $key in com_onthos.ini.");

		return $strings[$key];
	}

	// -----------------------------------------------------------------------
	// Assertions. Each carries the response summary into the failure message: a bare "200 is not 403"
	// says nothing about which of session, ACL fixture, route or controller broke.
	// -----------------------------------------------------------------------

	protected function assertStatus(int $expected, Response $response, string $message = ''): void
	{
		$this->assertSame($expected, $response->code, trim($message . "\n" . $response->summary()));
	}

	/**
	 * Assert that the request was refused.
	 *
	 * Joomla refuses in more than one shape and all of them count:
	 *
	 *   - an error page — 401, 403 or 404 from an uncaught exception carrying that code, or any error
	 *     status whose page says the user lacks permission (Onthos' Dispatcher throws its "not
	 *     authorised" exception with code 500);
	 *   - a redirect carrying a message. BaseController::checkToken() does NOT throw on a bad token: it
	 *     enqueues JINVALID_TOKEN_NOTICE and redirects. The refusal is only visible by following the
	 *     redirect WITH THE SAME SURFER — the message lives in that session, and a fresh surfer would
	 *     find an empty queue and read the refusal as success.
	 *
	 * For a request that would change state this is necessary but not sufficient: also assert that the
	 * change did not happen. That is the claim that matters, and it cannot drift with a language string.
	 */
	protected function assertRefused(Surfer $surfer, Response $response, string $message = ''): void
	{
		$context = trim($message . "\n" . $response->summary());

		if (\in_array($response->code, [401, 403, 404], true))
		{
			$this->addToAssertionCount(1);

			return;
		}

		if ($response->code >= 400 && $this->bodyLooksLikeRefusal($response->body))
		{
			$this->addToAssertionCount(1);

			return;
		}

		if ($response->isRedirect())
		{
			$landing = $surfer->get((string) $response->getLocation());

			$this->assertTrue(
				$this->bodyLooksLikeRefusal($landing->body),
				"The request redirected, but the page it redirected to carries no refusal message,\n"
				. "so this looks like the action succeeded.\n" . $context
			);

			return;
		}

		if ($response->code === 200 && $this->bodyLooksLikeRefusal($response->body))
		{
			$this->addToAssertionCount(1);

			return;
		}

		$this->fail("Expected the request to be refused, but it was not.\n" . $context);
	}

	protected function assertBodyContains(string $needle, Response $response, string $message = ''): void
	{
		// assertStringContainsString() would print the entire page as the haystack and bury the message.
		$this->assertTrue(
			str_contains($response->body, $needle),
			trim(sprintf('Expected the response body to contain "%s".', $needle) . "\n" . $message . "\n" . $response->summary())
		);
	}

	protected function assertBodyNotContains(string $needle, Response $response, string $message = ''): void
	{
		$this->assertFalse(
			str_contains($response->body, $needle),
			trim(sprintf('Expected the response body NOT to contain "%s".', $needle) . "\n" . $message . "\n" . $response->summary())
		);
	}

	/**
	 * Assert that nothing Onthos ran during this test wrote to the PHP error log.
	 *
	 * The site displays no errors (config/php.ini), so a warning or a fatal inside a request is
	 * otherwise invisible to a test that only looks at the page. Only lines naming a com_onthos file
	 * count: Joomla core noise is not this suite's business, and must not make it flaky.
	 */
	protected function assertNoNewOnthosPhpErrors(string $message = ''): void
	{
		$log = static::$config->getSiteRoot() . '/php-errors.log';

		clearstatcache(true, $log);

		if (!is_file($log) || filesize($log) <= $this->phpErrorLogOffset)
		{
			$this->addToAssertionCount(1);

			return;
		}

		$new   = (string) file_get_contents($log, false, null, $this->phpErrorLogOffset);
		$lines = array_filter(explode("\n", $new), static fn(string $l): bool => str_contains($l, 'com_onthos'));

		$this->assertSame([], array_values($lines), trim("Onthos wrote to the PHP error log.\n" . $message));
	}

	/**
	 * Does this body look like Joomla saying no?
	 *
	 * Primarily this looks at the SEVERITY of the system message, not its wording: Joomla queues a
	 * refusal as a warning or error and a success as a message or success, whatever the language (see
	 * systemMessages() for where it lives). The phrases are a backstop for refusals rendered as a full
	 * error page, each copied from Joomla's shipped en-GB joomla.ini rather than written from memory.
	 */
	protected function bodyLooksLikeRefusal(string $body): bool
	{
		$response       = new Response();
		$response->body = $body;

		if (array_intersect(['warning', 'danger', 'error'], array_keys($this->systemMessages($response))))
		{
			return true;
		}

		foreach (
			[
				// JINVALID_TOKEN_NOTICE
				'security token did not match',
				// JERROR_ALERTNOAUTHOR
				"you don't have permission to access this",
				"you don&#039;t have permission to access this",
			] as $needle
		)
		{
			if (stripos($body, $needle) !== false)
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * @return  array<string, string>  Issue slug => en-GB label.
	 */
	private function issueLabels(): array
	{
		if (self::$issueLabels !== null)
		{
			return self::$issueLabels;
		}

		self::$issueLabels = [];

		foreach ($this->componentLanguageStrings() as $key => $value)
		{
			if (preg_match('/^COM_ONTHOS_ISSUES_LBL_([A-Z]+)$/', $key, $match))
			{
				self::$issueLabels[strtolower($match[1])] = $value;
			}
		}

		return self::$issueLabels;
	}

	/**
	 * @return  array<string, string>
	 */
	private function componentLanguageStrings(): array
	{
		static $strings = null;

		return $strings ??= parse_ini_file(
			\dirname(__DIR__, 3) . '/component/backend/language/en-GB/com_onthos.ini',
			false,
			INI_SCANNER_RAW
		) ?: [];
	}

	private function phpErrorLogSize(): int
	{
		$log = static::$config->getSiteRoot() . '/php-errors.log';

		clearstatcache(true, $log);

		return is_file($log) ? (int) filesize($log) : 0;
	}
}
