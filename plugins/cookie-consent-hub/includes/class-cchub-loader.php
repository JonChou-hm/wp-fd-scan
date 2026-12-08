<?php
/**
 * Bootstraps the plugin and owns its option schema.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin together and keeps the stored option schema current.
 */
class CCHub_Loader {

	/**
	 * Guards against init() running twice in one request.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Options this plugin owns, mapped to their activation default.
	 *
	 * The third element of each entry is the autoload flag. Only options the
	 * front-end script injector reads on every page view are autoloaded; the
	 * API key and the admin-only bookkeeping are not.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function options() {
		return array(
			'cchub_api_key'           => array( '', false ),
			'cchub_domain_id'         => array( '', false ),
			'cchub_encrypted_data_id' => array( '', true ),
			'cchub_script_url'        => array( '', true ),
			'cchub_popup_enabled'     => array( true, true ),
			'cchub_popup_region'      => array( 'global', false ),
			'cchub_popup_side'        => array( 'bottom-right', false ),
			'cchub_script_blocking'   => array( true, true ),
			'cchub_blocking_mode'     => array( 'auto', true ),
			'cchub_connected'         => array( false, true ),
			'cchub_last_synced'       => array( 0, false ),

			// Onboarding + subscription state (schema 3).
			'cchub_setup_complete'    => array( false, false ),
			'cchub_sub_status'        => array( '', false ),
			'cchub_sub_plan'          => array( '', false ),

			// End of the current billing period, as a Unix timestamp (schema 4).
			'cchub_sub_ends_at'       => array( 0, false ),
		);
	}

	/**
	 * Load the plugin's classes and register the hooks each one needs.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-api-client.php';
		require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-admin.php';
		require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-onboarding.php';
		require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-script-injector.php';
		require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-script-blocker.php';
		require_once CCHUB_PLUGIN_DIR . 'includes/class-cchub-cache-compat.php';

		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ) );

		if ( is_admin() ) {
			new CCHub_Admin();
			new CCHub_Onboarding();
		}

		if ( ! is_admin() && ! wp_doing_cron() && ! wp_doing_ajax() && ! defined( 'REST_REQUEST' ) ) {
			$injector = new CCHub_Script_Injector();
			$injector->register();

			if ( get_option( 'cchub_script_blocking', false ) ) {
				$blocker = new CCHub_Script_Blocker();
				$blocker->register();

				$cache_compat = new CCHub_Cache_Compat( $blocker );
				$cache_compat->register();
			}
		}
	}

	/**
	 * Migrate stored options forward when the schema version has moved on.
	 *
	 * Version 2 renamed every `cch_*` option to `cchub_*` and dropped "all"
	 * from the region vocabulary. Only installs that predate the wordpress.org
	 * release carry the old names, so this can be removed after two releases.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = (int) get_option( 'cchub_db_version', 0 );
		if ( $stored >= CCHUB_DB_VERSION ) {
			return;
		}

		if ( $stored < 2 ) {
			self::upgrade_to_2();
		}

		// Options introduced by later schema versions. Seeding by absence keeps
		// each bump from needing its own near-identical migration step.
		self::seed_missing_options();

		update_option( 'cchub_db_version', CCHUB_DB_VERSION, false );
	}

	/**
	 * Add any option this version knows about that is not yet stored.
	 *
	 * @return void
	 */
	private static function seed_missing_options() {
		foreach ( self::options() as $key => $spec ) {
			if ( get_option( $key, null ) === null ) {
				add_option( $key, $spec[0], '', $spec[1] );
			}
		}
	}

	/**
	 * Copy legacy `cch_*` options onto their `cchub_*` names and normalize the
	 * region, which no longer accepts "all".
	 *
	 * @return void
	 */
	private static function upgrade_to_2() {
		foreach ( self::options() as $new_key => $spec ) {
			$legacy_key = 'cch_' . substr( $new_key, strlen( 'cchub_' ) );
			$legacy     = get_option( $legacy_key, null );

			if ( null !== $legacy ) {
				update_option( $new_key, $legacy, $spec[1] );
				delete_option( $legacy_key );
			}
		}

		if ( 'all' === get_option( 'cchub_popup_region' ) ) {
			update_option( 'cchub_popup_region', 'global', false );
		}

		foreach ( self::legacy_transients() as $transient ) {
			delete_transient( $transient );
		}
	}

	/**
	 * Transients written by the pre-wordpress.org builds, including the one the
	 * removed self-hosted update checker used.
	 *
	 * @return string[]
	 */
	private static function legacy_transients() {
		return array(
			'cch_api_validation',
			'cch_settings_cache',
			'cch_subscription_cache',
			'cch_update_check',
		);
	}

	/**
	 * Activation hook: migrate, seed defaults, and queue the setup redirect.
	 *
	 * @return void
	 */
	public static function activate() {
		// Runs before the defaults are seeded: reactivating after an upgrade
		// fires this hook but not `plugins_loaded`-time migration, and seeding
		// first would leave the legacy options orphaned under their old names.
		// On a fresh install the migration finds nothing and just stamps the
		// schema version.
		self::maybe_upgrade();
		self::seed_missing_options();

		// Consumed once by CCHub_Onboarding to send a first-time activator to
		// the setup screen. A transient, not an option, so a missed redirect
		// expires on its own instead of lying in wait.
		if ( ! get_option( 'cchub_setup_complete', false ) ) {
			set_transient( 'cchub_activation_redirect', 1, 30 );
		}
	}

	/**
	 * Deactivation hook: drop cached API responses.
	 *
	 * @return void
	 */
	public static function deactivate() {
		delete_transient( 'cchub_api_validation' );
		delete_transient( 'cchub_settings_cache' );
		delete_transient( 'cchub_subscription_cache' );
	}
}
