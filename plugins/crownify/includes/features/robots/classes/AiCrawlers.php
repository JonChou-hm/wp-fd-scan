<?php

namespace DaftPlug\Rankify\Features\Robots;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The AI crawler registry.
 *
 * Deliberately the single place the bot list lives. The crawler log identifies
 * visitors from exactly these user agents, and a list that drifts between
 * "what we block" and "what we count" would make the analytics lie.
 *
 * Tokens were checked against each vendor's own crawler page on 2026-12-03.
 * A robots.txt control that is not its own HTTP user agent is marked
 * `'http' => false` so the hit log does not wait for a request that never
 * comes. Sources:
 *
 * OpenAI (GPTBot, OAI-SearchBot, OAI-AdsBot, ChatGPT-User):
 * https://developers.openai.com/api/docs/bots
 * Anthropic (ClaudeBot, Claude-User, Claude-SearchBot):
 * https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler
 * Perplexity (PerplexityBot, Perplexity-User):
 * https://docs.perplexity.ai/docs/resources/perplexity-crawlers
 * Google (Google-Extended, Google-CloudVertexBot):
 * https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers
 * and https://developers.google.com/crawling/docs/google-extended
 * Google-Agent:
 * https://developers.google.com/crawling/docs/crawlers-fetchers/allow-google-agent
 * Apple (Applebot-Extended is a control token, Applebot does the fetching):
 * https://support.apple.com/en-us/119829
 * Common Crawl (CCBot): https://commoncrawl.org/ccbot
 * Meta (meta-externalagent, meta-externalfetcher):
 * https://developers.facebook.com/documentation/sharing/webmasters/web-crawlers
 * Amazon (Amazonbot, Amzn-SearchBot, Amzn-User):
 * https://developer.amazon.com/docs/amazonbot/amazonbot
 * Mistral (MistralAI-User, MistralAI-Index, MistralAI-Training):
 * https://docs.mistral.ai/robots
 * DuckDuckGo (DuckAssistBot): https://duckduckgo.com/duckassistbot.html
 *
 * cohere-ai was removed. Cohere's crawler page says they do not run a bot for
 * training right now, and names no current user agent:
 * https://docs.cohere.com/docs/cohere-web-crawlers
 * Bytespider stays. ByteDance does not publish a crawler page that could be
 * loaded; Cloudflare still lists the user agent Bytespider:
 * https://developers.cloudflare.com/ai-crawl-control/reference/bots/
 */
