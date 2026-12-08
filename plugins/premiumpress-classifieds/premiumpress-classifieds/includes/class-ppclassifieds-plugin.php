<?php
/**
 * Bootstrap. Decides once the theme has loaded whether to run or stand aside.
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

final class PPClassifieds_Plugin {

	/** Bump to force a one-time rewrite flush after the rules change. */
	const FLUSH_VERSION = '1';
	const FLUSH_OPT     = 'ppclassifieds_rewrite_version';

	/** @var PPClassifieds_Plugin|null */
	private static $instance = null;

	/** @var bool True once this plugin has taken charge of the site's listings. */
	private static $running = false;

	public static function running(): bool {
		return self::$running;
	}

	public static function instance(): PPClassifieds_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'after_setup_theme', array( $this, 'boot' ), 1 );
	}

	public function boot(): void {
		if ( PPClassifieds_Compat::theme_active() ) {
			PPClassifieds_Compat::register_paused_notice();
			// The theme now runs the site: give it this site's custom field list, once.
			add_action( 'admin_init', array( 'PPClassifieds_Fields', 'hand_to_theme' ) );
			return;
		}
		// Only one PremiumPress listings plugin can run at a time: they share the same
		// listings, so the first one loaded stays in charge and the others stand aside.
		if ( PPClassifieds_Compat::sibling_active() ) {
			PPClassifieds_Compat::register_sibling_notice();
			return;
		}
		self::$running = true;

		( new PPClassifieds_Post_Types() )->register();
		( new PPClassifieds_Meta() )->register();
		( new PPClassifieds_Settings() )->register();
		if ( is_admin() ) {
			( new PPClassifieds_Admin_UI() )->register();
			( new PPClassifieds_Admin_Listings() )->register();
			( new PPClassifieds_Fields() )->register();
			( new PPClassifieds_Admin_Editor() )->register();
			( new PPClassifieds_Admin_Reviews() )->register();
		}
		( new PPClassifieds_Frontend() )->register();
		( new PPClassifieds_Design() )->register();
		( new PPClassifieds_Listings_Grid() )->register();
		( new PPClassifieds_Geo() )->register();
		( new PPClassifieds_Map() )->register();
		( new PPClassifieds_Search() )->register();
		( new PPClassifieds_Emails() )->register();
		( new PPClassifieds_Lifecycle() )->register();
		( new PPClassifieds_Submit() )->register();
		( new PPClassifieds_Engage() )->register();
		( new PPClassifieds_Wizard() )->register();
		( new PPClassifieds_Porting() )->register();
		( new PPClassifieds_Switch() )->register();
		// This plugin's own features (e.g. ad types, job applications).
		foreach ( self::modules() as $module ) {
			( new $module() )->register();
		}

		add_action( 'init', array( $this, 'maybe_flush' ), 999 );
		// Sites that had the plugin before profiles existed record theirs too.
		add_action( 'admin_init', array( 'PPClassifieds_Profiles', 'remember_single' ) );
		// Coming back from a PremiumPress theme: our rules need rebuilding.
		add_action( 'after_switch_theme', array( __CLASS__, 'request_flush' ) );
	}

	/** @return array<int, string> This plugin's own feature classes, set in the main plugin file. */
	public static function modules(): array {
		return array_values( array_filter( (array) PPCLASSIFIEDS_MODULES, 'class_exists' ) );
	}

	public function maybe_flush(): void {
		if ( get_option( self::FLUSH_OPT ) === self::FLUSH_VERSION ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::FLUSH_OPT, self::FLUSH_VERSION );
	}

	public static function request_flush(): void {
		delete_option( self::FLUSH_OPT );
	}

	public static function activate(): void {
		self::request_flush();
		// Only when this plugin will be in charge: no PremiumPress theme and no other
		// PremiumPress listings plugin already running.
		if ( ! PPClassifieds_Compat::theme_active() && ! PPClassifieds_Compat::sibling_active() ) {
			foreach ( self::modules() as $module ) {
				if ( method_exists( $module, 'activate' ) ) {
					$module::activate();
				}
			}
			PPClassifieds_Profiles::remember_single();
			PPClassifieds_Pages::ensure();
			PPClassifieds_Lifecycle::schedule();
			set_transient( PPClassifieds_Settings::REDIRECT_T, 1, MINUTE_IN_SECONDS );
		}
	}

	public static function deactivate(): void {
		// Listings stay in the database (a PremiumPress theme can use them); only our
		// URLs go, so drop the rules that pointed at them.
		delete_option( self::FLUSH_OPT );
		flush_rewrite_rules( false );
		PPClassifieds_Lifecycle::unschedule();
	}
}
