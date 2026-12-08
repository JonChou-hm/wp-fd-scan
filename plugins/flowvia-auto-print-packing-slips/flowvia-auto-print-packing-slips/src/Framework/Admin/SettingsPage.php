<?php
/**
 * Declarative settings screen backed by Framework\Settings.
 *
 * Define sections/fields in fields(); rendering, sanitizing, saving and secret handling are automatic.
 * Field types: text, url, email, number, password, textarea, checkbox, select.
 * Secret fields (Plugin::settings_secrets()) render empty; leaving them blank keeps the saved value.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Admin;

defined( 'ABSPATH' ) || exit;

abstract class SettingsPage extends AdminPage {

	/**
	 * @return array<string, array{title: string, description?: string, fields: array<string, array<string, mixed>>}>
	 *         Field keys: type, label, description, options (select), placeholder, min, max, step.
	 */
	abstract protected function fields(): array;

	public function render(): void {
		$this->plugin->view()->display(
			'framework/settings',
			array(
				'flowvia_auto_print_packing_slips_page'     => $this,
				'flowvia_auto_print_packing_slips_title'    => $this->title(),
				'flowvia_auto_print_packing_slips_sections' => $this->fields(),
				'flowvia_auto_print_packing_slips_settings' => $this->plugin->settings(),
			)
		);
	}

	/** Public wrapper so the view can print the nonce. */
	public function nonce_html(): void {
		$this->nonce();
	}

	public function field_name( string $key ): string {
		return $this->plugin->prefix() . '[' . $key . ']';
	}

	protected function handle_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in load(); sanitized per field below.
		$input    = wp_unslash( $_POST[ $this->plugin->prefix() ] ?? array() );
		$input    = is_array( $input ) ? $input : array();
		$settings = $this->plugin->settings();
		$values   = array();
		$errors   = array();

		foreach ( $this->fields() as $section ) {
			foreach ( $section['fields'] as $key => $field ) {
				$raw = $input[ $key ] ?? null;

				if ( $settings->is_secret( $key ) && ( null === $raw || '' === $raw ) ) {
					continue; // Keep existing secret.
				}

				$value = $this->sanitize_field( $field, $raw );
				$error = $this->validate( $key, $value, $field );
				if ( null !== $error ) {
					$errors[] = $error;
					continue;
				}
				$values[ $key ] = $value;
			}
		}

		$values = (array) apply_filters( 'flowvia_auto_print_packing_slips_settings_before_save', $values, $this );
		$settings->update( $values );

		foreach ( $errors as $error ) {
			$this->plugin->notices()->flash( $error, 'error' );
		}
		$this->plugin->notices()->flash( __( 'Settings saved.', 'flowvia-auto-print-packing-slips' ) );
		do_action( 'flowvia_auto_print_packing_slips_settings_saved', $values, $this );

		$this->redirect_back();
	}

	/**
	 * Override for custom validation. Return an error message to reject the value.
	 */
	protected function validate( string $key, mixed $value, array $field ): ?string {
		return null;
	}

	protected function sanitize_field( array $field, mixed $raw ): mixed {
		$type = $field['type'] ?? 'text';

		switch ( $type ) {
			case 'checkbox':
				return ! empty( $raw );
			case 'number':
				return is_numeric( $raw ) ? $raw + 0 : ( $field['default'] ?? 0 );
			case 'url':
				return esc_url_raw( (string) $raw );
			case 'email':
				return sanitize_email( (string) $raw );
			case 'textarea':
				return sanitize_textarea_field( (string) $raw );
			case 'select':
				$options = array_map( 'strval', array_keys( $field['options'] ?? array() ) );
				return in_array( (string) $raw, $options, true ) ? (string) $raw : ( $options[0] ?? '' );
			case 'password':
				return trim( (string) $raw );
			default:
				return sanitize_text_field( (string) $raw );
		}
	}
}
