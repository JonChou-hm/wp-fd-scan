<?php

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

// The whole page is driven by REST, so nothing here is rendered from PHP data.
// Rows are skeletons until the first fetch resolves — the tables are paginated
// and a server-rendered first page would go stale the moment anything is added.
$rankifyRedirectsEnabled = 'on' === Utils::getSetting('redirects');
?>
<div class="max-w-6xl 2xl:max-w-7xl w-full mx-auto flex flex-col gap-5">
  <?php if (!$rankifyRedirectsEnabled): ?>
  <div id="alertRedirectsDisabled" class="flex gap-x-3 bg-yellow-50 border border-yellow-200 rounded-xl py-3 px-4" role="alert">
    <svg class="size-4 text-yellow-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
      <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
      <path d="M12 9v4"></path>
      <path d="M12 17h.01"></path>
    </svg>
    <div class="grow">
      <h3 class="text-sm font-semibold text-yellow-800">
        <?php esc_html_e('Redirects are turned off', 'crownify'); ?>
      </h3>
      <p class="mt-0.5 text-xs text-yellow-700">
        <?php
        /* translators: %s: link to the Redirects settings tab. */
        $rankifyRedirectsOffNotice = __('Rules below are saved but not applied, and new 404s are not recorded. Turn redirects on in %s.', 'crownify');
        printf(wp_kses($rankifyRedirectsOffNotice, ['a' => ['href' => [], 'class' => []]]), '<a href="' . esc_url(admin_url('admin.php?page=rankify-settings#/redirects/')) . '" class="underline font-semibold">' . esc_html__('Redirects settings', 'crownify') . '</a>');
        ?>
      </p>
    </div>
  </div>
  <?php endif; ?>

  <div class="w-full flex flex-col bg-white border border-gray-200 shadow-sm rounded-xl" data-dp-tabs='{
    "useHash": true
  }'>
    <div class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-b border-gray-200">
      <div class="flex gap-x-2">
        <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-3 inline-flex shrink-0 whitespace-nowrap items-center gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer focus:outline-hidden" data-dp-tab-toggle="rules">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 7 9 19l-5.5-5.5"></path>
            <path d="M3 7h4"></path>
          </svg>
          <?php esc_html_e('Redirects', 'crownify'); ?>
          <span id="rulesTabCount" class="rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">0</span>
        </button>
        <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-3 inline-flex shrink-0 whitespace-nowrap items-center gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer focus:outline-hidden" data-dp-tab-toggle="log">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="m4.9 4.9 14.2 14.2"></path>
          </svg>
          <?php esc_html_e('404 Log', 'crownify'); ?>
          <span id="logTabCount" class="rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">0</span>
        </button>
        <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-3 inline-flex shrink-0 whitespace-nowrap items-center gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer focus:outline-hidden" data-dp-tab-toggle="orphans">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M13.06 8.11 15.9 5.27a4 4 0 0 1 5.66 5.66l-3.53 3.53" />
            <path d="M10.94 15.89 8.1 18.73a4 4 0 0 1-5.66-5.66l3.53-3.53" />
            <path d="m2 2 20 20" />
          </svg>
          <?php echo !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code__premium_only() ? '<span class="inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>' : ''; ?>
          <?php esc_html_e('Orphans', 'crownify'); ?>
          <?php if (Utils::hasActivePro()): ?>
          <span id="orphanTabCount" class="rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">0</span>
          <?php endif; ?>
        </button>
      </div>
    </div>

    <!-- Redirect rules -->
    <section class="w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="rules">
      <!-- These actions belong to this tab, not the page: "Add Redirect" on the
           404 log or the orphan report is an action for a table you are not
           looking at. Living inside the panel means they appear and disappear
           with it, with no tab state to keep in sync. -->
      <div class="px-6 py-3 flex flex-wrap items-center gap-3 border-b border-gray-200">
        <div class="relative grow min-w-[12rem]">
          <div class="absolute inset-y-0 start-0 flex items-center ps-3 pointer-events-none">
            <svg class="size-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="11" cy="11" r="8"></circle>
              <path d="m21 21-4.3-4.3"></path>
            </svg>
          </div>
          <input type="search" id="redirectSearch" class="py-2 ps-9 pe-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="<?php esc_attr_e('Search source or target…', 'crownify'); ?>" autocomplete="off">
        </div>
      <div class="flex items-center gap-x-2">
        <button type="button" id="addRedirect" class="flex w-max py-2 px-3 items-center gap-x-2 text-sm font-semibold rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" aria-haspopup="dialog" aria-controls="redirect-rule-popup">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12h14"></path>
            <path d="M12 5v14"></path>
          </svg>
          <?php esc_html_e('Add Redirect', 'crownify'); ?>
        </button>
        <button type="button" id="importRedirects" class="flex w-max py-2 px-3 items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none" aria-haspopup="dialog" aria-controls="redirect-import-popup" data-dp-open-overlay="#redirect-import-popup">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3v12"></path>
            <path d="m8 11 4 4 4-4"></path>
            <path d="M5 21h14"></path>
          </svg>
          <?php esc_html_e('Import', 'crownify'); ?>
        </button>
        <button type="button" id="exportRedirects" class="flex w-max py-2 px-3 items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 15V3"></path>
            <path d="m8 7 4-4 4 4"></path>
            <path d="M5 21h14"></path>
          </svg>
          <?php esc_html_e('Export', 'crownify'); ?>
        </button>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th scope="col" class="ps-6 pe-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Source', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Target', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Type', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Code', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Hits', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Last used', 'crownify'); ?></th>
              <th scope="col" class="ps-3 pe-6 py-3 text-end"></th>
            </tr>
          </thead>
          <tbody id="redirectRows" class="divide-y divide-gray-200"></tbody>
        </table>
      </div>
      <div class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-t border-gray-200">
        <p class="text-sm text-gray-600">
          <?php esc_html_e('Total redirects:', 'crownify'); ?>
          <span class="font-semibold text-gray-800" id="totalRedirects">0</span>
        </p>
        <div class="hidden gap-x-2" id="redirectPagination">
          <button type="button" id="redirectPrev" class="py-1.5 px-2 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
            <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m15 18-6-6 6-6" />
            </svg>
            <?php esc_html_e('Prev', 'crownify'); ?>
          </button>
          <button type="button" id="redirectNext" class="py-1.5 px-2 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
            <?php esc_html_e('Next', 'crownify'); ?>
            <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m9 18 6-6-6-6" />
            </svg>
          </button>
        </div>
      </div>
    </section>

    <!-- 404 log -->
    <section class="w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="log">
      <div class="px-6 py-3 flex items-center justify-between gap-3 border-b border-gray-200">
        <p class="text-xs text-gray-500">
          <?php esc_html_e('URLs that returned 404, most requested first. Deliberate 410s and common bot probes are not listed.', 'crownify'); ?>
        </p>
        <button type="button" id="clearLog" class="shrink-0 py-1.5 px-2.5 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 6h18"></path>
            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path>
            <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
          </svg>
          <?php esc_html_e('Clear log', 'crownify'); ?>
        </button>
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th scope="col" class="ps-6 pe-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('URL', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Hits', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Last seen', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Referrer', 'crownify'); ?></th>
              <th scope="col" class="ps-3 pe-6 py-3 text-end"></th>
            </tr>
          </thead>
          <tbody id="logRows" class="divide-y divide-gray-200"></tbody>
        </table>
      </div>
      <div class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-t border-gray-200">
        <p class="text-sm text-gray-600">
          <?php esc_html_e('Total logged URLs:', 'crownify'); ?>
          <span class="font-semibold text-gray-800" id="totalLogged">0</span>
        </p>
        <div class="hidden gap-x-2" id="logPagination">
          <button type="button" id="logPrev" class="py-1.5 px-2 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
            <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m15 18-6-6 6-6" />
            </svg>
            <?php esc_html_e('Prev', 'crownify'); ?>
          </button>
          <button type="button" id="logNext" class="py-1.5 px-2 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
            <?php esc_html_e('Next', 'crownify'); ?>
            <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m9 18 6-6-6-6" />
            </svg>
          </button>
        </div>
      </div>
    </section>

    <!-- Orphans -->
    <section class="w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="orphans">
      <?php if (!Utils::hasActivePro()): ?>
      <div class="px-6 py-12 text-center">
        <h3 class="text-base font-semibold text-gray-800">
          <?php esc_html_e('Find pages nothing links to', 'crownify'); ?>
        </h3>
        <p class="mx-auto mt-1 max-w-md text-sm text-gray-500">
          <?php esc_html_e('An orphan page is published, sits in your sitemap, and is reachable by no link on your own site, so search engines treat it as unimportant. Crownify Pro lists them, and suggests where to link from while you write.', 'crownify'); ?>
        </p>
        <button type="button" data-needs-active-pro="true" class="group/pro mt-4 inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-gradient-to-r from-violet-600 to-indigo-600 px-3.5 py-2 text-sm font-medium text-white shadow-sm hover:from-violet-700 hover:to-indigo-700 hover:shadow-md hover:shadow-violet-500/30">
          <span aria-hidden="true" class="relative inline-block h-4 w-7 shrink-0 rounded-full bg-white/25 transition-colors duration-200 group-hover/pro:bg-white/40"><span class="absolute left-0.5 top-0.5 size-3 rounded-full bg-white shadow-sm transition-shadow duration-200 group-hover/pro:ring-2 group-hover/pro:ring-white/40"></span></span>
          <?php echo esc_html(Utils::getUpgradeLabel()); ?>
        </button>
      </div>
      <?php else: ?>
      <div class="px-6 py-3 flex items-center justify-between gap-3 border-b border-gray-200">
        <p id="orphanSummary" class="text-xs text-gray-500">
          <?php esc_html_e('Published pages with no links pointing at them from your own content.', 'crownify'); ?>
        </p>
        <button type="button" id="rescanOrphans" class="shrink-0 py-1.5 px-2.5 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
          <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path>
            <path d="M21 3v5h-5"></path>
            <path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"></path>
            <path d="M8 16H3v5"></path>
          </svg>
          <?php esc_html_e('Rescan', 'crownify'); ?>
        </button>
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th scope="col" class="ps-6 pe-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Page', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Type', 'crownify'); ?></th>
              <th scope="col" class="px-3 py-3 text-start text-xs font-semibold uppercase tracking-wide text-gray-800"><?php esc_html_e('Last modified', 'crownify'); ?></th>
              <th scope="col" class="ps-3 pe-6 py-3 text-end"></th>
            </tr>
          </thead>
          <tbody id="orphanRows" class="divide-y divide-gray-200"></tbody>
        </table>
      </div>
      <div class="px-6 py-4 border-t border-gray-200">
        <p class="text-sm text-gray-600">
          <?php esc_html_e('Total orphans:', 'crownify'); ?>
          <span class="font-semibold text-gray-800" id="totalOrphans">0</span>
        </p>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- Opening always goes through the module so the form is populated first;
     this is the overlay component's trigger, clicked programmatically. -->
