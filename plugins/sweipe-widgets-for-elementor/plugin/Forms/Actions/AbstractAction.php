<?php
/**
 * Abstract Action
 *
 * Base class for form submission actions.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Actions;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class AbstractAction
 *
 * Base class for form actions.
 */
abstract class AbstractAction {

	/**
	 * Get action identifier.
	 *
	 * @return string
	 */
	abstract public function get_name(): string;

	/**
	 * Get action display label.
	 *
	 * @return string
	 */
	abstract public function get_label(): string;

	/**
	 * Run the action.
	 *
	 * @param FormRecord  $record  Form submission record.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	abstract public function run( FormRecord $record, AjaxHandler $handler ): void;

	/**
	 * Register settings section in Elementor widget.
	 *
	 * @param \Elementor\Widget_Base $widget Widget instance.
	 * @return void
	 */
	public function register_settings_section( $widget ): void {
		// Override in child classes to add controls.
	}

	/**
	 * Handle export of action settings.
	 *
	 * @param array $element Element data.
	 * @return array Modified element data.
	 */
	public function on_export( array $element ): array {
		return $element;
	}

	/**
	 * Replace shortcodes in text.
	 *
	 * @param string     $text   Text with shortcodes.
	 * @param FormRecord $record Form record.
	 * @return string Text with shortcodes replaced.
	 */
	protected function replace_shortcodes( string $text, FormRecord $record ): string {
		// Replace [all-fields].
		$text = str_replace( '[all-fields]', $record->get_formatted_fields(), $text );

		// Replace [field id="xxx"].
		$text = preg_replace_callback(
			'/\[field\s+id=["\']([^"\']+)["\']\]/',
			function ( $matches ) use ( $record ) {
				$field_id = $matches[1];
				$value    = $record->get_field_value( $field_id );

				if ( is_array( $value ) ) {
					$value = implode( ', ', $value );
				}

				return esc_html( $value );
			},
			$text
		);

		// Replace [date].
		$text = str_replace( '[date]', current_time( get_option( 'date_format' ) ), $text );

		// Replace [time].
		$text = str_replace( '[time]', current_time( get_option( 'time_format' ) ), $text );

		// Replace [site_name].
		$text = str_replace( '[site_name]', get_bloginfo( 'name' ), $text );

		// Replace [site_url].
		$text = str_replace( '[site_url]', home_url(), $text );

		// Replace [page_url].
		$text = str_replace( '[page_url]', $record->get_meta_value( 'page_url', '' ), $text );

		// Replace [user_ip].
		$text = str_replace( '[user_ip]', $record->get_meta_value( 'user_ip', '' ), $text );

		return $text;
	}
}
