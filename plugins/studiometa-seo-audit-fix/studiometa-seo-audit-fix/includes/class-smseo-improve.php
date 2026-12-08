<?php
/**
 * The improvement run, on the WordPress side.
 *
 * The service prepares the work — topics, the comparison with an outline, new pages,
 * new sections, fixes — and can write none of it: it holds no credentials for
 * this site. Everything that changes the site happens here, after the
 * customer submits, under their own capabilities:
 *
 *   new_page     wp_insert_post(), published or kept as a draft. A page that
 *                still has an [ADD: ...] placeholder is never published.
 *   new_section  appended to the end of an existing post, after a revision
 *                of the post as it was is saved.
 *
 * Both are recorded in the same local ledger as every other change, so the
 * Dashboard's Undo and this screen's Undo restore them the same way.
 * Fixes (titles, descriptions, headings) and link suggestions are submitted
 * through the routes the Fixes tab already uses.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Improve {

	/** New pages are posts, like the AI Visibility tab's "Write a page". */
	const POST_TYPE = 'post';

	/** Post meta naming the run item a post was created from. */
	const ITEM_META = '_smseo_improve_item';

	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		$manage = array( 'SMSEO_Rest', 'can_manage' );
		$ns     = SMSEO_Rest::NAMESPACE;
		$id     = '(?P<id>[a-f0-9-]+)';

		register_rest_route( $ns, '/improve', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'current' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/start', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'start' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/' . $id . '/(?P<action>mode|continue|retry|cancel|submit|finish)', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'steer' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/' . $id . '/topics', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'topics' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/' . $id . '/items', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'items' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/item/' . $id, array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'update_item' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/item/' . $id . '/submit', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'submit_item' ),
			'permission_callback' => $manage,
		) );
		register_rest_route( $ns, '/improve/item/' . $id . '/undo', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'undo_item' ),
			'permission_callback' => $manage,
		) );
	}

	private static function api() {
		return SMSEO_Plugin::get_instance()->api;
	}

	private static function respond( array $result ) {
		if ( $result['ok'] ) {
			return rest_ensure_response( $result['data'] );
		}
		$status = $result['status'] >= 400 ? $result['status'] : 502;
		return new WP_Error( $result['code'], $result['message'], array( 'status' => $status ) );
	}

	/**
	 * The run as it stands. A scan that ran a fresh audit has its pages mapped
	 * to posts here, as the Audit tab does after its own audits: without it the
	 * fixes step finds no post to write a fix for on a newly found page.
	 */
	public static function current() {
		$result = self::api()->get( '/plugin/improve/current' );
		if ( ! empty( $result['ok'] ) && ! empty( $result['data']['run'] ) ) {
			$scan = $result['data']['run']['steps']['scan'] ?? array();
			$job  = (string) ( $scan['summary']['audit_job_id'] ?? '' );
			if ( '' !== $job && 'done' === ( $scan['status'] ?? '' ) ) {
				SMSEO_Rest::map_after_audit( $job, array( 'type' => 'audit_site', 'status' => 'succeeded' ) );
			}
		}
		return self::respond( $result );
	}

	public static function start( WP_REST_Request $request ) {
		$api = self::api();
		// The same as Run audit: a language added since the last audit is
		// crawled, and compared, as a language of this site.
		$api->put( '/plugin/i18n/locales', array( 'locales' => SMSEO_I18n::site_locales() ) );
		return self::respond(
			$api->post(
				'/plugin/improve/start',
				array(
					'mode'        => 'auto' === $request->get_param( 'mode' ) ? 'auto' : 'manual',
					'max_topics'  => (int) $request->get_param( 'max_topics' ),
					'fresh_audit' => (bool) $request->get_param( 'fresh_audit' ),
				),
				array( 'timeout' => 20 )
			)
		);
	}

	public static function steer( WP_REST_Request $request ) {
		$action = (string) $request->get_param( 'action' );
		$body   = array();
		switch ( $action ) {
			case 'mode':
				$body = array( 'mode' => 'auto' === $request->get_param( 'mode' ) ? 'auto' : 'manual' );
				break;
			case 'continue':
				$topics = $request->get_param( 'topics' );
				$gaps   = $request->get_param( 'gaps' );
				if ( is_array( $topics ) ) {
					$body['topics'] = array(
						'selected' => array_map( 'sanitize_text_field', (array) ( $topics['selected'] ?? array() ) ),
						'add'      => array_map( 'sanitize_text_field', (array) ( $topics['add'] ?? array() ) ),
					);
				}
				if ( is_array( $gaps ) ) {
					$body['gaps'] = array( 'selected' => array_map( 'sanitize_text_field', (array) ( $gaps['selected'] ?? array() ) ) );
				}
				break;
			case 'submit':
				$body = array( 'submit_mode' => 'review' === $request->get_param( 'submit_mode' ) ? 'review' : 'all' );
				break;
			case 'finish':
				$counts = (array) $request->get_param( 'counts' );
				$body   = array( 'counts' => array_map( 'intval', $counts ) );
				break;
		}
		return self::respond(
			self::api()->post( '/plugin/improve/runs/' . rawurlencode( (string) $request->get_param( 'id' ) ) . '/' . $action, $body, array( 'timeout' => 20 ) )
		);
	}

	public static function topics( WP_REST_Request $request ) {
		return self::respond( self::api()->get( '/plugin/improve/runs/' . rawurlencode( (string) $request->get_param( 'id' ) ) . '/topics' ) );
	}

	/**
	 * Everything the review step lists: the new content, the fixes waiting in
	 * the Fixes tab (in the state that tab shows them), and link suggestions.
	 */
	public static function items( WP_REST_Request $request ) {
		$api    = self::api();
		$result = $api->get( '/plugin/improve/runs/' . rawurlencode( (string) $request->get_param( 'id' ) ) . '/items' );
		if ( ! $result['ok'] ) {
			return self::respond( $result );
		}
		$items = (array) ( $result['data']['items'] ?? array() );
		foreach ( $items as $i => $item ) {
			$items[ $i ]['manual']      = self::manual_reason( $item );
			$items[ $i ]['needs_facts'] = self::facts_needed( $item );
		}

		$drafts = $api->get( '/plugin/apply/drafts' );
		$fixes  = $drafts['ok'] ? SMSEO_Rest::prepare_drafts( (array) ( $drafts['data']['drafts'] ?? array() ) ) : array();

		$links = $api->get( '/plugin/links/suggestions' );
		$links = $links['ok'] ? array_values(
			array_filter(
				(array) ( $links['data']['suggestions'] ?? array() ),
				static function ( $l ) {
					return ! empty( $l['from_wp_post_id'] );
				}
			)
		) : array();

		return rest_ensure_response(
			array(
				'items' => array_values( $items ),
				'fixes' => $fixes,
				'links' => $links,
			)
		);
	}

	public static function update_item( WP_REST_Request $request ) {
		$body = array();
		if ( null !== $request->get_param( 'status' ) ) {
			$body['status'] = sanitize_key( (string) $request->get_param( 'status' ) );
		}
		$content = $request->get_param( 'content' );
		if ( is_array( $content ) ) {
			$blocks = array();
			foreach ( (array) ( $content['blocks'] ?? array() ) as $block ) {
				$blocks[] = array(
					'type' => isset( $block['type'] ) && 'heading' === $block['type'] ? 'heading' : 'paragraph',
					'text' => sanitize_textarea_field( (string) ( $block['text'] ?? '' ) ),
				);
			}
			$body['content'] = array(
				'title'            => sanitize_text_field( (string) ( $content['title'] ?? '' ) ),
				'meta_description' => sanitize_text_field( (string) ( $content['meta_description'] ?? '' ) ),
				'blocks'           => $blocks,
			);
		}
		return self::respond( self::api()->post( '/plugin/improve/items/' . rawurlencode( (string) $request->get_param( 'id' ) ), $body ) );
	}

	/**
	 * Why sections cannot be added to a page from here, or ''. A page builder
	 * keeps its layout in its own data: text appended to post_content would
	 * land outside the layout, or break it.
	 */
	public static function manual_reason( array $item ) {
		if ( 'new_section' !== ( $item['kind'] ?? '' ) ) {
			return '';
		}
		$post_id = (int) ( $item['wp_post_id'] ?? 0 );
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || 'not_a_post' === ( $item['manual_reason'] ?? '' ) ) {
			return __( 'This page is not a WordPress post or page, so the sections cannot be added from here. Copy them into the page.', 'studiometa-seo-audit-fix' );
		}
		if ( 'builder' === ( $item['manual_reason'] ?? '' ) || self::is_builder_post( $post ) ) {
			return __( 'This page is laid out with a page builder. Add the sections in the builder, where they fit the layout: copy them from here.', 'studiometa-seo-audit-fix' );
		}
		// studiometa.io's home page has no content of its own: the theme draws
		// it. Sections appended there were saved, reported as live, and shown
		// to nobody.
		if ( '' === trim( wp_strip_all_tags( (string) $post->post_content ) ) ) {
			return __( 'Your theme draws this page, not its content in WordPress, so sections added to the page content would not show. Add them in the theme: copy them from here.', 'studiometa-seo-audit-fix' );
		}
		return '';
	}

	/**
	 * Why sections cannot go on their page yet, or ''. A new page with a blank
	 * is kept as a draft; sections have no draft to wait in, so on a live page
	 * they wait here until the blanks are filled in. Visitors must never read
	 * "[ADD: opening hours]".
	 */
	public static function facts_needed( array $item ) {
		if ( 'new_section' !== ( $item['kind'] ?? '' ) ) {
			return '';
		}
		$blanks = 0;
		foreach ( (array) ( $item['content']['blocks'] ?? array() ) as $block ) {
			$blanks += preg_match_all( '/\[ADD:[^\]]*\]/', (string) ( $block['text'] ?? '' ) );
		}
		$post = get_post( (int) ( $item['wp_post_id'] ?? 0 ) );
		if ( $blanks > 0 && $post && 'publish' === $post->post_status ) {
			return __( 'These sections still have blanks marked [ADD: …]. They are not added to the live page until you fill them in.', 'studiometa-seo-audit-fix' );
		}
		return '';
	}

	private static function is_builder_post( $post ) {
		$content = (string) $post->post_content;
		return SMSEO_Content_Source::is_elementor_page( $post->ID )
			|| false !== strpos( $content, '[et_pb_' )
			|| false !== strpos( $content, '<!-- wp:divi/' );
	}

	/**
	 * Plain text blocks as editor markup. Every string is escaped, so nothing
	 * the model wrote can become markup or script.
	 *
	 * @param array $blocks     [{type, text}].
	 * @param bool  $as_blocks  Block editor comments, or plain HTML for a post
	 *                          written in the classic editor.
	 */
	public static function blocks_markup( array $blocks, $as_blocks = true ) {
		$out = '';
		foreach ( $blocks as $block ) {
			$text = isset( $block['text'] ) ? trim( (string) $block['text'] ) : '';
			if ( '' === $text ) {
				continue;
			}
			$heading = isset( $block['type'] ) && 'heading' === $block['type'];
			if ( $as_blocks ) {
				$out .= $heading
					? "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $text ) . "</h2>\n<!-- /wp:heading -->\n\n"
					: "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n\n";
			} else {
				$out .= $heading ? '<h2>' . esc_html( $text ) . "</h2>\n\n" : '<p>' . esc_html( $text ) . "</p>\n\n";
			}
		}
		return $out;
	}

	/** Links to the site's own pages, from the service's inventory; this host only. */
	public static function related_markup( $related ) {
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$items     = '';
		foreach ( is_array( $related ) ? $related : array() as $rel ) {
			$url = isset( $rel['url'] ) ? esc_url_raw( (string) $rel['url'] ) : '';
			if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== $home_host ) {
				continue;
			}
			$items .= "<!-- wp:list-item -->\n<li><a href=\"" . esc_url( $url ) . '">' . esc_html( sanitize_text_field( (string) ( $rel['title'] ?? '' ) ) ) . "</a></li>\n<!-- /wp:list-item -->\n";
		}
		if ( '' === $items ) {
			return '';
		}
		return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html__( 'Related reading', 'studiometa-seo-audit-fix' ) . "</h2>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:list -->\n<ul class=\"wp-block-list\">\n" . $items . "</ul>\n<!-- /wp:list -->\n\n";
	}

	private static function fail( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	private static function report( $item_id, array $body ) {
		return self::api()->post( '/plugin/improve/items/' . rawurlencode( $item_id ) . '/result', $body );
	}

	/**
	 * Write one piece of content to the site.
	 *
	 * `publish` asks for a new page to go live; a page that still holds an
	 * [ADD: ...] placeholder is saved as a draft whatever was asked, because
	 * the placeholder is a fact only the owner has.
	 */
	public static function submit_item( WP_REST_Request $request ) {
		$item_id = (string) $request->get_param( 'id' );
		$fetched = self::api()->get( '/plugin/improve/items/' . rawurlencode( $item_id ) );
		if ( ! $fetched['ok'] ) {
			return self::respond( $fetched );
		}
		$item    = (array) $fetched['data']['item'];
		$content = (array) ( $item['content'] ?? array() );
		$blocks  = (array) ( $content['blocks'] ?? array() );

		if ( in_array( $item['status'] ?? '', array( 'submitted', 'rejected' ), true ) ) {
			return self::fail( 'not_submittable', __( 'This was already submitted or declined.', 'studiometa-seo-audit-fix' ), 409 );
		}
		if ( ! $blocks ) {
			return self::fail( 'empty', __( 'There is nothing to write for this item.', 'studiometa-seo-audit-fix' ) );
		}

		if ( 'new_page' === ( $item['kind'] ?? '' ) ) {
			return self::submit_page( $item_id, $item, $content, (bool) $request->get_param( 'publish' ) );
		}
		if ( 'new_section' === ( $item['kind'] ?? '' ) ) {
			return self::submit_section( $item_id, $item, $content );
		}
		return self::fail( 'unsupported', __( 'This item cannot be written from here.', 'studiometa-seo-audit-fix' ) );
	}

	private static function submit_page( $item_id, array $item, array $content, $publish ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return self::fail( 'forbidden', __( 'You are not allowed to create posts.', 'studiometa-seo-audit-fix' ), 403 );
		}

		// Submitted twice (a retry after a timeout): the post already exists.
		$existing = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_key'       => self::ITEM_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup on submit.
				'meta_value'     => $item_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one lookup on submit.
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			return self::page_response( $item_id, (int) $existing[0], null );
		}

		$placeholders = (int) ( $content['placeholders'] ?? 0 );
		$reason       = '';
		if ( $publish && $placeholders > 0 ) {
			$reason = 'placeholders';
		} elseif ( $publish && ! current_user_can( 'publish_posts' ) ) {
			$reason = 'cannot_publish';
		} elseif ( $publish && self::other_language( (string) ( $item['locale'] ?? '' ) ) ) {
			// TranslatePress translates one original post; a post written in a
			// translated language would be published as the original.
			$reason = 'translation';
		}
		$status = $publish && '' === $reason ? 'publish' : 'draft';

		$markup = self::blocks_markup( (array) $content['blocks'] ) . self::related_markup( $content['related'] ?? array() );
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => sanitize_text_field( (string) ( $content['title'] ?? '' ) ),
					'post_content' => $markup,
					'post_status'  => $status,
					'post_type'    => self::POST_TYPE,
					'post_author'  => get_current_user_id(),
					'meta_input'   => array( self::ITEM_META => $item_id ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			self::report( $item_id, array( 'ok' => false, 'error' => $post_id->get_error_code() ) );
			return $post_id;
		}

		if ( ! empty( $content['meta_description'] ) ) {
			SMSEO_Content_Source::set_meta_description( $post_id, sanitize_text_field( (string) $content['meta_description'] ) );
		}

		$local_id = SMSEO_DB::record_applied(
			array(
				'draft_id'     => $item_id,
				'post_id'      => $post_id,
				'revision_id'  => null,
				'field'        => 'new_page',
				'before_value' => '',
				'after_value'  => get_the_title( $post_id ),
				'applied_by'   => 'user',
			)
		);
		if ( 'publish' === $status ) {
			SMSEO_IndexNow::ping_post( $post_id );
		}
		return self::page_response( $item_id, (int) $post_id, $local_id, $reason );
	}

	private static function page_response( $item_id, $post_id, $local_id, $reason = '' ) {
		$published = 'publish' === get_post_status( $post_id );
		$body      = array(
			'ok'        => true,
			'post_id'   => $post_id,
			'url'       => $published ? get_permalink( $post_id ) : '',
			'edit_url'  => get_edit_post_link( $post_id, 'raw' ),
			'published' => $published,
		);
		if ( $local_id ) {
			$body['local_id'] = $local_id;
		}
		self::report( $item_id, $body );
		return rest_ensure_response( array_merge( $body, array( 'kept_draft' => $reason ) ) );
	}

	/** A post language other than the original, on a site that translates one post into many. */
	private static function other_language( $locale ) {
		if ( '' === $locale || 'translatepress' !== SMSEO_I18n::detect_plugin() ) {
			return false;
		}
		$primary = strtolower( substr( SMSEO_I18n::primary_locale(), 0, 2 ) );
		return strtolower( substr( $locale, 0, 2 ) ) !== $primary;
	}

	private static function submit_section( $item_id, array $item, array $content ) {
		$post_id = (int) ( $item['wp_post_id'] ?? 0 );
		$post    = $post_id ? get_post( $post_id ) : null;
		$manual  = self::manual_reason( $item );
		if ( '' !== $manual ) {
			return self::fail( 'manual_only', $manual, 409 );
		}
		$facts = self::facts_needed( $item );
		if ( '' !== $facts ) {
			return self::fail( 'needs_facts', $facts, 409 );
		}
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return self::fail( 'forbidden', __( 'You do not have permission to edit this post.', 'studiometa-seo-audit-fix' ), 403 );
		}
		if ( self::other_language( (string) ( $item['locale'] ?? '' ) ) ) {
			return self::fail( 'translation', __( 'These sections are in a translated language. TranslatePress keeps one original page and translates it, so add them in the original language and translate them in TranslatePress.', 'studiometa-seo-audit-fix' ), 409 );
		}

		// The page as it was, for Undo: a revision of the current state.
		wp_save_post_revision( $post_id );
		$revisions   = wp_get_post_revisions( $post_id, array( 'numberposts' => 1 ) );
		$revision_id = $revisions ? (int) array_key_first( $revisions ) : null;

		$current  = (string) $post->post_content;
		$addition = self::blocks_markup( (array) $content['blocks'], has_blocks( $current ) || '' === trim( $current ) );
		$snapshot = SMSEO_Undo::capture( $post_id );
		$updated  = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => rtrim( $current ) . "\n\n" . $addition,
				)
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			self::report( $item_id, array( 'ok' => false, 'error' => $updated->get_error_code() ) );
			return $updated;
		}

		$text = implode(
			"\n",
			array_map(
				static function ( $b ) {
					return (string) ( $b['text'] ?? '' );
				},
				(array) $content['blocks']
			)
		);
		$local_id = SMSEO_DB::record_applied(
			array(
				'draft_id'     => $item_id,
				'post_id'      => $post_id,
				'revision_id'  => $revision_id,
				'field'        => 'section',
				'before_value' => '',
				'after_value'  => $text,
				'applied_by'   => 'user',
				'patch'        => SMSEO_Undo::diff( $snapshot, SMSEO_Undo::capture( $post_id ) ),
			)
		);
		SMSEO_IndexNow::ping_post( $post_id );

		$body = array(
			'ok'        => true,
			'post_id'   => $post_id,
			'url'       => get_permalink( $post_id ),
			'edit_url'  => get_edit_post_link( $post_id, 'raw' ),
			'published' => 'publish' === get_post_status( $post_id ),
			'local_id'  => $local_id,
		);
		self::report( $item_id, $body );
		return rest_ensure_response( $body );
	}

	/** Undo one submitted item: the new page goes to the Trash, sections come out. */
	public static function undo_item( WP_REST_Request $request ) {
		$item_id = (string) $request->get_param( 'id' );
		$fetched = self::api()->get( '/plugin/improve/items/' . rawurlencode( $item_id ) );
		if ( ! $fetched['ok'] ) {
			return self::respond( $fetched );
		}
		$local_id = (int) ( $fetched['data']['item']['result']['local_id'] ?? 0 );
		if ( ! $local_id ) {
			return self::fail( 'no_record', __( 'There is no record of this change on this site, so it cannot be undone from here.', 'studiometa-seo-audit-fix' ), 409 );
		}
		$result = SMSEO_Plugin::get_instance()->apply->rollback( $local_id, 'manual' );
		if ( ! $result['ok'] && 'already_rolled_back' !== $result['code'] ) {
			return self::fail( $result['code'], $result['message'] );
		}
		return rest_ensure_response( array( 'ok' => true, 'message' => $result['message'] ) );
	}
}
