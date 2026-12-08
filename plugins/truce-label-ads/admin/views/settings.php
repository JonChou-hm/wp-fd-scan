<?php
/**
 * Admin view: global settings.
 *
 * @package TruceLabelAds
 * @var TLAds_Admin $admin
 * @var array       $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial; these variables are scoped to the including admin controller method, not the global namespace.

$form_url      = $admin->page_url( TLAds_Admin::SLUG_SETTINGS );
$insertion_on  = (int) TLAds_Settings::global_get( 'insertion_enabled', 1 );
$default_label = (string) TLAds_Settings::global_get( 'default_label', '' );
?>

<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="tlads-form">
	<?php wp_nonce_field( 'tlads_save_settings' ); ?>
	<input type="hidden" name="tlads_save" value="settings" />

	<div class="tlads-editbar">
		<div class="tlads-editbar-left">
			<span class="dashicons dashicons-admin-generic"></span>
			<strong class="tlads-editbar-heading"><?php esc_html_e( 'Settings', 'truce-label-ads' ); ?></strong>
		</div>
		<div class="tlads-editbar-right">
			<button type="submit" class="button button-primary button-hero"><span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save settings', 'truce-label-ads' ); ?></button>
		</div>
	</div>

	<div class="tlads-grid">
		<div class="tlads-col-main">

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'Automatic placement', 'truce-label-ads' ); ?></h3>

				<div class="tlads-field">
					<label class="tlads-switch">
						<input type="checkbox" name="settings[insertion_enabled]" value="1" <?php checked( $insertion_on, 1 ); ?> />
						<span class="tlads-switch-track"><span class="tlads-switch-knob"></span></span>
						<span><?php esc_html_e( 'Enable automatic ad placement', 'truce-label-ads' ); ?></span>
					</label>
					<p class="tlads-help"><?php esc_html_e( 'Master switch for ad units set to Before/After content, After paragraph, Header or Footer. Turn this off to instantly pause all automatic ads without changing each unit. Manual shortcodes and widgets are not affected.', 'truce-label-ads' ); ?></p>
				</div>
			</section>

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-tag"></span> <?php esc_html_e( 'Defaults', 'truce-label-ads' ); ?></h3>

				<div class="tlads-field">
					<label for="tlads-default-label"><?php esc_html_e( 'Default label above ads', 'truce-label-ads' ); ?></label>
					<input type="text" id="tlads-default-label" name="settings[default_label]" value="<?php echo esc_attr( $default_label ); ?>" placeholder="<?php esc_attr_e( 'e.g. Advertisement', 'truce-label-ads' ); ?>" class="regular-text" />
					<p class="tlads-help"><?php esc_html_e( 'Optional. A small label shown above ads that do not set their own label. Many ad networks recommend an “Advertisement” label for transparency. Leave blank for none.', 'truce-label-ads' ); ?></p>
				</div>
			</section>

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-shield-alt"></span> <?php esc_html_e( 'Privacy &amp; safety', 'truce-label-ads' ); ?></h3>
				<p class="tlads-sub"><?php esc_html_e( 'This plugin does not collect, store, or transmit any personal data to us. It saves only the ad settings you enter, in your own database. Ads are built from fixed, vetted templates using the IDs you provide — you never paste raw ad code, and the plugin never sends your data anywhere.', 'truce-label-ads' ); ?></p>
			</section>

		</div>

		<div class="tlads-col-side">
			<div class="tlads-promo">
				<div class="tlads-promo-icon dashicons dashicons-video-alt3"></div>
				<div class="tlads-promo-body">
					<strong><?php esc_html_e( 'Monetize your videos with VAST ads', 'truce-label-ads' ); ?></strong>
					<p><?php esc_html_e( 'Truce Label Video Player plays your videos with VAST pre-roll, mid-roll, and post-roll ads — and you control the mid-roll intervals. A premium upgrade for serious video monetization.', 'truce-label-ads' ); ?></p>
				</div>
				<a class="tlads-promo-cta" href="https://checkout.freemius.com/plugin/31537/plan/51775/?trial=paid" target="_blank" rel="noopener">
					<?php esc_html_e( 'Start free trial', 'truce-label-ads' ); ?> <span class="dashicons dashicons-external"></span>
				</a>
			</div>

			<section class="tlads-panel">
				<h3 class="tlads-section-title"><span class="dashicons dashicons-editor-help"></span> <?php esc_html_e( 'Getting started', 'truce-label-ads' ); ?></h3>
				<ol class="tlads-steps">
					<li><?php esc_html_e( 'Go to Ad Units and click “Add Ad Unit”.', 'truce-label-ads' ); ?></li>
					<li><?php esc_html_e( 'Pick your ad network and enter your IDs.', 'truce-label-ads' ); ?></li>
					<li><?php esc_html_e( 'Choose where the ad shows, then enable it.', 'truce-label-ads' ); ?></li>
				</ol>
			</section>
		</div>
	</div>
</form>
