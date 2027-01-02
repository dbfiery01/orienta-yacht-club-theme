<?php
/**
 * Tap-to-identify charted objects (Brad, 2026-12-31).
 *
 * admin-ajax oyc_enc_id: the chart objects NOAA's ENC data has near one point
 * (rocks, wrecks, obstructions, lateral buoys and beacons, lights, soundings,
 * depth areas), for the chart's Identify button (inc/wind-map.php, with the
 * formatting in assets/js/enc-identify.js).
 *
 * Source: NOAA ENC Direct, https://encdirect.noaa.gov/arcgis/rest/services/
 * encdirect/enc_{harbour,approach,coastal}/MapServer (public, no key, WGS84).
 * Asked from our server, not the browser: one fixed host (OYC_ENC_ID_HOST) and
 * three fixed services, never a URL from the request; answers cached briefly.
 *
 * Layer ids are looked up by name from MapServer?f=pjson (cached a day); the
 * ids Brad gave for enc_harbour are only the fallback. Every layer is queried
 * at once with an envelope around the tap (the browser sends the half-size in
 * degrees: 20 screen px at its zoom). Harbour charts first; where they have no
 * depth area at the tap (no harbour-scale coverage there) and nothing else,
 * enc_approach, then enc_coastal, each with its own layer ids.
 *
 * Request : lat, lon (inside OYC_ENC_AREA), z (zoom), dlat, dlon (half-size, deg)
 * Answer  : {ok, svc, tried[], features[{kind, svc, layer_id, layer_name,
 *            attrs{...raw NOAA attributes...}, geom}], errors[{svc,kind,msg}],
 *            more, query{lat,lon,z,dlat,dlon,envelope}}
 *            geom: {type:point,lat,lon} | {type:line,paths} | {type:area,rings}
 *            with [lat,lon] pairs. Attributes are passed on exactly as NOAA
 *            sends them (null stays null).
 * Not for navigation.
 */

defined( 'ABSPATH' ) || exit;

define( 'OYC_ENC_ID_HOST', 'encdirect.noaa.gov' );
define( 'OYC_ENC_ID_TTL', 10 * MINUTE_IN_SECONDS );   // cache of one answer
define( 'OYC_ENC_ID_RATE', 40 );                     // NOAA lookups per visitor per minute

function oyc_enc_id_services() {
	return array( 'enc_harbour', 'enc_approach', 'enc_coastal' );
}

/* kind => layer name (without the "Harbor." / "Approach." prefix), geometry, fallback id (harbour only) */
function oyc_enc_id_layers_wanted() {
	return array(
		'rock_p'     => array( 'kind' => 'rock', 'name' => 'Underwater_Awash_Rock_point', 'fb' => 34 ),
		'wreck_p'    => array( 'kind' => 'wreck', 'name' => 'Wreck_point', 'fb' => 36 ),
		'wreck_a'    => array( 'kind' => 'wreck', 'name' => 'Wreck_area', 'fb' => 158 ),
		'obstr_p'    => array( 'kind' => 'obstr', 'name' => 'Obstruction_point', 'fb' => 33 ),
		'obstr_l'    => array( 'kind' => 'obstr', 'name' => 'Obstruction_line', 'fb' => 99 ),
		'obstr_a'    => array( 'kind' => 'obstr', 'name' => 'Obstruction_area', 'fb' => 156 ),
		'buoy_p'     => array( 'kind' => 'buoy', 'name' => 'Buoy_Lateral_point', 'fb' => 6 ),
		'beacon_p'   => array( 'kind' => 'beacon', 'name' => 'Beacon_Lateral_point', 'fb' => 1 ),
		'light_p'    => array( 'kind' => 'light', 'name' => 'Light_point', 'fb' => 11 ),
		'sounding_p' => array( 'kind' => 'sounding', 'name' => 'Sounding_point', 'fb' => 76 ),
		'depth_a'    => array( 'kind' => 'depth', 'name' => 'Depth_Area_area', 'fb' => 227 ),
	);
}

/* Charted areas and lines with notes (Brad 2026-12-31: "explain all these
   areas"): caution, restricted, cable, pipeline, anchorage, dumping and other
   regulated areas, plus submarine cables/pipelines and navigation lines.
   ENC Direct names these layers inconsistently ("Caution_Area",
   "Wreck_area", "..._line"), so they are picked by pattern from the layer list. */
