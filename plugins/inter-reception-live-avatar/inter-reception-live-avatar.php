<?php
/**
 * Plugin Name:       Inter Reception Live Avatar
 * Description:       Adds the Inter Reception live video avatar assistant to your WordPress / WooCommerce store with one click.
 * Version:           1.2.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Inter Reception
 * Author URI:        https://interreception.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       inter-reception-live-avatar
 *
 * @package InterReceptionLiveAvatar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IRLA_OPTION', 'irla_settings' );
define( 'IRLA_VERSION', '1.2.1' );
define( 'IRLA_SERVICE', 'https://interreception.com' );

/**
 * Only hosts operated by Inter Reception may serve the assistant script.
 *
 * @param string $base Candidate base URL (https://host).
 * @return bool
 */
function irla_allowed_base( $base ) {
	$host = wp_parse_url( $base, PHP_URL_HOST );
	if ( ! is_string( $host ) ) {
		return false;
	}
	$host = strtolower( $host );
	return 'interreception.com' === $host || '.interreception.com' === substr( $host, -19 );
}

/**
 * Extract and validate base URL + public id from the pasted install code (or a bare id).
 *
 * @param mixed $raw Raw pasted value.
 * @return array{0:string,1:string} Base URL and public id (empty strings when invalid).
 */
function irla_parse_code( $raw ) {
	$raw  = is_string( $raw ) ? trim( wp_unslash( $raw ) ) : '';
	$base = '';
	$id   = '';
	if ( preg_match( '#src=["\'](https://[A-Za-z0-9.-]+)/avatar-widget\.js["\']#i', $raw, $m ) ) {
		$base = $m[1];
	}
	if ( preg_match( '#data-id=["\']([A-Za-z0-9_-]{8,64})["\']#i', $raw, $m ) ) {
		$id = $m[1];
	} elseif ( preg_match( '#^[A-Za-z0-9_-]{20,64}$#', $raw ) ) {
		$id = $raw;
	}
	if ( '' === $base && '' !== $id ) {
		$base = 'https://interreception.com';
	}
	if ( '' !== $base && ! irla_allowed_base( $base ) ) {
		return array( '', '' );
	}
	return array( $base, $id );
}

/**
 * Sanitize the settings array before it is saved.
 *
 * @param mixed $input Raw submitted settings.
 * @return array
 */
function irla_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$raw   = isset( $input['code'] ) ? $input['code'] : '';
	list( $base, $id ) = irla_parse_code( $raw );
	if ( ( '' === $base || '' === $id ) && is_string( $raw ) && '' !== trim( $raw ) ) {
		add_settings_error( IRLA_OPTION, 'irla_bad_code', __( 'The install code was not recognised. Copy it again from the Web Assistant page of your Inter Reception panel.', 'inter-reception-live-avatar' ) );
	}
	$color    = isset( $input['color'] ) ? sanitize_hex_color( wp_unslash( $input['color'] ) ) : '';
	$language = isset( $input['language'] ) ? sanitize_text_field( wp_unslash( $input['language'] ) ) : 'auto';
	if ( ! in_array( $language, array( 'auto', 'en', 'tr', 'de', 'fr', 'es', 'it', 'ru', 'ar' ), true ) ) {
		$language = 'auto';
	}
	return array(
		'enabled'  => ! empty( $input['enabled'] ) ? 1 : 0,
		'base'     => $base,
		'id'       => $id,
		'position' => ( isset( $input['position'] ) && 'left' === $input['position'] ) ? 'left' : 'right',
		'color'    => $color ? $color : '',
		'language' => $language,
		'label'    => isset( $input['label'] ) ? sanitize_text_field( wp_unslash( $input['label'] ) ) : '',
	);
}

/**
 * Saved settings with defaults.
 *
 * @return array
 */
function irla_settings() {
	return wp_parse_args(
		get_option( IRLA_OPTION, array() ),
		array(
			'enabled'  => 0,
			'base'     => '',
			'id'       => '',
			'position' => 'right',
			'color'    => '',
			'language' => 'auto',
			'label'    => '',
		)
	);
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'irla_group',
			IRLA_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'irla_sanitize',
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}
);

add_action(
	'admin_menu',
	function () {
		add_options_page( __( 'Inter Reception', 'inter-reception-live-avatar' ), __( 'Inter Reception', 'inter-reception-live-avatar' ), 'manage_options', 'inter-reception', 'irla_render_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=inter-reception' ) ) . '">' . esc_html__( 'Settings', 'inter-reception-live-avatar' ) . '</a>' );
		return $links;
	}
);

