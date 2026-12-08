<?php
/**
 * Plugin Name:       Tavirio Chat
 * Description:       AI chat for your website and WooCommerce shop: answers customers' questions about products, delivery and orders right away, and hands the conversation to your team when needed.
 * Version:           2.0.2
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Tavirio Core sp. z o.o.
 * Author URI:        https://tavirio.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tavirio-chat
 *
 * @package TavirioChat
 */

defined( 'ABSPATH' ) || exit;

define( 'TAVIRIO_CHAT_VERSION', '2.0.2' );
define( 'TAVIRIO_CHAT_CHECK_OPTION', 'tavirio_chat_site_check' );
define( 'TAVIRIO_CHAT_OPTION', 'tavirio_chat_settings' );
define( 'TAVIRIO_CHAT_SERVICE_URL', 'https://app.chat.tavirio.com' );

/**
 * Settings saved after connecting (no password or panel key is ever stored here).
 *
 * @return array{project_id: string, base_url: string, identity_secret: string, project_name: string, panel_url: string, footer_fallback: bool, customer_orders: bool}
 */
function tavirio_chat_settings() {
	$saved = get_option( TAVIRIO_CHAT_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	return array(
		'project_id'      => isset( $saved['project_id'] ) ? (string) $saved['project_id'] : '',
		'base_url'        => isset( $saved['base_url'] ) ? (string) $saved['base_url'] : tavirio_chat_service_url(),
		'identity_secret' => isset( $saved['identity_secret'] ) ? (string) $saved['identity_secret'] : '',
		'project_name'    => isset( $saved['project_name'] ) ? (string) $saved['project_name'] : '',
		'panel_url'       => isset( $saved['panel_url'] ) ? (string) $saved['panel_url'] : '',
		'footer_fallback' => ! empty( $saved['footer_fallback'] ),
		'customer_orders' => ! isset( $saved['customer_orders'] ) || ! empty( $saved['customer_orders'] ),
	);
}

/** The Tavirio Chat service address (a filter lets a test site use another one). */
function tavirio_chat_service_url() {
	return untrailingslashit( (string) apply_filters( 'tavirio_chat_service_url', TAVIRIO_CHAT_SERVICE_URL ) );
}

/** The older plugin downloaded from the Tavirio panel is still active: it already shows the chat. */
function tavirio_chat_legacy_active() {
	return defined( 'AICC_PROJECT_ID' );
}

/** Is the chat ready to show on the site? */
function tavirio_chat_ready() {
	$settings = tavirio_chat_settings();

	return ! tavirio_chat_legacy_active() && '' !== $settings['project_id'];
}

/*
------------------------------------------------------------------ *
 * Site: the chat window
 * ------------------------------------------------------------------ */

/** Attributes that keep cache and optimisation plugins from merging or delaying the chat script. */
function tavirio_chat_no_optimize_attributes() {
	return array(
		'data-no-optimize' => '1',
		'data-no-defer'    => '1',
		'data-no-minify'   => '1',
		'data-cfasync'     => 'false',
		'nowprocket'       => true,
		// Cookie banners (Cookiebot, Termly) must not hold the chat back: it sets no tracking cookies before the customer writes.
		'data-cookieconsent' => 'ignore',
		'data-categories'    => 'essential',
	);
}

/** The chat settings for the page (the chat starts even when an optimisation plugin moves the script). */
function tavirio_chat_config_script() {
	$settings = tavirio_chat_settings();

	return 'window.TavirioChatConfig=' . wp_json_encode(
		array(
			'projectId' => $settings['project_id'],
			'baseUrl'   => $settings['base_url'],
		)
	) . ';';
}

/** Signed-in WooCommerce customers can check their orders in the chat (only with a connected WooCommerce). */
function tavirio_chat_customer_orders_enabled() {
	$settings = tavirio_chat_settings();

	return $settings['customer_orders'] && strlen( $settings['identity_secret'] ) >= 32 && function_exists( 'wc_get_orders' );
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! tavirio_chat_ready() ) {
			return;
		}
		$settings = tavirio_chat_settings();
		// "Pages without a footer": the script goes into the page header (wp_head) instead of the footer, deferred.
		wp_enqueue_script(
			'tavirio-chat-widget',
			$settings['base_url'] . '/tavirio-chat.js',
			array(),
			TAVIRIO_CHAT_VERSION,
			array(
				'in_footer' => ! $settings['footer_fallback'],
				'strategy'  => 'defer',
			)
		);
		if ( tavirio_chat_customer_orders_enabled() && is_user_logged_in() ) {
			wp_add_inline_script(
				'tavirio-chat-widget',
				'window.AICommerceChatWooIdentityEndpoint=' . wp_json_encode( rest_url( 'tavirio-chat/v1/identity' ) ) . ';',
				'before'
			);
		}
	}
);

