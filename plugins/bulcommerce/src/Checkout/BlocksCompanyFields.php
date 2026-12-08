<?php
/**
 * Company invoice details on the block-based checkout, via WooCommerce's
 * Additional Checkout Fields API.
 *
 * The company fields appear only after the buyer ticks "I need an invoice for
 * a company" (conditional field rules, WooCommerce 9.9 and later; on older
 * versions they stay visible). Whatever is shown, the details are only
 * validated when the box is ticked.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Company\ViesClient;

final class BlocksCompanyFields {

	public const IDS = array(
		'wants_invoice' => 'bulcom/wants-invoice',
		'company_name'  => 'bulcom/company-name',
		'eik'           => 'bulcom/eik',
		'vat_number'    => 'bulcom/vat-number',
		'mol'           => 'bulcom/mol',
		'address'       => 'bulcom/company-address',
	);

	public function register(): void {
		add_action( 'woocommerce_init', array( $this, 'register_fields' ) );
		add_action(
			'woocommerce_blocks_checkout_block_registration',
			static function ( $registry ) {
				if ( is_object( $registry ) && method_exists( $registry, 'register' ) && interface_exists( \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface::class ) ) {
					$registry->register( new CompanyBlocksIntegration() );
				}
			}
		);
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_and_store' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets(): void {
		if ( function_exists( 'is_singular' ) && is_singular() && has_block( 'woocommerce/checkout' ) ) {
			wp_enqueue_style( 'bulcom-company', BULCOMMERCE_URL . 'assets/css/company.css', array(), BULCOMMERCE_VERSION );
		}
	}

	/** Texts of the "by EIK" / "by hand" tabs, for both checkouts. */
	public static function strings(): array {
		return array(
			'tabs'        => __( 'Company details', 'bulcommerce' ),
			'auto'        => __( 'Automatically by EIK', 'bulcommerce' ),
			'manual'      => __( 'Fill in by hand', 'bulcommerce' ),
			'autoHint'    => __( 'Enter the EIK - the name, address and VAT number are filled in from the EU VAT register (VIES).', 'bulcommerce' ),
			'edit'        => __( 'Edit details', 'bulcommerce' ),
			'vat'         => __( 'VAT No.', 'bulcommerce' ),
			'fillIn'      => __( 'Please fill in the company details.', 'bulcommerce' ),
			'looking'     => __( 'Looking up the company…', 'bulcommerce' ),
			'unavailable' => __( 'Company details cannot be looked up right now. Please fill them in.', 'bulcommerce' ),
			'euChecking'  => __( 'Checking the VAT number in VIES…', 'bulcommerce' ),
		);
	}

	public function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! \BulCommerce\Settings::documents_enabled() ) {
			return; // no documents, so nothing to ask the buyer for one
		}
		$definitions = array(
			array(
				'id'    => self::IDS['wants_invoice'],
				'label' => __( 'I need an invoice for a company', 'bulcommerce' ),
				'type'  => 'checkbox',
			),
			array(
				'id'    => self::IDS['eik'],
				'label' => __( 'EIK / UIC (Bulgarian companies)', 'bulcommerce' ),
				'type'  => 'text',
			),
			array(
				'id'    => self::IDS['company_name'],
				'label' => __( 'Company name (for invoice)', 'bulcommerce' ),
				'type'  => 'text',
			),
			array(
				'id'    => self::IDS['vat_number'],
				'label' => __( 'VAT number (if registered)', 'bulcommerce' ),
				'type'  => 'text',
			),
			array(
				'id'    => self::IDS['mol'],
				'label' => __( 'Managing person (MOL)', 'bulcommerce' ),
				'type'  => 'text',
			),
			array(
				'id'    => self::IDS['address'],
				'label' => __( 'Registered address (for invoice)', 'bulcommerce' ),
				'type'  => 'text',
			),
		);

		if ( class_exists( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsSchema\Validation::class ) ) {
			$required = array(
				'company_name' => true,
				'eik'          => 'BG',
				'mol'          => \BulCommerce\Settings::yes( 'mol_required' ),
				'vat_number'   => \BulCommerce\Settings::yes( 'vat_number_required' ),
				'address'      => true,
			);
			foreach ( $definitions as $i => $definition ) {
				$key = (string) array_search( $definition['id'], self::IDS, true );
				if ( 'wants_invoice' === $key ) {
					continue;
				}
				$definitions[ $i ]['hidden'] = self::rule( false );
				if ( ! empty( $required[ $key ] ) ) {
					$definitions[ $i ]['required'] = self::rule( true, 'BG' === $required[ $key ] ? 'BG' : '', 'eik' === $key );
				}
			}
		}

		foreach ( $definitions as $definition ) {
			try {
				woocommerce_register_additional_checkout_field( $definition + array( 'location' => 'order' ) );
			} catch ( \Throwable $e ) {
				// Never take the site down over a field; the merchant is told why invoices lack company data.
				\BulCommerce\Support\Alerts::raise( sprintf( 'Block checkout field %1$s could not be registered: %2$s', $definition['id'], $e->getMessage() ) );
				return;
			}
		}
	}

	/**
	 * A conditional field rule: matches while the invoice box is (or is not) ticked,
	 * and optionally only for a billing country. An unticked box may be missing
	 * from the checkout data, which counts as not ticked.
	 */
	private static function rule( bool $ticked, string $country = '', bool $unless_foreign_vat = false ): array {
		$box    = self::IDS['wants_invoice'];
		$fields = $ticked
			? array( 'required' => array( $box ), 'properties' => array( $box => array( 'const' => true ) ) )
			: array( 'properties' => array( $box => array( 'not' => array( 'const' => true ) ) ) );
		if ( $unless_foreign_vat ) {
			// A company with a VAT number of another country has no EIK, whatever the billing country
			// (the compact checkout does not even show it).
			$fields['properties'][ self::IDS['vat_number'] ] = array( 'not' => array( 'type' => 'string', 'pattern' => '^\\s*(?![Bb][Gg])[A-Za-z]{2}' ) );
		}
		$rule = array(
			'type'       => 'object',
			'properties' => array(
				'checkout' => array(
					'properties' => array(
						'additional_fields' => $fields,
					),
				),
			),
		);
		if ( $country ) {
			$rule['properties']['customer'] = array( 'properties' => array( 'billing_address' => array( 'properties' => array( 'country' => array( 'const' => $country ) ) ) ) );
		}
		return $rule;
	}

	/**
	 * @param \WC_Order        $order
	 * @param \WP_REST_Request $request
	 */
	public function validate_and_store( $order, $request ): void {
		// Only the final place-order POST is validated, not draft updates while the buyer types.
		if ( ! $request instanceof \WP_REST_Request || 'POST' !== $request->get_method() ) {
			return;
		}
		$fields = (array) ( $request['additional_fields'] ?? array() );
		if ( ! array_key_exists( self::IDS['wants_invoice'], $fields ) ) {
			return;
		}
		$value  = static fn( string $key ): string => is_scalar( $fields[ self::IDS[ $key ] ] ?? '' ) ? sanitize_text_field( (string) ( $fields[ self::IDS[ $key ] ] ?? '' ) ) : '';
		$result = BuyerDetails::validate(
			array(
				'wants_invoice' => ! empty( $fields[ self::IDS['wants_invoice'] ] ),
				'company_name'  => $value( 'company_name' ),
				'eik'           => $value( 'eik' ),
				'vat_number'    => $value( 'vat_number' ),
				'mol'           => $value( 'mol' ),
				'address'       => $value( 'address' ),
				'country'       => $order instanceof \WC_Order ? $order->get_billing_country() : '',
			),
			new ViesClient()
		);
		if ( $result['errors'] ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'bulcom_company_details', esc_html( implode( ' ', $result['errors'] ) ), 400 );
		}
		BuyerDetails::store( $order, $result['values'], $result['vies'] );
	}
}
