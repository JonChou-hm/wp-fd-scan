<?php
global $plugin_dpc;
$module = $plugin_dpc->getModuleInstance('basic', 'sitemaps');

$paged = intval(get_query_var('s')); // pulled from rewrite rule like sitemap-page-1.xml
$split = $module->getSplitCount(); // number per sitemap page

// Count total published pages
global $wpdb;
$total_posts = (int) $wpdb->get_var("SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish'");
$total_pages = ceil($total_posts / $split);

// Standard headers
status_header('200');
header('Content-Type: text/xml; charset=' . get_bloginfo('charset'), true);
echo '<?xml version="1.0" encoding="' . esc_html(get_bloginfo('charset')) . '"?>';
?>

<?php if ($paged === 0): ?>
<!-- Output sitemap index -->
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php for ($i = 1; $i <= $total_pages; $i++): ?>
  <sitemap>
    <loc><?php echo esc_url(home_url("/sitemap-page-$i.xml")); ?></loc>
    <lastmod><?php echo gmdate('Y-m-d'); ?></lastmod>
  </sitemap>
<?php endfor; ?>
</sitemapindex>

<?php else:
  $offset = ($paged - 1) * $split;
  $args = [
    'post_type'      => 'page',
    'post_status'    => 'publish',
    'orderby'        => 'modified',
    'order'          => 'DESC',
    'posts_per_page' => $split,
    'offset'         => $offset
  ];
  $query = new WP_Query($args);
?>
<!-- Output actual sitemap page -->
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9
        http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd">
<?php while($query->have_posts()): $query->the_post();
  if (!strlen(get_post_meta(get_the_ID(), '_dpc-no-index', true) ?? '')): ?>
<url>
  <loc><![CDATA[<?php echo esc_url(get_permalink()); ?>]]></loc>
  <lastmod><?php echo esc_html(get_post_modified_time('c', true)); ?></lastmod>
  <changefreq>weekly</changefreq>
  <priority>0.5</priority>
</url>
<?php endif; endwhile; ?>
</urlset>
<?php endif; ?>
<?php exit; ?>