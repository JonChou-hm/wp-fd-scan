<?php
/**
 * AI crawlers: which ones your robots.txt lets in, optional blocks, and which ones fetched your llms.txt.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Crawler list, robots.txt rules added by this plugin, and a monthly count of AI crawler visits to llms.txt (kept on
 * this site only).
 */
class LLMs_Ledger_Crawlers {

	/**
	 * Option: robots.txt tokens this plugin blocks.
	 */
	const OPTION = 'llms_ledger_crawlers';

	/**
	 * Option: visits to llms.txt by AI crawlers, this month and last month.
	 */
	const VISITS = 'llms_ledger_bot_visits';

	/**
	 * Transient: the site's robots.txt as the public sees it (an hour).
	 */
	const ROBOTS = 'llms_ledger_robots';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'forget_robots' ) );
	}

	/**
	 * AI crawlers people ask about. "search" ones fetch pages so assistants can answer and cite you (blocking them
	 * keeps you out of those answers); "training" ones collect content to train models (blocking them is a fair choice).
	 * Same list as the LLMs Ledger AI readiness check.
	 *
	 * @return array<string,array{owner:string,kind:string,what:string}> Keyed by robots.txt token.
	 */
	public static function bots() {
		$bots = array(
			'OAI-SearchBot'      => array(
				'owner' => 'OpenAI',
				'kind'  => 'search',
				'what'  => __( 'ChatGPT search', 'llms-ledger' ),
			),
			'ChatGPT-User'       => array(
				'owner' => 'OpenAI',
				'kind'  => 'search',
				'what'  => __( 'ChatGPT, when someone asks it to open a page', 'llms-ledger' ),
			),
			'Claude-SearchBot'   => array(
				'owner' => 'Anthropic',
				'kind'  => 'search',
				'what'  => __( 'Claude search', 'llms-ledger' ),
			),
			'Claude-User'        => array(
				'owner' => 'Anthropic',
				'kind'  => 'search',
				'what'  => __( 'Claude, when someone asks it to open a page', 'llms-ledger' ),
			),
			'PerplexityBot'      => array(
				'owner' => 'Perplexity',
				'kind'  => 'search',
				'what'  => __( 'Perplexity search', 'llms-ledger' ),
			),
			'Perplexity-User'    => array(
				'owner' => 'Perplexity',
				'kind'  => 'search',
				'what'  => __( 'Perplexity, when someone asks it to open a page', 'llms-ledger' ),
			),
			'GPTBot'             => array(
				'owner' => 'OpenAI',
				'kind'  => 'training',
				'what'  => __( 'Training OpenAI\'s models', 'llms-ledger' ),
			),
			'ClaudeBot'          => array(
				'owner' => 'Anthropic',
				'kind'  => 'training',
				'what'  => __( 'Training Anthropic\'s models', 'llms-ledger' ),
			),
			'Google-Extended'    => array(
				'owner' => 'Google',
				'kind'  => 'training',
				'what'  => __( 'Training Gemini (doesn\'t affect Google Search)', 'llms-ledger' ),
			),
			'Applebot-Extended'  => array(
				'owner' => 'Apple',
				'kind'  => 'training',
				'what'  => __( 'Training Apple\'s models (doesn\'t affect Siri or Spotlight)', 'llms-ledger' ),
			),
			'CCBot'              => array(
				'owner' => 'Common Crawl',
				'kind'  => 'training',
				'what'  => __( 'An open web archive many AI models are trained on', 'llms-ledger' ),
			),
			'meta-externalagent' => array(
				'owner' => 'Meta',
				'kind'  => 'training',
				'what'  => __( 'Training Meta\'s models', 'llms-ledger' ),
			),
		);
		/**
		 * Filters the AI crawlers listed on the AI crawlers screen.
		 *
		 * @param array $bots Keyed by robots.txt token: owner, kind ("search" or "training"), what.
		 */
		return (array) apply_filters( 'llms_ledger_ai_bots', $bots );
	}

	/**
	 * Crawlers counted when they fetch llms.txt: user-agent fragment => display name. Includes regular search
	 * engines, since they also read llms.txt.
	 *
	 * @return array<string,string>
	 */
	public static function visit_agents() {
		return array(
			'gptbot'             => 'GPTBot (OpenAI)',
			'oai-searchbot'      => 'OAI-SearchBot (OpenAI)',
			'chatgpt-user'       => 'ChatGPT-User (OpenAI)',
			'claudebot'          => 'ClaudeBot (Anthropic)',
			'claude-searchbot'   => 'Claude-SearchBot (Anthropic)',
			'claude-user'        => 'Claude-User (Anthropic)',
			'anthropic-ai'       => 'anthropic-ai (Anthropic)',
			'perplexitybot'      => 'PerplexityBot',
			'perplexity-user'    => 'Perplexity-User',
			'google-extended'    => 'Google-Extended',
			'googleother'        => 'GoogleOther',
			'googlebot'          => 'Googlebot',
			'bingbot'            => 'Bingbot (Microsoft)',
			'applebot'           => 'Applebot (Apple)',
			'amazonbot'          => 'Amazonbot',
			'ccbot'              => 'CCBot (Common Crawl)',
			'meta-externalagent' => 'Meta',
			'bytespider'         => 'Bytespider (ByteDance)',
			'duckassistbot'      => 'DuckAssistBot (DuckDuckGo)',
			'mistralai-user'     => 'MistralAI-User',
			'cohere-ai'          => 'Cohere',
			'llmsledger'         => 'LLMs Ledger',
		);
	}

	/**
	 * Tokens this plugin blocks.
	 *
	 * @return string[]
	 */
	public static function blocked() {
		$saved = get_option( self::OPTION, array() );
		$list  = is_array( $saved ) && isset( $saved['blocked'] ) && is_array( $saved['blocked'] ) ? $saved['blocked'] : array();
		return array_values( array_intersect( array_keys( self::bots() ), $list ) );
	}

	/**
	 * Saves the blocked list (only known tokens).
	 *
	 * @param string[] $tokens Tokens to block.
	 */
	public static function save_blocked( array $tokens ) {
		$tokens = array_values( array_intersect( array_keys( self::bots() ), array_map( 'strval', $tokens ) ) );
		update_option( self::OPTION, array( 'blocked' => $tokens ), false );
		self::forget_robots();
	}

	/**
	 * Adds the blocks to WordPress's own robots.txt. (A real robots.txt file in the site's main folder is sent by the
	 * web server instead, and this has no effect there; the AI crawlers screen says so.)
	 *
	 * @param string $output Robots.txt.
	 * @param bool   $is_public Whether the site asks to be indexed.
	 * @return string
	 */
	public static function robots_txt( $output, $is_public ) {
		$blocked = self::blocked();
		if ( ! $is_public || ! $blocked ) {
			return $output;
		}
		$output = rtrim( (string) $output ) . "\n\n# AI crawlers blocked in LLMs Ledger > AI crawlers\n";
		foreach ( $blocked as $token ) {
			$output .= "User-agent: {$token}\nDisallow: /\n\n";
		}
		return $output;
	}

	/**
	 * True when the site has a real robots.txt file, which WordPress's rules (and this plugin's) can't change.
	 *
	 * @return bool
	 */
	public static function has_physical_robots() {
		return file_exists( trailingslashit( ABSPATH ) . 'robots.txt' );
	}

	/**
	 * The site's robots.txt as the public sees it: null when it couldn't be read. Kept for an hour.
	 *
	 * @param bool $fetch Ask the site now if there's no copy (false: only the kept copy).
	 * @return string|null
	 */
	public static function robots( $fetch = true ) {
		$cached = get_transient( self::ROBOTS );
		if ( is_array( $cached ) ) {
			return $cached['ok'] ? (string) $cached['text'] : null;
		}
		if ( ! $fetch ) {
			return null;
		}
		$root     = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) . '://' . wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$port     = wp_parse_url( home_url( '/' ), PHP_URL_PORT );
		$response = wp_remote_get(
			$root . ( $port ? ':' . $port : '' ) . '/robots.txt',
			array(
				'timeout'     => 5,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			)
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		// No robots.txt (404) means everything is allowed.
		$ok   = 200 === $code || 404 === $code;
		$text = 200 === $code ? (string) wp_remote_retrieve_body( $response ) : '';
		set_transient(
			self::ROBOTS,
			array(
				'ok'   => $ok,
				'text' => substr( $text, 0, 100000 ),
			),
			$ok ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS
		);
		return $ok ? $text : null;
	}

	/**
	 * Forgets the kept robots.txt (after changing the blocks).
	 */
	public static function forget_robots() {
		delete_transient( self::ROBOTS );
	}

	/**
	 * Whether robots.txt lets a crawler read a path: the most specific matching group, then the longest matching
	 * rule, Allow winning ties. The same rules as the LLMs Ledger readiness check.
	 *
	 * @param string $robots Robots.txt text.
	 * @param string $token  User-agent token.
	 * @param string $path   Path.
	 * @return bool
	 */
	public static function is_allowed( $robots, $token, $path = '/' ) {
		if ( '' === trim( (string) $robots ) ) {
			return true;
		}
		$groups     = array();
		$current    = -1;
		$last_agent = false;
		foreach ( preg_split( '/\r\n|\n|\r/', (string) $robots ) as $raw ) {
			$parts = explode( '#', $raw, 2 );
			$line  = trim( $parts[0] );
			$colon = strpos( $line, ':' );
			if ( false === $colon || 0 === $colon ) {
				continue;
			}
			$key   = strtolower( trim( substr( $line, 0, $colon ) ) );
			$value = trim( substr( $line, $colon + 1 ) );
			if ( 'user-agent' === $key ) {
				if ( $current < 0 || ! $last_agent ) {
					$groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
					$current  = count( $groups ) - 1;
				}
				$groups[ $current ]['agents'][] = strtolower( $value );
				$last_agent                     = true;
			} elseif ( ( 'disallow' === $key || 'allow' === $key ) && $current >= 0 ) {
				$groups[ $current ]['rules'][] = array( 'allow' === $key, $value );
				$last_agent                    = false;
			} else {
				$last_agent = false;
			}
		}

		$token = strtolower( $token );
		$group = null;
		foreach ( $groups as $g ) {
			foreach ( $g['agents'] as $a ) {
				if ( '*' !== $a && '' !== $a && false !== strpos( $token, $a ) ) {
					$group = $g;
					break 2;
				}
			}
		}
		if ( null === $group ) {
			foreach ( $groups as $g ) {
				if ( in_array( '*', $g['agents'], true ) ) {
					$group = $g;
					break;
				}
			}
		}
		if ( null === $group ) {
			return true;
		}
		$best = null;
		foreach ( $group['rules'] as $rule ) {
			list( $allow, $value ) = $rule;
			if ( '' === $value ) {
				continue;
			}
			$prefix = str_replace( '*', '', rtrim( $value, '$' ) );
			if ( 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			$len = strlen( $value );
			if ( null === $best || $len > $best[1] || ( $len === $best[1] && $allow ) ) {
				$best = array( $allow, $len );
			}
		}
		return null === $best ? true : $best[0];
	}

	/**
	 * Each crawler's access: "allowed", "blocked_here" (by this plugin), "blocked" (by the robots.txt from elsewhere)
	 * or "unknown" (robots.txt couldn't be read).
	 *
	 * @param bool $fetch Read robots.txt now if there's no kept copy.
	 * @return array<string,string>
	 */
	public static function access( $fetch = true ) {
		$robots  = self::robots( $fetch );
		$blocked = self::blocked();
		$out     = array();
		foreach ( array_keys( self::bots() ) as $token ) {
			if ( null === $robots ) {
				$out[ $token ] = in_array( $token, $blocked, true ) && ! self::has_physical_robots() ? 'blocked_here' : 'unknown';
			} elseif ( ! self::is_allowed( $robots, $token ) ) {
				$out[ $token ] = in_array( $token, $blocked, true ) ? 'blocked_here' : 'blocked';
			} else {
				$out[ $token ] = 'allowed';
			}
		}
		return $out;
	}

	/**
	 * Counts a visit to llms.txt by a known crawler. Stored on this site only; nothing is sent anywhere.
	 * Visits answered by a page cache or CDN never reach WordPress, so counts are a minimum.
	 */
	public static function count_visit() {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return;
		}
		$agent = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) );
		$name  = '';
		foreach ( self::visit_agents() as $fragment => $label ) {
			if ( false !== strpos( $agent, $fragment ) ) {
				$name = $label;
				break;
			}
		}
		if ( '' === $name ) {
			return;
		}
		$visits = self::visits();
		if ( ! isset( $visits['this'][ $name ] ) ) {
			$visits['this'][ $name ] = 0;
		}
		++$visits['this'][ $name ];
		$visits['last'][ $name ] = time();
		update_option( self::VISITS, $visits, false );
	}

	/**
	 * Visit counts: "month" (Y-m), "this" (name => count), "previous" (last month's), "last" (name => timestamp).
	 *
	 * @return array
	 */
	public static function visits() {
		$month  = gmdate( 'Y-m' );
		$saved  = get_option( self::VISITS, array() );
		$visits = wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'month'    => $month,
				'this'     => array(),
				'previous' => array(),
				'last'     => array(),
			)
		);
		if ( $visits['month'] !== $month ) {
			$was_last_month     = gmdate( 'Y-m', strtotime( 'first day of last month' ) ) === $visits['month'];
			$visits['previous'] = $was_last_month ? (array) $visits['this'] : array();
			$visits['this']     = array();
			$visits['month']    = $month;
		}
		arsort( $visits['this'] );
		return $visits;
	}
}
