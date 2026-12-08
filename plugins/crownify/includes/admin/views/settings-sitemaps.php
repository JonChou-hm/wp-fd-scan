<?php

use DaftPlug\Rankify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionSitemaps" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'XML Sitemaps', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Tell search engines what exists on your site and when it last changed.', 'crownify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingXmlSitemap" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="xmlSitemap" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'XML Sitemap', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'A paginated sitemap index that stays current automatically. Submit /sitemap.xml in Google Search Console and Bing Webmaster Tools. Replaces the core WordPress sitemap when enabled.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Generate an index sitemap at /sitemap.xml, split per post type and taxonomy.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="xmlSitemap" name="xmlSitemap" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'xmlSitemap' ), 'on' );
?>>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "xmlSitemap",
          "value": "on",
          "mode": "visibility"
        }'>
          <div id="settingXmlSitemapExcludeNoindex">
            <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
              <?php 
esc_html_e( 'Noindexed Content', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Listing a page you have marked noindex sends search engines a contradictory signal. Leaving it out is almost always what you want.', 'crownify' );
?>
                </span>
              </button>
            </label>
            <select name="xmlSitemapExcludeNoindex" required="true" data-dp-select='{
              "placeholder": "Select Behaviour"
              }'>
              <option value="on" <?php 
selected( Utils::getSetting( 'xmlSitemapExcludeNoindex' ), 'on' );
?>><?php 
esc_html_e( 'Leave it out of the sitemap', 'crownify' );
?></option>
              <option value="off" <?php 
selected( Utils::getSetting( 'xmlSitemapExcludeNoindex' ), 'off' );
?>><?php 
esc_html_e( 'Include it anyway', 'crownify' );
?></option>
            </select>
          </div>
        </div>
      </div>
      <div id="settingNewsSitemap" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : '' );
?>">
        <label for="newsSitemap" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : '' );
?>
              <?php 
esc_html_e( 'News Sitemap', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Only useful for sites approved in Google News. Lists recent articles in the format Google News expects.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Publish a Google News sitemap for articles from the last 48 hours.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="newsSitemap" name="newsSitemap" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
?>>
            </div>
          </div>
        </label>
      </div>
      <div id="settingVideoSitemap" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : '' );
?>">
        <label for="videoSitemap" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : '' );
?>
              <?php 
esc_html_e( 'Video Sitemap', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Detects videos in your content and publishes a video sitemap with duration, thumbnail and description.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'List embedded and self-hosted videos so they can appear in video results.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="videoSitemap" name="videoSitemap" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
?>>
            </div>
          </div>
        </label>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionCrawling" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'Crawling', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Control what crawlers are allowed to fetch.', 'crownify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingRobotsTxt" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="robotsTxt" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'robots.txt Editor', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Serves a robots.txt generated by Crownify, including a link to your sitemap. A physical robots.txt file on disk always wins.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Manage a virtual robots.txt without touching the filesystem.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="robotsTxt" name="robotsTxt" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'robotsTxt' ), 'on' );
?>>
            </div>
          </div>
        </label>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionRobotsEditor" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'robots.txt', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Extra rules appended to the robots.txt WordPress serves. Nothing is written to disk. Deactivate Crownify and these rules simply stop applying.', 'crownify' );
?>
      </p>
    </div>
    <?php 
if ( class_exists( '\\DaftPlug\\Rankify\\Features\\Robots' ) && \DaftPlug\Rankify\Features\Robots::physicalFileExists() ) {
    ?>
    <div id="alertPhysicalRobotsFile" class="!mt-5 flex gap-x-3 bg-yellow-50 border border-yellow-200 rounded-xl py-3 px-4" role="alert">
      <svg class="size-4 text-yellow-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
        <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
        <path d="M12 9v4"></path>
        <path d="M12 17h.01"></path>
      </svg>
      <div class="grow">
        <h3 class="text-sm font-semibold text-yellow-800">
          <?php 
    esc_html_e( 'A real robots.txt file exists on disk', 'crownify' );
    ?>
        </h3>
        <p class="mt-0.5 text-xs text-yellow-700">
          <?php 
    esc_html_e( 'Your server serves that file directly, so WordPress never generates one and nothing you set here has any effect. Delete robots.txt from your site root to use these settings instead.', 'crownify' );
    ?>
        </p>
      </div>
    </div>
    <?php 
}
?>
    <div class="!mt-5 space-y-6">
      <div id="settingRobotsTxtContent">
        <label for="robotsTxtContent" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
          <?php 
