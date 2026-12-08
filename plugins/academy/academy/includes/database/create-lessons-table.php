<?php
namespace Academy\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CreateLessonsTable {
	public static function up( $prefix, $charset_collate ) {
		$table_name = $prefix . ACADEMY_PLUGIN_SLUG . '_lessons';
		$sql        = "CREATE TABLE $table_name (
            ID bigint(20) unsigned NOT NULL auto_increment,
            lesson_author bigint(20) unsigned NOT NULL default '0',
            lesson_date datetime NULL default NULL,
            lesson_date_gmt datetime NULL default NULL,
            lesson_title text NOT NULL,
            lesson_name varchar(200) NOT NULL,
            lesson_content longtext NULL,
            lesson_excerpt text NULL,
            lesson_status varchar(20) NOT NULL default 'publish',
            comment_status varchar(20) NOT NULL DEFAULT 'closed',
            comment_count bigint(20) NOT NULL DEFAULT '0',
            lesson_password varchar(255) NOT NULL DEFAULT '',
            lesson_modified datetime NULL default NULL,
            lesson_modified_gmt datetime NULL default NULL,
            PRIMARY KEY  (ID),
            KEY type_status_date (lesson_status,lesson_date,ID),
            KEY lesson_author (lesson_author)
        ) $charset_collate;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
