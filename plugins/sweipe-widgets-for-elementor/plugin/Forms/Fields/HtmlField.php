<?php
/**
 * HTML Field
 *
 * Display-only HTML content field.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

/**
 * Class HtmlField
 *
 * Handles HTML display field type.
 */
class HtmlField extends AbstractField {

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'html';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'HTML', 'sweipe-widgets-for-elementor' );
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
		$content = $item['html_content'] ?? '';

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		?>
		<div class="sweipe-form-html-content">
			<?php echo wp_kses_post( $content ); ?>
		</div>
		<?php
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
		// HTML fields don't submit values.
		return '';
	}
}
