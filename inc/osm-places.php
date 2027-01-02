<?php
/**
 * Street-map places for the chart's Identify (Brad 2027-01-02): "can the
 * click to info button also see the open maps glyphs and identify them ...
 * pop up with the mini card like the restaurants".
 *
 * The street map is a picture (OpenStreetMap tiles), so a tap asks
 * OpenStreetMap's data, through the public Overpass API, for named places
 * (shops, food, services, marinas ...) within a few metres of the tap. These
 * are the same objects the street map draws as glyphs.
 *
 * admin-ajax oyc_osm_place&lat&lon&r   (r metres, 8-60)
 *   -> {ok, places:[{name,cat,lat,lon,d,addr,phone,web,hours,osm}], cached}
 *      or {ok:false, error:'down'|'rate'|'bad', message}
 * Answers are kept 30 days per ~10 m cell and radius. One Overpass call at a
 * time is not enforced, but each visitor gets 20 lookups a minute and a
 * failure on both Overpass servers pauses lookups for 10 minutes.
 * Data (c) OpenStreetMap contributors, ODbL.
 *
 * @package OrientYachtClub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_OSM_RATE', 20 );
define( 'OYC_OSM_TTL', 30 * DAY_IN_SECONDS );

function oyc_osm_servers() {
	return array( 'https://overpass-api.de/api/interpreter', 'https://overpass.private.coffee/api/interpreter' );
}

/* readable category from OSM tags: "Auto repair", "Wine shop", "Pharmacy" */
function oyc_osm_category( $t ) {
	$names = array(
		'car_repair' => 'Auto repair', 'car_parts' => 'Auto parts', 'tyres' => 'Tire shop', 'car_wash' => 'Car wash', 'car' => 'Car dealer',
		'fast_food' => 'Fast food', 'alcohol' => 'Liquor store', 'wine' => 'Wine shop', 'mobile_phone' => 'Phone store', 'doityourself' => 'Hardware store',
		'hardware' => 'Hardware store', 'chemist' => 'Drugstore', 'beauty' => 'Beauty salon', 'hairdresser' => 'Hair salon', 'fuel' => 'Gas station',
		'ice_cream' => 'Ice cream', 'convenience' => 'Convenience store', 'supermarket' => 'Supermarket', 'department_store' => 'Department store',
		'boat_rental' => 'Boat rental', 'boat' => 'Boat dealer', 'marina' => 'Marina', 'slipway' => 'Boat ramp', 'boatyard' => 'Boatyard',
		'fuel_dock' => 'Fuel dock', 'dentist' => 'Dentist', 'doctors' => 'Doctor', 'veterinary' => 'Veterinarian', 'place_of_worship' => 'Place of worship',
		'townhall' => 'Town hall', 'post_office' => 'Post office', 'police' => 'Police', 'fire_station' => 'Fire station', 'library' => 'Library',
		'school' => 'School', 'bank' => 'Bank', 'atm' => 'ATM', 'pharmacy' => 'Pharmacy', 'restaurant' => 'Restaurant', 'cafe' => 'Cafe', 'bar' => 'Bar',
		'pub' => 'Pub', 'bakery' => 'Bakery', 'deli' => 'Deli', 'yacht_club' => 'Yacht club', 'sailing_club' => 'Sailing club', 'park' => 'Park',
		'hotel' => 'Hotel', 'motel' => 'Motel', 'museum' => 'Museum', 'laundry' => 'Laundry', 'dry_cleaning' => 'Dry cleaner', 'storage_rental' => 'Self storage',
	);
	foreach ( array( 'amenity', 'shop', 'leisure', 'craft', 'tourism', 'healthcare', 'office', 'club', 'historic', 'man_made' ) as $k ) {
		if ( empty( $t[ $k ] ) || 'yes' === $t[ $k ] ) {
			continue;
		}
		$v = strtolower( (string) $t[ $k ] );
		if ( isset( $names[ $v ] ) ) {
			$c = $names[ $v ];
		} else {
			$c = ucfirst( str_replace( '_', ' ', $v ) );
			if ( 'shop' === $k && ! preg_match( '/(shop|store)$/i', $c ) ) {
				$c .= ' shop';
			}
		}
		if ( ! empty( $t['cuisine'] ) && in_array( $v, array( 'restaurant', 'fast_food', 'cafe' ), true ) ) {
			$c .= ' (' . str_replace( array( '_', ';' ), array( ' ', ', ' ), (string) $t['cuisine'] ) . ')';
		}
		return $c;
	}
	if ( ! empty( $t['shop'] ) ) {
		return 'Shop';
	}
	if ( ! empty( $t['office'] ) ) {
		return 'Office';
	}
	return 'Place';
}

