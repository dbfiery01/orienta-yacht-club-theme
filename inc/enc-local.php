<?php
/**
 * The chart's own copy of NOAA chart objects, for tap-to-identify and the
 * buoy labels (Brad, 2026-12-31: "I thought the site stored this data locally
 * and only made one call per day"). NOAA's servers refused our site that
 * morning, and every tap had been a live NOAA lookup.
 *
 * Data: built from NOAA's official ENC chart files (CT, NY, RI) by
 * tools/build-enc-objects.py, weekly, by the GitHub Action
 * .github/workflows/enc-objects.yml, which publishes enc-objects.zip on the
 * repository's enc-data branch. This file downloads that zip once a week
 * into uploads/oyc-enc-obj/current/ (t/{x}_{y}.json per zoom-13 tile +
 * meta.json) and answers taps from it. Outside its area, or before the first
 * download, Identify falls back to NOAA ENC Direct (inc/enc-identify.php).
 *
 * Check / load: admin-ajax.php?action=oyc_enc_local&status=1 (&run=1 queues
 * a download now).
 *
 * @package OrientYachtClub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_ENC_LOCAL_URL', 'https://raw.githubusercontent.com/dbfiery01/orienta-yacht-club-theme/enc-data/enc-objects.zip' );
define( 'OYC_ENC_LOCAL_Z', 13 );

function oyc_enc_local_dir() {
	return trailingslashit( wp_upload_dir()['basedir'] ) . 'oyc-enc-obj';
}

/* meta.json of the copy in use, or null */
function oyc_enc_local_meta() {
	static $m = false;
	if ( false === $m ) {
		$f = oyc_enc_local_dir() . '/current/meta.json';
		$m = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		if ( ! is_array( $m ) || empty( $m['box'] ) ) {
			$m = null;
		}
	}
	return $m;
}

function oyc_enc_local_tile_xy( $lat, $lon, $z = OYC_ENC_LOCAL_Z ) {
	$n  = pow( 2, $z );
	$la = deg2rad( $lat );
	return array( (int) floor( ( $lon + 180 ) / 360 * $n ), (int) floor( ( 1 - log( tan( $la ) + 1 / cos( $la ) ) / M_PI ) / 2 * $n ) );
}

function oyc_enc_local_tile( $x, $y ) {
	static $cache = array();
	$k = $x . '_' . $y;
	if ( ! array_key_exists( $k, $cache ) ) {
		$f           = oyc_enc_local_dir() . '/current/t/' . (int) $x . '_' . (int) $y . '.json';
		$j           = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		$cache[ $k ] = is_array( $j ) ? $j : array( 'cov' => array(), 'f' => array() );
	}
	return $cache[ $k ];
}

/* point in rings, even-odd over all rings (holes included); pairs are [lat, lon] */
function oyc_enc_local_in_rings( $lat, $lon, $rings ) {
	$in = false;
	foreach ( (array) $rings as $r ) {
		$n = count( $r );
		for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
			$yi = $r[ $i ][0];
			$xi = $r[ $i ][1];
			$yj = $r[ $j ][0];
			$xj = $r[ $j ][1];
			if ( ( $yi > $lat ) !== ( $yj > $lat ) && $lon < ( $xj - $xi ) * ( $lat - $yi ) / ( ( $yj - $yi ) ?: 1e-12 ) + $xi ) {
				$in = ! $in;
			}
		}
	}
	return $in;
}

/* does segment a-b ([lat,lon]) touch the box s,w,n,e? (Liang-Barsky clip) */
function oyc_enc_local_seg_box( $a, $b, $s, $w, $n, $e ) {
	$t0 = 0.0;
	$t1 = 1.0;
	$dx = $b[1] - $a[1];
	$dy = $b[0] - $a[0];
	foreach ( array( array( -$dx, $a[1] - $w ), array( $dx, $e - $a[1] ), array( -$dy, $a[0] - $s ), array( $dy, $n - $a[0] ) ) as $pq ) {
		list( $p, $q ) = $pq;
		if ( 0.0 == $p ) { // phpcs:ignore WordPress.PHP.StrictComparisons
			if ( $q < 0 ) {
				return false;
			}
			continue;
		}
		$t = $q / $p;
		if ( $p < 0 ) {
			if ( $t > $t1 ) {
				return false;
			}
			$t0 = max( $t0, $t );
		} else {
			if ( $t < $t0 ) {
				return false;
			}
			$t1 = min( $t1, $t );
		}
	}
	return true;
}

