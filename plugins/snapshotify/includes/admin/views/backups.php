<?php

use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}
?>
<!-- Backups -->
<div id="backupList" class="max-w-6xl 2xl:max-w-7xl w-full mx-auto flex flex-col bg-white border border-gray-200 shadow-sm rounded-xl">
  <div class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-b border-gray-200">
    <div>
      <h2 class="text-lg font-semibold text-gray-800">
        <?php esc_html_e('Backups', 'snapshotify'); ?>
      </h2>
      <p class="text-sm text-gray-600">
        <?php esc_html_e('List of your website backups that have been created.', 'snapshotify'); ?>
      </p>
    </div>
    <div class="flex items-center gap-x-3">
      <button type="button" id="create-backup" class="flex w-max py-2 px-3 items-center gap-x-2 text-sm font-semibold rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" aria-haspopup="dialog" aria-expanded="false" aria-controls="create-backup-popup" data-dp-open-overlay="#create-backup-popup">
        <svg class="flex-shrink-0 size-4" viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round">
          <ellipse cx="12" cy="5" rx="9" ry="3" />
          <path d="M3 12a9 3 0 0 0 5 2.69" />
          <path d="M21 9.3V5" />
          <path d="M3 5v14a9 3 0 0 0 6.47 2.88" />
          <path d="M12 12v4h4" />
          <path d="M13 20a5 5 0 0 0 9-3 4.5 4.5 0 0 0-4.5-4.5c-1.33 0-2.54.54-3.41 1.41L12 16" />
        </svg>
        <?php esc_html_e('Create Backup', 'snapshotify'); ?>
      </button>
      <button type="button" id="upload-backup" class="flex w-max py-2 px-3 items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none">
        <svg class="flex-shrink-0 size-4" viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round">
          <path d="m18 9-6-6-6 6" />
          <path d="M12 3v14" />
          <path d="M5 21h14" />
        </svg>
        <?php esc_html_e('Upload Backup', 'snapshotify'); ?>
      </button>
    </div>
  </div>
  <table class="min-w-full divide-y divide-gray-200">
    <thead class="hidden bg-gray-50">
      <tr>
        <th scope="col" class="ps-6 py-3 text-start">
          <div class="flex items-center gap-x-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-800">
              <?php esc_html_e('Name', 'snapshotify'); ?>
            </span>
          </div>
        </th>
        <th scope="col" class="px-6 py-3 text-start">
          <div class="flex items-center gap-x-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-800">
              <?php esc_html_e('Contents', 'snapshotify'); ?>
            </span>
          </div>
        </th>
        <th scope="col" class="px-6 py-3 text-start">
          <div class="flex items-center gap-x-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-800">
              <?php esc_html_e('Location', 'snapshotify'); ?>
            </span>
          </div>
        </th>
        <th scope="col" class="ps-6 py-3 text-start">
          <div class="flex items-center gap-x-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-800">
              <?php esc_html_e('Date', 'snapshotify'); ?>
            </span>
          </div>
        </th>
        <th scope="col" class="px-6 py-3 text-start">
          <div class="flex items-center gap-x-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-800">
              <?php esc_html_e('Size', 'snapshotify'); ?>
            </span>
          </div>
        </th>
        <th scope="col" class="px-6 py-3 text-end"></th>
      </tr>
    </thead>
    <tbody class="divide-y divide-gray-200">
      <tr>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-52 h-2.5 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <div class="flex -space-x-1">
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
            </div>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <div class="flex items-center gap-x-1.5">
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200"></span>
              <div class="grow space-y-1">
                <p class="bg-gray-200 rounded-full h-2 w-20 animate-pulse"></p>
              </div>
            </div>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-20 h-2 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-20 h-2 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap"></td>
      </tr>
      <tr>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-52 h-2.5 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <div class="flex -space-x-1">
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
            </div>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <div class="flex items-center gap-x-1.5">
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200"></span>
              <div class="grow space-y-1">
                <p class="bg-gray-200 rounded-full h-2 w-20 animate-pulse"></p>
              </div>
            </div>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-20 h-2 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-20 h-2 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap"></td>
      </tr>
      <tr>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-52 h-2.5 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <div class="flex -space-x-1">
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200 ring-2 ring-white"></span>
            </div>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <div class="flex items-center gap-x-1.5">
              <span class="inline-block size-5 rounded-full animate-pulse bg-gray-200"></span>
              <div class="grow space-y-1">
                <p class="bg-gray-200 rounded-full h-2 w-20 animate-pulse"></p>
              </div>
            </div>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-20 h-2 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap">
          <div class="px-6 py-2">
            <p class="w-20 h-2 bg-gray-200 rounded-full animate-pulse"></p>
          </div>
        </td>
        <td class="size-px whitespace-nowrap"></td>
      </tr>
    </tbody>
  </table>
  <div class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-t border-gray-200">
    <div class="relative flex items-center gap-x-4">
      <p class="text-sm text-gray-600">
        <?php esc_html_e('Total Backups:', 'snapshotify'); ?>
        <span class="font-semibold text-gray-800" id="totalBackups">0</span>
      </p>
    </div>
    <div class="hidden gap-x-2" id="pagination">
      <button type="button" class="py-1.5 px-2 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 data-[disabled=true]::opacity-50 data-[disabled=true]::pointer-events-none" id="prevButton">
        <svg class="flex-shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="m15 18-6-6 6-6" />
        </svg>
        <?php esc_html_e('Prev', 'snapshotify'); ?>
      </button>
      <button type="button" class="py-1.5 px-2 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 data-[disabled=true]::opacity-50 data-[disabled=true]::pointer-events-none" id="nextButton">
        <?php esc_html_e('Next', 'snapshotify'); ?>
        <svg class="flex-shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="m9 18 6-6-6-6" />
        </svg>
      </button>
    </div>
  </div>
