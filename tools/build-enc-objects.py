#!/usr/bin/env python3
"""Build the chart's own copy of NOAA chart objects for tap-to-identify.

Brad, 2026-12-31: Identify must not ask NOAA on every tap (NOAA's servers
refused our site that morning). The site keeps its own copy of the charted
objects - rocks, wrecks, obstructions, buoys, beacons, lights, soundings,
depth areas, and caution / restricted / cable / anchorage ... areas with
their notes - read from NOAA's official ENC chart files, refreshed weekly.

Input : NOAA ENC cells (ENC_ROOT/<cell>/<cell>.000 + .001... + .TXT): since
        2026-12-31 NOAA's All-ENCs zip cut by tools/select-enc-cells.py.
Needs : pip install pyogrio geopandas shapely   (GDAL's S-57 reader)
Run   : python3 tools/build-enc-objects.py <unzipped-folder> <out-folder>
Output: <out-folder>/t/{x}_{y}.json   one file per zoom-13 map tile:
          {"cov": {band: [rings...]},          chart coverage per band
           "f": [feature...]}                  feature = {
              "k": kind (rock|wreck|obstr|buoy|beacon|light|sounding|depth|area),
              "b": band (3 coastal, 4 approach, 5 harbour, 6 berthing),
              "n": layer name, "bb": [s,w,n,e],
              "a": S-57 attributes (as NOAA ENC Direct gives them),
              "g": geometry in the server's Identify shape:
                   {"type":"point","lat","lon"} | {"type":"line","paths"}
                   | {"type":"area","rings"}  with [lat, lon] pairs }
        <out-folder>/meta.json   cells, issue dates, counts, build time
Areas and lines are clipped to their tile (plus a margin), so a tap only ever
needs the one tile it falls in.
"""
import glob, json, math, os, re, sys, time, warnings

os.environ['OGR_S57_OPTIONS'] = 'SPLIT_MULTIPOINT=ON,ADD_SOUNDG_DEPTH=ON,UPDATES=APPLY,RETURN_LINKAGES=OFF,LNAM_REFS=OFF'
warnings.filterwarnings('ignore')
import pyogrio
from shapely.geometry import Point, box, mapping
from shapely.validation import make_valid

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from chart_area import ID_OUTER as OUTER, ID_RECTS as RECTS, tile_touches  # noqa: E402

S, W, N, E = OUTER                             # chart_area.py (LIS, Nantucket Shoals + lanes, offshore to Bermuda; 2026-12-31)
Z = 13
MARGIN = 0.15                                  # clip box = tile + 15% each side

# S-57 class -> (kind, layer name as ENC Direct calls it)
CLASSES = {
    'UWTROC': ('rock', 'Underwater_Awash_Rock'), 'WRECKS': ('wreck', 'Wreck'), 'OBSTRN': ('obstr', 'Obstruction'),
    'BOYLAT': ('buoy', 'Buoy_Lateral'), 'BOYCAR': ('buoy', 'Buoy_Cardinal'), 'BOYSAW': ('buoy', 'Buoy_Safe_Water'),
    'BOYSPP': ('buoy', 'Buoy_Special_Purpose_General'), 'BOYISD': ('buoy', 'Buoy_Isolated_Danger'), 'BOYINB': ('buoy', 'Buoy_Installation'),
    'BCNLAT': ('beacon', 'Beacon_Lateral'), 'BCNCAR': ('beacon', 'Beacon_Cardinal'), 'BCNSAW': ('beacon', 'Beacon_Safe_Water'),
    'BCNSPP': ('beacon', 'Beacon_Special_Purpose_General'), 'BCNISD': ('beacon', 'Beacon_Isolated_Danger'),
    'LIGHTS': ('light', 'Light'), 'SOUNDG': ('sounding', 'Sounding'), 'DEPARE': ('depth', 'Depth_Area'),
    'DRGARE': ('depth', 'Dredged_Area'),
    # overhead clearances (Brad 2027-01-02: bridge heights as on AquaMaps)
    'BRIDGE': ('bridge', 'Bridge'), 'CBLOHD': ('overhead', 'Cable_Overhead'), 'PIPOHD': ('overhead', 'Pipeline_Overhead'),
}
# label point of the whole object (the tile copies are clipped), for the chart's clearance labels
LABELLED = {'BRIDGE', 'CBLOHD', 'PIPOHD'}

