<?php

namespace DaftPlug\Rankify\Admin;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Site Health tests for the things that decide whether a crawler can read the site.
 *
 * Direct tests, not async. Each one is a single option read or one loopback
 * request, and Site Health already runs on an admin screen where that cost
 * is acceptable. A failed loopback is "could not check", not a false alarm
 * that the file is missing.
 */
class SiteHealth
{
  public function __construct()
  {
    add_filter('site_status_tests', [$this, 'register']);
  }

  public function register($tests)
  {
    if (!is_array($tests)) {
      $tests = [];
    }

    if (!isset($tests['direct']) || !is_array($tests['direct'])) {
      $tests['direct'] = [];
    }

    $tests['direct']['crownify_blog_public'] = [
      'label' => __('Search engine visibility', 'crownify'),
      'test' => [self::class, 'testBlogPublic'],
    ];

    $tests['direct']['crownify_sitemap'] = [
      'label' => __('XML sitemap', 'crownify'),
      'test' => [self::class, 'testSitemap'],
    ];

    $tests['direct']['crownify_robots'] = [
      'label' => __('robots.txt', 'crownify'),
      'test' => [self::class, 'testRobots'],
    ];

    $tests['direct']['crownify_llms'] = [
      'label' => __('llms.txt', 'crownify'),
      'test' => [self::class, 'testLlms'],
    ];

    return $tests;
  }

  public static function testBlogPublic()
  {
    if ((bool) get_option('blog_public')) {
      return self::result('crownify_blog_public', __('Search engines are allowed to index this site', 'crownify'), 'good', '<p>' . esc_html__('Reading settings allow search engines to index this site.', 'crownify') . '</p>');
    }

    return self::result('crownify_blog_public', __('Search engines are asked not to index this site', 'crownify'), 'critical', '<p>' . esc_html__('WordPress is set to discourage search engines. That overrides titles, the sitemap and every other SEO setting until it is turned off.', 'crownify') . '</p>', self::action(admin_url('options-reading.php'), __('Open Reading settings', 'crownify')));
  }

  public static function testSitemap()
  {
    $settings = admin_url('admin.php?page=rankify-settings#/sitemaps/');

    if ('on' !== Utils::getSetting('xmlSitemap')) {
      return self::result('crownify_sitemap', __('The XML sitemap is switched off', 'crownify'), 'recommended', '<p>' . esc_html__('No sitemap is published, so new content is found more slowly.', 'crownify') . '</p>', self::action($settings, __('Open sitemap settings', 'crownify')));
    }

    $url = home_url('/sitemap.xml');
    $fetched = self::fetch($url);

    if (!$fetched['ok']) {
      return self::result(
        'crownify_sitemap',
        __('The XML sitemap could not be checked', 'crownify'),
        'recommended',
        '<p>' .
          esc_html(
            sprintf(
              /* translators: %s: error message from the HTTP request. */
              __('Crownify could not request the sitemap. %s', 'crownify'),
              $fetched['error'],
            ),
          ) .
          '</p>',
        self::action($url, __('Open the sitemap', 'crownify')),
      );
    }

    if (200 === $fetched['code'] && self::looksLikeSitemap($fetched['body'])) {
      return self::result('crownify_sitemap', __('The XML sitemap is reachable', 'crownify'), 'good', '<p>' . esc_html__('sitemap.xml responded with a sitemap index or a list of URLs.', 'crownify') . '</p>', self::action($url, __('Open the sitemap', 'crownify')));
    }

    return self::result(
      'crownify_sitemap',
      __('The XML sitemap is not reachable', 'crownify'),
      'recommended',
      '<p>' .
        esc_html(
          sprintf(
            /* translators: %d: HTTP status code. */
            __('sitemap.xml responded with status %d and did not look like a sitemap.', 'crownify'),
            $fetched['code'],
          ),
        ) .
        '</p>',
      self::action($settings, __('Open sitemap settings', 'crownify')),
    );
  }

