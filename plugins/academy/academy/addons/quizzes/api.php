<?php
namespace AcademyQuizzes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_REST_Controller as Controller;
use WP_REST_Server as Server;
use Academy\Helper;
use AcademyQuizzes\Classes\Query;
use WP_REST_Response as Response;

class API extends Controller {

	public static function init() {
		$self = new self();
		API\QuizQuestions::init();
		API\QuizAnswers::init();
		API\QuizAttempts::init();
		add_filter( 'academy/api/user/meta_values', array( $self, 'user_quiz_analytics' ) );
		add_filter( 'rest_prepare_academy_quiz', array( $self, 'add_author_name_to_rest_response' ), 10, 3 );
		add_filter( 'rest_prepare_academy_quiz', [ $self, 'decode_special_characters_from_title' ], 10, 3 );
		self::rest_api_init();
	}

	public static function rest_api_init() {
		$self            = new self();
		$self->namespace = ACADEMY_PLUGIN_SLUG . '/v1';
		$self->rest_base = 'quizzes';
		add_action( 'rest_api_init', array( $self, 'register_routes' ) );
	}

		/**
		 * Register the routes for the objects of the controller.
		 */
	public function register_routes() {
		$context_arg = array(
			'context' => $this->get_context_param( array( 'default' => 'view' ) ),
		);

		// Common ID argument schema.
		$id_arg = array(
			'description' => esc_html__( 'Unique identifier for the object.', 'academy' ),
			'type'        => 'integer',
			'required'    => true,
		);

		// Render quiz.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/render_quiz',
			array(
				array(
					'methods'             => Server::READABLE,
					'callback'            => array( $this, 'render_quiz' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array_merge(
						$context_arg,
						array(
							'quiz_id'   => $id_arg,
							'course_id' => $id_arg,
						)
					),
				),
			)
		);

		// Render quiz answers.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/render_answers',
			array(
				array(
					'methods'             => Server::READABLE,
					'callback'            => array( $this, 'render_question_answers' ),
					'permission_callback' => array( $this, 'render_answers_permissions_check' ),
					'args'                => array_merge(
						$context_arg,
						array(
							'course_id'    => $id_arg,
							'question_id'  => $id_arg,
							'question_type' => array(
								'description' => esc_html__( 'Type of the question.', 'academy' ),
								'type'        => 'string',
								'required'    => true,
							),
						)
					),
				),
			)
		);

		// Insert quiz answers (legacy URL — quiz_id in request body).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/insert_question_answers',
			array(
				array(
					'methods'             => Server::CREATABLE,
					'callback'            => array( $this, 'insert_question_answers' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $context_arg,
				),
			)
		);

		// Resume Mode: saved answer rows for an in-progress attempt, so the
		// client can rebuild its answer state after a "Resume" choice. Mirrors
		// the AJAX get_resume_attempt_answers handler in ajax/frontend.php.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/get_resume_attempt_answers',
			array(
				array(
					'methods'             => Server::READABLE,
					'callback'            => array( $this, 'get_resume_attempt_answers' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array_merge(
						$context_arg,
						array( 'attempt_id' => $id_arg )
					),
				),
			)
		);

