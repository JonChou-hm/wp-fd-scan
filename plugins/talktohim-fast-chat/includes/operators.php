<?php
/** Private operator content type and availability for TalkToHim. */
if ( ! defined('ABSPATH') ) { exit; }
function wsnm277_register_operators() {
	register_post_type('wsnm277_operator',array(
		'labels'=>array('name'=>__('Operators','talktohim-fast-chat'),'singular_name'=>__('Operator','talktohim-fast-chat'),'add_new_item'=>__('Add New Operator','talktohim-fast-chat'),'edit_item'=>__('Edit Operator','talktohim-fast-chat'),'all_items'=>__('Operators','talktohim-fast-chat'),'menu_name'=>__('Operators','talktohim-fast-chat')),
		'public'=>false,'publicly_queryable'=>false,'show_ui'=>true,'show_in_menu'=>false,'map_meta_cap'=>false,
		'capabilities'=>array('edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options','edit_posts'=>'manage_options','edit_others_posts'=>'manage_options','publish_posts'=>'manage_options','read_private_posts'=>'manage_options','delete_posts'=>'manage_options','delete_private_posts'=>'manage_options','delete_published_posts'=>'manage_options','delete_others_posts'=>'manage_options','edit_private_posts'=>'manage_options','edit_published_posts'=>'manage_options','create_posts'=>'manage_options'),
		'capability_type'=>'post','supports'=>array('title','page-attributes'),'has_archive'=>false,'show_in_rest'=>false,
	));
}
add_action('init','wsnm277_register_operators');

function wsnm277_operator_meta_boxes() {
	add_meta_box('wsnm277_operator_info',__('WhatsApp Contact','talktohim-fast-chat'),'wsnm277_operator_box','wsnm277_operator','normal','high');
	add_meta_box('wsnm277_operator_schedule',__('Working Hours','talktohim-fast-chat'),'wsnm277_hours_box','wsnm277_operator','normal','default');
}
add_action('add_meta_boxes','wsnm277_operator_meta_boxes');
function wsnm277_operator_meta($post_id,$key,$default='') { $value=get_post_meta($post_id,'_wsnm277_'.$key,true); return $value === '' ? $default : $value; }
function wsnm277_operator_box($post) {
	wp_nonce_field('wsnm277_save_operator','wsnm277_operator_nonce');
	$role=wsnm277_operator_meta($post->ID,'role');
	$description=wsnm277_operator_meta($post->ID,'description');
	$phone=wsnm277_operator_meta($post->ID,'phone');
	$prefix=wsnm277_operator_meta($post->ID,'prefix',get_option('wsnm277_default_prefix','1'));
	$message=wsnm277_operator_meta($post->ID,'message');
	$photo=absint(wsnm277_operator_meta($post->ID,'photo'));
	$enabled=wsnm277_operator_meta($post->ID,'active','1');
	?>
	<div class="wsnm277-operator-editor">
	<p><label><input type="checkbox" name="wsnm277_op_active" value="1" <?php checked($enabled,'1');?> /> <?php esc_html_e('Operator enabled','talktohim-fast-chat');?></label></p>
	<p><label for="wsnm277_op_role"><strong><?php esc_html_e('Role','talktohim-fast-chat');?></strong></label><input class="widefat" type="text" id="wsnm277_op_role" name="wsnm277_op_role" value="<?php echo esc_attr($role);?>" placeholder="<?php esc_attr_e('Customer Support','talktohim-fast-chat');?>" /></p>
	<p><label for="wsnm277_op_desc"><strong><?php esc_html_e('Short Description (optional)','talktohim-fast-chat');?></strong></label><textarea class="widefat" rows="2" id="wsnm277_op_desc" name="wsnm277_op_desc"><?php echo esc_textarea($description);?></textarea></p>
	<p><label for="wsnm277_op_prefix"><strong><?php esc_html_e('Country Prefix','talktohim-fast-chat');?></strong></label><select id="wsnm277_op_prefix" name="wsnm277_op_prefix"><?php foreach(wsnm277_get_country_list() as $code=>$country):?><option value="<?php echo esc_attr($code);?>" <?php selected($prefix,$code);?>><?php echo esc_html($country);?></option><?php endforeach;?></select></p>
	<p><label for="wsnm277_op_phone"><strong><?php esc_html_e('WhatsApp Number (without prefix)','talktohim-fast-chat');?></strong></label><input class="widefat" type="tel" id="wsnm277_op_phone" name="wsnm277_op_phone" inputmode="numeric" value="<?php echo esc_attr($phone);?>" /></p>
	<p><label for="wsnm277_op_message"><strong><?php esc_html_e('Pre-filled Message','talktohim-fast-chat');?></strong></label><textarea class="widefat" rows="3" id="wsnm277_op_message" name="wsnm277_op_message"><?php echo esc_textarea($message);?></textarea></p>
	<div class="wsnm277-photo-selector"><input type="hidden" id="wsnm277_op_photo" name="wsnm277_op_photo" value="<?php echo esc_attr($photo);?>" /><div class="wsnm277-photo-preview"><?php if($photo){echo wp_get_attachment_image($photo,'thumbnail');}?></div><button type="button" class="button wsnm277-pick-photo"><?php esc_html_e('Choose Photo','talktohim-fast-chat');?></button> <button type="button" class="button wsnm277-clear-photo"><?php esc_html_e('Remove Photo','talktohim-fast-chat');?></button></div>
	<p class="description"><?php esc_html_e('Set the display order in the Page Attributes panel (Order). The lowest order appears first. Use a published operator to display it on the site.','talktohim-fast-chat');?></p>
	</div><?php
}
function wsnm277_weekdays() { return array('mon'=>__('Monday','talktohim-fast-chat'),'tue'=>__('Tuesday','talktohim-fast-chat'),'wed'=>__('Wednesday','talktohim-fast-chat'),'thu'=>__('Thursday','talktohim-fast-chat'),'fri'=>__('Friday','talktohim-fast-chat'),'sat'=>__('Saturday','talktohim-fast-chat'),'sun'=>__('Sunday','talktohim-fast-chat')); }
/** Keep 24/7 mode separate so switching modes never overwrites a custom weekly schedule. */
function wsnm277_operator_availability_mode( $post_id ) {
	return get_post_meta( $post_id, '_wsnm277_availability_mode', true ) === 'always' ? 'always' : 'custom';
}
/** A full day ends at 24:00, which is an internal sentinel, not an HTML time-input value. */
function wsnm277_is_full_day( $slots ) {
	return is_array( $slots ) && count( $slots ) === 1
		&& isset( $slots[0]['start'], $slots[0]['end'] )
		&& $slots[0]['start'] === '00:00' && $slots[0]['end'] === '24:00';
}

