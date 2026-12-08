<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table names are built from $wpdb->prefix and sanitized ID lists.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
/*
 * Expected from loader:
 * $cats, $items_by_cat, $cat_names
 * $lang, $currency, $active_languages, $active_currencies, $is_rtl
 *
 * IMPORTANT:
 * - On this page, currency switching is done by reloading the page with ?cur=...
 *   (see your JS: updateURL()).
 * - So PHP MUST render the correct price for the selected $currency.
 *
 * We'll reconstruct price selection here using the SAME logic the admin page used.
 * That means:
 *   - columns in DB look like price_QAR, price_QR, price_USD, price_AED ... (UPPERCASE)
 *   - there may also be a generic `price` column for the first active currency.
 *   - QAR/QR and SAR/SR are aliases.
 */

/* ===== currency helpers copied from admin side ===== */

// Ordering
// Use the shared helper when available to avoid any mismatch between theme and core settings parsing.
$ordering_enabled = false;
if (class_exists('MimaMenu_Orders_Public')) {
    $ordering_enabled = MimaMenu_Orders_Public::is_enabled();
} else {
    $ordering_settings = get_option('mimamenu_ordering_settings', []);
    $ordering_enabled = (is_array($ordering_settings) && !empty($ordering_settings['enabled']));
}

// Ensure ordering/cart assets are always enqueued when ordering is enabled.
// (Some page builders can interfere with enqueue timing; calling it here keeps frontend stable.)
if ($ordering_enabled && class_exists('MimaMenu_Orders_Public')) {
    MimaMenu_Orders_Public::enqueue_front_assets(isset($currency) ? (string) $currency : '');
}

// Front-end hint: pre-detect items that have assigned add-on groups.
// Canonical source: mimamenu_item_addons.addon_id = add-on GROUP ID.
$ezm_items_with_addons = [];
if ($ordering_enabled) {
    global $wpdb;
    $tbl_links       = $wpdb->prefix . 'mimamenu_item_addons';
    $tbl_addon_items = $wpdb->prefix . 'mimamenu_addon_items';
    $tbl_groups      = $wpdb->prefix . 'mimamenu_addon_groups';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
    $addon_group_rows = $wpdb->get_col(
        "SELECT DISTINCT ia.item_id
         FROM {$tbl_links} ia
         INNER JOIN {$tbl_groups} ag ON ag.id = ia.addon_id
         INNER JOIN {$tbl_addon_items} ai ON ai.group_id = ag.id
         WHERE (ai.available IS NULL OR ai.available = 1)
           AND (ag.available IS NULL OR ag.available = 1)"
    );

    foreach ((array) $addon_group_rows as $linked_item_id) {
        $ezm_items_with_addons[absint($linked_item_id)] = true;
    }
}

