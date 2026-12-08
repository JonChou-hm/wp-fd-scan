<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
} 

$wppm_create_tasks_coworkers_permission = get_option('wppm_allow_coworkers_create_task');
$wppm_allow_coworkers_add_checklist = get_option('wppm_allow_coworkers_add_checklist');
$wppm_allow_coworkers_assign_users = get_option('wppm_allow_coworkers_assign_users');
$wppm_allow_coworkers_change_status = get_option('wppm_allow_coworkers_change_status');
$wppm_ap_settings = get_option("wppm-ap-settings");
?>
<form id="wppm_frm_coworkers_permission_settings" method="post" action="javascript:wppm_set_coworkers_permission_settings();">
    <div class="wppm-help-container">
      <a href="https://taskbuilder.net/docs-category/settings/" target="_blank"><?php echo esc_attr__( 'Click here', 'taskbuilder' )?></a> <?php echo esc_attr__( 'to see the documentation!', 'taskbuilder' )?>
    </div>
    <?php // Project creation is granted on the user's profile, not here: explain where. ?>
    <div class="wppm-perm-help">
      <span class="wppm-perm-help-icon dashicons dashicons-portfolio" aria-hidden="true"></span>
      <div class="wppm-perm-help-body">
        <strong><?php esc_html_e( 'Who can create projects?', 'taskbuilder' ); ?></strong>
        <p><?php esc_html_e( 'Site administrators can always create projects. To let another user create projects, give them the WPPM Manager or WPPM Administrator capability on their profile (Users > Edit user > Capability). Once a project is created, add its members so they can take part in its tasks.', 'taskbuilder' ); ?></p>
        <p><?php esc_html_e( 'The options below control what project members (co-workers) can do inside projects they belong to.', 'taskbuilder' ); ?></p>
        <?php if ( current_user_can( 'list_users' ) ) { ?>
          <a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Manage users', 'taskbuilder' ); ?></a>
          <span aria-hidden="true">&middot;</span>
        <?php } ?>
        <a href="https://taskbuilder.net/docs/getting-started-with-taskbuilder/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Getting started guide', 'taskbuilder' ); ?></a>
      </div>
    </div>
    <span>
      <label><?php echo esc_html_e('Allow co-workers to create tasks','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default enable/disable permission for co-workers to create tasks.','taskbuilder');?></p>
    <select class="form-control" name="wppm_create_tasks_coworkers_permission" id="wppm_create_tasks_coworkers_permission">
      <option value="1" <?php selected( $wppm_create_tasks_coworkers_permission, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_create_tasks_coworkers_permission, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>

    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Allow co-workers to add checklists','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default enable/disable permission for co-workers to add checklists.','taskbuilder');?></p>
    <select class="form-control" name="wppm_allow_coworkers_add_checklist" id="wppm_allow_coworkers_add_checklist">
      <option value="1" <?php selected( $wppm_allow_coworkers_add_checklist, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_allow_coworkers_add_checklist, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Allow co-workers to change task status','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default enable/disable permission for co-workers to change task status.','taskbuilder');?></p>
    <select class="form-control" name="wppm_allow_coworkers_change_task_status" id="wppm_allow_coworkers_change_task_status">
      <option value="1" <?php selected( $wppm_allow_coworkers_change_status, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_allow_coworkers_change_status, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Allow co-workers to assign task users','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default enable/disable permission for co-workers to assign task users.','taskbuilder');?></p>
    <select class="form-control" name="wppm_allow_coworkers_assign_users" id="wppm_allow_coworkers_assign_users">
      <option value="1" <?php selected( $wppm_allow_coworkers_assign_users, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_allow_coworkers_assign_users, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <button type="submit" class="wppm-submit-btn" style="background-color:<?php echo esc_attr($wppm_ap_settings['save-changes-button-bg-color'])?>!important;color:<?php echo esc_attr($wppm_ap_settings['save-changes-button-text-color'])?>!important;"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
    <span class="wppm_submit_wait" style="display:none;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/loading_buffer.svg'); ?>" alt="edit"></span>  
    <input type="hidden" name="action" value="wppm_set_coworkers_permission_settings" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_coworkers_permission_settings' ) ); ?>">
</form>