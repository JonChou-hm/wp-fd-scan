<?php
/**
 * Bootstrap.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class AriSEO_Plugin {

	/**
	 * Instance.
	 *
	 * @var AriSEO_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return AriSEO_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( 'AriSEO_Meta', 'register' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'user_contactmethods', array( __CLASS__, 'user_contactmethods' ) );
		add_filter( 'post_link_category', array( __CLASS__, 'post_link_category' ), 10, 3 );

		// Cached settings belong to one site of a network.
		add_action( 'switch_blog', array( 'AriSEO_Options', 'flush' ) );
		add_action( 'switch_blog', array( 'AriSEO_Context', 'reset' ) );
		add_action( 'switch_blog', array( 'AriSEO_Compat', 'reset' ) );

		// Other plugins load after AriSEO, so conflict checks wait for plugins_loaded.
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 20 );
	}

	/**
	 * Start the modules.
	 */
	public static function boot() {
		AriSEO_Roles::init();
		AriSEO_Multilingual::init();
		AriSEO_Sitemap::init();
		AriSEO_Robots::init();
		AriSEO_IndexNow::init();
		AriSEO_Breadcrumbs::init();
		AriSEO_Blocks::init();
		AriSEO_WooCommerce::init();
		AriSEO_Permalinks::init();
		AriSEO_Legacy::init();
		AriSEO_Abilities::init();
		AriSEO_Headless::init();
		AriSEO_Audit::init();
		AriSEO_Import::init();
		// Redirects run even while another SEO plugin is active: a redirect is not a duplicate tag.
		AriSEO_Redirects::init();

		if ( is_admin() ) {
			AriSEO_Redirects_Admin::init();
			AriSEO_Media::init();
			AriSEO_Bulk::init();
			AriSEO_Admin::init();
			AriSEO_Editor::init();
			AriSEO_Terms::init();
			AriSEO_Columns::init();
		}

		// Front-end tags wait until we know no other SEO plugin is active.
		add_action( 'wp', array( __CLASS__, 'front_end' ), 0 );
	}

	/**
	 * Hook the head output when it is safe to.
	 */
	public static function front_end() {
		if ( is_admin() || ! AriSEO_Compat::output_enabled() ) {
			return;
		}
		AriSEO_Head::init();
		AriSEO_Images::init();
		AriSEO_Protect::init();
	}

	/**
	 * Activation: flush rewrite rules on the next request (after our rules are registered).
	 */
	public static function activate() {
		update_option( 'ariseo_flush_rules', 1, false );
		if ( false === get_option( AriSEO_Options::OPTION, false ) ) {
			add_option( AriSEO_Options::OPTION, array( 'installed' => ARISEO_VERSION ), '', true );
		}
	}

	/**
	 * Deactivation: remove our rewrite rules and scheduled events.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( AriSEO_IndexNow::EVENT );
		wp_clear_scheduled_hook( AriSEO_Redirects::PRUNE_EVENT );
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Flush rules once after activation or when sitemap settings change.
	 */
	public static function maybe_flush() {
		$signature = self::rules_signature();
		if ( get_option( 'ariseo_flush_rules' ) || get_option( 'ariseo_rules_sig' ) !== $signature ) {
			delete_option( 'ariseo_flush_rules' );
			update_option( 'ariseo_rules_sig', $signature, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * What AriSEO's rewrite rules depend on. When this changes (a setting, another SEO plugin
	 * switched on or off, a network-activated subsite seen for the first time) the rules are
	 * rebuilt on the next request.
	 *
	 * @return string
	 */
	public static function rules_signature() {
		return md5(
			(string) wp_json_encode(
				array(
					ARISEO_VERSION,
					AriSEO_Sitemap::enabled(),
					(bool) AriSEO_Options::get( 'llms_enabled' ) && AriSEO_Compat::output_enabled(),
					AriSEO_Permalinks::strip_category_base(),
					(string) get_option( 'permalink_structure' ),
				)
			)
		);
	}

	/**
	 * Social profile fields on user profiles (used for Person schema and twitter:creator).
	 *
	 * @return array
	 */
	public static function contact_methods() {
		return array(
			'facebook'  => __( 'Facebook profile URL', 'ariseo' ),
			'instagram' => __( 'Instagram profile URL', 'ariseo' ),
			'linkedin'  => __( 'LinkedIn profile URL', 'ariseo' ),
			'twitter'   => __( 'X (Twitter) username', 'ariseo' ),
			'youtube'   => __( 'YouTube channel URL', 'ariseo' ),
			'mastodon'  => __( 'Mastodon profile URL', 'ariseo' ),
			'wikipedia' => __( 'Wikipedia page URL', 'ariseo' ),
		);
	}

	/**
	 * Add the profile fields, keeping any that other plugins added.
	 *
	 * @param array $methods Methods.
	 * @return array
	 */
	public static function user_contactmethods( $methods ) {
		foreach ( self::contact_methods() as $key => $label ) {
			if ( ! isset( $methods[ $key ] ) ) {
				$methods[ $key ] = $label;
			}
		}
		return $methods;
	}

	/**
	 * Use the primary category in permalinks that contain %category%.
	 *
	 * @param WP_Term $cat  Chosen category.
	 * @param array   $cats All categories.
	 * @param WP_Post $post Post.
	 * @return WP_Term
	 */
	public static function post_link_category( $cat, $cats, $post ) {
		if ( ! AriSEO_Options::get( 'primary_term' ) || ! $post instanceof WP_Post ) {
			return $cat;
		}
		$primary = (int) AriSEO_Meta::post( $post->ID, 'primary_term' );
		if ( $primary ) {
			foreach ( $cats as $c ) {
				if ( (int) $c->term_id === $primary ) {
					return $c;
				}
			}
		}
		return $cat;
	}
}
