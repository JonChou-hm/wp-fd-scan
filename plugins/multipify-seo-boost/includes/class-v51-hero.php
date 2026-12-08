<?php
if (!defined('ABSPATH')) exit;
/**
 * V51 page banners: one title / description banner with an illustration for every plugin page.
 * - Same visual language as the dashboard banner (soft lavender background, glass cards, gradient orb).
 * - Illustrations are inline SVG without any text, so they work in every language.
 * - The page's former heading is replaced in the browser (hero-v51.js); its action buttons move into the banner.
 */
final class MPSEO_V51_Hero {
 static function init(){
  add_action('admin_enqueue_scripts',[__CLASS__,'assets'],25);
  add_filter('admin_body_class',[__CLASS__,'body_class']);
 }
 static function body_class($classes){return self::current()?$classes.' mpseo-has-hero':$classes;}
 /** Page key: page slug, plus the settings section when the page is the settings screen. */
 static function key(){
  $page=MPSEO_V800_Studio::current();
  if($page!=='mpseo-settings')return $page;
  $sec=MPSEO_V800_Studio::current_section_param();
  return in_array($sec,['crawl','schema','social','redirects','appearance','breadcrumbs','onpage','analytics','woocommerce','admin','sitemaps_extra','reports'],true)?'mpseo-settings:'.$sec:'mpseo-settings';
 }
 /** Page => [scene, glyph, accent, description]. */
 static function pages(){return [
  'mpseo-priorities'=>['list','flag','violet',__('Find the content to improve, from the lowest score to the highest. Non-indexed scores are flagged separately.','multipify-seo-boost')],
  'mpseo-health'=>['gauge','heart','pink',__('Daily automatic checks of the main settings and local SEO signals.','multipify-seo-boost')],
  'mpseo-notifications'=>['list','bell','amber',__('Priorities calculated from the configuration and the state of the site.','multipify-seo-boost')],
  'mpseo-bulk'=>['list','doc','blue',__('Review the SEO score of every page, post and product and fix titles and descriptions in bulk.','multipify-seo-boost')],
  'mpseo-templates'=>['form','braces','violet',__('Define templates for posts, pages and products. Custom values on each item take precedence.','multipify-seo-boost')],
  'mpseo-links'=>['network','link','blue',__('Identify isolated content, strengthen your cornerstone pages and review suggestions before editing your posts.','multipify-seo-boost')],
  'mpseo-media'=>['image','image','teal',__('Check image ALT texts without physically renaming the files.','multipify-seo-boost')],
  'mpseo-content-decay'=>['chart_down','refresh','amber',__('Find aging content that needs an update before it loses visibility.','multipify-seo-boost')],
  'mpseo-revisions'=>['timeline','history','violet',__('Local history of title, description, keyword and score changes.','multipify-seo-boost')],


  'mpseo-indexing'=>['tree','sitemap','blue',__('Keep the native WordPress sitemap, use the Multipify one or disable both. You control the published content.','multipify-seo-boost')],
  'mpseo-technical'=>['form','eye','teal',__('Indexing control for archives, tracking URL cleanup and a dedicated image sitemap.','multipify-seo-boost')],
  'mpseo-indexing-inspector'=>['url','search','green',__('Check how your recent content will be indexed: canonical, robots and sitemap.','multipify-seo-boost')],
  'mpseo-settings:crawl'=>['gauge','zap','teal',__('Clean up the code of your pages and control how search engines and AI bots crawl your site.','multipify-seo-boost')],
  'mpseo-settings:schema'=>['code','braces','violet',__('Describe your site, organization and content to Google with structured data.','multipify-seo-boost')],
  'mpseo-schema-archives'=>['code','folder','blue',__('Set global values. Settings entered on a page or taxonomy take precedence.','multipify-seo-boost')],
  'mpseo-schema-graph'=>['network','share','violet',__('See how your pages, organization and products are linked in a single Schema graph.','multipify-seo-boost')],
  'mpseo-local'=>['map','pin','pink',__('Centralize your business information for structured data and your local presence.','multipify-seo-boost')],
  'mpseo-settings:social'=>['social','share','blue',__('Control how your pages look when they are shared on Facebook, LinkedIn and X.','multipify-seo-boost')],
  'mpseo-redirects'=>['flow','shuffle','violet',__('Manage your 301, 302, 307, 308 redirects and 404 errors.','multipify-seo-boost')],
  'mpseo-automations'=>['flow','repeat','teal',__('Let Multipify keep old URLs, fix 404 errors and update your SEO automatically.','multipify-seo-boost')],
  'mpseo-settings:appearance'=>['url','eye','blue',__('Choose how your pages appear in Google: separator, archives kept out of the index and robots directives.','multipify-seo-boost')],
  'mpseo-settings:breadcrumbs'=>['tree','sitemap','teal',__('Show a breadcrumb trail to visitors and describe it to Google.','multipify-seo-boost')],
  'mpseo-settings:onpage'=>['image','link','green',__('External links, image ALT texts and table of contents improved automatically when your content is displayed.','multipify-seo-boost')],
  'mpseo-settings:analytics'=>['chart','trend','amber',__('Google Analytics 4, Tag Manager, Clarity and search engine verifications without touching your theme.','multipify-seo-boost')],
  'mpseo-settings:woocommerce'=>['card','card','violet',__('Keep cart, checkout and filtered shop pages out of the index and enrich your products.','multipify-seo-boost')],
  'mpseo-settings:admin'=>['grid','gear','pink',__('SEO shortcuts in the admin bar, on the WordPress dashboard and in your content lists.','multipify-seo-boost')],
  'mpseo-settings:sitemaps_extra'=>['tree','sitemap','teal',__('RSS and Google News sitemaps to make Google discover your new and updated content faster.','multipify-seo-boost')],
  'mpseo-settings:reports'=>['list','bell','pink',__('A regular SEO report by email and an alert as soon as an important problem appears.','multipify-seo-boost')],
  'mpseo-keywords'=>['chart','trend','green',__('Follow the Google position, clicks and impressions of your important keywords every day.','multipify-seo-boost')],
  'mpseo-file-editor'=>['code','doc','amber',__('Edit robots.txt and .htaccess safely, with a backup and automatic restore.','multipify-seo-boost')],
  'mpseo-settings:redirects'=>['form','shuffle','amber',__('Enable redirects, the 404 log and their retention period.','multipify-seo-boost')],
  'mpseo-audit'=>['list','search','blue',__('Resumable technical analysis, with paginated results and a network log.','multipify-seo-boost')],
  'mpseo-statistics'=>['chart','trend','blue',__('Summary view of local SEO quality and the available Google data.','multipify-seo-boost')],
  'mpseo-pagespeed'=>['gauge','zap','green',__('Measure the speed and Core Web Vitals of any page on mobile and desktop.','multipify-seo-boost')],
  'mpseo-performance'=>['bars','bulb','amber',__('Compares the last 28 days with the previous 28 days using Google Search Console.','multipify-seo-boost')],
  'mpseo-settings'=>['form','gear','violet',__('Site identity, titles, separators and all the global options of the plugin.','multipify-seo-boost')],
  'mpseo-setup'=>['list','rocket','pink',__('Fill in the site identity, check the requirements, then save your configuration. Advanced settings remain available at any time.','multipify-seo-boost')],
  'mpseo-connections'=>['network','plug','teal',__('Connect your services and see their status in one place. Sensitive credentials are never displayed here.','multipify-seo-boost')],
  'mpseo-import'=>['flow','download','blue',__('Import your titles, descriptions, redirects and social data from your previous SEO plugin.','multipify-seo-boost')],
  'mpseo-tools'=>['grid','wrench','amber',__('Export your settings before a major change and manage maintenance from a single place.','multipify-seo-boost')],
  'mpseo-access'=>['grid','users','violet', __('Choose which roles can edit SEO metadata and use the editorial tools.','multipify-seo-boost') ],
  'mpseo-security'=>['list','shield','green',__('Check the important settings and see plugin events from a single place.','multipify-seo-boost')],
  'mpseo-diagnostics'=>['chart','pulse','teal',__('Check your hosting compatibility, site settings and connected services.','multipify-seo-boost')],
  'mpseo-features'=>['grid','grid','blue',__('Find each feature in the right place. Start by analyzing your content or open a technical tool directly.','multipify-seo-boost')],










 ];}
 static function current(){
  if(!MPSEO_V64_Design::is_mpseo())return null;
  $key=self::key();
  if($key==='mpseo-dashboard'||$key==='')return null;
  $pages=self::pages();
  return $pages[$key]??['list','gear','violet',''];
 }
 static function assets(){
  if(!self::current())return;
  wp_enqueue_style('mpseo-hero',plugins_url('assets/hero-v51.css',MPSEO_FILE),['mpseo-studio'],MPSEO_VERSION);
  wp_enqueue_script('mpseo-hero',plugins_url('assets/hero-v51.js',MPSEO_FILE),[],MPSEO_VERSION,true);
 }
 /** Banner HTML, printed by the Studio header. */
 static function render($section,$title,$section_icon){
  $p=self::current();if(!$p)return;
  list($scene,$glyph,$accent,$desc)=$p;
  echo '<section class="mpseo-hero mpseo-hero--'.esc_attr($scene).' mpseo-accent--'.esc_attr($accent).'" data-mpseo-hero>';
  echo '<div class="mpseo-hero__art" aria-hidden="true">';
  echo self::svg($scene,$glyph,$accent); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG built from constants.
  echo '</div><div class="mpseo-hero__content"><span class="mpseo-hero__eyebrow"><span class="dashicons '.esc_attr($section_icon).'" aria-hidden="true"></span>'.esc_html($section).'</span>';
  echo '<h1 class="mpseo-hero__title">'.esc_html($title).'</h1>';
  if($desc!=='')echo '<p class="mpseo-hero__desc">'.esc_html($desc).'</p>';
  echo '<div class="mpseo-hero__actions" data-mpseo-hero-actions>';
  if(class_exists('MPSEO_V52_Options'))MPSEO_V52_Options::drawer();
  echo '</div></div></section><hr class="wp-header-end">';
  if(class_exists('MPSEO_V52_Options'))MPSEO_V52_Options::drawer_panel();
 }

