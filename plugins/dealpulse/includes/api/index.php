<?php //phpcs:ignore
/**
 * Includes necessary files
 *
 * @package WPEXT_Dealpulse
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once trailingslashit( __DIR__ ) . 'class-api.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'class-security.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'admin/class-admin-notices-registry.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'notices/bootstrap.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'settings/class-wpext-dealpulse-settings-fields-helper.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'settings/class-wpext-dealpulse-settings-registry.php';
require_once trailingslashit( __DIR__ ) . 'class-api-settings-ui.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-base.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-loader.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-tools.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-post-tools-run.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-admin-notices.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-post-notice-action.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'deals/bootstrap.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-rules.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-deals.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-deal-dashboard.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-post-deal.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-deal.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-put-deal.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-delete-deal.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-deal-rule-types.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-deal-tabs.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-search-products.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-search-terms.php';
require_once trailingslashit( dirname( __DIR__ ) ) . 'engine/bootstrap.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-active-deals.php';
require_once trailingslashit( __DIR__ ) . 'class-wpext-dealpulse-api-get-deal-languages.php';
