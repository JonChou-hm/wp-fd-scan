<?php

use DaftPlug\Rankify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionSchema" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'Schema Markup', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Describe your content in the structured data format search engines and AI assistants read.', 'crownify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingSchemaMarkup" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="schemaMarkup" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'Schema Markup', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'A single connected JSON-LD graph rather than separate blocks, which is what Google recommends and what AI crawlers parse most reliably.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Output JSON-LD structured data for the site, posts, pages and authors.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="schemaMarkup" name="schemaMarkup" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'schemaMarkup' ), 'on' );
?>>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "schemaMarkup",
          "value": "on",
          "mode": "visibility"
        }'>
          <div id="settingSchemaSiteType">
            <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
              <?php 
esc_html_e( 'This Site Represents', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Sets whether the site-level entity is an Organization or a Person. Everything else in the graph attaches to it.', 'crownify' );
?>
                </span>
              </button>
            </label>
            <select name="schemaSiteType" required="true" data-dp-select='{
              "placeholder": "Select Type"
              }'>
              <option value="organization" <?php 
selected( Utils::getSetting( 'schemaSiteType' ), 'organization' );
?>><?php 
esc_html_e( 'An organization', 'crownify' );
?></option>
              <option value="person" <?php 
selected( Utils::getSetting( 'schemaSiteType' ), 'person' );
?>><?php 
esc_html_e( 'A person', 'crownify' );
?></option>
            </select>
          </div>
          <div id="settingSchemaSiteName">
            <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
              <?php 
esc_html_e( 'Name', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'The name used in the site-level entity. Defaults to your site title.', 'crownify' );
?>
                </span>
              </button>
            </label>
            <input name="schemaSiteName" type="text" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" placeholder="<?php 
esc_attr_e( 'Your organization or personal name', 'crownify' );
?>" value="<?php 
echo esc_attr( Utils::getSetting( 'schemaSiteName' ) );
?>" autocomplete="off">
          </div>
        </div>
      </div>
      <div id="settingSchemaAdvanced" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : '' );
?>">
        <label for="schemaAdvanced" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
echo ( !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : '' );
?>
              <?php 
esc_html_e( 'Advanced Schema Types', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Per-post schema selection with the fields each type needs, which is what makes rich results eligible.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Add Article, Product, Recipe, Event, FAQ, How-To, Course and Job Posting markup per page.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="schemaAdvanced" name="schemaAdvanced" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
?>>
            </div>
          </div>
        </label>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionSchemaIdentity" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'Site Identity', 'crownify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'The logo and search behaviour attached to your Organization entity.', 'crownify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingSchemaSiteLogo">
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php 
esc_html_e( 'Organization Logo', 'crownify' );
?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php 
esc_html_e( 'Google requires a logo of at least 112x112 pixels for organization rich results. Use a square image on a solid background.', 'crownify' );
?>
            </span>
          </button>
        </label>
        <div class="group/attachment relative flex items-center justify-start" data-dp-image-attachment='{
          "mimes": "png,jpg,jpeg,webp,svg"
        }'>
          <div class="relative hidden group-has-[[data-attachment-input]:placeholder-shown]/attachment:flex flex-col items-center justify-center text-center rounded-xl w-full h-40 border border-dashed border-gray-300 overflow-hidden cursor-pointer" data-attachment-placeholder>
            <svg class="w-14 text-gray-400 mx-auto" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
              <rect width="18" height="18" x="3" y="3" rx="2" ry="2"></rect>
              <circle cx="9" cy="9" r="2"></circle>
              <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"></path>
            </svg>
            <div class="mt-1 flex flex-wrap justify-center text-sm leading-6 font-medium text-gray-800">
              <?php 
esc_html_e( 'Click to select your logo', 'crownify' );
?>
            </div>
            <p class="text-xs text-gray-400">
              <?php 
esc_html_e( 'Square, at least 112x112 pixels.', 'crownify' );
?>
            </p>
          </div>
          <div class="group group-has-[[data-attachment-input]:placeholder-shown]/attachment:hidden flex relative items-center justify-center rounded-xl w-full h-40 overflow-hidden">
            <img class="flex-shrink-0 size-full object-contain" src="<?php 
echo esc_url( wp_get_attachment_url( Utils::getSetting( 'schemaSiteLogo' ) ) );
?>" alt="<?php 
esc_attr_e( 'Organization logo', 'crownify' );
?>" data-attachment-image />
            <span class="opacity-0 group-hover:opacity-100 flex absolute size-full items-center justify-center bg-black/45 transition cursor-pointer" data-attachment-delete>
              <span class="size-5 inline-flex justify-center items-center gap-x-1.5 font-medium text-sm rounded-full border border-gray-200 bg-white text-gray-600 shadow-sm hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none focus:outline-none focus:bg-gray-50">
                <svg class="flex-shrink-0 size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M18 6 6 18"></path>
                  <path d="M6 6 18 18"></path>
                </svg>
              </span>
            </span>
          </div>
          <input type="text" name="schemaSiteLogo" value="<?php 
echo esc_attr( Utils::getSetting( 'schemaSiteLogo' ) );
?>" class="!block absolute pointer-events-none w-px left-0 appearance-none opacity-0" placeholder="" data-attachment-input />
        </div>
      </div>
      <div id="settingSchemaSitelinksSearch" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="schemaSitelinksSearch" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php 
esc_html_e( 'Sitelinks Search Box', 'crownify' );
?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php 
esc_html_e( 'Tells Google your site has its own search. Google decides whether to show the box; declaring it does not guarantee it appears.', 'crownify' );
?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php 
esc_html_e( 'Advertise your site search so results can include a search box.', 'crownify' );
?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="schemaSitelinksSearch" name="schemaSitelinksSearch" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php 
checked( Utils::getSetting( 'schemaSitelinksSearch' ), 'on' );
?>>
            </div>
          </div>
        </label>
      </div>
    </div>
  </fieldset>
</form>
