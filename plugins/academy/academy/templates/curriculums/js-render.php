<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

		$academy_user_id = get_current_user_id();
		$academy_course_id = get_the_ID();
		$academy_enrolled  = \Academy\Helper::is_enrolled( $academy_course_id, $academy_user_id );
		$academy_is_administrator = current_user_can( 'manage_options' );
		$academy_is_instructor    = \Academy\Helper::is_instructor_of_this_course( $academy_user_id, $academy_course_id );
		$academy_is_public_course = \Academy\Helper::is_public_course( $academy_course_id );
		$academy_lesson_content_width = \Academy\Helper::get_settings( 'lesson_content_width' );
		$academy_lesson_content_width_unit = \Academy\Helper::get_settings( 'lesson_content_width_unit' );
		$academy_is_hp_lesson = \Academy\Helper::get_settings( 'academy_is_hp_lesson_active', false ) ? false : true;
		$academy_lesson_autoplay = \Academy\Helper::get_settings( 'lesson_self_hosted_video_autoplay', true );
		$academy_is_topics_accessible = $academy_is_administrator || $academy_enrolled || $academy_is_instructor || $academy_is_public_course;
		$academy_is_reviewed = \Academy\Helper::get_review_by_user( $academy_user_id, $academy_course_id ) ? true : false;
		// Reviews on for this course, and a learner the server would take a review
		// from (enrolled, or an admin). Progress is checked live in the browser.
		$academy_can_submit_review = $academy_user_id
			&& (bool) \Academy\Helper::get_settings( 'is_enabled_course_review', true )
			&& ! get_post_meta( $academy_course_id, 'academy_is_disabled_course_review', true )
			&& ( $academy_is_administrator || $academy_enrolled );
		// Learn page layout (admin-global, composable). Validate against allowed values.
		$academy_learn_nav   = \Academy\Helper::get_settings( 'learn_page_nav_placement', 'right' );
		$academy_learn_width = \Academy\Helper::get_settings( 'learn_page_layout_width', 'standard' );
		$academy_learn_panel = \Academy\Helper::get_settings( 'learn_page_show_side_panel', false );
		$academy_learn_nav   = in_array( $academy_learn_nav, array( 'left', 'right', 'top', 'hidden', 'bottom' ), true ) ? $academy_learn_nav : 'right';
		$academy_learn_width = in_array( $academy_learn_width, array( 'standard', 'wide', 'focused' ), true ) ? $academy_learn_width : 'standard';
		$academy_learn_panel = $academy_learn_panel ? 'on' : 'off';
		$academy_learn_content_header = \Academy\Helper::get_settings( 'learn_page_show_content_header', true ) ? 'on' : 'off';
		$academy_learn_sidebar_open  = \Academy\Helper::get_settings( 'learn_page_sidebar_default_open', true ) ? '1' : '0';
		$academy_learn_sidebar_pos   = \Academy\Helper::get_settings( 'learn_page_sidebar_position', 'left' );
		$academy_learn_sidebar_pos   = in_array( $academy_learn_sidebar_pos, array( 'left', 'right' ), true ) ? $academy_learn_sidebar_pos : 'left';
		$academy_learn_content_load  = \Academy\Helper::get_settings( 'learn_page_content_load', 'ajax' );
		$academy_learn_content_load  = in_array( $academy_learn_content_load, array( 'ajax', 'reload' ), true ) ? $academy_learn_content_load : 'ajax';
		$academy_learn_mark_complete = \Academy\Helper::get_settings( 'learn_page_show_mark_complete', true ) ? 'on' : 'off';
		$academy_learn_theme_toggle   = \Academy\Helper::get_settings( 'learn_page_learner_theme_toggle', true ) ? 'on' : 'off';
		$academy_learn_width_toggle   = \Academy\Helper::get_settings( 'learn_page_learner_width_toggle', true ) ? 'on' : 'off';
		// Learn page theme (light/dark). 'system' can't be resolved server-side; the
		// bootstrap script printed inside the wrapper below resolves it on first paint.
		//
		// That script mirrors the resolved theme onto <body> as well as the wrap:
		// react-modal (and anything else portalling via ReactDOM.createPortal) appends
		// its markup as a direct child of <body>, outside the wrap, so without it
		// portaled content never inherits the dark-mode CSS variable overrides — those
		// are only ever scoped to descendants of the wrap or of <body> itself. See
		// includes/classes/global-css.php.
		//
		// Keep that script comment-free: an HTML minifier collapses it onto one line,
		// and a `//` comment would then swallow the rest of it.
		$academy_learn_theme = \Academy\Helper::get_settings( 'learn_page_theme_mode', 'light' );
		$academy_learn_theme = in_array( $academy_learn_theme, array( 'light', 'dark', 'system' ), true ) ? $academy_learn_theme : 'light';
		// Customize → Learn Page colours. Printed outside the wrap: React
		// replaces everything inside it on mount.
		$academy_learn_colors_css = \Academy\LearnPage\Settings::classic_css( \Academy\LearnPage\Settings::get()['colors'] );
