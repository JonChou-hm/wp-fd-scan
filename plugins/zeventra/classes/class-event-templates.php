<?php
/**
 * Reusable frontend event list/card rendering for archive & taxonomy templates.
 *
 * @package Zeventra
 */

namespace Zeventra\Frontend;

use Zeventra\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend event template helpers.
 */
class Templates {

	/**
	 * Render an events archive/taxonomy listing.
	 *
	 * @param array  $args    Config and/or WP_Query args. See normalize_config().
	 *                        Optional `query` (WP_Query) reuses an existing query (e.g. for found_posts).
	 * @param string $layout  Layout override: slider|grid|list.
	 * @param int    $columns Grid columns override.
	 * @return \WP_Query Query used for rendering (for callers that need found_posts, etc.).
	 */
	public static function render_archive_events( $args = [], $layout = 'grid', $columns = 3 ) {
		$config = self::normalize_config( $args, $layout, $columns );

		if ( ! empty( $args['query'] ) && $args['query'] instanceof \WP_Query ) {
			$query = $args['query'];
		} else {
			$query = self::get_events_query( $config );
		}

		self::render_events_loop( $query, $config );

		return $query;
	}

	/**
	 * Build and return the events WP_Query.
	 *
	 * @param array $config Normalized config.
	 * @return \WP_Query
	 */
	public static function get_events_query( $config = [] ) {
		$config = self::normalize_config( $config );

		$query_args = wp_parse_args(
			$config['query_args'],
			[
				'post_type'      => 'zozo_event',
				'posts_per_page' => 6,
				'post_status'    => 'publish',
			]
		);

		return new \WP_Query( $query_args );
	}

	/**
	 * Render loop (layout switch + empty state).
	 *
	 * @param \WP_Query $query  Events query.
	 * @param array     $config Normalized config.
	 * @return void
	 */
	public static function render_events_loop( $query, $config = [] ) {
		$config = self::normalize_config( $config );

		if ( ! $query instanceof \WP_Query || ! $query->have_posts() ) {
			self::render_empty_state( $config );
			if ( $query instanceof \WP_Query ) {
				wp_reset_postdata();
			}
			return;
		}

		if ( 'slider' === $config['layout'] ) {
			self::render_slider_layout( $query, $config );
		} elseif ( 'list' === $config['layout'] ) {
			self::render_list_layout( $query, $config );
		} else {
			self::render_grid_layout( $query, $config );
		}

		if ( $config['pagination'] ) {
			if ( 'slider' !== $config['layout'] ) {
				self::render_pagination( $query, $config );
			}
		}

		wp_reset_postdata();
	}

	/**
	 * Render pagination.
	 *
	 * @param \WP_Query $query  Events query.
	 * @param array     $config Normalized config.
	 * @return void
	 */
	public static function render_pagination( $query, $config = [] ) {
		$config     = self::normalize_config( $config );
		$pagination = $config['pagination'];

		if ( $pagination ) {
			$current = 1;
			if ( ! empty( $config['query_args']['paged'] ) ) {
				$current = max( 1, (int) $config['query_args']['paged'] );
			} else {
				$current = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
			}

			echo '<div class="zozo-pagination">';

			// Plugin-specific URL param — never WordPress `paged` (canonical → /page/N/).
			$pagination_args = array(
				'total'     => (int) $query->max_num_pages,
				'current'   => $current,
				'prev_text' => '<i class="fa-solid fa-chevron-left"></i>',
				'next_text' => '<i class="fa-solid fa-chevron-right"></i>',
			);
			if ( class_exists( '\Zeventra_EB_Frontend_Ajax' ) ) {
				$pagination_args = \Zeventra_EB_Frontend_Ajax::build_paginate_links_args(
					'ze_paged',
					$current,
					(int) $query->max_num_pages,
					array(
						'prev_text' => '<i class="fa-solid fa-chevron-left"></i>',
						'next_text' => '<i class="fa-solid fa-chevron-right"></i>',
					)
				);
			} else {
				$remove      = array( 'paged', 'page', 'ze_paged' );
				$clean       = remove_query_arg( $remove );
				$placeholder = 999999999;
				$base        = add_query_arg( 'ze_paged', $placeholder, $clean );
				$base        = esc_url_raw( $base );
				$base        = str_replace( (string) $placeholder, '%#%', $base );
				$pagination_args['base']   = $base;
				$pagination_args['format'] = '';
			}

			echo wp_kses(
				paginate_links( $pagination_args ),
				Helper::get_allowed_tags()
			);

			echo '</div>';
		}
	}

