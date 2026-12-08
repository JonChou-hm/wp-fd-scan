<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$current_user,$wppmfunction;
$id = isset($_POST) && isset($_POST['id']) ? intval(sanitize_text_field($_POST['id'])) : 0;
if (!isset($id)) {exit;}
$appearance_settings = get_option("wppm-ap-individual-project");
// Untouched default button colors -> modern indigo + button hierarchy; saved colors are kept.
$wppm_op_modern_btns = $wppmfunction->wppm_apply_modern_op_buttons( $appearance_settings );
$settings = get_option("wppm-ap-modal");
$wppm_public_projects_permission = get_option('wppm_public_projects_permission');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$project = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}wppm_project where id = '".esc_sql($id)."'" );
$orderby_sql = esc_sql(sanitize_sql_orderby("create_time DESC"));
$project_data = $wppmfunction->get_project($id);
if(empty($project_data)){
  exit;
}
$project_users = explode(",",$project_data['users']);
 if(!empty($id)){
    $public_proj_meta = $wpdb->get_var( "SELECT meta_value FROM {$wpdb->prefix}wppm_project_meta where project_id= '".esc_sql($id)."' AND meta_key='public_project'");
}else{
    $public_proj_meta ="";
}
/**
 * PRIORITIES
 */
$priorities = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}wppm_task_priorities ORDER BY id ASC");
/**
 * USERS
 */
$users = get_users(array( 'orderby' => 'display_name','order'   => 'ASC'));
/**
 * ASSIGNED USERS
 */
$assigned_rows = $wpdb->get_col( "SELECT users FROM {$wpdb->prefix}wppm_task WHERE users IS NOT NULL AND users != ''");
$all_assigned = array();
if (!empty($assigned_rows)) {
    foreach ($assigned_rows as $row) {
        // Handle comma separated IDs
        $ids = explode(',', $row);
        foreach ($ids as $uid) {
          $uid = absint(trim($uid));
          if ($uid > 0) {
            $all_assigned[$uid] = $uid;
          }
        }
    }
}
// Final unique IDs
$all_assigned = array_values($all_assigned);
$advanced_filter = [];
if (isset($_POST['filters'])) {
    // JSON string from AJAX
    if (is_string($_POST['filters'])) {
        $decoded = json_decode(
            wp_unslash($_POST['filters']),
            true
        );
        if (is_array($decoded)) {
          $advanced_filter = [
              'created_by' => array_map(
                  'absint',
                  (array) ($decoded['created_by'] ?? [])
              ),
              'assigned' => array_map(
                  'absint',
                  (array) ($decoded['assigned'] ?? [])
              ),
              'priority' => array_map(
                  'absint',
                  (array) ($decoded['priority'] ?? [])
              ),
              'start_date' => sanitize_text_field(
                  $decoded['start_date'] ?? ''
              ),
              'end_date' => sanitize_text_field(
                  $decoded['end_date'] ?? ''
              ),
        ];
        }
    }
}
?>
<?php
// Same count as the Overview tab bar: top-level, non-archived tasks of this project.
$wppm_op_total = (int) $wpdb->get_var( $wpdb->prepare(
  "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE project = %d AND (parent_task_id = 0 OR parent_task_id IS NULL) AND is_archived = 0",
  $id
) );
?>
<form id="wppm_open_project_kanban_view" method="post" class="wppm-op-shell" style="--op-accent:<?php echo esc_attr($appearance_settings['menu-button-bg-color']); ?>;">
  <?php
  $wppm_op_active_tab = 'kanban';
  include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_project_view_header.php';
  ?>
   <div class="wppm_bootstrap">
      <div id="wppm_task_container" class="wppm-project-tasks-container">
        <?php include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_view_project_tasks.php'; ?>
      </div>
      <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
        <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg'); ?>" alt="success"> <span class="wppm_alert_text"></span>
      </div>
      <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
        <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg'); ?>" alt="warning-triangle"> <span class="wppm_alert_text"></span>
      </div>
    </div>
    <!-- Pop-up snippet start -->
    <div id="wppm_task_popup_background" style="display:none;"></div>
      <div id="wppm_task_popup_container" style="display:none;">
        <div class="wppm_bootstrap">
          <div class="row">
            <div id="wppm_task_popup" class="col-xs-10 col-xs-offset-1 col-sm-10 col-sm-offset-1 col-md-8 col-md-offset-2 col-lg-6 col-lg-offset-3">
              <div id="wppm_task_popup_title" class="row" ><h3><?php echo esc_html_e('Modal Title','taskbuilder');?></h3></div>
              <div id="wppm_task_popup_body" class="row"><?php echo esc_html_e('I am body!','taskbuilder');?></div>
              <div id="wppm_task_popup_footer" class="row">
                <button type="button" class="btn wppm_task_popup_close"><?php echo esc_html_e('Close','taskbuilder');?></button>
                <button type="button" class="btn wppm_task_popup_action"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <style>
      #wppm_task_popup_title{
        background-color: <?php echo esc_attr($settings['header-bg-color'])?>;
      }
      #wppm_task_popup_title h3{
        color:<?php echo esc_attr( $settings['header-text-color'])?>;
      }
      #wppm_task_popup_body{
        background-color: <?php echo esc_attr($settings['body-bg-color'])?>!important;
      }
      #wppm_task_popup_body label{
        color:<?php echo esc_attr( $settings['body-label-color'])?>;
      }
      #wppm_task_popup_body input{
        color:<?php echo esc_attr( $settings['body-text-color'])?>;
      }
      #wppm_task_popup_body select{
        color:<?php echo esc_attr( $settings['body-text-color'])?>;
      }
      #wppm_task_popup_body span {
        color:<?php echo esc_attr( $settings['body-text-color'])?>;
      }
      #wppm_task_popup_body .select2-results__options {
        color:<?php echo esc_attr( $settings['body-text-color'])?>;
      }
    </style>
    <input type = "hidden" name="wppm_proj_id" id="wppm_proj_id" value="<?php echo esc_attr($id);?>">
