<?php
if (!defined('ABSPATH')) exit;
/**
 * V52 options: more switches and features, each one wired to a real front-end or admin behaviour.
 * - Every option lives in the main settings (mpseo_settings) and is sanitized by type.
 * - New settings sections: Search appearance, Breadcrumbs, On-page tools, Analytics, WooCommerce, Admin & editor.
 * - Every plugin page gets a "Page options" drawer with the switches that concern it.
 */
final class MPSEO_V52_Options {
 static function boot(){add_action('init',[__CLASS__,'init'],1);}
 static function init(){
  // Search appearance & indexing.
  add_filter('wp_robots',[__CLASS__,'robots'],30);
  add_action('template_redirect',[__CLASS__,'redirects'],5);
  add_action('template_redirect',[__CLASS__,'redirect_404_home'],100);
  add_filter('document_title_separator',[__CLASS__,'sep']);
  add_filter('robots_txt',[__CLASS__,'robots_txt'],30,2);
  if(self::on('crawl_disable_xmlrpc')){add_filter('xmlrpc_enabled','__return_false');add_filter('wp_headers',[__CLASS__,'headers']);}
  // On-page.
  add_filter('the_content',[__CLASS__,'content'],25);
  add_filter('the_content',[__CLASS__,'auto_breadcrumbs'],8);
  add_filter('wp_get_attachment_image_attributes',[__CLASS__,'image_attributes'],20,2);
  add_action('add_attachment',[__CLASS__,'upload_clean']);
  add_shortcode('multipify_toc',[__CLASS__,'toc_shortcode']);
  add_action('wp_enqueue_scripts',[__CLASS__,'front_css']);
  // Social, analytics, verification.
  add_action('wp_head',[__CLASS__,'head'],3);
  add_action('wp_enqueue_scripts',[__CLASS__,'analytics']);
  add_action('wp_body_open',[__CLASS__,'gtm_noscript']);
  // WooCommerce.
  add_filter('woocommerce_structured_data_product',[__CLASS__,'woo_brand'],20);
  if(self::on('woo_hide_generator')){remove_filter('get_the_generator_html','wc_generator_tag',10);remove_filter('get_the_generator_xhtml','wc_generator_tag',10);}
  // Admin.
  add_action('admin_bar_menu',[__CLASS__,'admin_bar'],90);
  add_action('wp_dashboard_setup',[__CLASS__,'dashboard_widget']);
  if(!self::on('admin_list_columns')&&class_exists('MPSEO_V761_List_Scores'))remove_action('admin_init',['MPSEO_V761_List_Scores','register_columns']);
  // 404 log retention.
  add_action('mpseo_v52_daily',[__CLASS__,'daily']);
  if(!wp_next_scheduled('mpseo_v52_daily'))wp_schedule_event(time()+HOUR_IN_SECONDS,'daily','mpseo_v52_daily');
  // Page options drawer.
  add_action('admin_enqueue_scripts',[__CLASS__,'admin_assets'],26);
 }

