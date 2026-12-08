<?php
/**
 * Admin page of Spell Checker: Results, Dictionary, Settings; the AJAX steps of the scan and the fixes.
 *
 * The words are checked in the browser (Hunspell as WebAssembly in a Web Worker); the server sends the text of the
 * posts in batches and stores what the browser found.
 *
 * @package Clearyvo_Spell_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Admin', false ) ) {
	/**
	 * Admin.
	 */
	class CVSPL_Admin {

		const SLUG     = 'sitechecker-spell';
		const CAP      = 'edit_others_posts';
		const BATCH    = 25;
		const PER_PAGE = 30;


		/** Hooks. */
		public static function init() {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			foreach ( array( 'start', 'batch', 'save', 'finish', 'fix', 'dict_add', 'ignore', 'replace_all' ) as $a ) {
				add_action( 'wp_ajax_cvspl_' . $a, array( __CLASS__, 'ajax_' . $a ) );
			}
			add_action( 'admin_post_cvspl_save_settings', array( __CLASS__, 'handle_save_settings' ) );
			add_action( 'admin_post_cvspl_save_dict', array( __CLASS__, 'handle_save_dict' ) );
			add_action( 'admin_post_cvspl_import_dict', array( __CLASS__, 'handle_import_dict' ) );
			add_action( 'admin_post_cvspl_export_dict', array( __CLASS__, 'handle_export_dict' ) );
			add_action( 'admin_post_cvspl_export', array( __CLASS__, 'handle_export' ) );
			add_action( 'admin_post_cvspl_add_language', array( __CLASS__, 'handle_add_language' ) );
			add_action( 'admin_post_cvspl_delete_language', array( __CLASS__, 'handle_delete_language' ) );
			add_action( 'deleted_post', array( 'CVSPL_Store', 'delete_post' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( CVSPL_FILE ), array( __CLASS__, 'links' ) );
		}

		/** Page. */
		public static function menu() {
			WPSiteChecker_Family::add_page( 'spell', self::CAP, array( __CLASS__, 'render_page' ), 83 );
		}

		/**
		 * Plugins list: one "Open" link.
		 *
		 * @param array $links Links.
		 * @return array
		 */
		public static function links( $links ) {
			array_unshift( $links, '<a href="' . esc_url( self::tab_url( 'results' ) ) . '">Open</a>' );
			return $links;
		}

		/**
		 * URL of a view.
		 *
		 * @param string $tab  View.
		 * @param array  $args More args.
		 * @return string
		 */
		public static function tab_url( $tab, array $args = array() ) {
			return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), WPSiteChecker_Family::admin_url( 'admin.php' ) );
		}

		/** Assets on this page only. */
		public static function enqueue() {
			if ( self::SLUG !== WPSiteChecker_UI::current_page_slug() ) {
				return;
			}
			$s     = CVSPL_Store::settings();
			$lang  = CVSPL_Store::languages()[ $s['lang'] ];
			$ver   = ! empty( $lang['ver'] ) ? (string) $lang['ver'] : CVSPL_VERSION;
			$extra = array_merge( CVSPL_Store::words( CVSPL_Store::DICT ), CVSPL_Store::words( CVSPL_Store::IGNORED ) );
			if ( $s['learn'] ) {
				$extra = array_merge( $extra, CVSPL_Text::learned() );
			}
			if ( $s['terms'] ) {
				$extra = array_merge( $extra, CVSPL_Terms::words() );   // 0.4.1: hreflang, autoload, shortcode…
			}
			// 0.4.1: an English dictionary also loads the other English spelling (US for UK, CA and AU; UK for US), so
			// "optimize" on a UK site is listed as the other spelling, not as a misspelling.
			$alt = '';
			if ( 0 === strpos( $s['lang'], 'en_' ) ) {
				$alt = 'en_US' === $s['lang'] ? 'en_GB' : 'en_US';
			}
			wp_enqueue_style( 'cvspl-admin', CVSPL_URL . 'assets/admin.css', array(), CVSPL_VERSION );
			wp_enqueue_script( 'cvspl-admin', CVSPL_URL . 'assets/admin.js', array( 'wp-i18n', 'wp-a11y', 'wpsitechecker-ui' ), CVSPL_VERSION, true );
			wp_localize_script(
				'cvspl-admin',
				'cvsplData',
				array(
					'ajax'   => admin_url( 'admin-ajax.php' ),
					'nonce'  => wp_create_nonce( 'cvspl_ajax' ),
					'worker' => CVSPL_URL . 'assets/cvspl-worker.js?ver=' . CVSPL_VERSION,
					'aff'    => $lang['url'] . rawurlencode( $s['lang'] ) . '.aff?ver=' . rawurlencode( $ver ),
					'dic'    => $lang['url'] . rawurlencode( $s['lang'] ) . '.dic?ver=' . rawurlencode( $ver ),
					'extra'  => array_values( array_unique( $extra ) ),
					'altAff' => $alt ? CVSPL_URL . 'dictionaries/' . $alt . '.aff?ver=' . rawurlencode( CVSPL_VERSION ) : '',
					'altDic' => $alt ? CVSPL_URL . 'dictionaries/' . $alt . '.dic?ver=' . rawurlencode( CVSPL_VERSION ) : '',
					'lang'   => $s['lang'],   // 0.4.2
					'caps'   => (int) $s['caps'],
					'mixed'  => (int) $s['mixed'],
					'min'    => (int) $s['min'],
					'batch'  => self::BATCH,
					'i18n'   => array(
						'loading'  => __( 'Loading the dictionary…', 'clearyvo-spell-checker' ),
						/* translators: 1: posts checked, 2: all posts. */
						'running'  => __( 'Checking… %1$s of %2$s', 'clearyvo-spell-checker' ),
						'done'     => __( 'Done. Reloading…', 'clearyvo-spell-checker' ),
						/* translators: %s: error message. */
						'error'    => __( 'Error: %s', 'clearyvo-spell-checker' ),
						'noworker' => __( 'This browser cannot run the spell check (Web Workers and WebAssembly are needed). Use a current Chrome, Edge, Firefox or Safari.', 'clearyvo-spell-checker' ),
						'fixed'    => __( 'Fixed. The previous version is kept as a revision.', 'clearyvo-spell-checker' ),
						'added'    => __( 'Added to the dictionary.', 'clearyvo-spell-checker' ),
						'ignored'  => __( 'Ignored.', 'clearyvo-spell-checker' ),
						'empty'    => __( 'Type the correct word first.', 'clearyvo-spell-checker' ),
						'nosug'    => __( 'No suggestions', 'clearyvo-spell-checker' ),
						/* translators: 1: word, 2: replacement, 3: number of pages. */
						'confirm'  => __( 'Replace "%1$s" with "%2$s" on %3$s pages? WordPress keeps the previous version of each page as a revision.', 'clearyvo-spell-checker' ),
						/* translators: 1: replacements, 2: pages. */
						'alldone'  => __( 'Replaced %1$s times on %2$s pages.', 'clearyvo-spell-checker' ),
						/* translators: %s: number of pages. */
						'skipped'  => __( '%s pages could not be changed (no permission, or the word is only in code or settings): fix them in the editor.', 'clearyvo-spell-checker' ),
						'working'  => __( 'Replacing…', 'clearyvo-spell-checker' ),
					),
				)
			);
		}

		/** Checks the nonce and the capability of an AJAX step. */
		private static function ajax_guard() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'clearyvo-spell-checker' ) ), 403 );
			}
		}

		/** Query args of the posts to check (public: the Pro add-on's scheduled check reads the same posts). */
		public static function query_args() {
			$s = CVSPL_Store::settings();
			/**
			 * Query of the posts to check (the Pro add-on adds images and menu items, whose text it reads itself).
			 *
			 * @param array $args WP_Query args.
			 */
			return (array) apply_filters( 'cvspl_query_args', array(
				'post_type'              => $s['types'],
				'post_status'            => $s['drafts'] ? array( 'publish', 'future', 'draft', 'pending', 'private' ) : array( 'publish' ),
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			) );
		}

		/** Scan start: counts the posts, clears the previous findings. */
		public static function ajax_start() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			$q     = new WP_Query( array_merge( self::query_args(), array( 'fields' => 'ids', 'posts_per_page' => -1 ) ) );
			$all   = count( $q->posts );
			$total = $all;   // 0.2.10: a check reads every page; there is no limit.
			CVSPL_Store::clear();
			CVSPL_Grammar::clear();
			delete_option( CVSPL_Lang::NAMES_OPTION );
			delete_option( CVSPL_Lang::VARIANTS_OPTION );
			CVSPL_Store::save_state(
				array(
					'started'  => time(),
					'finished' => 0,
					'posts'    => 0,
					'total'    => $total,
					'all'      => $all,
					'sent'     => 0,
					'words'    => 0,
					'lang'     => CVSPL_Store::settings()['lang'],
				)
			);
			wp_send_json_success( array( 'total' => $total ) );
		}

		/** Next batch of posts: id and text. */
		public static function ajax_batch() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			$after = isset( $_POST['after'] ) ? absint( wp_unslash( $_POST['after'] ) ) : 0;
			$st    = CVSPL_Store::state();
			$where = function ( $w ) use ( $after ) {
				global $wpdb;
				return $w . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
			};
			add_filter( 'posts_where', $where );
			$q = new WP_Query( array_merge( self::query_args(), array( 'posts_per_page' => self::BATCH ) ) );
			remove_filter( 'posts_where', $where );
			$out  = array();
			$last = $after;
			foreach ( $q->posts as $p ) {
				$out[] = array(
					'id'   => (int) $p->ID,
					'text' => CVSPL_Text::of_post( $p ),
				);
				CVSPL_Grammar::check_post( $p );   // 0.3.0: local grammar rules and broken shortcodes, on the server
				$last  = max( $last, (int) $p->ID );
			}
			$st['sent'] = (int) ( $st['sent'] ?? 0 ) + count( $out );
			CVSPL_Store::save_state( $st );
			CVSPL_Lang::save_counts();   // 0.4.0: pages and sentences left out as another language
			wp_send_json_success(
				array(
					'posts' => $out,
					'after' => $last,
					'more'  => count( $q->posts ) === self::BATCH,
				)
			);
		}

		/** Stores what the browser found in a batch. */
		public static function ajax_save() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every value is sanitized below.
			$raw  = isset( $_POST['results'] ) ? json_decode( wp_unslash( $_POST['results'] ), true ) : array();
			$ign  = CVSPL_Store::ignored_on();
			$done = 0;
			foreach ( is_array( $raw ) ? $raw : array() as $r ) {
				$pid = isset( $r['id'] ) ? absint( $r['id'] ) : 0;
				if ( ! $pid || ! current_user_can( 'edit_post', $pid ) ) {
					continue;
				}
				$skip = isset( $ign[ $pid ] ) ? array_flip( array_map( array( 'CVSPL_Store', 'lower' ), (array) $ign[ $pid ] ) ) : array();
				$list = array();
				foreach ( isset( $r['words'] ) && is_array( $r['words'] ) ? array_slice( $r['words'], 0, 500 ) : array() as $w ) {
					$word = CVSPL_Store::clean_word( isset( $w[0] ) ? $w[0] : '' );
					if ( '' === $word || isset( $skip[ CVSPL_Store::lower( $word ) ] ) ) {
						continue;
					}
					$ctx    = isset( $w[2] ) ? sanitize_text_field( (string) $w[2] ) : '';
					$list[] = array( $word, isset( $w[1] ) ? absint( $w[1] ) : 1, function_exists( 'mb_substr' ) ? mb_substr( $ctx, 0, 200 ) : substr( $ctx, 0, 200 ) );
				}
				CVSPL_Store::save_post_findings( $pid, $list );
				++$done;
			}
			$st           = CVSPL_Store::state();
			$st['posts'] += $done;
			$st['words'] += isset( $_POST['words'] ) ? absint( wp_unslash( $_POST['words'] ) ) : 0;
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every word is cleaned in add_variants().
			CVSPL_Lang::add_variants( isset( $_POST['variants'] ) ? json_decode( wp_unslash( $_POST['variants'] ), true ) : array() );   // 0.4.1
			$foreign      = isset( $_POST['foreign'] ) ? absint( wp_unslash( $_POST['foreign'] ) ) : 0;
			if ( $foreign ) {   // 0.4.0: sentences the browser found to be in another language
				$st['other']             = isset( $st['other'] ) && is_array( $st['other'] ) ? $st['other'] : array();
				$st['other']['?']['posts'] = (int) ( $st['other']['?']['posts'] ?? 0 );
				$st['other']['?']['parts'] = (int) ( $st['other']['?']['parts'] ?? 0 ) + $foreign;
			}
			CVSPL_Store::save_state( $st );
			wp_send_json_success( array( 'saved' => $done ) );
		}

		/** Scan end. */
		public static function ajax_finish() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			CVSPL_Lang::find_names();   // 0.4.0: "possibly names" apart from the misspellings
			$st             = CVSPL_Store::state();
			$st['finished'] = time();
			CVSPL_Store::save_state( $st );
			wp_send_json_success( array( 'message' => __( 'Done.', 'clearyvo-spell-checker' ) ) );
		}

		/** Word and post of a fix / ignore request. */
		private static function word_post() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in ajax_guard().
			$word = isset( $_POST['word'] ) ? CVSPL_Store::clean_word( sanitize_text_field( wp_unslash( $_POST['word'] ) ) ) : '';
			$post = isset( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0;
			// phpcs:enable
			if ( '' === $word ) {
				wp_send_json_error( array( 'message' => __( 'No word given.', 'clearyvo-spell-checker' ) ), 400 );
			}
			return array( $word, $post );
		}

		/** Fixes a word on one post. */
		public static function ajax_fix() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			list( $word, $post ) = self::word_post();
			$to                  = isset( $_POST['to'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['to'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in ajax_guard().
			if ( '' === $to || ! $post ) {
				wp_send_json_error( array( 'message' => __( 'Type the correct word first.', 'clearyvo-spell-checker' ) ), 400 );
			}
			if ( ! current_user_can( 'edit_post', $post ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this page.', 'clearyvo-spell-checker' ) ), 403 );
			}
			$n = CVSPL_Text::fix_post( $post, $word, $to );
			if ( is_wp_error( $n ) ) {
				wp_send_json_error( array( 'message' => $n->get_error_message() ) );
			}
			CVSPL_Store::delete_word( $word, $post );
			wp_send_json_success( array( 'replaced' => $n ) );
		}

		/** Adds a word to the custom dictionary: it is correct everywhere. */
		public static function ajax_dict_add() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			list( $word ) = self::word_post();
			CVSPL_Store::add_words( CVSPL_Store::DICT, array( $word ) );
			CVSPL_Store::delete_word( $word );
			if ( class_exists( 'WPSiteChecker_Family_Activity', false ) ) {
				WPSiteChecker_Family_Activity::log( 'spell', 'dictionary', 'Added to the dictionary: ' . $word, array( 'do' => 'dict', 'words' => array( $word ) ) );   // 0.2.2: with Undo
			}
			wp_send_json_success();
		}

		/** Ignores a word everywhere, or on one post. */
		public static function ajax_ignore() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			list( $word, $post ) = self::word_post();
			if ( $post ) {
				CVSPL_Store::ignore_on( $post, $word );
				CVSPL_Store::delete_word( $word, $post );
			} else {
				CVSPL_Store::add_words( CVSPL_Store::IGNORED, array( $word ) );
				CVSPL_Store::delete_word( $word );
			}
			wp_send_json_success();
		}

		/** AJAX: replace a word on every page it was found on (0.2.11: in the free plugin). */
		public static function ajax_replace_all() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			self::ajax_guard();
			$word = isset( $_POST['word'] ) ? CVSPL_Store::clean_word( sanitize_text_field( wp_unslash( $_POST['word'] ) ) ) : '';
			$to   = isset( $_POST['to'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['to'] ) ) ) : '';
			if ( '' === $word || '' === $to ) {
				wp_send_json_error( array( 'message' => __( 'Type the correct word first.', 'clearyvo-spell-checker' ) ), 400 );
			}
			wp_send_json_success( self::replace_all( $word, $to ) );
		}

		/**
		 * Replace a word on every page of the findings.
		 *
		 * @param string $word Word.
		 * @param string $to   Replacement.
		 * @return array replaced, pages, skipped
		 */
		public static function replace_all( $word, $to ) {
			$replaced = 0;
			$pages    = 0;
			$skipped  = 0;
			foreach ( CVSPL_Store::posts_of_word( $word ) as $pid ) {
				if ( ! current_user_can( 'edit_post', $pid ) ) {
					++$skipped;
					continue;
				}
				$n = CVSPL_Text::fix_post( $pid, $word, $to );
				if ( is_wp_error( $n ) ) {
					++$skipped;
					continue;
				}
				CVSPL_Store::delete_word( $word, $pid );
				$replaced += (int) $n;
				++$pages;
			}
			return array(
				'replaced' => $replaced,
				'pages'    => $pages,
				'skipped'  => $skipped,
			);
		}

		/** Admin-post guard. */
		private static function post_guard() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'clearyvo-spell-checker' ), 403 );
			}
		}

		/**
		 * Words of a textarea or an uploaded list: one per line (commas and spaces also separate).
		 *
		 * @param string $text Text.
		 * @return string[]
		 */
		private static function split_words( $text ) {
			$text = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
			return array_values( array_filter( array_map( array( 'CVSPL_Store', 'clean_word' ), preg_split( '/[\s,;]+/u', $text ) ), 'strlen' ) );
		}

		/** Saves the dictionary and the ignored words. */
		public static function handle_save_dict() {
			check_admin_referer( 'cvspl_save_dict' );
			self::post_guard();
			$dict = isset( $_POST['cvspl_dict'] ) ? self::split_words( sanitize_textarea_field( wp_unslash( $_POST['cvspl_dict'] ) ) ) : array();
			$ign  = isset( $_POST['cvspl_ignored'] ) ? self::split_words( sanitize_textarea_field( wp_unslash( $_POST['cvspl_ignored'] ) ) ) : array();
			update_option( CVSPL_Store::DICT, array(), false );
			update_option( CVSPL_Store::IGNORED, array(), false );
			CVSPL_Store::add_words( CVSPL_Store::DICT, array_slice( $dict, 0, 20000 ) );
			CVSPL_Store::add_words( CVSPL_Store::IGNORED, array_slice( $ign, 0, 20000 ) );
			if ( ! empty( $_POST['cvspl_clear_on'] ) ) {
				update_option( CVSPL_Store::IGNORED_ON, array(), false );
			}
			foreach ( array_merge( $dict, $ign ) as $w ) {
				CVSPL_Store::delete_word( $w );
			}
			WPSiteChecker_UI::remember_corrections( 'spell', array() );
			wp_safe_redirect( self::tab_url( 'dictionary' ) );
			exit;
		}

		/** Imports a word list (.txt or .dic, one word per line) into the dictionary. */
		public static function handle_import_dict() {
			check_admin_referer( 'cvspl_import_dict' );
			self::post_guard();
			$n = 0;
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the temporary path is used, checked with is_uploaded_file().
			$tmp = isset( $_FILES['cvspl_file']['tmp_name'] ) ? (string) $_FILES['cvspl_file']['tmp_name'] : '';
			if ( '' !== $tmp && is_uploaded_file( $tmp ) && filesize( $tmp ) <= 2 * MB_IN_BYTES ) {
				$text = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded file.
				// Hunspell .dic files: a count on the first line, flags after a slash.
				$text  = preg_replace( '#/[^\s]*#', '', $text );
				$words = array_filter(
					self::split_words( $text ),
					function ( $w ) {
						return ! ctype_digit( $w );
					}
				);
				$n     = CVSPL_Store::add_words( CVSPL_Store::DICT, array_slice( $words, 0, 20000 ) );
				foreach ( $words as $w ) {
					CVSPL_Store::delete_word( $w );
				}
			}
			/* translators: %s: number of words. */
			set_transient( 'cvspl_notice_' . get_current_user_id(), sprintf( _n( '%s word imported.', '%s words imported.', $n, 'clearyvo-spell-checker' ), number_format_i18n( $n ) ), 60 );
			wp_safe_redirect( self::tab_url( 'dictionary' ) );
			exit;
		}

		/** Downloads the custom dictionary as a text file. */
		public static function handle_export_dict() {
			check_admin_referer( 'cvspl_export_dict' );
			self::post_guard();
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="spell-checker-dictionary-' . gmdate( 'Y-m-d' ) . '.txt"' );
			header( 'X-Content-Type-Options: nosniff' );
			echo esc_html( implode( "\n", CVSPL_Store::words( CVSPL_Store::DICT ) ) ) . "\n";
			exit;
		}

		/** CSV of the findings. */
		public static function handle_export() {
			check_admin_referer( 'cvspl_export' );
			self::post_guard();
			$rows = array();
			$names = array_flip( CVSPL_Lang::possible_names() );
			$vars  = array_flip( CVSPL_Lang::variants() );
			foreach ( CVSPL_Store::all() as $r ) {
				$k    = CVSPL_Store::lower( $r['word'] );
				$type = isset( $vars[ $k ] ) ? 'other spelling' : ( isset( $names[ $k ] ) ? 'name or term' : 'misspelling' );   // 0.4.1
				$rows[] = array( $r['word'], $type, (int) $r['hits'], html_entity_decode( get_the_title( (int) $r['post_id'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), get_permalink( (int) $r['post_id'] ), str_replace( array( '⟦', '⟧' ), '', $r['context'] ) );
			}
			WPSiteChecker_UI::csv_download( 'spell-checker', array( 'Word', 'Type', 'Times', 'Page', 'Address', 'Context' ), $rows );
		}

		/** Saves the settings. */
		public static function handle_save_settings() {
			check_admin_referer( 'cvspl_save_settings' );
			self::post_guard();
			$raw   = isset( $_POST['cvspl'] ) && is_array( $_POST['cvspl'] ) ? map_deep( wp_unslash( $_POST['cvspl'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- map_deep + sanitize_text_field.
			$langs = CVSPL_Store::languages();
			$types = isset( $raw['types'] ) && is_array( $raw['types'] ) ? array_values( array_intersect( array_keys( $raw['types'] ), array_keys( CVSPL_Store::post_types() ) ) ) : array();
			$lines = array();
			if ( ! $types ) {
				$types   = array( 'post', 'page' );
				$lines[] = WPSiteChecker_UI::correction( __( 'Content to check', 'clearyvo-spell-checker' ), __( 'nothing', 'clearyvo-spell-checker' ), __( 'Posts and Pages', 'clearyvo-spell-checker' ), __( 'at least one is needed', 'clearyvo-spell-checker' ) );
			}
			$min = isset( $raw['min'] ) ? (int) $raw['min'] : 3;
			if ( $min < 1 || $min > 10 ) {
				$lines[] = WPSiteChecker_UI::correction( __( 'Shortest word to check', 'clearyvo-spell-checker' ), $min, min( 10, max( 1, $min ) ), __( '1 to 10', 'clearyvo-spell-checker' ) );
				$min     = min( 10, max( 1, $min ) );
			}
			$old = CVSPL_Store::settings();
			$new = array(
				'lang'   => isset( $raw['lang'], $langs[ $raw['lang'] ] ) ? $raw['lang'] : 'en_US',
				'types'  => $types,
				'drafts' => empty( $raw['drafts'] ) ? 0 : 1,
				'caps'   => empty( $raw['caps'] ) ? 0 : 1,
				'mixed'  => empty( $raw['mixed'] ) ? 0 : 1,
				'min'    => $min,
				'learn'  => empty( $raw['learn'] ) ? 0 : 1,
				'terms'  => empty( $raw['terms'] ) ? 0 : 1,
			);
			update_option( CVSPL_Store::SETTINGS, $new, false );
			if ( $old['lang'] !== $new['lang'] && CVSPL_Store::state()['finished'] ) {
				$lines[] = __( 'The language changed: run a new check to see the results with the new dictionary.', 'clearyvo-spell-checker' );
			}
			$line = WPSiteChecker_UI::save_csv_separator( isset( $_POST[ WPSiteChecker_UI::CSV_OPTION ] ) ? sanitize_key( wp_unslash( $_POST[ WPSiteChecker_UI::CSV_OPTION ] ) ) : null );
			if ( '' !== $line ) {
				$lines[] = $line;
			}
			WPSiteChecker_UI::remember_corrections( 'spell', $lines );
			wp_safe_redirect( self::tab_url( 'settings' ) );
			exit;
		}

		/** Largest dictionary file accepted (bytes). */
		const DICT_MAX = 50 * MB_IN_BYTES;

		/**
		 * Checks an uploaded dictionary file.
		 *
		 * @param string $tmp Temporary path.
		 * @param string $ext aff or dic.
		 * @return true|string True, or the reason.
		 */
		private static function check_dictionary_file( $tmp, $ext ) {
			if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
				/* translators: %s: file extension. */
				return sprintf( __( 'Choose the .%s file.', 'clearyvo-spell-checker' ), $ext );
			}
			if ( filesize( $tmp ) > self::DICT_MAX ) {
				/* translators: %s: file extension. */
				return sprintf( __( 'The .%s file is too large.', 'clearyvo-spell-checker' ), $ext );
			}
			$head = (string) file_get_contents( $tmp, false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded file.
			$head = preg_replace( '/^\xEF\xBB\xBF/', '', $head );
			if ( false !== stripos( $head, '<?php' ) || false !== stripos( $head, '<script' ) || false !== stripos( $head, '<html' ) ) {
				return __( 'This is not a Hunspell dictionary.', 'clearyvo-spell-checker' );
			}
			if ( 'dic' === $ext ) {
				// A .dic file starts with the number of words.
				$first = strtok( ltrim( $head ), "\r\n" );
				if ( false === $first || ! preg_match( '/^\d+\s*$/', $first ) ) {
					return __( 'The .dic file must start with the number of words (a Hunspell .dic file).', 'clearyvo-spell-checker' );
				}
			} elseif ( ! preg_match( '/^(?:SET|SFX|PFX|TRY|FLAG|KEY|WORDCHARS|REP|LANG)\s/m', $head ) ) {
				return __( 'The .aff file has no Hunspell rules (SET, SFX, PFX…).', 'clearyvo-spell-checker' );
			}
			return true;
		}

		/**
		 * Saves the two uploaded files as <code>.aff and <code>.dic in the plugin's uploads folder (wp_handle_upload).
		 *
		 * @param string $code Dictionary code (checked).
		 * @param string $dir  Folder (trailing slash).
		 * @return string '' or the reason.
		 */
		private static function store_dictionary_files( $code, $dir ) {
			if ( ! function_exists( 'wp_handle_upload' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$url    = untrailingslashit( CVSPL_Store::own_url() ); // Before the filter: own_url() reads wp_upload_dir() itself.
			$to_dir = static function ( $u ) use ( $dir, $url ) {
				$u['path']   = untrailingslashit( $dir );
				$u['url']    = $url;
				$u['subdir'] = '/clearyvo-spell-checker';
				return $u;
			};
			add_filter( 'upload_dir', $to_dir );
			$error = '';
			foreach ( array( 'aff', 'dic' ) as $ext ) {
				wp_delete_file( $dir . $code . '.' . $ext );
				if ( ! isset( $_FILES[ 'cvspl_' . $ext ] ) || ! is_array( $_FILES[ 'cvspl_' . $ext ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in handle_add_language().
					$error = __( 'The file could not be saved in the uploads folder.', 'clearyvo-spell-checker' );
					break;
				}
				$file = $_FILES[ 'cvspl_' . $ext ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in handle_add_language(); the file array goes to wp_handle_upload().
				$r    = wp_handle_upload(
					$file,
					array(
						'test_form'                => false,
						'mimes'                    => array( $ext => 'text/plain' ),
						'unique_filename_callback' => static function () use ( $code, $ext ) {
							return $code . '.' . $ext;
						},
					)
				);
				if ( ! is_array( $r ) || ! empty( $r['error'] ) || empty( $r['file'] ) ) {
					$error = ! empty( $r['error'] ) ? (string) $r['error'] : __( 'The file could not be saved in the uploads folder.', 'clearyvo-spell-checker' );
					break;
				}
			}
			remove_filter( 'upload_dir', $to_dir );
			if ( '' !== $error ) {
				foreach ( array( 'aff', 'dic' ) as $ext ) {
					wp_delete_file( $dir . $code . '.' . $ext );
				}
			}
			return $error;
		}

		/** Adds an uploaded Hunspell dictionary (.aff + .dic). */
		public static function handle_add_language() {
			check_admin_referer( 'cvspl_add_language' );
			self::post_guard();
			$code  = isset( $_POST['cvspl_code'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cvspl_code'] ) ) ) : '';
			$label = isset( $_POST['cvspl_label'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cvspl_label'] ) ) ) : '';
			$error = '';
			if ( ! CVSPL_Store::valid_code( $code ) ) {
				$error = __( 'The language code is not valid. Use letters, digits and _ as in the file names (for example hu_HU).', 'clearyvo-spell-checker' );
			}
			$files = array();
			foreach ( array( 'aff', 'dic' ) as $ext ) {
				if ( '' !== $error ) {
					break;
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the temporary path is used, checked with is_uploaded_file().
				$tmp  = isset( $_FILES[ 'cvspl_' . $ext ]['tmp_name'] ) ? (string) $_FILES[ 'cvspl_' . $ext ]['tmp_name'] : '';
				$up_err   = isset( $_FILES[ 'cvspl_' . $ext ]['error'] ) ? (int) $_FILES[ 'cvspl_' . $ext ]['error'] : UPLOAD_ERR_NO_FILE;
				if ( in_array( $up_err, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
					/* translators: 1: file extension, 2: size limit such as 8 MB. */
					$error = sprintf( __( 'The .%1$s file is larger than the upload limit of this server (%2$s). Ask your host to raise the upload limit (upload_max_filesize and post_max_size).', 'clearyvo-spell-checker' ), $ext, size_format( wp_max_upload_size() ) );
					break;
				}
				$ok = self::check_dictionary_file( $tmp, $ext );
				if ( true !== $ok ) {
					$error = $ok;
				}
				$files[ $ext ] = $tmp;
			}
			if ( '' === $error ) {
				$dir = CVSPL_Store::own_dir();
				if ( ! wp_mkdir_p( $dir ) ) {
					$error = __( 'The uploads folder is not writable.', 'clearyvo-spell-checker' );
				} else {
					$error = self::store_dictionary_files( $code, $dir );
				}
			}
			if ( '' === $error ) {
				$own          = CVSPL_Store::own_languages();
				$own[ $code ] = '' !== $label ? $label : $code;
				update_option( CVSPL_Store::OWN_LANGS, $own, false );
				$s         = CVSPL_Store::settings();
				$s['lang'] = $code;
				update_option( CVSPL_Store::SETTINGS, $s, false );
				/* translators: %s: language name. */
				$note = sprintf( __( '%s added and selected. Run a new check to use it.', 'clearyvo-spell-checker' ), $own[ $code ] );
			} else {
				$note = $error;
			}
			set_transient( 'cvspl_notice_' . get_current_user_id(), $note, 60 );
			wp_safe_redirect( self::tab_url( 'settings' ) );
			exit;
		}

		/** Removes an uploaded dictionary. */
		public static function handle_delete_language() {
			check_admin_referer( 'cvspl_delete_language' );
			self::post_guard();
			$code = isset( $_POST['cvspl_code'] ) ? sanitize_text_field( wp_unslash( $_POST['cvspl_code'] ) ) : '';
			$own  = CVSPL_Store::own_languages();
			if ( isset( $own[ $code ] ) ) {
				foreach ( array( 'aff', 'dic' ) as $ext ) {
					wp_delete_file( CVSPL_Store::own_dir() . $code . '.' . $ext );
				}
				unset( $own[ $code ] );
				update_option( CVSPL_Store::OWN_LANGS, $own, false );
				$s = CVSPL_Store::settings();
				if ( $s['lang'] === $code ) {
					$s['lang'] = isset( CVSPL_Store::languages()[ $code ] ) ? $code : 'en_US';
					update_option( CVSPL_Store::SETTINGS, $s, false );
				}
				set_transient( 'cvspl_notice_' . get_current_user_id(), __( 'Dictionary removed.', 'clearyvo-spell-checker' ), 60 );
			}
			wp_safe_redirect( self::tab_url( 'settings' ) );
			exit;
		}

		/** "Add a language" panel of the Settings tab. */
		private static function render_languages() {
			WPSiteChecker_UI::panel_open(
				array(
					'title' => __( 'Add a language', 'clearyvo-spell-checker' ),
					'text'  => __( 'Spell Checker works with any Hunspell dictionary: a .aff and a .dic file with the same name, for example hu_HU.aff and hu_HU.dic. Free dictionaries for most languages come with LibreOffice and are published in the LibreOffice dictionaries repository. The files are stored in your uploads folder, and the check still runs in your browser.', 'clearyvo-spell-checker' ),
				)
			);
			$own = CVSPL_Store::own_languages();
			if ( $own ) {
				echo '<table class="widefat striped cvspl-langs"><thead><tr><th scope="col">' . esc_html__( 'Language', 'clearyvo-spell-checker' ) . '</th><th scope="col">' . esc_html__( 'Code', 'clearyvo-spell-checker' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'clearyvo-spell-checker' ) . '</span></th></tr></thead><tbody>';
				foreach ( $own as $code => $label ) {
					echo '<tr><td>' . esc_html( $label ) . '</td><td><code>' . esc_html( $code ) . '</code></td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cvspl_delete_language"><input type="hidden" name="cvspl_code" value="' . esc_attr( $code ) . '">';
					wp_nonce_field( 'cvspl_delete_language' );
					WPSiteChecker_UI::button( array( 'label' => __( 'Remove', 'clearyvo-spell-checker' ), 'type' => 'submit' ) );
					echo '</form></td></tr>';
				}
				echo '</tbody></table>';
			}
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cvspl-addlang"><input type="hidden" name="action" value="cvspl_add_language">';
			wp_nonce_field( 'cvspl_add_language' );
			echo '<table class="form-table" role="presentation"><tbody>';
			echo '<tr><th scope="row"><label for="cvspl-label">' . esc_html__( 'Language name', 'clearyvo-spell-checker' ) . '</label></th><td><input type="text" id="cvspl-label" name="cvspl_label" class="regular-text" placeholder="Magyar"></td></tr>';
			echo '<tr><th scope="row"><label for="cvspl-code">' . esc_html__( 'Code', 'clearyvo-spell-checker' ) . '</label></th><td><input type="text" id="cvspl-code" name="cvspl_code" class="regular-text" placeholder="hu_HU" pattern="[A-Za-z]{2,3}([_\-][A-Za-z0-9]{2,8}){0,3}" required><p class="description">' . esc_html__( 'The name of the files without the extension. A dictionary with the same code replaces the earlier one.', 'clearyvo-spell-checker' ) . '</p></td></tr>';
			echo '<tr><th scope="row"><label for="cvspl-aff">' . esc_html__( '.aff file', 'clearyvo-spell-checker' ) . '</label></th><td><input type="file" id="cvspl-aff" name="cvspl_aff" accept=".aff" required></td></tr>';
			echo '<tr><th scope="row"><label for="cvspl-dic">' . esc_html__( '.dic file', 'clearyvo-spell-checker' ) . '</label></th><td><input type="file" id="cvspl-dic" name="cvspl_dic" accept=".dic" required></td></tr>';
			echo '</tbody></table><p>';
			WPSiteChecker_UI::button( array( 'label' => __( 'Add dictionary', 'clearyvo-spell-checker' ), 'type' => 'submit', 'primary' => true ) );
			echo '</p></form>';
			WPSiteChecker_UI::panel_close();
		}

		/** Summary for the cards and the Site health row. */
		public static function summary() {
			$st = CVSPL_Store::state();
			$t  = CVSPL_Store::totals();
			$sc = null;
			if ( $st['finished'] ) {
				$sc = $st['words'] > 0 ? max( 0, 100 - (int) round( $t['hits'] / $st['words'] * 2000 ) ) : 100;
			}
			return array_merge( $t, array( 'score' => $sc, 'state' => $st ) );
		}

		/**
		 * Site health row (family health contract v2).
		 *
		 * @param array $rows Rows.
		 * @return array
		 */
		public static function health_row( $rows ) {
			$s   = self::summary();
			$row = array(
				'id'       => 'spell',
				'url'      => 'admin.php?page=' . self::SLUG,
				'score'    => $s['score'],
				'ts'       => (int) $s['state']['finished'],
				/* translators: 1: number of words, 2: number of pages. */
				'headline' => null === $s['score'] ? '' : sprintf( _n( '%1$s misspelled word on %2$s pages', '%1$s misspelled words on %2$s pages', $s['words'], 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( $s['words'] ), WPSiteChecker_Family::num( $s['posts'] ) ),
				'todo'     => null === $s['score'] ? 'Check spelling' : ( $s['words'] ? 'Open Spell Checker and fix or add the words' : '' ),
				'why'      => 'Starts at 100: minus 2 for every misspelling per 1,000 checked words.',
			);
			if ( null !== $s['score'] ) {
				$row['counts'] = array(
					'critical' => 0,
					'warning'  => (int) $s['words'],
					'notice'   => 0,
				);
			}
			$rows['spell'] = $row;
			return $rows;
		}

		/** Page. */
		public static function render_page() {
			if ( ! current_user_can( self::CAP ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Section navigation only.
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'results';
			$tabs = array(
				'results'    => __( 'Results', 'clearyvo-spell-checker' ),
				'dictionary' => __( 'Dictionary', 'clearyvo-spell-checker' ),
				'settings'   => __( 'Settings', 'clearyvo-spell-checker' ),
			);
			if ( ! isset( $tabs[ $tab ] ) ) {
				$tab = 'results';
			}
			WPSiteChecker_UI::page_open(
				'spell',
				array(
					'version' => CVSPL_VERSION,
					'intro'   => __( 'Finds spelling mistakes on every post and page. The check runs in your browser with Hunspell dictionaries; the text of your posts is not sent anywhere.', 'clearyvo-spell-checker' ),
				)
			);
			WPSiteChecker_UI::subnav( $tabs, $tab, 'tab', __( 'Spell Checker views', 'clearyvo-spell-checker' ) );
			WPSiteChecker_UI::settings_notices( 'spell' );
			$note = get_transient( 'cvspl_notice_' . get_current_user_id() );
			if ( $note ) {
				delete_transient( 'cvspl_notice_' . get_current_user_id() );
				WPSiteChecker_UI::notice( (string) $note );
			}
			if ( 'dictionary' === $tab ) {
				self::render_dictionary();
			} elseif ( 'settings' === $tab ) {
				self::render_settings();
			} else {
				self::render_results();
			}
			WPSiteChecker_UI::page_close( 'results' === $tab );
		}

		/** Results view. */
		private static function render_results() {
			$s     = self::summary();
			$st    = $s['state'];
			$set   = CVSPL_Store::settings();
			$langs = CVSPL_Store::languages();
			$run   = $st['started'] && ! $st['finished'];
			WPSiteChecker_UI::action_bar(
				array(
					'buttons'   => array(
						array(
							'label'   => $st['finished'] ? __( 'Check again', 'clearyvo-spell-checker' ) : __( 'Check spelling', 'clearyvo-spell-checker' ),
							'primary' => true,
							'id'      => 'cvspl-run',
						),
						array(
							'label' => __( 'Export CSV', 'clearyvo-spell-checker' ),
							'url'   => $s['words'] ? WPSiteChecker_UI::export_url( 'cvspl_export' ) : '',
							'disabled' => ! $s['words'],
						),
					),
					'status'    => $run ? __( 'The last check did not finish. Check again to get every result.', 'clearyvo-spell-checker' ) : WPSiteChecker_UI::last_run_text( $st['finished'], 'check' ),
					'status_id' => 'cvspl-status',
					'progress'  => 'cvspl-progress',
					/* translators: %s: language name. */
					'note'      => sprintf( __( 'Dictionary: %s. Change it in Settings.', 'clearyvo-spell-checker' ), $langs[ $set['lang'] ]['label'] ),
				)
			);
			if ( ! $st['finished'] && ! $s['words'] ) {
				WPSiteChecker_UI::empty_not_run( __( 'Spell Checker', 'clearyvo-spell-checker' ), __( 'Check spelling', 'clearyvo-spell-checker' ), 'check' );
				self::how_it_works();
				WPSiteChecker_UI::pro_box( 'spell' );
				return;
			}
			WPSiteChecker_UI::cards(
				array(
					array(
						'label' => __( 'Score', 'clearyvo-spell-checker' ),
						'value' => $s['score'],
						'tone'  => 'score',
					),
					array(
						'label' => __( 'Misspelled words', 'clearyvo-spell-checker' ),
						'value' => $s['words'],
						'tone'  => 'warning',
					),
					array(
						'label' => __( 'Pages with mistakes', 'clearyvo-spell-checker' ),
						'value' => $s['posts'],
						'tone'  => 'warning',
					),
					array(
						'label' => __( 'Pages checked', 'clearyvo-spell-checker' ),
						'value' => (int) $st['posts'],
						/* translators: %s: number of words. */
						'hint'  => sprintf( __( '%s words', 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( (int) $st['words'] ) ),
					),
				)
			);
			CVSPL_Lang::render_note();   // 0.4.0: what was left out as another language
			if ( ! $s['words'] ) {
				WPSiteChecker_UI::empty_clean( $st['finished'], 'check' );
				CVSPL_Lang::render_variants();
				CVSPL_Lang::render_names();
				CVSPL_Grammar::render();   // 0.3.0
				self::how_it_works();
				WPSiteChecker_UI::pro_box( 'spell' );
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter only.
			$q    = isset( $_GET['q'] ) ? CVSPL_Store::clean_word( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
			$page = WPSiteChecker_UI::current_page_num();
			$data = CVSPL_Store::grouped( $q, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
			echo '<form method="get" class="cvspl-search"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="results">';
			echo '<label class="screen-reader-text" for="cvspl-q">' . esc_html__( 'Find a word', 'clearyvo-spell-checker' ) . '</label><input type="search" id="cvspl-q" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Find a word', 'clearyvo-spell-checker' ) . '"> ';
			WPSiteChecker_UI::button( array( 'label' => __( 'Search', 'clearyvo-spell-checker' ), 'type' => 'submit' ) );
			echo '</form>';
			if ( ! $data['rows'] ) {
				WPSiteChecker_UI::empty_filtered( self::tab_url( 'results' ) );
				return;
			}
			WPSiteChecker_UI::pagination( array( 'total' => $data['total'], 'per_page' => self::PER_PAGE ) );
			self::render_table( $data['rows'], 'cvspl-table', __( 'Misspelled words', 'clearyvo-spell-checker' ) );
			WPSiteChecker_UI::pagination( array( 'total' => $data['total'], 'per_page' => self::PER_PAGE, 'which' => 'bottom' ) );
			CVSPL_Lang::render_variants();   // 0.4.1
			CVSPL_Lang::render_names();   // 0.4.0
			CVSPL_Grammar::render();   // 0.3.0: repeated words, punctuation spacing, broken shortcodes
			self::how_it_works();
			WPSiteChecker_UI::pro_box( 'spell' );
		}

		/**
		 * A table of words with Fix, Ignore, Add to dictionary and Replace everywhere (misspelled words; 0.4.1: also
		 * the other English spelling).
		 *
		 * @param array  $rows  Rows of CVSPL_Store::grouped().
		 * @param string $id    Table id.
		 * @param string $label Table label.
		 */
		public static function render_table( $rows, $id, $label ) {
			WPSiteChecker_UI::table_open( array( 'id' => $id, 'label' => $label ) );
			WPSiteChecker_UI::table_head(
				array(
					'word'    => __( 'Word', 'clearyvo-spell-checker' ),
					'fix'     => __( 'Correct spelling', 'clearyvo-spell-checker' ),
					'pages'   => __( 'Found on', 'clearyvo-spell-checker' ),
					'actions' => __( 'Actions', 'clearyvo-spell-checker' ),
				)
			);
			echo '<tbody>';
			foreach ( $rows as $i => $r ) {
				$fid = $id . '-fix-' . $i;
				echo '<tr data-cvspl-word="' . esc_attr( $r['word'] ) . '">';
				echo '<td class="column-word"><strong class="cvspl-word">' . esc_html( $r['word'] ) . '</strong>';
				/* translators: %s: number of times. */
				echo '<span class="cvf-detail">' . esc_html( sprintf( _n( '%s time', '%s times', $r['hits'], 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( $r['hits'] ) ) ) . '</span></td>';
				/* translators: %s: misspelled word. */
				echo '<td class="column-fix"><label class="screen-reader-text" for="' . esc_attr( $fid ) . '">' . esc_html( sprintf( __( 'Correct spelling of %s', 'clearyvo-spell-checker' ), $r['word'] ) ) . '</label>';
				echo '<input type="text" class="cvspl-to" id="' . esc_attr( $fid ) . '" list="' . esc_attr( $fid ) . '-list" autocomplete="off" spellcheck="false"><datalist id="' . esc_attr( $fid ) . '-list"></datalist><span class="cvspl-sugs" aria-live="polite"></span></td>';
				echo '<td class="column-pages"><ul class="cvspl-pages">';
				foreach ( $r['posts'] as $p ) {
					$title = get_the_title( $p[0] );
					$title = '' !== $title ? $title : __( '(no title)', 'clearyvo-spell-checker' );
					echo '<li data-cvspl-post="' . esc_attr( (string) $p[0] ) . '"><span class="cvspl-page"><a href="' . esc_url( (string) get_permalink( $p[0] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'clearyvo-spell-checker' ) . '</span></a>';
					if ( $p[1] > 1 ) {
						echo ' <span class="cvspl-times">×' . esc_html( (string) $p[1] ) . '</span>';
					}
					echo '</span>';
					if ( '' !== $p[2] ) {
						echo '<span class="cvspl-ctx">' . wp_kses( self::mark( $p[2], $r['word'] ), array( 'mark' => array() ) ) . '</span>';
					}
					echo '<span class="cvspl-row-actions">';
					/* translators: 1: word, 2: page title. */
					echo '<button type="button" class="button button-small" data-cvspl-act="fix" aria-label="' . esc_attr( sprintf( __( 'Fix %1$s on %2$s', 'clearyvo-spell-checker' ), $r['word'], $title ) ) . '">' . esc_html__( 'Fix', 'clearyvo-spell-checker' ) . '</button> ';
					/* translators: 1: word, 2: page title. */
					echo '<button type="button" class="button-link" data-cvspl-act="ignore-here" aria-label="' . esc_attr( sprintf( __( 'Ignore %1$s on %2$s', 'clearyvo-spell-checker' ), $r['word'], $title ) ) . '">' . esc_html__( 'Ignore here', 'clearyvo-spell-checker' ) . '</button>';
					$edit = get_edit_post_link( $p[0], 'raw' );
					if ( $edit ) {
						echo ' · <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'clearyvo-spell-checker' ) . '</a>';
					}
					echo '</span></li>';
				}
				if ( $r['count'] > count( $r['posts'] ) ) {
					/* translators: %s: number of pages. */
					echo '<li class="cvspl-more">' . esc_html( sprintf( __( 'and %s more pages (fix these first, then check again)', 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( $r['count'] - count( $r['posts'] ) ) ) ) . '</li>';
				}
				echo '</ul></td>';
				echo '<td class="column-actions">';
				echo '<button type="button" class="button button-small" data-cvspl-act="dict">' . esc_html__( 'Add to dictionary', 'clearyvo-spell-checker' ) . '</button> ';
				echo '<button type="button" class="button-link" data-cvspl-act="ignore">' . esc_html__( 'Ignore everywhere', 'clearyvo-spell-checker' ) . '</button>';
				if ( (int) $r['count'] > 1 ) {
					/* translators: 1: word, 2: number of pages. */
					$label = sprintf( __( 'Replace %1$s on all %2$s pages', 'clearyvo-spell-checker' ), $r['word'], number_format_i18n( (int) $r['count'] ) );
					echo '<br><button type="button" class="button button-small cvspl-all" data-pages="' . esc_attr( (string) (int) $r['count'] ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Replace everywhere', 'clearyvo-spell-checker' ) . '</button>';
				}
				/**
				 * More actions of a word.
				 *
				 * @param array $r Row: word, hits, count, posts.
				 */
				do_action( 'cvspl_word_actions', $r );
				echo '</td></tr>';
			}
			echo '</tbody>';
			WPSiteChecker_UI::table_close();
		}

		/**
		 * Context with the word marked (escaped).
		 *
		 * @param string $ctx  Context.
		 * @param string $word Word.
		 * @return string
		 */
		private static function mark( $ctx, $word ) {
			if ( preg_match( '/^(.*?)⟦(.*?)⟧(.*)$/su', $ctx, $m ) ) {
				return esc_html( $m[1] ) . '<mark>' . esc_html( $m[2] ) . '</mark>' . esc_html( $m[3] );
			}
			$parts = preg_split( '/(?<![\p{L}\p{M}])(' . preg_quote( $word, '/' ) . ')(?![\p{L}\p{M}])/iu', $ctx, 2, PREG_SPLIT_DELIM_CAPTURE );
			if ( ! is_array( $parts ) || count( $parts ) < 3 ) {
				return esc_html( $ctx );
			}
			return esc_html( $parts[0] ) . '<mark>' . esc_html( $parts[1] ) . '</mark>' . esc_html( $parts[2] );
		}

		/** How it works card. */
		private static function how_it_works() {
			WPSiteChecker_UI::how_it_works(
				array(
					'items' => array(
						__( 'Checks the title, excerpt and text of posts and pages; code, shortcodes, links, email addresses and file names are skipped.', 'clearyvo-spell-checker' ),
						__( 'Hunspell, the spell checker of LibreOffice and Firefox, runs in your browser as WebAssembly, so a large site does not slow the server down.', 'clearyvo-spell-checker' ),
						__( 'Your site name, category and tag names and author names are known words; add product names and jargon to the dictionary.', 'clearyvo-spell-checker' ),
						__( 'Fix replaces the word in the text of that page only (not in code or block settings); WordPress keeps the previous version as a revision.', 'clearyvo-spell-checker' ),
						__( 'Results, the dictionary and settings are stored in this site’s database. No external services.', 'clearyvo-spell-checker' ),
					),
				)
			);
		}

		/** Dictionary view. */
		private static function render_dictionary() {
			$dict = CVSPL_Store::words( CVSPL_Store::DICT );
			$ign  = CVSPL_Store::words( CVSPL_Store::IGNORED );
			$on   = 0;
			foreach ( CVSPL_Store::ignored_on() as $l ) {
				$on += count( (array) $l );
			}
			WPSiteChecker_UI::panel_open(
				array(
					'title' => __( 'Your words', 'clearyvo-spell-checker' ),
					'text'  => __( 'One word per line. Words in the dictionary are correct on every page; ignored words are simply not reported.', 'clearyvo-spell-checker' ),
				)
			);
			WPSiteChecker_UI::settings_open( array( 'action' => 'cvspl_save_dict' ) );
			WPSiteChecker_UI::setting(
				array(
					'type'        => 'textarea',
					'name'        => 'cvspl_dict',
					/* translators: %s: number of words. */
					'label'       => sprintf( __( 'Dictionary (%s)', 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( count( $dict ) ) ),
					'value'       => implode( "\n", $dict ),
					'rows'        => 10,
					'description' => __( 'Brand and product names, jargon. A word here is accepted in any case (word, Word, WORD).', 'clearyvo-spell-checker' ),
				)
			);
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'textarea',
					'name'  => 'cvspl_ignored',
					/* translators: %s: number of words. */
					'label' => sprintf( __( 'Ignored everywhere (%s)', 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( count( $ign ) ) ),
					'value' => implode( "\n", $ign ),
					'rows'  => 6,
				)
			);
			if ( $on ) {
				WPSiteChecker_UI::setting(
					array(
						'type'  => 'checkbox',
						'name'  => 'cvspl_clear_on',
						'label' => __( 'Ignored on single pages', 'clearyvo-spell-checker' ),
						/* translators: %s: number of words. */
						'text'  => sprintf( _n( 'Forget %s word ignored on a single page', 'Forget the %s words ignored on single pages', $on, 'clearyvo-spell-checker' ), WPSiteChecker_Family::num( $on ) ),
					)
				);
			}
			WPSiteChecker_UI::settings_close();
			WPSiteChecker_UI::panel_close();

			WPSiteChecker_UI::panel_open(
				array(
					'title' => __( 'Import and export', 'clearyvo-spell-checker' ),
					'text'  => __( 'Move your dictionary to another site, or add a word list: a .txt file with one word per line, or a Hunspell .dic file.', 'clearyvo-spell-checker' ),
				)
			);
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cvspl-import"><input type="hidden" name="action" value="cvspl_import_dict">';
			wp_nonce_field( 'cvspl_import_dict' );
			echo '<label for="cvspl-file">' . esc_html__( 'Word list', 'clearyvo-spell-checker' ) . '</label> <input type="file" id="cvspl-file" name="cvspl_file" accept=".txt,.dic,text/plain" required> ';
			WPSiteChecker_UI::button( array( 'label' => __( 'Import', 'clearyvo-spell-checker' ), 'type' => 'submit' ) );
			echo '</form><p>';
			WPSiteChecker_UI::button(
				array(
					'label'    => __( 'Export dictionary', 'clearyvo-spell-checker' ),
					'url'      => $dict ? WPSiteChecker_UI::export_url( 'cvspl_export_dict' ) : '',
					'disabled' => ! $dict,
				)
			);
			echo '</p>';
			WPSiteChecker_UI::panel_close();
		}

		/** Settings view. */
		private static function render_settings() {
			$s     = CVSPL_Store::settings();
			$langs = array();
			foreach ( CVSPL_Store::languages() as $code => $l ) {
				$langs[ $code ] = $l['label'];
			}
			WPSiteChecker_UI::settings_open( array( 'action' => 'cvspl_save_settings' ) );
			WPSiteChecker_UI::setting(
				array(
					'type'        => 'select',
					'name'        => 'cvspl[lang]',
					'label'       => __( 'Dictionary', 'clearyvo-spell-checker' ),
					'value'       => $s['lang'],
					'options'     => $langs,
					'description' => __( 'Any language works: add its Hunspell dictionary under "Add a language" below. Spell Checker Pro includes German, French, Spanish, Hungarian and more, ready to use.', 'clearyvo-spell-checker' ),
				)
			);
			echo '<tr><th scope="row">' . esc_html__( 'Content to check', 'clearyvo-spell-checker' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Content to check', 'clearyvo-spell-checker' ) . '</legend>';
			foreach ( CVSPL_Store::post_types() as $type => $label ) {
				echo '<label class="cvspl-type"><input type="checkbox" name="cvspl[types][' . esc_attr( $type ) . ']" value="1"' . checked( in_array( $type, $s['types'], true ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
			}
			echo '</fieldset></td></tr>';
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'checkbox',
					'name'  => 'cvspl[drafts]',
					'label' => __( 'Unpublished', 'clearyvo-spell-checker' ),
					'text'  => __( 'Also check drafts, scheduled, pending and private posts', 'clearyvo-spell-checker' ),
					'value' => $s['drafts'],
				)
			);
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'checkbox',
					'name'  => 'cvspl[caps]',
					'label' => __( 'Abbreviations', 'clearyvo-spell-checker' ),
					'text'  => __( 'Skip words in capitals (SEO, NASA)', 'clearyvo-spell-checker' ),
					'value' => $s['caps'],
				)
			);
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'checkbox',
					'name'  => 'cvspl[mixed]',
					'label' => __( 'Brand names', 'clearyvo-spell-checker' ),
					'text'  => __( 'Skip words with a capital inside (WordPress, iPhone)', 'clearyvo-spell-checker' ),
					'value' => $s['mixed'],
				)
			);
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'checkbox',
					'name'  => 'cvspl[learn]',
					'label' => __( 'Site names', 'clearyvo-spell-checker' ),
					'text'  => __( 'Accept the site name, category and tag names and author names', 'clearyvo-spell-checker' ),
					'value' => $s['learn'],
				)
			);
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'checkbox',
					'name'  => 'cvspl[terms]',
					'label' => __( 'Web terms', 'clearyvo-spell-checker' ),
					'text'  => __( 'Know web and WordPress terms (hreflang, shortcode, permalink, favicon, noindex, minify…)', 'clearyvo-spell-checker' ),
					'value' => $s['terms'],
				)
			);
			WPSiteChecker_UI::setting(
				array(
					'type'  => 'number',
					'name'  => 'cvspl[min]',
					'label' => __( 'Shortest word to check', 'clearyvo-spell-checker' ),
					'value' => $s['min'],
					'min'   => 1,
					'max'   => 10,
					'description' => __( 'Letters. Shorter words are skipped.', 'clearyvo-spell-checker' ),
				)
			);
			WPSiteChecker_UI::csv_setting_row();
			WPSiteChecker_UI::settings_close();
			self::render_languages();
			/** More settings below the form (the Pro add-on: scheduled checks, which it runs itself). */
			do_action( 'cvspl_settings_after' );
		}
	}
}
