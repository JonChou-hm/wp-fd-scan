<?php
/**
 * Select Field
 *
 * Dropdown select field with single/multi-select support.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class SelectField
 *
 * Handles select dropdown field type.
 */
class SelectField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'select';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Select', 'sweipe-widgets-for-elementor' );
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
		unset( $attrs['value'], $attrs['placeholder'] );

		$multiple = ! empty( $item['allow_multiple'] ) && 'yes' === $item['allow_multiple'];
		if ( $multiple ) {
			$attrs['name'] .= '[]';
		}

		$options = $this->parse_options( $item['field_options'] ?? '' );

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		$this->render_label( $item, $item_index, $form->get_id() );
		?>
		<select data-field-input <?php $this->render_attributes( $attrs ); ?> <?php echo $multiple ? 'multiple' : ''; ?>>
			<?php if ( ! $multiple ) : ?>
				<option value=""><?php esc_html_e( 'Select...', 'sweipe-widgets-for-elementor' ); ?></option>
			<?php endif; ?>
			<?php foreach ( $options as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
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
	 * @return mixed Sanitized value.
	 */
	public function sanitize_field( $value, array $field ) {
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}
		return sanitize_text_field( $value );
	}
}
