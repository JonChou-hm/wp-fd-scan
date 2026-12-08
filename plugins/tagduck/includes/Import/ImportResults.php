<?php
/**
 * The results half of the Import screen: previews, edits and adding to the Media Library.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Api\ApiError;
use TagDuck\Options;
use TagDuck\Queue\Lock;
use TagDuck\Queue\Runtime;

defined( 'ABSPATH' ) || exit;

/**
 * Every operation checks that the import (and the photo) belongs to the user; another person's looks missing.
 * All TagDuck calls are made here, the API key never reaches the browser.
 *
 * - Thumbnail / preview: TagDuck's `/thumbnail` and `/file`, proxied. The preview is streamed to a temp file
 *   in the system temp directory (never to the uploads folder); whoever asks for it deletes it.
 * - Edit: `PATCH` of description and/or keywords only. The local copy and `edited` change only after TagDuck
 *   accepted the edit. File names are a WordPress-side decision and are never sent.
 * - Add: one photo per call. Downloads the processed file to a temp file, `media_handle_sideload()` with the
 *   final name, then alt/description (+ caption, + image keyword terms when their settings are on) and the "described by TagDuck" marker.
 *   Idempotent and locked per photo, so double clicks and parallel requests never duplicate the attachment.
 */
class ImportResults {

	/** Seconds after which a crashed add releases its per-photo lock. */
	public const LOCK_TTL = 300;

	public const MAX_DESCRIPTION = 2000;
	public const MAX_KEYWORDS    = 50;
	public const MAX_KEYWORD     = 50;

	/**
	 * Services.
	 *
	 * @var Runtime
	 */
	private Runtime $rt;

	/**
	 * Tables.
	 *
	 * @var ImportRepository
	 */
	private ImportRepository $repo;

	/**
	 * Import operations (ownership, errors, views).
	 *
	 * @var ImportService
	 */
	private ImportService $service;

	/**
	 * WordPress media functions.
	 *
	 * @var MediaWriter
	 */
	private MediaWriter $media;

	/**
	 * Builds the per-photo lock (tests).
	 *
	 * @var (callable(int):Lock)|null
	 */
	private $lock_factory;

	/**
	 * Constructor.
	 *
	 * @param Runtime|null              $rt           Services.
	 * @param ImportRepository|null     $repo         Tables.
	 * @param ImportService|null        $service      Import operations.
	 * @param MediaWriter|null          $media        Media functions.
	 * @param (callable(int):Lock)|null $lock_factory Per-photo lock factory.
	 */
	public function __construct( ?Runtime $rt = null, ?ImportRepository $repo = null, ?ImportService $service = null, ?MediaWriter $media = null, ?callable $lock_factory = null ) {
		$this->rt           = $rt ?? new Runtime();
		$this->repo         = $repo ?? new ImportRepository();
		$this->media        = $media ?? new MediaWriter();
		$this->service      = $service ?? new ImportService( $this->rt, $this->repo, null, $this->media );
		$this->lock_factory = $lock_factory;
	}

	/**
	 * The small preview of a finished (or moderation-rejected) photo.
	 *
	 * @param int $user_id   User.
	 * @param int $import_id Import id.
	 * @param int $item_id   Photo row id.
	 * @return array{bytes:string}|\WP_Error
	 */
	public function thumbnail( int $user_id, int $import_id, int $item_id ) {
		$ctx = $this->remote_context( $user_id, $import_id, $item_id, array( Status::ITEM_DONE, Status::ITEM_MODERATION ) );
		if ( $ctx instanceof \WP_Error ) {
			return $ctx;
		}
		$result = $ctx['client']->get_thumbnail( $ctx['import']['remote_job_id'], $ctx['item']['remote_image_id'] );
		if ( $result instanceof ApiError ) {
			return $this->fail( $import_id, $result );
		}
		$this->service->note_rate_limit( $result->rate_limit );

		return array( 'bytes' => $result->body );
	}