function oyc_enc_id_area_rx() {
	return '/^(caution_area|restricted_area|cable_area|pipeline_area|anchorage_area|anchor_berth|dumping_ground|fairway|precautionary_area|military_practice_area|cable_submarine|pipeline_submarine_on_land|navigation_line|recommended_track|recommended_route_centerline|traffic_separation\w*|traffice_separation\w*|two_way_route\w*|deep_water_route\w*|inshore_traffic_zone|administration_area\w*|contiguous_zone|territorial_sea_area|fishery_zone|fishing_ground|marine_farm_culture|dredged_area|spoil_ground|new_object|unknown_object)(_area|_line|_point)?$/';
}

/* A URL on the one allowed host, for one of the allowed services. */
function oyc_enc_id_url( $svc, $path, $args ) {
	if ( ! in_array( $svc, oyc_enc_id_services(), true ) ) {
		return '';
	}
	$url = add_query_arg( $args, 'https://' . OYC_ENC_ID_HOST . '/arcgis/rest/services/encdirect/' . $svc . '/MapServer' . $path );
	return OYC_ENC_ID_HOST === wp_parse_url( $url, PHP_URL_HOST ) ? $url : '';
}

/* GET several URLs at once. Returns key => array(code, body) or WP_Error. */
function oyc_enc_id_multi( $urls, $timeout ) {
	/* v1.7.517: if NOAA refused a connection a moment ago, don't knock again
	   (Brad 2026-12-31: "Connection refused" from encdirect.noaa.gov) */
	$down = get_transient( 'oyc_noaa_down' );
	if ( $down ) {
		$out = array();
		foreach ( $urls as $k => $u ) {
			$out[ $k ] = new WP_Error( 'enc_id', 'NOAA\'s chart service refused our site a moment ago (' . $down . '); trying again in a few minutes' );
		}
		return $out;
	}
	$out = oyc_enc_id_multi_raw( $urls, $timeout );
	foreach ( $out as $r ) {
		if ( is_wp_error( $r ) && preg_match( '/connection refused|could not resolve|SSL connect/i', $r->get_error_message() ) ) {
			set_transient( 'oyc_noaa_down', 'connection refused', 10 * MINUTE_IN_SECONDS );
			break;
		}
	}
	return $out;
}
function oyc_enc_id_multi_raw( $urls, $timeout ) {
	$out = array();
	$cls = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( 'Requests' ) ? 'Requests' : '' );
	if ( $cls && count( $urls ) > 1 ) {
		$reqs = array();
		foreach ( $urls as $k => $u ) {
			$reqs[ $k ] = array( 'url' => $u, 'type' => 'GET', 'headers' => array( 'Accept' => 'application/json' ) );
		}
		try {
			$res = $cls::request_multiple( $reqs, array(
				'timeout'         => $timeout,
				'connect_timeout' => min( 4, $timeout ),
				'verify'          => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				'useragent'       => 'OYC-chart-identify (WordPress)',
			) );
			foreach ( $urls as $k => $u ) {
				$r = isset( $res[ $k ] ) ? $res[ $k ] : null;
				if ( is_object( $r ) && isset( $r->status_code ) && ! ( $r instanceof Exception ) ) {
					$out[ $k ] = array( (int) $r->status_code, (string) $r->body );
				} else {
					$out[ $k ] = new WP_Error( 'enc_id', is_object( $r ) && method_exists( $r, 'getMessage' ) ? $r->getMessage() : 'no answer' );
				}
			}
			return $out;
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			/* fall through to one at a time */
		}
	}
	$t0 = microtime( true );
	foreach ( $urls as $k => $u ) {
		$left = $timeout - ( microtime( true ) - $t0 );
		if ( $left < 1 ) {
			$out[ $k ] = new WP_Error( 'enc_id', 'out of time' );
			continue;
		}
		$r         = wp_remote_get( $u, array( 'timeout' => $left ) );
		$out[ $k ] = is_wp_error( $r ) ? $r : array( (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_body( $r ) );
	}
	return $out;
}

