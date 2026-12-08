<?php
/**
 * admin-post.php handlers (OAuth completion page, CSV export).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

use Webkul\SalesforceConnector\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Non-REST admin endpoints.
 */
class Admin_Actions {

	/**
	 * Script/style handle of the OAuth landing page.
	 */
	const OAUTH_COMPLETE_HANDLE = 'wksfc-oauth-complete';

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'admin_post_wksfc_oauth_complete', array( $this, 'oauth_complete' ) );
		add_action( 'admin_post_wksfc_export_logs', array( $this, 'export_logs' ) );
		add_action( 'admin_post_wksfc_activate_pro', array( $this, 'activate_pro' ) );
	}

	/**
	 * One-click activation of an installed Pro add-on, then back to the dashboard.
	 */
	public function activate_pro() {
		check_admin_referer( 'wksfc_activate_pro' );
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to activate plugins.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 403 );
		}
		$dashboard = admin_url( 'admin.php?page=' . Admin_Menu::SLUG );
		if ( ! Assets::pro_installed_inactive() ) {
			wp_safe_redirect( $dashboard );
			exit;
		}
		$result = activate_plugin( Assets::pro_basename(), '', false );
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				esc_html__( 'Pro could not be activated', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				array(
					'response'  => 500,
					'back_link' => true,
				)
			);
		}
		wp_safe_redirect( add_query_arg( 'wksfc_pro', 'activated', $dashboard ) );
		exit;
	}

	/**
	 * Popup landing page after the OAuth callback: notifies the opener window and closes,
	 * or redirects back when opened in the same tab.
	 */
	public function oauth_complete() {
		if ( ! Capabilities::current_user_can() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the key is a random single-use token issued by the OAuth callback; it is reduced to [A-Za-z0-9].
		$key    = isset( $_GET['key'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['key'] ) ) : '';
		$result = $key ? get_transient( 'wksfc_oauth_result_' . $key ) : false;
		if ( $key ) {
			delete_transient( 'wksfc_oauth_result_' . $key );
		}
		if ( ! is_array( $result ) ) {
			$result = array(
				'account_id' => 0,
				'context'    => 'settings',
				'result'     => 'error',
				'message'    => __( 'The authorisation result has expired. Please try again.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			);
		}
		$fallback = 'wizard' === $result['context']
			? admin_url( 'admin.php?page=' . Admin_Menu::WIZARD_SLUG )
			: admin_url( 'admin.php?page=wc-settings&tab=wksfc' );
		$fallback = add_query_arg(
			array(
				'wksfc_oauth' => 'success' === $result['result'] ? 'success' : 'error',
				'account'     => (int) $result['account_id'],
			),
			$fallback
		);
		$payload  = array(
			'source'    => 'wksfc-oauth',
			'result'    => 'success' === $result['result'] ? 'success' : 'error',
			'accountId' => (int) $result['account_id'],
			'message'   => (string) $result['message'],
		);
		self::enqueue_oauth_complete_assets( $payload, $fallback );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="utf-8"><title><?php esc_html_e( 'Salesforce authorisation', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ); ?></title>
		<?php wp_print_styles( self::OAUTH_COMPLETE_HANDLE ); ?>
</head>
<body class="wksfc-oauth-complete">
<div class="wksfc-oauth-complete__box"><p><?php echo esc_html( $payload['message'] ); ?></p><p><a href="<?php echo esc_url( $fallback ); ?>"><?php esc_html_e( 'Continue', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ); ?></a></p></div>
		<?php wp_print_scripts( self::OAUTH_COMPLETE_HANDLE ); ?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Register and enqueue the OAuth landing page's script and style (build/oauth-complete.*).
	 *
	 * @param array  $payload  Result handed to the opener window.
	 * @param string $fallback Same-tab redirect URL.
	 */
	private static function enqueue_oauth_complete_assets( array $payload, $fallback ) {
		$asset_file = WKSFC_DIR . 'build/oauth-complete.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(),
			'version'      => WKSFC_VERSION,
		);
		wp_enqueue_style( self::OAUTH_COMPLETE_HANDLE, WKSFC_URL . 'build/oauth-complete.css', array(), $asset['version'] );
		wp_enqueue_script( self::OAUTH_COMPLETE_HANDLE, WKSFC_URL . 'build/oauth-complete.js', $asset['dependencies'], $asset['version'], true );
		wp_add_inline_script(
			self::OAUTH_COMPLETE_HANDLE,
			'window.wksfcOAuthResult = ' . wp_json_encode(
				array(
					'payload'  => $payload,
					'fallback' => $fallback,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Stream logs as CSV (max 5000 rows, current filters).
	 */
	public function export_logs() {
		if ( ! Capabilities::current_user_can() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 403 );
		}
		check_admin_referer( 'wksfc_export_logs' );
		$args = array(
			'per_page' => 200,
			'page'     => 1,
		);
		foreach ( array( 'status', 'sf_object', 'search', 'date_from', 'date_to', 'wc_type' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=salesforce-logs-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'ID', 'Time (UTC)', 'Status', 'Action', 'Event', 'WooCommerce type', 'WooCommerce ID', 'Salesforce object', 'Salesforce ID', 'Feed ID', 'Account ID', 'Message' ) );
		$rows = 0;
		do {
			$result = wksfc()->log_repository()->query( $args );
			foreach ( $result['items'] as $item ) {
				$line = array( $item['id'], $item['created_at'], $item['status'], $item['action'], $item['event'], $item['wc_type'], $item['wc_id'], $item['sf_object'], $item['sf_id'], $item['feed_id'], $item['account_id'], $item['message'] );
				// Neutralise spreadsheet formulas.
				$line = array_map( static fn( $v ) => is_string( $v ) && preg_match( '/^[=+\-@]/', $v ) ? "'" . $v : $v, $line );
				fputcsv( $out, $line );
				++$rows;
			}
			++$args['page'];
		} while ( count( $result['items'] ) === $args['per_page'] && $rows < 5000 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
