<?php
if (!defined('ABSPATH')) exit;

/**
 * MimaMenu Shortcode class
 * Handles the [mimamenu] shortcode output and asset loading.
 */
class MimaMenu_Shortcode {
  private static $did_assets = false;

  /** Register shortcode */
  public static function boot() {
    add_shortcode('mima_menu', [__CLASS__, 'render']);
    add_shortcode('mimamenu', [__CLASS__, 'render']);
  }

  /** Render the shortcode output */
  public static function render($atts = []) {
    $atts = shortcode_atts(['theme' => 'theme1'], $atts, 'mimamenu');
    $theme = sanitize_key( (string) $atts['theme'] );

    self::enqueue_assets($theme);

    $data = self::fetch_data();

    // Ordering assets (if enabled)
    if (class_exists('MimaMenu_Orders_Public') && isset($data['currency'])) {
      MimaMenu_Orders_Public::enqueue_front_assets($data['currency']);
    }
    $tpl  = self::template_path($theme, 'index.php');

    // Template not found error
    if (!$tpl) {
      $error_html = sprintf(
        '<div class="mimamenu-error" style="color:#b91c1c">%s</div>',
        esc_html__('Theme not found.', 'mima-menu-builder')
      );
      echo wp_kses_post($error_html);
      return;
    }

    // Render theme template safely
    ob_start();
    $EM = $data; // data for template
    include $tpl;
    $html = ob_get_clean();
    if (function_exists('ezm_powered_by_html')) {
      $html .= ezm_powered_by_html();
    } else {
      $html .= '<div class="mimamebu-powered-by">' . esc_html__('Menu powered by', 'mima-menu-builder') . ' <a href="' . esc_url('https://wordpress.org/plugins/mima-menu-builder/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Mima Menu Builder', 'mima-menu-builder') . '</a></div>';
    }
    return wp_kses_post($html);
  }

  /* ---------- Path and URL helpers ---------- */

  private static function root_dir() {
    // From /public/shortcodes/shortcode.php → plugin root
    return dirname(dirname(dirname(__FILE__)));
  }

  private static function theme_dir($theme) {
    return self::root_dir() . '/themes/' . sanitize_key($theme);
  }

  private static function template_path($theme, $file) {
    $p = self::theme_dir($theme) . '/' . ltrim($file, '/');
    return file_exists($p) ? $p : '';
  }

  private static function theme_url($theme) {
    // Build full URL to /themes/<theme>/
    return plugins_url('../../themes/' . sanitize_key($theme) . '/', __FILE__);
  }

  /* ---------- Assets ---------- */

  private static function enqueue_assets($theme) {
    if (self::$did_assets) return;
    self::$did_assets = true;

    $base = self::theme_url($theme);
    $theme_css_path = __DIR__ . '/themes/' . $theme . '/style.css';
    $theme_js_path  = __DIR__ . '/themes/' . $theme . '/script.js';

    wp_enqueue_style('mimamenu-' . sanitize_key($theme), $base . 'style.css', [], file_exists($theme_css_path) ? filemtime($theme_css_path) : MIMAMENU_VER);
    wp_enqueue_script('mimamenu-' . sanitize_key($theme), $base . 'script.js', [], file_exists($theme_js_path) ? filemtime($theme_js_path) : MIMAMENU_VER, true);
  }

  /* ---------- Data ---------- */

