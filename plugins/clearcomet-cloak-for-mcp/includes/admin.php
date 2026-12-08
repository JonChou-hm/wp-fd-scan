<?php
/**
 * Cloak settings screen: Settings > Cloak for MCP. Loaded only in wp-admin (including admin-ajax).
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/admin-data.php';
require_once __DIR__ . '/admin-ajax.php';
require_once __DIR__ . '/admin-render.php';
require_once __DIR__ . '/admin-render2.php';
require_once __DIR__ . '/admin-page.php';

add_action( 'admin_init', 'blindpig_admin_maybe_upgrade' );
add_action( 'admin_init', 'blindpig_admin_maybe_dismiss' );
add_action( 'admin_init', 'blindpig_admin_maybe_turn_on' );
add_action( 'admin_menu', 'blindpig_admin_menu' );
add_action( 'admin_enqueue_scripts', 'blindpig_admin_assets' );
add_action( 'wp_ajax_cloak', 'blindpig_admin_ajax' );
add_action( 'admin_init', 'blindpig_admin_migration_notice' );
add_action( 'admin_notices', 'blindpig_admin_legacy_notice' ); // Own settings screen only (Guideline 11).
add_action( 'admin_notices', 'blindpig_admin_setup_notice' );
add_action( 'admin_notices', 'blindpig_admin_on_notice' );
add_filter( 'plugin_action_links_' . plugin_basename( BLINDPIG_FILE ), 'blindpig_admin_action_links' );
if ( function_exists( 'register_activation_hook' ) ) {
	register_activation_hook( BLINDPIG_FILE, 'blindpig_admin_maybe_upgrade' );
}

/** The SpeakEasy MCP options a site moving over may have (read, never changed or deleted by Cloak). */
const BLINDPIG_SPEAKEASY_OPTIONS = array(
	'settings' => 'speakeasy_mcp_settings',
	'key'      => 'speakeasy_mcp_key',
	'state'    => 'speakeasy_mcp_state',
	'log'      => 'speakeasy_mcp_log',
);

/**
 * Plugin-private state (not autoloaded): version and wizard status.
 */
function blindpig_admin_state() {
	return blindpig_state();
}

/**
 * Set state.
 *
 * @param array $state State to save.
 */
function blindpig_admin_set_state( array $state ) {
	update_option( 'blindpig_state', $state, false );
}

/**
 * Activation and admin_init both call the same load-time upgrade. A second call is a no-op once
 * the stored version is 4.0.8, so reactivating a configured site does not pause it.
 */
function blindpig_admin_maybe_upgrade() {
	if ( function_exists( 'blindpig_maybe_upgrade' ) ) {
		blindpig_maybe_upgrade();
	}
}

/**
 * Copy SpeakEasy MCP's options into Cloak's own options, once. The SpeakEasy MCP options are left exactly as
 * they are, so going back to SpeakEasy MCP still works. Plain-text keys are stored as fingerprints only.
 * If SpeakEasy MCP 3.x was set up (protection on, or the wizard finished), Cloak starts protecting straight away.
 * Settings from SpeakEasy MCP 2.x are converted below. The on/off value that conversion writes is kept.
 *
 * @param array $state Cloak state so far.
 * @return array State with migration notes.
 */
