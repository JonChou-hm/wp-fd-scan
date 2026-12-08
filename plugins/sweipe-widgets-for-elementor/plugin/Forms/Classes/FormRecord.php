<?php
/**
 * Form Record
 *
 * Container for form submission data.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Classes;

/**
 * Class FormRecord
 *
 * Holds form submission data during processing.
 */
class FormRecord {

	/**
	 * Form ID (Elementor widget ID).
	 *
	 * @var string
	 */
	private string $form_id;

	/**
	 * Form name.
	 *
	 * @var string
	 */
	private string $form_name;

	/**
	 * Post ID where the form is located.
	 *
	 * @var int
	 */
	private int $post_id;

	/**
	 * Raw submitted data.
	 *
	 * @var array
	 */
	private array $sent_data;

	/**
	 * Processed field data.
	 *
	 * @var array<string, array{id: string, type: string, label: string, value: mixed, required: bool, raw_value: mixed}>
	 */
	private array $fields = array();

	/**
	 * Uploaded files.
	 *
	 * @var array
	 */
	private array $files = array();

	/**
	 * Form settings from Elementor.
	 *
	 * @var array
	 */
	private array $form_settings = array();

	/**
	 * Metadata (IP, user agent, etc.).
	 *
	 * @var array<string, mixed>
	 */
	private array $meta = array();

	/**
	 * Constructor.
	 *
	 * @param array $sent_data     Raw POST data.
	 * @param array $form_settings Form widget settings.
	 */
	public function __construct( array $sent_data, array $form_settings ) {
		$this->sent_data     = $sent_data;
		$this->form_settings = $form_settings;
		$this->form_id       = $sent_data['form_id'] ?? '';
		$this->form_name     = $form_settings['form_name'] ?? '';
		$this->post_id       = isset( $sent_data['post_id'] ) ? absint( $sent_data['post_id'] ) : 0;

		$this->set_meta();
		$this->process_fields();
	}

