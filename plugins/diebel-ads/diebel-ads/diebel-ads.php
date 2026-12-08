<?php
/**
 * Plugin Name:       Diebel Ads
 * Plugin URI:        https://ads.diebel.ro/publishers
 * Description:       Shows one Diebel Ads unit on your site: a small corner seal, a one-line whisper or a bottom strip. Connect in one click, no code. Publishers keep 62% of billed revenue.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Diebel
 * Author URI:        https://ads.diebel.ro
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       diebel-ads
 *
 * @package DiebelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DIEBEL_ADS_VERSION', '1.0.0' );
define( 'DIEBEL_ADS_SCRIPT_VERSION', '14' );

if ( ! defined( 'DIEBEL_ADS_ORIGIN' ) ) {
	define( 'DIEBEL_ADS_ORIGIN', 'https://ads.diebel.ro' );
}

/**
 * Default options.
 *
 * @return array<string,string>
 */
function diebel_ads_defaults() {
	return array(
		'key'      => '',
		'format'   => 'seal',
		'audience' => 'all',
	);
}

/**
 * Saved options merged with defaults.
 *
 * @return array<string,string>
 */
function diebel_ads_options() {
	$saved = get_option( 'diebel_ads_options', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), diebel_ads_defaults() );
}

/**
 * Keys look like dk_ followed by letters, digits, - and _.
 *
 * @param string $key Raw key.
 * @return string Clean key or empty string.
 */
function diebel_ads_clean_key( $key ) {
	$key = substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key ), 0, 64 );
	return ( 0 === strpos( $key, 'dk_' ) && strlen( $key ) >= 11 ) ? $key : '';
}

/**
 * Sanitize the settings form.
 *
 * @param mixed $input Raw input.
 * @return array<string,string>
 */
function diebel_ads_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = diebel_ads_defaults();

	$out['key'] = isset( $input['key'] ) ? diebel_ads_clean_key( sanitize_text_field( wp_unslash( $input['key'] ) ) ) : '';

	$format        = isset( $input['format'] ) ? sanitize_key( $input['format'] ) : 'seal';
	$out['format'] = in_array( $format, array( 'seal', 'whisper', 'strip' ), true ) ? $format : 'seal';

	$audience        = isset( $input['audience'] ) ? sanitize_key( $input['audience'] ) : 'all';
	$out['audience'] = in_array( $audience, array( 'all', 'women', 'men' ), true ) ? $audience : 'all';

	delete_transient( 'diebel_ads_site_status' );
	return $out;
}

/**
 * Register the setting.
 */
function diebel_ads_register_settings() {
	register_setting(
		'diebel_ads',
		'diebel_ads_options',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'diebel_ads_sanitize',
			'default'           => diebel_ads_defaults(),
		)
	);
}
add_action( 'admin_init', 'diebel_ads_register_settings' );

/**
 * The URL of our settings page.
 *
 * @return string
 */
function diebel_ads_settings_url() {
	return admin_url( 'options-general.php?page=diebel-ads' );
}

/**
 * Builds the one-click connect link. A random state is kept for 20 minutes
 * and must come back with the key, so nobody can plant a key from outside.
 *
 * @return string
 */
function diebel_ads_connect_url() {
	$state = get_transient( 'diebel_ads_connect_state' );
	if ( ! is_string( $state ) || '' === $state ) {
		$state = wp_generate_password( 32, false, false );
		set_transient( 'diebel_ads_connect_state', $state, 20 * MINUTE_IN_SECONDS );
	}
	$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	return add_query_arg(
		array(
			'domain' => rawurlencode( (string) $host ),
			'return' => rawurlencode( diebel_ads_settings_url() ),
			'state'  => rawurlencode( $state ),
		),
		DIEBEL_ADS_ORIGIN . '/connect'
	);
}

/**
 * Back from ads.diebel.ro with the key: check the state, save, ask Diebel to verify the domain.
 */
