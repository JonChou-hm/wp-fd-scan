<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table names are built from $wpdb->prefix and sanitized ID lists.
if ( ! defined( 'ABSPATH' ) ) exit;

class MimaMenu_Page_Items {

    private $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /* ---------------------------------------------------------
       Helpers (class methods only, no global functions)
    --------------------------------------------------------- */

    /**
     * Decode JSON safely to array.
     *
     * @param mixed $value
     * @return array
     */
    private function json_arr( $value ) {
        $a = json_decode( (string) $value, true );
        return is_array( $a ) ? $a : [];
    }

    /**
     * Normalize languages option to array of lowercase codes.
     *
     * @param mixed $opt
     * @return array
     */
    private function norm_langs( $opt ) {
        if ( is_string( $opt ) ) {
            $parts = preg_split( '/[,\s]+/', $opt, -1, PREG_SPLIT_NO_EMPTY );
            $parts = is_array( $parts ) ? $parts : [];
            $parts = array_values( array_map( 'strtolower', $parts ) );
            return $parts ?: [ 'en' ];
        }

        if ( is_array( $opt ) ) {
            $out = [];
            foreach ( $opt as $k => $v ) {
                if ( is_string( $k ) ) {
                    $out[] = strtolower( $k );
                } elseif ( is_string( $v ) ) {
                    $out[] = strtolower( $v );
                } elseif ( is_array( $v ) && ! empty( $v['code'] ) ) {
                    $out[] = strtolower( (string) $v['code'] );
                } elseif ( is_object( $v ) && ! empty( $v->code ) ) {
                    $out[] = strtolower( (string) $v->code );
                }
            }
            $out = array_values( array_filter( $out ) );
            return $out ?: [ 'en' ];
        }

        return [ 'en' ];
    }

    /**
     * Return localized name from row for $lang, fallback to any name_*.
     *
     * @param mixed  $row
     * @param string $lang
     * @return string
     */
    private function localized_any( $row, $lang ) {
        $props = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
        $lang  = sanitize_key( (string) $lang );

        $k = "name_{$lang}";
        if ( ! empty( $props[ $k ] ) ) {
            return (string) $props[ $k ];
        }

        foreach ( $props as $key => $val ) {
            if ( is_string( $val ) && strpos( (string) $key, 'name_' ) === 0 && trim( $val ) !== '' ) {
                return $val;
            }
        }

        return '—';
    }

    /**
     * Canonicalize currency codes to uppercase and map aliases (QR->QAR, SR->SAR).
     *
     * @param mixed $cur
     * @return string
     */
    private function canon_cur( $cur ) {
        $u = strtoupper( trim( (string) $cur ) );
        $m = [
            'QR'  => 'QAR',
            'QAR' => 'QAR',
            'SR'  => 'SAR',
            'SAR' => 'SAR',
        ];
        $u = $m[ $u ] ?? $u;

        // Keep safe characters only for column names.
        $u = preg_replace( '/[^A-Z0-9_]/', '', $u );
        return $u;
    }

    /**
     * Return currency aliases list for reading existing columns.
     *
     * @param mixed $cur
     * @return array
     */
    private function cur_aliases( $cur ) {
        $c = $this->canon_cur( $cur );
        $a = [ $c ];
        if ( $c === 'QAR' ) $a[] = 'QR';
        if ( $c === 'SAR' ) $a[] = 'SR';
        return array_values( array_unique( $a ) );
    }

