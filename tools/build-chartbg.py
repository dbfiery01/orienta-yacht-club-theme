#!/usr/bin/env python3
"""Build the chart background tiles for zoom 9-12 (assets/chartbg).

At zoom 9-11 NOAA's chart service draws Long Island Sound as one flat light-blue
area (its small-scale charts have no detail there), and its approach charts are
empty at zoom 9. Brad (2026-11-15) wants the Sound to look the same at every
zoom, so for zoom 9-12 the map draws its own background from the same NOAA ENC
files as the soundings (tools/build-soundings.py):

  water at 5 ft or deeper   white
  water under 5 ft          light blue
  drying (above datum)      green-grey
  depth contours            thin grey lines (zoom 9-10: approach charts and
                            smaller only)
  rocks / obstructions /    small dark crosses (zoom 12; zoom 10-11 only the
  wrecks                    ones that dry or are under 5 ft)

Land is left transparent, so NOAA's own chart (land, coastline, names) shows
through underneath. Cells are drawn least detailed first (usage band 2 → 5), so
the most detailed chart wins wherever several overlap. Tiles are 512 px (the
map shows zoom 9-12 tiles at 2x) and stored as palette PNGs:
assets/chartbg/{z}/{x}/{y}.png. Every tile touching the area (chart_area.py)
is written (all-land ones as a 1 px transparent PNG), EXCEPT tiles that are
all deep water outside Long Island Sound - Cape Cod: the map shows a missing
tile wholly inside the area as plain white.

Beyond NOAA's charts (towards and around Bermuda) the water, shallows and a
few contours come from the ETOPO 2022 world relief grid (tools/etopo.py).
Around Bermuda they come instead from NOAA NCEI's Bermuda 1 arc-second coastal
DEM (~30 m points, tools/bda_dem.py), reduced to MLLW: white / light blue under
5 ft (above low water in the DEM = not surveyed, left white), and contours at 6, 12, 18, 30, 60 ft and
100 fathoms (Brad 2026-12-31).

Usage:  python3 tools/build-chartbg.py <folder of ENC cells> [etopo.nc] [bermuda_1_msl_2013.nc]
Needs:  pip install pyogrio shapely pillow numpy scipy contourpy
"""
import glob
import math
import os
import shutil
import sys

os.environ.setdefault('OGR_S57_OPTIONS', 'SPLIT_MULTIPOINT=ON,ADD_SOUNDG_DEPTH=ON,UPDATES=APPLY')
import numpy as np  # noqa: E402
import pyogrio  # noqa: E402
from PIL import Image, ImageDraw  # noqa: E402
from shapely.validation import make_valid  # noqa: E402
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from chart_area import OUTER, RECTS, tile_bounds, tile_inside, tile_touches  # noqa: E402
from etopo import sample as ET_sample  # noqa: E402

S, W, N, E = OUTER                                  # chart_area.py; SND_RECTS in inc/wind-map.php
ETOPO_CONTOURS = (18.3, 183, 914, 1829, 3658)       # m: 10, 100, 500, 1000, 2000 fathoms
DEM_CONTOURS_FT = (6, 12, 18, 30, 60, 600)          # Bermuda DEM contours (600 ft = 100 fathoms)
ZOOMS = (9, 10, 11, 12)
TS = 512
SHALLOW_M = 1.524                                   # 5 ft, OYC_ENC_CHART_FT
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'assets', 'chartbg')

# palette indexes
T, DEEP, SHAL, DRY, CONT, HAZ = 0, 1, 2, 3, 4, 5
PAL = [0, 0, 0, 255, 255, 255, 165, 200, 225, 172, 186, 150, 128, 128, 128, 40, 40, 40]


def gpx(lon, lat, z):
    n = 2 ** z * TS
    la = math.radians(max(-85, min(85, lat)))
    return (lon + 180) / 360 * n, (1 - math.log(math.tan(la) + 1 / math.cos(la)) / math.pi) / 2 * n


def rings(g):
    if g is None:
        return []
    if g.geom_type == 'Polygon':
        return [g]
    if hasattr(g, 'geoms'):
        out = []
        for p in g.geoms:
            out += rings(p)
        return out
    return []


def lines(g):
    if g is None:
        return []
    if g.geom_type == 'LineString':
        return [g]
    if g.geom_type == 'Polygon':
        return [g.exterior] + list(g.interiors)
    if hasattr(g, 'geoms'):
        out = []
        for p in g.geoms:
            out += lines(p)
        return out
    return []


