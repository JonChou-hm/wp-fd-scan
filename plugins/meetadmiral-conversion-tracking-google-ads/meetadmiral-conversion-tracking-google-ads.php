<?php
/**
 * Plugin Name:       MeetAdmiral Conversion Tracking for Google Ads
 * Plugin URI:        https://meetadmiral.com/wordpress
 * Description:       Report Google Ads conversions from your WordPress site (thank-you pages, phone taps, WhatsApp taps and Contact Form 7) with no code. Built by the team behind Admiral.
 * Version:           1.3.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            MeetAdmiral
 * Author URI:        https://meetadmiral.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       meetadmiral-conversion-tracking-google-ads
 *
 * @package MeetAdmiralConversionTrackingForGoogleAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ADMIRAL_CTGA_VERSION', '1.3.2' );
define( 'ADMIRAL_CTGA_FILE', __FILE__ );
define( 'ADMIRAL_CTGA_OPTION', 'admiral_tag' );

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/detect.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/business.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
}
