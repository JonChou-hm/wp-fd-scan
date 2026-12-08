<?php
/**
 * AI suggestion + apply helpers for issue resolution.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class AI_Fixer {

	/**
	 * @param string $issue_code
	 */
	public static function issue_mode( string $issue_code ): string {
		switch ( $issue_code ) {
			case 'title_short':
			case 'title_long':
			case 'title_generic':
			case 'title_duplicate':
			case 'title_h1_mismatch':
				return 'post_title';
			case 'missing_excerpt':
				return 'post_excerpt';
			case 'missing_meta_description':
			case 'meta_description_long':
				return 'meta_description';
			case 'missing_schema_jsonld':
				return 'jsonld_toggle';
			case 'missing_faq':
				return 'faq_suggest_only';
			case 'missing_faq_schema':
				return 'faq_schema';
			case 'missing_image_alt':
				return 'image_alt_map';
			case 'broken_link':
				return 'broken_link_fix';
			case 'stale_modified':
			case 'stale_published':
				return 'stale_refresh';
			case 'heading_skip':
				return 'heading_skip_fix';
			case 'no_internal_links':
				return 'internal_links';
			default:
				return 'post_content';
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function suggest_for_issue( int $post_id, string $issue_code, string $issue_url = '' ): array {
		if ( $post_id <= 0 ) {
			return array(
				'ok'    => false,
				'error' => __( 'Invalid post.', 'boorsuc-seo' ),
			);
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return array(
				'ok'    => false,
				'error' => __( 'Post not found.', 'boorsuc-seo' ),
			);
		}

		$settings  = Settings::get();
		$threshold = (int) ( $settings['thin_content_words'] ?? 300 );
		$title_min = (int) ( $settings['title_min_length'] ?? 30 );
		$title_max = (int) ( $settings['title_max_length'] ?? 60 );
		$title_min_words = (int) ( $settings['title_min_words'] ?? 4 );
		$current   = Audit_Rules::extract_post_text_for_post( $post );
		$words     = Content_Extractor::word_count( $current );
		$minimum   = max( $threshold, 300 );
		$missing_words = max( 0, $minimum - $words );
		$thin_paragraphs = self::thin_content_paragraph_target( $missing_words );
		$mode      = self::issue_mode( $issue_code );
		$issue     = self::find_issue( $post_id, $issue_code, $issue_url );
		$issue_msg = (string) ( $issue['message'] ?? '' );
		$issue_meta = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();

		if ( 'title_generic' === $issue_code ) {
			return self::suggest_title_generic_from_content( $post, $post_id, $settings );
		}

		if ( 'missing_excerpt' === $issue_code && '' === trim( (string) $post->post_excerpt ) ) {
			return self::suggest_excerpt_from_content( $post, $post_id, $settings );
		}

		if ( 'no_internal_links' === $issue_code ) {
			return self::suggest_internal_links_from_content( $post, $post_id, $settings );
		}

		if ( in_array( $issue_code, array( 'title_short', 'title_long', 'title_duplicate', 'title_h1_mismatch' ), true ) ) {
			$resolved = self::resolve_title_suggestion_response( $post, $post_id, $issue_code, $settings );
			if ( ! empty( $resolved['ok'] ) ) {
				return $resolved;
			}
		}

		if ( 'broken_link' === $issue_code ) {
			if ( ! is_array( $issue ) ) {
				return array(
					'ok'    => false,
					'error' => __( 'Broken link issue not found for this post.', 'boorsuc-seo' ),
				);
			}
			$text = self::build_broken_link_suggestion( $post, $issue );
			if ( '' === $text ) {
				return array(
					'ok'    => false,
					'error' => __( 'Could not build a broken link suggestion.', 'boorsuc-seo' ),
				);
			}
			return array(
				'ok'         => true,
				'issue_code' => $issue_code,
				'apply_mode' => 'broken_link_fix',
				'text'       => $text,
			);
		}

		if ( in_array( $issue_code, array( 'stale_modified', 'stale_published' ), true ) ) {
			return array(
				'ok'         => true,
				'issue_code' => $issue_code,
				'apply_mode' => 'stale_refresh',
				'text'       => '',
				'source'     => 'rules',
			);
		}

		if ( 'heading_skip' === $issue_code ) {
			return array(
				'ok'         => true,
				'issue_code' => $issue_code,
				'apply_mode' => 'heading_skip_fix',
				'text'       => '',
				'source'     => 'rules',
			);
		}

		if ( 'missing_schema_jsonld' === $issue_code ) {
			return array(
				'ok'         => true,
				'issue_code' => $issue_code,
				'apply_mode' => 'jsonld_toggle',
				'text'       => __( 'Enable Boorsuc SEO JSON-LD output in Settings.', 'boorsuc-seo' ),
				'source'     => 'rules',
			);
		}

		if ( 'missing_faq_schema' === $issue_code ) {
			return self::suggest_faq_schema( $post, is_array( $issue ) ? $issue : array(), $settings );
		}

		if ( 'missing_faq' === $issue_code ) {
			return self::suggest_missing_faq( $post, $settings );
		}

		if ( in_array( $issue_code, array( 'missing_meta_description', 'meta_description_long' ), true ) ) {
			$fallback = Frontend::generate_meta_description( $post );
			if ( '' !== $fallback && 'meta_description_long' !== $issue_code ) {
				return array(
					'ok'         => true,
					'issue_code' => $issue_code,
					'apply_mode' => 'meta_description',
					'text'       => $fallback,
					'source'     => 'rules',
				);
			}
		}

		if ( 'missing_image_alt' === $issue_code && is_array( $issue ) ) {
			$rules = self::build_image_alt_suggestion_from_issue( $post, $issue );
			if ( ! empty( $rules['ok'] ) && empty( $settings['ai_enabled'] ) ) {
				return $rules;
			}
		}

		$context_json = wp_json_encode( $issue_meta );
		if ( 'missing_image_alt' === $issue_code ) {
			$context_json = wp_json_encode( self::issue_images_for_prompt( is_array( $issue ) ? $issue : array() ) );
		}
		$context_json = is_string( $context_json ) ? $context_json : '{}';

		$excerpt      = self::truncate_text( $current, 800 );
		$post_excerpt = self::truncate_text( (string) $post->post_excerpt, 500 );
		$post_content = self::truncate_text( $current, 5000 );

		$title_context = array();
		if ( 'post_title' === $mode ) {
			$post_excerpt  = '';
			$post_content  = '';
			$title_context = Audit_Rules::get_title_suggestion_context( $post );
			$excerpt       = (string) ( $title_context['content_summary'] ?? '' );
		}
		if ( 'post_excerpt' === $mode ) {
			$post_content = '';
			$excerpt      = self::truncate_text( $current, 500 );
			$post_excerpt = self::truncate_text( (string) $post->post_excerpt, 260 );
		}
		if ( 'meta_description' === $mode ) {
			$post_content = '';
			$excerpt      = self::truncate_text( $current, 400 );
			$post_excerpt = self::truncate_text( (string) $post->post_excerpt, 220 );
		}
		if ( 'jsonld_toggle' === $mode ) {
			$post_content = '';
			$post_excerpt = '';
			$excerpt      = '';
		}
		if ( 'missing_image_alt' === $issue_code ) {
			$post_content = '';
			$post_excerpt = '';
			$excerpt      = '';
		}
		if ( in_array( $mode, array( 'faq_suggest_only', 'faq_schema' ), true ) ) {
			$post_excerpt = '';
			$excerpt      = '';
		}

		$site_internal_urls = '';
		if ( 'no_internal_links' === $issue_code ) {
			$post_content       = self::truncate_text( $current, 2500 );
			$site_internal_urls = self::format_internal_pages_for_prompt( $post );
		}

		$result = self::request_suggestion(
			array(
				'issue_code'          => $issue_code,
				'apply_mode'          => $mode,
				'issue_message'       => $issue_msg,
				'issue_meta_json'     => $context_json,
				'post_title'          => (string) $post->post_title,
				'post_type'           => (string) $post->post_type,
				'post_excerpt'        => $post_excerpt,
				'post_content'        => $post_content,
				'current_excerpt'     => $excerpt,
				'current_word_count'  => $words,
				'minimum_word_target' => $minimum,
				'missing_words'       => $missing_words,
				'thin_paragraphs'     => $thin_paragraphs,
				'title_min_length'    => $title_min,
				'title_max_length'    => $title_max,
				'title_min_words'     => $title_min_words,
				'title_h1'            => (string) ( $title_context['h1'] ?? '' ),
				'title_duplicate_id'  => (int) ( $title_context['duplicate_post_id'] ?? 0 ),
				'site_internal_urls'  => $site_internal_urls,
			),
			$settings
		);

		if ( empty( $result['ok'] ) ) {
			if ( 'missing_image_alt' === $issue_code && is_array( $issue ) ) {
				$rules = self::build_image_alt_suggestion_from_issue( $post, $issue );
				if ( ! empty( $rules['ok'] ) ) {
					return $rules;
				}
			}
			return $result;
		}

		$text = self::normalize_suggestion_text( (string) ( $result['text'] ?? '' ), $mode );
		if ( 'image_alt_map' === $mode ) {
			$parsed = self::parse_image_alt_apply_content( $text );
			$parsed = self::enrich_image_alt_rows_from_issue( $parsed, is_array( $issue ) ? $issue : null );
			$parsed = self::sanitize_image_alt_rows( $parsed );
			if ( ! empty( $parsed ) ) {
				$text = self::format_image_alt_suggestion_display( $parsed );
			}
		}
		if ( 'post_title' === $mode ) {
			$text = self::normalize_post_title_suggestion( $text );
			$text = self::normalize_title_length( $text, $title_min, $title_max );
			$text = self::refine_title_suggestion( $text, $post, $post_id, $settings, $title_min, $title_max );
			$title_err = Audit_Rules::validate_suggested_title( $text, $post_id, $settings );
			if ( null !== $title_err ) {
				$resolved = self::resolve_title_suggestion_response( $post, $post_id, $issue_code, $settings );
				if ( ! empty( $resolved['ok'] ) ) {
					return $resolved;
				}
				return array(
					'ok'    => false,
					'error' => $title_err,
				);
			}
		}
		if ( 'post_excerpt' === $mode ) {
			$text = self::normalize_post_excerpt_suggestion( $text );
			$excerpt_err = self::validate_suggested_excerpt( $text, $post );
			if ( null !== $excerpt_err ) {
				$built = self::build_excerpt_from_page( $post, $post_id, $settings );
				if ( '' !== $built ) {
					$text = $built;
				} else {
					return array(
						'ok'    => false,
						'error' => $excerpt_err,
					);
				}
			}
		}
		if ( 'internal_links' === $mode ) {
			$text = self::format_internal_link_suggestions( self::filter_internal_link_suggestions( $text, $post ) );
			if ( '' === $text ) {
				$text = self::build_internal_links_from_content( $post );
			}
		}
		if ( 'faq_schema' === $mode ) {
			$pairs = Faq_Parser::parse_pairs_from_text( $text );
			if ( empty( $pairs ) && is_array( $issue ) ) {
				$meta  = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
				$pairs = Faq_Parser::sanitize_pairs( is_array( $meta['pairs'] ?? null ) ? $meta['pairs'] : array() );
			}
			if ( ! empty( $pairs ) ) {
				$text = Faq_Parser::format_pairs_display( $pairs );
			}
		}
		if ( 'faq_suggest_only' === $mode ) {
			$pairs = Faq_Parser::parse_pairs_from_text( $text );
			if ( ! empty( $pairs ) ) {
				$text = Faq_Parser::format_pairs_display( $pairs );
			}
		}
		if ( '' === $text ) {
			return array(
				'ok'    => false,
				'error' => __( 'AI returned an empty suggestion.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'                  => true,
			'issue_code'          => $issue_code,
			'apply_mode'          => $mode,
			'text'                => $text,
			'current_word_count'  => $words,
			'suggested_word_count'=> self::word_count( $text ),
			'minimum_word_target' => $minimum,
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private static function find_issue( int $post_id, string $issue_code, string $issue_url = '' ): ?array {
		$item = Audit_Store::get_item_for_post( $post_id );
		if ( ! is_array( $item ) ) {
			return null;
		}
		$issues = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();
		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			if ( $issue_code !== (string) ( $issue['code'] ?? '' ) ) {
				continue;
			}
			if ( '' !== $issue_url ) {
				$meta = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
				$url  = (string) ( $meta['url'] ?? '' );
				if ( ! self::urls_match( $url, $issue_url ) ) {
					continue;
				}
			}
			return $issue;
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $context
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function request_suggestion( array $context, array $settings ): array {
		$enabled = ! empty( $settings['ai_enabled'] );

		if ( ! $enabled ) {
			return array(
				'ok'    => false,
				'error' => __( 'AI test mode is disabled in plugin settings.', 'boorsuc-seo' ),
			);
		}
		if ( ! Settings::has_ai_configured() ) {
			return array(
				'ok'    => false,
				'error' => __( 'AI is unavailable — proxy offline or configure an API key and endpoint in settings.', 'boorsuc-seo' ),
			);
		}

		$lang_rule     = self::content_language_rule();
		$system_prompt = 'You are an SEO writing assistant. Return only the proposed content paragraph/sections, no preface. ' . $lang_rule;
		if ( 'title_generic' === (string) ( $context['issue_code'] ?? '' ) ) {
			$system_prompt = 'You write SEO page titles. Return only one title line based on page content. No quotes, no JSON, no explanation. ' . $lang_rule;
		}

		$messages = array(
			array(
				'role'    => 'system',
				'content' => $system_prompt,
			),
			array(
				'role'    => 'user',
				'content' => self::build_prompt( $context ),
			),
		);

		$chat = Ai_Client::chat(
			$messages,
			0.6,
			static function ( string $content ): bool {
				return '' !== trim( $content );
			}
		);

		if ( empty( $chat['ok'] ) ) {
			$error = (string) ( $chat['message'] ?? __( 'AI request failed.', 'boorsuc-seo' ) );
			$tried = is_array( $chat['tried'] ?? null ) ? $chat['tried'] : array();
			if ( count( $tried ) > 1 ) {
				$error = Ai_Client::format_chain_failure(
					$tried,
					$error,
					! empty( $chat['timed_out'] )
				);
			}

			return array(
				'ok'    => false,
				'error' => $error,
			);
		}

		$text = trim( (string) ( $chat['content'] ?? '' ) );
		if ( '' === $text ) {
			return array(
				'ok'    => false,
				'error' => __( 'AI returned no suggestion text.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'    => true,
			'text'  => $text,
			'model' => (string) ( $chat['model'] ?? Settings::get_preferred_ai_model() ),
		);
	}

	private static function normalize_suggestion_text( string $raw, string $mode ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}

		$json = self::decode_json_from_text( $raw );
		if ( ! is_array( $json ) ) {
			return $raw;
		}

		if ( 'post_title' === $mode ) {
			return trim( (string) ( $json['post_title'] ?? '' ) );
		}
		if ( 'post_excerpt' === $mode ) {
			return trim( (string) ( $json['post_excerpt'] ?? '' ) );
		}
		if ( 'meta_description' === $mode ) {
			return trim( (string) ( $json['meta_description'] ?? '' ) );
		}
		if ( 'jsonld_toggle' === $mode ) {
			return trim( (string) ( $json['jsonld_toggle'] ?? '' ) );
		}
		if ( 'post_content' === $mode ) {
			return trim( (string) ( $json['post_content'] ?? '' ) );
		}
		if ( 'internal_links' === $mode ) {
			return $raw;
		}
		if ( 'image_alt_map' === $mode ) {
			$rows = self::extract_image_alt_rows_from_json( $json );
			if ( ! empty( $rows ) ) {
				return self::format_image_alt_suggestion_display( $rows );
			}
		}

		if ( 'image_alt_map' === $mode ) {
			$parsed = self::parse_image_alt_apply_content( $raw );
			if ( ! empty( $parsed ) ) {
				return self::format_image_alt_suggestion_display( $parsed );
			}
		}

		return $raw;
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private static function build_prompt( array $context ): string {
		$mode = (string) ( $context['apply_mode'] ?? 'post_content' );
		$issue_code = (string) ( $context['issue_code'] ?? '' );

		if ( 'title_generic' === $issue_code ) {
			return self::build_title_generic_prompt( $context );
		}

		if ( 'missing_excerpt' === $issue_code ) {
			return self::build_excerpt_prompt( $context );
		}

		if ( 'post_title' === $mode ) {
			$duplicate_note = '';
			$dup_id         = (int) ( $context['title_duplicate_id'] ?? 0 );
			if ( $dup_id > 0 ) {
				$duplicate_note = sprintf( "\nNote: title must be unique (duplicate of post ID %d).", $dup_id );
			}
			$h1      = trim( (string) ( $context['title_h1'] ?? '' ) );
			$h1_line = '' !== $h1 ? "\nH1 in content: " . $h1 : '';
			$min_w   = (int) ( $context['title_min_words'] ?? 4 );
			$min_c   = (int) ( $context['title_min_length'] ?? 30 );
			$max_c   = (int) ( $context['title_max_length'] ?? 60 );
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nCurrent title: %s\nPost type: %s\nContent summary: %s%s\n\nReturn only one improved SEO page title as plain text (single line, no quotes).\nRanking rules:\n- Put the main topic/keyword first (from the content summary).\n- Use at least %d words; never output a single-word title.\n- Do not use generic site labels (Home, Blog, Services, About, Contact) as the whole title.\n- Match or closely align with the H1 when present.\n- Must be unique on this site.%s\n- Length between %d and %d characters.\n- %s\nDo not return JSON, YAML, post_content, meta_description, or other fields.",
				(string) ( $context['issue_code'] ?? '' ),
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['current_excerpt'] ?? '' ),
				$h1_line,
				$min_w,
				$duplicate_note,
				$min_c,
				$max_c,
				self::content_language_rule()
			);
		}
		if ( 'meta_description' === $mode ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nCurrent excerpt/meta candidate: %s\n\nReturn only one improved meta description as plain text (single line), max 160 characters, no JSON, no extra explanation.\n%s",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['post_excerpt'] ?: $context['current_excerpt'] ?? '' ),
				self::content_language_rule()
			);
		}
		if ( 'post_excerpt' === $mode ) {
			return self::build_excerpt_prompt( $context );
		}
		if ( 'jsonld_toggle' === $mode ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\n\nReturn exactly this sentence only: Enable plugin JSON-LD output.",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' )
			);
		}
		if ( 'faq_suggest_only' === $mode ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nPage content:\n%s\n\nSuggest 3 to 6 FAQ question and answer pairs based ONLY on this page content.\nRules:\n- Questions must end with ?\n- Answers must be grounded in the content (no invented prices, guarantees, or facts)\n- Each answer 1-3 sentences\n- %s\n- Output plain text only using this format for each pair:\nQ: question?\nA: answer\n\nDo not return JSON, HTML, or post_content.",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['post_content'] ?? '' ),
				self::content_language_rule()
			);
		}
		if ( 'faq_schema' === $mode ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nDetected FAQ pairs (JSON):\n%s\n\nClean and validate these FAQ pairs for FAQPage schema. Keep questions and answers faithful to the detected text. %s Return plain text only using:\nQ: question?\nA: answer\n(one pair per block). Do not invent new FAQs. Do not return JSON or HTML.",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['issue_meta_json'] ?? '[]' ),
				self::content_language_rule()
			);
		}

		if ( 'no_headings' === $issue_code ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nCurrent post content:\n%s\n\nReturn only 2 or 3 concise heading suggestions relevant to this content. Output plain text only, one heading per line, without numbering, without JSON, and without any extra explanation.\n%s",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['post_content'] ?? '' ),
				self::content_language_rule()
			);
		}
		if ( 'no_internal_links' === $issue_code ) {
			return self::build_internal_links_prompt( $context );
		}
		if ( 'missing_h1' === $issue_code ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nCurrent title: %s\nPost type: %s\n\nReturn only one concise H1 suggestion as plain text (single line). Do not return JSON, HTML, or full content.\n%s",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				self::content_language_rule()
			);
		}
		if ( 'thin_content' === $issue_code ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nCurrent words: %d\nTarget minimum words: %d\nMissing words: %d\nCurrent content summary:\n%s\n\nReturn only additional content to append (not full rewritten content). Write %d short paragraphs, practical and relevant to the page topic. Target at least %d new words. Output plain text only. Do not return JSON/HTML/YAML.\n%s",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(int) ( $context['current_word_count'] ?? 0 ),
				(int) ( $context['minimum_word_target'] ?? 300 ),
				(int) ( $context['missing_words'] ?? 0 ),
				(string) ( $context['current_excerpt'] ?? '' ),
				(int) ( $context['thin_paragraphs'] ?? 2 ),
				max( 20, (int) ( $context['missing_words'] ?? 0 ) ),
				self::content_language_rule()
			);
		}
		if ( 'missing_image_alt' === $issue_code ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nImages missing alt (JSON):\n%s\n\nReturn ONLY a JSON array for image_alt_map. Each item must include {\"id\":123,\"url\":\"https://...\",\"alt\":\"...\"}. Copy id and url exactly from the list above. Alt text must follow: %s Do not return post_content, post_title, post_excerpt, meta_description, or jsonld_toggle. Do not return HTML.",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['issue_meta_json'] ?? '[]' ),
				self::content_language_rule()
			);
		}
		if ( 'stale_modified' === $issue_code || 'stale_published' === $issue_code ) {
			return sprintf(
				"Issue code: %s\nApply mode: %s\nIssue message: %s\nTitle: %s\nPost type: %s\nCurrent content summary:\n%s\n\nReturn only 3 concise update ideas to improve outdated content. Keep each idea 1 sentence and practical (e.g., update old dates/facts, refresh links/media, add a recent example). Optionally include one idea inspired by recent industry articles/news trends. Output plain text only, one idea per line, no numbering, no JSON, no extra explanation.\n%s",
				$issue_code,
				$mode,
				(string) ( $context['issue_message'] ?? '' ),
				(string) ( $context['post_title'] ?? '' ),
				(string) ( $context['post_type'] ?? '' ),
				(string) ( $context['current_excerpt'] ?? '' ),
				self::content_language_rule()
			);
		}

		return sprintf(
			"Issue code: %s\nApply mode: %s\nIssue message: %s\nIssue metadata (JSON): %s\nTitle: %s\nPost type: %s\nCurrent words: %d\nTarget minimum words: %d\nCurrent excerpt: %s\nCurrent post excerpt: %s\nCurrent post content:\n%s\n\nReturn exactly one fix suggestion. Output only the final value for the current apply mode:\n- post_content: full updated post content\n- post_title: one title line\n- post_excerpt: one excerpt text\n- meta_description: one meta description text\n- jsonld_toggle: one short sentence confirming that enabling plugin JSON-LD is the fix\n- image_alt_map: JSON array like [{\"id\":123,\"alt\":\"...\"}] using provided image IDs\nKeep output clean and directly applicable.\n%s",
			(string) ( $context['issue_code'] ?? '' ),
			$mode,
			(string) ( $context['issue_message'] ?? '' ),
			(string) ( $context['issue_meta_json'] ?? '{}' ),
			(string) ( $context['post_title'] ?? '' ),
			(string) ( $context['post_type'] ?? '' ),
			(int) ( $context['current_word_count'] ?? 0 ),
			(int) ( $context['minimum_word_target'] ?? 300 ),
			(string) ( $context['current_excerpt'] ?? '' ),
			(string) ( $context['post_excerpt'] ?? '' ),
			(string) ( $context['post_content'] ?? '' ),
			self::content_language_rule()
		);
	}

	/**
	 * Shared AI instruction: suggestions must match the page content language.
	 */
	private static function content_language_rule(): string {
		return 'Write entirely in the same language as the page content. Detect the language from the content itself. Never translate into English unless the content is English.';
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private static function decode_json_from_text( string $text ): ?array {
		$text = trim( $text );
		if ( '' === $text ) {
			return null;
		}

		$decoded = json_decode( $text, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		if ( preg_match( '/```(?:json)?\s*([\[\{][\s\S]*?[\]\}])\s*```/i', $text, $match ) ) {
			$decoded = json_decode( trim( (string) $match[1] ), true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		if ( preg_match( '/\[[\s\S]*\]/', $text, $match ) ) {
			$decoded = json_decode( trim( (string) $match[0] ), true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		if ( preg_match( '/\{[\s\S]*\}/', $text, $match ) ) {
			$decoded = json_decode( trim( (string) $match[0] ), true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		return null;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function apply_for_issue( int $post_id, string $issue_code, string $content, string $apply_strategy = 'append', string $issue_url = '' ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return array(
				'ok'    => false,
				'error' => __( 'Post not found.', 'boorsuc-seo' ),
			);
		}

		$mode    = self::issue_mode( $issue_code );
		$content = trim( $content );
		$apply_strategy = in_array( $apply_strategy, array( 'append', 'replace' ), true ) ? $apply_strategy : 'append';

		if ( 'missing_faq' === $issue_code ) {
			return array(
				'ok'    => false,
				'error' => __( 'FAQ suggestions are for reference only. Add the FAQ section in your page editor, then run the audit again.', 'boorsuc-seo' ),
			);
		}

		$issue_for_apply = self::find_issue( $post_id, $issue_code, $issue_url );
		$allows_empty    = in_array(
			$issue_code,
			array( 'stale_modified', 'stale_published', 'heading_skip', 'missing_schema_jsonld' ),
			true
		) || ( 'faq_schema' === $mode && self::issue_has_faq_pairs( is_array( $issue_for_apply ) ? $issue_for_apply : null, $content ) );
		if ( '' === $content && ! $allows_empty ) {
			return array(
				'ok'    => false,
				'error' => __( 'Suggestion is empty.', 'boorsuc-seo' ),
			);
		}

		if ( 'post_title' === $mode ) {
			$settings  = Settings::get();
			$title_max = (int) ( $settings['title_max_length'] ?? 60 );
			$title_min = 'title_generic' === $issue_code ? 12 : (int) ( $settings['title_min_length'] ?? 30 );
			$new_title = self::normalize_post_title_suggestion( $content );
			$new_title = self::normalize_title_length( $new_title, $title_min, $title_max );
			$new_title = sanitize_text_field( $new_title );
			$title_err = 'title_generic' === $issue_code
				? Audit_Rules::validate_generic_title_rewrite( $new_title, $post_id, $post, $settings )
				: Audit_Rules::validate_suggested_title( $new_title, $post_id, $settings );
			if ( null !== $title_err ) {
				return array(
					'ok'    => false,
					'error' => $title_err,
				);
			}
			$updated = wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => $new_title,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return array( 'ok' => false, 'error' => $updated->get_error_message() );
			}
			if ( 'title_h1_mismatch' === $issue_code ) {
				Heading_Mutator::set_primary_h1( get_post( $post_id ) ?: $post, $new_title );
			}
		} elseif ( 'post_excerpt' === $mode ) {
			$excerpt = self::normalize_post_excerpt_suggestion( $content );
			if ( '' === $excerpt ) {
				$excerpt = self::build_excerpt_from_page( $post, $post_id, Settings::get() );
			}
			$excerpt_err = self::validate_suggested_excerpt( $excerpt, $post );
			if ( null !== $excerpt_err ) {
				return array(
					'ok'    => false,
					'error' => $excerpt_err,
				);
			}
			$updated = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_excerpt' => $excerpt,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return array( 'ok' => false, 'error' => $updated->get_error_message() );
			}
		} elseif ( 'meta_description' === $mode ) {
			$meta_text = sanitize_text_field( wp_strip_all_tags( $content ) );
			if ( '' === $meta_text ) {
				$meta_text = Frontend::generate_meta_description( $post );
			}
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_excerpt' => $meta_text,
				)
			);
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $meta_text );
			update_post_meta( $post_id, 'rank_math_description', $meta_text );
			update_post_meta( $post_id, '_aioseo_description', $meta_text );
		} elseif ( 'jsonld_toggle' === $mode ) {
			$settings                = Settings::get();
			$settings['auto_jsonld'] = true;
			Settings::save( $settings );
		} elseif ( 'faq_schema' === $mode ) {
			$issue = is_array( $issue_for_apply ) ? $issue_for_apply : self::find_issue( $post_id, $issue_code, $issue_url );
			$pairs = Faq_Parser::parse_pairs_from_text( $content );
			if ( empty( $pairs ) && is_array( $issue ) ) {
				$meta  = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
				$pairs = Faq_Parser::sanitize_pairs( is_array( $meta['pairs'] ?? null ) ? $meta['pairs'] : array() );
			}
			if ( count( $pairs ) < Faq_Parser::MIN_PAIRS_FOR_SCHEMA ) {
				return array(
					'ok'    => false,
					'error' => __( 'At least two valid FAQ question and answer pairs are required for schema.', 'boorsuc-seo' ),
				);
			}
			if ( ! Faq_Parser::save_pairs( $post_id, $pairs ) ) {
				return array(
					'ok'    => false,
					'error' => __( 'Could not save FAQ schema data.', 'boorsuc-seo' ),
				);
			}
		} elseif ( 'image_alt_map' === $mode ) {
			$issue = self::find_issue( $post_id, $issue_code, $issue_url );
			$rows  = self::parse_image_alt_apply_content( $content );
			$rows  = self::enrich_image_alt_rows_from_issue( $rows, is_array( $issue ) ? $issue : null );
			$rows  = self::sanitize_image_alt_rows( $rows );
			if ( empty( $rows ) ) {
				return array(
					'ok'    => false,
					'error' => __( 'Use one line per image: image URL | suggested alt text (or a JSON array with id and alt).', 'boorsuc-seo' ),
				);
			}
			$result = Content_Mutator::apply_image_alt_map( $post, $rows );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not apply image alt text.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'broken_link_fix' === $mode ) {
			$parsed = self::parse_broken_link_apply_content( $content );
			if ( empty( $parsed['url'] ) ) {
				return array(
					'ok'    => false,
					'error' => __( 'Use format: broken URL | remove_link or remove_image', 'boorsuc-seo' ),
				);
			}
			$result = Content_Mutator::remove_broken_url( $post, (string) $parsed['url'] );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not remove broken URL.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'stale_refresh' === $mode ) {
			$note   = '' !== $content ? wp_kses_post( $content ) : '';
			$result = Content_Mutator::refresh_stale_post( $post, $note );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not refresh post.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'heading_skip_fix' === $mode ) {
			$result = Content_Mutator::fix_heading_skip( $post );
			if ( empty( $result['ok'] ) && '' !== $content ) {
				$result = Content_Mutator::append_content( $post, wp_kses_post( $content ) );
			}
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not fix heading structure.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'no_headings' === $issue_code ) {
			$result = Heading_Mutator::insert_subheadings( $post, self::extract_heading_lines( $content ) );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not insert subheadings for this page builder.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'no_internal_links' === $issue_code ) {
			$result = Content_Mutator::insert_internal_links( $post, self::extract_link_suggestions( $content ) );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not insert internal links.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'missing_h1' === $issue_code ) {
			$lines = self::extract_heading_lines( $content );
			$h1    = isset( $lines[0] ) ? (string) $lines[0] : $content;
			$result = Heading_Mutator::insert_h1( $post, $h1 );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not insert H1 for this page builder.', 'boorsuc-seo' ) ),
				);
			}
		} elseif ( 'thin_content' === $issue_code ) {
			$result = Content_Mutator::append_content( $post, wp_kses_post( $content ) );
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not append content.', 'boorsuc-seo' ) ),
				);
			}
		} else {
			if ( 'replace' === $apply_strategy ) {
				$result = Builder_Storage::save_post_content( $post, wp_kses_post( $content ), Page_Builder::detect( $post ) );
			} else {
				$result = Content_Mutator::append_content( $post, wp_kses_post( $content ) );
			}
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => (string) ( $result['error'] ?? __( 'Could not update content.', 'boorsuc-seo' ) ),
				);
			}
		}

		if ( 'broken_link' !== $issue_code ) {
			Issue_Status::set( $post_id, $issue_code, Issue_Status::STATUS_RESOLVED );
		}
		Audit_Runner::run_for_post( $post_id );

		do_action( 'boorsuc_seo_history_event', 'resolved_ai', $post_id, $issue_code );

		return array(
			'ok'  => true,
			'url' => Issue_Display::issues_url( $post_id ),
		);
	}

	private static function insert_internal_links_into_content( string $content, string $suggestions ): string {
		$items = self::extract_link_suggestions( $suggestions );
		if ( empty( $items ) || '' === trim( $content ) ) {
			return $content;
		}

		$applied = 0;
		foreach ( $items as $item ) {
			if ( $applied >= 5 ) {
				break;
			}
			$anchor = (string) ( $item['anchor'] ?? '' );
			$url    = (string) ( $item['url'] ?? '' );
			if ( '' === $anchor || '' === $url || ! str_starts_with( $url, '/' ) ) {
				continue;
			}

			$pattern = '/(?<!["\'>])\b' . preg_quote( $anchor, '/' ) . '\b(?![^<]*>)/i';
			$replacement = '<a href="' . esc_attr( $url ) . '">' . esc_html( $anchor ) . '</a>';
			$next = preg_replace( $pattern, $replacement, $content, 1, $count );
			if ( is_string( $next ) && $count > 0 ) {
				$content = $next;
				++$applied;
			}
		}

		return $content;
	}

	/**
	 * @return array<int, array{anchor:string,url:string}>
	 */
	private static function extract_link_suggestions( string $text ): array {
		$lines = preg_split( '/\r\n|\r|\n/', trim( $text ) );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$out = array();
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = explode( '|', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$anchor = trim( wp_strip_all_tags( (string) $parts[0] ) );
			$url    = trim( wp_strip_all_tags( (string) $parts[1] ) );
			if ( '' === $anchor || '' === $url ) {
				continue;
			}
			$out[] = array(
				'anchor' => $anchor,
				'url'    => $url,
			);
			if ( count( $out ) >= 5 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * @return array<int, array{title:string,path:string}>
	 */
	private static function get_internal_link_candidates( \WP_Post $post, int $limit = 25 ): array {
		$settings   = Settings::get();
		$post_types = is_array( $settings['post_types'] ?? null ) ? $settings['post_types'] : array( 'post', 'page' );
		$need  = max( 5, min( 50, $limit ) );
		$posts = get_posts(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => $need + 1,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$out       = array();
		$exclude_id = (int) $post->ID;
		foreach ( $posts as $candidate ) {
			if ( ! $candidate instanceof \WP_Post ) {
				continue;
			}
			if ( (int) $candidate->ID === $exclude_id ) {
				continue;
			}
			$path = (string) wp_parse_url( get_permalink( $candidate ), PHP_URL_PATH );
			if ( '' === $path ) {
				continue;
			}
			$out[] = array(
				'title' => (string) $candidate->post_title,
				'path'  => $path,
			);
			if ( count( $out ) >= $need ) {
				break;
			}
		}

		return $out;
	}

	private static function format_internal_pages_for_prompt( \WP_Post $post ): string {
		$lines = array();
		foreach ( self::get_internal_link_candidates( $post, 25 ) as $row ) {
			$lines[] = (string) $row['path'] . ' — ' . (string) $row['title'];
			if ( count( $lines ) >= 25 ) {
				break;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private static function build_internal_links_prompt( array $context ): string {
		$pages_block = trim( (string) ( $context['site_internal_urls'] ?? '' ) );
		if ( '' !== $pages_block ) {
			$pages_block = "Published pages on this site (link targets — use only these paths):\n" . $pages_block . "\n\n";
		}

		return sprintf(
			"Issue code: no_internal_links\nApply mode: internal_links\nTitle: %s\nPost type: %s\n%sCurrent post content:\n%s\n\nSuggest up to 5 internal links. Output plain text only, one per line, format exactly: anchor text | /internal-url\n\nRules:\n- The anchor text MUST already appear verbatim in the current post content above (same words, same order).\n- Do NOT use another page's title as anchor unless those exact words appear in this post.\n- Pick the most relevant target URL from the published pages list for each phrase.\n- Use only relative internal URLs starting with '/'.\n- Prefer specific multi-word phrases (e.g. \"web agency\", \"company website\") over single generic words.\n- Do not output HTML, JSON, or full rewritten content.\n\nExample:\n- Content mentions \"hire a web agency\" → hire a web agency | /our-process/",
			(string) ( $context['post_title'] ?? '' ),
			(string) ( $context['post_type'] ?? '' ),
			$pages_block,
			(string) ( $context['post_content'] ?? '' )
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function suggest_internal_links_from_content( \WP_Post $post, int $post_id, array $settings ): array {
		unset( $post_id );

		$content = Audit_Rules::extract_post_text_for_post( $post );
		if ( '' === trim( $content ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'Add page content in the editor, click Update to save, then generate again.', 'boorsuc-seo' ),
			);
		}

		$ai_text = '';
		$result  = array( 'ok' => false );

		if ( ! empty( $settings['ai_enabled'] ) ) {
			$result = self::request_suggestion(
				array(
					'issue_code'         => 'no_internal_links',
					'apply_mode'         => 'internal_links',
					'issue_message'      => __( 'No internal links detected in content.', 'boorsuc-seo' ),
					'post_title'         => (string) $post->post_title,
					'post_type'          => (string) $post->post_type,
					'post_content'       => self::truncate_text( $content, 2500 ),
					'site_internal_urls' => self::format_internal_pages_for_prompt( $post ),
				),
				$settings
			);

			if ( ! empty( $result['ok'] ) ) {
				$filtered = self::filter_internal_link_suggestions( (string) ( $result['text'] ?? '' ), $post );
				$ai_text  = self::format_internal_link_suggestions( $filtered );
				if ( '' !== $ai_text ) {
					return array(
						'ok'         => true,
						'issue_code' => 'no_internal_links',
						'apply_mode' => 'internal_links',
						'text'       => $ai_text,
						'source'     => 'ai',
					);
				}
			}
		}

		$fallback = self::build_internal_links_from_content( $post );
		if ( '' !== $fallback ) {
			return array(
				'ok'         => true,
				'issue_code' => 'no_internal_links',
				'apply_mode' => 'internal_links',
				'text'       => $fallback,
				'source'     => empty( $settings['ai_enabled'] ) ? 'content' : 'content_fallback',
			);
		}

		$error = __( 'Could not find linkable phrases in this content that match other pages on your site. Add a few topical words, save, then try again — or add links manually.', 'boorsuc-seo' );
		if ( ! empty( $settings['ai_enabled'] ) && empty( $result['ok'] ) ) {
			$error = (string) ( $result['error'] ?? $error );
		}

		return array(
			'ok'    => false,
			'error' => $error,
		);
	}

	/**
	 * Match phrases that exist in the post to relevant internal URLs.
	 */
	private static function build_internal_links_from_content( \WP_Post $post ): string {
		$content = Content_Extractor::sanitize_for_context( Audit_Rules::extract_post_text_for_post( $post ) );
		if ( '' === $content ) {
			return '';
		}

		$candidates = self::get_internal_link_candidates( $post, 30 );
		if ( empty( $candidates ) ) {
			return '';
		}

		$phrases = self::extract_linkable_phrases_from_content( $content );
		if ( empty( $phrases ) ) {
			return '';
		}

		$scored = array();
		foreach ( $phrases as $phrase ) {
			$anchor = self::resolve_anchor_text_in_content( $phrase, $content );
			if ( '' === $anchor || self::anchor_already_linked( $anchor, $post ) ) {
				continue;
			}

			foreach ( $candidates as $row ) {
				$score = self::score_phrase_for_internal_page( $anchor, $row );
				if ( $score < 8 ) {
					continue;
				}
				$scored[] = array(
					'anchor' => $anchor,
					'path'   => (string) ( $row['path'] ?? '' ),
					'score'  => $score,
				);
			}
		}

		if ( empty( $scored ) ) {
			return '';
		}

		usort(
			$scored,
			static function ( array $a, array $b ): int {
				$score_cmp = (int) ( $b['score'] ?? 0 ) <=> (int) ( $a['score'] ?? 0 );
				if ( 0 !== $score_cmp ) {
					return $score_cmp;
				}
				return mb_strlen( (string) ( $b['anchor'] ?? '' ) ) <=> mb_strlen( (string) ( $a['anchor'] ?? '' ) );
			}
		);

		$lines          = array();
		$used_anchors   = array();
		$used_paths     = array();
		foreach ( $scored as $row ) {
			$anchor = (string) ( $row['anchor'] ?? '' );
			$path   = (string) ( $row['path'] ?? '' );
			if ( '' === $anchor || '' === $path || isset( $used_paths[ $path ] ) ) {
				continue;
			}

			$anchor_key = strtolower( $anchor );
			$skip       = false;
			foreach ( $used_anchors as $used_key => $used_anchor ) {
				if ( str_contains( $used_key, $anchor_key ) || str_contains( $anchor_key, $used_key ) ) {
					$skip = true;
					break;
				}
			}
			if ( $skip ) {
				continue;
			}

			$lines[]                   = $anchor . ' | ' . $path;
			$used_anchors[ $anchor_key ] = $anchor;
			$used_paths[ $path ]         = true;
			if ( count( $lines ) >= 5 ) {
				break;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * @return array<int, string>
	 */
	private static function extract_linkable_phrases_from_content( string $content ): array {
		$content = Content_Extractor::sanitize_for_context( $content );
		$words   = preg_split( '/\s+/u', $content, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || count( $words ) < 2 ) {
			return array();
		}

		$phrases = array();
		$total   = count( $words );
		for ( $i = 0; $i < $total; $i++ ) {
			for ( $len = 2; $len <= min( 5, $total - $i ); $len++ ) {
				$phrase = implode( ' ', array_slice( $words, $i, $len ) );
				$phrase = trim( $phrase, ".,;:!?\"'()[]" );
				if ( self::phrase_is_linkable_anchor( $phrase ) ) {
					$phrases[ strtolower( $phrase ) ] = $phrase;
				}
			}
		}

		$out = array_values( $phrases );
		usort(
			$out,
			static function ( string $a, string $b ): int {
				return mb_strlen( $b ) <=> mb_strlen( $a );
			}
		);

		return $out;
	}

	private static function phrase_is_linkable_anchor( string $phrase ): bool {
		$phrase = trim( preg_replace( '/\s+/u', ' ', $phrase ) );
		if ( '' === $phrase || mb_strlen( $phrase ) < 8 ) {
			return false;
		}

		$words = preg_split( '/\s+/u', strtolower( $phrase ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || count( $words ) < 2 ) {
			return false;
		}

		$stop_words    = self::internal_link_stop_words();
		$meaningful    = 0;
		foreach ( $words as $word ) {
			$word = trim( $word, ".,;:!?\"'()[]" );
			if ( '' === $word || in_array( $word, $stop_words, true ) ) {
				continue;
			}
			if ( strlen( $word ) >= 3 ) {
				++$meaningful;
			}
		}

		if ( $meaningful < 1 ) {
			return false;
		}

		if ( preg_match( '/^(?:the|a|an|this|that|these|those|our|your|my|his|her|its|their)\s/i', $phrase ) ) {
			return false;
		}

		return ! Content_Extractor::is_title_boilerplate( $phrase );
	}

	/**
	 * @return array<int, string>
	 */
	private static function internal_link_stop_words(): array {
		return array(
			'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by', 'from', 'as',
			'is', 'was', 'are', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will',
			'would', 'could', 'should', 'may', 'might', 'must', 'shall', 'can', 'this', 'that', 'these', 'those',
			'i', 'you', 'he', 'she', 'it', 'we', 'they', 'what', 'which', 'who', 'when', 'where', 'why', 'how',
			'all', 'each', 'every', 'both', 'few', 'more', 'most', 'other', 'some', 'such', 'no', 'nor', 'not',
			'only', 'own', 'same', 'so', 'than', 'too', 'very', 'just', 'because', 'if', 'then', 'there', 'here',
			'your', 'our', 'their', 'its', 'my', 'me', 'him', 'her', 'us', 'them', 'also', 'into', 'about', 'up',
			'out', 'any', 'each', 'much', 'many', 'well', 'back', 'even', 'still', 'way', 'need', 'like', 'get',
		);
	}

	/**
	 * @param array{title:string,path:string} $candidate
	 */
	private static function score_phrase_for_internal_page( string $phrase, array $candidate ): int {
		$title = strtolower( (string) ( $candidate['title'] ?? '' ) );
		$path  = strtolower( (string) ( $candidate['path'] ?? '' ) );
		$lower = strtolower( $phrase );

		if ( '' === $title || '' === $path ) {
			return 0;
		}

		$score = 0;
		$title_words = preg_split( '/\s+/u', preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', $title ), -1, PREG_SPLIT_NO_EMPTY );
		$title_words = is_array( $title_words ) ? $title_words : array();

		foreach ( $title_words as $word ) {
			$word = trim( $word );
			if ( strlen( $word ) < 4 ) {
				continue;
			}
			if ( preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/u', $lower ) ) {
				$score += 12;
			}
		}

		$slug = trim( str_replace( array( '/', '-' ), ' ', $path ) );
		foreach ( preg_split( '/\s+/u', $slug, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $word ) {
			$word = trim( $word );
			if ( strlen( $word ) < 4 ) {
				continue;
			}
			if ( preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/u', $lower ) ) {
				$score += 8;
			}
		}

		$word_count = Audit_Rules::count_title_words( $phrase );
		if ( $word_count >= 2 && $word_count <= 5 ) {
			$score += 6;
		}
		if ( $word_count > 6 ) {
			$score -= 8;
		}

		if ( preg_match( '/\b(?:guide|tips|learn|help|services|process|agency|website|development|design)\b/i', $lower ) ) {
			$score += 4;
		}

		return $score;
	}

	private static function resolve_anchor_text_in_content( string $phrase, string $content ): string {
		$phrase = trim( $phrase );
		if ( '' === $phrase ) {
			return '';
		}
		if ( preg_match( '/' . preg_quote( $phrase, '/' ) . '/iu', $content, $match ) ) {
			return trim( (string) ( $match[0] ?? $phrase ) );
		}
		return '';
	}

	private static function anchor_exists_in_post_content( string $anchor, \WP_Post $post ): bool {
		$anchor = trim( $anchor );
		if ( '' === $anchor ) {
			return false;
		}
		$content = Content_Extractor::sanitize_for_context( Audit_Rules::extract_post_text_for_post( $post ) );
		if ( '' === $content ) {
			return false;
		}
		return (bool) preg_match( '/' . preg_quote( $anchor, '/' ) . '/iu', $content );
	}

	private static function anchor_already_linked( string $anchor, \WP_Post $post ): bool {
		$html = Content_Extractor::extract_html_for_post( $post );
		if ( '' === $html ) {
			return false;
		}
		return (bool) preg_match( '/<a\b[^>]*>\s*' . preg_quote( $anchor, '/' ) . '\s*<\/a>/iu', $html );
	}

	/**
	 * @param array<int, array{anchor:string,url:string}> $items
	 */
	private static function format_internal_link_suggestions( array $items ): string {
		$lines = array();
		foreach ( $items as $item ) {
			$anchor = trim( (string) ( $item['anchor'] ?? '' ) );
			$url    = trim( (string) ( $item['url'] ?? '' ) );
			if ( '' === $anchor || '' === $url ) {
				continue;
			}
			$lines[] = $anchor . ' | ' . $url;
			if ( count( $lines ) >= 5 ) {
				break;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Keep only suggestions whose anchor text exists in the post content.
	 *
	 * @return array<int, array{anchor:string,url:string}>
	 */
	private static function filter_internal_link_suggestions( string $text, \WP_Post $post ): array {
		$items = self::extract_link_suggestions( $text );
		if ( empty( $items ) ) {
			return array();
		}

		$content        = Content_Extractor::sanitize_for_context( Audit_Rules::extract_post_text_for_post( $post ) );
		$out            = array();
		$used_anchors   = array();
		$used_paths     = array();

		foreach ( $items as $item ) {
			$anchor = trim( (string) ( $item['anchor'] ?? '' ) );
			$url    = trim( (string) ( $item['url'] ?? '' ) );
			if ( '' === $anchor || '' === $url || ! str_starts_with( $url, '/' ) ) {
				continue;
			}

			$resolved = self::resolve_anchor_text_in_content( $anchor, $content );
			if ( '' === $resolved || self::anchor_already_linked( $resolved, $post ) ) {
				continue;
			}

			$anchor_key = strtolower( $resolved );
			if ( isset( $used_anchors[ $anchor_key ] ) || isset( $used_paths[ $url ] ) ) {
				continue;
			}

			$out[]                     = array(
				'anchor' => $resolved,
				'url'    => $url,
			);
			$used_anchors[ $anchor_key ] = true;
			$used_paths[ $url ]          = true;
			if ( count( $out ) >= 5 ) {
				break;
			}
		}

		return $out;
	}

	private static function format_api_error_message( int $code, string $body ): string {
		$data = json_decode( $body, true );
		if ( is_array( $data ) ) {
			$message = '';
			if ( isset( $data['error'] ) && is_array( $data['error'] ) ) {
				$message = trim( (string) ( $data['error']['message'] ?? '' ) );
			} elseif ( isset( $data['error'] ) ) {
				$message = trim( (string) $data['error'] );
			}
			if ( '' === $message ) {
				$message = trim( (string) ( $data['message'] ?? '' ) );
			}
			if ( '' !== $message ) {
				return sprintf(
					/* translators: 1: HTTP status code, 2: API error message */
					__( 'AI request failed (%1$d): %2$s', 'boorsuc-seo' ),
					$code,
					$message
				);
			}
		}

		$snippet = trim( wp_strip_all_tags( $body ) );
		if ( '' !== $snippet && strlen( $snippet ) <= 400 ) {
			return sprintf(
				/* translators: 1: HTTP status code, 2: short response snippet */
				__( 'AI request failed (%1$d): %2$s', 'boorsuc-seo' ),
				$code,
				$snippet
			);
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'AI request failed (%1$d). Check endpoint, model, and API key.', 'boorsuc-seo' ),
			$code
		);
	}

	/**
	 * @return array<int, string>
	 */
	private static function extract_heading_lines( string $text ): array {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		$lines = preg_split( '/\r\n|\r|\n/', $text );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$out = array();
		foreach ( $lines as $line ) {
			$line = trim( preg_replace( '/^\s*(?:[-*#]|\d+[.)])\s*/', '', (string) $line ) );
			$line = wp_strip_all_tags( $line );
			if ( '' === $line ) {
				continue;
			}
			$out[] = $line;
		}

		return array_values( array_slice( array_unique( $out ), 0, 3 ) );
	}

	private static function word_count( string $text ): int {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return 0;
		}
		$parts = preg_split( '/\s+/u', $text );
		return is_array( $parts ) ? count( array_filter( $parts ) ) : 0;
	}

	private static function truncate_text( string $text, int $max_chars ): string {
		$text = trim( $text );
		if ( '' === $text || $max_chars <= 0 ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text ) <= $max_chars ) {
				return $text;
			}
			return rtrim( mb_substr( $text, 0, $max_chars ) ) . "\n\n[truncated]";
		}
		if ( strlen( $text ) <= $max_chars ) {
			return $text;
		}
		return rtrim( substr( $text, 0, $max_chars ) ) . "\n\n[truncated]";
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function refine_title_suggestion( string $title, \WP_Post $post, int $post_id, array $settings, int $min_len, int $max_len ): string {
		$title = self::normalize_post_title_suggestion( $title );
		$title = self::normalize_title_length( $title, $min_len, $max_len );
		if ( '' !== $title && null === Audit_Rules::validate_suggested_title( $title, $post_id, $settings ) ) {
			return $title;
		}

		$built = self::build_ranking_title_from_page( $post, $post_id, $settings );
		if ( '' !== $built ) {
			return $built;
		}

		$built = self::build_ranking_title_last_resort( $post, $post_id, $settings );
		return '' !== $built ? $built : $title;
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private static function build_title_generic_prompt( array $context ): string {
		$max_c = (int) ( $context['title_max_length'] ?? 60 );
		return sprintf(
			"Issue code: title_generic\nApply mode: post_title\nPlaceholder page title: %s\nPlaceholder slug: %s\nPost type: %s\n\nPage content (read this to understand the topic and language):\n%s\n\nTask: Write ONE new page title that describes what this page is ABOUT — for visitors and search.\nThe placeholder title and slug are wrong labels (e.g. random letters or \"Blog\"); ignore them.\n\nRules:\n- Plain text, single line, no quotes, no JSON.\n- Do NOT use the placeholder title, slug, or generic labels (Home, Blog, Services, About, Contact, Page, Post) as the title.\n- Write a natural title from the content topic (benefit, purpose, or subject).\n- %s\n- Max %d characters.\n\nExamples:\n- Placeholder \"Blog\" + English article listing → Here are our latest articles\n- Placeholder \"Gcgu\" + English fitness app page → Get full control over your gym routine\n- Placeholder \"sdfsdfs\" + Romanian events page → Descoperă cele mai bune evenimente din Cluj-Napoca\n- Placeholder \"Services\" + English web design agency → Professional web design for growing businesses",
			(string) ( $context['post_title'] ?? '' ),
			(string) ( $context['post_slug'] ?? '' ),
			(string) ( $context['post_type'] ?? '' ),
			(string) ( $context['current_excerpt'] ?? '' ),
			self::content_language_rule(),
			$max_c
		);
	}

	/**
	 * AI rewrite of a generic page title based on content (not slug/title length).
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function suggest_title_generic_from_content( \WP_Post $post, int $post_id, array $settings ): array {
		$summary = Audit_Rules::extract_post_text_for_title( $post );
		if ( '' === $summary ) {
			return array(
				'ok'    => false,
				'error' => __( 'Add page content in the editor, click Update to save, then generate again.', 'boorsuc-seo' ),
			);
		}

		$title_max = (int) ( $settings['title_max_length'] ?? 60 );
		$ctx       = Audit_Rules::get_title_suggestion_context( $post );
		$ai_text   = '';
		$result    = array( 'ok' => false );

		if ( ! empty( $settings['ai_enabled'] ) ) {
			$result = self::request_suggestion(
				array(
					'issue_code'         => 'title_generic',
					'apply_mode'         => 'post_title',
					'issue_message'      => __( 'Title is too generic for search.', 'boorsuc-seo' ),
					'post_title'         => (string) $post->post_title,
					'post_slug'          => (string) $post->post_name,
					'post_type'          => (string) $post->post_type,
					'current_excerpt'    => self::truncate_text( $summary, 2500 ),
					'title_max_length'   => $title_max,
					'title_h1'           => (string) ( $ctx['h1'] ?? '' ),
					'title_duplicate_id' => (int) ( $ctx['duplicate_post_id'] ?? 0 ),
				),
				$settings
			);

			if ( ! empty( $result['ok'] ) ) {
				$ai_text = self::normalize_post_title_suggestion( (string) ( $result['text'] ?? '' ) );
				$ai_text = self::normalize_title_length( $ai_text, 12, $title_max );
				if ( '' !== $ai_text && null === Audit_Rules::validate_generic_title_rewrite( $ai_text, $post_id, $post, $settings ) ) {
					return array(
						'ok'         => true,
						'issue_code' => 'title_generic',
						'apply_mode' => 'post_title',
						'text'       => $ai_text,
						'source'     => 'ai',
					);
				}
			}
		}

		$fallback = self::build_topic_title_from_summary( $post, $post_id, $settings, $summary );
		if ( '' !== $fallback ) {
			return array(
				'ok'         => true,
				'issue_code' => 'title_generic',
				'apply_mode' => 'post_title',
				'text'       => $fallback,
				'source'     => empty( $settings['ai_enabled'] ) ? 'content' : 'content_fallback',
			);
		}

		$draft = '' !== $ai_text ? $ai_text : $fallback;
		if ( '' !== $draft && null === Audit_Rules::validate_generic_title_rewrite( $draft, $post_id, $post, $settings ) ) {
			return array(
				'ok'         => true,
				'issue_code' => 'title_generic',
				'apply_mode' => 'post_title',
				'text'       => $draft,
				'source'     => 'content_fallback',
			);
		}

		$error = __( 'Could not build a valid title from this content. Enable AI in settings or add more descriptive text to the page.', 'boorsuc-seo' );
		if ( ! empty( $settings['ai_enabled'] ) && empty( $result['ok'] ) ) {
			$error = (string) ( $result['error'] ?? $error );
		} elseif ( '' !== $ai_text ) {
			$error = (string) ( Audit_Rules::validate_generic_title_rewrite( $ai_text, $post_id, $post, $settings ) ?? $error );
		}

		return array(
			'ok'         => false,
			'error'      => $error,
			'draft_text' => $draft,
		);
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private static function build_excerpt_prompt( array $context ): string {
		$h1 = trim( (string) ( $context['title_h1'] ?? '' ) );
		$h1_line = '' !== $h1 ? "\nH1 in content: " . $h1 : '';

		return sprintf(
			"Issue code: missing_excerpt\nApply mode: post_excerpt\nPage title: %s\nPost type: %s%s\n\nPage content (read to understand the topic and language):\n%s\n\nTask: Write ONE post excerpt for archive listings, RSS, and social previews.\n\nRules:\n- 1–2 sentences: a hook, the core premise, and what the reader will learn (teaser value).\n- Summarize the article — do NOT copy the opening paragraph verbatim.\n- Do NOT repeat the page title or H1.\n- Plain text only: no HTML, no JSON, no quotes, no bullet lists.\n- Aim for about 40–50 words; max 260 characters.\n- %s\n\nExample:\n- Title \"5 steps to make a website\" + English article about DIY vs agencies → Tasked with rebuilding your company website? This guide explains why DIY builders often fall short and when hiring a web agency is the smarter choice.",
			(string) ( $context['post_title'] ?? '' ),
			(string) ( $context['post_type'] ?? '' ),
			$h1_line,
			(string) ( $context['current_excerpt'] ?? '' ),
			self::content_language_rule()
		);
	}

	/**
	 * Build a summary excerpt from page content (not a clipped opening paragraph).
	 *
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function suggest_excerpt_from_content( \WP_Post $post, int $post_id, array $settings ): array {
		$summary = Audit_Rules::extract_post_text_for_title( $post );
		if ( '' === $summary ) {
			return array(
				'ok'    => false,
				'error' => __( 'Add page content in the editor, click Update to save, then generate again.', 'boorsuc-seo' ),
			);
		}

		$ctx     = Audit_Rules::get_title_suggestion_context( $post );
		$ai_text = '';
		$result  = array( 'ok' => false );

		if ( ! empty( $settings['ai_enabled'] ) ) {
			$result = self::request_suggestion(
				array(
					'issue_code'      => 'missing_excerpt',
					'apply_mode'      => 'post_excerpt',
					'issue_message'   => __( 'No excerpt set — search/social snippets may use auto-trimmed content.', 'boorsuc-seo' ),
					'post_title'      => (string) $post->post_title,
					'post_type'       => (string) $post->post_type,
					'current_excerpt' => self::truncate_text( $summary, 2500 ),
					'title_h1'        => (string) ( $ctx['h1'] ?? '' ),
				),
				$settings
			);

			if ( ! empty( $result['ok'] ) ) {
				$ai_text = self::normalize_post_excerpt_suggestion( (string) ( $result['text'] ?? '' ) );
				if ( '' !== $ai_text && null === self::validate_suggested_excerpt( $ai_text, $post ) ) {
					return array(
						'ok'         => true,
						'issue_code' => 'missing_excerpt',
						'apply_mode' => 'post_excerpt',
						'text'       => $ai_text,
						'source'     => 'ai',
					);
				}
			}
		}

		$fallback = self::build_excerpt_from_page( $post, $post_id, $settings );
		if ( '' !== $fallback ) {
			return array(
				'ok'         => true,
				'issue_code' => 'missing_excerpt',
				'apply_mode' => 'post_excerpt',
				'text'       => $fallback,
				'source'     => empty( $settings['ai_enabled'] ) ? 'content' : 'content_fallback',
			);
		}

		$error = __( 'Could not build a valid excerpt from this content. Enable AI in settings or add more descriptive text to the page.', 'boorsuc-seo' );
		if ( ! empty( $settings['ai_enabled'] ) && empty( $result['ok'] ) ) {
			$error = (string) ( $result['error'] ?? $error );
		} elseif ( '' !== $ai_text ) {
			$error = (string) ( self::validate_suggested_excerpt( $ai_text, $post ) ?? $error );
		}

		return array(
			'ok'         => false,
			'error'      => $error,
			'draft_text' => '' !== $ai_text ? $ai_text : $fallback,
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function build_excerpt_from_page( \WP_Post $post, int $post_id, array $settings ): string {
		unset( $post_id, $settings );

		$summary = Audit_Rules::extract_post_text_for_title( $post );
		if ( '' === $summary ) {
			return '';
		}

		$scored = self::collect_scored_excerpt_sentences( $summary, $post );
		if ( empty( $scored ) ) {
			return '';
		}

		return self::compose_excerpt_from_sentences( $scored, $post, $summary );
	}

	/**
	 * @return array<int, array{sentence:string,score:int}>
	 */
	private static function collect_scored_excerpt_sentences( string $summary, \WP_Post $post ): array {
		$summary   = Content_Extractor::sanitize_title_source_text( $summary, $post );
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $summary, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $sentences ) || count( $sentences ) < 2 ) {
			$sentences = preg_split( '/\n+/u', $summary, -1, PREG_SPLIT_NO_EMPTY );
		}
		if ( ! is_array( $sentences ) || empty( $sentences ) ) {
			$sentences = array( $summary );
		}

		$scored = array();
		$seen   = array();
		foreach ( $sentences as $sentence ) {
			$sentence = trim( (string) $sentence );
			if ( '' === $sentence ) {
				continue;
			}
			$key = strtolower( preg_replace( '/\s+/', ' ', substr( $sentence, 0, 48 ) ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$score = self::score_sentence_for_excerpt( $sentence, $post );
			if ( $score <= 0 ) {
				continue;
			}
			$scored[] = array(
				'sentence' => $sentence,
				'score'    => $score,
			);
		}

		if ( empty( $scored ) ) {
			return array();
		}

		usort(
			$scored,
			static function ( array $a, array $b ): int {
				return $b['score'] <=> $a['score'];
			}
		);

		return $scored;
	}

	/**
	 * @param array<int, array{sentence:string,score:int}> $scored
	 */
	private static function compose_excerpt_from_sentences( array $scored, \WP_Post $post, string $summary ): string {
		$chosen   = array();
		$length   = 0;
		$max_len  = 260;
		$body_open = self::normalize_excerpt_compare_key( substr( Content_Extractor::sanitize_title_source_text( $summary, $post ), 0, 120 ) );

		foreach ( $scored as $row ) {
			$sentence = trim( (string) $row['sentence'] );
			if ( '' === $sentence || self::excerpt_repeats_headline( $sentence, $post ) ) {
				continue;
			}
			if ( self::excerpt_matches_body_opening( $sentence, $body_open ) ) {
				continue;
			}
			if ( self::sentence_is_hook_only( $sentence ) && count( $chosen ) === 0 ) {
				continue;
			}
			$chosen[] = $sentence;
			$length  += ( function_exists( 'mb_strlen' ) ? mb_strlen( $sentence ) : strlen( $sentence ) ) + 1;
			if ( $length >= 120 || count( $chosen ) >= 2 ) {
				break;
			}
		}

		if ( empty( $chosen ) ) {
			foreach ( $scored as $row ) {
				$sentence = trim( (string) $row['sentence'] );
				if ( '' === $sentence || self::excerpt_repeats_headline( $sentence, $post ) ) {
					continue;
				}
				$chosen[] = $sentence;
				break;
			}
		}

		if ( empty( $chosen ) ) {
			return '';
		}

		$excerpt = self::normalize_post_excerpt_suggestion( implode( ' ', $chosen ) );
		if ( '' === $excerpt || null !== self::validate_suggested_excerpt( $excerpt, $post ) ) {
			$excerpt = self::normalize_post_excerpt_suggestion( (string) $chosen[0] );
		}

		return $excerpt;
	}

	private static function score_sentence_for_excerpt( string $sentence, \WP_Post $post ): int {
		$score = Content_Extractor::score_sentence_for_title( $sentence, $post );
		if ( $score <= 0 ) {
			return $score;
		}

		if ( self::excerpt_repeats_headline( $sentence, $post ) ) {
			return -40;
		}

		if ( self::sentence_is_hook_only( $sentence ) ) {
			$score -= 35;
		}

		if ( str_contains( $sentence, ':' ) && Audit_Rules::count_title_words( $sentence ) >= 6 ) {
			$score += 25;
		}

		if ( preg_match( '/\b(?:learn|discover|explains?|covers|outlines|walks through|guide|tips|benefits|why|how to)\b/i', $sentence ) ) {
			$score += 15;
		}

		$words = Audit_Rules::count_title_words( $sentence );
		if ( $words >= 8 && $words <= 35 ) {
			$score += 10;
		}

		return $score;
	}

	private static function sentence_is_hook_only( string $sentence ): bool {
		$sentence = trim( $sentence );
		if ( '' === $sentence ) {
			return true;
		}

		$questions = substr_count( $sentence, '?' );
		if ( $questions >= 2 && ! preg_match( '/\b(?:explains?|explore|covers|learn|discover|guide|walks|shows|outlines|discusses)\b/i', $sentence ) ) {
			return true;
		}

		if ( $questions >= 1 && Audit_Rules::count_title_words( $sentence ) < 14 && ! str_contains( $sentence, ':' ) ) {
			$lower = strtolower( $sentence );
			if ( preg_match( '/\b(?:you\'re|you are|are you|do you|have you|in charge)\b/', $lower ) ) {
				return true;
			}
		}

		return false;
	}

	private static function excerpt_repeats_headline( string $excerpt, \WP_Post $post ): bool {
		$excerpt = trim( $excerpt );
		if ( '' === $excerpt ) {
			return false;
		}

		$title = get_the_title( $post );
		if ( '' !== $title && self::texts_align_for_excerpt( $title, $excerpt ) ) {
			return true;
		}

		$html = Content_Extractor::extract_html_for_post( $post );
		$h1   = Audit_Rules::extract_primary_heading_text( $html );
		if ( '' !== $h1 && self::texts_align_for_excerpt( $h1, $excerpt ) ) {
			return true;
		}

		return false;
	}

	private static function texts_align_for_excerpt( string $a, string $b ): bool {
		$a = Audit_Rules::normalize_title_compare( $a );
		$b = Audit_Rules::normalize_title_compare( $b );
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		if ( false !== strpos( $a, $b ) || false !== strpos( $b, $a ) ) {
			return true;
		}
		$pct = 0.0;
		similar_text( $a, $b, $pct );

		return $pct >= 55.0;
	}

	private static function excerpt_matches_body_opening( string $excerpt, string $body_open ): bool {
		$excerpt_key = self::normalize_excerpt_compare_key( substr( $excerpt, 0, 100 ) );
		if ( '' === $excerpt_key || '' === $body_open ) {
			return false;
		}

		$body_prefix = substr( $body_open, 0, 80 );
		if ( 0 === strpos( $body_open, $excerpt_key ) || 0 === strpos( $excerpt_key, $body_prefix ) ) {
			return true;
		}

		$pct = 0.0;
		similar_text( $excerpt_key, substr( $body_open, 0, max( 80, strlen( $excerpt_key ) ) ), $pct );

		return $pct >= 85.0;
	}

	private static function normalize_excerpt_compare_key( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = strtolower( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) ) );

		return is_string( $text ) ? $text : '';
	}

	private static function normalize_post_excerpt_suggestion( string $raw ): string {
		$raw = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$raw = trim( wp_strip_all_tags( $raw ) );
		$raw = preg_replace( '/\s+/', ' ', $raw );
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return '';
		}

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $raw ) > 260 ) {
			$raw = Frontend::clip_description( $raw, 260 );
		} elseif ( strlen( $raw ) > 260 ) {
			$raw = Frontend::clip_description( $raw, 260 );
		}

		return $raw;
	}

	/**
	 * @return string|null Error message or null if acceptable.
	 */
	private static function validate_suggested_excerpt( string $excerpt, \WP_Post $post ): ?string {
		$excerpt = self::normalize_post_excerpt_suggestion( $excerpt );
		if ( '' === $excerpt ) {
			return __( 'Excerpt cannot be empty.', 'boorsuc-seo' );
		}

		if ( self::excerpt_repeats_headline( $excerpt, $post ) ) {
			return __( 'Excerpt repeats the page title or H1. Summarize the content instead.', 'boorsuc-seo' );
		}

		$words = Audit_Rules::count_title_words( $excerpt );
		if ( $words < 8 ) {
			return __( 'Excerpt is too short. Write 1–2 sentences that summarize what the reader will learn.', 'boorsuc-seo' );
		}

		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $excerpt ) : strlen( $excerpt );
		if ( $len < 40 ) {
			return __( 'Excerpt is too short. Add more context about the article topic.', 'boorsuc-seo' );
		}

		$summary = Audit_Rules::extract_post_text_for_title( $post );
		if ( '' !== $summary && self::excerpt_matches_body_opening( $excerpt, self::normalize_excerpt_compare_key( substr( $summary, 0, 120 ) ) ) ) {
			return __( 'Excerpt copies the opening paragraph. Summarize the article instead.', 'boorsuc-seo' );
		}

		if ( Content_Extractor::is_title_boilerplate( $excerpt ) || Content_Extractor::looks_like_gibberish_phrase( $excerpt ) ) {
			return __( 'Excerpt still reads like placeholder or template text. Use a specific summary from the page.', 'boorsuc-seo' );
		}

		return null;
	}

	/**
	 * Content-based title when AI is off or returns an invalid/generic title.
	 *
	 * @param array<string, mixed> $settings
	 */
	private static function build_topic_title_from_summary( \WP_Post $post, int $post_id, array $settings, string $summary ): string {
		$title_max = (int) ( $settings['title_max_length'] ?? 60 );
		$summary   = Content_Extractor::sanitize_title_source_text( trim( $summary ), $post );
		if ( '' === $summary ) {
			return '';
		}

		$summary    = Content_Extractor::build_title_focused_passage( $summary, $post );
		$candidates = array();
		$sentence   = Content_Extractor::best_sentence_for_title( $summary, $post );
		if ( '' === $sentence ) {
			$sentence = self::first_sentence_from_text( $summary, $post );
		}
		if ( '' !== $sentence ) {
			$candidates[] = self::normalize_title_length( $sentence, 12, $title_max );
		}

		$phrase = self::phrase_from_summary_for_title( $summary, 3, 12, $title_max );
		if ( '' !== $phrase ) {
			$candidates[] = $phrase;
			$candidates[] = self::normalize_title_length(
				trim( __( 'Guide to', 'boorsuc-seo' ) . ' ' . $phrase ),
				12,
				$title_max
			);
		}

		$words = preg_split( '/\s+/u', $summary );
		if ( ! is_array( $words ) || empty( $words ) ) {
			$words = preg_split( '/\s+/', $summary );
		}
		$words = is_array( $words ) ? array_values( array_filter( $words ) ) : array();
		if ( ! empty( $words ) ) {
			$chunk = self::expand_phrase_to_minimums(
				implode( ' ', array_slice( $words, 0, min( 10, count( $words ) ) ) ),
				$words,
				3,
				12
			);
			if ( '' !== $chunk ) {
				$candidates[] = self::normalize_title_length( $chunk, 12, $title_max );
			}
		}

		foreach ( $candidates as $candidate ) {
			$candidate = trim( $candidate );
			if ( preg_match( '/^are a\b/i', $candidate ) ) {
				$candidate = 'We ' . $candidate;
			}
			if ( '' === $candidate || Content_Extractor::is_title_boilerplate( $candidate ) ) {
				continue;
			}
			$candidate = self::disambiguate_title_if_duplicate( $candidate, $post_id, $settings );
			$candidate = self::normalize_title_length( $candidate, 12, $title_max );
			if ( null === Audit_Rules::validate_generic_title_rewrite( $candidate, $post_id, $post, $settings ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function resolve_title_suggestion_response( \WP_Post $post, int $post_id, string $issue_code, array $settings ): array {
		$summary = Content_Extractor::sanitize_for_context( Audit_Rules::extract_post_text_for_post( $post ) );
		if ( Content_Extractor::is_block_metadata_garbage( $summary ) || Content_Extractor::is_elementor_metadata_garbage( $summary ) ) {
			$summary = '';
		}
		if ( '' === $summary ) {
			return array(
				'ok'    => false,
				'error' => __( 'No saved content found for this post. Click Update in the editor to save your text, then run Generate again.', 'boorsuc-seo' ),
			);
		}

		// For title_short: prefer improving the existing title/H1 instead of replacing it with the first sentence.
		if ( 'title_short' === $issue_code ) {
			$ctx       = Audit_Rules::get_title_suggestion_context( $post );
			$min_len   = (int) ( $settings['title_min_length'] ?? 30 );
			$max_len   = (int) ( $settings['title_max_length'] ?? 60 );
			$min_words = (int) ( $settings['title_min_words'] ?? 4 );
			$focus     = trim( (string) ( $ctx['content_summary'] ?? '' ) );
			if ( '' === $focus ) {
				$focus = $summary;
			}

			$base = trim( (string) $post->post_title );
			if ( '' === $base ) {
				$base = trim( (string) ( $ctx['h1'] ?? '' ) );
			}

			if ( '' !== $base ) {
				$candidate = self::finalize_title_candidate( $base, $focus, $post_id, $settings, $min_words, $min_len, $max_len );
				if ( '' !== $candidate && null === Audit_Rules::validate_suggested_title( $candidate, $post_id, $settings ) ) {
					return array(
						'ok'         => true,
						'issue_code' => $issue_code,
						'apply_mode' => 'post_title',
						'text'       => $candidate,
						'source'     => 'rules',
					);
				}
			}
		}

		$built = self::build_ranking_title_from_page( $post, $post_id, $settings );
		if ( '' === $built ) {
			$built = self::build_ranking_title_last_resort( $post, $post_id, $settings );
		}
		if ( '' === $built ) {
			$built = self::build_guaranteed_title( $post, $post_id, $settings, $summary );
		}
		if ( '' === $built ) {
			return array(
				'ok'    => false,
				'error' => __( 'Could not build a valid title from this content. Add at least one full sentence (30+ characters), save the post, then try again.', 'boorsuc-seo' ),
			);
		}

		$title_err = Audit_Rules::validate_suggested_title( $built, $post_id, $settings );
		if ( null !== $title_err ) {
			return array(
				'ok'    => false,
				'error' => $title_err,
			);
		}

		return array(
			'ok'         => true,
			'issue_code' => $issue_code,
			'apply_mode' => 'post_title',
			'text'       => $built,
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function build_ranking_title_from_page( \WP_Post $post, int $post_id, array $settings ): string {
		$ctx       = Audit_Rules::get_title_suggestion_context( $post );
		$min_len   = (int) ( $settings['title_min_length'] ?? 30 );
		$max_len   = (int) ( $settings['title_max_length'] ?? 60 );
		$min_words = (int) ( $settings['title_min_words'] ?? 4 );
		$summary   = trim( (string) ( $ctx['content_summary'] ?? '' ) );
		$heading   = trim( (string) ( $ctx['h1'] ?? '' ) );

		$candidates = array();
		$phrase     = self::phrase_from_summary_for_title( $summary, $min_words, $min_len, $max_len );
		if ( '' !== $phrase ) {
			$candidates[] = $phrase;
		}

		$sentence = self::first_sentence_from_text( $summary );
		if ( '' !== $sentence ) {
			$candidates[] = self::phrase_from_summary_for_title( $sentence, $min_words, $min_len, $max_len );
		}

		if ( '' !== $heading && ! Audit_Rules::title_is_generic( $heading ) && Audit_Rules::count_title_words( $heading ) >= $min_words ) {
			$candidates[] = $heading;
		}

		$slug_title = self::title_from_post_slug( $post, $min_words, $min_len, $max_len );
		if ( '' !== $slug_title ) {
			$candidates[] = $slug_title;
		}

		foreach ( $candidates as $candidate ) {
			$candidate = self::finalize_title_candidate( $candidate, $summary, $post_id, $settings, $min_words, $min_len, $max_len );
			if ( null === Audit_Rules::validate_suggested_title( $candidate, $post_id, $settings ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function build_ranking_title_last_resort( \WP_Post $post, int $post_id, array $settings ): string {
		$ctx       = Audit_Rules::get_title_suggestion_context( $post );
		$min_len   = (int) ( $settings['title_min_length'] ?? 30 );
		$max_len   = (int) ( $settings['title_max_length'] ?? 60 );
		$min_words = (int) ( $settings['title_min_words'] ?? 4 );
		$summary   = trim( (string) ( $ctx['content_summary'] ?? '' ) );

		$words = preg_split( '/\s+/u', $summary );
		if ( ! is_array( $words ) || empty( $words ) ) {
			$words = preg_split( '/\s+/', $summary );
		}
		$words = is_array( $words ) ? array_values( array_filter( $words ) ) : array();

		$topic = self::phrase_from_summary_for_title( $summary, $min_words, $min_len, 120 );
		if ( '' === $topic && ! empty( $words ) ) {
			$topic = self::expand_phrase_to_minimums( implode( ' ', array_slice( $words, 0, min( 8, count( $words ) ) ) ), $words, $min_words, $min_len );
		}
		if ( '' === $topic ) {
			$topic = self::title_from_post_slug( $post, $min_words, $min_len, 120 );
		}
		if ( '' === $topic ) {
			return '';
		}

		$prefixes = array(
			__( 'Guide to', 'boorsuc-seo' ),
			__( 'Complete guide to', 'boorsuc-seo' ),
		);
		foreach ( $prefixes as $prefix ) {
			$candidate = self::finalize_title_candidate(
				trim( $prefix . ' ' . $topic ),
				$summary,
				$post_id,
				$settings,
				$min_words,
				$min_len,
				$max_len
			);
			if ( null === Audit_Rules::validate_suggested_title( $candidate, $post_id, $settings ) ) {
				return $candidate;
			}
		}

		$candidate = self::finalize_title_candidate( $topic, $summary, $post_id, $settings, $min_words, $min_len, $max_len );
		if ( null === Audit_Rules::validate_suggested_title( $candidate, $post_id, $settings ) ) {
			return $candidate;
		}

		return '';
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function finalize_title_candidate( string $candidate, string $summary, int $post_id, array $settings, int $min_words, int $min_len, int $max_len ): string {
		$candidate = self::normalize_post_title_suggestion( $candidate );
		$candidate = self::normalize_title_opening( $candidate );
		$candidate = self::pad_title_to_minimums( $candidate, $summary, $min_words, $min_len );
		$candidate = self::normalize_title_opening( $candidate );
		$candidate = self::disambiguate_title_if_duplicate( $candidate, $post_id, $settings );
		return self::normalize_title_length( $candidate, $min_len, $max_len );
	}

	private static function title_from_post_slug( \WP_Post $post, int $min_words, int $min_len, int $max_len ): string {
		$slug = trim( str_replace( array( '-', '_' ), ' ', (string) $post->post_name ) );
		$slug = preg_replace( '/\s+/', ' ', $slug );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return '';
		}
		$slug = ucwords( strtolower( $slug ) );
		if ( Audit_Rules::title_is_generic( $slug ) ) {
			return '';
		}
		if ( Audit_Rules::count_title_words( $slug ) < $min_words ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $slug ) < $min_len ) {
			return '';
		}
		return self::normalize_title_length( $slug, $min_len, $max_len );
	}

	private static function normalize_post_title_suggestion( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}

		if ( preg_match( '/post_title\s*:\s*["\']?(.+?)["\']?\s*$/is', $raw, $match ) ) {
			$raw = trim( (string) $match[1] );
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line || 0 === stripos( $line, 'post_' ) ) {
					continue;
				}
				$raw = $line;
				break;
			}
		}

		$raw = trim( $raw, " \t\n\r\0\x0B\"'" );
		$raw = preg_replace( '/\s+/', ' ', $raw );
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		$raw = preg_replace( '/^(?:\d+\s+)+/u', '', $raw );
		$raw = preg_replace( '/\s+\d+\s+/u', ' ', $raw );
		if ( '' === $raw ) {
			return '';
		}

		$words = preg_split( '/\s+/u', $raw, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $words ) ) {
			$words = array_values(
				array_filter(
					$words,
					static function ( $w ): bool {
						return ! Content_Extractor::looks_like_gibberish_word( (string) $w );
					}
				)
			);
			$raw = implode( ' ', $words );
		}

		return trim( $raw );
	}

	private static function first_sentence_from_text( string $text, ?\WP_Post $post = null ): string {
		$best = Content_Extractor::best_sentence_for_title( $text, $post );
		if ( '' !== $best ) {
			return self::normalize_title_opening( $best );
		}

		$text = Content_Extractor::sanitize_title_source_text( $text, $post );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match_all( '/[^.!?]+[.!?]+/u', $text, $sentences ) && ! empty( $sentences[0] ) ) {
			foreach ( $sentences[0] as $sentence ) {
				$sentence = trim( (string) $sentence );
				if ( '' === $sentence ) {
					continue;
				}
				if ( Content_Extractor::is_title_boilerplate( $sentence ) || Content_Extractor::looks_like_gibberish_phrase( $sentence ) ) {
					continue;
				}
				$probe = Content_Extractor::sanitize_for_context( $sentence );
				if ( '' !== $probe && ! Content_Extractor::looks_like_elementor_token( $probe ) && Audit_Rules::count_title_words( $probe ) >= 3 ) {
					return self::normalize_title_opening( trim( $probe, " \t\n\r\0\x0B." ) );
				}
			}
		}
		if ( preg_match( '/^(.+?[.!?])(?:\s|$)/u', $text, $match ) ) {
			return self::normalize_title_opening( trim( (string) $match[1], " \t\n\r\0\x0B." ) );
		}
		return self::normalize_title_opening( $text );
	}

	private static function phrase_from_summary_for_title( string $summary, int $min_words, int $min_len, int $max_len ): string {
		$summary = Content_Extractor::sanitize_for_context( $summary );
		if ( '' === $summary ) {
			return '';
		}

		$words = preg_split( '/\s+/u', $summary );
		if ( ! is_array( $words ) || empty( $words ) ) {
			$words = preg_split( '/\s+/', $summary );
		}
		if ( ! is_array( $words ) ) {
			return '';
		}

		$words  = array_values(
			array_filter(
				$words,
				static function ( $w ) {
					$w = trim( (string) $w );
					return '' !== $w && ! Content_Extractor::looks_like_elementor_token( $w );
				}
			)
		);
		if ( empty( $words ) ) {
			return '';
		}

		$best_phrase = '';
		$best_score  = -1000;
		$max_offset  = min( 4, max( 0, count( $words ) - $min_words ) );

		for ( $offset = 0; $offset <= $max_offset; $offset++ ) {
			$window_words = array_slice( $words, $offset );
			if ( empty( $window_words ) ) {
				continue;
			}

			$limit  = min( 15, count( $window_words ) );
			$start  = min( $min_words, $limit );
			$phrase = '';
			for ( $i = $start; $i <= $limit; $i++ ) {
				$phrase = implode( ' ', array_slice( $window_words, 0, $i ) );
				if ( function_exists( 'mb_strlen' ) ) {
					$len = mb_strlen( $phrase );
				} else {
					$len = strlen( $phrase );
				}
				if ( $len >= $min_len ) {
					break;
				}
			}
			if ( '' === $phrase ) {
				$phrase = implode( ' ', array_slice( $window_words, 0, $limit ) );
			}

			$phrase = self::expand_phrase_to_minimums( $phrase, $window_words, $min_words, $min_len );
			$phrase = self::normalize_title_opening( $phrase );
			if ( '' === $phrase ) {
				continue;
			}
			$phrase = self::normalize_title_length( $phrase, $min_len, $max_len );

			$score = Content_Extractor::score_sentence_for_title( $phrase );
			if ( self::has_weak_title_opening( $phrase ) ) {
				$score -= 25;
			}

			if ( $score > $best_score ) {
				$best_score  = $score;
				$best_phrase = $phrase;
			}
		}

		return $best_phrase;
	}

	private static function normalize_title_opening( string $title ): string {
		$title = trim( preg_replace( '/\s+/u', ' ', $title ) );
		if ( '' === $title ) {
			return '';
		}

		$clean = preg_replace(
			'/^(?:in\s+today(?:\'|’)?s(?:\s+\w+){0,3}|today(?:\'|’)?s(?:\s+\w+){0,3}|in\s+this(?:\s+\w+){0,2}|in\s+our(?:\s+\w+){0,2}|currently|nowadays)\s+/iu',
			'',
			$title
		);
		$clean = is_string( $clean ) ? trim( preg_replace( '/\s+/u', ' ', $clean ) ) : '';

		if ( '' === $clean ) {
			return $title;
		}
		if ( Audit_Rules::count_title_words( $clean ) < 3 ) {
			return $title;
		}

		return $clean;
	}

	private static function has_weak_title_opening( string $title ): bool {
		return (bool) preg_match(
			'/^(?:in\s+today(?:\'|’)?s|today(?:\'|’)?s|in\s+this|in\s+our|currently|nowadays)\b/iu',
			trim( $title )
		);
	}

	/**
	 * @param string[] $words
	 */
	private static function expand_phrase_to_minimums( string $phrase, array $words, int $min_words, int $min_len ): string {
		$phrase = trim( preg_replace( '/\s+/u', ' ', $phrase ) );
		$index  = Audit_Rules::count_title_words( $phrase );

		while ( Audit_Rules::count_title_words( $phrase ) < $min_words && $index < count( $words ) ) {
			$phrase .= ( '' === $phrase ? '' : ' ' ) . $words[ $index ];
			++$index;
		}

		if ( function_exists( 'mb_strlen' ) ) {
			$len = mb_strlen( $phrase );
		} else {
			$len = strlen( $phrase );
		}

		while ( $len < $min_len && $index < count( $words ) ) {
			$phrase .= ( '' === $phrase ? '' : ' ' ) . $words[ $index ];
			++$index;
			if ( function_exists( 'mb_strlen' ) ) {
				$len = mb_strlen( $phrase );
			} else {
				$len = strlen( $phrase );
			}
		}

		$fillers = array(
			__( 'Overview', 'boorsuc-seo' ),
			__( 'Guide', 'boorsuc-seo' ),
			__( 'Article', 'boorsuc-seo' ),
			__( 'Details', 'boorsuc-seo' ),
		);
		$fill   = 0;
		$guards = 0;
		while ( Audit_Rules::count_title_words( $phrase ) < $min_words && $guards < 12 ) {
			$phrase = trim( $phrase . ' ' . $fillers[ $fill % count( $fillers ) ] );
			++$fill;
			++$guards;
		}

		if ( function_exists( 'mb_strlen' ) ) {
			$len = mb_strlen( $phrase );
		} else {
			$len = strlen( $phrase );
		}
		while ( $len < $min_len && $guards < 16 ) {
			$phrase = trim( $phrase . ' ' . $fillers[ $fill % count( $fillers ) ] );
			++$fill;
			++$guards;
			if ( function_exists( 'mb_strlen' ) ) {
				$len = mb_strlen( $phrase );
			} else {
				$len = strlen( $phrase );
			}
		}

		return trim( $phrase );
	}

	/**
	 * Always produce a valid title when we have any summary text.
	 *
	 * @param array<string, mixed> $settings
	 */
	private static function build_guaranteed_title( \WP_Post $post, int $post_id, array $settings, string $summary ): string {
		$min_len   = (int) ( $settings['title_min_length'] ?? 30 );
		$max_len   = (int) ( $settings['title_max_length'] ?? 60 );
		$min_words = (int) ( $settings['title_min_words'] ?? 4 );

		$words = preg_split( '/\s+/u', $summary );
		if ( ! is_array( $words ) || empty( $words ) ) {
			$words = preg_split( '/\s+/', $summary );
		}
		$words = is_array( $words ) ? array_values( array_filter( $words ) ) : array();
		if ( empty( $words ) ) {
			return '';
		}

		$base = self::expand_phrase_to_minimums(
			implode( ' ', array_slice( $words, 0, min( 12, count( $words ) ) ) ),
			$words,
			$min_words,
			$min_len
		);

		$slug_label = ucwords( trim( str_replace( array( '-', '_' ), ' ', (string) $post->post_name ) ) );
		$candidates = array();
		if ( '' !== $base ) {
			$candidates[] = $base;
			$candidates[] = trim( __( 'Guide to', 'boorsuc-seo' ) . ' ' . $base );
		}
		if ( '' !== $slug_label ) {
			$candidates[] = self::expand_phrase_to_minimums(
				trim( $slug_label . ' ' . implode( ' ', array_slice( $words, 0, min( 8, count( $words ) ) ) ) ),
				$words,
				$min_words,
				$min_len
			);
		}

		foreach ( $candidates as $candidate ) {
			if ( '' === trim( $candidate ) ) {
				continue;
			}
			$candidate = self::finalize_title_candidate( $candidate, $summary, $post_id, $settings, $min_words, $min_len, $max_len );
			if ( null === Audit_Rules::validate_suggested_title( $candidate, $post_id, $settings ) ) {
				return $candidate;
			}
			$with_id = self::finalize_title_candidate(
				$candidate . ' – ' . sprintf(
					/* translators: %d: post ID */
					__( 'Page %d', 'boorsuc-seo' ),
					$post_id
				),
				$summary,
				$post_id,
				$settings,
				$min_words,
				$min_len,
				$max_len
			);
			if ( null === Audit_Rules::validate_suggested_title( $with_id, $post_id, $settings ) ) {
				return $with_id;
			}
		}

		$fallback = self::expand_phrase_to_minimums(
			trim( __( 'Complete guide to', 'boorsuc-seo' ) . ' ' . implode( ' ', array_slice( $words, 0, min( 8, count( $words ) ) ) ) ),
			$words,
			$min_words,
			$min_len
		);
		$fallback = self::normalize_title_length( $fallback, $min_len, $max_len );
		if ( null === Audit_Rules::validate_suggested_title( $fallback, $post_id, $settings ) ) {
			return $fallback;
		}

		return '';
	}

	private static function pad_title_to_minimums( string $title, string $summary, int $min_words, int $min_len ): string {
		$title = trim( preg_replace( '/\s+/', ' ', $title ) );
		if ( '' === $title ) {
			return self::phrase_from_summary_for_title( $summary, $min_words, $min_len, 120 );
		}

		$word_count = Audit_Rules::count_title_words( $title );
		$len        = Audit_Rules::title_char_length( $title );

		if ( $word_count >= $min_words && $len >= $min_len ) {
			return $title;
		}

		$extra = self::phrase_from_summary_for_title( $summary, $min_words, $min_len, 120 );
		if ( '' === $extra ) {
			return $title;
		}

		if ( $word_count < $min_words ) {
			return $extra;
		}

		// If we already have enough words but the title is short by character count,
		// extend it with contextual words instead of replacing it.
		if ( $len < $min_len ) {
			$lc_title = strtolower( trim( wp_strip_all_tags( $title ) ) );
			$lc_extra = strtolower( trim( wp_strip_all_tags( $extra ) ) );
			if ( '' !== $lc_title && '' !== $lc_extra ) {
				if ( false !== strpos( $lc_extra, $lc_title ) ) {
					return $extra;
				}
				if ( false !== strpos( $lc_title, $lc_extra ) ) {
					return $title;
				}
			}
			return trim( $title . ' – ' . $extra );
		}

		return $title;
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function disambiguate_title_if_duplicate( string $title, int $post_id, array $settings ): string {
		$title = trim( $title );
		if ( '' === $title || ! Audit_Rules::has_duplicate_title( $title, $post_id, $settings ) ) {
			return $title;
		}

		$suffix   = ' – ' . sprintf(
			/* translators: %d: post ID */
			__( 'Page %d', 'boorsuc-seo' ),
			$post_id
		);
		$combined = $title . $suffix;
		return self::normalize_title_length( $combined, 10, (int) ( $settings['title_max_length'] ?? 60 ) );
	}

	private static function normalize_title_length( string $title, int $min_len, int $max_len ): string {
		$title = Audit_Rules::decode_title_entities( $title );
		$title = preg_replace( '/\s+/', ' ', trim( $title ) );
		$title = is_string( $title ) ? $title : '';
		if ( '' === $title ) {
			return '';
		}

		$len = Audit_Rules::title_char_length( $title );
		if ( $len <= $max_len ) {
			return $title;
		}

		$truncated = self::truncate_on_word_boundary( $title, $max_len );
		if ( '' !== $truncated ) {
			return rtrim( $truncated, " \t\n\r\0\x0B-–—:;,." );
		}

		if ( function_exists( 'mb_substr' ) ) {
			return rtrim( mb_substr( $title, 0, $max_len ), " \t\n\r\0\x0B-–—:;,." );
		}

		return rtrim( substr( $title, 0, $max_len ), " \t\n\r\0\x0B-–—:;,." );
	}

	private static function truncate_on_word_boundary( string $text, int $max_len ): string {
		if ( $max_len <= 0 ) {
			return '';
		}
		$short = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max_len ) : substr( $text, 0, $max_len );
		if ( ! is_string( $short ) || '' === $short ) {
			return '';
		}
		$last_space = strrpos( $short, ' ' );
		if ( false === $last_space || $last_space < (int) floor( $max_len * 0.6 ) ) {
			return $short;
		}
		return substr( $short, 0, $last_space );
	}

	/**
	 * @param array<string, mixed> $json
	 * @return array<int, array<string, mixed>>
	 */
	private static function extract_image_alt_rows_from_json( array $json ): array {
		if ( isset( $json['image_alt_map'] ) ) {
			$map = $json['image_alt_map'];
			if ( is_string( $map ) ) {
				$decoded = json_decode( $map, true );
				$map     = is_array( $decoded ) ? $decoded : array();
			}
			if ( is_array( $map ) && self::is_image_alt_row_list( $map ) ) {
				return $map;
			}
		}
		if ( self::is_image_alt_row_list( $json ) ) {
			return $json;
		}
		return array();
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 */
	private static function is_image_alt_row_list( array $rows ): bool {
		if ( empty( $rows ) ) {
			return false;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return false;
			}
			if ( ! isset( $row['id'] ) && ! isset( $row['alt'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 */
	private static function format_image_alt_suggestion_display( array $rows ): string {
		$lines = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id  = (int) ( $row['id'] ?? 0 );
			$alt = trim( sanitize_text_field( (string) ( $row['alt'] ?? '' ) ) );
			if ( '' === $alt ) {
				continue;
			}
			$url = '';
			if ( $id > 0 ) {
				$attachment_url = wp_get_attachment_url( $id );
				$url            = is_string( $attachment_url ) ? $attachment_url : '';
			}
			if ( '' === $url ) {
				$url = trim( (string) ( $row['url'] ?? '' ) );
			}
			if ( '' === $url && $id > 0 ) {
				$attachment_url = wp_get_attachment_url( $id );
				$url              = is_string( $attachment_url ) ? $attachment_url : '';
			}
			if ( '' === $url ) {
				continue;
			}
			$lines[] = $url . ' | ' . $alt;
		}
		return implode( "\n", $lines );
	}

	/**
	 * @return array<int, array{id:int,alt:string}>
	 */
	private static function parse_image_alt_apply_content( string $content ): array {
		$content = trim( $content );
		if ( '' === $content ) {
			return array();
		}

		$decoded = self::decode_json_from_text( $content );
		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['image_alt_map'] ) && is_array( $decoded['image_alt_map'] ) ) {
				$decoded = $decoded['image_alt_map'];
			}
			if ( self::is_image_alt_row_list( $decoded ) ) {
				return self::sanitize_image_alt_rows( $decoded );
			}
		}

		$lines = preg_split( '/\r\n|\r|\n/', $content );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$rows = array();
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || false === strpos( $line, '|' ) ) {
				continue;
			}
			$parts = explode( '|', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$left         = trim( (string) $parts[0] );
			$alt          = trim( sanitize_text_field( (string) $parts[1] ) );
			if ( '' === $alt ) {
				continue;
			}
			$id         = 0;
			$url        = '';
			$is_unknown = (bool) preg_match( '/^\(unknown image\)$/i', $left );
			if ( preg_match( '/^\[(\d+)\]\s*(.*)$/i', $left, $m ) ) {
				$id   = (int) $m[1];
				$left = trim( (string) $m[2] );
			}
			if ( ! $is_unknown && '' !== $left ) {
				if ( filter_var( $left, FILTER_VALIDATE_URL ) ) {
					$url = esc_url_raw( $left );
				} elseif ( $id > 0 ) {
					$attachment_url = wp_get_attachment_url( $id );
					$url            = is_string( $attachment_url ) ? esc_url_raw( $attachment_url ) : '';
				}
			}
			if ( $id <= 0 && '' !== $url ) {
				$id = self::attachment_id_from_url( $url );
			}
			$rows[] = array(
				'id'  => $id,
				'url' => $url,
				'alt' => $alt,
			);
		}

		return $rows;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<int, array{id:int,alt:string,url?:string}>
	 */
	private static function sanitize_image_alt_rows( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id  = (int) ( $row['id'] ?? 0 );
			$url = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ) );
			$alt = sanitize_text_field( (string) ( $row['alt'] ?? '' ) );
			if ( $id <= 0 && '' !== $url ) {
				$id = self::attachment_id_from_url( $url );
			}
			if ( $id > 0 && '' !== $alt ) {
				$out[] = array(
					'id'  => $id,
					'url' => $url,
					'alt' => $alt,
				);
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed>|null $issue
	 * @return array<int, array{id:int,alt:string,url?:string}>
	 */
	private static function enrich_image_alt_rows_from_issue( array $rows, ?array $issue ): array {
		if ( empty( $rows ) ) {
			return array();
		}

		$issue_images = self::normalized_issue_images( $issue );
		$out          = array();

		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id  = (int) ( $row['id'] ?? 0 );
			$url = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ) );
			$alt = sanitize_text_field( (string) ( $row['alt'] ?? '' ) );
			if ( '' === $alt ) {
				continue;
			}

			if ( $id <= 0 && '' !== $url ) {
				$id = self::attachment_id_from_url( $url );
			}

			if ( $id <= 0 && isset( $issue_images[ $index ] ) ) {
				$id  = (int) ( $issue_images[ $index ]['id'] ?? 0 );
				$url = '' !== $url ? $url : esc_url_raw( (string) ( $issue_images[ $index ]['url'] ?? '' ) );
				if ( $id <= 0 && '' !== $url ) {
					$id = self::attachment_id_from_url( $url );
				}
			}

			if ( $id <= 0 && 1 === count( $issue_images ) ) {
				$id  = (int) ( $issue_images[0]['id'] ?? 0 );
				$url = '' !== $url ? $url : esc_url_raw( (string) ( $issue_images[0]['url'] ?? '' ) );
				if ( $id <= 0 && '' !== $url ) {
					$id = self::attachment_id_from_url( $url );
				}
			}

			if ( $id > 0 ) {
				$out[] = array(
					'id'  => $id,
					'url' => $url,
					'alt' => $alt,
				);
			}
		}

		return self::sanitize_image_alt_rows( $out );
	}

	/**
	 * @param array<string, mixed> $issue
	 * @return array<string, mixed>
	 */
	private static function build_image_alt_suggestion_from_issue( \WP_Post $post, array $issue ): array {
		$rows = self::build_image_alt_rows_from_issue( $issue, $post );
		if ( empty( $rows ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'No images found for this issue.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'         => true,
			'issue_code' => 'missing_image_alt',
			'apply_mode' => 'image_alt_map',
			'text'       => self::format_image_alt_suggestion_display( $rows ),
			'source'     => 'rules',
		);
	}

	/**
	 * @param array<string, mixed>|null $issue
	 * @return array<int, array{id:int,url:string,label:string}>
	 */
	private static function normalized_issue_images( ?array $issue ): array {
		if ( ! is_array( $issue ) ) {
			return array();
		}

		$meta   = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
		$images = is_array( $meta['images'] ?? null ) ? $meta['images'] : array();
		$out    = array();
		$seen   = array();

		foreach ( $images as $img ) {
			if ( ! is_array( $img ) ) {
				continue;
			}

			$id  = (int) ( $img['id'] ?? 0 );
			$url = trim( (string) ( $img['url'] ?? '' ) );
			if ( $id <= 0 && '' !== $url ) {
				$id = self::attachment_id_from_url( $url );
			}
			if ( $id <= 0 && '' === $url ) {
				continue;
			}
			if ( $id > 0 && '' === $url ) {
				$attachment_url = wp_get_attachment_url( $id );
				$url            = is_string( $attachment_url ) ? $attachment_url : '';
			}

			$key = $id > 0 ? 'id:' . $id : 'url:' . esc_url_raw( $url );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$out[] = array(
				'id'    => $id,
				'url'   => $url,
				'label' => (string) ( $img['label'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $issue
	 * @return array<int, array{id:int,url:string,alt:string}>
	 */
	private static function build_image_alt_rows_from_issue( array $issue, \WP_Post $post ): array {
		$rows = array();
		foreach ( self::normalized_issue_images( $issue ) as $img ) {
			$id = (int) ( $img['id'] ?? 0 );
			if ( $id <= 0 ) {
				continue;
			}

			$alt = self::suggest_alt_for_attachment( $id, $post );
			if ( '' === $alt ) {
				continue;
			}

			$rows[] = array(
				'id'  => $id,
				'url' => (string) ( $img['url'] ?? '' ),
				'alt' => $alt,
			);
		}

		return self::sanitize_image_alt_rows( $rows );
	}

	/**
	 * @param array<string, mixed> $issue
	 * @return array<int, array<string, mixed>>
	 */
	private static function issue_images_for_prompt( array $issue ): array {
		return self::normalized_issue_images( $issue );
	}

	private static function suggest_alt_for_attachment( int $attachment_id, \WP_Post $post ): string {
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$alt = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		if ( '' !== $alt ) {
			return sanitize_text_field( $alt );
		}

		$title = trim( (string) get_the_title( $attachment_id ) );
		if ( '' !== $title && strtolower( $title ) !== strtolower( (string) $post->post_title ) ) {
			return sanitize_text_field( $title );
		}

		$file = get_attached_file( $attachment_id );
		if ( is_string( $file ) && '' !== $file ) {
			$base = pathinfo( $file, PATHINFO_FILENAME );
			$base = str_replace( array( '-', '_' ), ' ', (string) $base );
			$base = trim( preg_replace( '/\s+/', ' ', $base ) ?? '' );
			if ( '' !== $base ) {
				return sanitize_text_field( ucwords( $base ) );
			}
		}

		return sanitize_text_field( get_the_title( $post ) );
	}

	/**
	 * @param array<string, mixed> $issue
	 */
	private static function build_broken_link_suggestion( \WP_Post $post, array $issue ): string {
		$meta = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
		$url  = esc_url_raw( (string) ( $meta['url'] ?? '' ) );
		if ( '' === $url ) {
			return '';
		}

		$kind   = (string) ( $meta['kind'] ?? '' );
		$status = (string) ( $meta['message'] ?? '' );
		$action = 'remove_link';
		$note   = __( 'Remove this link from the content, or update the URL manually in the editor.', 'boorsuc-seo' );

		if ( 'upload_image' === $kind || self::is_uploads_media_url( $url ) ) {
			$action = 'replace_image';
			$note   = __( 'Remove the broken image from the content, then upload a new file or choose another image from the Media Library.', 'boorsuc-seo' );
		} elseif ( self::url_used_as_image_src( (string) $post->post_content, $url ) ) {
			$action = 'remove_image';
			$note   = __( 'Remove this broken image from the content (do not replace the whole post). Add a new image in the editor if needed.', 'boorsuc-seo' );
		}

		$lines   = array();
		$lines[] = $url . ' | ' . $action;
		if ( '' !== $status ) {
			$lines[] = __( 'Status:', 'boorsuc-seo' ) . ' ' . $status;
		}
		$lines[] = $note;
		return implode( "\n", $lines );
	}

	/**
	 * @return array{url:string,action:string}
	 */
	private static function parse_broken_link_apply_content( string $content ): array {
		$content = trim( $content );
		$out     = array(
			'url'    => '',
			'action' => 'remove_link',
		);
		if ( '' === $content ) {
			return $out;
		}

		$lines = preg_split( '/\r\n|\r|\n/', $content );
		if ( ! is_array( $lines ) ) {
			return $out;
		}

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || false === strpos( $line, '|' ) ) {
				continue;
			}
			if ( 0 === stripos( $line, 'status:' ) || 0 === stripos( $line, __( 'Status:', 'boorsuc-seo' ) ) ) {
				continue;
			}
			$parts = explode( '|', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$url = esc_url_raw( trim( (string) $parts[0] ) );
			if ( '' === $url ) {
				continue;
			}
			$action = sanitize_key( str_replace( ' ', '_', trim( (string) $parts[1] ) ) );
			if ( ! in_array( $action, array( 'remove_link', 'remove_image', 'replace_image' ), true ) ) {
				$action = false !== strpos( $action, 'image' ) ? 'remove_image' : 'remove_link';
			}
			$out['url']    = $url;
			$out['action'] = $action;
			return $out;
		}

		return $out;
	}

	private static function remove_broken_url_from_content( string $content, string $url ): string {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url || '' === trim( $content ) ) {
			return $content;
		}

		$variants = self::url_match_variants( $url );
		foreach ( $variants as $variant ) {
			$quoted = preg_quote( $variant, '#' );
			$content = (string) preg_replace(
				'#<a\b[^>]*\bhref=["\']' . $quoted . '["\'][^>]*>(.*?)</a>#is',
				'$1',
				$content
			);
			$content = (string) preg_replace(
				'#<img\b[^>]*\bsrc=["\']' . $quoted . '["\'][^>]*/?\s*>#i',
				'',
				$content
			);
		}

		if ( function_exists( 'parse_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$blocks  = parse_blocks( $content );
			$blocks  = self::filter_blocks_with_broken_url( $blocks, $variants );
			$content = serialize_blocks( $blocks );
		}

		$content = (string) preg_replace( "/\n{3,}/", "\n\n", $content );
		return trim( $content );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @param string[]                       $url_variants
	 * @return array<int, array<string, mixed>>
	 */
	private static function filter_blocks_with_broken_url( array $blocks, array $url_variants ): array {
		$filtered = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$inner = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
			if ( ! empty( $inner ) ) {
				$block['innerBlocks'] = self::filter_blocks_with_broken_url( $inner, $url_variants );
			}

			$haystack = wp_json_encode( $block );
			$haystack = is_string( $haystack ) ? $haystack : '';
			$remove   = false;
			foreach ( $url_variants as $variant ) {
				if ( '' !== $variant && false !== strpos( $haystack, $variant ) ) {
					$name = (string) ( $block['blockName'] ?? '' );
					if ( false !== strpos( $name, 'image' ) || false !== strpos( $haystack, '<img' ) ) {
						$remove = true;
						break;
					}
				}
			}

			if ( ! $remove ) {
				$filtered[] = $block;
			}
		}
		return $filtered;
	}

	/**
	 * @return string[]
	 */
	private static function url_match_variants( string $url ): array {
		$url      = esc_url_raw( trim( $url ) );
		$variants = array( $url );
		$decoded  = html_entity_decode( $url, ENT_QUOTES );
		if ( $decoded !== $url ) {
			$variants[] = esc_url_raw( $decoded );
		}
		$no_scheme = preg_replace( '#^https?://#i', '//', $url );
		if ( is_string( $no_scheme ) && $no_scheme !== $url ) {
			$variants[] = $no_scheme;
		}
		return array_values( array_unique( array_filter( $variants ) ) );
	}

	private static function urls_match( string $a, string $b ): bool {
		$a = esc_url_raw( trim( $a ) );
		$b = esc_url_raw( trim( $b ) );
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		foreach ( self::url_match_variants( $a ) as $variant ) {
			foreach ( self::url_match_variants( $b ) as $other ) {
				if ( $variant === $other ) {
					return true;
				}
			}
		}
		return false;
	}

	private static function is_uploads_media_url( string $url ): bool {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return false;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return false !== stripos( $path, '/wp-content/uploads/' );
	}

	private static function url_used_as_image_src( string $content, string $url ): bool {
		if ( '' === trim( $content ) || '' === trim( $url ) ) {
			return false;
		}
		foreach ( self::url_match_variants( $url ) as $variant ) {
			if ( preg_match( '#<img\b[^>]*\bsrc=["\']' . preg_quote( $variant, '#' ) . '["\']#i', $content ) ) {
				return true;
			}
		}
		return false;
	}

	private static function attachment_id_from_url( string $url ): int {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return 0;
		}
		$id = attachment_url_to_postid( $url );
		if ( $id > 0 ) {
			return $id;
		}
		return (int) url_to_postid( $url );
	}

	private static function thin_content_paragraph_target( int $missing_words ): int {
		if ( $missing_words <= 50 ) {
			return 1;
		}
		if ( $missing_words <= 140 ) {
			return 2;
		}
		return 3;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function suggest_missing_faq( \WP_Post $post, array $settings ): array {
		$fallback = self::build_faq_suggestions_from_content( $post );
		if ( empty( $settings['ai_enabled'] ) || ! Settings::has_ai_configured() ) {
			if ( '' === $fallback ) {
				return array(
					'ok'    => false,
					'error' => __( 'Could not build FAQ suggestions from this page content.', 'boorsuc-seo' ),
				);
			}
			return array(
				'ok'         => true,
				'issue_code' => 'missing_faq',
				'apply_mode' => 'faq_suggest_only',
				'text'       => $fallback,
				'source'     => 'content',
			);
		}

		$current      = Audit_Rules::extract_post_text_for_post( $post );
		$post_content = self::truncate_text( $current, 5000 );
		$result       = self::request_suggestion(
			array(
				'issue_code'      => 'missing_faq',
				'apply_mode'      => 'faq_suggest_only',
				'issue_message'   => __( 'No FAQ section found on this page.', 'boorsuc-seo' ),
				'issue_meta_json' => '{}',
				'post_title'      => (string) $post->post_title,
				'post_type'       => (string) $post->post_type,
				'post_excerpt'    => '',
				'post_content'    => $post_content,
				'current_excerpt' => '',
			),
			$settings
		);

		if ( empty( $result['ok'] ) ) {
			if ( '' !== $fallback ) {
				return array(
					'ok'         => true,
					'issue_code' => 'missing_faq',
					'apply_mode' => 'faq_suggest_only',
					'text'       => $fallback,
					'source'     => 'content_fallback',
				);
			}
			return $result;
		}

		$text  = self::normalize_suggestion_text( (string) ( $result['text'] ?? '' ), 'faq_suggest_only' );
		$pairs = Faq_Parser::parse_pairs_from_text( $text );
		if ( ! empty( $pairs ) ) {
			$text = Faq_Parser::format_pairs_display( $pairs );
		}
		if ( '' === $text && '' !== $fallback ) {
			$text = $fallback;
		}
		if ( '' === $text ) {
			return array(
				'ok'    => false,
				'error' => __( 'AI returned an empty FAQ suggestion.', 'boorsuc-seo' ),
			);
		}

		return array(
			'ok'         => true,
			'issue_code' => 'missing_faq',
			'apply_mode' => 'faq_suggest_only',
			'text'       => $text,
			'source'     => 'ai',
		);
	}

	/**
	 * @param array<string, mixed> $issue
	 * @param array<string, mixed> $settings
	 * @return array<string, mixed>
	 */
	private static function suggest_faq_schema( \WP_Post $post, array $issue, array $settings ): array {
		$meta  = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
		$pairs = Faq_Parser::sanitize_pairs( is_array( $meta['pairs'] ?? null ) ? $meta['pairs'] : array() );
		if ( empty( $pairs ) ) {
			$html  = Content_Extractor::extract_html_for_post( $post );
			$pairs = Faq_Parser::detect_pairs_for_post( $post, $html );
		}
		if ( count( $pairs ) < Faq_Parser::MIN_PAIRS_FOR_SCHEMA ) {
			return array(
				'ok'    => false,
				'error' => __( 'Could not detect enough FAQ content on this page for schema.', 'boorsuc-seo' ),
			);
		}

		$display = Faq_Parser::format_pairs_display( $pairs );
		if ( empty( $settings['ai_enabled'] ) || ! Settings::has_ai_configured() ) {
			return array(
				'ok'         => true,
				'issue_code' => 'missing_faq_schema',
				'apply_mode' => 'faq_schema',
				'text'       => $display,
				'source'     => 'content',
			);
		}

		$context_json = wp_json_encode( array_slice( $pairs, 0, 12 ) );
		$context_json = is_string( $context_json ) ? $context_json : '[]';
		$result       = self::request_suggestion(
			array(
				'issue_code'      => 'missing_faq_schema',
				'apply_mode'      => 'faq_schema',
				'issue_message'   => (string) ( $issue['message'] ?? '' ),
				'issue_meta_json' => $context_json,
				'post_title'      => (string) $post->post_title,
				'post_type'       => (string) $post->post_type,
				'post_excerpt'    => '',
				'post_content'    => '',
				'current_excerpt' => '',
			),
			$settings
		);

		if ( empty( $result['ok'] ) ) {
			return array(
				'ok'         => true,
				'issue_code' => 'missing_faq_schema',
				'apply_mode' => 'faq_schema',
				'text'       => $display,
				'source'     => 'content_fallback',
			);
		}

		$text = self::normalize_suggestion_text( (string) ( $result['text'] ?? '' ), 'faq_schema' );
		$clean_pairs = Faq_Parser::parse_pairs_from_text( $text );
		if ( count( $clean_pairs ) >= Faq_Parser::MIN_PAIRS_FOR_SCHEMA ) {
			$text = Faq_Parser::format_pairs_display( $clean_pairs );
		} else {
			$text = $display;
		}

		return array(
			'ok'         => true,
			'issue_code' => 'missing_faq_schema',
			'apply_mode' => 'faq_schema',
			'text'       => $text,
			'source'     => 'ai',
		);
	}

	private static function build_faq_suggestions_from_content( \WP_Post $post ): string {
		$html   = Content_Extractor::extract_html_for_post( $post );
		$text   = Content_Extractor::extract_text_for_post( $post );
		$title  = get_the_title( $post );
		$pairs  = array();
		$chunks = preg_split( '/\n{2,}/', $text );
		$chunks = is_array( $chunks ) ? $chunks : array();

		if ( preg_match_all( '/<h[2-4][^>]*>([^<]+)<\/h[2-4]>/i', $html, $headings ) ) {
			foreach ( array_slice( $headings[1], 0, 4 ) as $heading ) {
				$heading = trim( wp_strip_all_tags( (string) $heading ) );
				if ( '' === $heading || str_ends_with( $heading, '?' ) ) {
					continue;
				}
				$pairs[] = array(
					'question' => sprintf(
						/* translators: %s: topic from heading */
						__( 'What should I know about %s?', 'boorsuc-seo' ),
						rtrim( $heading, '.' )
					),
					'answer'   => sprintf(
						/* translators: %s: page title */
						__( 'See the "%s" section on this page for details based on our content.', 'boorsuc-seo' ),
						$title
					),
				);
			}
		}

		if ( count( $pairs ) < 3 && ! empty( $chunks[0] ) ) {
			$intro = self::truncate_text( trim( (string) $chunks[0] ), 220 );
			if ( '' !== $intro ) {
				$pairs[] = array(
					'question' => sprintf(
						/* translators: %s: page title */
						__( 'What is %s about?', 'boorsuc-seo' ),
						$title
					),
					'answer'   => $intro,
				);
			}
		}

		$pairs = Faq_Parser::sanitize_pairs( $pairs );
		if ( count( $pairs ) < 1 ) {
			return '';
		}

		return Faq_Parser::format_pairs_display( array_slice( $pairs, 0, 6 ) );
	}

	/**
	 * @param array<string, mixed>|null $issue
	 */
	private static function issue_has_faq_pairs( ?array $issue, string $content ): bool {
		if ( count( Faq_Parser::parse_pairs_from_text( $content ) ) >= Faq_Parser::MIN_PAIRS_FOR_SCHEMA ) {
			return true;
		}

		if ( ! is_array( $issue ) ) {
			return false;
		}

		$meta  = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
		$pairs = Faq_Parser::sanitize_pairs( is_array( $meta['pairs'] ?? null ) ? $meta['pairs'] : array() );

		return count( $pairs ) >= Faq_Parser::MIN_PAIRS_FOR_SCHEMA;
	}
}
