#!/usr/bin/env python3
"""Pick the NOAA ENC cells that touch the map's own-chart area (chart_area.py).

Run : python3 tools/select-enc-cells.py <unzipped All ENCs folder> <out-folder>
Each chosen cell's folder (the .000, its .001... updates and .TXT notes) is
linked into <out-folder>, so the build scripts read only those cells.
"""
import glob, os, sys, warnings
warnings.filterwarnings('ignore')
os.environ['OGR_S57_OPTIONS'] = 'SPLIT_MULTIPOINT=ON,ADD_SOUNDG_DEPTH=ON,UPDATES=APPLY'
import pyogrio
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from chart_area import ID_RECTS, touches  # noqa: E402

src, out = sys.argv[1], sys.argv[2]
os.makedirs(out, exist_ok=True)
seen, n = set(), 0
for f in sorted(glob.glob(os.path.join(src, '**', '*.000'), recursive=True)):
    c = os.path.basename(f)[:8]
    if c in seen:
        continue
    seen.add(c)
    try:
        b = pyogrio.read_bounds(f, layer='M_COVR')[1]
    except Exception:
        continue
    if not len(b[0]):
        continue
    if not touches(float(b[1].min()), float(b[0].min()), float(b[3].max()), float(b[2].max()), rects=ID_RECTS):
        continue
    d = os.path.join(out, c)
    if not os.path.exists(d):
        os.symlink(os.path.abspath(os.path.dirname(f)), d)
    n += 1
print(n, 'of', len(seen), 'cells touch the area')
