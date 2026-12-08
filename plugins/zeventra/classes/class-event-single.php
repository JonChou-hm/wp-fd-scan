<?php
/**
 * Modular Event Single renderer.
 *
 * Extracts the section-rendering markup that historically lived inline in
 * cpts/templates/single-event.php into small, reusable, echo-based methods
 * that any template, Elementor widget, or future single template can call
 * with just a post ID.
 *
 * The ZEVENTRA_EB_Helper class, zozo_get_option() and zozo_eb_get_related_events()
 * globals used by the legacy template are also declared here (guarded with
 * class_exists()/function_exists()) so this file can eventually become the
 * single source of truth for those globals without breaking any code that
 * still references them by their original (unnamespaced) names.
 *
 * @package Zeventra
 */

namespace {

	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}

	if ( ! class_exists( 'ZEVENTRA_EB_Helper' ) ) {

		/**
		 * BC: originally declared inline in cpts/templates/single-event.php.
		 */
		class ZEVENTRA_EB_Helper {

			public function __construct() {
				add_filter( 'zozo_event_next_date', array( $this, 'zozo_get_next_event_date' ), 10, 2 );
			}

			public function zozo_get_next_event_date( $zozo_eb_next_date, $post_id ) {

				if ( function_exists( 'zozo_eb_get_active_occurrence' ) ) {
					$zozo_event_next = zozo_eb_get_active_occurrence( $post_id );
					if ( ! $zozo_event_next ) {
						return '';
					}

					return date_i18n( get_option( 'date_format' ), $zozo_event_next['start'] );
				}

				if ( function_exists( 'zozo_eb_get_next_occurrence' ) ) {
					$zozo_event_next = zozo_eb_get_next_occurrence( $post_id );
					if ( ! $zozo_event_next ) {
						return '';
					}

					return date_i18n( get_option( 'date_format' ), $zozo_event_next['start'] );
				}

				return $zozo_eb_next_date;
			}

			public static function decode( $value ) {
				if ( is_string( $value ) && ( str_starts_with( $value, '{' ) || str_starts_with( $value, '[' ) ) ) {
					$decoded = json_decode( $value, true );
					return $decoded ?: $value;
				}
				return $value;
			}

		}
	}

	if ( empty( $GLOBALS['zozo_eb_helper_instance'] ) || ! ( $GLOBALS['zozo_eb_helper_instance'] instanceof ZEVENTRA_EB_Helper ) ) {
		// Instantiated once (guarded) so the zozo_event_next_date filter isn't registered twice
		// if this file and the legacy inline declaration in single-event.php both ever load.
		$GLOBALS['zozo_eb_helper_instance'] = new ZEVENTRA_EB_Helper();
	}

	if ( ! function_exists( 'zozo_get_option' ) ) {

		/**
		 * BC: originally declared inline in cpts/templates/single-event.php.
		 *
		 * Related Events keys resolve via zozo_related_event_settings_option.
		 * Other zozo_* Event Single keys resolve via zozo_event_settings_option.
		 */
		function zozo_get_option( $key, $global, $meta ) {

			$helper = new \Zeventra\Helper();

			$related_keys = array(
				'zozo_single_related_events',
				'zozo_single_related_events_by',
				'zozo_single_related_events_count',
				'zozo_single_related_events_orderby',
				'zozo_related_events_layout',
				'zozo_related_events_columns',
				'zozo_related_slider_autoplay',
				'zozo_related_slider_delay',
				'zozo_related_slider_navigation',
				'zozo_related_slider_pagination',
				'zozo_related_slider_effect',
			);

			if ( in_array( $key, $related_keys, true ) ) {
				$related_selector = 'zozo_related_event_settings_option';

				// Missing selector = Default (inherit global).
				if (
					! isset( $meta[ $related_selector ] ) ||
					'default' === $meta[ $related_selector ]
				) {
					return $helper->get_options( $key, null );
				}

				if ( array_key_exists( $key, $meta ) ) {
					return $meta[ $key ];
				}

				return $helper->get_options( $key, null );
			}

			$sections = array(
				'zozo_' => 'zozo_event_settings_option',
			);

			foreach ( $sections as $prefix => $selector ) {

				if ( strpos( $key, $prefix ) === 0 ) {

					if ( isset( $meta[ $selector ] ) && 'default' === $meta[ $selector ] ) {
						return $helper->get_options( $key, null );
					}

					break;
				}
			}

			if ( array_key_exists( $key, $meta ) ) {
				return $meta[ $key ];
			}

			return $helper->get_options( $key, null );
		}
	}

	if ( ! function_exists( 'zozo_eb_get_related_events' ) ) {

		/**
		 * BC: originally declared inline in cpts/templates/single-event.php.
		 */
		function zozo_eb_get_related_events( $post_id, $limit = 3 ) {

			$global = get_option( 'zozo_eventcalendar', array() );
			if ( ! is_array( $global ) ) {
				$global = array();
			}

			foreach ( $global as $key => $zozo_event_value ) {
				$global[ $key ] = ZEVENTRA_EB_Helper::decode( $zozo_event_value );
			}

			$meta = get_post_meta( $post_id, '_zozo_event_options', true );
			if ( ! is_array( $meta ) ) {
				$meta = array();
			}

			// Visibility is controlled by plugin zozo_single_related_events + per-event _zozo_enable_related_events.
			$relation = zozo_get_option( 'zozo_single_related_events_by', $global, $meta );

			if ( empty( $relation ) ) {
				$relation = 'category';
			}

			$orderby = zozo_get_option( 'zozo_single_related_events_orderby', $global, $meta );
			$allowed_orderby = array( 'date', 'title', 'rand', 'menu_order' );
			if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
				$orderby = 'date';
			}

			$order = 'DESC';
			if ( in_array( $orderby, array( 'title', 'menu_order' ), true ) ) {
				$order = 'ASC';
			}

			$taxonomies = array();

			switch ( $relation ) {

				case 'category':
					$taxonomies = array( 'zozo_event_category' );
					break;

				case 'tag':
					$taxonomies = array( 'zozo_event_tag' );
					break;

				case 'label':
					$taxonomies = array( 'zozo_event_label' );
					break;

				case 'organizer':
					$taxonomies = array( 'zozo_organizer' );
					break;

				case 'location':
					$taxonomies = array( 'zozo_location' );
					break;

				case 'all':
					$taxonomies = array(
						'zozo_event_category',
						'zozo_event_tag',
						'zozo_event_label',
						'zozo_organizer',
						'zozo_location',
					);
					break;
			}

			if ( empty( $taxonomies ) ) {
				return array();
			}

			$tax_query = array(
				'relation' => 'OR',
			);

			foreach ( $taxonomies as $taxonomy ) {

				$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );

				if ( empty( $terms ) || is_wp_error( $terms ) ) {
					continue;
				}

				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $terms,
				);
			}

			if ( count( $tax_query ) <= 1 ) {
				return array();
			}

			return get_posts(
				array(
					'post_type'           => 'zozo_event',
					'post_status'         => 'publish',
					'posts_per_page'      => absint( $limit ),
					'post__not_in'        => array( $post_id ),
					'ignore_sticky_posts' => true,
					'orderby'             => $orderby,
					'order'               => $order,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					'tax_query'           => $tax_query,
				)
			);
		}
	}
}

