<?php
/**
 * Plugin Name: Tag Steward Lite by Jays n Dees
 * Description: Safety-gated bulk manager for WordPress Post Tags and WooCommerce Product Tags.
 * Version:     0.13.3
 * Author:      Jays n Dees
 * Author URI:  https://jaysndees.com.au/
 * License:     GPL-2.0-or-later
 * Text Domain: tag-steward
 * Requires at least: 6.4
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		if ( $network_wide ) {
			wp_die( esc_html__( 'Tag Steward does not currently support network-wide activation. Activate it separately on each intended subsite.', 'tag-steward' ), esc_html__( 'Network activation unavailable', 'tag-steward' ), array( 'back_link' => true ) );
		}
	}
);

define( 'TAG_STEWARD_VERSION', '0.13.3' );
// Public compatibility identifier for independently installed integrations.
// It reports interface compatibility only. It never registers, enables,
// disables, restricts or changes any Tag Steward feature.
define( 'TAG_STEWARD_API_VERSION', '3.0.0' );
if ( ! defined( 'TAG_STEWARD_ENABLE_MUTATIONS' ) ) {
	define( 'TAG_STEWARD_ENABLE_MUTATIONS', true );
}
define( 'TAG_STEWARD_FILE', __FILE__ );
define( 'TAG_STEWARD_DIR', plugin_dir_path( __FILE__ ) );
define( 'TAG_STEWARD_URL', plugin_dir_url( __FILE__ ) );

require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-taxonomies.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-operation-registry.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-protected.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-discovery.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-snapshot.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-operation-preview.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-operation-store.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-mutation-engine.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-recovery-engine.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-privacy.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-rest.php';
require_once TAG_STEWARD_DIR . 'includes/class-tag-steward-help.php';
require_once TAG_STEWARD_DIR . 'admin/class-tag-steward-admin.php';

add_action(
	'init',
	static function () {
		$discovery     = new Tag_Steward_Discovery();
		$operation     = new Tag_Steward_Operation_Preview( $discovery );
		$store         = new Tag_Steward_Operation_Store();
		$mutation      = new Tag_Steward_Mutation_Engine( $discovery, $operation, $store );
		$recovery      = new Tag_Steward_Recovery_Engine( $discovery, $store );
		$privacy       = new Tag_Steward_Privacy();
		$rest          = new Tag_Steward_REST( $discovery, $operation, $mutation, $recovery, $store );
		$admin         = new Tag_Steward_Admin();

		$rest->register_hooks();
		$admin->register_hooks();
		$privacy->register_hooks();
	}
);
