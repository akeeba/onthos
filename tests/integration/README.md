# Onthos end-to-end tests

The Docker-based end-to-end suite under `tests/integration` is only available to Akeeba staff as it requires an internal version of `buildfiles` which contains the common code for these tests.

These tests drive a **real, disposable Joomla site over real HTTP**. The whole site (Apache, PHP-FPM and
MySQL) is stood up in Docker, provisioned from nothing, tested, and thrown away. You never configure a
site by hand, and a run that fails or crashes mid-way never leaves anything behind in an unknown state.

Nothing boots Joomla inside the PHPUnit process. The suite observes the site from outside, over HTTP
and over PDO, exactly as a browser would.

## Requirements

* **Docker** with the Compose plugin.
* **PHP CLI** (with the `curl`, `pdo_mysql` and `dom` extensions) and **PHPUnit 11**, installed
  globally (`composer global require phpunit/phpunit`) and on your `PATH`. PHPUnit is deliberately not
  a project dependency.
* **Phing** on your `PATH`, with `../buildfiles` checked out next to this repository, to build the
  package (`phing git`). Skip with `--skip-build` if `release/` already holds a current one — but see
  the warning under "Things worth knowing".
* `unzip`, plus `getcms` from the sibling `../buildfiles` checkout (run `composer install` there),
  used to resolve, download and extract Joomla.

## Quick start

```
tests/integration/docker/run.sh
```

That one command scrubs, brings the stack up, installs Joomla, builds and installs `pkg_onthos`,
provisions the fixtures, runs the suite, and tears the stack down — containers, network and the database
volume — however it ends: the suite finishing, a failed step, or Ctrl-C. Only `--keep-containers` and
`--no-tests` leave it up. After a passing run `docker/www/` is deleted too; after a failure it is left for
inspection, and the next run clears it. A full run takes about three minutes, most of it the suite itself.

The `php` and `web` images are not built here. They are the `akeeba-e2e/*` images every Akeeba E2E stack
shares, defined in the sibling `buildfiles` repository under `docker/e2e/` (see its `README.md`); `run.sh`
calls `../buildfiles/docker/e2e/images.sh ensure` for each before bringing the stack up. Onthos's own PHP
settings, `docker/config/php.ini`, are bind-mounted into the `php` container; Apache uses the shared image's
default vhost. A PHP extension the suite needs goes into that shared image, never into a project-local
Dockerfile.

To iterate, keep the stack up and re-run PHPUnit directly:

```
tests/integration/docker/run.sh --keep-containers
phpunit -c phpunit-integration.xml
phpunit -c phpunit-integration.xml --filter UninstallTest
php tests/integration/provision.php      # put the fixtures back
tests/integration/docker/run.sh --down   # tear it all down
```

While the stack is up the site is on <http://localhost:8150> (Super User `admin` / `test`). The ports
(8150, and 33313 for MySQL) were chosen to clear the sibling harnesses (Admin Tools, ATS, Akeeba Backup,
ARS, com_compatibility, DataCompliance, DocImport and Paddle), so this stack can be up alongside any of
them.

## Remote host

The whole suite can run on another machine over SSH instead: `run.sh --host=HOST`, `E2E_DOCKER_HOST` (environment or
`docker/.env`), or `e2e.docker.host` in your `build.properties`. `--host=local` forces this machine. Every run on the
host gets its own slot (staging tree, Compose project and ports), so any number can run at once, also from Git
worktrees. The Joomla package is downloaded there; this machine's `inbox/` is not sent. After a failed run the PHP
error log comes back into `tests/integration/remote-results/`. The host ports above apply to local runs only; a kept
remote stack prints its ports and the `ssh -L` command to reach it. There, run PHPUnit by re-running `run.sh` (with
`--skip-build` and, if you like, `--filter`); the direct `phpunit` commands above are for a local stack. Details and
host requirements: "Remote E2E hosts" in the sibling `buildfiles` repository's README.

