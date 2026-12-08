<?php
/**
 * Server-side rendering for Author Pro Header Block (Pure HTML & BEM SCSS)
 */

// --- ATTRIBUTE EXTRACTION ---
$menu_slug = isset($attributes['menuSlug']) ? $attributes['menuSlug'] : '';
$cta_text = isset($attributes['ctaText']) ? $attributes['ctaText'] : 'Latest Book!';
$cta_url = isset($attributes['ctaUrl']) ? $attributes['ctaUrl'] : '#featured-book';

// Colors
$header_bg_color = !empty($attributes['headerBgColor']) ? $attributes['headerBgColor'] : (!empty($attributes['navBgColor']) ? $attributes['navBgColor'] : '');
$site_title_color = isset($attributes['siteTitleColor']) ? $attributes['siteTitleColor'] : '';
$link_color = isset($attributes['linkColor']) ? $attributes['linkColor'] : '';
$btn_bg_color = isset($attributes['btnBgColor']) ? $attributes['btnBgColor'] : '';
$btn_text_color = isset($attributes['btnTextColor']) ? $attributes['btnTextColor'] : '';
$btn_hover_bg_color = isset($attributes['btnHoverBgColor']) ? $attributes['btnHoverBgColor'] : '';
$btn_hover_text_color = isset($attributes['btnHoverTextColor']) ? $attributes['btnHoverTextColor'] : '';

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : 'header-' . uniqid();
$header_style = !empty($attributes['headerStyle']) ? $attributes['headerStyle'] : 'author-pro';
$is_sticky = isset($attributes['isSticky']) ? (bool) $attributes['isSticky'] : false;

// Logo
$logo_type = isset($attributes['logoType']) ? $attributes['logoType'] : 'custom';
$logo_text = isset($attributes['logoText']) ? $attributes['logoText'] : 'Danielle Steel';
$logo_image_url = isset($attributes['logoImageUrl']) ? $attributes['logoImageUrl'] : '';

// Get menu tree
$menu_tree = function_exists('rswpthemes_awt_get_menu_tree') ? rswpthemes_awt_get_menu_tree($menu_slug) : [];

// --- LOGO LOGIC ---
$logo_content = '';
if ($logo_type === 'image' && !empty($logo_image_url)) {
    $logo_content = sprintf('<img src="%s" alt="%s" class="awt-header__logo" />', esc_url($logo_image_url), esc_attr(get_bloginfo('name')));
} elseif ($logo_type === 'site_title') {
    $logo_content = sprintf('<span class="awt-header__title">%s</span>', esc_html(get_bloginfo('name')));
} else {
    $logo_content = sprintf('<span class="awt-header__title">%s</span>', esc_html($logo_text));
}

// --- MENU ARGUMENTS ---
$desktop_menu_args = [
    'ul_class' => 'awt-header__menu-list',
    'item_class' => 'awt-header__menu-item',
    'link_class' => 'awt-header__menu-link',
    'submenu_ul_class' => 'awt-header__submenu',
    'submenu_item_class' => 'awt-header__submenu-item',
    'submenu_link_class' => 'awt-header__submenu-link'
];

$mobile_menu_args = [
    'container_class' => 'awt-header__mobile-list',
    'link_class' => 'awt-header__mobile-link',
    'summary_class' => 'awt-header__mobile-summary',
    'submenu_border' => ''
];

// Detect Editor Preview
$is_editor_request = defined('REST_REQUEST') && REST_REQUEST === true;

// Build CSS custom properties dynamically
$style_vars = [];
if (!empty($header_bg_color)) {
    $style_vars[] = "--awt-header-bg: {$header_bg_color};";
}
if (!empty($site_title_color)) {
    $style_vars[] = "--awt-header-title-color: {$site_title_color};";
}
if (!empty($link_color)) {
    $style_vars[] = "--awt-header-link-color: {$link_color};";
}
if (!empty($btn_bg_color)) {
    $style_vars[] = "--awt-header-btn-bg: {$btn_bg_color};";
}
if (!empty($btn_text_color)) {
    $style_vars[] = "--awt-header-btn-color: {$btn_text_color};";
}
if (!empty($btn_hover_bg_color)) {
    $style_vars[] = "--awt-header-btn-hover-bg: {$btn_hover_bg_color};";
}
if (!empty($btn_hover_text_color)) {
    $style_vars[] = "--awt-header-btn-hover-color: {$btn_hover_text_color};";
}