def read(src):
    cells, seen = [], set()
    for f in sorted(glob.glob(os.path.join(src, '**', '*.000'), recursive=True)):
        c = os.path.basename(f)
        if c in seen or c[2] == '1':    # overview charts: too coarse, and ETOPO covers open water
            continue
        seen.add(c)
        try:
            names = [lay[0] for lay in pyogrio.list_layers(f)]
        except Exception:
            continue
        cell = {'band': int(c[2]), 'name': c[:8], 'areas': [], 'cont': [], 'haz': []}
        for lay in ('DEPARE', 'DRGARE'):
            if lay not in names:
                continue
            try:
                df = pyogrio.read_dataframe(f, layer=lay, bbox=(W, S, E, N))
            except Exception:
                continue
            for g, d1 in zip(df.geometry, df['DRVAL1'] if 'DRVAL1' in df else [None] * len(df)):
                d1 = d1 if d1 is not None and d1 == d1 else 0.0
                k = DRY if d1 < 0 else (SHAL if d1 < SHALLOW_M - 0.01 else DEEP)
                for p in rings(g):
                    cell['areas'].append((k, p))
        if 'DEPCNT' in names:
            try:
                df = pyogrio.read_dataframe(f, layer='DEPCNT', bbox=(W, S, E, N))
                for g in df.geometry:
                    cell['cont'] += lines(g)
            except Exception:
                pass
        for lay in ('UWTROC', 'OBSTRN', 'WRECKS'):
            if lay not in names:
                continue
            try:
                df = pyogrio.read_dataframe(f, layer=lay, bbox=(W, S, E, N))
            except Exception:
                continue
            vs = df['VALSOU'] if 'VALSOU' in df else [None] * len(df)
            wl = df['WATLEV'] if 'WATLEV' in df else [None] * len(df)
            for g, v, w in zip(df.geometry, vs, wl):
                if g is None:
                    continue
                pt = g if g.geom_type == 'Point' else g.representative_point()
                v = v if v is not None and v == v else None
                danger = (w is not None and w == w and int(w) in (1, 2, 4, 5)) or (v is not None and v < SHALLOW_M)
                cell['haz'].append((pt.x, pt.y, danger))
        # big areas first: a shoal that sits in a hole of a bigger depth area is then
        # drawn after that hole is cleared (else it showed as a see-through gap)
        cell['areas'].sort(key=lambda kp: -kp[1].area)
        if cell['areas'] or cell['cont'] or cell['haz']:
            cells.append(cell)
    cells.sort(key=lambda c: (c['band'], c['name']))
    return cells


def etopo_layers(path):
    """ETOPO grid + contour lines (lon/lat) for open water no NOAA chart covers"""
    import etopo as ET
    import contourpy
    grid = ET.load(path)
    lat, lon, z = grid
    gen = contourpy.contour_generator(lon, lat, z, line_type='Separate')
    cont = []
    for lev in ETOPO_CONTOURS:
        cont += [ln for ln in gen.lines(-lev) if len(ln) >= 2]
    return grid, cont


def dem_layers(path):
    """Bermuda DEM grid + contour lines (lon/lat), depth below MLLW in m"""
    import bda_dem as BD
    import contourpy
    from scipy.ndimage import median_filter
    grid = BD.load(path)
    lat, lon, d = grid
    bad = ~np.isfinite(d) | (d < 0)                         # no data / above low water: no lines there
    dz = median_filter(np.where(bad, -1.0, d), size=3)      # fewer one-cell wiggles in the lines
    gen = contourpy.contour_generator(lon, lat, np.ma.array(dz, mask=bad), line_type='Separate')
    cont = []
    for ft in DEM_CONTOURS_FT:
        cont += [(ft, ln) for ln in gen.lines(ft * 0.3048) if len(ln) >= 4]
    return grid, cont


def dem_line_ok(ft, ln, z):
    """zoomed out the patch reefs were a scribble: zoom 9-10 only 30 ft and 100
    fathoms, zoom 11 adds 6 and 18 ft; lines under ~6 px across are left out"""
    if z <= 10 and ft not in (30, 600):
        return False
    if z == 11 and ft not in (6, 18, 30, 600):
        return False
    span = max(ln[:, 0].max() - ln[:, 0].min(), ln[:, 1].max() - ln[:, 1].min())
    return span * 2 ** z * TS / 360 >= 6


