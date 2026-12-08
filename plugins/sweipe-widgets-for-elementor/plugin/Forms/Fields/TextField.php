<?php
/**
 * Text Field
 *
 * Basic text input field.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

/**
 * Class TextField
 *
 * Handles text input field type.
 */
class TextField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'text';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Text', 'sweipe-widgets-for-elementor' );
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
		$attrs['type'] = 'text';

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		$this->render_label( $item, $item_index, $form->get_id() );
		?>
		<input data-field-input <?php $this->render_attributes( $attrs ); ?> />
		<?php
		$this->render_error_placeholder( $item );
		$this->render_field_wrapper_end();
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return string Sanitized value.
	 */
	public function sanitize_field( $value, array $field ): string {
		return sanitize_text_field( $value );
	}
}