	/**
	 * Render slider layout.
	 *
	 * @param \WP_Query $query  Events query.
	 * @param array     $config Normalized config.
	 * @return void
	 */
	public static function render_slider_layout( $query, $config = [] ) {
		$config = self::normalize_config( $config );
		$wrap   = $config['wrapper'];
		?>
		<div class="<?php echo esc_attr( $wrap['slider_class'] ); ?>">
			<div class="swiper-wrapper">
				<?php
				while ( $query->have_posts() ) :
					$query->the_post();
					?>
					<div class="<?php echo esc_attr( $wrap['slide_class'] ); ?>">
						<?php
						// Always render the full card so the new event-render markup stays intact in slider.
						self::render_event_card( $config );
						?>
					</div>
				<?php endwhile; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render list layout (horizontal rows; same event card data as grid).
	 *
	 * @param \WP_Query $query  Events query.
	 * @param array     $config Normalized config.
	 * @return void
	 */
	public static function render_list_layout( $query, $config = [] ) {
		$config = self::normalize_config( $config );

		$config['card']['class']        = trim( ( isset( $config['card']['class'] ) ? $config['card']['class'] : '' ) . ' event-render-list-item' );
		$config['card']['inner_class']  = 'event-render-list-item-inner';
		$config['card']['details_class'] = 'event-render-item-content event-render-list-item-content';
		$config['card']['show_readmore'] = true;

		echo '<div class="zozo-archive-list">';

		while ( $query->have_posts() ) :
			$query->the_post();
			self::render_event_card( $config );
		endwhile;

		echo '</div>';
	}

	/**
	 * Render grid layout.
	 *
	 * @param \WP_Query $query  Events query.
	 * @param array     $config Normalized config.
	 * @return void
	 */
	public static function render_grid_layout( $query, $config = [] ) {
		$config    = self::normalize_config( $config );
		$wrap      = $config['wrapper'];
		$col_class = self::get_column_class( (int) $config['columns'] );
		$use_cols  = ! empty( $wrap['use_columns'] );

		if ( ! empty( $wrap['grid_container_open'] ) ) {
			echo wp_kses( $wrap['grid_container_open'], Helper::get_allowed_tags() );
		} else {
			printf( '<div class="%s">', esc_attr( $wrap['grid_class'] ) );
			if ( $use_cols ) {
				echo '<div class="row">';
			}
		}

		while ( $query->have_posts() ) :
			$query->the_post();

			if ( $use_cols ) {
				$extra_attrs = '';
				if ( ! empty( $config['card']['data_event_status'] ) ) {
					$extra_attrs = ' data-event-status="' . esc_attr( self::get_event_status( get_the_ID() ) ) . '"';
				}
				printf(
					'<div class="%s"%s>',
					esc_attr( trim( $wrap['column_gap_class'] . ' ' . $col_class ) ),
					wp_kses( $extra_attrs, Helper::get_allowed_tags() )
				);
			}

			self::render_event_card( $config );

			if ( $use_cols ) {
				echo '</div>';
			}
		endwhile;

		if ( ! empty( $wrap['grid_container_close'] ) ) {
			echo wp_kses( $wrap['grid_container_close'], Helper::get_allowed_tags() );
		} else {
			if ( $use_cols ) {
				echo '</div>';
			}
			echo '</div>';
		}

		if ( ! empty( $config['after_grid_markup'] ) ) {
			echo wp_kses( $config['after_grid_markup'], Helper::get_allowed_tags() );
		}
	}

	/**
	 * Render a single event card (outer tag + inner).
	 *
	 * @param array $config Normalized config.
	 * @return void
	 */
	public static function render_event_card( $config = [] ) {
		$config = self::normalize_config( $config );
		$card   = $config['card'];
		$tag    = tag_escape( ! empty( $card['tag'] ) ? $card['tag'] : 'div' );
		$class  = trim( 'event-render-grid-item event-render-item ' . ( isset( $card['class'] ) ? $card['class'] : '' ) );

		printf( '<%1$s class="%2$s">', esc_attr( $tag ), esc_attr( $class ) );
		self::render_event_card_inner( $config );
		printf( '</%s>', esc_attr( $tag ) );
	}

	/**
	 * Render event card inner content (thumb, title, meta, excerpt, read more).
	 *
	 * @param array $config Normalized config.
	 * @return void
	 */
	public static function render_event_card_inner( $config = [] ) {
		$config  = self::normalize_config( $config );
		$card    = $config['card'];
		$post_id = get_the_ID();

		$listing_dates = function_exists( 'zozo_eb_get_listing_event_dates' )
			? zozo_eb_get_listing_event_dates( $post_id )
			: array();
		$start_date = ! empty( $listing_dates['start'] )
			? $listing_dates['start']
			: get_post_meta( $post_id, '_zozo_start_date', true );
		$end_date   = ! empty( $listing_dates['end'] )
			? $listing_dates['end']
			: get_post_meta( $post_id, '_zozo_end_date', true );
		$start_time = get_post_meta( $post_id, '_zozo_start_time', true );
		$end_time   = get_post_meta( $post_id, '_zozo_end_time', true );

		$location_name  = '';
		$location_link  = '';
		$location_terms = get_the_terms( $post_id, 'zozo_location' );
		if ( ! empty( $location_terms ) && ! is_wp_error( $location_terms ) ) {
			$location_name = $location_terms[0]->name;
			$term_link     = get_term_link( $location_terms[0] );
			if ( ! is_wp_error( $term_link ) ) {
				$location_link = $term_link;
			}
		} elseif ( function_exists( 'zozo_eb_get_event_location_label' ) ) {
			$location_name = (string) zozo_eb_get_event_location_label( $post_id );
		}

		$show_image   = ! isset( $card['show_image'] ) || ! empty( $card['show_image'] );
		$show_title   = ! isset( $card['show_title'] ) || ! empty( $card['show_title'] );
		$show_date    = ! isset( $card['show_date'] ) || ! empty( $card['show_date'] );
		$show_time    = ! isset( $card['show_time'] ) || ! empty( $card['show_time'] );
		$show_excerpt = ! isset( $card['show_excerpt'] ) || ! empty( $card['show_excerpt'] );
		$show_location = ! isset( $card['show_location'] ) || ! empty( $card['show_location'] );

		$thumbnail_size  = ! empty( $card['thumbnail_size'] ) ? $card['thumbnail_size'] : 'medium';
		$thumbnail_attrs = is_array( $card['thumbnail_attrs'] ) ? $card['thumbnail_attrs'] : [];
		if ( empty( $thumbnail_attrs['class'] ) ) {
			$thumbnail_attrs['class'] = 'img-fluid event-render-image';
		} elseif ( false === strpos( $thumbnail_attrs['class'], 'event-render-image' ) ) {
			$thumbnail_attrs['class'] .= ' event-render-image';
		}

		$excerpt_words = isset( $card['excerpt_words'] ) ? (int) $card['excerpt_words'] : 20;
		$excerpt_more  = isset( $card['excerpt_more'] ) ? $card['excerpt_more'] : '...';
		$readmore_label = ! empty( $card['readmore_label'] ) ? $card['readmore_label'] : __( 'View Details', 'zeventra' );
		$readmore_class = ! empty( $card['readmore_class'] ) ? $card['readmore_class'] : 'read-more-link';
		$title_class    = ! empty( $card['title_class'] ) ? $card['title_class'] : 'event-render-item-title';
		$inner_class    = ! empty( $card['inner_class'] ) ? $card['inner_class'] : 'event-render-grid-item-inner';
		$details_class  = ! empty( $card['details_class'] ) ? $card['details_class'] : 'event-render-item-content';
		?>
		<div class="<?php echo esc_attr( $inner_class ); ?>">
			<?php if ( $show_image && ( has_post_thumbnail( $post_id ) || 'list' === $config['layout'] ) ) : ?>
				<div class="event-render-item-image<?php echo has_post_thumbnail( $post_id ) ? '' : ' is-placeholder'; ?>">
					<?php if ( has_post_thumbnail( $post_id ) ) : ?>
						<?php echo wp_kses( get_the_post_thumbnail( $post_id, $thumbnail_size, $thumbnail_attrs ), Helper::get_allowed_tags() ); ?>
					<?php else : ?>
						<span class="event-render-item-image-placeholder" aria-hidden="true"></span>
					<?php endif; ?>
					<div class="event-render-overlay-top event-render-overlay">
						<div class="event-render-overlay-left"></div>
						<div class="event-render-overlay-right"></div>
					</div>
					<div class="event-render-overlay-bottom event-render-overlay">
						<div class="event-render-overlay-left">
							<?php if ( $show_location && ! empty( $location_name ) && 'list' !== $config['layout'] ) : ?>
								<span class="event-render-location">
									<i class="fa-solid fa-location-dot plugin-color me-1"></i>
									<?php if ( $location_link ) : ?>
										<a href="<?php echo esc_url( $location_link ); ?>"><?php echo esc_html( $location_name ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $location_name ); ?>
									<?php endif; ?>
							    </span>
							<?php endif; ?>
						</div>
						<div class="event-render-overlay-right"></div>
					</div>
				</div>
			<?php endif; ?>

			<div class="<?php echo esc_attr( $details_class ); ?>">
				<?php if ( $show_date || $show_time ) : ?>
					<div class="event-render-meta event-render-meta-top">
						<div class="event-render-meta-left">
							<?php if ( $show_date && ! empty( $start_date ) ) : ?>
								<div class="event-render-date">
									<?php
									echo esc_html(
										function_exists( 'zozo_eb_format_event_date_range' )
											? zozo_eb_format_event_date_range( $start_date, $end_date )
											: ( function_exists( 'zozo_eb_format_occurrence_date' )
												? zozo_eb_format_occurrence_date( $start_date )
												: $start_date )
									);
									?>
								</div>
							<?php endif; ?>
						</div>
						<div class="event-render-meta-right">
							<?php if ( $show_time && ( ! empty( $start_time ) || ! empty( $end_time ) ) ) : ?>
								<span class="event-render-time">
									<?php
									echo esc_html(
										function_exists( 'zozo_eb_format_event_time_range' )
											? zozo_eb_format_event_time_range( $start_time, $end_time )
											: trim( $start_time . ( $end_time ? ' - ' . $end_time : '' ) )
									);
									?>
								</span>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( $show_title ) : ?>
					<h5 class="<?php echo esc_attr( $title_class ); ?>">
						<a href="<?php echo esc_url( get_the_permalink( $post_id ) ); ?>"><?php echo esc_html( zozo_eb_get_plain_post_title( $post_id ) ); ?></a>
					</h5>
				<?php endif; ?>

				<?php if ( 'list' === $config['layout'] && $show_location && ! empty( $location_name ) ) : ?>
					<div class="event-render-list-location">
						<i class="fa-solid fa-location-dot plugin-color me-1" aria-hidden="true"></i>
						<?php if ( $location_link ) : ?>
							<a href="<?php echo esc_url( $location_link ); ?>"><?php echo esc_html( $location_name ); ?></a>
						<?php else : ?>
							<span><?php echo esc_html( $location_name ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $show_excerpt ) : ?>
					<div class="event-render-excerpt">
						<?php
						if ( function_exists( 'zozo_eb_get_event_content_text' ) ) {
							echo esc_html( zozo_eb_get_event_content_text( $post_id, $excerpt_words, $excerpt_more ) );
						} else {
							echo wp_kses( wp_trim_words( get_the_excerpt( $post_id ), $excerpt_words, $excerpt_more ), Helper::get_allowed_tags() );
						}
						?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $card['show_readmore'] ) ) : ?>
					<div class="event-render-meta">
						<div class="event-render-meta-left">
							<a class="<?php echo esc_attr( $readmore_class ); ?>" href="<?php echo esc_url( get_the_permalink( $post_id ) ); ?>">
								<?php echo esc_html( $readmore_label ); ?>
							</a>
						</div>
						<div class="event-render-meta-right"></div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render empty state.
	 *
	 * @param array $config Normalized config.
	 * @return void
	 */
	public static function render_empty_state( $config = [] ) {
		$config = self::normalize_config( $config );

		if ( ! empty( $config['empty_markup'] ) ) {
			echo wp_kses( $config['empty_markup'], Helper::get_allowed_tags() );
			return;
		}

		$message = $config['empty_message'];
		if ( '' === $message ) {
			$message = __( 'No events found.', 'zeventra' );
		}

		printf( '<p>%s</p>', esc_html( $message ) );
	}

