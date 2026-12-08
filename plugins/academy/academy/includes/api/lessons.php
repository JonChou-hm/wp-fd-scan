<?php
namespace Academy\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use Throwable;
use Academy\API\Schema\LessonSchema;
use Academy\Classes\Query;
use Academy\Lesson\LessonApi\Lesson as LessonApi;
class Lessons extends \WP_REST_Controller {

	use LessonSchema;

	public static function init() {
		$self            = new self();
		$self->namespace = ACADEMY_PLUGIN_SLUG . '/v1';
		$self->rest_base = 'lessons';
		add_action( 'rest_api_init', array( $self, 'register_routes' ) );
	}

	/**
	 * Register the routes for the objects of the controller.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->get_item_schema(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		$schema        = $this->get_item_schema();
		$get_item_args = array(
			'context' => $this->get_context_param( array( 'default' => 'view' ) ),
		);
		if ( isset( $schema['properties']['password'] ) ) {
			$get_item_args['password'] = array(
				'description' => esc_html__( 'The password for the post if it is password protected.', 'academy' ),
				'type'        => 'string',
			);
		}

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				'args'   => array(
					'id' => array(
						'description' => esc_html__( 'Unique identifier for the object.', 'academy' ),
						'type'        => 'integer',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'student_permission_check' ),
					'args'                => $get_item_args,
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->get_item_schema(),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'force' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => esc_html__( 'Whether to bypass Trash and force deletion.', 'academy' ),
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/topic',
			array(
				'args'   => array(
					'id' => array(
						'description' => esc_html__( 'Unique identifier for the object.', 'academy' ),
						'type'        => 'integer',
					),
					'course_id' => array(
						'description' => esc_html__( 'Course the lesson is being accessed from.', 'academy' ),
						'type'        => 'integer',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'render_lesson' ),
					'permission_callback' => array( $this, 'get_topic_permissions_check' ),
					'args'                => $get_item_args,
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Gate for the single-lesson read endpoint.
	 *
	 * The *per-lesson* enrollment / preview check is enforced inside
	 * {@see get_item()} using the request's `course_id` and
	 * {@see Helper::has_permission_to_access_lesson_curriculum()} — a student
	 * who passes this role gate but is not enrolled in (and has no preview
	 * access to) the lesson's course receives a 403 from the callback.
	 *
	 * @param \WP_REST_Request $request
	 * @return bool
	 */
	public function student_permission_check( $request ) {
		$user = wp_get_current_user();

		return is_user_logged_in() && (
			current_user_can( 'read_academy_course' ) ||
			in_array( 'academy_student', (array) $user->roles, true ) ||
			current_user_can( 'manage_options' ) ||
			current_user_can( 'manage_academy_instructor' )
		);
	}

