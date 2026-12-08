<?php
/**
 * System checks and fix actions for the Tools admin page.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tools service.
 */
class WPEXT_Dealpulse_Tools_Service {

	/**
	 * Summary.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_checks() {
		$checks = array(
			self::check_woocommerce(),
			self::check_plugin_tables(),
		);

		/**
		 * Filter system checks shown on Tools page.
		 *
		 * @param array<int, array<string, mixed>> $checks Checks.
		 */
		return apply_filters( 'wpext_dealpulse_tools_checks', $checks );
	}

	/**
	 * Summary.
	 *
	 * @param string $id Check id.
	 * @return array<string, mixed>|null
	 */
	public static function get_check( $id ) {
		foreach ( self::get_checks() as $check ) {
			if ( isset( $check['id'] ) && $check['id'] === $id ) {
				return $check;
			}
		}
		return null;
	}

	/**
	 * Summary.
	 *
	 * @param string $action Action slug.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function run_action( $action ) {
		$action = sanitize_key( $action );

		switch ( $action ) {
			case 'create_tables':
				if ( ! class_exists( 'WPEXT_Dealpulse_DB_Installer' ) ) {
					return new WP_Error( 'missing_installer', __( 'Database installer unavailable.', 'dealpulse' ) );
				}
				WPEXT_Dealpulse_DB_Installer::install();
				break;

			default:
				/**
				 * Run a custom Tools fix action.
				 *
				 * @param null|WP_Error|true $result  Return WP_Error to fail, true on success.
				 * @param string             $action Action slug.
				 */
				$result = apply_filters( 'wpext_dealpulse_tools_run_action', null, $action );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				if ( true !== $result ) {
					return new WP_Error( 'invalid_action', __( 'Unknown tools action.', 'dealpulse' ), array( 'status' => 400 ) );
				}
				break;
		}

		return array(
			'success' => true,
			'checks'  => self::get_checks(),
			'notices' => WPEXT_Dealpulse_Admin_Notices_Registry::get_notices(),
		);
	}

	/**
	 * Summary.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_woocommerce() {
		$ok = class_exists( 'WooCommerce' ) && function_exists( 'WC' );

		return array(
			'id'           => 'woocommerce',
			'label'        => __( 'WooCommerce', 'dealpulse' ),
			'description'  => __( 'WooCommerce must be installed and active.', 'dealpulse' ),
			'status'       => $ok ? 'ok' : 'error',
			'status_label' => $ok ? __( 'OK', 'dealpulse' ) : __( 'Missing', 'dealpulse' ),
			'actions'      => $ok ? array() : array(
				array(
					'id'    => 'install_wc',
					'label' => __( 'Install WooCommerce', 'dealpulse' ),
					'type'  => 'link',
					'url'   => admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ),
				),
			),
		);
	}

	/**
	 * Summary.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_plugin_tables() {
		$missing = class_exists( 'WPEXT_Dealpulse_DB_Installer' )
			? WPEXT_Dealpulse_DB_Installer::get_missing_tables()
			: array();
		$ok      = empty( $missing );

		return array(
			'id'           => 'plugin_tables',
			'label'        => __( 'Plugin database tables', 'dealpulse' ),
			'description'  => $ok
				? __( 'All deal tables exist.', 'dealpulse' )
				: sprintf(
					/* translators: %s: comma-separated table names */
					__( 'Missing tables: %s', 'dealpulse' ),
					implode( ', ', $missing )
				),
			'status'       => $ok ? 'ok' : 'warning',
			'status_label' => $ok ? __( 'OK', 'dealpulse' ) : __( 'Missing', 'dealpulse' ),
			'actions'      => $ok ? array() : array(
				array(
					'id'     => 'create_tables',
					'label'  => __( 'Create missing tables', 'dealpulse' ),
					'type'   => 'ajax',
					'action' => 'create_tables',
				),
			),
		);
	}

	/**
	 * Summary.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_db_version() {
		$installed = get_option( WPEXT_Dealpulse_DB_Installer::DB_VERSION_OPTION, '0' );
		$current   = WPEXT_Dealpulse_DB_Installer::DB_VERSION;
		$ok        = version_compare( (string) $installed, $current, '>=' );

		return array(
			'id'           => 'db_version',
			'label'        => __( 'Database schema version', 'dealpulse' ),
			'description'  => sprintf(
				/* translators: 1: installed version, 2: expected version */
				__( 'Installed: %1$s · Expected: %2$s', 'dealpulse' ),
				$installed,
				$current
			),
			'status'       => $ok ? 'ok' : 'warning',
			'status_label' => $ok ? __( 'OK', 'dealpulse' ) : __( 'Upgrade needed', 'dealpulse' ),
			'actions'      => $ok ? array() : array(
				array(
					'id'     => 'create_tables',
					'label'  => __( 'Run database upgrade', 'dealpulse' ),
					'type'   => 'ajax',
					'action' => 'create_tables',
				),
			),
		);
	}
}
