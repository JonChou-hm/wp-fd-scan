<?php
/**
 * BulCommerce → Add-ons: the plugin's optional features switched on or off in
 * one place, each with a link to its settings. A feature that cannot work
 * without settings (the accountant's e-mail, the fiscal printer, the risk
 * check key) opens its settings instead of switching on half-configured.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Accounting\AccountantDigest;
use BulCommerce\Accounting\ArchivePage;
use BulCommerce\Accounting\MicroinvestPage;
use BulCommerce\Fiscal\FiscalSettings;
use BulCommerce\Guard\Guard;
use BulCommerce\Guard\GuardSettings;
use BulCommerce\Risk\RiskCheck;
use BulCommerce\Checkout\CartDrawerSettings;
use BulCommerce\Checkout\CartSuggestions;
use BulCommerce\Checkout\CheckoutForm;
use BulCommerce\Checkout\MinimumOrder;
use BulCommerce\Settings;
use BulCommerce\Shipping\Checkout\Abroad;
use BulCommerce\Shipping\Checkout\CodRules;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Stripe\Admin\StripeSettingsPage;
use BulCommerce\Stripe\StripeSettings;
use BulCommerce\Support\Links;

final class AddonsPage {

	public const SLUG = 'bulcom-addons';

	/** One add-on's own settings screen (?addon=…). */
	public const SETTINGS_SLUG = 'bulcom-addon';

	/** Add-ons whose settings are on their own screen here, and how each is drawn. */
	private const OWN_SETTINGS = array( 'demo_mode', 'min_order', 'abroad', 'cod_rules', 'risk', 'guard', 'cart_drawer', 'checkout_form', 'delivery_date', 'backup', 'tracking', 'tracking_mail', 'withdrawal', 'law' );

	public static function settings_url( string $key ): string {
		return AdminApp::url( self::SETTINGS_SLUG, array( 'addon' => $key ) );
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_bulcom_addon_toggle', array( $this, 'toggle' ) );
		add_action( 'admin_post_bulcom_abroad_save', array( $this, 'save_abroad' ) );
		add_action( 'admin_post_bulcom_cod_rules_save', array( $this, 'save_cod_rules' ) );
		add_action( 'admin_post_bulcom_min_order_save', array( $this, 'save_min_order' ) );
		add_action( 'admin_post_bulcom_demo_save', array( $this, 'save_demo_mode' ) );
		add_action( 'admin_post_bulcom_demo_clear', array( $this, 'clear_test_documents' ) );
		add_action( 'admin_post_bulcom_tracking_save', array( $this, 'save_tracking' ) );
		add_action( 'admin_post_bulcom_tracking_mail_save', array( $this, 'save_tracking_mail' ) );
		add_action( 'admin_post_bulcom_withdrawal_save', array( $this, 'save_withdrawal' ) );
		add_action( 'admin_post_bulcom_cart_drawer_save', array( $this, 'save_cart_drawer' ) );
		add_action( 'admin_post_bulcom_checkout_form_save', array( $this, 'save_checkout_form' ) );
		add_action( 'admin_post_bulcom_delivery_date_save', array( $this, 'save_delivery_date' ) );
	}

	public function save_delivery_date(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_delivery_date_save' );
		$posted = isset( $_POST['matrix'] ) && is_array( $_POST['matrix'] ) ? $_POST['matrix'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the keys (checkbox names) are read below, each through sanitize_key.
		$matrix = array();
		foreach ( \BulCommerce\Shipping\Checkout\DeliveryDateDisplay::PLACES as $place ) {
			$row              = isset( $posted[ $place ] ) && is_array( $posted[ $place ] ) ? array_map( 'sanitize_key', array_keys( $posted[ $place ] ) ) : array();
			$matrix[ $place ] = array_fill_keys( $row, true );
		}
		\BulCommerce\Shipping\Checkout\DeliveryDateDisplay::save( array( 'enabled' => ! empty( $_POST['enabled'] ), 'matrix' => $matrix ) );
		AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		wp_safe_redirect( self::settings_url( 'delivery_date' ) );
		exit;
	}

	/** admin-post: the tracking page's own switch. */
	public function save_tracking(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_tracking_save' );
		\BulCommerce\Shipping\Tracking\TrackingPage::set_lookup( ! empty( $_POST['lookup'] ) );
		AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		wp_safe_redirect( self::settings_url( 'tracking' ) );
		exit;
	}

	/** admin-post: the words of the tracking e-mail, when it goes out and whether it goes out at all. */
	public function save_tracking_mail(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_tracking_mail_save' );
		// Read as the form shaped it; every value is checked in sanitize() before it is stored.
		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- every field is sanitised in TrackingMail::sanitize(), which keeps only the ones it knows.
		update_option( \BulCommerce\Shipping\Tracking\TrackingMail::OPTION, \BulCommerce\Shipping\Tracking\TrackingMail::sanitize( (array) $posted ) );
		AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		wp_safe_redirect( self::settings_url( 'tracking_mail' ) );
		exit;
	}

	/** admin-post: the withdrawal page's own switch, the withdrawal period and which statuses count as delivered. */
	public function save_withdrawal(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_withdrawal_save' );
		$statuses = isset( $_POST['statuses'] ) && is_array( $_POST['statuses'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['statuses'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- unslashed above, each value then sanitised.
		$days = isset( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 14;
		\BulCommerce\Orders\Withdrawal\WithdrawalPage::save(
			$days,
			$statuses
		);
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read as a box: present or not.
		\BulCommerce\Orders\Withdrawal\WithdrawalPage::set_footer_link( ! empty( $_POST['footer_link'] ) );
		AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		wp_safe_redirect( self::settings_url( 'withdrawal' ) );
		exit;
	}

	/**
	 * Clear the documents issued while the shop was testing, and open the numbering again.
	 *
	 * Every guard is checked here as well as on the screen: a form can be sent from anywhere, and
	 * this is the one place in the plugin that deletes an issued document.
	 */
	public function clear_test_documents(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_demo_clear' );
		$typed = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['confirm'] ?? '' ) ) ) );
		$back  = self::settings_url( 'demo_mode' );
		if ( 0 !== strcasecmp( $typed, \BulCommerce\Documents\TestDocumentsReset::confirmation_word() ) ) {
			/* translators: %s: the word to type, e.g. DELETE */
			AdminApp::notice( 'error', sprintf( __( 'Nothing was deleted: type %s in the box to confirm.', 'bulcommerce' ), \BulCommerce\Documents\TestDocumentsReset::confirmation_word() ) );
			wp_safe_redirect( $back );
			exit;
		}
		$blockers = \BulCommerce\Documents\TestDocumentsReset::blockers();
		if ( $blockers ) {
			AdminApp::notice( 'error', implode( ' ', $blockers ) );
			wp_safe_redirect( $back );
			exit;
		}
		$count = \BulCommerce\Documents\TestDocumentsReset::clear();
		AdminApp::notice(
			$count >= 0 ? 'success' : 'error',
			$count >= 0
				/* translators: %d: number of documents */
				? sprintf( __( '%d test documents were deleted and the numbering is open again. Set where each series starts before the first real document.', 'bulcommerce' ), $count )
				: __( 'Nothing was deleted.', 'bulcommerce' )
		);
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The demo-mode screen's own switch.
	 *
	 * It is the one place demo mode is set, so it says plainly what it just did: a shop that leaves
	 * this screen with the switch on is taking orders and documenting none of them.
	 */
	public function save_demo_mode(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_demo_save' );
		$on = ! empty( $_POST['demo'] );
		CheckoutTemplatesPage::save_settings( array( \BulCommerce\Documents\DemoMode::SETTING => $on ? 'yes' : '' ) );
		// Leaving demo mode is the last moment a series can still be started where the shop wants it:
		// the next real document locks it. So the answer here is not just "off", it is "off, and this
		// is the thing you can no longer change afterwards".
		$open = $on ? array() : self::open_series();
		AdminApp::notice(
			$on ? 'warning' : 'success',
			$on
				? __( 'Demo mode is on. Nothing is issued and no number is taken until you switch it off.', 'bulcommerce' )
				: ( $open
					? __( 'Demo mode is off. Documents are issued and numbered as usual from now on. Before the first real one, set where the numbering starts - after it is issued the series can no longer be renumbered.', 'bulcommerce' )
					: __( 'Demo mode is off. Documents are issued and numbered as usual from now on.', 'bulcommerce' ) )
		);
		wp_safe_redirect( self::settings_url( 'demo_mode' ) );
		exit;
	}

	public function save_min_order(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_min_order_save' );
		$amount  = sanitize_text_field( wp_unslash( (string) ( $_POST['amount'] ?? '' ) ) );
		$message = sanitize_textarea_field( wp_unslash( (string) ( $_POST['message'] ?? '' ) ) );
		// The colour input always carries some hex value (a browser's own picker cannot be left blank),
		// so whether it counts at all is its own checkbox — unticked, the bar keeps following whichever
		// skin draws it instead of being pinned to a leftover colour from a box nobody meant to set.
		$color   = ! empty( $_POST['use_color'] ) ? sanitize_text_field( wp_unslash( (string) ( $_POST['color'] ?? '' ) ) ) : '';
		$enabled = ! empty( $_POST['enabled'] );
		MinimumOrder::save( $enabled, $amount, $message, $color );
		if ( $enabled && ! MinimumOrder::enabled() ) {
			AdminApp::notice( 'error', __( 'Enter the minimum order amount, e.g. 10.', 'bulcommerce' ) );
		} else {
			AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		}
		wp_safe_redirect( self::settings_url( 'min_order' ) );
		exit;
	}

	public function save_checkout_form(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_checkout_form_save' );
		$input = array(
			'order'  => isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only known field keys are kept in CheckoutForm::save().
			'fields' => isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in CheckoutForm::save().
		);
		CheckoutForm::save( $input );
		CheckoutTemplatesPage::save_settings( array( 'checkout_form' => empty( $_POST['enabled'] ) ? '' : 'yes' ) );
		AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		wp_safe_redirect( self::settings_url( 'checkout_form' ) );
		exit;
	}

	public function save_cart_drawer(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_cart_drawer_save' );
		$input = isset( $_POST['drawer'] ) && is_array( $_POST['drawer'] ) ? wp_unslash( $_POST['drawer'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in CartDrawerSettings::sanitize().
		CartDrawerSettings::save( $input );
		CheckoutTemplatesPage::save_settings( array( 'cart_drawer' => empty( $_POST['enabled'] ) ? '' : 'yes' ) );
		AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		wp_safe_redirect( self::settings_url( 'cart_drawer' ) );
		exit;
	}

	public function save_abroad(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_abroad_save' );
		$countries = array_filter( (array) wp_unslash( $_POST['countries'] ?? array() ), 'is_string' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Abroad::save keeps two-letter codes only.
		$enabled   = ! empty( $_POST['enabled'] );
		// Countries no switched-on courier delivers to now were not in the form: they stay chosen.
		$countries = array_merge( $countries, array_diff( Abroad::settings()['countries'], array_keys( Abroad::available() ) ) );
		Abroad::save( $enabled, $countries );
		if ( $enabled && ! Abroad::countries() ) {
			AdminApp::notice( 'error', __( 'Choose at least one country to sell to.', 'bulcommerce' ) );
		} else {
			AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		}
		wp_safe_redirect( self::settings_url( 'abroad' ) );
		exit;
	}

	public function save_cod_rules(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_cod_rules_save' );
		$rules   = (array) wp_unslash( $_POST['rules'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CodRules::save keeps known couriers and kinds only.
		$enabled = ! empty( $_POST['enabled'] );
		// Couriers switched off now were not in the form: their rules stay.
		$rules = array_diff_key( CodRules::settings()['rules'], CourierProfiles::enabled() ) + array_intersect_key( $rules, CourierProfiles::enabled() );
		CodRules::save( $enabled, $rules );
		if ( $enabled && ! CodRules::settings()['rules'] ) {
			AdminApp::notice( 'error', __( 'Choose at least one courier delivery without cash on delivery.', 'bulcommerce' ) );
		} else {
			AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		}
		wp_safe_redirect( self::settings_url( 'cod_rules' ) );
		exit;
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Add-ons', 'bulcommerce' ), __( 'Add-ons', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
		add_submenu_page( AdminApp::PARENT, __( 'Add-on settings', 'bulcommerce' ), __( 'Add-on settings', 'bulcommerce' ), AdminApp::CAPABILITY, self::SETTINGS_SLUG, array( $this, 'render_settings' ) );
	}

	/**
	 * @return array<string,array{title:string,items:array<string,array{glyph:string,title:string,desc:string,on:?bool,partial?:bool,settings:string,tag?:string}>}>
	 */
	public static function groups(): array {
		$fiscal     = FiscalSettings::all();
		$accountant = AccountantDigest::settings();
		$pdf        = Settings::yes( 'email_attach_pdf' );
		$proforma   = Settings::yes( 'customer_proforma' );
		$currencies = Settings::yes( 'foreign_currency_invoices' );
		$documents  = array( $pdf, $proforma, $currencies );
		$copies     = 'yes' === $accountant['copy_invoice'] || 'yes' === $accountant['copy_credit_note'];
		$monthly    = 'yes' === $accountant['enabled'];
		$locked     = ! \BulCommerce\Account\FreeLicense::has_network_key();
		$groups     = array(
			'network'   => array(
				'title' => __( 'BulCommerce solutions', 'bulcommerce' ),
				'note'  => __( 'Free services and tools from BulCommerce. The ones that run on our network need your free account, connected once; demo mode needs nothing.', 'bulcommerce' ),
				'items' => array(
					// No account and no network: it is a switch inside the plugin, and it is here because this
					// is the page a shop reads before it starts, which is exactly when demo mode is wanted.
					'demo_mode' => array( 'glyph' => 'doc', 'title' => __( 'BulCommerce demo mode', 'bulcommerce' ), 'tag' => __( 'Free', 'bulcommerce' ), 'desc' => __( 'Try the shop out without spending a document number: test orders get no invoice, sales document or credit note, nothing is numbered and the numbering stays open for the first real sale. You can still see what each document would look like, marked as a demo. Switch it off before you go live.', 'bulcommerce' ), 'on' => \BulCommerce\Documents\DemoMode::on(), 'settings' => self::settings_url( 'demo_mode' ) ),
					'guard'  => array( 'glyph' => 'shield', 'title' => __( 'BulCommerce Guard', 'bulcommerce' ), 'tag' => __( 'Free', 'bulcommerce' ), 'desc' => __( 'Flags risky cash-on-delivery customers using BulCommerce\'s shared risk network plus nepostop.com coverage through our key - free, no key of your own to enter.', 'bulcommerce' ), 'on' => Guard::enabled(), 'settings' => self::settings_url( 'guard' ), 'locked' => $locked ),
					'backup' => array( 'glyph' => 'download', 'title' => __( 'Settings backup', 'bulcommerce' ), 'tag' => __( 'Free', 'bulcommerce' ), 'desc' => __( 'A restorable copy of the plugin settings, every courier\'s credentials and options, and the delivery methods in your shipping zones, kept on the BulCommerce server (up to 3).', 'bulcommerce' ), 'on' => null, 'settings' => self::settings_url( 'backup' ), 'locked' => $locked ),
				),
			),
			'checkout'  => array(
				'title' => __( 'Checkout and cart', 'bulcommerce' ),
				'items' => array(
					'checkout_form'  => array( 'glyph' => 'list', 'title' => __( 'Checkout form', 'bulcommerce' ), 'desc' => __( 'Reorder, rename, show or hide the checkout fields and choose which must be filled - for billing and for delivery. Drag to reorder, the eye hides, the star makes it required. Switch it off to use WooCommerce\'s own fields.', 'bulcommerce' ), 'on' => CheckoutForm::enabled(), 'settings' => self::settings_url( 'checkout_form' ) ),
					'delivery_look'  => array( 'glyph' => 'grid', 'title' => __( 'How delivery looks at the checkout', 'bulcommerce' ), 'desc' => __( 'Cards, tiles or rows with courier logos instead of WooCommerce\'s plain list, on the classic and the block checkout. Pick a template, then fine-tune its colours and logos.', 'bulcommerce' ), 'on' => \BulCommerce\Shipping\Checkout\DeliveryDisplay::styled(), 'settings' => AdminApp::url( CheckoutTemplatesPage::SLUG ) ),
					// Its own card, and not folded into the one above: a merchant looks for it by its name. The
					// two sit side by side and each opens the part of that screen it is about.
					'compact'        => array( 'glyph' => 'layout', 'title' => __( 'Compact checkout', 'bulcommerce' ), 'desc' => __( 'With a courier delivery to an office or a locker, and with pickup from your shop, the courier locality and office replace the address fields - the order address is taken from that choice. Name, phone and e-mail are always asked for.', 'bulcommerce' ), 'on' => \BulCommerce\Shipping\Checkout\CompactLayout::enabled(), 'settings' => AdminApp::url( CheckoutTemplatesPage::SLUG, array( 'kind' => 'checkout', 'template' => 'compact' ) ) ),
					'delivery_date'  => array( 'glyph' => 'clock', 'title' => __( 'Expected delivery date', 'bulcommerce' ), 'desc' => __( 'Show the courier\'s expected delivery date after the order - on the order-received page, in the account, in the customer e-mails and on the order screen - each place on or off per courier. Only couriers whose API gives a date (Econt, Speedy) can show one.', 'bulcommerce' ), 'on' => \BulCommerce\Shipping\Checkout\DeliveryDateDisplay::enabled(), 'settings' => self::settings_url( 'delivery_date' ) ),
					'cart_drawer'    => array( 'glyph' => 'cart', 'title' => __( 'Side cart', 'bulcommerce' ), 'desc' => __( 'A panel with the cart opens when a product is added; the buyer changes quantities there and goes on to your own checkout page. Buttons, colours, texts and the products offered under the cart are yours to set.', 'bulcommerce' ), 'on' => Settings::yes( 'cart_drawer' ), 'settings' => self::settings_url( 'cart_drawer' ) ),
					'store_pickup'   => array( 'glyph' => 'store', 'title' => __( 'Own carrier (pickup from the shop)', 'bulcommerce' ), 'desc' => __( 'The buyer collects the order from your shop, or you deliver to their address yourself - no courier. One shop free; several towns and shops with BulCommerce Pro.', 'bulcommerce' ), 'on' => \BulCommerce\Shipping\StorePickup\StorePickup::enabled(), 'settings' => \BulCommerce\Shipping\StorePickup\StorePickup::url() ),
					'tracking_mail'  => array( 'glyph' => 'mail', 'title' => __( 'Tracking e-mail to the buyer', 'bulcommerce' ), 'desc' => __( 'A letter of its own the moment the parcel is handed over: the courier, the waybill number and a button that follows the parcel. Until now the number travelled only inside the order e-mails the shop happens to send. You write the words; it is sent once per parcel.', 'bulcommerce' ), 'on' => \BulCommerce\Shipping\Tracking\TrackingMail::enabled(), 'settings' => self::settings_url( 'tracking_mail' ) ),
					'tracking'       => array( 'glyph' => 'truck', 'title' => __( 'Shipment tracking page', 'bulcommerce' ), 'desc' => __( 'A page of your own where the buyer follows the parcel: the stage it is at, everything the courier has said, where it is going and what is in it. Opened from the order, so a guest can follow their parcel too.', 'bulcommerce' ), 'on' => \BulCommerce\Shipping\Tracking\TrackingPage::enabled(), 'settings' => self::settings_url( 'tracking' ) ),
					'withdrawal'     => array( 'glyph' => 'swap', 'title' => __( 'Right of withdrawal', 'bulcommerce' ), 'desc' => __( 'A page of your own where a buyer withdraws from an order within the legal period - found by order number and e-mail, no account needed, confirmed in a second step. Recorded as a note and a timestamp on the order, with an e-mail to the buyer and to you.', 'bulcommerce' ), 'on' => \BulCommerce\Orders\Withdrawal\WithdrawalPage::enabled(), 'settings' => self::settings_url( 'withdrawal' ) ),
					'min_order'      => array( 'glyph' => 'cash', 'title' => __( 'Minimum order', 'bulcommerce' ), 'desc' => __( 'Orders below the amount you set cannot be placed; the cart says how much is missing.', 'bulcommerce' ), 'on' => MinimumOrder::enabled(), 'settings' => self::settings_url( 'min_order' ) ),
					// Only on a shop that has FluentCart: a card for a plugin that is not installed is an
					// advertisement, and this page is for what this shop can switch on today.
					'woocommerce'    => \BulCommerce\Store::has_woo() ? array( 'glyph' => 'cart', 'title' => 'WooCommerce', 'desc' => __( 'The shop this plugin grew up in: the couriers at its checkout, the waybills from its orders, its documents and its cash on delivery. Nothing to switch on here - it works because WooCommerce is installed.', 'bulcommerce' ), 'on' => null, 'settings' => admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) : null,
					'surecart'       => array( 'glyph' => 'cart', 'title' => 'SureCart', 'desc' => __( 'The same couriers, documents and cash on delivery for a shop selling through SureCart. Being built; it will appear here when it is ready.', 'bulcommerce' ), 'on' => null, 'soon' => true, 'settings' => '' ),
					'fluentcart'     => \BulCommerce\Store::has_fluent() ? array( 'glyph' => 'truck', 'title' => __( 'BulCommerce in FluentCart', 'bulcommerce' ), 'desc' => __( 'Everything this plugin does, for a shop selling through FluentCart: your couriers at its checkout with the live price, delivery to an office, to an address or to a parcel locker and the buyer choosing the exact office; the waybill from the order; the cash on delivery of its orders in the same report as the WooCommerce ones, settled the same way; the invoice, the credit note and the NRA audit file, in the same numbering as the WooCommerce side; and, with BulCommerce Pro, card payments through Borica, myPOS or DSK. The same accounts and settings, entered once. Each courier is switched on and priced on its own card in FluentCart, under Shipping.', 'bulcommerce' ), 'on' => \BulCommerce\FluentCart\Module::any_carrier_on(), 'settings' => admin_url( 'admin.php?page=fluent-cart#/settings/shipping' ) ) : null,
					'abroad'         => array( 'glyph' => 'globe', 'title' => __( 'Selling to other countries', 'bulcommerce' ), 'desc' => __( 'The buyer chooses the country at checkout, from Bulgaria and the countries you pick among those your couriers deliver to.', 'bulcommerce' ), 'on' => Abroad::enabled(), 'settings' => self::settings_url( 'abroad' ) ),
					// euShipments is a paid courier too, and gets its own card for the same reason: a merchant looks
					// for a courier by its name, and the "Selling to other countries" card above is about the countries,
					// not about who carries the parcel.
					'eushipments'    => array( 'glyph' => 'globe', 'title' => __( 'euShipments', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'A courier for deliveries outside Bulgaria, used in the same way as the free ones: the buyer\'s address abroad at the checkout, priced live, with the waybill, its label and the tracking made from the order. It delivers to the countries activated on your euShipments account.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					// Sameday is a paid courier: the free core carries none of it, so the card only says it exists
					// and where to read about it. A merchant looks for a courier by its name, so it gets its own card.
					'sameday'        => array( 'glyph' => 'truck', 'title' => __( 'Sameday', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'A further courier, used in the same way as the free ones: delivery to the buyer\'s address or to an easybox parcel locker the buyer picks, priced live at the checkout, with the waybill, its label and the tracking made from the order. Cash on delivery included. Econt, Speedy, BOX NOW and Pigeon Express stay free.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					// And the same for Европът: a Bulgarian courier, and a merchant who has an agreement with
					// one looks for it by name rather than reading what the paid edition contains.
					'evropat'        => array( 'glyph' => 'truck', 'title' => __( 'Европът', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'A further Bulgarian courier, used in the same way as the free ones: delivery to one of its offices or to the buyer\'s address, with the street suggested from the courier\'s own list, priced live at the checkout, with the waybill, its label and the tracking made from the order. Cash on delivery included. It also sends abroad: to the address the buyer enters, or to one of the courier\'s parcel machines in that country, picked at the checkout. Econt, Speedy, BOX NOW and Pigeon Express stay free.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'newsletter'     => array( 'glyph' => 'mail', 'title' => __( 'News by e-mail', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'A tick at the checkout by which the buyer asks to hear about news, offers and new products, so your mailing list grows from the orders you already take. The wording is yours, the box is never ticked beforehand and is never joined to the terms of sale, and every order keeps the consent: when it was given, from where, and the exact words that were read.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'quick_order'    => array( 'glyph' => 'phone', 'title' => __( 'Quick order', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'A button beside "Add to cart" that takes a telephone and places the order there and then - no cart, no checkout, no account. You call back to settle the size, the delivery and the payment.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'bulk_waybills'  => array( 'glyph' => 'truck', 'title' => __( 'Bulk waybills and labels', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'Select many orders and create all their waybills at once, then download the labels as one ZIP to print in a batch - instead of opening each order in turn. In WooCommerce it is a bulk action in the order list; for FluentCart it is a screen of its own, because its order list takes no bulk action from a plugin. The free edition creates waybills one order at a time.', 'bulcommerce' ), 'on' => null, 'settings' => \BulCommerce\Edition::is_pro() ? ( \BulCommerce\Store::has_woo() ? AdminApp::orders_url() : AdminApp::url( 'bulcom-fc-waybills' ) ) : Links::PRODUCT ),
					// One card, because it is one screen. The paid half is named in it rather than given a card of
					// its own: two cards for one screen say the same thing twice, which is what the merge above fixed.
					'transfer'       => array( 'glyph' => 'export', 'title' => __( 'Export and import (CSV)', 'bulcommerce' ), 'desc' => __( 'The product fields BulCommerce needs as a spreadsheet, filled in and sent back, for a shop too large for the bulk screen; and the orders of a period with the courier, the office, the waybill and the cash on delivery, for the accountant and for checking a courier\'s invoice. With BulCommerce Pro: which orders go in the file - by status, courier, payment method, only the ones collected on delivery or only the ones with a waybill - and the same file e-mailed on its own every day, week or month.', 'bulcommerce' ), 'on' => null, 'settings' => DataTransfer::url() ),
					'bulk_products'  => array( 'glyph' => 'box', 'title' => __( 'Bulk product editing', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'The weight, the dimensions and the VAT rate of many products on one screen, with a filter for the ones that have no weight - the products the courier is pricing on a guess. The free edition sets them one product at a time.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'custom_design'  => array( 'glyph' => 'layout', 'title' => __( 'Custom checkout', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'A modern, designed checkout, cart, account page and order-received page in place of the theme\'s own - each placed with its own shortcode and switched on separately on its own tab.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
				),
			),
			'documents' => array(
				'title' => __( 'Documents and reporting', 'bulcommerce' ),
				'items' => array(
					'customer_documents'        => array( 'glyph' => 'doc', 'title' => __( 'Documents: e-mails, proforma and currencies', 'bulcommerce' ), 'desc' => __( 'The invoice or sales document as PDF in the customer\'s order e-mails and credit notes in refund e-mails; for unpaid orders the customer generates a proforma invoice from their account; documents for orders in another currency are issued in euro at the ECB rate.', 'bulcommerce' ), 'on' => in_array( true, $documents, true ), 'partial' => in_array( true, $documents, true ) && in_array( false, $documents, true ), 'settings' => SettingsPage::section_url( 'documents' ) ),
					'external_invoicing'        => array( 'glyph' => 'doc', 'title' => __( 'Invoice in an external system', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'The sales document is still issued for every sale, but no invoice or proforma - your accountant invoices in their own system. The customer\'s invoice request and company details stay on the order, where you can also record the external invoice number and date.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'vouchers'                  => array( 'glyph' => 'ticket', 'title' => __( 'Multi-purpose vouchers', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'For a voucher that can be spent on anything in the shop, whose VAT falls due when it is redeemed and on the whole value of the order: the document is for the full amount and says underneath how much of it the voucher paid and how much was topped up. A voucher that buys one named thing at one rate needs none of this and works here already - its VAT was accounted for when it was sold, so the order is documented for the money charged on top of it.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'doc_access'                => array( 'glyph' => 'shield', 'title' => __( 'Advanced document access', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'Stricter than the plain order-key link: signed links that expire after a set number of days, or account-only access with no public links. Old links can be invalidated at any time.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					// One card for the accountant's month: the four it replaces all opened this one screen and all
					// said the same thing about the same month. The switch is the e-mail, which is what a shop turns
					// on and off; closing, reconciling and the link are done on the screen, so they are named here.
					'accountant'                => array( 'glyph' => 'mail', 'title' => __( 'The month for the accountant', 'bulcommerce' ), 'desc' => __( 'The accountant receives a copy of every invoice and credit note when it is issued, and every month the previous month\'s documents with the NRA audit file. On the same screen, with BulCommerce Pro: the month is reconciled against the orders and what does not add up is named, it is closed once it has been filed so nothing in it can change, and a busy month goes as a signed link that expires instead of an attachment.', 'bulcommerce' ), 'on' => $monthly || $copies, 'partial' => $monthly xor $copies, 'settings' => AdminApp::url( ArchivePage::SLUG ) ),
					'eu_vat'                    => array( 'glyph' => 'globe', 'title' => __( 'Companies from other EU countries', 'bulcommerce' ), 'desc' => __( 'With a VAT number confirmed in VIES: services without Bulgarian VAT (reverse charge) and goods sent to another member state as an intra-Community supply at 0%, each with its own legal basis on the invoice.', 'bulcommerce' ), 'on' => Settings::yes( 'eu_vat_regime' ), 'settings' => SettingsPage::section_url( 'documents' ) . '#eu-vat' ),
					'fiscal'                    => array( 'glyph' => 'printer', 'title' => __( 'Fiscal receipts (ErpNet.FP)', 'bulcommerce' ), 'desc' => __( 'Fiscal and storno receipts on a fiscal device through ErpNet.FP, printed from the order screen - and for a FluentCart sale from the shop\'s own fiscal screen, since its order screen takes no button from a plugin.', 'bulcommerce' ), 'on' => 'yes' === $fiscal['enabled'], 'settings' => SettingsPage::section_url( 'fiscal' ) ),
					'microinvest'               => array( 'glyph' => 'export', 'title' => __( 'Microinvest export', 'bulcommerce' ), 'desc' => __( 'Invoices and credit notes of a period as an import file for Microinvest Delta Pro.', 'bulcommerce' ), 'on' => Settings::yes( 'microinvest_export' ), 'settings' => AdminApp::url( MicroinvestPage::SLUG ) ),
					// Nothing to switch on: a reading of what the two acts ask and what can be seen of it
					// here. It was a section at the foot of Help and diagnostics, which is where a shop
					// owner goes when something is broken and not when they wonder what the law wants.
					'law'                       => array( 'glyph' => 'book', 'title' => __( 'What the law asks of an online shop', 'bulcommerce' ), 'desc' => __( 'The duties of the Electronic Commerce Act and the Consumer Protection Act that a shop is inspected against, each with its article, what it requires in plain words, what can be seen of it from your own install, and the sanction as the act words it. It never says your shop is compliant: what it cannot see from here it says is yours to confirm.', 'bulcommerce' ), 'on' => null, 'settings' => self::settings_url( 'law' ) ),
					'nra'                       => array( 'glyph' => 'scale', 'title' => __( 'NRA audit file', 'bulcommerce' ), 'desc' => __( 'The monthly standardised audit file (Ordinance N-18, Appendix 38).', 'bulcommerce' ), 'on' => Settings::yes( 'nra_audit' ), 'settings' => AdminApp::url( NraAuditPage::SLUG ) ),
				),
			),
			'payments'  => array(
				'title' => __( 'Payments', 'bulcommerce' ),
				'items' => array(
					// FluentCart brings a Stripe of its own, which takes the shop's own keys: a second one
					// beside it would be two card fields doing the same thing, so the card says where this
					// one works instead of quietly not appearing at that checkout.
					'stripe' => array( 'glyph' => 'card', 'title' => __( 'Card payments (Stripe)', 'bulcommerce' ), 'tag' => __( 'Beta', 'bulcommerce' ), 'desc' => __( 'Cards, Apple Pay, Google Pay and local methods through Stripe, on the classic and block checkout, with 3-D Secure, saved cards and refunds from the order screen. Beta - test with Stripe test keys before taking real payments.', 'bulcommerce' ) . ( \BulCommerce\Store::has_fluent() ? ' ' . __( 'At the WooCommerce checkout: FluentCart has a Stripe of its own, with your own keys, and an order paid through it is invoiced and reported here just the same.', 'bulcommerce' ) : '' ), 'on' => StripeSettings::ready(), 'settings' => StripeSettingsPage::url() ),
					'mypos'  => array( 'glyph' => 'card', 'title' => __( 'Card payments (myPOS)', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'Take card payments through myPOS. The buyer pays on myPOS\'s secure page and is returned to the shop, with the order confirmed by a signed notification - no card data passes through your site.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'borica' => array( 'glyph' => 'card', 'title' => __( 'Card payments (Borica)', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'Card payments through your bank\'s virtual POS on Borica (3-D Secure). The buyer pays on Borica\'s secure page and is returned to the shop, the order confirmed by the signed response - no card data passes through your site.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
					'dsk'    => array( 'glyph' => 'card', 'title' => __( 'Card payments (DSK Bank)', 'bulcommerce' ), 'tag' => __( 'Pro', 'bulcommerce' ), 'pro' => true, 'desc' => __( 'Card payments through your DSK Bank virtual POS. The buyer pays on DSK\'s secure page, with Apple Pay and Google Pay offered there too, and is returned to the shop; the order is confirmed by a status check - no card data passes through your site.', 'bulcommerce' ), 'on' => null, 'settings' => Links::PRODUCT ),
				),
			),
			'security'  => array(
				'title' => __( 'Cash-on-delivery safety', 'bulcommerce' ),
				'items' => array(
					'cod_rules' => array( 'glyph' => 'ban', 'title' => __( 'Cash on delivery by courier', 'bulcommerce' ), 'desc' => __( 'Cash on delivery is not offered with the couriers you choose - to an office, to an address or both.', 'bulcommerce' ), 'on' => CodRules::enabled(), 'settings' => self::settings_url( 'cod_rules' ) ),
					'risk' => array( 'glyph' => 'shield', 'title' => __( 'НепоСтоп risk check', 'bulcommerce' ), 'desc' => __( 'Checks the buyer\'s phone in the shared delivery history of nepostop.com with your own API key.', 'bulcommerce' ), 'on' => RiskCheck::enabled(), 'settings' => self::settings_url( 'risk' ) ),
				),
			),
		);
		/**
		 * The add-on groups shown on the screen. The paid edition adds its own cards (external
		 * invoicing, advanced document access, custom checkout) through this filter, so the free code
		 * names no paid class.
		 *
		 * @param array<string,array{title:string,items:array<string,array<string,mixed>>}> $groups
		 */
		foreach ( $groups as $key => $group ) {
			// A card this shop cannot have is left out rather than shown greyed: see 'fluentcart' above.
			$groups[ $key ]['items'] = array_filter( $group['items'] );
		}
		return self::regroup( self::for_this_shop( apply_filters( 'bulcommerce_addon_groups', $groups ) ) );
	}

	/**
	 * The cards sorted into the headings a shop actually thinks in, after the paid edition has added
	 * its own - so a card it adds lands where it belongs rather than wherever it was declared.
	 *
	 * The cards are declared in a handful of big literals; moving them between those by hand is how a
	 * card goes missing. The map below is the only thing that decides where a card is shown, and a key
	 * it does not name keeps the heading it was declared under, so nothing can fall off the screen.
	 *
	 * @param array<string,array<string,mixed>> $groups
	 * @return array<string,array<string,mixed>>
	 */
	/**
	 * The cards that are the WooCommerce checkout's, its orders' or its products' and nothing else's.
	 *
	 * They are hidden on a shop that has no WooCommerce, because switching one on there does nothing at
	 * all: there is no checkout for it to change, no order list for it to add a button to. Everything
	 * that serves both shops - the documents, the couriers, the cash on delivery, the audit file, the
	 * banks - stays, and a card comes back by itself if WooCommerce is installed later.
	 */
	private const WOO_ONLY = array(
		'checkout_form',
		'cart_drawer',
		'min_order',
		'quick_order',
		'newsletter',
		'custom_design',
		'delivery_look',
		'compact',
		'delivery_date',
		'store_pickup',
		'abroad',
		'bulk_products',
		'stripe',
		// Paid cards that are equally WooCommerce's: one marks a sale as invoiced elsewhere from the
		// WooCommerce order screen, the other decides who may open a document in the WooCommerce account.
		'external_invoicing',
		'doc_access',
		'vouchers',
	);

	/**
	 * The cards this shop can actually use.
	 *
	 * @param array<string,array<string,mixed>> $groups
	 * @return array<string,array<string,mixed>>
	 */
	private static function for_this_shop( array $groups ): array {
		if ( \BulCommerce\Store::has_woo() ) {
			return $groups;
		}
		foreach ( $groups as $key => $group ) {
			$items = (array) ( $group['items'] ?? array() );
			foreach ( self::WOO_ONLY as $card ) {
				unset( $items[ $card ] );
			}
			$groups[ $key ]['items'] = $items;
		}
		return $groups;
	}

	private static function regroup( array $groups ): array {
		$titles = array(
			'network'   => array( __( 'BulCommerce solutions', 'bulcommerce' ), __( 'Free services and tools from BulCommerce. The ones that run on our network need your free account, connected once; demo mode needs nothing.', 'bulcommerce' ) ),
			'checkout'  => array( __( 'Checkout and cart', 'bulcommerce' ), '' ),
			'platforms' => array( __( 'Shop platform', 'bulcommerce' ), __( 'The shop the plugin works in. Both at once is fine: one set of accounts and settings, one numbering, one report.', 'bulcommerce' ) ),
			'couriers'  => array( __( 'Courier integrations', 'bulcommerce' ), __( 'The couriers themselves. Each is switched on, given its access and priced on its own screen.', 'bulcommerce' ) ),
			'delivery'  => array( __( 'Delivery', 'bulcommerce' ), '' ),
			'orders'    => array( __( 'Orders and products', 'bulcommerce' ), '' ),
			'payments'  => array( __( 'Payments', 'bulcommerce' ), '' ),
			'cod'       => array( __( 'Cash on delivery and risk', 'bulcommerce' ), '' ),
			'documents' => array( __( 'Documents and VAT', 'bulcommerce' ), '' ),
			'reporting' => array( __( 'Reporting and accounting', 'bulcommerce' ), '' ),
		);
		$where  = array(
			'demo_mode'          => 'network',
			'guard'              => 'network',
			'backup'             => 'network',
			'checkout_form'      => 'checkout',
			'cart_drawer'        => 'checkout',
			'min_order'          => 'checkout',
			'quick_order'        => 'checkout',
			'newsletter'         => 'checkout',
			'custom_design'      => 'checkout',
			'delivery_look'      => 'delivery',
			'compact'            => 'checkout',
			'woocommerce'        => 'platforms',
			'fluentcart'         => 'platforms',
			'surecart'           => 'platforms',
			'delivery_date'      => 'delivery',
			'store_pickup'       => 'couriers',
			'tracking'           => 'delivery',
			'tracking_mail'      => 'delivery',
			'abroad'             => 'delivery',
			'sameday'            => 'couriers',
			'eushipments'        => 'couriers',
			'evropat'            => 'couriers',
			'bulk_waybills'      => 'orders',
			'bulk_products'      => 'orders',
			'transfer'           => 'orders',
			'withdrawal'         => 'orders',
			'stripe'             => 'payments',
			'mypos'              => 'payments',
			'borica'             => 'payments',
			'dsk'                => 'payments',
			'cod_rules'          => 'cod',
			'risk'               => 'cod',
			'customer_documents' => 'documents',
			'external_invoicing' => 'documents',
			'doc_access'         => 'documents',
			'vouchers'           => 'documents',
			'eu_vat'             => 'documents',
			'accountant'         => 'reporting',
			'fiscal'             => 'reporting',
			'microinvest'        => 'reporting',
			'nra'                => 'reporting',
		);
		// Where a card goes when the map has never heard of it: the heading it was declared under, under
		// that heading's new name. 'security' was the old name of the cash-on-delivery heading.
		$fallback = array( 'network' => 'network', 'checkout' => 'checkout', 'documents' => 'documents', 'payments' => 'payments', 'security' => 'cod' );

		$out = array();
		foreach ( $titles as $key => $title ) {
			$out[ $key ] = array( 'title' => $title[0], 'items' => array() );
			if ( '' !== $title[1] ) {
				$out[ $key ]['note'] = $title[1];
			}
		}
		foreach ( $groups as $from => $group ) {
			foreach ( (array) ( $group['items'] ?? array() ) as $key => $item ) {
				$to = $where[ $key ] ?? ( $fallback[ $from ] ?? 'checkout' );
				$out[ $to ]['items'][ $key ] = $item;
			}
		}
		return array_filter( $out, static fn( array $group ): bool => (bool) $group['items'] );
	}

	public function toggle(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_addon_toggle' );
		$key    = sanitize_key( wp_unslash( $_POST['addon'] ?? '' ) );
		$on     = ! empty( $_POST['on'] );
		$item   = self::item( $key );
		$result = $item ? self::set( $key, $on ) : 'unknown';
		if ( 'needs_setup' === $result ) {
			/* translators: %s: add-on */
			AdminApp::notice( 'info', sprintf( __( 'Fill in the settings of "%s" first, then switch it on there.', 'bulcommerce' ), $item['title'] ) );
			wp_safe_redirect( $item['settings'] );
			exit;
		}
		if ( 'done' === $result ) {
			/* translators: %s: add-on */
			AdminApp::notice( 'success', sprintf( $on ? __( '"%s" is on.', 'bulcommerce' ) : __( '"%s" is off.', 'bulcommerce' ), $item['title'] ) );
		}
		// Nothing answered for this card. It used to end here in silence, with the switch back where it
		// was and no word why; now it says so and offers the screen that really does own the setting.
		if ( 'unknown' === $result && $item ) {
			AdminApp::notice(
				'warning',
				/* translators: %s: add-on */
				sprintf( __( '"%s" cannot be switched from here. Open its own screen and switch it on there.', 'bulcommerce' ), $item['title'] )
			);
		}
		AdminApp::back( self::SLUG );
	}

	/** @return array{glyph:string,title:string,desc:string,on:?bool,settings:string}|null */
	public static function item( string $key ): ?array {
		foreach ( self::groups() as $group ) {
			if ( isset( $group['items'][ $key ] ) ) {
				return $group['items'][ $key ];
			}
		}
		return null;
	}

	/**
	 * Switch an add-on on or off.
	 *
	 * @return string done | needs_setup (its settings must be filled in first) | unknown
	 */
	public static function set( string $key, bool $on ): string {
		$item = self::item( $key );
		if ( ! $item || null === $item['on'] ) {
			return 'unknown';
		}
		switch ( $key ) {
			case 'delivery_look':
				// Only the look: the compact checkout is its own card again, and a switch that quietly
				// changed what the other card is about would be the lie the padlock on an owned feature was.
				CheckoutTemplatesPage::save_settings( array( 'delivery_style' => $on ? 'cards' : 'standard' ) );
				return 'done';
			case 'compact':
				CheckoutTemplatesPage::save_settings( array( 'checkout_layout' => $on ? 'compact' : 'standard' ) );
				return 'done';
			case 'accountant':
				$values = AccountantDigest::settings();
				if ( $on && '' === trim( (string) $values['emails'] ) ) {
					return 'needs_setup';
				}
				// On: the monthly e-mail (copies of documents are chosen on the archive page). Off: every e-mail to the accountant.
				$values['enabled'] = $on ? 'yes' : 'no';
				if ( ! $on ) {
					$values['copy_invoice']     = 'no';
					$values['copy_credit_note'] = 'no';
				}
				AdminApp::store_option( AccountantDigest::OPTION, $values, array( 'enabled', 'nra', 'cc_admin', 'copy_invoice', 'copy_credit_note', 'copy_order_pdf' ), array( AccountantDigest::class, 'sanitize' ) );
				return 'done';
			case 'demo_mode':
				// Nothing else is touched: demo mode only decides whether a document is written, so a
				// shop that switches it off finds every other setting exactly as it left it.
				CheckoutTemplatesPage::save_settings( array( \BulCommerce\Documents\DemoMode::SETTING => $on ? 'yes' : '' ) );
				return 'done';
			case 'customer_documents':
				CheckoutTemplatesPage::save_settings(
					array(
						'email_attach_pdf'          => $on ? 'yes' : '',
						'customer_proforma'         => $on ? 'yes' : '',
						'foreign_currency_invoices' => $on ? 'yes' : '',
					)
				);
				return 'done';
			case 'eu_vat':
				if ( $on && ! Settings::vat_registered() ) {
					return 'needs_setup'; // only a VAT-registered seller has VAT to leave out
				}
				CheckoutTemplatesPage::save_settings( array( 'eu_vat_regime' => $on ? 'yes' : '' ) );
				return 'done';
			case 'fiscal':
				$values = FiscalSettings::all();
				if ( $on && ( ! preg_match( '/^[A-Z]{2}[0-9]{6}$/', (string) $values['device_serial'] ) || '' === $values['printer_id'] ) ) {
					return 'needs_setup';
				}
				$values['enabled'] = $on ? 'yes' : 'no';
				AdminApp::store_option( FiscalSettings::OPTION, $values, array( 'enabled' ), array( FiscalSettings::class, 'sanitize' ) );
				return 'done';
			case 'fluentcart':
				// On: every courier that has an account is offered in FluentCart, and the shop's home zone
				// is made. Off: they stop being offered, and nothing else about them is touched.
				if ( $on ) {
					$switched = \BulCommerce\FluentCart\Setup::switch_on();
					return $switched > 0 || \BulCommerce\FluentCart\Module::any_carrier_on() ? 'done' : 'needs_setup';
				}
				// Every courier, not only the ones switched on here: a carrier left active in FluentCart
				// while its courier is off in our settings would come back on its own the moment it is
				// switched on again, although the shop turned this add-on off.
				foreach ( \BulCommerce\Shipping\CourierProfiles::couriers() as $profile ) {
					( new \BulCommerce\FluentCart\CarrierSettings( $profile->id() ) )->save( array( 'is_active' => 'no' ) );
				}
				return 'done';
			case 'tracking':
				\BulCommerce\Shipping\Tracking\TrackingPage::set_enabled( $on );
				return 'done';
			case 'tracking_mail':
				\BulCommerce\Shipping\Tracking\TrackingMail::set_enabled( $on );
				return 'done';
			case 'withdrawal':
				\BulCommerce\Orders\Withdrawal\WithdrawalPage::set_enabled( $on );
				return 'done';
			case 'min_order':
				$values = MinimumOrder::settings();
				if ( $on && MinimumOrder::parse( $values['amount'] ) <= 0 ) {
					return 'needs_setup';
				}
				// The quick toggle only ever means to flip "on"/"off" — passing just these two carried
				// $values['message'] and ['color'] as unset, and save() writes the whole option, so a
				// shop's own wording and bar colour were silently wiped every time this switch was used
				// instead of the add-on's own settings screen.
				MinimumOrder::save( $on, $values['amount'], $values['message'], $values['color'] );
				return 'done';
			case 'delivery_date':
				\BulCommerce\Shipping\Checkout\DeliveryDateDisplay::set_enabled( $on );
				return 'done';
			case 'store_pickup':
				\BulCommerce\Shipping\StorePickup\StorePickup::set_enabled( $on );
				return 'done';
			case 'abroad':
				$values = Abroad::settings();
				if ( $on && ! array_intersect( $values['countries'], array_keys( Abroad::available() ) ) ) {
					return 'needs_setup';
				}
				Abroad::save( $on, $values['countries'] );
				return 'done';
			case 'cod_rules':
				$values = CodRules::settings();
				if ( $on && ! $values['rules'] ) {
					return 'needs_setup';
				}
				CodRules::save( $on, $values['rules'] );
				return 'done';
			case 'risk':
				$values = RiskCheck::settings();
				if ( $on && '' === (string) $values['api_key'] ) {
					return 'needs_setup';
				}
				$values['enabled'] = $on ? 'yes' : 'no';
				AdminApp::store_option( RiskCheck::OPTION, $values, array( 'enabled', 'report' ), array( RiskCheck::class, 'sanitize' ) );
				return 'done';
			case 'guard':
				$values = Guard::settings();
				if ( $on && '' === Guard::license_key() ) {
					return 'needs_setup';
				}
				$values['enabled'] = $on ? 'yes' : 'no';
				AdminApp::store_option( Guard::OPTION, $values, array( 'enabled', 'report' ), array( Guard::class, 'sanitize' ) );
				return 'done';
			case 'stripe':
				if ( $on && ( '' === StripeSettings::secret_key() || '' === StripeSettings::publishable_key() ) ) {
					return 'needs_setup'; // no keys yet: open its page to enter them
				}
				$values            = StripeSettings::all();
				$values['enabled'] = $on ? 'yes' : 'no';
				update_option( StripeSettings::OPTION, $values );
				return 'done';
			case 'microinvest':
				CheckoutTemplatesPage::save_settings( array( 'microinvest_export' => $on ? 'yes' : '' ) );
				return 'done';
			case 'nra':
				CheckoutTemplatesPage::save_settings( array( 'nra_audit' => $on ? 'yes' : '' ) );
				return 'done';
			default:
				// The paid edition (or an add-on) claims its own keys here — custom checkout, external
				// invoicing, advanced document access — and returns a status; null means it is not theirs.
				$handled = apply_filters( 'bulcommerce_addon_set', null, $key, $on );
				if ( is_string( $handled ) ) {
					return $handled;
				}
				// Plain on/off plugin settings, and only those. Whatever was left was written here as a
				// setting of that name and reported as done: a key nobody claimed - a paid card whose
				// case was forgotten - wrote a setting that does not exist, said "it is on", and was off
				// again on reload, which is the one answer a switch must never give.
				if ( ! in_array( $key, Settings::CHECKBOXES, true ) ) {
					return 'unknown';
				}
				CheckoutTemplatesPage::save_settings( array( $key => $on ? 'yes' : '' ) );
				return 'done';
		}
	}

	/**
	 * The add-on's own on/off, as the other settings screens show one.
	 *
	 * $name is the field it posts under; a panel with a second switch of its own gives that one a
	 * name, and "enabled" stays the add-on's.
	 */
	private static function switch_row( bool $on, string $title, string $help, string $name = 'enabled' ): void {
		printf(
			'<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">%1$s</span><span class="bulcom-toggle__help">%2$s</span></span><input type="checkbox" class="bulcom-switch" name="%4$s" value="1" %3$s></label>',
			esc_html( $title ),
			esc_html( $help ),
			checked( $on, true, false ),
			esc_attr( $name )
		);
	}

	/** A choice shown as a pill that is filled when ticked. */
	private static function check_pill( string $name, string $value, bool $checked, string $label, string $aria ): void {
		printf(
			'<label class="bulcom-check-pill"><input type="checkbox" name="%1$s" value="%2$s" %3$s aria-label="%4$s"><span>%5$s</span></label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( $checked, true, false ),
			esc_attr( $aria ),
			esc_html( $label )
		);
	}

	/**
	 * The checkout form: one list per group, dragged into order, with the eye for showing and the
	 * star for asking.
	 *
	 * Every row is built the same way - grip, field, name, eye, star - so the eye reads down the
	 * column and nothing jumps. A field WooCommerce will not do without (the country, the payer's
	 * e-mail) keeps the two marks, shown on and locked, instead of a line of text squeezed into
	 * their place; what it is is said by the lock where the grip would be and by its tooltip.
	 */
	private static function render_checkout_form(): void {
		$groups = array(
			'billing'  => array( __( 'Billing', 'bulcommerce' ), __( 'What the payer is asked for.', 'bulcommerce' ) ),
			'shipping' => array( __( 'Delivery', 'bulcommerce' ), __( 'Asked for only when the buyer ships to another address.', 'bulcommerce' ) ),
			'order'    => array( __( 'Order note', 'bulcommerce' ), __( 'What the buyer writes to you with the order.', 'bulcommerce' ) ),
		);
		$eye    = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1.8 12S5.6 5.5 12 5.5 22.2 12 22.2 12 18.4 18.5 12 18.5 1.8 12 1.8 12Z"/><circle cx="12" cy="12" r="3"/><path class="bulcom-formrow__slash" d="M4 20 20 4"/></svg>';
		$star   = Icon::svg( 'star', 13 );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form bulcom-form-settings">
			<?php wp_nonce_field( 'bulcom_checkout_form_save' ); ?>
			<input type="hidden" name="action" value="bulcom_checkout_form_save">
			<?php self::switch_row( CheckoutForm::enabled(), __( 'Checkout form', 'bulcommerce' ), __( 'Cut the form down to the fields you really need: less friction, a faster checkout - without code, and taken back at any time.', 'bulcommerce' ) ); ?>

			<?php // The three marks, shown once with the icons themselves, instead of a paragraph describing them. ?>
			<ul class="bulcom-formlegend">
				<li><span class="bulcom-formlegend__mark"><?php echo Icon::svg( 'grip', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Drag to reorder', 'bulcommerce' ); ?></li>
				<li><span class="bulcom-formlegend__mark is-on"><?php echo $eye; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon written above. ?></span><?php esc_html_e( 'Shown at the checkout', 'bulcommerce' ); ?></li>
				<li><span class="bulcom-formlegend__mark is-on"><?php echo $star; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Must be filled', 'bulcommerce' ); ?></li>
			</ul>
			<p class="bulcom-muted bulcom-formnote"><?php esc_html_e( 'An empty name keeps WooCommerce\'s own wording.', 'bulcommerce' ); ?> <?php esc_html_e( 'A hidden field is not filled in by itself: hide the address only when the delivery does not need it - pickup from the shop, a courier office chosen at the checkout, a download.', 'bulcommerce' ); ?></p>
			<?php if ( CheckoutForm::managed_keys() ) : ?>
				<div class="bulcom-alert bulcom-formnote"><p style="margin:0"><?php esc_html_e( 'The compact checkout is on: with a courier delivery it replaces the address fields with the courier locality and office. Those fields are locked here while it runs, so the two do not clash. Switch the compact checkout off to arrange them here.', 'bulcommerce' ); ?></p></div>
			<?php endif; ?>

			<div class="bulcom-form-grid">
				<?php foreach ( $groups as $group => $about ) : ?>
					<section class="bulcom-subcard">
						<h3><?php echo esc_html( $about[0] ); ?></h3>
						<p class="bulcom-subcard__sub"><?php echo esc_html( $about[1] ); ?></p>
						<div class="bulcom-formlist" data-bulcom-sortable>
							<?php
							$defaults = CheckoutForm::wc_defaults( $group );
							foreach ( CheckoutForm::group( $group ) as $row ) {
								$key     = $row['key'];
								$name    = (string) ( $defaults[ $key ]['label'] ?? $key );
								$hard    = in_array( $key, CheckoutForm::LOCKED, true );
								$managed = CheckoutForm::is_managed( $key );
								$locked  = $hard || $managed;
								$field   = 'fields[' . $group . '][' . $key . ']';
								$why     = $managed
									? __( 'The compact checkout runs this field.', 'bulcommerce' )
									: __( 'Always shown and always asked for: WooCommerce does not work without it.', 'bulcommerce' );
								?>
								<div class="bulcom-formrow<?php echo 'yes' === $row['show'] ? '' : ' is-off'; ?><?php echo 'yes' === $row['required'] ? ' is-required' : ''; ?><?php echo $locked ? ' is-locked' : ''; ?>" draggable="<?php echo $locked ? 'false' : 'true'; ?>">
									<input type="hidden" name="order[<?php echo esc_attr( $group ); ?>][]" value="<?php echo esc_attr( $key ); ?>">
									<?php if ( $locked ) : ?>
										<span class="bulcom-formrow__grip is-locked" title="<?php echo esc_attr( $why ); ?>"><?php echo Icon::svg( 'lock', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><span class="screen-reader-text"><?php echo esc_html( $why ); ?></span></span>
									<?php else : ?>
										<button type="button" class="bulcom-formrow__grip" aria-label="<?php /* translators: %s: field name */ printf( esc_attr__( 'Move %s: the arrow keys move it up and down', 'bulcommerce' ), esc_attr( $name ) ); ?>"><?php echo Icon::svg( 'grip', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></button>
									<?php endif; ?>
									<span class="bulcom-formrow__name" title="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $name ); ?></span>
									<?php if ( $managed ) : ?>
										<span class="bulcom-formrow__managed"><?php esc_html_e( 'Run by the compact checkout', 'bulcommerce' ); ?></span>
										<span class="bulcom-formrow__flag bulcom-formrow__flag--wide is-fixed" title="<?php echo esc_attr( $why ); ?>"><?php echo Icon::svg( 'lock', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
									<?php else : ?>
										<?php // Empty means WooCommerce's own wording, so that is what the empty box says. ?>
										<input type="text" class="bulcom-formrow__label" name="<?php echo esc_attr( $field ); ?>[label]" value="<?php echo esc_attr( $row['label'] ); ?>" placeholder="<?php esc_attr_e( 'Another name', 'bulcommerce' ); ?>" maxlength="60" aria-label="<?php /* translators: %s: field name */ printf( esc_attr__( 'Another name for %s', 'bulcommerce' ), esc_attr( $name ) ); ?>">
										<?php if ( $hard ) : ?>
											<span class="bulcom-formrow__flag is-fixed" title="<?php echo esc_attr( $why ); ?>"><?php echo $eye; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon written above. ?></span>
											<span class="bulcom-formrow__flag bulcom-formrow__flag--star is-fixed" title="<?php echo esc_attr( $why ); ?>"><?php echo $star; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><span class="screen-reader-text"><?php echo esc_html( $why ); ?></span></span>
										<?php else : ?>
											<label class="bulcom-formrow__flag" title="<?php esc_attr_e( 'Show this field', 'bulcommerce' ); ?>">
												<input type="checkbox" name="<?php echo esc_attr( $field ); ?>[show]" value="yes" <?php checked( 'yes', $row['show'] ); ?>>
												<?php echo $eye; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the icon written above. ?>
												<span class="screen-reader-text"><?php esc_html_e( 'Show this field', 'bulcommerce' ); ?></span>
											</label>
											<label class="bulcom-formrow__flag bulcom-formrow__flag--star" title="<?php esc_attr_e( 'Must be filled', 'bulcommerce' ); ?>">
												<input type="checkbox" name="<?php echo esc_attr( $field ); ?>[required]" value="yes" <?php checked( 'yes', $row['required'] ); ?>>
												<?php echo $star; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
												<span class="screen-reader-text"><?php esc_html_e( 'Must be filled', 'bulcommerce' ); ?></span>
											</label>
										<?php endif; ?>
									<?php endif; ?>
								</div>
								<?php
							}
							?>
						</div>
						<?php if ( 'order' === $group ) : ?>
							<p class="bulcom-subcard__foot"><?php esc_html_e( 'On the block checkout the note can only be hidden: WooCommerce gives it no name and no rule of its own there.', 'bulcommerce' ); ?></p>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</div>
			<p class="bulcom-muted bulcom-formnote"><?php esc_html_e( 'The block checkout of WooCommerce describes both addresses with the same fields: there a field disappears only when it is hidden for both, and is asked for only when both ask for it.', 'bulcommerce' ); ?></p>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	private static function render_cart_drawer(): void {
		$s     = CartDrawerSettings::all();
		$texts = CartDrawerSettings::texts( $s );
		$field = static function ( string $key, string $label, string $placeholder, array $s, string $extra = '' ): void {
			printf(
				'<div class="bulcom-field"><label for="bulcom-drawer-%1$s">%2$s</label><input type="text" id="bulcom-drawer-%1$s" name="drawer[%1$s]" value="%3$s" placeholder="%4$s" maxlength="80" data-preview="%1$s" %5$s></div>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $s[ $key ] ),
				esc_attr( $placeholder ),
				$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes written here.
			);
		};
		$toggle = static function ( string $key, string $title, string $help, string $value ): void {
			printf(
				'<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">%1$s</span><span class="bulcom-toggle__help">%2$s</span></span><input type="checkbox" class="bulcom-switch" name="drawer[%3$s]" value="yes" %4$s></label>',
				esc_html( $title ),
				esc_html( $help ),
				esc_attr( $key ),
				checked( 'yes', $value, false )
			);
		};
		$chosen = (int) $s['offer_product'] ? wc_get_product( (int) $s['offer_product'] ) : null;

		// The preview is the panel itself, with the shop's own products: same markup, same stylesheet.
		$suggestions = new CartSuggestions();
		$offer       = CartDrawerSettings::OFFER_OFF === $s['offer'] ? null : $suggestions->offer( $s );
		$offer_id    = array_filter( array( (int) ( $offer['id'] ?? 0 ) ) );
		$lines       = $suggestions->sample( 2, $offer_id );
		$more        = CartDrawerSettings::SUGGEST_NONE === $s['suggest']
			? array()
			: $suggestions->sample( min( 2, max( 1, (int) $s['suggest_count'] ) ), array_merge( $offer_id, wp_list_pluck( $lines, 'id' ) ) );
		$placeholder = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_thumbnail' ) : '';
		$money       = static fn( float $amount ): string => trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		if ( ! $lines ) { // a shop with nothing to show yet: two stand-in lines, so the panel still reads
			$lines = array(
				array( 'name' => __( 'Product', 'bulcommerce' ), 'price' => $money( 45 ), 'was' => '', 'image' => $placeholder, 'amount' => 45.0 ),
				array( 'name' => __( 'Product', 'bulcommerce' ), 'price' => $money( 12 ), 'was' => '', 'image' => $placeholder, 'amount' => 12.0 ),
			);
		}
		$subtotal = $money( (float) array_sum( array_column( $lines, 'amount' ) ) );
		$card     = static function ( array $item, string $placeholder, string $button ): void {
			printf(
				'<div class="bulcom-drawer-suggest__item"><img src="%1$s" alt=""><div><span class="bulcom-drawer-name">%2$s</span><span class="bulcom-drawer-suggest__price">%3$s<span>%4$s</span></span></div><button type="button" class="bulcom-drawer-suggest__add" data-preview-out="suggest_button">%5$s</button></div>',
				esc_url( ( '' !== (string) $item['image'] ? $item['image'] : $placeholder ) ),
				esc_html( $item['name'] ),
				'' !== (string) ( $item['was'] ?? '' ) ? '<s>' . esc_html( $item['was'] ) . '</s>' : '',
				esc_html( $item['price'] ),
				esc_html( $button )
			);
		};
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form bulcom-drawer-settings">
			<?php wp_nonce_field( 'bulcom_cart_drawer_save' ); ?>
			<input type="hidden" name="action" value="bulcom_cart_drawer_save">
			<?php self::switch_row( Settings::yes( 'cart_drawer' ), __( 'Side cart', 'bulcommerce' ), __( 'The cart opens in a panel; its button leads to your own checkout page. The checkout itself is not touched.', 'bulcommerce' ) ); ?>

			<div class="bulcom-drawer-settings__grid">
				<div>
					<section class="bulcom-subcard">
						<h3><?php esc_html_e( 'Look and behaviour', 'bulcommerce' ); ?></h3>
						<div class="bulcom-fields">
							<div class="bulcom-field">
								<label for="bulcom-drawer-side"><?php esc_html_e( 'Side', 'bulcommerce' ); ?></label>
								<select id="bulcom-drawer-side" name="drawer[side]">
									<option value="right" <?php selected( $s['side'], 'right' ); ?>><?php esc_html_e( 'Right', 'bulcommerce' ); ?></option>
									<option value="left" <?php selected( $s['side'], 'left' ); ?>><?php esc_html_e( 'Left', 'bulcommerce' ); ?></option>
								</select>
							</div>
							<div class="bulcom-field">
								<label for="bulcom-drawer-radius"><?php esc_html_e( 'Button corners', 'bulcommerce' ); ?></label>
								<select id="bulcom-drawer-radius" name="drawer[radius]">
									<option value="none" <?php selected( $s['radius'], 'none' ); ?>><?php esc_html_e( 'Square', 'bulcommerce' ); ?></option>
									<option value="medium" <?php selected( $s['radius'], 'medium' ); ?>><?php esc_html_e( 'Rounded', 'bulcommerce' ); ?></option>
									<option value="large" <?php selected( $s['radius'], 'large' ); ?>><?php esc_html_e( 'Pill', 'bulcommerce' ); ?></option>
								</select>
							</div>
							<div class="bulcom-field bulcom-field--wide">
								<span class="bulcom-field__label"><?php esc_html_e( 'Colours of the buttons', 'bulcommerce' ); ?></span>
								<div class="bulcom-colour-row">
									<label><input type="color" name="drawer[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"><span><?php esc_html_e( 'Background', 'bulcommerce' ); ?></span></label>
									<label><input type="color" name="drawer[accent_text]" value="<?php echo esc_attr( $s['accent_text'] ); ?>"><span><?php esc_html_e( 'Text', 'bulcommerce' ); ?></span></label>
								</div>
							</div>
						</div>
						<div class="bulcom-toggles" style="margin-top:12px">
							<?php
							$toggle( 'open_on_add', __( 'Open when a product is added', 'bulcommerce' ), __( 'Off: the product is added and the buyer stays where they are.', 'bulcommerce' ), $s['open_on_add'] );
							$toggle( 'floating_button', __( 'Floating cart button', 'bulcommerce' ), __( 'A round button in the corner of every page, with the number of items.', 'bulcommerce' ), $s['floating_button'] );
							$toggle( 'show_cart_link', __( '"View cart" button', 'bulcommerce' ), __( 'Off: only the button to the checkout.', 'bulcommerce' ), $s['show_cart_link'] );
							?>
						</div>
					</section>

					<section class="bulcom-subcard">
						<h3><?php esc_html_e( 'Texts', 'bulcommerce' ); ?></h3>
						<p class="bulcom-muted" style="margin:-4px 0 10px"><?php esc_html_e( 'Left empty, each one keeps the wording shown in grey.', 'bulcommerce' ); ?></p>
						<div class="bulcom-fields">
							<?php
							$field( 'title', __( 'Panel heading', 'bulcommerce' ), $texts['title'], $s );
							$field( 'checkout_label', __( 'Checkout button', 'bulcommerce' ), $texts['checkout_label'], $s );
							$field( 'cart_label', __( '"View cart" button', 'bulcommerce' ), $texts['cart_label'], $s );
							$field( 'empty', __( 'Empty cart', 'bulcommerce' ), $texts['empty'], $s );
							$field( 'note', __( 'Note under the total', 'bulcommerce' ), $texts['note'], $s );
							?>
						</div>
					</section>

					<section class="bulcom-subcard">
						<h3><?php esc_html_e( 'Free delivery', 'bulcommerce' ); ?></h3>
						<div class="bulcom-toggles">
							<?php $toggle( 'freeship', __( 'How much is left to free delivery', 'bulcommerce' ), __( 'A line and a bar above the total: "add 30.00 more and the delivery is free". The amount is your own free-shipping method\'s; with none set up, nothing is shown.', 'bulcommerce' ), $s['freeship'] ); ?>
						</div>
						<div class="bulcom-fields" style="margin-top:12px">
							<?php
							$field( 'freeship_text', __( 'While something is missing', 'bulcommerce' ), $texts['freeship_text'], $s );
							$field( 'freeship_done', __( 'Once it is reached', 'bulcommerce' ), $texts['freeship_done'], $s );
							?>
						</div>
						<?php /* translators: %s stands for itself here - it is the marker the shop types in its own wording, not a value to fill in. */ ?>
						<p class="bulcom-muted" style="margin:8px 0 0"><?php esc_html_e( 'Write %s where the missing amount goes.', 'bulcommerce' ); ?></p>
					</section>

					<section class="bulcom-subcard">
						<h3><?php esc_html_e( 'Promo code', 'bulcommerce' ); ?></h3>
						<div class="bulcom-toggles">
							<?php $toggle( 'coupon', __( 'Promo code in the panel', 'bulcommerce' ), __( 'The buyer enters a WooCommerce coupon and sees the discount at once, without leaving the page.', 'bulcommerce' ), $s['coupon'] ); ?>
						</div>
						<div class="bulcom-fields" style="margin-top:12px">
							<?php
							$field( 'coupon_label', __( 'Field label', 'bulcommerce' ), $texts['coupon_label'], $s );
							$field( 'coupon_button', __( 'Apply button', 'bulcommerce' ), $texts['coupon_button'], $s );
							?>
						</div>
					</section>

					<section class="bulcom-subcard">
						<h3><?php esc_html_e( 'Product on offer', 'bulcommerce' ); ?></h3>
						<div class="bulcom-fields">
							<div class="bulcom-field">
								<label for="bulcom-drawer-offer"><?php esc_html_e( 'Show', 'bulcommerce' ); ?></label>
								<select id="bulcom-drawer-offer" name="drawer[offer]">
									<option value="<?php echo esc_attr( CartDrawerSettings::OFFER_OFF ); ?>" <?php selected( $s['offer'], CartDrawerSettings::OFFER_OFF ); ?>><?php esc_html_e( 'Nothing', 'bulcommerce' ); ?></option>
									<option value="<?php echo esc_attr( CartDrawerSettings::OFFER_AUTO ); ?>" <?php selected( $s['offer'], CartDrawerSettings::OFFER_AUTO ); ?>><?php esc_html_e( 'The newest product on sale', 'bulcommerce' ); ?></option>
									<option value="<?php echo esc_attr( CartDrawerSettings::OFFER_CHOSEN ); ?>" <?php selected( $s['offer'], CartDrawerSettings::OFFER_CHOSEN ); ?>><?php esc_html_e( 'A product I choose', 'bulcommerce' ); ?></option>
								</select>
							</div>
							<div class="bulcom-field">
								<label for="bulcom-drawer-offer-product"><?php esc_html_e( 'The product', 'bulcommerce' ); ?></label>
								<input type="number" id="bulcom-drawer-offer-product" name="drawer[offer_product]" min="0" value="<?php echo esc_attr( $s['offer_product'] ); ?>">
								<span class="bulcom-muted"><?php echo $chosen instanceof \WC_Product ? esc_html( $chosen->get_name() ) : esc_html__( 'The product ID, as WooCommerce → Products shows it.', 'bulcommerce' ); ?></span>
							</div>
							<?php $field( 'offer_title', __( 'Heading', 'bulcommerce' ), $texts['offer_title'], $s ); ?>
						</div>
						<p class="bulcom-muted" style="margin:10px 0 0"><?php esc_html_e( 'The offer is not shown when the product is already in the cart, is out of stock, or has variations to choose.', 'bulcommerce' ); ?></p>
					</section>

					<section class="bulcom-subcard">
						<h3><?php esc_html_e( 'More products under the cart', 'bulcommerce' ); ?></h3>
						<div class="bulcom-fields">
							<div class="bulcom-field">
								<label for="bulcom-drawer-suggest"><?php esc_html_e( 'Offer', 'bulcommerce' ); ?></label>
								<select id="bulcom-drawer-suggest" name="drawer[suggest]">
									<option value="<?php echo esc_attr( CartDrawerSettings::SUGGEST_CROSS ); ?>" <?php selected( $s['suggest'], CartDrawerSettings::SUGGEST_CROSS ); ?>><?php esc_html_e( 'Cross-sells of what is in the cart', 'bulcommerce' ); ?></option>
									<option value="<?php echo esc_attr( CartDrawerSettings::SUGGEST_LIKE ); ?>" <?php selected( $s['suggest'], CartDrawerSettings::SUGGEST_LIKE ); ?>><?php esc_html_e( 'Products from the same categories', 'bulcommerce' ); ?></option>
									<option value="<?php echo esc_attr( CartDrawerSettings::SUGGEST_NONE ); ?>" <?php selected( $s['suggest'], CartDrawerSettings::SUGGEST_NONE ); ?>><?php esc_html_e( 'Nothing', 'bulcommerce' ); ?></option>
								</select>
								<span class="bulcom-muted"><?php esc_html_e( 'Cross-sells are set on the product itself, in WooCommerce → Linked products.', 'bulcommerce' ); ?></span>
							</div>
							<div class="bulcom-field">
								<label for="bulcom-drawer-count"><?php esc_html_e( 'How many', 'bulcommerce' ); ?></label>
								<input type="number" id="bulcom-drawer-count" name="drawer[suggest_count]" min="1" max="4" value="<?php echo esc_attr( $s['suggest_count'] ); ?>">
							</div>
							<?php
							$field( 'suggest_title', __( 'Heading', 'bulcommerce' ), $texts['suggest_title'], $s );
							$field( 'suggest_button', __( 'Add button', 'bulcommerce' ), $texts['suggest_button'], $s );
							?>
						</div>
					</section>
				</div>

				<aside class="bulcom-drawer-preview" aria-hidden="true">
					<span class="bulcom-drawer-preview__label"><?php esc_html_e( 'Preview', 'bulcommerce' ); ?></span>
					<div class="bulcom-drawer-preview__stage">
						<div class="bulcom-drawer-root<?php echo 'left' === $s['side'] ? ' bulcom-drawer-root--left' : ''; ?>" data-preview-root>
							<aside class="bulcom-drawer">
								<header>
									<h2 data-preview-out="title"><?php echo esc_html( $texts['title'] ); ?></h2>
									<button type="button" class="bulcom-drawer-close" tabindex="-1">×</button>
								</header>
								<div class="bulcom-drawer-body">
									<?php foreach ( $lines as $index => $line ) : ?>
									<div class="bulcom-drawer-item">
										<img src="<?php echo esc_url( '' !== (string) $line['image'] ? $line['image'] : $placeholder ); ?>" alt="">
										<div>
											<span class="bulcom-drawer-name"><?php echo esc_html( $line['name'] ); ?></span>
											<div class="bulcom-drawer-qty" role="group">
												<button type="button" tabindex="-1">-</button>
												<span><?php echo esc_html( (string) ( $index + 1 ) ); ?></span>
												<button type="button" tabindex="-1">+</button>
											</div>
										</div>
										<div class="bulcom-drawer-price">
											<span><?php echo esc_html( $line['price'] ); ?></span>
											<button type="button" class="bulcom-drawer-remove" tabindex="-1"><?php esc_html_e( 'Remove', 'bulcommerce' ); ?></button>
										</div>
									</div>
									<?php endforeach; ?>
								</div>
								<footer>
									<div class="bulcom-drawer-offer-holder" data-preview-part="offer" <?php echo CartDrawerSettings::OFFER_OFF === $s['offer'] ? 'hidden' : ''; ?>>
										<div class="bulcom-drawer-offer">
											<h3 data-preview-out="offer_title"><?php echo esc_html( $texts['offer_title'] ); ?></h3>
											<?php
											if ( $offer ) {
												$card( $offer, $placeholder, $texts['suggest_button'] );
											} else {
												echo '<p class="bulcom-drawer-note" style="margin:0">' . esc_html__( 'No product of yours fits the offer right now.', 'bulcommerce' ) . '</p>';
											}
											?>
										</div>
									</div>
									<div class="bulcom-drawer-total"><span><?php esc_html_e( 'Subtotal', 'bulcommerce' ); ?></span><span><?php echo esc_html( $subtotal ); ?></span></div>
									<div class="bulcom-drawer-coupon" data-preview-part="coupon" <?php echo 'yes' === $s['coupon'] ? '' : 'hidden'; ?>>
										<input type="text" disabled placeholder="<?php echo esc_attr( $texts['coupon_label'] ); ?>" data-preview-ph="coupon_label">
										<button type="button" tabindex="-1" data-preview-out="coupon_button"><?php echo esc_html( $texts['coupon_button'] ); ?></button>
									</div>
									<p class="bulcom-drawer-note" data-preview-out="note"><?php echo esc_html( $texts['note'] ); ?></p>
									<div class="bulcom-drawer-actions">
										<a data-preview-out="cart_label" <?php echo 'yes' === $s['show_cart_link'] ? '' : 'hidden'; ?>><?php echo esc_html( $texts['cart_label'] ); ?></a>
										<a class="is-primary" data-preview-out="checkout_label"><?php echo esc_html( $texts['checkout_label'] ); ?></a>
									</div>
									<div class="bulcom-drawer-suggest" data-preview-part="suggest" <?php echo CartDrawerSettings::SUGGEST_NONE === $s['suggest'] ? 'hidden' : ''; ?>>
										<h3 data-preview-out="suggest_title"><?php echo esc_html( $texts['suggest_title'] ); ?></h3>
										<?php
										foreach ( $more as $item ) {
											$card( $item, $placeholder, $texts['suggest_button'] );
										}
										if ( ! $more ) {
											echo '<p class="bulcom-drawer-note" style="margin:0">' . esc_html__( 'Here the panel offers products that go with the cart.', 'bulcommerce' ) . '</p>';
										}
										?>
									</div>
								</footer>
							</aside>
						</div>
					</div>
					<p class="bulcom-drawer-preview__note"><?php esc_html_e( 'Your own products, in the panel as the buyer sees it. Your theme may give it its own font and colours.', 'bulcommerce' ); ?></p>
				</aside>
			</div>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	private static function render_delivery_date(): void {
		$settings = \BulCommerce\Shipping\Checkout\DeliveryDateDisplay::settings();
		$couriers = \BulCommerce\Shipping\Checkout\DeliveryDateDisplay::capable_couriers();
		// Short labels for the pills (a courier's row already says which courier).
		$places = array(
			'thankyou' => __( 'Order-received page', 'bulcommerce' ),
			'account'  => __( 'Customer account', 'bulcommerce' ),
			'email'    => __( 'Order e-mails', 'bulcommerce' ),
			'admin'    => __( 'Admin order screen', 'bulcommerce' ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form bulcom-addon-form--wide">
			<?php wp_nonce_field( 'bulcom_delivery_date_save' ); ?>
			<input type="hidden" name="action" value="bulcom_delivery_date_save">
			<?php self::switch_row( 'yes' === $settings['enabled'], __( 'Show the expected delivery date', 'bulcommerce' ), __( 'The courier\'s expected delivery date, shown once the order is placed.', 'bulcommerce' ) ); ?>
			<?php if ( ! $couriers ) : ?>
				<p class="bulcom-muted" style="margin-top:16px"><?php esc_html_e( 'None of your couriers return an expected delivery date, so nothing will show.', 'bulcommerce' ); ?></p>
			<?php else : ?>
				<p class="bulcom-eyebrow" style="margin:18px 0 8px"><?php esc_html_e( 'Where to show it, per courier', 'bulcommerce' ); ?></p>
				<div class="bulcom-addon-rows">
					<?php foreach ( $couriers as $id => $name ) : ?>
						<?php $logo = \BulCommerce\Shipping\Checkout\CourierBrand::logo( $id ); ?>
						<div class="bulcom-logo-row">
							<span class="bulcom-logo-row__thumb">
								<?php if ( '' !== $logo['url'] ) : ?>
									<img src="<?php echo esc_url( $logo['url'] ); ?>" alt="">
								<?php else : ?>
									<span style="color:<?php echo esc_attr( $logo['color'] ); ?>"><?php echo esc_html( $logo['text'] ); ?></span>
								<?php endif; ?>
							</span>
							<span class="bulcom-logo-row__text"><strong><?php echo esc_html( $name ); ?></strong></span>
							<span class="bulcom-check-pills">
								<?php
								foreach ( $places as $place => $label ) {
									$ticked = $settings['matrix'][ $place ][ $id ] ?? 'no';
									self::check_pill(
										'matrix[' . $place . '][' . $id . ']',
										'1',
										'yes' === $ticked,
										$label,
										$name . ': ' . $label
									);
								}
								?>
							</span>
						</div>
					<?php endforeach; ?>
				</div>
				<span class="bulcom-muted" style="margin-top:10px;display:block"><?php esc_html_e( 'Only couriers whose API returns a date are listed. The date shown at the checkout is a separate, per-courier setting in Couriers and zones.', 'bulcommerce' ); ?></span>
			<?php endif; ?>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	/** The tracking page's own screen: where to put the shortcode, and whether the page is in place. */
	/**
	 * The tracking e-mail: whether it goes out at all, and the words of every moment it can go out at.
	 *
	 * One letter per tab. Stacked, five letters of three fields each are three thousand pixels of
	 * scrolling to reach the last one, and the shop cannot see at a glance which of them are on; as
	 * tabs the screen is one screenful whatever the paid edition adds to it, and each tab carries a
	 * dot that says whether that letter is sent. The marks are chips under the text, and clicking one
	 * puts it where the cursor was, instead of a list to copy from by hand.
	 *
	 * The tab bar has to be printed before the panels, and whether there is a design tab at all is
	 * known only once the paid edition has drawn into it, so its fields are collected first.
	 */
	private static function render_tracking_mail(): void {
		$mail    = \BulCommerce\Shipping\Tracking\TrackingMail::all();
		$letters = \BulCommerce\Shipping\Tracking\TrackingMail::letters();
		$moments = \BulCommerce\Shipping\Tracking\TrackingMail::moments();
		$marks   = \BulCommerce\Shipping\Tracking\TrackingMail::tokens();
		$sample  = \BulCommerce\Shipping\Tracking\TrackingMail::sample();
		$suggested = \BulCommerce\Shipping\Tracking\TrackingMail::suggested_sender();
		$page    = \BulCommerce\Shipping\Tracking\TrackingPage::enabled() && \BulCommerce\Shipping\Tracking\TrackingPage::page_id() > 0;
		$on      = 'yes' === (string) ( $mail['enabled'] ?? 'no' );

		ob_start();
		/**
		 * Under the letters, where the paid edition puts the design of its own.
		 *
		 * @param array<string,mixed> $mail the stored settings
		 */
		do_action( 'bulcommerce_tracking_mail_settings', $mail );
		$design = trim( (string) ob_get_clean() );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bulcom_tracking_mail_save' ); ?>
			<input type="hidden" name="action" value="bulcom_tracking_mail_save">

			<div class="bulcom-savebar bulcom-savebar--top">
				<label class="bulcom-switch-inline">
					<input type="checkbox" class="bulcom-switch" name="enabled" value="yes" <?php checked( true, $on ); ?>>
					<span><strong><?php esc_html_e( 'Write to the buyer about the parcel', 'bulcommerce' ); ?></strong></span>
				</label>
				<span class="bulcom-muted bulcom-mail-hint"><?php esc_html_e( 'Each letter below has a switch of its own, and each is sent once per parcel.', 'bulcommerce' ); ?></span>
				<span class="bulcom-savebar__end"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></span>
			</div>

			<?php if ( ! $page ) : ?>
				<div class="bulcom-info" style="margin:0 0 14px">
					<span class="bulcom-info__icon">i</span>
					<div>
						<strong><?php esc_html_e( 'There is no tracking page of your own yet', 'bulcommerce' ); ?></strong>
						<p><?php esc_html_e( 'The letter still goes out. The button needs a page to open: all four free couriers - Econt, Speedy, BOX NOW and Pigeon Express - publish one for the single parcel, while Sameday, Европът and euShipments publish none, and there the letter carries the waybill number alone. With a page of your own every letter has a button, the buyer stays on your site and sees the order with the parcel.', 'bulcommerce' ); ?> <a href="<?php echo esc_url( self::settings_url( 'tracking' ) ); ?>"><?php esc_html_e( 'Set up the tracking page', 'bulcommerce' ); ?></a></p>
					</div>
				</div>
			<?php endif; ?>

			<div data-bulcom-tabs data-bulcom-sample="<?php echo esc_attr( (string) wp_json_encode( $sample ) ); ?>">
				<div class="bulcom-subtabs" role="tablist">
					<?php foreach ( $moments as $moment => $spec ) : ?>
						<button type="button" class="bulcom-subtab" role="tab" data-bulcom-tab="<?php echo esc_attr( $moment ); ?>">
							<span class="bulcom-subtab__dot<?php echo 'yes' === ( $letters[ $moment ]['on'] ?? 'no' ) ? ' is-on' : ''; ?>" data-bulcom-dot="<?php echo esc_attr( $moment ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( (string) ( $spec['tab'] ?? $spec['label'] ) ); ?>
						</button>
					<?php endforeach; ?>
					<?php if ( '' !== $design ) : ?>
						<button type="button" class="bulcom-subtab" role="tab" data-bulcom-tab="look"><?php esc_html_e( 'The look', 'bulcommerce' ); ?></button>
					<?php endif; ?>
				</div>

				<?php foreach ( $moments as $moment => $spec ) : ?>
					<?php $letter = $letters[ $moment ] ?? array( 'on' => 'no', 'subject' => '', 'heading' => '', 'body' => '' ); ?>
					<section data-bulcom-tabgroup="<?php echo esc_attr( $moment ); ?>" data-bulcom-marks>
						<div class="bulcom-mail-grid">
						<div>
						<label class="bulcom-inline-toggle">
							<span>
								<strong style="display:block;font-size:13px"><?php esc_html_e( 'Send this letter', 'bulcommerce' ); ?></strong>
								<span class="bulcom-muted" style="display:block"><?php echo esc_html( $spec['label'] ); ?></span>
							</span>
							<input type="checkbox" class="bulcom-switch" name="letters[<?php echo esc_attr( $moment ); ?>][on]" value="yes" data-bulcom-letter="<?php echo esc_attr( $moment ); ?>" <?php checked( 'yes', $letter['on'] ); ?>>
						</label>
						<div class="bulcom-mail-two">
							<div class="bulcom-field">
								<span class="bulcom-field__label"><?php esc_html_e( 'Subject', 'bulcommerce' ); ?></span>
								<input type="text" name="letters[<?php echo esc_attr( $moment ); ?>][subject]" value="<?php echo esc_attr( $letter['subject'] ); ?>">
							</div>
							<div class="bulcom-field">
								<span class="bulcom-field__label"><?php esc_html_e( 'Heading', 'bulcommerce' ); ?></span>
								<input type="text" name="letters[<?php echo esc_attr( $moment ); ?>][heading]" value="<?php echo esc_attr( $letter['heading'] ); ?>">
							</div>
						</div>
						<div class="bulcom-field" style="margin-top:10px">
							<span class="bulcom-field__label"><?php esc_html_e( 'The letter', 'bulcommerce' ); ?></span>
							<textarea name="letters[<?php echo esc_attr( $moment ); ?>][body]" rows="8"><?php echo esc_textarea( $letter['body'] ); ?></textarea>
						</div>
						<div class="bulcom-marks">
							<span class="bulcom-muted"><?php esc_html_e( 'Click to put it in:', 'bulcommerce' ); ?></span>
							<?php foreach ( $marks as $mark => $what ) : ?>
								<button type="button" class="bulcom-mark" data-bulcom-mark="<?php echo esc_attr( $mark ); ?>" title="<?php echo esc_attr( $what ); ?>"><?php echo esc_html( $mark ); ?></button>
							<?php endforeach; ?>
						</div>
						<p class="bulcom-muted bulcom-mail-foot"><?php esc_html_e( 'The button that follows the parcel is added under your text.', 'bulcommerce' ); ?></p>
						</div>
						<?php
						// The letter itself, drawn by the same code that sends it, with stand-in values.
						// What is typed changes the heading and the words inside it; the frame, the
						// button and (in the paid edition) the shop's own design come from there.
						?>
						<aside class="bulcom-mail-preview">
							<p class="bulcom-mail-preview__head"><?php esc_html_e( 'As the buyer sees it', 'bulcommerce' ); ?></p>
							<div class="bulcom-mail-preview__subject"><span><?php esc_html_e( 'Subject', 'bulcommerce' ); ?></span><strong data-bulcom-preview-subject><?php echo esc_html( \BulCommerce\Shipping\Tracking\TrackingMail::fill( $letter['subject'], $sample ) ); ?></strong></div>
							<iframe class="bulcom-mail-preview__frame" title="<?php esc_attr_e( 'The letter as the buyer sees it', 'bulcommerce' ); ?>" data-bulcom-preview-mail srcdoc="<?php echo esc_attr( \BulCommerce\Shipping\Tracking\TrackingMail::preview( $moment ) ); ?>"></iframe>
						</aside>
						</div>
					</section>
				<?php endforeach; ?>

				<?php if ( '' !== $design ) : ?>
					<section data-bulcom-tabgroup="look">
						<?php echo $design; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed and escaped by whoever drew it. ?>
					</section>
				<?php endif; ?>
			</div>

			<div class="bulcom-mail-two" style="max-width:660px;margin-top:16px">
				<div class="bulcom-field">
					<span class="bulcom-field__label"><?php esc_html_e( 'The letter comes from', 'bulcommerce' ); ?></span>
					<input type="text" name="from_name" value="<?php echo esc_attr( (string) ( $mail['from_name'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $suggested['name'] ); ?>">
				</div>
				<div class="bulcom-field">
					<span class="bulcom-field__label"><?php esc_html_e( 'and from this address', 'bulcommerce' ); ?></span>
					<input type="email" name="from_email" value="<?php echo esc_attr( (string) ( $mail['from_email'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $suggested['email'] ); ?>">
				</div>
			</div>
			<p class="bulcom-muted" style="max-width:660px;margin:6px 0 0">
				<?php esc_html_e( 'Left empty, the letter goes out as everything else from this site does - usually "WordPress" from an address nobody reads, which beside a letter about somebody\'s parcel reads like a mistake. The greyed-out words are what we suggest; writing them in is enough.', 'bulcommerce' ); ?>
			</p>
			<?php if ( \BulCommerce\Shipping\Tracking\TrackingMail::sender_is_foreign() ) : ?>
				<p class="bulcom-muted" style="max-width:660px;margin:6px 0 0">
					<strong><?php esc_html_e( 'This address is not on your own domain.', 'bulcommerce' ); ?></strong>
					<?php esc_html_e( 'A letter sent as a Gmail or Abv address from your own site fails the checks the receiving server makes (SPF and DKIM), which is the commonest reason a shop\'s letters land in spam. An address on your own domain passes them.', 'bulcommerce' ); ?>
				</p>
			<?php endif; ?>

			<div class="bulcom-field bulcom-mail-copy">
				<span class="bulcom-field__label"><?php esc_html_e( 'Send a copy to', 'bulcommerce' ); ?></span>
				<input type="email" name="copy_to" value="<?php echo esc_attr( (string) ( $mail['copy_to'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Optional', 'bulcommerce' ); ?>">
				<span class="bulcom-muted" style="display:block;margin-top:6px"><?php esc_html_e( 'A hidden copy of every letter, for a shop that wants to see what its buyers were sent.', 'bulcommerce' ); ?></span>
			</div>
		</form>
		<?php
	}

	/**
	 * Demo mode's own screen: the switch, the document it would draw, and every setting of another
	 * feature that this one quietly overrules.
	 *
	 * The list in the middle is the point of the screen. Demo mode does not change any of those
	 * settings - it stops the thing they all hang on, the issuing of a document - so a shop reading
	 * "the accountant gets a copy of every invoice: on" elsewhere needs one place that says plainly
	 * that no invoice is being issued at all. Each row keeps its own screen a click away.
	 */
	/**
	 * The series that have not given out a number yet, so their start can still be set.
	 *
	 * @return string[] series keys
	 */
	private static function open_series(): array {
		if ( ! Settings::documents_enabled() ) {
			return array();
		}
		$repository = new \BulCommerce\Documents\DocumentRepository();
		$open       = array();
		foreach ( array_keys( $repository->next_numbers() ) as $series ) {
			if ( 0 === $repository->count_in_series( (string) $series ) ) {
				$open[] = (string) $series;
			}
		}
		return $open;
	}

	private static function render_demo_mode(): void {
		$on         = \BulCommerce\Documents\DemoMode::on();
		$documents  = Settings::yes( 'documents' );
		$accountant = AccountantDigest::settings();
		$fiscal     = FiscalSettings::all();
		$repository = new \BulCommerce\Documents\DocumentRepository();
		$yes        = __( 'On', 'bulcommerce' );
		$no         = __( 'Off', 'bulcommerce' );
		$paused     = __( 'Nothing happens: there is no document', 'bulcommerce' );
		$rows       = array(
			array(
				'title' => __( 'Issue documents', 'bulcommerce' ),
				'state' => $documents ? $yes : $no,
				'now'   => $documents ? $paused : __( 'The whole documents side is off anyway', 'bulcommerce' ),
				'url'   => SettingsPage::section_url( 'documents' ),
			),
			array(
				'title' => __( 'Automatic issuing', 'bulcommerce' ),
				'state' => 'manual' === Settings::get( 'issue_on_status' ) ? __( 'By hand', 'bulcommerce' ) : $yes,
				'now'   => __( 'The order gets a note instead of a document, once', 'bulcommerce' ),
				'url'   => SettingsPage::section_url( 'documents' ),
			),
			array(
				'title' => __( 'Credit note when an order is cancelled or refunded', 'bulcommerce' ),
				'state' => Settings::yes( 'credit_note_on_cancel' ) ? $yes : $no,
				'now'   => $paused,
				'url'   => SettingsPage::section_url( 'documents' ),
			),
			array(
				'title' => __( 'Proforma for the buyer', 'bulcommerce' ),
				'state' => Settings::yes( 'customer_proforma' ) ? $yes : $no,
				'now'   => __( 'Not offered in the buyer\'s account', 'bulcommerce' ),
				'url'   => SettingsPage::section_url( 'documents' ),
			),
			array(
				'title' => __( 'Document as PDF in the order e-mails', 'bulcommerce' ),
				'state' => Settings::yes( 'email_attach_pdf' ) ? $yes : $no,
				'now'   => __( 'The e-mails go out as usual, with nothing attached', 'bulcommerce' ),
				'url'   => SettingsPage::section_url( 'documents' ),
			),
			array(
				'title' => __( 'Copies and the month for the accountant', 'bulcommerce' ),
				'state' => 'yes' === $accountant['enabled'] || 'yes' === $accountant['copy_invoice'] || 'yes' === $accountant['copy_credit_note'] ? $yes : $no,
				'now'   => __( 'Nothing to copy, and the month stays empty', 'bulcommerce' ),
				'url'   => AdminApp::url( ArchivePage::SLUG ),
			),
			array(
				'title' => __( 'Fiscal receipts', 'bulcommerce' ),
				'state' => 'yes' === $fiscal['enabled'] ? $yes : $no,
				'now'   => __( 'No receipt is printed on the device', 'bulcommerce' ),
				'url'   => SettingsPage::section_url( 'fiscal' ),
			),
			array(
				'title' => __( 'NRA audit file', 'bulcommerce' ),
				'state' => Settings::yes( 'nra_audit' ) ? $yes : $no,
				'now'   => __( 'The file is built from documents, so the period stays empty', 'bulcommerce' ),
				'url'   => AdminApp::url( NraAuditPage::SLUG ),
			),
			array(
				'title' => __( 'Microinvest export', 'bulcommerce' ),
				'state' => Settings::yes( 'microinvest_export' ) ? $yes : $no,
				'now'   => __( 'Nothing to export for the period', 'bulcommerce' ),
				'url'   => AdminApp::url( MicroinvestPage::SLUG ),
			),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bulcom_demo_save' ); ?>
			<input type="hidden" name="action" value="bulcom_demo_save">
			<label class="bulcom-inline-toggle" style="max-width:720px">
				<span>
					<strong style="display:block;font-size:13px"><?php esc_html_e( 'Demo mode', 'bulcommerce' ); ?></strong>
					<span class="bulcom-muted" style="display:block"><?php esc_html_e( 'Orders are taken as usual on both checkouts, and no invoice, sales document or credit note is issued. No number is taken, so the numbering stays exactly where it is for the first real sale.', 'bulcommerce' ); ?></span>
				</span>
				<input type="checkbox" class="bulcom-switch" name="demo" value="yes" <?php checked( $on ); ?>>
			</label>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php if ( $on && ! $documents ) : ?>
			<p class="bulcom-alert" style="margin:14px 0 0"><?php esc_html_e( 'Documents are switched off altogether, so demo mode changes nothing here. Switch documents on to try them out.', 'bulcommerce' ); ?></p>
		<?php endif; ?>
		<?php \BulCommerce\Documents\DemoMode::form(); ?>

		<h3 style="margin:26px 0 4px;font-size:15px"><?php esc_html_e( 'What demo mode overrules', 'bulcommerce' ); ?></h3>
		<p class="bulcom-muted" style="margin:0 0 12px;max-width:720px">
			<?php esc_html_e( 'These settings are left exactly as you set them. They all wait for a document to be issued, and while demo mode is on none is, so this is what each of them does meanwhile.', 'bulcommerce' ); ?>
		</p>
		<div class="bulcom-table-wrap">
			<table class="bulcom-table">
				<thead><tr><th><?php esc_html_e( 'Setting', 'bulcommerce' ); ?></th><th><?php esc_html_e( 'As you set it', 'bulcommerce' ); ?></th><th><?php echo esc_html( $on ? __( 'While demo mode is on', 'bulcommerce' ) : __( 'If demo mode is switched on', 'bulcommerce' ) ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['title'] ); ?></td>
						<td><span class="bulcom-badge<?php echo __( 'On', 'bulcommerce' ) === $row['state'] ? ' bulcom-badge--green' : ''; ?>"><?php echo esc_html( $row['state'] ); ?></span></td>
						<td class="bulcom-muted"><?php echo esc_html( $row['now'] ); ?></td>
						<td><a href="<?php echo esc_url( $row['url'] ); ?>"><?php esc_html_e( 'Open', 'bulcommerce' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="bulcom-muted" style="margin:12px 0 0;max-width:720px">
			<?php esc_html_e( 'Nothing else changes: the orders themselves, the couriers at the checkout, the waybills and their labels, the tracking and the cash on delivery all work as they always do. Documents issued before demo mode was switched on are kept and still open.', 'bulcommerce' ); ?>
		</p>

		<h3 style="margin:26px 0 4px;font-size:15px"><?php esc_html_e( 'The numbering, right now', 'bulcommerce' ); ?></h3>
		<p class="bulcom-muted" style="margin:0 0 12px;max-width:720px">
			<?php esc_html_e( 'This is where each series stands. A demo document takes no number, so these do not move while demo mode is on. A series that has not given out a number yet can still be started wherever you decide, on the numbering screen.', 'bulcommerce' ); ?>
		</p>
		<div class="bulcom-table-wrap">
			<table class="bulcom-table">
				<thead><tr><th><?php esc_html_e( 'Series', 'bulcommerce' ); ?></th><th><?php esc_html_e( 'Next number', 'bulcommerce' ); ?></th><th><?php esc_html_e( 'Issued so far', 'bulcommerce' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $repository->next_numbers() as $series => $next ) : ?>
					<?php $issued = $repository->count_in_series( (string) $series ); ?>
					<tr>
						<td><?php echo esc_html( \BulCommerce\Documents\DocumentType::series_label( (string) $series ) ); ?></td>
						<td><code><?php echo esc_html( \BulCommerce\Documents\DocumentType::format_number( (int) $next ) ); ?></code></td>
						<td><?php echo $issued > 0 ? esc_html( (string) $issued ) : '<span class="bulcom-badge bulcom-badge--green">' . esc_html__( 'Still open', 'bulcommerce' ) . '</span>'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if ( \BulCommerce\Install\NumberingCheck::pending() && Settings::documents_enabled() ) : ?>
			<p class="bulcom-alert" style="margin:12px 0 0;max-width:720px">
				<?php esc_html_e( 'A second pause is on as well: the numbering has not been confirmed yet, so no document would be issued even with demo mode off. Confirm it on the numbering screen when the starting numbers are right.', 'bulcommerce' ); ?>
				<a href="<?php echo esc_url( SettingsPage::section_url( 'documents' ) . '#numbering' ); ?>"><?php esc_html_e( 'Numbering', 'bulcommerce' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
		$bulcom_reset_count = \BulCommerce\Documents\TestDocumentsReset::count();
		$bulcom_reset_stop  = \BulCommerce\Documents\TestDocumentsReset::blockers();
		$bulcom_reset_last  = \BulCommerce\Documents\TestDocumentsReset::last();
		if ( $bulcom_reset_count > 0 || $bulcom_reset_last ) :
			?>
			<h3 style="margin:26px 0 4px;font-size:15px"><?php esc_html_e( 'Clear the test documents', 'bulcommerce' ); ?></h3>
			<p class="bulcom-muted" style="margin:0 0 12px;max-width:720px">
				<?php esc_html_e( 'If you tested before demo mode existed, those test orders took real numbers and locked the series. Here they can be deleted and the numbering opened again, so the first real document starts where you decide. The orders themselves are not touched - only the documents BulCommerce issued for them.', 'bulcommerce' ); ?>
			</p>
			<p class="bulcom-alert" style="margin:0 0 12px;max-width:720px">
				<?php esc_html_e( 'This cannot be undone, and it is yours to answer for: art. 116 of the VAT Act does not allow a document that really reached a buyer to be deleted. Use it only on a shop that has not sold anything yet.', 'bulcommerce' ); ?>
			</p>
			<?php if ( $bulcom_reset_last ) : ?>
				<p class="bulcom-muted" style="margin:0 0 12px">
					<?php
					printf(
						/* translators: 1: number of documents, 2: date and time, 3: user name */
						esc_html__( 'Last cleared: %1$d documents on %2$s by %3$s.', 'bulcommerce' ),
						(int) $bulcom_reset_last['count'],
						esc_html( $bulcom_reset_last['at'] ),
						esc_html( '' !== $bulcom_reset_last['user'] ? $bulcom_reset_last['user'] : '-' )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( $bulcom_reset_count > 0 && $bulcom_reset_stop ) : ?>
				<ul class="bulcom-muted" style="margin:0 0 12px;max-width:720px;list-style:disc;padding-left:18px">
					<?php foreach ( $bulcom_reset_stop as $bulcom_stop ) : ?>
						<li><?php echo esc_html( $bulcom_stop ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php elseif ( $bulcom_reset_count > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0">
					<?php wp_nonce_field( 'bulcom_demo_clear' ); ?>
					<input type="hidden" name="action" value="bulcom_demo_clear">
					<label>
						<?php
						printf(
							/* translators: %s: the word to type, e.g. DELETE */
							esc_html__( 'Type %s to confirm', 'bulcommerce' ),
							'<strong>' . esc_html( \BulCommerce\Documents\TestDocumentsReset::confirmation_word() ) . '</strong>'
						);
						?>
						<input type="text" name="confirm" style="width:160px" autocomplete="off" required>
					</label>
					<button class="bulcom-btn bulcom-btn--small" onclick="return confirm('<?php echo esc_js( sprintf( /* translators: %d: number of documents */ __( '%d documents will be deleted for good and the numbering will start over. Go on?', 'bulcommerce' ), $bulcom_reset_count ) ); ?>')">
						<?php
						printf(
							/* translators: %d: number of documents */
							esc_html__( 'Delete %d test documents and open the numbering', 'bulcommerce' ),
							(int) $bulcom_reset_count
						);
						?>
					</button>
				</form>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( ! $on && self::open_series() ) : ?>
			<p class="bulcom-alert" style="margin:12px 0 0">
				<?php esc_html_e( 'Demo mode is off and a series has not given out a number yet. This is the moment to set where it starts - continuing from your old software, or from a round number of your own. Once the first real document is issued the series is locked and cannot be renumbered.', 'bulcommerce' ); ?>
				<a href="<?php echo esc_url( SettingsPage::section_url( 'documents' ) . '#numbering' ); ?>"><?php esc_html_e( 'Set the starting number', 'bulcommerce' ); ?></a>
			</p>
		<?php else : ?>
			<p style="margin:12px 0 0"><a href="<?php echo esc_url( SettingsPage::section_url( 'documents' ) . '#numbering' ); ?>"><?php esc_html_e( 'Numbering', 'bulcommerce' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	private static function render_tracking(): void {
		$page = \BulCommerce\Shipping\Tracking\TrackingPage::page_id();
		?>
		<div class="bulcom-field" style="max-width:420px">
			<span class="bulcom-field__label"><?php esc_html_e( 'Shortcode', 'bulcommerce' ); ?></span>
			<code style="display:inline-block;padding:8px 12px;background:#f6f7f9;border-radius:8px;font-size:14px" data-bulcom-copy>[<?php echo esc_html( \BulCommerce\Shipping\Tracking\TrackingPage::SHORTCODE ); ?>]</code>
			<span class="bulcom-muted" style="display:block;margin-top:6px"><?php esc_html_e( 'Make a page (for example "Проследяване на пратка") and put this on it. The links in the order confirmation and in the account carry the order with them, so the page knows which parcel to follow.', 'bulcommerce' ); ?></span>
		</div>
		<p style="margin:14px 0 0">
			<?php if ( $page > 0 ) : ?>
				<span class="bulcom-badge bulcom-badge--green"><?php esc_html_e( 'The page is in place', 'bulcommerce' ); ?></span>
				<a href="<?php echo esc_url( (string) get_permalink( $page ) ); ?>" target="_blank" rel="noopener" style="margin-left:8px"><?php echo esc_html( get_the_title( $page ) ); ?></a>
			<?php else : ?>
				<span class="bulcom-badge"><?php esc_html_e( 'No page holds the shortcode yet', 'bulcommerce' ); ?></span>
			<?php endif; ?>
		</p>
		<p class="bulcom-muted" style="margin:14px 0 0;max-width:620px">
			<?php esc_html_e( 'What the page can show depends on the courier: Econt and Speedy report where the parcel is and when it is expected. The history is what the plugin has seen since you switched this on - the couriers answer with the parcel\'s state now, not with its past.', 'bulcommerce' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:18px">
			<?php wp_nonce_field( 'bulcom_tracking_save' ); ?>
			<input type="hidden" name="action" value="bulcom_tracking_save">
			<label class="bulcom-inline-toggle" style="max-width:620px">
				<span>
					<strong style="display:block;font-size:13px"><?php esc_html_e( 'Let buyers look an order up', 'bulcommerce' ); ?></strong>
					<span class="bulcom-muted" style="display:block"><?php esc_html_e( 'A form on the page: the order number and the e-mail it was placed with, for a buyer who no longer has the link. Both have to match, and repeated wrong answers from one place are stopped for a while.', 'bulcommerce' ); ?></span>
				</span>
				<input type="checkbox" class="bulcom-switch" name="lookup" value="yes" <?php checked( \BulCommerce\Shipping\Tracking\TrackingPage::lookup_allowed() ); ?>>
			</label>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	/**
	 * The order statuses to offer as "delivered", keyed as they are stored and labelled for reading.
	 *
	 * WooCommerce lists its own with their translated names. A shop without it has no such list and
	 * this screen is offered there on purpose - the withdrawal page finds a FluentCart order too - so
	 * the keys come from WithdrawalPage, which answers for both shops, each shown under its own name.
	 *
	 * @return array<string,string>
	 */
	private static function delivered_statuses(): array {
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			return wc_get_order_statuses();
		}
		$out = array();
		foreach ( \BulCommerce\Orders\Withdrawal\WithdrawalPage::status_keys() as $key ) {
			$out[ $key ] = ucfirst( str_replace( '-', ' ', $key ) );
		}
		return $out;
	}

	/** The withdrawal page's own screen: where to put the shortcode, the period, and which statuses count as delivered. */
	private static function render_withdrawal(): void {
		$page     = \BulCommerce\Orders\Withdrawal\WithdrawalPage::page_id();
		$days     = \BulCommerce\Orders\Withdrawal\WithdrawalPage::days();
		$chosen   = \BulCommerce\Orders\Withdrawal\WithdrawalPage::statuses();
		// A shop without WooCommerce has no wc_get_order_statuses() to list, and this screen is offered
		// there on purpose: the withdrawal page finds a FluentCart order too. The keys then come from
		// WithdrawalPage, which answers for both shops, and each is labelled by its own name.
		$statuses = self::delivered_statuses();
		?>
		<div class="bulcom-field" style="max-width:420px">
			<span class="bulcom-field__label"><?php esc_html_e( 'Shortcode', 'bulcommerce' ); ?></span>
			<code style="display:inline-block;padding:8px 12px;background:#f6f7f9;border-radius:8px;font-size:14px" data-bulcom-copy>[<?php echo esc_html( \BulCommerce\Orders\Withdrawal\WithdrawalPage::SHORTCODE ); ?>]</code>
			<span class="bulcom-muted" style="display:block;margin-top:6px"><?php esc_html_e( 'Make a page (for example "Отказ от договора") and put this on it. A buyer finds their order there by its number and the e-mail it was placed with - no account or link needed.', 'bulcommerce' ); ?></span>
		</div>
		<p style="margin:14px 0 0">
			<?php if ( $page > 0 ) : ?>
				<span class="bulcom-badge bulcom-badge--green"><?php esc_html_e( 'The page is in place', 'bulcommerce' ); ?></span>
				<a href="<?php echo esc_url( (string) get_permalink( $page ) ); ?>" target="_blank" rel="noopener" style="margin-left:8px"><?php echo esc_html( get_the_title( $page ) ); ?></a>
			<?php else : ?>
				<span class="bulcom-badge"><?php esc_html_e( 'No page holds the shortcode yet', 'bulcommerce' ); ?></span>
			<?php endif; ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:18px">
			<?php wp_nonce_field( 'bulcom_withdrawal_save' ); ?>
			<input type="hidden" name="action" value="bulcom_withdrawal_save">
			<div class="bulcom-field" style="max-width:160px">
				<label for="bulcom-withdrawal-days"><?php esc_html_e( 'Withdrawal period (days)', 'bulcommerce' ); ?></label>
				<input type="number" min="1" max="90" id="bulcom-withdrawal-days" name="days" value="<?php echo esc_attr( (string) $days ); ?>">
				<span class="bulcom-muted"><?php esc_html_e( 'Counted from the day the order reaches one of the statuses below (ЗЗП, чл. 50: 14 days).', 'bulcommerce' ); ?></span>
			</div>
			<p class="bulcom-eyebrow" style="margin:18px 0 8px"><?php esc_html_e( 'Which statuses count as "delivered"', 'bulcommerce' ); ?></p>
			<span class="bulcom-check-pills">
				<?php
				foreach ( $statuses as $key => $label ) {
					$key = preg_replace( '/^wc-/', '', (string) $key );
					self::check_pill( 'statuses[]', $key, in_array( $key, $chosen, true ), wp_strip_all_tags( $label ), wp_strip_all_tags( $label ) );
				}
				?>
			</span>
			<p class="bulcom-eyebrow" style="margin:18px 0 8px"><?php esc_html_e( 'The way in', 'bulcommerce' ); ?></p>
			<?php
			self::switch_row(
				\BulCommerce\Orders\Withdrawal\WithdrawalPage::footer_link(),
				sprintf(
					/* translators: %s: the words the link carries, as the law names them */
					__( 'A "%s" link in the footer of every page', 'bulcommerce' ),
					\BulCommerce\Orders\Withdrawal\WithdrawalPage::function_label()
				),
				__( 'Since 24 September 2026 (ЗЗП, чл. 52а) the withdrawal function must be visible and easy to reach for the whole period a buyer may withdraw in. Switch this off only if your own menu or footer already carries such a link.', 'bulcommerce' ),
				'footer_link'
			);
			?>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	private static function render_min_order(): void {
		$settings = MinimumOrder::settings();
		$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '€';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form">
			<?php wp_nonce_field( 'bulcom_min_order_save' ); ?>
			<input type="hidden" name="action" value="bulcom_min_order_save">
			<?php self::switch_row( 'yes' === $settings['enabled'], __( 'Refuse orders below the minimum', 'bulcommerce' ), __( 'The cart and the checkout say how much is missing; the order cannot be placed until the goods reach the amount.', 'bulcommerce' ) ); ?>
			<div class="bulcom-field" style="margin-top:14px;max-width:260px">
				<label for="bulcom-min-order-amount"><?php esc_html_e( 'Minimum order amount', 'bulcommerce' ); ?></label>
				<span style="display:flex;align-items:center;gap:8px">
					<input type="text" inputmode="decimal" id="bulcom-min-order-amount" name="amount" value="<?php echo esc_attr( $settings['amount'] ); ?>" placeholder="10.00" style="max-width:140px">
					<span><?php echo esc_html( $currency ); ?></span>
				</span>
				<span class="bulcom-muted"><?php esc_html_e( 'The goods as the buyer pays for them: with VAT, after discounts, without delivery.', 'bulcommerce' ); ?></span>
			</div>
			<div class="bulcom-field" style="margin-top:14px">
				<label for="bulcom-min-order-message"><?php esc_html_e( 'Message to the buyer', 'bulcommerce' ); ?></label>
				<textarea id="bulcom-min-order-message" name="message" class="large-text" rows="2" maxlength="300" style="height:62px" placeholder="<?php echo esc_attr( sprintf( /* translators: 1: the {minimum} token, 2: the {missing} token - shown as a placeholder example, not filled in */ __( 'The minimum order is %1$s. Add products for %2$s more to place the order.', 'bulcommerce' ), '{minimum}', '{missing}' ) ); ?>"><?php echo esc_textarea( $settings['message'] ); ?></textarea>
				<span class="bulcom-muted"><?php echo wp_kses( sprintf( /* translators: 1: the {minimum} token, 2: the {missing} token */ __( 'Shown on the cart and the checkout while the order is below the minimum - and in the bar below, in place of its own short line. Use %1$s and %2$s where the two amounts go. Empty uses the wording shown above as a placeholder.', 'bulcommerce' ), '<code>{minimum}</code>', '<code>{missing}</code>' ), array( 'code' => array() ) ); ?></span>
			</div>
			<div class="bulcom-field" style="margin-top:14px">
				<span class="bulcom-field__label"><?php esc_html_e( 'Progress bar colour', 'bulcommerce' ); ?></span>
				<label class="bulcom-inline-toggle" style="padding:6px 0">
					<span><?php esc_html_e( 'A colour of its own', 'bulcommerce' ); ?></span>
					<input type="checkbox" class="bulcom-switch" name="use_color" value="1" <?php checked( '' !== $settings['color'] ); ?>>
				</label>
				<div class="bulcom-colour-row">
					<label><input type="color" name="color" value="<?php echo esc_attr( $settings['color'] ?: '#2563eb' ); ?>"><span><?php esc_html_e( 'Fill', 'bulcommerce' ); ?></span></label>
				</div>
				<span class="bulcom-muted"><?php esc_html_e( 'Off: the bar the custom checkout draws for this follows the checkout\'s own accent colour, like the rest of it.', 'bulcommerce' ); ?></span>
			</div>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	private static function render_abroad(): void {
		$settings  = Abroad::settings();
		$available = Abroad::available();
		$names     = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		if ( ! $available ) :
			?>
			<div class="bulcom-check">
				<span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'info', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<div>
					<strong><?php esc_html_e( 'None of your switched-on couriers delivers outside Bulgaria yet.', 'bulcommerce' ); ?></strong>
					<p class="bulcom-muted" style="margin:4px 0 0"><?php echo esc_html( \BulCommerce\Edition::is_pro() ? __( 'euShipments delivers to the countries on your euShipments account; switch it on in the courier settings. Econt, Speedy, BOX NOW and Pigeon Express deliver in Bulgaria in this plugin.', 'bulcommerce' ) : __( 'Econt, Speedy, BOX NOW and Pigeon Express deliver in Bulgaria in this plugin. Delivery abroad with euShipments is part of BulCommerce Pro.', 'bulcommerce' ) ); ?></p>
				</div>
			</div>
			<?php
			return;
		endif;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form">
			<?php wp_nonce_field( 'bulcom_abroad_save' ); ?>
			<input type="hidden" name="action" value="bulcom_abroad_save">
			<?php self::switch_row( 'yes' === $settings['enabled'], __( 'Let buyers choose the country at checkout', 'bulcommerce' ), __( 'The checkout shows the country, with Bulgaria and the countries ticked here. With another country the couriers for Bulgaria are not offered and the buyer types the address; WooCommerce prices it through a shipping zone for that country, so add one with the courier that delivers there.', 'bulcommerce' ) ); ?>
			<p class="bulcom-eyebrow" style="margin:18px 0 8px"><?php esc_html_e( 'Countries', 'bulcommerce' ); ?></p>
			<div class="bulcom-addon-rows">
				<?php foreach ( $available as $code => $couriers ) : ?>
					<div class="bulcom-logo-row">
						<span class="bulcom-logo-row__text"><strong><?php echo esc_html( $names[ $code ] ?? $code ); ?></strong><span><?php echo esc_html( implode( ', ', $couriers ) ); ?></span></span>
						<?php self::check_pill( 'countries[]', $code, in_array( $code, $settings['countries'], true ), __( 'Sell there', 'bulcommerce' ), $names[ $code ] ?? $code ); ?>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	private static function render_cod_rules(): void {
		$settings = CodRules::settings();
		$couriers = CourierProfiles::enabled();
		if ( ! $couriers ) :
			?>
			<p class="bulcom-muted"><?php esc_html_e( 'No courier is switched on yet.', 'bulcommerce' ); ?></p>
			<?php
			return;
		endif;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-addon-form">
			<?php wp_nonce_field( 'bulcom_cod_rules_save' ); ?>
			<input type="hidden" name="action" value="bulcom_cod_rules_save">
			<?php self::switch_row( 'yes' === $settings['enabled'], __( 'Hide cash on delivery for the deliveries ticked below', 'bulcommerce' ), __( 'With the deliveries ticked here the buyer does not see cash on delivery and pays another way. Delivery to a parcel locker never offers cash on delivery anyway.', 'bulcommerce' ) ); ?>
			<p class="bulcom-eyebrow" style="margin:18px 0 8px"><?php esc_html_e( 'Without cash on delivery', 'bulcommerce' ); ?></p>
			<div class="bulcom-addon-rows">
				<?php foreach ( $couriers as $id => $profile ) : ?>
					<?php
					$chosen = $settings['rules'][ $id ] ?? array();
					$logo   = \BulCommerce\Shipping\Checkout\CourierBrand::logo( $id );
					?>
					<div class="bulcom-logo-row">
						<span class="bulcom-logo-row__thumb">
							<?php if ( '' !== $logo['url'] ) : ?>
								<img src="<?php echo esc_url( $logo['url'] ); ?>" alt="">
							<?php else : ?>
								<span style="color:<?php echo esc_attr( $logo['color'] ); ?>"><?php echo esc_html( $logo['text'] ); ?></span>
							<?php endif; ?>
						</span>
						<span class="bulcom-logo-row__text"><strong><?php echo esc_html( $profile->name() ); ?></strong>
							<?php if ( $profile->lockers_only() ) : ?>
								<span><?php esc_html_e( 'Parcel lockers: never with cash on delivery', 'bulcommerce' ); ?></span>
							<?php endif; ?>
						</span>
						<span class="bulcom-check-pills">
							<?php
							if ( ! $profile->lockers_only() && ! $profile->uses_wc_address() ) {
								self::check_pill( 'rules[' . $id . '][]', ShipmentRequest::TO_OFFICE, in_array( ShipmentRequest::TO_OFFICE, $chosen, true ), __( 'To an office', 'bulcommerce' ), $profile->name() . ': ' . __( 'No cash on delivery to an office', 'bulcommerce' ) );
							}
							self::check_pill( 'rules[' . $id . '][]', ShipmentRequest::TO_ADDRESS, in_array( ShipmentRequest::TO_ADDRESS, $chosen, true ), __( 'To an address', 'bulcommerce' ), $profile->name() . ': ' . __( 'No cash on delivery to an address', 'bulcommerce' ) );
							?>
						</span>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></div>
		</form>
		<?php
	}

	/** One add-on's settings on a screen of their own, with the way back to the list. */
	public function render_settings(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$key = sanitize_key( wp_unslash( $_GET['addon'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which add-on is shown.
		// Import / Export is not an add-on — it is a maintenance tool, reached from Help and
		// diagnostics — so it has no card to take a title and an on/off badge from.
		if ( 'import_export' === $key ) {
			AdminApp::open( HelpPage::SLUG );
			?>
			<p style="margin:0 0 12px"><a href="<?php echo esc_url( AdminApp::url( HelpPage::SLUG ) ); ?>">← <?php esc_html_e( 'Help and diagnostics', 'bulcommerce' ); ?></a></p>
			<section class="bulcom-card">
				<?php ImportExport::render(); // prints its own heading and explanation ?>
			</section>
			<?php
			AdminApp::close();
			return;
		}
		$item = in_array( $key, self::OWN_SETTINGS, true ) ? self::item( $key ) : null;
		AdminApp::open( self::SETTINGS_SLUG );
		?>
		<p style="margin:0 0 12px"><a href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>">← <?php esc_html_e( 'Add-ons', 'bulcommerce' ); ?></a></p>
		<?php if ( ! $item ) : ?>
			<section class="bulcom-card"><p><?php esc_html_e( 'This add-on has no settings of its own.', 'bulcommerce' ); ?></p></section>
		<?php else : ?>
			<section class="bulcom-card">
				<h2 style="display:flex;align-items:center;gap:9px;font-size:17px"><span class="bulcom-addon__icon" aria-hidden="true"><?php echo Icon::svg( $item['glyph'], 19 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php echo esc_html( $item['title'] ); ?>
				<?php
				if ( null !== $item['on'] ) :
					// a tool with no on/off (e.g. the backup screen) shows no badge
					?>
					<span class="bulcom-badge<?php echo $item['on'] ? ' bulcom-badge--green' : ''; ?>" style="margin-left:auto"><?php echo esc_html( $item['on'] ? __( 'On', 'bulcommerce' ) : __( 'Off', 'bulcommerce' ) ); ?></span><?php endif; ?></h2>
				<p class="bulcom-muted" style="margin:4px 0 14px"><?php echo esc_html( $item['desc'] ); ?></p>
				<?php
				if ( 'demo_mode' === $key ) {
					self::render_demo_mode();
				} elseif ( 'cart_drawer' === $key ) {
					self::render_cart_drawer();
				} elseif ( 'checkout_form' === $key ) {
					self::render_checkout_form();
				} elseif ( 'tracking' === $key ) {
					self::render_tracking();
				} elseif ( 'tracking_mail' === $key ) {
					self::render_tracking_mail();
				} elseif ( 'withdrawal' === $key ) {
					self::render_withdrawal();
				} elseif ( 'min_order' === $key ) {
					self::render_min_order();
				} elseif ( 'delivery_date' === $key ) {
					self::render_delivery_date();
				} elseif ( 'abroad' === $key ) {
					self::render_abroad();
				} elseif ( 'cod_rules' === $key ) {
					self::render_cod_rules();
				} elseif ( 'guard' === $key ) {
					GuardSettings::render();
				} elseif ( 'law' === $key ) {
					\BulCommerce\Compliance\LawChecks::render();
				} elseif ( 'backup' === $key ) {
					SettingsBackup::render();
				} else {
					RiskCheck::render_settings();
				}
				?>
			</section>
		<?php endif; ?>
		<?php
		AdminApp::close();
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$groups = self::groups();
		$counts = array( 'all' => 0, 'on' => 0, 'off' => 0 );
		foreach ( $groups as $group ) {
			foreach ( $group['items'] as $item ) {
				++$counts['all'];
				if ( null !== $item['on'] ) {
					++$counts[ $item['on'] ? 'on' : 'off' ];
				}
			}
		}
		AdminApp::open( self::SLUG );
		?>
		<section class="bulcom-card" data-bulcom-addons>
			<div class="bulcom-intro" style="align-items:center">
				<div>
					<h2 style="font-size:17px;display:flex;align-items:center;gap:9px"><span style="color:#2563eb;display:inline-flex" aria-hidden="true"><?php echo Icon::svg( 'sparkle', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Add-ons', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Switch features on with one click - their settings are next to each of them.', 'bulcommerce' ); ?></p>
				</div>
				<div class="bulcom-toolbar__end">
					<input type="search" placeholder="<?php esc_attr_e( 'Search add-ons', 'bulcommerce' ); ?>" style="width:210px" data-bulcom-addon-search aria-label="<?php esc_attr_e( 'Search add-ons', 'bulcommerce' ); ?>">
					<span class="bulcom-seg-group">
						<button type="button" class="bulcom-seg is-active" data-bulcom-addon-filter="all"><?php esc_html_e( 'All', 'bulcommerce' ); ?> <small><?php echo esc_html( (string) $counts['all'] ); ?></small></button>
						<button type="button" class="bulcom-seg" data-bulcom-addon-filter="on"><?php esc_html_e( 'On', 'bulcommerce' ); ?> <small><?php echo esc_html( (string) $counts['on'] ); ?></small></button>
						<button type="button" class="bulcom-seg" data-bulcom-addon-filter="off"><?php esc_html_e( 'Off', 'bulcommerce' ); ?> <small><?php echo esc_html( (string) $counts['off'] ); ?></small></button>
					</span>
				</div>
			</div>
			<?php // The headings as a filter: twenty-nine cards is more than a screen, and scrolling for the one group you came for is the thing people do here most. ?>
			<div class="bulcom-addon-cats">
				<button type="button" class="bulcom-chip is-active" data-bulcom-addon-cat="all"><?php esc_html_e( 'All', 'bulcommerce' ); ?> <small><?php echo esc_html( (string) $counts['all'] ); ?></small></button>
				<?php foreach ( $groups as $cat_key => $cat ) : ?>
					<button type="button" class="bulcom-chip" data-bulcom-addon-cat="<?php echo esc_attr( $cat_key ); ?>"><?php echo esc_html( $cat['title'] ); ?> <small><?php echo esc_html( (string) count( $cat['items'] ) ); ?></small></button>
				<?php endforeach; ?>
			</div>
			<p class="bulcom-empty" data-bulcom-addon-empty hidden><?php esc_html_e( 'Nothing matches. Clear the search, or choose another heading.', 'bulcommerce' ); ?></p>
		</section>

		<?php foreach ( $groups as $group_key => $group ) : ?>
			<?php $on_count = count( array_filter( $group['items'], static fn( $i ) => true === $i['on'] ) ); ?>
			<div data-bulcom-addon-group data-bulcom-group-key="<?php echo esc_attr( $group_key ); ?>">
				<div class="bulcom-divider-title"><h3><?php echo esc_html( $group['title'] ); ?></h3><span class="bulcom-count"><?php echo esc_html( sprintf( /* translators: 1: on, 2: total */ __( '%1$d of %2$d on', 'bulcommerce' ), $on_count, count( array_filter( $group['items'], static fn( $i ) => null !== $i['on'] ) ) ) ); ?></span></div>
				<?php
				if ( ! empty( $group['note'] ) ) :
					?>
					<p class="bulcom-muted" style="margin:-2px 0 10px"><?php echo esc_html( $group['note'] ); ?></p><?php endif; ?>
				<div class="bulcom-addon-list">
					<?php foreach ( $group['items'] as $key => $item ) : ?>
						<?php
						// A card is a sales pitch only while the shop cannot use it. Owning Pro and still being
						// shown a padlock and "See BulCommerce Pro" reads as "you do not have this" - and one of
						// these cards sent a paying customer to the shop to buy what they had already bought.
						// The badge stays either way: a Pro feature is still a Pro feature once you own it.
						$item['pro'] = ! empty( $item['pro'] ) && ! \BulCommerce\Edition::is_pro();
						?>
						<div class="bulcom-addon<?php echo $item['on'] ? ' is-on' : ''; ?>" data-bulcom-addon="<?php echo esc_attr( null === $item['on'] ? 'tool' : ( $item['on'] ? 'on' : 'off' ) ); ?>" data-search="<?php echo esc_attr( mb_strtolower( $item['title'] . ' ' . $item['desc'] ) ); ?>">
							<span class="bulcom-addon__icon" aria-hidden="true"><?php echo Icon::svg( $item['glyph'], 19 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<div class="bulcom-addon__text">
								<div class="bulcom-addon__title">
								<?php
								if ( ! empty( $item['locked'] ) || ! empty( $item['pro'] ) ) :
									?>
									<span class="bulcom-addon__lock" aria-hidden="true" style="color:#94a3b8;display:inline-flex;vertical-align:-3px;margin-right:5px"><?php echo Icon::svg( 'lock', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php endif; ?><?php echo esc_html( $item['title'] ); ?>
									<?php
									if ( ! empty( $item['tag'] ) ) :
										?>
										<?php
										// A paid feature is marked apart from a free one: telling them apart is the point of this page,
										// and one green badge for "Безплатно", "Pro" and "Бета" alike said nothing. Keyed to the tag,
										// not to whether the card is locked: the paid edition replaces these cards with working ones
										// that carry no lock, and a Pro feature stays a Pro feature once you own it.
										?>
									<span class="bulcom-badge <?php echo __( 'Pro', 'bulcommerce' ) === $item['tag'] ? 'bulcom-badge--blue' : 'bulcom-badge--green'; ?>"><?php echo esc_html( $item['tag'] ); ?></span><?php endif; ?></div>
								<div class="bulcom-addon__desc"><?php echo esc_html( $item['desc'] ); ?></div>
							</div>
							<?php if ( ! empty( $item['pro'] ) ) : ?>
								<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="<?php echo esc_url( $item['settings'] ); ?>" target="_blank" rel="noopener"><?php echo Icon::svg( 'lock', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'See BulCommerce Pro', 'bulcommerce' ); ?></a>
							<?php elseif ( ! empty( $item['locked'] ) ) : ?>
								<button type="button" class="bulcom-btn bulcom-btn--soft bulcom-btn--small" data-bulcom-open="bulcom-connect-account"><?php echo Icon::svg( 'lock', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php esc_html_e( 'Activate free', 'bulcommerce' ); ?></button>
							<?php elseif ( ! empty( $item['soon'] ) ) : ?>
								<?php // Announced, not built: it says so and has nothing to open or switch. ?>
								<span class="bulcom-addon__state"><?php esc_html_e( 'Coming soon', 'bulcommerce' ); ?></span>
							<?php elseif ( null === $item['on'] ) : ?>
								<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="<?php echo esc_url( $item['settings'] ); ?>"><?php esc_html_e( 'Open', 'bulcommerce' ); ?> →</a>
							<?php else : ?>
								<span class="bulcom-addon__state"><?php echo esc_html( ! empty( $item['partial'] ) ? __( 'Partly on', 'bulcommerce' ) : ( $item['on'] ? __( 'On', 'bulcommerce' ) : __( 'Off', 'bulcommerce' ) ) ); ?></span>
								<?php if ( $item['on'] ) : // Settings only while on — turning it on from the switch opens the setup when one is needed. ?>
									<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="<?php echo esc_url( $item['settings'] ); ?>"><?php echo Icon::svg( 'settings', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php echo esc_html( in_array( $key, array( 'microinvest', 'nra' ), true ) ? __( 'Open', 'bulcommerce' ) : __( 'Settings', 'bulcommerce' ) ); ?></a>
								<?php endif; ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php wp_nonce_field( 'bulcom_addon_toggle' ); ?>
									<input type="hidden" name="action" value="bulcom_addon_toggle">
									<input type="hidden" name="addon" value="<?php echo esc_attr( $key ); ?>">
									<input type="hidden" name="on" value="<?php echo $item['on'] ? '' : '1'; ?>">
									<input type="checkbox" class="bulcom-switch" <?php checked( $item['on'] ); ?> data-bulcom-autosubmit aria-label="<?php echo esc_attr( $item['title'] ); ?>">
									<noscript><button class="bulcom-btn bulcom-btn--small"><?php echo esc_html( $item['on'] ? __( 'Turn off', 'bulcommerce' ) : __( 'Turn on', 'bulcommerce' ) ); ?></button></noscript>
								</form>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>

		<?php if ( ! \BulCommerce\Account\FreeLicense::has_network_key() ) : ?>
			<div class="bulcom-modal" id="bulcom-connect-account" hidden data-bulcom-modal>
				<div class="bulcom-modal__box" role="dialog" aria-modal="true" aria-labelledby="bulcom-connect-account-title">
					<div class="bulcom-modal__head">
						<div>
							<h2 id="bulcom-connect-account-title"><?php esc_html_e( 'Activate the free BulCommerce services', 'bulcommerce' ); ?></h2>
							<p class="bulcom-muted" style="margin-top:4px"><?php esc_html_e( 'BulCommerce Guard and the settings backup run on the BulCommerce network. Register on the BulCommerce site - it is free - and paste the licence key you receive.', 'bulcommerce' ); ?></p>
						</div>
						<button type="button" class="bulcom-link-btn" data-bulcom-close aria-label="<?php esc_attr_e( 'Close', 'bulcommerce' ); ?>"><?php echo Icon::svg( 'x', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></button>
					</div>
					<div class="bulcom-modal__body">
						<p style="margin:0 0 14px"><a class="bulcom-btn bulcom-btn--soft" href="<?php echo esc_url( \BulCommerce\Account\FreeLicense::register_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Register for free', 'bulcommerce' ); ?> →</a></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'bulcom_account_activate' ); ?>
							<input type="hidden" name="action" value="bulcom_account_activate">
							<div class="bulcom-field">
								<label for="bulcom-connect-key"><?php esc_html_e( 'Free licence key', 'bulcommerce' ); ?></label>
								<input id="bulcom-connect-key" type="text" name="license_key" autocomplete="off" spellcheck="false" placeholder="FREE-XXXXXXXX" required style="max-width:100%;font-family:ui-monospace,Menlo,monospace">
							</div>
							<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Activate', 'bulcommerce' ); ?></button></div>
						</form>
					</div>
				</div>
			</div>
		<?php endif; ?>
		<?php
		AdminApp::close();
	}
}