/* Layer list JSON of one service -> key => id (by name), or array() */
function oyc_enc_id_parse_layers( $body ) {
	$j      = json_decode( $body, true );
	$ids    = array();
	$byname = array();
	$geomof = array();
	foreach ( ( isset( $j['layers'] ) && is_array( $j['layers'] ) ? $j['layers'] : array() ) as $l ) {
		if ( isset( $l['id'], $l['name'] ) && empty( $l['subLayerIds'] ) ) {
			$n = strtolower( preg_replace( '/^[^.]*\./', '', (string) $l['name'] ) );   // "Harbor.Wreck_point" -> "wreck_point"
			$byname[ $n ] = (int) $l['id'];
			$geomof[ $n ] = isset( $l['geometryType'] ) ? (string) $l['geometryType'] : '';
		}
	}
	foreach ( $byname as $bn => $id ) {   /* charted areas: "ar:<name>" */
		if ( preg_match( oyc_enc_id_area_rx(), $bn ) ) {
			$ids[ 'ar:' . $bn ] = $id;
		}
	}
	foreach ( oyc_enc_id_layers_wanted() as $k => $w ) {
		$n = strtolower( $w['name'] );
		if ( isset( $byname[ $n ] ) ) {
			$ids[ $k ] = $byname[ $n ];
		} elseif ( 'depth_a' === $k ) {
			/* the depth-area polygon layer's exact name varies: any "depth area" layer
			   that isn't the line/point one (and is a polygon layer, where NOAA says) */
			foreach ( $byname as $bn => $id ) {
				if ( preg_match( '/depth_?area/', $bn ) && ! preg_match( '/(line|point|contour)/', $bn ) && ( '' === $geomof[ $bn ] || 'esriGeometryPolygon' === $geomof[ $bn ] ) ) {
					$ids[ $k ] = $id;
				}
			}
		}
	}
	return $ids;
}

/* Fetch one service's layer list and keep it (an option, so it never has to be
   fetched again inside a tap). Returns the stored array or WP_Error. */
function oyc_enc_id_fetch_layers( $svc, $timeout ) {
	$url = oyc_enc_id_url( $svc, '', array( 'f' => 'json' ) );
	$r   = oyc_enc_id_multi( array( 'x' => $url ), $timeout );
	$r   = $r['x'];
	if ( is_wp_error( $r ) || 200 !== $r[0] ) {
		return new WP_Error( 'enc_id', is_wp_error( $r ) ? $r->get_error_message() : 'no layer list (HTTP ' . $r[0] . ')' );
	}
	$ids = oyc_enc_id_parse_layers( $r[1] );
	if ( ! $ids ) {
		return new WP_Error( 'enc_id', 'layer list had no layers we use' );
	}
	$fb = array();
	if ( 'enc_harbour' === $svc ) {   /* a harbour layer not found by name: Brad's id for it */
		foreach ( oyc_enc_id_layers_wanted() as $k => $w ) {
			if ( ! isset( $ids[ $k ] ) ) {
				$ids[ $k ] = $w['fb'];
				$fb[]      = $k;
			}
		}
	}
	$got = array( 'ids' => $ids, 'src' => $fb ? 'name+fallback:' . implode( ',', $fb ) : 'name', 't' => time() );
	update_option( 'oyc_enc_id_ly3_' . $svc, $got, false );
	return $got;
}

/* background refresh (wp-cron), with a long timeout: NOAA's layer list can be slow */
add_action( 'oyc_enc_id_refresh_layers', function ( $svc ) {
	if ( in_array( $svc, oyc_enc_id_services(), true ) ) {
		oyc_enc_id_fetch_layers( $svc, 25 );
	}
} );
function oyc_enc_id_schedule_refresh( $svc ) {
	if ( ! wp_next_scheduled( 'oyc_enc_id_refresh_layers', array( $svc ) ) ) {
		wp_schedule_single_event( time() + 5, 'oyc_enc_id_refresh_layers', array( $svc ) );
	}
}

/* The layer ids of one service, looked up by name. array(ids => key=>id, src => name|fallback) or WP_Error.
   v1.7.512: kept as an option and refreshed in the background once a day, so a
   tap never waits for NOAA's (slow, large) layer list once it has been read. */
function oyc_enc_id_layer_ids( $svc, $timeout ) {
	$got = get_option( 'oyc_enc_id_ly3_' . $svc );
	if ( is_array( $got ) && ! empty( $got['ids'] ) ) {
		if ( time() - (int) $got['t'] > DAY_IN_SECONDS ) {
			oyc_enc_id_schedule_refresh( $svc );
		}
		return $got;
	}
	$got = get_transient( 'oyc_enc_id_lyfail_' . $svc ) ? null : oyc_enc_id_fetch_layers( $svc, $timeout );
	if ( is_array( $got ) ) {
		return $got;
	}
	set_transient( 'oyc_enc_id_lyfail_' . $svc, 1, 2 * MINUTE_IN_SECONDS );   // don't retry inline for a while
	oyc_enc_id_schedule_refresh( $svc );
	if ( 'enc_harbour' === $svc ) {
		$fb = array();
		foreach ( oyc_enc_id_layers_wanted() as $k => $w ) {
			$fb[ $k ] = $w['fb'];
		}
		return array( 'ids' => $fb, 'src' => 'fallback (layer list still loading: charted areas left out)' );
	}
	return is_wp_error( $got ) ? $got : new WP_Error( 'enc_id', 'layer list still loading' );
}