    public function render() {

        $wpdb = $this->wpdb;

        /* --------- settings ---------- */
        $active_languages = $this->norm_langs( get_option( 'mimamenu_active_languages', [ 'en' ] ) );
        $default_lang     = $active_languages[0] ?? 'en';
        $rtl_langs        = [ 'ar', 'fa', 'ur', 'he', 'ku', 'ps' ];

        $active_currencies = get_option( 'mimamenu_active_currencies', ['USD'] );
        if ( is_string( $active_currencies ) ) {
            $active_currencies = preg_split( '/[,\s]+/', $active_currencies, -1, PREG_SPLIT_NO_EMPTY );
        }
        $active_currencies = array_values( array_filter( array_map( 'trim', (array) $active_currencies ) ) ) ?: ['USD'];

        // Visible currencies
        $visible_curs = $active_currencies;

        /* --------- detect category column (no SHOW COLUMNS in render to avoid Plugin Check warnings) ---------- */
        // Default to cat_id (your schema already uses it in most cases)
        $ITEM_CAT_COL = 'cat_id';

        /* --------- data (cached) ---------- */
        $cache_group = 'mimamenu';

        $categories = wp_cache_get( 'admin_categories_all', $cache_group );
        if ( false === $categories ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $categories = $wpdb->get_results( "SELECT * FROM `{$wpdb->prefix}mimamenu_categories` ORDER BY id ASC" );
            wp_cache_set( 'admin_categories_all', $categories, $cache_group, 30 );
        }

        $items = wp_cache_get( 'admin_items_all', $cache_group );
        if ( false === $items ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $items = $wpdb->get_results( "SELECT * FROM `{$wpdb->prefix}mimamenu_items` ORDER BY CASE WHEN item_order IS NULL OR item_order <= 0 OR item_order >= 9999 THEN id ELSE item_order END ASC, id ASC" );
            wp_cache_set( 'admin_items_all', $items, $cache_group, 30 );
        }

        $addon_groups = wp_cache_get( 'admin_addon_groups_all', $cache_group );
        if ( false === $addon_groups ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            $addon_groups = $wpdb->get_results( "SELECT * FROM `{$wpdb->prefix}mimamenu_addon_groups` ORDER BY id ASC" );
            wp_cache_set( 'admin_addon_groups_all', $addon_groups, $cache_group, 30 );
        }

$category_names = [];
        foreach ( $categories as $c ) {
            $category_names[ $c->id ] = $this->localized_any( $c, $default_lang );
        }

        /* --------- edit state ---------- */
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $item_id = isset( $_GET['edit_item'] ) ? absint( $_GET['edit_item'] ) : 0;
        $item_data = [];
        $selected_group_ids = [];

        if ( $item_id ) {

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query is required for plugin admin/order data.
            $item_data = (array) ( $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM `{$wpdb->prefix}mimamenu_items` WHERE id=%d",
                    $item_id
                ),
                ARRAY_A
            ) ?: [] );

            if ( $item_data ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query is required for plugin admin/order data.
                $selected_group_ids = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT DISTINCT ia.addon_id
                         FROM `{$wpdb->prefix}mimamenu_item_addons` ia
                         INNER JOIN `{$wpdb->prefix}mimamenu_addon_groups` g ON g.id = ia.addon_id
                         WHERE ia.item_id=%d
                         ORDER BY g.id ASC",
                        $item_id
                    )
                );
            }
        }

        /* --------- addon group labels for the items list ---------- */
        $item_group_labels = [];
        if ( ! empty( $items ) && ! empty( $addon_groups ) ) {
            $item_ids = array_values( array_filter( array_map( 'absint', wp_list_pluck( $items, 'id' ) ) ) );

            if ( ! empty( $item_ids ) ) {
                $ids_sql = implode( ',', $item_ids );

                // Canonical structure: mimamenu_item_addons.addon_id stores add-on GROUP IDs.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query is required for plugin admin/order data.
                $group_rows = $wpdb->get_results(
                    "SELECT DISTINCT ia.item_id, g.*
                       FROM `{$wpdb->prefix}mimamenu_item_addons` ia
                       INNER JOIN `{$wpdb->prefix}mimamenu_addon_groups` g ON g.id = ia.addon_id
                      WHERE ia.item_id IN ({$ids_sql})
                      ORDER BY g.id ASC"
                );

                foreach ( (array) $group_rows as $gr ) {
                    $item_ref = isset( $gr->item_id ) ? absint( $gr->item_id ) : 0;
                    if ( ! $item_ref ) {
                        continue;
                    }

                    $label = $this->localized_any( $gr, $default_lang );
                    if ( $label === '—' && ! empty( $gr->names ) ) {
                        $names = $this->json_arr( $gr->names );
                        $label = $names[ $default_lang ] ?? ( reset( $names ) ?: '—' );
                    }
                    if ( $label === '—' && ! empty( $gr->name_en ) ) {
                        $label = $gr->name_en;
                    }

                    if ( ! isset( $item_group_labels[ $item_ref ] ) ) {
                        $item_group_labels[ $item_ref ] = [];
                    }

                    if ( $label !== '' && $label !== '—' && ! in_array( $label, $item_group_labels[ $item_ref ], true ) ) {
                        $item_group_labels[ $item_ref ][] = $label;
                    }
                }
            }
        }

        /* ===================== HTML OUTPUT ===================== */
        ?>
