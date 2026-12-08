<?php
/**
 * Checkbox Field
 *
 * Checkbox group field for multiple selections.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class CheckboxField
 *
 * Handles checkbox field type.
 */
class CheckboxField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'checkbox';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Checkbox', 'sweipe-widgets-for-elementor' );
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
		$input_name = 'form_fields[' . $field_id . '][]';
		$options    = $this->parse_options( $item['field_options'] ?? '' );
		$required   = ! empty( $item['required'] ) && 'yes' === $item['required'];

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );

		if ( ! empty( $item['field_label'] ) ) {
			?>
			<span data-field-label class="sweipe-form-group-label">
				<?php echo esc_html( $item['field_label'] ); ?>
				<?php if ( $required ) : ?>
					<span class="sweipe-form-required" aria-hidden="true">*</span>
				<?php endif; ?>
			</span>
			<?php
		}
		?>
		<div data-field-input data-field-options class="sweipe-form-options sweipe-form-options--checkbox">
			<?php
			$index = 0;
			foreach ( $options as $value => $label ) :
				$option_id = 'form-field-' . $form->get_id() . '-' . $field_id . '-' . $index;
				?>
				<label class="sweipe-form-option" for="<?php echo esc_attr( $option_id ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $option_id ); ?>"
						name="<?php echo esc_attr( $input_name ); ?>"
						value="<?php echo esc_attr( $value ); ?>"
					/>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
				<?php
				++$index;
			endforeach;
			?>
		</div>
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
		// Required check for checkbox requires at least one selection.
		if ( ! empty( $field['required'] ) ) {
			$value = $field['value'];
			if ( empty( $value ) || ( is_array( $value ) && 0 === count( array_filter( $value ) ) ) ) {
				$handler->add_error(
					$field['id'],
					sprintf(
						/* translators: %s: field label */
						__( 'Please select at least one option for %s.', 'sweipe-widgets-for-elementor' ),
						$field['label']
					)
				);
			}
		}
	}

	/**
	 * Parse options from textarea format.
	 *
	 * @param string $options_text Options text.
	 * @return array<string, string>
	 */
	private function parse_options( string $options_text ): array {
		$options = array();
		$lines   = explode( "\n", $options_text );

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( strpos( $line, '|' ) !== false ) {
				list( $value, $label ) = explode( '|', $line, 2 );
				$options[ trim( $value ) ] = trim( $label );
			} else {
				$options[ $line ] = $line;
			}
		}

		return $options;
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return array Sanitized value.
	 */
	public function sanitize_field( $value, array $field ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_map( 'sanitize_text_field', $value );
	}
}