function wsnm277_hours_box($post) {
	$hours=get_post_meta($post->ID,'_wsnm277_hours',true);
	if(!is_array($hours)){$hours=array();}
	$mode=wsnm277_operator_availability_mode($post->ID);
	?><p class="description"><?php esc_html_e('Times use the WordPress timezone. Custom schedules are kept when switching to Always Available (24/7).','talktohim-fast-chat');?> <strong><?php echo esc_html(wp_timezone_string());?></strong></p>
	<div class="wsnm277-hours-mode" role="group" aria-label="<?php esc_attr_e('Availability Mode','talktohim-fast-chat');?>">
		<label><input type="radio" name="wsnm277_availability_mode" value="custom" <?php checked($mode,'custom');?> /> <?php esc_html_e('Custom Working Hours','talktohim-fast-chat');?></label>
		<label><input type="radio" name="wsnm277_availability_mode" value="always" <?php checked($mode,'always');?> /> <?php esc_html_e('Always Available (24/7)','talktohim-fast-chat');?></label>
	</div>
	<p class="description wsnm277-always-help"><?php esc_html_e('24/7 means available by configuration, not actual online status on WhatsApp. Your custom schedule will be preserved.','talktohim-fast-chat');?></p>
	<div class="wsnm277-hours-custom" <?php if($mode==='always')echo 'hidden';?>>
		<div class="wsnm277-hours-actions"><button type="button" class="button wsnm277-select-all-days"><?php esc_html_e('Select All Days','talktohim-fast-chat');?></button><button type="button" class="button wsnm277-set-24-hours"><?php esc_html_e('Set 24 Hours for Selected Days','talktohim-fast-chat');?></button></div>
		<div class="wsnm277-hours-editor">
	<?php foreach(wsnm277_weekdays() as $day=>$label):
		$slot_list=isset($hours[$day])&&is_array($hours[$day])?$hours[$day]:(in_array($day,array('mon','tue','wed','thu','fri'),true)?array(array('start'=>'09:00','end'=>'18:00')):array());
		$enabled_day=!isset($hours[$day]) ? in_array($day,array('mon','tue','wed','thu','fri'),true) : !empty($slot_list);
		$full_day=wsnm277_is_full_day($slot_list);
		?>
		<div class="wsnm277-hours-day" data-day="<?php echo esc_attr($day);?>"><div class="wsnm277-hours-day-head"><label><input type="checkbox" class="wsnm277-hours-enable" name="wsnm277_hours_open[<?php echo esc_attr($day);?>]" value="1" <?php checked($enabled_day);?> /> <strong><?php echo esc_html($label);?></strong></label><label class="wsnm277-hours-full-label"><input type="checkbox" class="wsnm277-hours-full" name="wsnm277_hours_full[<?php echo esc_attr($day);?>]" value="1" <?php checked($full_day);?> /> <?php esc_html_e('24 Hours','talktohim-fast-chat');?></label><button type="button" class="button button-small wsnm277-add-hours"><?php esc_html_e('Add Time Range','talktohim-fast-chat');?></button></div><div class="wsnm277-hours-slots" <?php if($full_day)echo 'hidden';?>>
			<?php if(!$full_day):foreach($slot_list as $i=>$slot): ?><div class="wsnm277-hours-slot"><input type="time" name="wsnm277_hours[<?php echo esc_attr($day);?>][<?php echo esc_attr($i);?>][start]" value="<?php echo esc_attr($slot['start']);?>" aria-label="<?php esc_attr_e('Start','talktohim-fast-chat');?>" /> <span>–</span> <input type="time" name="wsnm277_hours[<?php echo esc_attr($day);?>][<?php echo esc_attr($i);?>][end]" value="<?php echo esc_attr($slot['end']);?>" aria-label="<?php esc_attr_e('End','talktohim-fast-chat');?>" /> <button type="button" class="button-link-delete wsnm277-remove-hours"><?php esc_html_e('Remove','talktohim-fast-chat');?></button></div><?php endforeach;endif; ?>
		</div></div>
	<?php endforeach;?></div><div class="wsnm277-hours-actions"><button type="button" class="button wsnm277-copy-monday"><?php esc_html_e('Copy Monday to Other Days','talktohim-fast-chat');?></button><button type="button" class="button wsnm277-restore-schedule" data-confirm="<?php esc_attr_e('Restore the default schedule (Monday to Friday, 09:00–18:00)? Unsaved changes to the schedule will be lost.','talktohim-fast-chat');?>"><?php esc_html_e('Restore Default Schedule','talktohim-fast-chat');?></button></div>
	</div>
	<?php
}
function wsnm277_save_operator($post_id,$post) {
	if(!isset($_POST['wsnm277_operator_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wsnm277_operator_nonce'])),'wsnm277_save_operator') || !current_user_can('edit_post',$post_id) || (defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)) { return; }
	$text_keys=array('role'=>'text','description'=>'textarea','prefix'=>'phone','phone'=>'phone','message'=>'textarea','photo'=>'id');
	foreach($text_keys as $key=>$type){
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The scalar is unslashed here and sanitized by field type directly below.
		$raw=isset($_POST['wsnm277_op_'.$key]) && is_scalar($_POST['wsnm277_op_'.$key]) ? wp_unslash($_POST['wsnm277_op_'.$key]) : '';
		if($type==='textarea'){$v=sanitize_textarea_field($raw);}elseif($type==='phone'){$v=preg_replace('/\D+/','',sanitize_text_field($raw));}elseif($type==='id'){$v=absint($raw);}else{$v=sanitize_text_field($raw);}
		update_post_meta($post_id,'_wsnm277_'.$key,$v);
	}
	update_post_meta($post_id,'_wsnm277_active',empty($_POST['wsnm277_op_active'])?'0':'1');
	$mode = isset($_POST['wsnm277_availability_mode']) && is_scalar($_POST['wsnm277_availability_mode'])
		? sanitize_key(wp_unslash($_POST['wsnm277_availability_mode'])) : 'custom';
	if ($mode === 'always') {
		update_post_meta($post_id, '_wsnm277_availability_mode', 'always');
		return; // Do not overwrite existing custom hours, even when they are hidden in the editor.
	}
	// Unslash exactly once and sanitize each leaf before validating the weekday/time structure.
	$raw_hours=isset($_POST['wsnm277_hours'])&&is_array($_POST['wsnm277_hours'])?map_deep(wp_unslash($_POST['wsnm277_hours']),'sanitize_text_field'):array();
	$open=isset($_POST['wsnm277_hours_open'])&&is_array($_POST['wsnm277_hours_open'])?array_map('absint',wp_unslash($_POST['wsnm277_hours_open'])):array();
	$full=isset($_POST['wsnm277_hours_full'])&&is_array($_POST['wsnm277_hours_full'])?array_map('absint',wp_unslash($_POST['wsnm277_hours_full'])):array();
	$out=array(); $invalid=false;
	foreach(wsnm277_weekdays() as $day=>$label){$ranges=array();
		if(isset($open[$day], $full[$day])){
			$out[$day]=array(array('start'=>'00:00','end'=>'24:00'));
			continue;
		}
		if(isset($open[$day]) && isset($raw_hours[$day]) && is_array($raw_hours[$day])){
			foreach($raw_hours[$day] as $slot){
				if(!is_array($slot))continue;
				$start=isset($slot['start'])?sanitize_text_field($slot['start']):'';
				$end=isset($slot['end'])?sanitize_text_field($slot['end']):'';
				if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',$start)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',$end)||strcmp($start,$end)>=0){$invalid=true;continue;}
				$ranges[]=array('start'=>$start,'end'=>$end);
			}
		}
		usort($ranges,function($a,$b){return strcmp($a['start'],$b['start']);});
		for($i=1;$i<count($ranges);$i++){if(strcmp($ranges[$i]['start'],$ranges[$i-1]['end'])<0){$invalid=true;}}
		$out[$day]=$ranges;
	}
	if(!$invalid){update_post_meta($post_id,'_wsnm277_hours',$out);update_post_meta($post_id,'_wsnm277_availability_mode','custom');}else{set_transient('wsnm277_hours_error_'.get_current_user_id(),1,60);}
}
add_action('save_post_wsnm277_operator','wsnm277_save_operator',10,2);
add_action('admin_notices',function(){if(get_transient('wsnm277_hours_error_'.get_current_user_id())){delete_transient('wsnm277_hours_error_'.get_current_user_id());echo '<div class="notice notice-error"><p>'.esc_html__('Invalid or overlapping working hours. Previous schedule has been preserved.','talktohim-fast-chat').'</p></div>';}});
function wsnm277_get_operators($config=array()) {
	$args=array('post_type'=>'wsnm277_operator','post_status'=>'publish','posts_per_page'=>200,'orderby'=>($config['sort_operators']??'manual')==='name'?'title':'menu_order title','order'=>'ASC','no_found_rows'=>true);
	$posts=get_posts($args);$result=array();
	foreach($posts as $post){if(wsnm277_operator_meta($post->ID,'active','1')!=='1')continue;
		$phone=preg_replace('/\D+/','',(string)wsnm277_operator_meta($post->ID,'phone'));
		$prefix=preg_replace('/\D+/','',(string)wsnm277_operator_meta($post->ID,'prefix','1'));
		if(!$phone||!$prefix)continue;
		$result[]=array('id'=>$post->ID,'name'=>$post->post_title,'role'=>wsnm277_operator_meta($post->ID,'role'),'description'=>wsnm277_operator_meta($post->ID,'description'),'phone'=>$prefix.$phone,'message'=>wsnm277_operator_meta($post->ID,'message'),'photo'=>absint(wsnm277_operator_meta($post->ID,'photo')),'hours'=>get_post_meta($post->ID,'_wsnm277_hours',true),'availability_mode'=>wsnm277_operator_availability_mode($post->ID));
	}
	return $result;
}
function wsnm277_is_operator_available($operator) {
	if (($operator['availability_mode'] ?? 'custom') === 'always') { return true; }
	$hours=$operator['hours'] ?? null;
	if(!is_array($hours)) { return true; } // Existing operator without a schedule remains reachable.
	$now=new DateTimeImmutable('now',wp_timezone());
	$days=array('mon','tue','wed','thu','fri','sat','sun');
	$day=$days[(int)$now->format('N')-1];
	$current=$now->format('H:i');
	foreach(($hours[$day]??array()) as $range){if(isset($range['start'],$range['end'])&&$current>=$range['start']&&$current<$range['end'])return true;}
	return false;
}
function wsnm277_operator_columns($columns){$columns['wsnm277_role']=__('Role','talktohim-fast-chat');$columns['wsnm277_active']=__('Enabled','talktohim-fast-chat');return $columns;}
add_filter('manage_wsnm277_operator_posts_columns','wsnm277_operator_columns');
add_action('manage_wsnm277_operator_posts_custom_column',function($column,$post_id){if($column==='wsnm277_role')echo esc_html(wsnm277_operator_meta($post_id,'role'));if($column==='wsnm277_active')echo esc_html(wsnm277_operator_meta($post_id,'active','1')==='1'?__('Yes','talktohim-fast-chat'):__('No','talktohim-fast-chat'));},10,2);

