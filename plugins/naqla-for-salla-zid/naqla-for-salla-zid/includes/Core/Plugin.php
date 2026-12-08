<?php
/**
 * Central Plugin Orchestrator for Naqla Store Migrator for Salla and Zid.
 *
 * @package NaqlaSallaZid\Core
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Core;

use NaqlaSallaZid\Admin\AdminController;
use NaqlaSallaZid\CLI\CliCommands;
use NaqlaSallaZid\SEO\RedirectManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		Database::maybe_upgrade();
		Settings::ensure_defaults();
		RedirectManager::init();

		if ( is_admin() ) {
			AdminController::init();
		}

		CliCommands::register();
	}

	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}
}