?>
		<?php if ( $academy_learn_colors_css ) : ?>
			<style id="academy-learn-colors"><?php echo wp_strip_all_tags( $academy_learn_colors_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex colours only (Settings::colors()); fixed selectors. ?></style>
		<?php endif; ?>
		<div
			id="academyLessonsWrap"
			class="academy-lessons" 
			data-course-title="<?php echo esc_attr( get_the_title() ); ?>" 
			data-course-id="<?php echo esc_attr( get_the_ID() ); ?>" 
			data-course-permalink="<?php echo esc_url( get_the_permalink() ); ?>"
			data-exit-permalink="<?php echo esc_url( apply_filters( 'academy/templates/learn_page_exit_permalink', get_the_permalink() ) ); ?>"
			data-enabled-course-qa="<?php echo esc_attr( get_post_meta( get_the_ID(), 'academy_is_enabled_course_qa', true ) ); ?>"
			data-enabled-course-announcements="<?php echo esc_attr( get_post_meta( get_the_ID(), 'academy_is_enabled_course_announcements', true ) ); ?>"
			data-enabled-course-lesson-comment="<?php echo esc_attr( \Academy\Helper::get_settings( 'is_enabled_academy_lessons_comment', true ) ); ?>"
			data-lesson-content-width="<?php echo esc_attr( $academy_lesson_content_width ); ?>"
			data-lesson-content-width-unit="<?php echo esc_attr( $academy_lesson_content_width_unit ); ?>"
			data-enabled-hp-lesson="<?php echo esc_attr( $academy_is_hp_lesson ); ?>"
			data-enabled-lesson-auto-play="<?php echo esc_attr( $academy_lesson_autoplay ); ?>"
			data-enabled-youtube-captions="<?php echo \Academy\Helper::is_youtube_captions_enabled( $academy_course_id ) ? '1' : '0'; ?>"
			data-course-type="<?php echo esc_attr( \Academy\Helper::get_course_type( $academy_course_id ) ); ?>"
			data-is-completed-course="<?php echo esc_attr( \Academy\Helper::is_completed_course( get_the_ID(), get_current_user_id() ) ); ?>"
			data-auto-load-next-lesson="<?php echo esc_attr( \Academy\Helper::is_auto_load_next_lesson() ); ?>"
			data-auto-complete-topic="<?php echo esc_attr( \Academy\Helper::is_auto_complete_topic() ); ?>"
			data-is-favorite="<?php echo esc_attr( \Academy\Helper::is_favorite_course( get_the_ID() ) ); ?>"
			data-topics-accessible="<?php echo esc_attr( $academy_is_topics_accessible ); ?>"
			data-enabled-academy-lesson-video-skip="<?php echo esc_attr( \Academy\Helper::get_settings( 'is_disabled_lessons_video_skip', true ) ); ?>"
			data-enabled-header-footer="<?php echo esc_attr( \Academy\Helper::get_settings( 'is_enabled_lessons_theme_header_footer', false ) ); ?>"
			data-is-enabled-course-popup-review="<?php echo esc_attr( \Academy\Helper::get_settings( 'is_enabled_course_popup_review', false ) ); ?>"
			data-minimum-course-completion-on-review="<?php echo esc_attr( \Academy\Helper::get_settings( 'minimum_course_completion_on_review', 0 ) ); ?>"
			data-is-user-reviewed-on-course="<?php echo esc_attr( $academy_is_reviewed ); ?>"
			data-can-submit-review="<?php echo $academy_can_submit_review ? '1' : ''; ?>"
			data-academy-nav="<?php echo esc_attr( $academy_learn_nav ); ?>"
			data-academy-width="<?php echo esc_attr( $academy_learn_width ); ?>"
			data-academy-panel="<?php echo esc_attr( $academy_learn_panel ); ?>"
			data-academy-content-header="<?php echo esc_attr( $academy_learn_content_header ); ?>"
			data-academy-mark-complete="<?php echo esc_attr( $academy_learn_mark_complete ); ?>"
			data-academy-theme-toggle="<?php echo esc_attr( $academy_learn_theme_toggle ); ?>"
			data-academy-width-toggle="<?php echo esc_attr( $academy_learn_width_toggle ); ?>"
			data-sidebar-default-open="<?php echo esc_attr( $academy_learn_sidebar_open ); ?>"
			<?php if ( \Academy\Design\Preview::is_preview() ) : ?>
			data-academy-design-preview="1"
			<?php endif; ?>
			data-academy-sidebar-position="<?php echo esc_attr( $academy_learn_sidebar_pos ); ?>"
			data-academy-content-load="<?php echo esc_attr( $academy_learn_content_load ); ?>"
			data-academy-theme="<?php echo esc_attr( $academy_learn_theme ); ?>"
		>
			<?php ob_start(); ?>
				(function () {
					try {
						var active = JSON.parse( window.sessionStorage.getItem( 'academy_quiz_active_<?php echo (int) $academy_user_id; ?>' ) || 'null' );
						var here = window.location.pathname + window.location.hash.split( '?' )[0];
						if ( ( active && active.url === here ) || /[?&]quiz_attempt=\d+/.test( window.location.hash ) ) {
							document.body.classList.add( 'academy-quiz-restoring' );
							window.setTimeout( function () { document.body.classList.remove( 'academy-quiz-restoring' ); }, 15000 );
						}
					} catch ( e ) {}
				})();
			<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
			<?php
				$academy_preloader = apply_filters( 'academy/preloader', academy_get_preloader_html() );
				echo wp_kses_post( $academy_preloader );
			?>
		</div>
