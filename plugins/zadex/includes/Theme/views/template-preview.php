<?php
/**
 * A theme template on its own: the editor canvas page (?zadex=preview, the document is the canvas mount
 * point) or an editor's "view" of the template (rendered document). The template sits in a plausible page:
 *
 *  - header:  template + a grey placeholder body
 *  - footer:  placeholder body + template
 *  - single:  theme header/footer, the preview post (`_zadex_preview_post`, default latest post) is the global post
 *  - archive / search: theme header/footer, the main query is the blog query
 *  - product (WooCommerce): like single with the preview product; product_archive: the products query
 *  - 404, loop-item, popup: theme header/footer (fragments: blank page)
 *
 * Served by \Zadex\Theme\ThemeBuilder::template_include() for singular `zadex_template` requests.
 */
if (!defined('ABSPATH')) {
    exit;
}
$zadex_tb = \Zadex\Theme\ThemeBuilder::instance();
$zadex_id = (int) get_queried_object_id();
$zadex_type = \Zadex\Theme\TemplatePost::type($zadex_id);
$zadex_editing = \Zadex\Editor\EditorLoader::is_preview();
$zadex_tag = $zadex_type === 'header' ? 'header' : ($zadex_type === 'footer' ? 'footer' : 'div');
$zadex_placeholder = '<div class="zadex-preview-placeholder" aria-hidden="true"><span></span><span></span><span></span><span></span></div>';
$zadex_allowed = \Zadex\Frontend\Kses::allowed_html();
// Placeholder / stage rules go through the style queue (printed by wp_head() in Layout::open()).
wp_register_style('zadex-template-preview', false, [], ZADEX_VERSION);
wp_add_inline_style('zadex-template-preview', '.zadex-preview-placeholder{box-sizing:border-box;max-width:1140px;margin:40px auto;padding:32px 24px;display:grid;gap:16px;min-height:50vh}'
    . '.zadex-preview-placeholder span{display:block;height:14px;border-radius:7px;background:#e5e7eb}'
    . '.zadex-preview-placeholder span:first-child{height:36px;width:55%;background:#d1d5db}'
    . '.zadex-preview-placeholder span:nth-child(3){width:80%}.zadex-preview-placeholder span:last-child{width:40%}'
    . '.zadex-template-preview--fragment #zadex-canvas-root,.zadex-template-preview--fragment .zadex-template{max-width:1140px;margin:40px auto}');
wp_enqueue_style('zadex-template-preview');
if (!$zadex_editing) {
    // The rendered template's CSS (and what it references) in <head> too.
    \Zadex\Frontend\Styles::document_tree($zadex_id);
}

/** The document: the editor's mount point, or the rendered template. */
$zadex_document = static function (?int $context_post = null) use ($zadex_tb, $zadex_id, $zadex_type, $zadex_editing, $zadex_tag): string {
    if (!$zadex_editing) {
        return $zadex_tb->renderer()->render($zadex_id, $context_post);
    }
    return '<' . $zadex_tag . ' id="zadex-canvas-root" class="zadex zadex-' . $zadex_id . ' zadex-template zadex-template--' . esc_attr($zadex_type) . '" data-zx-doc="' . $zadex_id . '"></' . $zadex_tag . '>';
};

$zadex_classes = ['zadex-template-preview', 'zadex-template-preview--' . $zadex_type];

// Popups (T130): the popup shell over a dimmed placeholder page (editor: the canvas mount point inside it;
// editors viewing the template: the rendered popup, opened at once with triggers and rules ignored).
if ($zadex_type === 'popup') {
    if (!$zadex_editing) {
        \Zadex\Plugin::instance()->assets->enqueue_entry(\Zadex\Assets::ENTRY_POPUP, 'zadex-popup');
    }
    \Zadex\Theme\Layout::open(true, $zadex_classes);
    if ($zadex_editing) {
        \Zadex\Frontend\Kses::begin(); echo wp_kses(\Zadex\Popups\Renderer::editor_stage($zadex_id, $zadex_document()), $zadex_allowed); \Zadex\Frontend\Kses::end();
    } else {
        echo '<div class="zx-popup-page" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></div>';
        \Zadex\Frontend\Kses::begin(); echo wp_kses((new \Zadex\Popups\Renderer($zadex_tb->renderer()))->render($zadex_id, \Zadex\Popups\Renderer::settings_for($zadex_id), null, false, true), $zadex_allowed); \Zadex\Frontend\Kses::end();
    }
    \Zadex\Theme\Layout::close();
    return;
}

if (in_array($zadex_type, ['header', 'footer', 'loop-item', 'popup'], true)) {
    if (in_array($zadex_type, ['loop-item', 'popup'], true)) {
        $zadex_classes[] = 'zadex-template-preview--fragment';
    }
    \Zadex\Theme\Layout::open(true, $zadex_classes);
    if ($zadex_type === 'footer') {
        \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_placeholder, $zadex_allowed); \Zadex\Frontend\Kses::end();
    }
    \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_document(), $zadex_allowed); \Zadex\Frontend\Kses::end();
    if ($zadex_type === 'header') {
        \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_placeholder, $zadex_allowed); \Zadex\Frontend\Kses::end();
    }
    \Zadex\Theme\Layout::close();
    return;
}

// Page-like templates: the theme's header/footer (or the site's Zadex header/footer templates) around it.
if (in_array($zadex_type, ['archive', 'search', 'product_archive'], true)) {
    // The blog query stands in for "an archive" so loop widgets show real posts (product archives: the products;
    // filter `zadex/theme/preview_query` (array $args, string $type)).
    $zadex_query = (array) apply_filters('zadex/theme/preview_query', ['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => (int) get_option('posts_per_page', 10)], $zadex_type);
    // A local query: the request's main query is left alone; "current query" widgets read it through ThemeData::main_query().
    \Zadex\Theme\Widgets\ThemeData::set_preview_query(new WP_Query($zadex_query));
}
\Zadex\Theme\Layout::open(false, $zadex_classes);
echo '<main id="zadex-main" class="site-main zadex-template__main">';
if (in_array($zadex_type, ['single', 'product'], true)) {
    $zadex_preview = $zadex_tb->preview_post_id($zadex_id);
    $zadex_post = $zadex_preview ? get_post($zadex_preview) : null;
    // The preview post is the current post while the template renders (template tags, third-party code).
    $zadex_html = (string) \Zadex\Frontend\PostData::with($zadex_post, static fn(): string => $zadex_document($zadex_post ? (int) $zadex_post->ID : null));
    \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_html, $zadex_allowed); \Zadex\Frontend\Kses::end();
} else {
    \Zadex\Frontend\Kses::begin(); echo wp_kses($zadex_document(), $zadex_allowed); \Zadex\Frontend\Kses::end();
}
echo '</main>';
\Zadex\Theme\Layout::close();
