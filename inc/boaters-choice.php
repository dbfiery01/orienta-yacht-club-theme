<?php
/**
 * 2026 Boaters' Choice Award (Marinas.com, presented by Dockwa).
 *
 * - Home page: a small award ribbon under the hero buttons, linking to /visitors/.
 * - Visitors page: an award card placed above the first heading of the page content.
 *
 * - Footer: the compact Boaters' Choice 2026 badge.
 *
 * Images are the official award-kit files Brad received, resized into assets/awards.
 *
 * @package Orienta_Yacht_Club
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_BC_YEAR', '2026' );
define( 'OYC_BC_DOCKWA_URL', 'https://dockwa.com/explore/destination/3gcrvl-orienta-yacht-club' );

/**
 * Official Marinas.com award seal (assets/awards, from the award kit).
 */
function oyc_bc_seal_img( $size = 64 ) {
	$size = (int) $size;
	$src  = get_template_directory_uri() . '/assets/awards/boaters-choice-2026-seal.png';
	return '<img class="oyc-bc-seal" src="' . esc_url( $src ) . '" width="' . $size . '" height="' . $size . '" alt="' . esc_attr( 'Marinas.com ' . OYC_BC_YEAR . " Boaters' Choice Award seal" ) . '" loading="lazy" decoding="async">';
}

/**
 * Footer: the compact Boaters' Choice 2026 badge under the club description.
 */
function oyc_bc_footer_badge() {
	$src = get_template_directory_uri() . '/assets/awards/boaters-choice-2026-badge.png';
	?>
	<a class="oyc-bc-footer-badge" href="<?php echo esc_url( home_url( '/visitors/#boaters-choice' ) ); ?>">
		<img src="<?php echo esc_url( $src ); ?>" width="186" height="64" alt="<?php echo esc_attr( 'Boaters Choice ' . OYC_BC_YEAR . ' — Marinas.com' ); ?>" loading="lazy" decoding="async">
	</a>
	<?php
}

/**
 * Home page hero ribbon.
 */
function oyc_bc_hero_ribbon() {
	?>
	<a class="oyc-bc-ribbon" href="<?php echo esc_url( home_url( '/visitors/#boaters-choice' ) ); ?>">
		<?php echo oyc_bc_seal_img( 52 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<span class="oyc-bc-ribbon__text">
			<strong><?php echo esc_html( OYC_BC_YEAR ); ?> Boaters&#8217; Choice Award</strong>
			<span>Marinas.com, presented by Dockwa</span>
		</span>
	</a>
	<?php
}

/**
 * Full award card (Visitors page).
 */
function oyc_bc_card_html() {
	ob_start();
	?>
	<section id="boaters-choice" class="oyc-bc-card" aria-labelledby="oyc-bc-title">
		<?php echo oyc_bc_seal_img( 132 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="oyc-bc-card__body">
			<p class="oyc-bc-card__kicker">Award</p>
			<h2 id="oyc-bc-title" class="oyc-bc-card__title"><?php echo esc_html( OYC_BC_YEAR ); ?> Boaters&#8217; Choice Award</h2>
			<p>For the second year in a row, Orienta Yacht Club is proud to be named a <?php echo esc_html( OYC_BC_YEAR ); ?> Boaters&#8217; Choice marina by Marinas.com, presented by Dockwa. The award comes entirely from boater reviews, so thank you to every guest who stayed with us and shared their experience. See you on the water!</p>
			<p class="oyc-bc-card__cta"><a href="<?php echo esc_url( OYC_BC_DOCKWA_URL ); ?>" target="_blank" rel="noopener">Reserve on Dockwa</a></p>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Put the card above the first heading of the Visitors page.
 */
function oyc_bc_visitors_content( $content ) {
	if ( ! is_page( 'visitors' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( false !== strpos( $content, 'id="boaters-choice"' ) ) {
		return $content;
	}
	$card = oyc_bc_card_html();
	$pos  = stripos( $content, '<h2' );
	if ( false === $pos ) {
		return $card . $content;
	}
	return substr( $content, 0, $pos ) . $card . substr( $content, $pos );
}
add_filter( 'the_content', 'oyc_bc_visitors_content', 20 );
