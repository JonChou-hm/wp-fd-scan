<?php
/**
 * Apply and rollback.
 *
 * This class is the reason a customer would choose this plugin over a free
 * one, and it is also the place where a bug does the most damage — it writes
 * to the customer's published content. Four guards, in order:
 *
 *   1. current_user_can( 'edit_post', $post_id )
 *      WordPress's own authorization, evaluated here, on every single apply.
 *      Not a role check, not a capability we invented: the exact check
 *      WordPress uses to decide whether this person may edit this post.
 *
 *   2. before_hash
 *      The value on the page must still be what the suggestion was written
 *      against. If a co-author changed the title in the meantime, the apply is
 *      refused. Without this, one click silently overwrites a human edit,
 *      which is the single worst thing this product could do.
 *
 *   3. A single-use token from the backend, valid for 300 seconds.
 *
 *   4. wp_update_post(), which creates a native WordPress revision. Undo takes
 *      out just what was written (SMSEO_Undo), and refuses if that part of the
 *      page was edited since.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Apply {

	/**
	 * Fields this plugin will write.
	 *
	 * A closed list, checked before anything else. The backend already
	 * restricts what it generates, but a plugin that writes whatever field a
	 * response names is trusting a remote server with the customer's database.
	 */
	const WRITABLE_FIELDS = array( 'title', 'meta_description', 'h1', 'h1_demote', 'intro', 'excerpt', 'internal_links', 'outbound_link', 'alt_text' );

	/** @var SMSEO_Api_Client */
	private $api;

	public function __construct( SMSEO_Api_Client $api ) {
		$this->api = $api;
	}

	/**
	 * Apply one draft.
	 *
	 * @return array{ok:bool,code:string,message:string,revision_id:int|null}
	 */
	public function apply_draft( $draft_id, $applied_by = 'user' ) {
		$prepared = $this->api->post( '/plugin/apply/prepare', array( 'draft_id' => $draft_id ) );
		if ( ! $prepared['ok'] ) {
			return $this->fail( $prepared['code'], $prepared['message'] );
		}

		$draft   = $prepared['data']['draft'];
		$token   = $prepared['data']['apply_token'];
		$post_id = isset( $draft['wp_post_id'] ) ? (int) $draft['wp_post_id'] : 0;
		$field   = isset( $draft['field'] ) ? (string) $draft['field'] : '';

		// Everything but a link is words. Written as given, markup in a suggestion
		// would become markup on the page, in an administrator's name.
		if ( ! in_array( $field, array( 'internal_links', 'outbound_link', 'h1_demote' ), true ) && isset( $draft['after_value'] ) ) {
			$draft['after_value'] = trim( wp_strip_all_tags( (string) $draft['after_value'], 'intro' !== $field && 'term_description' !== $field ) );
			if ( '' === $draft['after_value'] ) {
				return $this->fail( 'incomplete_draft', __( 'The suggestion is empty, so nothing was changed.', 'studiometa-seo-audit-fix' ) );
			}
		}

		if ( ! $post_id && ! empty( $draft['wp_term_id'] ) ) {
			return $this->apply_term_draft( $draft_id, $draft, $token, $applied_by );
		}

		if ( ! $post_id || ! in_array( $field, self::WRITABLE_FIELDS, true ) ) {
			return $this->fail(
				'unsupported_field',
				__( 'This suggestion cannot be applied automatically.', 'studiometa-seo-audit-fix' )
			);
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return $this->fail( 'post_not_found', __( 'That post no longer exists.', 'studiometa-seo-audit-fix' ) );
		}

		// Guard 1. Authorization is WordPress's decision, not ours, and it is
		// re-made here rather than inherited from whoever started the batch.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->fail(
				'forbidden',
				__( 'You do not have permission to edit this post.', 'studiometa-seo-audit-fix' )
			);
		}

		if ( 'alt_text' === $field ) {
			return $this->apply_alt_draft( $draft_id, $draft, $token, $post, $applied_by );
		}

		$current = $this->read_field( $post, $field, $draft );

		// The theme prints a description of its own: writing ours would put a
		// second one on the page. Say so, and keep the suggestion. Left to the
		// snapshot check it read as "content changed" and was retired as stale.
		if ( $this->theme_owns_description( $field, $draft, $current ) ) {
			return $this->fail(
				'theme_description',
				__( 'Nothing was changed. Your theme already prints a description for this page, and a second one would confuse search engines. Paste the suggestion into your theme\'s SEO setting for this page, or turn that setting off so SEO Audit & Fix can write it.', 'studiometa-seo-audit-fix' )
			);
		}

		// Guard 2. Optimistic concurrency. The hash is over what the crawler
		// saw on the rendered page, so a value that differs only in how
		// WordPress renders it (dashes, quotes, entities) is the same value.
		if ( ! $this->snapshot_matches( $field, $draft, $current ) ) {
			// No confirm here: confirm records an applied change, and nothing
			// was written. Retiring or declining the draft is the whole report.
			if ( 'h1_demote' === $field ) {
				// The backend cannot see that these headings come from the theme,
				// so left alone the same suggestion returns after every audit.
				// Declining it here keeps it from being proposed again.
				$this->api->post( '/plugin/apply/drafts/' . rawurlencode( (string) $draft_id ) . '/reject' );
			} else {
				$this->retire_stale( $draft_id );
			}
			return $this->fail( 'content_changed', $this->mismatch_message( $field, $draft, $current ) );
		}

		/*
		 * Guard 4. A revision of the page as it was BEFORE this write, for the
		 * editor's Revisions screen; wp_save_post_revision() returns nothing when
		 * the newest one already matches.
		 */
		wp_save_post_revision( $post_id );
		$revisions   = wp_get_post_revisions( $post_id, array( 'numberposts' => 1 ) );
		$revision_id = $revisions ? (int) array_key_first( $revisions ) : null;

		SMSEO_Builders::$last_undo_id = null;
		$snapshot = SMSEO_Undo::capture( $post_id );
		$written  = $this->write_field( $post, $field, (string) $draft['after_value'], $draft );
		if ( is_wp_error( $written ) ) {
			return $this->fail( 'write_failed', $written->get_error_message() );
		}
		$patch = SMSEO_Undo::diff( $snapshot, SMSEO_Undo::capture( $post_id ) );
		// An Elementor page keeps its copy in postmeta, which a WordPress revision
		// does not contain; this is the id of its own copy of the old tree.
		if ( null !== SMSEO_Builders::$last_undo_id ) {
			$revision_id = SMSEO_Builders::$last_undo_id;
		}

		$confirm = $this->api->post(
			'/plugin/apply/confirm',
			array(
				'apply_token'    => $token,
				'wp_post_id'     => $post_id,
				'wp_revision_id' => $revision_id,
				'wp_user_id'     => get_current_user_id(),
				'before_value'   => $current,
				'before_hash'    => hash( 'sha256', (string) $current ),
				'applied_by'     => $applied_by,
			)
		);

		// The local ledger is written whether or not confirm succeeded. The
		// change is already live on the site, and a rollback must work even if
		// the backend never heard about it.
		SMSEO_DB::record_applied(
			array(
				'remote_id'    => isset( $confirm['data']['applied_id'] ) ? $confirm['data']['applied_id'] : null,
				'draft_id'     => $draft_id,
				'post_id'      => $post_id,
				'revision_id'  => $revision_id,
				'field'        => $field,
				'before_value' => $current,
				'after_value'  => $draft['after_value'],
				'before_hash'  => hash( 'sha256', (string) $current ),
				'applied_by'   => $applied_by,
				'patch'        => $patch,
			)
		);

		// Ask Bing and the other IndexNow engines to re-read the page now.
		SMSEO_IndexNow::ping_post( $post_id );

		return array(
			'ok'          => true,
			'code'        => '',
			'message'     => __( 'Applied.', 'studiometa-seo-audit-fix' ),
			'revision_id' => $revision_id,
		);
	}

	/**
	 * Fill in one image's alt text.
	 *
	 * Same guards as any other field — the capability check already ran, and
	 * the concurrency check here refuses if someone described the image since
	 * the suggestion was written. What was written where (post content, media
	 * library, or both) is kept in the ledger, because rollback removes
	 * exactly that rather than restoring a revision.
	 */
	private function apply_alt_draft( $draft_id, $draft, $token, $post, $applied_by ) {
		$target = isset( $draft['target'] ) && is_array( $draft['target'] ) ? $draft['target'] : array();
		$alt    = isset( $draft['after_value'] ) ? (string) $draft['after_value'] : '';
		if ( empty( $target['src'] ) ) {
			return $this->fail( 'incomplete_draft', __( 'This suggestion does not say which image it is for, so it was not applied.', 'studiometa-seo-audit-fix' ) );
		}

		$current = SMSEO_Alt::current( $post, $target );
		if ( null === $current ) {
			return $this->fail( 'image_not_found', __( 'This image was not found in the page content or the media library, so there was nowhere to put the description. It may come from your theme.', 'studiometa-seo-audit-fix' ) );
		}
		if ( '' !== trim( $current ) ) {
			// Nothing is left to do for this suggestion, so it must not come back.
			$this->api->post( '/plugin/apply/drafts/' . rawurlencode( (string) $draft_id ) . '/reject' );
			return $this->fail(
				'content_changed',
				sprintf(
					/* translators: %s: the image's current alt text */
					__( 'Nothing was changed. This image already has a description: "%s". This suggestion has been removed from the list.', 'studiometa-seo-audit-fix' ),
					$current
				)
			);
		}

		$done = SMSEO_Alt::write( $post, $target, $alt );
		if ( is_wp_error( $done ) ) {
			return $this->fail( $done->get_error_code(), $done->get_error_message() );
		}

		$confirm = $this->api->post(
			'/plugin/apply/confirm',
			array(
				'apply_token'  => $token,
				'wp_post_id'   => (int) $post->ID,
				'wp_user_id'   => get_current_user_id(),
				'before_value' => '',
				'before_hash'  => hash( 'sha256', '' ),
				'applied_by'   => $applied_by,
			)
		);

		SMSEO_DB::record_applied(
			array(
				'remote_id'    => isset( $confirm['data']['applied_id'] ) ? $confirm['data']['applied_id'] : null,
				'draft_id'     => $draft_id,
				'post_id'      => (int) $post->ID,
				'field'        => 'alt_text',
				'before_value' => '',
				'after_value'  => $alt,
				'before_hash'  => hash( 'sha256', '' ),
				'applied_by'   => $applied_by,
				'target'       => wp_json_encode(
					array(
						'src'             => (string) $target['src'],
						'key'             => isset( $target['key'] ) ? (string) $target['key'] : '',
						'attachment_id'   => (int) $done['attachment_id'],
						'content_written' => (bool) $done['content'],
						'meta_written'    => (bool) $done['meta'],
					)
				),
			)
		);

		SMSEO_IndexNow::ping_post( (int) $post->ID );

		return array( 'ok' => true, 'code' => '', 'message' => __( 'Applied.', 'studiometa-seo-audit-fix' ), 'revision_id' => null );
	}

	/**
	 * Apply a draft to a category/tag archive.
	 *
	 * Terms have no revisions, so the value read here is what rollback writes
	 * back. Same guards as a post: a closed field list, WordPress's own
	 * capability check on this term, and the concurrency check.
	 */
	private function apply_term_draft( $draft_id, $draft, $token, $applied_by ) {
		$term_id  = (int) $draft['wp_term_id'];
		$taxonomy = isset( $draft['wp_taxonomy'] ) ? (string) $draft['wp_taxonomy'] : '';
		$field    = isset( $draft['field'] ) ? (string) $draft['field'] : '';

		if ( 'term_description' === $field ) {
			return $this->apply_term_description( $draft_id, $draft, $token, $applied_by, $term_id, $taxonomy );
		}
		if ( 'meta_description' !== $field ) {
			return $this->fail( 'unsupported_field', __( 'This suggestion cannot be applied to a category or tag page.', 'studiometa-seo-audit-fix' ) );
		}
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			return $this->fail( 'term_not_found', __( 'That category or tag no longer exists.', 'studiometa-seo-audit-fix' ) );
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return $this->fail( 'forbidden', __( 'You do not have permission to edit this category or tag.', 'studiometa-seo-audit-fix' ) );
		}

		$current = SMSEO_Content_Source::get_term_meta_description( $term_id, $taxonomy );
		if ( null === $current ) {
			return $this->fail( 'unsupported_seo_plugin', __( 'Your SEO plugin keeps category and tag descriptions where SEO Audit & Fix cannot change them. Paste the suggestion into your SEO plugin\'s field for this category.', 'studiometa-seo-audit-fix' ) );
		}
		if ( $this->theme_owns_description( $field, $draft, $current ) ) {
			return $this->fail(
				'theme_description',
				__( 'Nothing was changed. Your theme already prints a description for this page, and a second one would confuse search engines. Paste the suggestion into your theme\'s SEO setting for this page, or turn that setting off so SEO Audit & Fix can write it.', 'studiometa-seo-audit-fix' )
			);
		}

		$before    = isset( $draft['before_value'] ) ? (string) $draft['before_value'] : '';
		$unchanged = empty( $draft['before_hash'] )
			|| hash( 'sha256', $current ) === $draft['before_hash']
			|| SMSEO_Content_Source::normalize_text( $current ) === SMSEO_Content_Source::normalize_text( $before )
			// The crawler saw no description tag. A stored empty value is the
			// same thing; so is a value the SEO plugin does not print.
			|| ( '' === trim( $before ) && '' === trim( $current ) );
		if ( ! $unchanged ) {
			$this->retire_stale( $draft_id );
			return $this->fail( 'content_changed', $this->mismatch_message( $field, $draft, $current ) );
		}

		$written = SMSEO_Content_Source::set_term_meta_description( $term_id, $taxonomy, (string) $draft['after_value'] );
		if ( is_wp_error( $written ) ) {
			return $this->fail( 'write_failed', $written->get_error_message() );
		}

		$confirm = $this->api->post(
			'/plugin/apply/confirm',
			array(
				'apply_token'  => $token,
				'wp_post_id'   => 0,
				'wp_user_id'   => get_current_user_id(),
				'before_value' => $current,
				'before_hash'  => isset( $draft['before_hash'] ) ? $draft['before_hash'] : null,
				'applied_by'   => $applied_by,
			)
		);

		SMSEO_DB::record_applied(
			array(
				'remote_id'    => isset( $confirm['data']['applied_id'] ) ? $confirm['data']['applied_id'] : null,
				'draft_id'     => $draft_id,
				'post_id'      => 0,
				'term_id'      => $term_id,
				'taxonomy'     => $taxonomy,
				'field'        => $field,
				'before_value' => $current,
				'after_value'  => $draft['after_value'],
				'before_hash'  => hash( 'sha256', $current ),
				'applied_by'   => $applied_by,
			)
		);

		SMSEO_IndexNow::ping_term( $term_id, $taxonomy );

		return array( 'ok' => true, 'code' => '', 'message' => __( 'Applied.', 'studiometa-seo-audit-fix' ), 'revision_id' => null );
	}

	/**
	 * A category's description, written where WordPress keeps it.
	 *
	 * The crawler cannot see a description the theme does not print, so the
	 * suggestion is only for an empty one: a description someone wrote is
	 * never replaced. Undone by writing the previous (empty) value back.
	 */
	private function apply_term_description( $draft_id, $draft, $token, $applied_by, $term_id, $taxonomy ) {
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			return $this->fail( 'term_not_found', __( 'That category or tag no longer exists.', 'studiometa-seo-audit-fix' ) );
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return $this->fail( 'forbidden', __( 'You do not have permission to edit this category or tag.', 'studiometa-seo-audit-fix' ) );
		}
		$current = (string) $term->description;
		if ( '' !== trim( wp_strip_all_tags( $current ) ) ) {
			$this->retire_stale( $draft_id );
			return $this->fail( 'content_changed', __( 'This category already has a description, so it was kept as it is.', 'studiometa-seo-audit-fix' ) );
		}
		$written = wp_update_term( $term_id, $taxonomy, wp_slash( array( 'description' => (string) $draft['after_value'] ) ) );
		if ( is_wp_error( $written ) ) {
			return $this->fail( 'write_failed', $written->get_error_message() );
		}

		$confirm = $this->api->post(
			'/plugin/apply/confirm',
			array(
				'apply_token'  => $token,
				'wp_post_id'   => 0,
				'wp_user_id'   => get_current_user_id(),
				'before_value' => $current,
				'before_hash'  => isset( $draft['before_hash'] ) ? $draft['before_hash'] : null,
				'applied_by'   => $applied_by,
			)
		);
		SMSEO_DB::record_applied(
			array(
				'remote_id'    => isset( $confirm['data']['applied_id'] ) ? $confirm['data']['applied_id'] : null,
				'draft_id'     => $draft_id,
				'post_id'      => 0,
				'term_id'      => $term_id,
				'taxonomy'     => $taxonomy,
				'field'        => 'term_description',
				'before_value' => $current,
				'after_value'  => $draft['after_value'],
				'before_hash'  => hash( 'sha256', $current ),
				'applied_by'   => $applied_by,
			)
		);
		SMSEO_IndexNow::ping_term( $term_id, $taxonomy );
		return array( 'ok' => true, 'code' => '', 'message' => __( 'Applied.', 'studiometa-seo-audit-fix' ), 'revision_id' => null );
	}

	/**
	 * Undo an applied change.
	 *
	 * Only what the change wrote is taken back, and only while it still reads as
	 * written: later edits, by hand or by another suggestion, are not touched.
	 */
	public function rollback( $applied_id, $reason = 'manual' ) {
		$row = SMSEO_DB::get_applied( $applied_id );
		if ( ! $row ) {
			return $this->fail( 'not_found', __( 'That change was not found.', 'studiometa-seo-audit-fix' ) );
		}
		if ( ! empty( $row['rolled_back_at'] ) ) {
			return $this->fail( 'already_rolled_back', __( 'That change was already undone.', 'studiometa-seo-audit-fix' ) );
		}

		if ( ! empty( $row['term_id'] ) ) {
			$term_id = (int) $row['term_id'];
			if ( ! current_user_can( 'edit_term', $term_id ) ) {
				return $this->fail( 'forbidden', __( 'You do not have permission to edit this category or tag.', 'studiometa-seo-audit-fix' ) );
			}
			$term = get_term( $term_id, (string) $row['taxonomy'] );
			if ( ! $term || is_wp_error( $term ) ) {
				return $this->fail( 'term_not_found', __( 'That category or tag no longer exists.', 'studiometa-seo-audit-fix' ) );
			}
			$now = 'term_description' === $row['field']
				? (string) $term->description
				: SMSEO_Content_Source::get_term_meta_description( $term_id, (string) $row['taxonomy'] );
			if ( null !== $now && ! $this->still_reads( $now, $row['after_value'] ) ) {
				return $this->changed_since( $now );
			}
			$written = 'term_description' === $row['field']
				? wp_update_term( $term_id, (string) $row['taxonomy'], wp_slash( array( 'description' => (string) $row['before_value'] ) ) )
				: SMSEO_Content_Source::set_term_meta_description( $term_id, (string) $row['taxonomy'], (string) $row['before_value'] );
			if ( is_wp_error( $written ) ) {
				return $this->fail( 'write_failed', $written->get_error_message() );
			}
			SMSEO_DB::mark_rolled_back( $applied_id );
			if ( ! empty( $row['remote_id'] ) ) {
				$this->api->post( '/plugin/apply/rollback', array( 'applied_id' => $row['remote_id'], 'reason' => $reason ) );
			}
			SMSEO_IndexNow::ping_term( $term_id, (string) $row['taxonomy'] );
			return array( 'ok' => true, 'code' => '', 'message' => __( 'Change undone.', 'studiometa-seo-audit-fix' ) );
		}

		$post_id = (int) $row['post_id'];
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->fail( 'forbidden', __( 'You do not have permission to edit this post.', 'studiometa-seo-audit-fix' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return $this->fail( 'post_not_found', __( 'That post no longer exists.', 'studiometa-seo-audit-fix' ) );
		}

		if ( 'alt_text' === $row['field'] ) {
			$target = json_decode( (string) ( isset( $row['target'] ) ? $row['target'] : '' ), true );
			if ( ! is_array( $target ) ) {
				return $this->fail( 'no_target', __( 'The record of which image was changed is missing, so this cannot be undone automatically. Edit the image\'s alt text in the Media Library.', 'studiometa-seo-audit-fix' ) );
			}
			$undone = SMSEO_Alt::undo( $post, $target, (string) $row['after_value'] );
			if ( is_wp_error( $undone ) ) {
				return $this->fail( 'write_failed', $undone->get_error_message() );
			}
			SMSEO_DB::mark_rolled_back( $applied_id );
			if ( ! empty( $row['remote_id'] ) ) {
				$this->api->post( '/plugin/apply/rollback', array( 'applied_id' => $row['remote_id'], 'reason' => $reason ) );
			}
			SMSEO_IndexNow::ping_post( $post_id );
			return array( 'ok' => true, 'code' => '', 'message' => __( 'Change undone.', 'studiometa-seo-audit-fix' ) );
		}

		// A page the improvement run created: Undo moves it to the Trash, from
		// where WordPress can still restore it.
		if ( 'new_page' === $row['field'] ) {
			if ( 'trash' !== get_post_status( $post_id ) && ! wp_trash_post( $post_id ) ) {
				return $this->fail( 'write_failed', __( 'The page could not be moved to the Trash.', 'studiometa-seo-audit-fix' ) );
			}
			SMSEO_DB::mark_rolled_back( $applied_id );
			$this->report_improve_undo( $row );
			return array( 'ok' => true, 'code' => '', 'message' => __( 'Change undone.', 'studiometa-seo-audit-fix' ) );
		}

		$undone = $this->undo_post_change( $post, $row );
		if ( is_wp_error( $undone ) ) {
			return $this->fail( $undone->get_error_code(), $undone->get_error_message() );
		}

		SMSEO_DB::mark_rolled_back( $applied_id );

		if ( ! empty( $row['remote_id'] ) ) {
			$this->api->post(
				'/plugin/apply/rollback',
				array( 'applied_id' => $row['remote_id'], 'reason' => $reason )
			);
		}
		if ( 'section' === $row['field'] ) {
			$this->report_improve_undo( $row );
		}

		SMSEO_IndexNow::ping_post( $post_id );

		return array(
			'ok'      => true,
			'code'    => '',
			'message' => __( 'Change undone.', 'studiometa-seo-audit-fix' ),
		);
	}

	/**
	 * Take one change out of a post.
	 *
	 * @return true|WP_Error
	 */
	private function undo_post_change( $post, array $row ) {
		$field = (string) $row['field'];
		$patch = isset( $row['patch'] ) ? json_decode( (string) $row['patch'], true ) : null;
		// Whether the change was to the search title kept beside the post.
		$search_title = 'title' === $field;

		if ( ! is_array( $patch ) ) {
			// Recorded by an older version. With no SEO plugin it wrote the post's
			// own title.
			$plugin       = SMSEO_Content_Source::detect_seo_plugin();
			$search_title = 'title' === $field && '' !== $plugin && '' !== SMSEO_Content_Source::seo_title_key();
			$patch        = $this->legacy_patch( $post, $row, $search_title );
		} elseif ( ! empty( $patch['parts'] ) ) {
			$search_title = false;
		}

		if ( ! empty( $patch['parts'] ) ) {
			return SMSEO_Undo::restore( (int) $post->ID, $patch );
		}

		// One stored value: write the old one back if ours is still there.
		$before     = (string) $row['before_value'];
		$structural = in_array( $field, array( 'h1_demote', 'section', 'internal_links', 'outbound_link' ), true );
		if ( $structural || ( 'intro' === $field && '' === trim( $before ) ) ) {
			return new WP_Error(
				'no_revision',
				__( 'This change can only be undone from a saved revision, and none was found. Use the page\'s Revisions screen in the editor.', 'studiometa-seo-audit-fix' )
			);
		}

		$own_title = 'title' === $field && ! $search_title;
		$now       = $own_title ? $post->post_title : $this->read_field( $post, $field );
		if ( ! $this->still_reads( $now, $row['after_value'] ) ) {
			return new WP_Error( 'changed_since', $this->changed_since( $now )['message'] );
		}
		if ( $own_title ) {
			return wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_title' => $before ) ), true );
		}
		return $this->write_field( $post, $field, $before );
	}

	/** The patch for a ledger row that has none, or null. */
	private function legacy_patch( $post, array $row, $search_title ) {
		$field = (string) $row['field'];
		$parts = array(
			'title'          => $search_title ? array() : array( 'post_title' ),
			'excerpt'        => array( 'post_excerpt' ),
			'h1'             => array( 'post_title', 'post_content' ),
			'h1_demote'      => array( 'post_content' ),
			'intro'          => array( 'post_content' ),
			'internal_links' => array( 'post_content' ),
			'outbound_link'  => array( 'post_content' ),
			'section'        => array( 'post_content' ),
		);
		// On an Elementor page revision_id names a copy of the tree, and what the
		// change alone did to it cannot be worked out from that.
		if ( empty( $parts[ $field ] ) || empty( $row['revision_id'] ) ) {
			return null;
		}
		return SMSEO_Undo::from_revisions( (int) $post->ID, (int) $row['revision_id'], $parts[ $field ] );
	}

	/** Whether a stored value is still the one that was written. */
	private function still_reads( $now, $written ) {
		return SMSEO_Content_Source::normalize_text( $now ) === SMSEO_Content_Source::normalize_text( $written );
	}

	private function changed_since( $now ) {
		$now = trim( wp_strip_all_tags( (string) $now ) );
		return $this->fail(
			'changed_since',
			sprintf(
				/* translators: %s: the current text */
				__( 'Nothing was undone. This was changed again afterwards and now reads "%s". Edit it by hand if you want the earlier text back.', 'studiometa-seo-audit-fix' ),
				function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $now, 0, 120, '…' ) : substr( $now, 0, 120 )
			)
		);
	}

	/**
	 * A page or sections from the improvement run were undone, from either
	 * screen: the run's review list shows it as undone too.
	 */
	private function report_improve_undo( array $row ) {
		if ( ! empty( $row['draft_id'] ) ) {
			$this->api->post( '/plugin/improve/items/' . rawurlencode( (string) $row['draft_id'] ) . '/result', array( 'undone' => true ) );
		}
	}

	/**
	 * Insert one internal link.
	 *
	 * $value is the backend's intended result as PLAIN TEXT with a single <a>
	 * in it — not HTML to paste into the post. post_content is blocks, and
	 * pasting stripped text over a block would destroy the customer's own
	 * markup. So the anchor is wrapped in place inside the block, and the
	 * result is then verified against what the backend said it would be.
	 *
	 * The verification deliberately does NOT compare stripped text: stripping
	 * the tags gives back the same words whether or not the link went in, so
	 * that comparison would pass on a no-op. It checks the two things that can
	 * actually be wrong — that the link now exists around this exact phrase
	 * pointing at this exact destination, and that the paragraph's words are
	 * otherwise unchanged.
	 */
	/**
	 * Place a link around words already in a paragraph.
	 *
	 * @param bool $outbound A source to cite (outbound_link): the destination
	 *                       must be another site, over https. Otherwise it must
	 *                       be this site.
	 */
	private function write_internal_link( $post, $value, $draft, $outbound = false ) {
		$paragraph = isset( $draft['before_value'] ) ? (string) $draft['before_value'] : '';
		$anchor    = isset( $draft['anchor_text'] ) ? (string) $draft['anchor_text'] : '';
		$href      = isset( $draft['href'] ) ? (string) $draft['href'] : '';

		if ( '' === $paragraph || '' === $anchor || '' === $href ) {
			return new WP_Error(
				'incomplete_link',
				__( 'This link suggestion is missing information and was not applied.', 'studiometa-seo-audit-fix' )
			);
		}

		// The destination must be this site, or for a source another site over
		// https. The backend checks it too; this is the check that does not
		// depend on the backend being honest.
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$dest = wp_parse_url( $href, PHP_URL_HOST );
		if ( $outbound ) {
			$same = $dest && $home && strtolower( preg_replace( '/^www\./', '', $dest ) ) === strtolower( preg_replace( '/^www\./', '', $home ) );
			if ( ! $dest || $same || 'https' !== wp_parse_url( $href, PHP_URL_SCHEME ) ) {
				return new WP_Error(
					'not_a_source',
					__( 'That source is not a secure address on another site, so it was not applied.', 'studiometa-seo-audit-fix' )
				);
			}
		} elseif ( ! $dest || ! $home || strtolower( $dest ) !== strtolower( $home ) ) {
			return new WP_Error(
				'external_link',
				__( 'That link points off this site and was not applied.', 'studiometa-seo-audit-fix' )
			);
		}

		$content = SMSEO_Content_Source::insert_link( $post, $paragraph, $anchor, $href );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// What the page would look like after the write, for the checks below:
		// new post_content, or for an Elementor page the new widget tree.
		$updated = (object) array(
			'ID'           => $post->ID,
			'post_content' => is_array( $content ) ? $post->post_content : $content,
			'post_title'   => $post->post_title,
		);
		if ( is_array( $content ) ) {
			$updated->elementor_data = $content['elementor'];
		}

		// The words must be the same ones, in the same order, as before.
		$words_before = SMSEO_Content_Source::normalise_text( wp_strip_all_tags( $value ) );
		$words_after  = SMSEO_Content_Source::get_paragraph_text( $updated, $paragraph );

		// And the link must now exist, around this phrase, to this destination.
		$linked = SMSEO_Content_Source::paragraph_link_exists( $updated, $paragraph, $anchor, $href );

		if ( $words_before !== $words_after || ! $linked ) {
			return new WP_Error(
				'verification_failed',
				__( 'The link could not be placed exactly as proposed, so nothing was changed.', 'studiometa-seo-audit-fix' )
			);
		}

		return SMSEO_Builders::save( $post, $content );
	}

	// ── Field access ─────────────────────────────────────────────────────

	private function read_field( $post, $field, $draft = array() ) {
		switch ( $field ) {
			case 'title':
				// The search title, not the page's name; see seo_title_key().
				return SMSEO_Content_Source::seo_title_key() ? SMSEO_Content_Source::get_seo_title( $post->ID ) : $post->post_title;

			case 'outbound_link':
			case 'internal_links':
				/*
				 * The "current value" of an internal link is the paragraph it
				 * goes in, normalised the same way the backend normalised it
				 * when it hashed it.
				 *
				 * Returning '' when the paragraph is no longer in the post is
				 * the point: the hash then cannot match, and the apply refuses
				 * with content_changed rather than linking a phrase in some
				 * other paragraph that happens to contain it.
				 */
				return SMSEO_Content_Source::get_paragraph_text(
					$post,
					isset( $draft['before_value'] ) ? (string) $draft['before_value'] : ''
				);
			case 'excerpt':
				return $post->post_excerpt;
			case 'meta_description':
				return SMSEO_Content_Source::get_meta_description( $post->ID );
			case 'h1':
			case 'intro':
				return SMSEO_Content_Source::get_block_text( $post, $field );
			case 'h1_demote':
				/*
				 * The headings to demote that really are main headings in the
				 * post content, in the draft's own wording. Equal to the
				 * draft's after_value — and so to its hash — exactly when every
				 * one of them is still there; any that are missing (edited
				 * away, or rendered by the theme) make the apply refuse.
				 */
				$present = array_map( array( 'SMSEO_Content_Source', 'normalize_text' ), SMSEO_Content_Source::content_h1_texts( $post ) );
				$targets = $this->demote_targets( $draft );
				return implode(
					"\n",
					array_values(
						array_filter(
							$targets,
							function ( $t ) use ( $present ) {
								return in_array( SMSEO_Content_Source::normalize_text( $t ), $present, true );
							}
						)
					)
				);
			default:
				return '';
		}
	}

	/**
	 * Guard 2, shared by Apply and the drafts list so the two can never disagree.
	 *
	 * The hash is over what the crawler saw on the rendered page, so a value
	 * that differs only in how WordPress renders it (dashes, quotes, entities)
	 * is the same value.
	 */
	private function snapshot_matches( $field, $draft, $current ) {
		$before = isset( $draft['before_value'] ) ? (string) $draft['before_value'] : '';
		// No custom search title stored: the SEO plugin's template produced what
		// the crawler saw, and there is no hand-written title to overwrite.
		if ( 'title' === $field && '' === trim( (string) $current ) && SMSEO_Content_Source::seo_title_key() ) {
			return true;
		}
		// The same for a description: with none stored, what the crawler saw
		// came from the SEO plugin's template (Yoast's %%excerpt%% on products,
		// say), and every description suggestion for such a page was refused
		// as "content changed" and thrown away as stale.
		if ( 'meta_description' === $field && '' === trim( (string) $current ) && SMSEO_Content_Source::detect_seo_plugin() ) {
			return true;
		}
		// No description on the page and none stored: the same nothing.
		if ( 'meta_description' === $field && '' === trim( (string) $current ) && '' === trim( $before ) ) {
			return true;
		}
		return empty( $draft['before_hash'] )
			|| hash( 'sha256', (string) $current ) === $draft['before_hash']
			|| ( 'h1_demote' !== $field && '' !== $before
				&& SMSEO_Content_Source::normalize_text( $current ) === SMSEO_Content_Source::normalize_text( $before ) );
	}

	/**
	 * Whether the page already says what the suggestion proposes (an earlier
	 * Apply, or the same text written by hand). Nothing is left to do.
	 *
	 * @param array $draft A draft from /plugin/apply/drafts.
	 */
	public function already_done( $draft ) {
		$field = (string) ( $draft['field'] ?? '' );
		if ( ! in_array( $field, array( 'title', 'meta_description', 'excerpt' ), true ) || empty( $draft['wp_post_id'] ) ) {
			return false;
		}
		$post  = get_post( (int) $draft['wp_post_id'] );
		$after = isset( $draft['after_value'] ) ? (string) $draft['after_value'] : '';
		if ( ! $post || '' === trim( $after ) ) {
			return false;
		}
		return SMSEO_Content_Source::normalize_text( $this->read_field( $post, $field, $draft ) ) === SMSEO_Content_Source::normalize_text( $after );
	}

	/**
	 * Whether Apply would refuse this suggestion because the post no longer
	 * reads the way the crawler saw it.
	 *
	 * Checked before a card is shown, with the same read and the same test
	 * Apply uses. Two reasons it happens: the page was edited after the audit,
	 * or the builder renders something the post content does not hold (Divi
	 * showing no H1 while the content has a heading). Image descriptions and
	 * extra headings have their own checks.
	 *
	 * @param array $draft A draft from /plugin/apply/drafts.
	 */
	public function is_stale( $draft ) {
		$field = (string) ( $draft['field'] ?? '' );
		if ( in_array( $field, array( 'alt_text', 'h1_demote', 'internal_links', 'outbound_link' ), true ) || empty( $draft['wp_post_id'] ) ) {
			return false;
		}
		if ( ! in_array( $field, self::WRITABLE_FIELDS, true ) ) {
			return false;
		}
		$post = get_post( (int) $draft['wp_post_id'] );
		if ( ! $post ) {
			return false;
		}
		$current = $this->read_field( $post, $field, $draft );
		// Not stale: Apply explains it (theme_owns_description), and a new
		// suggestion would meet the same theme.
		if ( $this->theme_owns_description( $field, $draft, $current ) ) {
			return false;
		}
		return ! $this->snapshot_matches( $field, $draft, $current );
	}

	/**
	 * Whether the description the crawler saw is the theme's, not anything a
	 * plugin stores: no SEO plugin, nothing stored by this one, and yet the
	 * page had a description.
	 */
	private function theme_owns_description( $field, $draft, $current ) {
		return 'meta_description' === $field
			&& '' === SMSEO_Content_Source::detect_seo_plugin()
			&& '' === trim( (string) $current )
			&& '' !== trim( (string) ( $draft['before_value'] ?? '' ) );
	}

	/**
	 * A suggestion written for text the page no longer has.
	 *
	 * Expired rather than rejected: a rejection is permanent for the issue, and
	 * this one is still wanted, against the page as it is now. The service queues
	 * a fresh suggestion, so the card does not sit there refusing every click.
	 */
	private function retire_stale( $draft_id ) {
		$this->api->post( '/plugin/apply/drafts/' . rawurlencode( (string) $draft_id ) . '/stale' );
	}

	/**
	 * Whether an image description suggestion has nothing left to do.
	 *
	 * @param array $draft A draft from /plugin/apply/drafts.
	 */
	public function alt_already_present( $draft ) {
		if ( 'alt_text' !== ( $draft['field'] ?? '' ) || empty( $draft['wp_post_id'] ) || empty( $draft['target']['src'] ) ) {
			return false;
		}
		$post = get_post( (int) $draft['wp_post_id'] );
		if ( ! $post ) {
			return false;
		}
		$current = SMSEO_Alt::current( $post, $draft['target'] );
		return null !== $current && '' !== trim( $current );
	}

	/**
	 * Why a suggestion cannot be applied from here, or '' when it can.
	 *
	 * Checked before the customer is shown a button that is bound to refuse. A
	 * page built with Divi or Elementor renders its headings from the builder,
	 * not from the post content, so a heading change written against the
	 * rendered page has nothing to write to.
	 *
	 * @param array $draft A draft from /plugin/apply/drafts.
	 */
	public function inapplicable_reason( $draft ) {
		if ( 'h1_demote' !== ( $draft['field'] ?? '' ) || empty( $draft['wp_post_id'] ) ) {
			return '';
		}
		$post = get_post( (int) $draft['wp_post_id'] );
		if ( ! $post ) {
			return '';
		}
		$targets = $this->demote_targets( $draft );
		$found   = array_filter( explode( "\n", (string) $this->read_field( $post, 'h1_demote', $draft ) ), 'strlen' );
		if ( $targets && count( $found ) === count( $targets ) ) {
			return '';
		}
		return __( 'These headings come from your theme or page builder, not from the page text, so this cannot be changed from here. Change them in the page builder.', 'studiometa-seo-audit-fix' );
	}

	/** @return string[] */
	private function demote_targets( $draft ) {
		$after = isset( $draft['after_value'] ) ? (string) $draft['after_value'] : '';
		return array_values( array_filter( array_map( 'trim', explode( "\n", $after ) ), 'strlen' ) );
	}

	/**
	 * Why an apply was refused, in terms the customer can check.
	 *
	 * "This page changed" was shown for every mismatch, including ones where
	 * nobody had touched the page — the suggestion had been written against a
	 * heading the theme renders, not one in the post. Saying what was expected
	 * and what was found makes both cases obvious.
	 */
	private function mismatch_message( $field, $draft, $current ) {
		$short = function ( $s ) {
			// Decoded: post content stores "&amp;", and the message is shown as text.
			$s = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' ) ) );
			return function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $s, 0, 80, '…' ) : substr( $s, 0, 80 );
		};

		if ( 'h1_demote' === $field ) {
			$found   = array_filter( explode( "\n", (string) $current ), 'strlen' );
			$missing = array_diff( $this->demote_targets( $draft ), $found );
			return sprintf(
				/* translators: %s: heading text(s) */
				__( 'Nothing was changed. "%s" is not a main heading in this page\'s content — it probably comes from your theme or page builder, or it was edited. This suggestion has been removed from the list.', 'studiometa-seo-audit-fix' ),
				$short( implode( '", "', $missing ) )
			);
		}

		$before = isset( $draft['before_value'] ) ? (string) $draft['before_value'] : '';
		if ( '' === trim( (string) $current ) ) {
			return __( 'Nothing was changed. This suggestion was written for text that is no longer on the page. A fresh suggestion will be written by the next audit.', 'studiometa-seo-audit-fix' );
		}
		return sprintf(
			/* translators: 1: text the suggestion was written for, 2: text on the page now */
			__( 'Nothing was changed. The suggestion was written for "%1$s", but the page now has "%2$s". A fresh suggestion will be written by the next audit.', 'studiometa-seo-audit-fix' ),
			$short( $before ),
			$short( $current )
		);
	}

	private function write_field( $post, $field, $value, $draft = array() ) {
		switch ( $field ) {
			case 'internal_links':
				return $this->write_internal_link( $post, $value, $draft );

			case 'outbound_link':
				return $this->write_internal_link( $post, $value, $draft, true );

			case 'title':
				// The search title only: writing post_title renamed the page in its
				// heading, menus and breadcrumbs.
				return SMSEO_Content_Source::set_seo_title( $post->ID, $value );

			case 'excerpt':
				return wp_update_post(
					wp_slash( array( 'ID' => $post->ID, 'post_excerpt' => $value ) ),
					true
				);

			case 'meta_description':
				/*
				 * Written through whichever SEO plugin owns the field. Writing
				 * to our own meta key instead would leave the customer's
				 * actual meta description untouched while the plugin reported
				 * success — the failure mode that makes a tool untrustworthy.
				 */
				return SMSEO_Content_Source::set_meta_description( $post->ID, $value );

			case 'h1':
				// No H1 in the content: the theme renders the post title as the
				// page's main heading, so changing the heading means changing
				// the title (read_field reported the title for the same reason).
				if ( ! SMSEO_Content_Source::content_h1_texts( $post ) ) {
					return wp_update_post(
						wp_slash( array( 'ID' => $post->ID, 'post_title' => $value ) ),
						true
					);
				}
				return SMSEO_Builders::save( $post, SMSEO_Content_Source::replace_block_text( $post, $field, $value ) );

			case 'h1_demote':
				return SMSEO_Builders::save( $post, SMSEO_Content_Source::demote_h1s( $post, $this->demote_targets( $draft ) ) );

			case 'intro':
				return SMSEO_Builders::save( $post, SMSEO_Content_Source::replace_block_text( $post, $field, $value ) );

			default:
				return new WP_Error( 'unsupported_field', __( 'Unsupported field.', 'studiometa-seo-audit-fix' ) );
		}
	}

	private function fail( $code, $message ) {
		return array( 'ok' => false, 'code' => $code, 'message' => $message, 'revision_id' => null );
	}
}
