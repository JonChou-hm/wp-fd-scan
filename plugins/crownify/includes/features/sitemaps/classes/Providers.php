<?php

namespace DaftPlug\Rankify\Features\Sitemaps;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Decides what belongs in the sitemap and fetches it one page at a time.
 *
 * Nothing here ever loads a whole post type into memory. A sitemap on a site
 * with 200,000 posts is the classic way a plugin exhausts PHP's memory limit,
 * so every query is bounded by the page size and asks only for the columns the
 * XML actually needs.
 */
class Providers
{
  /**
   * Entries per sitemap file. Google's limit is 50,000 URLs or 50MB
   * uncompressed; 1,000 keeps each file small enough to generate well inside a
   * normal request even with image entries attached.
   */
  const PER_PAGE = 1000;

  public static function perPage()
  {
    return (int) apply_filters('rankify_sitemap_per_page', self::PER_PAGE);
  }

  /**
   * Every subtype that has at least one entry, as
   * ['pt-post' => ['label' => …, 'count' => 12, 'pages' => 1], …].
   */
  public static function subtypes()
  {
    $subtypes = [];

    foreach (self::enabledPostTypes() as $postType) {
      $count = self::countPosts($postType);
      if ($count > 0) {
        $subtypes['pt-' . $postType] = ['type' => 'postType', 'name' => $postType, 'count' => $count];
      }
    }

    foreach (self::enabledTaxonomies() as $taxonomy) {
      $count = self::countTerms($taxonomy);
      if ($count > 0) {
        $subtypes['tax-' . $taxonomy] = ['type' => 'taxonomy', 'name' => $taxonomy, 'count' => $count];
      }
    }

    $perPage = self::perPage();
    foreach ($subtypes as $key => $subtype) {
      $subtypes[$key]['pages'] = (int) ceil($subtype['count'] / $perPage);
    }

    return apply_filters('rankify_sitemap_subtypes', $subtypes);
  }

  /**
   * Normalize a selection setting to a plain list of enabled names.
   *
   * The settings form stores these as a keyed map (`[post => 'on']`) rather
   * than a list, because the JS serializer emits the string 'off' for an
   * unchecked checkbox — a `name="field[]"` group would collect
   * `['post', 'off', 'off']`. Older installs and the original defaults used a
   * plain list, so both shapes are accepted.
   */
  protected static function selectedNames($settingKey, array $fallback)
  {
    $configured = Utils::getSetting($settingKey);
    if (!is_array($configured)) {
      return $fallback;
    }

    $names = [];
    foreach ($configured as $key => $value) {
      if (is_int($key)) {
        $names[] = $value;
      } elseif ('on' === $value) {
        $names[] = $key;
      }
    }

    return $names;
  }

  public static function enabledPostTypes()
  {
    $configured = self::selectedNames('xmlSitemapPostTypes', ['post', 'page']);

    $available = get_post_types(['public' => true], 'names');
    unset($available['attachment']);

    $enabled = [];
    foreach ($configured as $postType) {
      // A post type the user selected before deactivating whatever registered
      // it would otherwise produce an empty sitemap entry that 404s.
      if (!isset($available[$postType])) {
        continue;
      }
      if (self::isNoindexed('titles[' . $postType . '][noindex]')) {
        continue;
      }
      $enabled[] = $postType;
    }

    return $enabled;
  }

  public static function enabledTaxonomies()
  {
    $configured = self::selectedNames('xmlSitemapTaxonomies', ['category']);

    $available = get_taxonomies(['public' => true], 'names');

    $enabled = [];
    foreach ($configured as $taxonomy) {
      if (!isset($available[$taxonomy])) {
        continue;
      }
      if (self::isNoindexed('titles[tax_' . $taxonomy . '][noindex]')) {
        continue;
      }
      // A disabled archive 404s, so listing it would submit dead URLs.
      if ('on' === Utils::getSetting('titles[tax_' . $taxonomy . '][disabled]')) {
        continue;
      }
      $enabled[] = $taxonomy;
    }

    return $enabled;
  }

