<?php
/**
 * Bootstrap.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's parts together.
 */
class AEFF_Plugin {

	/**
	 * Tag output.
	 *
	 * @var AEFF_Tag|null
	 */
	private static $tag = null;

	/**
	 * WooCommerce events.
	 *
	 * @var AEFF_WooCommerce|null
	 */
	private static $woocommerce = null;

	/**
	 * Start, on plugins_loaded (so WooCommerce, if active, is loaded).
	 */
	public static function init() {
		AEFF_Claims::hook();
		add_action( 'update_option_' . AEFF_Settings::OPTION, AEFF_Guard::wrap( array( 'AEFF_Settings', 'purge_page_caches' ), 'purge_page_caches' ) );
		add_action( 'add_option_' . AEFF_Settings::OPTION, AEFF_Guard::wrap( array( 'AEFF_Settings', 'purge_page_caches' ), 'purge_page_caches' ) );

		// Leads: the table on this site (after a plugin update the activation
		// hook does not run), the retention cleanup on the daily cron, the
		// REST API, and capture only once the owner turned it on.
		AEFF_Guard::attempt( array( 'AEFF_Leads', 'maybe_upgrade' ), 'leads_upgrade' );
		// Since 1.3.3 Ad-Efficiency connects with a site key, not an
		// application password: the ones earlier versions made are deleted.
		AEFF_Guard::attempt( array( 'AEFF_Credential', 'maybe_revoke_legacy' ), 'revoke_legacy_passwords' );
		// Since 1.4.1 the site key runs as a restricted service user, never as
		// the administrator who approved: sites connected before get theirs.
		AEFF_Guard::attempt( array( 'AEFF_Service', 'maybe_upgrade' ), 'service_upgrade' );
		add_action( AEFF_Claims::CRON_HOOK, AEFF_Guard::wrap( array( 'AEFF_Leads', 'cleanup' ), 'leads_cleanup' ) );
		add_action( AEFF_Claims::CRON_HOOK, AEFF_Guard::wrap( array( 'AEFF_REST', 'cleanup' ), 'rest_cleanup' ) );
		add_filter( 'wpmu_drop_tables', AEFF_Guard::wrap( array( __CLASS__, 'drop_tables' ), 'drop_tables' ), 10, 2 );
		AEFF_Privacy::hook();
		( new AEFF_REST() )->hook();
		AEFF_Page_Tests::hook();
		add_action( 'deleted_post', AEFF_Guard::wrap( array( 'AEFF_Content', 'forget' ), 'content_forget' ) );
		add_action( 'deleted_post', AEFF_Guard::wrap( array( 'AEFF_Pages', 'forget' ), 'pages_forget' ) );
		// The blocks always render, so pages already made keep working when
		// Pages is turned off.
		add_action( 'init', AEFF_Guard::wrap( array( 'AEFF_Blocks', 'register' ), 'blocks_register' ) );
		if ( AEFF_Settings::get( 'lead_capture' ) ) {
			( new AEFF_Lead_Capture() )->hook();
		}

		self::$tag = new AEFF_Tag();
		add_action( 'template_redirect', AEFF_Guard::wrap( array( self::$tag, 'maybe_hook' ), 'maybe_hook' ), 20 );

		if ( is_admin() ) {
			( new AEFF_Admin() )->hook();
			require_once AEFF_DIR . 'includes/class-aeff-leads-table.php';
			require_once AEFF_DIR . 'includes/class-aeff-leads-admin.php';
			( new AEFF_Leads_Admin() )->hook();
		}

		if ( class_exists( 'WooCommerce' ) && AEFF_Settings::get( 'wc_events' ) ) {
			require_once AEFF_DIR . 'includes/class-aeff-items.php';
			require_once AEFF_DIR . 'includes/class-aeff-woocommerce.php';
			self::$woocommerce = new AEFF_WooCommerce();
			self::$woocommerce->hook();
		}
	}

	/**
	 * Activation: default settings, the leads table and capability, and the
	 * daily cleanup, which a network-wide activation sets up on every site.
	 *
	 * @param bool $network_wide Whether the plugin is activated for the whole network.
	 */
	public static function activate( $network_wide = false ) {
		AEFF_Settings::activate();
		AEFF_Claims::on_each_site( array( 'AEFF_Claims', 'schedule' ), (bool) $network_wide );
		AEFF_Claims::on_each_site( array( 'AEFF_Leads', 'install' ), (bool) $network_wide );
	}

	/**
	 * Deactivation: the service user's role goes, on every site, so it keeps
	 * no capability while the plugin is off (the key is deleted too, see
	 * AEFF_Credential::on_deactivate).
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for the whole network.
	 */
	public static function deactivate_service( $network_wide = false ) {
		AEFF_Claims::on_each_site( array( 'AEFF_Service', 'remove_role' ), (bool) $network_wide );
	}

	/**
	 * A site of a network is deleted: its lead tables go with it.
	 *
	 * @param mixed $tables  Names of the tables WordPress drops.
	 * @param mixed $site_id Site id.
	 * @return mixed
	 */
	public static function drop_tables( $tables, $site_id = 0 ) {
		global $wpdb;
		if ( is_array( $tables ) && (int) $site_id > 0 ) {
			$prefix   = $wpdb->get_blog_prefix( (int) $site_id );
			$tables[] = $prefix . AEFF_Leads::TABLE;
			$tables[] = $prefix . AEFF_Leads::CHANGES_TABLE;
			$tables[] = $prefix . AEFF_Page_Tests::TABLE;
		}
		return $tables;
	}

	/**
	 * Declare compatibility with WooCommerce's order tables (HPOS) and the
	 * cart and checkout blocks.
	 */
	public static function declare_wc_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AEFF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AEFF_FILE, true );
		}
	}
}
