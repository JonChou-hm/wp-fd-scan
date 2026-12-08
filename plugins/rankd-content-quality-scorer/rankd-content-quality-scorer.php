<?php
/**
 * Plugin Name:       rankd — Content Quality Scorer
 * Plugin URI:        https://rankd.voiddo.com
 * Description:       Score any post's content quality on a 0-100 scale before you publish. Connects to your rankd account and uses your rankd verdict quota: free 2/day, Pro 500/month.
 * Version:           1.0.1
 * Author:            vøiddo
 * Author URI:        https://voiddo.com
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rankd-content-quality-scorer
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Tested up to:      6.9
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RANKD_VERSION', '1.0.1');
define('RANKD_PLUGIN_FILE', __FILE__);
define('RANKD_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RANKD_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once RANKD_PLUGIN_DIR . 'includes/class-rankd-meta-box.php';

add_action('init', function () {
    Rankd_Meta_Box::init();
});