class AiCrawlers
{
  /**
   * Each entry: the robots.txt token, a display name, who operates it, and what
   * blocking it actually costs. That last field matters. Several of these are
   * the crawlers that decide whether the site can be cited in an AI answer,
   * so blocking them is not a free privacy win.
   *
   * `'http' => false` means the token is only a robots.txt control. The vendor
   * fetches with a different user agent, so identify() skips it.
   */
  public static function all()
  {
    return [
      'GPTBot' => [
        'label' => 'GPTBot',
        'vendor' => 'OpenAI',
        'purpose' => __('Collects pages to train future OpenAI models.', 'crownify'),
        'citation' => false,
      ],
      'ChatGPT-User' => [
        'label' => 'ChatGPT-User',
        'vendor' => 'OpenAI',
        'purpose' => __('Fetches a page when a ChatGPT user follows a link or asks about your site.', 'crownify'),
        'citation' => true,
      ],
      'OAI-SearchBot' => [
        'label' => 'OAI-SearchBot',
        'vendor' => 'OpenAI',
        'purpose' => __('Indexes pages for ChatGPT search results.', 'crownify'),
        'citation' => true,
      ],
      'OAI-AdsBot' => [
        'label' => 'OAI-AdsBot',
        'vendor' => 'OpenAI',
        'purpose' => __('Checks landing pages submitted as ads in ChatGPT. It does not train models and it does not add the site to ChatGPT search.', 'crownify'),
        'citation' => false,
      ],
      'ClaudeBot' => [
        'label' => 'ClaudeBot',
        'vendor' => 'Anthropic',
        'purpose' => __('Collects pages to train Anthropic models.', 'crownify'),
        'citation' => false,
      ],
      'Claude-User' => [
        'label' => 'Claude-User',
        'vendor' => 'Anthropic',
        'purpose' => __('Fetches a page on behalf of a Claude user in conversation.', 'crownify'),
        'citation' => true,
      ],
      'Claude-SearchBot' => [
        'label' => 'Claude-SearchBot',
        'vendor' => 'Anthropic',
        'purpose' => __('Indexes pages so Claude can cite them in search results.', 'crownify'),
        'citation' => true,
      ],
      'PerplexityBot' => [
        'label' => 'PerplexityBot',
        'vendor' => 'Perplexity',
        'purpose' => __('Indexes pages so Perplexity can cite them in answers.', 'crownify'),
        'citation' => true,
      ],
      'Perplexity-User' => [
        'label' => 'Perplexity-User',
        'vendor' => 'Perplexity',
        'purpose' => __('Fetches a page when a Perplexity user follows a citation. Perplexity says this fetcher generally ignores robots.txt.', 'crownify'),
        'citation' => true,
      ],
      'Google-Extended' => [
        'label' => 'Google-Extended',
        'vendor' => 'Google',
        'purpose' => __('Controls Gemini training and non-Search grounding only. It is not a separate crawler, and it does not affect Google Search ranking.', 'crownify'),
        'citation' => false,
        'http' => false,
      ],
      'Google-CloudVertexBot' => [
        'label' => 'Google-CloudVertexBot',
        'vendor' => 'Google',
        'purpose' => __('Crawls only when a site owner asks Vertex AI to build an agent from that site. It does not affect Google Search.', 'crownify'),
        'citation' => false,
      ],
      'Google-Agent' => [
        'label' => 'Google-Agent',
        'vendor' => 'Google',
        'purpose' => __('Fetches a page when an agent hosted by Google acts for a user. A robots.txt block may not stop that fetch.', 'crownify'),
        'citation' => true,
      ],
      'Applebot-Extended' => [
        'label' => 'Applebot-Extended',
        'vendor' => 'Apple',
        'purpose' => __('Controls Apple foundation-model training only. Applebot does the fetching, and this token does not affect Siri or Spotlight search.', 'crownify'),
        'citation' => false,
        'http' => false,
      ],
      'CCBot' => [
        'label' => 'CCBot',
        'vendor' => 'Common Crawl',
        'purpose' => __('Builds the open Common Crawl dataset that many models train on.', 'crownify'),
        'citation' => false,
      ],
      'Bytespider' => [
        'label' => 'Bytespider',
        'vendor' => 'ByteDance',
        'purpose' => __('Collects pages to train ByteDance models.', 'crownify'),
        'citation' => false,
      ],
      'Meta-ExternalAgent' => [
        'label' => 'Meta-ExternalAgent',
        'vendor' => 'Meta',
        'purpose' => __('Collects pages to train Meta AI models or to index them for Meta products.', 'crownify'),
        'citation' => false,
      ],
      'Meta-ExternalFetcher' => [
        'label' => 'Meta-ExternalFetcher',
        'vendor' => 'Meta',
        'purpose' => __('Fetches a link when a person or a Meta agent asks for it. Meta says this crawler may ignore robots.txt.', 'crownify'),
        'citation' => true,
      ],
      'Amazonbot' => [
        'label' => 'Amazonbot',
        'vendor' => 'Amazon',
        'purpose' => __('Improves Amazon products and services, and the pages it collects may be used to train Amazon AI models.', 'crownify'),
        'citation' => false,
      ],
      'Amzn-SearchBot' => [
        'label' => 'Amzn-SearchBot',
        'vendor' => 'Amazon',
        'purpose' => __('Indexes pages so they can appear in Amazon search, including Alexa. It does not train generative models.', 'crownify'),
        'citation' => true,
      ],
      'Amzn-User' => [
        'label' => 'Amzn-User',
        'vendor' => 'Amazon',
        'purpose' => __('Fetches a page when a person asks Alexa something that needs a live answer. It does not train generative models.', 'crownify'),
        'citation' => true,
      ],
      'MistralAI-User' => [
        'label' => 'MistralAI-User',
        'vendor' => 'Mistral',
        'purpose' => __('Fetches a page when someone asks Mistral Vibe a question. It does not train models.', 'crownify'),
        'citation' => true,
      ],
      'MistralAI-Index' => [
        'label' => 'MistralAI-Index',
        'vendor' => 'Mistral',
        'purpose' => __('Indexes pages so Mistral search can cite them. It does not train models.', 'crownify'),
        'citation' => true,
      ],
      'MistralAI-Training' => [
        'label' => 'MistralAI-Training',
        'vendor' => 'Mistral',
        'purpose' => __('Collects pages to train Mistral models. It is not used for search or live answers.', 'crownify'),
        'citation' => false,
      ],
      'DuckAssistBot' => [
        'label' => 'DuckAssistBot',
        'vendor' => 'DuckDuckGo',
        'purpose' => __('Crawls pages so DuckDuckGo can cite them in AI-assisted answers. DuckDuckGo says this data is not used to train models.', 'crownify'),
        'citation' => true,
      ],
    ];
  }

