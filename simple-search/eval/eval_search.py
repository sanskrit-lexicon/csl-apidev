"""
eval_search.py -- measurable IR evaluation for simple-search.

Roadmap: simple-search/roadmap_dh.md  Stream D.

Scores the live getword_list_1.0.php (or cached fixtures) against a gold set of
query -> intended-headword pairs, and reports:
  P@1        precision at 1   (is the intended dicthw ranked first?)
  recall@K   is the intended dicthw anywhere in the top K?
  MRR        mean reciprocal rank of the intended dicthw
  mean#      mean number of results per query  <-- the OVERGENERATION metric
Split by input mode (default vs precise), because overgeneration is a
default-mode phenomenon (restrict_to_user_word collapses precise input).

A zero-result gold row (empty 'intended') is a "should return nothing" case:
correct iff the engine returns an empty list.

A gold row with expect="aspirational" (6th tsv column) is DESIGNED to miss
under v1.1/v1.2 as specified (Stream-A lemmatization targets, or a ranking
constraint the design intentionally keeps below rank 1, e.g. `rama`). Such
rows are still scored and printed, but reported in their own bucket and
excluded from the ALL/default/precise gate -- otherwise the gate is
unsatisfiable by construction (H122/M1).

Usage:
  python eval_search.py                 # offline: scores eval/fixtures.json
  python eval_search.py --live          # scores the live API (needs network)
  python eval_search.py --k 5 --gold gold.tsv --fixtures fixtures.json
"""
import argparse
import json
import math
import os
import random
import socket
import subprocess
import sys
import time
import urllib.parse
import urllib.request

sys.stdout.reconfigure(encoding='utf-8')

HERE = os.path.dirname(os.path.abspath(__file__))
REPO_ROOT = os.path.normpath(os.path.join(HERE, '..', '..'))
API = ("https://www.sanskrit-lexicon.uni-koeln.de/scans/csl-apidev/"
       "simple-search/v1.1/getword_list_1.0.php")
PRECISE = {'slp1', 'deva', 'iast', 'hk', 'itrans'}   # non-default input modes


