<?php

/**
 * Fired during plugin deactivation
 *
 * @link       https://www.matyus.me
 * @since      1.0.0
 *
 * @package    terms_popup_on_user_login
 * @subpackage terms_popup_on_user_login/includes
 */

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.0.0
 * @package    terms_popup_on_user_login
 * @subpackage terms_popup_on_user_login/includes
 * @author     Lehel Matyus <contact@matyus.me>
 */
class Terms_Popup_On_User_Login_Deactivator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function deactivate() {
		// Clear the system check cron job
		wp_clear_scheduled_hook('tpul_weekly_system_check');
		
		// Clear the remote manifest check cron job
		wp_clear_scheduled_hook('tpul_daily_remote_manifest_check');
	}

}
