<?php
/**
 * Block Theme Fallback Template
 * Handles dynamic content for block themes, ensuring full HTML structure.
 */

// Start HTML structure
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php wp_title(); ?></title>
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
// Check if the current theme is a block theme
if (function_exists('wp_is_block_theme') && wp_is_block_theme()) {
    // Render the block theme's header
    echo do_blocks('<!-- wp:template-part {"slug":"header"} /-->');

    // Get the main_page_slug query variable
    $main_page_slug = get_query_var('main_page_slug');
    if ($main_page_slug) {
        // Fetch the page content from the main site
        $plugin = new MultisiteMainSitePageViewer();
        $page = $plugin->fetch_main_site_page_by_slug($main_page_slug);

        if ($page) {
            // Render the page content within the block theme structure
            echo '<div class="wp-block-group">';
            echo '<article class="wp-site-blocks">';
            echo '<header>';
            echo '<h1>' . esc_html($page['title']['rendered']) . '</h1>';
            echo '</header>';
            echo '<div class="entry-content">';
            echo wp_kses_post($page['content']['rendered']);
            echo '</div>';
            echo '</article>';
            echo '</div>';
        } else {
            // Display a "Page not found" message
            echo '<p>Page not found.</p>';
        }
    }

    // Render the block theme's footer
    echo do_blocks('<!-- wp:template-part {"slug":"footer"} /-->');
} else {
    // Fallback for classic themes
    get_header();

    echo '<div id="primary" class="content-area">';
    echo '<main id="main" class="site-main">';
    echo '<p>This content is unavailable in non-block themes.</p>';
    echo '</main>';
    echo '</div>';

    get_footer();
}
?>
<?php wp_footer(); ?>
</body>
</html>
