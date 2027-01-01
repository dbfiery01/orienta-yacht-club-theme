#!/usr/bin/env python3
"""Bermuda buoys, beacons, lights, wrecks and rocks for the chart
(assets/bda-aton.json). NOAA doesn't chart Bermuda, so its chart shows none
there (Brad 2026-12-31: "where are the buoys?").

Source: OpenSeaMap / OpenStreetMap seamarks (ODbL, (c) OpenStreetMap
contributors), fetched by .github/workflows/bda-aton.yml into
tools/bda/raw/osm-seamarks.json. Not for navigation.

Each entry: [lat, lon, kind, colour, name, light] with kind one of
port/stbd (lateral buoy or beacon, IALA B: port = green, starboard = red),
card-n/e/s/w, special, safe, danger, light, lighthouse, wreck, rock, ais.
"""
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, 'bda', 'raw', 'osm-seamarks.json')
OUT = os.path.join(HERE, '..', 'assets', 'bda-aton.json')
COL = {'red': 'R', 'green': 'G', 'white': 'W', 'yellow': 'Y', 'blue': 'Bu', 'violet': 'Vi', 'orange': 'Or'}


def light(t):
    """'Fl(2) W 20s 110ft 20M' style text from seamark:light[:n]:* tags"""
    out = []
    for p in ['seamark:light:'] + ['seamark:light:%d:' % i for i in range(1, 7)]:
        ch = t.get(p + 'character')
        if not ch:
            continue
        s = ch + ('(%s)' % t[p + 'group'] if t.get(p + 'group') else '')
        cols = ''.join(COL.get(c, c[:1].upper()) for c in t.get(p + 'colour', '').split(';') if c)
        if cols:
            s += ' ' + cols
        if t.get(p + 'period'):
            s += ' %ss' % t[p + 'period']
        if t.get(p + 'height'):
            try:
                s += ' %dft' % round(float(t[p + 'height']) / 0.3048)
            except ValueError:
                pass
        if t.get(p + 'range'):
            s += ' %sM' % t[p + 'range']
        if t.get(p + 'sector_start') and t.get(p + 'sector_end'):
            s += ' (%s°–%s°)' % (t[p + 'sector_start'], t[p + 'sector_end'])
        if s not in out:
            out.append(s)
    return '; '.join(out)


def main():
    els = json.load(open(SRC))['elements']
    out = []
    for e in els:
        t = e.get('tags', {})
        ty = t.get('seamark:type', '')
        la = e.get('lat', e.get('center', {}).get('lat'))
        lo = e.get('lon', e.get('center', {}).get('lon'))
        if la is None:
            continue
        name = t.get('seamark:name') or t.get('name') or ''
        lt = light(t)
        col = ''
        if ty in ('buoy_lateral', 'beacon_lateral'):
            cat = t.get('seamark:%s:category' % ty, '')
            kind = 'port' if cat == 'port' else 'stbd' if cat == 'starboard' else None
            if kind is None:
                c = t.get('seamark:%s:colour' % ty, '')
                kind = 'port' if c.startswith('green') else 'stbd'
            kind += '-b' if ty.startswith('beacon') else ''
        elif ty in ('buoy_cardinal', 'beacon_cardinal'):
            kind = 'card-' + t.get('seamark:%s:category' % ty, 'north')[:1]
        elif ty in ('buoy_special_purpose', 'beacon_special_purpose'):
            kind = 'ais' if t.get('seamark:radio_station:category') == 'ais' and not lt else 'special'
        elif ty in ('buoy_safe_water', 'beacon_safe_water'):
            kind = 'safe'
        elif ty in ('buoy_isolated_danger', 'beacon_isolated_danger'):
            kind = 'danger'
        elif ty == 'virtual_aton':
            kind = 'ais'
        elif ty == 'light_major':
            kind = 'lighthouse'
        elif ty in ('light_minor', 'light'):
            kind = 'light'
            c = t.get('seamark:light:colour') or t.get('seamark:light:1:colour') or ''
            col = COL.get(c.split(';')[0], '')
        elif ty == 'wreck':
            kind = 'wreck'
            wc = t.get('seamark:wreck:category', '')
            d = t.get('seamark:wreck:depth')
            lt = ' '.join(x for x in [{'dangerous': 'dangerous wreck', 'non-dangerous': 'wreck, not dangerous',
                                       'hull_showing': 'wreck, hull showing'}.get(wc, 'wreck'),
                                      ('%d ft' % int(float(d) / 0.3048)) if d else ''] if x)
        elif ty == 'rock':
            kind = 'rock'
            lt = {'awash': 'rock awash', 'submerged': 'submerged rock', 'dry': 'rock, dries',
                  'covers': 'rock, covers and uncovers'}.get(t.get('seamark:rock:water_level', ''), 'rock')
        else:
            continue
        out.append([round(la, 5), round(lo, 5), kind, col, name, lt])
    out.sort(key=lambda r: (r[2], r[0]))
    with open(OUT, 'w') as f:
        json.dump({'source': 'OpenSeaMap / OpenStreetMap seamarks (ODbL, © OpenStreetMap contributors). Not for navigation.',
                   'marks': out}, f, separators=(',', ':'), ensure_ascii=False)
    kinds = {}
    for r in out:
        kinds[r[2]] = kinds.get(r[2], 0) + 1
    print(len(out), 'marks', kinds)


if __name__ == '__main__':
    main()
