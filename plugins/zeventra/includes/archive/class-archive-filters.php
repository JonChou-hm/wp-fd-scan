<?php
/**
 * Event archive search header and sidebar filters.
 *
 * GET-based filters applied to the existing archive WP_Query.
 * Does not replace Templates::render_archive_events card output.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Archive_Filters' ) ) {

	/**
	 * Parse, apply, and render archive search/filter UI.
	 */
	class Zeventra_EB_Archive_Filters {

		/**
		 * AJAX action name.
		 *
		 * @var string
		 */
		const AJAX_ACTION = 'zeventra_archive_events';

		/**
		 * Nonce action.
		 *
		 * @var string
		 */
		const NONCE_ACTION = 'zeventra_archive_filters';

		/**
		 * Whether hooks were registered.
		 *
		 * @var bool
		 */
		private static $booted = false;

		/**
		 * Time-of-day buckets (start time inclusive ranges, 24h).
		 *
		 * @var array<string,array{label:string,from:string,to:string}>
		 */
		private static $time_buckets = array(
			'morning'   => array(
				'label' => 'Morning',
				'from'  => '05:00:00',
				'to'    => '11:59:59',
			),
			'afternoon' => array(
				'label' => 'Afternoon',
				'from'  => '12:00:00',
				'to'    => '16:59:59',
			),
			'evening'   => array(
				'label' => 'Evening',
				'from'  => '17:00:00',
				'to'    => '23:59:59',
			),
		);

		/**
		 * Register AJAX handlers and archive script enqueue.
		 *
		 * @return void
		 */
		public static function init() {
			if ( self::$booted ) {
				return;
			}
			self::$booted = true;

			add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_fetch_events' ) );
			add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_fetch_events' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 25 );
		}

		/**
		 * Enqueue archive AJAX script on the event archive only.
		 *
		 * @return void
		 */
		public static function enqueue_assets() {
			if ( ! is_post_type_archive( 'zozo_event' ) ) {
				return;
			}

			$ver  = defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0';
			$base = defined( 'ZEVENTRA_PLUGIN_URL' ) ? ZEVENTRA_PLUGIN_URL : '';

			wp_register_script(
				'zeventra-archive-filters',
				$base . 'assets/js/archive-filters.js',
				array(),
				$ver,
				true
			);

			$opts    = get_option( 'zozo_eventcalendar', array() );
			$limit   = is_array( $opts ) ? intval( $opts['zozo_taxonomy_events_limit'] ?? 6 ) : 6;
			$columns = is_array( $opts ) ? intval( $opts['zozo_taxonomy_grid_columns'] ?? 3 ) : 3;

			wp_localize_script(
				'zeventra-archive-filters',
				'zeventraArchive',
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'action'   => self::AJAX_ACTION,
					'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
					'limit'    => max( 1, $limit ),
					'columns'  => max( 1, $columns ),
					'baseUrl'  => self::get_archive_base_url(),
					'i18n'     => array(
						'loading' => __( 'Loading events…', 'zeventra' ),
						'error'   => __( 'Could not update events. Please try again.', 'zeventra' ),
						'retry'   => __( 'Retry', 'zeventra' ),
					),
				)
			);

			wp_enqueue_script( 'zeventra-archive-filters' );
		}

		/**
		 * Build query args and render archive results HTML (shared by template + AJAX).
		 *
		 * @param array $filters Parsed filters.
		 * @param int   $paged   Page number.
		 * @param int   $limit   Posts per page.
		 * @param int   $columns Grid columns.
		 * @return string
		 */
		public static function render_results_html( array $filters, $paged = 1, $limit = 6, $columns = 3 ) {
			$paged   = max( 1, absint( $paged ) );
			$limit   = max( 1, absint( $limit ) );
			$columns = max( 1, absint( $columns ) );
			$layout  = self::get_view_layout( $filters );

			$query_args = array(
				'post_type'      => 'zozo_event',
				'posts_per_page' => $limit,
				'paged'          => $paged,
				'post_status'    => 'publish',
			);
			$query_args = self::apply_to_query_args( $query_args, $filters );

			ob_start();
			\Zeventra\Frontend\Templates::render_archive_events(
				array(
					'context'    => 'archive',
					'layout'     => $layout,
					'columns'    => $columns,
					'query_args' => $query_args,
					'pagination' => true,
				)
			);
			return (string) ob_get_clean();
		}

		/**
		 * AJAX: return filtered archive results HTML.
		 *
		 * @return void
		 */
		public static function ajax_fetch_events() {
			if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Security check failed. Please refresh and try again.', 'zeventra' ),
					),
					403
				);
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
			$source = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in parse_request.
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			$filters = self::parse_request( $source );
			$paged   = isset( $source['paged'] ) ? absint( $source['paged'] ) : 1;
			$paged   = max( 1, $paged );

			$opts    = get_option( 'zozo_eventcalendar', array() );
			$limit   = is_array( $opts ) ? intval( $opts['zozo_taxonomy_events_limit'] ?? 6 ) : 6;
			$columns = is_array( $opts ) ? intval( $opts['zozo_taxonomy_grid_columns'] ?? 3 ) : 3;

			if ( isset( $source['limit'] ) ) {
				$limit = max( 1, absint( $source['limit'] ) );
			}
			if ( isset( $source['columns'] ) ) {
				$columns = max( 1, absint( $source['columns'] ) );
			}

			$html = self::render_results_html( $filters, $paged, $limit, $columns );
			$view = self::get_view_layout( $filters );
			$url  = self::build_archive_url( $filters, null, $paged );

			wp_send_json_success(
				array(
					'html'  => $html,
					'view'  => $view,
					'url'   => $url,
					'paged' => $paged,
				)
			);
		}

		/**
		 * Sanitize a list of absolute integers from a GET array.
		 *
		 * @param mixed $raw Raw GET value.
		 * @return int[]
		 */
		private static function sanitize_id_list( $raw ) {
			if ( ! is_array( $raw ) ) {
				if ( '' === $raw || null === $raw ) {
					return array();
				}
				$raw = array( $raw );
			}
			$ids = array();
			foreach ( $raw as $value ) {
				$id = absint( $value );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
			return array_values( array_unique( $ids ) );
		}

		/**
		 * Parse and sanitize archive filter request parameters.
		 *
		 * Read-only GET; nonce not applicable.
		 *
		 * @param array|null $source Optional source (defaults to $_GET).
		 * @return array<string,mixed>
		 */
		public static function parse_request( $source = null ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( null === $source ) {
				$source = isset( $_GET ) && is_array( $_GET ) ? wp_unslash( $_GET ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			if ( ! is_array( $source ) ) {
				$source = array();
			}

			$s = isset( $source['s'] ) ? sanitize_text_field( (string) $source['s'] ) : '';

			$location = isset( $source['ze_location'] )
				? sanitize_text_field( (string) $source['ze_location'] )
				: '';

			$days = self::sanitize_id_list( isset( $source['ze_day'] ) ? $source['ze_day'] : array() );
			$days = array_values(
				array_filter(
					$days,
					static function ( $d ) {
						return $d >= 1 && $d <= 7;
					}
				)
			);

			$times_raw = isset( $source['ze_time'] ) ? $source['ze_time'] : array();
			if ( ! is_array( $times_raw ) ) {
				$times_raw = '' !== $times_raw ? array( $times_raw ) : array();
			}
			$times = array();
			foreach ( $times_raw as $key ) {
				$key = sanitize_key( (string) $key );
				if ( isset( self::$time_buckets[ $key ] ) ) {
					$times[] = $key;
				}
			}
			$times = array_values( array_unique( $times ) );

			$min = null;
			$max = null;
			if ( isset( $source['ze_min'] ) && '' !== $source['ze_min'] && is_numeric( $source['ze_min'] ) ) {
				$min = (float) $source['ze_min'];
			}
			if ( isset( $source['ze_max'] ) && '' !== $source['ze_max'] && is_numeric( $source['ze_max'] ) ) {
				$max = (float) $source['ze_max'];
			}

			$view = isset( $source['ze_view'] ) ? sanitize_key( (string) $source['ze_view'] ) : 'grid';
			if ( ! in_array( $view, array( 'grid', 'list' ), true ) ) {
				$view = 'grid';
			}

			return array(
				's'        => $s,
				'location' => $location,
				'cat'      => self::sanitize_id_list( isset( $source['ze_cat'] ) ? $source['ze_cat'] : array() ),
				'tag'      => self::sanitize_id_list( isset( $source['ze_tag'] ) ? $source['ze_tag'] : array() ),
				'venue'    => self::sanitize_id_list( isset( $source['ze_venue'] ) ? $source['ze_venue'] : array() ),
				'org'      => self::sanitize_id_list( isset( $source['ze_org'] ) ? $source['ze_org'] : array() ),
				'free'     => ! empty( $source['ze_free'] ),
				'min'      => $min,
				'max'      => $max,
				'day'      => $days,
				'time'     => $times,
				'city'     => isset( $source['ze_city'] ) ? sanitize_text_field( (string) $source['ze_city'] ) : '',
				'state'    => isset( $source['ze_state'] ) ? sanitize_text_field( (string) $source['ze_state'] ) : '',
				'view'     => $view,
			);
		}

		/**
		 * Resolved archive results layout (grid|list). Default grid.
		 *
		 * @param array $filters Parsed filters.
		 * @return string
		 */
		public static function get_view_layout( array $filters ) {
			return ( isset( $filters['view'] ) && 'list' === $filters['view'] ) ? 'list' : 'grid';
		}

		/**
		 * Whether any filter (including search) is active.
		 *
		 * @param array $filters Parsed filters.
		 * @return bool
		 */
		public static function has_active_filters( array $filters ) {
			if ( '' !== $filters['s'] || '' !== $filters['location'] ) {
				return true;
			}
			if ( ! empty( $filters['cat'] ) || ! empty( $filters['tag'] ) || ! empty( $filters['venue'] ) || ! empty( $filters['org'] ) ) {
				return true;
			}
			if ( ! empty( $filters['free'] ) || null !== $filters['min'] || null !== $filters['max'] ) {
				return true;
			}
			if ( ! empty( $filters['day'] ) || ! empty( $filters['time'] ) ) {
				return true;
			}
			if ( '' !== $filters['city'] || '' !== $filters['state'] ) {
				return true;
			}
			return false;
		}

		/**
		 * Find zozo_location term IDs matching a free-text location search.
		 *
		 * @param string $needle Search string.
		 * @return int[]
		 */
		public static function find_location_term_ids_by_text( $needle ) {
			$needle = trim( (string) $needle );
			if ( '' === $needle ) {
				return array();
			}

			$terms = get_terms(
				array(
					'taxonomy'   => 'zozo_location',
					'hide_empty' => false,
					'number'     => 200,
				)
			);

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				return array();
			}

			$needle_l = function_exists( 'mb_strtolower' )
				? mb_strtolower( $needle )
				: strtolower( $needle );
			$ids      = array();

			foreach ( $terms as $term ) {
				$name  = (string) $term->name;
				$city  = (string) get_term_meta( $term->term_id, 'location_city', true );
				$state = (string) get_term_meta( $term->term_id, 'location_state', true );
				$hay   = $name . ' ' . $city . ' ' . $state;
				$hay_l = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
				if ( false !== strpos( $hay_l, $needle_l ) ) {
					$ids[] = (int) $term->term_id;
				}
			}

			return array_values( array_unique( $ids ) );
		}

		/**
		 * Location term IDs matching exact city and/or state term meta.
		 *
		 * @param string $city  City value.
		 * @param string $state State value.
		 * @return int[] Empty means no match when a city/state filter was requested.
		 */
		public static function find_location_term_ids_by_city_state( $city, $state ) {
			$city  = trim( (string) $city );
			$state = trim( (string) $state );
			if ( '' === $city && '' === $state ) {
				return array();
			}

			$terms = get_terms(
				array(
					'taxonomy'   => 'zozo_location',
					'hide_empty' => false,
					'number'     => 500,
				)
			);

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				return array();
			}

			$ids = array();
			foreach ( $terms as $term ) {
				$t_city  = (string) get_term_meta( $term->term_id, 'location_city', true );
				$t_state = (string) get_term_meta( $term->term_id, 'location_state', true );
				if ( '' !== $city && 0 !== strcasecmp( $t_city, $city ) ) {
					continue;
				}
				if ( '' !== $state && 0 !== strcasecmp( $t_state, $state ) ) {
					continue;
				}
				$ids[] = (int) $term->term_id;
			}

			return array_values( array_unique( $ids ) );
		}

		/**
		 * Event IDs whose `_zozo_start_date` falls on selected weekdays (MySQL DAYOFWEEK).
		 *
		 * Limitation: uses series start date meta, not every recurrence occurrence.
		 *
		 * @param int[] $days DAYOFWEEK values 1 (Sunday) … 7 (Saturday).
		 * @return int[]
		 */
		public static function get_event_ids_by_weekdays( array $days ) {
			$days = array_values(
				array_filter(
					array_map( 'absint', $days ),
					static function ( $d ) {
						return $d >= 1 && $d <= 7;
					}
				)
			);
			if ( empty( $days ) ) {
				return array();
			}

			global $wpdb;
			$placeholders = implode( ',', array_fill( 0, count( $days ), '%d' ) );
			$query        = "SELECT DISTINCT pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE p.post_type = 'zozo_event'
				AND p.post_status = 'publish'
				AND pm.meta_key = '_zozo_start_date'
				AND pm.meta_value <> ''
				AND DAYOFWEEK(pm.meta_value) IN ($placeholders)";

			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN list.
			$sql = $wpdb->prepare( $query, ...$days );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Controlled archive filter.
			$ids = $wpdb->get_col( $sql );

			return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		}

		/**
		 * Intersect post__in lists; empty input list is ignored; empty result becomes array(0).
		 *
		 * @param int[]|null $current Current post__in or null.
		 * @param int[]      $next    Next ID set (must be non-empty when filter active).
		 * @return int[]
		 */
		private static function intersect_post_in( $current, array $next ) {
			if ( empty( $next ) ) {
				return array( 0 );
			}
			if ( null === $current || ! is_array( $current ) || empty( $current ) ) {
				return array_values( array_unique( array_map( 'absint', $next ) ) );
			}
			$intersect = array_values( array_intersect( array_map( 'absint', $current ), array_map( 'absint', $next ) ) );
			return ! empty( $intersect ) ? $intersect : array( 0 );
		}

		/**
		 * Apply parsed filters onto WP_Query args.
		 *
		 * @param array $args    Query args.
		 * @param array $filters Parsed filters from parse_request().
		 * @return array
		 */
		public static function apply_to_query_args( array $args, array $filters ) {
			if ( '' !== $filters['s'] ) {
				$args['s'] = $filters['s'];
			}

			$tax_query  = isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ? $args['tax_query'] : array();
			$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
			$post_in    = isset( $args['post__in'] ) && is_array( $args['post__in'] ) ? $args['post__in'] : null;

			$venue_ids = $filters['venue'];

			// City / state → location term IDs.
			if ( '' !== $filters['city'] || '' !== $filters['state'] ) {
				$city_state_ids = self::find_location_term_ids_by_city_state( $filters['city'], $filters['state'] );
				if ( empty( $city_state_ids ) ) {
					$args['post__in'] = array( 0 );
					return $args;
				}
				if ( ! empty( $venue_ids ) ) {
					$venue_ids = array_values( array_intersect( $venue_ids, $city_state_ids ) );
					if ( empty( $venue_ids ) ) {
						$args['post__in'] = array( 0 );
						return $args;
					}
				} else {
					$venue_ids = $city_state_ids;
				}
			}

			// Header location text: matching venues OR free-text meta.
			if ( '' !== $filters['location'] ) {
				$loc_term_ids = self::find_location_term_ids_by_text( $filters['location'] );
				$loc_group    = array( 'relation' => 'OR' );

				if ( ! empty( $loc_term_ids ) ) {
					$loc_group[] = array(
						'taxonomy' => 'zozo_location',
						'field'    => 'term_id',
						'terms'    => $loc_term_ids,
						'operator' => 'IN',
					);
				}

				$loc_group[] = array(
					'key'     => '_zozo_location',
					'value'   => $filters['location'],
					'compare' => 'LIKE',
				);

				// Attach as nested group so AND with other tax filters still works.
				$tax_or_meta_bridge = array(
					'relation' => 'OR',
				);
				if ( count( $loc_group ) > 1 ) {
					// Prefer tax match when terms found; always include meta LIKE via a custom approach:
					// WP_Query cannot OR tax_query with meta_query directly. Resolve to post IDs.
					$resolved = self::resolve_location_text_to_post_ids( $filters['location'], $loc_term_ids );
					$post_in  = self::intersect_post_in( $post_in, $resolved );
				}
				unset( $tax_or_meta_bridge, $loc_group );
			}

			$tax_map = array(
				'cat'   => 'zozo_event_category',
				'tag'   => 'zozo_event_tag',
				'org'   => 'zozo_organizer',
			);
			foreach ( $tax_map as $key => $taxonomy ) {
				if ( ! empty( $filters[ $key ] ) ) {
					$tax_query[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'term_id',
						'terms'    => $filters[ $key ],
						'operator' => 'IN',
					);
				}
			}

			if ( ! empty( $venue_ids ) ) {
				$tax_query[] = array(
					'taxonomy' => 'zozo_location',
					'field'    => 'term_id',
					'terms'    => $venue_ids,
					'operator' => 'IN',
				);
			}

			if ( count( $tax_query ) > 1 && ! isset( $tax_query['relation'] ) ) {
				$tax_query['relation'] = 'AND';
			}

			// Time buckets.
			if ( ! empty( $filters['time'] ) ) {
				$time_group = array( 'relation' => 'OR' );
				foreach ( $filters['time'] as $bucket ) {
					if ( ! isset( self::$time_buckets[ $bucket ] ) ) {
						continue;
					}
					$time_group[] = array(
						'key'     => '_zozo_start_time',
						'value'   => array(
							self::$time_buckets[ $bucket ]['from'],
							self::$time_buckets[ $bucket ]['to'],
						),
						'compare' => 'BETWEEN',
						'type'    => 'TIME',
					);
				}
				if ( count( $time_group ) > 1 ) {
					$meta_query[] = $time_group;
				}
			}

			if ( count( $meta_query ) > 1 && ! isset( $meta_query['relation'] ) ) {
				$meta_query['relation'] = 'AND';
			}

			if ( ! empty( $tax_query ) ) {
				$args['tax_query'] = $tax_query;
			}
			if ( ! empty( $meta_query ) ) {
				$args['meta_query'] = $meta_query;
			}

			// Seed post__in before price/day intersections.
			if ( null !== $post_in ) {
				$args['post__in'] = $post_in;
			}

			// Price / free.
			$filter_price = ( null !== $filters['min'] || null !== $filters['max'] ) && ! $filters['free'];
			if ( $filters['free'] || $filter_price ) {
				if ( function_exists( 'zozo_eb_apply_price_filter_to_query_args' ) ) {
					$args = zozo_eb_apply_price_filter_to_query_args(
						$args,
						(bool) $filters['free'],
						(bool) $filter_price,
						$filters['min'],
						$filters['max']
					);
				}
			}

			// Weekday (intersects any existing post__in from location/price).
			if ( ! empty( $filters['day'] ) ) {
				$day_ids = self::get_event_ids_by_weekdays( $filters['day'] );
				$current = isset( $args['post__in'] ) && is_array( $args['post__in'] ) ? $args['post__in'] : null;
				$args['post__in'] = self::intersect_post_in( $current, $day_ids );
			}

			return $args;
		}

		/**
		 * Resolve location search text to matching event post IDs (tax OR free-text meta).
		 *
		 * @param string $needle       Location search.
		 * @param int[]  $loc_term_ids Matching location term IDs.
		 * @return int[]
		 */
		public static function resolve_location_text_to_post_ids( $needle, array $loc_term_ids = array() ) {
			$ids = array();

			if ( ! empty( $loc_term_ids ) ) {
				$q = new WP_Query(
					array(
						'post_type'              => 'zozo_event',
						'post_status'            => 'publish',
						'posts_per_page'         => 500,
						'fields'                 => 'ids',
						'no_found_rows'          => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						'tax_query'              => array(
							array(
								'taxonomy' => 'zozo_location',
								'field'    => 'term_id',
								'terms'    => $loc_term_ids,
							),
						),
					)
				);
				$ids = array_merge( $ids, array_map( 'absint', $q->posts ) );
			}

			$needle = trim( (string) $needle );
			if ( '' !== $needle ) {
				$q2 = new WP_Query(
					array(
						'post_type'              => 'zozo_event',
						'post_status'            => 'publish',
						'posts_per_page'         => 500,
						'fields'                 => 'ids',
						'no_found_rows'          => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'meta_query'             => array(
							array(
								'key'     => '_zozo_location',
								'value'   => $needle,
								'compare' => 'LIKE',
							),
						),
					)
				);
				$ids = array_merge( $ids, array_map( 'absint', $q2->posts ) );
			}

			$ids = array_values( array_unique( array_filter( $ids ) ) );
			return ! empty( $ids ) ? $ids : array( 0 );
		}

		/**
		 * Collect filter choice lists for the sidebar.
		 *
		 * @return array<string,mixed>
		 */
		public static function get_filter_choices() {
			$taxonomies = array(
				'cat'   => 'zozo_event_category',
				'tag'   => 'zozo_event_tag',
				'venue' => 'zozo_location',
				'org'   => 'zozo_organizer',
			);

			$out = array(
				'cat'   => array(),
				'tag'   => array(),
				'venue' => array(),
				'org'   => array(),
				'city'  => array(),
				'state' => array(),
				'day'   => array(
					1 => __( 'Sunday', 'zeventra' ),
					2 => __( 'Monday', 'zeventra' ),
					3 => __( 'Tuesday', 'zeventra' ),
					4 => __( 'Wednesday', 'zeventra' ),
					5 => __( 'Thursday', 'zeventra' ),
					6 => __( 'Friday', 'zeventra' ),
					7 => __( 'Saturday', 'zeventra' ),
				),
				'time'  => array(
					'morning'   => __( 'Morning', 'zeventra' ),
					'afternoon' => __( 'Afternoon', 'zeventra' ),
					'evening'   => __( 'Evening', 'zeventra' ),
				),
			);

			foreach ( $taxonomies as $key => $taxonomy ) {
				if ( ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => true,
						'number'     => 200,
						'orderby'    => 'name',
						'order'      => 'ASC',
					)
				);
				if ( is_wp_error( $terms ) || empty( $terms ) ) {
					continue;
				}
				foreach ( $terms as $term ) {
					$out[ $key ][] = array(
						'id'   => (int) $term->term_id,
						'name' => (string) $term->name,
					);
				}
			}

			if ( ! empty( $out['venue'] ) ) {
				$cities  = array();
				$states  = array();
				foreach ( $out['venue'] as $venue ) {
					$tid   = (int) $venue['id'];
					$city  = trim( (string) get_term_meta( $tid, 'location_city', true ) );
					$state = trim( (string) get_term_meta( $tid, 'location_state', true ) );
					if ( '' !== $city ) {
						$cities[ $city ] = $city;
					}
					if ( '' !== $state ) {
						$states[ $state ] = $state;
					}
				}
				natcasesort( $cities );
				natcasesort( $states );
				$out['city']  = array_values( $cities );
				$out['state'] = array_values( $states );
			}

			return $out;
		}

		/**
		 * Archive base URL (no query args).
		 *
		 * @return string
		 */
		public static function get_archive_base_url() {
			$url = get_post_type_archive_link( 'zozo_event' );
			return $url ? $url : home_url( '/' );
		}

		/**
		 * Convert parsed filters to GET query args (excluding empty).
		 *
		 * @param array $filters Parsed filters.
		 * @return array<string,mixed>
		 */
		public static function filters_to_query_args( array $filters ) {
			$args = array();
			if ( ! empty( $filters['s'] ) ) {
				$args['s'] = $filters['s'];
			}
			if ( ! empty( $filters['location'] ) ) {
				$args['ze_location'] = $filters['location'];
			}
			$map = array(
				'cat'   => 'ze_cat',
				'tag'   => 'ze_tag',
				'venue' => 'ze_venue',
				'org'   => 'ze_org',
				'day'   => 'ze_day',
				'time'  => 'ze_time',
			);
			foreach ( $map as $key => $name ) {
				if ( ! empty( $filters[ $key ] ) && is_array( $filters[ $key ] ) ) {
					$args[ $name ] = array_values( $filters[ $key ] );
				}
			}
			if ( ! empty( $filters['free'] ) ) {
				$args['ze_free'] = '1';
			}
			if ( null !== $filters['min'] ) {
				$args['ze_min'] = $filters['min'];
			}
			if ( null !== $filters['max'] ) {
				$args['ze_max'] = $filters['max'];
			}
			if ( '' !== $filters['city'] ) {
				$args['ze_city'] = $filters['city'];
			}
			if ( '' !== $filters['state'] ) {
				$args['ze_state'] = $filters['state'];
			}
			if ( ! empty( $filters['view'] ) && 'list' === $filters['view'] ) {
				$args['ze_view'] = 'list';
			}
			return $args;
		}

		/**
		 * Build archive URL with filters; optionally override view and page.
		 *
		 * Uses plugin-specific `ze_paged` (never WordPress `paged` / `/page/N/`).
		 *
		 * @param array       $filters Parsed filters.
		 * @param string|null $view    Optional view override (grid|list).
		 * @param int|null    $paged   Optional page number (included when > 1).
		 * @return string
		 */
		public static function build_archive_url( array $filters, $view = null, $paged = null ) {
			$copy = $filters;
			if ( null !== $view ) {
				$copy['view'] = ( 'list' === $view ) ? 'list' : 'grid';
			}
			$args  = self::filters_to_query_args( $copy );
			$paged = null !== $paged ? absint( $paged ) : 0;
			if ( $paged > 1 ) {
				$args['ze_paged'] = $paged;
			}
			// Ensure WP pagination args never leak into the archive URL.
			unset( $args['paged'], $args['page'] );
			return add_query_arg( $args, self::get_archive_base_url() );
		}

		/**
		 * Current archive page from the Zeventra URL param.
		 *
		 * Does not read WordPress main-query `paged` / `page` — those trigger
		 * canonical redirects to /page/N/ and are not used for archive AJAX.
		 *
		 * @return int
		 */
		public static function get_current_paged() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only page param.
			if ( isset( $_GET['ze_paged'] ) && '' !== $_GET['ze_paged'] ) {
				$paged = absint( wp_unslash( $_GET['ze_paged'] ) );
				if ( $paged > 0 ) {
					return $paged;
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return 1;
		}

		/**
		 * Clear filters URL — preserves the selected view.
		 *
		 * @param array $filters Parsed filters.
		 * @return string
		 */
		public static function get_clear_url( array $filters = array() ) {
			$base = self::get_archive_base_url();
			if ( ! empty( $filters['view'] ) && 'list' === $filters['view'] ) {
				return add_query_arg( 'ze_view', 'list', $base );
			}
			return $base;
		}

		/**
		 * Render Grid / List view toggle.
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		public static function render_view_toggle( array $filters ) {
			$view     = self::get_view_layout( $filters );
			$paged    = self::get_current_paged();
			$grid_url = self::build_archive_url( $filters, 'grid', $paged );
			$list_url = self::build_archive_url( $filters, 'list', $paged );
			$grid_on  = ( 'grid' === $view );
			$list_on  = ( 'list' === $view );
			?>
			<div class="zozo-archive-view-toggle" role="group" aria-label="<?php esc_attr_e( 'Event layout', 'zeventra' ); ?>">
				<a
					href="<?php echo esc_url( $grid_url ); ?>"
					class="zozo-archive-view-toggle__btn<?php echo $grid_on ? ' is-active' : ''; ?>"
					data-ze-view="grid"
					aria-label="<?php esc_attr_e( 'Grid view', 'zeventra' ); ?>"
					aria-pressed="<?php echo $grid_on ? 'true' : 'false'; ?>"
					<?php echo $grid_on ? 'aria-current="true"' : ''; ?>
				>
					<span class="zozo-archive-view-toggle__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
							<rect x="1" y="1" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.5"/>
							<rect x="10" y="1" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.5"/>
							<rect x="1" y="10" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.5"/>
							<rect x="10" y="10" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.5"/>
						</svg>
					</span>
				</a>
				<a
					href="<?php echo esc_url( $list_url ); ?>"
					class="zozo-archive-view-toggle__btn<?php echo $list_on ? ' is-active' : ''; ?>"
					data-ze-view="list"
					aria-label="<?php esc_attr_e( 'List view', 'zeventra' ); ?>"
					aria-pressed="<?php echo $list_on ? 'true' : 'false'; ?>"
					<?php echo $list_on ? 'aria-current="true"' : ''; ?>
				>
					<span class="zozo-archive-view-toggle__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
							<rect x="1" y="2" width="4" height="4" rx="0.5" stroke="currentColor" stroke-width="1.5"></rect>
							<path d="M8 3H17" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path>
							<path d="M8 5.5H14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path>
							<rect x="1" y="10" width="4" height="4" rx="0.5" stroke="currentColor" stroke-width="1.5"></rect>
							<path d="M8 11H17" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path>
							<path d="M8 13.5H14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path>
						</svg>
					</span>
				</a>
			</div>
			<?php
		}

		/**
		 * Render search header form (GET).
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		public static function render_search_header( array $filters ) {
			$action = self::get_archive_base_url();
			?>
			<form class="zozo-archive-search" method="get" action="<?php echo esc_url( $action ); ?>" role="search">
				<div class="zozo-archive-search__inner">
					<div class="zozo-archive-search__field">
						<label class="zozo-archive-search__label" for="zeventra-archive-search-s">
							<?php esc_html_e( 'Search for events', 'zeventra' ); ?>
						</label>
						<input
							type="search"
							id="zeventra-archive-search-s"
							name="s"
							class="zozo-archive-search__input"
							value="<?php echo esc_attr( $filters['s'] ); ?>"
							placeholder="<?php esc_attr_e( 'Search for events', 'zeventra' ); ?>"
						/>
					</div>
					<div class="zozo-archive-search__field">
						<label class="zozo-archive-search__label" for="zeventra-archive-search-location">
							<?php esc_html_e( 'In a location', 'zeventra' ); ?>
						</label>
						<input
							type="text"
							id="zeventra-archive-search-location"
							name="ze_location"
							class="zozo-archive-search__input"
							value="<?php echo esc_attr( $filters['location'] ); ?>"
							placeholder="<?php esc_attr_e( 'In a location', 'zeventra' ); ?>"
							autocomplete="off"
						/>
					</div>
					<div class="zozo-archive-search__actions">
						<button type="submit" class="zozo-archive-search__submit">
							<?php esc_html_e( 'Find Events', 'zeventra' ); ?>
						</button>
						<?php self::render_view_toggle( $filters ); ?>
					</div>
				</div>
				<?php self::render_hidden_sidebar_fields( $filters ); ?>
			</form>
			<?php
		}

		/**
		 * Persist view selection across form submits.
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		private static function render_hidden_view_field( array $filters ) {
			if ( ! empty( $filters['view'] ) && 'list' === $filters['view'] ) {
				echo '<input type="hidden" name="ze_view" value="list" />';
			}
		}

		/**
		 * Preserve sidebar filters when submitting the header form.
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		private static function render_hidden_sidebar_fields( array $filters ) {
			$map = array(
				'cat'   => 'ze_cat',
				'tag'   => 'ze_tag',
				'venue' => 'ze_venue',
				'org'   => 'ze_org',
				'day'   => 'ze_day',
				'time'  => 'ze_time',
			);
			foreach ( $map as $key => $name ) {
				if ( empty( $filters[ $key ] ) || ! is_array( $filters[ $key ] ) ) {
					continue;
				}
				foreach ( $filters[ $key ] as $value ) {
					printf(
						'<input type="hidden" name="%1$s[]" value="%2$s" />',
						esc_attr( $name ),
						esc_attr( (string) $value )
					);
				}
			}
			if ( ! empty( $filters['free'] ) ) {
				echo '<input type="hidden" name="ze_free" value="1" />';
			}
			if ( null !== $filters['min'] ) {
				printf( '<input type="hidden" name="ze_min" value="%s" />', esc_attr( (string) $filters['min'] ) );
			}
			if ( null !== $filters['max'] ) {
				printf( '<input type="hidden" name="ze_max" value="%s" />', esc_attr( (string) $filters['max'] ) );
			}
			if ( '' !== $filters['city'] ) {
				printf( '<input type="hidden" name="ze_city" value="%s" />', esc_attr( $filters['city'] ) );
			}
			if ( '' !== $filters['state'] ) {
				printf( '<input type="hidden" name="ze_state" value="%s" />', esc_attr( $filters['state'] ) );
			}
			self::render_hidden_view_field( $filters );
		}

		/**
		 * Preserve header search when submitting the sidebar form.
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		private static function render_hidden_header_fields( array $filters ) {
			if ( '' !== $filters['s'] ) {
				printf( '<input type="hidden" name="s" value="%s" />', esc_attr( $filters['s'] ) );
			}
			if ( '' !== $filters['location'] ) {
				printf( '<input type="hidden" name="ze_location" value="%s" />', esc_attr( $filters['location'] ) );
			}
			self::render_hidden_view_field( $filters );
		}

		/**
		 * Render one checkbox filter group inside a details element.
		 *
		 * @param string               $title   Group title.
		 * @param string               $name    Input name (with []).
		 * @param array<int,array|string> $choices Choices.
		 * @param array                $selected Selected values.
		 * @param string               $id_prefix Unique id prefix.
		 * @param bool                 $open    Whether details is open.
		 * @return void
		 */
		private static function render_checkbox_group( $title, $name, array $choices, array $selected, $id_prefix, $open = false ) {
			if ( empty( $choices ) ) {
				return;
			}
			$selected_map = array_fill_keys( array_map( 'strval', $selected ), true );
			?>
			<details class="zozo-archive-filter-group" <?php echo $open ? 'open' : ''; ?>>
				<summary class="zozo-archive-filter-group__summary"><?php echo esc_html( $title ); ?></summary>
				<div class="zozo-archive-filter-group__body">
					<ul class="zozo-archive-filter-group__list">
						<?php
						foreach ( $choices as $choice ) {
							if ( is_array( $choice ) ) {
								$value = (string) $choice['id'];
								$label = (string) $choice['name'];
							} else {
								$value = (string) $choice;
								$label = (string) $choice;
							}
							$input_id = $id_prefix . '-' . sanitize_html_class( $value );
							$checked  = isset( $selected_map[ $value ] );
							?>
							<li>
								<label class="zozo-archive-filter-option" for="<?php echo esc_attr( $input_id ); ?>">
									<input
										type="checkbox"
										id="<?php echo esc_attr( $input_id ); ?>"
										name="<?php echo esc_attr( $name ); ?>"
										value="<?php echo esc_attr( $value ); ?>"
										<?php checked( $checked ); ?>
									/>
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							</li>
							<?php
						}
						?>
					</ul>
				</div>
			</details>
			<?php
		}

		/**
		 * Render day checkboxes from keyed label map.
		 *
		 * @param array $filters Parsed filters.
		 * @param array $choices Day map.
		 * @return void
		 */
		private static function render_day_group( array $filters, array $choices ) {
			if ( empty( $choices ) ) {
				return;
			}
			$selected = array_map( 'strval', $filters['day'] );
			$selected_map = array_fill_keys( $selected, true );
			?>
			<details class="zozo-archive-filter-group" <?php echo ! empty( $filters['day'] ) ? 'open' : ''; ?>>
				<summary class="zozo-archive-filter-group__summary"><?php esc_html_e( 'Day', 'zeventra' ); ?></summary>
				<div class="zozo-archive-filter-group__body">
					<ul class="zozo-archive-filter-group__list">
						<?php foreach ( $choices as $value => $label ) : ?>
							<?php
							$input_id = 'ze-day-' . absint( $value );
							$checked  = isset( $selected_map[ (string) $value ] );
							?>
							<li>
								<label class="zozo-archive-filter-option" for="<?php echo esc_attr( $input_id ); ?>">
									<input type="checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="ze_day[]" value="<?php echo esc_attr( (string) $value ); ?>" <?php checked( $checked ); ?> />
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</details>
			<?php
		}

		/**
		 * Render time bucket checkboxes.
		 *
		 * @param array $filters Parsed filters.
		 * @param array $choices Time labels.
		 * @return void
		 */
		private static function render_time_group( array $filters, array $choices ) {
			if ( empty( $choices ) ) {
				return;
			}
			$selected_map = array_fill_keys( $filters['time'], true );
			?>
			<details class="zozo-archive-filter-group" <?php echo ! empty( $filters['time'] ) ? 'open' : ''; ?>>
				<summary class="zozo-archive-filter-group__summary"><?php esc_html_e( 'Time', 'zeventra' ); ?></summary>
				<div class="zozo-archive-filter-group__body">
					<ul class="zozo-archive-filter-group__list">
						<?php foreach ( $choices as $value => $label ) : ?>
							<?php
							$input_id = 'ze-time-' . sanitize_html_class( $value );
							$checked  = isset( $selected_map[ $value ] );
							?>
							<li>
								<label class="zozo-archive-filter-option" for="<?php echo esc_attr( $input_id ); ?>">
									<input type="checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="ze_time[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $checked ); ?> />
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</details>
			<?php
		}

		/**
		 * Render cost / price filter group.
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		private static function render_cost_group( array $filters ) {
			$open = ! empty( $filters['free'] ) || null !== $filters['min'] || null !== $filters['max'];
			?>
			<details class="zozo-archive-filter-group" <?php echo $open ? 'open' : ''; ?>>
				<summary class="zozo-archive-filter-group__summary"><?php esc_html_e( 'Cost / Price', 'zeventra' ); ?></summary>
				<div class="zozo-archive-filter-group__body">
					<label class="zozo-archive-filter-option" for="ze-free">
						<input type="checkbox" id="ze-free" name="ze_free" value="1" <?php checked( ! empty( $filters['free'] ) ); ?> />
						<span><?php esc_html_e( 'Free', 'zeventra' ); ?></span>
					</label>
					<div class="zozo-archive-filter-price">
						<label class="screen-reader-text" for="ze-min"><?php esc_html_e( 'Minimum price', 'zeventra' ); ?></label>
						<input type="number" id="ze-min" name="ze_min" class="zozo-archive-filter-price__input" min="0" step="0.01" value="<?php echo null !== $filters['min'] ? esc_attr( (string) $filters['min'] ) : ''; ?>" placeholder="<?php esc_attr_e( 'Min', 'zeventra' ); ?>" />
						<span class="zozo-archive-filter-price__sep" aria-hidden="true">–</span>
						<label class="screen-reader-text" for="ze-max"><?php esc_html_e( 'Maximum price', 'zeventra' ); ?></label>
						<input type="number" id="ze-max" name="ze_max" class="zozo-archive-filter-price__input" min="0" step="0.01" value="<?php echo null !== $filters['max'] ? esc_attr( (string) $filters['max'] ) : ''; ?>" placeholder="<?php esc_attr_e( 'Max', 'zeventra' ); ?>" />
					</div>
				</div>
			</details>
			<?php
		}

		/**
		 * Render city/state select groups.
		 *
		 * @param array $filters Parsed filters.
		 * @param array $choices Filter choices.
		 * @return void
		 */
		private static function render_city_state_groups( array $filters, array $choices ) {
			if ( ! empty( $choices['city'] ) ) {
				?>
				<details class="zozo-archive-filter-group" <?php echo '' !== $filters['city'] ? 'open' : ''; ?>>
					<summary class="zozo-archive-filter-group__summary"><?php esc_html_e( 'City', 'zeventra' ); ?></summary>
					<div class="zozo-archive-filter-group__body">
						<label class="screen-reader-text" for="ze-city"><?php esc_html_e( 'City', 'zeventra' ); ?></label>
						<select id="ze-city" name="ze_city" class="zozo-archive-filter-select">
							<option value=""><?php esc_html_e( 'Any city', 'zeventra' ); ?></option>
							<?php foreach ( $choices['city'] as $city ) : ?>
								<option value="<?php echo esc_attr( $city ); ?>" <?php selected( $filters['city'], $city ); ?>><?php echo esc_html( $city ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</details>
				<?php
			}

			if ( ! empty( $choices['state'] ) ) {
				?>
				<details class="zozo-archive-filter-group" <?php echo '' !== $filters['state'] ? 'open' : ''; ?>>
					<summary class="zozo-archive-filter-group__summary"><?php esc_html_e( 'State / Province', 'zeventra' ); ?></summary>
					<div class="zozo-archive-filter-group__body">
						<label class="screen-reader-text" for="ze-state"><?php esc_html_e( 'State / Province', 'zeventra' ); ?></label>
						<select id="ze-state" name="ze_state" class="zozo-archive-filter-select">
							<option value=""><?php esc_html_e( 'Any state', 'zeventra' ); ?></option>
							<?php foreach ( $choices['state'] as $state ) : ?>
								<option value="<?php echo esc_attr( $state ); ?>" <?php selected( $filters['state'], $state ); ?>><?php echo esc_html( $state ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</details>
				<?php
			}
		}

		/**
		 * Render filter sidebar form.
		 *
		 * @param array $filters Parsed filters.
		 * @return void
		 */
		public static function render_sidebar( array $filters ) {
			$choices = self::get_filter_choices();
			$action  = self::get_archive_base_url();
			$active  = self::has_active_filters( $filters );
			?>
			<aside class="zozo-archive-filters" aria-label="<?php esc_attr_e( 'Event filters', 'zeventra' ); ?>">
				<form class="zozo-archive-filters__form" method="get" action="<?php echo esc_url( $action ); ?>">
					<div class="zozo-archive-filters__header">
						<h2 class="zozo-archive-filters__title"><?php esc_html_e( 'Filters', 'zeventra' ); ?></h2>
						<?php if ( $active ) : ?>
							<a class="zozo-archive-filters__clear" href="<?php echo esc_url( self::get_clear_url( $filters ) ); ?>">
								<?php esc_html_e( 'Clear filters', 'zeventra' ); ?>
							</a>
						<?php endif; ?>
					</div>

					<?php self::render_hidden_header_fields( $filters ); ?>

					<?php
					self::render_checkbox_group(
						__( 'Event Category', 'zeventra' ),
						'ze_cat[]',
						$choices['cat'],
						$filters['cat'],
						'ze-cat',
						! empty( $filters['cat'] )
					);
					self::render_cost_group( $filters );
					self::render_checkbox_group(
						__( 'Tags', 'zeventra' ),
						'ze_tag[]',
						$choices['tag'],
						$filters['tag'],
						'ze-tag',
						! empty( $filters['tag'] )
					);
					self::render_checkbox_group(
						__( 'Venues', 'zeventra' ),
						'ze_venue[]',
						$choices['venue'],
						$filters['venue'],
						'ze-venue',
						! empty( $filters['venue'] )
					);
					self::render_checkbox_group(
						__( 'Organizers', 'zeventra' ),
						'ze_org[]',
						$choices['org'],
						$filters['org'],
						'ze-org',
						! empty( $filters['org'] )
					);
					self::render_day_group( $filters, $choices['day'] );
					self::render_time_group( $filters, $choices['time'] );
					self::render_city_state_groups( $filters, $choices );
					?>

					<button type="submit" class="zozo-archive-filters__apply">
						<?php esc_html_e( 'Apply filters', 'zeventra' ); ?>
					</button>
				</form>
			</aside>
			<?php
		}
	}
}
