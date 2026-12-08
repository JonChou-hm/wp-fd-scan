<?php
/** Reusable layouts managed from HiBuilder > Global Template. */
if(!defined('ABSPATH')) exit;
require_once __DIR__.'/category-loop.php';

add_action('init', function(){
 register_post_type('hibuilder_global', [
   'labels' => [
     'name' => __('Global Template', 'hibuilder'),
     'singular_name' => __('Global Template', 'hibuilder'),
     'add_new_item' => __('Add Global Template', 'hibuilder'),
     'edit_item' => __('Edit Global Template', 'hibuilder'),
     'new_item' => __('New Global Template', 'hibuilder'),
     'search_items' => __('Search Global Templates', 'hibuilder'),
     'not_found' => __('No global templates found.', 'hibuilder'),
   ],
   'public' => true,
   'exclude_from_search' => true,
   'show_in_nav_menus' => false,
   'show_in_menu' => 'hibuilder',
   'capability_type' => 'page',
   'map_meta_cap' => true,
   'supports' => ['title'],
   'rewrite' => false,
 ]);
});

add_action('admin_menu', function(){
 global $submenu;
 if(empty($submenu['hibuilder'])) return;
 $items = array_values($submenu['hibuilder']);
 $global_item = null;
 foreach($items as $index => $item){
   if($item[2] === 'edit.php?post_type=hibuilder_global'){
     $global_item = $item;
     unset($items[$index]);
     break;
   }
 }
 if(!$global_item) return;
 $items = array_values($items);
 $position = count($items);
 foreach($items as $index => $item){
   if($item[2] === 'hibuilder-insert-code') $position = $index + 1;
 }
 array_splice($items, $position, 0, [$global_item]);
 $submenu['hibuilder'] = $items;
}, 1000);

add_filter('manage_hibuilder_global_posts_columns', function($columns){
 $columns['hibuilder_global_type'] = __('Template type', 'hibuilder');
 $columns['hibuilder_global_active'] = __('Status', 'hibuilder');
 $columns['hibuilder_shortcode'] = __('Shortcode', 'hibuilder');
 return $columns;
});

add_action('manage_hibuilder_global_posts_custom_column', function($column, $post_id){
 if($column === 'hibuilder_global_type'){
   $type = get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true);
   echo '<span class="hibuilder-admin-badge hibuilder-admin-badge--'.esc_attr($type ?: 'unassigned').'">'.esc_html(hibuilder_global_types()[$type] ?? __('Unassigned', 'hibuilder')).'</span>';
 }
 if($column === 'hibuilder_global_active'){
   $enabled = get_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) === '1';
   echo '<span class="hibuilder-admin-status '.($enabled ? 'is-enabled' : 'is-disabled').'">'.($enabled ? esc_html__('Enabled', 'hibuilder') : esc_html__('Disabled', 'hibuilder')).'</span>';
 }
 if($column === 'hibuilder_shortcode'){
   echo '<code>'.esc_html('[hibuilder_template id="'.absint($post_id).'"]').'</code>';
 }
}, 10, 2);

add_action('add_meta_boxes_hibuilder_global', function(){
 add_meta_box('hibuilder-global-settings', __('Template Settings', 'hibuilder'), function($post){
   wp_nonce_field('hibuilder_global_settings', 'hibuilder_global_nonce');
   $type = get_post_meta($post->ID, HIBUILDER_TEMPLATE_TYPE_META_KEY, true);
   $active = get_post_meta($post->ID, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) === '1';
   ?>
   <p><label for="hibuilder-template-type"><?php esc_html_e('Template type', 'hibuilder'); ?></label></p>
   <select id="hibuilder-template-type" name="hibuilder_global_type" class="widefat">
    <?php foreach(hibuilder_global_types() as $value => $label): ?>
    <option value="<?php echo esc_attr($value); ?>" <?php selected($type, $value); ?>><?php echo esc_html($label); ?></option>
    <?php endforeach; ?>
   </select>
   <p><label><input id="hibuilder-global-active" type="checkbox" name="hibuilder_global_active" value="1" <?php checked($active); ?>> <?php esc_html_e('Enable this template', 'hibuilder'); ?></label></p>
   <p class="description"><?php esc_html_e('Applies to all items of the selected type. If multiple templates are enabled, the most recently modified nonempty template is used.', 'hibuilder'); ?></p>
   <?php
 }, 'hibuilder_global', 'side', 'high');
 add_meta_box('hibuilder-global-usage', __('Use this template', 'hibuilder'), function($post){
   echo '<p>'.esc_html__('Select a template type, enable the template, then publish and design it with the available widgets. It will apply automatically to that content type. You can also embed it with this shortcode.', 'hibuilder').'</p>';
   echo '<code>'.esc_html('[hibuilder_template id="'.absint($post->ID).'"]').'</code>';
 }, 'hibuilder_global', 'side');
});

function hibuilder_global_types(){
 return ['single_post' => __('Single Post', 'hibuilder'), 'single_product' => __('Single Product', 'hibuilder'), '404' => __('404 Page', 'hibuilder'), 'category_archive' => __('Post Category Archive', 'hibuilder')];
}

function hibuilder_current_category(){
 if(is_category()) return get_queried_object();
 // Use a sample category while designing the template.
 $terms = get_terms(['taxonomy' => 'category', 'hide_empty' => false, 'number' => 1]);
 return !is_wp_error($terms) && $terms ? $terms[0] : null;
}