function diebel_ads_handle_return() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random state token stored in a transient plays the nonce's role; it is compared with hash_equals() below.
	if ( ! isset( $_GET['page'], $_GET['diebel_key'], $_GET['diebel_state'] ) || 'diebel-ads' !== $_GET['page'] ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$state    = sanitize_text_field( wp_unslash( $_GET['diebel_state'] ) );
	$expected = get_transient( 'diebel_ads_connect_state' );
	$key      = diebel_ads_clean_key( sanitize_text_field( wp_unslash( $_GET['diebel_key'] ) ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( ! is_string( $expected ) || '' === $expected || '' === $key || ! hash_equals( $expected, $state ) ) {
		wp_safe_redirect( add_query_arg( 'diebel_connected', 'failed', diebel_ads_settings_url() ) );
		exit;
	}
	delete_transient( 'diebel_ads_connect_state' );

	$options        = diebel_ads_options();
	$options['key'] = $key;
	update_option( 'diebel_ads_options', $options );
	delete_transient( 'diebel_ads_site_status' );

	// Tell Diebel the key is now live on this site so the domain can be confirmed automatically.
	$res = wp_remote_post(
		DIEBEL_ADS_ORIGIN . '/api/publisher/connect/verify',
		array(
			'timeout' => 8,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'key' => $key ) ),
		)
	);
	if ( ! is_wp_error( $res ) ) {
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $json ) && ! empty( $json['status'] ) ) {
			set_transient( 'diebel_ads_site_status', sanitize_key( $json['status'] ), 5 * MINUTE_IN_SECONDS );
		}
	}

	wp_safe_redirect( add_query_arg( 'diebel_connected', '1', diebel_ads_settings_url() ) );
	exit;
}
add_action( 'admin_init', 'diebel_ads_handle_return' );

/**
 * "Check status again": forget the cached status and ask Diebel to verify the domain once more.
 */
function diebel_ads_handle_refresh() {
	if ( ! isset( $_GET['page'], $_GET['diebel_refresh'] ) || 'diebel-ads' !== $_GET['page'] ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'diebel_ads_refresh' );
	delete_transient( 'diebel_ads_site_status' );
	$o = diebel_ads_options();
	if ( '' !== $o['key'] ) {
		wp_remote_post(
			DIEBEL_ADS_ORIGIN . '/api/publisher/connect/verify',
			array(
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'key' => $o['key'] ) ),
			)
		);
	}
	wp_safe_redirect( diebel_ads_settings_url() );
	exit;
}
add_action( 'admin_init', 'diebel_ads_handle_refresh' );

/**
 * Site status from Diebel, cached for 5 minutes.
 *
 * @return string One of pending_verification, pending_review, verified, rejected, suspended, unknown.
 */
function diebel_ads_site_status() {
	$o = diebel_ads_options();
	if ( '' === $o['key'] ) {
		return 'unknown';
	}
	$cached = get_transient( 'diebel_ads_site_status' );
	if ( is_string( $cached ) && '' !== $cached ) {
		return $cached;
	}
	$res    = wp_remote_get( DIEBEL_ADS_ORIGIN . '/api/ads/site?key=' . rawurlencode( $o['key'] ), array( 'timeout' => 5 ) );
	$status = 'unknown';
	if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $json ) && ! empty( $json['status'] ) ) {
			$status = sanitize_key( $json['status'] );
		}
	}
	set_transient( 'diebel_ads_site_status', $status, 5 * MINUTE_IN_SECONDS );
	return $status;
}

/**
 * Settings → Diebel Ads.
 */
function diebel_ads_admin_menu() {
	add_options_page(
		__( 'Diebel Ads', 'diebel-ads' ),
		__( 'Diebel Ads', 'diebel-ads' ),
		'manage_options',
		'diebel-ads',
		'diebel_ads_settings_page'
	);
}
add_action( 'admin_menu', 'diebel_ads_admin_menu' );

