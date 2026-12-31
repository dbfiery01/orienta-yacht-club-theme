#!/usr/bin/env python3
"""Build the map's own sounding data from NOAA's official ENC chart files.

Brad, 2026-11-15: soundings at every zoom, the same across Long Island Sound,
fewer as you zoom out but the shallowest always shown. NOAA's chart pictures
can't do that (whole stretches of the Sound are a flat blue sheet at zoom
9-11), so we read the soundings ourselves.

Input : the state ENC zips (charts.noaa.gov/ENCs/CT_ENCs.zip, NY_, RI_), which
        the site downloads with admin-ajax?action=oyc_enc_src&st=CT|NY|RI into
        uploads/oyc-enc-src/. Unzip them into one folder.
Needs : pip install pyogrio  (its GDAL includes the S-57 reader)
        Since 2026-12-31 the CI build (.github/workflows/chart-build.yml) uses
        NOAA's All-ENCs zip, cut to the cells that touch chart_area.RECTS.
Needs : pip install pyogrio shapely scipy  (pyogrio's GDAL includes the S-57 reader)
Run   : python3 tools/build-soundings.py <unzipped-folder> [etopo.nc] [bermuda_1_msl_2013.nc]
        etopo.nc (tools/etopo.py): depths for open water no NOAA chart covers
        (towards Bermuda), drawn the same way; not used for waypoint depths.
Output: assets/soundings/
          z{9..12}/{x}_{y}.json  thinned soundings for map zoom z, bucketed by
                                 the zoom (z-2) tile x,y: [[lat*1e5, lon*1e5,
                                 depth in decimetres], ...]
          pt/{x}_{y}.json        every sounding, bucketed by zoom-12 tile, for
                                 waypoint depths: [[lat*1e5, lon*1e5, dm, band]]
          meta.json              source cells, date, counts
"""
import glob, json, math, os, sys, time

os.environ['OGR_S57_OPTIONS'] = 'SPLIT_MULTIPOINT=ON,ADD_SOUNDG_DEPTH=ON,UPDATES=APPLY'
import warnings
warnings.filterwarnings('ignore')
import pyogrio
import numpy as np
import shapely
from shapely.ops import unary_union
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from chart_area import OUTER, RECTS, inside  # noqa: E402

S, W, N, E = OUTER                                         # chart_area.py: LIS, Nantucket Shoals, offshore to Bermuda
GRID = {9: 24, 10: 28, 11: 32, 12: 36, 13: 40}           # px between soundings at each zoom (shallow water)


def spread(depth_m):
    """Brad 2026-12-31: open water was a solid wall of numbers. Deeper water
    gets wider spacing; the shallows near hazards keep the full density."""
    return 1.0 if depth_m < 18.3 else 1.4 if depth_m < 183 else 2.0
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'assets', 'soundings')


def px(lat, lon, z):
    n = 2 ** z * 256
    la = math.radians(lat)
    return (lon + 180) / 360 * n, (1 - math.log(math.tan(la) + 1 / math.cos(la)) / math.pi) / 2 * n


