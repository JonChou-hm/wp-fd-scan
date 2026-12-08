<?php
namespace Academy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\API\Authorization\{ CourseController, AnnouncementController, RestPrivatePostsController };

class Database {

	public static function init() {
		$self = new self();
		add_action( 'init', [ $self, 'create_academy_courses_post_type' ], 5 );
		add_action( 'init', [ $self, 'create_academy_announcement_post_type' ], 5 );
		add_action( 'init', [ $self, 'create_academy_lesson_post_type' ], 5 );

		// Allow all post type to be registered before flushing permalink (priority 6).
		// Addons should use init with priority 5 to register post type before scheduling a permalink-flush.
		add_action( 'init', [ $self, 'maybe_flush_rewrite_rules' ], 6 );

		add_action( 'rest_api_init', [ $self, 'register_academy_courses_meta' ] );
		add_action( 'rest_api_init', [ $self, 'register_academy_announcement_meta' ] );
		add_action( 'rest_api_init', [ $self, 'register_academy_courses_category_meta' ] );

		// The REST registration above only exists during a REST request. These
		// filters run on every write (course import, migration, code), so the
		// text of a course is cleaned whichever way it is saved.
		foreach ( [ 'academy_course_benefits', 'academy_course_requirements', 'academy_course_audience', 'academy_course_materials_included' ] as $text_meta_key ) {
			add_filter( "sanitize_post_meta_{$text_meta_key}", [ $self, 'sanitize_course_list_meta' ] );
		}
		foreach ( [ 'academy_course_language', 'academy_course_difficulty_level', 'academy_course_type', 'academy_course_timer_duration_unit', 'academy_course_timer_expiry_action', 'academy_course_coming_soon_end_date' ] as $text_meta_key ) {
			add_filter( "sanitize_post_meta_{$text_meta_key}", [ $self, 'sanitize_course_text_meta' ] );
		}
		add_filter( 'sanitize_post_meta_academy_course_intro_video', [ \Academy\Helper::class, 'sanitize_course_intro_video' ] );
		unset( $text_meta_key );

		add_filter( 'update_post_metadata', [ $self, 'guard_course_curriculum_meta' ], 10, 4 );
		add_filter( 'add_post_metadata', [ $self, 'guard_course_curriculum_meta' ], 10, 4 );
		add_filter( 'update_post_metadata', [ $self, 'guard_course_price_meta' ], 10, 4 );
		add_filter( 'add_post_metadata', [ $self, 'guard_course_price_meta' ], 10, 4 );

		add_filter( 'rest_pre_insert_academy_courses', [ $self, 'dedupe_course_meta' ] );
		add_action( 'rest_after_insert_academy_courses', [ $self, 'maybe_assign_sticky_priority' ], 10, 1 );
	}

	/**
	 * A line-per-item course list (benefits, requirements, audience, materials):
	 * plain text, line breaks kept.
	 *
	 * @param mixed $value Meta value.
	 * @return mixed
	 */
	public function sanitize_course_list_meta( $value ) {
		return is_string( $value ) ? sanitize_textarea_field( $value ) : $value;
	}

	/**
	 * A single-line course text value (language, level, timer unit, ...).
	 *
	 * @param mixed $value Meta value.
	 * @return mixed
	 */
	public function sanitize_course_text_meta( $value ) {
		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}

	/**
	 * An instructor can only change a course's plain price while
	 * "Allow Update Course Price" is on. Writes that leave the price as it
	 * is (a normal course save sends it back unchanged) still go through.
	 *
	 * @param null|bool $check      Short-circuit value.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @return null|bool False blocks the write; null lets it continue.
	 */
	public function guard_course_price_meta( $check, $object_id, $meta_key, $meta_value ) {
		if ( 'academy_course_price' !== $meta_key || ! is_user_logged_in() || \Academy\Helper::current_user_can_update_course_price() ) {
			return $check;
		}
		if ( 'academy_courses' !== get_post_type( $object_id ) ) {
			return $check;
		}
		$stored = (float) get_post_meta( $object_id, 'academy_course_price', true );
		return (float) $meta_value === $stored ? $check : false;
	}

