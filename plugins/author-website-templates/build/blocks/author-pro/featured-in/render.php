<?php
/**
 * Render Featured In [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'author-pro-featured-in-' . uniqid();
}

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$section_title = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : 'Featured In';
$logos = isset($attributes['logos']) ? $attributes['logos'] : [];

$padding_top = isset($attributes['paddingTop']) ? $attributes['paddingTop'] : 32;
$padding_bottom = isset($attributes['paddingBottom']) ? $attributes['paddingBottom'] : 32;
$bg_color = isset($attributes['bgColor']) ? $attributes['bgColor'] : '';

// Scoped CSS Custom Properties
$inline_styles = [];
$inline_styles[] = "--awt-featured-in-pt: {$padding_top}px;";
$inline_styles[] = "--awt-featured-in-pb: {$padding_bottom}px;";

if (!empty($bg_color) && strpos($bg_color, 'bg-') === false) {
    $inline_styles[] = "--awt-featured-in-bg: {$bg_color};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-featured-in block-' . esc_attr($block_id),
    'style' => implode(' ', $inline_styles),
    'id'    => $element_id
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-featured-in__container">
        <div class="awt-featured-in__inner">
            
            <?php if (!empty($section_title)) : ?>
                <div class="awt-featured-in__label">
                    <p class="awt-featured-in__label-text"><?php echo wp_kses_post($section_title); ?></p>
                </div>
            <?php endif; ?>

            <?php if (!empty($logos)) : ?>
                <div class="awt-featured-in__logos-grid">
                    <?php foreach ($logos as $logo): 
                        $has_link = !empty($logo['link']) && $logo['link'] !== '#';
                        $logo_text = isset($logo['text']) ? $logo['text'] : '';
                        $logo_url = isset($logo['url']) ? $logo['url'] : '';
                        $logo_alt = isset($logo['alt']) && !empty($logo['alt']) ? $logo['alt'] : $logo_text;
                    ?>
                        <?php if ($has_link): ?>
                            <a href="<?php echo esc_url($logo['link']); ?>" target="_blank" rel="nofollow noopener" class="awt-featured-in__logo-link">
                        <?php else: ?>
                            <div class="awt-featured-in__logo-item">
                        <?php endif; ?>

                            <?php if (!empty($logo_url)): ?>
                                <img 
                                    src="<?php echo esc_url($logo_url); ?>" 
                                    alt="<?php echo esc_attr($logo_alt); ?>" 
                                    class="awt-featured-in__logo-img"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <span class="awt-featured-in__logo-text">
                                    <?php echo esc_html($logo_text); ?>
                                </span>
                            <?php endif; ?>

                        <?php if ($has_link): ?>
                            </a>
                        <?php else: ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>
</section>
