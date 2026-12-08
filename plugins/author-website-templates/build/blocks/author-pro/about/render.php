<?php
/**
 * Server-side rendering for About [Author Pro] Block (Pure HTML & BEM SCSS)
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'author-pro-about-' . uniqid();
}
$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$badge_text = isset($attributes['badgeText']) ? $attributes['badgeText'] : 'The Author';
$title = isset($attributes['title']) ? $attributes['title'] : "Crafting Stories That Matter";
$description = isset($attributes['description']) ? $attributes['description'] : '';
$author_image_url = isset($attributes['authorImageUrl']) ? $attributes['authorImageUrl'] : '';
$author_image_alt = isset($attributes['authorImageAlt']) ? $attributes['authorImageAlt'] : 'Author';
$features = isset($attributes['features']) && is_array($attributes['features']) ? $attributes['features'] : [];
$btn_text = isset($attributes['btnText']) ? $attributes['btnText'] : 'Read Full Bio';
$btn_url = isset($attributes['btnUrl']) ? $attributes['btnUrl'] : '#';
$padding_top = isset($attributes['paddingTop']) ? (int) $attributes['paddingTop'] : 128;
$padding_bottom = isset($attributes['paddingBottom']) ? (int) $attributes['paddingBottom'] : 128;
$bg_color = !empty($attributes['bgColor']) ? $attributes['bgColor'] : '';

// Styling Attributes
$accent_color = !empty($attributes['accentColor']) ? $attributes['accentColor'] : '';
$btn_bg_color = !empty($attributes['btnBgColor']) ? $attributes['btnBgColor'] : '';
$btn_text_color = !empty($attributes['btnTextColor']) ? $attributes['btnTextColor'] : '';
$btn_border_color = !empty($attributes['btnBorderColor']) ? $attributes['btnBorderColor'] : '';
$btn_hover_bg_color = !empty($attributes['btnHoverBgColor']) ? $attributes['btnHoverBgColor'] : '';
$btn_hover_text_color = !empty($attributes['btnHoverTextColor']) ? $attributes['btnHoverTextColor'] : '';
$btn_hover_border_color = !empty($attributes['btnHoverBorderColor']) ? $attributes['btnHoverBorderColor'] : '';

// Build dynamic CSS custom properties
$style_vars = [
    "padding-top: {$padding_top}px;",
    "padding-bottom: {$padding_bottom}px;"
];

if (!empty($bg_color)) {
    $style_vars[] = "--awt-about-bg: {$bg_color};";
    $style_vars[] = "background-color: {$bg_color};";
}
if (!empty($accent_color)) {
    $style_vars[] = "--awt-about-accent: {$accent_color};";
}
if (!empty($btn_bg_color)) {
    $style_vars[] = "--awt-about-btn-bg: {$btn_bg_color};";
}
if (!empty($btn_text_color)) {
    $style_vars[] = "--awt-about-btn-color: {$btn_text_color};";
}
if (!empty($btn_border_color)) {
    $style_vars[] = "--awt-about-btn-border: {$btn_border_color};";
}
if (!empty($btn_hover_bg_color)) {
    $style_vars[] = "--awt-about-btn-hover-bg: {$btn_hover_bg_color};";
}
if (!empty($btn_hover_text_color)) {
    $style_vars[] = "--awt-about-btn-hover-color: {$btn_hover_text_color};";
}
if (!empty($btn_hover_border_color)) {
    $style_vars[] = "--awt-about-btn-hover-border: {$btn_hover_border_color};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-author-about block-' . sanitize_html_class($block_id),
    'style' => implode(' ', $style_vars),
    'id'    => $element_id
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-author-about__container">
        <div class="awt-author-about__grid">

            <!-- Left Column: Image -->
            <div class="awt-author-about__media">
                <div class="awt-author-about__media-frame"></div>
                <div class="awt-author-about__image-wrapper">
                    <?php if (!empty($author_image_url)): ?>
                        <img
                            src="<?php echo esc_url($author_image_url); ?>"
                            alt="<?php echo esc_attr($author_image_alt); ?>"
                            class="awt-author-about__image"
                        >
                    <?php else: ?>
                        <div class="awt-author-about__placeholder">
                            <span><?php esc_html_e('Upload Image', 'author-website-templates'); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column: Content -->
            <div class="awt-author-about__content">
                <?php if (!empty($badge_text)): ?>
                    <span class="awt-author-about__badge"><?php echo esc_html($badge_text); ?></span>
                <?php endif; ?>

                <h2 class="awt-author-about__title">
                    <?php echo wp_kses_post($title); ?>
                </h2>

                <?php if (!empty($description)): ?>
                    <div class="awt-author-about__description">
                        <?php echo wp_kses_post($description); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($features)): ?>
                    <ul class="awt-author-about__features">
                        <?php foreach ($features as $feature): ?>
                            <?php if (!empty($feature)): ?>
                                <li class="awt-author-about__feature-item">
                                    <span class="awt-author-about__feature-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640">
                                            <path d="M530.8 134.1C545.1 144.5 548.3 164.5 537.9 178.8L281.9 530.8C276.4 538.4 267.9 543.1 258.5 543.9C249.1 544.7 240 541.2 233.4 534.6L105.4 406.6C92.9 394.1 92.9 373.8 105.4 361.3C117.9 348.8 138.2 348.8 150.7 361.3L252.2 462.8L486.2 141.1C496.6 126.8 516.6 123.6 530.9 134z"/>
                                        </svg>
                                    </span>
                                    <span class="awt-author-about__feature-text"><?php echo wp_kses_post($feature); ?></span>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if (!empty($btn_text)): ?>
                    <div class="awt-author-about__actions">
                        <a href="<?php echo esc_url($btn_url); ?>" class="awt-btn awt-author-about__btn">
                            <?php echo esc_html($btn_text); ?>
                        </a>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</section>