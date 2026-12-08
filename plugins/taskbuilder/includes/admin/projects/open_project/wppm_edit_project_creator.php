<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$project_id  = isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : '' ;
$project_data = $wppmfunction->get_project($project_id);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_project_permission('change_project_raised_by',$project_id) || ($project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager') || $wppm_current_user_capability=='wppm_admin')) {exit;}
$project_creator = get_userdata($project_data['created_by']);
$settings = get_option("wppm-ap-modal");
ob_start();
?>
<form id="frm_get_project_creator" method="post" class="wppm-tpd">
	<?php if ( !empty($project_creator->ID) ) { ?>
	<div class="wppm-tpd-current">
		<span class="wppm-tpd-avatar"><?php echo get_avatar($project_creator->ID, 40, 'mysteryman'); ?></span>
		<span class="wppm-tpd-current-text">
			<span class="wppm-tpd-current-label"><?php esc_html_e('Current creator','taskbuilder'); ?></span>
			<span class="wppm-tpd-current-name"><?php echo esc_html($project_creator->display_name); ?></span>
		</span>
	</div>
	<?php } ?>
	<div class="row" style="padding-left:2px;">
		<div class="col-sm-12">
    	    <label class="wppm_ct_field_label" for="project_creator_name"><?php echo esc_html_e('Project Creator Name','taskbuilder') ?> </label>
			<p class="wppm-tpd-note"><?php esc_html_e('Type at least 2 letters and pick a user from the list.','taskbuilder'); ?></p>
			<input type="text" id="project_creator_name" class="form-control wppm_regi_user_autocomplete ui-autocomplete-input" name="wppm_project_creator_name" autocomplete="off" value="<?php echo ((esc_attr($project_creator->display_name)))?>">
   	    </div>
    </div>
    <input type="hidden" name="action" value="wppm_set_change_project_raised_by" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_project_raised_by' ) ); ?>">
    <input type="hidden" name="wppm_user_id" id="wppm_user_id" value="<?php echo esc_attr($project_creator->ID) ?>">
    <input type="hidden" name="project_id" value="<?php echo (esc_attr($project_id)) ?>" />
</form>
<style>
    li {
        color:<?php echo esc_attr( $settings['body-text-color'])?>!important;
    }
</style>
<script type="text/javascript">
	jQuery(document).ready(function(){
  	jQuery( ".wppm_regi_user_autocomplete" ).autocomplete({
        minLength: 1,
        appendTo: jQuery('.wppm_regi_user_autocomplete').parent(),
        source: function( request, response ) {
            var term = request.term;
            request = {
                action : 'wppm_filter_autocomplete',
                term : term,
                field : 'project_creator_name'
            }
            jQuery.getJSON( wppm_admin.ajax_url, request, function( data, status, xhr ) {
                response(data);
            });	
			},
        minLength: 2,
            select: function (event, ui) {
                jQuery('#wppm_project_creator_name').val(ui.item.value);
                jQuery('#wppm_user_id').val(ui.item.user_id);
                jQuery('#frm_get_project_creator .wppm-tpd-current').addClass('is-changed');
            }
		});
	
	});
</script>
<?php 
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" onclick="wppm_set_change_project_raised_by(<?php echo esc_attr($project_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php 
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);