function oyc_enc_local_hit( $g, $lat, $lon, $s, $w, $n, $e ) {
	if ( 'point' === $g['type'] ) {
		return $g['lat'] >= $s && $g['lat'] <= $n && $g['lon'] >= $w && $g['lon'] <= $e;
	}
	$lines = 'area' === $g['type'] ? $g['rings'] : $g['paths'];
	if ( 'area' === $g['type'] && oyc_enc_local_in_rings( $lat, $lon, $lines ) ) {
		return true;
	}
	foreach ( (array) $lines as $l ) {
		for ( $i = 1, $c = count( $l ); $i < $c; $i++ ) {
			if ( oyc_enc_local_seg_box( $l[ $i - 1 ], $l[ $i ], $s, $w, $n, $e ) ) {
				return true;
			}
		}
	}
	return false;
}

function oyc_enc_local_svc( $band ) {
	return $band >= 5 ? 'enc_harbour' : ( 4 === $band ? 'enc_approach' : 'enc_coastal' );
}

/* The bands whose charts cover a spot, largest scale first. */
function oyc_enc_local_bands( $t, $lat, $lon ) {
	$b = array();
	foreach ( (array) $t['cov'] as $band => $rings ) {
		if ( oyc_enc_local_in_rings( $lat, $lon, $rings ) ) {
			$b[] = (int) $band;
		}
	}
	rsort( $b );
	return $b;
}

/**
 * Identify from the local copy. Returns null when it can't answer this spot
 * (no copy yet, outside its area, no chart covers it), else
 * array( svc, features, band, built ) in oyc_enc_id_service's feature shape.
 */
function oyc_enc_local_identify( $lat, $lon, $dlat, $dlon ) {
	$m = oyc_enc_local_meta();
	if ( ! $m ) {
		return null;
	}
	list( $bs, $bw, $bn, $be ) = $m['box'];
	if ( $lat < $bs || $lat > $bn || $lon < $bw || $lon > $be ) {
		return null;
	}
	list( $x, $y ) = oyc_enc_local_tile_xy( $lat, $lon, isset( $m['z'] ) ? (int) $m['z'] : OYC_ENC_LOCAL_Z );
	$t     = oyc_enc_local_tile( $x, $y );
	$bands = oyc_enc_local_bands( $t, $lat, $lon );
	if ( ! $bands ) {
		return null;
	}
	/* the tile file holds a 15% margin around the tile; keep the search box inside it */
	$dlat = min( $dlat, 0.004 );
	$dlon = min( $dlon, 0.005 );
	$s    = $lat - $dlat;
	$n    = $lat + $dlat;
	$w    = $lon - $dlon;
	$e    = $lon + $dlon;
	foreach ( $bands as $band ) {
		$out  = array();
		$seen = array();
		$snd  = array();
		foreach ( $t['f'] as $f ) {
			if ( (int) $f['b'] !== $band || $f['bb'][0] > $n || $f['bb'][2] < $s || $f['bb'][1] > $e || $f['bb'][3] < $w ) {
				continue;
			}
			if ( ! oyc_enc_local_hit( $f['g'], $lat, $lon, $s, $w, $n, $e ) ) {
				continue;
			}
			$a = $f['a'];
			if ( 'point' !== $f['g']['type'] ) {   /* the same area from two neighbouring cells */
				$sig = $f['n'] . '|' . ( isset( $a['OBJNAM'] ) ? $a['OBJNAM'] : '' ) . '|' . ( isset( $a['INFORM'] ) ? $a['INFORM'] : '' ) . '|' . ( isset( $a['DRVAL1'] ) ? $a['DRVAL1'] . '/' . ( isset( $a['DRVAL2'] ) ? $a['DRVAL2'] : '' ) : '' ) . '|' . ( isset( $a['RESTRN'] ) ? $a['RESTRN'] : '' );
				if ( isset( $seen[ $sig ] ) ) {
					continue;
				}
				$seen[ $sig ] = 1;
			}
			$feat = array(
				'kind'       => $f['k'],
				'svc'        => oyc_enc_local_svc( $band ),
				'layer_id'   => 0,
				'layer_name' => $f['n'],
				'attrs'      => $a,
				'geom'       => $f['g'],
			);
			if ( 'sounding' === $f['k'] ) {
				$snd[] = $feat;
			} else {
				$out[] = $feat;
			}
		}
		if ( count( $snd ) > 6 ) {   /* the 6 nearest soundings are plenty */
			$c = cos( deg2rad( $lat ) );
			usort( $snd, function ( $a, $b ) use ( $lat, $lon, $c ) {
				return ( pow( $a['geom']['lat'] - $lat, 2 ) + pow( ( $a['geom']['lon'] - $lon ) * $c, 2 ) ) <=> ( pow( $b['geom']['lat'] - $lat, 2 ) + pow( ( $b['geom']['lon'] - $lon ) * $c, 2 ) );
			} );
			$snd = array_slice( $snd, 0, 6 );
		}
		$out = array_merge( $out, $snd );
		if ( $out ) {
			return array( 'svc' => oyc_enc_local_svc( $band ), 'band' => $band, 'features' => $out, 'built' => isset( $m['built'] ) ? $m['built'] : '' );
		}
	}
	return array( 'svc' => oyc_enc_local_svc( $bands[0] ), 'band' => $bands[0], 'features' => array(), 'built' => isset( $m['built'] ) ? $m['built'] : '' );
}

