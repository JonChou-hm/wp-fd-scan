<?php
/**
 * Abstract Field
 *
 * Base class for all form field types.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;

/**
 * Class AbstractField
 *
 * Base class for form field types.
 */
abstract class AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	abstract public function get_type(): string;

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	abstract public function get_name(): string;

	/**
	 * Render the field HTML.
	 *
	 * @param array                                                  $item       Field configuration.
	 * @param int                                                    $item_index Field index in the form.
	 * @param \MobiusStudio\SweipeWidgets\Elementor\Widgets\FormWidget $form       Form widget instance.
	 * @return void
	 */
	abstract public function render( array $item, int $item_index, $form ): void;

	/**
	 * Constructor - register hooks for this field type.
	 */
	public function __construct() {
		$type = $this->get_type();

		add_action( "sweipe_forms/render_field/{$type}", array( $this, 'render' ), 10, 3 );
		add_action( "sweipe_forms/validation/{$type}", array( $this, 'validation' ), 10, 3 );
		add_action( "sweipe_forms/process/{$type}", array( $this, 'process_field' ), 10, 3 );
		add_filter( "sweipe_forms/sanitize/{$type}", array( $this, 'sanitize_field' ), 10, 2 );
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
		// Default validation - check required.
		if ( ! empty( $field['required'] ) && '' === $field['value'] ) {
			$handler->add_error(
				$field['id'],
				sprintf(
					/* translators: %s: field label */
					__( '%s is required.', 'sweipe-widgets-for-elementor' ),
					$field['label']
				)
			);
		}
	}

	/**
	 * Process the field after validation.
	 *
	 * @param array       $field   Field data.
	 * @param FormRecord  $record  Form record instance.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function process_field( array $field, FormRecord $record, AjaxHandler $handler ): void {
		// Default implementation - nothing to process.
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return mixed Sanitized value.
	 */
	public function sanitize_field( $value, array $field ) {
		return sanitize_text_field( $value );
	}

	/**
	 * Get script dependencies for this field.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array();
	}

	/**
	 * Get style dependencies for this field.
	 *
	 * @return array<string>
	 */
	public function get_style_depends(): array {
		return array();
	}

	/**
	 * Check if this field type is a UI-only field (not submitted).
	 *
	 * @return bool
	 */
	public function is_ui_only(): bool {
		return false;
	}

	/**
	 * Get additional Elementor controls for this field type.
	 *
	 * @param \Elementor\Repeater $repeater Elementor repeater instance.
	 * @return void
	 */
	public function add_field_controls( $repeater ): void {
		// Default implementation - no additional controls.
	}

	/**
	 * Get the input name for this field.
	 *
	 * @param array $item       Field configuration.
	 * @param int   $item_index Field index.
	 * @return string
	 */
	protected function get_field_name( array $item, int $item_index ): string {
		$field_id = ! empty( $item['custom_id'] ) ? $item['custom_id'] : 'field_' . $item_index;
		return 'form_fields[' . $field_id . ']';
	}

	/**
	 * Get the input ID for this field.
	 *
	 * @param array $item       Field configuration.
	 * @param int   $item_index Field index.
	 * @param string $form_id   Form ID.
	 * @return string
	 */
	protected function get_field_id( array $item, int $item_index, string $form_id = '' ): string {
		$field_id = ! empty( $item['custom_id'] ) ? $item['custom_id'] : 'field_' . $item_index;
		return 'form-field-' . $form_id . '-' . $field_id;
	}

	/**
	 * Get common input attributes.
	 *
	 * @param array  $item       Field configuration.
	 * @param int    $item_index Field index.
	 * @param string $form_id    Form ID.
	 * @return array<string, string>
	 */
	protected function get_input_attributes( array $item, int $item_index, string $form_id = '' ): array {
		$attrs = array(
			'name' => $this->get_field_name( $item, $item_index ),
			'id'   => $this->get_field_id( $item, $item_index, $form_id ),
		);

		if ( ! empty( $item['placeholder'] ) ) {
			$attrs['placeholder'] = $item['placeholder'];
		}

		if ( ! empty( $item['required'] ) && 'yes' === $item['required'] ) {
			$attrs['required'] = 'required';
		}

		if ( ! empty( $item['field_value'] ) ) {
			$attrs['value'] = $item['field_value'];
		}

		return $attrs;
	}

	/**
	 * Render input attributes as HTML string.
	 *
	 * Each attribute is escaped here, at the point of output, rather than when the
	 * attribute array was built.
	 *
	 * @param array<string, string> $attrs Attributes array.
	 * @return void
	 */
	protected function render_attributes( array $attrs ): void {
		foreach ( $attrs as $key => $value ) {
			if ( 'required' === $key ) {
				echo ' required';
				continue;
			}
			echo ' ' . esc_attr( (string) $key ) . '="' . esc_attr( (string) $value ) . '"';
		}
	}

	/**
	 * Get width class based on field width setting.
	 *
	 * @param array $item Field configuration.
	 * @return string
	 */
	protected function get_width_class( array $item ): string {
		$width = $item['width'] ?? '100';

		$width_map = array(
			'100' => 'sweipe-form-field--full',
			'80'  => 'sweipe-form-field--80',
			'75'  => 'sweipe-form-field--75',
			'66'  => 'sweipe-form-field--66',
			'50'  => 'sweipe-form-field--half',
			'33'  => 'sweipe-form-field--33',
			'25'  => 'sweipe-form-field--25',
			'20'  => 'sweipe-form-field--20',
		);

		return $width_map[ $width ] ?? 'sweipe-form-field--full';
	}

	/**
	 * Render field wrapper opening tag.
	 *
	 * @param array  $item       Field configuration.
	 * @param int    $item_index Field index.
	 * @param string $form_id    Form ID.
	 * @return void
	 */
	protected function render_field_wrapper_start( array $item, int $item_index, string $form_id = '' ): void {
		$field_id    = ! empty( $item['custom_id'] ) ? $item['custom_id'] : 'field_' . $item_index;
		$width_class = $this->get_width_class( $item );
		$css_classes = ! empty( $item['css_classes'] ) ? ' ' . esc_attr( $item['css_classes'] ) : '';
		?>
		<div class="sweipe-form-field <?php echo esc_attr( $width_class . $css_classes ); ?>"
			 data-form-field
			 data-field-type="<?php echo esc_attr( $this->get_type() ); ?>"
			 data-field-id="<?php echo esc_attr( $field_id ); ?>">
		<?php
	}

	/**
	 * Render field wrapper closing tag.
	 *
	 * @return void
	 */
	protected function render_field_wrapper_end(): void {
		?>
		</div>
		<?php
	}

	/**
	 * Render field label.
	 *
	 * @param array  $item       Field configuration.
	 * @param int    $item_index Field index.
	 * @param string $form_id    Form ID.
	 * @param bool   $show_label Whether to show the label.
	 * @return void
	 */
	protected function render_label( array $item, int $item_index, string $form_id = '', bool $show_label = true ): void {
		if ( ! $show_label || empty( $item['field_label'] ) ) {
			return;
		}

		$required = ! empty( $item['required'] ) && 'yes' === $item['required'];
		?>
		<label data-field-label for="<?php echo esc_attr( $this->get_field_id( $item, $item_index, $form_id ) ); ?>">
			<?php echo esc_html( $item['field_label'] ); ?>
			<?php if ( $required ) : ?>
				<span class="sweipe-form-required" aria-hidden="true">*</span>
			<?php endif; ?>
		</label>
		<?php
	}

	/**
	 * Render field error placeholder.
	 *
	 * @param array $item Field configuration.
	 * @return void
	 */
	protected function render_error_placeholder( array $item ): void {
		$field_id = ! empty( $item['custom_id'] ) ? $item['custom_id'] : '';
		?>
		<span class="sweipe-form-error" data-field-error data-for="<?php echo esc_attr( $field_id ); ?>" role="alert"></span>
		<?php
	}
}
