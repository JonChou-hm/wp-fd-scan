<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$proj_id = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '' ;
$project_id = isset($_POST['project_id']) ? absint(sanitize_text_field(wp_unslash($_POST['project_id']))) : '' ;
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_raised_by',$task_id))) {exit;}
$task_data = $wppmfunction->get_task($task_id);
$task_creator = get_userdata($task_data['created_by']);
$settings = get_option("wppm-ap-modal");
ob_start();
?>
<form id="frm_get_task_creator" method="post" class="wppm-tpd">
	<?php if ( !empty($task_creator->ID) ) { ?>
	<div class="wppm-tpd-current">
		<span class="wppm-tpd-avatar"><?php echo get_avatar($task_creator->ID, 40, 'mysteryman'); ?></span>
		<span class="wppm-tpd-current-text">
			<span class="wppm-tpd-current-label"><?php esc_html_e('Current creator','taskbuilder'); ?></span>
			<span class="wppm-tpd-current-name"><?php echo esc_html($task_creator->display_name); ?></span>
		</span>
	</div>
	<?php } ?>
	<div class="row" style="padding-left:2px;">
		<div class="col-sm-12">
    	    <label class="wppm_ct_field_label" for="user_name"><?php echo esc_html_e('Task Creator Name','taskbuilder') ?> </label>
			<p class="wppm-tpd-note"><?php echo ( $wppmfunction->get_task_project_member_ids( $task_id ) === null ) ? esc_html__('Type at least 2 letters and pick a user from the list.','taskbuilder') : esc_html__('Type at least 2 letters and pick a member of this task\'s project.','taskbuilder'); ?></p>
			<input type="text" id="user_name" class="form-control wppm_regi_user_autocomplete ui-autocomplete-input" name="customer_name" autocomplete="off" value="<?php echo isset($task_creator->display_name)? ((esc_attr($task_creator->display_name))):""?>">
   	    </div>
    </div>
    <input type="hidden" name="action" value="wppm_set_change_raised_by" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_change_raised_by'))?>">
    <input type="hidden" name="user_id" id="user_id" value="<?php echo isset($task_creator->ID) ? esc_attr($task_creator->ID) : ""; ?>">
    <input type="hidden" name="task_id" value="<?php echo (esc_attr($task_id)) ?>" />
    <input type="hidden" name="project_id" value="<?php echo (esc_attr($project_id)) ?>" />
</form>
<style>
li {
    color:<?php echo esc_attr( $settings['body-text-color'])?>!important;
  }
</style>
<script>
	jQuery(document).ready(function(){
  	jQuery( ".wppm_regi_user_autocomplete" ).autocomplete({
        minLength: 1,
        appendTo: jQuery('.wppm_regi_user_autocomplete').parent(),
        source: function( request, response ) {
            var term = request.term;
            request = {
                action : 'wppm_filter_autocomplete',
                term : term,
                field : 'task_creator_name',
                task_id : <?php echo esc_js( absint( $task_id ) ); ?>
            }
            jQuery.getJSON( wppm_admin.ajax_url, request, function( data, status, xhr ) {
                response(data);
            });	
			},
        minLength: 2,
            select: function (event, ui) {
                jQuery('#user_name').val(ui.item.value);
                jQuery('#user_id').val(ui.item.user_id);
                jQuery('#frm_get_task_creator .wppm-tpd-current').addClass('is-changed');
            }
		});
	
	});
</script>
<?php 
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn <?php echo ($proj_id!="0") ? 'wppm_popup_close': 'wppm_task_popup_close' ?> " onclick="<?php echo ($proj_id!=0) ? "wppm_modal_close()":"wppm_task_modal_close()"?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!="0") ? 'wppm_popup_action': 'wppm_task_popup_action' ?> " onclick="wppm_set_change_raised_by(<?php echo esc_attr($task_id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php 
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);