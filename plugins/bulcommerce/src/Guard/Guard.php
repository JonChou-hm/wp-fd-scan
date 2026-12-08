<?php
/**
 * BulCommerce Guard — cash-on-delivery risk check against the shared network.
 *
 * WHERE SETTINGS LIVE: one option, `bulcom_guard` (an array), holds every
 * setting below. The check result for an order is cached on the order in the
 * `_bulcom_guard` meta, and per phone (for a short time) in a transient keyed
 * by the phone and the threshold, so repeated Store-API draft updates and the
 * orders-list column do not call the network again.
 *
 * Guard never keeps a phone locally beyond that transient, never blocks the
 * checkout on a network error (fail-open), and never shows the full phone.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Guard;

use BulCommerce\Risk\NepostopClient;
use BulCommerce\Support\Alerts;
use BulCommerce\Support\RateLimit;

final class Guard {

	public const OPTION = GuardOptions::OPTION;
	public const META   = '_bulcom_guard';
	public const NOTED  = '_bulcom_guard_noted';

	private ?GuardResult $pending = null;

	/** The answer is GuardOptions'; this stays because much of the plugin already asks it here. */
	public static function settings(): array {
		return GuardOptions::settings();
	}

	/** @param mixed $input */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$licence = trim( sanitize_text_field( (string) ( $input['license_key'] ?? '' ) ) );
		$text    = static fn( string $key ): string => mb_substr( trim( sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) ) ), 0, 300 );
		return array(
			'enabled'          => \BulCommerce\Settings::ticked( $input['enabled'] ?? '' ) ? 'yes' : 'no',
			'license_key'      => $licence, // the field shows the saved key, so save exactly what is submitted (empty clears it)
			'threshold'        => (string) max( 0, min( 100, absint( $input['threshold'] ?? 20 ) ) ),
			'block'            => \BulCommerce\Settings::ticked( $input['block'] ?? '' ) ? 'yes' : 'no',
			'remove_cod'       => \BulCommerce\Settings::ticked( $input['remove_cod'] ?? '' ) ? 'yes' : 'no',
			'report_allow_cod' => \BulCommerce\Settings::ticked( $input['report_allow_cod'] ?? '' ) ? 'yes' : 'no',
			'block_message'    => $text( 'block_message' ),
			'popup'            => \BulCommerce\Settings::ticked( $input['popup'] ?? '' ) ? 'yes' : 'no',
			'popup_text'       => $text( 'popup_text' ),
			'report'           => \BulCommerce\Settings::ticked( $input['report'] ?? '' ) ? 'yes' : 'no',
			'insight'          => \BulCommerce\Settings::ticked( $input['insight'] ?? '' ) ? 'yes' : 'no',
		);
	}

	/** Demo phones that are always risky, so the shop can test the blocking without touching a real customer. */
	public const TEST_PHONES = array( '0888888888', '0888000000' );

	/** The message shown at the checkout when cash on delivery is stopped (editable, with a default). */
	public static function block_message(): string {
		$text = trim( self::settings()['block_message'] );
		return '' !== $text ? $text : __( 'Cash on delivery is not available for this order. Please choose another payment method.', 'bulcommerce' );
	}

	/** The pop-up text (editable); falls back to the block message. */
	public static function popup_text(): string {
		$text = trim( self::settings()['popup_text'] );
		return '' !== $text ? $text : self::block_message();
	}

	/** Phones the shop reported as a problem (hashed, never stored in the clear). */
	private static function reported_hashes(): array {
		$stored = get_option( 'bulcom_guard_reported', array() );
		return is_array( $stored ) ? $stored : array();
	}

	/** Add a phone to the shop's own "reported" list; kept as a hash. */
	public static function remember_reported( string $phone ): void {
		$mobile = NepostopClient::mobile( $phone );
		if ( null === $mobile ) {
			return;
		}
		$hashes = self::reported_hashes();
		$hash   = md5( $mobile );
		if ( ! in_array( $hash, $hashes, true ) ) {
			$hashes[] = $hash;
			update_option( 'bulcom_guard_reported', array_slice( $hashes, -2000 ), false ); // bounded
		}
	}

	/** Has the shop reported this phone as a problem (regardless of the "keep cash on delivery" setting)? */
	public static function was_reported( string $phone ): bool {
		$mobile = NepostopClient::mobile( $phone );
		return null !== $mobile && in_array( md5( $mobile ), self::reported_hashes(), true );
	}

	/** Remove a phone from the shop's "reported" list (e.g. on the buyer's GDPR erase). */
	public static function forget_reported( string $phone ): void {
		$mobile = NepostopClient::mobile( $phone );
		if ( null === $mobile ) {
			return;
		}
		$hashes = array_values( array_diff( self::reported_hashes(), array( md5( $mobile ) ) ) );
		update_option( 'bulcom_guard_reported', $hashes, false );
	}

	/** The shop reported this phone and it has not been given cash on delivery back. */
	private static function is_reported( ?string $mobile ): bool {
		return null !== $mobile && 'yes' !== self::settings()['report_allow_cod'] && in_array( md5( $mobile ), self::reported_hashes(), true );
	}

	/** The answer is GuardOptions'; this stays because much of the plugin already asks it here. */
	public static function license_key(): string {
		return GuardOptions::license_key();
	}

	/** The answer is GuardOptions'; this stays because much of the plugin already asks it here. */
	public static function domain(): string {
		return GuardOptions::domain();
	}

	/** The answer is GuardOptions'; this stays because much of the plugin already asks it here. */
	public static function enabled(): bool {
		return GuardOptions::enabled();
	}

	public function register_setting(): void {
		register_setting( 'bulcom_guard_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( self::class, 'sanitize' ) ) );
	}

	/** The "Test" button in the settings: check the licence key against the network. */
	public function ajax_verify(): void {
		check_ajax_referer( 'bulcom_guard_verify' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bulcommerce' ) ), 403 );
		}
		$key = trim( sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) );
		if ( '' === $key ) {
			$key = self::license_key(); // the field was left on its saved value
		}
		if ( '' === $key ) {
			wp_send_json_success( array( 'status' => 'invalid', 'message' => __( 'Enter your licence key first.', 'bulcommerce' ) ) );
		}
		$result   = ( new GuardApi( $key, self::domain() ) )->verify();
		$messages = array(
			'ok'          => __( 'The key works - connected to the network.', 'bulcommerce' ),
			'invalid'     => __( 'The network did not accept this licence key.', 'bulcommerce' ),
			'unreachable' => __( 'The network could not be reached - try again in a moment.', 'bulcommerce' ),
		);
		$message = $messages[ $result['status'] ] ?? $messages['unreachable'];
		$detail  = trim( (string) ( $result['message'] ?? '' ) );
		// For a rejected key add the network's own reason (e.g. "Domain not activated"), which is actionable.
		if ( 'invalid' === $result['status'] && '' !== $detail ) {
			$message .= ' (' . $detail . ')';
		}
		wp_send_json_success( array( 'status' => $result['status'], 'message' => $message ) );
	}

	/**
	 * Look a phone up in the network. Validates it is a Bulgarian mobile, caches
	 * the answer per phone + threshold, and rate-limits so no visitor can read the
	 * history out through the shop. A failure is "unknown" and never blocks.
	 */
	public function check( string $phone ): GuardResult {
		$mobile = NepostopClient::mobile( $phone );
		$masked = self::mask( $mobile ?? $phone );
		if ( null === $mobile ) {
			return GuardResult::unknown( $masked, __( 'not a Bulgarian mobile number', 'bulcommerce' ) );
		}
		if ( in_array( $mobile, self::TEST_PHONES, true ) ) {
			return GuardResult::flagged( $masked, __( 'Test number - always treated as risky.', 'bulcommerce' ) );
		}
		if ( self::is_reported( $mobile ) ) {
			return GuardResult::flagged( $masked, __( 'You reported this customer.', 'bulcommerce' ) );
		}
		$threshold = (int) self::settings()['threshold'];
		$cache     = 'bulcom_guard_' . md5( $mobile . '|' . $threshold );
		$cached    = get_transient( $cache );
		if ( is_array( $cached ) ) {
			return GuardResult::from_array( $cached );
		}
		$session = function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get_customer_id() : '';
		if ( ! RateLimit::hit( array( 'guard:session:' . $session => 10, 'guard:ip:' . RateLimit::client_ip() => 20, 'guard:all' => 500 ) ) ) {
			return GuardResult::unknown( $masked, __( 'too many checks in a short time', 'bulcommerce' ) );
		}
		$answer = ( new GuardApi( self::license_key(), self::domain() ) )->check( $phone );
		if ( null === $answer ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( 'BulCommerce Guard: the network could not be reached.', array( 'source' => 'bulcommerce-guard' ) );
			}
			$unknown = GuardResult::unknown( $masked, __( 'the network is unavailable', 'bulcommerce' ) );
			// Cache the "unavailable" verdict briefly so a run of checkout refreshes during an outage does
			// not each make a fresh blocking request (and burn the rate limit); it retries within minutes.
			set_transient( $cache, $unknown->to_array(), 2 * MINUTE_IN_SECONDS );
			return $unknown;
		}
		$result = GuardResult::from_answer( $answer, $threshold, $masked );
		set_transient( $cache, $result->to_array(), HOUR_IN_SECONDS );
		return $result;
	}

	/** A phone shown to a human: keep the first four and the last three digits. */
	/** The number as a value to compare, never as the number: the site's own salt, so it travels nowhere. */
	private static function phone_hash( string $phone ): string {
		$mobile = (string) NepostopClient::mobile( $phone );
		return '' === $mobile ? '' : hash_hmac( 'sha256', $mobile, wp_salt( 'nonce' ) );
	}

	public static function mask( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone ) ?? '';
		return strlen( $digits ) >= 8 ? substr( $digits, 0, 4 ) . str_repeat( '*', strlen( $digits ) - 7 ) . substr( $digits, -3 ) : '***';
	}

	/**
	 * Whether this telephone is refused cash on delivery, for a checkout outside the WooCommerce
	 * hooks (FluentCart's gateway gate). Same answer, same cache, one place deciding it.
	 */
	public function refuses_cod( string $phone ): bool {
		return '' !== trim( $phone ) && self::blocks_cod( $this->check( $phone ) );
	}

	private static function blocks_cod( GuardResult $result ): bool {
		return $result->is_risky() && 'yes' === self::settings()['block'];
	}

	/**
	 * Take cash on delivery off the checkout for a risky customer, so the option
	 * simply is not offered rather than erroring when they try to place the order.
	 * The phone comes from the checkout the customer is filling in; the check is
	 * cached, so this costs no extra network call once looked up.
	 *
	 * @param array<string,\WC_Payment_Gateway> $gateways
	 * @return array<string,\WC_Payment_Gateway>
	 */
	public function filter_gateways( $gateways ) {
		if ( ! is_array( $gateways ) || ! isset( $gateways['cod'] ) ) {
			return $gateways;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways; // building the list in wp-admin, not at a live checkout
		}
		$phone = self::checkout_phone();
		if ( '' === $phone ) {
			return $gateways; // no phone yet — nothing to judge, leave every option in place
		}
		if ( $this->check( $phone )->is_risky() ) {
			unset( $gateways['cod'] );
		}
		return $gateways;
	}

	/** The billing phone of the checkout being filled in right now, across both the classic and block flows. */
	private static function checkout_phone(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only: the value only looks up a risk score, it changes nothing.
		if ( isset( $_POST['post_data'] ) ) { // classic checkout's update_order_review sends the serialised form
			parse_str( sanitize_text_field( wp_unslash( (string) $_POST['post_data'] ) ), $form );
			if ( ! empty( $form['billing_phone'] ) ) {
				return sanitize_text_field( (string) $form['billing_phone'] );
			}
		}
		if ( ! empty( $_POST['billing_phone'] ) ) {
			return sanitize_text_field( wp_unslash( (string) $_POST['billing_phone'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// Block checkout: the address the buyer has typed is kept on the customer session.
		if ( function_exists( 'WC' ) && WC()->customer ) {
			$phone = (string) WC()->customer->get_billing_phone();
			if ( '' === $phone && method_exists( WC()->customer, 'get_shipping_phone' ) ) {
				$phone = (string) WC()->customer->get_shipping_phone();
			}
			return $phone;
		}
		return '';
	}

	/**
	 * @param array     $data
	 * @param \WP_Error $errors
	 */
	public function classic_validation( $data, $errors ): void {
		$this->pending = null;
		if ( 'cod' !== ( $data['payment_method'] ?? '' ) || ! $errors instanceof \WP_Error || $errors->has_errors() ) {
			return;
		}
		$this->pending = $this->check( (string) ( $data['billing_phone'] ?? '' ) );
		if ( ! $this->pending->is_risky() ) {
			return;
		}
		// The buyer never learns why or sees the phone; the merchant gets the detail on the order.
		if ( self::blocks_cod( $this->pending ) ) {
			$errors->add( 'validation', self::block_message(), array( 'id' => 'payment_method' ) );
		}
		if ( 'yes' === self::settings()['popup'] ) {
			wc_add_notice( self::popup_text(), 'notice' ); // the pop-up script turns this into a modal
		}
	}

	/** @param \WC_Order $order */
	public function attach( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( $this->pending ) {
			$order->update_meta_data( self::META, $this->pending->to_array() );
		} else {
			$order->delete_meta_data( self::META );
			$order->delete_meta_data( self::NOTED );
		}
	}

	public function classic_processed( $order_id, $posted = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->announce( $order );
		}
		$this->pending = null;
	}

	/**
	 * @param \WC_Order        $order
	 * @param \WP_REST_Request $request
	 */
	public function blocks( $order, $request ): void {
		if ( ! $order instanceof \WC_Order || ( $request instanceof \WP_REST_Request && 'POST' !== $request->get_method() ) ) {
			return; // only "Place order", not the draft updates while the buyer fills in the form
		}
		$method = $request instanceof \WP_REST_Request ? (string) ( $request['payment_method'] ?? '' ) : '';
		if ( 'cod' !== ( '' !== $method ? $method : $order->get_payment_method() ) ) {
			$order->delete_meta_data( self::META );
			$order->delete_meta_data( self::NOTED );
			return;
		}
		// Matched on the whole number, not on how it is shown. The mask keeps the first four digits and
		// the last three, so 0888111999 and 0888222999 read the same: a place-order attempt that failed
		// validation left a clean verdict on the draft order, and a second attempt within the hour with a
		// different number of the same shape inherited it - cash on delivery allowed for a buyer Guard
		// would have refused. The hash is of the number, never the number, and a verdict stored before
		// this existed carries none, so it is simply checked again.
		$previous = $order->get_meta( self::META );
		$hash     = self::phone_hash( (string) $order->get_billing_phone() );
		$result   = is_array( $previous ) && GuardResult::UNKNOWN !== ( $previous['level'] ?? '' ) && '' !== $hash && hash_equals( (string) ( $previous['phone_hash'] ?? '' ), $hash ) && ( time() - (int) ( $previous['checked_at'] ?? 0 ) ) < HOUR_IN_SECONDS
			? GuardResult::from_array( $previous )
			: $this->check( (string) $order->get_billing_phone() );
		$order->update_meta_data( self::META, $result->to_array() + array( 'phone_hash' => $hash ) );
		if ( self::blocks_cod( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'bulcom_guard_risk', esc_html( self::block_message() ), 400 );
		}
	}

	/** Order note always; an admin alert for a risky order that was not blocked. */
	public function announce( $order ): void {
		if ( ! $order instanceof \WC_Order || ! is_array( $order->get_meta( self::META ) ) || $order->get_meta( self::NOTED ) ) {
			return;
		}
		$result = GuardResult::from_array( $order->get_meta( self::META ) );
		$order->add_order_note( '[BulCommerce Guard] ' . $result->summary() );
		$order->update_meta_data( self::NOTED, 'yes' );
		$order->save();
		if ( $result->is_risky() && 'yes' !== self::settings()['block'] ) {
			Alerts::raise( sprintf( /* translators: %s: summary */ __( 'Guard flagged a cash-on-delivery order: %s Confirm with the customer before shipping.', 'bulcommerce' ), $result->summary() ), $order );
		}
	}

	/** The pop-up: a tiny script turns the checkout notice into a dismissible modal. */
	public function popup_assets(): void {
		if ( 'yes' !== self::settings()['popup'] || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$handle = 'bulcom-guard';
		wp_register_script( $handle, false, array(), BULCOMMERCE_VERSION, true );
		wp_enqueue_script( $handle );
		$css = '@keyframes bulcom-guard-in{from{opacity:0;transform:translateY(10px) scale(.97)}to{opacity:1;transform:none}}'
			. '#bulcom-guard-modal{position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;padding:16px}'
			. '#bulcom-guard-modal .bg-card{background:#fff;max-width:430px;width:100%;box-sizing:border-box;border-radius:16px;padding:26px;box-shadow:0 20px 60px rgba(15,23,42,.28);animation:bulcom-guard-in .18s ease-out}'
			. '#bulcom-guard-modal .bg-ico{width:46px;height:46px;border-radius:50%;background:#fee2e2;color:#b91c1c;display:flex;align-items:center;justify-content:center;margin:0 auto 16px}'
			. '#bulcom-guard-modal .bg-msg{margin:0 0 22px;font-size:15px;line-height:1.55;color:#0f172a;text-align:center}'
			. '#bulcom-guard-modal .bg-actions{display:flex}'
			. '#bulcom-guard-modal .bg-ok{width:100%;border:0;border-radius:10px;background:#2563eb;color:#fff;padding:12px 28px;font:inherit;font-weight:600;font-size:14.5px;line-height:1.3;cursor:pointer;transition:background-color .15s,box-shadow .15s,transform .05s}'
			. '#bulcom-guard-modal .bg-ok:hover{background:#1d4ed8}'
			. '#bulcom-guard-modal .bg-ok:focus-visible{outline:none;box-shadow:0 0 0 3px rgba(37,99,235,.4)}'
			. '#bulcom-guard-modal .bg-ok:active{background:#1e40af;transform:translateY(1px)}';
		$icon = \BulCommerce\Admin\Icon::svg( 'alert', 24 );
		$js = '(function(){var CSS=' . wp_json_encode( $css ) . ',ICON=' . wp_json_encode( $icon ) . ',msg=' . wp_json_encode( self::popup_text() ) . ',ok=' . wp_json_encode( __( 'OK', 'bulcommerce' ) ) . ',seen=false;'
			. 'function style(){if(document.getElementById("bulcom-guard-style"))return;var s=document.createElement("style");s.id="bulcom-guard-style";s.textContent=CSS;document.head.appendChild(s);}'
			. 'function show(){if(document.getElementById("bulcom-guard-modal"))return;style();'
			. 'var o=document.createElement("div");o.id="bulcom-guard-modal";o.setAttribute("role","dialog");o.setAttribute("aria-modal","true");'
			. 'var b=document.createElement("div");b.className="bg-card";'
			. 'var ic=document.createElement("div");ic.className="bg-ico";ic.innerHTML=ICON;b.appendChild(ic);'
			. 'var p=document.createElement("p");p.className="bg-msg";p.textContent=msg;b.appendChild(p);'
			. 'var row=document.createElement("div");row.className="bg-actions";'
			. 'var x=document.createElement("button");x.type="button";x.className="bg-ok";x.textContent=ok;'
			. 'function close(){o.remove();document.removeEventListener("keydown",esc);}'
			. 'function esc(e){if(e.key==="Escape")close();}'
			. 'x.onclick=close;o.addEventListener("click",function(e){if(e.target===o)close();});document.addEventListener("keydown",esc);'
			. 'row.appendChild(x);b.appendChild(row);o.appendChild(b);document.body.appendChild(o);x.focus();}'
			. 'function scan(){document.querySelectorAll(".woocommerce-message,.woocommerce-info,.wc-block-components-notice-banner").forEach(function(el){if(!seen&&(el.textContent||"").trim()===msg){seen=true;el.style.display="none";show();}});}'
			. 'new MutationObserver(scan).observe(document.body,{childList:true,subtree:true});scan();})();';
		wp_add_inline_script( $handle, $js );
	}

	/**
	 * When "hide cash on delivery" is on, the payment list is fetched once and does
	 * not re-evaluate as the buyer edits the phone — so a number that turned safe
	 * would keep cash on delivery hidden. This tiny script re-checks on a phone
	 * change: it pushes the phone and re-fetches on the block checkout, and asks
	 * WooCommerce to refresh the order review on the classic one.
	 */
	public function gateway_refresh_assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$handle = 'bulcom-guard-cod';
		wp_register_script( $handle, false, array(), BULCOMMERCE_VERSION, true );
		wp_enqueue_script( $handle );
		$base = esc_url_raw( rest_url( 'wc/store/v1/cart' ) );
		$js   = '(function(){var BASE=' . wp_json_encode( $base ) . ',t=null,last=null;'
			. 'function val(){var a=["billing-phone","shipping-phone","billing_phone","shipping_phone"],i,e;for(i=0;i<a.length;i++){e=document.getElementById(a[i]);if(e&&e.value)return e.value;}return "";}'
			. 'function refetch(){try{var d=wp.data.dispatch("wc/store/cart");if(d&&d.invalidateResolutionForStore)d.invalidateResolutionForStore();}catch(e){}}'
			// Block checkout: push the phone to the server first (its response re-evaluates the gateways), THEN re-fetch so the option list re-renders. Pushing before re-fetching avoids the fetch overwriting the new phone with the stale one.
			. 'function block(v){fetch(BASE,{credentials:"include"}).then(function(r){var n=r.headers.get("Nonce")||"";return fetch(BASE+"/update-customer",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","Nonce":n},body:JSON.stringify({billing_address:{phone:v},shipping_address:{phone:v}})});}).then(refetch).catch(function(){});}'
			. 'function refresh(){var v=val();if(v===last)return;last=v;'
			. 'if(window.wp&&wp.data&&wp.data.dispatch&&wp.data.dispatch("wc/store/cart")){block(v);}'
			. 'try{if(window.jQuery&&jQuery("form.checkout").length){jQuery(document.body).trigger("update_checkout");}}catch(e){}}'
			. 'function on(e){var el=e.target;if(el&&el.id&&/phone$/i.test(el.id)){clearTimeout(t);t=setTimeout(refresh,650);}}'
			. 'document.addEventListener("input",on,true);document.addEventListener("change",on,true);})();';
		wp_add_inline_script( $handle, $js );
	}
}