`composer collect-known-core-issues` is not remote-capable: it drives the stack with `docker` on this machine, so it
always passes `--host=local` to `run.sh`.

## `run.sh` options

| Option | Effect |
|---|---|
| `-j`, `--joomla=V` | Override `JOOMLA_VERSION` for this run (`6`, `6.1`, `6.1.3`) |
| `-p`, `--php=V` | Override `PHP_VERSION` for this run (`8.1` … `8.5`) |
| `--matrix` | Run once per Joomla/PHP pair in the committed `JOOMLA_MATRIX` (see below) |
| `-f`, `--filter=NAME` | Passed through to PHPUnit |
| `--skip-build` | Don't run `phing git`; install the newest package in `release/` |
| `--no-tests` | Provision the site but don't run the suite (leaves it up) |
| `--keep-containers` | Leave the stack running afterwards |
| `--down` | Tear everything down and exit |
| `--host=HOST` | Run on `HOST` over SSH, or `local`; see "Remote host" |
| `--slot=N` | With `--down` or a repeat run on a remote host: which kept slot |

`run.sh` refuses a Joomla or PHP version outside the supported range **before touching Docker**. It
reads both ranges from `component/script.onthos.php`, the same file the installer enforces them from, so
the two cannot drift apart. `composer.json` (`require.php`, `extra.akcompat.limit`) is the canonical
declaration; the unit suite's `VersionLimitsDeclarationTest` checks that every copy agrees with it.

## The version matrix

```
tests/integration/docker/run.sh --matrix
```

The Joomla/PHP environments are **committed, not configured**. `JOOMLA_MATRIX` lives in
`docker/e2e/matrix` of the sibling `buildfiles` repository, shared by every Joomla project, and is
currently:

| Joomla | PHP | |
|---|---|---|
| 5.4 | 8.1 | The oldest Joomla and PHP this project supports |
| 6 | 8.5 | The latest stable Joomla 6 (`6` resolves to it) on the newest PHP |

They are deliberately not in `env.dist` or `.env`: `.env` is git-ignored and copied once, so anything in
it goes stale and differs between machines. `run.sh` sources the committed files after `.env`, so a
stale `.env` cannot shadow them. For a one-off, use `run.sh --joomla=6.0 --php=8.3`; to change what
everybody tests, edit the committed file and let `audit-e2e-matrix` check the result.

The day-to-day run (no flags) is the last row. Why the pairs are there:

* **5.4 on 8.1** is the supported floor on both axes: `$minimumJoomla` 5.4.0, `$minimumPhp` 8.1.0. The only
  way to run PHP below 8.3, since Joomla 6 requires 8.3. On Joomla 5.4 `createQuery()` exists only on the
  concrete driver, not on `DatabaseInterface` (the reason `Helper\DbQuery` exists).
* **6 on 8.5** is the latest release on the newest `php:*-fpm` image; Onthos itself allows `<8.7`. When PHP
  8.6 ships, update the shared matrix (see the `audit-e2e-matrix` skill).

Why the Joomla axis matters more for Onthos than for most extensions:

* **Onthos reasons about Joomla's own internals.** Its list of core extensions is a static file
  (`joomla_extensions.json`), it reads core manifests, and it drives com_installer's `ManageModel` and
  `DatabaseModel` and the component installer adapter's protected menu methods (Rebuild Menu) through
  reflection. Any of that can change in a Joomla minor release.
  `IssueDetectionTest::testNoCoreExtensionOfAFreshSiteIsFlaggedAsNeedingAFix` is the canary: on each
  version, no core extension of a freshly installed site may be flagged warning-or-above. Only 5.4 and the
  latest 6 are run by default, so use `--joomla=6.0` to chase a problem on an interior release.
* **Joomla's uninstall and install behaviour is what the uninstall tests observe** (what it refuses,
  at which message level, which folders it leaves behind).

Be honest about what a green run proves: **a green single-version run says little** about the other
version. Run `--matrix` before a release.

