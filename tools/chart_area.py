"""The area the map draws its own chart for (chart background, soundings and
the Identify copy). Shared by build-chartbg.py, build-soundings.py,
build-enc-objects.py and select-enc-cells.py; inc/wind-map.php has the same
rectangles as SND_RECTS.

Brad, 2026-12-31: extend the chart east over Nantucket Shoals and the shipping
lanes, and south to just past Bermuda. Later the same day: fill in the
Delaware River and Chesapeake Bay at every zoom, then the whole East Coast
down around Florida to Key West (Bahamas banks left out: NOAA has no charts).
"""
import math

# (south, west, north, east)
RECTS = [
    (40.50, -74.10, 42.10, -69.90),   # Long Island Sound to Cape Cod and the islands
    (39.50, -73.90, 42.10, -68.00),   # Nantucket Shoals, the New York - Nantucket lanes, Great South Channel
    (31.50, -72.50, 39.50, -63.50),   # offshore, to just past Bermuda
    (36.70, -77.60, 40.50, -72.50),   # Delaware Bay and River to Trenton, Chesapeake Bay and its rivers, New Jersey coast
    (34.40, -77.80, 36.70, -72.50),   # North Carolina: Outer Banks, Pamlico and Albemarle Sounds
    (31.90, -81.30, 34.40, -72.50),   # Cape Fear, South Carolina, Savannah
    (29.50, -81.90, 31.90, -77.00),   # Georgia, Jacksonville, St. Augustine
    (26.90, -81.00, 29.50, -79.10),   # Florida: Daytona, Cape Canaveral, Indian River, Palm Beach
    (24.35, -82.05, 26.90, -79.35),   # Fort Lauderdale, Miami, Biscayne Bay, Florida Bay, the Keys to Key West
]
# Identify copy only (bridge clearances, Brad 2027-01-02: Goethals Bridge had no
# label): New York Harbor west of 74.10 W (Arthur Kill, Kill Van Kull, Newark
# Bay, Passaic, Hackensack) and the Hudson to Catskill. The own chart
# background and soundings are not built here (NOAA's chart shows instead).
ID_RECTS = RECTS + [
    (40.45, -74.40, 41.00, -74.00),
    (42.10, -74.10, 42.45, -73.70),
]
S = min(r[0] for r in RECTS)
W = min(r[1] for r in RECTS)
N = max(r[2] for r in RECTS)
E = max(r[3] for r in RECTS)
OUTER = (S, W, N, E)
ID_OUTER = (min(r[0] for r in ID_RECTS), min(r[1] for r in ID_RECTS), max(r[2] for r in ID_RECTS), max(r[3] for r in ID_RECTS))


def inside(lat, lon):
    return any(r[0] <= lat <= r[2] and r[1] <= lon <= r[3] for r in RECTS)


def touches(s, w, n, e, rects=None):
    """does the box s,w,n,e overlap any rectangle?"""
    return any(s <= r[2] and n >= r[0] and w <= r[3] and e >= r[1] for r in (rects or RECTS))


def tile_bounds(z, x, y):
    n = 2 ** z

    def lat(yy):
        return math.degrees(math.atan(math.sinh(math.pi * (1 - 2 * yy / n))))
    return lat(y + 1), x / n * 360 - 180, lat(y), (x + 1) / n * 360 - 180


def tile_touches(z, x, y, rects=None):
    return touches(*tile_bounds(z, x, y), rects=rects)


def tile_inside(z, x, y):
    """tile wholly inside one rectangle"""
    s, w, n, e = tile_bounds(z, x, y)
    return any(r[0] <= s and n <= r[2] and r[1] <= w and e <= r[3] for r in RECTS)
