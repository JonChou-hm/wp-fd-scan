<?php
/**
 * Number Field
 *
 * Numeric input field with min/max validation.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class NumberField
 *
 * Handles number input field type.
 */
class NumberField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'number';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Number', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Render the field HTML.
	 *
	 * @param array $item       Field configuration.
	 * @param int   $item_index Field index in the form.
	 * @param mixed $form       Form widget instance.
	 * @return void
	 */
	public function render( array $item, int $item_index, $form ): void {
		$attrs = $this->get_input_attributes( $item, $item_index, $form->get_id() );
		$attrs['type'] = 'number';

		if ( isset( $item['number_min'] ) && '' !== $item['number_min'] ) {
			$attrs['min'] = $item['number_min'];
		}

		if ( isset( $item['number_max'] ) && '' !== $item['number_max'] ) {
			$attrs['max'] = $item['number_max'];
		}

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		$this->render_label( $item, $item_index, $form->get_id() );
		?>
		<input data-field-input <?php $this->render_attributes( $attrs ); ?> />
		<?php
		$this->render_error_placeholder( $item );
		$this->render_field_wrapper_end();
	}

	/**
	 * Validate the field value.
	 *
	 * @param array       $field   Field data including value.
	 * @param FormRecord  $record  Form record instance.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function validation( array $field, FormRecord $record, AjaxHandler $handler ): void {
		// Skip empty non-required fields.
		if ( '' === $field['value'] && empty( $field['required'] ) ) {
			return;
		}

		// Required check.
		if ( ! empty( $field['required'] ) && '' === $field['value'] ) {
			$handler->add_error(
				$field['id'],
				sprintf(
					/* translators: %s: field label */
					__( '%s is required.', 'sweipe-widgets-for-elementor' ),
					$field['label']
				)
			);
			return;
		}

		// Numeric validation.
		if ( '' !== $field['value'] && ! is_numeric( $field['value'] ) ) {
			$handler->add_error(
				$field['id'],
				__( 'Please enter a valid number.', 'sweipe-widgets-for-elementor' )
			);
		}
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return float|string Sanitized value.
	 */
	public function sanitize_field( $value, array $field ) {
		if ( '' === $value ) {
			return '';
		}
		return floatval( $value );
	}
}