add_action(
	'wp_head',
	static function () {
		if ( tavirio_chat_ready() ) {
			wp_print_inline_script_tag( tavirio_chat_config_script(), tavirio_chat_no_optimize_attributes() );
		}
	},
	1
);

add_filter(
	'script_loader_tag',
	static function ( $tag, $handle ) {
		if ( 'tavirio-chat-widget' !== $handle ) {
			return $tag;
		}
		$settings   = tavirio_chat_settings();
		$attributes = sprintf(
			' data-project-id="%s" data-base-url="%s" data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" nowprocket data-cookieconsent="ignore" data-categories="essential"',
			esc_attr( $settings['project_id'] ),
			esc_url( $settings['base_url'] )
		);

		return preg_replace( '/<script\s/', '<script' . $attributes . ' ', (string) $tag, 1 ) ?? $tag;
	},
	10,
	2
);

// Cache and optimisation plugins must not merge, minify or delay the chat script.
$tavirio_chat_exclude = static function ( $excludes ) {
	return array_merge( (array) $excludes, array( 'tavirio-chat.js', 'TavirioChatConfig' ) );
};
foreach ( array( 'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc', 'rocket_delay_js_exclusions', 'rocket_exclude_js', 'rocket_exclude_defer_js', 'sgo_js_minify_exclude', 'sgo_javascript_combine_exclude', 'sgo_js_async_exclude' ) as $tavirio_chat_filter ) {
	add_filter( $tavirio_chat_filter, $tavirio_chat_exclude );
}
// Complianz: the chat script is not blocked until consent.
add_filter(
	'cmplz_whitelisted_script_tags',
	static function ( $tags ) {
		return array_merge( (array) $tags, array( 'tavirio-chat.js', 'TavirioChatConfig' ) );
	}
);
add_filter(
	'autoptimize_filter_js_exclude',
	static function ( $excludes ) {
		return (string) $excludes . ', tavirio-chat.js, TavirioChatConfig';
	}
);

/*
------------------------------------------------------------------ *
 * WooCommerce: which orders came after a chat conversation
 * ------------------------------------------------------------------ */

/**
 * The chat window keeps the conversation number in the first-party cookie "tavirio_conversation" (14 days, only after
 * the customer wrote in the chat). The number is saved in the order (meta _tavirio_conversation). Nothing else.
 */
function tavirio_chat_conversation_from_cookie() {
	$value = isset( $_COOKIE['tavirio_conversation'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['tavirio_conversation'] ) ) : '';

	return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value ) ? $value : null;
}

/**
 * Saves the conversation number in a new order.
 *
 * @param mixed $order WooCommerce order.
 */
function tavirio_chat_mark_order( $order ) {
	if ( ! tavirio_chat_ready() ) {
		return;
	}
	$conversation = tavirio_chat_conversation_from_cookie();
	if ( null !== $conversation && is_object( $order ) && method_exists( $order, 'update_meta_data' ) ) {
		$order->update_meta_data( '_tavirio_conversation', $conversation );
	}
}
add_action( 'woocommerce_checkout_create_order', 'tavirio_chat_mark_order', 10, 1 );
add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'tavirio_chat_mark_order', 10, 1 );

/*
 * A signed-in customer asks the chat about their orders: the site confirms who they are with a short-lived signed
 * note (customer ID, e-mail, order numbers), so they do not type their e-mail again. Only with a connected WooCommerce.
 */
