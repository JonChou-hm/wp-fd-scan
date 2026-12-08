<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Quiz' ) ) {
	class Wpcsq_Quiz {
		protected static $instance = null;

		const POST_TYPE = 'wpc_smart_quiz';

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			add_action( 'init', [ $this, 'register_post_type' ] );
		}

		/**
		 * Register the quiz custom post type.
		 */
		function register_post_type() {
			$labels = [
				'name'               => esc_html__( 'Shop Quizzes', 'wpc-shop-quiz' ),
				'singular_name'      => esc_html__( 'Shop Quiz', 'wpc-shop-quiz' ),
				'add_new'            => esc_html__( 'Add New Quiz', 'wpc-shop-quiz' ),
				'add_new_item'       => esc_html__( 'Add New Quiz', 'wpc-shop-quiz' ),
				'edit_item'          => esc_html__( 'Edit Quiz', 'wpc-shop-quiz' ),
				'new_item'           => esc_html__( 'New Quiz', 'wpc-shop-quiz' ),
				'view_item'          => esc_html__( 'View Quiz', 'wpc-shop-quiz' ),
				'search_items'       => esc_html__( 'Search Quizzes', 'wpc-shop-quiz' ),
				'not_found'          => esc_html__( 'No quizzes found', 'wpc-shop-quiz' ),
				'not_found_in_trash' => esc_html__( 'No quizzes found in trash', 'wpc-shop-quiz' ),
				'menu_name'          => esc_html__( 'Shop Quiz', 'wpc-shop-quiz' ),
			];

			$args = [
				'labels'       => $labels,
				'public'       => false,
				'show_ui'      => false,
				'show_in_menu' => false,
				'supports'     => [ 'title' ],
				'has_archive'  => false,
				'rewrite'      => false,
			];

			register_post_type( self::POST_TYPE, $args );
		}

		/**
		 * Get a quiz by ID.
		 *
		 * @param int $quiz_id Quiz post ID.
		 *
		 * @return array|false Quiz data array or false.
		 */
		public static function get_quiz( $quiz_id ) {
			$post = get_post( $quiz_id );

			if ( ! $post || $post->post_type !== self::POST_TYPE ) {
				return false;
			}

			return [
				'id'           => $post->ID,
				'title'        => $post->post_title,
				'status'       => $post->post_status,
				'steps'        => self::get_steps( $quiz_id ),
				'settings'     => self::get_quiz_settings( $quiz_id ),
				'result_rules' => self::get_result_rules( $quiz_id ),
			];
		}

		/**
		 * Get quiz steps.
		 */
		public static function get_steps( $quiz_id ) {
			$steps = get_post_meta( $quiz_id, '_wpcsq_steps', true );

			return is_array( $steps ) ? $steps : [];
		}

		/**
		 * Get quiz settings.
		 */
		public static function get_quiz_settings( $quiz_id ) {
			$settings = get_post_meta( $quiz_id, '_wpcsq_quiz_settings', true );

			$defaults = [
				'result_layout'    => 'grid',
				'max_results'      => 5,
				'show_explanation' => 'yes',
				'show_progress'    => 'yes',
				'allowed_roles'    => [ 'all' ],
				'exclude_oos'      => 'yes',
				'exclude_types'    => [],
				'show_filter'      => 'no',
				'result_heading'   => '',
				'result_desc'      => '',
				'show_retake'      => 'yes',
				'show_share'       => 'no',
				'show_add_to_cart' => 'yes',
				'link_target'      => 'self',
				'progress_format'  => 'percent',
				'email_gate'       => 'no',
				'welcome_enabled'  => 'no',
				'welcome_heading'  => '',
				'welcome_desc'     => '',
				'welcome_btn'      => '',
				'coupon_enabled'   => 'no',
				'coupon_type'      => 'percent',
				'coupon_value'     => '',
				'coupon_prefix'    => 'QUIZ',
				'quiz_theme'       => 'default',
				'quiz_primary'     => '#6366f1',
				'quiz_transition'  => 'slide',
			];

			return wp_parse_args( is_array( $settings ) ? $settings : [], $defaults );
		}

		/**
		 * Get result mapping rules.
		 */
		public static function get_result_rules( $quiz_id ) {
			$rules = get_post_meta( $quiz_id, '_wpcsq_result_rules', true );

			$defaults = [
				'mode'         => 'weighted',
				'direct_rules' => [],
				'score_rules'  => [],
			];

			return wp_parse_args( is_array( $rules ) ? $rules : [], $defaults );
		}

		/**
		 * Save quiz data.
		 */
		public static function save_quiz( $quiz_id, $data ) {
			if ( isset( $data['title'] ) ) {
				wp_update_post( [
					'ID'         => $quiz_id,
					'post_title' => sanitize_text_field( $data['title'] ),
				] );
			}

			if ( isset( $data['steps'] ) ) {
				update_post_meta( $quiz_id, '_wpcsq_steps', $data['steps'] );
			}

			if ( isset( $data['settings'] ) ) {
				update_post_meta( $quiz_id, '_wpcsq_quiz_settings', $data['settings'] );
			}

			if ( isset( $data['result_rules'] ) ) {
				update_post_meta( $quiz_id, '_wpcsq_result_rules', $data['result_rules'] );
			}
		}

		/**
		 * Create a new quiz.
		 *
		 * @return int|WP_Error Quiz post ID or error.
		 */
		public static function create_quiz( $title = '' ) {
			if ( empty( $title ) ) {
				$title = esc_html__( 'New Quiz', 'wpc-shop-quiz' );
			}

			$quiz_id = wp_insert_post( [
				'post_type'   => self::POST_TYPE,
				'post_title'  => sanitize_text_field( $title ),
				'post_status' => 'draft',
			] );

			if ( ! is_wp_error( $quiz_id ) ) {
				// Set default steps with one example question
				$default_steps = [
					[
						'id'       => Wpcsq_Helper::generate_key(),
						'order'    => 0,
						'question' => esc_html__( 'What are you looking for?', 'wpc-shop-quiz' ),
						'type'     => 'image',
						'required' => true,
						'answers'  => [
							[
								'id'    => Wpcsq_Helper::generate_key(),
								'label' => esc_html__( 'Option A', 'wpc-shop-quiz' ),
								'image' => '',
								'score' => [],
							],
							[
								'id'    => Wpcsq_Helper::generate_key(),
								'label' => esc_html__( 'Option B', 'wpc-shop-quiz' ),
								'image' => '',
								'score' => [],
							],
						],
					],
				];

				update_post_meta( $quiz_id, '_wpcsq_steps', $default_steps );
			}

			return $quiz_id;
		}

		/**
		 * Get all quizzes.
		 */
		public static function get_all_quizzes( $status = 'any' ) {
			$args = [
				'post_type'      => self::POST_TYPE,
				'post_status'    => $status,
				'posts_per_page' => - 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			];

			return get_posts( $args );
		}

		/**
		 * Duplicate a quiz.
		 */
		public static function duplicate_quiz( $quiz_id ) {
			$quiz = self::get_quiz( $quiz_id );

			if ( ! $quiz ) {
				return false;
			}

			$new_id = self::create_quiz( $quiz['title'] . ' (Copy)' );

			if ( is_wp_error( $new_id ) ) {
				return false;
			}

			self::save_quiz( $new_id, [
				'steps'        => $quiz['steps'],
				'settings'     => $quiz['settings'],
				'result_rules' => $quiz['result_rules'],
			] );

			return $new_id;
		}

		/**
		 * Create a quiz from a template.
		 *
		 * @param string $template_slug Template identifier.
		 *
		 * @return int|WP_Error|false Quiz post ID, WP_Error, or false if template not found.
		 */
		public static function create_from_template( $template_slug ) {
			$template = Wpcsq_Templates::get_template( $template_slug );

			if ( ! $template ) {
				return false;
			}

			$quiz_id = self::create_quiz( $template['title'] );

			if ( is_wp_error( $quiz_id ) ) {
				return $quiz_id;
			}

			// Merge template settings with defaults
			$settings = wp_parse_args(
				$template['settings'] ?? [],
				self::get_quiz_settings( $quiz_id )
			);

			self::save_quiz( $quiz_id, [
				'steps'        => $template['steps'] ?? [],
				'settings'     => $settings,
				'result_rules' => $template['rules'] ?? [ 'mode' => 'weighted' ],
			] );

			return $quiz_id;
		}
	}
}
