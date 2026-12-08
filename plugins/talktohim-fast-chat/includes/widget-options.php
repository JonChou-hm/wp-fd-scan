<?php
/** Widget 2.0 option schema and validation. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function wsnm277_v2_schema() {
	return array(
		// General.
		'contact_setup' => array('general','select','single',array('single','team')),
		'primary_name' => array('general','text',''),
		'primary_role' => array('general','text',''),
		'include_primary' => array('general','bool','0'),
		'primary_fallback' => array('general','bool','0'),
		'mode' => array('general','select','smart',array('smart','popup','direct')),
		'default_operator' => array('general','absint',0),
		'popup_title' => array('general','text','Chat with us'),
		'popup_subtitle' => array('general','textarea','Choose who you would like to contact.'),
		'footer_note' => array('general','text','We usually reply as soon as possible.'),
		'show_footer' => array('general','bool','0'),
		// Appearance.
		'shape' => array('appearance','select','pill',array('pill','rectangle','circle')),
		'mobile_shape' => array('appearance','select','inherit',array('inherit','pill','rectangle','circle')),
		'external_label_enabled' => array('appearance','bool','0'),
		'external_label_text' => array('appearance','textarea',__('Need help? Chat with us!','talktohim-fast-chat')),
		'mobile_external_label' => array('appearance','select','inherit',array('inherit','show','hide')),
		'button_text_color' => array('appearance','color','#FFFFFF'),
		'button_size' => array('appearance','select','medium',array('small','medium','large')),
		'mobile_button_size' => array('appearance','select','inherit',array('inherit','small','medium','large')),
		'button_font_size' => array('appearance','int',15,11,22),
		'button_shadow' => array('appearance','bool','1'),
		'button_hover' => array('appearance','select','lift',array('lift','none')),
		'show_label' => array('appearance','bool','1'),
		'header_color' => array('appearance','color',''),
		'header_text_color' => array('appearance','color','#FFFFFF'),
		'popup_bg' => array('appearance','color','#FFFFFF'),
		'popup_text' => array('appearance','color','#1E293B'),
		'popup_width' => array('appearance','int',380,300,480),
		'popup_radius' => array('appearance','int',16,0,32),
		'popup_shadow' => array('appearance','bool','1'),
		'header_icon' => array('appearance','bool','1'),
		'operator_photos' => array('appearance','bool','1'),
		'operator_roles' => array('appearance','bool','1'),
		'operator_status' => array('appearance','bool','1'),
		'operator_description' => array('appearance','bool','0'),
		'card_style' => array('appearance','select','soft',array('soft','flat')),
		'card_hover' => array('appearance','bool','1'),
		'available_color' => array('appearance','color','#16A34A'),
		'outside_color' => array('appearance','color','#64748B'),
		'card_bg' => array('appearance','color','#FFFFFF'),
		'card_border' => array('appearance','color','#E2E8F0'),
		// Visibility.
		'breakpoint' => array('visibility','int',768,480,1100),
		'desktop_bottom' => array('visibility','int',24,0,300),
		'desktop_side' => array('visibility','int',24,0,300),
		'mobile_bottom' => array('visibility','int',20,0,300),
		'mobile_side' => array('visibility','int',16,0,300),
		'safe_area' => array('visibility','bool','1'),
		'z_index' => array('visibility','int',9999,10,999999),
		'display_rule' => array('visibility','select','all',array('all','only','exclude')),
		'included_pages' => array('visibility','ids',array()),
		'excluded_pages' => array('visibility','ids',array()),
		'included_types' => array('visibility','keys',array()),
		'excluded_types' => array('visibility','keys',array()),
		'hide_checkout' => array('visibility','bool','0'),
		'hide_cart' => array('visibility','bool','0'),
		// Behavior.
		'outside_hours' => array('behavior','select','show',array('show','hide')),
		'available_label' => array('behavior','text',__('Available now','talktohim-fast-chat')),
		'outside_hours_label' => array('behavior','text',__('Outside working hours','talktohim-fast-chat')),
		'allow_outside_contact' => array('behavior','bool','1'),
		'sort_operators' => array('behavior','select','manual',array('manual','name')),
		'auto_open' => array('behavior','bool','0'),
		'auto_delay' => array('behavior','int',8,1,120),
		'open_on_scroll' => array('behavior','bool','0'),
		'once_per_session' => array('behavior','bool','1'),
		'close_outside' => array('behavior','bool','1'),
		'new_tab' => array('behavior','bool','1'),
		'animations' => array('behavior','bool','1'),
		'widget_entrance' => array('behavior','select','fade',array('fade','none')),
		'popup_entrance' => array('behavior','select','slide',array('slide','fade','none')),
		'animation_duration' => array('behavior','select','200',array('180','200','220','300')),
		'pulse' => array('behavior','bool','0'),
		'no_agents_action' => array('behavior','select','message',array('message','hide_widget')),
		'unavailable_title' => array('behavior','text',"We're currently offline"),
		'unavailable_message' => array('behavior','textarea','Our team is currently unavailable. Please try again during working hours.'),
		'fallback_contact' => array('behavior','bool','0'),
		'fallback_label' => array('behavior','text','Leave a message'),
		// Advanced.
		'dynamic_placeholders' => array('advanced','bool','1'),
		'message_priority' => array('advanced','select','operator',array('operator','general')),
		'external_notice' => array('advanced','bool','0'),
		'external_notice_text' => array('advanced','text','WhatsApp will open in a new tab.'),
		// Tracking is intentionally reserved for 2.1.0, not exposed as non-working UI.
	);
}
function wsnm277_v2_defaults() {
	$result = array();
	foreach ( wsnm277_v2_schema() as $key => $spec ) { $result[$key] = $spec[2]; }
	return $result;
}
function wsnm277_v2_sanitize( $raw, $tab = null ) {
	$raw = is_array($raw) ? $raw : array();
	$out = array();
	foreach ( wsnm277_v2_schema() as $key => $spec ) {
		if ( $tab && $spec[0] !== $tab ) { continue; }
		$value = isset($raw[$key]) ? $raw[$key] : null; // Input was unslashed once in wsnm277_v2_collect_post().
		switch ($spec[1]) {
			case 'bool': $out[$key] = empty($value) ? '0' : '1'; break;
			case 'text': $out[$key] = sanitize_text_field(is_scalar($value) ? $value : ''); break;
			case 'textarea': $out[$key] = sanitize_textarea_field(is_scalar($value) ? $value : ''); break;
			case 'absint': $out[$key] = absint($value); break;
			case 'int': $out[$key] = min($spec[4],max($spec[3], intval($value === null ? $spec[2] : $value))); break;
			case 'color': $out[$key] = ($value === '' && $spec[2] === '') ? '' : (sanitize_hex_color((string)$value) ?: $spec[2]); break;
			case 'select': $out[$key] = in_array((string)$value,$spec[3],true) ? $value : $spec[2]; break;
			case 'ids': $out[$key] = array_values(array_unique(array_filter(array_map('absint',is_array($value) ? $value : array())))); break;
			case 'keys': $out[$key] = array_values(array_unique(array_filter(array_map('sanitize_key',is_array($value) ? $value : array())))); break;
		}
	}
	return $out;
}
function wsnm277_v2_options() {
	$stored = get_option('wsnm277_widget_v2',array());
	return array_merge(wsnm277_v2_defaults(),is_array($stored)?$stored:array());
}
function wsnm277_v2_legacy_defaults() {
	return array(
		'wsnm277_widget_enabled'=>'0', 'wsnm277_widget_prefix'=>get_option('wsnm277_default_prefix','1'),
		'wsnm277_widget_phone'=>'', 'wsnm277_widget_message'=>'',
		'wsnm277_widget_label'=>'Chat on WhatsApp', 'wsnm277_widget_position'=>'right',
		'wsnm277_widget_display_mode'=>'icon_text','wsnm277_widget_color'=>'#25D366',
		'wsnm277_widget_show_mobile'=>'1','wsnm277_widget_show_desktop'=>'1',
	);
}
function wsnm277_v2_legacy_values() {
	$out = array();
	foreach (wsnm277_v2_legacy_defaults() as $k=>$v) { $out[$k] = get_option($k,$v); }
	return $out;
}
function wsnm277_v2_sanitize_legacy($input,$tab) {
	$input = is_array($input)?$input:array(); $out=array();
	$allowed = array(
		'general'=>array('enabled','prefix','phone','message','label'),
		'appearance'=>array('color','display_mode'),
		'visibility'=>array('position','show_mobile','show_desktop'),
	);
	foreach (($allowed[$tab] ?? array()) as $suffix) {
		$key='wsnm277_widget_'.$suffix;
		$val=isset($input[$key])?$input[$key]:''; // Input was unslashed once in wsnm277_v2_collect_post().
		switch ($suffix) {
			case 'enabled': case 'show_mobile': case 'show_desktop': $val=empty($val)?'0':'1'; break;
			case 'prefix': case 'phone': $val=preg_replace('/\D+/','',sanitize_text_field((string)$val)); break;
			case 'message': $val=sanitize_textarea_field((string)$val); break;
			case 'label': $val=sanitize_text_field((string)$val); break;
			case 'color': $val=sanitize_hex_color((string)$val)?:'#25D366'; break;
			case 'position': $val=in_array($val,array('left','right'),true)?$val:'right'; break;
			case 'display_mode': $val=in_array($val,array('icon_text','icon_only'),true)?$val:'icon_text'; break;
		}
		$out[$key]=$val;
	}
	return $out;
}
function wsnm277_v2_config($preview = false) {
	return array_merge(wsnm277_v2_options(),wsnm277_v2_legacy_values(),$preview && is_array($preview) ? $preview : array());
}
function wsnm277_v2_preview_data() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview access requires login, capability, a valid token and matching user ID.
	if ( empty($_GET['wsnm277_preview']) || !is_user_logged_in() || !current_user_can('manage_options') ) { return false; }
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview token is validated and compared to an admin-scoped transient.
	$token = sanitize_text_field(wp_unslash($_GET['wsnm277_preview']));
	if ( !preg_match('/^[a-zA-Z0-9]{24,64}$/',$token) ) { return false; }
	$data=get_transient('wsnm277_preview_'.hash('sha256',$token));
	return is_array($data) && (int)($data['user']??0) === get_current_user_id() ? ($data['config']??false) : false;
}

/** Preserve the existing multi-operator setup when upgrading from earlier 2.0.0 test builds. */
function wsnm277_v2_migrate_contact_setup() {
	$stored = get_option('wsnm277_widget_v2', array());
	if ( ! is_array($stored) || array_key_exists('contact_setup', $stored) ) { return; }
	$stored['contact_setup'] = function_exists('wsnm277_get_operators') && count(wsnm277_get_operators()) > 0 ? 'team' : 'single';
	update_option('wsnm277_widget_v2', $stored, false);
}
add_action('init', 'wsnm277_v2_migrate_contact_setup', 14);