add_action(
	'rest_api_init',
	static function () {
		if ( ! tavirio_chat_ready() || ! tavirio_chat_customer_orders_enabled() ) {
			return;
		}
		register_rest_route(
			'tavirio-chat/v1',
			'/identity',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return is_user_logged_in();
				},
				'callback'            => 'tavirio_chat_identity_proof',
			)
		);
	}
);

/** The signed note for the chat (valid 2 minutes). */
function tavirio_chat_identity_proof() {
	$user = wp_get_current_user();
	if ( ! $user->exists() || ! is_email( $user->user_email ) ) {
		return new WP_Error( 'tavirio_chat_customer_unavailable', __( 'The customer cannot be confirmed.', 'tavirio-chat' ), array( 'status' => 401 ) );
	}
	$order_ids = wc_get_orders(
		array(
			'customer_id' => $user->ID,
			'limit'       => 50,
			'return'      => 'ids',
			'orderby'     => 'date',
			'order'       => 'DESC',
		)
	);
	$order_ids = array_values( array_map( 'intval', array_filter( (array) $order_ids ) ) );
	if ( array() === $order_ids ) {
		return new WP_Error( 'tavirio_chat_orders_unavailable', __( 'There are no orders to confirm.', 'tavirio-chat' ), array( 'status' => 404 ) );
	}
	$settings  = tavirio_chat_settings();
	$issued_at = time();
	$payload   = wp_json_encode(
		array(
			'project_id'        => $settings['project_id'],
			'customer_id'       => (string) $user->ID,
			'email'             => (string) $user->user_email,
			'order_ids'         => $order_ids,
			'storefront_origin' => untrailingslashit( home_url() ),
			'iat'               => $issued_at,
			'exp'               => $issued_at + 120,
			'nonce'             => bin2hex( random_bytes( 16 ) ),
		),
		JSON_UNESCAPED_SLASHES
	);
	if ( ! is_string( $payload ) ) {
		return new WP_Error( 'tavirio_chat_proof_failed', __( 'The confirmation could not be created.', 'tavirio-chat' ), array( 'status' => 500 ) );
	}
	$signature = rtrim( strtr( base64_encode( hash_hmac( 'sha256', $payload, $settings['identity_secret'], true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe signature, not obfuscation.
	$response  = rest_ensure_response(
		array(
			'payload'   => $payload,
			'signature' => $signature,
		)
	);
	$response->header( 'Cache-Control', 'private, no-store, max-age=0' );

	return $response;
}

/*
------------------------------------------------------------------ *
 * After connecting: clear the page cache and check that the chat is really on the site
 * ------------------------------------------------------------------ */

/** Clears the page cache of popular cache plugins, so visitors get pages with the chat right away. */
function tavirio_chat_flush_caches() {
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
	if ( function_exists( 'wpfc_clear_all_cache' ) ) {
		wpfc_clear_all_cache( true );
	}
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache();
	}
	if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
		autoptimizeCache::clearall();
	}
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the cache plugins' own "clear everything" actions.
	do_action( 'litespeed_purge_all' );
	do_action( 'breeze_clear_all_cache' );
	do_action( 'cache_enabler_clear_complete_cache' );
	// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
}

/**
 * Directives of a Content-Security-Policy header that would block the chat (script, window, connection).
 *
 * @param string $policy The header value.
 * @return string[] Missing directives, e.g. "script-src".
 */
function tavirio_chat_csp_blocks( $policy ) {
	$host       = (string) wp_parse_url( tavirio_chat_service_url(), PHP_URL_HOST );
	$directives = array();
	foreach ( explode( ';', strtolower( (string) $policy ) ) as $part ) {
		$words = preg_split( '/\s+/', trim( $part ) );
		if ( is_array( $words ) && '' !== $words[0] ) {
			$directives[ array_shift( $words ) ] = $words;
		}
	}
	$missing = array();
	foreach ( array(
		'script-src'  => array( 'script-src', 'default-src' ),
		'frame-src'   => array( 'frame-src', 'child-src', 'default-src' ),
		'connect-src' => array( 'connect-src', 'default-src' ),
	) as $name => $order ) {
		foreach ( $order as $directive ) {
			if ( isset( $directives[ $directive ] ) ) {
				$sources = $directives[ $directive ];
				$allowed = in_array( '*', $sources, true ) || in_array( 'https:', $sources, true );
				foreach ( $sources as $source ) {
					$allowed = $allowed || false !== strpos( $source, $host ) || ( 0 === strpos( $source, 'https://*.' ) && str_ends_with( $host, substr( $source, 9 ) ) );
				}
				if ( ! $allowed ) {
					$missing[] = $name;
				}
				break;
			}
		}
	}

	return $missing;
}

/**
 * Opens the home page as a visitor would and looks for the chat.
 *
 * @return array{time:int, status:string, csp:string[]} status: found | missing | unreachable
 */
function tavirio_chat_check_home() {
	$response = wp_remote_get(
		add_query_arg( 'tavirio_check', time(), home_url( '/' ) ),
		array(
			'timeout'     => 15,
			'redirection' => 3,
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
		)
	);
	if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 400 ) {
		return array(
			'time'   => time(),
			'status' => 'unreachable',
			'csp'    => array(),
		);
	}
	$body = (string) wp_remote_retrieve_body( $response );
	$csp  = (string) wp_remote_retrieve_header( $response, 'content-security-policy' );

	return array(
		'time'   => time(),
		'status' => false !== strpos( $body, '/tavirio-chat.js' ) ? 'found' : 'missing', // the settings line in the header is not enough — the chat needs the script
		'csp'    => '' !== $csp ? tavirio_chat_csp_blocks( $csp ) : array(),
	);
}

/**
 * Clears the cache and checks the site; when the theme has no usual footer, switches on "Pages without a footer" by itself
 * and checks again. The result is shown in Settings → Tavirio Chat.
 *
 * @return array The saved check.
 */
function tavirio_chat_check_site() {
	if ( ! tavirio_chat_ready() ) {
		delete_option( TAVIRIO_CHAT_CHECK_OPTION );
		return array();
	}
	tavirio_chat_flush_caches();
	$check         = tavirio_chat_check_home();
	$check['auto'] = false;
	$settings      = tavirio_chat_settings();
	if ( 'missing' === $check['status'] && ! $settings['footer_fallback'] ) {
		$saved                    = get_option( TAVIRIO_CHAT_OPTION, array() );
		$saved                    = is_array( $saved ) ? $saved : array();
		$saved['footer_fallback'] = true;
		update_option( TAVIRIO_CHAT_OPTION, $saved, false );
		tavirio_chat_flush_caches();
		$second = tavirio_chat_check_home();
		if ( 'found' === $second['status'] ) {
			$check         = $second;
			$check['auto'] = true;
		} else {
			$saved['footer_fallback'] = false;
			update_option( TAVIRIO_CHAT_OPTION, $saved, false );
		}
	}
	update_option( TAVIRIO_CHAT_CHECK_OPTION, $check, false );

	return $check;
}

add_action(
	'admin_post_tavirio_chat_check',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tavirio-chat' ) );
		}
		check_admin_referer( 'tavirio_chat_check' );
		tavirio_chat_check_site();
		wp_safe_redirect( tavirio_chat_settings_url() );
		exit;
	}
);