	/**
	 * Map column count to Bootstrap classes.
	 *
	 * @param int $columns Column count.
	 * @return string
	 */
	public static function get_column_class( $columns = 2 ) {
		switch ( (int) $columns ) {
			case 4:
				return 'col-xl-3 col-lg-3 col-md-6 col-sm-12';
			case 3:
				return 'col-xl-4 col-lg-4 col-md-6 col-sm-12';
			case 2:
			default:
				return 'col-xl-6 col-lg-6 col-md-6 col-sm-12';
		}
	}

	/**
	 * Resolve event status for data attributes.
	 *
	 * @param int $post_id Event post ID.
	 * @return string upcoming|past
	 */
	public static function get_event_status( $post_id ) {
		if ( function_exists( 'zozo_eb_is_event_ended' ) && zozo_eb_is_event_ended( $post_id ) ) {
			return 'past';
		}

		if ( function_exists( 'zozo_eb_get_active_occurrence' ) ) {
			$active = zozo_eb_get_active_occurrence( $post_id );
			if ( $active ) {
				return 'upcoming';
			}
		}

		$event_date = get_post_meta( $post_id, '_zozo_start_date', true );
		$event_time = get_post_meta( $post_id, '_zozo_start_time', true );

		$status = 'upcoming';

		if ( ! empty( $event_date ) ) {
			$datetime = $event_date;
			if ( ! empty( $event_time ) ) {
				$datetime .= ' ' . $event_time;
			}

			$timestamp = strtotime( $datetime );
			if ( $timestamp && $timestamp < current_time( 'timestamp' ) ) {
				$status = 'past';
			}
		}

		return $status;
	}

