_Created: 09-12-2026 · Last updated: 09-12-2026_

# Metadoc: ARCHITECTURE_REFACTOR_PLAN.md

- **Subject:** [ARCHITECTURE_REFACTOR_PLAN.md](https://github.com/sanskrit-lexicon/csl-apidev/blob/main/doc/ARCHITECTURE_REFACTOR_PLAN.md)
- **Kind:** Architecture & rollout plan (`doc`)
- **Related tools:** `tools/compile_transcoders.php`, `tools/transcoder_parity_check.php`, `tools/post_pull_smoke.py`
- **Status:** Items 1 & 2 merged; Item 3 (Vidyut) pending host CLI/sidecar availability.

## Revision History

| Date | Change | PR |
|---|---|---|
| 09-12-2026 | Initial architecture refactor plan (Items 1–3) | PR #207 |
| 09-12-2026 | Item 1 implemented (`Parm::withKey()` decoupling) | PR #215 |
| 09-12-2026 | Item 2 implemented (precompiled transcoder cache + CI parity gate) | PR #216 |
| 09-12-2026 | Added Risk & Rollout Matrix and `tools/post_pull_smoke.py` | PR #217 |
