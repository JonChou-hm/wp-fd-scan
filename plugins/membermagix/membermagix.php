<?php
/**
 * Plugin Name: MemberMagix
 * Plugin URI: https://membermagix.com
 * Description: A lightweight, secure, and marketing-focused WordPress membership plugin with passwordless magic-link auth, content protection, Stripe integration, and elegant onboarding.
 * Version: 4.0.4
 * Author: MemberMagix
 * Author URI: https://surfstyk.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: membermagix
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 6.9
 * Requires PHP: 7.4
 */

declare(strict_types=1);

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('MMAX_PLUGIN_FILE', __FILE__);
define('MMAX_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MMAX_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MMAX_TEXT_DOMAIN', 'membermagix');

defined('MMAX_VERSION') || define('MMAX_VERSION', '4.0.4');

defined('MMAX_DB_VERSION') || define('MMAX_DB_VERSION', '1.0.0');

// Autoload includes (simple manual loader)
foreach ([
    'includes/class-mmax-encryption.php',
    'includes/class-mmax-helpers.php',
    'includes/class-mmax-admin.php',
    'includes/class-content-protection.php',
    'includes/class-magic-link.php',
    'includes/class-member-management.php',
] as $membermagix_include_file) {
    $path = MMAX_PLUGIN_DIR . $membermagix_include_file;
    if (file_exists($path)) {
        require_once $path;
    }
}

// Activation/Deactivation hooks
register_activation_hook(__FILE__, ['MemberMagix\\Module\\ContentProtection', 'activate']);
register_deactivation_hook(__FILE__, ['MemberMagix\\Module\\ContentProtection', 'deactivate']);

// Initialize modules
add_action('plugins_loaded', function () {
    if (class_exists('MemberMagix\\Module\\MMAX_Admin')) {
        MemberMagix\Module\MMAX_Admin::init();
    }
    if (class_exists('MemberMagix\\Module\\ContentProtection')) {
        MemberMagix\Module\ContentProtection::init();
    }
    if (class_exists('MemberMagix\\Module\\MagicLink')) {
        MemberMagix\Module\MagicLink::init();
    }
    if (class_exists('MemberMagix\\Module\\MemberManagement')) {
        MemberMagix\Module\MemberManagement::init();
    }
    // Pro modules (License, Subscription, Stripe) are initialized by
    // membermagix-pro.php at plugins_loaded priority 20.
});

// Inject frontend style overrides from Style tab settings via wp_add_inline_style
add_action('wp_enqueue_scripts', function () {
    $styles = get_option('mmax_style_settings', []);
    if (empty($styles) || !is_array($styles)) {
        return;
    }

    $map = [
        'primary_color' => '--mmax-amber',
        'primary_hover' => '--mmax-burnt-amber',
        'accent_color'  => '--mmax-teal',
        'accent_hover'  => '--mmax-dark-teal',
        'text_color'    => '--mmax-midnight',
        'input_bg'      => '--mmax-ghost',
        'border_color'  => '--mmax-warm-border',
        'panel_color'   => '--mmax-panel-color',
    ];

    $vars = '';
    foreach ($map as $key => $css_var) {
        if (!empty($styles[$key])) {
            $vars .= $css_var . ':' . esc_attr($styles[$key]) . ';';
        }
    }

    if ($vars) {
        wp_add_inline_style('mmax-subscription-form', ':root{' . $vars . '}');
    }
}, 20);

// Add native defer to Alpine.js — required because Alpine 3.x uses queueMicrotask()
// to auto-start, which fires between <script> tags. Defer ensures Alpine executes
// AFTER non-deferred component scripts that register alpine:init listeners.
add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle === 'mmax-alpine-js') {
        $tag = str_replace(' src=', ' defer src=', $tag);
    }
    return $tag;
}, 10, 2);

// Enqueue frontend styles and scripts
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('mmax-subscription-form', MMAX_PLUGIN_URL . 'assets/css/subscription-form.css', [], MMAX_VERSION);

    // Component scripts load in footer WITHOUT defer — they execute synchronously
    // during parsing, registering alpine:init listeners before Alpine starts.
    wp_enqueue_script(
        'mmax-form-utils',
        MMAX_PLUGIN_URL . 'assets/js/mmax-form-utils.js',
        [],
        MMAX_VERSION,
        true
    );

    wp_enqueue_script(
        'mmax-membership-form',
        MMAX_PLUGIN_URL . 'assets/js/mmax-membership-form.js',
        ['mmax-form-utils'],
        MMAX_VERSION,
        true
    );

    // Alpine.js loads in footer WITH native defer — executes AFTER non-deferred
    // scripts. Alpine 3.x uses queueMicrotask() to auto-start, so without defer
    // it would fire alpine:init before the component scripts above execute.
    wp_enqueue_script(
        'mmax-alpine-js',
        MMAX_PLUGIN_URL . 'assets/js/alpine.min.js',
        [],
        '3.13.10',
        true
    );

    // REST API config for frontend scripts
    wp_localize_script('mmax-form-utils', 'mmax_ajax', [
        'restUrl' => rest_url('mmax/v1/'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'is_logged_in' => is_user_logged_in(),
    ]);
});

/*
 * Changelog:
 * 4.0.4 - WP.org compliance round 4: CPT protection unlocked, Alpine.js updated, check-email endpoint removed, sanitization fixes.
 * 4.0.3 - WP.org compliance round 3: kses escaping, overlay CPT visible, Pro artifacts removed.
 * 4.0.2 - Fix form rendering, remove user_id leak from check-email, add x-cloak for Alpine FOUC.
 * 4.0.1 - WP.org review round 2: escaping, Alpine.js attribution, auto-submit for returning users.
 * 4.0.0 - Freemium architecture: prefix rename mmx→mmax, extension points for Pro add-on, plugin split.
 * 0.9.0 - Initial MemberMagix beta.
 */