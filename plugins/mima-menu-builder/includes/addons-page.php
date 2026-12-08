<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// This admin page is in transition; a full OOP migration is planned.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/* MimaMenu — Add-ons (Groups & Items) */

global $wpdb;
$T_GROUPS = $wpdb->prefix . 'mimamenu_addon_groups';
$T_ITEMS  = $wpdb->prefix . 'mimamenu_addon_items';

/* ---------------- local helpers (safe if missing) ---------------- */
if (!function_exists('emd')) {
  function emd($j){ $a=json_decode($j, true); return is_array($a) ? $a : []; }
}
if (!function_exists('ezm_norm_langs')) {
  // normalize array into ['en','fa',...]; supports ['en','fa'] or [{'code'=>'en'}, ...] or assoc
  function ezm_norm_langs($arr){
    $out = [];
    foreach ((array)$arr as $k=>$v){
      if (is_string($k)) { $out[] = strtolower($k); }
      elseif (is_string($v)) { $out[] = strtolower($v); }
      elseif (is_array($v) && !empty($v['code'])) { $out[] = strtolower($v['code']); }
      elseif (is_object($v) && !empty($v->code))  { $out[] = strtolower($v->code); }
    }
    return $out ?: ['en'];
  }
}
if (!function_exists('ezm_lang_is_rtl')) {
  function ezm_lang_is_rtl($code){
    return in_array(strtolower((string)$code), ['ar','fa','ur','he','ku','ps'], true);
  }
}
if (!function_exists('ezm_view_lang_header')) {
  function ezm_view_lang_header($code){
    $s = preg_replace('/[^a-z]/i','',(string)$code);
    return 'Name ('.strtoupper(substr($s,0,2)).')';
  }
}
if (!function_exists('ezm_canon_cur')) {
  // QR -> QAR, SR -> SAR (and keep others)
  function ezm_canon_cur($cur){
    $u = strtoupper(trim((string)$cur));
    $m = ['QR'=>'QAR','QAR'=>'QAR','SR'=>'SAR','SAR'=>'SAR'];
    return $m[$u] ?? $u;
  }
}
if (!function_exists('ezm_cur_aliases')) {
  function ezm_cur_aliases($cur){
    $c = ezm_canon_cur($cur);
    $a = [$c];
    if ($c==='QAR') $a[]='QR';
    if ($c==='SAR') $a[]='SR';
    return array_values(array_unique($a));
  }
}
if (!function_exists('ezm_pick_name')) {
  // tolerant getter: name_en | en_name | first non-empty name_*
  function ezm_pick_name($row, $lang){
    $props = is_object($row) ? get_object_vars($row) : (array)$row;
    $k1 = 'name_'.$lang;      // name_en
    $k2 = $lang.'_name';      // en_name
    if (!empty($props[$k1])) return $props[$k1];
    if (!empty($props[$k2])) return $props[$k2];
    foreach ($props as $k=>$v){
      if (is_string($v) && strpos($k,'name_')===0 && trim($v)!=='') return $v;
    }
    return '';
  }
}

/* ---------------- settings (keep order) ---------------- */
$langs_raw = get_option('mimamenu_active_languages', ['en']);       // e.g. ['en','fa','ar']
$currs_raw = get_option('mimamenu_active_currencies', ['USD']);     // e.g. ['USD']

$langs = ezm_norm_langs($langs_raw);
$currs = array_values(array_filter(array_map('trim', (array)$currs_raw))) ?: ['USD'];

$default_lang = $langs[0] ?? 'en';
$default_cur  = ezm_canon_cur($currs[0] ?? 'USD');

/* ---------------- data ---------------- */
$groups = $wpdb->get_results("SELECT * FROM {$T_GROUPS} ORDER BY id DESC");

$editing_id   = isset($_GET['group']) ? (int)$_GET['group'] : 0;
$group_items  = [];
if ($editing_id){
  $group_items = $wpdb->get_results(
    $wpdb->prepare("SELECT * FROM {$T_ITEMS} WHERE group_id=%d ORDER BY sort_order ASC, id ASC", $editing_id)
  );
}