/* ArcGIS geometry ({x,y} | {paths} | {rings}, lon/lat) -> ours with [lat,lon] pairs */
function oyc_enc_id_geom( $g ) {
	if ( ! is_array( $g ) ) {
		return null;
	}
	if ( isset( $g['x'], $g['y'] ) ) {
		return array( 'type' => 'point', 'lat' => (float) $g['y'], 'lon' => (float) $g['x'] );
	}
	$flip = function ( $lines ) {
		$o = array();
		foreach ( (array) $lines as $l ) {
			$p = array();
			foreach ( (array) $l as $xy ) {
				if ( is_array( $xy ) && count( $xy ) >= 2 ) {
					$p[] = array( round( (float) $xy[1], 6 ), round( (float) $xy[0], 6 ) );
				}
			}
			$o[] = $p;
		}
		return $o;
	};
	if ( isset( $g['rings'] ) ) {
		return array( 'type' => 'area', 'rings' => $flip( $g['rings'] ) );
	}
	if ( isset( $g['paths'] ) ) {
		return array( 'type' => 'line', 'paths' => $flip( $g['paths'] ) );
	}
	return null;
}

/* Query one service. Returns array(features, errors, more, depth_ok, depth_n) */
function oyc_enc_id_service( $svc, $lat, $lon, $dlat, $dlon, $timeout ) {
	$out = array( 'features' => array(), 'errors' => array(), 'more' => false, 'depth_ok' => false, 'depth_n' => 0, 'src' => '', 'ok_n' => 0, 'layers' => array() );
	$ly  = oyc_enc_id_layer_ids( $svc, min( 4, $timeout ) );
	if ( is_wp_error( $ly ) ) {
		$out['errors'][] = array( 'svc' => $svc, 'kind' => 'layer list', 'msg' => $ly->get_error_message() );
		return $out;
	}
	$out['src']    = $ly['src'];
	$out['layers'] = $ly['ids'];
	$env    = implode( ',', array( round( $lon - $dlon, 7 ), round( $lat - $dlat, 7 ), round( $lon + $dlon, 7 ), round( $lat + $dlat, 7 ) ) );   // xmin,ymin,xmax,ymax = lon,lat
	$wanted = oyc_enc_id_layers_wanted();
	/* v1.7.517: ONE ArcGIS "identify" request across all layers of the service
	   (was one /query per layer: ~35 requests a tap once charted areas were added,
	   and NOAA started refusing our server). The map extent is the search box
	   drawn as a 41x41 px image with a 20 px tolerance, so it covers the same box. */
	$keyof = array();
	foreach ( $ly['ids'] as $k => $id ) {
		$keyof[ (int) $id ] = $k;
	}
	$url = oyc_enc_id_url( $svc, '/identify', array(
		'geometry'           => round( $lon, 7 ) . ',' . round( $lat, 7 ),
		'geometryType'       => 'esriGeometryPoint',
		'sr'                 => 4326,
		'layers'             => 'all:' . implode( ',', array_keys( $keyof ) ),
		'tolerance'          => 20,
		'mapExtent'          => $env,
		'imageDisplay'       => '41,41,96',
		'returnGeometry'     => 'true',
		'maxAllowableOffset' => max( 0.000005, $dlat / 10 ),
		'geometryPrecision'  => 6,
		'returnFieldName'    => 'true',
		'returnUnformattedValues' => 'true',
		'f'                  => 'json',
	) );
	$res = oyc_enc_id_multi( array( 'id' => $url ), $timeout );
	$r   = $res['id'];
	$j   = ( ! is_wp_error( $r ) && 200 === $r[0] ) ? json_decode( $r[1], true ) : null;
	if ( ! is_array( $j ) || isset( $j['error'] ) || ! isset( $j['results'] ) ) {
		$msg = is_wp_error( $r ) ? $r->get_error_message() : ( isset( $j['error']['message'] ) ? $j['error']['message'] : 'HTTP ' . $r[0] );
		foreach ( array_unique( array_map( function ( $k ) use ( $wanted ) { return 0 === strpos( $k, 'ar:' ) ? 'area' : $wanted[ $k ]['kind']; }, array_keys( $ly['ids'] ) ) ) as $kind ) {
			$out['errors'][] = array( 'svc' => $svc, 'kind' => $kind, 'msg' => (string) $msg );
		}
		return $out;
	}
	$out['ok_n'] = count( $ly['ids'] );
	if ( isset( $ly['ids']['depth_a'] ) ) {
		$out['depth_ok'] = true;
	}
	$bykey = array();
	foreach ( $j['results'] as $f ) {
		$lid = isset( $f['layerId'] ) ? (int) $f['layerId'] : -1;
		if ( ! isset( $keyof[ $lid ] ) ) {
			continue;
		}
		$bykey[ $keyof[ $lid ] ][] = $f;
	}
	foreach ( $bykey as $k => $list ) {
		$isar = 0 === strpos( $k, 'ar:' );
		$kind = $isar ? 'area' : $wanted[ $k ]['kind'];
		$fs   = array();
		foreach ( $list as $f ) {
			$a = isset( $f['attributes'] ) && is_array( $f['attributes'] ) ? $f['attributes'] : array();
			foreach ( $a as $ak => $av ) {   /* identify writes missing values as "Null" */
				if ( is_string( $av ) && 'null' === strtolower( trim( $av ) ) ) {
					$a[ $ak ] = null;
				}
			}
			$fs[] = array(
				'kind'       => $kind,
				'svc'        => $svc,
				'layer_id'   => (int) $ly['ids'][ $k ],
				'layer_name' => $isar ? substr( $k, 3 ) : $wanted[ $k ]['name'],
				'attrs'      => $a,
				'geom'       => oyc_enc_id_geom( isset( $f['geometry'] ) ? $f['geometry'] : null ),
			);
		}
		if ( 'sounding_p' === $k && count( $fs ) > 6 ) {   /* the 6 nearest soundings are plenty */
			usort( $fs, function ( $a, $b ) use ( $lat, $lon ) {
				$da = $a['geom'] ? pow( $a['geom']['lat'] - $lat, 2 ) + pow( ( $a['geom']['lon'] - $lon ) * cos( deg2rad( $lat ) ), 2 ) : 9;
				$db = $b['geom'] ? pow( $b['geom']['lat'] - $lat, 2 ) + pow( ( $b['geom']['lon'] - $lon ) * cos( deg2rad( $lat ) ), 2 ) : 9;
				return $da <=> $db;
			} );
			$fs = array_slice( $fs, 0, 6 );
		}
		if ( 'depth_a' === $k ) {
			$out['depth_ok'] = true;
			$out['depth_n']  = count( $fs );
		}
		$out['features'] = array_merge( $out['features'], $fs );
	}
	return $out;
}

