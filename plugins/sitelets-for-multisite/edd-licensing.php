<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
* For further details please visit http://docs.easydigitaldownloads.com/article/383-automatic-upgrades-for-wordpress-plugins
 */

if(false) {
	// this is the URL our updater / license checker pings. This should be the URL of the site with EDD installed
	define( 'MULTISITE_SITELETS_STORE_URL', 'https://www.sitelets.com/' );

	// the download ID for the product in Easy Digital Downloads
	define( 'MULTISITE_SITELETS_FREE_ITEM_ID', 1056 );
	define( 'MULTISITE_SITELETS_PRO_ITEM_IDS', [1059 => 10, 1333 => 25, 1334 => 50, 1337 => 100] );
} else {
	define( 'MULTISITE_SITELETS_STORE_URL', 'http://10.0.0.123/' );
	define( 'MULTISITE_SITELETS_FREE_ITEM_ID', 153 );
	define( 'MULTISITE_SITELETS_PRO_ITEM_IDS', [301 => 10, 313 => 25] );
}

// the name of the product in Easy Digital Downloads
define( 'MULTISITE_SITELETS_ITEM_NAME', 'Sitelets for WordPress Multisite (Free Version)' );

// the name of the settings page for the license input to be displayed
define( 'MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE', 'multisite-sitelets-license' );
define( 'MULTISITE_SITELETS_PLUGIN_SITELETS_PAGE', 'multisite-sitelets-manage' );

if ( ! class_exists( 'EDD_SL_Plugin_Updater' ) ) {
	// load our custom updater
	include dirname( __FILE__ ) . '/includes/EDD_SL_Plugin_Updater.php';
}

class mulsitsite_sitelets_edd_licensing {
	private static $instance;

