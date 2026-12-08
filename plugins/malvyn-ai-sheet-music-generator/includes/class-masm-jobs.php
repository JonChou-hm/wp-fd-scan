<?php
/**
 * Job lifecycle for Malvyn AI Sheet Music Generator.
 *
 * Local job records live in a private custom post type (`masm_job`).
 * Submission goes through AJAX to the generation service; WP-Cron
 * polls pending jobs every two minutes. A completed job delivers
 * THREE files (lead sheet PDF, MusicXML, MIDI), each sideloaded
 * into the site's own Media Library; failed jobs record the
 * automatic full refund reported by the service.
 *
 * The product caps (6 minutes, 10 MB, 10,000 lyric characters) are
 * enforced at the form, before any charge, whenever the recording
 * is a local Media Library file whose metadata WordPress can read;
 * the service probes again on its side and refuses with the same
 * limits, so an over-max recording is never charged either way.
 *
 * @package Malvyn_AI_Sheet_Music_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job submission, polling, import, and the admin Jobs list.
 */
class Masm_Jobs {

	const POST_TYPE = 'masm_job';

	/**
	 * Deliverable kinds, in the contract's order, with the file
	 * extension and display label each one imports under.
	 *
	 * @return array kind => array( ext, suffix, label )
	 */
	public static function file_kinds() {
		return array(
			'lead_sheet_pdf' => array(
				'ext'    => 'pdf',
				'suffix' => '-lead-sheet',
				'label'  => __( 'Lead sheet (PDF)', 'malvyn-ai-sheet-music-generator' ),
			),
			'musicxml'       => array(
				'ext'    => 'musicxml',
				'suffix' => '',
				'label'  => __( 'MusicXML', 'malvyn-ai-sheet-music-generator' ),
			),
			'midi'           => array(
				'ext'    => 'mid',
				'suffix' => '-transcription',
				'label'  => __( 'MIDI', 'malvyn-ai-sheet-music-generator' ),
			),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_jobs_menu' ), 11 );
		add_action( 'wp_ajax_masm_submit_job', array( __CLASS__, 'ajax_submit_job' ) );
		add_action( 'wp_ajax_masm_job_status', array( __CLASS__, 'ajax_job_status' ) );
		add_action( MASM_CRON_HOOK, array( __CLASS__, 'poll_pending_jobs' ) );
	}

	/**
	 * The private job post type. Not public, no rewrite, no own UI —
	 * the Jobs list under the plugin menu is rendered by this class.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Malvyn AI Sheet Music Jobs', 'malvyn-ai-sheet-music-generator' ),
					'singular_name' => __( 'Malvyn AI Sheet Music Job', 'malvyn-ai-sheet-music-generator' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Jobs submenu under the plugin's top-level menu.
	 */
	public static function register_jobs_menu() {
		add_submenu_page(
			'malvyn-ai-sheet-music-generator',
			__( 'Malvyn AI Sheet Music Jobs', 'malvyn-ai-sheet-music-generator' ),
			__( 'Jobs', 'malvyn-ai-sheet-music-generator' ),
			'manage_options',
			'malvyn-ai-sheet-music-generator-jobs',
			array( __CLASS__, 'render_jobs_page' )
		);
	}

	// -----------------------------------------------------------------
	// Submission (AJAX)
	// -----------------------------------------------------------------

	/**
	 * Probe a local recording file for the form-side cap checks.
	 * Returns array( 'duration' => int|null, 'size' => int|null ) —
	 * nulls when WordPress cannot read the metadata, in which case
	 * the service's own probe is the enforcement.
	 *
	 * @param string $path Absolute path to the recording.
	 * @return array
	 */
	protected static function probe_local_file( $path ) {
		$probe = array(
			'duration' => null,
			'size'     => null,
		);
		if ( ! $path || ! file_exists( $path ) ) {
			return $probe;
		}
		$probe['size'] = (int) filesize( $path );
		if ( ! function_exists( 'wp_read_audio_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		$metadata = wp_read_audio_metadata( $path );
		if ( is_array( $metadata ) && isset( $metadata['length'] ) && $metadata['length'] ) {
			$probe['duration'] = (int) $metadata['length'];
		}
		return $probe;
	}

	/**
	 * AJAX: validate + submit a sheet music job to the service, then
	 * store the local job record. Over-max recordings are refused
	 * here, before any charge. A 402 from the service creates NO
	 * job; the balance and required amounts are returned instead.
	 */
	public static function ajax_submit_job() {
		if ( ! Masm_Admin::current_user_can_generate() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to transcribe.', 'malvyn-ai-sheet-music-generator' ) ), 403 );
		}
		check_ajax_referer( 'masm_widget_nonce', 'nonce' );

		$audio_url         = isset( $_POST['audio_url'] ) ? esc_url_raw( wp_unslash( $_POST['audio_url'] ) ) : '';
		$audio_attach_id   = isset( $_POST['audio_attachment_id'] ) ? absint( $_POST['audio_attachment_id'] ) : 0;
		$song_title        = isset( $_POST['song_title'] ) ? sanitize_text_field( wp_unslash( $_POST['song_title'] ) ) : '';
		$words_by          = isset( $_POST['words_by'] ) ? sanitize_text_field( wp_unslash( $_POST['words_by'] ) ) : '';
		$lyrics            = isset( $_POST['lyrics'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lyrics'] ) ) : '';

		// A picked/uploaded file arrives as an attachment id; a pasted
		// URL that happens to be one of this site's own attachments
		// resolves to one too. Either way the attachment is the
		// source of truth for the URL and the cap probes.
		if ( ! $audio_attach_id && '' !== $audio_url ) {
			$resolved = attachment_url_to_postid( $audio_url );
			if ( $resolved ) {
				$audio_attach_id = (int) $resolved;
			}
		}
		if ( $audio_attach_id ) {
			$attached_url = wp_get_attachment_url( $audio_attach_id );
			if ( $attached_url ) {
				$audio_url = $attached_url;
			}
		}
		if ( '' === $audio_url ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a recording: upload one, pick one from your Media Library, or paste its URL.', 'malvyn-ai-sheet-music-generator' ) ) );
		}

		// Form-side cap enforcement, before any charge: when the
		// recording is a local file, its own metadata decides.
		if ( $audio_attach_id ) {
			$probe = self::probe_local_file( get_attached_file( $audio_attach_id ) );
			if ( null !== $probe['duration'] && $probe['duration'] > MASM_MAX_DURATION_S ) {
				wp_send_json_error(
					array(
						'code'    => 'audio_too_long',
						'message' => __( 'That recording runs over 6 minutes. One job covers up to 6 minutes per song — trim it or split it, and no charge was made.', 'malvyn-ai-sheet-music-generator' ),
					)
				);
			}
			if ( null !== $probe['size'] && $probe['size'] > MASM_MAX_BYTES ) {
				wp_send_json_error(
					array(
						'code'    => 'audio_too_large',
						'message' => __( 'That recording is over 10 MB. Please use a smaller file (an MP3 export is ideal), and no charge was made.', 'malvyn-ai-sheet-music-generator' ),
					)
				);
			}
		}

		// Lyrics mirror the contract's 10,000-character cap.
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $lyrics ) > MASM_MAX_LYRICS_CHARS ) {
			$lyrics = mb_substr( $lyrics, 0, MASM_MAX_LYRICS_CHARS );
		} elseif ( strlen( $lyrics ) > MASM_MAX_LYRICS_CHARS ) {
			$lyrics = substr( $lyrics, 0, MASM_MAX_LYRICS_CHARS );
		}

		$body = array(
			'service'   => 'sheetmusic',
			'audio_url' => $audio_url,
		);
		if ( '' !== $song_title ) {
			$body['title'] = $song_title;
		}
		if ( '' !== $words_by ) {
			$body['words_by'] = $words_by;
		}
		if ( '' !== $lyrics ) {
			$body['lyrics'] = $lyrics;
		}

		$title = '' !== $song_title
			? $song_title
			/* translators: %s: recording file name. */
			: sprintf( __( 'Sheet Music — %s', 'malvyn-ai-sheet-music-generator' ), basename( (string) wp_parse_url( $audio_url, PHP_URL_PATH ) ) );

		$result = Masm_API::submit_job( $body );

		if ( is_wp_error( $result ) ) {
			if ( 'masm_insufficient_credits' === $result->get_error_code() ) {
				$data = $result->get_error_data();
				wp_send_json_error(
					array(
						'code'     => 'insufficient_credits',
						'message'  => $result->get_error_message(),
						'balance'  => is_array( $data ) && isset( $data['balance'] ) ? (int) $data['balance'] : 0,
						'required' => is_array( $data ) && isset( $data['required'] ) ? (int) $data['required'] : 0,
					)
				);
			}
			if ( 'masm_invalid_request' === $result->get_error_code() ) {
				$data         = $result->get_error_data();
				$service_code = is_array( $data ) && isset( $data['service_error'] ) ? (string) $data['service_error'] : '';
				$messages     = array(
					'audio_too_long'     => __( 'That recording runs over 6 minutes. One job covers up to 6 minutes per song — trim it or split it, and no charge was made.', 'malvyn-ai-sheet-music-generator' ),
					'audio_too_large'    => __( 'That recording is over 10 MB. Please use a smaller file (an MP3 export is ideal), and no charge was made.', 'malvyn-ai-sheet-music-generator' ),
					'audio_unreadable'   => __( 'The service could not read that recording. Please check the file plays and is a music recording (MP3 or WAV), and no charge was made.', 'malvyn-ai-sheet-music-generator' ),
				);
				wp_send_json_error(
					array(
						'code'    => '' !== $service_code ? $service_code : 'invalid_request',
						'message' => isset( $messages[ $service_code ] ) ? $messages[ $service_code ] : $result->get_error_message(),
					)
				);
			}
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
				'post_title'  => wp_trim_words( $title, 12, '…' ),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The job was accepted by the service but could not be recorded locally. Please check the Jobs list shortly.', 'malvyn-ai-sheet-music-generator' ) ) );
		}

		update_post_meta( $post_id, '_masm_job_id', isset( $result['job_id'] ) ? sanitize_text_field( (string) $result['job_id'] ) : '' );
		update_post_meta( $post_id, '_masm_service', 'sheetmusic' );
		update_post_meta( $post_id, '_masm_audio_url', $audio_url );
		update_post_meta( $post_id, '_masm_audio_attachment_id', $audio_attach_id );
		update_post_meta( $post_id, '_masm_song_title', $song_title );
		update_post_meta( $post_id, '_masm_words_by', $words_by );
		update_post_meta( $post_id, '_masm_has_lyrics', '' !== $lyrics ? 1 : 0 );
		update_post_meta( $post_id, '_masm_credits_charged', isset( $result['credits_charged'] ) ? (int) $result['credits_charged'] : 0 );
		update_post_meta( $post_id, '_masm_credits_refunded', 0 );
		update_post_meta( $post_id, '_masm_status', isset( $result['status'] ) ? sanitize_key( (string) $result['status'] ) : 'queued' );
		update_post_meta( $post_id, '_masm_files', array() );
		update_post_meta( $post_id, '_masm_result_files', '' );
		update_post_meta( $post_id, '_masm_import_attempts', 0 );
		update_post_meta( $post_id, '_masm_error', '' );

		// Fresh balance for the UI after a successful charge.
		delete_transient( Masm_Admin::ACCOUNT_TRANSIENT );

		wp_send_json_success(
			array(
				'local_id'        => $post_id,
				'job_id'          => isset( $result['job_id'] ) ? (string) $result['job_id'] : '',
				'status'          => isset( $result['status'] ) ? (string) $result['status'] : 'queued',
				'credits_charged' => isset( $result['credits_charged'] ) ? (int) $result['credits_charged'] : 0,
				'html'            => Masm_Widget::render_job_item( get_post( $post_id ) ),
			)
		);
	}

	/**
	 * AJAX: local status for a set of the current user's jobs. The
	 * front end polls this; the actual service polling happens in
	 * WP-Cron, so this endpoint only reads local records.
	 */
	public static function ajax_job_status() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in.', 'malvyn-ai-sheet-music-generator' ) ), 401 );
		}
		check_ajax_referer( 'masm_widget_nonce', 'nonce' );

		$ids = array();
		if ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cast to int below.
			$ids = array_map( 'absint', wp_unslash( $_POST['ids'] ) );
		}
		$ids = array_slice( array_filter( $ids ), 0, 25 );

		$out = array();
		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				continue;
			}
			if ( (int) $post->post_author !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
				continue;
			}
			$out[] = self::job_payload( $post );
		}
		wp_send_json_success( array( 'jobs' => $out ) );
	}

	/**
	 * Normalized payload for one local job record (shared by AJAX
	 * responses and the widget renderer). `files` lists the imported
	 * deliverables in contract order; kinds not yet imported carry
	 * a zero attachment id and an empty URL.
	 *
	 * @param WP_Post $post Job post.
	 * @return array
	 */
	public static function job_payload( $post ) {
		$imported = get_post_meta( $post->ID, '_masm_files', true );
		if ( ! is_array( $imported ) ) {
			$imported = array();
		}
		$files = array();
		foreach ( self::file_kinds() as $kind => $info ) {
			$attachment_id = isset( $imported[ $kind ] ) ? (int) $imported[ $kind ] : 0;
			$files[]       = array(
				'kind'          => $kind,
				'label'         => $info['label'],
				'attachment_id' => $attachment_id,
				'url'           => $attachment_id ? (string) wp_get_attachment_url( $attachment_id ) : '',
			);
		}
		return array(
			'local_id'         => $post->ID,
			'title'            => $post->post_title,
			'service'          => (string) get_post_meta( $post->ID, '_masm_service', true ),
			'status'           => (string) get_post_meta( $post->ID, '_masm_status', true ),
			'credits_charged'  => (int) get_post_meta( $post->ID, '_masm_credits_charged', true ),
			'credits_refunded' => (int) get_post_meta( $post->ID, '_masm_credits_refunded', true ),
			'files'            => $files,
			'error'            => (string) get_post_meta( $post->ID, '_masm_error', true ),
			'date'             => get_the_date( '', $post ),
		);
	}

	// -----------------------------------------------------------------
	// Cron polling + import
	// -----------------------------------------------------------------

	/**
	 * WP-Cron: poll every locally pending job once.
	 */
	public static function poll_pending_jobs() {
		if ( ! Masm_API::is_connected() ) {
			return;
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => '_masm_status',
						'value'   => array( 'queued', 'running', 'completed' ),
						'compare' => 'IN',
					),
				),
				'no_found_rows'  => true,
			)
		);
		foreach ( $query->posts as $post ) {
			try {
				self::poll_one_job( $post );
			} catch ( Throwable $e ) {
				// One job's failure must never abort the whole run:
				// log it and continue with the remaining jobs.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( 'Malvyn AI Sheet Music Generator: poll failed for job %d: %s', $post->ID, $e->getMessage() ) );
			}
		}
		wp_reset_postdata();
	}

	/**
	 * Poll one job against the service and apply the result locally.
	 *
	 * @param WP_Post $post Job post.
	 */
	protected static function poll_one_job( $post ) {
		$job_id = (string) get_post_meta( $post->ID, '_masm_job_id', true );
		if ( '' === $job_id ) {
			update_post_meta( $post->ID, '_masm_status', 'failed' );
			update_post_meta( $post->ID, '_masm_error', __( 'Missing service job reference.', 'malvyn-ai-sheet-music-generator' ) );
			return;
		}

		$local_status = (string) get_post_meta( $post->ID, '_masm_status', true );

		// Locally "completed" here means the files are ready but the
		// Media Library import has not finished yet — retry the
		// import from the stored file list without asking the
		// service again.
		if ( 'completed' === $local_status ) {
			$files = json_decode( (string) get_post_meta( $post->ID, '_masm_result_files', true ), true );
			if ( is_array( $files ) && $files ) {
				self::import_files( $post, $files );
			}
			return;
		}

		$remote = Masm_API::get_job( $job_id );
		if ( is_wp_error( $remote ) ) {
			// Transient service problem: leave the job pending and let
			// the next cron run try again.
			return;
		}

		$status = isset( $remote['status'] ) ? sanitize_key( (string) $remote['status'] ) : $local_status;
		update_post_meta( $post->ID, '_masm_credits_charged', isset( $remote['credits_charged'] ) ? (int) $remote['credits_charged'] : (int) get_post_meta( $post->ID, '_masm_credits_charged', true ) );
		update_post_meta( $post->ID, '_masm_credits_refunded', isset( $remote['credits_refunded'] ) ? (int) $remote['credits_refunded'] : 0 );

		if ( 'failed' === $status ) {
			update_post_meta( $post->ID, '_masm_status', 'failed' );
			update_post_meta(
				$post->ID,
				'_masm_error',
				isset( $remote['error'] ) && $remote['error'] ? sanitize_text_field( (string) $remote['error'] ) : __( 'The transcription failed.', 'malvyn-ai-sheet-music-generator' )
			);
			delete_transient( Masm_Admin::ACCOUNT_TRANSIENT );
			return;
		}

		if ( 'completed' === $status ) {
			$files = isset( $remote['files'] ) && is_array( $remote['files'] ) ? $remote['files'] : array();
			if ( ! $files ) {
				update_post_meta( $post->ID, '_masm_status', 'failed' );
				update_post_meta( $post->ID, '_masm_error', __( 'The transcription completed but no files were returned.', 'malvyn-ai-sheet-music-generator' ) );
				return;
			}
			update_post_meta( $post->ID, '_masm_result_files', wp_json_encode( $files ) );
			update_post_meta( $post->ID, '_masm_status', 'completed' );
			self::import_files( $post, $files );
			return;
		}

		// queued / running — record progress and wait for the next run.
		update_post_meta( $post->ID, '_masm_status', $status );
	}

	/**
	 * Download a finished job's deliverables and sideload each one
	 * into the Media Library. Kinds already imported are skipped,
	 * so a retry only fetches what is missing. Bounded retries:
	 * after five incomplete passes the job is marked import_failed
	 * so it stops consuming cron runs.
	 *
	 * @param WP_Post $post  Job post.
	 * @param array   $files The service's files list ({kind, url}).
	 */
	protected static function import_files( $post, $files ) {
		$imported = get_post_meta( $post->ID, '_masm_files', true );
		if ( ! is_array( $imported ) ) {
			$imported = array();
		}
		$kinds = self::file_kinds();

		$remote_by_kind = array();
		foreach ( $files as $file ) {
			if ( isset( $file['kind'], $file['url'] ) && isset( $kinds[ $file['kind'] ] ) ) {
				$remote_by_kind[ $file['kind'] ] = (string) $file['url'];
			}
		}
		$missing = array_diff_key( $remote_by_kind, $imported );
		if ( ! $missing ) {
			update_post_meta( $post->ID, '_masm_status', 'imported' );
			update_post_meta( $post->ID, '_masm_error', '' );
			return;
		}

		$attempts = (int) get_post_meta( $post->ID, '_masm_import_attempts', true );
		if ( $attempts >= 5 ) {
			update_post_meta( $post->ID, '_masm_status', 'import_failed' );
			update_post_meta( $post->ID, '_masm_error', __( 'The finished files could not be imported into the Media Library after several attempts.', 'malvyn-ai-sheet-music-generator' ) );
			return;
		}
		update_post_meta( $post->ID, '_masm_import_attempts', $attempts + 1 );

		// wp_tempnam() and media_handle_sideload() live in wp-admin
		// includes, which WP-Cron never loads — require them up front,
		// before anything uses them.
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$song_title = (string) get_post_meta( $post->ID, '_masm_song_title', true );
		$base       = '' !== $song_title
			? sanitize_file_name( strtolower( $song_title ) )
			: 'malvyn-sheet-music-' . $post->ID;

		foreach ( $missing as $kind => $url ) {
			$info = $kinds[ $kind ];
			$name = $base . $info['suffix'] . '.' . $info['ext'];

			$response = wp_remote_get(
				$url,
				array(
					'timeout'  => 120,
					'stream'   => true,
					'filename' => wp_tempnam( $url ),
				)
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: download error message from WordPress. */
				self::record_import_error( $post, sprintf( __( 'Download failed: %s', 'malvyn-ai-sheet-music-generator' ), $response->get_error_message() ) );
				continue; // The remaining kinds still get their attempt.
			}
			$tmp = isset( $response['filename'] ) ? $response['filename'] : '';
			if ( ! $tmp || ! file_exists( $tmp ) ) {
				self::record_import_error( $post, __( 'A downloaded file could not be found on disk.', 'malvyn-ai-sheet-music-generator' ) );
				continue;
			}

			$file = array(
				'name'     => sanitize_file_name( $name ),
				'tmp_name' => $tmp,
			);

			$attachment_id = media_handle_sideload( $file, $post->ID, $post->post_title . ' — ' . $info['label'] );
			if ( is_wp_error( $attachment_id ) ) {
				if ( file_exists( $tmp ) ) {
					// media_handle_sideload normally removes the temp
					// file; make sure we never leak one.
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					unlink( $tmp );
				}
				/* translators: %s: import error message from WordPress. */
				self::record_import_error( $post, sprintf( __( 'Media Library import failed: %s', 'malvyn-ai-sheet-music-generator' ), $attachment_id->get_error_message() ) );
				continue;
			}

			$imported[ $kind ] = (int) $attachment_id;
			update_post_meta( $post->ID, '_masm_files', $imported );
		}

		if ( ! array_diff_key( $remote_by_kind, $imported ) ) {
			update_post_meta( $post->ID, '_masm_status', 'imported' );
			update_post_meta( $post->ID, '_masm_error', '' );
		}
	}

	/**
	 * Record why an import attempt failed — in the job record, so the
	 * failure is diagnosable from the Jobs list, and in the PHP error
	 * log. The job stays in its pending-import state; the attempt cap
	 * in import_files() still ends retries as import_failed.
	 *
	 * @param WP_Post $post    Job post.
	 * @param string  $message Failure reason.
	 */
	protected static function record_import_error( $post, $message ) {
		update_post_meta( $post->ID, '_masm_error', $message );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( 'Malvyn AI Sheet Music Generator: import failed for job %d: %s', $post->ID, $message ) );
	}

	// -----------------------------------------------------------------
	// Admin Jobs list
	// -----------------------------------------------------------------

	/**
	 * Simple Jobs list under the plugin menu: status, refund state,
	 * and the delivered files for every job on the site
	 * (administrators only).
	 */
	public static function render_jobs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-ai-sheet-music-generator' ) );
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		?>
		<div class="wrap masm-jobs-page">
			<h1><?php esc_html_e( 'Malvyn AI Sheet Music Generator — Jobs', 'malvyn-ai-sheet-music-generator' ); ?></h1>
			<p><?php esc_html_e( 'Sheet music jobs submitted from this site. Failed jobs are refunded in full, automatically — the refund column shows what the service returned.', 'malvyn-ai-sheet-music-generator' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Job', 'malvyn-ai-sheet-music-generator' ); ?></th>
						<th><?php esc_html_e( 'Status', 'malvyn-ai-sheet-music-generator' ); ?></th>
						<th><?php esc_html_e( 'Charged', 'malvyn-ai-sheet-music-generator' ); ?></th>
						<th><?php esc_html_e( 'Refunded', 'malvyn-ai-sheet-music-generator' ); ?></th>
						<th><?php esc_html_e( 'Files', 'malvyn-ai-sheet-music-generator' ); ?></th>
						<th><?php esc_html_e( 'Submitted by', 'malvyn-ai-sheet-music-generator' ); ?></th>
						<th><?php esc_html_e( 'Date', 'malvyn-ai-sheet-music-generator' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $query->have_posts() ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No jobs yet.', 'malvyn-ai-sheet-music-generator' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $query->posts as $post ) :
					$payload = self::job_payload( $post );
					$author  = get_userdata( (int) $post->post_author );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $payload['title'] ); ?></strong>
							<?php if ( $payload['error'] ) : ?>
								<br /><span class="masm-job-error"><?php echo esc_html( $payload['error'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $payload['status'] ); ?></td>
						<td><?php echo esc_html( (string) $payload['credits_charged'] ); ?></td>
						<td><?php echo esc_html( (string) $payload['credits_refunded'] ); ?></td>
						<td>
							<?php
							$links = array();
							foreach ( $payload['files'] as $file ) {
								if ( $file['url'] ) {
									$links[] = '<a href="' . esc_url( $file['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $file['label'] ) . '</a>';
								}
							}
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- links are escaped above.
							echo $links ? implode( '<br />', $links ) : '—';
							?>
						</td>
						<td><?php echo esc_html( $author ? $author->display_name : '' ); ?></td>
						<td><?php echo esc_html( $payload['date'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		wp_reset_postdata();
	}
}
