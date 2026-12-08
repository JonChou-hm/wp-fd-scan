<?php
/**
 * [zeventra_grid_view] rendering + AJAX pagination registration.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Grid_View' ) ) {

	/**
	 * Grid View shortcode renderer (shared by initial output and AJAX).
	 */
	class Zeventra_EB_Grid_View {

		const COMPONENT_ID = 'grid_view';

		/**
		 * Allowed filter keys mirrored from the legacy view (GET / AJAX context).
		 *
		 * @var string[]
		 */
		private static $filter_keys = array(
			'start_date',
			'end_date',
			'time_from',
			'time_to',
			'location',
			'min_cost',
			'max_cost',
			'status',
			'organizer',
		);

		/**
		 * Whether registered with the frontend AJAX router.
		 *
		 * @var bool
		 */
		private static $registered = false;

		/**
		 * Register AJAX component once.
		 *
		 * @return void
		 */
		public static function init() {
			if ( self::$registered ) {
				return;
			}
			self::$registered = true;

			if ( class_exists( 'Zeventra_EB_Frontend_Ajax' ) ) {
				Zeventra_EB_Frontend_Ajax::register( self::COMPONENT_ID, array( __CLASS__, 'ajax_render' ) );
			}
		}

		/**
		 * Sanitize filter context from a raw request array.
		 *
		 * @param array $raw Raw GET/POST/context.
		 * @return array<string,string>
		 */
		public static function sanitize_context( array $raw ) {
			$out = array();
			foreach ( self::$filter_keys as $key ) {
				if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] || null === $raw[ $key ] ) {
					continue;
				}
				$out[ $key ] = sanitize_text_field( (string) wp_unslash( $raw[ $key ] ) );
			}
			return $out;
		}

		/**
		 * Build WP_Query args from sanitized context + page.
		 *
		 * @param array $context Sanitized filters.
		 * @param int   $paged   Page number.
		 * @return array
		 */
		public static function build_query_args( array $context, $paged = 1 ) {
			$paged = max( 1, absint( $paged ) );

			$args = array(
				'post_type'      => 'zozo_event',
				'posts_per_page' => 6,
				'paged'          => $paged,
				'order'          => 'ASC',
				'post_status'    => 'publish',
			);

			$meta_query   = array( 'relation' => 'AND' );
			$window_start = isset( $context['start_date'] ) ? $context['start_date'] : '';
			$window_end   = isset( $context['end_date'] ) ? $context['end_date'] : '';

			if ( ! empty( $context['time_from'] ) && ! empty( $context['time_to'] ) ) {
				$meta_query[] = array(
					'key'     => '_zozo_start_time',
					'value'   => array( $context['time_from'], $context['time_to'] ),
					'compare' => 'BETWEEN',
					'type'    => 'TIME',
				);
			}

			if ( ! empty( $context['location'] ) ) {
				$meta_query[] = array(
					'key'     => '_zozo_location',
					'value'   => $context['location'],
					'compare' => 'LIKE',
				);
			}

			$min_cost = isset( $context['min_cost'] ) ? $context['min_cost'] : '';
			$max_cost = isset( $context['max_cost'] ) ? $context['max_cost'] : '';
			if ( '' !== $min_cost || '' !== $max_cost ) {
				$range = array();
				if ( '' !== $min_cost ) {
					$range[] = (float) $min_cost;
				}
				if ( '' !== $max_cost ) {
					$range[] = (float) $max_cost;
				}

				if ( 2 === count( $range ) ) {
					$meta_query[] = array(
						'key'     => '_zozo_ticket_price',
						'value'   => $range,
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					);
				} elseif ( '' !== $min_cost ) {
					$meta_query[] = array(
						'key'     => '_zozo_ticket_price',
						'value'   => (float) $min_cost,
						'compare' => '>=',
						'type'    => 'NUMERIC',
					);
				} elseif ( '' !== $max_cost ) {
					$meta_query[] = array(
						'key'     => '_zozo_ticket_price',
						'value'   => (float) $max_cost,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					);
				}
			}

			if ( ! empty( $context['status'] ) ) {
				$meta_query[] = array(
					'key'     => '_zozo_event_status',
					'value'   => $context['status'],
					'compare' => '=',
				);
			}

			if ( ! empty( $context['organizer'] ) ) {
				$args['tax_query'] = array(
					array(
						'taxonomy' => 'zozo_organizer',
						'field'    => 'slug',
						'terms'    => $context['organizer'],
					),
				);
			}

			if ( count( $meta_query ) > 1 ) {
				$args['meta_query'] = $meta_query;
			}

			if ( $window_start || $window_end ) {
				if ( function_exists( 'zozo_eb_apply_occurrence_date_window_query_args' ) ) {
					$args = zozo_eb_apply_occurrence_date_window_query_args(
						$args,
						$window_start,
						$window_end
					);
				}
			} elseif ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
				$args = zozo_eb_upgrade_query_to_next_occurrence( $args, 'upcoming' );
			}

			return $args;
		}

		/**
		 * Render inner grid + pagination HTML (no outer AJAX wrapper).
		 *
		 * @param array  $context     Sanitized filters.
		 * @param int    $paged       Page number.
		 * @param string $paged_param URL query key for pagination links (`ze_paged` / `ze_paged_N`).
		 * @return array{html:string,paged:int,max_pages:int,found:bool}
		 */
		public static function render_inner( array $context, $paged = 1, $paged_param = 'ze_paged' ) {
			$paged       = max( 1, absint( $paged ) );
			$paged_param = sanitize_key( (string) $paged_param );
			if ( '' === $paged_param ) {
				$paged_param = 'ze_paged';
			}
			$args  = self::build_query_args( $context, $paged );
			$query = new WP_Query( $args );

			$ppp         = isset( $args['posts_per_page'] ) ? max( 1, (int) $args['posts_per_page'] ) : 6;
			$found_count = (int) $query->found_posts;
			$max_pages   = max( 1, (int) $query->max_num_pages );

			// Occurrence-ordered queries can report 0 found_posts on out-of-range pages.
			if ( ( $found_count < 1 && $paged > 1 ) || $paged > $max_pages ) {
				wp_reset_postdata();
				$count_query = new WP_Query( self::build_query_args( $context, 1 ) );
				$found_count = (int) $count_query->found_posts;
				$max_pages   = ( $found_count > 0 ) ? max( 1, (int) ceil( $found_count / $ppp ) ) : 1;
				$paged       = min( $paged, $max_pages );
				wp_reset_postdata();
				$args      = self::build_query_args( $context, $paged );
				$query     = new WP_Query( $args );
				$max_pages = max( 1, (int) $query->max_num_pages );
				if ( $found_count > 0 ) {
					$max_pages = max( $max_pages, (int) ceil( $found_count / $ppp ) );
				}
			}

			ob_start();

			if ( $query->have_posts() ) {
				ob_start();
				?>
				<div class="zozo-events-pagination">
					<?php
					$pagination_args = array(
						'total'     => $max_pages,
						'current'   => $paged,
						'prev_text' => '<i class="fa-solid fa-chevron-left"></i>',
						'next_text' => '<i class="fa-solid fa-chevron-right"></i>',
					);
					if ( class_exists( 'Zeventra_EB_Frontend_Ajax' ) ) {
						$pagination_args = Zeventra_EB_Frontend_Ajax::build_paginate_links_args(
							$paged_param,
							$paged,
							$max_pages,
							array(
								'prev_text' => '<i class="fa-solid fa-chevron-left"></i>',
								'next_text' => '<i class="fa-solid fa-chevron-right"></i>',
							)
						);
					}
					$pagination = paginate_links( $pagination_args );
					if ( ! empty( $pagination ) ) {
						echo wp_kses_post( $pagination );
					}
					?>
				</div>
				<?php
				$after_grid = ob_get_clean();

				if ( class_exists( '\Zeventra\Frontend\Templates' ) ) {
					\Zeventra\Frontend\Templates::render_grid_layout(
						$query,
						array(
							'context'           => 'archive',
							'layout'            => 'grid',
							'columns'           => 3,
							'after_grid_markup' => $after_grid,
							'wrapper'           => array(
								'use_columns'          => true,
								'grid_class'           => 'zozo-archive-grid',
								'grid_container_open'  => '<div class="container"><div class="row">',
								'grid_container_close' => '</div></div>',
							),
							'card'              => array(
								'show_image'     => true,
								'show_title'     => true,
								'show_date'      => true,
								'show_time'      => true,
								'show_excerpt'   => true,
								'show_location'  => true,
								'show_readmore'  => true,
								'readmore_label' => __( 'View Event', 'zeventra' ),
								'excerpt_words'  => 20,
							),
						)
					);
				}
				$has_posts = true;
			} else {
				echo '<p>' . esc_html__( 'No events found matching your filters.', 'zeventra' ) . '</p>';
				$has_posts = false;
			}

			wp_reset_postdata();

			return array(
				'html'      => (string) ob_get_clean(),
				'paged'     => $paged,
				'max_pages' => (int) $max_pages,
				'found'     => $has_posts,
			);
		}

		/**
		 * Full shortcode HTML with AJAX wrapper.
		 *
		 * @param array $atts Shortcode attributes (unused currently; reserved).
		 * @return string
		 */
		public static function render_shortcode( $atts = array() ) {
			unset( $atts );

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public filter query args.
			$raw = isset( $_GET ) && is_array( $_GET ) ? $_GET : array();
			// phpcs:enable
			$context = self::sanitize_context( $raw );

			$paged_param = 'ze_paged';
			if ( class_exists( 'Zeventra_EB_Frontend_Ajax' ) ) {
				$paged_param = Zeventra_EB_Frontend_Ajax::allocate_paged_param();
				$paged       = Zeventra_EB_Frontend_Ajax::resolve_paged_from_request( $paged_param );
			} else {
				// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public listing pagination.
				$paged = isset( $_GET['ze_paged'] ) ? max( 1, absint( wp_unslash( $_GET['ze_paged'] ) ) ) : 1;
				// phpcs:enable
			}

			$inner    = self::render_inner( $context, $paged, $paged_param );
			$instance = function_exists( 'wp_unique_id' )
				? wp_unique_id( 'ze-gv-' )
				: uniqid( 'ze-gv-', false );

			if ( class_exists( 'Zeventra_EB_Frontend_Ajax' ) ) {
				Zeventra_EB_Frontend_Ajax::request_script();
			}

			if ( class_exists( '\Zeventra\Assets' ) ) {
				\Zeventra\Assets::get_instance()->request_frontend_assets();
			}

			ob_start();
			?>
			<div
				class="zeventra-ajax-component zozo-view-grid"
				data-ze-component="<?php echo esc_attr( self::COMPONENT_ID ); ?>"
				data-ze-instance="<?php echo esc_attr( $instance ); ?>"
				data-ze-page="<?php echo esc_attr( (string) $inner['paged'] ); ?>"
				data-ze-paged-param="<?php echo esc_attr( $paged_param ); ?>"
				data-ze-context="<?php echo esc_attr( wp_json_encode( $context ) ); ?>"
			>
				<div class="zeventra-ajax-component__body">
					<?php echo $inner['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built via Templates + esc_html empty state. ?>
				</div>
				<div class="zeventra-ajax-component__loading" hidden role="status" aria-live="polite">
					<span class="zeventra-ajax-component__loading-inner">
						<span class="zeventra-ajax-component__spinner" aria-hidden="true"></span>
						<span class="zeventra-ajax-component__loading-text"><?php esc_html_e( 'Loading events…', 'zeventra' ); ?></span>
					</span>
				</div>
				<div class="zeventra-ajax-component__error" hidden role="alert">
					<span class="zeventra-ajax-component__error-message"></span>
					<button type="button" class="zeventra-ajax-component__retry"><?php esc_html_e( 'Retry', 'zeventra' ); ?></button>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		/**
		 * AJAX renderer callback for the shared frontend router.
		 *
		 * @param array $request Router request.
		 * @return array|WP_Error
		 */
		public static function ajax_render( array $request ) {
			$context = array();
			if ( isset( $request['context'] ) && is_array( $request['context'] ) ) {
				$context = self::sanitize_context( $request['context'] );
			}

			$paged       = isset( $request['paged'] ) ? absint( $request['paged'] ) : 1;
			$paged_param = isset( $request['paged_param'] ) ? sanitize_key( (string) $request['paged_param'] ) : 'ze_paged';
			if ( '' === $paged_param || ! preg_match( '/^ze_paged(_\d+)?$/', $paged_param ) ) {
				$paged_param = 'ze_paged';
			}
			$inner = self::render_inner( $context, $paged, $paged_param );

			return array(
				'html'      => $inner['html'],
				'paged'     => $inner['paged'],
				'max_pages' => $inner['max_pages'],
				'pagination'=> array(
					'current' => $inner['paged'],
					'total'   => $inner['max_pages'],
				),
			);
		}
	}
}