  public static function testRobots()
  {
    $url = home_url('/robots.txt');
    $fetched = self::fetch($url);

    if (!$fetched['ok']) {
      return self::result(
        'crownify_robots',
        __('robots.txt could not be checked', 'crownify'),
        'recommended',
        '<p>' .
          esc_html(
            sprintf(
              /* translators: %s: error message from the HTTP request. */
              __('Crownify could not request robots.txt. %s', 'crownify'),
              $fetched['error'],
            ),
          ) .
          '</p>',
        self::action(admin_url('admin.php?page=rankify-settings#/sitemaps/'), __('Open robots.txt settings', 'crownify')),
      );
    }

    if (200 !== $fetched['code']) {
      return self::result(
        'crownify_robots',
        __('robots.txt is not reachable', 'crownify'),
        'recommended',
        '<p>' .
          esc_html(
            sprintf(
              /* translators: %d: HTTP status code. */
              __('robots.txt responded with status %d.', 'crownify'),
              $fetched['code'],
            ),
          ) .
          '</p>',
        self::action($url, __('Open robots.txt', 'crownify')),
      );
    }

    if (self::robotsBlocksEverything($fetched['body'])) {
      return self::result('crownify_robots', __('robots.txt blocks the whole site', 'crownify'), 'critical', '<p>' . esc_html__('The wildcard user agent is disallowed from every URL. Search engines and AI crawlers that honor robots.txt will not read this site.', 'crownify') . '</p>', self::action(admin_url('admin.php?page=rankify-settings#/sitemaps/'), __('Open robots.txt settings', 'crownify')));
    }

    return self::result('crownify_robots', __('robots.txt does not block the whole site', 'crownify'), 'good', '<p>' . esc_html__('The wildcard user agent is not disallowed from every URL.', 'crownify') . '</p>', self::action($url, __('Open robots.txt', 'crownify')));
  }

  public static function testLlms()
  {
    $settings = admin_url('admin.php?page=rankify-settings#/ai/');
    $physical = class_exists('\DaftPlug\Rankify\Features\LlmsTxt') ? \DaftPlug\Rankify\Features\LlmsTxt::physicalFiles() : [];

    if ('on' !== Utils::getSetting('llmsTxt')) {
      $description = '<p>' . esc_html__('llms.txt is switched off, so Crownify is not publishing a map for language models.', 'crownify') . '</p>';
      if (!empty($physical)) {
        $description .= self::physicalLlmsParagraph($physical);
      }

      return self::result('crownify_llms', __('llms.txt is switched off', 'crownify'), 'recommended', $description, self::action($settings, __('Open AI settings', 'crownify')));
    }

    if (!empty($physical)) {
      return self::result('crownify_llms', __('A file on disk is hiding llms.txt', 'crownify'), 'recommended', self::physicalLlmsParagraph($physical), self::action($settings, __('Open AI settings', 'crownify')));
    }

    $index = self::fetch(home_url('/llms.txt'));
    $full = self::fetch(home_url('/llms-full.txt'));
    $indexOk = $index['ok'] && 200 === $index['code'] && self::looksLikeLlms($index['body']);
    $fullOk = $full['ok'] && 200 === $full['code'] && self::looksLikeLlms($full['body']);

    if ($indexOk && $fullOk) {
      return self::result('crownify_llms', __('llms.txt and llms-full.txt are reachable', 'crownify'), 'good', '<p>' . esc_html__('Both files responded with the text Crownify generates.', 'crownify') . '</p>', self::action(home_url('/llms.txt'), __('Open llms.txt', 'crownify')));
    }

    $problems = [];
    if (!$indexOk) {
      $problems[] = __('llms.txt did not respond with the generated map.', 'crownify');
    }
    if (!$fullOk) {
      $problems[] = __('llms-full.txt did not respond with the generated full text.', 'crownify');
    }

    return self::result('crownify_llms', __('llms.txt is not fully reachable', 'crownify'), 'recommended', '<p>' . esc_html(implode(' ', $problems)) . '</p>', self::action($settings, __('Open AI settings', 'crownify')));
  }

