<?php
/**
 * Known bot registry and user-agent classification.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bot registry.
 */
class CrawlBrake_Bots {

	/**
	 * Bot categories with labels and descriptions.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'search'      => array(
				'label' => __( 'Search engines', 'crawlbrake' ),
				'desc'  => __( 'Googlebot, Bingbot, Applebot… Needed for SEO. Keep on "expensive URLs only".', 'crawlbrake' ),
			),
			'ai_search'   => array(
				'label' => __( 'AI search & assistants', 'crawlbrake' ),
				'desc'  => __( 'Fetch pages live when someone asks ChatGPT, Claude or Perplexity a question. They can send you visitors.', 'crawlbrake' ),
			),
			'ai_training' => array(
				'label' => __( 'AI training crawlers', 'crawlbrake' ),
				'desc'  => __( 'Collect content to train models (GPTBot, ClaudeBot, CCBot, Bytespider, Meta). Rarely send traffic back.', 'crawlbrake' ),
			),
			'seo'         => array(
				'label' => __( 'SEO tool crawlers', 'crawlbrake' ),
				'desc'  => __( 'Ahrefs, Semrush, Majestic and similar. Useful only if you use those tools.', 'crawlbrake' ),
			),
			'other'       => array(
				'label' => __( 'Link previews & other known bots', 'crawlbrake' ),
				'desc'  => __( 'Facebook, Slack, LinkedIn, WhatsApp link previews, feed readers.', 'crawlbrake' ),
			),
			'unknown'     => array(
				'label' => __( 'Unidentified bots & scripts', 'crawlbrake' ),
				'desc'  => __( 'Anything that calls itself a bot/crawler/spider, plus scripting clients (curl, python-requests, Go).', 'crawlbrake' ),
			),
		);
	}

	/**
	 * Known bots. Order matters: more specific tokens first.
	 *
	 * Each: token (case-insensitive substring of UA) => [ name, category, robots token, rDNS suffixes ].
	 *
	 * @return array
	 */
	public static function registry() {
		$bots = array(
			// AI search / user-triggered fetchers (check before generic tokens).
			'OAI-SearchBot'        => array( 'OpenAI SearchBot', 'ai_search', 'OAI-SearchBot', array() ),
			'ChatGPT-User'         => array( 'ChatGPT User', 'ai_search', 'ChatGPT-User', array() ),
			'Claude-SearchBot'     => array( 'Claude SearchBot', 'ai_search', 'Claude-SearchBot', array() ),
			'Claude-User'          => array( 'Claude User', 'ai_search', 'Claude-User', array() ),
			'Perplexity-User'      => array( 'Perplexity User', 'ai_search', 'Perplexity-User', array() ),
			'PerplexityBot'        => array( 'PerplexityBot', 'ai_search', 'PerplexityBot', array() ),
			'MistralAI-User'       => array( 'MistralAI User', 'ai_search', 'MistralAI-User', array() ),
			'DuckAssistBot'        => array( 'DuckAssistBot', 'ai_search', 'DuckAssistBot', array() ),
			'meta-externalfetcher' => array( 'Meta AI Fetcher', 'ai_search', 'meta-externalfetcher', array() ),
			'YouBot'               => array( 'You.com', 'ai_search', 'YouBot', array() ),

			// AI training crawlers.
			'GPTBot'               => array( 'GPTBot (OpenAI)', 'ai_training', 'GPTBot', array() ),
			'ClaudeBot'            => array( 'ClaudeBot (Anthropic)', 'ai_training', 'ClaudeBot', array() ),
			'anthropic-ai'         => array( 'Anthropic AI', 'ai_training', 'anthropic-ai', array() ),
			'CCBot'                => array( 'Common Crawl', 'ai_training', 'CCBot', array() ),
			'Bytespider'           => array( 'Bytespider (ByteDance)', 'ai_training', 'Bytespider', array() ),
			'meta-externalagent'   => array( 'Meta AI Crawler', 'ai_training', 'meta-externalagent', array() ),
			'Amazonbot'            => array( 'Amazonbot', 'ai_training', 'Amazonbot', array() ),
			'Google-CloudVertexBot' => array( 'Google Vertex AI', 'ai_training', 'Google-CloudVertexBot', array() ),
			'cohere-ai'            => array( 'Cohere', 'ai_training', 'cohere-ai', array() ),
			'cohere-training'      => array( 'Cohere Training', 'ai_training', 'cohere-training-data-crawler', array() ),
			'Diffbot'              => array( 'Diffbot', 'ai_training', 'Diffbot', array() ),
			'ImagesiftBot'         => array( 'ImagesiftBot', 'ai_training', 'ImagesiftBot', array() ),
			'Omgilibot'            => array( 'Omgili', 'ai_training', 'omgili', array() ),
			'Timpibot'             => array( 'Timpibot', 'ai_training', 'Timpibot', array() ),
			'AI2Bot'               => array( 'AI2Bot', 'ai_training', 'AI2Bot', array() ),
			'PanguBot'             => array( 'PanguBot (Huawei)', 'ai_training', 'PanguBot', array() ),
			'Kangaroo Bot'         => array( 'Kangaroo Bot', 'ai_training', 'Kangaroo Bot', array() ),
			'FriendlyCrawler'      => array( 'FriendlyCrawler', 'ai_training', 'FriendlyCrawler', array() ),

			// Search engines (verifiable by reverse DNS).
			'Googlebot'            => array( 'Googlebot', 'search', '', array( '.googlebot.com', '.google.com' ) ),
			'Google-InspectionTool' => array( 'Google Inspection Tool', 'search', '', array( '.googlebot.com', '.google.com' ) ),
			'GoogleOther'          => array( 'GoogleOther', 'search', '', array( '.googlebot.com', '.google.com' ) ),
			'AdsBot-Google'        => array( 'Google AdsBot', 'search', '', array( '.googlebot.com', '.google.com' ) ),
			'Storebot-Google'      => array( 'Google StoreBot', 'search', '', array( '.googlebot.com', '.google.com' ) ),
			'bingbot'              => array( 'Bingbot', 'search', '', array( '.search.msn.com' ) ),
			'Applebot'             => array( 'Applebot', 'search', '', array( '.applebot.apple.com' ) ),
			'DuckDuckBot'          => array( 'DuckDuckBot', 'search', '', array() ),
			'YandexBot'            => array( 'YandexBot', 'search', '', array( '.yandex.ru', '.yandex.net', '.yandex.com' ) ),
			'Baiduspider'          => array( 'Baiduspider', 'search', '', array( '.baidu.com', '.baidu.jp' ) ),
			'Slurp'                => array( 'Yahoo Slurp', 'search', '', array( '.crawl.yahoo.net' ) ),
			'PetalBot'             => array( 'PetalBot', 'search', '', array( '.petalsearch.com' ) ),
			'SeznamBot'            => array( 'SeznamBot', 'search', '', array() ),
			'Qwantbot'             => array( 'Qwantbot', 'search', '', array() ),

			// SEO tools.
			'AhrefsBot'            => array( 'AhrefsBot', 'seo', 'AhrefsBot', array() ),
			'AhrefsSiteAudit'      => array( 'Ahrefs Site Audit', 'seo', 'AhrefsSiteAudit', array() ),
			'SemrushBot'           => array( 'SemrushBot', 'seo', 'SemrushBot', array() ),
			'SiteAuditBot'         => array( 'Semrush Site Audit', 'seo', 'SiteAuditBot', array() ),
			'MJ12bot'              => array( 'Majestic', 'seo', 'MJ12bot', array() ),
			'DotBot'               => array( 'Moz DotBot', 'seo', 'DotBot', array() ),
			'rogerbot'             => array( 'Moz Rogerbot', 'seo', 'rogerbot', array() ),
			'BLEXBot'              => array( 'BLEXBot', 'seo', 'BLEXBot', array() ),
			'DataForSeoBot'        => array( 'DataForSEO', 'seo', 'DataForSeoBot', array() ),
			'Barkrowler'           => array( 'Barkrowler', 'seo', 'Barkrowler', array() ),
			'SeekportBot'          => array( 'SeekportBot', 'seo', 'SeekportBot', array() ),
			'serpstatbot'          => array( 'Serpstat', 'seo', 'serpstatbot', array() ),
			'Screaming Frog'       => array( 'Screaming Frog', 'seo', 'Screaming Frog SEO Spider', array() ),

			// Link previews & misc.
			'facebookexternalhit'  => array( 'Facebook preview', 'other', '', array() ),
			'Twitterbot'           => array( 'X / Twitter preview', 'other', '', array() ),
			'LinkedInBot'          => array( 'LinkedIn preview', 'other', '', array() ),
			'Slackbot'             => array( 'Slack preview', 'other', '', array() ),
			'Discordbot'           => array( 'Discord preview', 'other', '', array() ),
			'WhatsApp'             => array( 'WhatsApp preview', 'other', '', array() ),
			'TelegramBot'          => array( 'Telegram preview', 'other', '', array() ),
			'Pinterestbot'         => array( 'Pinterest', 'other', '', array() ),
			'Feedly'               => array( 'Feedly', 'other', '', array() ),
			'UptimeRobot'          => array( 'UptimeRobot', 'other', '', array() ),
		);

		/**
		 * Filter the bot registry.
		 *
		 * @param array $bots Registry.
		 */
		return apply_filters( 'crawlbrake_bot_registry', $bots );
	}

