<?php
/**
 * Curated starter form templates for the forms list screen.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registry of built-in form templates.
 */
class Sobiforms_Form_Templates {

	/**
	 * Template slugs available in v1.
	 *
	 * @return string[]
	 */
	public static function slugs() {
		return array( 'contact', 'quote', 'job', 'event', 'support' );
	}

	/**
	 * Catalog metadata for the React picker (no field payloads).
	 *
	 * @return array<int, array{slug: string, title: string, description: string, icon: string}>
	 */
	public static function get_catalog() {
		$out = array();
		foreach ( self::slugs() as $slug ) {
			$template = self::get( $slug );
			if ( ! $template ) {
				continue;
			}
			$out[] = array(
				'slug'        => $slug,
				'title'       => $template['title'],
				'description' => $template['description'],
				'icon'        => $template['icon'],
			);
		}
		return $out;
	}

	/**
	 * Full template definition keyed by slug.
	 *
	 * @param string $slug Template slug.
	 * @return array{title: string, description: string, icon: string, submit_button_text: string, fields: array<int, array<string, mixed>>}|null
	 */
	public static function get( $slug ) {
		$slug = sanitize_key( $slug );
		$all  = self::definitions();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * Preset payloads for the builder (slug => form slice).
	 *
	 * @return array<string, array{title: string, submit_button_text: string, fields: array<int, array<string, mixed>>}>
	 */
	public static function get_presets_for_js() {
		$presets = array();
		foreach ( self::slugs() as $slug ) {
			$template = self::get( $slug );
			if ( ! $template ) {
				continue;
			}
			$presets[ $slug ] = array(
				'title'              => $template['title'],
				'submit_button_text' => $template['submit_button_text'],
				'fields'             => $template['fields'],
			);
		}
		return $presets;
	}

	/**
	 * Build create payload for Form_Repository::create().
	 *
	 * @param string $slug Template slug or empty for a blank form.
	 * @return array<string, mixed>|false
	 */
	public static function build_create_payload( $slug = '' ) {
		$slug = sanitize_key( $slug );

		if ( '' === $slug ) {
			return array(
				'title'              => Sobiforms_Form_Repository::default_new_form_title(),
				'recipient_email'    => Sobiforms_Form_Repository::default_creator_recipient_email(),
				'fields'             => array(),
				'submit_button_text' => Sobiforms_Form_Repository::default_submit_button_text(),
			);
		}

		$template = self::get( $slug );
		if ( ! $template ) {
			return false;
		}

		return array(
			'title'              => $template['title'],
			'recipient_email'    => Sobiforms_Form_Repository::default_creator_recipient_email(),
			'fields'             => $template['fields'],
			'submit_button_text' => $template['submit_button_text'],
		);
	}

	/**
	 * @return array<string, array{title: string, description: string, icon: string, submit_button_text: string, fields: array<int, array<string, mixed>>}>
	 */
	private static function definitions() {
		$file_extensions = Sobiforms_File_Upload::get_default_extensions_for_new_field();

		return array(
			'contact' => array(
				'title'              => __( 'Contact form', 'sobi-forms' ),
				'description'        => __( 'Name, email, message, and consent checkboxes (terms required, newsletter optional).', 'sobi-forms' ),
				'icon'               => 'mail',
				'submit_button_text' => Sobiforms_Form_Repository::default_submit_button_text(),
				'fields'             => array(
					array(
						'id'           => 'field_first_name',
						'type'         => 'text',
						'label'        => __( 'First name', 'sobi-forms' ),
						'placeholder'  => __( 'Jane', 'sobi-forms' ),
						'required'     => true,
						'row_id'       => 'row_name',
						'width_ratio'  => 0.5,
					),
					array(
						'id'           => 'field_last_name',
						'type'         => 'text',
						'label'        => __( 'Last name', 'sobi-forms' ),
						'placeholder'  => __( 'Smith', 'sobi-forms' ),
						'required'     => true,
						'row_id'       => 'row_name',
						'width_ratio'  => 0.5,
					),
					array(
						'id'          => 'field_email',
						'type'        => 'email',
						'label'       => __( 'Email', 'sobi-forms' ),
						'placeholder' => __( 'name@example.com', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_message',
						'type'        => 'textarea',
						'label'       => __( 'Message', 'sobi-forms' ),
						'placeholder' => __( 'How can we help you today?', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'             => 'field_checkboxes',
						'type'           => 'checkbox',
						'label'          => '',
						'showLabel'      => false,
						'options'        => array(
							__( 'I accept the terms and conditions', 'sobi-forms' ),
							__( 'Subscribe to our newsletter', 'sobi-forms' ),
						),
						'optionRequired' => array( true, false ),
						'required'       => false,
					),
				),
			),
			'quote'   => array(
				'title'              => __( 'Quote request', 'sobi-forms' ),
				'description'        => __( 'Collect project details and an optional brief file.', 'sobi-forms' ),
				'icon'               => 'file-text',
				'submit_button_text' => __( 'Request quote', 'sobi-forms' ),
				'fields'             => array(
					array(
						'id'          => 'field_name',
						'type'        => 'text',
						'label'       => __( 'Name', 'sobi-forms' ),
						'placeholder' => __( 'Your full name', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_email',
						'type'        => 'email',
						'label'       => __( 'Email', 'sobi-forms' ),
						'placeholder' => __( 'name@company.com', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_phone',
						'type'        => 'phone',
						'label'       => __( 'Phone', 'sobi-forms' ),
						'placeholder' => __( '(555) 123-4567', 'sobi-forms' ),
						'required'    => false,
					),
					array(
						'id'                  => 'field_brief',
						'type'                => 'file',
						'label'               => __( 'Your project brief', 'sobi-forms' ),
						'required'            => false,
						'allowedExtensions'   => $file_extensions,
						'maxSizeMb'           => Sobiforms_File_Upload::DEFAULT_MAX_SIZE_MB,
					),
					array(
						'id'          => 'field_description',
						'type'        => 'textarea',
						'label'       => __( 'Project description', 'sobi-forms' ),
						'placeholder' => __( 'Describe your project, timeline, and budget…', 'sobi-forms' ),
						'required'    => true,
					),
				),
			),
			'job'     => array(
				'title'              => __( 'Job application', 'sobi-forms' ),
				'description'        => __( 'Resume upload and a short message.', 'sobi-forms' ),
				'icon'               => 'briefcase',
				'submit_button_text' => __( 'Apply', 'sobi-forms' ),
				'fields'             => array(
					array(
						'id'           => 'field_first_name',
						'type'         => 'text',
						'label'        => __( 'First name', 'sobi-forms' ),
						'placeholder'  => __( 'Jane', 'sobi-forms' ),
						'required'     => true,
						'row_id'       => 'row_name',
						'width_ratio'  => 0.5,
					),
					array(
						'id'           => 'field_last_name',
						'type'         => 'text',
						'label'        => __( 'Last name', 'sobi-forms' ),
						'placeholder'  => __( 'Smith', 'sobi-forms' ),
						'required'     => true,
						'row_id'       => 'row_name',
						'width_ratio'  => 0.5,
					),
					array(
						'id'          => 'field_email',
						'type'        => 'email',
						'label'       => __( 'Email', 'sobi-forms' ),
						'placeholder' => __( 'name@example.com', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'                  => 'field_cv',
						'type'                => 'file',
						'label'               => __( 'Your resume', 'sobi-forms' ),
						'required'            => true,
						'allowedExtensions'   => array( 'pdf', 'doc', 'docx' ),
						'maxSizeMb'           => Sobiforms_File_Upload::DEFAULT_MAX_SIZE_MB,
					),
					array(
						'id'          => 'field_cover_letter',
						'type'        => 'textarea',
						'label'       => __( 'Your interest in this role', 'sobi-forms' ),
						'placeholder' => __( 'A few sentences is enough.', 'sobi-forms' ),
						'required'    => false,
					),
					array(
						'id'       => 'field_privacy_consent',
						'type'     => 'checkbox',
						'label'    => '',
						'options'  => array( __( 'I accept the privacy policy', 'sobi-forms' ) ),
						'required' => true,
					),
				),
			),
			'event'   => array(
				'title'              => __( 'Event registration', 'sobi-forms' ),
				'description'        => __( 'RSVP with guest count and dietary preferences.', 'sobi-forms' ),
				'icon'               => 'calendar',
				'submit_button_text' => __( 'Register', 'sobi-forms' ),
				'fields'             => array(
					array(
						'id'          => 'field_name',
						'type'        => 'text',
						'label'       => __( 'Name', 'sobi-forms' ),
						'placeholder' => __( 'Your full name', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_email',
						'type'        => 'email',
						'label'       => __( 'Email', 'sobi-forms' ),
						'placeholder' => __( 'name@example.com', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_phone',
						'type'        => 'phone',
						'label'       => __( 'Phone', 'sobi-forms' ),
						'placeholder' => __( '(555) 123-4567', 'sobi-forms' ),
						'required'    => false,
					),
					array(
						'id'       => 'field_event_date',
						'type'     => 'date',
						'label'    => __( 'Event date', 'sobi-forms' ),
						'required' => false,
					),
					array(
						'id'          => 'field_guests',
						'type'        => 'number',
						'label'       => __( 'Number of guests', 'sobi-forms' ),
						'placeholder' => __( '2', 'sobi-forms' ),
						'required'    => false,
						'min'         => 1,
						'max'         => 20,
					),
					array(
						'id'       => 'field_dietary',
						'type'     => 'checkbox',
						'label'    => __( 'Dietary requirements', 'sobi-forms' ),
						'options'  => array(
							__( 'Vegetarian', 'sobi-forms' ),
							__( 'Vegan', 'sobi-forms' ),
							__( 'Gluten-free', 'sobi-forms' ),
							__( 'No restrictions', 'sobi-forms' ),
						),
						'required' => false,
					),
				),
			),
			'support' => array(
				'title'              => __( 'Support request', 'sobi-forms' ),
				'description'        => __( 'Issue category, details, and an optional screenshot.', 'sobi-forms' ),
				'icon'               => 'life-buoy',
				'submit_button_text' => __( 'Send request', 'sobi-forms' ),
				'fields'             => array(
					array(
						'id'          => 'field_name',
						'type'        => 'text',
						'label'       => __( 'Name', 'sobi-forms' ),
						'placeholder' => __( 'Your full name', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_email',
						'type'        => 'email',
						'label'       => __( 'Email', 'sobi-forms' ),
						'placeholder' => __( 'name@example.com', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'          => 'field_category',
						'type'        => 'select',
						'label'       => __( 'Issue category', 'sobi-forms' ),
						'placeholder' => __( 'Choose a category', 'sobi-forms' ),
						'options'     => array(
							__( 'Billing', 'sobi-forms' ),
							__( 'Technical', 'sobi-forms' ),
							__( 'Account', 'sobi-forms' ),
							__( 'Other', 'sobi-forms' ),
						),
						'required' => true,
					),
					array(
						'id'          => 'field_description',
						'type'        => 'textarea',
						'label'       => __( 'Description', 'sobi-forms' ),
						'placeholder' => __( 'What happened? Include steps to reproduce if you can.', 'sobi-forms' ),
						'required'    => true,
					),
					array(
						'id'                  => 'field_screenshot',
						'type'                => 'file',
						'label'               => __( 'Screenshot', 'sobi-forms' ),
						'required'            => false,
						'allowedExtensions'   => array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ),
						'maxSizeMb'           => Sobiforms_File_Upload::DEFAULT_MAX_SIZE_MB,
					),
				),
			),
		);
	}
}
