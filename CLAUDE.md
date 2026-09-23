# CLAUDE.md

## Project Overview

Onthos is a Joomla! component for cleaning up broken extension installations. It deliberately does
things Joomla! refuses to do, which shapes almost every judgement call in it — read the risk model
before changing anything destructive.

- Access is strictly limited to Super Users (hardcoded in the Dispatcher).
- Composer's `vendor-dir` is `component/backend/vendor`, not the default `vendor/`.
- `security.md` and `known-issues.md` are gitignored working documents; edits to them produce no commits,
  and they are never a substitute for putting the durable part in `.claude/docs/`.

## Reference documents

Read the one that fits the task. Do not read them all.

| File | Read it when |
|---|---|
| `.claude/docs/risk-model.md` | Acting on any security finding, or adding a guard to a destructive path. **Several plausible "fixes" here are worse than the code they replace.** |
| `.claude/docs/testing.md` | Running or writing tests. **Editing component source does not change the E2E site until the package is rebuilt.** |
| `.claude/docs/conventions.md` | Writing code. House style, and the traps this codebase has actually sprung. |
| `.claude/docs/security-audit.md` | Picking up the 2026-09 audit, or reading a new one. |

## Build Commands

Build uses **Phing** with shared infrastructure imported from `../buildfiles/phing/common.xml`, so the
`buildfiles` repository must be checked out as a sibling directory.

```bash
phing git              # Build the installable package into release/
phing update-core-ext  # Regenerate src/joomla_extensions.json and src/joomla_tables.json (generated — do not hand-edit)
```

## Tests

```bash
phpunit                                # Unit suite; no Joomla needed
tests/integration/docker/run.sh        # End-to-end against a disposable Dockerised Joomla site
```

PHPUnit 11 is installed globally, never as a project dependency. There are no linting tools configured.
Details, and the several ways to mislead yourself: `.claude/docs/testing.md`.

## Fixing a reported issue

The numbers in `known-issues.md` are stable references. **One commit per issue**, and in this order:

1. Fix it, leaving the reason in a comment where the trap was. Several of these are one-character bugs
   that read as correct; the next person needs to know why it is written that way.
2. Delete its skip — the `KNOWN_BUGS` entry (E2E) or the `knownBug()` call (unit). *That* is what turns
   the test back on. If no test covers it, write one.
3. Run **both** suites, then prove the test can fail: revert the fix, rebuild, confirm the failure
   message is the one you expect, restore. See `.claude/docs/testing.md`.
4. Add a CHANGELOG line under the current version — `# [SEVERITY] <what the user saw>`, severity
   matching the issue's.
5. Note the outcome in `known-issues.md`, dated. It is gitignored: `git add -A` skips it silently, and
   naming it explicitly makes `git add` fail and take the rest of the command with it.

A "fix" that cannot be shown to fail without itself has not been verified, whatever the suite says.

## Key conventions

- Every PHP file starts with `defined('_JEXEC') || die;` (enforced by `JexecGuardTest`).
- Copyright `(c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd`; GPL v3 or later; `@since` tags on
  classes and methods.
- CSS is SCSS in `component/media/css/backend.scss` — never edit the compiled `.css`, it gets
  overwritten.
- Issue severity reuses PSR-3 `LogLevel` names: emergency/alert = must fix, warning = recommended,
  info = optional, debug = uncertain.

The rest, including the traps, is in `.claude/docs/conventions.md`.
