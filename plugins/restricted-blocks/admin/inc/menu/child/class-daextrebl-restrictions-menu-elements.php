<?php
/**
 * Class used to implement the back-end functionalities of the "Restrictions" menu.
 *
 * @package restricted-blocks
 */

/**
 * Class used to implement the back-end functionalities of the "Restrictions" menu.
 */
class Daextrebl_Restrictions_Menu_Elements extends Daextrebl_Menu_Elements {

	/**
	 * Daextrebl_Dashboard_Menu_Elements constructor.
	 *
	 * @param object $shared The shared class.
	 * @param string $page_query_param The page query parameter.
	 * @param string $config The config parameter.
	 */
	public function __construct( $shared, $page_query_param, $config ) {

		parent::__construct( $shared, $page_query_param, $config );

		$this->menu_slug          = 'restriction';
		$this->slug_plural        = 'restrictions';
		$this->label_singular     = __( 'Restriction', 'restricted-blocks');
		$this->label_plural       = __( 'Restrictions', 'restricted-blocks');
		$this->primary_key        = 'restriction_id';
		$this->db_table           = 'restriction';
		$this->list_table_columns = array(
			array(
				'db_field' => 'name',
				'label'    => __( 'Name', 'restricted-blocks'),
			),
			array(
				'db_field'                => 'type',
				'label'                   => 'Type',
				'prepare_displayed_value' => array( $shared, 'get_restriction_type_name' ),
			),
		);
		$this->searchable_fields  = array(
			'name',
		);

		$this->default_values = array(
			'name'               => '',
			'type'               => 1,
			'mode'               => 0,
			'restriction_id'     => 0,
			'device'             => 0,
			'start_date'         => '',
			'end_date'           => '',
			'capabilities'       => '',
			'ip_address'         => '',
			'cookie_name'        => '',
			'cookie_value'       => '',
			'header_name'        => '',
			'header_value'       => '',
			'output_behavior'    => 1,
			'output_image'       => esc_url( $this->shared->get( 'url' ) . 'shared/assets/img/padlock.svg' ),
			'output_title'       => 'Restricted Content',
			'output_description' => "Sorry, this content isn't available right now.",
			'output_button'      => 'Submit',
			'output_validation'  => 'Please enter a valid value.',
			'password'           => '',
		);
	}

