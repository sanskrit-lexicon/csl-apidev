# Architecture Refactor Plan (`csl-apidev`)

_Created: 2026-12-09_

This document outlines the three larger architectural refactors for `csl-apidev` beyond incremental patches.

## 1. Decouple `Parm()` / `$_REQUEST` from `GetwordClass` & `Getword_data`
- **Problem:** `GetwordClass` and `Getword_data` read `$_REQUEST['key']` implicitly via `new Parm()`, forcing `getword_batch.php` to mutate `$_REQUEST['key']` in a loop.
- **Steps:**
  1. Add `Parm::withKey($key)` (or `clone $parms` with updated `key` / `keyin1` / transcoded key) so `Parm` is constructed once per batch.
  2. Accept optional `Parm $parms = null` in `getword_data.php` and `getwordClass.php`.
  3. Update `getword_batch.php` to build `$baseParms = new Parm()` once before the loop and pass `$baseParms->withKey($key)` per key.
- **Verification:** `php -l` + byte-identical output on `getword.php` and `getword_batch.php` against fixtures.

## 2. Precompile `utilities/transcoder.php` XML Tables
- **Problem:** `utilities/transcoder.php` parses XML transcoder tables on every PHP request.
- **Steps:**
  1. Add `tools/compile_transcoders.php` to compile `utilities/transcoder/*.xml` into static PHP array files (`utilities/transcoder/cache/*.php`) for OPcache sharing.
  2. Update `transcoder.php` to load the compiled `.php` array when present and fresh, falling back to XML parsing otherwise.
  3. Add a CI check in `.github/workflows/ci.yml` verifying compiled arrays match XML sources.
- **Verification:** Round-trip parity test across `slp1`, `iast`/`roman`, `deva`, `hk`, `velthuis`, and `itrans`.

## 3. `simple-search` Stream A: Vidyut Lemmatization & Sandhi Splitting
- **Problem:** Inflected and sandhi-joined queries (`gacchati`, `rāmeṇa`) miss without morphological analysis (see `simple-search/roadmap_dh.md`).
- **Steps:**
  1. Deploy a local `vidyut-prakriya` / `vidyut-cheda` CLI or sidecar service on the Cologne host.
  2. In `simple-search/v1.2/simple_search.php`, when `analyze=yes` and plain lookup returns 0 or low-score (`< 0.55`) hits, call Vidyut for candidate lemmas and feed them into `searchdict`.
  3. Promote `gacchati` and `rAmasya` from `aspirational` to `gate` in `simple-search/eval/gold.tsv` and verify with `eval_search.py`.

## Risk & Rollout Matrix

| Item | Risk Level | Primary Failure Mode | Control / Gate |
|---|---|---|---|
| **1. `Parm::withKey()`** ([PR #215](https://github.com/sanskrit-lexicon/csl-apidev/pull/215), synced in [csl-websanlexicon#185](https://github.com/sanskrit-lexicon/csl-websanlexicon/pull/185)) | Medium | Request-parameter regression on `getword.php` / `getword_batch.php` | `php -l`, `Parm::withKey()` parity test, post-pull `tools/post_pull_smoke.py` |
| **2. Precompiled Transcoders** ([PR #216](https://github.com/sanskrit-lexicon/csl-apidev/pull/216), synced in [csl-websanlexicon#185](https://github.com/sanskrit-lexicon/csl-websanlexicon/pull/185)) | Low | Stale `cache/*.php` vs `.xml` | `filemtime` guard with automatic fallback to APCu/`.ser`/XML; CI `tools/compile_transcoders.php --check` & `tools/transcoder_parity_check.php` |
| **3. Vidyut Stream A** (Pending host CLI/sidecar) | High | Morphological overgeneration hurting precision; sidecar latency/outage | Gate behind `analyze=yes` only when plain lookup returns `0` or `< 0.55` score; short timeout + fallback to plain hits; offline `eval_search.py` gate |

### Post-Pull Smoke Verification
After pulling `main` on the Cologne host (or against a local PHP server), run the rate-limited smoke check:
```bash
python tools/post_pull_smoke.py --base-url https://www.sanskrit-lexicon.uni-koeln.de/scans/awork/apidev --delay 10
```
