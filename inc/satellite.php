<?php
/**
 * Satellite photo layer on the chart plotter (v1.7.546).
 *
 * Brad 2027-01-01: "can google earth images be incorporated? for Bermuda".
 * Google's terms don't allow its imagery in another map, so the layer uses:
 *   - Esri World Imagery (high-resolution aerial/satellite photos) when an
 *     ArcGIS Location Platform API key is saved below. Esri's terms require the
 *     key-based basemap service (ibasemaps-api.arcgis.com) and the credit line
 *     "Esri, Maxar, Earthstar Geographics, and the GIS User Community".
 *   - Otherwise EOX "Sentinel-2 cloudless 2024" (10 m, CC BY-NC-SA 4.0: free for
 *     non-commercial sites like the club's, with its attribution). No key needed.
 * The key is sent to browsers inside tile URLs (that is how Esri keys work), so
 * restrict it to the site's domains in the ArcGIS dashboard.
 *
 * @package Orienta_Yacht_Club
 */

defined( 'ABSPATH' ) || exit;

function oyc_sat_esri_key() {
	if ( defined( 'OYC_ESRI_KEY' ) && OYC_ESRI_KEY ) {
		return (string) OYC_ESRI_KEY;
	}
	return trim( (string) get_option( 'oyc_esri_api_key', '' ) );
}

add_action( 'admin_menu', function () {
	add_options_page( 'Satellite photos', 'Satellite photos', 'manage_options', 'oyc-satellite', 'oyc_sat_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'oyc_satellite', 'oyc_esri_api_key', array(
		'type'              => 'string',
		'sanitize_callback' => function ( $v ) {
			$v = trim( sanitize_text_field( (string) $v ) );
			if ( '' === $v ) {   // blank submit keeps the saved key
				return get_option( 'oyc_esri_api_key', '' );
			}
			return $v;
		},
	) );
} );

function oyc_sat_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['oyc_sat_clear'] ) && check_admin_referer( 'oyc_sat_clear' ) ) {
		delete_option( 'oyc_esri_api_key' );
		echo '<div class="notice notice-success"><p>Key removed. The Satellite layer now uses Sentinel-2 (10 m).</p></div>';
	}
	$has = '' !== oyc_sat_esri_key();
	?>
	<div class="wrap">
		<h1>Satellite photos</h1>
		<p>The chart's <b>Satellite</b> switch (Layers &rsaquo; Chart &amp; places) shows a photo under the soundings, buoys and pins.</p>
		<p><b>Now using:</b> <?php echo $has ? 'Esri World Imagery (high resolution, reefs and sand channels visible).' : 'Sentinel-2 cloudless 2024 by EOX (10 m detail; reefs show as colour, not individual coral heads).'; ?></p>
		<p>For the sharper Esri photos: create a free account at <a href="https://location.arcgis.com/sign-up/" target="_blank" rel="noopener">ArcGIS Location Platform</a>, open <b>Developer credentials</b> &rsaquo; <b>New API key</b>, tick the <b>Basemaps</b> privilege, add <code>https://orientayachtclub.com</code> and <code>https://staging.orientayachtclub.com</code> as allowed referrers, and paste the key below. The free tier covers 2 million tiles a month.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'oyc_satellite' ); ?>
			<table class="form-table" role="presentation"><tr>
				<th scope="row"><label for="oyc_esri_api_key">ArcGIS API key</label></th>
				<td>
					<input type="password" id="oyc_esri_api_key" name="oyc_esri_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo $has ? esc_attr( 'Saved. Paste a new key to replace it' ) : ''; ?>">
					<?php if ( defined( 'OYC_ESRI_KEY' ) && OYC_ESRI_KEY ) : ?><p class="description">A key is set in wp-config.php (OYC_ESRI_KEY) and is used instead.</p><?php endif; ?>
				</td>
			</tr></table>
			<?php submit_button( 'Save key' ); ?>
		</form>
		<?php if ( $has ) : ?>
			<form method="post">
				<?php wp_nonce_field( 'oyc_sat_clear' ); ?>
				<p><button type="submit" name="oyc_sat_clear" value="1" class="button-link-delete" onclick="return confirm('Remove the ArcGIS key?');">Remove key</button></p>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
