<?php
/**
 * Company invoice details on the classic (shortcode) checkout.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Company\ViesClient;

final class ClassicCompanyFields {

	private const FIELDS = array( 'bulcom_company_name', 'bulcom_eik', 'bulcom_vat_number', 'bulcom_mol', 'bulcom_company_address' );

	private ?array $validated = null;

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'fields' ) );
		// WooCommerce's own company field in the address repeats the invoice's company: hidden on
		// the classic and the block checkout alike (both read this option). Its admin setting shows
		// what the merchant chose there.
		// Only while our own invoice fields are there to replace it. With the documents side switched off
		// fields() adds nothing, so hiding WooCommerce's field as well left a company buyer with nowhere
		// at all to write a company name, and overrode the merchant's own setting for it.
		$hidden = static fn( $value ) => ( ! is_admin() || wp_doing_ajax() ) && \BulCommerce\Settings::yes( 'hide_wc_company' ) && \BulCommerce\Settings::documents_enabled() ? 'hidden' : $value;
		add_filter( 'option_woocommerce_checkout_company_field', $hidden );
		add_filter( 'default_option_woocommerce_checkout_company_field', $hidden ); // never saved: WooCommerce's default
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 10, 2 );
		add_action( 'woocommerce_checkout_update_customer', array( $this, 'remember_for_customer' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function fields( array $fields ): array {
		if ( ! \BulCommerce\Settings::documents_enabled() ) {
			return $fields; // no documents, so nothing to ask the buyer for one
		}
		$required = ' <abbr class="required" title="' . esc_attr__( 'required', 'bulcommerce' ) . '">*</abbr>';
		$company  = array( 'form-row-wide', 'bulcom-company-field' );

		$fields['billing']['bulcom_wants_invoice'] = array(
			'type'     => 'checkbox',
			'label'    => __( 'I need an invoice for a company', 'bulcommerce' ),
			'class'    => array( 'form-row-wide', 'bulcom-wants-invoice' ),
			'priority' => 200,
		);
		$fields['billing']['bulcom_company_name'] = array(
			'label'        => __( 'Company name', 'bulcommerce' ) . $required,
			'class'        => $company,
			'autocomplete' => 'organization',
			'priority'     => 202,
		);
		$fields['billing']['bulcom_eik'] = array(
			'label'             => __( 'EIK / UIC (Bulgarian companies)', 'bulcommerce' ) . $required,
			'class'             => $company,
			'priority'          => 201,
			'custom_attributes' => array(
				'inputmode' => 'numeric',
				'maxlength' => '13',
			),
		);
		$fields['billing']['bulcom_vat_number'] = array(
			'label'       => \BulCommerce\Settings::yes( 'vat_number_required' ) ? __( 'VAT number', 'bulcommerce' ) . $required : __( 'VAT number (if registered)', 'bulcommerce' ),
			'placeholder' => 'BG123456789',
			'class'       => $company,
			'priority'    => 203,
		);
		$fields['billing']['bulcom_mol'] = array(
			'label'    => __( 'Managing person (MOL)', 'bulcommerce' ) . ( \BulCommerce\Settings::yes( 'mol_required' ) ? $required : '' ),
			'class'    => $company,
			'priority' => 204,
		);
		$fields['billing']['bulcom_company_address'] = array(
			'label'    => __( 'Registered address', 'bulcommerce' ) . $required,
			'class'    => $company,
			'priority' => 205,
		);
		return $fields;
	}

	public function validate( array $data, \WP_Error $errors ): void {
		$result = BuyerDetails::validate(
			array(
				'wants_invoice' => ! empty( $data['bulcom_wants_invoice'] ),
				'company_name'  => (string) ( $data['bulcom_company_name'] ?? '' ),
				'eik'           => (string) ( $data['bulcom_eik'] ?? '' ),
				'vat_number'    => (string) ( $data['bulcom_vat_number'] ?? '' ),
				'mol'           => (string) ( $data['bulcom_mol'] ?? '' ),
				'address'       => (string) ( $data['bulcom_company_address'] ?? '' ),
				'country'       => (string) ( $data['billing_country'] ?? '' ),
			),
			// VIES is only worth calling once everything else on the form is fine.
			$errors->has_errors() ? null : new ViesClient()
		);
		$ids = array(
			'company_name' => 'bulcom_company_name',
			'eik'          => 'bulcom_eik',
			'vat_number'   => 'bulcom_vat_number',
			'mol'          => 'bulcom_mol',
			'address'      => 'bulcom_company_address',
		);
		foreach ( $result['errors'] as $field => $message ) {
			$errors->add( 'validation', $message, array( 'id' => $ids[ $field ] ?? 'bulcom_wants_invoice' ) );
		}
		$this->validated = $result;
	}

	public function save( \WC_Order $order, array $data ): void {
		if ( null === $this->validated ) {
			return;
		}
		BuyerDetails::store( $order, $this->validated['values'], $this->validated['vies'] );
	}

	public function remember_for_customer( \WC_Customer $customer ): void {
		if ( ! $this->validated || 'yes' !== ( $this->validated['values'][ BuyerDetails::WANTS_INVOICE ] ?? '' ) ) {
			return;
		}
		$map = array(
			'bulcom_company_name'    => BuyerDetails::COMPANY_NAME,
			'bulcom_eik'             => BuyerDetails::EIK,
			'bulcom_vat_number'      => BuyerDetails::VAT_NUMBER,
			'bulcom_mol'             => BuyerDetails::MOL,
			'bulcom_company_address' => BuyerDetails::ADDRESS,
		);
		foreach ( $map as $field => $meta ) {
			$customer->update_meta_data( $field, $this->validated['values'][ $meta ] ?? '' );
		}
	}

	public function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || has_block( 'woocommerce/checkout' ) ) {
			return;
		}
		wp_enqueue_script( 'bulcom-checkout', BULCOMMERCE_URL . 'assets/js/checkout.js', array( 'jquery' ), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-checkout',
			'bulcomCompany',
			array(
				'endpoint'  => rest_url( 'bulcom/v1/company' ),
				'nonce'     => \BulCommerce\Company\CompanyLookupController::nonce(),
				// Logged-in buyers: without it the REST API treats the request as a guest and the nonce above fails.
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'      => BlocksCompanyFields::strings(),
			)
		);
		wp_enqueue_style( 'bulcom-company', BULCOMMERCE_URL . 'assets/css/company.css', array(), BULCOMMERCE_VERSION );
	}
}
