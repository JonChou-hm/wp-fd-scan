<?php
/**
 * Script / style registration for the React admin apps.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

use Webkul\SalesforceConnector\Accounts\OAuth;
use Webkul\SalesforceConnector\Core\Capabilities;
use Webkul\SalesforceConnector\Migration\Legacy_Migrator;
use Webkul\SalesforceConnector\Sync\Order_Events;

defined( 'ABSPATH' ) || exit;

/**
 * Bundles (built by @wordpress/scripts into build/):
 *  - extension-api : window.wksfc (hooks, registry, shared components, api). Loaded first.
 *  - admin         : dashboard SPA (WooCommerce → Salesforce Integration).
 *  - settings      : accounts UI (WooCommerce → Settings → Salesforce Integration).
 *  - wizard        : setup wizard.
 *  - metabox       : order screen box.
 */
class Assets {

	const API_HANDLE = 'wksfc-extension-api';

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Upgrade URL.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		/**
		 * Filter the "Get Pro" URL.
		 *
		 * @since 1.0.0
		 * @param string $url URL.
		 */
		return (string) apply_filters( 'wksfc_upgrade_url', 'https://store.webkul.com/' );
	}

	/**
	 * Pro plugin basename.
	 *
	 * @return string
	 */
	public static function pro_basename() {
		/**
		 * Filter the Pro add-on's plugin basename (folder/file.php).
		 *
		 * @since 1.0.0
		 * @param string $basename Basename.
		 */
		return (string) apply_filters( 'wksfc_pro_basename', 'webkul-salesforce-integration-with-woocommerce-pro/webkul-salesforce-integration-with-woocommerce-pro.php' );
	}

	/**
	 * Whether Pro is installed but not active.
	 *
	 * @return bool
	 */
	public static function pro_installed_inactive() {
		if ( wksfc_is_pro_active() ) {
			return false;
		}
		$basename = self::pro_basename();
		if ( '' === $basename || ! file_exists( WP_PLUGIN_DIR . '/' . $basename ) ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return ! is_plugin_active( $basename );
	}

	/**
	 * One-click "Activate Pro" URL, or '' when Pro is not installed / already active /
	 * the user cannot activate plugins.
	 *
	 * @return string
	 */
	public static function pro_activate_url() {
		if ( ! current_user_can( 'activate_plugins' ) || ! self::pro_installed_inactive() ) {
			return '';
		}
		// Raw URL (not wp_nonce_url(), which HTML-escapes "&"): it is used as a JS href and escaped on output in PHP.
		return add_query_arg(
			array(
				'action'   => 'wksfc_activate_pro',
				'_wpnonce' => wp_create_nonce( 'wksfc_activate_pro' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Register a built bundle.
	 *
	 * @param string $handle Handle.
	 * @param string $entry  Entry name in build/.
	 * @param array  $deps   Extra dependencies.
	 */
	private function register_bundle( $handle, $entry, array $deps = array() ) {
		$asset_file = WKSFC_DIR . 'build/' . $entry . '.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(),
			'version'      => WKSFC_VERSION,
		);
		wp_register_script( $handle, WKSFC_URL . 'build/' . $entry . '.js', array_merge( $asset['dependencies'], $deps ), $asset['version'], true );
		wp_set_script_translations( $handle, 'webkul-commerce-sync-for-salesforce-and-woocommerce', WKSFC_DIR . 'languages' );
		if ( is_readable( WKSFC_DIR . 'build/' . $entry . '.css' ) ) {
			wp_register_style( $handle, WKSFC_URL . 'build/' . $entry . '.css', array( 'wp-components' ), $asset['version'] );
		}
	}

	/**
	 * Data shared with every bundle (window.wksfcData). Contains no secrets.
	 *
	 * @return array
	 */
	public static function localized_data() {
		$data = array(
			'version'         => WKSFC_VERSION,
			'apiVersion'      => WKSFC_EXTENSION_API,
			'restNamespace'   => 'wksfc/v1',
			'adminUrl'        => admin_url(),
			'pluginUrl'       => WKSFC_URL,
			'dashboardUrl'    => admin_url( 'admin.php?page=' . Admin_Menu::SLUG ),
			'settingsUrl'     => admin_url( 'admin.php?page=wc-settings&tab=wksfc' ),
			'wizardUrl'       => admin_url( 'admin.php?page=' . Admin_Menu::WIZARD_SLUG ),
			// Raw URL: wp_nonce_url() HTML-escapes "&", which breaks the nonce when JS uses it as an href.
			'logsExportUrl'   => add_query_arg(
				array(
					'action'   => 'wksfc_export_logs',
					'_wpnonce' => wp_create_nonce( 'wksfc_export_logs' ),
				),
				admin_url( 'admin-post.php' )
			),
			'callbackUrl'     => OAuth::callback_url(),
			'upgradeUrl'      => self::upgrade_url(),
			'proActivateUrl'  => self::pro_activate_url(),
			'docsUrl'         => 'https://webkul.com/blog/woocommerce-salesforce-connector/',
			'supportUrl'      => 'https://webkul.uvdesk.com/',
			'features'        => wksfc()->features()->all(),
			'isPro'           => wksfc_is_pro_active(),
			'extensions'      => array_map(
				static fn( $e ) => array(
					'name'    => $e['name'],
					'version' => $e['version'],
				),
				wksfc()->extensions()->get()
			),
			'wizardState'     => (string) get_option( 'wksfc_wizard_state', '' ),
			'realtimeEnabled' => Order_Events::realtime_enabled(),
			'legacy'          => array(
				'active'  => class_exists( 'WooSfRest' ),
				'hasData' => Legacy_Migrator::has_legacy_data(),
			),
			'currency'        => get_woocommerce_currency(),
			'siteName'        => get_bloginfo( 'name' ),
			'userEmail'       => wp_get_current_user()->user_email,
			'screenOptions'   => (object) Screen_Options::get(),
			'maxPerPage'      => Screen_Options::MAX_PER_PAGE,
		);

		/**
		 * Filter data exposed to the admin apps as window.wksfcData. Never add secrets.
		 *
		 * @since 1.0.0
		 * @param array $data Data.
		 */
		return (array) apply_filters( 'wksfc_admin_localized_data', $data );
	}

	/**
	 * Enqueue on our screens.
	 *
	 * @param string $hook_suffix Hook.
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! Capabilities::current_user_can() ) {
			return;
		}
		$screen      = get_current_screen();
		$is_settings = 'woocommerce_page_wc-settings' === $hook_suffix && isset( $_GET['tab'] ) && 'wksfc' === sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_order    = $screen && function_exists( 'wc_get_page_screen_id' ) && wc_get_page_screen_id( 'shop-order' ) === $screen->id;
		$app         = null;
		if ( Admin_Menu::is_page( Admin_Menu::SLUG ) ) {
			$app = array( 'wksfc-admin', 'admin' );
		} elseif ( Admin_Menu::is_page( Admin_Menu::WIZARD_SLUG ) ) {
			$app = array( 'wksfc-wizard', 'wizard' );
		} elseif ( $is_settings ) {
			$app = array( 'wksfc-settings', 'settings' );
		} elseif ( $is_order ) {
			$app = array( 'wksfc-metabox', 'metabox' );
		}
		if ( ! $app ) {
			return;
		}

		$this->register_bundle( self::API_HANDLE, 'extension-api' );
		wp_add_inline_script( self::API_HANDLE, 'window.wksfcData = ' . wp_json_encode( self::localized_data() ) . ';', 'before' );

		/**
		 * Script handles that must load after the extension API and before the Lite apps render
		 * (Pro registers its bundle here).
		 *
		 * @since 1.0.0
		 * @param string[] $handles Handles.
		 * @param string   $app     admin|wizard|settings|metabox.
		 */
		$extra = (array) apply_filters( 'wksfc_admin_script_dependencies', array(), $app[1] );

		/**
		 * Fires after the extension API was registered, so extensions can register their bundles
		 * with a dependency on `wksfc-extension-api`.
		 *
		 * @since 1.0.0
		 * @param string $app App id.
		 */
		do_action( 'wksfc_register_admin_assets', $app[1] );

		$this->register_bundle( $app[0], $app[1], array_merge( array( self::API_HANDLE ), $extra ) );
		wp_enqueue_script( $app[0] );
		wp_enqueue_style( 'wp-components' );
		if ( wp_style_is( self::API_HANDLE, 'registered' ) ) {
			wp_enqueue_style( self::API_HANDLE );
		}
		if ( wp_style_is( $app[0], 'registered' ) ) {
			wp_enqueue_style( $app[0] );
		}
		foreach ( $extra as $handle ) {
			if ( wp_style_is( $handle, 'registered' ) ) {
				wp_enqueue_style( $handle );
			}
		}
	}
}