	/**
	 * Set metadata for the submission.
	 *
	 * @return void
	 */
	private function set_meta(): void {
		$this->meta = array(
			'date'       => current_time( 'mysql' ),
			'date_gmt'   => current_time( 'mysql', true ),
			'user_id'    => get_current_user_id(),
			'user_ip'    => $this->get_user_ip(),
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] )
				? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
				: '',
			'referrer'   => wp_get_referer() ?: '',
			'page_url'   => isset( $_SERVER['HTTP_REFERER'] )
				? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) )
				: '',
		);
	}

	/**
	 * Get user IP address.
	 *
	 * REMOTE_ADDR only. Client-IP and X-Forwarded-For are headers the sender writes, so a
	 * submission could claim any address it liked. Behind a proxy or CDN this records the
	 * proxy; a site there should have the server (or a plugin) restore REMOTE_ADDR from the
	 * proxy's trusted header, as it must for WordPress itself.
	 *
	 * @return string
	 */
	private function get_user_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Process form fields from settings and submitted data.
	 *
	 * @return void
	 */
	private function process_fields(): void {
		$form_fields    = $this->form_settings['form_fields'] ?? array();
		$submitted_data = $this->sent_data['form_fields'] ?? array();

		foreach ( $form_fields as $index => $field_config ) {
			$field_id  = ! empty( $field_config['custom_id'] ) ? $field_config['custom_id'] : 'field_' . $index;
			$raw_value = $submitted_data[ $field_id ] ?? '';

			// Skip UI-only fields.
			if ( in_array( $field_config['field_type'], array( 'html', 'step' ), true ) ) {
				continue;
			}

			$this->fields[ $field_id ] = array(
				'id'        => $field_id,
				'type'      => $field_config['field_type'] ?? 'text',
				'label'     => $field_config['field_label'] ?? '',
				'value'     => $raw_value,
				'required'  => ! empty( $field_config['required'] ) && 'yes' === $field_config['required'],
				'raw_value' => $raw_value,
			);
		}
	}

	/**
	 * Get form ID.
	 *
	 * @return string
	 */
	public function get_form_id(): string {
		return $this->form_id;
	}

	/**
	 * Get form name.
	 *
	 * @return string
	 */
	public function get_form_name(): string {
		return $this->form_name;
	}

	/**
	 * Get post ID.
	 *
	 * @return int
	 */
	public function get_post_id(): int {
		return $this->post_id;
	}

	/**
	 * Get all fields.
	 *
	 * @return array<string, array>
	 */
	public function get_fields(): array {
		return $this->fields;
	}

	/**
	 * Get a specific field.
	 *
	 * @param string $field_id Field ID.
	 * @return array|null
	 */
	public function get_field( string $field_id ): ?array {
		return $this->fields[ $field_id ] ?? null;
	}

	/**
	 * Get field value.
	 *
	 * @param string $field_id Field ID.
	 * @return mixed
	 */
	public function get_field_value( string $field_id ) {
		return $this->fields[ $field_id ]['value'] ?? '';
	}

	/**
	 * Set field value (after sanitization/processing).
	 *
	 * @param string $field_id Field ID.
	 * @param mixed  $value    New value.
	 * @return void
	 */
	public function set_field_value( string $field_id, $value ): void {
		if ( isset( $this->fields[ $field_id ] ) ) {
			$this->fields[ $field_id ]['value'] = $value;
		}
	}

	/**
	 * Get form settings.
	 *
	 * @return array
	 */
	public function get_form_settings(): array {
		return $this->form_settings;
	}

	/**
	 * Get a specific form setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_form_setting( string $key, $default = null ) {
		return $this->form_settings[ $key ] ?? $default;
	}

	/**
	 * Get metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function get_meta(): array {
		return $this->meta;
	}

	/**
	 * Get a specific meta value.
	 *
	 * @param string $key     Meta key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_meta_value( string $key, $default = null ) {
		return $this->meta[ $key ] ?? $default;
	}

	/**
	 * Get raw sent data.
	 *
	 * @return array
	 */
	public function get_sent_data(): array {
		return $this->sent_data;
	}

	/**
	 * Get uploaded files.
	 *
	 * @return array
	 */
	public function get_files(): array {
		return $this->files;
	}

	/**
	 * Add an uploaded file.
	 *
	 * @param string $field_id Field ID.
	 * @param array  $file     File data.
	 * @return void
	 */
	public function add_file( string $field_id, array $file ): void {
		$this->files[ $field_id ] = $file;
	}

	/**
	 * Get formatted [all-fields] replacement.
	 *
	 * @param bool $include_empty Include empty fields.
	 * @return string
	 */
	public function get_formatted_fields( bool $include_empty = false ): string {
		$output = '';

		foreach ( $this->fields as $field ) {
			$value = $field['value'];

			if ( ! $include_empty && '' === $value ) {
				continue;
			}

			// Format arrays (checkboxes, multi-select).
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}

			$output .= sprintf(
				"<strong>%s:</strong> %s\n",
				esc_html( $field['label'] ),
				esc_html( $value )
			);
		}

		return $output;
	}

	/**
	 * Get formatted fields as plain text.
	 *
	 * @param bool $include_empty Include empty fields.
	 * @return string
	 */
	public function get_formatted_fields_plain( bool $include_empty = false ): string {
		$output = '';

		foreach ( $this->fields as $field ) {
			$value = $field['value'];

			if ( ! $include_empty && '' === $value ) {
				continue;
			}

			// Format arrays (checkboxes, multi-select).
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}

			$output .= sprintf(
				"%s: %s\n",
				$field['label'],
				$value
			);
		}

		return $output;
	}

	/**
	 * Replace shortcodes in text.
	 *
	 * Supports [all-fields] and [field id="xxx"] patterns.
	 *
	 * @param string $text Text with shortcodes.
	 * @return string
	 */
	public function replace_shortcodes( string $text ): string {
		// Replace [all-fields].
		$text = str_replace( '[all-fields]', $this->get_formatted_fields(), $text );

		// Replace [field id="xxx"].
		$text = preg_replace_callback(
			'/\[field\s+id=["\']([^"\']+)["\']\]/',
			function ( $matches ) {
				$field_id = $matches[1];
				$value    = $this->get_field_value( $field_id );

				if ( is_array( $value ) ) {
					$value = implode( ', ', $value );
				}

				return esc_html( $value );
			},
			$text
		);

		return $text;
	}

	/**
	 * Convert record to array for database storage.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'form_id'   => $this->form_id,
			'form_name' => $this->form_name,
			'post_id'   => $this->post_id,
			'fields'    => $this->fields,
			'files'     => $this->files,
			'meta'      => $this->meta,
		);
	}
}