// Front-end preloaded add-on map.
// This is a safety layer for pages rendered inside an iframe or by page builders where the
// localized AJAX config may not be available at the exact moment the Add button is clicked.
// It prevents add-on items from opening an empty modal or being added directly to the cart.
$ezm_front_addons_map = [];
if ($ordering_enabled && !empty($ezm_items_with_addons)) {
    global $wpdb;
    $tbl_links       = $wpdb->prefix . 'mimamenu_item_addons';
    $tbl_addon_items = $wpdb->prefix . 'mimamenu_addon_items';
    $tbl_groups      = $wpdb->prefix . 'mimamenu_addon_groups';

    $ezm_pick_name = function($raw) use ($lang) {
        $raw = is_string($raw) ? $raw : '';
        if ($raw === '') {
            return '';
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $keys = [];
            if (!empty($lang)) {
                $keys[] = strtolower(substr((string) $lang, 0, 2));
            }
            $keys = array_merge($keys, ['en', 'ar', 'fa']);
            foreach ($keys as $key) {
                if (isset($decoded[$key]) && $decoded[$key] !== '') {
                    return (string) $decoded[$key];
                }
            }
            foreach ($decoded as $value) {
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
            return '';
        }
        return $raw;
    };

    $ezm_addon_price = function($row) use ($currency) {
        $currency = strtoupper((string) $currency);
        $price = 0.0;
        if (isset($row->price) && $row->price !== '') {
            $decoded = json_decode((string) $row->price, true);
            if (is_array($decoded)) {
                $upper = array_change_key_case($decoded, CASE_UPPER);
                if (isset($upper[$currency])) {
                    $price = (float) $upper[$currency];
                } elseif ($currency === 'QAR' && isset($upper['QR'])) {
                    $price = (float) $upper['QR'];
                }
            } elseif (is_numeric($row->price)) {
                $price = (float) $row->price;
            }
        }
        foreach (array_unique(['price_' . $currency, 'price_' . strtolower($currency), $currency === 'QAR' ? 'price_QR' : '', $currency === 'QAR' ? 'price_qr' : '']) as $col) {
            if ($col && isset($row->$col) && is_numeric($row->$col)) {
                $price = (float) $row->$col;
                break;
            }
        }
        return $price;
    };

    $item_ids_sql = implode(',', array_map('absint', array_keys($ezm_items_with_addons)));
    if ($item_ids_sql !== '') {
        // Canonical structure: item_addons.addon_id = add-on GROUP ID.
        // Only groups explicitly assigned to the item are loaded; all active options inside those groups are shown.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $rows_to_process = $wpdb->get_results(
            "SELECT ia.item_id, ai.id AS option_id, ai.names AS option_names, ai.price, ag.id AS group_id, ag.names AS group_names, ag.min_choice, ag.max_choice, ag.group_order, ai.sort_order
             FROM {$tbl_links} ia
             INNER JOIN {$tbl_groups} ag ON ag.id = ia.addon_id
             INNER JOIN {$tbl_addon_items} ai ON ai.group_id = ag.id
             WHERE ia.item_id IN ({$item_ids_sql})
               AND (ai.available IS NULL OR ai.available = 1)
               AND (ag.available IS NULL OR ag.available = 1)
             ORDER BY ia.item_id ASC, ag.group_order ASC, ai.sort_order ASC, ai.id ASC"
        );

        $seen_options = [];
        foreach ($rows_to_process as $row) {
            $item_ref = isset($row->item_id) ? absint($row->item_id) : 0;
            $gid      = isset($row->group_id) ? absint($row->group_id) : 0;
            $oid      = isset($row->option_id) ? absint($row->option_id) : 0;
            if (!$item_ref || !$gid || !$oid) {
                continue;
            }
            $seen_key = $item_ref . ':' . $gid . ':' . $oid;
            if (isset($seen_options[$seen_key])) {
                continue;
            }
            $seen_options[$seen_key] = true;

            if (!isset($ezm_front_addons_map[$item_ref])) {
                $ezm_front_addons_map[$item_ref] = ['groups' => []];
            }
            if (!isset($ezm_front_addons_map[$item_ref]['groups'][$gid])) {
                $min = isset($row->min_choice) ? max(0, absint($row->min_choice)) : 0;
                $max = isset($row->max_choice) ? max(0, absint($row->max_choice)) : 1;
                if ($max > 0 && $max < $min) {
                    $max = $min;
                }
                $ezm_front_addons_map[$item_ref]['groups'][$gid] = [
                    'id'    => $gid,
                    'name'  => sanitize_text_field($ezm_pick_name((string) $row->group_names) ?: (function_exists('mimamenu_frontend_label') ? mimamenu_frontend_label('addOns', $lang) : 'Add-ons')),
                    'min'   => $min,
                    'max'   => $max,
                    'items' => [],
                ];
            }

            $ezm_front_addons_map[$item_ref]['groups'][$gid]['items'][] = [
                'id'    => $oid,
                'name'  => sanitize_text_field($ezm_pick_name((string) $row->option_names) ?: (function_exists('mimamenu_frontend_label') ? mimamenu_frontend_label('option', $lang) : 'Option')),
                'price' => $ezm_addon_price($row),
            ];
        }

        foreach ($ezm_front_addons_map as $item_ref => $data) {
            $ezm_front_addons_map[$item_ref]['groups'] = array_values($data['groups']);
        }
    }
}