	/**
	 * A non-admin may only put lessons and quizzes into a course's curriculum that they
	 * could already edit: ones they authored, or ones the curriculum already holds.
	 * Otherwise listing someone else's lesson id on your own course would lift the
	 * author restriction on it (see Lessons::resolve_lesson_author_restriction()).
	 *
	 * @param null|bool $check      Short-circuit value.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Meta value.
	 * @return null|bool False blocks the write; null lets it continue.
	 */
	public function guard_course_curriculum_meta( $check, $object_id, $meta_key, $meta_value ) {
		if ( 'academy_course_curriculum' !== $meta_key || current_user_can( 'manage_options' ) || ! is_user_logged_in() || ! is_array( $meta_value ) ) {
			return $check;
		}

		$stored  = get_post_meta( $object_id, 'academy_course_curriculum', true );
		$collect = static function ( $items, $type ) use ( &$collect ) {
			$ids = [];
			foreach ( (array) $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( isset( $item['type'], $item['id'] ) && $type === $item['type'] ) {
					$ids[] = (int) $item['id'];
				}
				if ( ! empty( $item['topics'] ) && is_array( $item['topics'] ) ) {
					$ids = array_merge( $ids, $collect( $item['topics'], $type ) );
				}
			}
			return $ids;
		};
		$user_id = get_current_user_id();

		foreach ( array_unique( $collect( $meta_value, 'lesson' ) ) as $lesson_id ) {
			if ( in_array( $lesson_id, $collect( $stored, 'lesson' ), true ) ) {
				continue;
			}
			try {
				\Academy\Lesson\LessonApi\Lesson::get_by_id( $lesson_id, true, $user_id );
			} catch ( \Throwable $e ) {
				return false;
			}
		}

		// Quizzes follow the same rule: a quiz that is not already in this course
		// must be one the user could edit. Quiz access is derived from curriculums,
		// so listing someone else's quiz here would hand it over.
		if ( class_exists( '\AcademyQuizzes\Classes\Query' ) ) {
			foreach ( array_unique( $collect( $meta_value, 'quiz' ) ) as $quiz_id ) {
				if ( in_array( $quiz_id, $collect( $stored, 'quiz' ), true ) ) {
					continue;
				}
				if ( ! \AcademyQuizzes\Classes\Query::user_can_access_quiz( $quiz_id, $user_id ) ) {
					return false;
				}
			}
		}

		return $check;
	}

