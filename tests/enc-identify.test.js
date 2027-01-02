/* Unit tests for assets/js/enc-identify.js. Run: node --test tests/ */
'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const E = require('../assets/js/enc-identify.js');

const O = { draftFt: 5, marginFt: 3 };   // flag under 8.0 ft
const fx = (n) => require('./fixtures/' + n).features;
/* NOAA's raw feature (lon/lat x/y) -> what inc/enc-identify.php sends */
const conv = (f, kind) => ({ kind, svc: 'enc_harbour', layer_id: 0, layer_name: kind, attrs: f.attributes, geom: { type: 'point', lat: f.geometry.y, lon: f.geometry.x } });

test('null / missing VALSOU = unknown, dangerous, never 0', () => {
	for (const v of [null, undefined, '', '  ', 'Null', 'abc', NaN]) {
		const d = E.depthInfo(v, O);
		assert.equal(d.known, false);
		assert.equal(d.text, 'Depth unknown - treat as dangerous');
		assert.equal(d.flag, true);
		assert.equal(d.m, null);
		assert.doesNotMatch(d.text, /\b0(\.0)?\s*(ft|m)\b/);
	}
	/* a rock with no VALSOU is not given a depth from a sounding next to it */
	const it = E.describe({ kind: 'rock', attrs: { VALSOU: null, WATLEV: 3 }, geom: { type: 'point', lat: 40.93, lon: -73.71 } }, { lat: 40.93, lon: -73.71 }, O);
	assert.equal(it.depth.text, E.UNKNOWN);
	assert.equal(it.flag, true);
});

test('zero VALSOU is a real 0, at datum, and flagged', () => {
	const d = E.depthInfo(0, O);
	assert.equal(d.known, true);
	assert.equal(d.m, 0);
	assert.equal(d.text, '0.0 ft (0 m) at chart datum (MLLW)');
	assert.equal(d.flag, true);
	assert.equal(E.depthInfo('0', O).m, 0);
});

test('negative VALSOU keeps its sign: dries above datum', () => {
	const d = E.depthInfo(-0.5, O);
	assert.equal(d.m, -0.5);
	assert.equal(d.dries, true);
	assert.equal(d.text, 'Dries 1.6 ft (0.5 m) above chart datum (MLLW)');
	assert.equal(d.flag, true);
	assert.ok(d.ft < 0);
});

test('unit conversion metres -> feet', () => {
	assert.equal(E.depthInfo(1, O).text, '3.3 ft (1 m) below chart datum (MLLW)');
	assert.equal(E.depthInfo(3.6, O).text, '11.8 ft (3.6 m) below chart datum (MLLW)');
	assert.equal(E.depthInfo(10, O).text, '32.8 ft (10 m) below chart datum (MLLW)');
	assert.equal(E.depthInfo(2.44, O).text, '8.0 ft (2.44 m) below chart datum (MLLW)');
	assert.ok(Math.abs(E.depthInfo(1, O).ft - 3.28084) < 1e-9);
	const r = E.depthRange(2, 5, O);
	assert.equal(r.text, '6.6 ft (2 m) to 16.4 ft (5 m) (chart datum (MLLW))');
	assert.equal(r.flag, true);                       // 6.6 ft < 8 ft
	assert.equal(E.depthRange(null, 5, O).flag, true);
	assert.match(E.depthRange(null, 5, O).text, /unknown - treat as dangerous/);
});

test('draft + margin flag (defaults 5 + 3 ft)', () => {
	assert.equal(E.depthInfo(2.4, O).flag, true);     // 7.9 ft
	assert.equal(E.depthInfo(2.5, O).flag, false);    // 8.2 ft
	assert.equal(E.depthInfo(2.5, {}).flag, false);   // defaults are 5 + 3
	assert.equal(E.depthInfo(3.6, { draftFt: 9, marginFt: 3 }).flag, true);
	assert.match(E.depthInfo(2.4, O).flagText, /draft 5\.0 ft \+ 3\.0 ft margin \(8\.0 ft\)/);
});