def main(src, etopo=None, dem=None):
    pts, cells, seen, cover = [], [], set(), []
    for f in sorted(glob.glob(os.path.join(src, '**', '*.000'), recursive=True)):
        c = os.path.basename(f)
        if c in seen:
            continue
        seen.add(c)
        if c[2] == '1':        # overview charts: a sounding every 20 miles or so; ETOPO fills there instead
            continue
        try:
            cv = pyogrio.read_dataframe(f, layer='M_COVR', bbox=(W, S, E, N))
            cv = cv[cv['CATCOV'] == 1] if 'CATCOV' in cv else cv
            cover += [shapely.make_valid(g) for g in cv.geometry if g is not None]
        except Exception:
            pass
        try:
            df = pyogrio.read_dataframe(f, layer='SOUNDG', bbox=(W, S, E, N))
        except Exception:
            continue
        n = 0
        for g, dep in zip(df.geometry, df['DEPTH'] if 'DEPTH' in df else [None] * len(df)):
            if g is None:
                continue
            z = dep if dep is not None and dep == dep else (g.z if g.has_z else None)
            if z is None or not inside(g.y, g.x):
                continue
            pts.append((g.y, g.x, float(z), int(c[2])))
            n += 1
        if n:
            cells.append(c[:8])
    print(len(pts), 'soundings from', len(cells), 'cells')
    n_enc = len(pts)
    if etopo:
        import etopo as ET
        lat, lon, zz = ET.load(etopo)
        LA, LO = np.meshgrid(lat, lon, indexing='ij')
        LA, LO, ZZ = LA.ravel(), LO.ravel(), zz.ravel()
        ok = ZZ < -1.6
        ok &= np.any([(LA >= r[0]) & (LA <= r[2]) & (LO >= r[1]) & (LO <= r[3]) for r in RECTS], axis=0)
        if cover:
            cu = unary_union(cover)
            shapely.prepare(cu)
            idx = np.nonzero(ok)[0]
            ok[idx[shapely.contains_xy(cu, LO[idx], LA[idx])]] = False
        bf = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'data', 'bermuda.geojson')
        if os.path.exists(bf):              # no ETOPO depths on Bermuda's land
            from shapely.geometry import shape
            for ft in json.load(open(bf))['features']:
                if ft['properties']['kind'] == 'land':
                    g = shape(ft['geometry'])
                    shapely.prepare(g)
                    idx = np.nonzero(ok)[0]
                    ok[idx[shapely.contains_xy(g, LO[idx], LA[idx])]] = False
        if dem:                             # NOAA's Bermuda DEM replaces ETOPO there
            import bda_dem as BD
            b0 = BD.BOX
            ok &= ~((LA >= b0[0]) & (LA <= b0[2]) & (LO >= b0[1]) & (LO <= b0[3]))
        for a, b, d in zip(LA[ok], LO[ok], -ZZ[ok]):
            pts.append((float(a), float(b), float(d), 0))
        print(len(pts) - n_enc, 'ETOPO depths outside NOAA chart cover')
    n_dem, dem_pt = 0, []
    if dem:
        # Bermuda: NOAA NCEI 1 arc-second coastal DEM (~30 m), every 2nd point
        # (~60 m) for the labels; every 3rd (~90 m) on the reef platform (under
        # 60 m) also goes into pt/ for waypoint depths. Depths below MLLW.
        import bda_dem as BD
        lat, lon, dd = BD.load(dem)
        land = None
        bf = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'data', 'bermuda.geojson')
        if os.path.exists(bf):
            from shapely.geometry import shape
            gs = [shape(ft['geometry']) for ft in json.load(open(bf))['features'] if ft['properties']['kind'] == 'land']
            if gs:
                land = unary_union(gs)
                shapely.prepare(land)
        for step in (2, 3):
            LA, LO = np.meshgrid(lat[::step], lon[::step], indexing='ij')
            D = dd[::step, ::step]
            LA, LO, D = LA.ravel(), LO.ravel(), D.ravel()
            ok = np.isfinite(D) & (D >= 0.3048)        # 1 ft and deeper: the DEM's shore ramp gave a row of 0s
            if step == 3:
                ok &= D < 60
            if land is not None:
                idx = np.nonzero(ok)[0]
                ok[idx[shapely.contains_xy(land, LO[idx], LA[idx])]] = False
            sel = [(float(a), float(b), float(d), 0) for a, b, d in zip(LA[ok], LO[ok], D[ok])]
            if step == 2:
                pts += sel
                n_dem = len(sel)
            else:
                dem_pt = sel
        print(n_dem, 'Bermuda DEM depths;', len(dem_pt), 'for waypoint depths')

    def dump(path, data):
        os.makedirs(os.path.dirname(path), exist_ok=True)
        with open(path, 'w') as fh:
            json.dump(data, fh, separators=(',', ':'))

    for d in glob.glob(os.path.join(OUT, '*', '*.json')):
        os.remove(d)
    counts = {}
    # zoom 9-12: the shallowest sounding in each GRIDxGRID px cell. Zoom 11 and
    # out use only the approach charts and smaller (their soundings are chosen by
    # NOAA's cartographers) and skip soundings under 2 ft, which there are almost
    # all at the shore or inside harbours.
    for z, g in GRID.items():
        cell = {}
        for p in pts:
            if z <= 11 and (p[3] > 4 or p[2] < 0.61):
                continue
            X, Y = px(p[0], p[1], z)
            gs = g * spread(p[2])
            k = (gs, int(X // gs), int(Y // gs))
            q = cell.get(k)
            if q is None or p[2] < q[2] or (p[2] == q[2] and p[3] > q[3]):
                cell[k] = p
        # labels that would overlap (11px font, ~6.5px a digit) are dropped,
        # shallowest first, so every tile draws the same set
        placed, keep = {}, []
        for p in sorted(cell.values(), key=lambda p: p[2]):
            X, Y = px(p[0], p[1], z)
            w = 6.5 * len(str(int(abs(p[2]) / 0.3048))) + 4
            m = (spread(p[2]) - 1) * g * 0.5          # keep deep-water labels further apart
            b = (X - w / 2 - m, Y - 7 - m, X + w / 2 + m, Y + 7 + m)
            near = [q for i in range(int(b[0] // 32) - 1, int(b[2] // 32) + 2)
                    for j in range(int(b[1] // 32) - 1, int(b[3] // 32) + 2) for q in placed.get((i, j), [])]
            if any(b[0] < q[2] and q[0] < b[2] and b[1] < q[3] and q[1] < b[3] for q in near):
                continue
            placed.setdefault((int(X // 32), int(Y // 32)), []).append(b)
            keep.append(p)
        bz, buckets = z - 2, {}
        for p in keep:
            X, Y = px(p[0], p[1], bz)
            buckets.setdefault((int(X // 256), int(Y // 256)), []).append(
                [round(p[0] * 1e5), round(p[1] * 1e5), round(p[2] * 10)])
        for (x, y), arr in buckets.items():
            arr.sort(key=lambda a: a[2])
            dump(os.path.join(OUT, 'z%d' % z, '%d_%d.json' % (x, y)), arr)
        counts['z%d' % z] = len(keep)
    # every sounding for waypoint depths, by zoom-12 tile
    buckets = {}
    for p in pts[:n_enc] + dem_pt:
        X, Y = px(p[0], p[1], 12)
        buckets.setdefault((int(X // 256), int(Y // 256)), []).append(
            [round(p[0] * 1e5), round(p[1] * 1e5), round(p[2] * 10), p[3]])
    for (x, y), arr in buckets.items():
        dump(os.path.join(OUT, 'pt', '%d_%d.json' % (x, y)), arr)
    counts['pt'] = n_enc + len(dem_pt)
    counts['etopo'] = len(pts) - n_enc - n_dem
    counts['bermuda_dem'] = n_dem
    dump(os.path.join(OUT, 'meta.json'), {
        'built': time.strftime('%Y-%m-%d'), 'bbox': [S, W, N, E], 'grid_px': GRID,
        'rects': RECTS, 'counts': counts, 'cells': cells,
        'source': 'NOAA ENC (charts.noaa.gov/ENCs); open water beyond NOAA charts from ETOPO 2022; Bermuda from the NOAA NCEI Bermuda 1 arc-second coastal DEM (2013), reduced to MLLW. Not for navigation.'})
    print(counts)


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else '.', sys.argv[2] if len(sys.argv) > 2 else None,
         sys.argv[3] if len(sys.argv) > 3 else None)
