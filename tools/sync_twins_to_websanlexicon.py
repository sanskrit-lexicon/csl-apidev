"""Automate the csl-apidev -> csl-websanlexicon guarded twin sync sequence.

Modes:
  --check       Verify all 6 guarded twins match (exit 1 on drift).
  --apply       Copy drifted twins into --websan-dir and run php -l.
  --create-pr   Create an isolated worktree in --websan-dir, apply, commit,
                push, and open a PR in sanskrit-lexicon/csl-websanlexicon.
"""

import argparse
import os
import shutil
import subprocess
import sys
import tempfile

TWINS = [
    ("basicadjust.php", "v02/makotemplates/web/webtc/basicadjust.php"),
    ("basicdisplay.php", "v02/makotemplates/web/webtc/basicdisplay.php"),
    ("getword_data.php", "v02/makotemplates/web/webtc/getword_data.php"),
    ("utilities/transcoder.php", "v02/makotemplates/web/utilities/transcoder.php"),
    ("og_meta.php", "v02/makotemplates/web/og_meta.php"),
    ("link_targets.php", "v02/makotemplates/web/webtc/link_targets.php"),
]


def find_drifted(apidev_dir: str, websan_dir: str) -> list[tuple[str, str]]:
    drifted = []
    for api_rel, web_rel in TWINS:
        src = os.path.join(apidev_dir, api_rel)
        dst = os.path.join(websan_dir, web_rel)
        if not os.path.isfile(src) or not os.path.isfile(dst):
            drifted.append((api_rel, web_rel))
            continue
        with open(src, "rb") as f1, open(dst, "rb") as f2:
            b1 = f1.read().replace(b"\r\n", b"\n")
            b2 = f2.read().replace(b"\r\n", b"\n")
        if b1 != b2:
            drifted.append((api_rel, web_rel))
    return drifted


def apply_sync(apidev_dir: str, websan_dir: str, drifted: list[tuple[str, str]]) -> None:
    for api_rel, web_rel in drifted:
        src = os.path.join(apidev_dir, api_rel)
        dst = os.path.join(websan_dir, web_rel)
        shutil.copyfile(src, dst)
        if dst.endswith(".php"):
            subprocess.run(["php", "-l", dst], check=True)


def main() -> int:
    ap = argparse.ArgumentParser(description="Check or sync guarded twins to csl-websanlexicon.")
    ap.add_argument("--apidev-dir", default=os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    ap.add_argument(
        "--websan-dir",
        default=os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "..", "csl-websanlexicon")),
    )
    mode = ap.add_mutually_exclusive_group(required=True)
    mode.add_argument("--check", action="store_true", help="Exit 1 if any twin has drifted.")
    mode.add_argument("--apply", action="store_true", help="Copy drifted twins into --websan-dir.")
    mode.add_argument("--create-pr", action="store_true", help="Open a sync PR in csl-websanlexicon.")
    ap.add_argument("--branch", default="sync/apidev-twins-auto", help="Branch name for --create-pr.")
    args = ap.parse_args()

    drifted = find_drifted(args.apidev_dir, args.websan_dir)
    if not drifted:
        print("sync_twins: all 6 guarded twins are in sync.")
        return 0

    print("sync_twins: drifted files:")
    for api_rel, web_rel in drifted:
        print(f"  {api_rel} != {web_rel}")

    if args.check:
        return 1

    if args.apply:
        apply_sync(args.apidev_dir, args.websan_dir, drifted)
        print(f"sync_twins: synced {len(drifted)} file(s) into {args.websan_dir}")
        return 0

    # --create-pr
    subprocess.run(["git", "-C", args.websan_dir, "fetch", "origin", "main"], check=True)
    wt_dir = tempfile.mkdtemp(prefix="websan_twin_sync_")
    try:
        subprocess.run(
            ["git", "-C", args.websan_dir, "worktree", "add", "-b", args.branch, wt_dir, "origin/main"],
            check=True,
        )
        apply_sync(args.apidev_dir, wt_dir, drifted)
        files = [w for _, w in drifted]
        subprocess.run(["git", "-C", wt_dir, "add", *files], check=True)
        subprocess.run(
            ["git", "-C", wt_dir, "commit", "-m", "sync: update guarded twins from csl-apidev"],
            check=True,
        )
        subprocess.run(["git", "-C", wt_dir, "push", "-u", "origin", args.branch], check=True)
        body = "Automated twin sync from `sanskrit-lexicon/csl-apidev`:\n\n" + "\n".join(
            f"- `{w}`" for _, w in drifted
        )
        subprocess.run(
            [
                "gh",
                "pr",
                "create",
                "--repo",
                "sanskrit-lexicon/csl-websanlexicon",
                "--base",
                "main",
                "--head",
                args.branch,
                "--title",
                "sync: update guarded twins from csl-apidev",
                "--body",
                body,
            ],
            check=True,
        )
    finally:
        subprocess.run(["git", "-C", args.websan_dir, "worktree", "remove", "--force", wt_dir], check=False)
    return 0


if __name__ == "__main__":
    sys.exit(main())
