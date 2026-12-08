<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Legacy file name.
/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://wbcomdesigns.com/
 * @since      1.0.0
 *
 * @package    Bp_Checkins
 * @subpackage Bp_Checkins/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Bp_Checkins
 * @subpackage Bp_Checkins/includes
 * @author     Wbcom Designs <admin@wbcomdesigns.com>
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Bpchk_Checkins_I18n' ) ) :
	// phpcs:ignore Squiz.Commenting.ClassComment.Missing -- Class docblock is above.
	class Bpchk_Checkins_I18n {


		/**
		 * Load the plugin text domain for translation.
		 *
		 * WordPress only auto-loads language packs that exist on
		 * translate.wordpress.org. This plugin ships locales that are not
		 * available there, so the bundled files in languages/ must still be
		 * registered. load_plugin_textdomain() checks the WordPress.org pack
		 * first and falls back to the bundled file, so both paths work.
		 *
		 * @since    1.0.0
		 */
		public function load_plugin_textdomain() {
			load_plugin_textdomain(
				'bp-check-in',
				false,
				basename( BPCHK_PLUGIN_PATH ) . '/languages/'
			);
		}
	}
endif;
