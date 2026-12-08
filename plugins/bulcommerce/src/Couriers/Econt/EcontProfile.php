<?php
/**
 * Econt: settings, credentials and client construction.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Econt;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\Transport\HttpTransport;

final class EcontProfile extends CourierProfile {

	/**
	 * Written out rather than read from the courier's own ID, because this is asked on every request
	 * (the option name is built from it) and a constant on EcontCourier would pull that whole
	 * courier in - its API client, its parsing, all of it - just to learn one word. The two are held
	 * together by a test, so they cannot drift apart.
	 */
	public function id(): string {
		return 'econt';
	}

	public function name(): string {
		return 'Еконт';
	}

	protected function specific_defaults(): array {
		return array(
			'environment'  => 'demo',
			'username'     => '',
			'password'     => '',
			'label_format' => \BulCommerce\Shipping\LabelPage::LABEL,
			'online_sales' => 'no',
			'cod_at_lockers' => 'no',
		);
	}

	public function specific_fields(): array {
		return array(
			'environment'  => array(
				'label'   => __( 'Environment', 'bulcommerce' ),
				'type'    => 'select',
				'options' => array(
					'demo'       => __( 'Demo (test waybills, Econt\'s public test account if no credentials)', 'bulcommerce' ),
					'production' => __( 'Production (real waybills)', 'bulcommerce' ),
				),
			),
			'username'     => array(
				'credential' => true,
				'label'       => __( 'e-Econt username', 'bulcommerce' ),
				'type'        => 'text',
				'description' => sprintf(
					/* translators: 1: username, 2: password */
					__( 'The access of your own e-Econt account. To try the plugin first, enter Econt\'s public test account: %1$s / %2$s, with the environment set to Demo.', 'bulcommerce' ),
					EcontClient::DEMO_USERNAME,
					EcontClient::DEMO_PASSWORD
				),
			),
			'password'     => array(
				'credential' => true,
				'label' => __( 'e-Econt password', 'bulcommerce' ),
				'type'  => 'password',
			),
			'label_format' => array(
				'label'       => __( 'Label for printing', 'bulcommerce' ),
				'type'        => 'select',
				'options'     => \BulCommerce\Shipping\LabelPage::formats(),
				'description' => __( 'Econt sends the waybill as a small block on an A4 sheet. The plugin can put it on a page of its own size.', 'bulcommerce' ),
			),
			'cod_at_lockers' => array(
				'label'       => __( 'Allow cash on delivery to a parcel locker', 'bulcommerce' ),
				'type'        => 'toggle',
				'section'     => 'parcels',
				'description' => __( 'An Econtomat takes no cash, but its terminal accepts a card, so cash on delivery can still be offered for one. Turn this on only if Econt collects the amount at the machines on your agreement. When off, cash on delivery is hidden at the checkout for an order sent to an Econtomat and the order is paid in advance.', 'bulcommerce' ),
			),
			'online_sales' => array(
				'label'       => __( 'Online sales (Econt issues the fiscal receipt)', 'bulcommerce' ),
				'type'        => 'toggle',
				'section'     => 'parcels',
				'description' => __( 'Turn on if you have an Econt "Онлайн продажби" agreement: Econt collects the cash on delivery, issues the fiscal receipt (касов бон) on your behalf and sends a monthly report on the 1st. The waybill then carries the order contents as a digital packing list, sent from the start so Econt does not refuse the first attempt and ask for it.', 'bulcommerce' ),
			),
		);
	}

	public function environment(): string {
		return 'production' === $this->get( 'environment' ) ? 'prod' : 'demo';
	}

	public function is_demo(): bool {
		return 'demo' === $this->environment();
	}

	/** @return array{0:string,1:string} the published demo account when demo and empty */
	public function credentials(): array {
		$user = $this->get( 'username' );
		$pass = $this->get( 'password' );
		if ( $this->is_demo() && '' === $user && '' === $pass ) {
			return array( EcontClient::DEMO_USERNAME, EcontClient::DEMO_PASSWORD );
		}
		return array( $user, $pass );
	}

	public function has_credentials(): bool {
		[ $user, $pass ] = $this->credentials();
		return '' !== $user && '' !== $pass;
	}

	/** Econt's public test account does not count: the shop's own e-Econt access does. */
	public function has_own_credentials(): bool {
		return '' !== $this->get( 'username' ) && '' !== $this->get( 'password' );
	}

	/** Econt publishes a test account for its demo environment. */
	public function public_test_environment(): string {
		return 'demo';
	}

	public function provides_streets(): bool {
		return true;
	}

	public function streets( int $city_id, string $query ): array {
		if ( $city_id <= 0 ) {
			return array();
		}
		if ( ! $this->nomenclature()->city( $city_id ) ) {
			return array(); // not one of Econt's towns: nothing to ask
		}
		$key = 'bulcom_econt_streets_' . md5( $this->environment() . '|' . $city_id );
		$all = get_transient( $key );
		if ( 'unavailable' === $all ) {
			// A failing call is not repeated at every keystroke, but it stays a failure: the caller must not
			// cache "no streets" for the buyer's browser or a CDN.
			throw \BulCommerce\Shipping\CourierError::transport( __( 'The courier could not be reached. Please try again in a moment.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! is_array( $all ) ) {
			set_transient( $key, 'unavailable', 5 * MINUTE_IN_SECONDS ); // replaced by the list below when the call succeeds
			$client = $this->client();
			$all    = array();
			foreach ( (array) ( $client->call( 'Nomenclatures/NomenclaturesService.getStreets.json', array( 'cityID' => $city_id ), 12 )['streets'] ?? array() ) as $row ) {
				if ( is_array( $row ) && '' !== trim( (string) ( $row['name'] ?? '' ) ) ) {
					$all[] = array( 'id' => (int) ( $row['id'] ?? 0 ), 'name' => trim( (string) $row['name'] ), 'kind' => \BulCommerce\Shipping\AddressParts::STREET );
				}
			}
			foreach ( (array) ( $client->call( 'Nomenclatures/NomenclaturesService.getQuarters.json', array( 'cityID' => $city_id ), 12 )['quarters'] ?? array() ) as $row ) {
				if ( is_array( $row ) && '' !== trim( (string) ( $row['name'] ?? '' ) ) ) {
					$all[] = array( 'id' => (int) ( $row['id'] ?? 0 ), 'name' => trim( (string) $row['name'] ), 'kind' => \BulCommerce\Shipping\AddressParts::QUARTER );
				}
			}
			set_transient( $key, $all, WEEK_IN_SECONDS );
		}
		return self::match_streets( $all, $query );
	}

	public function client( ?HttpTransport $transport = null ): EcontClient {
		[ $user, $pass ] = $this->credentials();
		return new EcontClient( $transport ?? self::transport(), $this->is_demo(), $user, $pass );
	}

	protected function build_courier( HttpTransport $transport ): CourierInterface {
		return new EcontCourier( $this->client( $transport ), null, 'yes' === $this->get( 'online_sales' ) );
	}

	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'cod_payout', 'cod_money_transfer', 'sender_payment_method', 'shipment_type', 'dimensions', 'inspection_test', 'partial_delivery', 'invoice_number', 'multi_parcel', 'client_profiles', 'delivery_date', 'courier_request', 'receiver_fixed', 'two_way_shipment', 'return_documents' ), true ) || parent::supports( $feature );
	}

	/**
	 * "The receiver pays a fixed price" splits the courier fee: the receiver pays a set part, the rest is
	 * billed to us on account. Econt only allows that with a third-party-payer agreement; without it the
	 * first waybill fails with a cryptic "wrong client number for the payer-sender". Checked once here —
	 * only when the option is newly turned on — so the merchant is warned in the settings, not at a waybill.
	 *
	 * @param array<string,string> $settings
	 * @return string[]
	 */
	public function settings_problems( array &$settings ): array {
		if ( ! $this->has_credentials() ) {
			return array();
		}
		// A sender office is needed to build a real (dry-run) label; without one this check is skipped and
		// the plain runtime message still explains it on the first waybill.
		$office = (string) ( $settings['sender_office_code'] ?? '' );
		$office = '' !== $office ? $office : (string) $this->get( 'sender_office_code' );
		if ( '' === $office ) {
			return array();
		}
		$new_payer = (string) ( $settings['payer'] ?? '' );
		$new_spm   = (string) ( $settings['sender_payment_method'] ?? '' );
		// Both of these bill the sender and are refused the same way ("wrong client number for the
		// payer") when the account lacks the agreement: "we pay on our courier contract" (credit) needs
		// a credit agreement, and "the receiver pays a fixed price" needs a third-party-payer agreement
		// for the remainder (unless that remainder is paid in cash).
		//
		// Tested on every save of the setting, not only when it is newly switched on. A merchant whose
		// account never had the agreement - or who set this before this check existed - would otherwise
		// never be told here, and would find out from a refused waybill instead. One of them did: the
		// order would not ship and the only explanation was Econt's own wording on the waybill screen.
		//
		// Each setting is tried on its own, so a refusal is pinned on the setting that caused it. Asking
		// about both at once (they can be chosen together) answered for neither: Econt refuses the one
		// request and nothing says which half it refused.
		$test_credit = 'credit' === $new_spm;
		$test_fixed  = 'receiver_fixed' === $new_payer && 'cash' !== $new_spm;
		if ( ! $test_fixed && ! $test_credit ) {
			return array();
		}
		// Built from the values being saved, never from the stored ones: a "credit" left over from before
		// would otherwise travel with the fixed-price test and have its refusal blamed on the fixed price.
		$refused = function ( array $options ) use ( $office ): bool {
			$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'BGN';
			try {
				$request = $this->request(
					array( 'name' => 'Проверка', 'phone' => '0888123456', 'email' => '' ),
					ShipmentRequest::TO_OFFICE,
					$office,
					null,
					1.0,
					1000,
					1000,
					$currency,
					'validate',
					false,
					1,
					1,
					array(),
					array( 'origin_type' => 'office', 'origin_office' => $office ) + $options
				);
				$this->courier()->validate( $request );
			} catch ( \Throwable $e ) {
				return false !== mb_stripos( $e->getMessage(), 'платец подател' ) || false !== mb_stripos( $e->getMessage(), 'клиентски номер за платец' );
			}
			return false;
		};
		// A setting Econt has just refused on this very account is not merely warned about, it is put
		// back. Keeping it would refuse waybills - and only some of them: the shop pays the courier on an
		// order with free delivery, so those alone would fail and the merchant would be left looking for
		// a difference between orders. One shop spent three days on that, Econt's own office included,
		// with this warning on screen every time it saved the settings.
		$problems = array();
		if ( $test_credit && $refused( array( 'payer' => 'sender', 'sender_payment_method' => 'credit' ) ) ) {
			$settings['sender_payment_method'] = '';
			$new_spm                           = '';
			$problems[]                        = __( 'Econt will not bill the courier service to you on your contract: this account has no credit agreement, and waybills would be refused. "How we pay the courier" was put back to "default"; ask Econt to add a credit agreement if you need it.', 'bulcommerce' );
		}
		if ( $test_fixed && $refused( array( 'payer' => 'receiver_fixed', 'receiver_fixed_minor' => 100, 'sender_payment_method' => $new_spm ) ) ) {
			$settings['payer'] = ShipmentRequest::PAYER_RECEIVER;
			$problems[]        = __( 'Econt does not allow this account the "the receiver pays a fixed price" option: the rest of the courier fee cannot be billed to you and waybills would be refused. "Courier fee paid by" was put back to "the receiver"; ask Econt for a third-party-payer agreement if you need the fixed price.', 'bulcommerce' );
		}
		return $problems;
	}

	/**
	 * A reason the chosen cash-on-delivery agreement cannot be used for this shipment, or '' if it is
	 * fine. Only enforced when "Require a money-transfer agreement" is on: a cash-on-delivery amount
	 * needs an agreement Econt confirms as a postal money transfer (ППП), or the waybill is refused.
	 */
	public function cod_agreement_error( \BulCommerce\Shipping\ShipmentRequest $request ): string {
		if ( null === $request->cod_minor || 'yes' !== $this->get( 'cod_require_money_transfer' ) ) {
			return '';
		}
		$num = trim( (string) $this->get( 'cod_payout_template' ) );
		foreach ( (array) ( $this->client_profile()['cod'] ?? array() ) as $agreement ) {
			if ( '' !== $num && ( $agreement['num'] ?? '' ) === $num ) {
				// Refuse only when Econt positively said this agreement is NOT a money transfer.
				return false === ( $agreement['money_transfer'] ?? null )
					? __( 'The selected Econt cash-on-delivery agreement is not a postal money transfer (ППП), so a cash-on-delivery amount cannot be set for it. Choose a money-transfer agreement in the Econt settings, or turn off "Require a money-transfer agreement".', 'bulcommerce' )
					: '';
			}
		}
		// Nothing to check against — no profile chosen, the list was never loaded, or the agreement is
		// not in it. Shipping is not stopped on a doubt; the Econt settings screen says so instead.
		return '';
	}

	/**
	 * Why the ППП requirement cannot actually be checked right now, for the settings screen. Empty when
	 * the requirement is off or the chosen agreement's state is known.
	 */
	public function cod_money_transfer_warning(): string {
		if ( 'yes' !== $this->get( 'cod_require_money_transfer' ) ) {
			return '';
		}
		$agreements = (array) ( $this->client_profile()['cod'] ?? array() );
		if ( ! $agreements ) {
			return __( 'Cash-on-delivery waybills are not being checked: no courier profile is chosen, or its agreements have not been loaded. Load the profiles above and choose an agreement.', 'bulcommerce' );
		}
		$num = trim( (string) $this->get( 'cod_payout_template' ) );
		foreach ( $agreements as $agreement ) {
			if ( '' !== $num && ( $agreement['num'] ?? '' ) === $num ) {
				return null === ( $agreement['money_transfer'] ?? null )
					? __( 'Econt did not say whether this agreement is a postal money transfer, so cash-on-delivery waybills are not being checked. Reload the profiles above to ask Econt again.', 'bulcommerce' )
					: '';
			}
		}
		return __( 'The selected cash-on-delivery agreement is not in the loaded list, so waybills are not being checked. Reload the profiles above and choose an agreement.', 'bulcommerce' );
	}

	public function load_client_profiles(): array {
		$data     = $this->client()->call( 'Profile/ProfileService.getClientProfiles.json', array() );
		$profiles = array();
		foreach ( (array) ( $data['profiles'] ?? array() ) as $row ) {
			$client = is_array( $row ) && is_array( $row['client'] ?? null ) ? $row['client'] : null;
			if ( ! $client || empty( $client['id'] ) || '' === trim( (string) ( $client['name'] ?? '' ) ) ) {
				continue;
			}
			$cod = array();
			foreach ( (array) ( $row['cdPayOptions'] ?? array() ) as $option ) {
				if ( is_array( $option ) && '' !== trim( (string) ( $option['num'] ?? '' ) ) ) {
					$cod[] = array(
						'num'            => trim( (string) $option['num'] ),
						'method'         => (string) ( $option['method'] ?? '' ),
						'iban'           => (string) ( $option['IBAN'] ?? '' ),
						'office'         => (string) ( $option['officeCode'] ?? '' ),
						// Econt marks a postal-money-transfer (ППП) agreement with moneyTransfer=true.
						// Three states on purpose: true, false, and null when Econt did not send the
						// field at all (older accounts, and every list loaded before this release).
						// "Unknown" must never be read as "not ППП" — that would refuse every
						// cash-on-delivery waybill on a shop whose agreements are perfectly fine.
						'money_transfer' => array_key_exists( 'moneyTransfer', $option )
							? filter_var( $option['moneyTransfer'], FILTER_VALIDATE_BOOLEAN )
							: null,
					);
				}
			}
			$profiles[] = array(
				'id'        => (string) $client['id'],
				'name'      => trim( (string) $client['name'] ),
				'phones'    => array_values( array_filter( array_map( 'strval', (array) ( $client['phones'] ?? array() ) ) ) ),
				'mol'       => trim( (string) ( $client['molName'] ?? '' ) ),
				'juridical' => ! empty( $client['juridicalEntity'] ),
				'cod'       => $cod,
			);
		}
		if ( ! $profiles ) {
			throw CourierError::unexpected( __( 'Econt returned no profiles for these credentials.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$this->store_client_profiles( $profiles );
		return $profiles;
	}

	/**
	 * The parcel's own page at Econt, not the search form.
	 *
	 * The number is a path of its own: their site registers the state app.shipment.tracking.id at
	 * /:barParcelNumber and hands it to the trace app as #!bg/<number>, which looks the parcel up by
	 * itself. Checked against a real waybill - the page opens on the parcel with its status. Until now
	 * this returned the bare form, so the button in the buyer's letter opened an empty field they had
	 * to paste the number into themselves.
	 */
	public function tracking_url( string $number ): string {
		$number = trim( $number );
		return '' === $number
			? 'https://www.econt.com/services/track-shipment'
			: 'https://www.econt.com/services/track-shipment/' . rawurlencode( $number );
	}

	public function services_at_lockers(): bool {
		return false;
	}

	public function probe(): string {
		$data = $this->client()->call( 'Profile/ProfileService.getClientProfiles.json', array() );
		$name = trim( (string) ( $data['profiles'][0]['client']['name'] ?? '' ) );
		if ( '' === $name ) {
			// Only an answer that names the account proves the credentials work.
			throw CourierError::unexpected( __( 'Econt answered without the account profile; the connection is not confirmed.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return sprintf( /* translators: %s: profile name */ __( 'Connected to Econt as: %s', 'bulcommerce' ), $name );
	}
}
