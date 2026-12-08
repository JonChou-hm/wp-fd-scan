<?php
/**
 * Plugin Name:       Hosturia Builder
 * Plugin URI:        https://hosturia.com/builder/
 * Description:       A fast, secure visual page builder powered by Tailwind CSS.
 * Version:           1.5.2
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Salaheldin Mabrouk
 * Author URI:        https://hosturia.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Copyright 2026 Salaheldin Mabrouk, Hosturia (https://hosturia.com).
 * Text Domain:       hosturia-builder
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'HOSTURIA_BUILDER_FILE', __FILE__ );

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/api.php';

register_activation_hook( HOSTURIA_BUILDER_FILE, array( \Hosturia\Builder\Core\Activator::class, 'activate' ) );
register_deactivation_hook( HOSTURIA_BUILDER_FILE, array( \Hosturia\Builder\Core\Deactivator::class, 'deactivate' ) );
add_action( 'wp_initialize_site', array( \Hosturia\Builder\Core\Activator::class, 'new_site' ), 20 );

add_action( 'plugins_loaded', array( \Hosturia\Builder\Core\Plugin::class, 'boot' ) );
