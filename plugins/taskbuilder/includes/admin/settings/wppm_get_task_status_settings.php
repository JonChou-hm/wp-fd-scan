<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
?>
<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb, $wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
} 
$orderby_sql = (sanitize_sql_orderby( "load_order ASC"));
$statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses ORDER BY $orderby_sql");
$status_arr = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}wppm_task_statuses");
$status_ids=array();
if(!empty($status_arr)){
	foreach($status_arr as $key=>$val){
		$statuses_array= json_decode(wp_json_encode($val));
		$status_ids[] = $statuses_array->id;
	}
	$status_ids = $wppmfunction->sanitize_array($status_ids);
}
$wppm_ap_settings = get_option("wppm-ap-settings");
?>
<div id="wppm_task_statuses_container">
	<div class="wppm-help-container">
      <a href="https://taskbuilder.net/docs/task-statuses/" target="_blank"><?php echo esc_attr__( 'Click here', 'taskbuilder' )?></a> <?php echo esc_attr__( 'to see the documentation!', 'taskbuilder' )?>
    </div>
	<span class="wppm-title">
		<?php echo esc_html_e('Task Statuses','taskbuilder');?>
	</span>
	<span style="margin-left:10px;background-color:<?php echo esc_attr($wppm_ap_settings['add-new-button-bg-color'])?>;color:<?php echo esc_attr($wppm_ap_settings['add-new-button-text-color'])?>;" class="wppm_btn btn-primary wppm-add-new-btn" onclick="wppm_get_add_task_status();"><?php echo esc_html_e('+Add New','taskbuilder');?></span>
	<div class="wppm_padding_space"></div>
	<ul class="wppm-sortable">
	<?php 
	if(!empty($statuses)){
		foreach ($statuses as $status){
			$color=$status->color;
			$background_color=$status->bg_color;
		?>
		<li class="ui-state-default" data-id="<?php echo esc_attr($status->id)?>">
				<div class="wppm-flex-container"style="background-color:<?php echo esc_attr($background_color)?>;color:<?php echo esc_attr($color)?>;">
					<div class="wppm-sortable-handle"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/filter.svg'); ?>" alt="filter"></div>
					<div class="wppm-sortable-label"><?php echo esc_html($status->name)?></div>
					<div class="wppm-sortable-edit" onclick="wppm_get_edit_task_status(<?php echo esc_attr($status->id)?>);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit1.svg'); ?>" alt="edit"></div>
					<div class="wppm-sortable-delete" data-name="<?php echo esc_attr($status->name) ?>" data-color="<?php echo esc_attr($color) ?>" data-bg="<?php echo esc_attr($background_color) ?>" onclick="wppm_get_delete_task_status(<?php echo esc_attr($status->id)?>, this);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></div>
				</div>
			</li>

	<?php } 
	}
	?>
	</ul>
	<input type="hidden" name="wppm_tstatus_order_ajax_nonce" id="wppm_tstatus_order_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_task_status_order' ) ); ?>">
	<input type="hidden" name="wppm_delete_tstatus_ajax_nonce" id="wppm_delete_tstatus_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_delete_task_status' ) ); ?>">
<div>
<style>
	#wppm_task_statuses_container .wppm-add-new-btn:hover{
		background-color: <?php echo esc_attr($wppm_ap_settings['add-new-button-hover-color'])?>!important;
	}
