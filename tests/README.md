# Onthos test suites

Two suites. The split between them is deliberate.

| Suite | Config | Location | Needs | Speed | Answers |
|---|---|---|---|---|---|
| **Unit** | `phpunit.xml` | `UnitTest/` | PHP + PHPUnit only | about a second | is this logic correct in isolation? |
| **Integration (E2E)** | `phpunit-integration.xml` | `tests/integration/` | Docker | about three minutes per Joomla/PHP pair | does the real site, over real HTTP, do what it should, and refuse what it should? |

> The unit suite lives in `UnitTest/` at the **repository root**, not under `tests/`. `tests/` holds only
> the integration suite. This matches the layout of com_compatibility, ARS, ATS and Admin Tools.

**There is deliberately no middle tier.** A harness that boots Joomla's classes but not Joomla's request
lifecycle tests neither isolation nor interaction, while looking like it tests both.

Neither suite adds a PHPUnit dependency to `composer.json`. Both use PHPUnit 11 installed globally
(`composer global require phpunit/phpunit`) and on your `PATH`.

## Unit suite (`UnitTest/`)

```sh
phpunit                               # phpunit.xml is picked up automatically
phpunit --filter VersionLimits
phpunit UnitTest/Library/Issues       # a directory
```

It boots **no** Joomla and touches **no** database. `UnitTest/bootstrap.php` registers a PSR-4 autoloader,
loads a small set of guarded Joomla symbol stubs (`UnitTest/Stubs/joomla-stubs.php`; read its header
before adding to it), and points the `JPATH_*` constants at a disposable per-run folder where tests create
real files and symlinks. The table-extraction tests need php-sql-parser, so they are skipped until
`composer install` has populated `component/backend/vendor`.

What it covers:

- **Version limits.** `VersionLimits`: the inclusive minimum and exclusive maximum, and refusal messages
  that name the reason.
- **Declared ranges agree.** `composer.json`, `script.onthos.php` and `VersionLimits` declare the same PHP
  and Joomla range.
- **Path helpers.** Normalising, rebasing and filtering paths; `fileReallyExists()` with plain, missing,
  and absolute or relative, working or broken, symlinks.
- **Table extraction** from install SQL.
- **Issue detectors.** Every detector that needs no database, each with a positive and a negative case,
  and the severities that change for core extensions.
- **AbstractIssue.** `fix()` only ever reaches `onFix<Action>` methods and refuses anything else with a
  500; verdicts are cached.
- **IssueManager.** Issues are found by short name in any case or by full class name; Leftover takes
  priority over Orphaned.
- **Core extension list.** `joomla_extensions.json` is well formed, and a site newer than the list does
  not get its current core extensions reported as obsolete.
- **Guards.** Every component PHP file has a `_JEXEC` guard.

Target PHP: the highest version satisfying `composer.json`'s `require.php` (`<8.7`, so 8.6). 8.6 is not
available on the development machine yet, so the suite has been run on 8.5.

## Integration suite (`tests/integration/`)

```sh
tests/integration/docker/run.sh                    # provision, test, tear down
tests/integration/docker/run.sh --keep-containers  # leave it up to iterate
tests/integration/docker/run.sh --matrix           # every supported Joomla/PHP edge
```

**Read [`tests/integration/README.md`](integration/README.md) before adding or changing tests.** It is
the reference for the harness, the fixtures, the version matrix and why it contains what it does.

## Skipped tests are known product bugs

Both suites **skip** tests that fail because of a genuine product defect, with the diagnosis as the
skip message, rather than asserting broken behaviour as correct.

- Unit suite: each such test calls `$this->knownBug('<diagnosis>')` (`UnitTest/Stubs/KnownBugTrait.php`).
  Remove the call once the bug is fixed. `ONTHOS_UNIT_IGNORE_KNOWN_BUGS=1 phpunit` runs them anyway.
- E2E suite: centralised in `AbstractE2ETestCase::KNOWN_BUGS`. Delete the entry once the bug is fixed;
  a leftover `knownBug()` call naming a deleted entry fails. `ONTHOS_E2E_IGNORE_KNOWN_BUGS=1` runs them
  anyway.

A successful run of either suite therefore ends in `OK, but some tests were skipped!`.

## Conventions

- Namespaces: `Akeeba\Onthos\UnitTest\…` mirroring the source tree, and
  `Akeeba\Onthos\IntegrationTest\Tests\…`.
- The standard file header, and `defined('_JEXEC') || die;` after the namespace, like every other PHP
  file here.
- PHPUnit 11 **attributes** (`#[CoversClass]`, `#[DataProvider]`), never annotations.
- **Test names state the claim**, not the mechanics.
- **Confirm expected output empirically** before hard-coding it. Run the real code and look.
- **Check that a new test can fail.** For a regression test, revert the fix and watch it go red.
