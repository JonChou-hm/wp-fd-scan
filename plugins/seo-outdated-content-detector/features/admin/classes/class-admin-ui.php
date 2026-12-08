<?php

namespace SEO_OCD\features\admin;

//use function SEO_OCD\features\admin\Admin_UI\add_action;
//use function SEO_OCD\features\admin\Admin_UI\add_menu_page;
//use function SEO_OCD\features\admin\Admin_UI\add_submenu_page;

defined( 'ABSPATH' ) || exit;

class Admin_UI {

	public static function init() {
		\add_action( 'admin_menu', array( self::class, 'add_menu_pages' ) );
	}

	public static function add_menu_pages() {
		// Top-level menu
		\add_menu_page(
			\__( 'Content Health', 'seo-outdated-content-detector' ),
			\__( 'Content Health', 'seo-outdated-content-detector' ),
			'manage_options',
			'seo_ocd',
			array( \SEO_OCD\features\report\Decay_Report::class, 'render' ),
			'dashicons-heart',
			25
		);
	}
}
