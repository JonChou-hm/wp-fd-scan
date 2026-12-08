<?php
/**
 * Admin bar notification: unread conversation bubble in the WordPress header.
 *
 * Loaded on the front end as well, so an administrator sees new messages on
 * any screen without opening the plugin.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Admin_Bar
 */
class Modir20_SC_Admin_Bar {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'menu' ), 90 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );

		// Counts must never look stale after new activity.
		add_action( 'm20sc_new_conversation', array( __CLASS__, 'flush' ) );
		add_action( 'm20sc_visitor_message', array( __CLASS__, 'flush' ) );
		add_action( 'm20sc_admin_reply', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Capability required to see the bubble.
	 *
	 * @return bool
	 */
	private static function allowed() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$cap = (string) Modir20_SC_Settings::get( 'general', 'capability', 'manage_options' );
		$cap = $cap ? $cap : 'manage_options';

		return current_user_can( $cap );
	}

	/**
	 * Drop the short lived count cache.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( 'm20sc_counts' );
	}

	/**
	 * Cached counters used by the bubble and the REST refresh.
	 *
	 * @return array{unread:int,pending:int}
	 */
	public static function counts() {
		$cached = get_transient( 'm20sc_counts' );

		if ( is_array( $cached ) ) {
			return wp_parse_args( $cached, array( 'unread' => 0, 'pending' => 0 ) );
		}

		global $wpdb;

		$table = Modir20_SC_DB::conversations();

		$counts = array(
			'unread'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE unread_admin > 0" ), // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			'pending' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE status = 'pending'" ), // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		);

		set_transient( 'm20sc_counts', $counts, MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * Add the header node.
	 *
	 * @param WP_Admin_Bar $bar Admin bar instance.
	 * @return void
	 */
	public static function menu( $bar ) {
		if ( ! self::allowed() || ! is_admin_bar_showing() ) {
			return;
		}

		$counts = self::counts();
		$unread = (int) $counts['unread'];

		$title = sprintf(
			'<span class="m20sc-bar-dot" aria-hidden="true"></span>%1$s<span class="m20sc-bar-count%2$s" id="m20sc-bar-count"%3$s>%4$s</span>',
			esc_html__( 'گفتگوها', 'modir20-smart-chat' ),
			$unread > 0 ? ' is-on' : '',
			$unread > 0 ? '' : ' hidden',
			esc_html( number_format_i18n( $unread ) )
		);

		$bar->add_node(
			array(
				'id'    => 'm20sc-unread',
				'title' => $title,
				'href'  => add_query_arg( array( 'page' => 'm20sc-conversations' ), admin_url( 'admin.php' ) ),
				'meta'  => array(
					'title' => __( 'گفتگوهای در انتظار پاسخ در Modir20 Smart Chat', 'modir20-smart-chat' ),
				),
			)
		);
	}

	/**
	 * Enqueue the small polling script for capable users.
	 *
	 * @return void
	 */
	public static function assets() {
		if ( ! self::allowed() || ! is_admin_bar_showing() ) {
			return;
		}

		$relative = 'assets/js/admin-bar.js';

		wp_enqueue_script(
			'm20sc-admin-bar',
			M20SC_PLUGIN_URL . $relative,
			array(),
			M20SC_VERSION . '.' . (int) filemtime( M20SC_PLUGIN_DIR . $relative ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_filemtime
			true
		);

		wp_localize_script(
			'm20sc-admin-bar',
			'M20SC_BAR',
			array(
				'restUrl'  => esc_url_raw( rest_url( Modir20_SC_REST::NAMESPACE_V1 ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'interval' => 60000,
			)
		);

		wp_register_style( 'm20sc-admin-bar', false, array(), M20SC_VERSION );
		wp_enqueue_style( 'm20sc-admin-bar' );
		wp_add_inline_style( 'm20sc-admin-bar', self::css() );
	}

	/**
	 * Minimal styles so the bubble works on every screen (admin.css is not
	 * loaded outside the plugin screens on purpose).
	 *
	 * @return string
	 */
	private static function css() {
		return '#wpadminbar #wp-admin-bar-m20sc-unread .ab-item{display:flex;align-items:center;gap:6px;}'
			. '#wpadminbar #wp-admin-bar-m20sc-unread .m20sc-bar-dot{width:7px;height:7px;border-radius:50%;background:#10b981;box-shadow:0 0 0 3px rgba(16,185,129,.18);}'
			. '#wpadminbar #wp-admin-bar-m20sc-unread .m20sc-bar-count{display:inline-block;min-width:18px;padding:0 5px;background:#d63638;color:#fff;font-size:11px;font-weight:700;line-height:17px;text-align:center;border-radius:999px;}'
			. '#wpadminbar #wp-admin-bar-m20sc-unread .m20sc-bar-count[hidden]{display:none;}';
	}
}