  /**
   * A subtype the user has set to noindex must not appear in the sitemap —
   * asking a crawler to fetch a page and then telling it not to index the page
   * is a contradiction that Search Console reports as an error.
   */
  protected static function isNoindexed($settingKey)
  {
    return 'on' === Utils::getSetting($settingKey) && 'on' === Utils::getSetting('xmlSitemapExcludeNoindex');
  }

  protected static function excludeNoindexed()
  {
    return 'on' === Utils::getSetting('xmlSitemapExcludeNoindex');
  }

  // ────────────────────────────────────────────────────────────
  // Posts
  // ────────────────────────────────────────────────────────────

  public static function countPosts($postType)
  {
    global $wpdb;

    if (self::excludeNoindexed()) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sitemap counts have to match the posts that will be listed.
      return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS (SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s)", $wpdb->posts, $postType, $wpdb->postmeta, '_rankify_noindex', 'on'));
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sitemap counts have to match the posts that will be listed.
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''", $wpdb->posts, $postType));
  }

  /**
   * One page of post URLs.
   *
   * @return array<int,array{loc:string,lastmod:string,images:array<int,array{loc:string,title:string}>}>
   */
  public static function posts($postType, $page)
  {
    global $wpdb;

    $perPage = self::perPage();
    $offset = max(0, ($page - 1) * $perPage);

    // Ordered by ID rather than date: pagination has to be stable, and a post
    // being edited mid-crawl would otherwise shuffle between pages and cause
    // URLs to be skipped entirely.
    if (self::excludeNoindexed()) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sitemap page. The result is turned into URLs immediately.
      $rows = $wpdb->get_results($wpdb->prepare("SELECT p.ID, p.post_modified_gmt FROM %i p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS (SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s) ORDER BY p.ID ASC LIMIT %d OFFSET %d", $wpdb->posts, $postType, $wpdb->postmeta, '_rankify_noindex', 'on', $perPage, $offset));
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sitemap page. The result is turned into URLs immediately.
      $rows = $wpdb->get_results($wpdb->prepare("SELECT p.ID, p.post_modified_gmt FROM %i p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' ORDER BY p.ID ASC LIMIT %d OFFSET %d", $wpdb->posts, $postType, $perPage, $offset));
    }
    if (empty($rows)) {
      return [];
    }

    // One priming call rather than a query per permalink. Term and meta caches
    // are only primed when something below actually needs them.
    $ids = wp_list_pluck($rows, 'ID');
    _prime_post_caches($ids, false, true);

    $includeImages = 'off' !== Utils::getSetting('xmlSitemapImages');

    $entries = [];
    foreach ($rows as $row) {
      $permalink = get_permalink((int) $row->ID);
      if (!$permalink) {
        continue;
      }

      $entries[] = [
        'loc' => $permalink,
        'lastmod' => self::formatDate($row->post_modified_gmt),
        'images' => $includeImages ? self::postImages((int) $row->ID) : [],
      ];
    }

