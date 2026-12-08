<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once plugin_dir_path( __DIR__ ) . 'includes/frontend-i18n.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/* -------- Active theme helpers -------- */

if (!function_exists('ezm_get_active_theme')) {
  function ezm_get_active_theme(): string {
    return 'theme1';
  }
}

if (!function_exists('ezm_get_theme_cache_version')) {
  function ezm_get_theme_cache_version(): string {
    $version = (string) get_option('mimamenu_theme_cache_version', '');
    return $version !== '' ? $version : (defined('MIMAMENU_VER') ? MIMAMENU_VER : '1.0.0');
  }
}

if (!function_exists('ezm_bump_theme_cache_version')) {
  function ezm_bump_theme_cache_version(): string {
    $version = (string) time();
    update_option('mimamenu_theme_cache_version', $version, false);
    return $version;
  }
}

if (!function_exists('ezm_set_active_theme')) {
  function ezm_set_active_theme(string $slug): string {
    update_option('mimamenu_active_theme', 'theme1', false);
    update_option('mimamenu_front_theme', 'theme1', false);
    ezm_bump_theme_cache_version();
    return 'theme1';
  }
}

/* -------- Paths (filesystem + public URL) -------- */

if (!function_exists('ezm_theme_paths')) {
  function ezm_theme_paths(string $theme): array {
    $base = plugin_dir_path(__DIR__) . 'public/themes/' . $theme . '/';
    $url  = plugin_dir_url(__DIR__)  . 'public/themes/' . $theme . '/';
    return [$base, $url];
  }
}

/* -------- Enqueue theme assets (+ idle screensaver) -------- */

if (!function_exists('ezm_enqueue_theme_assets')) {
  function ezm_enqueue_theme_assets(string $theme): void {
    static $done = [];
    if (isset($done[$theme])) return;
    $done[$theme] = true;

    list($base, $url) = ezm_theme_paths($theme);

    // Base assets
    $css = $base . 'style.css';
    $js  = $base . 'script.js';
    if (file_exists($css)) {
      wp_enqueue_style('mimamenu-'.$theme.'-css', $url.'style.css', [], filemtime($css) . '-' . ezm_get_theme_cache_version());
      if (function_exists('ezm_powered_by_css')) {
        wp_add_inline_style('mimamenu-'.$theme.'-css', ezm_powered_by_css());
      }
      if (function_exists('mimamenu_get_theme_customizer_inline_css')) {
        wp_add_inline_style('mimamenu-'.$theme.'-css', mimamenu_get_theme_customizer_inline_css());
      }
    }
    if (file_exists($js)) {
      // load in head to avoid missing wp_footer/defer issues
      wp_enqueue_script('mimamenu-'.$theme.'-js', $url.'script.js', [], filemtime($js) . '-' . ezm_get_theme_cache_version(), false);

      $ezm_front_lang = mimamenu_get_current_frontend_lang();
      $ezm_front_i18n = mimamenu_frontend_i18n_labels($ezm_front_lang);
      $ezm_front_i18n_map = function_exists('mimamenu_frontend_i18n_all_labels') ? mimamenu_frontend_i18n_all_labels() : array();
      wp_add_inline_script(
        'mimamenu-'.$theme.'-js',
        'window.MimaMenuActiveLang=' . wp_json_encode($ezm_front_lang) . ';window.MimaMenuI18n=' . wp_json_encode($ezm_front_i18n) . ';window.MimaMenuI18nMap=' . wp_json_encode($ezm_front_i18n_map) . ';',
        'before'
      );

      // Pass local Leaflet asset URLs to the address picker without using external CDNs.
      wp_add_inline_script(
        'mimamenu-'.$theme.'-js',
        'window.MimaMenuLeaflet=window.MimaMenuLeaflet||{css_url:' . wp_json_encode(plugin_dir_url(__DIR__) . 'assets/vendor/leaflet/leaflet.css') . ',js_url:' . wp_json_encode(plugin_dir_url(__DIR__) . 'assets/vendor/leaflet/leaflet.js') . '};',
        'before'
      );
    }

    // Idle screensaver (file-based, safe names)
    $idle_css_fs = $base . 'idle.css';
    $idle_js_fs  = $base . 'idle.js';

    if (file_exists($idle_css_fs)) {
      wp_enqueue_style('mimamenu-'.$theme.'-idle', $url.'idle.css', ['mimamenu-'.$theme.'-css'], filemtime($idle_css_fs));
    }

    if (file_exists($idle_js_fs)) {
      // load in head to bypass footer/optimizer traps
      wp_enqueue_script('mimamenu-'.$theme.'-idle', $url.'idle.js', [], filemtime($idle_js_fs), false);

      // Config: timeout (minutes → ms). 0 disables.
      $min = intval(get_option('ezm_ss_timeout_min', 5));
      $ms  = ($min <= 0) ? 0 : ($min * 60 * 1000);
      if (defined('WP_DEBUG') && WP_DEBUG) $ms = 10000; // 10s for dev

      // Expose before script runs
      wp_add_inline_script('mimamenu-'.$theme.'-idle', 'window.EZM_SS_TIMEOUT='.$ms.';', 'before');
    }
  }
}



