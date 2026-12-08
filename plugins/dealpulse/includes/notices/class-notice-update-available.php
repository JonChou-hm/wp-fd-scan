<?php
/**
 * Plugin update available notice.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Info notice when a plugin update exists.
 */
class WPEXT_Dealpulse_Notice_Update_Available extends WPEXT_Dealpulse_Notice {

	/**
	 * @var mixed Summary.
	 */
	protected $type     = 'info';
	/**
	 * @var mixed Summary.
	 */
	protected $priority = 40;
	/**
	 * @var mixed Summary.
	 */
	protected $group    = 'system';

	/**
	 * Summary.
	 * @return string
	 */
	public function get_id() {
		return 'update_available';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_title() {
		return __( 'Update available', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_message() {
		return __( 'A new version of this plugin is available.', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public function condition() {
		if ( ! function_exists( 'get_plugin_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		$updates = get_plugin_updates();
		$file    = plugin_basename( WPEXT_DEALPULSE_PATH . 'dealpulse.php' );

		return isset( $updates[ $file ] );
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_actions() {
		return array(
			array(
				'text'    => __( 'View updates', 'dealpulse' ),
				'type'    => 'link',
				'url'     => admin_url( 'plugins.php' ),
				'variant' => 'secondary',
			),
		);
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public function blocks_editing() {
		return false;
	}
}
