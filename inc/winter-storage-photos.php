<?php
/**
 * Winter Storage Photos — members-only page at /winter-storage-photos/.
 *
 * Robert Leviton's winter wet storage photos and deicer video, a companion to
 * the Winter Storage Guidelines (inc/winter-storage.php). Rendered by
 * page-winter-storage-photos.php with no WP Page needed (same fallback as the
 * guidelines page); the slug is also in the members-only list in
 * inc/login-experience.php. Photos and video are bundled in
 * assets/winter-storage/photos/ and assets/winter-storage/video/.
 *
 * @package Orienta_Yacht_Club
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_WSP_SLUG', 'winter-storage-photos' );

/**
 * URL of the page (works with or without a WP Page record).
 */
function oyc_wsp_url() {
	$page = get_page_by_path( OYC_WSP_SLUG );
	return $page ? get_permalink( $page ) : home_url( '/' . OYC_WSP_SLUG . '/' );
}

/**
 * True when the current request is the photos page.
 */
function oyc_wsp_is_page() {
	global $oyc_wsp_fallback;
	return ! empty( $oyc_wsp_fallback ) || is_page( OYC_WSP_SLUG );
}

/**
 * True when the request path is the photos page (usable before the query settles).
 */
function oyc_wsp_is_request() {
	return isset( $GLOBALS['wp']->request ) && OYC_WSP_SLUG === untrailingslashit( $GLOBALS['wp']->request );
}

/**
 * Serve page-winter-storage-photos.php at /winter-storage-photos/ when no Page exists.
 */
add_filter( 'template_include', function ( $template ) {
	global $wp_query, $oyc_wsp_fallback;
	if ( ! is_404() || ! oyc_wsp_is_request() ) {
		return $template;
	}
	$tpl = locate_template( 'page-winter-storage-photos.php' );
	if ( ! $tpl ) {
		return $template;
	}
	$oyc_wsp_fallback = true;
	$wp_query->is_404 = false;
	status_header( 200 );
	add_filter( 'pre_get_document_title', fn() => __( 'Winter Storage Photos', 'orienta-yacht-club' ) . ' — ' . get_bloginfo( 'name' ) );
	add_filter( 'body_class', fn( $c ) => array_merge( array_diff( $c, array( 'error404' ) ), array( 'page', 'has-hero-header', 'oyc-page-' . OYC_WSP_SLUG, 'oyc-immersive' ) ) );
	return $tpl;
}, 20 );

// With no Page record the URL starts out as a 404; stop WordPress' "did you mean"
// redirect from sending it to a similarly-named post before the fallback runs.
add_filter( 'redirect_canonical', function ( $redirect_url ) {
	return oyc_wsp_is_request() ? false : $redirect_url;
} );

// Members-only: never page-cache it (a cached copy would skip the login check), never index it.
add_action( 'template_redirect', function () {
	if ( is_page( OYC_WSP_SLUG ) || oyc_wsp_is_request() ) {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}
}, 1 );
add_filter( 'wp_robots', function ( $robots ) {
	if ( oyc_wsp_is_page() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		unset( $robots['index'], $robots['follow'] );
	}
	return $robots;
} );

// Shares the guidelines stylesheet (photo styles live at its end) plus a small
// photo viewer script, only on this page.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! oyc_wsp_is_page() ) {
		return;
	}
	$dir = get_template_directory();
	$uri = get_template_directory_uri();
	$css = '/assets/winter-storage.css';
	$js  = '/assets/winter-storage-photos.js';
	wp_enqueue_style( 'oyc-winter-storage', $uri . $css, array( 'oyc-style' ), file_exists( $dir . $css ) ? (string) filemtime( $dir . $css ) : OYC_VERSION );
	wp_enqueue_script( 'oyc-winter-storage-photos', $uri . $js, array(), file_exists( $dir . $js ) ? (string) filemtime( $dir . $js ) : OYC_VERSION, true );
}, 100 );

/**
 * URL of a bundled photo or video file under assets/winter-storage/.
 *
 * @param string $path Path below assets/winter-storage/.
 * @return string
 */
function oyc_wsp_asset( $path ) {
	return get_template_directory_uri() . '/assets/winter-storage/' . $path;
}

/**
 * The photos, in page order. Each: file (base name in photos/), w/h of the
 * full-size file, date shown, caption.
 *
 * @return array{recent: array, earlier: array}
 */
function oyc_wsp_photos() {
	return array(
		'recent'  => array(
			array( 'file' => 'ws-07', 'w' => 900, 'h' => 1600, 'date' => 'Dec 14, 2025', 'caption' => 'A deicer stirring open a hole in new ice during a December snowfall.' ),
			array( 'file' => 'ws-09', 'w' => 900, 'h' => 1600, 'date' => 'Jan 26, 2026', 'caption' => 'Snow on the docks, open water in the slips, ice across the harbor.' ),
			array( 'file' => 'ws-10', 'w' => 900, 'h' => 1600, 'date' => 'Feb 1, 2026', 'caption' => 'A bright morning after the snow, boats snug in open water.' ),
			array( 'file' => 'ws-02', 'w' => 900, 'h' => 1600, 'date' => 'Feb 8, 2026', 'caption' => 'Clear water at the slips while the harbor beyond stays frozen.' ),
			array( 'file' => 'ws-08', 'w' => 900, 'h' => 1600, 'date' => 'Feb 21, 2026', 'caption' => 'Ice breaking up at the edge of the open water.' ),
			array( 'file' => 'ws-06', 'w' => 900, 'h' => 1600, 'date' => 'Feb 22, 2026', 'caption' => 'Footprints from a dock check after fresh snow.' ),
		),
		'earlier' => array(
			array( 'file' => 'ws-03', 'w' => 1200, 'h' => 1600, 'date' => 'Feb 4, 2023', 'caption' => 'Shrink-wrapped boats on a sunny February day.' ),
			array( 'file' => 'ws-04', 'w' => 1600, 'h' => 900, 'date' => 'Jan 23, 2016', 'caption' => 'Riding out a snowstorm under shrink wrap.' ),
			array( 'file' => 'ws-01', 'w' => 900, 'h' => 1600, 'date' => 'Jan 23, 2016', 'caption' => 'The same storm from the water, looking back at the clubhouse.' ),
			array( 'file' => 'ws-05', 'w' => 1600, 'h' => 901, 'date' => 'Feb 15, 2014', 'caption' => 'The harbor iced over, with the slips by the clubhouse still open.' ),
		),
	);
}
