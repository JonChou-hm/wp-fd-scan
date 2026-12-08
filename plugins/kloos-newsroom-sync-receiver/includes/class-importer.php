<?php
/**
 * Post import (create / update / delete), idempotent by (source site, central post ID).
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Applies a validated payload to the local site.
 *
 * Identity: a local post is found ONLY through the pair (`_knsrcv_source_site`, `_knsrcv_post_id`) stored in
 * post meta, never through title or slug. Local post, attachment and term IDs never leave this site.
 *
 * Content is written with wp_insert_post()/wp_update_post() with KSES forced on (SPEC §27), so the result is the
 * same whichever user, if any, is current when the request arrives.
 */
final class Importer {

	public const META_SITE         = '_knsrcv_source_site';
	public const META_POST_ID      = '_knsrcv_post_id';
	public const META_SOURCE_URL   = '_knsrcv_source_url';
	public const META_IMPORTED_AT  = '_knsrcv_imported_at';
	public const META_UPDATED_AT   = '_knsrcv_updated_at';
	public const META_MEDIA_ID     = '_knsrcv_featured_media_id';
	public const META_AUTHOR_NAME  = '_knsrcv_original_author';
	public const META_FIELD_HASHES = '_knsrcv_field_hashes';

	/**
	 * Fields whose local edits are tracked for the "central_controlled" update policy.
	 */
	private const TRACKED_FIELDS = array( 'post_title', 'post_content', 'post_excerpt' );

	/**
	 * Processes a validated payload.
	 *
	 * @param array<string, mixed> $payload Output of Payload::validate().
	 * @return array<string, mixed>|WP_Error Response data (see build_response()) or an error.
	 */
	public static function import( array $payload ) {
		$site    = (string) $payload['source']['site_id'];
		$central = (int) $payload['post']['central_post_id'];
		$lock    = $site . '|' . $central;

		/**
		 * Filters how many seconds a request waits for a concurrent import of the same post to finish.
		 *
		 * @param int $seconds Seconds (default 10).
		 */
		$wait = (int) apply_filters( 'knsrcv_lock_wait_seconds', 10 );

		if ( ! Lock::acquire( $lock, max( 0, $wait ) ) ) {
			return new WP_Error(
				'INTERNAL_ERROR',
				__( 'Another import of this post is still running. Retry later.', 'kloos-newsroom-sync-receiver' ),
				array( 'status' => 503 )
			);
		}

		/**
		 * Fires when an import starts (true) and when it ends (false). A Publisher installed on the same site uses it
		 * to avoid distributing posts that were just imported.
		 *
		 * @param bool $importing Whether an import is in progress.
		 */
		do_action( 'knsrcv_importing', true );

		try {
			if ( 'delete' === $payload['operation'] ) {
				return self::delete( $site, $central );
			}

			return self::upsert( $payload, $site, $central );
		} finally {
			do_action( 'knsrcv_importing', false );
			Lock::release( $lock );
		}
	}