 /* ===================== Definitions ===================== */
 /** key => [type, default, label, hint, choices|range]. */
 static function schema(){
  static $s=null;if($s!==null)return $s;
  $days=['7'=>__('7 days','multipify-seo-boost'),'30'=>__('30 days','multipify-seo-boost'),'90'=>__('90 days','multipify-seo-boost'),'365'=>__('1 year','multipify-seo-boost'),'0'=>__('Keep forever','multipify-seo-boost')];
  $s=[
   // Search appearance.
   'title_separator'=>['select','–',__('Title separator','multipify-seo-boost'),/* translators: %sep% and %%sep%% are template variables, keep them as they are. */ __('Replaces %sep% / %%sep%% in your titles and WordPress’s default separator.','multipify-seo-boost'),['–'=>'–','-'=>'-','—'=>'—','|'=>'|','·'=>'·','•'=>'•','»'=>'»','›'=>'›','~'=>'~','/'=>'/']],
   'noindex_paginated'=>['bool','0',__('Noindex paginated pages (page 2, 3…)','multipify-seo-boost'),__('Keeps only the first page of archives and the blog in search results.','multipify-seo-boost')],
   'noindex_empty_terms'=>['bool','1',__('Noindex empty categories and tags','multipify-seo-boost'),__('Archives without any published content are not indexed.','multipify-seo-boost')],
   'noindex_attachment'=>['bool','1',__('Noindex attachment pages','multipify-seo-boost'),__('Media pages created by WordPress for each uploaded file.','multipify-seo-boost')],
   'redirect_attachment'=>['bool','1',__('Redirect attachment pages','multipify-seo-boost'),__('301 to the parent content, or to the file itself when the media is not attached.','multipify-seo-boost')],
   'disable_author_archives'=>['bool','0',__('Disable author archives','multipify-seo-boost'),__('301 to the home page. Useful for single-author sites (avoids duplicate content).','multipify-seo-boost')],
   'disable_date_archives'=>['bool','0',__('Disable date archives','multipify-seo-boost'),__('301 to the home page for /2026/10/ type URLs.','multipify-seo-boost')],
   'remove_replytocom'=>['bool','1',__('Remove ?replytocom from URLs','multipify-seo-boost'),__('301 to the clean URL; avoids thousands of duplicate comment URLs.','multipify-seo-boost')],
   'robots_noarchive'=>['bool','0',__('Add “noarchive”','multipify-seo-boost'),__('Asks search engines not to show a cached copy of your pages.','multipify-seo-boost')],
   'robots_max_image_preview'=>['select','large',__('Image preview size in results','multipify-seo-boost'),__('“Large” is recommended for Google Discover and image results.','multipify-seo-boost'),['large'=>__('Large','multipify-seo-boost'),'standard'=>__('Standard','multipify-seo-boost'),'none'=>__('None','multipify-seo-boost')]],
   'robots_max_snippet'=>['select','-1',__('Maximum text snippet length','multipify-seo-boost'),__('Limits the text Google may show under your title.','multipify-seo-boost'),['-1'=>__('No limit','multipify-seo-boost'),'320'=>'320','160'=>'160','0'=>__('No snippet','multipify-seo-boost')]],
   'robots_max_video_preview'=>['select','-1',__('Maximum video preview','multipify-seo-boost'),__('Duration of the animated video preview allowed in results.','multipify-seo-boost'),['-1'=>__('No limit','multipify-seo-boost'),'30'=>__('30 seconds','multipify-seo-boost'),'0'=>__('Static image only','multipify-seo-boost')]],
   'noindex_feeds'=>['bool','1',__('Noindex RSS feeds','multipify-seo-boost'),__('Sends an X-Robots-Tag header so feeds stay readable but out of search results.','multipify-seo-boost')],
   // Crawling.
   'crawl_block_ai_training'=>['bool','0',__('Block AI training crawlers','multipify-seo-boost'),__('Adds robots.txt rules for GPTBot, CCBot, Google-Extended, ClaudeBot, Bytespider, Applebot-Extended and Meta. Search engines are not affected.','multipify-seo-boost')],
   'crawl_disable_feeds'=>['bool','0',__('Disable all RSS feeds','multipify-seo-boost'),__('301 from every feed to the home page. Do not enable it if you use a newsletter or podcast based on RSS.','multipify-seo-boost')],
   'crawl_disable_xmlrpc'=>['bool','0',__('Disable XML-RPC','multipify-seo-boost'),__('Closes xmlrpc.php, often targeted by bots. Keep it if you use the Jetpack or WordPress mobile app.','multipify-seo-boost')],
   'crawl_block_search_spam'=>['bool','1',__('Block internal search spam','multipify-seo-boost'),__('Searches containing links or very long text return a 404 instead of an indexable page.','multipify-seo-boost')],
   // Breadcrumbs.
   'bc_enabled'=>['bool','1',__('Enable breadcrumbs','multipify-seo-boost'),__('Shortcode [multipify_breadcrumbs] or automatic insertion below.','multipify-seo-boost')],
   'bc_auto_posts'=>['bool','0',__('Show automatically on posts','multipify-seo-boost'),__('Inserted above the post content, without editing your theme.','multipify-seo-boost')],
   'bc_auto_pages'=>['bool','0',__('Show automatically on pages','multipify-seo-boost'),__('Inserted above the page content (except the home page).','multipify-seo-boost')],
   'bc_show_home'=>['bool','1',__('Show the home link','multipify-seo-boost'),''],
   'bc_show_current'=>['bool','1',__('Show the current page','multipify-seo-boost'),__('Last item, without a link.','multipify-seo-boost')],
   'bc_bold_current'=>['bool','1',__('Current page in bold','multipify-seo-boost'),''],
   'bc_home_label'=>['text','',__('Home label','multipify-seo-boost'),__('Empty = “Home” in the visitor’s language.','multipify-seo-boost')],
   'bc_prefix'=>['text','',__('Text before the breadcrumbs','multipify-seo-boost'),__('Example: “You are here:”. Empty = nothing.','multipify-seo-boost')],
   'bc_separator'=>['select','›',__('Separator','multipify-seo-boost'),'',['›'=>'›','/'=>'/','»'=>'»','>'=>'>','→'=>'→','|'=>'|','•'=>'•']],
   // On-page tools.
   'ext_links_new_tab'=>['bool','0',__('Open external links in a new tab','multipify-seo-boost'),__('Adds target="_blank" and rel="noopener" to links pointing to other sites.','multipify-seo-boost')],
   'ext_links_nofollow'=>['bool','0',__('Add nofollow to external links','multipify-seo-boost'),__('Search engines do not pass authority to the linked sites. Excluded domains below are kept.','multipify-seo-boost')],
   'ext_links_exclude'=>['textarea','',__('Domains without nofollow','multipify-seo-boost'),__('One domain per line, for example: wikipedia.org','multipify-seo-boost')],
   'img_auto_alt'=>['bool','1',__('Fill in missing image ALT texts','multipify-seo-boost'),__('On display only: uses the media title, otherwise the content title. Your files are not changed.','multipify-seo-boost')],
   'img_auto_title'=>['bool','0',__('Add a title attribute to images','multipify-seo-boost'),__('Copies the ALT text into the title attribute when it is missing.','multipify-seo-boost')],
   'img_upload_clean'=>['bool','1',__('Clean names of uploaded images','multipify-seo-boost'),__('“robe-mariee_dentelle-2.jpg” becomes the title “Robe mariee dentelle” and fills in the ALT text if empty.','multipify-seo-boost')],
   'toc_enabled'=>['bool','1',__('Enable the table of contents','multipify-seo-boost'),__('Shortcode [multipify_toc] anywhere in your content.','multipify-seo-boost')],
   'toc_auto'=>['bool','0',__('Insert the table of contents automatically','multipify-seo-boost'),__('In posts, before the first H2 heading.','multipify-seo-boost')],
   'toc_min'=>['int','3',__('Minimum number of headings','multipify-seo-boost'),__('The automatic table of contents only appears from this number of H2/H3 headings.','multipify-seo-boost'),[2,20]],
   'toc_title'=>['text','',__('Table of contents title','multipify-seo-boost'),__('Empty = “Contents” in the visitor’s language.','multipify-seo-boost')],
   'toc_collapsed'=>['bool','0',__('Collapsed by default','multipify-seo-boost'),__('Visitors open it with one click.','multipify-seo-boost')],
   'heading_anchors'=>['bool','1',__('Add anchors to headings','multipify-seo-boost'),__('Each H2/H3 receives an id: useful for the table of contents and “jump to” links in Google.','multipify-seo-boost')],
   // Social.
   'social_first_image'=>['bool','1',__('Use the first content image','multipify-seo-boost'),__('When a post has no featured image, the first image of its content is shared before the default image.','multipify-seo-boost')],
   'social_article_meta'=>['bool','1',__('Article section and tags','multipify-seo-boost'),__('article:section and article:tag on posts (publication dates are always included).','multipify-seo-boost')],
   'social_x_site'=>['text','',__('X / Twitter account of the site','multipify-seo-boost'),__('Example: @multipify. Added as twitter:site.','multipify-seo-boost')],
   'social_fb_app_id'=>['text','',__('Facebook App ID','multipify-seo-boost'),__('Optional, for Facebook sharing statistics.','multipify-seo-boost')],
   // Analytics & verification.
   'ga4_id'=>['text','',__('Google Analytics 4 measurement ID','multipify-seo-boost'),__('Format G-XXXXXXXXXX. Loads gtag.js asynchronously.','multipify-seo-boost')],
   'gtm_id'=>['text','',__('Google Tag Manager container','multipify-seo-boost'),__('Format GTM-XXXXXXX. Do not combine with GA4 above if GA4 is already in your container.','multipify-seo-boost')],
   'tracking_exclude_staff'=>['bool','1',__('Do not track logged-in editors','multipify-seo-boost'),__('Your own visits as an administrator or editor are not counted.','multipify-seo-boost')],
   'clarity_enabled'=>['bool','1',__('Load Microsoft Clarity','multipify-seo-boost'),__('Uses the Clarity ID entered in Webmaster settings.','multipify-seo-boost')],
   'yandex'=>['text','',__('Yandex verification','multipify-seo-boost'),__('Code of the yandex-verification tag.','multipify-seo-boost')],
   'baidu'=>['text','',__('Baidu verification','multipify-seo-boost'),__('Code of the baidu-site-verification tag.','multipify-seo-boost')],
   'ahrefs'=>['text','',__('Ahrefs verification','multipify-seo-boost'),__('Code of the ahrefs-site-verification tag.','multipify-seo-boost')],
   // Redirects & 404.
   'log404_ignore_bots'=>['bool','1',__('Ignore bots in the 404 log','multipify-seo-boost'),__('Crawlers and scripts do not fill the log.','multipify-seo-boost')],
   'log404_ignore_probes'=>['bool','1',__('Ignore hacking attempts and files','multipify-seo-boost'),__('.php, .env, wp-login, images, scripts… are not logged.','multipify-seo-boost')],
   'log404_retention'=>['select','90',__('Keep the 404 log for','multipify-seo-boost'),__('Older entries are deleted automatically every day.','multipify-seo-boost'),$days],
   'redirect_404_home'=>['bool','0',__('Redirect remaining 404 errors to the home page','multipify-seo-boost'),__('Careful: Google may treat these redirects as “soft 404”. Prefer specific redirects.','multipify-seo-boost')],
   // WooCommerce.
   'woo_noindex_utility'=>['bool','1',__('Noindex cart, checkout and account','multipify-seo-boost'),__('Pages without search value stay out of results.','multipify-seo-boost')],
   'woo_noindex_filtered'=>['bool','1',__('Noindex sorted and filtered shop pages','multipify-seo-boost'),__('?orderby=, ?filter_…, ?min_price= URLs: avoids thousands of duplicates.','multipify-seo-boost')],
   'woo_hide_generator'=>['bool','1',__('Hide the WooCommerce version','multipify-seo-boost'),__('Removes the generator tag that reveals your version.','multipify-seo-boost')],
   'woo_product_brand'=>['text','',__('Default product brand','multipify-seo-boost'),__('Added to the Product structured data when a product has no brand.','multipify-seo-boost')],
   // Admin & editor.
   'admin_bar_menu'=>['bool','1',__('SEO menu in the admin bar','multipify-seo-boost'),__('Score of the current page and quick tests (rich results, PageSpeed, Facebook).','multipify-seo-boost')],
   'admin_dashboard_widget'=>['bool','1',__('Widget on the WordPress dashboard','multipify-seo-boost'),__('SEO health score and shortcuts on the WordPress home screen.','multipify-seo-boost')],
   'admin_list_columns'=>['bool','1',__('SEO score column in lists','multipify-seo-boost'),__('Posts, pages and products lists.','multipify-seo-boost')],
   // V53.
   'primary_category'=>['bool','1',__('Primary category','multipify-seo-boost'),/* translators: %category% is a permalink tag, keep it as it is. */ __('Choose the main category of a post: used in the URL (%category%), the breadcrumbs and the structured data.','multipify-seo-boost')],
   'remove_category_base'=>['bool','0',__('Remove /category/ from URLs','multipify-seo-boost'),__('example.com/category/dresses/ becomes example.com/dresses/. Old addresses are redirected (301).','multipify-seo-boost')],
   'blocks_enabled'=>['bool','1',__('Multipify blocks in the editor','multipify-seo-boost'),__('FAQ, How-to, Table of contents, Breadcrumbs and HTML sitemap blocks.','multipify-seo-boost')],
   'schema_faq_auto'=>['bool','1',__('Detect questions automatically','multipify-seo-boost'),__('For the FAQPage type: headings ending with “?” and the paragraph that follows become questions and answers when there is no FAQ block.','multipify-seo-boost')],
   'headline_analyzer'=>['bool','1',__('Headline analyzer','multipify-seo-boost'),__('Score of the title while writing: length, number of words, numbers, power and emotional words.','multipify-seo-boost')],
   'prepublish_checklist'=>['bool','1',__('Pre-publish checklist','multipify-seo-boost'),__('Checks the SEO title, description, keyword, image and score just before publishing.','multipify-seo-boost')],
   'keep_modified_option'=>['bool','1',__('“Do not update the modified date” option','multipify-seo-boost'),__('A checkbox in the editor to fix a typo without changing the update date shown to Google.','multipify-seo-boost')],
   'author_social_fields'=>['bool','1',__('Social profiles of authors','multipify-seo-boost'),__('Facebook, X, LinkedIn, Instagram and YouTube fields in user profiles, added to the author’s structured data.','multipify-seo-boost')],
   'site_health_tests'=>['bool','1',__('SEO tests in Site Health','multipify-seo-boost'),__('Adds the Multipify checks to Tools › Site Health.','multipify-seo-boost')],
   'admin_bar_noindex'=>['bool','1',__('Noindex warning in the admin bar','multipify-seo-boost'),__('A red badge when the page you are viewing is hidden from search engines.','multipify-seo-boost')],
   'rss_sitemap'=>['bool','0',__('RSS sitemap','multipify-seo-boost'),__('/sitemap.rss lists the 50 latest updated contents and is declared in robots.txt: Google finds your updates faster.','multipify-seo-boost')],
   'news_sitemap'=>['bool','0',__('Google News sitemap','multipify-seo-boost'),__('/news-sitemap.xml with the posts of the last 48 hours. Only useful for sites accepted in Google News.','multipify-seo-boost')],
   'news_publication'=>['text','',__('Publication name (Google News)','multipify-seo-boost'),__('Empty = site name.','multipify-seo-boost')],
   'report_enabled'=>['bool','0',__('Send an SEO report by email','multipify-seo-boost'),__('Summary of the health score, priorities, 404 errors and Google performance.','multipify-seo-boost')],
   'report_frequency'=>['select','weekly',__('Report frequency','multipify-seo-boost'),'',['weekly'=>__('Every week','multipify-seo-boost'),'monthly'=>__('Every month','multipify-seo-boost')]],
   'report_recipients'=>['text','',__('Recipients','multipify-seo-boost'),__('Email addresses separated by commas. Empty = site administrator email.','multipify-seo-boost')],
   'alerts_enabled'=>['bool','1',__('SEO alerts','multipify-seo-boost'),__('Checked every day; you are warned only once per problem.','multipify-seo-boost')],
   'alerts_email'=>['bool','1',__('Alerts by email','multipify-seo-boost'),__('Sent to the report recipients.','multipify-seo-boost')],
   'alerts_slack'=>['text','',__('Slack webhook URL','multipify-seo-boost'),__('Format https://hooks.slack.com/services/… Leave empty to disable Slack.','multipify-seo-boost')],
   'alert_visibility'=>['bool','1',__('Alert: site hidden from search engines','multipify-seo-boost'),__('“Discourage search engines” is enabled in Settings › Reading.','multipify-seo-boost')],
   'alert_score_drop'=>['bool','1',__('Alert: health score drop','multipify-seo-boost'),__('The SEO health score lost 10 points or more.','multipify-seo-boost')],
   'alert_404_spike'=>['bool','1',__('Alert: peak of 404 errors','multipify-seo-boost'),__('More than 50 new not-found pages in 24 hours.','multipify-seo-boost')],
   'alert_sitemap'=>['bool','1',__('Alert: sitemap unavailable','multipify-seo-boost'),__('Your XML sitemap does not respond correctly.','multipify-seo-boost')],
  ];
  return $s;
 }
 /** New settings sections: slug => [tab label, panel title, help, keys]. */
 static function sections(){return [
  'appearance'=>[__('Search appearance','multipify-seo-boost'),__('How your site appears in Google','multipify-seo-boost'),__('Separator, archives to keep out of the index and robots directives. Each switch is reversible and applies immediately.','multipify-seo-boost'),['title_separator','noindex_paginated','noindex_empty_terms','noindex_attachment','redirect_attachment','disable_author_archives','disable_date_archives','remove_replytocom','noindex_feeds','robots_noarchive','robots_max_image_preview','robots_max_snippet','robots_max_video_preview','remove_category_base','primary_category']],
  'breadcrumbs'=>[__('Breadcrumbs','multipify-seo-boost'),__('Breadcrumb trail','multipify-seo-boost'),__('Shown to visitors and described to Google in the BreadcrumbList structured data.','multipify-seo-boost'),['bc_enabled','bc_auto_posts','bc_auto_pages','bc_show_home','bc_show_current','bc_bold_current','bc_home_label','bc_prefix','bc_separator']],
  'onpage'=>[__('On-page tools','multipify-seo-boost'),__('Links, images and table of contents','multipify-seo-boost'),__('Automatic improvements applied when your content is displayed. Your saved content is never modified.','multipify-seo-boost'),['ext_links_new_tab','ext_links_nofollow','ext_links_exclude','img_auto_alt','img_auto_title','img_upload_clean','toc_enabled','toc_auto','toc_min','toc_title','toc_collapsed','heading_anchors','blocks_enabled']],
  'analytics'=>[__('Analytics','multipify-seo-boost'),__('Measurement and verification','multipify-seo-boost'),__('Add your statistics tools without editing your theme. Codes are only loaded on the public site.','multipify-seo-boost'),['ga4_id','gtm_id','tracking_exclude_staff','clarity_enabled','yandex','baidu','ahrefs']],
  'woocommerce'=>['WooCommerce',__('Store SEO','multipify-seo-boost'),__('Options applied only when WooCommerce is active.','multipify-seo-boost'),['woo_noindex_utility','woo_noindex_filtered','woo_hide_generator','woo_product_brand']],
  'sitemaps_extra'=>[__('More sitemaps','multipify-seo-boost'),__('RSS and Google News sitemaps','multipify-seo-boost'),__('Complements to your XML sitemap to speed up the discovery of new and updated content.','multipify-seo-boost'),['rss_sitemap','news_sitemap','news_publication']],
  'reports'=>[__('Reports & alerts','multipify-seo-boost'),__('Stay informed without opening WordPress','multipify-seo-boost'),__('A regular summary by email and an alert as soon as an important problem appears (email and Slack).','multipify-seo-boost'),['report_enabled','report_frequency','report_recipients','alerts_enabled','alerts_email','alerts_slack','alert_visibility','alert_score_drop','alert_404_spike','alert_sitemap']],
  'admin'=>[__('Admin & editor','multipify-seo-boost'),__('Your working tools','multipify-seo-boost'),__('Choose the SEO shortcuts shown in WordPress.','multipify-seo-boost'),['admin_bar_menu','admin_bar_noindex','admin_dashboard_widget','admin_list_columns','headline_analyzer','prepublish_checklist','keep_modified_option','author_social_fields','site_health_tests']],
 ];}
 /** Options added to existing settings sections. */
 static function extra_keys(){return [
  'social'=>['social_first_image','social_article_meta','social_x_site','social_fb_app_id'],
  'redirects'=>['log404_ignore_bots','log404_ignore_probes','log404_retention','redirect_404_home'],
  'crawl'=>['crawl_block_ai_training','crawl_disable_feeds','crawl_disable_xmlrpc','crawl_block_search_spam'],
  'schema'=>['schema_faq_auto'],
 ];}
 /** Switches shown in the "Page options" drawer of each page (existing keys included). */
 static function page_keys(){return [
  'mpseo-technical'=>['noindex_paginated','noindex_empty_terms','noindex_attachment','redirect_attachment','disable_author_archives','disable_date_archives','remove_replytocom','noindex_feeds','robots_noarchive','robots_max_image_preview','robots_max_snippet'],
  'mpseo-indexing'=>['llms_enabled','rss_sitemap','news_sitemap','crawl_block_ai_training','noindex_feeds','crawl_disable_feeds'],
  'mpseo-indexing-inspector'=>['noindex_paginated','noindex_attachment','noindex_empty_terms'],
  'mpseo-media'=>['img_auto_alt','img_auto_title','img_upload_clean','redirect_attachment','noindex_attachment'],
  'mpseo-links'=>['ext_links_new_tab','ext_links_nofollow','ext_links_exclude','heading_anchors'],
  'mpseo-bulk'=>['primary_category','headline_analyzer','prepublish_checklist','title_separator','title_suffix_enabled','title_suffix_text','admin_list_columns'],
  'mpseo-templates'=>['title_separator','title_suffix_enabled','title_suffix_text','content_post_templates','content_page_templates','content_product_templates','content_term_templates'],
  'mpseo-content-decay'=>['keep_modified_option','toc_enabled','toc_auto','heading_anchors'],
  'mpseo-keywords'=>['report_enabled','report_frequency'],
  'mpseo-file-editor'=>['crawl_block_ai_training','rss_sitemap','news_sitemap'],
  'mpseo-priorities'=>['admin_list_columns','admin_bar_menu'],
  'mpseo-health'=>['alerts_enabled','site_health_tests','admin_dashboard_widget','admin_bar_menu','admin_bar_noindex'],
  'mpseo-notifications'=>['alerts_enabled','alerts_email','alerts_slack','report_enabled','report_frequency'],
  'mpseo-redirects'=>['redirects_enabled','log404_enabled','log404_ignore_bots','log404_ignore_probes','log404_retention','redirect_404_home','remove_replytocom'],
  'mpseo-automations'=>['redirect_attachment','remove_replytocom','log404_retention'],
  'mpseo-schema-archives'=>['schema_taxonomy','schema_author','schema_breadcrumb','noindex_empty_terms'],
  'mpseo-schema-graph'=>['schema_faq_auto','schema_graph_enabled','schema_organization','schema_website','schema_search','schema_webpage','schema_content','schema_breadcrumb','woo_product_brand'],
  'mpseo-local'=>['schema_organization','bc_enabled'],
  'mpseo-audit'=>['admin_bar_menu','admin_list_columns'],
  'mpseo-statistics'=>['report_enabled','report_frequency','ga4_id','gtm_id','tracking_exclude_staff','clarity_enabled'],
  'mpseo-pagespeed'=>['crawl_disable_xmlrpc','cleanup_emoji','cleanup_oembed'],
  'mpseo-performance'=>['ga4_id','tracking_exclude_staff'],
  'mpseo-connections'=>['ga4_id','gtm_id','clarity_enabled','tracking_exclude_staff','yandex','baidu','ahrefs'],
  'mpseo-security'=>['crawl_disable_xmlrpc','crawl_block_search_spam','log404_ignore_probes','woo_hide_generator','cleanup_generator'],
  
  
 ];}
 static function defaults(){$d=[];foreach(self::schema() as $k=>$s)$d[$k]=$s[1];return $d;}
 static function has($k){return isset(self::schema()[$k]);}
 static function get($k){$s=self::schema();return (string)MPSEO_Core::setting($k,$s[$k][1]??'');}
 static function on($k){return self::get($k)==='1';}
 static function clean($k,$raw){
  $s=self::schema()[$k];$raw=(string)$raw;
  switch($s[0]){
   case 'bool':return empty($raw)?'0':'1';
   case 'select':return array_key_exists($raw,$s[4])?$raw:$s[1];
   case 'int':return (string)max($s[4][0],min($s[4][1],(int)$raw));
   case 'textarea':return sanitize_textarea_field($raw);
  }
  $v=sanitize_text_field($raw);
  if($k==='ga4_id')return preg_match('/^G-[A-Z0-9]{4,15}$/',strtoupper($v))?strtoupper($v):'';
  if($k==='gtm_id')return preg_match('/^GTM-[A-Z0-9]{4,12}$/',strtoupper($v))?strtoupper($v):'';
  if($k==='social_x_site')return $v===''?'':'@'.ltrim(preg_replace('/[^A-Za-z0-9_@]/','',$v),'@');
  if($k==='social_fb_app_id')return preg_replace('/\D/','',$v);
  if($k==='alerts_slack')return preg_match('~^https://hooks\.slack\.com/services/[A-Za-z0-9/_-]+$~',$v)?$v:'';
  if($k==='report_recipients'){$list=array_filter(array_map('sanitize_email',array_map('trim',explode(',',$v))),'is_email');return implode(', ',array_slice(array_unique($list),0,10));}
  return mb_substr($v,0,120);
 }
 /** One settings row (same markup as the other settings). */
 static function row($k,$label,$o){
  $s=self::schema()[$k];$name=MPSEO_Core::SETTINGS.'['.$k.']';$val=(string)($o[$k]??$s[1]);
  echo '<tr><th>'.esc_html($label).'</th><td>';
  if($s[0]==='bool'){echo '<input type="hidden" name="'.esc_attr($name).'" value="0"><label><input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked($val,'1',false).'> '.esc_html__('Enable','multipify-seo-boost').'</label>';}
  elseif($s[0]==='select'){echo '<select name="'.esc_attr($name).'">';foreach($s[4] as $v=>$l)echo '<option value="'.esc_attr($v).'" '.selected($val,(string)$v,false).'>'.esc_html($l).'</option>';echo '</select>';}
  elseif($s[0]==='int'){echo '<input class="small-text" type="number" min="'.intval($s[4][0]).'" max="'.intval($s[4][1]).'" name="'.esc_attr($name).'" value="'.esc_attr($val).'">';}
  elseif($s[0]==='textarea'){echo '<textarea class="large-text" rows="3" name="'.esc_attr($name).'">'.esc_textarea($val).'</textarea>';}
  else echo '<input class="regular-text" type="text" name="'.esc_attr($name).'" value="'.esc_attr($val).'">';
  if($s[3]!=='')echo '<p class="description mpseo-field-hint">'.esc_html($s[3]).'</p>';
  echo '</td></tr>';
 }

 /* ===================== Settings page integration ===================== */
 static function extend_groups($groups){
  foreach(self::extra_keys() as $sec=>$keys){if(!isset($groups[$sec]))continue;foreach($keys as $k)$groups[$sec][$k]=self::schema()[$k][2];}
  $new=[];foreach(self::sections() as $slug=>$sec){$g=[$sec[0]];foreach($sec[3] as $k)$g[$k]=self::schema()[$k][2];$new[$slug]=$g;}
  // New sections go before "Advanced".
  $adv=$groups['advanced']??null;unset($groups['advanced']);$groups=array_merge($groups,$new);if($adv)$groups['advanced']=$adv;
  return $groups;
 }
 static function extend_help($help){foreach(self::sections() as $slug=>$sec)$help[$slug]=[$sec[1],$sec[2]];return $help;}
 /** Label of an existing (non-V52) key, for the page drawer. */
 static function legacy_label($k){
  $labels=['llms_enabled'=>__('Publish /llms.txt for AI engines','multipify-seo-boost'),'title_suffix_enabled'=>__('Enable the automatic suffix','multipify-seo-boost'),'title_suffix_text'=>__('Second part of the SEO title','multipify-seo-boost'),
   'content_post_templates'=>__('Posts — Use automatic SEO templates','multipify-seo-boost'),'content_page_templates'=>__('Pages — Use automatic SEO templates','multipify-seo-boost'),'content_product_templates'=>__('WooCommerce products — Use automatic SEO templates','multipify-seo-boost'),'content_term_templates'=>__('Categories and taxonomies — Use automatic SEO templates','multipify-seo-boost'),
   'redirects_enabled'=>__('Enable Multipify redirects','multipify-seo-boost'),'log404_enabled'=>__('Log 404 errors','multipify-seo-boost'),
   'schema_graph_enabled'=>__('Enable the Multipify Schema.org graph','multipify-seo-boost'),'schema_organization'=>__('Business / person identity','multipify-seo-boost'),'schema_website'=>__('Website identity','multipify-seo-boost'),'schema_search'=>__('Internal search action','multipify-seo-boost'),'schema_webpage'=>__('Individual pages','multipify-seo-boost'),'schema_content'=>__('Posts and other content','multipify-seo-boost'),'schema_breadcrumb'=>__('Breadcrumbs','multipify-seo-boost'),'schema_taxonomy'=>__('Category and taxonomy archives','multipify-seo-boost'),'schema_author'=>__('Author profiles','multipify-seo-boost'),
   'ai_daily_limit'=>__('Daily AI quota','multipify-seo-boost')];
  if(isset($labels[$k]))return $labels[$k];
  if(class_exists('MPSEO_V802_Cleanup')){$c=MPSEO_V802_Cleanup::options();if(isset($c[$k]))return $c[$k][0];}
  return $k;
 }

 /* ===================== Page options drawer ===================== */
 static function page_key(){return class_exists('MPSEO_V51_Hero')?MPSEO_V51_Hero::key():'';}
 static function drawer_keys(){
  if(!current_user_can('manage_options'))return [];
  $keys=self::page_keys()[self::page_key()]??[];
  if(!class_exists('WooCommerce'))$keys=array_values(array_filter($keys,function($k){return strpos($k,'woo_')!==0;}));
  return $keys;
 }
 static function admin_assets(){
  if(!self::drawer_keys())return;
  wp_enqueue_script('mpseo-options-drawer',plugins_url('assets/options-v52.js',MPSEO_FILE),[],MPSEO_VERSION,true);
 }
 /** Button for the banner + drawer markup (printed by the banner). */
 static function drawer(){
  $keys=self::drawer_keys();if(!$keys)return;
  echo '<button type="button" class="mpseo-hero-options" data-mpseo-options-open aria-controls="mpseo-options-drawer" aria-expanded="false"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>'.esc_html__('Page options','multipify-seo-boost').' <span class="mpseo-hero-options-count">'.intval(count($keys)).'</span></button>';

 }
 static function drawer_panel(){
  $keys=self::drawer_keys();if(!$keys)return;
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag added by options.php after saving.
  $saved=isset($_GET['settings-updated'])&&$_GET['settings-updated']==='true';
  echo '<div class="mpseo-options-backdrop" data-mpseo-options-close hidden></div><aside id="mpseo-options-drawer" class="mpseo-options-drawer" role="dialog" aria-modal="true" aria-labelledby="mpseo-options-title" hidden>';
  echo '<header><div><span class="mpseo-options-kicker">'.esc_html__('Page options','multipify-seo-boost').'</span><h2 id="mpseo-options-title">'.esc_html__('Enable or disable features','multipify-seo-boost').'</h2><p>'.esc_html__('Changes apply to the whole site as soon as you save.','multipify-seo-boost').'</p></div><button type="button" class="mpseo-options-close" data-mpseo-options-close aria-label="'.esc_attr__('Close','multipify-seo-boost').'"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></header>';
  echo '<form method="post" action="'.esc_url(admin_url('options.php')).'">';
  settings_fields('mpseo_group');
  echo '<input type="hidden" name="mpseo_settings_partial" value="1"><div class="mpseo-options-body mpseo-toggle"><table class="form-table" role="presentation">';
  $o=array_merge(MPSEO_Admin::defaults(),(array)get_option(MPSEO_Core::SETTINGS,[]));$legacy=[];
  foreach($keys as $k){if(self::has($k))self::row($k,self::schema()[$k][2],$o);else $legacy[$k]=self::legacy_label($k);}
  if($legacy)MPSEO_Admin::fields($legacy);
  echo '</table></div><footer><button type="submit" class="button button-primary">'.esc_html__('Save','multipify-seo-boost').'</button><a href="'.esc_url(admin_url('admin.php?page=mpseo-settings')).'">'.esc_html__('All settings','multipify-seo-boost').' →</a></footer></form></aside>';
  if($saved)echo '<div class="mpseo-options-toast" role="status" data-mpseo-toast>'.esc_html__('Options saved.','multipify-seo-boost').'</div>';
 }

 /* ===================== Front-end behaviours ===================== */
 static function sep($sep=''){$v=self::get('title_separator');return $v!==''?$v:($sep?:'–');}
 static function robots($r){
  if(is_admin())return $r;
  $noindex=false;
  if(is_paged()&&self::on('noindex_paginated'))$noindex=true;
  if((is_category()||is_tag()||is_tax())&&self::on('noindex_empty_terms')){$t=get_queried_object();if($t instanceof WP_Term&&(int)$t->count===0)$noindex=true;}
  if(is_attachment()&&self::on('noindex_attachment'))$noindex=true;
  if(class_exists('WooCommerce')){
   if(self::on('woo_noindex_utility')&&((function_exists('is_cart')&&is_cart())||(function_exists('is_checkout')&&is_checkout())||(function_exists('is_account_page')&&is_account_page())))$noindex=true;
   if(self::on('woo_noindex_filtered')&&((function_exists('is_shop')&&is_shop())||(function_exists('is_product_taxonomy')&&is_product_taxonomy()))){
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the presence of public query parameters is checked.
    foreach(array_keys($_GET) as $q){$q=(string)$q;if(in_array($q,['orderby','min_price','max_price','rating_filter'],true)||strpos($q,'filter_')===0||strpos($q,'query_type_')===0){$noindex=true;break;}}
   }
  }
  if($noindex){$r['noindex']=true;unset($r['index']);$r['follow']=true;}
  if(self::on('robots_noarchive'))$r['noarchive']=true;
  if(empty($r['noindex'])){
   $img=self::get('robots_max_image_preview');if($img!=='')$r['max-image-preview']=$img;
   $sn=self::get('robots_max_snippet');if($sn!=='-1')$r['max-snippet']=$sn;
   $vp=self::get('robots_max_video_preview');if($vp!=='-1')$r['max-video-preview']=$vp;
  }
  return $r;
 }
 static function redirects(){
  if(is_admin())return;
  // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public URL parameters, read only to build a clean redirect.
  if(isset($_GET['replytocom'])&&self::on('remove_replytocom')){wp_safe_redirect(remove_query_arg('replytocom'),301);exit;}
  // phpcs:enable WordPress.Security.NonceVerification.Recommended
  if(is_attachment()&&self::on('redirect_attachment')){
   $a=get_queried_object();
   if($a instanceof WP_Post){$parent=$a->post_parent?get_post($a->post_parent):null;$to=($parent&&$parent->post_status==='publish')?get_permalink($parent):wp_get_attachment_url($a->ID);if($to){wp_safe_redirect($to,301);exit;}}
  }
  if(is_author()&&self::on('disable_author_archives')){wp_safe_redirect(home_url('/'),301);exit;}
  if(is_date()&&self::on('disable_date_archives')){wp_safe_redirect(home_url('/'),301);exit;}
  if(is_feed()){
   if(self::on('crawl_disable_feeds')){wp_safe_redirect(home_url('/'),301);exit;}
   if(self::on('noindex_feeds')&&!headers_sent())header('X-Robots-Tag: noindex, follow',true);
  }
  if(is_search()&&self::on('crawl_block_search_spam')){
   $q=(string)get_search_query(false);
   if(mb_strlen($q)>100||preg_match('~https?://|www\.|\.(?:com|ru|cn|xyz|top)\b|[<>{}]~i',$q)){global $wp_query;$wp_query->set_404();status_header(404);nocache_headers();}
  }
 }
 static function redirect_404_home(){
  if(!is_404()||!self::on('redirect_404_home')||is_admin())return;
  $method=isset($_SERVER['REQUEST_METHOD'])&&is_string($_SERVER['REQUEST_METHOD'])?strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))):'GET';
  if($method!=='GET')return;
  $uri=isset($_SERVER['REQUEST_URI'])&&is_string($_SERVER['REQUEST_URI'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])):'';
  if(self::is_probe($uri))return;
  wp_safe_redirect(home_url('/'),301);exit;
 }
 static function headers($h){unset($h['X-Pingback']);return $h;}
 static function robots_txt($out,$public){
  if(!$public||!self::on('crawl_block_ai_training'))return $out;
  $out=rtrim((string)$out)."\n\n# Multipify SEO Boost: AI training crawlers\n";
  foreach(['GPTBot','CCBot','Google-Extended','ClaudeBot','anthropic-ai','Bytespider','Applebot-Extended','meta-externalagent','Omgilibot','Diffbot'] as $bot)$out.="User-agent: {$bot}\nDisallow: /\n\n";
  return $out;
 }
 /** True for URLs that only bots and attack scripts request. */
 static function is_probe($uri){
  $path=strtolower((string)wp_parse_url($uri,PHP_URL_PATH));
  if(preg_match('~\.(php\d?|env|ini|log|sql|bak|old|zip|gz|tar|rar|7z|asp|aspx|jsp|cgi|sh|yml|yaml|git|svn|ds_store|js|css|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|mp4|webm)$~',$path))return true;
  return (bool)preg_match('~(wp-login|xmlrpc|wp-admin|wp-includes|wp-content/plugins|/\.git|/\.well-known/(?!assetlinks|apple)|phpmyadmin|cgi-bin|/vendor/|/config|/backup|/admin\b)~',$path);
 }
 /** Called by the 404 logger: should this hit be ignored? */
 static function skip_404($uri){
  if(self::on('log404_ignore_probes')&&self::is_probe($uri))return true;
  if(self::on('log404_ignore_bots')){$ua=isset($_SERVER['HTTP_USER_AGENT'])&&is_string($_SERVER['HTTP_USER_AGENT'])?sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])):'';if($ua===''||preg_match('~bot|crawl|spider|slurp|curl|wget|python|scrapy|httpclient|java/|go-http|headless|lighthouse|semrush|ahrefs|mj12|petal~i',$ua))return true;}
  return false;
 }
 static function daily(){
  $days=(int)self::get('log404_retention');if($days<=0||!class_exists('MPSEO_Redirects'))return;
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- maintenance of the plugin's own log table.
  $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE last_seen < %s',MPSEO_Redirects::table('404'),gmdate('Y-m-d H:i:s',time()-$days*DAY_IN_SECONDS)));
 }

 /* ----- Content: links, images, headings, table of contents ----- */
 static function main_content(){return !is_admin()&&!is_feed()&&in_the_loop()&&is_main_query()&&is_singular();}
 static function content($html){
  if(!is_string($html)||$html===''||is_admin()||is_feed())return $html;
  $html=self::links_and_images($html);
  $want_toc=self::on('toc_enabled')&&strpos($html,'<!--mpseo-toc-->')!==false;
  $auto=!$want_toc&&self::on('toc_enabled')&&self::on('toc_auto')&&self::main_content()&&is_singular('post');
  if(self::on('heading_anchors')||$want_toc||$auto){
   $heads=[];$used=[];
   $html=preg_replace_callback('~<h([23])([^>]*)>(.*?)</h\1>~is',function($m)use(&$heads,&$used){
    $attrs=$m[2];$text=trim(wp_strip_all_tags($m[3]));if($text==='')return $m[0];
    if(preg_match('~\sid=(["\'])(.*?)\1~i',$attrs,$idm))$id=$idm[2];
    else{$base=sanitize_title($text)?:'section';$id=$base;$n=2;while(isset($used[$id]))$id=$base.'-'.$n++;$attrs.=' id="'.esc_attr($id).'"';}
    $used[$id]=true;$heads[]=[(int)$m[1],$id,$text];
    return '<h'.$m[1].$attrs.'>'.$m[3].'</h'.$m[1].'>';
   },$html);
   if($want_toc)$html=str_replace('<!--mpseo-toc-->',count($heads)>=2?self::toc_html($heads):'',$html);
   elseif($auto&&count($heads)>=(int)self::get('toc_min')){
    $toc=self::toc_html($heads);$pos=stripos($html,'<h2');
    $html=$pos===false?$toc.$html:substr($html,0,$pos).$toc.substr($html,$pos);
   }
  }
  return $html;
 }
 static function toc_shortcode(){return self::on('toc_enabled')?'<!--mpseo-toc-->':'';}
 static function toc_html($heads){
  $title=self::get('toc_title');if($title==='')$title=__('Contents','multipify-seo-boost');
  $o='<nav class="mpseo-toc" aria-label="'.esc_attr($title).'"><details'.(self::on('toc_collapsed')?'':' open').'><summary>'.esc_html($title).'</summary><ol>';
  $open=false;
  foreach($heads as $i=>$h){
   if($h[0]===3&&$i>0&&!$open){$o.='<ol>';$open=true;}
   elseif($h[0]===2&&$open){$o.='</li></ol></li>';$open=false;}
   elseif($i>0)$o.='</li>';
   $o.='<li><a href="#'.esc_attr($h[1]).'">'.esc_html($h[2]).'</a>';
  }
  $o.=$open?'</li></ol></li></ol>':'</li></ol>';
  return $o.'</details></nav>';
 }
 static function links_and_images($html){
  $new_tab=self::on('ext_links_new_tab');$nofollow=self::on('ext_links_nofollow');$alt=self::on('img_auto_alt');$title=self::on('img_auto_title');
  if((!$new_tab&&!$nofollow&&!$alt&&!$title)||!class_exists('WP_HTML_Tag_Processor'))return $html;
  $home=strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST));$home=preg_replace('/^www\./','',$home);
  $exclude=array_filter(array_map(function($l){return preg_replace('/^www\./','',strtolower(trim($l)));},explode("\n",self::get('ext_links_exclude'))));
  $post_title=get_the_title();
  $p=new WP_HTML_Tag_Processor($html);
  while($p->next_tag()){
   $tag=$p->get_tag();
   if($tag==='A'&&($new_tab||$nofollow)){
    $href=(string)$p->get_attribute('href');if(!preg_match('~^https?://~i',$href))continue;
    $host=preg_replace('/^www\./','',strtolower((string)wp_parse_url($href,PHP_URL_HOST)));
    if($host===''||$host===$home||str_ends_with($host,'.'.$home))continue;
    $rel=array_filter(preg_split('/\s+/',strtolower((string)$p->get_attribute('rel'))));
    if($new_tab&&!$p->get_attribute('target')){$p->set_attribute('target','_blank');$rel[]='noopener';}
    if($nofollow){$skip=false;foreach($exclude as $d){if($d!==''&&($host===$d||str_ends_with($host,'.'.$d))){$skip=true;break;}}if(!$skip)$rel[]='nofollow';}
    if($rel)$p->set_attribute('rel',implode(' ',array_unique($rel)));
   }elseif($tag==='IMG'&&($alt||$title)){
    $a=$p->get_attribute('alt');
    if($alt&&($a===null||trim((string)$a)==='')&&$p->get_attribute('role')!=='presentation'){
     $new='';$cls=(string)$p->get_attribute('class');
     if(preg_match('/wp-image-(\d+)/',$cls,$m))$new=get_post_meta((int)$m[1],'_wp_attachment_image_alt',true)?:get_the_title((int)$m[1]);
     if($new==='')$new=$post_title;
     if($new!==''){$p->set_attribute('alt',wp_strip_all_tags($new));$a=$new;}
    }
    if($title&&!$p->get_attribute('title')&&$a)$p->set_attribute('title',wp_strip_all_tags((string)$a));
   }
  }
  return $p->get_updated_html();
 }
 static function image_attributes($attr,$attachment){
  if(is_admin()||!self::on('img_auto_alt'))return $attr;
  if(!isset($attr['alt'])||trim((string)$attr['alt'])===''){
   $alt=get_the_title($attachment);if($alt===''&&$attachment->post_parent)$alt=get_the_title($attachment->post_parent);
   if($alt!=='')$attr['alt']=wp_strip_all_tags($alt);
  }
  if(self::on('img_auto_title')&&empty($attr['title'])&&!empty($attr['alt']))$attr['title']=$attr['alt'];
  return $attr;
 }
 static function upload_clean($id){
  if(!self::on('img_upload_clean')||!wp_attachment_is_image($id))return;
  $file=(string)get_attached_file($id);$name=pathinfo($file,PATHINFO_FILENAME);
  $clean=preg_replace('/-(\d+x\d+|scaled|e\d{10,})$/i','',$name);
  $clean=trim(preg_replace('/\s+/',' ',preg_replace('/[-_.+]+/',' ',$clean)));
  $clean=trim(preg_replace('/\s\d{1,3}$/','',$clean));
  if($clean===''||preg_match('/^(img|dsc|pxl|screenshot|image)\s?\d*$/i',$clean))return;
  $clean=mb_strtoupper(mb_substr($clean,0,1)).mb_substr($clean,1);
  $post=get_post($id);
  if($post&&($post->post_title===''||$post->post_title===$name||sanitize_title($post->post_title)===sanitize_title($name)))wp_update_post(['ID'=>$id,'post_title'=>$clean]);
  if(get_post_meta($id,'_wp_attachment_image_alt',true)==='')update_post_meta($id,'_wp_attachment_image_alt',$clean);
 }
 static function auto_breadcrumbs($html){
  if(!is_string($html)||!self::main_content()||is_front_page()||!self::on('bc_enabled'))return $html;
  $type=get_post_type();
  if(($type==='post'&&self::on('bc_auto_posts'))||($type==='page'&&self::on('bc_auto_pages')))return MPSEO_Core::breadcrumbs().$html;
  return $html;
 }
 static function front_css(){
  $css='';
  if(self::on('toc_enabled'))$css.='.mpseo-toc{margin:1.5em 0;padding:14px 18px;border:1px solid rgba(0,0,0,.1);border-radius:10px;background:rgba(0,0,0,.02)}.mpseo-toc summary{cursor:pointer;font-weight:700}.mpseo-toc ol{margin:.6em 0 0 1.2em;padding:0}.mpseo-toc ol ol{margin-top:.2em}.mpseo-toc li{margin:.25em 0}';
  if(self::on('bc_enabled'))$css.='.mpseo-breadcrumbs{margin:0 0 1em;font-size:.9em}.mpseo-breadcrumbs-sep{margin:0 .4em;opacity:.6}.mpseo-breadcrumbs .is-current{font-weight:700}.mpseo-breadcrumbs-prefix{margin-right:.4em;opacity:.8}';
  if(!class_exists('MPSEO_V53_Blocks')||MPSEO_V53_Blocks::enabled())$css.='.mpseo-faq{margin:1.5em 0}.mpseo-faq-item{border:1px solid rgba(0,0,0,.12);border-radius:10px;margin:.6em 0;padding:0 16px;background:rgba(0,0,0,.015)}.mpseo-faq-item summary{cursor:pointer;font-weight:700;padding:14px 0}.mpseo-faq-answer{padding:0 0 12px}.mpseo-howto{margin:1.5em 0}.mpseo-howto-time{opacity:.75;font-size:.9em}.mpseo-howto-steps{padding-left:1.4em}.mpseo-howto-steps li{margin:.8em 0}';
  if($css===''||is_admin())return;
  wp_register_style('mpseo-front',false,[],MPSEO_VERSION);wp_enqueue_style('mpseo-front');wp_add_inline_style('mpseo-front',$css);
 }

 /* ----- Head: verification, social extras ----- */
 static function head(){
  foreach(['yandex'=>'yandex-verification','baidu'=>'baidu-site-verification','ahrefs'=>'ahrefs-site-verification'] as $k=>$name){$v=self::get($k);if($v!=='')echo '<meta name="'.esc_attr($name).'" content="'.esc_attr($v).'">'."\n";}
  if(MPSEO_Core::setting('social_enabled','1')!=='1')return;
  if(($x=self::get('social_x_site'))!==''&&MPSEO_Core::setting('social_twitter','1')==='1')echo '<meta name="twitter:site" content="'.esc_attr($x).'">'."\n";
  if(($fb=self::get('social_fb_app_id'))!==''&&MPSEO_Core::setting('social_open_graph','1')==='1')echo '<meta property="fb:app_id" content="'.esc_attr($fb).'">'."\n";
  if(is_singular('post')&&self::on('social_article_meta')&&MPSEO_Core::setting('social_open_graph','1')==='1'&&MPSEO_Core::setting('social_post','1')==='1'){
   $p=get_queried_object();if(!($p instanceof WP_Post))return;
   $cats=get_the_category($p->ID);if($cats)echo '<meta property="article:section" content="'.esc_attr($cats[0]->name).'">'."\n";
   foreach(array_slice((array)get_the_tags($p->ID),0,5) as $t){if($t instanceof WP_Term)echo '<meta property="article:tag" content="'.esc_attr($t->name).'">'."\n";}
  }
 }
 /** First image of the content (social fallback). */
 static function first_image($post){
  if(!self::on('social_first_image')||!($post instanceof WP_Post))return '';
  if(preg_match('/wp-image-(\d+)/',$post->post_content,$m)){$u=wp_get_attachment_image_url((int)$m[1],'full');if($u)return $u;}
  if(preg_match('/<img[^>]+src=["\'](https:[^"\']+)["\']/i',$post->post_content,$m))return esc_url_raw($m[1]);
  return '';
 }
 static function track_visitor(){return !(self::on('tracking_exclude_staff')&&is_user_logged_in()&&current_user_can('edit_posts'));}
 static function analytics(){
  if(is_admin()||!self::track_visitor())return;
  $ga=self::get('ga4_id');
  if($ga!==''){
   wp_enqueue_script('mpseo-gtag','https://www.googletagmanager.com/gtag/js?id='.rawurlencode($ga),[],null,['strategy'=>'async','in_footer'=>false]); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the Google script is versioned by Google.
   wp_add_inline_script('mpseo-gtag','window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config",'.wp_json_encode($ga).');','after');
  }
  $gtm=self::get('gtm_id');
  if($gtm!==''){
   wp_register_script('mpseo-gtm',false,[],MPSEO_VERSION,['in_footer'=>false]);wp_enqueue_script('mpseo-gtm');
   wp_add_inline_script('mpseo-gtm','(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer",'.wp_json_encode($gtm).');');
  }
  $clarity=preg_replace('/[^a-z0-9]/i','',(string)MPSEO_Core::setting('clarity',''));
  if($clarity!==''&&self::on('clarity_enabled')){
   wp_register_script('mpseo-clarity',false,[],MPSEO_VERSION,['in_footer'=>false]);wp_enqueue_script('mpseo-clarity');
   wp_add_inline_script('mpseo-clarity','(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script",'.wp_json_encode($clarity).');');
  }
 }
 static function gtm_noscript(){
  $gtm=self::get('gtm_id');if($gtm===''||!self::track_visitor())return;
  echo '<noscript><iframe src="'.esc_url('https://www.googletagmanager.com/ns.html?id='.rawurlencode($gtm)).'" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>';
 }
 static function woo_brand($markup){
  $b=self::get('woo_product_brand');
  if($b!==''&&is_array($markup)&&empty($markup['brand']))$markup['brand']=['@type'=>'Brand','name'=>$b];
  return $markup;
 }

 /* ----- Admin bar & dashboard widget ----- */
 static function admin_bar($bar){
  if(!self::on('admin_bar_menu')||!is_admin_bar_showing()||!current_user_can('edit_posts'))return;
  $title='<span class="ab-icon dashicons dashicons-chart-area" style="top:2px" aria-hidden="true"></span><span class="ab-label">SEO</span>';
  $id=(!is_admin()&&is_singular())?get_queried_object_id():0;
  if($id&&class_exists('MPSEO_V763_Score_Index')){$score=get_post_meta($id,MPSEO_V763_Score_Index::KEY,true);if($score!==''){$s=(int)$score;$color=$s>=80?'#22c55e':($s>=50?'#f59e0b':'#ef4444');$title.=' <span style="display:inline-block;min-width:22px;padding:0 6px;border-radius:9px;background:'.$color.';color:#fff;font-size:11px;line-height:18px;text-align:center">'.$s.'</span>';}}
  $bar->add_node(['id'=>'mpseo-seo','title'=>$title,'href'=>admin_url('admin.php?page=mpseo-dashboard')]);
  $bar->add_node(['parent'=>'mpseo-seo','id'=>'mpseo-seo-dashboard','title'=>esc_html__('SEO dashboard','multipify-seo-boost'),'href'=>admin_url('admin.php?page=mpseo-dashboard')]);
  $bar->add_node(['parent'=>'mpseo-seo','id'=>'mpseo-seo-priorities','title'=>esc_html__('SEO priorities','multipify-seo-boost'),'href'=>admin_url('admin.php?page=mpseo-priorities')]);
  if(!is_admin()){
   global $wp;$url=home_url(add_query_arg([],$wp->request?'/'.$wp->request.'/':'/'));
   if($id&&current_user_can('edit_post',$id))$bar->add_node(['parent'=>'mpseo-seo','id'=>'mpseo-seo-edit','title'=>esc_html__('Edit the SEO of this page','multipify-seo-boost'),'href'=>get_edit_post_link($id)]);
   $tests=[['rich',__('Rich results test','multipify-seo-boost'),'https://search.google.com/test/rich-results?url='],['speed','PageSpeed Insights','https://pagespeed.web.dev/report?url='],['fb',__('Facebook sharing preview','multipify-seo-boost'),'https://developers.facebook.com/tools/debug/?q='],['site',__('Indexed in Google?','multipify-seo-boost'),'https://www.google.com/search?q=site%3A']];
   $bar->add_group(['parent'=>'mpseo-seo','id'=>'mpseo-seo-tests','meta'=>['class'=>'ab-sub-secondary']]);
   foreach($tests as $t)$bar->add_node(['parent'=>'mpseo-seo-tests','id'=>'mpseo-seo-test-'.$t[0],'title'=>esc_html($t[1]),'href'=>$t[2].rawurlencode($url),'meta'=>['target'=>'_blank','rel'=>'noopener']]);
  }
 }
 static function dashboard_widget(){
  if(!self::on('admin_dashboard_widget')||!current_user_can('manage_options'))return;
  wp_add_dashboard_widget('mpseo_v52_widget','Multipify SEO',[__CLASS__,'widget']);
 }
 static function widget(){
  $r=class_exists('MPSEO_Health')?MPSEO_Health::report():[];$score=(int)($r['score']??0);$issues=is_array($r['issues']??null)?count($r['issues']):0;
  $color=$score>=80?'#16a34a':($score>=50?'#d97706':'#dc2626');
  echo '<div style="display:flex;align-items:center;gap:16px"><div style="width:74px;height:74px;border-radius:50%;display:grid;place-items:center;background:conic-gradient('.esc_attr($color).' '.intval($score*3.6).'deg,#e5e7eb 0);"><div style="width:58px;height:58px;border-radius:50%;background:#fff;display:grid;place-items:center;font-size:18px;font-weight:700">'.intval($score).'</div></div><div><strong>'.esc_html__('SEO health score','multipify-seo-boost').'</strong><p style="margin:4px 0 0">';
  /* translators: %d: number of issues. */
  echo esc_html(sprintf(__('Points to check: %d','multipify-seo-boost'),$issues)).'</p></div></div><p style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">';
  foreach([['mpseo-dashboard',__('Dashboard','multipify-seo-boost')],['mpseo-priorities',__('SEO priorities','multipify-seo-boost')],['mpseo-audit',__('SEO audit','multipify-seo-boost')]] as $l)echo '<a class="button" href="'.esc_url(admin_url('admin.php?page='.$l[0])).'">'.esc_html($l[1]).'</a>';
  echo '</p>';
 }
}
MPSEO_V52_Options::boot();