	/**
	 * The large preview: the processed file, downloaded to a temp file. The caller serves and DELETES the file
	 * (`MediaWriter::delete_temp()`); on every error here it is already gone.
	 *
	 * @param int $user_id   User.
	 * @param int $import_id Import id.
	 * @param int $item_id   Photo row id.
	 * @return array{path:string}|\WP_Error
	 */
	public function preview( int $user_id, int $import_id, int $item_id ) {
		$ctx = $this->remote_context( $user_id, $import_id, $item_id, array( Status::ITEM_DONE ) );
		if ( $ctx instanceof \WP_Error ) {
			return $ctx;
		}
		$tmp = $this->media->temp_file();
		if ( '' === $tmp ) {
			return $this->service->error( 'temp_unavailable', 500, __( "The photo can't be prepared on this server right now.", 'tagduck' ) );
		}
		$ok = false;
		try {
			$result = $ctx['client']->download_file( $ctx['import']['remote_job_id'], $ctx['item']['remote_image_id'], $tmp );
			if ( $result instanceof ApiError ) {
				return $this->fail( $import_id, $result );
			}
			$this->service->note_rate_limit( $result->rate_limit );
			$ok = true;

			return array( 'path' => $tmp );
		} finally {
			if ( ! $ok ) {
				$this->media->delete_temp( $tmp );
			}
		}
	}

