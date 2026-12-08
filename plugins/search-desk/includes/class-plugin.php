<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Plugin {

	const LIVE        = 'search_desk_live';
	const WELCOME     = 'search_desk_welcome';
	const TEXT_MODE   = 'search_desk_text_mode';
	const INACTIVE_AT = 'search_desk_inactive_since';

	private static $instance = null;

	private $index;

	private $searcher;

	private $manager;

	private $results = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->index    = new Option_Index();
		$this->searcher = new Searcher( $this->index );
		$this->manager  = new Index_Manager( $this->index );
	}

	public static function boot() {
		add_action( 'plugins_loaded', array( __CLASS__, 'loaded' ), 20 );
	}

	public static function loaded() {
		if ( ! function_exists( 'WC' ) ) {
			if ( is_admin() ) {
				add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce' ) );
			}
			return;
		}
		self::text_mode();
		$plugin = self::instance();
		$plugin->hooks();

		do_action( 'search_desk_loaded', $plugin );
	}

	private function hooks() {
		$this->manager->init();
		add_action( 'search_desk_index_built', array( __CLASS__, 'go_live' ), 5 );
		add_action( 'search_desk_index_too_large', array( __CLASS__, 'go_live' ), 5 );
		add_action( 'init', array( Forms::class, 'register_block' ) );
		add_action( 'switch_blog', array( $this, 'reset' ) );
		( new Suggest_Endpoint( $this->searcher ) )->init();

		if ( self::storefront_on() ) {
			$this->start_storefront();
		}
		Forms::init();

		if ( is_admin() ) {
			Admin::init();
			Feedback::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'search-desk', Cli::class );
		}
	}

	public function start_storefront() {
		if ( null !== $this->results ) {
			return;
		}
		$this->results = new Results_Query( $this->searcher );
		$this->results->init();
		if ( Settings::get( 'suggestions' ) ) {
			Assets::init();
		}
	}

	public function results() {
		return $this->results;
	}

	public function settings() {
		return new Settings();
	}

	public function searcher() {
		return $this->searcher;
	}

	public function index() {
		return $this->index;
	}

	public function languages() {
		return new Languages();
	}

	public function manager() {
		return $this->manager;
	}

	public static function is_passive() {
		return (bool) apply_filters( 'search_desk_passive', false );
	}

	public static function storefront_on() {
		return (bool) Settings::get( 'enabled' ) && (bool) get_option( self::LIVE, false ) && ! self::is_passive();
	}

	public static function go_live() {
		if ( ! get_option( self::LIVE, false ) ) {
			update_option( self::LIVE, time(), true );
			update_option( self::WELCOME, 1, false );
		}
	}

	public function reset() {
		Settings::reset();
		Synonyms::reset();
		Languages::reset();
		Fields::reset();
		$this->searcher->reset();
		$this->index->reset();
	}

	public static function text_mode() {
		$mode = get_option( self::TEXT_MODE, '' );
		$intl = class_exists( '\Normalizer' );
		if ( ( 'i' !== $mode && 't' !== $mode ) || ( 'i' === $mode && ! $intl ) ) {
			$mode = $intl ? 'i' : 't';
			update_option( self::TEXT_MODE, $mode, true );
		}
		Text::use_intl( 'i' === $mode );
		return $mode;
	}

	public static function activate() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		self::text_mode();
		if ( ! get_option( self::LIVE, false ) ) {
			update_option( Admin::ACTIVATED, 1, false );
		}
		$index = self::instance()->index();
		$since = (int) get_option( self::INACTIVE_AT, 0 );
		delete_option( self::INACTIVE_AT );
		if ( $index->has_work() ) {
			Index_Manager::schedule_build();
			return;
		}
		if ( ! $index->check_signature() ) {
			$built = 0;
			foreach ( $index->state()['langs'] as $info ) {
				$built = max( $built, isset( $info['built_at'] ) ? (int) $info['built_at'] : 0 );
			}
			self::instance()->manager()->catch_up( $since > 0 ? $since : $built );
		}
	}

	public static function deactivate() {
		Index_Manager::unschedule();
		delete_option( Option_Index::LOCK );
		update_option( self::INACTIVE_AT, time(), false );
	}

	public static function missing_woocommerce() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Search Desk needs WooCommerce. Product search stays as it is until WooCommerce is active.', 'search-desk' ) . '</p></div>';
	}
}
