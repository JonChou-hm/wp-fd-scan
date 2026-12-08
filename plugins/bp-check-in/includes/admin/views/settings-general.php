<?php
/**
 * Settings tab: General.
 *
 * Ports the legacy admin/includes/bp-checkins-general-settings.php fields
 * 1:1 into the card panel. The form self-posts to the same admin page and
 * is handled by Bpchk_Admin::save_general_settings() — same nonce
 * (bpci_option_nonce), same submit sentinel (bpchk-submit-general-settings),
 * same $_POST field names, same option (bpchk_general_settings).
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

global $bpchk_globals;

// Read current values from the globals object (populated from the option)
// with safe fallbacks if globals is not yet initialised on the admin screen.
$bpchk_apikey         = isset( $bpchk_globals->apikey ) ? $bpchk_globals->apikey : ( isset( $settings['apikey'] ) ? $settings['apikey'] : '' );
$bpchk_tab_visibility = isset( $bpchk_globals->tab_visibility ) ? $bpchk_globals->tab_visibility : ( isset( $settings['tab_visibility'] ) ? $settings['tab_visibility'] : 1 );
$bpchk_tab_name       = isset( $bpchk_globals->tab_name ) ? $bpchk_globals->tab_name : ( isset( $settings['tab_name'] ) ? $settings['tab_name'] : 'Check-ins' );
$bpchk_enable_loc     = isset( $bpchk_globals->enable_location_field ) ? $bpchk_globals->enable_location_field : ( isset( $settings['enable_location_field'] ) ? $settings['enable_location_field'] : 1 );

$bpchk_verify_btn_style = empty( $bpchk_apikey ) ? 'display: none;' : '';
?>
<form method="post" action="" id="bpchk-general-settings-form">
	<input type="hidden" name="bpci_nonce" value="<?php echo esc_attr( wp_create_nonce( 'bpci_option_nonce' ) ); ?>">

	<div class="bpchk-card">
		<div class="bpchk-card__head">
			<p class="bpchk-card__title"><?php esc_html_e( 'Profile Check-ins Tab', 'bp-check-in' ); ?></p>
			<p class="bpchk-card__desc"><?php esc_html_e( 'Control the Check-ins tab that appears on each member profile.', 'bp-check-in' ); ?></p>
		</div>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show the Check-ins tab', 'bp-check-in' ); ?></th>
				<td>
					<label>
						<input type="checkbox" value="1" name="bpchk-tab-visibility" id="bpchk-tab-visibility" <?php checked( (string) $bpchk_tab_visibility, '1' ); ?>>
						<?php esc_html_e( 'Display the Check-ins tab on member profiles.', 'bp-check-in' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Tab label', 'bp-check-in' ); ?></th>
				<td>
					<input class="regular-text" type="text" value="<?php echo esc_attr( $bpchk_tab_name ); ?>" name="bpchk-tab-name" id="bpchk-tab-name" placeholder="<?php esc_attr_e( 'Check-ins', 'bp-check-in' ); ?>">
					<p class="description"><?php esc_html_e( 'Rename the Check-ins tab shown on member profiles.', 'bp-check-in' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Profile location field', 'bp-check-in' ); ?></th>
				<td>
					<label>
						<input type="checkbox" value="1" name="bpchk-enable-xprofile-field" id="bpchk-enable-xprofile-field" <?php checked( (string) $bpchk_enable_loc, '1' ); ?>>
						<?php esc_html_e( 'Show the Location field on the member profile.', 'bp-check-in' ); ?>
					</label>
				</td>
			</tr>
		</table>
	</div>

	<div class="bpchk-card">
		<div class="bpchk-card__head">
			<p class="bpchk-card__title"><?php esc_html_e( 'Google Maps API Key', 'bp-check-in' ); ?></p>
			<p class="bpchk-card__desc"><?php esc_html_e( 'Google requires an API key for check-in location lookups and maps to work.', 'bp-check-in' ); ?></p>
		</div>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'API key', 'bp-check-in' ); ?></th>
				<td>
					<input class="regular-text" type="text" value="<?php echo esc_attr( $bpchk_apikey ); ?>" name="bpchk-api-key" id="bpchk-api-key" placeholder="<?php esc_attr_e( 'API Key', 'bp-check-in' ); ?>">
					<button type="button" class="bpchk-btn bpchk-btn-secondary" style="<?php echo esc_attr( $bpchk_verify_btn_style ); ?>" id="bpchk-verify-apikey"><?php esc_html_e( 'Verify', 'bp-check-in' ); ?></button>
					<div class="bpchk-notice-wrapper" aria-live="polite"></div>
					<p class="description">
						<a href="https://wbcomdesigns.com/create-a-google-map-api-key/" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'How to get a Google Maps API key', 'bp-check-in' ); ?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'bp-check-in' ); ?></span>
						</a>
					</p>
				</td>
			</tr>
		</table>
	</div>

	<div class="bpchk-card">
		<div class="bpchk-save-bar">
			<?php submit_button( __( 'Save Settings', 'bp-check-in' ), 'primary bpchk-btn bpchk-btn-primary', 'bpchk-submit-general-settings', false ); ?>
		</div>
	</div>
</form>
