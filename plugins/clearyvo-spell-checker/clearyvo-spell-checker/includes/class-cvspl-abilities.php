<?php
/**
 * Abilities API (WordPress 6.9+): Spell Checker results for AI assistants (through the MCP Adapter), automation tools
 * and the REST API (/wp-json/wp-abilities/v1/), plus fixing a word on a page and accepting a word. The scan itself runs
 * in the browser (Spell Checker → Scan site), so the abilities read its last result. Same capability as the Spell
 * Checker screen (edit_others_posts); fixing also needs edit_post on that page.
 *
 * @package Clearyvo_Spell_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Abilities', false ) ) {
	/**
	 * Registers the clearyvo/spelling-* abilities.
	 */
	final class CVSPL_Abilities {

		const CATEGORY = 'clearyvo';

		/** Hook in, on WordPress 6.9+ only. */
		public static function init() {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				return;
			}
			add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ), 20 );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		}

		/** The Clearyvo framework registers the category; this is the fallback when an older copy of it runs. */
		public static function category() {
			if ( ! function_exists( 'wp_register_ability_category' ) ) {
				return;
			}
			if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
				return;
			}
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => 'Clearyvo Site Toolkit',
					'description' => 'Site audits and tools by the Clearyvo plugins: media, SEO, links, database, spelling and more.',
				)
			);
		}

		/** Same capability as the Spell Checker screen. */
		public static function can() {
			return current_user_can( CVSPL_Admin::CAP );
		}

		/**
		 * Ability meta.
		 *
		 * @param bool $readonly    Only reads.
		 * @param bool $destructive Changes content.
		 * @return array
		 */
		private static function meta( $readonly, $destructive = false ) {
			return array(
				'annotations'  => array(
					'readonly'    => $readonly,
					'destructive' => $destructive,
					'idempotent'  => true,
				),
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
			);
		}

		/**
		 * Register one ability unless another copy already did.
		 *
		 * @param string $name Ability name.
		 * @param array  $args Arguments.
		 */
		private static function add( $name, $args ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				return;
			}
			$args['category']            = self::CATEGORY;
			$args['permission_callback'] = array( __CLASS__, 'can' );
			wp_register_ability( $name, $args );
		}

		/** Register the abilities. */
		public static function register() {
			if ( function_exists( 'wp_has_ability_category' ) && ! wp_has_ability_category( self::CATEGORY ) ) {
				return;
			}
			$word = array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 80,
			);

			self::add(
				'clearyvo/spelling-summary',
				array(
					'label'            => 'Clearyvo Spell Checker: summary',
					'description'      => 'Result of the last spelling scan: when it ran, the language, the pages checked out of all pages, and how many unknown words were '
						. 'found on how many pages. The scan runs in WordPress (Spell Checker → Scan site); use clearyvo/spelling-words for the words. Read-only.',
					'input_schema'     => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'default'              => array(),
					),
					'output_schema'    => array(
						'type'       => 'object',
						'properties' => array(
							'scanned'     => array( 'type' => 'boolean' ),
							'finished_at' => array( 'type' => array( 'string', 'null' ) ),
							'language'    => array( 'type' => 'string' ),
							'pages'       => array( 'type' => 'integer' ),
							'site_pages'  => array( 'type' => 'integer' ),
							'words'       => array( 'type' => 'integer' ),
							'occurrences' => array( 'type' => 'integer' ),
							'on_pages'    => array( 'type' => 'integer' ),
							'admin'       => array( 'type' => 'string' ),
						),
					),
					'execute_callback' => array( __CLASS__, 'summary' ),
					'meta'             => self::meta( true ),
				)
			);

			self::add(
				'clearyvo/spelling-words',
				array(
					'label'            => 'Clearyvo Spell Checker: unknown words',
					'description'      => 'Words the last scan did not find in the dictionary, most frequent first, with the pages they are on (title, '
						. 'address, edit link, how many times, and the sentence around the word). Many are names or brand words: those can be '
						. 'accepted with clearyvo/spelling-accept; real typos fixed with clearyvo/spelling-fix. Read-only.',
					'input_schema'     => array(
						'type'                 => 'object',
						'properties'           => array(
							'search' => array( 'type' => 'string' ),
							'limit'  => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => 200,
								'default' => 50,
							),
							'offset' => array(
								'type'    => 'integer',
								'minimum' => 0,
								'default' => 0,
							),
						),
						'additionalProperties' => false,
						'default'              => array(),
					),
					'output_schema'    => array(
						'type'       => 'object',
						'properties' => array(
							'total' => array( 'type' => 'integer' ),
							'items' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'object' ),
							),
						),
					),
					'execute_callback' => array( __CLASS__, 'words' ),
					'meta'             => self::meta( true ),
				)
			);

			self::add(
				'clearyvo/spelling-fix',
				array(
					'label'            => 'Clearyvo Spell Checker: fix a word on a page',
					'description'      => 'Replaces a misspelled word with the correct one on one page or post (title, excerpt and text; not in code, link '
						. 'addresses or block settings), like the Fix button. dry_run: true only counts the places that would change. WordPress keeps '
						. 'a revision; with a Clearyvo plugin of the shared framework 3.8+ the change is also listed under Recent changes with Undo '
						. '(clearyvo/undo-change). Needs permission to edit that page.',
					'input_schema'     => array(
						'type'                 => 'object',
						'properties'           => array(
							'word'    => $word,
							'post_id' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'to'      => array(
								'type'      => 'string',
								'minLength' => 1,
								'maxLength' => 120,
							),
							'dry_run' => array(
								'type'    => 'boolean',
								'default' => false,
							),
						),
						'required'             => array( 'word', 'post_id', 'to' ),
						'additionalProperties' => false,
					),
					'output_schema'    => array(
						'type'       => 'object',
						'properties' => array(
							'dry_run'  => array( 'type' => 'boolean' ),
							'would_replace' => array( 'type' => 'integer' ),
							'replaced' => array( 'type' => 'integer' ),
							'edit_url' => array( 'type' => 'string' ),
						),
					),
					'execute_callback' => array( __CLASS__, 'fix' ),
					'meta'             => self::meta( false, true ),
				)
			);

			self::add(
				'clearyvo/spelling-accept',
				array(
					'label'            => 'Clearyvo Spell Checker: accept a word',
					'description'      => 'Marks a word as correct so it is no longer reported: "dictionary" adds it to the site\'s own dictionary (names, '
						. 'brands, product words – correct everywhere), "ignore" ignores it everywhere, or only on one page when post_id is given. '
						. 'Changes no page content.',
					'input_schema'     => array(
						'type'                 => 'object',
						'properties'           => array(
							'word'    => $word,
							'how'     => array(
								'type'    => 'string',
								'enum'    => array( 'dictionary', 'ignore' ),
								'default' => 'dictionary',
							),
							'post_id' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => 'With "ignore": only on this page.',
							),
							'dry_run' => array(
								'type'        => 'boolean',
								'default'     => false,
								'description' => 'Only tell what would happen.',
							),
						),
						'required'             => array( 'word' ),
						'additionalProperties' => false,
					),
					'output_schema'    => array(
						'type'       => 'object',
						'properties' => array(
							'word' => array( 'type' => 'string' ),
							'done' => array( 'type' => 'string' ),
						),
					),
					'execute_callback' => array( __CLASS__, 'accept' ),
					'meta'             => self::meta( false ),
				)
			);
		}

		/** Clearyvo/spelling-summary. */
		public static function summary() {
			$st  = CVSPL_Store::state();
			$tot = CVSPL_Store::totals();
			$done = ! empty( $st['finished'] );
			return array(
				'scanned'     => $done,
				'finished_at' => $done ? gmdate( 'c', (int) $st['finished'] ) : null,
				'language'    => (string) $st['lang'],
				'pages'       => (int) $st['posts'],
				'site_pages'  => (int) ( $st['all'] ?? $st['posts'] ),
				'words'       => $tot['words'],
				'occurrences' => $tot['hits'],
				'on_pages'    => $tot['posts'],
				'admin'       => admin_url( 'admin.php?page=' . CVSPL_Admin::SLUG ),
			);
		}

		/**
		 * Clearyvo/spelling-words.
		 *
		 * @param array $input Input.
		 * @return array
		 */
		public static function words( $input = array() ) {
			$input  = is_array( $input ) ? $input : array();
			$search = isset( $input['search'] ) ? sanitize_text_field( (string) $input['search'] ) : '';
			$limit  = isset( $input['limit'] ) ? max( 1, min( 200, (int) $input['limit'] ) ) : 50;
			$offset = isset( $input['offset'] ) ? max( 0, (int) $input['offset'] ) : 0;
			$g      = CVSPL_Store::grouped( $search, $offset, $limit );
			$items  = array();
			foreach ( $g['rows'] as $r ) {
				$pages = array();
				foreach ( array_slice( $r['posts'], 0, 10 ) as $p ) {
					list( $pid, $hits, $context ) = $p;
					$pages[] = array(
						'post_id'  => $pid,
						'title'    => get_the_title( $pid ),
						'url'      => current_user_can( 'read_post', $pid ) ? (string) get_permalink( $pid ) : '',
						'edit_url' => current_user_can( 'edit_post', $pid ) ? (string) get_edit_post_link( $pid, 'raw' ) : '',
						'times'    => $hits,
						'context'  => $context,
					);
				}
				$items[] = array(
					'word'        => (string) $r['word'],
					'occurrences' => (int) $r['hits'],
					'on_pages'    => (int) $r['count'],
					'pages'       => $pages,
				);
			}
			return array(
				'total' => (int) $g['total'],
				'items' => $items,
			);
		}

		/**
		 * Clearyvo/spelling-fix.
		 *
		 * @param array $input Input.
		 * @return array|WP_Error
		 */
		public static function fix( $input = array() ) {
			$input = is_array( $input ) ? $input : array();
			$word  = isset( $input['word'] ) ? CVSPL_Store::clean_word( (string) $input['word'] ) : '';
			$post  = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
			$to    = isset( $input['to'] ) ? trim( sanitize_text_field( (string) $input['to'] ) ) : '';
			if ( '' === $word || '' === $to || ! $post ) {
				return new WP_Error( 'cvspl_input', 'Give the word, the page and the correct word.' );
			}
			if ( ! current_user_can( 'edit_post', $post ) ) {
				return new WP_Error( 'cvspl_forbidden', 'You are not allowed to edit this page.' );
			}
			if ( ! empty( $input['dry_run'] ) ) {
				return array(
					'dry_run'       => true,
					'would_replace' => (int) CVSPL_Text::count_in_post( $post, $word ),
					'edit_url'      => (string) get_edit_post_link( $post, 'raw' ),
				);
			}
			$n = CVSPL_Text::fix_post( $post, $word, $to );
			if ( is_wp_error( $n ) ) {
				return $n;
			}
			CVSPL_Store::delete_word( $word, $post );
			return array(
				'replaced' => (int) $n,
				'edit_url' => (string) get_edit_post_link( $post, 'raw' ),
			);
		}

		/**
		 * Clearyvo/spelling-accept.
		 *
		 * @param array $input Input.
		 * @return array|WP_Error
		 */
		public static function accept( $input = array() ) {
			$input = is_array( $input ) ? $input : array();
			$word  = isset( $input['word'] ) ? CVSPL_Store::clean_word( (string) $input['word'] ) : '';
			if ( '' === $word ) {
				return new WP_Error( 'cvspl_input', 'Give the word.' );
			}
			$how  = isset( $input['how'] ) && 'ignore' === $input['how'] ? 'ignore' : 'dictionary';
			$post = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
			if ( ! empty( $input['dry_run'] ) ) {
				return array(
					'word'    => $word,
					'dry_run' => true,
					'done'    => 'dictionary' === $how ? 'Would add it to the site dictionary.' : ( $post ? 'Would ignore it on this page.' : 'Would ignore it everywhere.' ),
				);
			}
			$log = class_exists( 'WPSiteChecker_Family_Activity', false );
			if ( 'dictionary' === $how ) {
				CVSPL_Store::add_words( CVSPL_Store::DICT, array( $word ) );
				CVSPL_Store::delete_word( $word );
				$done = 'Added to the site dictionary.';
				if ( $log ) {
					WPSiteChecker_Family_Activity::log( 'spell', 'dictionary', 'Added to the dictionary: ' . $word, array( 'do' => 'dict', 'words' => array( $word ) ) );
				}
			} elseif ( $post ) {
				CVSPL_Store::ignore_on( $post, $word );
				CVSPL_Store::delete_word( $word, $post );
				$done = 'Ignored on this page.';
				if ( $log ) {
					WPSiteChecker_Family_Activity::log( 'spell', 'ignore', sprintf( 'Ignored "%s" on "%s"', $word, get_the_title( $post ) ), array( 'do' => 'unignore_on', 'post' => $post, 'word' => $word ) );
				}
			} else {
				CVSPL_Store::add_words( CVSPL_Store::IGNORED, array( $word ) );
				CVSPL_Store::delete_word( $word );
				$done = 'Ignored everywhere.';
				if ( $log ) {
					WPSiteChecker_Family_Activity::log( 'spell', 'ignore', 'Ignored everywhere: ' . $word, array( 'do' => 'unignore', 'words' => array( $word ) ) );
				}
			}
			return array(
				'word' => $word,
				'done' => $done,
			);
		}
	}
}