 /* ===================== Illustration ===================== */
 // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- everything below returns static SVG markup built from constants and numbers.
 const ACCENTS=[
  'violet'=>['#4f7cff','#8b5cf6','#ede9fe'],
  'blue'=>['#2f80ff','#6d5cf6','#e0ecff'],
  'teal'=>['#14b8a6','#3b82f6','#dcf7f3'],
  'pink'=>['#ec4899','#8b5cf6','#fce7f3'],
  'amber'=>['#f59e0b','#f43f5e','#fef3c7'],
  'green'=>['#10b981','#3b82f6','#d1fae5'],
 ];
 /** Stroke glyphs drawn on a 24×24 grid. */
 static function glyph($name){
  $g=[
   'flag'=>'<path d="M5 21V4"/><path d="M5 4h11l-2 4 2 4H5"/>',
   'heart'=>'<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/><path d="M7.5 11.5h2.5l1.2-2.2 1.8 4 1.2-1.8h2.3"/>',
   'bell'=>'<path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15L6 16Z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
   'doc'=>'<path d="M7 3h7l4 4v14H7Z"/><path d="M14 3v4h4M9.5 12h6M9.5 15.5h6M9.5 9h2.5"/>',
   'braces'=>'<path d="M9 4c-2 0-3 1-3 3v2.5c0 1-.8 2.5-2 2.5 1.2 0 2 1.5 2 2.5V17c0 2 1 3 3 3"/><path d="M15 4c2 0 3 1 3 3v2.5c0 1 .8 2.5 2 2.5-1.2 0-2 1.5-2 2.5V17c0 2-1 3-3 3"/>',
   'link'=>'<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
   'image'=>'<rect x="3.5" y="5" width="17" height="14" rx="2.5"/><circle cx="9" cy="10" r="1.7"/><path d="m4 17 5-5 4 4 2.5-2.5L20 18"/>',
   'refresh'=>'<path d="M20 11a8 8 0 0 0-14.3-4.3L4 9"/><path d="M4 4v5h5"/><path d="M4 13a8 8 0 0 0 14.3 4.3L20 15"/><path d="M20 20v-5h-5"/>',
   'history'=>'<path d="M4 12a8 8 0 1 0 2.4-5.7L4 8.5"/><path d="M4 4v4.5h4.5"/><path d="M12 8v4.5l3 2"/>',
   'sparkles'=>'<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8Z"/>',
   'sitemap'=>'<rect x="9" y="3" width="6" height="5" rx="1.2"/><rect x="3" y="16" width="6" height="5" rx="1.2"/><rect x="15" y="16" width="6" height="5" rx="1.2"/><path d="M12 8v4M6 16v-4h12v4"/>',
   'eye'=>'<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/>',
   'search'=>'<circle cx="10.5" cy="10.5" r="6"/><path d="m15 15 5.5 5.5"/>',
   'zap'=>'<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/>',
   'folder'=>'<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
   'share'=>'<circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="m8.2 10.8 7.6-4.1M8.2 13.2l7.6 4.1"/>',
   'pin'=>'<path d="M12 21s7-6.2 7-11.5a7 7 0 0 0-14 0C5 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/>',
   'shuffle'=>'<path d="M3 7h4c4 0 6 10 10 10h4"/><path d="M3 17h4c1.6 0 2.8-1.6 3.8-3.5M13.2 10.5C14.2 8.6 15.4 7 17 7h4"/><path d="m18 4 3 3-3 3M18 14l3 3-3 3"/>',
   'repeat'=>'<path d="M4 11V9a3 3 0 0 1 3-3h13"/><path d="m17 3 3 3-3 3"/><path d="M20 13v2a3 3 0 0 1-3 3H4"/><path d="m7 21-3-3 3-3"/>',
   'gear'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>',
   'rocket'=>'<path d="M5 15c-1.5 1.3-2 4-2 6 2 0 4.7-.5 6-2"/><path d="M9 18 6 15c1-4 4-9 9-11 2-.8 4-.9 5-.9 0 1-.1 3-.9 5-2 5-7 8-11 9Z"/><circle cx="15" cy="9" r="1.8"/>',
   'plug'=>'<path d="M9 2v6M15 2v6M6 8h12v3a6 6 0 0 1-12 0V8ZM12 17v5"/>',
   'download'=>'<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
   'wrench'=>'<path d="M14.5 6.5a4 4 0 0 0 5 5l-9 9a2.1 2.1 0 0 1-3-3l9-9a4 4 0 0 0-2-2Z"/><path d="M14.5 6.5 17 4l3 3-2.5 2.5"/>',
   'users'=>'<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.5 3.2-5.5 6.5-5.5s5.9 2 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.5 5.2"/>',
   'shield'=>'<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
   'pulse'=>'<path d="M3 12h4l2.5-6 4 12 2.5-6H21"/>',
   'grid'=>'<rect x="3.5" y="3.5" width="7" height="7" rx="1.8"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.8"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.8"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.8"/>',
   'key'=>'<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M14 9l2 2"/>',
   'award'=>'<circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 7 5-3 5 3-1.5-7"/>',
   'card'=>'<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19M6.5 15h4"/>',
   'trend'=>'<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
   'bulb'=>'<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2V16h5v-.1c0-.8.4-1.5 1-2A6 6 0 0 0 12 3Z"/>',
   'check'=>'<path d="m5 12 4.5 4.5L19 7"/>',
   'chart'=>'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
  ];
  return $g[$name]??$g['gear'];
 }
 /** A glyph placed at (x,y) with size s (stroke in screen pixels). */
 static function icon($name,$x,$y,$s,$color,$w=2.2){
  $k=$s/24;
  return '<g transform="translate('.$x.' '.$y.') scale('.round($k,4).')" fill="none" stroke="'.$color.'" stroke-width="'.round($w/$k,3).'" stroke-linecap="round" stroke-linejoin="round">'.self::glyph($name).'</g>';
 }
 static function bar($x,$y,$w,$h=7,$fill='#dfe3f3'){return '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="'.($h/2).'" fill="'.$fill.'"/>';}
 static function tile($x,$y,$s,$glyph,$id,$r=12){
  return '<g filter="url(#'.$id.'-sh2)"><rect x="'.$x.'" y="'.$y.'" width="'.$s.'" height="'.$s.'" rx="'.$r.'" fill="#fff" fill-opacity=".92" stroke="#fff"/></g>'
   .'<rect x="'.($x+6).'" y="'.($y+6).'" width="'.($s-12).'" height="'.($s-12).'" rx="'.($r-4).'" fill="url(#'.$id.'-soft)"/>'
   .self::icon($glyph,$x+$s*.27,$y+$s*.27,$s*.46,'url(#'.$id.'-acc)',2.4);
 }
 static function check($cx,$cy,$r=9,$fill='#22c55e'){
  return '<circle cx="'.$cx.'" cy="'.$cy.'" r="'.$r.'" fill="'.$fill.'"/>'.self::icon('check',$cx-$r*.6,$cy-$r*.6,$r*1.2,'#fff',2.2);
 }
 static function sparkle($x,$y,$s,$op=1,$fill='#fff'){
  $a=$s;$b=$s*.22;
  return '<path d="M'.$x.' '.($y-$a).'C'.($x+$b).' '.($y-$b).' '.($x+$b).' '.($y-$b).' '.($x+$a).' '.$y.'C'.($x+$b).' '.($y+$b).' '.($x+$b).' '.($y+$b).' '.$x.' '.($y+$a).'C'.($x-$b).' '.($y+$b).' '.($x-$b).' '.($y+$b).' '.($x-$a).' '.$y.'C'.($x-$b).' '.($y-$b).' '.($x-$b).' '.($y-$b).' '.$x.' '.($y-$a).'Z" fill="'.$fill.'" opacity="'.$op.'"/>';
 }

