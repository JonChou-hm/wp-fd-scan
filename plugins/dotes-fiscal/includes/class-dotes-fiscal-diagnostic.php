<?php
/**
 * "Is my store ready for NF-e?" checklist. Every item is green, yellow or red,
 * with the action that fixes it. Nothing is sent anywhere: all checks read
 * the site itself.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store checklist.
 */
class Dotes_Fiscal_Diagnostic {

	const BRAZILIAN_MARKET = 'woocommerce-extra-checkout-fields-for-brazil/woocommerce-extra-checkout-fields-for-brazil.php';

	/**
	 * Builds an item.
	 *
	 * @param string $status   green, yellow or red.
	 * @param string $title    Title.
	 * @param string $text     What was found.
	 * @param string $action   Label of the fix.
	 * @param string $url      URL of the fix.
	 * @param bool   $external Whether the URL opens another site.
	 * @return array<string,mixed>
	 */
	private static function item( $status, $title, $text, $action = '', $url = '', $external = false ) {
		return compact( 'status', 'title', 'text', 'action', 'url', 'external' );
	}

	/**
	 * All items.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function items() {
		$items = array(
			'address'     => self::address(),
			'issuer'      => self::issuer(),
			'products'    => self::products(),
			'reform'      => self::reform(),
			'checkout'    => self::checkout(),
			'certificate' => self::certificate(),
			'folder'      => self::folder(),
		);
		if ( null === $items['reform'] ) {
			unset( $items['reform'] ); // No products: the products item already says so.
		}

		/**
		 * Filters the items of the "ready for NF-e" checklist. Each item has
		 * status (green, yellow, red), title, text, action, url and external.
		 *
		 * @param array $items Items keyed by slug.
		 */
		return (array) apply_filters( 'dotes_fiscal_diagnostic_items', $items );
	}

	/**
	 * Counts of the items per status.
	 *
	 * @return array{green:int,yellow:int,red:int}
	 */
	public static function totals() {
		$totals = array(
			'green'  => 0,
			'yellow' => 0,
			'red'    => 0,
		);
		foreach ( self::items() as $item ) {
			if ( isset( $totals[ $item['status'] ] ) ) {
				++$totals[ $item['status'] ];
			}
		}
		return $totals;
	}

	/**
	 * Store address of WooCommerce > Settings > General.
	 *
	 * @return array<string,mixed>
	 */
	private static function address() {
		$title   = __( 'Store address', 'dotes-fiscal' );
		$url     = admin_url( 'admin.php?page=wc-settings&tab=general' );
		$action  = __( 'Complete the address', 'dotes-fiscal' );
		$address = trim( (string) get_option( 'woocommerce_store_address', '' ) );
		$city    = trim( (string) get_option( 'woocommerce_store_city', '' ) );
		$zip     = dotes_fiscal_digits( get_option( 'woocommerce_store_postcode', '' ) );
		$parts   = explode( ':', (string) get_option( 'woocommerce_default_country', '' ) );
		$country = $parts[0];
		$state   = $parts[1] ?? '';

		if ( 'BR' !== $country ) {
			return self::item( 'red', $title, __( 'The store country is not Brazil. Set the country and state of the store in WooCommerce.', 'dotes-fiscal' ), $action, $url );
		}
		$missing = array();
		if ( '' === $address ) {
			$missing[] = __( 'street', 'dotes-fiscal' );
		}
		if ( '' === $city ) {
			$missing[] = __( 'city', 'dotes-fiscal' );
		}
		if ( '' === $state ) {
			$missing[] = __( 'state', 'dotes-fiscal' );
		}
		if ( 8 !== strlen( $zip ) ) {
			$missing[] = __( 'postcode (CEP)', 'dotes-fiscal' );
		}
		if ( $missing ) {
			/* translators: %s: list of missing parts. */
			return self::item( 'red', $title, sprintf( __( 'Missing: %s.', 'dotes-fiscal' ), implode( ', ', $missing ) ), $action, $url );
		}
		if ( ! preg_match( '/\d/', $address . ' ' . get_option( 'woocommerce_store_address_2', '' ) ) ) {
			return self::item( 'yellow', $title, __( 'The address has no number. Add the number to the address line (for example "Rua das Flores, 120"), or "S/N" if there is none.', 'dotes-fiscal' ), $action, $url );
		}
		/* translators: 1: city, 2: state. */
		return self::item( 'green', $title, sprintf( __( 'Complete: %1$s / %2$s.', 'dotes-fiscal' ), $city, $state ) );
	}

	/**
	 * Issuer basics of the Settings tab.
	 *
	 * @return array<string,mixed>
	 */
	private static function issuer() {
		$title    = __( 'Company data (CNPJ, state registration, legal name)', 'dotes-fiscal' );
		$settings = Dotes_Fiscal_Settings::get_all();
		$url      = dotes_fiscal_page_url( 'settings' );
		$action   = __( 'Fill in the company data', 'dotes-fiscal' );

		if ( ! dotes_fiscal_is_valid_cnpj( $settings['cnpj'] ) ) {
			return self::item( 'red', $title, __( 'The store CNPJ is not filled in.', 'dotes-fiscal' ), $action, $url );
		}
		if ( '' === $settings['ie'] || '' === $settings['legal_name'] ) {
			return self::item( 'yellow', $title, __( 'The CNPJ is filled in, but the state registration (IE) or the legal name is missing.', 'dotes-fiscal' ), $action, $url );
		}
		/* translators: %s: CNPJ. */
		return self::item( 'green', $title, sprintf( __( 'CNPJ %s.', 'dotes-fiscal' ), dotes_fiscal_format_cnpj( $settings['cnpj'] ) ) );
	}

	/**
	 * Products without NCM or origin.
	 *
	 * @return array<string,mixed>
	 */
	private static function products() {
		$title   = __( 'Fiscal data of the products', 'dotes-fiscal' );
		$summary = Dotes_Fiscal_Catalog::summary();

		if ( 0 === $summary['total'] ) {
			return self::item( 'yellow', $title, __( 'There are no physical products in the store yet.', 'dotes-fiscal' ) );
		}
		if ( 0 === $summary['incomplete'] ) {
			/* translators: %s: number of products. */
			return self::item( 'green', $title, sprintf( _n( '%s product with NCM and origin.', 'All %s products have NCM and origin.', $summary['total'], 'dotes-fiscal' ), number_format_i18n( $summary['total'] ) ) );
		}
		$text = sprintf(
			/* translators: 1: products missing data, 2: total products, 3: missing NCM, 4: missing origin, 5: invalid NCM. */
			__( '%1$s of %2$s products need attention: %3$s without NCM, %4$s without origin, %5$s with an invalid NCM.', 'dotes-fiscal' ),
			number_format_i18n( $summary['incomplete'] ),
			number_format_i18n( $summary['total'] ),
			number_format_i18n( $summary['missing_ncm'] ),
			number_format_i18n( $summary['missing_origin'] ),
			number_format_i18n( $summary['invalid_ncm'] )
		);
		return self::item( 'red', $title, $text, __( 'See the products', 'dotes-fiscal' ), Dotes_Fiscal_Catalog::incomplete_url() );
	}

	/**
	 * Tax classification of the IBS/CBS (tax reform): optional for now, so
	 * it is never red. Null when there are no products.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function reform() {
		$title   = __( 'Tax classification of the IBS/CBS (tax reform)', 'dotes-fiscal' );
		$summary = Dotes_Fiscal_Catalog::reform_summary();
		$url     = admin_url( 'edit.php?post_type=product&dotes_fiscal_status=no_cclasstrib' );

		if ( 0 === $summary['total'] ) {
			return null;
		}
		$text = sprintf(
			/* translators: 1: products with a classification, 2: total products. */
			__( '%1$s of %2$s products have the classification (cClassTrib). It is not required on the NF-e yet; filling it in now leaves the catalog ready for the tax reform.', 'dotes-fiscal' ),
			number_format_i18n( $summary['filled'] ),
			number_format_i18n( $summary['total'] )
		);
		if ( $summary['problems'] > 0 ) {
			/* translators: %s: number of products. */
			$text .= ' ' . sprintf( _n( '%s product has a classification that does not match its NCM or is not in the table.', '%s products have a classification that does not match their NCM or is not in the table.', $summary['problems'], 'dotes-fiscal' ), number_format_i18n( $summary['problems'] ) );
			return self::item( 'yellow', $title, $text, __( 'See the products', 'dotes-fiscal' ), admin_url( 'edit.php?post_type=product' ) );
		}
		if ( $summary['filled'] < $summary['total'] ) {
			return self::item( 'yellow', $title, $text, __( 'See the products without it', 'dotes-fiscal' ), $url );
		}
		/* translators: %s: number of products. */
		return self::item( 'green', $title, sprintf( _n( '%s product has the classification (cClassTrib).', 'All %s products have the classification (cClassTrib).', $summary['total'], 'dotes-fiscal' ), number_format_i18n( $summary['total'] ) ) );
	}

	/**
	 * Checkout fields the invoice needs: CPF/CNPJ, number and neighborhood.
	 *
	 * @return array<string,mixed>
	 */
	private static function checkout() {
		$title  = __( 'Checkout fields: CPF/CNPJ, number and neighborhood', 'dotes-fiscal' );
		$plugin = 'https://wordpress.org/plugins/woocommerce-extra-checkout-fields-for-brazil/';

		if ( self::checkout_uses_blocks() ) {
			$page = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
			return self::item(
				'red',
				$title,
				__( 'The checkout page uses the block checkout of WooCommerce. The CPF/CNPJ, number and neighborhood fields of Brazilian Market on WooCommerce do not appear there, so orders arrive without them and the invoice cannot be issued. Edit the checkout page and switch it to the classic checkout (the "Classic Checkout" block or the [woocommerce_checkout] shortcode).', 'dotes-fiscal' ),
				__( 'Edit the checkout page', 'dotes-fiscal' ),
				$page > 0 ? admin_url( 'post.php?post=' . $page . '&action=edit' ) : admin_url( 'edit.php?post_type=page' )
			);
		}

		if ( self::brazilian_market_active() ) {
			return self::item( 'green', $title, __( 'Brazilian Market on WooCommerce is active: the checkout asks for CPF/CNPJ, number and neighborhood.', 'dotes-fiscal' ) );
		}

		$fields = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_address_fields( 'BR', 'billing_' ) : array();
		$has    = static function ( $key ) use ( $fields ) {
			return isset( $fields[ $key ] );
		};
		if ( ( $has( 'billing_cpf' ) || $has( 'billing_cnpj' ) ) && $has( 'billing_number' ) && $has( 'billing_neighborhood' ) ) {
			return self::item( 'green', $title, __( 'The checkout has the CPF/CNPJ, number and neighborhood fields.', 'dotes-fiscal' ) );
		}

		$installed = file_exists( WP_PLUGIN_DIR . '/' . self::BRAZILIAN_MARKET );
		return self::item(
			'red',
			$title,
			__( 'An invoice needs the CPF or CNPJ of the customer, the house number and the neighborhood, and the WooCommerce checkout does not ask for them. The free plugin "Brazilian Market on WooCommerce" adds these fields (meta keys _billing_cpf, _billing_cnpj, _billing_number and _billing_neighborhood).', 'dotes-fiscal' ),
			$installed ? __( 'Activate Brazilian Market on WooCommerce', 'dotes-fiscal' ) : __( 'Get Brazilian Market on WooCommerce', 'dotes-fiscal' ),
			$installed ? admin_url( 'plugins.php' ) : $plugin,
			! $installed
		);
	}

	/**
	 * Whether the checkout page is built with the block checkout. The fields
	 * that classic checkout plugins add are not rendered there.
	 *
	 * @return bool
	 */
	public static function checkout_uses_blocks() {
		$page = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
		return $page > 0 && has_block( 'woocommerce/checkout', $page );
	}

	/**
	 * Whether Brazilian Market on WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function brazilian_market_active() {
		if ( class_exists( 'Extra_Checkout_Fields_For_Brazil' ) ) {
			return true;
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return in_array( self::BRAZILIAN_MARKET, $active, true );
	}

	/**
	 * Certificate present and valid.
	 *
	 * @return array<string,mixed>
	 */
	private static function certificate() {
		$title  = __( 'A1 digital certificate', 'dotes-fiscal' );
		$status = Dotes_Fiscal_Certificate::status();
		$url    = dotes_fiscal_page_url( 'certificate' );

		switch ( $status['state'] ) {
			case 'none':
				return self::item( 'red', $title, __( 'No certificate uploaded.', 'dotes-fiscal' ), __( 'Upload the certificate', 'dotes-fiscal' ), $url );
			case 'missing_file':
				return self::item( 'red', $title, __( 'The certificate file is no longer in the private folder.', 'dotes-fiscal' ), __( 'Upload it again', 'dotes-fiscal' ), $url );
			case 'expired':
				return self::item( 'red', $title, Dotes_Fiscal_Expiry::message( $status, true ), __( 'Upload the renewed certificate', 'dotes-fiscal' ), $url );
			case 'password_needed':
				return self::item( 'red', $title, __( 'The password of the certificate has to be typed again (the security keys of the site changed).', 'dotes-fiscal' ), __( 'Type the password', 'dotes-fiscal' ), $url );
		}
		if ( (int) $status['days_left'] <= 30 ) {
			return self::item( 'yellow', $title, Dotes_Fiscal_Expiry::message( $status, false ), __( 'Upload the renewed certificate', 'dotes-fiscal' ), $url );
		}
		/* translators: 1: holder, 2: date. */
		return self::item( 'green', $title, sprintf( __( '%1$s, valid until %2$s.', 'dotes-fiscal' ), $status['holder'], wp_date( get_option( 'date_format' ), (int) $status['valid_to'] ) ) );
	}

	/**
	 * Private folder closed to the web.
	 *
	 * @return array<string,mixed>
	 */
	private static function folder() {
		$title = __( 'Private folder of the certificate', 'dotes-fiscal' );
		$check = Dotes_Fiscal_Vault::last_check();
		$url   = dotes_fiscal_page_url( 'certificate' );

		if ( '' === Dotes_Fiscal_Vault::public_url() ) {
			return self::item( 'green', $title, __( 'Outside the public folder of the site (DOTES_FISCAL_DIR).', 'dotes-fiscal' ) );
		}
		if ( ! $check ) {
			return self::item( 'yellow', $title, __( 'Not checked yet.', 'dotes-fiscal' ), __( 'Check the folder', 'dotes-fiscal' ), $url );
		}
		if ( 'exposed' === $check['status'] ) {
			return self::item( 'red', $title, __( 'Files of the private folder can be downloaded from the web: the server ignores .htaccess (Nginx, for example).', 'dotes-fiscal' ), __( 'See how to protect it', 'dotes-fiscal' ), $url );
		}
		if ( 'unknown' === $check['status'] ) {
			return self::item( 'yellow', $title, __( 'The site did not answer the check. Check it again or move the folder outside the public folder.', 'dotes-fiscal' ), __( 'Check the folder', 'dotes-fiscal' ), $url );
		}
		return self::item( 'green', $title, __( 'Protected: the server refuses downloads from the folder.', 'dotes-fiscal' ) );
	}
}