	/**
	 * Classify a user agent.
	 *
	 * @param string $ua User agent.
	 * @return array|null [ key, name, category, rdns ] or null for (likely) humans.
	 */
	public static function classify( $ua ) {
		$ua = (string) $ua;

		if ( '' === trim( $ua ) ) {
			return array(
				'key'      => 'empty-ua',
				'name'     => 'Empty user agent', // Not translated: runs before init.
				'category' => 'unknown',
				'rdns'     => array(),
			);
		}

		foreach ( self::registry() as $token => $bot ) {
			if ( false !== stripos( $ua, $token ) ) {
				return array(
					'key'      => sanitize_key( $token ),
					'name'     => $bot[0],
					'category' => $bot[1],
					'rdns'     => $bot[3],
				);
			}
		}

		// Scripting / HTTP libraries and headless browsers.
		if ( preg_match( '~(python-requests|python-urllib|aiohttp|httpx|curl/|wget/|go-http-client|java/|okhttp|libwww-perl|headlesschrome|phantomjs|scrapy|node-fetch|axios/)~i', $ua, $m ) ) {
			return self::generic( $m[1] );
		}

		// Self-declared bots. Real browsers on phones such as "CUBOT" contain
		// "bot" too, so only trust the word when the UA doesn't look like a
		// normal browser, or carries the usual bot markers.
		if ( preg_match( '~(bot|crawler|spider|scraper)\b~i', $ua, $m ) ) {
			$browser_like = 0 === stripos( $ua, 'Mozilla/' );
			$bot_markers  = (bool) preg_match( '~(compatible;|\+?https?://|@)~i', $ua );
			if ( ! $browser_like || $bot_markers ) {
				return self::generic( $m[1] );
			}
		}

		return null;
	}