	/**
	 * Normalize config with context defaults.
	 *
	 * @param array       $args    Raw config or query args.
	 * @param string|null $layout  Layout override.
	 * @param int|null    $columns Columns override.
	 * @return array
	 */
	private static function normalize_config( $args = [], $layout = null, $columns = null ) {
		if ( ! is_array( $args ) ) {
			$args = [];
		}

		$context = isset( $args['context'] ) ? sanitize_key( $args['context'] ) : 'archive';
		$defaults = self::get_context_defaults( $context );

		$config = array_replace_recursive( $defaults, $args );

		if ( null !== $layout && '' !== $layout && ! isset( $args['layout'] ) ) {
			$config['layout'] = $layout;
		} elseif ( null !== $layout && '' !== $layout && isset( $args['layout'] ) ) {
			// Explicit layout in $args wins; keep it.
			$config['layout'] = $args['layout'];
		} elseif ( null !== $layout && '' !== $layout ) {
			$config['layout'] = $layout;
		}

		if( isset( $args['pagination'] ) && $args['pagination'] === true ) {
			$config['pagination'] = true;
		} else {
			$config['pagination'] = false;
		}

		if ( null !== $columns && ! isset( $args['columns'] ) ) {
			$config['columns'] = (int) $columns;
		}

		$config['layout']  = in_array( $config['layout'], [ 'slider', 'grid', 'list' ], true ) ? $config['layout'] : 'grid';
		$config['columns'] = max( 1, (int) $config['columns'] );

		if ( ! isset( $config['query_args'] ) || ! is_array( $config['query_args'] ) ) {
			$config['query_args'] = [];
		}

		// Slider readmore: archive hides read more in slider.
		if ( 'slider' === $config['layout'] && array_key_exists( 'show_readmore_in_slider', $config['card'] ) ) {
			$config['card']['show_readmore'] = ! empty( $config['card']['show_readmore_in_slider'] );
		}

		// Taxonomy grid uses an extra flex-column inner class.
		if ( 'grid' === $config['layout'] && ! empty( $config['card']['grid_inner_class'] ) ) {
			$config['card']['inner_class'] = $config['card']['grid_inner_class'];
		}

		return $config;
	}