	public function permissions_check( $request ) {
		if ( ! current_user_can( 'manage_academy_instructor' ) ) {
			return new \WP_Error(
				'rest_forbidden_context',
				esc_html__( 'Sorry, you are not allowed to edit posts in this post type.', 'academy' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	public function get_topic_permissions_check( $request ) {
		if (
			current_user_can( 'manage_academy_instructor' ) ||
			current_user_can( 'read_academy_course' )
		) {
			return true;
		}

		return new \WP_Error(
			'forbidden',
			__( 'You do not have permission to access this resource.', 'academy' ),
			[ 'status' => 403 ]
		);
	}


	/**
	 * Retrieves a collection of posts.
	 *
	 * @since 4.7.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or \WP_Error object on failure.
	 */
	public function get_items( $request ) {
		global $wpdb;
		$author_id = current_user_can( 'manage_options' ) ? $request->get_param( 'author' ) : get_current_user_id();
		$page = $request->get_param( 'page' );
		$per_page = $request->get_param( 'per_page' );
		$search_keyword = $request->get_param( 'search' );
		$lesson_status = $request->get_param( 'lesson_status' );
		$offset = ( $page - 1 ) * $per_page;

		$data = [];
		$lessons = LessonApi::get( $page, $per_page, $author_id, $search_keyword, $lesson_status );
		$total = count( $lessons );
		if ( $total > 0 ) {
			foreach ( $lessons as $lesson ) {
				$data[] = $this->rest_prepare_item( $lesson->get_data(), $request );
			}
		}
		rest_ensure_response( $data );
		$response = rest_ensure_response( $data );
		$response->header( 'x-wp-total', $total );
		return $response;
	}

	/**
	 * Non-admin instructors may edit lessons in courses they were assigned to
	 * by an admin, not only ones they authored themselves — `post_author`
	 * alone doesn't reflect that, so fall back to it only when the lesson
	 * isn't found in any course the current user is an instructor of.
	 *
	 * @param int $lesson_id
	 * @return int|null Author id to restrict the lesson lookup to, or null
	 *                   for no restriction (admin, or an assigned instructor).
	 */
	/**
	 * Whether the current user may read a lesson through /lessons/{id}/topic.
	 *
	 * - Administrators: always.
	 * - Anyone with access to that lesson in the given course (enrolled,
	 *   instructor of the course, public course, or a previewable lesson of a
	 *   published course that contains it).
	 * - Other instructors: only their own lessons, or lessons of a course they
	 *   are assigned to. Holding manage_academy_instructor alone is not enough.
	 *
	 * @param int $lesson_id Lesson ID.
	 * @param int $course_id Course ID from the request (0 when missing).
	 * @return bool
	 */
	protected function can_read_lesson_topic( $lesson_id, $course_id ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( $course_id && \Academy\Helper::has_permission_to_access_lesson_curriculum( $course_id, $lesson_id ) ) {
			return true;
		}

		if ( ! current_user_can( 'manage_academy_instructor' ) ) {
			return false;
		}

		$author_id = $this->resolve_lesson_author_restriction( $lesson_id );
		if ( null === $author_id ) {
			return true;
		}
		try {
			LessonApi::get_by_id( $lesson_id, true, $author_id );
			return true;
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * The lesson ID from the route URL. Body/query parameters are never used,
	 * since WP_REST_Request::get_param() lets a JSON body "id" win over the URL.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int
	 */
	protected static function url_id( $request ) {
		$params = $request->get_url_params();
		return isset( $params['id'] ) ? absint( $params['id'] ) : 0;
	}

	protected function resolve_lesson_author_restriction( $lesson_id, $is_write = false ) {
		if ( current_user_can( 'manage_options' ) ) {
			return null;
		}

		$user_id = get_current_user_id();
		if ( $is_write ) {
			// Assigned instructors may view but not modify; only the author can.
			return $user_id;
		}
		$assigned_course_ids = \Academy\Helper::get_assigned_courses_ids_by_instructor_id( $user_id );
		foreach ( (array) $assigned_course_ids as $assigned_course_id ) {
			if ( \Academy\Helper::is_course_curriculum( (int) $assigned_course_id, $lesson_id, 'lesson' ) ) {
				return null;
			}
		}

		return $user_id;
	}

	public function get_item( $request ) {
		$ID = self::url_id( $request );

		if ( current_user_can( 'manage_academy_instructor' ) ) {
			// Instructors (including those merely assigned to the course) are
			// scoped via resolve_lesson_author_restriction().
			$author_id = $this->resolve_lesson_author_restriction( $ID );
		} else {
			// Students may only read a lesson that belongs to a course they can access
			// (enrolled/public/previewable). Without this, any student could read every
			// course's lesson content by enumerating lesson IDs.
			$course_id = (int) $request->get_param( 'course_id' );
			if ( ! $course_id || ! \Academy\Helper::has_permission_to_access_lesson_curriculum( $course_id, $ID ) ) {
				return new \WP_Error(
					'academy_lesson_forbidden',
					esc_html__( 'Sorry, you are not allowed to view this lesson.', 'academy' ),
					[ 'status' => rest_authorization_required_code() ]
				);
			}
			$author_id = null;
		}
		try {
			$lesson = LessonApi::get_by_id( $ID, false, $author_id );
			$response = $this->rest_prepare_item( $lesson->get_data(), $request );
			return rest_ensure_response( $response );
		} catch ( Throwable $e ) {
			return new \WP_Error(
				'academy_lesson_rest_error',
				$e->getMessage(),
				[ 'status' => 404 ]
			);
		}
	}

	public function render_lesson( $request ) {
		$ID = self::url_id( $request );

		if ( ! $this->can_read_lesson_topic( $ID, absint( $request->get_param( 'course_id' ) ) ) ) {
			return new \WP_Error(
				'academy_lesson_forbidden',
				esc_html__( 'Sorry, you are not allowed to view this lesson.', 'academy' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		try {
			$lesson = LessonApi::get_by_id( $ID, false, null, 'publish' );
			$response = $this->rest_prepare_item( $lesson->get_data(), $request );
			return rest_ensure_response( $response );
		} catch ( Throwable $e ) {
			return new \WP_Error(
				'academy_lesson_rest_error',
				$e->getMessage(),
				[ 'status' => 404 ]
			);
		}
	}

	/**
	 * Creates a single post.
	 *
	 * @since 4.7.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return \WP_Error Response object on success, or \WP_Error object on failure.
	 */
	public function create_item( $request ) {
		$prepared_lesson = (array) $this->prepare_item_for_database( $request );
		$lesson_meta     = (array) $this->prepare_item_meta_for_database( $request );

		// Create never overwrites: an existing lesson must go through update_item(),
		// which enforces ownership. Non-admins can only author their own lessons.
		unset( $prepared_lesson['ID'], $prepared_lesson['id'] );
		if ( ! current_user_can( 'manage_options' ) ) {
			$prepared_lesson['lesson_author'] = get_current_user_id();
		}

		// Guarantee a unique slug so create never fails on a duplicate (mirrors
		// WP core's -2/-3 suffixing for posts). The slug field is collapsed in
		// the course builder, so the user can't manually resolve a collision.
		$base_slug = ! empty( $prepared_lesson['lesson_name'] )
			? $prepared_lesson['lesson_name']
			: ( $prepared_lesson['lesson_title'] ?? '' );
		if ( '' !== trim( (string) $base_slug ) ) {
			$prepared_lesson['lesson_name'] = \Academy\Helper::generate_unique_lesson_slug( $base_slug );
		}

		try {
			$lesson = LessonApi::create(
				wp_slash( $prepared_lesson ),
				(array) $lesson_meta
			);
			$lesson->save();
			$response = $this->rest_prepare_item( $lesson->get_data(), $request );
			do_action( 'academy_new_lesson_published', $response );
			return rest_ensure_response( $response );
		} catch ( Throwable $e ) {
			return new \WP_Error(
				'academy_lesson_rest_error',
				$e->getMessage(),
				[ 'status' => 422 ]
			);
		}
	}

	public function update_item( $request ) {
		$prepared_lesson = (array) $this->prepare_item_for_database( $request );
		$lesson_meta     = (array) $this->prepare_item_meta_for_database( $request );
		$ID = self::url_id( $request );
		// Assigned (co-)instructors are read-only: writes stay author/admin-only.
		$author_id = $this->resolve_lesson_author_restriction( $ID, true );

		// The lesson being written is always the one in the URL, whose ownership
		// was checked above: an ID in the body is ignored. Only administrators
		// may reassign a lesson's author.
		unset( $prepared_lesson['ID'], $prepared_lesson['id'] );
		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $prepared_lesson['lesson_author'] );
		}

		try {
			$lesson = LessonApi::get_by_id( $ID, false, $author_id );
			$lesson->ignore_slug_check = true;
			$lesson->set_data( $prepared_lesson );
			if ( (int) $lesson->id() !== $ID ) {
				throw new \Exception( esc_html__( 'Lesson ID mismatch.', 'academy' ) );
			}
			$lesson->set_meta_data( (array) $lesson_meta );
			$response = $this->rest_prepare_item( $lesson->save()->get_data(), $request );
			if ( ! empty( $response['lesson_title'] ) ) {
				self::sync_lesson_title_in_courses( $ID, $response['lesson_title'] );
			}
			do_action( 'academy_new_lesson_published', $response );
			return rest_ensure_response( $response );
		} catch ( Throwable $e ) {
			return new \WP_Error(
				'academy_lesson_rest_error',
				$e->getMessage(),
				[ 'status' => 422 ]
			);
		}
	}
	/**
	 * A course curriculum keeps its own copy of each item's name, so renaming a
	 * lesson must update that copy in every course that contains it.
	 *
	 * @param int    $lesson_id Lesson ID.
	 * @param string $title     New lesson title.
	 */
	protected static function sync_lesson_title_in_courses( $lesson_id, $title ) {
		global $wpdb;
		$lesson_id = absint( $lesson_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$course_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'academy_course_curriculum' AND meta_value LIKE %s",
				'%' . $wpdb->esc_like( ':' . $lesson_id . ';' ) . '%'
			)
		);
		$rename = static function ( $items ) use ( &$rename, $lesson_id, $title ) {
			$changed = false;
			foreach ( $items as $key => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( isset( $item['type'], $item['id'] ) && 'lesson' === $item['type'] && (int) $item['id'] === $lesson_id && ( $item['name'] ?? null ) !== $title ) {
					$items[ $key ]['name'] = $title;
					$changed               = true;
				}
				if ( ! empty( $item['topics'] ) && is_array( $item['topics'] ) ) {
					list( $children, $child_changed ) = $rename( $item['topics'] );
					if ( $child_changed ) {
						$items[ $key ]['topics'] = $children;
						$changed                 = true;
					}
				}
			}
			return [ $items, $changed ];
		};
		foreach ( array_unique( array_map( 'intval', $course_ids ) ) as $course_id ) {
			$curriculum = get_post_meta( $course_id, 'academy_course_curriculum', true );
			if ( ! is_array( $curriculum ) ) {
				continue;
			}
			list( $updated, $changed ) = $rename( $curriculum );
			if ( $changed ) {
				update_post_meta( $course_id, 'academy_course_curriculum', $updated );
			}
		}
	}

	public function delete_item( $request ) {
		$ID = self::url_id( $request );
		$author_id = $this->resolve_lesson_author_restriction( $ID, true );

		try {
			$lesson = LessonApi::get_by_id( $ID, false, $author_id );
			$lesson->delete();
			return rest_ensure_response( true );
		} catch ( Throwable $e ) {
			return new \WP_Error(
				'academy_lesson_rest_error',
				$e->getMessage(),
				[ 'status' => 422 ]
			);
		}
	}

	protected function rest_prepare_item( $lesson, $request ) {
		$data = array();
		$schema = $this->get_public_item_schema();
		if ( isset( $schema['properties']['ID'] ) && isset( $lesson['ID'] ) ) {
			$data['ID'] = (int) $lesson['ID'];
		}
		if ( isset( $schema['properties']['lesson_author'] ) ) {
			$data['lesson_author'] = $lesson['lesson_author'];
			$data['author_name'] = get_the_author_meta( 'display_name', $lesson['lesson_author'] );
		}

		if ( isset( $schema['properties']['lesson_date'] ) ) {
			$data['lesson_date'] = $lesson['lesson_date'];
		}

		if ( isset( $schema['properties']['lesson_date_gmt'] ) ) {
			$data['lesson_date_gmt'] = $lesson['lesson_date_gmt'];
		}

		if ( isset( $schema['properties']['lesson_title'] ) ) {
			$data['lesson_title'] = stripslashes( $lesson['lesson_title'] );
		}

		if ( isset( $schema['properties']['lesson_name'] ) ) {
			$data['lesson_name'] = stripslashes( $lesson['lesson_name'] );
		}

		if ( isset( $schema['properties']['lesson_content'] ) ) {
			$data['lesson_content'] = [
				'raw' => stripslashes( $lesson['lesson_content'] ),
				'rendered' => \Academy\Helper::kses_rendered( \Academy\Helper::get_content_html( stripslashes( $lesson['lesson_content'] ) ) ),
			];
		}

		if ( isset( $schema['properties']['lesson_excerpt'] ) ) {
			$data['lesson_excerpt'] = $lesson['lesson_excerpt'];
		}

		if ( isset( $schema['properties']['lesson_status'] ) ) {
			$data['lesson_status'] = $lesson['lesson_status'];
		}

		if ( isset( $schema['properties']['comment_status'] ) ) {
			$data['comment_status'] = $lesson['comment_status'];
		}
		if ( isset( $schema['properties']['comment_count'] ) ) {
			$data['comment_status'] = $lesson['comment_count'];
		}

		if ( isset( $schema['properties']['lesson_modified'] ) ) {
			$data['lesson_modified'] = $lesson['lesson_modified'];
		}

		if ( isset( $schema['properties']['lesson_modified_gmt'] ) ) {
			$data['lesson_modified_gmt'] = $lesson['lesson_modified_gmt'];
		}

		if ( isset( $schema['properties']['meta'] ) ) {
			$data['meta'] = $this->rest_prepare_meta_item( $lesson['meta'], $request );

		}

		return apply_filters( 'academy/api/lesson/rest_prepare_item', (array) $data, $request, $schema );
	}

	protected function rest_prepare_meta_item( $lesson_meta, $request ) {
		$data = new \stdClass();
		$schema = $this->get_public_item_schema();
		$schema = $schema['properties'];

		if ( isset( $schema['meta']['properties']['featured_media'] ) ) {
			$data->featured_media = intval( $lesson_meta['featured_media'] ?? 0 );
		}

		if ( isset( $schema['meta']['properties']['attachment'] ) ) {
			$data->attachment = intval( $lesson_meta['attachment'] ?? 0 );
		}

		if ( isset( $schema['meta']['properties']['video_duration'] ) ) {
			$data->video_duration = $lesson_meta['video_duration'] ?? null;
		}

		if ( isset( $schema['meta']['properties']['video_source'] ) ) {
			$data->video_source = $lesson_meta['video_source'] ?? null;
		}

		if ( isset( $schema['meta']['properties']['video_rules'] ) ) {
			$data->video_rules = $lesson_meta['video_rules'] ?? null;
		}

		return apply_filters( 'academy/api/lesson/rest_prepare_meta_item', (array) $data, $lesson_meta, $request, $schema );
	}

	protected function prepare_item_for_database( $request ) {
		$lesson  = new \stdClass();

		$schema = $this->get_item_schema();

		// ID.
		if ( ! empty( $schema['ID'] ) && isset( $request['ID'] ) ) {
			if ( is_numeric( $request['ID'] ) ) {
				$lesson->ID = (int) $request['ID'];
			}
		}

		// Author.
		if ( ! empty( $schema['lesson_author'] ) && isset( $request['lesson_author'] ) ) {
			if ( is_string( $request['lesson_author'] ) ) {
				$lesson->lesson_author = $request['lesson_author'];
			}
		}

		// Date.
		if ( ! empty( $schema['lesson_date'] ) && isset( $request['lesson_date'] ) ) {
			if ( is_string( $request['lesson_date'] ) ) {
				$lesson->lesson_date = $request['lesson_date'];
			}
		}

		// Date GMT.
		if ( ! empty( $schema['lesson_date_gmt'] ) && isset( $request['lesson_date_gmt'] ) ) {
			if ( is_string( $request['lesson_date_gmt'] ) ) {
				$lesson->lesson_date_gmt = $request['lesson_date_gmt'];
			}
		}

		// Title.
		if ( ! empty( $schema['lesson_title'] ) && isset( $request['lesson_title'] ) ) {
			if ( is_string( $request['lesson_title'] ) ) {
				$lesson->lesson_title = $request['lesson_title'];
			}
		}

		// Name
		if ( ! empty( $schema['lesson_name'] ) && isset( $request['lesson_name'] ) ) {
			if ( is_string( $request['lesson_name'] ) ) {
				$lesson->lesson_name = $request['lesson_name'];
			}
		}

		// Content.
		if ( ! empty( $schema['lesson_content'] ) && isset( $request['lesson_content'] ) ) {
			if ( is_string( $request['lesson_content'] ) ) {
				$lesson->lesson_content = $request['lesson_content'];
			}
		}

		// Status.
		if ( ! empty( $schema['lesson_status'] ) && isset( $request['lesson_status'] ) ) {
			if ( is_string( $request['lesson_status'] ) ) {
				$lesson->lesson_status = $request['lesson_status'];
			}
		}

		// Excerpt.
		if ( ! empty( $schema['lesson_excerpt'] ) && isset( $request['lesson_excerpt'] ) ) {
			if ( is_string( $request['lesson_excerpt'] ) ) {
				$lesson->lesson_excerpt = $request['lesson_excerpt'];
			}
		}

		// Comment Status.
		if ( ! empty( $schema['comment_status'] ) && isset( $request['comment_status'] ) ) {
			if ( is_string( $request['comment_status'] ) ) {
				$lesson->comment_status = $request['comment_status'];
			}
		}

		// Comment Count.
		if ( ! empty( $schema['comment_count'] ) && isset( $request['comment_count'] ) ) {
			if ( is_numeric( $request['comment_count'] ) ) {
				$lesson->comment_count = (int) $request['comment_count'];
			}
		}

		// Date Modified.
		if ( ! empty( $schema['lesson_modified'] ) && isset( $request['lesson_modified'] ) ) {
			if ( is_string( $request['lesson_modified'] ) ) {
				$lesson->lesson_modified = $request['lesson_modified'];
			}
		}

		// Date Modified GMT.
		if ( ! empty( $schema['lesson_modified_gmt'] ) && isset( $request['lesson_modified_gmt'] ) ) {
			if ( is_string( $request['lesson_modified_gmt'] ) ) {
				$lesson->lesson_modified_gmt = $request['lesson_modified_gmt'];
			}
		}

		return apply_filters( 'academy/api/lesson/rest_pre_insert_lesson', $lesson, $request, $schema );
	}

	protected function prepare_item_meta_for_database( $request ) {
		$lesson_meta  = new \stdClass();
		$schema = $this->get_item_schema();

		if ( ! empty( $schema['meta']['properties']['featured_media'] ) && isset( $request['meta']['featured_media'] ) ) {
			if ( is_numeric( $request['meta']['featured_media'] ) ) {
				$lesson_meta->featured_media = $request['meta']['featured_media'];
			}
		}

		if ( ! empty( $schema['meta']['properties']['attachment'] ) && isset( $request['meta']['attachment'] ) ) {
			if ( is_numeric( $request['meta']['attachment'] ) ) {
				$lesson_meta->attachment = $request['meta']['attachment'];
			}
		}

		if ( ! empty( $schema['meta']['properties']['video_duration'] ) && isset( $request['meta']['video_duration'] ) ) {
			if ( is_array( $request['meta']['video_duration'] ) ) {
				$lesson_meta->video_duration = $request['meta']['video_duration'];
			}
		}

		if ( ! empty( $schema['meta']['properties']['video_source'] ) && isset( $request['meta']['video_source'] ) ) {
			if ( is_array( $request['meta']['video_source'] ) ) {
				$lesson_meta->video_source = $request['meta']['video_source'];
			}
		}

		if ( ! empty( $schema['meta']['properties']['video_rules'] ) && isset( $request['meta']['video_rules'] ) ) {
			if ( is_array( $request['meta']['video_rules'] ) ) {
				$lesson_meta->video_rules = $request['meta']['video_rules'];
			}
		}

		return apply_filters( 'academy/api/lesson/rest_pre_insert_lesson_meta', $lesson_meta, $request, $schema );
	}
}