</style>
<script>
	jQuery(function(){
    jQuery( ".wppm-sortable" ).sortable({ handle: '.wppm-sortable-handle' });
		jQuery( ".wppm-sortable" ).on("sortupdate",function(event,ui){
			var keys = jQuery(this).sortable( "toArray", {attribute: 'data-id'} );
			var status_order = <?php echo wp_json_encode($status_ids); ?>;
			var result = {};
			for (var i = 0; i < keys.length; i++){
				result[keys[i]] = status_order[i];
			}
			var data = {
				action: 'wppm_set_task_status_order',
				load_orders : result,
				_ajax_nonce : jQuery('#wppm_tstatus_order_ajax_nonce').val()
			};
			jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
				var response = JSON.parse(response_str);
				if (response.sucess_status==1) {
					jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				}
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
		  	});
		});
	});

	function wppm_set_add_task_status(){
		var status_name = jQuery('#wppm_task_status_name').val().trim();
		if (status_name.length == 0) {
			jQuery('#wppm_task_status_name').val('').focus();
			return;
		}
		var status_color = jQuery('#wppm_task_status_color').val().trim();
		if (status_color.length == 0) {
			status_color = '#ffffff';
		}
		var status_bg_color = jQuery('#wppm_task_status_bg_color').val().trim();
		if (status_bg_color.length == 0) {
			status_bg_color = '#1E90FF';
		}
		jQuery('.wppm_popup_action').text('<?php esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('.wppm_popup_action, #wppm_popup_body input').attr("disabled", "disabled");
		var data = {
			action: 'wppm_set_add_task_status',
			status_name : status_name,
			status_color: status_color,
			status_bg_color: status_bg_color,
			_ajax_nonce:jQuery('[name="_ajax_nonce"]').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			wppm_modal_close();
			var response = JSON.parse(response_str);
			wppm_get_task_status_settings();
			if (response.sucess_status=='1') {
				jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
				wppm_get_task_status_settings();
			} else {
				jQuery('#wppm_alert_error .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_error').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_error').slideUp('fast',function(){}); }, 3000);
			}
		})
	}

	function wppm_get_delete_task_status(status_id, el){
		var $el = jQuery(el);
		var status_name = $el.data('name') || '';
		wppm_modal_open('<?php echo esc_js(__('Delete Status','taskbuilder'))?>');
		var body = jQuery(
			'<div class="form-group wppm-bdp wppm-dtstatus">' +
				'<span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>' +
				'<p class="wppm-bdp-question"><?php echo esc_js(__('Delete this task status?','taskbuilder'))?></p>' +
				'<span class="wppm-dtstatus-badge"></span>' +
				'<p class="wppm-bdp-note"><?php echo esc_js(__('The status will be permanently removed. Tasks using it will not be deleted.','taskbuilder'))?></p>' +
			'</div>'
		);
		var badge = body.find('.wppm-dtstatus-badge');
		if (status_name) {
			badge.text(status_name).css({ color: $el.data('color') || '', backgroundColor: $el.data('bg') || '' });
		} else {
			badge.remove();
		}
		jQuery('#wppm_popup_body').html(body);
		var footer = jQuery(
			'<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_js(__('Cancel','taskbuilder'))?></button>' +
			'<button type="button" class="btn wppm_popup_action wppm-dtstatus-confirm"><?php echo esc_js(__('Delete','taskbuilder'))?></button>'
		);
		footer.filter('.wppm-dtstatus-confirm').on('click', function(){ wppm_set_delete_task_status(status_id); });
		jQuery('#wppm_popup_footer').html(footer);
	}

	function wppm_set_delete_task_status(status_id){
		jQuery('.wppm-dtstatus-confirm').text('<?php echo esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('#wppm_popup_footer button').attr('disabled', 'disabled');
		var data = {
			action: 'wppm_delete_task_status',
			status_id: status_id,
			_ajax_nonce: jQuery('#wppm_delete_tstatus_ajax_nonce').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(){
			wppm_modal_close();
			wppm_get_task_status_settings();
		});
	}

	function wppm_get_edit_task_status(status_id){
		wppm_modal_open(wppm_admin.edit_status);
		var data = {
			action : 'wppm_get_edit_task_status',
			status_id:status_id
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			var response = JSON.parse(response_str);
			jQuery('#wppm_popup_body').html(response.body);
			jQuery('#wppm_popup_footer').html(response.footer);
			jQuery('#wppm_proj_status_name').focus();
		})
	}

	function wppm_set_edit_task_status(status_id){
		var status_name = jQuery('#wppm_edit_task_status_name').val().trim();
		if (status_name.length == 0) {
			jQuery('#wppm_edit_task_status_name').val('').focus();
			return;
		}
		var status_color = jQuery('#wppm_edit_task_status_color').val().trim();
		if (status_color.length == 0) {
			status_color = '#ffffff';
		}
		var status_bg_color = jQuery('#wppm_edit_task_status_bg_color').val().trim();
		if (status_bg_color.length == 0) {
			status_bg_color = '#1E90FF';
		}
		jQuery('.wppm_popup_action').text('<?php esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('.wppm_popup_action, #wppm_popup_body input').attr("disabled", "disabled");
		var data = {
			action : 'wppm_set_edit_task_status',
			status_id:status_id,
			status_name:status_name,
			status_color: status_color,
			status_bg_color: status_bg_color,
			_ajax_nonce:jQuery('[name="_ajax_nonce"]').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			wppm_modal_close();
			var response = JSON.parse(response_str);
			wppm_get_task_status_settings();
			if (response.sucess_status=='1') {
				jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
				wppm_get_task_status_settings();
			} else {
				jQuery('#wppm_alert_error .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_error').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_error').slideUp('fast',function(){}); }, 3000);
			}
		});
	}
</script>