function hibuilder_save_global_settings($post_id, $type, $active){
 $type = sanitize_key($type);
 update_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, isset(hibuilder_global_types()[$type]) ? $type : 'single_post');
 update_post_meta($post_id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, $active ? '1' : '0');
}

add_action('save_post_hibuilder_global', function($post_id){
 if(!isset($_POST['hibuilder_global_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hibuilder_global_nonce'])), 'hibuilder_global_settings')) return;
 if(wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !current_user_can('edit_post', $post_id)) return;
 $global_type = sanitize_key(wp_unslash($_POST['hibuilder_global_type'] ?? 'single_post'));
 $global_active = sanitize_text_field(wp_unslash($_POST['hibuilder_global_active'] ?? '0')) === '1';
 hibuilder_save_global_settings($post_id, $global_type, $global_active);
});

function hibuilder_get_active_global_template_id(){
 if(is_admin() || (!is_404() && !is_category() && !is_singular(['post', 'product'])) || is_preview() || hibuilder_is_builder_mode() || (is_singular() && post_password_required())) return 0;
 $type = is_404() ? '404' : (is_category() ? 'category_archive' : (is_singular('product') ? 'single_product' : 'single_post'));
 $ids = get_posts([
   'post_type' => 'hibuilder_global', 'post_status' => 'publish', 'posts_per_page' => -1,
   'fields' => 'ids', 'orderby' => ['modified' => 'DESC', 'ID' => 'DESC'],
 ]);
 foreach($ids as $id){
   if((string) get_post_meta($id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) !== $type) continue;
   if((string) get_post_meta($id, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, true) !== '1') continue;
   if(trim((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true)) !== '') return (int) $id;
 }
 return 0;
}

add_filter('template_include', function($template){
 return hibuilder_get_active_global_template_id() ? plugin_dir_path(__DIR__).'templates/hicanvas.php' : $template;
}, 100);

add_action('wp_enqueue_scripts', function(){
 $id = hibuilder_get_active_global_template_id();
 if(!$id) return;
 $url = plugin_dir_url(__DIR__);
 $hicanvas_css = plugin_dir_path(__DIR__).'assets/css/hicanvas.css';
 wp_enqueue_style('hibuilder-hicanvas', $url.'assets/css/hicanvas.css', [], is_readable($hicanvas_css) ? (string) filemtime($hicanvas_css) : HIBUILDER_VERSION);
 if(get_option('hibuilder_enable_google_fonts', '0') === '1'){
   $fonts = hibuilder_google_fonts_url(hibuilder_layout_google_fonts($id));
   if($fonts) wp_enqueue_style('hibuilder-global-fonts', $fonts, [], HIBUILDER_VERSION);
 }
 wp_enqueue_script('hibuilder-lightbox-slider', $url.'assets/js/lightbox-slider.js', ['hibuilder-frontend-js'], HIBUILDER_VERSION, true);
 wp_localize_script('hibuilder-lightbox-slider', 'hibuilderLightboxData', ['x' => hibuilder_icon('x'), 'chevron-left' => hibuilder_icon('chevron-left'), 'chevron-right' => hibuilder_icon('chevron-right')]);
 if(function_exists('WC') && strpos((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true), 'hb-cart-icon') !== false) wp_enqueue_script('wc-cart-fragments');
}, 101);

add_shortcode('hibuilder_template', function($atts){
 static $rendering = [];
 $atts = shortcode_atts(['id' => 0], $atts, 'hibuilder_template');
 $post_id = absint($atts['id']);
 if(!$post_id || get_post_type($post_id) !== 'hibuilder_global' || get_post_status($post_id) !== 'publish' || isset($rendering[$post_id])) return '';
 $rendering[$post_id] = true;
 try {
   $layout = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
   $layout = hibuilder_normalize_responsive_css_colors($layout);
   $layout = wp_kses($layout, hibuilder_allowed_html());
   $css = hibuilder_responsive_layout_css($layout).hibuilder_get_page_settings($post_id)['custom_css'];
   $layout = hibuilder_apply_saved_column_styles($layout);
   if(get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'category_archive'){
     $layout = hibuilder_render_category_loops($layout, true);
   }
   $layout = hibuilder_render_header_widgets($layout);
   if(hibuilder_woocommerce_widgets_enabled()) $layout = hibuilder_render_dynamic_cart_buttons($layout);
   $layout = hibuilder_render_dynamic_images($layout);
   $layout = hibuilder_render_dynamic_text($layout);
   $layout = hibuilder_render_dynamic_headings($layout);
   $layout = hibuilder_prepare_public_layout($layout);
   if(get_post_meta($post_id, HIBUILDER_TEMPLATE_TYPE_META_KEY, true) === 'category_archive'){
     $layout = preg_replace('/(<div\b[^>]*class=["\'][^"\']*\bhb-posts-placeholder\b[^"\']*["\'])/i', '$1 data-hb-current-category="1"', $layout);
   }
   $layout = hibuilder_render_post_widgets($layout);
   $layout = hibuilder_render_shortcode_widgets($layout);
   $layout = hibuilder_render_header_widgets($layout);
   $layout = hibuilder_render_woocommerce_widgets($layout);
   // Shortcodes can render after wp_head, so include their sanitized styles here.
   $styles = $css !== '' ? '<style>'.str_ireplace('</style', '&lt;/style', $css).'</style>' : '';
   return $styles.'<div class="'.esc_attr(hibuilder_page_layout_classes($post_id)).'">'.$layout.'</div>';
 } finally {
   unset($rendering[$post_id]);
 }
});
