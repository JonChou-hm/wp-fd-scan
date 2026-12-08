<?php
/**
 * Deals module bootstrap.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpext_dealpulse_deals_dir = trailingslashit( __DIR__ );

require_once $wpext_dealpulse_deals_dir . 'class-deal-repository.php';
require_once $wpext_dealpulse_deals_dir . 'class-deal-dashboard-service.php';
require_once $wpext_dealpulse_deals_dir . 'class-schedule-type-registry.php';
require_once WPEXT_DEALPULSE_PATH . 'includes/dynamic-tags/class-dynamic-tag-registry.php';
require_once $wpext_dealpulse_deals_dir . 'fields/schedule/one-time-fields.php';
require_once $wpext_dealpulse_deals_dir . 'fields/class-deal-fields-helper.php';

wpext_dealpulse_require_php_files( $wpext_dealpulse_deals_dir . 'fields', 'sections-*.php' );

require_once $wpext_dealpulse_deals_dir . 'class-deal-fields-registry.php';
require_once $wpext_dealpulse_deals_dir . 'class-deal-list-registry.php';
require_once $wpext_dealpulse_deals_dir . 'class-deal-tab-registry.php';

require_once $wpext_dealpulse_deals_dir . 'rules/abstract-class-rule-type.php';
require_once $wpext_dealpulse_deals_dir . 'rules/class-rule-helpers.php';

wpext_dealpulse_require_php_files(
	$wpext_dealpulse_deals_dir . 'rules',
	'class-rule-type-*.php',
	array( 'class-rule-type-registry.php' )
);

require_once $wpext_dealpulse_deals_dir . 'rules/class-rule-type-registry.php';

/**
 * Boot deal registries.
 *
 * @return void
 */
function wpext_dealpulse_deals_init() {
	WPEXT_Dealpulse_Deal_List_Registry::init();
	WPEXT_Dealpulse_Schedule_Type_Registry::init();
	WPEXT_Dealpulse_Deal_Tab_Registry::init();
	WPEXT_Dealpulse_Rule_Type_Registry::init();
}

add_action( 'init', 'wpext_dealpulse_deals_init', 5 );
