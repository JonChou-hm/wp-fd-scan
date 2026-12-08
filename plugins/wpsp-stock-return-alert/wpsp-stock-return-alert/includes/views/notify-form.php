<?php
/**
 * "Notify me" form, rendered on an out-of-stock WooCommerce product page.
 *
 * Expects $settings (array) to be set by Frontend::render_form().
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// $settings: array<string, mixed>, merged with Config::get_defaults() by the caller.
?>
<div class="wpsp-stock-return-alert-form-wrap">
	<p class="wpsp-stock-return-alert-form-wrap__heading"><?php echo esc_html( $settings['form_heading'] ); ?></p>
	<p class="wpsp-stock-return-alert-form-wrap__message"><?php echo esc_html( $settings['form_message'] ); ?></p>
	<form class="wpsp-stock-return-alert-form-wrap__form" id="wpsp-stock-return-alert-form">
		<label for="wpsp-stock-return-alert-email" class="screen-reader-text"><?php echo esc_html( $settings['email_placeholder'] ); ?></label>
		<input type="email" id="wpsp-stock-return-alert-email" class="wpsp-stock-return-alert-form-wrap__email" placeholder="<?php echo esc_attr( $settings['email_placeholder'] ); ?>" required>
		<p class="wpsp-stock-return-alert-form-wrap__hp" aria-hidden="true">
			<label><?php esc_html_e( 'Leave this field empty', 'wpsp-stock-return-alert' ); ?> <input type="text" name="wpsp_sra_hp" tabindex="-1" autocomplete="off"></label>
		</p>
		<button type="submit" class="wpsp-stock-return-alert-form-wrap__button"><?php echo esc_html( $settings['button_label'] ); ?></button>
	</form>
	<p class="wpsp-stock-return-alert-form-wrap__response" id="wpsp-stock-return-alert-response" role="alert" aria-live="polite" hidden></p>
</div>