	// The singleton method
	public static function instance()
	{
		if (!isset(self::$instance)) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function __construct() {
		if (!isset(self::$instance)) {
			self::$instance = $this;
		}

		add_action( 'init', [$this, 'check_license'] );
		add_action( 'init', [$this, 'edd_sl_sitelet_plugin_updater'] );
		add_action( 'network_admin_menu', [$this, 'license_menu'], 20 );
		add_action( 'admin_init', [$this, 'register_option'] );
		add_action( 'admin_init', [$this, 'activate_license'] );
		add_action( 'admin_init', [$this, 'deactivate_license'] );
		add_action( 'admin_init', [$this, 'clear_license'] );
		add_action( 'admin_notices', [$this, 'admin_notices'] );
		add_action( 'admin_enqueue_scripts', [$this, 'enqueue_scripts'], 10, 1 );
	}

	/**
	 * Initialize the updater. Hooked into `init` to work with the
	 * wp_version_check cron job, which allows auto-updates.
	 */
	public function edd_sl_sitelet_plugin_updater() {

		// To support auto-updates, this needs to run during the wp_version_check cron job for privileged users.
		$doing_cron = defined( 'DOING_CRON' ) && DOING_CRON;
		if ( ! current_user_can( 'manage_options' ) || ! $doing_cron ) {
			return;
		}

		// retrieve our license key from the DB
		$license_key = trim( get_option( 'MULTISITE_SITELETS_license_key' ) );
		
		// setup the updater
		$edd_updater = new EDD_SL_Plugin_Updater(
			MULTISITE_SITELETS_STORE_URL,
			MULTISITE_SITELETS_PLUGIN_FILE,
			array(
				'version' => MULTISITE_SITELETS_VERSION,		// current version number
				'license' => $license_key,		// license key (used get_option above to retrieve from DB)
				'item_id' => MULTISITE_SITELETS_FREE_ITEM_ID,	// ID of the product
				'author'  => 'SaaSy Brands LLC',				// author of this plugin
				'beta'    => false,
			)
		);
	}
	


	/************************************
	* the code below is just a standard
	* options page. Substitute with
	* your own.
	*************************************/

	/**
	 * Adds the plugin license page to the admin menu.
	 *
	 * @return void
	 */

	public function license_menu() {
		add_menu_page(
			'Sitelets License',
			'Sitelets License',
			'manage_network_options',
			MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE,
			[$this, 'admin_page'],
			'dashicons-admin-page',
			20
		);
	}

	public function admin_page() {
		$status = get_option( 'MULTISITE_SITELETS_license_status' );

		?>
		<div class="wrap">
			<button id="show-notifications-button" class="button button-primary" style="float: right; margin-right: 10px;">Show Notifications</button>
		
			<div class="tabs-container-sl">
				<!-- TABS -->
				<div class="tabs">
					<div class="__logo__site">
						<svg width="186" height="71" viewBox="0 0 186 71" fill="none" xmlns="http://www.w3.org/2000/svg">
							<path d="M4.85798 10.8901C1.94319 12.7761 0 16.0614 0 19.7726C0 23.2405 1.70029 26.2824 4.25073 28.2293L4.37218 28.2901C4.97943 28.716 5.58668 29.0811 6.25465 29.3852L17.5495 36.0167V22.6321C17.9745 17.339 22.6503 17.339 22.6503 17.339L12.8737 11.8027C8.50147 9.5516 4.85798 10.8901 4.85798 10.8901Z" fill="#FFBF5A"/>
							<path d="M46.7595 11.0728L31.4568 1.64266C29.878 0.608394 27.9348 0 25.8702 0C23.8055 0 21.923 0.608394 20.2835 1.58182L4.85938 10.8903C4.85938 10.8903 8.44214 9.55179 12.8143 11.8028L22.591 17.3392L51.496 33.7659V19.8945C51.496 16.1833 49.6135 12.9588 46.7595 11.0728Z" fill="#2962FF"/>
							<path d="M46.6379 59.4401C49.5527 57.5541 51.4959 54.2688 51.4959 50.5576C51.4959 47.0898 49.7956 44.0478 47.2451 42.1009L47.1237 42.0401C46.5164 41.6142 45.9092 41.2492 45.2412 40.945L34.0071 34.3135V47.759C33.5821 53.052 28.9062 53.052 28.9062 53.052L38.6829 58.5884C42.9944 60.7786 46.6379 59.4401 46.6379 59.4401Z" fill="#FFBF5A"/>
							<path d="M4.73653 59.2573L20.0392 68.7482C21.6787 69.7825 23.5612 70.33 25.6259 70.33C27.6905 70.33 29.573 69.7216 31.2125 68.7482L46.6366 59.5006C46.6366 59.5006 43.0539 60.8391 38.6817 58.588L28.905 53.0516L0 36.625V50.4964C0 54.1467 1.88247 57.3712 4.73653 59.2573Z" fill="#2962FF"/>
							<path d="M66.7383 44.5956L70.4425 42.7705C70.989 43.9264 71.7177 44.7782 72.6286 45.3257C73.5395 45.8733 74.6325 46.1775 75.847 46.1775C77.3044 46.1775 78.4582 45.8733 79.2476 45.204C80.037 44.5348 80.4621 43.6831 80.4621 42.5271C80.4621 41.432 80.037 40.5194 79.2476 39.8502C78.4582 39.1809 77.2437 38.6334 75.6041 38.2684C72.9322 37.66 70.989 36.7474 69.7745 35.5914C68.56 34.4355 67.9528 32.8536 67.9528 30.9068C67.9528 28.5949 68.7422 26.7697 70.3818 25.4312C72.0213 24.0928 74.0253 23.4844 76.3935 23.4844C78.2153 23.4844 79.7941 23.8494 81.1301 24.6403C82.5267 25.4312 83.6198 26.5872 84.4092 28.169L80.8264 29.9334C80.2799 28.8991 79.6119 28.2298 78.8832 27.7431C78.1545 27.3173 77.2437 27.0739 76.1506 27.0739C74.8147 27.0739 73.7824 27.3781 73.0537 27.9865C72.325 28.5949 71.9606 29.3858 71.9606 30.3592C71.9606 31.3327 72.325 32.1236 72.9929 32.732C73.6609 33.2795 74.8754 33.7662 76.6364 34.1921C79.3083 34.8005 81.3122 35.7131 82.5875 36.9907C83.8627 38.2684 84.4699 39.911 84.4699 42.0404C84.4699 44.2914 83.7412 46.1775 82.2231 47.6376C80.705 49.0978 78.5796 49.8278 75.7863 49.8278C73.6609 49.8278 71.7784 49.3411 70.1996 48.4285C68.6815 47.5159 67.5277 46.2383 66.7383 44.5956Z" fill="#2962FF"/>
							<path d="M90.5409 27.8644C89.7514 27.8644 89.1442 27.6211 88.6584 27.1343C88.1726 26.6476 87.9297 26.0392 87.9297 25.3092C87.9297 24.5791 88.1726 23.9707 88.6584 23.484C89.1442 22.9973 89.8122 22.7539 90.5409 22.7539C91.3303 22.7539 91.9983 22.9973 92.484 23.484C92.9698 23.9707 93.2128 24.5791 93.2128 25.3092C93.2128 26.0392 92.9698 26.6476 92.484 27.1343C91.9983 27.6211 91.3303 27.8644 90.5409 27.8644ZM92.6055 49.4016H88.4762V31.1497H92.6055V49.4016Z" fill="#2962FF"/>
							<path d="M108.336 48.1856C107.789 48.7331 107.182 49.0982 106.453 49.4024C105.724 49.7066 104.935 49.8282 104.024 49.8282C102.324 49.8282 100.988 49.4024 100.138 48.5506C99.2877 47.6989 98.8019 46.4212 98.8019 44.7177V34.4359H95.7656V31.2114H98.8019V26.7701L102.931 26.04V31.2114H107.546V34.4359H102.87V44.5352C102.87 45.2653 102.992 45.8128 103.295 46.117C103.599 46.4212 104.024 46.6038 104.631 46.6038C104.935 46.6038 105.239 46.5429 105.542 46.4212C105.846 46.2996 106.15 46.0562 106.453 45.752L108.336 48.1856Z" fill="#2962FF"/>
							<path d="M127.098 41.3104H114.528C114.588 43.0747 115.014 44.4132 115.985 45.2649C116.896 46.1775 118.05 46.6034 119.386 46.6034C120.357 46.6034 121.147 46.36 121.936 45.9342C122.665 45.5083 123.272 44.8391 123.819 43.9265L126.976 45.63C126.126 46.9684 125.094 48.0027 123.819 48.7328C122.543 49.4629 121.025 49.8279 119.264 49.8279C116.592 49.8279 114.467 49.037 112.827 47.3943C111.188 45.7516 110.398 43.4398 110.398 40.4586C110.398 37.5992 111.249 35.2264 112.888 33.4621C114.528 31.6977 116.592 30.7852 119.082 30.7852C121.633 30.7852 123.636 31.5761 125.033 33.0971C126.43 34.618 127.158 36.8691 127.158 39.7285V41.3104H127.098ZM123.09 38.3292C123.09 36.9299 122.726 35.774 121.997 35.0439C121.268 34.253 120.297 33.888 119.082 33.888C117.807 33.888 116.775 34.3138 115.924 35.1656C115.135 36.0173 114.649 37.1125 114.467 38.3292H123.09Z" fill="#2962FF"/>
							<path d="M130.863 49.402V22.4502H134.993V49.402H130.863Z" fill="#2962FF"/>
							<path d="M155.52 41.3104H142.95C143.01 43.0747 143.435 44.4132 144.407 45.2649C145.379 46.1167 146.472 46.6034 147.808 46.6034C148.779 46.6034 149.569 46.36 150.358 45.9342C151.087 45.5083 151.694 44.8391 152.24 43.9265L155.398 45.63C154.548 46.9684 153.516 48.0027 152.24 48.7328C150.965 49.4629 149.447 49.8279 147.686 49.8279C145.014 49.8279 142.889 49.037 141.249 47.3943C139.61 45.7516 138.82 43.4398 138.82 40.4586C138.82 37.5992 139.67 35.2264 141.31 33.4621C142.95 31.6977 145.014 30.7852 147.504 30.7852C150.054 30.7852 152.058 31.5761 153.455 33.0971C154.852 34.618 155.58 36.8691 155.58 39.7285V41.3104H155.52ZM151.512 38.3292C151.512 36.9299 151.147 35.774 150.419 35.0439C149.69 34.253 148.718 33.888 147.504 33.888C146.229 33.888 145.196 34.3138 144.346 35.1656C143.557 36.0173 143.071 37.1125 142.889 38.3292H151.512Z" fill="#2962FF"/>
							<path d="M169.972 48.1856C169.426 48.7331 168.819 49.0982 168.09 49.4024C167.361 49.7066 166.572 49.8282 165.661 49.8282C163.961 49.8282 162.625 49.4024 161.775 48.5506C160.864 47.6989 160.439 46.4212 160.439 44.7177V34.4359H157.402V31.2114H160.439V26.7701L164.568 26.04V31.2114H169.183V34.4359H164.568V44.5352C164.568 45.2653 164.689 45.8128 164.993 46.117C165.297 46.4821 165.722 46.6038 166.329 46.6038C166.633 46.6038 166.936 46.5429 167.24 46.4212C167.543 46.2996 167.847 46.0562 168.211 45.752L169.972 48.1856Z" fill="#2962FF"/>
							<path d="M172.035 46.3596L174.586 44.2303C175.254 45.1429 175.922 45.7513 176.65 46.1163C177.379 46.4813 178.229 46.6638 179.201 46.6638C180.112 46.6638 180.84 46.4813 181.387 46.0555C181.933 45.6296 182.237 45.082 182.237 44.2911C182.237 43.7436 181.994 43.2568 181.508 42.831C181.022 42.4051 180.233 42.1009 179.14 41.9184C176.772 41.4925 175.193 40.8233 174.221 39.8498C173.31 38.9372 172.825 37.7813 172.825 36.382C172.825 34.6785 173.432 33.2792 174.646 32.2449C175.861 31.2106 177.44 30.6631 179.322 30.6631C180.658 30.6631 181.873 30.9064 182.966 31.3323C184.059 31.819 184.97 32.4883 185.577 33.4617L183.026 35.5302C182.541 34.9218 181.933 34.496 181.387 34.1918C180.84 33.8876 180.051 33.7659 179.261 33.7659C178.411 33.7659 177.743 33.9484 177.257 34.3134C176.772 34.6785 176.529 35.226 176.529 35.8344C176.529 36.4428 176.772 36.8687 177.257 37.2337C177.743 37.5988 178.593 37.903 179.929 38.1463C181.994 38.5114 183.512 39.1198 184.484 40.0932C185.455 41.0666 186.002 42.2834 186.002 43.8652C186.002 45.6904 185.334 47.1506 184.059 48.1848C182.783 49.2191 181.144 49.7667 179.201 49.7667C177.561 49.7667 176.164 49.4625 174.95 48.8541C173.735 48.2457 172.764 47.4548 172.035 46.3596Z" fill="#2962FF"/>
						</svg>
					</div>
					<ul class="tab-links">
						<li class="active">
							<a href="#license-sl">
								<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
									<path d="M5.11007 1.13281H1.83764C1.38581 1.13281 1.01953 1.49909 1.01953 1.95092V5.22335C1.01953 5.67518 1.38581 6.04146 1.83764 6.04146H5.11007C5.5619 6.04146 5.92818 5.67518 5.92818 5.22335V1.95092C5.92818 1.49909 5.5619 1.13281 5.11007 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M13.2898 1.13281H10.0173C9.5655 1.13281 9.19922 1.49909 9.19922 1.95092V5.22335C9.19922 5.67518 9.5655 6.04146 10.0173 6.04146H13.2898C13.7416 6.04146 14.1079 5.67518 14.1079 5.22335V1.95092C14.1079 1.49909 13.7416 1.13281 13.2898 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M5.11007 9.31348H1.83764C1.38581 9.31348 1.01953 9.67976 1.01953 10.1316V13.404C1.01953 13.8558 1.38581 14.2221 1.83764 14.2221H5.11007C5.5619 14.2221 5.92818 13.8558 5.92818 13.404V10.1316C5.92818 9.67976 5.5619 9.31348 5.11007 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M13.2898 9.31348H10.0173C9.5655 9.31348 9.19922 9.67976 9.19922 10.1316V13.404C9.19922 13.8558 9.5655 14.2221 10.0173 14.2221H13.2898C13.7416 14.2221 14.1079 13.8558 14.1079 13.404V10.1316C14.1079 9.67976 13.7416 9.31348 13.2898 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>

								<span>License</span>
							</a>
						</li>
						<?php if($status === 'valid') : ?>
						<li>
							<a href="#sitelets-sl">
								<svg width="17" height="16" viewBox="0 0 17 16" fill="none" xmlns="http://www.w3.org/2000/svg">
									<path d="M7.335 1.23136L1.74612 3.97677C1.41275 4.13365 1.41275 4.60429 1.74612 4.78078L7.335 7.5262C7.9233 7.82035 8.60966 7.82035 9.17835 7.5262L14.7672 4.78078C15.1006 4.6239 15.1006 4.15326 14.7672 3.97677L9.17835 1.23136C8.59004 0.937204 7.90369 0.937204 7.335 1.23136Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M1.55078 11.0361L7.33576 13.8796C7.92406 14.1737 8.61041 14.1737 9.19872 13.8796L14.9837 11.0361" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M1.55078 7.85938L7.33576 10.7028C7.92406 10.997 8.61041 10.997 9.19872 10.7028L14.9837 7.85938" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
								<span>Manage Sitelets</span>
							</a>
						</li>
						<?php endif; ?>
						<li>
							<a href="#feedback-sl">
								<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
									<path d="M1.5 1.5H14.5V14.5H1.5V1.5Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									<path d="M1.5 1.5L8 8L14.5 1.5" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
								<span>Feedback</span>
							</a>
						</li>
						
					</ul>
				</div>
				<!-- Content -->
				<div class="tab-content-sl">
					<?php $this->license_page(); ?>
					<?php if($status == 'valid') $this->manage_sitelets(); ?>
					<?php $this->feedback_page(); ?>
				</div>
			</div>
		</div>
	<?php
	}

	public function license_page() {
		add_settings_section(
			'MULTISITE_SITELETS_license',
			__( 'Sitelet License ' ),
			[$this,'license_key_settings_section'],
			MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE
		);
		add_settings_field(
			'MULTISITE_SITELETS_license_key',
			'<label for="MULTISITE_SITELETS_license_key">' . __( 'License Key' ) . '</label>',
			[$this,'license_key_settings_field'],
			MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE,
			'MULTISITE_SITELETS_license',
		);

		if (isset($_GET['multisite_sitelets_notice_success'])) {
			echo '<div class="notice notice-success is-dismissible">
					<p>' . __('Your settings have been saved successfully!') . '</p>
				  </div>';
		}
	
		// Display an error notice
		if (isset($_GET['multisite_sitelets_notice_error'])) {
			echo '<div class="notice notice-error is-dismissible">
					<p>' . $_GET['multisite_sitelets_notice_error'] . '</p>
				  </div>';
		}

		?>
		
		<div id="license-sl-tab" class="tab active">
			<div class="head__title_tab">
				<div class="row__col">
					<div class="col__100">
						<h2 class="title__tab">
							<span class="__line_bottom">
								<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path d="M5.11007 1.13281H1.83764C1.38581 1.13281 1.01953 1.49909 1.01953 1.95092V5.22335C1.01953 5.67518 1.38581 6.04146 1.83764 6.04146H5.11007C5.5619 6.04146 5.92818 5.67518 5.92818 5.22335V1.95092C5.92818 1.49909 5.5619 1.13281 5.11007 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M13.2898 1.13281H10.0173C9.5655 1.13281 9.19922 1.49909 9.19922 1.95092V5.22335C9.19922 5.67518 9.5655 6.04146 10.0173 6.04146H13.2898C13.7416 6.04146 14.1079 5.67518 14.1079 5.22335V1.95092C14.1079 1.49909 13.7416 1.13281 13.2898 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M5.11007 9.31348H1.83764C1.38581 9.31348 1.01953 9.67976 1.01953 10.1316V13.404C1.01953 13.8558 1.38581 14.2221 1.83764 14.2221H5.11007C5.5619 14.2221 5.92818 13.8558 5.92818 13.404V10.1316C5.92818 9.67976 5.5619 9.31348 5.11007 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M13.2898 9.31348H10.0173C9.5655 9.31348 9.19922 9.67976 9.19922 10.1316V13.404C9.19922 13.8558 9.5655 14.2221 10.0173 14.2221H13.2898C13.7416 14.2221 14.1079 13.8558 14.1079 13.404V10.1316C14.1079 9.67976 13.7416 9.31348 13.2898 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
								<span>License</span>
							</span>
						</h2>
						</div>
					<div class="col__65">
						<h3 class="sub_head__tab m__0">
							Manage Your Multisite
							Website Systems -
							<span>with One Click</span>
						</h3>
						<h4 class="text_dark_blue secondaty__sub_head__tab mt__2 mb__1">
						With Sitelets, Update Once & Deploy Everywhere
						</h4>
						<p class="mt_0 mw__95">
							With Easy Documentation, you’ll never feel lost—everything you need is right at your fingertips, ensuring that you can make the most of the Sitelets plugin with minimal effort!
						</p>
						<div class="__btn__container">
							<a href="https://www.sitelets.com/free-version/" target="_blank" class="__btn_sl m_05 __btn_small ml__0">Request Your Sitelets License</a>
							<a href="https://sitelets.com/" class="__btn_sl m_05 __btn_small" target="_blank">Visit Sitelets Plugin Website</a>
						</div>
					</div>
					<div class="col__35">
						<img src="<?php echo plugin_dir_url(__FILE__); ?>assets/img/dashboard.svg" class="w__100" alt="">
					</div>
				</div>
			</div>
			<div class="__container_tab">
				<form method="post">
					<?php
					do_settings_sections( MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE );
					settings_fields( 'MULTISITE_SITELETS_license' );
					?>

				</form>

				<h4>
				<?php
					if(get_option( 'MULTISITE_SITELETS_license_status' ) == 'valid')
					{
						$site_limit = get_option( 'MULTISITE_SITELETS_site_limit' );
						$number_of_sites = count(get_option('MULTISITE_SITELETS_selected_sites', []));

						$all_sites = get_sites();

						// remove any sites that are no longer in the network
						$selected_sites = get_option('MULTISITE_SITELETS_selected_sites', []);
						$selected_sites = array_filter($selected_sites, function($site) use ($all_sites) {
							foreach($all_sites as $s) {
								if($s->blog_id == $site) {
									return true;
								}
							}

							return false;
						});

						update_option('MULTISITE_SITELETS_selected_sites', $selected_sites);

						if($number_of_sites > $site_limit)
						{
							echo '<div class="notice notice-error"><p>' . __( 'You have exceeded the number of sites allowed by your license.' ) . '</p></div>';
							$number_of_sites = '<span style="color: red;">' . $number_of_sites . '</span>';
						}

						if($site_limit < count($all_sites))
						{
							echo '<div class="notice notice-error"><p>' . __( 'Your current license can only activate up to ' . $site_limit . ' sub sites. Please <a href="https://sitelets.com">visit our site</a> and upgrade your license to activate more.' ) . '</p></div>';
						}

						echo "Licensed Sitelets: " . get_option( 'MULTISITE_SITELETS_site_limit' ) . "<br/>";
						echo "Currently using: $number_of_sites of $site_limit";
					}
					else
					{
						$number_of_sites = get_sites( ['count' => true] );
						echo "Current Site Count: $number_of_sites";
					}
				?>
				</h4>
			</div>
		</div>
		<?php
	}

	/**
	 * Adds content to the settings section.
	 *
	 * @return void
	 */
	public function license_key_settings_section() {
		if(get_option( 'MULTISITE_SITELETS_license_status' ) == 'valid')
		{
			echo '<div class="notice notice-success"><p>' . __( 'Your license is valid and active.' ) . '</p></div>';
		}
	}

	/**
	 * Outputs the license key settings field.
	 *
	 * @return void
	 */
	public function license_key_settings_field() {
		$license = get_option( 'MULTISITE_SITELETS_license_key' );
		$status  = get_option( 'MULTISITE_SITELETS_license_status' );

		?>
		<?php
		printf(
			'<input type="text" class="regular-text" id="MULTISITE_SITELETS_license_key" name="MULTISITE_SITELETS_license_key" value="%s" placeholder="%s" />',
			esc_attr( $license ), esc_attr( 'Enter your license key' )
		);
		$button = array(
			'name'  => 'multisite_sitelet_edd_license_deactivate',
			'label' => __( 'Deactivate License' ),
		);
		if ( 'valid' !== $status ) {
			$button = array(
				'name'  => 'multisite_sitelets_edd_license_activate',
				'label' => __( 'Activate License' ),
			);
		}
		
		wp_nonce_field( 'MULTISITE_SITELETS_nonce', 'MULTISITE_SITELETS_nonce' );
		?>
		<input type="submit" class="button-secondary" name="<?php echo esc_attr( $button['name'] ); ?>" value="<?php echo esc_attr( $button['label'] ); ?>"/>
		<input type="submit" class="button-secondary" name="multisite_sitelets_edd_license_clear" value="Clear License" onclick="return confirm('Are you sure you want to clear the license key?')"/>
		<?php
	}

	/**
	 * Registers the license key setting in the options table.
	 *
	 * @return void
	 */
	public function register_option() {
		register_setting( 'MULTISITE_SITELETS_license', 'MULTISITE_SITELETS_license_key', [$this,'edd_sanitize_license'] );
		register_setting( 'MULTISITE_SITELETS_license', 'MULTISITE_SITELETS_license_status' );
		register_setting( 'MULTISITE_SITELETS_license', 'MULTISITE_SITELETS_site_limit' );
		register_setting( 'MULTISITE_SITELETS_license', 'MULTISITE_SITELETS_selected_sites' );
	}

	/**
	 * Sanitizes the license key.
	 *
	 * @param string  $new The license key.
	 * @return string
	 */
	public function edd_sanitize_license( $new ) {
		$old = get_option( 'MULTISITE_SITELETS_license_key' );
		if ( $old && $old !== $new ) {
			delete_option( 'MULTISITE_SITELETS_license_status' ); // new license has been entered, so must reactivate
		}

		return sanitize_text_field( $new );
	}

	/**
	 * Activates the license key.
	 *
	 * @return void
	 */
	public function activate_license() {

		// listen for our activate button to be clicked
		if ( ! isset( $_POST['multisite_sitelets_edd_license_activate'] ) ) {
			return;
		}

		// run a quick security check
		if ( ! check_admin_referer( 'MULTISITE_SITELETS_nonce', 'MULTISITE_SITELETS_nonce' ) ) {
			return; // get out if we didn't click the Activate button
		}

		$license = ! empty( $_POST['MULTISITE_SITELETS_license_key'] ) ? $_POST['MULTISITE_SITELETS_license_key'] : '';

		if ( ! $license ) {
			return;
		}

		$license = $this->edd_sanitize_license( $license );

		// data to send in our API request
		$api_params = array(
			'edd_action'  => 'activate_license',
			'license'     => $license,
			'url'         => home_url(),
			'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
		);

		$items = array_keys(MULTISITE_SITELETS_PRO_ITEM_IDS);
		array_unshift( $items, MULTISITE_SITELETS_FREE_ITEM_ID );

		foreach ( $items as $item_id ) {
			$api_params['item_id'] = $item_id;

			// Call the custom API.
			$response = wp_remote_post(
				MULTISITE_SITELETS_STORE_URL,
				array(
					'timeout'   => 15,
					'sslverify' => false,
					'body'      => $api_params,
				)
			);

			if ( is_wp_error( $response ) ) {
				break;
			}
			if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
				break;
			}

			$license_data = json_decode( wp_remote_retrieve_body( $response ) );

			if ( $license_data->error != 'item_name_mismatch' && $license_data->error != 'invalid_item_id' ) {
				break;
			}
		}

		// make sure the response came back okay
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			if ( is_wp_error( $response ) ) {
				$message = $response->get_error_message();
			} else {
				$message = __( 'An error occurred, please try again.' );
			}
		} else {

			if ( false === $license_data->success ) {

				switch ( $license_data->error ) {

					case 'expired':
						$message = sprintf(
							/* translators: the license key expiration date */
							__( 'Your license key expired on %s.' ),
							date_i18n( get_option( 'date_format' ), strtotime( $license_data->expires, current_time( 'timestamp' ) ) )
						);
						break;

					case 'disabled':
					case 'revoked':
						$message = __( 'Your license key has been disabled.' );
						break;

					case 'missing':
						$message = __( 'Invalid license.' );
						break;

					case 'invalid':
					case 'site_inactive':
						$message = __( 'Your license is not active for this URL.' );
						break;

					case 'item_name_mismatch':
						/* translators: the plugin name */
						$message = sprintf( __( 'This appears to be an invalid license key for %s.' ), MULTISITE_SITELETS_ITEM_NAME );
						break;

					case 'no_activations_left':

						$message = __( 'Your license key has reached its activation limit.' );
							
						break;

					default:
						$message = __( 'An error occurred, please try again.' );
						break;
				}
			}
		}

