<?php

/**
 * Fired during plugin activation
 *
 * @link       https://www.matyus.me
 * @since      1.0.0
 *
 * @package    terms_popup_on_user_login
 * @subpackage terms_popup_on_user_login/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    terms_popup_on_user_login
 * @subpackage terms_popup_on_user_login/includes
 * @author     Lehel Matyus <contact@matyus.me>
 */
class Terms_Popup_On_User_Login_Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {

		/**
		 * Check if table exists
		 * create if it doesnt
		 */
		TPUL_DB_Service::create_TPUL_Userstate_table_if_missing();
		
		/**
		 * Create log table if it doesn't exist
		 */
		termspul\Tpul_DB::create_log_table();
	}
}