esc_html_e( 'Additional Rules', 'crownify' );
?>
          <button type="button" class="group/tooltip relative ms-1 flex cursor-help" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php 
esc_html_e( 'One directive per line. Lines that are not valid robots.txt directives are dropped, so a stray paste cannot corrupt the served file.', 'crownify' );
?>
            </span>
          </button>
        </label>
        <textarea id="robotsTxtContent" name="robotsTxtContent" rows="8" spellcheck="false" class="py-2 px-3 block w-full border-gray-200 rounded-lg font-mono text-xs placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" placeholder="<?php 
esc_attr_e( "User-agent: SomeBot\nDisallow: /private/", 'crownify' );
?>"><?php 
echo esc_textarea( Utils::getSetting( 'robotsTxtContent' ) );
?></textarea>
      </div>
      <div id="settingRobotsTxtPreview">
        <label class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
          <?php 
esc_html_e( 'Served Output', 'crownify' );
?>
        </label>
        <p class="mb-1.5 text-xs text-gray-500">
          <?php 
printf( 
    /* translators: %s: link to the live robots.txt file. */
    esc_html__( 'Exactly what %s returns right now, including the sitemap reference and any AI crawler rules.', 'crownify' ),
    '<a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" class="underline font-medium text-blue-600">' . esc_html__( 'your robots.txt', 'crownify' ) . '</a>'
 );
?>
        </p>
        <pre class="max-h-64 overflow-auto rounded-lg border border-gray-200 bg-gray-50 p-3 font-mono text-xs leading-5 text-gray-700"><?php 
echo esc_html( ( class_exists( '\\DaftPlug\\Rankify\\Features\\Robots' ) ? \DaftPlug\Rankify\Features\Robots::preview() : '' ) );
?></pre>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionSitemapContent" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'What Goes In The Sitemap', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Each selected type gets its own sitemap file, listed in the index at /sitemap.xml. Types set to noindex or disabled on the Content Types tab are left out automatically.', 'crownify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingXmlSitemapPostTypes">
        <label class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
          <?php 
esc_html_e( 'Post Types', 'crownify' );
?>
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
          <?php 
// Attachments are excluded: their pages redirect to the file, so
// submitting them would list URLs that 301 on every crawl.
foreach ( get_post_types( [
    'public' => true,
], 'objects' ) as $rankifyPostType ) {
    if ( 'attachment' === $rankifyPostType->name ) {
        continue;
    }
    $rankifySelected = Utils::getSetting( 'xmlSitemapPostTypes[' . $rankifyPostType->name . ']' );
    $rankifyCount = (int) wp_count_posts( $rankifyPostType->name )->publish;
    ?>
          <div class="relative rounded-xl border border-gray-200 bg-white px-3 py-2">
            <label for="sitemapPt<?php 
    echo esc_attr( $rankifyPostType->name );
    ?>" class="flex cursor-pointer gap-x-3">
              <div class="grow">
                <h3 class="text-sm font-semibold text-gray-800"><?php 
    echo esc_html( $rankifyPostType->labels->name );
    ?></h3>
                <p class="mt-0.5 text-xs text-gray-500">
                  <?php 
    printf( 
        /* translators: %d: number of published items. */
        esc_html( _n(
            '%d published item',
            '%d published items',
            $rankifyCount,
            'crownify'
        ) ),
        (int) $rankifyCount
     );
    ?>
                </p>
              </div>
              <div class="flex items-center justify-between">
                <div class="relative inline-block">
                  <input type="checkbox" id="sitemapPt<?php 
    echo esc_attr( $rankifyPostType->name );
    ?>" name="xmlSitemapPostTypes[<?php 
    echo esc_attr( $rankifyPostType->name );
    ?>]" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
    checked( $rankifySelected, 'on' );
    ?>>
                </div>
              </div>
            </label>
          </div>
          <?php 
}
?>
        </div>
      </div>
      <div id="settingXmlSitemapTaxonomies">
        <label class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
          <?php 
