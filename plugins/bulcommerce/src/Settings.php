<?php
/**
 * Typed access to the plugin's single settings option.
 *
 * @package BulCommerce
 */

namespace BulCommerce;

use BulCommerce\Vat\Rate;

final class Settings {

	public const OPTION = 'bulcom_settings';

	public const INDIVIDUALS_NONE    = 'none';
	public const INDIVIDUALS_RECEIPT = 'receipt';
	public const INDIVIDUALS_INVOICE = 'invoice';

	/** What the non-fiscal sales document is called: the two names the same document goes by in practice. */
	public const SALES_TITLE_RECEIPT    = 'receipt';
	public const SALES_TITLE_GOODS_NOTE = 'goods_note';

	public const VIES_OUTAGE_ACCEPT = 'accept';
	public const VIES_OUTAGE_BLOCK  = 'block';

	/** Settings stored as "yes" / "no" checkboxes. */
	public const CHECKBOXES = array( 'documents', 'seller_vat_registered', 'issue_confirmation', 'credit_note_on_cancel', 'shared_invoice_series', 'customer_proforma', 'mol_required', 'vat_number_required', 'email_document_links', 'email_attach_pdf', 'foreign_currency_invoices', 'cart_drawer', 'checkout_form', 'no_address_undelivered', 'hide_cart_shipping', 'approx_courier_fee', 'delivery_note', 'delivery_popup', 'delivery_tabs', 'delivery_logos', 'delivery_shadow', 'office_colors', 'office_near', 'amount_in_words', 'document_subtotals', 'hide_free_shipping_lines', 'vies_check', 'n18_documents', 'nra_audit', 'microinvest_export', 'hide_wc_company', 'eu_vat_regime', 'demo_documents', 'delete_data_on_uninstall' );