/* -------- Powered by footer -------- */

if (!function_exists('ezm_powered_by_html')) {
  function ezm_powered_by_html(): string {
    $url = 'https://wordpress.org/plugins/mima-menu-builder/';
    return '<div class="mimamebu-powered-by" aria-label="' . esc_attr__('Menu powered by Mima Menu Builder', 'mima-menu-builder') . '">' .
      esc_html__('Menu powered by', 'mima-menu-builder') . ' ' .
      '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Mima Menu Builder', 'mima-menu-builder') . '</a>' .
      '</div>';
  }
}

if (!function_exists('ezm_powered_by_css')) {
  function ezm_powered_by_css(): string {
    return '.mimamebu-powered-by{box-sizing:border-box;width:100%;margin:22px auto 8px;padding:12px 12px;text-align:center;font-size:12px;line-height:1.5;color:#9ca3af;letter-spacing:.01em}.mimamebu-powered-by a{color:#6b7280;text-decoration:none;font-weight:700;transition:color .18s ease, text-decoration-color .18s ease}.mimamebu-powered-by a:hover,.mimamebu-powered-by a:focus{color:#111827;text-decoration:underline;text-underline-offset:3px}.mimamebu-powered-by a:focus{outline:2px solid rgba(37,99,235,.28);outline-offset:3px;border-radius:4px}[dir="rtl"] .mimamebu-powered-by{direction:rtl}';
  }
}

/* -------- Data builder (langs, currencies, cats, items) -------- */