def tile_home(z, x, y):
    """tile touches Long Island Sound to Cape Cod (RECTS[0]): its all-white tiles
    are kept, since the server warms NOAA's zoom-13 tiles under every file there
    (oyc_enc_ext_tiles in inc/enc-cache.php)"""
    s, w, n, e = tile_bounds(z, x, y)
    r = RECTS[0]
    return s <= r[2] and n >= r[0] and w <= r[3] and e >= r[1]


BDA_BOX = (32.15, -65.0, 32.55, -64.55)


def dashed(d, pl, on, off, fill, width):
    """draw polyline pl as dashes on px long, gaps off px"""
    pos, draw = 0.0, True
    for (x0, y0), (x1, y1) in zip(pl, pl[1:]):
        seg = math.hypot(x1 - x0, y1 - y0)
        t = 0.0
        while t < seg:
            left = (on if draw else off) - pos
            u = min(seg, t + left)
            if draw:
                d.line([(x0 + (x1 - x0) * t / seg, y0 + (y1 - y0) * t / seg),
                        (x0 + (x1 - x0) * u / seg, y0 + (y1 - y0) * u / seg)], fill=fill, width=width)
            pos += u - t
            t = u
            if pos >= (on if draw else off) - 1e-9:
                pos, draw = 0.0, not draw


def bermuda():
    """Bermuda land + outer reef line (tools/data/bermuda.geojson, from Overture
    Maps / OpenStreetMap): ETOPO's 1 km grid can't draw the islands' shape."""
    import json
    from shapely.geometry import shape
    f = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'data', 'bermuda.geojson')
    if not os.path.exists(f):
        return [], []
    land, reef = [], []
    for ft in json.load(open(f))['features']:
        g = shape(ft['geometry'])
        (land if ft['properties']['kind'] == 'land' else reef).extend(rings(g))
    land.sort(key=lambda p: -p.area)       # islands inside a sound are drawn after the sound
    return land, reef


def block_px(z, bx, by, B):
    """lat per pixel row, lon per pixel column of a B x B tile block"""
    n = 2 ** z * TS
    xs = (np.arange(B * TS) + bx * TS + 0.5) / n * 360 - 180
    ys = np.degrees(np.arctan(np.sinh(np.pi * (1 - 2 * (np.arange(B * TS) + by * TS + 0.5) / n))))
    return ys, xs


TEST_BOX = [float(v) for v in os.environ.get('CHARTBG_BOX', '').split(',') if v]   # S,W,N,E: test runs only


def in_test_box(z, x, y):
    if not TEST_BOX:
        return True
    s, w, n, e = tile_bounds(z, x, y)
    return s <= TEST_BOX[2] and n >= TEST_BOX[0] and w <= TEST_BOX[3] and e >= TEST_BOX[1]


