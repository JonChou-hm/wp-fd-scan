<?php
/**
 * Server-side rendering for Child Author Header Block
 */

if (!defined('ABSPATH')) {
    exit;
}

$menu_slug = isset($attributes['menuSlug']) ? $attributes['menuSlug'] : '';
$cta_text  = isset($attributes['ctaText']) ? $attributes['ctaText'] : 'Latest Book!';
$cta_url   = isset($attributes['ctaUrl']) ? $attributes['ctaUrl'] : '#featured-book';

// Colors
$header_bg_color     = isset($attributes['headerBgColor']) && !empty($attributes['headerBgColor']) ? $attributes['headerBgColor'] : (isset($attributes['navBgColor']) ? $attributes['navBgColor'] : '');
$site_title_color    = isset($attributes['siteTitleColor']) ? $attributes['siteTitleColor'] : '';
$link_color          = isset($attributes['linkColor']) ? $attributes['linkColor'] : '';
$btn_bg_color        = isset($attributes['btnBgColor']) ? $attributes['btnBgColor'] : '';
$btn_text_color      = isset($attributes['btnTextColor']) ? $attributes['btnTextColor'] : '';
$btn_hover_bg_color  = isset($attributes['btnHoverBgColor']) ? $attributes['btnHoverBgColor'] : '';
$btn_hover_text_color= isset($attributes['btnHoverTextColor']) ? $attributes['btnHoverTextColor'] : '';

$block_id     = isset($attributes['blockId']) ? $attributes['blockId'] : 'header-' . uniqid();
$header_style = isset($attributes['headerStyle']) ? $attributes['headerStyle'] : 'fun';

// Logo
$logo_type      = isset($attributes['logoType']) ? $attributes['logoType'] : 'custom';
$logo_text      = isset($attributes['logoText']) ? $attributes['logoText'] : 'Danielle Steel';
$logo_image_url = isset($attributes['logoImageUrl']) ? $attributes['logoImageUrl'] : '';

if (function_exists('rswpthemes_awt_get_menu_tree')) {
    $menu_tree = rswpthemes_awt_get_menu_tree($menu_slug);
} else {
    $menu_tree = [];
}

$is_elegant = $header_style === 'elegant';
$variant_class = $is_elegant ? 'awt-child-header--elegant' : 'awt-child-header--fun';

// --- LOGO CONTENT ---
$logo_content = '';
if ($logo_type === 'image' && !empty($logo_image_url)) {
    $logo_content = sprintf('<img src="%s" alt="%s" class="awt-child-header__logo-img" />', esc_url($logo_image_url), esc_attr(get_bloginfo('name')));
} elseif ($logo_type === 'site_title') {
    $logo_content = sprintf('<span class="awt-child-header__logo">%s</span>', esc_html(get_bloginfo('name')));
} else {
    $logo_content = sprintf('<span class="awt-child-header__logo">%s</span>', esc_html($logo_text));
}

// Scoped CSS Custom Properties
$style_vars = '';
if (!empty($header_bg_color)) {
    $style_vars .= "--awt-header-bg: {$header_bg_color}; ";
}
if (!empty($site_title_color)) {
    $style_vars .= "--awt-header-title-color: {$site_title_color}; ";
}
if (!empty($link_color)) {
    $style_vars .= "--awt-header-link-color: {$link_color}; ";
}
if (!empty($btn_bg_color)) {
    $style_vars .= "--awt-header-btn-bg: {$btn_bg_color}; ";
}
if (!empty($btn_text_color)) {
    $style_vars .= "--awt-header-btn-text: {$btn_text_color}; ";
}
if (!empty($btn_hover_bg_color)) {
    $style_vars .= "--awt-header-btn-hover-bg: {$btn_hover_bg_color}; ";
}
if (!empty($btn_hover_text_color)) {
    $style_vars .= "--awt-header-btn-hover-text: {$btn_hover_text_color}; ";
}

$show_cta = !empty($cta_text) && !empty($cta_url);

// --- MENU RENDERING ---
$desktop_menu_html = '';
if (function_exists('rswpthemes_awt_render_desktop_menu')) {
    $desktop_menu_html = rswpthemes_awt_render_desktop_menu($menu_tree, [
        'ul_class'           => 'awt-child-header__menu-list awt-header__menu-list',
        'item_class'         => 'awt-header__menu-item',
        'link_class'         => 'awt-header__menu-link',
        'submenu_ul_class'   => 'awt-header__submenu',
        'submenu_item_class' => 'awt-header__submenu-item',
        'submenu_link_class' => 'awt-header__submenu-link',
    ]);
}

$default_link_color = $is_elegant ? '#1e293b' : '#264653';
$mobile_link_color  = !empty($link_color) ? $link_color : $default_link_color;
?>

<header class="awt-child-header <?php echo esc_attr($variant_class); ?> block-<?php echo esc_attr($block_id); ?>" style="<?php echo esc_attr(trim($style_vars)); ?>">
    <div class="awt-child-header__container">
        <div class="awt-child-header__inner">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="awt-child-header__brand">
                <?php echo $logo_content; ?>
            </a>

            <nav class="awt-child-header__nav">
                <?php echo $desktop_menu_html; ?>
            </nav>

            <div class="awt-child-header__actions">
                <?php if ($show_cta): ?>
                    <a href="<?php echo esc_url($cta_url); ?>" class="awt-child-header__cta">
                        <?php echo esc_html($cta_text); ?>
                    </a>
                <?php endif; ?>

                <button class="awt-child-header__toggle" aria-expanded="false" aria-label="<?php esc_attr_e('Toggle Menu', 'author-website-templates'); ?>">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16m-7 6h7"></path>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div class="awt-child-header__mobile-menu">
        <?php
        if (function_exists('rswpthemes_awt_render_mobile_menu')) {
            echo rswpthemes_awt_render_mobile_menu($menu_tree, $mobile_link_color);
        }
        ?>

        <?php if ($show_cta): ?>
            <div class="awt-child-header__mobile-cta">
                <a href="<?php echo esc_url($cta_url); ?>" class="awt-child-header__cta" style="display: block;">
                    <?php echo esc_html($cta_text); ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</header>