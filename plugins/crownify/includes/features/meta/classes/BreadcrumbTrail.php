<?php

namespace DaftPlug\Rankify\Features\Meta;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Builds the breadcrumb trail for a request.
 *
 * Deliberately separate from anything that renders it: the BreadcrumbList node
 * in the schema graph and the visible breadcrumbs the theme prints must always
 * describe the same path, and the only reliable way to guarantee that is for
 * both to call this.
 */
class BreadcrumbTrail
{
  /**
   * @return array<int,array{name:string,url:string}> Ordered root-first. The
   *         last crumb is the current page and carries an empty url.
   */
  public static function build(?Context $context = null)
  {
    $context = $context ?: Context::current();
    $crumbs = [];

    $homeLabel = Utils::getSetting('breadcrumbsHomeLabel');
    $crumbs[] = [
      'name' => is_string($homeLabel) && '' !== trim($homeLabel) ? trim($homeLabel) : __('Home', 'crownify'),
      'url' => home_url('/'),
    ];

    switch ($context->type) {
      case Context::TYPE_HOME:
        // The home crumb is the whole trail; fall through to the tail handling
        // so a paginated blog index still gets its page crumb.
        break;

      case Context::TYPE_SINGULAR:
        $crumbs = array_merge($crumbs, self::singularCrumbs($context));
        break;

      case Context::TYPE_TAXONOMY:
        $crumbs = array_merge($crumbs, self::termCrumbs($context));
        break;

      case Context::TYPE_POST_TYPE_ARCHIVE:
        $crumbs[] = ['name' => Variables::varPostTypePlural($context), 'url' => ''];
        break;

      case Context::TYPE_AUTHOR:
        $crumbs[] = ['name' => Variables::varAuthor($context), 'url' => ''];
        break;

      case Context::TYPE_DATE:
        $crumbs[] = ['name' => Variables::varArchiveTitle($context), 'url' => ''];
        break;

      case Context::TYPE_SEARCH:
        /* translators: %s: the visitor's search term. */
        $crumbs[] = ['name' => sprintf(__('Search results for %s', 'crownify'), Variables::varSearchPhrase($context)), 'url' => ''];
        break;

      case Context::TYPE_NOT_FOUND:
        $crumbs[] = ['name' => __('Page not found', 'crownify'), 'url' => ''];
        break;
    }

    if ($context->isPaged()) {
      $crumbs[] = ['name' => Variables::varPage($context), 'url' => ''];
    }

    // Whatever the branch produced, the visitor is standing on the last crumb,
    // so it must not link to itself.
    $last = count($crumbs) - 1;
    if ($last >= 0) {
      $crumbs[$last]['url'] = '';
    }

    $crumbs = array_filter(apply_filters('rankify_breadcrumb_trail', $crumbs, $context), [self::class, 'isUsable']);

    return array_values(array_map([self::class, 'normalize'], $crumbs));
  }

  protected static function isUsable($crumb)
  {
    return is_array($crumb) && isset($crumb['name']) && '' !== trim((string) $crumb['name']);
  }

