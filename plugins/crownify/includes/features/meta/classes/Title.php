<?php

namespace DaftPlug\Rankify\Features\Meta;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Owns the document title.
 *
 * pre_get_document_title short-circuits WordPress' own assembly entirely, which
 * is what makes the configured template win over the theme without having to
 * unpick whatever the theme appended. A late priority is used so that a site
 * owner's own filter still gets the last word.
 */
class Title
{
  public function __construct()
  {
    add_filter('pre_get_document_title', [$this, 'filterTitle'], 15);

    // Themes that still call the pre-4.4 wp_title() never reach the filter
    // above, so the legacy hook is covered too. Harmless where unused.
    add_filter('wp_title', [$this, 'filterLegacyTitle'], 15);

    // A theme that declares title-tag support has add_theme_support handling
    // output; one that does not leaves the <title> to the theme header, and
    // some print nothing at all. Declaring support ourselves is the documented
    // fix and is a no-op when the theme already did it.
    add_action('after_setup_theme', [$this, 'ensureTitleTagSupport'], 20);
  }

  public function ensureTitleTagSupport()
  {
    if (!current_theme_supports('title-tag')) {
      add_theme_support('title-tag');
    }
  }

  public function filterTitle($title)
  {
    if (!$this->shouldFilter()) {
      return $title;
    }

    $resolved = Resolver::title();

    return '' !== $resolved ? $resolved : $title;
  }

  public function filterLegacyTitle($title)
  {
    return $this->filterTitle($title);
  }

  /**
   * Feeds keep WordPress' own titles, and admin/REST requests have no business
   * running the front-end title pipeline at all.
   */
  protected function shouldFilter()
  {
    if (is_feed() || is_admin()) {
      return false;
    }

    if (defined('REST_REQUEST') && REST_REQUEST) {
      return false;
    }

    return (bool) apply_filters('rankify_filter_document_title', true);
  }
}
