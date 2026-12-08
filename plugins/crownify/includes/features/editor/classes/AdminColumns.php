<?php

namespace DaftPlug\Rankify\Features\Editor;

use DaftPlug\Rankify\Helpers\Utils;
use DaftPlug\Rankify\Features\Meta\Context;
use DaftPlug\Rankify\Features\Meta\LegacyMeta;
use DaftPlug\Rankify\Features\Meta\Resolver;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * At-a-glance SEO status on the post list screens.
 *
 * The point of this column is triage: which of these fifty posts needs opening.
 * So it reports the *resolved* title and description — what will actually be
 * served after templates and variables — rather than whether an override field
 * happens to be filled in. A post with no override but a good template is fine,
 * and a column that flagged it would train people to ignore the column.
 *
 * Deliberately not sortable. The status is computed, not stored, so a sort
 * would have to resolve every post on the site to order twenty rows.
 */
class AdminColumns
{
  /**
   * Bounds are the ones the editor's own SERP meter uses, so the two surfaces
   * never disagree about the same post.
   */
  const TITLE_MIN = 30;
  const TITLE_MAX = 60;
  const DESCRIPTION_MIN = 120;
  const DESCRIPTION_MAX = 160;

  public function __construct()
  {
    foreach (self::postTypes() as $postType) {
      add_filter("manage_{$postType}_posts_columns", [$this, 'addColumns']);
      add_action("manage_{$postType}_posts_custom_column", [$this, 'renderColumn'], 10, 2);
    }

    add_action('admin_head', [$this, 'columnStyles']);
  }

  /**
   * Post types that get the columns: the ones Crownify actually outputs meta
   * for. `show_ui` matters as well as `public` — a type with no list screen
   * cannot show a column on one.
   */
  public static function postTypes()
  {
    $types = get_post_types(['public' => true, 'show_ui' => true], 'names');
    unset($types['attachment']);

    return array_values(apply_filters('rankify_admin_column_post_types', $types));
  }

  public function addColumns($columns)
  {
    if (!current_user_can('edit_posts')) {
      return $columns;
    }

    // Inserted before the date column rather than appended, so they do not end
    // up after whatever another plugin added last.
    $before = 'date';
    $updated = [];

    foreach ($columns as $key => $label) {
      if ($key === $before) {
        $updated['rankify_seo'] = __('SEO', 'crownify');

        if (self::linksAvailable()) {
          $updated['rankify_links'] = __('Links', 'crownify');
        }
      }

      $updated[$key] = $label;
    }

    if (!isset($updated['rankify_seo'])) {
      $updated['rankify_seo'] = __('SEO', 'crownify');

      if (self::linksAvailable()) {
        $updated['rankify_links'] = __('Links', 'crownify');
      }
    }

    return $updated;
  }

  public function renderColumn($column, $postId)
  {
    if ('rankify_seo' === $column) {
      $this->renderSeoColumn((int) $postId);

      return;
    }

    if ('rankify_links' === $column) {
      $this->renderLinksColumn((int) $postId);
    }
  }

  // ────────────────────────────────────────────────────────────
  // SEO status
  // ────────────────────────────────────────────────────────────

  protected function renderSeoColumn($postId)
  {
    $status = self::status($postId);

    printf('<span class="rankify-col-dot rankify-col-%1$s" title="%2$s" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span>', esc_attr($status['level']), esc_attr($status['label']));
  }

