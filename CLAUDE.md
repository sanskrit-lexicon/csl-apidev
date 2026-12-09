_Created: 15-05-2026 · Last updated: 09-12-2026_

# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**csl-apidev** is a Sanskrit Lexicon **web-backend** repository — part of the Cologne Digital Sanskrit Lexicon (CDSL) infrastructure.

## Repo Category

`web-backend` — see the [tooling runbook](https://github.com/sanskrit-lexicon/csl-observatory/blob/main/runbook/cologne-tooling-runbook.md) for category-specific conventions and the Cologne tooling-repo issue taxonomy (type, severity, milestone).

## Sync & Build Rules

- **Transcoder tables:** When editing `utilities/transcoder/*.xml`, run `php tools/compile_transcoders.php` and `php tools/transcoder_parity_check.php` in the same PR so `utilities/transcoder/cache/*.php` stays in sync.
- **Guarded twins:** Changes to `getword_data.php`, `utilities/transcoder.php`, `basicadjust.php`, `basicdisplay.php`, `og_meta.php`, or `link_targets.php` must be synced to `sanskrit-lexicon/csl-websanlexicon` (see `.github/workflows/twin-drift.yml`).
- **Architecture refactors & smoke check:** See [doc/ARCHITECTURE_REFACTOR_PLAN.md](https://github.com/sanskrit-lexicon/csl-apidev/blob/main/doc/ARCHITECTURE_REFACTOR_PLAN.md) and `tools/post_pull_smoke.py`.

## Cross-Repo Coordination

The org-level project [Tooling Roadmap](https://github.com/orgs/sanskrit-lexicon/projects/9) tracks tool work across all repositories.

_Dr. Mārcis Gasūns_
