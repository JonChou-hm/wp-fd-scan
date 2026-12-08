<?php
global $plugin_dpc;
$module = $plugin_dpc->getModuleInstance('basic', 'sitemaps');

$paged = intval(get_query_var('s')); // Get current page from rewrite rule
$total_news = $module->getNewsCount();
$split = $module->getSplitCount();
$total_pages = ceil($total_news / $split);

status_header(200);
header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>';

if ($paged === 0) {
    // Output sitemap index (news-sitemap.xml)
    ?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
    <sitemap>
        <loc><?php echo esc_url(home_url("/news-sitemap-$i.xml")); ?></loc>
        <lastmod><?php echo gmdate('Y-m-d'); ?></lastmod>
    </sitemap>
    <?php endfor; ?>
</sitemapindex>
<?php
} else {
    // Output individual news sitemap (news-sitemap-1.xml etc.)
    $query = $module->getNews($split, ($paged - 1) * $split);
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
    <?php while($query->have_posts()): $query->the_post(); $data = $module->getNewsData($post->ID); ?>
    <?php if (!strlen(get_post_meta(get_the_ID(), '_dpc-no-index', true) ?? '')){ ?>
    <url>
        <loc><![CDATA[<?php the_permalink();?>]]></loc>
        <news:news>
          <news:publication>
            <news:name><![CDATA[<?php echo esc_html($module->settings['googlenews']['name']); ?>]]></news:name>
            <news:language><?php $langs = preg_split('/_/', get_locale()) ; if (isset($langs[0])) echo esc_html($langs[0]); ?></news:language>
          </news:publication>

          <?php if (isset($data['access']['Subscription'])):?>
          <news:access>Subscription</news:access>
          <?php elseif (isset($data['access']['Registration'])):?>
          <news:access>Registration</news:access>
          <?php endif;?>

          <?php if (count($data['genre']) > 0):?>
          <news:genres><![CDATA[<?php echo esc_html(implode(', ', $data['genre'])); ?>]]></news:genres>
          <?php endif;?>

          <news:publication_date><?php echo esc_html(mysql2date('Y-m-d', $post->post_modified_gmt, false)); ?></news:publication_date>
          <news:title><![CDATA[<?php the_title(); ?>]]></news:title>

          <?php if (count($data['keywords']) > 0):?>
          <news:keywords><?php echo esc_html(implode(', ', $data['keywords'])); ?></news:keywords>
          <?php endif; ?>
        </news:news>

        <?php foreach ($data['images'] as $image):?>
        <image:image>
            <image:loc><?php echo esc_url($image); ?></image:loc>
        </image:image>
        <?php endforeach;?>
      </url>
    <?php } ?>
    <?php endwhile; ?>
</urlset>
<?php
}
exit;