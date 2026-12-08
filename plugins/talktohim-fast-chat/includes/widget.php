<?php
/** Floating contact widget 2.0; retains the public 1.1.0 function names. */
if(!defined('ABSPATH')){exit;}
function wsnm277_is_widget_enabled(){return (string)get_option('wsnm277_widget_enabled','0')==='1';}
function wsnm277_get_widget_color(){return sanitize_hex_color((string)get_option('wsnm277_widget_color','#25D366'))?:'#25D366';}
function wsnm277_get_widget_hover_color($hex){
	$hex=sanitize_hex_color($hex);if(!$hex)return '#20B858';
	$hex=ltrim($hex,'#');return sprintf('#%02x%02x%02x',max(0,hexdec(substr($hex,0,2))-22),max(0,hexdec(substr($hex,2,2))-22),max(0,hexdec(substr($hex,4,2))-22));
}
function wsnm277_v2_is_visible($c){
	$desktop=$c['wsnm277_widget_show_desktop']==='1';$mobile=$c['wsnm277_widget_show_mobile']==='1';
	if(!$desktop&&!$mobile)return false;
	if(!empty($c['hide_checkout'])&&$c['hide_checkout']==='1'&&function_exists('is_checkout')&&is_checkout())return false;
	if(!empty($c['hide_cart'])&&$c['hide_cart']==='1'&&function_exists('is_cart')&&is_cart())return false;
	$id=is_singular()?get_queried_object_id():0;$type=is_singular()?get_post_type($id):'';
	$included=($id&&in_array($id,(array)$c['included_pages'],true))||($type&&in_array($type,(array)$c['included_types'],true));
	$excluded=($id&&in_array($id,(array)$c['excluded_pages'],true))||($type&&in_array($type,(array)$c['excluded_types'],true));
	if($excluded)return false;
	if($c['display_rule']==='only'&&!$included)return false;
	return true;
}
function wsnm277_v2_current_config(){
	$preview=wsnm277_v2_preview_data();return wsnm277_v2_config($preview?:false);
}
function wsnm277_v2_should_output($c){
	return (wsnm277_is_widget_enabled() || wsnm277_v2_preview_data()) && wsnm277_v2_is_visible($c);
}
function wsnm277_enqueue_widget_assets(){
	if(is_admin())return;
	$c=wsnm277_v2_current_config();if(!wsnm277_v2_should_output($c))return;
	wp_enqueue_style('wsnm277-frontend',WSNM277_PLUGIN_URL.'assets/css/frontend.css',array(),WSNM277_VERSION);
	wp_enqueue_style('wsnm277-widget-v2',WSNM277_PLUGIN_URL.'assets/css/widget-v2.css',array('wsnm277-frontend'),WSNM277_VERSION.'-'.filemtime(WSNM277_PLUGIN_DIR.'assets/css/widget-v2.css'));
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview token checked against the authorized user's transient.
	$preview_token=(isset($_GET['wsnm277_preview']) && wsnm277_v2_preview_data())?sanitize_text_field(wp_unslash($_GET['wsnm277_preview'])):'';
	$css_args=array('action'=>'wsnm277_widget_styles_v2','rev'=>substr(md5(wp_json_encode($c)),0,12),'build'=>filemtime(__FILE__));
	if($preview_token)$css_args['wsnm277_preview']=$preview_token;
	wp_enqueue_style('wsnm277-widget-theme',add_query_arg($css_args,admin_url('admin-ajax.php')),array('wsnm277-widget-v2'),WSNM277_VERSION);
	wp_enqueue_script('wsnm277-widget-v2',WSNM277_PLUGIN_URL.'assets/js/widget-v2.js',array(),WSNM277_VERSION.'-'.filemtime(WSNM277_PLUGIN_DIR.'assets/js/widget-v2.js'),true);
}
add_action('wp_enqueue_scripts','wsnm277_enqueue_widget_assets');
function wsnm277_v2_css_output(){
	$c=wsnm277_v2_current_config();
	$hex=function($k,$fallback) use($c){return sanitize_hex_color((string)($c[$k]??''))?:$fallback;};
	$primary=$hex('wsnm277_widget_color','#25D366');
	$hover=wsnm277_get_widget_hover_color($primary);
	$vars=array('button'=>$primary,'button-hover'=>$hover,'button-text'=>$hex('button_text_color','#FFFFFF'),'header'=>$hex('header_color',$primary),'header-text'=>$hex('header_text_color','#FFFFFF'),'popup-bg'=>$hex('popup_bg','#FFFFFF'),'popup-text'=>$hex('popup_text','#1E293B'),'available'=>$hex('available_color','#16A34A'),'outside'=>$hex('outside_color','#64748B'),'card-bg'=>$hex('card_bg','#FFFFFF'),'card-border'=>$hex('card_border','#E2E8F0'));
	$ints=array('font-size'=>array('button_font_size',15),'popup-width'=>array('popup_width',380),'popup-radius'=>array('popup_radius',16),'desktop-bottom'=>array('desktop_bottom',24),'desktop-side'=>array('desktop_side',24),'mobile-bottom'=>array('mobile_bottom',20),'mobile-side'=>array('mobile_side',16),'duration'=>array('animation_duration',200));
	$css='.wsnm277-chat-root{';foreach($vars as $k=>$v)$css.='--wsnm277-'.$k.':'.$v.';';foreach($ints as $k=>$spec)$css.='--wsnm277-'.$k.':'.absint($c[$spec[0]]??$spec[1]).($k==='duration'?'ms':'px').';';	// RGB glow follows the button's selected color without adding inline CSS.
	$rgb = array(hexdec(substr($primary,1,2)),hexdec(substr($primary,3,2)),hexdec(substr($primary,5,2)));
	$css.='--wsnm277-pulse-glow:rgba('.implode(',',$rgb).',.48);';
	$css.='--wsnm277-layer:'.max(10,min(999999,absint($c['z_index']??9999))).';}';
	$breakpoint=max(480,min(1100,absint($c['breakpoint']??768)));
	// Resolve mobile-only presentation without modifying the desktop classes or saved values.
	$desktop_shape = in_array($c['shape'],array('pill','rectangle','circle'),true) ? $c['shape'] : 'pill';
	$mobile_shape = in_array($c['mobile_shape'],array('pill','rectangle','circle'),true) ? $c['mobile_shape'] : $desktop_shape;
	$desktop_size = in_array($c['button_size'],array('small','medium','large'),true) ? $c['button_size'] : 'medium';
	$mobile_size = in_array($c['mobile_button_size'],array('small','medium','large'),true) ? $c['mobile_button_size'] : $desktop_size;
	$mobile_external = ($c['mobile_external_label'] === 'show') ? true : (($c['mobile_external_label'] === 'hide') ? false : $c['external_label_enabled'] === '1');
	// Theme CSS is served as an external enqueued stylesheet (not embedded in page HTML).
	$mobile_padding = array('small'=>'10px 14px','medium'=>'14px 20px','large'=>'17px 24px');
	$circle_size = array('small'=>48,'medium'=>56,'large'=>64);
	$circle_icon_size = array('small'=>29,'medium'=>35,'large'=>40);
	$css .= '@media(max-width:'.$breakpoint.'px){';
	$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout.wsnm277-chat-mobile--'.$mobile_shape.' .wsnm277-chat-trigger{width:'.($mobile_shape==='circle'?$circle_size[$mobile_size].'px':'auto').'!important;height:'.($mobile_shape==='circle'?$circle_size[$mobile_size].'px':'auto').'!important;min-width:'.($mobile_shape==='circle'?$circle_size[$mobile_size].'px':'0').'!important;min-height:'.($mobile_shape==='circle'?$circle_size[$mobile_size].'px':'0').'!important;padding:'.($mobile_shape==='circle'?'0':$mobile_padding[$mobile_size]).'!important;border-radius:'.($mobile_shape==='circle'?'50%':($mobile_shape==='rectangle'?'10px':'9999px')).'!important}';
	// Reset desktop icon/pulse rules at the configured mobile breakpoint, then
	// apply the actual mobile shape and size. This also handles opposite shapes.
	$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout{--wsnm277-pulse-inset:0px;--wsnm277-pulse-border:1px solid rgba(255,255,255,.75);--wsnm277-pulse-background:var(--wsnm277-button,#25D366);--wsnm277-pulse-animation:wsnm277-soft-glow-pulse 2.8s ease-in-out infinite}';
	if($mobile_shape==='circle')$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout.wsnm277-chat-mobile--circle{--wsnm277-pulse-inset:-4px;--wsnm277-pulse-border:2px solid rgba(255,255,255,.98);--wsnm277-pulse-background:transparent;--wsnm277-pulse-animation:wsnm277-contrast-pulse 2.8s ease-out infinite}';
	$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout.wsnm277-chat-mobile--'.$mobile_shape.' .wsnm277-chat-trigger .wsnm277-chat-handset svg{width:'.($mobile_shape==='circle'?$circle_icon_size[$mobile_size]:22).'px!important;height:'.($mobile_shape==='circle'?$circle_icon_size[$mobile_size]:22).'px!important;min-width:'.($mobile_shape==='circle'?$circle_icon_size[$mobile_size]:22).'px!important;min-height:'.($mobile_shape==='circle'?$circle_icon_size[$mobile_size]:22).'px!important}';
	$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout .wsnm277-chat-button-label{display:'.($mobile_shape==='circle'?'none':'inline').'!important}';
	$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout .wsnm277-chat-external-label{display:'.($mobile_shape==='circle'&&$mobile_external?'block':'none').'!important}';
	$css .= '#wsnm277-chat-root.wsnm277-chat--mobile-layout.wsnm277-chat--open .wsnm277-chat-external-label{display:none!important}';
	$css .= '}';

	// Anchor mobile popups ABOVE their trigger, exactly as on desktop. A viewport-height
	// limit keeps long operator lists scrollable without covering the trigger.
	$css.='@media(max-width:'.$breakpoint.'px){.wsnm277-chat-root.wsnm277-v2-hide-mobile{display:none!important}.wsnm277-chat-root{--wsnm277-bottom:var(--wsnm277-mobile-bottom);--wsnm277-side:var(--wsnm277-mobile-side)}#wsnm277-chat-root .wsnm277-chat-dialog{position:absolute!important;bottom:calc(100% + 14px)!important;right:0!important;left:auto!important;max-height:max(0px,min(calc(100dvh - var(--wsnm277-bottom) - 112px),750px))!important;width:min(var(--wsnm277-popup-width,380px),calc(100vw - var(--wsnm277-side) - 12px))!important;max-width:none!important;border-radius:20px!important}#wsnm277-chat-root.wsnm277-chat--left .wsnm277-chat-dialog{right:auto!important;left:0!important}.wsnm277-chat-backdrop{background:rgba(15,23,42,.28)!important}}';
	$css.='@media(min-width:'.($breakpoint+1).'px){.wsnm277-chat-root.wsnm277-v2-hide-desktop{display:none!important}}';
	if(!empty($c['safe_area'])&&$c['safe_area']==='1')$css.='@media(max-width:'.$breakpoint.'px){.wsnm277-chat-root{--wsnm277-bottom:calc(var(--wsnm277-mobile-bottom) + env(safe-area-inset-bottom,0px))}}';
	header('Content-Type: text/css; charset=UTF-8');header('X-Content-Type-Options: nosniff');
	if(wsnm277_v2_preview_data()){header('Cache-Control: private, no-store');}else{header('Cache-Control: public, max-age=300');}
	echo $css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each declaration is sanitized to a CSS-safe hex color or integer.
	wp_die();
}
add_action('wp_ajax_wsnm277_widget_styles_v2','wsnm277_v2_css_output');
add_action('wp_ajax_nopriv_wsnm277_widget_styles_v2','wsnm277_v2_css_output');
function wsnm277_v2_message($text,$c,$op=array()){
	$text=(string)$text;
	if($c['dynamic_placeholders']==='1'){
		$text=str_replace(array('{site_name}','{page_title}','{page_url}','{operator_name}','{operator_role}'),array(get_bloginfo('name'),wp_get_document_title(),is_singular()?get_permalink():home_url('/'),$op['name']??'',$op['role']??''),$text);
	}
	return $text;
}
function wsnm277_v2_url($phone,$message,$c,$op=array()){
	$phone=preg_replace('/\D+/','',(string)$phone);if(!$phone)return '';
	$msg=wsnm277_v2_message($message,$c,$op);
	return 'https://wa.me/'.$phone.($msg!==''?'?text='.rawurlencode($msg):'');
}
function wsnm277_v2_person_url($op,$c){
	$general=(string)$c['wsnm277_widget_message'];$personal=(string)$op['message'];
	$msg=($c['message_priority']==='general')?($general!==''?$general:$personal):($personal!==''?$personal:$general);
	return wsnm277_v2_url($op['phone'],$msg,$c,$op);
}
/** Lucide Message Circle More icon (ISC). Legacy function name retained for compatibility. */
function wsnm277_v2_handset(){
	return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M8 12h.01"/><path d="M12 12h.01"/><path d="M16 12h.01"/></svg>';
}
/** Construct the optional primary contact without treating it as a timed/online operator. */
function wsnm277_v2_primary_contact( $c ) {
	$local = preg_replace('/\D+/', '', (string) $c['wsnm277_widget_phone']);
	if ( $local === '' ) { return null; }
	$phone = preg_replace('/\D+/', '', (string) $c['wsnm277_widget_prefix']) . $local;
	$name = trim((string) ($c['primary_name'] ?? ''));
	if ( $name === '' ) { $name = get_bloginfo('name') ?: __('WhatsApp Contact', 'talktohim-fast-chat'); }
	return array(
		'id' => 0, 'name' => $name, 'role' => (string) ($c['primary_role'] ?? ''),
		'phone' => $phone, 'message' => (string) $c['wsnm277_widget_message'],
		'description' => '', 'photo' => 0, 'available' => true, 'general_contact' => true,
	);
}
/** Isolate routing logic for predictable single/team behavior and regression testing. */
function wsnm277_v2_contact_routing( $c, $operators ) {
	$primary = wsnm277_v2_primary_contact($c);
	$is_team = ($c['contact_setup'] ?? 'single') === 'team';
	$ops = $is_team ? $operators : array();
	$contacts = $ops;
	if ( $primary && (!$is_team || $c['include_primary'] === '1') ) { $contacts[] = $primary; }
	// A team with no operator may still fall back to the explicit primary contact.
	if ( $is_team && !$contacts && $primary && $c['primary_fallback'] === '1' ) { $contacts[] = $primary; }
	$count = count($contacts);
	$default = null;
	foreach ( $ops as $op ) {
		if ( !empty($c['default_operator']) && (int)$c['default_operator'] === (int)$op['id'] ) { $default = $op; break; }
	}
	if ( !$default && $ops ) { $default = $ops[0]; }
	if ( !$default && $contacts ) { $default = $contacts[0]; }
	$mode = $c['mode'];
	$popup = $mode === 'popup' || ($mode === 'smart' && $count > 1);
	$visible = array();
	$contactable = 0;
	foreach ( $contacts as $op ) {
		$is_primary = !empty($op['general_contact']);
		$op['available'] = $is_primary ? true : wsnm277_is_operator_available($op);
		if ( $op['available'] || $c['outside_hours'] === 'show' ) {
			$visible[] = $op;
			if ( $op['available'] || $c['allow_outside_contact'] === '1' ) { $contactable++; }
		}
	}
	if ($is_team && $primary && $c['primary_fallback'] === '1' && $contactable === 0 && !array_filter($visible, function($op){return !empty($op['general_contact']);})) {
		$visible[] = $primary;
		$contactable++;
		// Smart mode routes to the reachable fallback, not the unavailable team member.
		if ($mode === 'smart') { $default = $primary; }
	}
	if ($mode === 'smart' && $count === 1 && $contactable === 0) { $popup = true; }
	// The fallback is an additional popup contact if no team member can be reached.
	if ($mode === 'smart' && $count === 1 && $contactable > 0 && count($visible) > 1) { $popup = true; }
	$main_url = $primary ? wsnm277_v2_person_url($primary, $c) : '';
	$direct_url = $default ? wsnm277_v2_person_url($default, $c) : '';
	return array('popup'=>$popup, 'visible'=>$visible, 'count'=>$count, 'default'=>$default,
		'main_url'=>$main_url, 'direct_url'=>$direct_url);
}
function wsnm277_render_floating_widget(){
	$c=wsnm277_v2_current_config();if(!wsnm277_v2_should_output($c))return;
	$routing=wsnm277_v2_contact_routing($c,wsnm277_get_operators($c));
	$popup=$routing['popup'];$visible=$routing['visible'];$main_url=$routing['main_url'];$direct_url=$routing['direct_url'];
	if (!$routing['count'] && !$visible) { return; }
	if (!$popup && !$direct_url) { return; }
	if ($popup && !$visible && $c['no_agents_action']==='hide_widget') { return; }

	$position=in_array($c['wsnm277_widget_position'],array('left','right'),true)?$c['wsnm277_widget_position']:'right';
	$label=sanitize_text_field($c['wsnm277_widget_label']);$shape=in_array($c['shape'],array('pill','rectangle','circle'),true)?$c['shape']:'pill';
	$mobile_shape = in_array($c['mobile_shape'], array('pill','rectangle','circle'), true) ? $c['mobile_shape'] : $shape;
	$classes=array('wsnm277-chat-root','wsnm277-chat--mobile-layout','wsnm277-chat-mobile--'.$mobile_shape,'wsnm277-chat--'.$position,'wsnm277-chat--'.$shape,'wsnm277-chat-size--'.$c['button_size']);
	if($c['wsnm277_widget_show_mobile']!=='1')$classes[]='wsnm277-v2-hide-mobile';if($c['wsnm277_widget_show_desktop']!=='1')$classes[]='wsnm277-v2-hide-desktop';
	foreach(array('button_shadow'=>'no-shadow','popup_shadow'=>'no-popup-shadow','card_hover'=>'no-card-hover','animations'=>'no-animation','pulse'=>'no-pulse') as $k=>$classname){if($c[$k]!=='1')$classes[]='wsnm277-chat--'.$classname;}
	if($c['pulse']==='1')$classes[]='wsnm277-chat--pulse';
	if($c['card_style']==='flat')$classes[]='wsnm277-chat--flat';
	if($c['button_hover']==='none')$classes[]='wsnm277-chat--no-lift';
	if($c['widget_entrance']==='fade')$classes[]='wsnm277-chat--fade';
	if($c['popup_entrance']==='fade')$classes[]='wsnm277-chat--pop-fade';
	if($c['popup_entrance']==='none')$classes[]='wsnm277-chat--pop-none';
	$target=$c['new_tab']==='1'?'_blank':'_self';
	?>
	<div id="wsnm277-chat-root" class="<?php echo esc_attr(implode(' ',$classes));?>" data-popup="<?php echo $popup?'1':'0';?>" data-auto-open="<?php echo esc_attr($c['auto_open']);?>" data-auto-delay="<?php echo esc_attr($c['auto_delay']);?>" data-open-scroll="<?php echo esc_attr($c['open_on_scroll']);?>" data-once="<?php echo esc_attr($c['once_per_session']);?>" data-close-outside="<?php echo esc_attr($c['close_outside']);?>" data-z-index="<?php echo esc_attr($c['z_index']);?>">
	<?php if($popup):?><button type="button" class="wsnm277-chat-trigger" aria-label="<?php echo esc_attr($label);?>" aria-expanded="false" aria-controls="wsnm277-chat-popup"><?php else:?><a class="wsnm277-chat-trigger" href="<?php echo esc_url($direct_url);?>" target="<?php echo esc_attr($target);?>" <?php echo $target==='_blank'?'rel="noopener noreferrer"':'';?> aria-label="<?php echo esc_attr($label);?>"><?php endif;?>
	<span class="wsnm277-chat-handset"><?php echo wsnm277_v2_handset(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG. ?></span>
	<?php if($c['show_label']==='1'):?><span class="wsnm277-chat-button-label"><?php echo esc_html($label);?></span><?php endif;?>
		<?php if(($c['external_label_enabled']==='1' || $c['mobile_external_label']==='show') && trim($c['external_label_text'])!==''):?><span class="wsnm277-chat-external-label" aria-hidden="true"><?php echo esc_html($c['external_label_text']);?></span><?php endif;?>
	<?php echo $popup?'</button>':'</a>';?>
	<?php if($popup):?>
	<div class="wsnm277-chat-backdrop" hidden></div>
	<section class="wsnm277-chat-dialog" id="wsnm277-chat-popup" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr($c['popup_title']);?>" tabindex="-1" hidden>
	<div class="wsnm277-chat-header"><div class="wsnm277-chat-header-title"><?php if($c['header_icon']==='1'):?><span class="wsnm277-chat-head-icon"><?php echo wsnm277_v2_handset(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG. ?></span><?php endif;?><div><h2><?php echo esc_html($c['popup_title']);?></h2><p><?php echo esc_html($c['popup_subtitle']);?></p></div></div><button type="button" class="wsnm277-chat-close" aria-label="<?php esc_attr_e('Close chat window','talktohim-fast-chat');?>">×</button></div>
	<div class="wsnm277-chat-content">
	<?php if($visible):?>
	<div class="wsnm277-chat-operators"><?php foreach($visible as $op):$available=$op['available'];$can_contact=$available||$c['allow_outside_contact']==='1';$link=wsnm277_v2_person_url($op,$c);?>
	<?php if($can_contact):?><a class="wsnm277-chat-operator" href="<?php echo esc_url($link);?>" target="<?php echo esc_attr($target);?>" <?php echo $target==='_blank'?'rel="noopener noreferrer"':'';?> aria-label="<?php echo esc_attr($op['name']);?>"><?php else:?><div class="wsnm277-chat-operator wsnm277-chat-operator--disabled" aria-disabled="true"><?php endif;?>
	<?php if($c['operator_photos']==='1'):?><span class="wsnm277-chat-avatar"><?php if($op['photo']):echo wp_get_attachment_image($op['photo'],'thumbnail',false,array('loading'=>'lazy','alt'=>''));else:echo esc_html(function_exists('mb_substr')?mb_substr($op['name'],0,1):substr($op['name'],0,1));endif;?></span><?php endif;?>
	<span class="wsnm277-chat-operator-copy"><strong><?php echo esc_html($op['name']);?></strong><?php if($c['operator_roles']==='1'&&$op['role']!==''):?><small><?php echo esc_html($op['role']);?></small><?php endif;?><?php if($c['operator_status']==='1' && empty($op['general_contact'])):?><span class="wsnm277-chat-status <?php echo $available?'wsnm277-chat-status--available':'wsnm277-chat-status--outside';?>"><?php echo esc_html($available ? ($c['available_label'] ?: __('Available now','talktohim-fast-chat')) : ($c['outside_hours_label'] ?: __('Outside working hours','talktohim-fast-chat')));?></span><?php endif;?><?php if($c['operator_description']==='1'&&$op['description']!==''):?><small><?php echo esc_html($op['description']);?></small><?php endif;?></span>
	<?php if($can_contact):?><span class="wsnm277-chat-operator-arrow" aria-hidden="true"><img src="<?php echo esc_url(WSNM277_PLUGIN_URL . 'assets/icons/whatsapp.svg');?>" width="20" height="20" alt="" loading="lazy" decoding="async" /></span><?php endif;?>
	<?php echo $can_contact?'</a>':'</div>';?>
	<?php endforeach;?></div>
	<?php else:?><div class="wsnm277-chat-unavailable"><strong><?php echo esc_html($c['unavailable_title']);?></strong><p><?php echo esc_html($c['unavailable_message']);?></p><?php if($c['fallback_contact']==='1'&&$main_url):?><a class="wsnm277-chat-fallback" href="<?php echo esc_url($main_url);?>" target="<?php echo esc_attr($target);?>" <?php echo $target==='_blank'?'rel="noopener noreferrer"':'';?>><?php echo esc_html($c['fallback_label']);?></a><?php endif;?></div><?php endif;?>
	<?php if($c['show_footer']==='1'&&$c['footer_note']!==''):?><p class="wsnm277-chat-footer-note"><?php echo esc_html($c['footer_note']);?></p><?php endif;?>
	<?php if($c['external_notice']==='1'&&$c['external_notice_text']!==''):?><p class="wsnm277-chat-external-notice"><?php echo esc_html($c['external_notice_text']);?></p><?php endif;?>
	</div></section><?php endif;?></div>
	<?php
}
add_action('wp_footer','wsnm277_render_floating_widget');
