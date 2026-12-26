# Deploy Request (Jim → Dhaval, MG alongside from 2027): `csl-apidev` Refactor Pull & Vidyut Sidecar Setup

_Created: 2026-12-15 · Last updated: 2026-12-26_

> **Executor change (23-12-2026):** Jim Funderburk has retired from day-to-day server maintenance — thank you, Jim, for years of running the host. The Cologne server-side executor is now **Dhaval (@drdhaval2785)**; from 2027 Mārcis Gasūns joins **alongside Dhaval as co-maintainer** (not a takeover — MG works next to Dhaval), pending access provisioning (access/documentation ask posted on [#172](https://github.com/sanskrit-lexicon/csl-apidev/issues/172)); until then, everything below is addressed to whoever holds host access — currently Dhaval.

All code, tests, and CI gates for `doc/ARCHITECTURE_REFACTOR_PLAN.md` Items 1–2 and the `simple-search/v1.2` + `Dal` optimizations are merged on `main` (PRs #198, #210, #215–#225, #234, plus `csl-websanlexicon` PRs #185–#188). Because we have no Cologne SSH/deploy key, the remaining host-side steps require your action on the Cologne server.

---

## 1. Pull `main` on Cologne & Run Post-Pull Smoke Check

In the Cologne `csl-apidev` checkout (`scans/awork/apidev`):

```bash
git pull --ff-only origin main
```

And in the `csl-websanlexicon` checkout (picks up `getword_data.php`, `transcoder.php`, and precompiled `v02/makotemplates/web/utilities/transcoder/cache/*.php` for OPcache sharing):

```bash
git pull --ff-only origin main
```

### Verify (rate-limited, 10 s between requests)

```bash
python3 tools/post_pull_smoke.py --base-url https://www.sanskrit-lexicon.uni-koeln.de/scans/awork/apidev --delay 10
```

Expected: `0` exit code (`OK` on `getword` 400 contract, `getword` `rAma`, `getword_batch` parity, `velthuis` transcoding, `listview` `og:title`, and `servepdf` 400 contract).

Optional: refresh `simple-search/eval/fixtures.json` from the live endpoint:

```bash
python3 simple-search/eval/eval_search.py --live
```

---

## 1a. Regenerate the dictionary sites (added 26-12-2026)

The pull of `csl-websanlexicon` above does not change the dictionary sites by itself: they are generated copies. Where checked on 25-12-2026 they were still the 13-10-2026 build. Background: [LIVE_DEPLOY_GAP_2026-12-25.md](https://github.com/sanskrit-lexicon/csl-websanlexicon/blob/main/reports/LIVE_DEPLOY_GAP_2026-12-25.md).

**Do not regenerate from a checkout older than commit [`18f3e5c`](https://github.com/sanskrit-lexicon/csl-websanlexicon/commit/18f3e5c)** (25-12-2026). Recent older versions leave out a file, and PWG, PW, PWKVN and BEN entries with linked citations then crash.

In the `v02` folder of the Cologne `csl-websanlexicon` checkout:

```bash
git rev-parse HEAD        # note this version for rollback, before pulling
git pull --ff-only origin main
git merge-base --is-ancestor 18f3e5c HEAD && echo "new enough"
sh generate_web.sh pwg ../../PWGScan/2020/
```

Open a PWG entry that has literature citations. If it displays, regenerate everything:

```bash
sh redo_cologne_all.sh
```

Dictionary data is not touched. Please also check the scheduled job's log: it should have been doing this, and we do not know why it stopped.

**Rollback:** `git checkout <noted version>`, then `sh redo_cologne_all.sh`.

---

## 2. Deploy Vidyut Sidecar / CLI for `simple-search` Stream A (Item 3)

`simple-search/v1.2/morph_analyzer.php` already provides `MorphAnalyzerInterface`, `NullMorphAnalyzer` (default), and `VidyutAnalyzer` (reads `VIDYUT_SIDECAR_URL`, 250 ms timeout, fails open to `[]`).

Once `vidyut-cheda` / `vidyut-prakriya` is available on the Cologne host:

1. Run the local Vidyut HTTP sidecar (e.g., `http://127.0.0.1:8787/analyze?query=...&input=...` returning `{"lemmas": [...]}`) and export `VIDYUT_SIDECAR_URL=http://127.0.0.1:8787` in the PHP-FPM / Apache environment.
2. Wire `VidyutAnalyzer` in `simple-search/v1.2/simple_search.php` when `analyze=yes` and plain lookup returns `0` or `< 0.55` score hits.
3. Promote `gacchati` and `rAmasya` from `aspirational` to `gate` in `simple-search/eval/gold.tsv` and verify with `python3 simple-search/eval/eval_search.py --local-php`.

---

---

## Status (23-12-2026, corrected 26-12-2026)

- **Pull still pending:** `servepdf.php?dict=SKD&key=agni&input=slp1&api=1` still returns the pre-fix 404 (`page 0000 not found`), so the Cologne checkout predates the SKD fix merged 14-12-2026 (PR #230). Issue [#229](https://github.com/sanskrit-lexicon/csl-apidev/issues/229) stays open until this pull + re-probe.
- **No display-data regeneration needed:** all pending fixes (SKD servepdf #229/#230, listhier #153/#172 chain, perf refactor, og: meta) are PHP-code-only; the mw and skd sqlite display data is untouched. `git pull` in both checkouts + the smoke check completes the `csl-apidev` part. **Correction 26-12-2026:** the dictionary sites also need the regeneration in section 1a; this line previously called the two pulls the complete host-side step. The csl-pywork regeneration pipeline ([`docs/GENERATION_MANUAL.md`](https://github.com/sanskrit-lexicon/csl-pywork/blob/main/docs/GENERATION_MANUAL.md)) applies only when dictionary source/correction data changes.
- listview fixed behavior re-confirmed live (mw `key=mahArASwrIya`: zero empty `onclick` rows, "not found" heading + real-key fallback list).

_Dr. Mārcis Gasūns_
