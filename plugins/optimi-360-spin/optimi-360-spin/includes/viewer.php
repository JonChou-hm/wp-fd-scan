<?php
/**
 * The 360 on the product page: ONE renderer, optimi_360_spin_viewer_html(),
 * for the classic gallery's 2nd slide, the block and the shortcode (and the
 * metabox preview). woo-product-page-360 3 and 4; viewer DOM: its
 * references/viewer.md 1.
 *
 * The viewer's script and style are assets/viewer.js and assets/viewer.css
 * (written apart from this file). They are loaded only when a viewer is
 * printed, in the footer, never on every page. Their contract with this
 * file is the markup below and ONE data attribute on the root,
 * `data-optimi-360-spin`, holding JSON:
 *
 *   { "base": "<folder URL>/", "n": 72, "poster": 5, "front": 0, "w": 960, "h": 960, "label": "<product name>" }
 *
 * Frame k is base + sprintf('%04d.webp', k). Every word the viewer shows is
 * translated here, in the visited page's language: in the markup, and the
 * few the script draws itself in window.optimi360SpinI18n, printed once. Nothing on the shopper's device talks to Optimi:
 * the frames are this website's own files.
 *
 * Never rendered for a draft, private, pending, future or password-protected
 * product, nor for a product hidden from the catalogue when it is not the
 * page's own product; a logged-in editor's preview is the one exception.
 * Without the plugin nothing remains: the hooks are gone and the block is
 * dynamic (it saves no HTML). A shortcode left in a page shows as text; the
 * plugin's page says so.
 */

defined('ABSPATH') || exit;

function optimi_360_spin_viewer_hooks(): void
{
    // The product-page hooks follow the owner's placement (includes/placement.php): none until one is chosen.
    optimi_360_spin_placement_hooks();
    add_action('init', 'optimi_360_spin_register_viewer');
    add_shortcode('optimi_360_spin', 'optimi_360_spin_shortcode');
}

/** The script and style handles, registered when the files exist (another part of the build writes them). */
function optimi_360_spin_register_viewer(): void
{
    if (is_file(OPTIMI_360_SPIN_DIR . 'assets/viewer.js')) {
        wp_register_script('optimi-360-spin-viewer', plugins_url('assets/viewer.js', OPTIMI_360_SPIN_FILE), [],
            optimi_360_spin_asset_version('assets/viewer.js'), ['in_footer' => true, 'strategy' => 'defer']);
    }
    if (is_file(OPTIMI_360_SPIN_DIR . 'assets/viewer.css')) {
        wp_register_style('optimi-360-spin-viewer', plugins_url('assets/viewer.css', OPTIMI_360_SPIN_FILE), [],
            optimi_360_spin_asset_version('assets/viewer.css'));
    }
    if (function_exists('register_block_type') && is_file(OPTIMI_360_SPIN_DIR . 'blocks/viewer/block.json')) {
        register_block_type(OPTIMI_360_SPIN_DIR . 'blocks/viewer', ['render_callback' => 'optimi_360_spin_block_render']);
    }
}

/** Load the viewer's files: only now, because a viewer is on this page. */
function optimi_360_spin_viewer_enqueue(): void
{
    static $words = false;
    if (wp_script_is('optimi-360-spin-viewer', 'registered')) {
        wp_enqueue_script('optimi-360-spin-viewer');
        if (!$words) {
            // The viewer's words, once per page, in the visited page's language (window.optimi360SpinI18n).
            $words = true;
            wp_add_inline_script('optimi-360-spin-viewer', 'window.optimi360SpinI18n = ' . wp_json_encode([
                'drag'    => __('Drag to rotate', 'optimi-360-spin'),
                'swipe'   => __('Swipe to rotate', 'optimi-360-spin'),
                // A phone: a tap on the gallery's 360 opens the full-screen view, where it turns (D5).
                'tap'     => __('Tap to open the 360° view', 'optimi-360-spin'),
                'loading' => __('Loading the 360° view…', 'optimi-360-spin'),
                // The slider's description (aria-describedby); its name is "360° view of <product>".
                'help'    => __('Drag, or use the left and right arrow keys, to rotate. Enter opens the full-screen view.', 'optimi-360-spin'),
                'helpModal' => __('Drag, or use the left and right arrow keys, to rotate.', 'optimi-360-spin'),
                // Only what is known (walk W3): the front photo at 0°, the back photo at 180°, plain degrees between. The
                // front photo of a sneaker is its side profile, so "Left side" at 255° named the heel wrongly.
                'front'   => __('Front photo', 'optimi-360-spin'),
                'back'    => __('Back photo', 'optimi-360-spin'),
                /* translators: %s: an angle in degrees, "255" */
                'turned'  => __('Turned %s°', 'optimi-360-spin'),
                'product' => __('this product', 'optimi-360-spin'),
                'dialog'  => __('360° view', 'optimi-360-spin'),
                /* translators: %s: the product's name */
                'dialogOf' => __('360° view of %s', 'optimi-360-spin'),
                /* translators: 1: "Front photo" or "Back photo", 2: the angle in degrees */
                'at'      => __('%1$s, %2$s°', 'optimi-360-spin'),
                'close'   => __('Close', 'optimi-360-spin'),
            ]) . ';', 'before');
        }
    }
    if (wp_style_is('optimi-360-spin-viewer', 'registered')) {
        wp_enqueue_style('optimi-360-spin-viewer');
        static $look = false;
        $css = optimi_360_spin_look_css();
        if (!$look && $css !== '') {
            // The owner's look (includes/look.php), once per page, as custom properties on our own classes.
            $look = true;
            wp_add_inline_style('optimi-360-spin-viewer', wp_strip_all_tags($css));
        }
    }
}

