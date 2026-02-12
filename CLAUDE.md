# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Onthos is a Joomla 4.3+ administrator component for advanced extension introspection and management. It detects installation problems in extensions, proposes fixes, and can forcibly uninstall extensions that Joomla's native manager cannot handle. Strictly limited to Super Users (hardcoded in the Dispatcher).

- **Namespace**: `Akeeba\Component\Onthos\Administrator`
- **PHP**: 8.1+
- **Composer dependency**: `greenlion/php-sql-parser` (vendor dir: `component/backend/vendor`)

## Build Commands

Build uses **Phing** with shared build infrastructure imported from `../buildfiles/phing/common.xml`.

```bash
# Install PHP dependencies
composer install

# Build packages (no docs)
phing git

# Build everything (packages + ePub docs)
phing all

# Compile SCSS to minified CSS
phing compile-css
# Or directly: sass component/media/css:component/media/css -s compressed

# Download latest Joomla core extensions JSON
phing update-core-ext
```

There are no automated tests or linting tools configured for this project.

## Architecture

This is a backend-only Joomla administrator component following standard Joomla 4 MVC. All source code lives under `component/backend/src/`.

### Two views, two controllers

- **Items** (list view) — lists all installed extensions with filtering, search, and issue indicators
- **Item** (single view) — shows full extension details, detected issues, and available actions

### Extension type system (`Library/Extension/`)

`ExtensionInterface` defines the contract. The base `Extension` class provides common behavior. Eight concrete subclasses handle type-specific logic: `Component`, `Module`, `Plugin`, `Template`, `Language`, `Library`, `Package`, `File`. Shared behaviors are in `Mixin/` traits (`FilesystemOperationsTrait`, `LanguageHandlingTrait`, `TablesHandlingTrait`).

Extensions are constructed from `#__extensions` database rows and introspect the filesystem, XML manifests, database tables, and update sites.

### Issue detection system (`Library/Issues/`)

`IssueInterface` defines issue detectors. Each detector is an invokable class that takes an `ExtensionInterface` and returns whether the issue exists. `IssueManager` orchestrates running all detectors against an extension.

Severity levels follow PSR-3 LogLevel (emergency/alert = must fix, warning = recommended fix, info = optional, debug = uncertain).

Each issue class provides: icon, label, description, severity, a details template, and a `fix()` method.

### Key conventions

- All PHP files start with `defined('_JEXEC') || die;`
- Copyright header: `@copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd`
- License header: `@license GNU General Public License version 3, or later`
- `@since` version tags on classes and methods
- Service provider in `services/provider.php` registers MVC factory and component with Joomla DI container, and loads Composer autoloader
- Template files are in `tmpl/` (not `views/`)
- Language strings in `language/en-GB/com_onthos.ini` and `com_onthos.sys.ini`
- CSS is written as SCSS in `component/media/css/backend.scss`, compiled to `backend.css`
- Joomla Web Asset Manager loads CSS via `joomla.asset.json`

### Helper classes (`Helper/`)

- `OnthosHelper` — UI utilities (published states, etc.)
- `AdoptionHelper` — extension adoption logic
- `PackageIDsHelper` — package ID utilities
- `UpdateSitesHelper` — update site management

### Core extensions data

`Library/CoreExtensions.php` and `src/joomla_extensions.json` contain the canonical list of Joomla core extensions, updated via `phing update-core-ext`.
