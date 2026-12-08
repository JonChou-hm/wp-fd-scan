<?php
/**
 * AI assistants that send visitors to websites.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of AI referral sources.
 */
class BAKEN_Sources {

	/**
	 * Sources keyed by slug.
	 *
	 * Keys: label, hosts (referrer hostnames, subdomains included), utm (substrings of utm_source).
	 *
	 * @return array
	 */
	public static function all() {
		$sources = array(
			'chatgpt'    => array(
				'label'   => 'ChatGPT',
				'company' => 'OpenAI',
				'hosts'   => array( 'chatgpt.com', 'chat.openai.com' ),
				'utm'     => array( 'chatgpt', 'openai' ),
			),
			'perplexity' => array(
				'label'   => 'Perplexity',
				'company' => 'Perplexity',
				'hosts'   => array( 'perplexity.ai' ),
				'utm'     => array( 'perplexity' ),
			),
			'gemini'     => array(
				'label'   => 'Gemini',
				'company' => 'Google',
				'hosts'   => array( 'gemini.google.com', 'bard.google.com' ),
				'utm'     => array( 'gemini' ),
			),
			'copilot'    => array(
				'label'   => 'Microsoft Copilot',
				'company' => 'Microsoft',
				'hosts'   => array( 'copilot.microsoft.com', 'copilot.com' ),
				'utm'     => array( 'copilot' ),
			),
			'claude'     => array(
				'label'   => 'Claude',
				'company' => 'Anthropic',
				'hosts'   => array( 'claude.ai' ),
				'utm'     => array( 'claude' ),
			),
			'deepseek'   => array(
				'label'   => 'DeepSeek',
				'company' => 'DeepSeek',
				'hosts'   => array( 'chat.deepseek.com', 'deepseek.com' ),
				'utm'     => array( 'deepseek' ),
			),
			'grok'       => array(
				'label'   => 'Grok',
				'company' => 'xAI',
				'hosts'   => array( 'grok.com' ),
				'utm'     => array( 'grok' ),
			),
			'meta-ai'    => array(
				'label'   => 'Meta AI',
				'company' => 'Meta',
				'hosts'   => array( 'meta.ai' ),
				'utm'     => array( 'meta.ai' ),
			),
			'mistral'    => array(
				'label'   => 'Mistral Le Chat',
				'company' => 'Mistral',
				'hosts'   => array( 'chat.mistral.ai' ),
				'utm'     => array( 'mistral' ),
			),
			'alice'      => array(
				'label'   => 'Яндекс Алиса',
				'company' => 'Yandex',
				'hosts'   => array( 'alice.yandex.ru' ),
				'utm'     => array( 'alice' ),
			),
			'gigachat'   => array(
				'label'   => 'GigaChat',
				'company' => 'Sber',
				'hosts'   => array( 'giga.chat' ),
				'utm'     => array( 'gigachat' ),
			),
			'duck-ai'    => array(
				'label'   => 'Duck.ai',
				'company' => 'DuckDuckGo',
				'hosts'   => array( 'duck.ai' ),
				'utm'     => array( 'duck.ai' ),
			),
			'you'        => array(
				'label'   => 'You.com',
				'company' => 'You.com',
				'hosts'   => array( 'you.com' ),
				'utm'     => array( 'you.com' ),
			),
			'phind'      => array(
				'label'   => 'Phind',
				'company' => 'Phind',
				'hosts'   => array( 'phind.com' ),
				'utm'     => array( 'phind' ),
			),
			'poe'        => array(
				'label'   => 'Poe',
				'company' => 'Quora',
				'hosts'   => array( 'poe.com' ),
				'utm'     => array( 'poe.com' ),
			),
		);

		/**
		 * Filter the list of AI referral sources.
		 *
		 * @param array $sources Sources keyed by slug.
		 */
		return apply_filters( 'baken_sources', $sources );
	}

	/**
	 * Label for a slug.
	 *
	 * @param string $slug Source slug.
	 * @return string
	 */
	public static function label( $slug ) {
		$all = self::all();
		return isset( $all[ $slug ] ) ? $all[ $slug ]['label'] : $slug;
	}

	/**
	 * Detect a source from a referrer URL and a utm_source value.
	 *
	 * @param string $referrer   Referrer URL.
	 * @param string $utm_source utm_source value.
	 * @return string|null Source slug.
	 */
	public static function detect( $referrer, $utm_source = '' ) {
		$host = strtolower( (string) wp_parse_url( (string) $referrer, PHP_URL_HOST ) );
		$host = preg_replace( '/^www\./', '', $host );
		$utm  = strtolower( (string) $utm_source );

		foreach ( self::all() as $slug => $source ) {
			foreach ( $source['hosts'] as $candidate ) {
				if ( '' !== $host && ( $host === $candidate || substr( $host, -strlen( '.' . $candidate ) ) === '.' . $candidate ) ) {
					return $slug;
				}
			}
		}
		if ( '' !== $utm ) {
			foreach ( self::all() as $slug => $source ) {
				foreach ( $source['utm'] as $needle ) {
					if ( false !== strpos( $utm, $needle ) ) {
						return $slug;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Compact maps for the front-end script.
	 *
	 * @return array{hosts: array, utm: array}
	 */
	public static function for_script() {
		$hosts = array();
		$utm   = array();
		foreach ( self::all() as $slug => $source ) {
			foreach ( $source['hosts'] as $host ) {
				$hosts[ $host ] = $slug;
			}
			foreach ( $source['utm'] as $needle ) {
				$utm[ $needle ] = $slug;
			}
		}
		return array(
			'hosts' => $hosts,
			'utm'   => $utm,
		);
	}
}