def start_local_php_server():
    sys.path.insert(0, HERE)
    import build_fixture_db
    build_fixture_db.build_db()
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind(('127.0.0.1', 0))
        port = s.getsockname()[1]
    proc = subprocess.Popen(
        ['php', '-S', f'127.0.0.1:{port}', '-t', REPO_ROOT],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    url = f'http://127.0.0.1:{port}/simple-search/v1.2/getword_list_1.0.php'
    for _ in range(40):
        try:
            with socket.create_connection(('127.0.0.1', port), timeout=0.2):
                return proc, url
        except OSError:
            time.sleep(0.1)
    proc.terminate()
    raise RuntimeError('Failed to start local php -S server for eval')

def load_gold(path):
    rows = []
    with open(path, encoding='utf-8') as f:
        for line in f:
            line = line.rstrip('\n')
            if not line.strip() or line.lstrip().startswith('#'):
                continue
            parts = line.split('\t')
            while len(parts) < 6:
                parts.append('')
            q, inp, dic, intended, note, expect = parts[:6]
            rows.append({'query': q, 'input': inp, 'dict': dic,
                         'intended': intended.strip(), 'note': note,
                         'expect': expect.strip()})
    return rows

def fetch_live(row, timeout=90, api_url=API):
    qs = urllib.parse.urlencode({'dict': row['dict'], 'input': row['input'],
                                 'output': 'iast', 'key': row['query']})
    with urllib.request.urlopen(api_url + '?' + qs, timeout=timeout) as r:
        data = json.load(r)
    return [x.get('dicthw', '') for x in data.get('result', [])]

def fetch_fixture(row, fix):
    key = '{}|{}|{}'.format(row['dict'], row['input'], row['query'])
    v = fix.get(key)
    return None if v is None else list(v)   # None = not cached; offline run skips it

def rank_of(intended, dicthws):
    for i, d in enumerate(dicthws):
        if d == intended:
            return i + 1
    return 0

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--live', action='store_true', help='hit the live API')
    ap.add_argument('--local-php', action='store_true',
                    help='boot php -S against fixture hwnorm1c.sqlite and score simple-search/v1.2')
    ap.add_argument('--k', type=int, default=5)
    ap.add_argument('--bootstrap', type=int, default=0,
                    help='if > 0, print 95%% bootstrap CIs with N resamples')
    ap.add_argument('--json', action='store_true', help='emit machine-readable JSON summary')
    ap.add_argument('--min-p1', type=float, default=None, help='fail if ALL P@1 < threshold')
    ap.add_argument('--min-p5', type=float, default=None, help='fail if ALL P@K < threshold')
    ap.add_argument('--min-mrr', type=float, default=None, help='fail if ALL MRR < threshold')
    ap.add_argument('--min-ndcg', type=float, default=None, help='fail if ALL NDCG@K < threshold')
    ap.add_argument('--gold', default=os.path.join(HERE, 'gold.tsv'))
    ap.add_argument('--fixtures', default=os.path.join(HERE, 'fixtures.json'))
    a = ap.parse_args()

    gold = load_gold(a.gold)
    fix = {}
    php_proc = None
    api_url = API
    if a.local_php:
        php_proc, api_url = start_local_php_server()
    elif not a.live:
        with open(a.fixtures, encoding='utf-8') as f:
            fix = json.load(f)

    buckets = {'all': [], 'default': [], 'precise': [], 'aspirational': []}
    try:
        if not a.json:
            print(f"{'query':<13} {'input':<7} {'#res':>4} {'rank':>5} {'rr':>5}  note")
            print('-' * 64)
        for row in gold:
            dh = fetch_live(row, api_url=api_url) if (a.live or a.local_php) else fetch_fixture(row, fix)
            if dh is None:        # no fixture offline; this row is scored only with --live
                if not a.json:
                    print(f"{row['query']:<13} {row['input']:<7}  -- no fixture, skipped offline (use --live) --")
                continue
            n = len(dh)
            if row['intended'] == '':                 # zero-result case
                correct = (n == 0)
                rank, rr = (0, 1.0 if correct else 0.0)
                p1 = 1.0 if correct else 0.0
                rec = 1.0 if correct else 0.0
                prec_k = 1.0 if correct else 0.0
                ndcg = 1.0 if correct else 0.0
            else:
                rank = rank_of(row['intended'], dh)
                rr = (1.0 / rank) if rank else 0.0
                p1 = 1.0 if rank == 1 else 0.0
                rec = 1.0 if (rank and rank <= a.k) else 0.0
                prec_k = (1.0 / min(n, a.k)) if (rank and rank <= a.k and n > 0) else 0.0
                ndcg = (1.0 / math.log2(rank + 1)) if (rank and rank <= a.k) else 0.0
            f1_k = (2.0 * prec_k * rec / (prec_k + rec)) if (prec_k + rec) > 0 else 0.0
            rec_row = {'n': n, 'rr': rr, 'p1': p1, 'rec': rec, 'prec_k': prec_k, 'f1_k': f1_k, 'ndcg': ndcg}
            if row['expect'] == 'aspirational':
                buckets['aspirational'].append(rec_row)
            else:
                buckets['all'].append(rec_row)
                buckets['precise' if row['input'] in PRECISE else 'default'].append(rec_row)
            if not a.json:
                tag = ' [aspirational]' if row['expect'] == 'aspirational' else ''
                rank_str = str(rank) if rank else '-'
                print(f"{row['query']:<13} {row['input']:<7} {n:>4} {rank_str:>5} {rr:>5.2f}  {row['note']}{tag}")
    finally:
        if php_proc is not None:
            php_proc.terminate()
            php_proc.wait(timeout=5)

    source_label = 'LOCAL PHP v1.2' if a.local_php else ('LIVE API' if a.live else 'fixtures.json')
    summary = {}
    def summ(name, rs):
        if not rs:
            return
        k = len(rs)
        summary[name] = {
            'n': k,
            'p_at_1': round(sum(r['p1'] for r in rs) / k, 4),
            'p_at_k': round(sum(r['prec_k'] for r in rs) / k, 4),
            'recall_at_k': round(sum(r['rec'] for r in rs) / k, 4),
            'f1_at_k': round(sum(r['f1_k'] for r in rs) / k, 4),
            'mrr': round(sum(r['rr'] for r in rs) / k, 4),
            'ndcg_at_k': round(sum(r['ndcg'] for r in rs) / k, 4),
            'mean_results': round(sum(r['n'] for r in rs) / k, 4),
        }
        if not a.json:
            s = summary[name]
            print(
                f"{name:<9} n={k:<3}  P@1={s['p_at_1']:.2f}  P@{a.k}={s['p_at_k']:.2f}  "
                f"R@{a.k}={s['recall_at_k']:.2f}  F1@{a.k}={s['f1_at_k']:.2f}  "
                f"MRR={s['mrr']:.3f}  NDCG@{a.k}={s['ndcg_at_k']:.3f}  mean#results={s['mean_results']:.2f}"
            )
            if a.bootstrap > 0 and k > 1:
                rng = random.Random(42)
                mrrs, ndcgs = [], []
                for _ in range(a.bootstrap):
                    samp = [rs[rng.randrange(k)] for _ in range(k)]
                    mrrs.append(sum(r['rr'] for r in samp) / k)
                    ndcgs.append(sum(r['ndcg'] for r in samp) / k)
                mrrs.sort(); ndcgs.sort()
                lo = int(0.025 * a.bootstrap); hi = min(a.bootstrap - 1, int(0.975 * a.bootstrap))
                print(f"  95% CI (N={a.bootstrap}): MRR=[{mrrs[lo]:.3f}, {mrrs[hi]:.3f}]  NDCG@{a.k}=[{ndcgs[lo]:.3f}, {ndcgs[hi]:.3f}]")
    if not a.json:
        print('-' * 64)
        print(f'source: {source_label}')
    summ('ALL', buckets['all'])
    summ('default', buckets['default'])
    summ('precise', buckets['precise'])
    summ('aspirational', buckets['aspirational'])
    if a.json:
        print(json.dumps({'source': source_label, 'k': a.k, 'buckets': summary}, indent=2))
    elif buckets['aspirational']:
        print('(aspirational rows are DESIGNED to miss under v1.1/v1.2 as')
        print(' specified -- excluded from the ALL/default/precise gate above;')
        print(' see the "expect" column in gold.tsv and eval/readme.md.)')

    all_stats = summary.get('ALL', {})
    gate_failures = []
    for flag, key, thresh in [
        ('--min-p1', 'p_at_1', a.min_p1),
        ('--min-p5', 'p_at_k', a.min_p5),
        ('--min-mrr', 'mrr', a.min_mrr),
        ('--min-ndcg', 'ndcg_at_k', a.min_ndcg),
    ]:
        if thresh is not None and all_stats.get(key, 0.0) < thresh:
            gate_failures.append(f'{flag}: {key}={all_stats.get(key, 0.0):.4f} < {thresh:.4f}')
    if gate_failures:
        for msg in gate_failures:
            print(f'GATE FAIL: {msg}', file=sys.stderr)
        sys.exit(1)

if __name__ == '__main__':
    main()
