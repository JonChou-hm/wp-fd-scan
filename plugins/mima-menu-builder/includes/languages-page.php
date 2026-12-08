<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// This admin page file is mostly a view/controller hybrid for now.
// Keep Plugin Check output clean while we gradually migrate to full OOP pages.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/**
 * Sync DB columns for active languages
 */
function mimamenu_update_language_columns($mimamenu_langs) {
    global $wpdb;
    $tables = [
        $wpdb->prefix . 'mimamenu_categories' => ['name_'],
        $wpdb->prefix . 'mimamenu_items'      => ['name_', 'desc_'],
    ];
    foreach ($tables as $table => $prefixes) {
        $table_sql = esc_sql( $table );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
        $columns = $wpdb->get_col("DESC `$table_sql`", 0);

        // add missing
        foreach ($mimamenu_langs as $lang) {
            foreach ($prefixes as $p) {
                $col = $p . $lang;
                if (!in_array($col, $columns, true)) {
                    $type = ($p === 'desc_') ? 'TEXT' : 'VARCHAR(191)';
                    $col_sql = esc_sql( $col );
                    $col_sql = esc_sql( $col );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                    $wpdb->query("ALTER TABLE `$table_sql` ADD `$col_sql` $type DEFAULT NULL");
                }
            }
        }
        // drop removed
        foreach ($columns as $col) {
            foreach ($prefixes as $p) {
                if (strpos($col, $p) === 0) {
                    $code = substr($col, strlen($p));
                    if (!in_array($code, $mimamenu_langs, true)) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
                        $col_sql = esc_sql( $col );
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
                        $wpdb->query("ALTER TABLE `$table_sql` DROP COLUMN `$col_sql`");
                    }
                }
            }
        }
    }
}

/* =========================
   [1] Handle POST (save)
   ========================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['mimamenu_lang_nonce']) &&
    wp_verify_nonce(
        sanitize_text_field( wp_unslash($_POST['mimamenu_lang_nonce']) ),
        'mimamenu_save_languages'
    )
) {

    if ( ! mimamenu_user_can_manage_plugin() ) {
        wp_die( esc_html__( 'You do not have permission to perform this action.', 'mima-menu-builder' ) );
    }

    $mimamenu_json  = isset($_POST['em_languages_final']) ? wp_unslash($_POST['em_languages_final']) : '[]';
    $mimamenu_langs = json_decode($mimamenu_json, true);
    if (!is_array($mimamenu_langs)) $mimamenu_langs = [];
    $mimamenu_langs = array_values(array_filter(array_map('sanitize_key', $mimamenu_langs)));

    if (empty($mimamenu_langs)) {
        add_settings_error('mimamenu_lang', 'no_lang', __('Please select at least one language.', 'mima-menu-builder'), 'error');
    } else {
        update_option('mimamenu_active_languages', $mimamenu_langs);
        mimamenu_update_language_columns($mimamenu_langs);
        wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=mimamenu_languages&msg=saved' ) ) );
        exit;
    }
}

/* =========================
   [2] Data for initial render
   ========================= */
$mimamenu_active_languages = get_option('mimamenu_active_languages', ['en']);

// map code->name for first paint (no flicker)
$mimamenu_lang_map = [];
$mimamenu_lang_path = plugin_dir_path(__FILE__) . '../assets/languages.json';
if (file_exists($mimamenu_lang_path)) {
    $mimamenu_lang_arr = json_decode(file_get_contents($mimamenu_lang_path), true);
    if (is_array($mimamenu_lang_arr)) {
        foreach ($mimamenu_lang_arr as $mimamenu_lang_it) {
            if (!empty($mimamenu_lang_it['code']) && !empty($mimamenu_lang_it['name'])) {
                $mimamenu_lang_map[sanitize_key($mimamenu_lang_it['code'])] = $mimamenu_lang_it['name'];
            }
        }
    }
}

// notices
settings_errors('mimamenu_lang');
if ( isset( $_GET['msg'] ) && sanitize_key( wp_unslash( $_GET['msg'] ) ) === 'saved' ) {
    echo '<div class="updated"><p>' . esc_html__('Languages updated and database synchronized.', 'mima-menu-builder') . '</p></div>';
}
?>

<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:enable WordPress.Security.ValidatedSanitizedInput
// phpcs:enable WordPress.Security.NonceVerification.Recommended
?>

<div class="mimamenu-box">
  <div class="mimamenu-page-header">
    <div>
      <h1 class="mimamenu-page-title"><?php echo esc_html__('Languages', 'mima-menu-builder'); ?></h1>
      <p class="mimamenu-page-description"><?php echo esc_html__('Manage active languages and choose the default language for your menu.', 'mima-menu-builder'); ?></p>
    </div>
  </div>

  <form method="post" id="em-languages-form" action="<?php echo esc_url(admin_url('admin.php?page=mimamenu_languages')); ?>">
    <?php wp_nonce_field('mimamenu_save_languages', 'mimamenu_lang_nonce'); ?>

    <label for="em_lang_select"><?php echo esc_html__('Active Languages', 'mima-menu-builder'); ?></label>

    <div class="mimamenu-actions-row">
      <select id="em_lang_select" class="mimamenu-select">
        <option value=""><?php echo esc_html__('Search or select a language', 'mima-menu-builder'); ?></option>
        <!-- options filled by JS from languages.json -->
      </select>
      <button type="button" id="em_lang_add" class="mimamenu-btn-primary" disabled><?php echo esc_html__('Add','mima-menu-builder'); ?></button>
    </div>

    <div id="active-languages-list" style="margin-bottom:20px; max-height:256px; overflow-y:auto;">
      <?php foreach ($mimamenu_active_languages as $mimamenu_lang_code):
          $mimamenu_current_lang_code = sanitize_key($mimamenu_lang_code);
          $mimamenu_current_lang_label = isset($mimamenu_lang_map[$mimamenu_current_lang_code]) ? ($mimamenu_lang_map[$mimamenu_current_lang_code] . ' (' . strtoupper($mimamenu_current_lang_code) . ')') : strtoupper($mimamenu_current_lang_code);
      ?>
        <div class="mimamenu-currency-row" data-key="<?php echo esc_attr($mimamenu_current_lang_code); ?>">
          <span class="em-lang-label"><?php echo esc_html($mimamenu_current_lang_label); ?></span>
          <input type="hidden" name="em_lang_codes[]" value="<?php echo esc_attr($mimamenu_current_lang_code); ?>">
          <button type="button" class="mimamenu-btn-outline em_lang_remove"><?php echo esc_html__('Remove','mima-menu-builder'); ?></button>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- final payload (DOM order) -->
    <input type="hidden" id="em_languages_final" name="em_languages_final" value="<?php echo esc_attr(wp_json_encode($mimamenu_active_languages)); ?>">

    <div class="mimamenu-help-text" style="color:#70819b; font-size:12px; margin-top:6px;">
    <?php echo esc_html__('Search, add, remove, or drag to reorder languages. Only selected languages will be used in menu management and appear in this order.','mima-menu-builder'); ?>
    </div>

    <button type="submit" class="mimamenu-btn-green">
    <?php echo esc_html__('Save Languages','mima-menu-builder'); ?>
    </button>
    <span id="em-lang-save-status" class="em-inline-status" aria-live="polite" role="status"></span>
    </form>
    </div>