/** Card-based operator directory (operators are stored as a private post type). */
function wsnm277_render_operator_directory() {
	if(!current_user_can('manage_options')){wp_die(esc_html__('Insufficient permissions.','talktohim-fast-chat'));}
	$posts=get_posts(array('post_type'=>'wsnm277_operator','post_status'=>array('publish','draft','pending','private'),'posts_per_page'=>-1,'orderby'=>'menu_order title','order'=>'ASC'));
	?>
	<div class="wrap wsnm277-operators-list" id="wsnm277-operators-directory" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php'));?>" data-nonce="<?php echo esc_attr(wp_create_nonce('wsnm277_operator_sort'));?>">
	<div class="wsnm277-v2-heading"><div><h1><?php esc_html_e('Operators','talktohim-fast-chat');?></h1><p><?php esc_html_e('Manage your WhatsApp contact team, availability, and display order.','talktohim-fast-chat');?></p></div><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page='.WSNM277_SLUG.'-operators&view=edit'));?>"><?php esc_html_e('Add Operator','talktohim-fast-chat');?></a></div>
	<?php
    $total = count($posts); $enabled_count=0; $available_count=0;
    foreach($posts as $p){
        if($p->post_status==='publish' && wsnm277_operator_meta($p->ID,'active','1')==='1'){
            $enabled_count++;
            if(wsnm277_is_operator_available(array('hours'=>get_post_meta($p->ID,'_wsnm277_hours',true),'availability_mode'=>wsnm277_operator_availability_mode($p->ID)))){$available_count++;}
        }
    }
    ?>
    <div class="wsnm277-operator-stats" aria-label="<?php esc_attr_e('Operator summary','talktohim-fast-chat');?>">
        <div class="wsnm277-operator-stat"><strong><?php echo esc_html($total);?></strong><span><?php esc_html_e('Total operators','talktohim-fast-chat');?></span></div>
        <div class="wsnm277-operator-stat"><strong><?php echo esc_html($enabled_count);?></strong><span><?php esc_html_e('Enabled','talktohim-fast-chat');?></span></div>
        <div class="wsnm277-operator-stat"><strong><?php echo esc_html($available_count);?></strong><span><?php esc_html_e('Currently available','talktohim-fast-chat');?></span></div>
    </div>
    <div class="wsnm277-operator-toolbar"><label class="screen-reader-text" for="wsnm277-operator-search"><?php esc_html_e('Search operators','talktohim-fast-chat');?></label><input type="search" id="wsnm277-operator-search" placeholder="<?php esc_attr_e('Search operators...','talktohim-fast-chat');?>"/><label class="screen-reader-text" for="wsnm277-operator-filter"><?php esc_html_e('Filter operators','talktohim-fast-chat');?></label><select id="wsnm277-operator-filter"><option value="all"><?php esc_html_e('All operators','talktohim-fast-chat');?></option><option value="enabled"><?php esc_html_e('Enabled','talktohim-fast-chat');?></option><option value="disabled"><?php esc_html_e('Disabled or drafts','talktohim-fast-chat');?></option></select></div>
    <div class="wsnm277-operator-grid">
	<?php if(!$posts):?><div class="wsnm277-v2-section"><p><?php esc_html_e('No operators yet. Add your first operator to use the multi-operator popup.','talktohim-fast-chat');?></p></div><?php endif;?>
	<?php foreach($posts as $post):
		$active=wsnm277_operator_meta($post->ID,'active','1')==='1';$phone=wsnm277_operator_meta($post->ID,'phone');$role=wsnm277_operator_meta($post->ID,'role');$photo=absint(wsnm277_operator_meta($post->ID,'photo'));
		$operator=array('hours'=>get_post_meta($post->ID,'_wsnm277_hours',true),'availability_mode'=>wsnm277_operator_availability_mode($post->ID));
		$status=$post->post_status!=='publish'?__('Draft','talktohim-fast-chat'):(!$active?__('Disabled','talktohim-fast-chat'):($operator['availability_mode']==='always'?__('Available 24/7','talktohim-fast-chat'):(wsnm277_is_operator_available($operator)?__('Available by schedule','talktohim-fast-chat'):__('Outside working hours','talktohim-fast-chat'))));
		?>
		<article class="wsnm277-operator-card" draggable="true" data-operator-id="<?php echo esc_attr($post->ID);?>" data-search="<?php echo esc_attr(strtolower($post->post_title.' '.$role.' '.$phone));?>" data-active="<?php echo ($active&&$post->post_status==='publish')?'enabled':'disabled';?>"><div class="wsnm277-operator-grip" title="<?php esc_attr_e('Drag to reorder','talktohim-fast-chat');?>" aria-hidden="true">⋮⋮</div>
		<div class="wsnm277-operator-list-photo"><?php if($photo){echo wp_get_attachment_image($photo,'thumbnail',false,array('alt'=>''));}else{echo esc_html(function_exists('mb_substr')?mb_substr($post->post_title,0,1):substr($post->post_title,0,1));}?></div>
		<div class="wsnm277-operator-list-copy"><h2><?php echo esc_html($post->post_title);?></h2><span><?php echo esc_html($role);?></span><small class="wsnm277-operator-status <?php echo ($active&&$post->post_status==='publish'&&wsnm277_is_operator_available($operator))?'is-available':'is-unavailable';?>"><?php echo esc_html($status);?></small><small><?php echo esc_html($phone);?></small></div>
		<div class="wsnm277-operator-list-actions"><button type="button" class="button wsnm277-order-up" aria-label="<?php esc_attr_e('Move operator up','talktohim-fast-chat');?>">↑</button><button type="button" class="button wsnm277-order-down" aria-label="<?php esc_attr_e('Move operator down','talktohim-fast-chat');?>">↓</button><a class="button" href="<?php echo esc_url(admin_url('admin.php?page='.WSNM277_SLUG.'-operators&view=edit&operator_id='.$post->ID));?>"><?php esc_html_e('Edit','talktohim-fast-chat');?></a><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><input type="hidden" name="action" value="wsnm277_duplicate_operator"/><input type="hidden" name="operator_id" value="<?php echo esc_attr($post->ID);?>"/><?php wp_nonce_field('wsnm277_dup_'.$post->ID);?><button type="submit" class="button button-secondary"><?php esc_html_e('Duplicate','talktohim-fast-chat');?></button></form></div></article>
	<?php endforeach;?></div><p id="wsnm277-operators-feedback" role="status" aria-live="polite"></p>
	</div>
	<?php
}
function wsnm277_sort_operator_directory(){
	if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>__('Insufficient permissions.','talktohim-fast-chat')),403);
	check_ajax_referer('wsnm277_operator_sort','nonce');
	$ids=isset($_POST['ids'])&&is_array($_POST['ids'])?array_values(array_unique(array_map('absint',wp_unslash($_POST['ids'])))):array();
	foreach($ids as $index=>$id){if(get_post_type($id)==='wsnm277_operator'){wp_update_post(array('ID'=>$id,'menu_order'=>$index*10));}}
	wp_send_json_success();
}
add_action('wp_ajax_wsnm277_sort_operators','wsnm277_sort_operator_directory');
function wsnm277_duplicate_operator(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('Insufficient permissions.','talktohim-fast-chat'),403);
	$id=isset($_POST['operator_id'])?absint($_POST['operator_id']):0;
	check_admin_referer('wsnm277_dup_'.$id);
	$original=get_post($id);if(!$original||$original->post_type!=='wsnm277_operator')wp_die(esc_html__('Invalid operator.','talktohim-fast-chat'));
	$new=wp_insert_post(array('post_type'=>'wsnm277_operator','post_status'=>'draft','post_title'=>$original->post_title.' '. __('(Copy)','talktohim-fast-chat'),'menu_order'=>$original->menu_order+1),true);
	if(is_wp_error($new))wp_die(esc_html__('Could not duplicate operator.','talktohim-fast-chat'));
	foreach(array('role','description','prefix','phone','message','photo','active','hours','availability_mode') as $key){update_post_meta($new,'_wsnm277_'.$key,get_post_meta($id,'_wsnm277_'.$key,true));}
	wp_safe_redirect(admin_url('admin.php?page='.WSNM277_SLUG.'-operators&view=edit&operator_id='.$new));exit;
}
add_action('admin_post_wsnm277_duplicate_operator','wsnm277_duplicate_operator');
