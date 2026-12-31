#!/usr/bin/env python3
"""Build assets/restaurants.json (the chart's Restaurants layer) from Overture Maps Places.

Steps: (1) pull every place and every water polygon in a Long Island Sound box from the
Overture release on S3 (anonymous, via pyarrow), (2) keep eating places in the harbour
towns that are within MAXW metres of salt water, (3) drop low-confidence, stale, corporate
and duplicate listings, (4) write the JSON. Needs: pip install pyarrow shapely.
Run:  python3 tools/build-restaurants.py [release]   (default release below)
"""
import os, sys, json, math, re, collections
import pyarrow.dataset as ds, pyarrow.fs as pfs
import shapely, shapely.wkb
from shapely.strtree import STRtree

RELEASE = sys.argv[1] if len(sys.argv) > 1 else '2026-12-16.0'
OUT = os.path.join(os.path.dirname(__file__), '..', 'assets', 'restaurants.json')
POIS = os.path.join(os.path.dirname(__file__), '..', 'assets', 'map-pois.json')
META_MIN = 0.5
MAXW = 400  # metres to salt water (~5 min walk)
BOXES = [(-73.82, 40.77, -72.25, 41.32),   # Long Island Sound (ymax 41.32 for Milford to Westbrook)
         (-71.65, 41.15, -70.00, 41.50),   # Block Island, Martha's Vineyard, Nantucket
         (-72.02, 41.32, -71.26, 41.52),   # Mystic, Newport
         (-71.55, 41.36, -71.10, 41.75),   # Narragansett Bay and the Sakonnet River
         (-72.00, 41.00, -71.85, 41.10),   # Montauk
         (-72.30, 41.10, -72.20, 41.20),   # Orient Point
         (-72.45, 41.20, -71.80, 41.40),   # Connecticut River to Watch Hill, Fishers Island
         (-72.25, 40.98, -72.10, 41.10),   # Three Mile Harbor
         (-64.92, 32.22, -64.62, 32.42)]   # Bermuda (Brad 2026-12-31)