			// Check if anything passed on a message constituting a failure
		if ( ! empty( $message ) ) {
			$_GET['multisite_sitelets_notice_error'] = $message;
			return;
		}

		// $license_data->license will be either "valid" or "invalid"
		if ( 'valid' === $license_data->license ) {

			$site_limit = 5;

			if(isset($license_data->item_id) && isset(MULTISITE_SITELETS_PRO_ITEM_IDS[$license_data->item_id])) {
				$site_limit = MULTISITE_SITELETS_PRO_ITEM_IDS[$license_data->item_id];
			}

			update_option( 'MULTISITE_SITELETS_site_product', $license_data->item_id );
			update_option( 'MULTISITE_SITELETS_site_limit', $site_limit );

			if(!is_array(get_option('MULTISITE_SITELETS_selected_sites')) || count(get_option('MULTISITE_SITELETS_selected_sites')) > $site_limit) {
				$subsites = get_sites();

				// Sort subsites by title
				usort($subsites, function($a, $b) {
					return strcmp(get_blog_option($a->blog_id, 'blogname'), get_blog_option($b->blog_id, 'blogname'));
				});

				// add the first ten sub sites to the selected sites list
				$selected_sites = [];
				foreach($subsites as $site) {
					if(count($selected_sites) >= $site_limit) {
						break;
					}

					$selected_sites[] = $site->blog_id;
				}

				update_option('MULTISITE_SITELETS_selected_sites', $selected_sites);

				// Check if the number of sites exceeds the license limit
				// if($number_of_sites > $site_limit)
				// {
				// 	$_GET['multisite_sitelets_notice_error'] = 'You are exceeding the number of sites allowed by the free license. Please upgrade to our pro version.';

				// 	delete_option( 'MULTISITE_SITELETS_license_status' );
				// 	delete_option( 'MULTISITE_SITELETS_license_key' );

				// 	return;
				// }
			}

			update_option( 'MULTISITE_SITELETS_license_key', $license );

			$_GET['multisite_sitelets_notice_success'] = true;
		}

