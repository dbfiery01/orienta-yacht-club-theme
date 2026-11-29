<?php
/**
 * Template Name: Winter Storage Photos
 * Members-only gallery of winter wet storage photos and the deicer video, by
 * Robert Leviton. Renders for a Page with slug "winter-storage-photos", or at
 * /winter-storage-photos/ with no Page (fallback in inc/winter-storage-photos.php).
 * Linked from Member Documents and from the Winter Storage Guidelines page.
 *
 * @package Orienta_Yacht_Club
 */

// Members only: send guests to login, returning here afterward.
if ( ! is_user_logged_in() ) {
	wp_redirect( add_query_arg( 'oyc_members_only', '1', wp_login_url( oyc_wsp_url() ) ) );
	exit;
}
// Signed in but not yet approved by an officer: same stop as other members-only pages.
if ( function_exists( 'oyc_user_may_view_members_content' ) && ! oyc_user_may_view_members_content() ) {
	wp_die(
		'<h1>' . esc_html__( 'Your login is awaiting approval', 'orienta-yacht-club' ) . '</h1>'
		. '<p>' . esc_html__( 'Thanks for signing up. A club officer still needs to confirm your membership before the members’ area opens up. You will get an email as soon as that is done.', 'orienta-yacht-club' ) . '</p>'
		. '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Return to the Orienta Yacht Club home page', 'orienta-yacht-club' ) . '</a></p>',
		esc_html__( 'Awaiting approval', 'orienta-yacht-club' ),
		array( 'response' => 403 )
	);
}

get_header();

$wsp_photos = oyc_wsp_photos();
$wsp_groups = array(
	'recent'  => __( 'Winter 2025–26', 'orienta-yacht-club' ),
	'earlier' => __( 'Earlier winters', 'orienta-yacht-club' ),
);
$wsp_video  = 'video/deicer-2026-02-01.mp4';
$wsp_has_video = file_exists( get_template_directory() . '/assets/winter-storage/' . $wsp_video );
?>

<div class="page-hero">
	<div class="container">
		<p class="page-hero-eyebrow"><?php esc_html_e( 'Members only', 'orienta-yacht-club' ); ?></p>
		<h1 class="page-hero-title"><?php esc_html_e( 'Wintering Afloat in Photos', 'orienta-yacht-club' ); ?></h1>
		<p class="page-hero-sub"><?php esc_html_e( 'What winter wet storage looks like at Orienta: snow on the docks, ice on the harbor, and open water around the boats.', 'orienta-yacht-club' ); ?></p>
	</div>
</div>

<section class="section">
	<div class="container page-content ws-page wsp-page" id="winter">

		<p class="wsp-intro">
			<?php
			printf(
				/* translators: %s: link to the Winter Storage Guidelines page */
				esc_html__( 'Photos and video by Robert Leviton. Tap any photo to see it full size. For how to prepare your boat, see the %s.', 'orienta-yacht-club' ),
				'<a href="' . esc_url( function_exists( 'oyc_ws_url' ) ? oyc_ws_url() : home_url( '/winter-storage-guidelines/' ) ) . '">' . esc_html__( 'Winter Storage Guidelines', 'orienta-yacht-club' ) . '</a>'
			);
			?>
		</p>

		<?php if ( $wsp_has_video ) : ?>
		<section class="ws-block" id="wsp-video">
			<h2><?php esc_html_e( 'The deicer at work', 'orienta-yacht-club' ); ?></h2>
			<figure class="wsp-video">
				<?php // Smush opt-out (no-lazyload/skip-lazy) on the poster too. ?>
				<video class="wsp-video__player no-lazyload skip-lazy" controls playsinline preload="none" width="1280" height="576"
					poster="<?php echo esc_url( oyc_wsp_asset( 'video/deicer-2026-02-01.jpg' ) ); ?>">
					<source src="<?php echo esc_url( oyc_wsp_asset( $wsp_video ) ); ?>" type="video/mp4">
				</video>
				<figcaption><?php echo '<span class="wsp-date">' . esc_html__( 'Feb 1, 2026', 'orienta-yacht-club' ) . '</span> - ' . esc_html__( 'With the harbor frozen solid, the deicers keep a pool of open water moving along the docks', 'orienta-yacht-club' ); ?></figcaption>
			</figure>
		</section>
		<?php endif; ?>

		<?php foreach ( $wsp_groups as $key => $heading ) : ?>
		<section class="ws-block" id="wsp-<?php echo esc_attr( $key ); ?>">
			<h2><?php echo esc_html( $heading ); ?></h2>
			<div class="wsp-grid">
				<?php foreach ( $wsp_photos[ $key ] as $p ) :
					$wide = $p['w'] > $p['h'];
					?>
					<figure class="wsp-item<?php echo $wide ? ' wsp-item--wide' : ''; ?>">
						<a class="wsp-item__link" href="<?php echo esc_url( oyc_wsp_asset( 'photos/' . $p['file'] . '.jpg' ) ); ?>"
							data-wsp-full data-date="<?php echo esc_attr( $p['date'] ); ?>" data-caption="<?php echo esc_attr( $p['caption'] ); ?>">
							<?php // no-lazyload/skip-lazy: Smush lazy-load leaves theme images blank. ?>
							<img src="<?php echo esc_url( oyc_wsp_asset( 'photos/' . $p['file'] . '-sm.jpg' ) ); ?>"
								width="<?php echo (int) round( $p['w'] / 2 ); ?>" height="<?php echo (int) round( $p['h'] / 2 ); ?>"
								loading="lazy" decoding="async" class="no-lazyload skip-lazy"
								alt="<?php echo esc_attr( $p['caption'] ); ?>">
						</a>
						<figcaption><span class="wsp-date"><?php echo esc_html( $p['date'] ); ?></span> - <?php echo esc_html( $p['caption'] ); ?></figcaption>
					</figure>
				<?php endforeach; ?>
			</div>
		</section>
		<?php endforeach; ?>

	</div>
</section>

<?php get_footer(); ?>
