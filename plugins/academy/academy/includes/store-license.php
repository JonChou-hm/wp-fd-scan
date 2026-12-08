<?php
namespace Academy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Academy LMS's StoreEngine SDK client: usage sharing the administrator agrees
 * to, and the deactivation-reason prompt. The free plugin registers against the
 * Pro product (198), as other free Kodezen plugins do.
 *
 * No usage data is sent before consent, and the other SDK features stay off:
 * wordpress.org owns updates (no `use_update`), there is no license
 * (`license()` throws for free clients, so no `init_restapi`), promotions would
 * contact the store on their own, and the setup wizard asks for consent instead
 * of the SDK's admin notice.
 */
class StoreLicense {

	/** @var \SE_License_SDK_Client|null */
	private static $sdk_client = null;

	public static function init() {
		if ( ! did_action( 'plugins_loaded' ) ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_sdk' ) );
		} else {
			self::load_sdk();
		}

		add_filter( 'plugin_action_links_' . ACADEMY_PLUGIN_BASENAME, array( __CLASS__, 'add_opt_out_link' ), 20 );
	}

	public static function load_sdk() {
		if ( null !== self::$sdk_client || ! function_exists( 'se_license_init' ) ) {
			return;
		}

		self::$sdk_client = se_license_init( array(
			'package_file'        => ACADEMY_PLUGIN_FILE,
			// No translation: this can run before the textdomain is loaded.
			'package_name'        => 'Academy LMS',
			'product_id'          => 198,
			'is_free'             => true,
			'slug'                => ACADEMY_PLUGIN_SLUG,
			'basename'            => ACADEMY_PLUGIN_BASENAME,
			'package_type'        => 'plugin',
			'package_version'     => ACADEMY_VERSION,
			'allow_local'         => true,
			'use_update'          => false,
			'init_restapi'        => false,
			'init_promotions'     => false,
			'init_insights'       => true,
			'should_show_optin'   => false,
			'license_server'      => 'https://store.kodezen.com/',
			'product_logo'        => ACADEMY_ASSETS_URI . 'images/logo.svg',
			'terms_url'           => 'https://kodezen.com/terms-and-conditions/',
			'privacy_policy_url'  => 'https://store.kodezen.com/privacy-policy/',
			'primary_color'       => '#7b68ee',
		) );
	}

	/**
	 * Record the administrator's choice. Allowing starts usage sharing; declining
	 * sends nothing, and tells the store only when sharing was on before.
	 *
	 * @param bool $allow Whether usage data may be shared.
	 * @return bool False when the SDK is not available.
	 */
	public static function set_usage_sharing( bool $allow ): bool {
		if ( ! self::$sdk_client ) {
			return false;
		}

		if ( $allow ) {
			self::$sdk_client->insights()->optIn();
		} else {
			self::$sdk_client->insights()->optOut();
		}

		return true;
	}

	/**
	 * Sharing can be switched off at any time from the Plugins screen.
	 *
	 * @param string[] $links Plugin action links.
	 * @return string[]
	 */
	public static function add_opt_out_link( $links ) {
		if ( self::$sdk_client && current_user_can( 'manage_options' ) && self::$sdk_client->insights()->is_tracking_allowed() ) {
			$links['academy_usage_opt_out'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( self::$sdk_client->insights()->get_opt_out_url() ),
				esc_html__( 'Stop sharing usage data', 'academy' )
			);
		}

		return $links;
	}
}
