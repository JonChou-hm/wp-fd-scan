<?php

namespace WooVR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Intentional WVR_ / WooVR / VillaTheme_ prefixes.

define( 'WVR_OPTION', 'wvr_data' );
define( 'WVR_INCLUDES', WVR_PLUGIN_DIR_PATH . 'includes' . DIRECTORY_SEPARATOR );

class Vi_Auto_Load_Class {

	public function __construct() {
		spl_autoload_register( array( $this, 'auto_load_classes' ) );
	}

	public function auto_load_classes( $class ) {
		$this->auto_load_class_folder( $class, 'includes' );
	}

	public function auto_load_class_folder( $class, $folder ) {
		$prefix = __NAMESPACE__;
		$len    = strlen( $prefix );
		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative_class = strtolower( substr( $class, $len ) );
		$relative_class = str_replace( '_', '-', $relative_class );
		$file           = __DIR__ . '/' . $folder . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( file_exists( $file ) ) {
			require $file;
		}
	}
}

new Vi_Auto_Load_Class();

Admin_Settings::instance();
Add_Multi_Reviews::instance();

if ( ! is_admin() ) {
	Display_Comment::instance();
} else {
	if ( is_file( WVR_INCLUDES . 'support.php' ) ) {
		include_once WVR_INCLUDES . 'support.php';
	}

	if ( class_exists( '\VillaTheme_Support' ) ) {
		new \VillaTheme_Support(
			array(
				'support'    => 'https://wordpress.org/support/plugin/woo-virtual-reviews/',
				'docs'       => 'https://docs.villatheme.com/?item=faview',
				'review'     => 'https://wordpress.org/support/plugin/woo-virtual-reviews/reviews/?rate=5#rate-response',
				'pro_url'    => 'https://villatheme.com/extensions/faview-virtual-reviews-for-woocommerce',
				'css'        => WVR_PLUGIN_URL . 'assets/css/',
				'image'      => WVR_PLUGIN_URL . 'assets/img/',
				'slug'       => 'woo-virtual-reviews',
				'menu_slug'  => 'virtual-reviews',
				'version'    => VI_WOO_VIRTUAL_REVIEWS_VERSION,
				'survey_url' => 'https://script.google.com/macros/s/AKfycbyT-3Cv6myUnrWn8lxVqsdNr0__BVP01RctNZkrnLZqf1hAs52nODz7EUlolPM39266QA/exec',
			)
		);
	}
}
