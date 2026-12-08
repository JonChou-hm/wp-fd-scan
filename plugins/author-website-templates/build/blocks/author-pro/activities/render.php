<?php
/**
 * Render Activities [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'author-pro-activities-' . uniqid();
}

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$section_title = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : 'Upcoming Workshops';
$section_subtitle = isset($attributes['sectionSubtitle']) ? $attributes['sectionSubtitle'] : 'Join me in person or online';
$activities = isset($attributes['activities']) ? $attributes['activities'] : [];

$bg_color = isset($attributes['bgColor']) ? $attributes['bgColor'] : '';
$card_bg_color = isset($attributes['cardBgColor']) ? $attributes['cardBgColor'] : '#ffffff';
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '';

$padding_top = isset($attributes['paddingTop']) ? $attributes['paddingTop'] : 128;
$padding_bottom = isset($attributes['paddingBottom']) ? $attributes['paddingBottom'] : 128;

// Scoped CSS Custom Properties
$inline_styles = [];
$inline_styles[] = "--awt-activities-pt: {$padding_top}px;";
$inline_styles[] = "--awt-activities-pb: {$padding_bottom}px;";

if (!empty($bg_color)) {
    $inline_styles[] = "--awt-activities-bg: {$bg_color};";
}

if (!empty($card_bg_color)) {
    $inline_styles[] = "--awt-activities-card-bg: {$card_bg_color};";
}

if (!empty($accent_color)) {
    $inline_styles[] = "--awt-activities-accent: {$accent_color};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-activities block-' . esc_attr($block_id),
    'style' => implode(' ', $inline_styles),
    'id'    => $element_id
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-activities__container">
        
        <?php if (!empty($section_title) || !empty($section_subtitle)) : ?>
            <div class="awt-activities__header" data-aos="fade-up">
                <?php if (!empty($section_title)) : ?>
                    <h2 class="awt-activities__title"><?php echo esc_html($section_title); ?></h2>
                <?php endif; ?>
                <?php if (!empty($section_subtitle)) : ?>
                    <p class="awt-activities__subtitle"><?php echo esc_html($section_subtitle); ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($activities)) : ?>
            <div class="awt-activities__grid">
                <?php foreach ($activities as $index => $activity) : 
                    $title = isset($activity['title']) ? $activity['title'] : '';
                    $location = isset($activity['location']) ? $activity['location'] : '';
                    $icon_url = isset($activity['iconUrl']) ? $activity['iconUrl'] : '';
                    $svg_content = isset($activity['svgContent']) ? $activity['svgContent'] : '';
                    $link = isset($activity['link']) ? $activity['link'] : '#';
                    $link_text = isset($activity['linkText']) ? $activity['linkText'] : '';
                    $delay = intval($index * 100);
                ?>
                    <div class="awt-activities__card" data-aos="fade-up" data-aos-delay="<?php echo esc_attr($delay); ?>">
                        
                        <!-- Icon Area -->
                        <div class="awt-activities__icon-wrap">
                            <div class="awt-activities__icon">
                                <?php if (!empty($icon_url)) : ?>
                                    <img src="<?php echo esc_url($icon_url); ?>" alt="" loading="lazy">
                                <?php elseif (!empty($svg_content)) : ?>
                                    <?php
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
                                    ?>
                                <?php else : ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/>
                                    </svg>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Card Title -->
                        <?php if (!empty($title)) : ?>
                            <h3 class="awt-activities__card-title">
                                <?php if (empty($link_text) && !empty($link) && $link !== '#') : ?>
                                    <a href="<?php echo esc_url($link); ?>" class="awt-activities__card-title-link"><?php echo esc_html($title); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html($title); ?>
                                <?php endif; ?>
                            </h3>
                        <?php endif; ?>

                        <!-- Card Description -->
                        <?php if (!empty($location)) : ?>
                            <p class="awt-activities__card-desc"><?php echo esc_html($location); ?></p>
                        <?php endif; ?>
                        
                        <!-- Read More Link -->
                        <?php if (!empty($link_text)) : ?>
                            <a href="<?php echo esc_url($link); ?>" class="awt-activities__read-more">
                                <span><?php echo esc_html($link_text); ?></span>
                                <svg class="awt-activities__read-more-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M12.293 5.293a1 1 0 011.414 0l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-2.293-2.293a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </a>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
