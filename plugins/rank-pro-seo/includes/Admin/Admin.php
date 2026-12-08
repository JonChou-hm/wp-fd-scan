<?php
/**
 * Admin coordinator.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers admin UI.
 */
final class Admin {
	/**
	 * Hook admin services.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_init', array( $this, 'save_settings' ) );
		add_action( 'add_meta_boxes', array( Meta_Box::class, 'register' ) );
		add_action( 'save_post', array( Meta_Box::class, 'save' ), 10, 2 );
		add_action( 'save_post', array( Slug_Redirects::class, 'maybe_offer_redirect' ), 20, 3 );
		add_action( 'admin_init', array( Bulk_Editor::class, 'handle_save' ) );
		add_action( 'admin_init', array( Import_Export::class, 'handle_actions' ) );
		add_action( 'admin_init', array( IndexNow::class, 'handle_actions' ) );
		add_action( 'admin_init', array( Audit::class, 'handle_actions' ) );
		add_action( 'admin_init', array( Image_SEO::class, 'handle_save' ) );
		add_action( 'admin_notices', array( Notices::class, 'conflict_notice' ) );
		add_filter( 'manage_posts_columns', array( Columns::class, 'columns' ) );
		add_filter( 'manage_pages_columns', array( Columns::class, 'columns' ) );
		add_action( 'manage_posts_custom_column', array( Columns::class, 'render' ), 10, 2 );
		add_action( 'manage_pages_custom_column', array( Columns::class, 'render' ), 10, 2 );
		add_filter( 'plugin_action_links_' . RANK_PRO_SEO_BASENAME, array( $this, 'settings_link' ) );
	}

	/**
	 * Register menu.
	 *
	 * @return void
	 */
	public function menu(): void {
		add_menu_page( 'Rank Pro SEO', 'Rank Pro SEO', 'manage_options', 'rank-pro-seo', array( Screens::class, 'dashboard' ), 'dashicons-chart-area', 58 );
		add_submenu_page( 'rank-pro-seo', __( 'Dashboard', 'rank-pro-seo' ), __( 'Dashboard', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo', array( Screens::class, 'dashboard' ) );
		add_submenu_page( 'rank-pro-seo', __( 'SEO Audit', 'rank-pro-seo' ), __( 'SEO Audit', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-issues', array( Screens::class, 'issues' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Titles & Meta', 'rank-pro-seo' ), __( 'Titles & Meta', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-meta', array( Screens::class, 'settings' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Schema & Rich Snippets', 'rank-pro-seo' ), __( 'Schema', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-schema', array( Screens::class, 'schema' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Social SEO', 'rank-pro-seo' ), __( 'Social', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-social', array( Screens::class, 'social' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Local SEO', 'rank-pro-seo' ), __( 'Local SEO', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-local-seo', array( Screens::class, 'local_seo' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Webmaster Verification', 'rank-pro-seo' ), __( 'Webmaster', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-webmaster', array( Screens::class, 'webmaster' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Bulk SEO Editor', 'rank-pro-seo' ), __( 'Bulk SEO Editor', 'rank-pro-seo' ), 'edit_posts', 'rank-pro-seo-bulk-editor', array( Screens::class, 'bulk_editor' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Sitemap', 'rank-pro-seo' ), __( 'Sitemap', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-sitemap', array( Screens::class, 'sitemap' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Image SEO', 'rank-pro-seo' ), __( 'Image SEO', 'rank-pro-seo' ), 'edit_posts', 'rank-pro-seo-image-seo', array( Screens::class, 'image_seo' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Links & Orphans', 'rank-pro-seo' ), __( 'Links', 'rank-pro-seo' ), 'edit_posts', 'rank-pro-seo-links', array( Screens::class, 'links' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Redirects', 'rank-pro-seo' ), __( 'Redirects', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-redirects', array( Screens::class, 'redirects' ) );
		add_submenu_page( 'rank-pro-seo', __( '404 Monitor', 'rank-pro-seo' ), __( '404 Monitor', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-404', array( Screens::class, 'monitor_404' ) );
		add_submenu_page( 'rank-pro-seo', __( 'IndexNow & Instant Indexing', 'rank-pro-seo' ), __( 'IndexNow', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-indexnow', array( Screens::class, 'indexnow' ) );
		add_submenu_page( 'rank-pro-seo', __( 'WooCommerce SEO', 'rank-pro-seo' ), __( 'WooCommerce', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-woocommerce', array( Screens::class, 'woocommerce' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Import & Export', 'rank-pro-seo' ), __( 'Import & Export', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-import-export', array( Screens::class, 'import_export' ) );
		add_submenu_page( 'rank-pro-seo', __( 'RSS SEO', 'rank-pro-seo' ), __( 'RSS SEO', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-rss', array( Screens::class, 'rss' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Tools & File Editor', 'rank-pro-seo' ), __( 'Tools', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-tools', array( Screens::class, 'tools' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Rank Pro SEO Documentation', 'rank-pro-seo' ), __( 'Docs', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-docs', array( $this, 'docs_redirect' ) );
		add_submenu_page( 'rank-pro-seo', __( 'Setup Wizard', 'rank-pro-seo' ), __( 'Setup Wizard', 'rank-pro-seo' ), 'manage_options', 'rank-pro-seo-wizard', array( Screens::class, 'wizard' ) );
	}

	/**
	 * Redirect the admin Docs menu item to the public documentation.
	 *
	 * @return void
	 */
	public function docs_redirect(): void {
		wp_redirect( 'https://rankwppro.com/docs.html' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Load admin assets only on plugin screens and editors.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function assets( string $hook ): void {
		$is_rankwppro = false !== strpos( $hook, 'rank-pro-seo' );
		$is_editor    = in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_rankwppro && ! $is_editor ) {
			return;
		}

		wp_enqueue_style( 'rank-pro-seo-admin', RANK_PRO_SEO_URL . 'assets/css/admin.css', array(), RANK_PRO_SEO_VERSION );
		wp_enqueue_script( 'rank-pro-seo-admin', RANK_PRO_SEO_URL . 'assets/js/admin.js', array( 'jquery' ), RANK_PRO_SEO_VERSION, true );
		if ( $is_rankwppro || $is_editor ) {
			wp_enqueue_media();
		}
		wp_localize_script(
			'rank-pro-seo-admin',
			'rankProSEOAdmin',
			array(
				'i18n' => array(
					'excellent' => __( 'Excellent', 'rank-pro-seo' ),
					'good'      => __( 'Good', 'rank-pro-seo' ),
					'needs'     => __( 'Needs Improvement', 'rank-pro-seo' ),
					'poor'      => __( 'Poor', 'rank-pro-seo' ),
				),
			)
		);
	}

	/**
	 * Add settings link.
	 *
	 * @param array<int,string> $links Links.
	 * @return array<int,string>
	 */
	public function settings_link( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=rank-pro-seo' ) ) . '">' . esc_html__( 'Dashboard', 'rank-pro-seo' ) . '</a>' );
		$links[] = '<a href="' . esc_url( 'https://rankwppro.com/docs.html' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Docs', 'rank-pro-seo' ) . '</a>';
		return $links;
	}

	/**
	 * Save plugin settings.
	 *
	 * @return void
	 */
	public function save_settings(): void {
		if ( empty( $_POST['rank_pro_seo_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Rank Pro SEO.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_save_settings' );
		$action  = sanitize_key( wp_unslash( $_POST['rank_pro_seo_action'] ) );
		$options = get_option( 'rank_pro_seo_options', array() );

		if ( 'settings' === $action ) {
			$options['mode']                 = 'professional';
			$options['separator']            = sanitize_text_field( wp_unslash( $_POST['separator'] ?? '-' ) );
			$options['title_template']       = sanitize_text_field( wp_unslash( $_POST['title_template'] ?? '%title% %separator% %sitename%' ) );
			$options['description_template'] = sanitize_text_field( wp_unslash( $_POST['description_template'] ?? '%excerpt%' ) );
			$options['robots_custom_rules']  = sanitize_textarea_field( wp_unslash( $_POST['robots_custom_rules'] ?? '' ) );
			$options['delete_data_on_uninstall'] = empty( $_POST['delete_data_on_uninstall'] ) ? 0 : 1;
			$options['modules']              = array();
			foreach ( array_keys( \RankProSEO\Core\Plugin::default_options()['modules'] ) as $module ) {
				$options['modules'][ $module ] = empty( $_POST['modules'][ $module ] ) ? 0 : 1;
			}
		}

		if ( 'sitemap' === $action ) {
			$excluded_posts = preg_split( '/[\s,]+/', sanitize_text_field( wp_unslash( $_POST['sitemap_excluded_posts'] ?? '' ) ) );

			$options['sitemap_max_urls']       = max( 100, min( 50000, absint( $_POST['sitemap_max_urls'] ?? 1000 ) ) );
			$options['sitemap_post_types']     = array_map( 'sanitize_key', (array) ( $_POST['sitemap_post_types'] ?? array() ) );
			$options['sitemap_taxonomies']     = array_map( 'sanitize_key', (array) ( $_POST['sitemap_taxonomies'] ?? array() ) );
			$options['sitemap_include_images'] = empty( $_POST['sitemap_include_images'] ) ? 0 : 1;
			$options['sitemap_excluded_posts'] = array_values( array_filter( array_map( 'absint', (array) $excluded_posts ) ) );
			$options['sitemap_browser_style']  = empty( $_POST['sitemap_browser_style'] ) ? 0 : 1;
			flush_rewrite_rules();
		}

		if ( 'schema' === $action ) {
			$options['schema_default_type'] = sanitize_text_field( wp_unslash( $_POST['schema_default_type'] ?? 'Article' ) );
			$options['organization_type']   = sanitize_text_field( wp_unslash( $_POST['organization_type'] ?? 'Organization' ) );
			$options['organization_name']   = sanitize_text_field( wp_unslash( $_POST['organization_name'] ?? get_bloginfo( 'name' ) ) );
		}

		if ( 'social' === $action ) {
			$options['social_fallback_image'] = esc_url_raw( wp_unslash( $_POST['social_fallback_image'] ?? '' ) );
			$options['social_profiles']       = array(
				'facebook'  => esc_url_raw( wp_unslash( $_POST['social_facebook'] ?? '' ) ),
				'twitter'   => esc_url_raw( wp_unslash( $_POST['social_twitter'] ?? '' ) ),
				'linkedin'  => esc_url_raw( wp_unslash( $_POST['social_linkedin'] ?? '' ) ),
				'instagram' => esc_url_raw( wp_unslash( $_POST['social_instagram'] ?? '' ) ),
			);
		}

		if ( 'local_seo' === $action ) {
			$options['local_seo'] = array(
				'business_name' => sanitize_text_field( wp_unslash( $_POST['business_name'] ?? '' ) ),
				'business_type' => sanitize_text_field( wp_unslash( $_POST['business_type'] ?? 'LocalBusiness' ) ),
				'logo'          => esc_url_raw( wp_unslash( $_POST['local_logo'] ?? '' ) ),
				'address'       => sanitize_textarea_field( wp_unslash( $_POST['address'] ?? '' ) ),
				'phone'         => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ),
				'email'         => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
				'price_range'   => sanitize_text_field( wp_unslash( $_POST['price_range'] ?? '' ) ),
				'maps_url'      => esc_url_raw( wp_unslash( $_POST['maps_url'] ?? '' ) ),
				'opening_hours' => sanitize_textarea_field( wp_unslash( $_POST['opening_hours'] ?? '' ) ),
			);
		}

		if ( 'webmaster' === $action ) {
			$options['webmaster_verification'] = array(
				'google'    => sanitize_text_field( wp_unslash( $_POST['google'] ?? '' ) ),
				'bing'      => sanitize_text_field( wp_unslash( $_POST['bing'] ?? '' ) ),
				'pinterest' => sanitize_text_field( wp_unslash( $_POST['pinterest'] ?? '' ) ),
				'yandex'    => sanitize_text_field( wp_unslash( $_POST['yandex'] ?? '' ) ),
			);
		}

		if ( 'rss' === $action ) {
			$options['rss_before']    = wp_kses_post( wp_unslash( $_POST['rss_before'] ?? '' ) );
			$options['rss_after']     = wp_kses_post( wp_unslash( $_POST['rss_after'] ?? '' ) );
			$options['rss_canonical'] = empty( $_POST['rss_canonical'] ) ? 0 : 1;
		}

		if ( 'wizard' === $action ) {
			$options['site_type']          = sanitize_text_field( wp_unslash( $_POST['site_type'] ?? '' ) );
			$options['organization_type']  = sanitize_text_field( wp_unslash( $_POST['organization_type'] ?? 'Organization' ) );
			$options['organization_name']  = sanitize_text_field( wp_unslash( $_POST['organization_name'] ?? get_bloginfo( 'name' ) ) );
			$options['analytics_id']       = sanitize_text_field( wp_unslash( $_POST['analytics_id'] ?? '' ) );
			$options['webmaster_verification']['google'] = sanitize_text_field( wp_unslash( $_POST['google_verification'] ?? '' ) );
			delete_option( 'rank_pro_seo_needs_wizard' );
		}

		update_option( 'rank_pro_seo_options', $options, false );
		wp_safe_redirect( add_query_arg( 'rank_pro_seo_saved', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo' ) ) );
		exit;
	}
}


