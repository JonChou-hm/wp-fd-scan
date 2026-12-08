<?php
/**
 * Footer Block - Server-Side Render
 * Template: Child Author
 * 
 * @package Author_Website_Templates
 */

if (!defined('ABSPATH')) {
    exit;
}

// Extract attributes
$logo_text      = isset($attributes['logoText']) ? $attributes['logoText'] : 'Danielle Steel';
$menu1_slug     = isset($attributes['menu1Slug']) ? sanitize_text_field($attributes['menu1Slug']) : '';
$menu1_title    = isset($attributes['menu1Title']) ? $attributes['menu1Title'] : __('Explore', 'author-website-templates');
$menu2_slug     = isset($attributes['menu2Slug']) ? sanitize_text_field($attributes['menu2Slug']) : '';
$menu2_title    = isset($attributes['menu2Title']) ? $attributes['menu2Title'] : __('Say Hello!', 'author-website-templates');
$copyright_text = isset($attributes['copyrightText']) ? $attributes['copyrightText'] : __('All the fun reserved.', 'author-website-templates');
$footer_style   = isset($attributes['footerStyle']) ? sanitize_text_field($attributes['footerStyle']) : 'fun';
$bio_text       = isset($attributes['bioText']) ? $attributes['bioText'] : '';

$logo_type      = isset($attributes['logoType']) ? sanitize_text_field($attributes['logoType']) : 'custom';
$logo_image_url = isset($attributes['logoImageUrl']) ? esc_url($attributes['logoImageUrl']) : '';

$show_curve     = isset($attributes['showCurve']) ? (bool) $attributes['showCurve'] : true;
$curve_color    = isset($attributes['curveColor']) ? sanitize_hex_color($attributes['curveColor']) : '#FFF8E7';

$is_elegant     = $footer_style === 'elegant';

// Default Colors based on Style
$default_bg      = $is_elegant ? '#1e293b' : '#264653';
$default_text    = $is_elegant ? '#94a3b8' : '#FFFDF5';
$default_heading = $is_elegant ? '#FFFFFF' : '#FFD166';

// User Overrides
$footer_bg_color          = isset($attributes['footerBgColor']) && !empty($attributes['footerBgColor']) ? sanitize_hex_color($attributes['footerBgColor']) : $default_bg;
$text_color               = isset($attributes['textColor']) && !empty($attributes['textColor']) ? sanitize_hex_color($attributes['textColor']) : $default_text;
$heading_color            = isset($attributes['headingColor']) && !empty($attributes['headingColor']) ? sanitize_hex_color($attributes['headingColor']) : $default_heading;
$footer_title_color       = isset($attributes['footerTitleColor']) ? sanitize_hex_color($attributes['footerTitleColor']) : '';
$footer_title_hover_color = isset($attributes['footerTitleHoverColor']) ? sanitize_hex_color($attributes['footerTitleHoverColor']) : '';
$social_icon_color        = isset($attributes['socialIconColor']) ? sanitize_hex_color($attributes['socialIconColor']) : '';
$social_icon_hover_color  = isset($attributes['socialIconHoverColor']) ? sanitize_hex_color($attributes['socialIconHoverColor']) : '';

$block_id = isset($attributes['blockId']) ? sanitize_text_field($attributes['blockId']) : 'awt-footer-' . wp_rand();

// Fetch menu items
$menu1_items = !empty($menu1_slug) ? wp_get_nav_menu_items($menu1_slug) : [];
$menu2_items = !empty($menu2_slug) ? wp_get_nav_menu_items($menu2_slug) : [];
$current_year = date('Y');

// Determine Logo Content
$logo_content = '';
if ($logo_type === 'image' && !empty($logo_image_url)) {
    $logo_content = sprintf(
        '<img src="%s" alt="%s" class="awt-child-footer__logo-img" />',
        esc_url($logo_image_url),
        esc_attr($logo_text)
    );
} elseif ($logo_type === 'site_title') {
    $logo_content = esc_html(get_bloginfo('name'));
} else {
    $logo_content = esc_html($logo_text);
}

