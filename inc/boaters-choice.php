<?php
/**
 * 2026 Boaters' Choice Award (Marinas.com, presented by Dockwa).
 *
 * - Home page: a small award ribbon under the hero buttons, linking to /visitors/.
 * - Visitors page: an award card placed above the first heading of the page content.
 *
 * The badge is an inline SVG drawn here (no outside image), so it works on
 * staging and live and in light and dark mode.
 *
 * @package Orienta_Yacht_Club
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OYC_BC_YEAR', '2026' );
define( 'OYC_BC_DOCKWA_URL', 'https://dockwa.com/explore/destination/3gcrvl-orienta-yacht-club' );

/**
 * The round award seal (laurel ring + year).
 */
function oyc_bc_seal_svg( $size = 64 ) {
	$size  = (int) $size;
	$year  = esc_html( OYC_BC_YEAR );
	$leaf  = '';
	// Laurel leaves down the left and right edges (open at the top and bottom).
	for ( $i = 0; $i < 7; $i++ ) {
		$a = 125 + $i * 18; // 125°..233° = left side (SVG y points down)
		foreach ( array( $a, 180 - $a ) as $deg ) {
			$r    = deg2rad( $deg );
			$cx   = 50 + 39 * cos( $r );
			$cy   = 50 + 39 * sin( $r );
			$leaf .= sprintf(
				'<ellipse cx="%.1f" cy="%.1f" rx="2.6" ry="6" transform="rotate(%.0f %.1f %.1f)"/>',
				$cx, $cy, $deg + 90, $cx, $cy
			);
		}
	}
	return '<svg class="oyc-bc-seal" width="' . $size . '" height="' . $size . '" viewBox="0 0 100 100" role="img" aria-label="' . esc_attr( OYC_BC_YEAR . " Boaters' Choice Award" ) . '">'
		. '<circle cx="50" cy="50" r="47" class="oyc-bc-seal__ring"/>'
		. '<g class="oyc-bc-seal__leaf">' . $leaf . '</g>'
		. '<path class="oyc-bc-seal__star" d="M50 22l3.5 7.2 7.9 1.1-5.7 5.6 1.4 7.9L50 40.1l-7.1 3.7 1.4-7.9-5.7-5.6 7.9-1.1z"/>'
		. '<text x="50" y="60" text-anchor="middle" class="oyc-bc-seal__year">' . $year . '</text>'
		. '<text x="50" y="72" text-anchor="middle" class="oyc-bc-seal__label">BOATERS\'</text>'
		. '<text x="50" y="80" text-anchor="middle" class="oyc-bc-seal__label">CHOICE</text>'
		. '</svg>';
}

/**
 * Home page hero ribbon.
 */
function oyc_bc_hero_ribbon() {
	?>
	<a class="oyc-bc-ribbon" href="<?php echo esc_url( home_url( '/visitors/#boaters-choice' ) ); ?>">
		<?php echo oyc_bc_seal_svg( 44 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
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
		<?php echo oyc_bc_seal_svg( 96 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="oyc-bc-card__body">
			<p class="oyc-bc-card__kicker">Award</p>
			<h2 id="oyc-bc-title" class="oyc-bc-card__title"><?php echo esc_html( OYC_BC_YEAR ); ?> Boaters&#8217; Choice Award</h2>
			<p>Orienta Yacht Club is proud to be named a <?php echo esc_html( OYC_BC_YEAR ); ?> Boaters&#8217; Choice marina by Marinas.com, presented by Dockwa. The award comes entirely from boater reviews, so thank you to every guest who stayed with us and shared their experience. See you on the water!</p>
			<p class="oyc-bc-card__cta"><a href="<?php echo esc_url( OYC_BC_DOCKWA_URL ); ?>" target="_blank" rel="noopener">Reserve on Dockwa &#8599;</a></p>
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
