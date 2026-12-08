<?php
/**
 * Plugin Name:       BreadcrumbsPress
 * Plugin URI:        https://www.dev4press.com/plugins/breadcrumbspress/
 * Description:       Breadcrumbs based navigation, fully responsive and customizable, supporting post types, all types of archives, 404 pages, search results and third party plugins.
 * Author:            Milan Petrovic
 * Author URI:        https://www.dev4press.com/
 * Text Domain:       breadcrumbspress
 * Version:           5.0
 * Requires at least: 6.7
 * Tested up to:      7.2
 * Requires PHP:      8.1
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 *
 * == Copyright ==
 * Copyright 2008 - 2026 Milan Petrovic (email: support@dev4press.com)
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>
 *
   */

use Dev4Press\v56\WordPress;

if ( function_exists( 'breadcrumbspress_fs' ) ) {
	breadcrumbspress_fs()->set_basename( false, __FILE__ );
} else {
	define( 'BREADCRUMBSPRESS_PATH', __DIR__ . '/' );
	define( 'BREADCRUMBSPRESS_FILE', __FILE__ );
	define( 'BREADCRUMBSPRESS_URL', plugins_url( '/', BREADCRUMBSPRESS_FILE ) );

	require_once BREADCRUMBSPRESS_PATH . 'vendor/autoload.php';

	require_once BREADCRUMBSPRESS_PATH . 'vendor/dev4press/library/core.php';

	require_once BREADCRUMBSPRESS_PATH . 'core/freemius.php';
	require_once BREADCRUMBSPRESS_PATH . 'core/autoload.php';
	require_once BREADCRUMBSPRESS_PATH . 'core/bridge.php';

	breadcrumbspress_settings();

	breadcrumbspress();

	if ( WordPress::i()->is_admin() ) {
		breadcrumbspress_admin();
	}
}
