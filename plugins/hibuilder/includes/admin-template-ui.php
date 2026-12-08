<?php
/** Shared admin presentation for HiBuilder template list screens. */
if(!defined('ABSPATH')) exit;

function hibuilder_template_admin_context(){
 $screen = get_current_screen();
 if(!$screen || $screen->base !== 'edit' || !in_array($screen->post_type, ['hibuilder_template','hibuilder_global'], true)) return [];
 if($screen->post_type === 'hibuilder_global') return [
  'class'=>'global', 'eyebrow'=>__('HIBUILDER TEMPLATES', 'hibuilder'), 'title'=>__('Global Templates', 'hibuilder'),
  'description'=>__('Design reusable layouts for posts, products, archives, and special pages.', 'hibuilder'),
  'button'=>__('Add Global Template', 'hibuilder'), 'url'=>admin_url('post-new.php?post_type=hibuilder_global'),
 ];
 if(function_exists('hibuilder_is_popup_admin_screen') && hibuilder_is_popup_admin_screen()) return [
  'class'=>'popup', 'eyebrow'=>__('HIBUILDER POPUPS', 'hibuilder'), 'title'=>__('Popups', 'hibuilder'),
  'description'=>__('Create targeted popup designs and control when and where they appear.', 'hibuilder'),
  'button'=>__('Add Popup', 'hibuilder'), 'url'=>admin_url('post-new.php?post_type=hibuilder_template&hibuilder_type=popup'),
 ];
 return [
  'class'=>'theme', 'eyebrow'=>__('HIBUILDER THEME PARTS', 'hibuilder'), 'title'=>__('Headers & Footers', 'hibuilder'),
  'description'=>__('Build site-wide headers and footers with display conditions and responsive controls.', 'hibuilder'),
  'button'=>__('Add Header or Footer', 'hibuilder'), 'url'=>admin_url('post-new.php?post_type=hibuilder_template'),
 ];
}

add_action('admin_enqueue_scripts', function(){
 if(!hibuilder_template_admin_context()) return;
 $file = plugin_dir_path(__DIR__).'assets/css/admin-templates.css';
 wp_enqueue_style('hibuilder-admin-templates', plugin_dir_url(__DIR__).'assets/css/admin-templates.css', [], is_readable($file) ? (string) filemtime($file) : HIBUILDER_VERSION);
});

add_filter('admin_body_class', function($classes){
 $context = hibuilder_template_admin_context();
 return $context ? $classes.' hibuilder-template-admin hibuilder-template-admin--'.$context['class'] : $classes;
});

add_action('all_admin_notices', function(){
 $context = hibuilder_template_admin_context();
 if(!$context) return;
 ?>
 <section class="hibuilder-template-hero">
  <div><span><?php echo esc_html($context['eyebrow']); ?></span><h1><?php echo esc_html($context['title']); ?></h1><p><?php echo esc_html($context['description']); ?></p></div>
  <a class="button button-primary" href="<?php echo esc_url($context['url']); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php echo esc_html($context['button']); ?></a>
 </section>
 <?php
}, 1);
