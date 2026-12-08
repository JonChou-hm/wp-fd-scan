<?php

namespace DaftPlug\Rankify\Features;

use DaftPlug\Rankify\Helpers\Utils;
use DaftPlug\Rankify\Features\Meta\BreadcrumbTrail;

if (!defined('ABSPATH')) {
  exit();
}

require_once __DIR__ . '/template-tags.php';

/**
 * Visible breadcrumbs: block, shortcode and template tag.
 *
 * The trail itself comes from BreadcrumbTrail, the same builder the schema
 * graph uses. That is the point of the split — what a visitor sees and what
 * BreadcrumbList tells Google are the same path by construction, and Google
 * flags markup that disagrees with the visible breadcrumb.
 */
class Breadcrumbs
{
  public function __construct()
  {
    // rankify_breadcrumbs is already saved in post content. crownify_breadcrumbs
    // is the name shown for new content; both render the same trail.
    add_shortcode('rankify_breadcrumbs', [$this, 'shortcode']);
    add_shortcode('crownify_breadcrumbs', [$this, 'shortcode']);

    // Called directly, NOT via add_action('init', …). This constructor already
    // runs on init:10, so a callback added to init here would be registered
    // after that priority had passed and would never fire — the block simply
    // would not exist. Registration happens even when breadcrumbs are switched
    // off, so the block does not vanish from posts that already use it.
    $this->registerBlock();
  }

  public function registerBlock()
  {
    if (!function_exists('register_block_type')) {
      return;
    }

    if (\WP_Block_Type_Registry::get_instance()->is_registered('rankify/breadcrumbs')) {
      return;
    }

    // Kept as rankify/breadcrumbs: that name is stored in post content, so a
    // new block name would leave existing breadcrumbs as invalid blocks.
    register_block_type('rankify/breadcrumbs', [
      'api_version' => 3,
      'title' => __('Breadcrumbs', 'crownify'),
      'description' => __('The trail of pages leading to this one.', 'crownify'),
      'category' => 'design',
      'icon' => 'menu-alt',
      'supports' => [
        'html' => false,
        'align' => ['wide', 'full'],
        'spacing' => ['margin' => true, 'padding' => true],
        'typography' => ['fontSize' => true],
      ],
      'attributes' => [
        'align' => ['type' => 'string'],
      ],
      // Dynamic: the trail depends on the request, so it cannot be saved into
      // post content at edit time.
      'render_callback' => [$this, 'renderBlock'],
    ]);
  }

  public function renderBlock($attributes = [], $content = '')
  {
    $classes = ['rankify-breadcrumbs', 'crownify-breadcrumbs'];
    if (!empty($attributes['align'])) {
      $classes[] = 'align' . $attributes['align'];
    }

    return self::render(['class' => implode(' ', $classes)]);
  }

  public function shortcode($attributes = [], $content = '', $tag = '')
  {
    $tag = is_string($tag) && '' !== $tag ? $tag : 'rankify_breadcrumbs';
    $attributes = shortcode_atts(['separator' => '', 'class' => 'rankify-breadcrumbs crownify-breadcrumbs'], $attributes, $tag);

    return self::render($attributes);
  }

  /**
   * Build the markup.
   *
   * Returns '' rather than an empty nav when there is nothing to show — a
   * breadcrumb of one item is just a link to the home page, which adds noise
   * and triggers Google's single-item breadcrumb warning.
   */
  public static function render(array $args = [])
  {
    $trail = BreadcrumbTrail::build();
    if (count($trail) < 2) {
      return '';
    }

    $separator = !empty($args['separator']) ? $args['separator'] : Utils::getSetting('breadcrumbsSeparator');
    $separator = is_string($separator) && '' !== $separator ? $separator : '/';
    $class = !empty($args['class']) ? $args['class'] : 'rankify-breadcrumbs crownify-breadcrumbs';

    $items = [];
    $last = count($trail) - 1;

    foreach ($trail as $index => $crumb) {
      $name = esc_html($crumb['name']);

      if ($index === $last || '' === $crumb['url']) {
        // aria-current marks the page the visitor is on, which is what lets a
        // screen reader announce the trail as a position rather than a menu.
        $items[] = '<span class="rankify-breadcrumbs__item rankify-breadcrumbs__item--current crownify-breadcrumbs__item crownify-breadcrumbs__item--current" aria-current="page">' . $name . '</span>';
        continue;
      }

      $items[] = '<a class="rankify-breadcrumbs__item crownify-breadcrumbs__item" href="' . esc_url($crumb['url']) . '">' . $name . '</a>';
    }

    // The separator is decorative, so it is hidden from assistive technology —
    // otherwise every crumb is read out with a slash between it.
    $glue = '<span class="rankify-breadcrumbs__separator crownify-breadcrumbs__separator" aria-hidden="true"> ' . esc_html($separator) . ' </span>';

    $markup = '<nav class="' . esc_attr($class) . '" aria-label="' . esc_attr__('Breadcrumb', 'crownify') . '">' . implode($glue, $items) . '</nav>';

    return apply_filters('rankify_breadcrumbs_html', $markup, $trail);
  }
}
