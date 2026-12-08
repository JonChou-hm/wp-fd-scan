<?php
/**
 * Bounded booking form fields and their saved answers.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Form configuration is a small administrative table.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Form_Repository {
	/**
	 * Field types this plugin renders.
	 *
	 * @return string[] Operation result.
	 */
	public static function accurateorbitab_types(): array {
		/**
		 * Filters the form field types that can be saved.
		 *
		 * @param string[] $accurateorbitab_types Field type keys.
		 */
		return (array) apply_filters( 'accurateorbitab_form_field_types', array( 'text', 'textarea', 'checkbox', 'radio', 'dropdown', 'date' ) );
	}

	/**
	 * Read every field with its options. The table is capped, so this is not a booking-volume read.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_fields(): array {
		global $wpdb;
		self::accurateorbitab_move_label_settings();
		$accurateorbitab_fields  = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_key, accurateorbitab_label, accurateorbitab_type, accurateorbitab_required, accurateorbitab_sort_order, accurateorbitab_visibility, accurateorbitab_is_default FROM %i ORDER BY accurateorbitab_sort_order ASC, accurateorbitab_id ASC', accurateorbitab_Database::accurateorbitab_table( 'form_fields' ) ), ARRAY_A );
		$accurateorbitab_options = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_field_id, accurateorbitab_label, accurateorbitab_value, accurateorbitab_sort_order FROM %i ORDER BY accurateorbitab_sort_order ASC, accurateorbitab_id ASC', accurateorbitab_Database::accurateorbitab_table( 'form_field_options' ) ), ARRAY_A );
		$accurateorbitab_grouped = array();
		foreach ( is_array( $accurateorbitab_options ) ? $accurateorbitab_options : array() as $accurateorbitab_option ) {
			$accurateorbitab_grouped[ (int) $accurateorbitab_option['accurateorbitab_field_id'] ][] = $accurateorbitab_option;
		}
		foreach ( $accurateorbitab_fields as &$accurateorbitab_field ) {
			if ( 'terms' === $accurateorbitab_field['accurateorbitab_key'] ) {
				$accurateorbitab_terms                                  = get_option( 'ACCURATEORBITAB_terms_field', array() );
				$accurateorbitab_field['accurateorbitab_label_html']    = self::accurateorbitab_terms_html( $accurateorbitab_field['accurateorbitab_label'], is_array( $accurateorbitab_terms ) ? $accurateorbitab_terms : array() );
				$accurateorbitab_field['accurateorbitab_error_message'] = $accurateorbitab_terms['accurateorbitab_error'] ?? __( 'Please accept the terms & conditions.', 'accurateorbit-appointment-booking' );
				$accurateorbitab_field['accurateorbitab_required']      = 1;
			}
			$accurateorbitab_field['accurateorbitab_id']         = (int) $accurateorbitab_field['accurateorbitab_id'];
			$accurateorbitab_field['accurateorbitab_required']   = (int) $accurateorbitab_field['accurateorbitab_required'];
			$accurateorbitab_field['accurateorbitab_is_default'] = (int) $accurateorbitab_field['accurateorbitab_is_default'];
			$accurateorbitab_field['accurateorbitab_options']    = $accurateorbitab_grouped[ $accurateorbitab_field['accurateorbitab_id'] ] ?? array();
		}
		unset( $accurateorbitab_field );
		/**
		 * Filters the form fields read for the admin screens, the booking form and answer checks.
		 *
		 * Extensions may add display settings to each field; they must not remove fields.
		 *
		 * @param array $accurateorbitab_fields Fields in display order, each with its options.
		 */
		return (array) apply_filters( 'accurateorbitab_form_fields', is_array( $accurateorbitab_fields ) ? $accurateorbitab_fields : array() );
	}

	/**
	 * The terms label as safe HTML.
	 *
	 * Sites that saved a separate terms URL before links moved into the label keep the
	 * same link, appended after the label text.
	 *
	 * @param string $accurateorbitab_label Plain label from the field row.
	 * @param array  $accurateorbitab_terms Stored terms settings.
	 * @return string Label HTML.
	 */
	private static function accurateorbitab_terms_html( string $accurateorbitab_label, array $accurateorbitab_terms ): string {
		if ( isset( $accurateorbitab_terms['accurateorbitab_label_html'] ) && '' !== (string) $accurateorbitab_terms['accurateorbitab_label_html'] ) {
			$accurateorbitab_safe = accurateorbitab_Validation::accurateorbitab_terms_label( (string) $accurateorbitab_terms['accurateorbitab_label_html'] );
			if ( ! is_wp_error( $accurateorbitab_safe ) ) {
				return $accurateorbitab_safe;
			}
		}
		$accurateorbitab_html = esc_html( $accurateorbitab_label );
		$accurateorbitab_url  = esc_url( (string) ( $accurateorbitab_terms['accurateorbitab_url'] ?? '' ), array( 'http', 'https' ) );
		if ( '' !== $accurateorbitab_url ) {
			$accurateorbitab_html .= ' <a href="' . $accurateorbitab_url . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms & conditions', 'accurateorbit-appointment-booking' ) . '</a>';
		}
		return $accurateorbitab_html;
	}

	/**
	 * Save the terms & conditions field: label with links, error message and visibility.
	 *
	 * @param array $accurateorbitab_input Submitted values.
	 * @param int   $accurateorbitab_id    Field ID.
	 * @return array|WP_Error Updated field list.
	 */
	private static function accurateorbitab_save_terms( array $accurateorbitab_input, int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_html = accurateorbitab_Validation::accurateorbitab_terms_label( (string) ( $accurateorbitab_input['accurateorbitab_label'] ?? '' ) );
		if ( is_wp_error( $accurateorbitab_html ) ) {
			return $accurateorbitab_html;
		}
		$accurateorbitab_error = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_error_message'] ?? '' ) );
		if ( strlen( $accurateorbitab_error ) > 160 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Keep the error message under 160 characters.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_terms = get_option( 'ACCURATEORBITAB_terms_field', array() );
		$accurateorbitab_terms = is_array( $accurateorbitab_terms ) ? $accurateorbitab_terms : array();
		// The link now lives in the label, so the old separate URL is retired.
		unset( $accurateorbitab_terms['accurateorbitab_url'] );
		$accurateorbitab_terms['accurateorbitab_label_html'] = $accurateorbitab_html;
		$accurateorbitab_terms['accurateorbitab_error']      = $accurateorbitab_error;
		update_option( 'ACCURATEORBITAB_terms_field', $accurateorbitab_terms, false );
		$wpdb->update(
			accurateorbitab_Database::accurateorbitab_table( 'form_fields' ),
			array(
				// Emails and lists use the plain text.
				'accurateorbitab_label'      => sanitize_text_field( html_entity_decode( wp_strip_all_tags( $accurateorbitab_html ), ENT_QUOTES, 'UTF-8' ) ),
				'accurateorbitab_type'       => 'checkbox',
				'accurateorbitab_required'   => 1,
				'accurateorbitab_visibility' => ! empty( $accurateorbitab_input['accurateorbitab_hide_frontend'] ) ? 'admin' : 'always',
			),
			array( 'accurateorbitab_id' => $accurateorbitab_id )
		);
		return self::accurateorbitab_fields();
	}

	/**
	 * Name, Email, Phone and Notes labels now belong to their form fields.
	 *
	 * They used to be booking form labels in the settings. A custom text saved there is moved once to a
	 * form field that still has its first label, so the booking form keeps showing it. A label already
	 * changed on the Form Fields page is kept, and the old setting is emptied either way.
	 *
	 * @return void
	 */
	private static function accurateorbitab_move_label_settings(): void {
		global $wpdb;
		$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
		if ( ! is_array( $accurateorbitab_settings ) ) {
			return;
		}
		$accurateorbitab_changed = false;
		// The labels each built-in field starts with (in English and in the site language).
		$accurateorbitab_first = array(
			'name'  => array( 'Name', __( 'Name', 'accurateorbit-appointment-booking' ) ),
			'email' => array( 'Email', __( 'Email', 'accurateorbit-appointment-booking' ) ),
			'phone' => array( 'Phone', __( 'Phone', 'accurateorbit-appointment-booking' ) ),
			'note'  => array( 'Note', 'Notes', __( 'Note', 'accurateorbit-appointment-booking' ), __( 'Notes', 'accurateorbit-appointment-booking' ) ),
		);
		foreach ( array(
			'name'  => 'accurateorbitab_booking_label_name',
			'email' => 'accurateorbitab_booking_label_email',
			'phone' => 'accurateorbitab_booking_label_phone',
			'note'  => 'accurateorbitab_booking_label_notes',
		) as $accurateorbitab_key => $accurateorbitab_setting ) {
			$accurateorbitab_text = isset( $accurateorbitab_settings[ $accurateorbitab_setting ] ) && is_string( $accurateorbitab_settings[ $accurateorbitab_setting ] ) ? trim( sanitize_text_field( $accurateorbitab_settings[ $accurateorbitab_setting ] ) ) : '';
			if ( '' === $accurateorbitab_text ) {
				continue;
			}
			// A label already changed on the Form Fields page wins; only an untouched field takes the old text.
			$accurateorbitab_current = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_label FROM %i WHERE accurateorbitab_key = %s', accurateorbitab_Database::accurateorbitab_table( 'form_fields' ), $accurateorbitab_key ) );
			if ( in_array( $accurateorbitab_current, $accurateorbitab_first[ $accurateorbitab_key ], true ) ) {
				$wpdb->update(
					accurateorbitab_Database::accurateorbitab_table( 'form_fields' ),
					array( 'accurateorbitab_label' => substr( $accurateorbitab_text, 0, 160 ) ),
					array( 'accurateorbitab_key' => $accurateorbitab_key )
				);
			}
			$accurateorbitab_settings[ $accurateorbitab_setting ] = '';
			$accurateorbitab_changed                              = true;
		}
		if ( $accurateorbitab_changed ) {
			update_option( 'ACCURATEORBITAB_settings', $accurateorbitab_settings );
		}
	}

	/**
	 * Change only the label of a form field (the pencil on the Booking Form preview).
	 *
	 * @param int    $accurateorbitab_id    Field ID.
	 * @param string $accurateorbitab_label New label.
	 * @return array|WP_Error Every field, or the problem.
	 */
	public static function accurateorbitab_rename( int $accurateorbitab_id, string $accurateorbitab_label ) {
		global $wpdb;
		$accurateorbitab_label = sanitize_text_field( $accurateorbitab_label );
		if ( '' === $accurateorbitab_label || strlen( $accurateorbitab_label ) > 160 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a field label of up to 160 characters.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'form_fields' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_id ) ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That form field was not found.', 'accurateorbit-appointment-booking' ) );
		}
		if ( false === $wpdb->update( $accurateorbitab_table, array( 'accurateorbitab_label' => $accurateorbitab_label ), array( 'accurateorbitab_id' => $accurateorbitab_id ) ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		return self::accurateorbitab_fields();
	}

	/**
	 * Create or update one field, keeping custom fields at eight.
	 *
	 * @param array $accurateorbitab_input  input value.
	 * @param int   $accurateorbitab_id     id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_save( array $accurateorbitab_input, int $accurateorbitab_id = 0 ) {
		global $wpdb;
		if ( $accurateorbitab_id && 'terms' === $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_key FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'form_fields' ), $accurateorbitab_id ) ) ) {
			return self::accurateorbitab_save_terms( $accurateorbitab_input, $accurateorbitab_id );
		}
		$accurateorbitab_label = sanitize_text_field( (string) ( $accurateorbitab_input['accurateorbitab_label'] ?? '' ) );
		$accurateorbitab_type  = (string) ( $accurateorbitab_input['accurateorbitab_type'] ?? 'text' );
		if ( '' === $accurateorbitab_label || strlen( $accurateorbitab_label ) > 160 || ! in_array( $accurateorbitab_type, self::accurateorbitab_types(), true ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Enter a field label and a supported type.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_table   = accurateorbitab_Database::accurateorbitab_table( 'form_fields' );
		$accurateorbitab_choices = in_array( $accurateorbitab_type, array( 'radio', 'dropdown' ), true );
		$accurateorbitab_options = self::accurateorbitab_options( $accurateorbitab_input['accurateorbitab_options'] ?? array(), $accurateorbitab_choices );
		if ( is_wp_error( $accurateorbitab_options ) ) {
			return $accurateorbitab_options;
		}
		if ( $accurateorbitab_id ) {
			$accurateorbitab_existing = $wpdb->get_row( $wpdb->prepare( 'SELECT accurateorbitab_is_default, accurateorbitab_key FROM %i WHERE accurateorbitab_id = %d', $accurateorbitab_table, $accurateorbitab_id ), ARRAY_A );
			if ( ! $accurateorbitab_existing ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'That form field was not found.', 'accurateorbit-appointment-booking' ) );
			}
			if ( 'email' === (string) $accurateorbitab_existing['accurateorbitab_key'] ) {
				$accurateorbitab_input['accurateorbitab_required'] = 1;
			}
			$accurateorbitab_locked_type = 'note' === (string) $accurateorbitab_existing['accurateorbitab_key'] ? 'textarea' : 'text';
			if ( (int) $accurateorbitab_existing['accurateorbitab_is_default'] && $accurateorbitab_locked_type !== $accurateorbitab_type ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Default fields keep their original type.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_updated = $wpdb->update(
				$accurateorbitab_table,
				array(
					'accurateorbitab_label'    => $accurateorbitab_label,
					'accurateorbitab_type'     => (int) $accurateorbitab_existing['accurateorbitab_is_default'] ? $accurateorbitab_locked_type : $accurateorbitab_type,
					'accurateorbitab_required' => ( 'email' === (string) $accurateorbitab_existing['accurateorbitab_key'] || ! empty( $accurateorbitab_input['accurateorbitab_required'] ) ) ? 1 : 0,
				),
				array( 'accurateorbitab_id' => $accurateorbitab_id )
			);
			if ( false === $accurateorbitab_updated ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
			// Added fields may be shown to admins only; default fields always stay on the booking form.
			if ( ! (int) $accurateorbitab_existing['accurateorbitab_is_default'] && array_key_exists( 'accurateorbitab_hide_frontend', $accurateorbitab_input ) ) {
				$wpdb->update(
					$accurateorbitab_table,
					array( 'accurateorbitab_visibility' => empty( $accurateorbitab_input['accurateorbitab_hide_frontend'] ) ? 'always' : 'admin' ),
					array( 'accurateorbitab_id' => $accurateorbitab_id )
				);
			}
		} else {
			/**
			 * Filters whether new form fields may be created. The plugin itself edits only its fixed fields.
			 *
			 * @param bool $accurateorbitab_allow Whether to create the field.
			 */
			if ( ! apply_filters( 'accurateorbitab_form_fields_allow_new', false ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'That form field was not found.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_inserted = $wpdb->insert(
				$accurateorbitab_table,
				array(
					'accurateorbitab_key'        => 'field_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 ),
					'accurateorbitab_label'      => $accurateorbitab_label,
					'accurateorbitab_type'       => $accurateorbitab_type,
					'accurateorbitab_required'   => empty( $accurateorbitab_input['accurateorbitab_required'] ) ? 0 : 1,
					'accurateorbitab_sort_order' => 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(accurateorbitab_sort_order) FROM %i', $accurateorbitab_table ) ),
					'accurateorbitab_visibility' => empty( $accurateorbitab_input['accurateorbitab_hide_frontend'] ) ? 'always' : 'admin',
					'accurateorbitab_is_default' => 0,
				)
			);
			if ( false === $accurateorbitab_inserted ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
			$accurateorbitab_id = (int) $wpdb->insert_id;
		}
		$accurateorbitab_saved = self::accurateorbitab_replace_options( $accurateorbitab_id, $accurateorbitab_options );
		if ( is_wp_error( $accurateorbitab_saved ) ) {
			return $accurateorbitab_saved;
		}
		/**
		 * Fires after a form field is saved.
		 *
		 * @param int   $accurateorbitab_id    Field ID.
		 * @param array $accurateorbitab_input Submitted field data.
		 */
		do_action( 'accurateorbitab_form_field_saved', $accurateorbitab_id, $accurateorbitab_input );
		return self::accurateorbitab_fields();
	}

	/**
	 * Remove a custom field. Default name, email, and phone stay.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_delete( int $accurateorbitab_id ) {
		global $wpdb;
		if ( 'terms' === $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_key FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'form_fields' ), $accurateorbitab_id ) ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Hide the terms field instead of deleting it.', 'accurateorbit-appointment-booking' ) ); }
		$accurateorbitab_default = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_is_default FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'form_fields' ), $accurateorbitab_id ) );
		if ( 1 === $accurateorbitab_default ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Name, email, phone, and note cannot be removed.', 'accurateorbit-appointment-booking' ) );
		}
		$wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'form_field_options' ), array( 'accurateorbitab_field_id' => $accurateorbitab_id ) );
		$wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'appointment_fields' ), array( 'accurateorbitab_field_id' => $accurateorbitab_id ) );
		if ( false === $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'form_fields' ), array( 'accurateorbitab_id' => $accurateorbitab_id ) ) ) {
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		/**
		 * Fires after a form field and its answers are deleted.
		 *
		 * @param int $accurateorbitab_id Field ID.
		 */
		do_action( 'accurateorbitab_form_field_deleted', $accurateorbitab_id );
		return self::accurateorbitab_fields();
	}

	/**
	 * Persist a complete drag order for every field.
	 *
	 * @param array $accurateorbitab_ids  ids value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_reorder( array $accurateorbitab_ids ) {
		global $wpdb;
		$accurateorbitab_table   = accurateorbitab_Database::accurateorbitab_table( 'form_fields' );
		$accurateorbitab_current = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i ORDER BY accurateorbitab_sort_order ASC, accurateorbitab_id ASC', $accurateorbitab_table ) ) );
		$accurateorbitab_ids     = array_map( 'intval', $accurateorbitab_ids );
		sort( $accurateorbitab_current );
		$accurateorbitab_sorted = $accurateorbitab_ids;
		sort( $accurateorbitab_sorted );
		if ( $accurateorbitab_sorted !== $accurateorbitab_current || count( $accurateorbitab_ids ) !== count( array_unique( $accurateorbitab_ids ) ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send every form field when changing the order.', 'accurateorbit-appointment-booking' ) );
		}
		foreach ( $accurateorbitab_ids as $accurateorbitab_index => $accurateorbitab_id ) {
			if ( false === $wpdb->update( $accurateorbitab_table, array( 'accurateorbitab_sort_order' => $accurateorbitab_index + 1 ), array( 'accurateorbitab_id' => $accurateorbitab_id ) ) ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		return self::accurateorbitab_fields();
	}

	/**
	 * Validate submitted custom answers against enabled fields.
	 *
	 * @param array $accurateorbitab_input   input value.
	 * @param bool  $accurateorbitab_public  Customer-facing booking.
	 * @param array $accurateorbitab_context Booking details: service_id, name, email, phone, note, and existing
	 *                                       (true when an existing booking is edited; required fields are not enforced then).
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_answers( array $accurateorbitab_input, bool $accurateorbitab_public = false, array $accurateorbitab_context = array() ) {
		$accurateorbitab_clean  = array();
		$accurateorbitab_values = array();
		foreach ( $accurateorbitab_input as $accurateorbitab_answer ) {
			if ( is_array( $accurateorbitab_answer ) && isset( $accurateorbitab_answer['accurateorbitab_field_id'] ) ) {
				$accurateorbitab_values[ (int) $accurateorbitab_answer['accurateorbitab_field_id'] ] = sanitize_text_field( (string) ( $accurateorbitab_answer['accurateorbitab_value'] ?? '' ) );
			}
		}
		foreach ( self::accurateorbitab_fields() as $accurateorbitab_field ) {
			if ( (int) $accurateorbitab_field['accurateorbitab_is_default'] || ( $accurateorbitab_public && 'admin' === $accurateorbitab_field['accurateorbitab_visibility'] ) ) {
				continue;
			}
			/**
			 * Filters whether a form field is shown on the customer booking form for this booking.
			 *
			 * A field that is not shown is neither required nor saved. Runs for customer bookings only,
			 * with the same rules the booking form uses to show or hide the field.
			 *
			 * @param bool  $accurateorbitab_applies Whether the field is shown.
			 * @param array $accurateorbitab_field   The form field.
			 * @param array $accurateorbitab_values  Submitted answers keyed by field ID.
			 * @param array $accurateorbitab_context Booking details: service_id, name, email, phone, note.
			 */
			if ( $accurateorbitab_public && ! apply_filters( 'accurateorbitab_form_field_applies', true, $accurateorbitab_field, $accurateorbitab_values, $accurateorbitab_context ) ) {
				continue;
			}
			// Terms consent is the customer's; the admin booking form has no terms checkbox, so staff-entered bookings skip it.
			if ( ! $accurateorbitab_public && 'terms' === $accurateorbitab_field['accurateorbitab_key'] ) {
				continue;
			}
			$accurateorbitab_value = '';
			foreach ( $accurateorbitab_input as $accurateorbitab_answer ) {
				if ( is_array( $accurateorbitab_answer ) && (int) ( $accurateorbitab_answer['accurateorbitab_field_id'] ?? 0 ) === (int) $accurateorbitab_field['accurateorbitab_id'] ) {
					$accurateorbitab_value = sanitize_text_field( (string) ( $accurateorbitab_answer['accurateorbitab_value'] ?? '' ) );
				}
			}
			if ( 'terms' === $accurateorbitab_field['accurateorbitab_key'] && 'admin' !== $accurateorbitab_field['accurateorbitab_visibility'] && '1' !== $accurateorbitab_value ) {
				return accurateorbitab_Validation::accurateorbitab_error( '' !== (string) $accurateorbitab_field['accurateorbitab_error_message'] ? $accurateorbitab_field['accurateorbitab_error_message'] : __( 'Please accept the terms & conditions.', 'accurateorbit-appointment-booking' ) ); }
			if ( strlen( $accurateorbitab_value ) > 500 ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'A form answer is too long.', 'accurateorbit-appointment-booking' ) );
			}
			// An existing booking may predate a field that is required now; status, note and time edits must still save.
			if ( $accurateorbitab_field['accurateorbitab_required'] && '' === $accurateorbitab_value && empty( $accurateorbitab_context['existing'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Complete the required form fields.', 'accurateorbit-appointment-booking' ) );
			}
			if ( '' === $accurateorbitab_value ) {
				continue;
			}
			if ( in_array( $accurateorbitab_field['accurateorbitab_type'], array( 'radio', 'dropdown' ), true ) ) {
				$accurateorbitab_allowed = array_column( $accurateorbitab_field['accurateorbitab_options'], 'accurateorbitab_value' );
				if ( ! in_array( $accurateorbitab_value, $accurateorbitab_allowed, true ) ) {
					return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose one of the listed options.', 'accurateorbit-appointment-booking' ) );
				}
			}
			/**
			 * Filters the result of checking one non-empty answer.
			 *
			 * @param WP_Error|null $accurateorbitab_problem A WP_Error to reject the answer, or null.
			 * @param array         $accurateorbitab_field   The form field.
			 * @param string        $accurateorbitab_value   The sanitized answer.
			 */
			$accurateorbitab_problem = apply_filters( 'accurateorbitab_validate_field_answer', null, $accurateorbitab_field, $accurateorbitab_value );
			if ( is_wp_error( $accurateorbitab_problem ) ) {
				return $accurateorbitab_problem;
			}
			$accurateorbitab_clean[] = array(
				'accurateorbitab_field_id' => (int) $accurateorbitab_field['accurateorbitab_id'],
				'accurateorbitab_value'    => $accurateorbitab_value,
			);
		}
		return $accurateorbitab_clean;
	}

	/**
	 * Normalize choice options.
	 *
	 * @param mixed $accurateorbitab_input    input value.
	 * @param bool  $accurateorbitab_required  required value.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_options( $accurateorbitab_input, bool $accurateorbitab_required ) {
		if ( ! is_array( $accurateorbitab_input ) ) {
			$accurateorbitab_input = array();
		}
		$accurateorbitab_options = array();
		foreach ( $accurateorbitab_input as $accurateorbitab_option ) {
			if ( ! is_array( $accurateorbitab_option ) ) {
				continue;
			}
			$accurateorbitab_label = sanitize_text_field( (string) ( $accurateorbitab_option['accurateorbitab_label'] ?? '' ) );
			$accurateorbitab_value = sanitize_text_field( (string) ( $accurateorbitab_option['accurateorbitab_value'] ?? $accurateorbitab_label ) );
			if ( '' === $accurateorbitab_label || strlen( $accurateorbitab_label ) > 160 || strlen( $accurateorbitab_value ) > 160 ) {
				continue;
			}
			$accurateorbitab_options[] = array(
				'accurateorbitab_label' => $accurateorbitab_label,
				'accurateorbitab_value' => $accurateorbitab_value,
			);
		}
		if ( count( $accurateorbitab_options ) > 12 || ( $accurateorbitab_required && ! $accurateorbitab_options ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choice fields need between 1 and 12 options.', 'accurateorbit-appointment-booking' ) );
		}
		return $accurateorbitab_options;
	}

	/**
	 * Replace the option rows for one field.
	 *
	 * @param int   $accurateorbitab_id       id value.
	 * @param array $accurateorbitab_options  options value.
	 * @return mixed Operation result.
	 */
	private static function accurateorbitab_replace_options( int $accurateorbitab_id, array $accurateorbitab_options ) {
		global $wpdb;
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'form_field_options' );
		$wpdb->delete( $accurateorbitab_table, array( 'accurateorbitab_field_id' => $accurateorbitab_id ) );
		foreach ( $accurateorbitab_options as $accurateorbitab_index => $accurateorbitab_option ) {
			if ( false === $wpdb->insert(
				$accurateorbitab_table,
				array(
					'accurateorbitab_field_id'   => $accurateorbitab_id,
					'accurateorbitab_label'      => $accurateorbitab_option['accurateorbitab_label'],
					'accurateorbitab_value'      => $accurateorbitab_option['accurateorbitab_value'],
					'accurateorbitab_sort_order' => $accurateorbitab_index + 1,
				)
			) ) {
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		return true;
	}
}
