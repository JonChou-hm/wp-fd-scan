<?php
/**
 * Independent page shell for HiCanvas templates.
 *
 * @package HiBuilder
 */
if(!defined('ABSPATH')) exit;

$hibuilder_post_id = get_queried_object_id();
$hibuilder_global_template_id = hibuilder_get_active_global_template_id();
$hibuilder_template_source_id = $hibuilder_global_template_id ?: $hibuilder_post_id;
$hibuilder_selected_template = hibuilder_get_page_template_slug($hibuilder_template_source_id);
$hibuilder_page_settings = hibuilder_get_page_settings($hibuilder_template_source_id);
$hibuilder_sidebar_background = $hibuilder_page_settings['sidebar_background_transparent'] === '1' ? 'transparent' : $hibuilder_page_settings['sidebar_background'];
$hibuilder_with_sidebar = $hibuilder_selected_template === HIBUILDER_CANVAS_SIDEBAR_TEMPLATE;
$hibuilder_sidebar_id = '';

if($hibuilder_with_sidebar){
 global $wp_registered_sidebars;
 $hibuilder_candidate_ids = array_unique(array_merge(['sidebar-1', 'sidebar'], array_keys((array) $wp_registered_sidebars)));
 foreach($hibuilder_candidate_ids as $hibuilder_candidate_id){
   if(is_active_sidebar($hibuilder_candidate_id)){
     $hibuilder_sidebar_id = $hibuilder_candidate_id;
     break;
   }
 }
}
$hibuilder_has_sidebar = $hibuilder_with_sidebar && $hibuilder_sidebar_id !== '';
$hibuilder_has_header = (bool) hibuilder_get_active_template_id('header');
$hibuilder_has_footer = (bool) hibuilder_get_active_template_id('footer');
$hibuilder_show_fallback_header = !$hibuilder_has_header && !hibuilder_has_configured_template('header');
$hibuilder_show_fallback_footer = !$hibuilder_has_footer && !hibuilder_has_configured_template('footer');

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
 <meta charset="<?php bloginfo('charset'); ?>">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php if($hibuilder_show_fallback_header): ?>
<header class="hibuilder-hicanvas-fallback-header">
 <a class="hibuilder-hicanvas-brand" href="<?php echo esc_url(home_url('/')); ?>" rel="home">
  <?php
  $hibuilder_custom_logo_id = (int) get_theme_mod('custom_logo');
  if($hibuilder_custom_logo_id){
    echo wp_get_attachment_image($hibuilder_custom_logo_id, 'full', false, ['class' => 'hibuilder-hicanvas-logo']);
  } else {
    echo esc_html(get_bloginfo('name'));
  }
  ?>
 </a>
 <?php if(has_nav_menu('primary')): ?>
 <nav class="hibuilder-hicanvas-navigation" aria-label="<?php esc_attr_e('Primary navigation', 'hibuilder'); ?>">
  <?php wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'fallback_cb' => false, 'depth' => 2]); ?>
 </nav>
 <?php endif; ?>
</header>
<?php endif; ?>
<main id="hibuilder-canvas" class="hibuilder-hicanvas-shell<?php echo $hibuilder_has_sidebar ? ' has-sidebar' : ''; ?>">
 <div class="hibuilder-hicanvas-main">
  <?php
  $hibuilder_error_template_id = (is_404() || is_category()) ? $hibuilder_global_template_id : 0;
  if($hibuilder_error_template_id){
    echo do_shortcode('[hibuilder_template id="'.absint($hibuilder_error_template_id).'"]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by the template renderer.
  }
  while(!$hibuilder_error_template_id && have_posts()){
    the_post();
    if($hibuilder_global_template_id){
      echo do_shortcode('[hibuilder_template id="'.absint($hibuilder_global_template_id).'"]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template renderer sanitizes the saved layout.
    } else {
      the_content();
    }
  }
  ?>
 </div>
 <?php if($hibuilder_has_sidebar): ?>
 <aside class="hibuilder-hicanvas-aside" style="--hibuilder-sidebar-background:<?php echo esc_attr($hibuilder_sidebar_background); ?>" aria-label="<?php esc_attr_e('Sidebar', 'hibuilder'); ?>">
  <?php if($hibuilder_sidebar_id !== '') dynamic_sidebar($hibuilder_sidebar_id); ?>
 </aside>
 <?php endif; ?>
</main>
<?php if($hibuilder_show_fallback_footer): ?>
<footer class="hibuilder-hicanvas-fallback-footer">
 <p>&copy; <?php echo esc_html(wp_date('Y')); ?> <?php echo esc_html(get_bloginfo('name')); ?></p>
</footer>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