# Coast Pilot clearances (tools/build-bridges.py -> assets/bridges/bridges.json;
# Brad 2027-01-02: the Coast Pilot figures replace the chart's). Each Coast
# Pilot row goes to the nearest charted span of the same kind within 250 m in
# a chart cell; when both have a name they must share a word (the Coast Pilot
# has a few position typos, e.g. Gil Hodges Bridge listed at Pulaski Bridge).
CP_PATH = os.environ.get('OYC_BRIDGES', os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'assets', 'bridges', 'bridges.json'))
try:
    _cp = json.load(open(CP_PATH))
    CP_ROWS, CP_SRC = _cp.get('rows', []), _cp.get('source', {})
except Exception:
    CP_ROWS, CP_SRC = [], {}
GENERIC = set('bridge bridges span fixed swing lift vertical bascule highway railroad memorial street avenue road route state us interstate the of and overhead power cable cables telephone pipeline north south east west new lower upper channel draw river'.split())


def name_words(t):
    return {w for w in re.findall(r'[a-z0-9]+', str(t or '').lower()) if w not in GENERIC and len(w) > 1}


def cp_matches(feats, kind):
    """feats: [(index, attrs, geometry)] of one layer in one cell -> {index: coast pilot row}"""
    out, taken = {}, set()
    want = 'cable' if kind == 'overhead' else 'bridge'
    for ri, r in enumerate(CP_ROWS):
        if r.get('k') != want:
            continue
        lat, lon = r['lat'], r['lon']
        c = math.cos(math.radians(lat))
        best, bd = None, 250.0
        rw = name_words(r.get('name'))
        for i, a, g in feats:
            w, s_, e, n = g.bounds
            if lat < s_ - 0.003 or lat > n + 0.003 or lon < w - 0.004 or lon > e + 0.004:
                continue
            ew = name_words(a.get('OBJNAM'))
            if rw and ew and not (rw & ew):
                continue
            d = g.distance(Point(lon, lat))
            dm = d * 111320 * max(c, 0.3)
            if dm < bd and i not in taken:
                best, bd = i, dm
        if best is not None:
            taken.add(best)
            row = {k: r[k] for k in ('name', 'type', 'hz', 'v', 'vd', 'vu', 'info', 'vol', 'table') if k in r}
            row['src'] = 'U.S. Coast Pilot %s%s' % (r.get('vol'), (', ' + CP_SRC.get(str(r.get('vol')), '')) if CP_SRC.get(str(r.get('vol'))) else '')
            row['m'] = round(bd)
            out[best] = row
    return out
AREAS = ['CTNARE', 'RESARE', 'CBLARE', 'CBLSUB', 'PIPARE', 'PIPSOL', 'ACHARE', 'ACHBRT', 'DMPGRD', 'FAIRWY', 'PRCARE',
         'MIPARE', 'NAVLNE', 'RECTRC', 'RCRTCL', 'TSELNE', 'TSSBND', 'TSSCRS', 'TSSLPT', 'TSSRON', 'TSEZNE', 'TWRTPT',
         'DWRTCL', 'DWRTPT', 'ISTZNE', 'ADMARE', 'CONZNE', 'TESARE', 'FSHZNE', 'FSHGRD', 'MARCUL', 'SPLARE', 'NEWOBJ',
         ]
AREA_NAMES = {'CTNARE': 'Caution_Area', 'RESARE': 'Restricted_Area', 'CBLARE': 'Cable_Area', 'CBLSUB': 'Cable_Submarine',
              'PIPARE': 'Pipeline_Area', 'PIPSOL': 'Pipeline_Submarine_On_Land', 'ACHARE': 'Anchorage_Area',
              'ACHBRT': 'Anchor_Berth', 'DMPGRD': 'Dumping_Ground', 'FAIRWY': 'Fairway', 'PRCARE': 'Precautionary_Area',
              'MIPARE': 'Military_Practice_Area', 'NAVLNE': 'Navigation_Line', 'RECTRC': 'Recommended_Track',
              'RCRTCL': 'Recommended_Route_Centerline', 'ISTZNE': 'Inshore_Traffic_Zone', 'ADMARE': 'Administration_Area',
              'CONZNE': 'Contiguous_Zone', 'TESARE': 'Territorial_Sea_Area', 'FSHZNE': 'Fishery_Zone',
              'FSHGRD': 'Fishing_Ground', 'MARCUL': 'Marine_Farm_Culture', 'SPLARE': 'Spoil_Ground',
              'NEWOBJ': 'New_Object', 'SEAARE': 'Sea_Area_Named_Water_Area'}
SKIP_COLS = {'geometry', 'RCID', 'PRIM', 'GRUP', 'RVER', 'AGEN', 'FIDN', 'FIDS', 'LNAM', 'LNAM_REFS', 'FFPT_RIND'}


