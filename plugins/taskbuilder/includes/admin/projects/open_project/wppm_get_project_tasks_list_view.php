<?php
/**
 * Project "Tasks" tab rendered inline in #wppm_project_container (like the Kanban
 * View) instead of in the popup. Same project header/tabs as Kanban, and the same
 * task table as the popup (wppm_project_tasks_table.php), so its query filter
 * (wppm_get_project_tasks_query) applies exactly as before.
 * The popup endpoint (wppm_get_project_tasks) is kept unchanged for add-ons.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$current_user,$wppmfunction;
$id = isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : 0;
if (!$id) {exit;}
$project = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d", $id ) );
if (empty($project)) {exit;}
$appearance_settings = get_option("wppm-ap-individual-project");
// Untouched default button colors -> modern indigo + button hierarchy; saved colors are kept.
$wppm_op_modern_btns = $wppmfunction->wppm_apply_modern_op_buttons( $appearance_settings );
$wppm_public_projects_permission = get_option('wppm_public_projects_permission');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
// Same count as the Overview / Kanban tab bar: top-level, non-archived tasks of this project.
$wppm_op_total = (int) $wpdb->get_var( $wpdb->prepare(
  "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE project = %d AND (parent_task_id = 0 OR parent_task_id IS NULL) AND is_archived = 0",
  $id
) );
// A <div>, not a <form>: the task table below is its own form (#wppm_get_project_tasks_frm).
?>
<div id="wppm_open_project_tasks_view" class="wppm-op-shell" style="--op-accent:<?php echo esc_attr($appearance_settings['menu-button-bg-color']); ?>;">
  <?php
  $wppm_op_active_tab = 'tasks';
  include WPPM_ABSPATH.'includes/admin/projects/open_project/wppm_project_view_header.php';
  ?>
  <div class="wppm_bootstrap">
    <?php /* Same task list as the Tasks page, scoped to this project (like the Kanban View tab reuses the
             grid view). It reloads itself into this #wppm_task_container. */ ?>
    <div id="wppm_task_container" class="wppm-project-tasks-container" data-wppm-tl-project="<?php echo esc_attr($id); ?>">
      <?php
      $wppm_pt_project_id = $id; // the list reuses $id internally
      $_POST['project_id'] = $id;
      include WPPM_ABSPATH.'includes/admin/tasks/wppm_tasks_list.php';
      $id = $wppm_pt_project_id;
      ?>
    </div>
    <?php if ( ! empty( $filter_by ) ) : /* status filter the list opened with (posted, e.g. Completed, or remembered); later reloads keep it, see the list prefilter in admin.js */ ?>
    <script>document.getElementById('wppm_task_container').setAttribute('data-wppm-tl-filter', <?php echo wp_json_encode( (string) $filter_by ); ?>);</script>
    <?php endif; ?>
    <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
      <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg'); ?>" alt="success"> <span class="wppm_alert_text"></span>
    </div>
    <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
      <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg'); ?>" alt="warning-triangle"> <span class="wppm_alert_text"></span>
    </div>
  </div>
  <?php
  // Task popup: a task opened from this list shows its overview in place, and its Quick Edit /
  // Edit Task / status / users / creator dialogs open in #wppm_task_popup (same as the Kanban View tab).
  $settings = get_option("wppm-ap-modal");
  ?>
  <div id="wppm_task_popup_background" style="display:none;"></div>
  <div id="wppm_task_popup_container" style="display:none;">
    <div class="wppm_bootstrap">
      <div class="row">
        <div id="wppm_task_popup" class="col-xs-10 col-xs-offset-1 col-sm-10 col-sm-offset-1 col-md-8 col-md-offset-2 col-lg-6 col-lg-offset-3">
          <div id="wppm_task_popup_title" class="row"><h3><?php echo esc_html_e('Modal Title','taskbuilder');?></h3></div>
          <div id="wppm_task_popup_body" class="row"><?php echo esc_html_e('I am body!','taskbuilder');?></div>
          <div id="wppm_task_popup_footer" class="row">
            <button type="button" class="btn wppm_task_popup_close"><?php echo esc_html_e('Close','taskbuilder');?></button>
            <button type="button" class="btn wppm_task_popup_action"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
          </div>
        </div>
      </div>
    </div>
  </div>
  <style>
    #wppm_task_popup_title{ background-color: <?php echo esc_attr($settings['header-bg-color'])?>; }
    #wppm_task_popup_title h3{ color:<?php echo esc_attr( $settings['header-text-color'])?>; }
    #wppm_task_popup_body{ background-color: <?php echo esc_attr($settings['body-bg-color'])?>!important; }
    #wppm_task_popup_body label{ color:<?php echo esc_attr( $settings['body-label-color'])?>; }
    #wppm_task_popup_body input,
    #wppm_task_popup_body select,
    #wppm_task_popup_body span,
    #wppm_task_popup_body .select2-results__options{ color:<?php echo esc_attr( $settings['body-text-color'])?>; }
  </style>
  <input type="hidden" name="wppm_proj_id" id="wppm_proj_id" value="<?php echo esc_attr($id);?>">
</div>