	public static function defaults(): array {
		// The defaults are constant literals (no translations), so build the ~90-key array once per
		// request: get()/yes()/all() are called dozens of times and this is the dominant cost there.
		static $defaults = null;
		return $defaults ??= array(
			'seller_name'             => '',
			'seller_eik'              => '',
			'seller_vat_registered'   => 'yes',
			'seller_vat_number'       => '',
			'seller_city'             => '',
			'seller_address'          => '',
			'seller_mol'              => '',
			'seller_iban'             => '',
			'seller_bank'             => '',
			'seller_phone'            => '',
			'seller_email'            => '',
			'document_author'         => '',
			'default_vat_rate'        => '20',
			'shipping_vat_rate'       => '20',
			'fee_vat_rate'            => '20',
			// The master switch for the whole documents side. Off, nothing is issued, nothing is shown to
			// the buyer and the checkout stops asking for company details — what was issued before stays.
			'documents'               => 'yes',
			'issue_on_status'         => 'completed',
			// When the sales document is issued: "invoice" = when the invoice is (issue_on_status).
			'receipt_on_status'       => 'invoice',
			// An e-shop documents every sale (Ordinance N-18): buyers without an invoice get a sales document.
			'individuals_document'    => self::INDIVIDUALS_RECEIPT,
			// The sales document's own name. The title is frozen on every document as it is issued, so a
			// change here renames only documents issued from now on.
			'sales_document_title'    => self::SALES_TITLE_RECEIPT,
			'issue_confirmation'      => 'no',
			'credit_note_on_cancel'   => 'yes',
			'shared_invoice_series'   => 'yes',
			'customer_proforma'       => 'no',
			// Who may open a customer document link: 'key' the order key alone (default), 'owner' a
			// logged-in order owner (guests still by key), 'off' nobody but the shop admin.
			'customer_documents'      => 'key',
			'mol_required'            => 'no',
			'vat_number_required'     => 'no',
			'hide_wc_company'         => 'yes',
			'vies_on_outage'          => self::VIES_OUTAGE_ACCEPT,
			'email_document_links'    => 'yes',
			'email_attach_pdf'        => 'no',
			'foreign_currency_invoices' => 'no',
			'document_logo'           => '',
			'payment_due_days'        => '',
			'document_id_code'        => '',
			'document_footer'         => '',
			'amount_in_words'         => 'no',
			// An explicit "goods, then delivery" breakdown above the amount to pay. Off by default: an
			// issued document's layout is not changed under a shop by an update.
			'document_subtotals'      => 'no',
			'hide_free_shipping_lines' => 'no',
			'n18_documents'           => 'no',
			// Trying the shop out: documents are drawn but never issued, so no number is spent. Off by
			// default, and a shop that leaves it on is warned on every admin page (see DemoMode).
			'demo_documents'          => 'no',
			'nra_audit'               => 'yes',
			'microinvest_export'      => 'yes',
			'vies_check'              => 'yes',
			// Companies from other EU countries: reverse charge for services, intra-Community supply for goods.
			'eu_vat_regime'           => 'no',
			'digital_tax_classes'     => '',
			// Rates beyond 20 / 9 / 0, so a rate the state introduces can be used the day it does,
			// without waiting for a version of this plugin that knows about it.
			'extra_vat_rates'         => '',
			'digital_place'           => 'seller',
			'non_vat_basis'           => 'чл. 113, ал. 9 от ЗДДС',
			'zero_rate_basis'         => '',
			'checkout_layout'         => 'standard',
			// Off, so a shop that has always asked for an address goes on asking for one.
			'no_address_undelivered'  => 'no',
			'cart_drawer'             => 'no',
			'checkout_form'           => 'no',
			'hide_cart_shipping'      => 'no',
			'approx_courier_fee'      => 'no',
			'delivery_note'           => 'yes',
			'delivery_note_text'      => '',
			'delivery_popup'          => 'no',
			'delivery_pending_color'  => '#6b7280',
			'delivery_time_color'     => '#15803d',
			'delivery_style'          => 'cards',
			'delivery_tabs'           => 'no',
			'delivery_accent'         => '#2563eb',
			'delivery_surface'        => '#ffffff',
			'delivery_border'         => '#e3e6ec',
			'delivery_radius'         => 'medium',
			'delivery_density'        => 'medium',
			'delivery_logos'          => 'no',
			'delivery_shadow'         => 'no',
			'office_colors'           => 'no',
			'office_near'             => 'yes',
			'office_surface'          => '#ffffff',
			'office_border'           => '#e3e6ec',
			'office_accent'           => '#2563eb',
			'checkout_css'            => '',
			'plugin_language'         => '',
			// Deleting the plugin keeps the shop's configuration unless this is switched on, so an
			// accidental delete never throws away company details, courier credentials and prices.
			'delete_data_on_uninstall' => 'no',
		);
	}

