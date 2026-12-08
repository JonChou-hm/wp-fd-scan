<?php
if (!defined('ABSPATH')) exit;
/**
 * Crawl & head cleanup: removes WordPress head clutter that wastes crawl budget and front-end bytes.
 * Every option is off by default and can be switched on individually in Réglages > Exploration & IA.
 */
class MPSEO_V802_Cleanup {
 static function options(){return [
  'cleanup_generator'=>[__('Hide the WordPress version', 'multipify-seo-boost'),__('Removes the “generator” tag that exposes the installed version.', 'multipify-seo-boost')],
  'cleanup_rsd'=>[__('Remove the RSD and Windows Live Writer links', 'multipify-seo-boost'),__('Remote editing links that are useless for visitors and search engines.', 'multipify-seo-boost')],
  'cleanup_shortlink'=>[__('Remove the ?p= shortlink', 'multipify-seo-boost'),__('Avoids a duplicate URL for each piece of content.', 'multipify-seo-boost')],
  'cleanup_rest_link'=>[(esc_html__('Remove REST API links from the', 'multipify-seo-boost') . ' <head>'),__('The API stays active; only the discovery links are removed.', 'multipify-seo-boost')],
  'cleanup_oembed'=>[__('Remove oEmbed links', 'multipify-seo-boost'),__('Removes two discovery links per page.', 'multipify-seo-boost')],
  'cleanup_emoji'=>[__('Disable the emoji script', 'multipify-seo-boost'),__('Saves one script and one stylesheet on every page; native emojis are still displayed.', 'multipify-seo-boost')],
  'cleanup_comment_feeds'=>[__('Remove comment feeds', 'multipify-seo-boost'),__('Avoids crawling comment RSS feeds that are often empty.', 'multipify-seo-boost')],
  'cleanup_pingback'=>[__('Disable XML-RPC pingbacks', 'multipify-seo-boost'),__('Removes the X-Pingback header and the pingback method (reduces spam).', 'multipify-seo-boost')],
 ];}
 static function on($k){return MPSEO_Core::setting($k,'0')==='1';}
 static function init(){add_action('init',[__CLASS__,'apply'],1);}
 static function apply(){
  if(is_admin())return;
  if(self::on('cleanup_generator')){remove_action('wp_head','wp_generator');add_filter('the_generator','__return_empty_string');}
  if(self::on('cleanup_rsd')){remove_action('wp_head','rsd_link');remove_action('wp_head','wlwmanifest_link');}
  if(self::on('cleanup_shortlink')){remove_action('wp_head','wp_shortlink_wp_head',10);remove_action('template_redirect','wp_shortlink_header',11);}
  if(self::on('cleanup_rest_link')){remove_action('wp_head','rest_output_link_wp_head',10);remove_action('template_redirect','rest_output_link_header',11);}
  if(self::on('cleanup_oembed')){remove_action('wp_head','wp_oembed_add_discovery_links');}
  if(self::on('cleanup_emoji')){remove_action('wp_head','print_emoji_detection_script',7);remove_action('wp_print_styles','print_emoji_styles');remove_action('wp_enqueue_scripts','wp_enqueue_emoji_styles');add_filter('emoji_svg_url','__return_false');}
  if(self::on('cleanup_comment_feeds')){add_filter('feed_links_show_comments_feed','__return_false');add_filter('post_comments_feed_link_html','__return_empty_string');}
  if(self::on('cleanup_pingback')){
   add_filter('wp_headers',function($h){unset($h['X-Pingback']);return $h;});
   add_filter('xmlrpc_methods',function($m){unset($m['pingback.ping'],$m['pingback.extensions.getPingbacks']);return $m;});
  }
 }
}