</form>
<script type="text/javascript">
  jQuery(document).ready(function(){
    let createdBy = <?php echo wp_json_encode(array_map('strval', $advanced_filter['created_by'] ?? [])); ?>;
    let assigned = <?php echo wp_json_encode(array_map('strval', $advanced_filter['assigned'] ?? [])); ?>;
    let priority = <?php echo wp_json_encode(array_map('strval', $advanced_filter['priority'] ?? [])); ?>;
    <?php if(isset($id) && !empty($id)){ ?>
            window.KanbanFilters = window.KanbanFilters || {
                created_by: [],
                assigned: [],
                priority: [],
                start_date: "",
                end_date: "",
                id: "<?php echo esc_attr($id); ?>"
            };
            let KanbanFilters = window.KanbanFilters;
    <?php } 
    else { ?>
      window.filters = window.filters || {
        created_by: [],
        assigned: [],
        priority: [],
        start_date: "",
        end_date: "",
        id: "<?php echo esc_attr($id); ?>"
      };
      let filters = window.filters;
<?php } ?>
    jQuery('#tb-created-by').val(createdBy).trigger('change');
    jQuery('#tb-assigned').val(assigned).trigger('change');
    jQuery('#tb-priority').val(priority).trigger('change');
    jQuery('#tb-start-date').val('<?php echo esc_attr($advanced_filter['start_date'] ?? ''); ?>');
    jQuery('#tb-end-date').val('<?php echo esc_attr($advanced_filter['end_date'] ?? ''); ?>');
    <?php if(isset($id) && !empty($id)){ ?>
            KanbanFilters.created_by = createdBy;
            KanbanFilters.assigned = assigned;
            KanbanFilters.priority = priority;
            KanbanFilters.start_date = jQuery('#tb-start-date').val() || "";
            KanbanFilters.end_date = jQuery('#tb-end-date').val() || "";
            renderActiveFilters(KanbanFilters);
    <?php } else { ?>
            filters.created_by = createdBy;
            filters.assigned = assigned;
            filters.priority = priority;
            filters.start_date = jQuery('#tb-start-date').val() || "";
            filters.end_date = jQuery('#tb-end-date').val() || "";
            renderActiveFilters(filters);
    <?php } ?>
    jQuery(document)
    .off("click", "#tb-apply-filter")
    .on("click", "#tb-apply-filter", function (e) {
        e.preventDefault();
        <?php if(isset($id) && !empty($id)){ ?>
                KanbanFilters.created_by = jQuery("#tb-created-by").val() || [];
                KanbanFilters.assigned = (jQuery("#tb-assigned").val() || []).map(String);                
                KanbanFilters.priority   = jQuery("#tb-priority").val() || [];
                KanbanFilters.start_date = jQuery("#tb-start-date").val() || "";
                KanbanFilters.end_date   = jQuery("#tb-end-date").val() || "";
                KanbanFilters.id = "<?php echo esc_attr($id); ?>";
                renderActiveFilters(KanbanFilters);
                setKanbanFilterCookie(KanbanFilters);
        <?php } else{?>
      filters.created_by = jQuery("#tb-created-by").val() || [];
      filters.assigned = (jQuery("#tb-assigned").val() || []).map(String);      
      filters.priority = (jQuery("#tb-priority").val() || []).map(String);      
      filters.start_date = jQuery("#tb-start-date").val() || "";
      filters.end_date   = jQuery("#tb-end-date").val() || "";
      filters.id = "<?php echo esc_attr($id); ?>";
      renderActiveFilters(filters);
      setFilterCookie(filters);
      <?php } ?>
  <?php if(isset($id) && !empty($id)){ ?>
          triggerFilter(1, KanbanFilters,'kanban',<?php echo esc_attr($id); ?>);
  <?php } 
    else{ ?>
          triggerFilter(1,filters,'grid',<?php echo esc_attr($id); ?>);
  <?php } ?>
    });
  	jQuery(document).on("click", ".tb-remove", function () {
			let key = jQuery(this).attr("data-key");
			let value = jQuery(this).attr("data-value");
			// DATE REMOVE
			if (key === "date") {
        <?php if(isset($id) && !empty($id)){ ?>
                KanbanFilters.start_date = "";
                KanbanFilters.end_date = "";
                jQuery("#tb-start-date").val("");
				        jQuery("#tb-end-date").val("");
                // remove chip
                jQuery(this).closest(".tb-chip").remove();
                // sync + save
                syncUIWithFilters(KanbanFilters);
                setKanbanFilterCookie(KanbanFilters);
                // reload
                triggerFilter(1, KanbanFilters, 'kanban', <?php echo esc_attr($id); ?>);
        <?php } else {?>
                filters.start_date = "";
                filters.end_date = "";
                jQuery("#tb-start-date").val("");
				        jQuery("#tb-end-date").val("");
                // remove chip
                jQuery(this).closest(".tb-chip").remove();
                // sync + save
                syncUIWithFilters(filters);
                setFilterCookie(filters);
                // reload
                triggerFilter(1, filters, 'grid',0);
            <?php } ?>
			} else {
         <?php if(isset($id) && !empty($id)){ ?>
                  KanbanFilters[key] = (KanbanFilters[key] || [])
                  .map(String)
                  .filter(v => v !== String(value));
                  jQuery(`#tb-${key}`)
                  .val((KanbanFilters[key] || []).map(String))
                  .trigger("change");
                  // REMOVE CHIP UI
                  jQuery(this).closest(".tb-chip").remove();
                  syncUIWithFilters(KanbanFilters);
                    // save cookie
                  setKanbanFilterCookie(KanbanFilters);
                  triggerFilter(1, KanbanFilters,'kanban',<?php echo esc_attr($id); ?>);
        <?php } else {?>
                   filters[key] = (filters[key] || [])
                  .map(String)
                  .filter(v => v !== String(value));
                  jQuery(`#tb-${key}`)
                  .val((filters[key] || []).map(String))
                  .trigger("change");
                  // REMOVE CHIP UI
                  jQuery(this).closest(".tb-chip").remove();
                  syncUIWithFilters(filters);
                  setFilterCookie(filters);
                  // reload data
                  triggerFilter(1,filters,'grid',0);
        <?php } ?>
			}});
     jQuery(document)
    .off("click", "#tb-reset-filter")
    .on("click", "#tb-reset-filter", function () {
    <?php if(isset($id) && !empty($id)){ ?>
        // CLEAR FILTER OBJECT
        window.KanbanFilters = {
            created_by: [],
            assigned: [],
            priority: [],
            start_date: "",
            end_date: "",
            id: "<?php echo esc_attr($id); ?>"
        };
        KanbanFilters = window.KanbanFilters;
        // CLEAR UI
        syncUIWithFilters(KanbanFilters);
        // CLEAR CHIPS
        jQuery("#tb-active-filters").html("");
        // CLEAR COOKIE
        setKanbanFilterCookie(KanbanFilters);
        // RELOAD
        triggerFilter(
            1,
            KanbanFilters,
            'kanban',
            <?php echo esc_attr($id); ?>
        );
    <?php } else { ?>
        // CLEAR FILTER OBJECT
        window.filters = {
            created_by: [],
            assigned: [],
            priority: [],
            start_date: "",
            end_date: "",
            id: 0
        };
        filters = window.filters;
        // CLEAR UI
        syncUIWithFilters(filters);
        // CLEAR CHIPS
        jQuery("#tb-active-filters").html("");
        // CLEAR COOKIE
        setFilterCookie(filters);
        // RELOAD
        triggerFilter(
            1,
            filters,
            'grid',
            0
        );
    <?php } ?>
    // CLOSE PANEL
    jQuery("#tb-advanced-panel").removeClass("tb-open");
    jQuery("#tb-backdrop").removeClass("active");
  });
});
</script>