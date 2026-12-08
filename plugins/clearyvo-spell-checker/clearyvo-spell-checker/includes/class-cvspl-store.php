<?php
/**
 * Data of Spell Checker: the findings table, the custom dictionary, ignored words, settings and the scan state.
 *
 * @package Clearyvo_Spell_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Store', false ) ) {
	/**
	 * Storage.
	 */
	class CVSPL_Store {

		const DB_VERSION = '1';
		const SETTINGS   = 'cvspl_settings';
		const DICT       = 'cvspl_dictionary';
		const IGNORED    = 'cvspl_ignored';
		const IGNORED_ON = 'cvspl_ignored_on';
		const STATE      = 'cvspl_scan';

		/** Languages of the free plugin (the Pro add-on adds more through the cvspl_languages filter). */
		public static function languages() {
			$langs = array(
				'en_US' => array( 'label' => 'English (United States)', 'dir' => CVSPL_DIR . 'dictionaries/', 'url' => CVSPL_URL . 'dictionaries/' ),
				'en_GB' => array( 'label' => 'English (United Kingdom)', 'dir' => CVSPL_DIR . 'dictionaries/', 'url' => CVSPL_URL . 'dictionaries/' ),
				'en_CA' => array( 'label' => 'English (Canada)', 'dir' => CVSPL_DIR . 'dictionaries/', 'url' => CVSPL_URL . 'dictionaries/' ),
				'en_AU' => array( 'label' => 'English (Australia)', 'dir' => CVSPL_DIR . 'dictionaries/', 'url' => CVSPL_URL . 'dictionaries/' ),
			);
			/**
			 * Dictionaries: code => label, dir (with trailing slash, holding <code>.aff and <code>.dic), url.
			 *
			 * @param array $langs Languages.
			 */
			$langs = (array) apply_filters( 'cvspl_languages', $langs );
			// 0.2.12: dictionaries the administrator uploaded (any Hunspell .aff + .dic pair), kept in uploads.
			$own_dir = self::own_dir();
			foreach ( self::own_languages() as $code => $label ) {
				$langs[ $code ] = array(
					'label' => $label,
					'dir'   => $own_dir,
					'url'   => self::own_url(),
					'ver'   => is_readable( $own_dir . $code . '.dic' ) ? (string) filemtime( $own_dir . $code . '.dic' ) : '',
					'own'   => true,
				);
			}
			foreach ( $langs as $code => $l ) {
				if ( ! is_array( $l ) || empty( $l['dir'] ) || ! is_readable( $l['dir'] . $code . '.dic' ) ) {
					unset( $langs[ $code ] );
				}
			}
			return $langs;
		}

		/** Option with the uploaded dictionaries: code => label. */
		const OWN_LANGS = 'cvspl_own_languages';

		/**
		 * Dictionaries uploaded on the Settings tab.
		 *
		 * @return array code => label
		 */
		public static function own_languages() {
			$out = array();
			foreach ( (array) get_option( self::OWN_LANGS, array() ) as $code => $label ) {
				if ( is_string( $code ) && self::valid_code( $code ) ) {
					$out[ $code ] = sanitize_text_field( (string) $label );
				}
			}
			return $out;
		}

		/**
		 * A dictionary code: letters, digits, _ and - (en_US, hu_HU, de_DE_frami, sr-Latn).
		 *
		 * @param string $code Code.
		 * @return bool
		 */
		public static function valid_code( $code ) {
			return (bool) preg_match( '/^[A-Za-z]{2,3}(?:[_-][A-Za-z0-9]{2,8}){0,3}$/', (string) $code );
		}

		/** Folder of the uploaded dictionaries (with trailing slash). */
		public static function own_dir() {
			$u = wp_upload_dir( null, false );
			return trailingslashit( $u['basedir'] ) . 'clearyvo-spell-checker/';
		}

		/** Address of the uploaded dictionaries (with trailing slash). */
		public static function own_url() {
			$u = wp_upload_dir( null, false );
			return trailingslashit( set_url_scheme( $u['baseurl'] ) ) . 'clearyvo-spell-checker/';
		}

		/** Table name. */
		public static function table() {
			global $wpdb;
			return $wpdb->prefix . 'cvspl_words';
		}

		/** Creates or updates the table. */
		public static function install() {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$t       = self::table();
			$charset = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				word varchar(100) NOT NULL DEFAULT '',
				hits int(10) unsigned NOT NULL DEFAULT 1,
				context text NOT NULL,
				PRIMARY KEY  (id),
				KEY post_id (post_id),
				KEY word (word(40))
				) {$charset};"
			);
			update_option( 'cvspl_db_version', self::DB_VERSION, false );
		}

		/** Installs on first admin load after an update (or when activation did not run, e.g. a bulk upload). */
		public static function maybe_install() {
			if ( self::DB_VERSION !== get_option( 'cvspl_db_version' ) ) {
				self::install();
			}
		}

		/** Settings with defaults. */
		public static function settings() {
			$s = get_option( self::SETTINGS, array() );
			$s = is_array( $s ) ? $s : array();
			$d = array(
				'lang'   => self::default_lang(),
				'types'  => array( 'post', 'page' ),
				'drafts' => 0,
				'caps'   => 1,
				'mixed'  => 1,
				'min'    => 3,
				'learn'  => 1,
				'terms'  => 1,
			);
			$s = array_merge( $d, array_intersect_key( $s, $d ) );
			if ( ! isset( self::languages()[ $s['lang'] ] ) ) {
				$s['lang'] = 'en_US';
			}
			$s['types'] = array_values( array_intersect( (array) $s['types'], array_keys( self::post_types() ) ) );
			if ( ! $s['types'] ) {
				$s['types'] = array( 'post', 'page' );
			}
			return $s;
		}

		/** The site language when we have a dictionary for it, else US English. */
		private static function default_lang() {
			$l = get_locale();
			return in_array( $l, array( 'en_GB', 'en_CA', 'en_AU' ), true ) ? $l : 'en_US';
		}

		/**
		 * Content types the scan can read: every public content type (posts, pages, WooCommerce products and other
		 * custom post types) and synced patterns. 0.2.10: all of them in the free plugin.
		 *
		 * @return array name => label
		 */
		public static function post_types() {
			$types = array(
				'post' => __( 'Posts', 'clearyvo-spell-checker' ),
				'page' => __( 'Pages', 'clearyvo-spell-checker' ),
			);
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $obj ) {
				if ( 'attachment' !== $name && ! isset( $types[ $name ] ) ) {
					$types[ $name ] = $obj->labels->name;
				}
			}
			$types['wp_block'] = __( 'Synced patterns', 'clearyvo-spell-checker' );
			/**
			 * Content types the scan can read.
			 *
			 * @param array $types name => label.
			 */
			return (array) apply_filters( 'cvspl_post_types', $types );
		}

		/**
		 * Word list option as a sorted, unique list.
		 *
		 * @param string $option Option name.
		 * @return string[]
		 */
		public static function words( $option ) {
			$w = get_option( $option, array() );
			return is_array( $w ) ? array_values( array_filter( array_map( 'strval', $w ), 'strlen' ) ) : array();
		}

		/**
		 * Adds words to a list option.
		 *
		 * @param string   $option Option name.
		 * @param string[] $add    Words.
		 * @return int Words added.
		 */
		public static function add_words( $option, array $add ) {
			$list = self::words( $option );
			$have = array_flip( $list );
			$n    = 0;
			foreach ( $add as $w ) {
				$w = self::clean_word( $w );
				if ( '' !== $w && ! isset( $have[ $w ] ) ) {
					$list[]     = $w;
					$have[ $w ] = true;
					++$n;
				}
			}
			natcasesort( $list );
			update_option( $option, array_values( $list ), false );
			return $n;
		}

		/**
		 * Removes words from a list option.
		 *
		 * @param string   $option Option name.
		 * @param string[] $remove Words.
		 */
		public static function remove_words( $option, array $remove ) {
			update_option( $option, array_values( array_diff( self::words( $option ), array_map( array( __CLASS__, 'clean_word' ), $remove ) ) ), false );
		}

		/**
		 * One word as stored: no spaces or tags, at most 100 characters.
		 *
		 * @param mixed $w Word.
		 * @return string
		 */
		public static function clean_word( $w ) {
			$w = trim( wp_strip_all_tags( (string) $w ) );
			$w = preg_replace( '/\s+/u', '', $w );
			return function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 100 ) : substr( $w, 0, 100 );
		}

		/** Words ignored on single posts: post_id => [words]. */
		public static function ignored_on() {
			$v = get_option( self::IGNORED_ON, array() );
			return is_array( $v ) ? $v : array();
		}

		/**
		 * Ignores a word on one post.
		 *
		 * @param int    $post_id Post.
		 * @param string $word    Word.
		 */
		public static function ignore_on( $post_id, $word ) {
			$v                = self::ignored_on();
			$list             = isset( $v[ $post_id ] ) ? (array) $v[ $post_id ] : array();
			$list[]           = self::clean_word( $word );
			$v[ (int) $post_id ] = array_values( array_unique( $list ) );
			update_option( self::IGNORED_ON, $v, false );
		}

		/** Scan state. */
		public static function state() {
			$s = get_option( self::STATE, array() );
			return array_merge( array( 'started' => 0, 'finished' => 0, 'posts' => 0, 'words' => 0, 'lang' => '' ), is_array( $s ) ? $s : array() );
		}

		/**
		 * Saves the scan state.
		 *
		 * @param array $s State.
		 */
		public static function save_state( array $s ) {
			update_option( self::STATE, $s, false );
		}

		/** Removes every finding. */
		public static function clear() {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		}

		/**
		 * Replaces the findings of one post.
		 *
		 * @param int   $post_id  Post.
		 * @param array $findings List of [word, hits, context].
		 */
		public static function save_post_findings( $post_id, array $findings ) {
			global $wpdb;
			$t = self::table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->delete( $t, array( 'post_id' => (int) $post_id ), array( '%d' ) );
			foreach ( $findings as $f ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				$wpdb->insert(
					$t,
					array(
						'post_id' => (int) $post_id,
						'word'    => $f[0],
						'hits'    => max( 1, (int) $f[1] ),
						'context' => $f[2],
					),
					array( '%d', '%s', '%d', '%s' )
				);
			}
		}

		/**
		 * Posts a word was found on (0.2.11).
		 *
		 * @param string $word Word.
		 * @return int[]
		 */
		public static function posts_of_word( $word ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; always current.
			return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE LOWER(word) = %s', self::table(), self::lower( $word ) ) ) );
		}

		/**
		 * Deletes findings of a word (on one post, or everywhere).
		 *
		 * @param string   $word    Word.
		 * @param int|null $post_id Post, or null for every post.
		 */
		public static function delete_word( $word, $post_id = null ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( null === $post_id ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE LOWER(word) = %s', self::table(), self::lower( $word ) ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE LOWER(word) = %s AND post_id = %d', self::table(), self::lower( $word ), (int) $post_id ) );
			}
			// phpcs:enable
		}

		/**
		 * Lower case (multibyte when available).
		 *
		 * @param string $w Word.
		 * @return string
		 */
		public static function lower( $w ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $w, 'UTF-8' ) : strtolower( (string) $w );
		}

		/**
		 * Deletes the findings of a post (deleted posts).
		 *
		 * @param int $post_id Post.
		 */
		public static function delete_post( $post_id ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->delete( self::table(), array( 'post_id' => (int) $post_id ), array( '%d' ) );
		}

		/**
		 * 0.4.0: SQL condition that leaves out ('words') or keeps only ('names') the "possibly names" of the last check.
		 *
		 * @param string $mode words|names|variants.
		 * @return array [ ' AND …' with %s placeholders, values ]
		 */
		private static function names_cond( $mode ) {
			$names = class_exists( 'CVSPL_Lang', false ) ? CVSPL_Lang::possible_names() : array();
			$vars  = class_exists( 'CVSPL_Lang', false ) ? CVSPL_Lang::variants() : array();
			if ( 'variants' === $mode ) {   // 0.4.1: the other English spelling
				$list = $vars;
				$in   = true;
			} elseif ( 'names' === $mode ) {
				$list = array_values( array_diff( $names, $vars ) );
				$in   = true;
			} else {
				$list = array_values( array_unique( array_merge( $names, $vars ) ) );
				$in   = false;
			}
			if ( ! $list ) {
				return array( '', array() );
			}
			$ph = implode( ',', array_fill( 0, count( $list ), '%s' ) );
			return array( ( $in ? ' AND LOWER(word) IN (' : ' AND LOWER(word) NOT IN (' ) . $ph . ')', $list );
		}

		/** Totals: distinct words, occurrences, posts. */
		public static function totals() {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			list( $cond, $args ) = self::names_cond( 'words' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $cond holds only %s placeholders.
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT LOWER(word)) AS w, COALESCE(SUM(hits),0) AS h, COUNT(DISTINCT post_id) AS p FROM %i WHERE 1=1{$cond}", array_merge( array( self::table() ), $args ) ), ARRAY_A );
			return array(
				'words' => (int) ( $r['w'] ?? 0 ),
				'hits'  => (int) ( $r['h'] ?? 0 ),
				'posts' => (int) ( $r['p'] ?? 0 ),
			);
		}

		/**
		 * Findings grouped by word, most frequent first.
		 *
		 * @param string $search Word filter (contains).
		 * @param int    $offset Offset.
		 * @param int    $limit  Limit.
		 * @return array [ 'total' => int, 'rows' => [ word, hits, posts:[ [post_id, hits, context] ] ] ]
		 */
		public static function grouped( $search, $offset, $limit, $mode = 'words' ) {
			global $wpdb;
			$t    = self::table();
			$like = '%' . $wpdb->esc_like( $search ) . '%';   // '%%' matches every word
			list( $cond, $args ) = self::names_cond( $mode );
			if ( 'words' !== $mode && ! $args ) {
				return array( 'total' => 0, 'rows' => array() );
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; $cond holds only %s placeholders, passed as one array.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT LOWER(word)) FROM %i WHERE word LIKE %s{$cond}", array_merge( array( $t, $like ), $args ) ) );
			$words = $wpdb->get_results( $wpdb->prepare( "SELECT MIN(word) AS word, SUM(hits) AS hits, COUNT(DISTINCT post_id) AS posts FROM %i WHERE word LIKE %s{$cond} GROUP BY LOWER(word) ORDER BY hits DESC, word ASC LIMIT %d OFFSET %d", array_merge( array( $t, $like ), $args, array( (int) $limit, (int) $offset ) ) ), ARRAY_A );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$rows  = array();
			if ( $words ) {
				$names = array_map( array( __CLASS__, 'lower' ), wp_list_pluck( $words, 'word' ) );
				$in    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders.
				$found = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, word, hits, context FROM %i WHERE LOWER(word) IN ({$in}) ORDER BY hits DESC, post_id ASC", array_merge( array( $t ), $names ) ), ARRAY_A );
				foreach ( $words as $w ) {
					$rows[ self::lower( $w['word'] ) ] = array( 'word' => $w['word'], 'hits' => (int) $w['hits'], 'count' => (int) $w['posts'], 'posts' => array() );
				}
				foreach ( $found as $f ) {
					$k = self::lower( $f['word'] );   // MySQL groups words case-insensitively
					if ( isset( $rows[ $k ] ) && count( $rows[ $k ]['posts'] ) < 50 ) {
						$rows[ $k ]['posts'][] = array( (int) $f['post_id'], (int) $f['hits'], (string) $f['context'] );
					}
				}
			}
			// phpcs:enable
			return array( 'total' => $total, 'rows' => array_values( $rows ) );
		}

		/**
		 * All findings for the CSV export.
		 *
		 * @return array
		 */
		public static function all() {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT word, post_id, hits, context FROM %i ORDER BY word ASC, post_id ASC LIMIT 20000', self::table() ), ARRAY_A );
		}
	}
}
