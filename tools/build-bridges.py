#!/usr/bin/env python3
"""Bridge and overhead cable clearances from the NOAA U.S. Coast Pilot
"Structures across ..." tables -> assets/bridges/bridges.json.

Brad, 2027-01-02: bridge clearances should come from the Coast Pilot (NOAA's
sailing directions, figures from the Coast Guard's bridge permits), stored
separately on the server so the map labels and Identify look them up fast.
The chart (ENC) figures stay as the fallback where the Coast Pilot has no
table row for a span.

Input: tools/coast-pilot/cp<N>.txt.gz (pdftotext -layout of each volume,
fetched by .github/workflows/coast-pilot.yml; NOAA is blocked from the cloud
sandboxes). Only table rows with a latitude/longitude are used, so every
record has a position. Prose mentions ("has a clearance of 65 feet") are not
parsed: too easy to pick the wrong bridge.

Output: bridges.json {built, source:{vol: edition}, rows:[{lat, lon, name,
type, k: bridge|cable, hz: horizontal ft, v: vertical ft, vd/vu: lift span
down/up ft, info, vol, table}]} and review.csv (every row, for checking).
Usage: tools/build-bridges.py tools/coast-pilot assets/bridges
"""
import csv, glob, gzip, json, os, re, sys, time

LAT = re.compile(r"(\d{1,2})\s*°\s*(\d{1,2})\s*'\s*(\d{1,2}(?:\.\d+)?)\s*\"\s*N\.?,?")
LON = re.compile(r"(\d{1,3})\s*°\s*(\d{1,2})\s*'\s*(\d{1,2}(?:\.\d+)?)\s*\"\s*W\.?")
HEAD = re.compile(r"Structures across (.+?)(?:\s{3,}|$)")
NUM = re.compile(r"\d+(?:\.\d+)?")
TYPES = ['vertical lift', 'bascule', 'swing', 'lift', 'fixed', 'pontoon', 'retractable', 'power', 'telephone', 'television', 'pipeline', 'conveyor']


def dms(m):
    return int(m.group(1)) + int(m.group(2)) / 60 + float(m.group(3)) / 3600


def edition(text):
    m = re.search(r'(\d{4}) \((\d+)(?:st|nd|rd|th)\) Edition', text[:5000])
    return '%s (%s edition)' % (m.group(1), m.group(2)) if m else ''


def header_cols(lines, i0, c0):
    """column starts of Type / Location / Horizontal / Vertical / Information from the lines below the heading"""
    cols = {}
    for ln in lines[i0:i0 + 8]:
        seg = ln[c0:]
        for key, pats in (('type', [r'(?<![•\w])Type\b']), ('loc', [r'\bLocation\b']), ('mile', [r'\bMiles?\*?(?=\s)']),
                          ('hz', [r'\bHorizontal\b', r'Clear Width', r'Draw or Span']),
                          ('v', [r'\bVertical', r'Clear Height', r'Mean High Water']), ('info', [r'\bInformation\b'])):
            if key in cols:
                continue
            for p in pats:
                m = re.search(p, seg)
                if m:
                    cols[key] = c0 + m.start()
                    break
        if 'loc' in cols and 'v' in cols and LAT.search(ln):
            break
    return cols


def parse_vertical(t):
    t = t.strip()
    d = re.search(r'(\d+(?:\.\d+)?)\s*\(down\)', t)
    u = re.search(r'(\d+(?:\.\d+)?)\s*\(up\)', t)
    if d or u:
        return None, float(d.group(1)) if d else None, float(u.group(1)) if u else None
    m = NUM.match(t)
    return (float(m.group(0)) if m else None), None, None