/**
 * Buoys, beacons and lights in one zoom-12 tile from the local copy, in the
 * oyc_enc_aids answer shape; harbour charts first, then approach charts for
 * aids the harbour charts don't have. Null when the copy doesn't cover it.
 */
function oyc_enc_local_aids( $x12, $y12 ) {
	$m = oyc_enc_local_meta();
	if ( ! $m || ( isset( $m['z'] ) ? (int) $m['z'] : OYC_ENC_LOCAL_Z ) !== 13 ) {
		return null;
	}
	$n  = 4096;
	$la = function ( $t ) use ( $n ) {
		return rad2deg( atan( sinh( M_PI * ( 1 - 2 * $t / $n ) ) ) );
	};
	$w  = $x12 / $n * 360 - 180;
	$e  = ( $x12 + 1 ) / $n * 360 - 180;
	$no = $la( $y12 );
	$so = $la( $y12 + 1 );
	list( $bs, $bw, $bn, $be ) = $m['box'];
	if ( $so < $bs || $no > $bn || $w < $bw || $e > $be ) {
		return null;
	}
	$pick = array();
	for ( $dx = 0; $dx < 2; $dx++ ) {
		for ( $dy = 0; $dy < 2; $dy++ ) {
			$t = oyc_enc_local_tile( 2 * $x12 + $dx, 2 * $y12 + $dy );
			foreach ( $t['f'] as $f ) {
				if ( ! in_array( $f['k'], array( 'buoy', 'beacon', 'light' ), true ) || 'point' !== $f['g']['type'] || $f['b'] < 4 ) {
					continue;
				}
				$g = $f['g'];
				if ( $g['lat'] < $so || $g['lat'] >= $no || $g['lon'] < $w || $g['lon'] >= $e ) {
					continue;   /* margin copies belong to the neighbouring tile */
				}
				$pick[] = $f;
			}
		}
	}
	usort( $pick, function ( $a, $b ) {
		return $b['b'] <=> $a['b'];
	} );
	$aids = array();
	foreach ( $pick as $f ) {
		$lat = $f['g']['lat'];
		$lon = $f['g']['lon'];
		$dup = false;
		foreach ( $aids as $h ) {
			if ( $h['k'] === $f['k'] && abs( $h['lat'] - $lat ) < 0.00025 && abs( $h['lon'] - $lon ) < 0.00033 ) {
				$dup = true;
				break;
			}
		}
		if ( $dup ) {
			continue;
		}
		$a      = $f['a'];
		$g      = function ( $k ) use ( $a ) {
			return isset( $a[ $k ] ) && '' !== trim( (string) $a[ $k ] ) ? trim( (string) $a[ $k ] ) : null;
		};
		$aids[] = array_filter( array(
			'k'   => $f['k'],
			'lat' => $lat,
			'lon' => $lon,
			'n'   => $g( 'OBJNAM' ),
			'c'   => $g( 'COLOUR' ),
			's'   => $g( 'BOYSHP' ) ? $g( 'BOYSHP' ) : $g( 'BCNSHP' ),
			'lc'  => $g( 'LITCHR' ),
			'g'   => $g( 'SIGGRP' ),
			'p'   => $g( 'SIGPER' ),
		), function ( $v ) {
			return null !== $v;
		} );
	}
	return $aids;
}


