<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $current_user,$wppmfunction,$wpdb;
$id = isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : '0';
$project = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}wppm_project where id = '".esc_sql($id)."'");
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_project_permission('delete_project',$id) || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}
ob_start();
?>
<?php
// What goes with the project (wppm_set_delete_project removes all of it).
$wppm_dp_tasks = (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE project = %d", $id) );
?>
<form id="frm_delete_project" method="post" onsubmit="return false;">
    <div class="form-group wppm-bdp wppm-dtask wppm-dproj">
        <span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>
        <p class="wppm-bdp-question"><?php echo esc_html_e('Are you sure to delete this project?','taskbuilder');?></p>
        <?php if ( !empty($project->project_name) ) { ?>
            <span class="wppm-dtask-name"><span class="wppm-dtask-id">#<?php echo esc_html($id); ?></span><?php echo esc_html($project->project_name); ?></span>
        <?php } ?>
        <ul class="wppm-dtask-list">
            <?php if ( $wppm_dp_tasks > 0 ) { ?>
                <li><?php
                    /* translators: %d: number of tasks (subtasks included) */
                    echo esc_html( sprintf( _n('%d task','%d tasks',$wppm_dp_tasks,'taskbuilder'), $wppm_dp_tasks ) );
                ?></li>
            <?php } ?>
            <li><?php esc_html_e('Checklists','taskbuilder'); ?></li>
            <li><?php esc_html_e('Comments & attachments','taskbuilder'); ?></li>
        </ul>
        <p class="wppm-bdp-note"><?php esc_html_e('The project and everything above will be permanently deleted. This cannot be undone.','taskbuilder'); ?></p>
        <?php if ( $wppm_dp_tasks > 0 ) { ?>
            <p class="wppm-dproj-tip"><span class="dashicons dashicons-archive" aria-hidden="true"></span><?php esc_html_e('Want to keep it? Archive the project instead.','taskbuilder'); ?></p>
        <?php } ?>
    </div>
    <input type="hidden" name="action" value="wppm_set_delete_project" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_delete_project' ) ); ?>">
    <input type="hidden" name="project_id" value="<?php echo (esc_attr($id))?>" />
</form>
<?php
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn wppm_popup_close"  onclick="wppm_modal_close();"><?php echo esc_html_e('Cancel','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" type="submit" onclick="wppm_set_delete_project();"><?php echo esc_html_e('Delete','taskbuilder');?></button>
<?php
$footer = ob_get_clean();
$response = array(
    'body'      => $body,
    'footer'    => $footer
);
echo wp_json_encode($response);
