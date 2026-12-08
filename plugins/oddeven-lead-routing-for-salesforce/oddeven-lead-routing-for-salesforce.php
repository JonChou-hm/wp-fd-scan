<?php
/**
 * Plugin Name:       Oddeven Lead Routing for Salesforce
 * Plugin URI:        https://oddeveninfotech.com/plugins/lead-routing-for-salesforce/
 * Description:       Connect WordPress form submissions to Salesforce using External Client Apps and the OAuth client credentials flow. Submissions are queued and retried, never sent inside the form request.
 * Version:           1.6.2
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Oddeven Infotech LLC
 * Author URI:        https://oddeveninfotech.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oddeven-lead-routing-for-salesforce
 * Domain Path:       /languages
 *
 * Oddeven Lead Routing for Salesforce
 * Copyright (C) 2026 Oddeven Infotech LLC
 *
 * This program is free software; you can redistribute it and/or modify it under the
 * terms of the GNU General Public License as published by the Free Software
 * Foundation; either version 2 of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
 * PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this
 * program. If not, see https://www.gnu.org/licenses/gpl-2.0.html.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

define( 'LBSF_VERSION', '1.6.2' );
define( 'LBSF_PLUGIN_FILE', __FILE__ );
define( 'LBSF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LBSF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LBSF_MIN_PHP', '8.0' );
define( 'LBSF_MIN_WP', '6.8' );

/**
 * Default Salesforce REST API version for new connections.
 *
 * Overridable per connection. Confirm this against the current Salesforce release
 * before tagging a version.
 */
define( 'LBSF_DEFAULT_API_VERSION', '62.0' );

/**
 * Print an admin notice explaining why the plugin did not load.
 *
 * @param string $message Reason, already translated and escaped safe.
 * @return void
 */
function lbsf_requirements_notice( string $message ): void {
	add_action(
		'admin_notices',
		static function () use ( $message ): void {
			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Oddeven Lead Routing could not start.', 'oddeven-lead-routing-for-salesforce' ),
				esc_html( $message )
			);
		}
	);
}

// Guard clauses. Each one bails out with an explanation rather than fataling.
if ( version_compare( PHP_VERSION, LBSF_MIN_PHP, '<' ) ) {
	lbsf_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: running PHP version. */
			esc_html__( 'PHP %1$s or newer is required. This site runs PHP %2$s.', 'oddeven-lead-routing-for-salesforce' ),
			LBSF_MIN_PHP,
			PHP_VERSION
		)
	);

	return;
}

if ( version_compare( (string) get_bloginfo( 'version' ), LBSF_MIN_WP, '<' ) ) {
	lbsf_requirements_notice(
		sprintf(
			/* translators: %s: required WordPress version. */
			esc_html__( 'WordPress %s or newer is required.', 'oddeven-lead-routing-for-salesforce' ),
			LBSF_MIN_WP
		)
	);

	return;
}

if ( ! extension_loaded( 'sodium' ) ) {
	lbsf_requirements_notice(
		esc_html__( 'The PHP sodium extension is required to store Salesforce credentials securely.', 'oddeven-lead-routing-for-salesforce' )
	);

	return;
}

$lbsf_autoloader = LBSF_PLUGIN_DIR . 'vendor/autoload.php';

if ( ! is_readable( $lbsf_autoloader ) ) {
	lbsf_requirements_notice(
		esc_html__( 'Dependencies are missing. Run composer install in the plugin directory, or install the packaged release rather than a source checkout.', 'oddeven-lead-routing-for-salesforce' )
	);

	return;
}

require_once $lbsf_autoloader;

/*
 * Action Scheduler is loaded here rather than on a hook. It registers its own
 * plugins_loaded callbacks, so it has to be present before that fires.
 */
OddevenLeadRouting\Queue\Scheduler::load( LBSF_PLUGIN_DIR );

register_activation_hook( __FILE__, array( OddevenLeadRouting\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( OddevenLeadRouting\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		OddevenLeadRouting\Plugin::instance( LBSF_PLUGIN_FILE, LBSF_VERSION )->boot();
	}
);