/*
------------------------------------------------------------------ *
 * Admin: Settings → Tavirio Chat
 * ------------------------------------------------------------------ */

add_action(
	'admin_menu',
	static function () {
		add_options_page( 'Tavirio Chat', 'Tavirio Chat', 'manage_options', 'tavirio-chat', 'tavirio_chat_render_settings' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=tavirio-chat' ) ) . '">' . esc_html__( 'Settings', 'tavirio-chat' ) . '</a>' );

		return $links;
	}
);

/**
 * The address the connecting page returns to.
 *
 * @param array $args Extra query arguments.
 * @return string
 */
function tavirio_chat_settings_url( array $args = array() ) {
	return add_query_arg( $args, admin_url( 'options-general.php?page=tavirio-chat' ) );
}

// "Connect with Tavirio Chat": a random value remembered for 15 minutes, then the Tavirio page (sign in, choose the project).
add_action(
	'admin_post_tavirio_chat_connect',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tavirio-chat' ) );
		}
		check_admin_referer( 'tavirio_chat_connect' );
		$state = wp_generate_password( 32, false, false );
		set_transient( 'tavirio_chat_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		$target = add_query_arg(
			array(
				'site_url'   => rawurlencode( home_url( '/' ) ),
				'return_url' => rawurlencode( tavirio_chat_settings_url() ),
				'state'      => $state,
			),
			tavirio_chat_service_url() . '/connect/wordpress'
		);
		wp_redirect( $target ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the Tavirio Chat service is on another domain by design.
		exit;
	}
);

