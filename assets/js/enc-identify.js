/* Tap-to-identify charted objects: the parts with no map or page in them, so
   they can be unit-tested in Node (tests/enc-identify.test.js) and used by
   inc/wind-map.php in the browser (window.OYCENC).

   Data: NOAA ENC Direct (encdirect.noaa.gov) through our own server
   (admin-ajax oyc_enc_id, inc/enc-identify.php). Depths in S-57 are metres
   (VALSOU, Z, DRVAL1/2), below chart datum; NOAA's US charts use MLLW.

   Safety rules (Brad, 2026-12-31):
   - no VALSOU      -> "Depth unknown - treat as dangerous", never 0, never
                       taken from nearby soundings
   - negative depth -> dries above datum (sign kept)
   - known depth under draft + margin is flagged
   - nothing is ever called "safe"
   - "no objects returned" is never "no hazards"; errors look different */
(function (root, factory) {
	var m = factory();
	if (typeof module === 'object' && module.exports) module.exports = m;
	else root.OYCENC = m;
})(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	/* S-57 attribute values (IHO S-57 Ed 3.1 object catalogue, from GDAL's
	   s57expectedinput.csv v3.8.0; typos there fixed, and QUASOU 7 reworded so
	   the sheet never says "safe"). A code not in this table is shown raw. */
	var DEC = {"BCNSHP":{"1":"stake, pole, perch, post","2":"withy","3":"beacon tower","4":"lattice beacon","5":"pile beacon","6":"cairn","7":"buoyant beacon"},"BOYSHP":{"1":"conical (nun, ogival)","2":"can (cylindrical)","3":"spherical","4":"pillar","5":"spar (spindle)","6":"barrel (tun)","7":"super-buoy","8":"ice buoy"},"CATACH":{"1":"unrestricted anchorage","2":"deep water anchorage","3":"tanker anchorage","4":"explosives anchorage","5":"quarantine anchorage","6":"sea-plane anchorage","7":"small craft anchorage","8":"small craft mooring area","9":"anchorage for periods up to 24 hours"},"CATBRG":{"1":"fixed bridge","2":"opening bridge","3":"swing bridge","4":"lifting bridge","5":"bascule bridge","6":"pontoon bridge","7":"draw bridge","8":"transporter bridge","9":"footbridge","10":"viaduct","11":"aqueduct","12":"suspension bridge"},"CATCBL":{"1":"power line","3":"transmission line","4":"telephone","5":"telegraph","6":"mooring cable/chain"},"CATDPG":{"2":"chemical waste dumping ground","3":"nuclear waste dumping ground","4":"explosives dumping ground","5":"spoil ground","6":"vessel dumping ground"},"CATLAM":{"1":"port-hand lateral mark","2":"starboard-hand lateral mark","3":"preferred channel to starboard lateral mark","4":"preferred channel to port lateral mark"},"CATLIT":{"1":"directional function","10":"subsidiary light","11":"spotlight","12":"front","13":"rear","14":"lower","15":"upper","16":"moiré effect","17":"emergency","18":"bearing light","19":"horizontally disposed","20":"vertically disposed","4":"leading light","5":"aero light","6":"air obstruction light","7":"fog detector light","8":"flood light","9":"strip light"},"CATMPA":{"2":"torpedo exercise area","3":"submarine exercise area","4":"firing danger area","5":"mine-laying practice area","6":"small arms firing range"},"CATNAV":{"1":"clearing line","2":"transit line","3":"leading line bearing a recommended track"},"CATOBS":{"1":"snag / stump","2":"wellhead","3":"diffuser","4":"crib","5":"fish haven","6":"foul area","7":"foul ground","8":"ice boom","9":"ground tackle"},"CATPIP":{"2":"outfall pipe","3":"intake pipe","4":"sewer","5":"bubbler system","6":"supply pipe"},"CATREA":{"1":"offshore safety zone","10":"historic wreck area","12":"navigational aid safety zone","14":"minefield","18":"swimming area","19":"waiting area","20":"research area","21":"dredging area","22":"fish sanctuary","23":"ecological reserve","24":"no wake area","25":"swinging area","4":"nature reserve","5":"bird sanctuary","6":"game preserve","7":"seal sanctuary","8":"degaussing range","9":"military area"},"CATTRK":{"1":"based on a system of fixed marks","2":"not based on a system of fixed marks"},"CATWRK":{"1":"non-dangerous wreck","2":"dangerous wreck","3":"distributed remains of wreck","4":"wreck showing mast/masts","5":"wreck showing any portion of hull or superstructure"},"COLOUR":{"1":"white","10":"violet","11":"orange","12":"magenta","13":"pink","2":"black","3":"red","4":"green","5":"blue","6":"yellow","7":"grey","8":"brown","9":"amber"},"COLPAT":{"1":"horizontal stripes","2":"vertical stripes","3":"diagonal stripes","4":"squared","5":"stripes (direction unknown)","6":"border stripes"},"CONDTN":{"1":"under construction","2":"ruined","3":"under reclamation","4":"wingless","5":"planned construction"},"EXCLIT":{"1":"light shown without change of character","2":"daytime light","3":"fog light","4":"night light"},"EXPSOU":{"1":"within the range of depth of the surrounding depth area","2":"shoaler than range of depth of the surrounding depth area","3":"deeper than range of depth of the surrounding depth area"},"JRSDTN":{"1":"international","2":"national","3":"national sub-division"},"LITCHR":{"1":"fixed","10":"interrupted very quick-flashing","11":"interrupted ultra quick-flashing","12":"morse","13":"fixed / flash","14":"flash / long-flash","15":"occulting / flash","16":"fixed / long-flash","17":"occulting alternating","18":"long-flash alternating","19":"flash alternating","2":"flashing","20":"group alternating","25":"quick-flash plus long-flash","26":"very quick-flash plus long-flash","27":"ultra quick-flash plus long-flash","28":"alternating","29":"fixed and alternating flashing","3":"long-flashing","4":"quick-flashing","5":"very quick-flashing","6":"ultra quick-flashing","7":"isophased","8":"occulting","9":"interrupted quick-flashing"},"NATQUA":{"1":"fine","10":"hard","2":"medium","3":"coarse","4":"broken","5":"sticky","6":"soft","7":"stiff","8":"volcanic","9":"calcareous"},"NATSUR":{"1":"mud","11":"lava","14":"coral","17":"shells","18":"boulder","2":"clay","3":"silt","4":"sand","5":"stone","6":"gravel","7":"pebbles","8":"cobbles","9":"rock"},"QUASOU":{"1":"depth known","10":"maintained depth","11":"not regularly maintained","2":"depth unknown","3":"doubtful sounding","4":"unreliable sounding","5":"no bottom found at value shown","6":"least depth known","7":"least depth unknown, clearance at least the value shown","8":"value reported (not surveyed)","9":"value reported (not confirmed)"},"RESTRN":{"1":"anchoring prohibited","10":"dredging restricted","11":"diving prohibited","12":"diving restricted","13":"no wake","14":"area to be avoided","15":"construction prohibited","2":"anchoring restricted","3":"fishing prohibited","4":"fishing restricted","5":"trawling prohibited","6":"trawling restricted","7":"entry prohibited","8":"entry restricted","9":"dredging prohibited","16":"discharging prohibited","17":"discharging restricted","18":"mineral exploration prohibited","19":"mineral exploration restricted","20":"drilling prohibited","21":"drilling restricted","22":"removing historical artifacts prohibited","23":"cargo transhipment (lightering) prohibited","24":"dragging prohibited","25":"stopping prohibited","26":"landing prohibited","27":"speed restricted"},"STATUS":{"1":"permanent","11":"extinguished","12":"illuminated","13":"historic","14":"public","15":"synchronized","16":"watched","17":"un-watched","18":"existence doubtful","2":"occasional","3":"recommended","4":"disused","5":"periodically/intermittent","6":"reserved","7":"temporary","8":"private","9":"mandatory"},"TECSOU":{"1":"found by echo-sounder","10":"photogrammetry","11":"satelite imagery","12":"found by levelling","13":"swept by side-scan sonar","14":"computer generated","2":"found by side scan sonar","3":"found by multi-beam","4":"found by diver","5":"found by lead-line","6":"swept by wire-drag","7":"found by laser","8":"swept by vertical acoustic system","9":"found by electromagnetic sensor"},"TRAFIC":{"1":"inbound","2":"outbound","3":"one-way","4":"two-way"},"VERDAT":{"1":"Mean low water springs","10":"Approximate lowest astronomical tide","11":"Nearly lowest low water","12":"Mean lower low water","13":"Low water","14":"Approximate mean low water","15":"Approximate mean lower low water","16":"Mean high water","17":"Mean high water springs","18":"High water","19":"Approximate mean sea level","2":"Mean lower low water springs","20":"High water springs","21":"Mean higher high water","22":"Equinoctial spring low water","23":"Lowest astronomical tide","24":"Local datum","25":"International Great Lakes Datum 1985","26":"Mean water level","27":"Lower low water large tide","28":"Higher high water large tide","29":"Nearly highest high water","3":"Mean sea level","4":"Lowest low water","5":"Mean low water","6":"Lowest low water springs","7":"Approximate mean low water springs","8":"Indian spring low water","9":"Low water springs"},"WATLEV":{"1":"partly submerged at high water","2":"always dry","3":"always under water/submerged","4":"covers and uncovers","5":"awash","6":"subject to inundation or flooding"}};
	/* S-57 object classes of the charted areas (OBJL code -> name; GDAL v3.8.0 data/s57objectclasses.csv) */
	var CLS = {"27":"Caution area","112":"Restricted area","20":"Cable area","22":"Cable, submarine","92":"Pipeline area","94":"Pipeline, submarine/on land","4":"Anchorage area","3":"Anchor berth","48":"Dumping ground","51":"Fairway","96":"Precautionary area","83":"Military practice area","85":"Navigation line","109":"Recommended track","108":"Recommended route centerline","146":"Traffic separation scheme boundary","145":"Traffic Separation Line","148":"Traffic separation scheme lane","149":"Traffic separation scheme roundabout","150":"Traffic Separation Zone","152":"Two-way route part","41":"Deep water route part","40":"Deep water route centerline","68":"Inshore traffic zone","1":"Administration area (Named)","31":"Contiguous zone","135":"Territorial sea area","50":"Exclusive Economic Zone","54":"Fishery zone","56":"Fishing ground","82":"Marine farm/culture","46":"Dredged area","163":"New object"};

	var M_FT = 3.28084;
	var UNKNOWN = 'Depth unknown - treat as dangerous';
	var DATUM = 'chart datum (MLLW)';

	/* what each server "kind" is, and its place in the list:
	   rocks, wrecks, obstructions, then aids, then depths */
	var KINDS = {
		rock:     { order: 0, title: 'Underwater / awash rock', hazard: true },
		wreck:    { order: 1, title: 'Wreck', hazard: true },
		obstr:    { order: 2, title: 'Obstruction', hazard: true },
		buoy:     { order: 3, title: 'Lateral buoy' },
		beacon:   { order: 3, title: 'Lateral beacon' },
		light:    { order: 3, title: 'Light' },
		bridge:   { order: 2.5, title: 'Bridge' },
		overhead: { order: 2.6, title: 'Overhead cable' },
		area:     { order: 3.5, title: 'Charted area' },
		sounding: { order: 4, title: 'Sounding' },
		depth:    { order: 5, title: 'Depth area' }
	};

	/* buoy / beacon classes other than lateral (OBJL -> title) */
	var AIDCLS = { '14': 'Cardinal buoy', '15': 'Installation buoy', '16': 'Isolated danger buoy', '18': 'Safe water buoy', '19': 'Special purpose buoy',
		'5': 'Cardinal beacon', '6': 'Isolated danger beacon', '8': 'Safe water beacon', '9': 'Special purpose beacon' };

	/* a number from an ArcGIS attribute, or null (never 0 for "missing") */
	function num(v) {
		if (v === null || v === undefined) return null;
		if (typeof v === 'number') return isFinite(v) ? v : null;
		if (typeof v === 'string') {
			var s = v.trim();
			if (/^[-+]?(\d+\.?\d*|\.\d+)$/.test(s)) return parseFloat(s);
		}
		return null;
	}
	function blank(v) { return v === null || v === undefined || (typeof v === 'string' && (v.trim() === '' || /^null$/i.test(v.trim()))); }

	/* decode a coded S-57 value; lists ("3,4,3") are decoded item by item.
	   Text that is already words (the service decodes some fields) is kept. */
	function decode(attr, v) {
		if (blank(v)) return null;
		var tab = DEC[attr] || {};
		var parts = String(v).split(',').map(function (s) { return s.trim(); }).filter(function (s) { return s !== ''; });
		if (!parts.length) return null;
		return parts.map(function (p) {
			if (/^\d+$/.test(p)) return tab[String(+p)] || ('code ' + p);
			return p;
		}).join(', ');
	}
	function isKnownCode(attr, v) {
		return !blank(v) && String(v).split(',').every(function (p) { p = p.trim(); return !/^\d+$/.test(p) || !!(DEC[attr] || {})[String(+p)]; });
	}

	function round(x, n) { var f = Math.pow(10, n); return Math.round(x * f) / f; }
	function ftOf(m) { return m * M_FT; }
	function fmtFt(m) { return ftOf(m).toFixed(1); }
	function fmtM(m) { var r = round(m, 2); return (Object.is(r, -0) ? 0 : r).toString(); }
	function needFt(o) { o = o || {}; var d = isFinite(o.draftFt) ? +o.draftFt : 5, g = isFinite(o.marginFt) ? +o.marginFt : 3; return { draft: d, margin: g, need: d + g }; }
	function flagText(o) { var n = needFt(o); return 'Less than your draft ' + n.draft.toFixed(1) + ' ft + ' + n.margin.toFixed(1) + ' ft margin (' + n.need.toFixed(1) + ' ft)'; }

	/* one depth value in metres (VALSOU or a sounding's Z) */
	function depthInfo(v, o) {
		var m = num(v), n = needFt(o);
		if (m === null) return { known: false, m: null, ft: null, text: UNKNOWN, flag: true, flagText: 'No depth on the chart for this object' };
		if (m < 0) return { known: true, m: m, ft: ftOf(m), dries: true, text: 'Dries ' + fmtFt(-m) + ' ft (' + fmtM(-m) + ' m) above ' + DATUM, flag: true, flagText: 'Uncovers at low water. ' + flagText(o) };
		var t = m === 0 ? '0.0 ft (0 m) at ' + DATUM : fmtFt(m) + ' ft (' + fmtM(m) + ' m) below ' + DATUM;
		var f = ftOf(m) < n.need;
		return { known: true, m: m, ft: ftOf(m), text: t, flag: f, flagText: f ? flagText(o) : '' };
	}

	/* a depth area: DRVAL1 (shallowest) to DRVAL2 (deepest) */
	function depthRange(d1, d2, o) {
		var lo = num(d1), hi = num(d2), n = needFt(o), t;
		function one(m) { return m < 0 ? 'dries ' + fmtFt(-m) + ' ft (' + fmtM(-m) + ' m)' : fmtFt(m) + ' ft (' + fmtM(m) + ' m)'; }
		if (lo === null) t = 'Shallowest depth unknown - treat as dangerous' + (hi !== null ? '; deepest ' + one(hi) : '');
		else t = one(lo) + ' to ' + (hi === null ? 'unknown' : one(hi)) + ' (' + DATUM + ')';
		var f = lo === null || ftOf(lo) < n.need;
		return { known: lo !== null, lo: lo, hi: hi, text: t, flag: f, flagText: f ? (lo === null ? 'No shallowest depth on the chart for this area' : (lo < 0 ? 'Part of this area dries. ' : 'Shallowest part: ') + flagText(o)) : '' };
	}

	var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
	function sorDate(s) {
		if (blank(s)) return null; s = String(s).trim();
		var m = /^(\d{4})(\d{2})?(\d{2})?$/.exec(s);
		if (!m) return s;
		var mo = m[2] ? +m[2] : 0, dy = m[3] ? +m[3] : 0;
		if (mo < 1 || mo > 12) return m[1];
		return (dy ? dy + ' ' : '') + MON[mo - 1] + ' ' + m[1];
	}
	/* SORIND "US,US,graph,Chart 12367" = country, agency, how, source */
	function sorInd(s) {
		if (blank(s)) return null; var p = String(s).split(',').map(function (x) { return x.trim(); });
		if (p.length >= 4) return p.slice(3).join(', ') + ' (' + p[1] + ', ' + p[2] + ')';
		return String(s);
	}

	/* ---- geometry ---- */
	var R = 6371008.8, RAD = Math.PI / 180;
	function distM(a1, o1, a2, o2) {
		var dA = (a2 - a1) * RAD, dO = (o2 - o1) * RAD;
		var h = Math.sin(dA / 2) * Math.sin(dA / 2) + Math.cos(a1 * RAD) * Math.cos(a2 * RAD) * Math.sin(dO / 2) * Math.sin(dO / 2);
		return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
	}
	/* metres to segment a-b from p, in a local flat projection (fine at a few km) */
	function segM(p, a, b) {
		var k = Math.cos(p[0] * RAD), ax = (a[1] - p[1]) * k, ay = a[0] - p[0], bx = (b[1] - p[1]) * k, by = b[0] - p[0];
		var dx = bx - ax, dy = by - ay, L = dx * dx + dy * dy, t = L ? -(ax * dx + ay * dy) / L : 0;
		t = Math.max(0, Math.min(1, t));
		var x = ax + t * dx, y = ay + t * dy;
		return Math.sqrt(x * x + y * y) * RAD * R;
	}
	function inRing(p, ring) {
		var x = p[1], y = p[0], c = false;
		for (var i = 0, j = ring.length - 1; i < ring.length; j = i++) {
			var yi = ring[i][0], xi = ring[i][1], yj = ring[j][0], xj = ring[j][1];
			if (((yi > y) !== (yj > y)) && (x < (xj - xi) * (y - yi) / (yj - yi) + xi)) c = !c;
		}
		return c;
	}
	/* g: {type:'point',lat,lon} | {type:'line',paths:[[[lat,lon],..]]} | {type:'area',rings:[..]} */
	function distToGeom(lat, lon, g) {
		if (!g) return null;
		var p = [lat, lon];
		if (g.type === 'point') return distM(lat, lon, g.lat, g.lon);
		var lines = g.type === 'area' ? g.rings : g.paths, best = Infinity, inside = false;
		(lines || []).forEach(function (l) {
			for (var i = 1; i < l.length; i++) best = Math.min(best, segM(p, l[i - 1], l[i]));
			if (l.length === 1) best = Math.min(best, distM(lat, lon, l[0][0], l[0][1]));
			if (g.type === 'area' && inRing(p, l)) inside = !inside;   /* even-odd: holes */
		});
		if (inside) return 0;
		return isFinite(best) ? best : null;
	}
	/* a representative point of a geometry, for the sheet's position line */
	function geomPoint(lat, lon, g) {
		if (!g) return null;
		if (g.type === 'point') return [g.lat, g.lon];
		var lines = g.type === 'area' ? g.rings : g.paths, best = null, bd = Infinity;
		(lines || []).forEach(function (l) { l.forEach(function (q) { var d = distM(lat, lon, q[0], q[1]); if (d < bd) { bd = d; best = q; } }); });
		return best;
	}
	function fmtDist(m) {
		if (m === null || !isFinite(m)) return null;
		if (m < 1) return 'at the tap';
		var nm = m / 1852;
		return (m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(2) + ' km') + ' (' + (nm < 0.1 ? nm.toFixed(3) : nm.toFixed(2)) + ' nm)';
	}
	function dm(v, pos, neg, w) {
		var h = v < 0 ? neg : pos; v = Math.abs(v);
		var d = Math.floor(v), mn = (v - d) * 60;
		if (mn >= 59.9995) { d++; mn = 0; }
		var ds = String(d); while (ds.length < w) ds = '0' + ds;
		return ds + '\u00b0' + (mn < 10 ? '0' : '') + mn.toFixed(3) + '\u2032' + h;
	}
	function fmtLatLon(lat, lon) { return dm(lat, 'N', 'S', 2) + ' ' + dm(lon, 'E', 'W', 3) + ' (' + lat.toFixed(5) + ', ' + lon.toFixed(5) + ')'; }

	/* search box: px screen pixels at zoom z (256-px Web Mercator tiles) */
	function toleranceDeg(lat, z, px) {
		var mpp = 156543.03392804097 * Math.cos(lat * RAD) / Math.pow(2, z), m = (px || 20) * mpp;
		return { m: m, dLat: m / 111320, dLon: m / (111320 * Math.max(0.01, Math.cos(lat * RAD))) };
	}
	/* ArcGIS order is x,y = lon,lat (Leaflet is lat,lng) */
	function envelope(lat, lon, t) {
		var e = { xmin: lon - t.dLon, ymin: lat - t.dLat, xmax: lon + t.dLon, ymax: lat + t.dLat };
		e.str = [e.xmin, e.ymin, e.xmax, e.ymax].map(function (v) { return round(v, 7); }).join(',');
		return e;
	}
	function arcPoint(g) { return { lat: g.y, lon: g.x }; }   /* {x:lon, y:lat} -> lat/lon */
	function cacheKey(lat, lon, z) { return lat.toFixed(5) + ',' + lon.toFixed(5) + '@' + Math.round(z); }

	/* Links for regulations a chart note cites (Brad 2026-12-31): "33 CFR 165.169"
	   -> eCFR; "Chapter 2 of the U.S. Coast Pilot" -> NOAA's chapter 2 PDF of the
	   Coast Pilot volume for the spot (2: Cape Cod to Sandy Hook, 3: south of it).
	   Returns [[label, url], ...]. */
	function regLinks(text, lat) {
		var out = [], seen = {}, m, re = /\b(\d{1,2})\s*CFR\s*(?:Part\s*)?(\d{1,4})(?:\.(\d{1,5}))?/gi;
		text = String(text || '');
		while ((m = re.exec(text))) {
			var u = 'https://www.ecfr.gov/current/title-' + (+m[1]) + (m[3] ? '/section-' + (+m[2]) + '.' + m[3] : '/part-' + (+m[2]));
			if (!seen[u]) { seen[u] = 1; out.push([m[1] + ' CFR ' + m[2] + (m[3] ? '.' + m[3] : '') + ' (eCFR)', u]); }
		}
		if (/coast\s*pilot/i.test(text) && /chapter\s*2\b/i.test(text)) {
			var v = (lat === undefined || lat === null || lat >= 40.45) ? 2 : 3;
			out.push(['Coast Pilot ' + v + ', chapter 2: navigation regulations (NOAA PDF)', 'https://nauticalcharts.noaa.gov/publications/coast-pilot/files/cp' + v + '/CPB' + v + '_C02_WEB.pdf']);
		}
		return out;
	}

	/* ---- one feature -> what the sheet shows ---- */
	function row(rows, label, v) { if (v !== null && v !== undefined && v !== '') rows.push([label, String(v)]); }
	function coded(rows, label, attr, a) { var t = decode(attr, a[attr]); if (t !== null) row(rows, label, t + (isKnownCode(attr, a[attr]) ? '' : ' [raw ' + a[attr] + ']')); }

	function describe(f, tap, o) {
		var a = f.attrs || {}, k = KINDS[f.kind] || { order: 9, title: f.layer_name || 'Object' }, rows = [], dep = null;
		var title = k.title;
		if (f.kind === 'wreck' || f.kind === 'obstr' || f.kind === 'rock') {
			if (f.geom && f.geom.type !== 'point') title += ' (' + (f.geom.type === 'area' ? 'area' : 'line') + ')';
			dep = depthInfo(a.VALSOU, o);
			coded(rows, 'Category', f.kind === 'wreck' ? 'CATWRK' : 'CATOBS', a);
			coded(rows, 'Water level', 'WATLEV', a);
			coded(rows, 'Sounding quality', 'QUASOU', a);
			coded(rows, 'Depth vs. surroundings', 'EXPSOU', a);
			coded(rows, 'Sounding technique', 'TECSOU', a);
			if (num(a.SOUACC) !== null) row(rows, 'Sounding accuracy', '\u00b1' + fmtFt(num(a.SOUACC)) + ' ft (\u00b1' + fmtM(num(a.SOUACC)) + ' m)');
			var su = decode('NATSUR', a.NATSUR), sq = decode('NATQUA', a.NATQUA);
			if (su !== null || sq !== null) row(rows, 'Bottom', [sq, su].filter(Boolean).join(' ') + ((isKnownCode('NATSUR', a.NATSUR) || blank(a.NATSUR)) && (isKnownCode('NATQUA', a.NATQUA) || blank(a.NATQUA)) ? '' : ' [raw ' + [a.NATQUA, a.NATSUR].filter(function (x) { return !blank(x); }).join(' / ') + ']'));
			if (num(a.HEIGHT) !== null) row(rows, 'Height', fmtFt(num(a.HEIGHT)) + ' ft (' + fmtM(num(a.HEIGHT)) + ' m)');
		} else if (f.kind === 'buoy' || f.kind === 'beacon') {
			if (AIDCLS[String(num(a.OBJL))]) title = AIDCLS[String(num(a.OBJL))];
			coded(rows, 'Type', 'CATLAM', a);
			coded(rows, 'Shape', f.kind === 'buoy' ? 'BOYSHP' : 'BCNSHP', a);
			coded(rows, 'Colour', 'COLOUR', a);
			coded(rows, 'Colour pattern', 'COLPAT', a);
		} else if (f.kind === 'light') {
			var ch = decode('LITCHR', a.LITCHR), parts = [];
			if (ch) parts.push(ch + (isKnownCode('LITCHR', a.LITCHR) ? '' : ' [raw ' + a.LITCHR + ']'));
			if (!blank(a.SIGGRP)) parts.push('group ' + a.SIGGRP);
			if (num(a.SIGPER) !== null) parts.push('every ' + num(a.SIGPER) + ' s');
			if (parts.length) row(rows, 'Characteristic', parts.join(', '));
			coded(rows, 'Colour', 'COLOUR', a);
			coded(rows, 'Shown', 'EXCLIT', a);
			coded(rows, 'Category', 'CATLIT', a);
			if (num(a.HEIGHT) !== null) row(rows, 'Height', fmtFt(num(a.HEIGHT)) + ' ft (' + fmtM(num(a.HEIGHT)) + ' m)');
			if (num(a.VALNMR) !== null) row(rows, 'Range', num(a.VALNMR) + ' nm');
			if (num(a.SECTR1) !== null && num(a.SECTR2) !== null) row(rows, 'Sector', num(a.SECTR1) + '\u00b0 to ' + num(a.SECTR2) + '\u00b0');
		} else if (f.kind === 'bridge' || f.kind === 'overhead') {
			/* clearances: NOAA charts heights above mean high water; the numbers are metres in the ENC */
			if (f.kind === 'overhead' && /pipe/i.test(f.layer_name || '')) title = 'Overhead pipeline';
			coded(rows, 'Type', f.kind === 'bridge' ? 'CATBRG' : (/pipe/i.test(f.layer_name || '') ? 'CATPIP' : 'CATCBL'), a);
			var hv = function (v) { return fmtFt(num(v)) + ' ft (' + fmtM(num(v)) + ' m)'; };
			var cp = a._CP && typeof a._CP === 'object' ? a._CP : null, cf = function (v) { return num(v) + ' ft'; };
			if (cp) {
				/* Brad 2027-01-02: the Coast Pilot's figures are the ones to use; the chart's are shown after them */
				if (!blank(cp.name)) row(rows, 'Coast Pilot name', cp.name);
				if (num(cp.v) !== null) row(rows, 'Vertical clearance', cf(cp.v));
				if (num(cp.vd) !== null) row(rows, 'Vertical clearance, closed (down)', cf(cp.vd));
				if (num(cp.vu) !== null) row(rows, 'Vertical clearance, open (up)', cf(cp.vu));
				if (num(cp.hz) !== null) row(rows, 'Horizontal clearance', cf(cp.hz));
				if (!blank(cp.info) && !/^notes? [\d ,and]+$/i.test(cp.info)) row(rows, 'Coast Pilot note', cp.info);
				row(rows, 'Clearance source', (cp.src || 'U.S. Coast Pilot') + (cp.table ? ', Structures across ' + cp.table : '') + ' (heights above mean high water)');
			}
			var ch = cp ? ' (chart)' : '';
			if (num(a.VERCLR) !== null) row(rows, 'Vertical clearance' + ch, hv(a.VERCLR));
			if (num(a.VERCCL) !== null) row(rows, 'Vertical clearance, closed' + ch, hv(a.VERCCL));
			if (num(a.VERCOP) !== null) row(rows, 'Vertical clearance, open' + ch, hv(a.VERCOP));
			if (num(a.VERCSA) !== null) row(rows, 'Safe vertical clearance' + ch, hv(a.VERCSA));
			if (num(a.HORCLR) !== null) row(rows, 'Horizontal clearance' + ch, hv(a.HORCLR));
			if (cp) { /* source row above */ }
			else if (num(a.VERCLR) !== null || num(a.VERCCL) !== null || num(a.VERCOP) !== null || num(a.VERCSA) !== null)
				row(rows, 'Measured from', blank(a.VERDAT) ? 'mean high water (NOAA’s datum for clearances); more room at lower tides, less in surges' : (decode('VERDAT', a.VERDAT) || a.VERDAT));
			else row(rows, 'Vertical clearance', 'not charted for this span, and not in the Coast Pilot tables: check the clearance gauges at the bridge');
		} else if (f.kind === 'sounding') {
			dep = depthInfo(a.VALSOU !== undefined ? a.VALSOU : a.Z, o);
			coded(rows, 'Sounding quality', 'QUASOU', a);
			coded(rows, 'Sounding technique', 'TECSOU', a);
		} else if (f.kind === 'area') {
			/* caution / restricted / cable ... areas and lines: what NOAA calls it, and its notes */
			var cn = CLS[String(num(a.OBJL))];
			title = cn ? cn.charAt(0).toUpperCase() + cn.slice(1) : String(f.layer_name || 'Charted area').replace(/_/g, ' ').replace(/ (area|line|point)$/i, '') + (num(a.OBJL) !== null ? ' [OBJL ' + num(a.OBJL) + ']' : '');
			if (f.geom && f.geom.type === 'point' && !/^(Caution|New)/.test(title)) title += ' (point)';
			['CATREA', 'CATCBL', 'CATPIP', 'CATACH', 'CATDPG', 'CATMPA', 'CATNAV', 'CATTRK'].forEach(function (c) { coded(rows, 'Category', c, a); });
			coded(rows, 'Restriction', 'RESTRN', a);
			coded(rows, 'Traffic', 'TRAFIC', a);
			coded(rows, 'Jurisdiction', 'JRSDTN', a);
			if (num(a.ORIENT) !== null) row(rows, 'Direction', num(a.ORIENT) + '\u00b0 true');
			if (num(a.DRVAL1) !== null) dep = depthRange(a.DRVAL1, a.DRVAL2, o);
			if (!blank(a.DATSTA)) row(rows, 'In force from', sorDate(a.DATSTA) || a.DATSTA);
			if (!blank(a.DATEND)) row(rows, 'In force until', sorDate(a.DATEND) || a.DATEND);
		} else if (f.kind === 'depth') {
			dep = depthRange(a.DRVAL1, a.DRVAL2, o);
			coded(rows, 'Sounding quality', 'QUASOU', a);
		}
		coded(rows, 'Status', 'STATUS', a);
		coded(rows, 'Condition', 'CONDTN', a);
		if (!blank(a.VERDAT) && f.kind !== 'bridge' && f.kind !== 'overhead') coded(rows, 'Vertical datum', 'VERDAT', a);
		if (!blank(a.INFORM)) row(rows, 'Note', a.INFORM);
		if (!blank(a.NINFOM) && a.NINFOM !== a.INFORM) row(rows, 'Note (local)', a.NINFOM);
		regLinks([a.INFORM, a.NINFOM].filter(function (x) { return !blank(x); }).join(' '), tap && tap.lat).forEach(function (l) { rows.push(['Read', l[0], l[1]]); });
		/* the chart note's own text, when the site's copy of the chart files has it (v1.7.518) */
		if (!blank(a._TXTDSC)) row(rows, 'Chart note', a._TXTDSC);
		else if (!blank(a.TXTDSC)) row(rows, 'Chart note file', a.TXTDSC + ' (NOAA text not available here: see the chart\u2019s notes)');
		if (!blank(a._TXTDSC)) regLinks(a._TXTDSC, tap && tap.lat).forEach(function (l) { if (!rows.some(function (r) { return r[2] === l[1]; })) rows.push(['Read', l[0], l[1]]); });
		if (!blank(a._NTXTDS) && a._NTXTDS !== a._TXTDSC) row(rows, 'Chart note (local)', a._NTXTDS);
		else if (!blank(a.NTXTDS) && a.NTXTDS !== a.TXTDSC) row(rows, 'Chart note file', a.NTXTDS);
		var src = sorInd(a.SORIND), sd = sorDate(a.SORDAT);
		if (src) row(rows, 'Source', src);
		if (sd) row(rows, 'Source date', sd);
		if (!blank(a.DSNM)) row(rows, 'Chart cell', String(a.DSNM).replace(/\.000$/, ''));
		var pt = geomPoint(tap.lat, tap.lon, f.geom), d = distToGeom(tap.lat, tap.lon, f.geom);
		if (pt) row(rows, f.geom.type === 'point' ? 'Position' : 'Nearest point', fmtLatLon(pt[0], pt[1]));
		var dt = fmtDist(d); if (dt) row(rows, 'From your tap', d === 0 && f.geom && f.geom.type === 'area' ? 'tap is inside this area' : dt);
		return {
			kind: f.kind, order: k.order, hazard: !!k.hazard, title: title,
			name: blank(a.OBJNAM) ? '' : String(a.OBJNAM),
			depth: dep, flag: !!(dep && dep.flag), rows: rows, dist: d, pt: pt,
			svc: f.svc, layer: f.layer_name, layerId: f.layer_id, raw: a, geom: f.geom
		};
	}
	function sortItems(items) {
		return items.map(function (x, i) { x._i = i; return x; }).sort(function (a, b) {
			return (a.order - b.order) || ((a.dist === null ? Infinity : a.dist) - (b.dist === null ? Infinity : b.dist)) || (a._i - b._i);
		});
	}

	/* the whole answer -> {state, items, message}. state: ok | partial | empty | error */
	var EMPTY = 'No objects returned here. This is NOT a "no hazards" result: objects may be just outside the search area, or not in this chart\u2019s data. Check the chart.';
	function summarize(resp, tap, o) {
		if (!resp || resp.ok === false) return { state: 'error', items: [], message: 'Could not get chart objects: ' + ((resp && (resp.message || resp.error)) || 'no answer from the chart service') + '. Nothing is known about hazards here.' };
		var items = sortItems((resp.features || []).map(function (f) { return describe(f, tap, o); }));
		var errs = resp.errors || [];
		var warn = errs.length ? 'Some chart layers did not answer (' + errs.map(function (e) { return e.kind; }).filter(function (v, i, s) { return s.indexOf(v) === i; }).join(', ') + '), so this list may be incomplete.' : '';
		if (resp.more) warn = (warn ? warn + ' ' : '') + 'More objects than shown; zoom in.';
		if (!items.length) return { state: errs.length ? 'error' : 'empty', items: [], message: errs.length ? 'Could not get chart objects: ' + warn + ' Nothing is known about hazards here.' : EMPTY };
		return { state: errs.length || resp.more ? 'partial' : 'ok', items: items, message: warn };
	}

	/* ---- fetching: one request at a time, 8 s limit, short cache ---- */
	function err(kind, msg) { var e = new Error(msg); e.kind = kind; return e; }
	function fetchJSON(fetchFn, url, ms, ctl) {
		var timer, timedOut = false;
		return new Promise(function (res, rej) {
			timer = setTimeout(function () { timedOut = true; try { ctl.abort(); } catch (x) {} rej(err('timeout', 'the chart service took longer than ' + Math.round(ms / 1000) + ' s')); }, ms);
			fetchFn(url, { signal: ctl.signal, credentials: 'same-origin' }).then(function (r) {
				return r.json().catch(function () { return null; }).then(function (j) {
					if (!r.ok) throw err('http', (j && (j.message || j.error)) || ('HTTP ' + r.status));
					if (!j) throw err('http', 'unreadable answer');
					return j;
				});
			}).then(res, function (e) {
				if (timedOut) return;
				if (e && e.name === 'AbortError') rej(err('aborted', 'replaced by a newer tap'));
				else rej(e && e.kind ? e : err('network', (e && e.message) || 'network error'));
			});
		}).finally(function () { clearTimeout(timer); });
	}
	/* opts: {fetch, url(q)->string, timeoutMs, cacheMs, now(), AbortController} */
	function makeIdentifier(opts) {
		var cache = {}, cur = null, AC = opts.AbortController || (typeof AbortController !== 'undefined' ? AbortController : null);
		var tMs = opts.timeoutMs || 8000, cMs = opts.cacheMs === undefined ? 120000 : opts.cacheMs, now = opts.now || Date.now;
		return {
			identify: function (lat, lon, z, px) {
				if (cur) { cur.abort(); cur = null; }
				var key = cacheKey(lat, lon, z), hit = cache[key];
				if (hit && now() - hit.t < cMs) return Promise.resolve(hit.v);
				var t = toleranceDeg(lat, z, px || 20), q = { lat: round(lat, 5), lon: round(lon, 5), z: Math.round(z), dLat: t.dLat, dLon: t.dLon, env: envelope(round(lat, 5), round(lon, 5), t) };
				var ctl = AC ? new AC() : { signal: undefined, abort: function () {} };
				cur = ctl;
				return fetchJSON(opts.fetch, opts.url(q), tMs, ctl).then(function (v) {
					if (cur === ctl) cur = null;
					if (v && v.ok !== false && !(v.errors && v.errors.length)) cache[key] = { t: now(), v: v };
					return v;
				}, function (e) { if (cur === ctl) cur = null; throw e; });
			},
			cancel: function () { if (cur) { cur.abort(); cur = null; } },
			_cache: cache
		};
	}


	/* ---- nav-aid labels (chart-style, e.g. G C "1" / Fl G 4s) ----
	   Abbreviations as on US charts (Chart No. 1); the S-57 codes come from
	   the catalogue above. Something not in these lists is left out, never
	   guessed. */
	var COL_AB = { '1': 'W', '2': 'B', '3': 'R', '4': 'G', '5': 'Bu', '6': 'Y', '7': 'Gy', '8': 'Br', '9': 'Am', '10': 'Vi', '11': 'Or', '12': 'Mag' };
	var LIT_AB = { '1': 'F', '2': 'Fl', '3': 'LFl', '4': 'Q', '5': 'VQ', '6': 'UQ', '7': 'Iso', '8': 'Oc', '9': 'IQ', '10': 'IVQ', '11': 'IUQ', '12': 'Mo', '13': 'F Fl', '19': 'Al Fl', '25': 'Q+LFl', '26': 'VQ+LFl', '28': 'Al' };
	function colAb(v) {
		if (blank(v)) return '';
		var out = [];
		String(v).split(',').forEach(function (p) { p = p.trim(); var a = COL_AB[String(+p)]; if (a && out[out.length - 1] !== a) out.push(a); });
		return out.join('');
	}
	/* C = can, N = nun (conical); text values come through as words */
	function shapeAb(v) {
		if (blank(v)) return '';
		var t = String(v).trim().toLowerCase();
		if (t === '2' || /^can/.test(t)) return 'C';
		if (t === '1' || /^conical|^nun/.test(t)) return 'N';
		if (t === '5' || /^spar/.test(t)) return 'S';
		return '';
	}
	/* the number/letter at the end of a NOAA aid name: "... Lighted Buoy 5", "... Buoy C", "... Daybeacon 2A" */
	function aidNo(n) {
		if (blank(n)) return '';
		var m = /\b(?:buoy|beacon|daybeacon|light|lighted buoy)\s+"?([0-9]{1,3}[A-Z]{0,3}|[A-Z]{1,3}[0-9]{0,2})"?\s*$/i.exec(String(n).trim());
		return m ? m[1].toUpperCase() : '';
	}
	function lightText(a) {
		var ch = LIT_AB[String(+a.lc)];
		if (!ch) return '';
		var g = blank(a.g) ? '' : String(a.g).trim();
		if (g === '()' || g === '(1)') g = '';
		var t = ch + g, c = colAb(a.c), p = num(a.p);
		if (c && c !== 'W') t += ' ' + c;          /* white is left out on US charts */
		if (p !== null) t += ' ' + (Math.round(p * 10) / 10) + 's';
		return t;
	}
	/* aids at one spot (a buoy and its light share a position) -> label lines */
	function aidLabel(list) {
		var mark = null, light = null;
		list.forEach(function (a) { if (a.k === 'light') { if (!light) light = a; } else if (!mark) mark = a; });
		var l1 = '', l2 = '';
		if (mark) {
			var c = colAb(mark.c), sh = light ? '' : shapeAb(mark.s), no = aidNo(mark.n);
			l1 = [c, sh, no ? '"' + no + '"' : ''].filter(Boolean).join(' ');
		} else if (light) {
			var no2 = aidNo(light.n);
			l1 = no2 ? '"' + no2 + '"' : '';
		}
		if (light) l2 = lightText(light);
		if (!l1 && l2) { l1 = l2; l2 = ''; }
		return { l1: l1, l2: l2 };
	}

	/* chart label for a bridge / overhead cable from oyc_enc_aids clr:
	   "Cl 35 ft" fixed; "Cl 10 ft closed / 135 open" opening spans;
	   "OH cable Cl 85 ft"; horizontal clearance as a second line "Hor 300 ft" */
	function clrLabel(c) {
		var ft = function (m) { return Math.round(m * M_FT); };
		var l1 = '', l2 = '';
		if (c.vc != null || c.vo != null) {
			l1 = 'Cl ' + (c.vc != null ? ft(c.vc) + ' ft closed' : '') + (c.vc != null && c.vo != null ? ' / ' : '') + (c.vo != null ? ft(c.vo) + (c.vc != null ? ' open' : ' ft open') : '');
		} else if (c.v != null) l1 = 'Cl ' + ft(c.v) + ' ft';
		if (c.k === 'overhead' && l1) l1 = (/pipe/i.test(c.l || '') ? 'OH pipe ' : 'OH cable ') + l1;
		if (c.h != null) { if (l1) l2 = 'Hor ' + ft(c.h) + ' ft'; else l1 = 'Hor Cl ' + ft(c.h) + ' ft'; }
		if (l1) l2 = (l2 ? l2 + ' \u00b7 ' : '') + (c.cp ? 'Coast Pilot' : 'chart');
		return { l1: l1, l2: l2, cp: !!c.cp };
	}

	return {
		clrLabel: clrLabel,
		DEC: DEC, CLS: CLS, KINDS: KINDS, regLinks: regLinks, M_FT: M_FT, UNKNOWN: UNKNOWN, EMPTY: EMPTY,
		num: num, decode: decode, depthInfo: depthInfo, depthRange: depthRange,
		sorDate: sorDate, sorInd: sorInd, distM: distM, distToGeom: distToGeom,
		fmtDist: fmtDist, fmtLatLon: fmtLatLon, toleranceDeg: toleranceDeg,
		envelope: envelope, arcPoint: arcPoint, cacheKey: cacheKey,
		describe: describe, sortItems: sortItems, summarize: summarize,
		fetchJSON: fetchJSON, makeIdentifier: makeIdentifier,
		aidLabel: aidLabel, aidNo: aidNo, lightText: lightText
	};
});