  /**
   * Crumb names arrive from get_the_title() and term names, both of which have
   * been through wptexturize — so a title containing a quote or an apostrophe
   * carries HTML entities. Those are correct in HTML but wrong inside a JSON-LD
   * string value, where they render literally as "&#8220;". Decoding happens
   * here, after the filter, so crumbs added by other code get it too.
   */
  protected static function normalize($crumb)
  {
    $crumb['name'] = trim(html_entity_decode(wp_strip_all_tags((string) $crumb['name']), ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8'));
    $crumb['url'] = isset($crumb['url']) ? (string) $crumb['url'] : '';

    return $crumb;
  }

  protected static function singularCrumbs(Context $context)
  {
    $crumbs = [];
    $post = $context->object;

    if (!($post instanceof \WP_Post)) {
      return $crumbs;
    }

    // A custom post type sits under its archive when it has one.
    $postTypeObject = get_post_type_object($post->post_type);
    if ($postTypeObject && !empty($postTypeObject->has_archive) && 'post' !== $post->post_type) {
      $archive = get_post_type_archive_link($post->post_type);
      if ($archive) {
        $crumbs[] = ['name' => $postTypeObject->labels->name, 'url' => $archive];
      }
    }

    if (is_post_type_hierarchical($post->post_type)) {
      foreach (array_reverse(get_post_ancestors($post)) as $ancestorId) {
        $crumbs[] = ['name' => get_the_title($ancestorId), 'url' => (string) get_permalink($ancestorId)];
      }
    } else {
      $primary = self::primaryTerm($post);
      if ($primary) {
        // Include the term's own ancestors so a deep category tree is not
        // flattened to a single level.
        foreach (array_reverse(get_ancestors($primary->term_id, $primary->taxonomy, 'taxonomy')) as $ancestorId) {
          $ancestor = get_term($ancestorId, $primary->taxonomy);
          if ($ancestor && !is_wp_error($ancestor)) {
            $crumbs[] = ['name' => $ancestor->name, 'url' => self::termUrl($ancestor)];
          }
        }
        $crumbs[] = ['name' => $primary->name, 'url' => self::termUrl($primary)];
      }
    }

    $crumbs[] = ['name' => get_the_title($post), 'url' => ''];

    return $crumbs;
  }

  protected static function termCrumbs(Context $context)
  {
    $crumbs = [];
    $term = $context->object;

    if (!($term instanceof \WP_Term)) {
      return $crumbs;
    }

    foreach (array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy')) as $ancestorId) {
      $ancestor = get_term($ancestorId, $term->taxonomy);
      if ($ancestor && !is_wp_error($ancestor)) {
        $crumbs[] = ['name' => $ancestor->name, 'url' => self::termUrl($ancestor)];
      }
    }

    $crumbs[] = ['name' => $term->name, 'url' => ''];

    return $crumbs;
  }

  /**
   * The term a post most belongs to.
   *
   * Honours the primary-term meta that Yoast and Rank Math both write, so an
   * imported site keeps the breadcrumb path its editors chose. Falls back to
   * the lowest-ID term, which is stable across requests — picking the first of
   * an unordered result would make breadcrumbs flicker between page loads.
   */
  protected static function primaryTerm(\WP_Post $post)
  {
    $taxonomy = self::breadcrumbTaxonomy($post);
    if ('' === $taxonomy) {
      return null;
    }

    foreach (['_rankify_primary_term_' . $taxonomy, '_yoast_wpseo_primary_' . $taxonomy, 'rank_math_primary_' . $taxonomy] as $metaKey) {
      $primaryId = (int) get_post_meta($post->ID, $metaKey, true);
      if ($primaryId) {
        $term = get_term($primaryId, $taxonomy);
        if ($term && !is_wp_error($term)) {
          return $term;
        }
      }
    }

    $terms = get_the_terms($post, $taxonomy);
    if (empty($terms) || is_wp_error($terms)) {
      return null;
    }

    usort($terms, function ($a, $b) {
      return $a->term_id <=> $b->term_id;
    });

    return $terms[0];
  }

  /**
   * Which taxonomy provides the trail for this post type — the first public,
   * hierarchical one, since a flat taxonomy like post_tag describes topics
   * rather than location in the site.
   */
  protected static function breadcrumbTaxonomy(\WP_Post $post)
  {
    $configured = Utils::getSetting('breadcrumbsTaxonomy[' . $post->post_type . ']');
    if (is_string($configured) && '' !== $configured && taxonomy_exists($configured)) {
      return $configured;
    }

    $taxonomies = get_object_taxonomies($post->post_type, 'objects');
    foreach ($taxonomies as $taxonomy) {
      if ($taxonomy->public && $taxonomy->hierarchical) {
        return $taxonomy->name;
      }
    }

    return '';
  }

  protected static function termUrl(\WP_Term $term)
  {
    $link = get_term_link($term);

    return is_wp_error($link) ? '' : $link;
  }
}
