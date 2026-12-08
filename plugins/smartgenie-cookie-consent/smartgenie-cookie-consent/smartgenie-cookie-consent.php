<?php
/**
 * Plugin Name:       SmartGenie Cookie Consent
 * Plugin URI:        https://www.smartgenie.co.uk/smartconsent
 * Description:       Adds the SmartGenie Cookie Consent banner to your site with your free site ID. Works with the WP Consent API and WooCommerce.
 * Version:           1.0.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            SmartGenie Ltd
 * Author URI:        https://www.smartgenie.co.uk
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smartgenie-cookie-consent
 *
 * @package SmartConsent
 */

defined( 'ABSPATH' ) || exit;

const SMARTCONSENT_OPTION = 'smartconsent_site_id';
const SMARTCONSENT_POWERED_BY = 'smartconsent_powered_by';
const SMARTCONSENT_SCRIPT = 'https://cdn.smartgenie.co.uk/v1/smartconsent.min.js';
const SMARTCONSENT_REGISTER_PENDING = 'smartconsent_register_pending';
const SMARTCONSENT_REGISTER_HOOK = 'smartconsent_register_retry';
const SMARTCONSENT_REGISTER_MAX_TRIES = 5;

require_once __DIR__ . '/records.php';
register_activation_hook( __FILE__, 'smartconsent_activate' );

// Tell the WP Consent API that this plugin manages consent. Harmless when that plugin is not installed.
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );
// SmartConsent is opt-in until the visitor chooses (the engine's strictest default).
add_filter(
	'wp_get_consent_type',
	function () {
		return 'optin';
	}
);

/**
 * A site ID is letters, digits, "-" and "_", at most 64 characters.
 *
 * @param mixed $value Raw value.
 * @return string Valid ID, or an empty string.
 */
function smartconsent_sanitize_site_id( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $value ) ? $value : '';
}

/**
 * The "Show Powered by SmartGenie?" answer: "yes", "no", or empty when the site owner has not chosen.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function smartconsent_sanitize_powered_by( $value ) {
	return ( 'yes' === $value || 'no' === $value ) ? $value : '';
}

/**
 * Runs on every save of the site ID (changed or not): queues the registration of this site with SmartGenie as a WP-Cron
 * event, so saving never waits on the API and never depends on it.
 *
 * @param mixed $value The site ID being saved.
 * @return mixed The same value.
 */
function smartconsent_queue_registration( $value ) {
	if ( '' !== smartconsent_sanitize_site_id( $value ) ) {
		update_option( SMARTCONSENT_REGISTER_PENDING, 0, false );
		wp_schedule_single_event( time(), SMARTCONSENT_REGISTER_HOOK );
	}
	return $value;
}
add_filter( 'pre_update_option_' . SMARTCONSENT_OPTION, 'smartconsent_queue_registration' );

/**
 * Tells SmartGenie this site's ID and home address so it can confirm a WordPress install. Stops once SmartGenie answers
 * that it published the site's settings; otherwise tries again in an hour, at most 5 tries in all.
 */
function smartconsent_register_site() {
	$site_id = smartconsent_sanitize_site_id( get_option( SMARTCONSENT_OPTION, '' ) );
	if ( '' === $site_id || false === get_option( SMARTCONSENT_REGISTER_PENDING, false ) ) {
		delete_option( SMARTCONSENT_REGISTER_PENDING );
		return;
	}

	$response = wp_remote_post(
		'https://api.smartgenie.co.uk/api/v1/sites/' . rawurlencode( $site_id ) . '/wordpress-plugin',
		array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'home_url' => home_url() ) ),
		)
	);
	$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	$done = ! is_wp_error( $response )
		&& 2 === (int) ( (int) wp_remote_retrieve_response_code( $response ) / 100 )
		&& is_array( $body )
		&& true === ( $body['published'] ?? null );

	$tries = (int) get_option( SMARTCONSENT_REGISTER_PENDING, 0 ) + 1;
	if ( $done || $tries >= SMARTCONSENT_REGISTER_MAX_TRIES ) {
		delete_option( SMARTCONSENT_REGISTER_PENDING );
		return;
	}
	update_option( SMARTCONSENT_REGISTER_PENDING, $tries, false );
	wp_schedule_single_event( time() + HOUR_IN_SECONDS, SMARTCONSENT_REGISTER_HOOK );
}
add_action( SMARTCONSENT_REGISTER_HOOK, 'smartconsent_register_site' );

/**
 * Prints the SmartConsent tag first in the page head.
 */
