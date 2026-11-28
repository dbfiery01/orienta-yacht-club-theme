<?php
/**
 * Winter Storage Guidelines — members-only page at /winter-storage/.
 *
 * Content comes from the club's "Wintering Afloat: OYC winter wet storage"
 * member education deck and lives in page-winter-storage.php, so the page works
 * the moment the theme updates with no WP Page record needed (same fallback as
 * the Bulletin Board). If a Page with this slug is created later, WordPress'
 * page-{slug}.php hierarchy renders the same template and this fallback steps
 * aside; the slug is also in the members-only list in inc/login-experience.php.
 *
 * @package Orienta_Yacht_Club
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_WS_SLUG', 'winter-storage' );

/**
 * URL of the page (works with or without a WP Page record).
 */
function oyc_ws_url() {
	$page = get_page_by_path( OYC_WS_SLUG );
	return $page ? get_permalink( $page ) : home_url( '/' . OYC_WS_SLUG . '/' );
}

/**
 * True when the current request is the winter storage page.
 */
function oyc_ws_is_page() {
	global $oyc_ws_fallback;
	return ! empty( $oyc_ws_fallback ) || is_page( OYC_WS_SLUG );
}

/**
 * Serve page-winter-storage.php at /winter-storage/ when no Page exists.
 */
add_filter( 'template_include', function ( $template ) {
	global $wp, $wp_query, $oyc_ws_fallback;
	if ( ! is_404() || ! isset( $wp->request ) || OYC_WS_SLUG !== untrailingslashit( $wp->request ) ) {
		return $template;
	}
	$tpl = locate_template( 'page-winter-storage.php' );
	if ( ! $tpl ) {
		return $template;
	}
	$oyc_ws_fallback  = true;
	$wp_query->is_404 = false;
	status_header( 200 );
	add_filter( 'pre_get_document_title', fn() => __( 'Winter Storage Guidelines', 'orienta-yacht-club' ) . ' — ' . get_bloginfo( 'name' ) );
	add_filter( 'body_class', fn( $c ) => array_merge( array_diff( $c, array( 'error404' ) ), array( 'page', 'has-hero-header', 'oyc-page-' . OYC_WS_SLUG, 'oyc-immersive' ) ) );
	return $tpl;
}, 20 );

// With no Page record, /winter-storage/ starts out as a 404, and WordPress'
// "did you mean" redirect would send it to the similarly-named calendar event
// (/events/winter-storage-ends/) before the fallback above gets to run.
add_filter( 'redirect_canonical', function ( $redirect_url ) {
	if ( isset( $GLOBALS['wp']->request ) && OYC_WS_SLUG === untrailingslashit( $GLOBALS['wp']->request ) ) {
		return false;
	}
	return $redirect_url;
} );

// Members-only: never page-cache it (a cached copy would skip the login check), never index it.
add_action( 'template_redirect', function () {
	if ( is_page( OYC_WS_SLUG ) || ( isset( $GLOBALS['wp']->request ) && OYC_WS_SLUG === untrailingslashit( $GLOBALS['wp']->request ) ) ) {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}
}, 1 );
add_filter( 'wp_robots', function ( $robots ) {
	if ( oyc_ws_is_page() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		unset( $robots['index'], $robots['follow'] );
	}
	return $robots;
} );

// Page stylesheet, only on this page (works under the parent or OYC Fun).
add_action( 'wp_enqueue_scripts', function () {
	if ( ! oyc_ws_is_page() ) {
		return;
	}
	$rel = '/assets/winter-storage.css';
	$f   = get_template_directory() . $rel;
	wp_enqueue_style( 'oyc-winter-storage', get_template_directory_uri() . $rel, array( 'oyc-style' ), file_exists( $f ) ? (string) filemtime( $f ) : OYC_VERSION );
}, 100 );

/**
 * URL of a bundled diagram in assets/winter-storage/.
 *
 * @param string $name File name.
 * @return string
 */
function oyc_ws_img( $name ) {
	return get_template_directory_uri() . '/assets/winter-storage/' . $name;
}