// Back from Tavirio with a one-time code: the code is traded (server to server) for the chat ID.
add_action(
	'admin_init',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random "state" remembered for this user plays the nonce's role on the way back from the Tavirio page.
		if ( ! isset( $_GET['page'], $_GET['tavirio_code'], $_GET['state'] ) || 'tavirio-chat' !== $_GET['page'] ) {
			return;
		}
		$code  = sanitize_text_field( wp_unslash( $_GET['tavirio_code'] ) );
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$expected = get_transient( 'tavirio_chat_state_' . get_current_user_id() );
		delete_transient( 'tavirio_chat_state_' . get_current_user_id() );
		if ( ! is_string( $expected ) || '' === $expected || ! hash_equals( $expected, $state ) || 1 !== preg_match( '/^[A-Za-z0-9]{40}$/', $code ) ) {
			wp_safe_redirect( tavirio_chat_settings_url( array( 'tavirio_result' => 'expired' ) ) );
			exit;
		}
		$response = wp_remote_post(
			tavirio_chat_service_url() . '/api/wordpress-plugin/exchange',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'code'     => $code,
						'site_url' => home_url( '/' ),
					)
				),
			)
		);
		$body     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data     = is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : null;
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || null === $data || 1 !== preg_match( '/^[A-Za-z0-9-]{8,64}$/', (string) ( $data['project_id'] ?? '' ) ) ) {
			wp_safe_redirect( tavirio_chat_settings_url( array( 'tavirio_result' => 'failed' ) ) );
			exit;
		}
		$current = tavirio_chat_settings();
		update_option(
			TAVIRIO_CHAT_OPTION,
			array(
				'project_id'      => (string) $data['project_id'],
				'base_url'        => esc_url_raw( (string) ( $data['widget_base_url'] ?? tavirio_chat_service_url() ) ),
				'identity_secret' => (string) ( $data['identity_secret'] ?? '' ),
				'project_name'    => sanitize_text_field( (string) ( $data['project_name'] ?? '' ) ),
				'panel_url'       => esc_url_raw( (string) ( $data['panel_url'] ?? '' ) ),
				'footer_fallback' => $current['footer_fallback'],
				'customer_orders' => $current['customer_orders'],
			),
			false
		);
		tavirio_chat_check_site();
		wp_safe_redirect( tavirio_chat_settings_url( array( 'tavirio_result' => 'connected' ) ) );
		exit;
	}
);

add_action(
	'admin_post_tavirio_chat_disconnect',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tavirio-chat' ) );
		}
		check_admin_referer( 'tavirio_chat_disconnect' );
		delete_option( TAVIRIO_CHAT_OPTION );
		delete_option( TAVIRIO_CHAT_CHECK_OPTION );
		tavirio_chat_flush_caches();
		wp_safe_redirect( tavirio_chat_settings_url( array( 'tavirio_result' => 'disconnected' ) ) );
		exit;
	}
);

add_action(
	'admin_post_tavirio_chat_options',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tavirio-chat' ) );
		}
		check_admin_referer( 'tavirio_chat_options' );
		$saved                    = get_option( TAVIRIO_CHAT_OPTION, array() );
		$saved                    = is_array( $saved ) ? $saved : array();
		$saved['footer_fallback'] = ! empty( $_POST['footer_fallback'] );
		$saved['customer_orders'] = ! empty( $_POST['customer_orders'] );
		$manual                   = isset( $_POST['project_id'] ) ? sanitize_text_field( wp_unslash( $_POST['project_id'] ) ) : '';
		if ( '' !== $manual && empty( $saved['project_id'] ) ) {
			if ( 1 !== preg_match( '/^[A-Za-z0-9-]{8,64}$/', $manual ) ) {
				wp_safe_redirect( tavirio_chat_settings_url( array( 'tavirio_result' => 'bad_id' ) ) );
				exit;
			}
			$saved['project_id'] = $manual;
			$saved['base_url']   = tavirio_chat_service_url();
		}
		update_option( TAVIRIO_CHAT_OPTION, $saved, false );
		tavirio_chat_flush_caches();
		if ( tavirio_chat_ready() ) {
			update_option( TAVIRIO_CHAT_CHECK_OPTION, array_merge( tavirio_chat_check_home(), array( 'auto' => false ) ), false );
		}
		wp_safe_redirect( tavirio_chat_settings_url( array( 'tavirio_result' => 'saved' ) ) );
		exit;
	}
);

