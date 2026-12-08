<?php
use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

if (class_exists('\DaftPlug\Rankify\Features\SearchConsole') && Utils::hasActivePro()) {
  $rankifyGsc = \DaftPlug\Rankify\Features\SearchConsole::settingsScreen();
} else {
  $rankifyGscClientId = trim((string) Utils::getSetting('searchConsoleClientId'));
  $rankifyGscSecret = trim((string) Utils::getSetting('searchConsoleClientSecret'));
  $rankifyGsc = [
    'pro' => Utils::hasActivePro(),
    'configured' => '' !== $rankifyGscClientId && '' !== $rankifyGscSecret,
    'clientId' => $rankifyGscClientId,
    'secret' => $rankifyGscSecret,
    'redirectUri' => admin_url('admin.php?page=rankify-settings'),
    'connected' => false,
    'property' => trim((string) Utils::getSetting('searchConsoleProperty')),
    'canEncrypt' => function_exists('openssl_encrypt'),
    'error' => '',
    'sites' => [],
    'report' => ['state' => 'disconnected'],
    'notice' => null,
    'sitemapUrl' => home_url('/sitemap.xml'),
  ];
}

$rankifyGscReport = is_array($rankifyGsc['report'] ?? null) ? $rankifyGsc['report'] : ['state' => 'disconnected'];
$rankifyGscSummary = $rankifyGscReport['summary'] ?? ['clicks' => null, 'impressions' => null, 'ctr' => null, 'position' => null];
$rankifyGscHasNumbers = in_array($rankifyGscReport['state'] ?? '', ['ready', 'empty'], true);

