<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.0
 * @package    VCFFW
 * @subpackage VCFFW\Admin
 */

namespace VCffw\Admin;

use VCffw\Config\Vcffw_Config;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Vcffw_Settings {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	*/
	private $plugin_name = Vcffw_Config::PLUGIN_NAME;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version = Vcffw_Config::PLUGIN_VERSION;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'vcffw_fields_menu' ) );
		add_action( 'admin_init', array( $this, 'vcffw_fields_settings' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_settings_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_custom_variation_fields' ), 10, 2 );
	}

	/**
	 * Register admin page for vcffw fields.
	 */
	public function vcffw_fields_menu() {
		add_menu_page(
			esc_html__( 'VCFFW Fields', 'variations-custom-fields-for-woocommerce' ),  // Page title.
			esc_html__( 'VCFFW Fields', 'variations-custom-fields-for-woocommerce' ),  // Menu title.
			'manage_options',  // Capability.
			'vcffw-fields',  // Menu slug.
			array( $this, 'vcffw_fields_page' ),  // Function to display page content.
			'dashicons-editor-table',  // Icon.
			20 // Position.
		);
	}

	/**
	 * Register settings for vcffw fields.
	 */
	public function vcffw_fields_settings() {
		register_setting(
			'vcffw_fields_group',  // Option group.
			'vcffw_fields',        // Option name.
			array( $this, 'sanitize_vcffw_fields' ) // Sanitize callback.
		);
	}
	/**
	 *  Sanitize the input before saving to the database.
	 * @param mixed $input
	 * @return array
	 */
	public function sanitize_vcffw_fields( $input ) {
		$sanitized_input = array();

		if ( isset( $input['vcffw_field_names'] ) && is_array( $input['vcffw_field_names'] ) ) {
			foreach ( $input['vcffw_field_names'] as $key => $value ) {
				$sanitized_input['vcffw_field_names'][$key] = sanitize_text_field( $value );
			}
		}

		if ( isset( $input['vcffw_field_types'] ) && is_array( $input['vcffw_field_types'] ) ) {
			foreach ( $input['vcffw_field_types'] as $key => $value ) {
				$sanitized_input['vcffw_field_types'][$key] = sanitize_text_field( $value );
			}
		}

		if ( isset( $input['vcffw_field_options'] ) && is_array( $input['vcffw_field_options'] ) ) {
			foreach ( $input['vcffw_field_options'] as $key => $options ) {
				if ( is_array( $options ) ) {
					$sanitized_input['vcffw_field_options'][$key] = array_map( 'sanitize_text_field', $options );
				} else {
					// Handle the case where options is not an array.
					$sanitized_input['vcffw_field_options'][$key] = array( sanitize_text_field( $options ) );
				}
			}
		}
		return $sanitized_input;
	}

	/**
	 * Display the admin page.
	 *
	 * @return void
	 */
	public function vcffw_fields_page() {
		// Check if the form is submitted and validate nonce.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			
			if ( isset( $_POST['vcffw_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vcffw_nonce'] ) ), 'vcffw_action' ) ) {

				$fields = array(
					'vcffw_field_names'   => isset( $_POST['vcffw_fields']['vcffw_field_names'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['vcffw_fields']['vcffw_field_names'] ) ) : array(),
					'vcffw_field_types'   => isset( $_POST['vcffw_fields']['vcffw_field_types'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['vcffw_fields']['vcffw_field_types'] ) ) : array(),
					'vcffw_field_options' => isset( $_POST['vcffw_fields']['vcffw_field_options'] ) ? map_deep( wp_unslash( $_POST['vcffw_fields']['vcffw_field_options'] ), 'sanitize_text_field' ) : array(),
				);
			}
			else {
				// Handle the error if nonce verification fails.
				wp_die( __( 'Nonce verification failed. Please refresh the page and try again.', 'variations-custom-fields-for-woocommerce' ) );
			}

			// Update the option in the database.
			update_option( 'vcffw_fields', $fields );

			// Display success message.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Fields saved successfully!', 'variations-custom-fields-for-woocommerce' ) . '</p></div>';
		}

		// Retrieve saved fields with defaults.
		$vcffw_fields = get_option( 'vcffw_fields', array( 'vcffw_field_names' => array(), 'vcffw_field_types' => array(), 'vcffw_field_options' => array() ) );
	?>
	<div class="vcffw-wrap">
		<h1><?php esc_html_e( 'Variation Custom Field for WooCommerce Fields', 'variations-custom-fields-for-woocommerce' ); ?></h1>

		<form method="post" action="">
		<?php wp_nonce_field( 'vcffw_action', 'vcffw_nonce' ); ?>

		<?php settings_fields( 'vcffw_fields_group' ); ?>
		<?php do_settings_sections( 'vcffw-fields' ); ?>

		<div id="vcffw-fields-container">
			<?php if ( !empty( $vcffw_fields['vcffw_field_names'] ) ) {
				foreach ( $vcffw_fields['vcffw_field_names'] as $key => $field_name ) { ?>
					<div class="field-selection">
						<label for="field-name"><?php esc_html_e( 'Field Name:', 'variations-custom-fields-for-woocommerce' ); ?></label>
						<input type="text" name="vcffw_fields[vcffw_field_names][]" value="<?php echo esc_attr( $field_name ); ?>" placeholder="Enter field name" required/>
						<label for="field-type"><?php esc_html_e( 'Field Type:', 'variations-custom-fields-for-woocommerce' ); ?></label>
						<select name="vcffw_fields[vcffw_field_types][]" class="field-type-select">
							<option value="text" <?php selected( $vcffw_fields['vcffw_field_types'][$key], 'text' ); ?>><?php esc_html_e( 'Text', 'variations-custom-fields-for-woocommerce' ); ?></option>
							<option value="textarea" <?php selected( $vcffw_fields['vcffw_field_types'][$key], 'textarea' ); ?>><?php esc_html_e( 'Textarea', 'variations-custom-fields-for-woocommerce' ); ?></option>
							<option value="number" <?php selected( $vcffw_fields['vcffw_field_types'][$key], 'number' ); ?>><?php esc_html_e( 'Number', 'variations-custom-fields-for-woocommerce' ); ?></option>
							<option value="select" <?php selected( $vcffw_fields['vcffw_field_types'][$key], 'select' ); ?>><?php esc_html_e( 'Select', 'variations-custom-fields-for-woocommerce' ); ?></option>
							<option value="checkbox" <?php selected( $vcffw_fields['vcffw_field_types'][$key], 'checkbox' ); ?>><?php esc_html_e( 'Checkbox', 'variations-custom-fields-for-woocommerce' ); ?></option>
							<option value="radio" <?php selected( $vcffw_fields['vcffw_field_types'][$key], 'radio' ); ?>><?php esc_html_e( 'Radio Button', 'variations-custom-fields-for-woocommerce' ); ?></option>
						</select>
						<button type="button" class="remove-field button">Remove</button>

						<!-- Additional options for select/checkbox will be appended here -->
						<div class="additional-options" style="display: <?php echo in_array( $vcffw_fields['vcffw_field_types'][$key], ['select', 'radio'] ) ? 'block' : 'none'; ?>">
							<label><?php esc_html_e( 'Options:', 'variations-custom-fields-for-woocommerce' ); ?></label>
							<div class="option-container">
								<?php if ( !empty( $vcffw_fields['vcffw_field_options'][$key] ) ): ?>
									<?php foreach ( $vcffw_fields['vcffw_field_options'][$key] as $option ): ?>
										<div class="option-item">
											<input type="text" name="vcffw_fields[vcffw_field_options][<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( $option ); ?>" placeholder="Enter option" />
											<button type="button" class="remove-option button">Remove Option</button>
										</div>
									<?php endforeach; ?>
								<?php else: ?>
									<div class="option-item">
										<input type="text" name="vcffw_fields[vcffw_field_options][<?php echo esc_attr( $key ); ?>][]" placeholder="Enter option"  />
										<button type="button" class="remove-option button">Remove Option</button>
									</div>
								<?php endif; ?>
							</div>
							<button type="button" class="add-option button">Add Option</button>
						</div>
					</div>
					<?php }
					}
				?>
		</div>
		<button type="button" id="add-field-button" class="button">Add Field</button>
		<?php submit_button(); ?>
	</form>
	</div>
	<?php
	}


	/**
	 * Create new fields for variations.
	 *
	 * @param int   $loop           Loop counter used for variations.
	 * @param array $variation_data Data of the current variation.
	 * @param object $variation     The variation object.
	 */
	public function variation_settings_fields( $loop, $variation_data, $variation ) {
		// Get the saved custom fields from vcffw_fields option.
		$vcffw_fields = get_option( 'vcffw_fields', array() );

		if ( ! empty( $vcffw_fields['vcffw_field_names'] ) && ! empty( $vcffw_fields['vcffw_field_types'] ) ) {
			foreach ( $vcffw_fields['vcffw_field_names'] as $key => $field_name ) {
				$field_type = $vcffw_fields['vcffw_field_types'][ $key ];

				switch ( $field_type ) {
					case 'text':
						woocommerce_wp_text_input(
							array(
								'id'    => 'vcffw_variant_' . sanitize_key( $field_name ) . '[' . $variation->ID . ']',
								'label' => esc_html( $field_name ),
								'value' => get_post_meta( $variation->ID, 'vcffw_variant_' . sanitize_key( $field_name ), true ),
							)
						);
						break;

					case 'textarea':
						woocommerce_wp_textarea_input(
							array(
								'id'    => 'vcffw_variant_' . sanitize_key( $field_name ) . '[' . $variation->ID . ']',
								'label' => esc_html( $field_name ),
								'value' => get_post_meta( $variation->ID, 'vcffw_variant_' . sanitize_key( $field_name ), true ),
							)
						);
						break;

					case 'number':
						woocommerce_wp_text_input(
							array(
								'id'    => 'vcffw_variant_' . sanitize_key( $field_name ) . '[' . $variation->ID . ']',
								'label' => esc_html( $field_name ),
								'value' => get_post_meta( $variation->ID, 'vcffw_variant_' . sanitize_key( $field_name ), true ),
								'type'  => 'number',
							)
						);
						break;

					case 'checkbox':
						woocommerce_wp_checkbox(
							array(
								'id'    => 'vcffw_variant_' . sanitize_key( $field_name ) . '[' . $variation->ID . ']',
								'label' => esc_html( $field_name ),
								'class'	  => 'vcffw_check_box',
								'value' => get_post_meta( $variation->ID, 'vcffw_variant_' . sanitize_key( $field_name ), true ) === 'yes' ? 'yes' : 'no',
							)
						);
					break;

					case 'select':
						// Get saved options from vcffw_field_options array.
						$options = ! empty( $vcffw_fields['vcffw_field_options'][ $key ] ) ? $vcffw_fields['vcffw_field_options'][ $key ] : array();
						$options_array = array( '' => __( 'Select an option', 'variations-custom-fields-for-woocommerce' ) );

						// Create an options array for the select field.
						foreach ( $options as $option ) {
							$options_array[ sanitize_title( $option ) ] = esc_html( $option );
						}

						woocommerce_wp_select(
							array(
								'id'      => 'vcffw_variant_' . sanitize_key( $field_name ) . '[' . $variation->ID . ']',
								'class'	  => 'vcffw_select_box',
								'label'   => esc_html( $field_name ),
								'value'   => get_post_meta( $variation->ID, 'vcffw_variant_' . sanitize_key( $field_name ), true ),
								'options' => $options_array,
							)
						);
					break;

					case 'radio':
						// Get saved options from vcffw_field_options array.
						$options = ! empty( $vcffw_fields['vcffw_field_options'][ $key ] ) ? $vcffw_fields['vcffw_field_options'][ $key ] : array();
						$options_array = array();

						// Create an options array for the radio field.
						foreach ( $options as $option ) {
							$options_array[ sanitize_title( $option ) ] = esc_html( $option );
						}

						woocommerce_wp_radio(
							array(
								'id'      => 'vcffw_variant_' . sanitize_key( $field_name ) . '[' . $variation->ID . ']',
								'label'   => esc_html( $field_name ),
								'value'   => get_post_meta( $variation->ID, 'vcffw_variant_' . sanitize_key( $field_name ), true ),
								'options' => $options_array,
								'class'	  => 'vcffw_radiobutton',

							)
						);
					break;
				}
			}
		}
	}

	/**
	 * Save custom variation fields.
	 *
	 * @param int $variation_id The ID of the variation being saved.
	 */
	public function save_custom_variation_fields( $variation_id ) {
		// Verify the nonce.
		if ( ! isset( $_POST['vcffw_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vcffw_nonce'] ) ), 'vcffw_action' ) ) {
			wp_die( __( 'Invalid nonce. Please try again.', 'variations-custom-fields-for-woocommerce' ) );
		}
		// Get the saved custom fields from vcffw_fields option.
		$vcffw_fields = get_option( 'vcffw_fields', array() );
		if ( ! empty( $vcffw_fields['vcffw_field_names'] ) ) {
			foreach ( $vcffw_fields['vcffw_field_names'] as $key => $field_name ) {
				$field_type = $vcffw_fields['vcffw_field_types'][ $key ];
				switch ( $field_type ) {
					case 'text':
					case 'textarea':
					case 'number':
					case 'radio':
					case 'select':
						// Check if the select field value exists in the $_POST data.
						if ( isset( $_POST[ 'vcffw_variant_' . sanitize_key( $field_name ) ][ $variation_id ] ) ) {
							$field_value = sanitize_text_field( wp_unslash( $_POST[ 'vcffw_variant_' . sanitize_key( $field_name ) ][ $variation_id ] ) );
							// Save the value in post meta.
							update_post_meta( $variation_id, 'vcffw_variant_' . sanitize_key( $field_name ), $field_value );
						}
						break;
					case 'checkbox':
						$field_value = isset( $_POST[ 'vcffw_variant_' . sanitize_key( $field_name ) ][ $variation_id ] ) ? 'yes' : 'no';
						update_post_meta( $variation_id, 'vcffw_variant_' . sanitize_key( $field_name ), $field_value );
						break;
				}
			}
		}
	}
}