	/**
	 * Process the add/edit form submission of the menu. Specifically the following tasks are performed:
	 *
	 * 1. Sanitization
	 * 2. Validation
	 * 3. Database update
	 *
	 * @return void
	 */
	public function process_form() {

		if ( isset( $_POST['update_id'] ) ||
			isset( $_POST['form_submitted'] ) ) {

			// Nonce verification.
			check_admin_referer( 'daextrebl_create_update_' . $this->menu_slug, 'daextrebl_create_update_' . $this->menu_slug . '_nonce' );

		}

		// Preliminary operations ---------------------------------------------------------------------------------------------.
		global $wpdb;

		// Sanitization -------------------------------------------------------------------------------------------------------.

		$data = array();

		// Actions.
		$data['update_id']      = isset( $_POST['update_id'] ) ? intval( $_POST['update_id'], 10 ) : null;
		$data['form_submitted'] = isset( $_POST['form_submitted'] ) ? intval( $_POST['form_submitted'], 10 ) : null;

		// Sanitization.
		if ( ! is_null( $data['update_id'] ) || ! is_null( $data['form_submitted'] ) ) {

			// Main Form data.
			$data['name']               = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : null;
			$data['type']               = isset( $_POST['type'] ) ? intval( $_POST['type'], 10 ) : null;
			$data['device']             = isset( $_POST['device'] ) ? intval( $_POST['device'], 10 ) : null;
			$data['start_date']         = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : null;
			$data['end_date']           = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : null;
			$data['capabilities']       = isset( $_POST['capabilities'] ) ? sanitize_textarea_field( wp_unslash( $_POST['capabilities'] ) ) : null;
			$data['ip_address']         = isset( $_POST['ip_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ip_address'] ) ) : null;
			$data['cookie_name']        = isset( $_POST['cookie_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cookie_name'] ) ) : null;
			$data['cookie_value']       = isset( $_POST['cookie_value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cookie_value'] ) ) : null;
			$data['output_behavior']    = isset( $_POST['output_behavior'] ) ? sanitize_text_field( wp_unslash( $_POST['output_behavior'] ) ) : null;
			$data['output_image']       = isset( $_POST['output_image'] ) ? esc_url_raw( wp_unslash( $_POST['output_image'] ) ) : null;
			$data['output_title']       = isset( $_POST['output_title'] ) ? sanitize_text_field( wp_unslash( $_POST['output_title'] ) ) : null;
			$data['output_description'] = isset( $_POST['output_description'] ) ? sanitize_text_field( wp_unslash( $_POST['output_description'] ) ) : null;
			$data['output_button']      = isset( $_POST['output_button'] ) ? sanitize_text_field( wp_unslash( $_POST['output_button'] ) ) : null;
			$data['output_validation']  = isset( $_POST['output_validation'] ) ? sanitize_text_field( wp_unslash( $_POST['output_validation'] ) ) : null;
			$data['header_name']        = isset( $_POST['header_name'] ) ? sanitize_text_field( wp_unslash( $_POST['header_name'] ) ) : null;
			$data['header_value']       = isset( $_POST['header_value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['header_value'] ) ) : null;
			$data['password']           = isset( $_POST['password'] ) ? sanitize_text_field( wp_unslash( $_POST['password'] ) ) : null;
			$data['mode']               = isset( $_POST['mode'] ) ? 1 : 0;

			// Sanitize the single Capabilities.
			$validated_capability_a = array();
			$capability_a           = preg_split( '/\r\n|[\r\n]/', $data['capabilities'] );
			foreach ( $capability_a as $key => $capability ) {
				$validated_capability_a[] = sanitize_key( $capability );
			}
			$data['capabilities'] = implode( PHP_EOL, $validated_capability_a );

			// Validate the single IP Addresses.
			$validated_ip_address_a = array();
			$ip_address_a           = preg_split( '/\r\n|[\r\n]/', $data['ip_address'] );
			foreach ( $ip_address_a as $key => $ip_address ) {
				if ( rest_is_ip_address( $ip_address ) ) {
					$validated_ip_address_a[] = $ip_address;
				}
			}

			$data['ip_address'] = implode( PHP_EOL, $validated_ip_address_a );

		}

		// Validation ---------------------------------------------------------------------------------------------------------.
		if ( ! is_null( $data['update_id'] ) || ! is_null( $data['form_submitted'] ) ) {

			// Validation on "name".
			if ( mb_strlen( trim( $data['name'] ) ) === 0 || mb_strlen( trim( $data['name'] ) ) > 100 ) {
				$this->shared->save_dismissible_notice(
					__( 'Please enter a valid value in the "Name" field.', 'restricted-blocks'),
					'error'
				);
				$invalid_data = true;
			}
		}

		// Database record update -------------------------------------------------------------------------------------.
		if ( ! is_null( $data['update_id'] ) && ! isset( $invalid_data ) ) {

			// Update the database.

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$query_result = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->prefix}daextrebl_restriction SET 
		                name = %s,
		                type = %d,
		                mode = %d,
		                device = %d,
		                start_date = %s,
		                end_date = %s,
		                capabilities = %s,
		                ip_address = %s,
		                cookie_name = %s,
		                cookie_value = %s,
		                header_name = %s,
		                header_value = %s,
		                output_behavior = %d,
		                output_image = %s,
		                output_title = %s,
		                output_description = %s,
		                output_button = %s,
		                output_validation = %s,
		                password = %s
		                WHERE restriction_id = %d",
					$data['name'],
					$data['type'],
					$data['mode'],
					$data['device'],
					$data['start_date'],
					$data['end_date'],
					$data['capabilities'],
					$data['ip_address'],
					$data['cookie_name'],
					$data['cookie_value'],
					$data['header_name'],
					$data['header_value'],
					$data['output_behavior'],
					$data['output_image'],
					$data['output_title'],
					$data['output_description'],
					$data['output_button'],
					$data['output_validation'],
					$data['password'],
					$data['update_id']
				)
			);

			if ( false !== $query_result ) {
				$this->shared->save_dismissible_notice(
					__( 'The restriction has been successfully updated.', 'restricted-blocks'),
					'updated'
				);
			}
		} elseif ( ! is_null( $data['form_submitted'] ) && ! isset( $invalid_data ) ) {

			// Add record to database ------------------------------------------------------------------------------------.

				// insert into the database.

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$query_result = $wpdb->query(
					$wpdb->prepare(
						"INSERT INTO {$wpdb->prefix}daextrebl_restriction SET 
			                name = %s,
			                type = %d,
			                mode = %d,
			                device = %d,
			                start_date = %s,
			                end_date = %s,
			                capabilities = %s,
			                ip_address = %s,
			                cookie_name = %s,
			                cookie_value = %s,
			                header_name = %s,
			                header_value = %s,
			                output_behavior = %d,
			                output_image = %s,
			                output_title = %s,
			                output_description = %s,
			                output_button = %s,
		                	output_validation = %s,
                            password = %s",
						$data['name'],
						$data['type'],
						$data['mode'],
						$data['device'],
						$data['start_date'],
						$data['end_date'],
						$data['capabilities'],
						$data['ip_address'],
						$data['cookie_name'],
						$data['cookie_value'],
						$data['header_name'],
						$data['header_value'],
						$data['output_behavior'],
						$data['output_image'],
						$data['output_title'],
						$data['output_description'],
						$data['output_button'],
						$data['output_validation'],
						$data['password'],
					)
				);

			if ( false !== $query_result ) {
				$this->shared->save_dismissible_notice(
					__( 'The restriction has been successfully added.', 'restricted-blocks'),
					'updated'
				);
			}
		}
	}

	/**
	 * Defines the form fields present in the add/edit form and call the method to print them.
	 *
	 * @param array $item_obj The item object.
	 *
	 * @return void
	 */
	public function print_form_fields( $item_obj = null ) {

		// Add the form data in the $restrictions array.
		$restrictions = array(
			array(
				'label'          => __( 'Main', 'restricted-blocks'),
				'section_id'     => 'main',
				'display_header' => false,
				'fields'         => array(
					array(
						'type'        => 'text',
						'name'        => 'name',
						'label'       => __( 'Name', 'restricted-blocks'),
						'description' => __( 'The name of the restriction.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['name'] : null,
						'maxlength'   => 100,
						'required'    => true,
					),
					array(
						'type'        => 'select',
						'name'        => 'type',
						'label'       => __( 'Type', 'restricted-blocks'),
						'description' => __( 'The type of restriction.', 'restricted-blocks'),
						'options'     => array(
							'0' => __( 'Fixed', 'restricted-blocks'),
							'1' => __( 'Password', 'restricted-blocks'),
							'2' => __( 'Device', 'restricted-blocks'),
							'3' => __( 'Time Range', 'restricted-blocks'),
							'4' => __( 'Capability', 'restricted-blocks'),
							'5' => __( 'IP Address', 'restricted-blocks'),
							'6' => __( 'Cookie', 'restricted-blocks'),
							'7' => __( 'HTTP Header', 'restricted-blocks'),
						),
						'value'       => isset( $item_obj ) ? $item_obj['type'] : $this->default_values['type'],
					),
					array(
						'type'        => 'separator',
						'name'        => 'fixed_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Permanently restrict a block to make its content inaccessible to all users.', 'restricted-blocks'),
					),
					array(
						'type'        => 'separator',
						'name'        => 'password_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Protect a block with a password to restrict its visibility to authorized users.', 'restricted-blocks'),
					),
					array(
						'type'        => 'text',
						'name'        => 'password',
						'label'       => __( 'Password', 'restricted-blocks'),
						'description' => __( 'The password required to see the block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['password'] : null,
						'maxlength'   => 255,
						'required'    => false,
					),
					array(
						'type'        => 'separator',
						'name'        => 'device_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Display the block only to users visiting the page on a device from a specific category.', 'restricted-blocks'),
					),
					array(
						'type'        => 'select',
						'name'        => 'device',
						'label'       => __( 'Type', 'restricted-blocks'),
						'description' => __( 'Select if the block should be displayed with desktop or mobile devices.', 'restricted-blocks'),
						'options'     => array(
							'0' => __( 'Desktop', 'restricted-blocks'),
							'1' => __( 'Mobile', 'restricted-blocks'),
						),
						'value'       => isset( $item_obj ) ? $item_obj['restriction_id'] : $this->default_values['restriction_id'],
					),
					array(
						'type'        => 'separator',
						'name'        => 'time_range_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Display the block only within a specified time frame, defined by a start and end date.', 'restricted-blocks'),
					),
					array(
						'type'        => 'input_date',
						'name'        => 'start_date',
						'label'       => __( 'Start Date', 'restricted-blocks'),
						'description' => __( 'The start date of the range.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $this->shared->remove_time_from_datetime( $item_obj['start_date'] ) : $this->default_values['start_date'],
						'maxlength'   => 20,
						'required'    => false,
					),
					array(
						'type'        => 'input_date',
						'name'        => 'end_date',
						'label'       => __( 'End Date', 'restricted-blocks'),
						'description' => __( 'The end date of the range.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $this->shared->remove_time_from_datetime( $item_obj['end_date'] ) : $this->default_values['end_date'],
						'maxlength'   => 20,
						'required'    => false,
					),
					array(
						'type'        => 'separator',
						'name'        => 'capabilities_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Display the block only to users who have one of the defined capabilities.', 'restricted-blocks'),
					),
					array(
						'type'        => 'textarea',
						'name'        => 'capabilities',
						'label'       => __( 'Capabilities', 'restricted-blocks'),
						'description' => __( 'The user capabilities required to see the block. Please note that you can add multiple capabilities by entering them one per line.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['capabilities'] : $this->default_values['capabilities'],
						'maxlength'   => 10000,
						'required'    => false,
					),
					array(
						'type'        => 'separator',
						'name'        => 'ip_address_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Display the block only to users with a specified IP address.', 'restricted-blocks'),
					),
					array(
						'type'        => 'textarea',
						'name'        => 'ip_address',
						'label'       => __( 'IP Address', 'restricted-blocks'),
						'description' => __( 'The IP addresses required to see the block. Please note that you can add multiple IP addresses by entering them one per line.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['ip_address'] : $this->default_values['ip_address'],
						'maxlength'   => 10000,
						'required'    => false,
					),
					array(
						'type'        => 'separator',
						'name'        => 'cookie_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Display the block only to users who have a cookie with the specified name and value in their browser. If no value is provided, only the cookie name is checked.', 'restricted-blocks'),
					),
					array(
						'type'        => 'text',
						'name'        => 'cookie_name',
						'label'       => __( 'Cookie Name', 'restricted-blocks'),
						'description' => __( 'The name of the cookie required to see the block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['cookie_name'] : $this->default_values['cookie_name'],
						'maxlength'   => 20,
						'required'    => false,
					),
					array(
						'type'        => 'textarea',
						'name'        => 'cookie_value',
						'label'       => __( 'Cookie Value', 'restricted-blocks'),
						'description' => __( 'The value of the cookie required to see the block. Please note that you can add multiple cookie values by entering them one per line.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['cookie_value'] : $this->default_values['cookie_value'],
						'maxlength'   => 10000,
						'required'    => false,
					),
					array(
						'type'        => 'separator',
						'name'        => 'http_headers_subsection_separator',
						'title'       => __( 'Restriction Details', 'restricted-blocks'),
						'description' => __( 'Display the block only to users who have the specified HTTP header name and value in their browser. If no value is provided, only the header name is checked.', 'restricted-blocks'),
					),
					array(
						'type'        => 'text',
						'name'        => 'header_name',
						'label'       => __( 'Name', 'restricted-blocks'),
						'description' => __( 'The name of the HTTP header required to see the block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['header_name'] : $this->default_values['header_name'],
						'maxlength'   => 20,
						'required'    => false,
					),
					array(
						'type'        => 'textarea',
						'name'        => 'header_value',
						'label'       => __( 'Value', 'restricted-blocks'),
						'description' => __( 'The value of the HTTP header required to see the block. Please note that you can add multiple HTTP headers by entering them one per line.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['header_value'] : $this->default_values['header_value'],
						'maxlength'   => 10000,
						'required'    => false,
					),
				),
			),
			array(
				'label'          => __( 'HTML', 'restricted-blocks'),
				'section_id'     => 'behavior',
				'icon_id'        => 'code-browser',
				'display_header' => true,
				'fields'         => array(
					array(
						'type'        => 'select',
						'name'        => 'output_behavior',
						'label'       => __( 'Content', 'restricted-blocks'),
						'description' => __( "Choose the content to display when the block's visibility conditions are not satisfied.", 'restricted-blocks'),
						'options'     => array(
							'0' => __( 'No Content', 'restricted-blocks'),
							'1' => __( 'Restriction Details', 'restricted-blocks'),
						),
						'value'       => isset( $item_obj ) ? $item_obj['output_behavior'] : $this->default_values['restriction_id'],
					),
					array(
						'type'        => 'separator',
						'name'        => 'restriction_details_subsection_separator',
						'title'       => __( 'Restriction Details HTML', 'restricted-blocks'),
						'description' => __( 'Configure the HTML content to display when the block restriction is active. Customize the image, title, and description to inform users about the restricted access and provide relevant details.', 'restricted-blocks'),
					),
					array(
						'type'        => 'media_upload',
						'name'        => 'output_image',
						'label'       => __( 'Image', 'restricted-blocks'),
						'description' => __( 'The image associated with the restricted block.', 'restricted-blocks'),
						'value'       => isset( $item_obj ) ? $item_obj['output_image'] : $this->default_values['output_image'],
						'required'    => false,
					),
					array(
						'type'        => 'text',
						'name'        => 'output_title',
						'label'       => __( 'Title', 'restricted-blocks'),
						'description' => __( 'The title of the restricted block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['output_title'] : $this->default_values['output_title'],
						'maxlength'   => 255,
						'required'    => false,
					),
					array(
						'type'        => 'text',
						'name'        => 'output_description',
						'label'       => __( 'Description', 'restricted-blocks'),
						'description' => __( 'The description of the restricted block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['output_description'] : $this->default_values['output_description'],
						'maxlength'   => 255,
						'required'    => false,
					),
					array(
						'type'        => 'text',
						'name'        => 'output_button',
						'label'       => __( 'Button Text', 'restricted-blocks'),
						'description' => __( 'The text of the button included in the restricted block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['output_button'] : null,
						'maxlength'   => 255,
						'required'    => false,
					),
					array(
						'type'        => 'text',
						'name'        => 'output_validation',
						'label'       => __( 'Validation Message', 'restricted-blocks'),
						'description' => __( 'The text of the validation message included in the restricted block.', 'restricted-blocks'),
						'placeholder' => '',
						'value'       => isset( $item_obj ) ? $item_obj['output_validation'] : null,
						'maxlength'   => 255,
						'required'    => false,
					),
				),
			),
			array(
				'label'          => __( 'Advanced', 'restricted-blocks'),
				'section_id'     => 'advanced',
				'icon_id'        => 'settings-01',
				'display_header' => true,
				'fields'         => array(
					array(
						'type'        => 'toggle',
						'name'        => 'mode',
						'label'       => __( 'Invert Condition Logic', 'restricted-blocks'),
						'description' => __( 'Enable this option to reverse the logic of the visibility conditions. When activated, the specified conditions will exclude rather than include users based on the set criteria. Please note that this option is applied only to the following types of restriction: Device, Time Range, Capability, IP Address, Cookie, HTTP Header.', 'restricted-blocks'),
						'value'       => isset( $item_obj ) ? $item_obj['mode'] : $this->default_values['mode'],
					),
				),
			),
		);

		$this->print_form_fields_from_array( $restrictions );
	}

	/**
	 * Check if the item is deletable. If not, return the message to be displayed.
	 *
	 * @param int $item_id The ID of the item to be checked.
	 *
	 * @return array
	 */
	public function item_is_deletable( $item_id ) {

		return array(
			'is_deletable'               => true,
			'dismissible_notice_message' => null,
		);
	}
}
