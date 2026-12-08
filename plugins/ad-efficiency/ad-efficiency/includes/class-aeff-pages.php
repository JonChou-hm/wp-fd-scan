<?php
/**
 * Pages: pages Ad-Efficiency makes from the plugin's blocks, after the site
 * owner turned it on, with a history for undo.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pages made of the plugin's blocks (AEFF_Blocks), and only those.
 *
 * A page is created as a draft and marked as Ad-Efficiency's (meta
 * _aeff_page). Only such a page can have its blocks replaced, be published
 * or be put back to draft; a page made any other way (by hand, Elementor,
 * Divi) is never touched. Publishing is a change of its own.
 *
 * Every change is checked against the page as it was when the change was
 * proposed (its revision): a page changed meanwhile is not written (409).
 * What a change replaced is kept in a private option per page (the last
 * HISTORY_MAX changes), so it can be undone, and only while the page still
 * holds what the change wrote. Undoing a creation moves the page to the
 * trash; it never deletes it.
 */
class AEFF_Pages {

	/**
	 * Meta marking a page as made by Ad-Efficiency.
	 */
	const META = '_aeff_page';

	/**
	 * Meta with the id of the change that created the page.
	 */
	const META_CHANGE = '_aeff_change_id';

	/**
	 * Blocks per page.
	 */
	const MAX_BLOCKS = 30;

	/**
	 * Longest page title, in characters.
	 */
	const MAX_TITLE = 200;

	/**
	 * Largest page content, in bytes.
	 */
	const MAX_CONTENT = 100000;

	/**
	 * Pages listed at most.
	 */
	const MAX_LIST = 200;

	/**
	 * History option (one per page, never autoloaded).
	 */
	const HISTORY_OPTION = 'aeff_pages_history_';

	/**
	 * Largest history of one page, serialised, in bytes.
	 */
	const HISTORY_BYTES = 524288;

	/**
	 * Changes kept per page.
	 */
	const HISTORY_MAX = 20;

	/**
	 * Lock option prefix; the lock 0 is for creating pages.
	 */
	const LOCK_OPTION = 'aeff_pages_lock_';

	/**
	 * Seconds a lock is held at most.
	 */
	const LOCK_SECONDS = 30;