$rankifyGscFormat = static function ($value, $decimals = 0) {
  if (null === $value || '' === $value) {
    return '—';
  }

  return number_format_i18n((float) $value, $decimals);
};
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <fieldset id="subsectionSearchConsoleConnect" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="flex items-center text-base font-semibold text-gray-800">
        <?php if (!Utils::hasActivePro()): ?>
        <span class="mr-1.5 inline-flex items-center gap-1.5 pt-[3px] pb-[2px] pl-[5px] pr-[4px] rounded-lg text-[11px] leading-none font-semibold border border-gray-200 proGlow">Pro</span>
        <?php endif; ?>
        <?php esc_html_e('Search Console', 'crownify'); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Clicks, impressions, CTR and average position, using a Google Cloud OAuth client you create. Crownify stores the refresh token encrypted on this site.', 'crownify'); ?>
      </p>
    </div>

    <?php if (!empty($rankifyGsc['notice']['message'])): ?>
    <div class="<?php echo 'success' === ($rankifyGsc['notice']['type'] ?? '') ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800'; ?> rounded-xl border px-4 py-3 text-sm" role="status">
      <?php echo esc_html($rankifyGsc['notice']['message']); ?>
    </div>
    <?php endif; ?>

    <?php if (!$rankifyGsc['canEncrypt']): ?>
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
      <?php esc_html_e('This server is missing the OpenSSL extension, so Crownify cannot store a Google connection.', 'crownify'); ?>
    </div>
    <?php endif; ?>

    <div class="!mt-5 space-y-6">
      <div id="settingSearchConsoleClientId">
        <label for="searchConsoleClientId" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Google client ID', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('From your Google Cloud project: APIs & Services → Credentials → OAuth client ID → Web application. Enable the Search Console API on that project.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <input id="searchConsoleClientId" name="searchConsoleClientId" type="text" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="1234567890-abc.apps.example.com" value="<?php echo esc_attr($rankifyGsc['clientId']); ?>" autocomplete="off">
      </div>

      <div id="settingSearchConsoleClientSecret">
        <label for="searchConsoleClientSecret" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Google client secret', 'crownify'); ?>
        </label>
        <input id="searchConsoleClientSecret" name="searchConsoleClientSecret" type="password" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr($rankifyGsc['secret']); ?>" autocomplete="new-password">
      </div>

      <div id="settingSearchConsoleRedirect">
        <label for="searchConsoleRedirectUri" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Authorised redirect URI', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('Paste this into the OAuth client, exactly. Google sends the visitor back here after they approve access.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <div class="flex gap-2">
          <input id="searchConsoleRedirectUri" type="text" readonly class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm text-gray-600 bg-gray-50 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr($rankifyGsc['redirectUri']); ?>">
          <button type="button" class="shrink-0 inline-flex items-center justify-center size-10 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50" data-clipboard-content="<?php echo esc_attr($rankifyGsc['redirectUri']); ?>" aria-label="<?php esc_attr_e('Copy redirect URI', 'crownify'); ?>">
            <svg class="clipboard-default size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect width="14" height="14" x="8" y="8" rx="2" ry="2"></rect>
              <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"></path>
            </svg>
            <svg class="clipboard-success hidden size-4 text-emerald-600" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M20 6 9 17l-5-5"></path>
            </svg>
          </button>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <?php if (!empty($rankifyGsc['connected'])): ?>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-200"><?php esc_html_e('Connected', 'crownify'); ?></span>
        <a href="<?php echo esc_url(\DaftPlug\Rankify\Features\SearchConsole::actionUrl('disconnect')); ?>" class="inline-flex items-center rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-800 shadow-sm hover:bg-gray-50"><?php esc_html_e('Disconnect', 'crownify'); ?></a>
        <?php elseif (Utils::hasActivePro() && class_exists('\DaftPlug\Rankify\Features\SearchConsole')): ?>
        <a href="<?php echo esc_url(\DaftPlug\Rankify\Features\SearchConsole::actionUrl('connect')); ?>" class="inline-flex items-center rounded-lg border border-transparent bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"><?php esc_html_e('Connect with Google', 'crownify'); ?></a>
        <?php else: ?>
        <button type="button" data-needs-active-pro="true" class="inline-flex items-center rounded-lg border border-transparent bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"><?php esc_html_e('Connect with Google', 'crownify'); ?></button>
        <?php endif; ?>
        <?php if (empty($rankifyGsc['connected']) && empty($rankifyGsc['configured'])): ?>
        <p class="text-xs text-gray-500"><?php esc_html_e('Save a client ID and secret, then connect. The button uses the saved values, so give the save a moment.', 'crownify'); ?></p>
        <?php endif; ?>
      </div>

      <?php if (!empty($rankifyGsc['connected'])): ?>
      <div id="settingSearchConsoleProperty">
        <label for="searchConsoleProperty" class="inline-flex items-center mb-1.5 text-sm font-medium text-gray-800">
          <?php esc_html_e('Property', 'crownify'); ?>
          <button type="button" class="group/tooltip relative cursor-help ms-1 flex" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
            <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
              <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
            </svg>
            <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
              <?php esc_html_e('The Search Console property these numbers are read from. A domain property looks like sc-domain:example.com. A URL-prefix property includes the scheme and a trailing slash.', 'crownify'); ?>
            </span>
          </button>
        </label>
        <?php if (!empty($rankifyGsc['sites'])): ?>
        <select id="searchConsoleProperty" name="searchConsoleProperty" data-dp-select='{"placeholder": "<?php echo esc_attr__('Select a property', 'crownify'); ?>"}'>
          <option value=""><?php esc_html_e('Select a property', 'crownify'); ?></option>
          <?php
          $rankifyGscSites = $rankifyGsc['sites'];
          $rankifyGscKnown = array_column($rankifyGscSites, 'url');
          if ('' !== $rankifyGsc['property'] && !in_array($rankifyGsc['property'], $rankifyGscKnown, true)) {
            array_unshift($rankifyGscSites, ['url' => $rankifyGsc['property']]);
          }
          foreach ($rankifyGscSites as $rankifyGscSite): ?>
          <option value="<?php echo esc_attr($rankifyGscSite['url']); ?>" <?php selected($rankifyGsc['property'], $rankifyGscSite['url']); ?>><?php echo esc_html($rankifyGscSite['url']); ?></option>
          <?php endforeach;
          ?>
        </select>
        <?php else: ?>
        <input id="searchConsoleProperty" name="searchConsoleProperty" type="text" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" placeholder="https://example.com/" value="<?php echo esc_attr($rankifyGsc['property']); ?>" autocomplete="off">
        <p class="mt-1 text-xs text-gray-500"><?php esc_html_e('Crownify could not list properties. Paste the property URL from Search Console.', 'crownify'); ?></p>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </fieldset>

  <fieldset id="subsectionSearchConsolePerformance" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h5 class="text-base font-semibold text-gray-800">
          <?php esc_html_e('Performance', 'crownify'); ?>
        </h5>
        <p class="text-sm text-gray-500">
          <?php if (!empty($rankifyGscReport['range']['start'])) {
            printf(
              /* translators: 1: start date, 2: end date. */
              esc_html__('Last 28 days of final data, %1$s to %2$s. Cached, and refreshed once a day.', 'crownify'),
              esc_html($rankifyGscReport['range']['start']),
              esc_html($rankifyGscReport['range']['end']),
            );
          } else {
            esc_html_e('Last 28 days of final data. Cached, and refreshed once a day.', 'crownify');
          } ?>
        </p>
      </div>
      <?php if (!empty($rankifyGsc['connected']) && '' !== $rankifyGsc['property'] && class_exists('\DaftPlug\Rankify\Features\SearchConsole')): ?>
      <div class="flex flex-wrap gap-2">
        <a href="<?php echo esc_url(\DaftPlug\Rankify\Features\SearchConsole::actionUrl('refresh')); ?>" class="inline-flex items-center rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-800 shadow-sm hover:bg-gray-50"><?php esc_html_e('Refresh', 'crownify'); ?></a>
        <a href="<?php echo esc_url(\DaftPlug\Rankify\Features\SearchConsole::actionUrl('sitemap')); ?>" class="inline-flex items-center rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-800 shadow-sm hover:bg-gray-50"><?php esc_html_e('Submit sitemap', 'crownify'); ?></a>
      </div>
      <?php endif; ?>
    </div>

    <div class="grid gap-4 sm:grid-cols-4">
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-2xl font-semibold text-gray-800"><?php echo esc_html($rankifyGscHasNumbers ? $rankifyGscFormat($rankifyGscSummary['clicks']) : '—'); ?></p>
        <p class="text-xs text-gray-500"><?php esc_html_e('Clicks', 'crownify'); ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-2xl font-semibold text-gray-800"><?php echo esc_html($rankifyGscHasNumbers ? $rankifyGscFormat($rankifyGscSummary['impressions']) : '—'); ?></p>
        <p class="text-xs text-gray-500"><?php esc_html_e('Impressions', 'crownify'); ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-2xl font-semibold text-gray-800"><?php echo esc_html($rankifyGscHasNumbers ? $rankifyGscFormat((float) $rankifyGscSummary['ctr'] * 100, 1) . '%' : '—'); ?></p>
        <p class="text-xs text-gray-500"><?php esc_html_e('CTR', 'crownify'); ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-2xl font-semibold text-gray-800"><?php echo esc_html($rankifyGscHasNumbers ? $rankifyGscFormat($rankifyGscSummary['position'], 1) : '—'); ?></p>
        <p class="text-xs text-gray-500"><?php esc_html_e('Position', 'crownify'); ?></p>
      </div>
    </div>

    <?php if ('disconnected' === ($rankifyGscReport['state'] ?? 'disconnected')): ?>
    <p class="rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600">
      <?php esc_html_e('Connect Search Console to fill this in. Until then there is nothing to show.', 'crownify'); ?>
    </p>
    <?php elseif ('no-property' === ($rankifyGscReport['state'] ?? '')): ?>
    <p class="rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600">
      <?php esc_html_e('Choose a property above. Crownify does not guess when the account has more than one.', 'crownify'); ?>
    </p>
    <?php elseif ('pending' === ($rankifyGscReport['state'] ?? '')): ?>
    <p class="rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600">
      <?php esc_html_e('The first sync has not finished. Use Refresh, or wait for the daily run.', 'crownify'); ?>
    </p>
    <?php elseif ('error' === ($rankifyGscReport['state'] ?? '')): ?>
    <p class="rounded-lg bg-red-50 px-3 py-3 text-sm text-red-800">
      <?php echo esc_html($rankifyGscReport['error'] ?? ''); ?>
    </p>
    <?php elseif ('empty' === ($rankifyGscReport['state'] ?? '')): ?>
    <p class="rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600">
      <?php esc_html_e('Search Console returned no rows for this period. A new property, or one with no impressions yet, looks like this.', 'crownify'); ?>
    </p>
    <?php endif; ?>

    <div class="grid gap-5 lg:grid-cols-2">
      <div>
        <h3 class="text-sm font-semibold text-gray-800"><?php esc_html_e('Top queries', 'crownify'); ?></h3>
        <?php if (empty($rankifyGscReport['queries'])): ?>
        <p class="mt-2 rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600"><?php esc_html_e('No queries yet.', 'crownify'); ?></p>
        <?php else: ?>
        <ul class="mt-2 divide-y divide-gray-100">
          <?php foreach ($rankifyGscReport['queries'] as $rankifyGscRow): ?>
          <li class="flex items-center gap-3 py-2">
            <span class="grow truncate text-sm text-gray-700" title="<?php echo esc_attr($rankifyGscRow['label']); ?>"><?php echo esc_html($rankifyGscRow['label']); ?></span>
            <span class="shrink-0 text-sm font-semibold text-gray-800"><?php echo esc_html(number_format_i18n((int) $rankifyGscRow['clicks'])); ?></span>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
      <div>
        <h3 class="text-sm font-semibold text-gray-800"><?php esc_html_e('Top pages', 'crownify'); ?></h3>
        <?php if (empty($rankifyGscReport['pages'])): ?>
        <p class="mt-2 rounded-lg bg-gray-50 px-3 py-3 text-sm text-gray-600"><?php esc_html_e('No pages yet.', 'crownify'); ?></p>
        <?php else: ?>
        <ul class="mt-2 divide-y divide-gray-100">
          <?php foreach ($rankifyGscReport['pages'] as $rankifyGscRow): ?>
          <li class="flex items-center gap-3 py-2">
            <span class="grow truncate text-sm text-gray-700" title="<?php echo esc_attr($rankifyGscRow['label']); ?>"><?php echo esc_html($rankifyGscRow['label']); ?></span>
            <span class="shrink-0 text-sm font-semibold text-gray-800"><?php echo esc_html(number_format_i18n((int) $rankifyGscRow['clicks'])); ?></span>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
    </div>
  </fieldset>
</form>
