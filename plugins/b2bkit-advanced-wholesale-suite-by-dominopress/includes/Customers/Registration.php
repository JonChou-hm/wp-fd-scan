<?php
/**
 * Registration Module
 *
 * @package B2BKit\Customers
 */

namespace B2BKit\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Registration {

	/**
	 * Initialize hooks.
	 */
	public function init() {
		// Shortcode registered in includes/Frontend/Shortcodes.php
		add_action( 'woocommerce_register_post', array( $this, 'validate_vies_vat' ), 10, 3 );
	}

	public function validate_vies_vat( $username, $email, $validation_errors ) {
		if ( isset( $_POST['b2bkit_tax_id'] ) && ! empty( $_POST['b2bkit_tax_id'] ) ) {
			$vat_number = sanitize_text_field( $_POST['b2bkit_tax_id'] );
			
			// Basic EU VAT format check (e.g. DE123456789)
			$country_code = substr( $vat_number, 0, 2 );
			$number = substr( $vat_number, 2 );

			$eu_countries = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
			
			if ( in_array( strtoupper( $country_code ), $eu_countries ) ) {
				$response = wp_remote_get( "https://ec.europa.eu/taxation_customs/vies/rest-api/ms/{$country_code}/vat/{$number}" );
				
				if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
					$body = json_decode( wp_remote_retrieve_body( $response ) );
					if ( ! isset( $body->isValid ) || ! $body->isValid ) {
						$validation_errors->add( 'b2bkit_invalid_vat', __( 'The provided VAT number is not valid according to the EU VIES database.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
					}
				}
			}
		}
	}

	/**
	 * Render the registration form shortcode.
	 *
	 * @return string HTML form.
	 */
	public function render_shortcode() {
		ob_start();
		?>
		<div class="b2bkit-registration-form-wrapper">
			<form method="post" action="" class="b2bkit-registration-form">
				<!-- B2B Registration Form Placeholder -->
				<p>
					<label for="b2bkit_company_name"><?php esc_html_e( 'Company Name', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></label>
					<input type="text" name="company_name" id="b2bkit_company_name" required>
				</p>
				<p>
					<label for="b2bkit_tax_id"><?php esc_html_e( 'Tax ID', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></label>
					<input type="text" name="tax_id" id="b2bkit_tax_id">
				</p>
				<p>
					<label for="b2bkit_user_email"><?php esc_html_e( 'Email Address', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></label>
					<input type="email" name="user_email" id="b2bkit_user_email" required>
				</p>
				<p>
					<button type="submit" name="b2bkit_register" class="button"><?php esc_html_e( 'Register Account', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></button>
				</p>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}
}
