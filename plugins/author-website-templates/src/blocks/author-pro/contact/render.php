<?php
/**
 * Server-side rendering for Contact [Author Pro] Block (Pure HTML & BEM SCSS)
 *
 * @package Author_Website_Templates
 * @var array $attributes Block attributes.
 * @var string $content Block content.
 * @var WP_Block $block Block instance.
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
$badge_text = isset($attributes['badgeText']) ? $attributes['badgeText'] : 'Get In Touch';
$title = isset($attributes['title']) ? $attributes['title'] : "Let's Start a Conversation";
$description = isset($attributes['description']) ? $attributes['description'] : '';
$contact_details = isset($attributes['contactDetails']) && is_array($attributes['contactDetails']) ? $attributes['contactDetails'] : [];
$submit_btn_text = isset($attributes['submitButtonText']) ? $attributes['submitButtonText'] : 'Send Message';
$use_shortcode = !empty($attributes['useShortcode']);
$custom_shortcode = isset($attributes['customShortcode']) ? $attributes['customShortcode'] : '';

$section_bg_color = !empty($attributes['sectionBgColor']) ? $attributes['sectionBgColor'] : '';
$form_bg_color = !empty($attributes['formBgColor']) ? $attributes['formBgColor'] : '';
$accent_color = !empty($attributes['accentColor']) ? $attributes['accentColor'] : '';
$primary_color = !empty($attributes['primaryColor']) ? $attributes['primaryColor'] : '';
$text_color = !empty($attributes['textColor']) ? $attributes['textColor'] : '';

$style_vars = [];
if (!empty($section_bg_color)) {
    $style_vars[] = "--awt-contact-bg: {$section_bg_color};";
}
if (!empty($form_bg_color)) {
    $style_vars[] = "--awt-contact-form-bg: {$form_bg_color};";
}
if (!empty($accent_color)) {
    $style_vars[] = "--awt-contact-accent: {$accent_color};";
}
if (!empty($primary_color)) {
    $style_vars[] = "--awt-contact-primary: {$primary_color};";
}
if (!empty($text_color)) {
    $style_vars[] = "--awt-contact-text: {$text_color};";
}

$wrapper_args = [
    'class' => 'awt-contact',
    'style' => implode(' ', $style_vars),
];

if (!empty($block_id)) {
    $wrapper_args['id'] = 'block-' . sanitize_html_class($block_id);
}

$wrapper_attributes = get_block_wrapper_attributes($wrapper_args);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-contact__container">
        <div class="awt-contact__grid">
            <!-- Left Column: Information -->
            <div class="awt-contact__info">
                <?php if (!empty($badge_text)): ?>
                    <span class="awt-contact__badge">
                        <?php echo esc_html($badge_text); ?>
                    </span>
                <?php endif; ?>

                <?php if (!empty($title)): ?>
                    <h2 class="awt-contact__title">
                        <?php echo wp_kses_post($title); ?>
                    </h2>
                <?php endif; ?>

                <?php if (!empty($description)): ?>
                    <p class="awt-contact__description">
                        <?php echo wp_kses_post($description); ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($contact_details)): ?>
                    <div class="awt-contact__details">
                        <?php foreach ($contact_details as $item): 
                            $item_title = isset($item['title']) ? $item['title'] : '';
                            $item_text = isset($item['text']) ? $item['text'] : '';
                            $icon_url = isset($item['iconUrl']) ? $item['iconUrl'] : '';
                            $svg_content = isset($item['svgContent']) ? $item['svgContent'] : '';
                        ?>
                            <div class="awt-contact__info-item">
                                <div class="awt-contact__info-icon">
                                    <?php if (!empty($icon_url)): ?>
                                        <img src="<?php echo esc_url($icon_url); ?>" alt="<?php echo esc_attr($item_title); ?>" />
                                    <?php elseif (!empty($svg_content)): ?>
                                        <span><?php
                                            echo wp_kses($svg_content, [
                                                'svg'   => [
                                                    'class'           => true,
                                                    'aria-hidden'     => true,
                                                    'aria-labelledby' => true,
                                                    'role'            => true,
                                                    'xmlns'           => true,
                                                    'width'           => true,
                                                    'height'          => true,
                                                    'viewbox'         => true,
                                                    'fill'            => true,
                                                    'stroke'          => true,
                                                    'stroke-width'    => true,
                                                    'stroke-linecap'  => true,
                                                    'stroke-linejoin' => true,
                                                ],
                                                'g'     => ['fill' => true, 'stroke' => true],
                                                'path'  => ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true],
                                                'circle'=> ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true],
                                                'rect'  => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true],
                                                'line'  => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true],
                                                'polygon'=> ['points' => true, 'fill' => true, 'stroke' => true],
                                                'polyline'=> ['points' => true, 'fill' => true, 'stroke' => true],
                                            ]);
                                        ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="awt-contact__info-content">
                                    <?php if (!empty($item_title)): ?>
                                        <h4 class="awt-contact__info-title">
                                            <?php echo esc_html($item_title); ?>
                                        </h4>
                                    <?php endif; ?>
                                    <?php if (!empty($item_text)): ?>
                                        <p class="awt-contact__info-text">
                                            <?php echo esc_html($item_text); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Column: Form -->
            <div class="awt-contact__form-wrap">
                <?php if ($use_shortcode && !empty($custom_shortcode)): ?>
                    <div class="awt-contact__shortcode-wrap">
                        <?php echo do_shortcode($custom_shortcode); ?>
                    </div>
                <?php else: ?>
                    <form class="awt-contact__form" onsubmit="return false;">
                        <div class="awt-contact__form-row">
                            <div class="awt-contact__field">
                                <label class="awt-contact__label">
                                    <?php esc_html_e('Name', 'author-website-templates'); ?>
                                </label>
                                <input
                                    type="text"
                                    class="awt-contact__input"
                                    placeholder="<?php esc_attr_e('Your Name', 'author-website-templates'); ?>"
                                />
                            </div>
                            <div class="awt-contact__field">
                                <label class="awt-contact__label">
                                    <?php esc_html_e('Email', 'author-website-templates'); ?>
                                </label>
                                <input
                                    type="email"
                                    class="awt-contact__input"
                                    placeholder="<?php esc_attr_e('Your Email', 'author-website-templates'); ?>"
                                />
                            </div>
                        </div>
                        <div class="awt-contact__field">
                            <label class="awt-contact__label">
                                <?php esc_html_e('Subject', 'author-website-templates'); ?>
                            </label>
                            <input
                                type="text"
                                class="awt-contact__input"
                                placeholder="<?php esc_attr_e('Speaking / General Inquiry', 'author-website-templates'); ?>"
                            />
                        </div>
                        <div class="awt-contact__field">
                            <label class="awt-contact__label">
                                <?php esc_html_e('Message', 'author-website-templates'); ?>
                            </label>
                            <textarea
                                rows="4"
                                class="awt-contact__textarea"
                                placeholder="<?php esc_attr_e('How can we help?', 'author-website-templates'); ?>"
                            ></textarea>
                        </div>
                        <button type="submit" class="awt-contact__submit-btn">
                            <?php echo esc_html($submit_btn_text); ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
