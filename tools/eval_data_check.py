"""Schema and coverage validator for simple-search/eval/gold.tsv and fixtures.json."""

import argparse
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
EVAL_DIR = os.path.normpath(os.path.join(HERE, "..", "simple-search", "eval"))
GOLD_PATH = os.path.join(EVAL_DIR, "gold.tsv")
FIXTURES_PATH = os.path.join(EVAL_DIR, "fixtures.json")

VALID_INPUTS = {"default", "iast", "hk", "slp1", "deva", "velthuis", "itrans"}
VALID_EXPECTS = {"", "aspirational", "gate"}


def main() -> int:
    ap = argparse.ArgumentParser(description="Validate simple-search gold.tsv and fixtures.json.")
    ap.add_argument("--strict", action="store_true", help="Fail if any gate row lacks a fixture.")
    args = ap.parse_args()

    errors = 0
    if not os.path.isfile(GOLD_PATH):
        print(f"ERROR: missing {GOLD_PATH}", file=sys.stderr)
        return 1
    if not os.path.isfile(FIXTURES_PATH):
        print(f"ERROR: missing {FIXTURES_PATH}", file=sys.stderr)
        return 1

    with open(FIXTURES_PATH, encoding="utf-8") as fh:
        fixtures = json.load(fh)
    if not isinstance(fixtures, dict) or not fixtures:
        print("ERROR: fixtures.json must be a non-empty JSON object", file=sys.stderr)
        return 1

    gate_rows = 0
    covered_gate_rows = 0
    total_rows = 0

    with open(GOLD_PATH, encoding="utf-8") as fh:
        for lineno, raw in enumerate(fh, start=1):
            line = raw.rstrip("\r\n")
            if not line.strip() or line.lstrip().startswith("#"):
                continue
            parts = line.split("\t")
            if len(parts) < 5 or len(parts) > 6:
                print(f"ERROR: gold.tsv:{lineno}: expected 5-6 tab-separated columns, got {len(parts)}", file=sys.stderr)
                errors += 1
                continue
            query, inp, dct, _intended, _note = parts[:5]
            expect = parts[5] if len(parts) == 6 else ""
            if not query or not dct:
                print(f"ERROR: gold.tsv:{lineno}: empty query or dict", file=sys.stderr)
                errors += 1
                continue
            if inp not in VALID_INPUTS:
                print(f"ERROR: gold.tsv:{lineno}: invalid input '{inp}'", file=sys.stderr)
                errors += 1
            if expect not in VALID_EXPECTS:
                print(f"ERROR: gold.tsv:{lineno}: invalid expect '{expect}'", file=sys.stderr)
                errors += 1

            total_rows += 1
            key = f"{dct}|{inp}|{query}"
            in_fixtures = key in fixtures
            if expect != "aspirational":
                gate_rows += 1
                if in_fixtures:
                    covered_gate_rows += 1

    if gate_rows == 0 or covered_gate_rows == 0:
        print("ERROR: no covered gate rows found in gold.tsv + fixtures.json", file=sys.stderr)
        errors += 1
    if args.strict and covered_gate_rows < gate_rows:
        print(f"ERROR: --strict: {gate_rows - covered_gate_rows} gate row(s) missing fixtures", file=sys.stderr)
        errors += 1

    print(
        f"eval_data_check: total={total_rows} gate={gate_rows} "
        f"fixture_covered_gate={covered_gate_rows} errors={errors}"
    )
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
