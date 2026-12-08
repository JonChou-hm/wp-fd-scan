<?php
/**
 * Zadex Canvas: a blank document. wp_head()/wp_footer() still run (plugin and theme assets, the admin bar),
 * but no theme header, footer, sidebar or content wrapper is rendered around the Zadex document.
 *
 * Served by \Zadex\Frontend\Templates through template_include (block and classic themes).
 */
if (!defined('ABSPATH')) {
    exit;
}
add_filter('body_class', static fn(array $classes): array => array_merge($classes, \Zadex\Frontend\Templates::body_classes(\Zadex\Frontend\Templates::CANVAS)));
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<main id="zadex-main" class="zadex-template__main">
<?php
while (have_posts()) {
    the_post();
    the_content();
}
?>
</main>
<?php wp_footer(); ?>
</body>
</html>
