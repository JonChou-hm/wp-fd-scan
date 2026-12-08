<?php
/**
 * The 2.0 settings app page (docs/redevelopment/PLAN.md Phase 3; appendix B §4–§5).
 *
 * Mounts the React app, preloads `GET smart-swatches/v1/settings`, `/attributes` and
 * `/attributes/custom` so the first render needs no request, and passes the links the shell needs.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Assets;
use ShapedPlugin\SmartSwatches\Core\Capabilities;
use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Frontend\Render\SwatchRenderer;
use ShapedPlugin\SmartSwatches\Rest\AttributesController;
use ShapedPlugin\SmartSwatches\Rest\SettingsController;
use ShapedPlugin\SmartSwatches\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page.
 */
final class SettingsPage {

	/**
	 * Script entry.
	 */
	const ENTRY = 'admin/settings';

	/**
	 * Handle prefix of the storefront stylesheets loaded for the live preview.
	 */
	const PREVIEW_STYLE = 'smart-swatches-preview';

	/**
	 * Register hooks that are not tied to the page's load hook.
	 */
	public static function init() {
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Runs on `load-toplevel_page_ssp_settings`, before any output.
	 */
	public static function load() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Whether the current request is this page.
	 *
	 * @return bool
	 */
	private static function is_page() {
		return isset( $_GET['page'] ) && Menu::SLUG === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Load the app with its bootstrap data and preloaded settings.
	 */
	public static function enqueue() {
		$handle = Assets::enqueue( self::ENTRY, self::bootstrap() );
		if ( ! $handle ) {
			return;
		}
		self::enqueue_preview_styles();
		$paths   = array(
			'/' . SettingsController::REST_NAMESPACE . SettingsController::ROUTE,
			'/' . SettingsController::REST_NAMESPACE . AttributesController::ROUTE,
			'/' . SettingsController::REST_NAMESPACE . AttributesController::CUSTOM_ROUTE,
		);
		$preload = array_reduce( $paths, 'rest_preload_api_request', array() );
		wp_add_inline_script(
			'wp-api-fetch',
			sprintf( 'wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( %s ) );', wp_json_encode( $preload, JSON_HEX_TAG ) ),
			'after'
		);
	}

	/**
	 * The storefront stylesheets, in storefront order, for the live preview (PLAN Phase 7): the
	 * preview prints storefront markup and sets the draft's custom properties on its frame. The
	 * stylesheets the storefront loads only for some settings are switched by the app
	 * (`link.disabled`) as the draft changes, so they are always enqueued here.
	 */
	private static function enqueue_preview_styles() {
		$version = SMART_SWATCHES_VERSION;
		$base    = SMART_SWATCHES_URL . 'Frontend/assets/css/';
		wp_enqueue_style( self::PREVIEW_STYLE . '-base', $base . 'style.min.css', array(), $version );
		wp_enqueue_style( self::PREVIEW_STYLE . '-icons', $base . 'fontello.min.css', array(), $version );
		$sheets   = array(
			'shop-styles' => 'frontend/shop-styles',
			''            => 'frontend/swatches',
			'features'    => 'frontend/features',
			'look'        => 'frontend/look-v2',
		);
		$previous = self::PREVIEW_STYLE . '-base';
		foreach ( $sheets as $suffix => $entry ) {
			$handle  = self::PREVIEW_STYLE . ( $suffix ? '-' . $suffix : '' );
			$asset   = SMART_SWATCHES_PATH . 'build/' . $entry . '.asset.php';
			$version = is_readable( $asset ) ? ( require $asset )['version'] : SMART_SWATCHES_VERSION;
			wp_enqueue_style( $handle, plugins_url( 'build/' . $entry . '.css', SMART_SWATCHES_FILE ), array( $previous ), $version );
			wp_style_add_data( $handle, 'rtl', 'replace' );
			$previous = $handle;
		}
	}


	/**
	 * Data the shell needs (window.smartSwatchesAdmin).
	 *
	 * @return array
	 */
	public static function bootstrap() {
		$docs = 'https://docs.shapedplugin.com/docs/smart-swatches-pro/';

		/**
		 * Filter the Get Help menu links of the settings app.
		 *
		 * @since 2.0.0
		 *
		 * @param array $links Links by item: guide, docs, videos, support, wizard.
		 */
		$links = apply_filters(
			'smart_swatches_help_links',
			array(
				'guide'   => $docs . 'getting-started/',
				'docs'    => $docs,
				'videos'  => 'https://www.youtube.com/playlist?list=PLoUb-7uG-5jOfPvxrcSUrjdjclEp9KLRj',
				// Free users get help on the WordPress.org forum; Pro customers open a ticket.
				'support' => Edition::is_pro() ? 'https://shapedplugin.com/create-new-ticket/' : 'https://wordpress.org/support/plugin/smart-swatches/',
				// "Run Setup Wizard" starts a fresh run (appendix C §7.8).
				'wizard'  => SetupWizardPage::url( true ),
			)
		);

		$sizes = array_merge( array_keys( wp_get_registered_image_subsizes() ), array( 'full' ) );
		return array(
			'version'    => SMART_SWATCHES_VERSION,
			'rest'       => array(
				'settings'   => '/' . SettingsController::REST_NAMESPACE . SettingsController::ROUTE,
				'attributes' => '/' . SettingsController::REST_NAMESPACE . AttributesController::ROUTE,
			),
			'links'      => array_map( 'esc_url_raw', $links ),
			// Live preview tooltips: the box of each image size, as the storefront shows it.
			'imageBoxes' => array_combine( $sizes, array_map( array( SwatchRenderer::class, 'image_box' ), $sizes ) ),
			// Settings only some managers may switch on (Schema `enable_cap`): key => allowed.
			'canEnable'  => array_map(
				static function ( $field ) {
					return current_user_can( $field['enable_cap'] );
				},
				array_filter(
					Schema::fields(),
					static function ( $field ) {
						return isset( $field['enable_cap'] );
					}
				)
			),
			// Shop managers open the screen but only administrators save (Capabilities::save(), as
			// 1.0.13): the app shows the settings read-only.
			'canSave'    => Capabilities::can_save(),
		);
	}

	/**
	 * Body class used to scope styles.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return self::is_page() ? $classes . ' ssw-admin-page ssw-settings-page' : $classes;
	}

	/**
	 * Mount point. Without JavaScript the page explains itself instead of staying blank.
	 */
	public static function render() {
		echo '<div id="ssw-settings" class="ssw-admin">';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'Smart Swatches settings need JavaScript.', 'smart-swatches' ) . '</p></div></noscript>';
		echo '</div>';
	}
}
