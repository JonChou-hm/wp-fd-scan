<?php
/**
 * Location template (single / archive / search / 404): the theme's header, the Zadex template, the theme's
 * footer (template setting `layout`: full_width = theme header/footer, canvas = blank document).
 *
 * Single templates render inside the loop, so the current post is the global post (the_post() … reset after).
 * Archive / search templates leave the main query to their widgets.
 *
 * Served by \Zadex\Theme\Locations::template_include().
 */
if (!defined('ABSPATH')) {
    exit;
}
$zadex_tb = \Zadex\Theme\ThemeBuilder::instance();
$zadex_id = $zadex_tb->locations()->current();
$zadex_type = \Zadex\Theme\TemplatePost::type($zadex_id);
$zadex_settings = \Zadex\Theme\TemplatePost::settings($zadex_id);
$zadex_canvas = ($zadex_settings['layout'] ?? '') === 'canvas';

// Rendered before the header so widgets can enqueue assets, and the single post is set up while rendering.
// Filter `zadex/theme/location_html` (string $html, string $type, int $template_id) runs inside the loop for
// singular templates: WooCommerce wraps product templates with its single-product hooks there.
if (in_array($zadex_type, ['single', 'product'], true) && have_posts()) {
    the_post();
    $zadex_html = $zadex_tb->renderer()->render($zadex_id, (int) get_the_ID());
    $zadex_html = (string) apply_filters('zadex/theme/location_html', $zadex_html, $zadex_type, $zadex_id);
    wp_reset_postdata();
    rewind_posts();
} else {
    $zadex_html = $zadex_tb->renderer()->render($zadex_id);
    $zadex_html = (string) apply_filters('zadex/theme/location_html', $zadex_html, $zadex_type, $zadex_id);
}

\Zadex\Theme\Layout::open($zadex_canvas, ['zadex-location', 'zadex-location--' . $zadex_type, 'zadex-layout--' . ($zadex_canvas ? 'canvas' : 'full-width')]);
?>
<main id="zadex-main" class="site-main zadex-template__main">
<?php \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_html, \Zadex\Frontend\Kses::allowed_html()); \Zadex\Frontend\Kses::end(); ?>
</main>
<?php
\Zadex\Theme\Layout::close();
