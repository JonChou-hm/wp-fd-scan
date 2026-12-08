<?php
/**
 * Plugin Name:       Talkieon Live Chat
 * Plugin URI:        https://wordpress.org/plugins/talkieon-live-chat/
 * Description:       Add the Talkieon live chat and AI support widget to your WordPress site. Connect your Talkieon account in a few clicks and the chat appears on every page.
 * Version:           1.0.6
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            Talkieon - powered by YetaHost
 * Author URI:        https://talkieon.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       talkieon-live-chat
 *
 * @package TalkieonLiveChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TALKIEON_LC_VERSION', '1.0.6' );
define( 'TALKIEON_LC_OPTION', 'talkieon_lc_settings' );
define( 'TALKIEON_LC_DEFAULT_API', 'https://api.talkieon.com' );
define( 'TALKIEON_LC_DEFAULT_SCRIPT', 'https://cdn.talkieon.com/widget.js' );
define( 'TALKIEON_LC_DASHBOARD_URL', 'https://app.talkieon.com/' );

/**
 * Saved settings merged over the defaults.
 *
 * @return array
 */
function talkieon_lc_get_settings() {
	$defaults = array(
		'enabled'      => 1,
		'workspace_id' => '',
		'website_id'   => '',
		'api_base_url' => '',
		'script_url'   => '',
	);
	$saved    = get_option( TALKIEON_LC_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * Keep only characters an ID can contain.
 *
 * @param string $value Raw value.
 * @return string
 */
function talkieon_lc_clean_id( $value ) {
	$value = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value );
	return substr( $value, 0, 100 );
}

/**
 * Accept an https URL, or nothing (empty means use the default).
 *
 * @param string $value Raw value.
 * @return string
 */
function talkieon_lc_clean_url( $value ) {
	$value = esc_url_raw( trim( (string) $value ), array( 'https' ) );
	return $value ? untrailingslashit( $value ) : '';
}

/**
 * Sanitize the settings form.
 *
 * Customers often paste the whole install snippet from the Talkieon dashboard
 * instead of just the ID, so pull tenantId / propertyId out of it when present.
 *
 * @param mixed $input Submitted values.
 * @return array
 */
function talkieon_lc_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();

	$workspace = isset( $input['workspace_id'] ) ? (string) $input['workspace_id'] : '';
	$website   = isset( $input['website_id'] ) ? (string) $input['website_id'] : '';

	if ( preg_match( '/tenantId\s*:\s*["\']([^"\']+)["\']/', $workspace, $match ) ) {
		if ( '' === trim( $website ) && preg_match( '/propertyId\s*:\s*["\']([^"\']+)["\']/', $workspace, $prop ) ) {
			$website = $prop[1];
		}
		$workspace = $match[1];
	}

	return array(
		'enabled'      => empty( $input['enabled'] ) ? 0 : 1,
		'workspace_id' => talkieon_lc_clean_id( $workspace ),
		'website_id'   => talkieon_lc_clean_id( $website ),
		'api_base_url' => isset( $input['api_base_url'] ) ? talkieon_lc_clean_url( $input['api_base_url'] ) : '',
		'script_url'   => isset( $input['script_url'] ) ? talkieon_lc_clean_url( $input['script_url'] ) : '',
	);
}

/**
 * Load the widget on the public site.
 */
