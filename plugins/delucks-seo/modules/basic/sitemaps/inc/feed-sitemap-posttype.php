<?php
/**
 * XML Sitemap Feed Template for post types
 */
global $plugin_dpc;
$module = $plugin_dpc->getModuleInstance('basic', 'sitemaps');
$metadata = $plugin_dpc->getModuleInstance('basic', 'metadata')->settings ?? [];

$posttype = str_replace('sitemap-posttype-', '', get_query_var('feed'));
$paged = intval(get_query_var('s')); // Current page number

// Get split count using the module's standard method
$split = $module->getSplitCount(); // Should return same value as image sitemaps

// Count total published posts
global $wpdb;
$total_posts = (int) $wpdb->get_var(
    $wpdb->prepare(
        "SELECT COUNT(ID) FROM {$wpdb->posts} 
         WHERE post_type = %s AND post_status = 'publish'",
        $posttype
    )
);

// Calculate total pages identically to image sitemap
$total_pages = $total_posts > 0 ? ceil($total_posts / $split) : 1;

header('Content-Type: text/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>';

if ($paged === 0) {
    // Identical index format to image sitemap
    ?>
    <sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
        <sitemap>
            <loc><?php echo esc_url(home_url("/sitemap-posttype-{$posttype}-$i.xml")); ?></loc>
            <lastmod><?php echo gmdate('Y-m-d'); ?></lastmod>
        </sitemap>
        <?php endfor; ?>
    </sitemapindex>
    <?php
} else {
    // Identical pagination logic to image sitemap
    $offset = ($paged - 1) * $split;
    $query = new WP_Query([
        'post_type' => $posttype,
        'post_status' => 'publish',
        'orderby' => 'modified',
        'order' => 'DESC',
        'posts_per_page' => $split,
        'offset' => $offset,
        'no_found_rows' => true
    ]);
    ?>
    <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
        <?php while($query->have_posts()): $query->the_post(); 
            if (!strlen(get_post_meta(get_the_ID(), '_dpc-no-index', true) ?? '')): ?>
            <url>
                <loc><?php echo esc_url(get_permalink()); ?></loc>
                <lastmod><?php echo get_post_modified_time('Y-m-d\TH:i:s+00:00', true); ?></lastmod>
                <changefreq><?php echo esc_html($module->settings['default']['cpt'][$posttype]['frequence'] ?? 'weekly'); ?></changefreq>
                <priority><?php echo esc_html($module->settings['default']['cpt'][$posttype]['priority'] ?? '0.5'); ?></priority>
            </url>
        <?php endif; endwhile; ?>
    </urlset>
    <?php
}
exit;