function blindpig_admin_migrate_speakeasy( array $state ) {
	if ( ! empty( $state['migrated_from'] ) || false !== get_option( 'blindpig_settings', false ) || false !== get_option( 'blindpig_key', false ) ) {
		return $state; // Cloak already has its own settings: never overwrite them.
	}
	$old_settings = get_option( BLINDPIG_SPEAKEASY_OPTIONS['settings'], null );
	$old_key      = get_option( BLINDPIG_SPEAKEASY_OPTIONS['key'], null );
	$old_state    = get_option( BLINDPIG_SPEAKEASY_OPTIONS['state'], null );
	$old_log      = get_option( BLINDPIG_SPEAKEASY_OPTIONS['log'], null );
	if ( ! is_array( $old_settings ) && ! is_array( $old_key ) && ! is_array( $old_state ) ) {
		return $state; // Nothing to bring over: a normal fresh install.
	}
	$old_state = is_array( $old_state ) ? $old_state : array();
	$from      = isset( $old_state['version'] ) ? (string) $old_state['version'] : '';
	$v2        = false;
	if ( is_array( $old_settings ) ) {
		if ( array_key_exists( 'on', $old_settings ) ) {
			$new = blindpig_admin_sanitize_settings( $old_settings );
		} else {
			$new = blindpig_admin_migrate_v2( $old_settings );
			$v2  = true;
		}
		update_option( 'blindpig_settings', $new, true );
	}
	if ( is_array( $old_key ) ) {
		$plain = isset( $old_key['key'] ) && is_string( $old_key['key'] ) && strlen( $old_key['key'] ) >= 20 ? $old_key['key'] : '';
		$prev  = isset( $old_key['prev'], $old_key['prev_until'] ) && is_string( $old_key['prev'] ) && strlen( $old_key['prev'] ) >= 20 && (int) $old_key['prev_until'] > time() ? $old_key['prev'] : '';
		blindpig_admin_store_key( $plain, $prev, $prev ? (int) $old_key['prev_until'] : 0 );
		unset( $plain, $prev );
	}
	if ( is_array( $old_log ) && false === get_option( 'blindpig_log', false ) ) {
		add_option( 'blindpig_log', $old_log, '', false );
	}
	$wizard = isset( $old_state['wizard'] ) && in_array( $old_state['wizard'], array( 'pending', 'done', 'skipped' ), true ) ? $old_state['wizard'] : '';
	if ( $v2 || ( ! empty( $old_state['upgraded_from'] ) && 'done' !== $wizard ) ) {
		$wizard                 = 'pending';
		$state['upgraded_from'] = '' !== $from ? $from : '2';
	} elseif ( '' === $wizard ) {
		$wizard = blindpig_is_on() ? 'done' : 'pending';
	}
	$state['wizard']           = $wizard;
	$state['migrated_from']    = 'speakeasy-mcp' . ( '' !== $from ? ' ' . $from : '' );
	$state['migrated_at']      = time();
	$state['migration_notice'] = true;
	return $state;
}

/**
 * Settings saved by SpeakEasy MCP 2.x, made ready: keep doors, helpers and access rules. The bundled preset's
 * first range is added unless it had been switched off. This function sets "on" false in the returned array
 * so the owner can turn protection on after review. The upgrade routine does not flip that back on.
 *
 * @param array $old 2.x settings.
 */
function blindpig_admin_migrate_v2( array $old ) {
	$off = ( isset( $old['builtin_off'] ) && is_array( $old['builtin_off'] ) ) ? array_map( 'blindpig_guest_key', $old['builtin_off'] ) : array();
	$new = $old;
	unset( $new['paused'], $new['builtin_off'], $new['builtin_key_off'], $new['builtin_key_until'] );
	$new['guests'] = ( isset( $old['guests'] ) && is_array( $old['guests'] ) ) ? array_values( $old['guests'] ) : array();
	$claude        = blindpig_presets()['claude'];
	if ( ! in_array( blindpig_guest_key( $claude['cidr'] ), $off, true ) ) {
		array_unshift(
			$new['guests'],
			array(
				'cidr'   => $claude['cidr'],
				'label'  => $claude['label'],
				'on'     => true,
				'preset' => 'claude',
				'added'  => time(),
			)
		);
	}
	$new       = blindpig_admin_sanitize_settings( $new );
	$new['on'] = false;
	return $new;
}

/**
 * True if SpeakEasy MCP (the plugin Cloak replaces) is still installed.
 */
function blindpig_admin_speakeasy_installed() {
	return defined( 'WP_PLUGIN_DIR' ) && is_dir( WP_PLUGIN_DIR . '/speakeasy-mcp' );
}

/**
 * True if SpeakEasy MCP is still active.
 */
function blindpig_admin_speakeasy_active() {
	return function_exists( 'is_plugin_active' ) && is_plugin_active( 'speakeasy-mcp/speakeasy-mcp.php' );
}

/**
 * "Dismiss" link on the move-over notice.
 */
function blindpig_admin_maybe_dismiss() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is checked right here.
	if ( ! isset( $_GET['blindpig_dismiss'], $_GET['_wpnonce'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$what = sanitize_key( wp_unslash( $_GET['blindpig_dismiss'] ) );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'blindpig_dismiss_' . $what ) ) {
		return;
	}
	// phpcs:enable
	$state = blindpig_admin_state();
	if ( 'migration' === $what ) {
		$state['migration_notice'] = false;
	} elseif ( 'legacy' === $what ) {
		$state['legacy_notice_off'] = time();
	} elseif ( 'on' === $what ) {
		$state['on_notice']           = false;
		$state['on_notice_dismissed'] = true;
	}
	blindpig_admin_set_state( $state );
}

