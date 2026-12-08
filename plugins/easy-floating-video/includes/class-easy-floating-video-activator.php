<?php

/**
 * Fired during plugin activation
 *
 * @link       https://wpbacking.com/
 * @since      1.0.0
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/includes
 * @author     WPBacking <destek@wpbacking.com>
 */
class Easy_Floating_Video_Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {
		fvadd_create_database();
	}

}

function fvadd_create_database()
{
    global $wpdb;
    $charset_collate = 'DEFAULT CHARACTER SET utf8 COLLATE utf8_unicode_ci';
    $table_name = $wpdb->prefix . "fvadd_videos";
    $sql = "CREATE TABLE $table_name (
    id mediumint(9) NOT NULL AUTO_INCREMENT,
    img text NOT NULL,
    title text NOT NULL,
    author text NOT NULL,
    createdate text NOT NULL,
    type text NOT NULL,
    type2 text NOT NULL,
    type3 text NOT NULL,
    url text NOT NULL,
    source text NOT NULL,
    video_id text NOT NULL,
    PRIMARY KEY (id)
    ) $charset_collate;";
    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql );
}