<?php

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

$rankifyToggleClass = 'relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start';
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionNotifications" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Email Notifications', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Crownify can tell you when something needs attention, without you having to remember to look. Each of these is off until you turn it on, and each has a threshold or an interval behind it. Nothing mails on a single event, and nothing repeats while the situation is unchanged.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingEmailNotificationsRecipient">
        <label for="emailNotificationsRecipient" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
          <?php esc_html_e('Send to', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('Mail goes out through this site, not through us. Everything Crownify sends is built from data the site already holds. No request leaves the server to produce it.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <div class="flex flex-col gap-2 sm:flex-row">
          <input type="email" id="emailNotificationsRecipient" name="emailNotificationsRecipient" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr(Utils::getSetting('emailNotificationsRecipient')); ?>" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" autocomplete="off">
          <button type="button" id="rankifySendTestEmail" class="shrink-0 py-2 px-3 inline-flex items-center justify-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
            <svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m22 2-7 20-4-9-9-4Z" />
              <path d="M22 2 11 13" />
            </svg>
            <?php esc_html_e('Send a test', 'crownify'); ?>
          </button>
        </div>
        <p class="mt-1 text-xs text-gray-500">
          <?php esc_html_e('Leave blank to use the site administrator address. Mail is configured outside Crownify and fails silently more often than anything else on a WordPress site, so it is worth proving once.', 'crownify'); ?>
        </p>
      </div>

      <div id="settingNotifyDigest" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3">
        <label for="notifyDigest" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('General email digest', 'crownify'); ?>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Coverage, broken URLs and which AI crawlers read your site, in one email.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="notifyDigest" name="notifyDigest" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php checked(Utils::getSetting('notifyDigest'), 'on'); ?>>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "notifyDigest",
          "value": "on",
          "mode": "visibility"
        }'>
          <div id="settingNotifyDigestFrequency">
            <label for="notifyDigestFrequency" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('How often', 'crownify'); ?>
            </label>
            <select id="notifyDigestFrequency" name="notifyDigestFrequency" data-dp-select='{
              "placeholder": "<?php esc_attr_e('Select', 'crownify'); ?>"
              }'>
              <option value="weekly" <?php selected(Utils::getSetting('notifyDigestFrequency'), 'weekly'); ?> data-dp-select-option='{
                "description": "<?php esc_attr_e('Often enough to catch a problem in the week it appears.', 'crownify'); ?>"
                }'><?php esc_html_e('Weekly', 'crownify'); ?></option>
              <option value="monthly" <?php selected(Utils::getSetting('notifyDigestFrequency'), 'monthly'); ?> data-dp-select-option='{
                "description": "<?php esc_attr_e('For a site that changes slowly, where a weekly email would repeat itself.', 'crownify'); ?>"
                }'><?php esc_html_e('Monthly', 'crownify'); ?></option>
            </select>
          </div>
        </div>
      </div>

      <div id="settingNotifyCritical" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3">
        <label for="notifyCritical" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('Email when something is badly wrong', 'crownify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Two conditions that cancel out everything else the plugin does. Each one mails at most once a week while it lasts, and goes quiet the moment it is fixed.', 'crownify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('The site has started blocking search engines, or the sitemap has stopped being served.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="notifyCritical" name="notifyCritical" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php checked(Utils::getSetting('notifyCritical'), 'on'); ?>>
            </div>
          </div>
        </label>
      </div>

      <div id="settingNotify404" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3">
        <label for="notify404" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('Email when a URL keeps returning 404', 'crownify'); ?>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Somewhere is still linking to an address that no longer exists. A redirect turns that traffic back into visits.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="notify404" name="notify404" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php checked(Utils::getSetting('notify404'), 'on'); ?>>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "notify404",
          "value": "on",
          "mode": "visibility"
        }'>
          <div id="settingNotify404Threshold">
            <label for="notify404Threshold" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('Tell me after this many hits', 'crownify'); ?>
            </label>
            <input type="number" id="notify404Threshold" name="notify404Threshold" min="2" max="1000" step="1" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr(Utils::getSetting('notify404Threshold')); ?>" autocomplete="off">
            <p class="mt-1 text-xs text-gray-500">
              <?php esc_html_e('Counted per address. Once one is reported it stays quiet until the count doubles, so a URL that is broken for a month is not a daily email.', 'crownify'); ?>
            </p>
          </div>
        </div>
      </div>

      <div id="settingNotifyCrawlerDrop" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3 <?php echo !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '*:pointer-events-none [&_[data-dp-tooltip]]:pointer-events-auto cursor-pointer" data-needs-active-pro="true' : ''; ?>">
        <label for="notifyCrawlerDrop" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php echo !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : ''; ?>
              <?php esc_html_e('Email when AI crawlers go quiet', 'crownify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Compares the last seven days against the seven before them, and only speaks up when requests fall by 70% or more from a meaningful number. Crawlers that can cite you are listed first.', 'crownify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Assistants cite what they have recently read. If ChatGPT or Perplexity stop fetching your pages, you stop being quotable long before search traffic shows it.', 'crownify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="notifyCrawlerDrop" name="notifyCrawlerDrop" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php echo !Utils::hasActivePro() ? 'data-disabled="true"' : ''; ?> <?php checked(Utils::getSetting('notifyCrawlerDrop'), 'on'); ?>>
            </div>
          </div>
        </label>
      </div>
    </div>
  </fieldset>
</form>
