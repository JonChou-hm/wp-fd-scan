<?php
/**
 * Zadex Full Width: the theme's header and footer with the Zadex document in between, at full width
 * (no constrained content wrapper, no page title).
 *
 *  - Block themes: the `header` and `footer` template parts are rendered inside the usual
 *    `.wp-site-blocks` wrapper, so the theme's global styles apply.
 *  - Classic themes: get_header() / get_footer().
 *
 * Served by \Zadex\Frontend\Templates through template_include.
 */
if (!defined('ABSPATH')) {
    exit;
}
add_filter('body_class', static fn(array $classes): array => array_merge($classes, \Zadex\Frontend\Templates::body_classes(\Zadex\Frontend\Templates::FULL_WIDTH)));

$zadex_block_theme = function_exists('wp_is_block_theme') && wp_is_block_theme();
if ($zadex_block_theme) {
    // Render the parts through the core/template-part block (same markup as the theme's own templates:
    // <header class="wp-block-template-part">...), before <head> so their blocks can enqueue assets in wp_head().
    $zadex_header = (string) do_blocks('<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->');
    $zadex_footer = (string) do_blocks('<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->');
    ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php \Zadex\Frontend\Kses::begin(); echo wp_kses(\Zadex\Frontend\Kses::protect($zadex_header), \Zadex\Frontend\Kses::allowed_html()); \Zadex\Frontend\Kses::end(); ?>
<main id="zadex-main" class="zadex-template__main">
<?php
    while (have_posts()) {
        the_post();
        the_content();
    }
    ?>
</main>
<?php \Zadex\Frontend\Kses::begin(); echo wp_kses(\Zadex\Frontend\Kses::protect($zadex_footer), \Zadex\Frontend\Kses::allowed_html()); \Zadex\Frontend\Kses::end(); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
<?php
} else {
    get_header();
    ?>
<main id="zadex-main" class="site-main zadex-template__main">
<?php
    while (have_posts()) {
        the_post();
        the_content();
    }
    ?>
</main>
<?php
    get_footer();
}
