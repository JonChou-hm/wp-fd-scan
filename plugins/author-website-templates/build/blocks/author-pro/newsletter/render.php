<?php
/**
 * Server-side rendering for Newsletter [Author Pro] Block (Pure HTML & BEM SCSS)
 *
 * @package Author_Website_Templates
 * @var array $attributes Block attributes.
 * @var string $content Block content.
 * @var WP_Block $block Block instance.
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
$heading = isset($attributes['heading']) ? $attributes['heading'] : 'Join 1 Million+ Readers';
$description = isset($attributes['description']) ? $attributes['description'] : '';
$disclaimer = isset($attributes['disclaimer']) ? $attributes['disclaimer'] : '';
$button_text = isset($attributes['buttonText']) ? $attributes['buttonText'] : 'Sign Up Free';
$button_url = isset($attributes['buttonUrl']) ? $attributes['buttonUrl'] : '#';
$placeholder_text = isset($attributes['placeholderText']) ? $attributes['placeholderText'] : 'Your email address';
$use_shortcode = !empty($attributes['useShortcode']);
$custom_shortcode = isset($attributes['customShortcode']) ? $attributes['customShortcode'] : '';

$section_bg_color = !empty($attributes['sectionBgColor']) ? $attributes['sectionBgColor'] : '';
$heading_color = !empty($attributes['headingColor']) ? $attributes['headingColor'] : '';
$text_color = !empty($attributes['textColor']) ? $attributes['textColor'] : '';
$input_bg_color = !empty($attributes['inputBgColor']) ? $attributes['inputBgColor'] : '';
$btn_bg_color = !empty($attributes['btnBgColor']) ? $attributes['btnBgColor'] : '';
$btn_text_color = !empty($attributes['btnTextColor']) ? $attributes['btnTextColor'] : '';
$btn_hover_bg_color = !empty($attributes['btnHoverBgColor']) ? $attributes['btnHoverBgColor'] : '';
$btn_hover_text_color = !empty($attributes['btnHoverTextColor']) ? $attributes['btnHoverTextColor'] : '';

$style_vars = [];
if (!empty($section_bg_color)) {
    $style_vars[] = "--awt-newsletter-bg: {$section_bg_color};";
}
if (!empty($heading_color)) {
    $style_vars[] = "--awt-newsletter-heading: {$heading_color};";
}
if (!empty($text_color)) {
    $style_vars[] = "--awt-newsletter-text: {$text_color};";
}
if (!empty($input_bg_color)) {
    $style_vars[] = "--awt-newsletter-input-bg: {$input_bg_color};";
}
if (!empty($btn_bg_color)) {
    $style_vars[] = "--awt-newsletter-btn-bg: {$btn_bg_color};";
}
if (!empty($btn_text_color)) {
    $style_vars[] = "--awt-newsletter-btn-text: {$btn_text_color};";
}
if (!empty($btn_hover_bg_color)) {
    $style_vars[] = "--awt-newsletter-btn-hover-bg: {$btn_hover_bg_color};";
}
if (!empty($btn_hover_text_color)) {
    $style_vars[] = "--awt-newsletter-btn-hover-text: {$btn_hover_text_color};";
}

$wrapper_args = [
    'class' => 'awt-newsletter',
    'id'    => !empty($block_id) ? 'block-' . sanitize_html_class($block_id) : 'newsletter',
    'style' => implode(' ', $style_vars),
];

$wrapper_attributes = get_block_wrapper_attributes($wrapper_args);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-newsletter__container">
        <div class="awt-newsletter__icon-wrap">
            <svg class="awt-newsletter__icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true">
                <path d="M568.4 37.7C578.2 34.2 589 36.7 596.4 44C603.8 51.3 606.2 62.2 602.7 72L424.7 568.9C419.7 582.8 406.6 592 391.9 592C377.7 592 364.9 583.4 359.6 570.3L295.4 412.3C290.9 401.3 292.9 388.7 300.6 379.7L395.1 267.3C400.2 261.2 399.8 252.3 394.2 246.7C388.6 241.1 379.6 240.7 373.6 245.8L261.2 340.1C252.1 347.7 239.6 349.7 228.6 345.3L70.1 280.8C57 275.5 48.4 262.7 48.4 248.5C48.4 233.8 57.6 220.7 71.5 215.7L568.4 37.7z" />
            </svg>
        </div>

        <?php if (!empty($heading)): ?>
            <h2 class="awt-newsletter__title">
                <?php echo wp_kses_post($heading); ?>
            </h2>
        <?php endif; ?>

        <?php if (!empty($description)): ?>
            <p class="awt-newsletter__description">
                <?php echo wp_kses_post($description); ?>
            </p>
        <?php endif; ?>

        <?php if ($use_shortcode && !empty($custom_shortcode)): ?>
            <div class="awt-newsletter__shortcode-wrap">
                <?php echo do_shortcode($custom_shortcode); ?>
            </div>
        <?php else: ?>
            <form class="awt-newsletter__form" onsubmit="return false;">
                <div class="awt-newsletter__input-group">
                    <input
                        type="email"
                        placeholder="<?php echo esc_attr($placeholder_text); ?>"
                        class="awt-newsletter__input"
                    />
                    <?php if (!empty($button_url) && $button_url !== '#'): ?>
                        <a href="<?php echo esc_url($button_url); ?>" class="awt-newsletter__submit-btn">
                            <?php echo esc_html($button_text); ?>
                        </a>
                    <?php else: ?>
                        <button type="submit" class="awt-newsletter__submit-btn">
                            <?php echo esc_html($button_text); ?>
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>

        <?php if (!empty($disclaimer)): ?>
            <p class="awt-newsletter__disclaimer">
                <?php echo wp_kses_post($disclaimer); ?>
            </p>
        <?php endif; ?>
    </div>
</section>