/** Declare compatibility with WooCommerce High-Performance Order Storage and block checkout. */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/** Suggest wording for the site's privacy policy page (Settings > Privacy). */
add_action(
	'admin_init',
	function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'This site uses the Inter Reception live assistant. When a page loads, your browser requests a script from interreception.com, which receives your IP address, browser details and the page address. If you open the assistant and talk or type to it, your messages and, only if you allow microphone access, your voice are processed by Inter Reception and its AI and avatar providers to answer you. See https://interreception.com for its privacy information.', 'inter-reception-live-avatar' ) . '</p>';
		wp_add_privacy_policy_content( 'Inter Reception Live Avatar', wp_kses_post( wpautop( $text, false ) ) );
	}
);

/**
 * Public, read-only proof that this site runs the plugin: returns the short-lived random value the plugin
 * generated when the administrator pressed "Connect". Inter Reception fetches it once to confirm site ownership.
 */
add_action(
	'init',
	function () {
		if ( ! isset( $_GET['irla_verify'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public proof endpoint, exposes nothing but a random value.
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// DONOTCACHEPAGE is the standard constant that page-cache plugins read; it is not a plugin-specific name, so it must stay unprefixed.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard cache-plugin constant.
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		$pending = get_transient( 'irla_connect' );
		if ( ! is_array( $pending ) || empty( $pending['verify'] ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $pending['verify'] );
		exit;
	}
);

/** Remember a short message for the settings page (error or success). */
function irla_flash( $message ) {
	set_transient( 'irla_flash_' . get_current_user_id(), sanitize_text_field( $message ), 120 );
}

/** Step 1: administrator presses "Connect with Inter Reception". */
add_action(
	'admin_post_irla_connect',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'inter-reception-live-avatar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'irla_connect' );
		$settings = admin_url( 'options-general.php?page=inter-reception' );
		$verify   = wp_generate_password( 32, false, false );
		$state    = wp_generate_password( 24, false, false );
		set_transient( 'irla_connect', array( 'verify' => $verify, 'state' => $state ), 30 * MINUTE_IN_SECONDS );
		$res = wp_remote_post(
			IRLA_SERVICE . '/api/connect/v1/start',
			array(
				'timeout' => 25,
				'headers' => array( 'Content-Type' => 'application/json', 'Accept-Language' => str_replace( '_', '-', get_user_locale() ) ),
				'body'    => wp_json_encode(
					array(
						'platform'  => 'wordpress',
						'shopUrl'   => home_url( '/' ),
						'returnUrl' => $settings,
						'state'     => $state,
						'verify'    => $verify,
						'shopName'  => wp_strip_all_tags( get_bloginfo( 'name' ) ),
					)
				),
			)
		);
		$json = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		$url  = ( is_array( $json ) && ! empty( $json['connectUrl'] ) ) ? esc_url_raw( $json['connectUrl'] ) : '';
		if ( '' === $url || ! irla_allowed_base( preg_replace( '#^(https://[^/]+).*$#', '$1', $url ) ) ) {
			delete_transient( 'irla_connect' );
			$why = is_wp_error( $res ) ? $res->get_error_message() : ( is_array( $json ) && ! empty( $json['error'] ) ? $json['error'] : __( 'Unexpected answer from Inter Reception.', 'inter-reception-live-avatar' ) );
			irla_flash( __( 'Could not start the connection: ', 'inter-reception-live-avatar' ) . $why );
			wp_safe_redirect( $settings );
			exit;
		}
		// The sign-in page is on interreception.com: allow exactly that host for this one redirect, then use wp_safe_redirect().
		$irla_host = wp_parse_url( $url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $irla_host ) {
				$hosts[] = $irla_host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}
);

/** Step 2: the administrator comes back from Inter Reception with a one-time code. */
add_action(
	'admin_init',
	function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- authenticity is proven by the stored random state value below.
		if ( ! isset( $_GET['page'], $_GET['code'], $_GET['state'] ) || 'inter-reception' !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$code  = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		// phpcs:enable
		$settings = admin_url( 'options-general.php?page=inter-reception' );
		$pending  = get_transient( 'irla_connect' );
		delete_transient( 'irla_connect' );
		if ( ! is_array( $pending ) || empty( $pending['state'] ) || ! hash_equals( $pending['state'], $state ) ) {
			irla_flash( __( 'The connection link was not valid or has expired. Please try again.', 'inter-reception-live-avatar' ) );
			wp_safe_redirect( $settings );
			exit;
		}
		$res  = wp_remote_post(
			IRLA_SERVICE . '/api/connect/v1/exchange',
			array(
				'timeout' => 25,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'code' => $code ) ),
			)
		);
		$json = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		$id   = ( is_array( $json ) && isset( $json['embed']['publicId'] ) ) ? (string) $json['embed']['publicId'] : '';
		$src  = ( is_array( $json ) && isset( $json['embed']['scriptUrl'] ) ) ? (string) $json['embed']['scriptUrl'] : '';
		$base = preg_match( '#^(https://[A-Za-z0-9.-]+)/avatar-widget\.js$#', $src, $m ) ? $m[1] : '';
		if ( ! preg_match( '#^[A-Za-z0-9_-]{8,64}$#', $id ) || '' === $base || ! irla_allowed_base( $base ) ) {
			irla_flash( __( 'Connection failed. Please try again or paste the install code manually.', 'inter-reception-live-avatar' ) );
			wp_safe_redirect( $settings );
			exit;
		}
		update_option( IRLA_OPTION, array_merge( irla_settings(), array( 'enabled' => 1, 'base' => $base, 'id' => $id ) ) );
		irla_flash( __( 'Connected. The assistant is now enabled on your site.', 'inter-reception-live-avatar' ) );
		wp_safe_redirect( $settings );
		exit;
	}
);

/** Settings page. */
function irla_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s    = irla_settings();
	// Display text only: the install code is shown in a textarea (escaped with esc_textarea below) so the administrator can copy it.
	// It is never printed as a script on a page; the real script is loaded through wp_enqueue_script() further down.
	$code = ( $s['base'] && $s['id'] ) ? sprintf( '<%1$s src="%2$s/avatar-widget.js" data-id="%3$s" defer></%1$s>', 'script', $s['base'], $s['id'] ) : '';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Inter Reception', 'inter-reception-live-avatar' ); ?></h1>
		<?php
		settings_errors( IRLA_OPTION );
		$flash = get_transient( 'irla_flash_' . get_current_user_id() );
		if ( $flash ) {
			delete_transient( 'irla_flash_' . get_current_user_id() );
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $flash ) . '</p></div>';
		}
		?>
		<?php if ( class_exists( 'WooCommerce' ) && '' === (string) get_option( 'permalink_structure' ) ) : ?>
			<div class="notice notice-warning"><p>
				<?php esc_html_e( 'Your permalinks are set to "Plain". Product import still works, but for the most reliable result choose "Post name" in Settings > Permalinks.', 'inter-reception-live-avatar' ); ?>
				<a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>"><?php esc_html_e( 'Open permalink settings', 'inter-reception-live-avatar' ); ?></a>
			</p></div>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Quick setup', 'inter-reception-live-avatar' ); ?></h2>
		<p><?php esc_html_e( 'Connect this site to your Inter Reception account in one click. You will sign in (or sign up, a free plan is available) and come straight back. Pressing the button sends this site\'s address and name to Inter Reception.', 'inter-reception-live-avatar' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="irla_connect">
			<?php wp_nonce_field( 'irla_connect' ); ?>
			<?php submit_button( ( $s['base'] && $s['id'] ) ? __( 'Reconnect with Inter Reception', 'inter-reception-live-avatar' ) : __( 'Connect with Inter Reception', 'inter-reception-live-avatar' ), 'primary', 'submit', false ); ?>
			<?php if ( $s['base'] && $s['id'] ) : ?><span style="margin-left:10px"><?php esc_html_e( 'Connected', 'inter-reception-live-avatar' ); ?> &#10003;</span><?php endif; ?>
		</form>
		<h2><?php esc_html_e( 'Settings', 'inter-reception-live-avatar' ); ?></h2>
		<p><?php esc_html_e( 'Prefer to do it by hand? Paste the one-line install code from your Inter Reception panel (Web Assistant page) below.', 'inter-reception-live-avatar' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'irla_group' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Enable assistant', 'inter-reception-live-avatar' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( IRLA_OPTION ); ?>[enabled]" value="1" <?php checked( 1, $s['enabled'] ); ?>> <?php esc_html_e( 'Show the avatar button on my site', 'inter-reception-live-avatar' ); ?></label></td></tr>
				<tr><th scope="row"><label for="irla_code"><?php esc_html_e( 'Install code', 'inter-reception-live-avatar' ); ?></label></th>
					<td><textarea id="irla_code" name="<?php echo esc_attr( IRLA_OPTION ); ?>[code]" rows="3" class="large-text code"><?php echo esc_textarea( $code ); ?></textarea></td></tr>
				<tr><th scope="row"><label for="irla_position"><?php esc_html_e( 'Button position', 'inter-reception-live-avatar' ); ?></label></th>
					<td><select id="irla_position" name="<?php echo esc_attr( IRLA_OPTION ); ?>[position]"><option value="right" <?php selected( 'right', $s['position'] ); ?>><?php esc_html_e( 'Bottom right', 'inter-reception-live-avatar' ); ?></option><option value="left" <?php selected( 'left', $s['position'] ); ?>><?php esc_html_e( 'Bottom left', 'inter-reception-live-avatar' ); ?></option></select></td></tr>
				<tr><th scope="row"><label for="irla_color"><?php esc_html_e( 'Button color (optional)', 'inter-reception-live-avatar' ); ?></label></th>
					<td><input id="irla_color" type="text" name="<?php echo esc_attr( IRLA_OPTION ); ?>[color]" value="<?php echo esc_attr( $s['color'] ); ?>" placeholder="#b98a3e" class="regular-text"></td></tr>
				<tr><th scope="row"><label for="irla_label"><?php esc_html_e( 'Button text (optional)', 'inter-reception-live-avatar' ); ?></label></th>
					<td><input id="irla_label" type="text" name="<?php echo esc_attr( IRLA_OPTION ); ?>[label]" value="<?php echo esc_attr( $s['label'] ); ?>" class="regular-text"></td></tr>
				<tr><th scope="row"><label for="irla_language"><?php esc_html_e( 'Button language', 'inter-reception-live-avatar' ); ?></label></th>
					<td><select id="irla_language" name="<?php echo esc_attr( IRLA_OPTION ); ?>[language]"><?php foreach ( array( 'auto', 'en', 'tr', 'de', 'fr', 'es', 'it', 'ru', 'ar' ) as $l ) : ?><option value="<?php echo esc_attr( $l ); ?>" <?php selected( $l, $s['language'] ); ?>><?php echo esc_html( 'auto' === $l ? __( 'Auto (visitor browser)', 'inter-reception-live-avatar' ) : strtoupper( $l ) ); ?></option><?php endforeach; ?></select></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<p class="description"><?php esc_html_e( 'On the free plan the assistant window shows a small "Inter Reception" strip and logo linking to interreception.com. On paid accounts it shows your business name (or a text you choose) instead.', 'inter-reception-live-avatar' ); ?></p>
	</div>
	<?php
}

/** Load the assistant script on the public site (properly enqueued). */
add_action(
	'wp_enqueue_scripts',
	function () {
		$s = irla_settings();
		if ( empty( $s['enabled'] ) || empty( $s['base'] ) || empty( $s['id'] ) || ! irla_allowed_base( $s['base'] ) ) {
			return;
		}
		// External service script, documented in readme.txt ("External services"). No version query: it is served by the service.
		wp_enqueue_script( 'irla-avatar', esc_url_raw( $s['base'] . '/avatar-widget.js' ), array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	}
);

add_filter(
	'script_loader_tag',
	function ( $tag, $handle ) {
		if ( 'irla-avatar' !== $handle ) {
			return $tag;
		}
		$s     = irla_settings();
		$attrs = ' data-id="' . esc_attr( $s['id'] ) . '" data-position="' . esc_attr( $s['position'] ) . '"';
		if ( $s['color'] ) {
			$attrs .= ' data-color="' . esc_attr( $s['color'] ) . '"';
		}
		if ( 'auto' !== $s['language'] ) {
			$attrs .= ' data-language="' . esc_attr( $s['language'] ) . '"';
		}
		if ( $s['label'] ) {
			$attrs .= ' data-label="' . esc_attr( $s['label'] ) . '"';
		}
		if ( false === strpos( $tag, ' defer' ) ) {
			$attrs .= ' defer';
		}
		return str_replace( ' src=', $attrs . ' src=', $tag );
	},
	10,
	2
);
