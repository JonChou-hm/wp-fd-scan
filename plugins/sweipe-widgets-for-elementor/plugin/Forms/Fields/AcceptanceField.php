<?php
/**
 * Acceptance Field
 *
 * Terms and conditions checkbox field.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class AcceptanceField
 *
 * Handles acceptance/terms checkbox field type.
 */
class AcceptanceField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'acceptance';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Acceptance', 'sweipe-widgets-for-elementor' );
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
		$field_id   = ! empty( $item['custom_id'] ) ? $item['custom_id'] : 'field_' . $item_index;
		$input_id   = 'form-field-' . $form->get_id() . '-' . $field_id;
		$input_name = 'form_fields[' . $field_id . ']';
		$text       = $item['acceptance_text'] ?? __( 'I agree to the terms and conditions.', 'sweipe-widgets-for-elementor' );
		$required   = ! empty( $item['required'] ) && 'yes' === $item['required'];

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		?>
		<label data-field-input class="sweipe-form-acceptance" for="<?php echo esc_attr( $input_id ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $input_id ); ?>"
				name="<?php echo esc_attr( $input_name ); ?>"
				value="yes"
				<?php echo $required ? 'required' : ''; ?>
			/>
			<span class="sweipe-form-acceptance-text"><?php echo wp_kses_post( $text ); ?></span>
		</label>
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
		if ( $field['required'] && 'yes' !== $field['value'] ) {
			$handler->add_error(
				$field['id'],
				__( 'You must accept the terms to continue.', 'sweipe-widgets-for-elementor' )
			);
		}
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return string Sanitized value.
	 */
	public function sanitize_field( $value, array $field ): string {
		return 'yes' === $value ? 'yes' : '';
	}
}