add_action( 'wp_ajax_oyc_enc_id', 'oyc_enc_id' );
add_action( 'wp_ajax_nopriv_oyc_enc_id', 'oyc_enc_id' );
function oyc_enc_id() {
	header( 'X-Robots-Tag: noindex' );
	$g = function ( $k ) {
		return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? (float) wp_unslash( $_GET[ $k ] ) : NAN;   // phpcs:ignore WordPress.Security.NonceVerification
	};
	$lat  = $g( 'lat' );
	$lon  = $g( 'lon' );
	$z    = (int) $g( 'z' );
	$dlat = $g( 'dlat' );
	$dlon = $g( 'dlon' );
	list( $as, $aw, $an, $ae ) = array_map( 'floatval', explode( ',', defined( 'OYC_ENC_AREA' ) ? OYC_ENC_AREA : '38,-77,42.5,-69.5' ) );
	if ( ! is_finite( $lat ) || ! is_finite( $lon ) || $lat < $as || $lat > $an || $lon < $aw || $lon > $ae ) {
		wp_send_json( array( 'ok' => false, 'error' => 'outside', 'message' => 'this spot is outside the area the chart identifies (the East Coast from Key West to Cape Cod and Nantucket Shoals, and offshore to Bermuda)' ), 400 );
	}
	if ( ! is_finite( $dlat ) || ! is_finite( $dlon ) ) {
		$dlat = 0.0005;
		$dlon = 0.0007;
	}
	$dlat = min( 0.05, max( 0.00002, $dlat ) );
	$dlon = min( 0.07, max( 0.00002, $dlon ) );
	$lat  = round( $lat, 5 );
	$lon  = round( $lon, 5 );
	$z    = max( 0, min( 22, $z ) );
	$key  = 'oyc_enc_id_' . md5( $lat . ',' . $lon . '@' . $z . '|' . round( $dlat, 6 ) . ',' . round( $dlon, 6 ) );
	$hit  = get_transient( $key );
	if ( is_array( $hit ) ) {
		$hit['cached'] = true;
		header( 'Cache-Control: private, max-age=120' );
		wp_send_json( $hit );
	}

	/* v1.7.518: answer from the site's own copy of NOAA's chart files when it
	   covers the spot (inc/enc-local.php); NOAA live only outside it */
	if ( function_exists( 'oyc_enc_local_identify' ) && empty( $_GET['live'] ) ) {   // phpcs:ignore WordPress.Security.NonceVerification
		$t0  = microtime( true );
		$loc = oyc_enc_local_identify( $lat, $lon, $dlat, $dlon );
		if ( is_array( $loc ) ) {
			$out = array(
				'ok'       => true,
				'svc'      => $loc['svc'],
				'source'   => 'local',
				'built'    => $loc['built'],
				'tried'    => array( array( 'svc' => $loc['svc'], 'ids' => 'local copy of NOAA ENC files (band ' . $loc['band'] . ')', 'features' => count( $loc['features'] ) ) ),
				'features' => $loc['features'],
				'errors'   => array(),
				'more'     => false,
				'query'    => array( 'lat' => $lat, 'lon' => $lon, 'z' => $z, 'dlat' => min( $dlat, 0.004 ), 'dlon' => min( $dlon, 0.005 ) ),
				'ms'       => (int) round( 1000 * ( microtime( true ) - $t0 ) ),
			);
			header( 'Cache-Control: private, max-age=300' );
			wp_send_json( $out );
		}
	}

	/* rate limit NOAA lookups per visitor */
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rk = 'oyc_enc_id_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
	$n  = (int) get_transient( $rk );
	if ( $n >= OYC_ENC_ID_RATE ) {
		wp_send_json( array( 'ok' => false, 'error' => 'rate', 'message' => 'too many lookups in a minute; wait a moment and tap again' ), 429 );
	}
	set_transient( $rk, $n + 1, 2 * MINUTE_IN_SECONDS );

	$t0    = microtime( true );
	$out   = array( 'ok' => true, 'svc' => '', 'tried' => array(), 'features' => array(), 'errors' => array(), 'more' => false );
	$alldn = true;
	foreach ( oyc_enc_id_services() as $svc ) {
		$left = 7 - ( microtime( true ) - $t0 );   /* the browser gives up at 8 s */
		if ( $left < 1.5 ) {
			$out['tried'][] = array( 'svc' => $svc, 'skipped' => 'out of time' );
			break;
		}
		$r              = oyc_enc_id_service( $svc, $lat, $lon, $dlat, $dlon, $left );
		$out['tried'][] = array( 'svc' => $svc, 'ids' => $r['src'], 'layers' => $r['layers'], 'features' => count( $r['features'] ), 'depth_areas' => $r['depth_n'], 'errors' => count( $r['errors'] ) );
		$out['errors']  = array_merge( $out['errors'], $r['errors'] );
		if ( $r['ok_n'] > 0 ) {
			$alldn = false;
		}
		if ( $r['features'] ) {
			$out['svc']      = $svc;
			$out['features'] = $r['features'];
			$out['more']     = $r['more'];
			/* errors from a coarser service we never reached don't matter; those from this one do */
			$out['errors']   = $r['errors'];
			break;
		}
		/* nothing here: if this service answered (no depth area at the tap) it doesn't cover the spot; try the next */
	}
	$out['query'] = array( 'lat' => $lat, 'lon' => $lon, 'z' => $z, 'dlat' => $dlat, 'dlon' => $dlon, 'envelope' => ( $lon - $dlon ) . ',' . ( $lat - $dlat ) . ',' . ( $lon + $dlon ) . ',' . ( $lat + $dlat ) );
	$out['ms']    = (int) round( 1000 * ( microtime( true ) - $t0 ) );
	if ( ! $out['features'] && $out['errors'] && $alldn ) {
		$out['ok']      = false;
		$out['error']   = 'noaa';
		$out['message'] = 'NOAA\'s chart service did not answer (' . $out['errors'][0]['msg'] . ')';
		wp_send_json( $out, 502 );
	}
	if ( ! $out['errors'] ) {
		set_transient( $key, $out, OYC_ENC_ID_TTL );
	}
	header( 'Cache-Control: no-store' );
	wp_send_json( $out );
}