<div class="wrap">
<?php
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$import_status  = isset( $_GET['import_status'] ) ? sanitize_key( wp_unslash( $_GET['import_status'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$imported_count = isset( $_GET['imported'] ) ? absint( $_GET['imported'] ) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$skipped_count  = isset( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$rows_read_count = isset( $_GET['rows_read'] ) ? absint( $_GET['rows_read'] ) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$categories_created_count = isset( $_GET['categories_created'] ) ? absint( $_GET['categories_created'] ) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$languages_added = isset( $_GET['languages_added'] ) ? sanitize_text_field( wp_unslash( $_GET['languages_added'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$currencies_added = isset( $_GET['currencies_added'] ) ? sanitize_text_field( wp_unslash( $_GET['currencies_added'] ) ) : '';
$smart_import_parts = [];
if ( $languages_added !== '' ) {
    $smart_import_parts[] = 'New languages added: ' . $languages_added;
}
if ( $currencies_added !== '' ) {
    $smart_import_parts[] = 'New currencies added: ' . $currencies_added;
}
$smart_import_note = $smart_import_parts ? ' ' . implode( '. ', $smart_import_parts ) . '.' : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only import notice parameter.
$menu_page_id = isset( $_GET['menu_page_id'] ) ? absint( $_GET['menu_page_id'] ) : 0;
$menu_page_url = $menu_page_id > 0 ? get_permalink( $menu_page_id ) : '';
if ( $import_status === 'done' ) : ?>
  <div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( 'CSV import completed. Rows read: %d, Imported: %d, Skipped: %d, Categories created: %d.', $rows_read_count, $imported_count, $skipped_count, $categories_created_count ) . $smart_import_note ); ?><?php if ( $menu_page_url ) : ?> <a href="<?php echo esc_url( $menu_page_url ); ?>" target="_blank" rel="noopener noreferrer">View Menu Page</a><?php endif; ?></p></div>
<?php elseif ( $import_status === 'no_rows_found' ) : ?>
  <div class="notice notice-warning is-dismissible"><p>No importable rows were found in the CSV file after the header row.</p></div>
<?php elseif ( $import_status === 'missing_columns' ) : ?>
  <div class="notice notice-error is-dismissible"><p>CSV import failed. The file must include at least one item name column, for example Name (EN), Name (AR), or Name.</p></div>
<?php elseif ( $import_status === 'missing_file' ) : ?>
  <div class="notice notice-error is-dismissible"><p>Please choose a CSV file before importing.</p></div>
<?php elseif ( $import_status === 'empty_file' ) : ?>
  <div class="notice notice-error is-dismissible"><p>The selected CSV file is empty.</p></div>
<?php elseif ( $import_status === 'cannot_read' ) : ?>
  <div class="notice notice-error is-dismissible"><p>The selected CSV file could not be read.</p></div>
<?php elseif ( $import_status === 'invalid_nonce' ) : ?>
  <div class="notice notice-error is-dismissible"><p>Your request could not be verified. Please try again.</p></div>
<?php endif; ?>

  <div class="mimamenu-page-header">
    <div>
      <h1 class="mimamenu-page-title"><?php echo esc_html__('Items', 'mima-menu-builder'); ?></h1>
      <p class="mimamenu-page-description"><?php echo esc_html__('Add, edit, import, and organize your menu items in one place.', 'mima-menu-builder'); ?></p>
    </div>
  </div>

  <div class="em-card-actions em-card-actions-items">
    <div class="em-card-actions-left">
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="em-inline-form">
        <?php wp_nonce_field( 'ezm_items_export_csv', 'ezm_items_export_nonce' ); ?>
        <input type="hidden" name="action" value="ezm_export_items_csv">
        <button type="submit" class="em-btn em-btn-ghost">Export Full Menu</button>
      </form>

      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="em-inline-form">
        <?php wp_nonce_field( 'ezm_items_export_csv', 'ezm_items_export_nonce' ); ?>
        <input type="hidden" name="action" value="ezm_download_items_sample_csv">
        <button type="submit" class="em-btn em-btn-ghost">Download Full Sample</button>
      </form>

      <button type="button" id="em-open-import" class="em-btn em-btn-ghost">Import Full Menu</button>
    </div>

    <a href="#" id="em-add-item" class="em-btn em-btn-primary">+ Add New Item</a>
  </div>

  <div id="em-import-overlay" class="em-confirm-overlay" aria-hidden="true" style="display:none;">
    <div class="em-confirm em-import-dialog" role="dialog" aria-modal="true" aria-labelledby="em-import-title">
      <div class="em-confirm__title" id="em-import-title">Import Full Menu CSV</div>
      <div class="em-confirm__text">
        Import a complete menu backup. The file can include categories, category images, items, item images, languages, currencies, prices, availability, best sellers, add-on groups, add-on options, and item add-on assignments.
      </div>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="em-import-form">
        <?php wp_nonce_field( 'ezm_items_import_csv', 'ezm_items_import_nonce' ); ?>
        <input type="hidden" name="action" value="ezm_import_items_csv">

        <label class="em-import-label" for="em-items-csv-file">CSV File</label>
        <input type="file" id="em-items-csv-file" name="items_csv_file" accept=".csv,text/csv" required>

        <div class="em-import-help">
          Use the exported Full Menu file or Download Full Sample as the template. Missing languages, currencies, categories, and add-ons are created automatically when they exist in the file.
        </div>

        <div class="em-confirm__actions">
          <button type="button" id="em-import-cancel" class="em-btn em-btn-ghost">Cancel</button>
          <button type="submit" class="em-btn em-btn-primary">Import</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Delete confirm modal -->
  <div id="em-confirm-overlay" class="em-confirm-overlay" aria-hidden="true" style="display:none;">
    <div class="em-confirm" role="dialog" aria-modal="true">
      <div class="em-confirm__title">Delete item?</div>
      <div class="em-confirm__text">This action cannot be undone.</div>
      <div class="em-confirm__actions">
        <button type="button" id="em-confirm-cancel" class="em-btn em-btn-ghost">Cancel</button>
        <button type="button" id="em-confirm-yes" class="em-btn em-btn-red">Delete</button>
      </div>
    </div>
  </div>

  <!-- Editor -->
  <div class="em-top-layout" id="em-item-editor" <?php echo $item_id ? '' : 'style="display:none"'; ?>>
    <div class="em-card big em-compact">
      <div class="em-card-title">General Details</div>
      <form method="post"
            id="mimamenu-item-form"
            class="em-form"
            action="<?php echo esc_url( admin_url('admin-post.php') ); ?>"
            data-default-lang="<?php echo esc_attr($default_lang); ?>">
        <?php wp_nonce_field('mimamenu_item_nonce','mimamenu_item_nonce'); ?>
        <input type="hidden" name="action" value="ezm_save_item">
        <input type="hidden" name="item_id" value="<?php echo esc_attr($item_id); ?>">

        <div class="em-fieldgrid-2">
          <?php foreach ($active_languages as $lang): $is_rtl=in_array($lang,$rtl_langs,true); ?>
            <div class="em-field">
              <label>Item Name (<?php echo esc_html( strtoupper( sanitize_key( $lang ) ) ); ?>)</label>
              <input type="text"
                     name="item_name_<?php echo esc_attr($lang); ?>"
                     value="<?php echo esc_attr($item_data['name_'.$lang] ?? ''); ?>"
                     <?php echo $is_rtl?'dir="rtl"':''; ?>
                     <?php echo $lang===$default_lang?'required':''; ?>>
            </div>
            <div class="em-field">
              <label>Description (<?php echo esc_html( strtoupper( sanitize_key( $lang ) ) ); ?>)</label>
              <textarea rows="3" name="item_desc_<?php echo esc_attr($lang); ?>" <?php echo $is_rtl?'dir="rtl"':''; ?>><?php
                echo esc_textarea($item_data['desc_'.$lang] ?? '');
              ?></textarea>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="em-fieldgrid-3">
          <div class="em-field">
            <label>Category *</label>
            <select name="item_cat_id" class="mimamenu-select" required>
              <?php foreach ($categories as $cat): ?>
                <option value="<?php echo (int)$cat->id; ?>"
                  <?php selected(($item_data[$ITEM_CAT_COL] ?? '') == $cat->id); ?>>
                  <?php echo esc_html($category_names[$cat->id] ?? '—'); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php
          $prices_db = [];
          foreach ($active_currencies as $cur){
            $canon   = $this->canon_cur($cur);
            $aliases = $this->cur_aliases($cur);

            $val = null;
            foreach ($aliases as $a){
              $col = 'price_' . strtoupper($a);
              if (isset($item_data[$col]) && $item_data[$col] !== '' && $item_data[$col] !== null){
                $val = (float)$item_data[$col];
                break;
              }
            }

            if ($val===null && $this->canon_cur($active_currencies[0])===$canon){
              if (isset($item_data['price']) && $item_data['price']!=='') $val=(float)$item_data['price'];
            }

            if ($val!==null) $prices_db[$cur]=$val;
          }
          ?>

          <?php foreach ($active_currencies as $cur): ?>
            <div class="em-field">
              <label>Price (<?php echo esc_html(strtoupper((string)$cur)); ?>)</label>
              <input type="number" step="0.01" name="item_price_<?php echo esc_attr($cur); ?>"
                     value="<?php echo isset($prices_db[$cur]) ? esc_attr($prices_db[$cur]) : ''; ?>">
            </div>
          <?php endforeach; ?>
        </div>

        <div class="em-actions-row">
          <button type="submit" id="emSaveItem" class="em-btn em-btn-green">Save Item</button>
          <button type="button" id="em-cancel-edit" class="em-btn em-btn-ghost">Cancel</button>
          <?php if ($item_id): ?>
            <a class="em-btn em-btn-ghost" href="<?php echo esc_url(admin_url('admin.php?page=mimamenu_items')); ?>">Back</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

<!-- Right -->
<div class="em-card big em-compact">
  <div class="em-card-title">Images & Options</div>

  <div class="em-io-grid">
    <div class="em-io-left">
      <input type="hidden" id="item_image" name="item_image" form="mimamenu-item-form"
             value="<?php echo esc_attr($item_data['image'] ?? ''); ?>">

      <div class="em-row em-row-inline">
        <label class="em-mini-label">Available</label>
        <label class="switch">
          <input type="checkbox" name="item_available" form="mimamenu-item-form"
                 <?php checked(!empty($item_data['available']) || !$item_id); ?> aria-label="Available">
          <span class="slider"></span>
        </label>

        <span style="width:14px"></span>

        <label class="em-mini-label">Best Seller</label>
        <label class="switch">
          <input type="checkbox" name="item_best_seller" form="mimamenu-item-form"
                 <?php checked(!empty($item_data['best_seller'])); ?> aria-label="Best seller">
          <span class="slider"></span>
        </label>
      </div>

      <div class="em-divider"></div>
      <div class="em-card-title" style="font-size:14px;">Choice Groups</div>

      <button type="button" class="em-btn em-btn-primary" id="em-add-choice-group"
              style="display:block;width:100%;text-align:center;font-weight:700;">
        + Add Choice Group
      </button>

      <select id="em-group-picker" style="display:none;margin-top:6px;">
        <option value="">— Select a group —</option>
        <?php foreach (($addon_groups ?? []) as $g): ?>
          <option value="<?php echo (int)$g->id; ?>">
            <?php
              $gn = json_decode($g->names ?? '[]', true) ?: [];
              $label = $gn[$default_lang] ?? (reset($gn) ?: ('#'.(int)$g->id));
              echo esc_html($label);
            ?>
          </option>
        <?php endforeach; ?>
      </select>

      <div id="selected-addons" class="ezm-chips" style="margin-top:6px;">
        <?php
        if (!empty($selected_group_ids) && !empty($addon_groups)) {
          foreach ($addon_groups as $g) {
            if (in_array((int)$g->id, array_map('intval',$selected_group_ids), true)) {

              $gn  = $this->json_arr($g->names ?? '[]');
              $txt = $gn[$default_lang] ?? (reset($gn) ?: ('#'.(int)$g->id));
              $gid = (int)$g->id;

              echo '<span class="ezm-chip" data-id="' . esc_attr($gid) . '">';
              echo esc_html($txt);
              echo ' <button type="button" class="ezm-chip-x" aria-label="Remove">×</button>';
              echo '</span>';

              echo '<input type="hidden" name="item_addon_groups[]" form="mimamenu-item-form" value="' . esc_attr($gid) . '" />';
            }
          }
        }
        ?>
      </div>
    </div>

    <div class="em-io-preview">
      <div class="em-io-frame" id="em-io-frame" role="button" tabindex="0" aria-label="Item image area">
        <?php if(!empty($item_data['image'])): ?>
          <button type="button" class="em-img-remove" id="em-remove-img" aria-label="Remove image">×</button>
          <img id="em-big-preview-img" src="<?php echo esc_url($item_data['image']); ?>" alt="">
          <div class="em-io-hover" aria-hidden="true">Click to add or change</div>
        <?php else: ?>
          <div class="em-io-placeholder">No image</div>
          <div class="em-io-hover" aria-hidden="true">Click to add or change</div>
        <?php endif; ?>
      </div>
    </div>

  </div>
</div>

</div>

  <!-- List -->
  <div class="em-card big em-compact <?php echo empty($items) ? 'em-list-empty' : ''; ?>" id="em-items-card" style="margin-top:12px;">
    <div class="em-card-title">Items List</div>

    <div class="em-filterbox">
      <div class="em-filterbox__title">Filters</div>
      <div class="em-filterbox__grid em-filters-inline em-filters-compact">
        <div class="em-inline-field em-no-label">
          <select id="f-cat" class="mimamenu-select" aria-label="Category" <?php disabled( empty( $items ) ); ?>>
            <option value="">All categories</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?php echo (int)$cat->id; ?>"><?php echo esc_html($category_names[$cat->id] ?? '—'); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="em-inline-field em-toggle">
          <label class="switch small"><input type="checkbox" id="f-avail" aria-label="Available only" <?php disabled( empty( $items ) ); ?>><span class="slider"></span></label>
          <span class="em-switchtext">Available only</span>
        </div>
        <div class="em-inline-field em-toggle">
          <label class="switch small"><input type="checkbox" id="f-best" aria-label="Best only" <?php disabled( empty( $items ) ); ?>><span class="slider"></span></label>
          <span class="em-switchtext">Best only</span>
        </div>
        <div class="em-inline-field em-no-label">
          <input type="text" id="em-search" class="em-search" placeholder="Search..." aria-label="Search" <?php disabled( empty( $items ) ); ?>>
        </div>
      </div>
    </div>

    <?php if ( empty( $items ) ) : ?>
      <div class="em-empty-line">There are no items yet.</div>
    <?php else : ?>
      <div class="em-table-toolbar em-items-bulkbar" aria-label="Bulk item actions">
        <div class="em-bulk-left">
          <label class="em-bulk-selectall">
            <input type="checkbox" id="emItemsSelectAll" aria-label="Select all visible items">
            <span>Select all visible</span>
          </label>
          <span id="emItemsSelectedCount" class="em-muted">0 selected</span>
        </div>
        <div class="em-bulk-actions">
          <button type="button" class="em-btn em-btn-ghost em-items-bulk-action" data-action="available" disabled>Mark Available</button>
          <button type="button" class="em-btn em-btn-ghost em-items-bulk-action" data-action="unavailable" disabled>Mark Unavailable</button>
          <button type="button" class="em-btn em-btn-ghost em-items-bulk-action" data-action="best" disabled>Mark Best Seller</button>
          <button type="button" class="em-btn em-btn-ghost em-items-bulk-action" data-action="unbest" disabled>Remove Best Seller</button>
          <button type="button" class="em-btn em-btn-danger em-items-bulk-action" data-action="delete" disabled>Delete Selected</button>
        </div>
      </div>

      <table class="em-table" id="emItemsTable">
        <thead>
          <tr>
            <th></th>
            <th class="em-check-col"><input type="checkbox" id="emItemsSelectAllHead" aria-label="Select all visible items"></th>
            <th>ID</th>
            <th>Category</th>
            <?php foreach ($active_languages as $lang): ?><th><?php echo esc_html(strtoupper(sanitize_key($lang))); ?> Name</th><?php endforeach; ?>
            <?php foreach ($visible_curs as $cur): ?><th>Price (<?php echo esc_html(strtoupper((string)$cur)); ?>)</th><?php endforeach; ?>
            <th>Best</th>
            <th>Avail</th>
            <th>Image</th>
            <th>Groups</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="sortable_items">
          <?php foreach($items as $it): ?>
            <?php
              $catId    = isset($it->{$ITEM_CAT_COL}) ? (int)$it->{$ITEM_CAT_COL} : (isset($it->category_id) ? (int)$it->category_id : 0);
              $catLabel = $catId && !empty($category_names[$catId]) ? $category_names[$catId] : '—';

              $p = [];
              foreach ($visible_curs as $cur){
                $canon   = $this->canon_cur($cur);
                $aliases = $this->cur_aliases($cur);
                $val = null;

                foreach ($aliases as $a){
                  $prop = 'price_' . strtoupper($a);
                  if (isset($it->$prop) && $it->$prop !== '' && $it->$prop !== null){
                      $val = (float) $it->$prop;
                      break;
                  }
                }

                if ($val===null && $this->canon_cur($visible_curs[0])===$canon){
                  if (isset($it->price) && is_numeric($it->price)) $val=(float)$it->price;
                }

                if ($val!==null) $p[$cur]=$val;
              }
            ?>
            <tr data-id="<?php echo (int)$it->id; ?>"
                data-cat="<?php echo esc_attr($catId); ?>"
                data-avail="<?php echo !empty($it->available) ? '1':'0'; ?>"
                data-best="<?php echo !empty($it->best_seller) ? '1':'0'; ?>">
              <td class="drag-handle" aria-label="Drag to reorder">≡</td>
              <td class="em-check-col"><input type="checkbox" class="em-item-check" value="<?php echo (int)$it->id; ?>" aria-label="Select item #<?php echo (int)$it->id; ?>"></td>
              <td>#<?php echo (int)$it->id; ?></td>
              <td class="col-cat"><?php echo esc_html($catLabel); ?></td>

              <?php foreach ($active_languages as $lang): ?>
                <td class="col-name" <?php echo in_array($lang,$rtl_langs,true)?'dir="rtl"':''; ?>>
                  <?php echo esc_html($it->{'name_'.$lang} ?? ''); ?>
                </td>
              <?php endforeach; ?>

              <?php foreach ($visible_curs as $cur):
                $val = $p[$cur] ?? null;
                $out = ($val===null || $val==='') ? '—' : number_format((float)$val,2);
              ?>
                <td><?php echo esc_html($out); ?></td>
              <?php endforeach; ?>

              <td><label class="switch"><input type="checkbox" class="toggle-best-seller" <?php checked(!empty($it->best_seller)); ?> aria-label="Best seller"><span class="slider"></span></label></td>
              <td><label class="switch"><input type="checkbox" class="toggle-available"   <?php checked(!empty($it->available));   ?> aria-label="Available"><span class="slider"></span></label></td>
              <td><?php if(!empty($it->image)): ?><img src="<?php echo esc_url($it->image); ?>" style="height:40px;border-radius:8px;border:1px solid #eef2f7;"><?php else: ?>—<?php endif; ?></td>
              <td class="col-groups">
                <?php if ( ! empty( $item_group_labels[ (int) $it->id ] ) ) : ?>
                  <div class="ezm-chips ezm-list-chips">
                    <?php foreach ( $item_group_labels[ (int) $it->id ] as $group_label ) : ?>
                      <span class="ezm-chip ezm-chip-readonly"><?php echo esc_html( $group_label ); ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php else : ?>
                  <span class="em-muted">—</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="em-actions-inline">
                  <a class="em-btn-icon em-blue" href="<?php echo esc_url(admin_url('admin.php?page=mimamenu_items&edit_item='.$it->id)); ?>" title="Edit" aria-label="Edit item #<?php echo (int)$it->id; ?>">
                    <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                  </a>
                  <button type="button" class="em-btn-icon em-purple em-duplicate-item" data-id="<?php echo (int)$it->id; ?>" title="Duplicate" aria-label="Duplicate item #<?php echo (int)$it->id; ?>">
                    <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                  </button>
                  <button type="button" class="em-btn-icon em-red em-delete-item" data-id="<?php echo (int)$it->id; ?>" title="Delete" aria-label="Delete item #<?php echo (int)$it->id; ?>">
                    <span class="dashicons dashicons-trash" aria-hidden="true"></span>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
  </div>
</div>

<script>
  window.mimamenu_items = {
    ajax: "<?php echo esc_url(admin_url('admin-ajax.php')); ?>",
    nonce: "<?php echo esc_js(wp_create_nonce('mimamenu_items')); ?>"
  };
</script>

<style>
.em-empty-line{padding:44px 16px;text-align:center;color:#64748b;font-size:14px;letter-spacing:.2px;}
</style>

        <?php
    }
}
