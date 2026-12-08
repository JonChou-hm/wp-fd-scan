<?php
/**
 * Render template for Author Pro Author Taxonomy Info block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 *
 * @package Author_Website_Templates
 * @var array $attributes Block attributes.
 * @var array $content Block content.
 * @var array $block Block instance.
 */

if (!defined('ABSPATH')) {
    exit;
}

// Attributes
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '#ea580c';

// Helper to convert hex to rgb
if (!function_exists('awt_hex_to_rgb_array')) {
    function awt_hex_to_rgb_array($hex) {
        $hex = str_replace('#', '', $hex);
        if (strlen($hex) === 3) {
            $r = hexdec(substr($hex, 0, 1) . substr($hex, 0, 1));
            $g = hexdec(substr($hex, 1, 1) . substr($hex, 1, 1));
            $b = hexdec(substr($hex, 2, 1) . substr($hex, 2, 1));
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }
        return array($r, $g, $b);
    }
}

$rgb = awt_hex_to_rgb_array($accent_color);
$accent_bg_light = "rgba({$rgb[0]}, {$rgb[1]}, {$rgb[2]}, 0.1)";

// Get Current Term or Editor Fallback
$term = get_queried_object();
$author_name        = __('Author Name', 'author-website-templates');
$author_description = __('Author biography description will appear here on the frontend.', 'author-website-templates');
$author_image_url   = 'https://images.unsplash.com/photo-1556157382-97eda2d62296?auto=format&fit=crop&q=80&w=800';
$social_profiles    = [];
$total_books        = 0;

$is_editor = (defined('REST_REQUEST') && REST_REQUEST) || (isset($_REQUEST['context']) && $_REQUEST['context'] === 'edit');

if ($term instanceof WP_Term && $term->taxonomy === 'book-author') {
    $author_name        = $term->name;
    $author_description = term_description($term->term_id);
    if (empty($author_description)) {
        $author_description = get_term_meta($term->term_id, 'rswpbs_book_author_description', true);
    }
    
    $author_image_url_meta = get_term_meta($term->term_id, 'rswpbs_book_author_picture', true);
    if (!empty($author_image_url_meta)) {
        $author_image_url = $author_image_url_meta; 
    }
    
    $social_profiles = get_term_meta($term->term_id, 'rswpbs_book_author_social_profiles', true);
    $total_books     = (int) $term->count;
} elseif ($is_editor) {
    // Look for first available book-author term for realistic editor preview
    $sample_terms = get_terms([
        'taxonomy'   => 'book-author',
        'number'     => 1,
        'hide_empty' => false,
    ]);
    if (!empty($sample_terms) && !is_wp_error($sample_terms)) {
        $sample_term = $sample_terms[0];
        $author_name = $sample_term->name;
        $author_description = term_description($sample_term->term_id) ?: get_term_meta($sample_term->term_id, 'rswpbs_book_author_description', true) ?: $author_description;
        $sample_img = get_term_meta($sample_term->term_id, 'rswpbs_book_author_picture', true);
        if (!empty($sample_img)) {
            $author_image_url = $sample_img;
        }
        $sample_social = get_term_meta($sample_term->term_id, 'rswpbs_book_author_social_profiles', true);
        if (!empty($sample_social)) {
            $social_profiles = $sample_social;
        }
        $total_books = (int) $sample_term->count;
    }
} else {
    // If on frontend and not a book-author taxonomy page, return early
    if (!is_tax('book-author')) {
        return;
    }
}