/* Bridge spans and overhead cables/pipelines as drawn shapes (Brad 2027-01-02:
   the NOAA chart over the street map washes the bridges out, so draw them
   ourselves above it). From the 4 z13 tiles under z12 tile x,y, the
   largest-scale band present in each tile, duplicates (a feature kept in
   several tiles) dropped. {k: 'b'|'o', t: 'a'|'l', c: rings or paths}. */
function oyc_enc_local_bridge_geo( $x12, $y12 ) {
	$m = oyc_enc_local_meta();
	if ( ! $m || ( isset( $m['z'] ) ? (int) $m['z'] : OYC_ENC_LOCAL_Z ) !== 13 ) {
		return array();
	}
	$out  = array();
	$seen = array();
	for ( $dx = 0; $dx < 2; $dx++ ) {
		for ( $dy = 0; $dy < 2; $dy++ ) {
			$t = oyc_enc_local_tile( 2 * $x12 + $dx, 2 * $y12 + $dy );
			if ( empty( $t['f'] ) ) {
				continue;
			}
			$fs  = array();
			$top = -1;
			foreach ( $t['f'] as $f ) {
				if ( in_array( $f['k'], array( 'bridge', 'overhead' ), true ) && ! empty( $f['g']['type'] ) ) {
					$fs[] = $f;
					$top  = max( $top, (int) $f['b'] );
				}
			}
			foreach ( $fs as $f ) {
				if ( (int) $f['b'] !== $top ) {
					continue;
				}
				$area = 'area' === $f['g']['type'];
				$c    = $area ? ( isset( $f['g']['rings'] ) ? $f['g']['rings'] : array() ) : ( isset( $f['g']['paths'] ) ? $f['g']['paths'] : array() );
				if ( ! $c ) {
					continue;
				}
				$h = md5( $f['k'] . wp_json_encode( $c ) );
				if ( isset( $seen[ $h ] ) ) {
					continue;
				}
				$seen[ $h ] = 1;
				$out[]      = array( 'k' => 'bridge' === $f['k'] ? 'b' : 'o', 't' => $area ? 'a' : 'l', 'c' => $c );
				if ( count( $out ) >= 400 ) {
					return $out;
				}
			}
		}
	}
	return $out;
}

/**
 * Bridges, overhead cables and overhead pipes with a charted clearance in one
 * zoom-12 tile from the local copy (Brad 2027-01-02: "bridges don't have
 * their height or span above the water" — AquaMaps-style labels).
 * Highest-scale chart first; a span the harbour chart has is not repeated
 * from the approach chart. Heights are metres as NOAA gives them (the client
 * shows feet). Each entry: {k:bridge|overhead, lat, lon (label point of the
 * whole object), n:OBJNAM, cat:CATBRG|CATCBL|CATPIP, v:VERCLR, vc:VERCCL,
 * vo:VERCOP, h:HORCLR, l:layer name, cp: Coast Pilot volume when the
 * figures are the Coast Pilot's (a._CP, converted to metres)}. Null when the
 * copy doesn't cover it.
 */
