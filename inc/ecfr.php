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
 * table of contents: headings only, no text). Answers are kept a day.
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

add_action( 'wp_ajax_oyc_ecfr', 'oyc_ecfr' );
add_action( 'wp_ajax_nopriv_oyc_ecfr', 'oyc_ecfr' );
function oyc_ecfr() {
	header( 'X-Robots-Tag: noindex' );
	$t = isset( $_GET['t'] ) ? absint( $_GET['t'] ) : 0;   // phpcs:ignore WordPress.Security.NonceVerification
	$s = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? wp_unslash( $_GET['s'] ) : '';   // phpcs:ignore WordPress.Security.NonceVerification
	if ( $t < 1 || $t > 50 || ! preg_match( '/^\d{1,4}\.\d{1,5}$/', $s ) ) {
		wp_send_json( array( 'ok' => false, 'message' => 'a section like t=33&s=165.169' ), 400 );
	}
	$url = 'https://www.ecfr.gov/current/title-' . $t . '/section-' . $s;
	$k   = 'oyc_ecfr_' . $t . '_' . str_replace( '.', '_', $s );
	$hit = get_transient( $k );
	if ( is_array( $hit ) ) {
		header( 'Cache-Control: public, max-age=3600' );
		wp_send_json( $hit );
	}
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

	$date = oyc_ecfr_date( $t );
	$out  = is_wp_error( $date ) ? $date : oyc_ecfr_get( OYC_ECFR_API . 'full/' . $date . '/title-' . $t . '.xml?section=' . rawurlencode( $s ), 8 );
	if ( ! is_wp_error( $out ) ) {
		$out = oyc_ecfr_parse( $out );
	}
	if ( is_wp_error( $out ) ) {
		set_transient( $k . '_x', 1, 5 * MINUTE_IN_SECONDS );
		wp_send_json( array( 'ok' => false, 'message' => $out->get_error_message(), 'url' => $url ), 502 );
	}
	$res = array( 'ok' => true, 'title' => $t, 'section' => $s, 'date' => $date, 'head' => $out['head'], 'paras' => $out['paras'], 'url' => $url );
	set_transient( $k, $res, DAY_IN_SECONDS );
	header( 'Cache-Control: public, max-age=3600' );
	wp_send_json( $res );
}
