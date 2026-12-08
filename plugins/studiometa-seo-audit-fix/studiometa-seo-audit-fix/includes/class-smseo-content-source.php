<?php
/**
 * Reads and writes content through whatever SEO plugin the site already uses.
 *
 * This is the unglamorous file that decides whether the product works on a
 * real site. A WordPress install almost always already has Yoast, Rank Math or
 * All in One SEO, and the meta description lives in that plugin's post meta.
 * Writing to our own key instead would leave the customer's actual meta
 * description untouched while we report success — the failure that makes a
 * tool untrustworthy, and one the customer only discovers weeks later in
 * Search Console.
 *
 * It also reads content from WordPress directly rather than fetching the
 * public URL. The backend crawls the rendered page because it must see what a
 * search engine sees; the editor-side gate reads the draft, which has no URL
 * yet.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Content_Source {

	/**
	 * Meta keys used by the major SEO plugins, in detection order.
	 *
	 * Order matters only when two are installed, which happens more often than
	 * it should during a migration. Preferring the one that is actually active
	 * avoids writing to a dormant plugin's key.
	 */
	const META_DESCRIPTION_KEYS = array(
		'yoast'    => '_yoast_wpseo_metadesc',
		'rankmath' => 'rank_math_description',
		'aioseo'   => '_aioseo_description',
		'seopress' => '_seopress_titles_desc',
		'squirrly' => '_sq_description',
	);

	/**
	 * Where the description lives on a site with no SEO plugin, for a post and
	 * for a category or tag. SMSEO_Head prints it. Asking the owner to install
	 * a second SEO plugin before this one could write a description was the
	 * first thing a new site (aarenocare.ca) ran into.
	 */
	const OWN_DESCRIPTION_KEY = '_smseo_meta_description';

	/** The same for the search title: SMSEO_Head prints it, the page keeps its name. */
	const OWN_TITLE_KEY = '_smseo_title';

	const TITLE_KEYS = array(
		'yoast'    => '_yoast_wpseo_title',
		'rankmath' => 'rank_math_title',
		'aioseo'   => '_aioseo_title',
		'seopress' => '_seopress_titles_title',
	);

	/** Which SEO plugin is active, or '' for none. */
	public static function detect_seo_plugin() {
		$cached = wp_cache_get( 'smseo_seo_plugin' );
		if ( false !== $cached ) {
			return $cached;
		}

		$detected = '';
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) {
			$detected = 'yoast';
		} elseif ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$detected = 'rankmath';
		} elseif ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			$detected = 'aioseo';
		} elseif ( defined( 'SEOPRESS_VERSION' ) ) {
			$detected = 'seopress';
		} elseif ( defined( 'SQ_VERSION' ) ) {
			$detected = 'squirrly';
		}

		wp_cache_set( 'smseo_seo_plugin', $detected );
		return $detected;
	}

	public static function get_meta_description( $post_id ) {
		$plugin = self::detect_seo_plugin();

		if ( 'aioseo' === $plugin && self::aioseo_model() ) {
			return self::stored_value( $post_id, 'description' );
		}

		// No SEO plugin: the description is the one this plugin prints, and
		// nothing else. A value a removed plugin left behind is printed by
		// nobody, and reading it made the page look as if it had one.
		if ( '' === $plugin ) {
			return (string) get_post_meta( $post_id, self::OWN_DESCRIPTION_KEY, true );
		}

		if ( isset( self::META_DESCRIPTION_KEYS[ $plugin ] ) ) {
			$value = get_post_meta( $post_id, self::META_DESCRIPTION_KEYS[ $plugin ], true );
			if ( '' !== $value ) {
				return (string) $value;
			}
		}

		// No active plugin, or it has no value stored: check every known key
		// before giving up, because a site that migrated from Yoast to Rank
		// Math often still has the Yoast value and nothing in the new one.
		foreach ( self::META_DESCRIPTION_KEYS as $key ) {
			$value = get_post_meta( $post_id, $key, true );
			if ( '' !== $value ) {
				return (string) $value;
			}
		}

		return '';
	}

	/**
	 * The postmeta key that holds the search title: the SEO plugin's, this
	 * plugin's own with none, or '' for a plugin whose storage is unknown.
	 *
	 * Search engines read the <title> tag, which an SEO plugin builds from this
	 * field (or from its template when the field is empty), not post_title.
	 * Comparing and writing post_title made every title suggestion refuse on a
	 * Yoast site ("Home" vs "École de Farsi… | Cours de persan…"), and applying
	 * one would have renamed the page rather than changed its search title.
	 */
	public static function seo_title_key() {
		$plugin = self::detect_seo_plugin();
		if ( '' === $plugin ) {
			return self::OWN_TITLE_KEY;
		}
		return isset( self::TITLE_KEYS[ $plugin ] ) ? self::TITLE_KEYS[ $plugin ] : '';
	}

	/** The search title stored for a post; '' means the SEO plugin's template is in use. */
	public static function get_seo_title( $post_id ) {
		$key = self::seo_title_key();
		if ( ! $key ) {
			return '';
		}
		return self::OWN_TITLE_KEY === $key ? (string) get_post_meta( $post_id, $key, true ) : self::stored_value( $post_id, 'title' );
	}

	/**
	 * All in One SEO keeps these in a table of its own and prints from that:
	 * writing its post meta stored the text and left the page as it was.
	 *
	 * @return string Its model class, or ''.
	 */
	private static function aioseo_model() {
		$model = '\AIOSEO\Plugin\Common\Models\Post';
		return class_exists( $model ) ? $model : '';
	}

	/**
	 * What the active SEO plugin itself holds for a post.
	 *
	 * @param int    $post_id Post.
	 * @param string $what    'title' or 'description'.
	 */
	public static function stored_value( $post_id, $what ) {
		$plugin = self::detect_seo_plugin();
		$model  = 'aioseo' === $plugin ? self::aioseo_model() : '';
		if ( $model ) {
			return (string) $model::getPost( (int) $post_id )->$what;
		}
		$keys = 'title' === $what ? self::TITLE_KEYS : self::META_DESCRIPTION_KEYS;
		return isset( $keys[ $plugin ] ) ? (string) get_post_meta( $post_id, $keys[ $plugin ], true ) : '';
	}

	private static function store_aioseo( $post_id, $what, $value ) {
		$model = 'aioseo' === self::detect_seo_plugin() ? self::aioseo_model() : '';
		if ( ! $model ) {
			return;
		}
		$row          = $model::getPost( (int) $post_id );
		$row->post_id = (int) $post_id;
		$row->$what   = '' === trim( (string) $value ) ? null : (string) $value;
		$row->save();
		// A save of the post lets page caches drop the old copy.
		wp_update_post( array( 'ID' => (int) $post_id ) );
	}

	/**
	 * Store a search title. '' removes it, so the SEO plugin's template applies
	 * again (that is what an undo of a first custom title must restore).
	 *
	 * @return true|WP_Error
	 */
	public static function set_seo_title( $post_id, $value ) {
		$key = self::seo_title_key();
		if ( ! $key ) {
			return new WP_Error( 'unsupported_seo_plugin', __( 'Your SEO plugin keeps the search title where SEO Audit & Fix cannot change it. Paste the suggestion into your SEO plugin\'s field for this page.', 'studiometa-seo-audit-fix' ) );
		}
		if ( '' === trim( (string) $value ) ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		self::store_aioseo( $post_id, 'title', $value );
		if ( self::OWN_TITLE_KEY === $key ) {
			// Moved into an SEO plugin if one is installed later.
			delete_option( SMSEO_Head::MOVED_OPTION );
		}
		// Same reason as set_meta_description: Yoast prints from its indexable,
		// rebuilt on save, not on a postmeta change.
		if ( 'yoast' === self::detect_seo_plugin() ) {
			wp_update_post( array( 'ID' => (int) $post_id ) );
		}
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function set_meta_description( $post_id, $value ) {
		$plugin = self::detect_seo_plugin();

		if ( $plugin && isset( self::META_DESCRIPTION_KEYS[ $plugin ] ) ) {
			update_post_meta( $post_id, self::META_DESCRIPTION_KEYS[ $plugin ], wp_slash( $value ) );
			self::store_aioseo( $post_id, 'description', $value );

			// Yoast prints the description from its own indexable table, which it
			// rebuilds when a post is saved, not when post meta changes. Without
			// this the change is stored but the public page keeps the old value
			// (found by the live smoke test, 2026-10-02). A save with nothing
			// changed makes no revision.
			if ( 'yoast' === $plugin ) {
				wp_update_post( array( 'ID' => (int) $post_id ) );
			}
			return true;
		}

		/*
		 * No SEO plugin: stored here and printed by SMSEO_Head, so the change
		 * is on the page, not only in the database. An empty value removes it,
		 * which is what Undo of a first description writes.
		 */
		if ( '' === $plugin ) {
			if ( '' === trim( (string) $value ) ) {
				delete_post_meta( $post_id, self::OWN_DESCRIPTION_KEY );
			} else {
				update_post_meta( $post_id, self::OWN_DESCRIPTION_KEY, wp_slash( $value ) );
			}
			// Moved into an SEO plugin again if one is installed later.
			delete_option( SMSEO_Head::MOVED_OPTION );
			return true;
		}

		// An SEO plugin this one does not know how to write to.
		return new WP_Error(
			'unsupported_seo_plugin',
			__( 'Your SEO plugin keeps the meta description where SEO Audit & Fix cannot change it. Paste the suggestion into your SEO plugin\'s field for this page.', 'studiometa-seo-audit-fix' )
		);
	}

	/**
	 * Keep one post out of search results, or let it back in.
	 *
	 * For a page that says "not found" but is published (a soft 404): the
	 * audit's advice was to unpublish or noindex it, and the owner had to
	 * find the setting themselves. Written where the site's SEO plugin reads
	 * it; the value it replaces is kept so Undo restores exactly that.
	 * With no SEO plugin the plugin adds the robots tag itself (see
	 * filter_wp_robots).
	 *
	 * @param int  $post_id Post.
	 * @param bool $on      True to keep it out of search, false to undo.
	 * @return true|WP_Error
	 */
	public static function set_noindex( $post_id, $on ) {
		$post_id = (int) $post_id;
		$plugin  = self::detect_seo_plugin();
		$saved   = get_post_meta( $post_id, '_smseo_noindex_before', true );

		switch ( $plugin ) {
			case 'yoast':
				$key = '_yoast_wpseo_meta-robots-noindex';
				if ( $on ) {
					update_post_meta( $post_id, '_smseo_noindex_before', array( 'v' => get_post_meta( $post_id, $key, true ) ) );
					update_post_meta( $post_id, $key, '1' );
				} else {
					self::restore_meta( $post_id, $key, $saved );
				}
				// Yoast reads its indexable table, rebuilt on save.
				wp_update_post( array( 'ID' => $post_id ) );
				break;

			case 'rankmath':
				$key    = 'rank_math_robots';
				$robots = (array) get_post_meta( $post_id, $key, true );
				if ( $on ) {
					update_post_meta( $post_id, '_smseo_noindex_before', array( 'v' => $robots ) );
					$robots = array_values( array_diff( $robots, array( 'index' ) ) );
					$robots[] = 'noindex';
					update_post_meta( $post_id, $key, array_values( array_unique( $robots ) ) );
				} else {
					self::restore_meta( $post_id, $key, $saved );
				}
				break;

			case 'seopress':
				$key = '_seopress_robots_index';
				if ( $on ) {
					update_post_meta( $post_id, '_smseo_noindex_before', array( 'v' => get_post_meta( $post_id, $key, true ) ) );
					update_post_meta( $post_id, $key, 'yes' );
				} else {
					self::restore_meta( $post_id, $key, $saved );
				}
				break;

			case '':
				// No SEO plugin: this plugin prints the robots tag itself.
				if ( $on ) {
					update_post_meta( $post_id, '_smseo_noindex', 1 );
				} else {
					delete_post_meta( $post_id, '_smseo_noindex' );
				}
				break;

			default:
				return new WP_Error(
					'unsupported_seo_plugin',
					__( 'Your SEO plugin keeps this setting where SEO Audit & Fix cannot change it. Open the page in the editor and set it to noindex in your SEO plugin\'s panel.', 'studiometa-seo-audit-fix' )
				);
		}

		if ( ! $on ) {
			delete_post_meta( $post_id, '_smseo_noindex_before' );
		}
		update_post_meta( $post_id, '_smseo_noindex_state', $on ? 1 : 0 );
		return true;
	}

	const CANONICAL_KEYS = array(
		'yoast'    => '_yoast_wpseo_canonical',
		'rankmath' => 'rank_math_canonical_url',
		'seopress' => '_seopress_robots_canonical',
	);

	/**
	 * Tell search engines which page is the main one (rel=canonical), or undo.
	 *
	 * For a short page whose topic a longer page covers (the audit's
	 * cannibalization finding): pointing it at the longer page keeps the
	 * content and its visitors but stops the two from competing. Same storage
	 * and Undo as set_noindex().
	 *
	 * @param int         $post_id Post.
	 * @param string|null $url     The main page, on this site; null to undo.
	 * @return true|WP_Error
	 */
	public static function set_canonical( $post_id, $url ) {
		$post_id = (int) $post_id;
		$plugin  = self::detect_seo_plugin();
		$saved   = get_post_meta( $post_id, '_smseo_canonical_before', true );

		if ( '' === $plugin ) {
			if ( $url ) {
				update_post_meta( $post_id, '_smseo_canonical', esc_url_raw( $url ) );
			} else {
				delete_post_meta( $post_id, '_smseo_canonical' );
			}
			return true;
		}
		if ( ! isset( self::CANONICAL_KEYS[ $plugin ] ) ) {
			return new WP_Error(
				'unsupported_seo_plugin',
				__( 'Your SEO plugin keeps this setting where SEO Audit & Fix cannot change it. Open the page in the editor and set its canonical URL in your SEO plugin\'s panel.', 'studiometa-seo-audit-fix' )
			);
		}

		$key = self::CANONICAL_KEYS[ $plugin ];
		if ( $url ) {
			if ( ! is_array( $saved ) ) {
				update_post_meta( $post_id, '_smseo_canonical_before', array( 'v' => get_post_meta( $post_id, $key, true ) ) );
			}
			update_post_meta( $post_id, $key, esc_url_raw( $url ) );
		} else {
			self::restore_meta( $post_id, $key, $saved );
			delete_post_meta( $post_id, '_smseo_canonical_before' );
		}
		if ( 'yoast' === $plugin ) {
			wp_update_post( array( 'ID' => $post_id ) );
		}
		return true;
	}

	/**
	 * An http:// address of this site, on a site whose address is https.
	 *
	 * On rds-persian.ca every canonical, og:url and schema url came out
	 * http:// although the site is https: the SEO plugin builds them from a
	 * scheme it detects per request, and on that host the request does not
	 * look like https. Rebuilding Yoast's data gave the same result. The site
	 * address is the authority; links to other sites are left alone.
	 */
	public static function force_https( $url ) {
		if ( ! is_string( $url ) || 0 !== stripos( $url, 'http://' ) || 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return $url;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $host ? 'https://' . substr( $url, 7 ) : $url;
	}

	/** Yoast's schema graph: every url / @id of this site, upgraded the same way. */
	public static function force_https_graph( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		array_walk_recursive(
			$graph,
			static function ( &$value, $key ) {
				if ( is_string( $value ) && in_array( $key, array( 'url', '@id', 'item', 'contentUrl', 'target' ), true ) ) {
					$value = self::force_https( $value );
				}
			}
		);
		return $graph;
	}

	/** get_canonical_url: the fallback canonical, for a site with no SEO plugin. */
	public static function filter_canonical( $url, $post ) {
		$ours = $post ? get_post_meta( (int) $post->ID, '_smseo_canonical', true ) : '';
		return $ours ? $ours : $url;
	}

	/**
	 * Give a page the main heading (H1) it lacks, without a model.
	 *
	 * Two ways, chosen by the owner: promote the page's own first sub-heading
	 * (a Divi 5 heading module, a Divi 4 heading shortcode, a block-editor
	 * heading or plain HTML) from H2 to H1, or add the page title as an H1 at
	 * the top of block-editor content. rds-persian.ca's gallery had its real
	 * title, "گالری تصاویر مدرسه", as a Divi H2; a drafted H1 there was paid
	 * for and then refused on Apply. The previous content is kept for Undo.
	 *
	 * @param int    $post_id Post.
	 * @param string $mode    'promote', 'insert' or 'undo'.
	 * @param string $text    The heading to promote, or the H1 to add.
	 * @return true|WP_Error
	 */
	public static function set_main_heading( $post_id, $mode, $text ) {
		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', __( 'This page no longer exists.', 'studiometa-seo-audit-fix' ) );
		}
		$content = (string) $post->post_content;

		if ( 'undo' === $mode ) {
			return self::undo_main_heading( $post->ID );
		} elseif ( 'promote' === $mode ) {
			$new = self::promote_heading( $content, (string) $text );
		} elseif ( 'unwrap' === $mode ) {
			$new = self::unwrap_embedded_documents( $content );
		} elseif ( 'demote' === $mode ) {
			$new = self::demote_headings( $content, array_filter( array_map( 'trim', explode( "\n", (string) $text ) ), 'strlen' ) );
		} else {
			$new = self::insert_heading( $content, (string) $text, $post->ID );
		}
		if ( is_wp_error( $new ) ) {
			return $new;
		}

		$before = SMSEO_Undo::capture( $post->ID );
		$saved  = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $new ) ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$patch = SMSEO_Undo::diff( $before, SMSEO_Undo::capture( $post->ID ) );
		update_post_meta( $post->ID, '_smseo_heading_patch', wp_slash( wp_json_encode( $patch ) ) );
		delete_post_meta( $post->ID, '_smseo_heading_before' );
		return true;
	}

	/** @return true|WP_Error */
	private static function undo_main_heading( $post_id ) {
		$patch = json_decode( (string) get_post_meta( $post_id, '_smseo_heading_patch', true ), true );
		if ( empty( $patch['parts'] ) ) {
			// Changed by an older version, which kept the whole content.
			$old   = (string) get_post_meta( $post_id, '_smseo_heading_before', true );
			$patch = '' === $old ? null : SMSEO_Undo::from_content( $post_id, $old );
		}
		if ( empty( $patch['parts'] ) ) {
			return new WP_Error( 'nothing_to_undo', __( 'There is nothing to undo on this page.', 'studiometa-seo-audit-fix' ) );
		}
		$done = SMSEO_Undo::restore( $post_id, $patch );
		if ( true === $done ) {
			delete_post_meta( $post_id, '_smseo_heading_patch' );
			delete_post_meta( $post_id, '_smseo_heading_before' );
		}
		return $done;
	}

	/** Content with the H2 that reads $text turned into the H1. */
	private static function promote_heading( $content, $text ) {
		$text = trim( wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $text ) {
			return new WP_Error( 'no_heading', __( 'No heading to promote.', 'studiometa-seo-audit-fix' ) );
		}
		$q = preg_quote( $text, '/' );

		// Divi 5: a block comment whose JSON holds the text and the level.
		if ( preg_match_all( '/<!-- wp:divi\/heading (\{.*?\}) (\/)?-->/s', $content, $all, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $all[1] as $i => $json ) {
				$attrs = $json[0];
				$plain = json_decode( $attrs, true ) ? wp_json_encode( json_decode( $attrs, true ), JSON_UNESCAPED_UNICODE ) : $attrs;
				if ( false === strpos( $plain, $text ) || false === strpos( $attrs, '"headingLevel":"h2"' ) ) {
					continue;
				}
				$fixed = preg_replace( '/"headingLevel":"h2"/', '"headingLevel":"h1"', $attrs, 1 );
				return substr_replace( $content, $fixed, $json[1], strlen( $attrs ) );
			}
		}

		// Divi 4: [et_pb_heading title="..." title_level="h2"].
		if ( preg_match( '/\[et_pb_heading\b[^\]]*title="' . $q . '"[^\]]*\]/u', $content, $m, PREG_OFFSET_CAPTURE ) && false !== strpos( $m[0][0], 'title_level="h2"' ) ) {
			$fixed = str_replace( 'title_level="h2"', 'title_level="h1"', $m[0][0] );
			return substr_replace( $content, $fixed, $m[0][1], strlen( $m[0][0] ) );
		}

		// Block editor heading, then plain HTML.
		$block = '/<!-- wp:heading( \{[^}]*\})? -->(\s*)<h2([^>]*)>(\s*' . $q . '\s*)<\/h2>(\s*)<!-- \/wp:heading -->/u';
		if ( preg_match( $block, $content, $m, PREG_OFFSET_CAPTURE ) ) {
			$attrs = $m[1][0] ? json_decode( trim( $m[1][0] ), true ) : array();
			$attrs = is_array( $attrs ) ? $attrs : array();
			$attrs['level'] = 1;
			$fixed = '<!-- wp:heading ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' -->' . $m[2][0] . '<h1' . $m[3][0] . '>' . $m[4][0] . '</h1>' . $m[5][0] . '<!-- /wp:heading -->';
			return substr_replace( $content, $fixed, $m[0][1], strlen( $m[0][0] ) );
		}
		if ( preg_match( '/<h2([^>]*)>(\s*' . $q . '\s*)<\/h2>/u', $content, $m, PREG_OFFSET_CAPTURE ) ) {
			return substr_replace( $content, '<h1' . $m[1][0] . '>' . $m[2][0] . '</h1>', $m[0][1], strlen( $m[0][0] ) );
		}

		return new WP_Error(
			'heading_not_in_content',
			__( 'This heading comes from your theme or page builder, not from the page text, so it cannot be changed from here. Change its level to H1 in the page builder.', 'studiometa-seo-audit-fix' )
		);
	}

	/**
	 * Content with the named extra H1s set to H2.
	 *
	 * The texts come from the page as it renders (the audit's H1 list minus
	 * the one to keep): a Divi 5 heading module stores no level when it uses
	 * the default, which is H1, and presets change it, so the block alone does
	 * not say which modules render as H1. rds-persian.ca's home page had four.
	 * Block attributes are re-encoded with WordPress's own serializer, checked
	 * to give back the same bytes for an unchanged block.
	 *
	 * @param string   $content Post content.
	 * @param string[] $texts   Headings to demote.
	 */
	private static function demote_headings( $content, array $texts ) {
		$norm = static function ( $t ) {
			$t = html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' );
			$t = preg_replace( '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $t );
			return trim( preg_replace( '/\s+/u', ' ', $t ) );
		};
		$wanted = array_flip( array_map( $norm, $texts ) );
		if ( ! $wanted ) {
			return new WP_Error( 'no_heading', __( 'No heading to promote.', 'studiometa-seo-audit-fix' ) );
		}
		$done = 0;

		// Divi 5 heading modules.
		if ( preg_match_all( '/<!-- wp:divi\/heading (\{.*?\}) (\/)?-->/s', $content, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( array_reverse( $all ) as $m ) {
				$json  = $m[1][0];
				$attrs = json_decode( $json, true );
				if ( ! is_array( $attrs ) || serialize_block_attributes( $attrs ) !== $json ) {
					continue; // Not something we can rewrite byte-safely.
				}
				$title = $norm( $attrs['title']['innerContent']['desktop']['value'] ?? '' );
				if ( '' === $title || ! isset( $wanted[ $title ] ) ) {
					continue;
				}
				$attrs['title']['decoration']['font']['font']['desktop']['value']['headingLevel'] = 'h2';
				$content = substr_replace( $content, serialize_block_attributes( $attrs ), $m[1][1], strlen( $json ) );
				++$done;
			}
		}

		// Divi 4 shortcodes and plain HTML.
		foreach ( array_keys( $wanted ) as $t ) {
			$q       = preg_quote( $t, '/' );
			$content = preg_replace_callback(
				'/\[et_pb_heading\b[^\]]*title="' . $q . '"[^\]]*\]/u',
				static function ( $m ) use ( &$done ) {
					++$done;
					return false !== strpos( $m[0], 'title_level=' )
						? preg_replace( '/title_level="h1"/', 'title_level="h2"', $m[0] )
						: substr( $m[0], 0, -1 ) . ' title_level="h2"]';
				},
				$content
			);
			$content = preg_replace_callback(
				'/<h1([^>]*)>(\s*' . $q . '\s*)<\/h1>/u',
				static function ( $m ) use ( &$done ) {
					++$done;
					return '<h2' . $m[1] . '>' . $m[2] . '</h2>';
				},
				$content
			);
		}

		if ( ! $done ) {
			return new WP_Error(
				'heading_not_in_content',
				__( 'This heading comes from your theme or page builder, not from the page text, so it cannot be changed from here. Change its level to H1 in the page builder.', 'studiometa-seo-audit-fix' )
			);
		}
		return $content;
	}

	/**
	 * Strip the document wrapper from HTML pasted into the page.
	 *
	 * A code block holding a whole HTML document puts a second <head> and
	 * <title> in the page body. Only the wrapper goes: <!DOCTYPE>, <html>,
	 * <head>, <body> tags, the <title>, and the charset / viewport metas. The
	 * styles, links and markup inside stay. Divi 5 code modules keep the HTML
	 * in their block attributes, rewritten with WordPress's own serializer.
	 */
	private static function unwrap_embedded_documents( $content ) {
		$strip = static function ( $html ) {
			$out = preg_replace(
				array(
					'/<!DOCTYPE[^>]*>/i',
					'/<\/?(html|head|body)\b[^>]*>/i',
					'/<title\b[^>]*>.*?<\/title>/is',
					'/<meta\s+charset=[^>]*>/i',
					'/<meta\s+name=["\']viewport["\'][^>]*>/i',
				),
				'',
				$html
			);
			return is_string( $out ) ? $out : $html;
		};
		$changed = false;

		if ( preg_match_all( '/<!-- wp:divi\/(?:code|fullwidth-code) (\{.*?\}) (\/)?-->/s', $content, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( array_reverse( $all ) as $m ) {
				$json  = $m[1][0];
				$attrs = json_decode( $json, true );
				if ( ! is_array( $attrs ) || serialize_block_attributes( $attrs ) !== $json ) {
					continue;
				}
				$walk = static function ( &$node ) use ( &$walk, $strip, &$changed ) {
					if ( is_string( $node ) ) {
						if ( preg_match( '/<title\b|<head\b|<html\b/i', $node ) ) {
							$node    = $strip( $node );
							$changed = true;
						}
					} elseif ( is_array( $node ) ) {
						foreach ( $node as &$child ) {
							$walk( $child );
						}
					}
				};
				$walk( $attrs );
				$content = substr_replace( $content, serialize_block_attributes( $attrs ), $m[1][1], strlen( $json ) );
			}
		}
		// Divi 4 code shortcodes and plain HTML in the content.
		if ( preg_match( '/<title\b|<head\b/i', $content ) ) {
			$content = $strip( $content );
			$changed = true;
		}

		if ( ! $changed ) {
			return new WP_Error( 'nothing_embedded', __( 'No pasted HTML document was found in this page\'s content; it may come from the theme.', 'studiometa-seo-audit-fix' ) );
		}
		return $content;
	}

	/** Block-editor content with an H1 added at the top. */
	private static function insert_heading( $content, $text, $post_id ) {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return new WP_Error( 'no_heading', __( 'No heading to add.', 'studiometa-seo-audit-fix' ) );
		}
		// A builder lays its page out itself; a block put above it lands
		// outside the design. Promoting the builder's own heading is the fix.
		if ( false !== strpos( $content, '<!-- wp:divi/' ) || false !== strpos( $content, '[et_pb_' ) || self::is_elementor_page( $post_id ) ) {
			return new WP_Error(
				'builder_page',
				__( 'This page is laid out by a page builder. Make one of its own headings the H1 instead.', 'studiometa-seo-audit-fix' )
			);
		}
		if ( preg_match( '/<h1[\s>]/i', $content ) ) {
			return new WP_Error( 'has_h1', __( 'This page already has an H1.', 'studiometa-seo-audit-fix' ) );
		}
		$h1 = '<!-- wp:heading {"level":1} -->' . "\n" . '<h1 class="wp-block-heading">' . esc_html( $text ) . '</h1>' . "\n" . '<!-- /wp:heading -->';
		return $h1 . "\n\n" . $content;
	}

	/**
	 * Keep a category or tag archive out of search, or let it back in.
	 *
	 * Same storage rules as set_noindex(): where the SEO plugin reads it, the
	 * value it replaces kept for Undo, our own robots tag with no SEO plugin.
	 *
	 * @return true|WP_Error
	 */
	public static function set_term_noindex( $term_id, $taxonomy, $on ) {
		$term_id = (int) $term_id;
		$saved   = get_term_meta( $term_id, '_smseo_noindex_before', true );
		switch ( self::detect_seo_plugin() ) {
			case 'yoast':
				$all  = get_option( 'wpseo_taxonomy_meta', array() );
				$prev = $all[ $taxonomy ][ $term_id ]['wpseo_noindex'] ?? '';
				if ( $on ) {
					update_term_meta( $term_id, '_smseo_noindex_before', array( 'v' => $prev ) );
					$all[ $taxonomy ][ $term_id ]['wpseo_noindex'] = 'noindex';
				} elseif ( is_array( $saved ) && '' !== ( $saved['v'] ?? '' ) ) {
					$all[ $taxonomy ][ $term_id ]['wpseo_noindex'] = $saved['v'];
				} else {
					unset( $all[ $taxonomy ][ $term_id ]['wpseo_noindex'] );
				}
				update_option( 'wpseo_taxonomy_meta', $all );
				break;
			case 'rankmath':
				$robots = (array) get_term_meta( $term_id, 'rank_math_robots', true );
				if ( $on ) {
					update_term_meta( $term_id, '_smseo_noindex_before', array( 'v' => $robots ) );
					update_term_meta( $term_id, 'rank_math_robots', array_values( array_unique( array_merge( array_diff( $robots, array( 'index' ) ), array( 'noindex' ) ) ) ) );
				} elseif ( is_array( $saved ) && ! empty( $saved['v'] ) ) {
					update_term_meta( $term_id, 'rank_math_robots', $saved['v'] );
				} else {
					delete_term_meta( $term_id, 'rank_math_robots' );
				}
				break;
			case 'seopress':
				if ( $on ) {
					update_term_meta( $term_id, '_smseo_noindex_before', array( 'v' => get_term_meta( $term_id, '_seopress_robots_index', true ) ) );
					update_term_meta( $term_id, '_seopress_robots_index', 'yes' );
				} elseif ( is_array( $saved ) && '' !== ( $saved['v'] ?? '' ) ) {
					update_term_meta( $term_id, '_seopress_robots_index', $saved['v'] );
				} else {
					delete_term_meta( $term_id, '_seopress_robots_index' );
				}
				break;
			case '':
				if ( $on ) {
					update_term_meta( $term_id, '_smseo_noindex', 1 );
				} else {
					delete_term_meta( $term_id, '_smseo_noindex' );
				}
				break;
			default:
				return new WP_Error( 'unsupported_seo_plugin', __( 'Your SEO plugin keeps this setting where SEO Audit & Fix cannot change it.', 'studiometa-seo-audit-fix' ) );
		}
		if ( ! $on ) {
			delete_term_meta( $term_id, '_smseo_noindex_before' );
		}
		// Yoast rebuilds an archive's indexable on a term save.
		wp_update_term( $term_id, $taxonomy, array() );
		return true;
	}

	/** Whether SEO Audit & Fix set this post to noindex (and has not undone it). */
	public static function noindex_by_us( $post_id ) {
		return (bool) get_post_meta( (int) $post_id, '_smseo_noindex_state', true );
	}

	private static function restore_meta( $post_id, $key, $saved ) {
		if ( is_array( $saved ) && array_key_exists( 'v', $saved ) && '' !== $saved['v'] && array() !== $saved['v'] ) {
			update_post_meta( $post_id, $key, $saved['v'] );
		} else {
			delete_post_meta( $post_id, $key );
		}
	}

	/** wp_robots: the fallback noindex, for a site with no SEO plugin. */
	public static function filter_wp_robots( $robots ) {
		$archive = ( is_category() || is_tag() || is_tax() ) && get_term_meta( (int) get_queried_object_id(), '_smseo_noindex', true );
		if ( $archive || ( is_singular() && get_post_meta( (int) get_queried_object_id(), '_smseo_noindex', true ) ) ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
		}
		return $robots;
	}

	/**
	 * Body text for a post, block-aware.
	 *
	 * render_block is deliberately not called: rendering runs third-party code
	 * in an admin request, and for scoring purposes the source text is what
	 * matters. Reusable blocks and patterns resolve to their content, which is
	 * the one case where the source alone would be misleading.
	 *
	 * ── Page builders ─────────────────────────────────────────────────────
	 *
	 * Elementor keeps a page's real copy in `_elementor_data` postmeta as
	 * JSON; post_content is typically empty or a stale fallback, so a page
	 * with a full Elementor-built homepage would otherwise score as having no
	 * content at all. Checked first and, when present, used as the source.
	 *
	 * Divi (and other shortcode-based builders like WPBakery) keep real body
	 * copy directly in post_content, but wrapped in shortcodes such as
	 * `[et_pb_text]…[/et_pb_text]`. strip_shortcodes() deletes a *registered*
	 * shortcode's entire match — tag and body — which silently deleted that
	 * copy along with the tag. unwrap_shortcodes_keep_text() keeps the body
	 * and drops only the brackets around it.
	 */
	public static function get_content_text( $post ) {
		if ( self::is_elementor_page( $post->ID ) ) {
			$elementor_text = self::elementor_text( $post->ID );
			if ( '' !== $elementor_text ) {
				return $elementor_text;
			}
		}

		$content = $post->post_content;

		if ( function_exists( 'parse_blocks' ) && has_blocks( $content ) ) {
			$content = self::blocks_to_text( parse_blocks( $content ) );
		}

		$content = wp_strip_all_tags( self::unwrap_shortcodes_keep_text( $content ) );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $content ) );
	}

	/**
	 * Text-bearing settings keys across the common Elementor (and Elementor
	 * Pro) widgets — Text Editor, Heading, Button, Testimonial, Icon Box,
	 * Tabs/Accordion, Image Caption. Not exhaustive over every widget that
	 * ships or third-party ones, but covers the copy an audit needs to see.
	 */
	const ELEMENTOR_TEXT_KEYS = array(
		'title',
		'editor',
		'text',
		'sub_title',
		'description',
		'caption',
		'content',
		'html',
		'testimonial_content',
		'tab_content',
	);

	/**
	 * Is this page rendered by Elementor rather than from post_content?
	 *
	 * `_elementor_edit_mode = builder` is what Elementor itself checks. A page
	 * can carry stale `_elementor_data` from an abandoned experiment while
	 * actually rendering post_content, so the data alone is not the signal.
	 */
	public static function is_elementor_page( $post_id ) {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Writes go to post_content, which an Elementor page does not render — an
	 * apply would report success and change nothing the visitor sees. The
	 * same "applied, nothing happened" failure this class exists to prevent
	 * for meta descriptions, so it refuses the same way.
	 */
	public static function elementor_refusal() {
		return new WP_Error(
			'elementor_page',
			__( 'This page is built with Elementor, which does not render post content, so this change cannot be applied automatically. Copy the suggestion and paste it into the widget in the Elementor editor.', 'studiometa-seo-audit-fix' )
		);
	}

	/** @return string '' when this post has no (or empty) Elementor data. */
	private static function elementor_text( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return '';
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return '';
		}

		$out = self::elementor_walk( $data, 0 );
		return trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
	}

	/** Recurses Elementor's element tree (`elements` nests sections → columns → widgets). */
	private static function elementor_walk( array $elements, $depth ) {
		if ( $depth > 12 ) {
			return array();
		}

		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}

			if ( ! empty( $el['settings'] ) && is_array( $el['settings'] ) ) {
				foreach ( self::ELEMENTOR_TEXT_KEYS as $key ) {
					if ( empty( $el['settings'][ $key ] ) || ! is_string( $el['settings'][ $key ] ) ) {
						continue;
					}
					$text = trim( wp_strip_all_tags( $el['settings'][ $key ] ) );
					if ( '' !== $text ) {
						$out[] = $text;
					}
				}
			}

			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$out = array_merge( $out, self::elementor_walk( $el['elements'], $depth + 1 ) );
			}
		}
		return $out;
	}

	/**
	 * Unwrap paired shortcodes, keeping their inner text, instead of
	 * strip_shortcodes() — which deletes the whole match, tag and body.
	 *
	 * Iterates to a fixed point rather than a single pass: builder content
	 * nests unrelated tag names several levels deep (section → row → column →
	 * text), and one pass only unwraps whichever pair is outermost, leaving
	 * the inner ones still bracketed inside the replacement. Bounded so
	 * malformed content (an unclosed `[` from pasted text, say) cannot loop
	 * forever.
	 *
	 * What's left after this — self-closing shortcodes like `[gallery]` or
	 * attribute-only ones with no body worth keeping — is what
	 * strip_shortcodes() removes, same as before.
	 */
	private static function unwrap_shortcodes_keep_text( $content ) {
		$iterations = 0;
		do {
			$before  = $content;
			$content = preg_replace( '/\[([a-zA-Z0-9_-]+)([^\]]*)\](.*?)\[\/\1\]/s', '$3', $content );
			// null means PCRE gave up (backtrack limit on a very large page) —
			// keep what the last good pass produced rather than losing it all.
			if ( null === $content ) {
				$content = $before;
				break;
			}
			$iterations++;
		} while ( $content !== $before && $iterations < 20 );

		return strip_shortcodes( $content );
	}

	private static function blocks_to_text( array $blocks, $depth = 0 ) {
		if ( $depth > 8 ) {
			return '';
		}
		$out = array();
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['innerBlocks'] ) ) {
				$out[] = self::blocks_to_text( $block['innerBlocks'], $depth + 1 );
			}
			if ( ! empty( $block['innerHTML'] ) ) {
				$out[] = $block['innerHTML'];
			}
		}
		return implode( "\n", array_filter( $out ) );
	}

	/** Smallest paragraph the crawler counts as the opening (mirrors extractFirstParagraph). */
	const INTRO_MIN_CHARS = 40;

	/**
	 * The opening paragraph in stored content, the way the crawler finds it on
	 * the rendered page: the first paragraph with at least 40 characters of text.
	 *
	 * Two shapes exist. Block and page-builder content has <p> elements. Classic
	 * editor content has none: paragraphs are plain text separated by a blank
	 * line, and WordPress adds the <p> when it prints the page. Looking only for
	 * <p> skipped the real opening and picked a later paragraph, so every
	 * suggestion for such a page was refused as "the page changed" although
	 * nobody had edited it (studiometa.io, 2026-10-02).
	 *
	 * @return array{offset:int,length:int,open:string,inner:string,close:string}|null
	 */
	private static function find_intro( $content ) {
		// A page whose paragraphs are all short still has an opening: the first one.
		foreach ( array( self::INTRO_MIN_CHARS, 1 ) as $min ) {
			$found = self::find_intro_at_least( $content, $min );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	private static function find_intro_at_least( $content, $min ) {
		$content = (string) $content;
		$parts   = preg_split( '/(\R[ \t]*\R\s*)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return null;
		}
		$block_start = '/^\s*<(?:h[1-6]|ul|ol|li|table|div|blockquote|figure|pre|hr|form|section|nav|script|style|iframe)\b/i';
		$long_enough = static function ( $html ) use ( $min ) {
			$text = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
			return ( function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text ) ) >= $min;
		};

		foreach ( $parts as $i => $part ) {
			if ( 0 !== $i % 2 ) {
				continue; // A separator.
			}
			list( $segment, $base ) = $part;

			if ( false !== stripos( $segment, '<p' ) && preg_match_all( '/<p(?:\s[^>]*)?>(.*?)<\/p>/is', $segment, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m as $p ) {
					if ( $long_enough( $p[1][0] ) ) {
						$open = substr( $p[0][0], 0, strpos( $p[0][0], '>' ) + 1 );
						return array(
							'offset' => $base + $p[0][1],
							'length' => strlen( $p[0][0] ),
							'open'   => $open,
							'inner'  => $p[1][0],
							'close'  => '</p>',
						);
					}
				}
				continue;
			}

			if ( preg_match( $block_start, $segment ) || 0 === strpos( ltrim( $segment ), '<!--' ) ) {
				continue; // A heading, list, block comment and the like.
			}
			if ( ! $long_enough( $segment ) ) {
				continue;
			}
			$trimmed = trim( $segment );
			$lead    = strlen( $segment ) - strlen( ltrim( $segment ) );
			return array(
				'offset' => $base + $lead,
				'length' => strlen( $trimmed ),
				'open'   => '',
				'inner'  => $trimmed,
				'close'  => '',
			);
		}
		return null;
	}

	/**
	 * First H1 or first paragraph, as plain text.
	 *
	 * Used to show the customer what a suggestion would replace, and to hash
	 * for the concurrency check.
	 */
	public static function get_block_text( $post, $field ) {
		$content = self::body_html( $post );

		if ( 'h1' === $field ) {
			if ( preg_match( '/<h1[^>]*>(.*?)<\/h1>/is', $content, $m ) ) {
				return trim( wp_strip_all_tags( $m[1] ) );
			}
			$divi = self::divi_headings( $content, 'h1' );
			if ( $divi ) {
				return trim( wp_strip_all_tags( $divi[0]['title'] ) );
			}
			// Many themes render the post title as the H1 and the content has
			// none of its own. Reporting the title is more useful than an
			// empty string the customer cannot act on.
			return $post->post_title;
		}

		if ( 'intro' === $field ) {
			$intro = self::find_intro( $content );
			if ( $intro ) {
				return trim( wp_strip_all_tags( $intro['inner'] ) );
			}
			$text = self::get_content_text( $post );
			$parts = preg_split( "/\n\n/", $text, 2 );
			return isset( $parts[0] ) ? trim( $parts[0] ) : '';
		}

		return '';
	}

	/**
	 * Meta description of a category/tag archive.
	 *
	 * Each SEO plugin keeps it per term, in its own place: Yoast in one option
	 * holding every term's settings, Rank Math and SEOPress in term meta. With
	 * no SEO plugin it is this plugin's own term meta, printed by SMSEO_Head.
	 * Returns null for an SEO plugin whose storage is unknown, so the caller
	 * can refuse rather than write somewhere nothing reads.
	 */
	public static function get_term_meta_description( $term_id, $taxonomy ) {
		switch ( self::detect_seo_plugin() ) {
			case '':
				return (string) get_term_meta( $term_id, self::OWN_DESCRIPTION_KEY, true );
			case 'yoast':
				if ( class_exists( 'WPSEO_Taxonomy_Meta' ) ) {
					return (string) WPSEO_Taxonomy_Meta::get_term_meta( (int) $term_id, $taxonomy, 'desc' );
				}
				$all = get_option( 'wpseo_taxonomy_meta', array() );
				return isset( $all[ $taxonomy ][ $term_id ]['wpseo_desc'] ) ? (string) $all[ $taxonomy ][ $term_id ]['wpseo_desc'] : '';
			case 'rankmath':
				return (string) get_term_meta( $term_id, 'rank_math_description', true );
			case 'seopress':
				return (string) get_term_meta( $term_id, '_seopress_titles_desc', true );
			default:
				return null;
		}
	}

	/** @return true|WP_Error */
	public static function set_term_meta_description( $term_id, $taxonomy, $value ) {
		$result = self::store_term_meta_description( $term_id, $taxonomy, $value );
		if ( true === $result ) {
			/*
			 * Save the term so every listener sees the change. Yoast prints an
			 * archive's description from its indexable table, which it only
			 * rebuilds on a term save: writing the setting alone reported
			 * "Applied" while studiometa.io's category page showed nothing.
			 * The save also lets page caches purge the archive.
			 */
			wp_update_term( (int) $term_id, $taxonomy, array() );
		}
		return $result;
	}

	/** @return true|WP_Error */
	private static function store_term_meta_description( $term_id, $taxonomy, $value ) {
		switch ( self::detect_seo_plugin() ) {
			case 'yoast':
				/*
				 * Yoast's own setter, when it is loaded, validates and clears its
				 * caches. The option is the fallback because the class is only
				 * loaded in some request contexts.
				 */
				if ( class_exists( 'WPSEO_Taxonomy_Meta' ) && method_exists( 'WPSEO_Taxonomy_Meta', 'set_value' ) ) {
					WPSEO_Taxonomy_Meta::set_value( (int) $term_id, $taxonomy, 'wpseo_desc', $value );
				} else {
					$all = get_option( 'wpseo_taxonomy_meta', array() );
					$all[ $taxonomy ][ (int) $term_id ]['wpseo_desc'] = $value;
					update_option( 'wpseo_taxonomy_meta', $all );
				}
				return true;
			case 'rankmath':
				update_term_meta( $term_id, 'rank_math_description', wp_slash( $value ) );
				return true;
			case 'seopress':
				update_term_meta( $term_id, '_seopress_titles_desc', wp_slash( $value ) );
				return true;
			case '':
				if ( '' === trim( (string) $value ) ) {
					delete_term_meta( $term_id, self::OWN_DESCRIPTION_KEY );
				} else {
					update_term_meta( $term_id, self::OWN_DESCRIPTION_KEY, wp_slash( $value ) );
				}
				delete_option( SMSEO_Head::MOVED_OPTION );
				return true;
			default:
				return new WP_Error(
					'unsupported_seo_plugin',
					__( 'Your SEO plugin keeps category and tag descriptions where SEO Audit & Fix cannot change them. Paste the suggestion into your SEO plugin\'s field for this category.', 'studiometa-seo-audit-fix' )
				);
		}
	}

	/**
	 * Text as a reader sees it, for comparing what the crawler saw on the
	 * rendered page with what is stored in the editor.
	 *
	 * The two differ in ways that are not edits: WordPress turns "-" into "–"
	 * and straight quotes into curly ones on output (wptexturize), encodes
	 * entities, and wraps lines. Comparing raw strings reported "this page
	 * changed" on a page nobody had touched.
	 */
	public static function normalize_text( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace(
			array( "\u{2013}", "\u{2014}", "\u{2012}", "\u{2212}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{00A0}" ),
			array( '-', '-', '-', '-', "'", "'", '"', '"', ' ' ),
			$text
		);
		$text = preg_replace( '/\s+/u', ' ', $text );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $text ) ) : strtolower( trim( $text ) );
	}

	/**
	 * The text of the page as the editing code should see it: an Elementor
	 * page's widgets, otherwise post_content.
	 */
	public static function body_html( $post ) {
		return SMSEO_Builders::is_elementor( $post ) ? SMSEO_Builders::body_html( $post ) : (string) $post->post_content;
	}

	/**
	 * Divi 4 Heading modules, which keep their text in shortcode attributes
	 * rather than in an <h1> tag.
	 *
	 * @param string      $content post_content.
	 * @param string|null $level   Only modules at this level ('h1'), or all.
	 * @return array<int,array{title:string,level:string,offset:int,length:int,attrs:string}>
	 */
	public static function divi_headings( $content, $level = null ) {
		$out = array();
		if ( false === strpos( $content, '[et_pb_heading' ) ) {
			return $out;
		}
		if ( ! preg_match_all( '/\[et_pb_heading\b([^\]]*)\]/', $content, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return $out;
		}
		foreach ( $m as $match ) {
			$attrs = $match[1][0];
			$title = preg_match( '/\btitle="([^"]*)"/', $attrs, $t ) ? html_entity_decode( $t[1], ENT_QUOTES, 'UTF-8' ) : '';
			$lvl   = preg_match( '/\btitle_level="(h[1-6])"/', $attrs, $l ) ? $l[1] : 'h1'; // Divi's default level is h1.
			if ( '' === trim( $title ) || ( null !== $level && $lvl !== $level ) ) {
				continue;
			}
			$out[] = array( 'title' => $title, 'level' => $lvl, 'offset' => $match[0][1], 'length' => strlen( $match[0][0] ), 'attrs' => $attrs );
		}
		return $out;
	}

	/**
	 * Main headings written in the post content (not the theme's title).
	 *
	 * @return string[] Plain text of each <h1>, in order.
	 */
	public static function content_h1_texts( $post ) {
		$html  = self::body_html( $post );
		$found = array();
		if ( preg_match_all( '/<h1[^>]*>(.*?)<\/h1>/is', $html, $m ) ) {
			$found = $m[1];
		}
		foreach ( self::divi_headings( $html, 'h1' ) as $h ) {
			$found[] = $h['title'];
		}
		return array_map(
			function ( $inner ) {
				return trim( wp_strip_all_tags( $inner ) );
			},
			$found
		);
	}

	/**
	 * Turn the named main headings in post_content into H2s, wording intact.
	 *
	 * Only headings whose text matches one of $targets are touched, so the
	 * one the page keeps is never demoted by accident. A block-editor heading
	 * carries its level in the block comment as well as the tag; both change,
	 * or the editor would flag the block as invalid on next open.
	 *
	 * @param string[] $targets Heading texts to demote, as the crawler saw them.
	 * @return string|WP_Error New post_content.
	 */
	public static function demote_h1s( $post, array $targets ) {
		if ( SMSEO_Builders::is_elementor( $post ) ) {
			return SMSEO_Builders::edit(
				$post,
				function ( $piece ) use ( $targets ) {
					return self::demote_h1s( $piece, $targets );
				},
				true
			);
		}
		if ( self::is_elementor_page( $post->ID ) ) {
			return self::elementor_refusal();
		}

		$wanted = array_map( array( __CLASS__, 'normalize_text' ), $targets );
		$count  = 0;

		$content = preg_replace_callback(
			'/(<!--\s*wp:heading(\s+\{[^}]*\})?\s*-->\s*)?<h1([^>]*)>(.*?)<\/h1>/is',
			function ( $m ) use ( $wanted, &$count ) {
				if ( ! in_array( self::normalize_text( $m[4] ), $wanted, true ) ) {
					return $m[0];
				}
				++$count;
				$comment = $m[1];
				if ( '' !== $comment ) {
					// Level 2 is the block's default, so the attribute goes.
					$comment = preg_replace( '/"level"\s*:\s*1\s*,?/', '', $comment );
					$comment = preg_replace( '/\{\s*,?\s*\}/', '', $comment );
					$comment = preg_replace( '/,\s*\}/', '}', $comment );
					$comment = preg_replace( '/wp:heading\s+-->/', 'wp:heading -->', $comment );
				}
				return $comment . '<h2' . $m[3] . '>' . $m[4] . '</h2>';
			},
			$post->post_content
		);

		// Divi Heading modules: lower the level attribute, wording untouched.
		$divi = array_reverse( self::divi_headings( (string) $content, 'h1' ) );
		foreach ( $divi as $h ) {
			if ( ! in_array( self::normalize_text( $h['title'] ), $wanted, true ) ) {
				continue;
			}
			$attrs = false !== strpos( $h['attrs'], 'title_level=' )
				? preg_replace( '/\btitle_level="h1"/', 'title_level="h2"', $h['attrs'], 1 )
				: $h['attrs'] . ' title_level="h2"';
			$content = substr_replace( $content, '[et_pb_heading' . $attrs . ']', $h['offset'], $h['length'] );
			++$count;
		}

		if ( 0 === $count ) {
			return new WP_Error(
				'h1_not_in_content',
				__( 'None of these headings are in the page content, so nothing was changed.', 'studiometa-seo-audit-fix' )
			);
		}
		return $content;
	}

	/**
	 * Replace the first H1 or first paragraph in post_content.
	 *
	 * @return string|WP_Error New post_content.
	 */
	public static function replace_block_text( $post, $field, $value ) {
		if ( SMSEO_Builders::is_elementor( $post ) ) {
			return SMSEO_Builders::edit(
				$post,
				function ( $piece, $type ) use ( $field, $value ) {
					// An opening paragraph goes in a text widget that already has a
					// paragraph; never prepend Gutenberg markup into a widget.
					if ( 'intro' === $field && ( 'editor' !== $type || ! preg_match( '/<p[\s>]/i', $piece->post_content ) ) ) {
						return new WP_Error( 'skip', '' );
					}
					return self::replace_block_text( $piece, $field, $value );
				}
			);
		}
		if ( self::is_elementor_page( $post->ID ) ) {
			return self::elementor_refusal();
		}

		$content = $post->post_content;
		$escaped = wp_kses_post( $value );

		if ( 'h1' === $field ) {
			if ( preg_match( '/<h1([^>]*)>(.*?)<\/h1>/is', $content, $m ) ) {
				return str_replace( $m[0], '<h1' . $m[1] . '>' . $escaped . '</h1>', $content );
			}
			$divi = self::divi_headings( $content, 'h1' );
			if ( $divi ) {
				$h     = $divi[0];
				$attrs = preg_replace( '/\btitle="[^"]*"/', 'title="' . esc_attr( wp_strip_all_tags( $value ) ) . '"', $h['attrs'], 1 );
				return substr_replace( $content, '[et_pb_heading' . $attrs . ']', $h['offset'], $h['length'] );
			}
			// No H1 in the content means the theme is rendering the title as
			// the H1, so the title is what has to change. Inserting a second
			// H1 would create the exact problem the audit reports.
			return new WP_Error(
				'h1_is_title',
				__( 'This page has no H1 in its content — the theme uses the post title. Edit the title instead.', 'studiometa-seo-audit-fix' )
			);
		}

		if ( 'intro' === $field ) {
			$intro = self::find_intro( $content );
			// A page builder keeps its text inside its own module data, where a
			// raw paragraph would break it (a Divi 5 page), and lays the page out
			// itself, so a paragraph put before its sections lands outside the
			// design: rds-persian.ca's home page would have gained a bare
			// paragraph above its hero. The builder's own editor is the place.
			$builder = false !== strpos( $content, '<!-- wp:divi/' ) || false !== strpos( $content, '[et_pb_' );
			if ( $intro && ! self::inside_block_comment( $content, $intro['offset'] ) ) {
				return substr_replace( $content, $intro['open'] . $escaped . $intro['close'], $intro['offset'], $intro['length'] );
			}
			if ( $builder ) {
				return new WP_Error(
					'builder_page',
					__( 'This page is laid out by a page builder, so its opening paragraph cannot be changed from here without risking the layout. Change it in the page builder.', 'studiometa-seo-audit-fix' )
				);
			}
			// Prepending is safe on a plain page: an intro paragraph at the top
			// is where one belongs, and there was none to displace.
			return '<!-- wp:paragraph --><p>' . $escaped . '</p><!-- /wp:paragraph -->' . "\n\n" . $content;
		}

		return new WP_Error( 'unsupported_field', __( 'Unsupported field.', 'studiometa-seo-audit-fix' ) );
	}

	/** Whether an offset in post content falls inside an HTML/block comment. */
	public static function inside_block_comment( $html, $offset ) {
		$open  = strrpos( substr( $html, 0, $offset ), '<!--' );
		$close = strrpos( substr( $html, 0, $offset ), '-->' );
		return false !== $open && ( false === $close || $close < $open );
	}

	/**
	 * Find the paragraph that holds this text, and link a phrase inside it.
	 *
	 * This is the only write in the plugin that edits *inside* an element
	 * rather than replacing one, and it is deliberately the most conservative.
	 *
	 * ── Why this works on HTML and not on parsed blocks ──────────────────
	 *
	 * The first version walked parse_blocks() and accepted only
	 * core/paragraph and core/list-item. Run against a real site it refused
	 * every post: classic-editor and page-builder content comes back as a
	 * single freeform block with a null blockName, and a large share of
	 * WordPress content out there is exactly that. Serialized block content
	 * still contains ordinary <p> tags between its comment delimiters, so
	 * scanning the HTML for <p> and <li> handles the block editor and the
	 * classic editor with one code path — and touches only what is inside the
	 * element, never the <!-- wp:paragraph --> delimiters around it.
	 *
	 * Headings are excluded by construction: an <h2> is not a <p>. Wrapping a
	 * whole heading in a link is a different change from the one proposed.
	 *
	 * The phrase is then wrapped only where it can be done unambiguously:
	 *
	 *   - it must appear as contiguous text, not split across tags (linking
	 *     "metal roofs" would be wrong where the page reads
	 *     "metal <strong>roofs</strong>");
	 *   - it must not already be inside an anchor, or we would nest one.
	 *
	 * Anything else refuses. A refused link costs the customer one suggestion;
	 * a link inserted in the wrong place costs them the page.
	 *
	 * @return string|WP_Error New post_content.
	 */
	public static function insert_link( $post, $paragraph, $anchor, $href ) {
		if ( SMSEO_Builders::is_elementor( $post ) ) {
			return SMSEO_Builders::edit(
				$post,
				function ( $piece, $type ) use ( $paragraph, $anchor, $href ) {
					// Links go in body text, not in headings.
					if ( 'editor' !== $type ) {
						return new WP_Error( 'skip', '' );
					}
					return self::insert_link( $piece, $paragraph, $anchor, $href );
				}
			);
		}
		if ( self::is_elementor_page( $post->ID ) ) {
			return self::elementor_refusal();
		}

		$html    = (string) $post->post_content;
		$element = self::find_element( $html, $paragraph );

		if ( null === $element ) {
			return new WP_Error(
				'paragraph_not_found',
				__( 'That paragraph could not be located in this post, so nothing was changed.', 'studiometa-seo-audit-fix' )
			);
		}

		// Inside a block comment the paragraph is a JSON string (Divi 5 keeps
		// its modules' text there). A raw <a href="..."> breaks that JSON, and
		// Divi then drops the whole module: rds-persian.ca's contact page lost
		// a text module and its contact form this way. Such a link is the page
		// builder's to add.
		if ( self::inside_block_comment( $html, $element['offset'] ) ) {
			return new WP_Error(
				'inside_builder_module',
				__( 'This paragraph lives inside a page-builder module, so the link cannot be added from here without risking the module. Add it in the page builder.', 'studiometa-seo-audit-fix' )
			);
		}

		$linked = self::wrap_phrase( $element['inner'], $anchor, $href );
		if ( null === $linked ) {
			return new WP_Error(
				'anchor_not_linkable',
				__( 'That wording could not be linked without changing the surrounding markup, so nothing was changed.', 'studiometa-seo-audit-fix' )
			);
		}

		return substr_replace(
			$html,
			$element['open'] . $linked . $element['close'],
			$element['offset'],
			$element['length']
		);
	}

	/**
	 * The text of the element that holds this paragraph, normalised.
	 *
	 * Returns '' when nothing matches, and that empty string is load-bearing:
	 * it is what makes the before_hash check refuse an apply after someone has
	 * edited the paragraph. The backend hashes normaliseParagraph() of the same
	 * text, and the two functions must stay identical.
	 */
	public static function get_paragraph_text( $post, $paragraph ) {
		$element = self::find_element( self::body_html( $post ), $paragraph );
		if ( null === $element ) {
			return '';
		}
		$stored = self::normalise_text( wp_strip_all_tags( $element['inner'] ) );
		/*
		 * The paragraph was read from the rendered page, where WordPress has
		 * turned "-" into an en dash and straight quotes into curly ones. If
		 * the stored text equals it apart from that, report the caller's own
		 * string, so the backend's hash of what it saw still matches and an
		 * untouched paragraph is not refused as "changed". A real edit still
		 * differs and is still caught.
		 */
		if ( $stored !== self::normalise_text( $paragraph )
			&& self::typographic( $stored ) === self::typographic( $paragraph ) ) {
			return self::normalise_text( $paragraph );
		}
		return $stored;
	}

	/**
	 * Text with WordPress's display-time typography undone: curly quotes,
	 * en/em dashes, ellipsis and non-breaking spaces become their plain forms.
	 * Case is kept, because an editor changing capitalisation is a real edit.
	 */
	public static function typographic( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace(
			array( "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}", "\u{2026}", "\u{00A0}" ),
			array( "'", "'", '"', '"', '-', '-', '...', ' ' ),
			$text
		);
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Is this phrase, in this paragraph, now a link to this destination?
	 *
	 * Used to verify that an insert landed where it was meant to. The href
	 * comparison is on the decoded URL, because the backend escapes for an
	 * attribute and esc_url() may escape differently — comparing raw strings
	 * would fail on any URL containing an ampersand.
	 */
	public static function paragraph_link_exists( $post, $paragraph, $anchor, $href ) {
		$element = self::find_element( self::body_html( $post ), $paragraph );
		if ( null === $element ) {
			return false;
		}

		if ( ! preg_match_all( '/<a\b([^>]*)>(.*?)<\/a>/is', $element['inner'], $matches, PREG_SET_ORDER ) ) {
			return false;
		}

		$want_href   = self::normalise_url( $href );
		$want_anchor = self::normalise_text( $anchor );

		foreach ( $matches as $m ) {
			if ( ! preg_match( '/href\s*=\s*["\']([^"\']*)["\']/i', $m[1], $h ) ) {
				continue;
			}
			$have_href   = self::normalise_url( html_entity_decode( $h[1], ENT_QUOTES, 'UTF-8' ) );
			$have_anchor = self::normalise_text( wp_strip_all_tags( $m[2] ) );
			if ( $have_href === $want_href && 0 === strcasecmp( $have_anchor, $want_anchor ) ) {
				return true;
			}
		}
		return false;
	}

	/** Trailing-slash and case differences are not different destinations. */
	private static function normalise_url( $url ) {
		$url = html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' );
		$url = preg_replace( '#/+$#', '', trim( $url ) );
		return strtolower( (string) $url );
	}

	/**
	 * The first <p> or <li> whose text is this paragraph.
	 *
	 * Offsets are byte offsets from PREG_OFFSET_CAPTURE and are used with
	 * substr_replace, which is also byte-based — so this stays correct for the
	 * multibyte content this product exists to handle.
	 *
	 * @return array{open:string,inner:string,close:string,offset:int,length:int}|null
	 */
	private static function find_element( $html, $paragraph ) {
		$target = self::normalise_text( $paragraph );
		if ( '' === $target || '' === $html ) {
			return null;
		}
		$loose_target = self::typographic( $paragraph );

		$matches = array();
		// No <p> at all is the normal case for classic content, not a failure:
		// fall through to the span match rather than returning empty-handed.
		preg_match_all(
			'/<(p|li)\b([^>]*)>(.*?)<\/\1>/is',
			$html,
			$matches,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ( $matches as $m ) {
			$inner = $m[3][0];
			if ( self::typographic( $inner ) !== $loose_target ) {
				continue;
			}
			return array(
				'open'   => '<' . $m[1][0] . $m[2][0] . '>',
				'inner'  => $inner,
				'close'  => '</' . $m[1][0] . '>',
				'offset' => $m[0][1],
				'length' => strlen( $m[0][0] ),
			);
		}

		return self::find_span( $html, $target );
	}

	/**
	 * Locate the paragraph as a run of text, where there is no element holding it.
	 *
	 * Classic-editor content frequently has no <p> tags at all: paragraphs are
	 * separated by newlines in post_content and wpautop() adds the markup at
	 * render time. The crawler sees the rendered page, so it reports
	 * paragraphs that simply do not exist as elements in storage — on the test
	 * site, a 3,700-character post had four <p> tags and none of them was the
	 * paragraph being linked.
	 *
	 * So the run of words is matched directly. Words may be separated by
	 * whitespace or by inline markup, which is what lets this match a
	 * paragraph the crawler flattened from
	 * "we install <strong>metal</strong> roofs".
	 *
	 * Returning it with empty open/close means the caller substitutes exactly
	 * the matched bytes and touches nothing around them.
	 *
	 * @return array{open:string,inner:string,close:string,offset:int,length:int}|null
	 */
	private static function find_span( $html, $target ) {
		$words = preg_split( '/\s+/u', $target, -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $words ) ) {
			return null;
		}

		$escaped = array_map(
			static function ( $w ) {
				// A quote or dash in the target matches any of its display forms.
				$w = preg_quote( self::typographic( $w ), '/' );
				$w = preg_replace( '/\\?\'/', "['\u{2018}\u{2019}]", $w );
				$w = preg_replace( '/"/', "[\"\u{201C}\u{201D}]", $w );
				// preg_quote() has escaped the hyphen as "\-".
				$w = preg_replace( '/\\\\-/', "[-\u{2013}\u{2014}]", $w );
				return $w;
			},
			$words
		);

		/*
		 * Blank out headings, scripts and styles before matching.
		 *
		 * The element path excludes headings by construction — an <h2> is not
		 * a <p> — but the span match would happily find the same words inside
		 * one and wrap the whole heading in a link, which is a different
		 * change from the one the customer approved. A test caught exactly
		 * that.
		 *
		 * Each masked region is replaced with the same NUMBER OF BYTES of
		 * spaces, so offsets into the mask are still valid offsets into the
		 * original and the text handed back is the real one.
		 */
		$mask = preg_replace_callback(
			'/<(h[1-6]|script|style)\b[^>]*>.*?<\/\1>/is',
			static function ( $m ) {
				return str_repeat( ' ', strlen( $m[0] ) );
			},
			$html
		);
		if ( null === $mask ) {
			return null;
		}

		// Words separated by whitespace, inline tags, or both.
		$pattern = '/' . implode( '(?:\s|<[^>]*>)+', $escaped ) . '/isu';

		if ( ! preg_match( $pattern, $mask, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		$offset = $m[0][1];
		$length = strlen( $m[0][0] );

		return array(
			'open'   => '',
			'inner'  => substr( $html, $offset, $length ),
			'close'  => '',
			'offset' => $offset,
			'length' => $length,
		);
	}

	/**
	 * Wrap the first clean occurrence of $phrase in $html with a link.
	 *
	 * Returns null when there is no occurrence that is safe to wrap, which the
	 * caller treats as a refusal rather than a fallback.
	 */
	private static function wrap_phrase( $html, $phrase, $href ) {
		$phrase = trim( (string) $phrase );
		if ( '' === $phrase ) {
			return null;
		}

		// Split on tags so text runs and markup can be told apart. The phrase
		// is only wrapped inside a single text run, which is what guarantees
		// it is not split across markup.
		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return null;
		}

		$in_anchor = 0;
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '/^<a\b/i', $part ) ) {
					$in_anchor++;
				} elseif ( preg_match( '/^<\/a>/i', $part ) ) {
					$in_anchor = max( 0, $in_anchor - 1 );
				}
				continue;
			}
			if ( $in_anchor > 0 ) {
				continue;
			}

			$decoded = html_entity_decode( $part, ENT_QUOTES, 'UTF-8' );
			$pos     = mb_stripos( $decoded, $phrase );
			if ( false === $pos ) {
				continue;
			}

			$as_written  = mb_substr( $decoded, $pos, mb_strlen( $phrase ) );
			// Only & < > are escaped. esc_html() also turns ' and " into entities,
			// which rewrote the words around the link ("It's" became "It&#039;s")
			// and left the paragraph unfindable by the check that follows
			// (studiometa.io, 2026-10-02).
			$esc         = static function ( $text ) {
				return htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' );
			};
			$parts[ $i ] = $esc( mb_substr( $decoded, 0, $pos ) )
				. '<a href="' . esc_url( $href ) . '">' . $esc( $as_written ) . '</a>'
				. $esc( mb_substr( $decoded, $pos + mb_strlen( $phrase ) ) );

			return implode( '', $parts );
		}

		return null;
	}

	/** Whitespace-insensitive comparison form. Never used for display. */
	public static function normalise_text( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * The hash the gate caches on.
	 *
	 * Must stay aligned with the backend's normaliseForHash: whitespace
	 * collapsed, nothing else. If the two drift, either the cache never hits
	 * (every keystroke costs an AI call) or it hits when it should not.
	 */
	public static function content_hash( $title, $meta, $content ) {
		$normalised = preg_replace( '/[ \t\r\f\v]+/u', ' ', $title . "\n" . $meta . "\n" . $content );
		$normalised = preg_replace( "/\n{3,}/", "\n\n", (string) $normalised );
		return hash( 'sha256', trim( (string) $normalised ) );
	}

	/** Post types worth auditing. Attachments and revisions never are. */
	public static function auditable_post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		/**
		 * Filter the post types SEO Audit & Fix audits.
		 *
		 * @param string[] $types
		 */
		return apply_filters( 'smseo_auditable_post_types', array_values( $types ) );
	}
}