 static function svg($scene,$glyph,$accent){
  $c=self::ACCENTS[$accent]??self::ACCENTS['violet'];$id='mpseox';
  $o='<svg viewBox="0 0 1200 300" preserveAspectRatio="xMaxYMid slice" xmlns="http://www.w3.org/2000/svg" focusable="false"><defs>'
   .'<linearGradient id="'.$id.'-bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f7f8ff"/><stop offset=".5" stop-color="#eef0ff"/><stop offset="1" stop-color="#e6e0ff"/></linearGradient>'
   .'<linearGradient id="'.$id.'-acc" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$c[0].'"/><stop offset="1" stop-color="'.$c[1].'"/></linearGradient>'
   .'<linearGradient id="'.$id.'-accv" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="'.$c[0].'"/><stop offset="1" stop-color="'.$c[1].'"/></linearGradient>'
   .'<linearGradient id="'.$id.'-area" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="'.$c[1].'" stop-opacity=".32"/><stop offset="1" stop-color="'.$c[0].'" stop-opacity="0"/></linearGradient>'
   .'<linearGradient id="'.$id.'-soft" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$c[2].'"/><stop offset="1" stop-color="#fff"/></linearGradient>'
   .'<radialGradient id="'.$id.'-orb" cx=".35" cy=".3" r=".8"><stop offset="0" stop-color="#fff" stop-opacity=".9"/><stop offset=".18" stop-color="'.$c[0].'"/><stop offset="1" stop-color="'.$c[1].'"/></radialGradient>'
   .'<radialGradient id="'.$id.'-g1" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="'.$c[1].'" stop-opacity=".45"/><stop offset="1" stop-color="'.$c[1].'" stop-opacity="0"/></radialGradient>'
   .'<radialGradient id="'.$id.'-g2" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="'.$c[0].'" stop-opacity=".35"/><stop offset="1" stop-color="'.$c[0].'" stop-opacity="0"/></radialGradient>'
   .'<radialGradient id="'.$id.'-g3" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#f0abfc" stop-opacity=".45"/><stop offset="1" stop-color="#f0abfc" stop-opacity="0"/></radialGradient>'
   .'<filter id="'.$id.'-sh" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="10" stdDeviation="14" flood-color="#4c3fc4" flood-opacity=".16"/></filter>'
   .'<filter id="'.$id.'-sh2" x="-30%" y="-30%" width="160%" height="170%"><feDropShadow dx="0" dy="6" stdDeviation="7" flood-color="#4c3fc4" flood-opacity=".16"/></filter>'
   .'<filter id="'.$id.'-glow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="9"/></filter>'
   .'<pattern id="'.$id.'-dots" width="18" height="18" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1.1" fill="#8b80f0" fill-opacity=".18"/></pattern>'
   .'</defs>';
  // Background: gradient, glows, waves, dotted texture, sparkles.
  $o.='<rect width="1200" height="300" fill="url(#'.$id.'-bg)"/>'
   .'<circle cx="980" cy="70" r="260" fill="url(#'.$id.'-g1)"/><circle cx="700" cy="270" r="220" fill="url(#'.$id.'-g2)"/><circle cx="1180" cy="280" r="200" fill="url(#'.$id.'-g3)"/>'
   .'<rect x="560" y="0" width="640" height="300" fill="url(#'.$id.'-dots)" opacity=".7"/>'
   .'<g fill="none" stroke="#fff" stroke-width="1.6" opacity=".75">'
   .'<path d="M0 230C220 160 380 300 600 220S960 90 1200 170"/><path d="M0 255C240 190 400 320 620 245S980 120 1200 205" opacity=".7"/>'
   .'<path d="M0 205C200 140 420 260 640 190S940 60 1200 120" opacity=".5"/></g>'
   .'<g fill="none" stroke="'.$c[1].'" stroke-width="1.2" opacity=".18"><path d="M300 300C500 210 640 260 820 190S1080 120 1200 60"/><path d="M380 300C560 230 700 275 860 215S1100 160 1200 110"/></g>';
  // Main glass panel.
  $px=700;$py=46;$pw=330;$ph=208;
  $o.='<g filter="url(#'.$id.'-sh)"><rect x="'.$px.'" y="'.$py.'" width="'.$pw.'" height="'.$ph.'" rx="20" fill="#fff" fill-opacity=".9" stroke="#fff" stroke-width="1.5"/></g>'
   .'<rect x="'.($px+18).'" y="'.($py+18).'" width="30" height="30" rx="9" fill="url(#'.$id.'-acc)"/>'.self::icon($glyph,$px+24,$py+24,18,'#fff',2.1)
   .self::bar($px+58,$py+22,108,9,'#1d2550').self::bar($px+58,$py+37,70,6,'#c9cfe6')
   .'<rect x="'.($px+$pw-74).'" y="'.($py+22).'" width="56" height="22" rx="11" fill="#dcfce7"/>'.self::icon('trend',$px+$pw-66,$py+26,14,'#16a34a',2.2).self::bar($px+$pw-48,$py+30,22,6,'#86efac');
  $o.=self::panel($scene,$px+18,$py+64,$pw-36,$ph-82,$id,$c);
  // Orb with the page glyph.
  $o.='<circle cx="1105" cy="96" r="70" fill="'.$c[1].'" opacity=".28" filter="url(#'.$id.'-glow)"/>'
   .'<circle cx="1100" cy="92" r="56" fill="url(#'.$id.'-orb)" stroke="#fff" stroke-opacity=".7" stroke-width="2"/>'
   .'<ellipse cx="1082" cy="66" rx="22" ry="11" fill="#fff" opacity=".35" transform="rotate(-28 1082 66)"/>'
   .self::icon($glyph,1077,69,46,'#fff',3.4);
  // Floating cards.
  $o.='<g filter="url(#'.$id.'-sh2)"><rect x="1046" y="178" width="140" height="74" rx="16" fill="#fff" fill-opacity=".94" stroke="#fff"/></g>'
   .self::check(1072,204,12).self::bar(1092,197,78,8,'#1d2550').self::bar(1092,212,52,6,'#d6dbee')
   .self::bar(1062,230,108,6,'#e7e9f6').'<rect x="1062" y="230" width="72" height="6" rx="3" fill="url(#'.$id.'-acc)"/>';
  $o.=self::tile(626,34,58,'chart',$id).self::tile(1022,20,44,'search',$id,11);
  $o.=self::sparkle(1012,58,10,.95).self::sparkle(664,128,7,.9).self::sparkle(1176,40,8,.9).self::sparkle(1030,280,6,.8).self::sparkle(612,240,9,.85,'#c4b5fd').self::sparkle(986,40,5,.8,'#c4b5fd');
  return $o.'</svg>';
 }
 /** Content of the main panel for each scene, inside the box (x,y,w,h). */
 static function panel($scene,$x,$y,$w,$h,$id,$c){
  $A='url(#'.$id.'-acc)';$o='';
  switch($scene){
   case 'list':
    $rows=[[1,.78],[1,.64],[0,.7],[0,.5]];
    foreach($rows as $i=>$r){$ry=$y+8+$i*31;
     $o.='<rect x="'.$x.'" y="'.($ry-9).'" width="'.$w.'" height="26" rx="9" fill="'.($i===0?$c[2]:'#f6f7fc').'"/>';
     $o.=$r[0]?self::check($x+14,$ry+4,8):'<circle cx="'.($x+14).'" cy="'.($ry+4).'" r="7.5" fill="none" stroke="#c7cce3" stroke-width="2"/>';
     $o.=self::bar($x+30,$ry,round(($w-110)*$r[1]),7,'#2a3363').'<rect x="'.($x+$w-64).'" y="'.($ry-3).'" width="54" height="13" rx="6.5" fill="'.($r[0]?'#dcfce7':'#fde68a').'"/>';
    }
    break;
   case 'gauge':
    $cx=$x+88;$cy=$y+104;$r=72;
    $o.='<path d="M'.($cx-$r).' '.$cy.'A'.$r.' '.$r.' 0 0 1 '.($cx+$r).' '.$cy.'" fill="none" stroke="#eceefa" stroke-width="16" stroke-linecap="round"/>';
    $ang=deg2rad(180-0.78*180);$ex=$cx+$r*cos($ang);$ey=$cy-$r*sin($ang);
    $o.='<path d="M'.($cx-$r).' '.$cy.'A'.$r.' '.$r.' 0 0 1 '.round($ex,1).' '.round($ey,1).'" fill="none" stroke="'.$A.'" stroke-width="16" stroke-linecap="round"/>';
    $o.='<circle cx="'.round($ex,1).'" cy="'.round($ey,1).'" r="7" fill="#fff" stroke="'.$c[1].'" stroke-width="3"/>';
    $o.=self::bar($cx-30,$cy-34,60,14,'#1d2550').self::bar($cx-20,$cy-12,40,7,'#c9cfe6');
    foreach([[.9,'#22c55e'],[.7,$c[0]],[.45,'#f59e0b']] as $i=>$b){$by=$y+18+$i*30;
     $o.=self::bar($x+186,$by,90,7,'#e7e9f6').'<rect x="'.($x+186).'" y="'.$by.'" width="'.round(90*$b[0]).'" height="7" rx="3.5" fill="'.$b[1].'"/>'.self::bar($x+186,$by-13,46,6,'#cdd2e8');}
    break;
   case 'chart': case 'chart_down':
    for($i=0;$i<4;$i++)$o.='<path d="M'.$x.' '.($y+20+$i*30).'H'.($x+$w).'" stroke="#eef0f8" stroke-width="1.5"/>';
    $pts=$scene==='chart'?[[0,98],[.14,86],[.28,92],[.42,64],[.56,70],[.7,44],[.85,36],[1,12]]:[[0,24],[.14,30],[.28,22],[.42,48],[.56,58],[.7,52],[.85,82],[1,96]];
    $d='';foreach($pts as $i=>$p){$d.=($i?'L':'M').round($x+$p[0]*$w,1).' '.($y+$p[1]);}
    $o.='<path d="'.$d.'L'.($x+$w).' '.($y+$h).'L'.$x.' '.($y+$h).'Z" fill="url(#'.$id.'-area)"/><path d="'.$d.'" fill="none" stroke="'.$A.'" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round"/>';
    foreach($pts as $i=>$p){if($i%2)$o.='<circle cx="'.round($x+$p[0]*$w,1).'" cy="'.($y+$p[1]).'" r="4" fill="#fff" stroke="'.$c[1].'" stroke-width="2.5"/>';}
    $l=end($pts);$o.='<circle cx="'.($x+$w).'" cy="'.($y+$l[1]).'" r="10" fill="'.$c[1].'" opacity=".25"/><circle cx="'.($x+$w).'" cy="'.($y+$l[1]).'" r="5" fill="'.$c[1].'"/>';
    break;
   case 'bars':
    $hs=[.35,.55,.42,.7,.6,.85,.95];$bw=($w-6*12)/7;
    foreach($hs as $i=>$v){$bh=round(($h-14)*$v);$bx=round($x+$i*($bw+12),1);
     $o.='<rect x="'.$bx.'" y="'.($y+$h-$bh-6).'" width="'.round($bw,1).'" height="'.$bh.'" rx="7" fill="'.($i>=5?'url(#'.$id.'-accv)':'#e3e6f6').'"/>';}
    $o.='<path d="M'.$x.' '.($y+$h-3).'H'.($x+$w).'" stroke="#e4e7f3" stroke-width="2"/>';
    break;
   case 'tree':
    $cx=$x+$w/2;$o.='<g stroke="#c9cff0" stroke-width="2.2" fill="none"><path d="M'.$cx.' '.($y+30).'V'.($y+48).'M'.($x+40).' '.($y+68).'V'.($y+48).'H'.($x+$w-40).'V'.($y+68).'M'.$cx.' '.($y+48).'V'.($y+68).'"/>';
    foreach([$x+40,$cx,$x+$w-40] as $nx)$o.='<path d="M'.$nx.' '.($y+92).'V'.($y+104).'M'.($nx-22).' '.($y+116).'V'.($y+104).'H'.($nx+22).'V'.($y+116).'"/>';
    $o.='</g><rect x="'.($cx-36).'" y="'.$y.'" width="72" height="30" rx="9" fill="'.$A.'"/>'.self::bar($cx-22,$y+12,44,6,'#fff');
    foreach([$x+40,$cx,$x+$w-40] as $nx){$o.='<rect x="'.($nx-30).'" y="'.($y+68).'" width="60" height="24" rx="8" fill="#fff" stroke="'.$c[0].'" stroke-opacity=".5" stroke-width="1.8"/>'.self::bar($nx-18,$y+77,36,6,'#9aa3cf');
     foreach([-22,22] as $dx)$o.='<rect x="'.($nx+$dx-12).'" y="'.($y+116).'" width="24" height="16" rx="5" fill="'.$c[2].'"/>';}
    break;
   case 'code':
    $o.='<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="12" fill="#1c2147"/>';
    $lines=[[0,[[40,'#c4b5fd']]],[1,[[34,'#7dd3fc'],[60,'#fcd34d']]],[1,[[46,'#7dd3fc'],[80,'#86efac']]],[2,[[30,'#7dd3fc'],[52,'#f9a8d4']]],[2,[[40,'#7dd3fc'],[70,'#86efac']]],[1,[[20,'#c4b5fd']]]];
    foreach($lines as $i=>$l){$lx=$x+16+$l[0]*18;$ly=$y+14+$i*17;$o.='<circle cx="'.($x+8).'" cy="'.($ly+3).'" r="1.5" fill="#4b528a"/>';
     foreach($l[1] as $seg){$o.=self::bar($lx,$ly,$seg[0],6,$seg[1]);$lx+=$seg[0]+8;}}
    $o.='<rect x="'.($x+$w-64).'" y="'.($y+$h-30).'" width="52" height="20" rx="10" fill="#22c55e" fill-opacity=".2"/>'.self::check($x+$w-50,$y+$h-20,7);
    break;
   case 'flow':
    $o.='<rect x="'.$x.'" y="'.($y+8).'" width="104" height="48" rx="12" fill="#f4f5fb" stroke="#e1e4f2"/>'.self::bar($x+14,$y+22,60,7,'#9aa3cf').self::bar($x+14,$y+36,38,6,'#cfd4ea');
    $o.='<rect x="'.($x+$w-110).'" y="'.($y+8).'" width="110" height="48" rx="12" fill="'.$A.'"/>'.self::bar($x+$w-96,$y+22,62,7,'#fff').self::bar($x+$w-96,$y+36,40,6,'#ffffffaa');
    $o.='<path d="M'.($x+112).' '.($y+32).'H'.($x+$w-122).'" stroke="'.$c[1].'" stroke-width="3" stroke-dasharray="6 6" stroke-linecap="round"/><path d="m'.($x+$w-130).' '.($y+24).' 8 8-8 8" fill="none" stroke="'.$c[1].'" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>';
    $o.='<rect x="'.($x+$w/2-22).'" y="'.($y+20).'" width="44" height="24" rx="12" fill="#fff" stroke="'.$c[0].'" stroke-opacity=".35"/>'.self::bar($x+$w/2-12,$y+29,24,6,$c[1]);
    for($i=0;$i<2;$i++){$ry=$y+74+$i*28;$o.='<rect x="'.$x.'" y="'.$ry.'" width="'.$w.'" height="22" rx="8" fill="#f6f7fc"/>'.self::bar($x+12,$ry+8,80,6,'#9aa3cf').self::icon('shuffle',$x+108,$ry+3,16,$c[1],2).self::bar($x+134,$ry+8,90,6,'#9aa3cf').self::check($x+$w-14,$ry+11,7);}
    break;
   case 'form':
    foreach([1,1,0,1] as $i=>$on){$ry=$y+4+$i*32;
     $o.=self::bar($x,$ry+4,[120,96,140,84][$i],7,'#2a3363').self::bar($x,$ry+16,[80,120,70,100][$i],5,'#cfd4ea');
     $o.='<rect x="'.($x+$w-44).'" y="'.($ry+2).'" width="44" height="22" rx="11" fill="'.($on?$A:'#e4e7f3').'"/><circle cx="'.($x+$w-($on?13:31)).'" cy="'.($ry+13).'" r="8" fill="#fff"/>';
     if($i<3)$o.='<path d="M'.$x.' '.($ry+30).'H'.($x+$w).'" stroke="#eef0f8"/>';}
    break;
   case 'image':
    $o.='<rect x="'.$x.'" y="'.$y.'" width="150" height="'.$h.'" rx="12" fill="url(#'.$id.'-soft)" stroke="#e1e4f2"/>'
     .'<circle cx="'.($x+108).'" cy="'.($y+30).'" r="13" fill="#fcd34d"/>'
     .'<path d="M'.$x.' '.($y+$h-14).'l42-50 30 32 22-22 56 54H'.$x.'Z" fill="'.$A.'" opacity=".85"/>'
     .'<rect x="'.($x+10).'" y="'.($y+$h-30).'" width="42" height="20" rx="6" fill="#fff"/>'.self::bar($x+18,$y+$h-23,26,6,$c[1]);
    for($i=0;$i<3;$i++){$ry=$y+8+$i*40;$o.=self::bar($x+166,$ry,$w-200,7,'#2a3363').self::bar($x+166,$ry+14,$w-230,6,'#cfd4ea').self::check($x+$w-12,$ry+6,8,$i<2?'#22c55e':'#f59e0b');}
    break;
   case 'timeline':
    $o.='<path d="M'.($x+12).' '.($y+4).'V'.($y+$h-4).'" stroke="#e1e4f2" stroke-width="3"/>';
    for($i=0;$i<4;$i++){$ry=$y+10+$i*31;$o.='<circle cx="'.($x+12).'" cy="'.($ry+4).'" r="7" fill="'.($i===0?$c[1]:'#fff').'" stroke="'.$c[1].'" stroke-width="2.5"/>'
     .'<rect x="'.($x+30).'" y="'.($ry-6).'" width="'.($w-30).'" height="24" rx="8" fill="'.($i===0?$c[2]:'#f6f7fc').'"/>'.self::bar($x+42,$ry+2,[130,100,150,90][$i],7,'#2a3363').self::bar($x+$w-58,$ry+2,44,7,'#cfd4ea');}
    break;
   case 'network':
    $n=[[.5,.5,20,1],[.1,.2,11,0],[.12,.82,11,0],[.88,.18,11,0],[.9,.8,11,0],[.32,.06,8,0],[.7,.95,8,0]];
    $cx=$x+$w*.5;$cy=$y+$h*.5;$o.='<g stroke="#c9cff0" stroke-width="2.2">';
    foreach($n as $i=>$p){if($i)$o.='<path d="M'.$cx.' '.$cy.'L'.round($x+$p[0]*$w,1).' '.round($y+$p[1]*$h,1).'"/>';}
    $o.='<path d="M'.round($x+.1*$w).' '.round($y+.2*$h).'L'.round($x+.32*$w).' '.round($y+.06*$h).'M'.round($x+.9*$w).' '.round($y+.8*$h).'L'.round($x+.7*$w).' '.round($y+.95*$h).'"/></g>';
    foreach($n as $i=>$p){$nx=round($x+$p[0]*$w,1);$ny=round($y+$p[1]*$h,1);
     $o.=$p[3]?'<circle cx="'.$nx.'" cy="'.$ny.'" r="30" fill="'.$c[1].'" opacity=".15"/><circle cx="'.$nx.'" cy="'.$ny.'" r="'.$p[2].'" fill="'.$A.'"/>'.self::icon('link',$nx-10,$ny-10,20,'#fff',2.2)
      :'<circle cx="'.$nx.'" cy="'.$ny.'" r="'.$p[2].'" fill="#fff" stroke="'.$c[0].'" stroke-width="2.5"/>';}
    break;
   case 'map':
    $o.='<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="12" fill="#eef6f3"/>'
     .'<path d="M'.$x.' '.($y+40).'C'.($x+80).' '.($y+30).' '.($x+120).' '.($y+90).' '.($x+$w).' '.($y+70).'" stroke="#fff" stroke-width="10" fill="none"/>'
     .'<path d="M'.($x+90).' '.$y.'C'.($x+110).' '.($y+60).' '.($x+70).' '.($y+100).' '.($x+100).' '.($y+$h).'" stroke="#fff" stroke-width="8" fill="none"/>'
     .'<rect x="'.($x+180).'" y="'.($y+14).'" width="58" height="34" rx="6" fill="#d7ece4"/><rect x="'.($x+20).'" y="'.($y+80).'" width="50" height="30" rx="6" fill="#d7ece4"/>'
     .'<ellipse cx="'.($x+150).'" cy="'.($y+100).'" rx="26" ry="8" fill="'.$c[1].'" opacity=".22"/>'
     .'<path d="M'.($x+150).' '.($y+100).'c-18-20-28-34-28-48a28 28 0 0 1 56 0c0 14-10 28-28 48Z" fill="'.$A.'"/><circle cx="'.($x+150).'" cy="'.($y+52).'" r="10" fill="#fff"/>';
    break;
   case 'social':
    $o.='<circle cx="'.($x+14).'" cy="'.($y+12).'" r="12" fill="'.$A.'"/>'.self::bar($x+34,$y+5,90,7,'#2a3363').self::bar($x+34,$y+17,56,5,'#cfd4ea')
     .'<rect x="'.$x.'" y="'.($y+32).'" width="'.$w.'" height="70" rx="12" fill="url(#'.$id.'-soft)" stroke="#e1e4f2"/>'
     .'<path d="M'.$x.' '.($y+92).'l60-34 40 22 34-20 '.($w-134).' 32V'.($y+102).'H'.$x.'Z" fill="'.$A.'" opacity=".55"/>'
     .self::bar($x,$y+110,180,7,'#2a3363').self::bar($x,$y+122,120,5,'#cfd4ea');
    foreach([0,1,2] as $i)$o.='<circle cx="'.($x+$w-60+$i*24).'" cy="'.($y+116).'" r="8" fill="'.$c[2].'" stroke="'.$c[0].'" stroke-opacity=".4"/>';
    break;
   case 'grid':
    $tw=($w-24)/3;$th=($h-12)/2;$gl=['doc','search','shuffle','sitemap','gear','shield'];
    for($i=0;$i<6;$i++){$tx=round($x+($i%3)*($tw+12),1);$ty=round($y+intdiv($i,3)*($th+12),1);
     $o.='<rect x="'.$tx.'" y="'.$ty.'" width="'.round($tw,1).'" height="'.round($th,1).'" rx="12" fill="'.($i===0?$c[2]:'#f6f7fc').'" stroke="#e8eaf5"/>'
      .self::icon($gl[$i],$tx+10,$ty+10,18,$c[1],2.1).self::bar($tx+10,$ty+$th-18,round($tw-30),6,'#cfd4ea');}
    break;
   case 'chat':
    $o.='<rect x="'.$x.'" y="'.$y.'" width="170" height="36" rx="14" fill="#f2f3fa"/>'.self::bar($x+14,$y+10,130,6,'#9aa3cf').self::bar($x+14,$y+21,90,6,'#cfd4ea')
     .'<rect x="'.($x+$w-190).'" y="'.($y+46).'" width="190" height="46" rx="14" fill="'.$A.'"/>'.self::bar($x+$w-176,$y+57,150,6,'#fff').self::bar($x+$w-176,$y+69,110,6,'#ffffffb0')
     .'<rect x="'.$x.'" y="'.($y+102).'" width="'.($w-40).'" height="28" rx="14" fill="#fff" stroke="#e1e4f2"/>'.self::bar($x+14,$y+113,120,6,'#cfd4ea')
     .'<circle cx="'.($x+$w-18).'" cy="'.($y+116).'" r="14" fill="'.$A.'"/>'.self::icon('sparkles',$x+$w-27,$y+107,18,'#fff',2);
    break;
   case 'url':
    $o.='<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="34" rx="17" fill="#f2f3fa" stroke="#e1e4f2"/>'.'<circle cx="'.($x+18).'" cy="'.($y+17).'" r="7" fill="#22c55e"/>'.self::bar($x+34,$y+14,170,7,'#7a84b8')
     .'<circle cx="'.($x+$w-17).'" cy="'.($y+17).'" r="13" fill="'.$A.'"/>'.self::icon('search',$x+$w-25,$y+9,16,'#fff',2.2);
    for($i=0;$i<3;$i++){$ry=$y+50+$i*28;$o.=self::check($x+10,$ry+8,8,$i<2?'#22c55e':'#f59e0b').self::bar($x+28,$ry+5,[110,140,90][$i],7,'#2a3363').self::bar($x+$w-90,$ry+5,90,7,'#e3e6f6');}
    break;
   case 'card':
    $o.='<rect x="'.$x.'" y="'.$y.'" width="180" height="'.$h.'" rx="16" fill="'.$A.'"/>'
     .'<circle cx="'.($x+150).'" cy="'.($y+20).'" r="50" fill="#fff" opacity=".08"/>'
     .'<rect x="'.($x+16).'" y="'.($y+20).'" width="30" height="22" rx="5" fill="#fcd34d"/><path d="M'.($x+16).' '.($y+31).'h30M'.($x+31).' '.($y+20).'v22" stroke="#d9a520" stroke-width="1.4"/>'
     .self::bar($x+16,$y+66,120,8,'#ffffffcc').self::bar($x+16,$y+$h-26,60,6,'#ffffff99').self::bar($x+110,$y+$h-26,50,6,'#ffffff99');
    for($i=0;$i<3;$i++){$ry=$y+8+$i*40;$o.=self::check($x+204,$ry+8,8).self::bar($x+220,$ry+5,$w-230,7,'#2a3363').self::bar($x+220,$ry+18,$w-260,5,'#cfd4ea');}
    break;
  }
  return $o;
 }
 // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}
MPSEO_V51_Hero::init();
