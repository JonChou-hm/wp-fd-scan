<?php
/**
 * Plugin Name:       Webnotics CRO Audit for WooCommerce
 * Plugin URI:        https://webnotics.org/cro-audit-for-woocommerce/
 * Description:       AI conversion audit inside WordPress admin. Only your own store is scanned, with numbered findings on desktop and mobile screenshots.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Webnotics Pvt LTD
 * Author URI:        https://webnotics.solutions
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webnotics-cro-audit-for-woocommerce
 *
 * @package Webnotics_CRO_Audit_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'AUDITRA_CRO_VERSION', '1.1.0' );
define( 'AUDITRA_CRO_SUPPORT_EMAIL', 'support@webnotics.solutions' );
// The plugin's own legal pages. The service address is set apart, in includes/service.php.
define( 'AUDITRA_CRO_TERMS_URL', 'https://webnotics.org/cro-audit-for-woocommerce/terms/' );
define( 'AUDITRA_CRO_PRIVACY_URL', 'https://webnotics.org/cro-audit-for-woocommerce/privacy-policy/' );
// The paid fixing service by Webnotics. Only opened in the browser when a user presses its link in a report.
define( 'AUDITRA_CRO_FIX_URL', 'https://webnotics.org/cro-fix-service/' );
// The plugin's page on WordPress.org: its questions and answers, and the form for a review.
define( 'AUDITRA_CRO_FAQ_URL', 'https://wordpress.org/plugins/webnotics-cro-audit-for-woocommerce/#faq' );
define( 'AUDITRA_CRO_REVIEW_URL', 'https://wordpress.org/support/plugin/webnotics-cro-audit-for-woocommerce/reviews/#new-post' );
define( 'AUDITRA_CRO_FILE', __FILE__ );

require_once __DIR__ . '/includes/service.php';
require_once __DIR__ . '/includes/class-auditra-cro-api.php';
require_once __DIR__ . '/includes/class-auditra-cro-rest.php';
require_once __DIR__ . '/includes/class-auditra-cro-admin.php';

Auditra_Cro_Rest::init();
if ( is_admin() ) {
	Auditra_Cro_Admin::init();
}
