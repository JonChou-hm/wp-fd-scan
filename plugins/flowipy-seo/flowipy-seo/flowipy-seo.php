<?php
/**
 * Plugin Name:       Flowipy SEO
 * Plugin URI:        https://flowipy.com
 * Description:       Connect your site to Flowipy to plan keywords, generate AI SEO articles and publish them to WordPress as drafts, scheduled or published posts.
 * Version:           1.0.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Flowipy
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flowipy-seo
 * Domain Path:       /languages
 *
 * Flowipy is an external paid SaaS service (https://flowipy.com). This plugin is
 * the WordPress interface to that service: it does not generate content itself.
 * See readme.txt for the full disclosure, terms and privacy policy links.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package flowipy-seo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLOWIPY_SEO_VERSION', '1.0.5' );
define( 'FLOWIPY_SEO_API_BASE', 'https://flowipy.com' );
define( 'FLOWIPY_SEO_PATH', plugin_dir_path( __FILE__ ) );

require_once FLOWIPY_SEO_PATH . 'includes/class-flowipy-connection.php';
require_once FLOWIPY_SEO_PATH . 'includes/class-flowipy-rest.php';
require_once FLOWIPY_SEO_PATH . 'includes/class-flowipy-assets.php';
require_once FLOWIPY_SEO_PATH . 'includes/class-flowipy-admin.php';

add_action(
	'plugins_loaded',
	static function () {
		Flowipy_Rest::init();
		Flowipy_Assets::init();
		if ( is_admin() ) {
			Flowipy_Admin::init();
		}
	}
);

// Scheduled on init (not plugins_loaded): scheduling reads cron_schedules, whose
// label is translated, and translations must not load before init.
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'flowipy_seo_status_check' ) ) {
			wp_schedule_event( time() + 300, 'flowipy_seo_five_minutes', 'flowipy_seo_status_check' );
		}
	}
);

add_filter(
	'cron_schedules', // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Connection state must sync shortly after approval.
	static function ( $schedules ) {
		$schedules['flowipy_seo_five_minutes'] = array(
			'interval' => 300,
			'display'  => __( 'Every five minutes (Flowipy SEO)', 'flowipy-seo' ),
		);
		return $schedules;
	}
);

add_action(
	'flowipy_seo_status_check',
	static function () {
		Flowipy_Connection::maybe_refresh_status( 60 );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		$timestamp = wp_next_scheduled( 'flowipy_seo_status_check' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'flowipy_seo_status_check' );
		}
	}
);
