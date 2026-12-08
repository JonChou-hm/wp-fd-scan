<?php
/**
 * Main plugin container.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Core;

use RankProSEO\Admin\Admin;
use RankProSEO\Admin\REST_API;
use RankProSEO\Database\Installer;
use RankProSEO\Frontend\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstraps Rank Pro SEO.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Activation callback.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Installer::install();

		if ( false === get_option( 'rank_pro_seo_options', false ) ) {
			add_option( 'rank_pro_seo_options', self::default_options(), '', false );
			add_option( 'rank_pro_seo_needs_wizard', 1, '', false );
		}

		self::register_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Start plugin services.
	 *
	 * @return void
	 */
	public function run(): void {
		self::normalize_options();

		if ( get_option( 'rank_pro_seo_db_version' ) !== RANK_PRO_SEO_VERSION ) {
			Installer::install();
			update_option( 'rank_pro_seo_needs_rewrite_flush', 1, false );
		}

		add_action( 'init', array( $this, 'register_rewrites' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		REST_API::hooks();

		if ( is_admin() ) {
			( new Admin() )->hooks();
		}

		( new Frontend() )->hooks();
	}

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_options(): array {
		$modules = array_fill_keys(
			array(
				'dashboard',
				'analysis',
				'keywords',
				'meta',
				'sitemap',
				'schema',
				'social',
				'links',
				'redirects',
				'monitor-404',
				'local-seo',
				'woocommerce',
				'analytics',
				'indexing',
				'breadcrumbs',
				'robots',
				'audit',
				'code-manager',
				'image-seo',
				'ai-assistant',
			),
			1
		);

		return array(
			'mode'                    => 'professional',
			'separator'               => '-',
			'modules'                 => $modules,
			'title_template'          => '%title% %separator% %sitename%',
			'description_template'    => '%excerpt%',
			'sitemap_max_urls'        => 1000,
			'sitemap_post_types'      => array( 'post', 'page' ),
			'sitemap_taxonomies'      => array( 'category', 'post_tag' ),
			'sitemap_include_images'  => 1,
			'sitemap_excluded_posts'  => array(),
			'sitemap_browser_style'   => 1,
			'default_robots'          => array( 'index', 'follow' ),
			'organization_type'       => 'Organization',
			'organization_name'       => get_bloginfo( 'name' ),
			'social_profiles'         => array(),
			'social_fallback_image'   => '',
			'schema_default_type'     => 'Article',
			'webmaster_verification'  => array(),
			'local_seo'               => array(),
			'rss_before'              => '',
			'rss_after'               => 'Originally published on %source_link%.',
			'rss_canonical'           => 1,
			'robots_custom_rules'     => '',
			'delete_data_on_uninstall'=> 0,
			'debug_log'               => 0,
			'indexnow_key'            => wp_generate_password( 32, false, false ),
			'indexnow_auto_submit'    => 0,
			'header_code'             => '',
			'body_code'               => '',
			'footer_code'             => '',
			'image_seo_auto_alt'      => 1,
			'image_seo_alt_template'  => '%title% - %sitename%',
			'image_seo_auto_title'    => 1,
			'image_seo_title_template'=> '%title%',
		);
	}

	/**
	 * Merge new defaults into existing settings without overwriting user choices.
	 *
	 * @return void
	 */
	private static function normalize_options(): void {
		$options = get_option( 'rank_pro_seo_options', false );
		if ( ! is_array( $options ) ) {
			return;
		}

		$merged = array_replace_recursive( self::default_options(), $options );
		if ( $merged !== $options ) {
			update_option( 'rank_pro_seo_options', $merged, false );
		}
	}

	/**
	 * Register rewrite endpoints.
	 *
	 * @return void
	 */
	public function register_rewrites(): void {
		self::register_rewrite_rules();
		if ( get_option( 'rank_pro_seo_needs_rewrite_flush' ) ) {
			flush_rewrite_rules();
			delete_option( 'rank_pro_seo_needs_rewrite_flush' );
		}
	}

	/**
	 * Register rewrite rules.
	 *
	 * @return void
	 */
	public static function register_rewrite_rules(): void {
		$indexnow_key = (string) rank_pro_seo_get_option( 'indexnow_key', '' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?rank_pro_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?rank_pro_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^rank-pro-seo-sitemap\.xml$', 'index.php?rank_pro_seo_sitemap=index', 'top' );
		add_rewrite_rule( '^rank-pro-seo-sitemap-([a-z0-9_-]+)-([0-9]+)\.xml$', 'index.php?rank_pro_seo_sitemap=$matches[1]&rank_pro_seo_sitemap_page=$matches[2]', 'top' );
		add_rewrite_rule( '^sitemap-([a-z0-9_-]+)-([0-9]+)\.xml$', 'index.php?rank_pro_seo_sitemap=$matches[1]&rank_pro_seo_sitemap_page=$matches[2]', 'top' );
		add_rewrite_rule( '^rank-pro-seo-sitemap\.xsl$', 'index.php?rank_pro_seo_sitemap_xsl=1', 'top' );
		add_rewrite_rule( '^llms\.txt$', 'index.php?rank_pro_seo_llms=1', 'top' );
		if ( $indexnow_key ) {
			add_rewrite_rule( '^' . $indexnow_key . '\.txt$', 'index.php?rank_pro_seo_indexnow_key=1', 'top' );
		}
	}

	/**
	 * Add query vars.
	 *
	 * @param array<int,string> $vars Query vars.
	 * @return array<int,string>
	 */
	public function query_vars( array $vars ): array {
		$vars[] = 'rank_pro_seo_sitemap';
		$vars[] = 'rank_pro_seo_sitemap_page';
		$vars[] = 'rank_pro_seo_sitemap_xsl';
		$vars[] = 'rank_pro_seo_llms';
		$vars[] = 'rank_pro_seo_indexnow_key';
		return $vars;
	}
}
