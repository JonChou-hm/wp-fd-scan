<?php
/**
 * AI referrer registry.
 *
 * Unlike the bot list, these are NOT vendor-documented: the vendors do not publish the referrer
 * hostnames of their assistants. Hosts are the well-known public domains of each assistant and
 * `basis` is 'observed'. `utm_sources` are the utm_source values assistants are reported to add
 * to outgoing links; only chatgpt.com is listed because it is the only one reported widely, and
 * even that came from secondary sources, not a page we could fetch from OpenAI.
 *
 * Matching is by exact host or subdomain (never a substring). Add more through the
 * `nabitrix_ai_referrers` filter.
 *
 * @package Nabitrix
 */

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'id'          => 'chatgpt',
		'label'       => 'ChatGPT',
		'hosts'       => array( 'chatgpt.com', 'chat.openai.com' ),
		'utm_sources' => array( 'chatgpt.com' ),
		'basis'       => 'observed',
	),
	array(
		'id'          => 'perplexity',
		'label'       => 'Perplexity',
		'hosts'       => array( 'perplexity.ai' ),
		'utm_sources' => array(),
		'basis'       => 'observed',
	),
	array(
		'id'          => 'gemini',
		'label'       => 'Gemini',
		'hosts'       => array( 'gemini.google.com' ),
		'utm_sources' => array(),
		'basis'       => 'observed',
	),
	array(
		'id'          => 'claude',
		'label'       => 'Claude',
		'hosts'       => array( 'claude.ai' ),
		'utm_sources' => array(),
		'basis'       => 'observed',
	),
	array(
		'id'          => 'copilot',
		'label'       => 'Microsoft Copilot',
		'hosts'       => array( 'copilot.microsoft.com' ),
		'utm_sources' => array(),
		'basis'       => 'observed',
	),
);