  /**
   * @return array{level:string,label:string,issues:string[]}
   */
  public static function status($postId)
  {
    $post = get_post((int) $postId);

    if (!($post instanceof \WP_Post)) {
      return ['level' => 'na', 'label' => __('Not analysed', 'crownify'), 'issues' => []];
    }

    $context = self::contextFor($post);

    // Resolver memoizes per value name, not per object — without flushing, the
    // second row of the list would be handed the first row's title.
    Resolver::flush();

    $robots = Resolver::robots($context);
    if (is_array($robots) && in_array('noindex', $robots, true)) {
      return ['level' => 'off', 'label' => __('Excluded from search (noindex)', 'crownify'), 'issues' => []];
    }

    // Measured as plain text. Resolver returns real characters today, but an
    // override typed with an entity, or any HTML that reached the value, would
    // otherwise be counted at its markup length rather than its display length
    // and report a length nobody would recognise.
    $title = self::plain(Resolver::title($context));
    Resolver::flush();
    $description = self::plain(Resolver::description($context));
    Resolver::flush();

    $issues = [];

    $titleLength = mb_strlen($title);
    if (0 === $titleLength) {
      $issues[] = __('No title', 'crownify');
    } elseif ($titleLength > self::TITLE_MAX) {
      $issues[] = __('Title too long', 'crownify');
    } elseif ($titleLength < self::TITLE_MIN) {
      $issues[] = __('Title short', 'crownify');
    }

    $descriptionLength = mb_strlen($description);
    if (0 === $descriptionLength) {
      // The one that actually costs traffic: with no description Google writes
      // its own from the page, and it is rarely the sentence you would pick.
      $issues[] = __('No meta description', 'crownify');
    } elseif ($descriptionLength > self::DESCRIPTION_MAX) {
      $issues[] = __('Description too long', 'crownify');
    } elseif ($descriptionLength < self::DESCRIPTION_MIN) {
      $issues[] = __('Description short', 'crownify');
    }

    // Read through the same fallback as the title and description above. Only
    // Crownify's own key was checked here, so every post on a site migrating
    // from Yoast or Rank Math reported "no focus keyword" while the keyword
    // sat in the database being used by the analysis.
    $focus = get_post_meta($post->ID, Resolver::META_PREFIX . 'focus_keywords', true);
    if (!is_string($focus) || '' === trim($focus)) {
      $focus = LegacyMeta::forPost($post->ID, 'focus_keywords');
    }

    if (!is_string($focus) || '' === trim($focus)) {
      $issues[] = __('No focus keyword', 'crownify');
    }

    if (empty($issues)) {
      return ['level' => 'good', 'label' => __('Good: title, description and focus keyword all set', 'crownify'), 'issues' => []];
    }

    // Missing or oversized output is a real problem; a short field or a missing
    // focus keyword is a nudge. Separating them is what keeps every row from
    // being amber, which is the state Yoast's column is criticised for.
    $serious = array_intersect($issues, [__('No title', 'crownify'), __('No meta description', 'crownify'), __('Title too long', 'crownify'), __('Description too long', 'crownify')]);

    return [
      'level' => empty($serious) ? 'warn' : 'bad',
      'label' => implode(' · ', $issues),
      'issues' => $issues,
    ];
  }

  protected static function plain($value)
  {
    return trim(html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES, 'UTF-8'));
  }

  /**
   * A Context describing a post, built by hand.
   *
   * `Context::current()` reads the main query, which on an admin list screen
   * describes the list, not any post in it.
   */
  protected static function contextFor(\WP_Post $post)
  {
    $context = new Context();
    $context->type = Context::TYPE_SINGULAR;
    $context->object = $post;
    $context->objectId = (int) $post->ID;
    $context->postType = $post->post_type;
    $context->settingsKey = $post->post_type;

    return $context;
  }

  // ────────────────────────────────────────────────────────────
  // Links
  // ────────────────────────────────────────────────────────────

  protected static function linksAvailable()
  {
    return class_exists('\DaftPlug\Rankify\Features\Links\LinkGraph') && 'on' === Utils::getSetting('internalLinkSuggestions');
  }

  protected function renderLinksColumn($postId)
  {
    if (!self::linksAvailable()) {
      echo '—';

      return;
    }

    $graph = \DaftPlug\Rankify\Features\Links\LinkGraph::get();

    // A post outside the scanned window has no entry, which is not the same as
    // having no links — saying "—" is honest, "0" would not be.
    if (!isset($graph['inbound'][$postId])) {
      printf('<span title="%s">—</span>', esc_attr__('Not included in the last link scan.', 'crownify'));

      return;
    }

    $outbound = isset($graph['outbound'][$postId]) ? count($graph['outbound'][$postId]) : 0;
    $inbound = count($graph['inbound'][$postId]);

    printf(
      '<span class="rankify-col-links" title="%s">%s <span class="rankify-col-sep">/</span> <span class="%s">%s</span></span>',
      esc_attr(
        sprintf(
          /* translators: 1: number of outgoing links, 2: number of incoming links. */
          __('%1$d internal links out, %2$d in', 'crownify'),
          $outbound,
          $inbound,
        ),
      ),
      esc_html(number_format_i18n($outbound)),
      0 === $inbound ? 'rankify-col-orphan' : '',
      esc_html(number_format_i18n($inbound)),
    );
  }

  /**
   * Rendered outside the plugin's own page shell, so the prefixed Tailwind
   * bundle never reaches it and these have to be inline — the same constraint
   * the metabox and the dashboard widget work under.
   */
  public function columnStyles()
  {
    $screen = get_current_screen();
    if (!$screen || 'edit' !== $screen->base || !in_array($screen->post_type, self::postTypes(), true)) {
      return;
    }?>
    <style id="rankify-admin-columns">
      .column-rankify_seo { width: 52px; text-align: center; }
      .column-rankify_links { width: 72px; }
      .rankify-col-dot { display:inline-block; width:12px; height:12px; border-radius:999px; background:#c3c4c7; }
      .rankify-col-good { background:#10b981; }
      .rankify-col-warn { background:#f59e0b; }
      .rankify-col-bad { background:#ef4444; }
      .rankify-col-off { background:#8c8f94; }
      .rankify-col-links { white-space:nowrap; font-variant-numeric:tabular-nums; }
      .rankify-col-sep { color:#c3c4c7; }
      .rankify-col-orphan { color:#ef4444; font-weight:600; }
    </style>
    <?php
  }
}
