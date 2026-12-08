<?php

namespace DaftPlug\Rankify\Features;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Serves /llms.txt, a plain-text index of the site's important pages, and
 * /llms-full.txt, the same pages with their text included.
 *
 * Worth being honest about: adoption of this format is uneven and no major AI
 * vendor has formally committed to reading it. It ships because serving cached
 * text files costs essentially nothing, not because it is known to work.
 * The settings copy says as much; do not let it drift into a promise.
 *
 * llms-full.txt is a publishing convention (one file, the text of the pages
 * named in llms.txt). The llms.txt proposal at https://llmstxt.org/ does not
 * define that second file. The shape used here follows what documentation
 * hosts actually serve: a heading, the source URL, then the page text.
 */
class LlmsTxt
{
  const CACHE_KEY = 'rankify_llms_txt';
  const FULL_CACHE_KEY = 'rankify_llms_full_txt';
  const MAX_LINKS_PER_GROUP = 100;

  /**
   * Caps keep a large site from writing a multi-megabyte transient. The index
   * stays complete; the full file says where it stopped.
   */
  const MAX_CHARS_PER_PAGE = 8000;
  const MAX_TOTAL_CHARS = 400000;

  public function __construct()
  {
    // Existing installs already have the llms.txt rule. The full-text route
    // is new, so the stored rules have to be rebuilt once. The flush itself
    // is deferred to init:99 by Sitemaps, after every feature has registered
    // the rules that should be saved.
    $this->ensureRoutes();

    if ('on' !== Utils::getSetting('llmsTxt')) {
      return;
    }

    // Constructed on init:10, which is when rewrite rules must be added.
    add_rewrite_rule('^llms\.txt$', 'index.php?rankify_llms=1', 'top');
    add_rewrite_rule('^llms-full\.txt$', 'index.php?rankify_llms=full', 'top');
    add_filter('query_vars', [$this, 'registerQueryVars']);
    add_action('template_redirect', [$this, 'maybeRender'], 0);

    // Regenerated on content change rather than per request: building it walks
    // every published page, which is far too much work to repeat for a file
    // that changes only when content does.
    add_action('save_post', [$this, 'flushCache']);
    add_action('deleted_post', [$this, 'flushCache']);
    add_action('rankify_settings_update:after', [$this, 'flushCache']);
  }

  public function registerQueryVars($vars)
  {
    $vars[] = 'rankify_llms';

    return $vars;
  }

  public function maybeRender()
  {
    $which = get_query_var('rankify_llms');
    if (!$which) {
      return;
    }

    $full = 'full' === $which;
    $cacheKey = $full ? self::FULL_CACHE_KEY : self::CACHE_KEY;
    $content = get_transient($cacheKey);
    if (false === $content) {
      $content = $full ? $this->buildFull() : $this->build();
      // No expiry. Invalidation is event-driven above. A time-based expiry
      // would rebuild on a schedule that has nothing to do with whether the
      // content actually changed.
      set_transient($cacheKey, $content);
    }

    while (ob_get_level() > 0) {
      ob_end_clean();
    }

    if (!headers_sent()) {
      header('Content-Type: text/plain; charset=UTF-8');
      header('X-Robots-Tag: noindex, follow', true);
    }

    echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text document, escaped during build.
    exit();
  }

  public function flushCache()
  {
    delete_transient(self::CACHE_KEY);
    delete_transient(self::FULL_CACHE_KEY);
  }

  /**
   * File names in the site root that the web server will serve instead of PHP.
   *
   * A rewrite rule never runs for a path that already exists as a real file.
   *
   * @return string[]
   */
  public static function physicalFiles()
  {
    $found = [];

    foreach (['llms.txt', 'llms-full.txt'] as $name) {
      $path = trailingslashit(ABSPATH) . $name;
      if (is_file($path)) {
        $found[] = $name;
      }
    }

    return $found;
  }

  /**
   * Ask for one rewrite flush after this route set is first seen.
   */
  protected function ensureRoutes()
  {
    if ('full-1' === get_option('rankify_llms_routes')) {
      return;
    }

    update_option('rankify_flush_rewrite_rules', 'yes');
    update_option('rankify_llms_routes', 'full-1', false);
  }

  /**
   * Build the document in the llms.txt convention: an H1 site name, a blockquote
   * summary, then H2 sections of markdown links with one-line descriptions.
   */
  protected function build()
  {
    $lines = [];

    $lines[] = '# ' . $this->plain(get_bloginfo('name'));

    $tagline = $this->plain(get_bloginfo('description'));
    if ('' !== $tagline) {
      $lines[] = '';
      $lines[] = '> ' . $tagline;
    }

    $lines[] = '';
    $lines[] = sprintf(
      /* translators: %s: site URL. */
      __('Canonical site: %s', 'crownify'),
      home_url('/'),
    );

    foreach ($this->groups() as $label => $entries) {
      if (empty($entries)) {
        continue;
      }

      $lines[] = '';
      $lines[] = '## ' . $label;
      $lines[] = '';

      foreach ($entries as $entry) {
        $line = sprintf('- [%s](%s)', $entry['title'], $entry['url']);
        if ('' !== $entry['summary']) {
          $line .= ': ' . $entry['summary'];
        }
        $lines[] = $line;
      }
    }

    $lines[] = '';
    $lines[] = '## ' . __('Full text', 'crownify');
    $lines[] = '';
    $lines[] = sprintf('- [%s](%s): %s', __('Full text of these pages', 'crownify'), home_url('/llms-full.txt'), __('The same pages, with the text of each one included.', 'crownify'));
    $lines[] = '';

    return implode("\n", $lines) . "\n";
  }