<button type="button" id="openRuleModal" class="hidden" tabindex="-1" aria-hidden="true" data-dp-open-overlay="#redirect-rule-popup"></button>

<!-- Add / edit rule -->
<form id="redirect-rule-popup" class="fixed inset-0 z-[100000] invisible data-[open=true]:visible data-[open=true]:opacity-100 data-[open=true]:duration-300 opacity-0 ease-out transition-all max-w-xl w-full !m-auto h-max flex items-center" role="dialog" tabindex="-1" aria-labelledby="redirect-rule-popup-label" data-dp-overlay="#redirect-rule-popup">
  <div class="w-full max-h-[calc(100vh-6rem)] flex flex-col bg-white rounded-xl pointer-events-auto shadow-[0_10px_40px_10px_rgba(0,0,0,0.08)]">
    <div class="py-2.5 px-4 flex justify-between items-center border-b">
      <h3 id="redirect-rule-popup-label" class="text-base font-medium text-gray-800">
        <?php esc_html_e('Add Redirect', 'crownify'); ?>
      </h3>
      <button type="button" class="size-6 inline-flex justify-center items-center gap-x-2 rounded-full border border-transparent bg-gray-100 text-gray-800 hover:bg-gray-200 focus:outline-none" aria-label="Close" data-dp-close-overlay="#redirect-rule-popup">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M18 6 6 18" />
          <path d="m6 6 12 12" />
        </svg>
      </button>
    </div>
    <div class="p-4 space-y-5 overflow-y-auto">
      <input type="hidden" name="id" value="0">
      <div>
        <label for="redirectSource" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Source', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "right"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('The old path, relative to your site root. The domain, query string and trailing slash are ignored when matching.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <input type="text" id="redirectSource" name="source" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="/old-page" autocomplete="off" required>
      </div>
      <div>
        <label for="redirectType" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Match', 'crownify'); ?>
        </label>
        <select id="redirectType" name="type" data-dp-select='{
          "placeholder": "<?php esc_attr_e('Select match type', 'crownify'); ?>"
          }'>
          <option value="exact" selected="selected" data-dp-select-option='{
            "description": "<?php esc_attr_e('Matches this one path exactly. The right choice almost every time.', 'crownify'); ?>"
            }'><?php esc_html_e('Exact', 'crownify'); ?></option>
          <option value="wildcard" data-dp-select-option='{
            "description": "<?php esc_attr_e('* stands for anything. /blog/* catches everything under /blog/, and *sale* catches any URL containing “sale”.', 'crownify'); ?>"
            }'><?php esc_html_e('Wildcard', 'crownify'); ?></option>
          <option value="regex" data-dp-select-option='{
            "description": "<?php esc_attr_e('A full regular expression, for patterns a wildcard cannot express.', 'crownify'); ?>"
            }'><?php esc_html_e('Regex', 'crownify'); ?></option>
        </select>
        <p class="mt-1 text-xs text-gray-500">
          <?php esc_html_e('With wildcard or regex, use $1 in the target to insert what * or the first group captured.', 'crownify'); ?>
        </p>
      </div>
      <div id="redirectTargetWrap">
        <label for="redirectTarget" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Target', 'crownify'); ?>
        </label>
        <input type="text" id="redirectTarget" name="target" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="/new-page" autocomplete="off">
        <p class="mt-1 text-xs text-gray-500">
          <?php esc_html_e('A path on this site, or a full URL on another domain.', 'crownify'); ?>
        </p>
      </div>
      <div>
        <label for="redirectCode" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Status code', 'crownify'); ?>
        </label>
        <select id="redirectCode" name="code" data-dp-select='{
          "placeholder": "<?php esc_attr_e('Select status code', 'crownify'); ?>"
          }'>
          <option value="301" selected="selected" data-dp-select-option='{
            "description": "<?php esc_attr_e('Content moved for good. Passes ranking signals to the target. Use this unless you have a reason not to.', 'crownify'); ?>"
            }'><?php esc_html_e('301 Moved permanently', 'crownify'); ?></option>
          <option value="302" data-dp-select-option='{
            "description": "<?php esc_attr_e('A temporary detour. The old URL keeps its ranking, so search engines carry on indexing it.', 'crownify'); ?>"
            }'><?php esc_html_e('302 Found', 'crownify'); ?></option>
          <option value="307" data-dp-select-option='{
            "description": "<?php esc_attr_e('Like 302, but keeps the request method. Matters for forms, rarely for pages.', 'crownify'); ?>"
            }'><?php esc_html_e('307 Temporary redirect', 'crownify'); ?></option>
          <option value="308" data-dp-select-option='{
            "description": "<?php esc_attr_e('Like 301, but keeps the request method. Use 301 unless you know you need this.', 'crownify'); ?>"
            }'><?php esc_html_e('308 Permanent redirect', 'crownify'); ?></option>
          <option value="410" data-dp-select-option='{
            "description": "<?php esc_attr_e('The page is deliberately gone and is not coming back. Drops it from the index faster than a 404, and needs no target.', 'crownify'); ?>"
            }'><?php esc_html_e('410 Gone', 'crownify'); ?></option>
          <option value="451" data-dp-select-option='{
            "description": "<?php esc_attr_e('Removed for legal reasons, such as a takedown or a court order. Also needs no target.', 'crownify'); ?>"
            }'><?php esc_html_e('451 Unavailable for legal reasons', 'crownify'); ?></option>
        </select>
      </div>
      <label for="redirectMatchExisting" class="flex items-start gap-x-3 cursor-pointer">
        <input type="checkbox" id="redirectMatchExisting" name="match_existing" value="1" class="mt-0.5 shrink-0 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
        <span>
          <span class="block text-sm font-medium text-gray-800"><?php esc_html_e('Redirect even if the page exists', 'crownify'); ?></span>
          <span class="block mt-0.5 text-xs text-gray-500"><?php esc_html_e('Off keeps the current behaviour: the rule only runs when the URL is a 404. On sends visitors away even when that path is a published page.', 'crownify'); ?></span>
        </span>
      </label>
    </div>
    <div class="py-2.5 px-4 flex justify-end items-center gap-x-2 border-t">
      <button type="button" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50" data-dp-close-overlay="#redirect-rule-popup">
        <?php esc_html_e('Cancel', 'crownify'); ?>
      </button>
      <button type="submit" id="saveRedirect" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 disabled:pointer-events-none">
        <?php esc_html_e('Save Redirect', 'crownify'); ?>
      </button>
    </div>
  </div>
