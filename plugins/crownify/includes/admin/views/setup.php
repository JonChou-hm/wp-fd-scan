<?php

use DaftPlug\Rankify\Helpers\Utils;
use DaftPlug\Rankify\Admin\SetupWizard;

if (!defined('ABSPATH')) {
  exit();
}

$rankifySteps = [
  'welcome' => __('Welcome', 'crownify'),
  'import' => __('Existing data', 'crownify'),
  'site' => __('Your site', 'crownify'),
  'content' => __('What gets indexed', 'crownify'),
  'connect' => __('Connect', 'crownify'),
  'done' => __('Done', 'crownify'),
];

$rankifySiteType = SetupWizard::guessSiteType();
$rankifyPostTypes = SetupWizard::postTypes();
?>
<div class="max-w-3xl w-full mx-auto flex flex-col gap-5" id="setupWizard" data-step="welcome" data-finish-url="<?php echo esc_url(admin_url('admin.php?page=rankify')); ?>">
  <ol class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
    <?php
    $rankifyIndex = 0;
    foreach ($rankifySteps as $rankifyStepId => $rankifyStepLabel):
      $rankifyIndex++; ?>
    <li class="flex items-center gap-2" data-step-marker="<?php echo esc_attr($rankifyStepId); ?>">
      <span class="flex size-5 items-center justify-center rounded-full bg-gray-200 text-[11px] font-semibold text-gray-600" data-step-number><?php echo esc_html($rankifyIndex); ?></span>
      <span data-step-label><?php echo esc_html($rankifyStepLabel); ?></span>
      <?php if ($rankifyIndex < count($rankifySteps)): ?>
      <span class="text-gray-300">›</span>
      <?php endif; ?>
    </li>
    <?php
    endforeach;
    ?>
  </ol>

  <form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col bg-white border border-gray-200 shadow-sm rounded-xl">
    <!-- Welcome -->
    <section class="p-8 hidden data-[active=true]:block" data-panel="welcome">
      <h2 class="text-xl font-semibold text-gray-800"><?php esc_html_e('Crownify is already working', 'crownify'); ?></h2>
      <p class="mt-2 text-sm text-gray-600">
        <?php esc_html_e('Titles, meta descriptions, canonicals, Open Graph tags, schema and an XML sitemap are being produced right now, using defaults that reproduce what WordPress already did and improve on it. Nothing here is required. The next few questions just make the output fit your site.', 'crownify'); ?>
      </p>

      <?php if (SetupWizard::siteIsDiscouraged()): ?>
      <div class="mt-5 flex gap-x-3 bg-red-50 border border-red-200 rounded-xl py-3 px-4" role="alert">
        <svg class="size-4 text-red-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
          <path d="M12 9v4"></path>
          <path d="M12 17h.01"></path>
        </svg>
        <div class="grow">
          <h3 class="text-sm font-semibold text-red-800"><?php esc_html_e('This site is hidden from search engines', 'crownify'); ?></h3>
          <p class="mt-0.5 text-xs text-red-700">
        <?php
        /* translators: %s: link to the WordPress Reading settings screen. */
        $rankifySetupDiscouraged = __('WordPress is set to discourage indexing, which overrides everything Crownify does. If this site is live, turn it off in %s.', 'crownify');
        printf(wp_kses($rankifySetupDiscouraged, ['a' => ['href' => [], 'class' => []]]), '<a href="' . esc_url(admin_url('options-reading.php')) . '" class="underline font-semibold">' . esc_html__('Settings → Reading', 'crownify') . '</a>');
        ?>
          </p>
        </div>
      </div>
      <?php endif; ?>
    </section>

    <!-- Existing SEO data -->
    <section class="p-8 hidden data-[active=true]:block" data-panel="import">
      <h2 class="text-xl font-semibold text-gray-800"><?php esc_html_e('Coming from another SEO plugin?', 'crownify'); ?></h2>
      <p class="mt-2 text-sm text-gray-600">
        <?php esc_html_e('There is nothing to import. Crownify reads the titles, descriptions, canonicals, focus keywords and robots settings you already wrote in Yoast, Rank Math, All in One SEO or SEOPress, and serves them straight away, whether or not those plugins are still installed.', 'crownify'); ?>
      </p>
      <ul class="mt-4 space-y-2 text-sm text-gray-600">
        <li class="flex gap-x-2">
          <svg class="mt-0.5 size-4 shrink-0 text-emerald-600" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
          <?php esc_html_e('Nothing is copied, moved or deleted, so your old plugin keeps working exactly as it did.', 'crownify'); ?>
        </li>
        <li class="flex gap-x-2">
          <svg class="mt-0.5 size-4 shrink-0 text-emerald-600" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
          <?php esc_html_e('Anything you write in Crownify takes over permanently, with no merge step to think about.', 'crownify'); ?>
        </li>
        <li class="flex gap-x-2">
          <svg class="mt-0.5 size-4 shrink-0 text-emerald-600" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
          <?php esc_html_e('Template variables are translated, so a Rank Math title does not render as %title% in Google.', 'crownify'); ?>
        </li>
      </ul>
      <div id="setupImportSources" class="mt-5 text-sm text-gray-500"></div>
    </section>

    <!-- Site -->
    <section class="p-8 space-y-6 hidden data-[active=true]:block" data-panel="site">
      <div>
        <h2 class="text-xl font-semibold text-gray-800"><?php esc_html_e('Who publishes this site?', 'crownify'); ?></h2>
        <p class="mt-2 text-sm text-gray-600">
          <?php esc_html_e('This becomes the publisher in your structured data: the entity Google and AI assistants attribute your content to.', 'crownify'); ?>
        </p>
      </div>
      <div>
        <label for="schemaSiteType" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800"><?php esc_html_e('Site represents', 'crownify'); ?></label>
        <select id="schemaSiteType" name="schemaSiteType" data-dp-select='{
          "placeholder": "<?php esc_attr_e('Select', 'crownify'); ?>"
          }'>
          <option value="organization" <?php selected($rankifySiteType, 'organization'); ?> data-dp-select-option='{
            "description": "<?php esc_attr_e('A company, shop, agency, charity or publication. Your logo becomes the publisher image in search results.', 'crownify'); ?>"
            }'><?php esc_html_e('An organization', 'crownify'); ?></option>
          <option value="person" <?php selected($rankifySiteType, 'person'); ?> data-dp-select-option='{
            "description": "<?php esc_attr_e('A personal blog, portfolio or freelance site published under your own name.', 'crownify'); ?>"
            }'><?php esc_html_e('A person', 'crownify'); ?></option>
        </select>
      </div>
      <div>
        <label for="schemaSiteName" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800"><?php esc_html_e('Name', 'crownify'); ?></label>
        <input type="text" id="schemaSiteName" name="schemaSiteName" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr(Utils::getSetting('schemaSiteName')); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>" autocomplete="off">
        <p class="mt-1 text-xs text-gray-500"><?php esc_html_e('The organization or person name, which may differ from the site title.', 'crownify'); ?></p>
      </div>
    </section>

    <!-- Content -->
    <section class="p-8 space-y-6 hidden data-[active=true]:block" data-panel="content">
      <div>
        <h2 class="text-xl font-semibold text-gray-800"><?php esc_html_e('Anything that should stay out of search?', 'crownify'); ?></h2>
        <p class="mt-2 text-sm text-gray-600">
          <?php esc_html_e('Everything is indexable by default. Switch off any content type that exists for the site to work but has no value as a search result. All of this can be changed later, in more detail, under Content Types.', 'crownify'); ?>
        </p>
      </div>
      <div class="space-y-3">
        <?php foreach ($rankifyPostTypes as $rankifyType => $rankifyTypeLabel): ?>
        <div class="relative bg-white border border-gray-200 rounded-xl py-2 px-3">
          <label for="titles_<?php echo esc_attr($rankifyType); ?>_noindex" class="cursor-pointer flex gap-x-3">
            <div class="grow">
              <h3 class="text-sm text-gray-800 font-semibold"><?php echo esc_html($rankifyTypeLabel); ?></h3>
              <p class="mt-0.5 text-xs text-gray-500"><?php esc_html_e('Keep these out of search results', 'crownify'); ?></p>
            </div>
            <div class="flex justify-between items-center">
              <div class="relative inline-block">
                <!-- Bound directly to titles[type][noindex], the same key Resolver reads
                     and the Content Types tab writes. An inverted "should appear"
                     toggle would have to be flipped in two places and would
                     eventually disagree with the settings screen. -->
                <input type="checkbox" id="titles_<?php echo esc_attr($rankifyType); ?>_noindex" name="titles[<?php echo esc_attr($rankifyType); ?>][noindex]" class="relative w-11 h-6 !p-px bg-gray-100 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start" <?php checked(Utils::getSetting("titles[{$rankifyType}][noindex]"), 'on'); ?>>
              </div>
            </div>
          </label>
        </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- Connect -->
    <section class="p-8 space-y-6 hidden data-[active=true]:block" data-panel="connect">
      <div>
        <h2 class="text-xl font-semibold text-gray-800"><?php esc_html_e('Search Console and social', 'crownify'); ?></h2>
        <p class="mt-2 text-sm text-gray-600">
          <?php esc_html_e('Optional, and both can wait. The verification code proves you own the site; the X handle is credited when your pages are shared.', 'crownify'); ?>
        </p>
      </div>
      <div>
        <label for="verifyGoogle" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800"><?php esc_html_e('Google Search Console verification code', 'crownify'); ?></label>
        <input type="text" id="verifyGoogle" name="verifyGoogle" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr(Utils::getSetting('verifyGoogle')); ?>" placeholder="google1a2b3c4d5e6f7g8h" autocomplete="off">
        <p class="mt-1 text-xs text-gray-500"><?php esc_html_e('From Search Console, choose the HTML tag method and paste the content value here.', 'crownify'); ?></p>
      </div>
      <div>
        <label for="socialTwitterSite" class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800"><?php esc_html_e('X (Twitter) handle', 'crownify'); ?></label>
        <input type="text" id="socialTwitterSite" name="socialTwitterSite" class="py-2 px-3 block w-full border-gray-200 rounded-lg text-sm placeholder:text-gray-400 focus:border-blue-500 focus:ring-blue-500" value="<?php echo esc_attr(Utils::getSetting('socialTwitterSite')); ?>" placeholder="@yourhandle" autocomplete="off">
      </div>
    </section>

    <!-- Done -->
    <section class="p-8 hidden data-[active=true]:block" data-panel="done">
      <h2 class="text-xl font-semibold text-gray-800"><?php esc_html_e('That’s it', 'crownify'); ?></h2>
      <p class="mt-2 text-sm text-gray-600">
        <?php esc_html_e('Your answers were saved as you went. Crownify is producing meta tags, structured data and a sitemap for every page on this site.', 'crownify'); ?>
      </p>
      <div class="mt-5 grid gap-3 sm:grid-cols-2">
        <a href="<?php echo esc_url(admin_url('admin.php?page=rankify')); ?>" class="rounded-xl border border-gray-200 p-4 hover:bg-gray-50">
          <h3 class="text-sm font-semibold text-gray-800"><?php esc_html_e('Overview', 'crownify'); ?></h3>
          <p class="mt-0.5 text-xs text-gray-500"><?php esc_html_e('What is set up, and what still needs attention.', 'crownify'); ?></p>
        </a>
        <a href="<?php echo esc_url(home_url('/sitemap.xml')); ?>" target="_blank" rel="noopener" class="rounded-xl border border-gray-200 p-4 hover:bg-gray-50">
          <h3 class="text-sm font-semibold text-gray-800"><?php esc_html_e('Your sitemap', 'crownify'); ?></h3>
          <p class="mt-0.5 text-xs text-gray-500"><?php esc_html_e('Submit this URL to Search Console.', 'crownify'); ?></p>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=rankify-settings')); ?>" class="rounded-xl border border-gray-200 p-4 hover:bg-gray-50">
          <h3 class="text-sm font-semibold text-gray-800"><?php esc_html_e('Settings', 'crownify'); ?></h3>
          <p class="mt-0.5 text-xs text-gray-500"><?php esc_html_e('Title templates, schema, social, AI and more.', 'crownify'); ?></p>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=rankify-redirects')); ?>" class="rounded-xl border border-gray-200 p-4 hover:bg-gray-50">
          <h3 class="text-sm font-semibold text-gray-800"><?php esc_html_e('Redirects & Links', 'crownify'); ?></h3>
          <p class="mt-0.5 text-xs text-gray-500"><?php esc_html_e('Catch broken URLs before they cost you traffic.', 'crownify'); ?></p>
        </a>
      </div>
    </section>

    <div class="px-8 py-4 flex items-center justify-between gap-3 border-t border-gray-200">
      <button type="button" id="setupBack" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-gray-200 bg-white text-gray-800 shadow-sm hover:bg-gray-50 disabled:opacity-50 disabled:pointer-events-none">
        <?php esc_html_e('Back', 'crownify'); ?>
      </button>
      <div class="flex items-center gap-x-2">
        <a href="<?php echo esc_url(admin_url('admin.php?page=rankify')); ?>" id="setupSkip" class="py-2 px-3 text-sm font-medium text-gray-500 hover:text-gray-800">
          <?php esc_html_e('Skip setup', 'crownify'); ?>
        </a>
        <button type="button" id="setupNext" class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-semibold rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700">
          <?php esc_html_e('Continue', 'crownify'); ?>
        </button>
      </div>
    </div>
  </form>
</div>