// Scoped CSS Custom Properties
$inline_styles = [
    "--awt-author-taxonomy-accent: {$accent_color};",
    "--awt-author-taxonomy-accent-bg: {$accent_bg_light};",
];

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-author-taxonomy',
    'style' => implode(' ', $inline_styles),
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-author-taxonomy__container">
        <div class="awt-author-taxonomy__grid">
            
            <!-- Column 1: Image & Floating Stats -->
            <div class="awt-author-taxonomy__media">
                <div class="awt-author-taxonomy__avatar-wrap">
                    <div class="awt-author-taxonomy__frame-decor" aria-hidden="true"></div>
                    <div class="awt-author-taxonomy__bg-decor" aria-hidden="true"></div>
                    
                    <img src="<?php echo esc_url($author_image_url); ?>" 
                         alt="<?php echo esc_attr($author_name); ?>" 
                         class="awt-author-taxonomy__avatar"
                         loading="lazy">
                    
                    <div class="awt-author-taxonomy__stat-badge">
                        <div class="awt-author-taxonomy__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 640 640" fill="currentColor" width="18" height="18">
                                <path d="M432.5 82.3L382.4 132.4L507.7 257.7L557.8 207.6C579.7 185.7 579.7 150.3 557.8 128.4L511.7 82.3C489.8 60.4 454.4 60.4 432.5 82.3zM343.3 161.2L342.8 161.3L198.7 204.5C178.8 210.5 163 225.7 156.4 245.5L67.8 509.8C64.9 518.5 65.9 528 70.3 535.8L225.7 380.4C224.6 376.4 224.1 372.3 224.1 368C224.1 341.5 245.6 320 272.1 320C298.6 320 320.1 341.5 320.1 368C320.1 394.5 298.6 416 272.1 416C267.8 416 263.6 415.4 259.7 414.4L104.3 569.7C112.1 574.1 121.5 575.1 130.3 572.2L394.6 483.6C414.3 477 429.6 461.2 435.6 441.3L478.8 297.2L478.9 296.7L343.4 161.2z"/>
                            </svg>
                        </div>
                        <div class="awt-author-taxonomy__stat-info">
                            <span class="awt-author-taxonomy__stat-label"><?php esc_html_e('Total Books', 'author-website-templates'); ?></span>
                            <span class="awt-author-taxonomy__stat-value"><?php printf(esc_html__('%d+ Published', 'author-website-templates'), $total_books); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Column 2: Bio & Social Connections -->
            <div class="awt-author-taxonomy__content">
                <span class="awt-author-taxonomy__role"><?php esc_html_e('Biography', 'author-website-templates'); ?></span>
                
                <h1 class="awt-author-taxonomy__name"><?php echo esc_html($author_name); ?></h1>
                
                <div class="awt-author-taxonomy__bio">
                    <?php echo wp_kses_post($author_description); ?>
                </div>

                <?php if (!empty($social_profiles) && is_array($social_profiles)) : ?>
                <div class="awt-author-taxonomy__socials">
                    <h4 class="awt-author-taxonomy__socials-title"><?php esc_html_e('Connect with Author', 'author-website-templates'); ?></h4>
                    <div class="awt-author-taxonomy__social-links">
                        <?php foreach ($social_profiles as $profile) : 
                            $link = isset($profile['profile_link']) ? $profile['profile_link'] : '#';
                            $icon = isset($profile['website_icon']) ? $profile['website_icon'] : 'fas fa-link';
                            $name = isset($profile['special_title']) ? $profile['special_title'] : 'Social';

                            if (empty($name) || $name === 'Social') {
                                if (strpos($link, 'facebook') !== false) {
                                    $name = 'Facebook';
                                } elseif (strpos($link, 'twitter') !== false || strpos($link, 'x.com') !== false) {
                                    $name = 'Twitter';
                                } elseif (strpos($link, 'linkedin') !== false) {
                                    $name = 'LinkedIn';
                                } elseif (strpos($link, 'instagram') !== false) {
                                    $name = 'Instagram';
                                } else {
                                    $name = __('Website', 'author-website-templates');
                                }
                            }
                        ?>
                            <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer" class="awt-author-taxonomy__social-link">
                                <i class="<?php echo esc_attr($icon); ?> awt-author-taxonomy__social-icon" aria-hidden="true"></i>
                                <span class="awt-author-taxonomy__social-label"><?php echo esc_html($name); ?></span> 
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</section>
