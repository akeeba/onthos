# Translations

## Translation workflow

The canonical source language is always **en-GB** — never translate from another translation. Every
translation run must:

1. Consult the language glossary at `build/glossaries/<lang>-glossary.md`; create it if missing.
2. Update the glossary with any new or missing terms **before** writing the INI files.
3. Translate the large `com_onthos.ini` (about 25 KB, roughly 270–290 lines) in **two chunks** of about
   half each, split on whole lines, to stay within output token limits.
4. After creating new language files, register them in both XML manifests (below).

Files per locale `<lang>` (e.g. `fr-FR`):

| File | Path |
|---|---|
| Component main INI | `component/backend/language/<lang>/com_onthos.ini` |
| Component sys INI | `component/backend/language/<lang>/com_onthos.sys.ini` |
| Quickicon plugin INI | `plugins/quickicon/onthos/language/<lang>/plg_quickicon_onthos.ini` |
| Quickicon plugin sys INI | `plugins/quickicon/onthos/language/<lang>/plg_quickicon_onthos.sys.ini` |
| Package sys INI | `build/templates/language/<lang>/pkg_onthos.sys.ini` |
| Glossary | `build/glossaries/<lang>-glossary.md` |

Manifest updates:

- `component/onthos.xml` — `<languages folder="backend/language">` section: **two** entries per locale
  (`.ini` and `.sys.ini`).
- `build/templates/pkg_onthos.xml` — `<languages folder="language">` section: **one** entry per locale
  (`pkg_onthos.sys.ini`). The root `pkg_onthos.xml` is a gitignored build copy; don't edit it instead.

Languages translated so far (first localisation effort, issue #10, 2026-06-17): el-GR, fr-FR, de-DE,
es-ES, it-IT, pt-PT.

**Why:** Joomla does not install or load language files that the manifests don't declare, and the
glossaries keep terminology consistent between runs; the main INI file is too large to translate in one
response.

**How to apply:** Follow this flow on every translation run, new language or update, and update the
glossary before writing any INI file.