test('nothing is ever labelled safe', () => {
	const texts = [];
	for (const v of [null, -1, 0, 1, 3.6, 50]) { const d = E.depthInfo(v, O); texts.push(d.text, d.flagText); }
	for (const q of Object.keys(E.DEC.QUASOU)) texts.push(E.decode('QUASOU', q));
	texts.push(E.EMPTY, E.summarize({ ok: true, features: [] }, { lat: 0, lon: 0 }, O).message);
	for (const f of fx('test1-rock-layer34.json')) E.describe(conv(f, 'rock'), { lat: 40.9336, lon: -73.7152 }, O).rows.forEach((r) => texts.push(r.join(' ')));
	for (const t of texts) assert.doesNotMatch(String(t), /\bsafe(ly|ty)?\b/i, t);
});

test('lon/lat order: ArcGIS x,y = lon,lat; Leaflet lat,lng', () => {
	assert.deepEqual(E.arcPoint({ x: -73.7152, y: 40.9336 }), { lat: 40.9336, lon: -73.7152 });
	const t = { dLat: 0.001, dLon: 0.002 };
	const e = E.envelope(40.9336, -73.7152, t);
	assert.equal(e.str, '-73.7172,40.9326,-73.7132,40.9346');   // xmin(lon),ymin(lat),xmax,ymax
	assert.ok(e.xmin < e.xmax && e.ymin < e.ymax);
	assert.ok(e.ymin > 40 && e.xmin < -73);
});

test('20 px tolerance at the current zoom', () => {
	const a = E.toleranceDeg(41, 15, 20);
	assert.ok(Math.abs(a.m - 20 * 156543.034 * Math.cos(41 * Math.PI / 180) / 32768) < 0.01);
	assert.ok(Math.abs(a.m - 72.1) < 0.5);
	assert.ok(a.dLon > a.dLat);                               // a degree of longitude is shorter
	assert.ok(Math.abs(E.toleranceDeg(41, 16, 20).m * 2 - a.m) < 1e-6);
});

test('test 1 fixture: Mamaroneck rock decodes from the live NOAA answer', () => {
	const f = fx('test1-rock-layer34.json');
	assert.equal(f.length, 1);
	const it = E.describe(conv(f[0], 'rock'), { lat: 40.9336, lon: -73.7152 }, O);
	assert.equal(it.title, 'Underwater / awash rock');
	assert.equal(it.depth.text, '11.8 ft (3.6 m) below chart datum (MLLW)');
	const rows = Object.fromEntries(it.rows);
	assert.equal(rows['Water level'], 'always under water/submerged');
	assert.equal(rows['Sounding quality'], 'least depth known');
	assert.equal(rows['Depth vs. surroundings'], 'within the range of depth of the surrounding depth area');
	assert.equal(rows['Source'], 'Chart 12367 (US, graph)');
	assert.equal(rows['Source date'], 'Feb 2013');
	assert.equal(rows['Chart cell'], 'US5HEPCB');
	assert.ok(it.dist < 5);
});

test('test 2 fixtures: G "5" buoy and its light', () => {
	const tap = { lat: 40.9373, lon: -73.7171 };
	const b = E.describe(conv(fx('test2-buoy-layer6.json')[0], 'buoy'), tap, O);
	const l = E.describe(conv(fx('test2-light-layer11.json')[0], 'light'), tap, O);
	assert.equal(b.name, 'Mamaroneck Harbor Channel Lighted Buoy 5');
	assert.equal(Object.fromEntries(b.rows).Type, 'port-hand lateral mark');   // CATLAM 1; green = port hand in IALA B (US)
	assert.equal(Object.fromEntries(b.rows).Colour, 'green');
	assert.equal(Object.fromEntries(b.rows).Shape, 'pillar');            // NOAA sends this one as text
	assert.equal(Object.fromEntries(l.rows).Characteristic, 'flashing, group (1), every 4 s');
	assert.equal(Object.fromEntries(l.rows).Shown, 'night light');
});

