<?php
/**
 * Plugin bootstrap.
 *
 * Follows the StudioMeta prototype's shape (load_dependencies / define_*_hooks)
 * rather than the shipped voice plugin's single 4,000-line class. That class
 * works, but it is the thing everyone who has touched it wants to split, and
 * starting a second product by recreating it would be a deliberate choice to
 * repeat the mistake.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Plugin {

	/** @var SMSEO_Plugin|null */
	private static $instance = null;

	/** @var SMSEO_Admin */
	public $admin;

	/** @var SMSEO_License */
	public $license;

	/** @var SMSEO_Api_Client */
	public $api;

	/** @var SMSEO_Apply */
	public $apply;

	/** @var SMSEO_Gate */
	public $gate;

	/** @var SMSEO_I18n */
	public $i18n;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->api     = new SMSEO_Api_Client();
		$this->license = new SMSEO_License( $this->api );
		$this->apply   = new SMSEO_Apply( $this->api );
		$this->gate    = new SMSEO_Gate( $this->api );
		$this->i18n    = new SMSEO_I18n();
		$this->admin   = new SMSEO_Admin( $this );

		$this->define_core_hooks();
		$this->define_admin_hooks();
		$this->define_public_hooks();
		$this->define_rest_hooks();
	}

	private function define_core_hooks() {
		/*
		 * Loaded explicitly on init, although WordPress.org installs get
		 * language packs on their own: the Persian and Québec French files in
		 * /languages are what those customers read until translate.wordpress.org
		 * has packs for them.
		 */
		add_action(
			'init',
			static function () {
				load_plugin_textdomain( 'studiometa-seo-audit-fix', false, dirname( SMSEO_BASENAME ) . '/languages' );
			}
		);

		// Runs on every admin load but returns immediately unless the stored
		// schema version is behind, so the cost is one option read.
		add_action( 'admin_init', array( 'SMSEO_DB', 'maybe_upgrade' ) );
		SMSEO_IndexNow::init();
		// Early, so a coming-soon or maintenance page does not answer instead.
		add_action( 'init', array( 'SMSEO_License', 'serve_site_proof' ), 0 );
		SMSEO_Report::init();
		SMSEO_Lifecycle::init();

		SMSEO_Cron::register();
		SMSEO_Schema::register();
		SMSEO_Head::register();
		SMSEO_Gate::register_publish_guard();
	}

	private function define_admin_hooks() {
		if ( ! is_admin() ) {
			return;
		}
		$this->admin->register();
		SMSEO_Notices::register();
	}

	private function define_public_hooks() {
		// The front end of a site must never pay for this plugin. Everything
		// it does happens in wp-admin, on cron, or in the block editor.
		SMSEO_Schema::register_public();
		SMSEO_Head::register_public();
		SMSEO_Display::register_public();
		// Only acts on a post the owner set to noindex here, on a site with no SEO plugin.
		add_filter( 'wp_robots', array( 'SMSEO_Content_Source', 'filter_wp_robots' ) );
		add_filter( 'get_canonical_url', array( 'SMSEO_Content_Source', 'filter_canonical' ), 10, 2 );
		SMSEO_I18n::register_public();
		foreach ( array( 'wpseo_canonical', 'wpseo_opengraph_url', 'rank_math/frontend/canonical' ) as $hook ) {
			add_filter( $hook, array( 'SMSEO_Content_Source', 'force_https' ), 99 );
		}
		add_filter( 'wpseo_schema_graph', array( 'SMSEO_Content_Source', 'force_https_graph' ), 99 );
		add_filter( 'wp_content_img_tag', array( 'SMSEO_Alt', 'fill_missing_alt' ), 10, 3 );
	}

	private function define_rest_hooks() {
		SMSEO_Rest::register();
		SMSEO_Improve::register();
		SMSEO_Tasks::register();
	}

	/**
	 * Activation.
	 *
	 * Creates tables and writes defaults. Deliberately makes NO network call:
	 * wordpress.org review requires external requests to be user-initiated,
	 * and an activation that blocks on a remote host is also how a plugin gets
	 * blamed for a slow site.
	 */
	public static function activate() {
		SMSEO_DB::install();

		$defaults = array(
			'smseo_schema_version'    => SMSEO_DB::SCHEMA_VERSION,
			'smseo_gate_enabled'      => 1,
			'smseo_gate_block_publish' => 0,
			'smseo_schedule'          => 'weekly',
			'smseo_llms_txt_enabled'  => 0,
			'smseo_installed_at'      => time(),
		);
		foreach ( $defaults as $key => $value ) {
			add_option( $key, $value );
		}

		SMSEO_Cron::schedule();
	}

	/**
	 * Deactivation.
	 *
	 * Clears schedules and transients only. Credentials and the applied-change
	 * ledger survive, because deactivating a plugin to test a theme conflict
	 * must not cost the customer their license or their rollback history.
	 */
	public static function deactivate() {
		SMSEO_Cron::unschedule();
		SMSEO_License::clear_caches();
	}
}
