<?php
/*
Plugin Name: HiBuilder
Plugin URI: https://hiclassic.site/plugins/hibuilder/
Description: A visual drag-and-drop WordPress page builder with responsive editing, customizable widgets, and header and footer templates.
Version: 2.0.56
Requires at least: 6.2
Requires PHP: 7.4
Text Domain: hibuilder
Author: Hi Classic
Author URI: https://hiclassic.site/
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/
if(!defined('ABSPATH')) exit;

define('HIBUILDER_VERSION', '2.0.56');
define('HIBUILDER_LAYOUT_META_KEY', '_hibuilder_layout');
define('HIBUILDER_GENERATED_CSS_META_KEY', '_hibuilder_generated_css');
define('HIBUILDER_GENERATED_CSS_VERSION', '4');
define('HIBUILDER_PAGE_SETTINGS_META_KEY', '_hibuilder_page_settings');
define('HIBUILDER_LAYOUT_BACKUP_META_KEY', '_hibuilder_layout_backup');
define('HIBUILDER_SETTINGS_BACKUP_META_KEY', '_hibuilder_page_settings_backup');
define('HIBUILDER_ORIGINAL_CONTENT_META_KEY', '_hibuilder_original_post_content');
define('HIBUILDER_TEMPLATE_TYPE_META_KEY', '_hibuilder_template_type');
define('HIBUILDER_TEMPLATE_CONDITION_META_KEY', '_hibuilder_template_condition');
define('HIBUILDER_TEMPLATE_TARGETS_META_KEY', '_hibuilder_template_targets');
define('HIBUILDER_TEMPLATE_ACTIVE_META_KEY', '_hibuilder_template_active');
define('HIBUILDER_SCHEMA_VERSION', '1');
define('HIBUILDER_CANVAS_FULL_TEMPLATE', 'hibuilder-hicanvas-full.php');
define('HIBUILDER_CANVAS_SIDEBAR_TEMPLATE', 'hibuilder-hicanvas-sidebar.php');
define('HIBUILDER_BLOCK_CANVAS_FULL_TEMPLATE', 'hibuilder//hicanvas-full-width');
define('HIBUILDER_BLOCK_CANVAS_SIDEBAR_TEMPLATE', 'hibuilder//hicanvas-with-sidebar');

/** Identify pages that contain a saved HiBuilder layout in WordPress list tables. */
function hibuilder_add_page_builder_post_state($post_states, $post){
 if(!is_admin() || !($post instanceof WP_Post) || $post->post_type !== 'page') return $post_states;
 if(trim((string) get_post_meta($post->ID, HIBUILDER_LAYOUT_META_KEY, true)) === '') return $post_states;
 $post_states['hibuilder'] = __('HiBuilder', 'hibuilder');
 return $post_states;
}
add_filter('display_post_states', 'hibuilder_add_page_builder_post_state', 10, 2);

/** Display a safety reminder beneath HiBuilder's available update message. */
function hibuilder_plugin_update_backup_notice($plugin_data = [], $response = null){
 unset($plugin_data, $response);
 echo '<br><span class="hibuilder-plugin-update-backup-notice"><strong>'.esc_html__('Recommended:', 'hibuilder').'</strong> '.esc_html__('Back up your website files and database before updating HiBuilder.', 'hibuilder').'</span>';
}
add_action('in_plugin_update_message-'.plugin_basename(__FILE__), 'hibuilder_plugin_update_backup_notice', 10, 2);

/** Canonical responsive configuration shared by the editor and public CSS. */
function hibuilder_responsive_breakpoints(){
 $breakpoints = [
   'desktop' => ['label' => __('Desktop', 'hibuilder'), 'max' => null, 'preview' => 1440],
   'laptop' => ['label' => __('Laptop', 'hibuilder'), 'max' => 1200, 'preview' => 1100],
   'tablet' => ['label' => __('Tablet', 'hibuilder'), 'max' => 1024, 'preview' => 768],
   'mobile' => ['label' => __('Mobile', 'hibuilder'), 'max' => 767, 'preview' => 375],
 ];
 return apply_filters('hibuilder_responsive_breakpoints', $breakpoints);
}

function hibuilder_responsive_devices(){
 return array_keys(hibuilder_responsive_breakpoints());
}

function hibuilder_responsive_media_query($device){
 $breakpoints = hibuilder_responsive_breakpoints();
 if(empty($breakpoints[$device]['max'])) return '';
 return '(max-width:'.absint($breakpoints[$device]['max']).'px)';
}

/** Runtime CSS derived from the canonical registry (editor widths + visibility). */
function hibuilder_responsive_foundation_css(){
 $breakpoints = hibuilder_responsive_breakpoints();
 $devices = array_keys($breakpoints);
 $css = '';
 foreach($breakpoints as $device => $config){
   if($device === 'desktop'){
     // Page layout (boxed, full, or custom) owns the desktop canvas width.
     $css .= 'body.hibuilder-editing.hb-preview-desktop #hb-canvas{margin-left:auto;margin-right:auto}';
     continue;
   }
   $preview = max(320, absint($config['preview'] ?? 1440));
   $css .= 'body.hibuilder-editing.hb-preview-'.$device.' #hb-canvas{width:'.$preview.'px;max-width:calc(100% - 40px);margin-left:auto;margin-right:auto}';
 }
 foreach($devices as $index => $device){
   $max = isset($breakpoints[$device]['max']) ? absint($breakpoints[$device]['max']) : 0;
   $next = $devices[$index + 1] ?? '';
   $min = $next && isset($breakpoints[$next]['max']) ? absint($breakpoints[$next]['max']) + 1 : 0;
   $query = [];
   if($min) $query[] = '(min-width:'.$min.'px)';
   if($max) $query[] = '(max-width:'.$max.'px)';
   if(!$query) continue;
   $css .= '@media '.implode(' and ', $query).'{body:not(.hibuilder-editing) [data-hb-visible-'.$device.'="0"]{display:none!important}}';
 }
 $page_properties = ['align','color','background','active-color','active-background','size','padding','radius','gap'];
 foreach($breakpoints as $device => $config){
   $max = isset($config['max']) ? absint($config['max']) : 0;
   $rules = '';
   $loop_columns_variable = $device === 'desktop' ? '--hb-loop-columns' : '--hb-loop-'.$device.'-columns';
   $rules .= 'body:not(.hibuilder-editing) .hb-category-loop{grid-template-columns:repeat(var('.$loop_columns_variable.',1),minmax(0,1fr))}';
   $rules .= 'body:not(.hibuilder-editing) .hb-item[data-hb-column-count-desktop]>.hb-columns{--hb-columns-per-row:var(--hb-column-count-'.$device.',1)}';
   $rules .= 'body:not(.hibuilder-editing) .hb-category-loop>.hb-category-loop-card>.hb-category-loop-link,body:not(.hibuilder-editing) .hb-category-loop[data-hb-equal-height="1"]>.hb-category-loop-card>.hb-category-loop-link{align-self:var(--hb-loop-link-align-'.$device.',flex-start)}';
   $pagination = [];
   foreach($page_properties as $property) $pagination[] = '--hb-loop-page-'.$property.':var(--hb-loop-page-'.$property.'-'.$device.')';
   $rules .= 'body:not(.hibuilder-editing) .hb-category-loop>.hb-category-loop-pagination{'.implode(';', $pagination).'}';
   if($device === 'tablet'){
     $rules .= 'body:not(.hibuilder-editing) .hb-gallery-grid .hb-gallery-items{grid-template-columns:repeat(min(3,var(--hb-gallery-columns,3)),minmax(0,1fr))}body:not(.hibuilder-editing) .hb-gallery-masonry .hb-gallery-items{column-count:min(3,var(--hb-gallery-columns,3))}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-thumbnails{grid-auto-columns:calc((100% - (var(--hb-gallery-gap,12px) * 2))/3)}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-main{height:min(var(--hb-gallery-height,520px),60vw)}';
   } elseif($device === 'mobile'){
     $rules .= 'body:not(.hibuilder-editing) .hb-gallery-grid .hb-gallery-items{grid-template-columns:repeat(min(2,var(--hb-gallery-columns,3)),minmax(0,1fr))}body:not(.hibuilder-editing) .hb-gallery-masonry .hb-gallery-items{column-count:min(2,var(--hb-gallery-columns,3))}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-main{height:min(var(--hb-gallery-height,520px),65vw)}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-thumbnails{grid-auto-columns:calc((100% - var(--hb-gallery-gap,12px))/2)}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-nav{width:min(calc(var(--hb-gallery-arrow-size,22px) + 16px),38px);height:min(calc(var(--hb-gallery-arrow-size,22px) + 16px),38px)}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-prev{left:8px}body:not(.hibuilder-editing) .hb-gallery-slider .hb-gallery-next{right:8px}body:not(.hibuilder-editing) .hb-gallery-lightbox{padding:62px 16px 28px}body:not(.hibuilder-editing) .hb-gallery-lightbox-image{max-height:calc(100vh - 140px)}body:not(.hibuilder-editing) .hb-gallery-lightbox-close{top:12px;right:12px}body:not(.hibuilder-editing) .hb-gallery-lightbox-nav{top:auto;bottom:18px;transform:none}body:not(.hibuilder-editing) .hb-gallery-lightbox-prev{left:14px}body:not(.hibuilder-editing) .hb-gallery-lightbox-next{right:14px}body:not(.hibuilder-editing) .hb-gallery-lightbox-caption{padding:0 50px;font-size:13px}';
   }
   if($max){
     $css .= '@media(max-width:'.$max.'px){'.$rules.'}@container hb-preview (max-width:'.$max.'px){'.str_replace('body:not(.hibuilder-editing)', 'body.hibuilder-editing', $rules).'}';
   } else {
     $css .= $rules;
   }
 }
 return $css;
}

function hibuilder_performance_mode_enabled(){
 return (string) get_option('hibuilder_performance_mode', '0') === '1';
}

function hibuilder_convert_uploads_to_webp_enabled(){
 return (string) get_option('hibuilder_convert_uploads_to_webp', '0') === '1';
}

/**
 * Return the Google Places API key without ever exposing it to browser-side data.
 * A wp-config.php constant or environment variable takes precedence over the
 * encrypted database value.
 */
function hibuilder_google_places_api_key(){
 if(defined('HIBUILDER_GOOGLE_PLACES_API_KEY') && is_string(HIBUILDER_GOOGLE_PLACES_API_KEY)){
   return trim(HIBUILDER_GOOGLE_PLACES_API_KEY);
 }
 $environment_key = getenv('HIBUILDER_GOOGLE_PLACES_API_KEY');
 if(is_string($environment_key) && trim($environment_key) !== '') return trim($environment_key);

 $stored = (string) get_option('hibuilder_google_places_api_key', '');
 if($stored === '') return '';
 if(strpos($stored, 'hibuilder:v1:') !== 0){
   // Transparently migrate installations that stored the key in plain text.
   $legacy_key = trim($stored);
   if($legacy_key !== '') hibuilder_store_google_places_api_key($legacy_key);
   return $legacy_key;
 }
 if(!function_exists('openssl_decrypt')) return '';

 $parts = explode(':', $stored, 5);
 if(count($parts) !== 5) return '';
 $iv = base64_decode($parts[2], true);
 $tag = base64_decode($parts[3], true);
 $ciphertext = base64_decode($parts[4], true);
 if($iv === false || $tag === false || $ciphertext === false) return '';
 $encryption_key = hash('sha256', wp_salt('auth').'|hibuilder-google-places', true);
 $decrypted = openssl_decrypt($ciphertext, 'aes-256-gcm', $encryption_key, OPENSSL_RAW_DATA, $iv, $tag, 'hibuilder-google-places');
 return is_string($decrypted) ? trim($decrypted) : '';
}

/** Store the Google Places API key encrypted with the site's WordPress salts. */
function hibuilder_store_google_places_api_key($api_key){
 $api_key = trim((string) $api_key);
 if($api_key === '' || !function_exists('openssl_encrypt')) return false;
 try {
   $iv = random_bytes(12);
 } catch(Exception $exception){
   return false;
 }
 $tag = '';
 $encryption_key = hash('sha256', wp_salt('auth').'|hibuilder-google-places', true);
 $ciphertext = openssl_encrypt($api_key, 'aes-256-gcm', $encryption_key, OPENSSL_RAW_DATA, $iv, $tag, 'hibuilder-google-places', 16);
 if($ciphertext === false || strlen($tag) !== 16) return false;
 $encrypted = 'hibuilder:v1:'.base64_encode($iv).':'.base64_encode($tag).':'.base64_encode($ciphertext);
 return update_option('hibuilder_google_places_api_key', $encrypted, false) || get_option('hibuilder_google_places_api_key', '') === $encrypted;
}

/** Convert newly uploaded JPEG and PNG originals before WordPress creates the attachment. */
function hibuilder_convert_uploaded_image_to_webp($upload){
 if(!hibuilder_convert_uploads_to_webp_enabled() || !is_array($upload) || !empty($upload['error'])) return $upload;
 if(empty($upload['file']) || empty($upload['url']) || empty($upload['type'])) return $upload;
 if(!in_array(strtolower((string) $upload['type']), ['image/jpeg','image/png'], true)) return $upload;
 if(!function_exists('wp_get_image_editor') || !wp_image_editor_supports(['mime_type'=>'image/webp'])) return $upload;

 $source = (string) $upload['file'];
 if(!is_file($source)) return $upload;
 $destination = trailingslashit(dirname($source)).wp_unique_filename(dirname($source), pathinfo($source, PATHINFO_FILENAME).'.webp');
 $editor = wp_get_image_editor($source);
 if(is_wp_error($editor)) return $upload;
 $saved = $editor->save($destination, 'image/webp');
 if(is_wp_error($saved) || empty($saved['path']) || !is_file($saved['path'])){
   if(is_file($destination)) wp_delete_file($destination);
   return $upload;
 }

 wp_delete_file($source);
 $upload['file'] = $saved['path'];
 $upload['url'] = trailingslashit(dirname((string) $upload['url'])).wp_basename($saved['path']);
 $upload['type'] = 'image/webp';
 return $upload;
}
add_filter('wp_handle_upload', 'hibuilder_convert_uploaded_image_to_webp');

function hibuilder_woocommerce_widgets_enabled(){
 $saved = get_option('hibuilder_woocommerce_widgets_enabled', null);
 if($saved === null) return class_exists('WooCommerce');
 return (string) $saved === '1';
}

function hibuilder_form_submission_storage_enabled(){
 return (string) get_option('hibuilder_form_submission_storage_enabled', '0') === '1';
}

function hibuilder_404_redirection_settings(){
 $enabled = (string) get_option('hibuilder_404_redirect_enabled', '0') === '1';
 $all = (string) get_option('hibuilder_404_redirect_all', '0') === '1';
 $posts = (string) get_option('hibuilder_404_redirect_posts', '1') === '1';
 if($enabled && !$posts && !$all) $posts = true;
 if($all) $posts = false;
 return ['enabled' => $enabled, 'posts' => $posts, 'all' => $all];
}

/** Return whether a post type represents a public post URL rather than a page. */
function hibuilder_is_redirectable_post_type($post_type){
 $post_type = (string) $post_type;
 if($post_type === '' || in_array($post_type, ['page','attachment','hibuilder_template'], true)) return false;
 $object = get_post_type_object($post_type);
 return $object && !empty($object->public) && !empty($object->publicly_queryable);
}

/** Normalize a public URL to a site-relative path for exact history matching. */
function hibuilder_404_history_path($url = ''){
 if($url === '') $url = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
 $path = (string) wp_parse_url((string) $url, PHP_URL_PATH);
 $home_path = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
 $path = trim(rawurldecode($path), '/');
 if($home_path !== '' && ($path === $home_path || strpos($path, $home_path.'/') === 0)){
   $path = ltrim(substr($path, strlen($home_path)), '/');
 }
 return $path === '' ? '/' : '/'.$path.'/';
}

/** Remember a published post URL so it can still be identified after becoming a 404. */
function hibuilder_remember_post_404_url($post_or_id){
 $post = get_post($post_or_id);
 if(!$post || $post->post_status !== 'publish' || !hibuilder_is_redirectable_post_type($post->post_type)) return;
 $permalink = get_permalink($post);
 if(!$permalink) return;
 $path = hibuilder_404_history_path($permalink);
 $history = get_option('hibuilder_post_url_history', []);
 if(!is_array($history)) $history = [];
 $history[$path] = ['post_id'=>(int) $post->ID, 'post_type'=>(string) $post->post_type, 'recorded'=>time()];
 if(count($history) > 5000){
   uasort($history, static function($a, $b){ return (int) ($a['recorded'] ?? 0) <=> (int) ($b['recorded'] ?? 0); });
   $history = array_slice($history, -5000, null, true);
 }
 update_option('hibuilder_post_url_history', $history, false);
}

/** Capture the old published URL before WordPress changes its slug or status. */
add_action('pre_post_update', function($post_id){
 hibuilder_remember_post_404_url($post_id);
}, 5);

/** Capture URLs before permanent deletion and whenever a public post is published. */
add_action('before_delete_post', function($post_id){
 hibuilder_remember_post_404_url($post_id);
}, 5);
add_action('save_post', function($post_id, $post){
 if(wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
 hibuilder_remember_post_404_url($post);
}, 20, 2);

function hibuilder_is_known_post_404_url(){
 $history = get_option('hibuilder_post_url_history', []);
 return is_array($history) && isset($history[hibuilder_404_history_path()]);
}

/**
 * Only classify a 404 as a post URL when WordPress provides unambiguous
 * evidence. A root-level /%postname%/ URL is shared by posts and pages, so a
 * missing slug in that structure must remain a normal 404.
 */
function hibuilder_is_post_404_request(){
 if(hibuilder_is_known_post_404_url()) return true;
 if(absint(get_query_var('p')) > 0) return true;

 $structure = (string) get_option('permalink_structure', '');
 $token_position = strpos($structure, '%');
 $literal_prefix = $token_position === false ? '' : trim(substr($structure, 0, $token_position), '/');
 // With a root token structure, WordPress can label every unknown pretty URL
 // as a post query. No inferred query variable is safe; require URL history.
 if($token_position !== false && $literal_prefix === '') return false;

 if((string) get_query_var('pagename') !== '') return false;

 $post_name = (string) get_query_var('name');
 if($post_name !== ''){
   foreach(['year','monthnum','day','hour','minute','second'] as $date_query){
     if((string) get_query_var($date_query) !== '') return true;
   }

   if($token_position === false) return false;
   // WordPress reports random root-level slugs as post queries too. Only the
   // exact URL history can safely distinguish those from missing pages.
   if($literal_prefix === '') return false;

   $request_uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
   $request_path = trim((string) wp_parse_url($request_uri, PHP_URL_PATH), '/');
   $home_path = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
   if($home_path !== '' && strpos($request_path, $home_path.'/') === 0) $request_path = substr($request_path, strlen($home_path) + 1);
   return $request_path === $literal_prefix || strpos($request_path, $literal_prefix.'/') === 0;
 }

 $post_type = get_query_var('post_type');
 $post_types = is_array($post_type) ? $post_type : array_filter([(string) $post_type]);
 return (bool) array_filter($post_types, 'hibuilder_is_redirectable_post_type');
}

/** Redirect configured public 404 requests without affecting APIs or admin requests. */
add_action('template_redirect', function(){
 if(!is_404() || is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
 if(defined('REST_REQUEST') && REST_REQUEST) return;
 if(defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) return;
 if(is_feed() || is_trackback()) return;

 $settings = hibuilder_404_redirection_settings();
 if(!$settings['enabled']) return;
 if(!$settings['all']){
   if(!$settings['posts'] || !hibuilder_is_post_404_request()) return;
 }

 wp_safe_redirect(home_url('/'), 302, 'HiBuilder 404 Redirection');
 exit;
}, 99);

/** Establish an automatic first-run preference without replacing a user's choice. */
function hibuilder_initialize_woocommerce_widgets_setting(){
 if(get_option('hibuilder_woocommerce_widgets_enabled', null) !== null){
   if(get_option('hibuilder_woocommerce_widgets_preference', null) === null) update_option('hibuilder_woocommerce_widgets_preference', 'manual', false);
   return;
 }
 update_option('hibuilder_woocommerce_widgets_enabled', class_exists('WooCommerce') ? '1' : '0', false);
 update_option('hibuilder_woocommerce_widgets_preference', 'automatic', false);
}
add_action('plugins_loaded', 'hibuilder_initialize_woocommerce_widgets_setting', 20);

/** Enable the widgets when WooCommerce is installed later, unless the user chose manually. */
add_action('activated_plugin', function($plugin){
 if(plugin_basename((string) $plugin) !== 'woocommerce/woocommerce.php') return;
 if((string) get_option('hibuilder_woocommerce_widgets_preference', 'automatic') === 'manual') return;
 update_option('hibuilder_woocommerce_widgets_enabled', '1', false);
 update_option('hibuilder_woocommerce_widgets_preference', 'automatic', false);
});

function hibuilder_global_typography_defaults(){
 return [
   'enabled' => '0',
   'body_font' => '', 'body_size' => '16px', 'body_color' => '#334155',
   'link_color' => '#3959ed', 'link_hover_color' => '#172550',
   'heading_font' => '', 'heading_color' => '#172550',
   'h1_size' => '48px', 'h2_size' => '40px', 'h3_size' => '32px',
   'h4_size' => '26px', 'h5_size' => '21px', 'h6_size' => '18px',
 ];
}

function hibuilder_sanitize_global_typography($values){
 $values = is_array($values) ? $values : [];
 $defaults = hibuilder_global_typography_defaults();
 $clean = ['enabled' => !empty($values['enabled']) ? '1' : '0'];
 foreach(['body_font', 'heading_font'] as $key){
   $font = substr(sanitize_text_field($values[$key] ?? ''), 0, 100);
   $clean[$key] = preg_match('/^[a-zA-Z0-9 ._-]*$/', $font) ? $font : '';
 }
 foreach(['body_size', 'h1_size', 'h2_size', 'h3_size', 'h4_size', 'h5_size', 'h6_size'] as $key){
   $size = strtolower(trim(sanitize_text_field($values[$key] ?? $defaults[$key])));
   $clean[$key] = preg_match('/^(?:\d+(?:\.\d+)?)(?:px|rem|em)$/', $size) ? $size : $defaults[$key];
 }
 foreach(['body_color', 'link_color', 'link_hover_color', 'heading_color'] as $key){
   $clean[$key] = sanitize_hex_color($values[$key] ?? '') ?: $defaults[$key];
 }
 return array_merge($defaults, $clean);
}

function hibuilder_get_global_typography(){
 return hibuilder_sanitize_global_typography(get_option('hibuilder_global_typography', []));
}

function hibuilder_global_typography_css(){
 $type = hibuilder_get_global_typography();
 if($type['enabled'] !== '1') return '';
 $body_font = $type['body_font'] !== '' ? '"'.esc_attr($type['body_font']).'",sans-serif' : 'inherit';
 $heading_font = $type['heading_font'] !== '' ? '"'.esc_attr($type['heading_font']).'",sans-serif' : 'inherit';
 $scope = ':is(.hibuilder-layout,.hibuilder-global-template)';
 $no_font = ':is(:not([data-hb-font-family]),[data-hb-font-family=""])';
 $no_size = ':is(:not([data-hb-font-size]),[data-hb-font-size=""])';
 // Older and newly inserted widgets store #222222 even when the user has not
 // chosen a widget-level color. Treat that builder default as inherited so
 // the global palette can apply; any other saved color remains an override.
 $no_color = ':is(:not([data-hb-color]),[data-hb-color=""],[data-hb-color="#222222" i])';
 $no_link = ':is(:not([data-hb-link-color]),[data-hb-link-color=""],[data-hb-link-color="#222222" i])';
 $css = $scope.'{--hb-global-body-font:'.$body_font.';--hb-global-body-size:'.$type['body_size'].';--hb-global-body-color:'.$type['body_color'].';--hb-global-link-color:'.$type['link_color'].';--hb-global-link-hover-color:'.$type['link_hover_color'].';--hb-global-heading-font:'.$heading_font.';--hb-global-heading-color:'.$type['heading_color'].';font-family:var(--hb-global-body-font);font-size:var(--hb-global-body-size);color:var(--hb-global-body-color)}';
 $css .= $scope.' .hb-item[data-type="text"]'.$no_font.'{font-family:var(--hb-global-body-font)}'.$scope.' .hb-item[data-type="text"]'.$no_size.'{font-size:var(--hb-global-body-size)}'.$scope.' .hb-item[data-type="text"]'.$no_color.','.$scope.' .hb-item[data-type="text"]'.$no_color.'>.hb-text-content,' .$scope.' .hb-item[data-type="text"]'.$no_color.'>.hb-text-content :not(a):not(a *){color:var(--hb-global-body-color)!important}';
 $css .= $scope.' .hb-item:is([data-type="text"],[data-type="header"])'.$no_link.' :is(a,a *){color:var(--hb-global-link-color)!important}'.$scope.' .hb-item:is([data-type="text"],[data-type="header"])'.$no_link.' :is(a:hover,a:hover *,a:focus-visible,a:focus-visible *){color:var(--hb-global-link-hover-color)!important}';
 $css .= $scope.' .hb-item[data-type="header"]'.$no_font.'{font-family:var(--hb-global-heading-font)}'.$scope.' .hb-item[data-type="header"]'.$no_color.','.$scope.' .hb-item[data-type="header"]'.$no_color.'>:is(h1,h2,h3,h4,h5,h6,p){color:var(--hb-global-heading-color)!important}';
 foreach(['h1','h2','h3','h4','h5','h6'] as $tag) $css .= $scope.' .hb-item[data-type="header"]'.$no_size.'>'.$tag.'{font-size:'.$type[$tag.'_size'].'!important}';
 return $css;
}

function hibuilder_frontend_layout_ids(){
 $ids = array_filter([
   function_exists('hibuilder_get_current_post_id') ? hibuilder_get_current_post_id() : get_queried_object_id(),
   function_exists('hibuilder_get_active_template_id') ? hibuilder_get_active_template_id('header') : 0,
   function_exists('hibuilder_get_active_template_id') ? hibuilder_get_active_template_id('footer') : 0,
   function_exists('hibuilder_get_active_global_template_id') ? hibuilder_get_active_global_template_id() : 0,
 ]);
 if(function_exists('hibuilder_get_active_popup_ids')) $ids = array_merge($ids, hibuilder_get_active_popup_ids());
 return array_values(array_unique(array_map('absint', $ids)));
}

function hibuilder_page_uses_frontend_assets(){
 if(function_exists('hibuilder_is_builder_mode') && hibuilder_is_builder_mode()) return true;
 foreach(hibuilder_frontend_layout_ids() as $layout_id){
   if(trim((string) get_post_meta($layout_id, HIBUILDER_LAYOUT_META_KEY, true)) !== '') return true;
 }
 $post = get_post(get_queried_object_id());
 return $post instanceof WP_Post && has_shortcode($post->post_content, 'hibuilder_template');
}

function hibuilder_frontend_layout_contains($needle){
 if(!hibuilder_performance_mode_enabled()) return true;
 foreach(hibuilder_frontend_layout_ids() as $layout_id){
   if(strpos((string) get_post_meta($layout_id, HIBUILDER_LAYOUT_META_KEY, true), $needle) !== false) return true;
 }
 $post = get_post(get_queried_object_id());
 return $post instanceof WP_Post && has_shortcode($post->post_content, 'hibuilder_template');
}

require_once plugin_dir_path(__FILE__).'includes/cart-widget.php';
require_once plugin_dir_path(__FILE__).'includes/checkout-widget.php';
require_once plugin_dir_path(__FILE__).'includes/account-widget.php';
require_once plugin_dir_path(__FILE__).'includes/shop-widget.php';
require_once plugin_dir_path(__FILE__).'includes/advance-heading-widget.php';
require_once plugin_dir_path(__FILE__).'includes/advance-text-widget.php';
require_once plugin_dir_path(__FILE__).'includes/advance-image-widget.php';
require_once plugin_dir_path(__FILE__).'includes/add-to-cart-widget.php';
require_once plugin_dir_path(__FILE__).'includes/form-submissions.php';
require_once plugin_dir_path(__FILE__).'includes/smtp.php';
require_once plugin_dir_path(__FILE__).'includes/popups.php';
require_once plugin_dir_path(__FILE__).'includes/global-templates.php';
require_once plugin_dir_path(__FILE__).'includes/site-kit.php';
require_once plugin_dir_path(__FILE__).'includes/columns-layout.php';
require_once plugin_dir_path(__FILE__).'includes/breadcrumb-widget.php';
require_once plugin_dir_path(__FILE__).'includes/widget-registry.php';
require_once plugin_dir_path(__FILE__).'includes/admin-template-ui.php';

add_action('init', function(){
 register_post_type('hibuilder_template', [
   'labels' => [
     'name' => __('Header & Footer', 'hibuilder'),
     'singular_name' => __('Template', 'hibuilder'),
     'add_new_item' => __('Add Header or Footer', 'hibuilder'),
     'edit_item' => __('Edit Template', 'hibuilder'),
     'new_item' => __('New Template', 'hibuilder'),
     'search_items' => __('Search Templates', 'hibuilder'),
     'not_found' => __('No templates found.', 'hibuilder'),
   ],
   'public' => true,
   'publicly_queryable' => true,
   'exclude_from_search' => true,
   'show_in_nav_menus' => false,
   'show_in_menu' => 'hibuilder',
   'capability_type' => 'page',
   'map_meta_cap' => true,
   'supports' => ['title'],
   'rewrite' => ['slug' => 'hibuilder-template'],
   'menu_icon' => 'dashicons-layout',
 ]);

 if(get_option('hibuilder_flush_template_rewrite') || get_option('hibuilder_schema_version') !== HIBUILDER_SCHEMA_VERSION){
   flush_rewrite_rules(false);
   delete_option('hibuilder_flush_template_rewrite');
   update_option('hibuilder_schema_version', HIBUILDER_SCHEMA_VERSION, false);
 }
});

/* Expose HiCanvas in the Gutenberg template picker used by block themes.
 * Classic editors continue to use the theme_page_templates registration below. */
add_action('init', function(){
 if(!function_exists('register_block_template')) return;

 register_block_template(HIBUILDER_BLOCK_CANVAS_FULL_TEMPLATE, [
   'title' => __('HiCanvas Full Width', 'hibuilder'),
   'description' => __('A clean full-width page canvas rendered by HiBuilder.', 'hibuilder'),
   'post_types' => ['page'],
   'plugin' => 'hibuilder',
   'content' => '<!-- wp:group {"align":"full","style":{"dimensions":{"minHeight":"360px"},"border":{"color":"#c7ccd1","width":"1px"},"color":{"background":"#ffffff"}},"layout":{"type":"default"}} --><div class="wp-block-group alignfull has-border-color has-background" style="border-color:#c7ccd1;border-width:1px;background-color:#ffffff;min-height:360px"><!-- wp:post-content {"layout":{"type":"default"}} /--></div><!-- /wp:group -->',
 ]);

 register_block_template(HIBUILDER_BLOCK_CANVAS_SIDEBAR_TEMPLATE, [
   'title' => __('HiCanvas with Sidebar', 'hibuilder'),
   'description' => __('A HiBuilder page canvas with the active WordPress sidebar.', 'hibuilder'),
   'post_types' => ['page'],
   'plugin' => 'hibuilder',
   'content' => '<!-- wp:columns {"align":"full","style":{"dimensions":{"minHeight":"360px"},"border":{"color":"#c7ccd1","width":"1px"},"color":{"background":"#ffffff"}}} --><div class="wp-block-columns alignfull has-border-color has-background" style="border-color:#c7ccd1;border-width:1px;background-color:#ffffff;min-height:360px"><!-- wp:column {"width":"70%"} --><div class="wp-block-column" style="flex-basis:70%"><!-- wp:post-content {"layout":{"type":"default"}} /--></div><!-- /wp:column --><!-- wp:column {"width":"30%","style":{"border":{"left":{"color":"#c7ccd1","width":"1px"}}}} --><div class="wp-block-column has-border-color" style="border-left-color:#c7ccd1;border-left-width:1px;flex-basis:30%"></div><!-- /wp:column --></div><!-- /wp:columns -->',
 ]);
}, 20);

register_activation_hook(__FILE__, function(){
 update_option('hibuilder_flush_template_rewrite', '1', false);
 hibuilder_initialize_woocommerce_widgets_setting();
 hibuilder_install_submissions_table();
});

function hibuilder_page_templates(){
 return [
   HIBUILDER_CANVAS_FULL_TEMPLATE => __('HiCanvas Full Width', 'hibuilder'),
   HIBUILDER_CANVAS_SIDEBAR_TEMPLATE => __('HiCanvas with Sidebar', 'hibuilder'),
 ];
}

function hibuilder_available_page_templates(){
 $templates = wp_get_theme()->get_page_templates(null, 'page');
 // The block-theme aliases use the same canvases as the PHP templates.
 foreach(['hicanvas-full-width', 'hicanvas-with-sidebar', HIBUILDER_BLOCK_CANVAS_FULL_TEMPLATE, HIBUILDER_BLOCK_CANVAS_SIDEBAR_TEMPLATE] as $alias){
   unset($templates[$alias]);
 }
 return array_merge($templates, hibuilder_page_templates());
}

function hibuilder_register_canvas_templates($templates){
 return array_merge($templates, hibuilder_page_templates());
}
add_filter('theme_page_templates', 'hibuilder_register_canvas_templates');
add_filter('theme_hibuilder_template_templates', 'hibuilder_register_canvas_templates');
add_filter('theme_hibuilder_global_templates', 'hibuilder_register_canvas_templates');

function hibuilder_get_page_template_slug($post_id){
 $template = (string) get_post_meta($post_id, '_wp_page_template', true);
 if(in_array($template, [HIBUILDER_BLOCK_CANVAS_FULL_TEMPLATE, 'hicanvas-full-width'], true)) return HIBUILDER_CANVAS_FULL_TEMPLATE;
 if(in_array($template, [HIBUILDER_BLOCK_CANVAS_SIDEBAR_TEMPLATE, 'hicanvas-with-sidebar'], true)) return HIBUILDER_CANVAS_SIDEBAR_TEMPLATE;
 return $template !== '' ? $template : 'default';
}

function hibuilder_is_hicanvas_page($post_id = 0){
 $post_id = $post_id ? absint($post_id) : get_queried_object_id();
 if(!$post_id || get_post_type($post_id) !== 'page') return false;
 return isset(hibuilder_page_templates()[hibuilder_get_page_template_slug($post_id)]);
}

function hibuilder_sanitize_page_template($template){
 $template = sanitize_text_field((string) $template);
 if($template === '' || $template === 'default') return 'default';

 $available = hibuilder_available_page_templates();
 return isset($available[$template]) ? $template : 'default';
}

add_filter('template_include', function($template){
 if(is_singular('hibuilder_global')){
   $selected = hibuilder_sanitize_page_template(hibuilder_get_page_template_slug(get_queried_object_id()));
   if(isset(hibuilder_page_templates()[$selected])){
     $global_canvas = plugin_dir_path(__FILE__).'templates/hicanvas.php';
     if(is_readable($global_canvas)) return $global_canvas;
   } elseif($selected !== 'default'){
     $global_theme_template = locate_template([$selected]);
     if($global_theme_template) return $global_theme_template;
   }
 }
 if(is_singular(['hibuilder_template', 'hibuilder_global'])){
   $template_canvas = plugin_dir_path(__FILE__).'templates/header-footer-canvas.php';
   return is_readable($template_canvas) ? $template_canvas : $template;
 }

 if(!is_page()) return $template;
 $selected = hibuilder_get_page_template_slug(get_queried_object_id());
 if(!isset(hibuilder_page_templates()[$selected])) return $template;

 $canvas_template = plugin_dir_path(__FILE__).'templates/hicanvas.php';
 return is_readable($canvas_template) ? $canvas_template : $template;
}, 99);

add_action('admin_menu', function(){
 add_menu_page(
   __('HiBuilder', 'hibuilder'),
   __('HiBuilder', 'hibuilder'),
   'edit_pages',
   'hibuilder',
   function(){ wp_safe_redirect(admin_url('edit.php?post_type=hibuilder_template')); exit; },
   'dashicons-layout',
   58
 );
 add_submenu_page('hibuilder', __('HiBuilder Settings', 'hibuilder'), __('Settings', 'hibuilder'), 'manage_options', 'hibuilder-settings', 'hibuilder_render_settings_page', 0);
 add_submenu_page('hibuilder', __('Insert Code', 'hibuilder'), __('Insert Code', 'hibuilder'), 'manage_options', 'hibuilder-insert-code', 'hibuilder_render_insert_code_page', 2);
 add_submenu_page('hibuilder', __('Popups', 'hibuilder'), __('Popup', 'hibuilder'), 'edit_pages', 'hibuilder-popups', 'hibuilder_open_popups_page', 3);
});

function hibuilder_open_popups_page(){
 wp_safe_redirect(admin_url('edit.php?post_type=hibuilder_template&hibuilder_type=popup'));
 exit;
}

// Redirect before admin markup is sent so the Popup submenu always retains its
// template filter on WordPress installations that normalize submenu URLs.
add_action('admin_init', function(){
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing; no data is changed.
 if(sanitize_key(wp_unslash($_GET['page'] ?? '')) !== 'hibuilder-popups') return;
 if(!current_user_can('edit_pages')) wp_die(esc_html__('You are not allowed to view popups.', 'hibuilder'), 403);
 hibuilder_open_popups_page();
});

add_action('admin_enqueue_scripts', function($hook_suffix){
 if(!in_array($hook_suffix, ['hibuilder_page_hibuilder-settings', 'hibuilder_page_hibuilder-insert-code', 'hibuilder_page_hibuilder-site-kit'], true)) return;
 $admin_settings_css = plugin_dir_path(__FILE__).'assets/css/admin-settings.css';
 wp_enqueue_style('hibuilder-admin-settings', plugin_dir_url(__FILE__).'assets/css/admin-settings.css', [], is_readable($admin_settings_css) ? (string) filemtime($admin_settings_css) : HIBUILDER_VERSION);
 if($hook_suffix === 'hibuilder_page_hibuilder-settings') wp_enqueue_script('hibuilder-admin-settings', plugin_dir_url(__FILE__).'assets/js/admin-settings.js', [], HIBUILDER_VERSION, true);
});

add_action('admin_menu', function(){
 global $submenu;
 if(empty($submenu['hibuilder']) || !is_array($submenu['hibuilder'])) return;

 $items = array_values($submenu['hibuilder']);
 $insert_code_item = null;
 foreach($items as $index => $item){
   if(($item[2] ?? '') === 'hibuilder-insert-code'){
     $insert_code_item = $item;
     unset($items[$index]);
     break;
   }
 }
 if(!$insert_code_item) return;

 $items = array_values($items);
 $template_index = null;
 foreach($items as $index => $item){
   if(($item[2] ?? '') === 'edit.php?post_type=hibuilder_template'){
     $template_index = $index;
     break;
   }
 }
 if($template_index === null){
   $items[] = $insert_code_item;
 } else {
   array_splice($items, $template_index + 1, 0, [$insert_code_item]);
 }
 $popup_item = null;
 foreach($items as $index => $item){
   if(($item[2] ?? '') === 'hibuilder-popups'){
     $popup_item = $item;
     unset($items[$index]);
     break;
   }
 }
 $items = array_values($items);
 if($popup_item){
   $insert_index = null;
   foreach($items as $index => $item){
     if(($item[2] ?? '') === 'hibuilder-insert-code'){ $insert_index = $index; break; }
   }
   if($insert_index === null) $items[] = $popup_item;
   else array_splice($items, $insert_index + 1, 0, [$popup_item]);
 }
 $submenu['hibuilder'] = $items;
}, 999);

function hibuilder_sanitize_insert_code($code){
 $code = is_string($code) ? $code : '';
 $code = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $code);
 return substr(trim($code), 0, 100000);
}

function hibuilder_print_insert_code($location){
 $locations = [
   'head' => 'hibuilder_insert_code_head',
   'body' => 'hibuilder_insert_code_body',
   'footer' => 'hibuilder_insert_code_footer',
 ];
 if(!isset($locations[$location])) return;
 $code = (string) get_option($locations[$location], '');
 if($code === '') return;
 echo "\n".$code."\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted administrators intentionally store executable tracking code.
}

add_action('wp_head', function(){ hibuilder_print_insert_code('head'); }, 1);
add_action('wp_body_open', function(){ hibuilder_print_insert_code('body'); }, 1);
add_action('wp_footer', function(){ hibuilder_print_insert_code('footer'); }, 100);

function hibuilder_render_insert_code_page(){
 if(!current_user_can('manage_options')) return;
 $can_insert_code = current_user_can('unfiltered_html');

 if(isset($_POST['hibuilder_insert_code_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hibuilder_insert_code_nonce'])), 'hibuilder_insert_code')){
   if($can_insert_code){
     // These fields intentionally allow executable code for administrators with unfiltered_html; the custom sanitizer removes control bytes and limits length.
     update_option('hibuilder_insert_code_head', hibuilder_sanitize_insert_code(wp_unslash($_POST['hibuilder_insert_code_head'] ?? '')), false); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
     update_option('hibuilder_insert_code_body', hibuilder_sanitize_insert_code(wp_unslash($_POST['hibuilder_insert_code_body'] ?? '')), false); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
     update_option('hibuilder_insert_code_footer', hibuilder_sanitize_insert_code(wp_unslash($_POST['hibuilder_insert_code_footer'] ?? '')), false); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
     echo '<div class="notice notice-success is-dismissible hibuilder-settings-notice"><p>'.esc_html__('Insert Code settings saved.', 'hibuilder').'</p></div>';
   } else {
     echo '<div class="notice notice-error is-dismissible hibuilder-settings-notice hibuilder-settings-notice--error"><p>'.esc_html__('Your account cannot edit unfiltered code.', 'hibuilder').'</p></div>';
   }
 }

 $insert_code_head = (string) get_option('hibuilder_insert_code_head', '');
 $insert_code_body = (string) get_option('hibuilder_insert_code_body', '');
 $insert_code_footer = (string) get_option('hibuilder_insert_code_footer', '');
 ?>
 <div class="wrap hibuilder-settings hibuilder-insert-code">
  <section class="hibuilder-settings__hero">
   <div class="hibuilder-settings__hero-content">
    <span class="hibuilder-settings__eyebrow"><?php esc_html_e('HIBUILDER CODE MANAGER', 'hibuilder'); ?></span>
    <h1><?php esc_html_e('Insert code safely', 'hibuilder'); ?></h1>
    <p><?php esc_html_e('Add trusted analytics, verification, tag-manager, and custom code across your public website.', 'hibuilder'); ?></p>
   </div>
   <div class="hibuilder-settings__version"><span><?php esc_html_e('Installed version', 'hibuilder'); ?></span><strong><?php echo esc_html(HIBUILDER_VERSION); ?></strong></div>
  </section>
  <?php if(!$can_insert_code): ?>
  <div class="notice notice-warning inline hibuilder-insert-code__warning"><p><?php esc_html_e('Your account cannot edit unfiltered code. An administrator with the unfiltered_html capability must manage these fields.', 'hibuilder'); ?></p></div>
  <?php endif; ?>
  <form method="post" autocomplete="off" class="hibuilder-settings__form hibuilder-insert-code__form">
   <?php wp_nonce_field('hibuilder_insert_code', 'hibuilder_insert_code_nonce'); ?>
   <div class="hibuilder-settings__heading"><div><h2><?php esc_html_e('Code locations', 'hibuilder'); ?></h2><p><?php esc_html_e('Clear a field and save to remove its code.', 'hibuilder'); ?></p></div><span class="hibuilder-settings__required"><?php esc_html_e('Administrator access only', 'hibuilder'); ?></span></div>
   <div class="hibuilder-insert-code__grid">
    <section class="hibuilder-settings__card hibuilder-insert-code__card">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span></div><span class="hibuilder-settings__badge"><?php esc_html_e('HEAD', 'hibuilder'); ?></span>
     <h3><label for="hibuilder-insert-code-head"><?php esc_html_e('Head code', 'hibuilder'); ?></label></h3><p><?php esc_html_e('Inserted inside the <head> section. Ideal for verification tags, analytics, and global metadata.', 'hibuilder'); ?></p>
     <textarea id="hibuilder-insert-code-head" name="hibuilder_insert_code_head" class="large-text code" rows="11" spellcheck="false" <?php disabled(!$can_insert_code); ?>><?php echo esc_textarea($insert_code_head); ?></textarea>
    </section>
    <section class="hibuilder-settings__card hibuilder-insert-code__card">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span></div><span class="hibuilder-settings__badge"><?php esc_html_e('BODY', 'hibuilder'); ?></span>
     <h3><label for="hibuilder-insert-code-body"><?php esc_html_e('Body code', 'hibuilder'); ?></label></h3><p><?php esc_html_e('Inserted immediately after the opening <body> tag. Commonly used for tag-manager fallbacks.', 'hibuilder'); ?></p>
     <textarea id="hibuilder-insert-code-body" name="hibuilder_insert_code_body" class="large-text code" rows="11" spellcheck="false" <?php disabled(!$can_insert_code); ?>><?php echo esc_textarea($insert_code_body); ?></textarea>
    </section>
    <section class="hibuilder-settings__card hibuilder-insert-code__card hibuilder-insert-code__card--full">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span></div><span class="hibuilder-settings__badge"><?php esc_html_e('FOOTER', 'hibuilder'); ?></span>
     <h3><label for="hibuilder-insert-code-footer"><?php esc_html_e('Footer code', 'hibuilder'); ?></label></h3><p><?php esc_html_e('Inserted near the end of the <body> section. A good location for non-critical scripts.', 'hibuilder'); ?></p>
     <textarea id="hibuilder-insert-code-footer" name="hibuilder_insert_code_footer" class="large-text code" rows="11" spellcheck="false" <?php disabled(!$can_insert_code); ?>><?php echo esc_textarea($insert_code_footer); ?></textarea>
    </section>
   </div>
   <div class="hibuilder-settings__footer"><p><?php esc_html_e('Only add code from sources you trust.', 'hibuilder'); ?></p><?php submit_button(__('Save code', 'hibuilder'), 'primary', 'submit', false, $can_insert_code ? [] : ['disabled' => 'disabled']); ?></div>
  </form>
 </div>
 <?php
}

function hibuilder_save_settings(){
 if(!isset($_POST['hibuilder_settings_nonce'])) return;
 if(!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to manage these settings.', 'hibuilder'), 403);
 check_admin_referer('hibuilder_settings', 'hibuilder_settings_nonce');
   $removed = [];
   if(isset($_POST['hibuilder_remove_captcha_keys'])){ delete_option('hibuilder_recaptcha_site_key'); delete_option('hibuilder_recaptcha_secret_key'); $removed[] = __('CAPTCHA connection', 'hibuilder'); }
   $captcha_site_key = trim(sanitize_text_field(wp_unslash($_POST['hibuilder_recaptcha_site_key'] ?? '')));
   $captcha_secret_key = trim(sanitize_text_field(wp_unslash($_POST['hibuilder_recaptcha_secret_key'] ?? '')));
   $captcha_version = sanitize_key(wp_unslash($_POST['hibuilder_recaptcha_version'] ?? 'v2'));
   if(!in_array($captcha_version, ['v2','v3'], true)) $captcha_version = 'v2';
   update_option('hibuilder_recaptcha_version', $captcha_version, false);
   update_option('hibuilder_enable_google_fonts', isset($_POST['hibuilder_enable_google_fonts']) ? '1' : '0', false);
   update_option('hibuilder_performance_mode', isset($_POST['hibuilder_performance_mode']) ? '1' : '0', false);
   update_option('hibuilder_convert_uploads_to_webp', isset($_POST['hibuilder_convert_uploads_to_webp']) ? '1' : '0', false);
   update_option('hibuilder_woocommerce_widgets_enabled', isset($_POST['hibuilder_woocommerce_widgets_enabled']) ? '1' : '0', false);
   update_option('hibuilder_woocommerce_widgets_preference', 'manual', false);
   update_option('hibuilder_form_submission_storage_enabled', isset($_POST['hibuilder_form_submission_storage_enabled']) ? '1' : '0', false);
   $redirect_enabled = isset($_POST['hibuilder_404_redirect_enabled']);
   $redirect_all = $redirect_enabled && isset($_POST['hibuilder_404_redirect_all']);
   $redirect_posts = $redirect_enabled && !$redirect_all && isset($_POST['hibuilder_404_redirect_posts']);
   if($redirect_enabled && !$redirect_posts && !$redirect_all) $redirect_posts = true;
   update_option('hibuilder_404_redirect_enabled', $redirect_enabled ? '1' : '0', false);
   update_option('hibuilder_404_redirect_posts', $redirect_posts ? '1' : '0', false);
   update_option('hibuilder_404_redirect_all', $redirect_all ? '1' : '0', false);
   if($redirect_enabled && (string) get_option('permalink_structure', '') !== '') flush_rewrite_rules();
   $smtp_existing = hibuilder_get_smtp_settings();
   $smtp_encryption = sanitize_key(wp_unslash($_POST['hibuilder_smtp_encryption'] ?? 'tls'));
   $smtp_scope = sanitize_key(wp_unslash($_POST['hibuilder_smtp_scope'] ?? 'hibuilder'));
   // SMTP secrets may contain punctuation removed by text-field sanitizers; control bytes are removed and length is bounded below.
   $smtp_password = (string) wp_unslash($_POST['hibuilder_smtp_password'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
   $smtp_enabled = isset($_POST['hibuilder_smtp_enabled']);
   $smtp_settings = $smtp_enabled ? [
     'enabled' => '1',
     'host' => sanitize_text_field(wp_unslash($_POST['hibuilder_smtp_host'] ?? '')),
     'port' => (string) max(1, min(65535, absint($_POST['hibuilder_smtp_port'] ?? 587))),
     'encryption' => in_array($smtp_encryption, ['tls','ssl','none'], true) ? $smtp_encryption : 'tls',
     'auth' => isset($_POST['hibuilder_smtp_auth']) ? '1' : '0',
     'username' => sanitize_text_field(wp_unslash($_POST['hibuilder_smtp_username'] ?? '')),
     'password' => $smtp_password !== '' ? substr((string) preg_replace('/[\x00-\x1F\x7F]/', '', $smtp_password), 0, 1024) : $smtp_existing['password'],
     'from_email' => sanitize_email(wp_unslash($_POST['hibuilder_smtp_from_email'] ?? '')),
     'from_name' => sanitize_text_field(wp_unslash($_POST['hibuilder_smtp_from_name'] ?? '')),
     'force_from' => isset($_POST['hibuilder_smtp_force_from']) ? '1' : '0',
     'scope' => in_array($smtp_scope, ['hibuilder','all'], true) ? $smtp_scope : 'hibuilder',
   ] : array_merge($smtp_existing, ['enabled' => '0']);
   update_option('hibuilder_smtp_settings', $smtp_settings, false);
   $global_typography_input = isset($_POST['hibuilder_global_typography']) && is_array($_POST['hibuilder_global_typography'])
     ? array_map('sanitize_text_field', wp_unslash($_POST['hibuilder_global_typography']))
     : [];
   $global_typography_enabled = !empty($global_typography_input['enabled']);
   $global_typography_saved = $global_typography_enabled ? hibuilder_sanitize_global_typography($global_typography_input) : array_merge(hibuilder_get_global_typography(), ['enabled' => '0']);
   update_option('hibuilder_global_typography', $global_typography_saved, false);
   $rate_limit_enabled = isset($_POST['hibuilder_form_rate_limit_enabled']);
   update_option('hibuilder_form_rate_limit_enabled', $rate_limit_enabled ? '1' : '0', false);
   if($rate_limit_enabled){
     update_option('hibuilder_form_rate_limit_max', max(1, min(100, absint($_POST['hibuilder_form_rate_limit_max'] ?? 5))), false);
     update_option('hibuilder_form_rate_limit_window', max(1, min(1440, absint($_POST['hibuilder_form_rate_limit_window'] ?? 10))), false);
     $rate_limit_message = sanitize_text_field(wp_unslash($_POST['hibuilder_form_rate_limit_message'] ?? ''));
     update_option('hibuilder_form_rate_limit_message', $rate_limit_message !== '' ? $rate_limit_message : __('Too many submissions. Please try again later.', 'hibuilder'), false);
   }
   if($captcha_site_key !== '' && !isset($_POST['hibuilder_remove_captcha_keys'])) update_option('hibuilder_recaptcha_site_key', sanitize_text_field($captcha_site_key), false);
   if($captcha_secret_key !== '' && !isset($_POST['hibuilder_remove_captcha_keys'])) update_option('hibuilder_recaptcha_secret_key', sanitize_text_field($captcha_secret_key), false);
   /* translators: %s: comma-separated list of removed settings. */
   $notice = $removed ? sprintf(__('%s removed.', 'hibuilder'), implode(', ', $removed)) : __('Settings saved.', 'hibuilder');
   set_transient('hibuilder_settings_notice_'.get_current_user_id(), $notice, MINUTE_IN_SECONDS);
   wp_safe_redirect(admin_url('admin.php?page=hibuilder-settings&settings-updated=1'));
   exit;
}
add_action('admin_init', 'hibuilder_save_settings');

function hibuilder_render_settings_page(){
 if(!current_user_can('manage_options')) return;
 $settings_notice = get_transient('hibuilder_settings_notice_'.get_current_user_id());
 if($settings_notice !== false){
   delete_transient('hibuilder_settings_notice_'.get_current_user_id());
   echo '<div class="notice notice-success is-dismissible hibuilder-settings-notice"><p>'.esc_html($settings_notice).'</p></div>';
 }
 $captcha_site_configured = (string) get_option('hibuilder_recaptcha_site_key', '') !== '';
 $captcha_secret_configured = (string) get_option('hibuilder_recaptcha_secret_key', '') !== '';
 $captcha_version = (string) get_option('hibuilder_recaptcha_version', 'v2');
 $google_fonts_enabled = (string) get_option('hibuilder_enable_google_fonts', '1') === '1';
 $performance_mode_enabled = hibuilder_performance_mode_enabled();
 $convert_uploads_to_webp = hibuilder_convert_uploads_to_webp_enabled();
 $webp_supported = function_exists('wp_get_image_editor') && wp_image_editor_supports(['mime_type'=>'image/webp']);
 $woocommerce_widgets_enabled = hibuilder_woocommerce_widgets_enabled();
 $woocommerce_active = class_exists('WooCommerce');
 $form_submission_storage_enabled = hibuilder_form_submission_storage_enabled();
 $redirect_404 = hibuilder_404_redirection_settings();
 $pretty_permalinks_enabled = (string) get_option('permalink_structure', '') !== '';
 $smtp_settings = hibuilder_get_smtp_settings();
 $smtp_conflict = hibuilder_smtp_conflicting_plugin();
 $global_typography = hibuilder_get_global_typography();
 $typography_fonts = hibuilder_google_fonts();
 $form_rate_limit_enabled = (string) get_option('hibuilder_form_rate_limit_enabled', '1') === '1';
 $form_rate_limit_max = max(1, min(100, absint(get_option('hibuilder_form_rate_limit_max', 5))));
 $form_rate_limit_window = max(1, min(1440, absint(get_option('hibuilder_form_rate_limit_window', 10))));
 $form_rate_limit_message = sanitize_text_field((string) get_option('hibuilder_form_rate_limit_message', __('Too many submissions. Please try again later.', 'hibuilder')));
 if(!in_array($captcha_version, ['v2','v3'], true)) $captcha_version = 'v2';
 $captcha_configured = $captcha_site_configured && $captcha_secret_configured;
 /* translators: %s: Google reCAPTCHA version, such as V2 or V3. */
 $captcha_connected_label = sprintf(__('Google reCAPTCHA %s is connected', 'hibuilder'), strtoupper($captcha_version));
 /* translators: %s: Google reCAPTCHA version, such as V2 or V3. */
 $captcha_label = sprintf(__('Google reCAPTCHA %s', 'hibuilder'), strtoupper($captcha_version));
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status returned by the nonce-protected SMTP test action.
 $smtp_test_status = sanitize_key(wp_unslash($_GET['hibuilder_smtp_test'] ?? ''));
 ?>
 <div class="wrap hibuilder-settings">
  <?php if($smtp_test_status === 'success'): ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('SMTP test email sent successfully.', 'hibuilder'); ?></p></div><?php elseif($smtp_test_status === 'failed'): ?><div class="notice notice-error is-dismissible"><p><?php esc_html_e('SMTP test email could not be sent. Verify the saved server details and your mail-server logs.', 'hibuilder'); ?></p></div><?php endif; ?>
  <section class="hibuilder-settings__hero">
   <div class="hibuilder-settings__hero-content">
    <span class="hibuilder-settings__eyebrow"><?php esc_html_e('HIBUILDER SETTINGS', 'hibuilder'); ?></span>
    <h1><?php esc_html_e('Configure HiBuilder', 'hibuilder'); ?></h1>
    <p><?php esc_html_e('Configure fonts, form security, and server-side services for every site you create with HiBuilder.', 'hibuilder'); ?></p>
   </div>
   <div class="hibuilder-settings__version">
    <span><?php esc_html_e('Installed version', 'hibuilder'); ?></span>
    <strong><?php echo esc_html(HIBUILDER_VERSION); ?></strong>
   </div>
  </section>

  <form method="post" class="hibuilder-settings__form">
   <?php wp_nonce_field('hibuilder_settings', 'hibuilder_settings_nonce'); ?>
   <div class="hibuilder-settings__heading">
    <div><h2><?php esc_html_e('Builder controls', 'hibuilder'); ?></h2><p><?php esc_html_e('Fine-tune external resources and form protection.', 'hibuilder'); ?></p></div>
    <span class="hibuilder-settings__required"><?php esc_html_e('Changes apply site-wide', 'hibuilder'); ?></span>
   </div>
   <div class="hibuilder-settings__grid">
    <section class="hibuilder-settings__card">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-editor-textcolor" aria-hidden="true"></span></div>
     <span class="hibuilder-settings__badge"><?php esc_html_e('TYPOGRAPHY', 'hibuilder'); ?></span>
     <h3><?php esc_html_e('Global Typography', 'hibuilder'); ?></h3>
     <p><?php esc_html_e('Set site-wide defaults for headings and paragraph text. Individual widget typography overrides these values.', 'hibuilder'); ?></p>
     <label class="hibuilder-settings__toggle"><input id="hibuilder-global-typography-enabled" name="hibuilder_global_typography[enabled]" type="checkbox" value="1" <?php checked($global_typography['enabled'], '1'); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable global typography', 'hibuilder'); ?></strong></label>
     <fieldset id="hibuilder-global-typography-controls" class="hibuilder-settings__dependent-controls" <?php disabled($global_typography['enabled'] !== '1'); ?>>
     <div class="hibuilder-settings__typography-featured-row">
      <div class="hibuilder-settings__field"><label for="hibuilder-body-color"><?php esc_html_e('Text color', 'hibuilder'); ?></label><input id="hibuilder-body-color" name="hibuilder_global_typography[body_color]" type="color" value="<?php echo esc_attr($global_typography['body_color']); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-heading-color"><?php esc_html_e('Heading color', 'hibuilder'); ?></label><input id="hibuilder-heading-color" name="hibuilder_global_typography[heading_color]" type="color" value="<?php echo esc_attr($global_typography['heading_color']); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-heading-font"><?php esc_html_e('Heading font', 'hibuilder'); ?></label><select id="hibuilder-heading-font" class="hibuilder-font-select" data-placeholder="<?php esc_attr_e('Search fonts...', 'hibuilder'); ?>" name="hibuilder_global_typography[heading_font]"><option value=""><?php esc_html_e('Default', 'hibuilder'); ?></option><?php foreach($typography_fonts as $font): ?><option value="<?php echo esc_attr($font); ?>" <?php selected($global_typography['heading_font'], $font); ?>><?php echo esc_html($font); ?></option><?php endforeach; ?></select></div>
     </div>
     <div class="hibuilder-settings__typography-fields">
      <div class="hibuilder-settings__field"><label for="hibuilder-body-font"><?php esc_html_e('Body font', 'hibuilder'); ?></label><select id="hibuilder-body-font" class="hibuilder-font-select" data-placeholder="<?php esc_attr_e('Search fonts...', 'hibuilder'); ?>" name="hibuilder_global_typography[body_font]"><option value=""><?php esc_html_e('Default', 'hibuilder'); ?></option><?php foreach($typography_fonts as $font): ?><option value="<?php echo esc_attr($font); ?>" <?php selected($global_typography['body_font'], $font); ?>><?php echo esc_html($font); ?></option><?php endforeach; ?></select></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-body-size"><?php esc_html_e('Body size', 'hibuilder'); ?></label><input id="hibuilder-body-size" name="hibuilder_global_typography[body_size]" type="text" value="<?php echo esc_attr($global_typography['body_size']); ?>" placeholder="16px"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-link-color"><?php esc_html_e('Link color', 'hibuilder'); ?></label><input id="hibuilder-link-color" name="hibuilder_global_typography[link_color]" type="color" value="<?php echo esc_attr($global_typography['link_color']); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-link-hover-color"><?php esc_html_e('Link hover color', 'hibuilder'); ?></label><input id="hibuilder-link-hover-color" name="hibuilder_global_typography[link_hover_color]" type="color" value="<?php echo esc_attr($global_typography['link_hover_color']); ?>"></div>
     </div>
     <div class="hibuilder-settings__heading-sizes">
      <?php foreach(['h1','h2','h3','h4','h5','h6'] as $heading): ?><div class="hibuilder-settings__field"><label for="hibuilder-<?php echo esc_attr($heading); ?>-size"><?php echo esc_html(strtoupper($heading)); ?></label><input id="hibuilder-<?php echo esc_attr($heading); ?>-size" name="hibuilder_global_typography[<?php echo esc_attr($heading); ?>_size]" type="text" value="<?php echo esc_attr($global_typography[$heading.'_size']); ?>"></div><?php endforeach; ?>
     </div>
     </fieldset>
     <div class="hibuilder-settings__toggle-row">
      <label class="hibuilder-settings__toggle"><input name="hibuilder_enable_google_fonts" type="checkbox" value="1" <?php checked($google_fonts_enabled); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable Google Fonts', 'hibuilder'); ?></strong></label>
      <span class="hibuilder-settings__recommended"><?php esc_html_e('Recommended', 'hibuilder'); ?></span>
     </div>
     <p class="hibuilder-settings__fine-print"><?php esc_html_e('When enabled, standard request information including IP addresses is sent to Google.', 'hibuilder'); ?></p>
     <p class="hibuilder-settings__font-notice"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span><?php esc_html_e('Only the Google Fonts used in your HiBuilder layouts are loaded, not the entire Google Fonts library. For better page performance, we recommend using no more than two to four font families across your website.', 'hibuilder'); ?></span></p>
    </section>

    <section class="hibuilder-settings__card hibuilder-settings__card--wide">
     <div class="hibuilder-settings__card-header"><div><div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span></div><span class="hibuilder-settings__badge"><?php echo esc_html($captcha_configured ? __('CONNECTED', 'hibuilder') : __('SETUP REQUIRED', 'hibuilder')); ?></span><h3><?php esc_html_e('Form CAPTCHA', 'hibuilder'); ?></h3></div><strong class="hibuilder-settings__connection"><?php echo esc_html($captcha_configured ? $captcha_connected_label : $captcha_label); ?></strong></div>
     <p><?php esc_html_e('Connect Google reCAPTCHA to automatically protect every HiBuilder Form widget.', 'hibuilder'); ?></p>
     <div class="hibuilder-settings__fields">
      <div class="hibuilder-settings__field"><label for="hibuilder-recaptcha-version"><?php esc_html_e('CAPTCHA version', 'hibuilder'); ?></label><select id="hibuilder-recaptcha-version" name="hibuilder_recaptcha_version"><option value="v2" <?php selected($captcha_version, 'v2'); ?>>Google reCAPTCHA v2 (Checkbox)</option><option value="v3" <?php selected($captcha_version, 'v3'); ?>>Google reCAPTCHA v3 (Invisible)</option></select><small><?php esc_html_e('Choose the version matching your Google key pair.', 'hibuilder'); ?></small></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-recaptcha-site-key"><?php esc_html_e('Site key', 'hibuilder'); ?></label><input id="hibuilder-recaptcha-site-key" name="hibuilder_recaptcha_site_key" type="password" autocomplete="new-password" placeholder="<?php echo esc_attr($captcha_site_configured ? __('Saved — enter a new key to replace', 'hibuilder') : __('Enter reCAPTCHA site key', 'hibuilder')); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-recaptcha-secret-key"><?php esc_html_e('Secret key', 'hibuilder'); ?></label><input id="hibuilder-recaptcha-secret-key" name="hibuilder_recaptcha_secret_key" type="password" autocomplete="new-password" placeholder="<?php echo esc_attr($captcha_secret_configured ? __('Saved — enter a new key to replace', 'hibuilder') : __('Enter reCAPTCHA secret key', 'hibuilder')); ?>"><small><?php esc_html_e('The secret key remains securely on your server.', 'hibuilder'); ?></small></div>
     </div>
     <?php if($captcha_site_configured || $captcha_secret_configured): ?><button type="submit" name="hibuilder_remove_captcha_keys" value="1" class="button hibuilder-settings__remove" onclick="return confirm('<?php echo esc_js(__('Disconnect CAPTCHA and remove both saved keys?', 'hibuilder')); ?>');"><?php esc_html_e('Disconnect CAPTCHA', 'hibuilder'); ?></button><?php endif; ?>
     <div class="hibuilder-settings__protection">
      <div class="hibuilder-settings__protection-heading"><span class="hibuilder-settings__badge"><?php esc_html_e('FORM PROTECTION', 'hibuilder'); ?></span><h3><?php esc_html_e('Rate limiting', 'hibuilder'); ?></h3><p><?php esc_html_e('Limit repeated submissions from one IP address and customize the message shown when the limit is reached.', 'hibuilder'); ?></p></div>
      <label class="hibuilder-settings__toggle"><input id="hibuilder-rate-limit-enabled" name="hibuilder_form_rate_limit_enabled" type="checkbox" value="1" <?php checked($form_rate_limit_enabled); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Limit repeated form submissions', 'hibuilder'); ?></strong></label>
      <fieldset id="hibuilder-rate-limit-controls" class="hibuilder-settings__dependent-controls" <?php disabled(!$form_rate_limit_enabled); ?>>
      <div class="hibuilder-settings__fields hibuilder-settings__fields--rate">
       <div class="hibuilder-settings__field"><label for="hibuilder-form-rate-limit-max"><?php esc_html_e('Maximum submissions', 'hibuilder'); ?></label><input id="hibuilder-form-rate-limit-max" name="hibuilder_form_rate_limit_max" type="number" min="1" max="100" value="<?php echo esc_attr($form_rate_limit_max); ?>"><small><?php esc_html_e('Attempts per IP address and form.', 'hibuilder'); ?></small></div>
       <div class="hibuilder-settings__field"><label for="hibuilder-form-rate-limit-window"><?php esc_html_e('Time window (minutes)', 'hibuilder'); ?></label><input id="hibuilder-form-rate-limit-window" name="hibuilder_form_rate_limit_window" type="number" min="1" max="1440" value="<?php echo esc_attr($form_rate_limit_window); ?>"></div>
       <div class="hibuilder-settings__field hibuilder-settings__field--grow"><label for="hibuilder-form-rate-limit-message"><?php esc_html_e('Blocked message', 'hibuilder'); ?></label><input id="hibuilder-form-rate-limit-message" name="hibuilder_form_rate_limit_message" type="text" value="<?php echo esc_attr($form_rate_limit_message); ?>"></div>
      </div>
      </fieldset>
      <div class="hibuilder-settings__storage">
       <div class="hibuilder-settings__storage-heading"><div><span class="hibuilder-settings__badge"><?php esc_html_e('FORM DATA', 'hibuilder'); ?></span><h3><?php esc_html_e('Form submission storage', 'hibuilder'); ?></h3></div></div>
       <p><?php esc_html_e('Optionally save HiBuilder Form widget submissions in the WordPress database for viewing and CSV export from HiBuilder → Form Submissions.', 'hibuilder'); ?></p>
       <label class="hibuilder-settings__toggle"><input name="hibuilder_form_submission_storage_enabled" type="checkbox" value="1" <?php checked($form_submission_storage_enabled); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Save form submissions to the database', 'hibuilder'); ?></strong></label>
       <p class="hibuilder-settings__fine-print"><?php esc_html_e('Disabled by default. Email delivery continues when storage is disabled. Existing submissions are retained until you delete them.', 'hibuilder'); ?></p>
      </div>
     </div>
    </section>
    <section class="hibuilder-settings__card hibuilder-settings__woocommerce">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-cart" aria-hidden="true"></span></div>
     <span class="hibuilder-settings__badge"><?php echo esc_html($woocommerce_active ? __('WOOCOMMERCE DETECTED', 'hibuilder') : __('OPTIONAL FEATURE', 'hibuilder')); ?></span>
     <h3><?php esc_html_e('WooCommerce widgets', 'hibuilder'); ?></h3>
     <p><?php esc_html_e('Show HiBuilder shop, products, cart, checkout, account, Add to Cart, and Cart Icon widgets. Disable this on websites that do not use a shop to keep the builder focused and avoid HiBuilder WooCommerce processing.', 'hibuilder'); ?></p>
     <label class="hibuilder-settings__toggle"><input name="hibuilder_woocommerce_widgets_enabled" type="checkbox" value="1" <?php checked($woocommerce_widgets_enabled); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable WooCommerce widgets', 'hibuilder'); ?></strong></label>
     <p class="hibuilder-settings__fine-print"><?php esc_html_e('Automatically enabled when WooCommerce is active. Disabling this hides HiBuilder WooCommerce widgets without deleting them from saved layouts. Native WooCommerce pages and blocks are not affected. Clear page caches after changing this setting.', 'hibuilder'); ?></p>
    </section>
    <section class="hibuilder-settings__card hibuilder-settings__redirect-404">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-randomize" aria-hidden="true"></span></div>
     <span class="hibuilder-settings__badge"><?php esc_html_e('URL MANAGEMENT', 'hibuilder'); ?></span>
     <h3><?php esc_html_e('404 Redirection', 'hibuilder'); ?></h3>
     <p><?php esc_html_e('Redirect selected public 404 requests to the website home page. WordPress administration, AJAX, REST API, feeds, cron, and XML-RPC requests are never redirected.', 'hibuilder'); ?></p>
     <?php if(!$pretty_permalinks_enabled): ?><div class="notice notice-warning inline"><p><?php esc_html_e('Pretty permalinks are disabled. URLs such as /missing-page/ may be handled directly by the web server and cannot be redirected by WordPress. Select a permalink structure under Settings → Permalinks, then save this page again.', 'hibuilder'); ?></p></div><?php endif; ?>
     <label class="hibuilder-settings__toggle"><input id="hibuilder-404-redirect-enabled" name="hibuilder_404_redirect_enabled" type="checkbox" value="1" <?php checked($redirect_404['enabled']); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable 404 redirection', 'hibuilder'); ?></strong></label>
     <fieldset id="hibuilder-404-redirect-controls" class="hibuilder-settings__dependent-controls hibuilder-settings__option-group" <?php disabled(!$redirect_404['enabled']); ?>>
      <label class="hibuilder-settings__toggle"><input id="hibuilder-404-redirect-posts" name="hibuilder_404_redirect_posts" type="checkbox" value="1" <?php checked($redirect_404['posts']); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Redirect post 404s only', 'hibuilder'); ?></strong></label>
      <p class="hibuilder-settings__fine-print"><?php esc_html_e('Redirect known former post and public custom-post URLs, including root-level /post-name/ URLs recorded before a rename, trash, or deletion. Unknown URLs and missing pages continue to show the normal 404 page.', 'hibuilder'); ?></p>
      <label class="hibuilder-settings__toggle"><input id="hibuilder-404-redirect-all" name="hibuilder_404_redirect_all" type="checkbox" value="1" <?php checked($redirect_404['all']); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Redirect all public 404s', 'hibuilder'); ?></strong></label>
      <p class="hibuilder-settings__fine-print"><?php esc_html_e('Redirect every public website 404 to the home page, including missing pages, posts, media, and other frontend URLs.', 'hibuilder'); ?></p>
     </fieldset>
    </section>
    <section class="hibuilder-settings__card hibuilder-settings__card--full hibuilder-settings__smtp">
     <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></div>
     <span class="hibuilder-settings__badge"><?php esc_html_e('EMAIL DELIVERY', 'hibuilder'); ?></span>
     <h3><?php esc_html_e('SMTP configuration', 'hibuilder'); ?></h3>
     <p><?php esc_html_e('Send mail through an authenticated SMTP server instead of relying on the web server’s default mail transport.', 'hibuilder'); ?></p>
     <p class="hibuilder-settings__fine-print"><?php esc_html_e('SMTP credentials are stored in the WordPress database with autoloading disabled. Use a dedicated SMTP credential or app password and restrict administrator and database access.', 'hibuilder'); ?></p>
     <?php if($smtp_conflict !== ''): ?><div class="notice notice-warning inline"><p><?php esc_html_e('Another SMTP plugin is active. HiBuilder SMTP will not override it. Configure email delivery in that plugin or deactivate it before enabling this option.', 'hibuilder'); ?></p></div><?php endif; ?>
     <label class="hibuilder-settings__toggle"><input id="hibuilder-smtp-enabled" name="hibuilder_smtp_enabled" type="checkbox" value="1" <?php checked($smtp_settings['enabled'], '1'); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable SMTP', 'hibuilder'); ?></strong></label>
     <fieldset id="hibuilder-smtp-controls" class="hibuilder-settings__smtp-controls" <?php disabled($smtp_settings['enabled'] !== '1'); ?>>
     <div class="hibuilder-settings__fields hibuilder-settings__smtp-fields">
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-host"><?php esc_html_e('SMTP host', 'hibuilder'); ?></label><input id="hibuilder-smtp-host" name="hibuilder_smtp_host" type="text" value="<?php echo esc_attr($smtp_settings['host']); ?>" placeholder="smtp.example.com"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-port"><?php esc_html_e('Port', 'hibuilder'); ?></label><input id="hibuilder-smtp-port" name="hibuilder_smtp_port" type="number" min="1" max="65535" value="<?php echo esc_attr($smtp_settings['port']); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-encryption"><?php esc_html_e('Encryption', 'hibuilder'); ?></label><select id="hibuilder-smtp-encryption" name="hibuilder_smtp_encryption"><option value="tls" <?php selected($smtp_settings['encryption'], 'tls'); ?>>TLS</option><option value="ssl" <?php selected($smtp_settings['encryption'], 'ssl'); ?>>SSL</option><option value="none" <?php selected($smtp_settings['encryption'], 'none'); ?>><?php esc_html_e('None', 'hibuilder'); ?></option></select></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-username"><?php esc_html_e('Username', 'hibuilder'); ?></label><input id="hibuilder-smtp-username" name="hibuilder_smtp_username" type="text" autocomplete="off" value="<?php echo esc_attr($smtp_settings['username']); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-password"><?php esc_html_e('Password', 'hibuilder'); ?></label><input id="hibuilder-smtp-password" name="hibuilder_smtp_password" type="password" autocomplete="new-password" value="" placeholder="<?php echo esc_attr($smtp_settings['password'] !== '' ? __('Saved — enter a new password to replace', 'hibuilder') : __('SMTP password', 'hibuilder')); ?>"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-scope"><?php esc_html_e('Apply SMTP to', 'hibuilder'); ?></label><select id="hibuilder-smtp-scope" name="hibuilder_smtp_scope"><option value="hibuilder" <?php selected($smtp_settings['scope'], 'hibuilder'); ?>><?php esc_html_e('HiBuilder forms only', 'hibuilder'); ?></option><option value="all" <?php selected($smtp_settings['scope'], 'all'); ?>><?php esc_html_e('All WordPress emails', 'hibuilder'); ?></option></select></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-from-email"><?php esc_html_e('From Email', 'hibuilder'); ?></label><input id="hibuilder-smtp-from-email" name="hibuilder_smtp_from_email" type="email" value="<?php echo esc_attr($smtp_settings['from_email']); ?>" placeholder="no-reply@example.com"></div>
      <div class="hibuilder-settings__field"><label for="hibuilder-smtp-from-name"><?php esc_html_e('From Name', 'hibuilder'); ?></label><input id="hibuilder-smtp-from-name" name="hibuilder_smtp_from_name" type="text" value="<?php echo esc_attr($smtp_settings['from_name']); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>"></div>
     </div>
     <p class="hibuilder-settings__smtp-warning"><span class="dashicons dashicons-warning" aria-hidden="true"></span><span><?php esc_html_e('Do not use “All WordPress emails” when another SMTP plugin is already managing site-wide email delivery. HiBuilder detects several common SMTP plugins and avoids overriding them.', 'hibuilder'); ?></span></p>
     <div class="hibuilder-settings__smtp-options"><label class="hibuilder-settings__toggle"><input name="hibuilder_smtp_auth" type="checkbox" value="1" <?php checked($smtp_settings['auth'], '1'); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Use SMTP authentication', 'hibuilder'); ?></strong></label><label class="hibuilder-settings__toggle"><input name="hibuilder_smtp_force_from" type="checkbox" value="1" <?php checked($smtp_settings['force_from'], '1'); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Force the saved From address', 'hibuilder'); ?></strong></label></div>
     <p class="hibuilder-settings__fine-print"><?php esc_html_e('Save your settings before sending a test. For Gmail or Microsoft 365, use an app password or a dedicated SMTP provider; OAuth is not included.', 'hibuilder'); ?></p>
     <?php if($smtp_settings['enabled'] === '1' && $smtp_conflict === ''): ?><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=hibuilder_smtp_test'), 'hibuilder_smtp_test')); ?>"><?php esc_html_e('Send test email to administrator', 'hibuilder'); ?></a><?php else: ?><button class="button" type="button" disabled><?php esc_html_e('Save and enable SMTP to send a test', 'hibuilder'); ?></button><?php endif; ?>
     </fieldset>
    </section>
    <div class="hibuilder-settings__optimization-row">
     <section class="hibuilder-settings__card hibuilder-settings__performance">
      <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span></div>
      <span class="hibuilder-settings__badge"><?php esc_html_e('PERFORMANCE', 'hibuilder'); ?></span>
      <h3><?php esc_html_e('Lightweight asset loading', 'hibuilder'); ?></h3>
      <p><?php esc_html_e('Avoid loading HiBuilder frontend CSS and JavaScript on pages that do not use a HiBuilder layout, global template, header, footer, or shortcode. HiBuilder scripts are also deferred where supported.', 'hibuilder'); ?></p>
      <label class="hibuilder-settings__toggle"><input name="hibuilder_performance_mode" type="checkbox" value="1" <?php checked($performance_mode_enabled); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable performance optimization', 'hibuilder'); ?></strong></label>
      <p class="hibuilder-settings__fine-print"><?php esc_html_e('Recommended. Clear any page cache after changing this setting and check pages that embed HiBuilder templates through third-party shortcodes.', 'hibuilder'); ?></p>
     </section>
     <section class="hibuilder-settings__card hibuilder-settings__webp">
      <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></div>
      <span class="hibuilder-settings__badge"><?php esc_html_e('IMAGE OPTIMIZATION', 'hibuilder'); ?></span>
      <h3><?php esc_html_e('Convert Uploads to WebP', 'hibuilder'); ?></h3>
      <p><?php esc_html_e('Automatically convert newly uploaded JPG, JPEG, and PNG images to WebP for smaller file sizes and faster page loading.', 'hibuilder'); ?></p>
      <label class="hibuilder-settings__toggle"><input name="hibuilder_convert_uploads_to_webp" type="checkbox" value="1" <?php checked($convert_uploads_to_webp); ?> <?php disabled(!$webp_supported); ?>><span aria-hidden="true"></span><strong><?php esc_html_e('Enable WebP conversion', 'hibuilder'); ?></strong></label>
      <?php if($webp_supported): ?><p class="hibuilder-settings__fine-print"><?php esc_html_e('Applies to new uploads from the HiBuilder media picker and the WordPress Media Library. Existing images are unchanged.', 'hibuilder'); ?></p><?php else: ?><p class="hibuilder-settings__fine-print"><?php esc_html_e('WebP conversion is unavailable because this server does not have a compatible WordPress image editor.', 'hibuilder'); ?></p><?php endif; ?>
     </section>
    </div>
   </div>
   <div class="hibuilder-settings__footer"><p><?php esc_html_e('Your settings are saved securely in WordPress.', 'hibuilder'); ?></p><?php submit_button(__('Save settings', 'hibuilder'), 'primary', 'submit', false); ?></div>
  </form>
 </div>
 <?php
}

add_action('add_meta_boxes_hibuilder_template', function(){
 add_meta_box('hibuilder-template-settings', __('Template Settings', 'hibuilder'), function($post){
   wp_nonce_field('hibuilder_save_template_settings', 'hibuilder_template_nonce');
   $saved_type = get_post_meta($post->ID, HIBUILDER_TEMPLATE_TYPE_META_KEY, true);
   $is_new_popup = $post->post_status === 'auto-draft' && function_exists('hibuilder_is_popup_admin_screen') && hibuilder_is_popup_admin_screen();
   $type = $is_new_popup ? 'popup' : ($saved_type ?: 'header');
   $saved_active = get_post_meta($post->ID, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true);
   $active = $is_new_popup ? false : $saved_active !== '0';
   ?>
   <?php if($type === 'popup'): ?>
   <p><strong><?php esc_html_e('Template type', 'hibuilder'); ?></strong></p>
   <input id="hibuilder-template-type" type="hidden" name="hibuilder_template_type" value="popup">
   <p class="widefat" style="box-sizing:border-box;margin-top:0;padding:8px 10px;border:1px solid #8c8f94;border-radius:3px;background:#f6f7f7;"><?php esc_html_e('Popup', 'hibuilder'); ?></p>
   <?php else: ?>
   <p><label for="hibuilder-template-type"><strong><?php esc_html_e('Template type', 'hibuilder'); ?></strong></label></p>
   <select id="hibuilder-template-type" name="hibuilder_template_type" class="widefat">
     <option value="header" <?php selected($type, 'header'); ?>><?php esc_html_e('Header', 'hibuilder'); ?></option>
     <option value="footer" <?php selected($type, 'footer'); ?>><?php esc_html_e('Footer', 'hibuilder'); ?></option>
   </select>
   <?php endif; ?>
   <p><label><input name="hibuilder_template_active" type="checkbox" value="1" <?php checked($active); ?>> <?php esc_html_e('Enable this template', 'hibuilder'); ?></label></p>
   <?php
 }, 'hibuilder_template', 'side', 'high');
});

add_action('save_post_hibuilder_template', function($post_id){
 if(!isset($_POST['hibuilder_template_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hibuilder_template_nonce'])), 'hibuilder_save_template_settings')) return;
 if(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
 if(!current_user_can('edit_post', $post_id)) return;

 $type = sanitize_key(wp_unslash($_POST['hibuilder_template_type'] ?? 'header'));
 $type = in_array($type, ['header', 'footer', 'popup'], true) ? $type : 'header';
 update_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, $type);
 update_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, isset($_POST['hibuilder_template_active']) ? '1' : '0');
});

add_filter('manage_hibuilder_template_posts_columns', function($columns){
 return ['cb' => $columns['cb'], 'title' => __('Template', 'hibuilder'), 'hibuilder_type' => __('Type', 'hibuilder'), 'hibuilder_condition' => __('Display on', 'hibuilder'), 'hibuilder_status' => __('Status', 'hibuilder'), 'date' => $columns['date']];
});

add_filter('post_updated_messages', function($messages){
 global $post;
 if(!$post || $post->post_type !== 'hibuilder_template') return $messages;
 $type = get_post_meta($post->ID, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'footer' ? 'footer' : 'header';
 $updated = $type === 'footer' ? __('Footer updated.', 'hibuilder') : __('Header updated.', 'hibuilder');
 $published = $type === 'footer' ? __('Footer published.', 'hibuilder') : __('Header published.', 'hibuilder');
 $saved = $type === 'footer' ? __('Footer saved.', 'hibuilder') : __('Header saved.', 'hibuilder');
 $submitted = $type === 'footer' ? __('Footer submitted.', 'hibuilder') : __('Header submitted.', 'hibuilder');
 $draft_updated = $type === 'footer' ? __('Footer draft updated.', 'hibuilder') : __('Header draft updated.', 'hibuilder');
 $view_text = $type === 'footer' ? __('View footer', 'hibuilder') : __('View header', 'hibuilder');
 $view_link = ' <a href="'.esc_url(hibuilder_get_view_url($post->ID)).'">'.esc_html($view_text).'</a>';
 $messages['hibuilder_template'] = array_replace($messages['hibuilder_template'] ?? [], [
   1 => esc_html($updated).$view_link,
   4 => esc_html($updated),
   6 => esc_html($published).$view_link,
   7 => esc_html($saved),
   8 => esc_html($submitted),
   10 => esc_html($draft_updated).$view_link,
 ]);
 return $messages;
});

add_action('manage_hibuilder_template_posts_custom_column', function($column, $post_id){
 if($column === 'hibuilder_type'){
   $type = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'header';
   echo '<span class="hibuilder-admin-badge hibuilder-admin-badge--'.esc_attr($type).'">'.esc_html(ucfirst($type)).'</span>';
 }
 if($column === 'hibuilder_condition'){
   $labels = ['all' => __('Entire website', 'hibuilder'), 'front' => __('Homepage', 'hibuilder'), 'singular' => __('Posts and pages', 'hibuilder'), 'archive' => __('Archives and search', 'hibuilder'), 'specific' => __('Selected IDs', 'hibuilder')];
   $condition = get_post_meta($post_id, HIBUILDER_TEMPLATE_CONDITION_META_KEY, true) ?: 'all';
   echo esc_html($labels[$condition] ?? $condition);
 }
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list-table screen context; no data is changed.
 if($column === 'hibuilder_status' && sanitize_key(wp_unslash($_GET['hibuilder_type'] ?? '')) !== 'popup'){
   $enabled = get_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) !== '0';
   echo '<span class="hibuilder-admin-status '.($enabled ? 'is-enabled' : 'is-disabled').'">'.($enabled ? esc_html__('Enabled', 'hibuilder') : esc_html__('Disabled', 'hibuilder')).'</span>';
 }
}, 10, 2);

function hibuilder_get_publish_and_build_url($post_id){
 return html_entity_decode(wp_nonce_url(
   add_query_arg([
     'action' => 'hibuilder_publish_and_build',
     'post_id' => absint($post_id),
   ], admin_url('admin-post.php')),
   'hibuilder_publish_and_build_'.$post_id
 ), ENT_QUOTES, 'UTF-8');
}

function hibuilder_get_return_to_wordpress_url($post_id){
 return html_entity_decode(wp_nonce_url(add_query_arg([
   'action' => 'hibuilder_return_to_wordpress',
   'post_id' => absint($post_id),
 ], admin_url('admin-post.php')), 'hibuilder_return_to_wordpress_'.$post_id), ENT_QUOTES, 'UTF-8');
}

function hibuilder_get_backup_action_url($post_id, $operation){
 $operation = $operation === 'delete' ? 'delete' : 'restore';
 return html_entity_decode(wp_nonce_url(add_query_arg([
   'action' => 'hibuilder_'.$operation.'_backup',
   'post_id' => absint($post_id),
 ], admin_url('admin-post.php')), 'hibuilder_'.$operation.'_backup_'.$post_id), ENT_QUOTES, 'UTF-8');
}

function hibuilder_has_layout_backup($post_id){
 return metadata_exists('post', $post_id, HIBUILDER_LAYOUT_BACKUP_META_KEY);
}

function hibuilder_portable_post_content($layout){
 $content = hibuilder_apply_saved_column_styles(wp_kses((string) $layout, hibuilder_allowed_html()));
 $content = preg_replace_callback('/<div\b([^>]*)class=(["\'])([^"\']*\bhb-shortcode\b[^"\']*)\2([^>]*)>.*?<\/div>/is', function($matches){
   $attributes = $matches[1].' '.$matches[4];
   if(!preg_match('/\bdata-hb-shortcode=(["\'])(.*?)\1/is', $attributes, $shortcode_match)) return '';
   return html_entity_decode($shortcode_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
 }, $content);
 foreach(['hb-cart-placeholder' => '[woocommerce_cart]', 'hb-checkout-placeholder' => '[woocommerce_checkout]', 'hb-account-placeholder' => '[woocommerce_my_account]'] as $class => $shortcode){
   $content = preg_replace('/<div\b[^>]*class=(["\'])[^"\']*\b'.preg_quote($class, '/').'\b[^"\']*\1[^>]*>.*?<\/div>/is', $shortcode, $content);
 }
 $content = preg_replace('/\scontenteditable=(["\']).*?\1/i', '', $content);
 $content = preg_replace('/<button\b[^>]*class=(["\'])[^"\']*\bhb-(?:settings|delete|image-edit)-trigger\b[^"\']*\1[^>]*>.*?<\/button>/is', '', $content);
 return wp_kses($content, hibuilder_allowed_html());
}

add_action('admin_post_hibuilder_return_to_wordpress', function(){
 $post_id = absint($_GET['post_id'] ?? 0);
 check_admin_referer('hibuilder_return_to_wordpress_'.$post_id);
 if(!$post_id || !current_user_can('edit_post', $post_id) || !metadata_exists('post', $post_id, HIBUILDER_LAYOUT_META_KEY)){
   wp_die(esc_html__('You are not allowed to return this page to the WordPress editor.', 'hibuilder'), 403);
 }
 $layout = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
 $settings = get_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY, true);
 update_post_meta($post_id, HIBUILDER_LAYOUT_BACKUP_META_KEY, $layout);
 update_post_meta($post_id, HIBUILDER_SETTINGS_BACKUP_META_KEY, is_array($settings) ? $settings : []);
 $result = wp_update_post(['ID' => $post_id, 'post_content' => wp_slash(hibuilder_portable_post_content($layout))], true);
 if(is_wp_error($result)) wp_die(esc_html($result->get_error_message()), 500);
 delete_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY);
 delete_post_meta($post_id, HIBUILDER_GENERATED_CSS_META_KEY);
 delete_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY);
 wp_safe_redirect(add_query_arg('hibuilder_returned', '1', get_edit_post_link($post_id, 'url')));
 exit;
});

add_action('admin_post_hibuilder_restore_backup', function(){
 $post_id = absint($_GET['post_id'] ?? 0);
 check_admin_referer('hibuilder_restore_backup_'.$post_id);
 if(!$post_id || !current_user_can('edit_post', $post_id) || !hibuilder_has_layout_backup($post_id)) wp_die(esc_html__('No HiBuilder backup is available for this page.', 'hibuilder'), 404);
 $restored_layout = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_BACKUP_META_KEY, true);
 update_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, $restored_layout);
 hibuilder_generate_and_cache_layout_css($post_id, $restored_layout);
 $settings = get_post_meta($post_id, HIBUILDER_SETTINGS_BACKUP_META_KEY, true);
 if(is_array($settings)) update_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY, $settings);
 wp_safe_redirect(hibuilder_get_builder_url($post_id));
 exit;
});

add_action('admin_post_hibuilder_delete_backup', function(){
 $post_id = absint($_GET['post_id'] ?? 0);
 check_admin_referer('hibuilder_delete_backup_'.$post_id);
 if(!$post_id || !current_user_can('edit_post', $post_id)) wp_die(esc_html__('You are not allowed to delete this HiBuilder backup.', 'hibuilder'), 403);
 delete_post_meta($post_id, HIBUILDER_LAYOUT_BACKUP_META_KEY);
 delete_post_meta($post_id, HIBUILDER_SETTINGS_BACKUP_META_KEY);
 wp_safe_redirect(add_query_arg('hibuilder_backup_deleted', '1', get_edit_post_link($post_id, 'url')));
 exit;
});

add_action('admin_post_hibuilder_publish_and_build', function(){
 $post_id = absint($_GET['post_id'] ?? 0);
 check_admin_referer('hibuilder_publish_and_build_'.$post_id);
 $post_type = get_post_type($post_id);
 $is_template = in_array($post_type, ['hibuilder_template', 'hibuilder_global'], true);
 $is_new_content = in_array($post_type, ['page', 'post'], true) && in_array(get_post_status($post_id), ['auto-draft', 'draft'], true);
 if(!$post_id || (!$is_template && !$is_new_content) || !current_user_can('edit_post', $post_id) || ($is_template && !current_user_can('publish_pages'))){
   wp_die(esc_html__('You are not allowed to prepare this item for HiBuilder.', 'hibuilder'), 403);
 }

 $title = sanitize_text_field(wp_unslash($_GET['template_title'] ?? ''));
 $saved_template_type = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true);
 $type = sanitize_key(wp_unslash($_GET['template_type'] ?? $saved_template_type ?: 'header'));
 $condition = sanitize_key(wp_unslash($_GET['template_condition'] ?? 'all'));
 $type = in_array($type, ['header', 'footer', 'popup'], true) ? $type : 'header';
 $condition = in_array($condition, ['all', 'front', 'singular', 'archive', 'specific'], true) ? $condition : 'all';
 $targets_raw = sanitize_text_field(wp_unslash($_GET['template_targets'] ?? ''));
 $targets = array_values(array_unique(array_filter(array_map('absint', preg_split('/\s*,\s*/', $targets_raw)))));
 if($title === ''){
   $saved_title = sanitize_text_field((string) get_post_field('post_title', $post_id, 'raw'));
   $title = $saved_title !== '' && $saved_title !== 'Auto Draft' ? $saved_title : __('Untitled', 'hibuilder');
 }
 $result = wp_update_post([
   'ID' => $post_id,
   'post_title' => $title,
   'post_status' => $is_template ? 'publish' : 'draft',
 ], true);
 if(is_wp_error($result)) wp_die(esc_html($result->get_error_message()), 500);
 if($is_new_content){
   // A new Gutenberg page can reach this action while its template is still
   // "Default". HiBuilder needs its own canvas before the frontend builder
   // route is loaded, otherwise the active theme may omit or constrain the
   // editor canvas. Preserve any template the user explicitly selected, but
   // safely prepare untouched pages with the full-width HiCanvas template.
   if($post_type === 'page' && hibuilder_get_page_template_slug($post_id) === 'default'){
     update_post_meta($post_id, '_wp_page_template', HIBUILDER_CANVAS_FULL_TEMPLATE);
   }
   wp_safe_redirect(hibuilder_get_builder_url($post_id));
   exit;
 }
 if(get_post_type($post_id) === 'hibuilder_global'){
   $settings['page_template'] = hibuilder_get_page_template_slug($post_id);
   $global_type = sanitize_key(wp_unslash($_GET['template_type'] ?? 'single_post'));
   $global_active = sanitize_text_field(wp_unslash($_GET['global_active'] ?? '0')) === '1';
   hibuilder_save_global_settings($post_id, $global_type, $global_active);
   wp_safe_redirect(hibuilder_get_builder_url($post_id));
   exit;
 }
 update_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, $type);
 update_post_meta($post_id, HIBUILDER_TEMPLATE_CONDITION_META_KEY, $condition);
 update_post_meta($post_id, HIBUILDER_TEMPLATE_TARGETS_META_KEY, implode(',', $targets));
 update_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, '1');

 wp_safe_redirect(hibuilder_get_builder_url($post_id));
 exit;
});

function hibuilder_sanitize_color($color){
 $color = trim(sanitize_text_field((string) $color));
 if(preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color)){
   return $color;
 }
 if(preg_match('/^rgba?\(\s*(?:\d{1,3}\s*,\s*){2}\d{1,3}(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)$/i', $color)){
   return $color;
 }
 return '';
}

function hibuilder_google_fonts(){
 $fallback = [
   'Roboto',
   'Open Sans',
   'Lato',
   'Montserrat',
   'Poppins',
   'Oswald',
   'Raleway',
   'Merriweather',
   'Playfair Display',
   'Source Sans 3',
   'Nunito',
   'Inter',
 ];

 $cached = get_transient('hibuilder_google_font_families');
 if(is_array($cached) && !empty($cached)){
   return $cached;
 }

 if((string) get_option('hibuilder_enable_google_fonts', '1') !== '1'){
   return $fallback;
 }

 $response = wp_remote_get('https://fonts.google.com/metadata/fonts', [
   'timeout' => 5,
   'redirection' => 2,
 ]);
 if(is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200){
   return $fallback;
 }

 $body = preg_replace('/^\)\]\}\'\s*/', '', wp_remote_retrieve_body($response));
 $metadata = json_decode($body, true);
 if(!is_array($metadata) || empty($metadata['familyMetadataList'])){
   return $fallback;
 }

 $fonts = [];
 foreach($metadata['familyMetadataList'] as $font){
   if(!empty($font['family'])){
     $fonts[] = sanitize_text_field($font['family']);
   }
 }
 $fonts = array_values(array_unique(array_filter($fonts)));
 natcasesort($fonts);
 $fonts = array_values($fonts);
 if(empty($fonts)){
   return $fallback;
 }

 set_transient('hibuilder_google_font_families', $fonts, WEEK_IN_SECONDS);
 return $fonts;
}

function hibuilder_google_fonts_url($fonts = []){
 $fonts = array_values(array_unique(array_filter(array_map('sanitize_text_field', (array) $fonts))));
 if(empty($fonts)){
   return '';
 }
 $families = array_map(function($font){
   return str_replace(' ', '+', $font);
 }, $fonts);

 return 'https://fonts.googleapis.com/css2?family='.implode('&family=', $families).'&display=swap';
}

function hibuilder_layout_google_fonts($post_id){
 $layout = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
 if($layout === '' || !preg_match_all('/data-hb-(?:font-family|account-style-(?:heading|headers|items|totals|button)-font-family|image-hover-font-family|list-(?:heading|content)-font-family|review-(?:name|title)-font-family|menu-button-font-family|banner-(?:title|text|button)-font-family|logo-(?:title|tagline)-font-family|cart-icon-count-font-family|countdown-(?:number|label)-font-family|marquee-font-family|before-after-label-font-family)=(["\'])(.*?)\1/i', $layout, $matches)){
   return [];
 }

 return array_values(array_unique(array_filter(array_map(function($font){
   return sanitize_text_field(html_entity_decode($font, ENT_QUOTES, 'UTF-8'));
 }, $matches[2]))));
}

function hibuilder_icon($name){
 $icons = [
   'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
   'save' => '<path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/>',
   'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
   'heading' => '<path d="M4 12h8"/><path d="M4 18V6"/><path d="M12 18V6"/><path d="m17 12 3-2v8"/>',
   'type' => '<polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/>',
   'button' => '<rect x="3" y="7" width="18" height="10" rx="2"/><path d="M8 12h8"/>',
   'trophy' => '<path d="M8 3h8v6a4 4 0 0 1-8 0V3Z"/><path d="M8 5H4v3a4 4 0 0 0 4 4"/><path d="M16 5h4v3a4 4 0 0 1-4 4"/><path d="M12 13v5"/><path d="M9 21h6"/><path d="M10 18h4a2 2 0 0 1 2 2v1H8v-1a2 2 0 0 1 2-2Z"/>',
   'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
   'code' => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
   'columns' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="M15 3v18"/>',
   'structure' => '<path d="M4 5h4v4H4z"/><path d="M16 3h4v4h-4z"/><path d="M16 17h4v4h-4z"/><path d="M8 7h3a3 3 0 0 1 3 3v7a2 2 0 0 0 2 2"/><path d="M14 11h3a2 2 0 0 0 2-2V7"/>',
   'desktop' => '<rect width="20" height="14" x="2" y="3" rx="2"/><line x1="8" x2="16" y1="21" y2="21"/><line x1="12" x2="12" y1="17" y2="21"/>',
   'laptop' => '<path d="M20 16V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v10"/><path d="M2 20h20"/>',
   'tablet' => '<rect width="16" height="20" x="4" y="2" rx="2" ry="2"/><line x1="12" x2="12.01" y1="18" y2="18"/>',
   'mobile' => '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>',
   'slider' => '<rect x="4" y="7" width="16" height="10" rx="2"/><path d="M8 3v18"/><path d="M16 3v18"/>',
   'gallery-horizontal' => '<path d="M2 3v18"/><rect width="12" height="18" x="6" y="3" rx="2"/><path d="M22 3v18"/>',
   'gallery-thumbnails' => '<rect width="18" height="14" x="3" y="3" rx="2"/><path d="M4 21h1"/><path d="M9 21h1"/><path d="M14 21h1"/><path d="M19 21h1"/>',
   'posts' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10"/><path d="M7 12h10"/><path d="M7 16h6"/>',
   'shopping-bag' => '<path d="m3 6 3-4h12l3 4v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM3 6h18M16 10a4 4 0 0 1-8 0"/>',
   'shopping-cart' => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 2-1.58L22 6H5.12"/>',
   'shirt' => '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.31l.58 3.47a1 1 0 0 0 .99.76H6v10a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.76l.58-3.47a2 2 0 0 0-1.34-2.31Z"/>',
   'handbag' => '<path d="M6 8V6a6 6 0 0 1 12 0v2"/><path d="M4 8h16l2 12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2Z"/>',
   'shopping-cart-plus' => '<path d="M1 3h2a1 1 0 0 1 1 1l2.4 12a2 2 0 0 0 2 1.6H18M4.5 6H11M6 14h13a2 2 0 0 0 2-1.6l.4-2.4M16 6h6M19 3v6"/><circle cx="8" cy="20" r="2"/><circle cx="18" cy="20" r="2"/>',
   'store' => '<path d="m2 7 3.2-4.3A2 2 0 0 1 6.8 2h10.4a2 2 0 0 1 1.6.7L22 7"/><path d="M2 7a3 3 0 0 0 5 4 3 3 0 0 0 5 0 3 3 0 0 0 5 0 3 3 0 0 0 5-4M4 11v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9M9 22v-6a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v6"/>',
   'package' => '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>',
   'shopping-basket' => '<path d="m5 10 4-7m10 7-4-7M2 10h20M3.5 10l1.6 7.6A3 3 0 0 0 8 20h8a3 3 0 0 0 2.9-2.4l1.6-7.6M4.5 15.5h15M9 10l1 10m5-10-1 10"/>',
   'form' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 8h10"/><path d="M7 12h6"/><path d="M7 16h4"/><path d="M15 15h3"/><path d="M16.5 13.5v3"/>',
   'list' => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
   'menu' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M7 12h.01M12 12h.01M17 12h.01"/>',
   'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
   'database-search' => '<ellipse cx="10" cy="5" rx="7" ry="3"/><path d="M3 5v6c0 1.7 3.1 3 7 3h1"/><path d="M3 11v5c0 1.7 3.1 3 7 3"/><circle cx="17" cy="16" r="4"/><path d="m20 19 2 2"/>',
   'map-pin' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
   'video' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3Z"/>',
   'shortcode' => '<path d="M8 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3"/><path d="M16 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="m10 9-2 3 2 3M14 9l2 3-2 3"/>',
   'list-collapse' => '<path d="M10 12h11"/><path d="M10 18h11"/><path d="M10 6h11"/><path d="m3 10 3-3-3-3"/><path d="m3 20 3-3-3-3"/>',
   'social' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4"/><path d="m8.6 13.5 6.8 4"/>',
   'message-square-star' => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h7"/><path d="m18 2 1 2 2 .3-1.5 1.5.4 2.2L18 7l-1.9 1 .4-2.2L15 4.3l2-.3z"/>',
   'image-plus' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.75"/><path d="m3 16 4.5-4.5L17 21"/><path d="m14 15 2-2 5 5"/><path d="M18 11V5"/><path d="m15.5 7.5 2.5-2.5 2.5 2.5"/>',
   'trash' => '<path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="m19 6-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
   'eraser' => '<path d="m7 21-4-4a2 2 0 0 1 0-2.8L14.2 3a2 2 0 0 1 2.8 0l4 4a2 2 0 0 1 0 2.8L9.8 21a2 2 0 0 1-2.8 0Z"/><path d="m6 11 8 8"/><path d="M13 21h8"/>',
   'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
   'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
   'copy' => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
   'arrow-right' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
   'arrow-left' => '<path d="m11 6-6 6 6 6"/><path d="M5 12h14"/>',
   'arrow-down' => '<path d="M12 5v14"/><path d="m19 12-7 7-7-7"/>',
   'arrow-up' => '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
   'arrow-left-right' => '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 13 4 4-4 4"/><path d="M20 17H4"/>',
   'arrow-up-down' => '<path d="m21 16-4 4-4-4"/><path d="M17 20V4"/><path d="m3 8 4-4 4 4"/><path d="M7 4v16"/>',
   'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
   'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
   'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
   'chevron-up' => '<path d="m18 15-6-6-6 6"/>',
 ];

 if(!isset($icons[$name])){
   $lucide = hibuilder_lucide_icon_body($name);
   if($lucide !== '') return '<svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'.$lucide.'</svg>';
   return '';
 }

 return '<svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'.$icons[$name].'</svg>';
}

function hibuilder_lucide_icon_body($name){
 static $data = null;
 $name = sanitize_key($name);
 if($name === '' || $name === 'none') return '';
 if($data === null){
   $path = plugin_dir_path(__FILE__).'assets/icons/lucide.json';
   $data = is_readable($path) ? json_decode((string) file_get_contents($path), true) : [];
   if(!is_array($data)) $data = [];
 }
 if(isset($data['icons'][$name]['body'])) return (string) $data['icons'][$name]['body'];
 if(isset($data['aliases'][$name]['parent']) && isset($data['icons'][$data['aliases'][$name]['parent']]['body'])) return (string) $data['icons'][$data['aliases'][$name]['parent']]['body'];
 return '';
}

function hibuilder_default_page_settings(){
 return [
   'layout' => 'boxed',
   'custom_width' => '',
   'hide_title' => '0',
   'noindex' => '0',
   'meta_title' => '',
   'meta_description' => '',
   'custom_css' => '',
   'template_width' => 'full',
   'template_position' => 'normal',
   'template_z_index' => '1000',
   'template_transparent' => '0',
   'template_background' => '#ffffff',
    'sidebar_background' => '#f7f8fa',
    'sidebar_background_transparent' => '0',
   'popup_trigger' => 'click',
   'popup_delay' => '5',
   'popup_frequency' => 'always',
   'popup_position' => 'center',
   'popup_animation' => 'fade-up',
   'popup_animation_duration' => '0.7',
   'popup_animation_delay' => '0',
   'popup_width' => '600px',
   'popup_overlay_color' => '#000000',
   'popup_overlay_opacity' => '0.65',
   'popup_close_overlay' => '1',
   'popup_close_escape' => '1',
   'popup_card_background' => '#ffffff',
   'popup_card_border_color' => '#d9e0e7',
   'popup_card_border_width' => '0',
   'popup_card_radius' => '8',
   'popup_card_shadow' => 'large',
   'popup_card_padding' => '0',
   'popup_close_size' => '36',
   'popup_close_color' => '#172550',
   'popup_close_background' => '#ffffff',
   'popup_close_hover_color' => '#ffffff',
   'popup_close_hover_background' => '#17345b',
   'popup_close_radius' => '50',
   'popup_close_position' => 'inside',
   'schema_enabled' => '0',
   'schema' => '',
 ];
}

function hibuilder_sanitize_custom_css($css){
 $css = trim(wp_strip_all_tags((string) $css));
 $css = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $css);
 $css = preg_replace('/@(?:import|charset|namespace)\b[^;]*;?/i', '', $css);
 $css = preg_replace('/(?:expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding\s*:)/i', '', $css);
 return substr($css, 0, 50000);
}

function hibuilder_normalize_schema_input($schema){
 $schema = trim((string) $schema);
 if($schema === '') return '';

 if(preg_match('/^<script\b([^>]*)>([\s\S]*)<\/script>\s*$/i', $schema, $matches)){
   $attributes = $matches[1];
   if(!preg_match('/\btype\s*=\s*(["\'])application\/ld\+json\1/i', $attributes)){
     return $schema;
   }
   $schema = trim($matches[2]);
 }

 return $schema;
}

function hibuilder_sanitize_page_settings($settings){
 $settings = is_array($settings) ? $settings : [];
 $layout = sanitize_key($settings['layout'] ?? 'boxed');
 if(!in_array($layout, ['full', 'boxed', 'custom'], true)){
   $layout = 'boxed';
 }

 $custom_width = sanitize_text_field($settings['custom_width'] ?? '');
 if($custom_width !== '' && !preg_match('/^\d+(?:\.\d+)?(?:px|%|rem|em|vw|vh)$/', $custom_width)){
   $custom_width = '';
 }

 $schema = hibuilder_normalize_schema_input($settings['schema'] ?? '');
 $schema_enabled = array_key_exists('schema_enabled', $settings) ? !empty($settings['schema_enabled']) : $schema !== '';
 if($schema_enabled && $schema !== ''){
   $decoded_schema = json_decode($schema, true);
   $schema = json_last_error() === JSON_ERROR_NONE && is_array($decoded_schema) ? wp_json_encode($decoded_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
 }

 $template_width = sanitize_key($settings['template_width'] ?? 'full');
 $template_position = sanitize_key($settings['template_position'] ?? 'normal');
 $template_width = in_array($template_width, ['full', 'boxed'], true) ? $template_width : 'full';
 $template_position = in_array($template_position, ['normal', 'sticky', 'overlay'], true) ? $template_position : 'normal';
 $template_background = hibuilder_sanitize_color($settings['template_background'] ?? '#ffffff') ?: '#ffffff';
  $sidebar_background = hibuilder_sanitize_color($settings['sidebar_background'] ?? '#f7f8fa') ?: '#f7f8fa';
 $template_z_index = min(999999, max(0, absint($settings['template_z_index'] ?? 1000)));
 $popup_trigger = sanitize_key($settings['popup_trigger'] ?? 'click');
 $popup_trigger = in_array($popup_trigger, ['click', 'load', 'delay'], true) ? $popup_trigger : 'click';
 $popup_frequency = sanitize_key($settings['popup_frequency'] ?? 'always');
 $popup_frequency = in_array($popup_frequency, ['always', 'session', 'day', 'once'], true) ? $popup_frequency : 'always';
 $popup_position = sanitize_key($settings['popup_position'] ?? 'center');
 $popup_position = in_array($popup_position, ['center', 'top', 'bottom', 'left', 'right'], true) ? $popup_position : 'center';
 $popup_animation = sanitize_key($settings['popup_animation'] ?? 'fade-up');
 $popup_animation = in_array($popup_animation, ['fade-in', 'fade-up', 'fade-down', 'fade-left', 'fade-right'], true) ? $popup_animation : 'fade-up';
 $popup_animation_duration = min(10, max(0.1, (float) ($settings['popup_animation_duration'] ?? .7)));
 $popup_animation_delay = min(60, max(0, (float) ($settings['popup_animation_delay'] ?? 0)));
 $popup_width = strtolower(trim(sanitize_text_field($settings['popup_width'] ?? '600px')));
 if(!preg_match('/^\d+(?:\.\d+)?(?:px|%|rem|em|vw)$/', $popup_width)) $popup_width = '600px';
 $popup_delay = min(3600, max(0, (float) ($settings['popup_delay'] ?? 5)));
 $popup_opacity = min(1, max(0, (float) ($settings['popup_overlay_opacity'] ?? .65)));
 $popup_card_shadow = sanitize_key($settings['popup_card_shadow'] ?? 'large');
 $popup_card_shadow = in_array($popup_card_shadow, ['none', 'small', 'medium', 'large'], true) ? $popup_card_shadow : 'large';
 $popup_close_position = sanitize_key($settings['popup_close_position'] ?? 'inside');
 $popup_close_position = in_array($popup_close_position, ['inside', 'outside'], true) ? $popup_close_position : 'inside';

 return [
   'layout' => $layout,
   'custom_width' => $custom_width,
   'hide_title' => !empty($settings['hide_title']) ? '1' : '0',
   'noindex' => !empty($settings['noindex']) ? '1' : '0',
   'meta_title' => sanitize_text_field($settings['meta_title'] ?? ''),
   'meta_description' => sanitize_textarea_field($settings['meta_description'] ?? ''),
   'custom_css' => hibuilder_sanitize_custom_css($settings['custom_css'] ?? ''),
   'template_width' => $template_width,
   'template_position' => $template_position,
   'template_z_index' => (string) $template_z_index,
   'template_transparent' => !empty($settings['template_transparent']) ? '1' : '0',
   'template_background' => $template_background,
    'sidebar_background' => $sidebar_background,
    'sidebar_background_transparent' => !empty($settings['sidebar_background_transparent']) ? '1' : '0',
   'popup_trigger' => $popup_trigger,
   'popup_delay' => (string) $popup_delay,
   'popup_frequency' => $popup_frequency,
   'popup_position' => $popup_position,
   'popup_animation' => $popup_animation,
   'popup_animation_duration' => (string) $popup_animation_duration,
   'popup_animation_delay' => (string) $popup_animation_delay,
   'popup_width' => $popup_width,
   'popup_overlay_color' => hibuilder_sanitize_color($settings['popup_overlay_color'] ?? '#000000') ?: '#000000',
   'popup_overlay_opacity' => (string) $popup_opacity,
   'popup_close_overlay' => !empty($settings['popup_close_overlay']) ? '1' : '0',
   'popup_close_escape' => !empty($settings['popup_close_escape']) ? '1' : '0',
   'popup_card_background' => hibuilder_sanitize_color($settings['popup_card_background'] ?? '#ffffff') ?: '#ffffff',
   'popup_card_border_color' => hibuilder_sanitize_color($settings['popup_card_border_color'] ?? '#d9e0e7') ?: '#d9e0e7',
   'popup_card_border_width' => (string) min(20, max(0, (float) ($settings['popup_card_border_width'] ?? 0))),
   'popup_card_radius' => (string) min(200, max(0, (float) ($settings['popup_card_radius'] ?? 8))),
   'popup_card_shadow' => $popup_card_shadow,
   'popup_card_padding' => (string) min(200, max(0, (float) ($settings['popup_card_padding'] ?? 0))),
   'popup_close_size' => (string) min(100, max(20, (float) ($settings['popup_close_size'] ?? 36))),
   'popup_close_color' => hibuilder_sanitize_color($settings['popup_close_color'] ?? '#172550') ?: '#172550',
   'popup_close_background' => hibuilder_sanitize_color($settings['popup_close_background'] ?? '#ffffff') ?: '#ffffff',
   'popup_close_hover_color' => hibuilder_sanitize_color($settings['popup_close_hover_color'] ?? '#ffffff') ?: '#ffffff',
   'popup_close_hover_background' => hibuilder_sanitize_color($settings['popup_close_hover_background'] ?? '#17345b') ?: '#17345b',
   'popup_close_radius' => (string) min(50, max(0, (float) ($settings['popup_close_radius'] ?? 50))),
   'popup_close_position' => $popup_close_position,
   'schema_enabled' => $schema_enabled ? '1' : '0',
   'schema' => $schema,
 ];
}

/** Return the active SEO integration which owns a post's search metadata. */
function hibuilder_get_seo_provider($post_id){
 $rank_math_active = defined('RANK_MATH_VERSION') || class_exists('RankMath');
 $yoast_active = defined('WPSEO_VERSION') || class_exists('WPSEO_Options');
 $rank_math_has_data = metadata_exists('post', $post_id, 'rank_math_title') || metadata_exists('post', $post_id, 'rank_math_description');
 $yoast_has_data = metadata_exists('post', $post_id, '_yoast_wpseo_title') || metadata_exists('post', $post_id, '_yoast_wpseo_metadesc');

 if($rank_math_active && ($rank_math_has_data || !$yoast_has_data)) $provider = 'rank_math';
 elseif($yoast_active) $provider = 'yoast';
 elseif($rank_math_active) $provider = 'rank_math';
 else $provider = 'hibuilder';

 return sanitize_key(apply_filters('hibuilder_seo_provider', $provider, $post_id));
}

function hibuilder_get_external_seo_value($post_id, $field, $provider = ''){
 $provider = $provider ?: hibuilder_get_seo_provider($post_id);
 $keys = [
   'yoast' => ['title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc'],
   'rank_math' => ['title' => 'rank_math_title', 'description' => 'rank_math_description'],
 ];
 $value = isset($keys[$provider][$field]) ? (string) get_post_meta($post_id, $keys[$provider][$field], true) : '';
 return (string) apply_filters('hibuilder_get_external_seo_value', $value, $post_id, $field, $provider);
}

function hibuilder_expand_seo_value($value, $post_id, $provider){
 if($value === '') return '';
 $post = get_post($post_id);
 if($provider === 'yoast' && function_exists('wpseo_replace_vars') && $post) return (string) wpseo_replace_vars($value, $post);
 if($provider === 'rank_math' && class_exists('RankMath\\Helper') && method_exists('RankMath\\Helper', 'replace_vars')) return (string) \RankMath\Helper::replace_vars($value, $post);
 return $value;
}

function hibuilder_get_effective_seo_values($post_id){
 $settings = hibuilder_get_page_settings($post_id);
 $provider = hibuilder_get_seo_provider($post_id);
 $title = hibuilder_expand_seo_value(hibuilder_get_external_seo_value($post_id, 'title', $provider), $post_id, $provider);
 $description = hibuilder_expand_seo_value(hibuilder_get_external_seo_value($post_id, 'description', $provider), $post_id, $provider);
 if($title === '') $title = $settings['meta_title'];
 if($description === '') $description = $settings['meta_description'];
 if($title === ''){
   $title = is_singular() && (int) get_queried_object_id() === (int) $post_id ? wp_get_document_title() : get_the_title($post_id);
 }
 if($description === ''){
   $description = get_post_field('post_excerpt', $post_id);
   if($description === '') $description = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $post_id)), 30, '');
 }
 return apply_filters('hibuilder_effective_seo_values', [
   'meta_title' => sanitize_text_field($title),
   'meta_description' => sanitize_textarea_field($description),
   'seo_provider' => $provider,
 ], $post_id);
}

function hibuilder_update_external_seo_value($post_id, $field, $value, $provider){
 $keys = [
   'yoast' => ['title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc'],
   'rank_math' => ['title' => 'rank_math_title', 'description' => 'rank_math_description'],
 ];
 if(isset($keys[$provider][$field])) update_post_meta($post_id, $keys[$provider][$field], $value);
 do_action('hibuilder_update_external_seo_value', $post_id, $field, $value, $provider);
}

add_filter('wp_robots', function($robots){
 if(is_singular()){
   $post_id = hibuilder_get_current_post_id();
   if($post_id && hibuilder_get_page_settings($post_id)['noindex'] === '1'){
     $robots['noindex'] = true;
   }
 }
 return $robots;
});

add_filter('pre_get_document_title', function($title){
 if(!is_singular()) return $title;
 $post_id = hibuilder_get_current_post_id();
 if($post_id && hibuilder_get_seo_provider($post_id) !== 'hibuilder') return $title;
 $meta_title = $post_id ? hibuilder_get_page_settings($post_id)['meta_title'] : '';
 return $meta_title !== '' ? $meta_title : $title;
}, 99);

add_action('wp_head', function(){
 if(!is_singular()) return;
 $post_id = hibuilder_get_current_post_id();
 if(!$post_id) return;
 $settings = hibuilder_get_page_settings($post_id);
 if(hibuilder_get_seo_provider($post_id) === 'hibuilder' && $settings['meta_description'] !== ''){
   echo '<meta name="description" content="'.esc_attr($settings['meta_description']).'">' . "\n";
 }
 if($settings['schema_enabled'] === '1' && $settings['schema'] !== ''){
   $schema = json_decode($settings['schema'], true);
   if(is_array($schema)) echo '<script type="application/ld+json">'.wp_json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).'</script>' . "\n";
 }
}, 20);

function hibuilder_get_page_settings($post_id){
 $settings = get_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY, true);
 return array_merge(hibuilder_default_page_settings(), hibuilder_sanitize_page_settings(is_array($settings) ? $settings : []));
}

function hibuilder_get_builder_page_settings($post_id){
 $settings = hibuilder_get_page_settings($post_id);
 if(!in_array(get_post_type($post_id), ['hibuilder_template', 'hibuilder_global'], true)){
   $settings = array_merge($settings, hibuilder_get_effective_seo_values($post_id));
 }
 if(get_post_type($post_id) === 'hibuilder_global'){
   $settings['global_type'] = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'single_post';
   $settings['template_active'] = get_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) === '1' ? '1' : '0';
    $settings['page_template'] = hibuilder_get_page_template_slug($post_id);
   return $settings;
 }
 if(get_post_type($post_id) === 'page'){
   $settings['page_template'] = hibuilder_get_page_template_slug($post_id);
   return $settings;
 }
 if(get_post_type($post_id) !== 'hibuilder_template') return $settings;
 $settings['template_type'] = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'header';
 $settings['template_condition'] = get_post_meta($post_id, HIBUILDER_TEMPLATE_CONDITION_META_KEY, true) ?: 'all';
 $settings['template_targets'] = get_post_meta($post_id, HIBUILDER_TEMPLATE_TARGETS_META_KEY, true);
 $settings['template_active'] = get_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) !== '0' ? '1' : '0';
 return $settings;
}

function hibuilder_page_layout_classes($post_id){
 $settings = hibuilder_get_page_settings($post_id);
 return trim('hibuilder-layout hibuilder-page-'.$post_id.' hibuilder-page-layout-'.$settings['layout']);
}

function hibuilder_page_settings_css($post_id){
 $settings = hibuilder_get_page_settings($post_id);
 $css = '';
 if($settings['layout'] === 'custom' && $settings['custom_width'] !== ''){
   $css .= '.hibuilder-page-'.$post_id.'{width:min(100%,'.$settings['custom_width'].')!important;max-width:'.$settings['custom_width'].'!important;margin-left:auto!important;margin-right:auto!important;}';
 }
 if($settings['hide_title'] === '1') $css .= "\n".hibuilder_hide_title_css();
 if($settings['custom_css'] !== '') $css .= "\n".$settings['custom_css'];
 return $css;
}

function hibuilder_hide_title_css(){
 return 'body.hibuilder-hide-title .entry-title,body.hibuilder-hide-title .page-title,body.hibuilder-hide-title .post-title,body.hibuilder-hide-title .wp-block-post-title,body.hibuilder-hide-title main>h1:first-child,body.hibuilder-hide-title article>h1:first-child,body.hibuilder-hide-title .hi-content>h1:first-child,body.hibuilder-hide-title .entry-content>h1:first-child{display:none!important;}';
}

add_filter('safe_style_css', function($styles){
 return array_unique(array_merge($styles, [
   'background',
   'background-color',
   'background-image',
   'background-position',
   'background-repeat',
   'background-size',
   'border-color',
   'border-radius',
   'border-style',
   'border-width',
   'box-shadow',
   'color',
    'display',
    'flex',
    'flex-direction',
    '--hb-column-weight',
    '--hb-column-flex',
   '--hb-before-after-position',
   '--hb-before-after-width',
   '--hb-before-after-height',
   '--hb-before-after-fit',
   '--hb-before-after-label-color',
   '--hb-before-after-label-background',
   '--hb-before-after-label-font-family',
   '--hb-before-after-label-font-size',
   '--hb-before-after-label-font-weight',
   '--hb-before-after-label-line-height',
   '--hb-before-after-divider-color',
   '--hb-before-after-divider-width',
   '--hb-before-after-handle-color',
   '--hb-before-after-handle-background',
   '--hb-before-after-radius',
   '--hb-before-after-overlay-color',
   '--hb-before-after-overlay-opacity',
   'font-family',
   'font-size',
   'font-style',
   'font-weight',
   'filter',
    'gap',
    'column-gap',
    'row-gap',
    'justify-content',
   'align-items',
   '--hb-button-hover-text',
   '--hb-button-hover-background',
   '--hb-button-icon-color',
   '--hb-button-icon-hover-color',
   '--hb-button-icon-size',
   '--hb-button-icon-gap',
   '--hb-icon-color',
   '--hb-icon-size',
   '--hb-icon-padding',
   '--hb-icon-align',
   '--hb-accordion-heading-text-color',
   '--hb-accordion-heading-text-font-family',
   '--hb-accordion-heading-text-font-size',
   '--hb-accordion-heading-text-font-style',
   '--hb-accordion-heading-text-font-weight',
   '--hb-accordion-heading-text-letter-spacing',
   '--hb-accordion-heading-text-line-height',
   '--hb-accordion-heading-text-transform',
   '--hb-accordion-heading-border-style',
   '--hb-accordion-heading-border-width',
   '--hb-accordion-heading-border-color',
   '--hb-accordion-heading-border-radius',
   '--hb-accordion-border-radius',
   '--hb-accordion-radius',
    '--hb-site-logo-width',
    '--hb-site-logo-max-width',
    '--hb-cart-icon-width',
    '--hb-cart-icon-max-width',
    '--hb-cart-icon-color',
    '--hb-cart-icon-hover-color',
     '--hb-cart-icon-background',
     '--hb-cart-icon-hover-background',
     '--hb-cart-count-background',
     '--hb-cart-count-font-family',
     '--hb-cart-count-font-size',
   '--hb-site-logo-title-color',
   '--hb-site-logo-title-align',
   '--hb-site-logo-title-font-family',
   '--hb-site-logo-title-font-size',
   '--hb-site-logo-title-font-style',
   '--hb-site-logo-title-font-weight',
   '--hb-site-logo-title-letter-spacing',
   '--hb-site-logo-title-line-height',
   '--hb-site-logo-title-text-transform',
   '--hb-site-logo-tagline-color',
   '--hb-site-logo-tagline-align',
   '--hb-site-logo-tagline-font-family',
   '--hb-site-logo-tagline-font-size',
   '--hb-site-logo-tagline-font-style',
   '--hb-site-logo-tagline-font-weight',
   '--hb-site-logo-tagline-letter-spacing',
   '--hb-site-logo-tagline-line-height',
   '--hb-site-logo-tagline-text-transform',
   '--hb-banner-height',
   '--hb-banner-content-width',
   '--hb-banner-content-padding',
   '--hb-banner-align',
   '--hb-banner-justify',
   '--hb-banner-items',
   '--hb-banner-content-margin-left',
   '--hb-banner-content-margin-right',
   '--hb-banner-background',
   '--hb-banner-overlay',
   '--hb-banner-overlay-opacity',
   '--hb-banner-title-color',
   '--hb-banner-title-size',
   '--hb-banner-title-weight',
   '--hb-banner-title-letter-spacing',
   '--hb-banner-title-text-transform',
   '--hb-banner-title-font-family',
   '--hb-banner-text-color',
   '--hb-banner-text-size',
   '--hb-banner-text-weight',
   '--hb-banner-text-letter-spacing',
   '--hb-banner-text-font-family',
   '--hb-banner-gap',
   '--hb-banner-button-color',
   '--hb-banner-button-background',
   '--hb-banner-button-radius',
   '--hb-banner-button-padding',
   '--hb-banner-button-font-family',
   '--hb-banner-button-font-size',
   '--hb-banner-button-font-weight',
   '--hb-banner-button-text-transform',
   'letter-spacing',
   'line-height',
   'max-height',
   'min-height',
    'margin',
   'margin-left',
   'margin-right',
   'padding',
   'text-align',
   'text-decoration',
   'text-transform',
   'width',
 ]));
});

function hibuilder_allowed_html(){
 $allowed = wp_kses_allowed_html('post');
 // Builder configuration is explicitly listed below; retired custom CSS data is not accepted.
 foreach($allowed as $tag => $attributes){
   unset($allowed[$tag]['data-*']);
 }

 foreach(['div', 'section', 'nav', 'figure', 'form', 'label', 'input', 'textarea', 'select', 'option', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'h7', 'p', 'span', 'strong', 'em', 'b', 'i', 'u', 'ul', 'ol', 'li', 'br', 'button', 'img', 'a', 'iframe', 'video', 'source'] as $tag){
   if(!isset($allowed[$tag])){
     $allowed[$tag] = [];
   }

   $allowed[$tag]['class'] = true;
   $allowed[$tag]['id'] = true;
   $allowed[$tag]['style'] = true;
   $allowed[$tag]['hidden'] = true;
   $allowed[$tag]['data-type'] = true;
   $allowed[$tag]['data-hb-widget-variant'] = true;
   $allowed[$tag]['data-hb-widget-label'] = true;
   $allowed[$tag]['data-hb-generated-css'] = true;
   $allowed[$tag]['data-hb-text-query'] = true;
   $allowed[$tag]['data-hb-text-source'] = true;
   $allowed[$tag]['data-hb-image-query'] = true;
   $allowed[$tag]['data-hb-button-cart'] = true;
   $allowed[$tag]['data-hb-heading-query'] = true;
   $allowed[$tag]['data-hb-heading-source'] = true;
   $allowed[$tag]['data-hb-breadcrumb-separator'] = true;
   $allowed[$tag]['data-hb-breadcrumb-show-home'] = true;
   $allowed[$tag]['data-hb-breadcrumb-home-label'] = true;
   foreach(['date','expired-message','expiry-action','show-days','show-hours','show-minutes','show-seconds','days-label','hours-label','minutes-label','seconds-label','days-icon','hours-icon','minutes-icon','seconds-icon','shadow-preset','icon-position','background-transparent','box-width-mode','box-width','box-width-unit','min-width','min-width-unit','columns','align','unit-gap','label-gap','number-color','number-background','number-font-family','number-box-width','number-min-width','number-size','number-weight','number-padding','number-radius','number-border-width','number-border-style','number-border-color','number-shadow','label-color','label-font-family','label-size','label-weight','icon-color','icon-size','unit','value'] as $countdown_attr){
     $allowed[$tag]['data-hb-countdown-'.$countdown_attr] = true;
   }
   foreach(['direction','duration','pause','color','background','font-family','font-size','font-weight','gap','padding','radius','border-width','border-style','border-color'] as $marquee_attr){
     $allowed[$tag]['data-hb-marquee-'.$marquee_attr] = true;
   }
   foreach(['before-src','after-src','before-alt','after-alt','before-label','after-label','show-labels','overlay','trigger','orientation','orientation-desktop','orientation-laptop','orientation-tablet','orientation-mobile','live-orientation','position','width','height','fit','label-color','label-background','label-font-family','label-font-size','label-font-weight','label-line-height','divider-color','divider-width','handle-color','handle-background','radius','overlay-color','overlay-opacity'] as $before_after_attr){
     $allowed[$tag]['data-hb-before-after-'.$before_after_attr] = true;
   }
   $allowed[$tag]['data-platform'] = true;
   $allowed[$tag]['data-custom-icon'] = true;
   $allowed[$tag]['data-source'] = true;
   $allowed[$tag]['data-hb-inline-css'] = true;
   foreach(hibuilder_cart_style_fields() as $cart_group){
     foreach($cart_group['fields'] as $cart_key=>$cart_field) $allowed[$tag]['data-hb-cart-style-'.$cart_key] = true;
   }
   foreach(['title', 'gap', 'background', 'color'] as $cart_attr){
     $allowed[$tag]['data-hb-cart-'.$cart_attr] = true;
   }
   foreach(hibuilder_checkout_style_fields() as $checkout_group){
     foreach($checkout_group['fields'] as $checkout_key=>$checkout_field) $allowed[$tag]['data-hb-checkout-style-'.$checkout_key] = true;
   }
   foreach(['title', 'gap', 'background', 'color'] as $checkout_attr){
     $allowed[$tag]['data-hb-checkout-'.$checkout_attr] = true;
   }

   foreach(hibuilder_account_style_fields() as $account_group){
     foreach($account_group['fields'] as $account_key=>$account_field) $allowed[$tag]['data-hb-account-style-'.$account_key] = true;
   }
   foreach(['title', 'gap', 'background', 'color'] as $account_attr){
     $allowed[$tag]['data-hb-account-'.$account_attr] = true;
   }
   $allowed[$tag]['data-hb-layer-name'] = true;
   foreach(['title','text','tag','button-text','button-url','button-new-tab','position','align','content-width','height','image','image-position','image-size','background','overlay','overlay-opacity','content-padding','title-color','title-size','title-weight','title-letter-spacing','title-text-transform','title-font-family','text-color','text-size','text-weight','text-letter-spacing','text-font-family','gap','button-color','button-background','button-radius','button-padding','button-font-family','button-font-size','button-font-weight','button-text-transform'] as $banner_attr){
     $allowed[$tag]['data-hb-banner-'.$banner_attr] = true;
   }
   foreach(hibuilder_responsive_devices() as $banner_device){
     $allowed[$tag]['data-hb-banner-position-'.$banner_device] = true;
     $allowed[$tag]['data-hb-banner-align-'.$banner_device] = true;
   }
   $allowed[$tag]['data-hb-bg-color'] = true;
   $allowed[$tag]['data-hb-bg-transparent'] = true;
   $allowed[$tag]['data-hb-bg-image'] = true;
   foreach(['laptop','tablet','mobile'] as $background_device) $allowed[$tag]['data-hb-bg-image-'.$background_device] = true;
   $allowed[$tag]['data-hb-bg-position'] = true;
   $allowed[$tag]['data-hb-bg-repeat'] = true;
   $allowed[$tag]['data-hb-bg-size'] = true;
    $allowed[$tag]['data-hb-box-shadow'] = true;
    $allowed[$tag]['data-hb-bg-type'] = true;
    $allowed[$tag]['data-hb-bg-video'] = true;
    $allowed[$tag]['data-hb-bg-video-poster'] = true;
    $allowed[$tag]['data-hb-search-icon-color'] = true;
    $allowed[$tag]['data-hb-search-icon-hover-color'] = true;
    $allowed[$tag]['data-hb-search-button-background'] = true;
    $allowed[$tag]['data-hb-search-button-hover-background'] = true;
    $allowed[$tag]['data-hb-search-radius'] = true;
    $allowed[$tag]['data-hb-search-border-width'] = true;
    $allowed[$tag]['data-hb-search-border-style'] = true;
    $allowed[$tag]['data-hb-search-border-color'] = true;
    $allowed[$tag]['data-hb-search-padding'] = true;
    $allowed[$tag]['data-hb-search-margin'] = true;
    $allowed[$tag]['data-hb-search-full-width'] = true;
    $allowed[$tag]['data-hb-search-icon-url'] = true;
    $allowed[$tag]['data-hb-bg-overlay-color'] = true;
    $allowed[$tag]['data-hb-bg-overlay-opacity'] = true;
    $allowed[$tag]['data-hb-bg-overlay-type'] = true;
    $allowed[$tag]['data-hb-bg-overlay-color-two'] = true;
    $allowed[$tag]['data-hb-bg-overlay-direction'] = true;
    $allowed[$tag]['data-hb-bg-overlay-color-one-opacity'] = true;
    $allowed[$tag]['data-hb-bg-overlay-color-two-opacity'] = true;
    $allowed[$tag]['data-hb-particles-color'] = true;
    $allowed[$tag]['data-hb-particles-count'] = true;
    $allowed[$tag]['data-hb-particles-size'] = true;
    $allowed[$tag]['data-hb-particles-speed'] = true;
    $allowed[$tag]['data-hb-particles-links'] = true;
    $allowed[$tag]['data-hb-particles-mouse'] = true;
    $allowed[$tag]['data-hb-flex-direction'] = true;
    $allowed[$tag]['data-hb-column-weight'] = true;
    $allowed[$tag]['data-hb-column-width'] = true;
    $allowed[$tag]['data-hb-column-width-desktop'] = true;
    $allowed[$tag]['data-hb-column-width-laptop'] = true;
    $allowed[$tag]['data-hb-column-width-tablet'] = true;
    $allowed[$tag]['data-hb-column-width-mobile'] = true;
    $allowed[$tag]['data-hb-justify-content'] = true;
    $allowed[$tag]['data-hb-align-items'] = true;
    $allowed[$tag]['data-hb-equal-height'] = true;
    $allowed[$tag]['data-hb-column-gap'] = true;
    $allowed[$tag]['data-hb-columns-layout'] = true;
    foreach(['link-align-desktop','link-align-laptop','link-align-tablet','link-align-mobile','link-align','link-color','link-background','link-hover-color','link-hover-background','link-size','link-padding','link-radius','per-page','page-color','page-background','page-active-color','page-active-background','page-size','page-padding','page-radius','page-gap','page-align'] as $loop_setting) $allowed[$tag]['data-hb-loop-'.$loop_setting] = true;
    foreach(hibuilder_responsive_devices() as $device) foreach(['align','color','background','active-color','active-background','size','padding','radius','gap'] as $property) $allowed[$tag]['data-hb-loop-page-'.$property.'-'.$device] = true;
    foreach(hibuilder_responsive_devices() as $device) $allowed[$tag]['data-hb-post-grid-'.$device] = $allowed[$tag]['data-hb-post-view-'.$device] = true;
    $allowed[$tag]['data-hb-loop-pagination'] = true;
    $allowed[$tag]['data-hb-loop-read-more'] = true;
    foreach(hibuilder_responsive_devices() as $loop_device) $allowed[$tag]['data-hb-loop-columns-'.$loop_device] = true;
    foreach(hibuilder_responsive_devices() as $column_device) $allowed[$tag]['data-hb-column-count-'.$column_device] = true;
    foreach(hibuilder_responsive_devices() as $column_device) $allowed[$tag]['data-hb-column-count-explicit-'.$column_device] = true;
    $allowed[$tag]['data-hb-row-gap'] = true;
    $allowed[$tag]['data-hb-responsive-id'] = true;
    $allowed[$tag]['data-hb-responsive-node'] = true;
    $allowed[$tag]['data-hb-responsive-settings'] = true;
    $allowed[$tag]['data-hb-responsive-styles'] = true;
    $allowed[$tag]['data-hb-visible-desktop'] = true;
    $allowed[$tag]['data-hb-visible-laptop'] = true;
    $allowed[$tag]['data-hb-visible-tablet'] = true;
    $allowed[$tag]['data-hb-visible-mobile'] = true;
    $allowed[$tag]['data-hb-animation'] = true;
    $allowed[$tag]['data-hb-animation-duration'] = true;
    $allowed[$tag]['data-hb-animation-delay'] = true;
    $allowed[$tag]['data-hb-border-radius'] = true;
    $allowed[$tag]['data-hb-border-width'] = true;
    $allowed[$tag]['data-hb-border-style'] = true;
    $allowed[$tag]['data-hb-border-color'] = true;
   $allowed[$tag]['data-hb-button-align'] = true;
   $allowed[$tag]['data-hb-button-stroke-width'] = true;
   $allowed[$tag]['data-hb-button-stroke-style'] = true;
   $allowed[$tag]['data-hb-button-stroke-color'] = true;
   $allowed[$tag]['data-hb-button-icon'] = true;
   $allowed[$tag]['data-hb-button-custom-icon'] = true;
   $allowed[$tag]['data-hb-button-icon-position'] = true;
   $allowed[$tag]['data-hb-button-text-color'] = true;
   $allowed[$tag]['data-hb-button-hover-text'] = true;
   $allowed[$tag]['data-hb-button-hover-background'] = true;
   $allowed[$tag]['data-hb-button-icon-color'] = true;
   $allowed[$tag]['data-hb-button-icon-hover-color'] = true;
   $allowed[$tag]['data-hb-button-icon-size'] = true;
   $allowed[$tag]['data-hb-button-icon-gap'] = true;
   foreach(['name','custom','color','size','padding','align','link','new-tab','nofollow'] as $icon_attr) $allowed[$tag]['data-hb-icon-'.$icon_attr] = true;
   $allowed[$tag]['data-hb-color'] = true;
   $allowed[$tag]['data-hb-font-family'] = true;
   $allowed[$tag]['data-hb-font-size'] = true;
   $allowed[$tag]['data-hb-font-style'] = true;
   $allowed[$tag]['data-hb-font-weight'] = true;
   $allowed[$tag]['data-hb-letter-spacing'] = true;
   $allowed[$tag]['data-hb-map-location'] = true;
   $allowed[$tag]['data-hb-map-zoom'] = true;
   $allowed[$tag]['data-hb-map-height'] = true;
   $allowed[$tag]['data-hb-map-blur'] = true;
   $allowed[$tag]['data-hb-map-brightness'] = true;
   $allowed[$tag]['data-hb-map-contrast'] = true;
   $allowed[$tag]['data-hb-map-saturation'] = true;
   $allowed[$tag]['data-hb-map-hue'] = true;
   foreach(['source','url','autoplay','mute','loop','controls','captions','privacy','lazy','overlay','overlay-image','play-icon','play-icon-style','play-icon-image','play-icon-size','play-icon-color','play-icon-background','play-icon-background-transparent','play-icon-radius','play-icon-stroke-width','play-icon-stroke-color','lightbox','lightbox-overlay-color','lightbox-overlay-opacity'] as $video_attr){
     $allowed[$tag]['data-hb-video-'.$video_attr] = true;
   }
   if($tag === 'iframe'){
     $allowed[$tag]['src'] = true;
     $allowed[$tag]['title'] = true;
     $allowed[$tag]['loading'] = true;
     $allowed[$tag]['referrerpolicy'] = true;
     $allowed[$tag]['allowfullscreen'] = true;
     $allowed[$tag]['allow'] = true;
   }
   if($tag === 'video' || $tag === 'source'){
     foreach(['src','poster','preload','controls','autoplay','muted','loop','playsinline','type'] as $media_attr){
       $allowed[$tag][$media_attr] = true;
     }
   }
   $allowed[$tag]['data-hb-link-color'] = true;
   $allowed[$tag]['data-hb-line-height'] = true;
   $allowed[$tag]['data-hb-max-height'] = true;
   $allowed[$tag]['data-hb-min-height'] = true;
   $allowed[$tag]['data-hb-width'] = true;
   $allowed[$tag]['data-hb-shortcode'] = true;
   $allowed[$tag]['data-hb-accordion-multiple'] = true;
   $allowed[$tag]['data-hb-accordion-default-state'] = true;
   $allowed[$tag]['data-hb-accordion-width'] = true;
   $allowed[$tag]['data-hb-accordion-layout'] = true;
   $allowed[$tag]['data-hb-accordion-full-width-content'] = true;
   $allowed[$tag]['data-hb-accordion-heading-tag'] = true;
   $allowed[$tag]['data-hb-accordion-item-type'] = true;
   $allowed[$tag]['data-hb-accordion-title'] = true;
   $allowed[$tag]['data-hb-social-layout'] = true;
   $allowed[$tag]['data-hb-social-align'] = true;
   $allowed[$tag]['data-hb-social-icon-color'] = true;
   $allowed[$tag]['data-hb-social-background'] = true;
   $allowed[$tag]['data-hb-social-size'] = true;
   $allowed[$tag]['data-hb-social-stroke-width'] = true;
   $allowed[$tag]['data-hb-social-gap'] = true;
   $allowed[$tag]['data-hb-social-radius'] = true;
   foreach(['data-name','data-title','data-image','data-rating','data-link','data-text','data-hb-review-show','data-hb-review-show-desktop','data-hb-review-show-laptop','data-hb-review-show-tablet','data-hb-review-show-mobile','data-hb-review-background','data-hb-review-background-transparent','data-hb-review-text-color','data-hb-review-name-color','data-hb-review-name-font-family','data-hb-review-name-font-size','data-hb-review-name-font-weight','data-hb-review-name-line-height','data-hb-review-title-font-family','data-hb-review-title-font-size','data-hb-review-title-font-weight','data-hb-review-title-line-height','data-hb-review-star-color','data-hb-review-star-empty','data-hb-review-gap','data-hb-review-padding','data-hb-review-border-width','data-hb-review-border-migrated','data-hb-review-border-color','data-hb-review-border-transparent','data-hb-review-radius','data-hb-review-image-size','data-hb-review-star-size'] as $review_attr){
     $allowed[$tag][$review_attr] = true;
   }
   $allowed[$tag]['data-hb-review-alignment'] = true;
   $allowed[$tag]['data-hb-review-width'] = true;
   $allowed[$tag]['data-hb-google-place-query'] = true;
   $allowed[$tag]['data-hb-gallery-layout'] = true;
   $allowed[$tag]['data-hb-gallery-columns'] = true;
   $allowed[$tag]['data-hb-gallery-gap'] = true;
   $allowed[$tag]['data-hb-gallery-height'] = true;
   $allowed[$tag]['data-hb-gallery-radius'] = true;
   $allowed[$tag]['data-hb-gallery-active'] = true;
   $allowed[$tag]['data-hb-gallery-navigation'] = true;
   $allowed[$tag]['data-hb-gallery-transition'] = true;
   $allowed[$tag]['data-hb-gallery-autoplay'] = true;
   $allowed[$tag]['data-hb-gallery-delay'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-color'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-background'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-background-mode'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-size'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-radius'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-icon-style'] = true;
   $allowed[$tag]['data-hb-gallery-arrow-icon-url'] = true;
   $allowed[$tag]['data-hb-gallery-dot-color'] = true;
   $allowed[$tag]['data-hb-gallery-dot-active-color'] = true;
   $allowed[$tag]['data-hb-gallery-dot-size'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-overlay-color'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-overlay-opacity'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-close-color'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-close-background'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-close-hover-color'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-close-hover-background'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-close-size'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-arrow-color'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-arrow-background'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-arrow-hover-color'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-arrow-hover-background'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-arrow-size'] = true;
   $allowed[$tag]['data-hb-gallery-lightbox-show-number'] = true;
   $allowed[$tag]['data-hb-image-hover-text'] = true;
   $allowed[$tag]['data-hb-image-hover-transition'] = true;
   $allowed[$tag]['data-hb-image-hover-position'] = true;
   $allowed[$tag]['data-hb-image-hover-box-height'] = true;
   $allowed[$tag]['data-hb-image-hover-custom-height'] = true;
   $allowed[$tag]['data-hb-image-hover-color'] = true;
   $allowed[$tag]['data-hb-image-hover-background'] = true;
   $allowed[$tag]['data-hb-image-hover-background-opacity'] = true;
   $allowed[$tag]['data-hb-image-hover-font-size'] = true;
   $allowed[$tag]['data-hb-image-hover-font-weight'] = true;
   $allowed[$tag]['data-hb-image-hover-font-family'] = true;
   $allowed[$tag]['data-hb-image-hover-font-style'] = true;
   $allowed[$tag]['data-hb-image-hover-letter-spacing'] = true;
   $allowed[$tag]['data-hb-image-hover-text-transform'] = true;
   $allowed[$tag]['data-hb-image-hover-align'] = true;
   $allowed[$tag]['data-hb-image-hover-padding'] = true;
   foreach(['position-mode','horizontal-orientation','horizontal-offset','vertical-orientation','vertical-offset','z-index'] as $image_position_attr){
     $allowed[$tag]['data-hb-image-'.$image_position_attr] = true;
   }
   $allowed[$tag]['data-url'] = true;
   $allowed[$tag]['data-alt'] = true;
   $allowed[$tag]['data-index'] = true;
   $allowed[$tag]['data-hb-accordion-heading-color'] = true;
   $allowed[$tag]['data-hb-accordion-heading-background'] = true;
   $allowed[$tag]['data-hb-accordion-active-background'] = true;
   $allowed[$tag]['data-hb-accordion-content-background'] = true;
   $allowed[$tag]['data-hb-accordion-heading-background-transparent'] = true;
   $allowed[$tag]['data-hb-accordion-active-background-transparent'] = true;
   $allowed[$tag]['data-hb-accordion-content-background-transparent'] = true;
   $allowed[$tag]['data-hb-accordion-border-color'] = true;
   $allowed[$tag]['data-hb-accordion-border-transparent'] = true;
   $allowed[$tag]['data-hb-accordion-border-width'] = true;
   $allowed[$tag]['data-hb-accordion-border-radius'] = true;
   $allowed[$tag]['data-hb-accordion-heading-border-transparent'] = true;
   $allowed[$tag]['data-hb-accordion-radius'] = true;
   $allowed[$tag]['data-hb-accordion-icon'] = true;
   $allowed[$tag]['data-hb-accordion-icon-align'] = true;
   foreach(['color','font-family','font-size','font-style','font-weight','letter-spacing','line-height','text-transform'] as $heading_text_style){
     $allowed[$tag]['data-hb-accordion-heading-text-'.$heading_text_style] = true;
   }
   foreach(['border-style','border-width','border-color','border-radius'] as $heading_border_style){
     $allowed[$tag]['data-hb-accordion-heading-'.$heading_border_style] = true;
   }
   $allowed[$tag]['data-hb-padding'] = true;
   $allowed[$tag]['data-hb-margin'] = true;
   $allowed[$tag]['data-hb-slider-caption'] = true;
   $allowed[$tag]['data-hb-slider-link'] = true;
   $allowed[$tag]['data-hb-slider-name'] = true;
   $allowed[$tag]['data-hb-slider-navigation'] = true;
   $allowed[$tag]['data-hb-slider-resolution'] = true;
   $allowed[$tag]['data-hb-slider-scroll'] = true;
   $allowed[$tag]['data-hb-slider-show'] = true;
   $allowed[$tag]['data-hb-slider-stretch'] = true;
   $allowed[$tag]['data-hb-slider-transition'] = true;
   $allowed[$tag]['data-hb-slider-playback'] = true;
   $allowed[$tag]['data-hb-slider-delay'] = true;
   $allowed[$tag]['data-hb-slider-delay-unit'] = true;
   $allowed[$tag]['data-hb-slider-arrow-color'] = true;
   $allowed[$tag]['data-hb-slider-arrow-background'] = true;
   $allowed[$tag]['data-hb-slider-arrow-background-mode'] = true;
   $allowed[$tag]['data-hb-slider-arrow-size'] = true;
   $allowed[$tag]['data-hb-slider-arrow-radius'] = true;
   $allowed[$tag]['data-hb-slider-arrow-icon-style'] = true;
   $allowed[$tag]['data-hb-slider-arrow-icon-url'] = true;
   $allowed[$tag]['data-hb-slider-dot-color'] = true;
   $allowed[$tag]['data-hb-slider-dot-active-color'] = true;
   $allowed[$tag]['data-hb-slider-dot-size'] = true;
   $allowed[$tag]['data-hb-post-category'] = true;
   $allowed[$tag]['data-hb-post-layout'] = true;
   $allowed[$tag]['data-hb-post-slider-navigation'] = true;
   $allowed[$tag]['data-hb-post-slider-transition'] = true;
   $allowed[$tag]['data-hb-post-slider-autoplay'] = true;
   $allowed[$tag]['data-hb-post-slider-delay'] = true;
   $allowed[$tag]['data-hb-post-slider-show'] = true;
   $allowed[$tag]['data-hb-post-slider-arrow-color'] = true;
   $allowed[$tag]['data-hb-post-slider-arrow-background'] = true;
   $allowed[$tag]['data-hb-post-slider-arrow-background-mode'] = true;
   $allowed[$tag]['data-hb-post-slider-arrow-size'] = true;
   $allowed[$tag]['data-hb-post-slider-arrow-radius'] = true;
   $allowed[$tag]['data-hb-post-slider-dot-color'] = true;
   $allowed[$tag]['data-hb-post-slider-dot-active-color'] = true;
   $allowed[$tag]['data-hb-post-slider-dot-size'] = true;
   $allowed[$tag]['data-hb-posts-per-page'] = true;
   $allowed[$tag]['data-hb-post-source'] = true;
 $allowed[$tag]['data-hb-shop'] = true;
 foreach(hibuilder_shop_fields() as $key=>$field) $allowed[$tag]['data-hb-shop-'.$key] = true;
   $allowed[$tag]['data-hb-post-widget-id'] = true;
   $allowed[$tag]['data-hb-post-show-image'] = true;
   $allowed[$tag]['data-hb-post-columns'] = true;
   $allowed[$tag]['data-hb-post-background-color'] = true;
   $allowed[$tag]['data-hb-post-border-color'] = true;
   $allowed[$tag]['data-hb-post-box-shadow'] = true;
   $allowed[$tag]['data-hb-post-padding'] = true;
   $allowed[$tag]['data-hb-post-image-size'] = true;
   $allowed[$tag]['data-hb-post-image-align'] = true;
   $allowed[$tag]['data-hb-post-image-padding'] = true;
   $allowed[$tag]['data-hb-post-link-color'] = true;
   $allowed[$tag]['data-hb-post-read-more-text-color'] = true;
   $allowed[$tag]['data-hb-post-read-more-hover-color'] = true;
   $allowed[$tag]['data-hb-post-read-more-background'] = true;
   $allowed[$tag]['data-hb-post-read-more-hover-background'] = true;
   $allowed[$tag]['data-hb-post-read-more-border-style'] = true;
   $allowed[$tag]['data-hb-post-read-more-border-width'] = true;
   $allowed[$tag]['data-hb-post-read-more-border-color'] = true;
   $allowed[$tag]['data-hb-post-read-more-hover-border-color'] = true;
   $allowed[$tag]['data-hb-post-read-more-border-radius'] = true;
   $allowed[$tag]['data-hb-post-show-title'] = true;
   $allowed[$tag]['data-hb-post-show-author'] = true;
   $allowed[$tag]['data-hb-post-show-date'] = true;
   $allowed[$tag]['data-hb-post-show-excerpt'] = true;
   $allowed[$tag]['data-hb-post-show-read-more'] = true;
   $allowed[$tag]['data-hb-post-show-pagination'] = true;
   $allowed[$tag]['data-hb-post-page'] = true;
   $allowed[$tag]['data-hb-post-pagination-font-size'] = true;
   $allowed[$tag]['data-hb-post-pagination-text-color'] = true;
   $allowed[$tag]['data-hb-post-pagination-border-color'] = true;
   $allowed[$tag]['data-hb-post-pagination-spacing'] = true;
   $allowed[$tag]['data-hb-post-pagination-background'] = true;
   $allowed[$tag]['data-hb-post-pagination-active-color'] = true;
   $allowed[$tag]['data-hb-post-pagination-active-background'] = true;
   $allowed[$tag]['data-hb-post-pagination-radius'] = true;
   $allowed[$tag]['data-hb-media-url'] = true;
   $allowed[$tag]['data-hb-caption'] = true;
   $allowed[$tag]['data-hb-title'] = true;
   $allowed[$tag]['data-hb-carousel-index'] = true;
   $allowed[$tag]['data-hb-carousel-slides'] = true;
   $allowed[$tag]['data-hb-carousel-scroll'] = true;
   $allowed[$tag]['data-hb-carousel-scroll-desktop'] = true;
   $allowed[$tag]['data-hb-carousel-scroll-laptop'] = true;
   $allowed[$tag]['data-hb-carousel-scroll-tablet'] = true;
   $allowed[$tag]['data-hb-carousel-scroll-mobile'] = true;
   $allowed[$tag]['data-hb-carousel-show'] = true;
   $allowed[$tag]['data-hb-carousel-show-desktop'] = true;
   $allowed[$tag]['data-hb-carousel-show-laptop'] = true;
   $allowed[$tag]['data-hb-carousel-show-tablet'] = true;
   $allowed[$tag]['data-hb-carousel-show-mobile'] = true;
   $allowed[$tag]['data-hb-carousel-stretch'] = true;
   $allowed[$tag]['data-hb-carousel-navigation'] = true;
   $allowed[$tag]['data-hb-carousel-transition'] = true;
   $allowed[$tag]['data-hb-carousel-playback'] = true;
   $allowed[$tag]['data-hb-carousel-delay'] = true;
   $allowed[$tag]['data-hb-carousel-delay-unit'] = true;
   $allowed[$tag]['data-hb-carousel-arrow-color'] = true;
   $allowed[$tag]['data-hb-carousel-arrow-background'] = true;
   $allowed[$tag]['data-hb-carousel-arrow-background-mode'] = true;
   $allowed[$tag]['data-hb-carousel-arrow-size'] = true;
   $allowed[$tag]['data-hb-carousel-arrow-radius'] = true;
   $allowed[$tag]['data-hb-carousel-arrows-outside'] = true;
   $allowed[$tag]['data-hb-carousel-dot-color'] = true;
   $allowed[$tag]['data-hb-carousel-dot-active-color'] = true;
   $allowed[$tag]['data-hb-carousel-dot-size'] = true;
   $allowed[$tag]['data-hb-image-size'] = true;
   $allowed[$tag]['data-hb-image-sizes'] = true;
   $allowed[$tag]['data-index'] = true;
   $allowed[$tag]['data-hb-text-align'] = true;
   $allowed[$tag]['data-hb-text-transform'] = true;
   $allowed[$tag]['data-hb-form-name'] = true;
   $allowed[$tag]['data-hb-form-fields'] = true;
   $allowed[$tag]['data-hb-form-input-size'] = true;
   $allowed[$tag]['data-hb-form-columns'] = true;
   foreach(hibuilder_responsive_devices() as $form_device) $allowed[$tag]['data-hb-form-columns-'.$form_device] = true;
   $allowed[$tag]['data-hb-form-align'] = true;
   $allowed[$tag]['data-hb-form-labels'] = true;
   $allowed[$tag]['data-hb-form-required-mark'] = true;
   $allowed[$tag]['data-hb-form-id'] = true;
   $allowed[$tag]['data-hb-form-recipient'] = true;
   $allowed[$tag]['data-hb-form-from-name'] = true;
   $allowed[$tag]['data-hb-form-from-email'] = true;
   $allowed[$tag]['data-hb-form-email-header-background'] = true;
   $allowed[$tag]['data-hb-form-email-header-color'] = true;
   $allowed[$tag]['data-hb-form-email-button-background'] = true;
   $allowed[$tag]['data-hb-form-email-button-color'] = true;
   $allowed[$tag]['data-hb-form-subject'] = true;
   $allowed[$tag]['data-hb-form-success'] = true;
   $allowed[$tag]['data-hb-form-redirect'] = true;
   $allowed[$tag]['data-hb-form-redirect-url'] = true;
   $allowed[$tag]['data-hb-form-label-color'] = true;
   $allowed[$tag]['data-hb-form-text-color'] = true;
   $allowed[$tag]['data-hb-form-input-background'] = true;
   $allowed[$tag]['data-hb-form-border-color'] = true;
   $allowed[$tag]['data-hb-form-gap'] = true;
   $allowed[$tag]['data-hb-form-radius'] = true;
   $allowed[$tag]['data-hb-form-button-color'] = true;
   $allowed[$tag]['data-hb-form-button-background'] = true;
   $allowed[$tag]['data-hb-form-button-hover-background'] = true;
   $allowed[$tag]['data-hb-form-button-hover-color'] = true;
   $allowed[$tag]['data-hb-form-button-background-transparent'] = true;
   $allowed[$tag]['data-hb-form-button-width'] = true;
   $allowed[$tag]['data-hb-form-button-align'] = true;
   $allowed[$tag]['data-hb-form-button-font-family'] = true;
   $allowed[$tag]['data-hb-form-button-font-size'] = true;
   $allowed[$tag]['data-hb-form-button-radius'] = true;
   $allowed[$tag]['data-hb-form-button-padding'] = true;
   $allowed[$tag]['data-hb-list-items'] = true;
   $allowed[$tag]['data-hb-list-layout'] = true;
   $allowed[$tag]['data-hb-list-content-layout'] = true;
   $allowed[$tag]['data-hb-list-text-color'] = true;
   $allowed[$tag]['data-hb-list-content-color'] = true;
   $allowed[$tag]['data-hb-list-icon-color'] = true;
   $allowed[$tag]['data-hb-list-divider-color'] = true;
   $allowed[$tag]['data-hb-list-divider-visible'] = true;
   $allowed[$tag]['data-hb-list-gap'] = true;
   $allowed[$tag]['data-hb-list-icon-size'] = true;
   $allowed[$tag]['data-hb-list-item-padding'] = true;
   $allowed[$tag]['data-hb-list-icon-align'] = true;
   $allowed[$tag]['data-hb-list-heading-font-family'] = true;
   $allowed[$tag]['data-hb-list-heading-font-size'] = true;
   $allowed[$tag]['data-hb-list-heading-font-weight'] = true;
   $allowed[$tag]['data-hb-list-heading-line-height'] = true;
   $allowed[$tag]['data-hb-list-content-font-family'] = true;
   $allowed[$tag]['data-hb-list-content-font-size'] = true;
   $allowed[$tag]['data-hb-list-content-font-weight'] = true;
   $allowed[$tag]['data-hb-list-content-line-height'] = true;
   foreach(['items','layout','align','link-align','open','breakpoint','text-color','hover-color','active-color','surface','hover-surface','accent','gap','padding','radius','font-size','font-weight','dropdown-width','button-text','button-background','button-hover-text','button-hover-background','button-icon-color','button-icon-hover-color','button-padding','button-radius','button-border-width','button-border-style','button-border-color','button-font-family','button-font-size','button-font-weight','arrow-color','arrow-hover-color','arrow-size','arrow-gap','icon-position','icon-align','icon-size','icon-gap','icon-color','icon-hover-color','submenu-text','submenu-hover-text','submenu-background','submenu-hover-background','submenu-padding','submenu-radius','mobile-toggle-color','mobile-toggle-background','mobile-panel-background','mobile-panel-radius','mobile-align','mobile-toggle-align','mobile-toggle-text','mobile-toggle-label','mobile-full-width','mobile-full-height','mobile-animation'] as $menu_attr){
     $allowed[$tag]['data-hb-menu-'.$menu_attr] = true;
   }
   foreach(['logo','search','cart-icon'] as $header_widget){
     $allowed[$tag]['data-hb-'.$header_widget] = true;
   }
   $allowed[$tag]['data-hb-cart-icon-url'] = true;
   $allowed[$tag]['data-hb-cart-icon-style'] = true;
   foreach(['width','width-unit','max-width','max-width-unit','color','hover-color','background','hover-background','count-background','count-font-family','count-font-size','count-animation'] as $cart_icon_attr){
     $allowed[$tag]['data-hb-cart-icon-'.$cart_icon_attr] = true;
   }
   foreach(['logo-url','logo-title','logo-tagline','logo-show-title','logo-show-tagline','logo-width','logo-width-unit','logo-max-width','logo-max-width-unit'] as $logo_attr){
     $allowed[$tag]['data-hb-'.$logo_attr] = true;
   }
   foreach(['title','tagline'] as $logo_text){
     foreach(['color','align','font-family','font-size','font-style','font-weight','letter-spacing','line-height','text-transform'] as $logo_style){
       $allowed[$tag]['data-hb-logo-'.$logo_text.'-'.$logo_style] = true;
     }
   }
   $allowed[$tag]['contenteditable'] = true;
 }

 foreach(['form', 'input', 'textarea', 'select', 'option', 'button', 'label'] as $tag){
   foreach(['name', 'type', 'value', 'placeholder', 'required', 'rows', 'for', 'autocomplete', 'aria-label', 'aria-orientation', 'min', 'max', 'step'] as $attribute){
     $allowed[$tag][$attribute] = true;
   }
 }
 $allowed['img']['loading'] = true;
 $allowed['img']['decoding'] = true;
 $allowed['img']['draggable'] = true;

 $allowed['svg'] = ['class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true];
 $allowed['g'] = ['fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true];
 $allowed['path'] = ['class' => true, 'd' => true, 'fill' => true, 'fill-rule' => true, 'clip-rule' => true, 'stroke' => true];
 $allowed['circle'] = ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true];
 $allowed['ellipse'] = ['cx' => true, 'cy' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true];
 $allowed['rect'] = ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true];
 $allowed['line'] = ['x1' => true, 'x2' => true, 'y1' => true, 'y2' => true, 'stroke' => true];
 $allowed['polyline'] = ['points' => true, 'fill' => true, 'stroke' => true];

 $allowed['a']['href'] = true;
 $allowed['a']['target'] = true;
 $allowed['a']['rel'] = true;
 $allowed['a']['aria-label'] = true;
 $allowed['button']['type'] = true;
 $allowed['button']['aria-label'] = true;
 $allowed['button']['aria-expanded'] = true;

 return $allowed;
}

function hibuilder_build_column_style_from_attrs($attrs){
 $style = [];

 if(!empty($attrs['data-hb-min-height'])){
   $style[] = 'min-height:'.sanitize_text_field($attrs['data-hb-min-height']);
 }

 if(!empty($attrs['data-hb-max-height'])){
   $style[] = 'max-height:'.sanitize_text_field($attrs['data-hb-max-height']);
 }

 if(!empty($attrs['data-hb-bg-transparent'])){
   $style[] = 'background-color:transparent';
 }elseif(!empty($attrs['data-hb-bg-color'])){
   $style[] = 'background-color:'.hibuilder_sanitize_color($attrs['data-hb-bg-color']);
 }

 if(!empty($attrs['data-hb-bg-image'])){
   $style[] = 'background-image:url("'.esc_url_raw($attrs['data-hb-bg-image']).'")';
   $style[] = 'background-position:'.sanitize_text_field($attrs['data-hb-bg-position'] ?? 'center');
   $style[] = 'background-repeat:'.sanitize_text_field($attrs['data-hb-bg-repeat'] ?? 'no-repeat');
   $style[] = 'background-size:'.sanitize_text_field($attrs['data-hb-bg-size'] ?? 'cover');
 }

 if(!empty($attrs['data-hb-box-shadow'])){
   $box_shadow = preg_replace('/[;{}<>]/', '', sanitize_text_field($attrs['data-hb-box-shadow']));
   if($box_shadow !== '') $style[] = 'box-shadow:'.$box_shadow;
 }

 if(!empty($attrs['data-hb-border-radius'])){
   $style[] = 'border-radius:'.sanitize_text_field($attrs['data-hb-border-radius']);
 }

 if(!empty($attrs['data-hb-border-width'])){
   $style[] = 'border-width:'.sanitize_text_field($attrs['data-hb-border-width']);
 }
 if(!empty($attrs['data-hb-border-style'])){
   $style[] = 'border-style:'.sanitize_text_field($attrs['data-hb-border-style']);
 }
 if(!empty($attrs['data-hb-border-color'])){
   $style[] = 'border-color:'.sanitize_text_field($attrs['data-hb-border-color']);
 }

 if(!empty($attrs['data-hb-padding'])){
   $style[] = 'padding:'.sanitize_text_field($attrs['data-hb-padding']);
 }

 if(!empty($attrs['data-hb-margin'])){
   $style[] = 'margin:'.sanitize_text_field($attrs['data-hb-margin']);
 }

 if(!empty($attrs['data-hb-text-align'])){
   $style[] = 'text-align:'.sanitize_text_field($attrs['data-hb-text-align']);
 }

 if(!empty($attrs['data-hb-color'])){
   $style[] = 'color:'.hibuilder_sanitize_color($attrs['data-hb-color']);
 }

 if(!empty($attrs['data-hb-link-color'])){
   $style[] = '--hb-link-hover-color:'.hibuilder_sanitize_color($attrs['data-hb-link-color']);
 }

 if(!empty($attrs['data-hb-font-family'])){
   $style[] = 'font-family:"'.sanitize_text_field($attrs['data-hb-font-family']).'", sans-serif';
 }

 if(!empty($attrs['data-hb-font-size'])){
   $style[] = 'font-size:'.sanitize_text_field($attrs['data-hb-font-size']);
 }

 if(!empty($attrs['data-hb-font-style'])){
   $style[] = 'font-style:'.sanitize_text_field($attrs['data-hb-font-style']);
 }

 if(!empty($attrs['data-hb-font-weight'])){
   $style[] = 'font-weight:'.sanitize_text_field($attrs['data-hb-font-weight']);
 }

 if(!empty($attrs['data-hb-letter-spacing'])){
   $style[] = 'letter-spacing:'.sanitize_text_field($attrs['data-hb-letter-spacing']);
 }

 if(!empty($attrs['data-hb-line-height'])){
   $style[] = 'line-height:'.sanitize_text_field($attrs['data-hb-line-height']);
 }

 if(!empty($attrs['data-hb-text-transform'])){
   $style[] = 'text-transform:'.sanitize_text_field($attrs['data-hb-text-transform']);
 }


 return implode(';', array_filter($style));
}

function hibuilder_merge_inline_styles($base_style, $override_style){
 $declarations = [];
 foreach([$base_style, $override_style] as $style){
   foreach(explode(';', (string) $style) as $declaration){
     if(strpos($declaration, ':') === false) continue;
     [$property, $value] = array_map('trim', explode(':', $declaration, 2));
     if($property === '' || $value === '') continue;
     $declarations[strtolower($property)] = $property.':'.$value;
   }
 }
 return implode(';', array_values($declarations));
}

function hibuilder_apply_saved_column_styles($layout){
 if(!class_exists('WP_HTML_Tag_Processor')){
   return $layout;
 }

 $processor = new WP_HTML_Tag_Processor($layout);
 while($processor->next_tag('div')){
   $class = (string) $processor->get_attribute('class');
    $is_inner_column = strpos(' '.$class.' ', ' hb-column ') !== false;
    if($processor->get_attribute('data-type') !== 'columns' && strpos(' '.$class.' ', ' hb-item ') === false && !$is_inner_column){
      continue;
    }

    if((string) $processor->get_attribute('data-hb-generated-css') === '1') continue;

    // Restore the authoritative desktop snapshot because sanitizing or an
    // older save can leave the live inline style incomplete. The data-hb-*
    // attributes may contain the last device edited, so use them only as the
    // legacy fallback when no usable desktop snapshot exists.
    $responsive_styles = $processor->get_attribute('data-hb-responsive-styles');
    if($responsive_styles !== null){
      $desktop_style_applied = false;
      $responsive_json = html_entity_decode((string) $responsive_styles, ENT_QUOTES | ENT_HTML5, 'UTF-8');
      if(strpos($responsive_json, 'hb-uri:') === 0){
        $responsive_json = rawurldecode(substr($responsive_json, 7));
      }
      $responsive_json = preg_replace('/(font-family:\s*)"([^"]+)"(?=\s*,)/i', '$1$2', $responsive_json);
      $responsive_json = preg_replace('/(url\(\s*)"([^"]+)"(\s*\))/i', '$1$2$3', $responsive_json);
      $responsive_states = json_decode($responsive_json, true);
      if(!empty($responsive_states['desktop']) && is_array($responsive_states['desktop'])){
        foreach($responsive_states['desktop'] as $desktop_item){
          if(!is_array($desktop_item) || (string) ($desktop_item['path'] ?? '') !== '' || !isset($desktop_item['style'])) continue;
          $desktop_style = safecss_filter_attr(hibuilder_normalize_responsive_css_colors((string) $desktop_item['style']));
          if($desktop_style !== ''){
            $existing_style = trim((string) $processor->get_attribute('style'));
            $processor->set_attribute('style', hibuilder_merge_inline_styles($existing_style, $desktop_style));
            $desktop_style_applied = true;
          }
          break;
        }
      }
      if($desktop_style_applied) continue;
    }

    $widget_type = (string) $processor->get_attribute('data-type');
   $attrs = [
     'data-hb-min-height' => $processor->get_attribute('data-hb-min-height'),
     'data-hb-max-height' => $processor->get_attribute('data-hb-max-height'),
     'data-hb-bg-color' => in_array($widget_type, ['header', 'image', 'button'], true) ? '' : $processor->get_attribute('data-hb-bg-color'),
     'data-hb-bg-transparent' => $widget_type === 'button' ? '1' : (in_array($widget_type, ['header', 'image'], true) ? '' : $processor->get_attribute('data-hb-bg-transparent')),
     'data-hb-bg-image' => $processor->get_attribute('data-hb-bg-image'),
     'data-hb-bg-position' => $processor->get_attribute('data-hb-bg-position'),
     'data-hb-bg-repeat' => $processor->get_attribute('data-hb-bg-repeat'),
     'data-hb-bg-size' => $processor->get_attribute('data-hb-bg-size'),
     'data-hb-box-shadow' => $processor->get_attribute('data-hb-box-shadow'),
     'data-hb-border-radius' => in_array($widget_type, ['button', 'image', 'image-hover'], true) ? '0px' : $processor->get_attribute('data-hb-border-radius'),
     'data-hb-border-width' => in_array($widget_type, ['button', 'image', 'image-hover'], true) ? '0px' : $processor->get_attribute('data-hb-border-width'),
     'data-hb-border-style' => in_array($widget_type, ['button', 'image', 'image-hover'], true) ? 'none' : $processor->get_attribute('data-hb-border-style'),
     'data-hb-border-color' => in_array($widget_type, ['button', 'image', 'image-hover'], true) ? 'transparent' : $processor->get_attribute('data-hb-border-color'),
     'data-hb-padding' => $widget_type === 'button' ? '0px' : $processor->get_attribute('data-hb-padding'),
     'data-hb-margin' => $processor->get_attribute('data-hb-margin'),
     'data-hb-text-align' => $widget_type === 'header' ? '' : $processor->get_attribute('data-hb-text-align'),
     'data-hb-color' => $processor->get_attribute('data-hb-color'),
     'data-hb-link-color' => $processor->get_attribute('data-hb-link-color'),
     'data-hb-font-family' => $processor->get_attribute('data-hb-font-family'),
     'data-hb-font-size' => $processor->get_attribute('data-hb-font-size'),
     'data-hb-font-style' => $processor->get_attribute('data-hb-font-style'),
     'data-hb-font-weight' => $processor->get_attribute('data-hb-font-weight'),
     'data-hb-letter-spacing' => $processor->get_attribute('data-hb-letter-spacing'),
     'data-hb-line-height' => $processor->get_attribute('data-hb-line-height'),
     'data-hb-text-transform' => $processor->get_attribute('data-hb-text-transform'),
   ];
   $style = hibuilder_build_column_style_from_attrs($attrs);
   $desktop_column_width = $processor->get_attribute('data-hb-column-width-desktop');
   $column_width = is_numeric($desktop_column_width) ? $desktop_column_width : $processor->get_attribute('data-hb-column-width');
   $column_weight = $processor->get_attribute('data-hb-column-weight');
   if($is_inner_column && is_numeric($column_width) && (float) $column_width >= 5 && (float) $column_width <= 95){
     $style .= ';--hb-column-flex:'.(float) $column_width.' 1 0';
   } elseif($is_inner_column && is_numeric($column_weight) && (float) $column_weight > 0){
     $style .= ';--hb-column-weight:'.(float) $column_weight;
   } elseif($is_inner_column && $column_weight === 'auto'){
     $style .= ';--hb-column-weight:1';
   }

   if($style){
     $existing_style = trim((string) $processor->get_attribute('style'));
     $processor->set_attribute('style', hibuilder_merge_inline_styles($existing_style, $style));
   }
 }

 return $processor->get_updated_html();
}

function hibuilder_normalize_responsive_css_colors($style){
 return preg_replace_callback('/rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*(0|1|0?\.\d+))?\s*\)/i', function($matches){
   $red = max(0, min(255, intval($matches[1])));
   $green = max(0, min(255, intval($matches[2])));
   $blue = max(0, min(255, intval($matches[3])));
   $hex = sprintf('#%02x%02x%02x', $red, $green, $blue);
   if(isset($matches[4]) && $matches[4] !== ''){
     $hex .= sprintf('%02x', (int) round(max(0, min(1, (float) $matches[4])) * 255));
   }
   return $hex;
 }, (string) $style);
}

function hibuilder_responsive_layout_css($layout){
 $rules = ['desktop' => [], 'laptop' => [], 'tablet' => [], 'mobile' => []];
 // Match the element first, then read each attribute independently. Attribute
 // order is not significant in HTML and can change after KSES or an editor
 // round-trip; the old expression silently omitted all responsive CSS when
 // data-hb-responsive-styles appeared before data-hb-responsive-id.
 if(!preg_match_all('/<[^>]+\\bdata-hb-responsive-id=(?:"[^"]*"|\'[^\']*\')[^>]*>/is', $layout, $responsive_tags)){
   return '';
 }

 foreach($responsive_tags[0] as $responsive_tag){
   if(!preg_match('/\\bdata-hb-responsive-id=(["\'])(.*?)\\1/is', $responsive_tag, $id_match)
     || !preg_match('/\\bdata-hb-responsive-styles=(["\'])(.*?)\\1/is', $responsive_tag, $styles_match)){
     continue;
   }
   $id = sanitize_html_class(html_entity_decode($id_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
   $is_loop = preg_match('/\bclass=(["\'])(.*?)\1/is', $responsive_tag, $class_match)
     && in_array('hb-category-loop', preg_split('/\s+/', $class_match[2]), true);
   $widget_type = preg_match('/\bdata-type=(["\'])(.*?)\1/is', $responsive_tag, $type_match) ? $type_match[2] : '';
   // Responsive snapshots are authoritative on the live site. Saved layouts
   // strip their inline styles, and base/theme widget rules may themselves use
   // !important, so generated breakpoint declarations must retain priority.
   $generated_priority = '!important';
   $runtime_widget = in_array($widget_type, ['carousel','reviews','slider','gallery','accordions','menu','posts','products'], true);
   $global_typography_enabled = hibuilder_get_global_typography()['enabled'] === '1';
   $inherits_global_color = $global_typography_enabled
     && in_array($widget_type, ['text', 'header'], true)
     && preg_match('/\bdata-hb-color=(["\'])#222222\1/i', $responsive_tag);
   $inherits_global_link_color = $global_typography_enabled
     && in_array($widget_type, ['text', 'header'], true)
     && preg_match('/\bdata-hb-link-color=(["\'])#222222\1/i', $responsive_tag);
   $responsive_json = html_entity_decode($styles_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
   if(strpos($responsive_json, 'hb-uri:') === 0){
     $responsive_json = rawurldecode(substr($responsive_json, 7));
   }
   // Repair legacy Image Plus snapshots whose quoted font family became
   // invalid JSON when WordPress unslashed the saved layout.
   $responsive_json = preg_replace('/(font-family:\s*)"([^"]+)"(?=\s*,)/i', '$1$2', $responsive_json);
   $responsive_json = preg_replace('/(url\(\s*)"([^"]+)"(\s*\))/i', '$1$2$3', $responsive_json);
   $states = json_decode($responsive_json, true);
   if(!$id || !is_array($states)){
     continue;
   }

   foreach(array_keys($rules) as $device){
     if(empty($states[$device]) || !is_array($states[$device])){
       continue;
     }
     $device_order = hibuilder_responsive_devices();
     $device_index = array_search($device, $device_order, true);
     $base_state = [];
     for($base_index = $device_index - 1; $base_index >= 0; $base_index--){
       if(!empty($states[$device_order[$base_index]]) && is_array($states[$device_order[$base_index]])){
         $base_state = $states[$device_order[$base_index]];
         break;
       }
     }
     $base_styles = [];
     foreach($base_state as $base_item){
       if(is_array($base_item) && isset($base_item['path'], $base_item['style'])){
         $base_key = !empty($base_item['node']) ? 'node:'.sanitize_html_class((string) $base_item['node']) : 'path:'.(string) $base_item['path'];
         $base_styles[$base_key] = safecss_filter_attr(hibuilder_normalize_responsive_css_colors($base_item['style']));
       }
     }
     foreach($states[$device] as $item){
       if(!is_array($item) || !isset($item['path'], $item['style']) || !preg_match('/^\d*(?:\.\d+)*$/', (string) $item['path'])){
         continue;
       }
       $style = safecss_filter_attr(hibuilder_normalize_responsive_css_colors($item['style']));
       $important = [];
       $current_properties = [];
       foreach(explode(';', $style) as $declaration){
         if(strpos($declaration, ':') === false){ continue; }
         [$property, $value] = array_map('trim', explode(':', $declaration, 2));
         // Navigation/open state belongs to runtime code, not saved snapshots.
         if($runtime_widget && $item['path'] !== '' && in_array($property, ['transform','display','opacity','visibility','pointer-events','transition'], true)) continue;
         // Default Text/Heading colors are inherited from Global Typography.
         // Emitting them here with !important would override the global rule
         // on published pages even though the builder preview inherits it.
         if(($property === 'color' && $inherits_global_color)
           || ($property === '--hb-link-hover-color' && $inherits_global_link_color)) continue;
         if($property !== '' && $value !== ''){
           $important[] = $property.':'.preg_replace('/\s*!important\s*$/i', '', $value).$generated_priority;
           $current_properties[$property] = true;
           if($property === 'flex-direction'){
             $vertical = in_array(strtolower(preg_replace('/\s*!important\s*$/i', '', $value)), ['column', 'column-reverse'], true);
             // A horizontal responsive state must still honor an inner
             // column's explicit --hb-column-flex width. Using the CSS-wide
             // `initial` keyword here made the computed flex declaration fall
             // back to `0 1 auto`, so the width control appeared to do
             // nothing whenever responsive CSS included flex-direction:row.
             $important[] = '--hb-responsive-column-flex:'.($vertical ? '0 0 auto' : 'var(--hb-column-flex,var(--hb-column-weight,1) 1 0)').$generated_priority;
             $important[] = '--hb-responsive-column-width:'.($vertical ? '100%' : 'auto').$generated_priority;
           }
         }
       }
       $item_key = !empty($item['node']) ? 'node:'.sanitize_html_class((string) $item['node']) : 'path:'.(string) $item['path'];
       foreach(explode(';', $base_styles[$item_key] ?? '') as $base_declaration){
         if(strpos($base_declaration, ':') === false){ continue; }
         $base_property = trim(explode(':', $base_declaration, 2)[0]);
         if($runtime_widget && $item['path'] !== '' && in_array($base_property, ['transform','display','opacity','visibility','pointer-events','transition'], true)) continue;
         // Missing border declarations in a narrower snapshot mean inherit
         // from the wider breakpoint. Explicit none/0px values are present
         // in the current snapshot and are emitted above.
         if($base_property === 'font-weight' || preg_match('/^border(?:-|$)/i', $base_property)) continue;
         if($base_property !== '' && empty($current_properties[$base_property])){
           $important[] = $base_property.':unset'.$generated_priority;
         }
       }
       if(!$important){ continue; }
       $selector = 'body:not(.hibuilder-editing) [data-hb-responsive-id="'.esc_attr($id).'"]';
       $responsive_node = !empty($item['node']) ? sanitize_html_class((string) $item['node']) : '';
       if($responsive_node !== ''){
         $selector .= $item['path'] === ''
           ? '[data-hb-responsive-node="'.esc_attr($responsive_node).'"]'
           : ' [data-hb-responsive-node="'.esc_attr($responsive_node).'"]';
       } elseif($item['path'] !== ''){
       // Loop cards insert an article around the designed columns. Resolve
       // saved child paths inside each card, never against cards or links.
       if($is_loop){
         if(explode('.', (string) $item['path'])[0] !== '0') continue;
         $selector .= '>.hb-category-loop-card';
       }
       foreach(explode('.', $item['path']) as $index){
         $selector .= '>:nth-child('.(intval($index) + 1).')';
       }
       // Parent snapshots created by older builder versions can contain stale
       // styles for nested widgets/columns. The editor ignores those entries;
       // mirror that ownership rule on the public site so a parent responsive
       // rule cannot override a nested component's own responsive state.
       $selector .= ':not([data-hb-responsive-id="'.esc_attr($id).'"] [data-hb-responsive-id]):not([data-hb-responsive-id="'.esc_attr($id).'"] [data-hb-responsive-id] *)';
     }
       if(!empty($item['tag']) && preg_match('/^[a-z][a-z0-9-]*$/', $item['tag'])) $selector .= ':is('.$item['tag'].')';
       $rules[$device][] = $selector.'{'.implode(';', $important).'}';
     }
   }
 }

 // Border & Spacing controls are saved independently from the visual DOM
 // snapshot. Use those setting values as the authoritative source so a stale
 // snapshot cannot put (for example) the Laptop padding into the Mobile media
 // query. Accordion Radius intentionally remains owned by its widget-specific
 // responsive snapshot.
 foreach($responsive_tags[0] as $responsive_tag){
   if(!preg_match('/\bdata-hb-responsive-id=(["\'])(.*?)\1/is', $responsive_tag, $id_match)
     || !preg_match('/\bdata-hb-responsive-settings=(["\'])(.*?)\1/is', $responsive_tag, $settings_match)){
     continue;
   }
   $id = sanitize_html_class(html_entity_decode($id_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
   $settings_json = html_entity_decode($settings_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
   if(strpos($settings_json, 'hb-uri:') === 0) $settings_json = rawurldecode(substr($settings_json, 7));
   $setting_states = json_decode($settings_json, true);
   if(!$id || !is_array($setting_states)) continue;

   $resolved_box_values = [];
   $box_properties = [
     'hb-setting-margin' => 'margin',
     'hb-setting-border-width' => 'border-width',
     'hb-setting-radius' => 'border-radius',
     'hb-setting-padding' => 'padding',
   ];
   foreach(hibuilder_responsive_devices() as $box_device){
     $device_settings = isset($setting_states[$box_device]) && is_array($setting_states[$box_device])
       ? $setting_states[$box_device]
       : [];
     $declarations = [];
     foreach($box_properties as $setting_id => $css_property){
       if(array_key_exists($setting_id, $device_settings)){
         $candidate = trim((string) $device_settings[$setting_id]);
         if($candidate !== '') $resolved_box_values[$setting_id] = $candidate;
       }
       if(!isset($resolved_box_values[$setting_id])) continue;
       $safe_declaration = safecss_filter_attr($css_property.':'.$resolved_box_values[$setting_id]);
       if(strpos($safe_declaration, ':') === false) continue;
       [, $safe_value] = array_map('trim', explode(':', $safe_declaration, 2));
       $safe_value = rtrim($safe_value, "; \t\n\r\0\x0B");
       if($safe_value !== '') $declarations[] = $css_property.':'.$safe_value.'!important';
     }
     if($declarations){
       $rules[$box_device][] = 'body:not(.hibuilder-editing) [data-hb-responsive-id="'.esc_attr($id).'"]{'.implode(';', $declarations).'}';
     }
   }
 }

 // Column background attributes are the authoritative global fallback. A
 // copied widget can carry older or incomplete responsive snapshots, while
 // these attributes always contain the image currently selected in Style.
 // Emit them independently so generated-CSS pages never lose the background.
 $background_tags = new WP_HTML_Tag_Processor($layout);
 while($background_tags->next_tag('div')){
   if((string) $background_tags->get_attribute('data-type') !== 'columns') continue;
   $background_id = sanitize_html_class((string) $background_tags->get_attribute('data-hb-responsive-id'));
   $background_url = esc_url_raw((string) $background_tags->get_attribute('data-hb-bg-image'));
   if($background_id === '') continue;
   $background_position = sanitize_key((string) $background_tags->get_attribute('data-hb-bg-position'));
   $background_repeat = sanitize_key((string) $background_tags->get_attribute('data-hb-bg-repeat'));
   $background_size = sanitize_key((string) $background_tags->get_attribute('data-hb-bg-size'));
   if(!in_array($background_position, ['left','top','center','bottom','right'], true)) $background_position = 'center';
   if(!in_array($background_repeat, ['no-repeat','repeat','repeat-x','repeat-y'], true)) $background_repeat = 'no-repeat';
   if(!in_array($background_size, ['cover','contain','auto'], true)) $background_size = 'cover';
   $background_selector = 'body:not(.hibuilder-editing) [data-hb-responsive-id="'.esc_attr($background_id).'"]';
   if($background_url !== '') $rules['desktop'][] = $background_selector.'{background-image:url("'.esc_url($background_url).'");background-position:'.$background_position.';background-repeat:'.$background_repeat.';background-size:'.$background_size.'}';
   foreach(['laptop','tablet','mobile'] as $background_device){
     $device_background_url = esc_url_raw((string) $background_tags->get_attribute('data-hb-bg-image-'.$background_device));
     if($device_background_url !== '') $rules[$background_device][] = $background_selector.'{background-image:url("'.esc_url($device_background_url).'")}';
   }
 }

 // Alignment controls are authoritative responsive settings. Emit them
 // directly against the visible element instead of depending on inline
 // snapshot styles on a parent wrapper.
 $alignment_tags = new WP_HTML_Tag_Processor($layout);
 while($alignment_tags->next_tag()){
   $alignment_id = sanitize_html_class((string) $alignment_tags->get_attribute('data-hb-responsive-id'));
   $alignment_type = (string) $alignment_tags->get_attribute('data-type');
   $alignment_control = in_array($alignment_type, ['text', 'header', 'breadcrumb'], true) ? 'hb-setting-text-align'
     : ($alignment_type === 'button' ? 'hb-setting-button-align'
     : (in_array($alignment_type, ['image', 'image-hover'], true) ? 'hb-setting-image-align' : ''));
   if(!$alignment_id || $alignment_control === '') continue;

   $settings_raw = (string) $alignment_tags->get_attribute('data-hb-responsive-settings');
   if(strpos($settings_raw, 'hb-uri:') === 0) $settings_raw = rawurldecode(substr($settings_raw, 7));
   $setting_states = json_decode(html_entity_decode($settings_raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
   if(!is_array($setting_states)) $setting_states = [];

   $resolved_alignment = '';
   $styles_raw = (string) $alignment_tags->get_attribute('data-hb-responsive-styles');
   if(strpos($styles_raw, 'hb-uri:') === 0) $styles_raw = rawurldecode(substr($styles_raw, 7));
   $style_states = json_decode(html_entity_decode($styles_raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
   if(!empty($style_states['desktop']) && is_array($style_states['desktop'])){
     foreach($style_states['desktop'] as $desktop_item){
       if(!is_array($desktop_item) || (string) ($desktop_item['path'] ?? '') !== '') continue;
       if(preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\b/i', (string) ($desktop_item['style'] ?? ''), $alignment_match)){
         $resolved_alignment = strtolower($alignment_match[1]);
       }
       break;
     }
   }

   foreach(hibuilder_responsive_devices() as $alignment_device){
     $device_settings = $setting_states[$alignment_device] ?? [];
     if(is_array($device_settings) && isset($device_settings[$alignment_control])
       && preg_match('/^(?:left|center|right|justify)$/', (string) $device_settings[$alignment_control])){
       $resolved_alignment = (string) $device_settings[$alignment_control];
     }
     if($resolved_alignment === '') continue;
     $alignment_selector = 'body:not(.hibuilder-editing) :is(.hibuilder-layout,#hb-canvas) [data-hb-responsive-id="'.esc_attr($alignment_id).'"]';
     if($alignment_type === 'text') $alignment_selector .= '>.hb-text-content';
     elseif($alignment_type === 'header') $alignment_selector .= '>:is(h1,h2,h3,h4,h5,h6,p)';
     elseif($alignment_type === 'breadcrumb') $alignment_selector .= '>.hb-breadcrumb';
     if($alignment_type === 'breadcrumb'){
       $breadcrumb_justify = $resolved_alignment === 'center' ? 'center' : ($resolved_alignment === 'right' ? 'flex-end' : ($resolved_alignment === 'justify' ? 'space-between' : 'flex-start'));
       $rules[$alignment_device][] = $alignment_selector.'{justify-content:'.$breadcrumb_justify.'}';
     } else $rules[$alignment_device][] = $alignment_selector.'{text-align:'.$resolved_alignment.'}';
   }
 }

  // Inner-column widths are stored explicitly per device as well as in the
  // general responsive snapshots. Emitting these compact rules makes the
  // width control resilient to snapshot migrations and keeps inheritance
  // predictable when a narrower device has no override of its own.
  $column_width_tags = new WP_HTML_Tag_Processor($layout);
  while($column_width_tags->next_tag()){
    $classes = preg_split('/\s+/', (string) $column_width_tags->get_attribute('class'));
    if(!in_array('hb-column', $classes, true) || in_array('hb-item', $classes, true)) continue;
    $column_id = sanitize_html_class((string) $column_width_tags->get_attribute('data-hb-responsive-id'));
    if(!$column_id) continue;
    $has_responsive_width = false;
    foreach(hibuilder_responsive_devices() as $width_device){
      if($column_width_tags->get_attribute('data-hb-column-width-'.$width_device) !== null){
        $has_responsive_width = true;
        break;
      }
    }
    if(!$has_responsive_width) continue;
    $legacy_width = $column_width_tags->get_attribute('data-hb-column-width');
    $resolved_width = is_numeric($legacy_width) && (float) $legacy_width >= 5 && (float) $legacy_width <= 95 ? (float) $legacy_width : 'auto';
    foreach(hibuilder_responsive_devices() as $width_device){
      $saved_width = $column_width_tags->get_attribute('data-hb-column-width-'.$width_device);
      if($saved_width === 'auto'){
        $resolved_width = 'auto';
      } elseif(is_numeric($saved_width) && (float) $saved_width >= 5 && (float) $saved_width <= 95){
        $resolved_width = (float) $saved_width;
      }
      $column_flex = $resolved_width === 'auto' ? '1 1 0' : $resolved_width.' 1 0';
      $rules[$width_device][] = 'body:not(.hibuilder-editing) [data-hb-responsive-id="'.esc_attr($column_id).'"]{--hb-column-flex:'.$column_flex.'!important}';
    }
  }

 // Responsive snapshots use !important on the live site and can therefore
 // outrank the shared .hb-button:hover rule. Re-assert the state styles after
 // all snapshot rules so saved normal colors do not mask hover/focus colors.
 $button_tags = new WP_HTML_Tag_Processor($layout);
 while($button_tags->next_tag()){
   if((string) $button_tags->get_attribute('data-type') !== 'button') continue;
   $button_id = sanitize_html_class((string) $button_tags->get_attribute('data-hb-responsive-id'));
   if(!$button_id) continue;
   $button_selector = 'body:not(.hibuilder-editing) [data-hb-responsive-id="'.esc_attr($button_id).'"][data-type="button"]>.hb-button';
   $button_hover_rule = $button_selector.':is(:hover,:focus-visible){color:var(--hb-button-hover-text,#fff)!important;background:var(--hb-button-hover-background,#274f80)!important}'
     .$button_selector.':is(:hover,:focus-visible) .hb-button-icon{color:var(--hb-button-icon-hover-color,currentColor)!important}';
   foreach(hibuilder_responsive_devices() as $button_device) $rules[$button_device][] = $button_hover_rule;
 }

 // Desktop snapshots must win over runtime initializers reading shared attrs.
 $css = implode('', $rules['desktop']);
 foreach(hibuilder_responsive_breakpoints() as $device => $breakpoint){
   $width = isset($breakpoint['max']) ? absint($breakpoint['max']) : 0;
   if(!$width) continue;
   if($rules[$device]){
     $device_css = implode('', $rules[$device]);
     $css .= '@media(max-width:'.$width.'px){'.$device_css.'}';
     // The editor canvas is a containment viewport. Reusing the exact rule
     // body here avoids maintaining a second JavaScript preview renderer.
     $css .= '@container hb-preview (max-width:'.$width.'px){'.str_replace('body:not(.hibuilder-editing)', 'body.hibuilder-editing', $device_css).'}';
   }
 }
 $grid_tags = new WP_HTML_Tag_Processor($layout);
 while($grid_tags->next_tag()){
   $grid_id = sanitize_html_class((string) $grid_tags->get_attribute('data-hb-responsive-id'));
   if(!$grid_id || !$grid_tags->get_attribute('data-hb-post-grid-desktop')) continue;
   $count = 2;
   foreach(hibuilder_responsive_breakpoints() as $device=>$breakpoint){
     $width = isset($breakpoint['max']) ? absint($breakpoint['max']) : 0;
     $count = max(1, min(12, (int) $grid_tags->get_attribute('data-hb-post-grid-'.$device) ?: $count));
     $rule = 'body:not(.hibuilder-editing) [data-hb-responsive-id="'.$grid_id.'"] .hb-posts-layout-grid .hb-posts-list{grid-template-columns:repeat('.$count.',minmax(0,1fr))!important}';
     $css .= $width ? '@media(max-width:'.$width.'px){'.$rule.'}@container hb-preview (max-width:'.$width.'px){'.str_replace('body:not(.hibuilder-editing)', 'body.hibuilder-editing', $rule).'}' : $rule;
   }
 }
 // Visibility must be emitted after responsive snapshots and column layout
 // rules. Older snapshots can contain display:flex/block!important; when
 // generated later than the shared foundation rule that declaration made a
 // column marked hidden visible again on the public page.
 $visibility_rules = ['desktop' => [], 'laptop' => [], 'tablet' => [], 'mobile' => []];
 $visibility_tags = new WP_HTML_Tag_Processor($layout);
 while($visibility_tags->next_tag()){
   foreach(hibuilder_responsive_devices() as $visibility_device){
     if((string) $visibility_tags->get_attribute('data-hb-visible-'.$visibility_device) !== '0') continue;
     $visibility_rules[$visibility_device][] = 'body:not(.hibuilder-editing) [data-hb-visible-'.$visibility_device.'="0"][data-hb-visible-'.$visibility_device.'="0"]{display:none!important}';
   }
 }
 $visibility_css = '';
 $visibility_breakpoints = hibuilder_responsive_breakpoints();
 $visibility_devices = array_keys($visibility_breakpoints);
 foreach($visibility_devices as $visibility_index => $visibility_device){
   if(empty($visibility_rules[$visibility_device])) continue;
   $visibility_max = absint($visibility_breakpoints[$visibility_device]['max'] ?? 0);
   $visibility_next = $visibility_devices[$visibility_index + 1] ?? '';
   $visibility_min = $visibility_next ? absint($visibility_breakpoints[$visibility_next]['max'] ?? 0) + 1 : 0;
   $visibility_query = [];
   if($visibility_min) $visibility_query[] = '(min-width:'.$visibility_min.'px)';
   if($visibility_max) $visibility_query[] = '(max-width:'.$visibility_max.'px)';
   if($visibility_query){
     $visibility_css .= '@media '.implode(' and ', $visibility_query).'{'.implode('', array_unique($visibility_rules[$visibility_device])).'}';
   }
 }
 $public_css = $css.hibuilder_columns_layout_css($layout).$visibility_css;
 // Global Header/Footer templates remain visible while editing an ordinary
 // page. Their generated rules used to be public-only, so backgrounds and
 // responsive layouts disappeared in the editor even though the live site
 // was correct. Reuse those rules under the global-template wrapper only;
 // the active #hb-canvas keeps its dedicated container-preview renderer.
 $global_template_preview_css = str_replace(
   'body:not(.hibuilder-editing)',
   'body.hibuilder-editing .hibuilder-global-template',
   $public_css
 );
 return $public_css.$global_template_preview_css;
}

function hibuilder_generate_and_cache_layout_css($post_id, $layout){
 $post_id = absint($post_id);
 $layout = wp_kses((string) $layout, hibuilder_allowed_html());
 $css = hibuilder_responsive_layout_css($layout);
 if($post_id) update_post_meta($post_id, HIBUILDER_GENERATED_CSS_META_KEY, [
   'version' => HIBUILDER_GENERATED_CSS_VERSION,
   'css' => $css,
 ]);
 return $css;
}

function hibuilder_get_layout_css($post_id){
 $post_id = absint($post_id);
 if(!$post_id) return '';
 if(metadata_exists('post', $post_id, HIBUILDER_GENERATED_CSS_META_KEY)){
   $cached = get_post_meta($post_id, HIBUILDER_GENERATED_CSS_META_KEY, true);
   if(is_array($cached) && ($cached['version'] ?? '') === HIBUILDER_GENERATED_CSS_VERSION){
     return (string) ($cached['css'] ?? '');
   }
 }
 return hibuilder_responsive_layout_css(wp_kses((string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true), hibuilder_allowed_html()));
}

function hibuilder_prepare_public_layout($layout){
 // Sortable placeholders are temporary editor elements and must never render publicly.
 $layout = preg_replace('/<([a-z][a-z0-9:-]*)\b[^>]*class=(["\'])[^"\']*\b(?:ui-sortable-placeholder|hb-sort-placeholder|hb-sidebar-sort-placeholder)\b[^"\']*\2[^>]*>\s*<\/\1>/is', '', $layout);
 $layout = preg_replace('/<button\b[^>]*\bhb-settings-trigger\b[^>]*>.*?<\/button>/is', '', $layout);
 $layout = preg_replace('/<button\b[^>]*\bhb-delete-trigger\b[^>]*>.*?<\/button>/is', '', $layout);
 $layout = preg_replace('/<button\b[^>]*\bhb-image-edit-trigger\b[^>]*>.*?<\/button>/is', '', $layout);
 $layout = preg_replace('/<button\b[^>]*title=(["\'])(?:Column|Widget) settings\1[^>]*>.*?<\/button>/is', '', $layout);
 $layout = preg_replace('/<button\b[^>]*title=(["\'])Delete widget\1[^>]*>.*?<\/button>/is', '', $layout);
 $layout = preg_replace('/<([a-z][a-z0-9:-]*)\b[^>]*class=(["\'])[^"\']*\b(?:ui-sortable-placeholder|hb-sort-placeholder|hb-sidebar-sort-placeholder)\b[^"\']*\2[^>]*>\s*<\/\1>/is', '', $layout);
 $layout = preg_replace('/\scontenteditable(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/i', '', $layout);
 // Keep data-type: live component rules use it to target each widget's content.
 // Widget attributes are runtime configuration on the public page.
 // Remove builder-only data while preserving their settings.
 $layout = preg_replace('/\sdata-hb-(?!(?:before-after-|countdown-|marquee-|breadcrumb-|cart-|checkout-|account-|shop(?:-|\b)|banner-|gallery-|slider-|carousel-|form-|list-|menu-|map-|video-|button-|border-|accordion-|social-|review-|post-|image-|font-|animation(?:-|\b)|equal-height\b|bg-|particles-|color\b|link-color\b|text-align\b|text-transform\b|letter-spacing\b|line-height\b|width\b|min-height\b|max-height\b|padding\b|margin\b|flex-direction\b|justify-content\b|align-items\b|columns-layout\b|column-count-|column-gap\b|row-gap\b|responsive-id\b|responsive-node\b|visible-))[a-z\-]*=(["\'])?[^"\'>]*\1?/i', '', $layout);
 $layout = preg_replace_callback('/\sclass=(["\'])([^"\']*)\1/i', function($matches){
   $classes = preg_split('/\s+/', $matches[2]);
   $classes = array_filter($classes, function($class){
     return !in_array($class, ['hb-active-widget', 'hb-child-active', 'hb-child-hover', 'hb-nested-widget-active', 'hb-nested-widget-hover', 'hb-column-widget-active', 'hb-column-widget-hover', 'hb-sidebar-drop-target', 'hb-video-drag-source', 'ui-sortable', 'ui-droppable', 'ui-sortable-handle', 'ui-sortable-helper'], true);
   });

   return empty($classes) ? '' : ' class="'.esc_attr(implode(' ', $classes)).'"';
 }, $layout);
 return wp_kses($layout, hibuilder_allowed_html());
}

function hibuilder_render_post_widgets($layout){
 if(hibuilder_woocommerce_widgets_enabled()) $layout = hibuilder_render_dynamic_cart_buttons($layout);
 $layout = hibuilder_render_dynamic_images($layout);
 $layout = hibuilder_render_dynamic_text($layout);
 $layout = hibuilder_render_dynamic_headings($layout);
 $layout = hibuilder_render_breadcrumbs($layout);
 return preg_replace_callback('/<div\b([^>]*)class=(["\'])([^"\']*\bhb-posts-placeholder\b[^"\']*)\2([^>]*)>.*?<\/div>/is', function($matches){
   $attributes = $matches[1].' '.$matches[4];
   $read_attr = function($name, $default = '') use ($attributes){
     if(preg_match('/\b'.preg_quote($name, '/').'=(["\'])(.*?)\1/i', $attributes, $match)){
       return html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
     }
     return $default;
   };

   $custom_classes = array_filter(preg_split('/\s+/', $matches[3]), function($class){
     return $class !== '' && $class !== 'hb-posts-placeholder';
   });
   $custom_classes = array_map('sanitize_html_class', $custom_classes);
   $custom_id = sanitize_html_class($read_attr('id'));
   $custom_style = preg_replace('/[{}<>]/', '', $read_attr('style'));

   $is_products = $read_attr('data-hb-post-source') === 'products';
   if($is_products && !hibuilder_woocommerce_widgets_enabled()){
     return '<div class="hb-posts-runtime hb-products-runtime"><p>'.esc_html__('WooCommerce widgets are disabled in HiBuilder settings.', 'hibuilder').'</p></div>';
   }
 $is_shop = $is_products && $read_attr('data-hb-shop') === '1';
 $shop_settings = [];
 foreach(hibuilder_shop_fields() as $key=>$field) $shop_settings[$key] = $read_attr('data-hb-shop-'.$key, $field[1]);
   if($is_products && !function_exists('wc_get_product')){
     return '<div class="hb-posts-runtime hb-products-runtime"><p>'.esc_html__('Activate WooCommerce to display products.', 'hibuilder').'</p></div>';
   }
   $category = max(0, intval($read_attr('data-hb-post-category', '0')));
   // A category template's Posts widgets follow the archive being viewed.
   if(!$is_products && is_category() && $read_attr('data-hb-current-category') === '1') $category = get_queried_object_id();
   $post_layout = $read_attr('data-hb-post-layout', 'grid') === 'slider' ? 'slider' : 'grid';
   $slider_navigation = in_array($read_attr('data-hb-post-slider-navigation', 'arrows-dots'), ['arrows-dots','arrows','dots','none'], true) ? $read_attr('data-hb-post-slider-navigation', 'arrows-dots') : 'arrows-dots';
   $slider_transition = in_array($read_attr('data-hb-post-slider-transition', 'slide-left'), ['slide-left','slide-right','fade'], true) ? $read_attr('data-hb-post-slider-transition', 'slide-left') : 'slide-left';
   $slider_autoplay = $read_attr('data-hb-post-slider-autoplay', '0') === '1' ? '1' : '0';
   $slider_delay = max(1, floatval($read_attr('data-hb-post-slider-delay', '5')));
   $slider_show = max(1, min(6, intval($read_attr('data-hb-post-slider-show', '1'))));
   $slider_arrow_color = hibuilder_sanitize_color($read_attr('data-hb-post-slider-arrow-color', '#ffffff')) ?: '#ffffff';
   $slider_arrow_background = hibuilder_sanitize_color($read_attr('data-hb-post-slider-arrow-background', '#000000')) ?: '#000000';
   $slider_arrow_background_mode = $read_attr('data-hb-post-slider-arrow-background-mode', 'color') === 'transparent' ? 'transparent' : 'color';
   $slider_arrow_size = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-slider-arrow-size', '34px'))) ?: '34px';
   $slider_arrow_radius = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-slider-arrow-radius', '50%'))) ?: '50%';
   $slider_dot_color = hibuilder_sanitize_color($read_attr('data-hb-post-slider-dot-color', '#8f8f8f')) ?: '#8f8f8f';
   $slider_dot_active_color = hibuilder_sanitize_color($read_attr('data-hb-post-slider-dot-active-color', '#ffffff')) ?: '#ffffff';
   $slider_dot_size = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-slider-dot-size', '9px'))) ?: '9px';
   $per_page = max(1, min(50, intval($read_attr('data-hb-posts-per-page', '4'))));
   $show_image = $read_attr('data-hb-post-show-image', '1') !== '0';
   $show_title = $read_attr('data-hb-post-show-title', '1') !== '0';
   $show_author = $read_attr('data-hb-post-show-author', '1') !== '0';
   $show_date = $read_attr('data-hb-post-show-date', '1') !== '0';
   $show_excerpt = $read_attr('data-hb-post-show-excerpt', '1') !== '0';
   $show_read_more = $read_attr('data-hb-post-show-read-more', '1') !== '0';
   $show_pagination = $read_attr('data-hb-post-show-pagination', '1') !== '0';
   $columns = max(1, min(12, intval($read_attr('data-hb-post-columns', '2'))));
   $background_color = hibuilder_sanitize_color($read_attr('data-hb-post-background-color', '#ffffff')) ?: 'transparent';
   $border_color_value = $read_attr('data-hb-post-border-color', '#e2e5e9');
   $border_color = $border_color_value === '' ? 'transparent' : (hibuilder_sanitize_color($border_color_value) ?: '#e2e5e9');
   $box_shadow = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-box-shadow', 'none'))) ?: 'none';
   $post_padding = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-padding', '20px'))) ?: '0';
   $image_size = sanitize_key($read_attr('data-hb-post-image-size', 'medium_large'));
   $image_size = in_array($image_size, ['thumbnail', 'medium', 'medium_large', 'large', 'full'], true) ? $image_size : 'medium_large';
   $image_align = sanitize_key($read_attr('data-hb-post-image-align', 'center'));
   $image_align = in_array($image_align, ['left', 'center', 'right'], true) ? $image_align : 'center';
   $image_padding = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-image-padding', '0'))) ?: '0';
   $link_color = hibuilder_sanitize_color($read_attr('data-hb-post-link-color', '#17345b')) ?: '#17345b';
   $read_more_text_color = hibuilder_sanitize_color($read_attr('data-hb-post-read-more-text-color', $link_color)) ?: $link_color;
   $read_more_hover_color = hibuilder_sanitize_color($read_attr('data-hb-post-read-more-hover-color', '#ffffff')) ?: '#ffffff';
   $read_more_background_raw = $read_attr('data-hb-post-read-more-background', '');
   $read_more_background = $read_more_background_raw === '' ? 'transparent' : (hibuilder_sanitize_color($read_more_background_raw) ?: 'transparent');
   $read_more_hover_background_raw = $read_attr('data-hb-post-read-more-hover-background', '#17345b');
   $read_more_hover_background = $read_more_hover_background_raw === '' ? 'transparent' : (hibuilder_sanitize_color($read_more_hover_background_raw) ?: '#17345b');
   $read_more_border_style = sanitize_key($read_attr('data-hb-post-read-more-border-style', 'none'));
   $read_more_border_style = in_array($read_more_border_style, ['none', 'solid', 'dashed', 'dotted', 'double'], true) ? $read_more_border_style : 'none';
   $read_more_border_width = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-read-more-border-width', '1px'))) ?: '1px';
   $read_more_border_color = hibuilder_sanitize_color($read_attr('data-hb-post-read-more-border-color', $link_color)) ?: $link_color;
   $read_more_hover_border_color = hibuilder_sanitize_color($read_attr('data-hb-post-read-more-hover-border-color', $read_more_hover_background)) ?: $read_more_hover_background;
   $read_more_border_radius = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-read-more-border-radius', '4px'))) ?: '4px';
   $pagination_font_size = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-pagination-font-size', '16px'))) ?: '16px';
   $pagination_text_color = hibuilder_sanitize_color($read_attr('data-hb-post-pagination-text-color', $link_color)) ?: $link_color;
   $pagination_border_raw = $read_attr('data-hb-post-pagination-border-color', '#d7dbe0');
   $pagination_border_color = $pagination_border_raw === '' ? 'transparent' : (hibuilder_sanitize_color($pagination_border_raw) ?: '#d7dbe0');
   $pagination_spacing = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-pagination-spacing', '8px'))) ?: '0';
   $pagination_background = hibuilder_sanitize_color($read_attr('data-hb-post-pagination-background', '#ffffff')) ?: 'transparent';
   $pagination_active_color = hibuilder_sanitize_color($read_attr('data-hb-post-pagination-active-color', '#ffffff')) ?: '#ffffff';
   $pagination_active_background = hibuilder_sanitize_color($read_attr('data-hb-post-pagination-active-background', '#17345b')) ?: '#17345b';
   $pagination_radius = preg_replace('/[;{}<>]/', '', sanitize_text_field($read_attr('data-hb-post-pagination-radius', '4px'))) ?: '0';
   $widget_id = sanitize_key($read_attr('data-hb-post-widget-id', 'posts')) ?: 'posts';
   $page_parameter = 'hbpg_'.$widget_id;
   $configured_page = max(0, intval($read_attr('data-hb-post-page', '0')));
   // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only pagination query parameter.
   $current_page = $configured_page ?: (isset($_GET[$page_parameter]) ? max(1, absint(wp_unslash($_GET[$page_parameter]))) : 1);
   $query_args = [
     'post_type' => $is_products ? 'product' : 'post',
     'post_status' => 'publish',
     // Bound slider results as this renderer also serves public AJAX requests.
     'posts_per_page' => $post_layout === 'slider' ? 50 : $per_page,
     'paged' => $current_page,
     'ignore_sticky_posts' => true,
   ];
   if($is_products){
     // Match catalog visibility, including the store's out-of-stock preference.
     $visibility = wc_get_product_visibility_term_ids();
     $excluded = [$visibility['exclude-from-catalog']];
     if(get_option('woocommerce_hide_out_of_stock_items') === 'yes'){
       $excluded[] = $visibility['outofstock'];
     }
     // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- WooCommerce catalog visibility uses taxonomy terms; this paginated query must exclude hidden products.
     $query_args['tax_query'] = [[
       'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id',
       'terms' => $excluded, 'operator' => 'NOT IN',
     ]];
     $query_args['has_password'] = false;
     $query_args['posts_per_page'] = $per_page;
     if($category){
       $query_args['tax_query'][] = ['taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $category];
     }
   }elseif($category){
     $query_args['cat'] = $category;
   }

   if($is_shop){
 $sort_parameter = 'hbsort_'.$widget_id;
 $sort = $shop_settings['order'];
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only sorting; the value is sanitized and checked against the fixed sorting options below.
 if(isset($_GET[$sort_parameter]) && is_string($_GET[$sort_parameter])) $sort = sanitize_key(wp_unslash($_GET[$sort_parameter]));
 if(!isset(hibuilder_shop_orders()[$sort])) $sort = 'menu_order';
 $ordering = explode('-', $sort);
 $query_args = array_merge($query_args, WC()->query->get_catalog_ordering_args($ordering[0], in_array($sort, ['price','menu_order'], true) ? 'ASC' : ($ordering[1] ?? 'DESC')));
 }
 $posts = new WP_Query($query_args);
   // A category change can leave an old widget pagination parameter in the URL.
   // Fall back to page one instead of showing an empty widget for an invalid page.
   if(!$posts->have_posts() && $current_page > 1){
     $current_page = 1;
     $query_args['paged'] = 1;
     $posts = new WP_Query($query_args);
   }
   if($is_shop) WC()->query->remove_ordering_args();
   ob_start();
   $runtime_config = [
     'source' => $is_products ? 'products' : 'posts',
     'category' => $category, 'layout' => $post_layout, 'slider_navigation' => $slider_navigation, 'slider_transition' => $slider_transition, 'slider_autoplay' => $slider_autoplay, 'slider_delay' => $slider_delay, 'slider_arrow_color' => $slider_arrow_color, 'slider_arrow_background' => $slider_arrow_background, 'slider_arrow_background_mode' => $slider_arrow_background_mode, 'slider_arrow_size' => $slider_arrow_size, 'slider_arrow_radius' => $slider_arrow_radius, 'slider_dot_color' => $slider_dot_color, 'slider_dot_active_color' => $slider_dot_active_color, 'slider_dot_size' => $slider_dot_size, 'per_page' => $per_page, 'show_image' => $show_image ? 1 : 0,
     'slider_show' => $slider_show,
     'show_title' => $show_title ? 1 : 0, 'show_author' => $show_author ? 1 : 0,
     'show_date' => $show_date ? 1 : 0, 'show_excerpt' => $show_excerpt ? 1 : 0,
     'show_read_more' => $show_read_more ? 1 : 0, 'columns' => $columns,
     'show_pagination' => $show_pagination ? 1 : 0,
     'background_color' => $background_color === 'transparent' ? '' : $background_color,
     'border_color' => $border_color === 'transparent' ? '' : $border_color,
     'box_shadow' => $box_shadow, 'post_padding' => $post_padding,
     'image_size' => $image_size, 'image_align' => $image_align,
     'image_padding' => $image_padding, 'link_color' => $link_color,
     'read_more_text_color' => $read_more_text_color, 'read_more_hover_color' => $read_more_hover_color,
     'read_more_background' => $read_more_background === 'transparent' ? '' : $read_more_background,
     'read_more_hover_background' => $read_more_hover_background === 'transparent' ? '' : $read_more_hover_background,
     'read_more_border_style' => $read_more_border_style, 'read_more_border_width' => $read_more_border_width,
     'read_more_border_color' => $read_more_border_color, 'read_more_hover_border_color' => $read_more_hover_border_color,
     'read_more_border_radius' => $read_more_border_radius,
     'widget_id' => $widget_id,
     'pagination_font_size' => $pagination_font_size, 'pagination_text_color' => $pagination_text_color,
     'pagination_border_color' => $pagination_border_color === 'transparent' ? '' : $pagination_border_color,
     'pagination_spacing' => $pagination_spacing, 'pagination_background' => $pagination_background,
     'pagination_active_color' => $pagination_active_color,
     'pagination_active_background' => $pagination_active_background,
     'pagination_radius' => $pagination_radius,
   ];
   $runtime_class = trim('hb-posts-runtime hb-posts-layout-'.$post_layout.' '.implode(' ', $custom_classes));
   if($is_products){ $runtime_class .= ' hb-products-runtime'; }
 if($is_shop){ $runtime_class .= ' hb-shop-runtime'; $custom_style .= ';'.hibuilder_shop_styles($shop_settings); }
   $slider_style = '--hb-post-slider-show:'.$slider_show.';--hb-post-slider-arrow-color:'.$slider_arrow_color.';--hb-post-slider-arrow-background:'.($slider_arrow_background_mode === 'transparent' ? 'transparent' : $slider_arrow_background).';--hb-post-slider-arrow-size:'.$slider_arrow_size.';--hb-post-slider-arrow-radius:'.$slider_arrow_radius.';--hb-post-slider-dot-color:'.$slider_dot_color.';--hb-post-slider-dot-active-color:'.$slider_dot_active_color.';--hb-post-slider-dot-size:'.$slider_dot_size.';';
   echo '<div class="'.esc_attr($runtime_class).'"'.($custom_id ? ' id="'.esc_attr($custom_id).'"' : '').' style="'.esc_attr($slider_style.$custom_style).'" data-hb-post-slider-navigation="'.esc_attr($slider_navigation).'" data-hb-post-slider-transition="'.esc_attr($slider_transition).'" data-hb-post-slider-autoplay="'.esc_attr($slider_autoplay).'" data-hb-post-slider-delay="'.esc_attr($slider_delay).'" data-hb-post-slider-show="'.esc_attr($slider_show).'" data-post-config="'.esc_attr(wp_json_encode($runtime_config)).'">';
   if($is_shop) hibuilder_shop_toolbar($shop_settings, $posts->found_posts, $current_page, $per_page, $sort_parameter, $sort);
   echo '<div class="hb-posts-list" style="--hb-post-columns:'.esc_attr($columns).';--hb-post-background:'.esc_attr($background_color).';--hb-post-border:'.esc_attr($border_color).';--hb-post-shadow:'.esc_attr($box_shadow).';--hb-post-padding:'.esc_attr($post_padding).';--hb-post-image-padding:'.esc_attr($image_padding).';--hb-post-link-color:'.esc_attr($link_color).';--hb-read-more-text:'.esc_attr($read_more_text_color).';--hb-read-more-hover-text:'.esc_attr($read_more_hover_color).';--hb-read-more-background:'.esc_attr($read_more_background).';--hb-read-more-hover-background:'.esc_attr($read_more_hover_background).';--hb-read-more-border-style:'.esc_attr($read_more_border_style).';--hb-read-more-border-width:'.esc_attr($read_more_border_width).';--hb-read-more-border-color:'.esc_attr($read_more_border_color).';--hb-read-more-hover-border-color:'.esc_attr($read_more_hover_border_color).';--hb-read-more-border-radius:'.esc_attr($read_more_border_radius).'">';
   if($posts->have_posts()){
     while($posts->have_posts()){
       $posts->the_post();
       if($is_products){
         $product = wc_get_product(get_the_ID());
         if(!$product){ continue; }
         echo '<article class="hb-post-card hb-product-card'.($post_layout === 'slider' && $posts->current_post < $slider_show ? ' is-active' : '').'">';
         if($show_image){
           echo '<a class="hb-post-thumbnail hb-post-image-align-'.esc_attr($image_align).' hb-post-image-size-'.esc_attr($image_size).'" href="'.esc_url($product->get_permalink()).'">'.wp_kses_post($product->get_image($image_size)).'</a>';
         }
         echo '<div class="hb-post-card-content">';
         if($show_title){ echo '<h3 class="hb-post-title"><a href="'.esc_url($product->get_permalink()).'">'.esc_html($product->get_name()).'</a></h3>'; }
         // Shared card controls: author controls price; date controls rating for products.
         if($show_author){ echo '<div class="hb-product-price">'.wp_kses_post($product->get_price_html()).'</div>'; }
         if($show_date && $product->get_rating_count()){
           /* translators: 1: Average product rating out of five, 2: Number of product reviews. */
           echo '<div class="hb-product-rating">'.esc_html(sprintf(__('Rated %1$s out of 5 (%2$d reviews)', 'hibuilder'), $product->get_average_rating(), $product->get_review_count())).'</div>';
         }
         if($show_excerpt){ echo '<div class="hb-post-excerpt">'.esc_html(wp_trim_words(wp_strip_all_tags($product->get_short_description()), 24)).'</div>'; }
         if($show_read_more){
           echo '<a class="hb-post-read-more" href="'.esc_url($product->add_to_cart_url()).'" aria-label="'.esc_attr(wp_strip_all_tags($product->add_to_cart_description())).'" rel="nofollow">'.esc_html($product->add_to_cart_text()).'</a>';
         }
         echo '</div></article>';
         continue;
       }
       echo '<article class="hb-post-card'.($post_layout === 'slider' && $posts->current_post < $slider_show ? ' is-active' : '').'">';
       if($show_image && has_post_thumbnail()){
         echo '<a class="hb-post-thumbnail hb-post-image-align-'.esc_attr($image_align).' hb-post-image-size-'.esc_attr($image_size).'" href="'.esc_url(get_permalink()).'">'.get_the_post_thumbnail(get_the_ID(), $image_size).'</a>';
       }
       echo '<div class="hb-post-card-content">';
       if($show_title){
         echo '<h3 class="hb-post-title"><a href="'.esc_url(get_permalink()).'">'.esc_html(get_the_title()).'</a></h3>';
       }
       if($show_author || $show_date){
         echo '<div class="hb-post-meta">';
         if($show_author){
           echo '<span class="hb-post-author">'.esc_html(get_the_author()).'</span>';
         }
         if($show_author && $show_date){
           echo '<span class="hb-post-meta-separator" aria-hidden="true"> &middot; </span>';
         }
         if($show_date){
           echo '<span class="hb-post-date">'.esc_html(get_the_date()).'</span>';
         }
         echo '</div>';
       }
       if($show_excerpt){
         echo '<div class="hb-post-excerpt">'.wp_kses_post(wp_trim_words(get_the_excerpt(), 24)).'</div>';
       }
       if($show_read_more){
         echo '<a class="hb-post-read-more" href="'.esc_url(get_permalink()).'">'.esc_html__('Read More', 'hibuilder').'</a>';
       }
       echo '</div></article>';
     }
   }else{
     echo '<p class="hb-posts-empty">'.esc_html($is_products ? __('No products found.', 'hibuilder') : __('No posts found.', 'hibuilder')).'</p>';
   }
   echo '</div>';

   if($post_layout === 'slider' && $posts->post_count > 1){
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icon markup comes from a fixed internal SVG map.
     echo '<button type="button" class="hb-post-slider-nav hb-post-slider-prev" aria-label="'.esc_attr($is_products ? __('Previous product', 'hibuilder') : __('Previous post', 'hibuilder')).'">'.hibuilder_icon('chevron-left').'</button>';
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icon markup comes from a fixed internal SVG map.
     echo '<button type="button" class="hb-post-slider-nav hb-post-slider-next" aria-label="'.esc_attr($is_products ? __('Next product', 'hibuilder') : __('Next post', 'hibuilder')).'">'.hibuilder_icon('chevron-right').'</button>';
     echo '<div class="hb-post-slider-dots">';
     $post_slider_pages = max(1, $posts->post_count);
     for($post_dot = 0; $post_dot < $post_slider_pages; $post_dot++){
       /* translators: %d: one-based slide number. */
       $post_dot_label = sprintf($is_products ? __('Show product %d', 'hibuilder') : __('Show post %d', 'hibuilder'), $post_dot + 1);
       echo '<button type="button" class="hb-post-slider-dot'.($post_dot === 0 ? ' is-active' : '').'" data-index="'.esc_attr($post_dot).'" aria-label="'.esc_attr($post_dot_label).'"></button>';
     }
     echo '</div>';
   }

   if($post_layout !== 'slider' && $show_pagination && $posts->max_num_pages > 1){
     $base = str_replace('999999999', '%#%', esc_url(add_query_arg($page_parameter, '999999999')));
     echo '<nav class="hb-post-pagination" style="--hb-pagination-font-size:'.esc_attr($pagination_font_size).';--hb-pagination-text:'.esc_attr($pagination_text_color).';--hb-pagination-border:'.esc_attr($pagination_border_color).';--hb-pagination-spacing:'.esc_attr($pagination_spacing).';--hb-pagination-background:'.esc_attr($pagination_background).';--hb-pagination-active-text:'.esc_attr($pagination_active_color).';--hb-pagination-active-background:'.esc_attr($pagination_active_background).';--hb-pagination-radius:'.esc_attr($pagination_radius).'" aria-label="'.esc_attr($is_products ? __('Products pagination', 'hibuilder') : __('Posts pagination', 'hibuilder')).'">';
     echo wp_kses_post(paginate_links([
       'base' => $base,
       'format' => '',
       'current' => $current_page,
       'total' => $posts->max_num_pages,
       'type' => 'list',
       'prev_text' => '<span aria-hidden="true">&lsaquo;</span><span class="screen-reader-text">'.esc_html__('Previous page', 'hibuilder').'</span>',
       'next_text' => '<span aria-hidden="true">&rsaquo;</span><span class="screen-reader-text">'.esc_html__('Next page', 'hibuilder').'</span>',
     ]));
     echo '</nav>';
   }
   echo '</div>';
   wp_reset_postdata();
   return ob_get_clean();
 }, $layout);
}

function hibuilder_render_shortcode_widgets($layout){
 return preg_replace_callback('/<div\b([^>]*)class=(["\'])([^"\']*\bhb-shortcode\b[^"\']*)\2([^>]*)>.*?<\/div>/is', function($matches){
   $attributes = $matches[1].' '.$matches[4];
   $shortcode = '';
   if(preg_match('/\bdata-hb-shortcode=(["\'])(.*?)\1/is', $attributes, $attribute_match)){
     $shortcode = html_entity_decode($attribute_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
   }
   $opening = '<div'.$matches[1].'class='.$matches[2].$matches[3].$matches[2].$matches[4].'>';
   return $opening.($shortcode !== '' ? wp_kses(do_shortcode($shortcode), hibuilder_allowed_html()) : '').'</div>';
 }, $layout);
}

function hibuilder_render_header_widgets($layout){
 $home_url = home_url('/');
 $site_name = get_bloginfo('name');
 $site_tagline = get_bloginfo('description');
 $logo_id = (int) get_theme_mod('custom_logo');
 $default_logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : '';
 $layout = preg_replace_callback('/<a\b([^>]*)class=(["\'])([^"\']*\bhb-site-logo\b[^"\']*)\2([^>]*)>.*?<\/a>/is', function($matches) use ($home_url, $default_logo_url, $site_name, $site_tagline){
   $source_attributes = $matches[1].' '.$matches[4];
   $get_attribute = function($name, $default = '') use ($source_attributes){
     return preg_match('/\b'.preg_quote($name, '/').'=(["\'])(.*?)\1/is', $source_attributes, $attribute_match) ? html_entity_decode($attribute_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8') : $default;
   };
   $logo_url = $get_attribute('data-hb-logo-url', $default_logo_url);
   $title = $get_attribute('data-hb-logo-title', $site_name);
   $tagline = $get_attribute('data-hb-logo-tagline', $site_tagline);
   $show_title = $get_attribute('data-hb-logo-show-title', '1') !== '0';
   $show_tagline = $get_attribute('data-hb-logo-show-tagline', '0') === '1';
   $logo_html = $logo_url !== '' ? '<img class="hb-site-logo-image" src="'.esc_url($logo_url).'" alt="'.esc_attr($title).'">' : '';
   if($show_title || $show_tagline){
     $logo_html .= '<span class="hb-site-logo-copy">'.($show_title ? '<span class="hb-site-logo-name">'.esc_html($title).'</span>' : '').($show_tagline ? '<span class="hb-site-logo-tagline">'.esc_html($tagline).'</span>' : '').'</span>';
   }
   $attributes = preg_replace('/\s(?:href|aria-label)=(["\']).*?\1/i', '', $matches[1].' '.$matches[4]);
   return '<a'.$attributes.' class='.$matches[2].$matches[3].$matches[2].' href="'.esc_url($home_url).'" aria-label="'.esc_attr($site_name).'">'.$logo_html.'</a>';
 }, $layout);
 $layout = preg_replace_callback('/<form\b([^>]*)class=(["\'])([^"\']*\bhb-header-search\b[^"\']*)\2([^>]*)>.*?<\/form>/is', function($matches) use ($home_url){
   $raw_attributes = $matches[1].' '.$matches[4];
   $attributes = preg_replace('/\s(?:action|method|role)=(["\']).*?\1/i', '', $raw_attributes);
   $search_id = wp_unique_id('hb-header-search-');
   $custom_icon = '';
   if(preg_match('/\sdata-hb-search-icon-url=(["\'])(.*?)\1/i', $raw_attributes, $icon_match)){
     $custom_icon = esc_url($icon_match[2]);
   }
   $icon_html = $custom_icon !== '' ? '<img class="hb-search-icon-image" src="'.$custom_icon.'" alt="">' : hibuilder_icon('search');
   return '<form'.$attributes.' class='.$matches[2].$matches[3].$matches[2].' action="'.esc_url($home_url).'" method="get" role="search"><label class="screen-reader-text" for="'.esc_attr($search_id).'">'.esc_html__('Search for:', 'hibuilder').'</label><input id="'.esc_attr($search_id).'" type="search" name="s" placeholder="'.esc_attr__('Search...', 'hibuilder').'" value=""><button type="submit" aria-label="'.esc_attr__('Search', 'hibuilder').'">'.$icon_html.'</button></form>';
 }, $layout);
 $cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : $home_url;
 $cart_count = function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
 $layout = preg_replace_callback('/<a\b([^>]*)class=(["\'])([^"\']*\bhb-cart-icon\b[^"\']*)\2([^>]*)>.*?<\/a>/is', function($matches) use ($cart_url, $cart_count){
   $raw_attributes = $matches[1].' '.$matches[4];
   $custom_icon = '';
   $icon_style = 'shopping-cart';
   if(preg_match('/\sdata-hb-cart-icon-url=(["\'])(.*?)\1/i', $raw_attributes, $icon_match)){
     $custom_icon = esc_url_raw(html_entity_decode($icon_match[2], ENT_QUOTES, get_bloginfo('charset')));
   }
   if(preg_match('/\sdata-hb-cart-icon-style=(["\'])(.*?)\1/i', $raw_attributes, $style_match)){
     $submitted_style = sanitize_key(html_entity_decode($style_match[2], ENT_QUOTES, get_bloginfo('charset')));
     if($submitted_style === 'none' || hibuilder_lucide_icon_body($submitted_style) !== '') $icon_style = $submitted_style;
   }
   $attributes = preg_replace('/\s(?:href|aria-label)=(["\']).*?\1/i', '', $raw_attributes);
   $icon = $custom_icon !== '' ? '<img class="hb-cart-icon-image" src="'.esc_url($custom_icon).'" alt="">' : hibuilder_icon($icon_style);
   $count_hidden = $cart_count > 0 ? '' : ' hidden';
   return '<a'.$attributes.' class='.$matches[2].$matches[3].$matches[2].' href="'.esc_url($cart_url).'" aria-label="'.esc_attr__('View shopping cart', 'hibuilder').'">'.$icon.'<span class="hb-cart-icon-count"'.$count_hidden.'>'.esc_html($cart_count).'</span></a>';
 }, $layout);
 return $layout;
}

add_filter('woocommerce_add_to_cart_fragments', function($fragments){
 if(!hibuilder_woocommerce_widgets_enabled()) return $fragments;
 $count = function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
 $fragments['.hb-cart-icon-count'] = '<span class="hb-cart-icon-count"'.($count > 0 ? '' : ' hidden').'>'.esc_html($count).'</span>';
 return $fragments;
});

// Expand only the fixed WooCommerce widgets after saved markup has passed KSES.
// WooCommerce owns the generated forms, block directives, and payment integrations.
function hibuilder_render_woocommerce_widgets($layout){
 if(!hibuilder_woocommerce_widgets_enabled()){
   $notice = '<div class="hb-woocommerce-disabled"><p>'.esc_html__('WooCommerce widgets are disabled in HiBuilder settings.', 'hibuilder').'</p></div>';
   $layout = preg_replace('/<div\b[^>]*class=(["\'])[^"\']*\bhb-(?:cart|checkout|account)-placeholder\b[^"\']*\1[^>]*>.*?<\/div>/is', $notice, $layout);
   $layout = preg_replace('/<a\b[^>]*(?:\bhb-cart-icon\b|\bdata-hb-button-cart=(["\'])1\1)[^>]*>.*?<\/a>/is', '', $layout);
   return $layout;
 }
 $layout = hibuilder_render_cart_widgets($layout);
 $layout = hibuilder_render_checkout_widgets($layout);
 return hibuilder_render_account_widgets($layout);
}

function hibuilder_template_matches_request($template_id){
 $condition = get_post_meta($template_id, HIBUILDER_TEMPLATE_CONDITION_META_KEY, true) ?: 'all';
 if($condition === 'all') return true;
 if($condition === 'front') return is_front_page();
 if($condition === 'singular') return is_singular() && !is_singular('hibuilder_template');
 if($condition === 'archive') return is_archive() || is_search() || is_home();
 if($condition === 'specific'){
   $targets = array_filter(array_map('absint', explode(',', (string) get_post_meta($template_id, HIBUILDER_TEMPLATE_TARGETS_META_KEY, true))));
   if(empty($targets)) return false;
   return is_singular() && in_array(hibuilder_get_current_post_id(), $targets, true);
 }
 return false;
}

function hibuilder_get_active_template_id($type){
 static $resolved = [];
 $type = $type === 'footer' ? 'footer' : 'header';
 if(array_key_exists($type, $resolved)) return $resolved[$type];
 if(is_admin() || is_singular('hibuilder_template')) return $resolved[$type] = 0;

 $ids = get_posts([
   'post_type' => 'hibuilder_template',
   'post_status' => 'publish',
   'posts_per_page' => -1,
   'fields' => 'ids',
   'orderby' => 'modified',
   'order' => 'DESC',
 ]);
 $priority = ['specific' => 5, 'front' => 4, 'singular' => 3, 'archive' => 2, 'all' => 1];
 $best_id = 0;
 $best_priority = 0;
 foreach($ids as $id){
   $template_type = get_post_meta($id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'header';
   if($template_type !== $type || get_post_meta($id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) === '0') continue;
    if(trim((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true)) === '') continue;
   if(!hibuilder_template_matches_request($id)) continue;
   $condition = get_post_meta($id, HIBUILDER_TEMPLATE_CONDITION_META_KEY, true) ?: 'all';
   $current_priority = $priority[$condition] ?? 0;
   if($current_priority > $best_priority){
     $best_id = $id;
     $best_priority = $current_priority;
   }
 }
 return $resolved[$type] = $best_id;
}

function hibuilder_has_configured_template($type){
 $type = $type === 'footer' ? 'footer' : 'header';
 if(is_admin() || is_singular('hibuilder_template')) return false;

 $ids = get_posts([
   'post_type' => 'hibuilder_template',
   'post_status' => 'publish',
   'posts_per_page' => -1,
   'fields' => 'ids',
   'no_found_rows' => true,
 ]);
 foreach($ids as $id){
   $template_type = get_post_meta($id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'header';
    if($template_type === $type && get_post_meta($id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) !== '0' && trim((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true)) !== '' && hibuilder_template_matches_request($id)) return true;
 }
 return false;
}

function hibuilder_get_rendered_template($type){
 $template_id = hibuilder_get_active_template_id($type);
 if(!$template_id) return '';
 $layout = (string) get_post_meta($template_id, HIBUILDER_LAYOUT_META_KEY, true);
 if($layout === '') return '';
 $layout = hibuilder_normalize_responsive_css_colors($layout);
 $layout = wp_kses($layout, hibuilder_allowed_html());
 $layout = hibuilder_apply_saved_column_styles($layout);
 $layout = hibuilder_render_post_widgets($layout);
 $layout = hibuilder_render_shortcode_widgets($layout);
 $layout = hibuilder_render_header_widgets($layout);
 return hibuilder_render_woocommerce_widgets(hibuilder_prepare_public_layout($layout));
}

function hibuilder_output_global_template($type){
 static $rendered = [];
 $type = $type === 'footer' ? 'footer' : 'header';
 $preview_post_id = hibuilder_get_current_post_id();
 if(hibuilder_is_builder_mode($preview_post_id) && get_post_type($preview_post_id) === 'hibuilder_template'){
   $preview_type = get_post_meta($preview_post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'header';
   if($preview_type === $type) return;
 }
 if(!empty($rendered[$type])) return;
 $layout = hibuilder_get_rendered_template($type);
 if($layout === '') return;
 $rendered[$type] = true;
 $tag = $type === 'header' ? 'header' : 'footer';
 $template_id = hibuilder_get_active_template_id($type);
 $settings = hibuilder_get_page_settings($template_id);
 $classes = 'hibuilder-global-template hibuilder-global-'.$type.' hibuilder-template-width-'.$settings['template_width'].' hibuilder-template-position-'.$settings['template_position'];
 if($settings['template_transparent'] === '1') $classes .= ' is-transparent';
 $style = '--hb-template-z-index:'.$settings['template_z_index'].';--hb-template-background:'.$settings['template_background'].';';
 echo '<'.$tag.' class="'.esc_attr($classes).'" style="'.esc_attr($style).'" data-hibuilder-template="'.esc_attr($template_id).'">'.$layout.'</'.$tag.'>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Saved layout is KSES filtered before fixed WooCommerce widgets render.
}

add_action('wp_body_open', function(){ hibuilder_output_global_template('header'); }, 20);
add_action('wp_footer', function(){ hibuilder_output_global_template('footer'); }, 5);
add_shortcode('hibuilder_header', function(){ return hibuilder_get_rendered_template('header'); });
add_shortcode('hibuilder_footer', function(){ return hibuilder_get_rendered_template('footer'); });

add_action('wp_enqueue_scripts', function(){
 $replace_header = (bool) hibuilder_get_active_template_id('header');
 $replace_footer = (bool) hibuilder_get_active_template_id('footer');
 $preview_post_id = hibuilder_get_current_post_id();
 if(hibuilder_is_builder_mode($preview_post_id) && get_post_type($preview_post_id) === 'hibuilder_template'){
   $preview_type = get_post_meta($preview_post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) ?: 'header';
   $replace_header = $replace_header || $preview_type === 'header';
   $replace_footer = $replace_footer || $preview_type === 'footer';
 }
 if(!$replace_header && !$replace_footer) return;
 wp_enqueue_style('hibuilder-template-css', plugin_dir_url(__FILE__).'assets/css/theme-templates.css', [], HIBUILDER_VERSION);
 wp_enqueue_script('hibuilder-template-js', plugin_dir_url(__FILE__).'assets/js/theme-templates.js', [], (string) filemtime(plugin_dir_path(__FILE__).'assets/js/theme-templates.js'), true);
 wp_localize_script('hibuilder-template-js', 'hibuilderTemplateData', ['replaceHeader' => $replace_header, 'replaceFooter' => $replace_footer]);
}, 100);

add_filter('body_class', function($classes){
 if(is_singular()){
   $post_id = hibuilder_get_current_post_id();
   if($post_id){
     $settings = hibuilder_get_page_settings($post_id);
     $classes[] = 'hibuilder-page-mode-'.$settings['layout'];
     if($settings['hide_title'] === '1'){
       $classes[] = 'hibuilder-hide-title';
     }
     $page_template = hibuilder_get_page_template_slug($post_id);
      if(get_post_type($post_id) === 'hibuilder_template'){
        $builder_template_type = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'footer' ? 'footer' : 'header';
        $classes[] = 'hibuilder-hicanvas';
        $classes[] = 'hibuilder-hicanvas-full';
        $classes[] = 'hibuilder-header-footer-canvas';
        $classes[] = 'hibuilder-template-'.$builder_template_type.'-canvas';
      } elseif(isset(hibuilder_page_templates()[$page_template])){
        $classes[] = 'hibuilder-hicanvas';
       $classes[] = $page_template === HIBUILDER_CANVAS_SIDEBAR_TEMPLATE ? 'hibuilder-hicanvas-sidebar' : 'hibuilder-hicanvas-full';
     }
   }
 }

  $global_template_id = hibuilder_get_active_global_template_id();
  if($global_template_id){
    $global_page_template = hibuilder_get_page_template_slug($global_template_id);
    $classes[] = 'hibuilder-hicanvas';
    $classes[] = $global_page_template === HIBUILDER_CANVAS_SIDEBAR_TEMPLATE ? 'hibuilder-hicanvas-sidebar' : 'hibuilder-hicanvas-full';
  }

 if(hibuilder_is_builder_mode()){
   $classes[] = 'hibuilder-editing';
   if(is_singular(['hibuilder_template', 'hibuilder_global'])){
     $classes[] = 'hibuilder-hide-title';
   }
 }

 return array_values(array_unique($classes));
});

function hibuilder_get_view_url($post_id){
 if(in_array(get_post_type($post_id), ['hibuilder_template', 'hibuilder_global'], true)){
   return add_query_arg([
     'post_type' => get_post_type($post_id),
     'p' => absint($post_id),
   ], home_url('/'));
 }
 if(get_post_status($post_id) !== 'publish'){
   $preview_url = get_preview_post_link($post_id);
   if($preview_url) return $preview_url;
 }
 return get_permalink($post_id);
}

function hibuilder_get_builder_url($post_id){
 return add_query_arg('hibuilder', '1', hibuilder_get_view_url($post_id));
}

function hibuilder_is_built_post($post_id){
 return $post_id && metadata_exists('post', $post_id, HIBUILDER_LAYOUT_META_KEY);
}

/** Detect pages owned by another visual builder. Gutenberg is intentionally excluded. */
function hibuilder_get_third_party_builder($post_id){
 $post_id = absint($post_id);
 if(!$post_id || hibuilder_is_built_post($post_id)) return '';
 if(!in_array(get_post_type($post_id), ['page', 'post'], true)) return '';

 $has_meta_value = static function($key) use ($post_id){
   $value = get_post_meta($post_id, $key, true);
   return is_array($value) ? !empty($value) : trim((string) $value) !== '';
 };
 $meta_equals = static function($key, $values) use ($post_id){
   return in_array(strtolower(trim((string) get_post_meta($post_id, $key, true))), $values, true);
 };

 if($meta_equals('_elementor_edit_mode', ['builder']) || $has_meta_value('_elementor_data')) return 'elementor';
 if($meta_equals('_et_pb_use_builder', ['on', '1', 'yes', 'true'])) return 'divi';
 if($meta_equals('_fl_builder_enabled', ['1', 'yes', 'true']) || $has_meta_value('_fl_builder_data')) return 'beaver-builder';
 if($meta_equals('_wpb_vc_js_status', ['true', '1', 'yes']) || $meta_equals('_vc_post_settings', ['true'])) return 'wpbakery';
 if($has_meta_value('_bricks_page_content_2') || $has_meta_value('_bricks_page_content')) return 'bricks';
 if($has_meta_value('ct_builder_shortcodes') || $has_meta_value('ct_builder_json')) return 'oxygen';
 if($has_meta_value('_breakdance_data')) return 'breakdance';

 $content = (string) get_post_field('post_content', $post_id, 'raw');
 if(strpos($content, '[et_pb_') !== false) return 'divi';
 if(preg_match('/\[(?:vc_row|vc_column|vc_section)\b/i', $content)) return 'wpbakery';
 if(preg_match('/\[(?:fl_builder_insert_layout|fl_builder_insert_module)\b/i', $content)) return 'beaver-builder';

 return (string) apply_filters('hibuilder_third_party_builder', '', $post_id);
}

/* A HiBuilder layout is edited in HiBuilder, not in Gutenberg's block canvas. */
add_filter('use_block_editor_for_post', function($use_block_editor, $post){
 if($post instanceof WP_Post && hibuilder_is_built_post($post->ID)) return false;
 return $use_block_editor;
}, 100, 2);

function hibuilder_get_current_post_id(){
 $post_id = get_queried_object_id();
 return $post_id ? $post_id : get_the_ID();
}

function hibuilder_is_builder_mode($post_id = 0){
 $post_id = $post_id ? $post_id : hibuilder_get_current_post_id();
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL flag; access is separately capability checked.
 return is_singular() && !hibuilder_get_third_party_builder($post_id) && isset($_GET['hibuilder']) && $_GET['hibuilder'] === '1' && current_user_can('edit_post', $post_id);
}

add_filter('redirect_canonical', function($redirect_url){
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL flag used to preserve the builder route.
 if(isset($_GET['hibuilder']) && $_GET['hibuilder'] === '1'){
   return false;
 }

 return $redirect_url;
});

add_action('wp_enqueue_scripts', function(){
 $post_id = hibuilder_get_current_post_id();
 $can_edit = current_user_can('edit_post', $post_id);
 $builder_mode = hibuilder_is_builder_mode($post_id);

 if(hibuilder_performance_mode_enabled() && !$builder_mode && !hibuilder_page_uses_frontend_assets()) return;

  if($post_id && (get_post_type($post_id) === 'hibuilder_template' || isset(hibuilder_page_templates()[hibuilder_get_page_template_slug($post_id)]))){
    wp_enqueue_style('hibuilder-hicanvas', plugin_dir_url(__FILE__).'assets/css/hicanvas.css', [], (string) filemtime(plugin_dir_path(__FILE__).'assets/css/hicanvas.css'));
 }
 wp_enqueue_style('hibuilder-css', plugin_dir_url(__FILE__).'assets/css/builder.css', [], (string) filemtime(plugin_dir_path(__FILE__).'assets/css/builder.css'));
 wp_add_inline_style('hibuilder-css', hibuilder_global_typography_css());
 wp_add_inline_style('hibuilder-css', hibuilder_responsive_foundation_css());
 if($post_id) wp_add_inline_style('hibuilder-css', hibuilder_page_settings_css($post_id));
 $font_ids = array_filter(array_merge([$post_id, hibuilder_get_active_template_id('header'), hibuilder_get_active_template_id('footer')], function_exists('hibuilder_get_active_popup_ids') ? hibuilder_get_active_popup_ids() : []));
 $template_fonts = [];
 foreach(array_unique($font_ids) as $layout_id){
   // The editor applies its in-memory responsive state immediately. Loading
   // the active layout's last saved generated CSS would let stale !important
   // rules mask a new control value. Other saved layouts (notably the global
   // Header/Footer shown around a Page Builder canvas) still need their CSS.
   $is_active_editor_layout = $builder_mode && absint($layout_id) === absint($post_id);
   if(!$is_active_editor_layout){
     $responsive_css = hibuilder_get_layout_css($layout_id);
     if($responsive_css !== '') wp_add_inline_style('hibuilder-css', $responsive_css);
   }
   if(!$is_active_editor_layout && get_post_type($layout_id) === 'hibuilder_template'){
     $template_css = hibuilder_get_page_settings($layout_id)['custom_css'];
     if($template_css !== '') wp_add_inline_style('hibuilder-css', $template_css);
   }
 }
 foreach($font_ids as $font_id){
   $template_fonts = array_merge($template_fonts, hibuilder_layout_google_fonts($font_id));
 }
 $global_fonts = hibuilder_get_global_typography();
 if($global_fonts['enabled'] === '1') $template_fonts = array_merge($template_fonts, array_filter([$global_fonts['body_font'], $global_fonts['heading_font']]));
 $global_fonts_selected = $global_fonts['enabled'] === '1' && ($global_fonts['body_font'] !== '' || $global_fonts['heading_font'] !== '');
 // A font explicitly selected by a widget must load publicly even when the
 // optional global Google Fonts typography feature is disabled.
 $font_url = (!empty($template_fonts) || (string) get_option('hibuilder_enable_google_fonts', '1') === '1' || $global_fonts_selected) ? hibuilder_google_fonts_url($template_fonts) : '';
 if($font_url !== ''){
   wp_enqueue_style('hibuilder-google-fonts', $font_url, [], HIBUILDER_VERSION);
 }
 $widget_asset_handles = hibuilder_enqueue_widget_frontend_assets($builder_mode);
 $frontend_dependencies = in_array('hibuilder-carousel-layout', $widget_asset_handles, true) ? ['hibuilder-carousel-layout'] : [];
 wp_enqueue_script('hibuilder-frontend-js', plugin_dir_url(__FILE__).'assets/js/frontend.js', $frontend_dependencies, (string) filemtime(plugin_dir_path(__FILE__).'assets/js/frontend.js'), true);
 if(hibuilder_performance_mode_enabled() && !$builder_mode){
   foreach($widget_asset_handles as $widget_asset_handle) wp_script_add_data($widget_asset_handle, 'strategy', 'defer');
   wp_script_add_data('hibuilder-frontend-js', 'strategy', 'defer');
 }
 if(hibuilder_woocommerce_widgets_enabled() && function_exists('WC')){
   foreach(array_filter([$post_id, hibuilder_get_active_template_id('header'), hibuilder_get_active_template_id('footer')]) as $layout_id){
     if(strpos((string) get_post_meta($layout_id, HIBUILDER_LAYOUT_META_KEY, true), 'hb-cart-icon') !== false){
       wp_enqueue_script('wc-cart-fragments');
       break;
     }
   }
 }
 $recaptcha_site_key = (string) get_option('hibuilder_recaptcha_site_key', '');
 $recaptcha_secret_key = (string) get_option('hibuilder_recaptcha_secret_key', '');
 $recaptcha_version = (string) get_option('hibuilder_recaptcha_version', 'v2');
 if(!in_array($recaptcha_version, ['v2','v3'], true)) $recaptcha_version = 'v2';
 wp_localize_script('hibuilder-frontend-js', 'hibuilderFrontendData', ['ajaxurl' => admin_url('admin-ajax.php'), 'postId' => $post_id, 'formNonce' => wp_create_nonce('hibuilder_form_submit'), 'postWidgetNonce' => wp_create_nonce('hibuilder_frontend_post_widget_page'), 'recaptchaSiteKey' => $recaptcha_site_key && $recaptcha_secret_key ? $recaptcha_site_key : '', 'recaptchaVersion' => $recaptcha_version, 'googleFontsEnabled' => (string) get_option('hibuilder_enable_google_fonts', '1') === '1', 'responsive' => ['breakpoints' => hibuilder_responsive_breakpoints(), 'devices' => hibuilder_responsive_devices()]]);

 if(!$can_edit || !$builder_mode){
   return;
 }

 wp_enqueue_script('jquery');
 wp_enqueue_script('jquery-ui-draggable');
 wp_enqueue_script('jquery-ui-droppable');
 wp_enqueue_script('jquery-ui-sortable');
 wp_enqueue_media();
 wp_enqueue_script('hibuilder-responsive-state', plugin_dir_url(__FILE__).'assets/js/responsive-state.js', [], (string) filemtime(plugin_dir_path(__FILE__).'assets/js/responsive-state.js'), true);
 wp_localize_script('hibuilder-responsive-state', 'hibuilderResponsiveConfig', ['breakpoints'=>hibuilder_responsive_breakpoints(), 'devices'=>hibuilder_responsive_devices()]);
 wp_enqueue_script('hibuilder-columns-layout', plugin_dir_url(__FILE__).'assets/js/columns-layout.js', [], (string) filemtime(plugin_dir_path(__FILE__).'assets/js/columns-layout.js'), true);
 wp_enqueue_script('hibuilder-js', plugin_dir_url(__FILE__).'assets/js/builder.js',['jquery', 'jquery-ui-draggable', 'jquery-ui-droppable', 'jquery-ui-sortable', 'hibuilder-columns-layout', 'hibuilder-carousel-layout', 'hibuilder-responsive-state'], (string) filemtime(plugin_dir_path(__FILE__).'assets/js/builder.js'), true);

 wp_localize_script('hibuilder-js','hibuilderData',[
   'ajaxurl'=>admin_url('admin-ajax.php'),
   'lucideUrl'=>plugin_dir_url(__FILE__).'assets/icons/lucide.json',
   'postId'=>$post_id,
   'nonce'=>wp_create_nonce('hibuilder_save'),
   'googleReviewsKeyConfigured'=>hibuilder_google_places_api_key() !== '',
   'captchaConfigured'=>$recaptcha_site_key !== '' && $recaptcha_secret_key !== '',
   'canEdit'=>$can_edit ? 1 : 0,
   'builderMode'=>1,
   'responsive'=>['breakpoints'=>hibuilder_responsive_breakpoints(), 'devices'=>hibuilder_responsive_devices()],
   'widgetVariants'=>apply_filters('hibuilder_widget_variants', []),
   'dynamicTextContext'=>hibuilder_dynamic_text_preview($post_id),
   'dynamicCartContext'=>hibuilder_dynamic_cart_data($post_id),
   'dynamicImageContext'=>['post'=>hibuilder_dynamic_image_data('post', $post_id), 'product'=>hibuilder_dynamic_image_data('product', $post_id)],
   'headingContext'=>[
     'category'=>hibuilder_dynamic_heading_fields('category', $post_id),
     'post'=>hibuilder_dynamic_heading_fields('post', $post_id),
     'product'=>hibuilder_dynamic_heading_fields('product', $post_id),
   ],
   'autoOpen'=>1,
   'homeUrl'=>home_url('/'),
   'siteName'=>get_bloginfo('name'),
   'siteTagline'=>get_bloginfo('description'),
   'siteLogoUrl'=>get_theme_mod('custom_logo') ? wp_get_attachment_image_url((int) get_theme_mod('custom_logo'), 'full') : '',
   'cartUrl'=>function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/'),
   'cartCount'=>function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0,
   'pageSettings'=>hibuilder_get_builder_page_settings($post_id),
   'googleFonts'=>hibuilder_google_fonts(),
   'pages'=>array_map(function($page){
     return ['id' => $page->ID, 'title' => get_the_title($page->ID) ?: __('Untitled', 'hibuilder'), 'url' => get_permalink($page->ID)];
   }, get_pages(['post_status' => 'publish', 'sort_column' => 'post_title', 'sort_order' => 'ASC']))
 ]);
}, 100);

add_action('edit_form_after_title', function($post){
 if(!$post || !current_user_can('edit_post', $post->ID)){
   return;
 }

 $publish_and_build = in_array($post->post_type, ['hibuilder_template', 'hibuilder_global'], true) && $post->post_status !== 'publish';
 $save_draft_and_build = in_array($post->post_type, ['page', 'post'], true) && $post->post_status === 'auto-draft';
 $prepare_and_build = $publish_and_build || $save_draft_and_build;
 if($publish_and_build && !current_user_can('publish_pages')) return;

 if(hibuilder_is_built_post($post->ID)){
   printf(
     '<div id="hibuilder-built-notice" class="hibuilder-built-notice"><p class="hibuilder-built-title">%s</p><p>%s</p><p><a id="hibuilder-editor-button" class="button button-primary button-hero" href="%s">%s</a> <a class="button hibuilder-return-button" href="%s" onclick="return confirm(\'%s\');">%s</a></p></div>',
     esc_html__('This Page is Built with HiBuilder', 'hibuilder'),
     esc_html__('To edit the content and layout, open this page in HiBuilder.', 'hibuilder'),
     esc_url(hibuilder_get_builder_url($post->ID)),
     esc_html__('Edit with HiBuilder', 'hibuilder'),
     esc_url(hibuilder_get_return_to_wordpress_url($post->ID)),
     esc_js(__('Return this page to the WordPress editor? A backup of the HiBuilder layout will be kept.', 'hibuilder')),
     esc_html__('Return to WordPress Editor', 'hibuilder')
   );
   return;
 }

 if(hibuilder_get_third_party_builder($post->ID)) return;

 if(hibuilder_has_layout_backup($post->ID)){
   printf(
     '<div id="hibuilder-backup-notice" class="hibuilder-backup-notice"><p class="hibuilder-built-title">%s</p><p>%s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button button-link-delete" href="%s" onclick="return confirm(\'%s\');">%s</a></p></div>',
     esc_html__('HiBuilder Backup Available', 'hibuilder'),
     esc_html__('A saved HiBuilder layout is available for this page. Restoring it will reopen the page in HiBuilder.', 'hibuilder'),
     esc_url(hibuilder_get_backup_action_url($post->ID, 'restore')),
     esc_html__('Restore HiBuilder Backup', 'hibuilder'),
     esc_url(hibuilder_get_backup_action_url($post->ID, 'delete')),
     esc_js(__('Permanently delete this HiBuilder backup? The current WordPress content will not be changed.', 'hibuilder')),
     esc_html__('Delete HiBuilder Backup', 'hibuilder')
   );
 }

 printf(
   '<p><a id="hibuilder-editor-button" class="button button-primary button-hero" data-publish-and-build="%s" href="%s">%s</a></p>',
   $prepare_and_build ? '1' : '0',
   esc_url($prepare_and_build ? hibuilder_get_publish_and_build_url($post->ID) : hibuilder_get_builder_url($post->ID)),
   $save_draft_and_build ? esc_html__('Save and Edit with HiBuilder', 'hibuilder') : ($publish_and_build ? esc_html__('Publish & Edit with HiBuilder', 'hibuilder') : esc_html__('Edit with HiBuilder', 'hibuilder'))
 );
});

function hibuilder_add_row_action($actions, $post){
 if(current_user_can('edit_post', $post->ID) && $post->post_status !== 'auto-draft' && !hibuilder_get_third_party_builder($post->ID)){
   $actions['hibuilder'] = sprintf(
     '<a href="%s">%s</a>',
     esc_url(hibuilder_get_builder_url($post->ID)),
     esc_html__('Edit with HiBuilder', 'hibuilder')
   );
 }

 return $actions;
}
add_filter('page_row_actions', 'hibuilder_add_row_action', 10, 2);
add_filter('post_row_actions', 'hibuilder_add_row_action', 10, 2);

function hibuilder_enqueue_admin_button_script($hook){
 if(!in_array($hook, ['post.php', 'post-new.php'], true)) return;
 global $post;

 if(!$post || !current_user_can('edit_post', $post->ID)){
   return;
 }
 if(!hibuilder_is_built_post($post->ID) && hibuilder_get_third_party_builder($post->ID)) return;

 $publish_and_build = in_array($post->post_type, ['hibuilder_template', 'hibuilder_global'], true) && $post->post_status !== 'publish';
 $save_draft_and_build = in_array($post->post_type, ['page', 'post'], true) && $post->post_status === 'auto-draft';
 $prepare_and_build = $publish_and_build || $save_draft_and_build;
 if($publish_and_build && !current_user_can('publish_pages')) return;
 $builder_url = $prepare_and_build ? hibuilder_get_publish_and_build_url($post->ID) : hibuilder_get_builder_url($post->ID);
 wp_enqueue_script('hibuilder-admin-editor', plugin_dir_url(__FILE__).'assets/js/admin-editor.js', [], (string) filemtime(plugin_dir_path(__FILE__).'assets/js/admin-editor.js'), true);
 wp_localize_script('hibuilder-admin-editor', 'hibuilderEditorData', [
   'href' => $builder_url,
    'publishAndBuild' => $prepare_and_build,
     'label' => $save_draft_and_build ? __('Save and Edit with HiBuilder', 'hibuilder') : ($publish_and_build ? __('Publish & Edit with HiBuilder', 'hibuilder') : __('Edit with HiBuilder', 'hibuilder')),
    'isBuilt' => hibuilder_is_built_post($post->ID),
    'builtTitle' => __('This Page is Built with HiBuilder', 'hibuilder'),
    'builtDescription' => __('To edit the content and layout, open this page in HiBuilder.', 'hibuilder'),
    'returnHref' => hibuilder_get_return_to_wordpress_url($post->ID),
    'returnLabel' => __('Return to WordPress Editor', 'hibuilder'),
    'returnConfirm' => __('Return this page to the WordPress editor? A backup of the HiBuilder layout will be kept.', 'hibuilder'),
    'hasBackup' => !hibuilder_is_built_post($post->ID) && hibuilder_has_layout_backup($post->ID),
    'restoreHref' => hibuilder_get_backup_action_url($post->ID, 'restore'),
    'deleteBackupHref' => hibuilder_get_backup_action_url($post->ID, 'delete'),
    'deleteBackupConfirm' => __('Permanently delete this HiBuilder backup? The current WordPress content will not be changed.', 'hibuilder'),
 ]);
}
add_action('admin_enqueue_scripts', 'hibuilder_enqueue_admin_button_script');

add_action('admin_head-post.php', function(){
 global $post;
 if(!$post || (!hibuilder_is_built_post($post->ID) && !hibuilder_has_layout_backup($post->ID))) return;
 ?>
 <style>
  body.hibuilder-built-editor #postdivrich,
  body.hibuilder-built-editor #postdiv,
  body.hibuilder-built-editor .editor-visual-editor,
  body.hibuilder-built-editor .edit-post-visual-editor,
  body.hibuilder-built-editor .block-editor-iframe__container,
  body.hibuilder-built-editor .editor-post-text-editor,
  body.hibuilder-built-editor .edit-post-text-editor{display:none!important}
  .hibuilder-built-notice{box-sizing:border-box;max-width:900px;margin:20px 0;padding:28px;border:1px solid #c3c4c7;border-left:4px solid #3858e9;border-radius:4px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.06)}
  .hibuilder-built-notice p{margin:0 0 12px;font-size:14px}.hibuilder-built-notice p:last-child{margin-bottom:0}
  .hibuilder-built-notice .hibuilder-built-title{font-size:20px;font-weight:600;color:#1d2327}
  .hibuilder-built-notice .hibuilder-return-button{margin:4px 0 0 8px;vertical-align:middle}
  .hibuilder-backup-notice{box-sizing:border-box;max-width:900px;margin:20px 0;padding:24px;border:1px solid #c3c4c7;border-left:4px solid #00a32a;border-radius:4px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.06)}
  .hibuilder-backup-notice p{margin:0 0 12px}.hibuilder-backup-notice p:last-child{margin-bottom:0}.hibuilder-backup-notice .button-link-delete{margin-left:8px;color:#b32d2e;border-color:#b32d2e}
 </style>
 <?php
});

add_filter('the_content', function($content){
 if(!is_singular() || !in_the_loop() || !is_main_query()){
   return $content;
 }

 $post_id = get_the_ID();
 if(hibuilder_is_builder_mode($post_id)){
   return '<div id="hb-canvas" class="hibuilder-live-canvas '.esc_attr(hibuilder_page_layout_classes($post_id)).'"></div>'
     .'<div class="hb-canvas-add-column-wrap"><button id="hb-canvas-add-column" type="button" aria-label="Add a new Section widget at the end of the canvas">'
     .'<span class="hb-canvas-add-column-plus" aria-hidden="true">+</span><span>Add Section</span></button></div>';
 }

 $layout = get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
 if($layout === ''){
   if(hibuilder_is_hicanvas_page($post_id)){
     return '<div class="'.esc_attr(hibuilder_page_layout_classes($post_id)).'"></div>';
   }
   return $content;
 }

 $layout = hibuilder_normalize_responsive_css_colors($layout);
 if(get_post_type($post_id) === 'hibuilder_global' && get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'category_archive'){
   $layout = hibuilder_render_category_loops(hibuilder_apply_saved_column_styles(wp_kses($layout, hibuilder_allowed_html())), true);
 }
 $layout = hibuilder_prepare_public_layout(hibuilder_render_header_widgets(hibuilder_render_shortcode_widgets(hibuilder_render_post_widgets(hibuilder_apply_saved_column_styles(wp_kses($layout, hibuilder_allowed_html()))))));
 return '<div class="'.esc_attr(hibuilder_page_layout_classes($post_id)).'">'.hibuilder_render_woocommerce_widgets($layout).'</div>';
});

add_action('wp_enqueue_scripts', function(){
 if(!is_singular()){
   return;
 }

 $post_id = hibuilder_get_current_post_id();
 if(!$post_id || get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true) === ''){
   return;
 }
 if(hibuilder_is_builder_mode($post_id)){
   return;
 }
 wp_enqueue_script('hibuilder-lightbox-slider', plugin_dir_url(__FILE__).'assets/js/lightbox-slider.js', ['hibuilder-frontend-js'], (string) filemtime(plugin_dir_path(__FILE__).'assets/js/lightbox-slider.js'), true);
 wp_localize_script('hibuilder-lightbox-slider', 'hibuilderLightboxData', ['x' => hibuilder_icon('x'), 'chevron-left' => hibuilder_icon('chevron-left'), 'chevron-right' => hibuilder_icon('chevron-right')]);
});

add_action('wp_footer', function(){
  $post_id = hibuilder_get_current_post_id();
  if(is_customize_preview() || !is_singular() || !current_user_can('edit_post', $post_id)) return;
  if(hibuilder_get_third_party_builder($post_id)) return;

  $builder_url = hibuilder_get_builder_url($post_id);
  $builder_mode = hibuilder_is_builder_mode($post_id);
  $template_type = get_post_type($post_id) === 'hibuilder_template' ? get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) : '';
  $show_header_footer_widgets = in_array($template_type, ['header', 'footer'], true);
  $show_template_settings = $show_header_footer_widgets || $template_type === 'popup';
  $woocommerce_widgets_enabled = hibuilder_woocommerce_widgets_enabled();
  $is_popup_template = $template_type === 'popup';
  $template_label = $is_popup_template ? 'Popup' : ($template_type === 'footer' ? 'Footer' : 'Header');
  // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- hibuilder_icon() uses a fixed internal SVG map; numeric loop output is bounded and cast by the loop.
?>
 <a id="hb-edit" href="<?php echo esc_url($builder_url); ?>">Edit with HiBuilder</a>
 <?php if(!$builder_mode){ return; } ?>
 <div id="hb-sidebar" class="is-open">
   <div class="hb-sidebar-heading"><h3>HiBuilder</h3><button id="hb-history-toggle" type="button" title="Canvas history" aria-label="Open canvas history" aria-expanded="false"><svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/></svg></button></div>
   <div class="hb-sidebar-actions">
     <button id="hb-page-settings-toggle" type="button"><?php echo hibuilder_icon('settings'); ?><span>Setting</span></button>
     <button id="hb-structure-toggle" type="button"><?php echo hibuilder_icon('structure'); ?><span>Layers</span></button>
     <button id="hb-save" type="button"><?php echo hibuilder_icon('save'); ?><span>Save</span></button>
     <a class="hb-exit" href="<?php echo esc_url(hibuilder_get_view_url($post_id)); ?>"><?php echo hibuilder_icon('log-out'); ?><span>Exit</span></a>
   </div>
   <div id="hb-history-panel" aria-label="History"><div class="hb-history-header"><button id="hb-history-back" type="button" aria-label="Back to builder sidebar"><svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button><strong>History</strong><span>Up to 14 snapshots</span></div><div id="hb-history-list"></div></div>
   <button id="hb-widget-library-toggle" type="button" title="Add Widgets" aria-label="Add Widgets"><?php echo hibuilder_icon('plus'); ?></button>
   <div id="hb-page-settings-panel">
     <?php if(get_post_type($post_id) === 'hibuilder_global'): ?>
     <h3 class="hb-template-settings-title"><?php esc_html_e('Template Settings', 'hibuilder'); ?></h3>
     <label><?php esc_html_e('Template type', 'hibuilder'); ?>
       <select id="hb-global-type">
         <?php foreach(hibuilder_global_types() as $value => $label): ?>
         <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
         <?php endforeach; ?>
       </select>
     </label>
     <div class="hb-header-switch-options">
       <label class="hb-switch-label" for="hb-template-active"><span><?php esc_html_e('Enable this template', 'hibuilder'); ?></span><span class="hb-switch"><input id="hb-template-active" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
     </div>
     <?php endif; ?>
     <?php if($show_template_settings): ?>
     <h3 id="hb-template-settings-title" class="hb-template-settings-title"><?php echo esc_html($template_label); ?> Settings</h3>
     <?php if(!$is_popup_template): ?>
     <label><?php esc_html_e('Template type', 'hibuilder'); ?>
       <select id="hb-template-type">
         <option value="header" <?php selected($template_type, 'header'); ?>><?php esc_html_e('Header', 'hibuilder'); ?></option>
         <option value="footer" <?php selected($template_type, 'footer'); ?>><?php esc_html_e('Footer', 'hibuilder'); ?></option>
       </select>
     </label>
     <?php endif; ?>
     <div class="hb-header-switch-options">
       <label class="hb-switch-label" for="hb-template-active"><span>Enable this template</span><span class="hb-switch"><input id="hb-template-active" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
     </div>
     <?php if($is_popup_template): ?><div class="hb-popup-settings-grid"><?php endif; ?>
     <label>Display Conditions
       <select id="hb-template-condition"><option value="all">Entire Site</option><option value="front">Homepage</option><option value="singular">All Posts and Pages</option><option value="archive">Archives and Search</option><option value="specific">Selected Pages</option></select>
     </label>
     <div class="hb-header-targets-only<?php echo $is_popup_template ? ' hb-popup-grid-wide' : ''; ?>" hidden>
       <input id="hb-template-targets" type="hidden">
       <button id="hb-header-page-picker-toggle" type="button" title="Add Page" aria-label="Add Page" aria-expanded="false"><span aria-hidden="true">+</span> Add Page</button>
       <div id="hb-header-page-picker" hidden><input id="hb-header-page-search" type="search" placeholder="Search pages..."><div id="hb-header-page-results"></div><div id="hb-header-dropdown-selected-pages" class="hb-header-selected-pages"></div></div>
       <div id="hb-header-selected-pages"></div>
     </div>
     <?php if($is_popup_template): ?>
     <label>Trigger
       <select id="hb-popup-trigger"><option value="click">Button or Link Click</option><option value="load">On Page Load</option><option value="delay">After a Delay</option></select>
     </label>
     <label class="hb-popup-delay-control">Delay (seconds) <input id="hb-popup-delay" type="number" min="0" max="3600" step="0.5" value="5"></label>
     <label>Show Frequency
       <select id="hb-popup-frequency"><option value="always">Every Visit</option><option value="session">Once per Session</option><option value="day">Once per Day</option><option value="once">Once per Browser</option></select>
     </label>
     <label>Position
       <select id="hb-popup-position"><option value="center">Center</option><option value="top">Top</option><option value="bottom">Bottom</option><option value="left">Left</option><option value="right">Right</option></select>
     </label>
     <label>Entrance Animation
       <select id="hb-popup-animation"><option value="fade-in">Fade In</option><option value="fade-up">Fade Up</option><option value="fade-down">Fade Down</option><option value="fade-left">Fade Left</option><option value="fade-right">Fade Right</option></select>
     </label>
     <label class="hb-popup-width-setting">
       <span class="hb-popup-width-heading"><span>Popup Width</span><select id="hb-popup-width-unit" aria-label="Popup width unit"><option value="px">px</option><option value="%">%</option></select></span>
       <input id="hb-popup-width" type="number" min="1" step="0.1" value="600">
     </label>
     <label>Animation Duration (seconds) <input id="hb-popup-animation-duration" type="number" min="0.1" max="10" step="0.1" value="0.7"></label>
     <label>Animation Delay (seconds) <input id="hb-popup-animation-delay" type="number" min="0" max="60" step="0.1" value="0"></label>
     <label class="hb-template-background-control">Overlay Color <input id="hb-popup-overlay-color" type="color" value="#000000"></label>
     <label>Overlay Opacity <input id="hb-popup-overlay-opacity" type="number" min="0" max="1" step="0.05" value="0.65"></label>
     <label>Z-index <input id="hb-template-z-index" type="number" min="0" max="999999" value="100000"></label>
     <h4 class="hb-popup-grid-wide hb-popup-style-heading">Card / Content Box</h4>
     <label class="hb-template-background-control">Card Background <input id="hb-popup-card-background" type="color" value="#ffffff"></label>
     <label class="hb-template-background-control">Border Color <input id="hb-popup-card-border-color" type="color" value="#d9e0e7"></label>
     <label>Border Width (px) <input id="hb-popup-card-border-width" type="number" min="0" max="20" step="1" value="0"></label>
     <label>Corner Radius (px) <input id="hb-popup-card-radius" type="number" min="0" max="200" step="1" value="8"></label>
     <label>Card Shadow <select id="hb-popup-card-shadow"><option value="none">None</option><option value="small">Small</option><option value="medium">Medium</option><option value="large">Large</option></select></label>
     <label>Content Padding (px) <input id="hb-popup-card-padding" type="number" min="0" max="200" step="1" value="0"></label>
     <h4 class="hb-popup-grid-wide hb-popup-style-heading">Close Button</h4>
     <label>Button Size (px) <input id="hb-popup-close-size" type="number" min="20" max="100" step="1" value="36"></label>
     <label>Button Position <select id="hb-popup-close-position"><option value="inside">Inside Card</option><option value="outside">Outside Card</option></select></label>
     <label class="hb-template-background-control">Icon Color <input id="hb-popup-close-color" type="color" value="#172550"></label>
     <label class="hb-template-background-control">Background <input id="hb-popup-close-background" type="color" value="#ffffff"></label>
     <label class="hb-template-background-control">Hover Icon Color <input id="hb-popup-close-hover-color" type="color" value="#ffffff"></label>
     <label class="hb-template-background-control">Hover Background <input id="hb-popup-close-hover-background" type="color" value="#17345b"></label>
     <label>Corner Radius (%) <input id="hb-popup-close-radius" type="number" min="0" max="50" step="1" value="50"></label>
     <div class="hb-header-switch-options hb-popup-grid-wide">
       <label class="hb-switch-label" for="hb-popup-close-overlay"><span>Close on overlay click</span><span class="hb-switch"><input id="hb-popup-close-overlay" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
       <label class="hb-switch-label" for="hb-popup-close-escape"><span>Close with Escape key</span><span class="hb-switch"><input id="hb-popup-close-escape" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
     </div>
     <input id="hb-template-width" type="hidden" value="boxed"><input id="hb-template-position" type="hidden" value="normal"><input id="hb-template-transparent" type="hidden" value="0"><input id="hb-template-background" type="hidden" value="#ffffff">
     <p class="description hb-popup-grid-wide">Click trigger: set any button or link URL to <code>#hb-popup-<?php echo absint($post_id); ?></code>.</p>
     </div>
     <?php else: ?>
     <button id="hb-template-appearance-toggle" type="button" aria-expanded="false" aria-controls="hb-template-appearance-panel"><span><?php echo esc_html($template_label); ?> Layout &amp; Appearance</span><span class="hb-template-appearance-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
     <div id="hb-template-appearance-panel" hidden>
       <label><?php echo esc_html($template_label); ?> Width
         <select id="hb-template-width"><option value="full">Full Width</option><option value="boxed">Boxed</option></select>
       </label>
       <label><?php echo esc_html($template_label); ?> Position
         <select id="hb-template-position"><option value="normal">Normal</option><option value="sticky">Sticky</option><option value="overlay">Overlay</option></select>
       </label>
       <label>Z-index <input id="hb-template-z-index" type="number" min="0" max="999999" value="1000"></label>
       <div class="hb-header-switch-options">
         <label class="hb-switch-label" for="hb-template-transparent"><span>Transparent</span><span class="hb-switch"><input id="hb-template-transparent" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
       </div>
       <label class="hb-template-background-control">Background Color <input id="hb-template-background" type="color" value="#ffffff"></label>
     </div>
     <?php endif; ?>
     <?php else: ?>
     <label>Page Template
       <select id="hb-page-template">
         <option value="default"><?php esc_html_e('Theme Default', 'hibuilder'); ?></option>
         <?php foreach(hibuilder_available_page_templates() as $template_file => $template_name): ?>
         <option value="<?php echo esc_attr($template_file); ?>"><?php echo esc_html($template_name); ?></option>
         <?php endforeach; ?>
       </select>
     </label>
      <div class="hb-sidebar-background-control" hidden>
        <label class="hb-template-background-control">Sidebar Background Color <input id="hb-sidebar-background" type="color" value="#f7f8fa"></label>
        <input id="hb-sidebar-background-transparent" type="hidden" value="0">
        <button id="hb-sidebar-background-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Use transparent sidebar background" aria-label="Use transparent sidebar background"><?php echo hibuilder_icon('eraser'); ?></button>
      </div>
     <label>Page Width
       <select id="hb-page-layout">
         <option value="full">Full Width</option>
         <option value="boxed">Box</option>
         <option value="custom">Custom</option>
       </select>
     </label>
     <label class="hb-page-custom-only">Custom Width <input id="hb-page-custom-width" type="text" placeholder="1100px"></label>
     <div class="hb-page-switch-row">
       <label class="hb-switch-label hb-social-switch-row" for="hb-page-hide-title"><span>Hide Title</span><span class="hb-switch"><input id="hb-page-hide-title" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
       <label class="hb-switch-label hb-social-switch-row" for="hb-page-noindex"><span>No Index</span><span class="hb-switch"><input id="hb-page-noindex" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
     </div>
      <label>Meta Title <input id="hb-page-meta-title" type="text" maxlength="160" placeholder="Current page title"></label>
      <label>Meta Description <textarea id="hb-page-meta-description" rows="3" maxlength="320" placeholder="Current page description"></textarea></label>
     <label class="hb-switch-label hb-social-switch-row" for="hb-page-schema-enabled"><span>Enable Schema</span><span class="hb-switch"><input id="hb-page-schema-enabled" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
     <label id="hb-page-schema-control" hidden>Schema (JSON-LD) <textarea id="hb-page-schema" rows="7" spellcheck="false" placeholder='{"@context":"https://schema.org","@type":"WebPage"}'></textarea></label>
     <?php endif; ?>
     <label>Global CSS <textarea id="hb-page-custom-css" rows="9" spellcheck="false" placeholder=".my-class { color: #17345b; }"></textarea></label>
   </div>
   <div class="hb-widget-list">
     <div class="hb-widget-search">
       <label class="screen-reader-text" for="hb-widget-search-input">Search widgets</label>
       <span aria-hidden="true"><?php echo hibuilder_icon('search'); ?></span>
       <input id="hb-widget-search-input" type="search" placeholder="Search widgets..." autocomplete="off" aria-controls="hb-widget-search-results">
     </div>
     <div id="hb-widget-search-results" class="hb-widget-search-status" role="status" aria-live="polite"></div>
     <?php if(get_post_type($post_id) === 'hibuilder_global'): ?>
     <?php $is_404_template = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === '404'; ?>
     <section class="hb-widget-group is-open" data-hb-global-widget-group="404" <?php echo $is_404_template ? '' : 'hidden'; ?>>
       <button class="hb-widget-group-toggle" type="button" aria-expanded="true"><span><?php esc_html_e('404 Widgets', 'hibuilder'); ?></span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <?php foreach(['image' => ['image', 'Image'], 'header' => ['heading', 'Heading'], 'breadcrumb' => ['chevrons-right', 'Breadcrumb'], 'countdown' => ['timer', 'Countdown'], 'text' => ['type', 'Text Editor'], 'list' => ['list', 'List'], 'icons' => ['star', 'Icons'], 'section' => ['columns', 'Section'], 'columns' => ['columns', 'Columns'], 'html' => ['code', 'HTML'], 'social' => ['social', 'Social Media']] as $widget_type => $widget): ?>
         <div class="hb-widget" data-type="<?php echo esc_attr($widget_type); ?>"><?php echo hibuilder_icon($widget[0]); ?><span><?php echo esc_html($widget[1]); ?></span></div>
         <?php endforeach; ?>
       </div>
     </section>
     <section class="hb-widget-group is-open" data-hb-global-widget-group="category" <?php echo get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'category_archive' ? '' : 'hidden'; ?>>
       <button class="hb-widget-group-toggle" type="button" aria-expanded="true"><span><?php esc_html_e('Category Archive Widgets', 'hibuilder'); ?></span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget hb-loop-widget-tile" data-type="category-loop">
           <?php echo hibuilder_icon('columns'); ?>
           <span><?php esc_html_e('Loop Grid', 'hibuilder'); ?></span>
           <small class="hb-loop-widget-description"><?php echo wp_kses(__('Place advanced widgets in Loop Grid, set Query to <strong>Post</strong>, and WordPress controls the results and posts per page.', 'hibuilder'), ['strong' => []]); ?></small>
         </div>
         <div class="hb-widget" data-type="advance-heading"><?php echo hibuilder_icon('heading'); ?><span><?php esc_html_e('Advance Heading', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="breadcrumb"><?php echo hibuilder_icon('chevrons-right'); ?><span><?php esc_html_e('Breadcrumb', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="countdown"><?php echo hibuilder_icon('timer'); ?><span><?php esc_html_e('Countdown', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="advance-text"><?php echo hibuilder_icon('type'); ?><span><?php esc_html_e('Advance Text Editor', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="advance-image"><?php echo hibuilder_icon('image'); ?><span><?php esc_html_e('Advance Image', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="icons"><?php echo hibuilder_icon('star'); ?><span><?php esc_html_e('Icons', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="posts"><?php echo hibuilder_icon('posts'); ?><span><?php esc_html_e('Posts', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="section"><?php echo hibuilder_icon('columns'); ?><span><?php esc_html_e('Section', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="columns"><?php echo hibuilder_icon('columns'); ?><span><?php esc_html_e('Columns', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="image"><?php echo hibuilder_icon('image'); ?><span><?php esc_html_e('Image', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="html"><?php echo hibuilder_icon('code'); ?><span><?php esc_html_e('HTML', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="shortcode"><?php echo hibuilder_icon('shortcode'); ?><span><?php esc_html_e('Shortcode', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="social"><?php echo hibuilder_icon('social'); ?><span><?php esc_html_e('Social Media', 'hibuilder'); ?></span></div>
       </div>
     </section>
     <section class="hb-widget-group is-open" data-hb-global-widget-group="advance" <?php echo $is_404_template || get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'category_archive' ? 'hidden' : ''; ?>>
       <button class="hb-widget-group-toggle" type="button" aria-expanded="true"><span><?php esc_html_e('Advance Widget', 'hibuilder'); ?></span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="advance-text"><?php echo hibuilder_icon('type'); ?><span><?php esc_html_e('Advance Text Editor', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="marquee-text"><?php echo hibuilder_icon('type'); ?><span><?php esc_html_e('TextTicker', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="advance-heading"><?php echo hibuilder_icon('heading'); ?><span><?php esc_html_e('Advance Heading', 'hibuilder'); ?></span></div>
         <?php if($woocommerce_widgets_enabled): ?><div class="hb-widget" data-type="add-to-cart" <?php echo get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'single_product' ? '' : 'hidden'; ?>><?php echo hibuilder_icon('shopping-cart-plus'); ?><span><?php esc_html_e('Add to Cart', 'hibuilder'); ?></span></div><?php endif; ?>
         <div class="hb-widget" data-type="advance-image"><?php echo hibuilder_icon('image'); ?><span><?php esc_html_e('Advance Image', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="icons"><?php echo hibuilder_icon('star'); ?><span><?php esc_html_e('Icons', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="form"><?php echo hibuilder_icon('form'); ?><span><?php esc_html_e('Form', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="shortcode"><?php echo hibuilder_icon('shortcode'); ?><span><?php esc_html_e('Shortcode', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="html"><?php echo hibuilder_icon('code'); ?><span><?php esc_html_e('HTML', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="gallery"><?php echo hibuilder_icon('gallery-thumbnails'); ?><span><?php esc_html_e('Gallery', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="before-after"><?php echo hibuilder_icon('panel-left-right-dashed'); ?><span><?php esc_html_e('Before and After', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="video"><?php echo hibuilder_icon('video'); ?><span><?php esc_html_e('Video', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="section"><?php echo hibuilder_icon('columns'); ?><span><?php esc_html_e('Section', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="columns"><?php echo hibuilder_icon('columns'); ?><span><?php esc_html_e('Columns', 'hibuilder'); ?></span></div>
         <div class="hb-widget" data-type="accordions"><?php echo hibuilder_icon('list-collapse'); ?><span><?php esc_html_e('Accordions', 'hibuilder'); ?></span></div>
       </div>
     </section>
     <?php endif; ?>
     <?php if($show_header_footer_widgets): ?>
     <section class="hb-widget-group is-open">
       <button class="hb-widget-group-toggle" type="button" aria-expanded="true"><span>Header and Footer Widgets</span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="site-logo"><?php echo hibuilder_icon('image'); ?><span>Site Logo</span></div>
         <div class="hb-widget" data-type="search"><?php echo hibuilder_icon('search'); ?><span>Search</span></div>
         <?php if($woocommerce_widgets_enabled): ?><div class="hb-widget" data-type="cart-icon"><?php echo hibuilder_icon('shopping-basket'); ?><span>Cart Icon</span></div><?php endif; ?>
         <div class="hb-widget" data-type="header"><?php echo hibuilder_icon('heading'); ?><span>Heading</span></div>
         <div class="hb-widget" data-type="countdown"><?php echo hibuilder_icon('timer'); ?><span>Countdown</span></div>
         <div class="hb-widget" data-type="marquee-text"><?php echo hibuilder_icon('type'); ?><span>TextTicker</span></div>
         <?php do_action('hibuilder_after_heading_widget'); ?>
         <div class="hb-widget" data-type="text"><?php echo hibuilder_icon('type'); ?><span>Text</span></div>
         <div class="hb-widget" data-type="menu"><?php echo hibuilder_icon('menu'); ?><span>Menu</span></div>
         <div class="hb-widget" data-type="list"><?php echo hibuilder_icon('list'); ?><span>List</span></div>
         <div class="hb-widget" data-type="icons"><?php echo hibuilder_icon('star'); ?><span>Icons</span></div>
         <div class="hb-widget" data-type="social"><?php echo hibuilder_icon('social'); ?><span>Social Icons</span></div>
         <div class="hb-widget" data-type="form"><?php echo hibuilder_icon('form'); ?><span>Form</span></div>
         <div class="hb-widget" data-type="image"><?php echo hibuilder_icon('image'); ?><span>Image</span></div>
         <div class="hb-widget" data-type="section"><?php echo hibuilder_icon('rectangle-horizontal'); ?><span>Section</span></div>
         <div class="hb-widget" data-type="columns"><?php echo hibuilder_icon('columns'); ?><span>Columns</span></div>
         <div class="hb-widget" data-type="html"><?php echo hibuilder_icon('code'); ?><span>HTML</span></div>
         <div class="hb-widget" data-type="shortcode"><?php echo hibuilder_icon('shortcode'); ?><span>Shortcode</span></div>
         <div class="hb-widget" data-type="button"><?php echo hibuilder_icon('button'); ?><span>Button</span></div>
         <div class="hb-widget" data-type="map"><?php echo hibuilder_icon('map-pin'); ?><span>Map</span></div>
       </div>
     </section>
     <?php endif; ?>
     <?php if(!$show_header_footer_widgets && get_post_type($post_id) !== 'hibuilder_global'): ?>
     <section class="hb-widget-group<?php echo $show_header_footer_widgets ? '' : ' is-open'; ?>">
       <button class="hb-widget-group-toggle" type="button" aria-expanded="<?php echo $show_header_footer_widgets ? 'false' : 'true'; ?>"><span>Basic Widgets</span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="header"><?php echo hibuilder_icon('heading'); ?><span>Heading</span></div>
         <div class="hb-widget" data-type="breadcrumb"><?php echo hibuilder_icon('chevrons-right'); ?><span>Breadcrumb</span></div>
         <div class="hb-widget" data-type="marquee-text"><?php echo hibuilder_icon('type'); ?><span>TextTicker</span></div>
         <?php do_action('hibuilder_after_heading_widget'); ?>
         <div class="hb-widget" data-type="text"><?php echo hibuilder_icon('type'); ?><span>Text Editor</span></div>
         <div class="hb-widget" data-type="button"><?php echo hibuilder_icon('button'); ?><span>Button</span></div>
         <div class="hb-widget" data-type="list"><?php echo hibuilder_icon('list'); ?><span>List</span></div>
         <div class="hb-widget" data-type="icons"><?php echo hibuilder_icon('star'); ?><span>Icons</span></div>
         <div class="hb-widget" data-type="shortcode"><?php echo hibuilder_icon('shortcode'); ?><span>Shortcode</span></div>
         <div class="hb-widget" data-type="html"><?php echo hibuilder_icon('code'); ?><span>HTML</span></div>
       </div>
     </section>
     <section class="hb-widget-group">
       <button class="hb-widget-group-toggle" type="button" aria-expanded="false"><span>Media</span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="image"><?php echo hibuilder_icon('image'); ?><span>Image</span></div>
         <div class="hb-widget" data-type="image-hover"><span class="hb-widget-image-plus-icon"><?php echo hibuilder_icon('image'); ?><small aria-hidden="true">+</small></span><span>Image Plus</span></div>
         <div class="hb-widget" data-type="gallery"><?php echo hibuilder_icon('gallery-thumbnails'); ?><span>Gallery</span></div>
         <div class="hb-widget" data-type="before-after"><?php echo hibuilder_icon('panel-left-right-dashed'); ?><span>Before and After</span></div>
         <div class="hb-widget" data-type="slider"><?php echo hibuilder_icon('slider'); ?><span>Slider</span></div>
         <div class="hb-widget" data-type="carousel"><?php echo hibuilder_icon('gallery-horizontal'); ?><span>Carousel</span></div>
         <div class="hb-widget" data-type="video"><?php echo hibuilder_icon('video'); ?><span>Video</span></div>
       </div>
     </section>
     <section class="hb-widget-group">
       <button class="hb-widget-group-toggle" type="button" aria-expanded="false"><span>Layout</span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="section"><?php echo hibuilder_icon('rectangle-horizontal'); ?><span>Section</span></div>
         <div class="hb-widget" data-type="columns"><?php echo hibuilder_icon('columns'); ?><span>Columns</span></div>
         <div class="hb-widget" data-type="banner"><?php echo hibuilder_icon('trophy'); ?><span>Banner</span></div>
         <div class="hb-widget" data-type="accordions"><?php echo hibuilder_icon('list-collapse'); ?><span>Accordions</span></div>
       </div>
     </section>
     <section class="hb-widget-group">
       <button class="hb-widget-group-toggle" type="button" aria-expanded="false"><span>Content &amp; Engagement</span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="posts"><?php echo hibuilder_icon('posts'); ?><span>Posts</span></div>
         <div class="hb-widget" data-type="menu"><?php echo hibuilder_icon('menu'); ?><span>Menu</span></div>
         <div class="hb-widget" data-type="form"><?php echo hibuilder_icon('form'); ?><span>Form</span></div>
         <div class="hb-widget" data-type="map"><?php echo hibuilder_icon('map-pin'); ?><span>Map</span></div>
         <div class="hb-widget" data-type="social"><?php echo hibuilder_icon('social'); ?><span>Social Media</span></div>
         <div class="hb-widget" data-type="reviews"><?php echo hibuilder_icon('message-square-star'); ?><span>Reviews</span></div>
         <div class="hb-widget" data-type="countdown"><?php echo hibuilder_icon('timer'); ?><span>Countdown</span></div>
       </div>
     </section>
     <?php if($woocommerce_widgets_enabled): ?>
     <section class="hb-widget-group">
       <button class="hb-widget-group-toggle" type="button" aria-expanded="false"><span>WooCommerce</span><span class="hb-widget-group-arrows" aria-hidden="true"><?php echo hibuilder_icon('chevron-down'); ?><?php echo hibuilder_icon('chevron-up'); ?></span></button>
       <div class="hb-widget-group-content">
         <div class="hb-widget" data-type="shop"><?php echo hibuilder_icon('store'); ?><span>WooCommerce Shop</span></div>
         <div class="hb-widget" data-type="products"><?php echo hibuilder_icon('package'); ?><span>WooCommerce Products</span></div>
         <div class="hb-widget" data-type="cart"><?php echo hibuilder_icon('shopping-basket'); ?><span>WooCommerce Cart</span></div>
         <div class="hb-widget" data-type="checkout"><?php echo hibuilder_icon('shopping-cart-plus'); ?><span>WooCommerce Checkout</span></div>
         <div class="hb-widget" data-type="account"><?php echo hibuilder_icon('shopping-bag'); ?><span>WooCommerce My Account</span></div>
       </div>
     </section>
     <?php endif; ?>
     <?php endif; ?>
   </div>
   <div id="hb-settings-panel">
     <h4 id="hb-settings-title">Widget Settings</h4>
      <div class="hb-tabs">
       <button type="button" class="hb-tab is-active" data-tab="layout">Layout</button>
       <button type="button" class="hb-tab" data-tab="style">Style</button>
       <button type="button" class="hb-tab" data-tab="advanced">Advanced</button>
      </div>
      <div class="hb-responsive-editing-status">
        <label for="hb-responsive-device-select"><span>Editing</span><select id="hb-responsive-device-select" aria-label="Responsive editing device"><option value="desktop">Desktop</option><option value="laptop">Laptop</option><option value="tablet">Tablet</option><option value="mobile">Mobile</option></select></label>
        <label class="hb-responsive-visibility-control" for="hb-responsive-widget-visible"><span>Show Widget</span><span class="hb-switch"><input id="hb-responsive-widget-visible" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
      </div>
       <div class="hb-tab-panel is-active" data-panel="layout">
       <div class="hb-site-logo-only">
         <span class="hb-site-logo-picker-label">Logo</span>
         <div class="hb-image-picker-control hb-site-logo-picker-control">
           <button id="hb-setting-site-logo-choose" class="hb-image-choose-button" type="button" title="Choose or replace logo" aria-label="Choose or replace logo"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-site-logo-preview" src="" alt="" hidden></button>
           <button id="hb-setting-site-logo-clear" class="hb-style-icon-button" type="button" title="Remove logo" aria-label="Remove logo"><?php echo hibuilder_icon('trash'); ?></button>
           <input id="hb-setting-site-logo-url" type="hidden">
         </div>
         <label>Site Title <input id="hb-setting-site-logo-title" type="text"></label>
         <label>Tagline <textarea id="hb-setting-site-logo-tagline" rows="3"></textarea></label>
         <div class="hb-site-logo-display-options">
           <label class="hb-switch-label hb-social-switch-row" for="hb-setting-site-logo-show-title"><span>Site Title</span><span class="hb-switch"><input id="hb-setting-site-logo-show-title" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-switch-label hb-social-switch-row" for="hb-setting-site-logo-show-tagline"><span>Tagline</span><span class="hb-switch"><input id="hb-setting-site-logo-show-tagline" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
       </div>
        <div class="hb-cart-icon-only">
          <label>Icon
           <select id="hb-setting-cart-icon-style" class="hb-lucide-select" data-icon-value="hb-setting-cart-icon-value"><option value="icons" selected>Icons</option><option value="none">None</option></select>
          </label>
          <input id="hb-setting-cart-icon-value" type="hidden" value="shopping-cart"><input id="hb-setting-cart-icon-url" type="hidden">
       </div>
       <div class="hb-search-only">
         <span class="hb-site-logo-picker-label">Custom Icon</span>
         <div class="hb-image-picker-control hb-search-icon-picker-control">
           <button id="hb-setting-search-icon-choose" class="hb-image-choose-button" type="button" title="Choose or replace search icon" aria-label="Choose or replace search icon"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-search-icon-preview" src="" alt="" hidden></button>
           <button id="hb-setting-search-icon-clear" class="hb-style-icon-button" type="button" title="Remove custom search icon" aria-label="Remove custom search icon" hidden><?php echo hibuilder_icon('trash'); ?></button>
           <input id="hb-setting-search-icon-url" type="hidden">
         </div>
       </div>
       <div class="hb-banner-only hb-banner-layout-controls">
         <label>Heading <input id="hb-setting-banner-title" type="text" value="Build something remarkable"></label>
         <label>Heading Tag <select id="hb-setting-banner-tag"><option value="h1">H1</option><option value="h2">H2</option><option value="h3">H3</option><option value="h4">H4</option></select></label>
         <label class="hb-banner-wide-control">Supporting Text <textarea id="hb-setting-banner-text" rows="4">Introduce your offer with a clear message that helps visitors take the next step.</textarea></label>
         <label>Button Text <input id="hb-setting-banner-button-text" type="text" value="Get Started" placeholder="Leave empty to hide"></label>
         <label>Button Link <input id="hb-setting-banner-button-url" type="url" value="#" placeholder="https://"></label>
         <label class="hb-social-switch-row hb-banner-wide-control hb-banner-switch-row" for="hb-setting-banner-button-new-tab"><span>Open button in new tab</span><span class="hb-switch"><input id="hb-setting-banner-button-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <div class="hb-banner-icon-control">
           <div>Content Position</div>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-banner-position">
             <button type="button" data-value="start" title="Position content at top" aria-label="Position banner content at top"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14M7 9h10M8.5 14h7"/></svg></button>
             <button type="button" data-value="center" title="Position content in center" aria-label="Position banner content in center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.5 7h7M7 12h10M8.5 17h7"/></svg></button>
             <button type="button" data-value="end" title="Position content at bottom" aria-label="Position banner content at bottom"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.5 10h7M7 15h10M5 20h14"/></svg></button>
           </div>
           <input id="hb-setting-banner-position" type="hidden" value="center">
         </div>
         <div class="hb-banner-icon-control">
           <div>Text Alignment</div>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-banner-align">
             <button type="button" data-value="left" title="Align text left" aria-label="Align banner text left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="center" title="Align text center" aria-label="Align banner text center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="right" title="Align text right" aria-label="Align banner text right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button>
           </div>
           <input id="hb-setting-banner-align" type="hidden" value="left">
         </div>
         <label>Content Width <select id="hb-setting-banner-content-width"><option value="boxed" selected>Boxed</option><option value="full">Full Width</option></select></label>
         <label>Minimum Height <input id="hb-setting-banner-height" type="text" value="520px" placeholder="520px"></label>
         <div class="hb-banner-image-picker hb-banner-wide-control"><span class="hb-banner-control-label">Background Image</span><div class="hb-banner-image-actions"><button id="hb-setting-banner-image-choose" class="hb-image-choose-button" type="button" title="Choose or replace background image" aria-label="Choose or replace background image"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-banner-image-preview" src="" alt="" hidden></button><button id="hb-setting-banner-image-clear" class="hb-style-icon-button" type="button" title="Remove banner image" aria-label="Remove banner image" hidden><?php echo hibuilder_icon('trash'); ?></button></div></div>
         <label class="hb-banner-wide-control">Background Image URL <input id="hb-setting-banner-image" type="url" placeholder="Choose or paste an image URL"></label>
         <label>Image Position <select id="hb-setting-banner-image-position"><option value="center">Center</option><option value="top">Top</option><option value="bottom">Bottom</option><option value="left">Left</option><option value="right">Right</option></select></label>
         <label>Image Size <select id="hb-setting-banner-image-size"><option value="cover">Cover</option><option value="contain">Contain</option><option value="auto">Auto</option></select></label>
       </div>
       <div class="hb-header-only">
         <label class="hb-advance-heading-only">Query <select id="hb-setting-heading-query"><option value="post">Post</option><option value="product">Product</option><option value="category">Post Current Category</option></select></label>
         <label>Header Text <span class="hb-heading-text-row"><input id="hb-setting-header-text" type="text" placeholder="Header"><button class="hb-advance-heading-only" id="hb-heading-dynamic-toggle" type="button" title="Dynamic content" aria-label="Choose dynamic heading" aria-expanded="false" aria-controls="hb-heading-dynamic-picker"><?php echo hibuilder_icon('database-search'); ?></button></span></label>
         <div id="hb-heading-dynamic-picker" hidden>
           <button id="hb-heading-dynamic-title" data-heading-source="title" type="button">Post Title</button>
           <button data-heading-source="author" type="button">Author Name</button>
           <button data-heading-source="date" type="button">Date</button>
           <button data-heading-source="categories" type="button">Categories</button>
           <button data-heading-source="tags" type="button">Tags</button>
           <button data-heading-source="price" type="button">Price</button>
           <button data-heading-source="regular_price" type="button">Regular Price</button>
           <button data-heading-source="sale_price" type="button">Sale Price</button>
           <button data-heading-source="sku" type="button">SKU</button>
           <button data-heading-source="stock_status" type="button">Stock Status</button>
           <button data-heading-source="attributes" type="button">Product Attributes</button>
           <button data-heading-source="average_rating" type="button">Average Rating</button>
           <button data-heading-source="review_count" type="button">Review Count</button>
         </div>
         <label>HTML Tag
           <select id="hb-setting-header-tag">
             <option value="h1">H1</option>
             <option value="h2">H2</option>
             <option value="h3">H3</option>
             <option value="h4">H4</option>
             <option value="h5">H5</option>
              <option value="h6">H6</option>
              <option value="h7">H7</option>
              <option value="p">P</option>
            </select>
         </label>
         <label>Header Link <input id="hb-setting-header-link" type="url" placeholder="https://example.com"></label>
         <div class="hb-button-link-options hb-header-link-options">
           <label class="hb-social-switch-row" for="hb-setting-header-new-tab"><span>Open in new tab</span><span class="hb-switch"><input id="hb-setting-header-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-header-nofollow"><span>Nofollow</span><span class="hb-switch"><input id="hb-setting-header-nofollow" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
       </div>
       <div class="hb-breadcrumb-only">
         <label>Separator <input id="hb-setting-breadcrumb-separator" type="text" maxlength="8" value="/" placeholder="/"></label>
         <label>Home Label <input id="hb-setting-breadcrumb-home-label" type="text" maxlength="80" value="Home" placeholder="Home"></label>
         <label class="hb-social-switch-row" for="hb-setting-breadcrumb-show-home"><span>Show Home</span><span class="hb-switch"><input id="hb-setting-breadcrumb-show-home" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <p class="hb-setting-help">Breadcrumb links and the current title are generated automatically for each live page.</p>
       </div>
       <div class="hb-countdown-only">
         <label>End Date and Time <input id="hb-setting-countdown-date" type="datetime-local"></label>
         <label>After Expiration <select id="hb-setting-countdown-expiry-action"><option value="zero">Keep showing zero</option><option value="message">Show a message</option></select></label>
         <label class="hb-countdown-expired-message-control">Expired Message <input id="hb-setting-countdown-expired-message" type="text" value="The countdown has ended."></label>
         <div class="hb-countdown-unit-controls">
           <?php foreach(['days'=>'Days','hours'=>'Hours','minutes'=>'Minutes','seconds'=>'Seconds'] as $countdown_key=>$countdown_label): ?>
             <fieldset class="hb-countdown-unit-control">
               <legend><?php echo esc_html($countdown_label); ?></legend>
               <label class="hb-social-switch-row" for="hb-setting-countdown-show-<?php echo esc_attr($countdown_key); ?>"><span>Show</span><span class="hb-switch"><input id="hb-setting-countdown-show-<?php echo esc_attr($countdown_key); ?>" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
               <label>Label <input id="hb-setting-countdown-<?php echo esc_attr($countdown_key); ?>-label" type="text" value="<?php echo esc_attr($countdown_label); ?>" maxlength="30"></label>
               <label>Label Icon <select id="hb-setting-countdown-<?php echo esc_attr($countdown_key); ?>-icon"><option value="none">None</option><option value="calendar">Calendar</option><option value="clock">Clock</option><option value="hourglass">Hourglass</option><option value="timer">Timer</option></select></label>
             </fieldset>
           <?php endforeach; ?>
         </div>
       </div>
       <div class="hb-marquee-text-only">
         <label>Direction <select id="hb-setting-marquee-direction"><option value="left">Move Left</option><option value="right">Move Right</option></select></label>
         <label>Animation Duration (seconds) <input id="hb-setting-marquee-duration" type="number" min="3" max="120" step="1" value="18"></label>
         <label class="hb-social-switch-row" for="hb-setting-marquee-pause"><span>Pause on Hover</span><span class="hb-switch"><input id="hb-setting-marquee-pause" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
       </div>
       <div class="hb-before-after-only hb-before-after-layout-controls">
         <div class="hb-before-after-image-control">
           <span>Before Image</span><button id="hb-setting-before-after-before-clear" class="hb-before-after-image-clear" type="button" title="Remove before image" aria-label="Remove before image" hidden><?php echo hibuilder_icon('trash'); ?></button><button id="hb-setting-before-after-before-choose" class="hb-image-choose-button" type="button" title="Choose or replace before image" aria-label="Choose or replace before image"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-before-after-before-preview" src="" alt="" hidden></button>
           <label>Image URL <input id="hb-setting-before-after-before-src" type="url" placeholder="Choose or paste an image URL"></label>
           <label>Alt Text <input id="hb-setting-before-after-before-alt" type="text" maxlength="300" placeholder="Describe the before image"></label>
           <label>Label <input id="hb-setting-before-after-before-label" type="text" maxlength="80" value="Before"></label>
         </div>
         <div class="hb-before-after-image-control">
           <span>After Image</span><button id="hb-setting-before-after-after-clear" class="hb-before-after-image-clear" type="button" title="Remove after image" aria-label="Remove after image" hidden><?php echo hibuilder_icon('trash'); ?></button><button id="hb-setting-before-after-after-choose" class="hb-image-choose-button" type="button" title="Choose or replace after image" aria-label="Choose or replace after image"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-before-after-after-preview" src="" alt="" hidden></button>
           <label>Image URL <input id="hb-setting-before-after-after-src" type="url" placeholder="Choose or paste an image URL"></label>
           <label>Alt Text <input id="hb-setting-before-after-after-alt" type="text" maxlength="300" placeholder="Describe the after image"></label>
           <label>Label <input id="hb-setting-before-after-after-label" type="text" maxlength="80" value="After"></label>
         </div>
         <label>Slide Trigger <select id="hb-setting-before-after-trigger"><option value="drag">Drag</option><option value="hover">Mouse Hover</option></select></label>
         <label class="hb-social-switch-row" for="hb-setting-before-after-show-labels"><span>Show Labels</span><span class="hb-switch"><input id="hb-setting-before-after-show-labels" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <label class="hb-social-switch-row" for="hb-setting-before-after-overlay"><span>Image Overlay</span><span class="hb-switch"><input id="hb-setting-before-after-overlay" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
       </div>
       <div class="hb-text-only">
         <div class="hb-advance-text-only">
           <label>Query <select id="hb-setting-dynamic-text-query"><option value="post">Post</option><option value="product">Product</option><option value="category">Post Current Category</option></select></label>
           <label>Dynamic Content <select id="hb-setting-dynamic-text-source"><option value="content">Content</option><option value="excerpt">Excerpt</option><option value="short_description">Short Description</option></select></label>
         </div>
         <div class="hb-rich-editor-shell" data-mode="visual">
           <div class="hb-rich-editor-header">
             <button id="hb-text-add-media" type="button">&#128247; Add Media</button>
             <div class="hb-rich-editor-tabs"><button class="is-active" type="button" data-editor-mode="visual">Visual</button><button type="button" data-editor-mode="code">Code</button></div>
           </div>
           <div class="hb-rich-toolbar">
             <select id="hb-text-format" aria-label="Text format"><option value="p">Paragraph</option><option value="h2">Heading 2</option><option value="h3">Heading 3</option><option value="h4">Heading 4</option><option value="blockquote">Quote</option></select>
             <button type="button" data-command="bold" title="Bold" aria-label="Bold"><?php echo hibuilder_icon('bold'); ?></button>
             <button type="button" data-command="italic" title="Italic" aria-label="Italic"><?php echo hibuilder_icon('italic'); ?></button>
             <button type="button" data-command="underline" title="Underline" aria-label="Underline"><?php echo hibuilder_icon('underline'); ?></button>
             <button type="button" data-command="insertUnorderedList" title="Bulleted list" aria-label="Bulleted list"><?php echo hibuilder_icon('list'); ?></button>
             <button type="button" data-command="insertOrderedList" title="Numbered list" aria-label="Numbered list"><?php echo hibuilder_icon('list-ordered'); ?></button>
             <button type="button" data-command="createLink" title="Insert link" aria-label="Insert link"><?php echo hibuilder_icon('link'); ?></button>
             <button type="button" data-command="fullscreen" title="Fullscreen" aria-label="Fullscreen"><?php echo hibuilder_icon('maximize'); ?></button>
             <button type="button" data-command="removeFormat" title="Clear formatting" aria-label="Clear formatting"><?php echo hibuilder_icon('eraser'); ?></button>
           </div>
           <div id="hb-setting-text-editor" contenteditable="true"></div>
           <textarea id="hb-setting-text-code" aria-label="HTML code"></textarea>
         </div>
       </div>
       <div class="hb-button-only">
         <label>Button Text <input id="hb-setting-button-text" type="text" placeholder="Button"></label>
         <label>Button Link <input id="hb-setting-button-link" type="url" placeholder="https://example.com"></label>
         <div class="hb-button-icon-picker">
           <label>Icon
             <select id="hb-setting-button-icon" class="hb-lucide-select" data-icon-value="hb-setting-button-icon-value">
               <option value="icons">Icons</option><option value="none">None</option>
             </select>
           </label>
           <input id="hb-setting-button-icon-value" type="hidden" value="none"><input id="hb-setting-button-custom-icon" type="hidden">
         </div>
         <div class="hb-button-link-options">
           <label class="hb-social-switch-row" for="hb-setting-button-new-tab"><span>Open in new tab</span><span class="hb-switch"><input id="hb-setting-button-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-button-nofollow"><span>Nofollow</span><span class="hb-switch"><input id="hb-setting-button-nofollow" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
          <div class="hb-alignment-control">
            <div>Button Alignment</div>
            <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-button-align">
              <button type="button" data-value="left" title="Align left" aria-label="Align button left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
              <button type="button" data-value="center" title="Align center" aria-label="Align button center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
              <button type="button" data-value="right" title="Align right" aria-label="Align button right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button>
            </div>
            <input id="hb-setting-button-align" type="hidden" value="left">
          </div>
       </div>
       <div class="hb-image-only">
         <div class="hb-advance-image-only">
           <label>Query <select id="hb-setting-dynamic-image-query"><option value="post">Post</option><option value="product">Product</option></select></label>
           <label>Dynamic Image <select id="hb-setting-dynamic-image-source"><option value="featured">Featured Image</option></select></label>
         </div>
         <div class="hb-image-picker-control">
           <button id="hb-setting-image-choose" class="hb-image-choose-button" type="button" title="Choose or replace image" aria-label="Choose or replace image"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-image-preview" src="" alt="" hidden></button>
           <button id="hb-setting-image-clear" type="button" title="Remove selected image" aria-label="Remove selected image" hidden><?php echo hibuilder_icon('trash'); ?></button>
         </div>
         <input id="hb-setting-image-url" type="hidden">
          <label>Alt Text <input id="hb-setting-image-alt" type="text" placeholder="Image description"></label>
          <input id="hb-setting-image-sizes" type="hidden">
          <label>Source Resolution
            <select id="hb-setting-image-size">
              <option value="thumbnail">Thumbnail</option>
              <option value="medium">Medium</option>
              <option value="medium_large">Medium Large</option>
              <option value="large">Large</option>
              <option value="full">Full</option>
              <option value="custom">Custom</option>
            </select>
          </label>
          <div class="hb-image-link-options">
            <label>Image Link <input id="hb-setting-image-link" type="url" placeholder="https://example.com"></label>
            <div class="hb-button-link-options">
              <label class="hb-social-switch-row" for="hb-setting-image-new-tab"><span>Open in new tab</span><span class="hb-switch"><input id="hb-setting-image-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
              <label class="hb-social-switch-row" for="hb-setting-image-nofollow"><span>Nofollow</span><span class="hb-switch"><input id="hb-setting-image-nofollow" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
            </div>
          </div>
       </div>
       <div class="hb-image-hover-only">
         <label>Hover Text <textarea id="hb-setting-image-hover-text" rows="4" placeholder="Enter text shown when the image is hovered">Discover more</textarea></label>
         <div class="hb-image-hover-icon-control">
           <span>Hover Transition</span>
           <div class="hb-choice-group hb-choice-group-five" data-setting="hb-setting-image-hover-transition">
             <button type="button" data-value="left" title="Slide from left" aria-label="Slide overlay from left"><?php echo hibuilder_icon('arrow-right'); ?></button>
             <button type="button" data-value="top" title="Slide from top" aria-label="Slide overlay from top"><?php echo hibuilder_icon('arrow-down'); ?></button>
             <button type="button" data-value="bottom" title="Slide from bottom" aria-label="Slide overlay from bottom"><?php echo hibuilder_icon('arrow-up'); ?></button>
             <button type="button" data-value="right" title="Slide from right" aria-label="Slide overlay from right"><?php echo hibuilder_icon('arrow-left'); ?></button>
             <button type="button" data-value="fade" title="Fade in" aria-label="Fade overlay in"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7" opacity=".55"/><circle cx="12" cy="12" r="10" opacity=".25"/></svg></button>
           </div>
           <input id="hb-setting-image-hover-transition" type="hidden" value="left">
         </div>
         <div class="hb-image-hover-icon-control">
           <span>Text Position</span>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-image-hover-position">
             <button type="button" data-value="top" title="Position text at top" aria-label="Position hover text at top"><?php echo hibuilder_icon('arrow-up'); ?></button>
             <button type="button" data-value="center" title="Position text in center" aria-label="Position hover text in center"><?php echo hibuilder_icon('arrow-up-down'); ?></button>
             <button type="button" data-value="bottom" title="Position text at bottom" aria-label="Position hover text at bottom"><?php echo hibuilder_icon('arrow-down'); ?></button>
           </div>
           <input id="hb-setting-image-hover-position" type="hidden" value="center">
         </div>
         <label>Hover Box Height
           <select id="hb-setting-image-hover-box-height">
             <option value="auto">Auto — Fit Text</option>
             <option value="full">Full Image</option>
             <option value="custom">Custom</option>
           </select>
         </label>
         <label class="hb-image-hover-custom-height-only">Custom Box Height <input id="hb-setting-image-hover-custom-height" type="text" value="120px" placeholder="120px"></label>
       </div>
       <div class="hb-gallery-only">
         <label>Gallery Layout <select id="hb-setting-gallery-layout"><option value="grid">Grid</option><option value="masonry">Masonry</option><option value="slider">Slider</option></select></label>
         <div class="hb-gallery-slider-only">
           <label class="hb-gallery-navigation-control">Navigation <select id="hb-setting-gallery-navigation"><option value="arrows-dots">Arrows and Dots</option><option value="arrows">Arrows</option><option value="dots">Dots</option><option value="none">None</option></select></label>
           <div class="hb-gallery-transition-control">
             <span>Transition</span>
             <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-gallery-transition">
               <button type="button" data-value="slide-left" title="Slide left" aria-label="Slide gallery image left"><?php echo hibuilder_icon('arrow-left'); ?></button>
               <button type="button" data-value="slide-right" title="Slide right" aria-label="Slide gallery image right"><?php echo hibuilder_icon('arrow-right'); ?></button>
               <button type="button" data-value="fade" title="Fade in and out" aria-label="Fade gallery image in and out"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7" opacity=".55"/><circle cx="12" cy="12" r="10" opacity=".25"/></svg></button>
             </div>
             <input id="hb-setting-gallery-transition" type="hidden" value="slide-left">
           </div>
           <label class="hb-social-switch-row hb-gallery-autoplay-control" for="hb-setting-gallery-autoplay"><span>Autoplay</span><span class="hb-switch"><input id="hb-setting-gallery-autoplay" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-gallery-speed-control">Speed <input id="hb-setting-gallery-delay" type="number" min="1" step="0.5" value="5"></label>
         </div>
         <div class="hb-list-items-heading"><strong>Gallery Images</strong><span>Drag to reorder</span></div>
         <div id="hb-gallery-items" class="hb-list-items"></div>
         <button id="hb-gallery-add-images" class="hb-list-add-item" type="button">+ Add Images</button>
         <div class="hb-list-item-editor hb-gallery-item-editor">
           <label class="hb-list-text-field">Alt Text <input id="hb-setting-gallery-alt" type="text" placeholder="Describe this image for search engines"></label>
           <p class="hb-setting-help">Describe the image accurately and concisely for accessibility and SEO.</p>
         </div>
       </div>
       <div class="hb-html-only">
         <label>HTML Code <textarea id="hb-setting-html-code" rows="8" placeholder="<div>Your custom HTML</div>"></textarea></label>
       </div>
       <div class="hb-map-only">
         <label>Location <input id="hb-setting-map-location" type="text" value="London Eye, London, United Kingdom" placeholder="Enter an address or landmark"></label>
         <label>Zoom <input id="hb-setting-map-zoom" type="range" min="1" max="20" value="10"><output id="hb-setting-map-zoom-value">10</output></label>
       </div>
       <div class="hb-video-only">
         <label>Source <select id="hb-setting-video-source"><option value="youtube">YouTube</option><option value="vimeo">Vimeo</option><option value="dailymotion">Dailymotion</option><option value="self">Self Hosted</option></select></label>
         <label>Video Link <input id="hb-setting-video-url" type="url" placeholder="Paste the video URL"></label>
         <h4 class="hb-style-section-title">Video Options</h4>
         <div class="hb-video-options-grid">
           <label class="hb-social-switch-row" for="hb-setting-video-autoplay"><span>Autoplay</span><span class="hb-switch"><input id="hb-setting-video-autoplay" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-video-mute"><span>Mute</span><span class="hb-switch"><input id="hb-setting-video-mute" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-video-loop"><span>Loop</span><span class="hb-switch"><input id="hb-setting-video-loop" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-video-controls"><span>Player Controls</span><span class="hb-switch"><input id="hb-setting-video-controls" type="checkbox" value="1" role="switch" checked><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-video-captions"><span>Captions</span><span class="hb-switch"><input id="hb-setting-video-captions" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-video-privacy"><span>Privacy Mode</span><span class="hb-switch"><input id="hb-setting-video-privacy" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-video-lazy"><span>Lazy Load</span><span class="hb-switch"><input id="hb-setting-video-lazy" type="checkbox" value="1" role="switch" checked><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
       </div>
       <div class="hb-shortcode-only">
         <label>Shortcode <textarea id="hb-setting-shortcode" rows="5" placeholder="[your_shortcode]"></textarea></label>
         <p class="hb-setting-help">Paste a registered WordPress shortcode. It will render on the live page.</p>
       </div>
       <div class="hb-cart-only">
         <label>Cart Heading <input id="hb-setting-cart-title" type="text" value="Cart" placeholder="Leave blank to hide"></label>
         <label>Column Gap (px) <input id="hb-setting-cart-gap" type="number" min="0" max="160" value="64"></label>
         <p class="hb-setting-help">Sample cart shown in the editor. The live page uses the visitor's WooCommerce cart. Use one Cart widget per page. Assign your Cart and Checkout pages in WooCommerce Settings &gt; Advanced.</p>
       </div>
       <div class="hb-checkout-only">
         <label>Checkout Heading <input id="hb-setting-checkout-title" type="text" value="Checkout" placeholder="Leave blank to hide"></label>
         <label>Column Gap (px) <input id="hb-setting-checkout-gap" type="number" min="0" max="160" value="64"></label>
         <p class="hb-setting-help">Sample checkout shown in the editor. The live page uses the visitor's WooCommerce checkout. Use one Checkout widget per page. Assign your Cart and Checkout pages in WooCommerce Settings &gt; Advanced.</p>
       </div>

       <div class="hb-account-only">
         <label>My Account Heading <input id="hb-setting-account-title" type="text" value="My Account" placeholder="Leave blank to hide"></label>
         <label>Column Gap (px) <input id="hb-setting-account-gap" type="number" min="0" max="160" value="64"></label>
         <p class="hb-setting-help">Sample account shown in the editor. Visitors see WooCommerce login or their account dashboard. Use one My Account widget per page. Assign this page as My account page in WooCommerce Settings &gt; Advanced so account links and forms work correctly.</p>
       </div>
       <div class="hb-accordions-only">
         <div class="hb-list-layout-control">
           <div>Layout</div>
           <div class="hb-choice-group" data-setting="hb-setting-accordion-layout">
             <button type="button" data-value="vertical" title="Vertical accordion" aria-label="Vertical accordion"><?php echo hibuilder_icon('list'); ?></button>
             <button type="button" data-value="horizontal" title="Horizontal accordion" aria-label="Horizontal accordion"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
           </div>
           <input id="hb-setting-accordion-layout" type="hidden" value="vertical">
         </div>
         <label class="hb-social-switch-row hb-accordion-full-width-control" for="hb-setting-accordion-full-width-content" hidden><span>Show Content Full Width</span><span class="hb-switch"><input id="hb-setting-accordion-full-width-content" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <div class="hb-accordion-items-heading hb-list-items-heading"><strong>Accordion Items</strong><span>Drag to reorder</span></div>
         <div id="hb-accordion-items" class="hb-accordion-items hb-list-items"></div>
         <div class="hb-accordion-add-control">
           <button id="hb-accordion-add-item" class="hb-accordion-add-item hb-list-add-item" type="button" aria-expanded="false">+ Add Item</button>
           <div id="hb-accordion-add-menu" class="hb-accordion-add-menu" hidden><button type="button" data-item-type="accordion">Accordion Item</button><button type="button" data-item-type="heading">Heading Text</button></div>
         </div>
         <div class="hb-accordion-item-editor hb-list-item-editor">
           <div class="hb-accordion-heading-editor-fields">
             <label class="hb-list-text-field">Heading <input id="hb-setting-accordion-item-title" type="text" placeholder="Accordion heading"></label>
             <label class="hb-accordion-heading-text-tag">Heading Tag <select id="hb-setting-accordion-heading-text-tag"><option value="h1">H1</option><option value="h2">H2</option><option value="h3">H3</option><option value="h4">H4</option><option value="h5">H5</option><option value="h6">H6</option><option value="div">div</option><option value="span">span</option></select></label>
           </div>
         </div>
         <div class="hb-accordion-layout-options">
           <label>Allow Multiple Open <select id="hb-setting-accordion-multiple"><option value="0">No</option><option value="1">Yes</option></select></label>
           <label>Default State <select id="hb-setting-accordion-default-state"><option value="first-open">First Item Open</option><option value="all-closed">All Items Closed</option></select></label>
           <label>Indicator Icon <select id="hb-setting-accordion-icon"><option value="chevron">Up / Down</option><option value="plus-minus">Plus / Minus</option></select></label>
           <label>Heading Tag <select id="hb-setting-accordion-heading-tag"><option value="div">div</option><option value="h1">H1</option><option value="h2">H2</option><option value="h3">H3</option><option value="h4">H4</option><option value="h5">H5</option><option value="h6">H6</option><option value="span">span</option></select></label>
           <div class="hb-accordion-icon-alignment-control"><div>Icon Alignment</div><div class="hb-choice-group" data-setting="hb-setting-accordion-icon-align"><button type="button" data-value="left" title="Icon on left" aria-label="Place accordion icon on the left"><?php echo hibuilder_icon('arrow-left'); ?></button><button type="button" data-value="right" title="Icon on right" aria-label="Place accordion icon on the right"><?php echo hibuilder_icon('arrow-right'); ?></button></div><input id="hb-setting-accordion-icon-align" type="hidden" value="right"></div>
         </div>
         <p class="hb-setting-help">Drop widgets into an open panel. Add a Columns widget inside to organize its content.</p>
       </div>
       <div class="hb-social-only">
        <div class="hb-list-layout-control"><div>Layout</div><div class="hb-choice-group" data-setting="hb-setting-social-layout"><button type="button" data-value="vertical" title="Vertical" aria-label="Vertical social links"><?php echo hibuilder_icon('list'); ?></button><button type="button" data-value="horizontal" title="Horizontal" aria-label="Horizontal social links"><?php echo hibuilder_icon('arrow-left-right'); ?></button></div><input id="hb-setting-social-layout" type="hidden" value="horizontal"></div>
        <div class="hb-list-layout-control hb-social-alignment-control"><div>Alignment</div><div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-social-align"><button type="button" data-value="left" title="Align left" aria-label="Align social links left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button><button type="button" data-value="center" title="Align center" aria-label="Align social links center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button><button type="button" data-value="right" title="Align right" aria-label="Align social links right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button></div><input id="hb-setting-social-align" type="hidden" value="left"></div>
         <div class="hb-list-items-heading"><strong>Social Links</strong><span>Drag to reorder</span></div>
         <div id="hb-social-items" class="hb-list-items"></div>
         <button id="hb-social-add-item" class="hb-list-add-item" type="button">+ Add Social Link</button>
         <div class="hb-list-item-editor hb-social-item-editor">
           <label>Platform <select id="hb-setting-social-platform"><option value="facebook">Facebook</option><option value="instagram">Instagram</option><option value="x">X / Twitter</option><option value="linkedin">LinkedIn</option><option value="youtube">YouTube</option><option value="tiktok">TikTok</option><option value="pinterest">Pinterest</option><option value="whatsapp">WhatsApp</option><option value="custom">Custom</option></select></label>
           <label>Label <input id="hb-setting-social-label" type="text" placeholder="Facebook"></label>
           <div class="hb-social-custom-icon-control hb-list-text-field hb-list-icon-upload-row hb-list-custom-icon-upload-row">
             <div class="hb-list-icon-control hb-list-custom-icon-control"><span>Custom Icon</span><div class="hb-list-custom-icon-picker"><button id="hb-social-custom-icon-upload" class="hb-style-icon-button hb-image-choose-button" type="button" title="Choose custom social icon" aria-label="Choose custom social icon"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-social-custom-icon-preview" src="" alt="" hidden></button><button id="hb-social-custom-icon-clear" type="button" title="Remove custom icon" aria-label="Remove custom icon" hidden><?php echo hibuilder_icon('trash'); ?></button></div></div>
             <input id="hb-setting-social-custom-icon" type="hidden">
           </div>
           <label class="hb-list-text-field">URL <input id="hb-setting-social-url" type="url" placeholder="https://"></label>
           <label class="hb-social-switch-row hb-list-text-field" for="hb-setting-social-new-tab"><span>Open in new tab</span><span class="hb-switch"><input id="hb-setting-social-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row hb-list-text-field" for="hb-setting-social-nofollow"><span>Nofollow</span><span class="hb-switch"><input id="hb-setting-social-nofollow" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
       </div>
       <div class="hb-icons-only">
         <div class="hb-list-icon-upload-row hb-list-custom-icon-upload-row">
           <div class="hb-list-icon-control hb-list-custom-icon-control"><span>Custom Icon</span><div class="hb-list-custom-icon-picker"><button id="hb-icons-custom-upload" class="hb-style-icon-button hb-image-choose-button" type="button" title="Choose custom icon" aria-label="Choose custom icon"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-icons-custom-preview" src="" alt="" hidden></button><button id="hb-icons-custom-clear" type="button" title="Remove custom icon" aria-label="Remove custom icon" hidden><?php echo hibuilder_icon('trash'); ?></button></div></div>
           <input id="hb-setting-icons-custom" type="hidden">
         </div>
         <div class="hb-list-icon-upload-row hb-icons-source-row">
           <div class="hb-list-icon-control"><span>Icon</span><select id="hb-setting-icons-name" class="hb-lucide-select" data-icon-value="hb-setting-icons-value" aria-label="Icon"><option value="icons">Icons</option><option value="none">None</option></select><input id="hb-setting-icons-value" type="hidden" value="star"></div>
         </div>
          <label>Link <input id="hb-setting-icons-link" type="url" placeholder="https://example.com"></label>
          <div class="hb-button-link-options">
            <label class="hb-social-switch-row" for="hb-setting-icons-new-tab"><span>Open in new tab</span><span class="hb-switch"><input id="hb-setting-icons-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
            <label class="hb-social-switch-row" for="hb-setting-icons-nofollow"><span>Nofollow</span><span class="hb-switch"><input id="hb-setting-icons-nofollow" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
          </div>
       </div>
       <div class="hb-reviews-only">
         <h4 class="hb-accordion-title hb-google-reviews-title" data-accordion-target="#hb-google-reviews-import" data-default-closed="true">Import from Google</h4>
         <div id="hb-google-reviews-import" class="hb-google-reviews-import">
         <?php if(current_user_can('manage_options')): ?>
           <label>Google Places API Key <input id="hb-setting-google-reviews-api-key" type="password" autocomplete="new-password" placeholder="Enter API key"></label>
           <label>Business Name or Place ID <input id="hb-setting-google-reviews-place" type="text" placeholder="Business name, location, or ChIJ… Place ID"></label>
           <button id="hb-google-reviews-load" type="button">Load Google Reviews</button>
           <p class="hb-setting-help">Loading from Google replaces the current manual review items in this widget.</p>
           <p id="hb-google-reviews-status" class="hb-setting-help" role="status"></p>
         <?php else: ?>
           <p class="hb-setting-help">Only an administrator can import reviews from Google.</p>
         <?php endif; ?>
         </div>
         <div class="hb-list-items-heading"><strong>Review Items</strong><span>Drag to reorder</span></div>
         <div id="hb-review-items" class="hb-list-items"></div>
         <button id="hb-review-add-item" class="hb-list-add-item" type="button">+ Add Review</button>
         <div class="hb-list-item-editor hb-review-item-editor">
           <label>Reviewer Name <input id="hb-setting-review-name" type="text" placeholder="Jane Smith"></label>
           <label>Title <input id="hb-setting-review-title" type="text" placeholder="Customer"></label>
           <div class="hb-review-image-control hb-list-text-field"><span>Choose Image</span><input id="hb-setting-review-image" type="hidden"><div class="hb-review-image-picker"><button id="hb-review-image-upload" class="hb-image-choose-button" type="button" title="Choose or replace reviewer image" aria-label="Choose or replace reviewer image"><?php echo hibuilder_icon('image'); ?><img id="hb-review-image-preview" src="" alt="Selected reviewer image" hidden></button><button id="hb-review-image-clear" type="button" title="Remove reviewer image" aria-label="Remove reviewer image" hidden><?php echo hibuilder_icon('trash'); ?></button></div></div>
           <label>Rating <select id="hb-setting-review-rating"><option value="5">5</option><option value="4.5">4.5</option><option value="4">4</option><option value="3.5">3.5</option><option value="3">3</option><option value="2.5">2.5</option><option value="2">2</option><option value="1.5">1.5</option><option value="1">1</option><option value="0">0</option></select></label>
           <label>Link <input id="hb-setting-review-link" type="url" placeholder="https://"></label>
           <label class="hb-list-text-field">Review <textarea id="hb-setting-review-text" rows="4" placeholder="Write the review"></textarea></label>
         </div>
         <div class="hb-review-layout-options">
           <label>Slides Per View <select id="hb-setting-reviews-show"><?php for($i=1;$i<=4;$i++): ?><option value="<?php echo $i; ?>"<?php selected($i,3); ?>><?php echo $i; ?></option><?php endfor; ?></select></label>
           <label>Navigation <select id="hb-setting-reviews-navigation"><option value="arrows-dots">Arrows and Dots</option><option value="arrows">Arrows</option><option value="dots">Dots</option><option value="none">None</option></select></label>
           <label>Autoplay <select id="hb-setting-reviews-autoplay"><option value="0">Off</option><option value="1">On</option></select></label>
           <label>Autoplay Speed <input id="hb-setting-reviews-speed" type="number" min="1" step="0.5" value="5"></label>
         </div>
       </div>
       <div class="hb-form-only">
         <label>Form Name <input id="hb-setting-form-name" type="text" value="Contact Form" placeholder="Contact Form"></label>
         <div class="hb-form-alignment-control"><div>Content Alignment</div><div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-form-align"><button type="button" data-value="left" title="Align content left" aria-label="Align form content left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button><button type="button" data-value="center" title="Align content center" aria-label="Align form content center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button><button type="button" data-value="right" title="Align content right" aria-label="Align form content right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button></div><input id="hb-setting-form-align" type="hidden" value="left"></div>
         <div class="hb-form-fields-heading"><strong>Form Fields</strong><span>Select a field to edit</span></div>
         <div id="hb-form-fields-list" class="hb-form-fields-list"></div>
         <button id="hb-form-add-field" class="hb-form-add-field" type="button">+ Add Field</button>
         <div id="hb-form-field-editor" class="hb-form-field-editor">
           <label>Field Label <input id="hb-setting-form-field-label" type="text" placeholder="Field label"></label>
           <label>Field Type <select id="hb-setting-form-field-type"><option value="text">Text</option><option value="email">Email</option><option value="tel">Phone</option><option value="textarea">Message</option></select></label>
           <label>Placeholder <input id="hb-setting-form-field-placeholder" type="text" placeholder="Placeholder"></label>
           <label>Required <select id="hb-setting-form-field-required"><option value="1">Yes</option><option value="0">No</option></select></label>
         </div>
         <input id="hb-setting-form-fields" type="hidden">
         <label>Columns (Max 4) <select id="hb-setting-form-columns"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option></select></label>
         <label>Input Size <select id="hb-setting-form-input-size"><option value="small">Small</option><option value="medium" selected>Medium</option><option value="large">Large</option></select></label>
         <div class="hb-form-display-options">
           <label class="hb-social-switch-row" for="hb-setting-form-labels"><span>Labels</span><span class="hb-switch"><input id="hb-setting-form-labels" type="checkbox" value="1" role="switch" checked><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label class="hb-social-switch-row" for="hb-setting-form-required-mark"><span>Required Mark</span><span class="hb-switch"><input id="hb-setting-form-required-mark" type="checkbox" value="1" role="switch" checked><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
       </div>
       <div class="hb-list-only">
         <div class="hb-list-layout-control">
           <div>Layout</div>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-list-layout">
             <button type="button" data-value="vertical" title="Vertical list" aria-label="Vertical list"><?php echo hibuilder_icon('list'); ?></button>
             <button type="button" data-value="horizontal" title="Horizontal list" aria-label="Horizontal list"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
           </div>
           <input id="hb-setting-list-layout" type="hidden" value="vertical">
         </div>
         <div class="hb-list-layout-control">
           <div>Content Layout</div>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-list-content-layout">
             <button type="button" data-value="inline" title="Icon, heading and content inline" aria-label="Inline content layout"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="4" cy="12" r="2"></circle><path d="M8 9h5M8 15h5M15 9h5M15 15h5"></path></svg></button>
             <button type="button" data-value="stacked" title="Content below heading" aria-label="Stacked content layout"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="4" cy="8" r="2"></circle><path d="M8 8h12M8 13h8M8 18h10"></path></svg></button>
           </div>
           <input id="hb-setting-list-content-layout" type="hidden" value="stacked">
         </div>
         <div class="hb-list-layout-control hb-list-alignment-control">
           <div>Alignment</div>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-list-align">
             <button type="button" data-value="left" title="Align left" aria-label="Align list left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="center" title="Align center" aria-label="Align list center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="right" title="Align right" aria-label="Align list right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button>
           </div>
           <input id="hb-setting-list-align" type="hidden" value="left">
         </div>
         <div class="hb-list-items-heading"><strong>List Items</strong><span>Drag to reorder</span></div>
         <div id="hb-list-items" class="hb-list-items"></div>
         <button id="hb-list-add-item" class="hb-list-add-item" type="button">+ Add Item</button>
         <div id="hb-list-item-editor" class="hb-list-item-editor">
           <label class="hb-list-text-field">Heading <input id="hb-setting-list-item-text" type="text" placeholder="List item heading"></label>
           <label class="hb-list-content-field">Content <textarea id="hb-setting-list-item-content" rows="3" placeholder="Add supporting content"></textarea></label>
           <label class="hb-list-text-field">Link <input id="hb-setting-list-item-link" type="url" placeholder="https://example.com"></label>
           <label class="hb-social-switch-row hb-list-text-field" for="hb-setting-list-item-new-tab"><span>Open in new tab</span><span class="hb-switch"><input id="hb-setting-list-item-new-tab" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
         <div id="hb-list-item-options" class="hb-list-item-editor hb-list-item-options">
           <div class="hb-list-icon-upload-row hb-list-custom-icon-upload-row">
             <div class="hb-list-icon-control hb-list-custom-icon-control"><span>Custom Icon</span><div class="hb-list-custom-icon-picker"><button id="hb-list-custom-icon-upload" class="hb-style-icon-button hb-image-choose-button" type="button" title="Upload custom SVG, PNG, or JPG icon" aria-label="Upload custom icon"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-list-custom-icon-preview" src="" alt="" hidden></button><button id="hb-list-custom-icon-clear" type="button" title="Remove custom icon" aria-label="Remove custom icon" hidden><?php echo hibuilder_icon('trash'); ?></button></div></div>
             <input id="hb-setting-list-item-custom-icon" type="hidden">
           </div>
           <div class="hb-list-icon-upload-row">
             <div class="hb-list-icon-control"><span>Icon</span><select id="hb-setting-list-item-icon" class="hb-lucide-select" data-icon-value="hb-setting-list-item-icon-value" aria-label="List item icon"><option value="icons">Icons</option><option value="none">None</option></select><input id="hb-setting-list-item-icon-value" type="hidden" value="check"></div>
             <label class="hb-list-heading-tag-control">Heading Tag <select id="hb-setting-list-item-tag"><option value="span">Span</option><option value="p">P</option><option value="strong">Strong</option><option value="h2">H2</option><option value="h3">H3</option><option value="h4">H4</option><option value="h5">H5</option><option value="h6">H6</option></select></label>
           </div>
           <label class="hb-social-switch-row hb-list-divider-toggle" for="hb-setting-list-divider-visible"><span>Show Bottom Divider</span><span class="hb-switch"><input id="hb-setting-list-divider-visible" type="checkbox" value="1" role="switch" checked><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
         <input id="hb-setting-list-items" type="hidden">
       </div>
       <div class="hb-menu-only">
         <div class="hb-list-layout-control">
           <div>Menu Layout</div>
           <div class="hb-choice-group" data-setting="hb-setting-menu-layout">
             <button type="button" data-value="horizontal" title="Horizontal menu" aria-label="Horizontal menu"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
             <button type="button" data-value="vertical" title="Vertical menu" aria-label="Vertical menu"><?php echo hibuilder_icon('list'); ?></button>
           </div>
           <input id="hb-setting-menu-layout" type="hidden" value="horizontal">
         </div>
         <div class="hb-alignment-control hb-menu-alignment-control">
           <div>Alignment</div>
           <div class="hb-choice-group hb-choice-group-four" data-setting="hb-setting-menu-align">
             <button type="button" data-value="start" title="Align start" aria-label="Align menu to start"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5v14M8 8h12M8 12h8M8 16h10"/></svg></button>
             <button type="button" data-value="center" title="Align center" aria-label="Align menu to center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M5 8h14M7 12h10M6 16h12"/></svg></button>
             <button type="button" data-value="end" title="Align end" aria-label="Align menu to end"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 5v14M4 8h12M8 12h8M6 16h10"/></svg></button>
             <button type="button" data-value="stretch" title="Stretch menu" aria-label="Stretch menu items"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5v14M20 5v14M8 9h8M8 15h8M6 7l-2 2 2 2M18 13l2 2-2 2"/></svg></button>
           </div>
           <input id="hb-setting-menu-align" type="hidden" value="start">
         </div>
         <label>Open Submenus <select id="hb-setting-menu-open"><option value="click">On click</option><option value="hover">On hover</option></select></label>
         <label>Compact Breakpoint <select id="hb-setting-menu-breakpoint"><option value="none">Never</option><?php foreach(array_reverse(hibuilder_responsive_breakpoints(), true) as $breakpoint_device => $breakpoint_config): if(empty($breakpoint_config['max'])) continue; ?><option value="<?php echo esc_attr((string) absint($breakpoint_config['max'])); ?>"><?php echo esc_html($breakpoint_config['label'].' ('.absint($breakpoint_config['max']).'px)'); ?></option><?php endforeach; ?></select></label>
         <div class="hb-list-items-heading"><strong>Menu Links</strong><span>Drag to arrange</span></div>
         <p class="hb-setting-help hb-menu-drag-help">Drag up or down to reorder. While dragging, move slightly right to place the link under the menu above it, or left to return it to the main level.</p>
         <div id="hb-menu-items" class="hb-list-items"></div>
         <button id="hb-menu-add-item" class="hb-list-add-item" type="button">+ Add Menu Link</button>
         <div id="hb-menu-item-editor" class="hb-list-item-editor">
           <label>Label <input id="hb-setting-menu-item-label" type="text" placeholder="Menu label"></label>
           <label>Display As <select id="hb-setting-menu-item-appearance"><option value="link">Link</option><option value="button">Button</option></select></label>
           <div class="hb-menu-link-attributes-row">
             <label>Link ID <input id="hb-setting-menu-item-link-id" type="text"></label>
             <label>Link CSS <input id="hb-setting-menu-item-link-css" type="text"></label>
           </div>
           <div class="hb-menu-url-control">
             <label for="hb-setting-menu-item-url">URL</label>
             <div class="hb-menu-url-input-row">
               <input id="hb-setting-menu-item-url" type="url" placeholder="https:// or #section">
               <button id="hb-menu-page-picker-toggle" type="button" title="Choose a WordPress page" aria-label="Choose a WordPress page" aria-expanded="false"><?php echo hibuilder_icon('database-search'); ?></button>
             </div>
             <div id="hb-menu-page-picker" hidden>
               <label class="screen-reader-text" for="hb-menu-page-search">Search pages</label>
               <input id="hb-menu-page-search" type="search" placeholder="Search pages..." autocomplete="off">
               <div id="hb-menu-page-results" role="listbox" aria-label="Published pages"></div>
             </div>
           </div>
           <div class="hb-menu-item-options-row">
             <label>Icon <select id="hb-setting-menu-item-icon" class="hb-lucide-select" data-icon-value="hb-setting-menu-item-icon-value"><option value="icons">Icons</option><option value="none">None</option></select></label>
             <input id="hb-setting-menu-item-icon-value" type="hidden" value="none"><input id="hb-setting-menu-item-custom-icon" type="hidden">
             <label class="hb-menu-new-tab-control"><span>Open new tab</span><span class="hb-menu-switch-box"><span class="hb-switch"><input id="hb-setting-menu-item-new-tab" type="checkbox" value="1"><span class="hb-switch-track" aria-hidden="true"></span></span></span></label>
           </div>
           <div id="hb-menu-item-button-style" class="hb-menu-item-button-style" hidden>
             <label class="hb-menu-item-button-style-switch"><span>Button Style</span><span class="hb-switch"><input id="hb-setting-menu-item-button-style" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
             <div id="hb-menu-item-button-style-colors" class="hb-menu-item-button-style-colors" hidden>
               <label>Background Color <input id="hb-setting-menu-item-button-background" type="color" value="#17345b"></label>
               <label>Background Hover <input id="hb-setting-menu-item-button-hover-background" type="color" value="#274f80"></label>
               <label>Text Color <input id="hb-setting-menu-item-button-text" type="color" value="#ffffff"></label>
               <label>Text Hover <input id="hb-setting-menu-item-button-hover-text" type="color" value="#ffffff"></label>
             </div>
           </div>
         </div>
         <input id="hb-setting-menu-items" type="hidden">
       </div>
        <div class="hb-slider-only">
         <label class="hb-slider-full-control">Slider Name <input id="hb-setting-slider-name" type="text" placeholder="Image Slider"></label>
         <div class="hb-carousel-picker">
           <div id="hb-slider-selected-count" class="hb-carousel-selected">No Images Selected</div>
           <div id="hb-slider-thumbs" class="hb-carousel-thumbs"></div>
           <button id="hb-setting-slider-choose" class="hb-carousel-add hb-image-choose-button" type="button" title="Choose Image" aria-label="Choose Image"><?php echo hibuilder_icon('image-plus'); ?></button>
         </div>
         <textarea id="hb-setting-slider-slides" class="hb-slider-storage" rows="1"></textarea>
         <textarea id="hb-setting-slider-items" class="hb-slider-storage" rows="1"></textarea>
         <label class="hb-slider-full-control">Image Resolution
           <select id="hb-setting-slider-resolution">
             <option value="thumbnail">Thumbnail - 150 x 150</option>
             <option value="medium">Medium</option>
             <option value="large">Large</option>
             <option value="full">Full</option>
           </select>
         </label>
         <label>Slides to Show
           <select id="hb-setting-slider-show">
             <option value="">Default</option>
             <?php for($i = 1; $i <= 12; $i++): ?>
               <option value="<?php echo esc_attr($i); ?>"><?php echo esc_html($i); ?></option>
             <?php endfor; ?>
           </select>
         </label>
         <label>Slides to Scroll
           <select id="hb-setting-slider-scroll">
             <option value="">Default</option>
             <?php for($i = 1; $i <= 6; $i++): ?>
               <option value="<?php echo esc_attr($i); ?>"><?php echo esc_html($i); ?></option>
             <?php endfor; ?>
           </select>
         </label>
         <p class="hb-setting-help hb-slider-full-control">Set how many slides are scrolled per swipe.</p>
         <label class="hb-social-switch-row hb-slider-full-control hb-slider-stretch-control" for="hb-setting-slider-stretch"><span>Image Stretch</span><span class="hb-switch"><input id="hb-setting-slider-stretch" type="checkbox" value="yes" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <label class="hb-slider-full-control">Navigation
           <select id="hb-setting-slider-navigation">
             <option value="arrows-dots">Arrows and Dots</option>
             <option value="arrows">Arrows</option>
             <option value="dots">Dots</option>
             <option value="none">None</option>
           </select>
         </label>
         <div class="hb-slider-playback-controls">
           <label class="hb-social-switch-row hb-slider-autoplay-control" for="hb-setting-slider-playback"><span>Autoplay</span><span class="hb-switch"><input id="hb-setting-slider-playback" type="checkbox" value="automatic" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
           <label>Speed <input id="hb-setting-slider-delay" type="number" min="0.5" step="0.5" value="4"></label>
           <input id="hb-setting-slider-delay-unit" type="hidden" value="seconds">
         </div>
         <div class="hb-slider-transition-control hb-slider-full-control">
           <span>Transition</span>
           <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-slider-transition">
             <button type="button" data-value="slide-left" title="Slide left" aria-label="Slide slider image left"><?php echo hibuilder_icon('arrow-left'); ?></button>
             <button type="button" data-value="slide-right" title="Slide right" aria-label="Slide slider image right"><?php echo hibuilder_icon('arrow-right'); ?></button>
             <button type="button" data-value="fade" title="Fade in and out" aria-label="Fade slider image in and out"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7" opacity=".55"/><circle cx="12" cy="12" r="10" opacity=".25"/></svg></button>
           </div>
           <input id="hb-setting-slider-transition" type="hidden" value="slide-left">
         </div>
         <label>Link
           <select id="hb-setting-slider-link">
             <option value="none">None</option>
             <option value="media">Media File</option>
           </select>
         </label>
         <label>Caption
           <select id="hb-setting-slider-caption">
             <option value="none">None</option>
             <option value="caption">Attachment Caption</option>
             <option value="title">Attachment Title</option>
           </select>
         </label>
       </div>
       <template id="hb-product-category-options">
         <option value="0">All Product Categories</option>
         <?php $product_categories = taxonomy_exists('product_cat') ? get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]) : []; ?>
         <?php if(!is_wp_error($product_categories)): foreach($product_categories as $product_category): ?>
           <option value="<?php echo esc_attr($product_category->term_id); ?>"><?php echo esc_html($product_category->name); ?></option>
         <?php endforeach; endif; ?>
       </template>
       <div class="hb-posts-only">
         <label><span data-hb-posts-label="Posts Layout" data-hb-products-label="Products Layout">Posts Layout</span> <select id="hb-setting-post-layout"><option value="grid">Grid</option><option value="slider">Slider</option></select></label>
         <div class="hb-post-category-controls">
           <label><span id="hb-post-category-label">Category</span>
             <select id="hb-setting-post-category">
               <option value="0">All Categories</option>
               <?php foreach(get_categories(['hide_empty' => false]) as $category): ?>
                 <option value="<?php echo esc_attr($category->term_id); ?>"><?php echo esc_html($category->name); ?></option>
               <?php endforeach; ?>
             </select>
           </label>
           <label class="hb-post-grid-only">Pagination
             <select id="hb-setting-post-show-pagination"><option value="1">Show</option><option value="0">Hide</option></select>
           </label>
         </div>
         <div class="hb-post-grid-only hb-post-grid-primary-controls">
           <label><span data-hb-posts-label="Posts Per Page" data-hb-products-label="Products to Show">Posts Per Page</span> <input id="hb-setting-posts-per-page" type="number" min="1" max="50" value="4"></label>
           <label>Columns
             <select id="hb-setting-post-columns">
               <?php for($i = 1; $i <= 12; $i++): ?>
                 <option value="<?php echo esc_attr($i); ?>" <?php selected($i, 2); ?>><?php echo esc_html($i); ?></option>
               <?php endfor; ?>
             </select>
           </label>
         </div>
         <div class="hb-post-slider-only hb-post-slider-layout-controls">
           <label>Navigation <select id="hb-setting-post-slider-navigation"><option value="arrows-dots">Arrows and Dots</option><option value="arrows">Arrows</option><option value="dots">Dots</option><option value="none">None</option></select></label>
           <label>Slides to Show <select id="hb-setting-post-slider-show"><?php for($i=1;$i<=6;$i++): ?><option value="<?php echo esc_attr($i); ?>"><?php echo esc_html($i); ?></option><?php endfor; ?></select></label>
           <label>Autoplay <select id="hb-setting-post-slider-autoplay"><option value="0">Off</option><option value="1">On</option></select></label>
           <label>Autoplay Speed <input id="hb-setting-post-slider-delay" type="number" min="1" step="0.5" value="5"></label>
           <div class="hb-post-slider-transition-control">
             <span>Transition</span>
             <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-post-slider-transition">
               <button type="button" data-value="slide-left" title="Slide left" aria-label="Slide posts left"><?php echo hibuilder_icon('arrow-left'); ?></button>
               <button type="button" data-value="slide-right" title="Slide right" aria-label="Slide posts right"><?php echo hibuilder_icon('arrow-right'); ?></button>
               <button type="button" data-value="fade" title="Fade in and out" aria-label="Fade posts in and out"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7" opacity=".55"/><circle cx="12" cy="12" r="10" opacity=".25"/></svg></button>
             </div>
             <input id="hb-setting-post-slider-transition" type="hidden" value="slide-left">
           </div>
         </div>
         <h4 class="hb-style-section-title hb-accordion-title" data-accordion-target="#hb-post-layout-settings" data-default-closed="true">Settings</h4>
         <div id="hb-post-layout-settings">
         <label><span data-hb-posts-label="Featured Image" data-hb-products-label="Product Image">Featured Image</span>
           <select id="hb-setting-post-show-image">
             <option value="1">Show</option>
             <option value="0">Hide</option>
           </select>
         </label>
         <label><span data-hb-posts-label="Post Title" data-hb-products-label="Product Title">Post Title</span>
           <select id="hb-setting-post-show-title"><option value="1">Show</option><option value="0">Hide</option></select>
         </label>
         <label><span data-hb-posts-label="Author Name" data-hb-products-label="Price">Author Name</span>
           <select id="hb-setting-post-show-author"><option value="1">Show</option><option value="0">Hide</option></select>
         </label>
         <label><span data-hb-posts-label="Publication Date" data-hb-products-label="Rating">Publication Date</span>
           <select id="hb-setting-post-show-date"><option value="1">Show</option><option value="0">Hide</option></select>
         </label>
         <label><span data-hb-posts-label="Excerpt" data-hb-products-label="Short Description">Excerpt</span>
           <select id="hb-setting-post-show-excerpt"><option value="1">Show</option><option value="0">Hide</option></select>
         </label>
         <label><span data-hb-posts-label="Read More Link" data-hb-products-label="Purchase Button">Read More Link</span>
           <select id="hb-setting-post-show-read-more"><option value="1">Show</option><option value="0">Hide</option></select>
         </label>
         <label><span data-hb-posts-label="Featured Image" data-hb-products-label="Product Image">Featured Image</span> Size
           <select id="hb-setting-post-image-size">
             <option value="thumbnail">Thumbnail</option>
             <option value="medium">Medium</option>
             <option value="medium_large" selected>Medium Large</option>
             <option value="large">Large</option>
             <option value="full">Full</option>
           </select>
         </label>
         <label>Image Alignment
           <select id="hb-setting-post-image-align">
             <option value="left">Left</option>
             <option value="center" selected>Center</option>
             <option value="right">Right</option>
           </select>
         </label>
         </div>
         <p class="hb-setting-help">Pagination appears automatically when more items are available.</p>
       </div>
        <div class="hb-loop-settings" style="display:none">
          <label>Posts per page <select id="hb-setting-loop-per-page" data-hb-loop-setting="per-page"><option value="0">WordPress default</option><?php for($count=1; $count<=50; $count++): ?><option value="<?php echo $count; ?>"><?php echo $count; ?></option><?php endfor; ?></select></label>
          <label>Pagination <select id="hb-setting-loop-pagination"><option value="1">Numbers and Previous / Next</option><option value="0">None</option></select></label>
          <label>Read more link <select id="hb-setting-loop-read-more"><option value="1">Show</option><option value="0">Hide</option></select></label>
          <p class="hb-setting-help">The visited post category controls the results. Choose a post count above, or use WordPress Settings ? Reading. Pagination appears when more pages are available.</p>
        </div>
        <p class="hb-setting-help hb-carousel-slide-host-help" style="display:none">Drop widgets into this slide. To create a multi-column slide, add a Columns widget inside it.</p>
        <div class="hb-columns-only hb-column-count-only">
         <input id="hb-setting-total-columns" type="hidden" value="1">
         <div id="hb-column-count-label">Number of Columns (Max 12)</div>
         <div class="hb-choice-group hb-column-count-choices" data-setting="hb-setting-columns" role="group" aria-labelledby="hb-column-count-label">
           <?php for($i = 1; $i <= 12; $i++): ?>
             <button type="button" data-value="<?php echo esc_attr($i); ?>" title="<?php echo esc_attr($i === 1 ? '1 column' : $i.' columns'); ?>" aria-label="<?php echo esc_attr($i === 1 ? '1 column' : $i.' columns'); ?>" aria-pressed="false">
               <span class="hb-column-count-preview" aria-hidden="true">
                 <?php for($column_icon = 0; $column_icon < $i; $column_icon++): ?><span></span><?php endfor; ?>
               </span>
             </button>
           <?php endfor; ?>
         </div>
         <input id="hb-setting-columns" type="hidden" value="1">
         <p class="hb-setting-help hb-carousel-column-count-help" style="display:none">Columns inside the current slide. Reducing the count moves widgets into the remaining columns.</p>
        </div>
        <div class="hb-inner-column-width-control" style="display:none">
          <label>Column Width (%)
            <input id="hb-setting-inner-column-width" type="number" min="5" max="95" step="0.1" placeholder="Auto">
          </label>
          <p class="hb-setting-help">Other columns share the remaining space. Clear to restore equal widths. Applies to horizontal layouts.</p>
        </div>
        <div class="hb-columns-only hb-flex-layout-controls">
          <div class="hb-flex-control-stack hb-flex-direction-control">
            <span>Direction</span>
            <div class="hb-choice-group" data-setting="hb-setting-flex-direction">
              <button type="button" data-value="row" title="Row" aria-label="Row"><?php echo hibuilder_icon('arrow-right'); ?></button>
              <button type="button" data-value="column" title="Column" aria-label="Column"><?php echo hibuilder_icon('arrow-down'); ?></button>
              <button type="button" data-value="row-reverse" title="Row reverse" aria-label="Row reverse"><?php echo hibuilder_icon('arrow-left'); ?></button>
              <button type="button" data-value="column-reverse" title="Column reverse" aria-label="Column reverse"><?php echo hibuilder_icon('arrow-up'); ?></button>
            </div>
            <input id="hb-setting-flex-direction" type="hidden" value="row">
          </div>
          <div class="hb-flex-control-stack hb-justify-content-control">
            <span class="hb-justify-content-label">Column Distribution</span>
            <div class="hb-choice-group hb-choice-group-six" data-setting="hb-setting-justify-content">
              <button type="button" data-value="flex-start" title="Start">▮╶</button>
              <button type="button" data-value="center" title="Center">╶▮╴</button>
              <button type="button" data-value="flex-end" title="End">╴▮</button>
              <button type="button" data-value="space-between" title="Space between" aria-label="Space between"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
              <button type="button" data-value="space-around" title="Space around" aria-label="Space around"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
              <button type="button" data-value="space-evenly" title="Space evenly">▮·▮</button>
            </div>
            <input id="hb-setting-justify-content" type="hidden" value="flex-start">
          </div>
          <div class="hb-flex-control-stack hb-align-items-control">
            <span class="hb-align-items-label">Vertical Column Alignment</span>
            <div class="hb-choice-group" data-setting="hb-setting-align-items">
              <button type="button" data-value="flex-start" title="Start">⌈</button>
              <button type="button" data-value="center" title="Center">╪</button>
              <button type="button" data-value="flex-end" title="End">⌊</button>
              <button type="button" data-value="stretch" title="Stretch"><?php echo hibuilder_icon('arrow-up-down'); ?></button>
            </div>
            <input id="hb-setting-align-items" type="hidden" value="flex-start">
          </div>
          <label class="hb-social-switch-row hb-equal-height-control"><span>Equal Height</span><span class="hb-switch"><input id="hb-setting-equal-height" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
          <div class="hb-flex-gap-control">
            <div class="hb-flex-gap-heading"><span>Gaps</span><span>px</span></div>
            <div class="hb-flex-gap-inputs">
              <label><input id="hb-setting-column-gap" type="number" min="0" step="1" value="15"><small class="hb-column-gap-label">Column</small></label>
              <label><input id="hb-setting-row-gap" type="number" min="0" step="1" value="15"><small class="hb-row-gap-label">Row</small></label>
              <button id="hb-setting-gap-link" type="button" class="is-active" aria-pressed="true" title="Sync gaps" aria-label="Sync column and row gaps"><svg class="hb-control-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg><span>Sync</span></button>
            </div>
          </div>
        </div>
        <div class="hb-carousel-only">
          <div class="hb-carousel-items-heading"><strong>Carousel Items</strong><span>Drag to reorder</span></div>
          <div id="hb-carousel-items" class="hb-carousel-items" aria-label="Carousel slides"></div>
          <button id="hb-carousel-add-slide" class="hb-form-add-field" type="button">+ Add Slide</button>
          <div class="hb-carousel-layout-controls">
            <label>Slides Per View
              <select id="hb-setting-carousel-show"><?php for($i=1;$i<=6;$i++): ?><option value="<?php echo esc_attr($i); ?>" <?php selected($i,1); ?>><?php echo esc_html($i); ?></option><?php endfor; ?></select>
            </label>
            <label>Slides to Scroll
              <select id="hb-setting-carousel-scroll">
                <option value="">Default</option>
                <?php for($i = 1; $i <= 6; $i++): ?>
                  <option value="<?php echo esc_attr($i); ?>"><?php echo esc_html($i); ?></option>
                <?php endfor; ?>
              </select>
            </label>
            <p class="hb-setting-help">Set how many slides are scrolled per swipe.</p>
            <label>Image Stretch
              <select id="hb-setting-carousel-stretch">
                <option value="no">No</option>
                <option value="yes">Yes</option>
              </select>
            </label>
            <label>Navigation
              <select id="hb-setting-carousel-navigation">
                <option value="arrows-dots">Arrows and Dots</option>
                <option value="arrows">Arrows</option>
                <option value="dots">Dots</option>
                <option value="none">None</option>
              </select>
            </label>
            <label class="hb-social-switch-row" for="hb-setting-carousel-arrows-outside"><span>Arrows outside</span><span class="hb-switch"><input id="hb-setting-carousel-arrows-outside" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
            <div class="hb-carousel-transition-control">
              <span>Transition</span>
              <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-carousel-transition">
                <button type="button" data-value="slide-left" title="Slide left" aria-label="Slide carousel left"><?php echo hibuilder_icon('arrow-left'); ?></button>
                <button type="button" data-value="slide-right" title="Slide right" aria-label="Slide carousel right"><?php echo hibuilder_icon('arrow-right'); ?></button>
                <button type="button" data-value="fade" title="Fade in and out" aria-label="Fade carousel in and out"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7" opacity=".55"/><circle cx="12" cy="12" r="10" opacity=".25"/></svg></button>
              </div>
              <input id="hb-setting-carousel-transition" type="hidden" value="slide-left">
            </div>
            <label class="hb-social-switch-row hb-carousel-playback-control" for="hb-setting-carousel-playback"><span>Playback</span><span class="hb-switch"><input id="hb-setting-carousel-playback" type="checkbox" value="automatic" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
            <label>Automatic Slide Interval
              <input id="hb-setting-carousel-delay" type="number" min="0.5" step="0.5" value="4">
            </label>
            <label>Interval Unit
              <select id="hb-setting-carousel-delay-unit">
                <option value="seconds">Seconds</option>
                <option value="minutes">Minutes</option>
              </select>
            </label>
          </div>
          <p class="hb-setting-help">Drag any widget into each carousel slide.</p>
        </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-form-only hb-form-settings-title" data-accordion-target="#hb-form-delivery-settings" data-default-closed="true">Settings</h4>
       <div id="hb-form-delivery-settings" class="hb-form-only hb-form-delivery-settings">
         <label>Recipient Email <input id="hb-setting-form-recipient" type="email" value="<?php echo esc_attr(get_option('admin_email')); ?>" placeholder="name@example.com"></label>
         <label>From Name <input id="hb-setting-form-from-name" type="text" value="<?php echo esc_attr(get_bloginfo('name')); ?>" placeholder="Website name"></label>
         <label>From Email <input id="hb-setting-form-from-email" type="email" value="<?php $hb_form_host = preg_replace('/^www\./i', '', (string) wp_parse_url(home_url('/'), PHP_URL_HOST)); echo esc_attr(is_email('no-reply@'.$hb_form_host) ? 'no-reply@'.$hb_form_host : ''); ?>" placeholder="no-reply@yourdomain.com"></label>
         <p class="hb-setting-help">Use an address on this website's domain. Visitor email addresses are automatically used for Reply-To.</p>
         <label>Email Subject <input id="hb-setting-form-subject" type="text" value="New Form Submission" placeholder="New Form Submission"></label>
         <div class="hb-form-email-colors">
           <label><span>Header Background</span><input id="hb-setting-form-email-header-background" type="color" value="#17345b"></label>
           <label><span>Header Text</span><input id="hb-setting-form-email-header-color" type="color" value="#ffffff"></label>
           <label><span>Reply Button Background</span><input id="hb-setting-form-email-button-background" type="color" value="#17345b"></label>
           <label><span>Reply Button Text</span><input id="hb-setting-form-email-button-color" type="color" value="#ffffff"></label>
         </div>
         <label>Button Text <input id="hb-setting-form-submit-text" type="text" value="Send Message"></label>
         <label class="hb-social-switch-row hb-form-redirect-switch" for="hb-setting-form-redirect"><span>Redirect After Submit</span><span class="hb-switch"><input id="hb-setting-form-redirect" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <div id="hb-form-redirect-control" class="hb-menu-url-control" hidden>
           <label for="hb-setting-form-redirect-url">Redirect URL</label>
           <div class="hb-menu-url-input-row">
             <input id="hb-setting-form-redirect-url" type="url" placeholder="https:// or /page/">
             <button id="hb-form-page-picker-toggle" type="button" title="Choose a WordPress page" aria-label="Choose a WordPress page" aria-expanded="false"><?php echo hibuilder_icon('database-search'); ?></button>
           </div>
           <div id="hb-form-page-picker" hidden>
             <label class="screen-reader-text" for="hb-form-page-search">Search pages</label>
             <input id="hb-form-page-search" type="search" placeholder="Search pages..." autocomplete="off">
             <div id="hb-form-page-results" role="listbox" aria-label="Published pages"></div>
           </div>
         </div>
         <label id="hb-form-success-control">Success Message <textarea id="hb-setting-form-success" rows="3" placeholder="Thanks! Your message has been sent.">Thanks! Your message has been sent.</textarea></label>
       </div>
        <label class="hb-layout-width-control">Width
         <select id="hb-setting-width">
           <option value="boxed">Boxed</option>
           <option value="full">Full Width</option>
           <option value="custom">Custom</option>
         </select>
       </label>
        <div class="hb-column-custom-width-control" hidden>
          <div class="hb-column-custom-width-heading"><span>Width</span></div>
          <div class="hb-column-custom-width-inputs">
            <input id="hb-setting-column-custom-width-range" type="range" min="0" max="100" step="1" value="100" aria-label="Custom column width">
            <input id="hb-setting-column-custom-width" type="number" min="0" max="100" step="1" value="100" aria-label="Custom column width value">
            <select id="hb-setting-column-custom-width-unit" aria-label="Custom column width unit"><option value="%">%</option><option value="px">px</option></select>
          </div>
        </div>
     </div>
     <div class="hb-tab-panel" data-panel="style">
       <h4 class="hb-style-section-title hb-accordion-title">Animation</h4>
       <div class="hb-animation-controls">
         <label>Animation
           <select id="hb-setting-animation">
             <option value="none">None</option>
             <optgroup label="Fading">
               <option value="fade-in">Fade In</option><option value="fade-in-up">Fade In Up</option><option value="fade-in-down">Fade In Down</option><option value="fade-in-left">Fade In Left</option><option value="fade-in-right">Fade In Right</option>
             </optgroup>
             <optgroup label="Zooming">
               <option value="zoom-in">Zoom In</option><option value="zoom-in-up">Zoom In Up</option><option value="zoom-in-down">Zoom In Down</option>
             </optgroup>
             <optgroup label="Bouncing">
               <option value="bounce-in">Bounce In</option><option value="bounce-in-up">Bounce In Up</option><option value="bounce-in-down">Bounce In Down</option><option value="bounce-in-left">Bounce In Left</option><option value="bounce-in-right">Bounce In Right</option>
             </optgroup>
             <optgroup label="Sliding">
               <option value="slide-in-up">Slide In Up</option><option value="slide-in-down">Slide In Down</option><option value="slide-in-left">Slide In Left</option><option value="slide-in-right">Slide In Right</option>
             </optgroup>
           </select>
         </label>
         <label>Delay (ms) <input id="hb-setting-animation-delay" type="number" min="0" max="10000" step="50" value="0"></label>
         <div class="hb-animation-duration-control">
           <span>Duration</span>
           <div class="hb-choice-group hb-choice-group-three hb-animation-duration-choices" data-setting="hb-setting-animation-duration">
             <button type="button" data-value="slow" title="Slow" aria-label="Slow duration"><span class="hb-duration-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/></svg></span><small>Slow</small></button>
             <button type="button" data-value="normal" title="Normal" aria-label="Normal duration"><span class="hb-duration-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m9 7 8 5-8 5z"/></svg></span><small>Normal</small></button>
             <button type="button" data-value="fast" title="Fast" aria-label="Fast duration"><span class="hb-duration-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m13 3-7 11h6l-1 7 7-11h-6z"/></svg></span><small>Fast</small></button>
           </div>
           <input id="hb-setting-animation-duration" type="hidden" value="">
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-loop-settings" style="display:none">Pagination</h4>
       <div class="hb-loop-settings hb-loop-style-grid" style="display:none">
         <label>Alignment <select data-hb-loop-setting="page-align"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
         <?php foreach(['color'=>'Text Color','background'=>'Background','active-color'=>'Active Text Color','active-background'=>'Active Background'] as $key=>$label): ?>
         <label><?php echo esc_html($label); ?> <input type="color" data-hb-loop-setting="page-<?php echo esc_attr($key); ?>"></label>
         <?php endforeach; ?>
         <?php foreach(['size'=>'Font Size','padding'=>'Padding','radius'=>'Corner Radius','gap'=>'Gap'] as $key=>$label): ?>
         <label><?php echo esc_html($label); ?> (px) <input type="number" min="<?php echo $key === 'size' ? 8 : 0; ?>" max="60" data-hb-loop-setting="page-<?php echo esc_attr($key); ?>"></label>
         <?php endforeach; ?>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-loop-settings" style="display:none">Read More</h4>
       <div class="hb-loop-settings hb-loop-style-grid" style="display:none">
         <label>Alignment (This Device) <select data-hb-loop-setting="link-align"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
         <?php foreach(['color'=>'Text Color','background'=>'Background','hover-color'=>'Hover Text','hover-background'=>'Hover Background'] as $key=>$label): ?>
         <label><?php echo esc_html($label); ?> <input type="color" data-hb-loop-setting="link-<?php echo esc_attr($key); ?>"></label>
         <?php endforeach; ?>
         <?php foreach(['size'=>'Font Size','padding'=>'Padding','radius'=>'Corner Radius'] as $key=>$label): ?>
         <label><?php echo esc_html($label); ?> (px) <input type="number" min="<?php echo $key === 'size' ? 8 : 0; ?>" max="60" data-hb-loop-setting="link-<?php echo esc_attr($key); ?>"></label>
         <?php endforeach; ?>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-banner-only">Banner Appearance</h4>
       <div class="hb-banner-only hb-banner-style-controls">
         <label>Background Color <input id="hb-setting-banner-background" type="color" value="#17345b"></label>
         <label>Overlay Color <input id="hb-setting-banner-overlay" type="color" value="#0f172a"></label>
         <label><span>Overlay<br>Opacity</span><input id="hb-setting-banner-overlay-opacity" type="number" min="0" max="1" step="0.05" value="0.55"></label>
         <label>Content Padding <input id="hb-setting-banner-content-padding" type="text" value="48px" placeholder="48px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-banner-only">Content Appearance</h4>
       <div class="hb-banner-only hb-banner-content-style-controls">
         <label>Heading Font Family <select id="hb-setting-banner-title-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Heading Color <input id="hb-setting-banner-title-color" type="color" value="#ffffff"></label>
         <label>Heading Size <input id="hb-setting-banner-title-size" type="text" value="56px" placeholder="56px"></label>
         <label>Heading Weight <select id="hb-setting-banner-title-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700" selected>700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Heading Letter Spacing <input id="hb-setting-banner-title-letter-spacing" type="text" value="0px" placeholder="0px"></label>
         <label><span>Heading<br>Text<br>Transform</span><select id="hb-setting-banner-title-text-transform"><option value="none" selected>None</option><option value="uppercase">Uppercase</option><option value="lowercase">Lowercase</option><option value="capitalize">Capitalize</option></select></label>
         <label>Content Font Family <select id="hb-setting-banner-text-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Text Color <input id="hb-setting-banner-text-color" type="color" value="#e8eef6"></label>
         <label>Text Size <input id="hb-setting-banner-text-size" type="text" value="18px" placeholder="18px"></label>
         <label>Content Font Weight <select id="hb-setting-banner-text-weight"><option value="300">300 Light</option><option value="400" selected>400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Content Letter Spacing <input id="hb-setting-banner-text-letter-spacing" type="text" value="0px" placeholder="0px"></label>
         <label><span>Content<br>Gap<br>&nbsp;</span><input id="hb-setting-banner-gap" type="text" value="18px" placeholder="18px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-banner-only">Button</h4>
       <div class="hb-banner-only hb-banner-button-style-controls">
         <label>Font Family <select id="hb-setting-banner-button-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-banner-button-font-size" type="text" value="16px" placeholder="16px"></label>
         <label>Font Weight <select id="hb-setting-banner-button-font-weight"><option value="300">300 Light</option><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700" selected>700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Text Transform <select id="hb-setting-banner-button-text-transform"><option value="none" selected>None</option><option value="uppercase">Uppercase</option><option value="lowercase">Lowercase</option><option value="capitalize">Capitalize</option></select></label>
         <label>Text Color <input id="hb-setting-banner-button-color" type="color" value="#17345b"></label>
         <label>Background <input id="hb-setting-banner-button-background" type="color" value="#ffffff"></label>
         <label>Button Radius <input id="hb-setting-banner-button-radius" type="text" value="8px" placeholder="8px"></label>
         <label>Button Padding <input id="hb-setting-banner-button-padding" type="text" value="12px 22px" placeholder="12px 22px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-image-hover-only">Hover Text Typography</h4>
       <div class="hb-image-hover-only hb-image-hover-style-controls">
         <label>Text Color <input id="hb-setting-image-hover-color" type="color" value="#ffffff"></label>
         <label>Overlay Color <input id="hb-setting-image-hover-background" type="color" value="#17345b"></label>
         <label>Overlay Opacity <input id="hb-setting-image-hover-background-opacity" type="number" min="0" max="1" step="0.05" value="0.82"></label>
         <div class="hb-alignment-control">
           <div>Alignment</div>
           <div class="hb-choice-group hb-image-hover-alignment-choices" data-setting="hb-setting-image-hover-align">
             <button type="button" data-value="left" title="Align left" aria-label="Align hover text left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="center" title="Align center" aria-label="Align hover text center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="right" title="Align right" aria-label="Align hover text right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="justify" title="Justify" aria-label="Justify hover text"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg></button>
           </div>
           <input id="hb-setting-image-hover-align" type="hidden" value="center">
         </div>
         <label>Font Family <select id="hb-setting-image-hover-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-image-hover-font-size" type="text" value="18px" placeholder="18px"></label>
         <label>Font Style <select id="hb-setting-image-hover-font-style"><option value="">Default</option><option value="normal">Normal</option><option value="italic">Italic</option></select></label>
         <label>Font Weight
           <select id="hb-setting-image-hover-font-weight">
             <option value="100">100 Thin</option>
             <option value="200">200 Extra Light</option>
             <option value="300">300 Light</option>
             <option value="400">400 Normal</option>
             <option value="500">500 Medium</option>
             <option value="600">600 Semi Bold</option>
             <option value="700">700 Bold</option>
             <option value="800">800 Extra Bold</option>
             <option value="900">900 Black</option>
             <option value="normal">Normal</option>
             <option value="bold">Bold</option>
           </select>
         </label>
         <label>Letter Spacing <input id="hb-setting-image-hover-letter-spacing" type="text" value="0px" placeholder="0px"></label>
         <label><span>Text<br>Transform</span><select id="hb-setting-image-hover-text-transform"><option value="none">None</option><option value="uppercase">Uppercase</option><option value="lowercase">Lowercase</option><option value="capitalize">Capitalize</option></select></label>
         <label>Padding <input id="hb-setting-image-hover-padding" type="text" value="24px" placeholder="24px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-slider-only">Slider Navigation</h4>
       <div class="hb-slider-only hb-slider-navigation-style-controls">
         <label class="hb-slider-nav-control"><span class="hb-slider-nav-label">Arrow<br>Color</span><input id="hb-setting-slider-arrow-color" type="color" value="#ffffff"></label>
         <label class="hb-slider-nav-control"><span class="hb-slider-nav-label">Arrow<br>Background</span>
           <select id="hb-setting-slider-arrow-background-mode">
             <option value="color">Color</option>
             <option value="transparent">Transparent</option>
           </select>
         </label>
         <label class="hb-slider-nav-control"><span class="hb-slider-nav-label">Arrow<br>Background</span><input id="hb-setting-slider-arrow-background" type="color" value="#000000"></label>
         <label class="hb-slider-nav-control"><span>Arrow Icon<br>Size</span><input id="hb-setting-slider-arrow-size" type="text" placeholder="18px"></label>
         <label class="hb-slider-nav-control"><span>Arrow Border<br>Radius</span><input id="hb-setting-slider-arrow-radius" type="text" placeholder="50%"></label>
         <label class="hb-slider-nav-control"><span class="hb-slider-nav-label">Arrow Icon<br>Style</span>
           <select id="hb-setting-slider-arrow-icon-style">
             <option value="sharp">Sharp</option>
             <option value="rounded">Rounded</option>
             <option value="custom">Custom Image</option>
           </select>
         </label>
         <div id="hb-slider-custom-arrow-controls" style="display:none">
           <label>Custom Arrow Icon URL <input id="hb-setting-slider-arrow-icon-url" type="url" placeholder="Choose or paste an SVG, PNG, or JPG URL"></label>
           <button id="hb-setting-slider-arrow-icon-choose" class="hb-style-icon-button hb-image-choose-button" type="button" title="Choose arrow icon" aria-label="Choose arrow icon"><?php echo hibuilder_icon('image-plus'); ?></button>
           <button id="hb-setting-slider-arrow-icon-clear" class="hb-style-icon-button" type="button" title="Remove arrow icon" aria-label="Remove arrow icon"><?php echo hibuilder_icon('trash'); ?></button>
         </div>
         <label>Dot Color <input id="hb-setting-slider-dot-color" type="color" value="#8f8f8f"></label>
         <label>Active Dot Color <input id="hb-setting-slider-dot-active-color" type="color" value="#ffffff"></label>
          <label>Dot Size <input id="hb-setting-slider-dot-size" type="text" placeholder="9px"></label>
        </div>
        <h4 class="hb-style-section-title hb-accordion-title hb-carousel-only">Carousel Navigation</h4>
        <div class="hb-carousel-only hb-carousel-navigation-style-controls">
          <label class="hb-carousel-nav-control"><span class="hb-carousel-nav-label">Arrow<br>Color</span><input id="hb-setting-carousel-arrow-color" type="color" value="#ffffff"></label>
          <label class="hb-carousel-nav-control"><span class="hb-carousel-nav-label">Arrow<br>Background</span>
            <select id="hb-setting-carousel-arrow-background-mode">
              <option value="color">Color</option>
              <option value="transparent">Transparent</option>
            </select>
          </label>
          <label class="hb-carousel-nav-control"><span class="hb-carousel-nav-label">Arrow<br>Background</span><input id="hb-setting-carousel-arrow-background" type="color" value="#17345b"></label>
          <label class="hb-carousel-nav-control"><span>Arrow Border<br>Radius</span><input id="hb-setting-carousel-arrow-radius" type="text" value="50%" placeholder="50%"></label>
          <label class="hb-carousel-nav-control"><span>Arrow<br>Size</span><input id="hb-setting-carousel-arrow-size" type="text" value="34px" placeholder="34px"></label>
          <label class="hb-carousel-nav-control"><span class="hb-carousel-nav-label">Dot<br>Color</span><input id="hb-setting-carousel-dot-color" type="color" value="#a9b5c4"></label>
          <label class="hb-carousel-nav-control"><span class="hb-carousel-nav-label">Active Dot<br>Color</span><input id="hb-setting-carousel-dot-active-color" type="color" value="#17345b"></label>
          <label class="hb-carousel-nav-control"><span>Dot<br>Size</span><input id="hb-setting-carousel-dot-size" type="text" value="9px" placeholder="9px"></label>
        </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-form-only" data-accordion-target="#hb-form-style-controls">Form Appearance</h4>
       <h4 class="hb-style-section-title hb-accordion-title hb-map-only">Map Appearance</h4>
       <div class="hb-map-only hb-map-style-controls">
         <label>Height <input id="hb-setting-map-height" type="text" value="360px" placeholder="360px"></label>
         <label>Blur <input id="hb-setting-map-blur" type="range" min="0" max="10" step="0.5" value="0"><output id="hb-setting-map-blur-value">0px</output></label>
         <label>Brightness <input id="hb-setting-map-brightness" type="range" min="0" max="200" value="100"><output id="hb-setting-map-brightness-value">100%</output></label>
         <label>Contrast <input id="hb-setting-map-contrast" type="range" min="0" max="200" value="100"><output id="hb-setting-map-contrast-value">100%</output></label>
         <label>Saturation <input id="hb-setting-map-saturation" type="range" min="0" max="200" value="100"><output id="hb-setting-map-saturation-value">100%</output></label>
         <label>Hue <input id="hb-setting-map-hue" type="range" min="0" max="360" value="0"><output id="hb-setting-map-hue-value">0deg</output></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-video-only">Image Overlay</h4>
       <div class="hb-video-only hb-video-style-controls">
         <label class="hb-social-switch-row" for="hb-setting-video-overlay"><span>Image Overlay</span><span class="hb-switch"><input id="hb-setting-video-overlay" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <label>Overlay Image URL <input id="hb-setting-video-overlay-image" type="url" placeholder="Choose or paste an image URL"></label>
         <button id="hb-setting-video-overlay-choose" class="hb-image-choose-button" type="button" title="Choose overlay image" aria-label="Choose overlay image"><?php echo hibuilder_icon('image-plus'); ?></button>
         <label class="hb-social-switch-row" for="hb-setting-video-play-icon"><span>Play Icon</span><span class="hb-switch"><input id="hb-setting-video-play-icon" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <div class="hb-video-play-style-controls">
           <label>Play Button Style <select id="hb-setting-video-play-icon-style"><option value="default">Default</option><option value="custom">Custom Image</option></select></label>
           <div class="hb-video-custom-play-controls">
             <label>Custom Play Image URL <input id="hb-setting-video-play-icon-image" type="url" placeholder="Choose or paste an image URL"></label>
             <button id="hb-setting-video-play-icon-choose" class="hb-image-choose-button" type="button" title="Choose custom play image" aria-label="Choose custom play image"><?php echo hibuilder_icon('image-plus'); ?></button>
           </div>
           <label>Button Size <input id="hb-setting-video-play-icon-size" type="text" value="68px" placeholder="68px"></label>
           <label>Icon Color <input id="hb-setting-video-play-icon-color" type="color" value="#ffffff"></label>
           <div class="hb-video-play-background-control">
             <label>Background Color <input id="hb-setting-video-play-icon-background" type="color" value="#17345b"></label>
             <input id="hb-setting-video-play-icon-background-transparent" type="hidden" value="0">
             <button id="hb-setting-video-play-icon-background-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove play button background" aria-label="Remove play button background"><?php echo hibuilder_icon('eraser'); ?></button>
           </div>
           <label>Stroke Width <input id="hb-setting-video-play-icon-stroke-width" type="text" value="0px" placeholder="2px"></label>
           <label>Stroke Color <input id="hb-setting-video-play-icon-stroke-color" type="color" value="#ffffff"></label>
           <label>Border Radius <input id="hb-setting-video-play-icon-radius" type="text" value="50%" placeholder="50%"></label>
         </div>
         <label class="hb-social-switch-row" for="hb-setting-video-lightbox"><span>Lightbox</span><span class="hb-switch"><input id="hb-setting-video-lightbox" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <div class="hb-video-lightbox-style-controls">
           <label>Lightbox Overlay Color <input id="hb-setting-video-lightbox-overlay-color" type="color" value="#08121f"></label>
           <label>Lightbox Overlay Opacity <input id="hb-setting-video-lightbox-overlay-opacity" type="number" min="0" max="1" step="0.05" value="0.88"></label>
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-accordions-only">Accordion Appearance</h4>
       <div class="hb-accordions-only hb-accordion-style-controls">
         <label><span>Heading<br>Color</span><input id="hb-setting-accordion-heading-color" type="color" value="#ffffff"></label>
         <div class="hb-style-action-row"><label><span>Heading<br>Background</span><input id="hb-setting-accordion-heading-background" type="color" value="#17345b"></label><input id="hb-setting-accordion-heading-background-transparent" type="hidden" value="0"><button class="hb-style-icon-button hb-eraser-button hb-accordion-background-clear" data-background="heading" type="button" title="Remove heading background" aria-label="Remove heading background"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <div class="hb-style-action-row"><label><span>Active<br>Background</span><input id="hb-setting-accordion-active-background" type="color" value="#274f80"></label><input id="hb-setting-accordion-active-background-transparent" type="hidden" value="0"><button class="hb-style-icon-button hb-eraser-button hb-accordion-background-clear" data-background="active" type="button" title="Remove active background" aria-label="Remove active background"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <label><span>Heading Border<br>Style</span><select id="hb-setting-accordion-heading-border-style"><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option></select></label>
         <label><span>Heading Border<br>Width</span><input id="hb-setting-accordion-heading-border-width" type="text" value="1px" placeholder="1px"></label>
         <div class="hb-style-action-row"><label><span>Heading Border<br>Color</span><input id="hb-setting-accordion-heading-border-color" type="color" value="#d4dde7"></label><input id="hb-setting-accordion-heading-border-transparent" type="hidden" value="0"><button id="hb-setting-accordion-heading-border-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove heading border color" aria-label="Remove heading border color"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <div class="hb-style-action-row"><label><span>Open Panel<br>Background</span><input id="hb-setting-accordion-content-background" type="color" value="#f7f9fb"></label><input id="hb-setting-accordion-content-background-transparent" type="hidden" value="0"><button class="hb-style-icon-button hb-eraser-button hb-accordion-background-clear" data-background="content" type="button" title="Remove open panel background" aria-label="Remove open panel background"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <div class="hb-style-action-row"><label><span>Content Border<br>Color</span><input id="hb-setting-accordion-border-color" type="color" value="#d4dde7"></label><input id="hb-setting-accordion-border-transparent" type="hidden" value="0"><button id="hb-setting-accordion-border-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove content border color" aria-label="Remove content border color"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <label><span>Content Border<br>Width</span><input id="hb-setting-accordion-border-width" type="text" value="0px" placeholder="0px"></label>
         <div class="hb-box-control hb-radius-control hb-accordion-radius-control" data-box-control="accordion-radius">
           <div class="hb-box-control-title">Border Radius</div>
           <div class="hb-box-control-inputs">
             <label><input class="hb-box-side" data-side="top" type="text" placeholder="0px"><small>Top Left</small></label>
             <label><input class="hb-box-side" data-side="right" type="text" placeholder="0px"><small>Top Right</small></label>
             <label><input class="hb-box-side" data-side="bottom" type="text" placeholder="0px"><small>Bottom Right</small></label>
             <label><input class="hb-box-side" data-side="left" type="text" placeholder="0px"><small>Bottom Left</small></label>
             <button class="hb-box-link is-active" type="button" aria-label="Sync accordion border radius values" aria-pressed="true" title="Sync corner values"><svg class="hb-control-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg><span>Sync</span></button>
           </div>
           <input id="hb-setting-accordion-radius" type="hidden" value="0px 0px 0px 0px">
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-accordions-only">Heading Text</h4>
       <div class="hb-accordions-only hb-accordion-heading-text-style-controls">
         <label>Color <input id="hb-setting-accordion-heading-text-color" type="color" value="#17345b"></label>
         <label>Font Family <select id="hb-setting-accordion-heading-text-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-accordion-heading-text-font-size" type="text" value="22px" placeholder="22px"></label>
         <label><span class="hb-accordion-heading-control-label">Font Style</span><select id="hb-setting-accordion-heading-text-font-style"><option value="normal">Normal</option><option value="italic">Italic</option></select></label>
         <label>Line Height <input id="hb-setting-accordion-heading-text-line-height" type="text" value="1.4" placeholder="1.4"></label>
         <label>Letter Spacing <input id="hb-setting-accordion-heading-text-letter-spacing" type="text" value="0px" placeholder="0px"></label>
         <label>Font Weight <select id="hb-setting-accordion-heading-text-font-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700" selected>700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Text Transform <select id="hb-setting-accordion-heading-text-text-transform"><option value="none">None</option><option value="uppercase">Uppercase</option><option value="lowercase">Lowercase</option><option value="capitalize">Capitalize</option></select></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-social-only">Social Appearance</h4>
       <div class="hb-social-only hb-social-style-controls">
         <label><span>Icon<br>Color</span><input id="hb-setting-social-icon-color" type="color" value="#ffffff"></label>
         <label><span>Icon<br>Background</span><input id="hb-setting-social-background" type="color" value="#17345b"></label>
         <label><span>Icon<br>Size</span><input id="hb-setting-social-size" type="text" value="42px" placeholder="42px"></label>
         <label><span>Icon<br>Stroke</span><select id="hb-setting-social-stroke-width"><option value="1">Thin</option><option value="1.5">Regular</option><option value="1.9" selected>Medium</option><option value="2.5">Bold</option></select></label>
         <label><span>Gap<br>&nbsp;</span><input id="hb-setting-social-gap" type="text" value="10px" placeholder="10px"></label>
         <label><span>Border<br>Radius</span><input id="hb-setting-social-radius" type="text" value="50%" placeholder="50%"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-reviews-only">Reviews Appearance</h4>
       <div class="hb-reviews-only hb-review-style-controls">
         <div class="hb-alignment-control hb-reviews-alignment-control">
           <div>Content Alignment</div>
           <div class="hb-choice-group" data-setting="hb-setting-reviews-alignment">
             <button type="button" data-value="left" title="Align review content left" aria-label="Align review content left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="center" title="Align review content center" aria-label="Align review content center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
           </div>
           <input id="hb-setting-reviews-alignment" type="hidden" value="left">
         </div>
         <div class="hb-style-action-row"><label>Card Background <input id="hb-setting-reviews-background" type="color" value="#ffffff"></label><input id="hb-setting-reviews-background-transparent" type="hidden" value="0"><button id="hb-setting-reviews-background-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove card background" aria-label="Remove card background"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <label>Text Color <input id="hb-setting-reviews-text-color" type="color" value="#334155"></label>
         <label>Name Color <input id="hb-setting-reviews-name-color" type="color" value="#17345b"></label>
         <label>Star Color <input id="hb-setting-reviews-star-color" type="color" value="#f4b400"></label>
         <label>Unmarked Star Color <input id="hb-setting-reviews-star-empty" type="color" value="#d8dee6"></label>
         <label>Card Gap <input id="hb-setting-reviews-gap" type="text" value="18px"></label>
         <label>Card Padding <input id="hb-setting-reviews-padding" type="text" value="22px"></label>
         <label>Border Width <input id="hb-setting-reviews-border-width" type="text" value="0px"></label>
         <div class="hb-style-action-row"><label>Border Color <input id="hb-setting-reviews-border-color" type="color" value="#dce3ea"></label><input id="hb-setting-reviews-border-transparent" type="hidden" value="0"><button id="hb-setting-reviews-border-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove review border color" aria-label="Remove review border color"><?php echo hibuilder_icon('eraser'); ?></button></div>
         <label>Reviewer Image Size <input id="hb-setting-reviews-image-size" type="text" value="52px"></label>
         <label>Star Size <input id="hb-setting-reviews-star-size" type="text" value="18px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-reviews-only">Reviews Navigation</h4>
       <div class="hb-reviews-only hb-review-style-controls hb-reviews-navigation-style-controls">
         <label class="hb-reviews-nav-control"><span class="hb-reviews-nav-label">Arrow<br>Color</span><input id="hb-setting-reviews-arrow-color" type="color" value="#ffffff"></label>
         <label class="hb-reviews-nav-control"><span class="hb-reviews-nav-label">Arrow<br>Background</span>
           <select id="hb-setting-reviews-arrow-background-mode"><option value="color">Color</option><option value="transparent">Transparent</option></select>
         </label>
         <label class="hb-reviews-nav-control"><span class="hb-reviews-nav-label">Arrow<br>Background<br>Color</span><input id="hb-setting-reviews-arrow-background" type="color" value="#17345b"></label>
         <label class="hb-reviews-nav-control"><span>Arrow<br>Size<br>&nbsp;</span><input id="hb-setting-reviews-arrow-size" type="text" value="34px" placeholder="34px"></label>
         <label class="hb-reviews-nav-control"><span>Arrow<br>Border<br>Radius</span><input id="hb-setting-reviews-arrow-radius" type="text" value="50%" placeholder="50%"></label>
         <label class="hb-reviews-nav-control"><span class="hb-reviews-nav-label">Dot<br>Color<br>&nbsp;</span><input id="hb-setting-reviews-dot-color" type="color" value="#a9b5c4"></label>
         <label class="hb-reviews-nav-control"><span class="hb-reviews-nav-label">Active Dot<br>Color</span><input id="hb-setting-reviews-dot-active-color" type="color" value="#17345b"></label>
         <label class="hb-reviews-nav-control"><span>Dot<br>Size</span><input id="hb-setting-reviews-dot-size" type="text" value="9px" placeholder="9px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-gallery-only">Gallery Appearance</h4>
       <div class="hb-gallery-only hb-gallery-style-controls hb-gallery-appearance-style-controls">
         <label class="hb-gallery-columns-control">Grid Columns <select id="hb-setting-gallery-columns"><?php for($i=1;$i<=6;$i++): ?><option value="<?php echo $i; ?>"<?php selected($i,3); ?>><?php echo $i; ?></option><?php endfor; ?></select></label>
         <label>Image Gap <input id="hb-setting-gallery-gap" type="text" value="12px" placeholder="12px"></label>
         <label><span>Image<br>Height</span><input id="hb-setting-gallery-height" type="text" value="260px" placeholder="260px"></label>
         <label>Border Radius <input id="hb-setting-gallery-radius" type="text" value="0px" placeholder="8px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-gallery-only hb-gallery-slider-only">Slider Navigation</h4>
       <div class="hb-gallery-only hb-gallery-slider-only hb-gallery-style-controls hb-gallery-navigation-style-controls">
         <label class="hb-gallery-nav-control"><span class="hb-gallery-nav-label">Arrow<br>Color</span><input id="hb-setting-gallery-arrow-color" type="color" value="#ffffff"></label>
         <label class="hb-gallery-nav-control"><span class="hb-gallery-nav-label">Arrow<br>Background</span>
           <select id="hb-setting-gallery-arrow-background-mode">
             <option value="color">Color</option>
             <option value="transparent">Transparent</option>
           </select>
         </label>
         <label class="hb-gallery-nav-control"><span class="hb-gallery-nav-label">Arrow<br>Background</span><input id="hb-setting-gallery-arrow-background" type="color" value="#000000"></label>
         <label class="hb-gallery-nav-control"><span>Arrow Icon<br>Size</span><input id="hb-setting-gallery-arrow-size" type="text" value="22px" placeholder="22px"></label>
         <label class="hb-gallery-nav-control"><span>Arrow Border<br>Radius</span><input id="hb-setting-gallery-arrow-radius" type="text" value="50%" placeholder="50%"></label>
         <label class="hb-gallery-nav-control"><span class="hb-gallery-nav-label">Arrow Icon<br>Style</span>
           <select id="hb-setting-gallery-arrow-icon-style">
             <option value="sharp">Sharp</option>
             <option value="rounded">Rounded</option>
             <option value="custom">Custom Image</option>
           </select>
         </label>
         <div id="hb-gallery-custom-arrow-controls" style="display:none">
           <label>Custom Arrow Icon URL <input id="hb-setting-gallery-arrow-icon-url" type="url" placeholder="Choose or paste an SVG, PNG, or JPG URL"></label>
           <button id="hb-setting-gallery-arrow-icon-choose" class="hb-style-icon-button hb-image-choose-button" type="button" title="Choose arrow icon" aria-label="Choose arrow icon"><?php echo hibuilder_icon('image-plus'); ?></button>
           <button id="hb-setting-gallery-arrow-icon-clear" class="hb-style-icon-button" type="button" title="Remove arrow icon" aria-label="Remove arrow icon"><?php echo hibuilder_icon('trash'); ?></button>
         </div>
         <label>Dot Color <input id="hb-setting-gallery-dot-color" type="color" value="#8f8f8f"></label>
         <label>Active Dot Color <input id="hb-setting-gallery-dot-active-color" type="color" value="#ffffff"></label>
         <label>Dot Size <input id="hb-setting-gallery-dot-size" type="text" value="9px" placeholder="9px"></label>
       </div>
        <h4 class="hb-style-section-title hb-accordion-title hb-gallery-only">Lightbox Appearance</h4>
        <div class="hb-gallery-only hb-gallery-style-controls hb-gallery-lightbox-style-controls">
          <label>Background Color <input id="hb-setting-gallery-lightbox-overlay-color" type="color" value="#08121f"></label>
          <label>Background Opacity <input id="hb-setting-gallery-lightbox-overlay-opacity" type="number" min="0" max="1" step="0.05" value="0.94"></label>
          <label>Close Color <input id="hb-setting-gallery-lightbox-close-color" type="color" value="#ffffff"></label>
          <label>Close Background <input id="hb-setting-gallery-lightbox-close-background" type="color" value="#17345b"></label>
          <label>Close Hover Color <input id="hb-setting-gallery-lightbox-close-hover-color" type="color" value="#ffffff"></label>
          <label>Close Hover Background <input id="hb-setting-gallery-lightbox-close-hover-background" type="color" value="#244d80"></label>
          <label>Close Size <input id="hb-setting-gallery-lightbox-close-size" type="text" value="44px" placeholder="44px"></label>
          <label>Arrow Color <input id="hb-setting-gallery-lightbox-arrow-color" type="color" value="#ffffff"></label>
          <label>Arrow Background <input id="hb-setting-gallery-lightbox-arrow-background" type="color" value="#17345b"></label>
          <label>Arrow Hover Color <input id="hb-setting-gallery-lightbox-arrow-hover-color" type="color" value="#ffffff"></label>
          <label>Arrow Hover Background <input id="hb-setting-gallery-lightbox-arrow-hover-background" type="color" value="#244d80"></label>
          <label><span>Arrow<br>Size</span><input id="hb-setting-gallery-lightbox-arrow-size" type="text" value="48px" placeholder="48px"></label>
          <label class="hb-social-switch-row hb-gallery-lightbox-number-control" for="hb-setting-gallery-lightbox-show-number"><span>Show Image Number</span><span class="hb-switch"><input id="hb-setting-gallery-lightbox-show-number" type="checkbox" value="1" role="switch" checked><span class="hb-switch-track" aria-hidden="true"></span></span></label>
        </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-reviews-only">Reviewer Name Typography</h4>
       <div class="hb-reviews-only hb-review-style-controls">
         <label><span class="hb-review-typography-label">Font Family</span><select id="hb-setting-reviews-name-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-reviews-name-font-size" type="text" value="16px"></label>
         <label><span class="hb-review-typography-label">Font Weight</span><select id="hb-setting-reviews-name-font-weight"><option value="">Default</option><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Line Height <input id="hb-setting-reviews-name-line-height" type="text" value="1.3"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-reviews-only">Review Title Typography</h4>
       <div class="hb-reviews-only hb-review-style-controls">
         <label><span class="hb-review-typography-label">Font Family</span><select id="hb-setting-reviews-title-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-reviews-title-font-size" type="text" value="13px"></label>
         <label><span class="hb-review-typography-label">Font Weight</span><select id="hb-setting-reviews-title-font-weight"><option value="">Default</option><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700">700 Bold</option></select></label>
         <label>Line Height <input id="hb-setting-reviews-title-line-height" type="text" value="1.4"></label>
       </div>
       <div id="hb-form-style-controls" class="hb-form-only hb-form-style-controls">
         <label>Label Color <input id="hb-setting-form-label-color" type="color" value="#17345b"></label>
         <label>Input Text Color <input id="hb-setting-form-text-color" type="color" value="#1d2327"></label>
         <label>Input Background <input id="hb-setting-form-input-background" type="color" value="#ffffff"></label>
         <label>Input Border Color <input id="hb-setting-form-border-color" type="color" value="#c9d2dc"></label>
         <label>Field Gap <input id="hb-setting-form-gap" type="text" value="14px"></label>
         <label>Input Radius <input id="hb-setting-form-radius" type="text" value="8px"></label>
         <h5 class="hb-form-button-section-title">Button Appearance</h5>
         <label class="hb-form-button-control">Text Color <input id="hb-setting-form-button-color" type="color" value="#ffffff"></label>
         <label class="hb-form-button-control">Width <select id="hb-setting-form-button-width"><option value="auto">Auto</option><option value="full">Full Width</option></select></label>
         <label class="hb-form-button-control">Font Family <select id="hb-setting-form-button-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label class="hb-form-button-control">Font Size <input id="hb-setting-form-button-font-size" type="text" value="16px" placeholder="16px"></label>
         <div class="hb-form-button-background-control hb-style-action-row">
           <label>Background <input id="hb-setting-form-button-background" type="color" value="#17345b"></label>
           <input id="hb-setting-form-button-background-transparent" type="hidden" value="0">
           <button id="hb-setting-form-button-background-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove button background" aria-label="Remove button background"><?php echo hibuilder_icon('eraser'); ?></button>
         </div>
         <div class="hb-form-button-hover-row">
           <label class="hb-form-button-control">Background Hover <input id="hb-setting-form-button-hover-background" type="color" value="#244d80"></label>
           <label class="hb-form-button-control">Text Hover <input id="hb-setting-form-button-hover-color" type="color" value="#ffffff"></label>
         </div>
         <label class="hb-form-button-control"><span>Border<br>Radius</span><input id="hb-setting-form-button-radius" type="text" value="8px" placeholder="8px"></label>
         <label class="hb-form-button-control"><span>Padding<br>&nbsp;</span><input id="hb-setting-form-button-padding" type="text" value="10px 18px" placeholder="10px 18px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-list-only">List Appearance</h4>
       <div class="hb-list-only hb-list-style-controls">
         <label>Icon Color <input id="hb-setting-list-icon-color" type="color" value="#17345b"></label>
         <label>Divider Color <input id="hb-setting-list-divider-color" type="color" value="#dfe3e8"></label>
         <label>Gap <input id="hb-setting-list-gap" type="text" value="8px" placeholder="8px"></label>
         <label>Icon Size <input id="hb-setting-list-icon-size" type="text" value="18px" placeholder="18px"></label>
         <label>Item Padding <input id="hb-setting-list-item-padding" type="text" value="10px" placeholder="10px"></label>
         <div class="hb-alignment-control hb-list-icon-alignment-control">
           <div>Icon Alignment</div>
           <div class="hb-choice-group" data-setting="hb-setting-list-icon-align">
             <button type="button" data-value="start" title="Align icon to heading top" aria-label="Align icon to heading top"><?php echo hibuilder_icon('arrow-up'); ?></button>
             <button type="button" data-value="center" title="Align icon center" aria-label="Align icon center"><?php echo hibuilder_icon('arrow-up-down'); ?></button>
             <button type="button" data-value="end" title="Align icon bottom" aria-label="Align icon bottom"><?php echo hibuilder_icon('arrow-down'); ?></button>
           </div>
           <input id="hb-setting-list-icon-align" type="hidden" value="start">
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-icons-only">Icon Appearance</h4>
       <div class="hb-icons-only hb-list-style-controls">
         <label>Icon Color <input id="hb-setting-icons-color" type="color" value="#17345b"></label>
         <label>Icon Size <input id="hb-setting-icons-size" type="text" value="18px" placeholder="18px"></label>
         <label>Item Padding <input id="hb-setting-icons-padding" type="text" value="10px" placeholder="10px"></label>
         <div class="hb-alignment-control hb-list-icon-alignment-control">
           <div>Icon Alignment</div>
           <div class="hb-choice-group" data-setting="hb-setting-icons-align">
             <button type="button" data-value="left" title="Align icon left" aria-label="Align icon left"><?php echo hibuilder_icon('arrow-left'); ?></button>
             <button type="button" data-value="center" title="Align icon center" aria-label="Align icon center"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
             <button type="button" data-value="right" title="Align icon right" aria-label="Align icon right"><?php echo hibuilder_icon('arrow-right'); ?></button>
           </div>
           <input id="hb-setting-icons-align" type="hidden" value="left">
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-menu-only">Menu Appearance</h4>
       <div class="hb-menu-only hb-list-style-controls">
         <div class="hb-alignment-control hb-menu-link-alignment-control">
           <div>Link Alignment</div>
           <div class="hb-choice-group" data-setting="hb-setting-menu-link-align">
             <button type="button" data-value="left" title="Align links left" aria-label="Align menu links left"><?php echo hibuilder_icon('arrow-left'); ?></button>
             <button type="button" data-value="center" title="Align links center" aria-label="Align menu links center"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
             <button type="button" data-value="right" title="Align links right" aria-label="Align menu links right"><?php echo hibuilder_icon('arrow-right'); ?></button>
           </div>
           <input id="hb-setting-menu-link-align" type="hidden" value="center">
         </div>
         <label>Text <input id="hb-setting-menu-text-color" type="color" value="#17345b"></label>
         <label>Hover Text <input id="hb-setting-menu-hover-color" type="color" value="#ffffff"></label>
         <label>Active Text <input id="hb-setting-menu-active-color" type="color" value="#ffffff"></label>
         <label>Surface <input id="hb-setting-menu-surface" type="color" value="#f3f6fa"></label>
         <label>Hover Surface <input id="hb-setting-menu-hover-surface" type="color" value="#274f80"></label>
         <label>Accent <input id="hb-setting-menu-accent" type="color" value="#17345b"></label>
         <label>Item Gap <input id="hb-setting-menu-gap" type="text" value="8px"></label>
         <label>Item Padding <input id="hb-setting-menu-padding" type="text" value="11px 16px"></label>
         <label>Corner Radius <input id="hb-setting-menu-radius" type="text" value="12px"></label>
         <label>Dropdown Width <input id="hb-setting-menu-dropdown-width" type="text" value="220px"></label>
         <label>Dropdown Arrow Color <input id="hb-setting-menu-arrow-color" type="color" value="#17345b"></label>
         <label>Arrow Hover Color <input id="hb-setting-menu-arrow-hover-color" type="color" value="#ffffff"></label>
         <label>Arrow Size <input id="hb-setting-menu-arrow-size" type="text" value="7px"></label>
         <label>Arrow Spacing <input id="hb-setting-menu-arrow-gap" type="text" value="6px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-menu-only">Menu Button</h4>
       <div class="hb-menu-only hb-list-style-controls hb-menu-button-style-controls">
         <label>Text Color <input id="hb-setting-menu-button-text" type="color" value="#ffffff"></label>
         <label>Background <input id="hb-setting-menu-button-background" type="color" value="#17345b"></label>
         <label>Hover Text <input id="hb-setting-menu-button-hover-text" type="color" value="#ffffff"></label>
         <label>Hover Background <input id="hb-setting-menu-button-hover-background" type="color" value="#274f80"></label>
         <label>Icon Color <input id="hb-setting-menu-button-icon-color" type="color" value="#ffffff"></label>
         <label>Icon Hover Color <input id="hb-setting-menu-button-icon-hover-color" type="color" value="#ffffff"></label>
         <label>Font Family <select id="hb-setting-menu-button-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-menu-button-font-size" type="text" value="15px" placeholder="15px"></label>
         <label>Font Weight <select id="hb-setting-menu-button-font-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600" selected>600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Padding <input id="hb-setting-menu-button-padding" type="text" value="11px 18px" placeholder="11px 18px"></label>
         <label>Border Radius <input id="hb-setting-menu-button-radius" type="text" value="12px" placeholder="12px"></label>
         <label>Stroke Width <input id="hb-setting-menu-button-border-width" type="text" value="0px" placeholder="0px"></label>
         <label>Stroke Style <select id="hb-setting-menu-button-border-style"><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option><option value="none">None</option></select></label>
         <label>Stroke Color <input id="hb-setting-menu-button-border-color" type="color" value="#17345b"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-menu-only">Menu Icons</h4>
       <div class="hb-menu-only hb-list-style-controls">
         <div class="hb-menu-icon-position-control">
           <div>Position</div>
           <div class="hb-choice-group hb-choice-group-four" data-setting="hb-setting-menu-icon-position">
             <button type="button" data-value="left" title="Icon before label" aria-label="Place icon before menu label"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="2.5"/><path d="M10 9h10M10 15h8"/></svg></button>
             <button type="button" data-value="right" title="Icon after label" aria-label="Place icon after menu label"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h10M6 15h8"/><circle cx="19" cy="12" r="2.5"/></svg></button>
             <button type="button" data-value="top" title="Icon above label" aria-label="Place icon above menu label"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="2.5"/><path d="M5 12h14M7 17h10"/></svg></button>
             <button type="button" data-value="bottom" title="Icon below label" aria-label="Place icon below menu label"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h14M7 12h10"/><circle cx="12" cy="19" r="2.5"/></svg></button>
           </div>
           <input id="hb-setting-menu-icon-position" type="hidden" value="left">
         </div>
         <label>Size <input id="hb-setting-menu-icon-size" type="text" value="1.05em" placeholder="18px"></label>
         <label>Spacing <input id="hb-setting-menu-icon-gap" type="text" value="8px" placeholder="8px"></label>
         <label>Color <input id="hb-setting-menu-icon-color" type="color" value="#17345b"></label>
         <label>Hover Color <input id="hb-setting-menu-icon-hover-color" type="color" value="#ffffff"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-menu-only">Submenu</h4>
       <div class="hb-menu-only hb-list-style-controls">
         <label>Text Color <input id="hb-setting-menu-submenu-text" type="color" value="#17345b"></label>
         <label>Hover Text Color <input id="hb-setting-menu-submenu-hover-text" type="color" value="#ffffff"></label>
         <label>Background <input id="hb-setting-menu-submenu-background" type="color" value="#ffffff"></label>
         <label>Hover Background <input id="hb-setting-menu-submenu-hover-background" type="color" value="#274f80"></label>
         <label>Panel Padding <input id="hb-setting-menu-submenu-padding" type="text" value="8px"></label>
         <label>Corner Radius <input id="hb-setting-menu-submenu-radius" type="text" value="15px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-menu-only">Mobile Menu</h4>
       <div class="hb-menu-only hb-list-style-controls">
         <div class="hb-menu-mobile-switch-grid">
          <label class="hb-social-switch-row"><span>Show Label</span><span class="hb-switch"><input id="hb-setting-menu-mobile-toggle-label" type="checkbox" value="1" checked role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
          <label class="hb-social-switch-row"><span>Full Width</span><span class="hb-switch"><input id="hb-setting-menu-mobile-full-width" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
          <label class="hb-social-switch-row"><span>Full Height</span><span class="hb-switch"><input id="hb-setting-menu-mobile-full-height" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         </div>
         <label>Toggle Label <input id="hb-setting-menu-mobile-toggle-text" type="text" value="Explore"></label>
         <label>Animation <select id="hb-setting-menu-mobile-animation"><option value="slide-down">Slide Down</option><option value="slide-up">Slide Up</option><option value="slide-right">Slide Right</option><option value="slide-left">Slide Left</option><option value="fade">Fade In</option></select></label>
         <label>Toggle Color <input id="hb-setting-menu-mobile-toggle-color" type="color" value="#17345b"></label>
         <label>Toggle Background <input id="hb-setting-menu-mobile-toggle-background" type="color" value="#f3f6fa"></label>
         <label>Panel Background <input id="hb-setting-menu-mobile-panel-background" type="color" value="#ffffff"></label>
         <label>Panel Border Radius <input id="hb-setting-menu-mobile-panel-radius" type="text" value="16px" placeholder="16px"></label>
         <div class="hb-alignment-control hb-menu-mobile-alignment-control">
           <div>Mobile Button Alignment</div>
           <div class="hb-choice-group" data-setting="hb-setting-menu-mobile-toggle-align">
             <button type="button" data-value="left" title="Place mobile button left" aria-label="Place mobile menu button left"><?php echo hibuilder_icon('arrow-left'); ?></button>
             <button type="button" data-value="center" title="Place mobile button center" aria-label="Place mobile menu button center"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
             <button type="button" data-value="right" title="Place mobile button right" aria-label="Place mobile menu button right"><?php echo hibuilder_icon('arrow-right'); ?></button>
           </div>
           <input id="hb-setting-menu-mobile-toggle-align" type="hidden" value="left">
         </div>
         <div class="hb-alignment-control hb-menu-mobile-alignment-control">
           <div>Mobile Menu Alignment</div>
           <div class="hb-choice-group" data-setting="hb-setting-menu-mobile-align">
             <button type="button" data-value="left" title="Align mobile menu left" aria-label="Align mobile menu left"><?php echo hibuilder_icon('arrow-left'); ?></button>
             <button type="button" data-value="center" title="Align mobile menu center" aria-label="Align mobile menu center"><?php echo hibuilder_icon('arrow-left-right'); ?></button>
             <button type="button" data-value="right" title="Align mobile menu right" aria-label="Align mobile menu right"><?php echo hibuilder_icon('arrow-right'); ?></button>
           </div>
           <input id="hb-setting-menu-mobile-align" type="hidden" value="left">
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-list-only">Heading</h4>
       <div class="hb-list-only hb-list-style-controls">
         <label>Text Color <input id="hb-setting-list-text-color" type="color" value="#17345b"></label>
         <label>Font Family <select id="hb-setting-list-heading-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-list-heading-font-size" type="text" value="16px" placeholder="16px"></label>
         <label>Font Weight <select id="hb-setting-list-heading-font-weight"><option value="">Default</option><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
         <label>Line Height <input id="hb-setting-list-heading-line-height" type="text" value="1.3" placeholder="1.3"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-list-only">Content</h4>
       <div class="hb-list-only hb-list-style-controls">
         <label>Text Color <input id="hb-setting-list-content-color" type="color" value="#17345b"></label>
         <label>Font Family <select id="hb-setting-list-content-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-list-content-font-size" type="text" value="14px" placeholder="14px"></label>
         <label>Font Weight <select id="hb-setting-list-content-font-weight"><option value="">Default</option><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700">700 Bold</option></select></label>
         <label>Line Height <input id="hb-setting-list-content-line-height" type="text" value="1.5" placeholder="1.5"></label>
       </div>
       <?php hibuilder_cart_style_controls(); ?>
       <?php hibuilder_checkout_style_controls(); ?>
       <?php hibuilder_account_style_controls(); hibuilder_shop_controls(); ?>
       <h4 class="hb-style-section-title hb-accordion-title hb-countdown-only">Countdown Layout</h4>
       <div class="hb-countdown-only hb-countdown-style-controls">
         <label>Items Per Row <select id="hb-setting-countdown-columns"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4" selected>4</option></select></label>
         <label>Alignment <select id="hb-setting-countdown-align"><option value="start">Left</option><option value="center" selected>Center</option><option value="end">Right</option></select></label>
         <label>Unit Gap <input id="hb-setting-countdown-unit-gap" type="text" value="24px"></label>
         <label>Number and Label Gap <input id="hb-setting-countdown-label-gap" type="text" value="12px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-marquee-text-only">TextTicker</h4>
       <div class="hb-marquee-text-only hb-marquee-style-controls">
         <label>Text Color <input id="hb-setting-marquee-color" type="color" value="#17345b"></label>
         <label>Background <input id="hb-setting-marquee-background" type="color" value="#ffffff"></label>
         <label>Font Family <select id="hb-setting-marquee-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-marquee-font-size" type="text" value="18px"></label>
         <label>Font Weight <select id="hb-setting-marquee-font-weight"><option value="400" selected>400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option></select></label>
         <label>Item Gap <input id="hb-setting-marquee-gap" type="text" value="48px"></label>
         <label>Vertical Padding <input id="hb-setting-marquee-padding" type="text" value="12px"></label>
         <label>Border Radius <input id="hb-setting-marquee-radius" type="text" value="0px"></label>
         <label>Border Width <input id="hb-setting-marquee-border-width" type="text" value="0px"></label>
         <label>Border Style <select id="hb-setting-marquee-border-style"><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option></select></label>
         <label>Border Color <input id="hb-setting-marquee-border-color" type="color" value="#17345b"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-before-after-only">Before and After</h4>
       <div class="hb-before-after-only hb-before-after-style-controls">
         <label>Orientation <select id="hb-setting-before-after-orientation"><option value="horizontal">Horizontal</option><option value="vertical">Vertical</option></select></label>
         <label>Start Position <input id="hb-setting-before-after-position" type="number" min="0" max="100" value="50"></label>
         <label>Width <input id="hb-setting-before-after-width" type="text" value="100%"></label>
         <label>Height <input id="hb-setting-before-after-height" type="text" value="420px"></label>
         <label>Image Fit <select id="hb-setting-before-after-fit"><option value="cover">Cover</option><option value="contain">Contain</option><option value="fill">Fill</option></select></label>
         <label>Border Radius <input id="hb-setting-before-after-radius" type="text" value="12px"></label>
         <label>Label Color <input id="hb-setting-before-after-label-color" type="color" value="#ffffff"></label>
         <label>Label Background <input id="hb-setting-before-after-label-background" type="color" value="#17345b"></label>
         <label><span class="hb-before-after-control-label">Label Font<br>Family</span><select id="hb-setting-before-after-label-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Label Font Size <input id="hb-setting-before-after-label-font-size" type="text" value="13px"></label>
         <label><span class="hb-before-after-control-label">Label Font<br>Weight</span><select id="hb-setting-before-after-label-font-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600" selected>600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option></select></label>
         <label>Label Line Height <input id="hb-setting-before-after-label-line-height" type="text" value="16px"></label>
         <label>Divider Color <input id="hb-setting-before-after-divider-color" type="color" value="#ffffff"></label>
         <label>Divider Width <input id="hb-setting-before-after-divider-width" type="text" value="3px"></label>
         <label>Handle Color <input id="hb-setting-before-after-handle-color" type="color" value="#17345b"></label>
         <label>Handle Background <input id="hb-setting-before-after-handle-background" type="color" value="#ffffff"></label>
         <label>Overlay Color <input id="hb-setting-before-after-overlay-color" type="color" value="#000000"></label>
         <label>Overlay Opacity <input id="hb-setting-before-after-overlay-opacity" type="number" min="0" max="1" step="0.05" value="0.15"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-countdown-only">Number Boxes</h4>
       <div class="hb-countdown-only hb-countdown-style-controls">
         <label>Number Color <input id="hb-setting-countdown-number-color" type="color" value="#ffffff"></label>
         <label>Background <input id="hb-setting-countdown-number-background" type="color" value="#17345b"></label>
         <label class="hb-social-switch-row" for="hb-setting-countdown-background-transparent"><span>Transparent Background</span><span class="hb-switch"><input id="hb-setting-countdown-background-transparent" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <label>Box Width <select id="hb-setting-countdown-box-width-mode"><option value="full">Full Width</option><option value="fit">Fit to Number</option><option value="custom">Custom Width</option></select></label>
         <label class="hb-countdown-custom-width-control hb-typography-unit-control"><span class="hb-font-size-unit-heading"><span class="hb-font-size-unit-label">Custom Width</span><select id="hb-setting-countdown-box-width-unit" class="hb-font-size-unit-select" aria-label="Countdown box width unit"><option value="px">px</option><option value="%">%</option><option value="em">em</option><option value="rem">rem</option></select></span><input id="hb-setting-countdown-box-width" type="number" min="0" step="0.1" value="120"></label>
         <label class="hb-typography-unit-control"><span class="hb-font-size-unit-heading"><span class="hb-font-size-unit-label">Minimum Width</span><select id="hb-setting-countdown-min-width-unit" class="hb-font-size-unit-select" aria-label="Countdown minimum width unit"><option value="px">px</option><option value="%">%</option><option value="em">em</option><option value="rem">rem</option></select></span><input id="hb-setting-countdown-min-width" type="number" min="0" step="0.1" value="0"></label>
         <label>Font Family <select id="hb-setting-countdown-number-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Font Size <input id="hb-setting-countdown-number-font-size" type="text" value="72px"></label>
         <label>Font Weight <select id="hb-setting-countdown-number-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600" selected>600 Semi Bold</option><option value="700">700 Bold</option><option value="800">800 Extra Bold</option></select></label>
         <label>Padding <input id="hb-setting-countdown-number-padding" type="text" value="24px 28px"></label>
         <label>Border Radius <input id="hb-setting-countdown-number-radius" type="text" value="12px"></label>
         <label>Border Width <input id="hb-setting-countdown-number-border-width" type="text" value="0px"></label>
         <label>Border Style <select id="hb-setting-countdown-number-border-style"><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option></select></label>
         <label>Border Color <input id="hb-setting-countdown-number-border-color" type="color" value="#ffffff"></label>
         <label>Box Shadow <select id="hb-setting-countdown-number-shadow"><option value="none">None</option><option value="small">Small</option><option value="medium">Medium</option><option value="large">Large</option></select></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-countdown-only">Labels and Icons</h4>
       <div class="hb-countdown-only hb-countdown-style-controls">
         <label>Label Color <input id="hb-setting-countdown-label-color" type="color" value="#17345b"></label>
         <label>Label Font Family <select id="hb-setting-countdown-label-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
         <label>Label Size <input id="hb-setting-countdown-label-font-size" type="text" value="14px"></label>
         <label>Label Weight <select id="hb-setting-countdown-label-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600" selected>600 Semi Bold</option><option value="700">700 Bold</option></select></label>
         <label>Icon Color <input id="hb-setting-countdown-icon-color" type="color" value="#17345b"></label>
         <label>Icon Size <input id="hb-setting-countdown-icon-size" type="text" value="16px"></label>
         <label>Icon Position <select id="hb-setting-countdown-icon-position"><option value="before">Before label</option><option value="after">After label</option><option value="above">Above label</option></select></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-site-logo-only">Typography</h4>
       <div class="hb-site-logo-only hb-site-logo-typography-controls">
         <?php foreach(['title' => __('Site Title', 'hibuilder'), 'tagline' => __('Tagline', 'hibuilder')] as $logo_text_key => $logo_text_label): ?>
           <h5><?php echo esc_html($logo_text_label); ?></h5>
           <label>Text Color <input id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-color" type="color" value="#17345b"></label>
           <input id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-align" type="hidden" value="left">
           <label>Font Family <select id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
           <label>Font Size <input id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-font-size" type="text" value="<?php echo $logo_text_key === 'title' ? '22px' : '12px'; ?>"></label>
           <label>Font Style <select id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-font-style"><option value="normal">Normal</option><option value="italic">Italic</option></select></label>
           <label>Font Weight <select id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-font-weight"><option value="400">400 Normal</option><option value="500">500 Medium</option><option value="600">600 Semi Bold</option><option value="700" <?php selected($logo_text_key, 'title'); ?>>700 Bold</option><option value="800">800 Extra Bold</option><option value="900">900 Black</option></select></label>
           <label>Letter Spacing <input id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-letter-spacing" type="text" value="0px"></label>
           <label>Line Height <input id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-line-height" type="text" value="<?php echo $logo_text_key === 'title' ? '1.15' : '1.3'; ?>"></label>
           <label>Text Transform <select id="hb-setting-site-logo-<?php echo esc_attr($logo_text_key); ?>-text-transform"><option value="none">None</option><option value="uppercase">Uppercase</option><option value="lowercase">Lowercase</option><option value="capitalize">Capitalize</option></select></label>
         <?php endforeach; ?>
       </div>
       <h4 id="hb-typography-title" class="hb-style-section-title hb-accordion-title hb-typography-only">Typography</h4>
       <div class="hb-button-only hb-button-style-colors">
         <label>Text Color <input id="hb-setting-button-text-color" type="color" value="#ffffff"></label>
         <label>Background <input id="hb-setting-button-background" type="color" value="#17345b"></label>
         <label>Hover Text <input id="hb-setting-button-hover-text" type="color" value="#ffffff"></label>
         <label>Hover Background <input id="hb-setting-button-hover-background" type="color" value="#274f80"></label>
       </div>
       <div class="hb-text-style-only">
         <label>Text Color <input id="hb-setting-text-color" type="color" value="#222222"></label>
         <label class="hb-heading-text-only"><span id="hb-setting-link-color-label">Link Hover Color</span> <input id="hb-setting-heading-hover-color" type="color" value="#222222"></label>
         <div class="hb-heading-text-only hb-alignment-control hb-header-alignment-control">
           <div>Alignment</div>
           <div class="hb-choice-group hb-text-alignment-choices" data-setting="hb-setting-text-align">
             <button type="button" data-value="left" title="Align left" aria-label="Align heading left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="center" title="Align center" aria-label="Align heading center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="right" title="Align right" aria-label="Align heading right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button>
             <button type="button" data-value="justify" title="Justify" aria-label="Justify heading"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg></button>
           </div>
           <input id="hb-setting-text-align" type="hidden" value="">
         </div>
       </div>
       <div class="hb-typography-only">
         <label>Font Family
           <select id="hb-setting-font-family">
             <option value="">Default</option>
             <?php foreach(hibuilder_google_fonts() as $font): ?>
               <option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option>
             <?php endforeach; ?>
           </select>
         </label>
         <label>Font Size <input id="hb-setting-font-size" type="text" placeholder="16px"></label>
         <label>Font Style
           <select id="hb-setting-font-style">
             <option value="">Default</option>
             <option value="normal">Normal</option>
             <option value="italic">Italic</option>
           </select>
         </label>
         <label>Font Weight
           <select id="hb-setting-font-weight">
             <option value="">Default</option>
             <option value="100">100 Thin</option>
             <option value="200">200 Extra Light</option>
             <option value="300">300 Light</option>
             <option value="400">400 Normal</option>
             <option value="500">500 Medium</option>
             <option value="600">600 Semi Bold</option>
             <option value="700">700 Bold</option>
             <option value="800">800 Extra Bold</option>
             <option value="900">900 Black</option>
             <option value="normal">Normal</option>
             <option value="bold">Bold</option>
           </select>
         </label>
         <label>Letter Spacing <input id="hb-setting-letter-spacing" type="text" placeholder="0px"></label>
         <label>Line Height <input id="hb-setting-line-height" type="text" placeholder="1.5"></label>
         <label>Text Transform
           <select id="hb-setting-text-transform">
             <option value="">Default</option>
             <option value="none">None</option>
             <option value="uppercase">Uppercase</option>
             <option value="lowercase">Lowercase</option>
             <option value="capitalize">Capitalize</option>
           </select>
         </label>
         <label class="hb-button-only hb-button-width-control hb-dimension-unit-control hb-typography-unit-control"><span class="hb-font-size-unit-heading"><span class="hb-font-size-unit-label">Width</span><select id="hb-setting-button-width-unit" class="hb-dimension-unit-select" aria-label="Button width unit"><option value="px">px</option><option value="%">%</option></select></span><input id="hb-setting-button-width" type="text" inputmode="decimal" placeholder="100"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-button-only">Icon</h4>
       <div class="hb-button-only hb-button-icon-style-controls">
         <div class="hb-button-icon-position-control hb-menu-icon-position-control">
           <div>Position</div>
           <div class="hb-choice-group hb-choice-group-four" data-setting="hb-setting-button-icon-position">
             <button type="button" data-value="left" title="Icon before label" aria-label="Place icon before button label"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="2.5"/><path d="M10 9h10M10 15h8"/></svg></button>
             <button type="button" data-value="right" title="Icon after label" aria-label="Place icon after button label"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h10M6 15h8"/><circle cx="19" cy="12" r="2.5"/></svg></button>
             <button type="button" data-value="top" title="Icon above label" aria-label="Place icon above button label"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="2.5"/><path d="M5 12h14M7 17h10"/></svg></button>
             <button type="button" data-value="bottom" title="Icon below label" aria-label="Place icon below button label"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h14M7 12h10"/><circle cx="12" cy="19" r="2.5"/></svg></button>
           </div>
           <input id="hb-setting-button-icon-position" type="hidden" value="left">
         </div>
         <label>Size <input id="hb-setting-button-icon-size" type="text" value="1.05em" placeholder="1.05em"></label>
         <label>Spacing <input id="hb-setting-button-icon-gap" type="text" value="8px" placeholder="8px"></label>
         <label>Color <input id="hb-setting-button-icon-color" type="color" value="#ffffff"></label>
         <label>Hover Color <input id="hb-setting-button-icon-hover-color" type="color" value="#ffffff"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-search-only">Appearance</h4>
       <div class="hb-search-only hb-search-appearance-controls">
         <label class="hb-social-switch-row hb-search-full-width-control"><span>Full Width</span><span class="hb-switch"><input id="hb-setting-search-full-width" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
         <label>Search Icon Color <input id="hb-setting-search-icon-color" type="color" value="#17345b"></label>
         <label>Icon Hover Color <input id="hb-setting-search-icon-hover-color" type="color" value="#274f80"></label>
         <label>Icon Button Background <input id="hb-setting-search-button-background" type="color" value="#ffffff"></label>
         <label>Button Hover Background <input id="hb-setting-search-button-hover-background" type="color" value="#edf3f9"></label>
         <label>Border Radius <input id="hb-setting-search-radius" type="text" value="10px" placeholder="10px"></label>
         <label>Border Width <input id="hb-setting-search-border-width" type="text" value="1px" placeholder="1px"></label>
         <label>Border Style <select id="hb-setting-search-border-style"><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option><option value="none">None</option></select></label>
         <label>Border Color <input id="hb-setting-search-border-color" type="color" value="#c7ccd1"></label>
         <label>Padding <input id="hb-setting-search-padding" type="text" value="0px" placeholder="0px"></label>
         <label>Margin <input id="hb-setting-search-margin" type="text" value="0px" placeholder="0px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-background-control" data-accordion-target="#hb-background-accordion-content">Background</h4>
       <div id="hb-background-accordion-content" class="hb-background-accordion-content">
       <label class="hb-columns-only hb-parent-background-only">Background Type
         <select id="hb-setting-columns-bg-type"><option value="classic">Classic</option><option value="video">Video</option><option value="particles">Particles</option></select>
       </label>
       <div class="hb-background-control hb-style-action-row">
         <label>Background <input id="hb-setting-bg-color" type="color" value="#ffffff"></label>
         <input id="hb-setting-bg-transparent" type="hidden" value="0">
         <button id="hb-setting-bg-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove background color" aria-label="Remove background color"><?php echo hibuilder_icon('eraser'); ?></button>
       </div>
       <div class="hb-columns-only hb-background-image-control hb-background-image-picker hb-column-image-picker">
         <span class="hb-column-image-label">Background Image</span>
         <div class="hb-column-image-actions">
           <button id="hb-setting-columns-bg-image-choose" class="hb-style-icon-button hb-image-choose-button" type="button" title="Choose or replace background image" aria-label="Choose or replace background image"><?php echo hibuilder_icon('image-plus'); ?><img id="hb-setting-columns-bg-image-preview" src="" alt="Selected background image" hidden></button>
           <button id="hb-setting-columns-bg-image-clear" class="hb-style-icon-button" type="button" title="Remove background image" aria-label="Remove background image" hidden><?php echo hibuilder_icon('trash'); ?></button>
         </div>
       </div>
       <input id="hb-setting-columns-bg-image" type="hidden" value="">
       <div class="hb-columns-only hb-background-image-control hb-background-position-control">
         <span>Background Position</span>
         <div class="hb-choice-group hb-choice-group-five" data-setting="hb-setting-columns-bg-position">
           <button type="button" data-value="left" title="Position left" aria-label="Position background left"><?php echo hibuilder_icon('arrow-left'); ?></button>
           <button type="button" data-value="top" title="Position top" aria-label="Position background top"><?php echo hibuilder_icon('arrow-up'); ?></button>
           <button type="button" data-value="center" title="Position center" aria-label="Position background center"><svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="3"></circle><path d="M12 3v4M12 17v4M3 12h4M17 12h4"></path></svg></button>
           <button type="button" data-value="bottom" title="Position bottom" aria-label="Position background bottom"><?php echo hibuilder_icon('arrow-down'); ?></button>
           <button type="button" data-value="right" title="Position right" aria-label="Position background right"><?php echo hibuilder_icon('arrow-right'); ?></button>
         </div>
         <input id="hb-setting-columns-bg-position" type="hidden" value="center">
       </div>
       <label class="hb-columns-only hb-background-image-control">Background Repeat
         <select id="hb-setting-columns-bg-repeat">
           <option value="no-repeat">No Repeat</option>
           <option value="repeat">Repeat</option>
           <option value="repeat-x">Repeat Horizontally</option>
           <option value="repeat-y">Repeat Vertically</option>
         </select>
       </label>
       <label class="hb-columns-only hb-background-image-control">Background Size
         <select id="hb-setting-columns-bg-size">
           <option value="cover">Cover</option>
           <option value="contain">Contain</option>
           <option value="auto">Auto</option>
         </select>
       </label>
       <div class="hb-columns-only hb-column-video-background-controls">
         <label>Video URL <input id="hb-setting-columns-bg-video" type="url" placeholder="YouTube, MP4, or WebM URL"></label>
         <label>Poster Image URL <input id="hb-setting-columns-bg-video-poster" type="url" placeholder="Optional fallback image"></label>
         <p class="hb-setting-help">Supports YouTube links and direct MP4/WebM files. Background videos autoplay muted, loop continuously, and cover the column area.</p>
       </div>
       <div class="hb-columns-only hb-column-particles-background-controls">
         <label>Particle Color <input id="hb-setting-particles-color" type="color" value="#ffffff"></label>
         <label>Particle Count <input id="hb-setting-particles-count" type="number" min="10" max="200" step="5" value="60"></label>
         <label>Particle Size <input id="hb-setting-particles-size" type="number" min="1" max="10" step="0.5" value="3"></label>
         <label>Particle Speed <input id="hb-setting-particles-speed" type="number" min="0.1" max="5" step="0.1" value="1"></label>
         <label>Connecting Lines <select id="hb-setting-particles-links"><option value="1">Show</option><option value="0">Hide</option></select></label>
         <label>Mouse Interaction <select id="hb-setting-particles-mouse"><option value="repulse">Repulse</option><option value="attract">Attract</option><option value="none">None</option></select></label>
       </div>
       <div class="hb-columns-only hb-column-overlay-controls">
         <h5>Background Overlay</h5>
         <label>Overlay Type <select id="hb-setting-columns-bg-overlay-type"><option value="solid">Solid</option><option value="gradient">Gradient</option></select></label>
         <label class="hb-overlay-first-color-input">Overlay Color <input id="hb-setting-columns-bg-overlay-color" type="color" value="#000000"></label>
         <label class="hb-overlay-gradient-only hb-overlay-second-color-input">Second Color <input id="hb-setting-columns-bg-overlay-color-two" type="color" value="#17345b"></label>
         <label class="hb-overlay-gradient-only">Gradient Direction
           <select id="hb-setting-columns-bg-overlay-direction"><option value="to-bottom">Top to Bottom</option><option value="to-right">Left to Right</option><option value="to-bottom-right">Top Left to Bottom Right</option><option value="to-bottom-left">Top Right to Bottom Left</option><option value="radial">Radial</option></select>
         </label>
         <label>Overlay Opacity <input id="hb-setting-columns-bg-overlay-opacity" type="number" min="0" max="1" step="0.05" value="0"></label>
       </div>
       <div class="hb-column-shadow-controls">
         <h5>Box Shadow</h5>
         <label>Shadow
           <select id="hb-setting-column-shadow-mode"><option value="none">None</option><option value="custom">Custom</option></select>
         </label>
         <label>Horizontal Offset <input id="hb-setting-column-shadow-x" type="text" value="0px" placeholder="0px"></label>
         <label>Vertical Offset <input id="hb-setting-column-shadow-y" type="text" value="8px" placeholder="8px"></label>
         <label>Blur Radius <input id="hb-setting-column-shadow-blur" type="text" value="24px" placeholder="24px"></label>
         <label>Spread Radius <input id="hb-setting-column-shadow-spread" type="text" value="0px" placeholder="0px"></label>
         <label>Shadow Color <input id="hb-setting-column-shadow-color" type="color" value="#000000"></label>
         <label>Shadow Opacity <input id="hb-setting-column-shadow-opacity" type="number" min="0" max="1" step="0.05" value="0.15"></label>
       </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-posts-only" data-accordion-target="#hb-post-card-controls"><span data-hb-posts-label="Post Card" data-hb-products-label="Product Card">Post Card</span></h4>
       <div id="hb-post-card-controls" class="hb-posts-only hb-post-card-controls">
         <div class="hb-style-action-row hb-post-border-color-control">
           <label>Border Color <input id="hb-setting-post-border-color" type="color" value="#e2e5e9"></label>
           <input id="hb-setting-post-border-transparent" type="hidden" value="0">
           <button id="hb-setting-post-border-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove border" aria-label="Remove border"><?php echo hibuilder_icon('eraser'); ?></button>
         </div>
         <div class="hb-post-shadow-controls">
           <label>Box Shadow
             <select id="hb-setting-post-shadow-mode">
               <option value="none">None</option>
               <option value="custom">Custom</option>
             </select>
           </label>
           <label>Horizontal Offset <input id="hb-setting-post-shadow-x" type="text" value="0px" placeholder="0px"></label>
           <label>Vertical Offset <input id="hb-setting-post-shadow-y" type="text" value="8px" placeholder="8px"></label>
           <label>Blur Radius <input id="hb-setting-post-shadow-blur" type="text" value="24px" placeholder="24px"></label>
           <label>Spread Radius <input id="hb-setting-post-shadow-spread" type="text" value="0px" placeholder="0px"></label>
           <label>Shadow Color <input id="hb-setting-post-shadow-color" type="color" value="#000000"></label>
           <label>Shadow Opacity <input id="hb-setting-post-shadow-opacity" type="number" min="0" max="1" step="0.05" value="0.12"></label>
         </div>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-posts-only" data-accordion-target="#hb-post-read-more-controls"><span data-hb-posts-label="Read More" data-hb-products-label="Purchase Button">Read More</span></h4>
       <div id="hb-post-read-more-controls" class="hb-posts-only hb-post-read-more-controls">
         <label>Text Color <input id="hb-setting-post-read-more-text-color" type="color" value="#17345b"></label>
         <label>Hover Text Color <input id="hb-setting-post-read-more-hover-color" type="color" value="#ffffff"></label>
         <div class="hb-style-action-row">
           <label>Background <input id="hb-setting-post-read-more-background" type="color" value="#ffffff"></label>
           <input id="hb-setting-post-read-more-background-transparent" type="hidden" value="1">
           <button id="hb-setting-post-read-more-background-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Use transparent background" aria-label="Use transparent Read More background"><?php echo hibuilder_icon('eraser'); ?></button>
         </div>
         <div class="hb-style-action-row">
           <label>Hover Color <input id="hb-setting-post-read-more-hover-background" type="color" value="#17345b"></label>
           <input id="hb-setting-post-read-more-hover-background-transparent" type="hidden" value="0">
           <button id="hb-setting-post-read-more-hover-background-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Use transparent hover background" aria-label="Use transparent Read More hover background"><?php echo hibuilder_icon('eraser'); ?></button>
         </div>
         <label>Border Style
           <select id="hb-setting-post-read-more-border-style"><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option></select>
         </label>
         <label>Border Width <input id="hb-setting-post-read-more-border-width" type="text" value="1px" placeholder="1px"></label>
         <label>Border Color <input id="hb-setting-post-read-more-border-color" type="color" value="#17345b"></label>
         <label>Hover Border Color <input id="hb-setting-post-read-more-hover-border-color" type="color" value="#17345b"></label>
         <label>Border Radius <input id="hb-setting-post-read-more-border-radius" type="text" value="4px" placeholder="4px"></label>
       </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-posts-only hb-post-slider-only">Slider Navigation</h4>
       <div class="hb-posts-only hb-post-slider-only hb-post-slider-style-controls">
         <label>Arrow Color <input id="hb-setting-post-slider-arrow-color" type="color" value="#ffffff"></label>
         <label>Arrow Background <select id="hb-setting-post-slider-arrow-background-mode"><option value="color">Color</option><option value="transparent">Transparent</option></select></label>
         <label>Arrow Background <input id="hb-setting-post-slider-arrow-background" type="color" value="#000000"></label>
         <label>Arrow Size <input id="hb-setting-post-slider-arrow-size" type="text" value="34px" placeholder="34px"></label>
         <label>Arrow Border Radius <input id="hb-setting-post-slider-arrow-radius" type="text" value="50%" placeholder="50%"></label>
         <label>Dot Color <input id="hb-setting-post-slider-dot-color" type="color" value="#8f8f8f"></label>
         <label>Active Dot Color <input id="hb-setting-post-slider-dot-active-color" type="color" value="#ffffff"></label>
         <label>Dot Size <input id="hb-setting-post-slider-dot-size" type="text" value="9px" placeholder="9px"></label>
       </div>
         <h4 class="hb-style-section-title hb-accordion-title hb-cart-icon-only">Icon</h4>
         <div class="hb-cart-icon-appearance-controls hb-cart-icon-only">
          <div class="hb-cart-icon-color-controls">
           <label>Color <input id="hb-setting-cart-icon-color" type="color" value="#17345b"></label>
           <label>Hover Color <input id="hb-setting-cart-icon-hover-color" type="color" value="#274f80"></label>
            <label>Background <input id="hb-setting-cart-icon-background" type="color" value="#ffffff"></label>
            <label>Hover Background <input id="hb-setting-cart-icon-hover-background" type="color" value="#edf3f9"></label>
            <label>Count Background <input id="hb-setting-cart-count-background" type="color" value="#d62828"></label>
            <label>Count Font Family <select id="hb-setting-cart-count-font-family"><option value="">Default</option><?php foreach(hibuilder_google_fonts() as $font): ?><option value="<?php echo esc_attr($font); ?>"><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label>
            <label>Count Font Size <input id="hb-setting-cart-count-font-size" type="text" value="10px" placeholder="10px"></label>
            <label class="hb-switch-label hb-cart-count-animation-control" for="hb-setting-cart-count-animation"><span>Count Animation</span><span class="hb-switch"><input id="hb-setting-cart-count-animation" type="checkbox" value="1" role="switch"><span class="hb-switch-track" aria-hidden="true"></span></span></label>
          </div>
         </div>
         <h4 class="hb-style-section-title hb-accordion-title hb-size-accordion-title" data-accordion-target="#hb-size-accordion-panel">Size</h4>
        <div id="hb-size-accordion-panel" class="hb-size-accordion-panel">
        <label class="hb-widget-width-control hb-size-accordion-content">Width <input id="hb-setting-widget-width" type="text" placeholder="100% or 100px"></label>
        <div class="hb-cart-icon-size-controls hb-size-accordion-content">
         <div class="hb-cart-icon-size-control">
          <div class="hb-logo-size-row">
           <div class="hb-logo-size-heading"><span>Width</span><span class="hb-logo-size-device"><?php echo hibuilder_icon('desktop'); ?></span></div>
           <div class="hb-logo-size-inputs"><input id="hb-setting-cart-icon-width-range" type="range" min="0" max="1000" value="44"><input id="hb-setting-cart-icon-width" type="number" min="0" max="1000" value="44" aria-label="Cart icon width"><select id="hb-setting-cart-icon-width-unit" aria-label="Cart icon width unit"><option value="px">px</option><option value="%">%</option></select></div>
          </div>
          <div class="hb-logo-size-row">
           <div class="hb-logo-size-heading"><span>Max Width</span><span class="hb-logo-size-device"><?php echo hibuilder_icon('desktop'); ?></span></div>
           <div class="hb-logo-size-inputs"><input id="hb-setting-cart-icon-max-width-range" type="range" min="0" max="100" value="0"><input id="hb-setting-cart-icon-max-width" type="number" min="0" max="100" placeholder="Default" aria-label="Cart icon maximum width"><select id="hb-setting-cart-icon-max-width-unit" aria-label="Cart icon maximum width unit"><option value="%">%</option><option value="px">px</option></select></div>
          </div>
         </div>
        </div>
        <div class="hb-site-logo-size-control hb-size-accordion-content">
         <div class="hb-logo-size-row">
           <div class="hb-logo-size-heading"><span>Width</span><span class="hb-logo-size-device"><?php echo hibuilder_icon('desktop'); ?></span></div>
           <div class="hb-logo-size-inputs"><input id="hb-setting-site-logo-width-range" type="range" min="0" max="100" value="100"><input id="hb-setting-site-logo-width" type="number" min="0" max="100" value="100" aria-label="Logo width"><select id="hb-setting-site-logo-width-unit" aria-label="Width unit"><option value="%">%</option><option value="px">px</option></select></div>
         </div>
         <div class="hb-logo-size-row">
           <div class="hb-logo-size-heading"><span>Max Width</span><span class="hb-logo-size-device"><?php echo hibuilder_icon('desktop'); ?></span></div>
           <div class="hb-logo-size-inputs"><input id="hb-setting-site-logo-max-width-range" type="range" min="0" max="100" value="100"><input id="hb-setting-site-logo-max-width" type="number" min="0" max="100" aria-label="Logo maximum width"><select id="hb-setting-site-logo-max-width-unit" aria-label="Maximum width unit"><option value="%">%</option><option value="px">px</option></select></div>
         </div>
       </div>
       <div class="hb-image-only hb-image-display-size-control hb-size-accordion-content">
         <div class="hb-logo-size-row">
           <div class="hb-logo-size-heading"><span>Width</span></div>
           <div class="hb-logo-size-inputs"><input id="hb-setting-image-display-width-range" type="range" min="0" max="100" value="100"><input id="hb-setting-image-display-width" type="number" min="0" max="100" value="100" aria-label="Image width"><select id="hb-setting-image-display-width-unit" aria-label="Image width unit"><option value="%">%</option><option value="px">px</option></select></div>
         </div>
         <div class="hb-logo-size-row">
           <div class="hb-logo-size-heading"><span>Max Width</span></div>
           <div class="hb-logo-size-inputs"><input id="hb-setting-image-display-max-width-range" type="range" min="0" max="100" value="0"><input id="hb-setting-image-display-max-width" type="number" min="0" max="100" placeholder="Default" aria-label="Image maximum width"><select id="hb-setting-image-display-max-width-unit" aria-label="Image maximum width unit"><option value="%">%</option><option value="px">px</option></select></div>
         </div>
       </div>
       <div class="hb-image-only hb-image-position-controls hb-size-accordion-content">
         <label>Position <select id="hb-setting-image-position-mode"><option value="default">Default</option><option value="absolute">Absolute</option><option value="fixed">Fixed</option></select></label>
         <div class="hb-image-position-offsets">
           <div class="hb-image-orientation-control">
             <div class="hb-image-orientation-heading"><span>Horizontal Orientation</span><div class="hb-choice-group" data-setting="hb-setting-image-horizontal-orientation"><button type="button" data-value="left" title="Position from left" aria-label="Position image from left"><?php echo hibuilder_icon('arrow-left'); ?></button><button type="button" data-value="right" title="Position from right" aria-label="Position image from right"><?php echo hibuilder_icon('arrow-right'); ?></button></div></div>
             <input id="hb-setting-image-horizontal-orientation" type="hidden" value="left">
             <label>Offset <input id="hb-setting-image-horizontal-offset" type="text" value="0px" placeholder="0px"></label>
           </div>
           <div class="hb-image-orientation-control">
             <div class="hb-image-orientation-heading"><span>Vertical Orientation</span><div class="hb-choice-group" data-setting="hb-setting-image-vertical-orientation"><button type="button" data-value="top" title="Position from top" aria-label="Position image from top"><?php echo hibuilder_icon('arrow-up'); ?></button><button type="button" data-value="bottom" title="Position from bottom" aria-label="Position image from bottom"><?php echo hibuilder_icon('arrow-down'); ?></button></div></div>
             <input id="hb-setting-image-vertical-orientation" type="hidden" value="top">
             <label>Offset <input id="hb-setting-image-vertical-offset" type="text" value="0px" placeholder="0px"></label>
           </div>
         </div>
         <label>Z-Index <input id="hb-setting-image-z-index" type="number" value="0" step="1"></label>
       </div>
       <div class="hb-image-only hb-image-alignment-control hb-size-accordion-content">
         <div>Image Alignment</div>
         <div class="hb-choice-group hb-choice-group-three" data-setting="hb-setting-image-align">
           <button type="button" data-value="left" title="Align left" aria-label="Align image left"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h11M4 18h16"/></svg></button>
           <button type="button" data-value="center" title="Align center" aria-label="Align image center"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M6.5 12h11M4 18h16"/></svg></button>
           <button type="button" data-value="right" title="Align right" aria-label="Align image right"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 12h11M4 18h16"/></svg></button>
         </div>
         <input id="hb-setting-image-align" type="hidden" value="left">
       </div>
       <label class="hb-min-height-control hb-size-accordion-content">Min Height <input id="hb-setting-min-height" type="text" placeholder="200px"></label>
       <label class="hb-max-height-control hb-size-accordion-content">Max Height <input id="hb-setting-max-height" type="text" placeholder="600px"></label>
        </div>
       <h4 class="hb-style-section-title hb-accordion-title hb-border-spacing-accordion-content">Border &amp; Spacing</h4>
       <div class="hb-box-control hb-border-spacing-accordion-content" data-box-control="margin">
         <div class="hb-box-control-title">Margin</div>
         <div class="hb-box-control-inputs">
           <label><input class="hb-box-side" data-side="top" type="text" placeholder="0px"><small>Top</small></label>
           <label><input class="hb-box-side" data-side="right" type="text" placeholder="0px"><small>Right</small></label>
           <label><input class="hb-box-side" data-side="bottom" type="text" placeholder="0px"><small>Bottom</small></label>
           <label><input class="hb-box-side" data-side="left" type="text" placeholder="0px"><small>Left</small></label>
           <button class="hb-box-link is-active" type="button" aria-label="Sync margin values" aria-pressed="true" title="Sync side values"><svg class="hb-control-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg><span>Sync</span></button>
         </div>
         <input id="hb-setting-margin" type="hidden" value="0px 0px 0px 0px">
       </div>
       <div class="hb-box-control hb-border-spacing-accordion-content" data-box-control="border-width">
         <div class="hb-box-control-title">Border Width</div>
         <div class="hb-box-control-inputs">
           <label><input class="hb-box-side" data-side="top" type="text" placeholder="0px"><small>Top</small></label>
           <label><input class="hb-box-side" data-side="right" type="text" placeholder="0px"><small>Right</small></label>
           <label><input class="hb-box-side" data-side="bottom" type="text" placeholder="0px"><small>Bottom</small></label>
           <label><input class="hb-box-side" data-side="left" type="text" placeholder="0px"><small>Left</small></label>
           <button class="hb-box-link is-active" type="button" aria-label="Sync border width values" aria-pressed="true" title="Sync side values"><svg class="hb-control-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg><span>Sync</span></button>
         </div>
         <input id="hb-setting-border-width" type="hidden" value="0px 0px 0px 0px">
       </div>
       <div class="hb-widget-border-controls hb-border-spacing-accordion-content">
         <label>Border Style
           <select id="hb-setting-border-style"><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option></select>
         </label>
         <label>Border Color <input id="hb-setting-border-color" type="color" value="#17345b"></label>
       </div>
       <div class="hb-box-control hb-radius-control hb-border-spacing-accordion-content" data-box-control="radius">
         <div class="hb-box-control-title">Border Radius</div>
         <div class="hb-box-control-inputs">
           <label><input class="hb-box-side" data-side="top" type="text" placeholder="0px"><small>Top Left</small></label>
           <label><input class="hb-box-side" data-side="right" type="text" placeholder="0px"><small>Top Right</small></label>
           <label><input class="hb-box-side" data-side="bottom" type="text" placeholder="0px"><small>Bottom Right</small></label>
           <label><input class="hb-box-side" data-side="left" type="text" placeholder="0px"><small>Bottom Left</small></label>
           <button class="hb-box-link is-active" type="button" aria-label="Sync border radius values" aria-pressed="true" title="Sync corner values"><svg class="hb-control-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg><span>Sync</span></button>
         </div>
         <input id="hb-setting-radius" type="hidden">
       </div>
       <div class="hb-box-control hb-border-spacing-accordion-content" data-box-control="padding">
         <div class="hb-box-control-title">Padding</div>
         <div class="hb-box-control-inputs">
           <label><input class="hb-box-side" data-side="top" type="text" placeholder="0px"><small>Top</small></label>
           <label><input class="hb-box-side" data-side="right" type="text" placeholder="0px"><small>Right</small></label>
           <label><input class="hb-box-side" data-side="bottom" type="text" placeholder="0px"><small>Bottom</small></label>
           <label><input class="hb-box-side" data-side="left" type="text" placeholder="0px"><small>Left</small></label>
           <button class="hb-box-link is-active" type="button" aria-label="Sync padding values" aria-pressed="true" title="Sync side values"><svg class="hb-control-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg><span>Sync</span></button>
         </div>
         <input id="hb-setting-padding" type="hidden">
       </div>
       <label class="hb-posts-only">Featured Image Padding <input id="hb-setting-post-image-padding" type="text" placeholder="0px"></label>
       <label class="hb-posts-only">Link Color <input id="hb-setting-post-link-color" type="color" value="#17345b"></label>
       <h4 class="hb-style-section-title hb-accordion-title hb-posts-only hb-post-grid-only" data-accordion-target="#hb-post-pagination-style-controls">Pagination</h4>
       <div id="hb-post-pagination-style-controls" class="hb-posts-only hb-post-grid-only hb-post-pagination-style-controls">
         <label>Font Size <input id="hb-setting-post-pagination-font-size" type="text" value="16px" placeholder="16px"></label>
         <label>Text Color <input id="hb-setting-post-pagination-text-color" type="color" value="#17345b"></label>
         <div class="hb-style-action-row">
           <label>Border Color <input id="hb-setting-post-pagination-border-color" type="color" value="#d7dbe0"></label>
           <input id="hb-setting-post-pagination-border-transparent" type="hidden" value="0">
           <button id="hb-setting-post-pagination-border-clear" class="hb-style-icon-button hb-eraser-button" type="button" title="Remove pagination border" aria-label="Remove pagination border"><?php echo hibuilder_icon('eraser'); ?></button>
         </div>
         <label>Item Spacing <input id="hb-setting-post-pagination-spacing" type="text" value="8px" placeholder="8px"></label>
         <label>Background Color <input id="hb-setting-post-pagination-background" type="color" value="#ffffff"></label>
         <label>Active Text Color <input id="hb-setting-post-pagination-active-color" type="color" value="#ffffff"></label>
         <label>Active Color <input id="hb-setting-post-pagination-active-background" type="color" value="#17345b"></label>
         <label>Border Radius <input id="hb-setting-post-pagination-radius" type="text" value="4px" placeholder="4px"></label>
       </div>
     </div>
     <div class="hb-tab-panel" data-panel="advanced">
       <label><span id="hb-advanced-class-label">Widget Class</span> <input id="hb-setting-class" type="text" placeholder="my-widget"></label>
      <label><span id="hb-advanced-id-label">Widget ID</span> <input id="hb-setting-id" type="text" placeholder="widget-id"></label>
       <label>Custom CSS <textarea id="hb-setting-inline-css" rows="7" spellcheck="false" placeholder="color: #17345b;\nbackground: #ffffff;"></textarea></label>
       <p class="hb-setting-help">CSS declarations entered here apply only to this widget.</p>
     </div>
   </div>
 </div>
 <aside id="hb-structure-panel" aria-label="Page layers">
   <div class="hb-structure-header">
     <strong>Layers</strong>
     <button id="hb-structure-close" type="button" title="Close layers" aria-label="Close layers"><?php echo hibuilder_icon('x'); ?></button>
   </div>
   <div id="hb-structure-tree"></div>
 </aside>
 <nav id="hb-responsive-toolbar" aria-label="Responsive preview">
   <span class="hb-responsive-title">Preview</span>
   <button type="button" class="hb-responsive-button" data-device="mobile" title="Mobile preview" aria-label="Mobile preview" aria-pressed="false"><?php echo hibuilder_icon('mobile'); ?></button>
   <button type="button" class="hb-responsive-button" data-device="tablet" title="Tablet preview" aria-label="Tablet preview" aria-pressed="false"><?php echo hibuilder_icon('tablet'); ?></button>
   <button type="button" class="hb-responsive-button" data-device="laptop" title="Laptop preview" aria-label="Laptop preview" aria-pressed="false"><?php echo hibuilder_icon('laptop'); ?></button>
   <button type="button" class="hb-responsive-button is-active" data-device="desktop" title="Desktop preview" aria-label="Desktop preview" aria-pressed="true"><?php echo hibuilder_icon('desktop'); ?></button>
 </nav>
 <?php
 // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
});

function hibuilder_load_google_reviews(){
 check_ajax_referer('hibuilder_save', 'nonce');
 $post_id = absint($_POST['post_id'] ?? 0);
 if(!$post_id || !current_user_can('edit_post', $post_id) || !current_user_can('manage_options')){
   wp_send_json_error('You are not allowed to update this widget.', 403);
 }

 $submitted_key = sanitize_text_field(wp_unslash($_POST['api_key'] ?? ''));
 $api_key = $submitted_key ?: hibuilder_google_places_api_key();
 if($submitted_key !== '' && !hibuilder_store_google_places_api_key($submitted_key)){
   wp_send_json_error('The API key could not be encrypted and saved. Check that OpenSSL is enabled for PHP.', 500);
 }
 if($api_key === ''){
   wp_send_json_error('Enter a Google Places API key.', 400);
 }

 $query = sanitize_text_field(wp_unslash($_POST['place'] ?? ''));
 if(filter_var($query, FILTER_VALIDATE_URL)){
   $url_query = [];
   parse_str((string) wp_parse_url($query, PHP_URL_QUERY), $url_query);
   $query = sanitize_text_field($url_query['q'] ?? $query);
 }
 $query = trim((string) preg_replace('/\s+google\s+reviews?\s*$/i', '', $query));
 if($query === ''){
   wp_send_json_error('Enter a business name, location, or Google Place ID.', 400);
 }

 $place_id = preg_match('/^ChI[A-Za-z0-9_-]+$/', $query) ? $query : '';
 if($place_id === ''){
   $search = wp_remote_post('https://places.googleapis.com/v1/places:searchText', [
     'timeout' => 15,
     'headers' => [
       'Content-Type' => 'application/json',
       'X-Goog-Api-Key' => $api_key,
       'X-Goog-FieldMask' => 'places.id',
     ],
     'body' => wp_json_encode(['textQuery' => $query, 'maxResultCount' => 1]),
   ]);
   if(is_wp_error($search)){
     wp_send_json_error($search->get_error_message(), 502);
   }
   $search_data = json_decode(wp_remote_retrieve_body($search), true);
   $place_id = sanitize_text_field($search_data['places'][0]['id'] ?? '');
   if($place_id === ''){
     $message = sanitize_text_field($search_data['error']['message'] ?? 'Google could not find that business.');
     wp_send_json_error($message, 400);
   }
 }

 $details = wp_remote_get('https://places.googleapis.com/v1/places/'.rawurlencode($place_id), [
   'timeout' => 15,
   'headers' => [
     'X-Goog-Api-Key' => $api_key,
     'X-Goog-FieldMask' => 'id,displayName,googleMapsUri,reviews',
   ],
 ]);
 if(is_wp_error($details)){
   wp_send_json_error($details->get_error_message(), 502);
 }
 $data = json_decode(wp_remote_retrieve_body($details), true);
 if(empty($data['reviews']) || !is_array($data['reviews'])){
   $message = sanitize_text_field($data['error']['message'] ?? 'No Google reviews were returned for this place.');
   wp_send_json_error($message, 400);
 }

 $reviews = [];
 foreach($data['reviews'] as $review){
   $author = is_array($review['authorAttribution'] ?? null) ? $review['authorAttribution'] : [];
   $reviews[] = [
     'name' => sanitize_text_field($author['displayName'] ?? 'Google reviewer'),
     'title' => sanitize_text_field($review['relativePublishTimeDescription'] ?? 'Google review'),
     'image' => esc_url_raw($author['photoUri'] ?? ''),
     'rating' => max(0, min(5, (float) ($review['rating'] ?? 0))),
     'link' => esc_url_raw($review['googleMapsUri'] ?? ($data['googleMapsUri'] ?? '')),
     'text' => sanitize_textarea_field($review['text']['text'] ?? ''),
     'source' => 'google',
   ];
 }

 wp_send_json_success([
   'place_id' => $place_id,
   'business' => sanitize_text_field($data['displayName']['text'] ?? $query),
   'reviews' => $reviews,
 ]);
}
add_action('wp_ajax_hibuilder_load_google_reviews', 'hibuilder_load_google_reviews');

add_action('wp_ajax_hibuilder_save_layout', function(){
 check_ajax_referer('hibuilder_save','nonce');
 $post_id = absint($_POST['post_id'] ?? 0);

 if(!$post_id || !current_user_can('edit_post', $post_id)){
   wp_send_json_error('You are not allowed to edit this page.', 403);
 }

 $layout = wp_kses(wp_unslash($_POST['layout'] ?? ''), hibuilder_allowed_html());
 $layout = hibuilder_normalize_responsive_css_colors($layout);
 // Keep the JSON intact for decoding; every supported field is validated and sanitized below before it is stored.
 $page_settings_json = isset($_POST['page_settings']) && is_string($_POST['page_settings']) ? wp_unslash($_POST['page_settings']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
 $page_settings_raw = $page_settings_json !== '' ? json_decode($page_settings_json, true) : [];
 if($page_settings_json !== '' && (json_last_error() !== JSON_ERROR_NONE || !is_array($page_settings_raw))){
   wp_send_json_error(__('Page settings contain invalid JSON.', 'hibuilder'), 400);
 }
 $schema_enabled = !empty($page_settings_raw['schema_enabled']);
 $schema_raw = hibuilder_normalize_schema_input($page_settings_raw['schema'] ?? '');
 if(is_array($page_settings_raw)) $page_settings_raw['schema'] = $schema_raw;
 if($schema_enabled && $schema_raw !== ''){
   $decoded_schema = json_decode($schema_raw, true);
   if(json_last_error() !== JSON_ERROR_NONE){
     $json_error_code = json_last_error();
     $json_error_message = function_exists('json_last_error_msg') ? json_last_error_msg() : __('Invalid JSON syntax', 'hibuilder');
     /* translators: 1: JSON error code, 2: JSON error message. */
     wp_send_json_error(sprintf(__('Schema JSON error (code %1$d): %2$s', 'hibuilder'), $json_error_code, $json_error_message), 400);
   }
   $schema_starts_with_object = substr($schema_raw, 0, 1) === '{';
   $schema_starts_with_array = substr($schema_raw, 0, 1) === '[';
   $schema_array_is_valid = $schema_starts_with_array && is_array($decoded_schema);
   if($schema_array_is_valid){
     foreach($decoded_schema as $schema_item){
       if(!is_array($schema_item)){
         $schema_array_is_valid = false;
         break;
       }
     }
   }
   if(!is_array($decoded_schema) || (!$schema_starts_with_object && !$schema_array_is_valid)){
     wp_send_json_error(__('Schema JSON-LD must be a JSON object or an array of JSON objects.', 'hibuilder'), 400);
   }
 }
  $existing_page_settings = hibuilder_get_page_settings($post_id);
  $effective_seo = hibuilder_get_effective_seo_values($post_id);
  $submitted_meta_title = sanitize_text_field($page_settings_raw['meta_title'] ?? '');
  $submitted_meta_description = sanitize_textarea_field($page_settings_raw['meta_description'] ?? '');
  $meta_title_changed = $submitted_meta_title !== $effective_seo['meta_title'];
  $meta_description_changed = $submitted_meta_description !== $effective_seo['meta_description'];
  $page_settings = hibuilder_sanitize_page_settings(is_array($page_settings_raw) ? $page_settings_raw : []);
  if(!$meta_title_changed) $page_settings['meta_title'] = $existing_page_settings['meta_title'];
  if(!$meta_description_changed) $page_settings['meta_description'] = $existing_page_settings['meta_description'];
  if($meta_title_changed) hibuilder_update_external_seo_value($post_id, 'title', $submitted_meta_title, $effective_seo['seo_provider']);
  if($meta_description_changed) hibuilder_update_external_seo_value($post_id, 'description', $submitted_meta_description, $effective_seo['seo_provider']);

 if(in_array(get_post_type($post_id), ['page', 'hibuilder_global'], true) && array_key_exists('page_template', $page_settings_raw)){
   $page_template = hibuilder_sanitize_page_template($page_settings_raw['page_template']);
   update_post_meta($post_id, '_wp_page_template', $page_template);
 }

 if(get_post_type($post_id) === 'hibuilder_global'){
   hibuilder_save_global_settings($post_id, $page_settings_raw['global_type'] ?? get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true), !empty($page_settings_raw['template_active']));
 }
 if(get_post_type($post_id) === 'hibuilder_template'){
   $saved_template_type = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true);
   if(in_array($saved_template_type, ['header', 'footer'], true) && array_key_exists('template_type', $page_settings_raw)){
     $template_type = sanitize_key($page_settings_raw['template_type']);
     if(in_array($template_type, ['header', 'footer'], true)){
       update_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, $template_type);
     }
   }
   $template_condition = sanitize_key($page_settings_raw['template_condition'] ?? 'all');
   $template_condition = in_array($template_condition, ['all', 'front', 'singular', 'archive', 'specific'], true) ? $template_condition : 'all';
   $template_targets = array_values(array_unique(array_filter(array_map('absint', preg_split('/\s*,\s*/', sanitize_text_field($page_settings_raw['template_targets'] ?? ''))))));
   update_post_meta($post_id, HIBUILDER_TEMPLATE_CONDITION_META_KEY, $template_condition);
   update_post_meta($post_id, HIBUILDER_TEMPLATE_TARGETS_META_KEY, implode(',', $template_targets));
   if(array_key_exists('template_active', $page_settings_raw)){
     update_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, !empty($page_settings_raw['template_active']) ? '1' : '0');
   }
 }

 $stored_layout = hibuilder_apply_saved_column_styles($layout);
 update_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, $stored_layout);
 hibuilder_generate_and_cache_layout_css($post_id, $stored_layout);
 update_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY, $page_settings);
  $saved_post_type = get_post_type($post_id);
  if(!in_array($saved_post_type, ['hibuilder_template', 'hibuilder_global'], true)){
    if(!metadata_exists('post', $post_id, HIBUILDER_ORIGINAL_CONTENT_META_KEY)){
      update_post_meta($post_id, HIBUILDER_ORIGINAL_CONTENT_META_KEY, (string) get_post_field('post_content', $post_id, 'raw'));
    }
    $post_update = ['ID' => $post_id, 'post_content' => wp_slash(hibuilder_portable_post_content($layout))];
    $post_type_object = get_post_type_object($saved_post_type);
    $can_publish = $post_type_object && !empty($post_type_object->cap->publish_posts) && current_user_can($post_type_object->cap->publish_posts);
    if(in_array($saved_post_type, ['page', 'post'], true) && get_post_status($post_id) === 'draft' && $can_publish){
      $post_update['post_status'] = 'publish';
    }
    $post_update_result = wp_update_post($post_update, true);
    if(is_wp_error($post_update_result)){
      wp_send_json_error($post_update_result->get_error_message(), 500);
    }
  }
 wp_send_json_success();
});

function hibuilder_preview_post_widget(){
 check_ajax_referer('hibuilder_save', 'nonce');
 $post_id = intval($_POST['post_id'] ?? 0);
 if(!$post_id || !current_user_can('edit_post', $post_id)){
   wp_send_json_error('You are not allowed to preview this widget.', 403);
 }

 $category = max(0, intval($_POST['category'] ?? 0));
 $post_layout = sanitize_key(wp_unslash($_POST['layout'] ?? 'grid')) === 'slider' ? 'slider' : 'grid';
 $per_page = max(1, min(50, intval($_POST['per_page'] ?? 4)));
 $show_image = isset($_POST['show_image']) && (string) $_POST['show_image'] === '0' ? 0 : 1;
 $show_title = isset($_POST['show_title']) && (string) $_POST['show_title'] === '0' ? 0 : 1;
 $show_author = isset($_POST['show_author']) && (string) $_POST['show_author'] === '0' ? 0 : 1;
 $show_date = isset($_POST['show_date']) && (string) $_POST['show_date'] === '0' ? 0 : 1;
 $show_excerpt = isset($_POST['show_excerpt']) && (string) $_POST['show_excerpt'] === '0' ? 0 : 1;
 $show_read_more = isset($_POST['show_read_more']) && (string) $_POST['show_read_more'] === '0' ? 0 : 1;
 $show_pagination = isset($_POST['show_pagination']) && (string) $_POST['show_pagination'] === '0' ? 0 : 1;
 $columns = max(1, min(12, intval($_POST['columns'] ?? 2)));
 $background_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['background_color'] ?? ''))) ?: '';
 $border_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['border_color'] ?? ''))) ?: '#e2e5e9';
 if(isset($_POST['border_transparent']) && (string) $_POST['border_transparent'] === '1'){
   $border_color = '';
 }
 $box_shadow = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['box_shadow'] ?? '')));
 $post_padding = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['post_padding'] ?? '20px'))) ?: '0';
 $image_size = sanitize_key(wp_unslash($_POST['image_size'] ?? 'medium_large'));
 $image_size = in_array($image_size, ['thumbnail', 'medium', 'medium_large', 'large', 'full'], true) ? $image_size : 'medium_large';
 $image_align = sanitize_key(wp_unslash($_POST['image_align'] ?? 'center'));
 $image_align = in_array($image_align, ['left', 'center', 'right'], true) ? $image_align : 'center';
 $image_padding = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['image_padding'] ?? '0'))) ?: '0';
 $link_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['link_color'] ?? '#17345b'))) ?: '#17345b';
 $read_more_text_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['read_more_text_color'] ?? $link_color))) ?: $link_color;
 $read_more_hover_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['read_more_hover_color'] ?? '#ffffff'))) ?: '#ffffff';
 $read_more_background = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['read_more_background'] ?? ''))) ?: '';
 $read_more_hover_background = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['read_more_hover_background'] ?? ''))) ?: '';
 $read_more_border_style = sanitize_key(wp_unslash($_POST['read_more_border_style'] ?? 'none'));
 $read_more_border_style = in_array($read_more_border_style, ['none', 'solid', 'dashed', 'dotted', 'double'], true) ? $read_more_border_style : 'none';
 $read_more_border_width = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['read_more_border_width'] ?? '1px'))) ?: '1px';
 $read_more_border_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['read_more_border_color'] ?? $link_color))) ?: $link_color;
 $read_more_hover_border_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['read_more_hover_border_color'] ?? '#17345b'))) ?: '#17345b';
 $read_more_border_radius = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['read_more_border_radius'] ?? '4px'))) ?: '4px';
 $pagination_font_size = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['pagination_font_size'] ?? '16px'))) ?: '16px';
 $pagination_text_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['pagination_text_color'] ?? '#17345b'))) ?: '#17345b';
 $pagination_border_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['pagination_border_color'] ?? '#d7dbe0'))) ?: '#d7dbe0';
 if(isset($_POST['pagination_border_transparent']) && (string) $_POST['pagination_border_transparent'] === '1'){
   $pagination_border_color = '';
 }
 $pagination_spacing = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['pagination_spacing'] ?? '8px'))) ?: '0';
 $pagination_background = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['pagination_background'] ?? '#ffffff'))) ?: '#ffffff';
 $pagination_active_color = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['pagination_active_color'] ?? '#ffffff'))) ?: '#ffffff';
 $pagination_active_background = hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['pagination_active_background'] ?? '#17345b'))) ?: '#17345b';
 $pagination_radius = preg_replace('/[;{}<>]/', '', sanitize_text_field(wp_unslash($_POST['pagination_radius'] ?? '4px'))) ?: '0';
 $placeholder = sprintf(
   '<div class="hb-posts-placeholder" data-hb-post-layout="%s" data-hb-post-category="%d" data-hb-posts-per-page="%d" data-hb-post-show-image="%d" data-hb-post-show-title="%d" data-hb-post-show-author="%d" data-hb-post-show-date="%d" data-hb-post-show-excerpt="%d" data-hb-post-show-read-more="%d" data-hb-post-show-pagination="%d" data-hb-post-columns="%d" data-hb-post-background-color="%s" data-hb-post-border-color="%s" data-hb-post-box-shadow="%s" data-hb-post-padding="%s" data-hb-post-image-size="%s" data-hb-post-image-align="%s" data-hb-post-image-padding="%s" data-hb-post-link-color="%s" data-hb-post-read-more-text-color="%s" data-hb-post-read-more-hover-color="%s" data-hb-post-read-more-background="%s" data-hb-post-read-more-hover-background="%s" data-hb-post-read-more-border-style="%s" data-hb-post-read-more-border-width="%s" data-hb-post-read-more-border-color="%s" data-hb-post-read-more-hover-border-color="%s" data-hb-post-read-more-border-radius="%s" data-hb-post-pagination-font-size="%s" data-hb-post-pagination-text-color="%s" data-hb-post-pagination-border-color="%s" data-hb-post-pagination-spacing="%s" data-hb-post-pagination-background="%s" data-hb-post-pagination-active-color="%s" data-hb-post-pagination-active-background="%s" data-hb-post-pagination-radius="%s" data-hb-post-widget-id="preview"></div>',
   esc_attr($post_layout),
   $category,
   $per_page,
   $show_image,
   $show_title,
   $show_author,
   $show_date,
   $show_excerpt,
   $show_read_more,
   $show_pagination,
   $columns,
   esc_attr($background_color),
   esc_attr($border_color),
   esc_attr($box_shadow),
   esc_attr($post_padding),
   esc_attr($image_size),
   esc_attr($image_align),
   esc_attr($image_padding),
   esc_attr($link_color),
   esc_attr($read_more_text_color),
   esc_attr($read_more_hover_color),
   esc_attr($read_more_background),
   esc_attr($read_more_hover_background),
   esc_attr($read_more_border_style),
   esc_attr($read_more_border_width),
   esc_attr($read_more_border_color),
   esc_attr($read_more_hover_border_color),
   esc_attr($read_more_border_radius),
   esc_attr($pagination_font_size),
   esc_attr($pagination_text_color),
   esc_attr($pagination_border_color),
   esc_attr($pagination_spacing),
   esc_attr($pagination_background),
   esc_attr($pagination_active_color),
   esc_attr($pagination_active_background),
   esc_attr($pagination_radius)
 );
 $slider_attributes = [
   'data-hb-post-slider-navigation' => in_array(sanitize_key(wp_unslash($_POST['slider_navigation'] ?? '')), ['arrows-dots','arrows','dots','none'], true) ? sanitize_key(wp_unslash($_POST['slider_navigation'])) : 'arrows-dots',
   'data-hb-post-slider-transition' => in_array(sanitize_key(wp_unslash($_POST['slider_transition'] ?? '')), ['slide-left','slide-right','fade'], true) ? sanitize_key(wp_unslash($_POST['slider_transition'])) : 'slide-left',
   'data-hb-post-slider-autoplay' => sanitize_key(wp_unslash($_POST['slider_autoplay'] ?? '0')) === '1' ? '1' : '0',
   'data-hb-post-slider-delay' => max(1, floatval(wp_unslash($_POST['slider_delay'] ?? 5))),
   'data-hb-post-slider-show' => max(1, min(6, absint(wp_unslash($_POST['slider_show'] ?? 1)))),
   'data-hb-post-slider-arrow-color' => hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['slider_arrow_color'] ?? ''))) ?: '#ffffff',
   'data-hb-post-slider-arrow-background' => hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['slider_arrow_background'] ?? ''))) ?: '#000000',
   'data-hb-post-slider-arrow-background-mode' => sanitize_key(wp_unslash($_POST['slider_arrow_background_mode'] ?? '')) === 'transparent' ? 'transparent' : 'color',
   'data-hb-post-slider-arrow-size' => sanitize_text_field(wp_unslash($_POST['slider_arrow_size'] ?? '34px')),
   'data-hb-post-slider-arrow-radius' => sanitize_text_field(wp_unslash($_POST['slider_arrow_radius'] ?? '50%')),
   'data-hb-post-slider-dot-color' => hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['slider_dot_color'] ?? ''))) ?: '#8f8f8f',
   'data-hb-post-slider-dot-active-color' => hibuilder_sanitize_color(sanitize_text_field(wp_unslash($_POST['slider_dot_active_color'] ?? ''))) ?: '#ffffff',
   'data-hb-post-slider-dot-size' => sanitize_text_field(wp_unslash($_POST['slider_dot_size'] ?? '9px')),
 ];
 $slider_markup = '';
 foreach($slider_attributes as $slider_name => $slider_value){ $slider_markup .= ' '.$slider_name.'="'.esc_attr($slider_value).'"'; }
 $placeholder = str_replace(' data-hb-post-category=', $slider_markup.' data-hb-post-category=', $placeholder);
 if(sanitize_text_field(wp_unslash($_POST['shop'] ?? '')) === '1'){
 $shop_markup = ' data-hb-shop="1"';
 $submitted_shop = isset($_POST['shop_settings']) && is_array($_POST['shop_settings']) ? map_deep(wp_unslash($_POST['shop_settings']), 'sanitize_text_field') : [];
 foreach(hibuilder_shop_fields() as $key=>$field){
 $value = isset($submitted_shop[$key]) && is_scalar($submitted_shop[$key]) ? sanitize_text_field($submitted_shop[$key]) : $field[1];
 $shop_markup .= ' data-hb-shop-'.$key.'="'.esc_attr($value).'"';
 }
 $placeholder = str_replace(' data-hb-post-category=', $shop_markup.' data-hb-post-category=', $placeholder);
 }
 $source = sanitize_text_field(wp_unslash($_POST['source'] ?? '')) === 'products' ? 'products' : 'posts';
 $placeholder = str_replace(' data-hb-post-category=', ' data-hb-post-source="'.$source.'" data-hb-post-category=', $placeholder);

 wp_send_json_success(['html' => hibuilder_render_post_widgets($placeholder)]);
}
add_action('wp_ajax_hibuilder_preview_post_widget', 'hibuilder_preview_post_widget');

function hibuilder_frontend_post_widget_page(){
 check_ajax_referer('hibuilder_frontend_post_widget_page', 'nonce');
 $config_json = sanitize_textarea_field(wp_unslash($_POST['config'] ?? ''));
 $config = $config_json !== '' ? json_decode($config_json, true) : [];
 if(!is_array($config)){
   wp_send_json_error('Invalid post widget configuration.', 400);
 }

 $attributes = [
   'data-hb-post-source' => ($config['source'] ?? '') === 'products' ? 'products' : 'posts',
   'data-hb-post-layout' => sanitize_key($config['layout'] ?? 'grid') === 'slider' ? 'slider' : 'grid',
   'data-hb-post-slider-navigation' => sanitize_key($config['slider_navigation'] ?? 'arrows-dots'),
   'data-hb-post-slider-transition' => sanitize_key($config['slider_transition'] ?? 'slide-left'),
   'data-hb-post-slider-autoplay' => !empty($config['slider_autoplay']) ? 1 : 0,
   'data-hb-post-slider-delay' => max(1, floatval($config['slider_delay'] ?? 5)),
   'data-hb-post-slider-show' => max(1, min(6, intval($config['slider_show'] ?? 1))),
   'data-hb-post-slider-arrow-color' => hibuilder_sanitize_color($config['slider_arrow_color'] ?? '') ?: '#ffffff',
   'data-hb-post-slider-arrow-background' => hibuilder_sanitize_color($config['slider_arrow_background'] ?? '') ?: '#000000',
   'data-hb-post-slider-arrow-background-mode' => ($config['slider_arrow_background_mode'] ?? '') === 'transparent' ? 'transparent' : 'color',
   'data-hb-post-slider-arrow-size' => sanitize_text_field($config['slider_arrow_size'] ?? '34px'),
   'data-hb-post-slider-arrow-radius' => sanitize_text_field($config['slider_arrow_radius'] ?? '50%'),
   'data-hb-post-slider-dot-color' => hibuilder_sanitize_color($config['slider_dot_color'] ?? '') ?: '#8f8f8f',
   'data-hb-post-slider-dot-active-color' => hibuilder_sanitize_color($config['slider_dot_active_color'] ?? '') ?: '#ffffff',
   'data-hb-post-slider-dot-size' => sanitize_text_field($config['slider_dot_size'] ?? '9px'),
   'data-hb-post-category' => max(0, intval($config['category'] ?? 0)),
   'data-hb-posts-per-page' => max(1, min(50, intval($config['per_page'] ?? 4))),
   'data-hb-post-show-image' => !array_key_exists('show_image', $config) || !empty($config['show_image']) ? 1 : 0,
   'data-hb-post-show-title' => !array_key_exists('show_title', $config) || !empty($config['show_title']) ? 1 : 0,
   'data-hb-post-show-author' => !array_key_exists('show_author', $config) || !empty($config['show_author']) ? 1 : 0,
   'data-hb-post-show-date' => !array_key_exists('show_date', $config) || !empty($config['show_date']) ? 1 : 0,
   'data-hb-post-show-excerpt' => !array_key_exists('show_excerpt', $config) || !empty($config['show_excerpt']) ? 1 : 0,
   'data-hb-post-show-read-more' => !array_key_exists('show_read_more', $config) || !empty($config['show_read_more']) ? 1 : 0,
   'data-hb-post-show-pagination' => !array_key_exists('show_pagination', $config) || !empty($config['show_pagination']) ? 1 : 0,
   'data-hb-post-columns' => max(1, min(12, intval($config['columns'] ?? 2))),
   'data-hb-post-background-color' => hibuilder_sanitize_color($config['background_color'] ?? '') ?: '',
   'data-hb-post-border-color' => hibuilder_sanitize_color($config['border_color'] ?? '') ?: '',
   'data-hb-post-box-shadow' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['box_shadow'] ?? 'none')),
   'data-hb-post-padding' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['post_padding'] ?? '20px')),
   'data-hb-post-image-size' => sanitize_key($config['image_size'] ?? 'medium_large'),
   'data-hb-post-image-align' => sanitize_key($config['image_align'] ?? 'center'),
   'data-hb-post-image-padding' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['image_padding'] ?? '0')),
   'data-hb-post-link-color' => hibuilder_sanitize_color($config['link_color'] ?? '') ?: '#17345b',
   'data-hb-post-read-more-text-color' => hibuilder_sanitize_color($config['read_more_text_color'] ?? '') ?: '#17345b',
   'data-hb-post-read-more-hover-color' => hibuilder_sanitize_color($config['read_more_hover_color'] ?? '') ?: '#ffffff',
   'data-hb-post-read-more-background' => hibuilder_sanitize_color($config['read_more_background'] ?? '') ?: '',
   'data-hb-post-read-more-hover-background' => hibuilder_sanitize_color($config['read_more_hover_background'] ?? '') ?: '',
   'data-hb-post-read-more-border-style' => in_array(sanitize_key($config['read_more_border_style'] ?? ''), ['none', 'solid', 'dashed', 'dotted', 'double'], true) ? sanitize_key($config['read_more_border_style']) : 'none',
   'data-hb-post-read-more-border-width' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['read_more_border_width'] ?? '1px')),
   'data-hb-post-read-more-border-color' => hibuilder_sanitize_color($config['read_more_border_color'] ?? '') ?: '#17345b',
   'data-hb-post-read-more-hover-border-color' => hibuilder_sanitize_color($config['read_more_hover_border_color'] ?? '') ?: '#17345b',
   'data-hb-post-read-more-border-radius' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['read_more_border_radius'] ?? '4px')),
   'data-hb-post-pagination-font-size' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['pagination_font_size'] ?? '16px')),
   'data-hb-post-pagination-text-color' => hibuilder_sanitize_color($config['pagination_text_color'] ?? '') ?: '#17345b',
   'data-hb-post-pagination-border-color' => hibuilder_sanitize_color($config['pagination_border_color'] ?? '') ?: '',
   'data-hb-post-pagination-spacing' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['pagination_spacing'] ?? '8px')),
   'data-hb-post-pagination-background' => hibuilder_sanitize_color($config['pagination_background'] ?? '') ?: '#ffffff',
   'data-hb-post-pagination-active-color' => hibuilder_sanitize_color($config['pagination_active_color'] ?? '') ?: '#ffffff',
   'data-hb-post-pagination-active-background' => hibuilder_sanitize_color($config['pagination_active_background'] ?? '') ?: '#17345b',
   'data-hb-post-pagination-radius' => preg_replace('/[;{}<>]/', '', sanitize_text_field($config['pagination_radius'] ?? '4px')),
   'data-hb-post-widget-id' => sanitize_key($config['widget_id'] ?? 'posts'),
   'data-hb-post-page' => max(1, intval($_POST['page'] ?? 1)),
 ];
 $markup = '<div class="hb-posts-placeholder"';
 foreach($attributes as $name => $value){
   $markup .= ' '.$name.'="'.esc_attr($value).'"';
 }
 $markup .= '></div>';
 wp_send_json_success(['html' => hibuilder_render_post_widgets($markup)]);
}
add_action('wp_ajax_hibuilder_frontend_post_widget_page', 'hibuilder_frontend_post_widget_page');
add_action('wp_ajax_nopriv_hibuilder_frontend_post_widget_page', 'hibuilder_frontend_post_widget_page');

function hibuilder_submit_form(){
 check_ajax_referer('hibuilder_form_submit', 'nonce');
 if(!empty($_POST['website'])){ wp_send_json_success(['message' => 'Message sent successfully.']); }

 $post_id = absint($_POST['post_id'] ?? 0);
 $form_id = sanitize_key(wp_unslash($_POST['form_id'] ?? ''));
 $rate_limit_key = '';
 $rate_limit_max = max(1, min(100, absint(get_option('hibuilder_form_rate_limit_max', 5))));
 $rate_limit_window = max(1, min(1440, absint(get_option('hibuilder_form_rate_limit_window', 10))));
 if((string) get_option('hibuilder_form_rate_limit_enabled', '1') === '1'){
   $remote_address = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
   $rate_limit_hash = hash_hmac('sha256', $remote_address.'|'.$post_id.'|'.$form_id, wp_salt('nonce'));
   $rate_limit_key = 'hibuilder_form_rate_'.$rate_limit_hash;
   if((int) get_transient($rate_limit_key) >= $rate_limit_max){
     $rate_limit_message = sanitize_text_field((string) get_option('hibuilder_form_rate_limit_message', __('Too many submissions. Please try again later.', 'hibuilder')));
     wp_send_json_error(['message' => $rate_limit_message !== '' ? $rate_limit_message : __('Too many submissions. Please try again later.', 'hibuilder')], 429);
   }
 }

 $recaptcha_site_key = (string) get_option('hibuilder_recaptcha_site_key', '');
 $recaptcha_secret_key = (string) get_option('hibuilder_recaptcha_secret_key', '');
 $recaptcha_version = (string) get_option('hibuilder_recaptcha_version', 'v2');
 if(!in_array($recaptcha_version, ['v2','v3'], true)) $recaptcha_version = 'v2';
 if($recaptcha_site_key !== '' && $recaptcha_secret_key !== ''){
   $captcha_token = sanitize_text_field(wp_unslash($_POST['captcha_token'] ?? ''));
   if($captcha_token === ''){ wp_send_json_error(['message' => __('Please complete the CAPTCHA.', 'hibuilder')], 400); }
   $captcha_response = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
     'timeout' => 10,
     'body' => ['secret' => $recaptcha_secret_key, 'response' => $captcha_token, 'remoteip' => sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''))],
   ]);
   if(is_wp_error($captcha_response)){ wp_send_json_error(['message' => __('CAPTCHA verification is temporarily unavailable. Please try again.', 'hibuilder')], 503); }
   $captcha_result = json_decode(wp_remote_retrieve_body($captcha_response), true);
   if(empty($captcha_result['success'])){ wp_send_json_error(['message' => __('CAPTCHA verification failed. Please try again.', 'hibuilder')], 400); }
   if($recaptcha_version === 'v3'){
     $captcha_score = isset($captcha_result['score']) ? (float) $captcha_result['score'] : 0;
     $captcha_action = sanitize_key($captcha_result['action'] ?? '');
     if($captcha_action !== 'hibuilder_form' || $captcha_score < 0.5){ wp_send_json_error(['message' => __('CAPTCHA verification failed. Please try again.', 'hibuilder')], 400); }
   }
 }

 $layout = $post_id ? (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true) : '';
 $form_config = [];
 if($layout !== '' && $form_id !== '' && preg_match_all('/<form\b[^>]*>/i', $layout, $form_tags)){
   foreach($form_tags[0] as $form_tag){
     if(!preg_match('/\bdata-hb-form-id=(["\'])(.*?)\1/i', $form_tag, $id_match) || sanitize_key(html_entity_decode($id_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== $form_id){ continue; }
     foreach(['name', 'recipient', 'from-name', 'from-email', 'email-header-background', 'email-header-color', 'email-button-background', 'email-button-color', 'subject', 'success', 'fields'] as $key){
       if(preg_match('/\bdata-hb-form-'.$key.'=(["\'])(.*?)\1/i', $form_tag, $value_match)){
         $form_config[$key] = html_entity_decode($value_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
       }
     }
     break;
   }
 }
 if(!$form_config){ wp_send_json_error(['message' => 'This form configuration is invalid.'], 400); }

 $form_name = sanitize_text_field($form_config['name'] ?? 'Contact Form');
 $recipient = sanitize_email($form_config['recipient'] ?? '') ?: get_option('admin_email');
 $from_name = sanitize_text_field($form_config['from-name'] ?? '');
 $from_email = sanitize_email($form_config['from-email'] ?? '');
 $email_header_background = sanitize_hex_color($form_config['email-header-background'] ?? '') ?: '#17345b';
 $email_header_color = sanitize_hex_color($form_config['email-header-color'] ?? '') ?: '#ffffff';
 $email_button_background = sanitize_hex_color($form_config['email-button-background'] ?? '') ?: '#17345b';
 $email_button_color = sanitize_hex_color($form_config['email-button-color'] ?? '') ?: '#ffffff';
 $configured_subject = sanitize_text_field($form_config['subject'] ?? 'New Form Submission');
 $success_message = sanitize_text_field($form_config['success'] ?? 'Thanks! Your message has been sent.');
 $raw_fields = isset($_POST['fields']) && is_array($_POST['fields']) ? map_deep(wp_unslash($_POST['fields']), 'sanitize_textarea_field') : [];
 $configured_fields = json_decode($form_config['fields'] ?? '', true);
 $field_labels = [];
 if(is_array($configured_fields)){
   foreach($configured_fields as $field_index => $field){
     $field_label = sanitize_text_field($field['label'] ?? 'Field');
     $field_key = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($field_label)), '_');
     $field_labels[($field_key !== '' ? $field_key : 'field').'_'.($field_index + 1)] = $field_label;
   }
 }
 $field_rows = [];
 $reply_to = '';
 foreach($raw_fields as $name => $value){
   $field_name = sanitize_key((string) $name);
   $fallback_label = str_replace(['_', '-'], ' ', (string) preg_replace('/[_-]\d+$/', '', $field_name));
   $label = $field_labels[$field_name] ?? ucwords(sanitize_text_field($fallback_label));
   $clean_value = sanitize_textarea_field(is_array($value) ? implode(', ', $value) : $value);
   if($clean_value === ''){ continue; }
   $field_rows[] = ['label' => $label, 'value' => $clean_value];
   if($reply_to === '' && is_email($clean_value)){ $reply_to = $clean_value; }
 }
 if(!$field_rows){ wp_send_json_error(['message' => 'Please complete the form.'], 400); }

 $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
 $headers = ['Content-Type: text/html; charset='.get_bloginfo('charset')];
 if($from_email !== ''){
   $headers[] = 'From: '.($from_name !== '' ? $from_name : $site_name).' <'.$from_email.'>';
 }
 if($reply_to !== '') $headers[] = 'Reply-To: '.$reply_to;
 $subject = $configured_subject ?: sprintf('[%s] %s', $site_name, $form_name ?: 'Contact Form');
 $email_brand_name = $from_name !== '' ? $from_name : $site_name;
 $message_rows = '';
 foreach($field_rows as $row){
   $message_rows .= '<tr><td style="padding:14px 18px;border-bottom:1px solid #e7edf3;color:#64748b;font-size:13px;font-weight:700;line-height:1.4;vertical-align:top;width:28%;">'.esc_html($row['label']).'</td><td style="padding:14px 18px;border-bottom:1px solid #e7edf3;color:#1e293b;font-size:15px;line-height:1.6;vertical-align:top;">'.nl2br(esc_html($row['value'])).'</td></tr>';
 }
 $reply_button = $reply_to !== '' ? '<p style="margin:24px 0 0;"><a href="'.esc_url('mailto:'.$reply_to).'" style="display:inline-block;padding:12px 20px;border-radius:6px;background:'.esc_attr($email_button_background).';color:'.esc_attr($email_button_color).';font-size:14px;font-weight:700;text-decoration:none;">Reply to sender</a></p>' : '';
 $message = '<!doctype html><html><body style="margin:0;padding:0;background:#f3f6f9;font-family:Arial,Helvetica,sans-serif;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;background:#f3f6f9;"><tr><td align="center" style="padding:32px 16px;"><table role="presentation" width="620" cellspacing="0" cellpadding="0" style="width:100%;max-width:620px;overflow:hidden;border:1px solid #dfe7ef;border-radius:10px;background:#ffffff;"><tr><td style="padding:24px 28px;background:'.esc_attr($email_header_background).';color:'.esc_attr($email_header_color).';"><div style="font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase;opacity:.75;color:'.esc_attr($email_header_color).';">'.esc_html($email_brand_name).'</div><h1 style="margin:7px 0 0;font-size:24px;line-height:1.3;color:'.esc_attr($email_header_color).';">'.esc_html($subject).'</h1></td></tr><tr><td style="padding:24px 28px 8px;"><p style="margin:0;color:#475569;font-size:14px;line-height:1.6;">You received a new message from <strong>'.esc_html($form_name).'</strong>.</p></td></tr><tr><td style="padding:16px 28px 4px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;border:1px solid #e7edf3;border-radius:8px;border-collapse:separate;border-spacing:0;overflow:hidden;">'.$message_rows.'</table>'.$reply_button.'</td></tr><tr><td style="padding:24px 28px;color:#94a3b8;font-size:12px;line-height:1.5;">Submitted on '.esc_html(wp_date('F j, Y \a\t g:i a')).' via '.esc_html($site_name).'.</td></tr></table></td></tr></table></body></html>';
 if($rate_limit_key !== ''){
   set_transient($rate_limit_key, (int) get_transient($rate_limit_key) + 1, $rate_limit_window * MINUTE_IN_SECONDS);
 }
 $GLOBALS['hibuilder_sending_email'] = true;
 $sent = wp_mail($recipient, $subject, $message, $headers);
 unset($GLOBALS['hibuilder_sending_email']);
 if(hibuilder_form_submission_storage_enabled()) hibuilder_store_form_submission($post_id, $form_id, $form_name, $field_rows, $reply_to, $sent);
 if(!$sent){ wp_send_json_error(['message' => 'Your message could not be sent. Please try again.'], 500); }
 wp_send_json_success(['message' => $success_message]);
}
add_action('wp_ajax_hibuilder_submit_form', 'hibuilder_submit_form');
add_action('wp_ajax_nopriv_hibuilder_submit_form', 'hibuilder_submit_form');


function hibuilder_get_initial_layout($post_id){
 // A deliberately saved empty layout must stay empty on subsequent visits.
 if(metadata_exists('post', $post_id, HIBUILDER_LAYOUT_META_KEY)){
   return ['layout' => (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true), 'imported' => false];
 }
 $content = (string) get_post_field('post_content', $post_id, 'raw');
 if(trim($content) === '') return ['layout' => '', 'imported' => false];
 // Import stored HTML, without executing shortcodes or dynamic blocks that
 // could capture visitor-specific account/cart content in a saved page.
 if(!has_blocks($content)) $content = wpautop($content);
 $content = wp_kses($content, hibuilder_allowed_html());
 if(trim($content) === '') return ['layout' => '', 'imported' => false];
 return [
   'layout' => '<div class="hb-item" data-type="html"><div class="hb-html-content" contenteditable="true">'.$content.'</div></div>',
   'imported' => true,
 ];
}

function hibuilder_load_layout(){
 check_ajax_referer('hibuilder_save', 'nonce');
 $post_id = absint($_POST['post_id'] ?? 0);
 if(!$post_id || !current_user_can('edit_post', $post_id)){
   wp_send_json_error('You are not allowed to load this layout.', 403);
 }

 $initial = hibuilder_get_initial_layout($post_id);
 wp_send_json_success([
   'layout' => $initial['layout'],
   'imported' => $initial['imported'],
   'page_settings' => hibuilder_get_builder_page_settings($post_id),
 ]);
}
add_action('wp_ajax_hibuilder_load_layout', 'hibuilder_load_layout');
