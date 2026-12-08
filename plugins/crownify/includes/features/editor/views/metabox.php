<?php
/**
 * Metabox body.
 *
 * Rendered outside #daftplugAdmin, so the prefixed Tailwind bundle does not
 * reach it and every style here is inline — the same constraint the dashboard
 * widget works under. Variables in scope from MetaBox::render():
 * $post, $values, $inheritedTitle, $inheritedDescription.
 */

if (!defined('ABSPATH')) {
  exit();
}

$rankifyInput = 'width:100%;padding:6px 10px;border:1px solid #dcdcde;border-radius:6px;font-size:13px;line-height:1.5;box-sizing:border-box;';
$rankifyLabel = 'display:block;font-weight:600;font-size:13px;margin-bottom:4px;color:#1d2327;';
$rankifyHint = 'margin:4px 0 0;font-size:12px;color:#646970;';
$rankifySection = 'padding:16px 0;border-top:1px solid #f0f0f1;';

// Pro-only surfaces. Checked with class_exists() rather than a licence call:
// these classes live in __premium_only folders that Freemius removes entirely,
// so in the free build there is nothing to gate.
$rankifyHasRetrieval = class_exists('\DaftPlug\Rankify\Features\Answers\RetrievalScore');
$rankifyHasSchemaLibrary = class_exists('\DaftPlug\Rankify\Features\Schema\Types');
$rankifyHasLinkSuggestions = class_exists('\DaftPlug\Rankify\Features\Links\Suggestions') && 'on' === \DaftPlug\Rankify\Helpers\Utils::getSetting('internalLinkSuggestions');
?>
<div class="rankify-metabox" data-rankify-metabox data-rankify-post-id="<?php echo esc_attr($post->ID); ?>" data-rankify-has-retrieval="<?php echo $rankifyHasRetrieval ? '1' : '0'; ?>" data-rankify-has-link-suggestions="<?php echo $rankifyHasLinkSuggestions ? '1' : '0'; ?>" style="margin:-6px -12px -12px;">
  <style>
    .rankify-metabox .rankify-tabs { display:flex; gap:4px; padding:12px 12px 0; border-bottom:1px solid #dcdcde; }
    .rankify-metabox .rankify-tab { appearance:none; background:none; border:0; border-bottom:2px solid transparent; padding:8px 12px; font-size:13px; font-weight:500; color:#646970; cursor:pointer; }
    .rankify-metabox .rankify-tab[aria-selected="true"] { color:#2271b1; border-bottom-color:#2271b1; }
    .rankify-metabox .rankify-panel { padding:4px 12px 16px; }
    .rankify-metabox .rankify-panel[hidden] { display:none; }
    .rankify-metabox .rankify-serp { border:1px solid #dcdcde; border-radius:8px; padding:12px; background:#fff; }
    .rankify-metabox .rankify-serp-url { font-size:12px; color:#4d5156; margin-bottom:2px; word-break:break-all; }
    .rankify-metabox .rankify-serp-title { font-size:18px; line-height:1.3; color:#1a0dab; margin-bottom:2px; }
    .rankify-metabox .rankify-serp-desc { font-size:13px; line-height:1.45; color:#4d5156; }
    .rankify-metabox .rankify-meter { display:flex; justify-content:space-between; align-items:center; margin-top:6px; font-size:12px; }
    .rankify-metabox .rankify-bar { height:4px; border-radius:999px; background:#e5e7eb; overflow:hidden; margin-top:4px; }
    .rankify-metabox .rankify-bar span { display:block; height:100%; border-radius:999px; background:#10b981; transition:width .15s, background .15s; }
    .rankify-metabox .rankify-toggles { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:10px; }
    .rankify-metabox .rankify-toggle { display:flex; align-items:flex-start; gap:8px; border:1px solid #dcdcde; border-radius:6px; padding:8px 10px; }
    .rankify-metabox .rankify-toggle input { margin:2px 0 0; }
    .rankify-metabox .rankify-toggle strong { display:block; font-size:13px; }
    .rankify-metabox .rankify-toggle span { display:block; font-size:12px; color:#646970; }
    .rankify-metabox .rankify-checks { list-style:none; margin:0; padding:0; }
    .rankify-metabox .rankify-check { display:flex; gap:8px; align-items:flex-start; padding:8px 0; border-bottom:1px solid #f0f0f1; }
    .rankify-metabox .rankify-check:last-child { border-bottom:0; }
    .rankify-metabox .rankify-check i { flex:0 0 auto; width:8px; height:8px; border-radius:999px; margin-top:5px; }
    .rankify-metabox .rankify-check[data-severity="good"] i { background:#10b981; }
    .rankify-metabox .rankify-check[data-severity="warn"] i { background:#f59e0b; }
    .rankify-metabox .rankify-check[data-severity="bad"] i { background:#ef4444; }
    .rankify-metabox .rankify-check[data-severity="info"] i { background:#3b82f6; }
    .rankify-metabox .rankify-check strong a { text-decoration:none; }
    .rankify-metabox .rankify-check strong { display:block; font-size:13px; font-weight:600; color:#1d2327; }
    .rankify-metabox .rankify-check span { display:block; font-size:12px; color:#646970; }
    .rankify-metabox .rankify-group-title { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:#646970; margin:16px 0 0; }
    .rankify-metabox .rankify-head { display:flex; align-items:center; gap:14px; padding:14px 16px; background:linear-gradient(180deg,#f6f9ff,#fff); border-bottom:1px solid #dcdcde; }
    .rankify-metabox .rankify-head-score { flex:0 0 auto; display:flex; align-items:center; justify-content:center; width:52px; height:52px; border-radius:50%; background:#f0f0f1; color:#646970; font-size:17px; font-weight:700; transition:background .2s, color .2s; }
    .rankify-metabox .rankify-head-score[data-state="good"] { background:#e7f8f0; color:#0a7047; }
    .rankify-metabox .rankify-head-score[data-state="warn"] { background:#fdf3e3; color:#8a5a00; }
    .rankify-metabox .rankify-head-score[data-state="bad"] { background:#fdeded; color:#a02020; }
    .rankify-metabox .rankify-head-body { min-width:0; }
    .rankify-metabox .rankify-head-body strong { display:block; font-size:14px; color:#1d2327; }
    .rankify-metabox .rankify-head-body > span { display:block; font-size:12px; color:#646970; }
    .rankify-metabox .rankify-chips { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
    .rankify-metabox .rankify-chip { display:inline-flex; align-items:center; gap:5px; padding:2px 9px 2px 7px; border-radius:999px; border:1px solid #dcdcde; background:#fff; font-size:11px; font-weight:500; color:#646970; }
    .rankify-metabox .rankify-chip::before { content:""; width:7px; height:7px; border-radius:50%; background:#c3c4c7; }
    .rankify-metabox .rankify-chip[data-state="good"] { border-color:#a7e3c8; color:#0a7047; }
    .rankify-metabox .rankify-chip[data-state="good"]::before { background:#10b981; }
    .rankify-metabox .rankify-chip[data-state="warn"] { border-color:#f3d9a8; color:#8a5a00; }
    .rankify-metabox .rankify-chip[data-state="warn"]::before { background:#f59e0b; }
    .rankify-metabox .rankify-chip[data-state="bad"] { border-color:#f3b8b8; color:#a02020; }
    .rankify-metabox .rankify-chip[data-state="bad"]::before { background:#ef4444; }
    .rankify-metabox .rankify-metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; }
    .rankify-metabox .rankify-metric { border:1px solid #dcdcde; border-radius:8px; padding:8px 10px; }
    .rankify-metabox .rankify-metric strong { display:block; font-size:16px; color:#1d2327; }
    .rankify-metabox .rankify-metric span { display:block; font-size:11px; color:#646970; }
    .rankify-metabox .rankify-queries { list-style:none; margin:8px 0 0; padding:0; }
    .rankify-metabox .rankify-queries li { display:flex; justify-content:space-between; gap:12px; padding:6px 0; border-bottom:1px solid #f0f0f1; font-size:12px; }
    @media (max-width: 600px) { .rankify-metabox .rankify-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); } }
  </style>

  <!-- An always-visible summary strip. Everything below this lives behind a
       tab, which meant the box could be scrolled past without ever showing
       whether the page was in good shape. The state that matters most is the one
       you should not have to click for. -->
  <div class="rankify-head">
    <div class="rankify-head-score" data-rankify-head-score>
      <span data-rankify-score>—</span>
    </div>
    <div class="rankify-head-body">
      <strong data-rankify-score-label><?php esc_html_e('Checking this page…', 'crownify'); ?></strong>
      <span data-rankify-score-hint><?php esc_html_e('Checks run as you write, in your browser. Nothing is sent anywhere.', 'crownify'); ?></span>
      <div class="rankify-chips">
        <span class="rankify-chip" data-rankify-chip="title"><?php esc_html_e('Title', 'crownify'); ?></span>
        <span class="rankify-chip" data-rankify-chip="description"><?php esc_html_e('Description', 'crownify'); ?></span>
        <span class="rankify-chip" data-rankify-chip="keyword"><?php esc_html_e('Focus keyword', 'crownify'); ?></span>
        <span class="rankify-chip" data-rankify-chip="index"><?php esc_html_e('Indexable', 'crownify'); ?></span>
      </div>
    </div>
  </div>

  <div class="rankify-tabs" role="tablist">
    <button type="button" class="rankify-tab" role="tab" aria-selected="true" data-rankify-tab="general"><?php esc_html_e('General', 'crownify'); ?></button>
    <button type="button" class="rankify-tab" role="tab" aria-selected="false" data-rankify-tab="social"><?php esc_html_e('Social', 'crownify'); ?></button>
    <button type="button" class="rankify-tab" role="tab" aria-selected="false" data-rankify-tab="schema"><?php esc_html_e('Schema', 'crownify'); ?></button>
    <button type="button" class="rankify-tab" role="tab" aria-selected="false" data-rankify-tab="advanced"><?php esc_html_e('Advanced', 'crownify'); ?></button>
    <button type="button" class="rankify-tab" role="tab" aria-selected="false" data-rankify-tab="search"><?php esc_html_e('Search', 'crownify'); ?></button>
    <button type="button" class="rankify-tab" role="tab" aria-selected="false" data-rankify-tab="analysis">
      <?php esc_html_e('Analysis', 'crownify'); ?>
      <span data-rankify-score-badge style="display:none;margin-left:6px;padding:1px 6px;border-radius:999px;font-size:11px;font-weight:600;"></span>
    </button>
  </div>

  <div class="rankify-panel" data-rankify-panel="general">
    <div style="<?php echo esc_attr($rankifySection); ?>border-top:0;">
      <div class="rankify-serp">
        <div class="rankify-serp-url"><?php echo esc_html(preg_replace('#^https?://#', '', get_permalink($post) ?: home_url('/'))); ?></div>
        <div class="rankify-serp-title" data-rankify-preview="title"></div>
        <div class="rankify-serp-desc" data-rankify-preview="description"></div>
      </div>
    </div>

    <?php if ('' !== $legacySource): ?>
    <div style="margin:0 0 12px;padding:8px 10px;border-radius:6px;background:#edf6ff;color:#1c4f82;font-size:12px;line-height:1.5;">
      <?php
      /* translators: %s: name of the SEO plugin the values came from, e.g. Yoast SEO. */
      $rankifyLegacyNotice = __('These fields are empty because this page is still using what you wrote in %s, shown greyed out below. Nothing was copied and nothing was changed. Type into a field to take it over from here on.', 'crownify');
      printf(esc_html($rankifyLegacyNotice), esc_html($legacySource));
      ?>
    </div>
    <?php endif; ?>

    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyTitle"><?php esc_html_e('SEO Title', 'crownify'); ?></label>
      <input type="text" id="rankifyTitle" name="rankify[title]" style="<?php echo esc_attr($rankifyInput); ?>" value="<?php echo esc_attr($values['title']); ?>" placeholder="<?php echo esc_attr($inheritedTitle); ?>" data-rankify-field="title" autocomplete="off">
      <div class="rankify-meter"><span data-rankify-meter="title"></span></div>
      <div class="rankify-bar"><span data-rankify-bar="title"></span></div>
      <p style="<?php echo esc_attr($rankifyHint); ?>"><?php esc_html_e('Leave blank to use the template for this post type. %%variables%% work here too.', 'crownify'); ?></p>
    </div>

    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyDescription"><?php esc_html_e('Meta Description', 'crownify'); ?></label>
      <textarea id="rankifyDescription" name="rankify[description]" rows="3" style="<?php echo esc_attr($rankifyInput); ?>resize:vertical;" placeholder="<?php echo esc_attr($inheritedDescription); ?>" data-rankify-field="description"><?php echo esc_textarea($values['description']); ?></textarea>
      <div class="rankify-meter"><span data-rankify-meter="description"></span></div>
      <div class="rankify-bar"><span data-rankify-bar="description"></span></div>
      <p style="<?php echo esc_attr($rankifyHint); ?>">
        <?php esc_html_e('Write it so it still makes sense quoted on its own. That is how an AI assistant will use it.', 'crownify'); ?>
      </p>
    </div>

    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyFocusKeywords"><?php esc_html_e('Focus Keywords', 'crownify'); ?></label>
      <input type="text" id="rankifyFocusKeywords" name="rankify[focus_keywords]" style="<?php echo esc_attr($rankifyInput); ?>" value="<?php echo esc_attr($values['focus_keywords']); ?>" placeholder="<?php echo esc_attr(\DaftPlug\Rankify\Features\Meta\LegacyMeta::forPost($post->ID, 'focus_keywords')); ?>" autocomplete="off">
      <p style="<?php echo esc_attr($rankifyHint); ?>"><?php esc_html_e('Comma-separated. As many as you like, there is no limit.', 'crownify'); ?></p>
    </div>
    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label class="rankify-toggle" for="rankify_cornerstone" style="border:1px solid #dcdcde;border-radius:6px;padding:10px 12px;display:flex;align-items:flex-start;gap:8px;">
        <input type="checkbox" id="rankify_cornerstone" name="rankify[cornerstone]" value="on" style="margin:2px 0 0;" <?php checked($values['cornerstone'], 'on'); ?>>
        <span>
          <strong style="display:block;font-size:13px;"><?php esc_html_e('Cornerstone content', 'crownify'); ?></strong>
          <span style="display:block;font-size:12px;color:#646970;">
            <?php esc_html_e('Mark the handful of pages you most want to rank. Crownify steers internal link suggestions towards them, and treats one with no inbound links as urgent rather than routine.', 'crownify'); ?>
          </span>
        </span>
      </label>
    </div>
  </div>

  <div class="rankify-panel" data-rankify-panel="social" hidden>
    <div style="<?php echo esc_attr($rankifySection); ?>border-top:0;">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyOgTitle"><?php esc_html_e('Social Title', 'crownify'); ?></label>
      <input type="text" id="rankifyOgTitle" name="rankify[og_title]" style="<?php echo esc_attr($rankifyInput); ?>" value="<?php echo esc_attr($values['og_title']); ?>" placeholder="<?php esc_attr_e('Uses the SEO title', 'crownify'); ?>" autocomplete="off">
    </div>
    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyOgDescription"><?php esc_html_e('Social Description', 'crownify'); ?></label>
      <textarea id="rankifyOgDescription" name="rankify[og_description]" rows="3" style="<?php echo esc_attr($rankifyInput); ?>resize:vertical;" placeholder="<?php esc_attr_e('Uses the meta description', 'crownify'); ?>"><?php echo esc_textarea($values['og_description']); ?></textarea>
    </div>
    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyImage"><?php esc_html_e('Social Image', 'crownify'); ?></label>
      <div style="display:flex;gap:8px;align-items:flex-start;">
        <input type="text" id="rankifyImage" name="rankify[image]" style="<?php echo esc_attr($rankifyInput); ?>" value="<?php echo esc_attr($values['image']); ?>" placeholder="<?php esc_attr_e('Uses the featured image', 'crownify'); ?>" data-rankify-image-input autocomplete="off">
        <button type="button" class="button" data-rankify-image-select><?php esc_html_e('Select', 'crownify'); ?></button>
      </div>
      <p style="<?php echo esc_attr($rankifyHint); ?>"><?php esc_html_e('At least 1200x630 pixels. Falls back to the featured image, then the site-wide default.', 'crownify'); ?></p>
    </div>
  </div>

  <div class="rankify-panel" data-rankify-panel="search" hidden>
    <div style="<?php echo esc_attr($rankifySection); ?>border-top:0;">
      <p style="<?php echo esc_attr($rankifyHint); ?>margin-top:0;">
        <?php esc_html_e('Clicks, impressions, CTR and average position for this URL, from Google Search Console.', 'crownify'); ?>
      </p>
      <?php if ('disconnected' === $rankifySearchConsole['state']): ?>
      <p style="margin:12px 0 0;padding:10px 12px;border-radius:6px;background:#f6f7f7;color:#1d2327;font-size:13px;">
        <?php esc_html_e('Search Console is not connected. Connect it in Crownify settings to see this page’s search performance.', 'crownify'); ?>
      </p>
      <?php elseif ('no-property' === $rankifySearchConsole['state']): ?>
      <p style="margin:12px 0 0;padding:10px 12px;border-radius:6px;background:#f6f7f7;color:#1d2327;font-size:13px;">
        <?php esc_html_e('Choose a Search Console property in Crownify settings. This page’s numbers show up after that.', 'crownify'); ?>
      </p>
      <?php elseif ('unpublished' === $rankifySearchConsole['state']): ?>
      <p style="margin:12px 0 0;padding:10px 12px;border-radius:6px;background:#f6f7f7;color:#1d2327;font-size:13px;">
        <?php esc_html_e('Publish this page to see its Search Console numbers. Drafts are not in the index.', 'crownify'); ?>
      </p>
      <?php elseif ('error' === $rankifySearchConsole['state']): ?>
      <p style="margin:12px 0 0;padding:10px 12px;border-radius:6px;background:#fcf0f1;color:#8a2424;font-size:13px;">
        <?php echo esc_html($rankifySearchConsole['error'] ?? ''); ?>
      </p>
      <?php else: ?>
      <?php $rankifyGscSummary = $rankifySearchConsole['summary'] ?? ['clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0]; ?>
      <div class="rankify-metrics" style="margin-top:12px;">
        <div class="rankify-metric"><strong><?php echo esc_html(number_format_i18n((int) $rankifyGscSummary['clicks'])); ?></strong><span><?php esc_html_e('Clicks', 'crownify'); ?></span></div>
        <div class="rankify-metric"><strong><?php echo esc_html(number_format_i18n((int) $rankifyGscSummary['impressions'])); ?></strong><span><?php esc_html_e('Impressions', 'crownify'); ?></span></div>
        <div class="rankify-metric"><strong><?php echo esc_html(number_format_i18n((float) $rankifyGscSummary['ctr'] * 100, 1)); ?>%</strong><span><?php esc_html_e('CTR', 'crownify'); ?></span></div>
        <div class="rankify-metric"><strong><?php echo esc_html(number_format_i18n((float) $rankifyGscSummary['position'], 1)); ?></strong><span><?php esc_html_e('Position', 'crownify'); ?></span></div>
      </div>
      <?php if ('empty' === $rankifySearchConsole['state'] || empty($rankifySearchConsole['queries'])): ?>
      <p style="margin:12px 0 0;padding:10px 12px;border-radius:6px;background:#f6f7f7;color:#1d2327;font-size:13px;">
        <?php esc_html_e('No Search Console rows for this URL in the last 28 days. New pages often take a while to appear.', 'crownify'); ?>
      </p>
      <?php else: ?>
      <ul class="rankify-queries">
        <?php foreach ($rankifySearchConsole['queries'] as $rankifyGscQuery): ?>
        <li>
          <span><?php echo esc_html($rankifyGscQuery['label']); ?></span>
          <span><?php echo esc_html(number_format_i18n((int) $rankifyGscQuery['clicks'])); ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="rankify-panel" data-rankify-panel="analysis" hidden>
    <!-- The score itself lives in the header now, always visible. Repeating
         it here would just push the actual checks below the fold. -->
    <div style="<?php echo esc_attr($rankifySection); ?>border-top:0;">
      <p class="rankify-group-title" style="margin-top:0;"><?php esc_html_e('Search Optimization', 'crownify'); ?></p>
      <ul class="rankify-checks" data-rankify-checks="seo"></ul>
      <p class="rankify-group-title"><?php esc_html_e('Readability', 'crownify'); ?></p>
      <ul class="rankify-checks" data-rankify-checks="readability"></ul>
      <?php if ($rankifyHasRetrieval): ?>
      <p class="rankify-group-title">
        <?php esc_html_e('Answer Engine Readiness', 'crownify'); ?>
        <span data-rankify-retrieval-score style="margin-left:6px;font-weight:700;"></span>
      </p>
      <ul class="rankify-checks" data-rankify-checks="retrieval"></ul>
      <p style="<?php echo esc_attr($rankifyHint); ?>">
        <?php esc_html_e('How cleanly this page splits into passages an assistant can quote. Recalculated when you save.', 'crownify'); ?>
      </p>
      <?php endif; ?>
      <?php if ($rankifyHasLinkSuggestions): ?>
      <p class="rankify-group-title"><?php esc_html_e('Link Suggestions', 'crownify'); ?></p>
      <ul class="rankify-checks" data-rankify-link-suggestions></ul>
      <p style="<?php echo esc_attr($rankifyHint); ?>">
        <?php esc_html_e('Related pages you do not link to yet, and why each one came up.', 'crownify'); ?>
      </p>
      <?php endif; ?>
    </div>
  </div>

  <div class="rankify-panel" data-rankify-panel="schema" hidden>
    <div style="<?php echo esc_attr($rankifySection); ?>border-top:0;">
      <label for="rankify_page_type" style="<?php echo esc_attr($rankifyLabel); ?>"><?php esc_html_e('Page Type', 'crownify'); ?></label>
      <select id="rankify_page_type" name="rankify[page_type]" style="<?php echo esc_attr($rankifyInput); ?>">
        <?php foreach (\DaftPlug\Rankify\Features\Meta\SchemaTypes::pageTypes() as $rankifyValue => $rankifyOptionLabel): ?>
        <option value="<?php echo esc_attr($rankifyValue); ?>" <?php selected($values['page_type'], $rankifyValue); ?>><?php echo esc_html($rankifyOptionLabel); ?></option>
        <?php endforeach; ?>
      </select>
      <p style="<?php echo esc_attr($rankifyHint); ?>">
        <?php esc_html_e('What this page is. Automatic picks from the post type, which is right almost everywhere. Override it for your about and contact pages.', 'crownify'); ?>
      </p>
    </div>
    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label for="rankify_article_type" style="<?php echo esc_attr($rankifyLabel); ?>"><?php esc_html_e('Article Type', 'crownify'); ?></label>
      <select id="rankify_article_type" name="rankify[article_type]" style="<?php echo esc_attr($rankifyInput); ?>">
        <?php foreach (\DaftPlug\Rankify\Features\Meta\SchemaTypes::articleTypes() as $rankifyValue => $rankifyOptionLabel): ?>
        <option value="<?php echo esc_attr($rankifyValue); ?>" <?php selected($values['article_type'], $rankifyValue); ?>><?php echo esc_html($rankifyOptionLabel); ?></option>
        <?php endforeach; ?>
      </select>
      <p style="<?php echo esc_attr($rankifyHint); ?>">
        <?php esc_html_e('Choose None for a landing page or gallery, to stop Crownify emitting article markup for something that is not an article is a common cause of structured data warnings.', 'crownify'); ?>
      </p>
    </div>
    <?php if ($rankifyHasSchemaLibrary): ?>
    <?php do_action('rankify_metabox_schema_panel', $post); ?>
    <?php else: ?>
    <div style="<?php echo esc_attr($rankifySection); ?>">
      <strong style="display:block;font-size:13px;color:#1d2327;"><?php esc_html_e('Rich results', 'crownify'); ?></strong>
      <p style="<?php echo esc_attr($rankifyHint); ?>">
        <?php esc_html_e('Crownify Pro adds Product, Recipe, Event, How-to, Course, Job posting, Software, Book, Movie, Service and Video markup, with the exact fields Google requires for each.', 'crownify'); ?>
      </p>
    </div>
    <?php endif; ?>
  </div>

  <div class="rankify-panel" data-rankify-panel="advanced" hidden>
    <div style="<?php echo esc_attr($rankifySection); ?>border-top:0;">
      <label style="<?php echo esc_attr($rankifyLabel); ?>"><?php esc_html_e('Search Engine Directives', 'crownify'); ?></label>
      <div class="rankify-toggles">
        <?php
        $rankifyDirectives = [
          'noindex' => [__('Noindex', 'crownify'), __('Keep this page out of search results.', 'crownify')],
          'nofollow' => [__('Nofollow', 'crownify'), __('Do not follow links on this page.', 'crownify')],
          'noarchive' => [__('No Archive', 'crownify'), __('No cached copy in results.', 'crownify')],
          'noimageindex' => [__('No Image Index', 'crownify'), __('Keep images out of image search.', 'crownify')],
        ];
        foreach ($rankifyDirectives as $rankifyField => $rankifyMeta):
          [$rankifyDirectiveLabel, $rankifyDirectiveHint] = $rankifyMeta; ?>
        <label class="rankify-toggle" for="rankify_<?php echo esc_attr($rankifyField); ?>">
          <input type="checkbox" id="rankify_<?php echo esc_attr($rankifyField); ?>" name="rankify[<?php echo esc_attr($rankifyField); ?>]" value="on" <?php checked($values[$rankifyField], 'on'); ?>>
          <span>
            <strong><?php echo esc_html($rankifyDirectiveLabel); ?></strong>
            <span><?php echo esc_html($rankifyDirectiveHint); ?></span>
          </span>
        </label>
        <?php
        endforeach;
        ?>
      </div>
    </div>
    <div style="<?php echo esc_attr($rankifySection); ?>">
      <label style="<?php echo esc_attr($rankifyLabel); ?>" for="rankifyCanonical"><?php esc_html_e('Canonical URL', 'crownify'); ?></label>
      <input type="url" id="rankifyCanonical" name="rankify[canonical]" style="<?php echo esc_attr($rankifyInput); ?>" value="<?php echo esc_attr($values['canonical']); ?>" placeholder="<?php echo esc_attr(get_permalink($post) ?: ''); ?>" autocomplete="off">
      <p style="<?php echo esc_attr($rankifyHint); ?>"><?php esc_html_e('Only set this when this page deliberately points at another URL as the original.', 'crownify'); ?></p>
    </div>
  </div>
</div>
