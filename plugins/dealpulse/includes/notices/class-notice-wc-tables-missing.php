<?php
/**
 * Plugin tables missing notice.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warning when custom DB tables are missing.
 */
class WPEXT_Dealpulse_Notice_WC_Tables_Missing extends WPEXT_Dealpulse_Notice {

	/**
	 * @var mixed Summary.
	 */
	protected $type     = 'alert';
	/**
	 * @var mixed Summary.
	 */
	protected $priority = 8;
	/**
	 * @var mixed Summary.
	 */
	protected $group    = 'system';

	/**
	 * Summary.
	 * @return string
	 */
	public function get_id() {
		return 'wc_tables_missing';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_title() {
		return __( 'Database tables missing', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_message() {
		return __( 'Some required database tables are missing. Go to Tools to create them.', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public function condition() {
		if ( ! class_exists( 'WPEXT_Dealpulse_DB_Installer' ) ) {
			return false;
		}
		return ! WPEXT_Dealpulse_DB_Installer::tables_exist();
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_actions() {
		return array(
			array(
				'text'    => __( 'Open Tools', 'dealpulse' ),
				'type'    => 'link',
				'route'   => '/tools',
				'variant' => 'primary',
			),
			array(
				'text'        => __( 'Create tables now', 'dealpulse' ),
				'type'        => 'ajax',
				'ajax_action' => 'create_tables',
				'variant'     => 'secondary',
			),
		);
	}
}