def parse_volume(path, vol):
    text = gzip.open(path, 'rt', encoding='utf-8', errors='replace').read()
    lines = text.split('\n')
    rows = []
    i = 0
    while i < len(lines):
        m = HEAD.search(lines[i])
        if not m:
            i += 1
            continue
        table = m.group(1).strip()
        c0 = max(0, m.start() - 2)
        cols = header_cols(lines, i + 1, c0)
        if 'loc' not in cols or 'v' not in cols:
            i += 1
            continue
        # the table runs until the next heading, a page footer, or 60 lines without a row
        j, last, pend = i + 1, i + 1, None
        while j < len(lines) and j - last < 60:
            ln = lines[j]
            if HEAD.search(ln) or re.search(r'U\.S\. Coast Pilot \d, Chapter', ln):
                break
            seg = ln[c0:]
            lm = LAT.search(seg)
            if lm and abs((c0 + lm.start()) - cols['loc']) <= 12:
                last = j
                lo = LON.search(seg, lm.end())
                lon_line = j
                if not lo:
                    for k in (j + 1, j + 2):
                        if k < len(lines):
                            lo = LON.search(lines[k][c0:])
                            if lo and abs((c0 + lo.start()) - cols['loc']) <= 14:
                                lon_line = k
                                break
                            lo = None
                if not lo:
                    j += 1
                    continue
                lat, lon = dms(lm), -dms(lo)
                name = seg[:lm.start()]
                typ = ''
                if 'type' in cols and cols['type'] > c0:
                    name, typ = seg[:cols['type'] - c0], seg[cols['type'] - c0:lm.start()]
                name = re.sub(r'\s+', ' ', name).strip(' •')
                typ = re.sub(r'\s+', ' ', typ).strip()
                # name continued on the next line(s), left of the location column (wrapped names)
                for k in range(j + 1, min(j + 3, len(lines))):
                    nxt = lines[k][c0:cols['type'] if 'type' in cols else cols['loc']]
                    if LAT.search(lines[k][c0:]) or not nxt.strip() or re.match(r'^\s{0,3}\(', nxt):
                        break
                    if k <= lon_line or (nxt.strip() and nxt.strip()[0].islower()):
                        name += ' ' + re.sub(r'\s+', ' ', nxt).strip()
                    else:
                        break
                rest = ln[c0 + lo.end():] if lon_line == j else ln[c0 + lm.end():]
                restc = (c0 + lo.end()) if lon_line == j else (c0 + lm.end())
                hz = vt = info = ''
                for tm in re.finditer(r'\S(?:.*?\S)?(?=\s{2,}|$)', rest):
                    c = restc + tm.start()
                    tok = tm.group(0)
                    key = min((k for k in ('mile', 'hz', 'v', 'info') if k in cols), key=lambda k: abs(cols[k] - c))
                    if 'info' in cols and c >= cols['info'] - 2:
                        key = 'info'
                    if key == 'mile':
                        continue
                    if key == 'hz':
                        hz += ' ' + tok
                    elif key == 'v':
                        vt += ' ' + tok
                    else:
                        info += ' ' + tok
                if '(down)' in vt and '(up)' not in vt and 'v' in cols:   # lift span: "55 (down)" / "136 (up)" on the next line
                    for k2 in (j + 1, j + 2):
                        if k2 < len(lines):
                            um = re.search(r'(\d+(?:\.\d+)?)\s*\(up\)', lines[k2][max(0, cols['v'] - 6):cols['v'] + 24])
                            if um:
                                vt += ' ' + um.group(0)
                                break
                v, vd, vu = parse_vertical(vt)
                hm = NUM.match(hz.strip())
                low = (name + ' ' + typ).lower()
                k = 'cable' if re.search(r'cable|power line|pipeline|conveyor|aerial', low) else 'bridge'
                if not typ:
                    tm2 = re.search(r'\(([^)]*)\)', name)
                    typ = tm2.group(1) if tm2 else ''
                if v is None and vd is None and vu is None:
                    j += 1
                    continue
                rows.append({'lat': round(lat, 6), 'lon': round(lon, 6), 'name': name, 'type': typ, 'k': k,
                             'hz': float(hm.group(0)) if hm else None, 'v': v, 'vd': vd, 'vu': vu,
                             'info': re.sub(r'\s+', ' ', info).strip(), 'vol': vol, 'table': table})
            j += 1
        i = j
    return rows, edition(text)


def main(src, out):
    allrows, eds = [], {}
    for v in (1, 2, 3, 4):
        p = os.path.join(src, 'cp%d.txt.gz' % v)
        if not os.path.exists(p):
            continue
        rows, ed = parse_volume(p, v)
        eds[str(v)] = ed
        allrows += rows
        print('Coast Pilot %d: %d rows (%s)' % (v, len(rows), ed), file=sys.stderr)
    # the same structure listed twice (table repeated across a page break)
    seen, uniq = set(), []
    for r in allrows:
        key = (round(r['lat'], 4), round(r['lon'], 4), r['v'], r['vd'], r['vu'])
        if key in seen:
            continue
        seen.add(key)
        uniq.append({k: v for k, v in r.items() if v not in (None, '')})
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, 'bridges.json'), 'w') as fh:
        json.dump({'built': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime()), 'source': eds, 'rows': uniq}, fh, separators=(',', ':'))
    with open(os.path.join(out, 'review.csv'), 'w', newline='') as fh:
        w = csv.writer(fh)
        w.writerow(['vol', 'table', 'name', 'type', 'kind', 'lat', 'lon', 'horizontal_ft', 'vertical_ft', 'down_ft', 'up_ft', 'info'])
        for r in uniq:
            w.writerow([r.get('vol'), r.get('table'), r.get('name'), r.get('type', ''), r.get('k'), r.get('lat'), r.get('lon'), r.get('hz', ''), r.get('v', ''), r.get('vd', ''), r.get('vu', ''), r.get('info', '')])
    print('rows', len(uniq), file=sys.stderr)


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2])
