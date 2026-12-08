<?php
/**
 * Where the learner is, for the Notes drawer (PHP render path).
 *
 * The drawer is mounted once, outside the content the block learn page swaps
 * between topics, so it reads the current course / topic from this element.
 *
 * Expected args (passed via Helper::get_template):
 *
 * @var int    $course_id Course ID.
 * @var string $type      Current topic type.
 * @var int    $id        Current topic ID.
 *
 * @package Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() || ! \Academy\Helper::get_addon_active_status( 'notes' ) || empty( $course_id ) ) {
	return;
}

// Titles for the "All course" tab.
$notes_topics = array();
foreach ( (array) \Academy\Helper::get_course_curriculum( $course_id, true ) as $notes_section ) {
	foreach ( (array) ( $notes_section['topics'] ?? array() ) as $notes_topic ) {
		$notes_children = 'sub-curriculum' === ( $notes_topic['type'] ?? '' ) ? (array) ( $notes_topic['topics'] ?? array() ) : array( $notes_topic );
		foreach ( $notes_children as $notes_child ) {
			if ( ! empty( $notes_child['id'] ) ) {
				$notes_topics[ (int) $notes_child['id'] ] = array(
					'name' => (string) ( $notes_child['name'] ?? '' ),
					'type' => (string) ( $notes_child['type'] ?? '' ),
				);
			}
		}
	}
}
?>
<div
	id="academy-notes-context"
	hidden
	data-course-id="<?php echo esc_attr( $course_id ); ?>"
	data-topic-id="<?php echo esc_attr( $id ?? 0 ); ?>"
	data-topic-type="<?php echo esc_attr( $type ?? '' ); ?>"
	data-topics="<?php echo esc_attr( wp_json_encode( (object) $notes_topics ) ); ?>"
></div>
