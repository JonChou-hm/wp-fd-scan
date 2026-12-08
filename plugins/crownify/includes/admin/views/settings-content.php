<?php
use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Every view type the resolver can be asked about, in the order a site owner
 * thinks about them. The array key is the settings key Resolver::template()
 * looks under, so these must stay in step with Context::resolve().
 */
$rankifyEntities = [
  'home' => [
    'label' => __('Homepage', 'crownify'),
    'group' => __('Special Pages', 'crownify'),
    'description' => __('Your front page, whether that is a static page or the blog index.', 'crownify'),
  ],
];

foreach (get_post_types(['public' => true], 'objects') as $rankifyPostType) {
  // Attachments are their own can of worms — WordPress redirects them to the
  // parent post by default, so templating them would describe a page most
  // sites never actually serve.
  if ('attachment' === $rankifyPostType->name) {
    continue;
  }

  $rankifyEntities[$rankifyPostType->name] = [
    'label' => $rankifyPostType->labels->singular_name,
    'group' => __('Post Types', 'crownify'),
    'description' => sprintf(
      /* translators: %s: post type plural name. */
      __('Single %s.', 'crownify'),
      strtolower($rankifyPostType->labels->name),
    ),
    'articleType' => true,
  ];

  if (!empty($rankifyPostType->has_archive)) {
    $rankifyEntities['pta_' . $rankifyPostType->name] = [
      'label' => sprintf(
        /* translators: %s: post type plural name. */
        __('%s Archive', 'crownify'),
        $rankifyPostType->labels->name,
      ),
      'group' => __('Post Types', 'crownify'),
      'description' => __('The archive listing page for this post type.', 'crownify'),
      'disableable' => true,
    ];
  }
}

foreach (get_taxonomies(['public' => true], 'objects') as $rankifyTaxonomy) {
  $rankifyEntities['tax_' . $rankifyTaxonomy->name] = [
    'label' => $rankifyTaxonomy->labels->singular_name,
    'group' => __('Taxonomies', 'crownify'),
    'description' => sprintf(
      /* translators: %s: taxonomy singular name. */
      __('Archive pages for each %s.', 'crownify'),
      strtolower($rankifyTaxonomy->labels->singular_name),
    ),
    'disableable' => true,
  ];
}

$rankifyEntities['author'] = [
  'label' => __('Author Archives', 'crownify'),
  'group' => __('Special Pages', 'crownify'),
  'description' => __('One page per author listing their posts. On a single-author site these duplicate the blog index exactly.', 'crownify'),
  'disableable' => true,
];
$rankifyEntities['date'] = [
  'label' => __('Date Archives', 'crownify'),
  'group' => __('Special Pages', 'crownify'),
  'description' => __('Year, month and day listings. They rarely rank and duplicate your category pages.', 'crownify'),
  'disableable' => true,
];
$rankifyEntities['search'] = [
  'label' => __('Search Results', 'crownify'),
  'group' => __('Special Pages', 'crownify'),
  'description' => __('Internal search result pages.', 'crownify'),
  'forcedNoindex' => __('Search results are always noindexed. The URL space is infinite, so letting a crawler into it wastes your crawl budget and can generate thin pages without limit.', 'crownify'),
];
$rankifyEntities['notFound'] = [
  'label' => __('404 Page', 'crownify'),
  'group' => __('Special Pages', 'crownify'),
  'description' => __('The page shown when nothing matches the URL.', 'crownify'),
  'forcedNoindex' => __('404 pages are always noindexed. They are not content, and indexing them puts error pages in search results.', 'crownify'),
];

// Attachment pages are core's to switch off since WP 6.4 — the toggle here
// drives `wp_attachment_pages_enabled` rather than reimplementing the redirect.
$rankifyEntities['mediaPages'] = [
  'label' => __('Media Pages', 'crownify'),
  'group' => __('Special Pages', 'crownify'),
  'description' => __('WordPress creates a page for every uploaded file containing just that file. On an image-heavy site these can outnumber your real pages.', 'crownify'),
  'mediaToggle' => true,
];

