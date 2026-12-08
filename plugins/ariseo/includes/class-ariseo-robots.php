<?php
/**
 * robots.txt additions and llms.txt.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * robots.txt and llms.txt.
 */
class AriSEO_Robots {

	/**
	 * Crawlers that collect pages to train AI models. Each company documents that it follows
	 * robots.txt; Google-Extended and Applebot-Extended are tokens, not separate crawlers.
	 * Checked against the companies' own pages in October 2026.
	 */
	const AI_TRAINING = array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent' );

	/**
	 * Crawlers and fetchers that show or quote pages in AI answers and AI search.
	 * OpenAI and Perplexity say their user-triggered fetchers may not follow robots.txt.
	 */
	const AI_ANSWERS = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User' );

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_action( 'init', array( __CLASS__, 'rewrite_rules' ), 5 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve_llms' ), 1 );
	}

	/**
	 * Rewrite rule for /llms.txt.
	 */
	public static function rewrite_rules() {
		if ( ! AriSEO_Options::get( 'llms_enabled' ) || ! AriSEO_Compat::output_enabled() ) {
			return;
		}
		add_rewrite_rule( '^llms\.txt$', 'index.php?ariseo_llms=1', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'ariseo_llms';
		return $vars;
	}

	/**
	 * Add custom rules and the sitemap line to the virtual robots.txt.
	 *
	 * @param string $output Output.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		if ( ! $public || ! AriSEO_Compat::output_enabled() ) {
			return $output;
		}
		$output = self::content_signal( $output );
		$extra  = trim( str_replace( "\r", '', (string) AriSEO_Options::get( 'robots_extra' ) ) );
		if ( '' !== $extra ) {
			$output = rtrim( $output ) . "\n\n" . $extra . "\n";
		}
		$ai = self::ai_rules();
		if ( '' !== $ai ) {
			$output = rtrim( $output ) . "\n\n" . $ai;
		}
		if ( AriSEO_Sitemap::enabled() ) {
			// Core adds its own sitemap line only when core sitemaps are on; ours replaces it.
			$output = preg_replace( '/^Sitemap:.*wp-sitemap\.xml\s*$/mi', '', $output );
			$output = rtrim( $output ) . "\n\nSitemap: " . esc_url_raw( AriSEO_Sitemap::url( 'index' ) ) . "\n";
		}
		return $output;
	}

	/**
	 * Groups that keep AI crawlers out, from the two AI settings.
	 *
	 * @return string
	 */
	public static function ai_rules() {
		$groups = array();
		if ( ! AriSEO_Options::get( 'ai_training' ) ) {
			$groups[] = "# AI model training\n" . self::group( self::AI_TRAINING );
		}
		if ( ! AriSEO_Options::get( 'ai_answers' ) ) {
			$groups[] = "# AI answers and AI search\n" . self::group( self::AI_ANSWERS );
		}
		return implode( "\n", $groups );
	}

	/**
	 * One robots.txt group for several crawlers (RFC 9309 allows several User-agent lines).
	 *
	 * @param string[] $agents Product tokens.
	 * @return string
	 */
	private static function group( array $agents ) {
		$out = '';
		foreach ( $agents as $agent ) {
			$out .= 'User-agent: ' . $agent . "\n";
		}
		return $out . "Disallow: /\n";
	}

	/**
	 * The Content-Signal line (contentsignals.org) in the group for all crawlers.
	 *
	 * @param string $output robots.txt so far.
	 * @return string
	 */
	public static function content_signal( $output ) {
		if ( ! AriSEO_Options::get( 'ai_signals' ) ) {
			return $output;
		}
		$line = sprintf(
			'Content-Signal: search=yes, ai-input=%s, ai-train=%s',
			AriSEO_Options::get( 'ai_answers' ) ? 'yes' : 'no',
			AriSEO_Options::get( 'ai_training' ) ? 'yes' : 'no'
		);
		$note = "# Content signals: search = search engine results; ai-input = use in AI answers;\n# ai-train = training AI models. A \"no\" is an express reservation of rights under\n# Article 4 of EU Directive 2019/790.\n";
		if ( preg_match( '/^User-agent:\s*\*\s*$/mi', $output, $m, PREG_OFFSET_CAPTURE ) ) {
			$at = $m[0][1] + strlen( $m[0][0] );
			return $note . substr( $output, 0, $at ) . "\n" . $line . substr( $output, $at );
		}
		return $note . "User-agent: *\n" . $line . "\n\n" . ltrim( $output );
	}

	/**
	 * Whether a physical llms.txt file is served instead of AriSEO's.
	 *
	 * @return bool
	 */
	public static function physical_llms_exists() {
		return is_file( ABSPATH . 'llms.txt' );
	}

	/**
	 * Whether a physical robots.txt file hides the virtual one.
	 *
	 * @return bool
	 */
	public static function physical_robots_exists() {
		return file_exists( ABSPATH . 'robots.txt' );
	}

	/**
	 * Whether a robots.txt file on the server already points to the AriSEO sitemap.
	 *
	 * @param string|null $contents File contents, or null to read the file.
	 * @return bool|null Null when there is no file or it cannot be read.
	 */
	public static function physical_robots_lists_sitemap( $contents = null ) {
		if ( null === $contents ) {
			$file = ABSPATH . 'robots.txt';
			if ( ! is_readable( $file ) ) {
				return null;
			}
			$contents = file_get_contents( $file, false, null, 0, 512 * 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, size-capped.
			if ( false === $contents ) {
				return null;
			}
		}
		$want = strtolower( untrailingslashit( set_url_scheme( AriSEO_Sitemap::url( 'index' ), 'https' ) ) );
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $contents ) as $line ) {
			if ( preg_match( '/^\s*sitemap\s*:\s*(\S+)/i', $line, $m ) && strtolower( untrailingslashit( set_url_scheme( $m[1], 'https' ) ) ) === $want ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Serve /llms.txt.
	 *
	 * @param WP $wp Request.
	 */
	public static function serve_llms( $wp ) {
		if ( empty( $wp->query_vars['ariseo_llms'] ) ) {
			return;
		}
		if ( ! AriSEO_Options::get( 'llms_enabled' ) || ! AriSEO_Compat::output_enabled() || '0' === (string) get_option( 'blog_public' ) ) {
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex', true );
		}
		echo self::llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, tags stripped.
		exit;
	}

	/**
	 * Build llms.txt: a Markdown map of the site for AI assistants (llmstxt.org).
	 *
	 * @return string
	 */
	public static function llms_txt() {
		$version = (string) get_option( AriSEO_Sitemap::VERSION_OPTION, '0' );
		$key     = 'ariseo_llms_' . md5( $version . home_url() . ARISEO_VERSION );
		$cached  = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$clean = function ( $text ) {
			$text = html_entity_decode( wp_strip_all_tags( (string) $text, true ), ENT_QUOTES, 'UTF-8' );
			return trim( str_replace( array( '[', ']', "\n" ), array( '(', ')', ' ' ), $text ) );
		};

		$name  = $clean( get_bloginfo( 'name' ) );
		$intro = trim( (string) AriSEO_Options::get( 'llms_intro' ) );
		$intro = '' !== $intro ? $intro : $clean( get_bloginfo( 'description' ) );

		$out = '# ' . $name . "\n\n";
		if ( '' !== $intro ) {
			$out .= '> ' . str_replace( "\n", ' ', wp_strip_all_tags( $intro, true ) ) . "\n\n";
		}

		$sections = array();
		foreach ( AriSEO_Sitemap::post_types() as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$obj   = get_post_type_object( $type );
			$posts = get_posts(
				array(
					'post_type'        => $type,
					'post_status'      => 'publish',
					'posts_per_page'   => 'page' === $type ? 50 : 30,
					'orderby'          => 'page' === $type ? 'menu_order title' : 'date',
					'order'            => 'page' === $type ? 'ASC' : 'DESC',
					'has_password'     => false,
					'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- every language's pages, not only the current one.
					'lang'             => '',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small, cached list.
					'meta_query'       => array(
						'relation' => 'OR',
						array(
							'key'     => '_ariseo_noindex',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_ariseo_noindex',
							'value'   => '1',
							'compare' => '!=',
						),
					),
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$lines = array();
			foreach ( $posts as $post ) {
				$seo  = AriSEO_Context::for_post( $post );
				$line = '- [' . $clean( AriSEO_Vars::post_title( $post ) ) . '](' . esc_url_raw( $seo['url'] ) . ')';
				if ( '' !== $seo['desc'] ) {
					$line .= ': ' . $clean( $seo['desc'] );
				}
				$lines[] = $line;
			}
			$sections[] = '## ' . $clean( $obj ? $obj->labels->name : $type ) . "\n\n" . implode( "\n", $lines );
		}
		$out .= implode( "\n\n", $sections ) . "\n";
		if ( AriSEO_Sitemap::enabled() ) {
			$out .= "\n## " . __( 'Optional', 'ariseo' ) . "\n\n- [" . __( 'XML sitemap', 'ariseo' ) . '](' . esc_url_raw( AriSEO_Sitemap::url( 'index' ) ) . ")\n";
		}

		/**
		 * Filter the llms.txt content.
		 *
		 * @param string $out Markdown.
		 */
		$out = apply_filters( 'ariseo_llms_txt', $out );
		set_transient( $key, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}
}
