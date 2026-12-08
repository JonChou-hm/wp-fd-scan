<?php

namespace DaftPlug\Rankify\Features\Meta;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The plain <meta> and <link> tags: description, robots, canonical and search
 * engine ownership verification.
 *
 * All of it is printed from one wp_head callback so the block appears together
 * in the source and is obvious to anyone viewing it.
 */
class HeadTags
{
  /** @var array<string,string> Verification settings key => meta name. */
  const VERIFICATION_TAGS = [
    'verifyGoogle' => 'google-site-verification',
    'verifyBing' => 'msvalidate.01',
    'verifyYandex' => 'yandex-verification',
    'verifyPinterest' => 'p:domain_verify',
    'verifyBaidu' => 'baidu-site-verification',
  ];

  public function __construct()
  {
    add_action('wp_head', [$this, 'output'], 1);

    // Core prints its own canonical and robots tags. Ours replace them rather
    // than joining them — two rel=canonical links is worse than none, because
    // search engines discard both.
    remove_action('wp_head', 'rel_canonical');
    add_filter('wp_robots', [$this, 'filterCoreRobots'], 99);
  }

  /**
   * Core's wp_robots filter runs on a hook we cannot remove cleanly, so it is
   * emptied instead and our own tag is printed with the full directive set.
   */
  public function filterCoreRobots($robots)
  {
    if (!$this->shouldOutput()) {
      return $robots;
    }

    return [];
  }

  public function output()
  {
    if (!$this->shouldOutput()) {
      return;
    }

    $context = Context::current();

    echo "\n<!-- " . esc_html__('Crownify SEO', 'crownify') . " -->\n";

    $this->printDescription($context);
    $this->printRobots($context);
    $this->printCanonical($context);
    $this->printVerification($context);

    echo '<!-- ' . esc_html__('/ Crownify SEO', 'crownify') . " -->\n\n";
  }

  protected function printDescription(Context $context)
  {
    $description = Resolver::description($context);
    if ('' === $description) {
      return;
    }

    printf('<meta name="description" content="%s" />' . "\n", esc_attr($description));
  }

  protected function printRobots(Context $context)
  {
    $directives = Resolver::robots($context);
    if (empty($directives)) {
      return;
    }

    printf('<meta name="robots" content="%s" />' . "\n", esc_attr(implode(', ', $directives)));
  }

  protected function printCanonical(Context $context)
  {
    $canonical = Resolver::canonical($context);
    if ('' === $canonical) {
      return;
    }

    printf('<link rel="canonical" href="%s" />' . "\n", esc_url($canonical));
  }

  /**
   * Ownership tags belong on the front page only. Every service that reads them
   * fetches the site root, and repeating them on 10,000 posts is pure weight.
   */
  protected function printVerification(Context $context)
  {
    if (Context::TYPE_HOME !== $context->type) {
      return;
    }

    foreach (self::VERIFICATION_TAGS as $settingKey => $metaName) {
      $value = Utils::getSetting($settingKey);
      if (!is_string($value) || '' === trim($value)) {
        continue;
      }

      printf('<meta name="%1$s" content="%2$s" />' . "\n", esc_attr($metaName), esc_attr($this->extractToken(trim($value))));
    }
  }

  /**
   * Users paste the whole <meta> tag as often as they paste the token. Pulling
   * the content attribute out of it saves a support round-trip and cannot make
   * a bare token worse.
   */
  protected function extractToken($value)
  {
    if (false !== strpos($value, '<meta') && preg_match('/content=["\']([^"\']+)["\']/i', $value, $matches)) {
      return $matches[1];
    }

    return $value;
  }

  protected function shouldOutput()
  {
    if (is_feed() || is_admin() || is_embed()) {
      return false;
    }

    if (defined('REST_REQUEST') && REST_REQUEST) {
      return false;
    }

    return (bool) apply_filters('rankify_output_head_tags', true);
  }
}
