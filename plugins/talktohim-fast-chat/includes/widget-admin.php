<?php
/** Five-tab widget settings UI and protected, unsaved website preview. */
if(!defined('ABSPATH')){exit;}
function wsnm277_v2_tabs(){return array('general'=>__('General','talktohim-fast-chat'),'appearance'=>__('Appearance','talktohim-fast-chat'),'visibility'=>__('Visibility','talktohim-fast-chat'),'behavior'=>__('Behavior','talktohim-fast-chat'),'advanced'=>__('Advanced','talktohim-fast-chat'));}
function wsnm277_v2_tab(){
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation tab; no state is changed.
	$tab=isset($_GET['tab'])?sanitize_key(wp_unslash($_GET['tab'])):'general';
	return array_key_exists($tab,wsnm277_v2_tabs())?$tab:'general';
}
function wsnm277_v2_field_definitions(){
	return array(
	'general'=>array(
		__('Contact Setup','talktohim-fast-chat')=>array('contact_setup'=>array(__('Contact Setup','talktohim-fast-chat'),'setup')),
		__('Main Settings','talktohim-fast-chat')=>array(
			'enabled'=>array(__('Enable Floating Widget','talktohim-fast-chat'),'bool'), 'mode'=>array(__('Widget Mode','talktohim-fast-chat'),'select',array('smart'=>__('Smart Mode','talktohim-fast-chat'),'popup'=>__('Always Show Popup','talktohim-fast-chat'),'direct'=>__('Direct WhatsApp Link','talktohim-fast-chat'))),
			'default_operator'=>array(__('Default Operator','talktohim-fast-chat'),'operators'),
			'label'=>array(__('Button Label','talktohim-fast-chat'),'text'), 'message'=>array(__('Pre-filled Message','talktohim-fast-chat'),'textarea'),
		),
		__('Primary WhatsApp Contact','talktohim-fast-chat')=>array('primary_name'=>array(__('Display Name','talktohim-fast-chat'),'text'),'primary_role'=>array(__('Contact Role (optional)','talktohim-fast-chat'),'text'),'prefix'=>array(__('Country Prefix','talktohim-fast-chat'),'prefix'),'phone'=>array(__('WhatsApp Number','talktohim-fast-chat'),'tel')),
		__('Operator Team Options','talktohim-fast-chat')=>array('include_primary'=>array(__('Include Primary Contact in Popup','talktohim-fast-chat'),'bool'),'primary_fallback'=>array(__('Use Primary Contact as Fallback','talktohim-fast-chat'),'bool')),
		__('Popup Content','talktohim-fast-chat')=>array('popup_title'=>array(__('Popup Title','talktohim-fast-chat'),'text'),'popup_subtitle'=>array(__('Popup Subtitle','talktohim-fast-chat'),'textarea'),'show_footer'=>array(__('Show Footer Note','talktohim-fast-chat'),'bool'),'footer_note'=>array(__('Popup Footer Note','talktohim-fast-chat'),'text')),
	),
	'appearance'=>array(
		__('Button Design','talktohim-fast-chat')=>array(
			'shape'=>array(__('Desktop Button Shape','talktohim-fast-chat'),'select',array('pill'=>__('Rounded Pill','talktohim-fast-chat'),'rectangle'=>__('Rounded Rectangle','talktohim-fast-chat'),'circle'=>__('Icon-only Circle','talktohim-fast-chat'))),
			'mobile_shape'=>array(__('Mobile Button Shape','talktohim-fast-chat'),'select',array('inherit'=>__('Same as Desktop','talktohim-fast-chat'),'pill'=>__('Rounded Pill','talktohim-fast-chat'),'rectangle'=>__('Rounded Rectangle','talktohim-fast-chat'),'circle'=>__('Icon-only Circle','talktohim-fast-chat'))),
			'color'=>array(__('Button Color','talktohim-fast-chat'),'color'),'button_text_color'=>array(__('Button Text Color','talktohim-fast-chat'),'color'),
			'button_size'=>array(__('Desktop Button Size','talktohim-fast-chat'),'select',array('small'=>__('Small','talktohim-fast-chat'),'medium'=>__('Medium','talktohim-fast-chat'),'large'=>__('Large','talktohim-fast-chat'))),
			'mobile_button_size'=>array(__('Mobile Button Size','talktohim-fast-chat'),'select',array('inherit'=>__('Same as Desktop','talktohim-fast-chat'),'small'=>__('Small','talktohim-fast-chat'),'medium'=>__('Medium','talktohim-fast-chat'),'large'=>__('Large','talktohim-fast-chat'))),
			'button_font_size'=>array(__('Button Font Size (px)','talktohim-fast-chat'),'number'),
			'show_label'=>array(__('Show Button Label','talktohim-fast-chat'),'bool'),'button_shadow'=>array(__('Button Shadow','talktohim-fast-chat'),'bool'),'button_hover'=>array(__('Button Hover Effect','talktohim-fast-chat'),'select',array('lift'=>__('Subtle Lift','talktohim-fast-chat'),'none'=>__('None','talktohim-fast-chat'))),
		),
		__('External Button Label','talktohim-fast-chat')=>array('external_label_enabled'=>array(__('Enable External Label','talktohim-fast-chat'),'bool'),'external_label_text'=>array(__('Label Message','talktohim-fast-chat'),'textarea'),'mobile_external_label'=>array(__('External Label on Mobile','talktohim-fast-chat'),'select',array('inherit'=>__('Same as Desktop','talktohim-fast-chat'),'show'=>__('Show','talktohim-fast-chat'),'hide'=>__('Hide','talktohim-fast-chat')))),
		__('Popup Design','talktohim-fast-chat')=>array(
			'header_color'=>array(__('Header Background Color (blank = button color)','talktohim-fast-chat'),'color_optional'),'header_text_color'=>array(__('Header Text Color','talktohim-fast-chat'),'color'),'popup_bg'=>array(__('Popup Background Color','talktohim-fast-chat'),'color'),'popup_text'=>array(__('Popup Text Color','talktohim-fast-chat'),'color'),
			'popup_width'=>array(__('Popup Width Desktop (px)','talktohim-fast-chat'),'number'),'popup_radius'=>array(__('Popup Border Radius (px)','talktohim-fast-chat'),'number'),'popup_shadow'=>array(__('Popup Shadow','talktohim-fast-chat'),'bool'),
			'header_icon'=>array(__('Show Header Icon','talktohim-fast-chat'),'bool'),'operator_photos'=>array(__('Show Operator Photos','talktohim-fast-chat'),'bool'),'operator_roles'=>array(__('Show Operator Roles','talktohim-fast-chat'),'bool'),'operator_status'=>array(__('Show Availability Status','talktohim-fast-chat'),'bool'),'operator_description'=>array(__('Show Operator Description','talktohim-fast-chat'),'bool'),
			'card_style'=>array(__('Operator Card Style','talktohim-fast-chat'),'select',array('soft'=>__('Soft Border','talktohim-fast-chat'),'flat'=>__('Flat','talktohim-fast-chat'))),'card_hover'=>array(__('Highlight Card on Hover','talktohim-fast-chat'),'bool'),
		),
		__('Advanced Colors','talktohim-fast-chat')=>array('available_color'=>array(__('Available Status Color','talktohim-fast-chat'),'color'),'outside_color'=>array(__('Outside Hours Status Color','talktohim-fast-chat'),'color'),'card_bg'=>array(__('Operator Card Background','talktohim-fast-chat'),'color'),'card_border'=>array(__('Operator Card Border','talktohim-fast-chat'),'color')),
	),
	'visibility'=>array(
		__('Device Visibility','talktohim-fast-chat')=>array('show_desktop'=>array(__('Show on Desktop','talktohim-fast-chat'),'bool'),'show_mobile'=>array(__('Show on Mobile','talktohim-fast-chat'),'bool'),'breakpoint'=>array(__('Mobile Breakpoint (px)','talktohim-fast-chat'),'number')),
		__('Position & Spacing','talktohim-fast-chat')=>array('position'=>array(__('Widget Position','talktohim-fast-chat'),'select',array('right'=>__('Bottom Right','talktohim-fast-chat'),'left'=>__('Bottom Left','talktohim-fast-chat'))),'desktop_bottom'=>array(__('Desktop Bottom Offset (px)','talktohim-fast-chat'),'number'),'desktop_side'=>array(__('Desktop Side Offset (px)','talktohim-fast-chat'),'number'),'mobile_bottom'=>array(__('Mobile Bottom Offset (px)','talktohim-fast-chat'),'number'),'mobile_side'=>array(__('Mobile Side Offset (px)','talktohim-fast-chat'),'number'),'safe_area'=>array(__('Respect Mobile Safe Area','talktohim-fast-chat'),'bool'),'z_index'=>array(__('Widget Z-Index','talktohim-fast-chat'),'number')),
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- UI select value, not a get_posts() exclude argument.
		__('Page Targeting','talktohim-fast-chat')=>array('display_rule'=>array(__('Display Rules','talktohim-fast-chat'),'select',array('all'=>__('Entire Website','talktohim-fast-chat'),'only'=>__('Only Selected Pages / Types','talktohim-fast-chat'),'exclude'=>__('Exclude Selected Pages / Types','talktohim-fast-chat'))),'included_pages'=>array(__('Included Pages and Posts','talktohim-fast-chat'),'pages'),'excluded_pages'=>array(__('Excluded Pages and Posts','talktohim-fast-chat'),'pages'),'included_types'=>array(__('Included Post Types','talktohim-fast-chat'),'types'),'excluded_types'=>array(__('Excluded Post Types','talktohim-fast-chat'),'types'),'hide_checkout'=>array(__('Hide on WooCommerce Checkout','talktohim-fast-chat'),'bool'),'hide_cart'=>array(__('Hide on WooCommerce Cart','talktohim-fast-chat'),'bool')),
	),
	'behavior'=>array(
		__('Operators','talktohim-fast-chat')=>array('outside_hours'=>array(__('Operators Outside Working Hours','talktohim-fast-chat'),'select',array('show'=>__('Show with Outside Hours Label','talktohim-fast-chat'),'hide'=>__('Hide Automatically','talktohim-fast-chat'))),'available_label'=>array(__('Available Status Text','talktohim-fast-chat'),'text'),'outside_hours_label'=>array(__('Outside Working Hours Text','talktohim-fast-chat'),'text'),'allow_outside_contact'=>array(__('Allow Contact Outside Working Hours','talktohim-fast-chat'),'bool'),'sort_operators'=>array(__('Sort Operators By','talktohim-fast-chat'),'select',array('manual'=>__('Manual Order','talktohim-fast-chat'),'name'=>__('Name','talktohim-fast-chat')))),
		__('Opening Behavior','talktohim-fast-chat')=>array('auto_open'=>array(__('Auto-open Popup','talktohim-fast-chat'),'bool'),'auto_delay'=>array(__('Auto-open Delay (seconds)','talktohim-fast-chat'),'number'),'open_on_scroll'=>array(__('Open After First Scroll','talktohim-fast-chat'),'bool'),'once_per_session'=>array(__('Auto-open Once Per Session','talktohim-fast-chat'),'bool'),'close_outside'=>array(__('Close on Outside Click','talktohim-fast-chat'),'bool'),'new_tab'=>array(__('Open WhatsApp in New Tab','talktohim-fast-chat'),'bool')),
		__('Animations','talktohim-fast-chat')=>array('animations'=>array(__('Enable Animations','talktohim-fast-chat'),'bool'),'widget_entrance'=>array(__('Widget Entrance Animation','talktohim-fast-chat'),'select',array('fade'=>__('Fade In','talktohim-fast-chat'),'none'=>__('None','talktohim-fast-chat'))),'popup_entrance'=>array(__('Popup Entrance Animation','talktohim-fast-chat'),'select',array('slide'=>__('Slide Up and Fade','talktohim-fast-chat'),'fade'=>__('Fade','talktohim-fast-chat'),'none'=>__('None','talktohim-fast-chat'))),'animation_duration'=>array(__('Animation Duration','talktohim-fast-chat'),'select',array('180'=>__('180ms','talktohim-fast-chat'),'200'=>__('200ms','talktohim-fast-chat'),'220'=>__('220ms','talktohim-fast-chat'),'300'=>__('300ms','talktohim-fast-chat'))),'pulse'=>array(__('Button Pulse Effect','talktohim-fast-chat'),'bool')),
		__('Unavailable Operators','talktohim-fast-chat')=>array('no_agents_action'=>array(__('No Operators Available Action','talktohim-fast-chat'),'select',array('message'=>__('Show Availability Message','talktohim-fast-chat'),'hide_widget'=>__('Hide Widget','talktohim-fast-chat'))),'unavailable_title'=>array(__('Unavailable Title','talktohim-fast-chat'),'text'),'unavailable_message'=>array(__('Unavailable Message','talktohim-fast-chat'),'textarea'),'fallback_contact'=>array(__('Show Fallback Contact Button','talktohim-fast-chat'),'bool'),'fallback_label'=>array(__('Fallback Button Label','talktohim-fast-chat'),'text')),
	),
	'advanced'=>array(
		__('Dynamic Messages','talktohim-fast-chat')=>array('dynamic_placeholders'=>array(__('Enable Dynamic Placeholders','talktohim-fast-chat'),'bool'),'message_priority'=>array(__('Message Priority','talktohim-fast-chat'),'select',array('operator'=>__('Operator Message First','talktohim-fast-chat'),'general'=>__('General Message First','talktohim-fast-chat')))),
		__('Privacy & Accessibility','talktohim-fast-chat')=>array('external_notice'=>array(__('Show External Service Notice','talktohim-fast-chat'),'bool'),'external_notice_text'=>array(__('External Service Notice Text','talktohim-fast-chat'),'text')),
	),
	);
}
function wsnm277_v2_legacy_key($short){$legacy=array('enabled','prefix','phone','message','label','color','display_mode','position','show_mobile','show_desktop');return in_array($short,$legacy,true)?'wsnm277_widget_'.$short:$short;}
function wsnm277_v2_field($key,$def,$config){
	$k=wsnm277_v2_legacy_key($key);$type=$def[1];$val=$config[$k]??'';$id='wsnm277_field_'.$key;
	$name='wsnm277_config['.$k.']';
	?><div class="wsnm277-v2-field" data-setting="<?php echo esc_attr($key);?>"><label for="<?php echo esc_attr($id);?>" class="wsnm277-v2-label"><?php echo esc_html($def[0]); ?></label><div class="wsnm277-v2-control">
	<?php if($type==='setup'):?>
	<div class="wsnm277-v2-setup-options" role="radiogroup" aria-label="<?php esc_attr_e('Contact Setup','talktohim-fast-chat');?>">
		<label class="wsnm277-v2-setup-card"><input type="radio" name="<?php echo esc_attr($name);?>" value="single" <?php checked($val,'single');?> /><span class="wsnm277-v2-setup-text"><strong><?php esc_html_e('Single Contact','talktohim-fast-chat');?></strong><small><?php esc_html_e('Use one WhatsApp number without creating operators.','talktohim-fast-chat');?></small></span></label>
		<label class="wsnm277-v2-setup-card"><input type="radio" name="<?php echo esc_attr($name);?>" value="team" <?php checked($val,'team');?> /><span class="wsnm277-v2-setup-text"><strong><?php esc_html_e('Operator Team','talktohim-fast-chat');?></strong><small><?php esc_html_e('Manage operators with photos, working hours and separate numbers.','talktohim-fast-chat');?></small></span></label>
	</div>
	<?php elseif($type==='bool'):?><label class="wsnm277-v2-check"><input type="checkbox" id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>" value="1" <?php checked($val,'1');?> /><span><?php esc_html_e('Enabled','talktohim-fast-chat');?></span></label>
	<?php elseif($type==='select'):?><select id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>"><?php foreach($def[2] as $opt=>$label):?><option value="<?php echo esc_attr($opt);?>" <?php selected($val,$opt);?>><?php echo esc_html($label);?></option><?php endforeach;?></select>
	<?php elseif($type==='prefix'):?><select id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>"><?php foreach(wsnm277_get_country_list() as $opt=>$label):?><option value="<?php echo esc_attr($opt);?>" <?php selected((string)$val,(string)$opt);?>><?php echo esc_html($label);?></option><?php endforeach;?></select>
	<?php elseif($type==='operators'):?><select id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>"><option value="0"><?php esc_html_e('Automatic (first enabled operator)','talktohim-fast-chat');?></option><?php foreach(wsnm277_get_operators() as $op):?><option value="<?php echo esc_attr($op['id']);?>" <?php selected((int)$val,$op['id']);?>><?php echo esc_html($op['name']);?></option><?php endforeach;?></select>
	<?php elseif($type==='textarea'):?><textarea id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>" rows="3"><?php echo esc_textarea($val);?></textarea>
	<?php elseif($type==='pages'):?>
	<div class="wsnm277-v2-page-picker"
		data-placeholder="<?php esc_attr_e('Search pages or posts by title or ID...','talktohim-fast-chat');?>"
		data-select="<?php esc_attr_e('Select a page or post','talktohim-fast-chat');?>"
		data-no-match="<?php esc_attr_e('No matching pages or posts','talktohim-fast-chat');?>"
		data-empty="<?php esc_attr_e('No pages or posts added yet.','talktohim-fast-chat');?>"
		data-remove="<?php esc_attr_e('Remove','talktohim-fast-chat');?>"
		data-count="<?php esc_attr_e('Items selected:','talktohim-fast-chat');?>">
		<div class="wsnm277-v2-page-picker-ui">
			<div class="wsnm277-v2-page-picker-toolbar">
				<input type="search" class="wsnm277-v2-page-picker-search" placeholder="<?php esc_attr_e('Search pages or posts by title or ID...','talktohim-fast-chat');?>" aria-label="<?php esc_attr_e('Search pages or posts','talktohim-fast-chat');?>" />
				<select class="wsnm277-v2-page-picker-choice" aria-label="<?php esc_attr_e('Page or post to add','talktohim-fast-chat');?>"></select>
				<button type="button" class="button wsnm277-v2-page-picker-add"><?php esc_html_e('Add','talktohim-fast-chat');?></button>
			</div>
			<div class="wsnm277-v2-page-picker-selected" role="list" aria-label="<?php esc_attr_e('Selected pages or posts','talktohim-fast-chat');?>"></div>
			<p class="wsnm277-v2-page-picker-count" aria-live="polite"></p>
		</div>
		<select multiple size="5" class="wsnm277-v2-page-picker-source" id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>[]"><?php foreach(get_posts(array('post_type'=>array('page','post'),'post_status'=>'publish','posts_per_page'=>-1,'orderby'=>'title','order'=>'ASC')) as $page):?><option value="<?php echo esc_attr($page->ID);?>" <?php echo in_array($page->ID,(array)$val,true)?'selected="selected"':'';?>><?php echo esc_html($page->post_title.' (#'.$page->ID.')');?></option><?php endforeach;?></select>
		<span class="description wsnm277-v2-pages-fallback"><?php esc_html_e('Use Ctrl/Cmd to select multiple pages or posts.','talktohim-fast-chat');?></span>
	</div>
	<?php elseif($type==='types'):?>
	<div class="wsnm277-v2-page-picker"
		data-select="<?php esc_attr_e('Select a post type','talktohim-fast-chat');?>"
		data-no-match="<?php esc_attr_e('No matching post types','talktohim-fast-chat');?>"
		data-empty="<?php esc_attr_e('No post types added yet.','talktohim-fast-chat');?>"
		data-remove="<?php esc_attr_e('Remove','talktohim-fast-chat');?>"
		data-count="<?php esc_attr_e('Post types selected:','talktohim-fast-chat');?>">
		<div class="wsnm277-v2-page-picker-ui">
			<div class="wsnm277-v2-page-picker-toolbar">
				<input type="search" class="wsnm277-v2-page-picker-search" placeholder="<?php esc_attr_e('Search post types...','talktohim-fast-chat');?>" aria-label="<?php esc_attr_e('Search post types','talktohim-fast-chat');?>" />
				<select class="wsnm277-v2-page-picker-choice" aria-label="<?php esc_attr_e('Post type to add','talktohim-fast-chat');?>"></select>
				<button type="button" class="button wsnm277-v2-page-picker-add"><?php esc_html_e('Add','talktohim-fast-chat');?></button>
			</div>
			<div class="wsnm277-v2-page-picker-selected" role="list" aria-label="<?php esc_attr_e('Selected post types','talktohim-fast-chat');?>"></div>
			<p class="wsnm277-v2-page-picker-count" aria-live="polite"></p>
		</div>
		<select multiple size="4" class="wsnm277-v2-page-picker-source" id="<?php echo esc_attr($id);?>" name="<?php echo esc_attr($name);?>[]"><?php foreach(get_post_types(array('public'=>true),'objects') as $pt):?><option value="<?php echo esc_attr($pt->name);?>" <?php echo in_array($pt->name,(array)$val,true)?'selected="selected"':'';?>><?php echo esc_html($pt->label);?></option><?php endforeach;?></select>
		<span class="description wsnm277-v2-pages-fallback"><?php esc_html_e('Use Ctrl/Cmd to select multiple post types.','talktohim-fast-chat');?></span>
	</div>
	<?php else: $numeric=$type==='number';?><input id="<?php echo esc_attr($id);?>" type="<?php echo esc_attr($type==='color'?'color':($type==='tel'?'tel':($numeric?'number':'text')));?>" <?php echo $numeric?'min="0" step="1"':'';?> name="<?php echo esc_attr($name);?>" value="<?php echo esc_attr($val);?>" <?php echo $type==='tel'?'inputmode="numeric"':'';?> <?php echo $type==='color_optional'?'pattern="#[a-fA-F0-9]{6}" placeholder="#25D366"':'';?> />
	<?php endif;?>
	<?php if($key==='available_label'||$key==='outside_hours_label'):?><p class="description"><?php esc_html_e('Text shown next to an operator in the contact popup. Customize the label to match the language of your visitors.','talktohim-fast-chat');?></p><?php endif;?>
	<?php if($key==='breakpoint'):?><p class="description"><?php esc_html_e('Screen width at which the widget switches between desktop and mobile layouts (default: 768 px). At this width and below, the popup opens above the floating button using the mobile visibility and spacing settings. Increase the value for wider screens or tablets; decrease it to keep the desktop layout on smaller screens.','talktohim-fast-chat');?></p><?php endif;?>
	<?php if($key==='mobile_shape'||$key==='mobile_button_size'):?><p class="description"><?php esc_html_e('Mobile settings apply at or below the Mobile Breakpoint in Visibility. Same as Desktop preserves your existing design.','talktohim-fast-chat');?></p><?php endif;?>
	<?php if($key==='mobile_external_label'):?><p class="description"><?php esc_html_e('Only shown with an Icon-only Circle. Same as Desktop uses the main External Label setting.','talktohim-fast-chat');?></p><?php endif;?>
	<?php if($key==='external_label_enabled'):?><p class="description"><?php esc_html_e('Show a clickable message next to the icon-only circle. Hidden for other button shapes.','talktohim-fast-chat');?></p><?php endif;?>
		<?php if($key==='external_label_text'):?><p class="description"><?php esc_html_e('Clicking the message opens the same WhatsApp chat or contact popup as the circular button.','talktohim-fast-chat');?></p><?php endif;?>
		<?php if($key==='phone'):?><p class="description"><?php esc_html_e('In Single Contact mode, this is the visitor contact number. In Operator Team mode, it is used only when explicitly included in the popup or enabled as fallback.','talktohim-fast-chat');?></p><?php endif;?>
	</div></div><?php
}
function wsnm277_render_widget_settings_page(){
	if(!current_user_can('manage_options')){wp_die(esc_html__('Insufficient permissions.','talktohim-fast-chat'));}
	$tab=wsnm277_v2_tab();$config=wsnm277_v2_config();$defs=wsnm277_v2_field_definitions();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice after a separately nonce-protected redirect.
	$wsnm277_status = isset($_GET['wsnm277_status']) ? sanitize_key(wp_unslash($_GET['wsnm277_status'])) : '';
	?>
	<div class="wrap wsnm277-v2-wrap" id="wsnm277-v2-admin" data-contact-setup="<?php echo esc_attr($config['contact_setup']);?>" data-button-shape="<?php echo esc_attr($config['shape']);?>" data-mobile-button-shape="<?php echo esc_attr($config['mobile_shape']);?>" data-preview-loading="<?php esc_attr_e('Preparing private website preview...','talktohim-fast-chat');?>" data-preview-ready="<?php esc_attr_e('Preview ready. Changes have not been saved.','talktohim-fast-chat');?>" data-preview-error="<?php esc_attr_e('Unable to create preview.','talktohim-fast-chat');?>" data-preview-open="<?php esc_attr_e('Open Private Preview','talktohim-fast-chat');?>">
	<div class="wsnm277-v2-heading"><div><h1><?php esc_html_e('Floating Widget','talktohim-fast-chat');?></h1><p><?php esc_html_e('Configure your WhatsApp contact widget. Changes are not published until saved.','talktohim-fast-chat');?></p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page='.WSNM277_SLUG.'-operators'));?>"><?php esc_html_e('Manage Operators','talktohim-fast-chat');?></a></div>
	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Widget Settings Tabs','talktohim-fast-chat');?>"><?php foreach(wsnm277_v2_tabs() as $slug=>$label):?><a class="nav-tab <?php echo $slug===$tab?'nav-tab-active':'';?>" <?php echo $slug===$tab?'aria-current="page"':'';?> href="<?php echo esc_url(admin_url('admin.php?page='.WSNM277_SLUG.'-widget&tab='.$slug));?>"><?php echo esc_html($label);?></a><?php endforeach;?></nav>
	<?php if(in_array($wsnm277_status,array('saved','reset'),true)):?><div class="notice notice-success is-dismissible"><p><?php echo $wsnm277_status==='reset'?esc_html__('Current tab settings reset to defaults.','talktohim-fast-chat'):esc_html__('Widget settings saved.','talktohim-fast-chat');?></p></div><?php endif;?>
	<div class="wsnm277-v2-layout"><div class="wsnm277-v2-main"><form id="wsnm277-v2-form" action="<?php echo esc_url(admin_url('admin-post.php'));?>" method="post" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php'));?>" data-preview-url="<?php echo esc_url(home_url('/'));?>">
	<input type="hidden" name="action" value="wsnm277_save_widget_v2"/><input type="hidden" name="wsnm277_tab" value="<?php echo esc_attr($tab);?>"/><?php wp_nonce_field('wsnm277_widget_v2_'.$tab,'wsnm277_nonce');?>
	<?php foreach($defs[$tab] as $section=>$fields):?><?php $team_section=($tab==='general' && $section===__('Operator Team Options','talktohim-fast-chat'));$external_section=($tab==='appearance' && $section===__('External Button Label','talktohim-fast-chat'));?><section class="wsnm277-v2-section<?php echo $team_section?' wsnm277-v2-team-settings':'';?><?php echo $external_section?' wsnm277-v2-external-settings':'';?>"<?php echo $team_section?' data-team-options="1"':'';?>><div class="wsnm277-v2-section-title"><h2><?php echo esc_html($section);?></h2></div><?php if($team_section):?><p class="description"><?php esc_html_e('The primary number is not added to the operator list automatically. Enable either option to use it alongside your operators.','talktohim-fast-chat');?></p><?php endif;?><?php if($tab==='advanced' && $section===__('Dynamic Messages','talktohim-fast-chat')):?><p class="description"><?php esc_html_e('Available placeholders: {site_name}, {page_title}, {page_url}, {operator_name}, {operator_role}.','talktohim-fast-chat');?></p><?php endif;?><?php foreach($fields as $key=>$def){if(in_array($key,array('hide_checkout','hide_cart'),true)&&!class_exists('WooCommerce'))continue;wsnm277_v2_field($key,$def,$config);}?></section><?php endforeach;?>
	<div class="wsnm277-v2-actions"><button type="submit" class="button button-primary button-large"><?php esc_html_e('Save Changes','talktohim-fast-chat');?></button><button type="button" class="button" id="wsnm277-preview-website"><?php esc_html_e('Preview on Website','talktohim-fast-chat');?></button><button type="button" class="button button-link-delete" id="wsnm277-reset-tab" data-confirm="<?php esc_attr_e('Reset all settings in this tab to defaults? This cannot be undone.','talktohim-fast-chat');?>"><?php esc_html_e('Reset to Defaults','talktohim-fast-chat');?></button></div><p id="wsnm277-v2-feedback" role="status" aria-live="polite"></p>
	</form><form id="wsnm277-v2-reset-form" action="<?php echo esc_url(admin_url('admin-post.php'));?>" method="post"><input type="hidden" name="action" value="wsnm277_reset_widget_v2"/><input type="hidden" name="wsnm277_tab" value="<?php echo esc_attr($tab);?>"/><?php wp_nonce_field('wsnm277_widget_v2_'.$tab,'wsnm277_nonce');?></form></div>
	<aside class="wsnm277-v2-preview"><div class="wsnm277-v2-preview-header"><h2><?php esc_html_e('Live Preview','talktohim-fast-chat');?></h2><div class="wsnm277-v2-device"><button type="button" class="button" data-device="desktop" aria-pressed="true"><?php esc_html_e('Desktop','talktohim-fast-chat');?></button><button type="button" class="button" data-device="mobile" aria-pressed="false"><?php esc_html_e('Mobile','talktohim-fast-chat');?></button></div></div><div class="wsnm277-v2-preview-screen wsnm277-v2-popup-open" data-device="desktop" data-shape="<?php echo esc_attr($config['shape']);?>" data-size="<?php echo esc_attr($config['button_size']);?>" data-external-enabled="<?php echo esc_attr($config['external_label_enabled']);?>" data-pulse="<?php echo esc_attr($config['pulse']);?>" data-color="<?php echo esc_attr($config['wsnm277_widget_color']);?>" data-header-color="<?php echo esc_attr($config['header_color']);?>" data-text-color="<?php echo esc_attr($config['button_text_color']);?>"><div class="wsnm277-v2-preview-popup"><div class="wsnm277-v2-preview-popup-head"><button class="wsnm277-v2-preview-close" type="button" aria-label="<?php esc_attr_e('Close sample popup','talktohim-fast-chat');?>">×</button><strong data-preview="title"><?php echo esc_html($config['popup_title']);?></strong><small data-preview="subtitle"><?php echo esc_html($config['popup_subtitle']);?></small></div><div class="wsnm277-v2-preview-person"><span class="wsnm277-v2-avatar">A</span><span><b><?php esc_html_e('Example Operator','talktohim-fast-chat');?></b><small><?php esc_html_e('Customer Support','talktohim-fast-chat');?></small><small class="wsnm277-preview-status is-online" data-preview="available_label" data-fallback="<?php echo esc_attr__('Available now','talktohim-fast-chat');?>"><?php echo esc_html($config['available_label']);?></small></span></div><div class="wsnm277-v2-preview-person"><span class="wsnm277-v2-avatar">S</span><span><b><?php esc_html_e('Sample Sales Contact','talktohim-fast-chat');?></b><small><?php esc_html_e('Sales','talktohim-fast-chat');?></small><small class="wsnm277-preview-status" data-preview="outside_hours_label" data-fallback="<?php echo esc_attr__('Outside working hours','talktohim-fast-chat');?>"><?php echo esc_html($config['outside_hours_label']);?></small></span></div></div><button type="button" class="wsnm277-v2-preview-button" id="wsnm277-v2-preview-toggle" aria-label="<?php esc_attr_e('Toggle sample popup','talktohim-fast-chat');?>" aria-expanded="true"><svg class="wsnm277-v2-handset" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M8 12h.01"/><path d="M12 12h.01"/><path d="M16 12h.01"/></svg><span data-preview="label"><?php echo esc_html($config['wsnm277_widget_label']);?></span><span class="wsnm277-v2-preview-external-label" data-preview="external_label_text" aria-hidden="true"><?php echo esc_html($config['external_label_text']);?></span></button></div><p class="description"><?php esc_html_e('This preview is illustrative. Use Preview on Website to test the actual popup with your saved operators and unsaved settings.','talktohim-fast-chat');?></p></aside></div></div>
	<?php
}
function wsnm277_v2_collect_post($tab){
	// Both callers already verify the tab-specific nonce and manage_options capability.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Schema/legacy sanitizers validate each key immediately below.
	$submitted=isset($_POST['wsnm277_config']) && is_array($_POST['wsnm277_config']) ? wp_unslash($_POST['wsnm277_config']) : array();
	return array_merge(wsnm277_v2_sanitize($submitted,$tab),wsnm277_v2_sanitize_legacy($submitted,$tab));
}
function wsnm277_v2_auth_post(){
	if(!current_user_can('manage_options'))wp_die(esc_html__('Insufficient permissions.','talktohim-fast-chat'),403);
	$tab=isset($_POST['wsnm277_tab'])?sanitize_key(wp_unslash($_POST['wsnm277_tab'])):'general';
	if(!array_key_exists($tab,wsnm277_v2_tabs()))wp_die(esc_html__('Invalid tab.','talktohim-fast-chat'),400);
	check_admin_referer('wsnm277_widget_v2_'.$tab,'wsnm277_nonce');return $tab;
}
function wsnm277_v2_save(){
	$tab=wsnm277_v2_auth_post();$fields=wsnm277_v2_collect_post($tab);$settings=wsnm277_v2_options();
	foreach($fields as $key=>$value){if(strpos($key,'wsnm277_widget_')===0){update_option($key,$value);}else{$settings[$key]=$value;}}
	update_option('wsnm277_widget_v2',$settings,false);
	// New installs default smart; existing installs are pinned to direct on first migration, see version migration hook.
	wp_safe_redirect(admin_url('admin.php?page='.WSNM277_SLUG.'-widget&tab='.$tab.'&wsnm277_status=saved'));exit;
}
add_action('admin_post_wsnm277_save_widget_v2','wsnm277_v2_save');
function wsnm277_v2_reset(){
	$tab=wsnm277_v2_auth_post();$stored=wsnm277_v2_options();$defaults=wsnm277_v2_defaults();
	foreach(wsnm277_v2_schema() as $key=>$spec){if($spec[0]===$tab){$stored[$key]=$defaults[$key];}}
	update_option('wsnm277_widget_v2',$stored,false);
	$legacy=wsnm277_v2_legacy_defaults();$keys=array('general'=>array('enabled','prefix','phone','message','label'),'appearance'=>array('color','display_mode'),'visibility'=>array('position','show_mobile','show_desktop'));
	foreach(($keys[$tab]??array()) as $key){$full='wsnm277_widget_'.$key;update_option($full,$legacy[$full]);}
	wp_safe_redirect(admin_url('admin.php?page='.WSNM277_SLUG.'-widget&tab='.$tab.'&wsnm277_status=reset'));exit;
}
add_action('admin_post_wsnm277_reset_widget_v2','wsnm277_v2_reset');
function wsnm277_v2_create_preview(){
	if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>__('Insufficient permissions.','talktohim-fast-chat')),403);
	$tab=isset($_POST['wsnm277_tab'])?sanitize_key(wp_unslash($_POST['wsnm277_tab'])):'general';
	if(!isset(wsnm277_v2_tabs()[$tab]))wp_send_json_error(array('message'=>__('Invalid tab.','talktohim-fast-chat')),400);
	check_ajax_referer('wsnm277_widget_v2_'.$tab,'wsnm277_nonce');
	$config=array_merge(wsnm277_v2_config(),wsnm277_v2_collect_post($tab));
	$token=wp_generate_password(40,false,false);
	set_transient('wsnm277_preview_'.hash('sha256',$token),array('user'=>get_current_user_id(),'config'=>$config),20*MINUTE_IN_SECONDS);
	wp_send_json_success(array('url'=>add_query_arg('wsnm277_preview',$token,home_url('/'))));
}
add_action('wp_ajax_wsnm277_preview_widget_v2','wsnm277_v2_create_preview');
/** Keep old users on direct mode; do not change their visible widget on plugin upgrade. */
function wsnm277_v2_migrate(){
	if(get_option('wsnm277_v2_migrated'))return;
	if(get_option('wsnm277_widget_enabled',false)!==false){$options=wsnm277_v2_defaults();$options['mode']='direct';if(get_option('wsnm277_widget_display_mode','icon_text')==='icon_only'){$options['shape']='circle';}update_option('wsnm277_widget_v2',$options,false);}
	update_option('wsnm277_v2_migrated','1',false);
}
add_action('init','wsnm277_v2_migrate',12);