  /**
   * The same pages as llms.txt, with the text of each page under its own heading.
   */
  protected function buildFull()
  {
    $lines = [];
    $lines[] = '# ' . $this->plain(get_bloginfo('name'));

    $tagline = $this->plain(get_bloginfo('description'));
    if ('' !== $tagline) {
      $lines[] = '';
      $lines[] = '> ' . $tagline;
    }

    $lines[] = '';
    $lines[] = sprintf(
      /* translators: %s: URL of the llms.txt index. */
      __('Full text of the pages listed in %s.', 'crownify'),
      home_url('/llms.txt'),
    );

    $used = 0;
    $stopped = false;

    foreach ($this->groups(true) as $label => $entries) {
      if ($stopped || empty($entries)) {
        continue;
      }

      $lines[] = '';
      $lines[] = '## ' . $label;

      foreach ($entries as $entry) {
        $body = isset($entry['body']) ? $entry['body'] : '';
        $block =
          "\n### " .
          $entry['title'] .
          "\n\n" .
          sprintf(
            /* translators: %s: canonical URL of the page. */
            __('Source: %s', 'crownify'),
            $entry['url'],
          ) .
          "\n";
        if ('' !== $body) {
          $block .= "\n" . $body . "\n";
        }

        if ($used + strlen($block) > self::MAX_TOTAL_CHARS) {
          $stopped = true;
          break;
        }

        $lines[] = rtrim($block, "\n");
        $used += strlen($block);
      }
    }

    if ($stopped) {
      $lines[] = '';
      $lines[] = __('The rest of the pages were left out so this file stays a readable size. The index in llms.txt still lists them.', 'crownify');
    }

    $lines[] = '';

    return implode("\n", $lines) . "\n";
  }

  /**
   * @return array<string,array<int,array{title:string,url:string,summary:string}>>
   */
  protected function groups($withBody = false)
  {
    $configured = Utils::getSetting('llmsTxtPostTypes');
    $postTypes = is_array($configured) && !empty($configured) ? $configured : ['page', 'post'];

    $available = get_post_types(['public' => true], 'objects');
    $excludeNoindexed = 'off' !== Utils::getSetting('llmsTxtExcludeNoindex');

    $groups = [];
    foreach ($postTypes as $postType) {
      if (!isset($available[$postType])) {
        continue;
      }

      $entries = $this->entriesFor($postType, $excludeNoindexed, $withBody);
      if (!empty($entries)) {
        $groups[$available[$postType]->labels->name] = $entries;
      }
    }

    return apply_filters('rankify_llms_txt_groups', $groups);
  }

  protected function entriesFor($postType, $excludeNoindexed, $withBody = false)
  {
    $query = new \WP_Query([
      'post_type' => $postType,
      'post_status' => 'publish',
      'posts_per_page' => self::MAX_LINKS_PER_GROUP,
      'orderby' => 'modified',
      'order' => 'DESC',
      'has_password' => false,
      'ignore_sticky_posts' => true,
      // The document is a link index; nothing here needs term data.
      'update_post_term_cache' => false,
      'no_found_rows' => true,
    ]);

    $entries = [];
    foreach ($query->posts as $post) {
      if ($excludeNoindexed && 'on' === get_post_meta($post->ID, '_rankify_noindex', true)) {
        continue;
      }

      $permalink = get_permalink($post);
      if (!$permalink) {
        continue;
      }

      $entry = [
        'title' => $this->plain(get_the_title($post)),
        'url' => $permalink,
        'summary' => $this->summary($post),
      ];

      if ($withBody) {
        $entry['body'] = $this->prose($post);
      }

      $entries[] = $entry;
    }

    wp_reset_postdata();

    return $entries;
  }

  /**
   * A one-line summary: the Crownify description override, then the excerpt,
   * then the opening of the content.
   */
  protected function summary(\WP_Post $post)
  {
    $override = get_post_meta($post->ID, '_rankify_description', true);
    if (is_string($override) && '' !== trim($override)) {
      return $this->plain($override);
    }

    $text = '' !== trim((string) $post->post_excerpt) ? $post->post_excerpt : $post->post_content;
    $text = strip_shortcodes((string) $text);
    $text = excerpt_remove_blocks($text);
    $text = wp_strip_all_tags($text);

    return $this->plain(wp_trim_words($text, 25, ''));
  }

  /**
   * Page text with paragraphs kept and markup removed.
   *
   * The index wants one line. The full file wants the page, so this does not
   * collapse newlines the way plain() does.
   */
  protected function prose(\WP_Post $post)
  {
    $text = strip_shortcodes((string) $post->post_content);
    $text = excerpt_remove_blocks($text);
    $text = wp_strip_all_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace("/[ \t]+\n/u", "\n", $text);
    $text = trim((string) preg_replace("/\n{3,}/u", "\n\n", $text));

    if (mb_strlen($text) > self::MAX_CHARS_PER_PAGE) {
      $text = rtrim(mb_substr($text, 0, self::MAX_CHARS_PER_PAGE));
      $text .= "\n\n" . __('This page was cut here so the file stays a readable size.', 'crownify');
    }

    return $text;
  }

  /**
   * Flatten to a single line of plain text.
   *
   * Newlines would break the one-entry-per-line structure the format relies on,
   * and square brackets would corrupt the markdown link syntax around it.
   */
  protected function plain($value)
  {
    $value = html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES, 'UTF-8');
    $value = str_replace(['[', ']'], ['(', ')'], $value);

    return trim(preg_replace('/\s+/u', ' ', $value));
  }
}