test('coded fields: lists, text, unknown codes shown raw', () => {
	assert.equal(E.decode('WATLEV', 3), 'always under water/submerged');
	assert.equal(E.decode('WATLEV', '4'), 'covers and uncovers');
	assert.equal(E.decode('WATLEV', 5), 'awash');
	assert.equal(E.decode('COLOUR', '3,4,3'), 'red, green, red');
	assert.equal(E.decode('WATLEV', 99), 'code 99');
	assert.equal(E.decode('WATLEV', null), null);
	const it = E.describe({ kind: 'rock', attrs: { VALSOU: 1, WATLEV: 99 }, geom: null }, { lat: 0, lon: 0 }, O);
	assert.equal(Object.fromEntries(it.rows)['Water level'], 'code 99 [raw 99]');
});

test('overlapping objects: hazards first, then aids, then depths; nearest first within a group', () => {
	const tap = { lat: 40.9336, lon: -73.7152 };
	const pt = (lat, lon) => ({ type: 'point', lat, lon });
	const resp = { ok: true, svc: 'enc_harbour', errors: [], features: [
		{ kind: 'depth', attrs: { DRVAL1: 2, DRVAL2: 5 }, geom: { type: 'area', rings: [[[40.93, -73.72], [40.94, -73.72], [40.94, -73.71], [40.93, -73.71], [40.93, -73.72]]] } },
		{ kind: 'sounding', attrs: { Z: 4.5 }, geom: pt(40.9336, -73.7152) },
		{ kind: 'buoy', attrs: { CATLAM: 2, COLOUR: '4' }, geom: pt(40.9336, -73.7152) },
		{ kind: 'obstr', attrs: { VALSOU: null }, geom: pt(40.9337, -73.7152) },
		{ kind: 'rock', attrs: { VALSOU: 3.6 }, geom: pt(40.9339, -73.7152) },
		{ kind: 'rock', attrs: { VALSOU: 1.2 }, geom: pt(40.9336, -73.7152) },
		{ kind: 'wreck', attrs: { VALSOU: -0.3 }, geom: pt(40.9336, -73.7152) },
	] };
	const s = E.summarize(resp, tap, O);
	assert.equal(s.state, 'ok');
	assert.deepEqual(s.items.map((i) => i.kind), ['rock', 'rock', 'wreck', 'obstr', 'buoy', 'sounding', 'depth']);
	assert.equal(s.items[0].depth.m, 1.2);      // the nearer rock first
	assert.equal(s.items[6].dist, 0);           // tap inside the depth area
});

test('empty result is not "no hazards"; errors look different', () => {
	const tap = { lat: 40.9, lon: -73.7 };
	const empty = E.summarize({ ok: true, features: [], errors: [] }, tap, O);
	assert.equal(empty.state, 'empty');
	assert.match(empty.message, /NOT a "no hazards" result/);
	const err = E.summarize({ ok: false, message: 'NOAA did not answer' }, tap, O);
	assert.equal(err.state, 'error');
	assert.match(err.message, /^Could not get chart objects/);
	assert.notEqual(err.message, empty.message);
	const half = E.summarize({ ok: true, features: [], errors: [{ kind: 'rock', msg: 'timeout' }] }, tap, O);
	assert.equal(half.state, 'error');           // nothing returned AND a layer failed: never "empty"
	const part = E.summarize({ ok: true, features: [{ kind: 'buoy', attrs: {}, geom: null }], errors: [{ kind: 'rock', msg: 'x' }] }, tap, O);
	assert.equal(part.state, 'partial');
	assert.match(part.message, /rock/);
	assert.equal(E.summarize(null, tap, O).state, 'error');
});