TOWNS = [('Mamaroneck, NY', 40.945, -73.728, 2.2), ('Manhasset Bay (Port Washington), NY', 40.832, -73.700, 2.6), ('Glen Cove, NY', 40.860, -73.640, 2.0),
         ('Great Neck, NY', 40.800, -73.740, 3.2),
         ('Oyster Bay, NY', 40.873, -73.530, 2.0), ('City Island, Bronx', 40.849, -73.786, 1.5),
         ('Greenwich, CT', 41.020, -73.605, 4.0), ('Sag Harbor, NY', 40.998, -72.293, 1.8),
         ('Greenport, NY', 41.102, -72.362, 1.8), ('Port Jefferson, NY', 40.945, -73.068, 1.8),
         ('Mount Sinai, NY', 40.957, -73.030, 2.0), ('Northport, NY', 40.901, -73.345, 1.8), ('Cold Spring Harbor, NY', 40.871, -73.458, 1.6), ('Montauk, NY', 41.071, -71.936, 2.0), ('Montauk, NY', 41.035, -71.952, 1.4), ('Shelter Island, NY', 41.065, -72.330, 4.5), ('Orient, NY', 41.140, -72.295, 3.0), ('Orient, NY', 41.158, -72.245, 1.2), ('Stamford, CT', 41.040, -73.535, 2.3),
         ('Westport, CT', 41.128, -73.362, 2.6),
         ('Block Island, RI', 41.175, -71.567, 2.6), ('Vineyard Haven, MA', 41.455, -70.600, 1.8),
         ('Oak Bluffs, MA', 41.457, -70.557, 1.5), ('Edgartown, MA', 41.389, -70.513, 1.8),
         ('Menemsha, MA', 41.354, -70.767, 1.0), ('Nantucket, MA', 41.284, -70.099, 1.8),
         ('Mystic, CT', 41.355, -71.966, 1.6), ('Newport, RI', 41.487, -71.316, 2.2),
         # Brad 2026-12-31: "add them all" (more stops around the Sound)
         ('Old Saybrook, CT', 41.283, -72.350, 2.0), ('Essex, CT', 41.352, -72.389, 1.8), ('Old Lyme, CT', 41.300, -72.325, 1.6),
         ('Norwalk, CT', 41.098, -73.415, 2.5), ('Southport, CT', 41.128, -73.285, 1.5), ('Milford, CT', 41.215, -73.055, 2.0),
         ('New Haven, CT', 41.290, -72.915, 2.0), ('Branford & Stony Creek, CT', 41.262, -72.815, 1.5), ('Branford & Stony Creek, CT', 41.266, -72.756, 1.2),
         ('Guilford, CT', 41.270, -72.680, 1.8), ('Clinton & Westbrook, CT', 41.270, -72.525, 1.5), ('Clinton & Westbrook, CT', 41.272, -72.445, 2.0),
         ('Niantic, CT', 41.318, -72.193, 1.8), ('New London & Groton, CT', 41.352, -72.090, 2.0), ('Noank, CT', 41.326, -71.988, 1.2),
         ('Stonington, CT', 41.336, -71.906, 1.5), ('Watch Hill, RI', 41.310, -71.857, 1.5), ('Fishers Island, NY', 41.255, -72.030, 2.0),
         ('Huntington & Centerport, NY', 40.893, -73.418, 1.8), ('Huntington & Centerport, NY', 40.892, -73.375, 1.4), ('Sea Cliff, NY', 40.845, -73.655, 1.2),
         ('Bayville, NY', 40.910, -73.562, 2.0), ('Stony Brook & Setauket, NY', 40.915, -73.145, 1.5), ('Stony Brook & Setauket, NY', 40.945, -73.110, 1.3),
         ('Mattituck, NY', 41.010, -72.560, 1.5), ('Southold, NY', 41.060, -72.422, 2.0), ('Three Mile Harbor, NY', 41.030, -72.185, 2.0),
         ('Little Compton, RI', 41.468, -71.195, 1.8), ('Little Compton, RI', 41.495, -71.170, 1.2),
         ('Tiverton & Portsmouth, RI', 41.625, -71.210, 2.0), ('Jamestown, RI', 41.497, -71.367, 1.8), ('Galilee & Point Judith, RI', 41.380, -71.510, 2.0),
         ('Wickford, RI', 41.572, -71.448, 1.6), ('Bristol, RI', 41.670, -71.278, 1.8), ('Warren, RI', 41.728, -71.283, 1.5), ('East Greenwich, RI', 41.662, -71.448, 1.6),
         ('Larchmont, NY', 40.920, -73.752, 1.8), ('New Rochelle, NY', 40.895, -73.780, 2.0), ('Rye, NY', 40.965, -73.680, 2.0), ('Port Chester, NY', 41.000, -73.665, 1.5),
         # Brad 2026-12-31: Bermuda (chart now reaches it)
         ("St. George's, Bermuda", 32.381, -64.677, 1.6), ("St. David's, Bermuda", 32.364, -64.655, 1.2),
         ('Hamilton, Bermuda', 32.293, -64.782, 2.2), ('Flatts, Bermuda', 32.322, -64.737, 1.0),
         ('Dockyard, Bermuda', 32.326, -64.835, 1.5), ('Somerset, Bermuda', 32.300, -64.866, 1.3)]
