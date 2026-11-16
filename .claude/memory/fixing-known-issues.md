# Fixing a reported issue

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
