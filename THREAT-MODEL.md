# Threat model: csl-apidev
<!-- threat-model-format: 1 -->

## System
`csl-apidev` is the public, plain-PHP web backend and REST/GraphQL API for the Cologne Digital Sanskrit Dictionaries (`sanskrit-lexicon.uni-koeln.de`), serving dictionary lookups, autocomplete, scan/PDF pages, unified research UI (`app/`), and C-SALT-compatible JSON endpoints (`api1/`). It has no authentication layer, no Composer/npm runtime dependencies, and reads per-dictionary SQLite databases deployed outside the repository. Non-shipping areas: `doc/`, `reports/`, `tests/`, `tools/`, `scripts/`, `sample/`, vendored `phpquery/` (CI-skipped), and legacy `htmlwork/` / `httpwork/` / `monier1list/` / `pwkvn/` / `frontend/` (assumed archival).

## Principals
- P1 Anonymous HTTP client: any unauthenticated user or bot on the internet. Controls: query/POST parameters (`dict`, `key`, `lnum`, `input`, `output`, `accent`, `term`, `page`, `direction`, `callback`, `query`, `field`, `query_type`, GraphQL bodies) and HTTP headers. Trusted for: nothing (read-only public dictionary queries only).
- P2 Repository contributor / PR author: external or maintainer GitHub account submitting PRs. Controls: commits, PR diffs, branch names, workflow triggers. Trusted for: untrusted until reviewed (CI runs on PRs).
- P3 Server operator (Cologne host): pulls `main` manually into `scans/awork/apidev` and controls Apache/PHP configuration, filesystem layout, SQLite files, and per-IP rate limiting. Controls: `php.ini`, web server routing, SQLite corpus data. Trusted for: host and data integrity.

## Assets
- A1 Integrity & origin security of `sanskrit-lexicon.uni-koeln.de`: no reflected/stored XSS, JSONP script injection, or open-redirect/UI-redress affecting visitors.
- A2 Host filesystem & server availability: no SQL injection, arbitrary file read/path traversal, SSRF, command injection, or catastrophic ReDoS / unbounded query amplification against the shared Cologne host.
- A3 Canonical dictionary data accuracy: lookup responses must not corrupt or silently alter Sanskrit headwords/transcoding (e.g., IAST case-folding) or leak internal filesystem paths/errors.
- A4 Supply-chain / CI integrity: `GITHUB_TOKEN` least privilege and uncompromised GitHub Actions workflows.

## Wanted
- W1 Unauthenticated reflected XSS or JSONP callback injection in HTML/JS/JSONP responses. Where: S1, S2, S3, S4. Why: executes arbitrary script in the `sanskrit-lexicon.uni-koeln.de` origin.
- W2 SQL injection or unsafe SQLite query construction from request parameters (`dict`, `key`, `lnum`, `term`, `query`). Where: S1, S2, S3, S5. Why: bypasses read-only lookup intent or triggers denial of service.
- W3 Path traversal, arbitrary file open, or unsafe `dict`/scan-page path resolution (`servepdf.php`, `dictinfo.php`). Where: S1, S4. Why: discloses host files or enables local/remote wrapper access.
- W4 Cross-site/header/framing bypasses or missing `security_headers.php` on live HTML/JSON endpoints. Where: S1, S2, S3, S4. Why: weakens baseline browser protections.
- W5 Unbounded resource exhaustion (large batch requests, GraphQL query complexity, regex backtracking, or unauthenticated `getword_batch` amplification). Where: S2, S3, S5. Why: degrades the shared Cologne host (assumed single-host deployment).
- W6 CI workflow privilege escalation or mutable third-party action references. Where: S6. Why: compromises repository or release integrity.

## Not wanted
- N1 Lack of authentication or authorization on dictionary read endpoints. Reason: public open-access academic API by design. Source: `docs/WEB_BACKEND_MANUAL.md` §4.
- N2 `Content-Security-Policy-Report-Only` not yet set to enforcing mode. Reason: intentionally deferred until Report-Only telemetry is reviewed. Source: `security_headers.php` and `docs/WEB_BACKEND_MANUAL.md` §9.
- N3 Vendored `phpquery/` or legacy pre-PHP-8 files explicitly skipped by CI. Reason: non-maintained/archival per CI policy (`docs/WEB_BACKEND_MANUAL.md` §9).

## Validation
- V1 Every finding names the concrete endpoint, HTTP parameter/header controlled by P1 (or trigger controlled by P2), source path + line numbers to the sink, missing control, and bounded impact.
- V2 Do not report alerts mitigated by `jsonp_callback_guard.php`, `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`, `json_encode(..., JSON_HEX_*)`, or strict regex allowlists unless a bypass path is shown in source.
- V3 Deployment facts absent from the repo (Apache `AllowOverride`/routing, `allow_url_fopen`, PHP `display_errors`, rate-limit thresholds, whether `api0/` or `sample/` are web-reachable) must be reported as `needs_validation` without severity.
- V4 Static lint gate: `php -l <file>` (PHP 8.2+); JS gate: `node --check app/app.js && node app/rowSlp1.check.js` (do not run target PHP code outside an isolated sandbox).

