<?php
/**
 * Multi-event Map View — shared data builder and renderer.
 *
 * Shortcode: [zozo_events_map]
 * Also used by the Elementor Events Map widget.
 *
 * Map engine: Google Maps JavaScript API (browser key from plugin option
 * `google_maps_api_key`). Events without a valid saved zozo_location
 * coordinate pair are excluded. Free-text _zozo_location is never geocoded
 * and never creates terms.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Events_Map' ) ) {

	/**
	 * Shared Multi-event Map View renderer.
	 */
	class Zeventra_EB_Events_Map {

		const DEFAULT_LIMIT  = 50;
		const MAX_LIMIT      = 100;
		const DEFAULT_HEIGHT = 480;
		const MIN_HEIGHT     = 200;
		const MAX_HEIGHT     = 1200;

		/**
		 * Instance counter for unique container IDs.
		 *
		 * @var int
		 */
		private static $instance_count = 0;

		/**
		 * Whether frontend assets were registered this request.
		 *
		 * @var bool
		 */
		private static $assets_registered = false;

		/**
		 * Bootstrap shortcode + asset registration.
		 */
		public function __construct() {
			add_shortcode( 'zozo_events_map', array( $this, 'shortcode' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 15 );
			add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'register_assets' ) );
			add_action( 'elementor/frontend/after_register_styles', array( __CLASS__, 'register_assets' ) );
		}

		/**
		 * Sanitized Google Maps browser API key from plugin options.
		 *
		 * @return string Empty when unset.
		 */
		public static function get_api_key() {
			// Read option directly (avoid Helper static cache) so admin updates apply same request.
			$opts = get_option( 'zozo_eventcalendar', array() );
			$key  = ( is_array( $opts ) && isset( $opts['google_maps_api_key'] ) )
				? (string) $opts['google_maps_api_key']
				: '';
			$key = sanitize_text_field( $key );
			// Browser Maps keys are typically alphanumeric with limited punctuation.
			$key = preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );
			return is_string( $key ) ? $key : '';
		}

		/**
		 * Register map CSS/JS handles (not enqueued globally).
		 * Google Maps JS is loaded once from events-map.js when a key is present.
		 *
		 * @return void
		 */
		public static function register_assets() {
			if ( self::$assets_registered ) {
				return;
			}
			self::$assets_registered = true;

			$ver  = defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0';
			$base = defined( 'ZEVENTRA_PLUGIN_URL' ) ? ZEVENTRA_PLUGIN_URL : '';

			wp_register_style(
				'zeventra-events-map',
				$base . 'assets/css/events-map.css',
				array(),
				$ver
			);
			wp_register_script(
				'zeventra-events-map',
				$base . 'assets/js/events-map.js',
				array(),
				$ver,
				true
			);
		}

		/**
		 * Enqueue map assets for a frontend render.
		 *
		 * @return void
		 */
		public static function enqueue_assets() {
			self::register_assets();
			wp_enqueue_style( 'zeventra-events-map' );
			wp_enqueue_script( 'zeventra-events-map' );

			$api_key = self::get_api_key();
			wp_localize_script(
				'zeventra-events-map',
				'zeventraEventsMap',
				array(
					'hasKey' => ( '' !== $api_key ),
					'apiKey' => $api_key,
					'i18n'   => array(
						'viewEvent'  => __( 'View event', 'zeventra' ),
						'events'     => __( 'Events', 'zeventra' ),
						'missingKey' => __( 'Google Maps API key is not configured. Add it under Zeventra → General Settings. The event list remains available.', 'zeventra' ),
						'loadError'  => __( 'Google Maps could not be loaded. Check the API key, Maps JavaScript API enablement, and billing. The event list remains available.', 'zeventra' ),
						'previous'   => __( 'Previous event', 'zeventra' ),
						'next'       => __( 'Next event', 'zeventra' ),
						/* translators: 1: current event index, 2: total events at venue */
						'position'   => __( '%1$d of %2$d', 'zeventra' ),
					),
				)
			);
		}

		/**
		 * Shortcode callback.
		 *
		 * @param array|string $atts Attributes.
		 * @return string
		 */
		public function shortcode( $atts ) {
			$atts = is_array( $atts ) ? $atts : array();
			return self::render( $atts );
		}

		/**
		 * Clamp a raw height to 200–1200, or return $fallback when unset/invalid.
		 *
		 * @param mixed $raw      Raw height value.
		 * @param int   $fallback Fallback when empty/non-numeric/zero.
		 * @return int
		 */
		public static function sanitize_height_px( $raw, $fallback = self::DEFAULT_HEIGHT ) {
			$fallback = (int) $fallback;
			if ( $fallback < self::MIN_HEIGHT ) {
				$fallback = self::MIN_HEIGHT;
			} elseif ( $fallback > self::MAX_HEIGHT ) {
				$fallback = self::MAX_HEIGHT;
			}

			if ( null === $raw || '' === $raw || false === $raw ) {
				return $fallback;
			}

			$h = is_numeric( $raw )
				? (int) $raw
				: (int) preg_replace( '/[^0-9]/', '', (string) $raw );

			if ( $h < 1 ) {
				return $fallback;
			}
			if ( $h < self::MIN_HEIGHT ) {
				return self::MIN_HEIGHT;
			}
			if ( $h > self::MAX_HEIGHT ) {
				return self::MAX_HEIGHT;
			}

			return $h;
		}

		/**
		 * Sanitize supported map arguments (shortcode + Elementor).
		 *
		 * Height keys:
		 * - `height` — desktop / shortcode (default 480).
		 * - `height_tablet` / `height_mobile` — optional; unset or invalid → desktop.
		 *
		 * @param array $raw Raw attributes.
		 * @return array
		 */
		public static function sanitize_args( $raw ) {
			$raw = is_array( $raw ) ? $raw : array();

			$limit = isset( $raw['limit'] ) ? absint( $raw['limit'] ) : self::DEFAULT_LIMIT;
			if ( $limit < 1 ) {
				$limit = self::DEFAULT_LIMIT;
			}
			if ( $limit > self::MAX_LIMIT ) {
				$limit = self::MAX_LIMIT;
			}

			$mode = isset( $raw['mode'] ) ? sanitize_key( (string) $raw['mode'] ) : 'upcoming';
			if ( ! in_array( $mode, array( 'upcoming', 'all', 'past' ), true ) ) {
				$mode = 'upcoming';
			}

			$show_list = 1;
			if ( isset( $raw['show_list'] ) ) {
				$v = $raw['show_list'];
				if ( is_bool( $v ) ) {
					$show_list = $v ? 1 : 0;
				} else {
					$v = strtolower( trim( (string) $v ) );
					$show_list = in_array( $v, array( '0', 'false', 'no', 'off' ), true ) ? 0 : 1;
				}
			}

			$height = self::sanitize_height_px(
				isset( $raw['height'] ) ? $raw['height'] : self::DEFAULT_HEIGHT,
				self::DEFAULT_HEIGHT
			);

			// Breakpoint-specific heights fall back to desktop when omitted/invalid.
			$height_tablet = self::sanitize_height_px(
				isset( $raw['height_tablet'] ) ? $raw['height_tablet'] : '',
				$height
			);
			$height_mobile = self::sanitize_height_px(
				isset( $raw['height_mobile'] ) ? $raw['height_mobile'] : '',
				$height
			);

			$empty_text = isset( $raw['empty_text'] )
				? sanitize_text_field( (string) $raw['empty_text'] )
				: '';

			return array(
				'limit'         => $limit,
				'mode'          => $mode,
				'category'      => isset( $raw['category'] ) ? (string) $raw['category'] : '',
				'location'      => isset( $raw['location'] ) ? (string) $raw['location'] : '',
				'height'        => $height,
				'height_tablet' => $height_tablet,
				'height_mobile' => $height_mobile,
				'show_list'     => $show_list,
				'empty_text'    => $empty_text,
			);
		}

		/**
		 * Parse comma-separated term IDs or slugs into term IDs.
		 *
		 * @param string $raw      Raw list.
		 * @param string $taxonomy Taxonomy.
		 * @return int[]
		 */
		public static function parse_term_ids( $raw, $taxonomy ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw ) {
				return array();
			}

			$parts = preg_split( '/\s*,\s*/', $raw );
			$ids   = array();

			foreach ( $parts as $part ) {
				$part = trim( (string) $part );
				if ( '' === $part ) {
					continue;
				}
				if ( ctype_digit( $part ) ) {
					$term = get_term( (int) $part, $taxonomy );
					if ( $term && ! is_wp_error( $term ) ) {
						$ids[] = (int) $term->term_id;
					}
					continue;
				}
				$slug = sanitize_title( $part );
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$ids[] = (int) $term->term_id;
				}
			}

			return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		}

		/**
		 * Build venue-grouped markers for the given args.
		 *
		 * Deterministic location rule when an event has multiple zozo_location
		 * terms: sort terms by term_id ascending and use the first with valid
		 * coordinates via zozo_eb_get_valid_map_coordinates().
		 *
		 * @param array $raw_args Raw or sanitized args.
		 * @return array{markers:array,args:array,queried:int,excluded:int}
		 */
		public static function build_markers( $raw_args = array() ) {
			$args = self::sanitize_args( $raw_args );

			$query_args = array(
				'post_type'           => 'zozo_event',
				'post_status'         => 'publish',
				'posts_per_page'      => $args['limit'],
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			);

			if ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
				$query_args = zozo_eb_upgrade_query_to_next_occurrence( $query_args, $args['mode'] );
			} elseif ( function_exists( 'zozo_eb_apply_occurrence_query_args' ) ) {
				$query_args = zozo_eb_apply_occurrence_query_args( $query_args, $args['mode'] );
			}

			$tax_query = array();

			// Explicit filters that resolve to zero terms must yield an empty map
			// (do not silently drop the filter and return unfiltered events).
			if ( '' !== trim( $args['category'] ) ) {
				$cat_ids = self::parse_term_ids( $args['category'], 'zozo_event_category' );
				if ( empty( $cat_ids ) ) {
					return array(
						'markers'  => array(),
						'args'     => $args,
						'queried'  => 0,
						'excluded' => 0,
					);
				}
				$tax_query[] = array(
					'taxonomy' => 'zozo_event_category',
					'field'    => 'term_id',
					'terms'    => $cat_ids,
				);
			}
			if ( '' !== trim( $args['location'] ) ) {
				$loc_ids = self::parse_term_ids( $args['location'], 'zozo_location' );
				if ( empty( $loc_ids ) ) {
					return array(
						'markers'  => array(),
						'args'     => $args,
						'queried'  => 0,
						'excluded' => 0,
					);
				}
				$tax_query[] = array(
					'taxonomy' => 'zozo_location',
					'field'    => 'term_id',
					'terms'    => $loc_ids,
				);
			}
			if ( count( $tax_query ) > 1 ) {
				$tax_query['relation'] = 'AND';
			}
			if ( ! empty( $tax_query ) ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Bounded term filters for map widget.
				$query_args['tax_query'] = $tax_query;
			}

			$query = new WP_Query( $query_args );
			$posts = ( ! is_wp_error( $query ) && ! empty( $query->posts ) ) ? $query->posts : array();

			$queried  = count( $posts );
			$excluded = 0;
			$by_term  = array();

			$term_ids_for_cache = array();
			$event_term_map    = array();

			foreach ( $posts as $post ) {
				$post_id = is_object( $post ) ? (int) $post->ID : (int) $post;
				if ( ! $post_id ) {
					continue;
				}
				$terms = get_the_terms( $post_id, 'zozo_location' );
				if ( empty( $terms ) || is_wp_error( $terms ) ) {
					++$excluded;
					continue;
				}
				usort(
					$terms,
					static function ( $a, $b ) {
						return (int) $a->term_id <=> (int) $b->term_id;
					}
				);
				$event_term_map[ $post_id ] = $terms;
				foreach ( $terms as $t ) {
					$term_ids_for_cache[] = (int) $t->term_id;
				}
			}

			$term_ids_for_cache = array_values( array_unique( array_filter( $term_ids_for_cache ) ) );
			if ( ! empty( $term_ids_for_cache ) && function_exists( 'update_termmeta_cache' ) ) {
				update_termmeta_cache( $term_ids_for_cache );
			}

			foreach ( $posts as $post ) {
				$post_id = is_object( $post ) ? (int) $post->ID : (int) $post;
				if ( ! $post_id || empty( $event_term_map[ $post_id ] ) ) {
					continue;
				}

				$chosen = null;
				$coords = null;
				foreach ( $event_term_map[ $post_id ] as $term ) {
					$lat = get_term_meta( $term->term_id, 'location_latitude', true );
					$lng = get_term_meta( $term->term_id, 'location_longitude', true );
					$c   = function_exists( 'zozo_eb_get_valid_map_coordinates' )
						? zozo_eb_get_valid_map_coordinates( $lat, $lng )
						: null;
					if ( is_array( $c ) ) {
						$chosen = $term;
						$coords = $c;
						break;
					}
				}

				if ( ! $chosen || ! $coords ) {
					++$excluded;
					continue;
				}

				$tid = (int) $chosen->term_id;
				if ( ! isset( $by_term[ $tid ] ) ) {
					$venue_url = function_exists( 'zozo_eb_get_safe_term_url' )
						? zozo_eb_get_safe_term_url( $chosen )
						: '';
					$by_term[ $tid ] = array(
						'term_id'   => $tid,
						'lat'       => $coords['lat'],
						'lng'       => $coords['lng'],
						'venue'     => (string) $chosen->name,
						'venue_url' => is_string( $venue_url ) ? $venue_url : '',
						'events'    => array(),
					);
				}

				$title = get_the_title( $post_id );
				$url   = get_permalink( $post_id );
				$url   = $url ? esc_url_raw( $url ) : '';

				$dates = function_exists( 'zozo_eb_get_listing_event_dates' )
					? zozo_eb_get_listing_event_dates( $post_id )
					: array(
						'start' => (string) get_post_meta( $post_id, '_zozo_start_date', true ),
						'end'   => (string) get_post_meta( $post_id, '_zozo_end_date', true ),
					);

				$date_label = '';
				if ( ! empty( $dates['start'] ) ) {
					$ts = strtotime( (string) $dates['start'] );
					$date_label = false !== $ts ? date_i18n( get_option( 'date_format' ), $ts ) : (string) $dates['start'];
					if ( ! empty( $dates['end'] ) && $dates['end'] !== $dates['start'] ) {
						$ts_end = strtotime( (string) $dates['end'] );
						if ( false !== $ts_end ) {
							$date_label .= ' – ' . date_i18n( get_option( 'date_format' ), $ts_end );
						}
					}
				}

				$by_term[ $tid ]['events'][] = array(
					'id'         => $post_id,
					'title'      => is_string( $title ) ? $title : '',
					'url'        => $url,
					'date_label' => $date_label,
					'start'      => isset( $dates['start'] ) ? (string) $dates['start'] : '',
					'end'        => isset( $dates['end'] ) ? (string) $dates['end'] : '',
				);
			}

			ksort( $by_term, SORT_NUMERIC );

			return array(
				'markers'  => array_values( $by_term ),
				'args'     => $args,
				'queried'  => $queried,
				'excluded' => $excluded,
			);
		}

		/**
		 * Whether the current request is Elementor editor (not frontend preview).
		 *
		 * @return bool
		 */
		public static function is_elementor_edit_mode() {
			if ( ! class_exists( '\Elementor\Plugin' ) ) {
				return false;
			}
			$plugin = \Elementor\Plugin::$instance;
			return isset( $plugin->editor ) && method_exists( $plugin->editor, 'is_edit_mode' ) && $plugin->editor->is_edit_mode();
		}

		/**
		 * Render map markup (and enqueue assets on frontend).
		 *
		 * @param array $raw_args Attributes.
		 * @return string
		 */
		public static function render( $raw_args = array() ) {
			$data    = self::build_markers( $raw_args );
			$args    = $data['args'];
			$markers = $data['markers'];

			++self::$instance_count;
			$map_id  = 'zeventra-events-map-' . self::$instance_count;
			$data_id = $map_id . '-data';

			$empty_text = '' !== $args['empty_text']
				? $args['empty_text']
				: __( 'No events with map locations were found.', 'zeventra' );

			$is_editor = self::is_elementor_edit_mode();

			if ( ! $is_editor ) {
				self::enqueue_assets();
			}

			ob_start();

			/*
			 * Per-instance CSS custom properties. Breakpoints match project CSS
			 * (tablet ≤1024px, mobile ≤767px) — see assets/css/frontend-style.css.
			 * Shortcode callers omit tablet/mobile → sanitize falls back to desktop.
			 */
			$style = sprintf(
				'--zeventra-events-map-height:%1$dpx;--zeventra-events-map-height-tablet:%2$dpx;--zeventra-events-map-height-mobile:%3$dpx;',
				(int) $args['height'],
				(int) $args['height_tablet'],
				(int) $args['height_mobile']
			);

			$wrap_id = $map_id . '-wrap';
			echo '<div id="' . esc_attr( $wrap_id ) . '" class="zeventra-events-map-wrap" style="' . esc_attr( $style ) . '">';

			if ( $is_editor ) {
				$count = count( $markers );
				echo '<div class="zeventra-events-map-editor-placeholder" role="img" aria-label="' . esc_attr__( 'Events map preview', 'zeventra' ) . '">';
				echo '<p><strong>' . esc_html__( 'Events Map', 'zeventra' ) . '</strong></p>';
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %d: number of venue markers */
						_n( '%d venue marker will display on the frontend.', '%d venue markers will display on the frontend.', $count, 'zeventra' ),
						$count
					)
				) . '</p>';
				echo '<p class="zeventra-events-map-editor-note">' . esc_html__( 'Google Maps loads on the published page only when an API key is configured.', 'zeventra' ) . '</p>';
				echo '</div>';
			} elseif ( empty( $markers ) ) {
				echo '<div class="zeventra-events-map-empty" role="status">';
				echo '<p>' . esc_html( $empty_text ) . '</p>';
				echo '</div>';
			} else {
				$api_key = self::get_api_key();
				$payload = array(
					'id'      => $map_id,
					'markers' => $markers,
				);
				echo '<div class="zeventra-events-map-layout' . ( $args['show_list'] ? ' has-list' : '' ) . '" data-zeventra-map-instance="' . esc_attr( $map_id ) . '">';
				echo '<div id="' . esc_attr( $map_id ) . '" class="zeventra-events-map" role="region" aria-label="' . esc_attr__( 'Events map', 'zeventra' ) . '">';
				if ( '' === $api_key ) {
					echo '<div class="zeventra-events-map-fallback" role="status"><p>';
					echo esc_html__( 'Google Maps API key is not configured. Add it under Zeventra → General Settings. The event list remains available.', 'zeventra' );
					echo '</p></div>';
				}
				echo '</div>';
				echo '<script type="application/json" id="' . esc_attr( $data_id ) . '">';
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON via wp_json_encode; consumed by script, not HTML.
				echo wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
				echo '</script>';

				if ( $args['show_list'] ) {
					echo '<aside class="zeventra-events-map-list" data-map-target="' . esc_attr( $map_id ) . '" aria-label="' . esc_attr__( 'Events at mapped venues', 'zeventra' ) . '">';
					echo '<ul class="zeventra-events-map-list-venues">';
					foreach ( $markers as $marker ) {
						$term_id = isset( $marker['term_id'] ) ? (int) $marker['term_id'] : 0;
						echo '<li class="zeventra-events-map-list-venue" data-term-id="' . esc_attr( (string) $term_id ) . '">';
						echo '<div class="zeventra-events-map-list-venue-name">' . esc_html( $marker['venue'] ) . '</div>';
						echo '<ul class="zeventra-events-map-list-events" role="listbox" aria-label="' . esc_attr( $marker['venue'] ) . '">';
						foreach ( $marker['events'] as $event ) {
							$event_id = isset( $event['id'] ) ? (int) $event['id'] : 0;
							echo '<li class="zeventra-events-map-list-event" role="option" tabindex="0" aria-selected="false" data-term-id="' . esc_attr( (string) $term_id ) . '" data-event-id="' . esc_attr( (string) $event_id ) . '">';
							echo '<span class="zeventra-events-map-list-event-title">' . esc_html( $event['title'] ) . '</span>';
							if ( ! empty( $event['date_label'] ) ) {
								echo ' <span class="zeventra-events-map-list-date">' . esc_html( $event['date_label'] ) . '</span>';
							}
							echo '</li>';
						}
						echo '</ul></li>';
					}
					echo '</ul></aside>';
				}
				echo '</div>';
			}

			echo '</div>';

			return (string) ob_get_clean();
		}

		/**
		 * Reset instance counter (tests only).
		 *
		 * @return void
		 */
		public static function reset_instance_count_for_tests() {
			self::$instance_count = 0;
		}
	}
}