function oyc_enc_local_clearances( $x12, $y12 ) {
	$m = oyc_enc_local_meta();
	if ( ! $m || ( isset( $m['z'] ) ? (int) $m['z'] : OYC_ENC_LOCAL_Z ) !== 13 ) {
		return null;
	}
	$n  = 4096;
	$la = function ( $t ) use ( $n ) {
		return rad2deg( atan( sinh( M_PI * ( 1 - 2 * $t / $n ) ) ) );
	};
	$w  = $x12 / $n * 360 - 180;
	$e  = ( $x12 + 1 ) / $n * 360 - 180;
	$no = $la( $y12 );
	$so = $la( $y12 + 1 );
	list( $bs, $bw, $bn, $be ) = $m['box'];
	if ( $so < $bs || $no > $bn || $w < $bw || $e > $be ) {
		return null;
	}
	$pick = array();
	for ( $dx = 0; $dx < 2; $dx++ ) {
		for ( $dy = 0; $dy < 2; $dy++ ) {
			$t = oyc_enc_local_tile( 2 * $x12 + $dx, 2 * $y12 + $dy );
			foreach ( $t['f'] as $f ) {
				if ( ! in_array( $f['k'], array( 'bridge', 'overhead' ), true ) || empty( $f['a']['_LP'] ) ) {
					continue;
				}
				list( $lat, $lon ) = $f['a']['_LP'];
				if ( $lat < $so || $lat >= $no || $lon < $w || $lon >= $e ) {
					continue;   /* labelled by the tile that holds its label point */
				}
				$pick[] = $f;
			}
		}
	}
	usort( $pick, function ( $a, $b ) {
		return $b['b'] <=> $a['b'];
	} );
	$num = function ( $a, $k ) {
		return isset( $a[ $k ] ) && is_numeric( $a[ $k ] ) ? round( (float) $a[ $k ], 2 ) : null;
	};
	$out  = array();
	$seen = array();
	/* Coast Pilot figures first (Brad 2027-01-02: they replace the chart's;
	   matched to the span at build time, a._CP, in feet), then chart-only spans */
	usort( $pick, function ( $a, $b ) {
		return ( empty( $b['a']['_CP'] ) ? 0 : 1 ) <=> ( empty( $a['a']['_CP'] ) ? 0 : 1 ) ?: $b['b'] <=> $a['b'];
	} );
	$ft = 3.28084;
	/* a chart-only span within ~150 m of a Coast Pilot one, with the same height
	   to within a metre, is the same span (chart 42.6 m vs Coast Pilot 140 ft) */
	$same = function ( $p, $v, $c, $o ) {
		foreach ( array( 'v' => $v, 'vc' => $c, 'vo' => $o ) as $k => $x ) {
			if ( null !== $x && isset( $p[ $k ] ) && abs( $p[ $k ] - $x ) <= 1 ) {
				return true;
			}
		}
		return false;
	};
	foreach ( $pick as $f ) {
		$a  = $f['a'];
		$cp = ! empty( $a['_CP'] ) && is_array( $a['_CP'] ) ? $a['_CP'] : null;
		if ( $cp ) {   /* to metres, like the chart's, so the client treats both alike */
			$m = function ( $k ) use ( $cp, $ft ) {
				return isset( $cp[ $k ] ) && is_numeric( $cp[ $k ] ) ? round( (float) $cp[ $k ] / $ft, 3 ) : null;
			};
			$v = $m( 'v' );
			$c = $m( 'vd' );
			$o = $m( 'vu' );
			$h = $m( 'hz' );
		} else {
			$v = $num( $a, 'VERCLR' );
			$c = $num( $a, 'VERCCL' );
			$o = $num( $a, 'VERCOP' );
			$h = $num( $a, 'HORCLR' );
		}
		if ( null === $v && null === $c && null === $o && null === $h ) {
			continue;   /* a span over land, or no clearance charted: nothing to label */
		}
		list( $lat, $lon ) = $a['_LP'];
		$sig = $f['k'] . '|' . $v . '|' . $c . '|' . $o . '|' . $h;
		$dup = false;
		foreach ( $out as $i => $p ) {   /* the same span from a smaller-scale chart, or twice in one tile's margins; a chart-only copy of a Coast Pilot span */
			$near = abs( $p['lat'] - $lat ) < 0.0015 && abs( $p['lon'] - $lon ) < 0.002;
			if ( $near && ( $seen[ $i ] === $sig || ( ! $cp && ! empty( $p['cp'] ) && $p['k'] === $f['k'] && ( ( abs( $p['lat'] - $lat ) < 0.0009 && abs( $p['lon'] - $lon ) < 0.0012 ) || $same( $p, $v, $c, $o ) ) ) ) ) {
				$dup = true;
				break;
			}
		}
		if ( $dup ) {
			continue;
		}
		$cat    = isset( $a['CATBRG'] ) ? $a['CATBRG'] : ( isset( $a['CATCBL'] ) ? $a['CATCBL'] : ( isset( $a['CATPIP'] ) ? $a['CATPIP'] : null ) );
		$seen[] = $sig;
		$out[]  = array_filter( array(
			'k'   => $f['k'],
			'lat' => $lat,
			'lon' => $lon,
			'n'   => $cp && ! empty( $cp['name'] ) ? (string) $cp['name'] : ( isset( $a['OBJNAM'] ) && '' !== trim( (string) $a['OBJNAM'] ) ? trim( (string) $a['OBJNAM'] ) : null ),
			'cat' => null !== $cat && '' !== trim( (string) $cat ) ? trim( (string) $cat ) : null,
			'v'   => $v,
			'vc'  => $c,
			'vo'  => $o,
			'h'   => $h,
			'l'   => $f['n'],
			'cp'  => $cp ? ( isset( $cp['vol'] ) ? (int) $cp['vol'] : 1 ) : null,
		), function ( $x ) {
			return null !== $x;
		} );
	}
	return $out;
}

