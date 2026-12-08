<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Mimamebu_Page_Items {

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
        return $u ?: 'QAR';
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
        $active_languages = $this->norm_langs( get_option( 'mimamebu_active_languages', [ 'en' ] ) );
        $default_lang     = $active_languages[0] ?? 'en';
        $rtl_langs        = [ 'ar', 'fa', 'ur', 'he', 'ku', 'ps' ];

        $active_currencies = get_option( 'mimamebu_active_currencies', [ 'USD' ] );
        if ( is_string( $active_currencies ) ) {
            $active_currencies = preg_split( '/[,\s]+/', $active_currencies, -1, PREG_SPLIT_NO_EMPTY );
        }
        $active_currencies = array_values( array_filter( array_map( 'trim', (array) $active_currencies ) ) ) ?: [ 'USD' ];

        // Visible currencies
        $visible_curs = $active_currencies;

        /* --------- detect category column (no SHOW COLUMNS in render to avoid Plugin Check warnings) ---------- */
        // Default to cat_id (your schema already uses it in most cases)
        $ITEM_CAT_COL = 'cat_id';

        /* --------- data (cached) ---------- */
        $cache_group = 'mima-menu-builder';

        $categories = wp_cache_get( 'admin_categories_all', $cache_group );
        if ( false === $categories ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $categories = $wpdb->get_results( "SELECT * FROM `{$wpdb->prefix}mimamebu_categories` ORDER BY id ASC" );
            wp_cache_set( 'admin_categories_all', $categories, $cache_group, 30 );
        }

        $items = wp_cache_get( 'admin_items_all', $cache_group );
        if ( false === $items ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $items = $wpdb->get_results( "SELECT * FROM `{$wpdb->prefix}mimamebu_items` ORDER BY COALESCE(item_order,id) ASC, id ASC" );
            wp_cache_set( 'admin_items_all', $items, $cache_group, 30 );
        }

        // Add-ons are disabled for now.

$category_names = [];
        foreach ( $categories as $c ) {
            $category_names[ $c->id ] = $this->localized_any( $c, $default_lang );
        }

        /* --------- edit state ---------- */
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $item_id = isset( $_GET['edit_item'] ) ? absint( $_GET['edit_item'] ) : 0;
        $item_data = [];

        if ( $item_id ) {

	            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are safe (wpdb prefix + fixed suffix) and ID is prepared.
	            $item_data = (array) ( $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM `{$wpdb->prefix}mimamebu_items` WHERE id=%d",
                    $item_id
                ),
                ARRAY_A
            ) ?: [] );

            // Add-ons are disabled for now.
        }

        /* ===================== HTML OUTPUT (UNCHANGED) ===================== */
        ?>
<div class="wrap">
  <h1 class="wp-heading-inline">Items Management</h1>

  <div class="em-card-actions">
    <a href="#" id="em-add-item" class="em-btn em-btn-primary">+ Add New Item</a>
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
            id="easymenu-item-form"
            class="em-form"
            action="<?php echo esc_url( admin_url('admin-post.php') ); ?>"
            data-default-lang="<?php echo esc_attr($default_lang); ?>">
        <?php wp_nonce_field('mimamebu_item_nonce','mimamebu_item_nonce'); ?>
        <input type="hidden" name="action" value="mimamebu_save_item">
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
            <select name="item_cat_id" class="easymenu-select" required>
              <?php
              $current_cat = isset( $item_data[ $ITEM_CAT_COL ] ) ? (string) $item_data[ $ITEM_CAT_COL ] : '';
              ?>
              <option value="" disabled <?php echo ( $current_cat === '' ? 'selected' : '' ); ?>><?php echo esc_html__( 'Select Category', 'mima-menu-builder' ); ?></option>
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
              <label>Price (<?php echo esc_html($cur); ?>)</label>
              <input type="number" step="0.01" name="item_price_<?php echo esc_attr($cur); ?>"
                     value="<?php echo isset($prices_db[$cur]) ? esc_attr($prices_db[$cur]) : ''; ?>">
            </div>
          <?php endforeach; ?>
        </div>

        <div class="em-actions-row">
          <button type="submit" id="emSaveItem" class="em-btn em-btn-green">Save Item</button>
          <button type="button" id="em-cancel-edit" class="em-btn em-btn-ghost">Cancel</button>
          <?php if ($item_id): ?>
            <a class="em-btn em-btn-ghost" href="<?php echo esc_url(admin_url('admin.php?page=mimamebu_items')); ?>">Back</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