## Known product bugs

The suite found defects that it now **skips** rather than asserting as correct. They are listed, with
full diagnoses, in `AbstractE2ETestCase::KNOWN_BUGS`. That list is the single switch:

* A blocked test calls `$this->knownBug('<id>')` and is skipped with the diagnosis as its message.
* When a bug is fixed, delete its entry. Every test that references it then runs again, and a leftover
  `knownBug()` call naming a deleted entry **fails**, so none can linger.
* `ONTHOS_E2E_IGNORE_KNOWN_BUGS=1 phpunit -c phpunit-integration.xml` runs everything regardless, to see
  whether a bug is still there. **Careful:** with the skips off, the Forced Uninstall core-folder test
  really does delete the site's `images/` folder. That is harmless on the disposable site, and it is
  exactly the bug.

The access-control and anti-CSRF tests were checked against a copy of the site with the Dispatcher's
Super User check and the controllers' `checkToken()` calls deleted: every refusal test goes red, except
two uninstall cases that Joomla's own installer permission check still refuses (a genuine second line of
defence). The layout-traversal test went red against a package built before the fix it guards.

## How it fits together

| Piece | What it does |
|---|---|
| `docker/run.sh` | The one-shot orchestrator described above |
| `docker/docker-compose.yml` | `db` (MySQL), `php` (PHP-FPM + Joomla CLI), `web` (Apache → FastCGI), on the shared `akeeba-e2e/*` images |
| `docker/config/php.ini` | The site's PHP settings, bind-mounted into the `php` container |
| `assets/e2e-provision.php` | Runs **inside** the container: builds, installs and then damages the fixture extensions; creates the ACL user; writes a JSON manifest |
| `src/SiteProvisioner.php` | Host-side façade over the provisioner; hands fixtures to tests by name; re-provisions after tests that consume fixtures |
| `src/Engine/Surfer.php` | cURL client with a cookie jar, token extraction, and redirects captured rather than followed |
| `src/Engine/Database.php` | PDO access to the site's database, for observing (and, sparingly, seeding) |
| `src/AbstractE2ETestCase.php` | Base class: actors, task helpers, reading issues off a page, refusal assertions, `KNOWN_BUGS` |

Things worth knowing before you change any of it:

**Build the package; don't reuse an old one.** `--skip-build` installs whatever is newest in `release/`.
A stale package silently tests old code — during development a months-old package made the
layout-traversal test fail, because it predated the fix.

**Fixtures are consumed.** Most of what Onthos does destroys its target. A test that uninstalls, adopts
or re-parents a fixture calls `consumesFixtures()`; the next test class (and, in the destructive classes,
the next test) re-provisions first. Provisioning takes about two seconds. A class that consumes nothing
pays nothing.

**Every fixture is installed with Joomla's own `extension:install` console command**, then damaged in
one way. Not with an in-process `Installer::install()`: in the provisioner (which never runs the console
application) that skipped a component's install SQL while reporting success.

**Joomla leaves `api/components/com_x` behind** for every component, and a stale one turns the next
install into an "update" that runs no install SQL. The provisioner removes it; Onthos' Forced Uninstall
does not (a known bug).

