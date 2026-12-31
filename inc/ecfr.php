<?php
/**
 * eCFR regulation text for chart notes (Brad 2026-12-31).
 *
 * Chart notes cite rules like "33 CFR 165.169". The Identify sheet links them
 * to eCFR and, through admin-ajax oyc_ecfr, shows the section's heading and its
 * text. This reads eCFR's public versioner API (www.ecfr.gov only):
 *   /api/versioner/v1/titles.json                         -> the title's latest issue date
 *   /api/versioner/v1/full/{date}/title-{t}.xml?section=S -> that section's XML
 * (the structure/{date}/title-33.json file Brad pointed to is the same data's
 * table of contents: headings only, no text).
 *
 * v1.7.516 (Brad: "schedule this data to be pulled automatically and stored on
 * the server daily"): every section is kept in the option oyc_ecfr_store (so a
 * tap reads it from the server's own database), seeded with the Part 165/110
 * sections for our waters. A daily wp-cron job (oyc_ecfr_daily) checks eCFR's
 * issue date for each title and re-reads the stored sections when it changed.
 *
 * @package OrientYachtClub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_ECFR_API', 'https://www.ecfr.gov/api/versioner/v1/' );

function oyc_ecfr_get( $url, $timeout = 8 ) {
	if ( 'www.ecfr.gov' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
		return new WP_Error( 'ecfr', 'host' );
	}
	$r = wp_remote_get( $url, array( 'timeout' => $timeout, 'user-agent' => 'OrientYachtClub chart (WordPress)', 'headers' => array( 'Accept' => 'application/json, application/xml' ) ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( 200 !== $code ) {
		return new WP_Error( 'ecfr', 'eCFR answered HTTP ' . $code );
	}
	return wp_remote_retrieve_body( $r );
}

/* the latest issue date of a title (YYYY-MM-DD), kept a day */
function oyc_ecfr_date( $t ) {
	$k = 'oyc_ecfr_date_' . $t;
	$d = get_transient( $k );
	if ( $d ) {
		return $d;
	}
	$b = oyc_ecfr_get( OYC_ECFR_API . 'titles.json', 6 );
	if ( is_wp_error( $b ) ) {
		return $b;
	}
	$j = json_decode( $b, true );
	foreach ( ( isset( $j['titles'] ) ? (array) $j['titles'] : array() ) as $ti ) {
		if ( isset( $ti['number'] ) && (int) $ti['number'] === $t ) {
			foreach ( array( 'latest_issue_date', 'up_to_date_as_of' ) as $f ) {
				if ( ! empty( $ti[ $f ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ti[ $f ] ) ) {
					set_transient( $k, $ti[ $f ], DAY_IN_SECONDS );
					return $ti[ $f ];
				}
			}
		}
	}
	return new WP_Error( 'ecfr', 'no date for title ' . $t );
}

/* section XML -> array(head, paras[]) */
function oyc_ecfr_parse( $xml ) {
	if ( ! class_exists( 'DOMDocument' ) ) {
		return new WP_Error( 'ecfr', 'no XML reader on this server' );
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$ok   = $doc->loadXML( $xml, LIBXML_NONET );   // no network, no entity expansion
	libxml_use_internal_errors( $prev );
	if ( ! $ok ) {
		return new WP_Error( 'ecfr', 'could not read eCFR XML' );
	}
	$clean = function ( $s ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
	};
	$head = '';
	$h    = $doc->getElementsByTagName( 'HEAD' );
	if ( $h->length ) {
		$head = $clean( $h->item( 0 )->textContent );
	}
	$paras = array();
	$n     = 0;
	foreach ( $doc->getElementsByTagName( '*' ) as $el ) {
		if ( in_array( $el->nodeName, array( 'P', 'FP', 'CITA', 'NOTE' ), true ) ) {
			$t = $clean( $el->textContent );
			if ( '' !== $t ) {
				$n += strlen( $t );
				if ( $n > 30000 ) {
					$paras[] = '… (continues on eCFR)';
					break;
				}
				$paras[] = $t;
			}
		}
	}
	return array( 'head' => $head, 'paras' => $paras );
}

/* sections read ahead of any tap (Sector New York / Long Island Sound) */
function oyc_ecfr_seed() {
	return array( '33/165.169', '33/165.150', '33/165.151', '33/165.154', '33/165.160', '33/165.161', '33/165.164', '33/110.145', '33/110.146', '33/110.155', '33/110.60' );
}
function oyc_ecfr_store() {
	$st = get_option( 'oyc_ecfr_store' );
	return is_array( $st ) ? $st : array();
}
function oyc_ecfr_put( $res ) {
	$st = oyc_ecfr_store();
	$st[ $res['title'] . '/' . $res['section'] ] = $res;
	if ( count( $st ) > 300 ) {   /* keep the 300 most recently read */
		uasort( $st, function ( $a, $b ) { return (int) $b['got'] - (int) $a['got']; } );
		$st = array_slice( $st, 0, 300, true );
	}
	update_option( 'oyc_ecfr_store', $st, false );
}
/* read one section from eCFR now. array(result) or WP_Error */
function oyc_ecfr_fetch( $t, $s, $date = null, $timeout = 15 ) {
	$date = $date ? $date : oyc_ecfr_date( $t );
	if ( is_wp_error( $date ) ) {
		return $date;
	}
	$xml = oyc_ecfr_get( OYC_ECFR_API . 'full/' . $date . '/title-' . $t . '.xml?section=' . rawurlencode( $s ), $timeout );
	$p   = is_wp_error( $xml ) ? $xml : oyc_ecfr_parse( $xml );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	return array( 'ok' => true, 'title' => $t, 'section' => $s, 'date' => $date, 'head' => $p['head'], 'paras' => $p['paras'], 'url' => 'https://www.ecfr.gov/current/title-' . $t . '/section-' . $s, 'got' => time() );
}

/* daily: new eCFR issue -> re-read every stored section; read the seeds once */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'oyc_ecfr_daily' ) ) {
		wp_schedule_event( time() + 300, 'daily', 'oyc_ecfr_daily' );
	}
} );
add_action( 'oyc_ecfr_daily', 'oyc_ecfr_daily' );
function oyc_ecfr_daily() {
	$st    = oyc_ecfr_store();
	$keys  = array_unique( array_merge( array_keys( $st ), oyc_ecfr_seed() ) );
	$dates = array();
	$t0    = time();
	foreach ( $keys as $k ) {
		if ( time() - $t0 > 100 ) {
			break;   /* the rest waits for tomorrow */
		}
		list( $t, $s ) = array_map( 'strval', explode( '/', $k ) );
		$t = (int) $t;
		if ( ! isset( $dates[ $t ] ) ) {
			delete_transient( 'oyc_ecfr_date_' . $t );   /* ask eCFR for today's issue date */
			$dates[ $t ] = oyc_ecfr_date( $t );
		}
		if ( is_wp_error( $dates[ $t ] ) ) {
			continue;
		}
		if ( isset( $st[ $k ] ) && $st[ $k ]['date'] === $dates[ $t ] ) {
			continue;   /* already this issue */
		}
		$r = oyc_ecfr_fetch( $t, $s, $dates[ $t ] );
		if ( ! is_wp_error( $r ) ) {
			oyc_ecfr_put( $r );
		}
		usleep( 300000 );   /* be gentle with eCFR */
	}
	update_option( 'oyc_ecfr_last_run', time(), false );
}

