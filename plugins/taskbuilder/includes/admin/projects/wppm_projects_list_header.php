<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
/**
 * Shared header for the Projects List and Projects Kanban views:
 * title/count, stat cards, and the filter/search/view-toggle toolbar.
 * Expects $is_archieved, $stat_total, $stat_active, $stat_completed, $stat_overdue,
 * $filter_by, $search_tag, $new_status_name/$inp_status_name/$hold_status_name/$completed_status_name
 * (+ their *_style vars), $current_user, $wppm_current_user_capability, $current_view
 * ('list' or 'kanban'), $categories, $pb_users, $all_assigned_proj_users, $advanced_filter
 * and $appearance_settings (from the "wppm-ap-project-list" option) to already be set by
 * the including file.
 */
if(!isset($current_view)){
  $current_view = 'list';
}
// Who may see "Add New" (add-ons such as BuddyPress Integration extend it via the filter).
if(!isset($wppm_can_create_project)){
  $wppm_can_create_project = ($current_user->has_cap('manage_options')) || $wppm_current_user_capability == 'wppm_manager'|| $wppm_current_user_capability == 'wppm_admin';
  $wppm_can_create_project = apply_filters( 'wppm_can_create_project', $wppm_can_create_project, $current_user->ID );
}
// Header button colors come from Settings > Project List Appearance; fall back to sane
// defaults so this still renders correctly before that option has ever been saved.
$appearance_settings = wp_parse_args(
  isset($appearance_settings) ? (array) $appearance_settings : array(),
  array(
    'list-header-button-background-color' => '#0052CC',
    'list-header-button-hover-color'      => '#0065ff',
    'list-header-button-text-color'       => '#fff',
  )
);
// Old default button colors -> modern indigo, unless Appearance was saved (also covers the Kanban view).
$wppmfunction->wppm_apply_modern_list_buttons( $appearance_settings, 'wppm-ap-project-list' );
?>
<form id="wppm_project_list_frm">
  <div id="wppm-container">
    <div id="wppm_project_list_container" class="wppm_bootstrap wppm-pl-shell">
      <script>window.wppm_current_proj_view = '<?php echo esc_js($current_view); ?>';</script>
      <div class="wppm-pl-header" id="wppm_heading_inline">
          <div class="wppm-pl-header-title">
            <div class="wppm-pl-header-title-row">
              <span class="wppm-heading-inline"><?php echo !empty($is_archieved) ? esc_html__('Archived Projects', 'taskbuilder') : esc_html__('Projects', 'taskbuilder'); ?></span>
              <span class="wppm-pl-header-count"><?php echo esc_html($stat_total); ?></span>
            </div>
            <span class="wppm-pl-header-subtitle"><?php echo esc_html_e('Manage and track all your projects in one place.','taskbuilder'); ?></span>
          </div>
          <div class="wppm-pl-header-actions">
            <?php if(!empty($is_archieved)){ ?>
            <button type="button" class="wppm-add-new-btn secondary" id="wppm_active_project_list_btn" title="<?php echo esc_attr__('Back to active projects','taskbuilder'); ?>" onclick="wppm_get_project_list()">
              <span class="wppm-pl-btn-icon" aria-hidden="true"><span class="dashicons dashicons-arrow-left-alt2"></span></span>
              <span><?php echo esc_html_e('Active Projects','taskbuilder');?></span>
            </button>
            <?php } elseif( ($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_manager'|| $wppm_current_user_capability == 'wppm_admin') && apply_filters( 'wppm_show_archive_project_btn', true ) ){ /* add-ons (e.g. BuddyPress groups) can hide it */ ?>
            <button type="button" class="wppm-add-new-btn secondary" id="wppm_archieve_project_btn" title="Archive Project" onclick="wppm_archieve_project_list()">
              <span class="wppm-pl-btn-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg></span>
              <span><?php echo esc_html_e('Archive Project','taskbuilder');?></span>
            </button>
            <?php } ?>
            <?php if($wppm_can_create_project){ ?>
            <button type="button" class="wppm-add-new-btn primary" id="wppm_add_new_project_btn" onclick="wppm_add_new_project()" style="background-color:<?php echo esc_attr($appearance_settings['list-header-button-background-color']); ?>;border-color:<?php echo esc_attr($appearance_settings['list-header-button-background-color']); ?>;color:<?php echo esc_attr($appearance_settings['list-header-button-text-color']); ?>;">
              <span class="wppm-pl-btn-icon"><img id="wppm_add_new_project_icon" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/plus_icon.svg'); ?>" alt=""></span>
              <span><?php echo esc_html_e('Add New Project','taskbuilder');?></span>
            </button>
            <?php } ?>
          </div>
      </div>
      <style>
        #wppm_add_new_project_btn:hover{
          background-color: <?php echo esc_attr($appearance_settings['list-header-button-hover-color']); ?>!important;
          border-color: <?php echo esc_attr($appearance_settings['list-header-button-hover-color']); ?>!important;
        }
      </style>
      <div class="wppm-pl-stats">
        <div class="wppm-pl-stat-card total<?php echo ($filter_by == 'all') ? ' is-selected' : ''; ?>" role="button" tabindex="0" title="<?php echo esc_attr__('Show all projects','taskbuilder'); ?>" aria-pressed="<?php echo ($filter_by == 'all') ? 'true' : 'false'; ?>" onclick="return wppm_apply_project_stat_filter('all','<?php echo esc_attr($is_archieved); ?>');" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
          <div class="wppm-pl-stat-icon"><span class="dashicons dashicons-portfolio"></span></div>
          <div class="wppm-pl-stat-body">
            <span class="wppm-pl-stat-label"><?php echo esc_html_e('Total Projects','taskbuilder'); ?></span>
            <span class="wppm-pl-stat-number"><?php echo esc_html($stat_total); ?></span>
            <span class="wppm-pl-stat-caption"><?php echo ( get_option('wppm_hide_completed_status_proj') == 0 ) ? esc_html__('Completed hidden','taskbuilder') : esc_html__('All time projects','taskbuilder'); ?></span>
          </div>
          <svg class="wppm-pl-stat-spark" viewBox="0 0 100 30" preserveAspectRatio="none"><polyline points="0,24 15,20 30,22 45,14 60,16 75,8 100,4"/></svg>
        </div>
        <div class="wppm-pl-stat-card active<?php echo ($filter_by == 'active') ? ' is-selected' : ''; ?>" role="button" tabindex="0" title="<?php echo esc_attr__('Show active projects','taskbuilder'); ?>" aria-pressed="<?php echo ($filter_by == 'active') ? 'true' : 'false'; ?>" onclick="return wppm_apply_project_stat_filter('active','<?php echo esc_attr($is_archieved); ?>');" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
          <div class="wppm-pl-stat-icon"><span class="dashicons dashicons-chart-line"></span></div>
          <div class="wppm-pl-stat-body">
            <span class="wppm-pl-stat-label"><?php echo esc_html_e('Active Projects','taskbuilder'); ?></span>
            <span class="wppm-pl-stat-number"><?php echo esc_html($stat_active); ?></span>
            <span class="wppm-pl-stat-caption"><?php echo esc_html_e('Currently active','taskbuilder'); ?></span>
          </div>
          <svg class="wppm-pl-stat-spark" viewBox="0 0 100 30" preserveAspectRatio="none"><polyline points="0,10 15,16 30,12 45,20 60,14 75,18 100,10"/></svg>
        </div>
        <div class="wppm-pl-stat-card completed<?php echo ($filter_by == '4') ? ' is-selected' : ''; ?>" role="button" tabindex="0" title="<?php echo esc_attr__('Show completed projects','taskbuilder'); ?>" aria-pressed="<?php echo ($filter_by == '4') ? 'true' : 'false'; ?>" onclick="return wppm_apply_project_stat_filter('4','<?php echo esc_attr($is_archieved); ?>');" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
          <div class="wppm-pl-stat-icon"><span class="dashicons dashicons-yes-alt"></span></div>
          <div class="wppm-pl-stat-body">
            <span class="wppm-pl-stat-label"><?php echo esc_html_e('Completed','taskbuilder'); ?></span>
            <span class="wppm-pl-stat-number"><?php echo esc_html($stat_completed); ?></span>
            <span class="wppm-pl-stat-caption"><?php echo esc_html_e('Successfully done','taskbuilder'); ?></span>
          </div>
          <svg class="wppm-pl-stat-spark" viewBox="0 0 100 30" preserveAspectRatio="none"><polyline points="0,26 15,22 30,24 45,16 60,18 75,10 100,6"/></svg>
        </div>
        <div class="wppm-pl-stat-card overdue<?php echo ($filter_by == 'overdue') ? ' is-selected' : ''; ?>" role="button" tabindex="0" title="<?php echo esc_attr__('Show overdue projects','taskbuilder'); ?>" aria-pressed="<?php echo ($filter_by == 'overdue') ? 'true' : 'false'; ?>" onclick="return wppm_apply_project_stat_filter('overdue','<?php echo esc_attr($is_archieved); ?>');" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
          <div class="wppm-pl-stat-icon"><span class="dashicons dashicons-clock"></span></div>
          <div class="wppm-pl-stat-body">
            <span class="wppm-pl-stat-label"><?php echo esc_html_e('Overdue','taskbuilder'); ?></span>
            <span class="wppm-pl-stat-number"><?php echo esc_html($stat_overdue); ?></span>
            <span class="wppm-pl-stat-caption"><?php echo esc_html_e('Needs attention','taskbuilder'); ?></span>
          </div>
          <svg class="wppm-pl-stat-spark" viewBox="0 0 100 30" preserveAspectRatio="none"><polyline points="0,8 15,14 30,10 45,18 60,12 75,20 100,16"/></svg>
        </div>
      </div>
      <div class="wppm-pl-toolbar">
        <div class="wppm-pl-toolbar-filters">
          <div class="wppm-pl-view-toggle" role="group" aria-label="<?php echo esc_attr__('View','taskbuilder'); ?>">
            <button type="button" class="wppm-pl-view-btn<?php echo ($current_view !== 'kanban') ? ' active' : ''; ?>" onclick="return wppm_switch_project_view('list',<?php echo esc_attr($is_archieved) ?>);"><span class="dashicons dashicons-editor-justify"></span><?php echo esc_html_e('List','taskbuilder'); ?></button>
            <button type="button" class="wppm-pl-view-btn<?php echo ($current_view === 'kanban') ? ' active' : ''; ?>" onclick="return wppm_switch_project_view('kanban',<?php echo esc_attr($is_archieved) ?>);"><span class="dashicons dashicons-screenoptions"></span><?php echo esc_html_e('Kanban','taskbuilder'); ?></button>
          </div>
          <div id="wppm_project_filter_container">
            <div class="wppm-bulk-actions" style="margin-bottom: 10px;">
              <button
                id="wppm-bulk-actions-btn"
                class="wppm-button small secondary"
                type="button"
                style="display:none;padding:14px;font: 13px Helvetica Neue, Arial, Helvetica, sans-serif !important"
                data-popover="wppm-bulk-actions">
                <?php esc_attr_e( 'Bulk Actions ', 'taskbuilder' ); ?><img style="color:#313042" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/wppm_chevron_down_icon.svg'); ?>" alt="chevron_down">
              </button>
              <div id="wppm-bulk-actions" class="gpopover wppm-popover-menu wppm-proj-bulk-actions">
                <div class="wppm-popover-menu-item" onclick="wppm_bulk_change_status('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_change_status' ) ); ?>');">
                  <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/gps-navigation.svg'); ?>" alt="status"><?php echo esc_html_e('Change Status','taskbuilder'); ?></span>
                </div>
                <div class="wppm-popover-menu-item" onclick="wppm_bulk_change_category('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_change_category' ) ); ?>');">
                  <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/tags.svg'); ?>" alt="category"><?php echo esc_html_e('Change Category','taskbuilder'); ?></span>
                </div>
                <div class="wppm-popover-menu-item" onclick="wppm_bulk_assign_users('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_assign_users' ) ); ?>');">
                  <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/users.svg'); ?>" alt="users"><?php echo esc_html_e('Assign Co-workers','taskbuilder'); ?></span>
                </div>
                <?php if(empty($is_archieved)){ ?>
                <div class="wppm-popover-menu-item" onclick="wppm_bulk_archive_projects(1,'<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_archive_projects' ) ); ?>');">
                  <span><span class="dashicons dashicons-archive" style="margin-right:5px;" aria-hidden="true"></span><?php echo esc_html_e('Archive','taskbuilder'); ?></span>
                </div>
                <?php } else { ?>
                <div class="wppm-popover-menu-item" onclick="wppm_bulk_archive_projects(0,'<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_archive_projects' ) ); ?>');">
                  <span><span class="dashicons dashicons-undo" style="margin-right:5px;" aria-hidden="true"></span><?php echo esc_html_e('Restore','taskbuilder'); ?></span>
                </div>
                <?php } ?>
                <div class="wppm-popover-menu-item" onclick="wppm_bulk_delete_project('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_assign_users' ) ); ?>');">
                  <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash-alt-solid.svg'); ?>" alt="delete"><?php echo esc_html_e('Delete','taskbuilder'); ?></span>
                </div>
              </div>
            </div>
            <?php
            // Status colors for the dropdown's dots (Settings > Project Statuses).
            $wppm_pf_colors = $wpdb->get_results( "SELECT id, bg_color FROM {$wpdb->prefix}wppm_project_statuses", OBJECT_K );
            $wppm_pf_color  = function( $id ) use ( $wppm_pf_colors ) {
              return isset( $wppm_pf_colors[ $id ] ) ? $wppm_pf_colors[ $id ]->bg_color : '';
            };
            ?>
            <div class="wppm-filter-item">
              <label for="wppm_project_filter"> <?php echo esc_html_e('Filter','taskbuilder');?></label>
              <select id="wppm_project_filter" name="wppm_project_filter" onchange="wppm_apply_project_filter(<?php echo $is_archieved ?>)">
                <option value="all"<?php echo ($filter_by == "all")? 'selected':""?>><?php echo esc_html_e('All','taskbuilder');?></option>
                <option value="active" <?php echo ($filter_by == "active")? 'selected':""?>><?php echo esc_html_e('Active','taskbuilder');?></option>
                <option style="<?php echo esc_attr($new_style) ?>" value="1" data-color="<?php echo esc_attr( $wppm_pf_color(1) ); ?>" <?php echo ($filter_by == "1")? 'selected':""?>><?php echo  esc_html($new_status_name);?></option>
                <option style="<?php echo esc_attr($inp_status_style) ?>" value="2" data-color="<?php echo esc_attr( $wppm_pf_color(2) ); ?>" <?php echo ($filter_by == "2")? 'selected':""?>><?php echo  esc_html($inp_status_name);?></option>
                <option style="<?php echo esc_attr($hold_status_style) ?>" value="3" data-color="<?php echo esc_attr( $wppm_pf_color(3) ); ?>" <?php echo ($filter_by == "3")? 'selected':""?>><?php echo  esc_html($hold_status_name);?></option>
                <option style="<?php echo esc_attr($complete_status_style) ?>" value="4" data-color="<?php echo esc_attr( $wppm_pf_color(4) ); ?>" <?php echo ($filter_by == "4")? 'selected':""?>><?php echo  esc_html($completed_status_name);?></option>
                <option value="mine" <?php echo ($filter_by == "mine")? 'selected':""?>><?php echo  esc_html_e('Mine','taskbuilder');?></option>
                <option value="unassigned" <?php echo ($filter_by == "unassigned")? 'selected':""?>><?php echo  esc_html_e('Unassigned','taskbuilder');?></option>
                <option value="overdue" <?php echo ($filter_by == "overdue")? 'selected':""?>><?php echo  esc_html_e('Overdue','taskbuilder');?></option>
                <?php if(empty($is_archieved)){ /* opens the archived list (same as "Archive Project"); "Active Projects" there comes back */ ?>
                <option value="archived"><?php echo esc_html_e('Archived','taskbuilder');?></option>
                <?php } ?>
              </select>
              <script>
              /* Modern dropdown (wppm_fancy_select() in admin.js). The native <select> stays (hidden)
                 and keeps its value + onchange, so every existing filter call works unchanged. */
              jQuery(function () {
                if (typeof wppm_fancy_select !== 'function') { return; } // older cached admin.js: plain select
                wppm_fancy_select('#wppm_project_filter', {
                  groups: <?php echo wp_json_encode( array(
                    'view'   => __( 'View', 'taskbuilder' ),
                    'status' => __( 'Status', 'taskbuilder' ),
                    'more'   => __( 'More', 'taskbuilder' ),
                  ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>,
                  defaultGroup: 'status',
                  meta: {
                    all: ['view', 'dashicons-screenoptions'],
                    active: ['view', 'dashicons-portfolio'],
                    mine: ['view', 'dashicons-admin-users'],
                    unassigned: ['view', 'dashicons-businessperson'],
                    overdue: ['view', 'dashicons-clock'],
                    archived: ['more', 'dashicons-archive']
                  }
                });
              });
              </script>
            </div>
            <div class="tb-filters">
              <div class="tb-filter-bar">
                <span id="tb-advanced-toggle" class="tb-btn">
                  <span class="dashicons dashicons-filter"></span> <?php echo esc_html_e('Filters', 'taskbuilder'); ?>
                </span>
                <div id="tb-active-filters" class="tb-chips"></div>
                <div id="tb-advanced-panel" class="tb-popover">
                  <div class="tb-mobile-header">
                    <span><?php echo esc_html_e('Filters', 'taskbuilder'); ?></span>
                    <button type="button" id="tb-close-filters">✕</button>
                  </div>
                  <div class="tb-arrow"></div>
                  <div class="tb-section">
                    <h4> <?php echo esc_html_e('Created By', 'taskbuilder'); ?></h4>
                    <select id="tb-created-by" class="form-control" multiple>
                      <?php if(!empty($pb_users)){ foreach($pb_users as $pb_user): ?>
                        <option value="<?php echo esc_attr($pb_user->ID); ?>"><?php echo esc_html($pb_user->display_name); ?></option>
                      <?php endforeach; } ?>
                    </select>
                    <h4> <?php echo esc_html_e('Co-workers', 'taskbuilder'); ?></h4>
                    <select id="tb-assigned" class="form-control" multiple>
                      <?php
                      if(!empty($all_assigned_proj_users)){
                        foreach($all_assigned_proj_users as $auid){
                          $auser = get_userdata($auid);
                          if($auser){ ?>
                          <option value="<?php echo esc_attr($auid); ?>"><?php echo esc_html($auser->display_name); ?></option>
                        <?php }
                        }
                      }
                      ?>
                    </select>
                  </div>
                  <div class="tb-section">
                    <h4> <?php echo esc_html_e('Category', 'taskbuilder'); ?></h4>
                    <select id="tb-category" class="form-control" multiple>
                      <?php if(!empty($categories)){ foreach($categories as $pb_cat){ ?>
                        <option value="<?php echo esc_attr($pb_cat->id); ?>"><?php echo esc_html($pb_cat->name); ?></option>
                      <?php } } ?>
                    </select>
                  </div>
                  <div class="tb-section">
                    <h4> <?php echo esc_html_e('Date', 'taskbuilder'); ?></h4>
                    <input type="date" class="form-control" id="tb-start-date">
                    <input type="date" class="form-control" id="tb-end-date">
                  </div>
                  <div id="tb-filter-actions">
                    <button class="wppm-submit-btn" id="tb-apply-filter" type="button"><?php echo esc_html_e('Apply', 'taskbuilder'); ?></button>
                    <button class="wppm_reset_btn" id="tb-reset-filter" type="button"><?php echo esc_html_e('Reset', 'taskbuilder'); ?></button>
                  </div>
                </div>
              </div>
              <div id="tb-backdrop"></div>
            </div>
            <div class="wppm_display_submit">
              <div class="wppm-filter-actions">
                  <span class="wppm-link wppm-pl-reset-link" onclick="wppm_pl_reset_filter(<?php echo $is_archieved ?>)"><span class="dashicons dashicons-image-rotate"></span> <?php echo esc_html_e('Reset','taskbuilder');?></span>
              </div>
            </div>
          </div>
        </div>
        <div id="wppm_project_and_task_search" class="wppm-pl-search">
          <img width="25px" id="wppm_project_search_filter_img" class="wppm-pl-search-icon" height="15px" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/search.svg'); ?>" alt="search">
          <input type="search" id="wppm_project_search_filter" name="wppm_project_search_filter" class="form-control form-control-sm wppm-pl-search-input" aria-controls="selection-datatable" placeholder="<?php echo esc_attr__('Search','taskbuilder');?>" value="<?php echo (!empty($search_tag)) ? esc_attr($search_tag) : "" ?>">
        </div>
      </div>
      <script>
        jQuery('#wppm-more-actions-btn, #wppm-bulk-actions-btn').gpopover({width: 200});
        jQuery( document ).ready( function( jQuery ) {
          jQuery("input[name='wppm_project_search_filter']").off('keypress').on('keypress', function(e) {
            if (e.which == 13) {
              wppm_project_search_filter(<?php echo $is_archieved ?>);
            }
          });

          let createdBy = <?php echo wp_json_encode(array_map('strval', $advanced_filter['created_by'] ?? [])); ?>;
          let assignedUsers = <?php echo wp_json_encode(array_map('strval', $advanced_filter['assigned'] ?? [])); ?>;
          let categoryIds = <?php echo wp_json_encode(array_map('strval', $advanced_filter['category'] ?? [])); ?>;
          jQuery('#tb-created-by').select2({ width: '100%', dropdownParent: jQuery('#tb-advanced-panel') });
          jQuery('#tb-assigned').select2({ width: '100%', dropdownParent: jQuery('#tb-advanced-panel') });
          jQuery('#tb-category').select2({ width: '100%', dropdownParent: jQuery('#tb-advanced-panel') });
          jQuery('#tb-created-by').val(createdBy).trigger('change');
          jQuery('#tb-assigned').val(assignedUsers).trigger('change');
          jQuery('#tb-category').val(categoryIds).trigger('change');
          jQuery('#tb-start-date').val('<?php echo esc_attr($advanced_filter['start_date'] ?? ''); ?>');
          jQuery('#tb-end-date').val('<?php echo esc_attr($advanced_filter['end_date'] ?? ''); ?>');

          window.projectFilters = window.projectFilters || {
            created_by: createdBy,
            assigned: assignedUsers,
            category: categoryIds,
            start_date: '<?php echo esc_js($advanced_filter['start_date'] ?? ''); ?>',
            end_date: '<?php echo esc_js($advanced_filter['end_date'] ?? ''); ?>'
          };

          jQuery(document).off("click", "#tb-apply-filter").on("click", "#tb-apply-filter", function (e) {
            e.preventDefault();
            window.projectFilters = {
              created_by: jQuery("#tb-created-by").val() || [],
              assigned: jQuery("#tb-assigned").val() || [],
              category: jQuery("#tb-category").val() || [],
              start_date: jQuery("#tb-start-date").val() || "",
              end_date: jQuery("#tb-end-date").val() || ""
            };
            renderActiveFilters(window.projectFilters);
            setProjectListFilterCookie(window.projectFilters);
            triggerProjectFilter(1, window.projectFilters, <?php echo (int) $is_archieved; ?>);
          });

          jQuery(document).off("click", ".tb-remove").on("click", ".tb-remove", function () {
            let key = jQuery(this).attr("data-key");
            let value = jQuery(this).attr("data-value");
            if (key === "date") {
              window.projectFilters.start_date = "";
              window.projectFilters.end_date = "";
              jQuery("#tb-start-date").val("");
              jQuery("#tb-end-date").val("");
            } else {
              window.projectFilters[key] = (window.projectFilters[key] || [])
                .map(String)
                .filter(v => v !== String(value));
              jQuery(`#tb-${key}`).val(window.projectFilters[key]).trigger("change");
            }
            jQuery(this).closest(".tb-chip").remove();
            syncUIWithFilters(window.projectFilters);
            setProjectListFilterCookie(window.projectFilters);
            triggerProjectFilter(1, window.projectFilters, <?php echo (int) $is_archieved; ?>);
          });

          jQuery(document).off("click", "#tb-reset-filter").on("click", "#tb-reset-filter", function () {
            resetProjectFilters(<?php echo (int) $is_archieved; ?>);
          });

          let savedProjectFilters = getProjectListFilterCookie();
          if (savedProjectFilters && typeof savedProjectFilters === "object") {
            window.projectFilters = {
              created_by: savedProjectFilters.created_by || [],
              assigned: savedProjectFilters.assigned || [],
              category: savedProjectFilters.category || [],
              start_date: savedProjectFilters.start_date || "",
              end_date: savedProjectFilters.end_date || ""
            };
          }
          setTimeout(function () {
            syncUIWithFilters(window.projectFilters);
            renderActiveFilters(window.projectFilters);
          }, 100);

          jQuery(document).off("click", "#tb-advanced-toggle").on("click", "#tb-advanced-toggle", function (e) {
            e.stopPropagation();
            jQuery("#tb-advanced-panel").toggleClass("tb-open");
          });
          jQuery(document).off("click", "#tb-backdrop").on("click", "#tb-backdrop", function () {
            jQuery("#tb-advanced-panel").removeClass("tb-open");
            jQuery(this).removeClass("active");
          });
          jQuery(document).off("click.tbProjOutside").on("click.tbProjOutside", function (e) {
            if (window.innerWidth > 768) {
              if (!jQuery(e.target).closest("#tb-advanced-panel, #tb-advanced-toggle").length) {
                jQuery("#tb-advanced-panel").removeClass("tb-open");
              }
            }
          });
          jQuery(document).off("click", "#tb-close-filters").on("click", "#tb-close-filters", function () {
            jQuery("#tb-advanced-panel").removeClass("tb-open");
            jQuery("#tb-backdrop").removeClass("active");
          });
        });
      </script>