/** The result of the last site check, with a button to check again. */
function tavirio_chat_render_check() {
	$check = get_option( TAVIRIO_CHAT_CHECK_OPTION );
	if ( is_array( $check ) && isset( $check['status'] ) ) {
		if ( 'found' === $check['status'] ) {
			echo '<strong style="color:#008a20">' . esc_html__( '✓ The chat is on your home page.', 'tavirio-chat' ) . '</strong>';
			if ( ! empty( $check['auto'] ) ) {
				echo '<br />' . esc_html__( 'Your theme has no usual footer, so “Pages without a footer” was switched on automatically.', 'tavirio-chat' );
			}
		} elseif ( 'missing' === $check['status'] ) {
			echo '<strong style="color:#b32d2e">' . esc_html__( 'The chat was not found on your home page.', 'tavirio-chat' ) . '</strong><br />' . esc_html__( 'The page cache was cleared. If a cache or optimisation plugin, a page builder or a custom theme is used, clear its cache and check again. Still nothing? Write to hello@tavirio.com — we will help.', 'tavirio-chat' );
		} else {
			echo esc_html__( 'The site could not open its own home page to check (the server blocks it). Open the site and look for the chat window in the bottom corner.', 'tavirio-chat' );
		}
		if ( ! empty( $check['csp'] ) ) {
			$host = (string) wp_parse_url( tavirio_chat_service_url(), PHP_URL_HOST );
			echo '<p style="color:#b32d2e;margin-top:8px">' . esc_html__( 'A security setting of the site (Content-Security-Policy header) blocks the chat. Add this address to these parts of the header (in your security plugin or ask your hosting):', 'tavirio-chat' ) . '</p>';
			echo '<code>' . esc_html( implode( ', ', (array) $check['csp'] ) ) . ': https://' . esc_html( $host ) . '</code>';
		}
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px">
		<input type="hidden" name="action" value="tavirio_chat_check" />
		<?php wp_nonce_field( 'tavirio_chat_check' ); ?>
		<?php submit_button( __( 'Check the site', 'tavirio-chat' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php
}

/** Settings → Tavirio Chat. */
function tavirio_chat_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = tavirio_chat_settings();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
	$result   = isset( $_GET['tavirio_result'] ) ? sanitize_key( wp_unslash( $_GET['tavirio_result'] ) ) : '';
	$messages = array(
		'connected'    => array( 'success', __( 'Connected. The chat now shows on every page of the site.', 'tavirio-chat' ) ),
		'disconnected' => array( 'success', __( 'Disconnected. The chat no longer shows on the site.', 'tavirio-chat' ) ),
		'saved'        => array( 'success', __( 'Settings saved.', 'tavirio-chat' ) ),
		'expired'      => array( 'error', __( 'The connection took too long or was started in another window. Click “Connect with Tavirio Chat” again.', 'tavirio-chat' ) ),
		'failed'       => array( 'error', __( 'Tavirio Chat could not confirm the connection. Try again in a moment.', 'tavirio-chat' ) ),
		'bad_id'       => array( 'error', __( 'This does not look like a chat ID. Copy it from the Tavirio Chat panel.', 'tavirio-chat' ) ),
	);
	?>
	<div class="wrap">
		<h1>Tavirio Chat</h1>
		<?php if ( isset( $messages[ $result ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $messages[ $result ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $result ][1] ); ?></p></div>
		<?php endif; ?>
		<?php if ( tavirio_chat_legacy_active() ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'The older Tavirio Chat plugin (downloaded from the panel) is still active and already shows the chat. Deactivate it in Plugins, then connect here.', 'tavirio-chat' ); ?></p></div>
		<?php endif; ?>

		<?php if ( '' === $settings['project_id'] ) : ?>
			<p style="max-width:640px"><?php esc_html_e( 'Connect the site with your Tavirio Chat account. You will sign in to Tavirio Chat, choose the project and come back here — no keys to copy.', 'tavirio-chat' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tavirio_chat_connect" />
				<?php wp_nonce_field( 'tavirio_chat_connect' ); ?>
				<?php submit_button( __( 'Connect with Tavirio Chat', 'tavirio-chat' ), 'primary large', 'submit', false ); ?>
			</form>
			<p style="max-width:640px"><?php esc_html_e( 'No account yet? Write to hello@tavirio.com — we will create it and help you set up the chat.', 'tavirio-chat' ); ?></p>
		<?php else : ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Status', 'tavirio-chat' ); ?></th><td><strong><?php esc_html_e( 'Connected', 'tavirio-chat' ); ?></strong><?php echo '' !== $settings['project_name'] ? ' — ' . esc_html( $settings['project_name'] ) : ''; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Chat ID', 'tavirio-chat' ); ?></th><td><code><?php echo esc_html( $settings['project_id'] ); ?></code></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'On the site', 'tavirio-chat' ); ?></th><td><?php tavirio_chat_render_check(); ?></td></tr>
			</table>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( '' !== $settings['panel_url'] ? $settings['panel_url'] : $settings['base_url'] . '/dashboard' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the Tavirio Chat panel', 'tavirio-chat' ); ?></a>
				<?php esc_html_e( 'Appearance, answers and conversations are managed in the panel.', 'tavirio-chat' ); ?>
			</p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Options', 'tavirio-chat' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tavirio_chat_options" />
			<?php wp_nonce_field( 'tavirio_chat_options' ); ?>
			<table class="form-table" role="presentation">
				<?php if ( '' === $settings['project_id'] ) : ?>
				<tr>
					<th scope="row"><label for="tavirio-chat-project-id"><?php esc_html_e( 'Or enter the chat ID', 'tavirio-chat' ); ?></label></th>
					<td><input type="text" class="regular-text" id="tavirio-chat-project-id" name="project_id" value="" autocomplete="off" />
					<p class="description"><?php esc_html_e( 'Only if connecting does not work. Copy it from the Tavirio Chat panel (Settings → Connections and installation). Customers will not be able to check their orders without connecting.', 'tavirio-chat' ); ?></p></td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Orders in the chat', 'tavirio-chat' ); ?></th>
					<td><label><input type="checkbox" name="customer_orders" value="1" <?php checked( $settings['customer_orders'] ); ?> /> <?php esc_html_e( 'Signed-in WooCommerce customers can ask the chat about their orders without typing their e-mail', 'tavirio-chat' ); ?></label>
					<p class="description"><?php esc_html_e( 'Works when WooCommerce is connected in the Tavirio Chat panel.', 'tavirio-chat' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Pages without a footer', 'tavirio-chat' ); ?></th>
					<td><label><input type="checkbox" name="footer_fallback" value="1" <?php checked( $settings['footer_fallback'] ); ?> /> <?php esc_html_e( 'Load the chat in the page header, for pages built without the usual theme footer (e.g. a custom home page)', 'tavirio-chat' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save options', 'tavirio-chat' ) ); ?>
		</form>

		<?php if ( '' !== $settings['project_id'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tavirio_chat_disconnect" />
				<?php wp_nonce_field( 'tavirio_chat_disconnect' ); ?>
				<?php submit_button( __( 'Disconnect', 'tavirio-chat' ), 'delete', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

// A short note on the Plugins screen until the site is connected (goes away by itself once connected).
add_action(
	'admin_notices',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || null === $screen || 'plugins' !== $screen->id || tavirio_chat_ready() || tavirio_chat_legacy_active() ) {
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Tavirio Chat is installed. Connect it with your account to show the chat on the site.', 'tavirio-chat' ),
			esc_url( tavirio_chat_settings_url() ),
			esc_html__( 'Connect', 'tavirio-chat' )
		);
	}
);
