<?php
/**
 * Standardised audit file (Наредба № Н-18, приложение № 38) as XML, following
 * the NRA's published schema dec_audit.xsd (windows-1251).
 *
 * Pure: takes normalised shop, order and refund data, returns the file plus
 * everything the merchant must know (blocking errors, warnings such as
 * shortened names). Nothing is dropped silently.
 *
 * Amount rules (single rounding step per figure, all in minor units):
 *  - art_price  = unit price before discount, without VAT;
 *  - art_vat    = VAT of the line as charged; art_sum = line total with VAT as charged;
 *  - ord_total1 = Σ line values before discount without VAT: art_price × art_quant for a
 *    discounted line, the charged net for a line without discount (so unit-price
 *    rounding is never reported as a discount);
 *  - ord_vat    = Σ art_vat; ord_total2 = Σ art_sum (what the customer paid);
 *  - ord_disc   = ord_total1 + ord_vat − ord_total2, so the order always reconciles.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Nra;

use BulCommerce\Vat\Money;

final class AuditBuilder {

	/** Field length limits from the schema. */
	private const MAX = array(
		'domain_name' => 200,
		'ord_n'       => 300,
		'art_name'    => 200,
		'pos_n'       => 200,
		'trans_n'     => 200,
		'proc_id'     => 200,
		'r_ord_n'     => 300,
	);

	/** @var string[] */
	private array $errors = array();

	/** @var string[] */
	private array $warnings = array();

	/**
	 * @param array{eik:string,e_shop_n:string,domain_name:string,e_shop_type:int,creation_date:string,year:int,month:int} $shop
	 * @param array<int,array{ord_n:string,ord_d:string,doc_n:int,doc_date:string,paym:int,pos_n?:string,trans_n?:string,proc_id?:string,lines:array<int,array{name:string,quantity:string,net_before_minor:int,net_minor:int,vat_minor:int,gross_minor:int,rate_percent:int}>}> $orders
	 * @param array<int,array{r_ord_n:string,r_amount_minor:int,r_date:string,r_paym:int}> $refunds
	 */
	public function build( array $shop, array $orders, array $refunds ): AuditResult {
		$this->errors   = array();
		$this->warnings = array();

		$this->check_shop( $shop );
		if ( ! $orders ) {
			$this->errors[] = __( 'There are no orders with an invoice or sales document delivered in this month. The NRA schema requires at least one order, so no file can be produced.', 'bulcommerce' );
			if ( $refunds ) {
				$this->errors[] = sprintf( /* translators: 1: count, 2: order numbers */ __( 'Refunds made in this month cannot be reported without a delivered order (%1$d): %2$s. A file without delivered orders is not valid under the NRA schema; ask your accountant or the NRA how to report them.', 'bulcommerce' ), count( $refunds ), implode( ', ', array_unique( array_column( $refunds, 'r_ord_n' ) ) ) );
			}
		}
		$numbers = array_count_values( array_map( static fn( $o ) => (int) $o['doc_n'], $orders ) );
		$repeated = array_keys( array_filter( $numbers, static fn( $count ) => $count > 1 ) );
		if ( $repeated ) {
			$this->errors[] = sprintf( /* translators: %s: document numbers */ __( 'Several documents in this month have the same number (%s), but Ordinance N-18 requires each document number to be unique for all of your sales. Invoices and sales documents need non-overlapping numbering (set the start of the sales-document series in the BulCommerce settings) before this file can be submitted.', 'bulcommerce' ), implode( ', ', array_map( array( self::class, 'doc_number' ), $repeated ) ) );
		}

		$doc = new \DOMDocument( '1.0', 'windows-1251' );
		$doc->formatOutput = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMDocument's own property.
		$root              = $doc->appendChild( $doc->createElement( 'audit' ) );

		$this->add( $doc, $root, 'eik', $shop['eik'] );
		$this->add( $doc, $root, 'e_shop_n', $shop['e_shop_n'] );
		$this->add( $doc, $root, 'domain_name', $this->text( $shop['domain_name'], 'domain_name', __( 'web address', 'bulcommerce' ) ) );
		$this->add( $doc, $root, 'e_shop_type', (string) $shop['e_shop_type'] );
		$this->add( $doc, $root, 'creation_date', $shop['creation_date'] );
		$this->add( $doc, $root, 'mon', sprintf( '%02d', $shop['month'] ) );
		$this->add( $doc, $root, 'god', (string) $shop['year'] );

		$list    = $root->appendChild( $doc->createElement( 'order' ) );
		$summary = array(
			'orders'      => 0,
			'gross_minor' => 0,
			'vat_minor'   => 0,
			'refunds'     => 0,
			'refund_minor' => 0,
		);
		foreach ( $orders as $order ) {
			$entry = $list->appendChild( $doc->createElement( 'orderenum' ) );
			$label = (string) $order['ord_n'];
			$this->add( $doc, $entry, 'ord_n', $this->text( $label, 'ord_n', sprintf( /* translators: %s: order number */ __( 'order number %s', 'bulcommerce' ), $label ) ) );
			$this->add( $doc, $entry, 'ord_d', $order['ord_d'] );
			$this->add( $doc, $entry, 'doc_n', self::doc_number( (int) $order['doc_n'] ) );
			$this->add( $doc, $entry, 'doc_date', $order['doc_date'] );

			$articles = $entry->appendChild( $doc->createElement( 'art' ) );
			$total1   = 0;
			$vat      = 0;
			$total2   = 0;
			foreach ( $order['lines'] as $line ) {
				if ( $line['gross_minor'] < 0 || $line['net_minor'] < 0 ) {
					$this->errors[] = sprintf( /* translators: %s: order number */ __( 'Order %s has a negative line (e.g. a discount added as a fee). The NRA file has no place for it; turn it into a coupon on the products or correct the document.', 'bulcommerce' ), $label );
					continue;
				}
				$raw      = (float) $line['quantity'];
				$quantity = round( $raw, 2 );
				if ( $quantity <= 0 ) {
					$quantity = 1.0; // a charge without a quantity (e.g. a fee) is one unit
					$this->warnings[] = sprintf( /* translators: %s: order number */ __( 'A line of order %s has no quantity and is reported as 1.', 'bulcommerce' ), $label );
				} elseif ( abs( $raw - $quantity ) > 0.000001 ) {
					$this->warnings[] = sprintf( /* translators: %s: order number */ __( 'A quantity in order %s has more than two decimals and was rounded for the NRA file.', 'bulcommerce' ), $label );
				}
				$before = max( $line['net_before_minor'], $line['net_minor'] );
				$price  = (int) round( $before / $quantity, 0, PHP_ROUND_HALF_UP );

				$article = $articles->appendChild( $doc->createElement( 'artenum' ) );
				$this->add( $doc, $article, 'art_name', $this->text( $line['name'], 'art_name', sprintf( /* translators: %s: order number */ __( 'an item name in order %s', 'bulcommerce' ), $label ), true ) );
				$this->add( $doc, $article, 'art_quant', self::quantity( $quantity ) );
				$this->add( $doc, $article, 'art_price', Money::to_decimal( $price ) );
				$this->add( $doc, $article, 'art_vat_rate', (string) $line['rate_percent'] );
				$this->add( $doc, $article, 'art_vat', Money::to_decimal( $line['vat_minor'] ) );
				$this->add( $doc, $article, 'art_sum', Money::to_decimal( $line['gross_minor'] ) );

				// A discounted line counts at price × quantity; a line without discount at what was charged.
				$total1 += $before > $line['net_minor'] ? max( (int) round( $price * $quantity, 0, PHP_ROUND_HALF_UP ), $line['net_minor'] ) : $line['net_minor'];
				$vat    += $line['vat_minor'];
				$total2 += $line['gross_minor'];
			}
			$discount = $total1 + $vat - $total2;
			if ( $discount < 0 ) {
				// Charged net and VAT do not add up to the charged total on the document.
				$this->errors[] = sprintf( /* translators: %s: order number */ __( 'The amounts of order %s do not reconcile (net + VAT differs from the total).', 'bulcommerce' ), $label );
				$discount = 0;
			}
			$this->add( $doc, $entry, 'ord_total1', Money::to_decimal( $total1 ) );
			$this->add( $doc, $entry, 'ord_disc', Money::to_decimal( $discount ) );
			$this->add( $doc, $entry, 'ord_vat', Money::to_decimal( $vat ) );
			$this->add( $doc, $entry, 'ord_total2', Money::to_decimal( $total2 ) );
			$this->add( $doc, $entry, 'paym', (string) $order['paym'] );
			$this->add( $doc, $entry, 'pos_n', $this->text( (string) ( $order['pos_n'] ?? '' ), 'pos_n', __( 'virtual POS number', 'bulcommerce' ) ) );
			$this->add( $doc, $entry, 'trans_n', $this->text( (string) ( $order['trans_n'] ?? '' ), 'trans_n', sprintf( /* translators: %s: order number */ __( 'the transaction number of order %s', 'bulcommerce' ), $label ) ) );
			$this->add( $doc, $entry, 'proc_id', $this->text( (string) ( $order['proc_id'] ?? '' ), 'proc_id', __( 'payment service provider identifier', 'bulcommerce' ) ) );
			$this->check_payment( $order, $label );

			++$summary['orders'];
			$summary['gross_minor'] += $total2;
			$summary['vat_minor']   += $vat;
		}

		// The number of orders refunded (one order may have several refund entries).
		$this->add( $doc, $root, 'r_ord', (string) count( array_unique( array_map( static fn( $r ) => (string) $r['r_ord_n'], $refunds ) ) ) );
		if ( $refunds ) {
			$returned = $root->appendChild( $doc->createElement( 'rorder' ) );
			foreach ( $refunds as $refund ) {
				$entry = $returned->appendChild( $doc->createElement( 'rorderenum' ) );
				$this->add( $doc, $entry, 'r_ord_n', $this->text( (string) $refund['r_ord_n'], 'r_ord_n', sprintf( /* translators: %s: order number */ __( 'order number %s', 'bulcommerce' ), $refund['r_ord_n'] ) ) );
				$this->add( $doc, $entry, 'r_amount', Money::to_decimal( $refund['r_amount_minor'] ) );
				$this->add( $doc, $entry, 'r_date', $refund['r_date'] );
				$this->add( $doc, $entry, 'r_paym', (string) $refund['r_paym'] );
				++$summary['refunds'];
				$summary['refund_minor'] += $refund['r_amount_minor'];
			}
		}
		$this->add( $doc, $root, 'r_total', Money::to_decimal( $summary['refund_minor'] ) );

		return new AuditResult( $this->errors ? '' : (string) $doc->saveXML(), $this->errors, array_values( array_unique( $this->warnings ) ), $summary );
	}

	private function check_shop( array $shop ): void {
		if ( ! preg_match( '/^\d{9}(\d{4})?$/', (string) $shop['eik'] ) ) {
			$this->errors[] = __( 'Set a valid seller EIK (9 or 13 digits) in the BulCommerce settings.', 'bulcommerce' );
		}
		if ( '' === trim( (string) $shop['e_shop_n'] ) || strlen( (string) $shop['e_shop_n'] ) > 10 ) {
			$this->errors[] = __( 'Set the unique e-shop number issued by the NRA (up to 10 characters, e.g. RF0000000).', 'bulcommerce' );
		} elseif ( ! preg_match( '/^[A-Z]{2}\d{7}$/', (string) $shop['e_shop_n'] ) ) {
			// The NRA issues it as two letters and seven digits. A shop that left someone else's number in,
			// or typed something of its own, learns of it only when the file comes back refused - and by then
			// the month is over. Say it here instead, as a warning: the form is theirs to confirm, not ours.
			$this->warnings[] = sprintf(
				/* translators: %s: the e-shop number as it is set */
				__( 'The e-shop number "%s" is not in the form the NRA issues (two letters and seven digits, e.g. RF0000000). Check it against your Annex 33 before you submit: a number that does not match is refused.', 'bulcommerce' ),
				(string) $shop['e_shop_n']
			);
		}
		if ( '' === trim( (string) $shop['domain_name'] ) ) {
			$this->errors[] = __( 'Set the web address of the e-shop.', 'bulcommerce' );
		}
		if ( ! in_array( (int) $shop['e_shop_type'], array( 1, 2 ), true ) ) {
			$this->errors[] = __( 'Choose whether the shop uses its own domain or an online platform.', 'bulcommerce' );
		}
		if ( $shop['month'] < 1 || $shop['month'] > 12 || $shop['year'] < 2020 ) {
			$this->errors[] = __( 'Choose a month from January 2020 onwards.', 'bulcommerce' );
		}
	}

	/** Fields the regulation makes mandatory for the payment type. */
	private function check_payment( array $order, string $label ): void {
		$paym = (int) $order['paym'];
		if ( ! in_array( $paym, array( 1, 2, 3, 4, 5, 6 ), true ) ) {
			$this->errors[] = sprintf( /* translators: %s: order number */ __( 'Order %s has no valid payment type for the NRA.', 'bulcommerce' ), $label );
			return;
		}
		if ( 2 === $paym && '' === trim( (string) ( $order['trans_n'] ?? '' ) ) ) {
			$this->errors[] = sprintf( /* translators: %s: order number */ __( 'Order %s was paid through a virtual POS but has no transaction reference; the NRA requires one.', 'bulcommerce' ), $label );
		}
		if ( 2 === $paym && '' === trim( (string) ( $order['pos_n'] ?? '' ) ) ) {
			$this->warnings[] = __( 'A virtual POS payment has no POS number; it is required when the POS is linked directly to your own account.', 'bulcommerce' );
		}
		if ( 4 === $paym && '' === trim( (string) ( $order['proc_id'] ?? '' ) ) ) {
			$this->errors[] = __( 'Payments through a payment service provider need the provider identifier (EIK or VAT number and name) in the payment method settings.', 'bulcommerce' );
		}
	}

	/**
	 * Text for a windows-1251 file within the schema's length: characters that
	 * windows-1251 cannot hold are replaced, and anything shortened is reported.
	 */
	private function text( string $value, string $field, string $what, bool $required = false ): string {
		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			$value            = mb_scrub( $value, 'UTF-8' );
			$this->warnings[] = sprintf( /* translators: %s: which field */ __( 'Invalid characters were removed from %s.', 'bulcommerce' ), $what );
		}
		$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		$value = trim( (string) preg_replace( '/\s+/u', ' ', $value ) );

		$clean = '';
		$lost  = false;
		foreach ( preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $char ) {
			$encoded = mb_convert_encoding( $char, 'Windows-1251', 'UTF-8' );
			if ( '?' === $encoded && '?' !== $char ) {
				$latin = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'ASCII//TRANSLIT', $char ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$clean .= ( is_string( $latin ) && '' !== $latin && '?' !== $latin ) ? $latin : '';
				$lost   = true;
				continue;
			}
			$clean .= $char;
		}
		$clean = trim( (string) preg_replace( '/\s+/u', ' ', $clean ) );
		if ( $lost ) {
			$this->warnings[] = sprintf( /* translators: %s: which field */ __( 'Characters that the NRA file encoding (windows-1251) cannot hold were removed from %s.', 'bulcommerce' ), $what );
		}
		$max = self::MAX[ $field ] ?? null;
		if ( null !== $max && mb_strlen( $clean ) > $max ) {
			$this->warnings[] = sprintf( /* translators: 1: which field, 2: limit */ __( 'The text of %1$s was shortened to the NRA limit of %2$d characters.', 'bulcommerce' ), $what, $max );
			$clean = mb_substr( $clean, 0, $max );
		}
		if ( $required && '' === $clean ) {
			$this->warnings[] = sprintf( /* translators: %s: which field */ __( '%s was empty after cleaning and is reported as "-".', 'bulcommerce' ), $what );
			$clean = '-';
		}
		return $clean;
	}

	/** Document numbers are 10 digits (чл. 52о, ал. 1, т. 1). */
	public static function doc_number( int $number ): string {
		return str_pad( (string) $number, 10, '0', STR_PAD_LEFT );
	}

	private function add( \DOMDocument $doc, \DOMNode $parent, string $name, string $value ): void {
		$element = $doc->createElement( $name );
		if ( '' !== $value ) {
			$element->appendChild( $doc->createTextNode( $value ) );
		}
		$parent->appendChild( $element );
	}

	private static function quantity( float $quantity ): string {
		return number_format( $quantity, 2, '.', '' );
	}
}