	/**
	 * Finds the local post for a central post.
	 *
	 * @param string $site    Source site ID.
	 * @param int    $central Central post ID.
	 * @return int Local post ID, 0 when the post was never imported.
	 */
	public static function find_local_post( string $site, int $central ): int {
		$ids = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// get_posts() already defaults suppress_filters to true (unlike WP_Query) — left implicit, since an
				// explicit 'suppress_filters' => true is flagged by WordPress.org's Plugin Check as prohibited.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- This pair IS the identity of an imported post.
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => self::META_SITE,
						'value' => $site,
					),
					array(
						'key'   => self::META_POST_ID,
						'value' => $central,
						'type'  => 'NUMERIC',
					),
				),
			)
		);

		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Creates or updates the local post.
	 *
	 * @param array<string, mixed> $payload Validated payload.
	 * @param string               $site    Source site ID.
	 * @param int                  $central Central post ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function upsert( array $payload, string $site, int $central ) {
		$post      = $payload['post'];
		$existing  = self::find_local_post( $site, $central );
		$is_update = $existing > 0;

		$warnings = $payload['warnings'];
		$codes    = array();
		$notices  = array();

		$postarr = array( 'post_type' => 'post' );

		if ( $is_update ) {
			$postarr['ID'] = $existing;
			$postarr       = array_merge( $postarr, self::updatable_fields( $existing, $post, $notices ) );
		} else {
			$postarr['post_title']   = $post['title'];
			$postarr['post_content'] = $post['content'];
			$postarr['post_excerpt'] = $post['excerpt'] ?? '';
			$postarr['post_status']  = Settings::get( 'test_mode' ) ? 'draft' : (string) Settings::get( 'import_status' );
			$postarr['post_author']  = self::author_id( $notices );
		}

		if ( isset( $post['slug'] ) && ( ! $is_update || Settings::get( 'keep_central_slug' ) ) ) {
			$postarr['post_name'] = $post['slug'];
		}

		if ( isset( $post['date'] ) && Settings::get( 'use_central_date' ) ) {
			$postarr['post_date']     = $post['date']['local'];
			$postarr['post_date_gmt'] = $post['date']['gmt'];
			$postarr['edit_date']     = true;
		}

		$post_id = self::write_post( $postarr, $is_update );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		self::store_identity( $post_id, $site, $central, $post, $is_update );

		$details = array(
			'category'       => 'unchanged',
			'featured_image' => 'none',
			'seo_provider'   => null,
		);

		if ( ! $is_update || null !== $payload['category'] ) {
			$details['category'] = self::apply_category( $post_id, $payload['category'], $notices, $warnings, $codes );
		}

		if ( null !== $payload['featured_image'] ) {
			$details['featured_image'] = self::apply_featured_image( $post_id, $payload['featured_image'], $site, $warnings, $codes );
		}

		$details['seo_provider'] = self::apply_seo( $post_id, $payload['seo'], $post['source_url'] ?? null, $notices, $warnings, $codes );

		self::store_field_hashes( $post_id );

		return array(
			'success'         => true,
			'operation'       => $is_update ? 'updated' : 'created',
			'central_post_id' => $central,
			'local_post_id'   => $post_id,
			'local_post_url'  => self::public_url( $post_id ),
			'message'         => $is_update ? 'Post updated successfully' : 'Post imported successfully',
			'status'          => get_post_status( $post_id ),
			'warnings'        => array_values( array_unique( $warnings ) ),
			'warning_codes'   => array_values( array_unique( $codes ) ),
			'notices'         => array_values( array_unique( $notices ) ),
			'details'         => $details,
		);
	}

	/**
	 * Address of the local article, reported to the Publisher for its distribution report. Drafts have no public
	 * address, so the plain permalink (?p=ID) is returned and the "status" field tells the Publisher it is not public.
	 *
	 * @param int $post_id Local post ID.
	 * @return string
	 */
	private static function public_url( int $post_id ): string {
		$url = get_permalink( $post_id );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Handles the "delete" operation. Local posts are only touched when the administrator enabled it (SPEC §23),
	 * and then they are moved to the trash, not destroyed.
	 *
	 * @param string $site    Source site ID.
	 * @param int    $central Central post ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function delete( string $site, int $central ) {
		$local = self::find_local_post( $site, $central );

		$response = array(
			'success'         => true,
			'central_post_id' => $central,
			'local_post_id'   => $local,
			'warnings'        => array(),
			'warning_codes'   => array(),
			'notices'         => array(),
		);

		if ( 0 === $local ) {
			return array_merge(
				$response,
				array(
					'operation' => 'skipped',
					'message'   => 'No local post exists for this central post',
				)
			);
		}

		if ( ! Settings::get( 'delete_on_central_delete' ) ) {
			return array_merge(
				$response,
				array(
					'operation' => 'skipped',
					'message'   => 'Deleting local posts is disabled; the local post was left untouched',
				)
			);
		}

		if ( 'trash' !== get_post_status( $local ) && ! wp_trash_post( $local ) ) {
			return new WP_Error( 'POST_IMPORT_FAILED', __( 'Could not move the local post to the trash.', 'kloos-newsroom-sync-receiver' ), array( 'status' => 500 ) );
		}

		return array_merge(
			$response,
			array(
				'operation' => 'deleted',
				'message'   => 'Local post moved to the trash',
			)
		);
	}

	/**
	 * Fields to write on update, honouring the update policy (SPEC §72).
	 *
	 * "all": every field present in the payload is written.
	 * "central_controlled": a title/content/excerpt the local editors changed since the last import is kept.
	 * Fields that are absent from the payload are never touched in either mode.
	 *
	 * @param int                  $post_id Local post ID.
	 * @param array<string, mixed> $post    Payload post block.
	 * @param string[]             $notices Notices, appended to.
	 * @return array<string, string>
	 */
	private static function updatable_fields( int $post_id, array $post, array &$notices ): array {
		$fields = array(
			'post_title'   => $post['title'],
			'post_content' => $post['content'],
		);

		if ( array_key_exists( 'excerpt', $post ) ) {
			$fields['post_excerpt'] = $post['excerpt'];
		}

		if ( 'central_controlled' !== Settings::get( 'update_policy' ) ) {
			return $fields;
		}

		$current = get_post( $post_id );
		$hashes  = get_post_meta( $post_id, self::META_FIELD_HASHES, true );
		$hashes  = is_array( $hashes ) ? $hashes : array();

		foreach ( array_keys( $fields ) as $field ) {
			if ( $current && isset( $hashes[ $field ] ) && md5( (string) $current->$field ) !== $hashes[ $field ] ) {
				unset( $fields[ $field ] );
				$notices[] = sprintf(
					/* translators: %s: post field name such as post_content. */
					__( 'Field "%s" was edited locally and was kept.', 'kloos-newsroom-sync-receiver' ),
					$field
				);
			}
		}

		return $fields;
	}

	/**
	 * Runs wp_insert_post()/wp_update_post() with slashed data and KSES enforced.
	 *
	 * @param array<string, mixed> $postarr   Unslashed post data.
	 * @param bool                 $is_update Whether this is an update.
	 * @return int|WP_Error Post ID.
	 */
	private static function write_post( array $postarr, bool $is_update ) {
		kses_init_filters();

		try {
			// WordPress expects slashed input and unslashes it; without wp_slash() backslashes in content (block JSON, code) are lost.
			$slashed = wp_slash( $postarr );
			$result  = $is_update ? wp_update_post( $slashed, true ) : wp_insert_post( $slashed, true );
		} finally {
			// Restore the KSES state that matches the current user.
			kses_init();
		}

		if ( is_wp_error( $result ) || ! is_int( $result ) || $result <= 0 ) {
			global $wpdb;

			return new WP_Error(
				'' !== $wpdb->last_error ? 'DATABASE_ERROR' : 'POST_IMPORT_FAILED',
				__( 'WordPress could not save the post.', 'kloos-newsroom-sync-receiver' ),
				array( 'status' => 500 )
			);
		}

		return $result;
	}

	/**
	 * Stores the central/local relation and bookkeeping timestamps.
	 *
	 * @param int                  $post_id   Local post ID.
	 * @param string               $site      Source site ID.
	 * @param int                  $central   Central post ID.
	 * @param array<string, mixed> $post      Payload post block.
	 * @param bool                 $is_update Whether the post already existed.
	 * @return void
	 */
	private static function store_identity( int $post_id, string $site, int $central, array $post, bool $is_update ): void {
		update_post_meta( $post_id, self::META_SITE, $site );
		update_post_meta( $post_id, self::META_POST_ID, $central );
		update_post_meta( $post_id, self::META_UPDATED_AT, Utils::now_gmt() );

		if ( ! $is_update ) {
			update_post_meta( $post_id, self::META_IMPORTED_AT, Utils::now_gmt() );
		}

		if ( isset( $post['source_url'] ) ) {
			update_post_meta( $post_id, self::META_SOURCE_URL, wp_slash( $post['source_url'] ) );
		}

		if ( isset( $post['author_name'] ) && '' !== $post['author_name'] ) {
			update_post_meta( $post_id, self::META_AUTHOR_NAME, wp_slash( $post['author_name'] ) );
		}
	}

	/**
	 * Remembers what the post looks like right after an import, to detect later local edits.
	 *
	 * @param int $post_id Local post ID.
	 * @return void
	 */
	private static function store_field_hashes( int $post_id ): void {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		$hashes = array();

		foreach ( self::TRACKED_FIELDS as $field ) {
			$hashes[ $field ] = md5( (string) $post->$field );
		}

		update_post_meta( $post_id, self::META_FIELD_HASHES, $hashes );
	}

	/**
	 * Local author for new posts: the configured user, else the first administrator.
	 *
	 * @param string[] $notices Notices, appended to.
	 * @return int User ID (0 if no user could be found).
	 */
	private static function author_id( array &$notices ): int {
		$configured = (int) Settings::get( 'default_author' );

		if ( $configured > 0 && get_userdata( $configured ) ) {
			return $configured;
		}

		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			)
		);

		$notices[] = __( 'Default imported author is not configured or no longer exists; an administrator was used.', 'kloos-newsroom-sync-receiver' );

		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Resolves and assigns the category. Never fails the import.
	 *
	 * @param int                       $post_id  Local post ID.
	 * @param array<string, mixed>|null $category Payload category.
	 * @param string[]                  $notices  Informational messages, appended to.
	 * @param string[]                  $warnings Partial-failure messages, appended to.
	 * @param string[]                  $codes    Warning codes, appended to.
	 * @return string Resolution method.
	 */
	private static function apply_category( int $post_id, ?array $category, array &$notices, array &$warnings, array &$codes ): string {
		try {
			if ( null !== $category ) {
				Categories::remember_central( $category['slug'], $category['name'] );
			}

			$resolved = Categories::resolve( $category );

			if ( $resolved['term_id'] > 0 ) {
				wp_set_post_categories( $post_id, array( $resolved['term_id'] ) );
				$notices = array_merge( $notices, $resolved['warnings'] );
			} elseif ( null !== $category ) {
				// A category was sent but nothing could be assigned: worth flagging.
				$warnings = array_merge( $warnings, $resolved['warnings'] );
				$codes[]  = 'CATEGORY_ERROR';
			} else {
				// Nothing was sent, so the WordPress default category is the expected outcome.
				$notices = array_merge( $notices, $resolved['warnings'] );
			}

			return $resolved['method'];
		} catch ( \Throwable $e ) {
			$warnings[] = __( 'Category could not be assigned.', 'kloos-newsroom-sync-receiver' );
			$codes[]    = 'CATEGORY_ERROR';

			return 'error';
		}
	}

	/**
	 * Imports and sets the featured image. Never fails the import.
	 *
	 * @param int                  $post_id  Local post ID.
	 * @param array<string, mixed> $image    Payload image.
	 * @param string               $site     Source site ID.
	 * @param string[]             $warnings Partial-failure messages, appended to.
	 * @param string[]             $codes    Warning codes, appended to.
	 * @return string imported|reused|failed
	 */
	private static function apply_featured_image( int $post_id, array $image, string $site, array &$warnings, array &$codes ): string {
		try {
			$post   = get_post( $post_id );
			$result = Media::import_featured( $image, $site, $post ? (int) $post->post_author : 0 );

			if ( is_wp_error( $result ) ) {
				$warnings[] = 'IMAGE_TOO_LARGE' === $result->get_error_code()
					? __( 'Featured image exceeds the maximum size and was skipped.', 'kloos-newsroom-sync-receiver' )
					: __( 'Featured image could not be imported.', 'kloos-newsroom-sync-receiver' );
				$codes[]    = $result->get_error_code();

				return 'failed';
			}

			set_post_thumbnail( $post_id, $result['attachment_id'] );
			update_post_meta( $post_id, self::META_MEDIA_ID, (int) $image['id'] );

			return $result['reused'] ? 'reused' : 'imported';
		} catch ( \Throwable $e ) {
			$warnings[] = __( 'Featured image could not be imported.', 'kloos-newsroom-sync-receiver' );
			$codes[]    = 'IMAGE_IMPORT_FAILED';

			return 'failed';
		}
	}

	/**
	 * Applies SEO fields. Never fails the import.
	 *
	 * @param int                  $post_id    Local post ID.
	 * @param array<string, mixed> $seo        Payload SEO block.
	 * @param string|null          $source_url Central permalink.
	 * @param string[]             $notices    Informational messages, appended to.
	 * @param string[]             $warnings   Partial-failure messages, appended to.
	 * @param string[]             $codes      Warning codes, appended to.
	 * @return string|null Provider that was written, if any.
	 */
	private static function apply_seo( int $post_id, array $seo, ?string $source_url, array &$notices, array &$warnings, array &$codes ): ?string {
		try {
			$result  = Seo::apply( $post_id, $seo, $source_url );
			$notices = array_merge( $notices, $result['warnings'] );

			return $result['provider'];
		} catch ( \Throwable $e ) {
			$warnings[] = __( 'SEO fields could not be applied.', 'kloos-newsroom-sync-receiver' );
			$codes[]    = 'SEO_ERROR';

			return null;
		}
	}
}