		update_option( 'MULTISITE_SITELETS_license_status', $license_data->license );
	}

	/**
	 * Deactivates the license key.
	 * This will decrease the site count.
	 *
	 * @return void
	 */
	public function deactivate_license() {

		// listen for our activate button to be clicked
		if ( isset( $_POST['multisite_sitelet_edd_license_deactivate'] ) ) {

			// run a quick security check
			if ( ! check_admin_referer( 'MULTISITE_SITELETS_nonce', 'MULTISITE_SITELETS_nonce' ) ) {
				return; // get out if we didn't click the Activate button
			}

			// retrieve the license from the database
			$license = trim( get_option( 'MULTISITE_SITELETS_license_key' ) );

			// data to send in our API request
			$api_params = array(
				'edd_action'  => 'deactivate_license',
				'license'     => $license,
				'item_id'     => MULTISITE_SITELETS_FREE_ITEM_ID,
//				'item_name'   => rawurlencode( MULTISITE_SITELETS_ITEM_NAME ), // the name of our product in EDD
				'url'         => home_url(),
				'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
			);

			// Call the custom API.
			$response = wp_remote_post(
				MULTISITE_SITELETS_STORE_URL,
				array(
					'timeout'   => 15,
					'sslverify' => false,
					'body'      => $api_params,
				)
			);

			// make sure the response came back okay
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {

				if ( is_wp_error( $response ) ) {
					$message = $response->get_error_message();
				} else {
					$message = __( 'An error occurred, please try again.' );
				}

				$redirect = add_query_arg(
					array(
						'page'          => MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE,
						'sl_activation' => 'false',
						'message'       => rawurlencode( $message ),
					),
					admin_url( 'admin.php?page=multisite_sitelets&error=1' )
				);

				//wp_safe_redirect( $redirect );
				//exit();
				//return;
			}

			// decode the license data
			$license_data = json_decode( wp_remote_retrieve_body( $response ) );

			// $license_data->license will be either "deactivated" or "failed"
			if ( 'deactivated' === $license_data->license ) {
				delete_option( 'MULTISITE_SITELETS_license_status' );
				delete_option( 'MULTISITE_SITELETS_site_limit' );
			}

			//wp_safe_redirect( admin_url( 'admin.php?page=multisite_sitelets' ) );
			//exit();
		}
	}

	public function clear_license() {
		if ( isset( $_POST['multisite_sitelets_edd_license_clear'] ) ) {
			if ( ! check_admin_referer( 'MULTISITE_SITELETS_nonce', 'MULTISITE_SITELETS_nonce' ) ) {
				return; // get out if we didn't click the Activate button
			}

			delete_option( 'MULTISITE_SITELETS_license_key' );
			delete_option( 'MULTISITE_SITELETS_license_status' );
			delete_option( 'MULTISITE_SITELETS_site_limit' );
		}
	}
	

	public function check_license($license = false,$return = false) {

		if( get_transient( 'MULTISITE_SITELETS_license_check' ) == 'active' && !$return ) {
			return true;
		}

		if(!$license)
			$license = trim( get_option( 'MULTISITE_SITELETS_license_key' ) );
		
		$product_id = get_option( 'MULTISITE_SITELETS_site_product', MULTISITE_SITELETS_FREE_ITEM_ID );

		$api_params = array(
			'edd_action'  => 'check_license',
			'license'     => $license,
			'item_id'     => $product_id,
//			'item_name'   => rawurlencode( MULTISITE_SITELETS_ITEM_NAME ),
			'url'         => home_url(),
			'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
		);

		// Call the custom API.
		$response = wp_remote_post(
			MULTISITE_SITELETS_STORE_URL,
			array(
				'timeout'   => 15,
				'sslverify' => false,
				'body'      => $api_params,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$license_data = json_decode( wp_remote_retrieve_body( $response ) );

		if ( 'valid' === $license_data->license ) {
			// this license is still valid
			set_transient( 'MULTISITE_SITELETS_license_check', 'active', 60*60*24 );

			if($return)
				return $license_data;
			else
				return true;
		} else {
			// this license is no longer valid
			if($return)
				return $license_data;
			else
				return false;
		}
	}

	/**
	 * This is a means of catching errors from the activation method above and displaying it to the customer
	 */
	public function admin_notices() {
		if ( isset( $_GET['sl_activation'] ) && ! empty( $_GET['message'] ) ) {

			switch ( $_GET['sl_activation'] ) {

				case 'false':
					$message = urldecode( $_GET['message'] );
					?>
					<div class="error">
						<p><?php echo wp_kses_post( $message ); ?></p>
					</div>
					<?php
					break;

				case 'true':
				default:
					// Developers can put a custom success message here for when activation is successful if they way.
					break;

			}
		}
	}

	public function status() {
		if(is_main_site())
			return true;
		else {
			switch_to_blog(get_main_site_id());
			$status = get_option( 'MULTISITE_SITELETS_license_status' );
			$selected_sites = get_option('MULTISITE_SITELETS_selected_sites', []);

			restore_current_blog();

			if($status === 'valid')
			{
				// is the current blog on the selected sites list
				if(in_array(get_current_blog_id(), $selected_sites))
					return true;
			}

			return false;
		}
	}

	public function manage_sitelets() {
		$site_limit = get_option( 'MULTISITE_SITELETS_site_limit', 0 );
		$status = get_option( 'MULTISITE_SITELETS_license_status' );

		$site_count = get_sites( ['count' => true] );

		$selected_sites = get_option('MULTISITE_SITELETS_selected_sites', []);
		$remaining_sites = $site_limit - count($selected_sites);

		if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sitelets'])) {
			check_admin_referer('MULTISITE_SITELETS_nonce', 'MULTISITE_SITELETS_nonce');
			$selected_sites = array_slice($_POST['sitelets'], 0, $site_limit);
			update_option('MULTISITE_SITELETS_selected_sites', $selected_sites);
			$remaining_sites = $site_limit - count($selected_sites);
		}

		?>
		<div id="sitelets-sl-tab" class="tab">
			<form method="post">
				<?php wp_nonce_field('MULTISITE_SITELETS_nonce', 'MULTISITE_SITELETS_nonce'); ?>
				<div class="head__title_tab __line_bottom space__between">
					<h2 class="title__tab m__0">
						<svg width="17" height="16" viewBox="0 0 17 16" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path d="M7.335 1.23136L1.74612 3.97677C1.41275 4.13365 1.41275 4.60429 1.74612 4.78078L7.335 7.5262C7.9233 7.82035 8.60966 7.82035 9.17835 7.5262L14.7672 4.78078C15.1006 4.6239 15.1006 4.15326 14.7672 3.97677L9.17835 1.23136C8.59004 0.937204 7.90369 0.937204 7.335 1.23136Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								<path d="M1.55078 11.0361L7.33576 13.8796C7.92406 14.1737 8.61041 14.1737 9.19872 13.8796L14.9837 11.0361" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								<path d="M1.55078 7.85938L7.33576 10.7028C7.92406 10.997 8.61041 10.997 9.19872 10.7028L14.9837 7.85938" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
						<span>Sitelets</span>
					</h2>
					<?php if($site_count <= $site_limit) : ?>
					<div class="__action__btn_tabs">
						<div class="__flex_act_tabs">
							<a href="#!" class="disabled__all __all_act">Disable All</a>
							<div class="__check__animate">
								
								<input type="checkbox" name="selected__all_tabs" id="selected__all_tabs">
								<label for="selected__all_tabs">
									<div class="__act_checkbox_tabs">
										<div class="element__check_act">
											<div class="__text_act __text_on">ON</div>
											<div class="__icon__act_check">
												<span class="__icon__act_on">
													<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
														<path d="M0 4H10" stroke="#2962FF"/>
														<path d="M7 1L10 4L7 7" stroke="#2962FF"/>
													</svg>
												</span>
												<span class="__icon__act_off">
													<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
														<path d="M11 4L1 4" stroke="white"/>
														<path d="M4 7L1 4L4 1" stroke="white"/>
													</svg>
												</span>
											</div>
											<div class="__text_act __text_off">OFF</div>
										</div>
									</div>
								</label>
							</div>
							<a href="#!" class="enable__all __all_act">Enable All</a>
						</div>
						<button type="submit" class="__btn_sl">Save</button>
					</div>
					<?php endif; ?>
				</div>
				<div class="__container_tab">
					<?php
					if (isset($_GET['multisite_sitelets_notice_success'])) {
						echo '<div class="notice notice-success is-dismissible">
								<p>' . __('Your settings have been saved successfully!') . '</p>
							</div>';
					}
				
					// Display an error notice
					if (isset($_GET['multisite_sitelets_notice_error'])) {
						echo '<div class="notice notice-error is-dismissible">
								<p>' . $_GET['multisite_sitelets_notice_error'] . '</p>
							</div>';
					}

					if($status !== 'valid') {
						echo '<div class="notice notice-error"><p>' . __( 'You need to activate your license before you can manage sitelets.' ) . '</p></div>';
						return;
					}

					$number_of_sites = count(get_option('MULTISITE_SITELETS_selected_sites', []));

					if($number_of_sites > $site_limit)
					{
						echo '<div class="notice notice-error"><p>' . __( 'You have exceeded the number of sites allowed by your license.' ) . '</p></div>';
						$number_of_sites = '<span style="color: red;">' . $number_of_sites . '</span>';
					}
					?>
					<div class="row__col">
						<div class="col__60">
							<?php
							if($status === 'valid') {
								echo "<h3>Licensed Sitelets: " . $site_limit . "&nbsp;&nbsp;<a style=\"white-space:nowrap;padding:.5em .9em;\" class=\"__btn_sl\" href='https://sitelets.com' target='_blank'><img height=\"20px\" width=\"20px\" style=\"width:20px;vertical-align:middle;\" src=\"" . plugin_dir_url(__FILE__) . "assets/img/upgradebtn.svg\" alt=\"Upgrade License\">&nbsp;Upgrade License</a></h3>";
							}
							?>
							<p id="remaining_sitelets_text"><?php printf(__('You can select up to %d sites. Remaining: %d'), $site_limit, $remaining_sites); ?></p>
						</div>
					</div>

					<section class="section__widget">
						<?php $this->display_sitelets_form($remaining_sites); ?>
					</section>
				</div>

				<div class="row__col footer__content_tab __line_top flex__end mt__3">
					<input type="submit" class="__btn_sl" value="<?php esc_attr_e('Save'); ?>">
				</div>
			</form>
		</div>
		<?php
	}

	public function display_sitelets_form($site_limit) {
		$all_sites = get_sites();
		$selected_sites = get_option('MULTISITE_SITELETS_selected_sites', []);

		usort($all_sites, function($a, $b) {
			return strcmp(get_blog_option($a->blog_id, 'blogname'), get_blog_option($b->blog_id, 'blogname'));
		});

		?>
		<div class="row__col">
			<?php foreach ($all_sites as $site) : ?>
				<?php if ($site->blog_id == get_main_site_id()) continue; ?>
				<div class="col__33 col__tb_50">
					<div class="__box_act__checkbox">
						<div class="__check__animate">
							<input type="checkbox" name="sitelets[]" id="basic__<?php echo $site->blog_id; ?>" value="<?php echo esc_attr($site->blog_id); ?>" <?php checked(in_array($site->blog_id, $selected_sites)); ?> <?php disabled(count($selected_sites) >= $site_limit && !in_array($site->blog_id, $selected_sites)); ?>>
							<label for="basic__<?php echo $site->blog_id; ?>">
								<div class="__text_box_act_checkbox"><?php echo esc_html(get_blog_option($site->blog_id, 'blogname')); ?></div>
								<div class="__act_checkbox_tabs">
									<div class="element__check_act">
										<div class="__text_act __text_on">ON</div>
										<div class="__icon__act_check">
											<span class="__icon__act_on">
												<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
													<path d="M0 4H10" stroke="#2962FF"/>
													<path d="M7 1L10 4L7 7" stroke="#2962FF"/>
												</svg>
											</span>
											<span class="__icon__act_off">
												<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
													<path d="M11 4L1 4" stroke="white"/>
													<path d="M4 7L1 4L4 1" stroke="white"/>
												</svg>
											</span>
										</div>
										<div class="__text_act __text_off">OFF</div>
									</div>
								</div>
							</label>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<?php
	}

	public function feedback_page() {
		$current_user = wp_get_current_user();
		$user_role = implode(', ', $current_user->roles);
		$site_domain = parse_url(get_home_url(), PHP_URL_HOST);
		$user_email = $current_user->user_email; // Get the current user's email
		?>
		<div id="feedback-sl-tab" class="tab">
			<h2>Submit Feedback or a Bug Report</h2>
            <p>Use the form below to submit feedback or a bug report. Please provide as much detail as possible.</p>
			
			<!-- Bug Report Form -->
			<form id="bug-report-form">
                <input type="hidden" id="browser-info" class="regular-text">

				<table class="form-table">
					<tr>
						<th><label for="bug-title">Subject</label></th>
						<td><input type="text" id="bug-title" name="title" class="regular-text" required></td>
					</tr>
					<tr>
						<th><label for="bug-description">Description</label></th>
						<td><textarea id="bug-description" name="description" class="large-text" rows="5" required></textarea></td>
					</tr>
					<tr>
						<th><label for="bug-type">Type of Report</label></th>
						<td>
							<select id="bug-type" name="type" class="regular-text" required>
								<option value="bug">Bug</option>
								<option value="feature">Feature Request</option>
								<option value="feedback">Feedback</option>
								<option value="other">Other</option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="bug-severity">Severity</label></th>
						<td>
							<select id="bug-severity" name="severity" class="regular-text" required>
								<option value="low">Low</option>
								<option value="medium">Medium</option>
								<option value="high">High</option>
								<option value="critical">Critical</option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="user-email">Email</label></th>
						<td><input type="email" id="user-email" name="email" value="<?php echo esc_attr($user_email); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label>User</label></th>
						<td><input type="text" id="user-name" value="<?php echo esc_attr($current_user->user_login); ?>" class="regular-text" readonly></td>
					</tr>
					<tr>
						<th><label>User Role</label></th>
						<td><input type="text" id="user-role" value="<?php echo esc_attr($user_role); ?>" class="regular-text" readonly></td>
					</tr>
					<tr>
						<th><label>Site Domain</label></th>
						<td><input type="text" id="site-domain" value="<?php echo esc_attr($site_domain); ?>" class="regular-text" readonly></td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary">Submit Feedback</button>
				</p>
			</form>
			
			<div id="bug-report-message" style="margin-top: 20px;"></div>
		</div>
		<?php
	}

	public function enqueue_scripts($hook_suffix) {
		if (('toplevel_page_' . MULTISITE_SITELETS_PLUGIN_LICENSE_PAGE) !== $hook_suffix && MULTISITE_SITELETS_PLUGIN_SITELETS_PAGE !== $hook_suffix) {
			return;
		}

		wp_enqueue_script(
			'menu-tabs-custom-script',
			plugin_dir_url(__FILE__) . 'assets/js/menu-tabs-custom.js',
			array('jquery'), 
			'1.0',
			true 
		);

		wp_enqueue_style(
			'menu-tabs-custom-style',
			plugin_dir_url(__FILE__) . 'assets/css/menu-tabs-custom.css',
			array(),
			'1.0'
		);

		wp_enqueue_script('receiver-notification-script', plugin_dir_url(__FILE__) . 'js/sitelet-notification.js', array('jquery'), '1.0', true);
		wp_localize_script('receiver-notification-script', 'receiverNotification', array(
			'apiUrl' => MULTISITE_SITELETS_NOTIFICATION_URL,
			'loadingSvg' => plugin_dir_url(__FILE__) . 'assets/img/loading.svg',
			'nonce' => wp_create_nonce('receiver_notification_nonce')
		));
		wp_enqueue_style('receiver-notification-style', plugin_dir_url(__FILE__) . 'assets/css/sitelet-notification.css');

		wp_enqueue_script('sitelets-form-script', plugins_url('/js/sitelets-manage-form.js', __FILE__), array('jquery'), '1.0', true);
		wp_localize_script('sitelets-form-script', 'siteletsForm', array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('sitelets_form_nonce'),
			'site_limit' => get_option('MULTISITE_SITELETS_site_limit', 0),
		));
	}

	public function activate_site($blog_id) {
		if(get_option( 'MULTISITE_SITELETS_license_status' ) == 'valid')
		{
			$site_limit = get_option( 'MULTISITE_SITELETS_site_limit' );
			$number_of_sites = count(get_option('MULTISITE_SITELETS_selected_sites', []));

			$all_sites = get_sites();

			// remove any sites that are no longer in the network
			$selected_sites = get_option('MULTISITE_SITELETS_selected_sites', []);
			$selected_sites = array_filter($selected_sites, function($site) use ($all_sites) {
				foreach($all_sites as $s) {
					if($s->blog_id == $site) {
						return true;
					}
				}

				return false;
			});

			if (!in_array($blog_id, $selected_sites) && count($selected_sites) < $site_limit) {
				$selected_sites[] = $blog_id;
				update_option('MULTISITE_SITELETS_selected_sites', $selected_sites);
	
				return true;
			}
		}

		return false;
	}
}

new mulsitsite_sitelets_edd_licensing();