if (!function_exists('ezm_fetch_menu_data')) {
  function ezm_fetch_menu_data($menu_id = 0): array {
    global $wpdb;
    $items_table = $wpdb->prefix . 'mimamenu_items';
    $cat_table   = $wpdb->prefix . 'mimamenu_categories';
    $menus_table = $wpdb->prefix . 'mimamenu_menus';
    $links_table = $wpdb->prefix . 'mimamenu_menu_items';
    $menu_id     = absint($menu_id);

    // Active languages (lowercase)
    $active_languages = get_option('mimamenu_active_languages', ['en']);
    if (is_string($active_languages)) {
      $active_languages = preg_split('/[,\s]+/', $active_languages, -1, PREG_SPLIT_NO_EMPTY);
    }
    $active_languages = array_values(array_map('strtolower', (array)$active_languages));
    if (!$active_languages) $active_languages = ['en'];

    // Active currencies (UPPERCASE)
    $active_currencies = get_option('mimamenu_active_currencies', ['USD']);
    if (is_string($active_currencies)) {
      $active_currencies = preg_split('/[,\s]+/', $active_currencies, -1, PREG_SPLIT_NO_EMPTY);
    }
    $active_currencies = array_values(array_map('strtoupper', (array)$active_currencies));
    if (!$active_currencies) $active_currencies = ['USD'];

    // Selected via URL if valid
    $req_lang = isset($_GET['lang']) ? strtolower(sanitize_text_field(wp_unslash($_GET['lang']))) : '';
    if ($req_lang === '' && isset($_COOKIE['mimamenu_lang'])) {
      $req_lang = strtolower(sanitize_text_field(wp_unslash($_COOKIE['mimamenu_lang'])));
    }
    $lang     = in_array($req_lang, $active_languages, true) ? $req_lang : $active_languages[0];

    $req_cur  = isset($_GET['cur']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['cur']))) : '';
    if ($req_cur === '' && isset($_COOKIE['mimamenu_cur'])) {
      $req_cur = strtoupper(sanitize_text_field(wp_unslash($_COOKIE['mimamenu_cur'])));
    }
    $currency = in_array($req_cur, $active_currencies, true) ? $req_cur : $active_currencies[0];

    // RTL set
    $rtl_langs = ['ar','fa','ur','he','ku','ps'];
    $is_rtl = in_array($lang, $rtl_langs, true);

    // Categories (respect availability column if exists)
    $has_av_col = (bool) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND COLUMN_NAME='available'",
        DB_NAME, $cat_table
      )
    );

    $cat_table = preg_replace('/[^a-zA-Z0-9_]/', '', $cat_table);
    $cat_sql  = "SELECT * FROM `$cat_table`";
    if ($has_av_col) $cat_sql .= " WHERE available=1";
    $cat_sql .= " ORDER BY category_order ASC, id ASC";

    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    $cats = $wpdb->get_results($cat_sql);


    // Items (only available). When a menu is selected, show only items assigned to that menu.
    $items_table_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $items_table);
    $links_table_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $links_table);

    if ($menu_id > 0) {
      $items = $wpdb->get_results(
        $wpdb->prepare(
          "SELECT i.*
             FROM `$items_table_safe` i
             INNER JOIN `$links_table_safe` mi ON mi.item_id = i.id
            WHERE i.available=1 AND mi.menu_id=%d
            ORDER BY CASE WHEN mi.sort_order IS NULL OR mi.sort_order <= 0 THEN i.item_order ELSE mi.sort_order END ASC,
                     CASE WHEN i.item_order IS NULL OR i.item_order <= 0 OR i.item_order >= 9999 THEN i.id ELSE i.item_order END ASC,
                     i.id ASC",
          $menu_id
        )
      );
    } else {
      $items = $wpdb->get_results("SELECT * FROM `$items_table_safe` WHERE available=1 ORDER BY CASE WHEN item_order IS NULL OR item_order <= 0 OR item_order >= 9999 THEN id ELSE item_order END ASC, id ASC");
    }

    // Localized category names
    $cat_names = [];
    foreach ($cats as $c) {
      $cat_names[$c->id] = $c->{'name_'.$lang} ?? ($c->name_en ?? ('Category #'.$c->id));
    }

    // Group items per cat + compute price text
    $items_by_cat = [];
    foreach ($items as $it) {
      $it->display_name = $it->{'name_'.$lang} ?? ($it->name_en ?? 'Item');
      $it->display_desc = $it->{'desc_'.$lang} ?? ($it->desc_en ?? '');

      $val = null;
      if (!empty($it->price)) {
        $decoded = json_decode($it->price, true);
        if (is_array($decoded)) {
          $up = array_change_key_case($decoded, CASE_UPPER);
          if (isset($up[$currency])) $val = (float)$up[$currency];
        } elseif (is_numeric($it->price)) {
          $val = (float)$it->price;
        }
      }
      if ($val === null) {
        $legacy = 'price_'.strtolower($currency);
        if (isset($it->$legacy) && is_numeric($it->$legacy)) $val = (float)$it->$legacy;
      }

      $it->price_value = $val;
      $it->price_text  = ($val !== null) ? ($currency.' '.number_format($val, 2)) : '—';
      if (!isset($it->image))       $it->image = $it->img ?? '';
      if (!isset($it->best_seller)) $it->best_seller = 0;

      $items_by_cat[$it->cat_id][] = $it;
    }

    if ($menu_id > 0) {
      $used_cat_ids = array_map('intval', array_keys($items_by_cat));
      $cats = array_values(array_filter((array) $cats, function($cat) use ($used_cat_ids) {
        return in_array((int) $cat->id, $used_cat_ids, true);
      }));
    }

    return [
      'menu_id'           => $menu_id,
      'lang'              => $lang,
      'currency'          => $currency,
      'active_languages'  => $active_languages,
      'active_currencies' => $active_currencies,
      'is_rtl'            => $is_rtl,
      'cats'              => $cats,
      'cat_names'         => $cat_names,
      'items_by_cat'      => $items_by_cat,
    ];
  }
}

/* -------- Render selected theme file -------- */

if (!function_exists('ezm_render_theme')) {
  function ezm_render_theme(string $theme, array $data): string {
    list($base,) = ezm_theme_paths($theme);
    $file = $base . 'index.php';
    if (!file_exists($file)) {
      list($base,) = ezm_theme_paths('theme1');
      $file = $base . 'index.php';
    }
    ob_start();
    extract($data, EXTR_SKIP);
    include $file;
    if (function_exists('ezm_powered_by_html')) {
      echo wp_kses_post(ezm_powered_by_html());
    }
    return ob_get_clean();
  }
}
