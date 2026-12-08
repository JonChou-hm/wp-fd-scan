<?php
/**
 * Radio Field
 *
 * Radio button group field.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

/**
 * Class RadioField
 *
 * Handles radio button field type.
 */
class RadioField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'radio';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Radio', 'sweipe-widgets-for-elementor' );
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
		$input_name = 'form_fields[' . $field_id . ']';
		$options    = $this->parse_options( $item['field_options'] ?? '' );
		$required   = ! empty( $item['required'] ) && 'yes' === $item['required'];

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		$this->render_label( $item, $item_index, $form->get_id(), false );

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
		<div data-field-input data-field-options class="sweipe-form-options sweipe-form-options--radio">
			<?php
			$index = 0;
			foreach ( $options as $value => $label ) :
				$option_id = 'form-field-' . $form->get_id() . '-' . $field_id . '-' . $index;
				?>
				<label class="sweipe-form-option" for="<?php echo esc_attr( $option_id ); ?>">
					<input
						type="radio"
						id="<?php echo esc_attr( $option_id ); ?>"
						name="<?php echo esc_attr( $input_name ); ?>"
						value="<?php echo esc_attr( $value ); ?>"
						<?php echo ( $required && 0 === $index ) ? 'required' : ''; ?>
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
	 * @return string Sanitized value.
	 */
	public function sanitize_field( $value, array $field ): string {
		return sanitize_text_field( $value );
	}
}
