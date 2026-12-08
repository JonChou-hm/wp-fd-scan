<?php
use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionSocialPreviews" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Social Previews', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Control how your pages look when someone shares them.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingOpenGraph" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="openGraph" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('Open Graph Tags', 'crownify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Without these tags each platform guesses at your title, description and image, and usually guesses badly.', 'crownify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Add Open Graph markup for Facebook, LinkedIn, WhatsApp, Slack and Discord.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="openGraph" name="openGraph" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php checked(Utils::getSetting('openGraph'), 'on'); ?>>
            </div>
          </div>
        </label>
      </div>
      <div id="settingTwitterCards" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 ">
        <label for="twitterCards" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('X (Twitter) Cards', 'crownify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Falls back to your Open Graph values unless a page sets its own.', 'crownify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Add Twitter Card markup so shared links render as a rich card.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="twitterCards" name="twitterCards" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php checked(Utils::getSetting('twitterCards'), 'on'); ?>>
            </div>
          </div>
        </label>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionDefaultShareImage" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Default Share Image', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Used when a page has no featured image of its own. Without one, shared links render as a bare text link.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingSocialFallbackImage">
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Fallback Image', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('Use at least 1200x630 pixels. Smaller images are rejected by some platforms and shown as a small square by others.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <div class="group/attachment relative flex items-center justify-start" data-dp-image-attachment='{
          "mimes": "png,jpg,jpeg,webp"
        }'>
          <div class="relative hidden group-has-[[data-attachment-input]:placeholder-shown]/attachment:flex flex-col items-center justify-center text-center rounded-xl w-full h-40 border border-dashed border-gray-300 overflow-hidden cursor-pointer" data-attachment-placeholder>
            <svg class="w-14 text-gray-400 mx-auto" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
              <rect width="18" height="18" x="3" y="3" rx="2" ry="2"></rect>
              <circle cx="9" cy="9" r="2"></circle>
              <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"></path>
            </svg>
            <div class="mt-1 flex flex-wrap justify-center text-sm leading-6 font-medium text-gray-800">
              <?php esc_html_e('Click to select an image', 'crownify'); ?>
            </div>
            <p class="text-xs text-gray-400">
              <?php esc_html_e('Recommended size 1200x630 pixels.', 'crownify'); ?>
            </p>
          </div>
          <div class="group group-has-[[data-attachment-input]:placeholder-shown]/attachment:hidden flex relative items-center justify-center rounded-xl w-full h-40 overflow-hidden">
            <img class="flex-shrink-0 size-full object-cover" src="<?php echo esc_url(wp_get_attachment_url(Utils::getSetting('socialFallbackImage'))); ?>" alt="<?php esc_attr_e('Default share image', 'crownify'); ?>" data-attachment-image />
            <span class="opacity-0 group-hover:opacity-100 flex absolute size-full items-center justify-center bg-black/45 transition cursor-pointer" data-attachment-delete>
              <span class="size-5 inline-flex justify-center items-center gap-x-1.5 font-medium text-sm rounded-full border border-gray-200 bg-white text-gray-600 shadow-sm hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none focus:outline-none focus:bg-gray-50">
                <svg class="flex-shrink-0 size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M18 6 6 18"></path>
                  <path d="M6 6 18 18"></path>
                </svg>
              </span>
            </span>
          </div>
          <input type="text" name="socialFallbackImage" value="<?php echo esc_attr(Utils::getSetting('socialFallbackImage')); ?>" class="!block absolute pointer-events-none w-px left-0 appearance-none opacity-0" placeholder="" data-attachment-input />
        </div>
      </div>
    </div>
  </fieldset>
  <fieldset id="subsectionSocialProfiles" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Social Profiles', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Your official accounts. These become sameAs links in your structured data, which is how search engines and AI assistants confirm this site and those accounts are the same organisation.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <?php
      $rankifyProfileFields = [
        'socialTwitterSite' => [__('X (Twitter)', 'crownify'), __('Your handle, with or without the @. Also used for the X card attribution.', 'crownify'), '@yourhandle'],
        'socialFacebook' => [__('Facebook', 'crownify'), __('Full URL to your Facebook page.', 'crownify'), 'https://facebook.com/yourpage'],
        'socialInstagram' => [__('Instagram', 'crownify'), __('Full URL to your Instagram profile.', 'crownify'), 'https://instagram.com/yourprofile'],
        'socialLinkedin' => [__('LinkedIn', 'crownify'), __('Full URL to your LinkedIn company page.', 'crownify'), 'https://linkedin.com/company/yourcompany'],
        'socialYoutube' => [__('YouTube', 'crownify'), __('Full URL to your YouTube channel.', 'crownify'), 'https://youtube.com/@yourchannel'],
        'socialPinterest' => [__('Pinterest', 'crownify'), __('Full URL to your Pinterest profile.', 'crownify'), 'https://pinterest.com/yourprofile'],
      ];
      foreach ($rankifyProfileFields as $rankifyFieldName => $rankifyField):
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