/* ── weekly download ── */
add_action( 'oyc_enc_local_refresh', 'oyc_enc_local_refresh' );
function oyc_enc_local_refresh() {
	if ( get_transient( 'oyc_enc_local_run' ) ) {
		return;
	}
	set_transient( 'oyc_enc_local_run', 1, 25 * MINUTE_IN_SECONDS );
	@set_time_limit( 1500 ); // phpcs:ignore
	$dir = oyc_enc_local_dir();
	wp_mkdir_p( $dir );
	$zip = $dir . '/dl.zip';
	$r   = wp_remote_get( OYC_ENC_LOCAL_URL, array( 'timeout' => 300, 'stream' => true, 'filename' => $zip ) );
	$msg = '';
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! file_exists( $zip ) || filesize( $zip ) < 100000 || 'PK' !== file_get_contents( $zip, false, null, 0, 2 ) ) {
		$msg = 'download failed: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r ) );
	} else {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		$new = $dir . '/new';
		oyc_enc_local_rmdir( $new );
		$u = unzip_file( $zip, $new );
		$m = file_exists( $new . '/meta.json' ) ? json_decode( (string) file_get_contents( $new . '/meta.json' ), true ) : null;
		/* the copy can come in several zips (GitHub's 100 MB file limit); meta.json in the first lists them */
		if ( ! is_wp_error( $u ) && is_array( $m ) && ! empty( $m['parts'] ) && is_array( $m['parts'] ) ) {
			$base = dirname( OYC_ENC_LOCAL_URL ) . '/';
			foreach ( array_slice( $m['parts'], 1 ) as $part ) {
				if ( ! preg_match( '/^enc-objects-\d+\.zip$/', (string) $part ) ) {
					continue;
				}
				@unlink( $zip ); // phpcs:ignore
				$r = wp_remote_get( $base . $part, array( 'timeout' => 300, 'stream' => true, 'filename' => $zip ) );
				if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! file_exists( $zip ) || 'PK' !== file_get_contents( $zip, false, null, 0, 2 ) ) {
					$u = new WP_Error( 'part', 'download of ' . $part . ' failed: ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r ) ) );
					break;
				}
				$u = unzip_file( $zip, $new );
				if ( is_wp_error( $u ) ) {
					break;
				}
			}
		}
		if ( is_wp_error( $u ) ) {
			$msg = 'unzip failed: ' . $u->get_error_message();
		} elseif ( ! is_array( $m ) || empty( $m['box'] ) || empty( $m['tiles'] ) || count( glob( $new . '/t/*.json' ) ) < 0.9 * (int) $m['tiles'] ) {
			$msg = 'bad data: meta.json or tiles missing';
		} else {
			oyc_enc_local_rmdir( $dir . '/old' );
			if ( is_dir( $dir . '/current' ) ) {
				rename( $dir . '/current', $dir . '/old' );
			}
			rename( $new, $dir . '/current' );
			oyc_enc_local_rmdir( $dir . '/old' );
			$msg = 'ok: built ' . $m['built'] . ', ' . $m['tiles'] . ' tiles, ' . count( $m['cells'] ) . ' chart cells';
			/* answers cached from the old copy or from NOAA live are now stale */
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_oyc\\_enc\\_id\\_%' OR option_name LIKE '\\_transient\\_timeout\\_oyc\\_enc\\_id\\_%' OR option_name LIKE '\\_transient\\_oyc\\_enc\\_aids\\_%' OR option_name LIKE '\\_transient\\_timeout\\_oyc\\_enc\\_aids\\_%'" ); // phpcs:ignore WordPress.DB
		}
		oyc_enc_local_rmdir( $new );
	}
	@unlink( $zip ); // phpcs:ignore
	update_option( 'oyc_enc_local_status', array( 't' => time(), 'msg' => $msg ), false );
	delete_transient( 'oyc_enc_local_run' );
}

