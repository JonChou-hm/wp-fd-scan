<?php
use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionNotifications" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php esc_html_e('Notifications', 'snapshotify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Get notified by email about your backups and restores, so you find out about a failed job before you need the backup.', 'snapshotify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingEmailNotifications" class="relative bg-white border border-gray-200 rounded-xl py-2 px-3">
        <label for="emailNotifications" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('Email Notifications', 'snapshotify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Sends an email each time a backup or restore finishes or fails, including scheduled runs that nobody is watching.', 'snapshotify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Send an email when a backup or restore finishes or fails.', 'snapshotify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="emailNotifications" name="emailNotifications" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php checked(Utils::getSetting('emailNotifications'), 'on'); ?>>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "emailNotifications",
          "value": "on",
          "mode": "visibility"
        }'>
          <div id="settingEmailNotificationsRecipient">
            <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
              <?php esc_html_e('Email Address', 'snapshotify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Where notifications are sent. Leave the site administrator address unless you want them to go somewhere else.', 'snapshotify'); ?>
                </span>
              </button>
            </label>
            <input name="emailNotificationsRecipient" type="email" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" placeholder="<?php esc_attr_e('Enter Email', 'snapshotify'); ?>" value="<?php echo esc_attr(Utils::getSetting('emailNotificationsRecipient')); ?>" autocomplete="off" required="true">
          </div>
          <div id="settingEmailNotificationsEvents">
            <div class="mb-1.5 flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('Notify Me About', 'snapshotify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Choose which events send an email. Cancelled jobs never send one.', 'snapshotify'); ?>
                </span>
              </button>
            </div>
            <div class="flex flex-col gap-y-1 rounded-lg bg-white">
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="emailNotificationsBackupCompleted" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" <?php checked(Utils::getSetting('emailNotificationsBackupCompleted'), 'on'); ?>>
                <span class="text-sm"><?php esc_html_e('Backup completed', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="emailNotificationsBackupFailed" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" <?php checked(Utils::getSetting('emailNotificationsBackupFailed'), 'on'); ?>>
                <span class="text-sm"><?php esc_html_e('Backup failed', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="emailNotificationsRestoreCompleted" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" <?php checked(Utils::getSetting('emailNotificationsRestoreCompleted'), 'on'); ?>>
                <span class="text-sm"><?php esc_html_e('Restore completed', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="emailNotificationsRestoreFailed" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" <?php checked(Utils::getSetting('emailNotificationsRestoreFailed'), 'on'); ?>>
                <span class="text-sm"><?php esc_html_e('Restore failed', 'snapshotify'); ?></span>
              </label>
            </div>
          </div>
        </div>
      </div>
    </div>
  </fieldset>
</form>
