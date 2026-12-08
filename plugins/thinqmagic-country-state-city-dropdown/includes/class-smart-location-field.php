<?php
/**
 * Smart Location Field Class
 *
 * @package WPForms_Smart_Location
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPForms_Smart_Location_Field extends WPForms_Field {

	/**
	 * Primary class constructor.
	 */
	public function init() {

		// Define field type information.
		$this->name  = esc_html__( 'Country State City', 'thinqmagic-country-state-city-dropdown' );
		$this->type  = 'smart_location';
		$this->icon  = 'fa-globe';
		$this->order = 200;
		$this->group = 'standard';

		// Hooks.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wpforms_builder_enqueues', array( $this, 'builder_enqueues' ) );
		
		// AJAX hooks for dynamic states.
		add_action( 'wp_ajax_wpf_smart_location_get_states', array( $this, 'ajax_get_states' ) );
		add_action( 'wp_ajax_nopriv_wpf_smart_location_get_states', array( $this, 'ajax_get_states' ) );
	}

	/**
	 * Enqueue builder scripts & styles.
	 */
	public function builder_enqueues() {
		wp_enqueue_style(
			'thinqmagic-country-state-city-dropdown',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/css/smart-location.css',
			array(),
			'1.1.8'
		);

		wp_enqueue_script(
			'wpforms-smart-location-builder',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/smart-location-builder.js',
			array( 'jquery' ),
			'1.1.8',
			true
		);
	}

	/**
	 * Field options panel inside the builder.
	 */
	public function field_options( $field ) {

		$this->field_option( 'basic-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'label', $field );
		$this->field_option( 'description', $field );
		$this->field_option( 'required', $field );
		
		// Add custom toggles for state and city fields
		$hide_state = ! empty( $field['hide_state'] ) ? '1' : '0';
		$tooltip    = esc_html__( 'Check this to hide the State dropdown field.', 'thinqmagic-country-state-city-dropdown' );
		$output     = $this->field_element(
			'toggle',
			$field,
			array(
				'slug'    => 'hide_state',
				'value'   => $hide_state,
				'desc'    => esc_html__( 'Hide State Field', 'thinqmagic-country-state-city-dropdown' ),
				'tooltip' => $tooltip,
			),
			false
		);
		$this->field_element( 'row', $field, array( 'slug' => 'hide_state', 'content' => $output ) );

		$hide_city = ! empty( $field['hide_city'] ) ? '1' : '0';
		$tooltip   = esc_html__( 'Check this to hide the City dropdown field.', 'thinqmagic-country-state-city-dropdown' );
		$output    = $this->field_element(
			'toggle',
			$field,
			array(
				'slug'    => 'hide_city',
				'value'   => $hide_city,
				'desc'    => esc_html__( 'Hide City Field', 'thinqmagic-country-state-city-dropdown' ),
				'tooltip' => $tooltip,
			),
			false
		);
		$this->field_element( 'row', $field, array( 'slug' => 'hide_city', 'content' => $output ) );

		// Pro Features Showcase & Upgrade Card
		$pro_url = 'https://thinqmagictech.com/product/wpforms-country-state-city-dropdown-pro/';
		$output  = '<div class="wpforms-smart-location-pro-card" style="background: linear-gradient(135deg, #f0fdf4 0%, #e0f2fe 100%); border: 1px solid #bae6fd; border-radius: 8px; padding: 14px; margin-top: 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">';
		$output .= '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">';
		$output .= '<span style="font-size: 13px; font-weight: 700; color: #0369a1; display: flex; align-items: center; gap: 6px;"><span style="background: #ff6a00; color: #ffffff; font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px; letter-spacing: 0.5px; text-transform: uppercase;">PRO</span> ' . esc_html__( 'Pro Features Available', 'thinqmagic-country-state-city-dropdown' ) . '</span>';
		$output .= '</div>';
		$output .= '<p style="margin: 0 0 10px 0; font-size: 12px; color: #334155; line-height: 1.5;">' . esc_html__( 'Upgrade to unlock advanced location and autocomplete features for WPForms:', 'thinqmagic-country-state-city-dropdown' ) . '</p>';
		$output .= '<ul style="margin: 0 0 12px 0; padding-left: 18px; font-size: 12px; color: #475569; line-height: 1.6;">';
		$output .= '<li>🚀 <strong>' . esc_html__( 'Google Places Autocomplete', 'thinqmagic-country-state-city-dropdown' ) . '</strong> ' . esc_html__( '(Auto-suggest & fill addresses)', 'thinqmagic-country-state-city-dropdown' ) . '</li>';
		$output .= '<li>🏠 <strong>' . esc_html__( 'Complete Address Block', 'thinqmagic-country-state-city-dropdown' ) . '</strong> ' . esc_html__( '(Street Line 1 & 2, Zip Code)', 'thinqmagic-country-state-city-dropdown' ) . '</li>';
		$output .= '<li>🔒 <strong>' . esc_html__( 'Country Whitelisting / Blacklisting', 'thinqmagic-country-state-city-dropdown' ) . '</strong></li>';
		$output .= '<li>🌐 <strong>' . esc_html__( 'GeoIP Location Auto-Detection', 'thinqmagic-country-state-city-dropdown' ) . '</strong></li>';
		$output .= '<li>🎯 <strong>' . esc_html__( 'Default Country Pre-selection', 'thinqmagic-country-state-city-dropdown' ) . '</strong></li>';
		$output .= '</ul>';
		$output .= '<a href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener noreferrer" style="display: block; text-align: center; background: linear-gradient(135deg, #ff6a00 0%, #ea580c 100%); color: #ffffff; text-decoration: none; font-size: 12px; font-weight: 700; padding: 9px 14px; border-radius: 6px; box-shadow: 0 2px 6px rgba(234, 88, 12, 0.3);">' . esc_html__( 'Upgrade to Pro Version →', 'thinqmagic-country-state-city-dropdown' ) . '</a>';
		$output .= '</div>';
		$this->field_element( 'row', $field, array( 'slug' => 'pro_upsell', 'content' => $output ) );

		$this->field_option( 'basic-options', $field, array( 'markup' => 'close' ) );

		$this->field_option( 'advanced-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'size', $field );
		$this->field_option( 'custom_css', $field );
		$this->field_option( 'label_hide', $field );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'close' ) );
	}

	/**
	 * Field preview inside the builder.
	 */
	public function field_preview( $field ) {
		$this->field_preview_option( 'label', $field );
		
		$hide_state = ! empty( $field['hide_state'] ) && ( '1' === (string) $field['hide_state'] || 'true' === (string) $field['hide_state'] );
		$hide_city  = ! empty( $field['hide_city'] ) && ( '1' === (string) $field['hide_city'] || 'true' === (string) $field['hide_city'] );
		$size       = ! empty( $field['size'] ) ? sanitize_html_class( $field['size'] ) : 'medium';
		$size_class = 'wpforms-field-' . $size;
		?>
		<div class="wpforms-smart-location-preview-container">
			<div class="wpforms-smart-location-preview <?php echo esc_attr( $size_class ); ?>">
				<div class="wpforms-smart-location-preview-country">
					<select disabled class="wpforms-smart-location-country-select">
						<option><?php esc_html_e( 'Country', 'thinqmagic-country-state-city-dropdown' ); ?></option>
					</select>
				</div>
				<div class="wpforms-smart-location-preview-state" <?php if ( $hide_state ) : ?>style="display:none;"<?php endif; ?>>
					<select disabled class="wpforms-smart-location-state-select">
						<option><?php esc_html_e( 'State / Province', 'thinqmagic-country-state-city-dropdown' ); ?></option>
					</select>
				</div>
				<div class="wpforms-smart-location-preview-city" <?php if ( $hide_city ) : ?>style="display:none;"<?php endif; ?>>
					<select disabled class="wpforms-smart-location-city-select">
						<option><?php esc_html_e( 'City', 'thinqmagic-country-state-city-dropdown' ); ?></option>
					</select>
				</div>
			</div>
		</div>
		<?php
		$this->field_preview_option( 'description', $field );
	}

	/**
	 * Field display on the form front-end.
	 */
	public function field_display( $field, $deprecated, $form_data ) {

		$primary   = isset( $field['properties']['inputs']['primary'] ) ? $field['properties']['inputs']['primary'] : array();
		$countries = WPForms_Smart_Location_Data::get_countries();
		
		// Setup field names.
		$country_name       = sprintf( 'wpforms[fields][%d][country]', (int) $field['id'] );
		$country_other_name = sprintf( 'wpforms[fields][%d][country_other]', (int) $field['id'] );
		$state_name         = sprintf( 'wpforms[fields][%d][state]', (int) $field['id'] );
		$state_other_name   = sprintf( 'wpforms[fields][%d][state_other]', (int) $field['id'] );
		$city_name          = sprintf( 'wpforms[fields][%d][city]', (int) $field['id'] );
		$city_other_name    = sprintf( 'wpforms[fields][%d][city_other]', (int) $field['id'] );
		
		// Setup field IDs.
		$country_id       = sprintf( 'wpforms-%d-field_%d-country', (int) $form_data['id'], (int) $field['id'] );
		$country_other_id = sprintf( 'wpforms-%d-field_%d-country-other', (int) $form_data['id'], (int) $field['id'] );
		$state_id         = sprintf( 'wpforms-%d-field_%d-state', (int) $form_data['id'], (int) $field['id'] );
		$state_other_id   = sprintf( 'wpforms-%d-field_%d-state-other', (int) $form_data['id'], (int) $field['id'] );
		$city_id          = sprintf( 'wpforms-%d-field_%d-city', (int) $form_data['id'], (int) $field['id'] );
		$city_other_id    = sprintf( 'wpforms-%d-field_%d-city-other', (int) $form_data['id'], (int) $field['id'] );

		// Check for required attribute.
		$is_required = ! empty( $field['required'] );

		// Classes & size.
		$size       = ! empty( $field['size'] ) ? sanitize_html_class( $field['size'] ) : 'medium';
		$size_class = 'wpforms-field-' . $size;
		$class      = isset( $primary['class'] ) ? implode( ' ', (array) $primary['class'] ) : '';
		$class      = trim( $class );
		
		$hide_state = ! empty( $field['hide_state'] ) && ( '1' === (string) $field['hide_state'] || 'true' === (string) $field['hide_state'] );
		$hide_city  = ! empty( $field['hide_city'] ) && ( '1' === (string) $field['hide_city'] || 'true' === (string) $field['hide_city'] );
		?>
		<div class="wpforms-field-row wpforms-smart-location-wrap <?php echo esc_attr( $size_class ); ?>">

			<!-- 1. Country Dropdown -->
			<div class="wpforms-field-row-block wpforms-full wpforms-first wpforms-smart-location-country">
				<select name="<?php echo esc_attr( $country_name ); ?>" id="<?php echo esc_attr( $country_id ); ?>" class="wpforms-smart-location-country-select <?php echo esc_attr( $class ); ?>" data-target-state="<?php echo esc_attr( $state_id ); ?>" data-target-other="<?php echo esc_attr( $country_other_id ); ?>" <?php if ( $is_required ) : ?>required<?php endif; ?>>
					<option value=""><?php esc_html_e( 'Select Country', 'thinqmagic-country-state-city-dropdown' ); ?></option>
					<?php foreach ( $countries as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="<?php echo esc_attr( $country_other_name ); ?>" id="<?php echo esc_attr( $country_other_id ); ?>" class="wpforms-smart-location-other-input <?php echo esc_attr( $class ); ?>" placeholder="<?php echo esc_attr__( 'Enter Country', 'thinqmagic-country-state-city-dropdown' ); ?>" style="display:none; margin-top:5px;">
			</div>

			<!-- 2. State Dropdown -->
			<div class="wpforms-field-row-block wpforms-full wpforms-smart-location-state" <?php if ( $hide_state ) : ?>style="display:none;"<?php endif; ?>>
				<select name="<?php echo esc_attr( $state_name ); ?>" id="<?php echo esc_attr( $state_id ); ?>" class="wpforms-smart-location-state-select <?php echo esc_attr( $class ); ?>" data-target-other="<?php echo esc_attr( $state_other_id ); ?>" disabled <?php if ( $is_required ) : ?>required<?php endif; ?>>
					<option value=""><?php esc_html_e( 'Select State', 'thinqmagic-country-state-city-dropdown' ); ?></option>
				</select>
				<input type="text" name="<?php echo esc_attr( $state_other_name ); ?>" id="<?php echo esc_attr( $state_other_id ); ?>" class="wpforms-smart-location-other-input <?php echo esc_attr( $class ); ?>" placeholder="<?php echo esc_attr__( 'Enter State', 'thinqmagic-country-state-city-dropdown' ); ?>" style="display:none; margin-top:5px;">
			</div>

			<!-- 3. City Dropdown -->
			<div class="wpforms-field-row-block wpforms-full wpforms-smart-location-city" <?php if ( $hide_city ) : ?>style="display:none;"<?php endif; ?>>
				<select name="<?php echo esc_attr( $city_name ); ?>" id="<?php echo esc_attr( $city_id ); ?>" class="wpforms-smart-location-city-select <?php echo esc_attr( $class ); ?>" data-target-other="<?php echo esc_attr( $city_other_id ); ?>" disabled <?php if ( $is_required ) : ?>required<?php endif; ?>>
					<option value=""><?php esc_html_e( 'Select City', 'thinqmagic-country-state-city-dropdown' ); ?></option>
				</select>
				<input type="text" name="<?php echo esc_attr( $city_other_name ); ?>" id="<?php echo esc_attr( $city_other_id ); ?>" class="wpforms-smart-location-other-input <?php echo esc_attr( $class ); ?>" placeholder="<?php echo esc_attr__( 'Enter City', 'thinqmagic-country-state-city-dropdown' ); ?>" style="display:none; margin-top:5px;">
			</div>

		</div>
		<?php
	}

	/**
	 * Validate field on form submission.
	 *
	 * @param int   $field_id     Field ID.
	 * @param array $field_submit Submitted field data.
	 * @param array $form_data    Form data.
	 */
	public function validate( $field_id, $field_submit, $form_data ) {

		$is_required = ! empty( $form_data['fields'][ $field_id ]['required'] );
		$hide_state  = ! empty( $form_data['fields'][ $field_id ]['hide_state'] );
		$hide_city   = ! empty( $form_data['fields'][ $field_id ]['hide_city'] );

		if ( ! is_array( $field_submit ) ) {
			$field_submit = array();
		}

		$country       = isset( $field_submit['country'] ) ? trim( $field_submit['country'] ) : '';
		$country_other = isset( $field_submit['country_other'] ) ? trim( $field_submit['country_other'] ) : '';
		$state         = isset( $field_submit['state'] ) ? trim( $field_submit['state'] ) : '';
		$state_other   = isset( $field_submit['state_other'] ) ? trim( $field_submit['state_other'] ) : '';
		$city          = isset( $field_submit['city'] ) ? trim( $field_submit['city'] ) : '';
		$city_other    = isset( $field_submit['city_other'] ) ? trim( $field_submit['city_other'] ) : '';

		// If field is marked required in WPForms
		if ( $is_required ) {
			// 1. Country Validation
			if ( empty( $country ) ) {
				wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'This field is required. Please select a country.', 'thinqmagic-country-state-city-dropdown' );
				return;
			}
			if ( $country === 'other' && empty( $country_other ) ) {
				wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'This field is required. Please enter a country.', 'thinqmagic-country-state-city-dropdown' );
				return;
			}

			// 2. State Validation (if not hidden)
			if ( ! $hide_state ) {
				if ( $country === 'other' || $state === 'other' ) {
					if ( empty( $state_other ) ) {
						wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'This field is required. Please enter a state/province.', 'thinqmagic-country-state-city-dropdown' );
						return;
					}
				} elseif ( empty( $state ) && empty( $state_other ) ) {
					wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'This field is required. Please select a state/province.', 'thinqmagic-country-state-city-dropdown' );
					return;
				}
			}

			// 3. City Validation (if not hidden)
			if ( ! $hide_city ) {
				if ( $country === 'other' || $state === 'other' || $city === 'other' ) {
					if ( empty( $city_other ) ) {
						wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'This field is required. Please enter a city.', 'thinqmagic-country-state-city-dropdown' );
						return;
					}
				} elseif ( empty( $city ) && empty( $city_other ) ) {
					wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'This field is required. Please select a city.', 'thinqmagic-country-state-city-dropdown' );
					return;
				}
			}
		} else {
			// Even if field is optional, if "Other" is chosen, text input must not be left blank
			if ( $country === 'other' && empty( $country_other ) ) {
				wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'Please enter your country.', 'thinqmagic-country-state-city-dropdown' );
				return;
			}
			if ( ! $hide_state && $state === 'other' && empty( $state_other ) ) {
				wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'Please enter your state/province.', 'thinqmagic-country-state-city-dropdown' );
				return;
			}
			if ( ! $hide_city && $city === 'other' && empty( $city_other ) ) {
				wpforms()->process->errors[ $form_data['id'] ][ $field_id ] = esc_html__( 'Please enter your city.', 'thinqmagic-country-state-city-dropdown' );
				return;
			}
		}
	}

	/**
	 * Format and validate field.
	 */
	public function format( $field_id, $field_submit, $form_data ) {

		if ( ! is_array( $field_submit ) ) {
			$field_submit = array();
		}

		$country       = ! empty( $field_submit['country'] ) ? sanitize_text_field( $field_submit['country'] ) : '';
		$country_other = ! empty( $field_submit['country_other'] ) ? sanitize_text_field( $field_submit['country_other'] ) : '';
		$state         = ! empty( $field_submit['state'] ) ? sanitize_text_field( $field_submit['state'] ) : '';
		$state_other   = ! empty( $field_submit['state_other'] ) ? sanitize_text_field( $field_submit['state_other'] ) : '';
		$city          = ! empty( $field_submit['city'] ) ? sanitize_text_field( $field_submit['city'] ) : '';
		$city_other    = ! empty( $field_submit['city_other'] ) ? sanitize_text_field( $field_submit['city_other'] ) : '';

		// Get human-readable names.
		$countries = WPForms_Smart_Location_Data::get_countries();
		
		if ( $country === 'other' ) {
			$country_name = $country_other;
			// If country is custom, state and city must be custom too
			$state_name = $state_other;
			$city_name  = $city_other;
		} else {
			$country_name = isset( $countries[ $country ] ) ? $countries[ $country ] : $country;
			
			if ( $state === 'other' ) {
				$state_name = $state_other;
				$city_name  = $city_other; // City also becomes custom
			} else {
				$states = WPForms_Smart_Location_Data::get_states( $country );
				$state_name = ( $states && isset( $states[ $state ] ) ) ? $states[ $state ] : $state;
				
				if ( $city === 'other' ) {
					$city_name = $city_other;
				} else {
					$city_name = $city; // Native dropdown value
				}
			}
		}

		// Build final display string: City, State, Country
		$parts = array_filter( array( $city_name, $state_name, $country_name ) );
		$value = implode( ', ', $parts );

		// Set the formatted value.
		wpforms()->process->fields[ $field_id ] = array(
			'name'  => isset( $form_data['fields'][ $field_id ]['label'] ) ? sanitize_text_field( $form_data['fields'][ $field_id ]['label'] ) : '',
			'value' => $value,
			'id'    => absint( $field_id ),
			'type'  => $this->type,
			'country_raw' => $country,
			'state_raw'   => $state,
			'city'        => $city_name,
			'state'       => $state_name,
			'country'     => $country_name,
		);
	}

	/**
	 * Enqueue frontend scripts.
	 */
	public function enqueue_scripts() {
		wp_enqueue_script(
			'thinqmagic-country-state-city-dropdown',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/smart-location.js',
			array( 'jquery' ),
			'1.1.8',
			true
		);

		wp_localize_script(
			'thinqmagic-country-state-city-dropdown',
			'wpforms_smart_location_vars',
			array(
				'ajaxurl'   => admin_url( 'admin-ajax.php' ),
				'pluginurl' => plugin_dir_url( dirname( __FILE__ ) ),
				'nonce'     => wp_create_nonce( 'wpforms_smart_location_nonce' ),
				'i18n_state' => esc_html__( 'Select State', 'thinqmagic-country-state-city-dropdown' ),
				'i18n_city'  => esc_html__( 'Select City', 'thinqmagic-country-state-city-dropdown' ),
			)
		);
		
		wp_enqueue_style(
			'thinqmagic-country-state-city-dropdown',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/css/smart-location.css',
			array(),
			'1.1.8'
		);
	}

	/**
	 * AJAX handler for getting states.
	 */
	public function ajax_get_states() {
		check_ajax_referer( 'wpforms_smart_location_nonce', 'nonce' );

		$country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
		
		if ( ! empty( $country ) && 'other' !== $country ) {
			$states = WPForms_Smart_Location_Data::get_states( $country );
			if ( $states ) {
				wp_send_json_success( $states );
			}
		}

		wp_send_json_error();
	}
}
