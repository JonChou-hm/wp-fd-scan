<?php

use DaftPlug\Snapshotify\Helpers\Utils;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionStorageOptions" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php 
esc_html_e( 'Storage Options', 'snapshotify' );
?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php 
esc_html_e( 'Configure storage options to manage where backups are stored, locally or in the cloud.', 'snapshotify' );
?>
      </p>
    </div>
    <div class="!mt-5 space-y-6">
      <div id="settingBackupsLocation">
        <label class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php 
esc_html_e( 'Backups Location', 'snapshotify' );
?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php 
esc_html_e( 'Choose where your automated backups will be stored.', 'snapshotify' );
?>
            </span>
          </button>
        </label>
        <select name="backupsLocation" required="true" data-dp-select='{
            "placeholder": "<?php 
esc_html_e( 'Select Backups Location', 'snapshotify' );
?>"
          }'>
          <option value="local" <?php 
echo 'selected="selected"';
?> data-dp-select-option='{
              "icon": "<img class=\"inline-block size-5\" src=\"<?php 
echo esc_url( plugins_url( 'assets/media/icons/locations/local.svg', SNAPSHOTIFY_FILE ) );
?>\" alt=\"Local\"/>"
            }'><?php 
esc_html_e( 'Local', 'snapshotify' );
?></option>
          <option value="google-drive" <?php 
?> data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php 
echo esc_url( plugins_url( 'assets/media/icons/locations/google-drive.svg', SNAPSHOTIFY_FILE ) );
?>\" alt=\"Google Drive\"/>"
            }'><?php 
esc_html_e( 'Google Drive', 'snapshotify' );
?></option>
          <option value="onedrive" <?php 
?> data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php 
echo esc_url( plugins_url( 'assets/media/icons/locations/onedrive.svg', SNAPSHOTIFY_FILE ) );
?>\" alt=\"OneDrive\"/>"
            }'><?php 
esc_html_e( 'OneDrive', 'snapshotify' );
?></option>
          <option value="dropbox" <?php 
?> data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php 
echo esc_url( plugins_url( 'assets/media/icons/locations/dropbox.svg', SNAPSHOTIFY_FILE ) );
?>\" alt=\"Dropbox\"/>"
            }'><?php 
esc_html_e( 'Dropbox', 'snapshotify' );
?></option>
          <option value="s3" <?php 
?> data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php 
echo esc_url( plugins_url( 'assets/media/icons/locations/s3.svg', SNAPSHOTIFY_FILE ) );
?>\" alt=\"S3\"/>"
            }'><?php 
esc_html_e( 'S3-compatible', 'snapshotify' );
?></option>
          <option value="sftp" <?php 
?> data-dp-select-option='{
              "needsActivePro": true,
              "icon": "<img class=\"inline-block size-5\" src=\"<?php 
echo esc_url( plugins_url( 'assets/media/icons/locations/sftp.svg', SNAPSHOTIFY_FILE ) );
?>\" alt=\"SFTP\"/>"
            }'><?php 
esc_html_e( 'SFTP', 'snapshotify' );
?></option>
        </select>
        <?php 
