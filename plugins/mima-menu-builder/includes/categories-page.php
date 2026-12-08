<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

function mimamenu_admin_render_categories_page() {
    global $wpdb;

    $ezm_cat_table = $wpdb->prefix . 'mimamenu_categories';

    /* --- langs (read active, keep order) --- */
    $ezm_norm_langs_cat = function($opt){
        if (is_string($opt)) return array_values(array_map('strtolower', preg_split('/[,\s]+/',$opt,-1,PREG_SPLIT_NO_EMPTY) ?: ['en']));
        if (is_array($opt)){
            $out=[]; foreach ($opt as $k=>$v){
                if (is_string($k)) { $out[] = strtolower($k); continue; }
                if (is_string($v)) { $out[] = strtolower($v); continue; }
                if (is_array($v) && !empty($v['code'])) { $out[] = strtolower($v['code']); continue; }
                if (is_object($v) && !empty($v->code)) { $out[] = strtolower($v->code); continue; }
            }
            return $out ?: ['en'];
        }
        return ['en'];
    };

    $ezm_rtl_langs = ['ar','fa','ur','he','ku','ps'];

    $ezm_langs = $ezm_norm_langs_cat(get_option('mimamenu_active_languages', ['en']));
    $ezm_def   = $ezm_langs[0] ?? 'en';

    /* --- edit (render only) --- */
    $ezm_edit_id  = !empty($_GET['edit_cat']) ? (int)$_GET['edit_cat'] : 0;
    $ezm_edit_cat = [];
    if ($ezm_edit_id){
        $ezm_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$ezm_cat_table` WHERE id=%d",$ezm_edit_id), ARRAY_A);
        if ($ezm_row) $ezm_edit_cat = $ezm_row;
    }

    /* --- data --- */
    $ezm_cats = $wpdb->get_results("SELECT * FROM `$ezm_cat_table` ORDER BY category_order ASC, id ASC");

    /* --- helpers --- */
    $ezm_cat_label_any = function($row, $lns, $def){
        foreach($lns as $ln){ if(!empty($row->{"name_$ln"})) return $row->{"name_$ln"}; }
        return !empty($row->{"name_$def"}) ? $row->{"name_$def"} : '—';
    };

    ?>
    <div class="wrap">
      <div class="mimamenu-page-header">
        <div>
          <h1 class="mimamenu-page-title"><?php echo esc_html__('Categories', 'mima-menu-builder'); ?></h1>
          <p class="mimamenu-page-description"><?php echo esc_html__('Organize menu sections, images, sorting, and category visibility.', 'mima-menu-builder'); ?></p>
        </div>
      </div>

      <div class="em-card-actions">
        <button type="button" id="em-add-category" class="em-btn em-btn-primary">+ Add New Category</button>
      </div>

      <!-- form -->
      <div class="em-top-layout" id="catFormWrap" style="<?php echo $ezm_edit_id?'display:grid':'display:none'; ?>">
        <div class="em-card big em-compact">
          <div class="em-card-title">General Details</div>

          <form method="post" id="category-form" class="em-form"
                action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                data-default-lang="<?php echo esc_attr($ezm_def); ?>">
            <?php wp_nonce_field('mimamenu_category_nonce','mimamenu_category_nonce'); ?>
            <input type="hidden" name="action" value="ezm_save_category">
            <input type="hidden" name="cat_id" value="<?php echo esc_attr($ezm_edit_id); ?>">

            <div class="em-fieldgrid-2">
              <?php foreach($ezm_langs as $ln): $is_rtl = in_array($ln,$ezm_rtl_langs,true); ?>
                <div class="em-field">
                  <label><?php echo esc_html( strtoupper( $ln ) ); ?> Name</label>
                  <input type="text" name="cat_name_<?php echo esc_attr($ln); ?>"
                         value="<?php echo esc_attr($ezm_edit_cat['name_'.$ln] ?? ''); ?>"
                         <?php echo $is_rtl?'dir="rtl"':''; ?>
                         <?php echo $ln===$ezm_def?'required':''; ?>>
                </div>
                <div class="em-field">
                  <label><?php echo esc_html( strtoupper( $ln ) ); ?> Description</label>
                  <textarea rows="3" name="cat_desc_<?php echo esc_attr($ln); ?>" <?php echo $is_rtl?'dir="rtl"':''; ?>><?php
                    echo esc_textarea($ezm_edit_cat['desc_'.$ln] ?? '');
                  ?></textarea>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="em-actions-row">
              <button type="submit" class="em-btn em-btn-green" id="emSaveCat">Save Category</button>
              <button type="button" class="em-btn em-btn-ghost" id="emCancelCat">Cancel</button>
            </div>
          </form>
        </div>

        <div class="em-card big em-compact">
          <div class="em-card-title">Image & Options</div>

          <div class="em-io-grid">
            <div class="em-io-left">
              <div class="em-row em-row-inline">
                <label class="em-mini-label" style="margin:0;">Available</label>
                <label class="switch">
                  <input type="checkbox" name="cat_available" form="category-form" <?php checked(!empty($ezm_edit_cat['available']) || !$ezm_edit_id); ?>>
                  <span class="slider"></span>
                </label>
              </div>
              <input type="hidden" id="cat_image" name="cat_image" form="category-form" value="<?php echo esc_attr($ezm_edit_cat['image'] ?? ''); ?>">
            </div>

            <div class="em-io-preview">
              <div class="em-io-frame clickable" id="cat-io-frame" role="button" tabindex="0" aria-label="Select category image">
                <?php if(!empty($ezm_edit_cat['image'])): ?>
                  <button type="button" class="em-img-remove" id="cat-remove-img" aria-label="Remove image">×</button>
                  <img id="cat-big-preview" src="<?php echo esc_url($ezm_edit_cat['image']); ?>" alt="">
                  <div class="em-io-overlay"></div>
                  <div class="em-io-hover">Click to add or change</div>
                <?php else: ?>
                  <div class="em-io-placeholder">No image</div>
                  <div class="em-io-hover">Click to add or change</div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- list -->
      <div class="em-card big em-compact <?php echo empty( $ezm_cats ) ? 'em-list-empty' : ''; ?>" style="margin-top:12px;">
        <div class="em-card-title">Categories List</div>

        <div class="em-filterbox">
          <div class="em-filterbox__title">Filters</div>
          <div class="em-filterbox__grid em-filters-inline em-filters-compact">
            <div class="em-inline-field em-no-label">
              <select id="fc-cat" class="mimamenu-select" aria-label="Category" <?php disabled( empty( $ezm_cats ) ); ?>>
                <option value="">All categories</option>
                <?php foreach($ezm_cats as $c):
                    $lbl = $ezm_cat_label_any($c,$ezm_langs,$ezm_def);
                ?>
                  <option value="<?php echo esc_attr($lbl); ?>"><?php echo esc_html($lbl); ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="em-inline-field em-toggle">
              <label class="switch small"><input type="checkbox" id="fc-avail" aria-label="Available only" <?php disabled( empty( $ezm_cats ) ); ?>><span class="slider"></span></label>
              <span class="em-switchtext">Available only</span>
            </div>

            <div class="em-inline-field em-no-label">
              <input type="text" id="fc-search" class="em-search" placeholder="Search..." <?php disabled( empty( $ezm_cats ) ); ?>>
            </div>
          </div>
        </div>

        <?php if ( empty( $ezm_cats ) ) : ?>
          <div class="em-empty-line">No categories yet.</div>
        <?php else : ?>
          <div class="em-table-toolbar em-cats-bulkbar" aria-label="Bulk category actions">
            <div class="em-bulk-left">
              <label class="em-bulk-selectall">
                <input type="checkbox" id="emCatsSelectAll" aria-label="Select all visible categories">
                <span>Select all visible</span>
              </label>
              <span id="emCatsSelectedCount" class="em-muted">0 selected</span>
            </div>
            <div class="em-bulk-actions">
              <button type="button" class="em-btn em-btn-ghost em-cats-bulk-action" data-action="available" disabled>Mark Available</button>
              <button type="button" class="em-btn em-btn-ghost em-cats-bulk-action" data-action="unavailable" disabled>Mark Unavailable</button>
              <button type="button" class="em-btn em-btn-danger em-cats-bulk-action" data-action="delete" disabled>Delete Selected</button>
            </div>
          </div>

          <table class="em-table" id="emCatsTable">
            <thead>
              <tr>
                <th></th>
                <th class="em-check-col"><input type="checkbox" id="emCatsSelectAllHead" aria-label="Select all visible categories"></th>
                <th>ID</th>
                <?php foreach ($ezm_langs as $ln): ?>
                  <th><?php echo esc_html( strtoupper( $ln ) ); ?> Name</th>
                <?php endforeach; ?>
                <th>Image</th>
                <th>Avail</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="sortable_categories">
              <?php foreach($ezm_cats as $c):
                  $ezm_names_blob = [];
                  foreach($ezm_langs as $ln){ $ezm_names_blob[] = strtolower(trim((string)($c->{"name_$ln"} ?? ''))); }
                  $ezm_names_blob = trim(implode(' ', array_filter($ezm_names_blob)));
              ?>
                <tr data-id="<?php echo (int)$c->id; ?>"
                    data-names="<?php echo esc_attr($ezm_names_blob); ?>"
                    data-avail="<?php echo $c->available ? '1':'0'; ?>">
                  <td class="drag-handle" aria-label="Drag to reorder">≡</td>
                  <td class="em-check-col"><input type="checkbox" class="em-cat-check" value="<?php echo (int) $c->id; ?>" aria-label="Select category #<?php echo (int) $c->id; ?>"></td>
                  <td>#<?php echo (int)$c->id; ?></td>

                  <?php foreach ($ezm_langs as $ln):
                      $ezm_raw_val = $c->{"name_$ln"} ?? '';
                      $is_rtl  = in_array($ln, $ezm_rtl_langs, true);
                  ?>
                    <td <?php echo $is_rtl ? 'dir="rtl"' : ''; ?>><?php echo ($ezm_raw_val !== '') ? esc_html($ezm_raw_val) : '—'; ?></td>
                  <?php endforeach; ?>

                  <td>
                    <?php if(!empty($c->image)): ?>
                      <img src="<?php echo esc_url($c->image); ?>" style="height:40px;border-radius:8px;border:1px solid #eef2f7;" alt="">
                    <?php else: ?>—<?php endif; ?>
                  </td>
                  <td>
                    <label class="switch">
                      <input type="checkbox" class="cat-toggle-av" data-id="<?php echo (int)$c->id; ?>" <?php checked($c->available); ?>>
                      <span class="slider"></span>
                    </label>
                  </td>
                  <td>
                    <div class="em-actions-inline">
                      <a class="em-btn-icon em-blue" href="<?php echo esc_url(admin_url('admin.php?page=mimamenu_categories&edit_cat='.(int)$c->id)); ?>" title="Edit" aria-label="Edit category #<?php echo (int)$c->id; ?>">
                        <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                      </a>
                      <button type="button" class="em-btn-icon em-purple em-duplicate-cat" data-id="<?php echo (int)$c->id; ?>" title="Duplicate" aria-label="Duplicate category #<?php echo (int)$c->id; ?>">
                        <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                      </button>
                      <button type="button" class="em-btn-icon em-red em-delete-cat" data-id="<?php echo (int)$c->id; ?>" title="Delete" aria-label="Delete category #<?php echo (int)$c->id; ?>">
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

    <script>
      window.ezmCats = {
        ajax: "<?php echo esc_url(admin_url('admin-ajax.php')); ?>",
        nonce: "<?php echo esc_js(wp_create_nonce('mimamenu_categories')); ?>"
      };
    </script>

    <?php
}

mimamenu_admin_render_categories_page();

