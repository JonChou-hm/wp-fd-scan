<?php
/**
 * Everything the WordPress side needs to know about one courier: its
 * settings, credentials, nomenclature and how to build requests.
 *
 * Settings shared by every courier live here; each courier adds its own
 * (credentials, service) through specific_defaults() and specific_fields().
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Shipping\Transport\HttpTransport;
use BulCommerce\Shipping\Transport\MemoryTokenStore;
use BulCommerce\Shipping\Transport\TokenStore;
use BulCommerce\Shipping\Transport\TransientTokenStore;
use BulCommerce\Shipping\Transport\WpHttpTransport;

abstract class CourierProfile {

	/** Common settings and services; a courier declares which of them it has. */
	public const FEATURES = array( 'live_quote', 'receiver_pays', 'sender_contact', 'origin_office', 'origin_address', 'inspection', 'sms', 'declared_value', 'cod_payout', 'sender_payment_method' );

	private static ?HttpTransport $transport = null;

	abstract public function id(): string;

	abstract public function name(): string;

	/** @return array<string,string> */
	abstract protected function specific_defaults(): array;

	/**
	 * Settings fields specific to this courier, rendered on the settings screen.
	 *
	 * @return array<string,array{label:string,type:string,options?:array<array-key,string>,description?:string,placeholder?:string,section?:string,credential?:bool,value?:string}>
	 */
	abstract public function specific_fields(): array;

	/** Whether the credentials needed for API calls are present. */
	abstract public function has_credentials(): bool;

	/**
	 * The access the merchant entered themselves. A courier whose test environment has a
	 * public account (Econt) overrides this, so its screen still asks for the access first.
	 */
	public function has_own_credentials(): bool {
		return $this->has_credentials();
	}

	/** The environment value the courier publishes a test account for (''; the shop needs its own access otherwise). */
	public function public_test_environment(): string {
		return '';
	}

	/**
	 * Whether the courier actually offers a Demo/Live choice (it declares an "environment" select field, like
	 * Econt and BOX NOW). Couriers without one (Speedy, Pigeon) have no such concept, so a "Live / Test
	 * environment" label must never be shown for them — a stray stored value would otherwise read as "Demo"
	 * with no way to change it.
	 */
	public function has_environment_choice(): bool {
		$field = $this->specific_fields()['environment'] ?? null;
		return is_array( $field ) && 'select' === ( $field['type'] ?? '' );
	}

	/** The chosen environment is the one the courier publishes a test account for. */
	public function public_test_account(): bool {
		$free = $this->public_test_environment();
		return '' !== $free && $free === (string) $this->get( 'environment' );
	}

	/** Everything the courier needs is there: the shop's own access, or a test environment that needs none. */
	public function configured(): bool {
		return $this->has_own_credentials() || ( $this->public_test_account() && $this->has_credentials() );
	}

	abstract protected function build_courier( HttpTransport $transport ): CourierInterface;

	/** Stored per environment so demo and production data never mix. */
	abstract public function environment(): string;

	/**
	 * A harmless authenticated call, for the "Test connection" button.
	 *
	 * @return string what the merchant is told on success
	 * @throws CourierError
	 */
	abstract public function probe(): string;

	/** Whether a common feature from FEATURES applies to this courier. */
	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'live_quote', 'receiver_pays', 'sender_contact', 'origin_office', 'origin_address', 'inspection', 'sms', 'declared_value' ), true );
	}

	/** Every pickup point is a parcel locker (no staffed offices). */
	public function lockers_only(): bool {
		return false;
	}

	/**
	 * This "courier" is really the shop's own pickup-from-shop: it plugs into the checkout office picker
	 * (locality → office) like a courier, but it is not one — no API, no waybills, no tracking — so it is
	 * hidden from the courier management screens (couriers page, setup wizard, waybill panel).
	 */
	public function pickup_provider(): bool {
		return false;
	}

	/**
	 * Declared value, SMS, inspection and partial delivery are also sent for shipments
	 * starting or ending at a parcel locker (false: the courier leaves them out there).
	 */
	public function services_at_lockers(): bool {
		return true;
	}

	/**
	 * Whether cash on delivery may be collected at this courier's parcel lockers. Off by default:
	 * historically nobody stands at a locker to take payment. A courier whose lockers have a payment
	 * terminal (e.g. Speedy) exposes a setting for it, and the merchant turns it on per courier.
	 */
	public function cod_at_lockers(): bool {
		return $this->yes( 'cod_at_lockers' );
	}

	/** Heaviest parcel the courier accepts, when it has a hard limit. */
	public function max_weight_kg(): ?float {
		return null;
	}

	/** Offices or lockers must exist for the courier to be usable (false when it also delivers to addresses without them). */
	public function requires_offices(): bool {
		return true;
	}

	/** Cash on delivery must stay below this amount (minor units), when the courier limits it. */
	public function max_cod_minor(): ?int {
		return null;
	}

	/** The receiver phone must convert to international form (the courier refuses others). */
	public function needs_international_phone(): bool {
		return false;
	}

	/**
	 * Settings this courier cannot work without, checked when it is enabled.
	 *
	 * A check may also correct what it is given: a setting proved unusable on this account is put back
	 * to one that works, and the message says so. Saving a setting that refuses every waybill helps
	 * nobody - the merchant reads the warning, the shop stays broken, and the courier gets the blame.
	 *
	 * @param array<string,string> $settings sanitised values, correctable
	 * @return string[] messages for the merchant
	 */
	public function settings_problems( array &$settings ): array {
		return array();
	}

	/**
	 * The buyer enters an ordinary WooCommerce address (any country) instead of
	 * choosing a locality and office from the courier's lists.
	 */
	public function uses_wc_address(): bool {
		return false;
	}

	/**
	 * Download the courier data the checkout needs (localities and offices by default).
	 *
	 * @return array<string,int> counts for the merchant
	 * @throws CourierError
	 */
	public function sync_data(): array {
		$data = $this->nomenclature()->sync( $this->courier(), $this->requires_offices() );
		// The contract profiles refresh alongside the localities, so the sender chooser is ready right
		// after the credentials are saved — no separate "load the profiles from the courier" click, and
		// after a username change the list reappears under its new key instead of looking unloaded.
		if ( $this->supports( 'client_profiles' ) ) {
			try {
				$this->load_client_profiles();
			} catch ( \Throwable $e ) {
				// A stale (or empty) list is not fatal: the localities loaded, and the settings screen
				// still offers a manual reload. Only the localities failure is alerted, by the caller.
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->warning( $this->name() . ' contract profiles refresh failed: ' . $e->getMessage(), array( 'source' => 'bulcommerce-shipping' ) );
				}
			}
		}
		return $data;
	}

	/** One line about the downloaded data, for the settings screen. */
	public function data_summary(): string {
		$places = $this->nomenclature();
		return $places->synced_at()
			? sprintf( /* translators: 1: localities, 2: offices, 3: date */ __( 'Local data: %1$d localities, %2$d offices, updated %3$s.', 'bulcommerce' ), $places->count_cities(), $places->count_offices(), wp_date( 'd.m.Y H:i', $places->synced_at() ) )
			: __( 'Localities and offices have not been loaded yet.', 'bulcommerce' );
	}

	/**
	 * The sender locality and street from the settings go to the courier for collection
	 * (false: the courier collects from the address kept in the merchant's courier account).
	 */
	public function sends_origin_address(): bool {
		return true;
	}

	/** The "authorised person" of a company sender goes to the courier. */
	public function uses_sender_agent(): bool {
		return true;
	}

	/** Extra explanation under "Parcels are handed in". */
	public function origin_note(): string {
		return '';
	}

	/** Tests can swap the transport for every courier. */
	public static function use_transport( ?HttpTransport $transport ): void {
		self::$transport = $transport;
	}

	public static function transport(): HttpTransport {
		return self::$transport ?? new WpHttpTransport();
	}

	/** Access tokens of couriers that issue them. */
	protected static function tokens(): TokenStore {
		static $memory = null;
		return function_exists( 'get_transient' ) ? new TransientTokenStore() : ( $memory ??= new MemoryTokenStore() );
	}

	public function option(): string {
		return 'bulcom_courier_' . $this->id();
	}

	/** Remember whether the last real call to the courier authenticated, so the status can flag a broken connection. */
	public function remember_access( bool $ok, string $message = '' ): void {
		update_option( 'bulcom_' . $this->id() . '_access', array( 'ok' => $ok, 'message' => mb_substr( trim( $message ), 0, 200 ), 'at' => time() ), false );
	}

	/** Forget the remembered connection result (e.g. when new credentials are saved: it must be tested again). */
	public function forget_access(): void {
		delete_option( 'bulcom_' . $this->id() . '_access' );
	}

	/** True when the last real call to the courier was refused/failed (not merely "never tested"). */
	public function access_failed(): bool {
		$a = get_option( 'bulcom_' . $this->id() . '_access', null );
		return is_array( $a ) && array_key_exists( 'ok', $a ) && ! $a['ok'];
	}

	/** The message of the last failed connection, for the notice; '' when none. */
	public function access_error(): string {
		$a = get_option( 'bulcom_' . $this->id() . '_access', null );
		return is_array( $a ) && empty( $a['ok'] ) ? (string) ( $a['message'] ?? '' ) : '';
	}

	/**
	 * The courier accounts (contract profiles) of the credentials, as last loaded.
	 *
	 * `money_transfer` is true, false, or null when the courier did not say (a list loaded before the
	 * field existed) — never read a null as "no".
	 *
	 * @return array<int,array{id:string,name:string,phones:string[],mol:string,juridical:bool,cod:array<int,array{num:string,method:string,iban:string,office:string,money_transfer:?bool}>}>
	 */
	public function client_profiles(): array {
		$stored = get_option( 'bulcom_' . $this->id() . '_profiles_' . $this->environment(), array() );
		return is_array( $stored ) ? array_values( array_filter( $stored, 'is_array' ) ) : array();
	}

	/** The contract profile chosen in the settings, when it is among the loaded ones. */
	public function client_profile(): ?array {
		foreach ( $this->client_profiles() as $profile ) {
			if ( '' !== $this->get( 'client_profile' ) && (string) $profile['id'] === $this->get( 'client_profile' ) ) {
				return $profile;
			}
		}
		return null;
	}

	/**
	 * Load the contract profiles from the courier (couriers with the "client_profiles" feature).
	 *
	 * @return array<int,array> the profiles, also stored for the settings screen
	 * @throws CourierError
	 */
	public function load_client_profiles(): array {
		throw CourierError::config( 'This courier has no contract profiles to load.' );
	}

	/** @param array<int,array> $profiles */
	protected function store_client_profiles( array $profiles ): void {
		update_option( 'bulcom_' . $this->id() . '_profiles_' . $this->environment(), array_values( $profiles ), false );
	}

	/** Parcel lockers exist for this courier. */
	public function has_lockers(): bool {
		return true;
	}

	public function defaults(): array {
		// Constant per courier subclass (base keys + specific_defaults), so build the ~55-key array once
		// per class per request: get()/yes()/supports() call this dozens of times when assembling a request.
		static $cache = array();
		$cls = static::class;
		if ( isset( $cache[ $cls ] ) ) {
			return $cache[ $cls ];
		}
		$shared = array(
			'enabled'                    => 'no',
			// The shop had this courier on and switched it off: it keeps a card of its own, instead of
			// going back among the couriers it has never used. Set only by that switch.
			'was_on'                     => '',
			'sender_name'                => '',
			'sender_agent'               => '',
			'sender_phone'               => '',
			'origin_type'                => 'office',
			'sender_office_code'         => '',
			'sender_city_id'             => '',
			'sender_address_line'        => '',
			'default_item_weight'        => '0.5',
			'payer'                      => 'receiver',
			'charge_when_prepaid'        => 'no',
			'sender_payment_method'      => '',
			'cod_payout_template'        => '',
			'cod_require_money_transfer' => 'no',
			'allow_inspection'           => 'no',
			'sms_notification'           => 'no',
			'declared_value'             => 'no',
			'auto_create_status'         => 'manual',
			'sync_statuses'              => 'yes',
			'complete_on_delivery'       => 'no',
			'description'                => 'Поръчка №{order}',
			// What the waybill says the parcel holds. The products, because the order number is already
			// on the waybill in its own field (Econt's orderNumber, Speedy's ref1) and repeating it as
			// the contents leaves the courier, and the buyer reading the label, none the wiser. The text
			// above is what a shop that wants one line instead switches to, and the fallback when there
			// is nothing to list.
			'description_content'        => 'products',
			'variant_attributes'         => 'no',
			'auto_dimensions'            => 'no',
			'accurate_pricing'           => 'off',
			'split_parcels'              => 'no',
			'max_parcel_weight'          => '',
			'display_name'               => '',
			'show_delivery_date'         => 'no',
			'office_map'                 => 'no',
			// New shops ask every courier for a real price as soon as the town is known, so the buyer
			// compares real prices instead of the merchant's table; a shop installed before this keeps
			// what it had. It costs one request per courier, town and cart, kept for 15 minutes.
			'quote_without_destination'  => \BulCommerce\Install\Defaults::pick( 1, 'yes', 'no' ),
			'map_display'                => 'button',
			'tracking_to_customer'       => 'yes',
			'pending_text'               => '',
			'delivery_time_text'         => '',
			'client_profile'             => '',
			'auto_courier_request'       => 'no',
			'courier_from'               => '10:00',
			'courier_to'                 => '17:30',
			'status_after_waybill'       => '',
			'default_length'             => '',
			'default_width'              => '',
			'default_height'             => '',
			'packagings'                 => '',
			'logo_url'                   => '',
			// How often the paid edition refreshes this courier's localities and offices by itself:
			// off | daily | weekly | monthly. The free edition refreshes on demand only.
			'refresh_interval'           => 'weekly',
		);
		// A courier's own defaults win over the shared ones. With "+" the shared value stayed and the
		// seam could only add keys, never answer differently for one — pickup from the shop asks for
		// the office map on, and was quietly given "no".
		$cache[ $cls ] = array_merge( $shared, $this->specific_defaults() );
		return $cache[ $cls ];
	}

	/**
	 * Whether this courier is free in this version and becomes part of the paid edition in the next one.
	 * Said on the screens where a shop sets the courier up, so nobody learns it from an update. No courier
	 * answers yes at the moment (Sameday did until it moved to the paid edition); this is the seam for the
	 * next one that does, and the courier screens already draw the badge and the note.
	 */
	public function moving_to_pro(): bool {
		return false;
	}

	/** Still being tested with real accounts: shown as beta, with an invitation to help. */
	public function beta(): bool {
		return false;
	}

	/** A delivery method of this courier can be offered with its settings (so it is added to zones). */
	public function offers_method( string $method_id ): bool {
		return true;
	}

	/** Countries (ISO alpha-2) besides Bulgaria the plugin sends to with this courier. */
	public function abroad_countries(): array {
		return array();
	}

	/** The plugin sends to this country (ISO alpha-2) with this courier; an unknown country is not refused. */
	public function delivers_to( string $country ): bool {
		$country = strtoupper( $country );
		return '' === $country || 'BG' === $country || in_array( $country, $this->abroad_countries(), true );
	}

	/** The office map is shown in the picker itself, not behind a "View on map" button. */
	public function map_inline(): bool {
		return $this->yes( 'office_map' ) && 'inline' === $this->get( 'map_display' );
	}

	/** The courier's name as buyers see it: the merchant's own, or the courier's. */
	public function display_name(): string {
		$own = trim( $this->get( 'display_name' ) );
		return '' !== $own ? $own : $this->name();
	}

	/** Declared value by default: never, with cash on delivery only ("cod"), or always ("yes"). */
	public function declares_value( bool $cash_on_delivery ): bool {
		$mode = $this->get( 'declared_value' );
		return 'yes' === $mode || ( 'cod' === $mode && $cash_on_delivery );
	}

	/**
	 * Where buyers follow the shipment on the courier's own site: the shipment's own page, or the
	 * courier's tracking page (the number is shown next to it); '' when the plugin does not know one.
	 */
	public function tracking_url( string $number ): string {
		return '';
	}

	/** @var array<string,mixed>|null Per-request memo of this courier's settings; see all(). */
	private ?array $all_memo = null;

	/** @var bool Whether this profile is already listening for writes to its own option. */
	private bool $watching_option = false;

	/**
	 * Memoised per request: get()/yes()/all() are called dozens of times on the checkout, and the
	 * array_merge of the defaults each time is the dominant cost. The memo is dropped when the option
	 * changes within the same request and when WordPress switches to another blog on multisite, so a
	 * later read always sees the live value - as Settings::all() does with the plugin's own option.
	 *
	 * Without that, a request that writes twice to one courier loses the first write: store() merges
	 * its changes onto all(), so the second write would carry the stale snapshot and put the first
	 * one back. The Checkout design page saves the map mode, the logo and the courier's texts in one
	 * pass, which is exactly that.
	 */
	public function all(): array {
		if ( ! $this->watching_option && function_exists( 'add_action' ) ) {
			$this->watching_option = true;
			$forget                = function () {
				$this->all_memo = null;
			};
			add_action( 'update_option_' . $this->option(), $forget );
			add_action( 'add_option_' . $this->option(), $forget );
			add_action( 'delete_option_' . $this->option(), $forget );
			add_action( 'switch_blog', $forget );
		}
		if ( null === $this->all_memo ) {
			$stored         = get_option( $this->option(), array() );
			$this->all_memo = array_merge( $this->defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->all_memo;
	}

	public function get( string $key ): string {
		return (string) ( $this->all()[ $key ] ?? '' );
	}

	public function yes( string $key ): bool {
		return 'yes' === $this->get( $key );
	}

	public function enabled(): bool {
		return $this->yes( 'enabled' );
	}

	public function courier(): CourierInterface {
		return $this->build_courier( self::transport() );
	}

	/** A reason the chosen cash-on-delivery agreement cannot be used for this shipment, or '' if fine. Couriers override. */
	public function cod_agreement_error( ShipmentRequest $request ): string {
		return '';
	}

	/** Why the cash-on-delivery agreement cannot be checked right now, for the settings screen. Couriers override. */
	public function cod_money_transfer_warning(): string {
		return '';
	}

	public function nomenclature(): Nomenclature {
		return new Nomenclature( $this->id(), $this->environment() );
	}

	/** Ready to be offered at checkout. */
	public function ready(): bool {
		return $this->enabled() && $this->has_credentials() && $this->data_loaded();
	}

	/** @return array<int,array{name:string,l:float,w:float,h:float,tare:float}> the shop's packagings for this courier */
	public function packagings(): array {
		return $this->supports( 'dimensions' ) ? Packaging::parse( $this->get( 'packagings' ) )['items'] : array();
	}

	public function default_item_weight(): float {
		return max( 0.01, (float) str_replace( ',', '.', $this->get( 'default_item_weight' ) ) );
	}

	/**
	 * Paid-edition option: price the checkout with the same parcel box the waybill will use (the box
	 * calculated from the products), so the price the buyer is quoted matches what the courier later
	 * bills on the waybill. Only couriers that price by size, and only when the box is calculated.
	 *
	 * Three modes: "off" never sends the box (the courier prices by weight only); "always" sends it for
	 * every parcel; "over7" sends it only when the parcel's physical weight is over the threshold below,
	 * because a courier like Speedy bills a parcel up to 7 kg by its physical weight whatever its size,
	 * so a light parcel's box would only inflate the quote with a volumetric weight the courier ignores.
	 */
	public function accurate_pricing_mode(): string {
		if ( ! \BulCommerce\Edition::is_pro() || ! $this->supports( 'dimensions' ) || ! $this->yes( 'auto_dimensions' ) ) {
			return 'off';
		}
		$mode = (string) $this->get( 'accurate_pricing' );
		if ( 'always' === $mode || 'yes' === $mode ) { // "yes" is the value the earlier on/off toggle saved.
			return 'always';
		}
		return 'over7' === $mode ? 'over7' : 'off';
	}

	public function accurate_pricing(): bool {
		return 'off' !== $this->accurate_pricing_mode();
	}

	/** Physical weight (kg) a parcel must exceed for its box to be priced in the "over7" mode. */
	public function accurate_pricing_min_kg(): float {
		return 7.0;
	}

	/**
	 * Paid-edition option: an order too heavy or too large for one box is split into several parcels on one
	 * waybill (so it is offered instead of hidden), priced as the several parcels the courier will carry.
	 * Only couriers that carry multi-parcel waybills, and only when a per-parcel weight and/or a packaging
	 * to measure the box against is set.
	 */
	public function splits_parcels(): bool {
		return \BulCommerce\Edition::is_pro() && $this->supports( 'multi_parcel' ) && $this->yes( 'split_parcels' )
			&& ( $this->split_weight_kg() > 0 || $this->box_volume_cm3() > 0 );
	}

	/** The most a single parcel may weigh before the order is split into more (kg); 0 = no weight limit set. */
	public function max_parcel_weight_kg(): float {
		return max( 0.0, (float) str_replace( ',', '.', $this->get( 'max_parcel_weight' ) ) );
	}

	/**
	 * The per-parcel weight the split uses: the merchant's own, never above the courier's own ceiling (so
	 * a value the courier would refuse cannot leave the method hidden), else that ceiling (e.g. BOX NOW's 20 kg).
	 */
	public function split_weight_kg(): float {
		$limit = $this->max_weight_kg();
		$set   = $this->max_parcel_weight_kg();
		if ( $set > 0 ) {
			return null !== $limit ? min( $set, (float) $limit ) : $set;
		}
		return null !== $limit ? (float) $limit : 0.0;
	}

	/** The empty weight of the largest packaging (kg), the box each split parcel uses; 0 when none is configured. */
	public function split_tare_kg(): float {
		$box = $this->largest_packaging();
		return $box ? (float) $box['tare'] : 0.0;
	}

	/**
	 * The most the products of one split parcel may weigh: the per-parcel weight less the box's own weight,
	 * so products plus box stay within the limit. Used identically by the checkout and the waybill so the
	 * two split the order into the same number of parcels.
	 */
	public function split_products_kg(): float {
		$cap = $this->split_weight_kg();
		return $cap > 0 ? max( 0.1, $cap - $this->split_tare_kg() ) : 0.0;
	}

	/** The largest configured packaging by volume, used as one parcel's capacity. @return array{name:string,l:float,w:float,h:float,tare:float}|null */
	public function largest_packaging(): ?array {
		$best   = null;
		$volume = 0.0;
		foreach ( $this->packagings() as $pack ) {
			$v = $pack['l'] * $pack['w'] * $pack['h'];
			if ( $v > $volume ) {
				$volume = $v;
				$best   = $pack;
			}
		}
		return $best;
	}

	/** The inner volume of one parcel (cm3): the largest packaging; 0 when none is set, so volume never splits. */
	public function box_volume_cm3(): float {
		$box = $this->largest_packaging();
		return $box ? (float) $box['l'] * (float) $box['w'] * (float) $box['h'] : 0.0;
	}

	public function receiver_pays(): bool {
		return $this->supports( 'receiver_pays' ) && in_array( $this->get( 'payer' ), array( ShipmentRequest::PAYER_RECEIVER, 'receiver_fixed' ), true );
	}

	/**
	 * With the receiver paying the courier, the delivery is still charged in the order when the buyer
	 * pays for the order online.
	 *
	 * "The receiver pays" rests on there being a courier at the door to take the money. Paid by card
	 * there is none: the shop would have to let the courier collect the fee from a buyer who thinks the
	 * order is settled, or swallow it. So the delivery goes into the order the buyer is already paying,
	 * and only then is it the shop's turnover - which is why this is a choice and not the rule.
	 */
	public function charges_when_prepaid(): bool {
		return $this->receiver_pays() && 'yes' === $this->get( 'charge_when_prepaid' );
	}

	/**
	 * The buyer pays a fixed courier fee (the shop's own price) and the shop is billed the rest by the
	 * courier. Only for couriers that can split the fee (Econt's paymentReceiverAmount).
	 */
	public function receiver_fixed(): bool {
		return $this->supports( 'receiver_fixed' ) && 'receiver_fixed' === $this->get( 'payer' );
	}

	/** @return array{name:string,phone:string,agent:string,client_id:string} */
	public function sender(): array {
		return array(
			'name'      => $this->get( 'sender_name' ),
			'phone'     => $this->get( 'sender_phone' ),
			'agent'     => $this->get( 'sender_agent' ),
			'client_id' => $this->get( 'client_profile' ),
		);
	}

	/**
	 * How often the paid edition refreshes this courier's localities and offices by itself, as the
	 * merchant set it per courier: off | daily | weekly | monthly (default weekly). "off" is never
	 * matched by a cadence, so that courier is only ever refreshed by hand. A one-off refresh after a
	 * credentials change is scheduled separately and is not affected by this.
	 */
	public function sync_every(): string {
		$interval = $this->get( 'refresh_interval' );
		return in_array( $interval, array( 'off', 'daily', 'weekly', 'monthly' ), true ) ? $interval : 'weekly';
	}

	/**
	 * The places this account can hand parcels over from, as code => name, when the courier keeps a
	 * list of its own (BOX NOW: a warehouse, or any parcel locker). Empty for couriers whose parcels
	 * start at one of their offices or at the shop's address, which the order screen already offers.
	 *
	 * @return array<string,string>
	 */
	public function origin_choices(): array {
		return array();
	}

	/** @return array{office_code:string,address:?Address} */
	public function origin(): array {
		return $this->origin_for( $this->get( 'origin_type' ) );
	}

	/** @return array{office_code:string,address:?Address} where parcels start: our office or our address */
	public function origin_for( string $type ): array {
		if ( 'address' === $type ) {
			$city = $this->nomenclature()->city( (int) $this->get( 'sender_city_id' ) );
			return array(
				'office_code' => '',
				'address'     => $city ? new Address( $city['name'], $city['post_code'], $this->get( 'sender_address_line' ), '', '', '', 'BGR', $city['id'] ) : null,
			);
		}
		return array(
			'office_code' => $this->get( 'sender_office_code' ),
			'address'     => null,
		);
	}

	/**
	 * The one place a shipment request is assembled for this courier, for
	 * waybills and live quotes alike, so a quote prices the same services
	 * the waybill will use.
	 *
	 * @param array{name:string,phone:string,email:string,company?:string} $receiver
	 * @param array<string,string> $options this order's choices over the courier settings ("" = setting):
	 *        payer, declared, inspection (none|check|test), shipment_type, length/width/height (cm),
	 *        description, partial, invoice, document_number (the sale document issued for the order),
	 *        origin_type, origin_office, delivery_unpaid (yes: the order did not charge for the delivery,
	 *        and it was not free)
	 * @throws CourierError
	 */
	public function request( array $receiver, string $type, string $office_code, ?Address $address, float $weight_kg, ?int $cod_minor, int $goods_value_minor, string $currency, string $order_ref, bool $to_locker = false, int $attempt = 1, int $packs = 1, array $parcel_weights = array(), array $options = array() ): ShipmentRequest {
		$choice     = static fn( string $key, bool $default ): bool => in_array( $options[ $key ] ?? '', array( 'yes', 'no' ), true ) ? 'yes' === $options[ $key ] : $default;
		$inspection = (string) ( $options['inspection'] ?? '' );
		$inspection = 'yes' === $inspection ? 'check' : ( 'no' === $inspection ? 'none' : $inspection );
		$inspection = in_array( $inspection, array( 'none', 'check', 'test' ), true ) ? $inspection : ( $this->yes( 'allow_inspection' ) ? 'check' : 'none' );
		$size       = array_map( static fn( $key ) => max( 0.0, (float) str_replace( ',', '.', (string) ( $options[ $key ] ?? '' ) ) ), array( 'l' => 'length', 'w' => 'width', 'h' => 'height' ) );
		$origin     = $this->origin();
		if ( 'office' === ( $options['origin_type'] ?? '' ) && '' !== ( $options['origin_office'] ?? '' ) && ( $this->supports( 'origin_office' ) || $this->supports( 'origin_list' ) ) ) {
			$origin = array( 'office_code' => (string) $options['origin_office'], 'address' => null );
		} elseif ( 'address' === ( $options['origin_type'] ?? '' ) && $this->supports( 'origin_address' ) ) {
			$origin = $this->origin_for( 'address' );
		}
		$origin_locker = '' !== $origin['office_code'] && ! empty( $this->nomenclature()->office( $origin['office_code'] )['is_locker'] );

		$payer      = $this->supports( 'receiver_pays' ) && in_array( $options['payer'] ?? '', array( 'receiver', 'sender', 'receiver_fixed' ), true )
			? ( 'sender' === $options['payer'] ? ShipmentRequest::PAYER_SENDER : ShipmentRequest::PAYER_RECEIVER )
			: ( $this->receiver_pays() ? ShipmentRequest::PAYER_RECEIVER : ShipmentRequest::PAYER_SENDER );
		// With "the receiver pays a fixed part", the amount the buyer was quoted; the courier bills us the rest.
		$fixed      = ShipmentRequest::PAYER_RECEIVER === $payer && $this->supports( 'receiver_fixed' ) ? max( 0, (int) ( $options['receiver_fixed_minor'] ?? 0 ) ) : 0;
		try {
			return new ShipmentRequest(
				$this->sender(),
				$origin,
				$receiver,
				$type,
				$office_code,
				$address,
				$weight_kg,
				max( 1, $packs ),
				str_replace( '{order}', $order_ref, '' !== trim( (string) ( $options['description'] ?? '' ) ) ? (string) $options['description'] : ( $this->get( 'description' ) ?: 'Поръчка №{order}' ) ), // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- the comparison reads as a question about the typed text.
				$order_ref,
				$currency,
				$cod_minor,
				$this->supports( 'declared_value' ) && $choice( 'declared', $this->declares_value( null !== $cod_minor ) ) && $goods_value_minor > 0 ? $goods_value_minor : null,
				$payer,
				// Normally the saved method; a caller may override it (the settings-time dry-run tests a method
				// the merchant is about to save, before it is persisted). No real caller passes it, so unchanged.
				(string) ( $options['sender_payment_method'] ?? $this->get( 'sender_payment_method' ) ),
				$this->get( 'cod_payout_template' ),
				$this->supports( 'inspection' ) && 'none' !== $inspection && ( null !== $cod_minor || ! $this->supports( 'inspection_needs_cod' ) ),
				$this->yes( 'sms_notification' ),
				$to_locker,
				max( 1, $attempt ),
				$parcel_weights,
				$this->supports( 'shipment_type' ) && ShipmentRequest::TYPE_DOCUMENT === ( $options['shipment_type'] ?? '' ) ? ShipmentRequest::TYPE_DOCUMENT : ShipmentRequest::TYPE_PACK,
				$this->supports( 'dimensions' ) && $size['l'] > 0 && $size['w'] > 0 && $size['h'] > 0 ? $size : null,
				$this->supports( 'inspection_test' ) && 'test' === $inspection && ( null !== $cod_minor || ! $this->supports( 'inspection_needs_cod' ) ),
				$this->supports( 'partial_delivery' ) && $choice( 'partial', false ),
				$this->supports( 'invoice_number' ) ? mb_substr( trim( (string) ( $options['invoice'] ?? '' ) ), 0, 30 ) : '',
				$origin_locker,
				$goods_value_minor > 0 ? $goods_value_minor : null,
				null !== $cod_minor && isset( $options['cod_items'] ) && is_array( $options['cod_items'] ) ? $options['cod_items'] : array(),
				'yes' === ( $options['delivery_unpaid'] ?? '' ),
				is_array( $options['packing_items'] ?? null ) ? $options['packing_items'] : array(),
				$fixed,
				$this->supports( 'locker_compartment' ) ? max( 0, min( 3, (int) ( $options['compartment'] ?? 0 ) ) ) : 0,
				// A two-way shipment, or a return of the signed documents: not from a parcel locker, where
				// nobody hands the returning parcel over. "Return documents" is itself a two-way shipment.
				$this->supports( 'two_way_shipment' ) && 'yes' === ( $options['two_way'] ?? '' ) && ! $to_locker,
				$this->supports( 'return_documents' ) && 'yes' === ( $options['return_docs'] ?? '' ) && ! $to_locker,
				mb_substr( trim( (string) ( $options['document_number'] ?? '' ) ), 0, 30 )
			);
		} catch ( \InvalidArgumentException $e ) {
			throw CourierError::config( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
	}

	/** The delivery to ship, given the order as it is now (couriers using the order address re-read it). */
	public function refresh_delivery( \WC_Order $order, Delivery $delivery ): Delivery {
		return $delivery;
	}

	/** The courier data the checkout needs is downloaded. */
	public function data_loaded(): bool {
		$nomenclature = $this->nomenclature();
		// A courier that delivers to offices needs its offices too, not just localities: otherwise the
		// method would be offered with an empty office picker and the "not offered yet" alert would never fire.
		return $nomenclature->loaded() && ( ! $this->requires_offices() || $nomenclature->count_offices() > 0 );
	}

	/**
	 * Streets and quarters of a locality that match what the buyer types, from the courier's own list,
	 * with the courier's ids; empty for a courier without such a list.
	 *
	 * @return array<int,array{id:int,name:string,kind:string}>
	 * @throws CourierError
	 */
	public function streets( int $city_id, string $query ): array {
		return array();
	}

	/**
	 * Whether this shipment's delivery price is collected with the cash on delivery rather than charged to
	 * the shop. A courier that does this collects more than the goods and is paid by the sender, so the
	 * order must record both - the ledger reconciles payouts against the first, and the monthly courier
	 * costs are gathered by the second.
	 */
	public function folds_delivery_into_cod( ShipmentRequest $request ): bool {
		return false;
	}

	/**
	 * Whether this courier is set to collect its price with the cash on delivery, before an order exists.
	 *
	 * folds_delivery_into_cod() answers for one shipment and needs its request; the checkout only needs
	 * to know whether the setting is on, to tell the buyer where that money goes.
	 */
	public function may_fold_delivery_into_cod(): bool {
		return false;
	}

	/**
	 * Whether this courier has a street list to suggest from as the buyer types. False couriers (Sameday,
	 * foreign addresses) take the street as free text, so the checkout shows a plain field, not a search
	 * box that never fills - overriders of streets() set this true.
	 */
	public function provides_streets(): bool {
		return false;
	}

	/**
	 * The best matches of a locality's streets for what was typed: names that start with it first
	 * (ignoring "ул.", "бул.", "ж.к." and the like), then words that start with it, then the rest.
	 * Latin letters find Cyrillic names.
	 *
	 * @param array<int,array{id:int,name:string,kind:string}> $all
	 * @return array<int,array{id:int,name:string,kind:string}>
	 */
	public static function match_streets( array $all, string $query, int $limit = 15 ): array {
		$q = LocalitySearch::normalize( $query );
		if ( mb_strlen( $q ) < 2 ) {
			return array();
		}
		$ranked = array();
		foreach ( $all as $street ) {
			$name  = LocalitySearch::normalize( (string) $street['name'] );
			$plain = (string) preg_replace( '/^(ул|бул|ж\.?\s?к|жк|кв|пл|м-ст|мест)\.?\s*/u', '', $name );
			$rank  = null;
			foreach ( array( $plain, LocalitySearch::normalize( Transliteration::latin( $plain ) ) ) as $text ) {
				$at = mb_strpos( $text, $q );
				if ( false === $at ) {
					continue;
				}
				$here = 0 === $at ? 0 : ( in_array( mb_substr( $text, $at - 1, 1 ), array( ' ', '-', '(' ), true ) ? 1 : 2 );
				$rank = null === $rank ? $here : min( $rank, $here );
			}
			if ( null !== $rank ) {
				$ranked[] = array( $rank, $plain, $street );
			}
		}
		usort( $ranked, static fn( array $a, array $b ) => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		return array_map( static fn( array $r ) => $r[2], array_slice( $ranked, 0, $limit ) );
	}

	/** A name the courier writes in capitals, as people write it: "ЦАР БОРИС III" → "Цар Борис III". */
	public static function name_case( string $name ): string {
		// Each word starts with a capital (also after an opening bracket); "639-та" stays as it is.
		$name = (string) preg_replace_callback( '/(^|[\s(„"])(\p{Ll})/u', static fn( array $m ) => $m[1] . mb_strtoupper( $m[2] ), mb_strtolower( trim( $name ) ) );
		// A letter right after a number is part of it: "Младост 1А".
		$name = (string) preg_replace_callback( '/(\d)(\p{Ll})(?!\p{L})/u', static fn( array $m ) => $m[1] . mb_strtoupper( $m[2] ), $name );
		return (string) preg_replace_callback( '/\b[IVXLC]+\b/iu', static fn( array $m ) => preg_match( '/^(?=[IVXLC])M*(C[MD]|D?C{0,3})(X[CL]|L?X{0,3})(I[XV]|V?I{0,3})$/i', $m[0] ) ? strtoupper( $m[0] ) : $m[0], $name );
	}

	/** Address of a delivery locality for a quote or waybill. */
	public function delivery_address( Delivery $delivery ): ?Address {
		if ( ShipmentRequest::TO_ADDRESS !== $delivery->type ) {
			return null;
		}
		$city = $this->nomenclature()->city( $delivery->city_id );
		// Parts only while they are what the line says (an address edited on the order is a line again).
		$parts = $delivery->address_parts && AddressParts::line( $delivery->address_parts ) === $delivery->address_line ? $delivery->address_parts : array();
		return new Address( $city['name'] ?? $delivery->city_name, $city['post_code'] ?? $delivery->post_code, $delivery->address_line, '', '', '', 'BGR', $city ? $delivery->city_id : null, $parts );
	}

	/** Stable identity of a request for price caching (the receiver identity does not change prices). */
	public function quote_identity( ShipmentRequest $request ): string {
		$vars = get_object_vars( $request );
		unset( $vars['receiver'] );
		$vars['address']           = $request->address?->to_array();
		$vars['origin']['address'] = $request->origin['address'] instanceof Address ? $request->origin['address']->to_array() : null;
		return (string) wp_json_encode( array( $this->id(), $this->environment(), $vars ) );
	}
}