/**
 * May a shopper see this product's spin here? $own: the product is the
 * page's own (the gallery, a block in the Single Product template).
 */
function optimi_360_spin_visible(WC_Product $product, bool $own): bool
{
    $post = get_post($product->get_id());
    if (!$post instanceof WP_Post) {
        return false;
    }
    if (current_user_can('edit_product', $product->get_id()) && (is_preview() || is_admin())) {
        return true;   // an editor's preview
    }
    if ($product->get_status() !== 'publish' || !empty($post->post_password)) {
        return false;  // a password-protected product shows nothing, even after the password (its frames are public files)
    }

    return $own || $product->get_catalog_visibility() !== 'hidden';
}

/**
 * The one renderer. $context: slide | details | below | block | widget |
 * shortcode | preview (placement.php names the places).
 * $overrides for the preview: ['path' => rel, 'viewer' => [...]] of a result
 * not yet in use (only for someone who may edit the product).
 * Answers '' whenever anything is missing: never an error box.
 */
function optimi_360_spin_viewer_html(int $productId, string $context, array $overrides = []): string
{
    static $shown = [];   // product ids already shown as the page's own 360 (slide or block)
    $own     = true;      // the page's own product; set below for a shortcode

    $spinId  = optimi_360_spin_spin_product($productId);
    $product = $spinId > 0 ? wc_get_product($spinId) : null;
    if (!$product instanceof WC_Product) {
        return '';
    }
    // One own 360 per product per page: a block theme can print the classic gallery (and its slide hook) and the
    // block on one page (security L7). The shortcode is a placement the owner chose, so it always renders.
    $placed = ['slide', 'details', 'below', 'block', 'widget'];
    if (in_array($context, $placed, true) && isset($shown[$spinId])) {
        return '';
    }
    if ($context === 'preview') {
        if (!current_user_can('edit_product', $spinId)) {
            return '';
        }
        $path   = (string) ($overrides['path'] ?? '');
        $viewer = is_array($overrides['viewer'] ?? null) ? $overrides['viewer'] : null;
    } else {
        $own = in_array($context, $placed, true) || (is_singular('product') && (int) get_queried_object_id() === $spinId);
        if (!optimi_360_spin_visible($product, $own)) {
            return '';
        }
        $live = optimi_360_spin_live($spinId);   // $own stays set for the caption below
        if ($live === null || empty($live['shown'])) {
            return '';
        }
        $path   = (string) $live['path'];
        $viewer = $live['viewer'];
    }
    if (!is_array($viewer) || !optimi_360_spin_rel_ok($path) || !is_dir(optimi_360_spin_abs($path))) {
        return '';
    }

    $n      = max(1, (int) ($viewer['n'] ?? OPTIMI_360_SPIN_FRAMES));
    $poster = max(0, min($n - 1, (int) ($viewer['poster'] ?? 0)));
    $w      = max(1, (int) ($viewer['w'] ?? 960));
    $h      = max(1, (int) ($viewer['h'] ?? 960));
    $base   = optimi_360_spin_frames_url() . '/' . $path . '/';
    $src    = $base . optimi_360_spin_frame_name($poster);
    // The name as plain text for alt and aria-label (security L4): "Tom &amp; Jerry <b>tee</b>" -> "Tom & Jerry tee", escaped below.
    $name   = trim(wp_strip_all_tags(html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $config = ['base' => $base, 'n' => $n, 'poster' => $poster, 'front' => max(0, min($n - 1, (int) ($viewer['front'] ?? 0))), 'w' => $w, 'h' => $h, 'label' => $name];
    /* translators: %s: the product's name */
    $alt    = sprintf(__('360° view of %s', 'optimi-360-spin'), $name);
    $id     = wp_unique_id('optimi-360-spin-');
    $note   = optimi_360_spin_settings()['note'];
    $credit = optimi_360_spin_settings()['credit'];

    if (in_array($context, $placed, true)) {
        $shown[$spinId] = true;
    }
    if (!doing_filter('woocommerce_available_variation')) {
        optimi_360_spin_viewer_enqueue();
    }

    $html  = '<div class="optimi-360-spin-viewer optimi-360-spin-viewer--' . esc_attr($context) . '" id="' . esc_attr($id) . '"'
        . ' data-optimi-360-spin="' . esc_attr((string) wp_json_encode($config)) . '"'
        . ' style="aspect-ratio:' . (int) $w . '/' . (int) $h . '">';
    $html .= '<img class="optimi-360-spin__poster skip-lazy" src="' . esc_url($src) . '" width="' . (int) $w . '" height="' . (int) $h . '"'
        . ' decoding="async" loading="lazy" alt="' . esc_attr($alt) . '"'
        . ' data-src="' . esc_url($src) . '" data-large_image="' . esc_url($src) . '"'
        . ' data-large_image_width="' . (int) $w . '" data-large_image_height="' . (int) $h . '">';
    $html .= '<div class="optimi-360-spin__stage" hidden><canvas class="optimi-360-spin__canvas" aria-hidden="true"></canvas></div>';
    // The "360°" chip: a visual cue only (the stage is the control); the script draws the icons and shows it.
    $html .= '<span class="optimi-360-spin__chip" aria-hidden="true" hidden>360°</span>';
    $html .= '<div class="optimi-360-spin__controls" hidden>'
        . '<button type="button" class="optimi-360-spin__rotate-left">' . esc_html__('Rotate left', 'optimi-360-spin') . '</button>'
        . '<button type="button" class="optimi-360-spin__rotate-right">' . esc_html__('Rotate right', 'optimi-360-spin') . '</button>'
        . '<button type="button" class="optimi-360-spin__enlarge">' . esc_html__('Enlarge 360° view', 'optimi-360-spin') . '</button>'
        . '</div>';
    if ($note) {
        /* translators: the note under the 360° view on the product page, read by shoppers */
        $html .= '<p class="optimi-360-spin__note">' . esc_html__('360° view created from this product\'s photos', 'optimi-360-spin') . '</p>';
    }
    $html .= '<span class="optimi-360-spin__live screen-reader-text" aria-live="polite"></span>';
    $html .= '</div>';
    if ($credit) {
        // The opt-in credit line (Settings; off by default, wordpress.org guideline 10): plain text, no link.
        /* translators: the opt-in line under the 360° view on the product page, read by shoppers */
        $html .= '<p class="optimi-360-spin__credit">' . esc_html__('360 by Optimi', 'optimi-360-spin') . '</p>';
    }
    if ($context === 'shortcode' && !$own) {
        // Away from the product's own page the 360 says which product it is, with a way to it (walk W3).
        $url = get_permalink($spinId);
        if (is_string($url) && $url !== '') {
            $html .= '<p class="optimi-360-spin__caption"><a href="' . esc_url($url) . '">' . esc_html($name) . '</a></p>';
        }
    }

    if ($context === 'slide') {
        // A direct child of .woocommerce-product-gallery__wrapper, as WooCommerce's gallery script expects;
        // no <a> around the poster, so the activating tap never opens the lightbox.
        $html = '<div class="woocommerce-product-gallery__image optimi-360-spin-slide" data-thumb="' . esc_url($src) . '"'
            . ' data-thumb-alt="' . esc_attr($alt) . '" data-thumb-srcset="">' . $html . '</div>';
    }

    return $html;
}

/** Placement A: the 2nd image of the classic gallery (woocommerce_product_thumbnails at 19, before WooCommerce's own at 20). */
function optimi_360_spin_gallery_slide(): void
{
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }
    echo wp_kses(optimi_360_spin_viewer_html($product->get_id(), 'slide'), optimi_360_spin_kses_allowed());
}

/** [optimi_360_spin] on a product page, or [optimi_360_spin id="123"] anywhere. */
function optimi_360_spin_shortcode($atts): string
{
    $atts = shortcode_atts(['id' => 0], is_array($atts) ? $atts : [], 'optimi_360_spin');
    $id   = absint($atts['id']);
    if ($id === 0) {
        global $product;
        $id = $product instanceof WC_Product ? $product->get_id() : (is_singular('product') ? (int) get_queried_object_id() : 0);
    }

    return $id > 0 ? optimi_360_spin_viewer_html($id, 'shortcode') : '';
}

/** The block optimi-360-spin/viewer: the context's product (Single Product, Query Loop), or the one it names. */
function optimi_360_spin_block_render($attributes, $content = '', $block = null): string
{
    $id  = absint(is_array($attributes) ? ($attributes['productId'] ?? 0) : 0);
    $own = false;
    if ($id === 0 && $block instanceof WP_Block && ($block->context['postType'] ?? '') === 'product') {
        $id  = absint($block->context['postId'] ?? 0);
        $own = true;
    }
    if ($id === 0 && is_singular('product')) {
        $id  = (int) get_queried_object_id();
        $own = true;
    }
    if ($id === 0) {
        return '';
    }
    $html = optimi_360_spin_viewer_html($id, $own ? 'block' : 'shortcode');

    return $html === '' ? '' : '<div ' . get_block_wrapper_attributes(['class' => 'optimi-360-spin-block']) . '>' . $html . '</div>';
}