		// Resume Mode heartbeat: persists current step + remaining timer
		// seconds independent of answering a question, so an idle student
		// resumes to an accurate position rather than a stale one. Mirrors
		// the AJAX update_resume_progress handler in ajax/frontend.php.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/update_resume_progress',
			array(
				array(
					'methods'             => Server::CREATABLE,
					'callback'            => array( $this, 'update_resume_progress' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $context_arg,
				),
			)
		);
	}

	public function permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'rest_forbidden_context',
				esc_html__( 'Sorry, you are not allowed to get quiz attempt answers.', 'academy' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$course_id = $request->get_param( 'course_id' );
		$enrolled    = \Academy\Helper::is_enrolled( $course_id, get_current_user_id() );
		$is_public = \Academy\Helper::is_public_course( $course_id );
		if ( current_user_can( 'manage_academy_instructor' ) || $enrolled || $is_public || current_user_can( 'read_academy_course' ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden_context',
			esc_html__( 'Sorry, you are not allowed to get quiz attempt answers.', 'academy' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Permission callback for render_answers: the caller must have access to the
	 * course AND the requested question must belong to a quiz in that course.
	 *
	 * @param \WP_REST_Request $request
	 * @return true|\WP_Error
	 */
	public function render_answers_permissions_check( $request ) {
		if ( is_user_logged_in() && $this->can_read_question_answers( (int) $request->get_param( 'course_id' ), (int) $request->get_param( 'question_id' ) ) ) {
			return true;
		}
		return new \WP_Error(
			'rest_forbidden_context',
			esc_html__( 'Sorry, you are not allowed to get quiz attempt answers.', 'academy' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Whether the current user may read a question's answers within a course.
	 * The question must belong to a quiz in that course, so a caller cannot pair
	 * their own course_id with a question from another course (cross-course IDOR).
	 *
	 * @param int $course_id
	 * @param int $question_id
	 * @return bool
	 */
	protected function can_read_question_answers( $course_id, $question_id ) {
		$user_id = (int) get_current_user_id();
		if ( ! $user_id || ! $course_id || ! $question_id ) {
			return false;
		}

		$question         = Query::get_quiz_question( $question_id );
		$question_quiz_id = ! empty( $question ) ? (int) $question->quiz_id : 0;
		if ( ! $question_quiz_id || ! Helper::is_course_curriculum( $course_id, $question_quiz_id, 'quiz' ) ) {
			return false;
		}

		return current_user_can( 'manage_options' )
			|| Helper::is_instructor_of_this_course( $user_id, $course_id )
			|| Helper::is_enrolled( $course_id, $user_id )
			|| Helper::is_public_course( $course_id );
	}

	public function user_quiz_analytics( $values ) {
		$values['total_quizzes'] = Query::get_total_number_of_quizzes_by_instructor_id( get_current_user_id() );
		return $values;
	}
	public function add_author_name_to_rest_response( $item, $post, $request ) {
		$author_data = get_userdata( $item->data['author'] );
		$item->data['author_name'] = $author_data->display_name;
		return $item;
	}
	public function decode_special_characters_from_title( $item, $post, $request ) {
		$item->data['title']['rendered'] = html_entity_decode( $item->data['title']['rendered'] );
		return $item;
	}

	public function render_quiz( $request ) {
		$quiz_id = $request->get_param( 'quiz_id' );
		$course_id = $request->get_param( 'course_id' );
		$user_id   = (int) get_current_user_id();

		if ( ! $quiz_id || ! $course_id ) {
			return new Response( array( 'error' => esc_html__( 'Quiz ID and Course ID is required to parameter.', 'academy' ) ), 400 );
		}

		$has_permission = Helper::has_permission_to_access_curriculum( $course_id, $user_id, $quiz_id, 'quiz' );

		if ( $has_permission ) {
			do_action( 'academy_quizzes/before_render_quiz', $course_id, $quiz_id, $user_id );
			$question_order = get_post_meta( $quiz_id, 'academy_quiz_questions_order', true );
			// A quiz whose Settings step was never saved has no order; the form
			// defaults to random, so do the same instead of failing to load.
			$question_order = $question_order ? $question_order : 'rand';
			$questions = Query::get_questions_by_quid_id( $quiz_id, $question_order );

			// type casting
			foreach ( $questions as &$question ) {
				$question->question_id = (int) $question->question_id;
				$question->quiz_id = (int) $question->quiz_id;
				$question->question_order = (int) $question->question_order;
				$question->question_image_id = (int) $question->question_image_id;
				$question->question_audio_id = (int) ( $question->question_audio_id ?? 0 );
				$question->question_score = (float) $question->question_score;
				$question->question_negative_score = (float) $question->question_negative_score;
				$question->question_settings = json_decode( $question->question_settings ?? '{}', true );
			}
			// type casting end
			$layout = get_post_meta( $quiz_id, 'academy_quiz_questions_layout', true );
			$order = $question_order;
			if ( count( $questions ) && $order ) {
				do_action( 'academy_quizzes/frontend/before_render_quiz', $course_id, $quiz_id );
				// Every question's answers ship with the quiz (any layout), so moving
				// between questions needs no per-question request.
				foreach ( $questions as &$question ) {
					$question->answers = Query::get_quiz_answers_by_question_id( $question->question_id, $question->question_type );
				}
				unset( $question );
				$settings = Query::get_question_settings_by_quiz_id( $quiz_id, $order );
				return new Response(array(
					'questions' => $questions,
					'settings' => $settings,
					'content' => get_post_field( 'post_content', $quiz_id ),
				), 200);
			}
			return new Response( array( 'error' => esc_html__( 'No questions found for this quiz.', 'academy' ) ), 404 );
		}//end if
		return new Response( array( 'error' => esc_html__( 'Access Denied', 'academy' ) ), 403 );
	}

	public function render_question_answers( $request ) {
		$course_id = $request->get_param( 'course_id' );
		$question_id = $request->get_param( 'question_id' );
		$question_type = $request->get_param( 'question_type' );
		$user_id   = (int) get_current_user_id();

		if ( ! $course_id || ! $question_id || ! $question_type ) {
			return new Response( array( 'error' => esc_html__( 'Course ID, Question ID and Question Type is required to parameter.', 'academy' ) ), 400 );
		}

		if ( $this->can_read_question_answers( $course_id, $question_id ) ) {
			$answers = Query::get_quiz_answers_by_question_id( $question_id, $question_type );
			foreach ( $answers as &$answer ) {
				$answer->answer_id = (int) $answer->answer_id;
				$answer->quiz_id = (int) $answer->quiz_id;
				$answer->image_id = (int) $answer->image_id;
				$answer->answer_order = (int) $answer->answer_order;
			}
			return new Response( $answers, 200 );
		}//end if
		return new Response( array( 'error' => esc_html__( 'Access Denied', 'academy' ) ), 403 );
	}

	public function insert_question_answers( $request ) {
		$quiz_id        = (int) ( ! empty( $request['id'] ) ? $request['id'] : $request->get_param( 'quiz_id' ) );
		$course_id      = (int) $request->get_param( 'course_id' );
		$attempt_id     = (int) $request->get_param( 'attempt_id' );
		$attempt_answers = $request->get_param( 'attempt_answers' );

		// Validate required params.
		if ( ! $course_id || ! $quiz_id || ! $attempt_id || empty( $attempt_answers ) ) {
			return new Response(
				array( 'error' => esc_html__( 'Missing required parameters.', 'academy' ) ),
				400
			);
		}

		$user_id = get_current_user_id();

		// Permission check.
		if ( ! $this->can_attempt_quiz( $user_id, $course_id ) ) {
			return new Response(
				array( 'error' => esc_html__( 'Access Denied', 'academy' ) ),
				403
			);
		}

		// The attempt being written to must belong to the current user and match the
		// quiz/course in the request, so a user cannot inject answers into another
		// user's attempt or mismatch quiz/course to tamper with scoring.
		$attempt = Query::get_quiz_attempt( $attempt_id );
		if (
			empty( $attempt ) ||
			(int) $attempt->user_id !== (int) $user_id ||
			(int) $attempt->quiz_id !== $quiz_id ||
			(int) $attempt->course_id !== $course_id
		) {
			return new Response(
				array( 'error' => esc_html__( 'Access Denied', 'academy' ) ),
				403
			);
		}

		if ( ! is_array( $attempt_answers ) ) {
			return new Response(
				array( 'error' => esc_html__( 'Invalid attempt answers format.', 'academy' ) ),
				400
			);
		}

		$results        = array();
		$achieved_score = 0;
		$score_total    = 0;

		$quiz_questions = Query::get_quiz_questions_for_scoring( $quiz_id );

		foreach ( $attempt_answers as $answer ) {
			$processed = $this->process_answer( $answer, $quiz_questions );

			if ( empty( $processed ) ) {
				continue;
			}

			list( $question_id, $given_answer, $correct, $question_score, $negative_score ) = $processed;

			$score_total    += $question_score;
			$achieved_score += $correct ? $question_score : $negative_score;

			$results[] = Query::quiz_attempt_answer_insert( array(
				'user_id'       => $user_id,
				'quiz_id'       => $quiz_id,
				'question_id'   => $question_id,
				'attempt_id'    => $attempt_id,
				'answer'        => $given_answer,
				'question_mark' => $question_score,
				'achieved_mark' => $correct ? $question_score : $negative_score,
				'minus_mark'    => '',
				'is_correct'    => $correct,
			) );
		}//end foreach

		// Avoid division by zero.
		$percentage = $score_total > 0 ? ( $achieved_score / $score_total ) * 100 : 0;

		$quiz_data = (object) array(
			'user_id'           => $user_id,
			'course_id'         => $course_id,
			'quiz_id'           => $quiz_id,
			'assignment_id'     => null,
			'result_for'        => 'quiz',
			'earned_percentage' => $percentage,
		);

		do_action( 'academy_quizzes/after_quiz_insert', $quiz_data );

		$passing_grade = (float) get_post_meta( $quiz_id, 'academy_quiz_passing_grade', true );

		if ( $percentage >= $passing_grade ) {
			do_action( 'academy_quizzes/after_insert_quiz_status_pass', $quiz_id, $user_id, $course_id );
		} else {
			do_action( 'academy_quizzes/after_insert_quiz_status_failed', $quiz_id, $user_id, $course_id );
		}

		do_action( 'academy_quizzes/after_insert_quiz_status_completed', $quiz_id, $user_id, $course_id );

		// Resume Mode: piggyback the current step/remaining-timer bookkeeping
		// on this same request when the client sends it, exactly like the AJAX
		// insert_quiz_answer handler does — avoids a second round-trip per
		// question just to keep resume state current.
		if ( null !== $request->get_param( 'current_step_index' ) || null !== $request->get_param( 'remaining_seconds' ) ) {
			$resume_partial = array(
				'last_saved_at' => current_time( 'mysql' ),
				'submitted'     => false,
			);
			if ( null !== $request->get_param( 'current_step_index' ) ) {
				$resume_partial['current_step_index'] = (int) $request->get_param( 'current_step_index' );
			}
			if ( null !== $request->get_param( 'remaining_seconds' ) ) {
				$resume_partial['remaining_seconds'] = (int) $request->get_param( 'remaining_seconds' );
			}
			Query::update_quiz_attempt_resume_info( $attempt_id, $resume_partial );
		}

		return new Response( array( 'results' => $results ), 200 );
	}

	/**
	 * Resume Mode: saved answer rows for an in-progress attempt, so the
	 * client can rebuild its in-memory answer state after a "Resume" choice.
	 * Mirrors Frontend::get_resume_attempt_answers() in ajax/frontend.php.
	 *
	 * @param \WP_REST_Request $request
	 */
	public function get_resume_attempt_answers( $request ) {
		$attempt_id = (int) $request->get_param( 'attempt_id' );
		$user_id    = get_current_user_id();

		$attempt = Query::get_quiz_attempt( $attempt_id );
		// Only the attempt's own owner may pull its saved answers back into a
		// live quiz session.
		if ( empty( $attempt ) || (int) $attempt->user_id !== (int) $user_id ) {
			return new Response( array( 'error' => esc_html__( 'Access Denied', 'academy' ) ), 403 );
		}

		$answers = Query::get_quiz_attempt_raw_answers( $attempt_id, $user_id );
		return new Response( $answers, 200 );
	}

	/**
	 * Resume Mode heartbeat: persists current step + remaining timer seconds
	 * independent of answering a question, so a student who leaves the app
	 * mid-countdown without changing an answer still resumes to an accurate
	 * position. Mirrors Frontend::update_resume_progress() in ajax/frontend.php.
	 *
	 * @param \WP_REST_Request $request
	 */
	public function update_resume_progress( $request ) {
		$attempt_id = (int) $request->get_param( 'attempt_id' );
		$user_id    = get_current_user_id();
		$attempt    = Query::get_quiz_attempt( $attempt_id );

		if ( empty( $attempt ) || (int) $attempt->user_id !== $user_id ) {
			return new Response( array( 'error' => esc_html__( 'Access Denied', 'academy' ) ), 403 );
		}

		$resume_partial = array(
			'last_saved_at' => current_time( 'mysql' ),
			'submitted'     => false,
		);
		if ( null !== $request->get_param( 'current_step_index' ) ) {
			$resume_partial['current_step_index'] = (int) $request->get_param( 'current_step_index' );
		}
		if ( null !== $request->get_param( 'remaining_seconds' ) ) {
			$resume_partial['remaining_seconds'] = (int) $request->get_param( 'remaining_seconds' );
		}
		Query::update_quiz_attempt_resume_info( $attempt_id, $resume_partial );

		return new Response( array( 'success' => true ), 200 );
	}

	private function can_attempt_quiz( $user_id, $course_id ) {
		return current_user_can( 'manage_options' )
		|| Helper::is_instructor_of_this_course( $user_id, $course_id )
		|| Helper::is_enrolled( $course_id, $user_id )
		|| Helper::is_public_course( $course_id );
	}

	/**
	 * @param array $data           One submitted answer.
	 * @param array $quiz_questions The quiz's questions, from get_quiz_questions_for_scoring().
	 * @return array Empty when the question isn't part of the quiz.
	 */
	private function process_answer( $data, $quiz_questions ) {
		$question_id = (int) ( $data['question_id'] ?? 0 );
		// Only the quiz's own questions count, scored as stored.
		if ( ! isset( $quiz_questions[ $question_id ] ) ) {
			return array();
		}
		$question_score = (float) $quiz_questions[ $question_id ]->question_score;
		$question_type  = (string) $quiz_questions[ $question_id ]->question_type;
		$given_answer   = $data['given_answer'] ?? '';

		$correct = 0;

		switch ( $question_type ) {
			case 'imageAnswer':
				$given_answer = $this->normalize_json_answer( $given_answer, true );
				$correct      = (int) Query::is_image_answer_quiz_correct_answer( $given_answer, $question_id );
				$given_answer = wp_json_encode( $given_answer );
				break;

			case 'multipleChoice':
				$ids          = is_array( $given_answer ) ? $given_answer : explode( ',', $given_answer );
				$given_answer = implode( ',', $ids );
				$correct      = (int) Query::is_quiz_correct_answer( $ids, $question_id );
				break;

			case 'fillInTheBlanks':
				$args         = $this->normalize_json_answer( $given_answer );
				$given_answer = implode( ',', $args );
				$correct      = (int) Query::is_fill_in_the_blanks_quiz_correct_answer( $args, $question_id );
				break;

			case 'shortAnswer':
				break;

			default:
				$correct = (int) Query::is_quiz_correct_answer( $given_answer, $question_id );
		}//end switch

		$negative_score = $this->calculate_negative_mark( $question_id, $given_answer, $correct );

		return array( $question_id, $given_answer, $correct, $question_score, $negative_score );
	}

	private function normalize_json_answer( $answer, $with_keys = false ) {
		$decoded = is_string( $answer ) ? json_decode( stripslashes( $answer ), true ) : $answer;

		if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
			return $with_keys
				? wp_list_pluck( $decoded, 'value', 'id' )
				: wp_list_pluck( $decoded, 'value' );
		}

		return (array) $answer;
	}

	private function calculate_negative_mark( $question_id, $given_answer, $correct ) {
		$details = Query::get_question_details_by_question_id( $question_id );
		$negative = ! empty( $details ) ? (float) current( $details )->question_negative_score : 0;

		if ( ! empty( $given_answer ) && $negative > 0 && ! $correct ) {
			return -$negative;
		}

		return 0;
	}
}