?>
<script>
window.MimaMenuTheme1OrderingEnabled = <?php echo $ordering_enabled ? 'true' : 'false'; ?>;
window.MimaMenuActiveLang = <?php echo wp_json_encode(strtolower(substr((string) $lang, 0, 2))); ?>;
window.MimaMenuI18n = <?php echo wp_json_encode(function_exists('mimamenu_frontend_i18n_labels') ? mimamenu_frontend_i18n_labels($lang) : array('lang' => $lang)); ?>;
window.MimaMenuI18nMap = <?php echo wp_json_encode(function_exists('mimamenu_frontend_i18n_all_labels') ? mimamenu_frontend_i18n_all_labels($active_languages) : array()); ?>;
window.MimaMenuTheme1AddonsMap = <?php echo wp_json_encode($ezm_front_addons_map); ?>;
</script>
<?php
if (!$ordering_enabled) {
    // Safety cleanup:
    // If ordering was previously enabled, orders.js injects the cart UI into the TOP window.
    // When ordering is disabled we must ensure any leftover injected elements are removed.
    add_action('wp_footer', function(){
        ?>
        <script>
        (function(){
          try {
            var w = window.top || window;
            var d = w.document;
            var ids = ['ezm-cart-fab-host','ezm-drawer','ezm-drawer-backdrop','ezm-toast-host','ezm-orders-host-style'];
            ids.forEach(function(id){
              var el = d.getElementById(id);
              if (el && el.parentNode) el.parentNode.removeChild(el);
            });
            // Remove any legacy class-based cart elements as well
            var kill = d.querySelectorAll('.ezm-cart-fab, #ezm-cart-fab, #ezm-cart, .ezm-cart, .ezm-toast, .ezm-toast-wrap');
            Array.prototype.slice.call(kill).forEach(function(el){
              if (el && el.parentNode) el.parentNode.removeChild(el);
            });
          } catch(e) {}
        })();
        </script>
        <?php
    }, 99);
}

/**
 * Normalize currency code to canonical form.
 * Example: "QR" -> "QAR", "QAR" -> "QAR", "SR" -> "SAR"
 */
function ezm_canon_cur_front($cur){
  $u = strtoupper(trim((string)$cur));
  $m = [
    'QR'  => 'QAR',
    'QAR' => 'QAR',
    'SR'  => 'SAR',
    'SAR' => 'SAR',
  ];
  return $m[$u] ?? $u;
}

/**
 * Return possible aliases for this currency.
 * Example: "QAR" => ["QAR","QR"], "SAR" => ["SAR","SR"], "USD" => ["USD"]
 * We use this to probe multiple column names.
 */
function ezm_cur_aliases_front($cur){
  $c = ezm_canon_cur_front($cur);
  $a = [$c];
  if ($c === 'QAR') $a[] = 'QR';
  if ($c === 'SAR') $a[] = 'SR';
  return array_values(array_unique($a));
}

/* ===== existing helpers from your original template ===== */

$availableCats = array_filter($cats, function($c) use ($items_by_cat){
  return !empty($items_by_cat[$c->id] ?? []);
});

/* i18n: items label (singular/plural) */
function ezm_items_label($lang, $count){
  $L = strtolower($lang);
  $map = [
    'en' => ['item','items'],
    'ar' => ['عنصر','عناصر'],
    'fa' => ['مورد','موارد'],
    'he' => ['פריט','פריטים'],
    'ur' => ['آئٹم','آئٹمز'],
    'ku' => ['بابەت','بابەتەکان'],
    'ps' => ['ټوکه','توکي'],
    'tr' => ['öğe','öğeler'],
    'ru' => ['позиция','позиции'],
    'fr' => ['article','articles'],
    'de' => ['Artikel','Artikel'],
    'it' => ['articolo','articoli'],
    'es' => ['artículo','artículos'],
  ];
  $pair = $map[$L] ?? ['item','items'];
  return ($count == 1) ? $pair[0] : $pair[1];
}

/* language label for dropdown */
function ezm_lang_label($code){
  $map = [
    'en'=>'English','ar'=>'العربية','fa'=>'فارسی','he'=>'עברית',
    'ur'=>'اردو','ku'=>'Kurdî','ps'=>'پښتو','tr'=>'Türkçe',
    'ru'=>'Русский','fr'=>'Français','de'=>'Deutsch','it'=>'Italiano','es'=>'Español'
  ];
  $c = strtolower($code);
  return $map[$c] ?? strtoupper($code);
}