// Human label for the right pane (prefer EN, fallback to any available language)
$editing_label = '';
if ($editing_id && !empty($groups)) {
  foreach ($groups as $g) {
    if ((int)$g->id !== (int)$editing_id) { continue; }
    // Try EN first, then any non-empty name_* field
    $en = isset($g->name_en) ? trim((string)$g->name_en) : '';
    if ($en !== '') {
      $editing_label = $en;
    } else {
      foreach ((array)$langs as $lc) {
        $k = 'name_' . $lc;
        if (isset($g->$k) && trim((string)$g->$k) !== '') {
          $editing_label = trim((string)$g->$k);
          break;
        }
      }
    }
    break;
  }
}
?>
<div class="wrap">
<?php
$addon_import_status = isset($_GET['addon_import_status']) ? sanitize_key(wp_unslash($_GET['addon_import_status'])) : '';
$groups_created = isset($_GET['groups_created']) ? (int) $_GET['groups_created'] : 0;
$groups_updated = isset($_GET['groups_updated']) ? (int) $_GET['groups_updated'] : 0;
$items_created  = isset($_GET['items_created']) ? (int) $_GET['items_created'] : 0;
$items_updated  = isset($_GET['items_updated']) ? (int) $_GET['items_updated'] : 0;
$skipped_count  = isset($_GET['skipped']) ? (int) $_GET['skipped'] : 0;
if ($addon_import_status === 'done') : ?>
  <div class="notice notice-success is-dismissible"><p><?php echo esc_html(sprintf('Add-ons CSV import completed. Groups created: %d, Groups updated: %d, Items created: %d, Items updated: %d, Skipped: %d.', $groups_created, $groups_updated, $items_created, $items_updated, $skipped_count)); ?></p></div>
<?php elseif ($addon_import_status === 'missing_columns') : ?>
  <div class="notice notice-error is-dismissible"><p>Add-ons CSV import failed. The file is missing one or more required columns for the current active languages.</p></div>
<?php elseif ($addon_import_status === 'missing_file') : ?>
  <div class="notice notice-error is-dismissible"><p>Please choose a CSV file before importing.</p></div>
<?php elseif ($addon_import_status === 'empty_file') : ?>
  <div class="notice notice-error is-dismissible"><p>The selected CSV file is empty.</p></div>
<?php elseif ($addon_import_status === 'cannot_read') : ?>
  <div class="notice notice-error is-dismissible"><p>The selected CSV file could not be read.</p></div>
<?php elseif ($addon_import_status === 'invalid_nonce') : ?>
  <div class="notice notice-error is-dismissible"><p>Your request could not be verified. Please try again.</p></div>
<?php elseif ($addon_import_status === 'no_rows_found') : ?>
  <div class="notice notice-error is-dismissible"><p>No valid rows were found in the selected CSV file.</p></div>
