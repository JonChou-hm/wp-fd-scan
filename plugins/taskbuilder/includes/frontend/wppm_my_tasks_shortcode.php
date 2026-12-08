<?php
/**
 * [wppm_my_tasks] — frontend My Tasks (e.g. /my-tasks/).
 *
 * The same screen as wp-admin > Taskbuilder > My Tasks (includes/admin/tasks/wppm_my_tasks.php,
 * list loaded over AJAX by wppm_get_my_tasks.php): tasks assigned to the current user, with the
 * All / Today / Upcoming / Overdue / Completed tabs, filters and search. Task rows open the
 * frontend Tasks page. Logged-out visitors get the plugin's sign-in form.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

wp_enqueue_style( 'wppm-admin-css' );
wp_enqueue_script( 'jquery' );

if ( ! is_user_logged_in() ) {
  wp_enqueue_style( 'wppm-bootstrap-css' );
  wp_enqueue_style( 'wppm-frontend-dashboard-css' );
  wp_enqueue_script( 'wppm-public' );
  ?>
  <div class="wppm_bootstrap wppm-fd wppm-fd-signin">
    <div id="wppm_project_container"></div>
  </div>
  <?php
  add_action( 'wp_footer', function () { ?>
    <script>jQuery(function(){ if (typeof wppm_sign_in === 'function') { wppm_sign_in(); } });</script>
  <?php }, 99 );
  return;
}

wp_enqueue_style( 'wppm-my-tasks-saas-css' );
wp_enqueue_style( 'wppm-frontend-dashboard-css' );
wp_enqueue_script( 'wppm-my-tasks' );
?>
<div class="wppm-mt-front">
  <?php include WPPM_ABSPATH . 'includes/admin/tasks/wppm_my_tasks.php'; ?>
</div>
