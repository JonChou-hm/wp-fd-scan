<?php
/**
 * Plugin Name: Visitor Visual
 * Plugin URI: https://www.visitorvisuals.com
 * Description: Adds the Visitor Visual tracker script to every page of your site — turns your visitor traffic into a live 3D city you can watch in real time. Just paste your Tracking ID below, no theme editing required.
 * Version: 1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Visitor Visual
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: visitor-visual
 */

// Exit if accessed directly — every WP plugin file needs this, since the
// plugins directory itself is web-accessible and PHP would otherwise execute
// this file standalone with no WordPress environment loaded.
if (!defined('ABSPATH')) {
    exit;
}

define('VISITOR_VISUAL_VERSION', '1.0.0');
define('VISITOR_VISUAL_OPTION', 'visitor_visual_settings');
// Overridable so a future domain change doesn't require a new plugin
// release — existing installs just need their saved base URL updated once,
// or an admin can override it here via the filter without touching the
// database.
define('VISITOR_VISUAL_DEFAULT_BASE_URL', 'https://www.visitorvisuals.com');

/**
 * Settings: a single options row holding the tracking ID + base URL, not two
 * separate autoloaded options — this plugin only ever reads both together.
 */
function visitor_visual_get_settings() {
    $defaults = [
        'tracking_id' => '',
        'base_url' => VISITOR_VISUAL_DEFAULT_BASE_URL,
    ];
    $saved = get_option(VISITOR_VISUAL_OPTION, []);
    return wp_parse_args($saved, $defaults);
}

function visitor_visual_register_settings() {
    register_setting('visitor_visual_settings_group', VISITOR_VISUAL_OPTION, [
        'sanitize_callback' => 'visitor_visual_sanitize_settings',
    ]);
}
add_action('admin_init', 'visitor_visual_register_settings');

function visitor_visual_sanitize_settings($input) {
    $existing = visitor_visual_get_settings();
    $output = $existing;

    if (isset($input['tracking_id'])) {
        // Tracking IDs are base64url-ish (letters, digits, - and _ only) per
        // the Visitor Visual dashboard's own generator — strip anything else
        // rather than reject outright, so a stray copy-paste space doesn't
        // silently break tracking.
        $output['tracking_id'] = preg_replace('/[^A-Za-z0-9_-]/', '', $input['tracking_id']);
    }

    if (isset($input['base_url'])) {
        $url = esc_url_raw(trim($input['base_url']));
        $output['base_url'] = $url !== '' ? untrailingslashit($url) : VISITOR_VISUAL_DEFAULT_BASE_URL;
    }

    return $output;
}

function visitor_visual_add_settings_page() {
    add_options_page(
        'Visitor Visual',
        'Visitor Visual',
        'manage_options',
        'visitor-visual',
        'visitor_visual_render_settings_page'
    );
}
add_action('admin_menu', 'visitor_visual_add_settings_page');

function visitor_visual_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $settings = visitor_visual_get_settings();
    ?>
    <div class="wrap">
        <h1>Visitor Visual</h1>
        <p>Paste the Tracking ID from your Visitor Visual dashboard (Site settings &rarr; Embed code) below. That's the only step — the tracker script is added to every page automatically once this is saved.</p>
        <form method="post" action="options.php">
            <?php settings_fields('visitor_visual_settings_group'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="visitor_visual_tracking_id">Tracking ID</label></th>
                    <td>
                        <input type="text" id="visitor_visual_tracking_id" name="<?php echo esc_attr(VISITOR_VISUAL_OPTION); ?>[tracking_id]"
                            value="<?php echo esc_attr($settings['tracking_id']); ?>" class="regular-text" placeholder="e.g. 6cRkKj0x" />
                        <p class="description">Found on your site's page in the Visitor Visual dashboard.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="visitor_visual_base_url">Dashboard URL</label></th>
                    <td>
                        <input type="url" id="visitor_visual_base_url" name="<?php echo esc_attr(VISITOR_VISUAL_OPTION); ?>[base_url]"
                            value="<?php echo esc_attr($settings['base_url']); ?>" class="regular-text" />
                        <p class="description">Only change this if Visitor Visual has told you to use a different URL — the default is correct for almost everyone.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Save Settings'); ?>
        </form>
        <?php if (!empty($settings['tracking_id'])): ?>
            <p style="color:#008a20;">&#10003; Tracker is active — check your Visitor Visual dashboard to confirm visits are coming through.</p>
        <?php else: ?>
            <p style="color:#a94442;">No Tracking ID saved yet — the tracker script will not be added to your site until you enter one above.</p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Registers + enqueues the tracker script on the public-facing site only
 * (never wp-admin, never when no tracking ID is set) — matches exactly the
 * embed snippet shown in the Visitor Visual dashboard itself, so a site
 * owner who compares the two sees the same thing. Uses wp_enqueue_script()
 * rather than a raw echoed <script> tag per the WordPress.org plugin
 * guidelines.
 */
function visitor_visual_enqueue_tracker_script() {
    if (is_admin()) {
        return;
    }
    $settings = visitor_visual_get_settings();
    if (empty($settings['tracking_id'])) {
        return;
    }
    $src = $settings['base_url'] . '/t/' . rawurlencode($settings['tracking_id']) . '.js';
    wp_enqueue_script('visitor-visual-tracker', $src, [], VISITOR_VISUAL_VERSION, false);
    wp_script_add_data('visitor-visual-tracker', 'async', true);
    wp_script_add_data('visitor-visual-tracker', 'defer', true);
}
add_action('wp_enqueue_scripts', 'visitor_visual_enqueue_tracker_script');

/**
 * wp_script_add_data()'s async/defer flags only self-apply on WP 6.3+ (via
 * the newer 'strategy' loading arg). This filter makes them take effect on
 * every version back down to this plugin's stated minimum (5.8).
 */
function visitor_visual_script_loader_tag($tag, $handle, $src) {
    if ($handle !== 'visitor-visual-tracker') {
        return $tag;
    }
    if (strpos($tag, ' async') === false) {
        $tag = str_replace(' src=', ' async defer src=', $tag);
    }
    return $tag;
}
add_filter('script_loader_tag', 'visitor_visual_script_loader_tag', 10, 3);

/**
 * "Settings" link on the Plugins list row, next to Activate/Deactivate — the
 * standard WP convention so a site owner doesn't have to hunt through the
 * Settings menu after first install.
 */
function visitor_visual_settings_link($links) {
    $settings_link = '<a href="' . admin_url('options-general.php?page=visitor-visual') . '">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'visitor_visual_settings_link');
