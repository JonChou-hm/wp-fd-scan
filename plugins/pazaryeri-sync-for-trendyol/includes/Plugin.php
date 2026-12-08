<?php
namespace WooTrendyolSync;

use WooTrendyolSync\Api\TrendyolClientInterface;
use WooTrendyolSync\Api\TrendyolHttpClient;
use WooTrendyolSync\Sync\StockSync;

class Plugin {
	private static $features;

	public static function features() {
		if ( ! self::$features ) {
			self::$features = new Features( apply_filters( 'tysync_is_pro', false ) );
		}
		return self::$features;
	}

	/** @return TrendyolClientInterface */
	public static function client() {
		$s = Settings::all();
		return apply_filters( 'tysync_client', new TrendyolHttpClient( $s['seller_id'], $s['api_key'], $s['api_secret'], (bool) $s['stage'], $s['store_front'] ) );
	}

	public static function activate() {
		Logger::install();
		add_filter( 'cron_schedules', array( Cron::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- 15 min, see Cron::schedules().
		Cron::reschedule( Settings::get( 'interval' ) );
	}

	public static function deactivate() {
		Cron::clear();
	}

	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'cron_schedules', array( Cron::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- 15 min, see Cron::schedules().
		add_action( Cron::HOOK_STOCK, array( __CLASS__, 'run_stock' ) );
		add_action( Cron::HOOK_BATCH, array( __CLASS__, 'run_batch_check' ) );
		if ( is_admin() ) {
			( new Admin\SettingsPage() )->hooks();
		}
		add_action( 'woocommerce_product_options_sku', array( Admin\ProductFields::class, 'simple' ) );
		add_action( 'woocommerce_process_product_meta', array( Admin\ProductFields::class, 'save_simple' ) );
		add_action( 'woocommerce_variation_options_pricing', array( Admin\ProductFields::class, 'variation' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( Admin\ProductFields::class, 'save_variation' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ) );
		/** Add-ons (e.g. the Pro add-on) hook in here. */
		do_action( 'tysync_loaded' );
	}

	/** Re-create the WP-Cron jobs if they are missing (e.g. after an add-on that replaced them was switched off). */
	public static function ensure_cron() {
		if ( apply_filters( 'tysync_use_wp_cron', true ) && ! wp_next_scheduled( Cron::HOOK_STOCK ) ) {
			Cron::reschedule( Settings::get( 'interval' ) );
		}
	}

	public static function run_stock() {
		if ( Settings::configured() ) {
			( new StockSync( self::client(), self::features() ) )->run();
			Logger::prune();
		}
	}

	public static function run_batch_check() {
		if ( Settings::configured() ) {
			( new StockSync( self::client(), self::features() ) )->check_batches();
		}
	}
}