**Joomla's system messages are not in the HTML.** Joomla 4+ passes the message queue to its JavaScript
as JSON (`joomla.messages` in the `joomla-script-options` block) and draws the alerts in the browser.
`systemMessages()` reads them from there. Note that Joomla reports some installer refusals (e.g. "is
locked and cannot be uninstalled") at *info* level, not as errors.

**A low-privilege dashboard carries its anti-CSRF token only in the script options** (`csrf.token`),
which `Surfer::getFormToken()` also reads.

**Edits to files inside the site are confirmed, never assumed.** The web root is a bind mount, and on a
macOS or Windows host PHP-FPM can see the old file for a moment. `VersionLimitsTest` edits the installed
`VersionLimits.php` and `waitUntil()`s the site behaves differently, both ways.

**PHP warnings are logged, not displayed.** `assertNoNewOnthosPhpErrors()` checks
`docker/www/php-errors.log` for lines naming a com_onthos file.

## The fixtures

`SiteProvisioner` hands these out by name: `fixtureId('e2etoggle')`, `username('manager')`.

**The account.** Onthos refuses everyone who is not a Super User. The one other account, `manager`,
holds everything short of that: `core.login.admin`, and `core.manage`, `core.admin` and `core.options`
on com_onthos. `HarnessTest` asserts what the site's **own** `authorise()` reported for it.

**The extensions.** Each exists because some assertion turns on it.

| Fixture | Defect given to it | Used by |
|---|---|---|
| `plg_system_e2etoggle` | none | toggles, refusals, redirects, layout tests |
| `plg_system_e2ejuninstall` | none | Standard Uninstall |
| `plg_system_e2eprotected` | protected + locked | NonCoreProtected/Locked; Unprotect and Uninstall |
| `plg_system_e2enoscript` | its script refuses uninstallation | Remove Script and Uninstall |
| `plg_system_e2eupdates` | canonical update site disabled | DisabledUpdateSite + its fix |
| `plg_system_e2ewrongsite` | update site points elsewhere | WrongUpdateSite |
| `plg_system_e2edamaged` | media, language file, script deleted | MissingMedia, MissingLanguage, NoScript |
| `plg_system_e2enomanifest` | XML manifest deleted | NoXMLManifest (known bug) |
| `plg_system_e2epartial` | one of two declared files deleted | PartiallyInstalled |
| `plg_system_e2eleftover` | a row with no files | Leftover; Forced Uninstall |
| `plg_system_e2ediscovered` | files present, row `state = -1` | Discovered; Forced Uninstall |
| `pkg_e2epkg` → `e2echild`, `e2estray` | `e2echild` detached; `e2estray` re-parented to `pkg_e2eother` | Orphaned + adopt fix; WrongParent (known bug) |
| `pkg_e2eother` → `e2eotherchild` | none | a real "wrong" package; Forced Uninstall of a package |
| `pkg_e2eblock` → `e2eblocked` | `<blockChildUninstall>` | Unprotect and Uninstall (known bug) |
| `com_e2ecomp` | none (a table, admin menu) | Rebuild Menu; MissingTables (table dropped by the test) |
| `com_e2eforced` | a category, a custom field + value (via Joomla's Tables, so with assets) | Forced Uninstall of a component |
| `mod_e2emod` | two extra instances | Forced Uninstall of a module |
| `files_e2ecoredir` | its manifest names the core `images` folder | Forced Uninstall must not touch core folders (known bug) |

Plus two sentinel templates for the layout-traversal tests, and `images/e2e-site-content.txt`, standing
for an administrator's own uploads.

Every standalone third-party extension without an update site is reported as **Orphaned** — by design:
Onthos cannot tell who it belongs to. `IssueDetectionTest` includes it in its expectations.

## Writing tests

Test classes go in `src/Tests/`, namespace `Akeeba\Onthos\IntegrationTest\Tests`, extending
`AbstractE2ETestCase`.

- **Assert the refusal and the absence of its effect.** `assertRefused()` says the response was not a
  success; also assert the `#__extensions` row (or files) are unchanged. A message can be reworded; a row
  that was not deleted cannot be faked.
- **Guard against a vacuous "unchanged".** If the fixture is already gone, "before == after" proves
  nothing; assert it exists first.
- **Pass the surfer to `assertRefused()`.** A bad anti-CSRF token does not throw: Joomla queues a
  message and redirects, and the message lives in *that* session.
- **Make sure the test could fail.** Pair every refusal with the allowed actor doing the same thing.
- **Call `consumesFixtures()` before a destructive request**, so the next class gets fresh fixtures.
- **Surface suspected bugs, don't encode them.** Add an entry to `KNOWN_BUGS` and call `knownBug()`.
