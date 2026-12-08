<?php
/**
 * Centralized shortcode page resolution (Page Templates).
 *
 * Resolves booking, account, and full-calendar pages with Elementor-aware
 * discovery, optional assignments in zozo_eventcalendar, scan/repair, and
 * explicit Create Missing Pages (never on boot).
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Booking_Pages' ) ) {

	/**
	 * Resolve pages that contain plugin shortcodes requiring a dedicated page.
	 */
	class Zeventra_EB_Booking_Pages {

		const SHORTCODE_BOOKING_FORM = 'zozo_event_booking_form';
		const SHORTCODE_PAYMENT      = 'zozo_event_payment';
		const SHORTCODE_SUCCESS      = 'zozo_payment_success';
		const SHORTCODE_LOGIN        = 'zozo_login_form';
		const SHORTCODE_REGISTER     = 'zozo_register_form';
		const SHORTCODE_FULL_CALENDAR = 'event_builder_full_calendar';

		/**
		 * Option keys inside zozo_eventcalendar (page IDs; 0 = automatic).
		 */
		const OPTION_BOOKING_FORM   = 'zozo_booking_form_page';
		const OPTION_PAYMENT        = 'zozo_booking_payment_page';
		const OPTION_SUCCESS        = 'zozo_booking_success_page';
		const OPTION_LOGIN          = 'zozo_login_page';
		const OPTION_REGISTER       = 'zozo_register_page';
		const OPTION_FULL_CALENDAR  = 'zozo_full_calendar_page';

		/**
		 * Separate migration marker option (not inside zozo_eventcalendar).
		 */
		const MIGRATION_OPTION = 'zozo_eb_booking_pages_migration';

		/**
		 * Migration schema version.
		 */
		const MIGRATION_VERSION = 1;

		/**
		 * Transient key for one-time admin feedback after migration/repair/create.
		 */
		const NOTICE_TRANSIENT = 'zozo_eb_booking_pages_notice';

		/**
		 * Request-level page ID cache (shortcode => page ID).
		 *
		 * @var array<string,int>
		 */
		private static $page_id_cache = array();

		/**
		 * Request-level map of active page ID => admin role labels.
		 *
		 * @var array<int,string[]>|null
		 */
		private static $admin_role_label_map = null;

		/**
		 * Whether admin hooks were registered.
		 *
		 * @var bool
		 */
		private static $hooks_registered = false;

		/**
		 * Register admin health notices, Pages list labels, migration, and repair.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			if ( self::$hooks_registered ) {
				return;
			}
			self::$hooks_registered = true;
			add_action( 'admin_init', array( __CLASS__, 'maybe_run_migration' ) );
			add_action( 'admin_notices', array( __CLASS__, 'render_admin_notices' ) );
			add_filter( 'display_post_states', array( __CLASS__, 'filter_display_post_states' ), 10, 2 );
			add_action( 'admin_post_zeventra_repair_booking_pages', array( __CLASS__, 'handle_repair_request' ) );
			add_action( 'admin_post_zeventra_create_page_templates', array( __CLASS__, 'handle_create_request' ) );
		}

		/**
		 * Page Templates role registry (assignable dedicated pages only).
		 *
		 * Roles intentionally omitted (embed anywhere): zozo_user_button,
		 * zozo_event_rsvp_form, zeventra_grid_view, zeventra_list_view, zozo_events_map.
		 *
		 * @return array<string,array<string,mixed>> Primary shortcode => role meta.
		 */
		public static function get_roles() {
			return array(
				self::SHORTCODE_BOOKING_FORM  => array(
					'option_key'      => self::OPTION_BOOKING_FORM,
					'shortcodes'      => array( self::SHORTCODE_BOOKING_FORM ),
					'label'           => __( 'Booking Form Page', 'zeventra' ),
					'list_label'      => __( 'Booking Page', 'zeventra' ),
					'default_title'   => __( 'Booking', 'zeventra' ),
					'group'           => 'booking',
				),
				self::SHORTCODE_PAYMENT       => array(
					'option_key'      => self::OPTION_PAYMENT,
					'shortcodes'      => array( self::SHORTCODE_PAYMENT ),
					'label'           => __( 'Payment Page', 'zeventra' ),
					'list_label'      => __( 'Payment Page', 'zeventra' ),
					'default_title'   => __( 'Payment', 'zeventra' ),
					'group'           => 'booking',
				),
				self::SHORTCODE_SUCCESS       => array(
					'option_key'      => self::OPTION_SUCCESS,
					'shortcodes'      => array( self::SHORTCODE_SUCCESS ),
					'label'           => __( 'Booking Confirmation Page', 'zeventra' ),
					'list_label'      => __( 'Confirmation Page', 'zeventra' ),
					'default_title'   => __( 'Booking Confirmation', 'zeventra' ),
					'group'           => 'booking',
				),
				self::SHORTCODE_LOGIN         => array(
					'option_key'      => self::OPTION_LOGIN,
					'shortcodes'      => array( self::SHORTCODE_LOGIN ),
					'label'           => __( 'Login Page', 'zeventra' ),
					'list_label'      => __( 'Login Page', 'zeventra' ),
					'default_title'   => __( 'Login', 'zeventra' ),
					'group'           => 'account',
				),
				self::SHORTCODE_REGISTER      => array(
					'option_key'      => self::OPTION_REGISTER,
					'shortcodes'      => array( self::SHORTCODE_REGISTER ),
					'label'           => __( 'Registration Page', 'zeventra' ),
					'list_label'      => __( 'Registration Page', 'zeventra' ),
					'default_title'   => __( 'Register', 'zeventra' ),
					'group'           => 'account',
				),
				self::SHORTCODE_FULL_CALENDAR => array(
					'option_key'      => self::OPTION_FULL_CALENDAR,
					'shortcodes'      => array( 'event_builder_full_calendar', 'event_builder_full_calendar2' ),
					'label'           => __( 'Full Calendar Page', 'zeventra' ),
					'list_label'      => __( 'Full Calendar Page', 'zeventra' ),
					'default_title'   => __( 'Full Calendar', 'zeventra' ),
					'group'           => 'calendar',
				),
			);
		}

		/**
		 * Accepted shortcode tags for a role (primary or aliases).
		 *
		 * @param string $shortcode Primary shortcode / role key.
		 * @return string[]
		 */
		public static function get_accepted_shortcodes( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			$roles     = self::get_roles();
			if ( isset( $roles[ $shortcode ]['shortcodes'] ) && is_array( $roles[ $shortcode ]['shortcodes'] ) ) {
				return array_values( array_filter( array_map( 'sanitize_key', $roles[ $shortcode ]['shortcodes'] ) ) );
			}
			return $shortcode ? array( $shortcode ) : array();
		}

		/**
		 * Whether a page satisfies a role (any accepted shortcode).
		 *
		 * @param WP_Post|int $page      Page object or ID.
		 * @param string      $shortcode Primary role shortcode.
		 * @return bool
		 */
		public static function page_matches_role( $page, $shortcode ) {
			foreach ( self::get_accepted_shortcodes( $shortcode ) as $tag ) {
				if ( self::page_contains_shortcode( $page, $tag ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Reset request cache (tests only).
		 *
		 * @return void
		 */
		public static function reset_cache_for_tests() {
			self::$page_id_cache        = array();
			self::$admin_role_label_map = null;
		}

		/**
		 * Admin list labels for active booking roles (shortcode => label).
		 *
		 * @return array<string,string>
		 */
		public static function get_role_labels() {
			$labels = array();
			foreach ( self::get_roles() as $shortcode => $role ) {
				$labels[ $shortcode ] = isset( $role['list_label'] ) ? (string) $role['list_label'] : (string) $shortcode;
			}
			return $labels;
		}

		/**
		 * Build request-cached map of resolved page ID => unique role labels.
		 *
		 * Only the active page for each role (valid assignment or discovery) is
		 * labeled so other matching pages are not implied to be in use.
		 *
		 * @return array<int,string[]>
		 */
		private static function get_admin_role_label_map() {
			if ( null !== self::$admin_role_label_map ) {
				return self::$admin_role_label_map;
			}

			$map = array();

			foreach ( self::get_role_labels() as $shortcode => $label ) {
				$page_id = self::get_page_id( $shortcode );
				if ( $page_id < 1 ) {
					continue;
				}

				if ( ! isset( $map[ $page_id ] ) ) {
					$map[ $page_id ] = array();
				}

				if ( ! in_array( $label, $map[ $page_id ], true ) ) {
					$map[ $page_id ][] = $label;
				}
			}

			self::$admin_role_label_map = $map;
			return self::$admin_role_label_map;
		}

		/**
		 * Role labels for a page in the admin Pages list (active roles only).
		 *
		 * @param int $page_id Page ID.
		 * @return string[]
		 */
		public static function get_admin_page_role_labels( $page_id ) {
			$page_id = absint( $page_id );
			if ( ! $page_id ) {
				return array();
			}

			$map = self::get_admin_role_label_map();
			return isset( $map[ $page_id ] ) ? $map[ $page_id ] : array();
		}

		/**
		 * Append booking-role labels beside page titles (Pages list).
		 *
		 * @param string[] $post_states Existing states.
		 * @param WP_Post  $post        Post object.
		 * @return string[]
		 */
		public static function filter_display_post_states( $post_states, $post ) {
			if ( ! is_array( $post_states ) ) {
				$post_states = array();
			}

			if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
				return $post_states;
			}

			if ( ! is_admin() ) {
				return $post_states;
			}

			$labels = self::get_admin_page_role_labels( (int) $post->ID );
			foreach ( $labels as $label ) {
				$key = 'zeventra_' . sanitize_key( $label );
				$post_states[ $key ] = $label;
			}

			return $post_states;
		}

		/**
		 * Shortcode => option key map.
		 *
		 * @return array<string,string>
		 */
		public static function get_option_keys() {
			$keys = array();
			foreach ( self::get_roles() as $shortcode => $role ) {
				if ( ! empty( $role['option_key'] ) ) {
					$keys[ $shortcode ] = (string) $role['option_key'];
				}
			}
			return $keys;
		}

		/**
		 * Human label for a shortcode assignment setting.
		 *
		 * @param string $shortcode Shortcode tag.
		 * @return string
		 */
		public static function get_setting_label( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			$roles     = self::get_roles();
			if ( isset( $roles[ $shortcode ]['label'] ) ) {
				return (string) $roles[ $shortcode ]['label'];
			}
			return $shortcode;
		}

		/**
		 * Default published page title when creating a missing page for a role.
		 *
		 * @param string $shortcode Primary role shortcode.
		 * @return string
		 */
		public static function get_default_page_title( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			$roles     = self::get_roles();
			if ( isset( $roles[ $shortcode ]['default_title'] ) ) {
				return (string) $roles[ $shortcode ]['default_title'];
			}
			return self::get_setting_label( $shortcode );
		}

		/**
		 * Plugin options array (zozo_eventcalendar).
		 *
		 * @return array<string,mixed>
		 */
		private static function get_plugin_options() {
			$opts = get_option( 'zozo_eventcalendar', array() );
			return is_array( $opts ) ? $opts : array();
		}

		/**
		 * Explicitly assigned page ID for a shortcode (0 = automatic).
		 *
		 * @param string $shortcode Shortcode tag.
		 * @return int
		 */
		public static function get_assigned_page_id( $shortcode ) {
			$keys = self::get_option_keys();
			$shortcode = sanitize_key( (string) $shortcode );
			if ( ! isset( $keys[ $shortcode ] ) ) {
				return 0;
			}

			$opts = self::get_plugin_options();
			$key  = $keys[ $shortcode ];
			return isset( $opts[ $key ] ) ? absint( $opts[ $key ] ) : 0;
		}

		/**
		 * Whether a page contains a shortcode (classic or Elementor).
		 *
		 * @param WP_Post|int $page      Page object or ID.
		 * @param string      $shortcode Shortcode tag.
		 * @return bool
		 */
		public static function page_contains_shortcode( $page, $shortcode ) {
			if ( is_numeric( $page ) ) {
				$page = get_post( absint( $page ) );
			}

			if ( ! $page instanceof WP_Post ) {
				return false;
			}

			$shortcode = sanitize_key( (string) $shortcode );
			if ( '' === $shortcode ) {
				return false;
			}

			if ( function_exists( 'zozo_page_contains_shortcode' ) ) {
				return (bool) zozo_page_contains_shortcode( $page, $shortcode );
			}

			if ( has_shortcode( $page->post_content, $shortcode ) ) {
				return true;
			}

			$elementor = get_post_meta( $page->ID, '_elementor_data', true );
			if ( is_array( $elementor ) ) {
				$elementor = wp_json_encode( $elementor );
			}

			return is_string( $elementor ) && '' !== $elementor && false !== strpos( $elementor, $shortcode );
		}

		/**
		 * Validate an explicit page assignment.
		 *
		 * @param int    $page_id   Page ID.
		 * @param string $shortcode Expected shortcode.
		 * @return array{valid:bool,reason:string,message:string}
		 */
		public static function validate_assigned_page( $page_id, $shortcode ) {
			$page_id   = absint( $page_id );
			$shortcode = sanitize_key( (string) $shortcode );

			if ( ! $page_id ) {
				return array(
					'valid'   => false,
					'reason'  => 'malformed',
					'message' => __( 'Stored page ID is missing or invalid.', 'zeventra' ),
				);
			}

			$post = get_post( $page_id );
			if ( ! $post ) {
				return array(
					'valid'   => false,
					'reason'  => 'missing',
					'message' => __( 'The selected page no longer exists. Choose another page or use automatic detection.', 'zeventra' ),
				);
			}

			if ( 'page' !== $post->post_type ) {
				return array(
					'valid'   => false,
					'reason'  => 'wrong_type',
					'message' => __( 'The selected item is not a WordPress page.', 'zeventra' ),
				);
			}

			if ( 'trash' === $post->post_status ) {
				return array(
					'valid'   => false,
					'reason'  => 'trashed',
					'message' => __( 'The selected page is in the trash. Restore it or choose another page.', 'zeventra' ),
				);
			}

			if ( 'publish' !== $post->post_status ) {
				return array(
					'valid'   => false,
					'reason'  => 'unpublished',
					'message' => __( 'The selected page is not published. Publish it or choose another page.', 'zeventra' ),
				);
			}

			if ( ! self::page_matches_role( $post, $shortcode ) ) {
				$tags = self::get_accepted_shortcodes( $shortcode );
				$tag_list = implode( '] / [', $tags );
				return array(
					'valid'   => false,
					'reason'  => 'missing_shortcode',
					'message' => sprintf(
						/* translators: %s: shortcode tag(s) */
						__( 'The selected page does not contain [%s] in classic content or Elementor data. Add the shortcode or choose another page.', 'zeventra' ),
						$tag_list
					),
				);
			}

			return array(
				'valid'   => true,
				'reason'  => '',
				'message' => __( 'Valid — the selected page is published and contains the required shortcode.', 'zeventra' ),
			);
		}

		/**
		 * Assignment health for admin UI.
		 *
		 * @param string $shortcode Shortcode tag.
		 * @return array{status:string,page_id:int,message:string,reason:string,match_count:int}
		 */
		public static function get_assignment_health( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			$assigned  = self::get_assigned_page_id( $shortcode );

			if ( $assigned > 0 ) {
				$check = self::validate_assigned_page( $assigned, $shortcode );
				if ( $check['valid'] ) {
					return array(
						'status'      => 'valid',
						'page_id'     => $assigned,
						'reason'      => '',
						'message'     => $check['message'],
						'match_count' => 1,
					);
				}

				return array(
					'status'      => 'invalid',
					'page_id'     => $assigned,
					'reason'      => $check['reason'],
					'message'     => $check['message'],
					'match_count' => count( self::find_page_ids( $shortcode ) ),
				);
			}

			$ids   = self::find_page_ids( $shortcode );
			$count = count( $ids );

			if ( $count > 1 ) {
				return array(
					'status'      => 'ambiguous',
					'page_id'     => 0,
					'reason'      => 'multiple_matches',
					'message'     => sprintf(
						/* translators: %d: number of matching pages */
						__( 'Automatic detection — %d matching pages found. Select the intended page in Page Templates settings.', 'zeventra' ),
						$count
					),
					'match_count' => $count,
				);
			}

			if ( 0 === $count ) {
				$tags = implode( '] / [', self::get_accepted_shortcodes( $shortcode ) );
				return array(
					'status'      => 'missing',
					'page_id'     => 0,
					'reason'      => 'no_match',
					'message'     => sprintf(
						/* translators: %s: shortcode tag(s) */
						__( 'No published page contains [%s]. Create a page, add the shortcode (classic or Elementor), publish it, then select it here — or use Create Missing Pages.', 'zeventra' ),
						$tags
					),
					'match_count' => 0,
				);
			}

			return array(
				'status'      => 'automatic',
				'page_id'     => 0,
				'reason'      => '',
				'message'     => __( 'Automatic detection — no explicit page assigned (one matching page will be used).', 'zeventra' ),
				'match_count' => 1,
			);
		}

		/**
		 * Settings field description with current health status.
		 *
		 * @param string $shortcode Shortcode tag.
		 * @param string $base      Base help text.
		 * @return string
		 */
		public static function get_field_description( $shortcode, $base ) {
			$health = self::get_assignment_health( $shortcode );
			$status = $health['status'];

			$badges = array(
				'automatic' => __( 'Status: Automatic detection', 'zeventra' ),
				'valid'     => __( 'Status: Valid', 'zeventra' ),
				'invalid'   => __( 'Status: Invalid', 'zeventra' ),
				'ambiguous' => __( 'Status: Multiple matching pages', 'zeventra' ),
				'missing'   => __( 'Status: No matching page', 'zeventra' ),
			);
			$badge = isset( $badges[ $status ] ) ? $badges[ $status ] : __( 'Status: Unknown', 'zeventra' );

			return $base . ' ' . $badge . ' — ' . $health['message'];
		}

		/**
		 * Whether the one-time Phase 3 migration has completed.
		 *
		 * @return bool
		 */
		public static function is_migration_complete() {
			$data = get_option( self::MIGRATION_OPTION, array() );
			if ( ! is_array( $data ) ) {
				return false;
			}
			$version = isset( $data['version'] ) ? absint( $data['version'] ) : 0;
			return $version >= self::MIGRATION_VERSION && ! empty( $data['completed'] );
		}

		/**
		 * Run migration once from admin_init when appropriate.
		 *
		 * @return void
		 */
		public static function maybe_run_migration() {
			if ( ! is_admin() || wp_doing_ajax() ) {
				return;
			}

			if (
				! current_user_can( 'manage_event_settings' )
				&& ! current_user_can( 'manage_options' )
			) {
				return;
			}

			if ( self::is_migration_complete() ) {
				return;
			}

			self::run_migration();
		}

		/**
		 * Idempotent Phase 3 migration.
		 *
		 * Assigns only when a role has no stored page ID (>0) and exactly one
		 * eligible published match. Never overwrites valid or invalid explicit IDs.
		 *
		 * @param bool $force Re-run even if marker is set (tests only).
		 * @return array<string,mixed> Result payload.
		 */
		public static function run_migration( $force = false ) {
			if ( ! $force && self::is_migration_complete() ) {
				$data = get_option( self::MIGRATION_OPTION, array() );
				return is_array( $data ) ? $data : array( 'completed' => true, 'skipped' => true );
			}

			$result = self::apply_assignment_scan( 'migration' );

			$payload = array(
				'version'      => self::MIGRATION_VERSION,
				'completed'    => true,
				'completed_at' => time(),
				'source'       => 'migration',
				'roles'        => $result['roles'],
				'assigned'     => $result['assigned'],
				'changed'      => $result['changed'],
			);

			update_option( self::MIGRATION_OPTION, $payload, false );

			if ( $result['changed'] || $result['needs_attention'] ) {
				set_transient(
					self::NOTICE_TRANSIENT,
					array(
						'type'    => 'migration',
						'roles'   => $result['roles'],
						'changed' => $result['changed'],
						'assigned'=> $result['assigned'],
					),
					WEEK_IN_SECONDS
				);
			}

			self::reset_cache_for_tests();
			return $payload;
		}

		/**
		 * Explicit repair scan (admin-post). Same assignment rules as migration.
		 *
		 * @return array<string,mixed>
		 */
		public static function run_repair() {
			$result = self::apply_assignment_scan( 'repair' );

			set_transient(
				self::NOTICE_TRANSIENT,
				array(
					'type'     => 'repair',
					'roles'    => $result['roles'],
					'changed'  => $result['changed'],
					'assigned' => $result['assigned'],
				),
				WEEK_IN_SECONDS
			);

			self::reset_cache_for_tests();
			return $result;
		}

		/**
		 * Shared unique-match assignment scan for migration and repair.
		 *
		 * @param string $source migration|repair.
		 * @return array{roles:array,changed:bool,assigned:int,needs_attention:bool}
		 */
		private static function apply_assignment_scan( $source ) {
			$opts    = self::get_plugin_options();
			$roles   = array();
			$changed = false;
			$assigned_count = 0;
			$needs_attention = false;

			foreach ( self::get_option_keys() as $shortcode => $option_key ) {
				$current = isset( $opts[ $option_key ] ) ? absint( $opts[ $option_key ] ) : 0;
				$ids     = self::find_page_ids( $shortcode );
				$count   = count( $ids );
				$label   = self::get_setting_label( $shortcode );

				if ( $current > 0 ) {
					$check = self::validate_assigned_page( $current, $shortcode );
					if ( $check['valid'] ) {
						$roles[ $shortcode ] = array(
							'action'      => 'preserved_valid',
							'page_id'     => $current,
							'match_count' => $count,
							'message'     => sprintf(
								/* translators: %s: setting label */
								__( '%s: existing valid assignment preserved.', 'zeventra' ),
								$label
							),
						);
						continue;
					}

					$needs_attention = true;
					$roles[ $shortcode ] = array(
						'action'      => 'preserved_invalid',
						'page_id'     => $current,
						'match_count' => $count,
						'message'     => sprintf(
							/* translators: 1: setting label, 2: reason */
							__( '%1$s: invalid assignment left unchanged (%2$s). Choose a replacement in Page Templates settings.', 'zeventra' ),
							$label,
							$check['message']
						),
					);
					continue;
				}

				if ( 1 === $count ) {
					$page_id = (int) $ids[0];
					$opts[ $option_key ] = (string) $page_id;
					$changed = true;
					++$assigned_count;
					$roles[ $shortcode ] = array(
						'action'      => 'assigned',
						'page_id'     => $page_id,
						'match_count' => 1,
						'message'     => sprintf(
							/* translators: 1: setting label, 2: page title */
							__( '%1$s: assigned “%2$s” (unique matching page).', 'zeventra' ),
							$label,
							get_the_title( $page_id ) ? get_the_title( $page_id ) : (string) $page_id
						),
					);
					continue;
				}

				if ( $count > 1 ) {
					$needs_attention = true;
					$roles[ $shortcode ] = array(
						'action'      => 'ambiguous',
						'page_id'     => 0,
						'match_count' => $count,
						'message'     => sprintf(
							/* translators: 1: setting label, 2: match count */
							__( '%1$s: %2$d matching pages found — left unassigned. Select the intended page in Page Templates settings.', 'zeventra' ),
							$label,
							$count
						),
					);
					continue;
				}

				$needs_attention = true;
				$roles[ $shortcode ] = array(
					'action'      => 'missing',
					'page_id'     => 0,
					'match_count' => 0,
					'message'     => sprintf(
						/* translators: 1: setting label, 2: shortcode */
						__( '%1$s: no published page contains [%2$s]. Create a page with the shortcode, publish it, then select it here — or use Create Missing Pages.', 'zeventra' ),
						$label,
						$shortcode
					),
				);
			}

			if ( $changed ) {
				update_option( 'zozo_eventcalendar', $opts );
			}

			return array(
				'roles'           => $roles,
				'changed'         => $changed,
				'assigned'        => $assigned_count,
				'needs_attention' => $needs_attention,
				'source'          => $source,
			);
		}

		/**
		 * Handle admin-post repair request.
		 *
		 * @return void
		 */
		public static function handle_repair_request() {
			if (
				! current_user_can( 'manage_event_settings' )
				&& ! current_user_can( 'manage_options' )
			) {
				wp_die( esc_html__( 'You do not have permission to repair booking page assignments.', 'zeventra' ) );
			}

			check_admin_referer( 'zeventra_repair_booking_pages' );

			self::run_repair();

			$redirect = add_query_arg(
				array(
					'page'                         => 'zeventra-settings',
					'zeventra_booking_pages_repair' => '1',
				),
				admin_url( 'admin.php' )
			);

			wp_safe_redirect( $redirect );
			exit;
		}

		/**
		 * HTML for Payment Settings → Booking Pages repair control (nonce URL, not a form).
		 *
		 * Safe inside the main settings form markup: uses an <a class="button"> only,
		 * so Save Settings and repair stay independent and forms are not nested.
		 *
		 * @return string
		 */
		public static function get_repair_field_description() {
			$intro = __(
				'Scan published pages for Page Templates shortcodes. Assigns a page only when exactly one published match exists and the role has no valid explicit selection. Never creates pages or overwrites valid/invalid assignments. Ambiguous roles must be selected manually; missing roles can use Create Missing Pages.',
				'zeventra'
			);

			if (
				! current_user_can( 'manage_event_settings' )
				&& ! current_user_can( 'manage_options' )
			) {
				return esc_html( $intro );
			}

			$repair_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=zeventra_repair_booking_pages' ),
				'zeventra_repair_booking_pages'
			);

			return esc_html( $intro )
				. ' <a class="button button-secondary zeventra-booking-pages-repair" href="' . esc_url( $repair_url ) . '">'
				. esc_html__( 'Scan and repair assignments', 'zeventra' )
				. '</a>';
		}

		/**
		 * HTML for Page Templates → Create Missing Pages (nonce URL, not a form).
		 *
		 * @return string
		 */
		public static function get_create_field_description() {
			$intro = __(
				'Creates a published page only for roles with no matching published page and no valid assignment. Uses a role-specific title and the required shortcode. Never overwrites page content or existing assignments. Repeated runs skip roles that already have a page. Requires confirmation.',
				'zeventra'
			);

			if (
				! current_user_can( 'manage_event_settings' )
				&& ! current_user_can( 'manage_options' )
			) {
				return esc_html( $intro );
			}

			$create_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=zeventra_create_page_templates' ),
				'zeventra_create_page_templates'
			);

			$confirm = esc_js(
				__( 'Create missing Page Templates pages now? Existing pages and assignments will not be changed.', 'zeventra' )
			);

			return esc_html( $intro )
				. ' <a class="button button-secondary zeventra-page-templates-create" href="' . esc_url( $create_url ) . '" onclick="return confirm(\'' . $confirm . '\');">'
				. esc_html__( 'Create Missing Pages', 'zeventra' )
				. '</a>';
		}

		/**
		 * Create published pages for roles that are fully missing (no matches, no valid assignment).
		 *
		 * @return array<string,mixed>
		 */
		public static function run_create_missing_pages() {
			$opts    = self::get_plugin_options();
			$roles   = array();
			$created = 0;
			$changed = false;

			foreach ( self::get_option_keys() as $shortcode => $option_key ) {
				$label   = self::get_setting_label( $shortcode );
				$current = isset( $opts[ $option_key ] ) ? absint( $opts[ $option_key ] ) : 0;
				$ids     = self::find_page_ids( $shortcode );
				$count   = count( $ids );

				if ( $current > 0 ) {
					$check = self::validate_assigned_page( $current, $shortcode );
					$roles[ $shortcode ] = array(
						'action'  => $check['valid'] ? 'skipped_assigned' : 'skipped_invalid',
						'page_id' => $current,
						'message' => sprintf(
							/* translators: %s: setting label */
							__( '%s: existing assignment left unchanged.', 'zeventra' ),
							$label
						),
					);
					continue;
				}

				if ( $count > 1 ) {
					$roles[ $shortcode ] = array(
						'action'      => 'skipped_ambiguous',
						'page_id'     => 0,
						'match_count' => $count,
						'message'     => sprintf(
							/* translators: 1: setting label, 2: match count */
							__( '%1$s: %2$d matching pages found — select one in Page Templates (no page created).', 'zeventra' ),
							$label,
							$count
						),
					);
					continue;
				}

				if ( 1 === $count ) {
					$page_id = (int) $ids[0];
					$opts[ $option_key ] = (string) $page_id;
					$changed = true;
					$roles[ $shortcode ] = array(
						'action'  => 'assigned_existing',
						'page_id' => $page_id,
						'message' => sprintf(
							/* translators: 1: setting label, 2: page title */
							__( '%1$s: assigned existing page “%2$s” (unique match).', 'zeventra' ),
							$label,
							get_the_title( $page_id ) ? get_the_title( $page_id ) : (string) $page_id
						),
					);
					continue;
				}

				$title     = self::get_default_page_title( $shortcode );
				$content   = '[' . $shortcode . ']';
				$new_id    = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => $title,
						'post_content' => $content,
					),
					true
				);

				if ( is_wp_error( $new_id ) || ! $new_id ) {
					$roles[ $shortcode ] = array(
						'action'  => 'create_failed',
						'page_id' => 0,
						'message' => sprintf(
							/* translators: %s: setting label */
							__( '%s: page creation failed.', 'zeventra' ),
							$label
						),
					);
					continue;
				}

				$new_id = (int) $new_id;
				$opts[ $option_key ] = (string) $new_id;
				$changed = true;
				++$created;
				$roles[ $shortcode ] = array(
					'action'  => 'created',
					'page_id' => $new_id,
					'message' => sprintf(
						/* translators: 1: setting label, 2: page title, 3: shortcode */
						__( '%1$s: created “%2$s” with [%3$s].', 'zeventra' ),
						$label,
						$title,
						$shortcode
					),
				);
			}

			if ( $changed ) {
				update_option( 'zozo_eventcalendar', $opts );
			}

			set_transient(
				self::NOTICE_TRANSIENT,
				array(
					'type'     => 'create',
					'roles'    => $roles,
					'changed'  => $changed,
					'assigned' => $created,
					'created'  => $created,
				),
				WEEK_IN_SECONDS
			);

			self::reset_cache_for_tests();

			return array(
				'roles'   => $roles,
				'changed' => $changed,
				'created' => $created,
			);
		}

		/**
		 * Handle admin-post create-missing-pages request.
		 *
		 * @return void
		 */
		public static function handle_create_request() {
			if (
				! current_user_can( 'manage_event_settings' )
				&& ! current_user_can( 'manage_options' )
			) {
				wp_die( esc_html__( 'You do not have permission to create Page Templates pages.', 'zeventra' ) );
			}

			check_admin_referer( 'zeventra_create_page_templates' );

			self::run_create_missing_pages();

			$redirect = add_query_arg(
				array(
					'page'                            => 'zeventra-settings',
					'zeventra_page_templates_created'  => '1',
				),
				admin_url( 'admin.php' )
			);

			wp_safe_redirect( $redirect );
			exit;
		}

		/**
		 * Select choices: automatic + eligible pages (+ current invalid assignment).
		 *
		 * @param string $shortcode Shortcode tag.
		 * @return array<string,string>
		 */
		public static function get_page_choices( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			$choices   = array(
				'0' => __( 'Use automatic detection', 'zeventra' ),
			);

			if ( ! function_exists( 'get_posts' ) ) {
				return $choices;
			}

			foreach ( self::find_page_ids( $shortcode ) as $page_id ) {
				$title = get_the_title( $page_id );
				$choices[ (string) $page_id ] = $title
					? $title
					: sprintf(
						/* translators: %d: page ID */
						__( 'Page #%d', 'zeventra' ),
						$page_id
					);
			}

			$assigned = self::get_assigned_page_id( $shortcode );
			if ( $assigned && ! isset( $choices[ (string) $assigned ] ) ) {
				$post  = get_post( $assigned );
				$label = ( $post && 'page' === $post->post_type )
					? get_the_title( $assigned )
					: sprintf(
						/* translators: %d: page ID */
						__( 'Missing page #%d', 'zeventra' ),
						$assigned
					);
				if ( ! $label ) {
					$label = sprintf(
						/* translators: %d: page ID */
						__( 'Page #%d', 'zeventra' ),
						$assigned
					);
				}
				$choices[ (string) $assigned ] = $label . ' ' . __( '(invalid)', 'zeventra' );
			}

			return $choices;
		}

		/**
		 * Resolve page ID: valid assignment → discovery → 0.
		 *
		 * Invalid explicit assignments fall back to discovery for frontend
		 * continuity; administrators are warned via health status / notices.
		 *
		 * @param string $shortcode Shortcode tag.
		 * @return int Page ID or 0.
		 */
		public static function get_page_id( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			if ( '' === $shortcode ) {
				return 0;
			}

			if ( isset( self::$page_id_cache[ $shortcode ] ) ) {
				return (int) self::$page_id_cache[ $shortcode ];
			}

			$found    = 0;
			$assigned = self::get_assigned_page_id( $shortcode );

			if ( $assigned > 0 ) {
				$check = self::validate_assigned_page( $assigned, $shortcode );
				if ( $check['valid'] ) {
					$found = $assigned;
				}
			}

			if ( ! $found ) {
				$ids   = self::find_page_ids( $shortcode );
				$found = ! empty( $ids ) ? (int) $ids[0] : 0;
			}

			if ( $found && function_exists( 'zozo_localize_page_id' ) ) {
				$found = (int) zozo_localize_page_id( $found );
			}

			self::$page_id_cache[ $shortcode ] = $found;
			return $found;
		}

		/**
		 * All published page IDs containing the shortcode (date DESC).
		 *
		 * @param string $shortcode Shortcode tag.
		 * @return int[]
		 */
		public static function find_page_ids( $shortcode ) {
			$shortcode = sanitize_key( (string) $shortcode );
			if ( '' === $shortcode ) {
				return array();
			}

			$pages = get_posts(
				array(
					'post_type'              => 'page',
					'post_status'            => 'publish',
					'posts_per_page'         => -1,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
				)
			);

			$ids = array();
			foreach ( $pages as $page ) {
				if ( self::page_matches_role( $page, $shortcode ) ) {
					$ids[] = (int) $page->ID;
				}
			}

			return $ids;
		}

		/**
		 * Booking form page ID.
		 *
		 * @return int
		 */
		public static function get_booking_form_page_id() {
			return self::get_page_id( self::SHORTCODE_BOOKING_FORM );
		}

		/**
		 * Payment page ID.
		 *
		 * @return int
		 */
		public static function get_payment_page_id() {
			return self::get_page_id( self::SHORTCODE_PAYMENT );
		}

		/**
		 * Payment success page ID.
		 *
		 * @return int
		 */
		public static function get_success_page_id() {
			return self::get_page_id( self::SHORTCODE_SUCCESS );
		}

		/**
		 * Booking form URL with event_id and qty query args.
		 *
		 * @param int $event_id Event ID.
		 * @param int $qty      Ticket quantity.
		 * @return string Empty when no page or invalid event.
		 */
		public static function get_booking_form_url( $event_id, $qty = 1 ) {
			$event_id = absint( $event_id );
			$qty      = max( 1, absint( $qty ) );

			if ( ! $event_id ) {
				return '';
			}

			$page_id = self::get_booking_form_page_id();
			if ( ! $page_id ) {
				return '';
			}

			$permalink = get_permalink( $page_id );
			if ( ! $permalink ) {
				return '';
			}

			return add_query_arg(
				array(
					'event_id' => $event_id,
					'qty'      => $qty,
				),
				$permalink
			);
		}

		/**
		 * Admin notices: one-time migration/repair feedback + invalid assignments.
		 *
		 * @return void
		 */
		public static function render_admin_notices() {
			if (
				! current_user_can( 'manage_event_settings' )
				&& ! current_user_can( 'manage_options' )
			) {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( 'zeventra-settings' !== $page ) {
				return;
			}

			$flash = get_transient( self::NOTICE_TRANSIENT );
			if ( is_array( $flash ) ) {
				delete_transient( self::NOTICE_TRANSIENT );
				$type    = isset( $flash['type'] ) ? $flash['type'] : '';
				$changed = ! empty( $flash['changed'] );
				$roles   = isset( $flash['roles'] ) && is_array( $flash['roles'] ) ? $flash['roles'] : array();

				$class = $changed ? 'notice-success' : 'notice-info';
				if ( 'create' === $type ) {
					$title = $changed
						? __( 'Page Templates: missing pages created or assigned.', 'zeventra' )
						: __( 'Page Templates: no pages needed creating.', 'zeventra' );
				} elseif ( 'repair' === $type ) {
					$title = $changed
						? __( 'Page Templates repair completed with updates.', 'zeventra' )
						: __( 'Page Templates repair completed with no assignment changes.', 'zeventra' );
				} else {
					$title = $changed
						? __( 'Page Templates migration completed with updates.', 'zeventra' )
						: __( 'Page Templates migration completed.', 'zeventra' );
				}

				echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p><strong>' . esc_html( $title ) . '</strong></p><ul>';
				foreach ( $roles as $role_row ) {
					if ( empty( $role_row['message'] ) ) {
						continue;
					}
					echo '<li>' . esc_html( (string) $role_row['message'] ) . '</li>';
				}
				echo '</ul></div>';
			}

			foreach ( self::get_option_keys() as $shortcode => $option_key ) {
				$health = self::get_assignment_health( $shortcode );
				if ( 'invalid' !== $health['status'] ) {
					continue;
				}

				$label = self::get_setting_label( $shortcode );
				echo '<div class="notice notice-warning is-dismissible"><p>';
				echo esc_html(
					sprintf(
						/* translators: 1: setting label, 2: reason */
						__( 'Zeventra page assignment “%1$s” is invalid: %2$s Open Page Templates to fix it.', 'zeventra' ),
						$label,
						$health['message']
					)
				);
				echo '</p></div>';
			}
		}
	}

	Zeventra_EB_Booking_Pages::register_hooks();
}
