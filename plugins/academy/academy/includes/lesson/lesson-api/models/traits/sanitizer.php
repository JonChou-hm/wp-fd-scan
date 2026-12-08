<?php
namespace Academy\Lesson\LessonApi\Models\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Sanitizer {
	public function sanitize_id( $id ) {
		return absint( $id );
	}
	public function sanitize_lesson_content( $content ) {
		// Always filtered with wp_kses(), on save and on load. The author ID
		// (null while saving) is only passed on for filter back-compat.
		$author_id = property_exists( $this, 'stored_content_author' ) ? $this->stored_content_author : null;

		// The create route slashes its data (the way wp_insert_post() expects it).
		// kses must see unslashed HTML: on slashed content it drops the JSON of
		// every block comment, so embeds, image sizes and columns lose their
		// settings. The filtered content is stored unslashed, as kses always
		// returned it here.
		if ( is_string( $content ) && ( false !== strpos( $content, '\\"' ) || false !== strpos( $content, "\\'" ) ) ) {
			return apply_filters( 'academy/allowed_learnpage_content_tags', wp_unslash( $content ), $author_id );
		}

		return apply_filters( 'academy/allowed_learnpage_content_tags', $content, $author_id );
	}
	public function sanitize_post_content( $content ) {
		return $this->sanitize_lesson_content( $content );
	}

	public function sanitize_lesson_author( $id ) {
		return absint( $id );
	}

	public function sanitize_comment_count( $id ) {
		return absint( $id );
	}

	public function sanitize_video_duration( $json ) {
		if ( is_string( $json ) ) {
			return json_decode( $json, true );
		}
		return $json;
	}

	public function sanitize_video_source( $json ) {
		if ( is_string( $json ) ) {
			$json = json_decode( $json, true );
		}
		if ( is_array( $json ) && isset( $json['type'] ) && 'short_code' === $json['type'] && isset( $json['url'] ) ) {
			$json['url'] = \Academy\Helper::sanitize_video_shortcode( wp_unslash( $json['url'] ) );
		}
		// Lets an addon plugin sanitize its own source type only, e.g.
		// 'academy/lesson/sanitize_video_source/kaltura'. Callbacks never see
		// other types' data.
		if ( is_array( $json ) && ! empty( $json['type'] ) && is_string( $json['type'] ) ) {
			return apply_filters( 'academy/lesson/sanitize_video_source/' . sanitize_key( $json['type'] ), $json );
		}
		return $json;
	}

	/**
	 * A lesson's own video rules. Only the rules the lesson sets are kept: a
	 * missing or empty value means "follow the Learn Page setting" (see
	 * Helper::get_lesson_video_rules()).
	 *
	 * @param mixed $value JSON string or array.
	 * @return array{threshold?: int, prevent_skip?: string, min_watch_seconds?: int}
	 */
	public function sanitize_video_rules( $value ) {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		$value = is_array( $value ) ? $value : [];
		$rules = [];

		if ( isset( $value['threshold'] ) && is_numeric( $value['threshold'] ) ) {
			$rules['threshold'] = min( 100, max( 0, (int) $value['threshold'] ) );
		}
		if ( isset( $value['prevent_skip'] ) && in_array( $value['prevent_skip'], [ 'on', 'off' ], true ) ) {
			$rules['prevent_skip'] = $value['prevent_skip'];
		}
		if ( isset( $value['min_watch_seconds'] ) && is_numeric( $value['min_watch_seconds'] ) ) {
			$rules['min_watch_seconds'] = max( 0, (int) $value['min_watch_seconds'] );
		}

		return $rules;
	}

	/**
	 * Lesson attachment IDs (Multimedia Attachment add-on). Stored as a JSON
	 * list; always handed back as a clean list of unique attachment IDs.
	 *
	 * @param mixed $value JSON string or array of IDs.
	 * @return int[]
	 */
	public function sanitize_attachments( $value ) {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		if ( ! is_array( $value ) ) {
			return [];
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}

	public function sanitize_drip_content( $json ) {
		if ( is_string( $json ) ) {
			return json_decode( $json, true );
		}
		return $json;
	}
}
