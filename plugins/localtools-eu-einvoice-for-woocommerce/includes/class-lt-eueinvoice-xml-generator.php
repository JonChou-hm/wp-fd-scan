<?php
/**
 * EN 16931 CII XML Generator (ZUGFeRD 2.5 / Factur-X 1.09 / XRechnung 3.0).
 * Pure PHP DOMDocument implementation with zero third-party dependencies.
 *
 * @package LocalTools\EuEinvoice
 */

namespace LocalTools\EuEinvoice;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates UN/CEFACT CrossIndustryInvoice XML compliant with EN 16931.
 */
class XML_Generator {

	const NS_RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
	const NS_RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
	const NS_UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';
	const NS_QDT = 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100';

	/**
	 * Build EN 16931 CII XML string for a WooCommerce order.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 * @return string XML string.
	 */
	public static function generate( \WC_Order $order ) {
		$settings       = Settings::get_all();
		$invoice_number = Settings::get_or_assign_invoice_number( $order );
		$issue_date     = $order->get_meta( '_lt_eu_einvoice_issue_date', true );
		if ( empty( $issue_date ) ) {
			$date_created = $order->get_date_created();
			$issue_date   = $date_created ? $date_created->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		}
		$issue_yyyymmdd = str_replace( '-', '', (string) $issue_date );
		$currency       = $order->get_currency() ? $order->get_currency() : 'EUR';

		$doc = new \DOMDocument( '1.0', 'UTF-8' );
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMDocument native property.
		$doc->formatOutput = true;
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMDocument native property.
		$doc->preserveWhiteSpace = false;

		$root = $doc->createElementNS( self::NS_RSM, 'rsm:CrossIndustryInvoice' );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS_RAM );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS_UDT );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:qdt', self::NS_QDT );
		$doc->appendChild( $root );

		// 1. ExchangedDocumentContext (BusinessProcess BT-23 + Guideline BT-24).
		$ctx = self::append( $doc, $root, 'rsm:ExchangedDocumentContext' );
		if ( 'xrechnung_30' === $settings['profile_format'] ) {
			$bp = self::append( $doc, $ctx, 'ram:BusinessProcessSpecifiedDocumentContextParameter' );
			self::append( $doc, $bp, 'ram:ID', 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0' );
		}
		$guideline = self::append( $doc, $ctx, 'ram:GuidelineSpecifiedDocumentContextParameter' );
		self::append( $doc, $guideline, 'ram:ID', self::get_guideline_urn( $settings['profile_format'] ) );

		// 2. ExchangedDocument.
		$exchanged = self::append( $doc, $root, 'rsm:ExchangedDocument' );
		self::append( $doc, $exchanged, 'ram:ID', $invoice_number );
		self::append( $doc, $exchanged, 'ram:TypeCode', '380' ); // 380 = Commercial Invoice.
		$issue_dt = self::append( $doc, $exchanged, 'ram:IssueDateTime' );
		$dt_str   = self::append( $doc, $issue_dt, 'udt:DateTimeString', $issue_yyyymmdd );
		$dt_str->setAttribute( 'format', '102' );

		// 3. SupplyChainTradeTransaction.
		$tx = self::append( $doc, $root, 'rsm:SupplyChainTradeTransaction' );

		// 3a. Line Items.
		$tax_rate_map = self::build_tax_rate_map( $order );
		$tax_buckets  = array();
		$line_no      = 1;
		$net_sum      = 0.0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$qty      = max( 1, (float) $item->get_quantity() );
			$line_net = round( (float) $item->get_total(), 2 );
			$line_tax = round( (float) $item->get_total_tax(), 2 );
			$unit_net = round( $line_net / $qty, 4 );
			$tax_rate = self::resolve_taxes_array_rate( $item->get_taxes(), $tax_rate_map, $line_net, $line_tax );
			$tax_cat  = ( $tax_rate > 0 ) ? 'S' : 'Z';
			$net_sum += $line_net;

			self::accumulate_tax_bucket( $tax_buckets, $tax_cat, $tax_rate, $line_net, $line_tax );

			$li   = self::append( $doc, $tx, 'ram:IncludedSupplyChainTradeLineItem' );
			$ldoc = self::append( $doc, $li, 'ram:AssociatedDocumentLineDocument' );
			self::append( $doc, $ldoc, 'ram:LineID', (string) $line_no );

			$prod = self::append( $doc, $li, 'ram:SpecifiedTradeProduct' );
			self::append( $doc, $prod, 'ram:Name', $item->get_name() );

			$l_agree = self::append( $doc, $li, 'ram:SpecifiedLineTradeAgreement' );
			$net_p   = self::append( $doc, $l_agree, 'ram:NetPriceProductTradePrice' );
			self::append( $doc, $net_p, 'ram:ChargeAmount', self::fmt( $unit_net, 4 ) );

			$l_del = self::append( $doc, $li, 'ram:SpecifiedLineTradeDelivery' );
			$bqty  = self::append( $doc, $l_del, 'ram:BilledQuantity', self::fmt( $qty, 2 ) );
			$bqty->setAttribute( 'unitCode', 'C62' );

			$l_set = self::append( $doc, $li, 'ram:SpecifiedLineTradeSettlement' );
			$ltax  = self::append( $doc, $l_set, 'ram:ApplicableTradeTax' );
			self::append( $doc, $ltax, 'ram:TypeCode', 'VAT' );
			self::append( $doc, $ltax, 'ram:CategoryCode', $tax_cat );
			self::append( $doc, $ltax, 'ram:RateApplicablePercent', self::fmt( $tax_rate, 2 ) );

			$lsum = self::append( $doc, $l_set, 'ram:SpecifiedTradeSettlementLineMonetarySummation' );
			self::append( $doc, $lsum, 'ram:LineTotalAmount', self::fmt( $line_net, 2 ) );

			++$line_no;
		}

		// Shipping as a line item when present.
		$shipping_net = round( (float) $order->get_shipping_total(), 2 );
		if ( $shipping_net > 0 ) {
			$shipping_tax  = round( (float) $order->get_shipping_tax(), 2 );
			$shipping_rate = self::resolve_shipping_tax_rate( $order, $tax_rate_map, $shipping_net, $shipping_tax );
			$shipping_cat  = ( $shipping_rate > 0 ) ? 'S' : 'Z';
			$net_sum      += $shipping_net;

			self::accumulate_tax_bucket( $tax_buckets, $shipping_cat, $shipping_rate, $shipping_net, $shipping_tax );

			$li   = self::append( $doc, $tx, 'ram:IncludedSupplyChainTradeLineItem' );
			$ldoc = self::append( $doc, $li, 'ram:AssociatedDocumentLineDocument' );
			self::append( $doc, $ldoc, 'ram:LineID', (string) $line_no );

			$prod = self::append( $doc, $li, 'ram:SpecifiedTradeProduct' );
			self::append( $doc, $prod, 'ram:Name', __( 'Shipping & Handling', 'localtools-eu-einvoice-for-woocommerce' ) );

			$l_agree = self::append( $doc, $li, 'ram:SpecifiedLineTradeAgreement' );
			$net_p   = self::append( $doc, $l_agree, 'ram:NetPriceProductTradePrice' );
			self::append( $doc, $net_p, 'ram:ChargeAmount', self::fmt( $shipping_net, 4 ) );

			$l_del = self::append( $doc, $li, 'ram:SpecifiedLineTradeDelivery' );
			$bqty  = self::append( $doc, $l_del, 'ram:BilledQuantity', '1.00' );
			$bqty->setAttribute( 'unitCode', 'C62' );

			$l_set = self::append( $doc, $li, 'ram:SpecifiedLineTradeSettlement' );
			$ltax  = self::append( $doc, $l_set, 'ram:ApplicableTradeTax' );
			self::append( $doc, $ltax, 'ram:TypeCode', 'VAT' );
			self::append( $doc, $ltax, 'ram:CategoryCode', $shipping_cat );
			self::append( $doc, $ltax, 'ram:RateApplicablePercent', self::fmt( $shipping_rate, 2 ) );

			$lsum = self::append( $doc, $l_set, 'ram:SpecifiedTradeSettlementLineMonetarySummation' );
			self::append( $doc, $lsum, 'ram:LineTotalAmount', self::fmt( $shipping_net, 2 ) );
		}

		// 3b. ApplicableHeaderTradeAgreement (Seller & Buyer).
		$agree     = self::append( $doc, $tx, 'ram:ApplicableHeaderTradeAgreement' );
		$buyer_ref = (string) apply_filters( 'lt_eu_einvoice_buyer_reference', 'WC-' . $order->get_order_number(), $order );
		self::append( $doc, $agree, 'ram:BuyerReference', $buyer_ref );

		// SellerTradeParty.
		$seller = self::append( $doc, $agree, 'ram:SellerTradeParty' );
		self::append( $doc, $seller, 'ram:Name', $settings['seller_name'] );
		if ( ! empty( $settings['seller_email'] ) || ! empty( $settings['seller_phone'] ) ) {
			$contact = self::append( $doc, $seller, 'ram:DefinedTradeContact' );
			self::append( $doc, $contact, 'ram:PersonName', $settings['seller_name'] );
			if ( ! empty( $settings['seller_phone'] ) ) {
				$tel = self::append( $doc, $contact, 'ram:TelephoneUniversalCommunication' );
				self::append( $doc, $tel, 'ram:CompleteNumber', $settings['seller_phone'] );
			}
			if ( ! empty( $settings['seller_email'] ) ) {
				$mail = self::append( $doc, $contact, 'ram:EmailURIUniversalCommunication' );
				self::append( $doc, $mail, 'ram:URIID', $settings['seller_email'] );
			}
		}
		$s_addr = self::append( $doc, $seller, 'ram:PostalTradeAddress' );
		self::append_non_empty( $doc, $s_addr, 'ram:PostcodeCode', $settings['seller_postcode'] );
		self::append_non_empty( $doc, $s_addr, 'ram:LineOne', $settings['seller_street'] );
		self::append_non_empty( $doc, $s_addr, 'ram:CityName', $settings['seller_city'] );
		self::append( $doc, $s_addr, 'ram:CountryID', ! empty( $settings['seller_country'] ) ? $settings['seller_country'] : 'DE' );

		if ( ! empty( $settings['seller_email'] ) ) {
			$s_uri    = self::append( $doc, $seller, 'ram:URIUniversalCommunication' );
			$s_uri_id = self::append( $doc, $s_uri, 'ram:URIID', $settings['seller_email'] );
			$s_uri_id->setAttribute( 'schemeID', 'EM' );
		}
		if ( ! empty( $settings['seller_vat_id'] ) ) {
			$s_tax = self::append( $doc, $seller, 'ram:SpecifiedTaxRegistration' );
			$id_el = self::append( $doc, $s_tax, 'ram:ID', $settings['seller_vat_id'] );
			$id_el->setAttribute( 'schemeID', 'VA' );
		} elseif ( ! empty( $settings['seller_tax_number'] ) ) {
			$s_tax = self::append( $doc, $seller, 'ram:SpecifiedTaxRegistration' );
			$id_el = self::append( $doc, $s_tax, 'ram:ID', $settings['seller_tax_number'] );
			$id_el->setAttribute( 'schemeID', 'FC' );
		}

		// BuyerTradeParty.
		$buyer_name = trim( $order->get_billing_company() );
		if ( empty( $buyer_name ) ) {
			$buyer_name = trim( $order->get_formatted_billing_full_name() );
		}
		if ( empty( $buyer_name ) ) {
			$buyer_name = 'Customer #' . $order->get_order_number();
		}
		$buyer = self::append( $doc, $agree, 'ram:BuyerTradeParty' );
		self::append( $doc, $buyer, 'ram:Name', $buyer_name );
		$b_addr = self::append( $doc, $buyer, 'ram:PostalTradeAddress' );
		self::append( $doc, $b_addr, 'ram:PostcodeCode', $order->get_billing_postcode() ? $order->get_billing_postcode() : '00000' );
		self::append_non_empty( $doc, $b_addr, 'ram:LineOne', $order->get_billing_address_1() );
		self::append( $doc, $b_addr, 'ram:CityName', $order->get_billing_city() ? $order->get_billing_city() : '-' );
		self::append( $doc, $b_addr, 'ram:CountryID', $order->get_billing_country() ? $order->get_billing_country() : $settings['seller_country'] );

		if ( $order->get_billing_email() ) {
			$b_uri    = self::append( $doc, $buyer, 'ram:URIUniversalCommunication' );
			$b_uri_id = self::append( $doc, $b_uri, 'ram:URIID', $order->get_billing_email() );
			$b_uri_id->setAttribute( 'schemeID', 'EM' );
		}

		$buyer_vat = apply_filters( 'lt_eu_einvoice_buyer_vat_id', '', $order );
		if ( ! empty( $buyer_vat ) ) {
			$b_tax = self::append( $doc, $buyer, 'ram:SpecifiedTaxRegistration' );
			$b_id  = self::append( $doc, $b_tax, 'ram:ID', $buyer_vat );
			$b_id->setAttribute( 'schemeID', 'VA' );
		}

		// 3c. ApplicableHeaderTradeDelivery.
		$del = self::append( $doc, $tx, 'ram:ApplicableHeaderTradeDelivery' );
		$ev  = self::append( $doc, $del, 'ram:ActualDeliverySupplyChainEvent' );
		$occ = self::append( $doc, $ev, 'ram:OccurrenceDateTime' );
		$ds  = self::append( $doc, $occ, 'udt:DateTimeString', $issue_yyyymmdd );
		$ds->setAttribute( 'format', '102' );

		// 3d. ApplicableHeaderTradeSettlement.
		$settle = self::append( $doc, $tx, 'ram:ApplicableHeaderTradeSettlement' );
		self::append( $doc, $settle, 'ram:InvoiceCurrencyCode', $currency );

		if ( ! empty( $settings['seller_iban'] ) ) {
			$pm = self::append( $doc, $settle, 'ram:SpecifiedTradeSettlementPaymentMeans' );
			self::append( $doc, $pm, 'ram:TypeCode', '58' ); // 58 = SEPA Credit Transfer.
			$acct = self::append( $doc, $pm, 'ram:PayeePartyCreditorFinancialAccount' );
			self::append( $doc, $acct, 'ram:IBANID', $settings['seller_iban'] );
			if ( ! empty( $settings['seller_bic'] ) ) {
				$inst = self::append( $doc, $pm, 'ram:PayeeSpecifiedCreditorFinancialInstitution' );
				self::append( $doc, $inst, 'ram:BICID', $settings['seller_bic'] );
			}
		}

		if ( empty( $tax_buckets ) ) {
			self::accumulate_tax_bucket( $tax_buckets, 'Z', 0.0, 0.0, 0.0 );
		}

		$total_tax = 0.0;
		foreach ( $tax_buckets as $bucket ) {
			$total_tax += $bucket['tax'];
			$htax       = self::append( $doc, $settle, 'ram:ApplicableTradeTax' );
			self::append( $doc, $htax, 'ram:CalculatedAmount', self::fmt( $bucket['tax'], 2 ) );
			self::append( $doc, $htax, 'ram:TypeCode', 'VAT' );
			self::append( $doc, $htax, 'ram:BasisAmount', self::fmt( $bucket['basis'], 2 ) );
			self::append( $doc, $htax, 'ram:CategoryCode', $bucket['cat'] );
			self::append( $doc, $htax, 'ram:RateApplicablePercent', self::fmt( $bucket['rate'], 2 ) );
		}

		$terms    = self::append( $doc, $settle, 'ram:SpecifiedTradePaymentTerms' );
		$due_days = max( 0, absint( $settings['payment_terms_days'] ) );
		$due_date = gmdate( 'Ymd', strtotime( $issue_date . ' +' . $due_days . ' days' ) );
		$due_el   = self::append( $doc, $terms, 'ram:DueDateDateTime' );
		$due_str  = self::append( $doc, $due_el, 'udt:DateTimeString', $due_date );
		$due_str->setAttribute( 'format', '102' );

		$grand_total = round( $net_sum + $total_tax, 2 );
		$sum         = self::append( $doc, $settle, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation' );
		self::append( $doc, $sum, 'ram:LineTotalAmount', self::fmt( $net_sum, 2 ) );
		self::append( $doc, $sum, 'ram:TaxBasisTotalAmount', self::fmt( $net_sum, 2 ) );
		$tax_tot = self::append( $doc, $sum, 'ram:TaxTotalAmount', self::fmt( $total_tax, 2 ) );
		$tax_tot->setAttribute( 'currencyID', $currency );
		self::append( $doc, $sum, 'ram:GrandTotalAmount', self::fmt( $grand_total, 2 ) );
		self::append( $doc, $sum, 'ram:DuePayableAmount', self::fmt( $grand_total, 2 ) );

		$xml = (string) $doc->saveXML();

		/**
		 * Filter generated EN 16931 XML output.
		 *
		 * @param string    $xml   Generated XML string.
		 * @param \WC_Order $order WooCommerce order.
		 */
		return (string) apply_filters( 'lt_eu_einvoice_xml_generated', $xml, $order );
	}

	/**
	 * Map profile key to official EN 16931 / Factur-X / ZUGFeRD / XRechnung URN.
	 *
	 * @param string $profile Profile key.
	 * @return string
	 */
	private static function get_guideline_urn( $profile ) {
		if ( 'xrechnung_30' === $profile ) {
			return 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';
		}
		return 'urn:cen.eu:en16931:2017';
	}

	/**
	 * Group VAT buckets by category + rate.
	 *
	 * @param array  $buckets Tax buckets by reference.
	 * @param string $cat     VAT category code.
	 * @param float  $rate    VAT rate percentage.
	 * @param float  $basis   Net basis amount.
	 * @param float  $tax     Tax amount.
	 */
	private static function accumulate_tax_bucket( array &$buckets, $cat, $rate, $basis, $tax ) {
		$key = $cat . '_' . self::fmt( $rate, 2 );
		if ( ! isset( $buckets[ $key ] ) ) {
			$buckets[ $key ] = array(
				'cat'   => $cat,
				'rate'  => $rate,
				'basis' => 0.0,
				'tax'   => 0.0,
			);
		}
		$buckets[ $key ]['basis'] = round( $buckets[ $key ]['basis'] + $basis, 2 );
		$buckets[ $key ]['tax']   = round( $buckets[ $key ]['tax'] + $tax, 2 );
	}

	/**
	 * Build tax rate ID to percentage map from WooCommerce order tax items.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 * @return array<int|string, float>
	 */
	private static function build_tax_rate_map( \WC_Order $order ) {
		$map = array();
		foreach ( $order->get_items( 'tax' ) as $tax_item ) {
			if ( $tax_item instanceof \WC_Order_Item_Tax ) {
				$rate_id         = (int) $tax_item->get_rate_id();
				$map[ $rate_id ] = round( (float) $tax_item->get_rate_percent(), 2 );
			}
		}
		return $map;
	}

	/**
	 * Resolve exact VAT percentage for shipping items.
	 *
	 * @param \WC_Order                $order        WooCommerce order.
	 * @param array<int|string, float> $tax_rate_map Order tax rate map.
	 * @param float                    $shipping_net Shipping net total.
	 * @param float                    $shipping_tax Shipping tax total.
	 * @return float
	 */
	private static function resolve_shipping_tax_rate( \WC_Order $order, array $tax_rate_map, $shipping_net, $shipping_tax ) {
		foreach ( $order->get_items( 'shipping' ) as $ship_item ) {
			if ( ! $ship_item instanceof \WC_Order_Item_Shipping ) {
				continue;
			}
			$rate = self::resolve_taxes_array_rate( $ship_item->get_taxes(), $tax_rate_map, $shipping_net, $shipping_tax );
			if ( $rate > 0 ) {
				return $rate;
			}
		}
		return ( $shipping_net > 0 && $shipping_tax > 0 ) ? round( ( $shipping_tax / $shipping_net ) * 100, 2 ) : 0.0;
	}

	/**
	 * Resolve exact VAT percentage from a WooCommerce item taxes array.
	 *
	 * @param array                    $taxes        Item taxes array.
	 * @param array<int|string, float> $tax_rate_map Order tax rate map.
	 * @param float                    $line_net     Line net total.
	 * @param float                    $line_tax     Line tax total.
	 * @return float
	 */
	private static function resolve_taxes_array_rate( $taxes, array $tax_rate_map, $line_net, $line_tax ) {
		if ( is_array( $taxes ) && ! empty( $taxes['total'] ) && is_array( $taxes['total'] ) ) {
			foreach ( $taxes['total'] as $rate_id => $amount ) {
				if ( '' !== (string) $amount && abs( (float) $amount ) > 0 ) {
					$rid = (int) $rate_id;
					if ( isset( $tax_rate_map[ $rid ] ) ) {
						return $tax_rate_map[ $rid ];
					}
					if ( class_exists( '\WC_Tax' ) ) {
						$pct = (float) \WC_Tax::get_rate_percent_value( $rid );
						if ( $pct > 0 ) {
							return round( $pct, 2 );
						}
					}
				}
			}
		}
		return ( $line_net > 0 && $line_tax > 0 ) ? round( ( $line_tax / $line_net ) * 100, 2 ) : 0.0;
	}

	/**
	 * Append an XML element only when the trimmed value is non-empty.
	 *
	 * @param \DOMDocument $doc       Document instance.
	 * @param \DOMElement  $parent_el Parent element.
	 * @param string       $name      Tag name with prefix.
	 * @param mixed        $value     Text value.
	 * @return \DOMElement|null
	 */
	private static function append_non_empty( \DOMDocument $doc, \DOMElement $parent_el, $name, $value ) {
		$str = trim( (string) $value );
		if ( '' === $str ) {
			return null;
		}
		return self::append( $doc, $parent_el, $name, $str );
	}

	/**
	 * Create and append an XML element with text content.
	 *
	 * @param \DOMDocument $doc       Document instance.
	 * @param \DOMElement  $parent_el Parent element.
	 * @param string       $name      Tag name with prefix.
	 * @param string|null  $value     Optional text value.
	 * @return \DOMElement
	 */
	private static function append( \DOMDocument $doc, \DOMElement $parent_el, $name, $value = null ) {
		$el = $doc->createElement( $name );
		if ( null !== $value ) {
			$el->appendChild( $doc->createTextNode( (string) $value ) );
		}
		$parent_el->appendChild( $el );
		return $el;
	}

	/**
	 * Format decimal number cleanly for EN 16931.
	 *
	 * @param float $val      Numeric value.
	 * @param int   $decimals Precision.
	 * @return string
	 */
	private static function fmt( $val, $decimals = 2 ) {
		return number_format( (float) $val, $decimals, '.', '' );
	}
}
