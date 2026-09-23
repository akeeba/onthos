# Conventions and traps

## House style

- Every PHP file starts with `defined('_JEXEC') || die;` — that exact spelling. `JexecGuardTest`
  enforces it across every file under `component/`.
- `@copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd`
- `@license GNU General Public License version 3, or later`
- `@since` version tags on classes and methods.
- Allman braces, tabs, one blank line before a `return`.
- CSS is SCSS in `component/media/css/backend.scss`, compiled to `backend.css`. **Never edit the `.css`**
  — a file watcher overwrites it.
- Issue severity reuses PSR-3 `LogLevel` names with project meanings: emergency/alert = must fix,
  warning = recommended, info = optional, debug = uncertain.

## Generated files — do not hand-edit

`component/backend/src/joomla_extensions.json` and `joomla_tables.json` come from
<https://github.com/nikosdion/joomla_core_extensions>. Refresh both with `phing update-core-ext`.

## Traps this codebase has actually sprung

### Private trait methods are not reachable from subclasses

`FilesystemOperationsTrait` is used by `Extension`. A `private` method from it is private *to
`Extension`*, so `File`, `Library` and the other subclasses cannot call it — and the failure is a fatal
at runtime, not a parse error. Helpers meant for subclasses must be `final protected`.

Only the E2E suite catches this, because nothing in the unit suite constructs a real subclass.

### `Extension::getName()` uppercases before translating

It does `Text::_(strtoupper($this->name))`. A value that is not a language key therefore comes back
**uppercased**. When asserting on a name — especially a planted test payload — match case-insensitively.
HTML tag names are case-insensitive too, so `<SCRIPT>` was every bit as dangerous as `<script>`.

### LIKE patterns need the extra escape

Every extension `element` contains an underscore, and `_` is a single-character wildcard.

```php
$db->quote($db->escape($value, true) . '.%', false)
```

`escape(…, true)` escapes `%` and `_`; the `false` on `quote()` stops it escaping twice. Leave the
trailing wildcard outside the escaped part — that one is meant to be a wildcard.

### User Actions Log strings live in `com_onthos.ini`

Not `com_onthos.sys.ini`. `ActionlogsHelper::loadTranslationFiles()` loads the `.ini` and only falls
back to the `.sys.ini` when `COM_ONTHOS` is missing from it — which it never is. In the wrong file the
log shows a raw language key.

Write entries through `Helper\ActionLogHelper`; it is deliberately failure-proof, because logging must
never break the action it reports.

### Files you stop shipping are not removed

Joomla!'s installer only removes the top-level files and folders named in the manifest. Anything deeper,
and anything that simply stopped being shipped, stays on disk for ever.

Add it to `Model\UpgradeModel::REMOVE_FROM_ALL_VERSIONS`. That model follows the shape used by ATS and
Admin Tools — `postflight()`, `runIsolated()`, an `UpgradeHandler/` directory for one-off migrations —
so a step that fails can never abort an installation.

### Joomla writes the manifest namespace path into a PHP file

`<namespace path="…">` is written **unescaped** into `administrator/cache/autoload_psr4.php`. A value
containing an apostrophe produces a parse error there and wedges the whole site, which is entertaining
when you are planting XSS payloads into a test fixture. Recover by deleting that cache file *and* the
fixture that produced it, then re-provisioning.

### Phing: excludes always beat includes

An allow-list inside a fileset cannot be written as "exclude the tree, then include these parts". Use
selectors (`<or>`, `<not>`, `<filename>`) as an additional filter — see the vendor allow-list in
`build.xml`.

## Working documents

`security.md` and `known-issues.md` are gitignored. Edits to them produce no commits, so do not expect
them in a diff. Their durable content belongs in `.claude/docs/`.