ORDER = ['City Island, Bronx', 'New Rochelle, NY', 'Larchmont, NY', 'Mamaroneck, NY', 'Rye, NY', 'Port Chester, NY', 'Greenwich, CT', 'Stamford, CT', 'Norwalk, CT', 'Westport, CT', 'Southport, CT', 'Milford, CT', 'New Haven, CT', 'Branford & Stony Creek, CT', 'Guilford, CT', 'Clinton & Westbrook, CT', 'Old Saybrook, CT', 'Essex, CT', 'Old Lyme, CT', 'Niantic, CT', 'New London & Groton, CT', 'Noank, CT', 'Manhasset Bay (Port Washington), NY', 'Sea Cliff, NY', 'Glen Cove, NY', 'Bayville, NY', 'Oyster Bay, NY', 'Cold Spring Harbor, NY', 'Huntington & Centerport, NY', 'Northport, NY', 'Stony Brook & Setauket, NY', 'Port Jefferson, NY', 'Mount Sinai, NY', 'Mattituck, NY', 'Southold, NY', 'Greenport, NY', 'Shelter Island, NY', 'Orient, NY', 'Sag Harbor, NY', 'Three Mile Harbor, NY', 'Montauk, NY', 'Fishers Island, NY', 'Mystic, CT', 'Stonington, CT', 'Watch Hill, RI', 'Newport, RI', 'Jamestown, RI', 'Galilee & Point Judith, RI', 'Wickford, RI', 'East Greenwich, RI', 'Warren, RI', 'Bristol, RI', 'Tiverton & Portsmouth, RI', 'Little Compton, RI', 'Block Island, RI', 'Vineyard Haven, MA', 'Oak Bluffs, MA', 'Edgartown, MA', 'Menemsha, MA', 'Nantucket, MA', 'Great Neck, NY',
         "St. George's, Bermuda", "St. David's, Bermuda", 'Flatts, Bermuda', 'Hamilton, Bermuda', 'Dockyard, Bermuda', 'Somerset, Bermuda']
CATS = {'restaurant', 'casual_eatery', 'bar', 'brewery', 'pub', 'cafe', 'coffee_shop', 'deli', 'sandwich_shop'}  # Brad 2026-12-31: keep cafes and delis
PASTRY = {'bakery', 'patisserie_cake_shop', 'donut_shop', 'coffee_roastery', 'coffee_shop'}  # Brad 2026-12-31: add pastry and coffee shops
TREATS = {'ice_cream_shop', 'dessert_shop', 'frozen_yogurt_shop', 'gelato', 'shaved_ice_shop', 'juice_bar',
          'smoothie_juice_bar', 'bubble_tea_shop', 'chocolatier', 'candy_store'}  # Brad 2026-12-31: Ralph's Italian Ices etc.
PASTRY |= TREATS
DROPH = {'food_truck', 'grocery_store'}
CHAINS = set()  # Brad 2026-12-31 wants chains like Dunkin' too
BAD = re.compile(r'\b(llc|inc|corp|corporation|hospitality|management|catering|caterers|events?|holdings|group|quickserve|express)\b', re.I)
# hand-checked bad rows (misplaced geocodes, duplicates of a sister listing)
DROP = {'Bemelmans Bar, The Carlyle', 'John Philippides, Real Estate Agent', "Santa's Sleigh Station", 'Irish American Club', 'Ferry Boat Island', 'Martha S Vineyard', 'Fish Port, General Santos City,Philippines', 'Edgartown Yacht Club', 'Edgartown Reading Room', 'Kaitlin Miller', 'The Black Dog Water St. Bakery', 'The Cove Restaurant & Oyster Bar', 'Sea Cliff Boardwalk', 'Bimbo Bakeries', 'Prime', 'The Marinas at Harbor Point', 'Food By Flik', 'Harbor H Dr Restaurant', 'Rascal Flatts', 'Smithtown Bistro & Pub', "Sammy's Fish Box", 'Seafood Kingz 2', "Queen's Club Building"}