/**
 * Dismiss url.
 *
 * @param string $what What to dismiss: migration or legacy.
 */
function blindpig_admin_dismiss_url( $what ) {
	return wp_nonce_url( add_query_arg( 'blindpig_dismiss', $what ), 'blindpig_dismiss_' . $what );
}

/**
 * Turn-on URL for the fresh-install notice.
 */
function blindpig_admin_turn_on_url() {
	return wp_nonce_url( add_query_arg( 'cloak_turn_on', '1' ), 'cloak_turn_on' );
}

/**
 * One click from the fresh-install notice. Stores on = true and clears the setup-pending marker.
 */
function blindpig_admin_maybe_turn_on() {
	if ( ! isset( $_GET['cloak_turn_on'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked here.
		return;
	}
	check_admin_referer( 'cloak_turn_on' );
	if ( blindpig_disabled() ) {
		return;
	}
	$settings       = blindpig_settings();
	$settings['on'] = true;
	update_option( 'blindpig_settings', $settings, true );
	blindpig_clear_setup_pending();
	wp_safe_redirect( remove_query_arg( array( 'cloak_turn_on', '_wpnonce' ) ) );
	exit;
}

/**
 * Fresh install, still paused: stays until the owner turns Cloak on. Not dismissible.
 */
function blindpig_admin_setup_notice() {
	if ( ! current_user_can( 'manage_options' ) || blindpig_disabled() || blindpig_is_on() ) {
		return;
	}
	$state = blindpig_admin_state();
	if ( empty( $state['setup_pending'] ) ) {
		return;
	}
	echo '<div class="notice notice-warning cloak-setup-notice"><p>';
	echo esc_html__( 'Cloak is installed but not protecting yet. The switch is paused, so MCP routes stay visible. Turn it on when you want strangers to get a 404.', 'clearcomet-cloak-for-mcp' );
	echo ' <a class="button button-primary" href="' . esc_url( blindpig_admin_turn_on_url() ) . '">' . esc_html__( 'Turn on', 'clearcomet-cloak-for-mcp' ) . '</a>';
	echo ' <a class="button" href="' . esc_url( blindpig_admin_url() ) . '">' . esc_html__( 'Open settings', 'clearcomet-cloak-for-mcp' ) . '</a>';
	echo '</p></div>';
}

/**
 * One-time notice: Cloak is on, and how to let an app in. Shown until an admin dismisses it.
 * Hidden while protection is paused, so the notice does not say "on" when the door is open.
 */
function blindpig_admin_on_notice() {
	if ( ! current_user_can( 'manage_options' ) || blindpig_paused() ) {
		return;
	}
	$state = blindpig_admin_state();
	if ( empty( $state['on_notice'] ) ) {
		return;
	}
	echo '<div class="notice notice-info cloak-on-notice"><p>';
	echo esc_html__( 'Cloak is on. MCP and Abilities routes stay off the public index, and a stranger gets a 404. Your browser gets in when it sends the REST nonce. AI assistants and bots that WordPress has already logged in get in too. An application password does not, unless you turn that rule on. A missing or rejected token still gets a 404. You can also allow an assistant with a secret key (X-Cloak-Key), a guest IP, or by setting the door to Unlisted so the address itself answers.', 'clearcomet-cloak-for-mcp' );
	echo ' <a href="' . esc_url( blindpig_admin_url() ) . '">' . esc_html__( 'Open Cloak settings', 'clearcomet-cloak-for-mcp' ) . '</a>';
	echo ' <a href="' . esc_url( blindpig_admin_dismiss_url( 'on' ) ) . '">' . esc_html__( 'Dismiss', 'clearcomet-cloak-for-mcp' ) . '</a>';
	echo '</p></div>';
}

/**
 * Menu.
 */
function blindpig_admin_menu() {
	add_options_page(
		__( 'Cloak for MCP', 'clearcomet-cloak-for-mcp' ),
		__( 'Cloak for MCP', 'clearcomet-cloak-for-mcp' ),
		'manage_options',
		'clearcomet-cloak-for-mcp',
		'blindpig_admin_page'
	);
}

/**
 * Url.
 *
 * @param string $view View anchor ('' for Home).
 */
function blindpig_admin_url( $view = '' ) {
	return admin_url( 'options-general.php?page=clearcomet-cloak-for-mcp' ) . ( '' !== $view ? '#' . $view : '' );
}

/**
 * Action links.
 *
 * @param array $links Plugin action links.
 */
function blindpig_admin_action_links( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( blindpig_admin_url() ) . '">' . esc_html__( 'Settings', 'clearcomet-cloak-for-mcp' ) . '</a>' );
	}
	return $links;
}

