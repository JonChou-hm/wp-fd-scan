<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Billingo_Plus_Settings_Old' ) ) :
	class WC_Billingo_Plus_Settings_Old extends WC_Integration {
		public function __construct() {
			$this->id = 'wc_billingo_plus';
			$this->method_title = __( 'Woo Billingo Plus', 'wc-billingo-plus' );

			add_action('woocommerce_settings_page_init', function(){
				if(isset($_GET['tab']) && $_GET['tab'] == 'integration' && isset($_GET['section']) && $_GET['section'] == 'wc_billingo_plus') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks which admin screen is open, nothing is saved.
					wp_safe_redirect(admin_url('admin.php?page=wc-settings&tab=wc-billingo-plus'));
				}
			});
		}
	}
endif;