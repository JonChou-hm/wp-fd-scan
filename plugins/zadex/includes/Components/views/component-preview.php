<?php
/**
 * A component on its own (T168): the editor canvas page (?zadex=preview: the canvas mount point) or an editor's
 * view of the component (rendered document), centred on a blank page. Served by
 * \Zadex\Components\Components::template_include() for singular `zadex_component` requests.
 */
if (!defined('ABSPATH')) {
    exit;
}
$zadex_id = (int) get_queried_object_id();
$zadex_kind = \Zadex\Components\ComponentPost::kind($zadex_id);
// Stage rules through the style queue (printed by wp_head() in Layout::open()).
wp_register_style('zadex-component-preview', false, [], ZADEX_VERSION);
wp_add_inline_style('zadex-component-preview', '.zadex-component-preview__stage{box-sizing:border-box;max-width:1140px;margin:40px auto;padding:0 20px}.zadex-component-preview #zadex-canvas-root{min-height:120px}');
wp_enqueue_style('zadex-component-preview');
if (!\Zadex\Editor\EditorLoader::is_preview()) {
    \Zadex\Frontend\Styles::document_tree($zadex_id);
}
\Zadex\Theme\Layout::open(true, ['zadex-component-preview', 'zadex-component-preview--' . $zadex_kind]);
echo '<main id="zadex-main" class="zadex-component-preview__stage">';
if (\Zadex\Editor\EditorLoader::is_preview()) {
    echo '<div id="zadex-canvas-root" class="zadex zadex-' . (int) $zadex_id . ' zadex-component-doc" data-zx-doc="' . (int) $zadex_id . '"></div>';
} else {
    \Zadex\Frontend\Kses::begin(); echo wp_kses(\Zadex\Plugin::instance()->frontend->render_post($zadex_id), \Zadex\Frontend\Kses::allowed_html()); \Zadex\Frontend\Kses::end();
}
echo '</main>';
\Zadex\Theme\Layout::close();