namespace Zeventra\Frontend {

	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}

	/**
	 * Reusable, echo-based Event Single section renderer.
	 *
	 * Every public method accepts a post ID as its first argument and prints
	 * markup directly (void return). Methods are safe to call outside The
	 * Loop; none of them depend on global $post except get_event_navigation(),
	 * which temporarily sets up post data for adjacent-post lookups.
	 */
	class Event_Single {

		/**
		 * Resolve global + per-event options, alignment classes, sidebar flags
		 * and layout structures used across the render methods below.
		 * Cached per post ID for the duration of the request.
		 *
		 * @param int $post_id Event post ID.
		 * @return array
		 */
		/**
		 * Per-request context cache.
		 *
		 * @var array<int, array>
		 */
		private static $context_cache = array();

		/**
		 * Clear per-request context cache (tests / option changes mid-request).
		 *
		 * @return void
		 */
		public static function clear_context_cache() {
			self::$context_cache = array();
		}

		public static function get_context( $post_id ) {
			$post_id = absint( $post_id );

			if ( isset( self::$context_cache[ $post_id ] ) ) {
				return self::$context_cache[ $post_id ];
			}

			$global_opts = get_option( 'zozo_eventcalendar', array() );
			if ( ! is_array( $global_opts ) ) {
				$global_opts = array();
			}

			foreach ( $global_opts as $key => $value ) {
				$global_opts[ $key ] = \ZEVENTRA_EB_Helper::decode( $value );
			}

			$meta_opts = get_post_meta( $post_id, '_zozo_event_options', true );
			if ( ! is_array( $meta_opts ) ) {
				$meta_opts = array();
			}

			$sidebar_position      = zozo_get_option( 'zozo_sidebar_alignment', $global_opts, $meta_opts ) ?? 'none';
			$sidebar_left_widgets  = zozo_get_option( 'zozo_sidebar_left_widgets', $global_opts, $meta_opts );
			$sidebar_right_widgets = zozo_get_option( 'zozo_sidebar_right_widgets', $global_opts, $meta_opts );

			$has_left_sidebar  = $sidebar_position !== 'none' && in_array( $sidebar_position, array( 'left', 'both' ), true );
			$has_right_sidebar = $sidebar_position !== 'none' && in_array( $sidebar_position, array( 'right', 'both' ), true );

			if ( $sidebar_position === 'none' ) {
				$main_col = 'col-lg-12';
			} elseif ( 'both' === $sidebar_position ) {
				$main_col = 'col-lg-6 order-lg-2 order-1';
			} else {
				$main_col = 'col-lg-8 order-lg-2 order-1';
			}

			$date_align         = 'align-left';
			$event_date_align   = 'align-left';
			$author_align       = 'align-left';
			$book_now_align     = 'align-left';
			$schedule_btn_align = 'align-left';

			$layout_opt = zozo_get_option( 'zozo_event_section_order', $global_opts, $meta_opts );
			$layout     = array();

			if ( is_array( $layout_opt ) && array_key_exists( 'enabled', $layout_opt ) && is_array( $layout_opt['enabled'] ) ) {
				// Explicit saved dragdrop (may be empty when all sections are disabled).
				$layout = $layout_opt['enabled'];
			} else {
				// Never configured — legacy content fallback.
				$layout = array(
					'title'                 => 'Title',
					'featured'              => 'Featured Image',
					'details'               => 'Event Details',
					'excerpt'               => 'Event Content',
					'notes'                 => 'Schedule / Notes',
					'event_labels'          => 'Event Labels',
					'event_countdown'       => 'Event Countdown',
					'event_schedule_button' => 'Event Schedule Button',
					'event_schedule_list'   => 'Event Schedule List',
					'event_schedule_tabs'   => 'Event Schedule Tabs',
					'event_schedule_slider' => 'Event Schedule Slider',
				);
			}

			$section_order_raw = is_array( $layout_opt ) ? $layout_opt : array();

			$details_opt   = zozo_get_option( 'zozo_event_details_items', $global_opts, $meta_opts );
			if ( is_array( $details_opt ) && array_key_exists( 'enabled', $details_opt ) && is_array( $details_opt['enabled'] ) ) {
				$details_items = $details_opt['enabled'];
			} else {
				$details_items = array(
					'event_date'      => 'Event Date',
					'event_time'      => 'Event Time',
					'event_location'  => 'Event Location',
					'event_organizer' => 'Event Organizer',
					'event_cost'      => 'Event Cost',
					'event_repeating' => 'Event Repeating',
					'event_status'    => 'Event Status',
				);
			}

			$header_opt   = zozo_get_option( 'zozo_event_header_items', $global_opts, $meta_opts );
			if ( is_array( $header_opt ) && array_key_exists( 'enabled', $header_opt ) && is_array( $header_opt['enabled'] ) ) {
				$header_items = $header_opt['enabled'];
			} else {
				$header_items = array();
			}

			$top_meta_items    = self::normalize_meta_columns( zozo_get_option( 'zozo_event_top_meta_items', $global_opts, $meta_opts ) );
			$bottom_meta_items = self::normalize_meta_columns( zozo_get_option( 'zozo_event_bottom_meta_items', $global_opts, $meta_opts ) );

			$show_custom_fields = (int) zozo_get_option( 'enable_custom_fields', $global_opts, $meta_opts ) === 1;
			$custom_fields      = $global_opts['event_custom_fields_repeater'] ?? array();

			$files = get_post_meta( $post_id, '_zozo_file_uploads', true );
			if ( is_string( $files ) && '' !== $files ) {
				$files = array( $files );
			}
			if ( ! is_array( $files ) ) {
				$files = array();
			}
			$has_files = ! empty( $files );

			$layout_width     = zozo_get_option( 'zozo_layout_width', $global_opts, $meta_opts ) ?? 'boxed';
			$container_class  = ( 'fullwidth' === $layout_width ) ? 'container-fluid' : 'container';
			$layout_class     = ( $has_left_sidebar && $has_right_sidebar ) ? 'zozo-double-sidebar' : '';

			$context = array(
				'global_opts'           => $global_opts,
				'meta_opts'             => $meta_opts,
				'sidebar_position'      => $sidebar_position,
				'sidebar_left_widgets'  => $sidebar_left_widgets,
				'sidebar_right_widgets' => $sidebar_right_widgets,
				'has_left_sidebar'      => $has_left_sidebar,
				'has_right_sidebar'     => $has_right_sidebar,
				'main_col'              => $main_col,
				'date_align'            => $date_align,
				'event_date_align'      => $event_date_align,
				'author_align'          => $author_align,
				'book_now_align'        => $book_now_align,
				'schedule_btn_align'    => $schedule_btn_align,
				'layout'                => $layout,
				'section_order_raw'     => $section_order_raw,
				'details_items'         => $details_items,
				'header_items'          => $header_items,
				'top_meta_items'        => $top_meta_items,
				'bottom_meta_items'     => $bottom_meta_items,
				'show_custom_fields'    => $show_custom_fields,
				'custom_fields'         => $custom_fields,
				'files'                 => $files,
				'has_files'             => $has_files,
				'layout_width'          => $layout_width,
				'container_class'       => $container_class,
				'layout_class'          => $layout_class,
			);

			self::$context_cache[ $post_id ] = $context;

			return $context;
		}

		/**
		 * Normalize top/bottom meta dragdrop into left/right columns.
		 * Supports legacy `enabled` + `disabled` shape.
		 *
		 * @param mixed $raw Saved option.
		 * @return array{left?:array,right?:array}
		 */
		private static function normalize_meta_columns( $raw ) {
			$out = array();

			if ( ! is_array( $raw ) ) {
				return $out;
			}

			// Legacy: enabled/disabled only (no left/right).
			if ( isset( $raw['enabled'] ) && is_array( $raw['enabled'] ) && ! isset( $raw['left'] ) && ! isset( $raw['right'] ) ) {
				if ( ! empty( $raw['enabled'] ) ) {
					$out['left'] = $raw['enabled'];
				}
				return $out;
			}

			if ( ! empty( $raw['left'] ) && is_array( $raw['left'] ) ) {
				$out['left'] = $raw['left'];
			}

			if ( ! empty( $raw['right'] ) && is_array( $raw['right'] ) ) {
				$out['right'] = $raw['right'];
			}

			return $out;
		}

		/**
		 * Find the zozo_schedule post linked to an event (cached per post ID).
		 *
		 * @param int $post_id Event post ID.
		 * @return \WP_Post[]
		 */
		private static function get_schedule_posts( $post_id ) {
			static $cache = array();

			if ( isset( $cache[ $post_id ] ) ) {
				return $cache[ $post_id ];
			}

			$schedule = get_posts(
				array(
					'post_type'      => 'zozo_schedule',
					'posts_per_page' => 1,
					'post_status'    => 'publish',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to find schedule posts linked to the current event via serialized post meta.
					'meta_query'     => array(
						array(
							'key'     => '_zozo_schedule_event',
							'value'   => '"' . $post_id . '"',
							'compare' => 'LIKE',
						),
					),
				)
			);

			if ( empty( $schedule ) ) {
				$schedule = get_posts(
					array(
						'post_type'      => 'zozo_schedule',
						'posts_per_page' => 1,
						'post_status'    => 'publish',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						'meta_key'       => '_zozo_schedule_event',
						'meta_value'     => $post_id,
					)
				);
			}

			$cache[ $post_id ] = $schedule;

			return $schedule;
		}

		/**
		 * Modern full-width header wrapping gallery/title/meta/actions.
		 * Supported zozo_event_header_items keys: gallery, title, event_date,
		 * labels, organizer, countdown, meta_top, meta_bottom, actions.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_header( $post_id ) {
			$context = self::get_context( $post_id );
			$items   = $context['header_items'];

			/*
			 * BC: when zozo_event_header_items has never been saved, only render
			 * the modern header if the legacy "hero" section was enabled.
			 * Sites that disabled Feature+Title keep title/featured in content.
			 */
			$header_opt     = zozo_get_option( 'zozo_event_header_items', $context['global_opts'], $context['meta_opts'] );
			$header_configured = is_array( $header_opt ) && array_key_exists( 'enabled', $header_opt );

			if ( ! $header_configured && empty( $items ) ) {
				if ( empty( $context['layout']['hero'] ) ) {
					return;
				}

				// Legacy Feature+Title → gallery + title.
				$items = array(
					'gallery' => 'Gallery',
					'title'   => 'Title',
				);
			}

			if ( empty( $items ) ) {
				return;
			}

			echo '<div class="zozo-event-single-header">';
			echo '<div class="zozo-event-header-inner">';

			foreach ( $items as $item => $value ) {
				switch ( $item ) {
					case 'gallery':
						self::get_event_gallery( $post_id, 'hero' );
						break;
					case 'title':
						echo '<div class="zozo-event-header-title container">';
						self::get_event_title( $post_id );
						echo '</div>';
						break;
					case 'countdown':
						echo '<div class="zozo-event-header-countdown container">';
						self::get_event_countdown( $post_id );
						echo '</div>';
						break;
					case 'meta_top':
						echo '<div class="zozo-event-header-meta-top zozo-event-single-meta-wrapper container">';
						self::get_event_meta_top( $post_id );
						echo '</div>';
						break;
					case 'meta_bottom':
						echo '<div class="zozo-event-header-meta-bottom zozo-event-single-meta-wrapper container">';
						self::get_event_meta_bottom( $post_id );
						echo '</div>';
						break;
					case 'thumbnail':
						echo '<div class="zozo-event-header-thumbnail">';
						self::get_event_featured_image( $post_id, 'hero' );
						echo '</div>';
						break;
					case 'map':
						echo '<div class="zozo-event-header-map">';
						self::get_event_map( $post_id, 'hero' );
						echo '</div>';
						break;
					case 'event_actions':
						echo '<div class="zozo-event-header-event-actions container">';
						self::get_event_booking( $post_id );
						echo '</div>';
						break;
				}
			}

			echo '</div>'; // .zozo-event-header-inner
			echo '</div>'; // .zozo-event-single-header
		}

		/**
		 * Summary of get_event_featured_image
		 * @param mixed $post_id
		 * @return void
		 */
		public static function get_event_featured_image( $post_id, $style = 'content' ) {
			if ( ! has_post_thumbnail( $post_id ) ) {
				return;
			}

			$is_hero = ( 'hero' === $style );
			$wrap_class = $is_hero
				? 'zozo-event-featured-image zozo-event-featured-image--hero'
				: 'zozo-event-featured-image zozo-event-featured-image--content';
			echo '<div class="' . esc_attr( $wrap_class ) . '">';
			echo get_the_post_thumbnail( $post_id, 'full', array( 'class' => 'zozo-event-featured-image-image' ) );
			echo '</div>';
		}

		/**
		 * Event gallery from `_zozo_event_gallery` (falls back to featured image).
		 *
		 * Renders a main Swiper + thumbnail Swiper (thumbs module).
		 * $style 'hero' wraps for the full-width header media area;
		 * $style 'content' (default) renders the content-section gallery.
		 *
		 * @param int    $post_id Event post ID.
		 * @param string $style   'content'|'hero'.
		 */
		public static function get_event_gallery( $post_id, $style = 'content' ) {
			$post_id = absint( $post_id );
			$ids     = self::get_gallery_attachment_ids( $post_id );

			if ( empty( $ids ) ) {
				return;
			}

			$is_hero   = ( 'hero' === $style );
			$wrap_class = $is_hero
				? 'zozo-event-gallery zozo-event-gallery--hero zozo-hero-thumbnail'
				: 'zozo-event-gallery zozo-event-gallery--content zozo-single-featured-image';

			echo '<div class="' . esc_attr( $wrap_class ) . '">';

			// Main slider.
			echo '<div class="swiper zozo-event-gallery-main">';
			echo '<div class="swiper-wrapper">';

			foreach ( $ids as $attachment_id ) {
				$image = wp_get_attachment_image(
					$attachment_id,
					'full',
					false,
					array(
						'class'   => 'zozo-event-gallery-image',
						'loading' => 'lazy',
					)
				);

				if ( ! $image ) {
					continue;
				}

				echo '<div class="swiper-slide">';
				echo wp_kses_post( $image );
				echo '</div>';
			}

			echo '</div>'; // .swiper-wrapper
			echo '</div>'; // .zozo-event-gallery-main

			// Thumbnail slider (pagination for main).
			if ( count( $ids ) > 1 ) {
				echo '<div class="swiper zozo-event-gallery-thumbs">';
				echo '<div class="swiper-wrapper">';

				foreach ( $ids as $attachment_id ) {
					$thumb = wp_get_attachment_image(
						$attachment_id,
						'full',
						false,
						array(
							'class'   => 'zozo-event-gallery-thumb-image',
							'loading' => 'lazy',
						)
					);

					if ( ! $thumb ) {
						continue;
					}

					echo '<div class="swiper-slide">';
					echo wp_kses_post( $thumb );
					echo '</div>';
				}

				echo '</div>'; // .swiper-wrapper
				echo '</div>'; // .zozo-event-gallery-thumbs
			}

			echo '</div>'; // .zozo-event-gallery
		}

		/**
		 * Collect gallery attachment IDs for an event.
		 * Prefers `_zozo_event_gallery`; falls back to the featured image.
		 *
		 * @param int $post_id Event post ID.
		 * @return int[]
		 */
		private static function get_gallery_attachment_ids( $post_id ) {
			$raw = get_post_meta( $post_id, '_zozo_event_gallery', true );
			$ids = array();

			if ( is_array( $raw ) ) {
				$ids = array_map( 'absint', $raw );
			} elseif ( is_string( $raw ) && '' !== $raw ) {
				$decoded = json_decode( $raw, true );
				if ( is_array( $decoded ) ) {
					$ids = array_map( 'absint', $decoded );
				} else {
					$ids = array_map( 'absint', array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
				}
			}

			$ids = array_values( array_filter( array_unique( $ids ) ) );

			if ( empty( $ids ) && has_post_thumbnail( $post_id ) ) {
				$ids[] = (int) get_post_thumbnail_id( $post_id );
			}

			return $ids;
		}

		/**
		 * Event title. $style 'hero' renders the plain hero heading,
		 * $style 'content' (default) renders the aligned content-section heading.
		 *
		 * @param int    $post_id Event post ID.
		 * @param string $style   'content'|'hero'.
		 */
		public static function get_event_title( $post_id ) {
			$title = zozo_eb_get_plain_post_title( $post_id );

			if ( '' === trim( (string) $title ) ) {
				return;
			}

			echo '<h1 class="event-single-title">' . esc_html( $title ) . '</h1>';
		}

		/**
		 * Render a single top/bottom meta row item by key.
		 *
		 * @param int    $post_id Event post ID.
		 * @param string $key     Meta item key.
		 */
		private static function render_header_meta_item( $post_id, $key ) {
			$context = self::get_context( $post_id );
			switch ( $key ) {

				case 'post_date':
					echo '<div class="' . esc_attr( $context['date_align'] ) . ' zozo-event-header-meta-item">';
					echo '<i class="fa-solid fa-calendar"></i> <strong>' . esc_html__( 'Published:', 'zeventra' ) . '</strong> ';
					echo esc_html( get_the_date( '', $post_id ) );
					echo '</div>';
					break;

				case 'post_author':
					$author_id = get_post_field( 'post_author', $post_id );
					echo '<div class="' . esc_attr( $context['author_align'] ) . ' zozo-event-header-meta-item">';
					echo '<i class="fa-solid fa-user"></i> <strong>' . esc_html__( 'Author:', 'zeventra' ) . '</strong> ';
					echo esc_html( get_the_author_meta( 'display_name', $author_id ) );
					echo '</div>';
					break;

				case 'event_date':
					self::get_event_date( $post_id );
					break;

				case 'event_time':
					self::get_event_time( $post_id );
					break;

				case 'event_status':
					$status = get_post_meta( $post_id, '_zozo_event_status', true );
					if ( empty( $status ) ) {
						break;
					}
					echo '<div class="zozo-event-header-meta-item">';
					echo '<i class="fa-solid fa-bookmark"></i>';
					echo esc_html( $status );
					echo '</div>';
					break;

				case 'social_share':
					self::get_event_social_share( $post_id );
					break;

				case 'event_categories':
					self::get_event_categories( $post_id );
					break;

				case 'event_tags':
					self::get_event_tags( $post_id );
					break;

				case 'event_labels':
					self::get_event_labels( $post_id );
					break;

				case 'event_location':
					$locations = get_the_terms( $post_id, 'zozo_location' );
					if ( ! empty( $locations ) && ! is_wp_error( $locations ) ) {
						foreach ( $locations as $location ) {
							$link = function_exists( 'zozo_eb_get_safe_term_url' )
								? zozo_eb_get_safe_term_url( $location )
								: '';
							echo '<div class="zozo-event-header-meta-item">';
							echo '<i class="fa-solid fa-location-dot"></i> ';
							if ( '' !== $link ) {
								echo '<a href="' . esc_url( $link ) . '">' . esc_html( $location->name ) . '</a>';
							} else {
								echo esc_html( $location->name );
							}
							echo '</div>';
						}
						break;
					}
					$free_location = function_exists( 'zozo_eb_get_event_location_label' )
						? zozo_eb_get_event_location_label( $post_id )
						: (string) get_post_meta( $post_id, '_zozo_location', true );
					if ( '' !== $free_location ) {
						echo '<div class="zozo-event-header-meta-item">';
						echo '<i class="fa-solid fa-location-dot"></i> ';
						echo esc_html( $free_location );
						echo '</div>';
					}
					break;

				case 'event_organizer':
					self::get_event_organizer( $post_id, 'meta' );
					break;

				case 'event_cost':
					$display = '';

					if (
						class_exists( 'Zeventra_EB_Booking_Functions' ) &&
						\Zeventra_EB_Booking_Functions::is_booking_enabled( $post_id )
					) {
						$price = \Zeventra_EB_Booking_Functions::get_event_ticket_price( $post_id );

						if ( $price <= 0 ) {
							$display = '<span class="amount">' . esc_html__( 'Free', 'zeventra' ) . '</span>';
						} elseif ( function_exists( 'zozo_eb_format_event_price' ) ) {
							$display = '<span class="amount">' . zozo_eb_format_event_price( $price, $post_id ) . '</span><span class="after-amount"> / ' . esc_html__( 'per person', 'zeventra' ) . '</span>';
						} else {
							$display = '<span class="amount">' . esc_html( (string) $price ) . '</span><span class="after-amount"> / ' . esc_html__( 'per person', 'zeventra' ) . '</span>';
						}
					}

					if ( $display ) {
						echo '<div class="zozo-event-header-meta-item zozo-event-meta-cost"> ' . wp_kses_post( $display ) . '</div>';
					}
					break;
			}
		}

		/**
		 * Loops zozo_event_top_meta_items (dragdrop enabled keys).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_meta_top( $post_id ) {
			$context = self::get_context( $post_id );
			$left    = ( isset( $context['top_meta_items']['left'] ) && is_array( $context['top_meta_items']['left'] ) ) ? $context['top_meta_items']['left'] : array();
			$right   = ( isset( $context['top_meta_items']['right'] ) && is_array( $context['top_meta_items']['right'] ) ) ? $context['top_meta_items']['right'] : array();

			if ( empty( $left ) && empty( $right ) ) {
				return;
			}

			if ( ! empty( $left ) ) {
				echo '<div class="zozo-event-single-meta-left">';
				foreach ( $left as $key => $value ) {
					self::render_header_meta_item( $post_id, $key );
				}
				echo '</div>';
			}

			if ( ! empty( $right ) ) {
				echo '<div class="zozo-event-single-meta-right">';
				foreach ( $right as $key => $value ) {
					self::render_header_meta_item( $post_id, $key );
				}
				echo '</div>';
			}
		}

		/**
		 * Loops zozo_event_bottom_meta_items (dragdrop enabled keys).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_meta_bottom( $post_id ) {
			$context = self::get_context( $post_id );
			$left    = ( isset( $context['bottom_meta_items']['left'] ) && is_array( $context['bottom_meta_items']['left'] ) ) ? $context['bottom_meta_items']['left'] : array();
			$right   = ( isset( $context['bottom_meta_items']['right'] ) && is_array( $context['bottom_meta_items']['right'] ) ) ? $context['bottom_meta_items']['right'] : array();

			if ( empty( $left ) && empty( $right ) ) {
				return;
			}

			if ( ! empty( $left ) ) {
				echo '<div class="zozo-event-single-meta-left">';
				foreach ( $left as $key => $value ) {
					self::render_header_meta_item( $post_id, $key );
				}
				echo '</div>';
			}

			if ( ! empty( $right ) ) {
				echo '<div class="zozo-event-single-meta-right">';
				foreach ( $right as $key => $value ) {
					self::render_header_meta_item( $post_id, $key );
				}
				echo '</div>';
			}
		}

		/**
		 * Event organizer detail item (also used by get_event_details()).
		 *
		 * @param int $post_id Event post ID.
		 * @param string $style 'detail' | 'meta'.
		 */
		public static function get_event_organizer( $post_id, $style = 'detail' ) {
			$organizers = get_the_terms( $post_id, 'zozo_organizer' );

			if ( empty( $organizers ) || is_wp_error( $organizers ) ) {
				return;
			}

			$links = array();

			foreach ( $organizers as $organizer ) {
				$link = get_term_link( $organizer );

				if ( ! is_wp_error( $link ) ) {
					$links[] = '<a href="' . esc_url( $link ) . '">' . esc_html( $organizer->name ) . '</a>';
				} else {
					$links[] = esc_html( $organizer->name );
				}
			}

			if ( 'detail' === $style ) {
				echo '<div class="zozo-detail-item zozo-event-organizer">';
				echo '<div class="zozo-detail-content">';
				echo '<span class="zozo-label">' . esc_html__( 'Organizer', 'zeventra' ) . '</span>';
				echo '<span class="zozo-value">' . wp_kses_post( implode( ', ', $links ) ) . '</span>';
				echo '</div></div>';
			} elseif ( 'meta' === $style ) {
				echo '<div class="zozo-event-header-meta-item">';
				echo '<i class="fa-solid fa-user-tie"></i> ' . wp_kses_post( implode( ', ', $links ) );
				echo '</div>';
			}
		}

		public static function get_event_organizer_details( $post_id ) {
			$organizers = get_the_terms( $post_id, 'zozo_organizer' );

			if ( empty( $organizers ) || is_wp_error( $organizers ) ) {
				return;
			}

			echo '<div class="zozo-details-card">';
			echo '<div class="zozo-event-single-organizer-details">';

			foreach ( $organizers as $organizer ) {
				$link = get_term_link( $organizer );
				$image_id = get_term_meta( $organizer->term_id, 'organizer_thumbnail', true );
				$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
				$name = $organizer->name;
				$designation = get_term_meta( $organizer->term_id, 'organizer_designation', true );
				$phone = get_term_meta( $organizer->term_id, 'organizer_tel', true );
				$email = get_term_meta( $organizer->term_id, 'organizer_email', true );
				$website = get_term_meta( $organizer->term_id, 'organizer_page_url', true );
				$experience = get_term_meta( $organizer->term_id, 'organizer_experience', true );
				$working_days = get_term_meta( $organizer->term_id, 'organizer_working_days', true );
				$facebook = get_term_meta( $organizer->term_id, 'organizer_facebook', true );
				$instagram = get_term_meta( $organizer->term_id, 'organizer_instagram', true );
				$linkedin = get_term_meta( $organizer->term_id, 'organizer_linkedin', true );
				$twitter = get_term_meta( $organizer->term_id, 'organizer_twitter', true );

				echo '<div class="zozo-single-organizer-item">';
					echo '<div class="row">';
						if ( $image_url ) {
							echo '<div class="col-12 col-md-5">';
								echo '<div class="zozo-organizer-image">';
								echo '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $organizer->name ) . '">';
								echo '</div>';
							echo '</div>';
						}
						echo '<div class="col-12 col-md-7">';
							echo '<h5 class="zozo-organizer-detail-name"><a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a></h5>';
							echo '<div class="zozo-organizer-content">';
								echo '<table class="zozo-organizer-details-table">';
									if ( isset( $designation ) && ! empty( $designation ) ) {
										echo '<tr>';
											echo '<td>' . esc_html__( 'Designation', 'zeventra' ) . '</td>';
											echo '<td>' . esc_html( $designation ) . '</td>';
										echo '</tr>';
									}
									if ( isset( $phone ) && ! empty( $phone ) ) {
										echo '<tr>';
											echo '<td>' . esc_html__( 'Phone', 'zeventra' ) . '</td>';
											echo '<td>' . esc_html( $phone ) . '</td>';
										echo '</tr>';
									}
									if ( isset( $email ) && ! empty( $email ) ) {
										echo '<tr>';
											echo '<td>' . esc_html__( 'Email', 'zeventra' ) . '</td>';
											echo '<td>' . esc_html( $email ) . '</td>';
										echo '</tr>';
									}
									if ( isset( $experience ) && ! empty( $experience ) ) {
										echo '<tr>';
											echo '<td>' . esc_html__( 'Experience', 'zeventra' ) . '</td>';
											echo '<td>' . esc_html( $experience ) . '</td>';
										echo '</tr>';
									}
									if ( isset( $working_days ) && ! empty( $working_days ) ) {
										echo '<tr>';
											echo '<td>' . esc_html__( 'Working Days', 'zeventra' ) . '</td>';
											echo '<td>' . esc_html( $working_days ) . '</td>';
										echo '</tr>';
									}
								echo '</table>';
							echo '</div>';
							echo '<div class="zozo-bottom-content">';
								echo '<a href="' . esc_url( $website ) . '" class="zozo-organizer-single-website-link">' . esc_html__( 'View Website', 'zeventra' ) . '</a>';
								echo '<div class="zozo-organizer-single-social-links">';
									if ( isset( $facebook ) && ! empty( $facebook ) ) {
										echo '<a href="' . esc_url( $facebook ) . '" class="zozo-organizer-single-social-link"><i class="fa-brands fa-facebook-f"></i></a>';
									}
									if ( isset( $instagram ) && ! empty( $instagram ) ) {
										echo '<a href="' . esc_url( $instagram ) . '" class="zozo-organizer-single-social-link"><i class="fa-brands fa-instagram"></i></a>';
									}
									if ( isset( $linkedin ) && ! empty( $linkedin ) ) {
										echo '<a href="' . esc_url( $linkedin ) . '" class="zozo-organizer-single-social-link"><i class="fa-brands fa-linkedin-in"></i></a>';
									}
									if ( isset( $twitter ) && ! empty( $twitter ) ) {
										echo '<a href="' . esc_url( $twitter ) . '" class="zozo-organizer-single-social-link"><i class="fa-brands fa-twitter"></i></a>';
									}
								echo '</div>';
							echo '</div>';
						echo '</div>';
					echo '</div>';
				echo '</div>';
			}

			echo '</div>';
			echo '</div>';
		}

		public static function get_event_location_details( $post_id ) {
			$locations = get_the_terms( $post_id, 'zozo_location' );

			if ( empty( $locations ) || is_wp_error( $locations ) ) {
				$free_location = function_exists( 'zozo_eb_get_event_location_label' )
					? zozo_eb_get_event_location_label( $post_id )
					: (string) get_post_meta( $post_id, '_zozo_location', true );
				if ( '' === $free_location ) {
					return;
				}
				echo '<div class="zozo-details-card">';
				echo '<div class="zozo-event-single-location-details row">';
				echo '<div class="col-12">';
				echo '<div class="zozo-location-item">';
				echo '<div class="zozo-location-content">';
				echo '<span class="zozo-label">' . esc_html__( 'Location', 'zeventra' ) . '</span>';
				echo '<span class="zozo-value">' . esc_html( $free_location ) . '</span>';
				echo '</div></div></div></div></div>';
				return;
			}

			echo '<div class="zozo-details-card">';
			echo '<div class="zozo-event-single-location-details row">';

			foreach ( $locations as $location ) {
				$link = function_exists( 'zozo_eb_get_safe_term_url' )
					? zozo_eb_get_safe_term_url( $location )
					: '';
				$image_id = function_exists( 'zozo_eb_get_location_thumbnail_id' )
					? zozo_eb_get_location_thumbnail_id( $location->term_id )
					: absint( get_term_meta( $location->term_id, 'location_thumbnail', true ) );
				$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
				$city = get_term_meta( $location->term_id, 'location_city', true );
				$state = get_term_meta( $location->term_id, 'location_state', true );
				$country = get_term_meta( $location->term_id, 'location_country', true );

				if ( $image_url ) {
					echo '<div class="col-12 col-md-6">';
					echo '<div class="zozo-location-details-image">';
					echo '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $location->name ) . '">';
					echo '</div>';
					echo '</div>';
				}

				echo '<div class="col-12 col-md-6">';
				echo '<div class="zozo-location-item">';
				echo '<div class="zozo-location-content">';
				echo '<span class="zozo-label">' . esc_html__( 'Location', 'zeventra' ) . '</span>';
				echo '<span class="zozo-value">';
				if ( '' !== $link ) {
					echo '<a href="' . esc_url( $link ) . '">' . esc_html( $location->name ) . '</a>';
				} else {
					echo esc_html( $location->name );
				}
				echo '</span></div></div>';

				if ( $city ) {
					echo '<div class="zozo-location-item">';
					echo '<div class="zozo-location-content">';
					echo '<span class="zozo-label">' . esc_html__( 'City', 'zeventra' ) . '</span>';
					echo '<span class="zozo-value">' . esc_html( $city ) . '</span>';
					echo '</div></div>';
				}

				if ( $state ) {
					echo '<div class="zozo-location-item">';
					echo '<div class="zozo-location-content">';
					echo '<span class="zozo-label">' . esc_html__( 'State', 'zeventra' ) . '</span>';
					echo '<span class="zozo-value">' . esc_html( $state ) . '</span>';
					echo '</div></div>';
				}

				if ( $country ) {
					echo '<div class="zozo-location-item">';
					echo '<div class="zozo-location-content">';
					echo '<span class="zozo-label">' . esc_html__( 'Country', 'zeventra' ) . '</span>';
					echo '<span class="zozo-value">' . esc_html( $country ) . '</span>';
					echo '</div></div>';
				}

				echo '</div></div></div>';
			}
		}

		/**
		 * Event location detail item (also used by get_event_details()).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_location( $post_id ) {
			$locations = get_the_terms( $post_id, 'zozo_location' );

			if ( empty( $locations ) || is_wp_error( $locations ) ) {
				$free_location = function_exists( 'zozo_eb_get_event_location_label' )
					? zozo_eb_get_event_location_label( $post_id )
					: (string) get_post_meta( $post_id, '_zozo_location', true );
				if ( '' === $free_location ) {
					return;
				}
				echo '<div class="zozo-detail-item">';
				echo '<div class="zozo-detail-content">';
				echo '<span class="zozo-label">' . esc_html__( 'Location', 'zeventra' ) . '</span>';
				echo '<span class="zozo-value">' . esc_html( $free_location ) . '</span>';
				echo '</div></div>';
				return;
			}

			foreach ( $locations as $location ) {
				$link = function_exists( 'zozo_eb_get_safe_term_url' )
					? zozo_eb_get_safe_term_url( $location )
					: '';

				echo '<div class="zozo-detail-item">';
				echo '<div class="zozo-detail-content">';
				echo '<span class="zozo-label">' . esc_html__( 'Location', 'zeventra' ) . '</span>';
				echo '<span class="zozo-value">';

				if ( '' !== $link ) {
					echo '<a href="' . esc_url( $link ) . '">' . esc_html( $location->name ) . '</a>';
				} else {
					echo esc_html( $location->name );
				}

				echo '</span></div></div>';
			}
		}

		/**
		 * Interactive Google Map for the event's location term (if lat/lng are set).
		 *
		 * Uses Google Maps JavaScript API via Zeventra_EB_Single_Map when available.
		 *
		 * @param int    $post_id Event post ID.
		 * @param string $context Optional layout context (e.g. "hero").
		 */
		public static function get_event_map( $post_id, $context = '' ) {
			$locations = get_the_terms( $post_id, 'zozo_location' );

			if ( empty( $locations ) || is_wp_error( $locations ) ) {
				return;
			}

			$location = $locations[0];
			$lat      = get_term_meta( $location->term_id, 'location_latitude', true );
			$lng      = get_term_meta( $location->term_id, 'location_longitude', true );
			$coords   = function_exists( 'zozo_eb_get_valid_map_coordinates' )
				? zozo_eb_get_valid_map_coordinates( $lat, $lng )
				: null;

			if ( ! is_array( $coords ) ) {
				return;
			}

			$height = ( 'hero' === $context ) ? 700 : 550;

			?>
			<div class="zozo-event-map-wrap">
				<div class="zozo-event-map">
					<?php
					// Global class — must use leading \ inside Zeventra\Frontend namespace.
					if ( class_exists( '\Zeventra_EB_Single_Map' ) ) {
						\Zeventra_EB_Single_Map::render_for_event(
							(int) $post_id,
							$coords,
							(string) $location->name,
							$height
						);
					}
					?>
				</div>
			</div>
			<?php
		}

		/**
		 * List zozo_speaker terms linked to the event (if any).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_speakers( $post_id ) {
			$speakers = get_the_terms( $post_id, 'zozo_speaker' );

			if ( empty( $speakers ) || is_wp_error( $speakers ) ) {
				return;
			}

			echo '<div class="zozo-event-single-speakers">';
			echo '<div class="swiper zozo-event-speakers-swiper">';
			echo '<div class="swiper-wrapper">';

			foreach ( $speakers as $speaker ) {
				$image_id    = get_term_meta( $speaker->term_id, 'speaker_thumbnail', true );
				$image_url   = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
				$link        = get_term_link( $speaker );
				$designation = get_term_meta( $speaker->term_id, 'speaker_designation', true );

				echo '<div class="swiper-slide">';
				echo '<div class="zozo-event-single-speaker-item">';

				if ( ! is_wp_error( $link ) ) {
					echo '<a href="' . esc_url( $link ) . '">';
				}

				if ( $image_url ) {
					echo '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $speaker->name ) . '">';
				} else {
					echo '<div class="zozo-speaker-placeholder"><i class="fa-solid fa-microphone-lines"></i></div>';
				}

				if ( ! is_wp_error( $link ) ) {
					echo '</a>';
				}
				echo '<div class="zozo-event-single-speaker-content">';
				if ( $designation ) {
					echo '<span class="zozo-event-single-speaker-designation">' . esc_html( $designation ) . '</span>';
				}

				echo '<h5 class="zozo-event-single-speaker-name">';
				if ( ! is_wp_error( $link ) ) {
					echo '<a href="' . esc_url( $link ) . '">';
				}
				echo esc_html( $speaker->name );
				if ( ! is_wp_error( $link ) ) {
					echo '</a>';
				}
				echo '</h5>';
				echo '</div>';

				echo '</div>';
				echo '</div>';
			}

			echo '</div>'; // .swiper-wrapper
			echo '</div>'; // .swiper
			echo '</div>'; // .zozo-event-single-speakers
		}

		/**
		 * Event content (the_content, filtered) inside a content card.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_description( $post_id ) {
			$context = self::get_context( $post_id );
			$content = function_exists( 'zozo_eb_get_event_content_html' )
				? (string) zozo_eb_get_event_content_html( $post_id )
				: '';

			if ( ! self::section_html_has_content( $content ) && empty( $context['has_files'] ) ) {
				return;
			}
			?>
			<div class="zozo-event-description">
				<div class="entry-content">
					<?php
					// Use plugin allowlist (includes form controls) so shortcodes like RSVP survive.
					echo wp_kses( $content, \Zeventra\Helper::get_allowed_tags() );
					?>
				</div>
			</div>
			<?php 
				if ( $context['has_files'] ) :
					foreach ( $context['files'] as $file_item ) :
						$file_url = '';
						if ( is_numeric( $file_item ) ) {
							$file_url = (string) wp_get_attachment_url( absint( $file_item ) );
						} else {
							$file_url = esc_url( (string) $file_item );
						}
						if ( '' === $file_url ) {
							continue;
						}
						$filename = basename( (string) wp_parse_url( $file_url, PHP_URL_PATH ) );
						if ( '' === $filename ) {
							$filename = basename( $file_url );
						}
						?>
						<a class="zozo-file-download" href="<?php echo esc_url( $file_url ); ?>" download>
							<i class="fa-solid fa-download me-1"></i>
							<?php echo esc_html( $filename ); ?>
						</a>
						<?php
					endforeach;
				endif;
		}

		public static function get_full_calendar_button( $post_id ) {
			$calendar_url        = function_exists( 'zozo_eb_get_full_calendar_page_url' ) ? zozo_eb_get_full_calendar_page_url() : '';
			$calendar_configured = ! empty( $calendar_url );
			if ( $calendar_configured ) : ?>
				<a href="<?php echo esc_url( $calendar_url ); ?>" class="button view-calendar-btn">
					<i class="fa-solid fa-calendar-days"></i>
					<?php esc_html_e( 'View in Full Calendar', 'zeventra' ); ?>
				</a>
			<?php endif;
		}

		/**
		 * Calendar action buttons (view/add to calendar) and the Book Now button.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_booking( $post_id ) {
			$context = self::get_context( $post_id );

			$event_title = zozo_eb_get_plain_post_title( $post_id );
			$start_date  = get_post_meta( $post_id, '_zozo_start_date', true );
			$end_date    = get_post_meta( $post_id, '_zozo_end_date', true );
			$start_time  = get_post_meta( $post_id, '_zozo_start_time', true );
			$end_time    = get_post_meta( $post_id, '_zozo_end_time', true );

			$location_name = '';
			$locations     = get_the_terms( $post_id, 'zozo_location' );
			if ( ! empty( $locations ) && ! is_wp_error( $locations ) ) {
				$location_name = $locations[0]->name;
			}

			$description = function_exists( 'zozo_eb_get_event_content_text' ) ? zozo_eb_get_event_content_text( $post_id ) : '';
			$wp_timezone = wp_timezone();

			if ( function_exists( 'zozo_eb_get_occurrence_data' ) ) {
				$data       = zozo_eb_get_occurrence_data( $post_id );
				$occurrence = ! empty( $data['current'] ) ? $data['current'] : $data['next'];

				if ( $occurrence ) {
					$event_start = new \DateTime( '@' . $occurrence['start'] );
					$event_start->setTimezone( $wp_timezone );
					$event_end = new \DateTime( '@' . $occurrence['end'] );
					$event_end->setTimezone( $wp_timezone );
				} else {
					$event_start = new \DateTime( trim( $start_date . ' ' . $start_time ), $wp_timezone );
					$event_end   = new \DateTime( trim( $end_date . ' ' . $end_time ), $wp_timezone );
				}
			} else {
				$event_start = new \DateTime( trim( $start_date . ' ' . $start_time ), $wp_timezone );
				$event_end   = new \DateTime( trim( $end_date . ' ' . $end_time ), $wp_timezone );
			}

			if ( empty( $end_date ) || empty( $end_time ) ) {
				$event_end = clone $event_start;
			}

			$google_start = clone $event_start;
			$google_end   = clone $event_end;
			$google_start->setTimezone( new \DateTimeZone( 'UTC' ) );
			$google_end->setTimezone( new \DateTimeZone( 'UTC' ) );

			$g_start = $google_start->format( 'Ymd\THis\Z' );
			$g_end   = $google_end->format( 'Ymd\THis\Z' );

			$google_url = 'https://calendar.google.com/calendar/render?action=TEMPLATE'
				. '&text=' . rawurlencode( $event_title )
				. '&dates=' . rawurlencode( $g_start . '/' . $g_end )
				. '&details=' . rawurlencode( $description )
				. '&location=' . rawurlencode( $location_name );

			$outlook_url = 'https://outlook.live.com/calendar/0/deeplink/compose?path=/calendar/action/compose'
				. '&subject=' . rawurlencode( $event_title )
				. '&startdt=' . rawurlencode( $google_start->format( 'Y-m-d\TH:i:s\Z' ) )
				. '&enddt=' . rawurlencode( $google_end->format( 'Y-m-d\TH:i:s\Z' ) )
				. '&body=' . rawurlencode( $description )
				. '&location=' . rawurlencode( $location_name );

			$office_url = 'https://outlook.office.com/calendar/0/deeplink/compose?path=/calendar/action/compose'
				. '&subject=' . rawurlencode( $event_title )
				. '&startdt=' . rawurlencode( $google_start->format( 'Y-m-d\TH:i:s\Z' ) )
				. '&enddt=' . rawurlencode( $google_end->format( 'Y-m-d\TH:i:s\Z' ) )
				. '&body=' . rawurlencode( $description )
				. '&location=' . rawurlencode( $location_name );

			$ics_content = "BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Zeventra//EN\nBEGIN:VEVENT\nUID:" . uniqid() . "\nDTSTAMP:" . gmdate( 'Ymd\THis\Z' ) . "\nDTSTART:" . $g_start . "\nDTEND:" . $g_end . "\nSUMMARY:" . $event_title . "\nDESCRIPTION:" . $description . "\nLOCATION:" . $location_name . "\nEND:VEVENT\nEND:VCALENDAR";

			$ics_file = 'data:text/calendar;charset=utf8,' . rawurlencode( $ics_content );
			?>
			<div class="zozo-event-btn-wrap">
				<?php self::get_full_calendar_button( $post_id ); ?>
				<div class="zozo-calendar-dropdown">
					<a class="button zozo-calendar-toggle">
						<i class="fa-solid fa-calendar-plus"></i>
						<?php esc_html_e( 'Add To Calendar', 'zeventra' ); ?>
						<i class="fa-solid fa-chevron-down" style="font-size: 16px;"></i>
					</a>
					<div class="zozo-calendar-menu">
						<a href="<?php echo esc_url( $google_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Google Calendar', 'zeventra' ); ?>
						</a>
						<a href="<?php echo esc_url( $outlook_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Outlook Live', 'zeventra' ); ?>
						</a>
						<a href="<?php echo esc_url( $office_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Office 365', 'zeventra' ); ?>
						</a>
						<a href="<?php echo esc_url( $ics_file ); ?>" download="<?php echo esc_attr( sanitize_title( $event_title ) ); ?>.ics">
							<?php esc_html_e( 'iCalendar (.ics)', 'zeventra' ); ?>
						</a>
					</div>
				</div>
				<?php
				if ( class_exists( 'Zeventra_EB_Booking_Functions' ) && \Zeventra_EB_Booking_Functions::is_booking_enabled( $post_id ) ) :
					$book_now = \Zeventra_EB_Booking_Functions::get_book_now_element(
						$post_id,
						array(
							'class' => 'zozo-book-now-btn',
							'id'    => 'zozo-event-book',
						)
					);

					if ( ! empty( $book_now['should_render'] ) ) :
						?>
					<div class="<?php echo esc_attr( $context['book_now_align'] ); ?>">
						<?php
						echo wp_kses( $book_now['open'], \Zeventra\Helper::get_allowed_tags() );
						esc_html_e( 'Book Now', 'zeventra' );
						echo wp_kses( $book_now['close'], \Zeventra\Helper::get_allowed_tags() );
						?>
					</div>
						<?php
					endif;
				endif;
				?>
			</div>
			<?php
		}

		/**
		 * RSVP form section for the single-event layout builder.
		 *
		 * Renders only when RSVP is enabled for the event and the layout
		 * includes this section. Does not auto-inject elsewhere.
		 *
		 * @param int $post_id Event post ID.
		 * @return void
		 */
		public static function get_event_rsvp( $post_id ) {
			$post_id = absint( $post_id );
			// Global RSVP class (not under Zeventra\Frontend) — match booking's \Zeventra_EB_* calls.
			if ( ! $post_id || ! class_exists( '\Zeventra_EB_RSVP_Form' ) ) {
				return;
			}

			$html = \Zeventra_EB_RSVP_Form::get_form_html( $post_id, true );
			if ( '' === $html ) {
				return;
			}

			echo '<div class="zozo-event-rsvp-section">';
			echo wp_kses( $html, \Zeventra\Helper::get_allowed_tags() );
			echo '</div>';
		}

		/**
		 * Additional event details custom fields (event_custom_fields_repeater).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_custom_fields( $post_id ) {
			$settings = get_option( 'zozo_eventcalendar', array() );

			if ( empty( $settings['enable_custom_fields'] ) ) {
				return;
			}

			$fields = $settings['event_custom_fields_repeater'] ?? array();

			if ( empty( $fields ) ) {
				return;
			}

			ob_start();

			foreach ( $fields as $field ) {

				if ( isset( $field['enabled'] ) && empty( $field['enabled'] ) ) {
					continue;
				}

				$slug = $field['id'] ?? '';

				if ( empty( $slug ) ) {
					continue;
				}

				$value = get_post_meta( $post_id, '_zozo_cf_' . $slug, true );

				if ( empty( $value ) ) {
					continue;
				}

				echo '<p><strong>' . esc_html( $field['label'] ) . ':</strong> ';

				switch ( $field['type'] ) {

					case 'text':
						echo esc_html( $value );
						break;

					case 'url':
						echo '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener">' . esc_html( $value ) . '</a>';
						break;

					case 'date':
						echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $value ) ) );
						break;

					case 'textarea':
						echo nl2br( esc_html( $value ) );
						break;

					case 'checkbox':
						if ( is_array( $value ) ) {
							echo '<ul class="zozo-checkbox-list">';
							foreach ( $value as $item ) {
								if ( ! empty( $item['checked'] ) && ! empty( $item['label'] ) ) {
									echo '<li><i class="fa-solid fa-check"></i> ' . esc_html( $item['label'] ) . '</li>';
								}
							}
							echo '</ul>';
						}
						break;
				}

				echo '</p>';
			}

			$inner = ob_get_clean();

			if ( ! self::section_html_has_content( $inner ) ) {
				return;
			}

			echo '<div class="zozo-custom-fields">';
			echo wp_kses( $inner, \Zeventra\Helper::get_allowed_tags() );
			echo '</div>';
		}

		/**
		 * Simple social share links (Facebook/Twitter/LinkedIn/WhatsApp).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_social_share( $post_id ) {
			$url = get_permalink( $post_id );

			if ( ! $url ) {
				return;
			}

			$title         = zozo_eb_get_plain_post_title( $post_id );
			$encoded_url   = rawurlencode( $url );
			$encoded_title = rawurlencode( $title );

			$links = array(
				'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $encoded_url,
				'twitter'  => 'https://twitter.com/intent/tweet?url=' . $encoded_url . '&text=' . $encoded_title,
				'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $encoded_url,
				'whatsapp' => 'https://api.whatsapp.com/send?text=' . $encoded_title . '%20' . $encoded_url,
			);

			echo '<div class="zozo-event-social-share">';
			echo '<a href="' . esc_url( $links['facebook'] ) . '" target="_blank" rel="noopener noreferrer" class="zozo-share-facebook" aria-label="' . esc_attr__( 'Share on Facebook', 'zeventra' ) . '"><i class="fa-brands fa-facebook-f"></i></a>';
			echo '<a href="' . esc_url( $links['twitter'] ) . '" target="_blank" rel="noopener noreferrer" class="zozo-share-twitter" aria-label="' . esc_attr__( 'Share on Twitter', 'zeventra' ) . '"><i class="fa-brands fa-x-twitter"></i></a>';
			echo '<a href="' . esc_url( $links['linkedin'] ) . '" target="_blank" rel="noopener noreferrer" class="zozo-share-linkedin" aria-label="' . esc_attr__( 'Share on LinkedIn', 'zeventra' ) . '"><i class="fa-brands fa-linkedin-in"></i></a>';
			echo '<a href="' . esc_url( $links['whatsapp'] ) . '" target="_blank" rel="noopener noreferrer" class="zozo-share-whatsapp" aria-label="' . esc_attr__( 'Share on WhatsApp', 'zeventra' ) . '"><i class="fa-brands fa-whatsapp"></i></a>';
			echo '</div>';
		}

		/**
		 * Adjacent-event post navigation. Temporarily sets up post data so
		 * get_next_post()/get_previous_post() resolve against $post_id.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_navigation( $post_id ) {

			$post_id = absint( $post_id );

			if ( ! $post_id || 'zozo_event' !== get_post_type( $post_id ) ) {
				return;
			}

			/*
			* Get all published events ordered by date.
			*
			* This guarantees that previous/next navigation
			* works consistently for every event.
			*/
			$events = get_posts(
				array(
					'post_type'              => 'zozo_event',
					'post_status'            => 'publish',
					'posts_per_page'         => -1,
					'orderby'                => 'date',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'suppress_filters'       => false,
				)
			);

			if ( empty( $events ) ) {
				return;
			}

			/*
			* Find the current event position.
			*/
			$current_position = array_search(
				$post_id,
				$events,
				true
			);

			if ( false === $current_position ) {
				return;
			}

			/*
			* Previous event.
			*/
			$prev_id = false;

			if ( $current_position > 0 ) {
				$prev_id = $events[ $current_position - 1 ];
			}

			/*
			* Next event.
			*/
			$next_id = false;

			if ( $current_position < ( count( $events ) - 1 ) ) {
				$next_id = $events[ $current_position + 1 ];
			}

			/*
			* Nothing to display.
			*/
			if ( ! $prev_id && ! $next_id ) {
				return;
			}

			?>

			<div class="event-post-navigation" aria-label="<?php esc_attr_e( 'Event navigation', 'zeventra' ); ?>">

				<div class="event-post-previous">

					<?php if ( $prev_id ) : ?>

						<a
							href="<?php echo esc_url( get_permalink( $prev_id ) ); ?>"
							class="event-post-previous-link"
						>

							<i class="fa-solid fa-chevron-left" aria-hidden="true"></i>

							<span>
								<?php
								echo esc_html( zozo_eb_get_plain_post_title( $prev_id ) );
								?>
							</span>

						</a>

					<?php endif; ?>

				</div>


				<div class="event-post-next">

					<?php if ( $next_id ) : ?>

						<a
							href="<?php echo esc_url( get_permalink( $next_id ) ); ?>"
							class="event-post-next-link"
						>

							<span>
								<?php
								echo esc_html( zozo_eb_get_plain_post_title( $next_id ) );
								?>
							</span>

							<i class="fa-solid fa-chevron-right" aria-hidden="true"></i>

						</a>

					<?php endif; ?>

				</div>

			</div>

			<?php
		}

		/**
		 * Render one related-event card. Shared by the grid and slider layouts.
		 *
		 * @param \WP_Post $event         Related event post.
		 * @param bool     $show_readmore Whether to print the "View Details" link.
		 */
		private static function render_related_event_card( $event, $show_readmore = false ) {
			$listing_dates = function_exists( 'zozo_eb_get_listing_event_dates' )
				? zozo_eb_get_listing_event_dates( $event->ID )
				: array( 'start' => get_post_meta( $event->ID, '_zozo_start_date', true ) );
			$raw_start  = isset( $listing_dates['start'] ) ? $listing_dates['start'] : '';
			$start_date = function_exists( 'zozo_eb_format_occurrence_date' )
				? zozo_eb_format_occurrence_date( $raw_start )
				: date_i18n( get_option( 'date_format' ), strtotime( $raw_start ) );
			$start_time = get_post_meta( $event->ID, '_zozo_start_time', true );
			$end_time = get_post_meta( $event->ID, '_zozo_end_time', true );
			$time_display = function_exists( 'zozo_eb_format_event_time_range' )
				? zozo_eb_format_event_time_range( $start_time, $end_time )
				: trim( $start_time . ( $end_time ? ' - ' . $end_time : '' ) );
			?>
			<div class="event-card">
				<?php if ( has_post_thumbnail( $event->ID ) ) : ?>
					<div class="loc-event-thumb">
						<a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>">
							<?php echo get_the_post_thumbnail( $event->ID, 'medium_large' ); ?>
						</a>
					</div>
				<?php endif; ?>
				<div class="event-details">
					<h3>
						<a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>">
							<?php echo esc_html( zozo_eb_get_plain_post_title( $event->ID ) ); ?>
						</a>
					</h3>
					<div class="event-details-header">
						<div class="event-details-header-item">
							<?php echo esc_html( $start_date ); ?>
						</div>
						<?php if ( $time_display ) : ?>
						<div class="event-details-header-item">
							@
							<?php echo esc_html( $time_display ); ?>
						</div>
						<?php endif; ?>
					</div>
					<p>
						<?php echo esc_html( zozo_eb_get_event_content_text( $event->ID, 15 ) ); ?>
					</p>
					<?php if ( $show_readmore ) : ?>
						<a href="<?php echo esc_url( get_permalink( $event->ID ) ); ?>" class="zozo-readmore-btn">
							<?php esc_html_e( 'View Details', 'zeventra' ); ?>
							<i class="fa-solid fa-arrow-right"></i>
						</a>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}

		/**
		 * Related events (grid or slider layout, per options).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_related_events( $post_id ) {
			$context     = self::get_context( $post_id );
			$global_opts = $context['global_opts'];
			$meta_opts   = $context['meta_opts'];

			/*
			 * Plugin-level master switch (zozo_eventcalendar[zozo_single_related_events]).
			 * When disabled, Related Events never render regardless of event settings.
			 */
			$plugin_enabled = isset( $global_opts['zozo_single_related_events'] )
				? $global_opts['zozo_single_related_events']
				: true;
			if ( empty( $plugin_enabled ) || '0' === (string) $plugin_enabled ) {
				return;
			}

			/*
			 * Settings source (zozo_related_event_settings_option in _zozo_event_options):
			 * - missing / 'default' → Plugin Defaults (event toggle N/A).
			 * - 'custom' → require explicit per-event enable (_zozo_enable_related_events = 1).
			 *   Missing/empty/0 toggle does not silently enable display.
			 */
			$settings_source = isset( $meta_opts['zozo_related_event_settings_option'] )
				? (string) $meta_opts['zozo_related_event_settings_option']
				: 'default';

			if ( 'custom' === $settings_source ) {
				$event_enabled = get_post_meta( $post_id, '_zozo_enable_related_events', true );
				if ( '1' !== (string) $event_enabled ) {
					return;
				}
			}

			$count  = absint( zozo_get_option( 'zozo_single_related_events_count', $global_opts, $meta_opts ) ?: 3 );
			$events = zozo_eb_get_related_events( $post_id, $count );

			if ( empty( $events ) ) {
				return;
			}

			$layout     = zozo_get_option( 'zozo_related_events_layout', $global_opts, $meta_opts ) ?: 'grid';
			$columns    = absint( zozo_get_option( 'zozo_related_events_columns', $global_opts, $meta_opts ) ?: 3 );
			$autoplay   = (bool) zozo_get_option( 'zozo_related_slider_autoplay', $global_opts, $meta_opts );
			$delay      = absint( zozo_get_option( 'zozo_related_slider_delay', $global_opts, $meta_opts ) ?: 4000 );
			$navigation = (bool) zozo_get_option( 'zozo_related_slider_navigation', $global_opts, $meta_opts );
			$pagination = (bool) zozo_get_option( 'zozo_related_slider_pagination', $global_opts, $meta_opts );
			$effect     = zozo_get_option( 'zozo_related_slider_effect', $global_opts, $meta_opts ) ?: 'slide';
			?>
			<div class="zozo-event-related-events">
				<div class="container">
					<div class="zozo-related-events-section">
						<?php if ( 'slider' === $layout ) : ?>
							<div
								class="swiper zozo-related-events-swiper"
								data-autoplay="<?php echo esc_attr( $autoplay ? 'true' : 'false' ); ?>"
								data-delay="<?php echo esc_attr( $delay ); ?>"
								data-navigation="<?php echo esc_attr( $navigation ? 'true' : 'false' ); ?>"
								data-pagination="<?php echo esc_attr( $pagination ? 'true' : 'false' ); ?>"
								data-desktop="2"
								data-loop="true"
								data-effect="<?php echo esc_attr( $effect ); ?>"
							>
								<div class="swiper-wrapper">
									<?php foreach ( $events as $event ) : ?>
										<?php setup_postdata( $event ); ?>
										<div class="swiper-slide">
											<?php self::render_related_event_card( $event ); ?>
										</div>
									<?php endforeach; ?>
								</div>

								<?php if ( $pagination ) : ?>
									<div class="swiper-pagination"></div>
								<?php endif; ?>

								<?php if ( $navigation ) : ?>
									<div class="swiper-button-prev"></div>
									<div class="swiper-button-next"></div>
								<?php endif; ?>
							</div>

						<?php else :

							switch ( $columns ) {
								case 4:
									$col_class = 'col-xl-3 col-lg-3 col-md-6';
									break;
								case 2:
									$col_class = 'col-xl-6 col-lg-6 col-md-6';
									break;
								default:
									$col_class = 'col-xl-4 col-lg-4 col-md-6';
									break;
							}
							?>
								<div class="row">
									<?php foreach ( $events as $event ) : ?>
										<?php setup_postdata( $event ); ?>
										<div class="related-grid-gap <?php echo esc_attr( $col_class ); ?>">
											<?php self::render_related_event_card( $event, false ); ?>
										</div>
									<?php endforeach; ?>
								</div>

						<?php endif; ?>
						<?php wp_reset_postdata(); ?>

					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Event label terms (zozo_event_label).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_labels( $post_id ) {
			$labels = get_the_terms( $post_id, 'zozo_event_label' );

			if ( empty( $labels ) || is_wp_error( $labels ) ) {
				return;
			}

			echo '<div class="zozo-event-label-wrapper"><div class="zozo-event-label-list">';

			foreach ( $labels as $term ) {
				$color = get_term_meta( $term->term_id, 'term_color', true ) ?: '#6d28d9';

				echo '<div class="zozo-label-item" style="--label-color:' . esc_attr( $color ) . ';">';
				echo '<span class="zozo-label-name"><a href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a></span>';
				echo '</div>';
			}

			echo '</div></div>';
		}

		/**
		 * Event category terms (zozo_event_category).
		 *
		 * @param int $post_id Event post ID.
		 * @return void
		 */
		public static function get_event_categories( $post_id ) {
			$categories = get_the_terms( $post_id, 'zozo_event_category' );
			if ( empty( $categories ) || is_wp_error( $categories ) ) {
				return;
			}
			echo '<div class="zozo-event-category-wrapper"><div class="zozo-event-category-list"><i class="fa-solid fa-folder-open me-1"></i>';
			foreach ( $categories as $category ) {
				echo '<span class="zozo-category-item"><a href="' . esc_url( get_term_link( $category ) ) . '">' . esc_html( $category->name ) . '</a></span>';
			}
			echo '</div></div>';
		}

		/**
		 * Event tag terms (zozo_event_tag).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_tags( $post_id ) {
			$tags = get_the_terms( $post_id, 'zozo_event_tag' );
			if ( empty( $tags ) || is_wp_error( $tags ) ) {
				return;
			}
			echo '<div class="zozo-event-tag-wrapper"><div class="zozo-event-tag-list">';
			foreach ( $tags as $tag ) {
				echo '<span class="zozo-tag-item"><a href="' . esc_url( get_term_link( $tag ) ) . '">' . esc_html( $tag->name ) . '</a></span>';
			}
			echo '</div></div>';
			}

		/**
		 * Event countdown card.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_countdown( $post_id ) {
			$display = function_exists( 'zozo_eb_get_countdown_display' )
				? zozo_eb_get_countdown_display( $post_id )
				: array(
					'state'         => 'ended',
					'start_iso'     => '',
					'end_iso'       => '',
					'ongoing_label' => __( 'Event Ongoing', 'zeventra' ),
					'ended_label'   => __( 'Event Ended', 'zeventra' ),
				);

			$state = isset( $display['state'] ) ? (string) $display['state'] : 'ended';
			if ( ! in_array( $state, array( 'upcoming', 'ongoing', 'ended' ), true ) ) {
				$state = 'ended';
			}

			// Nothing to show when there is no upcoming target and not ended/ongoing.
			if ( 'upcoming' === $state && empty( $display['start_iso'] ) ) {
				return;
			}

			$is_ended   = ( 'ended' === $state );
			$is_ongoing = ( 'ongoing' === $state );
			$card_class = 'zozo-event-countdown-card';
			if ( $is_ended || $is_ongoing ) {
				$card_class .= ' zozo-countdown-ended';
			}
			?>
			<div class="<?php echo esc_attr( $card_class ); ?>">
				<div class="zozo-event-countdown-large zozo-countdown"
					data-date="<?php echo esc_attr( isset( $display['start_iso'] ) ? $display['start_iso'] : '' ); ?>"
					data-end-at="<?php echo esc_attr( isset( $display['end_iso'] ) ? $display['end_iso'] : '' ); ?>"
					data-next-date="<?php echo esc_attr( isset( $display['next_start_iso'] ) ? $display['next_start_iso'] : '' ); ?>"
					data-next-end-at="<?php echo esc_attr( isset( $display['next_end_iso'] ) ? $display['next_end_iso'] : '' ); ?>"
					data-state="<?php echo esc_attr( $state ); ?>"
					data-ended="<?php echo esc_attr( $is_ended ? '1' : '0' ); ?>"
					data-ongoing="<?php echo esc_attr( isset( $display['ongoing_label'] ) ? $display['ongoing_label'] : __( 'Event Ongoing', 'zeventra' ) ); ?>"
					data-end="<?php echo esc_attr( isset( $display['ended_label'] ) ? $display['ended_label'] : __( 'Event Ended', 'zeventra' ) ); ?>">

					<?php if ( $is_ongoing || $is_ended ) : ?>
						<div class="zozo-eb-event-ended-notice" role="status">
							<span class="zozo-eb-event-ended-icon" aria-hidden="true">
								<i class="fa-solid fa-triangle-exclamation"></i>
							</span>
							<span class="zozo-eb-event-ended-text">
								<?php
								echo esc_html(
									$is_ongoing
										? ( isset( $display['ongoing_label'] ) ? $display['ongoing_label'] : __( 'Event Ongoing', 'zeventra' ) )
										: ( isset( $display['ended_label'] ) ? $display['ended_label'] : __( 'Event Ended', 'zeventra' ) )
								);
								?>
							</span>
						</div>
					<?php else : ?>
						<div class="count-item">
							<span class="count-number days d">00</span>
							<span class="count-text"><?php esc_html_e( 'Days', 'zeventra' ); ?></span>
						</div>

						<div class="count-item">
							<span class="count-number hours h">00</span>
							<span class="count-text"><?php esc_html_e( 'Hours', 'zeventra' ); ?></span>
						</div>

						<div class="count-item">
							<span class="count-number minutes m">00</span>
							<span class="count-text"><?php esc_html_e( 'Minutes', 'zeventra' ); ?></span>
						</div>

						<div class="count-item">
							<span class="count-number seconds s">00</span>
							<span class="count-text"><?php esc_html_e( 'Seconds', 'zeventra' ); ?></span>
						</div>
					<?php endif; ?>

				</div>

			</div>
			<?php
		}

		/**
		 * Date detail item within get_event_details() (event_date key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_date( $post_id ) {
			$value = '';
			$start = '';
			$end   = '';

			if ( function_exists( 'zozo_eb_is_event_ended' ) && zozo_eb_is_event_ended( $post_id ) ) {

				if ( function_exists( 'zozo_eb_get_last_occurrence' ) ) {
					$last = zozo_eb_get_last_occurrence( $post_id );
					if ( ! empty( $last['start'] ) && function_exists( 'zozo_eb_format_event_date_range' ) ) {
						$value = zozo_eb_format_event_date_range(
							$last['start'],
							isset( $last['end'] ) ? $last['end'] : null
						);
					}
				}

				if ( empty( $value ) ) {
					$start = get_post_meta( $post_id, '_zozo_start_date', true );
					$end   = get_post_meta( $post_id, '_zozo_end_date', true );
					$value = function_exists( 'zozo_eb_format_event_date_range' )
						? zozo_eb_format_event_date_range( $start, $end )
						: trim( $start . ( $end ? ' - ' . $end : '' ) );
				}
			} else {

				$data    = function_exists( 'zozo_eb_get_occurrence_data' ) ? zozo_eb_get_occurrence_data( $post_id ) : array();
				$current = ! empty( $data['current'] ) ? $data['current'] : null;
				$next    = ! empty( $data['next'] ) ? $data['next'] : null;
				$display = $current ? $current : $next;

				if ( ! empty( $display['start'] ) && function_exists( 'zozo_eb_format_event_date_range' ) ) {
					$value = zozo_eb_format_event_date_range(
						$display['start'],
						isset( $display['end'] ) ? $display['end'] : null
					);
				} else {
					$start = get_post_meta( $post_id, '_zozo_start_date', true );
					$end   = get_post_meta( $post_id, '_zozo_end_date', true );
					$value = function_exists( 'zozo_eb_format_event_date_range' )
						? zozo_eb_format_event_date_range( $start, $end )
						: trim( $start . ( $end ? ' - ' . $end : '' ) );
				}
			}

			if ( empty( $value ) ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Date', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . wp_kses_post( $value ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Time detail item within get_event_details() (event_time key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_time( $post_id ) {
			$start   = get_post_meta( $post_id, '_zozo_start_time', true );
			$end     = get_post_meta( $post_id, '_zozo_end_time', true );
			$display = function_exists( 'zozo_eb_format_event_time_range' )
				? zozo_eb_format_event_time_range( $start, $end )
				: ( $start . ( $end ? ' - ' . $end : '' ) );

			if ( ! $display ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Timing', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . wp_kses_post( $display ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Cost detail item within get_event_details() (event_cost key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_cost( $post_id ) {
			$display = '';

			if (
				class_exists( 'Zeventra_EB_Booking_Functions' ) &&
				\Zeventra_EB_Booking_Functions::is_booking_enabled( $post_id )
			) {
				$price = \Zeventra_EB_Booking_Functions::get_event_ticket_price( $post_id );

				if ( $price <= 0 ) {
					$display = __( 'Free', 'zeventra' );
				} elseif ( function_exists( 'zozo_eb_format_event_price' ) ) {
					$display = zozo_eb_format_event_price( $price, $post_id );
				} else {
					$display = (string) $price;
				}
			}

			if ( ! $display ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Price', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . esc_html( $display ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Status detail item within get_event_details() (event_status key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_status( $post_id ) {
			$status = get_post_meta( $post_id, '_zozo_event_status', true );

			if ( '' === $status ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Status', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . esc_html( $status ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Categories detail item within get_event_details() (event_categories key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_categories( $post_id ) {
			$categories = get_the_terms( $post_id, 'zozo_event_category' );

			if ( empty( $categories ) || is_wp_error( $categories ) ) {
				return;
			}

			$category_links = array();

			foreach ( $categories as $category ) {
				$term_link = get_term_link( $category );

				if ( ! is_wp_error( $term_link ) ) {
					$category_links[] = sprintf(
						'<a href="%1$s">%2$s</a>',
						esc_url( $term_link ),
						esc_html( $category->name )
					);
				}
			}

			if ( empty( $category_links ) ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Categories', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . wp_kses_post( implode( ', ', $category_links ) ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Tags detail item within get_event_details() (event_tags key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_tags( $post_id ) {
			$tags = get_the_terms( $post_id, 'zozo_event_tag' );

			if ( empty( $tags ) || is_wp_error( $tags ) ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Tags', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . esc_html( implode( ', ', wp_list_pluck( $tags, 'name' ) ) ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Labels detail item within get_event_details() (event_labels key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_labels( $post_id ) {
			$labels = get_the_terms( $post_id, 'zozo_event_label' );

			if ( empty( $labels ) || is_wp_error( $labels ) ) {
				return;
			}

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Labels', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . esc_html( implode( ', ', wp_list_pluck( $labels, 'name' ) ) ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Capacity detail item within get_event_details() (event_capacity key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_capacity( $post_id ) {
			$capacity = get_post_meta( $post_id, '_zozo_event_capacity', true );

			if ( '' === $capacity ) {
				return;
			}

			$capacity = $capacity > 0 ? $capacity : __( 'Unlimited', 'zeventra' );

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Capacity', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . esc_html( $capacity ) . '</span>';
			echo '</div></div>';
		}

		/**
		 * Repeating + next occurrence detail items within get_event_details()
		 * (event_repeating key).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_detail_event_repeating( $post_id ) {
			$repeat = get_post_meta( $post_id, '_zozo_event_repeating', true );

			if ( '' === $repeat ) {
				return;
			}

			$next_date = apply_filters( 'zozo_event_next_date', '', $post_id );

			echo '<div class="zozo-detail-item">';
			echo '<div class="zozo-detail-content">';
			echo '<span class="zozo-label">' . esc_html__( 'Repeating', 'zeventra' ) . '</span>';
			echo '<span class="zozo-value">' . esc_html( ucfirst( $repeat ) ) . '</span>';
			echo '</div></div>';

			if ( $next_date ) {
				echo '<div class="zozo-detail-item">';
				echo '<div class="zozo-detail-content">';
				echo '<span class="zozo-label">' . esc_html__( 'Next Occurrence', 'zeventra' ) . '</span>';
				echo '<span class="zozo-value">' . esc_html( $next_date ) . '</span>';
				echo '</div></div>';
			}
		}

		/**
		 * Details card (zozo_event_details_items dragdrop enabled keys).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_details( $post_id ) {
			$context = self::get_context( $post_id );
			$items   = $context['details_items'];

			if ( empty( $items ) ) {
				return;
			}

			ob_start();
			foreach ( $items as $key => $label ) {

				switch ( $key ) {

					case 'event_date':
						self::render_detail_event_date( $post_id );
						break;

					case 'event_time':
						self::render_detail_event_time( $post_id );
						break;

					case 'event_location':
						self::get_event_location( $post_id );
						break;

					case 'event_organizer':
						self::get_event_organizer( $post_id );
						break;

					case 'event_cost':
						self::render_detail_event_cost( $post_id );
						break;

					case 'event_status':
						self::render_detail_event_status( $post_id );
						break;

					case 'event_repeating':
						self::render_detail_event_repeating( $post_id );
						break;

					case 'event_capacity':
						self::render_detail_event_capacity( $post_id );
						break;

					case 'event_categories':
						self::render_detail_event_categories( $post_id );
						break;

					case 'event_tags':
						self::render_detail_event_tags( $post_id );
						break;

					case 'event_labels':
						self::render_detail_event_labels( $post_id );
						break;

				}
			}
			$inner = ob_get_clean();

			if ( ! self::section_html_has_content( $inner ) ) {
				return;
			}
			?>
			<div class="zozo-details-card">
				<div class="zozo-event-single-meta">
					<?php
					echo wp_kses( $inner, \Zeventra\Helper::get_allowed_tags() );
					?>
				</div>

			</div>
			<?php
		}

		/**
		 * Occurrence-aware event date badge (current/next/ended/fallback).
		 * Shared by the header, render_page_sections() and the top/bottom meta rows.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_date( $post_id ) {
			$label = '';

			$data    = function_exists( 'zozo_eb_get_occurrence_data' ) ? zozo_eb_get_occurrence_data( $post_id ) : array();
			$current = ! empty( $data['current'] ) ? $data['current'] : null;
			$next    = ! empty( $data['next'] ) ? $data['next'] : null;
			$display = $current ? $current : $next;

			if ( $display && function_exists( 'zozo_eb_format_event_date_range' ) ) {
				$label = zozo_eb_format_event_date_range(
					$display['start'],
					isset( $display['end'] ) ? $display['end'] : null
				);
			}

			// Ended events (no current/next): show the saved Event Details date range.
			if ( '' === $label ) {
				$start = get_post_meta( $post_id, '_zozo_start_date', true );
				$end   = get_post_meta( $post_id, '_zozo_end_date', true );

				if ( ! $start && ! $end ) {
					return;
				}

				$label = function_exists( 'zozo_eb_format_event_date_range' )
					? zozo_eb_format_event_date_range( $start, $end )
					: trim( (string) $start . ( $end ? ' - ' . $end : '' ) );
			}

			if ( '' === $label ) {
				return;
			}

			echo '<div class="zozo-hero-date">';
			echo '<i class="fa-solid fa-calendar-days"></i>';
			echo '<span>' . esc_html( $label ) . '</span>';
			echo '</div>';
		}

		/**
		 * Event time detail item.
		 *
		 * @param int $post_id Event post ID.
		 * @return void
		 */
		public static function get_event_time( $post_id ) {
			$context = self::get_context( $post_id );
			$time = get_post_meta( $post_id, '_zozo_start_time', true );
			$end_time = get_post_meta( $post_id, '_zozo_end_time', true );
			$display = function_exists( 'zozo_eb_format_event_time_range' )
				? zozo_eb_format_event_time_range( $time, $end_time )
				: trim( (string) $time . ( $end_time ? ' - ' . $end_time : '' ) );

			if ( ! $display ) {
				return;
			}

			echo '<div class="zozo-hero-time">';
			echo '<i class="fa-solid fa-clock"></i>';
			echo '<span>' . esc_html( $display ) . '</span>';
			echo '</div>';
		}

		/**
		 * "Event has ended" notice bar (page-level, shown above the sidebar).
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_ended_notice( $post_id ) {
			if ( ! function_exists( 'zozo_eb_is_event_ended' ) || ! zozo_eb_is_event_ended( $post_id ) ) {
				return;
			}

			echo '<div class="col-12">';
			echo '<div class="zozo-event-ended-notice-bar">';
				zozo_eb_the_event_ended_notice( $post_id, 'single' );
			echo '</div>';
			echo '</div>';
		}

		/**
		 * Schedule button/list/tabs/slider button for a linked zozo_schedule post.
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_schedule_button( $post_id ) {
			$schedule = self::get_schedule_posts( $post_id );

			if ( empty( $schedule ) ) {
				return;
			}

			$context = self::get_context( $post_id );
			$url     = get_permalink( $schedule[0]->ID );

			echo '<div class="zozo-event-schedule-btn-wrap ' . esc_attr( $context['schedule_btn_align'] ) . '">';
			echo '<a href="' . esc_url( $url ) . '" class="zozo-event-schedule-btn">';
			echo '<i class="fa-solid fa-calendar-days"></i>';
			echo '<span>' . esc_html__( 'View Schedule', 'zeventra' ) . '</span>';
			echo '</a></div>';
		}

		/**
		 * Full schedule day/session list for a linked zozo_schedule post.
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_schedule_list( $post_id ) {
			$schedule = self::get_schedule_posts( $post_id );

			if ( empty( $schedule ) ) {
				return;
			}

			$days = get_post_meta( $schedule[0]->ID, '_zozo_schedule_days', true );

			if ( empty( $days ) ) {
				return;
			}

			$context = self::get_context( $post_id );
			?>
			<div class="zozo-single-schedule-list">

				<?php foreach ( $days as $day ) : ?>
					<div class="zozo-single-day-block">

						<div class="zozo-single-day-head">
							<h4><?php echo esc_html( $day['day_title'] ?? '' ); ?></h4>
							<?php if ( ! empty( $day['day_date'] ) ) : ?>
								<span><?php echo esc_html( $day['day_date'] ); ?></span>
							<?php endif; ?>
						</div>

						<?php foreach ( $day['sessions'] ?? array() as $session ) : ?>
							<div class="zozo-single-session-card">
								<div class="zozo-single-session-content">
									<?php if ( ! empty( $session['title'] ) ) : ?>
										<h5>
											<span class="zozo-session-title"><?php echo esc_html( $session['title'] ); ?></span>
											<?php if ( ! empty( $session['description'] ) ) : ?>
												<button type="button" class="zozo-session-desc-toggle" aria-expanded="false" aria-label="<?php esc_attr_e( 'Toggle schedule description', 'zeventra' ); ?>">
													<span class="zozo-session-desc-icon" aria-hidden="true">+</span>
												</button>
											<?php endif; ?>
										</h5>
									<?php endif; ?>
									<div class="zozo-session-time mb-0">
										<i class="fa-regular fa-clock"></i>
										<?php
										echo esc_html(
											function_exists( 'zozo_eb_format_event_time_range' )
												? zozo_eb_format_event_time_range(
													$session['start_time'] ?? '',
													$session['end_time'] ?? ''
												)
												: trim( ( $session['start_time'] ?? '' ) . ( ! empty( $session['end_time'] ) ? ' - ' . $session['end_time'] : '' ) )
										);
										?>
									</div>
									<?php if ( ! empty( $session['location'] ) ) : ?>
										<div class="zozo-session-location">
											<i class="fa-solid fa-location-dot"></i>
											<?php echo esc_html( $session['location'] ); ?>
										</div>
									<?php endif; ?>
									<?php if ( ! empty( $session['description'] ) ) : ?>
										<div class="zozo-single-session-desc zozo-session-desc-panel" style="display:none;">
											<?php echo wp_kses_post( wpautop( $session['description'] ) ); ?>
										</div>
									<?php endif; ?>
								</div>

							</div>
						<?php endforeach; ?>

					</div>
				<?php endforeach; ?>

			</div>
			<?php
		}

		/**
		 * Tabbed schedule day/session list for a linked zozo_schedule post.
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_schedule_tabs( $post_id ) {
			$schedule = self::get_schedule_posts( $post_id );

			if ( empty( $schedule ) ) {
				return;
			}

			$days = get_post_meta( $schedule[0]->ID, '_zozo_schedule_days', true );

			if ( empty( $days ) ) {
				return;
			}

			$context = self::get_context( $post_id );
			?>
			<div class="zozo-single-schedule-tabs">
				<div class="zozo-single-tabs-nav">
					<?php foreach ( $days as $index => $day ) : ?>
						<button class="zozo-single-tab-btn <?php echo 0 === $index ? 'active' : ''; ?>" data-tab="event-tab-<?php echo esc_attr( $index ); ?>">
							<?php echo esc_html( $day['day_title'] ?? '' ); ?>
						</button>
					<?php endforeach; ?>
				</div>

				<?php foreach ( $days as $index => $day ) : ?>
					<div id="event-tab-<?php echo esc_attr( $index ); ?>" class="zozo-single-tab-content <?php echo 0 === $index ? 'active' : ''; ?>">
						<?php foreach ( $day['sessions'] ?? array() as $session ) : ?>
							<div class="zozo-single-session-card">
								<div class="zozo-session-content">
									<h5>
										<span class="zozo-session-title"><?php echo esc_html( $session['title'] ?? '' ); ?></span>
										<?php if ( ! empty( $session['description'] ) ) : ?>
											<button type="button" class="zozo-session-desc-toggle" aria-expanded="false" aria-label="<?php esc_attr_e( 'Toggle schedule description', 'zeventra' ); ?>">
												<span class="zozo-session-desc-icon" aria-hidden="true">+</span>
											</button>
										<?php endif; ?>
									</h5>
									<div class="zozo-session-time mb-0">
										<i class="fa-regular fa-clock"></i>
										<?php
										echo esc_html(
											function_exists( 'zozo_eb_format_event_time_range' )
												? zozo_eb_format_event_time_range(
													$session['start_time'] ?? '',
													$session['end_time'] ?? ''
												)
												: trim( ( $session['start_time'] ?? '' ) . ( ! empty( $session['end_time'] ) ? ' - ' . $session['end_time'] : '' ) )
										);
										?>
									</div>
									<?php if ( ! empty( $session['location'] ) ) : ?>
										<div class="zozo-session-location">
											<i class="fa-solid fa-location-dot"></i>
											<?php echo esc_html( $session['location'] ); ?>
										</div>
									<?php endif; ?>
									<?php if ( ! empty( $session['description'] ) ) : ?>
										<div class="zozo-single-session-desc zozo-session-desc-panel" style="display:none;">
											<?php echo wp_kses_post( wpautop( $session['description'] ) ); ?>
										</div>
									<?php endif; ?>
								</div>

							</div>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>

			</div>
			<?php
		}

		/**
		 * Slider (Swiper) schedule day/session list for a linked zozo_schedule post.
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_schedule_slider( $post_id ) {
			$schedule = self::get_schedule_posts( $post_id );

			if ( empty( $schedule ) ) {
				return;
			}

			$days = get_post_meta( $schedule[0]->ID, '_zozo_schedule_days', true );

			if ( empty( $days ) ) {
				return;
			}

			$context = self::get_context( $post_id );
			$opts    = $context['global_opts'];

			$pagination = ! empty( $opts['zozo_schedule_slider_pagination'] );
			$navigation = ! empty( $opts['zozo_schedule_slider_navigation'] );
			$autoplay   = ! empty( $opts['zozo_schedule_slider_autoplay'] );
			$delay      = ! empty( $opts['zozo_schedule_slider_autoplay_delay'] ) ? absint( $opts['zozo_schedule_slider_autoplay_delay'] ) : 4000;
			?>
			<div class="zozo-single-schedule-slider">

				<div class="swiper zozo-event-schedule-swiper"
					data-pagination="<?php echo esc_attr( $pagination ? 'true' : 'false' ); ?>"
					data-navigation="<?php echo esc_attr( $navigation ? 'true' : 'false' ); ?>"
					data-autoplay="<?php echo esc_attr( $autoplay ? 'true' : 'false' ); ?>"
					data-delay="<?php echo esc_attr( $delay ); ?>">

					<div class="swiper-wrapper">
						<?php foreach ( $days as $day ) : ?>
							<div class="swiper-slide">

								<div class="zozo-slide-day">
									<h4><?php echo esc_html( $day['day_title'] ?? '' ); ?></h4>
									<span><?php echo esc_html( $day['day_date'] ?? '' ); ?></span>
								</div>

								<?php foreach ( $day['sessions'] ?? array() as $session ) : ?>
									<div class="zozo-single-session-card">

										<?php if ( ! empty( $session['title'] ) ) : ?>
											<h5>
												<span class="zozo-session-title"><?php echo esc_html( $session['title'] ); ?></span>
												<?php if ( ! empty( $session['description'] ) ) : ?>
													<button type="button" class="zozo-session-desc-toggle" aria-expanded="false" aria-label="<?php esc_attr_e( 'Toggle schedule description', 'zeventra' ); ?>">
														<span class="zozo-session-desc-icon" aria-hidden="true">+</span>
													</button>
												<?php endif; ?>
											</h5>
										<?php endif; ?>

										<div class="zozo-session-time">
											<i class="fa-regular fa-clock"></i>
											<?php
											echo esc_html(
												function_exists( 'zozo_eb_format_event_time_range' )
													? zozo_eb_format_event_time_range(
														$session['start_time'] ?? '',
														$session['end_time'] ?? ''
													)
													: trim( ( $session['start_time'] ?? '' ) . ( ! empty( $session['end_time'] ) ? ' - ' . $session['end_time'] : '' ) )
											);
											?>
										</div>

										<?php if ( ! empty( $session['description'] ) ) : ?>
											<div class="zozo-single-session-desc zozo-session-desc-panel" style="display:none;">
												<?php echo wp_kses_post( wpautop( $session['description'] ) ); ?>
											</div>
										<?php endif; ?>

									</div>
								<?php endforeach; ?>

							</div>
						<?php endforeach; ?>
					</div>

					<?php if ( $pagination ) : ?>
						<div class="swiper-pagination sche-pagination"></div>
					<?php endif; ?>

					<?php if ( $navigation ) : ?>
						<div class="swiper-button-prev sche-prev"></div>
						<div class="swiper-button-next sche-next"></div>
					<?php endif; ?>

				</div>

			</div>
			<?php
		}

		/**
		 * Schedule/notes free-text block (_zozo_event_schedule meta).
		 *
		 * @param int $post_id Event post ID.
		 */
		private static function render_schedule_notes( $post_id ) {
			$notes = get_post_meta( $post_id, '_zozo_event_schedule', true );

			if ( empty( $notes ) ) {
				return;
			}

			echo '<div class="zozo-event-schedule">';
			echo '<h3>' . esc_html__( 'Schedule / Notes', 'zeventra' ) . '</h3>';
			echo '<p>' . nl2br( esc_html( $notes ) ) . '</p>';
			echo '</div>';
		}

		/**
		 * Renders schedule button/list/tabs/slider/notes based on which of
		 * those keys are enabled in zozo_event_section_order.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function get_event_schedule( $post_id ) {

			$context = self::get_context( $post_id );
			$layout  = $context['layout'];

			$schedule = self::get_schedule_posts( $post_id );

			if ( empty( $schedule ) ) {
				return;
			}

			$schedule_layout = get_post_meta(
				$schedule[0]->ID,
				'_zozo_schedule_layout',
				true
			);

			if ( isset( $layout['event_schedule_slider'] ) ) {
				self::render_schedule_slider( $post_id );
				return;
			}

			if ( isset( $layout['event_schedule_tabs'] ) ) {
				self::render_schedule_tabs( $post_id );
				return;
			}

			if ( isset( $layout['event_schedule_list'] ) ) {
				self::render_schedule_list( $post_id );
				return;
			}

			if ( isset( $layout['event_schedule_button'] ) ) {
				self::render_schedule_button( $post_id );
				return;
			}

			if ( isset( $layout['event_schedule'] ) ) {

				switch ( $schedule_layout ) {

					case 'slider':
						self::render_schedule_slider( $post_id );
						break;

					case 'tabs':
						self::render_schedule_tabs( $post_id );
						break;

					case 'list':
						self::render_schedule_list( $post_id );
						break;

					default:
						self::render_schedule_button( $post_id );
						break;
				}

				return;
			}

			if ( isset( $layout['notes'] ) ) {
				self::render_schedule_notes( $post_id );
			}
		}

		public static function get_section_label( $section_id ) {
			$labels = array(
				'event_schedule' => __( 'Event Schedule', 'zeventra' ),
				'event_schedule_button' => __( 'Event Schedule Button', 'zeventra' ),
				'event_schedule_list' => __( 'Event Schedule List', 'zeventra' ),
				'event_schedule_tabs' => __( 'Event Schedule Tabs', 'zeventra' ),
				'event_schedule_slider' => __( 'Event Schedule Slider', 'zeventra' ),
				'excerpt' => __( 'Event Description', 'zeventra' ),
				'details' => __( 'Event Details', 'zeventra' ),
				'location' => __( 'Location Details', 'zeventra' ),
				'speakers' => __( 'Event Speakers', 'zeventra' ),
				'organizer' => __( 'Organizer Details', 'zeventra' ),
				'custom' => __( 'Additional Details', 'zeventra' ),
				'related' => __( 'Related Events', 'zeventra' ),
				'rsvp'    => __( 'RSVP Form', 'zeventra' ),
			);
			return $labels[ $section_id ] ?? '';
		}

		/**
		 * Whether buffered section HTML contains renderable content.
		 *
		 * Empty wrappers/whitespace alone are treated as empty. Media and form
		 * controls count as content even without visible text.
		 *
		 * @param string $html Buffered HTML.
		 * @return bool
		 */
		private static function section_html_has_content( $html ) {
			$html = trim( (string) $html );

			if ( '' === $html ) {
				return false;
			}

			if ( preg_match( '/<(img|iframe|video|audio|svg|canvas|embed|object|input|button|select|textarea)\b/i', $html ) ) {
				return true;
			}

			// Single-event Google Map: canvas is a div (not <canvas>); payload is JSON only.
			if ( false !== stripos( $html, 'zeventra-single-map-canvas' )
				|| false !== stripos( $html, 'data-zeventra-map' )
				|| false !== stripos( $html, 'zozo-event-map' ) ) {
				return true;
			}

			$text = trim( wp_strip_all_tags( $html ) );

			return '' !== $text;
		}

		/**
		 * Render a page section wrapper only when the callback produces content.
		 *
		 * @param string   $section_id Section key.
		 * @param string   $label      Optional section heading.
		 * @param callable $callback   Renders section body (echo).
		 * @return bool True when the section was printed.
		 */
		private static function echo_section_if_has_content( $section_id, $label, $callback ) {
			ob_start();
			call_user_func( $callback );
			$content = ob_get_clean();

			if ( ! self::section_html_has_content( $content ) ) {
				return false;
			}

			echo '<div class="zozo-event-section zozo-event-section--' . esc_attr( $section_id ) . '">';
			if ( ! empty( $label ) ) {
				echo '<h4 class="zozo-event-section-title">' . esc_html( $label ) . '</h4>';
			}
			// Buffered HTML from section getters (already esc_* / wp_kses_* internally); allowlist re-check at output.
			echo wp_kses( $content, \Zeventra\Helper::get_allowed_tags() );
			echo '</div>';

			return true;
		}

		/**
		 * Loops zozo_event_section_order enabled keys and dispatches to the
		 * matching render method (skips 'hero', handled by get_event_header()).
		 * Also renders the map/booking/related/navigation "fixed" sections at
		 * the end when they are not explicitly present in the stored order,
		 * preserving the legacy single-event.php behavior for existing sites.
		 *
		 * Section wrappers are only printed when the section body has content.
		 *
		 * @param int $post_id Event post ID.
		 */
		public static function render_page_sections( $post_id ) {
			$context = self::get_context( $post_id );
			$layout  = $context['layout'];

			$schedule_keys = array(
				'event_schedule',
				'event_schedule_button',
				'event_schedule_list',
				'event_schedule_tabs',
				'event_schedule_slider',
				'notes',
			);
			$schedule_done = false;
			// Related Events are rendered once at page bottom via get_related_events(), not as a layout section.
			$auto_keys     = array( 'map', 'booking', 'navigation' );
			$rendered      = array();

			foreach ( $layout as $section_id => $label ) {

				$label = self::get_section_label( $section_id );

				if ( 'hero' === $section_id ) {
					continue;
				}

				if ( in_array( $section_id, $schedule_keys, true ) ) {
					if ( ! $schedule_done ) {
						self::echo_section_if_has_content(
							'event_schedule',
							$label,
							static function () use ( $post_id ) {
								self::get_event_schedule( $post_id );
							}
						);
						$schedule_done = true;
					}
					$rendered['event_schedule'] = true;
					continue;
				}

				// Legacy dragdrop key — Related Events render at page bottom only.
				if ( 'related' === $section_id ) {
					continue;
				}

				$rendered[ $section_id ] = true;

				self::echo_section_if_has_content(
					$section_id,
					$label,
					static function () use ( $post_id, $section_id ) {
						switch ( $section_id ) {

							case 'featured':
								self::get_event_featured_image( $post_id );
								break;
							case 'gallery':
								self::get_event_gallery( $post_id );
								break;

							case 'title':
								self::get_event_title( $post_id );
								break;

							case 'map':
								self::get_event_map( $post_id );
								break;

							case 'event_date':
								self::get_event_date( $post_id );
								break;

							case 'excerpt':
								self::get_event_description( $post_id );
								break;

							case 'post_date':
								self::render_header_meta_item( $post_id, 'post_date' );
								break;

							case 'post_author':
								self::render_header_meta_item( $post_id, 'post_author' );
								break;

							case 'event_labels':
								self::get_event_labels( $post_id );
								break;

							case 'event_countdown':
								self::get_event_countdown( $post_id );
								break;

							case 'details':
								self::get_event_details( $post_id );
								break;

							case 'custom':
								self::get_event_custom_fields( $post_id );
								break;

							case 'booking':
								self::get_event_booking( $post_id );
								break;

							case 'rsvp':
								self::get_event_rsvp( $post_id );
								break;

							case 'navigation':
								self::get_event_navigation( $post_id );
								break;

							case 'speakers':
								self::get_event_speakers( $post_id );
								break;

							case 'social_share':
								self::get_event_social_share( $post_id );
								break;

							case 'location':
								self::get_event_location_details( $post_id );
								break;

							case 'organizer':
								self::get_event_organizer_details( $post_id );
								break;

							case 'top_meta':
								echo '<div class="zozo-event-single-meta-wrapper">';
								self::get_event_meta_top( $post_id );
								echo '</div>';
								break;

							case 'bottom_meta':
								echo '<div class="zozo-event-single-meta-wrapper">';
								self::get_event_meta_bottom( $post_id );
								echo '</div>';
								break;
						}
					}
				);
			}

			foreach ( $auto_keys as $auto_key ) {

				if ( ! empty( $rendered[ $auto_key ] ) ) {
					continue;
				}

				/*
				 * If the section appears in enabled or disabled of the saved
				 * dragdrop, respect that choice. Only auto-append for legacy
				 * saves that never listed these keys at all.
				 */
				$raw      = $context['section_order_raw'];
				$in_saved = ( isset( $raw['enabled'][ $auto_key ] ) || isset( $raw['disabled'][ $auto_key ] ) );

				if ( $in_saved ) {
					continue;
				}

				self::echo_section_if_has_content(
					$auto_key,
					'',
					static function () use ( $post_id, $auto_key ) {
						switch ( $auto_key ) {

							case 'map':
								self::get_event_map( $post_id );
								break;

							case 'booking':
								self::get_event_booking( $post_id );
								break;

							case 'navigation':
								self::get_event_navigation( $post_id );
								break;
						}
					}
				);
			}
		}
	}
}
