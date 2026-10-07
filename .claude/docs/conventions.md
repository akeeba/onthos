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

`component/backend/src/known_core_issues.json` holds the issues Onthos is known to report on pristine core
extensions, per Joomla version family. Refresh one family with
`composer collect-known-core-issues <major.minor>` (e.g. `6.2`); it downloads a pre-release when the family
has no stable yet, and rebuilds the file from what Onthos itself reports on a throwaway Dockerised site.

## Traps this codebase has actually sprung

### Private trait methods are not reachable from subclasses

`FilesystemOperationsTrait` is used by `Extension`. A `private` method from it is private *to
`Extension`*, so `File`, `Library` and the other subclasses cannot call it — and the failure is a fatal
at runtime, not a parse error. Helpers meant for subclasses must be `final protected`.

Only the E2E suite catches this, because nothing in the unit suite constructs a real subclass.

### A Joomla! `Table` that tracks assets must be `load()`ed before `delete()`

`Nested::delete()` removes the row's asset first, and works its name out of the row **loaded in the
table object**. On a table that was never loaded, `Category::_getAssetName()` returns `.category.0`,
`Asset::loadByName()` finds nothing, and `delete()` returns `false` without touching the row at all.

The flat `Table::delete($pk)` assigns the primary key onto the object *before* computing the asset
name, so `com_modules.module.<id>` is right even unloaded. That is the whole reason
`removeModuleInstances()` worked while `removeComponentCategories()` silently left orphans behind, and
`Menu` is `Nested` but has no `asset_id`, so it is not affected either. Do not generalise from whichever
one you happen to be reading.

```php
foreach ($ids as $id)
{
	// A row which no longer loads was a descendant of one already deleted: Nested::delete() takes the
	// whole subtree. Not a failure.
	if (!$table->load($id))
	{
		continue;
	}

	if (!$table->delete($id))
	{
		$failed[] = $id;
	}
}
```

**Check the return value.** These deletions are half of an uninstallation; one that quietly fails leaves
a row with no asset and no owning extension — exactly the mess Onthos exists to clean up.

### `Text::_()`'s second argument is `$jsSafe`, not a value to substitute

`Text::_('COM_ONTHOS_ITEM_ERR_CANNOT_DELETE', $fileName)` prints `Failed to delete %s.` Use
`Text::sprintf()`.

Related: do not escape a value before putting it in an exception message. `ExceptionMessageTrait::
escapeMessage()` escapes once, where the message is queued; escaping at both ends prints the entities.

### `Extension::getManifestPath()` is relative to `JPATH_ROOT`

`Extension::init()` rebases it. Used as a filesystem path it resolves against the *working directory* —
`administrator/` during a back-end request — so it silently names nothing. Prefix `JPATH_ROOT . '/'`,
as `getManifest()` and `UninstallTrait` do.

The exception is worth knowing: when the manifest exists but cannot be parsed, `init()` returns before
the rebase and the stored path stays **absolute**. So the value is root-relative *in the normal case
only*. When the question is "is there a manifest Joomla! can use?", ask `getManifest()` — it is NULL for
missing, unreadable, unparseable and not-an-`<extension>` alike — rather than doing arithmetic on the
path.

### `class_implements($class, X)`'s second argument is `$autoload`

It is not an interface to filter by. The call returns every interface the class implements, and any
non-empty array is truthy, so a class implementing something unrelated passes. Use `is_subclass_of()`,
which is also the self-maintaining check the risk model prefers.

### Do not parse SQL by hand; mark the prefix and let the parser work

MySQL treats `#` as the start of a comment, so an unquoted `#__foo` is not an identifier PHPSQLParser
can tokenise: it hands back `#__foo (` with the rest of the statement glued on. The temptation is to cut
the name up with a regular expression. Don't — the component already bundles a parser.

`TablesHandlingTrait` instead uses a regular expression as a **binary signal only** (does this statement
name a table with an unquoted `#__` prefix?), then swaps the prefix for `ONTHOSKNOWNMARKER_` using
Joomla!'s own quote-aware `replacePrefix()`, through a driver built by `DatabaseFactory` whose table
prefix *is* the marker. That driver is never connected to anything: `replacePrefix()` is pure string
handling and Joomla! only connects when a query runs. The marker is an ordinary identifier, so the
parser reports the name exactly, and it is swapped back afterwards.

Where there is no application to ask — the unit suite — a plain `str_replace()` of the same token does
just as well. The only difference is a `#__` inside a string literal, and no table name is ever read out
of one of those.

### Joomla! creates all three component folders, whatever the manifest says

`ComponentAdapter::createExtensionRoot()` creates `components/com_x`,
`administrator/components/com_x` **and** `api/components/com_x` for every component, and its uninstall
removes all three. A manifest-driven folder list must add back the ones the manifest does not mention,
or a Forced Uninstall leaves them — and a stale folder makes the next installation an *update*
(`ComponentAdapter::checkExtensionInFilesystem()`), which runs no install SQL.

Add only the folders which really exist. A component installed before Joomla! had an API application
has no `api/components/com_x`, and inventing the path would report it as Partially Installed for a
folder that was never created.

### `ManageModel::remove()` returns `false` when Joomla! refuses

Locked extension, or the extension's own installation script saying no. Joomla! queues its own message
about it at *info* level and returns `false`; that return value is the only thing which says the
extension is still installed. Ignoring it is how "Uninstalled one extension." ended up next to Joomla!'s
refusal — and how the User Actions Log came to record removals that never happened.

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

## Issue detectors

Severity uses PSR-3 `LogLevel` names with project meanings (see `AGENTS.md`). Beyond that:

- **A detector that is subsumed by another steps aside, and defers to that class rather than
  re-deriving its condition.** `NoXMLManifest` calls `Leftover::doTest()`: a row whose files are not on
  the site has no manifest either, and saying so twice helps nobody. `IssueManager` drops `Orphaned`
  when `Leftover` fired. Re-deriving "nothing is installed" in a second place is how the two drift
  apart.
- **`PartiallyInstalled` counts files and folders together.** Judging the two lists separately made it
  declare itself inapplicable whenever *all* the files, or *all* the folders, were missing — so an
  extension with one declared file, now gone, but its folder still there, was reported as nothing at
  all. What matters is the pair of counts: something is there, something else that should be is not.
- **A detector that could never fire is the normal failure.** Four of them were like that
  (`NoXMLManifest`, `WrongParent`, `InvalidChildren`, and `PartiallyInstalled` in the case above): an
  inverted `!==`, a `=== null` on a `bool`, a column that does not exist. A detector nobody has seen
  fire on a real site is not evidence that sites are healthy.
- **The unit seam is `UnitTest/Stubs/FakeExtension.php`.** When a detector starts asking a new question,
  give the fake a property for it instead of hardcoding an answer. `getManifest()` returned NULL
  unconditionally, which made two `NoXMLManifest` tests pass for the wrong reason.

## Working documents

`security.md` and `known-issues.md` are gitignored. Edits to them produce no commits, so do not expect
them in a diff. Their durable content belongs in `.claude/docs/`.