/* fake fetch: resolves when told, honours abort */
function fakeFetch(answer, delayMs) {
	const calls = [];
	const fn = (url, o) => new Promise((res, rej) => {
		calls.push(url);
		const t = delayMs === Infinity ? null : setTimeout(() => res({ ok: true, status: 200, json: () => Promise.resolve(answer) }), delayMs || 0);
		if (o && o.signal) o.signal.addEventListener('abort', () => { clearTimeout(t); const e = new Error('aborted'); e.name = 'AbortError'; rej(e); });
	});
	fn.calls = calls;
	return fn;
}
const url = (q) => '/ajax?lat=' + q.lat + '&lon=' + q.lon + '&z=' + q.z;

test('timeout after the limit, as an error of kind "timeout"', async () => {
	const id = E.makeIdentifier({ fetch: fakeFetch({}, Infinity), url, timeoutMs: 40 });
	await assert.rejects(id.identify(40.93, -73.71, 15), (e) => e.kind === 'timeout');
});

test('a new tap cancels the previous request', async () => {
	const f = fakeFetch({ ok: true, features: [] }, 30);
	const id = E.makeIdentifier({ fetch: f, url, timeoutMs: 1000 });
	const first = id.identify(40.93, -73.71, 15);
	const second = id.identify(40.94, -73.72, 15);
	await assert.rejects(first, (e) => e.kind === 'aborted');
	assert.deepEqual(await second, { ok: true, features: [] });
});

test('brief cache by rounded position and zoom; errors are not cached', async () => {
	let t = 0;
	const f = fakeFetch({ ok: true, features: [], errors: [] }, 0);
	const id = E.makeIdentifier({ fetch: f, url, timeoutMs: 1000, cacheMs: 1000, now: () => t });
	await id.identify(40.933601, -73.715201, 15);
	await id.identify(40.933602, -73.715202, 15.2);   // same rounded spot, same zoom
	assert.equal(f.calls.length, 1);
	await id.identify(40.933602, -73.715202, 16);
	assert.equal(f.calls.length, 2);
	t = 5000;
	await id.identify(40.933601, -73.715201, 15);    // expired
	assert.equal(f.calls.length, 3);
	const g = fakeFetch({ ok: true, features: [], errors: [{ kind: 'rock', msg: 'x' }] }, 0);
	const id2 = E.makeIdentifier({ fetch: g, url, timeoutMs: 1000 });
	await id2.identify(40.9, -73.7, 15); await id2.identify(40.9, -73.7, 15);
	assert.equal(g.calls.length, 2);
});

test('HTTP errors come back as errors, not empty results', async () => {
	const f = () => Promise.resolve({ ok: false, status: 502, json: () => Promise.resolve({ ok: false, message: 'NOAA did not answer' }) });
	const id = E.makeIdentifier({ fetch: f, url, timeoutMs: 1000 });
	await assert.rejects(id.identify(40.9, -73.7, 15), (e) => e.kind === 'http' && /NOAA/.test(e.message));
});

test('formatting helpers', () => {
	assert.equal(E.sorDate('201302'), 'Feb 2013');
	assert.equal(E.sorDate('19940101'), '1 Jan 1994');
	assert.equal(E.sorDate('xyz'), 'xyz');
	assert.equal(E.fmtLatLon(40.9336, -73.7152), '40\u00b056.016\u2032N 073\u00b042.912\u2032W (40.93360, -73.71520)');
	assert.equal(E.fmtDist(120), '120 m (0.065 nm)');
	assert.equal(E.distToGeom(0, 0, { type: 'line', paths: [[[-0.001, 0.001], [0.001, 0.001]]] }).toFixed(0), '111');
});

