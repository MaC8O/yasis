"""Summarise a k6 CSV result (k6 run --out csv=<file>.csv.gz).

    python analyse.py <result.csv.gz> [--steps]

Prints markdown: per page (the request's `name` tag) the count, median, p95, max and error rate;
with --steps, the same overall per load level (the number of active virtual users), which is how
the point where response times or errors degrade is found.
"""
import csv
import gzip
import sys
from collections import defaultdict


def pct(values, p):
    if not values:
        return float('nan')
    v = sorted(values)
    k = (len(v) - 1) * p
    f = int(k)
    c = min(f + 1, len(v) - 1)
    return v[f] + (v[c] - v[f]) * (k - f)


def main(path, steps=False):
    dur = defaultdict(list)
    fails = defaultdict(int)
    reqs = defaultdict(int)
    vus_at = {}
    timeline = []  # (second, duration, failed)
    opener = gzip.open if path.endswith('.gz') else open
    with opener(path, 'rt', newline='', encoding='utf-8') as fh:
        for row in csv.DictReader(fh):
            m = row['metric_name']
            t = int(float(row['timestamp']))
            if m == 'vus':
                vus_at[t] = int(float(row['metric_value']))
            elif m == 'http_req_duration':
                name = row.get('name') or row.get('url')
                if row.get('kind') == 'lockout':
                    continue
                d = float(row['metric_value'])
                dur[name].append(d)
                timeline.append([t, d, None])
            elif m == 'http_req_failed':
                name = row.get('name') or row.get('url')
                if row.get('kind') == 'lockout':
                    continue
                reqs[name] += 1
                failed = float(row['metric_value']) > 0
                fails[name] += failed
                # pair with the duration recorded just before for the same request
                for item in reversed(timeline[-50:]):
                    if item[2] is None and item[0] == t:
                        item[2] = failed
                        break

    print('| Page | Requests | Median (ms) | p95 (ms) | Max (ms) | Errors |')
    print('|---|---:|---:|---:|---:|---:|')
    for name in sorted(dur, key=lambda n: -pct(dur[n], 0.95)):
        v = dur[name]
        print(f'| {name} | {len(v)} | {pct(v, .5):.0f} | {pct(v, .95):.0f} | {max(v):.0f} | {100 * fails[name] / max(reqs[name], 1):.1f}% |')
    allv = [d for v in dur.values() for d in v]
    total_f = sum(fails.values())
    total_r = sum(reqs.values())
    print(f'| **All requests** | {len(allv)} | {pct(allv, .5):.0f} | {pct(allv, .95):.0f} | {max(allv):.0f} | {100 * total_f / max(total_r, 1):.2f}% |')

    if steps and vus_at:
        # Group each request by the virtual-user count at that second (nearest earlier sample).
        secs = sorted(vus_at)
        import bisect
        level = defaultdict(lambda: [[], 0, 0])
        for t, d, failed in timeline:
            i = bisect.bisect_right(secs, t) - 1
            v = vus_at[secs[max(i, 0)]]
            bucket = level[v]
            bucket[0].append(d)
            bucket[1] += 1
            bucket[2] += 1 if failed else 0
        print()
        print('| Active users | Requests | Requests/s | Median (ms) | p95 (ms) | Errors |')
        print('|---:|---:|---:|---:|---:|---:|')
        span = defaultdict(set)
        for t, *_ in timeline:
            i = bisect.bisect_right(secs, t) - 1
            span[vus_at[secs[max(i, 0)]]].add(t)
        for v in sorted(level):
            d, n, f = level[v]
            if n < 20:
                continue
            print(f'| {v} | {n} | {n / max(len(span[v]), 1):.1f} | {pct(d, .5):.0f} | {pct(d, .95):.0f} | {100 * f / n:.1f}% |')


if __name__ == '__main__':
    main(sys.argv[1], '--steps' in sys.argv)
