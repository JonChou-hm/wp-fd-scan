<?php
/**
 * Render Events [Author Pro] Block
 */

if (!defined('ABSPATH')) {
    exit;
}

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'author-pro-events-' . uniqid();
}

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$section_badge = isset($attributes['sectionBadge']) ? $attributes['sectionBadge'] : 'Tour Dates';
$section_title = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : 'Upcoming Events & Talks';
$section_desc  = isset($attributes['sectionDesc']) ? $attributes['sectionDesc'] : 'Join me in person for book signings, workshops, and keynote sessions.';
$events        = isset($attributes['events']) ? $attributes['events'] : [];

$bg_color     = isset($attributes['bgColor']) ? $attributes['bgColor'] : '';
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '';

$padding_top    = isset($attributes['paddingTop']) ? $attributes['paddingTop'] : 96;
$padding_bottom = isset($attributes['paddingBottom']) ? $attributes['paddingBottom'] : 96;

$style_vars = '';
if (!empty($bg_color)) {
    $style_vars .= "--awt-events-bg: {$bg_color}; ";
}
if (!empty($accent_color)) {
    $style_vars .= "--awt-events-accent: {$accent_color}; ";
}
$style_vars .= "--awt-events-pt: {$padding_top}px; --awt-events-pb: {$padding_bottom}px;";

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-events',
    'id'    => $element_id,
    'style' => trim($style_vars)
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-events__container">
        <div class="awt-events__header" data-aos="fade-up">
            <?php if (!empty($section_badge)) : ?>
                <span class="awt-events__badge"><?php echo esc_html($section_badge); ?></span>
            <?php endif; ?>
            <?php if (!empty($section_title)) : ?>
                <h2 class="awt-events__title"><?php echo esc_html($section_title); ?></h2>
            <?php endif; ?>
            <?php if (!empty($section_desc)) : ?>
                <p class="awt-events__description"><?php echo esc_html($section_desc); ?></p>
            <?php endif; ?>
        </div>

        <?php if (!empty($events) && is_array($events)) : ?>
            <div class="awt-events__list">
                <?php foreach ($events as $index => $event) : 
                    $day       = isset($event['day']) ? $event['day'] : '';
                    $monthYear = isset($event['monthYear']) ? $event['monthYear'] : '';
                    $category  = isset($event['category']) ? $event['category'] : '';
                    $title     = isset($event['title']) ? $event['title'] : '';
                    $location  = isset($event['location']) ? $event['location'] : '';
                    $time      = isset($event['time']) ? $event['time'] : '';
                    $btnText   = isset($event['btnText']) ? $event['btnText'] : 'Get Ticket';
                    $btnUrl    = isset($event['btnUrl']) ? $event['btnUrl'] : '';
                ?>
                    <div class="awt-events__item" data-aos="fade-up" data-aos-delay="<?php echo intval($index * 100); ?>">
                        <div class="awt-events__date-badge">
                            <span class="awt-events__date-day"><?php echo esc_html($day); ?></span>
                            <span class="awt-events__date-month"><?php echo esc_html($monthYear); ?></span>
                        </div>

                        <div class="awt-events__details">
                            <?php if (!empty($category)) : ?>
                                <span class="awt-events__category"><?php echo esc_html($category); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($title)) : ?>
                                <h3 class="awt-events__event-title"><?php echo esc_html($title); ?></h3>
                            <?php endif; ?>
                            <div class="awt-events__meta">
                                <?php if (!empty($location)): ?>
                                    <span class="awt-events__meta-item">
                                        <i class="fas fa-map-marker-alt awt-events__meta-icon"></i>
                                        <?php echo esc_html($location); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($time)): ?>
                                    <span class="awt-events__meta-item">
                                        <i class="far fa-clock awt-events__meta-icon"></i>
                                        <?php echo esc_html($time); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($btnUrl)) : ?>
                            <a href="<?php echo esc_url($btnUrl); ?>" class="awt-events__cta-btn">
                                <?php echo esc_html($btnText); ?>
                            </a>
                        <?php else : ?>
                            <button type="button" class="awt-events__cta-btn awt-events__cta-btn--disabled">
                                <?php echo esc_html($btnText); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