  /**
   * Whether a robots.txt body disallows every URL for the wildcard agent.
   *
   * Only `User-agent: *` with `Disallow: /` and no `Allow: /` counts. A block
   * aimed at one AI crawler is a choice, not a site that cannot be crawled.
   */
  public static function robotsBlocksEverything($robots)
  {
    foreach (self::robotGroups((string) $robots) as $group) {
      $isStar = false;
      foreach ($group['agents'] as $agent) {
        if ('*' === $agent) {
          $isStar = true;
          break;
        }
      }

      if (!$isStar) {
        continue;
      }

      $disallowAll = false;
      $allowRoot = false;

      foreach ($group['rules'] as $rule) {
        if ('disallow' === $rule['type'] && '/' === $rule['path']) {
          $disallowAll = true;
        }

        if ('allow' === $rule['type'] && ('/' === $rule['path'] || '' === $rule['path'])) {
          $allowRoot = true;
        }
      }

      if ($disallowAll && !$allowRoot) {
        return true;
      }
    }

    return false;
  }

  /**
   * @return array<int,array{agents:string[],rules:array<int,array{type:string,path:string}>}>
   */
  protected static function robotGroups($robots)
  {
    $groups = [];
    $agents = [];
    $rules = [];
    $seenRule = false;

    $flush = static function () use (&$groups, &$agents, &$rules, &$seenRule) {
      if (!empty($agents)) {
        $groups[] = [
          'agents' => $agents,
          'rules' => $rules,
        ];
      }

      $agents = [];
      $rules = [];
      $seenRule = false;
    };

    foreach (preg_split('/\R/', $robots) as $line) {
      $line = preg_replace('/\s+#.*$/', '', (string) $line);
      $line = trim((string) $line);

      if ('' === $line || '#' === $line[0]) {
        continue;
      }

      $parts = explode(':', $line, 2);
      if (count($parts) < 2) {
        continue;
      }

      $directive = strtolower(trim($parts[0]));
      $value = trim($parts[1]);

      if ('user-agent' === $directive) {
        if ($seenRule) {
          $flush();
        }

        $agents[] = strtolower($value);
        continue;
      }

      if ('allow' === $directive || 'disallow' === $directive) {
        $seenRule = true;
        $rules[] = [
          'type' => $directive,
          'path' => $value,
        ];
      }
    }

    $flush();

    return $groups;
  }

  protected static function looksLikeSitemap($body)
  {
    return false !== stripos($body, '<urlset') || false !== stripos($body, '<sitemapindex');
  }

  protected static function looksLikeLlms($body)
  {
    $body = ltrim((string) $body, "\xEF\xBB\xBF \t\r\n");

    return isset($body[0]) && '#' === $body[0];
  }

  /**
   * @param string[] $files
   */
  protected static function physicalLlmsParagraph(array $files)
  {
    $list = implode(', ', $files);

    return '<p>' .
      esc_html(
        sprintf(
          /* translators: %s: comma-separated file names in the site root. */
          __('A file named %s is in the site root. The web server serves that file and never asks WordPress, so the copy Crownify generates is not what visitors get. Delete it from the site root.', 'crownify'),
          $list,
        ),
      ) .
      '</p>';
  }

  /**
   * @return array{ok:bool,code:int,body:string,error:string}
   */
  protected static function fetch($url)
  {
    $response = wp_remote_get($url, [
      'timeout' => 5,
      'redirection' => 2,
      'user-agent' => 'Crownify Site Health',
    ]);

    if (is_wp_error($response)) {
      return [
        'ok' => false,
        'code' => 0,
        'body' => '',
        'error' => $response->get_error_message(),
      ];
    }

    return [
      'ok' => true,
      'code' => (int) wp_remote_retrieve_response_code($response),
      'body' => (string) wp_remote_retrieve_body($response),
      'error' => '',
    ];
  }

  protected static function action($url, $label)
  {
    return '<p><a href="' . esc_url($url) . '">' . esc_html($label) . '</a></p>';
  }

  protected static function result($test, $label, $status, $description, $actions = '')
  {
    return [
      'label' => $label,
      'status' => $status,
      'badge' => [
        'label' => __('SEO', 'crownify'),
        'color' => 'blue',
      ],
      'description' => $description,
      'actions' => $actions,
      'test' => $test,
    ];
  }
}
