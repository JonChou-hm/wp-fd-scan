<?php
if (!defined('ABSPATH')) {
  exit();
}

$rankifySections = [
  'general' => [
    'label' => __('General', 'crownify'),
    'icon' => '<path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915" /><circle cx="12" cy="12" r="3" />',
  ],
  'content' => [
    'label' => __('Content Types', 'crownify'),
    'icon' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" /><path d="M14 2v4a2 2 0 0 0 2 2h4" /><path d="M10 9H8" /><path d="M16 13H8" /><path d="M16 17H8" />',
  ],
  'sitemaps' => [
    'label' => __('Sitemaps', 'crownify'),
    'icon' => '<path d="M3 12h.01" /><path d="M3 18h.01" /><path d="M3 6h.01" /><path d="M8 12h13" /><path d="M8 18h13" /><path d="M8 6h13" />',
  ],
  'search-console' => [
    'label' => __('Search Console', 'crownify'),
    'icon' => '<path d="M3 3v16a2 2 0 0 0 2 2h16" /><path d="M18 17V9" /><path d="M13 17V5" /><path d="M8 17v-3" />',
  ],
  'schema' => [
    'label' => __('Schema', 'crownify'),
    'icon' => '<path d="M12 2v20" /><path d="m4.93 10.93 1.41 1.41" /><path d="M2 18h2" /><path d="M20 18h2" /><path d="m19.07 10.93-1.41 1.41" /><path d="M22 22H2" /><path d="m8 6 4-4 4 4" /><path d="M16 18a4 4 0 0 0-8 0" />',
  ],
  'redirects' => [
    'label' => __('Redirects & Links', 'crownify'),
    'icon' => '<path d="M15 3h6v6" /><path d="M10 14 21 3" /><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />',
  ],
  'social' => [
    'label' => __('Social', 'crownify'),
    'icon' => '<circle cx="18" cy="5" r="3" /><circle cx="6" cy="12" r="3" /><circle cx="18" cy="19" r="3" /><line x1="8.59" x2="15.42" y1="13.51" y2="17.49" /><line x1="15.41" x2="8.59" y1="6.51" y2="10.49" />',
  ],
  'ai' => [
    'label' => __('AI & GEO', 'crownify'),
    'icon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" /><path d="M19 3v4" /><path d="M17 5h4" />',
  ],
  'notifications' => [
    'label' => __('Notifications', 'crownify'),
    'icon' => '<path d="M10.268 21a2 2 0 0 0 3.464 0" /><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326" />',
  ],
];

// Two site-wide conditions override everything configured below, so they are
// raised above the tab rail rather than inside whichever tab they relate to —
// someone reading the Sitemaps tab still needs to know the site is set to
// noindex, because nothing on that tab will work while it is.
$rankifyDiscouraged = 0 === (int) get_option('blog_public');
$rankifyConflicts = class_exists('\DaftPlug\Rankify\Features\Meta\Social') ? \DaftPlug\Rankify\Features\Meta\Social::detectConflicts() : [];
?>

<?php if ($rankifyDiscouraged): ?>
<div id="alertDiscouragingSearchEngines" class="max-w-6xl 2xl:max-w-7xl w-full mx-auto mb-5 flex gap-x-3 bg-red-50 border border-red-200 rounded-xl py-3 px-4" role="alert">
  <svg class="size-4 text-red-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
    <path d="M12 9v4"></path>
    <path d="M12 17h.01"></path>
  </svg>
  <div class="grow">
    <h3 class="text-sm font-semibold text-red-800">
      <?php esc_html_e('This site is blocking search engines', 'crownify'); ?>
    </h3>
    <p class="mt-0.5 text-xs text-red-700">
        <?php
        /* translators: %s: link to the WordPress Reading settings screen. */
        $rankifyDiscouragedNotice = __('WordPress is set to discourage search engines from indexing this site, so Crownify is forced to output "noindex" on every page and none of the settings below can take effect. This is normal on a staging site. Turn it off in %s when you go live.', 'crownify');
        printf(wp_kses($rankifyDiscouragedNotice, ['a' => ['href' => [], 'class' => []]]), '<a href="' . esc_url(admin_url('options-reading.php')) . '" class="underline font-semibold">' . esc_html__('Reading Settings', 'crownify') . '</a>');
        ?>
    </p>
  </div>
</div>
<?php endif; ?>

<?php if (!empty($rankifyConflicts)): ?>
<div id="alertConflictingSeoPlugin" class="max-w-6xl 2xl:max-w-7xl w-full mx-auto mb-5 flex gap-x-3 bg-yellow-50 border border-yellow-200 rounded-xl py-3 px-4" role="alert">
  <svg class="size-4 text-yellow-800 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
    <path d="M12 9v4"></path>
    <path d="M12 17h.01"></path>
  </svg>
  <div class="grow">
    <h3 class="text-sm font-semibold text-yellow-800">
      <?php esc_html_e('Another SEO plugin is active', 'crownify'); ?>
    </h3>
    <p class="mt-0.5 text-xs text-yellow-700">
      <?php printf(
        /* translators: %s: comma-separated list of conflicting plugin names. */
        esc_html__('%s is also adding titles, meta descriptions and social tags. Two plugins writing the same tags means search engines see duplicates and pick unpredictably between them. Deactivate the other plugin, and you can import its data first.', 'crownify'),
        '<strong>' . esc_html(implode(', ', $rankifyConflicts)) . '</strong>',
      ); ?>
    </p>
  </div>
</div>
<?php endif; ?>

<div class="max-w-6xl 2xl:max-w-7xl w-full mx-auto flex flex-col lg:flex-row bg-white border border-gray-200 shadow-sm rounded-xl" data-dp-tabs='{
  "useHash": true
}'>
  <nav class="w-full lg:w-56 xl:w-64 shrink-0 bg-gray-50 max-lg:rounded-t-xl lg:rounded-s-xl" role="tablist">
    <div class="flex lg:flex-col justify-center lg:justify-start gap-1 p-5 lg:sticky lg:top-24 overflow-x-auto lg:overflow-visible [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
      <?php foreach ($rankifySections as $rankifySectionId => $rankifySection): ?>
      <button type="button" class="data-[active]:bg-gray-200 data-[active]:text-gray-900 data-[active]:font-medium py-2 px-2.5 lg:px-3 inline-flex shrink-0 lg:w-full whitespace-nowrap items-center justify-center lg:justify-start gap-x-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 rounded-lg cursor-pointer disabled:opacity-50 disabled:pointer-events-none focus:outline-hidden" data-dp-tab-toggle="<?php echo esc_attr($rankifySectionId); ?>">
        <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <?php echo wp_kses($rankifySection['icon'], [
            'path' => ['d' => true],
            'circle' => ['cx' => true, 'cy' => true, 'r' => true],
            'line' => ['x1' => true, 'x2' => true, 'y1' => true, 'y2' => true],
          ]); ?>
        </svg>
        <span class="hidden lg:block"><?php echo esc_html($rankifySection['label']); ?></span>
      </button>
      <?php endforeach; ?>
    </div>
  </nav>
  <div class="min-w-0 grow">
    <?php foreach ($rankifySections as $rankifySectionId => $rankifySection): ?>
    <section class="space-y-5 w-full hidden data-[active=true]:block animate-[pageFade_.15s]" data-dp-tab-content="<?php echo esc_attr($rankifySectionId); ?>">
      <?php include path_join(RANKIFY_DIR_PATH, 'includes/admin/views/settings-' . $rankifySectionId . '.php'); ?>
    </section>
    <?php endforeach; ?>
  </div>
</div>
