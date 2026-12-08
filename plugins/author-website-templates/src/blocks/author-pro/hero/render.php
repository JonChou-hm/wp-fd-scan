<?php
/**
 * Server-side rendering for Author Pro Hero Block (Pure HTML & BEM SCSS)
 */

// Extract attributes
$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : 'hero-' . uniqid();
$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$badge_text = isset($attributes['badgeText']) ? $attributes['badgeText'] : '#1 New York Times Bestseller';
$title = isset($attributes['title']) ? $attributes['title'] : 'Atomic <br> <em>Habits</em>';
$subtitle = isset($attributes['subtitle']) ? $attributes['subtitle'] : 'An Easy & Proven Way to Build Good Habits & Break Bad Ones';
$description = isset($attributes['description']) ? $attributes['description'] : 'No matter your goals, Atomic Habits offers a proven framework for improving--every day.';
$book_image_url = isset($attributes['bookImageUrl']) ? $attributes['bookImageUrl'] : 'https://images.unsplash.com/photo-1544947950-fa07a98d237f?auto=format&fit=crop&q=80&w=800';
$store_buttons = isset($attributes['storeButtons']) ? $attributes['storeButtons'] : [];
$show_floating_card = isset($attributes['showFloatingCard']) ? (bool) $attributes['showFloatingCard'] : true;
$floating_card_top_label = isset($attributes['floatingCardTopLabel']) ? $attributes['floatingCardTopLabel'] : 'Free';
$floating_card_main_label = isset($attributes['floatingCardMainLabel']) ? $attributes['floatingCardMainLabel'] : 'Read Sample';
$floating_card_url = isset($attributes['floatingCardUrl']) ? $attributes['floatingCardUrl'] : '#';
$rating_stars = isset($attributes['ratingStars']) ? (float) $attributes['ratingStars'] : 5;
$rating_value = isset($attributes['ratingValue']) ? $attributes['ratingValue'] : '4.9/5';
$rating_text = isset($attributes['ratingText']) ? $attributes['ratingText'] : 'Rating on Goodreads (10k+ Reviews)';
$bg_color = !empty($attributes['bgColor']) ? $attributes['bgColor'] : '';
$shape_color = !empty($attributes['shapeColor']) ? $attributes['shapeColor'] : '';
$accent_color = !empty($attributes['accentColor']) ? $attributes['accentColor'] : '';
$border_color = !empty($attributes['borderColor']) ? $attributes['borderColor'] : '';
$padding_top = isset($attributes['paddingTop']) ? (int) $attributes['paddingTop'] : 80;
$padding_bottom = isset($attributes['paddingBottom']) ? (int) $attributes['paddingBottom'] : 80;

// Process title to convert <em> tags to accent styling
$processed_title = preg_replace('/<em>(.*?)<\/em>/i', '<span class="awt-author-hero__accent-text">$1</span>', $title);

// Generate stars HTML
$stars_html = '';
$full_stars = floor($rating_stars);
$has_half = ($rating_stars - $full_stars) >= 0.5;

for ($i = 0; $i < $full_stars; $i++) {
    $stars_html .= '★';
}
if ($has_half) {
    $stars_html .= '★';
}

// Build dynamic CSS custom properties
$style_vars = [
    "--awt-hero-padding-top: {$padding_top}px;",
    "--awt-hero-padding-bottom: {$padding_bottom}px;",
    "padding-top: {$padding_top}px;",
    "padding-bottom: {$padding_bottom}px;"
];