/* ── Nav-aid labels (Brad, 2026-12-31) ──
   NOAA's chart pictures draw buoy and light labels in small thin italics,
   and a label next to a tile edge is cut off (G C "1" showed as a faint
   "G C" at zoom 16). The chart draws its own labels over them from zoom 14
   (inc/wind-map.php, AIDS), from the buoys, beacons and lights in one zoom-12
   tile, asked here: admin-ajax oyc_enc_aids&x&y (zoom-12 tile inside
   OYC_ENC_AREA). Harbour charts first, then approach charts for aids the
   harbour charts don't have (more than ~25 m from one). Cached a day.
   Answer: {aids:[{k:buoy|beacon|light, lat, lon, n:OBJNAM, c:COLOUR,
   s:BOYSHP|BCNSHP, lc:LITCHR, g:SIGGRP, p:SIGPER}]}, and from the local copy
   also clr: bridges / overhead cables with a clearance (oyc_enc_local_clearances). */
function oyc_enc_aid_layers() {
	return array(
		'buoy'   => array( 'Buoy_Lateral_point', 'Buoy_Cardinal_point', 'Buoy_Safe_Water_point', 'Buoy_Special_Purpose_General_point', 'Buoy_Isolated_Danger_point' ),
		'beacon' => array( 'Beacon_Lateral_point', 'Beacon_Safe_Water_point', 'Beacon_Special_Purpose_General_point', 'Beacon_Cardinal_point', 'Beacon_Isolated_Danger_point' ),
		'light'  => array( 'Light_point' ),
	);
}
/* name => id for one service (the whole layer list, cached a day) */
function oyc_enc_aid_ids( $svc ) {
	$tk  = 'oyc_enc_aid_ly_' . $svc;
	$got = get_transient( $tk );
	if ( is_array( $got ) ) {
		return $got;
	}
	$r   = oyc_enc_id_multi( array( 'x' => oyc_enc_id_url( $svc, '', array( 'f' => 'pjson' ) ) ), 5 );
	$r   = $r['x'];
	$ids = array();
	if ( ! is_wp_error( $r ) && 200 === $r[0] ) {
		$j = json_decode( $r[1], true );
		foreach ( ( isset( $j['layers'] ) && is_array( $j['layers'] ) ? $j['layers'] : array() ) as $l ) {
			if ( isset( $l['id'], $l['name'] ) && empty( $l['subLayerIds'] ) ) {
				$ids[ strtolower( preg_replace( '/^[^.]*\./', '', (string) $l['name'] ) ) ] = (int) $l['id'];
			}
		}
	}
	if ( $ids ) {
		set_transient( $tk, $ids, DAY_IN_SECONDS );
	}
	return $ids;
}
add_action( 'wp_ajax_oyc_enc_aids', 'oyc_enc_aids' );
add_action( 'wp_ajax_nopriv_oyc_enc_aids', 'oyc_enc_aids' );
function oyc_enc_aids() {
	header( 'X-Robots-Tag: noindex' );
	$x = isset( $_GET['x'] ) ? (int) $_GET['x'] : -1;   // phpcs:ignore WordPress.Security.NonceVerification
	$y = isset( $_GET['y'] ) ? (int) $_GET['y'] : -1;   // phpcs:ignore WordPress.Security.NonceVerification
	$n = 4096;
	if ( $x < 0 || $y < 0 || $x >= $n || $y >= $n ) {
		wp_send_json( array( 'aids' => array(), 'error' => 'tile' ), 400 );
	}
	$w  = $x / $n * 360 - 180;
	$e  = ( $x + 1 ) / $n * 360 - 180;
	$la = function ( $t ) use ( $n ) {
		return rad2deg( atan( sinh( M_PI * ( 1 - 2 * $t / $n ) ) ) );
	};
	$no = $la( $y );
	$so = $la( $y + 1 );
	list( $as, $aw, $an, $ae ) = array_map( 'floatval', explode( ',', defined( 'OYC_ENC_AREA' ) ? OYC_ENC_AREA : '38,-77,42.5,-69.5' ) );
	if ( $no < $as || $so > $an || $e < $aw || $w > $ae ) {
		wp_send_json( array( 'aids' => array() ) );
	}
	$loc = function_exists( 'oyc_enc_local_aids' ) ? oyc_enc_local_aids( $x, $y ) : null;   /* v1.7.518 */
	if ( is_array( $loc ) ) {
		header( 'Cache-Control: public, max-age=86400' );
		$clr = function_exists( 'oyc_enc_local_clearances' ) ? oyc_enc_local_clearances( $x, $y ) : null;   /* v1.7.547 bridge clearances */
		$geo = function_exists( 'oyc_enc_local_bridge_geo' ) ? oyc_enc_local_bridge_geo( $x, $y ) : array();   /* v1.7.552 bridge shapes */
		wp_send_json( array( 'aids' => $loc, 'clr' => is_array( $clr ) ? $clr : array(), 'geo' => $geo, 'source' => 'local' ) );
	}
	$key = 'oyc_enc_aids_' . $x . '_' . $y;
	$hit = get_transient( $key );
	if ( is_array( $hit ) ) {
		header( 'Cache-Control: public, max-age=86400' );
		wp_send_json( array( 'aids' => $hit ) );
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rk = 'oyc_enc_aids_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
	$rn = (int) get_transient( $rk );
	if ( $rn >= 60 ) {
		wp_send_json( array( 'aids' => array(), 'error' => 'rate' ), 429 );
	}
	set_transient( $rk, $rn + 1, 2 * MINUTE_IN_SECONDS );

	$env  = implode( ',', array( round( $w, 7 ), round( $so, 7 ), round( $e, 7 ), round( $no, 7 ) ) );   // lon,lat order
	$aids = array();
	$fail = false;
	foreach ( array( 'enc_harbour', 'enc_approach' ) as $svc ) {
		$ids  = oyc_enc_aid_ids( $svc );
		$urls = array();
		$kind = array();
		foreach ( oyc_enc_aid_layers() as $k => $names ) {
			foreach ( $names as $nm ) {
				$lid = isset( $ids[ strtolower( $nm ) ] ) ? $ids[ strtolower( $nm ) ] : null;
				if ( null === $lid && 'enc_harbour' === $svc ) {
					$fb  = array( 'Buoy_Lateral_point' => 6, 'Beacon_Lateral_point' => 1, 'Light_point' => 11 );
					$lid = isset( $fb[ $nm ] ) ? $fb[ $nm ] : null;
				}
				if ( null === $lid ) {
					continue;
				}
				$urls[ $nm ] = oyc_enc_id_url( $svc, '/' . (int) $lid . '/query', array(
					'where'             => '1=1',
					'geometry'          => $env,
					'geometryType'      => 'esriGeometryEnvelope',
					'inSR'              => 4326,
					'outSR'             => 4326,
					'spatialRel'        => 'esriSpatialRelIntersects',
					'outFields'         => '*',
					'returnGeometry'    => 'true',
					'geometryPrecision' => 6,
					'resultRecordCount' => 1000,
					'f'                 => 'json',
				) );
				$kind[ $nm ] = $k;
			}
		}
		$res  = oyc_enc_id_multi( $urls, 7 );
		$have = $aids;
		foreach ( $res as $nm => $r ) {
			$j = ( ! is_wp_error( $r ) && 200 === $r[0] ) ? json_decode( $r[1], true ) : null;
			if ( ! is_array( $j ) || ! isset( $j['features'] ) ) {
				$fail = true;
				continue;
			}
			foreach ( $j['features'] as $f ) {
				if ( ! isset( $f['geometry']['x'], $f['geometry']['y'] ) ) {
					continue;
				}
				$a   = isset( $f['attributes'] ) ? $f['attributes'] : array();
				$lat = round( (float) $f['geometry']['y'], 6 );
				$lon = round( (float) $f['geometry']['x'], 6 );
				$dup = false;
				foreach ( $have as $h ) {   /* the approach chart's copy of an aid the harbour chart has */
					if ( $h['k'] === $kind[ $nm ] && abs( $h['lat'] - $lat ) < 0.00025 && abs( $h['lon'] - $lon ) < 0.00033 ) {
						$dup = true;
						break;
					}
				}
				if ( $dup ) {
					continue;
				}
				$g      = function ( $k ) use ( $a ) {
					return isset( $a[ $k ] ) && null !== $a[ $k ] && '' !== trim( (string) $a[ $k ] ) ? trim( (string) $a[ $k ] ) : null;
				};
				$aids[] = array_filter( array(
					'k'   => $kind[ $nm ],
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
		}
	}
	if ( ! $fail ) {
		set_transient( $key, $aids, DAY_IN_SECONDS );
		header( 'Cache-Control: public, max-age=86400' );
	} else {
		header( 'Cache-Control: no-store' );
	}
	wp_send_json( array( 'aids' => $aids, 'partial' => $fail ) );
}