function smartconsent_print_tag() {
	$site_id = smartconsent_sanitize_site_id( get_option( SMARTCONSENT_OPTION, '' ) );
	if ( '' === $site_id ) {
		return;
	}

	$defaults = <<<'JS'
window.dataLayer = window.dataLayer || [];
window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
window.gtag('consent', 'default', {
  ad_storage: 'denied',
  ad_user_data: 'denied',
  ad_personalization: 'denied',
  analytics_storage: 'denied',
  functionality_storage: 'denied',
  personalization_storage: 'denied',
  security_storage: 'granted',
  wait_for_update: 500
});
window.smartconsent = window.smartconsent || function () { (window.smartconsent.q = window.smartconsent.q || []).push(arguments); };
JS;
	wp_print_inline_script_tag( $defaults );

	// Guideline 10: only the owner's Yes permits the credit, even in safe mode or on a staging host.
	$attribution = 'yes' === get_option( SMARTCONSENT_POWERED_BY, '' ) ? 'true' : 'false';
	wp_print_inline_script_tag(
		'window.SmartConsentConfig = window.SmartConsentConfig || {}; window.SmartConsentConfig.platform = "wordpress-plugin"; window.SmartConsentConfig.attribution = ' . $attribution . ';'
	);

	// Keep consent records on this site unless the site owner chose to send them to SmartGenie: the engine posts each
	// choice to this site's own REST route (BRIEF-108). Relative, so a www or http difference cannot make it cross-site.
	if ( 'site' === smartconsent_records_mode() ) {
		wp_print_inline_script_tag(
			'window.SmartConsentConfig = window.SmartConsentConfig || {}; window.SmartConsentConfig.recordsEndpoint = ' . wp_json_encode( wp_make_link_relative( rest_url( 'smartconsent/v1/records' ) ) ) . ';'
		);
	}

	// Pass each choice on to the WP Consent API (WooCommerce extensions read it). Skipped when it is not installed.
	// Printed before the engine tag so its listener exists when the engine starts, even if the engine fires at once
	// (for example when it applies the visitor's Global Privacy Control signal).
	$bridge = <<<'JS'
(function () {
  var map = { analytics: ['statistics'], marketing: ['marketing'], functional: ['functional', 'preferences'] };
  var last = null;
  function apply() {
    if (!last || typeof window.wp_set_consent !== 'function') { return; }
    Object.keys(map).forEach(function (key) {
      map[key].forEach(function (category) { window.wp_set_consent(category, last[key] === true ? 'allow' : 'deny'); });
    });
  }
  window.addEventListener('smartconsent:update', function (e) {
    if (e.detail && e.detail.categories) { last = e.detail.categories; apply(); }
  });
  // The WP Consent API script loads in the footer: a choice made before it is ready is applied once the page has loaded.
  window.addEventListener('load', apply);
  // Returning visitors: the engine fires no event when it restores a saved choice, so ask it for its validated state
  // for up to about 10 seconds (it answers null until it has started). A choice made meanwhile wins. If it never
  // reports a valid choice, deny everything so an older WP Consent API cookie cannot outlive the engine's own state.
  var tries = 0;
  var timer = window.setInterval(function () {
    var api = window.SmartConsent;
    var state = api && typeof api.getConsent === 'function' ? api.getConsent() : null;
    tries += 1;
    if (!last && state && state.categories) { last = state.categories; apply(); }
    if (last || tries >= 40) {
      window.clearInterval(timer);
      if (!last) { last = { analytics: false, marketing: false, functional: false }; apply(); }
    }
  }, 250);
})();
JS;
	wp_print_inline_script_tag( $bridge );

	// No async or defer: the engine runs before the trackers below it in the head (CR-035).
	$tag = array(
		'src'          => SMARTCONSENT_SCRIPT,
		'data-site-id' => $site_id,
	);
	// The same address on the tag, so a page that blocks inline scripts or a theme that replaces the config object
	// still keeps records on this site.
	if ( 'site' === smartconsent_records_mode() ) {
		$tag['data-records-endpoint'] = wp_make_link_relative( rest_url( 'smartconsent/v1/records' ) );
	}
	wp_print_script_tag( $tag );
}
add_action( 'wp_head', 'smartconsent_print_tag', 1 );

/**
 * Settings page: Settings > SmartGenie Cookie Consent.
 */
function smartconsent_register_settings() {
	register_setting(
		'smartconsent',
		SMARTCONSENT_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'smartconsent_sanitize_site_id',
			'default'           => '',
		)
	);
}
add_action( 'admin_init', 'smartconsent_register_settings' );

/**
 * Registers the "Powered by" choice.
 */
function smartconsent_register_powered_by() {
	register_setting(
		'smartconsent',
		SMARTCONSENT_POWERED_BY,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'smartconsent_sanitize_powered_by',
			'default'           => '',
		)
	);
}
add_action( 'admin_init', 'smartconsent_register_powered_by' );

/**
 * Adds the settings page to the admin menu.
 */
