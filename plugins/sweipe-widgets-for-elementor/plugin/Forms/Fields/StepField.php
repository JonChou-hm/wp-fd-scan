<?php
/**
 * Step Field
 *
 * Multi-step form divider field.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

/**
 * Class StepField
 *
 * Handles multi-step form step divider.
 */
class StepField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'step';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'Step', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Check if this field type is a UI-only field.
	 *
	 * @return bool
	 */
	public function is_ui_only(): bool {
		return true;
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
		$step_label = $item['step_label'] ?? '';
		$prev_text  = $item['prev_button_text'] ?? __( 'Previous', 'sweipe-widgets-for-elementor' );
		$next_text  = $item['next_button_text'] ?? __( 'Next', 'sweipe-widgets-for-elementor' );

		?>
		<div class="sweipe-form-step sweipe-form-field--full"
			 data-form-step
			 data-step-label="<?php echo esc_attr( $step_label ); ?>"
			 data-prev-text="<?php echo esc_attr( $prev_text ); ?>"
			 data-next-text="<?php echo esc_attr( $next_text ); ?>">
			<div class="sweipe-form-step-buttons">
				<button type="button" data-step-prev class="sweipe-form-step-btn sweipe-form-step-btn--prev" style="display: none;">
					<?php echo esc_html( $prev_text ); ?>
				</button>
				<button type="button" data-step-next class="sweipe-form-step-btn sweipe-form-step-btn--next">
					<?php echo esc_html( $next_text ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Sanitize the field value.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return string Sanitized value.
	 */
	public function sanitize_field( $value, array $field ): string {
		// Step fields don't submit values.
		return '';
	}
}