test('nav-aid labels in chart style', () => {
	assert.equal(E.aidNo('Mamaroneck Harbor Channel Lighted Buoy 5'), '5');
	assert.equal(E.aidNo('Hempstead Harbor Buoy C'), 'C');
	assert.equal(E.aidNo('Some Daybeacon 2A'), '2A');
	assert.equal(E.aidNo('Manhasset Bay Lighted Buoy 3BR'), '3BR');
	assert.equal(E.aidNo('Execution Rocks Light'), '');
	/* G "5" and its light (live NOAA attributes, test 2) */
	assert.deepEqual(E.aidLabel([
		{ k: 'buoy', n: 'Mamaroneck Harbor Channel Lighted Buoy 5', c: '4', s: 'pillar' },
		{ k: 'light', c: '4', lc: '2', g: '(1)', p: '4' },
	]), { l1: 'G "5"', l2: 'Fl G 4s' });
	/* unlighted green can: G C "1" */
	assert.deepEqual(E.aidLabel([{ k: 'buoy', n: 'X Buoy 1', c: '4', s: 'can (cylindrical)' }]), { l1: 'G C "1"', l2: '' });
	assert.deepEqual(E.aidLabel([{ k: 'buoy', n: 'X Buoy 2', c: '3', s: '1' }]), { l1: 'R N "2"', l2: '' });
	assert.deepEqual(E.aidLabel([{ k: 'buoy', n: 'X Buoy "MR"', c: '3,1', s: 'spherical' }]), { l1: 'RW "MR"', l2: '' });
	/* a lone light: group flashing, white left out */
	assert.deepEqual(E.aidLabel([{ k: 'light', n: 'Execution Rocks Light', c: '1', lc: '2', g: '(2)', p: '10' }]), { l1: 'Fl(2) 10s', l2: '' });
	/* unknown codes are left out, not guessed */
	assert.equal(E.lightText({ lc: '99', c: '4', p: '4' }), '');
});

test('charted areas: caution note, restricted area codes, unknown class', () => {
	/* live NOAA caution point off Mamaroneck (enc_harbour layer 31) */
	const f = fx('caution-point-layer31.json')[0];
	const it = E.describe(Object.assign(conv(f, 'area'), { layer_name: 'caution_area_point' }), { lat: 40.9412, lon: -73.6989 }, O);
	assert.equal(it.title, 'Caution area');
	assert.equal(it.hazard, false);
	assert.ok(it.rows.some((r) => r[0] === 'Note' && r[1] === '1.5 meters/5 feet in 1994'));
	assert.ok(['rock', 'wreck', 'obstr', 'buoy'].every((k) => E.KINDS[k].order < it.order) && it.order < E.KINDS.sounding.order);
	const r = E.describe({ kind: 'area', layer_name: 'restricted_area', attrs: { OBJL: 112, CATREA: '24', RESTRN: '1,13', TXTDSC: 'US5NY1AC.TXT' }, geom: null }, { lat: 0, lon: 0 }, O);
	assert.equal(r.title, 'Restricted area');
	assert.deepEqual(r.rows.find((x) => x[0] === 'Category'), ['Category', 'no wake area']);
	assert.equal(r.rows.find((x) => x[0] === 'Restriction')[1], 'anchoring prohibited, no wake');
	assert.match(r.rows.find((x) => x[0] === 'Chart note file')[1], /US5NY1AC\.TXT/);
	/* a class we have no name for: the layer name and the raw code, not a guess */
	const u = E.describe({ kind: 'area', layer_name: 'odd_thing_area', attrs: { OBJL: 999, RESTRN: '77' }, geom: null }, { lat: 0, lon: 0 }, O);
	assert.equal(u.title, 'odd thing [OBJL 999]');
	assert.match(u.rows.find((x) => x[0] === 'Restriction')[1], /raw 77/);
});

