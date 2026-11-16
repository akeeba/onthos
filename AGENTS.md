# AGENTS.md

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

Fixing a reported issue from `known-issues.md`: one commit per issue, in a fixed order — see `.claude/memory/fixing-known-issues.md`.

## Key conventions

- Every PHP file starts with `defined('_JEXEC') || die;` (enforced by `JexecGuardTest`).
- Copyright line copied verbatim from an existing file's header; GPL v3 or later; `@since` tags on
  classes and methods.
- CSS is SCSS in `component/media/css/backend.scss` — never edit the compiled `.css`, it gets
  overwritten.
- Issue severity reuses PSR-3 `LogLevel` names: emergency/alert = must fix, warning = recommended,
  info = optional, debug = uncertain.

The rest, including the traps, is in `.claude/docs/conventions.md`.

## Git signing

Commits and tags are signed through 1Password, which sandboxes cannot reach: run every `git commit` / `git tag` outside the sandbox from the first attempt; never use `--no-gpg-sign`. Details: `.claude/memory/git-signing.md`.

## Project memory

Project memory lives in `.claude/memory/`. Read the matching file before starting that kind of work.

| File | Read it when… |
|------|---------------|
| [`translations.md`](.claude/memory/translations.md) | Before you add a language, or add, change or translate language strings (INI files, glossaries, manifest `<languages>` entries) |
| [`fixing-known-issues.md`](.claude/memory/fixing-known-issues.md) | Before you fix an issue listed in `known-issues.md` |
| [`git-signing.md`](.claude/memory/git-signing.md) | Before you run `git commit` or `git tag` |
| [`recording-memories.md`](.claude/memory/recording-memories.md) | Before you add or change a project memory file |