    return $entries;
  }

  /**
   * Images for one post: the featured image plus anything in the content.
   *
   * Content images are pulled with a regex rather than by rendering the post —
   * running the_content here would fire every shortcode and block renderer on
   * the site for a document nobody looks at, which is both slow and a good way
   * to hit a fatal in unrelated plugin code.
   */
  protected static function postImages($postId)
  {
    $images = [];

    $thumbnailId = get_post_thumbnail_id($postId);
    if ($thumbnailId) {
      $url = wp_get_attachment_image_url($thumbnailId, 'full');
      if ($url) {
        $images[$url] = ['loc' => $url, 'title' => (string) get_the_title($thumbnailId)];
      }
    }

    $post = get_post($postId);
    if ($post && false !== strpos($post->post_content, '<img')) {
      if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $matches)) {
        foreach ($matches[1] as $url) {
          $url = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
          // Only our own images. Hotlinked third-party files are not ours to
          // submit, and Google ignores them anyway.
          if (0 !== strpos($url, home_url())) {
            continue;
          }
          $images[$url] = ['loc' => $url, 'title' => ''];
        }
      }
    }

    return array_values(array_slice($images, 0, 100));
  }

  // ────────────────────────────────────────────────────────────
  // Terms
  // ────────────────────────────────────────────────────────────

  public static function countTerms($taxonomy)
  {
    $count = wp_count_terms(['taxonomy' => $taxonomy, 'hide_empty' => true]);

    return is_wp_error($count) ? 0 : (int) $count;
  }

  public static function terms($taxonomy, $page)
  {
    $perPage = self::perPage();

    $terms = get_terms([
      'taxonomy' => $taxonomy,
      // Empty terms produce an archive with nothing on it, which is exactly the
      // thin content Google asks you not to submit.
      'hide_empty' => true,
      'number' => $perPage,
      'offset' => max(0, ($page - 1) * $perPage),
      'orderby' => 'term_id',
      'order' => 'ASC',
    ]);

    if (is_wp_error($terms) || empty($terms)) {
      return [];
    }

    $entries = [];
    foreach ($terms as $term) {
      if (self::excludeNoindexed() && 'on' === get_term_meta($term->term_id, '_rankify_noindex', true)) {
        continue;
      }

      $link = get_term_link($term);
      if (is_wp_error($link)) {
        continue;
      }

      $entries[] = [
        'loc' => $link,
        // Terms carry no modified date of their own, so the newest post in the
        // term is the honest answer to "when did this page last change".
        'lastmod' => self::newestPostInTerm($term),
        'images' => [],
      ];
    }

    return $entries;
  }

  protected static function newestPostInTerm(\WP_Term $term)
  {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One date for a sitemap entry.
    $modified = $wpdb->get_var(
      $wpdb->prepare(
        "SELECT p.post_modified_gmt FROM %i p
         INNER JOIN %i tr ON tr.object_id = p.ID
         WHERE tr.term_taxonomy_id = %d AND p.post_status = 'publish'
         ORDER BY p.post_modified_gmt DESC LIMIT 1",
        $wpdb->posts,
        $wpdb->term_relationships,
        $term->term_taxonomy_id,
      ),
    );

    return $modified ? self::formatDate($modified) : '';
  }

  /**
   * The most recent change anywhere in a subtype, for the index document.
   */
  public static function lastModified($subtype)
  {
    global $wpdb;

    if ('postType' === $subtype['type']) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One date for the sitemap index.
      $modified = $wpdb->get_var($wpdb->prepare("SELECT post_modified_gmt FROM %i WHERE post_type = %s AND post_status = 'publish' ORDER BY post_modified_gmt DESC LIMIT 1", $wpdb->posts, $subtype['name']));

      return $modified ? self::formatDate($modified) : '';
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One date for the sitemap index.
    $modified = $wpdb->get_var(
      $wpdb->prepare(
        "SELECT p.post_modified_gmt FROM %i p
         INNER JOIN %i tr ON tr.object_id = p.ID
         INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
         WHERE tt.taxonomy = %s AND p.post_status = 'publish'
         ORDER BY p.post_modified_gmt DESC LIMIT 1",
        $wpdb->posts,
        $wpdb->term_relationships,
        $wpdb->term_taxonomy,
        $subtype['name'],
      ),
    );

    return $modified ? self::formatDate($modified) : '';
  }

  /**
   * W3C datetime, which is what the sitemap protocol requires. Stored dates are
   * already GMT, so no conversion — just the right shape.
   */
  protected static function formatDate($gmtDate)
  {
    if (empty($gmtDate) || '0000-00-00 00:00:00' === $gmtDate) {
      return '';
    }

    return gmdate('c', strtotime($gmtDate . ' UTC'));
  }
}
