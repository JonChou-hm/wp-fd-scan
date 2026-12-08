<?php
/**
 * Plugin Settings & Sequential Invoice Numbering.
 *
 * @package LocalTools\EuEinvoice
 */

namespace LocalTools\EuEinvoice;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles WooCommerce submenu settings page and seller compliance profile.
 */
class Settings {

	const OPTION_KEY = 'lt_eu_einvoice_settings';

	/**
	 * Singleton instance.
	 *
	 * @var Settings|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Default settings values.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'profile_format'      => 'facturx_en16931',
			'seller_name'         => get_bloginfo( 'name' ),
			'seller_street'       => '',
			'seller_postcode'     => '',
			'seller_city'         => '',
			'seller_country'      => 'DE',
			'seller_vat_id'       => '',
			'seller_tax_number'   => '',
			'seller_email'        => get_option( 'admin_email' ),
			'seller_phone'        => '',
			'seller_iban'         => '',
			'seller_bic'          => '',
			'invoice_prefix'      => 'INV-' . gmdate( 'Y' ) . '-',
			'next_invoice_number' => 1,
			'payment_terms_days'  => 14,
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Register WooCommerce submenu page.
	 */
	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'EU E-Invoice', 'localtools-eu-einvoice-for-woocommerce' ),
			__( 'EU E-Invoice', 'localtools-eu-einvoice-for-woocommerce' ),
			'manage_woocommerce',
			'lt-eu-einvoice-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register WordPress setting & sanitizer.
	 */
	public function register_settings() {
		register_setting(
			'lt_eu_einvoice_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Sanitize incoming settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$defaults = self::get_defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$allowed_profiles = array( 'facturx_en16931', 'zugferd_25_en16931', 'xrechnung_30' );
		$profile          = isset( $input['profile_format'] ) ? sanitize_key( wp_unslash( $input['profile_format'] ) ) : 'facturx_en16931';
		if ( ! in_array( $profile, $allowed_profiles, true ) ) {
			$profile = 'facturx_en16931';
		}

		$country = isset( $input['seller_country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $input['seller_country'] ) ) ) : 'DE';
		$country = substr( preg_replace( '/[^A-Z]/', '', $country ), 0, 2 );
		if ( strlen( $country ) !== 2 ) {
			$country = 'DE';
		}

		return array(
			'profile_format'      => $profile,
			'seller_name'         => isset( $input['seller_name'] ) ? sanitize_text_field( wp_unslash( $input['seller_name'] ) ) : '',
			'seller_street'       => isset( $input['seller_street'] ) ? sanitize_text_field( wp_unslash( $input['seller_street'] ) ) : '',
			'seller_postcode'     => isset( $input['seller_postcode'] ) ? sanitize_text_field( wp_unslash( $input['seller_postcode'] ) ) : '',
			'seller_city'         => isset( $input['seller_city'] ) ? sanitize_text_field( wp_unslash( $input['seller_city'] ) ) : '',
			'seller_country'      => $country,
			'seller_vat_id'       => isset( $input['seller_vat_id'] ) ? strtoupper( sanitize_text_field( wp_unslash( $input['seller_vat_id'] ) ) ) : '',
			'seller_tax_number'   => isset( $input['seller_tax_number'] ) ? sanitize_text_field( wp_unslash( $input['seller_tax_number'] ) ) : '',
			'seller_email'        => isset( $input['seller_email'] ) ? sanitize_email( wp_unslash( $input['seller_email'] ) ) : '',
			'seller_phone'        => isset( $input['seller_phone'] ) ? sanitize_text_field( wp_unslash( $input['seller_phone'] ) ) : '',
			'seller_iban'         => isset( $input['seller_iban'] ) ? strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $input['seller_iban'] ) ) ) ) : '',
			'seller_bic'          => isset( $input['seller_bic'] ) ? strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $input['seller_bic'] ) ) ) ) : '',
			'invoice_prefix'      => isset( $input['invoice_prefix'] ) ? sanitize_text_field( wp_unslash( $input['invoice_prefix'] ) ) : 'INV-',
			'next_invoice_number' => isset( $input['next_invoice_number'] ) ? max( 1, absint( $input['next_invoice_number'] ) ) : 1,
			'payment_terms_days'  => isset( $input['payment_terms_days'] ) ? max( 0, absint( $input['payment_terms_days'] ) ) : 14,
		);
	}

	/**
	 * Allocate and store a sequential invoice number on a WooCommerce order (HPOS safe).
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return string
	 */
	public static function get_or_assign_invoice_number( \WC_Order $order ) {
		$existing = $order->get_meta( '_lt_eu_einvoice_number', true );
		if ( ! empty( $existing ) ) {
			return (string) $existing;
		}

		$settings = self::get_all();
		$seq      = max( 1, absint( $settings['next_invoice_number'] ) );
		$prefix   = (string) $settings['invoice_prefix'];
		$number   = $prefix . str_pad( (string) $seq, 5, '0', STR_PAD_LEFT );

		$settings['next_invoice_number'] = $seq + 1;
		update_option( self::OPTION_KEY, $settings, false );

		$order->update_meta_data( '_lt_eu_einvoice_number', $number );
		$order->update_meta_data( '_lt_eu_einvoice_issue_date', gmdate( 'Y-m-d' ) );
		$order->save();

		return $number;
	}

	/**
	 * Check missing required seller fields for EN 16931 compliance.
	 *
	 * @return array List of missing field labels.
	 */
	public static function get_missing_seller_fields() {
		$s       = self::get_all();
		$missing = array();

		if ( empty( $s['seller_name'] ) ) {
			$missing[] = __( 'Company / Seller Name', 'localtools-eu-einvoice-for-woocommerce' );
		}
		if ( empty( $s['seller_street'] ) || empty( $s['seller_postcode'] ) || empty( $s['seller_city'] ) ) {
			$missing[] = __( 'Full Seller Address (Street, Postcode, City)', 'localtools-eu-einvoice-for-woocommerce' );
		}
		if ( empty( $s['seller_vat_id'] ) && empty( $s['seller_tax_number'] ) ) {
			$missing[] = __( 'VAT ID (USt-IdNr.) or Tax Number', 'localtools-eu-einvoice-for-woocommerce' );
		}
		if ( empty( $s['seller_email'] ) ) {
			$missing[] = __( 'Seller Contact Email', 'localtools-eu-einvoice-for-woocommerce' );
		}

		return $missing;
	}

	/**
	 * Render settings page HTML.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$s       = self::get_all();
		$missing = self::get_missing_seller_fields();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'LocalTools EU E-Invoice Settings', 'localtools-eu-einvoice-for-woocommerce' ); ?></h1>
			<p class="description">
				<?php echo esc_html__( '100% local EN 16931 CII XML generation (ZUGFeRD 2.5 / Factur-X 1.09 / XRechnung). No order data leaves your server.', 'localtools-eu-einvoice-for-woocommerce' ); ?>
			</p>

			<?php if ( ! empty( $missing ) ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<strong><?php echo esc_html__( 'Compliance Notice:', 'localtools-eu-einvoice-for-woocommerce' ); ?></strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: comma-separated list of missing fields */
								__( 'Please complete the following required EN 16931 seller fields: %s', 'localtools-eu-einvoice-for-woocommerce' ),
								implode( ', ', $missing )
							)
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'lt_eu_einvoice_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lt_profile_format"><?php echo esc_html__( 'Default E-Invoice Profile', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[profile_format]" id="lt_profile_format">
								<option value="facturx_en16931" <?php selected( $s['profile_format'], 'facturx_en16931' ); ?>>Factur-X 1.09 (EN 16931 / France &amp; EU)</option>
								<option value="zugferd_25_en16931" <?php selected( $s['profile_format'], 'zugferd_25_en16931' ); ?>>ZUGFeRD 2.5 (EN 16931 / Germany)</option>
								<option value="xrechnung_30" <?php selected( $s['profile_format'], 'xrechnung_30' ); ?>>XRechnung 3.0 (Germany B2G / B2B)</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_name"><?php echo esc_html__( 'Company / Legal Name *', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_name" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_name]" value="<?php echo esc_attr( $s['seller_name'] ); ?>" required /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_street"><?php echo esc_html__( 'Street Address *', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_street" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_street]" value="<?php echo esc_attr( $s['seller_street'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_postcode"><?php echo esc_html__( 'Postcode & City *', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" class="small-text" id="lt_seller_postcode" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_postcode]" value="<?php echo esc_attr( $s['seller_postcode'] ); ?>" placeholder="10115" />
							<input type="text" class="regular-text" id="lt_seller_city" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_city]" value="<?php echo esc_attr( $s['seller_city'] ); ?>" placeholder="Berlin" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_country"><?php echo esc_html__( 'Country Code (ISO 3166-1 alpha-2) *', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="small-text" maxlength="2" id="lt_seller_country" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_country]" value="<?php echo esc_attr( $s['seller_country'] ); ?>" placeholder="DE" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_vat_id"><?php echo esc_html__( 'VAT ID (e.g. DE123456789) *', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_vat_id" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_vat_id]" value="<?php echo esc_attr( $s['seller_vat_id'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_tax_number"><?php echo esc_html__( 'Local Tax Number (Steuernummer)', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_tax_number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_tax_number]" value="<?php echo esc_attr( $s['seller_tax_number'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_email"><?php echo esc_html__( 'Seller Contact Email *', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="email" class="regular-text" id="lt_seller_email" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_email]" value="<?php echo esc_attr( $s['seller_email'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_phone"><?php echo esc_html__( 'Seller Phone (Recommended for XRechnung)', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_phone" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_phone]" value="<?php echo esc_attr( $s['seller_phone'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_iban"><?php echo esc_html__( 'Bank IBAN', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_iban" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_iban]" value="<?php echo esc_attr( $s['seller_iban'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_seller_bic"><?php echo esc_html__( 'Bank BIC / SWIFT', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="text" class="regular-text" id="lt_seller_bic" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seller_bic]" value="<?php echo esc_attr( $s['seller_bic'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_invoice_prefix"><?php echo esc_html__( 'Sequential Invoice Prefix & Next Number', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="lt_invoice_prefix" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[invoice_prefix]" value="<?php echo esc_attr( $s['invoice_prefix'] ); ?>" />
							<input type="number" min="1" class="small-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[next_invoice_number]" value="<?php echo esc_attr( (string) $s['next_invoice_number'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lt_payment_terms_days"><?php echo esc_html__( 'Payment Terms (Days)', 'localtools-eu-einvoice-for-woocommerce' ); ?></label></th>
						<td><input type="number" min="0" class="small-text" id="lt_payment_terms_days" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[payment_terms_days]" value="<?php echo esc_attr( (string) $s['payment_terms_days'] ); ?>" /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save E-Invoice Settings', 'localtools-eu-einvoice-for-woocommerce' ) ); ?>
			</form>

			<?php
			/**
			 * Hook for companion add-on settings sections.
			 */
			do_action( 'lt_eu_einvoice_after_settings_form', $s );
			?>

			<hr />
			<p class="description">
				<?php echo esc_html__( 'Disclaimer: This plugin generates technical EN 16931 / ZUGFeRD / Factur-X / XRechnung XML documents locally and does not constitute tax or legal advice.', 'localtools-eu-einvoice-for-woocommerce' ); ?>
				<?php if ( ! defined( 'LT_EU_EINVOICE_PRO_VERSION' ) ) : ?>
					<br />
					<?php echo esc_html__( 'Need hybrid PDF/A-3 invoice rendering, automatic email attachment, EU Reverse Charge detection, and monthly accountant ZIP export?', 'localtools-eu-einvoice-for-woocommerce' ); ?>
					<a href="https://localtoolsstudio.xyz/tools/eu-einvoice-woocommerce/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Explore LocalTools EU E-Invoice Pro', 'localtools-eu-einvoice-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}
