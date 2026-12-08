<?php
namespace Academy\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Throwable;
use Academy\Lesson\LessonApi\Lesson as LessonApi;
trait Lessons {

	public static function get_lessons( $offset = 0, $per_page = -1, $author_id = 0, $search_keyword = '', $lesson_status = '' ) {
		$lessons = LessonApi::get( $offset, $per_page, $author_id, $search_keyword, $lesson_status, true );
		$data = [];
		$total = count( $lessons );
		if ( $total > 0 ) {
			foreach ( $lessons as $lesson ) {
				$data[] = (object) $lesson->get_data();
			}
		}

		return $data;
	}

	public static function get_lesson( int $ID, bool $return_array = false ) {
		try {
			$lesson = LessonApi::get_by_id( $ID, true );
			return $return_array ? $lesson->get_data() : (object) $lesson->get_data();
		} catch ( Throwable $e ) {
			return null;
		}
	}
	public static function get_lesson_slug( int $ID ) {
		$slug = LessonApi::get_lesson_slug( $ID );
		if ( '' !== (string) $slug ) {
			return $slug;
		}

		// A lesson still kept as a post: it has not been moved into Academy's
		// lessons table yet, so its slug is the post's own.
		$post = get_post( $ID );

		return $post && 'academy_lessons' === $post->post_type ? $post->post_name : $slug;
	}
	public static function get_lesson_title( int $ID ) {
		return LessonApi::get_lesson_title( $ID );
	}
	public static function get_lesson_meta_data( int $ID ): array {
		return LessonApi::get_lesson_meta_data( $ID );
	}
	public static function get_lesson_meta( int $ID, string $meta_key ) {
		return LessonApi::get_lesson_meta( $ID, $meta_key );
	}

