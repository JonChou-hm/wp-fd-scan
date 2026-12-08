<?php
global $plugin_dpc;
$module = $plugin_dpc->getModuleInstance('basic', 'sitemaps');

// Get all sitemap entries grouped by section (posts, pages, images, videos, news, etc.)
$sitemaps = $module->getSitemapIndex();

// Output headers
status_header(200);
header('Content-Type: text/xml; charset=UTF-8', true);
echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php
// Output default paginated post/page/custom post type sitemaps
if (isset($sitemaps['default']) && is_array($sitemaps['default'])):
	foreach ($sitemaps['default'] as $item):
?>
	<sitemap>
		<loc><![CDATA[<?php echo esc_url($item['url']); ?>]]></loc>
		<?php if (!empty($item['lastmod'])): ?>
		<lastmod><?php echo esc_html(gmdate('Y-m-d', strtotime($item['lastmod']))); ?></lastmod>
		<?php endif; ?>
	</sitemap>
<?php
	endforeach;
endif;

// Images
if (isset($sitemaps['images']) && is_array($sitemaps['images'])):
	foreach ($sitemaps['images'] as $item):
?>
	<sitemap>
		<loc><![CDATA[<?php echo esc_url($item['url']); ?>]]></loc>
		<?php if (!empty($item['lastmod'])): ?>
		<lastmod><?php echo esc_html(gmdate('Y-m-d', strtotime($item['lastmod']))); ?></lastmod>
		<?php endif; ?>
	</sitemap>
<?php
	endforeach;
endif;

// Videos
if (isset($sitemaps['videos']) && is_array($sitemaps['videos'])):
	foreach ($sitemaps['videos'] as $item):
?>
	<sitemap>
		<loc><![CDATA[<?php echo esc_url($item['url']); ?>]]></loc>
		<?php if (!empty($item['lastmod'])): ?>
		<lastmod><?php echo esc_html(gmdate('Y-m-d', strtotime($item['lastmod']))); ?></lastmod>
		<?php endif; ?>
	</sitemap>
<?php
	endforeach;
endif;

// News
if (isset($sitemaps['news']) && is_array($sitemaps['news'])):
	foreach ($sitemaps['news'] as $item):
?>
	<sitemap>
		<loc><![CDATA[<?php echo esc_url($item['url']); ?>]]></loc>
		<?php if (!empty($item['lastmod'])): ?>
		<lastmod><?php echo esc_html(gmdate('Y-m-d', strtotime($item['lastmod']))); ?></lastmod>
		<?php endif; ?>
	</sitemap>
<?php
	endforeach;
endif;
?>
</sitemapindex>