function smartconsent_add_menu() {
	add_options_page(
		__( 'SmartGenie Cookie Consent', 'smartgenie-cookie-consent' ),
		__( 'SmartGenie Cookie Consent', 'smartgenie-cookie-consent' ),
		'manage_options',
		'smartconsent',
		'smartconsent_render_page'
	);
}
add_action( 'admin_menu', 'smartconsent_add_menu' );

/**
 * Renders the settings page. The Settings API supplies the nonce and saves through options.php.
 */
function smartconsent_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tab = isset( $_GET['tab'] ) && 'records' === $_GET['tab'] ? 'records' : 'settings';
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<h2 class="nav-tab-wrapper">
			<a class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'options-general.php?page=smartconsent' ) ); ?>"><?php esc_html_e( 'Settings', 'smartgenie-cookie-consent' ); ?></a>
			<a class="nav-tab <?php echo 'records' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'options-general.php?page=smartconsent&tab=records' ) ); ?>"><?php esc_html_e( 'Consent records', 'smartgenie-cookie-consent' ); ?></a>
		</h2>
		<?php if ( 'records' === $tab ) : ?>
			<?php smartconsent_render_records_tab(); ?>
		</div>
		<?php return; ?>
		<?php endif; ?>
		<form action="options.php" method="post">
			<?php settings_fields( 'smartconsent' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="smartconsent_site_id"><?php esc_html_e( 'Site ID', 'smartgenie-cookie-consent' ); ?></label></th>
					<td>
						<input type="text" id="smartconsent_site_id" name="<?php echo esc_attr( SMARTCONSENT_OPTION ); ?>" value="<?php echo esc_attr( get_option( SMARTCONSENT_OPTION, '' ) ); ?>" class="regular-text" maxlength="64" pattern="[A-Za-z0-9_\-]{1,64}" />
						<p class="description">
							<?php esc_html_e( 'Letters, digits, "-" and "_" only.', 'smartgenie-cookie-consent' ); ?>
							<a href="https://www.smartgenie.co.uk/smartconsent/scanner" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get your free site ID', 'smartgenie-cookie-consent' ); ?></a>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Show Powered by SmartGenie?', 'smartgenie-cookie-consent' ); ?></th>
					<td>
						<?php $powered_by = get_option( SMARTCONSENT_POWERED_BY, '' ); ?>
						<fieldset>
							<label><input type="radio" name="<?php echo esc_attr( SMARTCONSENT_POWERED_BY ); ?>" value="yes" <?php checked( 'yes', $powered_by ); ?> /> <?php esc_html_e( 'Yes', 'smartgenie-cookie-consent' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( SMARTCONSENT_POWERED_BY ); ?>" value="no" <?php checked( 'no', $powered_by ); ?> /> <?php esc_html_e( 'No', 'smartgenie-cookie-consent' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'It helps keep SmartGenie Cookie Consent free. The link shows only if you choose Yes.', 'smartgenie-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Consent records', 'smartgenie-cookie-consent' ); ?></th>
					<td>
						<?php $records_mode = smartconsent_records_mode(); ?>
						<fieldset>
							<label><input type="radio" name="<?php echo esc_attr( SMARTCONSENT_RECORDS_MODE ); ?>" value="site" <?php checked( 'site', $records_mode ); ?> /> <?php esc_html_e( 'Keep records on this site', 'smartgenie-cookie-consent' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( SMARTCONSENT_RECORDS_MODE ); ?>" value="smartgenie" <?php checked( 'smartgenie', $records_mode ); ?> /> <?php esc_html_e( 'Send records to SmartGenie (view them in your SmartGenie account)', 'smartgenie-cookie-consent' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Each record holds the time, the choice, the banner wording and a random visitor ID. Never the IP address. Records are kept for 13 months.', 'smartgenie-cookie-consent' ); ?></p>
						<p class="description"><?php esc_html_e( "After changing this, clear your page cache so visitors' pages use the new setting.", 'smartgenie-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>
			<p>
				<?php
				esc_html_e( 'Once a site ID is saved, every page loads the SmartGenie Cookie Consent script from cdn.smartgenie.co.uk, which then reads your site settings from smartconsentsettings.blob.core.windows.net. Nothing is loaded until you save a site ID. When you save it, the plugin also tells api.smartgenie.co.uk the site ID and your home address, to confirm this is a WordPress install.', 'smartgenie-cookie-consent' );
				?>
			</p>
			<?php submit_button(); ?>
		</form>
		<div class="card">
			<h2><?php esc_html_e( 'SmartGenie Cookie Consent Pro', 'smartgenie-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Want more from SmartGenie Cookie Consent? See what the Pro plan offers.', 'smartgenie-cookie-consent' ); ?></p>
			<p><a class="button" href="https://www.smartgenie.co.uk/smartconsent/pricing" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'smartgenie-cookie-consent' ); ?></a></p>
		</div>
	</div>
	<?php
}
