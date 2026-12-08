<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user, $wpdb, $wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
} 
$orderby_sql = (sanitize_sql_orderby( "load_order ASC"));
$priorities = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_priorities ORDER BY $orderby_sql");
$priority_arr = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}wppm_task_priorities");
$priority_ids = array();
if(!empty($priority_arr)){	
	foreach($priority_arr as $key=>$val){
		$priorities_array= json_decode(wp_json_encode($val));
		$priority_ids[] = $priorities_array->id;
	}
	$priority_ids = $wppmfunction->sanitize_array($priority_ids);
}
$wppm_ap_settings = get_option("wppm-ap-settings");
?>
<div id="wppm_task_priorities_container">
	<div class="wppm-help-container">
      <a href="https://taskbuilder.net/docs/task-priorities/" target="_blank"><?php echo esc_attr__( 'Click here', 'taskbuilder' )?></a> <?php echo esc_attr__( 'to see the documentation!', 'taskbuilder' )?>
    </div>
	<span class="wppm-title">
		<?php echo esc_html_e('Task Priorities','taskbuilder');?>
	</span>
	<span style="margin-left:10px;background-color:<?php echo esc_attr($wppm_ap_settings['add-new-button-bg-color'])?>;color:<?php echo esc_attr($wppm_ap_settings['add-new-button-text-color'])?>;" class="wppm-add-new-btn wppm_btn btn-primary" onclick="wppm_add_task_priority();"><?php echo esc_html_e('+Add New','taskbuilder');?></span>
	<div class="wppm_padding_space"></div>
	<ul class="wppm-sortable">
		<?php 
		if(!empty($priorities)){
			foreach ($priorities as $priority){
				$color=$priority->color;
				$background_color=$priority->bg_color;
			?>
			<li class="ui-state-default" data-id="<?php echo esc_attr($priority->id)?>">
				<div class="wppm-flex-container"style="background-color:<?php echo esc_attr($background_color)?>;color:<?php echo esc_attr($color)?>;">
					<div class="wppm-sortable-handle"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/filter.svg'); ?>" alt="filter"></div>
					<div class="wppm-sortable-label"><?php echo esc_html($priority->name) ?></div>
					<div class="wppm-sortable-edit" data-toggle="tooltip" title="Edit" data-placement="top" onclick="wppm_get_edit_task_priority(<?php echo esc_attr($priority->id)?>);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit1.svg'); ?>" alt="edit"></div>
					<div class="wppm-sortable-delete" data-toggle="tooltip" title="Delete" data-placement="top" data-name="<?php echo esc_attr($priority->name) ?>" data-color="<?php echo esc_attr($color) ?>" data-bg="<?php echo esc_attr($background_color) ?>" onclick="wppm_get_delete_task_priority(<?php echo esc_attr($priority->id)?>, this);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></div>
				</div>
			</li>

		<?php } 
		}
		?>
	</ul>
	<input type="hidden" name="wppm_prio_order_ajax_nonce" id="wppm_prio_order_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_priority_order' ) ); ?>">
	<input type="hidden" name="wppm_delete_tprio_ajax_nonce" id="wppm_delete_tprio_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_delete_task_priority' ) ); ?>">
<div>
<style>
	#wppm_task_priorities_container .wppm-add-new-btn:hover{
		background-color: <?php echo esc_attr($wppm_ap_settings['add-new-button-hover-color'])?>!important;
	}
