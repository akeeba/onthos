# CLAUDE.md

## Project Overview

- Access is strictly limited to Super Users (hardcoded in the Dispatcher).
- Composer's `vendor-dir` is `component/backend/vendor`, not the default `vendor/`.

## Build Commands

Build uses **Phing** with shared build infrastructure imported from `../buildfiles/phing/common.xml`, so the `buildfiles` repository must be checked out as a sibling directory.

```bash
phing update-core-ext  # Regenerate src/joomla_extensions.json and src/joomla_tables.json (canonical core extension and core table lists — generated, do not hand-edit)
```

## Tests

See `tests/README.md`. Unit tests: `phpunit` (config `phpunit.xml`, tests in `UnitTest/`, no Joomla needed). End-to-end tests against a disposable Dockerized Joomla site: `tests/integration/docker/run.sh` (add `--matrix` before a release; details in `tests/integration/README.md`). PHPUnit 11 is installed globally, never as a project dependency. There are no linting tools configured.

## Key conventions

- Issue severity levels reuse PSR-3 `LogLevel` names with project-specific meanings: emergency/alert = must fix, warning = recommended fix, info = optional, debug = uncertain.
- All PHP files start with `defined('_JEXEC') || die;`
- Copyright header: `@copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd`
- License header: `@license GNU General Public License version 3, or later`
- `@since` version tags on classes and methods
- CSS is written as SCSS in `component/media/css/backend.scss` and compiled to `backend.css` — never edit the `.css` directly, it gets overwritten