/**
 * Set up = protection is on, or the owner finished the wizard and later paused on purpose.
 */
function blindpig_admin_is_set_up() {
	$state = blindpig_admin_state();
	return blindpig_is_on() || ( isset( $state['wizard'] ) && 'done' === $state['wizard'] );
}


/**
 * Clears the leftover migration flag once SpeakEasy MCP is gone. Runs on admin_init; it never prints a notice.
 */
function blindpig_admin_migration_notice() {
	$state = blindpig_admin_state();
	if ( ! current_user_can( 'manage_options' ) || empty( $state['migration_notice'] ) ) {
		return;
	}
	if ( ! blindpig_admin_speakeasy_installed() ) {
		$state['migration_notice'] = false; // SpeakEasy MCP is gone: job done.
		blindpig_admin_set_state( $state );
		return;
	}
	// Moves from the older plugin happen silently; no notice is shown.
}

/**
 * Apps seen knocking with the old X-Speakeasy-Key header: array of ip => array( first, last, visits ), newest first.
 */
function blindpig_admin_legacy_seen() {
	$seen = get_option( 'blindpig_legacy', array() );
	$seen = is_array( $seen ) ? array_filter( $seen, 'is_array' ) : array();
	uasort(
		$seen,
		function ( $a, $b ) {
			return (int) ( $b[1] ?? 0 ) - (int) ( $a[1] ?? 0 );
		}
	);
	return $seen;
}

/**
 * Gentle note listing apps that still use the old header (only on the plugin's own settings screen, dismissible).
 */
function blindpig_admin_legacy_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'settings_page_clearcomet-cloak-for-mcp' !== $screen->id ) {
		return;
	}
	$seen  = blindpig_admin_legacy_seen();
	$state = blindpig_admin_state();
	if ( array() === $seen ) {
		return;
	}
	$latest = max( array_map( 'intval', wp_list_pluck( $seen, 1 ) ) );
	if ( ! empty( $state['legacy_notice_off'] ) && (int) $state['legacy_notice_off'] >= $latest ) {
		return; // Dismissed, and no old-header visit since.
	}
	$items = array();
	foreach ( array_slice( $seen, 0, 5, true ) as $ip => $s ) {
		/* translators: 1: IP address, 2: time last seen. */
		$items[] = sprintf( __( '%1$s (last seen %2$s)', 'clearcomet-cloak-for-mcp' ), $ip, blindpig_admin_time( (int) $s[1] ) );
	}
	$open = blindpig_legacy_header_ok();
	echo '<div class="notice notice-warning blindpig-legacy-notice"><p>';
	echo esc_html(
		$open
			/* translators: 1: date, 2: list of addresses. */
			? sprintf( __( 'Some apps still knock with the old key header. It works until %1$s; switch them to X-Cloak-Key (same key) before then. Seen from: %2$s.', 'clearcomet-cloak-for-mcp' ), wp_date( get_option( 'date_format', 'F j, Y' ), blindpig_legacy_header_until() ), implode( ', ', $items ) )
			/* translators: %s: list of addresses. */
			: sprintf( __( 'The old key header is no longer accepted. These apps last used it and need X-Cloak-Key instead: %s.', 'clearcomet-cloak-for-mcp' ), implode( ', ', $items ) )
	);
	echo ' <a href="' . esc_url( blindpig_admin_dismiss_url( 'legacy' ) ) . '">' . esc_html__( 'Dismiss', 'clearcomet-cloak-for-mcp' ) . '</a></p></div>';
}

/**
 * Assets.
 *
 * @param string $hook Admin page hook suffix.
 */
function blindpig_admin_assets( $hook ) {
	if ( 'settings_page_clearcomet-cloak-for-mcp' !== $hook ) {
		return; // Our assets load on our own page only.
	}
	$base = plugin_dir_url( BLINDPIG_FILE ) . 'assets/';
	wp_enqueue_style( 'clearcomet-cloak-for-mcp-admin', $base . 'admin.css', array(), BLINDPIG_VERSION );
	wp_enqueue_script( 'clearcomet-cloak-for-mcp-admin', $base . 'admin.js', array(), BLINDPIG_VERSION, true );
	wp_add_inline_script(
		'clearcomet-cloak-for-mcp-admin',
		'window.CloakWP = ' . wp_json_encode(
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'cloak' ),
				'state' => blindpig_admin_js_state(),
				'i18n'  => blindpig_admin_js_strings(),
			)
		) . ';',
		'before'
	);
}

