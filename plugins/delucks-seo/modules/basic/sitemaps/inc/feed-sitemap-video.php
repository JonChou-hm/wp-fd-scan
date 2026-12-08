<?php
global $plugin_dpc;
$module = $plugin_dpc->getModuleInstance('basic', 'sitemaps');

$paged = intval(get_query_var('s')); // Get current page from rewrite rule
$total_videos = $module->getVideosCount(); // You'll need to implement this method
$split = $module->getSplitCount();
$total_pages = ceil($total_videos / $split);

status_header(200);
header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>';

if ($paged === 0) {
    // Output sitemap index (video-sitemap.xml)
    ?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
    <sitemap>
        <loc><?php echo esc_url(home_url("/video-sitemap-$i.xml")); ?></loc>
        <lastmod><?php echo gmdate('Y-m-d'); ?></lastmod>
    </sitemap>
    <?php endfor; ?>
</sitemapindex>
<?php
} else {
    // Output individual video sitemap (video-sitemap-1.xml etc.)
    $query = $module->getVideos($split, ($paged - 1) * $split);
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
    xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"
    xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">
    <?php while($query->have_posts()): $query->the_post(); ?>
    <?php if (strlen(get_post_meta(get_the_ID(), '_dpc-no-index', true) ?? '') === 0): ?>
    <url>
        <loc><![CDATA[<?php echo esc_url(get_permalink($post->post_parent)); ?>]]></loc>
        <video:video>
            <video:content_loc><?php the_guid(); ?></video:content_loc>
            <video:title><![CDATA[<?php the_title(); ?>]]></video:title>
            <video:description><![CDATA[<?php echo esc_html($post->post_content); ?>]]></video:description>
        </video:video>
    </url>
    <?php endif; ?>
    <?php endwhile; ?>
</urlset>
<?php
}
exit;