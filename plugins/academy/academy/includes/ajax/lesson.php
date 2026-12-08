<?php
namespace Academy\Ajax;

use Academy\Classes\AbstractAjaxHandler;
use Academy\Classes\Sanitizer;
use Academy\Lesson\LessonApi\Lesson as LessonApi;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lesson extends AbstractAjaxHandler {

	/**
	 * How close to the end (seconds) the max watched time must be to count as
	 * having watched the whole video. Covers the last timeupdate landing just
	 * short of the duration and the client rounding to whole seconds.
	 */
	const VIDEO_END_TOLERANCE_SECONDS = 3;

	public function __construct() {
		$this->actions = array(
			'import_lessons' => array(
				'callback' => array( $this, 'import_lessons' ),
			),
			'render_lesson' => array(
				'callback'              => array( $this, 'render_lesson' ),
				'payload'  => array(
					'course_id' => 'integer',
					'lesson_id' => 'integer',
				),
				'allow_visitor_action'  => true,
			),
			'lesson_slug_unique_check' => array(
				'callback'   => array( $this, 'lesson_slug_unique_check' ),
				'payload'  => array(
					'ID' => 'integer',
					'lesson_name' => 'string',
				),
				'capability' => 'manage_academy_instructor',
			),
			'save_lesson_note' => array(
				'callback'   => array( $this, 'save_lesson_note' ),
				'payload'  => array(
					'course_id' => 'integer',
					'note' => 'post',
				),
				'capability' => 'read',
			),
			'get_lesson_note' => array(
				'callback'   => array( $this, 'get_save_lesson_note' ),
				'payload'  => array(
					'course_id' => 'integer',
				),
				'capability' => 'read',
			),
			'complete_lesson_video' => array(
				'callback'   => array( $this, 'complete_lesson_video' ),
				'payload'  => array(
					'course_id' => 'integer',
					'topic_id' => 'integer',
				),
				'capability' => 'read',
			),
			'save_lesson_video_progress' => array(
				'callback'   => array( $this, 'save_lesson_video_progress' ),
				'payload'  => array(
					'course_id' => 'integer',
					'topic_id' => 'integer',
					'percent' => 'integer',
					'position' => 'float',
					'furthest' => 'float',
					'duration' => 'float',
				),
				'capability' => 'read',
			),
			'save_external_video_dwell' => array(
				'callback'   => array( $this, 'save_external_video_dwell' ),
				'payload'  => array(
					'course_id' => 'integer',
					'topic_id' => 'integer',
					'dwell_seconds' => 'float',
				),
				'capability' => 'read',
			),
		);
	}

	public function import_lessons() {
		// Nonce + capability are verified by AbstractAjaxHandler::handle_ajax_request().
		if ( ! isset( $_FILES['upload_file']['tmp_name'], $_FILES['upload_file']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error( __( 'Upload File is empty.', 'academy' ) );
		}

		// Validated by Helper::validate_csv_upload(): real upload, size, type and extension.
		$tmp_path = \Academy\Helper::validate_csv_upload( $_FILES['upload_file'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by AbstractAjaxHandler; validated by validate_csv_upload().
		if ( is_wp_error( $tmp_path ) ) {
			wp_send_json_error( $tmp_path->get_error_message() );
		}

		$link_header = array();

		$file_open = fopen( $tmp_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads the PHP upload tmp file

		if ( false === $file_open ) {
			wp_send_json_error( __( 'Failed to open the file', 'academy' ) );
		}

		$results = array();
		$count   = 0;
		$user_id = get_current_user_id();

		while ( true ) {
			$item = fgetcsv( $file_open );
			if ( false === $item ) {
				break;
			}
			if ( 0 === $count ) {
				$link_header = array_map( 'strtolower', $item );
				++$count;
				continue;
			}
			$item = array_map( array( \Academy\Classes\ExportBase::class, 'csv_restore_cell' ), $item );
			$item = array_combine( $link_header, array_pad( array_slice( $item, 0, count( $link_header ) ), count( $link_header ), '' ) );

			if ( empty( $item['title'] ) ) {
				$results[] = __( 'Empty lesson data', 'academy' );
				continue;
			}

			if ( \Academy\Helper::is_lesson_slug_exists( sanitize_title( $item['title'] ) ) ) {
				/* translators: %s: lesson title */
				$results[] = sprintf( __( 'Already Exists - %s', 'academy' ), $item['title'] );
				continue;
			}

			$user = get_user_by( 'login', sanitize_user( (string) ( $item['author'] ?? '' ) ) );

			$allowed_tags             = wp_kses_allowed_html( 'post' );
			$allowed_tags['input']    = array(
				'type'  => true,
				'name'  => true,
				'value' => true,
				'class' => true,
			);
			$allowed_tags['form']     = array(
				'action' => true,
				'method' => true,
				'class'  => true,
			);
			$allowed_tags['iframe']   = array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'frameborder'     => true,
				'allow'           => true,
				'allowfullscreen' => true,
			);

			$content = \Academy\Classes\MediaImporter::import_content_images( wp_kses( $item['content'], $allowed_tags ) );

			try {
				$lesson = LessonApi::create(
					array(
						'lesson_author'  => $user ? $user->ID : $user_id,
						'lesson_title'   => sanitize_text_field( $item['title'] ),
						'lesson_name'    => \Academy\Helper::generate_unique_lesson_slug( $item['title'] ),
						'lesson_content' => $content,
						'lesson_status'  => \Academy\Classes\Sanitizer::sanitize_post_status( $item['status'] ?? '' ),
					),
					array(
						'featured_media' => \Academy\Classes\MediaImporter::import_image_from_url( esc_url_raw( $item['featured_media_url'] ?? '' ) ),
						'attachment'     => 0,
						'is_previewable' => sanitize_text_field( $item['is_previewable'] ),
						'video_duration' => sanitize_text_field( $item['video_duration'] ),
						'video_source'   => array(
							'type' => sanitize_text_field( $item['video_source_type'] ),
							'url'  => $this->sanitize_video_source(
								$item['video_source_type'],
								$item['video_source_url']
							),
						),
						// Absent in files exported by an older version.
						'video_rules'    => $item['video_rules'] ?? '',
					)
				);

				$lesson->save();

				/* translators: %s: lesson title */
				$results[] = sprintf( __( 'Successfully Imported - %s', 'academy' ), $item['title'] );
			} catch ( Throwable $e ) {
				/* translators: %s: lesson title */
				$results[] = sprintf( __( 'An error occurred - %s', 'academy' ), $item['title'] );
			}//end try
		}//end while

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the uploaded CSV opened with fopen() above
		fclose( $file_open );

		wp_send_json_success( $results );
	}

	public function lesson_slug_unique_check( $payload_data ) {
		$payload = Sanitizer::sanitize_payload(
			array(
				'ID'          => 'integer',
				'lesson_name' => 'string',
			),
			$payload_data
		);

		if (
			\Academy\Helper::is_lesson_slug_exists(
				$payload['lesson_name'] ?? '',
				$payload['ID'] ?? null
			)
		) {
			wp_send_json_error( __( 'Slug not available', 'academy' ) );
		}

		wp_send_json_success( false );
	}

	public function render_lesson( $payload_data ) {
		check_ajax_referer( 'academy_nonce', 'security' );
		$payload = Sanitizer::sanitize_payload( array(
			'course_id' => 'integer',
			'lesson_id' => 'integer',
		), $payload_data );
		$course_id = $payload['course_id'];
		$lesson_id = $payload['lesson_id'];
		$user_id   = (int) get_current_user_id();

		if ( \Academy\Helper::has_permission_to_access_lesson_curriculum( $course_id, $lesson_id, $user_id ) ) {

			try {
				$lesson = LessonApi::get_by_id( $lesson_id, $meta = false, $auth = null, 'publish' )->get_data();
				do_action( 'academy/frontend/before_render_lesson', $lesson, $course_id, $lesson_id );

				$lesson['lesson_title'] = stripslashes( $lesson['lesson_title'] );

				$raw_content      = stripslashes( $lesson['lesson_content'] );
				$rendered_content = \Academy\Helper::kses_rendered( \Academy\Helper::get_content_html( $raw_content ) );

				$lesson['lesson_content'] = [
					'raw'      => $raw_content,
					'rendered' => $rendered_content,
					// Content with a shortcode/block or inline script can't run
					// in the SPA's DOM (assets never enqueue over AJAX). Flag it
					// so the learn page renders it through the isolated
					// full-page frame endpoint instead.
					'needs_frame' => \Academy\Helper::content_needs_frame( $raw_content, $rendered_content ),
				];

				$lesson['author_name'] = get_the_author_meta( 'display_name', $lesson['lesson_author'] );

				if ( ! empty( $lesson['meta']['featured_media'] ) ) {
					$lesson['meta']['featured_media'] = wp_get_attachment_url( $lesson['meta']['featured_media'] );
				}

				// Sent as the raw attachment ID (not resolved to a URL) so the
				// frontend can route the download through the tracked
				// download-logging endpoint instead of linking straight to
				// the media URL.
				$lesson['meta']['attachment'] = ! empty( $lesson['meta']['attachment'] ?? '' ) ? (int) $lesson['meta']['attachment'] : 0;

				// Every file on the lesson (several with the Multimedia
				// Attachment add-on), as ID + display name for the list.
				$lesson['meta']['attachment_files'] = [];
				foreach ( \Academy\Helper::get_lesson_attachment_ids( $lesson_id, $lesson['meta'] ) as $file_id ) {
					$file_path = get_attached_file( $file_id );
					if ( ! $file_path ) {
						continue;
					}
					$lesson['meta']['attachment_files'][] = [
						'id'   => $file_id,
						'name' => wp_basename( $file_path ),
					];
				}
				if ( empty( $lesson['meta']['attachment'] ) && ! empty( $lesson['meta']['attachment_files'] ) ) {
					$lesson['meta']['attachment'] = $lesson['meta']['attachment_files'][0]['id'];
				}

				if ( ! empty( $lesson['meta']['video_source'] ?? '' ) ) {
					$video = $lesson['meta']['video_source'];
					switch ( $video['type'] ) {
						case 'html5':
							if ( isset( $video['id'] ) ) {
								$video['url'] = wp_get_attachment_url( (int) $video['id'] );
							}
							break;

						case 'youtube':
							$video['url'] = \Academy\Helper::youtube_id_from_url( $video['url'] );
							break;

						case 'vimeo':
							// Unlisted/private videos only embed with their hash,
							// which the bare id below would otherwise drop.
							$video['hash'] = \Academy\Helper::vimeo_hash_from_url( $video['url'] );
							$video['url']  = \Academy\Helper::vimeo_id_from_url( $video['url'] );
							break;

						case 'embedded':
							$embedded = \Academy\Helper::parse_embedded_url( wp_unslash( $video['url'] ) );
							$resolved = $embedded['url'] ?? '';
							// A pasted embed code that resolves to a native provider
							// plays (and is watch-tracked) through the same custom
							// player as a lesson of that type. Anything else (Canva,
							// Kaltura, …) keeps the opaque iframe fallback.
							\Academy\Helper::apply_resolved_video_provider( $video, $resolved, $embedded );
							break;

						case 'gumlet':
							// The field only ever holds the raw Gumlet asset ID (see
							// LessonMeta.js's "Gumlet Asset ID" placeholder) — resolve
							// it to a real (optionally signed) play.gumlet.io embed
							// URL here so GumletPlayer gets something an iframe can
							// actually load, instead of the bare ID passing straight
							// through untouched.
							if ( \Academy\Helper::get_addon_active_status( 'gumlet-video', false ) && ! empty( $video['url'] ) ) {
								$generated    = \AcademyGumletVideo\Token::generate( $video['url'], $user_id, (int) $course_id, (int) $lesson_id );
								$video['url'] = $generated['signed_url'];
							} elseif ( preg_match( '/^(?:https?:)?\/\//i', (string) $video['url'] ) && ! \Academy\Helper::is_allowed_video_embed_url( $video['url'] ) ) {
								// The player puts this value in an iframe: Gumlet (or another allowed video host) only.
								$video['url'] = '';
							}
							break;

						case 'short_code':
							// A shortcode in the video field (map, player, embed …) is
							// rendered on its own through the isolated full-page frame
							// endpoint (field=video). The SPA keys off this type; no
							// server-side transform is needed here.
							break;

						case 'external':
							// first check external URL contain html5 video or not
							if ( \Academy\Helper::is_html5_video_link( $video['url'] ) ) {
								$video['type'] = 'html5';
								$embed_url     = \Academy\Helper::get_basic_url_to_embed_url( $video['url'] );
								if ( ! empty( $embed_url['url'] ) ) {
									$video['url'] = $embed_url['url'];
								}
							} else {
								$embed    = \Academy\Helper::get_basic_url_to_embed_url( $video['url'] );
								$resolved = $embed['url'] ?? '';
								// Same treatment as "Embedded" above.
								\Academy\Helper::apply_resolved_video_provider( $video, $resolved, $embed );
							}
							break;

						case 'offline':
						case 'online':
							$video['url'] = ! empty( $video['url'] ) ? $video['url'] : \Academy\Helper::get_settings( 'lesson_offline_class_address' );
							break;

						default:
							// Addon source type (e.g. 'kaltura'): left as stored and
							// resolved by the render_video_source filter below.
							break;
					}//end switch
					// Subtitle file (.vtt) the custom player shows as captions.
					$video['subtitle_url'] = \Academy\Helper::get_video_subtitle_url( $video );
					// An addon plugin can resolve its own source type for the learn
					// page. It keeps its own 'type' and sets 'player' to a player the
					// learn page already has (e.g. 'embedded' + url {url, allow}).
					// Assigned back so the completion checks below see the result.
					// Apply this once only: a callback gets the stored value and
					// hands back the resolved one, which it cannot resolve again.
					$video                          = (array) apply_filters( 'academy/lesson/render_video_source', $video, (int) $course_id, (int) $lesson_id );
					$lesson['meta']['video_source'] = $video;

					// Custom player: saved resume position + completion-gate config.
					// `$video['type']` is already resolved here (external mp4 -> html5).
					$trackable = \Academy\Helper::is_trackable_video_source( $video['type'], $video['url'] );
					$rules     = \Academy\Helper::get_lesson_video_rules( $lesson_id );

					// Opaque third-party embeds (Wistia, Vidyard, Twitch, SoundCloud,
					// Mixcloud, Facebook, Kaltura, …) report no playback position, so
					// they get a coarse dwell-time (seconds open) gate instead.
					$dwell_trackable = ! $trackable && \Academy\Helper::is_dwell_trackable_video_source( $video['type'], $video['url'] );

					$progress = \Academy\Helper::get_lesson_video_progress( 0, 0, 0 );
					if ( ( $trackable || $dwell_trackable ) && $user_id ) {
						$progress = \Academy\Helper::get_lesson_video_progress( $user_id, $course_id, $lesson_id );
					}

					$lesson['meta']['video_progress'] = [
						// Last position: where playback resumes.
						'position'      => $progress['position'],
						// Max watched time: the seek ceiling while the video is incomplete.
						'furthest'      => $progress['furthest'],
						'percent'       => $progress['percent'],
						'is_completed'  => $progress['is_completed'],
						'dwell_seconds' => $progress['dwell_seconds'],
					];
					$lesson['meta']['video_gate'] = [
						'trackable' => $trackable,
						'threshold' => $rules['threshold'],
						// A video watched through to the end is free to scrub (quick view).
						'lock_seek' => ( $trackable && $rules['prevent_skip'] && ! $progress['is_completed'] ),
						'dwell_trackable' => $dwell_trackable,
						'dwell_threshold_seconds' => $rules['min_watch_seconds'],
					];
				}//end if
				wp_send_json_success( $lesson );
			} catch ( Throwable $e ) {
				wp_send_json_success( $e->getMessage(), 422 );
			}//end try
		}//end if
		wp_send_json_error( array( 'message' => __( 'Access Denied', 'academy' ) ) );
	}

	public function get_save_lesson_note( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'course_id' => 'integer',
		], $payload_data );

		// Always the current user's own note, never one named in the request.
		$user_id   = get_current_user_id();
		$course_id = $payload['course_id'] ?? 0;

		$meta_key = "academy_{$course_id}lesson_note_{$user_id}";
		$previous_note = get_user_meta( $user_id, $meta_key, true );

		wp_send_json_success( $previous_note );
	}

	public function save_lesson_note( $payload_data ) {
		$payload = Sanitizer::sanitize_payload(
			array(
				'course_id' => 'integer',
			),
			$payload_data
		);

		// Always the current user's own note, never one named in the request.
		$user_id   = get_current_user_id();
		$course_id = $payload['course_id'] ?? 0;
		$note      = isset( $payload_data['note'] ) ? wp_kses_post( $payload_data['note'] ) : '';

		// A note belongs to a real course the user can learn from: enrolled, a
		// manager of it, or a public course. Without this, any logged-in user
		// could create a meta row for any number.
		if (
			'academy_courses' !== get_post_type( $course_id )
			|| ! (
				\Academy\Helper::is_enrolled( $course_id, $user_id )
				|| \Academy\Helper::current_user_can_manage_course( $course_id, $user_id )
				|| \Academy\Helper::is_public_course( $course_id )
			)
		) {
			wp_send_json_error( __( 'You can only add notes to courses you have access to.', 'academy' ), 403 );
		}

		$meta_key = "academy_{$course_id}lesson_note_{$user_id}";
		update_user_meta( $user_id, $meta_key, $note );

		wp_send_json_success(
			esc_html__( 'Successfully saved your lesson note.', 'academy' )
		);
	}

	public function complete_lesson_video( $payload_data ) {
		$payload = Sanitizer::sanitize_payload(
			array(
				'course_id' => 'integer',
				'topic_id'  => 'integer',
			),
			$payload_data
		);

		$user_id   = (int) get_current_user_id();
		$course_id = $payload['course_id'] ?? 0;
		$topic_id  = $payload['topic_id'] ?? 0;

		if ( ! $user_id || ! $course_id || ! $topic_id ) {
			wp_send_json_error(
				__( 'Invalid data. Please try again.', 'academy' )
			);
		}

		if ( ! \Academy\Helper::is_enrolled( $course_id, $user_id ) ) {
			wp_send_json_error( __( 'You must be enrolled in this course to mark lessons as complete.', 'academy' ) );
		}

		$meta_key     = "academy_{$course_id}lesson_video_{$topic_id}_completed";
		$is_completed = (bool) update_user_meta( $user_id, $meta_key, 1 );

		wp_send_json_success(
			array(
				'completed' => $is_completed,
			)
		);
	}

	/**
	 * Persist a student's video watch progress: last position (resume point),
	 * max watched time (seek ceiling) and whether the video has been watched
	 * to the end (`is_completed`, after which seeking is free).
	 *
	 * Max watched time, percent and `is_completed` are merged with what is
	 * already stored and can only go up, so re-watching an earlier part never
	 * costs the student their progress. When the configured completion
	 * threshold is reached, also records the watch-complete flag, and marks
	 * the lesson topic complete when "Auto Complete Topic" is on.
	 *
	 * @param array $payload_data
	 */
	public function save_lesson_video_progress( $payload_data ) {
		$payload = Sanitizer::sanitize_payload(
			array(
				'course_id' => 'integer',
				'topic_id'  => 'integer',
			),
			$payload_data
		);

		$user_id   = (int) get_current_user_id();
		$course_id = $payload['course_id'] ?? 0;
		$topic_id  = $payload['topic_id'] ?? 0;

		if ( ! $user_id || ! $course_id || ! $topic_id ) {
			wp_send_json_error( __( 'Invalid data. Please try again.', 'academy' ) );
		}

		$meta_key = "academy_{$course_id}lesson_video_{$topic_id}_progress";
		$stored   = \Academy\Helper::get_lesson_video_progress( $user_id, $course_id, $topic_id );

		$duration = max( 0, (float) ( $payload_data['duration'] ?? 0 ) );
		if ( $duration <= 0 ) {
			$duration = $stored['duration'];
		}

		// Last position: where playback resumes. Never past the end of the media.
		$position = max( 0, (float) ( $payload_data['position'] ?? 0 ) );
		if ( $duration > 0 ) {
			$position = min( $position, $duration );
		}

		// Max watched time only ever grows. A student who comes back and scrubs
		// to an earlier point must not lose how far they had already got, or the
		// seek lock would slide back with them.
		$furthest = max( 0, (float) ( $payload_data['furthest'] ?? 0 ) );
		if ( $duration > 0 ) {
			$furthest = min( $furthest, $duration );
		}
		$furthest = max( $furthest, $stored['furthest'] );

		// Derived from the merged value rather than trusted from the request, and
		// likewise never lowered.
		$percent = $duration > 0 ? (int) min( 100, round( $furthest / $duration * 100 ) ) : $stored['percent'];
		$percent = max( $percent, $stored['percent'] );

		// Watched through to the end. Sticky: once true, it stays true. Derived
		// from the max watched time (which the player only advances by playing,
		// never by seeking), so a client can't claim it by jumping to the last frame.
		$is_completed = $stored['is_completed']
			|| ( $duration > 0 && $furthest >= $duration - self::VIDEO_END_TOLERANCE_SECONDS );

		update_user_meta(
			$user_id,
			$meta_key,
			array(
				'position'     => $position,
				'furthest'     => $furthest,
				'duration'     => $duration,
				'percent'      => $percent,
				'is_completed' => $is_completed,
				'updated'      => \Academy\Helper::get_time(),
			)
		);

		$threshold      = \Academy\Helper::get_lesson_video_rules( $topic_id )['threshold'];
		$watch_complete = ( $threshold <= 0 ) || ( $percent >= $threshold );
		$just_completed = false;

		if ( $threshold > 0 && $percent >= $threshold ) {
			// Reaching the threshold only unlocks "Mark as complete". The lesson is
			// completed for the student only when "Auto Complete Topic" is on.
			update_user_meta( $user_id, "academy_{$course_id}lesson_video_{$topic_id}_completed", 1 );
			if ( \Academy\Helper::is_auto_complete_topic() ) {
				$just_completed = $this->auto_complete_lesson_topic( $user_id, $course_id, $topic_id );
			}
		}

		wp_send_json_success(
			array(
				'percent'        => $percent,
				'furthest'       => $furthest,
				'is_completed'   => $is_completed,
				'threshold'      => $threshold,
				'watch_complete' => $watch_complete,
				'just_completed' => $just_completed,
			)
		);
	}

	/**
	 * Persist dwell time on an opaque third-party video embed (Wistia,
	 * Vidyard, Twitch, SoundCloud, Mixcloud, Facebook, Kaltura, …) — the only
	 * signal available for a cross-origin iframe KodezenPlayer can't natively
	 * drive. Gates completion on elapsed seconds instead of the
	 * percent-of-duration threshold the native players use.
	 *
	 * @param array $payload_data
	 */
	public function save_external_video_dwell( $payload_data ) {
		$payload = Sanitizer::sanitize_payload(
			array(
				'course_id' => 'integer',
				'topic_id'  => 'integer',
			),
			$payload_data
		);

		$user_id   = (int) get_current_user_id();
		$course_id = $payload['course_id'] ?? 0;
		$topic_id  = $payload['topic_id'] ?? 0;

		if ( ! $user_id || ! $course_id || ! $topic_id ) {
			wp_send_json_error( __( 'Invalid data. Please try again.', 'academy' ) );
		}

		$dwell_seconds = max( 0, (float) ( $payload_data['dwell_seconds'] ?? 0 ) );

		update_user_meta(
			$user_id,
			"academy_{$course_id}lesson_video_{$topic_id}_progress",
			array(
				'dwell_seconds' => $dwell_seconds,
				'updated'       => \Academy\Helper::get_time(),
			)
		);

		$threshold      = \Academy\Helper::get_lesson_video_rules( $topic_id )['min_watch_seconds'];
		$watch_complete = ( $threshold <= 0 ) || ( $dwell_seconds >= $threshold );
		$just_completed = false;

		if ( $threshold > 0 && $dwell_seconds >= $threshold ) {
			// Same rule as the percent threshold: only auto-complete when "Auto
			// Complete Topic" is on.
			update_user_meta( $user_id, "academy_{$course_id}lesson_video_{$topic_id}_completed", 1 );
			if ( \Academy\Helper::is_auto_complete_topic() ) {
				$just_completed = $this->auto_complete_lesson_topic( $user_id, $course_id, $topic_id );
			}
		}

		wp_send_json_success(
			array(
				'dwell_seconds'  => $dwell_seconds,
				'threshold'      => $threshold,
				'watch_complete' => $watch_complete,
				'just_completed' => $just_completed,
			)
		);
	}

	/**
	 * Add a lesson topic to the student's completed list (idempotent) and fire
	 * the standard completion hook so certificates/progress update normally.
	 * Returns true only when this call is what completed it.
	 *
	 * @param int $user_id
	 * @param int $course_id
	 * @param int $topic_id
	 */
	private function auto_complete_lesson_topic( $user_id, $course_id, $topic_id ) {
		if ( ! \Academy\Helper::is_enrolled( $course_id, $user_id ) ) {
			return false;
		}

		$option_name = 'academy_course_' . $course_id . '_completed_topics';
		$saved       = (array) json_decode( get_user_meta( $user_id, $option_name, true ), true );

		if ( isset( $saved['lesson'][ $topic_id ] ) ) {
			return false;
		}

		$saved['lesson'][ $topic_id ] = \Academy\Helper::get_time();
		update_user_meta( $user_id, $option_name, wp_json_encode( $saved ) );
		do_action( 'academy/frontend/after_mark_topic_complete', 'lesson', $course_id, $topic_id, $user_id );

		return true;
	}

	public function sanitize_video_source( $source, $url ) {
		switch ( $source ) {
			case 'embedded':
				return \Academy\Helper::sanitize_video_embed( wp_unslash( (string) $url ) );

			case 'short_code':
				return \Academy\Helper::sanitize_video_shortcode( wp_unslash( $url ) );

			default:
				// An addon plugin can sanitize its own source type (CSV import).
				return apply_filters( 'academy/lesson/sanitize_video_source_url', \Academy\Helper::sanitize_video_url( wp_unslash( $url ) ), $source, $url );
		}
	}
}
