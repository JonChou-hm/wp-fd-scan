<?php
if (!defined('ABSPATH')) {
  exit();
} ?>

<div class="max-w-6xl 2xl:max-w-7xl w-full mx-auto flex flex-col lg:flex-row bg-white border border-gray-200 shadow-sm rounded-xl" data-dp-tabs='{
  "useHash": true
}'>
  <nav class="w-full lg:w-56 xl:w-64 shrink-0 bg-gray-50 max-lg:rounded-t-xl lg:rounded-s-xl" role="tablist">
    <div class="flex lg:flex-col justify-center lg:justify-start gap-1 p-5 lg:sticky lg:top-24 overflow-x-auto lg:overflow-visible [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
      <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-2.5 lg:px-3 inline-flex shrink-0 lg:w-full whitespace-nowrap items-center justify-center lg:justify-start gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer disabled:opacity-50 disabled:pointer-events-none focus:outline-hidden" data-dp-tab-toggle="general">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915" />
          <circle cx="12" cy="12" r="3" />
        </svg>
        <span class="hidden lg:block"><?php esc_html_e('General', 'snapshotify'); ?></span>
      </button>
      <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-2.5 lg:px-3 inline-flex shrink-0 lg:w-full whitespace-nowrap items-center justify-center lg:justify-start gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer disabled:opacity-50 disabled:pointer-events-none focus:outline-hidden" data-dp-tab-toggle="storage">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <line x1="22" x2="2" y1="12" y2="12" />
          <path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />
          <line x1="6" x2="6.01" y1="16" y2="16" />
          <line x1="10" x2="10.01" y1="16" y2="16" />
        </svg>
        <span class="hidden lg:block"><?php esc_html_e('Storage', 'snapshotify'); ?></span>
      </button>
      <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-2.5 lg:px-3 inline-flex shrink-0 lg:w-full whitespace-nowrap items-center justify-center lg:justify-start gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer disabled:opacity-50 disabled:pointer-events-none focus:outline-hidden" data-dp-tab-toggle="notifications">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M10.268 21a2 2 0 0 0 3.464 0" />
          <path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326" />
        </svg>
        <span class="hidden lg:block"><?php esc_html_e('Notifications', 'snapshotify'); ?></span>
      </button>
    </div>
  </nav>
  <div class="min-w-0 grow">
    <section class="space-y-5 w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="general">
      <?php include_once path_join(SNAPSHOTIFY_DIR_PATH, 'includes/admin/views/settings-general.php'); ?>
    </section>
    <section class="space-y-5 w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="storage">
      <?php include_once path_join(SNAPSHOTIFY_DIR_PATH, 'includes/admin/views/settings-storage.php'); ?>
    </section>
    <section class="space-y-5 w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="notifications">
      <?php include_once path_join(SNAPSHOTIFY_DIR_PATH, 'includes/admin/views/settings-notifications.php'); ?>
    </section>
  </div>
</div>
