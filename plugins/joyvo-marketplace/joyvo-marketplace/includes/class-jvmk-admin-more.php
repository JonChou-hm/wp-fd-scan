<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing -- every form handler in this file starts with self::gate(), which calls check_admin_referer() before any posted value is read.
/**
 * wp-admin > Marketplace, the rest: abuse reports from buyers. (Pro adds returns & disputes, seller verification and
 * paying every approved withdrawal at once.)
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin extras.
 */
class JVMK_Admin_More {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		foreach ( array( 'report_decide' ) as $a ) {
			add_action( 'admin_post_jvmk_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	/**
	 * Pages.
	 */
	public static function menu() {
		add_submenu_page( 'jvmk', __( 'Reports from buyers', 'joyvo-marketplace' ), __( 'Abuse reports', 'joyvo-marketplace' ), self::CAP, 'jvmk-abuse', array( __CLASS__, 'page_abuse' ) );
	}

	/**
	 * Gate.
	 *
	 * @param string $action Nonce action.
	 */
	private static function gate( $action ) {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'jvmk_' . $action ) ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
	}

	/**
	 * Back with "Done.".
	 *
	 * @param string $page Admin page.
	 */
	private static function done( $page ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page . '&jvmk_done=1' ) );
		exit;
	}

	/**
	 * What buyers reported.
	 */
	public static function page_abuse() {
		$rs = get_posts( array( 'post_type' => 'jvmk_report', 'numberposts' => 300, 'post_status' => 'any' ) );
		echo '<div class="wrap jvmk-admin"><h1>' . esc_html__( 'Reports from buyers', 'joyvo-marketplace' ) . '</h1><table class="widefat striped"><thead><tr><th>' . esc_html__( 'What', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Why', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'joyvo-marketplace' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $rs ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Nothing reported.', 'joyvo-marketplace' ) . '</td></tr>';
		}
		foreach ( $rs as $r ) {
			$m    = (array) get_post_meta( $r->ID, 'jvmk_report', true );
			$what = 'store' === ( $m['type'] ?? '' ) ? '<a href="' . esc_url( JVMK_Vendor::store_url( (int) $m['target'] ) ) . '">' . esc_html( JVMK_Vendor::store_name( (int) $m['target'] ) ) . '</a>' : '<a href="' . esc_url( (string) get_permalink( (int) ( $m['target'] ?? 0 ) ) ) . '">' . esc_html( get_the_title( (int) ( $m['target'] ?? 0 ) ) ) . '</a>';
			echo '<tr><td>' . wp_kses_post( $what ) . '</td><td>' . esc_html( ( $m['reason'] ?? '' ) . ' ' . ( $m['details'] ?? '' ) ) . '</td><td>' . esc_html( ucfirst( (string) ( $m['status'] ?? 'open' ) ) ) . '</td><td>';
			if ( 'open' === ( $m['status'] ?? 'open' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'jvmk_report_decide' );
				echo '<input type="hidden" name="action" value="jvmk_report_decide" /><input type="hidden" name="report" value="' . esc_attr( (string) $r->ID ) . '" /><button class="button button-primary" name="do" value="takedown">' . esc_html__( 'Take it down', 'joyvo-marketplace' ) . '</button> <button class="button" name="do" value="dismiss">' . esc_html__( 'Dismiss', 'joyvo-marketplace' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Take down (product back to draft / store switched off) or dismiss.
	 */
	public static function handle_report_decide() {
		self::gate( 'report_decide' );
		$id = absint( $_POST['report'] ?? 0 );
		$m  = (array) get_post_meta( $id, 'jvmk_report', true );
		if ( 'takedown' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
			if ( 'store' === ( $m['type'] ?? '' ) ) {
				JVMK_Vendor::set_status( (int) $m['target'], 'disabled' );
			} else {
				wp_update_post( array( 'ID' => (int) $m['target'], 'post_status' => 'draft' ) );
			}
			$m['status'] = 'resolved';
		} else {
			$m['status'] = 'dismissed';
		}
		update_post_meta( $id, 'jvmk_report', $m );
		self::done( 'jvmk-abuse' );
	}

}
