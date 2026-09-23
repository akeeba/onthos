# Security audit, 2026-09

The audit itself lives in `security.md`, which is **gitignored** — it is a local working document, so
edits to it produce no commits. This file is the part worth keeping in the repository.

Audit taken at commit `7ec2cdd`. Worked through with the operator on 2026-09-23. **No findings remain
open.**

Read `.claude/docs/risk-model.md` before acting on anything here.

## What was fixed

| | Finding | Fix |
|---|---|---|
| H1 | Core-folder guard never matched | `isProtectedPath()` — canonicalise, contain, refuse the unprovable |
| H2 | Dropped core, cross-database and misparsed tables | `Library\CoreTables` + `isOwnTable()` + `cleanUpParsedTableName()` |
| M1 | Deletion paths not contained | `resolveDeletionTarget()` as the single gate; source-value validation; refusals reported |
| M2 | Path model diverged from Joomla's | `target` honoured; libraries resolve to `JPATH_LIBRARIES/<element>` |
| M3 | Package cascade reached core extensions | Core children skipped and reported; `api` client mapped; `client_id` 0 fixed |
| M5–M7, L6 | Stored XSS from manifests and `#__extensions` | Escaped; `Language::hasKey()`; description through an allow-list; `KNOWN_TYPES` |
| M8 | Vendor tests and tooling shipped web-reachable | Build allow-list (701 → 195 files) + `UpgradeModel` cleanup |
| L2, L4, L7–L10, L12, L15 | Assorted | See the CHANGELOG |
| I4, I5, I9–I12 | Assorted | `is_subclass_of()`; User Actions Log; `UpgradeModel`; parser 5.0.0 |

Roughly a third of the findings were ruled **invalid** by the operator, nearly all because the proposed
fix would have broken the feature or demanded a guarantee Joomla! cannot give.

## What the audit got wrong

Worth remembering as a pattern, because the next audit will do the same things.

- **It was two commits stale.** L5 and L17 were already fixed after the snapshot was taken. Check a
  finding against the current tree before acting on it.
- **It under-rated M2 badly.** "Deletes others' files" was actually: force-uninstalling one entirely
  ordinary library deleted `libraries/src` and killed the site outright.
- **Several proposals were worse than the code.** I3's existing "does an `onFix*` method exist" check is
  a self-maintaining allow-list; the proposed explicit list would drift.
- **It missed bugs adjacent to the ones it found.** Those turned up only from *proving each new
  regression test could fail*: `Package::populateSubExtensions()` dropped the NULLs every other caller
  re-filters (so `MissingChildren` was dead code and package contents lists silently truncated), and the
  `if ($client)` filter skipped client 0, resolving a site extension to its administrator namesake.

## Method that worked

For each finding: read the code, confirm the premise still holds, apply the risk model to the proposed
remedy, implement, then **temporarily revert the fix and re-run** to prove the new test can fail. That
last step is what caught a fatal I had introduced, a vacuous test, and both of the adjacent bugs above.
