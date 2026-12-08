<?php
global $plugin_dpc;
$module = $plugin_dpc->getModuleInstance('basic', 'sitemaps');

$paged = intval(get_query_var('s')); // pulled from rewrite rule like image-sitemap-1.xml

// Get total image count
global $wpdb;
$total_images = (int) $wpdb->get_var("SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%' AND post_status = 'inherit'");
$split = $module->getSplitCount(); // number of images per sitemap page
$total_pages = ceil($total_images / $split);

status_header(200);
header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>';

if ($paged === 0) {
    // Output sitemap index (image-sitemap.xml)
    ?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
    <sitemap>
        <loc><?php echo esc_url(home_url("/image-sitemap-$i.xml")); ?></loc>
        <lastmod><?php echo gmdate('Y-m-d'); ?></lastmod>
    </sitemap>
    <?php endfor; ?>
</sitemapindex>
<?php
} else {
    // Output individual image sitemap (image-sitemap-1.xml etc.)
    $offset = ($paged - 1) * $split;
    $query = $module->getImages($split, $offset);
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
	xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
    <?php while ($query->have_posts()): $query->the_post(); ?>
        <?php if (!strlen(get_post_meta(get_the_ID(), '_dpc-no-index', true) ?? '')): ?>
        <url>
            <loc><![CDATA[<?php echo esc_url(wp_get_attachment_url($post->ID)); ?>]]></loc>
            <image:image>
                <image:loc><![CDATA[<?php echo esc_url(wp_get_attachment_url($post->ID)); ?>]]></image:loc>
                <image:title><![CDATA[<?php echo esc_html($post->post_title); ?>]]></image:title>
            </image:image>
        </url>
        <?php endif; ?>
    <?php endwhile; ?>
</urlset>
<?php
}
exit;
