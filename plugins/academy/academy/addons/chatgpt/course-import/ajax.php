<?php
namespace AcademyChatgpt\CourseImport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Classes;
use Academy\Classes\Sanitizer;
use Academy\Classes\AbstractAjaxHandler;
use Exception;

class Ajax extends AbstractAjaxHandler {
	protected $namespace = ACADEMY_PLUGIN_SLUG;
	public function __construct() {
		$this->actions = [
			'course_importer' => [
				'callback' => [ $this, 'course_importer' ],
				'payload'  => array(
					'data' => 'json_string',
					'course_id' => 'integer',
					'thumbnail_id' => 'integer',
				),
				'capability' => 'read',
			],
			'quiz_importer' => [
				'callback' => [ $this, 'quiz_importer' ],
				'payload'  => array(
					'data' => 'json_string',
					'quiz_id' => 'integer',
				),
				'capability' => 'read',
			],
			'assignment_importer' => [
				'callback' => [ $this, 'assignment_importer' ],
				'payload'  => array(
					'data' => 'json_string',
					'assignment_id' => 'integer',
				),
				'capability' => 'read',
			],
		];
	}

	public function course_importer( $payload_data ) {
		$payload = Sanitizer::sanitize_payload( [
			'data' => 'array',
		], [ 'data' => json_decode( $payload_data['data'] ?? '{}', true ) ] );

		$course_id = absint( $payload_data['course_id'] ?? 0 );
		$thumbnail_id = absint( $payload_data['thumbnail_id'] ?? 0 );

		if ( ! self::can_write( $course_id, 'academy_courses' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'academy' ) ], 401 );
		}

		try {
			$id = ( new Importers\Course( $payload['data'] ?? [], $course_id, $thumbnail_id ) )->insert();
			wp_send_json_success( [
				'message' => __( 'Success!', 'academy' ),
				'course_id' => $id,
			] );
		} catch ( Exception $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 422 );
		}
	}

	public function quiz_importer( $payload_data ) {
		$payload = Sanitizer::sanitize_payload( [
			'data' => 'array',
		], [ 'data' => json_decode( $payload_data['data'] ?? '{}', true ) ] );

		$quiz_id = absint( $payload_data['quiz_id'] ?? 0 );

		if ( ! self::can_write( $quiz_id, 'academy_quiz' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'academy' ) ], 401 );
		}

		try {
			$id = ( new Importers\Quiz(
				$payload['data']['title'] ?? '',
				'',
				$payload['data']['questions'] ?? [],
				$quiz_id
			) )->insert();
			wp_send_json_success( [
				'message' => __( 'Success!', 'academy' ),
				'quiz_id' => $id,
			] );
		} catch ( Exception $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 422 );
		}
	}

	public function assignment_importer( $payload_data ) {
		$payload = Sanitizer::sanitize_payload( [
			'data' => 'array',
		], [ 'data' => json_decode( $payload_data['data'] ?? '{}', true ) ] );

		$assignment_id = absint( $payload_data['assignment_id'] ?? 0 );

		if ( ! self::can_write( $assignment_id, 'academy_assignments' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'academy' ) ], 401 );
		}

		try {
			$id = ( new Importers\Assignment(
				$payload['data'] ?? [],
				$assignment_id
			) )->insert();
			wp_send_json_success( [
				'message' => __( 'Success!', 'academy' ),
				'assignment_id' => $id,
			] );
		} catch ( Exception $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 422 );
		}
	}

	/**
	 * Whether the current user may import into a post: create a new one (ID 0),
	 * or overwrite an existing one they own.
	 *
	 * The post type must match, so an ID can never turn another post into a
	 * course, quiz or assignment.
	 *
	 * @param int    $post_id   Post being overwritten, or 0 for a new one.
	 * @param string $post_type Post type the importer writes.
	 * @return bool
	 */
	public static function can_write( int $post_id, string $post_type ): bool {
		$capabilities = [
			'academy_courses'     => 'edit_academy_courses',
			'academy_quiz'        => 'edit_academy_quizzes',
			'academy_assignments' => 'edit_academy_assignments',
		];
		$is_admin = current_user_can( 'manage_options' );

		if ( ! isset( $capabilities[ $post_type ] ) || ( ! $is_admin && ! current_user_can( $capabilities[ $post_type ] ) ) ) {
			return false;
		}

		if ( ! $post_id ) {
			return true;
		}

		if ( get_post_type( $post_id ) !== $post_type ) {
			return false;
		}

		if ( $is_admin ) {
			return true;
		}

		// Assigned instructors manage a course; quizzes and assignments stay
		// with their author, as in the REST API.
		if ( 'academy_courses' === $post_type ) {
			return \Academy\Helper::current_user_can_manage_course( $post_id );
		}

		return (int) get_post_field( 'post_author', $post_id ) === get_current_user_id();
	}
}
