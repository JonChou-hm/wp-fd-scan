<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Legacy file name.
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wbcomdesigns.com/
 * @since      1.0.0
 *
 * @package    Bp_Checkins
 * @subpackage Bp_Checkins/public
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Bpchk_Checkins_Public' ) ) :

	/**
	 * The public-facing functionality of the plugin.
	 *
	 * Defines the plugin name, version, and two examples hooks for how to
	 * enqueue the admin-specific stylesheet and JavaScript.
	 *
	 * @package    Bp_Checkins
	 * @subpackage Bp_Checkins/public
	 * @author     Wbcom Designs <admin@wbcomdesigns.com>
	 */
	class Bpchk_Checkins_Public {

		/**
		 * The ID of this plugin.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      string    $plugin_name    The ID of this plugin.
		 */
		private $plugin_name;

		/**
		 * The version of this plugin.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      string    $version    The current version of this plugin.
		 */
		private $version;

		/**
		 * The version of this plugin.
		 *
		 * @since    1.0.0
		 * @access   public
		 * @var      object    $bpchk_globals    The plugin settings.
		 */
		public $bpchk_globals;

		/**
		 * Initialize the class and set its properties.
		 *
		 * @since    1.0.0
		 * @param      string $plugin_name       The name of the plugin.
		 * @param      string $version    The version of this plugin.
		 */
		public function __construct( $plugin_name, $version ) {
			global $bpchk_globals;
			$this->plugin_name   = $plugin_name;
			$this->version       = $version;
			$this->bpchk_globals = &$bpchk_globals;
		}

		/**
		 * Render location pickup html to buddypress what's new section.
		 *
		 * @since    1.0.7
		 */
		public function render_location_pickup_html() {
			global $bpchk_globals;
			global $allowedposttags;
			$checkin_html = '';
			if ( is_user_logged_in() ) {

				if ( ! self::bp_checkins_is_youzer_activity() ) {
					return;
				}

				// Create the checkin html.
				if ( $bpchk_globals->apikey ) {
					$checkin_html .= '<div class="post-elements-buttons-item bpchk-marker-container"><div class="checkins-icon bp-tooltip" data-bp-tooltip-pos="up" data-bp-tooltip="' . esc_attr__( 'Add a place', 'bp-check-in' ) . '"><i class="wb-icons wb-icon-map-pin bpchk-allow-checkin" role="button" tabindex="0" aria-label="' . esc_attr__( 'Add a place', 'bp-check-in' ) . '"></i></div></div>';
				}
			}
			echo wp_kses_post( $checkin_html );
		}

		/**
		 * Render location pickup map panle html.
		 *
		 * @since    1.9.2
		 * @param    array $activity Activity data.
		 */
		public function render_location_map_panle_html( $activity = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			global $bpchk_globals, $allowedposttags;
			$checkin_html = '';
			if ( is_user_logged_in() ) {

				if ( ! self::bp_checkins_is_youzer_activity() ) {
					return;
				}
				$place           = '';
				$latitude        = '';
				$longitude       = '';
				$add_as_my_place = 'yes';

				// Create the checkin html.
				if ( $bpchk_globals->apikey ) {
					$add_cat_nonce = wp_create_nonce( 'bpchk-checkins-activity-post' );
					$checkin_html .= '<div class="bp-checkins bp-checkin-panel">';

					$checkin_html     .= '<div class="checkin-by-autocomplete">';
						$checkin_html .= '<input type="text" id="bpchk-autocomplete-place" name="bp-checkin-address" dir="auto" placeholder="' . esc_attr__( 'Start typing your location...', 'bp-check-in' ) . '" value="' . esc_attr( $place ) . '" />';
						$checkin_html .= '<input type="hidden" name="bp-checkin-lat" id="bpchk-checkin-place-lat" value="' . esc_attr( $latitude ) . '"/>';
						$checkin_html .= '<input type="hidden" name="bp-checkin-lng" id="bpchk-checkin-place-lng" value="' . esc_attr( $longitude ) . '"/>';
						$checkin_html .= '<input type="hidden" name="bpchk-checkins-activity-nonce" value="' . esc_attr( $add_cat_nonce ) . '">';
						$checkin_html .= '<input type="checkbox" name="bp-checkin-add-as-place" value="yes" id="bpchk-add-as-place" ' . checked( $add_as_my_place, 'yes', false ) . ' />';
						$checkin_html .= '<label for="bpchk-add-as-place">' . esc_html__( 'Add this location to Check-ins tab', 'bp-check-in' ) . '</label>';
					$checkin_html     .= '</div>';
					$checkin_html     .= '<div class="checkin-by-autocomplete-map" id="checkin-by-autocomplete-map"></div>';
					$checkin_html     .= '<div class="clear"></div>';

					$checkin_html .= '</div>';

					wp_nonce_field( 'bpchk-checkins-activity-post-action', 'bpchk-checkins-activity-post-value' );
				}
			}
			echo wp_kses( $checkin_html, self::checkin_panel_allowed_tags() );
		}


		/**
		 * Register the stylesheets for the public-facing side of the site.
		 *
		 * @since    1.0.0
		 */
		public function enqueue_styles() {
			global $bpchk_globals, $post;

			$rtl_css = is_rtl() ? '-rtl' : '';

			$extension = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '.css' : '.min.css';

			$current_component = '';
			if ( isset( $post->ID ) && '' !== $post->ID && '0' !== $post->ID ) {
				$_elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
				if ( ( '' !== $_elementor_data && str_contains( $_elementor_data, 'bp_newsfeed_element_widget' ) ) || str_contains( $_elementor_data, 'buddypress_shortcode_activity_widget' ) || str_contains( $_elementor_data, 'bbp-activity' ) ) {
					$current_component = 'activity';
				}
			}

			$checkin_tab_slug = bpchk_checkin_tab_slug();
			wp_register_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css' . $rtl_css . '/bp-checkins-public' . $extension, array(), $this->version, 'all' );

			if ( bpchk_enqueue_checkins_assets( $post, $checkin_tab_slug, $current_component ) ) {
				wp_enqueue_style( $this->plugin_name );
			}

			wp_register_style(
				'wb-icons',
				plugin_dir_url( __FILE__ ) . 'css' . $rtl_css . '/wb-icons' . $extension,
				array(),
				$this->version,
				'all'
			);

			if ( ! wp_style_is( 'wb-icons', 'enqueued' ) ) {
				wp_enqueue_style( 'wb-icons' );
			}
		}

		/**
		 * Resolve our minified scripts back to their unminified source path when
		 * core hashes the script src to find its JED translation file.
		 *
		 * Core strips a trailing ".min.js" but NOT the "/min/" directory segment
		 * this plugin builds into, so with SCRIPT_DEBUG off the lookup hashed
		 * "public/js/min/bp-checkins-public.js" while the shipped JED files are
		 * keyed to "public/js/bp-checkins-public.js" (the path wp i18n make-json
		 * records from the POT). The hashes never matched, so every wp.i18n
		 * string in the public script rendered English on a fully translated
		 * site. Normalising the path here fixes delivery without renaming any
		 * file in languages/.
		 *
		 * @since 2.5.0
		 * @param string|false $relative Relative path of the script, or false.
		 * @param string       $src      Full source URL of the script.
		 * @return string|false
		 */
		public function filter_script_translation_relative_path( $relative, $src ) {
			if ( ! is_string( $relative ) || false === strpos( $src, 'buddypress-check-in/' ) ) {
				return $relative;
			}
			// "public/js/min/foo.js" -> "public/js/foo.js".
			return preg_replace( '#/min/([^/]+)$#', '/$1', $relative );
		}

		/**
		 * Register the JavaScript for the public-facing side of the site.
		 *
		 * @since    1.0.0
		 */
		public function enqueue_scripts() {

			global $bpchk_globals, $post;

			add_filter( 'load_script_textdomain_relative_path', array( $this, 'filter_script_translation_relative_path' ), 10, 2 );

			$extension = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '.js' : '.min.js';
			$path      = ( '.js' === $extension ) ? '' : '/min';

			$current_component = '';
			if ( isset( $post->ID ) && '' !== $post->ID && '0' !== $post->ID ) {
				$_elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
				if ( ( '' !== $_elementor_data && str_contains( $_elementor_data, 'bp_newsfeed_element_widget' ) ) || str_contains( $_elementor_data, 'buddypress_shortcode_activity_widget' ) || str_contains( $_elementor_data, 'bbp-activity' ) ) {
					$current_component = 'activity';
				}
			}

			$checkin_tab_slug = bpchk_checkin_tab_slug();

			// Toast + confirm helpers (replace native alert()/confirm() on the
			// public side — skill Part 6 rule 10). Registered as dependencies
			// so they load before the main public script that calls them.
			wp_register_script( $this->plugin_name . '-toast', plugin_dir_url( __FILE__ ) . 'js/bpchk-toast.js', array(), $this->version, false );
			wp_register_script( $this->plugin_name . '-confirm', plugin_dir_url( __FILE__ ) . 'js/bpchk-confirm.js', array(), $this->version, false );

			wp_register_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js' . $path . '/bp-checkins-public' . $extension, array( 'jquery', 'wp-i18n', $this->plugin_name . '-toast', $this->plugin_name . '-confirm' ), $this->version, false );

			if ( bpchk_enqueue_checkins_assets( $post, $checkin_tab_slug, $current_component ) ) {
				// Only load the Google Maps JS API when a key is configured.
				// Enqueuing it with an empty key produced NoApiKeys/InvalidKey
				// console warnings on every check-in surface sitewide.
				if ( ! empty( $bpchk_globals->apikey ) ) {
					$locale   = get_locale();
					$region   = strlen( $locale ) >= 5 ? substr( $locale, 3, 2 ) : 'US'; // e.g., 'IN' from 'en_IN'.
					$language = substr( $locale, 0, 2 ); // e.g., 'en' from 'en_IN'.

					$google_url = add_query_arg(
						array(
							'v'         => 'weekly',
							'libraries' => 'places',
							'key'       => $bpchk_globals->apikey,
							'region'    => $region,
							'language'  => $language,
						),
						'https://maps.googleapis.com/maps/api/js'
					);

					wp_enqueue_script(
						$this->plugin_name . '-google-places-api',
						$google_url,
						array( 'jquery' ),
						$this->version,
						false
					);
				}

				wp_enqueue_script( $this->plugin_name );

				/*
				 * Point the JED lookup at the languages/ folder we actually ship.
				 * Without the 3rd argument core only looks in WP_LANG_DIR/plugins,
				 * so the bundled bp-check-in-<locale>-<md5>.json files were never
				 * consulted and wp.i18n.__() rendered English on every locale.
				 */
				wp_set_script_translations( $this->plugin_name, 'bp-check-in', BPCHK_PLUGIN_PATH . 'languages' );

				// Seed the confirm-dialog default button labels. bpchk-confirm.js
				// reads window.bpchkConfirmI18n and previously fell back to
				// hardcoded English because nothing ever localized it.
				wp_localize_script(
					$this->plugin_name . '-confirm',
					'bpchkConfirmI18n',
					array(
						'confirm' => __( 'Confirm', 'bp-check-in' ),
						'cancel'  => __( 'Cancel', 'bp-check-in' ),
					)
				);

				if ( is_user_logged_in() && bp_is_active( 'xprofile' ) ) {
					if ( xprofile_get_field_id_from_name( 'Location' ) ) {
						$bpchk_location_id = xprofile_get_field_id_from_name( 'Location' );
						$bpchk_loc_xprof   = 'field_' . $bpchk_location_id;
					}
				}
				if ( empty( $bpchk_loc_xprof ) ) {
					$bpchk_loc_xprof = '';
				}
				wp_localize_script(
					$this->plugin_name,
					'bpchk_public_js_obj',
					array(
						'ajaxurl'          => admin_url( 'admin-ajax.php' ),
						// Whose profile the Location field belongs to, so an admin editing a member saves to that member.
						'profile_user_id'  => bp_displayed_user_id(),
						'bpchk_loc_xprof'  => $bpchk_loc_xprof,
						// BuddyBoss composer pin: only when a Maps key is saved, the same rule as the BuddyPress composer.
						'buddyboss'        => ! empty( buddypress()->buddyboss ) && ! empty( $bpchk_globals->apikey ),
						'add_checkin_text' => __( 'Add a place', 'bp-check-in' ),
						'bpchk_ajax_nonce' => wp_create_nonce( 'ajax-nonce' ),
						'youzify_enabled'  => class_exists( 'Youzify' ),
						/**
						 * Map centre used by the composer place picker when the browser
						 * does not share the member's location (denied, unavailable, HTTP).
						 *
						 * @since 2.5.2
						 * @param array $center { lat: float, lng: float, zoom: int }. Default: whole world.
						 */
						'default_center'   => apply_filters(
							'bpchk_picker_default_center',
							array(
								'lat'  => 20,
								'lng'  => 0,
								'zoom' => 2,
							)
						),
					)
				);
			}
		}

		/**
		 * Register a new tab in member's profile - Checkin
		 *
		 * @since    1.0.1
		 */
		public function bpchk_member_profile_checkin_tab() {
			// Activity off (nothing to list, and the visibility lookup would fatal) or the tab setting off.
			if ( ! bpchk_checkin_tab_enabled() ) {
				return;
			}
			if ( is_user_logged_in() ) {

				// Tab label: read the globals (default "Check-ins"), not the raw option,
				// which is empty until the General tab is saved once.
				$displayed_uid    = bp_displayed_user_id();
				$checkin_tab_name = bpchk_checkin_tab_name();
				// The count is the member's and moderators' only: a visitor's count would load and access-check every place on every profile page.
				$count = bp_loggedin_user_id() === $displayed_uid || bp_current_user_can( 'bp_moderate' ) ? count( bpchk_get_visible_fav_places( $displayed_uid ) ) : 0;
				if ( $count ) {
					$checkin_tab_name = sprintf(
						'%s <span class="count">%d</span>',
						esc_html( $checkin_tab_name ),
						$count
					);
				}

				bp_core_new_nav_item(
					array(
						'name'                    => apply_filters( 'bpchk_member_profile_checkin_tab_name', ( $checkin_tab_name ) ),
						'slug'                    => bpchk_checkin_tab_slug(),
						'screen_function'         => array( $this, 'bpchk_checkins_activity_show_screen' ),
						'position'                => 75,
						'default_subnav_slug'     => 'check-ins',
						'show_for_displayed_user' => true,
					)
				);
			}
		}

		/**
		 * Screen function for listing all my places in menu item
		 */
		public function bpchk_checkins_activity_show_screen() {
			add_action( 'bp_template_content', array( $this, 'bpchk_checkins_tab_function_to_show_content' ) );
			bp_core_load_template( apply_filters( 'bpchk_core_template_plugin', 'members/single/plugins' ) );
		}

		/**
		 * My Places - Content
		 */
		public function bpchk_checkins_tab_function_to_show_content() {
			$file = BPCHK_PLUGIN_PATH . 'public/templates/checkin/bp-checkins-activity.php';
			if ( file_exists( $file ) ) {
				include_once $file;
			}
		}

		/**
		 * Return country from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_country( $jsondata ) {
			return self::bpchk_find_long_name_given_type( 'country', $jsondata['results'][0]['address_components'] );
		}

		/**
		 * Return province from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_province( $jsondata ) {
			return self::bpchk_find_long_name_given_type( 'administrative_area_level_1', $jsondata['results'][0]['address_components'], true );
		}

		/**
		 * Return city from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_city( $jsondata ) {
			return self::bpchk_find_long_name_given_type( 'locality', $jsondata['results'][0]['address_components'] );
		}

		/**
		 * Return street from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_street( $jsondata ) {
			return self::bpchk_find_long_name_given_type( 'street_number', $jsondata['results'][0]['address_components'] ) . ' ' . self::bpchk_find_long_name_given_type( 'route', $jsondata['results'][0]['address_components'] );
		}

		/**
		 * Return postal code from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_postalcode( $jsondata ) {
			return self::bpchk_find_long_name_given_type( 'postal_code', $jsondata['results'][0]['address_components'] );
		}

		/**
		 * Return country code from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_country_code( $jsondata ) {
			return self::bpchk_find_long_name_given_type( 'country', $jsondata['results'][0]['address_components'], true );
		}

		/**
		 * Return formatted address from json data
		 *
		 * @param    array $jsondata    Google places api data.
		 */
		public static function google_get_address( $jsondata ) {
			return $jsondata['results'][0]['formatted_address'];
		}

		/**
		 * Searching in Google Geo json, return the long name given the type.
		 * (If short_name is true, return short name)
		 *
		 * @param    string  $type  The type of the place.
		 * @param    array   $array    The place type array.
		 * @param    boolean $short_name    Short name exist.
		 */
		public static function bpchk_find_long_name_given_type( $type, $array, $short_name = false ) {
			foreach ( $array as $value ) {
				if ( in_array( $type, $value['types'], true ) ) {
					if ( $short_name ) {
						return $value['short_name'];
					}
					return $value['long_name'];
				}
			}
		}


		/**
		 * Add location xprofile field.
		 *
		 * @since 1.0.1
		 */
		public function bpchk_add_location_xprofile_field() {
			global $bpchk_globals;

			// Check if the BuddyPress XProfile component is active, exit the function if it's not.
			if ( ! bp_is_active( 'xprofile' ) ) {
				return;
			}

			if ( ! isset( $bpchk_globals->enable_location_field ) || '1' !== $bpchk_globals->enable_location_field ) {
				return;
			}

			if ( xprofile_get_field_id_from_name( 'Location' ) ) {
				return;
			}

			$location_list_args = array(
				'field_group_id' => 1,
				'type'           => 'textbox',
				'name'           => 'Location',
				'description'    => 'Please select your location',
				'is_required'    => false,
				'can_delete'     => true,
				'order_by'       => 'default',
			);
			xprofile_insert_field( $location_list_args );

			if ( function_exists( 'bp_core_xprofile_update_profile_completion_user_progress' ) ) {
				bp_core_xprofile_update_profile_completion_user_progress();
			}
		}

		/**
		 * Ajax request to save location xprofile field.
		 *
		 * @since 1.0.1
		 */
		public function bpchk_save_xprofile_location() {
			// A logged-out caller has no profile to write to. Reject explicitly.
			if ( ! is_user_logged_in() ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized access.', 'bp-check-in' ) ) );
			}
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce' ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'bp-check-in' ) ) );
			}
			// The member whose profile is being edited; BuddyPress lets only that member or a bp_moderate user edit it.
			$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
			$user_id = $user_id ? $user_id : bp_loggedin_user_id();
			if ( bp_loggedin_user_id() !== $user_id && ! bp_current_user_can( 'bp_moderate' ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized access.', 'bp-check-in' ) ) );
			}
			$action = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '';
			if ( $action && 'bpchk_save_xprofile_location' === $action ) {
				$coords = bpchk_valid_coords(
					isset( $_POST['latitude'] ) ? sanitize_text_field( wp_unslash( $_POST['latitude'] ) ) : '',
					isset( $_POST['longitude'] ) ? sanitize_text_field( wp_unslash( $_POST['longitude'] ) ) : ''
				) ?? array( 0.0, 0.0 );
				$args   = array(
					'place'     => isset( $_POST['place'] ) ? sanitize_text_field( wp_unslash( $_POST['place'] ) ) : '',
					'latitude'  => $coords[0],
					'longitude' => $coords[1],
				);
				// Per member: the old bp_xprofile_update_meta( $field_id, 'data', ... ) call
				// keyed the value by the field ID, so one place was shown for every member.
				update_user_meta( $user_id, 'bpchk_loc_xprofile', $args );
			}
			wp_send_json_success();
		}

		/**
		 * Function to filter location xprofile field value at profile page.
		 *
		 * @since 1.0.1
		 * @param string $field_value Value for the profile field.
		 * @param string $field_type  Type for the profile field.
		 * @param int    $field_id    ID for the profile field.
		 */
		public function bpchk_show_xprofile_location( $field_value, $field_type, $field_id ) {
			global $profile_template, $field;

			$bpchk_location_id = xprofile_get_field_id_from_name( 'Location' );
			if ( ! $bpchk_location_id || (int) $field_id !== (int) $bpchk_location_id ) {
				return $field_value;
			}

			// The member whose profile loop is rendering, not the viewer.
			$user_id        = ! empty( $profile_template->user_id ) ? (int) $profile_template->user_id : bp_displayed_user_id();
			$loc_xprof_meta = get_user_meta( $user_id, 'bpchk_loc_xprofile', true );
			if ( ! is_array( $loc_xprof_meta ) || empty( $loc_xprof_meta['place'] ) ) {
				return $field_value;
			}

			$place = (string) $loc_xprof_meta['place'];
			// The picked place only while the field still holds it: a value typed later without picking a suggestion wins.
			// Compare with the raw saved value (BuddyPress's loop global), not the texturized display copy.
			$saved = isset( $field->id, $field->data->value ) && (int) $field->id === (int) $field_id ? $field->data->value : $field_value;
			if ( trim( html_entity_decode( wp_strip_all_tags( (string) $saved ), ENT_QUOTES, 'UTF-8' ) ) !== trim( html_entity_decode( $place, ENT_QUOTES, 'UTF-8' ) ) ) {
				return $field_value;
			}
			$pin = bpchk_valid_coords( $loc_xprof_meta['latitude'] ?? '', $loc_xprof_meta['longitude'] ?? '' );
			$url = 'https://maps.google.com/maps/place/' . rawurlencode( $place ) . ( $pin ? '/@' . $pin[0] . ',' . $pin[1] : '' );

			return sprintf(
				'<a class="checkin-loc" href="%1$s" target="_blank" rel="noopener noreferrer" title="%2$s">%3$s</a>',
				esc_url( $url ),
				esc_attr( $place ),
				esc_html( $place )
			);
		}

		/**
		 * Function to add checkin activity types.
		 *
		 * @since 1.0.1
		 * @param array $types Value for the profile field.
		 */
		public function bpchk_add_checkin_activity_type( $types ) {
			$types[] = 'activity_bpchk_chkins';
			return $types;
		}

		/**
		 * Function to register activity action.
		 *
		 * @since 1.0.1
		 */
		public function custom_plugin_register_activity_actions() {

			$component_id = buddypress()->activity->id;

			bp_activity_set_action(
				$component_id,
				'activity_bpchk_chkins',
				__( 'Check-ins Update', 'bp-check-in' ),
				array( $this, 'bp_activity_format_activity_action_activity_bpchk_chkins' ),
				__( 'Check-ins', 'bp-check-in' ),
				array( 'activity', 'member', 'group', 'member_groups' )
			);
		}

		/**
		 * Format 'activity_update' activity actions.
		 *
		 * @since 1.0.1
		 *
		 * @param string $action   Static activity action.
		 * @param object $activity Activity data object.
		 * @return string $action
		 */
		public function bp_activity_format_activity_action_activity_bpchk_chkins( $action, $activity ) {

			$action = sprintf(
				/* translators: %s: User link HTML. */
				__( '%s checked-in', 'bp-check-in' ),
				bp_core_get_userlink( $activity->user_id )
			);

			/**
			 * Filters the formatted activity action update string.
			 *
			 * @since 1.2.0
			 *
			 * @param string               $action   Activity action string value.
			 * @param BP_Activity_Activity $activity Activity item object.
			 */
			return apply_filters( 'bpchk_activity_new_checkin_action', $action, $activity );
		}

		/**
		 * Function to set activity type activity_bpchk_chkins.
		 *
		 * BuddyPress fires bp_activity_before_save with the activity OBJECT, by reference
		 * (do_action_ref_array in BP_Activity_Activity::save()), which is why the body
		 * reads and writes $activity_object->type / ->component / ->action. The docblock
		 * said "array", which is simply wrong and made static analysis report five
		 * "cannot access property on array" errors against correct code.
		 *
		 * @since 1.0.1
		 * @param BP_Activity_Activity $activity_object Activity object, passed by reference.
		 */
		public function bpchk_update_activity_type_checkins( $activity_object ) {
			// Verify the nonce.
			if ( ! isset( $_POST['bpchk-checkins-activity-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bpchk-checkins-activity-nonce'] ) ), 'bpchk-checkins-activity-post' ) ) {
				return; // Nonce failed, so stop execution.
			}
			$place_details = array();

			list( $latitude, $longitude ) = bpchk_valid_coords(
				isset( $_POST['bp-checkin-lat'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lat'] ) ) : '',
				isset( $_POST['bp-checkin-lng'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lng'] ) ) : ''
			) ?? array( 0.0, 0.0 );

			if ( isset( $_POST['bp-checkin-address'] ) && '' !== $_POST['bp-checkin-address'] ) { //phpcs:ignore
				$place_details['place']           = isset( $_POST['bp-checkin-address'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-address'] ) ) : ''; //phpcs:ignore
				$place_details['latitude']        = $latitude ; //phpcs:ignore
				$place_details['longitude']       = $longitude;
				$place_details['add_as_my_place'] = isset( $_POST['bp-checkin-add-as-place'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-add-as-place'] ) ) : ''; //phpcs:ignore 
			}
			if ( ! empty( $place_details ) ) {
				$activity_object->type = 'activity_bpchk_chkins';

				if ( 'groups' === $activity_object->component ) {
					$user_link = bp_core_get_userlink( $activity_object->user_id );
					$group     = groups_get_group( $activity_object->item_id );

					$group_html = '<a href="' . esc_url( bpchk_get_group_url( $group ) ) . '">' . esc_html( $group->name ) . '</a>';

					// Create the action string with proper HTML structure.
					$action = sprintf(
						/* translators: 1: User link HTML, 2: Group link HTML */
						__( '%1$s checked-in in the group %2$s', 'bp-check-in' ),
						$user_link,  // This already contains <a> tag from bp_core_get_userlink().
						$group_html  // This contains <a> tag we built.
					);

					$activity_object->action = $action;
				}
			}
		}

		/**
		 * Activity content as BuddyPress saved it, with @mentions already linked.
		 *
		 * The bp_activity_posted_update / bp_groups_posted_update hooks pass the
		 * raw posted text; writing that back replaced the mention links.
		 *
		 * @param int    $activity_id Activity ID.
		 * @param string $fallback    Content to use when the activity cannot be read.
		 * @return string
		 */
		private static function saved_activity_content( $activity_id, $fallback ) {
			$activity = new BP_Activity_Activity( $activity_id );
			return empty( $activity->id ) ? $fallback : $activity->content;
		}

		/**
		 * Action performed to save the activity update to show the checkin.
		 *
		 * @param string $content The actvity content.
		 * @param int    $user_id User id.
		 * @param int    $activity_id Activity id.
		 * @since 1.0.1
		 */
		public function bpchk_update_meta_on_post_update( $content, $user_id, $activity_id ) {
			global $wpdb, $bpchk_globals;

			$activity_tbl = $wpdb->base_prefix . 'bp_activity';
			$apikey       = $bpchk_globals->apikey;

			$place_details = array();

			// Verify the nonce.
			if ( ! isset( $_POST['bpchk-checkins-activity-post-value'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bpchk-checkins-activity-post-value'] ) ), 'bpchk-checkins-activity-post-action' ) ) {
				return; // Nonce failed, so stop execution.
			}

			list( $latitude, $longitude ) = bpchk_valid_coords(
				isset( $_POST['bp-checkin-lat'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lat'] ) ) : '',
				isset( $_POST['bp-checkin-lng'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lng'] ) ) : ''
			) ?? array( 0.0, 0.0 );

			if ( isset( $_POST['bp-checkin-address'] ) && '' !== $_POST['bp-checkin-address'] ) {
				$place_details['place']           = isset( $_POST['bp-checkin-address'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-address'] ) ) : '';
				$place_details['latitude']        = $latitude;
				$place_details['longitude']       = $longitude;
				$place_details['add_as_my_place'] = isset( $_POST['bp-checkin-add-as-place'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-add-as-place'] ) ) : '';
			}
			if ( ! empty( $place_details ) ) {
				$place         = $place_details['place'];
				$longitude     = $place_details['longitude'];
				$latitude      = $place_details['latitude'];
				$location_html = esc_html__( '-at', 'bp-check-in' ) . ' <a class="checkin-loc" href="%s" target="_blank" title="%s">%s</a>';
				$location_html = sprintf(
					$location_html,
					esc_url( 'https://maps.google.com/maps/place/' . urlencode( $place ) . ( bpchk_valid_coords( $latitude, $longitude ) ? '/@' . $latitude . ',' . $longitude : '' ) ),
					esc_attr( $place ),
					esc_html( $place )
				);
				// Always update the place meta.
				bp_activity_update_meta( $activity_id, 'bpchk_place_details', $place_details );

				// Remove any previous check-in location in content.
				$content = preg_replace( '/-at <a class="checkin-loc".*?<\/a>/', '', self::saved_activity_content( $activity_id, $content ) );
				$content = trim( $content ) . ' ' . $location_html;

				// Update the activity content.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- BuddyPress activity content update requires direct DB access
				$wpdb->update(
					$activity_tbl,
					array( 'content' => $content ),
					array( 'id' => $activity_id ),
					array( '%s' ),
					array( '%d' )
				);
				// Clear BuddyPress activity cache for this activity.
				wp_cache_delete( $activity_id, 'bp_activity' );
				// No pin (0,0 fallback) means nothing to geocode: skip the billed lookup.
				if ( 'yes' === $place_details['add_as_my_place'] && null !== bpchk_valid_coords( $latitude, $longitude ) ) {
					$bpchk_fav_places = get_user_meta( $user_id, 'bpchk_fav_places', true );
					// If the meta does not exist or is not an array, initialize it.
					if ( ! is_array( $bpchk_fav_places ) ) {
						$bpchk_fav_places = array();
					}

					$place_get_url = 'https://maps.googleapis.com/maps/api/geocode/json?key=' . $apikey . "&latlng=$latitude,$longitude&sensor=false";
					$response      = wp_remote_get( $place_get_url );

					$response_code = wp_remote_retrieve_response_code( $response );
					if ( 200 === $response_code ) {
						$jsondata         = json_decode( wp_remote_retrieve_body( $response ), true );
						$place_visit_date = gmdate( 'Y-m-d', time() );

						if ( isset( $jsondata['results'][0]['formatted_address'] ) ) {
							$address                      = array();
							$address['latitude']          = $latitude;
							$address['longitude']         = $longitude;
							$address['activity_id']       = $activity_id;
							$address['place']             = $place;
							$address['country']           = self::google_get_country( $jsondata );
							$address['province']          = self::google_get_province( $jsondata );
							$address['city']              = self::google_get_city( $jsondata );
							$address['street']            = self::google_get_street( $jsondata );
							$address['postal_code']       = self::google_get_postalcode( $jsondata );
							$address['country_code']      = self::google_get_country_code( $jsondata );
							$address['formatted_address'] = self::google_get_address( $jsondata );
							$address['visit_date']        = $place_visit_date;

							$location_exists = false;

							foreach ( $bpchk_fav_places as $key => $place ) {
								if (
									isset( $place['latitude'], $place['longitude'] ) &&
									floatval( $place['latitude'] ) === floatval( $address['latitude'] ) &&
									floatval( $place['longitude'] ) === floatval( $address['longitude'] )
								) {
									// Update existing favorite location.
									$bpchk_fav_places[ $key ] = $address;
									$location_exists          = true;
									break;
								}
							}

							// If not found, append as new favorite.
							if ( ! $location_exists ) {
								$bpchk_fav_places[] = $address;
							}

							// Update the user meta with the new array.
							update_user_meta( $user_id, 'bpchk_fav_places', $bpchk_fav_places );
						}
					}
				}
			}
		}

		/**
		 * Action performed to save the group activity update to show the checkin.
		 *
		 * @param string $content The group activity content.
		 * @param int    $user_id The user id.
		 * @param int    $group_id The group id.
		 * @param int    $activity_id The group id.
		 * @since 1.0.1
		 */
		public function bpchk_update_group_meta_on_post_update( $content, $user_id, $group_id, $activity_id ) {
			global $wpdb, $bpchk_globals;

			// Verify the nonce.
			if ( ! isset( $_POST['bpchk-checkins-activity-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bpchk-checkins-activity-nonce'] ) ), 'bpchk-checkins-activity-post' ) ) {
				return; // Nonce failed, so stop execution.
			}

			$activity_tbl  = $wpdb->base_prefix . 'bp_activity';
			$apikey        = $bpchk_globals->apikey;
			$place_details = array();

			list( $latitude, $longitude ) = bpchk_valid_coords(
				isset( $_POST['bp-checkin-lat'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lat'] ) ) : '',
				isset( $_POST['bp-checkin-lng'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lng'] ) ) : ''
			) ?? array( 0.0, 0.0 );

			if ( isset( $_POST['bp-checkin-address'] ) && '' !== $_POST['bp-checkin-address'] ) {
				$place_details['place']           = isset( $_POST['bp-checkin-address'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-address'] ) ) : '';
				$place_details['latitude']        = $latitude;
				$place_details['longitude']       = $longitude;
				$place_details['add_as_my_place'] = isset( $_POST['bp-checkin-add-as-place'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-add-as-place'] ) ) : '';
			}

			if ( ! empty( $place_details ) ) {
				$place           = $place_details['place'];
				$longitude       = $place_details['longitude'];
				$latitude        = $place_details['latitude'];
				$add_as_my_place = $place_details['add_as_my_place'];

				$location_html = esc_html__( '-at', 'bp-check-in' ) . ' <a class="checkin-loc" href="%s" target="_blank" title="%s">%s</a>';
				$location_html = sprintf(
					$location_html,
					esc_url( 'https://maps.google.com/maps/place/' . urlencode( $place ) . ( bpchk_valid_coords( $latitude, $longitude ) ? '/@' . $latitude . ',' . $longitude : '' ) ),
					esc_attr( $place ),
					esc_html( $place )
				);
				$content       = preg_replace( '/-at <a class="checkin-loc".*?<\/a>/', '', self::saved_activity_content( $activity_id, $content ) );
				$content       = trim( $content ) . ' ' . $location_html;

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- BuddyPress activity content update requires direct DB access
					$wpdb->update(
						$activity_tbl,
						array( 'content' => $content ),
						array( 'id' => $activity_id ),
						array( '%s' ),
						array( '%d' )
					);
					// Clear BuddyPress activity cache for this activity.
					wp_cache_delete( $activity_id, 'bp_activity' );

					// Update the location details in activity meta.
					bp_activity_update_meta( $activity_id, 'bpchk_place_details', $place_details );

				// No pin (0,0 fallback) means nothing to geocode: skip the billed lookup.
				if ( 'yes' === $add_as_my_place && null !== bpchk_valid_coords( $latitude, $longitude ) ) {
					$bpchk_fav_places = get_user_meta( $user_id, 'bpchk_fav_places', true );
					// If the meta does not exist or is not an array, initialize it.
					if ( ! is_array( $bpchk_fav_places ) ) {
						$bpchk_fav_places = array();
					}

					$place_get_url = 'https://maps.googleapis.com/maps/api/geocode/json?key=' . $apikey . "&latlng=$latitude,$longitude&sensor=false";
					$response      = wp_remote_get( $place_get_url );

					$response_code = wp_remote_retrieve_response_code( $response );

					if ( 200 === $response_code ) {
						$jsondata         = json_decode( wp_remote_retrieve_body( $response ), true );
						$place_visit_date = gmdate( 'Y-m-d', time() );

						if ( isset( $jsondata['results'][0]['formatted_address'] ) ) {
							$address                      = array();
							$address['latitude']          = $latitude;
							$address['longitude']         = $longitude;
							$address['activity_id']       = $activity_id;
							$address['place']             = $place;
							$address['country']           = self::google_get_country( $jsondata );
							$address['province']          = self::google_get_province( $jsondata );
							$address['city']              = self::google_get_city( $jsondata );
							$address['street']            = self::google_get_street( $jsondata );
							$address['postal_code']       = self::google_get_postalcode( $jsondata );
							$address['country_code']      = self::google_get_country_code( $jsondata );
							$address['formatted_address'] = self::google_get_address( $jsondata );
							$address['visit_date']        = $place_visit_date;

							$location_exists = false;

							foreach ( $bpchk_fav_places as $key => $place ) {
								if (
									isset( $place['latitude'], $place['longitude'] ) &&
									floatval( $place['latitude'] ) === floatval( $address['latitude'] ) &&
									floatval( $place['longitude'] ) === floatval( $address['longitude'] )
								) {
									// Update existing favorite location.
									$bpchk_fav_places[ $key ] = $address;
									$location_exists          = true;
									break;
								}
							}

							// If not found, append as new favorite.
							if ( ! $location_exists ) {
								$bpchk_fav_places[] = $address;
							}

							// Update the user meta with the new array.
							update_user_meta( $user_id, 'bpchk_fav_places', $bpchk_fav_places );
						}
					}
				}
			}
		}

		/**
		 * To set activity action for check-in type activity in group.
		 *
		 * @param string $activity_action The group activity action.
		 * @since 1.0.1
		 */
		public function bpchk_groups_activity_new_update_action( $activity_action ) {
			global $bp;
			$user_id = bp_loggedin_user_id();
			if ( ! isset( $_POST['bp-checkin-address'] ) ) {
				return $activity_action;
			}
			$place_details = array();
			// Verify the nonce.
			if ( ! isset( $_POST['bpchk-checkins-activity-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bpchk-checkins-activity-nonce'] ) ), 'bpchk-checkins-activity-post' ) ) {
				return; // Nonce failed, so stop execution.
			}
			list( $latitude, $longitude ) = bpchk_valid_coords(
				isset( $_POST['bp-checkin-lat'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lat'] ) ) : '',
				isset( $_POST['bp-checkin-lng'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-lng'] ) ) : ''
			) ?? array( 0.0, 0.0 );

			if ( isset( $_POST['bp-checkin-address'] ) && '' !== $_POST['bp-checkin-address'] ) {
				$place_details['place']           = isset( $_POST['bp-checkin-address'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-address'] ) ) : '';
				$place_details['latitude']        = $latitude;
				$place_details['longitude']       = $longitude;
				$place_details['add_as_my_place'] = isset( $_POST['bp-checkin-add-as-place'] ) ? sanitize_text_field( wp_unslash( $_POST['bp-checkin-add-as-place'] ) ) : '';
			}
			if ( ! empty( $place_details ) ) {
				/* translators: 1: User link HTML, 2: Group link HTML */
				$activity_action = sprintf( __( '%1$s checked-in in the group %2$s', 'bp-check-in' ), bp_core_get_userlink( $user_id ), '<a href="' . esc_url( bpchk_get_group_url( $bp->groups->current_group ) ) . '">' . esc_attr( $bp->groups->current_group->name ) . '</a>' );
			}
			return $activity_action;
		}

		/**
		 * Show mep on checkin activities
		 *
		 * @since 1.0.1
		 */
		public function bpchk_show_google_map_in_checkin_activity() {
			echo self::place_map_html( bp_get_activity_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in place_map_html().
		}

		/**
		 * Show google map in embedded checkin activity.
		 *
		 * @param string $content          The activity content.
		 * @param string $activity_content The embedded activity content.
		 * @return string
		 */
		public function bpchk_show_google_map_in_checkin_emded_activity( $content, $activity_content ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			return $content . self::place_map_html( bp_get_activity_id() );
		}

		/**
		 * Ajax served to delete checkin locations from check-ins tab.
		 */
		public function bpchk_delete_user_checkin_location() {

			// Registered nopriv but deletes the current member's saved places
			// via bp_loggedin_user_id(); a logged-out caller has no data to
			// act on. Reject explicitly.
			if ( ! is_user_logged_in() ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized access.', 'bp-check-in' ) ) );
			}
			if ( ! isset( $_POST['ajaxNonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxNonce'] ) ), 'ajax-nonce' ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'bp-check-in' ) ) );
			}
			global $bp;
			$checkin_id       = isset( $_POST['checkin_id'] ) ? wp_unslash( $_POST['checkin_id'] ) : array(); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$activity_id      = ! empty( $checkin_id ) ? filter_var_array( $checkin_id, FILTER_SANITIZE_SPECIAL_CHARS ) : array();
			$bpchk_fav_places = get_user_meta( bp_loggedin_user_id(), 'bpchk_fav_places', true );

			$removed = 0;
			if ( ! empty( $bpchk_fav_places ) && ! empty( $activity_id ) ) {
				foreach ( $activity_id as $act_key => $activity_id ) {
					$activity = bp_activity_get_specific( array( 'activity_ids' => $activity_id ) );
					if ( ! empty( $activity['activities'] ) && bp_loggedin_user_id() !== $activity['activities'][0]->user_id ) {
							wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized access.', 'bp-check-in' ) ) );
					}
					foreach ( $bpchk_fav_places as $key => $fav_places ) {
						if ( (int) $fav_places['activity_id'] === (int) $activity_id ) {
							unset( $bpchk_fav_places[ $key ] ); // Unset the array key.
							++$removed;
						}
					}
				}

				// Reindex the array after unsetting.
				$bpchk_fav_places = array_values( $bpchk_fav_places );

				// Update the user meta.
				update_user_meta( bp_loggedin_user_id(), 'bpchk_fav_places', $bpchk_fav_places );
			}
			if ( 0 === $removed ) {
				wp_send_json_error( array( 'message' => esc_html__( 'That check-in is no longer in your list.', 'bp-check-in' ) ) );
			}
			wp_send_json_success( array( 'message' => esc_html__( 'Removed from your check-ins list. Your posts stay in the activity feed.', 'bp-check-in' ) ) );
		}

		/**
		 * Function to be called when user click on read more button in activity content and appends the google map in activity content.
		 *
		 * @since 2.3.1
		 */
		public function bpchk_checkin_activity_read_more() {
			if ( ! isset( $_POST['ajaxNonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ajaxNonce'] ) ), 'ajax-nonce' ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'bp-check-in' ) ) );
			}
			if ( class_exists( 'Youzify' ) ) {
				exit();
			}

			$activity_id = ! empty( $_POST['activity_id'] ) ? absint( wp_unslash( $_POST['activity_id'] ) ) : 0;
			$activity    = new BP_Activity_Activity( $activity_id );

			// Logged-out callers reach this too: never reveal the place of an activity the viewer cannot read (group, spam, BuddyBoss privacy).
			if ( empty( $activity->id ) || ! bpchk_user_can_see_activity( $activity, bp_loggedin_user_id() ) ) {
				wp_die();
			}
			echo self::place_map_html( $activity_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in place_map_html().
			wp_die();
		}

		/**
		 * Add buddypress checkin activity on youzer activity.
		 *
		 * @param array $post_types Post types array.
		 * @return array
		 */
		public function bp_checkin_allow_youzer_activity( $post_types ) {
			if ( is_array( $post_types ) ) {
				array_push( $post_types, 'activity_bpchk_chkins' );
			}
			return $post_types;
		}

			/**
			 * Static function to check if youzer wall option enable or not.
			 *
			 * @return boolean
			 */
		public static function bp_checkins_is_youzer_activity() {
			$is_enable = true;
			if ( class_exists( 'Youzer' ) ) {
				$unallowed_activities = yz_option( 'yz_unallowed_activities' );
				if ( ! empty( $unallowed_activities ) ) {
					$unallowed_activities = (array) array_flip( $unallowed_activities );

					if ( ! array_key_exists( 'activity_bpchk_chkins', $unallowed_activities ) ) {
						$is_enable = true;
					} else {
						$is_enable = false;
					}
				}
			}
			return $is_enable;
		}

		/**
		 * Hide the location profile field from display.
		 *
		 * @param array $retval The profile field arguments.
		 * @return array
		 */
		public function bp_checkin_hide_profile_field( $retval ) {
			global $bpchk_globals;

			if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
				$field_id = xprofile_get_field_id_from_name( 'Location' );

				$excludes   = array_filter( array_map( 'trim', explode( ',', $retval['exclude_fields'] ?? '' ) ) );
				$excludes[] = (string) $field_id;
				$excludes   = array_unique( $excludes );

				$retval['exclude_fields'] = implode( ',', $excludes );

				return $retval;
			}

			if ( '1' === $bpchk_globals->enable_location_field ) {

				$field_id = xprofile_get_field_id_from_name( 'Location' );

				// The field must stay in the profile loop on BOTH the view and the
				// edit tabs: on edit so members can set their location (and the
				// Places autocomplete can bind to it), on view so the
				// bpchk_show_xprofile_location filter can render it as a Google Maps
				// link. Excluding it on either tab made the "Profile location field"
				// setting appear to do nothing. Empty values are hidden by
				// BuddyPress itself, so no blank row appears when unset.

				// Force the field onto the register page so members can set a
				// location at signup.
				if ( bp_is_register_page() ) {
					$retval['include_fields'] = $field_id; // IDs separated by comma.
				}
			} else {

				// Setting disabled: the Location field may still exist from when it
				// was enabled, so keep it out of every profile loop. Merge into any
				// existing exclude list instead of overwriting it.
				$field_id = xprofile_get_field_id_from_name( 'Location' );
				if ( $field_id ) {
					$excludes                 = array_filter( array_map( 'trim', explode( ',', $retval['exclude_fields'] ?? '' ) ) );
					$excludes[]               = (string) $field_id;
					$retval['exclude_fields'] = implode( ',', array_unique( $excludes ) );
				}
			}
			return $retval;
		}

		/**
		 * Embedded activity content inline styles.
		 *
		 * @since BuddyPress 9.1.1
		 */
		public function bp_checkin_activity_embed_add_inline_styles() {
			wp_register_style( 'bpchk-embed', false, array(), $this->version );
			wp_add_inline_style( 'bpchk-embed', '.bpchk-place-map{width:100%;margin-top:15px}.bpchk-place-map iframe{width:100%}' );
			wp_print_styles( 'bpchk-embed' );
		}

		/**
		 * Remove checking place from the content.
		 *
		 * @param string $content  The activity content.
		 * @param object $activity The activity object.
		 * @return string
		 */
		public function bp_checkin_get_edit_activity_content( $content, $activity ) {
			if ( 'activity_bpchk_chkins' !== $activity->type ) {
				return $content;
			}
			$activity_id         = $activity->id;
			$bpchk_place_details = bp_activity_get_meta( $activity_id, 'bpchk_place_details', true );
			$place               = isset( $bpchk_place_details['place'] ) ? $bpchk_place_details['place'] : '';
			return str_replace( '-at ' . $place, '', $content );
		}

		/**
		 * Display check-in content for activity editing.
		 *
		 * @param object $activity The activity object.
		 */
		public function bp_checkin_get_chkins_activity_content( $activity ) {
			if ( 'activity_bpchk_chkins' !== $activity->type ) {
				return;
			}

			$this->render_edit_activity_location_map_panle_html( $activity );
			// Only initialise the edit map when the Google Maps API is loaded (it is
			// enqueued only when an API key is configured), else it throws a ReferenceError.
			wp_print_inline_script_tag(
				"jQuery( function () { if ( typeof google !== 'undefined' && google.maps && typeof initialize_edit_map === 'function' ) { initialize_edit_map(); } } );"
			);
		}

		/**
		 * Display html for the edit activity.
		 *
		 * @param object $activity The activity object.
		 * @return void
		 */
		public function render_edit_activity_location_map_panle_html( $activity ) {
			global $bpchk_globals, $allowedposttags;
			$checkin_html = '';
			if ( is_user_logged_in() ) {

				if ( ! self::bp_checkins_is_youzer_activity() ) {
					return;
				}
				$place           = '';
				$latitude        = '';
				$longitude       = '';
				$add_as_my_place = 'yes';
				if ( ! empty( $activity ) ) {
					$activity_id         = $activity->id;
					$bpchk_place_details = bp_activity_get_meta( $activity_id, 'bpchk_place_details', true );
					$place               = ( isset( $bpchk_place_details['place'] ) ) ? $bpchk_place_details['place'] : '';
					// No valid pin (unset, 0,0 or an INF stored before 2.5.2): leave the fields empty.
					list( $latitude, $longitude ) = bpchk_valid_coords( $bpchk_place_details['latitude'] ?? '', $bpchk_place_details['longitude'] ?? '' ) ?? array( '', '' );

					$add_as_my_place = ( isset( $bpchk_place_details['add_as_my_place'] ) ) ? $bpchk_place_details['add_as_my_place'] : '';
				}

				// Create the checkin html.
				if ( $bpchk_globals->apikey ) {
					$add_cat_nonce = wp_create_nonce( 'bpchk-checkins-activity-post' );
					$checkin_html .= '<div class="bp-checkins bp-checkin-panel">';

					$checkin_html     .= '<div class="checkin-by-autocomplete">';
						$checkin_html .= '<input type="text" id="bpchk-autocomplete-edit-place" name="bp-checkin-address" dir="auto" placeholder="' . esc_attr__( 'Start typing your location...', 'bp-check-in' ) . '" value="' . esc_attr( $place ) . '" />';
						$checkin_html .= '<input type="hidden" name="bp-checkin-lat" id="bpchk-checkin-edit-place-lat" value="' . esc_attr( $latitude ) . '"/>';
						$checkin_html .= '<input type="hidden" name="bp-checkin-lng" id="bpchk-checkin-edit-place-lng" value="' . esc_attr( $longitude ) . '"/>';
						$checkin_html .= '<input type="hidden" name="bpchk-checkins-activity-nonce" value="' . esc_attr( $add_cat_nonce ) . '">';
						$checkin_html .= '<input type="checkbox" name="bp-checkin-add-as-place" value="yes" id="bpchk-add-as-edit-place" ' . checked( $add_as_my_place, 'yes', false ) . ' />';
						$checkin_html .= '<label for="bpchk-add-as-edit-place">' . esc_html__( 'Add this location to Check-ins tab', 'bp-check-in' ) . '</label>';
					$checkin_html     .= '</div>';
					$checkin_html     .= '<div class="checkin-by-autocomplete-map" id="checkin-by-autocomplete-edit-map"></div>';
					$checkin_html     .= '<div class="clear"></div>';

					$checkin_html .= '</div>';
					$checkin_html .= wp_nonce_field( 'bpchk-checkins-activity-post-action', 'bpchk-checkins-activity-post-value', true, false );
				}
			}
			echo wp_kses( $checkin_html, self::checkin_panel_allowed_tags() );
		}

		/**
		 * Map embed for a check-in post.
		 *
		 * Empty without a Google Maps key: a keyless embed only shows Google's
		 * error text. Uses the place stored with the post, so rendering makes
		 * no remote call.
		 *
		 * @since 2.5.2
		 *
		 * @param int $activity_id Activity ID.
		 * @return string Escaped HTML, or an empty string.
		 */
		private static function place_map_html( $activity_id ) {
			global $bpchk_globals;
			$activity_id = (int) $activity_id;
			$place       = $activity_id ? bp_activity_get_meta( $activity_id, 'bpchk_place_details', true ) : array();

			if ( empty( $bpchk_globals->apikey ) || empty( $place['place'] ) ) {
				return '';
			}

			$map_url = add_query_arg(
				array(
					'key' => rawurlencode( $bpchk_globals->apikey ),
					'q'   => rawurlencode( $place['place'] ),
				),
				'https://www.google.com/maps/embed/v1/place'
			);

			return '<div id="bpchk-place-map-' . esc_attr( $activity_id ) . '" class="bpchk-place-map" activity-id="' . esc_attr( $activity_id ) . '"><iframe frameborder="0" style="border:0" src="' . esc_url( $map_url ) . '" title="' . esc_attr( $place['place'] ) . '" loading="lazy" allowfullscreen></iframe></div>';
		}

		/**
		 * Markup the composer and edit check-in panels may print.
		 *
		 * Includes the label so the "Add this location" checkbox keeps its
		 * accessible name.
		 *
		 * @since 2.5.2
		 *
		 * @return array
		 */
		private static function checkin_panel_allowed_tags() {
			return array(
				'div'   => array(
					'class' => array(),
					'id'    => array(),
				),
				'input' => array(
					'type'        => array(),
					'id'          => array(),
					'name'        => array(),
					'placeholder' => array(),
					'value'       => array(),
					'checked'     => array(),
					'dir'         => array(),
				),
				'label' => array(
					'for' => array(),
				),
			);
		}
	}
endif;
