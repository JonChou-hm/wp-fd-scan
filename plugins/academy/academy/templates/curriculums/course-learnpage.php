<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_course_id = \Academy\Helper::get_the_current_course_id();

// Learn page options (validate against allowed values).
$academy_learn_sidebar_pos  = \Academy\Helper::get_settings( 'learn_page_sidebar_position', 'left' );
$academy_learn_sidebar_pos  = in_array( $academy_learn_sidebar_pos, array( 'left', 'right' ), true ) ? $academy_learn_sidebar_pos : 'left';
// The curriculum is a permanent docked sidebar (no overlay/close behavior).
$academy_learn_sidebar_mode = 'push';

$academy_is_qa_enabled  = get_post_meta( $academy_course_id, 'academy_is_enabled_course_qa', true );
$academy_is_ann_enabled = get_post_meta( $academy_course_id, 'academy_is_enabled_course_announcements', true );

$academy_percentage  = \Academy\Helper::get_percentage_of_completed_topics_by_student_and_course_id( get_current_user_id(), $academy_course_id );
$academy_dash_array  = 157.08;
$academy_dash_offset = $academy_dash_array - ( $academy_percentage / 100 * $academy_dash_array );

$academy_total_topics     = \Academy\Helper::get_total_number_of_course_topics( $academy_course_id );
$academy_completed_topics = \Academy\Helper::get_total_number_of_completed_course_topics_by_course_and_student_id( $academy_course_id );
$academy_left_count       = max( $academy_total_topics - $academy_completed_topics, 0 );

$academy_course_title = get_the_title( $academy_course_id );

// Learn page theme (light/dark). 'system' can't be resolved server-side; the
// bootstrap script resolves it on first paint (same mechanism as the
// React render path in templates/curriculums/js-render.php).
//
// The script that resolves it is assets/js/learn-theme.js, enqueued by
// Assets (a file, never an inline <script>: this markup goes through wp_kses()).
$academy_learn_theme = \Academy\Helper::get_settings( 'learn_page_theme_mode', 'light' );
$academy_learn_theme = in_array( $academy_learn_theme, array( 'light', 'dark', 'system' ), true ) ? $academy_learn_theme : 'light';
?>
<?php echo \Academy\Helper::kses_rendered( do_shortcode( '[academy_course_curriculum_topbar]' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
<div class="academy-course-curriculum-wrapper" id="academyPhpLessonsWrap" data-academy-theme="<?php echo esc_attr( $academy_learn_theme ); ?>" data-sidebar-default-open="<?php echo esc_attr( \Academy\Helper::get_settings( 'learn_page_sidebar_default_open', true ) ? '1' : '0' ); ?>">
	<div class="academy-course-curriculum-contents" id="academy-course-curriculum-contents">
		<?php echo \Academy\Helper::kses_rendered( do_shortcode( '[academy_course_curriculum_content]' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
	</div>
</div>

<?php
// ---------- Course content (curriculum) drawer ----------
ob_start();
if ( $academy_total_topics > 0 ) :
	?>
	<div class="academy-lesson-sidebar-progress">
		<div class="academy-lesson-sidebar-progress__track">
			<span class="academy-lesson-sidebar-progress__fill" style="width: <?php echo esc_attr( $academy_percentage ); ?>%;"></span>
		</div>
		<div class="academy-lesson-sidebar-progress__cap">
			<b><?php echo esc_html( $academy_percentage ); ?>% <?php esc_html_e( 'complete', 'academy' ); ?></b>
			<span><?php echo esc_html( $academy_left_count ); ?> <?php esc_html_e( 'left', 'academy' ); ?></span>
		</div>
	</div>
	<?php
endif;
$academy_sidebar_progress_html = ob_get_clean();

\Academy\Helper::get_template(
	'curriculums/partials/learn-drawer.php',
	array(
		'drawer'   => 'curriculum',
		'side'     => $academy_learn_sidebar_pos,
		'mode'     => $academy_learn_sidebar_mode,
		'below_topbar' => true,
		'title'    => __( 'Course content', 'academy' ),
		'subtitle' => $academy_course_title,
		'body'     => '<div class="academy-curriculum-drawer-body">' . $academy_sidebar_progress_html . do_shortcode( '[academy_course_curriculums]' ) . '</div>',
	)
);

// ---------- Progress drawer ----------
ob_start();
?>
<div class="academy-progress-panel">
	<div class="academy-progress-panel__ring">
		<div class="academy-progressbar">
			<svg width="40" height="40" viewBox="0 0 40 40">
				<circle cx="20" cy="20" stroke-width="15px" r="25" class="academy-progressbar__circle-background"></circle>
				<circle cx="20" cy="20" stroke-width="15px" r="25" class="academy-progressbar__circle-progress" transform="rotate(-90 20 20)" style="stroke-dasharray: <?php echo esc_attr( $academy_dash_array ); ?>; stroke-dashoffset: <?php echo esc_attr( $academy_dash_offset ); ?>;"></circle>
			</svg>
			<span class="academy-progressbar__text"><?php echo esc_html( $academy_percentage ); ?>%</span>
		</div>
		<div class="academy-progress-panel__pct">
			<b><?php echo esc_html( $academy_percentage ); ?>%</b>
			<span><?php esc_html_e( 'course completed', 'academy' ); ?></span>
		</div>
	</div>
</div>
<?php
$academy_progress_body = ob_get_clean();
\Academy\Helper::get_template(
	'curriculums/partials/learn-drawer.php',
	array(
		'drawer'   => 'progress',
		'side'     => 'right',
		'title'    => __( 'Your Progress', 'academy' ),
		'subtitle' => $academy_course_title,
		'body'     => $academy_progress_body,
	)
);

// ---------- Q&A drawer ----------
if ( $academy_is_qa_enabled && is_user_logged_in() ) {
	\Academy\Helper::get_template(
		'curriculums/partials/learn-drawer.php',
		array(
			'drawer'   => 'qa',
			'side'     => 'right',
			'title'    => __( 'Questions & Answers', 'academy' ),
			'subtitle' => $academy_course_title,
			'body'     => do_shortcode( '[academy_course_questions_answers]' ),
		)
	);
}

// ---------- Notes drawer ----------
if ( \Academy\Helper::get_addon_active_status( 'notes' ) && is_user_logged_in() ) {
	\Academy\Helper::get_template(
		'curriculums/partials/learn-drawer.php',
		array(
			'drawer'   => 'notes',
			'side'     => 'right',
			'title'    => __( 'My Notes', 'academy' ),
			'subtitle' => $academy_course_title,
			'body'     => '<div id="academy-notes-mount"></div>',
		)
	);
}

// ---------- Announcements drawer ----------
if ( $academy_is_ann_enabled ) {
	\Academy\Helper::get_template(
		'curriculums/partials/learn-drawer.php',
		array(
			'drawer'   => 'announcements',
			'side'     => 'right',
			'title'    => __( 'Announcements', 'academy' ),
			'subtitle' => $academy_course_title,
			'body'     => do_shortcode( '[academy_course_announcements]' ),
		)
	);
}