test('chart notes: links for the regulations they cite', () => {
	const note = 'Security Zone, 33 CFR 165.169: Navigation regulations are published in Chapter 2 of the U.S. Coast Pilot for this geographic area. Refer to regulation section numbers.';
	assert.deepEqual(E.regLinks(note, 40.9), [
		['33 CFR 165.169 (eCFR)', 'https://www.ecfr.gov/current/title-33/section-165.169'],
		['Coast Pilot 2, chapter 2: navigation regulations (NOAA PDF)', 'https://nauticalcharts.noaa.gov/publications/coast-pilot/files/cp2/CPB2_C02_WEB.pdf'],
	]);
	assert.equal(E.regLinks('see 33 CFR Part 110', 39.5)[0][1], 'https://www.ecfr.gov/current/title-33/part-110');
	assert.equal(E.regLinks('Chapter 2 of the Coast Pilot', 39.5)[0][1], 'https://nauticalcharts.noaa.gov/publications/coast-pilot/files/cp3/CPB3_C02_WEB.pdf');
	assert.deepEqual(E.regLinks('1.5 meters/5 feet in 1994', 40.9), []);
	const it = E.describe({ kind: 'area', layer_name: 'restricted_area', attrs: { OBJL: 112, INFORM: note }, geom: null }, { lat: 40.9, lon: -73.69 }, O);
	assert.equal(it.rows.filter((r) => r[0] === 'Read').length, 2);
});

test('site copy of the chart files: note text, discharge restriction, buoy classes', () => {
	/* No-Discharge Zone as tools/build-enc-objects.py stores it (US5NY1FI, off Bayville) */
	const ndz = E.describe({ kind: 'area', svc: 'enc_harbour', layer_name: 'Restricted_Area_area',
		attrs: { OBJL: 112, RESTRN: '16', INFORM: '40 CFR 140', TXTDSC: 'US381FIB.TXT', DSNM: 'US5NY1FI.000',
			_TXTDSC: 'NO-DISCHARGE ZONE, 40 CFR 140\nUnder the Clean Water Act Section 312, all vessels operating within a No-Discharge Zone (NDZ) are completely prohibited from discharging any sewage.' },
		geom: { type: 'area', rings: [[[40.92, -73.63], [40.93, -73.63], [40.93, -73.61], [40.92, -73.61], [40.92, -73.63]]] } },
		{ lat: 40.9246, lon: -73.6202 }, O);
	assert.equal(ndz.title, 'Restricted area');
	const r = Object.fromEntries(ndz.rows.filter((x) => x.length === 2));
	assert.equal(r.Restriction, 'discharging prohibited');
	assert.match(r['Chart note'], /^NO-DISCHARGE ZONE/);
	assert.equal(r['Chart note file'], undefined);
	assert.ok(ndz.rows.some((x) => x[0] === 'Read' && /ecfr\.gov\/current\/title-40\/part-140/.test(x[2])));
	assert.equal(r['From your tap'], 'tap is inside this area');
	assert.equal(ndz.hazard, false);
	/* numeric shape codes (GDAL) decode like ENC Direct's text */
	const b = E.describe({ kind: 'buoy', attrs: { OBJL: 19, BOYSHP: 2, COLOUR: '6', OBJNAM: 'Special Buoy A' }, geom: { type: 'point', lat: 40.93, lon: -73.7 } }, { lat: 40.93, lon: -73.7 }, O);
	assert.equal(b.title, 'Special purpose buoy');
	assert.ok(b.rows.some((x) => x[0] === 'Shape' && x[1] === 'can (cylindrical)'));
});