## Surfaces
### S1 Classic HTML & lookup endpoints
- paths: `getword.php`, `getwordClass.php`, `getword_batch.php`, `getword_xml.php`, `getwordXmlClass.php`, `getsuggest.php`, `getsuggestClass.php`, `listhier.php`, `listhierClass.php`, `listview.php`, `dispitem.php`, `dalglob.php`, `dalglobClass.php`, `cleanurl.php`, `og_preview.php`
- reached by: P1
- input: `$_REQUEST` / `$_GET` parameters (`dict`, `key`, `lnum`, `input`, `output`, `accent`, `term`, `direction`, `callback`, `filter`, `transLit`)
- invariants:
  - I1 Baseline HTTP security headers emitted before output. Enforced: `security_headers.php` (top-level `header()` calls when included by entry points).
  - I2 JSONP callbacks restricted to `^[A-Za-z_$][A-Za-z0-9_$.]{0,127}$` and entity-encoded, returning HTTP 400 otherwise. Enforced: `jsonp_callback_guard.php` `jsonp_callback_ok`, `jsonp_reply`.
- sinks: HTML string emission, `BasicDisplay`, JSONP echo, SQLite queries via `dal.php`.

### S2 Salt / C-SALT API (`api1/`) & legacy JSON API (`api0/`)
- paths: `api1/*.php`, `api0/*.php`, `api0_*.php`, `api_trial.php`, `simple-search/**/*.php`, `lookup/**`
- reached by: P1
- input: query params, JSON/GraphQL request bodies, JSONP `callback`
- invariants:
  - I3 JSONP replies use shared callback allowlist. Enforced: `jsonp_callback_guard.php` `jsonp_reply`.
- sinks: `$_REQUEST` save/restore around `Getword_data`, JSON/GraphQL decoding, SQLite lookups.

### S3 Unified web interface (`app/`)
- paths: `app/*.php`, `app/*.js`, `app/*.html`
- reached by: P1
- input: route/query parameters (`dict`, `key`, `lnum`, `fixtures`, search text)
- invariants:
  - I4 IAST case-folding preserved against silent phoneme conflation. Enforced: `app/rowSlp1.check.js`.
- sinks: SSR HTML & JSON-LD output (`app/entry.php`), DOM insertion (`app/*.js`).

### S4 Scan/PDF serving & shared plumbing
- paths: `servepdf.php`, `servepdfClass.php`, `dal.php`, `parm.php`, `dictinfo.php`, `dictinfowhich.php`, `basicadjust.php`, `basicdisplay.php`, `getword_data.php`, `link_targets.php`, `accent_adjust.php`, `basic_xml_html.php`, `og_meta.php`, `security_headers.php`, `jsonp_callback_guard.php`, `utilities/**`
- reached by: P1 (indirectly via S1–S3)
- input: dictionary codes, headword keys, page numbers, SQLite row XML
- invariants:
  - I5 Shared fork files (`basicadjust.php`, `basicdisplay.php`, `getword_data.php`) stay parity-checked with `csl-websanlexicon`. Enforced: `tools/fork_sync_check.php` (manual/CI check).
  - I6 `dictinfo.php` resolves paths relative to Cologne/XAMPP layouts; dictionary code allowlisting must prevent traversal (verify per caller).
- sinks: SQLite `PDO`/`SQLite3` queries, filesystem/PDF path resolution, XML→HTML rendering, `exit(1)` on malformed info string (`BasicDisplay`).

### S5 Python & JS tooling (offline/CLI)
- paths: `scripts/*.py`, `tools/*.py`, `tools/*.php`, `make_entry_cards.py`
- reached by: P2, P3 (assumed CLI-only, not web-served)
- input: CLI arguments, local SQLite files, Cologne HTTP responses
- invariants:
  - I7 Local HTML escaping for user-supplied headwords in card rendering (partial — `deva` hardening tracked in F4).
- sinks: `subprocess.run` (headless Chrome in `make_entry_cards.py`), `urllib` HTTP fetches, XML parsing (`utilities/transcoder/*.py`).

### S6 CI / GitHub Actions workflows
- paths: `.github/workflows/*.yml`
- reached by: P2
- input: PR events, pushes, workflow_dispatch inputs
- invariants:
  - I8 Explicit least-privilege `permissions:` blocks and SHA-pinned third-party actions (in progress).
- sinks: `GITHUB_TOKEN`, PR auto-merge, scheduled jobs.

## Global invariants
- G1 Baseline security headers (`X-Content-Type-Options: nosniff`, `Referrer-Policy`, `X-Frame-Options: SAMEORIGIN`, `Content-Security-Policy-Report-Only`) emitted before body output on every live entry point that requires `security_headers.php`. Enforced: `security_headers.php`.
- G2 No authentication or secret state is stored in `csl-apidev` (public read-only backend, assumed).

---
_Draft generated 2026-12-29 from source and `docs/WEB_BACKEND_MANUAL.md`. Marked `(assumed)` items and `Not wanted` require owner confirmation before treating as authoritative._
