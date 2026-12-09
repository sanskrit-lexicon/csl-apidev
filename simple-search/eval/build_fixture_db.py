"""Build a minimal, deterministic simple-search/hwnorm1/hwnorm1c.sqlite fixture DB.

Seeds headwords from eval/fixtures.json and eval/gold.tsv so eval_search.py
--local-php can exercise the real simple-search/v1.2 PHP engine offline in CI
without requiring the full Cologne SQLite databases.
"""

import json
import os
import re
import sqlite3
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
SIMPLE_SEARCH_DIR = os.path.dirname(HERE)
DEFAULT_DB = os.path.join(SIMPLE_SEARCH_DIR, "hwnorm1", "hwnorm1c.sqlite")
DEFAULT_GOLD = os.path.join(HERE, "gold.tsv")
DEFAULT_FIXTURES = os.path.join(HERE, "fixtures.json")

_HOMORGANIC = {
    "k": "N", "K": "N", "g": "N", "G": "N", "N": "N",
    "c": "Y", "C": "Y", "j": "Y", "J": "Y", "Y": "Y",
    "w": "R", "W": "R", "q": "R", "Q": "R", "R": "R",
    "t": "n", "T": "n", "d": "n", "D": "n", "n": "n",
    "p": "m", "P": "m", "b": "m", "B": "m", "m": "m",
}


def dalnorm_normalize(key: str) -> str:
    """Mirror Dalnorm::normalize() in simple-search/v1.2/dalnorm.php."""
    a = re.sub(
        r"(M)([kKgGNcCjJYwWqQRtTdDnpPbBm])",
        lambda m: _HOMORGANIC[m.group(2)] + m.group(2),
        key,
    )
    a = re.sub(r"([fF])([rR])", r"\1", a)
    a = re.sub(r"([rR])([fF])", r"\1", a)
    a = a.replace("C", "cC")
    return a


def build_db(db_path: str = DEFAULT_DB, gold_path: str = DEFAULT_GOLD, fixtures_path: str = DEFAULT_FIXTURES) -> int:
    hw_dicts: dict[str, set[str]] = {}

    if os.path.isfile(fixtures_path):
        with open(fixtures_path, encoding="utf-8") as fh:
            fix = json.load(fh)
        for k, hws in fix.items():
            if k.startswith("_") or not isinstance(hws, list):
                continue
            dct = k.split("|", 1)[0].upper()
            for hw in hws:
                hw_dicts.setdefault(hw, set()).add(dct)

    if os.path.isfile(gold_path):
        with open(gold_path, encoding="utf-8") as fh:
            for raw in fh:
                line = raw.rstrip("\r\n")
                if not line.strip() or line.lstrip().startswith("#"):
                    continue
                parts = line.split("\t")
                if len(parts) < 4:
                    continue
                dct = parts[2].strip().upper()
                intended = parts[3].strip()
                if intended:
                    hw_dicts.setdefault(intended, set()).add(dct)

    # Group by normalized key -> "hw1:DICT1,DICT2;hw2:DICT1"
    norm_entries: dict[str, list[str]] = {}
    for hw, dicts in sorted(hw_dicts.items()):
        nkey = dalnorm_normalize(hw)
        entry = f"{hw}:{','.join(sorted(dicts))}"
        norm_entries.setdefault(nkey, []).append(entry)

    os.makedirs(os.path.dirname(db_path), exist_ok=True)
    if os.path.exists(db_path):
        os.remove(db_path)

    conn = sqlite3.connect(db_path)
    try:
        conn.execute("CREATE TABLE hwnorm1c (key TEXT PRIMARY KEY, data TEXT)")
        rows = [(nkey, ";".join(entries)) for nkey, entries in sorted(norm_entries.items())]
        conn.executemany("INSERT INTO hwnorm1c (key, data) VALUES (?, ?)", rows)
        conn.commit()
    finally:
        conn.close()
    return len(norm_entries)


if __name__ == "__main__":
    count = build_db()
    print(f"build_fixture_db: wrote {count} normalized keys to {DEFAULT_DB}")
    sys.exit(0)
