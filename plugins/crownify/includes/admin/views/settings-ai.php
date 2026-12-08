<?php

use DaftPlug\Rankify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionAnswerEngines" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'Answer Engines', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Make your content easy for ChatGPT, Claude, Perplexity, Gemini and AI Overviews to read and cite.', 'crownify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingLlmsTxt" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="llmsTxt" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'llms.txt', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'A plain-text index of your important pages, plus /llms-full.txt with the text of those same pages. A file of either name already in the site root is served instead.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Publish an /llms.txt map of your site, and /llms-full.txt with the text of those pages.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="llmsTxt" name="llmsTxt" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'llmsTxt' ), 'on' );
?>>
            </div>
          </div>
        </label>
      </div>
      <?php 
$rankifyPhysicalLlms = ( class_exists( '\\DaftPlug\\Rankify\\Features\\LlmsTxt' ) ? \DaftPlug\Rankify\Features\LlmsTxt::physicalFiles() : [] );
if ( !empty( $rankifyPhysicalLlms ) ) {
    ?>
      <div id="alertPhysicalLlmsFile" class="flex gap-x-3 bg-yellow-50 border border-yellow-200 rounded-xl py-3 px-4" role="alert">
        <svg class="size-4 text-yellow-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
          <path d="M12 9v4"></path>
          <path d="M12 17h.01"></path>
        </svg>
        <div class="grow">
          <h3 class="text-sm font-semibold text-yellow-800">
            <?php 
    esc_html_e( 'A real llms file exists on disk', 'crownify' );
    ?>
          </h3>
          <p class="mt-0.5 text-xs text-yellow-700">
            <?php 
    /* translators: %s: comma-separated file names in the site root. */
    $rankifyPhysicalLlmsNotice = __( 'Your server serves %s directly, so WordPress never generates it and the copy Crownify builds is not what visitors get. Delete that file from your site root.', 'crownify' );
    printf( esc_html( $rankifyPhysicalLlmsNotice ), esc_html( implode( ', ', $rankifyPhysicalLlms ) ) );
    ?>
          </p>
        </div>
      </div>
      <?php 
}
?>
      <div id="settingAiCrawlersAllow" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="aiCrawlersAllow" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'Allow AI Crawlers', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Turn this off to block AI training and retrieval crawlers in robots.txt. Blocking them also removes you from AI answers that cite sources.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Let GPTBot, ClaudeBot, PerplexityBot and Google-Extended fetch your content.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="aiCrawlersAllow" name="aiCrawlersAllow" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'aiCrawlersAllow' ), 'on' );
?>>
            </div>
          </div>
        </label>
      </div>
      <div id="settingAeoFaqBlocks" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : '' );
?>">
        <label for="aeoFaqBlocks" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : '' );
?>
              <?php 
esc_html_e( 'Answer Blocks', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Finds question-shaped headings in your content and emits FAQPage markup plus a concise answer summary, which is the format answer engines quote.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Detect question headings and mark the answer up so it can be quoted directly.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="aeoFaqBlocks" name="aeoFaqBlocks" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
?>>
            </div>
          </div>
        </label>
      </div>
      <!-- Free, deliberately: a measurement nobody can see once is a
           measurement nobody trusts. Pro adds identity verification and extends
           the window from 7 days to 90. -->
      <div id="settingAeoCitationTracking" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="aeoCitationTracking" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'AI Crawler Log', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
echo esc_html( ( Utils::hasActivePro() ? __( 'Logs AI crawler visits per URL for 90 days, and confirms each crawler’s identity by reverse DNS or the vendor’s published IP ranges. A user agent alone is a string anyone can send.', 'crownify' ) : __( 'Logs AI crawler visits per URL for the last 7 days. Pro extends this to 90 days and verifies each crawler’s identity, so a spoofed user agent cannot inflate the numbers.', 'crownify' ) ) );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'See which AI assistants are fetching your pages, how often, and which pages.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="aeoCitationTracking" name="aeoCitationTracking" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'aeoCitationTracking' ), 'on' );
?>>
            </div>
          </div>
        </label>
      </div>
      <div id="settingAiReferralTracking" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : '' );
?>">
        <label for="aiReferralTracking" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : '' );
?>
              <?php 
esc_html_e( 'AI Referral Tracking', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'A crawler reading a page proves it is reachable. A person arriving from a ChatGPT or Perplexity answer proves it was cited, which is the number worth optimising against. Most analytics bury these under generic “referral” traffic.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Count visits arriving from ChatGPT, Perplexity, Claude, Gemini and Copilot, per page.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="aiReferralTracking" name="aiReferralTracking" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
?>>
            </div>
          </div>
        </label>
      </div>
      <div id="settingIndexNow" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : '' );
?>">
        <label for="indexNow" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : '' );
?>
              <?php 
