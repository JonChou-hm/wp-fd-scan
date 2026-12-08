<?php
/**
 * Plugin Name: Secherit Site Health Monitor – Broken Links, Page & Form Checker
 * Description: Intelligent WordPress website health, link, form and experience monitoring with manual checks and local monitoring history.
 * Version: 1.4.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Secherit
 * Author URI: https://secherit.dk/
 * License: GPL-2.0-or-later
 * Text Domain: secherit-site-health-monitor
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( 'Secherit_SitePilot', false ) ) { return; }
define( 'SITEPILOT_VERSION', '1.4.4' );
define( 'SITEPILOT_FILE', __FILE__ );
define( 'SITEPILOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITEPILOT_URL', plugin_dir_url( __FILE__ ) );
require_once SITEPILOT_DIR . 'includes/class-sitepilot.php';
require_once SITEPILOT_DIR . 'includes/class-sitepilot-optimizer.php';
require_once SITEPILOT_DIR . 'includes/class-sitepilot-onboarding.php';
// Loaded everywhere so background scans (cron) are counted too; hooks are only added in admin.
require_once SITEPILOT_DIR . 'includes/class-sitepilot-growth.php';
Secherit_SitePilot_Onboarding::init();
if ( is_admin() ) {
    require_once SITEPILOT_DIR . 'includes/class-sitepilot-feedback.php';
    Secherit_SitePilot_Feedback::init();
    Secherit_SitePilot_Growth::init();
    require_once SITEPILOT_DIR . 'includes/class-sitepilot-site-health.php';
    Secherit_SitePilot_Site_Health::init();
}
register_activation_hook( __FILE__, array( 'Secherit_SitePilot_Onboarding', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Secherit_SitePilot_Onboarding', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'Secherit_SitePilot', 'schedule_events' ), 20 );