</style>
<script>
	jQuery(function(){
    jQuery( ".wppm-sortable" ).sortable({ handle: '.wppm-sortable-handle' });
		jQuery( ".wppm-sortable" ).on("sortupdate",function(event,ui){
			var keys = jQuery(this).sortable( "toArray", {attribute: 'data-id'} );
			var priority_order = <?php echo wp_json_encode($priority_ids); ?>;
			var result = {};
			for (var i = 0; i < keys.length; i++){
				result[keys[i]] = priority_order[i];
			}
			var data = {
				action: 'wppm_set_priority_order',
				load_orders : result,
				_ajax_nonce : jQuery('#wppm_prio_order_ajax_nonce').val()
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

	function wppm_set_add_priority(){
		var priority_name = jQuery('#wppm_priority_name').val().trim();
		if (priority_name.length == 0) {
			jQuery('#wppm_priority_name').val('').focus();
			return;
		}
		var priority_color = jQuery('#wppm_priority_color').val().trim();
		if (priority_color.length == 0) {
			priority_color = '#ffffff';
		}
		var priority_bg_color = jQuery('#wppm_priority_bg_color').val().trim();
		if (priority_bg_color.length == 0) {
			priority_bg_color = '#1E90FF';
		}
		jQuery('.wppm_popup_action').text('<?php esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('.wppm_popup_action, #wppm_popup_body input').attr("disabled", "disabled");
		var data = {
			action: 'wppm_set_add_priority',
			priority_name : priority_name,
			priority_color: priority_color,
			priority_bg_color: priority_bg_color,
			_ajax_nonce:jQuery('[name="_ajax_nonce"]').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			wppm_modal_close();
			var response = JSON.parse(response_str);
			wppm_get_task_prioriy_settings();
			if (response.sucess_status=='1') {
				jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
				wppm_get_task_prioriy_settings();
			} else {
				jQuery('#wppm_alert_error .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_error').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_error').slideUp('fast',function(){}); }, 3000);
			}
		})
	}

	function wppm_get_delete_task_priority(priority_id, el){
		var $el = jQuery(el);
		var priority_name = $el.data('name') || '';
		wppm_modal_open('<?php echo esc_js(__('Delete Priority','taskbuilder'))?>');
		var body = jQuery(
			'<div class="form-group wppm-bdp wppm-dprio">' +
				'<span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>' +
				'<p class="wppm-bdp-question"><?php echo esc_js(__('Delete this priority?','taskbuilder'))?></p>' +
				'<span class="wppm-dprio-badge"></span>' +
				'<p class="wppm-bdp-note"><?php echo esc_js(__('The priority will be permanently removed. Tasks using it will not be deleted.','taskbuilder'))?></p>' +
			'</div>'
		);
		var badge = body.find('.wppm-dprio-badge');
		if (priority_name) {
			badge.text(priority_name).css({ color: $el.data('color') || '', backgroundColor: $el.data('bg') || '' });
		} else {
			badge.remove();
		}
		jQuery('#wppm_popup_body').html(body);
		var footer = jQuery(
			'<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_js(__('Cancel','taskbuilder'))?></button>' +
			'<button type="button" class="btn wppm_popup_action wppm-dprio-confirm"><?php echo esc_js(__('Delete','taskbuilder'))?></button>'
		);
		footer.filter('.wppm-dprio-confirm').on('click', function(){ wppm_set_delete_task_priority(priority_id); });
		jQuery('#wppm_popup_footer').html(footer);
	}

	function wppm_set_delete_task_priority(priority_id){
		jQuery('.wppm-dprio-confirm').text('<?php echo esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('#wppm_popup_footer button').attr('disabled', 'disabled');
		var data = {
			action: 'wppm_delete_task_priority',
			priority_id: priority_id,
			_ajax_nonce: jQuery('#wppm_delete_tprio_ajax_nonce').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(){
			wppm_modal_close();
			wppm_get_task_prioriy_settings();
		});
	}

	function wppm_get_edit_task_priority(priority_id){
		wppm_modal_open(wppm_admin.edit_status);
		var data = {
			action : 'wppm_get_edit_priority',
			priority_id:priority_id
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			var response = JSON.parse(response_str);
			jQuery('#wppm_popup_body').html(response.body);
			jQuery('#wppm_popup_footer').html(response.footer);
			jQuery('#wppm_proj_status_name').focus();
		})
	}

	function wppm_set_edit_priority(priority_id){
		var priority_name = jQuery('#wppm_edit_priority_name').val().trim();
		if (priority_name.length == 0) {
			jQuery('#wppm_edit_priority_name').val('').focus();
			return;
		}
		var priority_color = jQuery('#wppm_edit_priority_color').val().trim();
		if (priority_color.length == 0) {
			priority_color = '#ffffff';
		}
		var priority_bg_color = jQuery('#wppm_edit_priority_bg_color').val().trim();
		if (priority_bg_color.length == 0) {
			priority_bg_color = '#1E90FF';
		}
		jQuery('.wppm_popup_action').text('<?php esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('.wppm_popup_action, #wppm_popup_body input').attr("disabled", "disabled");
		var data = {
			action : 'wppm_set_edit_priority',
			priority_id:priority_id,
			priority_name:priority_name,
			priority_color: priority_color,
			priority_bg_color: priority_bg_color,
			_ajax_nonce:jQuery('[name="_ajax_nonce"]').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			wppm_modal_close();
			var response = JSON.parse(response_str);
			wppm_get_task_prioriy_settings();
			if (response.sucess_status=='1') {
				jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
				wppm_get_task_prioriy_settings();
			} else {
				jQuery('#wppm_alert_error .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_error').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_error').slideUp('fast',function(){}); }, 3000);
			}
		});
	}
</script>