def render(cells, z, cover=None, etopo=None, dem=None):
    """Draw zoom z in blocks of tiles (the whole area at zoom 12 is billions of px)."""
    x0, y0 = gpx(W, N, z)
    x1, y1 = gpx(E, S, z)
    tx0, ty0, tx1, ty1 = int(x0 // TS), int(y0 // TS), int(x1 // TS), int(y1 // TS)
    B = 8
    cw = 2 if z >= 11 else 1
    n = 0
    for bx in range(tx0, tx1 + 1, B):
        for by in range(ty0, ty1 + 1, B):
            tiles = [(tx, ty) for tx in range(bx, min(bx + B, tx1 + 1)) for ty in range(by, min(by + B, ty1 + 1))
                     if tile_touches(z, tx, ty) and in_test_box(z, tx, ty)]
            if not tiles:
                continue
            bs, bw, _, _ = tile_bounds(z, bx, by + B - 1)
            _, _, bn, be = tile_bounds(z, bx + B - 1, by)
            ox, oy = bx * TS, by * TS
            lats, lons = block_px(z, bx, by, B)
            inr = np.zeros((B * TS, B * TS), bool)
            for r in RECTS:
                inr |= ((lats >= r[0]) & (lats <= r[2]))[:, None] & ((lons >= r[1]) & (lons <= r[3]))[None, :]
            if etopo is not None:
                zz = ET_sample(etopo[0], lats, lons)
                arr = np.where(zz < -SHALLOW_M, DEEP, np.where(zz < 0, SHAL, T)).astype(np.uint8)
                # Bermuda: water everywhere ETOPO's coarse cells say shallow or land;
                # the real coastline (land polygons) is cut out below
                bda = (((lats >= BDA_BOX[0]) & (lats <= BDA_BOX[2]))[:, None]
                       & ((lons >= BDA_BOX[1]) & (lons <= BDA_BOX[3]))[None, :])
                arr[bda] = DEEP
            else:
                arr = np.zeros((B * TS, B * TS), np.uint8)
            img = Image.fromarray(arr, 'P')
            img.putpalette(PAL + [0] * (768 - len(PAL)))
            d = ImageDraw.Draw(img)

            def pts(coords):
                out = []
                for c in coords:
                    X, Y = gpx(c[0], c[1], z)
                    out.append((X - ox, Y - oy))
                return out

            def near(bb):
                return bb[0] <= be and bb[2] >= bw and bb[1] <= bn and bb[3] >= bs

            if etopo is not None:
                for ln in etopo[1]:
                    bb = (ln[:, 0].min(), ln[:, 1].min(), ln[:, 0].max(), ln[:, 1].max())
                    if near(bb):
                        d.line(pts(ln), fill=CONT, width=1)
            if cover:                          # NOAA's charts take over wherever they exist
                mk = Image.new('1', img.size, 0)
                md = ImageDraw.Draw(mk)
                for p in cover:
                    if near(p.bounds):
                        ep = pts(p.exterior.coords)
                        if len(ep) >= 3:
                            md.polygon(ep, fill=1)
                        for h in p.interiors:
                            hp = pts(h.coords)
                            if len(hp) >= 3:
                                md.polygon(hp, fill=0)
                arr = np.array(img)
                arr[np.array(mk, bool)] = T
                img = Image.fromarray(arr, 'P')
                img.putpalette(PAL + [0] * (768 - len(PAL)))
                d = ImageDraw.Draw(img)
            if dem is not None:               # Bermuda: NOAA's 30 m DEM in place of ETOPO
                import bda_dem as BD
                dd = BD.sample(dem[0], lats, lons)
                m = np.isfinite(dd)
                if m.any():
                    arr = np.array(img)
                    # above low water in the DEM = no survey there (Harrington Sound, ~20 m
                    # deep, is land-height in it): white like open water, land cut out below
                    arr[m] = np.where((dd[m] >= 0) & (dd[m] < SHALLOW_M), SHAL, DEEP)
                    img = Image.fromarray(arr, 'P')
                    img.putpalette(PAL + [0] * (768 - len(PAL)))
                    d = ImageDraw.Draw(img)
                    for ft, ln in dem[1]:
                        bb = (ln[:, 0].min(), ln[:, 1].min(), ln[:, 0].max(), ln[:, 1].max())
                        if near(bb) and dem_line_ok(ft, ln, z):
                            d.line(pts(ln), fill=CONT, width=1)
            if dem is not None and BDA[0]:        # land cut out; sounds inside it keep the DEM's depths
                mk = Image.new('1', img.size, 0)
                md = ImageDraw.Draw(mk)
                hit = False
                for p in BDA[0]:
                    if near(p.bounds):
                        ep = pts(p.exterior.coords)
                        if len(ep) >= 3:
                            md.polygon(ep, fill=1)
                            hit = True
                        for h in p.interiors:
                            hp = pts(h.coords)
                            if len(hp) >= 3:
                                md.polygon(hp, fill=0)
                if hit:
                    arr = np.array(img)
                    arr[np.array(mk, bool)] = T
                    img = Image.fromarray(arr, 'P')
                    img.putpalette(PAL + [0] * (768 - len(PAL)))
                    d = ImageDraw.Draw(img)
                for p in BDA[1]:                       # outer reef line: dotted dark line
                    if near(p.bounds):
                        dashed(d, pts(p.exterior.coords), 5, 4, HAZ, 2 if z >= 11 else 1)
            elif etopo is not None and BDA[0]:
                for p in BDA[0]:
                    if near(p.bounds):
                        ep = pts(p.exterior.coords)
                        if len(ep) >= 3:
                            d.polygon(ep, fill=T)
                        for h in p.interiors:          # harbours and sounds inside the land
                            hp = pts(h.coords)
                            if len(hp) >= 3:
                                d.polygon(hp, fill=DEEP)
                for p in BDA[1]:                       # outer reef line: dotted dark line
                    if near(p.bounds):
                        dashed(d, pts(p.exterior.coords), 5, 4, HAZ, 2 if z >= 11 else 1)
            for c in cells:
                for k, p in c['areas']:
                    if not near(p.bounds):
                        continue
                    ext = pts(p.exterior.coords)
                    if len(ext) >= 3:
                        d.polygon(ext, fill=k)
                    for h in p.interiors:      # islands / land inside the area: let NOAA's land show
                        hp = pts(h.coords)
                        if len(hp) >= 3:
                            d.polygon(hp, fill=T)
            # contours after all fills; zoomed out (9-10) only the approach charts and
            # smaller, as the harbour charts' contours there are a grey scribble
            for c in cells:
                if z <= 10 and c['band'] > 4:
                    continue
                for ln in c['cont']:
                    if not near(ln.bounds):
                        continue
                    lp = pts(ln.coords)
                    if len(lp) >= 2:
                        d.line(lp, fill=CONT, width=cw)
            if z >= 10:
                r = 4 if z >= 12 else 3
                for c in cells:
                    for lon, lat, danger in c['haz']:
                        if z <= 11 and not danger:
                            continue
                        if not (bw <= lon <= be and bs <= lat <= bn):
                            continue
                        X, Y = gpx(lon, lat, z)
                        X -= ox
                        Y -= oy
                        d.line([(X - r, Y), (X + r, Y)], fill=HAZ, width=2)
                        d.line([(X, Y - r), (X, Y + r)], fill=HAZ, width=2)
            arr = np.array(img)
            arr[~inr] = T
            for tx, ty in tiles:
                t = arr[(ty - by) * TS:(ty - by + 1) * TS, (tx - bx) * TS:(tx - bx + 1) * TS]
                # all deep water: not written, the map draws plain white for a missing
                # tile inside the area (WHITE_OK in wind-map.php)
                if (t == DEEP).all() and tile_inside(z, tx, ty) and not tile_home(z, tx, ty):
                    continue
                if (t == T).all():             # nothing drawn (land / outside): a 1 px tile
                    t = np.zeros((1, 1), np.uint8)
                im = Image.fromarray(np.ascontiguousarray(t), 'P')
                im.putpalette(PAL + [0] * (768 - len(PAL)))
                q = os.path.join(OUT, str(z), str(tx))
                os.makedirs(q, exist_ok=True)
                im.save(os.path.join(q, '%d.png' % ty), optimize=True, transparency=0)
                n += 1
    return n


def read_cover(src):
    """chart cover (M_COVR, CATCOV 1) of every band-2-or-larger cell"""
    out = []
    for f in sorted(glob.glob(os.path.join(src, '**', '*.000'), recursive=True)):
        if os.path.basename(f)[2] == '1':
            continue
        try:
            cv = pyogrio.read_dataframe(f, layer='M_COVR', bbox=(W, S, E, N))
        except Exception:
            continue
        cv = cv[cv['CATCOV'] == 1] if 'CATCOV' in cv else cv
        for g in cv.geometry:
            out += rings(make_valid(g)) if g is not None else []
    return out


BDA = [[], []]


def main(src, etopo_path=None, dem_path=None):
    cells = read(src)
    print(len(cells), 'cells with depth areas / contours / hazards')
    cover, et = None, None
    BDA[:] = bermuda()
    if etopo_path:
        et = etopo_layers(etopo_path)
        cover = read_cover(src)
        print('ETOPO', et[0][2].shape, len(et[1]), 'contour lines;', len(cover), 'cover polygons')
    dem = None
    if dem_path:
        dem = dem_layers(dem_path)
        print('Bermuda DEM', dem[0][2].shape, len(dem[1]), 'contour lines')
    if os.path.isdir(OUT):
        shutil.rmtree(OUT)
    zs = [int(v) for v in os.environ.get('CHARTBG_ZOOMS', '').split(',') if v] or ZOOMS   # for test runs
    for z in zs:
        print('zoom', z, render(cells, z, cover, et, dem), 'tiles', flush=True)


if __name__ == '__main__':
    if len(sys.argv) not in (2, 3, 4):
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2] if len(sys.argv) >= 3 else None, sys.argv[3] if len(sys.argv) == 4 else None)
