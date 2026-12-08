<?php

/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://www.contriverz.com/
 * @since      1.0.0
 *
 * @package    Cz_Loan_Management
 * @subpackage Cz_Loan_Management/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Cz_Loan_Management
 * @subpackage Cz_Loan_Management/includes
 * @author     Team Contriverz <admin@contriverz.com>
 */
class Cz_Loan_Management_i18n {


	/**
	 * Load the plugin text domain for translation.
	 *
	 * @since    1.0.0
	 */
	public function load_plugin_textdomain() {

		load_plugin_textdomain(
			'cz-loan-management',
			false,
			dirname( dirname( plugin_basename( Cz_loan_management_plugin_file_path() ) ) ) . '/languages/'
		);

	}



}