if (!empty($bg_color)) {
    $style_vars[] = "--awt-hero-bg: {$bg_color};";
}
if (!empty($shape_color)) {
    $style_vars[] = "--awt-hero-shape-bg: {$shape_color};";
}
if (!empty($accent_color)) {
    $style_vars[] = "--awt-hero-accent: {$accent_color};";
}
if (!empty($border_color)) {
    $style_vars[] = "--awt-hero-border: {$border_color};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-author-hero block-' . sanitize_html_class($block_id),
    'id' => $element_id,
    'style' => implode(' ', $style_vars),
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-author-hero__shape"></div>

    <div class="awt-author-hero__container">
        <div class="awt-author-hero__grid">

            <!-- Left Content -->
            <div class="awt-author-hero__content">
                <!-- Badge -->
                <?php if (!empty($badge_text)): ?>
                    <div class="awt-author-hero__badge">
                        <svg class="awt-author-hero__badge-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640">
                            <path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z" />
                        </svg>
                        <span><?php echo esc_html($badge_text); ?></span>
                    </div>
                <?php endif; ?>

                <!-- Title Group -->
                <div class="awt-author-hero__title-group">
                    <h1 class="awt-author-hero__title">
                        <?php echo wp_kses_post($processed_title); ?>
                    </h1>

                    <?php if (!empty($subtitle)): ?>
                        <p class="awt-author-hero__subtitle">
                            <?php echo esc_html($subtitle); ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($description)): ?>
                        <p class="awt-author-hero__description">
                            <?php echo esc_html($description); ?>
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Store Buttons -->
                <?php if (!empty($store_buttons)): ?>
                    <div class="awt-author-hero__actions">
                        <p class="awt-author-hero__store-title"><?php esc_html_e('Available On', 'author-website-templates'); ?></p>
                        <div class="awt-author-hero__store-buttons">
                            <?php foreach ($store_buttons as $button): ?>
                                <a href="<?php echo esc_url($button['url']); ?>" class="awt-author-hero__store-btn">
                                    <?php if (!empty($button['iconImageUrl'])): ?>
                                        <img src="<?php echo esc_url($button['iconImageUrl']); ?>" alt="<?php echo esc_attr($button['mainLabel']); ?>" class="awt-author-hero__store-icon">
                                    <?php elseif (!empty($button['iconSvg'])): ?>
                                        <svg viewBox="0 0 576 512" class="awt-author-hero__store-icon" fill="currentColor">
                                            <path d="<?php echo esc_attr($button['iconSvg']); ?>"></path>
                                        </svg>
                                    <?php endif; ?>
                                    <div class="awt-author-hero__store-labels">
                                        <span class="awt-author-hero__store-label-top">
                                            <?php echo esc_html($button['topLabel']); ?>
                                        </span>
                                        <span class="awt-author-hero__store-label-main">
                                            <?php echo esc_html($button['mainLabel']); ?>
                                        </span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Rating -->
                <?php if ($rating_stars > 0): ?>
                    <div class="awt-author-hero__rating">
                        <div class="awt-author-hero__stars">
                            <?php echo $stars_html; ?>
                        </div>
                        <span class="awt-author-hero__rating-text"><?php echo esc_html($rating_value); ?> <?php echo esc_html($rating_text); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Media Column -->
            <div class="awt-author-hero__media">
                <div class="awt-author-hero__media-glow"></div>

                <div class="awt-author-hero__book-wrapper">
                    <div class="awt-author-hero__book-shadow"></div>

                    <?php if (!empty($book_image_url)): ?>
                        <img src="<?php echo esc_url($book_image_url); ?>" alt="Book Cover" class="awt-author-hero__book-img">
                    <?php endif; ?>

                    <!-- Floating Card -->
                    <?php if ($show_floating_card): ?>
                        <a href="<?php echo esc_url($floating_card_url); ?>" class="awt-author-hero__floating-card">
                            <span class="awt-author-hero__floating-icon">
                                <svg viewBox="0 0 576 512">
                                    <path d="M187.2 100.9C174.8 94.1 159.8 94.4 147.6 101.6C135.4 108.8 128 121.9 128 136L128 504C128 518.1 135.5 531.2 147.6 538.4C159.7 545.6 174.8 545.9 187.2 539.1L523.2 355.1C536 348.1 544 334.6 544 320C544 305.4 536 291.9 523.2 284.9L187.2 100.9z" />
                                </svg>
                            </span>
                            <div class="awt-author-hero__floating-labels">
                                <span class="awt-author-hero__floating-label-top">
                                    <?php echo esc_html($floating_card_top_label); ?>
                                </span>
                                <span class="awt-author-hero__floating-label-main">
                                    <?php echo esc_html($floating_card_main_label); ?>
                                </span>
                            </div>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
</section>