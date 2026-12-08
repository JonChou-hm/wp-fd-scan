<?php
/**
 * Plugin Name:          StockAsOf
 * Plugin URI:           https://stockasof.tenhatch.com/
 * Description:          Records each product's stock and cost as it changes and checks every product daily, so you can see your stock value at cost on any past date and export it.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Tenhatch
 * Author URI:           https://tenhatch.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          stockasof
 * WC requires at least: 8.2
 * WC tested up to:      11.2
 *
 * @package StockAsOf
 */

/*
 * StockAsOf, Copyright 2026 Tenhatch.
 *
 * This program is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either version 2
 * of the License, or (at your option) any later version. This program is distributed in the
 * hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

defined( 'ABSPATH' ) || exit;

define( 'STOCKASOF_VERSION', '1.0.0' );
define( 'STOCKASOF_FILE', __FILE__ );
define( 'STOCKASOF_DIR', plugin_dir_path( __FILE__ ) );

require_once STOCKASOF_DIR . 'includes/core/class-stockasof-diff.php';
require_once STOCKASOF_DIR . 'includes/core/class-stockasof-valuation.php';
require_once STOCKASOF_DIR . 'includes/core/class-stockasof-retention.php';
require_once STOCKASOF_DIR . 'includes/core/class-stockasof-cost-picker.php';
require_once STOCKASOF_DIR . 'includes/core/class-stockasof-dates.php';
require_once STOCKASOF_DIR . 'includes/core/class-stockasof-csv.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-settings.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-store.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-costs.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-recorder.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-checker.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-scheduler.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-installer.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-report.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-admin.php';
require_once STOCKASOF_DIR . 'includes/class-stockasof-plugin.php';

register_activation_hook( __FILE__, array( 'StockAsOf_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'StockAsOf_Installer', 'deactivate' ) );

add_action( 'before_woocommerce_init', array( 'StockAsOf_Plugin', 'declare_compatibility' ) );
add_action( 'plugins_loaded', array( 'StockAsOf_Plugin', 'boot' ) );