/**
 * Js strings.
 */
function blindpig_admin_js_strings() {
	return array(
		'onTitle'    => __( 'On. Hidden routes answer 404, and they stay off the public index.', 'clearcomet-cloak-for-mcp' ),
		'onSub'      => __( 'Your browser gets in with the REST nonce. AI assistants and bots that WordPress has already logged in get in too. An application password needs the access rule, a secret key, or a guest IP.', 'clearcomet-cloak-for-mcp' ),
		'setupTitle' => __( 'Paused. Cloak is not protecting yet.', 'clearcomet-cloak-for-mcp' ),
		'setupSub'   => __( 'The switch is off. Turn it on when you want strangers to get a 404.', 'clearcomet-cloak-for-mcp' ),
		'offTitle'   => __( 'Paused. Hidden routes answer normally.', 'clearcomet-cloak-for-mcp' ),
		'offSub'     => '',
		'onLabel'    => __( 'Door’s shut:', 'clearcomet-cloak-for-mcp' ),
		'onLabel2'   => __( 'strangers see nothing', 'clearcomet-cloak-for-mcp' ),
		'offLabel'   => __( 'Paused:', 'clearcomet-cloak-for-mcp' ),
		'offLabel2'  => __( 'connections are visible', 'clearcomet-cloak-for-mcp' ),
		'password'   => __( 'Password?', 'clearcomet-cloak-for-mcp' ),
		'pausedTag'  => __( 'Paused', 'clearcomet-cloak-for-mcp' ),
		'locked'     => __( 'Locked by the emergency off switch in wp-config.php. Remove it to use this switch.', 'clearcomet-cloak-for-mcp' ),
		'failed'     => __( 'That didn’t save. Reload the page and try again.', 'clearcomet-cloak-for-mcp' ),
		'copied'     => __( 'Copied. Paste it into your app.', 'clearcomet-cloak-for-mcp' ),
		'copyFail'   => __( 'Couldn’t copy automatically. Select the key and copy it by hand.', 'clearcomet-cloak-for-mcp' ),
		'noKeyHeld'  => __( 'For safety, Cloak shows a key only once, right after it is made. Make a new key to fill it in here.', 'clearcomet-cloak-for-mcp' ),
		'checking'   => __( 'Checking…', 'clearcomet-cloak-for-mcp' ),
		'confirmOff' => __( 'Turn the secret key off? Apps that use it will stop getting in right away.', 'clearcomet-cloak-for-mcp' ),
		'confirmGen' => __( 'Make a brand-new key? The current key stops working right away.', 'clearcomet-cloak-for-mcp' ),
		'confirmNew' => __( 'Make a new key? Your current key keeps working for 24 hours so you can update your apps.', 'clearcomet-cloak-for-mcp' ),
		'confirmRm'  => __( 'Remove this helper?', 'clearcomet-cloak-for-mcp' ),
		'confirmImp' => __( 'Replace your Cloak settings with the imported file? (Keys are never imported.)', 'clearcomet-cloak-for-mcp' ),
		'confirmRng' => __( 'Go back to the Cloudflare list that came with the plugin?', 'clearcomet-cloak-for-mcp' ),
		'confirmClr' => __( 'Clear the activity log?', 'clearcomet-cloak-for-mcp' ),
		'confirmAdm' => __( 'Turning this off means you (and the block editor) can’t use hidden connections from wp-admin. Continue?', 'clearcomet-cloak-for-mcp' ),
		'needAddr'   => __( 'Enter an address, for example 198.51.100.24', 'clearcomet-cloak-for-mcp' ),
		'badKey'     => __( 'That key won’t work: use at least 20 characters, only letters, digits, “_” and “-”.', 'clearcomet-cloak-for-mcp' ),
	);
}

/**
 * State the page script needs. Never contains a key.
 */
function blindpig_admin_js_state() {
	$state = blindpig_admin_state();
	return array(
		'paused'      => blindpig_paused(),
		'setUp'       => blindpig_admin_is_set_up(),
		'pauseLocked' => blindpig_disabled(),
		'hasKey'      => blindpig_has_live_key(),
		'wizard'      => isset( $state['wizard'] ) ? $state['wizard'] : 'skipped',
	);
}
