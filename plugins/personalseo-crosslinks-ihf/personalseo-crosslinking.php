<?php
/**
 * Plugin Name: Personal SEO Crosslinking
 * Plugin URI: https://personalseo.com/ihf-crosslinking-plugin/
 * Description: Adds internal crosslinks (City and ZIP) inside iHomefinder / Optima Express IDX listing pages.
 * Version: 1.0.3
 * Author: Personal SEO
 * Author URI: https://www.personalseo.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires PHP: 7.4
 * Text Domain: personalseo-crosslinking
 */

if (!defined('ABSPATH')) exit;

class PSEO_Crosslinking_Lite {
  const OPT_CITY = 'pseo_crosslinking_city_links';
  const OPT_ZIP  = 'pseo_crosslinking_zip_links';
  const OPT_MISC = 'pseo_crosslinking_misc';

  public function __construct() {
    add_action('admin_menu', [$this, 'admin_menu']);
    add_action('admin_post_pseo_crosslinking_save', [$this, 'handle_save']);
    add_action('admin_post_pseo_crosslinking_update', [$this, 'handle_update']);
    add_action('admin_post_pseo_crosslinking_delete', [$this, 'handle_delete']);
    add_action('admin_post_pseo_crosslinking_save_settings', [$this, 'handle_save_settings']);
    add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend']);
  }

  public function admin_menu() {
    add_menu_page(
      'Personal SEO Crosslinking',
      'PSEO Crosslinking',
      'manage_options',
      'personalseo-crosslinking',
      [$this, 'render_page'],
      'dashicons-admin-links',
      81
    );
  }

