# Shared Core & `simple-search` Consolidation Plan

_Created: 2026-12-10_

## 1. Shared Core (`csl-apidev` ↔ `csl-websanlexicon`)
Six PHP modules are currently maintained as byte-identical twins across `csl-apidev` and `csl-websanlexicon` (guarded by `.github/workflows/twin-drift.yml`):
- `basicadjust.php`
- `basicdisplay.php`
- `getword_data.php`
- `utilities/transcoder.php`
- `og_meta.php`
- `link_targets.php`

**Current automation:** `tools/sync_twins_to_websanlexicon.py` (`--check`, `--apply`, `--create-pr`).  
**Target boundary:** Extract these 6 modules + `utilities/transcoder/cache/*.php` into a single shared Composer/subtree package (`sanskrit-lexicon/csl-core`) when both Cologne checkouts are ready for a shared-library layout.

## 2. `simple-search` Version Consolidation
- **Canonical maintained engine:** `simple-search/v1.2/` (with `Dalnorm` read-only pragmas + prepared statements, `MorphAnalyzerInterface` port in `morph_analyzer.php`, and CI `--local-php` gate).
- **Frozen compatibility paths:** `simple-search/v1.0/` and `simple-search/v1.1/` (kept for existing live callers).
- **Deprecated legacy variants:** `simple-search/v1.0d/` and `simple-search/v1.1a/` (skipped in `php -l` CI due to pre-existing PHP 8 syntax errors; do not add new features).
