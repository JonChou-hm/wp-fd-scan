<?php
/**
 * Event custom post type registration.
 *
 * @package Zeventra
 */

namespace Zeventra\CPT\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event post type.
 */
class Event {

	/**
	 * Bootstrap the post type.
	 *
	 * @return void
	 */
	public static function init() {
		new self();
	}

	/**
	 * Hook registration.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_post_type' ] );

		add_action( 'restrict_manage_posts', [ $this, 'add_admin_filters' ] );
		add_action( 'pre_get_posts', [ $this, 'filter_event_query' ] );

		add_filter( 'manage_zozo_event_posts_columns', [ $this, 'add_shortcode_column' ] );
		add_action( 'update_option_zozo_eventcalendar', [ $this, 'zozo_flush_event_rewrite_rules_on_settings_update' ], 10, 3 );
	}

	/**
	 * Register zozo_event post type.
	 *
	 * @return void
	 */
	public function register_post_type() {

		$event_slug = \Zeventra\Helper::get_options( 'zozo_event_rewrite_slug', 'zozo-events' );
		$labels = [
			'name'          => __( 'Events', 'zeventra' ),
			'singular_name' => __( 'Event', 'zeventra' ),
			'add_new_item'  => __( 'Add Event', 'zeventra' ),
			'edit_item'     => __( 'Edit Event', 'zeventra' ),
			'menu_name'     => __( 'Events', 'zeventra' ),
		];
		$args = [
			'labels'          => $labels,
			'public'          => true,
			'menu_icon'       => 'dashicons-calendar-alt',
			'has_archive'     => true,
			'rewrite'         => [
				'slug'       => $event_slug,
				'with_front' => false,
			],
			'show_in_menu'    => true,
			'supports'        => [ 'title', 'editor', 'thumbnail', 'excerpt', 'author' ],

			'capability_type' => [ 'zozo_event', 'zozo_events' ],
			'map_meta_cap'    => true,

			'capabilities'    => [
				'edit_post'              => 'edit_event',
				'delete_post'            => 'delete_event',

				'edit_posts'             => 'edit_events',
				'edit_others_posts'      => 'edit_others_events',
				'publish_posts'          => 'publish_events',
				'read_private_posts'     => 'read_private_events',

				'delete_posts'           => 'delete_events',
				'delete_private_posts'  => 'delete_private_events',
				'delete_published_posts' => 'delete_published_events',
				'delete_others_posts'    => 'delete_others_events',

				'edit_private_posts'     => 'edit_private_events',
				'edit_published_posts'   => 'edit_published_events',
			],
			'publicly_queryable' => true,
		];
		register_post_type( 'zozo_event', $args );
	}

	/**
	 * Flush rewrite rules when event slug changes.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Previous option value.
	 * @param mixed  $value     New option value.
	 * @return void
	 */
	public function zozo_flush_event_rewrite_rules_on_settings_update( $option, $old_value, $value ) {

		if ( 'zozo_eventcalendar' !== $option ) {
			return;
		}

		$old_value = is_array( $old_value ) ? $old_value : [];
		$value     = is_array( $value ) ? $value : [];

		$old_slug = ! empty( $old_value['zozo_event_rewrite_slug'] )
			? sanitize_title( $old_value['zozo_event_rewrite_slug'] )
			: 'zozo-events';

		$new_slug = ! empty( $value['zozo_event_rewrite_slug'] )
			? sanitize_title( $value['zozo_event_rewrite_slug'] )
			: 'zozo-events';

		if ( $old_slug !== $new_slug ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Admin list filters.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	public function add_admin_filters( $post_type ) {
		if ( 'zozo_event' !== $post_type ) {
			return;
		}

		wp_nonce_field( 'zozo_filter_events', 'zozo_filter_events_nonce', false );

		$filters_valid = isset( $_GET['zozo_filter_events_nonce'] )
			&& wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_GET['zozo_filter_events_nonce'] ) ),
				'zozo_filter_events'
			);

		$organizers = get_terms(
			[
				'taxonomy'   => 'zozo_organizer',
				'hide_empty' => false,
			]
		);

		if ( ! empty( $organizers ) && ! is_wp_error( $organizers ) ) {
			$current_organizer = ( $filters_valid && isset( $_GET['zozo_organizer'] ) ) ? sanitize_text_field( wp_unslash( $_GET['zozo_organizer'] ) ) : '';

			echo '<select name="zozo_organizer" style="margin-right:10px;">';
			echo '<option value="">' . esc_html__( 'All Organizers', 'zeventra' ) . '</option>';

			foreach ( $organizers as $organizer ) {
				echo '<option value="' . esc_attr( $organizer->slug ) . '" ' .
					selected( $current_organizer, $organizer->slug, false ) .
					'>' . esc_html( $organizer->name ) . '</option>';
			}

			echo '</select>';
		}

		$checked = ( $filters_valid && ! empty( $_GET['upcoming_only'] ) ) ? 'checked' : '';

		echo '<label><input type="checkbox" name="upcoming_only" value="1" ' .
			esc_attr( $checked ) . '> ' .
			esc_html__( 'Upcoming Only', 'zeventra' ) .
			'</label>';
	}

	/**
	 * Apply admin list query filters.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function filter_event_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'zozo_event' !== $query->get( 'post_type' ) ) {
			return;
		}

		if (
			! isset( $_GET['zozo_filter_events_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_GET['zozo_filter_events_nonce'] ) ),
				'zozo_filter_events'
			)
		) {
			return;
		}

		if ( ! empty( $_GET['zozo_organizer'] ) ) {
			$query->set(
				'tax_query',
				[
					[
						'taxonomy' => 'zozo_organizer',
						'field'    => 'slug',
						'terms'    => sanitize_text_field( wp_unslash( $_GET['zozo_organizer'] ) ),
					],
				]
			);
		}

		if ( ! empty( $_GET['upcoming_only'] ) ) {
			if ( function_exists( 'zozo_eb_apply_occurrence_query_args' ) ) {
				$up_args = zozo_eb_apply_occurrence_query_args(
					array(
						'meta_query' => array(),
					),
					'upcoming'
				);
				if ( ! empty( $up_args['meta_query'] ) ) {
					$query->set( 'meta_query', $up_args['meta_query'] );
				}
				if ( ! empty( $up_args['meta_key'] ) ) {
					$query->set( 'meta_key', $up_args['meta_key'] );
				}
				if ( ! empty( $up_args['orderby'] ) ) {
					$query->set( 'orderby', $up_args['orderby'] );
				}
				if ( ! empty( $up_args['order'] ) ) {
					$query->set( 'order', $up_args['order'] );
				}
			} else {
				$query->set(
					'meta_query',
					[
						[
							'key'     => '_zozo_start_date',
							'value'   => gmdate( 'Y-m-d' ),
							'compare' => '>=',
							'type'    => 'DATE',
						],
					]
				);
			}
		}
	}

	/**
	 * Add shortcode admin column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_shortcode_column( $columns ) {
		if ( isset( $columns['views'] ) ) {
			unset( $columns['views'] );
		}
		if ( isset( $columns['author'] ) ) {
			unset( $columns['author'] );
		}
		if ( isset( $columns['comments'] ) ) {
			unset( $columns['comments'] );
		}
		if ( isset( $columns['date'] ) ) {
			unset( $columns['date'] );
		}
		return $columns;
	}

}

Event::init();