	/**
	 * Whether the site owner turned pages on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) AEFF_Settings::get( 'pages' );
	}

	/**
	 * A page of Ad-Efficiency's this request may change, or null.
	 *
	 * @param mixed $id          Page id.
	 * @param bool  $allow_trash Whether a page in the trash counts (for undo).
	 * @return WP_Post|null
	 */
	public static function page( $id, $allow_trash = false ) {
		$id   = absint( $id );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || '1' !== (string) get_post_meta( $id, self::META, true ) ) {
			return null;
		}
		if ( in_array( $post->post_status, array( 'auto-draft', 'inherit' ), true ) || ( 'trash' === $post->post_status && ! $allow_trash ) ) {
			return null;
		}
		return self::created_here( $id ) && current_user_can( 'edit_post', $id ) ? $post : null;
	}

	/**
	 * Whether the page's own history holds the creation its meta names, so a
	 * copy made by a duplicate post plugin (which copies the meta, not the
	 * history) is not taken for Ad-Efficiency's.
	 *
	 * @param int $id Page id.
	 * @return bool
	 */
	private static function created_here( $id ) {
		$created = (string) get_post_meta( $id, self::META_CHANGE, true );
		if ( '' === $created ) {
			return false;
		}
		foreach ( self::history( $id ) as $entry ) {
			if ( isset( $entry['kind'], $entry['change_id'] ) && 'create' === $entry['kind'] && $created === $entry['change_id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The page now, as a revision is computed on: title, content, status and
	 * slug.
	 *
	 * @param WP_Post $post Page.
	 * @return array
	 */
	public static function snapshot( $post ) {
		return array(
			'title'   => (string) $post->post_title,
			'content' => (string) $post->post_content,
			'status'  => (string) $post->post_status,
			'slug'    => (string) $post->post_name,
		);
	}

	/**
	 * The revision of a snapshot: changes whenever any of it changes.
	 *
	 * @param array $snapshot Snapshot.
	 * @return string
	 */
	public static function revision( array $snapshot ) {
		return substr( hash( 'sha256', (string) wp_json_encode( $snapshot ) ), 0, 32 );
	}

	/**
	 * The page as it is now, read fresh.
	 *
	 * @param int $id Page id.
	 * @return WP_Post|null
	 */
	private static function fresh( $id ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * The blocks of a page's content, in the shape a change uses. Anything
	 * that is not one of the plugin's blocks is listed as foreign (with its
	 * block name when it has one), without its content.
	 *
	 * @param string $content Content.
	 * @return array
	 */
	public static function blocks( $content ) {
		$out = array();
		foreach ( parse_blocks( $content ) as $block ) {
			$name = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
			if ( '' === $name && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$type = 0 === strpos( $name, AEFF_Blocks::NS . '/' ) ? substr( $name, strlen( AEFF_Blocks::NS ) + 1 ) : '';
			if ( in_array( $type, AEFF_Blocks::TYPES, true ) && empty( $block['innerBlocks'] ) && '' === trim( (string) $block['innerHTML'] ) ) {
				$attrs = is_array( $block['attrs'] ) ? $block['attrs'] : array();
				$out[] = array(
					'type'  => $type,
					'attrs' => array_diff_key( $attrs, array_flip( AEFF_Blocks::EDITOR_KEYS ) ),
				);
			} else {
				$out[] = array(
					'type'    => '' === $name ? 'html' : $name,
					'foreign' => true,
				);
			}
		}
		return $out;
	}

	/**
	 * Whether a content holds only the plugin's blocks: a change replaces
	 * every block, so it is refused on a page where someone added others.
	 *
	 * @param string $content Content.
	 * @return bool
	 */
	private static function only_ours( $content ) {
		foreach ( self::blocks( $content ) as $block ) {
			if ( ! empty( $block['foreign'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The reply about a page.
	 *
	 * @param WP_Post $post  Page.
	 * @param bool    $full  Whether its blocks are included.
	 * @return array
	 */
	public static function describe( $post, $full = true ) {
		$snap = self::snapshot( $post );
		$out  = array(
			'page_id'   => (int) $post->ID,
			'title'     => $snap['title'],
			'status'    => $snap['status'],
			'slug'      => $snap['slug'],
			'link'      => (string) get_permalink( $post ),
			'edit_link' => (string) get_edit_post_link( $post->ID, 'raw' ),
			'modified'  => self::modified( $post ),
			'revision'  => self::revision( $snap ),
		);
		if ( $full ) {
			$blocks          = self::blocks( $snap['content'] );
			$out['blocks']   = $blocks;
			$out['editable'] = self::only_ours( $snap['content'] );
		}
		return $out;
	}

	/**
	 * When a page last changed (ISO 8601, UTC). A new draft has no GMT time
	 * of its own yet: its local time is converted.
	 *
	 * @param WP_Post $post Page.
	 * @return string
	 */
	private static function modified( $post ) {
		$gmt = (string) $post->post_modified_gmt;
		if ( '' === $gmt || 0 === strpos( $gmt, '0000-00-00' ) ) {
			$gmt = get_gmt_from_date( (string) $post->post_modified );
		}
		return (string) mysql2date( 'Y-m-d\TH:i:s\Z', $gmt, false );
	}

	/**
	 * The pages Ad-Efficiency made (not those in the trash), last changed
	 * first.
	 *
	 * @return array array( pages, has_more ).
	 */
	public static function list_pages() {
		$query = new WP_Query(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'meta_key'               => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the plugin's own pages, a short list.
				'meta_value'             => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'posts_per_page'         => self::MAX_LIST + 1,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
			)
		);
		$pages = array();
		foreach ( array_slice( $query->posts, 0, self::MAX_LIST ) as $post ) {
			if ( $post instanceof WP_Post && self::created_here( $post->ID ) && current_user_can( 'edit_post', $post->ID ) ) {
				$pages[] = self::describe( $post, false );
			}
		}
		return array( $pages, count( $query->posts ) > self::MAX_LIST );
	}

	/**
	 * Blocks checked and turned into page content, or null when anything in
	 * them is not allowed; or the code of a more precise refusal.
	 *
	 * @param mixed $blocks Blocks: a list of {type, attrs}.
	 * @return string|null Content, null, or "no_reviews".
	 */
	public static function content_from( $blocks ) {
		if ( ! is_array( $blocks ) || count( $blocks ) < 1 || count( $blocks ) > self::MAX_BLOCKS || array_keys( $blocks ) !== range( 0, count( $blocks ) - 1 ) ) {
			return null;
		}
		$parts = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) || array_diff( array_keys( $block ), array( 'type', 'attrs' ) ) || ! isset( $block['type'] ) ) {
				return null;
			}
			$attrs = array_key_exists( 'attrs', $block ) ? $block['attrs'] : array();
			$clean = AEFF_Blocks::clean( $block['type'], $attrs );
			if ( null === $clean ) {
				return null;
			}
			if ( 'reviews' === $block['type'] && ! AEFF_Blocks::has_reviews( $clean ) ) {
				return 'no_reviews';
			}
			$parts[] = serialize_block(
				array(
					'blockName'    => AEFF_Blocks::NS . '/' . $block['type'],
					'attrs'        => $clean,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				)
			);
		}
		$content = implode( "\n\n", $parts );
		return strlen( $content ) <= self::MAX_CONTENT ? $content : null;
	}

	/**
	 * A page title as kept, or null.
	 *
	 * @param mixed $title Title.
	 * @return string|null
	 */
	public static function title_from( $title ) {
		$title = AEFF_Blocks::plain( $title, self::MAX_TITLE );
		return null === $title || '' === $title ? null : $title;
	}

	/**
	 * A slug as kept, or null: lower case letters, digits and hyphens.
	 *
	 * @param mixed $slug Slug.
	 * @return string|null
	 */
	public static function slug_from( $slug ) {
		return is_string( $slug ) && preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) && strlen( $slug ) <= 100 ? $slug : null;
	}

	/**
	 * Write a page's fields (no check here: callers check first). The values
	 * are already clean, so WordPress's own filter on save, which would
	 * rewrite the block comments for a user without unfiltered_html, is off
	 * while it is written.
	 *
	 * @param array $post Fields for wp_insert_post() or wp_update_post().
	 * @return int|WP_Error Page id.
	 */
	private static function save( array $post ) {
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses ) {
			kses_remove_filters();
		}
		try {
			$id = isset( $post['ID'] ) ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		} finally {
			if ( $kses ) {
				kses_init_filters();
			}
		}
		if ( ! is_wp_error( $id ) ) {
			clean_post_cache( (int) $id );
		}
		return $id;
	}

	/**
	 * The token of each lock this request holds.
	 *
	 * @var string[]
	 */
	private static $locks = array();

	/**
	 * Take a lock (0 for creating, else a page id); false when another
	 * request holds it. One atomic row in the options table, as for product
	 * content.
	 *
	 * @param int $id Lock id.
	 * @return bool
	 */
	private static function lock( $id ) {
		global $wpdb;
		$name  = self::LOCK_OPTION . (int) $id;
		$token = time() . ':' . wp_generate_password( 20, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic lock row.
		$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $token ) );
		if ( 1 !== $taken ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$old   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			$since = (int) strtok( $old, ':' );
			if ( '' === $old || ( $since && time() - $since <= self::LOCK_SECONDS ) ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, $name, $old ) );
			if ( 1 !== $taken ) {
				return false;
			}
		}
		self::$locks[ (int) $id ] = $token;
		return true;
	}

	/**
	 * Release a lock, if it is still this request's.
	 *
	 * @param int $id Lock id.
	 */
	private static function unlock( $id ) {
		global $wpdb;
		if ( ! isset( self::$locks[ (int) $id ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As in lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION . (int) $id, self::$locks[ (int) $id ] ) );
		unset( self::$locks[ (int) $id ] );
	}

	/**
	 * A page's history (newest last).
	 *
	 * @param int $id Page id.
	 * @return array
	 */
	public static function history( $id ) {
		$history = get_option( self::HISTORY_OPTION . (int) $id, array() );
		return is_array( $history ) ? array_values( $history ) : array();
	}

	/**
	 * Keep a page's history: its creation and the last changes, at most
	 * HISTORY_MAX in all, the oldest after the creation dropped while it is
	 * larger than HISTORY_BYTES.
	 *
	 * @param int   $id      Page id.
	 * @param array $history History, newest last.
	 */
	private static function keep_history( $id, array $history ) {
		// The creation stays whatever else goes: it is what makes the page
		// Ad-Efficiency's (created_here()).
		$first   = null;
		$history = array_values( $history );
		if ( $history && isset( $history[0]['kind'] ) && 'create' === $history[0]['kind'] ) {
			$first = array_shift( $history );
		}
		$keep    = null === $first ? self::HISTORY_MAX : self::HISTORY_MAX - 1;
		$history = array_slice( $history, -$keep );
		$all     = null === $first ? $history : array_merge( array( $first ), $history );
		$left    = count( $history );
		$size    = strlen( maybe_serialize( $all ) );
		while ( $left > 1 && $size > self::HISTORY_BYTES ) {
			array_shift( $history );
			$all  = null === $first ? $history : array_merge( array( $first ), $history );
			$left = count( $history );
			$size = strlen( maybe_serialize( $all ) );
		}
		$history = $all;
		update_option( self::HISTORY_OPTION . (int) $id, $history, false );
	}

	/**
	 * Add a change to a page's history.
	 *
	 * @param int    $id        Page id.
	 * @param string $change_id Change id.
	 * @param string $kind      create, content or status.
	 * @param mixed  $before    What the page held before (null for create).
	 * @param array  $after     What the change wrote.
	 */
	private static function remember( $id, $change_id, $kind, $before, array $after ) {
		$history   = self::history( $id );
		$history[] = array(
			'change_id' => $change_id,
			'kind'      => $kind,
			'at'        => gmdate( 'c' ),
			'user'      => get_current_user_id(),
			'before'    => $before,
			'after'     => $after,
			'undone'    => false,
		);
		self::keep_history( $id, $history );
	}

	/**
	 * Whether a page's history holds this change id.
	 *
	 * @param int    $id        Page id.
	 * @param string $change_id Change id.
	 * @return bool
	 */
	private static function known( $id, $change_id ) {
		foreach ( self::history( $id ) as $entry ) {
			if ( isset( $entry['change_id'] ) && $entry['change_id'] === $change_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A deleted page takes its history with it.
	 *
	 * @param int $id Post id.
	 */
	public static function forget( $id ) {
		delete_option( self::HISTORY_OPTION . (int) $id );
	}

	/**
	 * The page a change id created, in any status, or 0.
	 *
	 * @param string $change_id Change id.
	 * @return int
	 */
	private static function created_by( $change_id ) {
		$ids = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'any',
				'meta_key'    => self::META_CHANGE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per creation.
				'meta_value'  => $change_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		if ( $ids ) {
			return (int) $ids[0];
		}
		// "any" leaves out the trash: a creation already undone counts too.
		$ids = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'trash',
				'meta_key'    => self::META_CHANGE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- As above.
				'meta_value'  => $change_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Create a page as a draft from blocks.
	 *
	 * @param array $body {change_id, title, slug?, blocks}, its shape checked.
	 * @return array array( status, code or reply ).
	 */
	public static function create( array $body ) {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return array( 403, 'forbidden' );
		}
		$title = self::title_from( $body['title'] );
		$slug  = isset( $body['slug'] ) ? self::slug_from( $body['slug'] ) : '';
		if ( null === $title || null === $slug ) {
			return array( 400, 'invalid_request' );
		}
		if ( ! self::lock( 0 ) ) {
			return array( 409, 'busy' );
		}
		try {
			if ( self::created_by( $body['change_id'] ) ) {
				return array( 409, 'already_applied' );
			}
			$content = self::content_from( $body['blocks'] );
			if ( null === $content || 'no_reviews' === $content ) {
				return array( 400, null === $content ? 'invalid_request' : 'no_reviews' );
			}
			$post = array(
				'post_type'      => 'page',
				'post_status'    => 'draft',
				'post_title'     => $title,
				'post_content'   => $content,
				'post_author'    => get_current_user_id(),
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'meta_input'     => array(
					self::META        => '1',
					self::META_CHANGE => $body['change_id'],
				),
			);
			if ( '' !== $slug ) {
				$post['post_name'] = $slug;
			}
			$id = self::save( $post );
			if ( is_wp_error( $id ) || ! $id ) {
				return array( 500, 'internal_error' );
			}
			$page = self::fresh( (int) $id );
			if ( ! $page ) {
				return array( 500, 'internal_error' );
			}
			$snap = self::snapshot( $page );
			self::remember(
				(int) $id,
				$body['change_id'],
				'create',
				null,
				array(
					'title'   => $snap['title'],
					'content' => $snap['content'],
					'status'  => $snap['status'],
				)
			);
			return array( 200, array_merge( self::describe( $page ), array( 'change_id' => $body['change_id'] ) ) );
		} finally {
			self::unlock( 0 );
		}
	}

	/**
	 * Replace a page's blocks (and, when given, its title).
	 *
	 * @param WP_Post $page Page.
	 * @param array   $body {change_id, revision, blocks, title?}, its shape checked.
	 * @return array array( status, code or reply ).
	 */
	public static function update( $page, array $body ) {
		$id = (int) $page->ID;
		if ( ! self::lock( $id ) ) {
			return array( 409, 'busy' );
		}
		try {
			$page = self::fresh( $id );
			if ( ! $page ) {
				return array( 404, 'not_found' );
			}
			if ( self::known( $id, $body['change_id'] ) ) {
				return array( 409, 'already_applied' );
			}
			$snap = self::snapshot( $page );
			if ( ! hash_equals( self::revision( $snap ), (string) $body['revision'] ) ) {
				return array( 409, 'changed' );
			}
			if ( ! self::only_ours( $snap['content'] ) ) {
				return array( 409, 'not_our_blocks' );
			}
			$title = array_key_exists( 'title', $body ) ? self::title_from( $body['title'] ) : $snap['title'];
			if ( null === $title ) {
				return array( 400, 'invalid_request' );
			}
			$content = self::content_from( $body['blocks'] );
			if ( null === $content || 'no_reviews' === $content ) {
				return array( 400, null === $content ? 'invalid_request' : 'no_reviews' );
			}
			$before = array(
				'title'   => $snap['title'],
				'content' => $snap['content'],
			);
			$done   = self::save(
				array(
					'ID'           => $id,
					'post_title'   => $title,
					'post_content' => $content,
				)
			);
			if ( is_wp_error( $done ) || ! $done ) {
				return array( 500, 'internal_error' );
			}
			$page  = self::fresh( $id );
			$after = array(
				'title'   => (string) $page->post_title,
				'content' => (string) $page->post_content,
			);
			self::remember( $id, $body['change_id'], 'content', $before, $after );
			return array( 200, array_merge( self::describe( $page ), array( 'change_id' => $body['change_id'] ) ) );
		} finally {
			self::unlock( $id );
		}
	}

	/**
	 * Publish a page, or put it back to draft.
	 *
	 * @param WP_Post $page Page.
	 * @param array   $body {change_id, revision, status}, its shape checked.
	 * @return array array( status, code or reply ).
	 */
	public static function set_status( $page, array $body ) {
		$id     = (int) $page->ID;
		$status = $body['status'];
		if ( 'publish' === $status && ! current_user_can( 'publish_post', $id ) ) {
			return array( 403, 'forbidden' );
		}
		if ( ! self::lock( $id ) ) {
			return array( 409, 'busy' );
		}
		try {
			$page = self::fresh( $id );
			if ( ! $page ) {
				return array( 404, 'not_found' );
			}
			if ( self::known( $id, $body['change_id'] ) ) {
				return array( 409, 'already_applied' );
			}
			$snap = self::snapshot( $page );
			if ( ! hash_equals( self::revision( $snap ), (string) $body['revision'] ) ) {
				return array( 409, 'changed' );
			}
			if ( ! self::only_ours( $snap['content'] ) ) {
				return array( 409, 'not_our_blocks' );
			}
			// Publish a draft or a page waiting for review; put a published
			// or waiting page back to draft. A private or scheduled page stays
			// as its owner set it.
			$from = 'publish' === $status ? array( 'draft', 'pending' ) : array( 'publish', 'pending' );
			if ( ! in_array( $snap['status'], $from, true ) ) {
				return array( 409, 'unchanged' );
			}
			$done = self::save(
				array(
					'ID'          => $id,
					'post_status' => $status,
				)
			);
			$page = self::fresh( $id );
			if ( is_wp_error( $done ) || ! $done || ! $page || $status !== $page->post_status ) {
				return array( 500, 'internal_error' );
			}
			self::remember( $id, $body['change_id'], 'status', array( 'status' => $snap['status'] ), array( 'status' => $status ) );
			return array( 200, array_merge( self::describe( $page ), array( 'change_id' => $body['change_id'] ) ) );
		} finally {
			self::unlock( $id );
		}
	}

	/**
	 * Undo a change, only while the page holds what it wrote. Undoing a
	 * creation moves the page to the trash (never deletes it), and only
	 * while it is still a draft.
	 *
	 * @param WP_Post $page      Page (may be in the trash).
	 * @param string  $change_id Change id.
	 * @return array array( status, code or reply ).
	 */
	public static function undo( $page, $change_id ) {
		$id = (int) $page->ID;
		if ( ! self::lock( $id ) ) {
			return array( 409, 'busy' );
		}
		try {
			$page    = self::fresh( $id );
			$history = self::history( $id );
			$found   = null;
			foreach ( $history as $i => $entry ) {
				if ( isset( $entry['change_id'] ) && $entry['change_id'] === $change_id ) {
					$found = $i;
				}
			}
			if ( ! $page || null === $found ) {
				return array( 404, 'not_found' );
			}
			$entry = $history[ $found ];
			if ( ! empty( $entry['undone'] ) ) {
				return array( 409, 'already_undone' );
			}
			$snap = self::snapshot( $page );
			if ( 'trash' === $snap['status'] ) {
				return array( 409, 'changed_since' );
			}
			$now = array_intersect_key( $snap, $entry['after'] );
			ksort( $now );
			$after = $entry['after'];
			ksort( $after );
			if ( $now !== $after ) {
				return array( 409, 'changed_since' );
			}
			switch ( $entry['kind'] ) {
				case 'create':
					if ( ! current_user_can( 'delete_post', $id ) ) {
						return array( 403, 'forbidden' );
					}
					if ( ! EMPTY_TRASH_DAYS ) {
						// With the trash turned off WordPress would delete it.
						return array( 409, 'trash_off' );
					}
					$done = wp_trash_post( $id );
					break;
				case 'content':
					$done = self::save(
						array(
							'ID'           => $id,
							'post_title'   => $entry['before']['title'],
							'post_content' => $entry['before']['content'],
						)
					);
					break;
				case 'status':
					$back = (string) $entry['before']['status'];
					if ( ! in_array( $back, array( 'draft', 'pending', 'publish' ), true ) ) {
						return array( 409, 'changed_since' );
					}
					if ( ! self::only_ours( $snap['content'] ) ) {
						return array( 409, 'not_our_blocks' );
					}
					if ( 'publish' === $back && ! current_user_can( 'publish_post', $id ) ) {
						return array( 403, 'forbidden' );
					}
					$done = self::save(
						array(
							'ID'          => $id,
							'post_status' => $back,
						)
					);
					if ( ! is_wp_error( $done ) && $done ) {
						$check = self::fresh( $id );
						$done  = $check && $back === $check->post_status ? $done : 0;
					}
					break;
				default:
					return array( 500, 'internal_error' );
			}
			if ( is_wp_error( $done ) || ! $done ) {
				return array( 500, 'internal_error' );
			}
			$history[ $found ]['undone']    = true;
			$history[ $found ]['undone_at'] = gmdate( 'c' );
			self::keep_history( $id, $history );
			$page = self::fresh( $id );
			return array(
				200,
				array_merge(
					self::describe( $page ),
					array(
						'change_id' => $change_id,
						'undone'    => true,
					)
				),
			);
		} finally {
			self::unlock( $id );
		}
	}
}
