<?php
/**
 * Honeypot Handler
 *
 * Handles honeypot spam protection.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Classes;

/**
 * Class HoneypotHandler
 *
 * Provides honeypot spam protection utilities.
 */
class HoneypotHandler {

	/**
	 * Render honeypot field.
	 *
	 * @param string $form_id Form ID.
	 * @return void
	 */
	public static function render( string $form_id ): void {
		?>
		<div class="sweipe-form-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;">
			<label for="sweipe_hp_<?php echo esc_attr( $form_id ); ?>">
				<?php esc_html_e( 'Leave this field empty', 'sweipe-widgets-for-elementor' ); ?>
			</label>
			<input
				type="text"
				name="sweipe_hp_field"
				id="sweipe_hp_<?php echo esc_attr( $form_id ); ?>"
				value=""
				tabindex="-1"
				autocomplete="off"
			/>
		</div>
		<?php
	}

	/**
	 * Check if honeypot was triggered.
	 *
	 * @return bool True if spam detected.
	 */
	public static function is_spam(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Used in spam detection only.
		if ( isset( $_POST['sweipe_hp_field'] ) && '' !== $_POST['sweipe_hp_field'] ) {
			return true;
		}

		return false;
	}
}
