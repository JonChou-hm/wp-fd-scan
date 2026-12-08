<?php
/**
 * The Media -> ADAComply admin page.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows the connect form or the connected view.
 */
final class ADAComply_Admin_Page {

	const SLUG = 'adacomply';

	/**
	 * Hook the menu.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	/**
	 * Page URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'upload.php?page=' . self::SLUG );
	}

	/**
	 * Add the page under Media.
	 */
	public static function menu() {
		add_media_page(
			__( 'ADAComply PDF Connector', 'adacomply-pdf-connector' ),
			__( 'ADAComply', 'adacomply-pdf-connector' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'adacomply-pdf-connector' ), 403 );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'ADAComply PDF Connector', 'adacomply-pdf-connector' ) . '</h1>';
		ADAComply_Admin_Notice::render( ADAComply_Admin_Notice::take() );
		ADAComply_Self_Check::render( ADAComply_Self_Check::result() );
		if ( ADAComply_Settings::is_connected() ) {
			$adacomply_view = array(
				'dashboard_url' => ADAComply_Settings::dashboard_url(),
				'receive_url'   => ADAComply_Settings::connector_url() . '/receive',
				'pdf_count'     => ADAComply_Stats::pdf_count(),
				'placed'        => ADAComply_Stats::status_count( 'placed' ),
				'restored'      => ADAComply_Stats::status_count( 'restored' ),
				'rows'          => ADAComply_Stats::replaced_ids(),
			);
			include ADACOMPLY_PLUGIN_DIR . 'admin/views/connected.php';
		} else {
			include ADACOMPLY_PLUGIN_DIR . 'admin/views/connect-form.php';
		}
		echo '</div>';
	}
}