/* bridge clearances (v1.7.547) */
test('clrLabel: fixed, opening, overhead, horizontal, source tag', () => {
	const E = require('../assets/js/enc-identify.js');
	assert.deepStrictEqual(E.clrLabel({ k: 'bridge', v: 10.7 }), { l1: 'Cl 35 ft', l2: 'chart', cp: false });
	assert.deepStrictEqual(E.clrLabel({ k: 'bridge', vc: 3.0, vo: 41.1, h: 91.4 }), { l1: 'Cl 10 ft closed / 135 open', l2: 'Hor 300 ft \u00b7 chart', cp: false });
	assert.strictEqual(E.clrLabel({ k: 'overhead', v: 25.9, l: 'Cable_Overhead_line' }).l1, 'OH cable Cl 85 ft');
	assert.strictEqual(E.clrLabel({ k: 'overhead', v: 30, l: 'Pipeline_Overhead_line' }).l1, 'OH pipe Cl 98 ft');
	assert.strictEqual(E.clrLabel({ k: 'bridge', h: 50 }).l1, 'Hor Cl 164 ft');
	assert.strictEqual(E.clrLabel({ k: 'bridge' }).l1, '');
	/* Coast Pilot figures arrive converted to metres: 110 ft / 354 ft */
	assert.deepStrictEqual(E.clrLabel({ k: 'bridge', v: 110 / 3.28084, h: 354 / 3.28084, cp: 2 }), { l1: 'Cl 110 ft', l2: 'Hor 354 ft \u00b7 Coast Pilot', cp: true });
});
test('describe: Coast Pilot clearances first, chart after', () => {
	const E = require('../assets/js/enc-identify.js');
	const d = E.describe({ kind: 'bridge', layer_name: 'Bridge_area', attrs: { OBJNAM: 'Victory Bridge', CATBRG: '1', VERCLR: 33.5, HORCLR: 107.8,
		_CP: { name: 'Victory Bridge (fixed)', v: 110, hz: 354, vol: 2, table: 'Raritan River and South River', src: 'U.S. Coast Pilot 2, 2027 (56 edition)' } },
		geom: { type: 'point', lat: 40.5089, lon: -74.2908 } }, { lat: 40.5089, lon: -74.2908 }, {});
	const names = d.rows.map((x) => x[0]);
	const r = Object.fromEntries(d.rows.map((x) => [x[0], x[1]]));
	assert.strictEqual(r['Vertical clearance'], '110 ft');
	assert.strictEqual(r['Horizontal clearance'], '354 ft');
	assert.strictEqual(r['Vertical clearance (chart)'], '109.9 ft (33.5 m)');
	assert.match(r['Clearance source'], /Coast Pilot 2.*Raritan River/);
	assert.ok(names.indexOf('Vertical clearance') < names.indexOf('Vertical clearance (chart)'));
});
test('describe: bridge rows', () => {
	const E = require('../assets/js/enc-identify.js');
	const d = E.describe({ kind: 'bridge', layer_name: 'Bridge_area', attrs: { OBJNAM: 'Goethals Bridge', CATBRG: '1', VERCLR: 40.5, HORCLR: 274.3, DSNM: 'US5NY1CM.000' },
		geom: { type: 'area', rings: [[[40.63, -74.2], [40.63, -74.19], [40.64, -74.19], [40.63, -74.2]]] } }, { lat: 40.635, lon: -74.195 }, {});
	const r = Object.fromEntries(d.rows.map((x) => [x[0], x[1]]));
	assert.strictEqual(d.title, 'Bridge');
	assert.strictEqual(d.name, 'Goethals Bridge');
	assert.strictEqual(r['Type'], 'fixed bridge');
	assert.strictEqual(r['Vertical clearance'], '132.9 ft (40.5 m)');
	assert.strictEqual(r['Horizontal clearance'], '899.9 ft (274.3 m)');
	assert.match(r['Measured from'], /mean high water/);
	const o = E.describe({ kind: 'bridge', layer_name: 'Bridge_line', attrs: { CATBRG: '4', VERCCL: 9.4, VERCOP: 41.1 }, geom: { type: 'point', lat: 1, lon: 1 } }, { lat: 1, lon: 1 }, {});
	const ro = Object.fromEntries(o.rows.map((x) => [x[0], x[1]]));
	assert.strictEqual(ro['Type'], 'lifting bridge');
	assert.strictEqual(ro['Vertical clearance, closed'], '30.8 ft (9.4 m)');
	assert.strictEqual(ro['Vertical clearance, open'], '134.8 ft (41.1 m)');
});