if ( \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() && class_exists( \DaftPlug\Snapshotify\Features\Backup\GoogleDrive::class ) ) {
    ?>
        <div data-dp-dependant-markup='{
            "field": "backupsLocation",
            "value": "google-drive",
            "mode": "visibility"
          }' class="mt-4">
          <?php 
    if ( \DaftPlug\Snapshotify\Features\Backup\GoogleDrive::isConnected() ) {
        ?>
          <div class="bg-teal-50 border border-teal-200 text-sm text-teal-800 rounded-lg p-4" role="alert" tabindex="-1">
            <div class="flex">
              <div class="shrink-0">
                <svg class="shrink-0 size-4 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path>
                  <path d="m9 12 2 2 4-4"></path>
                </svg>
              </div>
              <div class="ms-4">
                <div class="text-sm font-semibold">
                  <?php 
        esc_html_e( 'Google Drive is connected', 'snapshotify' );
        ?>
                </div>
                <div class="mt-1 text-xs">
                  <?php 
        $snapshotify_gdrive_account = \DaftPlug\Snapshotify\Features\Backup\GoogleDrive::accountEmail();
        if ( $snapshotify_gdrive_account ) {
            // translators: %1$s: connected Google account email, %2$s: Drive folder path.
            printf( esc_html__( 'Signed in as %1$s. Backups are uploaded to %2$s in your Drive.', 'snapshotify' ), '<span class="font-medium">' . esc_html( $snapshotify_gdrive_account ) . '</span>', '<span class="font-medium">Snapshotify/' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span>' );
        } else {
            // translators: %s: Drive folder path.
            printf( esc_html__( 'Backups are uploaded to %s in your Drive.', 'snapshotify' ), '<span class="font-medium">Snapshotify/' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span>' );
        }
        ?>
                </div>
              </div>
            </div>
            <div class="text-sm mt-4 ms-8">
              <a href="<?php 
        echo esc_url( \DaftPlug\Snapshotify\Features\Backup\GoogleDrive::getDisconnectActionUrl() );
        ?>" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-red-500 shadow-sm hover:bg-gray-50 focus:outline-none focus:bg-gray-50">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m19 5 3-3" />
                  <path d="m2 22 3-3" />
                  <path d="M6.3 20.3a2.4 2.4 0 0 0 3.4 0L12 18l-6-6-2.3 2.3a2.4 2.4 0 0 0 0 3.4Z" />
                  <path d="M7.5 13.5 10 11" />
                  <path d="M10.5 16.5 13 14" />
                  <path d="m12 6 6 6 2.3-2.3a2.4 2.4 0 0 0 0-3.4l-2.6-2.6a2.4 2.4 0 0 0-3.4 0Z" />
                </svg>
                <?php 
        esc_html_e( 'Disconnect', 'snapshotify' );
        ?>
              </a>
            </div>
          </div>
          <?php 
    } else {
        ?>
          <div class="bg-yellow-50 border border-yellow-200 text-sm text-yellow-800 rounded-lg p-4" role="alert" tabindex="-1">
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
                  <?php 
        esc_html_e( 'Google Drive is not connected', 'snapshotify' );
        ?>
                </div>
                <div class="mt-1 text-xs">
                  <?php 
        esc_html_e( 'Sign in with your Google account to store backups on Google Drive. Until then, backups fall back to local storage.', 'snapshotify' );
        ?>
                </div>
              </div>
            </div>
            <div class="text-sm mt-4 ms-8">
              <a href="<?php 
        echo esc_url( \DaftPlug\Snapshotify\Features\Backup\GoogleDrive::getConnectActionUrl() );
        ?>" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 focus:outline-none focus:bg-gray-50">
                <svg class="size-4" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z" />
                  <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z" />
                  <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z" />
                  <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z" />
                </svg>
                <?php 
        esc_html_e( 'Sign in with Google', 'snapshotify' );
        ?>
              </a>
            </div>
          </div>
          <?php 
    }
    ?>
        </div>
        <?php 
}
?>
        <?php 
if ( \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() && class_exists( \DaftPlug\Snapshotify\Features\Backup\OneDrive::class ) ) {
    ?>
        <div data-dp-dependant-markup='{
            "field": "backupsLocation",
            "value": "onedrive",
            "mode": "visibility"
          }' class="mt-4">
          <?php 
    if ( \DaftPlug\Snapshotify\Features\Backup\OneDrive::isConnected() ) {
        ?>
          <div class="bg-teal-50 border border-teal-200 text-sm text-teal-800 rounded-lg p-4" role="alert" tabindex="-1">
            <div class="flex">
              <div class="shrink-0">
                <svg class="shrink-0 size-4 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path>
                  <path d="m9 12 2 2 4-4"></path>
                </svg>
              </div>
              <div class="ms-4">
                <div class="text-sm font-semibold">
                  <?php 
        esc_html_e( 'OneDrive is connected', 'snapshotify' );
        ?>
                </div>
                <div class="mt-1 text-xs">
                  <?php 
        $snapshotify_onedrive_account = \DaftPlug\Snapshotify\Features\Backup\OneDrive::accountEmail();
        if ( $snapshotify_onedrive_account ) {
            // translators: %1$s: connected Microsoft account email, %2$s: OneDrive folder path.
            printf( esc_html__( 'Signed in as %1$s. Backups are uploaded to %2$s in your OneDrive.', 'snapshotify' ), '<span class="font-medium">' . esc_html( $snapshotify_onedrive_account ) . '</span>', '<span class="font-medium">Apps/Snapshotify/' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span>' );
        } else {
            // translators: %s: OneDrive folder path.
            printf( esc_html__( 'Backups are uploaded to %s in your OneDrive.', 'snapshotify' ), '<span class="font-medium">Apps/Snapshotify/' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span>' );
        }
        ?>
                </div>
              </div>
            </div>
            <div class="text-sm mt-4 ms-8">
              <a href="<?php 
        echo esc_url( \DaftPlug\Snapshotify\Features\Backup\OneDrive::getDisconnectActionUrl() );
        ?>" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-red-500 shadow-sm hover:bg-gray-50 focus:outline-none focus:bg-gray-50">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m19 5 3-3" />
                  <path d="m2 22 3-3" />
                  <path d="M6.3 20.3a2.4 2.4 0 0 0 3.4 0L12 18l-6-6-2.3 2.3a2.4 2.4 0 0 0 0 3.4Z" />
                  <path d="M7.5 13.5 10 11" />
                  <path d="M10.5 16.5 13 14" />
                  <path d="m12 6 6 6 2.3-2.3a2.4 2.4 0 0 0 0-3.4l-2.6-2.6a2.4 2.4 0 0 0-3.4 0Z" />
                </svg>
                <?php 
        esc_html_e( 'Disconnect', 'snapshotify' );
        ?>
              </a>
            </div>
          </div>
          <?php 
    } else {
        ?>
          <div class="bg-yellow-50 border border-yellow-200 text-sm text-yellow-800 rounded-lg p-4" role="alert" tabindex="-1">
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
                  <?php 
        esc_html_e( 'OneDrive is not connected', 'snapshotify' );
        ?>
                </div>
                <div class="mt-1 text-xs">
                  <?php 
        esc_html_e( 'Sign in with your Microsoft account to store backups on OneDrive. Until then, backups fall back to local storage.', 'snapshotify' );
        ?>
                </div>
              </div>
            </div>
            <div class="text-sm mt-4 ms-8">
              <a href="<?php 
        echo esc_url( \DaftPlug\Snapshotify\Features\Backup\OneDrive::getConnectActionUrl() );
        ?>" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 focus:outline-none focus:bg-gray-50">
                <svg class="size-4" viewBox="0 0 21 21" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <rect x="1" y="1" width="9" height="9" fill="#F25022" />
                  <rect x="11" y="1" width="9" height="9" fill="#7FBA00" />
                  <rect x="1" y="11" width="9" height="9" fill="#00A4EF" />
                  <rect x="11" y="11" width="9" height="9" fill="#FFB900" />
                </svg>
                <?php 
        esc_html_e( 'Sign in with Microsoft', 'snapshotify' );
        ?>
              </a>
            </div>
          </div>
          <?php 
    }
    ?>
        </div>
        <?php 
}
?>
        <?php 
if ( \DaftPlug\Snapshotify\snapshotify_pro()->can_use_premium_code__premium_only() && class_exists( \DaftPlug\Snapshotify\Features\Backup\Dropbox::class ) && \DaftPlug\Snapshotify\Features\Backup\Dropbox::clientId() !== '' ) {
    ?>
        <div data-dp-dependant-markup='{
            "field": "backupsLocation",
            "value": "dropbox",
            "mode": "visibility"
          }' class="mt-4">
          <?php 
    if ( \DaftPlug\Snapshotify\Features\Backup\Dropbox::isConnected() ) {
        ?>
          <div class="bg-teal-50 border border-teal-200 text-sm text-teal-800 rounded-lg p-4" role="alert" tabindex="-1">
            <div class="flex">
              <div class="shrink-0">
                <svg class="shrink-0 size-4 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path>
                  <path d="m9 12 2 2 4-4"></path>
                </svg>
              </div>
              <div class="ms-4">
                <div class="text-sm font-semibold">
                  <?php 
        esc_html_e( 'Dropbox is connected', 'snapshotify' );
        ?>
                </div>
                <div class="mt-1 text-xs">
                  <?php 
        $snapshotify_dropbox_account = \DaftPlug\Snapshotify\Features\Backup\Dropbox::accountEmail();
        if ( $snapshotify_dropbox_account ) {
            // translators: %1$s: connected Dropbox account email, %2$s: Dropbox folder path.
            printf( esc_html__( 'Signed in as %1$s. Backups are uploaded to %2$s in your Dropbox.', 'snapshotify' ), '<span class="font-medium">' . esc_html( $snapshotify_dropbox_account ) . '</span>', '<span class="font-medium">Apps/Snapshotify/' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span>' );
        } else {
            // translators: %s: Dropbox folder path.
            printf( esc_html__( 'Backups are uploaded to %s in your Dropbox.', 'snapshotify' ), '<span class="font-medium">Apps/Snapshotify/' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</span>' );
        }
        ?>
                </div>
              </div>
            </div>
            <div class="text-sm mt-4 ms-8">
              <a href="<?php 
        echo esc_url( \DaftPlug\Snapshotify\Features\Backup\Dropbox::getDisconnectActionUrl() );
        ?>" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-red-500 shadow-sm hover:bg-gray-50 focus:outline-none focus:bg-gray-50">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m19 5 3-3" />
                  <path d="m2 22 3-3" />
                  <path d="M6.3 20.3a2.4 2.4 0 0 0 3.4 0L12 18l-6-6-2.3 2.3a2.4 2.4 0 0 0 0 3.4Z" />
                  <path d="M7.5 13.5 10 11" />
                  <path d="M10.5 16.5 13 14" />
                  <path d="m12 6 6 6 2.3-2.3a2.4 2.4 0 0 0 0-3.4l-2.6-2.6a2.4 2.4 0 0 0-3.4 0Z" />
                </svg>
                <?php 
        esc_html_e( 'Disconnect', 'snapshotify' );
        ?>
              </a>
            </div>
          </div>
          <?php 
    } else {
        ?>
          <div class="bg-yellow-50 border border-yellow-200 text-sm text-yellow-800 rounded-lg p-4" role="alert" tabindex="-1">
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
                  <?php 
        esc_html_e( 'Dropbox is not connected', 'snapshotify' );
        ?>
                </div>
                <div class="mt-1 text-xs">
                  <?php 
        esc_html_e( 'Sign in with your Dropbox account to store backups on Dropbox. Until then, backups fall back to local storage.', 'snapshotify' );
        ?>
                </div>
              </div>
            </div>
            <div class="text-sm mt-4 ms-8">
              <a href="<?php 
        echo esc_url( \DaftPlug\Snapshotify\Features\Backup\Dropbox::getConnectActionUrl() );
        ?>" class="shrink-0 py-2 px-3 inline-flex items-center gap-x-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 focus:outline-none focus:bg-gray-50">
                <svg class="size-4" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <path fill="#0061FF" d="M6 2 0 5.9l6 3.8 6-3.8L6 2zm12 0-6 3.9 6 3.8 6-3.8L18 2zM0 13.6l6 3.8 6-3.8-6-3.8-6 3.8zm18-3.8-6 3.8 6 3.8 6-3.8-6-3.8zM6 18.7l6 3.9 6-3.9-6-3.8-6 3.8z" />
                </svg>
                <?php 
        esc_html_e( 'Sign in with Dropbox', 'snapshotify' );
        ?>
              </a>
            </div>
          </div>
          <?php 
    }
    ?>
        </div>
        <?php 
}
?>
      </div>
    </div>
    <?php 
?>
  </fieldset>
</form>