/**
 * "Settings" link on the Plugins screen.
 *
 * @param string[] $links Existing links.
 * @return string[]
 */
function diebel_ads_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( diebel_ads_settings_url() ) . '">' . esc_html__( 'Settings', 'diebel-ads' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'diebel_ads_action_links' );

/**
 * Human text for a site status.
 *
 * @param string $status Status key.
 * @return string
 */
function diebel_ads_status_text( $status ) {
	switch ( $status ) {
		case 'verified':
			return __( 'Live. Advertisers\' ads run on your pages and earnings show up in your publisher console.', 'diebel-ads' );
		case 'pending_review':
			return __( 'Domain confirmed. Diebel is reviewing the site, usually within a day. Until then your pages show Diebel house ads.', 'diebel-ads' );
		case 'pending_verification':
			return __( 'Waiting for the domain check. Your site must be reachable from the internet; then use "Check status again".', 'diebel-ads' );
		case 'rejected':
		case 'suspended':
			return __( 'This site is not accepted on the network right now. Write to contact@diebel.ro.', 'diebel-ads' );
		default:
			return __( 'Connected. Status will appear here in a moment.', 'diebel-ads' );
	}
}

/**
 * Render the settings page.
 */
function diebel_ads_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$o = diebel_ads_options();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
	$flag = isset( $_GET['diebel_connected'] ) ? sanitize_key( wp_unslash( $_GET['diebel_connected'] ) ) : '';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Diebel Ads', 'diebel-ads' ); ?></h1>
		<?php if ( '1' === $flag ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Connected. Your site is on the Diebel Ads network.', 'diebel-ads' ); ?></p></div>
		<?php elseif ( 'failed' === $flag ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'The connection could not be confirmed. Press Connect again.', 'diebel-ads' ); ?></p></div>
		<?php endif; ?>

		<?php if ( '' === $o['key'] ) : ?>
			<div class="card" style="max-width:640px;padding:20px 24px;margin-top:16px">
				<h2 style="margin-top:0"><?php esc_html_e( 'Put this site on the Diebel Ads network', 'diebel-ads' ); ?></h2>
				<p><?php esc_html_e( 'One click. You sign in or create a free publisher account at ads.diebel.ro, and the key comes back and is saved here by itself. Nothing to copy.', 'diebel-ads' ); ?></p>
				<p><a class="button button-primary button-hero" href="<?php echo esc_url( diebel_ads_connect_url() ); ?>"><?php esc_html_e( 'Connect with Diebel Ads', 'diebel-ads' ); ?></a></p>
				<p class="description"><?php esc_html_e( 'Nothing is loaded on your pages until the site is connected. You keep 62% of billed revenue, paid to your IBAN from 50 €.', 'diebel-ads' ); ?></p>
			</div>
		<?php else : ?>
			<p><strong><?php esc_html_e( 'Connected.', 'diebel-ads' ); ?></strong> <?php echo esc_html( diebel_ads_status_text( diebel_ads_site_status() ) ); ?>
				<a href="<?php echo esc_url( DIEBEL_ADS_ORIGIN . '/publisher' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open your publisher console', 'diebel-ads' ); ?></a>
				·
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'diebel_refresh', '1', diebel_ads_settings_url() ), 'diebel_ads_refresh' ) ); ?>"><?php esc_html_e( 'Check status again', 'diebel-ads' ); ?></a></p>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'diebel_ads' ); ?>
			<?php if ( '' === $o['key'] ) : ?>
				<details style="margin-top:16px">
					<summary><?php esc_html_e( 'I already have a site key', 'diebel-ads' ); ?></summary>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="diebel_ads_key"><?php esc_html_e( 'Site key', 'diebel-ads' ); ?></label></th>
					<td>
						<input id="diebel_ads_key" name="diebel_ads_options[key]" type="text" class="regular-text code" value="<?php echo esc_attr( $o['key'] ); ?>" placeholder="dk_…" autocomplete="off" />
						<p class="description"><?php esc_html_e( 'From your publisher console, next to your domain. Clear it and save to disconnect.', 'diebel-ads' ); ?></p>
					</td>
				</tr>
			<?php if ( '' === $o['key'] ) : ?>
			</table>
				</details>
			<table class="form-table" role="presentation">
			<?php endif; ?>
				<tr>
					<th scope="row"><label for="diebel_ads_format"><?php esc_html_e( 'Shape', 'diebel-ads' ); ?></label></th>
					<td>
						<select id="diebel_ads_format" name="diebel_ads_options[format]">
							<option value="seal" <?php selected( $o['format'], 'seal' ); ?>><?php esc_html_e( 'Corner seal (default)', 'diebel-ads' ); ?></option>
							<option value="whisper" <?php selected( $o['format'], 'whisper' ); ?>><?php esc_html_e( 'Whisper, one line at the bottom', 'diebel-ads' ); ?></option>
							<option value="strip" <?php selected( $o['format'], 'strip' ); ?>><?php esc_html_e( 'Bottom strip', 'diebel-ads' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="diebel_ads_audience"><?php esc_html_e( 'Readers', 'diebel-ads' ); ?></label></th>
					<td>
						<select id="diebel_ads_audience" name="diebel_ads_options[audience]">
							<option value="all" <?php selected( $o['audience'], 'all' ); ?>><?php esc_html_e( 'Everyone', 'diebel-ads' ); ?></option>
							<option value="women" <?php selected( $o['audience'], 'women' ); ?>><?php esc_html_e( 'Mostly women', 'diebel-ads' ); ?></option>
							<option value="men" <?php selected( $o['audience'], 'men' ); ?>><?php esc_html_e( 'Mostly men', 'diebel-ads' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'A hint for the auction only. No visitor data is collected by this plugin.', 'diebel-ads' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<p class="description">
			<?php esc_html_e( 'When connected, your pages load the Diebel Ads script from ads.diebel.ro.', 'diebel-ads' ); ?>
			<a href="<?php echo esc_url( DIEBEL_ADS_ORIGIN . '/legal/termeni' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'diebel-ads' ); ?></a>
			·
			<a href="<?php echo esc_url( DIEBEL_ADS_ORIGIN . '/legal/confidentialitate' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy', 'diebel-ads' ); ?></a>
		</p>
	</div>
	<?php
}

/**
 * Enqueue the loader on the public site, only when a key is saved.
 */
function diebel_ads_enqueue() {
	$o = diebel_ads_options();
	if ( '' === $o['key'] ) {
		return;
	}
	wp_enqueue_script(
		'diebel-ads',
		DIEBEL_ADS_ORIGIN . '/ads.js?v=' . DIEBEL_ADS_SCRIPT_VERSION,
		array(),
		DIEBEL_ADS_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'diebel_ads_enqueue' );

/**
 * Add the data-diebel-* attributes the loader reads.
 *
 * @param string $tag    Script tag.
 * @param string $handle Script handle.
 * @return string
 */
function diebel_ads_script_tag( $tag, $handle ) {
	if ( 'diebel-ads' !== $handle ) {
		return $tag;
	}
	$o = diebel_ads_options();
	// The shape is always sent, otherwise the loader falls back to the placement's own default.
	$attrs  = ' data-diebel-key="' . esc_attr( $o['key'] ) . '"';
	$attrs .= ' data-diebel-format="' . esc_attr( $o['format'] ) . '"';
	if ( 'all' !== $o['audience'] ) {
		$attrs .= ' data-diebel-audience="' . esc_attr( $o['audience'] ) . '"';
	}
	return str_replace( ' src=', $attrs . ' src=', $tag );
}
add_filter( 'script_loader_tag', 'diebel_ads_script_tag', 10, 2 );