function talkieon_lc_enqueue_widget() {
	if ( is_admin() ) {
		return;
	}
	$settings = talkieon_lc_get_settings();
	if ( empty( $settings['enabled'] ) || '' === $settings['workspace_id'] ) {
		return;
	}

	$config = array(
		'tenantId'      => $settings['workspace_id'],
		'apiBaseUrl'    => $settings['api_base_url'] ? $settings['api_base_url'] : TALKIEON_LC_DEFAULT_API,
		'trackPresence' => true,
	);
	if ( '' !== $settings['website_id'] ) {
		$config['propertyId'] = $settings['website_id'];
	}

	/**
	 * Filter the widget config before it is printed.
	 *
	 * Use this to pass a signed visitor identity, for example.
	 *
	 * @param array $config Config assigned to window.TalkieonChatConfig.
	 */
	$config = apply_filters( 'talkieon_lc_widget_config', $config );

	$script = $settings['script_url'] ? $settings['script_url'] : TALKIEON_LC_DEFAULT_SCRIPT;

	wp_enqueue_script(
		'talkieon-lc-widget',
		$script,
		array(),
		TALKIEON_LC_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_add_inline_script(
		'talkieon-lc-widget',
		'window.TalkieonChatConfig = ' . wp_json_encode( $config ) . ';',
		'before'
	);
}
add_action( 'wp_enqueue_scripts', 'talkieon_lc_enqueue_widget' );

/**
 * Add defer on WordPress older than 6.3, which ignores the 'strategy' argument.
 *
 * @param string $tag    Script tag.
 * @param string $handle Script handle.
 * @return string
 */
function talkieon_lc_defer_tag( $tag, $handle ) {
	if ( 'talkieon-lc-widget' !== $handle || false !== strpos( $tag, ' defer' ) ) {
		return $tag;
	}
	return preg_replace( '/<script(?![^>]*\bid=["\']talkieon-lc-widget-js-before)/', '<script defer', $tag, 1 );
}
if ( version_compare( get_bloginfo( 'version' ), '6.3', '<' ) ) {
	add_filter( 'script_loader_tag', 'talkieon_lc_defer_tag', 10, 2 );
}

/**
 * WooCommerce: tell Talkieon about the order on the order received page, so it
 * can be credited to the chat the customer had before buying ("Sales from
 * chats" in the Talkieon dashboard). Sends the order total, currency and order
 * number, nothing about the customer. Reloading the page sends the same order
 * number, which Talkieon counts once.
 *
 * The hook only remembers the order. The script is added in the footer by
 * talkieon_lc_print_purchase(), because block themes render the order received
 * page before wp_head and a script enqueued that early never prints.
 *
 * @param int $order_id WooCommerce order ID.
 */
function talkieon_lc_track_woocommerce_order( $order_id ) {
	$settings = talkieon_lc_get_settings();
	if ( empty( $settings['enabled'] ) || '' === $settings['workspace_id'] || ! $order_id || ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->has_status( array( 'failed', 'cancelled', 'refunded' ) ) ) {
		return;
	}

	/**
	 * Filter whether a WooCommerce order is sent to Talkieon.
	 *
	 * @param bool     $send  Send it. Default true.
	 * @param WC_Order $order The order.
	 */
	if ( ! apply_filters( 'talkieon_lc_track_purchase', true, $order ) ) {
		return;
	}

	talkieon_lc_pending_purchase(
		array(
			'value'    => (float) $order->get_total(),
			'currency' => $order->get_currency(),
			'orderId'  => (string) $order->get_order_number(),
		)
	);
}
add_action( 'woocommerce_thankyou', 'talkieon_lc_track_woocommerce_order' );

/**
 * The order this page should send to Talkieon.
 *
 * @param array|null $purchase Order to remember. Leave out to read it.
 * @return array|null
 */
function talkieon_lc_pending_purchase( $purchase = null ) {
	static $pending = null;
	if ( null !== $purchase ) {
		$pending = $purchase;
	}
	return $pending;
}

/**
 * Print the order in a footer script that waits for the widget. It is a script
 * of its own because an inline script attached after a deferred script makes
 * WordPress drop the defer.
 */
function talkieon_lc_print_purchase() {
	$purchase = talkieon_lc_pending_purchase();
	if ( ! $purchase ) {
		return;
	}
	wp_register_script( 'talkieon-lc-purchase', false, array(), TALKIEON_LC_VERSION, true );
	wp_enqueue_script( 'talkieon-lc-purchase' );
	wp_add_inline_script(
		'talkieon-lc-purchase',
		'(function send(tries){if(window.Talkieon&&window.Talkieon.track){window.Talkieon.track("purchase",' . wp_json_encode( $purchase ) . ');}else if(tries>0){setTimeout(function(){send(tries-1);},500);}})(40);'
	);
}
add_action( 'wp_footer', 'talkieon_lc_print_purchase', 5 );

/**
 * The Talkieon dashboard address.
 *
 * @return string
 */
function talkieon_lc_dashboard_url() {
	/**
	 * Filter the Talkieon dashboard address the connect buttons open.
	 *
	 * @param string $url Dashboard URL.
	 */
	return (string) apply_filters( 'talkieon_lc_dashboard_url', TALKIEON_LC_DASHBOARD_URL );
}

/**
 * This plugin's settings page.
 *
 * @return string
 */
function talkieon_lc_settings_url() {
	return admin_url( 'options-general.php?page=talkieon-live-chat' );
}

/**
 * Link that connects this site to a Talkieon account in a few clicks.
 *
 * The dashboard signs the person in (or, with $new, sends them to sign up
 * first), asks which website the chat is for, and comes back to the settings
 * page with the IDs and the nonce, which talkieon_lc_handle_connect_return()
 * checks before saving.
 *
 * @param bool $new True for "Create a free account".
 * @return string
 */
function talkieon_lc_connect_url( $new ) {
	$args = array(
		'wpConnect' => rawurlencode( talkieon_lc_settings_url() ),
		'wpState'   => wp_create_nonce( 'talkieon_lc_connect' ),
		'site'      => rawurlencode( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
	);
	if ( $new ) {
		$args['wpNew'] = '1';
	}
	return add_query_arg( $args, talkieon_lc_dashboard_url() );
}

/**
 * Save the IDs the Talkieon dashboard sends back after "Connect".
 *
 * Runs when the settings page loads. The nonce proves the connect was started
 * from this site's settings page by this user, so a link made elsewhere cannot
 * put someone else's chat on the site.
 */
function talkieon_lc_handle_connect_return() {
	if ( ! isset( $_GET['talkieon_workspace'], $_GET['talkieon_state'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$result = 'expired';
	if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['talkieon_state'] ) ), 'talkieon_lc_connect' ) ) {
		$workspace = talkieon_lc_clean_id( sanitize_text_field( wp_unslash( $_GET['talkieon_workspace'] ) ) );
		$website   = isset( $_GET['talkieon_website'] ) ? talkieon_lc_clean_id( sanitize_text_field( wp_unslash( $_GET['talkieon_website'] ) ) ) : '';
		if ( '' !== $workspace ) {
			$settings                 = talkieon_lc_get_settings();
			$settings['workspace_id'] = $workspace;
			$settings['website_id']   = $website;
			$settings['enabled']      = 1;
			update_option( TALKIEON_LC_OPTION, $settings );
			$result = 'connected';
		}
	}
	set_transient( 'talkieon_lc_connect_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( talkieon_lc_settings_url() );
	exit;
}
add_action( 'load-settings_page_talkieon-live-chat', 'talkieon_lc_handle_connect_return' );

/**
 * The result of a connect that just came back, shown once.
 *
 * @return string 'connected', 'expired' or ''.
 */
function talkieon_lc_take_connect_result() {
	$key    = 'talkieon_lc_connect_' . get_current_user_id();
	$result = get_transient( $key );
	if ( false === $result ) {
		return '';
	}
	delete_transient( $key );
	return (string) $result;
}

/**
 * Register the settings and fields.
 */
function talkieon_lc_register_settings() {
	register_setting(
		'talkieon_lc',
		TALKIEON_LC_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'talkieon_lc_sanitize_settings',
			'default'           => array(),
		)
	);

	add_settings_section( 'talkieon_lc_main', '', '__return_false', 'talkieon-live-chat' );
	add_settings_field( 'workspace_id', __( 'Workspace ID', 'talkieon-live-chat' ), 'talkieon_lc_field_workspace', 'talkieon-live-chat', 'talkieon_lc_main', array( 'label_for' => 'talkieon_lc_workspace_id' ) );
	add_settings_field( 'website_id', __( 'Website ID (optional)', 'talkieon-live-chat' ), 'talkieon_lc_field_website', 'talkieon-live-chat', 'talkieon_lc_main', array( 'label_for' => 'talkieon_lc_website_id' ) );
	add_settings_field( 'enabled', __( 'Show the chat', 'talkieon-live-chat' ), 'talkieon_lc_field_enabled', 'talkieon-live-chat', 'talkieon_lc_main', array( 'label_for' => 'talkieon_lc_enabled' ) );

	add_settings_section( 'talkieon_lc_advanced', __( 'Advanced', 'talkieon-live-chat' ), 'talkieon_lc_section_advanced', 'talkieon-live-chat' );
	add_settings_field( 'api_base_url', __( 'API URL', 'talkieon-live-chat' ), 'talkieon_lc_field_api', 'talkieon-live-chat', 'talkieon_lc_advanced', array( 'label_for' => 'talkieon_lc_api_base_url' ) );
	add_settings_field( 'script_url', __( 'Widget script URL', 'talkieon-live-chat' ), 'talkieon_lc_field_script', 'talkieon-live-chat', 'talkieon_lc_advanced', array( 'label_for' => 'talkieon_lc_script_url' ) );
}
add_action( 'admin_init', 'talkieon_lc_register_settings' );

/**
 * Workspace ID field.
 */
function talkieon_lc_field_workspace() {
	$settings = talkieon_lc_get_settings();
	printf(
		'<input type="text" id="talkieon_lc_workspace_id" name="%1$s[workspace_id]" value="%2$s" class="regular-text code" autocomplete="off" />',
		esc_attr( TALKIEON_LC_OPTION ),
		esc_attr( $settings['workspace_id'] )
	);
	echo '<p class="description">';
	printf(
		/* translators: %s: link to the Talkieon dashboard */
		esc_html__( 'Filled in for you when you connect with the buttons above. To add it by hand: in your %s, open Install widget. The ID is shown next to Tenant. You can also paste the whole install snippet here and the ID is picked out of it.', 'talkieon-live-chat' ),
		'<a href="' . esc_url( TALKIEON_LC_DASHBOARD_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Talkieon dashboard', 'talkieon-live-chat' ) . '</a>'
	);
	echo '</p>';
}

/**
 * Website ID field.
 */
function talkieon_lc_field_website() {
	$settings = talkieon_lc_get_settings();
	printf(
		'<input type="text" id="talkieon_lc_website_id" name="%1$s[website_id]" value="%2$s" class="regular-text code" autocomplete="off" />',
		esc_attr( TALKIEON_LC_OPTION ),
		esc_attr( $settings['website_id'] )
	);
	echo '<p class="description">' . esc_html__( 'Only needed when one Talkieon account runs chat on several websites. Leave empty for your main website.', 'talkieon-live-chat' ) . '</p>';
}

/**
 * Enable toggle.
 */
function talkieon_lc_field_enabled() {
	$settings = talkieon_lc_get_settings();
	printf(
		'<label><input type="checkbox" id="talkieon_lc_enabled" name="%1$s[enabled]" value="1" %2$s /> %3$s</label>',
		esc_attr( TALKIEON_LC_OPTION ),
		checked( 1, (int) $settings['enabled'], false ),
		esc_html__( 'Show the chat widget on my site', 'talkieon-live-chat' )
	);
}

/**
 * Advanced section intro.
 */
function talkieon_lc_section_advanced() {
	echo '<p>' . esc_html__( 'Leave these empty unless Talkieon support asks you to change them.', 'talkieon-live-chat' ) . '</p>';
}

/**
 * API URL field.
 */
function talkieon_lc_field_api() {
	$settings = talkieon_lc_get_settings();
	printf(
		'<input type="url" id="talkieon_lc_api_base_url" name="%1$s[api_base_url]" value="%2$s" placeholder="%3$s" class="regular-text code" />',
		esc_attr( TALKIEON_LC_OPTION ),
		esc_attr( $settings['api_base_url'] ),
		esc_attr( TALKIEON_LC_DEFAULT_API )
	);
}

/**
 * Script URL field.
 */
function talkieon_lc_field_script() {
	$settings = talkieon_lc_get_settings();
	printf(
		'<input type="url" id="talkieon_lc_script_url" name="%1$s[script_url]" value="%2$s" placeholder="%3$s" class="regular-text code" />',
		esc_attr( TALKIEON_LC_OPTION ),
		esc_attr( $settings['script_url'] ),
		esc_attr( TALKIEON_LC_DEFAULT_SCRIPT )
	);
}

/**
 * Add the settings page under Settings.
 */
function talkieon_lc_add_menu() {
	add_options_page(
		__( 'Talkieon Live Chat', 'talkieon-live-chat' ),
		__( 'Talkieon Live Chat', 'talkieon-live-chat' ),
		'manage_options',
		'talkieon-live-chat',
		'talkieon_lc_render_page'
	);
}
add_action( 'admin_menu', 'talkieon_lc_add_menu' );

/**
 * Render the settings page.
 */
function talkieon_lc_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = talkieon_lc_get_settings();
	$result   = talkieon_lc_take_connect_result();
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<?php if ( 'connected' === $result ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				printf(
					/* translators: %s: link to the Talkieon dashboard */
					esc_html__( 'Connected. The chat now shows on every page of your site. Next, teach the AI about your business in your %s.', 'talkieon-live-chat' ),
					'<a href="' . esc_url( talkieon_lc_dashboard_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Talkieon dashboard', 'talkieon-live-chat' ) . '</a>'
				);
				?>
			</p></div>
		<?php elseif ( 'expired' === $result ) : ?>
			<div class="notice notice-error is-dismissible"><p>
				<?php esc_html_e( 'That connect link has expired, so nothing was changed. Start again from this page.', 'talkieon-live-chat' ); ?>
			</p></div>
		<?php endif; ?>
		<?php if ( '' === $settings['workspace_id'] ) : ?>
			<div class="card" style="max-width:640px">
				<h2><?php esc_html_e( 'Connect your Talkieon account', 'talkieon-live-chat' ); ?></h2>
				<p><?php esc_html_e( 'Show the chat on your site in a few clicks. Talkieon has a free plan, no card needed.', 'talkieon-live-chat' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( talkieon_lc_connect_url( true ) ); ?>"><?php esc_html_e( 'Create a free account', 'talkieon-live-chat' ); ?></a>
					<a class="button" href="<?php echo esc_url( talkieon_lc_connect_url( false ) ); ?>"><?php esc_html_e( 'I have an account', 'talkieon-live-chat' ); ?></a>
				</p>
				<p class="description"><?php esc_html_e( 'Or paste your Workspace ID below.', 'talkieon-live-chat' ); ?></p>
			</div>
		<?php elseif ( ! empty( $settings['enabled'] ) && 'connected' !== $result ) : ?>
			<div class="notice notice-success inline"><p>
				<?php
				printf(
					/* translators: %s: link to the site's home page */
					esc_html__( 'The chat is live. %s to see it, then answer chats from your Talkieon dashboard or mobile app.', 'talkieon-live-chat' ),
					'<a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open your site', 'talkieon-live-chat' ) . '</a>'
				);
				?>
			</p></div>
		<?php endif; ?>
		<form action="options.php" method="post">
			<?php
			settings_fields( 'talkieon_lc' );
			do_settings_sections( 'talkieon-live-chat' );
			submit_button();
			?>
		</form>
		<?php if ( '' !== $settings['workspace_id'] ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link that connects another Talkieon account */
					esc_html__( 'Using another Talkieon workspace or website? %s', 'talkieon-live-chat' ),
					'<a href="' . esc_url( talkieon_lc_connect_url( false ) ) . '">' . esc_html__( 'Connect again', 'talkieon-live-chat' ) . '</a>'
				);
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function talkieon_lc_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( talkieon_lc_settings_url() ) . '">' . esc_html__( 'Settings', 'talkieon-live-chat' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'talkieon_lc_action_links' );

/**
 * Nudge on the Plugins screen until a Workspace ID is saved.
 */
function talkieon_lc_setup_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = talkieon_lc_get_settings();
	if ( '' !== $settings['workspace_id'] ) {
		return;
	}
	echo '<div class="notice notice-info"><p>';
	printf(
		/* translators: %s: link to the settings page */
		esc_html__( 'Talkieon Live Chat is almost ready. %s to show the chat on your site.', 'talkieon-live-chat' ),
		'<a href="' . esc_url( talkieon_lc_settings_url() ) . '">' . esc_html__( 'Connect your Talkieon account', 'talkieon-live-chat' ) . '</a>'
	);
	echo '</p></div>';
}
add_action( 'admin_notices', 'talkieon_lc_setup_notice' );
