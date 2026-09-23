# Testing

`tests/README.md` and `tests/integration/README.md` describe the suites themselves. This file is the
working knowledge that is easy to get wrong.

PHPUnit 11 is installed **globally**, never as a project dependency. There are no linting tools.

## Unit suite

```bash
phpunit                       # config phpunit.xml, tests in UnitTest/
phpunit --filter SomeTest
```

No Joomla! is booted. `UnitTest/bootstrap.php` defines the `JPATH_*` constants against a disposable
temp directory and registers a PSR-4 autoloader; `UnitTest/Stubs/joomla-stubs.php` supplies the handful
of CMS symbols the code under test references.

- **Adding a class that references a new CMS symbol means adding a stub.** Guard every declaration with
  `class_exists(..., false)` so a real Joomla! always wins, and keep the stub inert — see the rules in
  the file's own docblock.
- A growing stub set is a signal that the class wants a seam, or that the test belongs in the E2E suite.
- `UnitTest/Stubs/FakeExtension.php` is a configurable `ExtensionInterface` for exercising the issue
  detectors without a database.

## End-to-end suite

A real Joomla! site in Docker, driven over HTTP and PDO from the host.

```bash
tests/integration/docker/run.sh                    # scrub, install, build, provision, test, tear down
tests/integration/docker/run.sh --keep-containers  # leave it up to iterate against
tests/integration/docker/run.sh --matrix           # every supported Joomla/PHP pair; before a release
tests/integration/docker/run.sh --down             # tear down
```

While the stack is up:

```bash
phpunit -c phpunit-integration.xml --filter SomeTest
php tests/integration/provision.php     # restore fixtures a test consumed
docker exec onthos-e2e-db-1 mysql -uroot -proot onthose2e   # table prefix e2e_
```

Site: <http://localhost:8150>, Super User `admin` / `test`. Ports are bound to `127.0.0.1` only.

### The one that will catch you out

**Editing component source does not change the E2E site.** The site runs the *installed* package.
`run.sh` rebuilds (`phing git`) and reinstalls; a bare `phpunit -c phpunit-integration.xml` tests
whatever was installed last. A "verification" run after a source edit, without a rebuild, proves
nothing.

To iterate on component code, re-run `run.sh --keep-containers`. To iterate on *test* code only, the
bare `phpunit` call is correct and much faster.

### PHP's stat cache is the other one

The site is changed by the web server, in another process and another container. PHP's stat cache in the
*test* process knows nothing about that, so a test which looks at a path **before** a request — the usual
"is the fixture really there?" guard — goes on seeing that answer afterwards, and reports a file the
request deleted as still being there. It reads exactly like a product bug, and it cost an afternoon once.

`Engine\Surfer::send()` calls `clearstatcache(true)` after every request, so this is handled. Anything
which reaches the site by another route must do the same.

### Fixtures

`tests/integration/assets/e2e-provision.php` builds every fixture extension and then damages it in one
specific way. Its first section removes all traces of a previous run.

**A new fixture must be added to those cleanup lists.** Otherwise its folder survives, Joomla! treats
the next installation as an *update*, and an update runs no install SQL — so the fixture's tables
silently never appear. That is the mechanism behind known issue #8, and it will look like your test is
broken rather than your fixture.

Fixture extension IDs are looked up by element through `$this->fixtureId('...')`, which reads a manifest
the provisioner writes. A missing entry throws with a list of what it does know.

Adding a fixture is four edits, and forgetting any one of them wastes an afternoon: the builder
(`pluginSource()` and friends), the `$fixture*` list it is installed from, the cleanup list at the top,
and the damage applied after installation.

`IssueDetectionTest::provideFixtures()` asserts the **exact** set of issues each fixture is reported
with. So turning a detector on, or widening one, changes that matrix — and the change is the review:
if a fixture gains an issue you did not intend, the detector is wrong, not the matrix. Check
`testNoCoreExtensionOfAFreshSiteIsFlaggedAsNeedingAFix` too; it passes only while nothing on a clean
site is reported above *debug*.

### Known-broken behaviour

A test for a bug that is not fixed yet is skipped, not deleted: `knownBug('...')` in the unit suite, the
`KNOWN_BUGS` map in `tests/integration/src/AbstractE2ETestCase.php` for E2E. Delete the entry when the
bug is fixed — that is what turns the test back on. Run with the skips disabled to check:

```bash
ONTHOS_UNIT_IGNORE_KNOWN_BUGS=1 phpunit
ONTHOS_E2E_IGNORE_KNOWN_BUGS=1 phpunit -c phpunit-integration.xml
```

## Proving a regression test can fail

A test that cannot fail is worth nothing. After writing one, **temporarily revert the fix, rebuild, and
re-run**; confirm the failure message is the one you expect, then restore.

During the 2026-09 security work this caught a fatal introduced by the fix itself, a test that passed
for the wrong reason, and two bugs nobody had reported. Budget the two minutes.

### Run both suites, and read what the unit suite asserts

A fix in `component/` can break the unit suite without touching the E2E suite, and the E2E run is long
enough to feel like proof on its own. It is not. Run `phpunit` as well, every time.

Read the unit tests around a bug before fixing it: a suite written *while* a bug was known describes
that bug as if it were the contract. `NoXMLManifestTest` asserted "an unknown manifest path is not the
same as a missing manifest: nothing to report" — which is the bug verbatim — and two of its three tests
passed for the wrong reason besides. Fixing the code turned that suite red, which is the suite working;
rewriting the assertions to the *correct* contract is part of the fix, not a separate concern.

Be aware that some of these experiments genuinely destroy the test site — dropping `#__users`, deleting
`libraries/src`. That is fine; `run.sh` rebuilds it from nothing.