	/**
	 * Clean a course curriculum before it is stored, for every user.
	 *
	 * Section titles and item names are plain text. A section's `content` is
	 * filtered like lesson content (no scripts, no event handlers). Nested
	 * topics are cleaned the same way, and every other string is plain text.
	 *
	 * @param mixed $value Curriculum array from the editor or REST request.
	 * @return mixed
	 */
	public static function sanitize_course_curriculum( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( 'content' === $key && is_string( $item ) ) {
					$value[ $key ] = function_exists( 'academy_allowed_learnpage_content_tags' ) ? academy_allowed_learnpage_content_tags( $item ) : wp_kses_post( $item );
				} else {
					$value[ $key ] = self::sanitize_course_curriculum( $item );
				}
			}
			return $value;
		}

		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}

	/**
	 * Collapse duplicate rows of `single` course meta before the REST layer writes.
	 *
	 * Two overlapping saves of a course that has no row yet for a key each insert
	 * their own, leaving duplicates. With more than one row WP's REST meta
	 * handler skips its "value unchanged" check, so every later save of an
	 * unchanged value fails with a 500 (rest_meta_database_error) — and aborts
	 * the metas queued after it, so those never save.
	 *
	 * @param object $prepared_post Post being prepared by the REST controller.
	 * @return object
	 */
	public function dedupe_course_meta( $prepared_post ) {
		$course_id = isset( $prepared_post->ID ) ? (int) $prepared_post->ID : 0;
		if ( ! $course_id ) {
			return $prepared_post;
		}

		foreach ( get_registered_meta_keys( 'post', 'academy_courses' ) as $key => $args ) {
			if ( empty( $args['single'] ) || empty( $args['show_in_rest'] ) ) {
				continue;
			}
			$rows = get_post_meta( $course_id, $key, false );
			if ( count( $rows ) > 1 ) {
				delete_post_meta( $course_id, $key );
				add_post_meta( $course_id, $key, end( $rows ), true );
			}
		}

		return $prepared_post;
	}

	/**
	 * Give a newly-featured course a priority so it has a stable place in the
	 * featured list instead of tying with every other unprioritised one.
	 *
	 * Priority is `menu_order` (see `Helper::apply_sticky_course_ordering()`),
	 * and a course that has never been prioritised sits at WP's default of 0.
	 * This appends such a course to the END of the featured list — the same
	 * thing `menu_order` does everywhere else in WP — rather than assigning an
	 * arbitrary value. A priority already set (by the editor's featured
	 * drag-list, or by hand through Page Attributes) is never overwritten.
	 *
	 * Hooked on `rest_after_insert_*`, not `rest_insert_*`: the REST posts
	 * controller writes meta AFTER firing `rest_insert_*`, so reading the
	 * sticky flag there returns the value from BEFORE this save and the very
	 * save that features a course would be missed.
	 *
	 * @param \WP_Post $post The course that was just created or updated.
	 */
	public function maybe_assign_sticky_priority( $post ) {
		if ( 'academy_courses' !== $post->post_type ) {
			return;
		}

		if ( ! \Academy\Helper::is_course_sticky( $post->ID ) ) {
			return;
		}

		// Re-read rather than trusting $post->menu_order: $post is the
		// snapshot taken before meta ran, and the editor may have saved a
		// priority in this same request.
		if ( 0 !== (int) get_post_field( 'menu_order', $post->ID ) ) {
			return;
		}

		wp_update_post( array(
			'ID'         => $post->ID,
			'menu_order' => \Academy\Helper::get_max_sticky_priority() + 1,
		) );
	}

	/**
	 * Executes scheduled rewrite rule flushing.
	 *
	 * This function intended to be used with `init` action hook
	 * after registering all cpt and taxonomies.
	 *
	 * To schedule rewrite rule flush call the static helper method.
	 *
	 * Example
	 *  `\Academy\Helper::flush_rewrite_rules();`
	 *
	 * @return void
	 * @since 3.3.8
	 */
	public function maybe_flush_rewrite_rules() {
		if ( 'yes' === get_option( 'academy_required_rewrite_flush' ) ) {
			update_option( 'academy_required_rewrite_flush', 'no' );
			flush_rewrite_rules(); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.flush_rewrite_rules_flush_rewrite_rules -- one-shot flush after a permalink-affecting settings change
		}
	}

	public static function create_initial_custom_table() {
		global $wpdb;
		$prefix          = $wpdb->prefix;
		$charset_collate = $wpdb->get_charset_collate();
		Database\CreateLessonsTable::up( $prefix, $charset_collate );
		Database\CreateLessonMetaTable::up( $prefix, $charset_collate );
		Database\CreateGuardianMapTable::up( $prefix, $charset_collate );
		Database\CreateAttachmentDownloadsTable::up( $prefix, $charset_collate );
	}

	/**
	 * Core custom tables that must exist for Academy LMS to work.
	 *
	 * @return string[] Full table names.
	 */
	public static function core_tables() {
		global $wpdb;
		return array(
			$wpdb->prefix . 'academy_lessons',
			$wpdb->prefix . 'academy_lessonmeta',
			$wpdb->prefix . 'academy_guardian_map',
			$wpdb->prefix . 'academy_attachment_downloads',
		);
	}

	/**
	 * Core tables that do not exist in the database.
	 *
	 * @return string[]
	 */
	public static function missing_core_tables() {
		global $wpdb;
		$missing = array();
		foreach ( self::core_tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, must not be cached.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	public function create_academy_courses_post_type() {
		$permalinks = Helper::get_permalink_structure();
		$post_type = 'academy_courses';
		$course_page_id = Helper::get_settings( 'course_page' );
		$has_archive = get_post( $course_page_id ) ? urldecode( get_page_uri( $course_page_id ) ) : 'courses';
		register_post_type(
			$post_type,
			array(
				'labels'                => array(
					'name'                  => esc_html__( 'Courses', 'academy' ),
					'singular_name'         => esc_html__( 'Course', 'academy' ),
					'search_items'          => esc_html__( 'Search Courses', 'academy' ),
					'parent_item_colon'     => esc_html__( 'Parent Courses:', 'academy' ),
					'not_found'             => esc_html__( 'No Courses found.', 'academy' ),
					'not_found_in_trash'    => esc_html__( 'No Courses found in Trash.', 'academy' ),
					'archives'              => esc_html__( 'Course archives', 'academy' ),
				),
				'public'                => true,
				'publicly_queryable'    => true,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_admin_bar'     => false,
				'show_in_nav_menus'     => false,
				'hierarchical'          => false,
				'has_archive'           => $has_archive,
				'rewrite'             => $permalinks['course_rewrite_slug'] ? array(
					'slug'       => $permalinks['course_rewrite_slug'],
					'with_front' => true,
					'feeds'      => true,
				) : false,
				'query_var'             => true,
				'delete_with_user'      => false,
				'supports'              => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'trackbacks', 'custom-fields', 'comments', 'post-formats', 'sticky', 'page-attributes' ),
				'show_in_rest'          => true,
				'rest_base'             => $post_type,
				'rest_namespace'        => ACADEMY_PLUGIN_SLUG . '/v1',
				'rest_controller_class' => CourseController::class,
				'capability_type'           => 'post',
				'capabilities'              => array(
					'edit_post'             => 'edit_academy_course',
					'read_post'             => 'read_academy_course',
					'delete_post'           => 'delete_academy_course',
					'delete_posts'          => 'delete_academy_courses',
					'edit_posts'            => 'edit_academy_courses',
					'edit_others_posts'     => 'edit_others_academy_courses',
					'publish_posts'         => 'publish_academy_courses',
					'read_private_posts'    => 'read_private_academy_courses',
					'create_posts'          => 'edit_academy_courses',
				),
			)
		);

		register_taxonomy(
			$post_type . '_category',
			$post_type,
			array(
				'hierarchical'          => true,
				'query_var'             => true,
				'public'                => true,
				'show_ui'               => false,
				'show_admin_column'     => false,
				'_builtin'              => true,
				'capabilities'          => array(
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'edit_categories',
					'delete_terms' => 'delete_categories',
					'assign_terms' => 'assign_terms',
				),
				'show_in_rest'          => true,
				'rest_base'             => $post_type . '_category',
				'rest_namespace'        => ACADEMY_PLUGIN_SLUG . '/v1',
				'rest_controller_class' => 'WP_REST_Terms_Controller',
				'rewrite'               => array(
					'slug'         => $permalinks['category_rewrite_slug'],
					'with_front'   => false,
					'hierarchical' => true,
				),
			)
		);

		register_taxonomy(
			$post_type . '_tag',
			$post_type,
			array(
				'hierarchical'          => false,
				'query_var'             => true,
				'public'                => true,
				'show_ui'               => false,
				'show_admin_column'     => false,
				'_builtin'              => true,
				'capabilities'          => array(
					'manage_terms' => 'manage_post_tags',
					'edit_terms'   => 'edit_post_tags',
					'delete_terms' => 'delete_post_tags',
					'assign_terms' => 'assign_terms',
				),
				'show_in_rest'          => true,
				'rest_base'             => $post_type . '_tag',
				'rest_namespace'        => ACADEMY_PLUGIN_SLUG . '/v1',
				'rest_controller_class' => 'WP_REST_Terms_Controller',
				'rewrite'               => array(
					'slug'       => $permalinks['tag_rewrite_slug'],
					'with_front' => false,
				),
			)
		);
	}

	public function create_academy_announcement_post_type() {
		$post_type = 'academy_announcement';
		register_post_type(
			$post_type,
			array(
				'labels'                => array(
					'name'                  => esc_html__( 'Announcements', 'academy' ),
					'singular_name'         => esc_html__( 'Announcement', 'academy' ),
					'search_items'          => esc_html__( 'Search announcements', 'academy' ),
					'parent_item_colon'     => esc_html__( 'Parent announcements:', 'academy' ),
					'not_found'             => esc_html__( 'No announcements found.', 'academy' ),
					'not_found_in_trash'    => esc_html__( 'No announcements found in Trash.', 'academy' ),
					'archives'              => esc_html__( 'Announcement archives', 'academy' ),
				),
				'public'                => true,
				'publicly_queryable'    => true,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_admin_bar'     => false,
				'show_in_nav_menus'     => false,
				'hierarchical'          => true,
				'rewrite'               => array( 'slug' => 'announcement' ),
				'query_var'             => true,
				'has_archive'           => true,
				'delete_with_user'      => false,
				'supports'              => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'custom-fields', 'comments', 'post-formats' ),
				'show_in_rest'          => true,
				'rest_base'             => $post_type,
				'rest_namespace'        => ACADEMY_PLUGIN_SLUG . '/v1',
				'rest_controller_class' => AnnouncementController::class,
				'capability_type'           => 'post',
				'capabilities'              => array(
					'edit_post'             => 'edit_academy_announcement',
					'read_post'             => 'read_academy_announcement',
					'delete_post'           => 'delete_academy_announcement',
					'delete_posts'          => 'delete_academy_announcements',
					'edit_posts'            => 'edit_academy_announcements',
					'edit_others_posts'     => 'edit_others_academy_announcements',
					'publish_posts'         => 'publish_academy_announcements',
					'read_private_posts'    => 'read_private_academy_announcements',
					'create_posts'          => 'edit_academy_announcements',
				),
			)
		);
	}

	public function register_academy_courses_meta() {
		$course_meta = [
			'academy_course_type'                       => 'string',
			// Canonical price for the price-driven Free/Paid derivation in the
			// Course Type UI — always writable regardless of which (if any)
			// monetization engine is configured; a linked WooCommerce/EDD
			// product's own price is kept in sync with this when an engine
			// is active, but this value is the source of truth for whether
			// the course is 'free' or 'paid'.
			'academy_course_price'                      => 'number',
			'academy_course_product_id'                 => 'integer',
			'academy_course_download_id'                => 'integer',
			'academy_store_membership'                  => 'integer',
			'academy_course_max_students'               => 'integer',
			'academy_course_language'                   => 'string',
			'academy_course_difficulty_level'           => 'string',
			'academy_course_benefits'                   => 'string',
			'academy_course_requirements'               => 'string',
			'academy_course_audience'                   => 'string',
			'academy_course_materials_included'         => 'string',
			'academy_is_enabled_course_qa'              => 'boolean',
			'academy_is_enabled_course_announcements'   => 'boolean',
			'academy_is_disabled_course_review'         => 'boolean',
			'academy_course_certificate_id'             => 'integer',
			'academy_course_enable_certificate'         => 'boolean',
			'academy_courses_mempr_membership_id'       => 'integer',
			'academy_course_timer_enabled'              => 'boolean',
			'academy_course_timer_duration_value'       => 'integer',
			'academy_course_timer_duration_unit'        => 'string',
			'academy_course_timer_expiry_action'        => 'string',
			// Per-course meeting reminder lead times (Notifications addon).
			// `mode` is 'global' | 'custom'; `offsets` is a JSON array of
			// minutes, e.g. '[1440,60]'.
			'academy_course_reminder_mode'              => 'string',
			'academy_course_reminder_offsets'           => 'string',
			'academy_course_is_sticky'                  => 'boolean',
		];

		if ( \Academy\Helper::get_settings( 'is_enabled_course_coming_soon' ) ) {
			$course_meta['academy_course_coming_soon_end_date']  = 'string';
		}

		foreach ( $course_meta as $meta_key => $meta_value_type ) {
			register_meta(
				'post',
				$meta_key,
				array(
					'object_subtype' => 'academy_courses',
					'type'           => $meta_value_type,
					'single'         => true,
					'show_in_rest'   => true,
				)
			);
		}

		register_meta( 'post',
			'academy_rcp_membership_levels',
			array(
				'object_subtype' => 'academy_courses',
				'type'           => 'array',
				'single'         => true,
				'show_in_rest'   => [
					'schema' => array(
						'items' => array(
							'type'       => 'integer',
						),
					),
				],
			)
		);

		register_meta(
			'post',
			'academy_course_duration',
			array(
				'object_subtype' => 'academy_courses',
				'type'           => 'array',
				'single'         => true,
				'show_in_rest'   => [
					'schema' => array(
						'items' => array(
							'type'       => 'integer',
							'properties' => [
								'hours'   => array(
									'type' => 'integer',
								),
								'minutes' => array(
									'type' => 'integer',
								),
								'seconds' => array(
									'type' => 'integer',
								),
							],
						),
					),
				],
			)
		);

		register_meta(
			'post',
			'academy_course_intro_video',
			array(
				'object_subtype'    => 'academy_courses',
				'type'              => 'array',
				'single'            => true,
				'sanitize_callback' => array( '\\Academy\\Helper', 'sanitize_course_intro_video' ),
				'show_in_rest'   => [
					'schema' => array(
						'items' => array(
							'type'       => 'string',
							'properties' => [
								'type' => array(
									'type' => 'string',
								),
								'url'  => array(
									'type' => 'string',
								),
							],
						),
					),
				],
			)
		);

		register_meta(
			'post',
			'academy_course_curriculum',
			array(
				'object_subtype'    => 'academy_courses',
				'type'              => 'array',
				'single'            => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_course_curriculum' ),
				'show_in_rest'   => [
					'schema' => array(
						'items' => array(
							'type'       => 'object',
							'properties' => [
								'topics'  => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'id'   => array(
												'type' => 'integer',
											),
											'name' => array(
												'type' => 'string',
											),
											'type' => array(
												'type' => 'string',
											),
											'topics' => array(
												'type'       => 'array',
												'items' => array(
													'type'       => 'object',
													'properties' => array(
														'id'   => array(
															'type' => 'integer',
														),
														'name' => array(
															'type' => 'string',
														),
														'type' => array(
															'type' => 'string',
														),
													)
												)
											)
										),
									),
								),
								'title'   => array(
									'type' => 'string',
								),
								'content' => array(
									'type' => 'string',
								),
							],
						),
					),
				],
			)
		);

		$this->register_academy_meta();
	}

	public function register_academy_announcement_meta() {
		register_meta(
			'post',
			'academy_announcements_course_ids',
			array(
				'object_subtype' => 'academy_announcement',
				'type'           => 'array',
				'single'         => true,
				'show_in_rest'   => [
					'schema' => array(
						'items' => array(
							'type'       => 'object',
							'properties' => [
								'label'   => array(
									'type' => 'string',
								),
								'value'   => array(
									'type' => 'integer',
								),
							],
						),
					),
				],
			)
		);
	}

	public function register_academy_courses_category_meta() {
		register_meta(
			'term',
			'academy_category_image',
			array(
				'object_subtype' => 'academy_courses_category',
				'type'           => 'integer',
				'single'         => true,
				'show_in_rest'   => true,
				'auth_callback'  => function () {
					return current_user_can( 'manage_categories' );
				},
			)
		);

		register_rest_field(
			'academy_courses_category',
			'category_image_url',
			array(
				'get_callback' => function ( $term ) {
					return Helper::get_the_course_category_image_url( $term['id'] );
				},
			)
		);
	}

	public function create_academy_lesson_post_type() {
		$post_type = 'academy_lessons';
		register_post_type(
			$post_type,
			array(
				'labels'                => array(
					'name'                  => esc_html__( 'Lessons', 'academy' ),
					'singular_name'         => esc_html__( 'Lesson', 'academy' ),
					'search_items'          => esc_html__( 'Search lessons', 'academy' ),
					'parent_item_colon'     => esc_html__( 'Parent lessons:', 'academy' ),
					'not_found'             => esc_html__( 'No lessons found.', 'academy' ),
					'not_found_in_trash'    => esc_html__( 'No lessons found in Trash.', 'academy' ),
					'archives'              => esc_html__( 'Lesson archives', 'academy' ),
					'view_item'            => esc_html__( 'View Lesson', 'academy' ),
				),
				'public'                => true,
				'publicly_queryable'    => true,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_in_admin_bar'     => false,
				'show_in_nav_menus'     => false,
				'hierarchical'          => true,
				'rewrite'               => array( 'slug' => 'lesson' ),
				'query_var'             => true,
				'has_archive'           => true,
				'delete_with_user'      => false,
				'supports' => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'custom-fields', 'comments', 'post-formats' ),
				'show_in_rest' => true,
				// Stock controller would serve every published lesson (paid content) to anyone.
				'rest_controller_class' => RestPrivatePostsController::class,
				'capability_type'           => 'post',
				'capabilities'              => array(
					'edit_post'             => 'edit_academy_lesson',
					'read_post'             => 'read_academy_lesson',
					'delete_post'           => 'delete_academy_lesson',
					'delete_posts'          => 'delete_academy_lessons',
					'edit_posts'            => 'edit_academy_lessons',
					'edit_others_posts'     => 'edit_others_academy_lessons',
					'publish_posts'         => 'publish_academy_lessons',
					'read_private_posts'    => 'read_private_academy_lessons',
					'create_posts'          => 'edit_academy_lessons',
				),
			)
		);
	}

	private function register_academy_meta() {
		/**
		 * Extension point so other plugins register their own course meta
		 * without Academy hardcoding the keys here. Each entry is
		 * `'<meta_key>' => array( ...register_meta() args... )`; missing
		 * `object_subtype` / `single` / `sanitize_callback` fall back to the
		 * course defaults below. Contributors add to this filter only when
		 * their plugin is loaded, so nothing here carries weight when that
		 * plugin is absent.
		 *
		 * SECURITY NOTE: `show_in_rest` defaults to `false`. Non-protected
		 * meta keys (i.e. not prefixed with `_`) registered with
		 * `show_in_rest => true` are exposed to the REST API for *any* client
		 * that can read the post — `auth_callback` only gates writes, not
		 * reads. Plugins that need their field in the REST response must opt
		 * in explicitly via `'show_in_rest' => true` in their own args.
		 *
		 * @param array $fields Map of meta key => register_meta() args.
		 */
		$extra_course_meta = apply_filters( 'academy/course/register_meta_fields', array() );
		if ( is_array( $extra_course_meta ) ) {
			foreach ( $extra_course_meta as $meta_key => $meta_args ) {
				if ( ! is_string( $meta_key ) || '' === $meta_key || ! is_array( $meta_args ) ) {
					continue;
				}

				// Prevent silent collisions: if this key is already registered
				// for this subtype (by Academy core or another plugin), skip it
				// rather than letting a later call silently overwrite the first.
				if ( registered_meta_key_exists( 'post', $meta_key, 'academy_courses' ) ) {
					_doing_it_wrong(
						'academy/course/register_meta_fields',
						esc_html(
							sprintf(
								'Academy: meta key "%s" is already registered for "academy_courses"; skipping duplicate registration from academy/course/register_meta_fields.',
								$meta_key
							)
						),
						esc_html( ACADEMY_VERSION )
					);
					continue;
				}

				$meta_args = wp_parse_args(
					$meta_args,
					array(
						'object_subtype'    => 'academy_courses',
						'single'            => true,
						'show_in_rest'      => false, // opt-in, not opt-out — see docblock above.
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					)
				);

				// register_meta() requires a valid type; guard against a plugin
				// passing something bogus so we don't fail silently with no signal.
				$valid_types = array( 'string', 'boolean', 'integer', 'number', 'array', 'object' );
				if ( ! in_array( $meta_args['type'], $valid_types, true ) ) {
					_doing_it_wrong(
						'academy/course/register_meta_fields',
						esc_html(
							sprintf(
								'Academy: meta key "%s" registered with invalid type "%s"; skipping.',
								$meta_key,
								is_scalar( $meta_args['type'] ) ? (string) $meta_args['type'] : gettype( $meta_args['type'] )
							)
						),
						esc_html( ACADEMY_VERSION )
					);
					continue;
				}

				// If a plugin declares a structured type but didn't supply its own
				// sanitize_callback, don't silently sanitize an array/object as a
				// string — better to require them to be explicit than to mangle data.
				if ( in_array( $meta_args['type'], array( 'array', 'object' ), true )
					&& 'sanitize_text_field' === $meta_args['sanitize_callback']
				) {
					_doing_it_wrong(
						'academy/course/register_meta_fields',
						esc_html(
							sprintf(
								'Academy: meta key "%s" has type "%s" but no explicit sanitize_callback; skipping registration.',
								$meta_key,
								$meta_args['type']
							)
						),
						esc_html( ACADEMY_VERSION )
					);
					continue;
				}

				$registered = register_meta( 'post', $meta_key, $meta_args );

				if ( false === $registered ) {
					_doing_it_wrong(
						'academy/course/register_meta_fields',
						esc_html( sprintf( 'Academy: register_meta() failed for key "%s".', $meta_key ) ),
						esc_html( ACADEMY_VERSION )
					);
				}
			}//end foreach
		}//end if
	}
}