$header_classes = [
    'awt-header',
    'awt-header--style-' . sanitize_html_class($header_style),
    'block-' . sanitize_html_class($block_id)
];

if ($is_sticky && !$is_editor_request) {
    $header_classes[] = 'awt-header--sticky';
}

$wrapper_style = implode(' ', $style_vars);

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => implode(' ', $header_classes),
    'style' => !empty($wrapper_style) ? $wrapper_style : null,
]);

$show_cta = isset($attributes['showCta']) ? (bool) $attributes['showCta'] : true;
$show_cta = $show_cta && !empty($cta_text) && !empty($cta_url);
$show_mini_cart = isset($attributes['showMiniCart']) ? (bool) $attributes['showMiniCart'] : false;

// --- WOOCOMMERCE MINI CART ---
$mini_cart_html = '';
if ($show_mini_cart && class_exists('WooCommerce')) {
    $cart_count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
    $mini_cart_html = sprintf(
        '<a href="%s" class="awt-header__cart" title="%s">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" />
            </svg>
            <span class="awt-header__cart-badge">%d</span>
        </a>',
        esc_url(wc_get_cart_url()),
        esc_attr__('View Cart', 'author-website-templates'),
        $cart_count
    );
}

// Right alignment for nav when no CTA / Cart
$nav_align_class = (!$show_cta && empty($mini_cart_html)) ? 'awt-header__nav--align-right' : '';
?>

<nav <?php echo $wrapper_attributes; ?>>
    <div class="awt-header__inner">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="awt-header__brand">
            <?php echo $logo_content; ?>
        </a>

        <div class="awt-header__nav <?php echo esc_attr($nav_align_class); ?>">
            <?php
            if (function_exists('rswpthemes_awt_render_desktop_menu')) {
                echo rswpthemes_awt_render_desktop_menu($menu_tree, $desktop_menu_args);
            }
            ?>
        </div>

        <div class="awt-header__actions">
            <?php if (!empty($mini_cart_html)): ?>
                <?php echo $mini_cart_html; ?>
            <?php endif; ?>

            <?php if ($show_cta): ?>
                <a href="<?php echo esc_url($cta_url); ?>" class="awt-btn awt-header__btn">
                    <?php echo esc_html($cta_text); ?>
                </a>
            <?php endif; ?>

            <button
                id="mobile-menu-btn-<?php echo esc_attr($block_id); ?>"
                type="button"
                aria-expanded="false"
                aria-controls="mobile-menu-<?php echo esc_attr($block_id); ?>"
                class="awt-header__toggle"
                aria-label="<?php esc_attr_e('Toggle navigation menu', 'author-website-templates'); ?>"
            >
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16m-7 6h7"></path>
                </svg>
            </button>
        </div>
    </div>

    <div id="mobile-menu-<?php echo esc_attr($block_id); ?>" class="awt-header__mobile-menu">
        <?php
        if (function_exists('rswpthemes_awt_render_mobile_menu')) {
            echo rswpthemes_awt_render_mobile_menu($menu_tree, $mobile_menu_args);
        }
        ?>

        <?php if (!empty($mini_cart_html) || $show_cta): ?>
            <div class="awt-header__mobile-actions">
                <?php if (!empty($mini_cart_html)): ?>
                    <div class="awt-flex awt-flex--align-center">
                        <span><?php esc_html_e('Cart:', 'author-website-templates'); ?></span>
                        <?php echo $mini_cart_html; ?>
                    </div>
                <?php endif; ?>

                <?php if ($show_cta): ?>
                    <a href="<?php echo esc_url($cta_url); ?>" class="awt-btn awt-header__btn">
                        <?php echo esc_html($cta_text); ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</nav>