// Group for display while keeping the flat keys the resolver expects.
$rankifyGrouped = [];
foreach ($rankifyEntities as $rankifyKey => $rankifyEntity) {
  $rankifyGrouped[$rankifyEntity['group']][$rankifyKey] = $rankifyEntity;
}

$rankifyToggleClass = 'relative w-11 h-6 !p-px bg-gray-200 !border-transparent !border text-transparent rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus:ring-blue-600 data-[disabled=true]:opacity-50 data-[disabled=true]:pointer-events-none checked:bg-none checked:text-blue-600 checked:border-blue-600 focus:checked:border-blue-600 before:inline-block before:!size-5 before:bg-white checked:before:bg-white checked:before:m-0 before:translate-x-0 checked:before:translate-x-full before:rounded-full before:shadow before:transform before:ring-0 before:transition before:ease-in-out before:duration-200 text-start';
?>
<form name="settingsForm" spellcheck="false" autocomplete="off" class="w-full flex flex-col">
  <?php foreach ($rankifyGrouped as $rankifyGroupLabel => $rankifyGroupEntities): ?>
  <fieldset id="subsection<?php echo esc_attr(preg_replace('/[^A-Za-z]/', '', $rankifyGroupLabel)); ?>" class="relative p-10 space-y-8 before:absolute before:inset-x-10 before:top-0 before:h-px before:bg-gray-200 first:before:hidden">
    <div>
      <h5 class="text-base font-semibold text-gray-800">
        <?php echo esc_html($rankifyGroupLabel); ?>
      </h5>
      <p class="text-sm text-gray-500">
        <?php esc_html_e('Set the title, description and indexing rules for each view. Anything left blank falls back to the site-wide template on the General tab.', 'crownify'); ?>
      </p>
    </div>
    <div class="!mt-5 space-y-3">
      <?php foreach ($rankifyGroupEntities as $rankifyKey => $rankifyEntity):

        $rankifyIsForced = !empty($rankifyEntity['forcedNoindex']);
        $rankifyNoindex = 'on' === Utils::getSetting("titles[{$rankifyKey}][noindex]");
        ?>
      <details class="group/entity rounded-xl border border-gray-200 bg-white" id="settingTitles<?php echo esc_attr(ucfirst($rankifyKey)); ?>">
        <summary class="flex cursor-pointer list-none items-center gap-x-3 px-3 py-2.5 [&::-webkit-details-marker]:hidden">
          <svg class="size-4 shrink-0 text-gray-400 transition-transform group-open/entity:rotate-90" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="m9 18 6-6-6-6" />
          </svg>
          <div class="grow">
            <h3 class="text-sm font-semibold text-gray-800">
              <?php echo esc_html($rankifyEntity['label']); ?>
            </h3>
            <p class="mt-0.5 text-xs text-gray-500">
              <?php echo esc_html($rankifyEntity['description']); ?>
            </p>
          </div>
          <?php if ($rankifyIsForced || $rankifyNoindex): ?>
          <span class="shrink-0 rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">
            <?php esc_html_e('noindex', 'crownify'); ?>
          </span>
          <?php endif; ?>
        </summary>
        <div class="space-y-6 border-t border-gray-200 p-4">
          <?php if (!empty($rankifyEntity['mediaToggle'])): ?>
          <div class="relative rounded-xl border border-gray-200 bg-white px-3 py-2">
            <label for="mediaPages" class="flex cursor-pointer gap-x-3">
              <div class="grow">
                <h3 class="text-sm font-semibold text-gray-800">
                  <?php esc_html_e('Enable media pages', 'crownify'); ?>
                </h3>
                <p class="mt-0.5 text-xs text-gray-500">
                  <?php esc_html_e('Off is recommended. Attachment URLs then redirect straight to the file, so existing links keep working while the empty page stops being indexable.', 'crownify'); ?>
                </p>
              </div>
              <div class="flex items-center justify-between">
                <div class="relative inline-block">
                  <input type="checkbox" id="mediaPages" name="mediaPages" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php checked(Utils::getSetting('mediaPages'), 'on'); ?>>
                </div>
              </div>
            </label>
          </div>
          <?php else: ?>
          <?php if (!empty($rankifyEntity['disableable'])): ?>
          <div class="relative rounded-xl border border-gray-200 bg-white px-3 py-2">
            <label for="titles_<?php echo esc_attr($rankifyKey); ?>_disabled" class="flex cursor-pointer gap-x-3">
              <div class="grow">
                <h3 class="text-sm font-semibold text-gray-800">
                  <?php esc_html_e('Disable these pages entirely', 'crownify'); ?>
                </h3>
                <p class="mt-0.5 text-xs text-gray-500">
                  <?php esc_html_e('The URLs return 404 and are removed from your sitemap. Stronger than noindex. A noindexed page still has to be crawled to discover that it is noindexed.', 'crownify'); ?>
                </p>
              </div>
              <div class="flex items-center justify-between">
                <div class="relative inline-block">
                  <input type="checkbox" id="titles_<?php echo esc_attr($rankifyKey); ?>_disabled" name="titles[<?php echo esc_attr($rankifyKey); ?>][disabled]" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php checked(Utils::getSetting("titles[{$rankifyKey}][disabled]"), 'on'); ?>>
                </div>
              </div>
            </label>
          </div>
          <?php endif; ?>
          <div class="space-y-6" <?php if (!empty($rankifyEntity['disableable'])): ?>data-dp-dependant-markup='<?php echo esc_attr(wp_json_encode(['field' => "titles[{$rankifyKey}][disabled]", 'value' => 'off', 'mode' => 'visibility'])); ?>'<?php endif; ?>>
          <div>
            <label class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('Title Template', 'crownify'); ?>
            </label>
            <div data-dp-template-editor='<?php echo esc_attr(
              wp_json_encode([
                'preview' => 'title',
                'placeholder' => __('Uses the site-wide template', 'crownify'),
                'label' => $rankifyEntity['label'] . ' ' . __('title template', 'crownify'),
              ]),
            ); ?>'>
              <input name="titles[<?php echo esc_attr($rankifyKey); ?>][title]" type="hidden" value="<?php echo esc_attr(Utils::getSetting("titles[{$rankifyKey}][title]")); ?>">
            </div>
          </div>
          <div>
            <label class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('Description Template', 'crownify'); ?>
            </label>
            <div data-dp-template-editor='<?php echo esc_attr(
              wp_json_encode([
                'preview' => 'description',
                'placeholder' => __('Uses the site-wide template', 'crownify'),
                'label' => $rankifyEntity['label'] . ' ' . __('description template', 'crownify'),
              ]),
            ); ?>'>
              <input name="titles[<?php echo esc_attr($rankifyKey); ?>][description]" type="hidden" value="<?php echo esc_attr(Utils::getSetting("titles[{$rankifyKey}][description]")); ?>">
            </div>
          </div>
          <?php if ($rankifyIsForced): ?>
          <div class="flex items-start gap-2 rounded-lg bg-gray-50 p-3">
            <svg class="mt-0.5 size-4 shrink-0 text-gray-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect width="18" height="11" x="3" y="11" rx="2" ry="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" />
            </svg>
            <p class="text-xs text-gray-600">
              <?php echo esc_html($rankifyEntity['forcedNoindex']); ?>
            </p>
          </div>
          <?php else: ?>
          <div class="grid gap-3 sm:grid-cols-2">
            <?php
            $rankifyDirectives = [
              'noindex' => [__('Noindex', 'crownify'), __('Keep these pages out of search results.', 'crownify')],
              'nofollow' => [__('Nofollow', 'crownify'), __('Tell crawlers not to follow links on these pages.', 'crownify')],
              'noarchive' => [__('No Archive', 'crownify'), __('Prevent search engines showing a cached copy.', 'crownify')],
              'noimageindex' => [__('No Image Index', 'crownify'), __('Keep images on these pages out of image search.', 'crownify')],
            ];
            foreach ($rankifyDirectives as $rankifyDirective => $rankifyDirectiveMeta):

              [$rankifyDirectiveLabel, $rankifyDirectiveHint] = $rankifyDirectiveMeta;
              $rankifyFieldName = "titles[{$rankifyKey}][{$rankifyDirective}]";
              $rankifyFieldId = "titles_{$rankifyKey}_{$rankifyDirective}";
              ?>
            <div class="relative rounded-xl border border-gray-200 bg-white px-3 py-2">
              <label for="<?php echo esc_attr($rankifyFieldId); ?>" class="flex cursor-pointer gap-x-3">
                <div class="grow">
                  <h3 class="flex items-center text-sm font-semibold text-gray-800">
                    <?php echo esc_html($rankifyDirectiveLabel); ?>
                    <button type="button" class="group/tooltip relative ms-1 flex cursor-help" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                      <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                      <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                        <?php echo esc_html($rankifyDirectiveHint); ?>
                      </span>
                    </button>
                  </h3>
                </div>
                <div class="flex items-center justify-between">
                  <div class="relative inline-block">
                    <input type="checkbox" id="<?php echo esc_attr($rankifyFieldId); ?>" name="<?php echo esc_attr($rankifyFieldName); ?>" class="<?php echo esc_attr($rankifyToggleClass); ?>" <?php checked(Utils::getSetting($rankifyFieldName), 'on'); ?>>
                  </div>
                </div>
              </label>
            </div>
            <?php
            endforeach;
            ?>
          </div>
          <?php endif; ?>
          <?php if (!empty($rankifyEntity['articleType'])): ?>
          <div>
            <label class="mb-1.5 inline-flex items-center text-sm font-medium text-gray-800">
              <?php esc_html_e('Schema Article Type', 'crownify'); ?>
              <button type="button" class="group/tooltip relative ms-1 flex cursor-help" tabindex="-1" data-dp-tooltip='{"trigger": "hover", "placement": "top"}'>
                <svg class="inline-block size-3 text-gray-400" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                  <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"></path>
                  <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533L8.93 6.588zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0z"></path>
                </svg>
                <span class="dp-tooltip-content group-data-[shown=true]/tooltip:opacity-100 group-data-[shown=true]/tooltip:visible opacity-0 transition-opacity inline-block absolute w-max invisible max-w-xs sm:max-w-lg z-[99999999999999] text-center py-1 px-2 bg-gray-900 text-xs font-medium text-white rounded shadow-sm" role="tooltip">
                  <?php esc_html_e('Which schema.org type these pages are described as. Pages are not marked up as articles at all, since a landing page is not one.', 'crownify'); ?>
                </span>
              </button>
            </label>
            <?php
            $rankifyArticleTypes = ['BlogPosting' => __('Blog Posting', 'crownify'), 'Article' => __('Article', 'crownify'), 'NewsArticle' => __('News Article', 'crownify'), 'TechArticle' => __('Technical Article', 'crownify'), 'Report' => __('Report', 'crownify'), 'ScholarlyArticle' => __('Scholarly Article', 'crownify')];
            $rankifyCurrentType = Utils::getSetting("titles[{$rankifyKey}][articleType]");
            ?>
            <select name="titles[<?php echo esc_attr($rankifyKey); ?>][articleType]" data-dp-select='{
              "placeholder": "Select Type"
              }'>
              <?php foreach ($rankifyArticleTypes as $rankifyTypeValue => $rankifyTypeLabel): ?>
              <option value="<?php echo esc_attr($rankifyTypeValue); ?>" <?php selected($rankifyCurrentType ?: 'BlogPosting', $rankifyTypeValue); ?>><?php echo esc_html($rankifyTypeLabel); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </details>
      <?php
      endforeach; ?>
    </div>
  </fieldset>
  <?php endforeach; ?>
</form>