<!-- Right -->
<div class="em-card big em-compact">
  <div class="em-card-title">Images & Options</div>

  <div class="em-io-grid">
    <div class="em-io-left">
      <input type="hidden" id="item_image" name="item_image" form="easymenu-item-form"
             value="<?php echo esc_attr($item_data['image'] ?? ''); ?>">

      <div class="em-row em-row-inline">
        <label class="em-mini-label">Available</label>
        <label class="switch">
          <input type="checkbox" name="item_available" form="easymenu-item-form"
                 <?php checked(!empty($item_data['available']) || !$item_id); ?> aria-label="Available">
          <span class="slider"></span>
        </label>

        <span style="width:14px"></span>

        <label class="em-mini-label">Best Seller</label>
        <label class="switch">
          <input type="checkbox" name="item_best_seller" form="easymenu-item-form"
                 <?php checked(!empty($item_data['best_seller'])); ?> aria-label="Best seller">
          <span class="slider"></span>
        </label>
      </div>

      <!-- Choice Groups (Add-ons) are disabled for now. -->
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
  <div class="em-card big em-compact" id="em-items-card" style="margin-top:12px;">
    <div class="em-card-title">Items List</div>

    <div class="em-filterbox">
      <div class="em-filterbox__title">Filters</div>
      <div class="em-filterbox__grid em-filters-inline em-filters-compact">
        <div class="em-inline-field em-no-label">
          <select id="f-cat" class="easymenu-select" aria-label="Category">
            <option value="">All categories</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?php echo (int)$cat->id; ?>"><?php echo esc_html($category_names[$cat->id] ?? '—'); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="em-inline-field em-toggle">
          <label class="switch small"><input type="checkbox" id="f-avail" aria-label="Available only"><span class="slider"></span></label>
          <span class="em-switchtext">Available only</span>
        </div>
        <div class="em-inline-field em-toggle">
          <label class="switch small"><input type="checkbox" id="f-best" aria-label="Best only"><span class="slider"></span></label>
          <span class="em-switchtext">Best only</span>
        </div>
        <div class="em-inline-field em-no-label">
          <input type="text" id="em-search" class="em-search" placeholder="Search..." aria-label="Search">
        </div>
      </div>
    </div>

    <table class="em-table" id="emItemsTable">
      <thead>
        <tr>
          <th></th>
          <th>ID</th>
          <th>Category</th>
          <?php foreach ($active_languages as $lang): ?><th><?php echo esc_html(strtoupper(sanitize_key($lang))); ?> Name</th><?php endforeach; ?>
          <?php foreach ($visible_curs as $cur): ?><th>Price (<?php echo esc_html(sanitize_key($cur)); ?>)</th><?php endforeach; ?>
          <th>Best</th>
          <th>Avail</th>
          <th>Image</th>
          <th>Groups</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="sortable_items">
        <?php if (empty($items)): ?>
          <tr class="em-empty"><td colspan="999"><div class="em-empty-cell">There are no items yet.</div></td></tr>
        <?php else: foreach($items as $it): ?>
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
            <td class="col-groups"><span class="em-muted">—</span></td>
            <td>
              <a class="em-btn-sm em-blue" href="<?php echo esc_url(admin_url('admin.php?page=mimamebu_items&edit_item='.$it->id)); ?>">Edit</a>
              <button type="button" class="em-btn-sm em-red em-delete-item" data-id="<?php echo (int)$it->id; ?>">Delete</button>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>





        <?php
    }
}
