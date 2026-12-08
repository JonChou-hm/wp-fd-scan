<?php
/**
 * Project > Gantt / Calendar tab (AJAX: wppm_get_project_tasks_timeline_view).
 * Same frame as the Kanban View tab (wppm_get_project_tasks_kanban_view.php): project header + tabs,
 * then the timeline view scoped to this project.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $current_user, $wppmfunction;
$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
if ( ! $id ) { exit; }
$project_data = $wppmfunction->get_project( $id );
if ( empty( $project_data ) ) { exit; }
$project = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d", $id ) );
$appearance_settings = get_option( 'wppm-ap-individual-project' );
// Untouched default button colors -> modern indigo + button hierarchy; saved colors are kept.
$wppm_op_modern_btns = $wppmfunction->wppm_apply_modern_op_buttons( $appearance_settings );
$wppm_public_projects_permission = get_option( 'wppm_public_projects_permission' );
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
// Same count as the Overview tab bar: top-level, non-archived tasks of this project.
$wppm_op_total = (int) $wpdb->get_var( $wpdb->prepare(
  "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE project = %d AND (parent_task_id = 0 OR parent_task_id IS NULL) AND is_archived = 0",
  $id
) );
$wppm_tv_view_req = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'gantt';
// Pro views only (Gantt Chart / Calendar add-ons); fall back to whichever one is enabled.
if ( wppm_task_view_enabled( $wppm_tv_view_req ) ) {
  $wppm_op_active_tab = $wppm_tv_view_req;
} else {
  $wppm_op_active_tab = wppm_task_view_enabled( 'gantt' ) ? 'gantt' : ( wppm_task_view_enabled( 'calendar' ) ? 'calendar' : '' );
}
$_POST['view'] = $wppm_op_active_tab;
?>
<form id="wppm_open_project_timeline_view" method="post" class="wppm-op-shell" style="--op-accent:<?php echo esc_attr( $appearance_settings['menu-button-bg-color'] ); ?>;" onsubmit="return false;">
  <?php include WPPM_ABSPATH . 'includes/admin/projects/open_project/wppm_project_view_header.php'; ?>
  <div class="wppm_bootstrap">
    <div id="wppm_task_container" class="wppm-project-tasks-container">
      <?php include WPPM_ABSPATH . 'includes/admin/tasks/wppm_get_tasks_timeline_view.php'; ?>
    </div>
    <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
      <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg' ); ?>" alt="success"> <span class="wppm_alert_text"></span>
    </div>
    <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
      <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg' ); ?>" alt="warning-triangle"> <span class="wppm_alert_text"></span>
    </div>
  </div>
</form>
