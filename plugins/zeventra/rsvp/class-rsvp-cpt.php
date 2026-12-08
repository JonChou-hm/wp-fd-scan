<?php
/**
 * RSVP custom post type and storage helpers.
 *
 * RSVP records are independent of bookings, tickets, payments, and capacity.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_RSVP_CPT' ) ) {

	/**
	 * Registers zozo_rsvp and provides create/update/query helpers.
	 */
	class Zeventra_EB_RSVP_CPT {

		const POST_TYPE = 'zozo_rsvp';

		const META_EVENT_ID         = '_zozo_rsvp_event_id';
		const META_NAME             = '_zozo_rsvp_name';
		const META_EMAIL            = '_zozo_rsvp_email';
		const META_EMAIL_KEY        = '_zozo_rsvp_email_key';
		const META_RESPONSE         = '_zozo_rsvp_response';
		const META_RESPONSE_LABEL   = '_zozo_rsvp_response_label';
		const META_SUBMITTED_AT     = '_zozo_rsvp_submitted_at';
		const META_UPDATED_AT       = '_zozo_rsvp_updated_at';
		const META_LAST_EMAILED     = '_zozo_rsvp_last_emailed_response';
		const META_EMAIL_STATUS     = '_zozo_rsvp_email_status';
		const META_IP               = '_zozo_rsvp_ip';

		/** Event meta: configured response options (array of id/label). */
		const EVENT_META_OPTIONS = '_zozo_rsvp_options';

		/** Event meta: retired option id => last known label (historical). */
		const EVENT_META_OPTIONS_ARCHIVE = '_zozo_rsvp_options_archive';

		const MIN_OPTIONS = 2;
		const MAX_OPTIONS = 20;

		/**
		 * Legacy hard-coded response IDs (defaults + historical records).
		 *
		 * @return string[]
		 */
		public static function valid_responses() {
			return array( 'yes', 'maybe', 'no' );
		}

		/**
		 * Default options for new / unconfigured events (Yes / Maybe / No).
		 *
		 * @return array<int,array{id:string,label:string}>
		 */
		public static function default_options() {
			$labels = self::legacy_response_labels();
			$out    = array();
			foreach ( $labels as $id => $label ) {
				$out[] = array(
					'id'    => $id,
					'label' => $label,
				);
			}
			return $out;
		}

		/**
		 * Legacy Yes / Maybe / No labels (also used as defaults).
		 *
		 * @return array<string,string>
		 */
		public static function legacy_response_labels() {
			return array(
				'yes'   => __( 'Yes', 'zeventra' ),
				'maybe' => __( 'Maybe', 'zeventra' ),
				'no'    => __( 'No', 'zeventra' ),
			);
		}

		/**
		 * Human labels for responses (legacy global map).
		 *
		 * Prefer get_event_option_labels( $event_id ) for event-scoped UI.
		 *
		 * @param int $event_id Optional event ID for configured labels.
		 * @return array<string,string>
		 */
		public static function response_labels( $event_id = 0 ) {
			$event_id = absint( $event_id );
			if ( $event_id ) {
				return self::get_event_option_labels( $event_id );
			}
			return self::legacy_response_labels();
		}

		/**
		 * Active response options for an event (defaults when unset).
		 *
		 * @param int $event_id Event ID.
		 * @return array<int,array{id:string,label:string}>
		 */
		public static function get_event_options( $event_id ) {
			$event_id = absint( $event_id );
			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				return self::default_options();
			}

			$stored = get_post_meta( $event_id, self::EVENT_META_OPTIONS, true );
			if ( ! is_array( $stored ) || empty( $stored ) ) {
				return self::default_options();
			}

			$normalized = self::normalize_options( $stored );
			return ! empty( $normalized ) ? $normalized : self::default_options();
		}

		/**
		 * Active option id => label map.
		 *
		 * @param int $event_id Event ID.
		 * @return array<string,string>
		 */
		public static function get_event_option_labels( $event_id ) {
			$labels = array();
			foreach ( self::get_event_options( $event_id ) as $opt ) {
				$labels[ $opt['id'] ] = $opt['label'];
			}
			return $labels;
		}

		/**
		 * Retired options archive (id => label).
		 *
		 * @param int $event_id Event ID.
		 * @return array<string,string>
		 */
		public static function get_options_archive( $event_id ) {
			$event_id = absint( $event_id );
			$raw      = get_post_meta( $event_id, self::EVENT_META_OPTIONS_ARCHIVE, true );
			if ( ! is_array( $raw ) ) {
				return array();
			}
			$out = array();
			foreach ( $raw as $id => $label ) {
				$id = sanitize_key( (string) $id );
				if ( '' === $id ) {
					continue;
				}
				$out[ $id ] = sanitize_text_field( (string) $label );
			}
			return $out;
		}

		/**
		 * Normalize and validate option rows.
		 *
		 * @param array $rows Raw rows.
		 * @return array<int,array{id:string,label:string}>
		 */
		public static function normalize_options( $rows ) {
			if ( ! is_array( $rows ) ) {
				return array();
			}

			$seen_ids    = array();
			$seen_labels = array();
			$out         = array();

			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$id    = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
				$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
				$label = trim( $label );

				if ( '' === $label ) {
					continue;
				}

				$label_key = strtolower( $label );
				if ( isset( $seen_labels[ $label_key ] ) ) {
					continue;
				}

				if ( '' === $id || isset( $seen_ids[ $id ] ) ) {
					$id = self::generate_option_id( $label, $seen_ids );
				}

				$seen_ids[ $id ]         = true;
				$seen_labels[ $label_key ] = true;
				$out[]                   = array(
					'id'    => $id,
					'label' => $label,
				);

				if ( count( $out ) >= self::MAX_OPTIONS ) {
					break;
				}
			}

			return $out;
		}

		/**
		 * Generate a stable unique option id from a label.
		 *
		 * @param string              $label    Label.
		 * @param array<string,bool>  $seen_ids Existing ids.
		 * @return string
		 */
		public static function generate_option_id( $label, $seen_ids = array() ) {
			$base = sanitize_key( $label );
			if ( '' === $base ) {
				$base = 'opt';
			}
			if ( strlen( $base ) > 32 ) {
				$base = substr( $base, 0, 32 );
			}

			$id    = $base;
			$index = 2;
			while ( isset( $seen_ids[ $id ] ) ) {
				$id = $base . '_' . $index;
				++$index;
			}
			return $id;
		}

		/**
		 * Sanitize posted options; require MIN_OPTIONS unique labels.
		 *
		 * @param array $rows Posted rows.
		 * @return array{ok:bool,options:array,message:string}
		 */
		public static function sanitize_options_input( $rows ) {
			$normalized = self::normalize_options( is_array( $rows ) ? $rows : array() );
			if ( count( $normalized ) < self::MIN_OPTIONS ) {
				return array(
					'ok'      => false,
					'options' => array(),
					'message' => __( 'Add at least two response options with unique labels.', 'zeventra' ),
				);
			}
			return array(
				'ok'      => true,
				'options' => $normalized,
				'message' => '',
			);
		}

		/**
		 * Persist event options and archive removed ones that still have responses.
		 *
		 * @param int   $event_id Event ID.
		 * @param array $options  Normalized options.
		 * @return void
		 */
		public static function save_event_options( $event_id, $options ) {
			$event_id = absint( $event_id );
			if ( ! $event_id ) {
				return;
			}

			$previous = self::get_event_options( $event_id );
			$archive  = self::get_options_archive( $event_id );
			$new_ids  = array();
			foreach ( $options as $opt ) {
				$new_ids[ $opt['id'] ] = $opt['label'];
			}

			foreach ( $previous as $opt ) {
				$id = $opt['id'];
				if ( isset( $new_ids[ $id ] ) ) {
					continue;
				}
				// Option removed: keep last label for historical responses.
				$archive[ $id ] = $opt['label'];
			}

			// Drop archive entries that were re-added under the same id.
			foreach ( array_keys( $archive ) as $aid ) {
				if ( isset( $new_ids[ $aid ] ) ) {
					unset( $archive[ $aid ] );
				}
			}

			update_post_meta( $event_id, self::EVENT_META_OPTIONS, $options );
			update_post_meta( $event_id, self::EVENT_META_OPTIONS_ARCHIVE, $archive );
		}

		/**
		 * Whether a response id is currently allowed for new submissions.
		 *
		 * @param string $response Response id.
		 * @param int    $event_id Event ID.
		 * @return bool
		 */
		public static function is_valid_response_for_event( $response, $event_id ) {
			$response = sanitize_key( (string) $response );
			if ( '' === $response ) {
				return false;
			}
			$labels = self::get_event_option_labels( $event_id );
			return isset( $labels[ $response ] );
		}

		/**
		 * Resolve display label for a stored response id.
		 *
		 * @param string $response Response id.
		 * @param int    $event_id Event ID.
		 * @param int    $rsvp_id  Optional RSVP post for snapshot label.
		 * @return string
		 */
		public static function resolve_response_label( $response, $event_id = 0, $rsvp_id = 0 ) {
			$response = sanitize_key( (string) $response );
			$event_id = absint( $event_id );
			$rsvp_id  = absint( $rsvp_id );

			if ( $event_id ) {
				$active = self::get_event_option_labels( $event_id );
				if ( isset( $active[ $response ] ) ) {
					return $active[ $response ];
				}
				$archive = self::get_options_archive( $event_id );
				if ( isset( $archive[ $response ] ) && '' !== $archive[ $response ] ) {
					return $archive[ $response ];
				}
			}

			if ( $rsvp_id ) {
				$snap = (string) get_post_meta( $rsvp_id, self::META_RESPONSE_LABEL, true );
				if ( '' !== $snap ) {
					return $snap;
				}
			}

			$legacy = self::legacy_response_labels();
			if ( isset( $legacy[ $response ] ) ) {
				return $legacy[ $response ];
			}

			return $response;
		}

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'init', array( $this, 'register_post_type' ) );
			add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
			add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
			add_action( 'restrict_manage_posts', array( $this, 'filter_dropdown' ), 10, 2 );
			add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
		}

		/**
		 * Register CPT under Events menu.
		 *
		 * @return void
		 */
		public function register_post_type() {
			$labels = array(
				'name'               => __( 'RSVPs', 'zeventra' ),
				'singular_name'      => __( 'RSVP', 'zeventra' ),
				'menu_name'          => __( 'RSVPs', 'zeventra' ),
				'search_items'       => __( 'Search RSVPs', 'zeventra' ),
				'not_found'          => __( 'No RSVPs found', 'zeventra' ),
				'not_found_in_trash' => __( 'No RSVPs found in trash', 'zeventra' ),
				'edit_item'          => __( 'View RSVP', 'zeventra' ),
			);

			/*
			 * Reuse the same primitive event caps as zozo_event (edit_events, etc.).
			 * capability_type alone would map to edit_zozo_events / edit_zozo_event,
			 * which are not granted by zozo_get_event_capability_package().
			 */
			register_post_type(
				self::POST_TYPE,
				array(
					'labels'              => $labels,
					'public'              => false,
					'show_ui'             => true,
					'show_in_menu'        => 'edit.php?post_type=zozo_event',
					'menu_position'       => 25,
					'supports'            => array( 'title' ),
					'capability_type'     => array( 'zozo_event', 'zozo_events' ),
					'map_meta_cap'        => true,
					'capabilities'        => array(
						'edit_post'              => 'edit_event',
						'read_post'              => 'read_event',
						'delete_post'            => 'delete_event',
						'edit_posts'             => 'edit_events',
						'edit_others_posts'      => 'edit_others_events',
						'publish_posts'          => 'publish_events',
						'read_private_posts'     => 'read_private_events',
						'delete_posts'           => 'delete_events',
						'delete_private_posts'   => 'delete_private_events',
						'delete_published_posts' => 'delete_published_events',
						'delete_others_posts'    => 'delete_others_events',
						'edit_private_posts'     => 'edit_private_events',
						'edit_published_posts'   => 'edit_published_events',
						'create_posts'           => 'do_not_allow',
					),
					'has_archive'         => false,
					'publicly_queryable'  => false,
					'exclude_from_search' => true,
					'show_in_nav_menus'   => false,
					'show_in_rest'        => false,
				)
			);
		}

		/**
		 * Admin columns.
		 *
		 * @param array $columns Columns.
		 * @return array
		 */
		public function columns( $columns ) {
			return array(
				'cb'           => $columns['cb'],
				'title'        => __( 'Respondent', 'zeventra' ),
				'rsvp_email'   => __( 'Email', 'zeventra' ),
				'rsvp_event'   => __( 'Event', 'zeventra' ),
				'rsvp_response'=> __( 'Response', 'zeventra' ),
				'date'         => __( 'Submitted', 'zeventra' ),
			);
		}

		/**
		 * Column output.
		 *
		 * @param string $column Column id.
		 * @param int    $post_id Post ID.
		 * @return void
		 */
		public function column_content( $column, $post_id ) {
			switch ( $column ) {
				case 'rsvp_email':
					echo esc_html( (string) get_post_meta( $post_id, self::META_EMAIL, true ) );
					break;
				case 'rsvp_event':
					$event_id = absint( get_post_meta( $post_id, self::META_EVENT_ID, true ) );
					if ( $event_id ) {
						$title = get_the_title( $event_id );
						$link  = get_edit_post_link( $event_id );
						if ( $link && current_user_can( 'edit_post', $event_id ) ) {
							echo '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>';
						} else {
							echo esc_html( $title );
						}
					}
					break;
				case 'rsvp_response':
					$response = (string) get_post_meta( $post_id, self::META_RESPONSE, true );
					$event_id = absint( get_post_meta( $post_id, self::META_EVENT_ID, true ) );
					echo esc_html( self::resolve_response_label( $response, $event_id, $post_id ) );
					break;
			}
		}

		/**
		 * Events available for the RSVP list event filter (by event CPT, not RSVP rows).
		 *
		 * @param int $limit Max events.
		 * @return WP_Post[]
		 */
		public static function get_events_for_admin_filter( $limit = 500 ) {
			$limit = max( 1, min( 1000, absint( $limit ) ) );

			$query = new WP_Query(
				array(
					'post_type'              => 'zozo_event',
					'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'posts_per_page'         => $limit,
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			return $query->posts;
		}

		/**
		 * Sanitize a requested admin list event filter ID.
		 *
		 * @param int $event_id Candidate event ID.
		 * @return int Valid zozo_event ID or 0.
		 */
		public static function sanitize_admin_event_filter( $event_id ) {
			$event_id = absint( $event_id );
			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				return 0;
			}
			return $event_id;
		}

		/**
		 * Distinct stored response option IDs from RSVP posts (optionally event-scoped).
		 *
		 * @param int $event_id Event ID or 0 for all.
		 * @return string[]
		 */
		public static function get_distinct_stored_response_ids( $event_id = 0 ) {
			global $wpdb;

			$event_id = absint( $event_id );
			$post_type = self::POST_TYPE;
			$response_key = self::META_RESPONSE;
			$event_key    = self::META_EVENT_ID;

			if ( $event_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT r.meta_value
						FROM {$wpdb->postmeta} r
						INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id AND p.post_type = %s AND p.post_status = 'publish'
						INNER JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = %s AND e.meta_value = %s
						WHERE r.meta_key = %s AND r.meta_value <> ''",
						$post_type,
						$event_key,
						(string) $event_id,
						$response_key
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT r.meta_value
						FROM {$wpdb->postmeta} r
						INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id AND p.post_type = %s AND p.post_status = 'publish'
						WHERE r.meta_key = %s AND r.meta_value <> ''",
						$post_type,
						$response_key
					)
				);
			}

			$out = array();
			foreach ( (array) $ids as $id ) {
				$id = sanitize_key( (string) $id );
				if ( '' !== $id ) {
					$out[] = $id;
				}
			}
			return array_values( array_unique( $out ) );
		}

		/**
		 * Best-effort label for a response id from any RSVP snapshot meta.
		 *
		 * @param string $response_id Response option id.
		 * @param int    $event_id    Optional event scope.
		 * @return string
		 */
		public static function get_snapshot_label_for_response_id( $response_id, $event_id = 0 ) {
			global $wpdb;

			$response_id = sanitize_key( (string) $response_id );
			$event_id    = absint( $event_id );
			if ( '' === $response_id ) {
				return '';
			}

			$post_type    = self::POST_TYPE;
			$response_key = self::META_RESPONSE;
			$label_key    = self::META_RESPONSE_LABEL;
			$event_key    = self::META_EVENT_ID;

			if ( $event_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$label = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT l.meta_value
						FROM {$wpdb->postmeta} r
						INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id AND p.post_type = %s AND p.post_status = 'publish'
						INNER JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = %s AND e.meta_value = %s
						INNER JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = %s AND l.meta_value <> ''
						WHERE r.meta_key = %s AND r.meta_value = %s
						LIMIT 1",
						$post_type,
						$event_key,
						(string) $event_id,
						$label_key,
						$response_key,
						$response_id
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$label = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT l.meta_value
						FROM {$wpdb->postmeta} r
						INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id AND p.post_type = %s AND p.post_status = 'publish'
						INNER JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = %s AND l.meta_value <> ''
						WHERE r.meta_key = %s AND r.meta_value = %s
						LIMIT 1",
						$post_type,
						$label_key,
						$response_key,
						$response_id
					)
				);
			}

			return is_string( $label ) ? $label : '';
		}

		/**
		 * Collect response id => label map for admin filtering (not label-deduped).
		 *
		 * Sources: stored event options, archives, and distinct RSVP response ids.
		 * Does not invent Yes/Maybe/No defaults for unconfigured events.
		 *
		 * @param int $event_id Optional event scope (0 = all events).
		 * @return array<string,string>
		 */
		public static function collect_admin_response_id_labels( $event_id = 0 ) {
			$event_id = self::sanitize_admin_event_filter( $event_id );
			$map      = array();

			$event_ids = array();
			if ( $event_id ) {
				$event_ids[] = $event_id;
			} else {
				foreach ( self::get_events_for_admin_filter() as $event ) {
					$event_ids[] = (int) $event->ID;
				}
			}

			foreach ( $event_ids as $eid ) {
				$stored = get_post_meta( $eid, self::EVENT_META_OPTIONS, true );
				if ( is_array( $stored ) && ! empty( $stored ) ) {
					foreach ( self::normalize_options( $stored ) as $opt ) {
						$oid = isset( $opt['id'] ) ? sanitize_key( (string) $opt['id'] ) : '';
						if ( '' === $oid || isset( $map[ $oid ] ) ) {
							continue;
						}
						$label = isset( $opt['label'] ) ? trim( (string) $opt['label'] ) : '';
						$map[ $oid ] = '' !== $label ? $label : $oid;
					}
				}
				foreach ( self::get_options_archive( $eid ) as $oid => $olabel ) {
					$oid = sanitize_key( (string) $oid );
					if ( '' === $oid || isset( $map[ $oid ] ) ) {
						continue;
					}
					$olabel = trim( (string) $olabel );
					$map[ $oid ] = '' !== $olabel ? $olabel : $oid;
				}
			}

			$legacy = self::legacy_response_labels();
			foreach ( self::get_distinct_stored_response_ids( $event_id ) as $oid ) {
				if ( isset( $map[ $oid ] ) ) {
					continue;
				}
				$snap = self::get_snapshot_label_for_response_id( $oid, $event_id );
				if ( '' === $snap && isset( $legacy[ $oid ] ) ) {
					$snap = $legacy[ $oid ];
				}
				if ( '' === $snap ) {
					$snap = self::resolve_response_label( $oid, $event_id );
				}
				$map[ $oid ] = '' !== $snap ? $snap : $oid;
			}

			return $map;
		}

		/**
		 * Active (non-archived) option ids for one or all events.
		 *
		 * @param int $event_id Event scope (0 = all).
		 * @return array<string,bool>
		 */
		public static function get_active_option_id_set( $event_id = 0 ) {
			$event_id = self::sanitize_admin_event_filter( $event_id );
			$set      = array();

			$event_ids = array();
			if ( $event_id ) {
				$event_ids[] = $event_id;
			} else {
				foreach ( self::get_events_for_admin_filter() as $event ) {
					$event_ids[] = (int) $event->ID;
				}
			}

			foreach ( $event_ids as $eid ) {
				$stored = get_post_meta( $eid, self::EVENT_META_OPTIONS, true );
				if ( ! is_array( $stored ) || empty( $stored ) ) {
					continue;
				}
				foreach ( self::normalize_options( $stored ) as $opt ) {
					$oid = isset( $opt['id'] ) ? sanitize_key( (string) $opt['id'] ) : '';
					if ( '' !== $oid ) {
						$set[ $oid ] = true;
					}
				}
			}

			return $set;
		}

		/**
		 * Response filter choices for the RSVP admin list (id => label).
		 *
		 * Deduped by display label (case-insensitive). When several ids share a
		 * label, prefers an id still present in active event options.
		 *
		 * @param int $event_id Optional event scope (0 = all events).
		 * @return array<string,string>
		 */
		public static function get_admin_response_filter_choices( $event_id = 0 ) {
			$map        = self::collect_admin_response_id_labels( $event_id );
			$active_ids = self::get_active_option_id_set( $event_id );
			$groups     = array(); // norm => ids[].

			foreach ( $map as $oid => $label ) {
				$norm = strtolower( trim( (string) $label ) );
				if ( '' === $norm ) {
					$norm = $oid;
				}
				if ( ! isset( $groups[ $norm ] ) ) {
					$groups[ $norm ] = array();
				}
				$groups[ $norm ][] = $oid;
			}

			$choices = array();
			foreach ( $groups as $ids ) {
				$preferred = $ids[0];
				foreach ( $ids as $oid ) {
					if ( isset( $active_ids[ $oid ] ) ) {
						$preferred = $oid;
						break;
					}
				}
				$choices[ $preferred ] = $map[ $preferred ];
			}

			$legacy_order = array_flip( self::valid_responses() );
			uksort(
				$choices,
				static function ( $a, $b ) use ( $choices, $legacy_order ) {
					$oa = $legacy_order[ $a ] ?? 100;
					$ob = $legacy_order[ $b ] ?? 100;
					if ( $oa !== $ob ) {
						return $oa <=> $ob;
					}
					return strcasecmp( (string) $choices[ $a ], (string) $choices[ $b ] );
				}
			);

			return $choices;
		}

		/**
		 * All stored response ids that share a display label with $response_id.
		 *
		 * @param string $response_id Selected filter option id.
		 * @param int    $event_id    Optional event scope.
		 * @return string[]
		 */
		public static function response_ids_sharing_filter_label( $response_id, $event_id = 0 ) {
			$response_id = sanitize_key( (string) $response_id );
			if ( '' === $response_id ) {
				return array();
			}

			$map = self::collect_admin_response_id_labels( $event_id );
			if ( ! isset( $map[ $response_id ] ) ) {
				return array( $response_id );
			}

			$target = strtolower( trim( (string) $map[ $response_id ] ) );
			$ids    = array();
			foreach ( $map as $oid => $label ) {
				if ( strtolower( trim( (string) $label ) ) === $target ) {
					$ids[] = $oid;
				}
			}

			return $ids ? array_values( array_unique( $ids ) ) : array( $response_id );
		}

		/**
		 * Build meta_query clauses for RSVP admin list filters.
		 *
		 * Filters by `_zozo_rsvp_response` (stable option id). When multiple ids
		 * share the selected display label, they are OR'd together.
		 *
		 * @param int    $event_id Event filter (0 = all).
		 * @param string $response Response id filter (empty = all).
		 * @return array
		 */
		public static function build_admin_list_meta_query( $event_id = 0, $response = '' ) {
			$meta_query = array();
			$event_id   = self::sanitize_admin_event_filter( $event_id );
			$response   = sanitize_key( (string) $response );

			if ( $event_id ) {
				$meta_query[] = array(
					'key'   => self::META_EVENT_ID,
					'value' => $event_id,
				);
			}

			if ( '' !== $response ) {
				$ids = self::response_ids_sharing_filter_label( $response, $event_id );
				if ( 1 === count( $ids ) ) {
					$meta_query[] = array(
						'key'   => self::META_RESPONSE,
						'value' => $ids[0],
					);
				} else {
					$or = array( 'relation' => 'OR' );
					foreach ( $ids as $oid ) {
						$or[] = array(
							'key'   => self::META_RESPONSE,
							'value' => $oid,
						);
					}
					$meta_query[] = $or;
				}
			}

			if ( count( $meta_query ) > 1 ) {
				$meta_query['relation'] = 'AND';
			}

			return $meta_query;
		}

		/**
		 * Event (+ response) filters on the RSVP list table.
		 *
		 * @param string $post_type Post type.
		 * @param string $which     Top or bottom.
		 * @return void
		 */
		public function filter_dropdown( $post_type = '', $which = 'top' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			if ( '' === $post_type ) {
				global $typenow;
				$post_type = (string) $typenow;
			}
			if ( self::POST_TYPE !== $post_type ) {
				return;
			}
			if ( ! current_user_can( 'edit_events' ) && ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$current_event = isset( $_GET['zozo_rsvp_event'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? self::sanitize_admin_event_filter( absint( wp_unslash( $_GET['zozo_rsvp_event'] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: 0;

			$events = self::get_events_for_admin_filter();

			echo '<label class="screen-reader-text" for="zozo_rsvp_event_filter">' . esc_html__( 'Filter by event', 'zeventra' ) . '</label>';
			echo '<select name="zozo_rsvp_event" id="zozo_rsvp_event_filter">';
			echo '<option value="0">' . esc_html__( 'All Events', 'zeventra' ) . '</option>';
			foreach ( $events as $event ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( (string) $event->ID ),
					selected( $current_event, (int) $event->ID, false ),
					esc_html( get_the_title( $event ) )
				);
			}
			echo '</select>';

			$current_response = isset( $_GET['zozo_rsvp_response'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_key( wp_unslash( $_GET['zozo_rsvp_response'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';
			$choices          = self::get_admin_response_filter_choices( $current_event );

			// Keep a selected historical value visible even if temporarily missing from sources.
			if ( '' !== $current_response && ! isset( $choices[ $current_response ] ) ) {
				$snap = self::get_snapshot_label_for_response_id( $current_response, $current_event );
				$choices[ $current_response ] = '' !== $snap ? $snap : $current_response;
			}

			echo '<label class="screen-reader-text" for="zozo_rsvp_response_filter">' . esc_html__( 'Filter by response', 'zeventra' ) . '</label>';
			echo '<select name="zozo_rsvp_response" id="zozo_rsvp_response_filter">';
			echo '<option value="">' . esc_html__( 'All responses', 'zeventra' ) . '</option>';
			foreach ( $choices as $key => $label ) {
				printf(
					'<option value="%1$s" %2$s>%3$s</option>',
					esc_attr( $key ),
					selected( $current_response, $key, false ),
					esc_html( $label )
				);
			}
			echo '</select>';
		}

		/**
		 * Apply admin list filters (event + response). Combines with search/date via WP_Query.
		 *
		 * @param WP_Query $query Query.
		 * @return void
		 */
		public function filter_query( $query ) {
			if ( ! is_admin() || ! $query->is_main_query() ) {
				return;
			}
			if ( self::POST_TYPE !== $query->get( 'post_type' ) ) {
				return;
			}

			$event_filter = isset( $_GET['zozo_rsvp_event'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? absint( wp_unslash( $_GET['zozo_rsvp_event'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: 0;
			$response     = isset( $_GET['zozo_rsvp_response'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_key( wp_unslash( $_GET['zozo_rsvp_response'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: '';

			$meta_query = self::build_admin_list_meta_query( $event_filter, $response );
			if ( ! empty( $meta_query ) ) {
				$query->set( 'meta_query', $meta_query );
			}
		}

		/**
		 * Normalize email for uniqueness.
		 *
		 * @param string $email Email.
		 * @return string
		 */
		public static function normalize_email( $email ) {
			return strtolower( sanitize_email( $email ) );
		}

		/**
		 * Whether a response value is a legacy Yes/Maybe/No id.
		 *
		 * @param string $response Response.
		 * @return bool
		 */
		public static function is_valid_response( $response ) {
			return in_array( (string) $response, self::valid_responses(), true );
		}

		/**
		 * Find existing RSVP for event + email.
		 *
		 * @param int    $event_id Event ID.
		 * @param string $email Email.
		 * @return int Post ID or 0.
		 */
		public static function find_by_event_email( $event_id, $email ) {
			$event_id  = absint( $event_id );
			$email_key = self::normalize_email( $email );
			if ( ! $event_id || '' === $email_key ) {
				return 0;
			}

			$q = new WP_Query(
				array(
					'post_type'              => self::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'             => array(
						'relation' => 'AND',
						array(
							'key'   => self::META_EVENT_ID,
							'value' => $event_id,
						),
						array(
							'key'   => self::META_EMAIL_KEY,
							'value' => $email_key,
						),
					),
				)
			);

			return ! empty( $q->posts[0] ) ? absint( $q->posts[0] ) : 0;
		}

		/**
		 * Create or update an RSVP.
		 *
		 * Duplicate policy: one record per event + email. Identical response
		 * updates timestamps only; changed response updates stored value.
		 *
		 * @param array $args {
		 *     @type int    $event_id Event ID.
		 *     @type string $name Name.
		 *     @type string $email Email.
		 *     @type string $response Option id (legacy yes|maybe|no or custom).
		 *     @type string $ip Optional IP.
		 * }
		 * @return array{ok:bool,rsvp_id:int,action:string,previous:string,message:string}
		 */
		public static function save_response( $args ) {
			$event_id = absint( $args['event_id'] ?? 0 );
			$name     = sanitize_text_field( $args['name'] ?? '' );
			$email    = sanitize_email( trim( (string) ( $args['email'] ?? '' ) ) );
			$response = sanitize_key( $args['response'] ?? '' );
			$ip       = isset( $args['ip'] ) ? sanitize_text_field( $args['ip'] ) : '';

			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				return array(
					'ok'       => false,
					'rsvp_id'  => 0,
					'action'   => 'error',
					'previous' => '',
					'message'  => __( 'Invalid event.', 'zeventra' ),
				);
			}

			if ( '' === $name ) {
				return array(
					'ok'       => false,
					'rsvp_id'  => 0,
					'action'   => 'error',
					'previous' => '',
					'message'  => __( 'Name is required.', 'zeventra' ),
				);
			}

			if ( '' === $email || ! is_email( $email ) ) {
				return array(
					'ok'       => false,
					'rsvp_id'  => 0,
					'action'   => 'error',
					'previous' => '',
					'message'  => __( 'A valid email address is required.', 'zeventra' ),
				);
			}

			if ( ! self::is_valid_response_for_event( $response, $event_id ) ) {
				return array(
					'ok'       => false,
					'rsvp_id'  => 0,
					'action'   => 'error',
					'previous' => '',
					'message'  => __( 'Please choose a valid response option.', 'zeventra' ),
				);
			}

			$response_label = self::resolve_response_label( $response, $event_id );
			$email_key      = self::normalize_email( $email );
			$existing       = self::find_by_event_email( $event_id, $email );
			$now            = current_time( 'mysql' );

			if ( $existing ) {
				$previous = (string) get_post_meta( $existing, self::META_RESPONSE, true );
				update_post_meta( $existing, self::META_NAME, $name );
				update_post_meta( $existing, self::META_EMAIL, $email );
				update_post_meta( $existing, self::META_EMAIL_KEY, $email_key );
				update_post_meta( $existing, self::META_UPDATED_AT, $now );
				if ( '' !== $ip ) {
					update_post_meta( $existing, self::META_IP, $ip );
				}

				if ( $previous === $response ) {
					wp_update_post(
						array(
							'ID'         => $existing,
							'post_title' => $name,
						)
					);
					return array(
						'ok'       => true,
						'rsvp_id'  => $existing,
						'action'   => 'unchanged',
						'previous' => $previous,
						'message'  => __( 'Your RSVP is already recorded.', 'zeventra' ),
					);
				}

				update_post_meta( $existing, self::META_RESPONSE, $response );
				update_post_meta( $existing, self::META_RESPONSE_LABEL, $response_label );
				wp_update_post(
					array(
						'ID'         => $existing,
						'post_title' => $name,
					)
				);

				return array(
					'ok'       => true,
					'rsvp_id'  => $existing,
					'action'   => 'updated',
					'previous' => $previous,
					'message'  => __( 'Your RSVP has been updated.', 'zeventra' ),
				);
			}

			$rsvp_id = wp_insert_post(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $name,
					'post_author' => 0,
				),
				true
			);

			if ( is_wp_error( $rsvp_id ) || ! $rsvp_id ) {
				return array(
					'ok'       => false,
					'rsvp_id'  => 0,
					'action'   => 'error',
					'previous' => '',
					'message'  => __( 'Unable to save RSVP. Please try again.', 'zeventra' ),
				);
			}

			update_post_meta( $rsvp_id, self::META_EVENT_ID, $event_id );
			update_post_meta( $rsvp_id, self::META_NAME, $name );
			update_post_meta( $rsvp_id, self::META_EMAIL, $email );
			update_post_meta( $rsvp_id, self::META_EMAIL_KEY, $email_key );
			update_post_meta( $rsvp_id, self::META_RESPONSE, $response );
			update_post_meta( $rsvp_id, self::META_RESPONSE_LABEL, $response_label );
			update_post_meta( $rsvp_id, self::META_SUBMITTED_AT, $now );
			update_post_meta( $rsvp_id, self::META_UPDATED_AT, $now );
			if ( '' !== $ip ) {
				update_post_meta( $rsvp_id, self::META_IP, $ip );
			}

			/**
			 * Fires after a new RSVP is created (not on unchanged/updated).
			 *
			 * @param int $rsvp_id RSVP post ID.
			 */
			do_action( 'zozo_rsvp_created', $rsvp_id );

			return array(
				'ok'       => true,
				'rsvp_id'  => (int) $rsvp_id,
				'action'   => 'created',
				'previous' => '',
				'message'  => __( 'Thank you. Your RSVP has been recorded.', 'zeventra' ),
			);
		}

		/**
		 * Count responses for an event (active + historical option ids).
		 *
		 * Includes legacy yes/maybe/no keys (0 when unused) for older callers.
		 *
		 * @param int $event_id Event ID.
		 * @return array{yes:int,maybe:int,no:int,total:int,by_id:array<string,int>,labels:array<string,string>}
		 */
		public static function get_counts( $event_id ) {
			$event_id = absint( $event_id );
			$counts   = array(
				'yes'    => 0,
				'maybe'  => 0,
				'no'     => 0,
				'total'  => 0,
				'by_id'  => array(),
				'labels' => array(),
			);

			if ( ! $event_id ) {
				return $counts;
			}

			foreach ( self::get_event_options( $event_id ) as $opt ) {
				$counts['by_id'][ $opt['id'] ]  = 0;
				$counts['labels'][ $opt['id'] ] = $opt['label'];
			}
			foreach ( self::get_options_archive( $event_id ) as $aid => $alabel ) {
				if ( ! isset( $counts['by_id'][ $aid ] ) ) {
					$counts['by_id'][ $aid ]  = 0;
					$counts['labels'][ $aid ] = $alabel;
				}
			}
			foreach ( self::legacy_response_labels() as $lid => $llabel ) {
				if ( ! isset( $counts['by_id'][ $lid ] ) ) {
					$counts['by_id'][ $lid ]  = 0;
					$counts['labels'][ $lid ] = $llabel;
				}
			}

			$ids = get_posts(
				array(
					'post_type'              => self::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => 2000,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'             => array(
						array(
							'key'   => self::META_EVENT_ID,
							'value' => $event_id,
						),
					),
				)
			);

			foreach ( $ids as $id ) {
				$response = sanitize_key( (string) get_post_meta( $id, self::META_RESPONSE, true ) );
				if ( '' === $response ) {
					continue;
				}
				if ( ! isset( $counts['by_id'][ $response ] ) ) {
					$counts['by_id'][ $response ]  = 0;
					$counts['labels'][ $response ] = self::resolve_response_label( $response, $event_id, $id );
				}
				++$counts['by_id'][ $response ];
				++$counts['total'];
				if ( isset( $counts[ $response ] ) && is_int( $counts[ $response ] ) ) {
					++$counts[ $response ];
				}
			}

			return $counts;
		}

		/**
		 * List RSVP posts for an event.
		 *
		 * @param int $event_id Event ID.
		 * @param int $limit Max rows.
		 * @return WP_Post[]
		 */
		public static function get_for_event( $event_id, $limit = 100 ) {
			$result = self::query_for_event(
				$event_id,
				array(
					'per_page' => absint( $limit ),
					'page'     => 1,
				)
			);
			return $result['items'];
		}

		/**
		 * Option IDs whose configured or archived labels partially match a search string.
		 *
		 * @param int    $event_id Event ID.
		 * @param string $search   Sanitized search needle.
		 * @return string[]
		 */
		public static function option_ids_matching_label_search( $event_id, $search ) {
			$event_id = absint( $event_id );
			$search   = trim( (string) $search );
			if ( ! $event_id || '' === $search ) {
				return array();
			}

			$ids = array();

			foreach ( self::get_event_options( $event_id ) as $opt ) {
				if ( empty( $opt['id'] ) || empty( $opt['label'] ) ) {
					continue;
				}
				if ( false !== stripos( (string) $opt['label'], $search ) ) {
					$ids[] = (string) $opt['id'];
				}
			}

			foreach ( self::get_options_archive( $event_id ) as $oid => $olabel ) {
				if ( '' === $oid || '' === (string) $olabel ) {
					continue;
				}
				if ( false !== stripos( (string) $olabel, $search ) ) {
					$ids[] = (string) $oid;
				}
			}

			return array_values( array_unique( $ids ) );
		}

		/**
		 * Paginated / searchable RSVP query for an event.
		 *
		 * Search matches name, email, stored response id, snapshot response label,
		 * and active/archived configured labels (via matching option ids).
		 *
		 * @param int   $event_id Event ID.
		 * @param array $args {
		 *     @type int    $page     Page number (1-based).
		 *     @type int    $per_page Rows per page.
		 *     @type string $search   Name / email / response label search.
		 * }
		 * @return array{items:WP_Post[],total:int,pages:int,page:int,per_page:int,search:string}
		 */
		public static function query_for_event( $event_id, $args = array() ) {
			$event_id = absint( $event_id );
			$page     = max( 1, absint( $args['page'] ?? 1 ) );
			$per_page = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
			$search   = isset( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';

			$empty = array(
				'items'    => array(),
				'total'    => 0,
				'pages'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
				'search'   => $search,
			);

			if ( ! $event_id ) {
				return $empty;
			}

			$meta_query = array(
				array(
					'key'   => self::META_EVENT_ID,
					'value' => $event_id,
				),
			);

			if ( '' !== $search ) {
				$or = array(
					array(
						'key'     => self::META_NAME,
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => self::META_EMAIL,
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => self::META_RESPONSE,
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => self::META_RESPONSE_LABEL,
						'value'   => $search,
						'compare' => 'LIKE',
					),
				);

				foreach ( self::option_ids_matching_label_search( $event_id, $search ) as $oid ) {
					$or[] = array(
						'key'     => self::META_RESPONSE,
						'value'   => $oid,
						'compare' => '=',
					);
				}

				$meta_query = array(
					'relation' => 'AND',
					array(
						'key'   => self::META_EVENT_ID,
						'value' => $event_id,
					),
					array_merge(
						array( 'relation' => 'OR' ),
						$or
					),
				);
			}

			$query = new WP_Query(
				array(
					'post_type'              => self::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => $per_page,
					'paged'                  => $page,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'             => $meta_query,
				)
			);

			return array(
				'items'    => $query->posts,
				'total'    => (int) $query->found_posts,
				'pages'    => (int) $query->max_num_pages,
				'page'     => $page,
				'per_page' => $per_page,
				'search'   => $search,
			);
		}
	}

	new Zeventra_EB_RSVP_CPT();
}