/* "All" pill text */
function ezm_label_all($lang){
  if (function_exists('mimamenu_frontend_label')) {
    return mimamenu_frontend_label('all', $lang);
  }
  return 'All';
}

/* bestseller badge text */
function ezm_best_seller_label($lang){
  if (function_exists('mimamenu_get_theme_customizer_request_settings')) {
    $settings = mimamenu_get_theme_customizer_request_settings();
    if (!empty($settings['badge']['badge_text']) && is_string($settings['badge']['badge_text'])) {
      return $settings['badge']['badge_text'];
    }
  }
  if (function_exists('mimamenu_frontend_label')) {
    return mimamenu_frontend_label('bestSeller', $lang);
  }
  return 'BEST SELLER';
}

/*
 * IMPORTANT:
 * $currency is passed in (based on ?cur=... in URL).
 * But we normalize it to canonical form just like admin does.
 */
$currency_canon = ezm_canon_cur_front($currency);

$ezm_theme_customizer_settings = function_exists('mimamenu_get_theme_customizer_request_settings') ? mimamenu_get_theme_customizer_request_settings() : (function_exists('mimamenu_get_theme_customizer_settings') ? mimamenu_get_theme_customizer_settings() : []);
$ezm_top_controls = function_exists('mimamenu_theme_customizer_sanitize_top_controls') ? mimamenu_theme_customizer_sanitize_top_controls($ezm_theme_customizer_settings['top_controls'] ?? []) : ['language_selector' => 'auto', 'currency_selector' => 'auto'];
$ezm_language_count = count(array_filter((array) $active_languages));
$ezm_currency_count = count(array_unique(array_map('ezm_canon_cur_front', (array) $active_currencies)));
$ezm_language_mode = $ezm_top_controls['language_selector'] ?? 'auto';
$ezm_currency_mode = $ezm_top_controls['currency_selector'] ?? 'auto';
$ezm_language_hidden = $ezm_language_mode === 'hide' || ($ezm_language_mode === 'auto' && $ezm_language_count <= 1);
$ezm_currency_hidden = $ezm_currency_mode === 'hide' || ($ezm_currency_mode === 'auto' && $ezm_currency_count <= 1);

