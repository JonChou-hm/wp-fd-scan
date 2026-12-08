<?php
/**
 * AI bot registry.
 *
 * Every entry was checked against the vendor's own documentation on `verified_at`.
 * `token` is matched case-insensitively as a substring of the HTTP User-Agent header.
 * `class`: training = collects content to train models; search = builds a search index;
 * user = fetches a page because a person asked an assistant to.
 * `loggable` false = a robots.txt-only product token that never appears in a User-Agent
 * (shown in the robots.txt status, never logged).
 *
 * Not included on purpose: bots whose vendor docs could not be fetched and checked
 * (e.g. DuckAssistBot, Bytespider) and general-purpose crawlers (Googlebot, Bingbot, Applebot).
 * Add more through the `nabitrix_bots` filter.
 *
 * @package Nabitrix
 */

defined( 'ABSPATH' ) || exit;

return array(
	// OpenAI: https://developers.openai.com/api/docs/bots.
	array(
		'id'          => 'gptbot',
		'name'        => 'GPTBot',
		'vendor'      => 'OpenAI',
		'token'       => 'GPTBot',
		'class'       => 'training',
		'source_url'  => 'https://developers.openai.com/api/docs/bots',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'oai-searchbot',
		'name'        => 'OAI-SearchBot',
		'vendor'      => 'OpenAI',
		'token'       => 'OAI-SearchBot',
		'class'       => 'search',
		'source_url'  => 'https://developers.openai.com/api/docs/bots',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'chatgpt-user',
		'name'        => 'ChatGPT-User',
		'vendor'      => 'OpenAI',
		'token'       => 'ChatGPT-User',
		'class'       => 'user',
		'source_url'  => 'https://developers.openai.com/api/docs/bots',
		'verified_at' => '2026-10-30',
	),

	// Anthropic: the help article names the bots but does not print full User-Agent strings.
	array(
		'id'          => 'claudebot',
		'name'        => 'ClaudeBot',
		'vendor'      => 'Anthropic',
		'token'       => 'ClaudeBot',
		'class'       => 'training',
		'source_url'  => 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'claude-searchbot',
		'name'        => 'Claude-SearchBot',
		'vendor'      => 'Anthropic',
		'token'       => 'Claude-SearchBot',
		'class'       => 'search',
		'source_url'  => 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'claude-user',
		'name'        => 'Claude-User',
		'vendor'      => 'Anthropic',
		'token'       => 'Claude-User',
		'class'       => 'user',
		'source_url'  => 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
		'verified_at' => '2026-10-30',
	),

	// Perplexity: https://docs.perplexity.ai/guides/bots.
	array(
		'id'          => 'perplexitybot',
		'name'        => 'PerplexityBot',
		'vendor'      => 'Perplexity',
		'token'       => 'PerplexityBot',
		'class'       => 'search',
		'source_url'  => 'https://docs.perplexity.ai/guides/bots',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'perplexity-user',
		'name'        => 'Perplexity-User',
		'vendor'      => 'Perplexity',
		'token'       => 'Perplexity-User',
		'class'       => 'user',
		'source_url'  => 'https://docs.perplexity.ai/guides/bots',
		'verified_at' => '2026-10-30',
	),

	// Google: user-triggered fetchers appear in the User-Agent; Google-Extended does not.
	array(
		'id'          => 'google-agent',
		'name'        => 'Google-Agent',
		'vendor'      => 'Google',
		'token'       => 'Google-Agent',
		'class'       => 'user',
		'source_url'  => 'https://developers.google.com/search/docs/crawling-indexing/google-user-triggered-fetchers',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'google-gemininotebook',
		'name'        => 'Google-GeminiNotebook',
		'vendor'      => 'Google',
		'token'       => 'Google-GeminiNotebook',
		'class'       => 'user',
		'source_url'  => 'https://developers.google.com/search/docs/crawling-indexing/google-user-triggered-fetchers',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'google-extended',
		'name'        => 'Google-Extended',
		'vendor'      => 'Google',
		'token'       => 'Google-Extended',
		'class'       => 'training',
		'loggable'    => false,
		'source_url'  => 'https://developers.google.com/search/docs/crawling-indexing/google-common-crawlers',
		'verified_at' => '2026-10-30',
	),

	// Apple: Applebot-Extended is a robots.txt token only and does not crawl.
	array(
		'id'          => 'applebot-extended',
		'name'        => 'Applebot-Extended',
		'vendor'      => 'Apple',
		'token'       => 'Applebot-Extended',
		'class'       => 'training',
		'loggable'    => false,
		'source_url'  => 'https://support.apple.com/en-us/119829',
		'verified_at' => '2026-10-30',
	),

	// Common Crawl: https://commoncrawl.org/ccbot.
	array(
		'id'          => 'ccbot',
		'name'        => 'CCBot',
		'vendor'      => 'Common Crawl',
		'token'       => 'CCBot',
		'class'       => 'training',
		'source_url'  => 'https://commoncrawl.org/ccbot',
		'verified_at' => '2026-10-30',
	),

	// Amazon: https://developer.amazon.com/amazonbot.
	array(
		'id'          => 'amazonbot',
		'name'        => 'Amazonbot',
		'vendor'      => 'Amazon',
		'token'       => 'Amazonbot',
		'class'       => 'training',
		'source_url'  => 'https://developer.amazon.com/amazonbot',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'amzn-searchbot',
		'name'        => 'Amzn-SearchBot',
		'vendor'      => 'Amazon',
		'token'       => 'Amzn-SearchBot',
		'class'       => 'search',
		'source_url'  => 'https://developer.amazon.com/amazonbot',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'amzn-user',
		'name'        => 'Amzn-User',
		'vendor'      => 'Amazon',
		'token'       => 'Amzn-User',
		'class'       => 'user',
		'source_url'  => 'https://developer.amazon.com/amazonbot',
		'verified_at' => '2026-10-30',
	),

	// Meta: https://developers.facebook.com/docs/sharing/webmasters/web-crawlers.
	array(
		'id'          => 'meta-externalagent',
		'name'        => 'meta-externalagent',
		'vendor'      => 'Meta',
		'token'       => 'meta-externalagent',
		'class'       => 'training',
		'source_url'  => 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'meta-webindexer',
		'name'        => 'meta-webindexer',
		'vendor'      => 'Meta',
		'token'       => 'meta-webindexer',
		'class'       => 'search',
		'source_url'  => 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'meta-externalfetcher',
		'name'        => 'meta-externalfetcher',
		'vendor'      => 'Meta',
		'token'       => 'meta-externalfetcher',
		'class'       => 'user',
		'source_url'  => 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers',
		'verified_at' => '2026-10-30',
	),

	// Mistral: https://docs.mistral.ai/robots.
	array(
		'id'          => 'mistralai-training',
		'name'        => 'MistralAI-Training',
		'vendor'      => 'Mistral AI',
		'token'       => 'MistralAI-Training',
		'class'       => 'training',
		'source_url'  => 'https://docs.mistral.ai/robots',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'mistralai-index',
		'name'        => 'MistralAI-Index',
		'vendor'      => 'Mistral AI',
		'token'       => 'MistralAI-Index',
		'class'       => 'search',
		'source_url'  => 'https://docs.mistral.ai/robots',
		'verified_at' => '2026-10-30',
	),
	array(
		'id'          => 'mistralai-user',
		'name'        => 'MistralAI-User',
		'vendor'      => 'Mistral AI',
		'token'       => 'MistralAI-User',
		'class'       => 'user',
		'source_url'  => 'https://docs.mistral.ai/robots',
		'verified_at' => '2026-10-30',
	),
);
