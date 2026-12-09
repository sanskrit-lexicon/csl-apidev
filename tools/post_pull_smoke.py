#!/usr/bin/env python3
"""Risk-tiered, rate-limited post-pull smoke check for csl-apidev endpoints.

Covers the high/medium-risk surfaces from recent PRs (#215, #216, #187, #165):
  1. getword.php & getword_batch.php (Parm::withKey parity + 400 on missing key)
  2. Transcoder hot paths (hk, velthuis, roman, deva, itrans)
  3. listview.php (og:title meta tag) & servepdf.php (400 on missing params)
"""

import argparse
import json
import sys
import time
import urllib.error
import urllib.request


def fetch(url: str, timeout: float) -> tuple[int, str]:
    req = urllib.request.Request(url, headers={"User-Agent": "csl-apidev-post-pull-smoke/1.0"})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            return resp.status, resp.read().decode("utf-8", errors="replace")
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read().decode("utf-8", errors="replace")


def main() -> int:
    parser = argparse.ArgumentParser(description="Post-pull smoke check for csl-apidev.")
    parser.add_argument(
        "--base-url",
        default="https://www.sanskrit-lexicon.uni-koeln.de/scans/awork/apidev",
        help="Base URL of the deployed apidev directory.",
    )
    parser.add_argument(
        "--delay",
        type=float,
        default=10.0,
        help="Seconds to sleep between requests (default: 10s for Cologne etiquette).",
    )
    parser.add_argument("--timeout", type=float, default=15.0, help="Per-request timeout in seconds.")
    args = parser.parse_args()
    base = args.base_url.rstrip("/")

    checks = [
        ("getword missing key -> 400", f"{base}/getword.php?dict=mw", lambda s, b: s == 400),
        (
            "getword single key (rAma)",
            f"{base}/getword.php?dict=mw&key=rAma&input=hk&output=deva",
            lambda s, b: s == 200 and len(b.strip()) > 0,
        ),
        (
            "getword_batch parity (rAma,guru)",
            f"{base}/getword_batch.php?dict=mw&keys=rAma,guru&input=hk&output=deva",
            lambda s, b: s == 200 and len(json.loads(b)) == 2 and all(r.get("status") == 200 for r in json.loads(b)),
        ),
        (
            "transcoder velthuis input (raama)",
            f"{base}/getword.php?dict=mw&key=raama&input=velthuis&output=roman",
            lambda s, b: s == 200 and "rāma" in b.lower(),
        ),
        (
            "listview og:title",
            f"{base}/listview.php?dict=mw",
            lambda s, b: s == 200 and "og:title" in b,
        ),
        (
            "servepdf missing params -> 400",
            f"{base}/servepdf.php",
            lambda s, b: s == 400,
        ),
    ]

    failures = 0
    for idx, (label, url, predicate) in enumerate(checks):
        if idx > 0 and args.delay > 0:
            time.sleep(args.delay)
        try:
            status, body = fetch(url, args.timeout)
            ok = predicate(status, body)
        except (urllib.error.URLError, json.JSONDecodeError, ValueError, OSError) as exc:
            print(f"FAIL  {label}: {exc}")
            failures += 1
            continue
        if ok:
            print(f"OK    {label} (HTTP {status})")
        else:
            print(f"FAIL  {label} (HTTP {status})")
            failures += 1

    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
