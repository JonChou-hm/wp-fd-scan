<?php
/**
 * Redirect Action
 *
 * Redirects to URL after form submission.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Actions;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class RedirectAction
 *
 * Handles redirect after form submission.
 */
class RedirectAction extends AbstractAction {

	/**
	 * Get action identifier.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'redirect';
	}

	/**
	 * Get action display label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Redirect', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Run the redirect action.
	 *
	 * @param FormRecord  $record  Form submission record.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function run( FormRecord $record, AjaxHandler $handler ): void {
		$settings = $record->get_form_settings();

		$redirect_url = $settings['redirect_url'] ?? array();

		if ( empty( $redirect_url['url'] ) ) {
			return;
		}

		$url = $redirect_url['url'];

		// Replace shortcodes in URL.
		$url = $this->replace_shortcodes( $url, $record );

		// Add field values as query parameters if needed.
		$url = $this->add_query_params( $url, $record );

		// Validate URL.
		$url = esc_url_raw( $url );

		if ( ! empty( $url ) ) {
			$handler->add_response_data( 'redirect_url', $url );
		}
	}

	/**
	 * Add field values as query parameters.
	 *
	 * Replaces {field_id} placeholders in URL with field values.
	 *
	 * @param string     $url    URL with possible placeholders.
	 * @param FormRecord $record Form record.
	 * @return string URL with placeholders replaced.
	 */
	private function add_query_params( string $url, FormRecord $record ): string {
		// Replace {field_id} patterns with field values.
		$url = preg_replace_callback(
			'/\{([a-zA-Z0-9_]+)\}/',
			function ( $matches ) use ( $record ) {
				$field_id = $matches[1];
				$value    = $record->get_field_value( $field_id );

				if ( is_array( $value ) ) {
					$value = implode( ',', $value );
				}

				return rawurlencode( $value );
			},
			$url
		);

		return $url;
	}
}
