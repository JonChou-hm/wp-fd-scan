<?php
/**
 * Render template for Child Author Page Title block
 *
 * @package Author_Website_Templates
 */

if (!defined('ABSPATH')) {
    exit;
}

if (is_tax('book-author')) {
    return;
}

$titleStyle     = isset($attributes['titleStyle']) ? $attributes['titleStyle'] : 'fun';
$badgeText      = isset($attributes['badgeText']) ? $attributes['badgeText'] : 'Biography';
$heading        = isset($attributes['heading']) ? $attributes['heading'] : 'So Nice to Meet You!';
$subHeading     = isset($attributes['subHeading']) ? $attributes['subHeading'] : 'I\'m Danielle Steel, a writer of silly stories and a lover of big adventures.';
$sectionBgColor = isset($attributes['sectionBgColor']) ? $attributes['sectionBgColor'] : '';
$curveColor     = isset($attributes['curveColor']) ? $attributes['curveColor'] : '#FFFDF5';
$headingColor   = isset($attributes['headingColor']) ? $attributes['headingColor'] : '';
$textColor      = isset($attributes['textColor']) ? $attributes['textColor'] : '';
$blockId        = isset($attributes['blockId']) ? $attributes['blockId'] : '';

// Render Dynamic Content based on context
if (is_archive()) {
    $heading = get_the_archive_title();
    $subHeading = get_the_archive_description();
} elseif (is_search()) {
    $heading = sprintf('Search Results for: %s', get_search_query());
    $subHeading = '';
} elseif (is_404()) {
    $heading = __('Page Not Found', 'author-website-templates');
    $subHeading = __('It looks like nothing was found at this location.', 'author-website-templates');
} elseif (is_home() && !is_front_page()) {
    $heading = single_post_title('', false);
    $subHeading = '';
}

// Variant class
$variant_class = 'awt-page-title--fun';
if ($titleStyle === 'elegant') {
    $variant_class = 'awt-page-title--elegant';
} elseif ($titleStyle === 'author-pro') {
    $variant_class = 'awt-page-title--author-pro';
}

// Scoped CSS Custom Properties
$style_vars = '';
if (!empty($sectionBgColor)) {
    $style_vars .= "--awt-page-title-bg: {$sectionBgColor}; ";
}
if (!empty($headingColor)) {
    $style_vars .= "--awt-page-title-heading-color: {$headingColor}; ";
}
if (!empty($textColor)) {
    $style_vars .= "--awt-page-title-text-color: {$textColor}; ";
}

$wrapper_id = !empty($blockId) ? 'id="block-' . esc_attr($blockId) . '"' : '';
?>

<section class="awt-page-title <?php echo esc_attr($variant_class); ?>" <?php echo $wrapper_id; ?> style="<?php echo esc_attr(trim($style_vars)); ?>">
    <!-- Bottom SVG Wave - Only for Fun Style -->
    <?php if ($titleStyle !== 'elegant' && $titleStyle !== 'author-pro'): ?>
        <div class="awt-page-title__wave">
            <svg viewBox="0 0 1440 100" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
                <path d="M0 100H1440V0C1192.5 49.497 919.5 74.497 720 74.497C520.5 74.497 247.5 49.497 0 0V100Z"
                    fill="<?php echo esc_attr($curveColor); ?>" />
            </svg>
        </div>
    <?php endif; ?>

    <div class="awt-page-title__container">
        <div class="awt-page-title__box">
            <!-- Badge - Only for Elegant / Author Pro Style -->
            <?php if (($titleStyle === 'elegant' || $titleStyle === 'author-pro') && !empty($badgeText)): ?>
                <span class="awt-page-title__badge">
                    <?php echo esc_html($badgeText); ?>
                </span>
            <?php endif; ?>

            <?php if (!empty($heading)): ?>
                <h1 class="awt-page-title__heading">
                    <?php echo wp_kses_post($heading); ?>
                </h1>
            <?php endif; ?>

            <?php if (!empty($subHeading)): ?>
                <p class="awt-page-title__subtitle">
                    <?php echo wp_kses_post($subHeading); ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
</section>