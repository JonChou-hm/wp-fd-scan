<?php
/**
 * Independent full-width canvas for Header & Footer templates.
 *
 * Keeps the WordPress lifecycle hooks while avoiding the active theme's
 * content wrappers, title, sidebar, header, and footer markup.
 *
 * @package HiBuilder
 */
if(!defined('ABSPATH')) exit;

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
 <meta charset="<?php bloginfo('charset'); ?>">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<main id="hibuilder-canvas" class="hibuilder-hicanvas-shell">
 <div class="hibuilder-hicanvas-main">
  <?php
  while(have_posts()){
    the_post();
    the_content();
  }
  ?>
 </div>
</main>
<?php wp_footer(); ?>
</body>
</html>