# Sub-types for the layer's switches (key -> cuisines from the Overture taxonomy leaf)
TYPES = [('seafood', ['seafood', 'fish and chips']),
         ('italian', ['italian', 'pizza']),
         ('american', ['american', 'bar and grill', 'burger', 'barbecue', 'steakhouse', 'diner', 'chicken', 'hot dog',
                       'pancake house', 'breakfast and brunch', 'sandwich shop']),
         ('mexican', ['mexican', 'taco', 'latin american', 'caribbean', 'salvadoran', 'brazilian', 'cuban', 'peruvian']),
         ('euro', ['mediterranean', 'french', 'greek', 'spanish', 'tapas bar', 'ukrainian', 'turkish', 'portuguese']),
         ('asian', ['chinese', 'japanese', 'sushi', 'indian', 'north indian', 'thai', 'asian', 'ramen', 'korean', 'vietnamese']),
         ('bar', ['bar', 'cocktail bar', 'brewery', 'pub', 'irish pub', 'beer bar', 'sports bar', 'wine bar', 'dive bar', 'gastropub', 'lounge']),
         ('cafe', ['cafe', 'coffee shop', 'acai bowls', 'coffee roastery', 'tea room']),
         ('bakery', ['bakery', 'donut shop', 'bagel shop', 'patisserie cake shop']),
         ('deli', ['delicatessen', 'deli']),
         ('treats', ['ice cream shop', 'dessert shop', 'frozen yogurt shop', 'gelato', 'shaved ice shop', 'juice bar',
                     'smoothie juice bar', 'bubble tea shop', 'chocolatier', 'candy store'])]
def type_of(c):
    for k, cs in TYPES:
        if c in cs: return k
    return 'other'

LAT0 = 40.95; KX = 111320 * math.cos(math.radians(LAT0)); KY = 110540
def xy(lng, lat): return ((lng + 73.0) * KX, (lat - LAT0) * KY)
def proj(g): return shapely.transform(g, lambda c: [[(x + 73.0) * KX, (y - LAT0) * KY] for x, y in c])
def norm(s): return re.sub(r'[^a-z0-9]', '', s.lower().replace('restaurant', '').replace('the', ''))

def fetch(kind, cols):
    s3 = pfs.S3FileSystem(anonymous=True, region='us-west-2',
                          proxy_options=os.environ.get('HTTPS_PROXY') or os.environ.get('https_proxy'))
    d = ds.dataset(f'overturemaps-us-west-2/release/{RELEASE}/{kind}/', filesystem=s3, format='parquet')
    rows = []
    for B in BOXES:
        f = ((ds.field('bbox', 'xmax') > B[0]) & (ds.field('bbox', 'xmin') < B[2]) &
             (ds.field('bbox', 'ymax') > B[1]) & (ds.field('bbox', 'ymin') < B[3]))
        rows += d.to_table(filter=f, columns=cols).to_pylist()
    return rows