	public static function all(): array {
		// Memoised per request: get()/yes()/all() are called dozens of times on the checkout, and the
		// array_merge of ~90 keys each time is the dominant cost. The memo is dropped when the option
		// changes within the same request (an admin save, a migration, a reset that deletes it) and when
		// WordPress switches to another blog on multisite, so a later read always sees the live value.
		static $all = null, $hooked = false;
		if ( ! $hooked && function_exists( 'add_action' ) ) {
			$hooked = true;
			$flush  = static function () use ( &$all ) {
				$all = null;
			};
			add_action( 'update_option_' . self::OPTION, $flush );
			add_action( 'add_option_' . self::OPTION, $flush );
			add_action( 'delete_option_' . self::OPTION, $flush );
			add_action( 'switch_blog', $flush );
		}
		if ( null === $all ) {
			$stored = get_option( self::OPTION, array() );
			$all    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $all;
	}

	/**
	 * The language the merchant made the plugin speak, or '' for "as the site speaks".
	 *
	 * It lives here rather than on the admin screen that sets it, because the boot sequence asks for it
	 * on every single request - and asking the admin screen meant loading that screen's whole class on
	 * the shop's front page to read one setting.
	 */
	public static function language(): string {
		$lang = self::get( 'plugin_language' );
		return in_array( $lang, array( 'bg_BG', 'en_US' ), true ) ? $lang : '';
	}

	public static function get( string $key ): string {
		return (string) ( self::all()[ $key ] ?? '' );
	}

	/**
	 * Part of the plugin's cache keys. "Clear cache" moves it on, which also works where
	 * transients live in a persistent object cache and cannot be listed.
	 */
	public static function cache_version(): string {
		return function_exists( 'get_option' ) ? (string) (int) get_option( 'bulcom_cache_version', 1 ) : '1';
	}

	public static function bump_cache_version(): void {
		update_option( 'bulcom_cache_version', (int) get_option( 'bulcom_cache_version', 1 ) + 1, true );
	}

	/**
	 * A posted checkbox (or stored flag) is on. Only real "on" values count, so running a
	 * sanitizer twice – as WordPress does when an option is first added – keeps "no" as no.
	 *
	 * @param mixed $value
	 */
	public static function ticked( $value ): bool {
		return true === $value || 1 === $value || ( is_string( $value ) && in_array( strtolower( trim( $value ) ), array( 'yes', '1', 'on', 'true' ), true ) );
	}

	public static function yes( string $key ): bool {
		return 'yes' === self::get( $key );
	}

	/**
	 * Whether this shop issues documents at all. Off, the plugin issues none — automatically or by
	 * hand — shows the buyer none, and does not ask at the checkout who the invoice is for. Documents
	 * issued while it was on are kept and stay open: the law requires them, and a setting does not.
	 */
	public static function documents_enabled(): bool {
		return self::yes( 'documents' );
	}

	public static function vat_registered(): bool {
		return self::yes( 'seller_vat_registered' );
	}

	/** Shipping rate choice: the delivery takes the VAT rate of the goods it delivers. */
	public const RATE_OF_GOODS = 'goods';

	/** Configured rate in basis points; 0 when the seller is not VAT-registered. */
	public static function rate_bp( string $key ): int {
		if ( ! self::vat_registered() ) {
			return 0;
		}
		try {
			return Rate::from_percent( self::get( $key ) );
		} catch ( \InvalidArgumentException $e ) {
			// A corrupt stored rate must not silently become 20% on issued documents without a trace.
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning(
					sprintf( 'BulCommerce: VAT rate "%s" is invalid (%s); falling back to the standard rate.', $key, $e->getMessage() ),
					array( 'source' => 'bulcommerce' )
				);
			}
			return Rate::STANDARD;
		}
	}

	/**
	 * Rates offered in selects, percent => label. The keys read as numbers: PHP stores a numeric
	 * string key as an int, so compare them as strings only after casting (see SettingsPage::sanitize).
	 *
	 * The three the country has had for years, plus whatever the shop added itself. A rate is a
	 * political decision and it does change; a shop that has to wait for a new version of this plugin
	 * before it can issue a correct document is a shop we have let down.
	 *
	 * @param string|null $extra the stored list to read instead of the saved one (while sanitising a save)
	 * @return array<int,string>
	 */
	public static function rate_choices( ?string $extra = null ): array {
		$out = array( '20' => '20%', '9' => '9%', '0' => '0%' );
		foreach ( self::clean_rates( $extra ?? (string) self::get( 'extra_vat_rates' ) ) as $percent ) {
			$out[ $percent ] = $percent . '%';
		}
		// Highest first, the way the three above read, whatever order they were typed in.
		uksort( $out, static fn( $a, $b ) => (float) $b <=> (float) $a );
		return $out;
	}

	/**
	 * A typed list of rates ("22", "5, 22", one per line) as the percents it holds, in the spelling the
	 * selects store them under. Anything that is not a rate between 0 and 100 is dropped, and so is a
	 * rate the three built-in ones already cover.
	 *
	 * @return array<int,string>
	 */
	public static function clean_rates( string $typed ): array {
		$out = array();
		foreach ( preg_split( '/[\r\n,;]+/', $typed ) ?: array() as $line ) {
			// No decimal comma here: the comma is what separates one rate from the next, so a rate with
			// a fraction is typed with a point ("8.5"), and "8,5" is two rates, which is what it looks like.
			$line = trim( (string) $line, " \t\n\r\0\x0B%" );
			if ( '' === $line || ! is_numeric( $line ) ) {
				continue;
			}
			try {
				$bp = Rate::from_percent( $line );
			} catch ( \InvalidArgumentException ) {
				continue; // out of range; the screen says so when it saves
			}
			$label = Rate::label( $bp );
			if ( ! in_array( $label, array( '20', '9', '0' ), true ) ) {
				$out[ $label ] = $label;
			}
		}
		return array_values( $out );
	}
}
