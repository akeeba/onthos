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
- Copyright line copied verbatim from an existing file's header; GPL v3 or later; `@since` tags on
  classes and methods.
- CSS is SCSS in `component/media/css/backend.scss` — never edit the compiled `.css`, it gets
  overwritten.
- Issue severity reuses PSR-3 `LogLevel` names: emergency/alert = must fix, warning = recommended,
  info = optional, debug = uncertain.

The rest, including the traps, is in `.claude/docs/conventions.md`.

## Git: commit and tag outside the sandbox

Commits and tags are always signed, with a key held in 1Password. The 1Password signing agent is reached
over a local socket that agent sandboxes do not expose, so a sandboxed `git commit` or `git tag` **always**
fails (e.g. `error: 1Password: Could not connect to socket. Is the agent running?`).

Run every `git commit` and `git tag` **outside the sandbox from the first attempt** — in Claude Code with
`dangerouslyDisableSandbox: true`, in other harnesses with their equivalent unsandboxed / escalated
execution. Do not try the sandboxed form first, do not diagnose the failure, and never work around it
with `--no-gpg-sign`, `-c commit.gpgsign=false` or unsigned tags.

## Project memory

Project memory lives in `.claude/memory/`, committed with the code, so that it is shared across machines
and across agentic harnesses (Claude Code, Codex, Qwen Code, Kimi Code, Junie, …). Read the relevant file
**before** starting work that matches its trigger:

| Before you… | Read |
|---|---|
| Add a language, or add, change or translate language strings (INI files, glossaries, manifest `<languages>` entries) | `.claude/memory/translations.md` |

### Recording new memories

This is the **default and only** place for project memory. Do not write memories for this project to a
harness's private memory store (such as Claude Code's auto-memory under `~/.claude/projects/`); write
them here instead:

- Add to the existing topic file when one fits; otherwise create a new kebab-case `.md` file named after
  the topic, and add a row for it to the table above with a concrete trigger.
- Plain Markdown, no frontmatter. State the rule, then **Why:** (the reason or incident behind it) and
  **How to apply:**. Link related files with relative Markdown links.
- Don't record what the code, Git history or an existing `AGENTS.md` already says — update that
  `AGENTS.md` instead when the rule belongs there. Remove or correct entries that turn out wrong.
- These files are committed: no secrets, credentials, customer data or personal details.
