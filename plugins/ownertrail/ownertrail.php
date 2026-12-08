<?php
/**
 * Plugin Name:       OwnerTrail - File Integrity Checker, SEO Spam & Malware Scanner
 * Description:       Security and file integrity monitor: checks WordPress, plugin and theme files against the genuine release, flags malware shapes and SEO spam shown only to search engines, and alerts when a plugin changes hands. Plain steps for every finding.
 * Version:           1.3.8
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Decodeinfy
 * Author URI:        https://decodeinfy.in
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Plugin URI:        https://ownertrail.decodeinfy.in
 * Text Domain:       ownertrail
 *
 * @package OwnerTrail
 */

defined('ABSPATH') || exit;

define('OWNERTRAIL_VERSION', '1.3.8');
define('OWNERTRAIL_FILE', __FILE__);
define('OWNERTRAIL_DIR', plugin_dir_path(__FILE__));

require_once OWNERTRAIL_DIR . 'src/Autoloader.php';
(new OwnerTrail\Autoloader(OWNERTRAIL_DIR . 'src'))->register();

OwnerTrail\Plugin::boot();