function oyc_enc_local_rmdir( $d ) {
	if ( ! is_dir( $d ) || 0 !== strpos( realpath( $d ), realpath( oyc_enc_local_dir() ) ) ) {
		return;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $d, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $d );
}

/* Saturdays 09:00 UTC (the GitHub build runs Fridays) and right away when there is no copy */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'oyc_enc_local_refresh' ) ) {
		$next = strtotime( 'next saturday 09:00 UTC' );
		wp_schedule_event( $next ? $next : time() + DAY_IN_SECONDS, 'weekly', 'oyc_enc_local_refresh' );
	}
	if ( ! oyc_enc_local_meta() && ! get_transient( 'oyc_enc_local_try' ) && ! wp_next_scheduled( 'oyc_enc_local_refresh_now' ) ) {
		set_transient( 'oyc_enc_local_try', 1, HOUR_IN_SECONDS );
		wp_schedule_single_event( time() + 30, 'oyc_enc_local_refresh_now' );
	}
} );
add_action( 'oyc_enc_local_refresh_now', 'oyc_enc_local_refresh' );

add_action( 'wp_ajax_oyc_enc_local', 'oyc_enc_local_ajax' );
add_action( 'wp_ajax_nopriv_oyc_enc_local', 'oyc_enc_local_ajax' );
function oyc_enc_local_ajax() {
	header( 'X-Robots-Tag: noindex' );
	header( 'Cache-Control: no-store' );
	if ( ! empty( $_GET['run'] ) && ! get_transient( 'oyc_enc_local_run' ) && ! get_transient( 'oyc_enc_local_manual' ) ) {   // phpcs:ignore WordPress.Security.NonceVerification
		set_transient( 'oyc_enc_local_manual', 1, 10 * MINUTE_IN_SECONDS );
		wp_schedule_single_event( time(), 'oyc_enc_local_refresh_now' );
		spawn_cron();
	}
	$m = oyc_enc_local_meta();
	wp_send_json( array(
		'ready'   => (bool) $m,
		'built'   => $m ? $m['built'] : null,
		'tiles'   => $m ? $m['tiles'] : 0,
		'cells'   => $m ? count( $m['cells'] ) : 0,
		'box'     => $m ? $m['box'] : null,
		'running' => (bool) get_transient( 'oyc_enc_local_run' ),
		'last'    => get_option( 'oyc_enc_local_status', null ),
		'next'    => wp_next_scheduled( 'oyc_enc_local_refresh' ),
	) );
}
