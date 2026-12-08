<?php
/**
 * Plugin Name: Infendo IDX & MLS Core Lite
 * Description: Render live MLS listings natively inside your WordPress DOM with Grid and List views via Bridge Data Output, RESO OData, or SimplyRETS.
 * Version: 1.0.1
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Author: Infendo Collective
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: infendo-idx-mls-core-lite
 */

defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_menu_page(
        'IDX & MLS Core Lite',
        'IDX & MLS Lite',
        'manage_options',
        'infendo-idx-lite',
        'infendo_idx_lite_admin_page',
        'dashicons-admin-multisite',
        59
    );
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_infendo-idx-lite') {
        return;
    }
    wp_enqueue_style('infendo-idx-lite-ui', plugins_url('assets/ss-ui-fallback.css', __FILE__), [], '1.0.0-lite');
});

function infendo_idx_lite_admin_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    $saved = false;
    if (isset($_POST['infendo_idx_lite_save']) && check_admin_referer('infendo_idx_lite_save')) {
        update_option('infendo_idx_lite_settings', [
            'provider' => sanitize_text_field(wp_unslash($_POST['provider'] ?? 'reso_odata')),
            'endpoint' => esc_url_raw(wp_unslash($_POST['endpoint'] ?? '')),
            'token'    => sanitize_text_field(wp_unslash($_POST['token'] ?? '')),
        ]);
        delete_transient('infendo_idx_lite_cache');
        $saved = true;
    }
    $opts = wp_parse_args((array) get_option('infendo_idx_lite_settings', []), [
        'provider' => 'reso_odata',
        'endpoint' => '',
        'token'    => '',
    ]);
    ?>
    <div class="wrap ss-ui">
      <div class="ss-ui-shell">
        <div class="ss-ui-header">
          <div>
            <h1>Infendo IDX &amp; MLS Core Lite</h1>
            <p>Native WordPress DOM MLS listings (zero iframes). Embed with <code>[infendo_idx view="grid" limit="12"]</code> or <code>view="list"</code>.</p>
          </div>
          <a class="button button-primary" href="https://studio.infendo.com/idx/" target="_blank" rel="noopener">Done-For-You MLS Setup ($299)</a>
        </div>
        <div class="ss-ui-body">
          <?php if ($saved) : ?><div class="notice notice-success"><p>MLS feed settings saved and cache cleared.</p></div><?php endif; ?>
          <div class="ss-ui-card">
            <h2>1. Connect Your MLS Feed (1 Feed Included)</h2>
            <form method="post">
              <?php wp_nonce_field('infendo_idx_lite_save'); ?>
              <table class="form-table">
                <tr>
                  <th><label for="idx-provider">Feed Provider</label></th>
                  <td>
                    <select id="idx-provider" name="provider">
                      <option value="reso_odata" <?php selected($opts['provider'], 'reso_odata'); ?>>RESO Web API (OData)</option>
                      <option value="bridge" <?php selected($opts['provider'], 'bridge'); ?>>Bridge Data Output</option>
                      <option value="simplyrets" <?php selected($opts['provider'], 'simplyrets'); ?>>SimplyRETS</option>
                    </select>
                  </td>
                </tr>
                <tr>
                  <th><label for="idx-endpoint">MLS API Endpoint URL</label></th>
                  <td><input id="idx-endpoint" name="endpoint" type="url" class="regular-text" value="<?php echo esc_attr($opts['endpoint']); ?>" placeholder="https://api.bridgedataoutput.com/api/v2/OData/..." /></td>
                </tr>
                <tr>
                  <th><label for="idx-token">Server / Bearer Token</label></th>
                  <td><input id="idx-token" name="token" type="password" class="regular-text" value="<?php echo esc_attr($opts['token']); ?>" autocomplete="off" /></td>
                </tr>
              </table>
              <p><button type="submit" name="infendo_idx_lite_save" value="1" class="button button-primary">Save Feed Settings</button></p>
            </form>
          </div>
          <div class="ss-ui-card">
            <h2>Need Help Connecting Your MLS Board? ($299 One-Time Setup)</h2>
            <p>MLS board credentials and OData field names can be tricky. If you want our team to connect your MLS feed, map your fields, and configure your initial search pages for a single flat fee, book our <strong>Done-For-You MLS Feed Setup ($299 one-time)</strong>.</p>
            <p>
              <a class="button button-primary" href="https://studio.infendo.com/idx/" target="_blank" rel="noopener">Book Done-For-You MLS Setup ($299)</a>
              <a class="button" href="https://studio.infendo.com/pricing/" target="_blank" rel="noopener">Upgrade to IDX Core Pro ($49/mo or $499 DIY Pass)</a>
            </p>
          </div>
        </div>
      </div>
    </div>
    <?php
}

add_shortcode('infendo_idx', function ($atts) {
    $atts = shortcode_atts(['view' => 'grid', 'limit' => 12, 'columns' => 3], $atts, 'infendo_idx');
    $opts = (array) get_option('infendo_idx_lite_settings', []);
    if (empty($opts['endpoint'])) {
        return '<p class="ss-idx-empty">Configure your MLS feed under WP Admin &rarr; IDX &amp; MLS Lite to display live listings.</p>';
    }
    $cached = get_transient('infendo_idx_lite_cache');
    if (!is_array($cached)) {
        $args = ['timeout' => 12, 'headers' => []];
        if (!empty($opts['token'])) {
            $args['headers']['Authorization'] = 'Bearer ' . $opts['token'];
        }
        $res = wp_remote_get($opts['endpoint'], $args);
        if (is_wp_error($res) || wp_remote_retrieve_response_code($res) >= 400) {
            return '<p class="ss-idx-empty">Unable to reach MLS feed endpoint.</p>';
        }
        $json = json_decode(wp_remote_retrieve_body($res), true);
        $cached = is_array($json['value'] ?? null) ? $json['value'] : (is_array($json['bundle'] ?? null) ? $json['bundle'] : (is_array($json) ? $json : []));
        set_transient('infendo_idx_lite_cache', array_slice($cached, 0, 24), 15 * MINUTE_IN_SECONDS);
    }
    $items = array_slice($cached, 0, max(1, (int) $atts['limit']));
    $is_list = $atts['view'] === 'list';
    $cols = max(1, min(4, (int) $atts['columns']));
    $style = $is_list ? 'display:grid;gap:14px;' : 'display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:16px;';
    $out = '<div class="ss-idx-lite-grid" style="' . esc_attr($style) . '">';
    foreach ($items as $row) {
        $price = isset($row['ListPrice']) ? '$' . number_format((float) $row['ListPrice']) : '';
        $addr  = (string) ($row['UnparsedAddress'] ?? $row['StreetName'] ?? 'MLS Listing');
        $beds  = (string) ($row['BedroomsTotal'] ?? '');
        $baths = (string) ($row['BathroomsTotalInteger'] ?? '');
        $out .= '<article style="border:1px solid #cbd5e1;border-radius:12px;padding:16px;background:#fff;color:#0f172a;">';
        if ($price) { $out .= '<strong style="font-size:1.15rem;display:block;">' . esc_html($price) . '</strong>'; }
        $out .= '<div style="margin:6px 0;font-weight:600;">' . esc_html($addr) . '</div>';
        if ($beds !== '' || $baths !== '') {
            $out .= '<div style="font-size:0.88rem;color:#475569;">' . esc_html(trim($beds . ' bd · ' . $baths . ' ba', ' ·')) . '</div>';
        }
        $out .= '</article>';
    }
    $out .= '</div>';
    return $out;
});


