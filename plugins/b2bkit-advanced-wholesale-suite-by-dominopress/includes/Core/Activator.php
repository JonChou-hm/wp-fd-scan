<?php
/**
 * Plugin Activator
 *
 * @package B2BKit\Core
 */

namespace B2BKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Activator {

	/**
	 * Run the activation routines.
	 */
	public static function activate() {
		self::create_tables();
		self::add_roles();
		
		flush_rewrite_rules();
	}

	/**
	 * Create required database tables.
	 */
	private static function create_tables() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$schema = new \B2BKit\Database\Schema();
		$schema->install_tables();
	}

	/**
	 * Add default B2B custom roles.
	 */
	private static function add_roles() {
		// B2B Company Owner
		add_role(
			'b2bkit_company_owner',
			__( 'B2B Company Owner', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			array(
				'read' => true,
				// Future: add custom capabilities
			)
		);

		// B2B Company Admin
		add_role(
			'b2bkit_company_admin',
			__( 'B2B Company Admin', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			array(
				'read' => true,
			)
		);

		// B2B Buyer
		add_role(
			'b2bkit_buyer',
			__( 'B2B Buyer', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			array(
				'read' => true,
			)
		);
	}
}