esc_html_e( 'Taxonomies', 'crownify' );
?>
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
          <?php 
foreach ( get_taxonomies( [
    'public' => true,
], 'objects' ) as $rankifyTaxonomy ) {
    $rankifySelected = Utils::getSetting( 'xmlSitemapTaxonomies[' . $rankifyTaxonomy->name . ']' );
    $rankifyTermCount = wp_count_terms( [
        'taxonomy'   => $rankifyTaxonomy->name,
        'hide_empty' => true,
    ] );
    $rankifyTermCount = ( is_wp_error( $rankifyTermCount ) ? 0 : (int) $rankifyTermCount );
    ?>
          <div class="relative rounded-xl border border-gray-200 bg-white px-3 py-2">
            <label for="sitemapTax<?php 
    echo esc_attr( $rankifyTaxonomy->name );
    ?>" class="flex cursor-pointer gap-x-3">
              <div class="grow">
                <h3 class="text-sm font-semibold text-gray-800"><?php 
    echo esc_html( $rankifyTaxonomy->labels->name );
    ?></h3>
                <p class="mt-0.5 text-xs text-gray-500">
                  <?php 
    printf( 
        /* translators: %d: number of terms that have content. */
        esc_html( _n(
            '%d term with content',
            '%d terms with content',
            $rankifyTermCount,
            'crownify'
        ) ),
        (int) $rankifyTermCount
     );
    ?>
                </p>
              </div>
              <div class="flex items-center justify-between">
                <div class="relative inline-block">
                  <input type="checkbox" id="sitemapTax<?php 
    echo esc_attr( $rankifyTaxonomy->name );
    ?>" name="xmlSitemapTaxonomies[<?php 
    echo esc_attr( $rankifyTaxonomy->name );
    ?>]" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
    checked( $rankifySelected, 'on' );
    ?>>
                </div>
              </div>
            </label>
          </div>
          <?php 
}
?>
        </div>
      </div>
      <div id="settingXmlSitemapImages" class="relative rounded-xl border border-gray-200 bg-white px-3 py-2">
        <label for="xmlSitemapImages" class="flex cursor-pointer gap-x-3">
          <div class="grow">
            <h3 class="text-sm font-semibold text-gray-800"><?php 
esc_html_e( 'Include Images', 'crownify' );
?></h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'List the featured image and any images in the content, so they can appear in image search.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex items-center justify-between">
            <div class="relative inline-block">
              <input type="checkbox" id="xmlSitemapImages" name="xmlSitemapImages" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'xmlSitemapImages' ), 'on' );
?>>
            </div>
          </div>
        </label>
      </div>
      <div id="settingSitemapLinks" class="rounded-xl border border-gray-200 bg-gray-50 px-3 py-2.5">
        <p class="text-xs text-gray-600">
          <?php 
printf( 
    /* translators: 1: sitemap index link, 2: llms.txt link. */
    esc_html__( 'Live now: %1$s and %2$s', 'crownify' ),
    '<a href="' . esc_url( home_url( '/sitemap.xml' ) ) . '" target="_blank" class="font-medium text-blue-600 underline">/sitemap.xml</a>',
    '<a href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" class="font-medium text-blue-600 underline">/llms.txt</a>'
 );
?>
        </p>
      </div>
    </div>
  </fieldset>
</form>