def tile_of(lat, lon, z=Z):
    n = 2 ** z
    la = math.radians(lat)
    return int((lon + 180) / 360 * n), int((1 - math.log(math.tan(la) + 1 / math.cos(la)) / math.pi) / 2 * n)


def tile_box(x, y, z=Z):
    n = 2 ** z
    lat = lambda t: math.degrees(math.atan(math.sinh(math.pi * (1 - 2 * t / n))))
    w, e = x / n * 360 - 180, (x + 1) / n * 360 - 180
    no, so = lat(y), lat(y + 1)
    mw, mh = (e - w) * MARGIN, (no - so) * MARGIN
    return box(w - mw, so - mh, e + mw, no + mh)


def clean(v):
    """A GDAL value -> what ENC Direct gives: lists as "a,b", no NaN."""
    if v is None:
        return None
    if hasattr(v, 'tolist'):
        v = v.tolist()
    if isinstance(v, float):
        if v != v:
            return None
        return round(v, 3)
    if isinstance(v, (list, tuple)):
        v = [str(x) for x in v if x is not None and str(x) != '']
        return ','.join(v) if v else None
    if isinstance(v, str):
        v = v.strip()
        return v or None
    return v


def geom_out(g):
    t = g.geom_type
    r6 = lambda c: [round(c[1], 6), round(c[0], 6)]
    if t == 'Point':
        return {'type': 'point', 'lat': round(g.y, 6), 'lon': round(g.x, 6)}
    if t in ('LineString', 'MultiLineString'):
        parts = [g] if t == 'LineString' else list(g.geoms)
        return {'type': 'line', 'paths': [[r6(c) for c in p.coords] for p in parts if len(p.coords) > 1]}
    if t in ('Polygon', 'MultiPolygon'):
        polys = [g] if t == 'Polygon' else list(g.geoms)
        rings = []
        for p in polys:
            rings.append([r6(c) for c in p.exterior.coords])
            rings += [[r6(c) for c in i.coords] for i in p.interiors]
        return {'type': 'area', 'rings': rings}
    if t == 'GeometryCollection':
        best = [x for x in g.geoms if x.geom_type in ('Polygon', 'MultiPolygon', 'LineString', 'MultiLineString', 'Point')]
        return geom_out(best[0]) if best else None
    return None