  /**
   * Tokens that show up in an HTTP User-Agent, longest first.
   *
   * Longest first is what keeps a shorter token from claiming a request that
   * also contains a more specific one. Robots-only controls are left out:
   * Google-Extended and Applebot-Extended never appear in the request header.
   *
   * @return string[]
   */
  public static function loggedTokens()
  {
    $tokens = [];

    foreach (self::all() as $token => $bot) {
      if (isset($bot['http']) && false === $bot['http']) {
        continue;
      }

      $tokens[] = $token;
    }

    usort($tokens, static function ($a, $b) {
      return strlen($b) <=> strlen($a);
    });

    return $tokens;
  }

  /**
   * Tokens the user has chosen to block, as robots.txt user-agent strings.
   */
  public static function blocked()
  {
    // The master switch. Off means every crawler is blocked regardless of the
    // per-crawler choices below, which is what the settings copy promises.
    // Without this the toggle rendered, saved, and did nothing at all.
    if ('off' === Utils::getSetting('aiCrawlersAllow')) {
      return apply_filters('rankify_blocked_ai_crawlers', array_keys(self::all()));
    }

    $blocked = [];

    foreach (self::all() as $token => $bot) {
      if ('block' === Utils::getSetting('aiCrawlers[' . $token . ']')) {
        $blocked[] = $token;
      }
    }

    return apply_filters('rankify_blocked_ai_crawlers', $blocked);
  }

  /**
   * The robots.txt block for the crawlers being denied.
   *
   * Each gets its own User-agent group. Grouping several agents under one
   * Disallow is legal but makes the file far harder to audit later, and this
   * is a file people do read by hand.
   */
  public static function robotsRules()
  {
    $blocked = self::blocked();
    if (empty($blocked)) {
      return '';
    }

    $lines = ['', '# AI crawlers blocked via Crownify'];
    foreach ($blocked as $token) {
      $lines[] = 'User-agent: ' . $token;
      $lines[] = 'Disallow: /';
      $lines[] = '';
    }

    return implode("\n", $lines);
  }

  /**
   * Is this request from a known AI crawler? Returns the token, or ''.
   *
   * User-agent matching only. This is not proof of identity, and anything that
   * depends on the answer being trustworthy (Pro's verified crawler analytics)
   * has to confirm it with a reverse DNS lookup or the vendor's IP list.
   */
  public static function identify($userAgent = null)
  {
    if (null === $userAgent) {
      $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
    }

    if ('' === $userAgent) {
      return '';
    }

    foreach (self::loggedTokens() as $token) {
      if (false !== stripos($userAgent, $token)) {
        return $token;
      }
    }

    return '';
  }
}