  private static function fetch_data() {
    global $wpdb;
    $tbl_cat   = $wpdb->prefix . 'mimamenu_categories';
    $tbl_items = $wpdb->prefix . 'mimamenu_items';
    $tbl_cat_sql   = esc_sql( $tbl_cat );
    $tbl_items_sql = esc_sql( $tbl_items );

    // Load active languages and currencies
    $langs = get_option('mimamenu_active_languages', ['en']);
    if (!is_array($langs) || !$langs) $langs = ['en'];
    $def = strtolower($langs[0]);

    $currs = get_option('mimamenu_active_currencies', ['USD']);
    if (!is_array($currs) || !$currs) $currs = ['USD'];
    $defCur = strtoupper($currs[0]);

    $tbl_cat_sql = esc_sql( $tbl_cat );
    $tbl_items_sql = esc_sql( $tbl_items );

    // Categories (ordered by ID)
    $cats = wp_cache_get( 'public_categories_all', 'mimamenu' );
    if ( false === $cats ) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
      $cats = $wpdb->get_results("SELECT * FROM `$tbl_cat_sql` ORDER BY id ASC");
      wp_cache_set( 'public_categories_all', $cats, 'mimamenu', 60 );
    }
    $categories = [];
    foreach ($cats as $c) {
      $name = self::localized($c, $def, ['name', 'title', 'label']);
      $categories[] = [
        'id'    => (int) $c->id,
        'slug'  => 'cat' . (int) $c->id,
        'name'  => $name ?: 'Category #' . $c->id,
        'image' => !empty($c->image) ? esc_url_raw($c->image) : '',
        'count' => 0,
      ];
    }

    // Items (ordered by custom order or ID)
    $items = wp_cache_get( 'public_items_all', 'mimamenu' );
    if ( false === $items ) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
      $items = $wpdb->get_results("SELECT * FROM `$tbl_items_sql` ORDER BY CASE WHEN item_order IS NULL OR item_order <= 0 OR item_order >= 9999 THEN id ELSE item_order END ASC, id ASC");
      wp_cache_set( 'public_items_all', $items, 'mimamenu', 60 );
    }
    $byCat = [];
    foreach ($items as $it) {
      $cid   = (int) $it->cat_id;
      $title = self::localized($it, $def, ['name', 'title', 'label']) ?: 'Item';
      $desc  = self::localized($it, $def, ['desc', 'description']) ?: '';
      $img   = !empty($it->image) ? esc_url_raw($it->image) : '';
      $price = self::price_in_currency($it->price, $defCur, $it);
      $best  = !empty($it->best_seller);

      $byCat[$cid][] = [
        'title' => $title,
        'desc'  => $desc,
        'img'   => $img,
        'price' => $price,
        'best'  => $best,
      ];
    }

    // Add item counts and fallback images
    foreach ($categories as &$c) {
      $list = $byCat[$c['id']] ?? [];
      $c['count'] = count($list);
      if (!$c['image'] && $list) {
        $c['image'] = $list[0]['img'];
      }
    }

    return [
      'categories'      => $categories,
      'itemsByCat'      => $byCat,
      'defaultCurrency' => $defCur,
    ];
  }

  /* ---------- Helpers ---------- */

  private static function localized($row, $lang, $bases) {
    $props = is_object($row) ? get_object_vars($row) : (array) $row;

    // JSON-based names (optional)
    if (!empty($props['names'])) {
      $jn = json_decode($props['names'], true);
      if (is_array($jn)) {
        if (!empty($jn[$lang])) return $jn[$lang];
        $f = reset($jn);
        if ($f) return $f;
      }
    }

    foreach ($bases as $b) {
      foreach (["{$b}_{$lang}", "{$lang}_{$b}", "{$b}_en"] as $k) {
        if (!empty($props[$k])) return $props[$k];
      }
    }

    foreach ($props as $k => $v) {
      if (is_string($v) && preg_match('/^(name|title|label|desc|description)_/i', $k) && trim($v) !== '') {
        return $v;
      }
    }

    return '';
  }

  private static function price_in_currency($priceField, $cur, $row) {
    // Price stored as JSON
    if (is_string($priceField) && $priceField !== '') {
      $tmp = json_decode($priceField, true);
      if (is_array($tmp)) {
        $upper = array_change_key_case($tmp, CASE_UPPER);
        if (isset($upper[$cur])) {
          return $cur . ' ' . number_format((float) $upper[$cur], 2);
        }
      }
    }

    // Legacy: price_qr / price_usd
    $prop = 'price_' . strtolower($cur);
    if (isset($row->$prop) && is_numeric($row->$prop)) {
      return $cur . ' ' . number_format((float) $row->$prop, 2);
    }

    // Fallback: single numeric price
    if (is_numeric($priceField)) {
      return $cur . ' ' . number_format((float) $priceField, 2);
    }

    return '';
  }
}

MimaMenu_Shortcode::boot();
