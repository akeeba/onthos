# Onthos risk model

**Read this before acting on any security finding, audit note or bug report about destructive
behaviour.** Several proposed "fixes" for this component are worse than what they replace, and this
document is why.

## What Onthos is

Onthos exists to forcibly do things Joomla! has safeguards against. It is the last resort when a site
is so broken that the alternatives are starting fresh or using a risky tool. The documentation already
tells the user to take a backup first, because none of its actions are guaranteed not to cause
problems.

That is the job description, not a defect.

## Consequences when judging a proposed safeguard

- **Onthos follows what the extension developer declared,** exactly as Joomla! does. A manifest naming
  folders, tables or child extensions it does not own produces damage, and that is a defect in *that*
  extension.
- **Do not propose fixes that demand guarantees Joomla! cannot provide.** "Exclusively owned" files or
  folders; knowing which extension declared a given database table; linking a package to its children
  by `package_id` on a site where they were installed by hand. Joomla! has no mechanism for any of it.
  Document the limitation instead.
- **Do not refuse destructive tasks on core extensions, or tie a package's Forced Uninstall to
  `package_id`.** Both break the job description. Onthos exists for sites with leftover core extensions
  from older Joomla! versions, third party extensions wrongly marked as core, and sub-extensions
  installed by hand or through Discover that were never linked to their package. Requiring the user to
  Adopt first, or to get an order right on pain of restoring from backup, nullifies a last-resort tool.
- **Extra confirmation screens are bureaucracy, not security,** when the information is already on the
  extension's page in Onthos. It is reasonable for a user to expect that what is listed there is what
  gets removed — so put the guards where the list is *built*, not behind another click.
- **Prefer a self-maintaining check to an explicit allow-list.** The `onFix*` method-existence check and
  `is_subclass_of()` are allow-lists that cannot drift away from the classes beside them.

## The attacker model, stated plainly

**If an attacker can write into manifests AND social-engineer a Super User into running Forced
Uninstall, they have already compromised the site in two separate ways: arbitrary file writes, and
puppeteering the site owner.** There is no protection against that, and it is outside the scope of any
sane risk analysis for this extension. The site is lost whether or not Onthos exists.

So a finding whose precondition is "an attacker controls a manifest" is not a finding against Onthos.
Where Joomla! has the same gap — installing a package twice makes Joomla! itself reassign the
extensions that package names, core ones included — the gap is Joomla!'s.

## What IS in scope

The narrow set of things Onthos can know are wrong without trusting anybody:

| Enforced | Where |
|---|---|
| Core Joomla! paths, and anything outside the site root | `FilesystemOperationsTrait::isProtectedPath()` / `resolveDeletionTarget()` |
| Core Joomla! tables, and tables in another database | `Library\CoreTables`, `TablesHandlingTrait::isOwnTable()` |
| Joomla!'s own installation layout for files and libraries | `File`/`Library::populateExtensionPathsFromManifest()` |
| Core extensions in a package's child list | `UninstallTrait::doUninstallForced()` |
| Values interpolated into paths (`element`, `folder`, language `tag`) | `isSafePathSegment()`, `containedPath()` |

Everything else is an accepted, documented limitation. The known ones: a directory or table shared
between two third party extensions goes with whichever is force-uninstalled first; a core table named
with a *foreign* prefix cannot be told from a real one; PostgreSQL `CASCADE` can take a dependent view
or another table's foreign key with it.