function oyc_osm_place_row( $e, $lat, $lon ) {
	$t = isset( $e['tags'] ) && is_array( $e['tags'] ) ? $e['tags'] : array();
	if ( empty( $t['name'] ) ) {
		return null;
	}
	$plat = isset( $e['lat'] ) ? (float) $e['lat'] : ( isset( $e['center']['lat'] ) ? (float) $e['center']['lat'] : null );
	$plon = isset( $e['lon'] ) ? (float) $e['lon'] : ( isset( $e['center']['lon'] ) ? (float) $e['center']['lon'] : null );
	if ( null === $plat || null === $plon ) {
		return null;
	}
	$dy   = ( $plat - $lat ) * 111320;
	$dx   = ( $plon - $lon ) * 111320 * cos( deg2rad( $lat ) );
	$addr = trim( ( isset( $t['addr:housenumber'] ) ? $t['addr:housenumber'] . ' ' : '' ) . ( isset( $t['addr:street'] ) ? $t['addr:street'] : '' ) );
	if ( ! empty( $t['addr:city'] ) ) {
		$addr .= ( $addr ? ', ' : '' ) . $t['addr:city'];
	}
	$web = '';
	foreach ( array( 'website', 'contact:website', 'url' ) as $k ) {
		if ( ! empty( $t[ $k ] ) && preg_match( '#^https?://#i', $t[ $k ] ) ) {
			$web = esc_url_raw( $t[ $k ] );
			break;
		}
	}
	$phone = '';
	foreach ( array( 'phone', 'contact:phone' ) as $k ) {
		if ( ! empty( $t[ $k ] ) ) {
			$phone = trim( explode( ';', $t[ $k ] )[0] );
			break;
		}
	}
	$cut = function ( $s, $n ) {
		$s = wp_strip_all_tags( (string) $s );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $n ) : substr( $s, 0, $n );
	};
	return array(
		'name'  => $cut( $t['name'], 120 ),
		'cat'   => $cut( oyc_osm_category( $t ), 80 ),
		'lat'   => round( $plat, 6 ),
		'lon'   => round( $plon, 6 ),
		'd'     => round( sqrt( $dx * $dx + $dy * $dy ), 1 ),
		'addr'  => $cut( $addr, 160 ),
		'phone' => $cut( $phone, 40 ),
		'web'   => $web,
		'hours' => $cut( isset( $t['opening_hours'] ) ? $t['opening_hours'] : '', 200 ),
		'osm'   => ( isset( $e['type'] ) ? preg_replace( '/[^a-z]/', '', $e['type'] ) : 'node' ) . '/' . (int) ( isset( $e['id'] ) ? $e['id'] : 0 ),
	);
}

function oyc_osm_place() {
	$lat = isset( $_GET['lat'] ) ? (float) $_GET['lat'] : 999;
	$lon = isset( $_GET['lon'] ) ? (float) $_GET['lon'] : 999;
	$r   = isset( $_GET['r'] ) ? (int) $_GET['r'] : 25;
	$r   = max( 8, min( 60, $r ) );
	if ( abs( $lat ) > 90 || abs( $lon ) > 180 ) {
		wp_send_json( array( 'ok' => false, 'error' => 'bad', 'message' => 'bad position' ), 400 );
	}
	$rq  = (int) ( ceil( $r / 5 ) * 5 );
	$key = 'oyc_osm_pl_' . md5( sprintf( '%.4f,%.4f,%d', $lat, $lon, $rq ) );
	$hit = get_transient( $key );
	if ( is_array( $hit ) ) {
		header( 'Cache-Control: public, max-age=86400' );
		wp_send_json( array( 'ok' => true, 'places' => $hit, 'cached' => true ) );
	}
	if ( get_transient( 'oyc_osm_down' ) ) {
		wp_send_json( array( 'ok' => false, 'error' => 'down', 'message' => 'OpenStreetMap\'s place lookup is not answering right now; try again in a few minutes' ) );
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rk = 'oyc_osm_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
	$n  = (int) get_transient( $rk );
	if ( $n >= OYC_OSM_RATE ) {
		wp_send_json( array( 'ok' => false, 'error' => 'rate', 'message' => 'too many place lookups in a minute; wait a moment and tap again' ), 429 );
	}
	set_transient( $rk, $n + 1, 2 * MINUTE_IN_SECONDS );

	$q = sprintf(
		'[out:json][timeout:8];nwr(around:%d,%.6f,%.6f)["name"][~"^(amenity|shop|leisure|craft|tourism|healthcare|office|club)$"~"."];out center tags 25;',
		$rq,
		$lat,
		$lon
	);
	$body = null;
	$err  = '';
	foreach ( oyc_osm_servers() as $u ) {
		$res = wp_remote_post( $u, array( 'timeout' => 9, 'user-agent' => 'OrientYachtClub chart (WordPress)', 'body' => array( 'data' => $q ) ) );
		if ( is_wp_error( $res ) ) {
			$err = $res->get_error_message();
			continue;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$err = 'HTTP ' . $code;
			continue;
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $j ) && isset( $j['elements'] ) ) {
			$body = $j;
			break;
		}
		$err = 'bad answer';
	}
	if ( null === $body ) {
		set_transient( 'oyc_osm_down', $err, 10 * MINUTE_IN_SECONDS );
		wp_send_json( array( 'ok' => false, 'error' => 'down', 'message' => 'OpenStreetMap\'s place lookup is not answering right now (' . $err . '); try again in a few minutes' ) );
	}
	$out  = array();
	$seen = array();
	foreach ( (array) $body['elements'] as $e ) {
		$p = oyc_osm_place_row( $e, $lat, $lon );
		if ( ! $p ) {
			continue;
		}
		$k = strtolower( $p['name'] ) . '|' . $p['cat'];
		if ( isset( $seen[ $k ] ) ) {
			continue;   /* a shop drawn as a point and as its building */
		}
		$seen[ $k ] = 1;
		$out[]      = $p;
	}
	usort( $out, function ( $a, $b ) {
		return $a['d'] <=> $b['d'];
	} );
	$out = array_slice( $out, 0, 8 );
	set_transient( $key, $out, OYC_OSM_TTL );
	header( 'Cache-Control: public, max-age=86400' );
	wp_send_json( array( 'ok' => true, 'places' => $out, 'cached' => false ) );
}
add_action( 'wp_ajax_oyc_osm_place', 'oyc_osm_place' );
add_action( 'wp_ajax_nopriv_oyc_osm_place', 'oyc_osm_place' );