def main(src, out):
    tiles = {}
    meta = {'built': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime()), 'box': [S, W, N, E], 'rects': RECTS, 'cells': {}, 'counts': {}}
    cells = {}
    for f in sorted(glob.glob(os.path.join(src, '**', '*.000'), recursive=True)):
        cells.setdefault(os.path.basename(f), f)
    for cname, f in sorted(cells.items()):
        band = int(cname[2]) if cname[2].isdigit() else 0
        if band < 3:            # overview / general charts: too coarse for identify
            continue
        try:
            cb = pyogrio.read_bounds(f, layer='M_COVR')[1]
        except Exception:
            continue
        if not len(cb[0]) or cb[2].max() < W or cb[0].min() > E or cb[3].max() < S or cb[1].min() > N:
            continue
        layers = {l[0] for l in pyogrio.list_layers(f)}
        txt = {}
        for t in glob.glob(os.path.join(os.path.dirname(f), '*.TXT')) + glob.glob(os.path.join(os.path.dirname(f), '*.txt')):
            try:
                txt[os.path.basename(t).upper()] = re.sub(r'\s+\n', '\n', open(t, encoding='latin-1').read()).strip()[:4000]
            except Exception:
                pass
        try:
            dsid = pyogrio.read_dataframe(f, layer='DSID', read_geometry=False)
            isdt = str(dsid['DSID_ISDT'].iloc[0]) if 'DSID_ISDT' in dsid else ''
            uadt = str(dsid['DSID_UADT'].iloc[0]) if 'DSID_UADT' in dsid else ''
            updn = str(dsid['DSID_UPDN'].iloc[0]) if 'DSID_UPDN' in dsid else ''
        except Exception:
            isdt = uadt = updn = ''
        meta['cells'][cname] = {'band': band, 'issue': isdt, 'edition_date': uadt, 'update': updn}
        # coverage
        try:
            cov = pyogrio.read_dataframe(f, layer='M_COVR')
            cov = cov[cov['CATCOV'] == 1] if 'CATCOV' in cov else cov
            for g in cov.geometry:
                add(tiles, band, None, make_valid(g), cov=True)
        except Exception:
            pass
        for L in list(CLASSES) + AREAS:
            if L not in layers:
                continue
            try:
                df = pyogrio.read_dataframe(f, layer=L, bbox=(W, S, E, N))
            except Exception:
                continue
            if not len(df):
                continue
            kind, lname = CLASSES[L] if L in CLASSES else ('area', AREA_NAMES.get(L, L))
            cols = [c for c in df.columns if c not in SKIP_COLS]
            cpm = {}
            if L in LABELLED and CP_ROWS:
                recs = df[cols].to_dict('records')
                cpm = cp_matches([(i, r, gg) for i, (r, gg) in enumerate(zip(recs, df.geometry)) if gg is not None and not gg.is_empty], kind)
                meta['counts']['CP_' + L] = meta['counts'].get('CP_' + L, 0) + len(cpm)
            for ri_, (rec, g) in enumerate(zip(df[cols].to_dict('records'), df.geometry)):
                if g is None or g.is_empty:
                    continue
                a = {k: clean(v) for k, v in rec.items()}
                a = {k: v for k, v in a.items() if v is not None}
                a['DSNM'] = cname
                if L == 'SOUNDG':
                    z = a.pop('DEPTH', None)
                    if z is None and g.has_z:
                        z = round(g.z, 2)
                    if z is None:
                        continue
                    a = {'Z': z, 'OBJL': 129, 'QUASOU': a.get('QUASOU'), 'TECSOU': a.get('TECSOU'), 'SORDAT': a.get('SORDAT'), 'SORIND': a.get('SORIND'), 'DSNM': cname}
                    a = {k: v for k, v in a.items() if v is not None}
                if ri_ in cpm:
                    a['_CP'] = cpm[ri_]
                if L in LABELLED:
                    gg = g if g.is_valid else make_valid(g)
                    if 'Line' in gg.geom_type:
                        lp = gg.interpolate(0.5, normalized=True) if gg.geom_type == 'LineString' else max(gg.geoms, key=lambda q: q.length).interpolate(0.5, normalized=True)
                    else:
                        lp = gg.representative_point()
                    a['_LP'] = [round(lp.y, 6), round(lp.x, 6)]
                for tk in ('TXTDSC', 'NTXTDS'):
                    if a.get(tk) and a[tk].upper() in txt:
                        a['_' + tk] = txt[a[tk].upper()]
                gt = g.geom_type
                suffix = '_point' if 'Point' in gt else '_line' if 'Line' in gt else '_area'
                name = lname + suffix
                if not g.is_valid:
                    g = make_valid(g)
                if 'Point' not in gt:
                    g = g.simplify(0.00001, preserve_topology=True)   # ~1 m
                add(tiles, band, {'k': kind, 'b': band, 'n': name, 'a': a}, g)
                meta['counts'][L] = meta['counts'].get(L, 0) + 1
        print(cname, 'band', band, file=sys.stderr)
    os.makedirs(os.path.join(out, 't'), exist_ok=True)
    for old in glob.glob(os.path.join(out, 't', '*.json')):
        os.remove(old)
    size = 0
    for (x, y), t in tiles.items():
        p = os.path.join(out, 't', '%d_%d.json' % (x, y))
        with open(p, 'w') as fh:
            json.dump({'cov': t['cov'], 'f': t['f']}, fh, separators=(',', ':'))
        size += os.path.getsize(p)
    meta['tiles'] = len(tiles)
    meta['bytes'] = size
    meta['z'] = Z
    with open(os.path.join(out, 'meta.json'), 'w') as fh:
        json.dump(meta, fh, indent=1)
    print('tiles', len(tiles), 'bytes', size, file=sys.stderr)


TOUCH = {}


def add(tiles, band, feat, g, cov=False):
    w, s, e, n = g.bounds
    w, s, e, n = max(w, W), max(s, S), min(e, E), min(n, N)
    if w > e or s > n:
        return
    x0, y0 = tile_of(n, w)
    x1, y1 = tile_of(s, e)
    for x in range(x0, x1 + 1):
        for y in range(y0, y1 + 1):
            if (x, y) not in TOUCH:
                TOUCH[(x, y)] = tile_touches(Z, x, y, RECTS)
            if not TOUCH[(x, y)]:
                continue
            if g.geom_type == 'Point':
                part = g
            else:
                tb = tile_box(x, y)
                if not g.intersects(tb):
                    continue
                part = g if tb.contains(g) else g.intersection(tb)
                if part.is_empty:
                    continue
            go = geom_out(part)
            if not go:
                continue
            t = tiles.setdefault((x, y), {'cov': {}, 'f': []})
            if cov:
                if go['type'] == 'area':
                    t['cov'].setdefault(str(band), []).extend(go['rings'])
                continue
            pw, ps, pe, pn = part.bounds
            t['f'].append(dict(feat, g=go, bb=[round(ps, 6), round(pw, 6), round(pn, 6), round(pe, 6)]))


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2])