	/**
	 * Edits the description and/or the keywords of a finished photo. TagDuck re-embeds them into the file; a
	 * `reembed_failed` answer (502) means "send the same request again". Nothing changes locally unless TagDuck
	 * accepted the edit. File names are never sent.
	 *
	 * @param int   $user_id     User.
	 * @param int   $import_id   Import id.
	 * @param int   $item_id     Photo row id.
	 * @param mixed $description New description (null = unchanged).
	 * @param mixed $keywords    New keyword list (null = unchanged).
	 * @return array<string,mixed>|\WP_Error `{ item }`.
	 */
	public function update( int $user_id, int $import_id, int $item_id, $description, $keywords ) {
		if ( null === $description && null === $keywords ) {
			return $this->service->invalid( 'description' );
		}
		$body   = array();
		$fields = array();
		if ( null !== $description ) {
			if ( ! is_string( $description ) ) {
				return $this->service->invalid( 'description' );
			}
			$text = trim( sanitize_text_field( $description ) );
			if ( '' === $text || mb_strlen( $text ) > self::MAX_DESCRIPTION ) {
				return $this->service->invalid( 'description' );
			}
			$body['description']   = $text;
			$fields['description'] = $text;
		}
		if ( null !== $keywords ) {
			$list = $this->clean_keywords( $keywords );
			if ( null === $list ) {
				return $this->service->invalid( 'keywords' );
			}
			$body['keywords']   = $list;
			$fields['keywords'] = $list;
		}

		$ctx = $this->remote_context( $user_id, $import_id, $item_id, array( Status::ITEM_DONE ) );
		if ( $ctx instanceof \WP_Error ) {
			return $ctx;
		}
		$already = $this->service->error( 'already_added', 409, __( 'This photo is already in the Media Library. Edit it there.', 'tagduck' ) );
		if ( null !== $ctx['item']['attachment_id'] ) {
			return $already;
		}

		// Same per-photo lock as add(): an edit must not run while the photo is being added.
		$lock = $this->lock( $item_id );
		if ( ! $lock->acquire( $this->rt->now() ) ) {
			return $this->service->error( 'add_in_progress', 409, __( 'This photo is being added right now.', 'tagduck' ) );
		}
		try {
			// An add may have finished while this request waited.
			$item = $this->find_item( $import_id, $item_id );
			if ( null === $item ) {
				return $this->service->error( 'item_not_found', 404, __( 'This photo does not exist any more.', 'tagduck' ) );
			}
			if ( $this->existing_attachment( $item ) > 0 ) {
				return $already;
			}
			$result = $ctx['client']->update_image( $ctx['import']['remote_job_id'], $ctx['item']['remote_image_id'], $body );
			if ( $result instanceof ApiError ) {
				return $this->fail( $import_id, $result );
			}
			$this->service->note_rate_limit( $result->rate_limit );
			$fields['edited'] = true;
			$this->repo->update_item( $item_id, $fields );

			return array( 'item' => $this->item_view( $import_id, $item_id ) );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Removes a photo from the screen for good: a failed or rejected one, or a processed one the user does not
	 * want in the Media Library. Only the local row is hidden (status `dismissed`, which also stops a later poll
	 * from bringing it back); TagDuck is not called and a processed photo's quota is NOT given back. A photo that
	 * is already in the Media Library cannot be removed here. Removing it again is not an error.
	 *
	 * @param int $user_id   User.
	 * @param int $import_id Import id.
	 * @param int $item_id   Photo row id.
	 * @return array<string,mixed>|\WP_Error `{ dismissed: true }`.
	 */
	public function dismiss_item( int $user_id, int $import_id, int $item_id ) {
		$import = $this->service->owned( $user_id, $import_id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		$item = $this->find_item( $import_id, $item_id );
		if ( null === $item ) {
			return $this->service->error( 'item_not_found', 404, __( 'This photo does not exist any more.', 'tagduck' ) );
		}
		if ( Status::ITEM_DISMISSED !== $item['status'] ) {
			if ( ! in_array( $item['status'], array( Status::ITEM_ERROR, Status::ITEM_MODERATION, Status::ITEM_DONE ), true ) ) {
				return $this->service->error( 'item_not_removable', 409, __( 'Only photos that are ready or failed can be removed.', 'tagduck' ) );
			}
			if ( Status::ITEM_DONE === $item['status'] && $this->existing_attachment( $item ) > 0 ) {
				return $this->service->error( 'item_not_removable', 409, __( 'This photo is already in the Media Library.', 'tagduck' ) );
			}
			$this->repo->update_item( $item_id, array( 'status' => Status::ITEM_DISMISSED ) );
		}

		return array( 'dismissed' => true );
	}

	/**
	 * Adds one processed photo to the Media Library.
	 *
	 * @param int   $user_id      User.
	 * @param int   $import_id    Import id.
	 * @param int   $item_id      Photo row id.
	 * @param mixed $raw_filename File name chosen on the screen (null/'' = the stored one).
	 * @return array<string,mixed>|\WP_Error `{ item, attachment: { id, filename, editUrl, libraryUrl } }`.
	 */
	public function add( int $user_id, int $import_id, int $item_id, $raw_filename = null ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return $this->service->error( 'forbidden', 403, __( 'You are not allowed to upload files.', 'tagduck' ) );
		}
		$import = $this->service->owned( $user_id, $import_id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		$item = $this->find_item( $import_id, $item_id );
		if ( null === $item ) {
			return $this->service->error( 'item_not_found', 404, __( 'This photo does not exist any more.', 'tagduck' ) );
		}
		if ( null !== $raw_filename && ! is_string( $raw_filename ) ) {
			return $this->service->invalid( 'filename' );
		}

		// Already added (or half-added by a request that died): hand back the same attachment.
		$half     = null === $item['attachment_id'];
		$existing = $this->existing_attachment( $item );
		if ( $existing > 0 ) {
			return $this->resume( $import_id, $item, $existing, $half );
		}

		$reason = $this->not_addable( $import, $item );
		if ( null !== $reason ) {
			return $reason;
		}
		$client = $this->service->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}
		$wait = $this->pacing_wait();
		if ( $wait > 0 ) {
			return $this->rate_limited( $wait );
		}

		$lock = $this->lock( $item_id );
		if ( ! $lock->acquire( $this->rt->now() ) ) {
			return $this->service->error( 'add_in_progress', 409, __( 'This photo is being added right now.', 'tagduck' ) );
		}
		$tmp = '';
		try {
			// A parallel request may have finished while this one waited for the lock.
			$item = $this->find_item( $import_id, $item_id );
			if ( null === $item ) {
				return $this->service->error( 'item_not_found', 404, __( 'This photo does not exist any more.', 'tagduck' ) );
			}
			$half     = null === $item['attachment_id'];
			$existing = $this->existing_attachment( $item );
			if ( $existing > 0 ) {
				return $this->resume( $import_id, $item, $existing, $half );
			}
			// Removed (dismissed) while this request waited for the lock: do not bring it back.
			if ( Status::ITEM_DONE !== $item['status'] ) {
				return $this->service->error( 'item_not_found', 404, __( 'This photo does not exist any more.', 'tagduck' ) );
			}

			// The name is saved only after the sideload worked, so a failed add leaves the stored name alone.
			$name = $this->final_name( $import_id, $item, is_string( $raw_filename ) ? $raw_filename : '' );

			$tmp = $this->media->temp_file();
			if ( '' === $tmp ) {
				return $this->service->error( 'temp_unavailable', 500, __( "The photo can't be prepared on this server right now.", 'tagduck' ) );
			}
			$result = $client->download_file( $import['remote_job_id'], $item['remote_image_id'], $tmp );
			if ( $result instanceof ApiError ) {
				return $this->fail( $import_id, $result );
			}
			$this->service->note_rate_limit( $result->rate_limit );

			$description = $item['description'];
			$data        = array(
				'post_title'   => wp_slash( (string) pathinfo( $name, PATHINFO_FILENAME ) ),
				'post_content' => wp_slash( $description ),
				// Without this WordPress would copy the IPTC caption TagDuck embedded into the caption field.
				'post_excerpt' => $this->media->caption_enabled() ? wp_slash( $description ) : '',
				'post_author'  => $user_id,
			);
			$id          = $this->media->sideload( $tmp, $name, $data );
			if ( $id instanceof \WP_Error ) {
				return $this->service->error(
					'add_failed',
					500,
					__( 'The photo could not be added to the Media Library.', 'tagduck' ),
					array( 'reason' => (string) $id->get_error_code() )
				);
			}
			$id = (int) $id;
			// First thing after the sideload: a later failure can still find this attachment.
			$this->media->tag_item( $id, $item_id );
			$failed = $this->finish_attachment( $id, $item );
			if ( null !== $failed ) {
				return $failed;
			}
			$now = $this->rt->now();

			$real = $this->media->file_name( $id );
			$this->repo->update_item(
				$item_id,
				array(
					'attachment_id'  => $id,
					'added_at'       => $now,
					'final_filename' => '' !== $real ? $real : $name,
				)
			);

			return $this->added( $import_id, $item_id, $id );
		} finally {
			$this->media->delete_temp( $tmp );
			$lock->release();
		}
	}

	/**
	 * Hands back an attachment that already exists. When the photo row did not know it yet (a request died after
	 * the sideload), the steps that follow the sideload are run again; they are all idempotent.
	 *
	 * @param int                 $import_id Import id.
	 * @param array<string,mixed> $item      ItemRow as read before the attachment was linked.
	 * @param int                 $id        Attachment ID.
	 * @param bool                $half      Whether the add was half-finished.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function resume( int $import_id, array $item, int $id, bool $half ) {
		if ( $half ) {
			$failed = $this->finish_attachment( $id, $item );
			if ( null !== $failed ) {
				// Unlink again so the next request finds the attachment by its meta and finishes the job.
				$this->repo->update_item(
					$item['id'],
					array(
						'attachment_id' => null,
						'added_at'      => null,
					)
				);

				return $failed;
			}
		}

		return $this->added( $import_id, $item['id'], $id );
	}

	/**
	 * The steps after the sideload: alt text, keyword terms, the "added" marks. Safe to run more than once.
	 *
	 * @param int                 $id   Attachment ID.
	 * @param array<string,mixed> $item ItemRow.
	 * @return \WP_Error|null Error when the keywords could not be written.
	 */
	private function finish_attachment( int $id, array $item ) {
		$description = $item['description'];
		if ( '' !== $description ) {
			$this->media->set_alt( $id, $description );
		}
		// The keywords (as edited on the Review tab) become "Image keywords" terms, unless the setting is off.
		if ( array() !== $item['keywords'] && $this->media->keywords_enabled() && ! $this->media->add_keywords( $id, $item['keywords'] ) ) {
			return $this->service->error(
				'add_failed',
				500,
				__( 'The photo could not be added to the Media Library.', 'tagduck' ),
				array( 'reason' => 'keywords' )
			);
		}
		// What TagDuck wrote and when: the Added list reads these, not the (purged after 30 days) import rows.
		$now = $this->rt->now();
		$this->media->mark_added( $id, $description, $now );
		$this->rt->attachments->set_accepted_without_previous( $id, $now );
		if ( '' !== $description ) {
			// Only the alt text is written on Add: the description is not compared.
			$this->rt->attachments->set_written( $id, $description, null );
		}

		return null;
	}

	/**
	 * The name a photo gets: the typed name, else the stored one, `.jpg` forced, made unique inside the import
	 * (`-1`, `-2`, ...). Rows with a lower id keep their name; added rows keep theirs whatever their id.
	 *
	 * @param int                 $import_id Import id.
	 * @param array<string,mixed> $item      ItemRow.
	 * @param string              $typed     Name from the screen ('' = none).
	 * @return string
	 */
	private function final_name( int $import_id, array $item, string $typed ): string {
		$stored = '' !== $item['final_filename'] ? $item['final_filename'] : $item['original_name'];
		$name   = FileNames::normalize( '' !== trim( $typed ) ? $typed : $stored );
		$taken  = array();
		foreach ( $this->repo->items( $import_id ) as $other ) {
			if ( $other['id'] === $item['id'] ) {
				continue;
			}
			if ( null !== $other['attachment_id'] ) {
				$taken[] = $other['final_filename'];
			} elseif ( Status::ITEM_DONE === $other['status'] && $other['id'] < $item['id'] ) {
				$taken[] = FileNames::normalize( '' !== $other['final_filename'] ? $other['final_filename'] : $other['original_name'] );
			}
		}

		return FileNames::dedupe( $name, $taken );
	}

	/**
	 * The attachment of a photo, if it exists: the stored id, or the one found by meta (then it is saved).
	 *
	 * @param array<string,mixed> $item ItemRow.
	 * @return int Attachment ID (0 = none).
	 */
	private function existing_attachment( array $item ): int {
		if ( null !== $item['attachment_id'] ) {
			if ( $this->media->exists( $item['attachment_id'] ) ) {
				return $item['attachment_id'];
			}
			// The person deleted the attachment since: the photo can be added again while TagDuck still has it.
			$this->repo->update_item(
				$item['id'],
				array(
					'attachment_id' => null,
					'added_at'      => null,
				)
			);
		}
		$found = $this->media->find_by_item( $item['id'] );
		if ( $found > 0 ) {
			$this->repo->update_item(
				$item['id'],
				array(
					'attachment_id'  => $found,
					'added_at'       => $this->rt->now(),
					'final_filename' => '' !== $this->media->file_name( $found ) ? $this->media->file_name( $found ) : $item['final_filename'],
				)
			);
		}

		return $found;
	}

	/**
	 * Why a photo cannot be added (null = it can).
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @param array<string,mixed> $item   ItemRow.
	 * @return \WP_Error|null
	 */
	private function not_addable( array $import, array $item ): ?\WP_Error {
		if ( Status::EXPIRED === $this->service->view_state( $import ) ) {
			$this->service->mark_expired( $import['id'] );

			return $this->expired();
		}

		return $this->status_error( $item, array( Status::ITEM_DONE ) );
	}

	/**
	 * The response for an already added photo.
	 *
	 * @param int $import_id    Import id.
	 * @param int $item_id      Photo row id.
	 * @param int $attachment_id Attachment ID.
	 * @return array<string,mixed>
	 */
	private function added( int $import_id, int $item_id, int $attachment_id ): array {
		$item = $this->item_view( $import_id, $item_id );

		return array(
			'item'       => $item,
			'attachment' => array(
				'id'         => $attachment_id,
				'filename'   => $item['finalFilename'],
				'editUrl'    => admin_url( 'post.php?post=' . $attachment_id . '&action=edit' ),
				'libraryUrl' => admin_url( 'upload.php?item=' . $attachment_id ),
			),
		);
	}

	/**
	 * Photo view after a change.
	 *
	 * @param int $import_id Import id.
	 * @param int $item_id   Photo row id.
	 * @return array<string,mixed>
	 */
	private function item_view( int $import_id, int $item_id ): array {
		$item   = $this->find_item( $import_id, $item_id );
		$import = $this->repo->find( $import_id );

		return $this->service->item_view(
			(array) $item,
			null !== $import && Status::EXPIRED === $this->service->view_state( $import )
		);
	}

	/**
	 * Everything an operation that calls TagDuck needs: the owned import and photo, a usable client, and no
	 * pending rate-limit pause. Expired imports and photos that are not ready fail here without any call.
	 *
	 * @param int      $user_id   User.
	 * @param int      $import_id Import id.
	 * @param int      $item_id   Photo row id.
	 * @param string[] $allowed   Photo statuses the operation works on.
	 * @return array{import:array<string,mixed>,item:array<string,mixed>,client:\TagDuck\Api\Client}|\WP_Error
	 */
	private function remote_context( int $user_id, int $import_id, int $item_id, array $allowed ) {
		$import = $this->service->owned( $user_id, $import_id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		$item = $this->find_item( $import_id, $item_id );
		if ( null === $item ) {
			return $this->service->error( 'item_not_found', 404, __( 'This photo does not exist any more.', 'tagduck' ) );
		}
		if ( Status::EXPIRED === $this->service->view_state( $import ) ) {
			$this->service->mark_expired( $import_id );

			return $this->expired();
		}
		$problem = $this->status_error( $item, $allowed );
		if ( null !== $problem ) {
			return $problem;
		}
		$client = $this->service->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}
		$wait = $this->pacing_wait();
		if ( $wait > 0 ) {
			return $this->rate_limited( $wait );
		}

		return array(
			'import' => $import,
			'item'   => $item,
			'client' => $client,
		);
	}

	/**
	 * Error for a photo whose status does not allow the operation (null = fine).
	 *
	 * @param array<string,mixed> $item    ItemRow.
	 * @param string[]            $allowed Allowed statuses.
	 * @return \WP_Error|null
	 */
	private function status_error( array $item, array $allowed ): ?\WP_Error {
		if ( in_array( $item['status'], $allowed, true ) && '' !== $item['remote_image_id'] ) {
			return null;
		}
		switch ( $item['status'] ) {
			case Status::ITEM_MODERATION:
				return $this->service->error( 'item_rejected', 422, __( "This photo was rejected by TagDuck's content check and cannot be used.", 'tagduck' ), array( 'reason' => $item['error_code'] ) );
			case Status::ITEM_ERROR:
				return $this->service->error( 'item_failed', 422, __( 'This photo could not be processed.', 'tagduck' ), array( 'reason' => $item['error_code'] ) );
			case Status::ITEM_CANCELED:
				return $this->service->error( 'item_canceled', 409, __( 'This photo was canceled.', 'tagduck' ) );
		}

		return $this->service->error( 'image_not_ready', 409, __( 'This photo is not ready yet.', 'tagduck' ) );
	}

	/**
	 * Maps an API error; "TagDuck no longer has the job" marks the import expired.
	 *
	 * @param int      $import_id Import id.
	 * @param ApiError $error     Error.
	 * @return \WP_Error
	 */
	private function fail( int $import_id, ApiError $error ): \WP_Error {
		if ( in_array( $error->code, array( 'job_expired', 'job_not_found' ), true ) || 410 === $error->status ) {
			\TagDuck\Api\ErrorPolicy::apply_side_effects( $error );
			$this->service->mark_expired( $import_id );

			return $this->expired();
		}

		return $this->service->from_api( $error );
	}

	/**
	 * "Past TagDuck's retention" error.
	 *
	 * @return \WP_Error
	 */
	private function expired(): \WP_Error {
		return $this->service->error( 'import_expired', 410, __( 'TagDuck no longer has these photos. Upload them again.', 'tagduck' ) );
	}

	/**
	 * 429 while a pause asked for by TagDuck's rate-limit headers is running (no call is made).
	 *
	 * @param int $seconds Seconds left.
	 * @return \WP_Error
	 */
	private function rate_limited( int $seconds ): \WP_Error {
		return $this->service->error( 'rate_limited', 429, __( 'TagDuck asks you to slow down. Try again in a moment.', 'tagduck' ), array( 'retryAfter' => $seconds ) );
	}

	/**
	 * Seconds left of a rate-limit pause.
	 *
	 * @return int
	 */
	private function pacing_wait(): int {
		return max( 0, (int) get_transient( Options::RATE_WAIT ) - $this->rt->now() );
	}

	/**
	 * One photo of an import.
	 *
	 * @param int $import_id Import id.
	 * @param int $item_id   Photo row id.
	 * @return array<string,mixed>|null
	 */
	private function find_item( int $import_id, int $item_id ): ?array {
		foreach ( $this->repo->items( $import_id ) as $item ) {
			if ( $item['id'] === $item_id ) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Validates keywords: strings, 1-50 characters, at most 50 of them.
	 *
	 * @param mixed $raw Raw value.
	 * @return list<string>|null Null when invalid.
	 */
	private function clean_keywords( $raw ): ?array {
		if ( ! is_array( $raw ) || count( $raw ) > self::MAX_KEYWORDS ) {
			return null;
		}
		$out = array();
		foreach ( $raw as $keyword ) {
			if ( ! is_string( $keyword ) ) {
				return null;
			}
			$keyword = trim( sanitize_text_field( $keyword ) );
			if ( '' === $keyword || mb_strlen( $keyword ) > self::MAX_KEYWORD ) {
				return null;
			}
			$out[] = $keyword;
		}

		return $out;
	}

	/**
	 * The per-photo lock.
	 *
	 * @param int $item_id Photo row id.
	 * @return Lock
	 */
	private function lock( int $item_id ): Lock {
		return null !== $this->lock_factory ? ( $this->lock_factory )( $item_id ) : new Lock( 'tagduck_add_lock_' . $item_id, self::LOCK_TTL );
	}
}
