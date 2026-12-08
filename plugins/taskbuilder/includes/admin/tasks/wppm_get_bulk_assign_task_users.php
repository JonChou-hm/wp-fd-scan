<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
if ( check_ajax_referer( 'wppm_bulk_assign_task_users', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_ids = isset($_POST['task_ids']) ? array_filter( array_map( 'absint', (array) $wppmfunction->sanitize_array($_POST['task_ids']) ) ) : array();
$settings = get_option("wppm-ap-modal");

// Users that can be assigned: members of the projects of the selected tasks the current user may edit.
$wppm_bau_users = array();
$wppm_bau_allowed = 0;
foreach ( $task_ids as $wppm_bau_task_id ) {
  if ( ! ( ( $current_user->ID && $current_user->has_cap('manage_options') ) || $wppmfunction->has_permission('assign_task_users',$wppm_bau_task_id) ) ) {
    continue;
  }
  $wppm_bau_allowed++;
  $wppm_bau_proj_users = $wpdb->get_var( $wpdb->prepare( "SELECT Project.users FROM {$wpdb->prefix}wppm_project AS Project INNER JOIN {$wpdb->prefix}wppm_task AS Task ON Project.id = Task.project WHERE Task.id = %d", $wppm_bau_task_id ) );
  foreach ( array_filter( explode( ',', (string) $wppm_bau_proj_users ) ) as $wppm_bau_uid ) {
    $wppm_bau_users[ absint($wppm_bau_uid) ] = true;
  }
}
$wppm_bau_source = array();
foreach ( array_keys($wppm_bau_users) as $wppm_bau_uid ) {
  $wppm_bau_userdata = get_userdata($wppm_bau_uid);
  if ( $wppm_bau_userdata ) {
    $wppm_bau_source[] = array( 'label' => $wppm_bau_userdata->display_name, 'value' => $wppm_bau_userdata->display_name, 'user_id' => $wppm_bau_uid );
  }
}
usort( $wppm_bau_source, function( $a, $b ){ return strcasecmp( $a['label'], $b['label'] ); } );
ob_start();
?>
<form id="frm_get_bulk_task_users" class="wppm-tpd">
	<div id="wppm_get_bulk_task_users">
		<p class="wppm-tpd-note">
			<?php
			/* translators: %d: number of selected tasks */
			echo esc_html( sprintf( _n('Assign users to %d selected task. Only members of the task\'s project are assigned.','Assign users to %d selected tasks. Users are only assigned to tasks whose project they belong to.', count($task_ids),'taskbuilder'), count($task_ids) ) );
			?>
		</p>
		<?php if ( $wppm_bau_allowed < count($task_ids) ) { ?>
		<p class="wppm-tpd-note">
			<?php
			/* translators: %d: number of tasks the user cannot change */
			echo esc_html( sprintf( __('%d selected task(s) will be skipped because you do not have permission to assign users to them.','taskbuilder'), count($task_ids) - $wppm_bau_allowed ) );
			?>
		</p>
		<?php } ?>
		<div class="wppm-bulk-task-users-mode" style="display:flex;gap:16px;margin:0 0 12px;">
			<label style="display:inline-flex;align-items:center;gap:6px;margin:0;"><input type="radio" name="wppm_assign_mode" value="add" checked> <?php esc_html_e('Add to current users','taskbuilder'); ?></label>
			<label style="display:inline-flex;align-items:center;gap:6px;margin:0;"><input type="radio" name="wppm_assign_mode" value="replace"> <?php esc_html_e('Replace current users','taskbuilder'); ?></label>
		</div>
		<input type="text" id="wppm_bulk_task_user_name" class="wppm_bulk_task_user_name form-control regi_user_autocomplete ui-autocomplete-input" name="bulk_task_user_name" autocomplete="off" placeholder="<?php echo esc_attr__('Search User...','taskbuilder');?>">
		<div class="wppm_filter_display_container" id="wppm_bulk_task_users_display_container">
			<span id="wppm_bulk_task_users_none"><?php esc_html_e('None','taskbuilder'); ?></span>
		</div>
		<input type="hidden" name="action" value="wppm_set_bulk_task_users" />
		<input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_task_users' ) ); ?>">
		<input type="hidden" name="task_ids" value="<?php echo esc_attr( implode( ',', $task_ids ) ); ?>" />
	</div>
</form>
<style>
li {
    color:<?php echo esc_attr( $settings['body-text-color'])?>!important;
  }
</style>
<script>
jQuery(document).ready(function(){
	var wppm_bau_source = <?php echo wp_json_encode( $wppm_bau_source ); ?>;
	jQuery("input[name='bulk_task_user_name']").keypress(function(e) {
		//Enter key
		if (e.which == 13) {
			return false;
		}
	});
	jQuery( ".wppm_bulk_task_user_name" ).autocomplete({
		minLength: 0,
		appendTo: jQuery('.wppm_bulk_task_user_name').parent(),
		source: function( request, response ) {
			var matches = jQuery.ui.autocomplete.filter( wppm_bau_source, request.term );
			response( matches.length ? matches : [{ label: <?php echo wp_json_encode( __('No matching data','taskbuilder') ); ?>, value: '', user_id: '' }] );
		},
		select: function (event, ui) {
			// "No matching data" or a user already in the list: nothing to add.
			if (!ui.item.user_id || jQuery('#wppm_task_user_display_container_'+ui.item.user_id).length) {
				jQuery(this).val(''); return false;
			}
			var html_str = '<div id="wppm_task_user_display_container_'+ui.item.user_id+'" class="row wppm_task_user_display_container">'
								+'<div class="flex-container col-sm-4">'
									+'<span class="wppm_filter_display_text">'
										+jQuery('<div>').text(ui.item.label).html()
										+'<input type="hidden" name="user_names[]" value="'+parseInt(ui.item.user_id,10)+'">'
									+'</span>'
								+'</div>'
								+'<div class="col-sm-4 wppm_delete_user_icon">'
									+'<span onclick="wppm_remove_task_user_filter('+parseInt(ui.item.user_id,10)+');"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></span>'
								+'</div>'
							+'</div>';
			jQuery('#wppm_bulk_task_users_none').hide();
			jQuery('#wppm_bulk_task_users_display_container').append(html_str);
			jQuery(this).val(''); return false;
		}
	}).focus(function() {
		jQuery(this).autocomplete("search", "");
	});
});
</script>
<?php
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn wppm_task_popup_close" onclick="wppm_task_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_task_popup_action" onclick="wppm_set_bulk_task_users();"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);