?>
<div class="tm1-wrap tm1-host-auto<?php echo $is_rtl ? ' is-rtl' : ''; ?>" id="tm1-root" data-ezm-lang="<?php echo esc_attr(strtolower(substr((string) $lang, 0, 2))); ?>" data-ezm-cur="<?php echo esc_attr(strtoupper((string) $currency_canon)); ?>" <?php echo $is_rtl ? 'dir="rtl"' : 'dir="ltr"'; ?>>

  <!-- toolbar -->
  <div class="tm1-toolbar<?php echo ($ezm_language_hidden && $ezm_currency_hidden) ? ' is-hidden' : ''; ?>" aria-label="Preferences">
    <div class="tm1-sel tm1-lang-control<?php echo $ezm_language_hidden ? ' is-control-hidden' : ''; ?>" data-pref-control="lang">
      <button type="button" class="tm1-pref-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="<?php echo esc_attr__('Language', 'mima-menu-builder'); ?>">
        <span class="tm1-ico" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 2a10 10 0 100 20 10 10 0 000-20Zm7.93 9h-3.16a15.6 15.6 0 00-1.23-5.01A8.03 8.03 0 0119.93 11ZM12 4c.8 1.13 1.82 3.23 2.16 7H9.84C10.18 7.23 11.2 5.13 12 4ZM4.07 13h3.16c.27 1.8.78 3.5 1.23 5.01A8.03 8.03 0 014.07 13Zm3.16-2H4.07A8.03 8.03 0 018.46 5.99C7.99 7.5 7.49 9.2 7.23 11ZM12 20c-.8-1.13-1.82-3.23-2.16-7h4.32C13.82 16.77 12.8 18.87 12 20Zm3.24-1.99c.45-1.51.96-3.21 1.23-5.01h3.16a8.03 8.03 0 01-4.39 5.01Z"/></svg>
        </span>
        <span class="tm1-pref-text" data-pref-text-for="tm1-lang"><?php echo esc_html(ezm_lang_label($lang)); ?></span>
        <span class="tm1-caret" aria-hidden="true">▾</span>
      </button>
      <select id="tm1-lang" class="tm1-native-state" aria-hidden="true" tabindex="-1">
        <?php foreach ($active_languages as $ln): ?>
          <option value="<?php echo esc_attr($ln); ?>" <?php selected(strtolower($lang), strtolower($ln)); ?>>
            <?php echo esc_html(ezm_lang_label($ln)); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="tm1-pref-menu" role="listbox" aria-label="<?php echo esc_attr__('Language', 'mima-menu-builder'); ?>" hidden>
        <?php foreach ($active_languages as $ln): ?>
          <button type="button" class="tm1-pref-option" role="option" data-pref-param="lang" data-pref-value="<?php echo esc_attr($ln); ?>" <?php echo strtolower($lang) === strtolower($ln) ? 'aria-selected="true"' : 'aria-selected="false"'; ?>>
            <?php echo esc_html(ezm_lang_label($ln)); ?>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="tm1-sel tm1-currency-control<?php echo $ezm_currency_hidden ? ' is-control-hidden' : ''; ?>" data-pref-control="cur">
      <button type="button" class="tm1-pref-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="<?php echo esc_attr__('Currency', 'mima-menu-builder'); ?>">
        <span class="tm1-ico" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 3a1 1 0 011 1v1a5 5 0 015 5h-2a3 3 0 00-3-3v4.5h2a3.5 3.5 0 010 7H13v1a1 1 0 11-2 0v-1a5 5 0 01-5-5h2a3 3 0 003 3V11.5h-2a3.5 3.5 0 010-7h2V4a1 1 0 011-1z"/></svg>
        </span>
        <span class="tm1-pref-text" data-pref-text-for="tm1-cur"><?php echo esc_html(strtoupper($currency_canon)); ?></span>
        <span class="tm1-caret" aria-hidden="true">▾</span>
      </button>
      <select id="tm1-cur" class="tm1-native-state" aria-hidden="true" tabindex="-1">
        <?php foreach ($active_currencies as $cur): ?>
          <option value="<?php echo esc_attr($cur); ?>"
            <?php selected(strtoupper($currency_canon), strtoupper(ezm_canon_cur_front($cur))); ?>>
            <?php echo esc_html(strtoupper($cur)); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="tm1-pref-menu" role="listbox" aria-label="<?php echo esc_attr__('Currency', 'mima-menu-builder'); ?>" hidden>
        <?php foreach ($active_currencies as $cur): ?>
          <button type="button" class="tm1-pref-option" role="option" data-pref-param="cur" data-pref-value="<?php echo esc_attr($cur); ?>" <?php echo strtoupper($currency_canon) === strtoupper(ezm_canon_cur_front($cur)) ? 'aria-selected="true"' : 'aria-selected="false"'; ?>>
            <?php echo esc_html(strtoupper($cur)); ?>
          </button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- categories -->
  <nav class="tm1-cats" aria-label="Categories">
    <div class="tm1-cats-rail">
      <button class="tm1-cat-btn tm1-cat-prev" type="button" aria-label="Previous">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M15.5 19a1 1 0 01-.7-.29l-6-6a1 1 0 010-1.42l6-6a1 1 0 111.4 1.42L10.9 12l5.3 5.29A1 1 0 0115.5 19z"/></svg>
      </button>

      <div class="tm1-cats-inner" id="tm1-catRow">
        <a href="#all" class="tm1-cat-pill tm1-pill-all is-active" data-cat="all" role="button" aria-pressed="true">
          <span class="tm1-cat-name"><?php echo esc_html(ezm_label_all($lang)); ?></span>
        </a>
        <?php foreach ($availableCats as $c):
          $cid   = (int)$c->id;
          $label = esc_html($cat_names[$cid] ?? ('Category #'.$cid));
          $img   = !empty($c->image) ? esc_url($c->image) : '';
        ?>
          <a href="#cat-<?php echo esc_attr( $cid ); ?>" class="tm1-cat-pill"
             data-cat="<?php echo esc_attr( $cid ); ?>"
             role="button" aria-pressed="false">
            <?php if ( $img ) : ?>
              <img class="tm1-cat-thumb" src="<?php echo esc_url( $img ); ?>" alt="" loading="lazy" decoding="async" fetchpriority="low">
            <?php endif; ?>
            <span class="tm1-cat-name"><?php echo esc_html( $label ); ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <button class="tm1-cat-btn tm1-cat-next" type="button" aria-label="Next">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M8.5 19a1 1 0 01-.7-1.71L13.1 12 7.8 6.71a1 1 0 111.4-1.42l6 6a1 1 0 010 1.42l-6 6a1 1 0 01-.7.29z"/></svg>
      </button>
    </div>
  </nav>

  <!-- sections -->
  <?php foreach ($availableCats as $c):
    $cid   = (int)$c->id;
    $label = esc_html($cat_names[$cid] ?? ('Category #'.$cid));
    $items = $items_by_cat[$cid] ?? [];
  ?>
    <section class="tm1-section" id="cat-<?php echo esc_attr( $cid ); ?>" aria-labelledby="h-<?php echo esc_attr( $cid ); ?>">
      <header class="tm1-h">
        <h2 class="tm1-title" id="h-<?php echo esc_attr( $cid ); ?>"><?php echo esc_html( $label ); ?></h2>
        <?php
          $cnt   = count($items);
          $ilabel = ezm_items_label($lang, $cnt);
          if (!empty($is_rtl)) {
            echo '<span class="tm1-count">'.esc_html($ilabel).' <span class="tm1-count-num">'.intval($cnt).'</span></span>';
          } else {
            echo '<span class="tm1-count"><span class="tm1-count-num">'.intval($cnt).'</span> '.esc_html($ilabel).'</span>';
          }
        ?>
      </header>

      <?php if (empty($items)): ?>
        <div class="tm1-muted" style="margin:6px 2px 18px;"><?php echo esc_html(function_exists('mimamenu_frontend_label') ? mimamenu_frontend_label('noItemsInCategory', $lang) : 'No items in this category.'); ?></div>
      <?php else: ?>
        <div class="tm1-grid">
          <?php foreach ($items as $it):

            // ===== basic fields =====
            $name = esc_html($it->display_name ?? ($it->name_en ?? 'Item'));
            $desc = esc_html($it->display_desc ?? '');
            $img  = !empty($it->image) ? esc_url($it->image) : '';
            $best = !empty($it->best_seller);

            // ===== build price map for this item =====
            // We try to mimic the admin table logic and pull all active currencies.
            $price_map = []; // e.g. [ "QAR" => "40.00", "USD" => "10.90" ]

            if (!empty($active_currencies) && is_array($active_currencies)) {
              foreach ($active_currencies as $cur_raw) {
                $canon   = ezm_canon_cur_front($cur_raw);      // normalized (QAR, USD, SAR, ...)
                $aliases = ezm_cur_aliases_front($cur_raw);    // ["QAR","QR"] etc.
                $val     = null;

                // Try columns price_QAR / price_QR / price_USD / ...
                foreach ($aliases as $alias) {
                  $col = 'price_' . strtoupper($alias); // NOTE: UPPERCASE column names
                  if (isset($it->$col) && $it->$col !== '' && $it->$col !== null) {
                    $val = (float)$it->$col;
                    break;
                  }
                }

                // Fallback: if this currency is effectively the first active currency,
                // maybe it's stored in generic $it->price
                $firstCanon = ezm_canon_cur_front($active_currencies[0] ?? '');
                if ($val === null && $firstCanon === $canon) {
                  if (isset($it->price) && $it->price !== '' && $it->price !== null) {
                    $val = (float)$it->price;
                  }
                }

                if ($val !== null) {
                  // save formatted 2-decimal string
                  $price_map[$canon] = number_format($val, 2);
                }
              }
            }

            // If nothing found, final fallback: use prebuilt display string from loader if available
            // (ex: "USD 10.90"). This guarantees we still show *something*.
            if (empty($price_map) && !empty($it->price_text)) {
              $parts = preg_split('/\s+/', trim($it->price_text), 2);
              if (!empty($parts[0]) && !empty($parts[1])) {
                $price_map[strtoupper($parts[0])] = $parts[1];
              }
            }

            // ===== choose which currency to show right now =====
            // We want to show the price for the CURRENT selected currency ($currency_canon),
            // otherwise fall back to the first available in this item.
            if (array_key_exists($currency_canon, $price_map)) {
              $shown_cur   = $currency_canon;
              $shown_price = $price_map[$currency_canon];
            } else {
              $first_key   = array_key_first($price_map);
              $shown_cur   = $first_key;
              $shown_price = $first_key !== null ? $price_map[$first_key] : '';
            }

            // Encode price map into data attribute for possible future JS usage
            $data_prices_json = wp_json_encode($price_map);
          ?>
            <article class="tm1-card" tabindex="0" role="group" aria-label="<?php echo esc_attr($name); ?>"
                     data-item-id="<?php echo intval($it->id); ?>"
                     data-has-addons="<?php echo !empty($ezm_items_with_addons[(int) $it->id]) ? '1' : '0'; ?>"
                     data-item-img="<?php echo esc_url($img); ?>"
                     data-item-name="<?php echo esc_attr($name); ?>"
                     data-item-desc="<?php echo esc_attr(wp_strip_all_tags($desc)); ?>">
              <?php
                if (!isset($tm1_lazy_image_index)) {
                  $tm1_lazy_image_index = 0;
                }
                $tm1_lazy_image_index++;
                $tm1_lazy_placeholder = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';
              ?>
              <div class="tm1-card-media <?php echo $img ? 'tm1-lazy-box has-image' : ''; ?>" style="height:220px;">
                <?php if($best): ?>
                  <div class="tm1-badge-bestseller">
                    <?php echo esc_html(ezm_best_seller_label($lang)); ?>
                  </div>
                <?php endif; ?>
                <?php if($img): ?>
                  <img class="tm1-lazy-img"
                       src="<?php echo esc_attr($tm1_lazy_placeholder); ?>"
                       data-src="<?php echo esc_url($img); ?>"
                       data-ezm-lazy-priority="<?php echo $tm1_lazy_image_index <= 6 ? '1' : '0'; ?>"
                       alt=""
                       loading="eager"
                       decoding="async"
                       fetchpriority="<?php echo $tm1_lazy_image_index <= 2 ? 'high' : 'low'; ?>">
                <?php endif; ?>
              </div>

              <div class="tm1-card-body">
                <div>
                  <div class="tm1-card-title">
                    <span><?php echo esc_html( $name ); ?></span>
                  </div>
                  <?php if ($desc): ?>
                    <div class="tm1-card-desc"><?php echo wp_kses_post( $desc ); ?></div>
                  <?php endif; ?>
                </div>

                <div class="tm1-card-meta">
                  <div class="tm1-price"
                       data-prices="<?php echo esc_attr($data_prices_json); ?>"
                       data-active-cur="<?php echo esc_attr($shown_cur); ?>">
                    <?php
                      // Render something human-readable no matter what
                      if ($shown_cur && $shown_price !== '') {
                        echo esc_html($shown_cur . ' ' . $shown_price);
                      } else {
                        // Last fallback to original single-string price_text
                        echo !empty($it->price_text) ? esc_html($it->price_text) : '';
                      }
                    ?>
                  </div>

                  <?php if ($ordering_enabled): ?>
                    <button type="button"
                            class="tm1-add-to-cart"
                            data-item-id="<?php echo intval($it->id); ?>"
                            data-has-addons="<?php echo !empty($ezm_items_with_addons[(int) $it->id]) ? '1' : '0'; ?>"
                            data-item-img="<?php echo esc_url($img); ?>"
                            data-item-name="<?php echo esc_attr($name); ?>">
                        <?php echo esc_html(function_exists('mimamenu_frontend_label') ? mimamenu_frontend_label('add', $lang) : __('Add', 'mima-menu-builder')); ?>
                    </button>
                  <?php endif; ?>
                </div>
              </div>
            </article>

          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>

</div>


<!-- Orders UI is rendered by orders.js (host-aware) -->