add_action( 'wp_ajax_oyc_ecfr', 'oyc_ecfr' );
add_action( 'wp_ajax_nopriv_oyc_ecfr', 'oyc_ecfr' );
function oyc_ecfr() {
	header( 'X-Robots-Tag: noindex' );
	if ( ! empty( $_GET['status'] ) ) {   // phpcs:ignore WordPress.Security.NonceVerification
		$st = oyc_ecfr_store();
		wp_send_json( array( 'stored' => array_keys( $st ), 'last_run' => (int) get_option( 'oyc_ecfr_last_run' ), 'next_run' => (int) wp_next_scheduled( 'oyc_ecfr_daily' ) ) );
	}
	$t = isset( $_GET['t'] ) ? absint( $_GET['t'] ) : 0;   // phpcs:ignore WordPress.Security.NonceVerification
	$s = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? wp_unslash( $_GET['s'] ) : '';   // phpcs:ignore WordPress.Security.NonceVerification
	if ( $t < 1 || $t > 50 || ! preg_match( '/^\d{1,4}\.\d{1,5}$/', $s ) ) {
		wp_send_json( array( 'ok' => false, 'message' => 'a section like t=33&s=165.169' ), 400 );
	}
	$url = 'https://www.ecfr.gov/current/title-' . $t . '/section-' . $s;
	$st  = oyc_ecfr_store();
	if ( isset( $st[ $t . '/' . $s ] ) ) {   /* stored on the server: no eCFR call */
		header( 'Cache-Control: public, max-age=3600' );
		wp_send_json( $st[ $t . '/' . $s ] + array( 'stored' => true ) );
	}
	$k = 'oyc_ecfr_' . $t . '_' . str_replace( '.', '_', $s );
	if ( get_transient( $k . '_x' ) ) {
		wp_send_json( array( 'ok' => false, 'message' => 'eCFR did not answer a moment ago; try again in a few minutes', 'url' => $url ), 502 );
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rk = 'oyc_ecfr_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
	$n  = (int) get_transient( $rk );
	if ( $n >= 20 ) {
		wp_send_json( array( 'ok' => false, 'message' => 'too many lookups in a minute', 'url' => $url ), 429 );
	}
	set_transient( $rk, $n + 1, 2 * MINUTE_IN_SECONDS );
	$res = oyc_ecfr_fetch( $t, $s, null, 8 );
	if ( is_wp_error( $res ) ) {
		set_transient( $k . '_x', 1, 5 * MINUTE_IN_SECONDS );
		wp_send_json( array( 'ok' => false, 'message' => $res->get_error_message(), 'url' => $url ), 502 );
	}
	oyc_ecfr_put( $res );   /* kept, and refreshed daily from now on */
	header( 'Cache-Control: public, max-age=3600' );
	wp_send_json( $res );
}