</form>

<!-- Import -->
<form id="redirect-import-popup" class="fixed inset-0 z-[100000] invisible data-[open=true]:visible data-[open=true]:opacity-100 data-[open=true]:duration-300 opacity-0 ease-out transition-all max-w-xl w-full !m-auto h-max flex items-center" role="dialog" tabindex="-1" aria-labelledby="redirect-import-popup-label" data-dp-overlay="#redirect-import-popup">
  <div class="w-full max-h-[calc(100vh-6rem)] flex flex-col bg-white rounded-xl pointer-events-auto shadow-[0_10px_40px_10px_rgba(0,0,0,0.08)]">
    <div class="py-2.5 px-4 flex justify-between items-center border-b">
      <h3 id="redirect-import-popup-label" class="text-base font-medium text-gray-800">
        <?php esc_html_e('Import Redirects', 'crownify'); ?>
      </h3>
      <button type="button" class="size-6 inline-flex justify-center items-center gap-x-2 rounded-full border border-transparent bg-gray-100 text-gray-800 hover:bg-gray-200 focus:outline-none" aria-label="Close" data-dp-close-overlay="#redirect-import-popup">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M18 6 6 18" />
          <path d="m6 6 12 12" />
        </svg>
      </button>
    </div>
    <div class="p-4 space-y-4 overflow-y-auto">
      <p class="text-xs text-gray-500">
        <?php esc_html_e('One rule per line: source, target, type, code, enabled, and optionally whether to redirect even if the page exists. The header row is optional. Rules that would create a loop are reported and skipped rather than failing the whole import.', 'crownify'); ?>
      </p>
      <div>
        <label for="importFile" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('CSV file', 'crownify'); ?>
        </label>
        <input type="file" id="importFile" accept=".csv,text/csv,text/plain" class="block w-full border border-gray-200 shadow-sm rounded-lg text-sm focus:z-10 focus:border-blue-500 focus:ring-blue-500 file:bg-gray-50 file:border-0 file:me-4 file:py-2 file:px-4 file:text-sm file:font-semibold">
      </div>
      <div>
        <label for="importCsv" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Or paste CSV', 'crownify'); ?>
        </label>
        <textarea id="importCsv" name="csv" rows="8" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm font-mono placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="/old-page,/new-page,exact,301" spellcheck="false"></textarea>
      </div>
    </div>
    <div class="py-2.5 px-4 flex justify-end items-center gap-x-2 border-t">
      <button type="button" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50" data-dp-close-overlay="#redirect-import-popup">
        <?php esc_html_e('Cancel', 'crownify'); ?>
      </button>
      <button type="submit" id="runImport" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 disabled:pointer-events-none">
        <?php esc_html_e('Import', 'crownify'); ?>
      </button>
    </div>
  </div>
</form>
