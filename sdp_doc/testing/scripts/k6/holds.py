"""Per hold level of the `load` profile (ramp 1 min, hold 3 min per level: 10, 25, 50, 100, 150, 200 users).

    python holds.py <result.csv.gz> [--out <file.md>]

For each level's 3-minute hold: requests, requests per second, median, p95, errors, and the
failures split into timeouts (k6's 60 s limit, status 0) and server errors (5xx). Also the whole run.
"""
import csv, gzip, sys
from collections import defaultdict

LEVELS = [10, 25, 50, 100, 150, 200]


def pct(v, p):
    if not v:
        return float('nan')
    v = sorted(v); k = (len(v) - 1) * p; f = int(k); c = min(f + 1, len(v) - 1)
    return v[f] + (v[c] - v[f]) * (k - f)


def main(path, out=None):
    reqs = []  # (t, duration ms, status, failed)
    with gzip.open(path, 'rt', encoding='utf-8') as fh:
        for r in csv.DictReader(fh):
            if r['metric_name'] != 'http_req_duration':
                continue
            st = int(float(r.get('status') or 0))
            reqs.append((int(r['timestamp']), float(r['metric_value']), st, st == 0 or st >= 400))
    t0 = min(t for t, *_ in reqs)
    rows = ['| Level (hold) | Requests | Requests/s | Median | p95 | Errors | Timeouts | 5xx |', '|---:|---:|---:|---:|---:|---:|---:|---:|']
    def line(label, sel, secs):
        d = [x[1] for x in sel]; fail = sum(x[3] for x in sel)
        return (f"| {label} | {len(sel):,} | {len(sel) / secs:.1f} | {pct(d, .5) / 1000:.2f} s | {pct(d, .95) / 1000:.1f} s | "
                f"{fail / len(sel) * 100:.2f}% | {sum(x[2] == 0 for x in sel)} | {sum(x[2] >= 500 for x in sel)} |")
    for i, n in enumerate(LEVELS):
        a, b = t0 + (i * 4 + 1) * 60, t0 + (i * 4 + 4) * 60
        sel = [x for x in reqs if a <= x[0] < b]
        rows.append(line(f'{n} users', sel, 180))
    rows.append(line('**Whole run**', reqs, max(t for t, *_ in reqs) - t0 + 1))
    codes = defaultdict(int)
    for x in reqs:
        if x[3]:
            codes[x[2]] += 1
    text = '\n'.join(rows) + '\n\nFailures by status: ' + ', '.join(f'{k or "timeout"}: {v}' for k, v in sorted(codes.items())) + '\n'
    if out:
        open(out, 'w', encoding='utf-8').write(text)
    print(text)


if __name__ == '__main__':
    args = sys.argv[1:]
    out = args[args.index('--out') + 1] if '--out' in args else None
    main(args[0], out)
