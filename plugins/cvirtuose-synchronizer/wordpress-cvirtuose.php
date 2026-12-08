<?php
/**
 * Plugin Name: CVirtuose Synchronizer
 * Description: This plugin was created to synchronize CVirtuose (ATS) job offers in a Wordpress content type.
 * Version: 1.1.1
 * Author: Christophe Lablancherie
 * Author URI: https://www.linkedin.com/in/christophe-lablancherie/
 * Domain Path: /languages
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVirtuose' ) ) {
	class CVirtuose {
		function __construct() {
			$this->define_constants();

			add_action( 'admin_menu', [ $this, 'add_menu' ] );

			require_once( CVIRTUOSE_PATH . 'post-types/class.cvirtuose-cpt.php' );
			$CVIRTUOSE_Post_Type = new CVirtuose_Post_Type();

			require_once( CVIRTUOSE_PATH . 'class.cvirtuose-settings.php' );
			$CVIRTUOSE_Settings = new CVirtuose_Settings();

			require_once( CVIRTUOSE_PATH . 'functions/class.cvirtuose-functions.php' );
			$CVIRTUOSE_Functions = new CVirtuose_Functions();
		}

		public function define_constants() {
			define( 'CVIRTUOSE_PATH', plugin_dir_path( __FILE__ ) );
			define( 'CVIRTUOSE_URL', plugin_dir_url( __FILE__ ) );
			define( 'CVIRTUOSE_VERSION', '1.1.1' );
		}

		/**
		 * Function used when activating the plugin. We need to flush the rewrite_rules table.
		 */
		public static function activate() {
			if ( ! class_exists( 'ACF' ) && ! is_plugin_active( 'advanced-custom-fields' ) ) {
				/**
				 * Fires when access to an admin page is denied.
				 *
				 * @since 2.5.0
				 */
				do_action( 'admin_page_access_denied' );

				die( __( "Vous devez activer le module ACF (Advanced Custom Fields) avant d'utiliser le module CVirtuose Synchronizer." ) );
			}

			update_option( 'rewrite_rules', '' );
		}

		/**
		 * Function used when deactivating the plugin. We need to flush the rewrite_rules table and unregister
		 * the custom post_type job_offer.
		 */
		public static function deactivate() {
			flush_rewrite_rules();
			unregister_post_type( 'job_offer' );
		}

		public static function uninstall() {

		}

		public function add_menu() {
			add_menu_page(
				"CVirtuose - Module de synchronisation d'offres d'emploi",
				'CVirtuose',
				'manage_options',
				'cvirtuose_admin',
				[ $this, 'cvirtuose_settings_page' ],
				'dashicons-admin-plugins',
				5
			);
		}

		public function cvirtuose_settings_page() {
			//Prevent a user without the good permissions to come throug this page.
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

            //Display a success message when the validation pass correctly.
            if(sanitize_text_field($_GET['settings-updated']) !== null) {
                add_settings_error('cvirtuose_options', 'cvirtuose_message', "La configuration a été correctement enregistrée !", 'success');
                settings_errors('cvirtuose_options');
            }

            //Display a success message when the validation pass correctly.
            if(sanitize_text_field($_GET['synchro-synchro'])) {
                add_settings_error('cvirtuose_options', 'cvirtuose_message', "La synchronisation a été réalisée avec succès !", 'success');
                settings_errors('cvirtuose_options');
            }

            require(CVIRTUOSE_PATH . 'views/settings-page.php');
        }
    }
}

if ( class_exists( 'CVirtuose' ) ) {
	register_activation_hook( __FILE__, [ 'CVirtuose', 'activate' ] );
	register_deactivation_hook( __FILE__, [ 'CVirtuose', 'deactivate' ] );
	register_uninstall_hook( __FILE__, [ 'CVirtuose', 'uninstall' ] );
	$cvirtuose = new CVirtuose();
}