	/**
	 * Every file attached to a lesson, in display order.
	 *
	 * Core only knows the single `attachment` meta; the Multimedia Attachment
	 * add-on (Pro) filters this to return the lesson's full `attachments`
	 * list. Download checks and the learn page both go through here.
	 *
	 * @param int        $lesson_id Lesson ID.
	 * @param array|null $meta      Already-loaded lesson meta, to skip a lookup.
	 * @return int[]
	 */
	public static function get_lesson_attachment_ids( int $lesson_id, ?array $meta = null ): array {
		$single = is_array( $meta ) ? ( $meta['attachment'] ?? 0 ) : self::get_lesson_meta( $lesson_id, 'attachment' );
		$ids    = $single ? [ absint( $single ) ] : [];
		$ids    = (array) apply_filters( 'academy/lesson/attachment_ids', $ids, $lesson_id, $meta );

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	public static function get_lesson_video_duration( $lesson_id ) {
		if ( $lesson_id ) {
			$video_duration = self::get_lesson_meta( $lesson_id, 'video_duration' );
			if ( empty( $video_duration ) ) {
				return '';
			}
			$duration = is_array( $video_duration ) ? $video_duration : json_decode( $video_duration, true );

			if ( is_array( $duration ) && ( ! empty( $duration['hours'] ) || ! empty( $duration['minutes'] ) || ! empty( $duration['seconds'] ) ) ) {
				$video_duration = array_map(function ( $number ) {
					return sprintf( '%02d', $number );
				}, $duration);
				return implode( ':', $video_duration );
			}
			return '';
		}
		return '';
	}

	/**
	 * Whether lesson videos from YouTube get a CC button that turns YouTube's
	 * own captions on and off. Off by default; captions start off even when on.
	 * A lesson with an uploaded subtitle file keeps using that file instead.
	 *
	 * @param int $course_id Course the lesson is played in.
	 * @return bool
	 */
	public static function is_youtube_captions_enabled( $course_id = 0 ): bool {
		/**
		 * Filters whether YouTube lessons offer the CC button.
		 *
		 * @param bool $enabled   The "YouTube Captions" learn page setting.
		 * @param int  $course_id Course the lesson is played in (0 when unknown).
		 */
		return (bool) apply_filters(
			'academy/lesson/youtube_captions_enabled',
			(bool) self::get_settings( 'is_enabled_youtube_captions', false ),
			(int) $course_id
		);
	}

	/**
	 * The video rules that apply to one lesson. A rule set on the lesson itself
	 * (the `video_rules` meta, from the lesson editor) wins; anything left unset
	 * there follows the Learn Page settings.
	 *
	 * `prevent_skip` is the final answer to "may a student seek past what they
	 * have watched?". The global "Prevent Video Skipping" setting only blocks it
	 * while a watch percentage is required; a lesson that turns it on blocks it
	 * either way.
	 *
	 * @param int $lesson_id Lesson ID.
	 * @return array{threshold: int, prevent_skip: bool, min_watch_seconds: int}
	 */
	public static function get_lesson_video_rules( $lesson_id ): array {
		$own = $lesson_id ? self::get_lesson_meta( (int) $lesson_id, 'video_rules' ) : [];
		$own = is_array( $own ) ? $own : [];

		$threshold = (int) ( $own['threshold'] ?? self::get_settings( 'lessons_video_completion_threshold' ) );

		if ( isset( $own['prevent_skip'] ) ) {
			$prevent_skip = 'on' === $own['prevent_skip'];
		} else {
			$prevent_skip = $threshold > 0 && self::get_settings( 'is_disabled_lessons_video_skip' );
		}

		$rules = [
			// Percentage of the video to watch before completion (0: none).
			'threshold'         => $threshold,
			'prevent_skip'      => (bool) $prevent_skip,
			// Seconds an embed without playback tracking must stay open (0: none).
			'min_watch_seconds' => (int) ( $own['min_watch_seconds'] ?? self::get_settings( 'external_video_min_watch_seconds' ) ),
		];

		/**
		 * Filters the video rules of one lesson.
		 *
		 * @param array $rules     `threshold`, `prevent_skip`, `min_watch_seconds`.
		 * @param int   $lesson_id Lesson ID.
		 */
		return (array) apply_filters( 'academy/lesson/video_rules', $rules, (int) $lesson_id );
	}

	/**
	 * A student's saved watch progress for one lesson video, normalised.
	 *
	 * Storage keys map to the feature's vocabulary as: `furthest` is the
	 * max-watched-time (only ever grows), `position` is the last position
	 * (the resume point) and `is_completed` flips once, when the video has
	 * been watched through to its end. Records saved before `is_completed`
	 * existed count as completed when they had reached 100%.
	 *
	 * @param int $user_id   Student.
	 * @param int $course_id Course the lesson is played in.
	 * @param int $lesson_id Lesson.
	 * @return array{position: float, furthest: float, duration: float, percent: int, dwell_seconds: float, is_completed: bool}
	 */
	public static function get_lesson_video_progress( $user_id, $course_id, $lesson_id ): array {
		$progress = [
			'position'      => 0.0,
			'furthest'      => 0.0,
			'duration'      => 0.0,
			'percent'       => 0,
			'dwell_seconds' => 0.0,
			'is_completed'  => false,
		];

		if ( ! $user_id ) {
			return $progress;
		}

		$saved = get_user_meta( $user_id, "academy_{$course_id}lesson_video_{$lesson_id}_progress", true );
		if ( ! is_array( $saved ) ) {
			return $progress;
		}

		$progress['position']      = isset( $saved['position'] ) ? max( 0, (float) $saved['position'] ) : 0.0;
		$progress['furthest']      = isset( $saved['furthest'] ) ? max( 0, (float) $saved['furthest'] ) : 0.0;
		$progress['duration']      = isset( $saved['duration'] ) ? max( 0, (float) $saved['duration'] ) : 0.0;
		$progress['percent']       = isset( $saved['percent'] ) ? (int) $saved['percent'] : 0;
		$progress['dwell_seconds'] = isset( $saved['dwell_seconds'] ) ? (float) $saved['dwell_seconds'] : 0.0;
		$progress['is_completed']  = isset( $saved['is_completed'] )
			? (bool) $saved['is_completed']
			: $progress['percent'] >= 100;

		return $progress;
	}

	public static function get_total_number_of_lessons_by_instructor( int $instructor_id ): int {
		return (int) self::get_total_number_of_lessons( 'publish', $instructor_id );
	}

	public static function get_total_number_of_lessons( string $status = 'any', int $user_id = 0 ): int {
		return LessonApi::get_total_number_of_lessons( $status, $user_id );
	}

	public static function generate_unique_lesson_slug( $title ) {
		$slug = sanitize_title( $title );
		$original_slug = $slug;
		$suffix = 2;

		while ( self::is_lesson_slug_exists( $slug ) ) {
			$slug = $original_slug . '-' . $suffix;
			++$suffix;
		}

		return $slug;
	}

	public static function is_lesson_slug_exists( string $slug, ?int $id = null ): bool {
		try {
			if ( ! empty( $id ) ) {
				$lesson = LessonApi::get_by_id( $id );
				$lesson->set_data([
					'lesson_name' => $slug
				]);
			} else {
				$lesson = LessonApi::create( [
					'lesson_name' => $slug
				], [] );
			}

			return ! $lesson->is_slug_available();
		} catch ( Throwable $e ) {
			return false;
		}
		return false;
	}

	public static function get_lesson_by_slug( string $slug ): ?array {
		try {
			$lesson = LessonApi::get_by_slug( $slug );
			return $lesson->get_data();
		} catch ( Throwable $e ) {
			return null;
		}
		return null;
	}

	public static function get_lesson_by_title( string $title ): ?array {
		try {
			$lesson = LessonApi::get_by_title( $title );
			return $lesson->get_data();
		} catch ( Throwable $e ) {
			return null;
		}
		return null;
	}

	public static function get_youtube_video_id( $url ) {
		preg_match( '/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([^"&?\/ ]{11})/', $url, $matches );
		return $matches[1] ?? null;
	}
}
