<?php
/**
 * Template Name: Member Dashboard
 * Members-only landing page after login.
 *
 * @package Orienta_Yacht_Club
 */

// Redirect guests to login
if ( ! is_user_logged_in() ) {
	wp_redirect( wp_login_url( get_permalink() ) );
	exit;
}

$user       = wp_get_current_user();
$first_name = $user->first_name ? $user->first_name : $user->display_name;

$hour = (int) current_time( 'H' );
if ( $hour < 12 ) {
	$greeting = __( 'Good Morning,', 'orienta-yacht-club' );
} elseif ( $hour < 18 ) {
	$greeting = __( 'Good Afternoon,', 'orienta-yacht-club' );
} else {
	$greeting = __( 'Good Evening,', 'orienta-yacht-club' );
}

get_header();
?>

<div class="page-hero page-hero--dashboard">
	<div class="container">
		<p class="page-hero-eyebrow"><?php echo esc_html( $greeting ); ?></p>
		<h1 class="page-hero-title"><?php echo esc_html( $first_name ); ?></h1>
	</div>
</div>

<section class="section dashboard-section">
	<div class="container">

		<div class="dashboard-layout">

			<div class="dashboard-main">

				<!-- Member documents -->
				<h2 class="dashboard-heading"><?php esc_html_e( 'Member Documents', 'orienta-yacht-club' ); ?></h2>
				<div class="dashboard-grid dashboard-grid--docs">
					<?php
					$dash_docs = array(
						array( 'url' => home_url( '/slip-waiting-list/' ),             'label' => __( 'Slip Waiting List', 'orienta-yacht-club' ) ),
						array( 'url' => home_url( '/dock-assignments/' ),              'label' => __( 'Dock Assignments', 'orienta-yacht-club' ) ),
						array( 'url' => home_url( '/constitution-and-bylaws-2026/' ),  'label' => __( 'Constitution & Bylaws 2026', 'orienta-yacht-club' ) ),
						array( 'url' => home_url( '/member-guidelines/' ),             'label' => __( 'Member Guidelines', 'orienta-yacht-club' ) ),
						array( 'url' => home_url( '/member-rental-agreement/' ),       'label' => __( 'Club Rental Agreement', 'orienta-yacht-club' ) ),
						array( 'url' => function_exists( 'oyc_ws_url' ) ? oyc_ws_url() : home_url( '/winter-storage-guidelines/' ), 'label' => __( 'Winter Storage Guidelines', 'orienta-yacht-club' ) ),
						array( 'url' => function_exists( 'oyc_wsp_url' ) ? oyc_wsp_url() : home_url( '/winter-storage-photos/' ), 'label' => __( 'Winter Storage Photos', 'orienta-yacht-club' ) ),
					);
					foreach ( $dash_docs as $doc ) {
						printf(
							'<a href="%1$s" class="dash-card dash-card--doc">%2$s<span class="dash-card__label">%3$s</span></a>',
							esc_url( $doc['url'] ),
							oyc_dash_icon(),
							esc_html( $doc['label'] )
						);
					}
					?>
				</div>

				<!-- Quick links grid -->
				<h2 class="dashboard-heading"><?php esc_html_e( 'Quick Links', 'orienta-yacht-club' ); ?></h2>
				<?php
				$dash_links = array(
					array( 'url' => 'https://www.youtube.com/channel/UCHLv9eaM0QjbaGQaBcg6vsA/streams', 'label' => __( 'Live Harbor Cameras', 'orienta-yacht-club' ), 'external' => true ),
					array( 'url' => home_url( '/reciprocity-list/' ),     'label' => __( 'Reciprocity List', 'orienta-yacht-club' ) ),
					array( 'url' => home_url( '/fleet-roster/' ),         'label' => __( 'Fleet Roster', 'orienta-yacht-club' ) ),
					array( 'url' => home_url( '/2026-fee-schedule/' ),    'label' => __( 'Fee Schedule', 'orienta-yacht-club' ) ),
					array( 'url' => 'https://lisicos.uconn.edu/',         'label' => __( 'My Sound', 'orienta-yacht-club' ), 'external' => true ),
				);
				// Quick Links: 5 cards per row.
				$oyc_render_dash = function ( $links ) {
					foreach ( $links as $link ) {
						$ext = ! empty( $link['external'] );
						printf(
							'<a href="%1$s" class="dash-card"%2$s>%3$s<span class="dash-card__label">%4$s</span></a>',
							esc_url( $link['url'] ),
							$ext ? ' target="_blank" rel="noopener"' : '',
							oyc_dash_thumb( $link['url'] ),
							esc_html( $link['label'] )
						);
					}
				};
				?>
				<div class="dashboard-grid dash-qrow dash-qrow--5"><?php $oyc_render_dash( $dash_links ); ?></div>

				<!-- Bulletin Board: newest For Sale / Wanted posts; the whole panel links to the board -->
				<?php if ( function_exists( 'oyc_bb_dashboard_panel' ) ) { oyc_bb_dashboard_panel(); } ?>

				<!-- Racing: next race; the whole panel links to /racing/ -->
				<?php if ( function_exists( 'oyc_race_dashboard_panel' ) ) { oyc_race_dashboard_panel(); } ?>

			</div><!-- .dashboard-main -->

			<aside class="dashboard-side">

				<?php if ( current_user_can( 'oyc_access_officer_area' ) && function_exists( 'oyc_officer_subsections' ) ) : ?>
					<div class="dashboard-officer">
						<h2 class="dashboard-heading"><?php esc_html_e( 'Administration', 'orienta-yacht-club' ); ?></h2>
						<p class="dashboard-officer__intro">
							<?php esc_html_e( 'Club administration. Only officers see this.', 'orienta-yacht-club' ); ?>
						</p>
						<ul class="dashboard-officer__links">
							<?php foreach ( oyc_officer_subsections() as $oyc_section ) : ?>
								<li>
									<a href="<?php echo esc_url( $oyc_section['url'] ); ?>">
										<?php echo esc_html( $oyc_section['label'] ); ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
						<a class="btn btn-primary dashboard-officer__cta"
						   href="<?php echo esc_url( oyc_officer_page_url( 'page-officers.php', 'officers' ) ); ?>">
							<?php esc_html_e( 'Officer Hub', 'orienta-yacht-club' ); ?>
						</a>
					</div>
				<?php endif; ?>

				<div class="dashboard-account">
					<h2 class="dashboard-heading"><?php esc_html_e( 'Your Account', 'orienta-yacht-club' ); ?></h2>
					<div class="dashboard-account-row">
						<div class="dashboard-account-info">
							<p><strong><?php esc_html_e( 'Name', 'orienta-yacht-club' ); ?>:</strong> <?php echo esc_html( $user->display_name ); ?></p>
							<p><strong><?php esc_html_e( 'Email', 'orienta-yacht-club' ); ?>:</strong> <?php echo esc_html( $user->user_email ); ?></p>
							<?php
							// True membership start when an officer has set it (the account's
							// user_registered only records when the WordPress login was created,
							// which for migrated members is years after they actually joined).
							$oyc_since_txt = oyc_member_since_text( $user, true );
							?>
							<?php if ( '' !== $oyc_since_txt ) : ?>
								<p><strong><?php esc_html_e( 'Member since', 'orienta-yacht-club' ); ?>:</strong> <?php echo esc_html( $oyc_since_txt ); ?></p>
							<?php endif; ?>
							<?php $oyc_num = (string) get_user_meta( $user->ID, 'oyc_member_number', true ); if ( '' !== $oyc_num ) : ?>
								<p><strong><?php esc_html_e( 'Member No.', 'orienta-yacht-club' ); ?>:</strong> <?php echo esc_html( $oyc_num ); ?></p>
							<?php endif; ?>
						</div>
						<div class="dashboard-account-actions">
							<?php if ( function_exists( 'oyc_card_url' ) ) : ?>
								<a class="btn btn-primary" href="<?php echo esc_url( oyc_card_url() ); ?>"><?php esc_html_e( 'My Membership Card', 'orienta-yacht-club' ); ?></a>
							<?php endif; ?>
							<a class="btn btn-primary" href="<?php echo esc_url( home_url( '/edit-profile/' ) ); ?>"><?php esc_html_e( 'Edit Profile', 'orienta-yacht-club' ); ?></a>
							<a class="btn btn-ghost" href="<?php echo esc_url( oyc_logout_here_url() ); ?>"><?php esc_html_e( 'Log Out', 'orienta-yacht-club' ); ?></a>
						</div>
					</div>
				</div>
			</aside>

		</div><!-- .dashboard-layout -->

		<!-- Member Photos -->
		<div class="dashboard-photos">
			<?php oyc_photo_thumbs(); ?>
		</div>

		<!-- Club Videos -->
		<div class="dashboard-videos">
			<?php oyc_video_thumbs(); ?>
		</div>

	</div>
</section>

<?php get_footer(); ?>
