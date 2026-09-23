# CLAUDE.md

## Project Overview

- Access is strictly limited to Super Users (hardcoded in the Dispatcher).
- Composer's `vendor-dir` is `component/backend/vendor`, not the default `vendor/`.
- `security.md` and `known-issues.md` are gitignored working documents — edits to them produce no commits.

## Build Commands

Build uses **Phing** with shared build infrastructure imported from `../buildfiles/phing/common.xml`, so the `buildfiles` repository must be checked out as a sibling directory.

```bash
phing update-core-ext  # Regenerate src/joomla_extensions.json and src/joomla_tables.json (canonical core extension and core table lists — generated, do not hand-edit)
```

## Tests

See `tests/README.md`. Unit tests: `phpunit` (config `phpunit.xml`, tests in `UnitTest/`, no Joomla needed). End-to-end tests against a disposable Dockerized Joomla site: `tests/integration/docker/run.sh` (add `--matrix` before a release; details in `tests/integration/README.md`). PHPUnit 11 is installed globally, never as a project dependency. There are no linting tools configured.

- **Editing component source does not change the E2E site until the package is rebuilt and reinstalled.** `run.sh` does both; a bare `phpunit -c phpunit-integration.xml` tests the previously installed code.
- Iterate with `run.sh --keep-containers`, then `phpunit -c phpunit-integration.xml --filter X`; `php tests/integration/provision.php` restores consumed fixtures.
- Prove a new regression test can actually fail: temporarily revert the fix, rebuild, re-run.
- New E2E fixtures must be added to the cleanup lists near the top of `tests/integration/assets/e2e-provision.php`, or a leftover folder turns the next install into an "update" that silently skips install SQL.
- E2E database: `docker exec onthos-e2e-db-1 mysql -uroot -proot onthose2e` (table prefix `e2e_`).
- The unit suite boots no Joomla: add missing CMS symbols to `UnitTest/Stubs/joomla-stubs.php`, guarded with `class_exists(..., false)`.

## Key conventions

- Issue severity levels reuse PSR-3 `LogLevel` names with project-specific meanings: emergency/alert = must fix, warning = recommended fix, info = optional, debug = uncertain.
- All PHP files start with `defined('_JEXEC') || die;`
- Copyright header: `@copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd`
- License header: `@license GNU General Public License version 3, or later`
- `@since` version tags on classes and methods
- CSS is written as SCSS in `component/media/css/backend.scss` and compiled to `backend.css` — never edit the `.css` directly, it gets overwritten
- Private trait methods are NOT reachable from subclasses of the class that uses the trait — `FilesystemOperationsTrait` helpers called from `Extension` subclasses must be `protected`
- `Extension::getName()` uppercases `#__extensions.name` before `Text::_()`; assert on it case-insensitively
- LIKE patterns: `$db->quote($db->escape($value, true) . '%', false)` — `escape(…, true)` also escapes `%` and `_`
- User Actions Log strings go in `com_onthos.ini`, not `.sys.ini` (com_actionlogs only falls back to `.sys.ini` when `COM_ONTHOS` is missing from the `.ini`)
- Files no longer shipped are removed from existing installs via `Model\UpgradeModel::REMOVE_FROM_ALL_VERSIONS`