	/**
	 * Default markup/config per template context.
	 *
	 * @param string $context Context key.
	 * @return array
	 */
	private static function get_context_defaults( $context ) {
		$base = [
			'context'           => $context,
			'layout'            => 'grid',
			'columns'           => 2,
			'query_args'        => [],
			'empty_message'     => __( 'No events found.', 'zeventra' ),
			'empty_markup'      => '',
			'after_grid_markup' => '',
			'wrapper'           => [
				'slider_class'      => 'swiper',
				'slide_class'       => 'swiper-slide',
				'grid_class'        => '',
				'thumb_class'       => 'event-thumb',
				'use_columns'       => true,
				'column_gap_class'  => 'related-grid-gap',
				'grid_container_open'  => '',
				'grid_container_close' => '',
			],
			'card'              => [
				'tag'                     => 'div',
				'class'                   => '',
				'inner_class'             => 'event-render-grid-item-inner',
				'details_class'           => 'event-render-item-content',
				'title_class'             => 'event-render-item-title',
				'meta_class'              => '',
				'thumbnail_size'          => 'medium_large',
				'thumbnail_attrs'         => [
					'class' => 'img-fluid event-render-image',
				],
				'excerpt_words'           => 20,
				'excerpt_more'            => '...',
				'readmore_label'          => __( 'View Details', 'zeventra' ),
				'readmore_class'          => 'read-more-link',
				'show_readmore'           => true,
				'show_readmore_in_slider' => true,
				'show_image'              => true,
				'show_title'              => true,
				'show_date'               => true,
				'show_time'               => true,
				'show_excerpt'            => true,
				'show_location'           => true,
				'card_on_slide'           => false,
				'data_event_status'       => false,
			],
		];

		switch ( $context ) {
			case 'archive':
				$base['columns'] = 3;
				$base['empty_message'] = __( 'No events found.', 'zeventra' );
				$base['wrapper']['slider_class'] = 'swiper zozo-archive-swiper';
				$base['wrapper']['slide_class']  = 'swiper-slide';
				$base['wrapper']['grid_class']   = 'zozo-archive-grid';
				$base['wrapper']['thumb_class']  = 'event-thumb';
				$base['wrapper']['use_columns']  = false;
				$base['card']['card_on_slide']           = true;
				$base['card']['show_readmore_in_slider'] = false;
				$base['card']['show_readmore']           = true;
				break;

			case 'taxonomy':
				$base['empty_message'] = __( 'No events found for this taxonomy.', 'zeventra' );
				$base['wrapper']['slider_class'] = 'swiper zozo-taxonomy-swiper tax-swiper zozo-related-tax-swiper';
				$base['wrapper']['grid_class']   = 'zozo-taxonomy-grid';
				$base['wrapper']['thumb_class']  = 'tax-event-thumb';
				$base['card']['data_event_status'] = true;
				break;

			case 'location':
				$base['empty_message'] = __( 'No events found for this location.', 'zeventra' );
				$base['wrapper']['slider_class'] = 'swiper zozo-location-swiper zozo-related-tax-swiper';
				$base['wrapper']['grid_class']   = 'zozo-location-grid';
				$base['wrapper']['thumb_class']  = 'loc-event-thumb';
				break;

			case 'organizer':
				$base['empty_message'] = __( 'No events found for this organizer.', 'zeventra' );
				$base['wrapper']['slider_class'] = 'swiper zozo-organizers-swiper zozo-related-tax-swiper';
				$base['wrapper']['grid_class']   = 'zozo-organizer-grid';
				$base['wrapper']['thumb_class']  = 'org-event-thumb';
				$base['card']['tag']             = 'article';
				break;
		}

		return $base;
	}
}