<?php endif; ?>

  <div class="mimamenu-page-header">
    <div>
      <h1 class="mimamenu-page-title"><?php echo esc_html__('Add-ons', 'mima-menu-builder'); ?></h1>
      <p class="mimamenu-page-description"><?php echo esc_html__('Create choice groups and add-on items for menu customization.', 'mima-menu-builder'); ?></p>
    </div>
  </div>

  <div class="em-card-actions em-card-actions-addons" style="margin-bottom:16px;">
    <div class="em-card-actions-left">
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="em-inline-form">
        <?php wp_nonce_field( 'ezm_addons_export_csv', 'ezm_addons_export_nonce' ); ?>
        <input type="hidden" name="action" value="ezm_export_addons_csv">
        <button type="submit" class="em-btn em-btn-ghost">Export Add-ons</button>
      </form>

      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="em-inline-form">
        <?php wp_nonce_field( 'ezm_addons_export_csv', 'ezm_addons_export_nonce' ); ?>
        <input type="hidden" name="action" value="ezm_download_addons_sample_csv">
        <button type="submit" class="em-btn em-btn-ghost">Download Add-ons Sample</button>
      </form>

      <button type="button" id="em-open-addons-import" class="em-btn em-btn-ghost">Import Add-ons</button>
    </div>
  </div>

  <div id="em-addons-import-overlay" class="em-confirm-overlay" aria-hidden="true" style="display:none;">
    <div class="em-confirm em-import-dialog" role="dialog" aria-modal="true" aria-labelledby="em-addons-import-title">
      <div class="em-confirm__title" id="em-addons-import-title">Import Add-ons CSV</div>
      <div class="em-confirm__text">
        Import add-on groups and options only. Use Full Menu import from Items when you want to restore the complete menu with item assignments.
      </div>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="em-import-form">
        <?php wp_nonce_field( 'ezm_addons_import_csv', 'ezm_addons_import_nonce' ); ?>
        <input type="hidden" name="action" value="ezm_import_addons_csv">

        <label class="em-import-label" for="em-addons-csv-file">CSV File</label>
        <input type="file" id="em-addons-csv-file" name="addons_csv_file" accept=".csv,text/csv" required>

        <div class="em-import-help">
          Use the exported file or Download Sample as the template. Group names are matched when Group ID is empty.
        </div>

        <div class="em-confirm__actions">
          <button type="button" id="em-addons-import-cancel" class="em-btn em-btn-ghost">Cancel</button>
          <button type="submit" class="em-btn em-btn-primary">Import</button>
        </div>
      </form>
    </div>
  </div>

  <div class="em-two-pane">

    <!-- LEFT: Groups -->
    <div class="em-pane-left">
      <div class="em-card big">
        <div class="em-card-title">Add-ons</div>

        <!-- Group form -->
        <form id="emGroupForm" class="em-form">
          <input type="hidden" name="group_id" value="0">

          <div class="em-grid-2">
            <?php foreach ($langs as $L): ?>
              <div class="em-row">
                <label>Group Name (<?php echo esc_html(strtoupper($L)); ?>)</label>
                <input class="mimamenu-select" type="text"
                       name="group_names[<?php echo esc_attr($L); ?>]"
                       <?php echo ezm_lang_is_rtl($L)?'dir="rtl"':''; ?>>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="em-grid-3">
            <div class="em-row">
              <label>Min Choice</label>
              <input class="mimamenu-select" type="number" name="min_choice" min="0" value="0">
            </div>
            <div class="em-row">
              <label>Max Choice</label>
              <input class="mimamenu-select" type="number" name="max_choice" min="0" value="1">
            </div>
            <div class="em-row em-row-inline">
              <label>Available</label>
              <label class="switch">
                <input type="checkbox" name="available" checked>
                <span class="slider"></span>
              </label>
            </div>
          </div>

          <div class="em-actions-row">
            <button type="submit" class="em-btn em-btn-green" id="emGroupSubmit">Add Group</button>
            <button type="button" class="em-btn em-btn-ghost em-cancel-edit" id="emGroupReset" style="display:none;">Cancel Edit</button>
          </div>
        </form>
      </div>

      <!-- Groups table -->
      <div class="em-card" style="margin-top:16px;">
        <div class="em-table-toolbar em-table-toolbar-advanced">
          <div class="em-bulk-tools">
            <select id="emGroupsBulkAction" class="em-filter-select" aria-label="Bulk action for groups">
              <option value="">Bulk actions</option>
              <option value="activate">Set Active</option>
              <option value="deactivate">Set Inactive</option>
              <option value="delete">Delete</option>
            </select>
            <button type="button" id="emGroupsBulkApply" class="em-btn em-btn-ghost">Apply</button>
          </div>

          <div class="em-filter-tools">
            <select id="emGroupsStatusFilter" class="em-filter-select" aria-label="Filter groups by status">
              <option value="all">All groups</option>
              <option value="active">Active only</option>
              <option value="inactive">Inactive only</option>
            </select>
            <input type="text" class="em-search" id="emGroupsSearch" placeholder="Search groups...">
          </div>
        </div>

        <table class="em-table" id="emGroupsTable">
          <thead>
            <tr>
              <th class="em-check-col"><input type="checkbox" id="emGroupsSelectAll" aria-label="Select all groups"></th>
              <?php
              // show up to two language columns, strictly from active languages (no fallback)
              $firstLangs = array_slice($langs, 0, 2);
              $langCols   = count($firstLangs);
              foreach ($firstLangs as $ll){
                echo '<th>'.esc_html(strtoupper($ll)).'</th>';
              }
              ?>
              <th>Min</th>
              <th>Max</th>
              <th>Status</th>
              <th class="em-th-total-items">Total items</th>
              <th class="em-th-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($groups): foreach ($groups as $g):
              $names = emd($g->names);
	              // group label: prefer EN, fallback to the first non-empty language value
	              $glabel = '';
	              if (isset($names['en']) && trim((string)$names['en']) !== '') {
	                $glabel = trim((string)$names['en']);
	              } else {
	                foreach ((array)$names as $vv) {
	                  $vv = trim((string)$vv);
	                  if ($vv !== '') { $glabel = $vv; break; }
	                }
	              }
            ?>
	              <tr class="em-group-row" data-gid="<?php echo (int)$g->id; ?>" data-gname="<?php echo esc_attr( $glabel ); ?>" data-status="<?php echo $g->available ? 'active' : 'inactive'; ?>">
                <td class="em-check-col"><input type="checkbox" class="em-group-check" value="<?php echo (int)$g->id; ?>" aria-label="Select group"></td>
                <?php foreach ($firstLangs as $ll): ?>
                  <td <?php echo ezm_lang_is_rtl($ll)?'dir="rtl"':''; ?>>
                    <?php
                      $val = isset($names[$ll]) ? trim((string)$names[$ll]) : '';
                      echo esc_html($val !== '' ? $val : '-');
                    ?>
                  </td>
                <?php endforeach; ?>

                <td><?php echo (int)$g->min_choice; ?></td>
                <td><?php echo (int)$g->max_choice; ?></td>
                <td><?php echo $g->available ? '<span class="em-badge green">Active</span>' : '<span class="em-badge gray">Inactive</span>'; ?></td>
                <td class="em-td-total-items"><?php echo (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T_ITEMS} WHERE group_id=%d",$g->id)); ?> items</td>
                <td class="em-actions">
	                <button
	                  type="button"
	                  class="button em-btn-icon em-blue em-edit-group"
	                  data-gid="<?php echo (int)$g->id; ?>"
	                  data-gname="<?php echo esc_attr($glabel); ?>"
	                  title="Edit"
	                >
	                  <span class="dashicons dashicons-edit" aria-hidden="true"></span>
	                </button>
	                <button
	                  type="button"
	                  class="button em-btn-icon em-purple em-duplicate-group"
	                  data-gid="<?php echo (int)$g->id; ?>"
	                  title="Duplicate"
	                  aria-label="Duplicate group"
	                >
	                  <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
	                </button>
	                <form class="em-inline em-del-group" data-gid="<?php echo (int)$g->id; ?>">
	                  <button
	                    class="button em-btn-icon em-red"
	                    type="submit"
	                    title="Delete"
	                  >
	                    <span class="dashicons dashicons-trash" aria-hidden="true"></span>
	                  </button>
	                </form>
                </td>
              </tr>
            <?php endforeach; else:
              // colspan = language columns + Min + Max + Status + Total items + Actions
              $colspan = $langCols + 6;
            ?>
              <tr><td colspan="<?php echo (int)$colspan; ?>">No groups yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- RIGHT: Items of selected group -->
    <div class="em-pane-right <?php echo $editing_id ? 'open' : ''; ?>" id="rightPanel">
      <div class="em-card big">
        <div class="em-card-title">
          Group Items
		  <span id="emActiveGroupLabel" class="em-active-badge">
			<?php echo $editing_id ? esc_html($editing_label !== '' ? $editing_label : ('group #'.(int)$editing_id)) : 'No group selected'; ?>
		  </span>
        </div>

        <div class="em-table-toolbar em-table-toolbar-advanced em-items-toolbar">
          <div class="em-bulk-tools">
            <select id="emItemsBulkAction" class="em-filter-select" aria-label="Bulk action for group items">
              <option value="">Bulk actions</option>
              <option value="activate">Set Active</option>
              <option value="deactivate">Set Inactive</option>
              <option value="delete">Delete</option>
            </select>
            <button type="button" id="emItemsBulkApply" class="em-btn em-btn-ghost">Apply</button>
          </div>

          <div class="em-filter-tools">
            <select id="emItemsStatusFilter" class="em-filter-select" aria-label="Filter items by status">
              <option value="all">All items</option>
              <option value="active">Active only</option>
              <option value="inactive">Inactive only</option>
            </select>
            <input type="text" class="em-search" id="emItemsSearch" placeholder="Search items...">
          </div>
        </div>

        <div class="em-items-table-wrap">
        <table class="em-table" id="emItemsTable" style="margin-top:8px;">
          <thead>
            <tr>
              <th class="em-check-col"><input type="checkbox" id="emItemsSelectAll" aria-label="Select all items"></th>
              <th style="width:36px;"></th>
              <?php foreach ($langs as $L): ?>
                <th><?php echo esc_html( ezm_view_lang_header($L) ); ?></th>
              <?php endforeach; ?>
              <?php foreach ($currs as $C): ?>
                <th><?php echo 'Price ('.esc_html($C).')'; ?></th>
              <?php endforeach; ?>
              <th style="width:110px;">Available</th>
              <th style="width:110px;">Action</th>
            </tr>
          </thead>
          <tbody id="em-items-tbody">
            <?php if (empty($group_items)): ?>
              <tr class="em-empty">
                <td colspan="<?php echo 4 + count($langs) + count($currs); ?>">No items yet.</td>
              </tr>
            <?php else: foreach ($group_items as $gi): ?>
              <?php
              // resolve prices per active currency (aliases + legacy fallback)
              $prices = [];
              foreach ($currs as $cur){
                $canon   = ezm_canon_cur($cur);
                $aliases = ezm_cur_aliases($cur);
                $val = null;
                foreach ($aliases as $a){
                  $prop = 'price_'.strtoupper($a);
                  if (isset($gi->$prop) && $gi->$prop !== '' && $gi->$prop !== null){ $val = (float)$gi->$prop; break; }
                }
                if ($val===null && ezm_canon_cur($currs[0]) === $canon){
                  if (isset($gi->price) && is_numeric($gi->price)) $val = (float)$gi->price;
                }
                $prices[$cur] = $val;
              }
              $item_payload = [
                'id'        => (int) $gi->id,
                'names'     => json_decode($gi->names, true) ?: [],
                'price'     => $prices,
                'available' => !empty($gi->available) ? 1 : 0,
              ];
              ?>
              <tr data-id="<?php echo (int)$gi->id; ?>" data-avail="<?php echo !empty($gi->available) ? '1':'0'; ?>" data-status="<?php echo !empty($gi->available) ? 'active' : 'inactive'; ?>">
                <td class="em-check-col"><input type="checkbox" class="em-item-check" value="<?php echo (int)$gi->id; ?>" aria-label="Select item"></td>
                <td class="drag-handle" aria-label="Drag to reorder" title="Drag to reorder">≡</td>

                <?php foreach ($langs as $L):
                  $v = ezm_pick_name($gi, $L);
                  $dir = ezm_lang_is_rtl($L) ? 'rtl' : 'ltr';
                ?>
                  <td dir="<?php echo esc_attr($dir); ?>"><?php echo esc_html($v !== '' ? $v : '—'); ?></td>
                <?php endforeach; ?>

                <?php foreach ($currs as $C):
                  $val = $prices[$C];
                  $out = ($val===null || $val==='') ? '—' : number_format((float)$val, 2);
                ?>
                  <td><?php echo esc_html($out); ?></td>
                <?php endforeach; ?>

                <td>
                  <label class="switch">
                    <input type="checkbox" class="gi-toggle-available" <?php checked(!empty($gi->available)); ?> aria-label="Available">
                    <span class="slider"></span>
                  </label>
                </td>
                <td>
                  <div class="em-actions-inline">
                    <button type="button" class="em-btn-icon em-blue em-edit-item" data-item-b64="<?php echo esc_attr( base64_encode( wp_json_encode( $item_payload, JSON_UNESCAPED_UNICODE ) ) ); ?>" title="Edit" aria-label="Edit">
                      <span class="dashicons dashicons-edit"></span>
                    </button>
                    <button type="button" class="em-btn-icon em-purple gi-duplicate" data-id="<?php echo (int)$gi->id; ?>" title="Duplicate" aria-label="Duplicate">
                      <span class="dashicons dashicons-admin-page"></span>
                    </button>
                    <button type="button" class="em-btn-icon em-red gi-delete" data-id="<?php echo (int)$gi->id; ?>" title="Delete" aria-label="Delete">
                      <span class="dashicons dashicons-trash"></span>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
        </div>

        <div class="em-divider"></div>
        <div class="em-card-title" style="margin-top:4px;">Add / Edit Item</div>
        <div id="emItemContext" class="em-context-note">Select a group first.</div>

        <!-- Add/Edit item form -->
        <form id="emItemForm" class="em-form">
          <input type="hidden" name="group_ref" value="<?php echo (int)$editing_id; ?>">
          <input type="hidden" name="item_id" id="em_item_id" value="0">

          <div class="em-grid-2">
            <?php foreach ($langs as $L): ?>
              <div class="em-row">
                <label>Item Name (<?php echo esc_html(strtoupper($L)); ?>)</label>
                <input class="mimamenu-select" type="text"
                       name="item_names[<?php echo esc_attr($L); ?>]"
                       <?php echo ezm_lang_is_rtl($L)?'dir="rtl"':''; ?>>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="em-row">
            <label>Price</label>
            <div class="em-grid">
              <?php foreach ($currs as $C): ?>
                <div>
                  <div class="em-mini-label"><?php echo esc_html($C); ?></div>
                  <input class="mimamenu-select" type="number" step="0.01" min="0"
                         name="price_<?php echo esc_attr($C); ?>">
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="em-row em-row-inline">
            <label>Available</label>
            <label class="switch"><input type="checkbox" name="available" checked><span class="slider"></span></label>
          </div>

          <div class="em-actions-row">
            <button type="submit" class="em-btn em-btn-green" id="emItemSubmit">Add Item</button>
            <button type="button" class="em-btn em-btn-ghost em-cancel-edit" id="emItemReset" style="display:none;">Cancel Edit</button>
          </div>
        </form>
      </div>
    </div>

  </div>
