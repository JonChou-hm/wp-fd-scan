<?php
if (!defined('ABSPATH')) exit;
class MPSEO_RSS_SEO {
 static function init(){add_filter('the_content_feed',[__CLASS__,'content']);add_filter('the_excerpt_rss',[__CLASS__,'content']);}
 static function content($content){$before=MPSEO_Core::setting('rss_before','');$after=MPSEO_Core::setting('rss_after',__('Source: %%POSTLINK%% — %%BLOGLINK%%', 'multipify-seo-boost'));$replace=function($s){$post='<a href="'.esc_url(get_permalink()).'">'.esc_html(get_the_title()).'</a>';$blog='<a href="'.esc_url(home_url('/')).'">'.esc_html(get_bloginfo('name')).'</a>';return str_replace(['%%POSTLINK%%','%%BLOGLINK%%','%%AUTHOR%%','%link%','%site_link%','%title%','%site%','%author%','%date%'],[$post,$blog,esc_html(get_the_author()),$post,$blog,esc_html(get_the_title()),esc_html(get_bloginfo('name')),esc_html(get_the_author()),esc_html(get_the_date())],$s);};return wp_kses_post($replace($before)).$content.wp_kses_post($replace($after));}
}
