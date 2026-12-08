<?php
/**
 * Înregistrarea hook-urilor plugin-ului.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport;

use SavuMarius\ImportExport\Admin\Menu;
use SavuMarius\ImportExport\Admin\ProductsFilter;
use SavuMarius\ImportExport\Install\Migration;
use SavuMarius\ImportExport\Install\Schema;
use SavuMarius\ImportExport\Jobs\Cleanup;
use SavuMarius\ImportExport\Export\Exporter;
use SavuMarius\ImportExport\Jobs\Processor;
use SavuMarius\ImportExport\Mapping\Template;
use SavuMarius\ImportExport\Rest\Controller;
use SavuMarius\ImportExport\Rest\ExportController;
use SavuMarius\ImportExport\Rest\FilesController;
use SavuMarius\ImportExport\Rest\JobsController;
use SavuMarius\ImportExport\Rest\MappingController;
use SavuMarius\ImportExport\Rest\RunController;
use SavuMarius\ImportExport\Rest\SampleController;
use SavuMarius\ImportExport\Rest\SettingsController;
use SavuMarius\ImportExport\Rest\StatusController;
use SavuMarius\ImportExport\Rest\TemplatesController;

defined( 'ABSPATH' ) || exit;

/**
 * Punctul de intrare.
 */
class Plugin {

	/**
	 * Versiunea plugin-ului (definită o singură dată, în fișierul principal).
	 */
	const VERSION = SMIE_VERSION;

	/**
	 * Calea fișierului principal.
	 *
	 * @var string
	 */
	public static $file = '';

	/**
	 * Pornește plugin-ul (pe `plugins_loaded`).
	 *
	 * @param string $file Calea fișierului principal.
	 */
	public static function boot( $file ) {
		self::$file = $file;

		// Preluarea datelor din versiunea veche a plugin-ului (alt slug), o singură dată; rulează și la activare.
		add_action( 'admin_init', array( Migration::class, 'maybe_run' ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_missing_woocommerce' ) );
			return;
		}

		Schema::maybe_upgrade();
		( new Menu() )->register();
		( new ProductsFilter() )->register();
		Processor::register();
		Exporter::register();
		Cleanup::register();
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_filter( 'rest_request_before_callbacks', array( Controller::class, 'guard_export_jobs' ), 10, 3 );
	}

	/**
	 * Hook-ul de activare: tabelele, apoi preluarea datelor din vechiul plugin (dacă există).
	 */
	public static function activate() {
		Schema::activate();
		Migration::maybe_run();
	}

	/**
	 * Rutele REST.
	 */
	public static function register_rest_routes() {
		( new StatusController() )->register_routes();
		( new JobsController() )->register_routes();
		( new FilesController() )->register_routes();
		( new MappingController() )->register_routes();
		( new TemplatesController() )->register_routes();
		( new TemplatesController( new Template( 'export' ) ) )->register_routes();
		( new SampleController() )->register_routes();
		( new RunController() )->register_routes();
		( new SettingsController() )->register_routes();
		( new ExportController() )->register_routes();
	}

	/**
	 * Mesaj dacă WooCommerce nu e activ.
	 */
	public static function notice_missing_woocommerce() {
		// Doar pe ecranul Plugins, unde se rezolvă problema (paginile plugin-ului nu există fără WooCommerce).
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Savu Marius CSV & Excel Import Export requires WooCommerce. Install and activate WooCommerce, then reload this page.', 'savu-marius-import-export' ) . '</p></div>';
	}

	/**
	 * URL către un fișier din plugin.
	 *
	 * @param string $path Calea relativă.
	 * @return string
	 */
	public static function url( $path = '' ) {
		return plugins_url( $path, self::$file );
	}

	/**
	 * Calea către un fișier din plugin.
	 *
	 * @param string $path Calea relativă.
	 * @return string
	 */
	public static function path( $path = '' ) {
		return plugin_dir_path( self::$file ) . ltrim( $path, '/' );
	}
}
