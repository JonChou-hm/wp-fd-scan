<?php
/**
 * Render callback for the 404 Page block.
 *
 * @package Author_Website_Templates
 */

if (!defined('ABSPATH')) {
    exit;
}

// Attributes
$heading           = isset($attributes['heading']) ? $attributes['heading'] : 'Where did the story go?';
$description       = isset($attributes['description']) ? $attributes['description'] : 'It looks like this page got lost in the Whispering Woods! Even our bravest explorers can\'t find it.';
$badge_text        = isset($attributes['badgeText']) ? $attributes['badgeText'] : 'Uh-oh!';
$big_number        = isset($attributes['bigNumber']) ? $attributes['bigNumber'] : '404';
$btn_home_label    = isset($attributes['btnHomeLabel']) ? $attributes['btnHomeLabel'] : 'Go Back Home';
$btn_books_label   = isset($attributes['btnBooksLabel']) ? $attributes['btnBooksLabel'] : 'Read a Book Instead';
$btn_contact_label = isset($attributes['btnContactLabel']) ? $attributes['btnContactLabel'] : 'Report a Problem';
?>

<main class="awt-404">
    <div class="awt-404__wave">
        <svg viewBox="0 0 1440 100" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0 100H1440V0C1192.5 49.497 919.5 74.497 720 74.497C520.5 74.497 247.5 49.497 0 0V100Z" fill="#FFFDF5" />
        </svg>
    </div>

    <div class="awt-404__container">
        <div class="awt-404__content">
            <div class="awt-404__badge-wrap">
                <h1 class="awt-404__error-code">
                    <?php echo esc_html($big_number); ?>
                </h1>
                <div class="awt-404__badge">
                    <span><?php echo esc_html($badge_text); ?></span>
                </div>
            </div>

            <h2 class="awt-404__title">
                <?php echo esc_html($heading); ?>
            </h2>

            <p class="awt-404__description">
                <?php echo esc_html($description); ?>
            </p>

            <div class="awt-404__search-form">
                <form role="search" method="get" action="<?php echo esc_url(home_url('/')); ?>">
                    <input
                        type="search"
                        name="s"
                        placeholder="<?php esc_attr_e('Try searching for a book...', 'author-website-templates'); ?>"
                        class="awt-404__search-input"
                    />
                    <button type="submit" class="awt-404__search-btn" aria-label="<?php esc_attr_e('Search', 'author-website-templates'); ?>">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </button>
                </form>
            </div>

            <div class="awt-404__actions">
                <a href="<?php echo esc_url(home_url('/')); ?>" class="awt-404__btn awt-404__btn--home">
                    <?php echo esc_html($btn_home_label); ?>
                </a>
                <a href="<?php echo esc_url(get_post_type_archive_link('book') ?: home_url('/books')); ?>" class="awt-404__btn awt-404__btn--books">
                    <?php echo esc_html($btn_books_label); ?>
                </a>
                <a href="<?php echo esc_url(home_url('/contact')); ?>" class="awt-404__btn awt-404__btn--contact">
                    <?php echo esc_html($btn_contact_label); ?>
                </a>
            </div>
        </div>
    </div>
</main>