// CSS Variables for dynamic styling
$styles = [
    '--awt-footer-bg: ' . $footer_bg_color,
    '--awt-footer-text: ' . $text_color,
    '--awt-footer-heading: ' . $heading_color,
];
if (!empty($footer_title_color)) {
    $styles[] = '--awt-footer-title-color: ' . $footer_title_color;
}
if (!empty($footer_title_hover_color)) {
    $styles[] = '--awt-footer-title-hover: ' . $footer_title_hover_color;
}
if (!empty($social_icon_color)) {
    $styles[] = '--awt-footer-social-color: ' . $social_icon_color;
}
if (!empty($social_icon_hover_color)) {
    $styles[] = '--awt-footer-social-hover: ' . $social_icon_hover_color;
}
if (!empty($curve_color)) {
    $styles[] = '--awt-footer-curve-color: ' . $curve_color;
}

$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';

// Get Social Icons
$social_icons_html = '';
if (function_exists('rswpthemes_awt_get_social_icons')) {
    $social_icons_html = rswpthemes_awt_get_social_icons($footer_style, [
        'color' => $social_icon_color,
    ]);
}

$root_classes = 'awt-child-footer awt-child-footer--' . sanitize_html_class($footer_style);
?>

<footer id="<?php echo esc_attr($block_id); ?>" class="<?php echo esc_attr($root_classes); ?>"<?php echo $inline_style; ?>>
    
    <?php if (!$is_elegant && $show_curve): ?>
        <div class="awt-child-footer__curve">
            <svg viewBox="0 0 1440 100" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
                <path d="M0 0H1440V100C1192.5 50.503 919.5 25.503 720 25.503C520.5 25.503 247.5 50.503 0 100V0Z"
                    fill="var(--awt-footer-curve-color)" />
            </svg>
        </div>
    <?php endif; ?>

    <div class="awt-child-footer__container">
        <div class="awt-child-footer__grid">
            
            <!-- Column 1: Brand, Bio, Socials -->
            <div class="awt-child-footer__brand">
                <a href="<?php echo esc_url(home_url('/')); ?>" class="awt-child-footer__logo">
                    <?php echo $logo_content; ?>
                </a>

                <?php if ($is_elegant && !empty($bio_text)): ?>
                    <p class="awt-child-footer__bio">
                        <?php echo wp_kses_post($bio_text); ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($social_icons_html)): ?>
                    <div class="awt-child-footer__socials">
                        <?php echo $social_icons_html; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Column 2: Navigation Menu 1 -->
            <div class="awt-child-footer__links-col">
                <h5 class="awt-child-footer__nav-title"><?php echo esc_html($menu1_title); ?></h5>
                <?php if (!empty($menu1_items)): ?>
                    <ul class="awt-child-footer__menu">
                        <?php foreach ($menu1_items as $item): ?>
                            <li class="awt-child-footer__menu-item">
                                <a href="<?php echo esc_url($item->url); ?>" class="awt-child-footer__menu-link">
                                    <?php echo esc_html($item->title); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Column 3: Navigation Menu 2 -->
            <div class="awt-child-footer__links-col">
                <h5 class="awt-child-footer__nav-title"><?php echo esc_html($menu2_title); ?></h5>
                <?php if (!empty($menu2_items)): ?>
                    <ul class="awt-child-footer__menu">
                        <?php foreach ($menu2_items as $item): ?>
                            <li class="awt-child-footer__menu-item">
                                <a href="<?php echo esc_url($item->url); ?>" class="awt-child-footer__menu-link">
                                    <?php echo esc_html($item->title); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

        </div>

        <div class="awt-child-footer__bottom">
            <p class="awt-child-footer__copy">
                &copy; <?php echo esc_html($current_year); ?> <?php echo esc_html($logo_text); ?>. <?php echo esc_html($copyright_text); ?>
            </p>
        </div>
    </div>
</footer>