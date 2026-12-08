<?php
/**
 * Registry of known AI crawlers.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Known AI crawlers and helpers for matching user agents.
 */
class BAKEN_Bots {

	const PURPOSE_TRAINING = 'training';
	const PURPOSE_SEARCH   = 'search';
	const PURPOSE_USER     = 'user';

	/**
	 * All known bots keyed by slug.
	 *
	 * Keys: token (robots.txt user-agent and UA substring), operator, purpose,
	 * robots_only (token is only honoured in robots.txt and never appears in a UA).
	 *
	 * @return array
	 */
	public static function all() {
		$bots = array(
			'gptbot'               => array(
				'token'    => 'GPTBot',
				'operator' => 'OpenAI',
				'purpose'  => self::PURPOSE_TRAINING,
			),
			'oai-searchbot'        => array(
				'token'    => 'OAI-SearchBot',
				'operator' => 'OpenAI',
				'purpose'  => self::PURPOSE_SEARCH,
			),
			'chatgpt-user'         => array(
				'token'    => 'ChatGPT-User',
				'operator' => 'OpenAI',
				'purpose'  => self::PURPOSE_USER,
			),
			'claudebot'            => array(
				'token'    => 'ClaudeBot',
				'operator' => 'Anthropic',
				'purpose'  => self::PURPOSE_TRAINING,
			),
			'claude-searchbot'     => array(
				'token'    => 'Claude-SearchBot',
				'operator' => 'Anthropic',
				'purpose'  => self::PURPOSE_SEARCH,
			),
			'claude-user'          => array(
				'token'    => 'Claude-User',
				'operator' => 'Anthropic',
				'purpose'  => self::PURPOSE_USER,
			),
			'perplexitybot'        => array(
				'token'    => 'PerplexityBot',
				'operator' => 'Perplexity',
				'purpose'  => self::PURPOSE_SEARCH,
			),
			'perplexity-user'      => array(
				'token'    => 'Perplexity-User',
				'operator' => 'Perplexity',
				'purpose'  => self::PURPOSE_USER,
			),
			'google-extended'      => array(
				'token'       => 'Google-Extended',
				'operator'    => 'Google',
				'purpose'     => self::PURPOSE_TRAINING,
				'robots_only' => true,
			),
			'applebot-extended'    => array(
				'token'       => 'Applebot-Extended',
				'operator'    => 'Apple',
				'purpose'     => self::PURPOSE_TRAINING,
				'robots_only' => true,
			),
			// Yandex reads pages with YandexBot; these tokens only decide whether
			// they may appear in answers of Alice and quick YandexGPT answers.
			// They ignore "User-agent: *" rules, so each needs its own group.
			'yandexadditional'     => array(
				'token'       => 'YandexAdditional',
				'operator'    => 'Yandex',
				'purpose'     => self::PURPOSE_SEARCH,
				'robots_only' => true,
			),
			'yandexadditionalbot'  => array(
				'token'       => 'YandexAdditionalBot',
				'operator'    => 'Yandex',
				'purpose'     => self::PURPOSE_SEARCH,
				'robots_only' => true,
			),
			'meta-externalagent'   => array(
				'token'    => 'meta-externalagent',
				'operator' => 'Meta',
				'purpose'  => self::PURPOSE_TRAINING,
			),
			'meta-externalfetcher' => array(
				'token'    => 'meta-externalfetcher',
				'operator' => 'Meta',
				'purpose'  => self::PURPOSE_USER,
			),
			'amazonbot'            => array(
				'token'    => 'Amazonbot',
				'operator' => 'Amazon',
				'purpose'  => self::PURPOSE_SEARCH,
			),
			'duckassistbot'        => array(
				'token'    => 'DuckAssistBot',
				'operator' => 'DuckDuckGo',
				'purpose'  => self::PURPOSE_SEARCH,
			),
			'mistralai-user'       => array(
				'token'    => 'MistralAI-User',
				'operator' => 'Mistral',
				'purpose'  => self::PURPOSE_USER,
			),
			'ccbot'                => array(
				'token'    => 'CCBot',
				'operator' => 'Common Crawl',
				'purpose'  => self::PURPOSE_TRAINING,
			),
			'bytespider'           => array(
				'token'    => 'Bytespider',
				'operator' => 'ByteDance',
				'purpose'  => self::PURPOSE_TRAINING,
			),
			'cohere-ai'            => array(
				'token'    => 'cohere-ai',
				'operator' => 'Cohere',
				'purpose'  => self::PURPOSE_TRAINING,
			),
			'diffbot'              => array(
				'token'    => 'Diffbot',
				'operator' => 'Diffbot',
				'purpose'  => self::PURPOSE_TRAINING,
			),
		);

		foreach ( $bots as $slug => $bot ) {
			$bots[ $slug ] = wp_parse_args( $bot, array( 'robots_only' => false ) );
		}

		/**
		 * Filter the list of known AI crawlers.
		 *
		 * @param array $bots Bots keyed by slug.
		 */
		return apply_filters( 'baken_bots', $bots );
	}

	/**
	 * Bots that fetch a page while a person waits for an answer.
	 *
	 * @return string[] Slugs.
	 */
	public static function user_bots() {
		return array_keys(
			array_filter(
				self::all(),
				function ( $b ) {
					return self::PURPOSE_USER === $b['purpose'];
				}
			)
		);
	}

	/**
	 * The assistant behind a bot that fetches pages for people, as a referral source slug.
	 *
	 * @param string $slug Bot slug.
	 * @return string Source slug (see BAKEN_Sources) or the bot slug.
	 */
	public static function source_of( $slug ) {
		$map = array(
			'chatgpt-user'         => 'chatgpt',
			'claude-user'          => 'claude',
			'perplexity-user'      => 'perplexity',
			'meta-externalfetcher' => 'meta-ai',
			'mistralai-user'       => 'mistral',
			'duckassistbot'        => 'duck-ai',
		);
		return $map[ $slug ] ?? $slug;
	}

	/**
	 * Human label for a purpose.
	 *
	 * @param string $purpose Purpose key.
	 * @return string
	 */
	public static function purpose_label( $purpose ) {
		switch ( $purpose ) {
			case self::PURPOSE_TRAINING:
				return __( 'Model training', 'baken' );
			case self::PURPOSE_SEARCH:
				return __( 'AI search index', 'baken' );
			case self::PURPOSE_USER:
				return __( 'Live fetch for a user', 'baken' );
		}
		return $purpose;
	}

	/**
	 * Find which known bot (if any) a user agent string belongs to.
	 *
	 * @param string $user_agent Raw user agent.
	 * @return string|null Bot slug.
	 */
	public static function match( $user_agent ) {
		if ( '' === $user_agent ) {
			return null;
		}
		$ua = strtolower( $user_agent );
		foreach ( self::all() as $slug => $bot ) {
			if ( $bot['robots_only'] ) {
				continue;
			}
			if ( false !== strpos( $ua, strtolower( $bot['token'] ) ) ) {
				return $slug;
			}
		}
		return null;
	}

	/**
	 * Bot slug for the current request, cached.
	 *
	 * @return string|null
	 */
	public static function current() {
		static $slug = false;
		if ( false === $slug ) {
			$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$slug = self::match( $ua );
		}
		return $slug;
	}

	/**
	 * Is the bot blocked in settings?
	 *
	 * @param string $slug Bot slug.
	 * @return bool
	 */
	public static function is_blocked( $slug ) {
		return in_array( $slug, (array) BAKEN_Settings::get( 'blocked_bots' ), true );
	}
}
