# CLAUDE.md

## Project Overview

Onthos is a Joomla 4.3+ administrator component for advanced extension introspection and management. It detects installation problems in extensions, proposes fixes, and can forcibly uninstall extensions that Joomla's native manager cannot handle.

- Access is strictly limited to Super Users (hardcoded in the Dispatcher).
- Composer's `vendor-dir` is `component/backend/vendor`, not the default `vendor/`.

## Build Commands

Build uses **Phing** with shared build infrastructure imported from `../buildfiles/phing/common.xml`, so the `buildfiles` repository must be checked out as a sibling directory.

```bash
phing git              # Build packages (no docs)
phing all              # Build everything (packages + ePub docs)
phing compile-css      # Compile SCSS to minified CSS
phing update-core-ext  # Regenerate src/joomla_extensions.json (canonical core extension list — generated, do not hand-edit)
```

There are no automated tests or linting tools configured for this project.

## Architecture

Extensions are constructed from `#__extensions` database rows and introspect the filesystem, XML manifests, database tables, and update sites.

Issue severity levels reuse PSR-3 `LogLevel` names with project-specific meanings: emergency/alert = must fix, warning = recommended fix, info = optional, debug = uncertain.

## Key conventions

- All PHP files start with `defined('_JEXEC') || die;`
- Copyright header: `@copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd`
- License header: `@license GNU General Public License version 3, or later`
- `@since` version tags on classes and methods
- Template files are in `tmpl/` (not `views/`)
- CSS is written as SCSS in `component/media/css/backend.scss` and compiled to `backend.css` — never edit the `.css` directly, it gets overwritten
