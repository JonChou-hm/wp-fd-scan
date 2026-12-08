<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
} 
$wppm_ap_settings = get_option("wppm-ap-settings");
$orderby_sql = sanitize_sql_orderby( "load_order ASC");
$categories = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_categories ORDER BY $orderby_sql");
$cat_arr = array();
$cat_arr = $wpdb->get_results("SELECT id FROM {$wpdb->prefix}wppm_project_categories ORDER BY id ASC");
if(!empty($cat_arr)){
	foreach($cat_arr as $key=>$val){
		$categories_array= json_decode(wp_json_encode($val));
		$cat_ids[] = $categories_array->id;
	}
	$cat_ids = $wppmfunction->sanitize_array($cat_ids);
}
?>
<div id="wppm_category_container">
	<div class="wppm-help-container">
      <a href="https://taskbuilder.net/docs/project-categories/" target="_blank"><?php echo esc_attr__( 'Click here', 'taskbuilder' )?></a> <?php echo esc_attr__( 'to see the documentation!', 'taskbuilder' )?>
    </div>
	<span class="wppm-title">
		<?php echo esc_html_e('Project Categories','taskbuilder');?>
	</span>
	<span class="wppm-add-new-btn wppm_btn btn-primary" onclick="wppm_get_add_category()" style="margin-left:10px;background-color:<?php echo esc_attr($wppm_ap_settings['add-new-button-bg-color'])?>;color:<?php echo esc_attr($wppm_ap_settings['add-new-button-text-color'])?>;"><?php echo esc_html_e('+Add New','taskbuilder');?></span>
	<div class="wppm_padding_space"></div>
	<ul class="wppm-sortable">
		<?php if(!empty($categories)){
				foreach ($categories as $key=>$value){ ?>
				<li class="ui-state-default" data-id="<?php echo intval(esc_attr($value->id))?>">
					<div class="wppm-flex-container" style="border:1px solid #ddd">
						<div class="wppm-sortable-handle"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/filter.svg'); ?>" alt="filter"></div>
						<div class="wppm-sortable-label"><?php echo esc_html($value->name) ?></div>
						<div class="wppm-sortable-edit" onclick="wppm_get_edit_category(<?php echo esc_attr($value->id) ?>);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit1.svg'); ?>" alt="edit"></div>
						<div class="wppm-sortable-delete" data-name="<?php echo esc_attr($value->name) ?>" onclick="wppm_get_delete_category(<?php echo esc_attr($value->id) ?>, this);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></div>
					</div>
				</li>
				<?php } 
			}
		?>
	</ul>
	<input type="hidden" name="wppm_cat_order_ajax_nonce" id="wppm_cat_order_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_category_order' ) ); ?>">
	<input type="hidden" name="wppm_delete_cat_ajax_nonce" id="wppm_delete_cat_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_delete_category' ) ); ?>">