</div>

<script>
  (function(){
    var openBtn = document.getElementById('em-open-addons-import');
    var overlay = document.getElementById('em-addons-import-overlay');
    var cancelBtn = document.getElementById('em-addons-import-cancel');
    function openImport(){ if (overlay) { overlay.style.display = 'flex'; overlay.setAttribute('aria-hidden', 'false'); } }
    function closeImport(){ if (overlay) { overlay.style.display = 'none'; overlay.setAttribute('aria-hidden', 'true'); } }
    if (openBtn) { openBtn.addEventListener('click', openImport); }
    if (cancelBtn) { cancelBtn.addEventListener('click', closeImport); }
    if (overlay) {
      overlay.addEventListener('click', function(e){ if (e.target === overlay) { closeImport(); } });
    }
  })();
</script>

<script>
  // Pass config to admin-addons.js (or any controller)
  window.mimamenu_addons = {
    ajax_url: "<?php echo esc_url( admin_url('admin-ajax.php') ); ?>",
    nonce:    "<?php echo esc_js( wp_create_nonce('mimamenu_addons') ); ?>",
    active_languages: <?php echo wp_json_encode($langs, JSON_UNESCAPED_UNICODE); ?>,
    active_currencies: <?php echo wp_json_encode($currs, JSON_UNESCAPED_UNICODE); ?>
  };
</script>
