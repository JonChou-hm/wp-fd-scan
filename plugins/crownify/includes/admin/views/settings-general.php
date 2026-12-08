<?php
use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionTitlesMeta" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Titles & Meta', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Control the title and description search engines and AI assistants show for your pages.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingMetaTitleTemplate">
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Title Template', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('The default title pattern for every page. Use variables like %%title%%, %%sitename%%, %%sep%% and %%page%%. Individual posts can override it.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <div data-dp-template-editor='<?php echo esc_attr(
          wp_json_encode([
            'preview' => 'title',
            'placeholder' => __('Click to build your title…', 'crownify'),
            'label' => __('Title Template', 'crownify'),
          ]),
        ); ?>'>
          <input name="metaTitleTemplate" type="hidden" value="<?php echo esc_attr(Utils::getSetting('metaTitleTemplate')); ?>">
        </div>
      </div>
      <div id="settingMetaTitleSeparator">
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Title Separator', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('The character %%sep%% is replaced with. Keep it consistent across the site so results look uniform.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <select name="metaTitleSeparator" required="true" data-dp-select='{
          "placeholder": "Select Separator"
          }'>
          <option value="-" <?php selected(Utils::getSetting('metaTitleSeparator'), '-'); ?>><?php esc_html_e('Dash (-)', 'crownify'); ?></option>
          <option value="–" <?php selected(Utils::getSetting('metaTitleSeparator'), '–'); ?>><?php esc_html_e('En dash (–)', 'crownify'); ?></option>
          <option value="|" <?php selected(Utils::getSetting('metaTitleSeparator'), '|'); ?>><?php esc_html_e('Pipe (|)', 'crownify'); ?></option>
          <option value="·" <?php selected(Utils::getSetting('metaTitleSeparator'), '·'); ?>><?php esc_html_e('Middle dot (·)', 'crownify'); ?></option>
          <option value="/" <?php selected(Utils::getSetting('metaTitleSeparator'), '/'); ?>><?php esc_html_e('Slash (/)', 'crownify'); ?></option>
        </select>
      </div>
      <div id="settingMetaDescriptionTemplate">
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Description Template', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('The default description pattern. %%excerpt%% falls back to the first part of the content when a post has no excerpt.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <div data-dp-template-editor='<?php echo esc_attr(
          wp_json_encode([
            'preview' => 'description',
            'placeholder' => __('Click to build your description…', 'crownify'),
            'label' => __('Description Template', 'crownify'),
          ]),
        ); ?>'>
          <input name="metaDescriptionTemplate" type="hidden" value="<?php echo esc_attr(Utils::getSetting('metaDescriptionTemplate')); ?>">
        </div>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionBreadcrumbs" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Breadcrumbs', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Show a breadcrumb trail and mark it up so search engines display it in the result.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingBreadcrumbs" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="breadcrumbs" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('Breadcrumbs', 'crownify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Adds a breadcrumb block and the matching schema, which is what turns the URL line in a Google result into a readable path.', 'crownify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Output a breadcrumb trail with BreadcrumbList structured data.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="breadcrumbs" name="breadcrumbs" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php checked(Utils::getSetting('breadcrumbs'), 'on'); ?>>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "breadcrumbs",
          "value": "on",
          "mode": "visibility"
        }'>
          <div id="settingBreadcrumbsSeparator">
            <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
              <?php esc_html_e('Separator', 'crownify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('The character shown between breadcrumb levels.', 'crownify'); ?>
                </span>
              </button>
            </label>
            <input name="breadcrumbsSeparator" type="text" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" placeholder="<?php esc_attr_e('/', 'crownify'); ?>" value="<?php echo esc_attr(Utils::getSetting('breadcrumbsSeparator')); ?>" autocomplete="off">
          </div>
        </div>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionVerification" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Site Verification', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Prove you own this site so you can access each engine’s webmaster tools. Paste either the token or the whole meta tag. Crownify pulls the token out.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <?php
      // Output only on the front page: every service that reads these fetches
      // the site root, so repeating them site-wide is pure page weight.
      $rankifyVerificationFields = [
        'verifyGoogle' => [__('Google Search Console', 'crownify'), __('From Search Console, choose the HTML tag verification method.', 'crownify'), 'google1a2b3c4d5e6f7g8h'],
        'verifyBing' => [__('Bing Webmaster Tools', 'crownify'), __('From Bing Webmaster Tools, choose the meta tag option.', 'crownify'), '1A2B3C4D5E6F7G8H'],
        'verifyYandex' => [__('Yandex Webmaster', 'crownify'), __('From Yandex Webmaster, choose the meta tag option.', 'crownify'), '1a2b3c4d5e6f7g8h'],
        'verifyPinterest' => [__('Pinterest', 'crownify'), __('From Pinterest business settings, claim your website.', 'crownify'), '1a2b3c4d5e6f7g8h'],
        'verifyBaidu' => [__('Baidu Webmaster', 'crownify'), __('From Baidu Webmaster Tools, choose the meta tag option.', 'crownify'), 'code-1a2b3c4d5e'],
      ];
      foreach ($rankifyVerificationFields as $rankifyFieldName => $rankifyField):
        [$rankifyLabel, $rankifyHint, $rankifyPlaceholder] = $rankifyField; ?>
      <div id="setting<?php echo esc_attr(ucfirst($rankifyFieldName)); ?>">
        <label for="<?php echo esc_attr($rankifyFieldName); ?>" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php echo esc_html($rankifyLabel); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php echo esc_html($rankifyHint); ?>
            </span>
          </button>
        </label>
        <input id="<?php echo esc_attr($rankifyFieldName); ?>" name="<?php echo esc_attr($rankifyFieldName); ?>" type="text" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" placeholder="<?php echo esc_attr($rankifyPlaceholder); ?>" value="<?php echo esc_attr(Utils::getSetting($rankifyFieldName)); ?>" autocomplete="off">
      </div>
      <?php
      endforeach;
      ?>
    </div>
  </fieldset>
</form>
