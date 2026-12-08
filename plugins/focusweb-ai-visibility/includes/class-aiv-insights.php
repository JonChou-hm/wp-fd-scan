<?php
/**
 * AI Insights Export: two Markdown files for feeding an external AI agent
 * (ChatGPT, Claude, Gemini) — a comprehensive data-log file (per-page
 * content/schema status, real questions asked, and a full per-visit AI bot
 * fetch history, not just aggregated counts) and a separate instructions
 * file with the analysis prompt. The plugin never calls an AI API itself;
 * this only produces files for the site owner to hand to their own tool.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Insights {

	/**
	 * Build the comprehensive data-log Markdown file.
	 *
	 * @param string             $scope    'top_bots' | 'recent' | 'all'.
	 * @param int                $param    For 'top_bots': max pages. For 'recent': days back. Ignored for 'all'.
	 * @param array<string,bool> $sections Which categories to include: 'questions', 'schema', 'visits'.
	 * @return string Markdown.
	 */
	public static function build_data_log( $scope, $param, $sections ) {
		$items      = self::get_items_for_scope( $scope, $param, $sections );
		$log_window = self::log_window();

		$md = self::data_header( $scope, $param, count( $items ), $log_window, $sections );
		if ( ! empty( $sections['questions'] ) ) {
			$md .= self::section_questions( $log_window );
		}
		$md .= self::section_pages( $items, $log_window, $sections );

		return $md;
	}

	/**
	 * Build the instructions-only Markdown file (the analysis prompt),
	 * kept separate so it can be pasted alongside — or ahead of — the data
	 * log without re-reading a mixed file.
	 *
	 * @param string             $scope    'top_bots' | 'recent' | 'all'.
	 * @param int                $param    Scope parameter (see build_data_log()).
	 * @param array<string,bool> $sections Which categories the accompanying data log includes.
	 * @return string Markdown.
	 */
	public static function build_instructions( $scope, $param, $sections ) {
		$log_window = self::log_window();
		$domain     = home_url( '/' );
		$included   = array();
		if ( ! empty( $sections['questions'] ) ) {
			$included[] = 'real questions asked by AI agents';
		}
		if ( ! empty( $sections['schema'] ) ) {
			$included[] = 'per-page schema status';
		}
		if ( ! empty( $sections['visits'] ) ) {
			$included[] = 'a full per-visit AI bot fetch log (every individual crawl, with timestamps)';
		}
		$included_str = empty( $included ) ? 'basic page info only (URL, type, description)' : implode( '; ', $included );

		$lines = array(
			'# AI Visibility — Analysis Instructions',
			'',
			'- **Domain:** ' . $domain,
			'- **Data window:** ' . $log_window['start'] . ' to ' . $log_window['end'],
			'- **Page scope:** ' . self::scope_label( $scope, $param ),
			'- **Accompanying data-log file includes:** ' . $included_str,
			'',
			'---',
			'',
			'## Instructions for the AI Assistant',
			'',
			'You are analyzing structured data exported from the WordPress site **' . $domain . '**, provided in a separate accompanying data-log file, to help the site owner improve how AI systems (ChatGPT, Gemini, Perplexity, Claude, and AI-powered search) discover, understand, and cite their content. The data covers **' . $log_window['start'] . ' to ' . $log_window['end'] . '**.',
			'',
			'Using the data in the accompanying file, please provide:',
			'1. **Content gaps** — from "Real Questions Asked by AI Agents" (if included), identify topics visitors\' AI assistants are asking about that this site\'s content doesn\'t clearly answer. Suggest specific new pages, sections, or FAQ entries.',
			'2. **Schema fixes** — for any page listed with missing or invalid schema, explain the fix needed in plain language.',
			'3. **FAQ opportunities** — this site has no FAQPage schema. Recommend up to 5 FAQ entries based on real questions asked (if included), and note that FAQ schema helps answers surface directly in AI-generated responses.',
			'4. **Crawl gaps** — pages with zero or low AI bot fetches may be poorly linked, missing from llms.txt, or simply new; suggest why and how to fix it (internal linking, sitemap, llms.txt). If the full per-visit log is included, look for patterns (which bots, how recent, how frequent).',
			'5. Prioritize the 5 most impactful changes first.',
			'',
			'The data file referenced above includes: ' . $included_str . '. Base all recommendations on that data — do not invent data not present there.',
			'',
		);

		return implode( "\n", $lines );
	}

	/**
	 * Days-window used for all activity data (questions, bot fetches).
	 *
	 * @return array{start:string,end:string}
	 */
	private static function log_window() {
		return array(
			'start' => gmdate( 'Y-m-d', time() - FOCUAIVI_FREE_LOG_RETENTION_DAYS * DAY_IN_SECONDS ),
			'end'   => gmdate( 'Y-m-d' ),
		);
	}

	/**
	 * Human-readable label for a scope + param pair.
	 *
	 * @param string $scope 'top_bots' | 'recent' | 'all'.
	 * @param int    $param Scope parameter.
	 * @return string
	 */
	private static function scope_label( $scope, $param ) {
		$labels = array(
			'top_bots' => sprintf( 'top %d pages by AI bot activity', (int) $param ),
			'recent'   => sprintf( 'pages modified in the last %d days', (int) $param ),
			'all'      => 'all published content',
		);
		return isset( $labels[ $scope ] ) ? $labels[ $scope ] : 'all published content';
	}

	/**
	 * Posts/pages in scope, each with schema status and AI bot fetch data.
	 * The full per-visit log is only fetched when the 'visits' section is
	 * requested — it's the expensive part on high-traffic pages.
	 *
	 * @param string             $scope    'top_bots' | 'recent' | 'all'.
	 * @param int                $param    Scope parameter (see build_data_log()).
	 * @param array<string,bool> $sections Which categories to include.
	 * @return array[]
	 */
	private static function get_items_for_scope( $scope, $param, $sections ) {
		$args = array(
			'post_type'   => apply_filters( 'focuaivi_schema_editor_post_types', array( 'post', 'page' ) ),
			'post_status' => 'publish',
			'numberposts' => -1,
		);

		if ( 'recent' === $scope ) {
			$days               = max( 1, (int) $param );
			$args['date_query'] = array(
				array(
					'column' => 'post_modified_gmt',
					'after'  => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
				),
			);
		}

		$posts = get_posts( $args );
		$rows  = array();

		foreach ( $posts as $post ) {
			$schema_types   = array();
			$missing_fields = array();
			$invalid        = false;

			if ( ! empty( $sections['schema'] ) ) {
				$custom    = FOCUAIVI_Schema::custom_json_for( $post->ID );
				$is_custom = ( '' !== $custom );
				$raw_mode  = get_post_meta( $post->ID, FOCUAIVI_Schema::META_MODE, true );
				$raw_mode  = ( 'custom' === $raw_mode ) ? 'custom' : 'auto';
				$raw_json  = (string) get_post_meta( $post->ID, FOCUAIVI_Schema::META_JSON, true );
				$invalid   = ( 'custom' === $raw_mode && ! $is_custom && '' !== trim( $raw_json ) );

				$data           = $invalid ? array() : ( $is_custom ? json_decode( $custom, true ) : FOCUAIVI_Schema::build( $post ) );
				$schema_types   = $invalid ? array() : FOCUAIVI_Schema::extract_types( $data );
				$missing_fields = $invalid ? array() : FOCUAIVI_Schema::missing_recommended_fields( $data );
			}

			$path        = (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
			$fetch_total = FOCUAIVI_Agent_Log::visits_for_path( $path, FOCUAIVI_FREE_LOG_RETENTION_DAYS );
			$visits      = ( ! empty( $sections['visits'] ) && $fetch_total > 0 )
				? FOCUAIVI_Agent_Log::recent_visits_for_path( $path, FOCUAIVI_FREE_LOG_RETENTION_DAYS, 5000 )
				: array();

			$rows[] = array(
				'post'           => $post,
				'invalid'        => $invalid,
				'schema_types'   => $schema_types,
				'missing_fields' => $missing_fields,
				'fetch_total'    => $fetch_total,
				'visits'         => $visits,
			);
		}

		if ( 'top_bots' === $scope ) {
			usort(
				$rows,
				static function ( $a, $b ) {
					return $b['fetch_total'] <=> $a['fetch_total'];
				}
			);
			$rows = array_slice( $rows, 0, max( 1, (int) $param ) );
		}

		return $rows;
	}

	private static function data_header( $scope, $param, $count, $log_window, $sections ) {
		$site     = get_bloginfo( 'name' );
		$date     = gmdate( 'Y-m-d' );
		$included = array();
		if ( ! empty( $sections['questions'] ) ) {
			$included[] = 'real questions asked';
		}
		if ( ! empty( $sections['schema'] ) ) {
			$included[] = 'per-page schema status';
		}
		if ( ! empty( $sections['visits'] ) ) {
			$included[] = 'full per-visit AI bot fetch log';
		}
		$included_str = empty( $included ) ? 'basic page info only' : implode( ', ', $included );

		return "# AI Visibility Data Log — {$site}\n\n"
			. '- **Domain:** ' . home_url( '/' ) . "\n"
			. "- **Generated:** {$date} by the FocusWeb AI Visibility plugin (v" . FOCUAIVI_VERSION . ")\n"
			. '- **Page scope:** ' . self::scope_label( $scope, $param ) . " ({$count} pages)\n"
			. "- **Activity data window:** {$log_window['start']} to {$log_window['end']}\n"
			. "- **Included:** {$included_str}\n"
			. "- **Note:** this is a raw data file. See the separate \"AI instructions\" file for the analysis prompt to pair with it.\n\n---\n\n";
	}

	private static function section_questions( $log_window ) {
		$questions = FOCUAIVI_Agent_Log::recent_questions( FOCUAIVI_FREE_LOG_RETENTION_DAYS, 200 );

		$md = "## Real Questions Asked by AI Agents ({$log_window['start']} to {$log_window['end']})\n\n";
		if ( empty( $questions ) ) {
			$md .= "_No questions recorded in this window._\n\n---\n\n";
			return $md;
		}
		$bots = FOCUAIVI_Agent_Log::bots();
		foreach ( $questions as $q ) {
			$name = isset( $bots[ $q['bot'] ] ) ? $bots[ $q['bot'] ] : ( '' !== $q['bot'] ? $q['bot'] : 'Other / unidentified agent' );
			$md  .= '- "' . str_replace( '"', "'", $q['query'] ) . '" — asked ' . substr( $q['visited_at'], 0, 10 ) . ' via ' . $name . "\n";
		}
		$md .= "\n---\n\n";
		return $md;
	}

	private static function section_pages( $items, $log_window, $sections ) {
		$md = "## Pages\n\n";

		if ( empty( $items ) ) {
			return $md . "_No pages in scope._\n";
		}

		$window_label = "{$log_window['start']} to {$log_window['end']}";
		$date_format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		foreach ( $items as $row ) {
			$post = $row['post'];
			$md  .= '### ' . wp_strip_all_tags( get_the_title( $post ) ) . "\n";
			$md  .= '- **URL:** ' . get_permalink( $post ) . "\n";
			$md  .= '- **Type:** ' . $post->post_type . "\n";

			if ( ! empty( $sections['schema'] ) ) {
				if ( $row['invalid'] ) {
					$md .= "- **Schema:** Custom override present but invalid JSON (ignored)\n";
				} else {
					$types = empty( $row['schema_types'] ) ? '—' : implode( ', ', $row['schema_types'] );
					$md   .= '- **Schema type(s):** ' . $types . "\n";
					$md   .= empty( $row['missing_fields'] )
						? "- **Schema status:** Complete\n"
						: '- **Schema status:** Missing fields: ' . implode( ', ', $row['missing_fields'] ) . "\n";
				}
			}

			$md .= "- **AI bot fetches ({$window_label}):** " . $row['fetch_total'];
			$md .= 0 === $row['fetch_total'] ? " — not yet crawled by any known AI bot\n" : "\n";

			if ( ! empty( $sections['visits'] ) && ! empty( $row['visits'] ) ) {
				$bots = FOCUAIVI_Agent_Log::bots();
				$md  .= "\n**Full fetch log (" . count( $row['visits'] ) . " entries):**\n\n";
				foreach ( $row['visits'] as $visit ) {
					$name = isset( $bots[ $visit['bot'] ] ) ? $bots[ $visit['bot'] ] : $visit['bot'];
					$when = get_date_from_gmt( $visit['visited_at'], $date_format );
					$md  .= "- {$name} — {$when}\n";
				}
				$md .= "\n";
			}

			$description = FOCUAIVI_Llms_Txt::description_for( $post, 40 );
			if ( '' !== $description ) {
				$md .= '- **Description:** ' . $description . "\n";
			}

			$md .= "\n";
		}

		return $md;
	}
}