  public function render_page() {
    if (!current_user_can('manage_options')) return;

    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'cities'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    echo '<div class="wrap">';
    $logo = plugins_url('assets/personalseo-crosslinking.png', __FILE__);
    echo '<div style="display:flex;align-items:center;gap:12px;margin:6px 0 10px;">';
    echo '<img src="' . esc_url($logo) . '" alt="Personal SEO Crosslinking" style="width:44px;height:44px;object-fit:contain;">';
    echo '<h1 style="margin:0;">Personal SEO Crosslinking</h1>';
    echo '</div>';

    // Upgrade banner (always in Lite)
    $upgrade_url = 'https://personalseo.com/ihf-crosslinking-plugin/';
    echo '<div class="notice notice-info" style="padding:14px;margin:14px 0;display:flex;gap:14px;align-items:center;">';
    echo '<div style="flex:1;">';
    echo '<div style="font-size:15px;font-weight:700;margin:0 0 4px;">Upgrade to Pro for Advanced Internal Linking</div>';
    echo '<div style="margin:0;opacity:.9;"><p style="margin:0 0 8px;">Lite includes unlimited City and ZIP code crosslinks. Pro adds County, Subdivision, Community, and School crosslinks, plus an SEO-friendly section at the bottom of listing detail pages with additional internal links to relevant real estate pages.</p><p style="margin:0;">These links help search engines discover related pages and strengthen your website\'s internal linking structure.</p></div>';
    echo '</div>';
    echo '<a class="button button-primary" href="' . esc_url($upgrade_url) . '" target="_blank" rel="noopener">Upgrade to Pro</a>';
    echo '</div>';

    if (isset($_GET['updated']) && (string)$_GET['updated'] === '1') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
    }
    if (isset($_GET['deleted']) && (string)$_GET['deleted'] === '1') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      echo '<div class="notice notice-success is-dismissible"><p>Deleted.</p></div>';
    }
    if (isset($_GET['error']) && (string)$_GET['error'] === '1') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      echo '<div class="notice notice-error"><p>Missing or invalid input.</p></div>';
    }

    $tabs = [
      'cities' => 'Cities',
      'zips' => 'ZIP Codes',
      'settings' => 'Settings',
    ];

    echo '<h2 class="nav-tab-wrapper">';
    foreach ($tabs as $slug => $label) {
      $active = ($tab === $slug) ? ' nav-tab-active' : '';
      echo '<a class="nav-tab' . esc_attr($active) . '" href="' . esc_url(admin_url('admin.php?page=personalseo-crosslinking&tab=' . $slug)) . '">' . esc_html($label) . '</a>';
    }
    echo '</h2>';

    if ($tab === 'zips') $this->render_links_tab('zips');
    elseif ($tab === 'settings') $this->render_settings_tab();
    else $this->render_links_tab('cities');

    echo '</div>';
  }

  private function render_links_tab($tab) {
    $tab = sanitize_key($tab);
    $opt = ($tab === 'zips') ? self::OPT_ZIP : self::OPT_CITY;
    $title = ($tab === 'zips') ? 'ZIP Codes' : 'Cities';
    $key_label = ($tab === 'zips') ? 'ZIP' : 'City';
    $key_placeholder = ($tab === 'zips') ? 'e.g. 95602' : 'e.g. Auburn';

    $links = $this->get_links($opt);
    ksort($links);

    echo '<h2 style="margin-top:18px;">' . esc_html($title) . '</h2>';

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:10px;align-items:center;max-width:980px;flex-wrap:wrap;">';
    echo '<input type="hidden" name="action" value="pseo_crosslinking_save">';
    echo '<input type="hidden" name="pseo_tab" value="' . esc_attr($tab) . '">';
    wp_nonce_field('pseo_crosslinking_save_' . $tab, '_pseo_nonce');

    echo '<label style="min-width:260px;">' . esc_html($key_label) . '<br>';
    echo '<input type="text" name="pseo_key" class="regular-text" placeholder="' . esc_attr($key_placeholder) . '" required></label>';

    echo '<label style="min-width:420px;flex:1;">URL<br>';
    echo '<input type="url" name="pseo_url" class="large-text" placeholder="https://example.com/page/" required></label>';

    echo '<button type="submit" class="button button-primary" style="margin-top:18px;">Add</button>';
    echo '</form>';

    echo '<hr style="margin:18px 0;">';

    echo '<table class="widefat striped">';
    echo '<thead><tr><th style="width:220px;">Key</th><th>URL</th><th style="width:220px;">Actions</th></tr></thead><tbody>';

    if (!$links) {
      echo '<tr><td colspan="3"><em>No entries yet.</em></td></tr>';
    } else {
      foreach ($links as $k => $v) {
        echo '<tr>';
        echo '<td><code>' . esc_html($k) . '</code></td>';

        echo '<td>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:8px;align-items:center;margin:0;">';
        echo '<input type="hidden" name="action" value="pseo_crosslinking_update">';
        echo '<input type="hidden" name="type" value="' . esc_attr($tab) . '">';
        echo '<input type="hidden" name="key" value="' . esc_attr($k) . '">';
        wp_nonce_field('pseo_crosslinking_update_' . $tab, '_pseo_nonce');
        echo '<input type="url" name="pseo_url" value="' . esc_attr($v) . '" class="large-text" style="max-width:680px;" required>';
        echo '<button type="submit" class="button button-primary">Save</button>';
        echo '</form>';
        echo '</td>';

        echo '<td>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline;margin:0;">';
        echo '<input type="hidden" name="action" value="pseo_crosslinking_delete">';
        echo '<input type="hidden" name="type" value="' . esc_attr($tab) . '">';
        echo '<input type="hidden" name="key" value="' . esc_attr($k) . '">';
        wp_nonce_field('pseo_crosslinking_delete_' . $tab, '_pseo_nonce');
        echo '<button type="submit" class="button button-secondary" onclick="return confirm(&quot;Delete this entry?&quot;)">Delete</button>';
        echo '</form>';
        echo '</td>';

        echo '</tr>';
      }
    }
    echo '</tbody></table>';
  }

  private function render_settings_tab() {
    $misc = $this->get_misc();

    echo '<h2 style="margin-top:18px;">Settings</h2>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="max-width:860px;">';
    echo '<input type="hidden" name="action" value="pseo_crosslinking_save_settings">';
    wp_nonce_field('pseo_crosslinking_save_settings', '_pseo_nonce');

    echo '<table class="form-table"><tbody>';

    echo '<tr><th scope="row">Enable</th><td>';
    echo '<label><input type="checkbox" name="enabled" value="1" ' . checked(!empty($misc['enabled']), true, false) . '> Enable frontend linking</label>';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label for="pseo_client_id">Client ID (optional)</label></th><td>';
    echo '<input id="pseo_client_id" type="text" name="client_id" class="regular-text" value="' . esc_attr((string)$misc['client_id']) . '">';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label for="pseo_version">IDX Version</label></th><td>';
    echo '<select id="pseo_version" name="ihf_version">';
    echo '<option value="10" ' . selected((string)$misc['ihf_version'], '10', false) . '>Version 10</option>';
    echo '<option value="9" ' . selected((string)$misc['ihf_version'], '9', false) . '>Version 9</option>';
    echo '</select>';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label for="pseo_zip_fallback_base">ZIP fallback base (optional)</label></th><td>';
    echo '<input id="pseo_zip_fallback_base" type="url" name="zip_fallback_base" class="large-text" style="max-width:640px;" value="' . esc_attr((string)$misc['zip_fallback_base']) . '" placeholder="https://example.com/zip-code-{{zip}}-homes-for-sale/">';
    echo '<p class="description">Use <code>{{zip}}</code> placeholder to build a URL for ZIPs not explicitly added.</p>';
    echo '</td></tr>';

    echo '</tbody></table>';

    echo '<p><button type="submit" class="button button-primary">Save Settings</button></p>';
    echo '</form>';
  }

  public function handle_save() {
    if (!current_user_can('manage_options')) wp_die('Not allowed');
    $tab = isset($_POST['pseo_tab']) ? sanitize_key(wp_unslash($_POST['pseo_tab'])) : 'cities';
    $redirect = admin_url('admin.php?page=personalseo-crosslinking&tab=' . $tab);

    check_admin_referer('pseo_crosslinking_save_' . $tab, '_pseo_nonce');

    $key_raw = sanitize_text_field(wp_unslash($_POST['pseo_key'] ?? ''));
    $url = $this->safe_url(wp_unslash($_POST['pseo_url'] ?? ''));

    $opt = ($tab === 'zips') ? self::OPT_ZIP : self::OPT_CITY;
    $key = ($tab === 'zips') ? $this->normalize_zip($key_raw) : $this->normalize_name($key_raw);

    if (!$key || !$url) {
      wp_safe_redirect(add_query_arg(['error' => '1'], $redirect));
      exit;
    }

    $links = $this->get_links($opt);
    $links[$key] = $url;
    update_option($opt, $links, false);

    wp_safe_redirect(add_query_arg(['updated' => '1'], $redirect));
    exit;
  }

  public function handle_update() {
    if (!current_user_can('manage_options')) wp_die('Not allowed');

    $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : 'cities';
    check_admin_referer('pseo_crosslinking_update_' . $type, '_pseo_nonce');

    $redirect = admin_url('admin.php?page=personalseo-crosslinking&tab=' . $type);

    $key_raw = sanitize_text_field(wp_unslash($_POST['key'] ?? ''));
    $url = $this->safe_url(wp_unslash($_POST['pseo_url'] ?? ''));

    $opt = ($type === 'zips') ? self::OPT_ZIP : self::OPT_CITY;
    $key = ($type === 'zips') ? $this->normalize_zip($key_raw) : $this->normalize_name($key_raw);

    if ($key && $url) {
      $links = $this->get_links($opt);
      $links[$key] = $url;
      update_option($opt, $links, false);
    }

    wp_safe_redirect(add_query_arg(['updated' => '1'], $redirect));
    exit;
  }

  public function handle_delete() {
    if (!current_user_can('manage_options')) wp_die('Not allowed');

    $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : 'cities';
    check_admin_referer('pseo_crosslinking_delete_' . $type, '_pseo_nonce');

    $redirect = admin_url('admin.php?page=personalseo-crosslinking&tab=' . $type);

    $key_raw = sanitize_text_field(wp_unslash($_POST['key'] ?? ''));
    $opt = ($type === 'zips') ? self::OPT_ZIP : self::OPT_CITY;
    $key = ($type === 'zips') ? $this->normalize_zip($key_raw) : $this->normalize_name($key_raw);

    if ($key) {
      $links = $this->get_links($opt);
      if (isset($links[$key])) {
        unset($links[$key]);
        update_option($opt, $links, false);
      }
    }

    wp_safe_redirect(add_query_arg(['deleted' => '1'], $redirect));
    exit;
  }

  public function handle_save_settings() {
    if (!current_user_can('manage_options')) wp_die('Not allowed');
    check_admin_referer('pseo_crosslinking_save_settings', '_pseo_nonce');

    $misc = $this->get_misc();
    $misc['enabled'] = !empty($_POST['enabled']) ? 1 : 0;
    $misc['client_id'] = sanitize_text_field(wp_unslash($_POST['client_id'] ?? ''));
    $misc['zip_fallback_base'] = $this->safe_url(wp_unslash($_POST['zip_fallback_base'] ?? ''));
    $v = sanitize_text_field(wp_unslash($_POST['ihf_version'] ?? '10'));
    $misc['ihf_version'] = ($v === '9') ? '9' : '10';
    update_option(self::OPT_MISC, $misc, false);

    wp_safe_redirect(add_query_arg(['updated' => '1'], admin_url('admin.php?page=personalseo-crosslinking&tab=settings')));
    exit;
  }

  public function enqueue_frontend() {
    $misc = $this->get_misc();
    if (empty($misc['enabled'])) return;

    $config = [
      'clientId' => (string)$misc['client_id'],
      'cityLinks' => $this->array_to_js_object($this->get_links(self::OPT_CITY)),
      'zipLinks' => $this->array_to_js_object($this->get_links(self::OPT_ZIP)),
      'zipFallbackBase' => (string)$misc['zip_fallback_base'],
      'ihfVersion' => ((string)$misc['ihf_version'] === '9') ? '9' : '10',
    ];

    $handle = ($config['ihfVersion'] === '9') ? 'pseo-crosslinking-lite-v9' : 'pseo-crosslinking-lite-v10';
    $src = ($config['ihfVersion'] === '9')
      ? plugins_url('assets/crosslinks-lite-v9.js', __FILE__)
      : plugins_url('assets/crosslinks-lite-v10.js', __FILE__);

    wp_register_script($handle, $src, [], '1.0.3', true);
    wp_localize_script($handle, 'IHF_CROSSLINKS_CONFIG', $config);
    wp_enqueue_script($handle);
  }

  private function get_links($opt) {
    $links = get_option($opt, []);
    return is_array($links) ? $links : [];
  }

  private function array_to_js_object($arr) {
    $obj = new stdClass();
    if (!is_array($arr)) return $obj;
    foreach ($arr as $k => $v) $obj->{(string)$k} = (string)$v;
    return $obj;
  }

  private function safe_url($url) {
    $url = trim((string)$url);
    return $url ? esc_url_raw($url) : '';
  }

  private function normalize_name($s) {
    $s = trim((string)$s);
    $s = preg_replace('/\s+/', ' ', $s);
    return strtoupper($s);
  }

  private function normalize_zip($s) {
    $s = preg_replace('/\D+/', '', (string)$s);
    return (strlen($s) === 5) ? $s : '';
  }

  private function get_misc() {
    $misc = get_option(self::OPT_MISC, []);
    if (!is_array($misc)) $misc = [];
    return array_merge([
      'enabled' => 1,
      'client_id' => '',
      'zip_fallback_base' => '',
      'ihf_version' => '10',
    ], $misc);
  }
}

new PSEO_Crosslinking_Lite();