esc_html_e( 'IndexNow', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Submissions are batched a minute after you save, so a bulk edit is one request. Google does not take part in IndexNow. Its Indexing API only accepts job postings and live streams, so Crownify does not pretend otherwise.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Tell Bing, Yandex and Seznam the moment a page is published or changed.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="indexNow" name="indexNow" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
?>>
            </div>
          </div>
        </label>
        <?php 
if ( Utils::hasActivePro() && class_exists( '\\DaftPlug\\Rankify\\Features\\Geo\\IndexNow' ) ) {
    ?>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "indexNow",
          "value": "on",
          "mode": "visibility"
        }'>
          <div>
            <span class="mb-1.5 block text-sm font-medium text-gray-800"><?php 
    esc_html_e( 'Your key file', 'crownify' );
    ?></span>
            <div class="flex flex-wrap items-center gap-2">
              <code class="grow break-all rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 font-mono text-xs text-gray-700"><?php 
    echo esc_html( \DaftPlug\Rankify\Features\Geo\IndexNow::keyUrl() );
    ?></code>
              <button type="button" id="testIndexNow" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
                <?php 
    esc_html_e( 'Test submission', 'crownify' );
    ?>
              </button>
            </div>
            <p class="mt-1 text-xs text-gray-500">
              <?php 
    esc_html_e( 'Served by Crownify rather than written to your site root, so nothing is left behind if you deactivate the plugin.', 'crownify' );
    ?>
            </p>
            <p id="indexNowResult" class="mt-2 hidden text-xs"></p>
          </div>
        </div>
        <?php 
}
?>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionAiCrawlers" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'AI Crawler Access', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Choose which AI crawlers may read this site. Written into your robots.txt.', 'crownify' );
?>
      </p>
    </div>
    <div id="alertAiCrawlerTradeoff" class="!mt-5 flex gap-x-3 bg-blue-50 border border-blue-200 rounded-xl py-3 px-4" role="alert">
      <svg class="size-4 text-blue-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="10"></circle>
        <path d="M12 16v-4"></path>
        <path d="M12 8h.01"></path>
      </svg>
      <div class="grow">
        <h3 class="text-sm font-semibold text-blue-800">
          <?php 
esc_html_e( 'Blocking is not the safe default', 'crownify' );
?>
        </h3>
        <p class="mt-0.5 text-xs text-blue-700">
          <?php 
esc_html_e( 'Some of these crawlers train models on your content. Others are how ChatGPT, Claude and Perplexity find pages to cite. Blocking those removes your site from AI answers entirely, along with the traffic they send. Crawlers marked "Enables citations" are the ones worth keeping. Blocking is also honour-based: it is a request, not enforcement.', 'crownify' );
?>
        </p>
      </div>
    </div>
    <div class="!mt-5 space-y-3">
      <?php 
$rankifyBots = ( class_exists( '\\DaftPlug\\Rankify\\Features\\Robots\\AiCrawlers' ) ? \DaftPlug\Rankify\Features\Robots\AiCrawlers::all() : [] );
$rankifyVendorGroups = [];
foreach ( $rankifyBots as $rankifyToken => $rankifyBot ) {
    $rankifyVendorGroups[$rankifyBot['vendor']][$rankifyToken] = $rankifyBot;
}
foreach ( $rankifyVendorGroups as $rankifyVendor => $rankifyVendorBots ) {
    ?>
      <div class="rounded-xl border border-gray-200 bg-white">
        <div class="border-b border-gray-200 px-3 py-2">
          <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?php 
    echo esc_html( $rankifyVendor );
    ?></h4>
        </div>
        <div class="divide-y divide-gray-100">
          <?php 
    foreach ( $rankifyVendorBots as $rankifyToken => $rankifyBot ) {
        $rankifyValue = Utils::getSetting( 'aiCrawlers[' . $rankifyToken . ']' );
        $rankifyValue = ( 'block' === $rankifyValue ? 'block' : 'allow' );
        ?>
          <div class="flex items-center gap-x-3 px-3 py-2.5">
            <div class="grow">
              <h3 class="flex flex-wrap items-center gap-1.5 text-sm font-semibold text-gray-800">
                <?php 
        echo esc_html( $rankifyBot['label'] );
        ?>
                <?php 
        if ( !empty( $rankifyBot['citation'] ) ) {
            ?>
                <span class="rounded-md bg-emerald-50 px-1.5 py-0.5 text-[11px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-200">
                  <?php 
            esc_html_e( 'Enables citations', 'crownify' );
            ?>
                </span>
                <?php 
        } else {
            ?>
                <span class="rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">
                  <?php 
            esc_html_e( 'Training only', 'crownify' );
            ?>
                </span>
                <?php 
        }
        ?>
                <?php 
        if ( isset( $rankifyBot['http'] ) && false === $rankifyBot['http'] ) {
            ?>
                <span class="rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">
                  <?php 
            esc_html_e( 'robots.txt control', 'crownify' );
            ?>
                </span>
                <?php 
        }
        ?>
              </h3>
              <p class="mt-0.5 text-xs text-gray-500">
                <?php 
        echo esc_html( $rankifyBot['purpose'] );
        ?>
              </p>
            </div>
            <div class="shrink-0">
              <select name="aiCrawlers[<?php 
        echo esc_attr( $rankifyToken );
        ?>]" data-dp-select='{
                "placeholder": "Select"
                }'>
                <option value="allow" <?php 
        selected( $rankifyValue, 'allow' );
        ?>><?php 
        esc_html_e( 'Allow', 'crownify' );
        ?></option>
                <option value="block" <?php 
        selected( $rankifyValue, 'block' );
        ?>><?php 
        esc_html_e( 'Block', 'crownify' );
        ?></option>
              </select>
            </div>
          </div>
          <?php 
    }
    ?>
        </div>
      </div>
      <?php 
}
?>
    </div>
  </fieldset>
</form>