def main():
    water = fetch('theme=base/type=water', ['subtype', 'class', 'geometry', 'is_salt'])
    salt = []
    for r in water:
        if r['subtype'] == 'ocean' or r['is_salt'] or r['class'] in ('tidal_channel', 'lagoon') or r['subtype'] == 'river':  # tidal rivers: Mystic, Saugatuck
            g = shapely.wkb.loads(r['geometry'])
            if g.geom_type in ('Polygon', 'MultiPolygon'): salt.append(proj(g))
    tree = STRtree(salt)
    places = fetch('theme=places/type=place', ['names', 'basic_category', 'taxonomy', 'confidence', 'websites',
                                               'phones', 'addresses', 'operating_status', 'sources', 'bbox', 'brand'])
    keep = []
    for p in places:
        hier = (p['taxonomy'] or {}).get('hierarchy') or []
        if (p['basic_category'] not in CATS and not (set(hier) & PASTRY)) or (p['operating_status'] or 'open') != 'open': continue
        if (p['confidence'] or 0) < 0.9: continue
        src = {s['dataset'] for s in p['sources'] or []}
        # Brad 2026-12-31: no permanently closed places. Foursquare/BrightQuery-only rows and rows whose
        # Meta page is weak are often closed (e.g. Costa De Espana, Port Jefferson), so require a Meta
        # source that Meta itself rates >= 0.5.
        if max([s.get('confidence') or 0 for s in p['sources'] or [] if s['dataset'] == 'meta'] or [0]) < META_MIN: continue
        name = (p['names'] or {}).get('primary')
        if name and ' | ' in name: name = name.split(' | ')[0]  # 'Diwan | The Best Indian ...'
        brand = ((p['brand'] or {}).get('names') or {}).get('primary') if p['brand'] else None
        if not name or BAD.search(name) or name in DROP or name in CHAINS or brand in CHAINS: continue
        if set(hier) & DROPH and not set(hier) & PASTRY: continue
        b = p['bbox']; lat = (b['ymin'] + b['ymax']) / 2; lng = (b['xmin'] + b['xmax']) / 2
        town = next((n for n, tl, tg, rk in TOWNS if math.hypot((lng - tg) * KX, (lat - tl) * KY) < rk * 1000), None)
        if not town: continue
        hit = tree.query_nearest(shapely.Point(*xy(lng, lat)), max_distance=MAXW, return_distance=True)
        if len(hit[0]) == 0: continue
        keep.append(dict(p=p, name=name, town=town, lat=lat, lng=lng, hier=hier, w=float(min(hit[1]))))
    keep.sort(key=lambda x: -x['p']['confidence'])
    dine = json.load(open(POIS))['dine']
    out = []
    for x in keep:
        near = lambda y: math.hypot((x['lng'] - y['lng']) * 84000, (x['lat'] - y['lat']) * 111000)
        a = norm(x['name'])
        if any(near(y) < 200 and (a == norm(y['name']) or (len(a) > 4 and (a in norm(y['name']) or norm(y['name']) in a))) for y in out): continue
        if any(near(d) < 250 and (norm(d['name'])[:8] in a or a[:8] in norm(d['name'])) for d in dine): continue  # already a Dock & dine pin
        p = x['p']
        e = dict(name=x['name'], town=x['town'], lat=round(x['lat'], 5), lng=round(x['lng'], 5))
        c = (x['hier'] or ['restaurant'])[-1].replace('_restaurant', '').replace('_', ' ')
        if c != 'restaurant': e['cuisine'] = c
        e['type'] = type_of(c)
        addr = ((p['addresses'] or [{}])[0] or {}).get('freeform')
        if addr: e['addr'] = addr.title() if addr.isupper() else addr
        if p['phones']: e['phone'] = p['phones'][0]
        w = (p['websites'] or [None])[0]
        if w and not w.startswith('http'): w = 'https://' + w
        if w and re.match(r'^https?://[^\s"<>]+$', w): e['url'] = w
        e['walk_m'] = round(x['w'])
        e['q'] = ' '.join(filter(None, [x['name'], addr, x['town']]))
        out.append(e)
    out.sort(key=lambda e: (ORDER.index(e['town']), e['walk_m']))
    doc = {'_note': ("Restaurants near the water for the chart's Restaurants layer (inc/wind-map.php). Source: Overture Maps "
                     f"Foundation Places, release {RELEASE} (CDLA-Permissive-2.0), filtered to open places with confidence >= 0.9 "
                     f"and a recent Meta/Overture signal, within {MAXW} m (about a 5-minute walk) of salt water. walk_m = metres to "
                     "the shoreline. Built by tools/build-restaurants.py. Businesses change: popups say to check before you go."),
           'source': 'Overture Maps Foundation, overturemaps.org (CDLA-Permissive-2.0)', 'release': RELEASE, 'restaurants': out}
    with open(OUT, 'w') as fh:
        fh.write('{"_note":' + json.dumps(doc['_note']) + ',\n"source":' + json.dumps(doc['source']) + ',\n"release":"' + RELEASE + '",\n"restaurants":[\n')
        fh.write(',\n'.join(json.dumps(e, ensure_ascii=False) for e in out) + '\n]}\n')
    print(len(out), collections.Counter(e['town'] for e in out))

if __name__ == '__main__':
    main()
