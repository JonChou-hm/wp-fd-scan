<?php
/**
 * Single Golf Event Template
 *
 * Bundled fallback template for themes lacking single-golf_event.php.
 * Ensures full-width layout and removes standard blog meta/comments.
 *
 * @package WP_Charity_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>

<div id="primary" class="content-area golf-universal-event-area">
    <main id="main" class="site-main golf-universal-event-main">
        <?php
        while (have_posts()) :
            the_post();
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is safely escaped inside render_full_page.
            echo WP_Charity_Golf_Shortcodes::render_full_page(['id' => (int) get_the_ID()]);
        endwhile;
        ?>
    </main>
</div>

<?php
get_footer();
