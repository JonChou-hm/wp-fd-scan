<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// load lesson title if it is enabled
if ( \Academy\Helper::get_settings( 'is_enabled_lessons_content_title' ) ) {
	\Academy\Helper::get_template( 'curriculums/lesson/title.php', [ 'lesson' => $lesson ] );
}

$status = isset( $lesson->lesson_status ) ? $lesson->lesson_status : '';// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$academy_has_video = ! empty( $lesson_meta['video_source']['type'] ) && 'publish' === $status;
$academy_has_featured_image = 'publish' === $status && ! empty( $lesson_meta['featured_media'] );

if ( $academy_has_video ) {
	$academy_template_path = '';
	$academy_template_args = [];

	// Providers the custom lesson player renders + tracks (resume + watch-gate).
	$academy_provider = '';
	$academy_src      = '';
	$academy_hash     = '';

	switch ( $lesson_meta['video_source']['type'] ) {
		// The player takes the bare video id for these (as the React player
		// gets it from the lesson AJAX response), not the saved page URL.
		case 'youtube':
			$academy_provider = 'youtube';
			$academy_src      = (string) \Academy\Helper::youtube_id_from_url( $lesson_meta['video_source']['url'] );
			break;

		case 'vimeo':
			$academy_provider = 'vimeo';
			$academy_src      = (string) \Academy\Helper::vimeo_id_from_url( $lesson_meta['video_source']['url'] );
			// Unlisted/private videos won't embed without their privacy hash.
			$academy_hash     = \Academy\Helper::vimeo_hash_from_url( $lesson_meta['video_source']['url'] );
			break;

		case 'html5':
			$academy_provider = 'html5';
			$academy_src      = wp_get_attachment_url( $lesson_meta['video_source']['id'] );
			break;

		case 'external':
			$academy_video = $lesson_meta['video_source'];
			// first check external URL contain html5 video or not
			if ( \Academy\Helper::is_html5_video_link( $academy_video['url'] ) ) {
				$academy_embed_url        = \Academy\Helper::get_basic_url_to_embed_url( $academy_video['url'] );
				$academy_provider = 'html5';
				$academy_src      = ( isset( $academy_embed_url['url'] ) && ! empty( $academy_embed_url['url'] ) ) ? $academy_embed_url['url'] : $academy_video['url'];
			} else {
				$academy_template_path = 'curriculums/lesson/external.php';
				$academy_template_args = \Academy\Helper::get_basic_url_to_embed_url( $academy_video['url'] );
			}
			break;
		case 'embedded':
			$academy_video = $lesson_meta['video_source'];
			$academy_host_url = \Academy\Helper::generate_video_embed_url( $academy_video['url'] );
			$path = 'external.php';// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			if ( $academy_video['url'] === $academy_host_url ) {
				$path  = 'embedded.php';// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
			$academy_template_path = 'curriculums/lesson/' . $path;
			$academy_template_args = \Academy\Helper::get_basic_url_to_embed_url( $academy_video['url'] );
			break;
		case 'short_code':
			$academy_short_code = \Academy\Helper::sanitize_video_shortcode( stripslashes( $lesson_meta['video_source']['url'] ) );
			$academy_template_path = 'curriculums/lesson/shortcode.php';
			$academy_template_args = [ 'shortcode' => $academy_short_code ];
			break;
		case 'offline':
		case 'online':
			$academy_template_path = 'curriculums/lesson/online.php';
			$academy_meta = ! empty( $lesson_meta['video_source']['url'] ) ? $lesson_meta['video_source']['url'] : \Academy\Helper::get_settings( 'lesson_offline_class_address' );
			$academy_template_args = [ 'meta' => $academy_meta ];
			break;
		default:
			// An addon plugin can supply the template for its own source type:
			// [ 'template' => 'path.php', 'args' => [] ] (resolved via get_template()).
			$academy_custom_template = apply_filters( 'academy/lesson/video_template', null, $lesson_meta['video_source'], $lesson );
			if ( is_array( $academy_custom_template ) && ! empty( $academy_custom_template['template'] ) ) {
				$academy_template_path = $academy_custom_template['template'];
				$academy_template_args = isset( $academy_custom_template['args'] ) ? (array) $academy_custom_template['args'] : [];
			}
			break;
	}//end switch

	// Route controllable providers through the shared lesson-player template,
	// injecting the student's resume position + the completion-gate config.
	if ( $academy_provider ) {
		$academy_user_id  = (int) get_current_user_id();
		$academy_progress = \Academy\Helper::get_lesson_video_progress( $academy_user_id, $course_id, $lesson->ID );
		$academy_rules    = \Academy\Helper::get_lesson_video_rules( $lesson->ID );
		// The lesson thumbnail doubles as the video poster — the player shows it
		// for embedded providers too, not just html5.
		$academy_poster = ! empty( $lesson_meta['featured_media'] )
			? (string) wp_get_attachment_url( $lesson_meta['featured_media'] )
			: '';

		$academy_template_path = 'curriculums/lesson/academy-player.php';
		$academy_template_args = [
			'provider'  => $academy_provider,
			'src'       => $academy_src,
			'hash'      => $academy_hash,
			'course_id' => $course_id,
			'topic_id'  => $lesson->ID,
			'next_url'  => $next_topic_play_url,
			'resume'    => $academy_progress['position'],
			'furthest'  => $academy_progress['furthest'],
			'threshold' => $academy_rules['threshold'],
			// A video already watched through to the end is free to scrub.
			'lock_seek' => ( $academy_rules['prevent_skip'] && ! $academy_progress['is_completed'] ),
			'poster'    => $academy_poster,
			// Lessons live in their own table, so the title comes off the row —
			// get_the_title() would resolve against wp_posts and return nothing.
			'title'     => isset( $lesson->lesson_title ) ? $lesson->lesson_title : '',
			// "Auto Play (HTML5 Videos)" — scoped to self-hosted media, matching
			// the setting's own wording; embeds keep their click-to-start.
			// CC button for YouTube's own captions ("YouTube Captions" setting).
			'native_captions' => ( 'youtube' === $academy_provider && \Academy\Helper::is_youtube_captions_enabled( $course_id ) ),
			'autoplay'  => ( 'html5' === $academy_provider && \Academy\Helper::get_settings( 'lesson_self_hosted_video_autoplay', true ) ),
			// Subtitle file (.vtt) the player shows as captions.
			'subtitle'  => \Academy\Helper::get_video_subtitle_url( $lesson_meta['video_source'] ),
		];
	}//end if

	if ( $academy_template_path ) {
		\Academy\Helper::get_template( $academy_template_path, $academy_template_args );
	}

	// featured image
} elseif ( $academy_has_featured_image ) {
	\Academy\Helper::get_template( 'curriculums/lesson/featured-image.php', [ 'url' => wp_get_attachment_url( $lesson_meta['featured_media'] ) ] );
}//end if

// content
$academy_content = '';
if ( 'publish' === $status ) {
	$academy_content = \Academy\Helper::get_content_html( stripslashes( $lesson->lesson_content ) );
}

// Lesson has no video, no featured image, and no written content — the React
// player shows a "Content Not Found!" state for this same case (TextContent
// component); the PHP path had nothing, leaving a blank content area.
if ( ! $academy_has_video && ! $academy_has_featured_image && '' === trim( wp_strip_all_tags( $academy_content ) ) ) {
	\Academy\Helper::get_template( 'curriculums/not-found.php' );
	return;
}

\Academy\Helper::get_template( 'curriculums/lesson/content.php', [ 'content' => $academy_content ] );

// attachment
$attachment_ids = 'publish' === $status ? \Academy\Helper::get_lesson_attachment_ids( (int) $lesson->ID, (array) $lesson_meta ) : [];
if ( ! empty( $attachment_ids ) ) {
	\Academy\Helper::get_template( 'curriculums/lesson/attachment.php', [
		'attachment_id'  => $attachment_ids[0],
		'attachment_ids' => $attachment_ids,
	] );
}
