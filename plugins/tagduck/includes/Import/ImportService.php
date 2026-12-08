<?php
/**
 * The Import screen's operations: create, register photos, upload tokens, submit, cancel, dismiss.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Api\ApiError;
use TagDuck\Api\Client;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Limits;
use TagDuck\Queue\Messages;
use TagDuck\Queue\Gates;
use TagDuck\Queue\Runtime;
use TagDuck\Queue\Worker;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * Photos never pass through this server: the browser uploads them straight to TagDuck with a short-lived
 * token. PHP creates the remote `full` job (the API key stays here), registers the photos locally before the
 * upload (their row id is the `clientRef`), issues tokens, submits the job and later follows it with ImportPoller.
 * Every operation checks that the import belongs to the user. Failures are `WP_Error`s with a `status`.
 */
class ImportService {

	public const MAX_FILE_BYTES = 25 * 1024 * 1024;
	public const MAX_FILES      = 100;

	/** File extensions TagDuck accepts => MIME type (HEIC/AVIF often have no MIME in the browser). */
	public const TYPES = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'heic' => 'image/heic',
		'avif' => 'image/avif',
	);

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
	 * Remembered settings.
	 *
	 * @var Prefs
	 */
	private Prefs $prefs;

	/**
	 * WordPress media functions (image URLs of added photos).
	 *
	 * @var MediaWriter
	 */
	private MediaWriter $media;

	/**
	 * Constructor.
	 *
	 * @param Runtime|null          $rt    Services.
	 * @param ImportRepository|null $repo  Tables.
	 * @param Prefs|null            $prefs Remembered settings.
	 * @param MediaWriter|null      $media Media functions (attachment image URLs).
	 */
	public function __construct( ?Runtime $rt = null, ?ImportRepository $repo = null, ?Prefs $prefs = null, ?MediaWriter $media = null ) {
		$this->rt    = $rt ?? new Runtime();
		$this->repo  = $repo ?? new ImportRepository();
		$this->prefs = $prefs ?? new Prefs();
		$this->media = $media ?? new MediaWriter();
	}

	/**
	 * What this account can do on the Import screen (from the cached `/me`).
	 *
	 * @param bool $refresh Ask TagDuck again when nothing usable is cached.
	 * @return array{plan:string,available:?int,planBatchLimit:?int,perImageContext:bool,contextMax:int,perImageMax:int,monthly:?int,credits:?int,licensing:bool,maxFileBytes:int,maxFiles:int,known:bool}
	 */
	public function capabilities( bool $refresh = true ): array {
		$cached = $this->rt->tester->cached();
		// A cached answer without the `features` block (older cache) cannot say what the plan allows: ask again.
		$usable = null !== $cached && ! empty( $cached['ok'] ) && isset( $cached['data']['features'] ) && is_array( $cached['data']['features'] );
		if ( ! $usable && $refresh ) {
			// A failure of the last few seconds is reused: the API is not asked again while it is failing.
			$cached = $this->rt->tester->recent_failure() ?? $this->rt->tester->test();
		}
		$data = ( null !== $cached && ! empty( $cached['ok'] ) && isset( $cached['data'] ) && is_array( $cached['data'] ) ) ? $cached['data'] : array();
		$plan = isset( $data['plan'] ) && is_string( $data['plan'] ) ? strtolower( $data['plan'] ) : '';
		$feat = isset( $data['features'] ) && is_array( $data['features'] ) ? $data['features'] : array();

		return array(
			'plan'            => $plan,
			'available'       => isset( $data['available'] ) && is_numeric( $data['available'] ) ? (int) $data['available'] : null,
			'planBatchLimit'  => isset( $data['planBatchLimit'] ) && is_numeric( $data['planBatchLimit'] ) ? (int) $data['planBatchLimit'] : null,
			'perImageContext' => ! empty( $feat['perImageContext'] ),
			'contextMax'      => Limits::normalize( $data['limits'] ?? null )['contextMaxLength'],
			'perImageMax'     => Limits::normalize( $data['limits'] ?? null )['perImageContextMaxLength'],
			'monthly'         => isset( $data['monthlyQuotaRemaining'] ) && is_numeric( $data['monthlyQuotaRemaining'] ) ? (int) $data['monthlyQuotaRemaining'] : null,
			'credits'         => isset( $data['creditBalance'] ) && is_numeric( $data['creditBalance'] ) ? (int) $data['creditBalance'] : null,
			// Licensing info is an Agency feature; a wrong guess is caught by TagDuck's 403 feature_not_in_plan.
			'licensing'       => 'agency' === $plan,
			'maxFileBytes'    => self::MAX_FILE_BYTES,
			'maxFiles'        => null !== ( $data['planBatchLimit'] ?? null ) && is_numeric( $data['planBatchLimit'] ) ? min( self::MAX_FILES, max( 1, (int) $data['planBatchLimit'] ) ) : self::MAX_FILES,
			'known'           => array() !== $data,
		);
	}

	/**
	 * Creates an import: remote job + local rows. Nothing is uploaded yet.
	 *
	 * @param int   $user_id      Owner.
	 * @param mixed $raw_settings Settings from the browser.
	 * @param mixed $raw_files    Photos the person picked: `[ { name, size, mime, note } ]`.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function create( int $user_id, $raw_settings, $raw_files ) {
		$closed = $this->closed();
		if ( null !== $closed ) {
			return $closed;
		}
		if ( UploadUrl::admin_host_differs() ) {
			return $this->error( 'direct_upload_unavailable', 409, __( "Direct upload isn't available for this site setup: WordPress admin and the site address are on different hosts, so TagDuck cannot confirm the upload comes from your site.", 'tagduck' ) );
		}
		$caps     = $this->capabilities();
		$settings = SettingsMapper::normalize( $raw_settings, array( 'licensing' => $caps['licensing'] ) );
		if ( '' !== $settings['error'] ) {
			return $this->invalid( $settings['error'] );
		}
		$files = $this->files( $raw_files, $caps );
		if ( $files instanceof \WP_Error ) {
			return $files;
		}
		if ( null !== $caps['available'] && count( $files ) > $caps['available'] ) {
			return $this->error(
				'insufficient_quota',
				402,
				__( "You don't have enough images left for this import.", 'tagduck' ),
				array(
					'available' => $caps['available'],
					'requested' => count( $files ),
				)
			);
		}

		$client = $this->rt->client();
		if ( null === $client ) {
			return $this->closed() ?? $this->error( 'not_connected', 409, __( 'TagDuck is not connected.', 'tagduck' ) );
		}
		$uuid   = str_replace( '-', '', (string) wp_generate_uuid4() );
		$result = $client->create_job( SettingsMapper::job_body( $settings['settings'] ), $uuid );
		if ( $result instanceof ApiError ) {
			return $this->from_api( $result );
		}
		$remote = isset( $result->data['id'] ) && is_string( $result->data['id'] ) ? $result->data['id'] : '';
		if ( '' === $remote ) {
			return $this->error( 'unreachable', 502, __( 'TagDuck sent an unreadable answer. Try again.', 'tagduck' ) );
		}
		$this->note_rate_limit( $result->rate_limit );

		$import_id = $this->repo->create( $user_id, $uuid, $remote, $settings['settings'], count( $files ), $this->rt->now() );
		if ( $import_id < 1 ) {
			$this->abandon( $remote );
			return $this->error( 'database_error', 500, __( 'The import could not be saved on your site.', 'tagduck' ) );
		}
		$item_ids = $this->repo->add_items( $import_id, $files );
		if ( count( $item_ids ) !== count( $files ) || in_array( 0, $item_ids, true ) ) {
			// A photo without a row id has no clientRef: roll the whole import back.
			$this->abandon( $remote );
			$this->repo->delete( $import_id );
			return $this->error( 'database_error', 500, __( 'The import could not be saved on your site.', 'tagduck' ) );
		}
		$this->prefs->save( $user_id, $settings['settings'] );

		Timing::event(
			'import_created',
			array(
				'import'     => $import_id,
				'remote_job' => $remote,
				'count'      => count( $files ),
			)
		);
		$limits = isset( $result->data['limits'] ) && is_array( $result->data['limits'] ) ? $result->data['limits'] : array();

		return array(
			'import' => $this->view( (array) $this->repo->find( $import_id ) ),
			'items'  => array_map(
				static fn( int $id, array $file ): array => array(
					'id'   => $id,
					'name' => $file['name'],
				),
				$item_ids,
				$files
			),
			'limits' => array(
				'maxFiles'     => isset( $limits['maxImages'] ) && is_numeric( $limits['maxImages'] ) ? (int) $limits['maxImages'] : $caps['maxFiles'],
				'maxFileBytes' => isset( $limits['maxFileBytes'] ) && is_numeric( $limits['maxFileBytes'] ) ? (int) $limits['maxFileBytes'] : self::MAX_FILE_BYTES,
			),
		);
	}

	/**
	 * A fresh upload token for a draft import.
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function token( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		if ( Status::DRAFT !== $import['status'] ) {
			return $this->error( 'already_submitted', 409, __( 'This import was already sent to processing.', 'tagduck' ) );
		}
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}
		$result = $client->issue_upload_token( $import['remote_job_id'] );
		if ( $result instanceof ApiError ) {
			return $this->from_api( $result );
		}
		$this->note_rate_limit( $result->rate_limit );
		$url   = UploadUrl::validate( $result->data['uploadUrl'] ?? null, $import['remote_job_id'] );
		$token = isset( $result->data['token'] ) && is_string( $result->data['token'] ) ? $result->data['token'] : '';
		if ( null === $url || '' === $token ) {
			return $this->error( 'upload_tokens_unavailable', 503, __( "TagDuck can't take uploads from the browser right now. Try again later.", 'tagduck' ) );
		}
		$this->repo->update( $id, array( 'last_activity_at' => $this->rt->now() ) );

		return array(
			'token'     => $token,
			'expiresAt' => isset( $result->data['expiresAt'] ) && is_string( $result->data['expiresAt'] ) ? $result->data['expiresAt'] : '',
			'uploadUrl' => $url,
		);
	}

	/**
	 * The browser finished uploading some photos.
	 *
	 * @param int   $user_id User.
	 * @param int   $id      Import id.
	 * @param mixed $raw     `[ { id, imageId } ]` (item id = clientRef).
	 * @return array<string,mixed>|\WP_Error
	 */
	public function mark_uploaded( int $user_id, int $id, $raw ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		if ( Status::DRAFT !== $import['status'] || ! is_array( $raw ) ) {
			return $this->invalid( 'items' );
		}
		$items = array();
		foreach ( $this->repo->items( $id ) as $item ) {
			$items[ $item['id'] ] = $item;
		}
		$uploaded_ids = array();
		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['id'] ) || ! is_numeric( $entry['id'] ) || ! isset( $items[ (int) $entry['id'] ] ) ) {
				return $this->invalid( 'items' );
			}
			$image_id = isset( $entry['imageId'] ) && is_string( $entry['imageId'] ) ? sanitize_text_field( $entry['imageId'] ) : '';
			$this->repo->update_item(
				(int) $entry['id'],
				array(
					'status'          => Status::ITEM_UPLOADED,
					'remote_image_id' => mb_substr( $image_id, 0, 64 ),
					'error_code'      => '',
					'error_message'   => '',
				)
			);
			$uploaded_ids[] = (int) $entry['id'];
		}
		Timing::event(
			'import_uploaded',
			array(
				'import' => $id,
				'items'  => $uploaded_ids,
			)
		);

		return $this->touch( $id );
	}

	/**
	 * "The tab is still open": keeps the import from looking interrupted.
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function heartbeat( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}

		return $this->touch( $id );
	}

	/**
	 * Compares the local photo rows with what TagDuck really holds (a photo can have arrived while the tab died
	 * before it said so) and returns the import with its photos.
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function reconcile( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		if ( Status::DRAFT !== $import['status'] ) {
			return $this->detail( $user_id, $id );
		}
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}
		$result = $client->get_job( $import['remote_job_id'] );
		if ( $result instanceof ApiError ) {
			return $this->from_api( $result );
		}
		$this->note_rate_limit( $result->rate_limit );
		$remote = array();
		foreach ( isset( $result->data['images'] ) && is_array( $result->data['images'] ) ? $result->data['images'] : array() as $image ) {
			if ( is_array( $image ) && isset( $image['clientRef'], $image['id'] ) ) {
				$remote[ (string) $image['clientRef'] ] = (string) $image['id'];
			}
		}
		foreach ( $this->repo->items( $id ) as $item ) {
			if ( isset( $remote[ (string) $item['id'] ] ) ) {
				$this->repo->update_item(
					$item['id'],
					array(
						'status'          => Status::ITEM_UPLOADED,
						'remote_image_id' => $remote[ (string) $item['id'] ],
					)
				);
			} elseif ( Status::ITEM_UPLOADED === $item['status'] ) {
				$this->repo->update_item( $item['id'], array( 'status' => Status::ITEM_REGISTERED ) );
			}
		}
		$this->touch( $id );

		return $this->detail( $user_id, $id );
	}

	/**
	 * Sends the import to processing. Photos that never arrived are left out (they are marked skipped).
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function submit( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		if ( Status::PROCESSING === $import['status'] ) {
			return $this->detail( $user_id, $id );
		}
		if ( Status::DRAFT !== $import['status'] ) {
			return $this->error( 'not_submittable', 409, __( 'This import cannot be sent to processing any more.', 'tagduck' ) );
		}
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}
		Timing::event(
			'user_submit',
			array(
				'import' => $id,
				'reason' => 'import',
			)
		);
		$result = $client->submit_job( $import['remote_job_id'] );
		if ( $result instanceof ApiError ) {
			if ( 'upload_incomplete' === $result->code ) {
				$this->reconcile( $user_id, $id );
			}
			if ( 'insufficient_quota' === $result->code ) {
				$this->repo->update( $id, array( 'last_error' => 'insufficient_quota' ) );
				$this->rt->tester->clear_cache();
			}
			return $this->from_api( $result );
		}
		$this->note_rate_limit( $result->rate_limit );

		$now = $this->rt->now();
		// The first look follows the server's own pacing (3 s right after submit when the key is quiet).
		$first = ImportPoller::first_poll_delay( $result->data );
		foreach ( $this->repo->items( $id ) as $item ) {
			if ( Status::ITEM_UPLOADED === $item['status'] ) {
				$this->repo->update_item( $item['id'], array( 'status' => Status::ITEM_PENDING ) );
			} elseif ( Status::ITEM_REGISTERED === $item['status'] ) {
				$this->repo->update_item(
					$item['id'],
					array(
						'status'     => Status::ITEM_CANCELED,
						'error_code' => 'not_uploaded',
					)
				);
			}
		}
		$this->repo->update(
			$id,
			array(
				'status'           => Status::PROCESSING,
				'submitted_at'     => $now,
				'last_activity_at' => $now,
				'last_progress_at' => $now,
				'next_poll_at'     => $now + $first,
				'last_error'       => '',
				'failures'         => 0,
			)
		);
		$this->rt->tester->clear_cache();
		Timing::event(
			'import_submitted',
			array(
				'import'     => $id,
				'remote_job' => $import['remote_job_id'],
			)
		);
		$this->rt->scheduler->replace( $now + $first, ImportPoller::HOOK, array( $id ) );

		return $this->detail( $user_id, $id );
	}

	/**
	 * Cancels an import (unprocessed photos are skipped at TagDuck and cost nothing).
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function cancel( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		if ( in_array( $import['status'], Status::open(), true ) ) {
			// TagDuck must really stop first: a failed remote cancel leaves the import as it was (it may still be charged).
			$failed = $this->cancel_remote( $import['remote_job_id'] );
			if ( null !== $failed ) {
				return $failed;
			}
			$this->rt->scheduler->unschedule_all( ImportPoller::HOOK, array( $id ) );
			foreach ( $this->repo->items( $id ) as $item ) {
				if ( ! in_array( $item['status'], array( Status::ITEM_DONE, Status::ITEM_ERROR, Status::ITEM_MODERATION, Status::ITEM_DISMISSED ), true ) ) {
					$this->repo->update_item( $item['id'], array( 'status' => Status::ITEM_CANCELED ) );
				}
			}
			$this->repo->update(
				$id,
				array(
					'status'       => Status::CANCELED,
					'next_poll_at' => null,
				)
			);
			$this->rt->tester->clear_cache();
		}

		return $this->detail( $user_id, $id );
	}

	/**
	 * Removes an import from the list (open ones are canceled at TagDuck first so the slot is freed).
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,bool>|\WP_Error
	 */
	public function dismiss( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		if ( in_array( $import['status'], Status::open(), true ) && '' !== $import['remote_job_id'] && null !== $this->cancel_remote( $import['remote_job_id'] ) ) {
			// The import leaves the list anyway; the remote cancel is retried in the background (the queue's action).
			$this->rt->scheduler->schedule_single( $this->rt->now(), Worker::HOOK_CANCEL, array( $import['remote_job_id'], 0 ), true );
		}
		$this->rt->scheduler->unschedule_all( ImportPoller::HOOK, array( $id ) );
		$this->repo->delete( $id );

		return array( 'dismissed' => true );
	}

	/**
	 * One import with its photos.
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function detail( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		$this->ensure_polling( $import );
		$expired = Status::EXPIRED === $this->view_state( $import );
		$view    = $this->view( $import );
		if ( Timing::enabled() ) {
			Timing::event(
				'rest_import_detail',
				array(
					'import' => $id,
					'status' => $view['status'],
					'counts' => $view['counts'],
				)
			);
		}

		return array(
			'import' => $view,
			'items'  => array_map(
				fn( array $item ): array => $this->item_view( $item, $expired ),
				$this->visible_items( $id )
			),
		);
	}

	/**
	 * Live poll while the person watches the import: asks TagDuck when the stored state is older than
	 * `pollAfterSeconds` (ImportPoller::refresh() applies the guards: stale check, rate limit, lock) and
	 * returns the same payload as detail().
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function refresh( int $user_id, int $id ) {
		$import = $this->owned( $user_id, $id );
		if ( $import instanceof \WP_Error ) {
			return $import;
		}
		( new ImportPoller( $this->rt, $this->repo ) )->refresh( $id );

		return $this->detail( $user_id, $id );
	}

	/**
	 * The user's imports (newest first), each with counts.
	 *
	 * @param int $user_id User.
	 * @return list<array<string,mixed>>
	 */
	public function list_for( int $user_id ): array {
		( new ImportRetention( $this->rt, $this->repo ) )->purge_if_due();
		$out = array();
		foreach ( $this->repo->for_user( $user_id ) as $import ) {
			$this->ensure_polling( $import );
			$out[] = $this->view( $import );
		}

		return $out;
	}

	/**
	 * Display state: uploading | interrupted | processing | done | partial_error | canceled | expired | failed.
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return string
	 */
	public function view_state( array $import ): string {
		$now = $this->rt->now();
		if ( $this->expires_at( $import ) <= $now && Status::CANCELED !== $import['status'] ) {
			return Status::EXPIRED;
		}
		if ( Status::DRAFT === $import['status'] ) {
			return ( $now - $import['last_activity_at'] ) > Status::INTERRUPTED_AFTER ? 'interrupted' : 'uploading';
		}

		return (string) $import['status'];
	}

	/**
	 * Whether TagDuck has (by the local estimate) deleted the import's files, canceled imports included.
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return bool
	 */
	public function files_gone( array $import ): bool {
		return $this->expires_at( $import ) <= $this->rt->now();
	}

	/**
	 * When TagDuck deletes the job: seven days after the last activity (a conservative local estimate).
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return int
	 */
	public function expires_at( array $import ): int {
		$base = Status::DRAFT === $import['status']
			? (int) $import['last_activity_at']
			: max( (int) ( $import['submitted_at'] ?? 0 ), (int) $import['created_at'] );

		return $base + Status::RETENTION_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Row for the browser (counts, never the remote job id).
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return array<string,mixed>
	 */
	public function view( array $import ): array {
		$counts = array(
			'total'      => 0,
			'uploaded'   => 0,
			'pending'    => 0,
			'processing' => 0,
			'done'       => 0,
			'error'      => 0,
			'canceled'   => 0,
			'added'      => 0,
		);
		foreach ( $this->visible_items( (int) $import['id'] ) as $item ) {
			++$counts['total'];
			if ( null !== $item['attachment_id'] ) {
				++$counts['added'];
			}
			switch ( $item['status'] ) {
				case Status::ITEM_UPLOADED:
					++$counts['uploaded'];
					break;
				case Status::ITEM_PENDING:
					++$counts['pending'];
					++$counts['uploaded'];
					break;
				case Status::ITEM_PROCESSING:
					++$counts['processing'];
					++$counts['uploaded'];
					break;
				case Status::ITEM_DONE:
					++$counts['done'];
					++$counts['uploaded'];
					break;
				case Status::ITEM_ERROR:
				case Status::ITEM_MODERATION:
					++$counts['error'];
					++$counts['uploaded'];
					break;
				case Status::ITEM_CANCELED:
					++$counts['canceled'];
					break;
			}
		}

		return array(
			'id'           => (int) $import['id'],
			'state'        => $this->view_state( $import ),
			'status'       => $import['status'],
			'counts'       => $counts,
			'createdAt'    => (int) $import['created_at'],
			// Ready-made strings in the site's timezone and formats (the browser never formats dates).
			'createdLabel' => TimeLabels::label( (int) $import['created_at'] ),
			'createdDate'  => TimeLabels::date( (int) $import['created_at'] ),
			'createdTime'  => TimeLabels::time( (int) $import['created_at'] ),
			'expiresLabel' => TimeLabels::label( $this->expires_at( $import ) ),
			'submittedAt'  => $import['submitted_at'],
			'lastProgress' => $import['last_progress_at'],
			'expiresAt'    => $this->expires_at( $import ),
			'lastError'    => $import['last_error'],
			'settings'     => $import['settings'],
		);
	}

	/**
	 * Row of a photo for the browser. Never exposes the remote job or image id.
	 *
	 * `state` is what the screen shows: `added` (in the Media Library), `expired` (finished but not added and the
	 * import is past its retention), else the photo's own status. `finalFilename` is the name the file will get
	 * (after adding: the real name WordPress gave it).
	 *
	 * @param array<string,mixed> $item           ItemRow.
	 * @param bool                $import_expired Whether the import is past TagDuck's retention.
	 * @return array<string,mixed>
	 */
	public function item_view( array $item, bool $import_expired = false ): array {
		$added = null !== $item['attachment_id'];
		$state = $item['status'];
		if ( $added ) {
			$state = 'added';
		} elseif ( $import_expired && Status::ITEM_DONE === $item['status'] ) {
			$state = 'expired';
		}
		$final = $item['final_filename'];
		if ( '' === $final && Status::ITEM_DONE === $item['status'] ) {
			$final = FileNames::from_original( $item['original_name'] );
		}

		$attachment_id = $added ? (int) $item['attachment_id'] : 0;

		return array(
			'id'              => $item['id'],
			'name'            => $item['original_name'],
			'size'            => $item['size'],
			'status'          => $item['status'],
			'state'           => $state,
			'stage'           => self::stage( $item['status'], $added, $import_expired ),
			'errorCode'       => $item['error_code'],
			'errorMessage'    => $item['error_message'],
			'finalFilename'   => $final,
			'description'     => $item['description'],
			'keywords'        => $item['keywords'],
			'latitude'        => $item['latitude'],
			'longitude'       => $item['longitude'],
			'edited'          => $item['edited'],
			// A thumbnail can be requested for finished and moderation-rejected photos that TagDuck still holds.
			'hasThumbnail'    => ! $added && ! $import_expired && '' !== $item['remote_image_id'] && in_array( $item['status'], array( Status::ITEM_DONE, Status::ITEM_MODERATION ), true ),
			'addable'         => ! $added && ! $import_expired && Status::ITEM_DONE === $item['status'],
			'attachmentId'    => $item['attachment_id'],
			// Added photos are shown from the WordPress attachment ("large", else the full file), never from TagDuck.
			'attachmentUrl'   => $added ? $this->media->image_url( $attachment_id, 'large' ) : '',
			'attachmentThumb' => $added ? $this->media->image_url( $attachment_id, 'thumbnail' ) : '',
			'addedAt'         => $item['added_at'],
			'editUrl'         => $added ? admin_url( 'post.php?post=' . (int) $item['attachment_id'] . '&action=edit' ) : '',
			'libraryUrl'      => $added ? admin_url( 'upload.php?item=' . (int) $item['attachment_id'] ) : '',
		);
	}

	/**
	 * The one lifecycle stage of a photo, derived from its row (the screen never works it out itself):
	 * `waiting` (not uploaded yet), `uploaded` (at TagDuck, not started: "queued" once the import is submitted),
	 * `processing`, `processed` (ready, not added), `added` (in the Media Library), `error` (failed or rejected),
	 * `skipped` (canceled), `expired` (ready but TagDuck no longer holds the file).
	 *
	 * @param string $status         Item status.
	 * @param bool   $added          Whether an attachment exists.
	 * @param bool   $import_expired Whether the import is past TagDuck's retention.
	 * @return string
	 */
	public static function stage( string $status, bool $added, bool $import_expired ): string {
		if ( $added ) {
			return 'added';
		}
		switch ( $status ) {
			case Status::ITEM_REGISTERED:
				return 'waiting';
			case Status::ITEM_UPLOADED:
			case Status::ITEM_PENDING:
				return 'uploaded';
			case Status::ITEM_PROCESSING:
				return 'processing';
			case Status::ITEM_DONE:
				return $import_expired ? 'expired' : 'processed';
			case Status::ITEM_ERROR:
			case Status::ITEM_MODERATION:
				return 'error';
			default:
				return 'skipped';
		}
	}

	/**
	 * Marks an import as expired (TagDuck no longer holds its files); photos that were not added show as
	 * `expired`, added ones stay added.
	 *
	 * @param int $id Import id.
	 * @return void
	 */
	public function mark_expired( int $id ): void {
		$import = $this->repo->find( $id );
		if ( null === $import || Status::CANCELED === $import['status'] ) {
			return;
		}
		$this->rt->scheduler->unschedule_all( ImportPoller::HOOK, array( $id ) );
		$this->repo->update(
			$id,
			array(
				'status'       => Status::EXPIRED,
				'last_error'   => 'job_expired',
				'next_poll_at' => null,
			)
		);
	}

	/**
	 * Makes sure an import TagDuck is working on has a scheduled poll (a lost action must not strand it).
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return void
	 */
	private function ensure_polling( array $import ): void {
		if ( Status::PROCESSING === $import['status'] && ! $this->rt->scheduler->has_pending( ImportPoller::HOOK, array( (int) $import['id'] ) ) && ! $this->rt->scheduler->has_in_progress( ImportPoller::HOOK, array( (int) $import['id'] ) ) ) {
			$this->rt->scheduler->ensure( $this->rt->now(), ImportPoller::HOOK, array( (int) $import['id'] ) );
		}
	}

	/**
	 * The photos the screen shows: everything except photos the user removed.
	 *
	 * @param int $id Import id.
	 * @return list<array<string,mixed>>
	 */
	private function visible_items( int $id ): array {
		return array_values(
			array_filter(
				$this->repo->items( $id ),
				static fn( array $item ): bool => Status::ITEM_DISMISSED !== $item['status']
			)
		);
	}

	/**
	 * Records activity and returns the import view.
	 *
	 * @param int $id Import id.
	 * @return array<string,mixed>
	 */
	private function touch( int $id ): array {
		$items    = $this->repo->items( $id );
		$uploaded = 0;
		foreach ( $items as $item ) {
			if ( in_array( $item['status'], array( Status::ITEM_UPLOADED, Status::ITEM_PENDING, Status::ITEM_PROCESSING, Status::ITEM_DONE ), true ) ) {
				++$uploaded;
			}
		}
		$this->repo->update(
			$id,
			array(
				'uploaded_count'   => $uploaded,
				'last_activity_at' => $this->rt->now(),
			)
		);

		return array(
			'import' => $this->view( (array) $this->repo->find( $id ) ),
		);
	}

	/**
	 * The import if it exists and belongs to the user, else a 404 (another person's import looks like a missing one).
	 *
	 * @param int $user_id User.
	 * @param int $id      Import id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function owned( int $user_id, int $id ) {
		$import = $id > 0 ? $this->repo->find( $id ) : null;
		if ( null === $import || (int) $import['user_id'] !== $user_id ) {
			return $this->error( 'import_not_found', 404, __( 'This import does not exist any more.', 'tagduck' ) );
		}

		return $import;
	}

	/**
	 * Validates the photo list.
	 *
	 * @param mixed               $raw  Raw list.
	 * @param array<string,mixed> $caps capabilities().
	 * @return list<array{name:string,size:int,mime:string,note:string}>|\WP_Error
	 */
	private function files( $raw, array $caps ) {
		if ( ! is_array( $raw ) || array() === $raw ) {
			return $this->invalid( 'files' );
		}
		if ( count( $raw ) > $caps['maxFiles'] ) {
			return $this->error( 'batch_limit_exceeded', 422, __( 'Your plan allows fewer photos in one import.', 'tagduck' ), array( 'limit' => $caps['maxFiles'] ) );
		}
		$out = array();
		foreach ( array_values( $raw ) as $file ) {
			if ( ! is_array( $file ) ) {
				return $this->invalid( 'files' );
			}
			$name = isset( $file['name'] ) && is_string( $file['name'] ) ? mb_substr( trim( sanitize_text_field( wp_basename( $file['name'] ) ) ), 0, 255 ) : '';
			$size = isset( $file['size'] ) && is_numeric( $file['size'] ) ? (int) $file['size'] : 0;
			$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( '' === $name || $size < 1 || $size > self::MAX_FILE_BYTES || ! isset( self::TYPES[ $ext ] ) ) {
				return $this->invalid( 'files' );
			}
			$note = SettingsMapper::note( $file['note'] ?? null, $caps['perImageContext'] );
			if ( null === $note ) {
				return $this->error( 'feature_not_in_plan', 403, __( 'Custom context for single photos is available on the Pro and Agency plans.', 'tagduck' ) );
			}
			$out[] = array(
				'name' => $name,
				'size' => $size,
				'mime' => self::TYPES[ $ext ],
				'note' => $note,
			);
		}

		return $out;
	}

	/**
	 * The API client, or the reason there is none.
	 *
	 * @return Client|\WP_Error
	 */
	public function client() {
		$closed = $this->closed();
		if ( null !== $closed ) {
			return $closed;
		}
		$client = $this->rt->client();

		return $client ?? $this->error( 'not_connected', 409, __( 'TagDuck is not connected.', 'tagduck' ) );
	}

	/**
	 * An error when the global gates are closed (no key, rejected key, unsupported plugin version).
	 *
	 * @return \WP_Error|null
	 */
	public function closed(): ?\WP_Error {
		if ( '' === $this->rt->gates->closed_reason() ) {
			return null;
		}
		if ( Gates::NOT_CONNECTED === $this->rt->gates->closed_reason() ) {
			return $this->error( 'not_connected', 409, __( 'TagDuck is not connected.', 'tagduck' ) );
		}

		return $this->error(
			'tagduck_unavailable',
			409,
			current_user_can( 'manage_options' )
				? __( 'TagDuck cannot be used right now. See the notice at the top of the page and the TagDuck settings.', 'tagduck' )
				: __( 'TagDuck is not available right now. Ask a site administrator.', 'tagduck' )
		);
	}

	/**
	 * Cancels a remote job and reports whether it worked. A job TagDuck no longer has (or already canceled) counts
	 * as success.
	 *
	 * @param string $remote Remote job id.
	 * @return \WP_Error|null Null when the job is canceled (or never existed there).
	 */
	private function cancel_remote( string $remote ): ?\WP_Error {
		if ( '' === $remote ) {
			return null;
		}
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}
		$result = $client->cancel_job( $remote );
		if ( $result instanceof ApiError ) {
			if ( in_array( $result->code, array( 'job_not_found', 'job_expired', 'job_canceled' ), true ) ) {
				return null;
			}
			return $this->from_api( $result );
		}
		$this->note_rate_limit( $result->rate_limit );

		return null;
	}

	/**
	 * Cancels a remote job as a courtesy (frees an open-job slot). Errors are ignored.
	 *
	 * @param string $remote Remote job id.
	 * @return void
	 */
	private function abandon( string $remote ): void {
		$client = '' === $remote || ! $this->rt->gates->is_open() ? null : $this->rt->client();
		if ( null === $client ) {
			return;
		}
		$result = $client->cancel_job( $remote );
		if ( $result instanceof ApiError ) {
			ErrorPolicy::apply_side_effects( $result );
			return;
		}
		$this->note_rate_limit( $result->rate_limit );
	}

	/**
	 * Remembers a pause the rate-limit headers ask for.
	 *
	 * @param \TagDuck\Api\RateLimit $rate_limit Headers.
	 * @return void
	 */
	public function note_rate_limit( $rate_limit ): void {
		$now  = $this->rt->now();
		$wait = $this->rt->limiter->wait_seconds( $rate_limit, $now );
		if ( $wait > 0 ) {
			set_transient( \TagDuck\Options::RATE_WAIT, $now + $wait, $wait );
		}
	}

	/**
	 * Maps an API error to what the person sees.
	 *
	 * @param ApiError $error Error.
	 * @return \WP_Error
	 */
	public function from_api( ApiError $error ): \WP_Error {
		ErrorPolicy::apply_side_effects( $error );
		$this->note_rate_limit( $error->rate_limit );
		$extra = array();
		switch ( $error->code ) {
			case 'insufficient_quota':
				$extra = array(
					'available' => isset( $error->extra['available'] ) && is_numeric( $error->extra['available'] ) ? (int) $error->extra['available'] : null,
					'requested' => isset( $error->extra['requested'] ) && is_numeric( $error->extra['requested'] ) ? (int) $error->extra['requested'] : null,
				);
				return $this->error( 'insufficient_quota', 402, __( "You don't have enough images left for this import.", 'tagduck' ), $extra );
			case 'too_many_open_jobs':
				return $this->error( 'too_many_open_jobs', 429, __( 'You have too many unfinished imports. Finish or dismiss one, then try again.', 'tagduck' ) );
			case 'feature_not_in_plan':
				return $this->error( 'feature_not_in_plan', 403, __( 'This is not included in your TagDuck plan.', 'tagduck' ) );
			case 'empty_job':
				return $this->error( 'empty_job', 422, __( 'No photo has been uploaded yet.', 'tagduck' ) );
			case 'upload_incomplete':
				return $this->error( 'upload_incomplete', 409, __( 'Some photos did not arrive. Upload them again.', 'tagduck' ) );
			case 'job_not_found':
			case 'job_expired':
				return $this->error( 'job_gone', 410, __( 'TagDuck no longer has this import.', 'tagduck' ) );
			case 'image_not_ready':
				return $this->error( 'image_not_ready', 409, __( 'This photo is not ready yet.', 'tagduck' ) );
			case 'image_not_found':
				return $this->error( 'image_gone', 404, __( 'TagDuck no longer has this photo.', 'tagduck' ) );
			case 'thumbnail_unavailable':
				return $this->error( 'thumbnail_unavailable', 404, __( 'No preview is available for this photo.', 'tagduck' ) );
			case 'reembed_failed':
				return $this->error( 'reembed_failed', 502, __( "TagDuck couldn't update the file. Try again.", 'tagduck' ) );
			case 'job_canceled':
			case 'job_already_submitted':
				return $this->error( $error->code, 409, __( 'This import can no longer take photos.', 'tagduck' ) );
			case 'invalid_language':
			case 'invalid_field':
			case 'unknown_field':
			case 'field_not_supported_for_mode':
				if ( 'invalid_field' === $error->code && Messages::mentions_context( $error->message ) ) {
					return $this->error( 'invalid_field', 422, Messages::context_too_long( Limits::context() ) );
				}
				return $this->error( 'invalid_field', 422, $error->message );
		}
		if ( 429 === $error->status ) {
			return $this->error( 'rate_limited', 429, __( 'TagDuck asks you to slow down. Try again in a moment.', 'tagduck' ), array( 'retryAfter' => $error->retry_after() ) );
		}
		if ( ErrorPolicy::is_hard_stop( $error ) ) {
			return $this->closed() ?? $this->error( 'tagduck_unavailable', 409, __( 'TagDuck is not available right now. Ask a site administrator.', 'tagduck' ) );
		}

		return $this->error( 'unreachable', 503, __( "TagDuck can't be reached right now. Try again in a moment.", 'tagduck' ) );
	}

	/**
	 * Builds an error.
	 *
	 * @param string              $code    Machine code.
	 * @param int                 $status  HTTP status.
	 * @param string              $message Message.
	 * @param array<string,mixed> $extra   More data for the browser.
	 * @return \WP_Error
	 */
	public function error( string $code, int $status, string $message, array $extra = array() ): \WP_Error {
		return new \WP_Error( 'tagduck_' . $code, $message, array_merge( $extra, array( 'status' => $status ) ) );
	}

	/**
	 * 400 for an invalid field.
	 *
	 * @param string $field Field name.
	 * @return \WP_Error
	 */
	public function invalid( string $field ): \WP_Error {
		return $this->error(
			'invalid_param',
			400,
			/* translators: %s: field name. */
			sprintf( __( 'Invalid value for "%s".', 'tagduck' ), $field ),
			array( 'param' => $field )
		);
	}
}
