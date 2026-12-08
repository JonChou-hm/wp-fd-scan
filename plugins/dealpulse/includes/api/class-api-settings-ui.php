<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
if ( ! defined( 'ABSPATH' ) ) {
/**
 * Class-api-settings-ui.
 *
 * @package WPEXT_Dealpulse
 */
	exit;
}

/**
 * REST: schema-driven settings UI (tabs + values).
 *
 * GET  /wpext-dealpulse/v1/settings-ui
 * POST /wpext-dealpulse/v1/settings-ui  body: { "tab": "setting2", "values": { ... } }
 *
 * @package WPEXT_Dealpulse
 */
if ( ! class_exists( 'WPEXT_DEALPULSE_Api_Settings_Ui' ) ) {

	class WPEXT_DEALPULSE_Api_Settings_Ui extends WPEXT_DEALPULSE_Api {

		/**
		 * Run.
		 */
		public function run() {
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}

		/**
		 * Register routes.
		 */
		public function register_routes() {
			$namespace = $this->namespace . $this->version;

			register_rest_route(
				$namespace,
				'/settings-ui',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( $this, 'get_schema_and_values' ),
						'permission_callback' => array( $this, 'permissions' ),
					),
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'save_tab' ),
						'permission_callback' => array( $this, 'permissions' ),
					),
				)
			);
		}

		/**
		 * Summary.
		 * @return bool|WP_Error
		 */
		public function permissions() {
			return WPEXT_Dealpulse_Security::rest_admin_permission();
		}

		/**
		 * One field row for REST schema output.
		 *
		 * @param array<string, mixed> $field Field definition.
		 * @return array<string, mixed>|null
		 */
		protected function format_field_for_ui_response( $field ) {
			if ( ! is_array( $field ) ) {
				return null;
			}
			$f = array(
				'id'              => sanitize_key( $field['id'] ?? '' ),
				'type'            => sanitize_key( $field['type'] ?? 'text' ),
				'label'           => isset( $field['label'] ) ? wp_kses_post( $field['label'] ) : '',
				'description'     => isset( $field['description'] ) ? wp_kses_post( $field['description'] ) : '',
				'placeholder'     => isset( $field['placeholder'] ) ? sanitize_text_field( (string) $field['placeholder'] ) : '',
				'default'         => $field['default'] ?? null,
				'options'         => isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array(),
				'rows'            => isset( $field['rows'] ) ? absint( $field['rows'] ) : 4,
				'min'             => isset( $field['min'] ) ? $field['min'] : null,
				'max'             => isset( $field['max'] ) ? $field['max'] : null,
				'step'            => isset( $field['step'] ) ? $field['step'] : null,
				'content'         => isset( $field['content'] ) ? wp_kses_post( $field['content'] ) : '',
				'allow_free_text' => ! empty( $field['allow_free_text'] ),
				'buttons'         => array(),
			);
			if ( '' === $f['id'] ) {
				return null;
			}
			if ( 'link_buttons' === $f['type'] && ! empty( $field['buttons'] ) && is_array( $field['buttons'] ) ) {
				foreach ( $field['buttons'] as $btn ) {
					if ( ! is_array( $btn ) ) {
						continue;
					}
					$f['buttons'][] = array(
						'label'            => isset( $btn['label'] ) ? sanitize_text_field( (string) $btn['label'] ) : '',
						'url'              => isset( $btn['url'] ) ? esc_url_raw( (string) $btn['url'] ) : '',
						'opens_in_new_tab' => ! empty( $btn['opens_in_new_tab'] ),
					);
				}
			}
			if ( ! empty( $field['depends_on'] ) && is_array( $field['depends_on'] ) ) {
				$f['depends_on'] = $field['depends_on'];
			}

			return $f;
		}

		/**
		 * One section row for REST schema output.
		 *
		 * @param array<string, mixed> $sec Section definition.
		 * @return array<string, mixed>
		 */
		protected function format_section_for_ui_response( $sec ) {
			$sec     = is_array( $sec ) ? $sec : array();
			$sec_row = array(
				'id'          => sanitize_key( $sec['id'] ?? 'section' ),
				'title'       => isset( $sec['title'] ) ? wp_kses_post( $sec['title'] ) : '',
				'description' => isset( $sec['description'] ) ? wp_kses_post( $sec['description'] ) : '',
				'fields'      => array(),
			);
			foreach ( $sec['fields'] ?? array() as $field ) {
				$formatted = $this->format_field_for_ui_response( $field );
				if ( null !== $formatted ) {
					$sec_row['fields'][] = $formatted;
				}
			}

			return $sec_row;
		}

		/**
		 * Strip PHP-only keys from schema sent to JS.
		 *
		 * @param array<int, array<string, mixed>> $tabs Tabs.
		 * @return array<int, array<string, mixed>>
		 */
		protected function tabs_for_response( $tabs ) {
			$out = array();
			foreach ( $tabs as $tab ) {
				$tab = is_array( $tab ) ? $tab : array();
				$row = array(
					'slug'        => sanitize_key( $tab['slug'] ?? '' ),
					'label'       => isset( $tab['label'] ) ? wp_kses_post( $tab['label'] ) : '',
					'sections'    => array(),
					'subsections' => array(),
				);
				foreach ( $tab['sections'] ?? array() as $sec ) {
					$row['sections'][] = $this->format_section_for_ui_response( $sec );
				}
				foreach ( $tab['subsections'] ?? array() as $sub ) {
					if ( ! is_array( $sub ) ) {
						continue;
					}
					$sub_id = sanitize_key( $sub['id'] ?? '' );
					if ( '' === $sub_id ) {
						continue;
					}
					$sub_row = array(
						'id'       => $sub_id,
						'label'    => isset( $sub['label'] ) ? wp_kses_post( $sub['label'] ) : '',
						'sections' => array(),
					);
					foreach ( $sub['sections'] ?? array() as $sec ) {
						$sub_row['sections'][] = $this->format_section_for_ui_response( $sec );
					}
					$row['subsections'][] = $sub_row;
				}
				if ( $row['slug'] ) {
					$out[] = $row;
				}
			}

			return $out;
		}

		/**
		 * Summary.
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response
		 */
		public function get_schema_and_values( $request ) {
			$tabs = wpext_dealpulse_get_settings_tabs_registry();

			return rest_ensure_response(
				array(
					'tabs'   => $this->tabs_for_response( $tabs ),
					'values' => wpext_dealpulse_get_tabs_settings_values(),
				)
			);
		}

		/**
		 * Summary.
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public function save_tab( $request ) {
			$params = $request->get_json_params();
			if ( empty( $params ) || ! is_array( $params ) ) {
				$params = $request->get_params();
			}

			$tab = isset( $params['tab'] ) ? sanitize_key( (string) $params['tab'] ) : '';
			$raw = isset( $params['values'] ) ? $params['values'] : null;

			if ( '' === $tab ) {
				return new WP_Error(
					'rest_missing_tab',
					__( 'Missing tab parameter.', 'dealpulse' ),
					array( 'status' => 400 )
				);
			}

			if ( ! is_array( $raw ) ) {
				return new WP_Error(
					'rest_invalid_param',
					__( 'Values must be an object.', 'dealpulse' ),
					array( 'status' => 400 )
				);
			}

			$sanitized = wpext_dealpulse_sanitize_tab_patch( $tab, $raw );
			if ( is_wp_error( $sanitized ) ) {
				return $sanitized;
			}

			$tab     = sanitize_key( $tab );
			$message = __( 'Settings saved.', 'dealpulse' );

			/**
			 * Filter sanitized tab values before they are stored.
			 *
			 * Return a WP_Error to abort the save (message is shown in the UI).
			 * Add-ons can run side effects here.
			 *
			 * @param array  $sanitized Sanitized values for the tab.
			 * @param string $tab       Tab slug.
			 * @param array  $raw       Raw submitted values.
			 */
			$sanitized = apply_filters( 'wpext_dealpulse_settings_tab_pre_save', $sanitized, $tab, $raw );
			if ( is_wp_error( $sanitized ) ) {
				return $sanitized;
			}

			/**
			 * Filter the success message returned after saving a tab.
			 *
			 * @param string $message   Message.
			 * @param string $tab       Tab slug.
			 * @param array  $sanitized Saved values.
			 */
			$message = (string) apply_filters( 'wpext_dealpulse_settings_tab_saved_message', $message, $tab, $sanitized );

			$all         = wpext_dealpulse_get_tabs_settings_values();
			$all[ $tab ] = $sanitized;

			wpext_dealpulse_update_tabs_settings_values( $all );

			return rest_ensure_response(
				array(
					'success' => true,
					'message' => $message,
					'values'  => wpext_dealpulse_get_tabs_settings_values(),
				)
			);
		}

		public static function get_instance() {
			/**
			 * @var mixed Summary.
			 */
			static $instance = null;
			if ( null === $instance ) {
				$instance = new self();
			}

			return $instance;
		}
	}
}

/**
 * Summary.
 * @return WPEXT_DEALPULSE_Api_Settings_Ui
 */
function wpext_dealpulse_api_settings_ui() { // phpcs:ignore
	return WPEXT_DEALPULSE_Api_Settings_Ui::get_instance();
}

wpext_dealpulse_api_settings_ui()->run();