</div>

<!-- Create Backup Modal -->
<form id="create-backup-popup" class="fixed inset-0 z-[100000] invisible data-[open=true]:visible data-[open=true]:opacity-100 data-[open=true]:duration-300 opacity-0 ease-out transition-all max-w-xl w-full !m-auto h-max flex items-center" role="dialog" tabindex="-1" aria-labelledby="create-backup-popup-label" data-dp-overlay="#create-backup-popup">
  <div class="w-full max-h-[calc(100vh-6rem)] flex flex-col bg-white rounded-xl pointer-events-auto shadow-[0_10px_40px_10px_rgba(0,0,0,0.08)]">
    <div class="py-2.5 px-4 flex justify-between items-center border-b">
      <div class="flex items-center gap-x-1.5">
        <h3 id="create-backup-popup-label" class="text-base font-medium text-gray-800">
          <?php esc_html_e('Create Backup', 'snapshotify'); ?>
        </h3>
        <button type="button" class="group/tooltip relative cursor-help mt-0.5 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
          <svg class="shrink-0 size-4 text-gray-500" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>
            <path d="M12 17h.01"></path>
          </svg>
          <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
            <?php esc_html_e('Create manual backup for your website.', 'snapshotify'); ?>
          </span>
        </button>
      </div>
      <button type="button" class="size-6 inline-flex justify-center items-center gap-x-2 rounded-full border border-transparent bg-gray-100 text-gray-800 hover:bg-gray-200 focus:outline-none focus:bg-gray-200 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" aria-label="Close" data-dp-close-overlay="#create-backup-popup">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M18 6 6 18" />
          <path d="m6 6 12 12" />
        </svg>
      </button>
    </div>
    <div class="p-4 space-y-7 overflow-x-hidden [&::-webkit-scrollbar]:w-2 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-track]:bg-gray-100 [&::-webkit-scrollbar-thumb]:bg-gray-300">
      <div>
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Backup Title', 'snapshotify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "right"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('Enter the title of your backup.', 'snapshotify'); ?>
            </span>
          </button>
        </label>
        <input name="backupTitle" type="text" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" placeholder="<?php esc_html_e('Enter Backup Title', 'snapshotify'); ?>" autocomplete="off" maxlength="60" value="<?php echo esc_attr(wp_parse_url(home_url(), PHP_URL_HOST) . '_' . gmdate('d-m-Y') . '_' . substr(uniqid(), -5)); ?>" required>
      </div>
      <div>
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Backup Location', 'snapshotify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "right"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('Choose where your manual backup will be stored.', 'snapshotify'); ?>
            </span>
          </button>
        </label>
        <select name="backupsLocation" required="true" data-dp-select='{
            "placeholder": "<?php esc_html_e('Select Backup Location', 'snapshotify'); ?>"
          }'>
          <option value="local" selected="selected" data-dp-select-option='{
              "icon": "<img class=\"inline-block size-5\" src=\"<?php echo esc_url(plugins_url('assets/media/icons/locations/local.svg', SNAPSHOTIFY_FILE)); ?>\" alt=\"Local\"/>"
            }'><?php esc_html_e('Local', 'snapshotify'); ?></option>
          <option value="google-drive" data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php echo esc_url(plugins_url('assets/media/icons/locations/google-drive.svg', SNAPSHOTIFY_FILE)); ?>\" alt=\"Google Drive\"/>"
            }'><?php esc_html_e('Google Drive', 'snapshotify'); ?></option>
          <option value="onedrive" data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php echo esc_url(plugins_url('assets/media/icons/locations/onedrive.svg', SNAPSHOTIFY_FILE)); ?>\" alt=\"OneDrive\"/>"
            }'><?php esc_html_e('OneDrive', 'snapshotify'); ?></option>
          <option value="dropbox" data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php echo esc_url(plugins_url('assets/media/icons/locations/dropbox.svg', SNAPSHOTIFY_FILE)); ?>\" alt=\"Dropbox\"/>"
            }'><?php esc_html_e('Dropbox', 'snapshotify'); ?></option>
          <option value="s3" data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php echo esc_url(plugins_url('assets/media/icons/locations/s3.svg', SNAPSHOTIFY_FILE)); ?>\" alt=\"S3\"/>"
            }'><?php esc_html_e('S3-compatible', 'snapshotify'); ?></option>
          <option value="sftp" data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php echo esc_url(plugins_url('assets/media/icons/locations/sftp.svg', SNAPSHOTIFY_FILE)); ?>\" alt=\"SFTP\"/>"
            }'><?php esc_html_e('SFTP', 'snapshotify'); ?></option>
        </select>
      </div>
      <div class="relative bg-white border border-gray-200 rounded-xl py-2 px-3">
        <label for="backupFullSite" class="cursor-pointer flex gap-x-3">
          <div class="grow">
            <h3 class="flex items-center text-sm text-gray-800 font-semibold">
              <?php esc_html_e('Full-Site Backup', 'snapshotify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "right"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Backup of your entire site, including all files and databases.', 'snapshotify'); ?>
                </span>
              </button>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php esc_html_e('Backup your entire site, including all files and databases.', 'snapshotify'); ?>
            </p>
          </div>
          <div class="flex justify-between items-center">
            <div class="relative inline-block">
              <input type="checkbox" id="backupFullSite" name="backupFullSite" class="relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" checked>
            </div>
          </div>
        </label>
        <div class="!mt-3 -mx-3 -mb-2 space-y-5 rounded-b-xl border-t border-gray-200 bg-gray-50 px-3 py-4" data-dp-dependant-markup='{
          "field": "backupFullSite",
          "value": "off",
          "mode": "visibility"
        }'>
          <div id="settingScheduledBackupsExclude">
            <div class="mb-1.5 flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('Exclusions', 'snapshotify'); ?>
              <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "right"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Exclude certain items from your backup.', 'snapshotify'); ?>
                </span>
              </button>
            </div>
            <div class="flex flex-col gap-y-1 rounded-lg bg-white">
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="backupExcludeCore" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" checked>
                <span class="text-sm"><?php esc_html_e('Exclude WordPress Core', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="backupExcludeMediaLibrary" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none">
                <span class="text-sm"><?php esc_html_e('Exclude Media Library', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="backupExcludePlugins" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none">
                <span class="text-sm"><?php esc_html_e('Exclude Plugins', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="backupExcludeThemes" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none">
                <span class="text-sm"><?php esc_html_e('Exclude Themes', 'snapshotify'); ?></span>
              </label>
              <label class="flex items-center gap-x-1.5 cursor-pointer w-max">
                <input type="checkbox" name="backupExcludeDatabase" class="shrink-0 checked:before:!content-none bg-transparent border-gray-300 [&:not(:checked)]:focus:!border-gray-300 shadow-none rounded text-blue-600 focus:ring-blue-500 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none">
                <span class="text-sm"><?php esc_html_e('Exclude Database', 'snapshotify'); ?></span>
              </label>
            </div>
            <div id="backupExclusionsWarning" class="hidden mt-4 bg-yellow-50 border border-yellow-200 text-sm text-yellow-800 rounded-lg p-4" role="alert" tabindex="-1">
              <div class="flex">
                <div class="shrink-0">
                  <svg class="shrink-0 size-4 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z" />
                    <path d="M12 9v4" />
                    <path d="M12 17h.01" />
                  </svg>
                </div>
                <div class="ms-4">
                  <div class="text-sm font-semibold">
                    <?php esc_html_e('Nothing left to back up', 'snapshotify'); ?>
                  </div>
                  <div class="mt-1 text-xs">
                    <?php esc_html_e('Every part of your site is excluded, so this backup would be empty. Uncheck at least one item, or turn Full-Site Backup back on.', 'snapshotify'); ?>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div>
        <label for="backupExcludePaths" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Exclude paths', 'snapshotify'); ?>
        </label>
        <textarea id="backupExcludePaths" name="backupExcludePaths" rows="3" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="<?php esc_attr_e("wp-content/uploads/videos\nwp-content/cache/**", 'snapshotify'); ?>"><?php echo esc_textarea((string) \DaftPlug\Snapshotify\Helpers\Utils::getSetting('excludePaths')); ?></textarea>
        <p class="mt-1 text-xs text-gray-500"><?php esc_html_e('One folder or glob per line, relative to the WordPress root. Applies on top of the toggles above, including full-site backups.', 'snapshotify'); ?></p>
      </div>
      <div>
        <label for="backupExcludeTables" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Exclude database tables', 'snapshotify'); ?>
        </label>
        <textarea id="backupExcludeTables" name="backupExcludeTables" rows="3" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="<?php esc_attr_e("actionscheduler_logs\nwp_statistics_*", 'snapshotify'); ?>"><?php echo esc_textarea((string) \DaftPlug\Snapshotify\Helpers\Utils::getSetting('excludeTables')); ?></textarea>
        <p class="mt-1 text-xs text-gray-500"><?php esc_html_e('One table per line. Use the name with or without the table prefix. * matches within the name.', 'snapshotify'); ?></p>
      </div>
    </div>
    <div class="py-3 px-4 flex justify-end items-center gap-x-2 border-t">
      <button type="button" class="py-2 px-3 inline-flex justify-center items-center text-start bg-white border border-gray-200 text-gray-800 text-sm font-medium rounded-lg shadow-sm align-middle hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" aria-label="Close" data-dp-close-overlay="#create-backup-popup">
        <?php esc_html_e('Cancel', 'snapshotify'); ?>
      </button>
      <button type="submit" class="group py-2 px-3 inline-flex justify-center items-center gap-x-2 text-start bg-blue-600 border border-blue-600 text-white text-sm font-medium rounded-lg shadow-sm align-middle hover:bg-blue-700 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none focus:outline-none focus:ring-1 focus:ring-blue-300" data-dp-close-overlay="#create-backup-popup">
        <?php esc_html_e('Start Backup', 'snapshotify'); ?>
      </button>
    </div>
  </div>
</form>

<!-- Backup Activity Log Modal (dismissable, uses overlay component) -->
<div id="backup-logs-popup" class="fixed inset-0 z-[999999] invisible data-[open=true]:visible data-[open=true]:opacity-100 data-[open=true]:duration-300 opacity-0 ease-out transition-all max-w-2xl w-full !m-auto h-max flex items-center" role="dialog" tabindex="-1" data-dp-overlay="#backup-logs-popup">
  <div class="w-full overflow-hidden max-h-[calc(100vh-6rem)] flex flex-col bg-white rounded-xl pointer-events-auto shadow-[0_10px_40px_10px_rgba(0,0,0,0.08)]">
    <div class="py-2.5 px-4 flex justify-between items-center border-b">
      <h3 class="text-base font-medium text-gray-800"><?php esc_html_e('Backup Activity Log', 'snapshotify'); ?></h3>
      <button type="button" class="size-6 inline-flex justify-center items-center gap-x-2 rounded-full border border-transparent bg-gray-100 text-gray-800 hover:bg-gray-200 focus:outline-none focus:bg-gray-200" aria-label="Close" data-dp-close-overlay="#backup-logs-popup">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M18 6 6 18" />
          <path d="m6 6 12 12" />
        </svg>
      </button>
    </div>
    <div class="p-4 overflow-y-auto flex-1 bg-gray-900 text-gray-100 font-mono text-xs leading-relaxed [&::-webkit-scrollbar]:w-2 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-track]:bg-gray-800 [&::-webkit-scrollbar-thumb]:bg-gray-600">
      <ul data-logs-list class="space-y-1">
        <li class="text-gray-400 m-0"><?php esc_html_e('Loading...', 'snapshotify'); ?></li>
      </ul>
    </div>
  </div>
  <!-- Hidden trigger so backupLogs.js can programmatically open via .click() -->
  <button type="button" class="hidden" data-dp-open-overlay="#backup-logs-popup" data-logs-trigger></button>
</div>

<!-- Restore Progress Popup (NON-dismissable; managed by backupRestore.js, NOT overlay.js) -->
<div id="restore-progress-popup" class="fixed inset-0 z-[999999] hidden items-center justify-center" role="dialog" aria-modal="true" tabindex="-1">
  <div class="absolute inset-0 bg-gray-900 bg-opacity-50 backdrop-blur-sm"></div>
  <div class="relative max-w-xl w-full mx-4 max-h-[calc(100vh-3rem)] flex flex-col bg-white rounded-xl pointer-events-auto shadow-[0_10px_40px_10px_rgba(0,0,0,0.08)]">
    <div class="py-2.5 px-4 flex items-center gap-x-2 border-b">
      <h3 class="text-base font-medium text-gray-800"><?php esc_html_e('Restoring Backup', 'snapshotify'); ?></h3>
      <span data-restore-step class="text-xs text-gray-500"></span>
    </div>
    <div class="p-4 space-y-4 overflow-y-auto">
      <div class="flex items-center gap-x-3 p-3 rounded-lg bg-gray-50 border border-gray-200">
        <div class="flex -space-x-1.5" data-restore-contents></div>
        <div class="grow min-w-0">
          <p class="text-sm font-medium text-gray-800 truncate" data-restore-name>—</p>
          <p class="text-xs text-gray-500" data-restore-meta>—</p>
        </div>
      </div>
      <div class="space-y-1.5">
        <div class="flex items-center justify-between gap-2">
          <span class="text-sm text-gray-700" data-restore-message><?php esc_html_e('Preparing…', 'snapshotify'); ?></span>
          <span class="text-sm font-medium text-gray-800" data-restore-progress-label>0%</span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-2 overflow-hidden">
          <div class="bg-blue-600 h-2 rounded-full transition-all" style="width: 0%" data-restore-progress-bar></div>
        </div>
      </div>
      <div class="rounded-lg border border-gray-200 bg-gray-900 text-gray-100 font-mono text-xs leading-relaxed max-h-56 overflow-y-auto p-3 [&::-webkit-scrollbar]:w-2 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-track]:bg-gray-800 [&::-webkit-scrollbar-thumb]:bg-gray-600">
        <ul data-restore-logs class="space-y-1">
          <li class="text-gray-400"><?php esc_html_e('Waiting for first log entry…', 'snapshotify'); ?></li>
        </ul>
      </div>
    </div>
    <div class="py-3 px-4 flex justify-between items-center gap-x-2 border-t">
      <p class="text-xs text-gray-500" data-restore-footer-note>
        <?php esc_html_e('Do not close this tab until the restore completes.', 'snapshotify'); ?>
      </p>
      <button type="button" class="py-2 px-3 inline-flex justify-center items-center text-start bg-white border border-gray-200 text-red-600 text-sm font-medium rounded-lg shadow-sm align-middle hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" data-restore-cancel>
        <?php esc_html_e('Cancel Restore', 'snapshotify'); ?>
      </button>
    </div>
  </div>
</div>