<div>
<style>
	#wppm_category_container .wppm-add-new-btn:hover{
	background-color: <?php echo esc_attr($wppm_ap_settings['add-new-button-hover-color'])?>!important;
}
</style>
<script>
	jQuery(function(){
    	jQuery( ".wppm-sortable" ).sortable({ handle: '.wppm-sortable-handle' });
		jQuery( ".wppm-sortable" ).on("sortupdate",function(event,ui){
			var keys = jQuery(this).sortable( "toArray", {attribute: 'data-id'} );
			var order = <?php echo (!empty($cat_ids)) ? wp_json_encode($cat_ids):"0" ?>;
			var result = {};
			for (var i = 0; i < keys.length; i++){
				result[keys[i]] = order[i];
			}
			var data = {
				action: 'wppm_set_category_order',
				load_orders : result,
				_ajax_nonce:jQuery('#wppm_cat_order_ajax_nonce').val()
			};
			jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
				var response = JSON.parse(response_str);
				if (response.sucess_status==1) {
					jQuery('#wppm_alert_success').show();
					jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				}
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 2000);
		  	});
		});
	});

	function wppm_get_add_category(){
		wppm_modal_open('Add Category'); 
		var data = {
			action: 'wppm_get_add_category'
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			var response = JSON.parse(response_str);
			jQuery('#wppm_popup_body').html(response.body);
			jQuery('#wppm_popup_footer').html(response.footer);
			jQuery('#wppm_cat_name').focus();
		});
	}

	function wppm_set_add_category(){
		var cat_name = jQuery('#wppm_cat_name').val().trim();
		if (cat_name.length == 0) {
			jQuery('#wppm_cat_name').val('').focus();
			return;
		}
		jQuery('.wppm_popup_action').text('<?php esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('.wppm_popup_action, #wppm_popup_body input').attr("disabled", "disabled");
		var data = {
			action: 'wppm_set_add_category',
			cat_name : cat_name,
			_ajax_nonce:jQuery('[name="_ajax_nonce"]').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			wppm_modal_close();
			var response = JSON.parse(response_str);
			wppm_get_category_settings();
			if (response.sucess_status=='1') {
				jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
				wppm_get_category_settings();
			} else {
				jQuery('#wppm_alert_error .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_error').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_error').slideUp('fast',function(){}); }, 3000);
			}
		});
	}

	function wppm_get_delete_category(cat_id, el){
		var cat_name = jQuery(el).data('name') || '';
		wppm_modal_open('<?php echo esc_js(__('Delete Category','taskbuilder'))?>');
		var body = jQuery(
			'<div class="form-group wppm-bdp wppm-dcat">' +
				'<span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>' +
				'<p class="wppm-bdp-question"><?php echo esc_js(__('Delete this category?','taskbuilder'))?></p>' +
				'<span class="wppm-dcat-name"></span>' +
				'<p class="wppm-bdp-note"><?php echo esc_js(__('The category will be permanently removed. Projects assigned to it will not be deleted.','taskbuilder'))?></p>' +
			'</div>'
		);
		body.find('.wppm-dcat-name').text(cat_name);
		if (!cat_name) body.find('.wppm-dcat-name').remove();
		jQuery('#wppm_popup_body').html(body);
		var footer = jQuery(
			'<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_js(__('Cancel','taskbuilder'))?></button>' +
			'<button type="button" class="btn wppm_popup_action wppm-dcat-confirm"><?php echo esc_js(__('Delete','taskbuilder'))?></button>'
		);
		footer.filter('.wppm-dcat-confirm').on('click', function(){ wppm_set_delete_category(cat_id); });
		jQuery('#wppm_popup_footer').html(footer);
	}

	function wppm_set_delete_category(cat_id){
		jQuery('.wppm-dcat-confirm').text('<?php echo esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('#wppm_popup_footer button').attr('disabled', 'disabled');
		var data = {
			action: 'wppm_delete_category',
			cat_id: cat_id,
			_ajax_nonce: jQuery('#wppm_delete_cat_ajax_nonce').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(){
			wppm_modal_close();
			wppm_get_category_settings();
		});
	}

	function wppm_get_edit_category(cat_id){
		wppm_modal_open(wppm_admin.edit_category);
		var data = {
			action : 'wppm_get_edit_category',
			cat_id:cat_id
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			var response = JSON.parse(response_str);
			jQuery('#wppm_popup_body').html(response.body);
			jQuery('#wppm_popup_footer').html(response.footer);
			jQuery('#wppm_cat_name').focus();
		});
	}

	function wppm_set_edit_category(cat_id){
		var cat_name = jQuery('#wppm_edit_cat_name').val().trim();
		if (cat_name.length == 0) {
			jQuery('#wppm_edit_cat_name').val('').focus();
			return;
		}
		jQuery('.wppm_popup_action').text('<?php esc_js(__('Please wait ...','taskbuilder'))?>');
		jQuery('.wppm_popup_action, #wppm_popup_body input').attr("disabled", "disabled");
		var data = {
			action : 'wppm_set_edit_category',
			cat_id:cat_id,
			cat_name:cat_name,
			_ajax_nonce:jQuery('[name="_ajax_nonce"]').val()
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response_str) {
			wppm_modal_close();
			var response = JSON.parse(response_str);
			wppm_get_category_settings();
			if (response.sucess_status=='1') {
				jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_success').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
				wppm_get_category_settings();
			} else {
				jQuery('#wppm_alert_error .wppm_alert_text').text(response.messege);
				jQuery('#wppm_alert_error').slideDown('fast',function(){});
				setTimeout(function(){ jQuery('#wppm_alert_error').slideUp('fast',function(){}); }, 3000);
			}
		});
	}
</script>