	/**
	 * Build a generic classification.
	 *
	 * @param string $token Matched token.
	 * @return array
	 */
	private static function generic( $token ) {
		$token = trim( strtolower( $token ), '/\\' );
		return array(
			'key'      => 'generic-' . sanitize_key( $token ),
			'name'     => 'Unidentified (' . $token . ')', // Not translated: runs before init.
			'category' => 'unknown',
			'rdns'     => array(),
		);
	}

	/**
	 * Robots.txt user-agent tokens for AI training crawlers.
	 *
	 * @return string[]
	 */
	public static function training_robot_tokens() {
		$tokens = array( 'Google-Extended', 'Applebot-Extended' ); // Robots-only opt-out tokens.
		foreach ( self::registry() as $bot ) {
			if ( 'ai_training' === $bot[1] && $bot[2] ) {
				$tokens[] = $bot[2];
			}
		}
		return array_values( array_unique( $tokens ) );
	}

	/**
	 * Robots tokens for a category.
	 *
	 * @param string $category Category.
	 * @return string[]
	 */
	public static function robot_tokens_for( $category ) {
		if ( 'ai_training' === $category ) {
			return self::training_robot_tokens();
		}
		$tokens = array();
		foreach ( self::registry() as $bot ) {
			if ( $category === $bot[1] && $bot[2] ) {
				$tokens[] = $bot[2];
			}
		}
		return array_values( array_unique( $tokens ) );
	}
}
