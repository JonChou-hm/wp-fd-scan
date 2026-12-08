<?php
/**
 * Single-event and single-location maps via Google Maps JavaScript API.
 *
 * Reuses plugin option `google_maps_api_key` and shares the Maps JS load with
 * the multi-event map (window.zeventraGmapsPromise).
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Single_Map' ) ) {

	/**
	 * Interactive single-entity map renderer (event page / location archive).
	 */
	class Zeventra_EB_Single_Map {

		/**
		 * Whether assets were registered this request.
		 *
		 * @var bool
		 */
		private static $assets_registered = false;

		/**
		 * Instance counter for unique map element IDs.
		 *
		 * @var int
		 */
		private static $instance = 0;

		/**
		 * Register CSS/JS (not enqueued globally).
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
				'zeventra-single-map',
				$base . 'assets/css/single-map.css',
				array(),
				$ver
			);
			wp_register_script(
				'zeventra-single-map',
				$base . 'assets/js/single-map.js',
				array(),
				$ver,
				true
			);
		}

		/**
		 * Enqueue assets and localize API config (shared key with multi-event map).
		 *
		 * @return void
		 */
		public static function enqueue_assets() {
			self::register_assets();
			wp_enqueue_style( 'zeventra-single-map' );
			wp_enqueue_script( 'zeventra-single-map' );

			// Same key source as multi-event map (no second option).
			$api_key = class_exists( 'Zeventra_EB_Events_Map' )
				? Zeventra_EB_Events_Map::get_api_key()
				: '';
			if ( '' === $api_key ) {
				$opts    = get_option( 'zozo_eventcalendar', array() );
				$raw_key = ( is_array( $opts ) && isset( $opts['google_maps_api_key'] ) )
					? (string) $opts['google_maps_api_key']
					: '';
				$api_key = preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( $raw_key ) );
				$api_key = is_string( $api_key ) ? $api_key : '';
			}

			wp_localize_script(
				'zeventra-single-map',
				'zeventraSingleMap',
				array(
					'hasKey' => ( '' !== $api_key ),
					'apiKey' => $api_key,
					'i18n'   => array(
						'missingKey'    => __( 'Google Maps API key is not configured. Add it under Zeventra → General Settings.', 'zeventra' ),
						'loadError'     => __( 'Google Maps could not be loaded. Check the API key, Maps JavaScript API enablement, and billing.', 'zeventra' ),
						'getDirections' => __( 'Get Directions', 'zeventra' ),
						'starts'        => __( 'Starts', 'zeventra' ),
						'ends'          => __( 'Ends', 'zeventra' ),
						'previous'      => __( 'Previous event', 'zeventra' ),
						'next'          => __( 'Next event', 'zeventra' ),
						/* translators: 1: current index, 2: total */
						'position'      => __( '%1$d of %2$d', 'zeventra' ),
					),
				)
			);
		}

		/**
		 * Format a date + optional time for map cards.
		 *
		 * @param string $date Y-m-d or similar.
		 * @param string $time Optional time string.
		 * @return string
		 */
		public static function format_datetime_label( $date, $time = '' ) {
			$date = trim( (string) $date );
			$time = trim( (string) $time );
			if ( '' === $date ) {
				return '';
			}

			$ts = strtotime( $date . ( '' !== $time ? ' ' . $time : '' ) );
			if ( false === $ts ) {
				$ts = strtotime( $date );
			}
			if ( false === $ts ) {
				return '' !== $time ? $date . ' ' . $time : $date;
			}

			$out = date_i18n( get_option( 'date_format' ), $ts );
			if ( '' !== $time ) {
				$time_ts = strtotime( '1970-01-01 ' . $time );
				$out    .= ' ' . ( false !== $time_ts
					? date_i18n( get_option( 'time_format' ), $time_ts )
					: $time );
			}
			return $out;
		}

		/**
		 * Build one event card payload for the InfoWindow.
		 *
		 * @param int   $event_id Event post ID.
		 * @param float $lat      Marker latitude (for directions).
		 * @param float $lng      Marker longitude.
		 * @return array<string,mixed>|null
		 */
		public static function build_event_card( $event_id, $lat, $lng ) {
			$event_id = absint( $event_id );
			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				return null;
			}

			$title = get_the_title( $event_id );
			$url   = get_permalink( $event_id );
			$url   = $url ? esc_url_raw( $url ) : '';

			$image = '';
			$thumb = get_post_thumbnail_id( $event_id );
			if ( $thumb ) {
				$src = wp_get_attachment_image_url( $thumb, 'medium' );
				if ( is_string( $src ) && '' !== $src ) {
					$image = esc_url_raw( $src );
				}
			}

			$dates = function_exists( 'zozo_eb_get_listing_event_dates' )
				? zozo_eb_get_listing_event_dates( $event_id )
				: array(
					'start' => (string) get_post_meta( $event_id, '_zozo_start_date', true ),
					'end'   => (string) get_post_meta( $event_id, '_zozo_end_date', true ),
				);

			$start_date = isset( $dates['start'] ) ? (string) $dates['start'] : '';
			$end_date   = isset( $dates['end'] ) ? (string) $dates['end'] : '';
			$start_time = (string) get_post_meta( $event_id, '_zozo_start_time', true );
			$end_time   = (string) get_post_meta( $event_id, '_zozo_end_time', true );

			$lat = (float) $lat;
			$lng = (float) $lng;
			$directions = add_query_arg(
				array(
					'api'         => '1',
					'destination' => $lat . ',' . $lng,
				),
				'https://www.google.com/maps/dir/'
			);

			return array(
				'id'             => $event_id,
				'title'          => is_string( $title ) ? $title : '',
				'url'            => $url,
				'image'          => $image,
				'start_label'    => date_i18n( 'M j, Y', strtotime( $start_date . ' ' . $start_time ) ),
				'end_label'      => date_i18n( 'M j, Y', strtotime( $end_date . ' ' . $end_time ) ),
				'directions_url' => esc_url_raw( $directions ),
			);
		}

		/**
		 * Render a map canvas + JSON payload (echo).
		 *
		 * @param array $payload Map payload.
		 * @param int   $height  Pixel height.
		 * @param array $wrap_classes Extra wrapper classes.
		 * @return void
		 */
		public static function render_map( array $payload, $height = 550, array $wrap_classes = array() ) {
			if ( empty( $payload['lat'] ) && empty( $payload['lng'] ) ) {
				return;
			}

			self::enqueue_assets();

			++self::$instance;
			$map_id = 'zeventra-single-map-' . self::$instance;
			$height = max( 200, min( 1200, absint( $height ) ) );

			$classes = array_merge( array( 'zeventra-single-map' ), $wrap_classes );
			$classes = array_map( 'sanitize_html_class', $classes );

			$json = wp_json_encode( $payload );
			if ( ! is_string( $json ) ) {
				return;
			}

			/*
			 * Payload on data-zeventra-map only. Do not emit a JSON <script>:
			 * content sections run through wp_kses, which strips the script tag
			 * but leaves the raw JSON text visible on the page.
			 */
			?>
			<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
				<div
					id="<?php echo esc_attr( $map_id ); ?>"
					class="zeventra-single-map-canvas"
					style="height:<?php echo esc_attr( (string) $height ); ?>px;"
					role="region"
					aria-label="<?php esc_attr_e( 'Event map', 'zeventra' ); ?>"
					data-zeventra-map="<?php echo esc_attr( $json ); ?>"
				></div>
			</div>
			<?php
		}

		/**
		 * Single-event map: one marker + event InfoWindow.
		 *
		 * @param int        $event_id Event ID.
		 * @param array      $coords   Valid coords from zozo_eb_get_valid_map_coordinates().
		 * @param string     $venue    Optional venue title.
		 * @param int        $height   Map height.
		 * @return void
		 */
		public static function render_for_event( $event_id, array $coords, $venue = '', $height = 550 ) {
			$event_id = absint( $event_id );
			$lat      = isset( $coords['lat'] ) ? (float) $coords['lat'] : 0;
			$lng      = isset( $coords['lng'] ) ? (float) $coords['lng'] : 0;
			$card     = self::build_event_card( $event_id, $lat, $lng );
			if ( ! $card ) {
				return;
			}

			self::render_map(
				array(
					'mode'   => 'event',
					'lat'    => $lat,
					'lng'    => $lng,
					'zoom'   => 15,
					'venue'  => (string) $venue,
					'events' => array( $card ),
				),
				$height,
				array( 'zeventra-single-map--event' )
			);
		}

		/**
		 * Location (venue) archive map: venue center + associated event cards.
		 *
		 * @param int   $term_id Location term ID.
		 * @param array $coords  Valid venue coordinates.
		 * @param int   $height  Map height.
		 * @param int   $limit   Max events for popup navigation.
		 * @return void
		 */
		public static function render_for_location( $term_id, array $coords, $height = 550, $limit = 50 ) {
			$term_id = absint( $term_id );
			$term    = $term_id ? get_term( $term_id, 'zozo_location' ) : null;
			if ( ! $term || is_wp_error( $term ) ) {
				return;
			}

			$lat = isset( $coords['lat'] ) ? (float) $coords['lat'] : 0;
			$lng = isset( $coords['lng'] ) ? (float) $coords['lng'] : 0;

			$limit = max( 1, min( 100, absint( $limit ) ) );
			$query = new WP_Query(
				array(
					'post_type'              => 'zozo_event',
					'post_status'            => 'publish',
					'posts_per_page'         => $limit,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Single location term.
					'tax_query'              => array(
						array(
							'taxonomy' => 'zozo_location',
							'field'    => 'term_id',
							'terms'    => array( $term_id ),
						),
					),
				)
			);

			$events = array();
			$seen   = array();
			foreach ( $query->posts as $post ) {
				$eid = (int) $post->ID;
				if ( isset( $seen[ $eid ] ) ) {
					continue;
				}
				$seen[ $eid ] = true;
				$card         = self::build_event_card( $eid, $lat, $lng );
				if ( $card ) {
					$events[] = $card;
				}
			}

			// Venue-only map when no events: still show marker (empty popup directions only via venue).
			if ( empty( $events ) ) {
				$events[] = array(
					'id'             => 0,
					'title'          => (string) $term->name,
					'url'            => '',
					'image'          => '',
					'start_label'    => '',
					'end_label'      => '',
					'directions_url' => esc_url_raw(
						add_query_arg(
							array(
								'api'         => '1',
								'destination' => $lat . ',' . $lng,
							),
							'https://www.google.com/maps/dir/'
						)
					),
				);
			}

			self::render_map(
				array(
					'mode'   => 'venue',
					'lat'    => $lat,
					'lng'    => $lng,
					'zoom'   => 14,
					'venue'  => (string) $term->name,
					'events' => $events,
				),
				$height,
				array( 'zeventra-single-map--venue' )
			);
		}
	}
}
