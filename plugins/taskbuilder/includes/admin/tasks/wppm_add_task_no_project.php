<?php
/**
 * Shown instead of the Add New Task form when the current user has no project
 * they may add tasks to (included by wppm_add_new_task.php). Explains the next
 * step for this user rather than showing a form with an empty project list.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$wppm_nt_can_create  = WPPM_Functions::wppm_current_user_can_create_project();
$wppm_nt_member_ids  = WPPM_Functions::wppm_get_member_project_ids_for_current_user();
$wppm_nt_is_frontend = WPPM_Functions::wppm_is_frontend_request();
$wppm_nt_pages       = get_option( 'wppm-page-settings' );

if ( $wppm_nt_is_frontend ) {
	$wppm_nt_project_url = ! empty( $wppm_nt_pages['project-url-page'] ) ? get_permalink( $wppm_nt_pages['project-url-page'] ) : '';
} else {
	$wppm_nt_project_url = admin_url( 'admin.php?page=wppm-projects&action=add' );
}
$wppm_nt_projects_url = $wppm_nt_is_frontend
	? $wppm_nt_project_url
	: admin_url( 'admin.php?page=wppm-projects&action=view' );

if ( $wppm_nt_can_create ) {
	$wppm_nt_text = __( 'Tasks belong to a project. Create a project first, add its members, and then create tasks for them.', 'taskbuilder' );
} elseif ( $wppm_nt_member_ids ) {
	// Member of projects, but not allowed to add tasks in any of them.
	$wppm_nt_text = __( 'You are a member of a project, but you are not allowed to create tasks in it. Ask the project manager to create the task, or to give you permission.', 'taskbuilder' );
} else {
	$wppm_nt_text = __( 'Projects are created by a Taskbuilder administrator or manager. Ask them to add you to a project, or to give you permission to create projects.', 'taskbuilder' );
}
?>
<div class="wppm_bootstrap wppm-gs-empty" role="status">
	<span class="wppm-gs-empty-icon dashicons dashicons-portfolio" aria-hidden="true"></span>
	<h2 class="wppm-gs-empty-title"><?php esc_html_e( 'You need access to a project before creating tasks.', 'taskbuilder' ); ?></h2>
	<p class="wppm-gs-empty-text"><?php echo esc_html( $wppm_nt_text ); ?></p>
	<div class="wppm-gs-empty-actions">
		<?php if ( $wppm_nt_can_create && $wppm_nt_project_url ) { ?>
			<a class="wppm-gs-btn is-primary" href="<?php echo esc_url( $wppm_nt_project_url ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Create Project', 'taskbuilder' ); ?></a>
		<?php } ?>
		<?php if ( $wppm_nt_member_ids && $wppm_nt_projects_url ) { ?>
			<a class="wppm-gs-btn" href="<?php echo esc_url( $wppm_nt_projects_url ); ?>"><?php esc_html_e( 'View my projects', 'taskbuilder' ); ?></a>
		<?php } ?>
	</div>
	<?php do_action( 'wppm_add_task_no_project', $wppm_nt_can_create ); ?>
</div>
