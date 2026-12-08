<?php
/**
 * BulCommerce → Shipping methods: the couriers at a glance (zones, delivery
 * types, enable / disable) and one settings screen per courier.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Admin\AdminApp;
use BulCommerce\Shipping\Checkout\CourierBrand;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\ShippingModule;

final class CourierSettingsPage {

	public const SLUG = 'bulcom-couriers';

	/** On/off settings of every courier (a stored "yes" or "no"). */
	private const CHECKS = array( 'enabled', 'allow_inspection', 'sms_notification', 'sync_statuses', 'complete_on_delivery', 'variant_attributes', 'auto_dimensions', 'split_parcels', 'show_delivery_date', 'office_map', 'quote_without_destination', 'tracking_to_customer', 'auto_courier_request', 'cod_require_money_transfer', 'charge_when_prepaid' );

	/** Checkout-pricing modes for "Exact price at the checkout": off, only over the weight threshold, or always. */
	private const ACCURATE_PRICING_MODES = array( 'off', 'over7', 'always' );

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 61 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_bulcom_courier_sync', array( $this, 'sync' ) );
		add_action( 'admin_post_bulcom_courier_test', array( $this, 'test_connection' ) );
		add_action( 'admin_post_bulcom_courier_enable', array( $this, 'enable' ) );
		add_action( 'admin_post_bulcom_pickup_enable', array( $this, 'enable_pickup' ) );
		add_action( 'admin_post_bulcom_fluent_offer', array( $this, 'offer_in_fluent' ) );
		add_action( 'admin_post_bulcom_courier_profiles', array( $this, 'load_profiles' ) );
		add_action( 'admin_post_bulcom_other_method', array( $this, 'toggle_other_method' ) );
		add_action( 'wp_ajax_bulcom_reveal_secret', array( $this, 'reveal_secret' ) );
		( new ZonesManager() )->register();
		foreach ( array_keys( CourierProfiles::all() ) as $id ) {
			add_filter( 'option_page_capability_bulcom_courier_' . $id . '_group', static fn() => 'manage_woocommerce' );
		}
	}

	public function menu(): void {
		add_submenu_page( \BulCommerce\Admin\AdminApp::PARENT, __( 'Shipping methods', 'bulcommerce' ), __( 'Shipping methods', 'bulcommerce' ), 'manage_woocommerce', self::SLUG, array( $this, 'render' ) );
	}

	public function register_settings(): void {
		foreach ( CourierProfiles::all() as $id => $profile ) {
			register_setting(
				'bulcom_courier_' . $id . '_group',
				$profile->option(),
				array(
					'type'              => 'array',
					'sanitize_callback' => fn( $input ) => $this->sanitize( $profile, $input ),
				)
			);
		}
	}

	public function sanitize( CourierProfile $profile, $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = $profile->all();
		$out     = array();
		if ( isset( $input['__fields'] ) ) {
			// A form that carries only some of the settings (the API access pop-up): the rest keep their values.
			$shown = array_filter( array_map( 'trim', explode( ',', (string) $input['__fields'] ) ) );
			$input = array_intersect_key( $input, array_flip( $shown ) ) + array_diff_key( $current, array_flip( $shown ) );
			// Credentials (or the environment) were just re-entered: the old connection result no longer
			// applies, so forget it — the status shows "test again" until the next real call.
			$access_keys = array_keys( array_filter( $profile->specific_fields(), static fn( array $spec ): bool => ! empty( $spec['credential'] ) ) );
			if ( array_intersect( $shown, array_merge( $access_keys, array( 'environment' ) ) ) ) {
				$profile->forget_access();
			}
		} else {
			// The access is edited in its own pop-up only: the settings form must never clear it.
			$access = array_keys( array_filter( $profile->specific_fields(), static fn( array $spec ): bool => ! empty( $spec['credential'] ) ) );
			if ( $access ) {
				$access[] = 'environment';
				$input    = array_diff_key( $input, array_flip( $access ) ) + array_intersect_key( $current, array_flip( $access ) );
			}
		}
		// How the map is shown is chosen on the checkout design screen: the settings form keeps it.
		if ( ! isset( $input['map_display'] ) ) {
			$input['map_display'] = $current['map_display'];
		}
		// Whether this courier was switched off here is written by that switch alone. No form carries the
		// field, so without this every save of the settings form answered it with "never was on" and the
		// card left "Switched off" for the list of couriers the shop has never used.
		if ( ! isset( $input['was_on'] ) ) {
			$input['was_on'] = $current['was_on'] ?? '';
		}
		// A courier's own on/off settings are stored the same way.
		$checks  = array_merge( self::CHECKS, array_keys( array_filter( $profile->specific_fields(), static fn( $f ) => 'toggle' === $f['type'] ) ) );
		$enums   = array(
			'origin_type'           => array( 'office', 'address' ),
			'payer'                 => array( 'receiver', 'sender', 'receiver_fixed' ),
			'sender_payment_method' => array( '', 'cash', 'credit' ),
			'auto_create_status'    => array( 'manual', 'placed', 'processing', 'completed' ),
			'declared_value'        => array( 'no', 'cod', 'yes' ),
			'description_content'   => array( 'template', 'products', 'invoice' ),
			'map_display'           => array( 'button', 'inline' ),
			'refresh_interval'      => array( 'off', 'daily', 'weekly', 'monthly' ),
			'status_after_waybill'  => array_merge( array( '' ), function_exists( 'wc_get_order_statuses' ) ? array_map( static fn( $key ) => substr( (string) $key, 3 ), array_keys( wc_get_order_statuses() ) ) : array() ),
		);
		foreach ( $profile->specific_fields() as $key => $field ) {
			if ( 'select' === $field['type'] ) {
				$enums[ $key ] = array_map( 'strval', array_keys( $field['options'] ?? array() ) );
			}
		}
		$secrets = array_keys( array_filter( $profile->specific_fields(), static fn( $f ) => 'password' === $f['type'] ) );
		// The paid-edition parcel options are shown locked (no field) in the free edition, so a free save
		// would otherwise reset them: keep whatever a paid install stored, so a downgrade does not lose it.
		if ( ! \BulCommerce\Edition::is_pro() ) {
			foreach ( array( 'accurate_pricing', 'split_parcels', 'max_parcel_weight' ) as $pro_key ) {
				$input[ $pro_key ] = $current[ $pro_key ] ?? ( $profile->defaults()[ $pro_key ] ?? '' );
			}
		}

		foreach ( $profile->defaults() as $key => $default ) {
			if ( in_array( $key, $checks, true ) ) {
				$out[ $key ] = \BulCommerce\Settings::ticked( $input[ $key ] ?? '' ) ? 'yes' : 'no';
			} elseif ( 'accurate_pricing' === $key ) {
				// A select of three modes; "yes"/"no" are the values the earlier on/off toggle saved.
				$value       = (string) ( $input[ $key ] ?? '' );
				$value       = 'yes' === $value ? 'always' : ( 'no' === $value ? 'off' : $value );
				$out[ $key ] = in_array( $value, self::ACCURATE_PRICING_MODES, true ) ? $value : 'off';
			} elseif ( isset( $enums[ $key ] ) ) {
				$value       = (string) ( $input[ $key ] ?? '' );
				$out[ $key ] = in_array( $value, $enums[ $key ], true ) ? $value : $default;
			} elseif ( in_array( $key, $secrets, true ) ) {
				// An empty secret field keeps the stored secret.
				$out[ $key ] = '' === (string) ( $input[ $key ] ?? '' ) ? (string) $current[ $key ] : trim( (string) $input[ $key ] );
			} elseif ( 'logo_url' === $key ) {
				$out[ $key ] = esc_url_raw( trim( (string) ( $input[ $key ] ?? '' ) ), array( 'https', 'http' ) );
			} elseif ( 'packagings' === $key ) {
				$out[ $key ] = sanitize_textarea_field( (string) ( $input[ $key ] ?? $default ) ); // one packaging per line
			} elseif ( 'base_url' === $key ) {
				$out[ $key ] = esc_url_raw( trim( (string) ( $input[ $key ] ?? '' ) ), array( 'https' ) );
			} else {
				$out[ $key ] = sanitize_text_field( (string) ( $input[ $key ] ?? $default ) );
			}
		}

		// Settings a courier does not have are never stored as on.
		$off = array(
			'inspection'            => array( 'allow_inspection', 'no' ),
			'sms'                   => array( 'sms_notification', 'no' ),
			'receiver_pays'         => array( 'payer', 'sender' ),
			'cod_payout'            => array( 'cod_payout_template', '' ),
			'cod_money_transfer'    => array( 'cod_require_money_transfer', 'no' ),
			'declared_value'        => array( 'declared_value', 'no' ),
			'sender_payment_method' => array( 'sender_payment_method', '' ),
		);
		foreach ( $off as $feature => [ $key, $value ] ) {
			if ( ! $profile->supports( $feature ) ) {
				$out[ $key ] = $value;
			}
		}
		// Only a courier whose receiver can pay has this question at all, and only while that is the
		// answer: the field is not on the form otherwise, and a save would read it as "no" and wipe it.
		if ( ! $profile->supports( 'receiver_pays' ) || 'receiver' !== $out['payer'] ) {
			$out['charge_when_prepaid'] = $current['charge_when_prepaid'] ?? 'no';
		}
		foreach ( array( 'courier_from' => '10:00', 'courier_to' => '17:30' ) as $key => $default ) {
			$out[ $key ] = preg_match( '/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', trim( $out[ $key ] ), $time ) ? sprintf( '%02d:%02d', $time[1], $time[2] ) : $default;
		}
		if ( $out['courier_from'] >= $out['courier_to'] ) {
			$out['courier_from'] = '10:00';
			$out['courier_to']   = '17:30';
			add_settings_error( $profile->option(), 'bulcom_courier_window', __( 'The courier pickup window must end after it starts; 10:00-17:30 was used.', 'bulcommerce' ) );
		}
		$out['display_name'] = mb_substr( $out['display_name'], 0, 60 );
		foreach ( array( 'default_length', 'default_width', 'default_height' ) as $key ) {
			$cm          = (float) str_replace( ',', '.', trim( $out[ $key ] ) );
			$out[ $key ] = $cm > 0 ? (string) round( min( $cm, 500 ), 1 ) : '';
		}
		// The packagings: kept as read, lines that could not be read said and left out.
		$packagings        = \BulCommerce\Shipping\Packaging::parse( (string) $out['packagings'] );
		$out['packagings'] = \BulCommerce\Shipping\Packaging::format( $packagings['items'] );
		foreach ( $packagings['errors'] as $i => $problem ) {
			add_settings_error( $profile->option(), 'bulcom_packaging_' . $i, __( 'Packagings:', 'bulcommerce' ) . ' ' . $problem );
		}

		// A chosen contract profile fills in the sender: its name must match the profile for cash-on-delivery agreements.
		if ( $profile->supports( 'client_profiles' ) ) {
			$chosen = null;
			foreach ( $profile->client_profiles() as $candidate ) {
				$chosen = (string) $candidate['id'] === $out['client_profile'] ? $candidate : $chosen;
			}
			if ( $chosen ) {
				// The courier's own profile is the source: its name and phone are what the waybills
				// and the cash-on-delivery agreements are issued with, so they are never typed here.
				$out['sender_name']  = $chosen['name'];
				$out['sender_phone'] = (string) ( $chosen['phones'][0] ?? $out['sender_phone'] );
				if ( $chosen['juridical'] && '' !== $chosen['mol'] && '' === trim( $out['sender_agent'] ) ) {
					$out['sender_agent'] = $chosen['mol'];
				}
			}
			if ( $chosen && '' !== $out['cod_payout_template'] && $chosen['cod'] && ! in_array( $out['cod_payout_template'], array_column( $chosen['cod'], 'num' ), true ) ) {
				$out['cod_payout_template'] = '';
			}
		}

		if ( 'office' === $out['origin_type'] && ! $profile->supports( 'origin_office' ) && $profile->supports( 'origin_address' ) ) {
			$out['origin_type'] = 'address';
		} elseif ( 'address' === $out['origin_type'] && ! $profile->supports( 'origin_address' ) ) {
			$out['origin_type'] = 'office';
		}

		$error = static fn( string $code, string $message ) => add_settings_error( $profile->option(), $code, $message );
		if ( ! is_numeric( str_replace( ',', '.', $out['default_item_weight'] ) ) || (float) str_replace( ',', '.', $out['default_item_weight'] ) <= 0 ) {
			$out['default_item_weight'] = '0.5';
			$error( 'bulcom_weight', __( 'The default item weight must be a positive number; 0.5 kg was used.', 'bulcommerce' ) );
		}
		if ( 'yes' === $out['enabled'] ) {
			if ( $profile->supports( 'sender_contact' ) && ( '' === $out['sender_name'] || '' === $out['sender_phone'] ) ) {
				$error( 'bulcom_sender', __( 'Sender name and phone are required to create waybills.', 'bulcommerce' ) );
			}
			if ( $profile->supports( 'origin_office' ) && 'office' === $out['origin_type'] && '' === $out['sender_office_code'] ) {
				$error( 'bulcom_origin', __( 'Choose the office you hand parcels in at.', 'bulcommerce' ) );
			}
			foreach ( $profile->settings_problems( $out ) as $i => $problem ) {
				$error( 'bulcom_courier_setting_' . $i, $problem );
			}
		}
		// New credentials or environment: load that account's localities in the background.
		$changed = false;
		foreach ( array_keys( array_filter( $profile->specific_fields(), static fn( $f ) => empty( $f['section'] ) ) ) as $key ) {
			$changed = $changed || ( $out[ $key ] ?? '' ) !== ( $current[ $key ] ?? '' );
		}
		if ( 'yes' === $out['enabled'] && ( $changed || ! $profile->data_loaded() ) ) {
			if ( ! wp_next_scheduled( ShippingModule::NOMENCLATURE_HOOK, array( $profile->id() ) ) ) {
				wp_schedule_single_event( time() + 5, ShippingModule::NOMENCLATURE_HOOK, array( $profile->id() ) );
			}
			// Nudge WordPress to run it soon rather than on some later visit.
			add_action( 'shutdown', static fn() => function_exists( 'spawn_cron' ) ? spawn_cron( time() + 10 ) : null );
		}
		return $out;
	}

	/**
	 * Save courier settings through the settings screen's validation, given the
	 * stored values with some changed.
	 *
	 * @param array<string,string> $changes
	 */
	public static function store( CourierProfile $profile, array $changes ): void {
		// Say which settings this write changes: the access fields are kept unless they are named.
		$values = array_merge( $profile->all(), $changes, array( '__fields' => implode( ',', array_keys( $changes ) ) ) );
		$checks = self::CHECKS;
		$hooked = has_filter( 'sanitize_option_' . $profile->option() );
		if ( $hooked ) {
			// The settings screen sanitises on save: give it form-shaped input (unticked = empty).
			foreach ( $checks as $key ) {
				$values[ $key ] = 'yes' === ( $values[ $key ] ?? '' ) ? 'yes' : '';
			}
		}
		// Outside wp-admin - WP-CLI, cron, the plugin import - WordPress has registered no validation for
		// this option, and a plain write would store whatever it was handed, the "__fields" marker with it,
		// and would never schedule the courier's localities. So it is run here instead.
		update_option( $profile->option(), $hooked ? $values : ( new self() )->sanitize( $profile, $values ) );
		\BulCommerce\Admin\AdminApp::keep_settings_errors( $profile->option() );
	}

	/**
	 * The zone names for a coverage chip: the first few, then "+N more", so a courier in many
	 * zones stays a short chip instead of a wall of names (the full list is in the chip's title).
	 *
	 * @param string[] $zones
	 */
	private static function zone_names( array $zones ): string {
		$zones = array_values( $zones );
		if ( count( $zones ) <= 4 ) {
			return implode( ', ', $zones );
		}
		return implode( ', ', array_slice( $zones, 0, 3 ) ) . ' ' . sprintf( /* translators: %d: how many more zones */ __( '+%d more', 'bulcommerce' ), count( $zones ) - 3 );
	}

	public function enable(): void {
		AdminApp::guard();
		$profile = CourierProfiles::all()[ sanitize_key( wp_unslash( $_POST['courier'] ?? '' ) ) ] ?? null;
		check_admin_referer( 'bulcom_courier_enable' );
		if ( ! $profile ) {
			AdminApp::back( self::SLUG );
		}
		$on = ! empty( $_POST['on'] );
		// Remember that this one was switched off here, so the screen can keep its card instead of
		// sending it back to "Add a courier" with the ones the shop has never used.
		self::store( $profile, array( 'enabled' => $on ? 'yes' : 'no', 'was_on' => $on ? '' : 'yes' ) );
		AdminApp::notice(
			'success',
			$on
				/* translators: %s: courier */
				? sprintf( self::has_zones() ? __( '%s is enabled. Enter its API access and add its delivery methods to a shipping zone.', 'bulcommerce' ) : __( '%s is enabled. Enter its API access, then offer it at the checkout from its card.', 'bulcommerce' ), $profile->name() )
				/* translators: %s: courier */
				: sprintf( __( '%s is disabled: its delivery methods are no longer offered.', 'bulcommerce' ), $profile->name() )
		);
		wp_safe_redirect( $on ? AdminApp::url( self::SLUG, array( 'tab' => $profile->id() ) ) : AdminApp::url( self::SLUG ) );
		exit;
	}

	/**
	 * The courier offered (or no longer offered) at a FluentCart checkout, from its own card.
	 *
	 * It is FluentCart's switch and it stays FluentCart's - the same setting, in the same place - but a
	 * merchant setting a courier up here should not have to go and find it in another plugin's screens.
	 */
	public function offer_in_fluent(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_fluent_offer' );
		$profile = CourierProfiles::all()[ sanitize_key( wp_unslash( $_POST['courier'] ?? '' ) ) ] ?? null;
		if ( ! $profile ) {
			AdminApp::back( self::SLUG );
		}
		$on = ! empty( $_POST['on'] );
		if ( ! \BulCommerce\FluentCart\Setup::offer( $profile, $on ) ) {
			AdminApp::notice( 'error', __( 'FluentCart did not answer, so nothing was changed.', 'bulcommerce' ) );
		} else {
			AdminApp::notice(
				'success',
				$on
					/* translators: %s: courier */
					? sprintf( __( '%s is offered at the checkout.', 'bulcommerce' ), $profile->name() )
					/* translators: %s: courier */
					: sprintf( __( '%s is no longer offered at the checkout. Its prices and settings are kept.', 'bulcommerce' ), $profile->name() )
			);
		}
		wp_safe_redirect( AdminApp::url( self::SLUG ) );
		exit;
	}

	/**
	 * Pickup from the shop switched off (or on) from its card, like every courier beside it.
	 *
	 * It is the shop's own carrier rather than a courier profile, so it has its own setting and its own
	 * handler; what the merchant sees is the same button in the same place. The shops, prices and texts
	 * are left alone: only the methods in the zones are switched off, and switched back on later.
	 */
	public function enable_pickup(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_pickup_enable' );
		$on = ! empty( $_POST['on'] );
		\BulCommerce\Shipping\StorePickup\StorePickup::set_enabled( $on );
		AdminApp::notice(
			'success',
			$on
				? __( 'Pickup from the shop is on again.', 'bulcommerce' )
				: __( 'Pickup from the shop is off: it is no longer offered at the checkout. Your shops and prices are kept.', 'bulcommerce' )
		);
		wp_safe_redirect( AdminApp::url( self::SLUG ) );
		exit;
	}

	/**
	 * Shipping zones offering this courier's methods and the delivery types.
	 *
	 * @return array{zones:string[],types:string[]}
	 */
	/**
	 * Does this shop have shipping zones at all? They are WooCommerce's own idea; on a FluentCart shop
	 * the courier is a carrier that prices any address, so there is no zone to fill, nothing missing
	 * when there is none, and the zones pop-up (a WooCommerce screen) has nothing to show.
	 */
	public static function has_zones(): bool {
		return class_exists( '\WC_Shipping_Zones' );
	}

	/**
	 * On a shop without zones: is this courier switched on as a FluentCart carrier? That is the one
	 * thing a FluentCart merchant has to do, and it is off until they do it, so the card says which.
	 */
	public static function fluent_offers( CourierProfile $profile ): bool {
		if ( ! \BulCommerce\Store::has_fluent() || ! class_exists( '\FluentCart\App\Modules\Shipping\Carriers\Core\BaseCarrierSettings' ) ) {
			return false;
		}
		return ( new \BulCommerce\FluentCart\CarrierSettings( $profile->id() ) )->yes( 'is_active' );
	}

	public static function coverage( CourierProfile $profile ): array {
		$zones = array();
		$types = array();
		// A shipping zone is WooCommerce's own idea. On a shop without it the courier is switched on and
		// priced in the shop's own shipping settings, and there is no zone to report here.
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return array( 'zones' => $zones, 'types' => $types );
		}
		$all   = \WC_Shipping_Zones::get_zones();
		$all[] = array( 'zone_id' => 0 );
		foreach ( $all as $data ) {
			$zone = new \WC_Shipping_Zone( (int) ( $data['zone_id'] ?? $data['id'] ?? 0 ) );
			foreach ( $zone->get_shipping_methods( true ) as $method ) {
				if ( ! str_starts_with( (string) $method->id, 'bulcom_' . $profile->id() . '_' ) ) {
					continue;
				}
				$zones[ $zone->get_id() ] = $zone->get_zone_name();
				if ( $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod ) {
					if ( $method->includes_offices() ) {
						$types['office'] = __( 'Office', 'bulcommerce' );
					}
					if ( $method->includes_lockers() ) {
						$types['locker'] = __( 'Parcel locker', 'bulcommerce' );
					}
				} else {
					$types['address'] = __( 'Address', 'bulcommerce' );
				}
			}
		}
		$types = array_merge( array_intersect_key( array_flip( array( 'office', 'locker', 'address' ) ), $types ), $types );
		return array(
			'zones' => array_values( $zones ),
			'types' => array_values( $types ),
		);
	}

	/**
	 * Delivery methods in the shipping zones that are not the plugin's: WooCommerce's
	 * own (flat rate, free shipping, local pickup) and those of other plugins. They are
	 * offered at the checkout next to the couriers, so they are listed here too.
	 *
	 * @return array<int,array{id:string,instance:int,zone:string,zone_id:int,title:string,method:string,enabled:bool}>
	 */
	public static function other_methods(): array {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return array();
		}
		$zones = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zones[] = new \WC_Shipping_Zone( (int) ( $data['zone_id'] ?? 0 ) );
		}
		$zones[] = new \WC_Shipping_Zone( 0 );

		$out = array();
		foreach ( $zones as $zone ) {
			foreach ( $zone->get_shipping_methods( false ) as $method ) {
				if ( str_starts_with( (string) $method->id, 'bulcom_' ) ) {
					continue;
				}
				$out[] = array(
					'id'       => (string) $method->id,
					'instance' => (int) $method->get_instance_id(),
					'zone'     => $zone->get_id() ? $zone->get_zone_name() : __( 'Everywhere else', 'bulcommerce' ),
					'zone_id'  => (int) $zone->get_id(),
					'title'    => wp_strip_all_tags( (string) ( $method->get_title() ?: $method->get_method_title() ) ),
					'method'   => (string) $method->get_method_title(),
					'enabled'  => 'yes' === $method->enabled,
				);
			}
		}
		return $out;
	}

	/** Whether the block checkout's own "Local pickup" is switched on (a setting of its own, not of a zone). */
	public static function block_pickup_on(): bool {
		$settings = get_option( 'woocommerce_pickup_location_settings', array() );
		return is_array( $settings ) && 'yes' === ( $settings['enabled'] ?? 'no' );
	}

	/** Switches a method of another plugin on or off, exactly as WooCommerce's own zone screen does. */
	public function toggle_other_method(): void {
		$this->guard();
		check_admin_referer( 'bulcom_other_method' );
		$instance = absint( wp_unslash( $_POST['instance'] ?? 0 ) );
		$rows     = array_column( self::other_methods(), null, 'instance' );
		if ( ! isset( $rows[ $instance ] ) ) {
			AdminApp::back( self::SLUG );
		}
		$on = ! $rows[ $instance ]['enabled'];
		if ( ! self::set_other_method( $instance, $on, $rows[ $instance ]['zone_id'], $rows[ $instance ]['id'] ) ) {
			AdminApp::notice( 'error', __( 'The method could not be switched. Please try again.', 'bulcommerce' ) );
			wp_safe_redirect( AdminApp::url( self::SLUG ) . '#other-methods' );
			exit;
		}
		AdminApp::notice(
			'success',
			sprintf(
				$on
					/* translators: %s: method */
					? __( '"%s" is switched on and is offered at the checkout.', 'bulcommerce' )
					/* translators: %s: method */
					: __( '"%s" is switched off and is no longer offered at the checkout.', 'bulcommerce' ),
				$rows[ $instance ]['title']
			)
		);
		wp_safe_redirect( AdminApp::url( self::SLUG ) . '#other-methods' );
		exit;
	}

	/** WooCommerce's own "local pickup" in the zones, whatever its title is. @return array<int,array> */
	public static function pickup_methods(): array {
		return array_values( array_filter( self::other_methods(), static fn( array $row ): bool => 'local_pickup' === $row['id'] ) );
	}

	/** Whether WooCommerce's own "local pickup" is currently offered (an enabled zone method or the block setting). */
	public static function local_pickup_on(): bool {
		foreach ( self::pickup_methods() as $row ) {
			if ( $row['enabled'] ) {
				return true;
			}
		}
		return self::block_pickup_on();
	}

	/**
	 * Switches WooCommerce's own "local pickup" on: an existing one is switched on instead of a second being
	 * added; otherwise one is added to "Everywhere else", free. Returns whether pickup is now offered (added,
	 * switched on, or already on through the block checkout's own "Local pickup" setting).
	 */
	public static function enable_local_pickup(): bool {
		// Already offered (an enabled zone method or the block setting): leave every instance as the merchant
		// set it, so saving this page does not switch on a pickup they had paused in another zone.
		if ( self::local_pickup_on() ) {
			return true;
		}
		$existing = self::pickup_methods();
		if ( $existing ) {
			// None is on: switching pickup on from off turns the switched-off ones on.
			foreach ( $existing as $row ) {
				self::set_other_method( $row['instance'], true, $row['zone_id'], $row['id'] );
			}
			return true;
		}
		if ( ! class_exists( '\WC_Shipping_Zone' ) ) {
			return false;
		}
		$zone     = new \WC_Shipping_Zone( 0 ); // everywhere else: pickup does not depend on where the buyer lives
		$instance = (int) $zone->add_shipping_method( 'local_pickup' );
		if ( $instance <= 0 ) {
			return false;
		}
		update_option(
			'woocommerce_local_pickup_' . $instance . '_settings',
			array(
				'title'      => __( 'Pickup from the shop', 'bulcommerce' ),
				'tax_status' => 'none',
				'cost'       => '',
			),
			'yes'
		);
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		return true;
	}

	/** Switches off every WooCommerce "local pickup" this plugin can see: the zone methods and the block checkout's own "Local pickup" setting (both count as "on" above, so both go off). */
	public static function disable_local_pickup(): void {
		foreach ( self::pickup_methods() as $row ) {
			if ( $row['enabled'] ) {
				self::set_other_method( $row['instance'], false, $row['zone_id'], $row['id'] );
			}
		}
		if ( self::block_pickup_on() ) {
			$settings = get_option( 'woocommerce_pickup_location_settings', array() );
			if ( is_array( $settings ) ) {
				$settings['enabled'] = 'no';
				update_option( 'woocommerce_pickup_location_settings', $settings );
				if ( class_exists( '\WC_Cache_Helper' ) ) {
					\WC_Cache_Helper::get_transient_version( 'shipping', true );
				}
			}
		}
	}

	/**
	 * Switches a shipping method of a zone on or off, the same change WooCommerce's own zone screen
	 * saves. Returns whether the write actually happened, so the caller does not report a switch that
	 * a failed write never made.
	 */
	public static function set_other_method( int $instance, bool $on, int $zone_id = 0, string $method_id = '' ): bool {
		global $wpdb;
		$ok = $wpdb->update( "{$wpdb->prefix}woocommerce_shipping_zone_methods", array( 'is_enabled' => $on ? 1 : 0 ), array( 'instance_id' => $instance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's zone methods table has no API for the switch.
		if ( false === $ok ) {
			return false;
		}
		do_action( 'woocommerce_shipping_zone_method_status_toggled', $instance, $method_id, $zone_id, $on ? 1 : 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		return true;
	}

	/**
	 * How a courier stands right now, for the chips on both screens.
	 *
	 * @return array{tone:string,text:string} tone: ok (green), bad (red), warn (amber) or off
	 */
	public static function state( CourierProfile $profile ): array {
		if ( ! $profile->enabled() ) {
			return array( 'tone' => 'off', 'text' => __( 'Disabled', 'bulcommerce' ) );
		}
		if ( ! $profile->configured() ) {
			return array( 'tone' => 'bad', 'text' => __( 'No API access', 'bulcommerce' ) );
		}
		// A real call to the courier was refused (wrong credentials, no API access): the credentials are
		// there but do not work, so say "not connected" in red rather than a hopeful "loading…".
		if ( $profile->access_failed() ) {
			return array( 'tone' => 'bad', 'text' => __( 'Not connected', 'bulcommerce' ) );
		}
		$places = $profile->nomenclature();
		if ( $places->last_fatal() ) {
			return array( 'tone' => 'bad', 'text' => __( 'The connection to the courier failed', 'bulcommerce' ) );
		}
		if ( ! $profile->ready() ) {
			// Say what happens next: the background download is on its way, or the button loads them.
			return array(
				'tone' => 'warn',
				'text' => wp_next_scheduled( ShippingModule::NOMENCLATURE_HOOK, array( $profile->id() ) )
					? __( 'Localities and offices are being loaded…', 'bulcommerce' )
					: __( 'Localities and offices not loaded yet - use the "Refresh now" button in Connection', 'bulcommerce' ),
			);
		}
		return array( 'tone' => 'ok', 'text' => __( 'Active', 'bulcommerce' ) );
	}

	public static function access_modal_id( CourierProfile $profile ): string {
		return 'bulcom-access-' . $profile->id();
	}

	/**
	 * The couriers this plugin supports that are not in this build.
	 *
	 * The free edition is built without the pro/ folder, so their code is not here at all and they
	 * cannot be listed among the integrations that can be switched on. Named here all the same: a
	 * merchant standing in "Add courier" and reading "2 available integrations" has no way of knowing
	 * that two more are supported, and this screen already says as much about the paid settings it
	 * shows locked. Nothing of the couriers themselves is in these lines - a name, a sentence and a
	 * link - and in the paid edition they are real entries above, so this says nothing there.
	 *
	 * @return array<string,string> courier id => what it delivers
	 */
	private static function pro_couriers(): array {
		if ( \BulCommerce\Edition::is_pro() ) {
			return array();
		}
		return array(
			'eushipments' => __( 'Delivery outside Bulgaria, to the address the buyer enters', 'bulcommerce' ),
			'sameday'     => __( 'Delivery to addresses and to easybox parcel lockers', 'bulcommerce' ),
			'evropat'     => __( 'Delivery to an office and to the buyer\'s address, across Bulgaria', 'bulcommerce' ),
		);
	}

	/** Their names, as the couriers write them. */
	private static function pro_courier_name( string $id ): string {
		$names = array(
			'eushipments' => 'euShipments',
			'sameday'     => 'Sameday',
			'evropat'     => 'Европът',
		);
		return $names[ $id ] ?? $id;
	}

	/** Free in this version, part of the paid edition in the next one. */
	private static function pro_soon_note(): void {
		printf(
			'<div class="bulcom-muted" style="margin-top:4px;font-size:12px">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a></div>',
			esc_html__( 'Free in this version. From the next update this courier is part of BulCommerce Pro.', 'bulcommerce' ),
			esc_url( \BulCommerce\Support\Links::PRODUCT ),
			esc_html__( 'About BulCommerce Pro', 'bulcommerce' )
		);
	}

	/** Beta: still being tested with real accounts; shops that use the courier can help. */
	private static function beta_note(): void {
		printf(
			'<div class="bulcom-muted" style="margin-top:4px;font-size:12px">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a></div>',
			esc_html__( 'Still in beta: tested against the courier\'s documentation, not yet with a live account. Would you like to help with the integration?', 'bulcommerce' ),
			esc_url( \BulCommerce\Support\Links::CONTACT ),
			esc_html__( 'Contact us', 'bulcommerce' )
		);
	}

	/** The API access of a courier, asked for in a pop-up of its own. */
	/**
	 * What this courier last refused to price, in its own words.
	 *
	 * A delivery the courier cannot price is still offered at the checkout, with "not calculated yet"
	 * where the price would be, because losing the order would be worse. That leaves the merchant
	 * looking at a checkout with no price and no reason, while the reason is usually one sentence the
	 * courier already said - so it is said here, on the screen where the setting behind it lives.
	 */
	private static function render_quote_failures( CourierProfile $profile ): void {
		$failures = \BulCommerce\Shipping\QuoteFailures::for_courier( $profile->id() );
		if ( ! $failures ) {
			return;
		}
		?>
		<section class="bulcom-card bulcom-info">
			<span class="bulcom-chip-icon bulcom-chip-icon--amber" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
			<div>
				<strong><?php esc_html_e( 'A delivery could not be priced', 'bulcommerce' ); ?></strong>
				<p class="bulcom-muted" style="margin:4px 0 0">
					<?php esc_html_e( 'The buyer still sees the delivery, with "not calculated yet" instead of a price (or the price table, when it has a tier for the parcel). This is what the courier answered:', 'bulcommerce' ); ?>
				</p>
				<ul style="margin:8px 0 0;padding-left:18px">
					<?php foreach ( $failures as $row ) : ?>
						<li style="margin-bottom:6px">
							<strong><?php echo esc_html( $row['title'] ); ?></strong><br>
							<?php echo esc_html( $row['message'] ); ?>
							<span class="bulcom-muted">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: date and time the courier last refused, 2: how many times it has refused */
										_n( '(last on %1$s, %2$d time)', '(last on %1$s, %2$d times)', (int) $row['count'], 'bulcommerce' ),
										wp_date( 'd.m.Y H:i', (int) $row['time'] ),
										(int) $row['count']
									)
								);
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="bulcom-muted" style="margin:8px 0 0">
					<?php esc_html_e( 'It disappears by itself once the courier prices that delivery again.', 'bulcommerce' ); ?>
				</p>
			</div>
		</section>
		<?php
	}

	private function render_access_modal( CourierProfile $profile, bool $open ): void {
		$specs  = $profile->specific_fields();
		$fields = array_filter( $specs, static fn( array $spec ): bool => ! empty( $spec['credential'] ) );
		if ( ! $fields ) {
			return;
		}
		$s    = $profile->all();
		$name = static fn( string $key ): string => $profile->option() . '[' . $key . ']';
		// The environment is chosen here too: a test environment with the courier's own public
		// account (Econt) needs no access of the shop's own, so the fields are hidden for it.
		$env      = isset( $specs['environment'] ) && 'select' === $specs['environment']['type'] ? $specs['environment'] : null;
		$free_env = $env ? $profile->public_test_environment() : '';
		$saved    = array_keys( $fields );
		?>
		<div class="bulcom-modal" id="<?php echo esc_attr( self::access_modal_id( $profile ) ); ?>" <?php echo $open ? '' : 'hidden'; ?> data-bulcom-modal>
			<div class="bulcom-modal__box bulcom-access" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( self::access_modal_id( $profile ) ); ?>-title">
				<form method="post" action="options.php">
					<?php settings_fields( 'bulcom_courier_' . $profile->id() . '_group' ); ?>
					<input type="hidden" name="<?php echo esc_attr( $name( '__fields' ) ); ?>" value="<?php echo esc_attr( implode( ',', array_merge( $saved, $env ? array( 'environment' ) : array() ) ) ); ?>">
					<div class="bulcom-modal__head">
						<div>
							<h2 id="<?php echo esc_attr( self::access_modal_id( $profile ) ); ?>-title"><?php esc_html_e( 'API access', 'bulcommerce' ); ?></h2>
							<p class="bulcom-muted" style="margin-top:4px"><?php echo esc_html( sprintf( /* translators: %s: courier */ __( 'Your own access to %s. It is kept in the site and used for the waybills.', 'bulcommerce' ), $profile->name() ) ); ?></p>
						</div>
						<button type="button" class="bulcom-link-btn" data-bulcom-close aria-label="<?php esc_attr_e( 'Close', 'bulcommerce' ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'x', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></button>
					</div>
					<div class="bulcom-modal__body" data-bulcom-access <?php echo '' !== $free_env ? 'data-bulcom-access-free="' . esc_attr( $free_env ) . '"' : ''; ?>>
						<div class="bulcom-fields bulcom-fields--doc">
							<?php if ( $env ) : ?>
								<div class="bulcom-field bulcom-field--wide">
									<label for="<?php echo esc_attr( 'bulcom-access-' . $profile->id() . '-environment' ); ?>"><?php echo esc_html( (string) $env['label'] ); ?></label>
									<select id="<?php echo esc_attr( 'bulcom-access-' . $profile->id() . '-environment' ); ?>" name="<?php echo esc_attr( $name( 'environment' ) ); ?>" data-bulcom-access-env>
										<?php foreach ( (array) $env['options'] as $value => $label ) : ?>
											<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) $value, (string) $profile->get( 'environment' ) ); ?>><?php echo esc_html( (string) $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
							<?php endif; ?>
							<?php foreach ( $fields as $key => $spec ) : ?>
								<div class="bulcom-field bulcom-field--wide" data-bulcom-access-field>
									<label for="<?php echo esc_attr( 'bulcom-access-' . $profile->id() . '-' . $key ); ?>"><?php echo esc_html( (string) $spec['label'] ); ?></label>
									<?php if ( 'select' === $spec['type'] ) : ?>
										<select id="<?php echo esc_attr( 'bulcom-access-' . $profile->id() . '-' . $key ); ?>" name="<?php echo esc_attr( $name( $key ) ); ?>">
											<?php foreach ( (array) ( $spec['options'] ?? array() ) as $value => $label ) : ?>
												<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) $value, (string) ( $s[ $key ] ?? '' ) ); ?>><?php echo esc_html( (string) $label ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php elseif ( 'password' === $spec['type'] ) : ?>
										<input type="password" id="<?php echo esc_attr( 'bulcom-access-' . $profile->id() . '-' . $key ); ?>" name="<?php echo esc_attr( $name( $key ) ); ?>" value="" autocomplete="new-password" data-lpignore="true" data-1p-ignore placeholder="<?php echo esc_attr( '' !== (string) ( $s[ $key ] ?? '' ) ? __( '(saved - leave empty to keep)', 'bulcommerce' ) : '' ); ?>"<?php echo self::reveal_attrs( $profile, $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in reveal_attrs(). ?>>
									<?php else : ?>
										<input type="text" id="<?php echo esc_attr( 'bulcom-access-' . $profile->id() . '-' . $key ); ?>" name="<?php echo esc_attr( $name( $key ) ); ?>" value="<?php echo esc_attr( (string) ( $s[ $key ] ?? '' ) ); ?>" autocomplete="off" placeholder="<?php echo esc_attr( (string) ( $spec['placeholder'] ?? '' ) ); ?>">
									<?php endif; ?>
									<?php if ( ! empty( $spec['description'] ) ) : ?>
										<span class="bulcom-muted"><?php echo esc_html( (string) $spec['description'] ); ?></span>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
					<p class="bulcom-muted bulcom-access__note" data-bulcom-access-note hidden><?php esc_html_e( 'The test environment uses the courier\'s own public account, so no access of your own is needed. Choose the live environment to enter yours.', 'bulcommerce' ); ?></p>
					<div class="bulcom-modal__foot">
						<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
						<button type="button" class="bulcom-btn bulcom-btn--ghost" data-bulcom-close><?php esc_html_e( 'Cancel', 'bulcommerce' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/** Logo box for the courier cards. */
	public static function logo_box( CourierProfile $profile, string $class = 'bulcom-courier__logo' ): string {
		$logo = CourierBrand::logo( $profile->id() );
		$html = '' !== $logo['url']
			? '<img src="' . esc_url( $logo['url'] ) . '" alt="' . esc_attr( $profile->name() ) . '">'
			: '<span style="color:' . esc_attr( $logo['color'] ) . '">' . esc_html( $logo['text'] ) . '</span>';
		return '<span class="' . esc_attr( $class ) . '" aria-hidden="true">' . $html . '</span>';
	}

	private function render_overview(): void {
		// Real couriers only: store pickup is a pickup provider, managed on its own add-on page.
		$enabled   = CourierProfiles::couriers_enabled();
		$available = array_diff_key( CourierProfiles::couriers(), $enabled );
		// A courier the shop switched off here keeps a card of its own: pale, labelled and carrying the
		// way back on. Only that - credentials or a method in a zone are not enough, or a courier the
		// shop has never used would sit under "Switched off" reading "Switch on again", which is a
		// strange thing to say about something that was never on.
		$off_cards = array_filter( $available, static fn( $p ) => 'yes' === $p->get( 'was_on' ) );
		$available = array_diff_key( $available, $off_cards );
		// Pickup from the shop is read here as one more card, so the merchant sees it beside the couriers.
		// Switched off it is not an active courier: it belongs with the rest of what can be switched on,
		// and it was standing under "Active couriers" while saying "Disabled" and not being counted.
		$store_profile = CourierProfiles::all()[ \BulCommerce\Shipping\StorePickup\StorePickup::COURIER_ID ] ?? null;
		$store_on      = null !== $store_profile && \BulCommerce\Shipping\StorePickup\StorePickup::enabled();
		$gateways  = function_exists( 'WC' ) && WC()->payment_gateways() ? array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $g ) => 'yes' === $g->enabled ) : array();
		AdminApp::open( self::SLUG );
		?>
		<section class="bulcom-card bulcom-intro">
			<div>
				<h2><?php esc_html_e( 'Couriers', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'Choose which couriers to use. "Shipping zones" sets where each courier is offered and at what price; its own settings (API access, sender, services) open with the gear button.', 'bulcommerce' ); ?></p>
			</div>
			<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AdminApp::url( \BulCommerce\Admin\SetupWizard::SLUG ) ); ?>"><span style="color:#2563eb;display:inline-flex" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'wand', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Setup wizard', 'bulcommerce' ); ?></a>
		</section>

		<?php if ( ! $gateways ) : ?>
			<div class="bulcom-info bulcom-info--warn" data-bulcom-dismissible="payments">
				<span class="bulcom-info__icon">!</span>
				<div>
					<strong><?php esc_html_e( 'Set up payment methods too', 'bulcommerce' ); ?></strong>
					<p><?php esc_html_e( 'Couriers are not enough: the checkout needs at least one enabled payment method (e.g. cash on delivery), otherwise buyers see "No payment methods available".', 'bulcommerce' ); ?> <a href="<?php echo esc_url( AdminApp::url( \BulCommerce\Admin\SettingsPage::SLUG, array( 'open' => 'payment' ) ) . '#bulcom-payment' ); ?>"><?php esc_html_e( 'Set up cash on delivery', 'bulcommerce' ); ?></a></p>
				</div>
			</div>
		<?php endif; ?>

		<div class="bulcom-divider-title"><h3><?php esc_html_e( 'Active couriers', 'bulcommerce' ); ?></h3><span class="bulcom-count"><?php echo esc_html( (string) ( count( $enabled ) + ( $store_on ? 1 : 0 ) ) ); ?></span></div>
		<div class="bulcom-grid bulcom-grid--cards">
			<?php foreach ( $enabled as $profile ) : ?>
				<?php
				$coverage = self::coverage( $profile );
				$ready    = $profile->ready();
				?>
				<section class="bulcom-courier">
					<div class="bulcom-courier__head">
						<?php echo self::logo_box( $profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
						<div style="min-width:0">
							<div class="bulcom-courier__name"><?php echo esc_html( $profile->name() ); ?></div>
							<?php $state = self::state( $profile ); ?>
						<?php
						$missing = 'ok' === $state['tone'] && ! $coverage['zones']
							? ( self::has_zones() ? __( 'Active · no zones', 'bulcommerce' ) : ( ! self::fluent_offers( $profile ) ? __( 'Active · not at the checkout', 'bulcommerce' ) : '' ) )
							: '';
						?>
						<div class="bulcom-state bulcom-state--<?php echo esc_attr( $state['tone'] ); ?>"><?php echo esc_html( '' !== $missing ? $missing : $state['text'] ); ?></div>
						</div>
					</div>
					<div class="bulcom-courier__chips">
						<?php if ( $coverage['zones'] ) : ?>
							<span class="bulcom-chip bulcom-chip--ok" title="<?php echo esc_attr( implode( ', ', $coverage['zones'] ) ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'target', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php echo esc_html( sprintf( /* translators: 1: number of zones, 2: zone names */ _n( '%1$d zone · %2$s', '%1$d zones · %2$s', count( $coverage['zones'] ), 'bulcommerce' ), count( $coverage['zones'] ), self::zone_names( $coverage['zones'] ) ) ); ?></span>
							<span class="bulcom-chip"><?php echo \BulCommerce\Admin\Icon::svg( 'truck', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php echo esc_html( implode( ' · ', $coverage['types'] ) ); ?></span>
						<?php elseif ( self::has_zones() ) : ?>
							<span class="bulcom-chip bulcom-chip--warn"><?php echo \BulCommerce\Admin\Icon::svg( 'target', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php esc_html_e( 'No zones - add its methods', 'bulcommerce' ); ?></span>
						<?php elseif ( \BulCommerce\Store::has_fluent() ) : ?>
							<span class="bulcom-chip <?php echo self::fluent_offers( $profile ) ? 'bulcom-chip--ok' : 'bulcom-chip--warn'; ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'target', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php echo esc_html( self::fluent_offers( $profile ) ? __( 'Offered at the checkout', 'bulcommerce' ) : __( 'Not at the checkout', 'bulcommerce' ) ); ?></span>
						<?php endif; ?>
						<?php if ( $profile->has_environment_choice() ) : ?>
							<span class="bulcom-chip"><?php echo esc_html( 'production' === $profile->get( 'environment' ) ? __( 'Live', 'bulcommerce' ) : __( 'Test environment', 'bulcommerce' ) ); ?></span>
						<?php endif; ?>
					</div>
					<div class="bulcom-courier__foot">
						<?php if ( self::has_zones() ) : ?>
							<button type="button" class="bulcom-btn bulcom-btn--soft" data-bulcom-open="<?php echo esc_attr( ZonesManager::modal_id( $profile ) ); ?>"><?php esc_html_e( 'Shipping zones', 'bulcommerce' ); ?></button>
						<?php elseif ( \BulCommerce\Store::has_fluent() ) : ?>
							<?php $offered = self::fluent_offers( $profile ); ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_fluent_offer' ); ?>
								<input type="hidden" name="action" value="bulcom_fluent_offer">
								<input type="hidden" name="courier" value="<?php echo esc_attr( $profile->id() ); ?>">
								<input type="hidden" name="on" value="<?php echo $offered ? '0' : '1'; ?>">
								<button class="bulcom-btn<?php echo $offered ? ' bulcom-btn--ghost' : ' bulcom-btn--soft'; ?>"><?php echo esc_html( $offered ? __( 'Take out of the checkout', 'bulcommerce' ) : __( 'Offer at the checkout', 'bulcommerce' ) ); ?></button>
							</form>
						<?php endif; ?>
						<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--icon" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'tab' => $profile->id() ) ) ); ?>" title="<?php esc_attr_e( 'Courier settings', 'bulcommerce' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: courier */ __( '%s settings', 'bulcommerce' ), $profile->name() ) ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'settings', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></a>
						<?php
						// Switching the whole courier off, said in words and next to the other two actions: as
						// a bare × in the corner it read like "remove the card" and merchants went looking for
						// a way out zone by zone instead. Nothing in the zones has to be touched, and the
						// confirmation says so.
						?>
						<?php
						// No "are you sure": switching off is visibly undone - the card stays, pale and
						// labelled, with the button that brings it back. A browser that blocks dialogs
						// (or a merchant who has clicked "stop showing these") swallowed the confirm and
						// with it the click, and the button looked dead.
						?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'bulcom_courier_enable' ); ?>
							<input type="hidden" name="action" value="bulcom_courier_enable">
							<input type="hidden" name="courier" value="<?php echo esc_attr( $profile->id() ); ?>">
							<button class="bulcom-btn bulcom-btn--danger" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: courier */ __( 'Switch %s off', 'bulcommerce' ), $profile->name() ) ); ?>"><?php esc_html_e( 'Switch off', 'bulcommerce' ); ?></button>
						</form>
					</div>
				</section>
			<?php endforeach; ?>

			<?php
			// Its settings live on its own screen (a full-width shops table).
			if ( $store_on ) :
				$store_shops = count( \BulCommerce\Shipping\StorePickup\StorePickup::stores() );
				$store_multi = $store_shops > 1;
				$store_logo  = CourierBrand::pickup_logo();
				?>
				<section class="bulcom-courier">
					<div class="bulcom-courier__head">
						<span class="bulcom-courier__logo" aria-hidden="true">
							<?php if ( $store_logo && '' !== (string) $store_logo['url'] ) : ?>
								<img src="<?php echo esc_url( (string) $store_logo['url'] ); ?>" alt="">
							<?php else : ?>
								<span style="font-size:18px">🏬</span>
							<?php endif; ?>
						</span>
						<div style="min-width:0">
							<div class="bulcom-courier__name"><?php esc_html_e( 'Pickup from the shop', 'bulcommerce' ); ?></div>
							<div class="bulcom-state bulcom-state--ok"><?php esc_html_e( 'Active', 'bulcommerce' ); ?></div>
						</div>
					</div>
					<div class="bulcom-courier__chips">
						<span class="bulcom-chip"><?php echo esc_html( $store_multi ? sprintf( /* translators: %d: shop count */ _n( '%d shop', '%d shops', $store_shops, 'bulcommerce' ), $store_shops ) : __( 'One location', 'bulcommerce' ) ); ?></span>
						<span class="bulcom-chip"><?php esc_html_e( 'No API · no waybill', 'bulcommerce' ); ?></span>
					</div>
					<div class="bulcom-courier__foot">
						<a class="bulcom-btn bulcom-btn--soft" href="<?php echo esc_url( \BulCommerce\Shipping\StorePickup\StorePickup::url() ); ?>"><?php echo esc_html( $store_multi ? __( 'Manage shops', 'bulcommerce' ) : __( 'Manage pickup', 'bulcommerce' ) ); ?></a>
						<?php // The shop's own carrier is switched off from its card too: the same button, in the same place, as every courier beside it. ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'bulcom_pickup_enable' ); ?>
							<input type="hidden" name="action" value="bulcom_pickup_enable">
							<button class="bulcom-btn bulcom-btn--danger"><?php esc_html_e( 'Switch off', 'bulcommerce' ); ?></button>
						</form>
					</div>
				</section>
			<?php endif; ?>

			<?php
			// Pickup is one more thing that can be added while it is off and has no card of its own.
			$store_off_card = null !== $store_profile && ! $store_on && 'yes' === ( \BulCommerce\Shipping\StorePickup\StorePickup::all()['was_on'] ?? '' );
			$store_to_add   = null !== $store_profile && ! $store_on && ! $store_off_card;
			$to_add         = count( $available ) + ( $store_to_add ? 1 : 0 );
			$in_pro         = count( self::pro_couriers() );
			// The count says what can be switched on here, and then what else there is - a shop that has
			// added all four free couriers would otherwise lose this card and never see the other two.
			$counted = array();
			if ( $to_add ) {
				/* translators: %d: couriers */
				$counted[] = sprintf( _n( '%d available integration', '%d available integrations', $to_add, 'bulcommerce' ), $to_add );
			}
			if ( $in_pro ) {
				/* translators: %d: couriers */
				$counted[] = sprintf( _n( '%d more in Pro', '%d more in Pro', $in_pro, 'bulcommerce' ), $in_pro );
			}
			?>
			<?php if ( $to_add || $in_pro ) : ?>
				<?php // Adding one more belongs with the couriers that are working, at the end of their row. ?>
				<button type="button" class="bulcom-add-card" data-bulcom-open="bulcom-add-courier">
					<span class="bulcom-add-card__plus" aria-hidden="true">+</span>
					<strong><?php esc_html_e( 'Add courier', 'bulcommerce' ); ?></strong>
					<span class="bulcom-muted"><?php echo esc_html( implode( ' · ', $counted ) ); ?></span>
				</button>
			<?php endif; ?>
		</div>

		<?php if ( $off_cards || $store_off_card ) : ?>
			<div class="bulcom-divider-title"><h3><?php esc_html_e( 'Switched off couriers', 'bulcommerce' ); ?></h3><span class="bulcom-count"><?php echo esc_html( (string) ( count( $off_cards ) + ( $store_off_card ? 1 : 0 ) ) ); ?></span></div>
			<p class="bulcom-muted" style="margin:-4px 0 10px"><?php esc_html_e( 'Not offered at the checkout. Their access, zones and prices are kept and come back with them.', 'bulcommerce' ); ?></p>
			<div class="bulcom-grid bulcom-grid--cards">
				<?php foreach ( $off_cards as $profile ) : ?>
					<section class="bulcom-courier bulcom-courier--off">
						<div class="bulcom-courier__head">
							<?php echo self::logo_box( $profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
							<div style="min-width:0">
								<div class="bulcom-courier__name"><?php echo esc_html( $profile->name() ); ?></div>
								<div class="bulcom-state bulcom-state--off"><?php esc_html_e( 'Switched off', 'bulcommerce' ); ?></div>
							</div>
						</div>
						<div class="bulcom-courier__foot">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_courier_enable' ); ?>
								<input type="hidden" name="action" value="bulcom_courier_enable">
								<input type="hidden" name="courier" value="<?php echo esc_attr( $profile->id() ); ?>">
								<input type="hidden" name="on" value="1">
								<button class="bulcom-btn bulcom-btn--soft"><?php esc_html_e( 'Switch on again', 'bulcommerce' ); ?></button>
							</form>
							<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--icon" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'tab' => $profile->id() ) ) ); ?>" title="<?php esc_attr_e( 'Courier settings', 'bulcommerce' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: courier */ __( '%s settings', 'bulcommerce' ), $profile->name() ) ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'settings', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></a>
						</div>
					</section>
				<?php endforeach; ?>
				<?php if ( $store_off_card ) : ?>
					<section class="bulcom-courier bulcom-courier--off">
						<div class="bulcom-courier__head">
							<?php echo self::logo_box( $store_profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
							<div style="min-width:0">
								<div class="bulcom-courier__name"><?php esc_html_e( 'Pickup from the shop', 'bulcommerce' ); ?></div>
								<div class="bulcom-state bulcom-state--off"><?php esc_html_e( 'Switched off', 'bulcommerce' ); ?></div>
							</div>
						</div>
						<div class="bulcom-courier__foot">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_pickup_enable' ); ?>
								<input type="hidden" name="action" value="bulcom_pickup_enable">
								<input type="hidden" name="on" value="1">
								<button class="bulcom-btn bulcom-btn--soft"><?php esc_html_e( 'Switch on again', 'bulcommerce' ); ?></button>
							</form>
							<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--icon" href="<?php echo esc_url( \BulCommerce\Shipping\StorePickup\StorePickup::url() ); ?>" title="<?php esc_attr_e( 'Manage pickup', 'bulcommerce' ); ?>" aria-label="<?php esc_attr_e( 'Manage pickup', 'bulcommerce' ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'settings', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></a>
						</div>
					</section>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php $others = self::other_methods(); ?>
		<?php if ( $others || self::block_pickup_on() ) : ?>
			<div class="bulcom-divider-title" id="other-methods"><h3><?php esc_html_e( 'Other delivery methods at the checkout', 'bulcommerce' ); ?></h3><span class="bulcom-count"><?php echo esc_html( (string) count( $others ) ); ?></span></div>
			<section class="bulcom-card">
				<p class="bulcom-muted"><?php esc_html_e( 'Methods of WooCommerce itself or of other plugins, in the same shipping zones. Buyers see them next to the couriers; switch off what you do not offer.', 'bulcommerce' ); ?></p>
				<div class="bulcom-other-methods">
					<?php foreach ( $others as $row ) : ?>
						<div class="bulcom-other-method">
							<span class="bulcom-other-method__name">
								<strong><?php echo esc_html( $row['title'] ); ?></strong>
								<span class="bulcom-muted"><?php echo esc_html( $row['method'] . ' · ' . $row['zone'] ); ?></span>
							</span>
							<span class="bulcom-badge <?php echo $row['enabled'] ? 'bulcom-badge--green' : 'bulcom-badge--amber'; ?>"><?php echo esc_html( $row['enabled'] ? __( 'on', 'bulcommerce' ) : __( 'off', 'bulcommerce' ) ); ?></span>
							<a class="bulcom-link-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . $row['zone_id'] ) ); ?>"><?php esc_html_e( 'Settings', 'bulcommerce' ); ?></a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_other_method' ); ?>
								<input type="hidden" name="action" value="bulcom_other_method">
								<input type="hidden" name="instance" value="<?php echo esc_attr( (string) $row['instance'] ); ?>">
								<button class="bulcom-btn bulcom-btn--ghost bulcom-btn--small"><?php echo esc_html( $row['enabled'] ? __( 'Switch off', 'bulcommerce' ) : __( 'Switch on', 'bulcommerce' ) ); ?></button>
							</form>
						</div>
					<?php endforeach; ?>
					<?php if ( self::block_pickup_on() ) : ?>
						<div class="bulcom-other-method">
							<span class="bulcom-other-method__name">
								<strong><?php esc_html_e( 'Local pickup (block checkout)', 'bulcommerce' ); ?></strong>
								<span class="bulcom-muted"><?php esc_html_e( 'A setting of WooCommerce itself, not of a zone: it is offered in every zone.', 'bulcommerce' ); ?></span>
							</span>
							<span class="bulcom-badge bulcom-badge--green"><?php esc_html_e( 'on', 'bulcommerce' ); ?></span>
							<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&section=pickup_location' ) ); ?>"><?php esc_html_e( 'Switch off in WooCommerce', 'bulcommerce' ); ?> →</a>
						</div>
					<?php endif; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php
		foreach ( $enabled as $profile ) {
			if ( self::has_zones() ) {
				ZonesManager::render( $profile, $profile->id() === sanitize_key( wp_unslash( $_GET['zones'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reopen the pop-up after its own action.
			}
		}
		?>
		<div class="bulcom-modal" id="bulcom-add-courier" hidden data-bulcom-modal>
			<div class="bulcom-modal__box" role="dialog" aria-modal="true" aria-labelledby="bulcom-add-courier-title">
				<div class="bulcom-modal__head">
					<div>
						<h2 id="bulcom-add-courier-title"><?php esc_html_e( 'Add courier', 'bulcommerce' ); ?></h2>
						<p class="bulcom-muted" style="margin-top:4px"><?php esc_html_e( 'Enable an integration, then enter its API access and add its methods to a shipping zone.', 'bulcommerce' ); ?></p>
					</div>
					<button type="button" class="bulcom-link-btn" data-bulcom-close aria-label="<?php esc_attr_e( 'Close', 'bulcommerce' ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'x', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></button>
				</div>
				<div class="bulcom-modal__body">
					<?php foreach ( $available as $profile ) : ?>
						<div class="bulcom-picker-row">
							<?php echo self::logo_box( $profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
							<div style="min-width:0">
								<div class="bulcom-courier__name" style="font-size:14px"><?php echo esc_html( $profile->name() ); ?><?php echo $profile->beta() ? ' <span class="bulcom-badge bulcom-badge--amber">' . esc_html__( 'Beta', 'bulcommerce' ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts. ?><?php echo $profile->moving_to_pro() ? ' <span class="bulcom-badge bulcom-badge--amber">' . esc_html__( 'Pro from the next update', 'bulcommerce' ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts. ?></div>
								<div class="bulcom-muted"><?php echo esc_html( $profile->uses_wc_address() ? __( 'Delivery to the address the buyer enters, including abroad', 'bulcommerce' ) : ( $profile->lockers_only() ? __( 'Delivery to parcel lockers', 'bulcommerce' ) : __( 'Delivery to offices and addresses', 'bulcommerce' ) ) ); ?></div>
								<?php if ( $profile->beta() ) : ?>
									<?php self::beta_note(); ?>
								<?php endif; ?>
								<?php if ( $profile->moving_to_pro() ) : ?>
									<?php self::pro_soon_note(); ?>
								<?php endif; ?>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_courier_enable' ); ?>
								<input type="hidden" name="action" value="bulcom_courier_enable">
								<input type="hidden" name="courier" value="<?php echo esc_attr( $profile->id() ); ?>">
								<input type="hidden" name="on" value="1">
								<button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'Add', 'bulcommerce' ); ?></button>
							</form>
						</div>
					<?php endforeach; ?>
					<?php foreach ( self::pro_couriers() as $pro_id => $pro_desc ) : ?>
						<div class="bulcom-picker-row bulcom-picker-row--pro">
							<span class="bulcom-courier__logo" aria-hidden="true">
								<?php $pro_logo = \BulCommerce\Shipping\Checkout\CourierBrand::logo( $pro_id ); ?>
								<?php if ( '' !== $pro_logo['url'] ) : ?>
									<img src="<?php echo esc_url( $pro_logo['url'] ); ?>" alt="<?php echo esc_attr( self::pro_courier_name( $pro_id ) ); ?>">
								<?php else : ?>
									<span style="color:<?php echo esc_attr( $pro_logo['color'] ); ?>"><?php echo esc_html( self::pro_courier_name( $pro_id ) ); ?></span>
								<?php endif; ?>
							</span>
							<div style="min-width:0">
								<div class="bulcom-courier__name" style="font-size:14px"><?php echo esc_html( self::pro_courier_name( $pro_id ) ); ?> <span class="bulcom-badge bulcom-badge--blue"><?php esc_html_e( 'Pro', 'bulcommerce' ); ?></span></div>
								<div class="bulcom-muted"><?php echo esc_html( $pro_desc ); ?></div>
								<div class="bulcom-muted" style="margin-top:4px;font-size:12px"><?php esc_html_e( 'Supported by this plugin, in BulCommerce Pro. The free edition is built without it.', 'bulcommerce' ); ?></div>
							</div>
							<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="<?php echo esc_url( \BulCommerce\Support\Links::PRODUCT ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'About Pro', 'bulcommerce' ); ?></a>
						</div>
					<?php endforeach; ?>
					<?php
					// The shop's own carrier is offered here only while it has no card of its own: switched
					// off from this screen it keeps that card, and listing it twice would be two answers to
					// the same question.
					if ( $store_to_add ) :
						?>
						<div class="bulcom-picker-row">
							<?php echo self::logo_box( $store_profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
							<div style="min-width:0">
								<div class="bulcom-courier__name" style="font-size:14px"><?php esc_html_e( 'Pickup from the shop', 'bulcommerce' ); ?></div>
								<div class="bulcom-muted"><?php esc_html_e( 'Your own carrier: the buyer collects the order from your shop, or you deliver it yourself.', 'bulcommerce' ); ?></div>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_pickup_enable' ); ?>
								<input type="hidden" name="action" value="bulcom_pickup_enable">
								<input type="hidden" name="on" value="1">
								<button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'Add', 'bulcommerce' ); ?></button>
							</form>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		AdminApp::close();
	}

	private function profile_from_request(): CourierProfile {
		$id = sanitize_key( wp_unslash( $_GET['courier'] ?? $_GET['tab'] ?? 'econt' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameters; access is checked separately.
		return CourierProfiles::all()[ $id ] ?? CourierProfiles::get( 'econt' );
	}

	public function sync(): void {
		$profile = $this->profile_from_request();
		check_admin_referer( 'bulcom_courier_sync_' . $profile->id() );
		$this->guard();
		try {
			$counts = $profile->sync_data();
			$this->notice(
				'success',
				isset( $counts['cities'], $counts['offices'] )
					? sprintf( /* translators: 1: localities, 2: offices, 3: courier */ __( 'Loaded %1$d localities and %2$d offices from %3$s.', 'bulcommerce' ), $counts['cities'], $counts['offices'], $profile->name() )
					: sprintf( /* translators: %s: courier */ __( 'Data loaded from %s.', 'bulcommerce' ), $profile->name() ) . ' ' . $profile->data_summary()
			);
		} catch ( \Throwable $e ) {
			$this->notice( 'error', sprintf( /* translators: %s: courier */ __( '%s data could not be loaded:', 'bulcommerce' ), $profile->name() ) . ' ' . $e->getMessage() );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $profile->id() ) );
		exit;
	}

	public function test_connection(): void {
		$profile = $this->profile_from_request();
		check_admin_referer( 'bulcom_courier_test_' . $profile->id() );
		$this->guard();
		try {
			$message = $profile->probe();
			$profile->remember_access( true );
			// Connected but the lists are not there yet (the background download has not run): load them now.
			if ( ! $profile->data_loaded() ) {
				try {
					$counts   = $profile->sync_data();
					$message .= ' ' . ( isset( $counts['cities'], $counts['offices'] )
						? sprintf( /* translators: 1: localities, 2: offices, 3: courier */ __( 'Loaded %1$d localities and %2$d offices from %3$s.', 'bulcommerce' ), $counts['cities'], $counts['offices'], $profile->name() )
						: $profile->data_summary() );
				} catch ( \Throwable $e ) {
					$message .= ' ' . sprintf( /* translators: %s: courier */ __( '%s data could not be loaded:', 'bulcommerce' ), $profile->name() ) . ' ' . $e->getMessage();
				}
			}
			$this->notice( 'success', $message );
		} catch ( \Throwable $e ) {
			$profile->remember_access( false, $e->getMessage() );
			$this->notice( 'error', sprintf( /* translators: %s: courier */ __( '%s connection failed:', 'bulcommerce' ), $profile->name() ) . ' ' . $e->getMessage() . self::load_hint( $e instanceof CourierError ? $e : null ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $profile->id() ) );
		exit;
	}

	/**
	 * A short, pointed hint after a failed profile load, so "invalid username or password" does not
	 * leave the merchant guessing: a refusal is almost always the credentials or the account, a
	 * transport error is a passing network problem.
	 */
	private static function load_hint( ?CourierError $e ): string {
		if ( null === $e ) {
			return '';
		}
		if ( CourierError::REFUSED === $e->kind ) {
			return ' ' . __( 'Check the API username and password (the login for your own account with the courier), that the account is a business account with API access enabled, and that the environment (Demo / Live) matches the account. Confirm the same login works on the courier\'s own site.', 'bulcommerce' );
		}
		if ( CourierError::TRANSPORT === $e->kind || CourierError::NOT_SENT === $e->kind ) {
			return ' ' . __( 'This looks like a temporary connection problem with the courier - try again in a moment.', 'bulcommerce' );
		}
		return '';
	}

	public function load_profiles(): void {
		$profile = $this->profile_from_request();
		check_admin_referer( 'bulcom_courier_profiles_' . $profile->id() );
		$this->guard();
		$to_wizard = 'wizard' === sanitize_key( wp_unslash( $_GET['return'] ?? '' ) );
		$say       = static function ( string $type, string $message ) use ( $to_wizard ): void {
			// The wizard reads a different notice store than this page.
			$to_wizard ? \BulCommerce\Admin\AdminApp::notice( $type, $message ) : set_transient( 'bulcom_couriers_notice_' . get_current_user_id(), compact( 'type', 'message' ), 60 );
		};
		try {
			$profiles = $profile->load_client_profiles();
			$profile->remember_access( true );
			/* translators: 1: number of profiles, 2: courier */
			$say( 'success', sprintf( _n( '%1$d profile loaded from %2$s. Choose it and save: the sender details are filled in from it.', '%1$d profiles loaded from %2$s. Choose one and save: the sender details are filled in from it.', count( $profiles ), 'bulcommerce' ), count( $profiles ), $profile->name() ) );
		} catch ( \Throwable $e ) {
			if ( $e instanceof CourierError && CourierError::REFUSED === $e->kind ) {
				$profile->remember_access( false, $e->getMessage() );
			}
			/* translators: %s: courier */
			$say( 'error', sprintf( __( '%s profiles could not be loaded:', 'bulcommerce' ), $profile->name() ) . ' ' . $e->getMessage() . self::load_hint( $e instanceof CourierError ? $e : null ) );
		}
		wp_safe_redirect( $to_wizard ? CourierWizard::url( $profile, 2 ) : admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $profile->id() ) );
		exit;
	}

	/**
	 * Attributes that give a password field its eye button. The saved secret itself is
	 * never printed into the page: the button asks for it (reveal_secret) only when
	 * clicked, and only when something is saved.
	 */
	public static function reveal_attrs( CourierProfile $profile, string $key ): string {
		$attrs = ' data-bulcom-reveal="' . esc_attr( $profile->id() . ':' . $key ) . '"';
		if ( '' !== (string) $profile->get( $key ) ) {
			$attrs .= ' data-bulcom-reveal-nonce="' . esc_attr( wp_create_nonce( 'bulcom_reveal_' . $profile->id() . '_' . $key ) ) . '"';
		}
		return $attrs;
	}

	/** Whether the delivery-setup helper has anything to offer for this courier. */
	private static function wizard_available( CourierProfile $profile ): bool {
		return $profile->supports( 'receiver_pays' ) || $profile->supports( 'declared_value' ) || $profile->supports( 'inspection' ) || $profile->supports( 'sms' );
	}

	/** The button that opens the delivery-setup helper, for the save bar. '' when there is nothing to set up. */
	private static function wizard_button( CourierProfile $profile ): string {
		if ( ! self::wizard_available( $profile ) ) {
			return '';
		}
		return '<button type="button" class="bulcom-btn bulcom-btn--ghost" data-bulcom-wiz="' . esc_attr( 'bulcom-wiz-' . $profile->id() ) . '"><span style="color:#2563eb;display:inline-flex;vertical-align:-2px;margin-right:5px" aria-hidden="true">' . \BulCommerce\Admin\Icon::svg( 'truck', 15 ) . '</span>' . esc_html__( 'Delivery setup helper', 'bulcommerce' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG + escaped text.
	}

	/**
	 * A plain-language, step-by-step helper for the courier's delivery settings: who pays the delivery, and the
	 * extra services that courier offers. Launched from the save bar; each step says what the choice achieves and
	 * "Apply" FILLS the matching form fields for the merchant to review and save. It only fills the form (no save,
	 * no AJAX), so the plain fields keep working even if the script does not run.
	 */
	private static function setup_wizard( CourierProfile $profile ): void {
		if ( ! self::wizard_available( $profile ) ) {
			return;
		}
		$option = $profile->option();
		$uid    = 'bulcom-wiz-' . $profile->id();

		$pay = array();
		if ( $profile->supports( 'receiver_pays' ) ) {
			$pay[] = array( 'title' => __( 'The customer pays the delivery to the courier on receipt', 'bulcommerce' ), 'desc' => __( 'At the checkout the delivery shows as "paid to the courier on delivery" and is not added to the order. Cash on delivery is the goods only, and nothing for the delivery goes through your courier account.', 'bulcommerce' ), 'payer' => 'receiver', 'method' => '' );
			$pay[] = array( 'title' => __( 'The delivery is included in the order total (I settle with the courier)', 'bulcommerce' ), 'desc' => __( 'The delivery price is charged in the order and collected with the cash on delivery. The courier bills you for the service on your contract, and you recover it from the cash on delivery.', 'bulcommerce' ), 'payer' => 'sender', 'method' => '' );
			if ( $profile->supports( 'receiver_fixed' ) ) {
				$pay[] = array( 'title' => __( 'The customer pays a fixed price; I cover the rest', 'bulcommerce' ), 'desc' => __( 'The customer pays exactly the delivery price you set; the courier bills you the difference. This needs a third-party-payer agreement with the courier.', 'bulcommerce' ), 'payer' => 'receiver_fixed', 'method' => '' );
			}
		}
		$has_services = $profile->supports( 'declared_value' ) || $profile->supports( 'inspection' ) || $profile->supports( 'sms' );

		echo '<div class="bulcom-wiz" id="' . esc_attr( $uid ) . '" data-option="' . esc_attr( $option ) . '" hidden role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Delivery setup helper', 'bulcommerce' ) . '"><div class="bulcom-wiz__box">';
		echo '<div class="bulcom-wiz__head"><strong>' . esc_html__( 'Delivery setup helper', 'bulcommerce' ) . '</strong><span class="bulcom-wiz__count" data-wiz-counter></span><button type="button" class="bulcom-wiz__x" data-wiz-close aria-label="' . esc_attr__( 'Close', 'bulcommerce' ) . '">&times;</button></div>';

		if ( $pay ) {
			echo '<div class="bulcom-wiz__body" data-wiz-step><h4 class="bulcom-wiz__q">' . esc_html__( 'Who pays the delivery?', 'bulcommerce' ) . '</h4><div class="bulcom-wiz__list">';
			foreach ( $pay as $i => $sc ) {
				echo '<label class="bulcom-wiz__card"><input type="radio" name="' . esc_attr( $uid ) . '-pay" value="' . (int) $i . '" data-payer="' . esc_attr( $sc['payer'] ) . '" data-method="' . esc_attr( $sc['method'] ) . '"' . ( 0 === $i ? ' checked' : '' ) . '><span class="bulcom-wiz__text"><span class="bulcom-wiz__title">' . esc_html( $sc['title'] ) . '</span><span class="bulcom-wiz__desc">' . esc_html( $sc['desc'] ) . '</span></span></label>';
			}
			echo '</div></div>';
		}
		if ( $has_services ) {
			echo '<div class="bulcom-wiz__body" data-wiz-step hidden><h4 class="bulcom-wiz__q">' . esc_html__( 'Extra services', 'bulcommerce' ) . '</h4><div class="bulcom-wiz__list">';
			if ( $profile->supports( 'declared_value' ) ) {
				$dv = (string) $profile->get( 'declared_value' );
				echo '<div class="bulcom-wiz__svc"><span class="bulcom-wiz__title">' . esc_html__( 'Declared value (insurance)', 'bulcommerce' ) . '</span><select data-wiz-select="declared_value">';
				foreach ( array( 'no' => __( 'Never', 'bulcommerce' ), 'cod' => __( 'With cash on delivery', 'bulcommerce' ), 'yes' => __( 'Always', 'bulcommerce' ) ) as $v => $t ) {
					echo '<option value="' . esc_attr( $v ) . '"' . selected( $v, $dv, false ) . '>' . esc_html( $t ) . '</option>';
				}
				echo '</select></div>';
			}
			foreach ( array( 'inspection' => array( 'allow_inspection', __( 'Let the receiver inspect before paying', 'bulcommerce' ) ), 'sms' => array( 'sms_notification', __( 'SMS notification for the receiver', 'bulcommerce' ) ) ) as $feat => $spec ) {
				if ( $profile->supports( $feat ) ) {
					echo '<label class="bulcom-wiz__svc bulcom-wiz__svc--check"><input type="checkbox" data-wiz-check="' . esc_attr( $spec[0] ) . '"' . checked( 'yes', $profile->get( $spec[0] ), false ) . '><span class="bulcom-wiz__title">' . esc_html( $spec[1] ) . '</span></label>';
				}
			}
			echo '</div></div>';
		}

		echo '<div class="bulcom-wiz__foot"><button type="button" class="button" data-wiz-back hidden>&larr; ' . esc_html__( 'Back', 'bulcommerce' ) . '</button><span style="flex:1"></span><button type="button" class="button" data-wiz-close>' . esc_html__( 'Cancel', 'bulcommerce' ) . '</button><button type="button" class="button" data-wiz-next hidden>' . esc_html__( 'Next', 'bulcommerce' ) . ' &rarr;</button><button type="button" class="button button-primary" data-wiz-apply>' . esc_html__( 'Apply the settings', 'bulcommerce' ) . '</button></div>';
		echo '</div></div>';
		echo '<style>.bulcom-wiz{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(0,0,0,.55)}.bulcom-wiz[hidden]{display:none}.bulcom-wiz__box{width:min(580px,100%);max-height:88vh;display:flex;flex-direction:column;background:#fff;border-radius:10px;box-shadow:0 12px 44px rgba(0,0,0,.3)}.bulcom-wiz__head{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #e3e6ec;font-size:15px}.bulcom-wiz__head strong{flex:1}.bulcom-wiz__count{font-size:12px;color:#646970}.bulcom-wiz__x{border:0;background:none;font-size:22px;line-height:1;cursor:pointer;color:#646970}.bulcom-wiz__body{padding:14px 16px;overflow:auto}.bulcom-wiz__body[hidden]{display:none}.bulcom-wiz__q{margin:0 0 10px;font-size:14px}.bulcom-wiz__list{display:flex;flex-direction:column;gap:10px}.bulcom-wiz__card{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border:1px solid #dbe3ee;border-radius:9px;cursor:pointer;transition:border-color .15s,background .15s}.bulcom-wiz__card:hover{border-color:#2271b1;background:#f6fafe}.bulcom-wiz__card:has(input:checked){border-color:#2271b1;background:#eef6fd;box-shadow:0 0 0 1px #2271b1}.bulcom-wiz__card input{margin-top:3px}.bulcom-wiz__title{display:block;font-weight:600;color:#1d2327}.bulcom-wiz__desc{display:block;font-size:12.5px;color:#50575e;line-height:1.5;margin-top:3px}.bulcom-wiz__svc{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid #e3e6ec;border-radius:9px}.bulcom-wiz__svc .bulcom-wiz__title{flex:1}.bulcom-wiz__svc--check{cursor:pointer}.bulcom-wiz__foot{display:flex;align-items:center;gap:8px;padding:12px 16px;border-top:1px solid #e3e6ec}</style>';
		$js = '(function(){var UID=' . wp_json_encode( $uid ) . ',OPT=' . wp_json_encode( $option ) . ';var m=document.getElementById(UID),b=document.querySelector(\'[data-bulcom-wiz="\'+UID+\'"]\');if(!m||!b){return;}var steps=m.querySelectorAll("[data-wiz-step]"),i=0;var back=m.querySelector("[data-wiz-back]"),next=m.querySelector("[data-wiz-next]"),ap=m.querySelector("[data-wiz-apply]"),c=m.querySelector("[data-wiz-counter]");function show(){for(var k=0;k<steps.length;k++){steps[k].hidden=k!==i;}back.hidden=i===0;next.hidden=i>=steps.length-1;ap.hidden=i<steps.length-1;c.textContent=(i+1)+" / "+steps.length;}function flash(el){if(!el){return;}el.style.transition="background-color .3s";el.style.backgroundColor="#fff3cd";setTimeout(function(){el.style.backgroundColor="";},1400);}function setSel(n,v){var el=document.querySelector(\'select[name="\'+OPT+"["+n+\']"]\');if(!el){return;}el.value=v;el.dispatchEvent(new Event("change",{bubbles:true}));flash(el);}function setChk(n,on){var el=document.querySelector(\'input[name="\'+OPT+"["+n+\']"]\');if(!el){return;}el.checked=on;el.dispatchEvent(new Event("change",{bubbles:true}));flash(el.closest("label")||el);}function apply(){var r=m.querySelector(\'input[name="\'+UID+\'-pay"]:checked\');if(r){setSel("payer",r.getAttribute("data-payer"));setSel("sender_payment_method",r.getAttribute("data-method"));}m.querySelectorAll("[data-wiz-select]").forEach(function(s){setSel(s.getAttribute("data-wiz-select"),s.value);});m.querySelectorAll("[data-wiz-check]").forEach(function(x){setChk(x.getAttribute("data-wiz-check"),x.checked);});m.hidden=true;}b.addEventListener("click",function(){i=0;show();m.hidden=false;});m.addEventListener("click",function(e){if(e.target===m||e.target.closest("[data-wiz-close]")){m.hidden=true;return;}if(e.target.closest("[data-wiz-next]")){if(i<steps.length-1){i++;show();}return;}if(e.target.closest("[data-wiz-back]")){if(i>0){i--;show();}return;}if(e.target.closest("[data-wiz-apply]")){apply();}});document.addEventListener("keydown",function(e){if("Escape"===e.key&&!m.hidden){m.hidden=true;}});})();';
		wp_print_inline_script_tag( $js ); // phpcs:ignore WordPress.WP.EnqueuedResources -- small, screen-specific helper script.
	}

	/** Sends one saved courier password to a shop manager who asked to see it. */
	public function reveal_secret(): void {
		[ $courier, $key ] = array_pad( explode( ':', sanitize_text_field( wp_unslash( $_POST['secret'] ?? '' ) ), 2 ), 2, '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below, per courier and field.
		$courier           = sanitize_key( $courier );
		$key               = sanitize_key( $key );
		check_ajax_referer( 'bulcom_reveal_' . $courier . '_' . $key );
		nocache_headers();
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		$spec    = $profile ? ( $profile->specific_fields()[ $key ] ?? null ) : null;
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $spec || 'password' !== ( $spec['type'] ?? '' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( array( 'value' => (string) $profile->get( $key ) ) );
	}

	private function guard(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
	}

	private function notice( string $type, string $message ): void {
		set_transient( 'bulcom_couriers_notice_' . get_current_user_id(), compact( 'type', 'message' ), 60 );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! isset( $_GET['tab'] ) && ! isset( $_GET['courier'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameters.
			$this->render_overview();
			return;
		}
		// Store pickup has its own screen (no API, no waybills, so the standard courier settings do not
		// apply). Redirect there whether it is a registered pickup provider (paid) or just the store id
		// (free, where it is not in the courier registry at all).
		$requested = sanitize_key( wp_unslash( $_GET['tab'] ?? $_GET['courier'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		$profile   = $this->profile_from_request();
		if ( \BulCommerce\Shipping\StorePickup\StorePickup::COURIER_ID === $requested || $profile->pickup_provider() ) {
			wp_safe_redirect( \BulCommerce\Shipping\StorePickup\StorePickup::url() );
			exit;
		}
		$s       = $profile->all();
		$places  = $profile->nomenclature();
		$name    = static fn( string $key ): string => $profile->option() . '[' . $key . ']';

		$notice = get_transient( 'bulcom_couriers_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'bulcom_couriers_notice_' . get_current_user_id() );
			AdminApp::notice( 'error' === $notice['type'] ? 'error' : 'success', (string) $notice['message'] );
		}
		$fatal = $places->last_fatal();
		AdminApp::open( self::SLUG, 'bulcom-courier-screen' );
		?>
			<div class="bulcom-toolbar">
				<a class="bulcom-seg" href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>">← <?php esc_html_e( 'All couriers', 'bulcommerce' ); ?></a>
				<div class="bulcom-seg-group">
					<?php // Only the couriers in use (and the one open, if it is not); others are added from "All couriers". ?>
					<?php foreach ( array_filter( CourierProfiles::couriers(), static fn( $tab ) => $tab->enabled() || $tab->id() === $profile->id() ) as $id => $tab ) : ?>
						<a class="bulcom-seg<?php echo $id === $profile->id() ? ' is-active' : ''; ?>" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'tab' => $id ) ) ); ?>">
							<?php echo esc_html( $tab->name() ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
			settings_errors( $profile->option() );
			$coverage = self::coverage( $profile );
			$field    = static function ( string $label, string $control, string $help = '', bool $wide = false ): void {
				printf(
					'<div class="bulcom-field%1$s"><span class="bulcom-field__label">%2$s</span>%3$s%4$s</div>',
					$wide ? ' bulcom-field--wide' : '',
					esc_html( $label ),
					$control, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls are built escaped below.
					'' !== $help ? '<span class="bulcom-muted">' . esc_html( $help ) . '</span>' : ''
				);
			};
			$input    = static fn( string $key, string $placeholder = '', string $type = 'text', string $extra = '' ): string => sprintf( '<input type="%1$s" name="%2$s" value="%3$s" placeholder="%4$s" aria-label="%4$s" autocomplete="off" %5$s>', esc_attr( $type ), esc_attr( $name( $key ) ), esc_attr( $s[ $key ] ?? '' ), esc_attr( $placeholder ), $extra );
			$select   = static function ( string $key, array $options, string $extra = '' ) use ( $name, $s ): string {
				$html = '<select name="' . esc_attr( $name( $key ) ) . '" ' . $extra . '>';
				foreach ( $options as $value => $label ) {
					$html .= '<option value="' . esc_attr( (string) $value ) . '" ' . selected( (string) $value, (string) ( $s[ $key ] ?? '' ), false ) . '>' . esc_html( $label ) . '</option>';
				}
				return $html . '</select>';
			};
			$toggle   = static fn( string $key, string $title, string $help = '' ): string => sprintf( '<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">%1$s</span>%2$s</span><input type="checkbox" class="bulcom-switch" name="%3$s" value="yes" %4$s></label>', esc_html( $title ), '' !== $help ? '<span class="bulcom-toggle__help">' . esc_html( $help ) . '</span>' : '', esc_attr( $name( $key ) ), checked( 'yes', $s[ $key ] ?? '', false ) );
		?>
			<?php if ( $fatal ) : ?>
				<div class="bulcom-flash bulcom-flash--error"><?php echo esc_html( sprintf( /* translators: %s: PHP error */ __( 'The last attempt to load courier data crashed: %s', 'bulcommerce' ), $fatal['message'] ) ); ?></div>
			<?php elseif ( $profile->access_failed() ) : ?>
				<div class="bulcom-flash bulcom-flash--error">
					<?php
					$access_msg = $profile->access_error();
					echo esc_html(
						'' !== $access_msg
						/* translators: 1: courier, 2: reason */
						? sprintf( __( 'Not connected to %1$s: %2$s', 'bulcommerce' ), $profile->name(), $access_msg )
						/* translators: %s: courier */
						: sprintf( __( 'Not connected to %s - check the API access below.', 'bulcommerce' ), $profile->name() )
					);
					?>
				</div>
			<?php endif; ?>

			<section class="bulcom-card bulcom-courier-head">
				<?php echo self::logo_box( $profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
				<div class="bulcom-courier-head__main">
					<h2><?php echo esc_html( $profile->name() ); ?></h2>
					<div class="bulcom-courier__chips">
						<?php $state = self::state( $profile ); ?>
						<span class="bulcom-chip bulcom-chip--<?php echo esc_attr( $state['tone'] ); ?>"><?php echo esc_html( $state['text'] ); ?></span>
						<?php if ( $profile->beta() ) : ?>
							<span class="bulcom-chip bulcom-chip--warn"><?php esc_html_e( 'Beta', 'bulcommerce' ); ?></span>
						<?php endif; ?>
						<?php if ( $profile->moving_to_pro() ) : ?>
							<span class="bulcom-chip bulcom-chip--warn"><?php esc_html_e( 'Pro from the next update', 'bulcommerce' ); ?></span>
						<?php endif; ?>
						<?php if ( $profile->has_environment_choice() ) : ?>
							<span class="bulcom-chip"><?php echo esc_html( 'production' === $profile->get( 'environment' ) ? __( 'Live', 'bulcommerce' ) : __( 'Test environment', 'bulcommerce' ) ); ?></span>
						<?php endif; ?>
						<?php
						if ( $coverage['zones'] ) {
							$where = array( '', self::zone_names( $coverage['zones'] ) );
						} elseif ( self::has_zones() ) {
							$where = array( 'bulcom-chip--warn', __( 'No zones - add its methods', 'bulcommerce' ) );
						} else {
							$where = self::fluent_offers( $profile )
								? array( 'bulcom-chip--ok', __( 'Offered at the checkout', 'bulcommerce' ) )
								: array( 'bulcom-chip--warn', __( 'Not at the checkout', 'bulcommerce' ) );
						}
						?>
						<span class="bulcom-chip <?php echo esc_attr( $where[0] ); ?>" title="<?php echo esc_attr( implode( ', ', $coverage['zones'] ) ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'target', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php echo esc_html( $where[1] ); ?></span>
					</div>
					<p class="bulcom-muted"><?php echo esc_html( $profile->data_summary() ); ?></p>
					<?php if ( $profile->beta() ) : ?>
						<?php self::beta_note(); ?>
					<?php endif; ?>
					<?php if ( $profile->moving_to_pro() ) : ?>
						<?php self::pro_soon_note(); ?>
					<?php endif; ?>
				</div>
				<div class="bulcom-courier-head__actions">
					<a class="bulcom-btn bulcom-btn--soft" href="<?php echo esc_url( CourierWizard::url( $profile ) ); ?>"><span style="color:#2563eb;display:inline-flex;vertical-align:-2px;margin-right:5px" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'wand', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Setup wizard', 'bulcommerce' ); ?></a>
					<?php if ( $profile->configured() ) : ?>
						<?php if ( self::has_zones() ) : ?>
							<button type="button" class="bulcom-btn" data-bulcom-open="<?php echo esc_attr( ZonesManager::modal_id( $profile ) ); ?>"><?php esc_html_e( 'Shipping zones', 'bulcommerce' ); ?></button>
						<?php elseif ( \BulCommerce\Store::has_fluent() ) : ?>
							<?php $offered = self::fluent_offers( $profile ); ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'bulcom_fluent_offer' ); ?>
								<input type="hidden" name="action" value="bulcom_fluent_offer">
								<input type="hidden" name="courier" value="<?php echo esc_attr( $profile->id() ); ?>">
								<input type="hidden" name="on" value="<?php echo $offered ? '0' : '1'; ?>">
								<button class="bulcom-btn"><?php echo esc_html( $offered ? __( 'Take out of the checkout', 'bulcommerce' ) : __( 'Offer at the checkout', 'bulcommerce' ) ); ?></button>
							</form>
						<?php endif; ?>
						<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_test&courier=' . $profile->id() ), 'bulcom_courier_test_' . $profile->id() ) ); ?>"><?php esc_html_e( 'Test connection', 'bulcommerce' ); ?></a>
					<?php endif; ?>
					<button type="button" class="bulcom-btn<?php echo $profile->configured() ? ' bulcom-btn--ghost' : ''; ?>" data-bulcom-open="<?php echo esc_attr( self::access_modal_id( $profile ) ); ?>">
						<?php echo esc_html( $profile->configured() ? __( 'Change the API access', 'bulcommerce' ) : __( 'Enter the API access', 'bulcommerce' ) ); ?>
					</button>
				</div>
			</section>
			<?php if ( self::has_zones() ) : ?>
				<?php ZonesManager::render( $profile, $profile->id() === sanitize_key( wp_unslash( $_GET['zones'] ?? '' ) ), $profile->id() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reopen the pop-up after its own action. ?>
			<?php endif; ?>
			<?php $this->render_access_modal( $profile, ! $profile->configured() ); ?>

			<form method="post" action="options.php" class="bulcom-courier-form">
				<?php settings_fields( 'bulcom_courier_' . $profile->id() . '_group' ); ?>

				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Connection', 'bulcommerce' ); ?></h2>
					<div class="bulcom-toggles">
						<?php echo $toggle( 'enabled', sprintf( /* translators: %s: courier */ __( 'Offer %s at the checkout', 'bulcommerce' ), $profile->name() ), __( 'Its delivery methods are shown in the shipping zones they are added to.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped. ?>
						<?php
						// A courier's own on/off settings that belong to no section. They are switches, so they go
						// here beside the other switches: left to the field loop below they would fall through to
						// its text input and ask the merchant to type "no" or "yes" into a box, which is what BOX
						// NOW's cash-on-delivery setting did.
						if ( $profile->configured() ) {
							foreach ( $profile->specific_fields() as $key => $spec ) {
								if ( ! empty( $spec['section'] ) || ! empty( $spec['credential'] ) || 'toggle' !== $spec['type'] ) {
									continue;
								}
								echo $toggle( $key, (string) $spec['label'], (string) ( $spec['description'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
							}
						}
						?>
					</div>
					<div class="bulcom-fields">
						<?php
						// The environment is chosen in the API access pop-up together with the credentials.
						$in_access = (bool) array_filter( $profile->specific_fields(), static fn( array $spec ): bool => ! empty( $spec['credential'] ) );
						foreach ( $profile->specific_fields() as $key => $spec ) {
							if ( ! empty( $spec['section'] ) || ! empty( $spec['credential'] ) || ( $in_access && 'environment' === $key ) ) {
								continue; // in its own section below, or in the API access pop-up
							}
							if ( 'toggle' === $spec['type'] ) {
								continue; // a switch, rendered with the other switches above
							}
							if ( ! $profile->configured() ) {
								continue; // how the courier is used is set up after it can be reached at all
							}
							if ( 'select' === $spec['type'] ) {
								$control = $select( $key, $spec['options'] );
							} elseif ( 'readonly' === $spec['type'] ) {
								$control = '<input type="text" class="code" readonly value="' . esc_attr( (string) ( $spec['value'] ?? '' ) ) . '" onfocus="this.select()">';
							} elseif ( 'password' === $spec['type'] ) {
								$control = sprintf( '<input type="password" name="%1$s" value="" autocomplete="new-password" data-lpignore="true" data-1p-ignore placeholder="%2$s"%3$s>', esc_attr( $name( $key ) ), esc_attr( $s[ $key ] ? __( '(saved - leave empty to keep)', 'bulcommerce' ) : '' ), self::reveal_attrs( $profile, $key ) );
							} else {
								$control = $input( $key, (string) ( $spec['placeholder'] ?? '' ) );
							}
							$field( (string) $spec['label'], $control, (string) ( $spec['description'] ?? '' ), 'readonly' === $spec['type'] );
						}
						// How often the paid edition refreshes this one courier's localities and offices by
						// itself — set per courier, so you need not refresh every courier on the same cadence.
						if ( $profile->configured() ) {
							if ( \BulCommerce\Edition::is_pro() ) {
								$ri   = $profile->get( 'refresh_interval' ) ?: 'weekly';
								$opts = array(
									'off'     => __( 'Off (manual only)', 'bulcommerce' ),
									'daily'   => __( 'Every day', 'bulcommerce' ),
									'weekly'  => __( 'Every week', 'bulcommerce' ),
									'monthly' => __( 'Every month', 'bulcommerce' ),
								);
								$sel = '<select name="' . esc_attr( 'bulcom_courier_' . $profile->id() . '[refresh_interval]' ) . '">';
								foreach ( $opts as $v => $l ) {
									$sel .= '<option value="' . esc_attr( $v ) . '"' . selected( $ri, $v, false ) . '>' . esc_html( $l ) . '</option>';
								}
								$sel .= '</select>';
								$sel .= ' <a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_sync&courier=' . $profile->id() ), 'bulcom_courier_sync_' . $profile->id() ) ) . '">' . esc_html__( 'Refresh now', 'bulcommerce' ) . '</a>';
								$field( __( 'Refresh localities and offices automatically', 'bulcommerce' ), $sel, __( 'This courier is refreshed on its own on this cadence; "off" leaves it to the Refresh now button here. You can refresh it by hand at any time.', 'bulcommerce' ), false );
							} else {
								// Free edition, two clear rows: first the manual refresh it can actually use, then a
								// locked preview of the Pro schedule so the shop sees what the paid edition adds. The
								// preview select has no name and is disabled, so nothing submits or is saved - it is
								// purely visual.
								$refresh = '<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_sync&courier=' . $profile->id() ), 'bulcom_courier_sync_' . $profile->id() ) ) . '">' . esc_html__( 'Refresh now', 'bulcommerce' ) . '</a>';
								$field( __( 'Localities and offices', 'bulcommerce' ), $refresh, __( 'Download this courier\'s latest localities and offices by hand.', 'bulcommerce' ), false );

								$preview = array( __( 'Off (manual only)', 'bulcommerce' ), __( 'Every day', 'bulcommerce' ), __( 'Every week', 'bulcommerce' ), __( 'Every month', 'bulcommerce' ) );
								$teaser  = '<span class="bulcom-lockrow"><span class="bulcom-lockselect"><select class="bulcom-lockselect__select" disabled aria-disabled="true" tabindex="-1" aria-label="' . esc_attr__( 'Automatic refresh on a schedule', 'bulcommerce' ) . '">';
								foreach ( $preview as $i => $l ) {
									$teaser .= '<option' . selected( $i, 2, false ) . '>' . esc_html( $l ) . '</option>';
								}
								$teaser .= '</select><span class="bulcom-lockselect__lock" aria-hidden="true">' . \BulCommerce\Admin\Icon::svg( 'lock', 13 ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
								$teaser .= '<span class="bulcom-badge bulcom-badge--blue">' . esc_html__( 'Pro', 'bulcommerce' ) . '</span></span>';
								$field( __( 'Automatic refresh on a schedule', 'bulcommerce' ), $teaser, __( 'In Pro the offices refresh on their own: every day, every week or every month.', 'bulcommerce' ), false );
							}
						}
						?>
					</div>
					<div class="bulcom-savebar">
						<button type="button" class="bulcom-btn" data-bulcom-open="<?php echo esc_attr( self::access_modal_id( $profile ) ); ?>"><?php echo esc_html( $profile->configured() ? __( 'API access', 'bulcommerce' ) : __( 'Enter the API access', 'bulcommerce' ) ); ?></button>
						<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_test&courier=' . $profile->id() ), 'bulcom_courier_test_' . $profile->id() ) ); ?>"><?php esc_html_e( 'Test connection', 'bulcommerce' ); ?></a>
						<?php if ( $profile->configured() ) : ?>
							<button class="bulcom-btn bulcom-btn--ghost"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
						<?php else : ?>
							<span class="bulcom-muted"><?php esc_html_e( 'The rest of the settings open once the access is saved.', 'bulcommerce' ); ?></span>
						<?php endif; ?>
					</div>
				</section>

				<?php if ( ! $profile->configured() ) : ?>
					<section class="bulcom-card bulcom-info">
						<span class="bulcom-chip-icon bulcom-chip-icon--amber" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<div>
							<strong><?php esc_html_e( 'Enter the API access first', 'bulcommerce' ); ?></strong>
							<p class="bulcom-muted" style="margin:4px 0 0">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: courier */
										__( 'Sender, services, parcels and the delivery methods of %s are set up after the access above is saved: without it the courier answers nothing and every other setting would be guesswork.', 'bulcommerce' ),
										$profile->name()
									)
								);
								?>
							</p>
						</div>
					</section>
				<?php endif; ?>

				<?php self::render_quote_failures( $profile ); ?>

				<?php if ( $profile->configured() ) : ?>
				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'What the buyer sees', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Delivery information at the checkout, on the order and in the order e-mails.', 'bulcommerce' ); ?></p>
					<div class="bulcom-fields">
						<?php $field( __( 'Name the buyers see', 'bulcommerce' ), $input( 'display_name', $profile->name() ), sprintf( /* translators: %s: courier */ __( 'Empty = %s. Used for the delivery methods added from here or the setup wizard and wherever the courier of an order is shown to the buyer. Methods already in a zone keep their own title (change it in "Shipping zones").', 'bulcommerce' ), $profile->name() ) ); ?>
					</div>
					<div class="bulcom-toggles">
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- toggles are built escaped.
						if ( $profile->supports( 'delivery_date' ) ) {
							echo $toggle( 'show_delivery_date', __( 'Show the expected delivery date', 'bulcommerce' ), sprintf( /* translators: %s: courier */ __( '%s returns the date together with the live price, so no extra request is made. It is shown under the delivery option at the checkout, on the order page, in the customer\'s account and in the order e-mails, with the days the courier serves the locality when it does not come every working day. Needs "Live courier price" on the delivery methods.', 'bulcommerce' ), $profile->name() ) );
						}
						if ( ! $profile->uses_wc_address() ) {
							echo $toggle( 'quote_without_destination', __( 'Price it before its own destination is chosen', 'bulcommerce' ), __( 'Off, this courier shows its price table until the buyer picks its own office or town - only the chosen courier is asked for a real price. On, it is asked straight away, using the town the buyer already picked for another courier or typed on the checkout, so all the couriers\' real prices are seen side by side. The price is marked as an estimate until the destination itself is chosen, and every courier switched on here means one more request per town and cart (answers are kept for 15 minutes).', 'bulcommerce' ) );
							echo $toggle( 'office_map', __( 'Show offices on a map', 'bulcommerce' ), __( 'A map with a pin for every office and locker in the list, so the buyer can choose one on the map: behind a "View on map" button next to the office search, or right in the checkout (chosen on the Checkout design screen). The map tiles come from OpenStreetMap, loaded only when the map is shown.', 'bulcommerce' ) );
						}
						echo $toggle( 'tracking_to_customer', __( 'Show the waybill to the buyer', 'bulcommerce' ), __( 'The waybill number, with a link to the courier\'s tracking page when there is one, on the order page, in the customer\'s account and in the order e-mails sent after the waybill exists.', 'bulcommerce' ) );
						// phpcs:enable
						?>
					</div>
				</section>

					<?php if ( $profile->supports( 'sender_contact' ) || $profile->supports( 'origin_office' ) || $profile->supports( 'origin_address' ) ) : ?>
					<section class="bulcom-settings-section">
						<h2><?php esc_html_e( 'Sender', 'bulcommerce' ); ?></h2>
						<div class="bulcom-fields">
							<?php
							if ( $profile->supports( 'client_profiles' ) ) {
								$profiles = $profile->client_profiles();
								// Built here rather than with $select(): every option carries its profile's own
								// name, phone and authorised person, so choosing one fills the sender fields
								// straight away instead of only after saving.
								// With profiles loaded but none chosen yet, the first is pre-selected so the field
								// never sits on an empty placeholder: saving then adopts it and fills the sender.
								$chosen_id = (string) ( $s['client_profile'] ?? '' );
								if ( '' === $chosen_id && $profiles ) {
									$chosen_id = (string) $profiles[0]['id'];
								}
								$options = '<option value=""' . ( $profiles ? '' : ' selected' ) . '>' . esc_html( $profiles ? __( '- choose a profile -', 'bulcommerce' ) : __( '- load the profiles first -', 'bulcommerce' ) ) . '</option>';
								foreach ( $profiles as $candidate ) {
									$options .= sprintf(
										'<option value="%1$s" data-name="%2$s" data-phone="%3$s" data-mol="%4$s" %5$s>%6$s</option>',
										esc_attr( (string) $candidate['id'] ),
										esc_attr( (string) $candidate['name'] ),
										esc_attr( (string) ( $candidate['phones'][0] ?? '' ) ),
										esc_attr( $candidate['juridical'] ? (string) $candidate['mol'] : '' ),
										selected( (string) $candidate['id'], $chosen_id, false ),
										esc_html( $candidate['name'] . ( $candidate['phones'] ? ' · ' . $candidate['phones'][0] : '' ) )
									);
								}
								$chooser = '<select name="' . esc_attr( $name( 'client_profile' ) ) . '" data-bulcom-client-profile>' . $options . '</select>';
								$load    = '<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_profiles&courier=' . $profile->id() ), 'bulcom_courier_profiles_' . $profile->id() ) ) . '">' . esc_html( $profiles ? __( 'Reload from the courier', 'bulcommerce' ) : __( 'Load profiles from the courier', 'bulcommerce' ) ) . '</a>';
								echo '<div class="bulcom-field bulcom-field--wide"><span class="bulcom-field__label">' . esc_html__( 'Courier profile', 'bulcommerce' ) . '</span><div class="bulcom-inline-controls">' . $chooser . $load . '</div><span class="bulcom-muted">' . esc_html__( 'The contract profile waybills are issued with. Choosing one fills the sender below from it; saving keeps them in step with it (cash-on-delivery agreements need exactly that name). Change them in your courier account.', 'bulcommerce' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
							}
							if ( $profile->supports( 'sender_contact' ) ) {
								// With a contract profile the name and phone come from the courier's own records.
								$from_profile = $profile->supports( 'client_profiles' ) && '' !== (string) $s['client_profile'];
								// data-bulcom-sender marks the three fields the chooser above fills in.
								$fixed     = static fn( string $value, string $which ): string => '<input type="text" value="' . esc_attr( $value ) . '" readonly data-bulcom-sender="' . esc_attr( $which ) . '">';
								$from_note = sprintf( /* translators: %s: courier */ __( 'From your profile at %s.', 'bulcommerce' ), $profile->name() );
								$field( __( 'Sender (company)', 'bulcommerce' ), $from_profile ? $fixed( (string) $s['sender_name'], 'name' ) : $input( 'sender_name', '', 'text', 'data-bulcom-sender="name"' ), $from_profile ? $from_note : '' );
								if ( $profile->uses_sender_agent() ) {
									$field( __( 'Authorised person', 'bulcommerce' ), $input( 'sender_agent', '', 'text', 'data-bulcom-sender="agent"' ), __( 'Couriers require a contact person when the sender is a company. Filled in from the profile, and can be changed.', 'bulcommerce' ) );
								}
								$field( __( 'Sender phone', 'bulcommerce' ), $from_profile ? $fixed( (string) $s['sender_phone'], 'phone' ) : $input( 'sender_phone', '0888 123 456', 'tel', 'data-bulcom-sender="phone"' ), $from_profile ? $from_note : '' );
							}
							?>
						</div>
						<?php if ( $profile->supports( 'origin_office' ) && $profile->supports( 'origin_address' ) ) : ?>
							<div class="bulcom-field bulcom-field--wide" style="margin-top:14px">
								<span class="bulcom-field__label"><?php esc_html_e( 'Parcels are handed in', 'bulcommerce' ); ?></span>
								<div class="bulcom-radio-cards" data-bulcom-origin>
									<?php foreach ( array( 'office' => __( 'at a courier office', 'bulcommerce' ), 'address' => __( 'collected from our address', 'bulcommerce' ) ) as $value => $label ) : ?>
										<label class="bulcom-radio-card"><input type="radio" name="<?php echo esc_attr( $name( 'origin_type' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $s['origin_type'] ); ?>><span><?php echo esc_html( $label ); ?></span></label>
									<?php endforeach; ?>
								</div>
								<?php if ( '' !== $profile->origin_note() ) : ?>
									<span class="bulcom-muted"><?php echo esc_html( $profile->origin_note() ); ?></span>
								<?php endif; ?>
							</div>
						<?php else : ?>
							<input type="hidden" name="<?php echo esc_attr( $name( 'origin_type' ) ); ?>" value="<?php echo esc_attr( $profile->supports( 'origin_address' ) ? 'address' : 'office' ); ?>">
						<?php endif; ?>
						<div class="bulcom-fields" style="margin-top:14px">
							<?php
							if ( $profile->supports( 'origin_office' ) ) {
								$control = PlaceSelect::office( $profile, $name( 'sender_office_code' ), (string) $s['sender_office_code'], false );
								if ( ! $places->count_offices() && $profile->ready() ) {
									// Nothing to choose from yet: load them right here instead of pointing elsewhere.
									$control .= sprintf(
										'<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" style="align-self:flex-start" href="%1$s">%2$s</a>',
										esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_sync&courier=' . $profile->id() ), 'bulcom_courier_sync_' . $profile->id() ) ),
										esc_html__( 'Load localities and offices', 'bulcommerce' )
									);
								}
								echo '<div data-bulcom-origin-part="office" class="bulcom-field--wide">';
								$field( __( 'Sender office', 'bulcommerce' ), $control, $places->count_offices() ? '' : __( 'Load the localities and offices to choose from a list.', 'bulcommerce' ), true );
								echo '</div>';
							}
							if ( $profile->supports( 'origin_address' ) && $profile->sends_origin_address() ) {
								$city_control = PlaceSelect::locality( $profile, $name( 'sender_city_id' ), (int) $s['sender_city_id'] );
								echo '<div data-bulcom-origin-part="address" class="bulcom-field--wide bulcom-fields bulcom-fields--pair">';
								$field( __( 'Sender locality', 'bulcommerce' ), $city_control );
								$field( __( 'Street and number', 'bulcommerce' ), $input( 'sender_address_line', __( 'street and number', 'bulcommerce' ) ), __( 'Used only when parcels are collected from your address.', 'bulcommerce' ) );
								echo '</div>';
							}
							?>
						</div>
					</section>
				<?php endif; ?>

				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Parcels and payment', 'bulcommerce' ); ?></h2>

					<h3 class="bulcom-subhead"><?php esc_html_e( 'Who pays and how', 'bulcommerce' ); ?></h3>
					<div class="bulcom-fields bulcom-fields--tidy">
						<?php
						if ( $profile->supports( 'receiver_pays' ) ) {
							$choices = array( 'receiver' => __( 'the receiver, on delivery', 'bulcommerce' ) );
							if ( $profile->supports( 'receiver_fixed' ) ) {
								$choices['receiver_fixed'] = __( 'the receiver, at your fixed price', 'bulcommerce' );
							}
							$choices['sender'] = __( 'us (the sender)', 'bulcommerce' );
							$field( __( 'Courier fee paid by', 'bulcommerce' ), $select( 'payer', $choices ), __( 'Receiver: the buyer pays the courier its real tariff; the checkout shows it but does not add it to the order. Your fixed price: the buyer pays exactly the price you set and the courier bills us the difference. Sender: the shipping price is charged in the order and its cash on delivery.', 'bulcommerce' ) );
							// Only while the receiver pays is there anything to ask here, so the row follows that
							// answer on the screen rather than waiting for a save to disappear.
							echo '<div data-bulcom-when-payer="receiver"' . ( 'receiver' === (string) ( $s['payer'] ?? '' ) ? '' : ' hidden' ) . '>';
							echo $toggle( 'charge_when_prepaid', __( 'Charge the delivery when the buyer pays online', 'bulcommerce' ), __( 'Paid by card or bank there is no courier at the door to take the delivery money, so it is charged in the order like any other line - and is your turnover, on the invoice with the goods. Paid on delivery it stays as it is: the buyer settles it with the courier and none of it goes through your account. Such a waybill is then paid by you, so your courier account has to be able to pay for one.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
							echo '</div>';
						} else {
							$field( __( 'Courier fee paid by', 'bulcommerce' ), '<span class="bulcom-static">' . esc_html__( 'us (the sender)', 'bulcommerce' ) . '</span>', sprintf( /* translators: %s: courier */ __( '%s charges the courier fee to the sender under your contract, so the shipping price is charged in the order.', 'bulcommerce' ), $profile->name() ) );
						}
						if ( $profile->supports( 'sender_payment_method' ) ) {
							// "On our courier contract" reads like the ordinary arrangement every shop has, and a
							// merchant who pays the courier's monthly invoice picks it as a matter of course. It
							// means a named credit agreement on the account, and without one the courier refuses
							// the waybill of every order the shop pays for - only those, so most waybills are made
							// and the refusal looks random. One shop lost three days to it.
							$field(
								__( 'How we pay the courier', 'bulcommerce' ),
								$select( 'sender_payment_method', array( '' => __( 'default, as the courier account is set up', 'bulcommerce' ), 'cash' => __( 'in cash, when the parcel is handed in', 'bulcommerce' ), 'credit' => __( 'on a credit agreement', 'bulcommerce' ) ) ),
								__( 'Leave this at "default" unless the courier has given your account a credit agreement by name. Paying the courier\'s monthly invoice is not one: nearly every shop does that and still needs "default". Chosen without such an agreement, the courier refuses the waybill of every order the shop pays the courier for, a free delivery among them.', 'bulcommerce' )
							);
						}
						if ( $profile->supports( 'cod_payout' ) ) {
							$agreements = $profile->client_profile()['cod'] ?? array();
							if ( $agreements ) {
								$shows_ppp = $profile->supports( 'cod_money_transfer' );
								$choices = array( '' => __( '- none (as set in the courier account) -', 'bulcommerce' ) );
								foreach ( $agreements as $agreement ) {
									$label = $agreement['num'] . ' · ' . ( match ( $agreement['method'] ) {
										'bank'    => __( 'to a bank account', 'bulcommerce' ) . ( '' !== $agreement['iban'] ? ' ' . $agreement['iban'] : '' ),
										'office'  => __( 'at an office', 'bulcommerce' ) . ( '' !== $agreement['office'] ? ' ' . $agreement['office'] : '' ),
										default   => __( 'to an address', 'bulcommerce' ),
									} );
									// Postal money transfer (ППП). "unknown" means Econt did not say — it is never
									// read as "no", so it never stops a waybill on its own.
									if ( $shows_ppp ) {
										$label .= ' · ' . ( match ( $agreement['money_transfer'] ?? null ) {
											true    => __( 'ППП: Yes', 'bulcommerce' ),
											false   => __( 'ППП: No', 'bulcommerce' ),
											default => __( 'ППП: unknown', 'bulcommerce' ),
										} );
									}
									$choices[ $agreement['num'] ] = $label;
								}
								$field( __( 'Cash-on-delivery agreement', 'bulcommerce' ), $select( 'cod_payout_template', $choices ), __( 'How the collected cash is paid out to you, from the agreements of the chosen profile. Only an agreement marked "ППП: Yes" (a postal money transfer) may carry a cash-on-delivery amount.', 'bulcommerce' ) );
							} else {
								$field( __( 'Cash-on-delivery agreement', 'bulcommerce' ), $input( 'cod_payout_template', 'CD123456' ), __( 'Optional agreement number (e.g. bank account payout) from your courier account. Load the courier profiles above to choose from a list.', 'bulcommerce' ) );
							}
							// Outside the list on purpose: the switch must stay on screen even when no
							// agreements are loaded, or an unrelated save would silently turn it off.
							if ( $profile->supports( 'cod_money_transfer' ) ) {
								echo '<div class="bulcom-toggles">'; // its own row: a switch does not belong in the fields grid
								echo $toggle( 'cod_require_money_transfer', __( 'Require a money-transfer (ППП) agreement', 'bulcommerce' ), __( 'Refuse to create a cash-on-delivery waybill when Econt says the chosen agreement is not a postal money transfer, so the courier never rejects the cash-on-delivery amount. An agreement Econt says nothing about is let through.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
								echo '</div>';
								$ppp_warning = $profile->cod_money_transfer_warning();
								if ( '' !== $ppp_warning ) {
									echo '<p class="bulcom-alert" style="margin:6px 0 0">' . esc_html( $ppp_warning ) . '</p>';
								}
							}
						}
						if ( $profile->supports( 'declared_value' ) ) {
							$field( __( 'Declared value', 'bulcommerce' ), $select( 'declared_value', array( 'no' => __( 'Never', 'bulcommerce' ), 'cod' => __( 'With cash on delivery', 'bulcommerce' ), 'yes' => __( 'Always', 'bulcommerce' ) ) ), __( 'The order value on the waybill (insurance). Can be changed for each order.', 'bulcommerce' ) );
						}
						?>
					</div>

					<h3 class="bulcom-subhead"><?php esc_html_e( 'What the waybill says', 'bulcommerce' ); ?></h3>
					<div class="bulcom-fields bulcom-fields--tidy">
						<?php
						$field( __( 'Parcel description', 'bulcommerce' ), $select( 'description_content', array( 'template' => __( 'The text below', 'bulcommerce' ), 'products' => __( 'The products of the order', 'bulcommerce' ), 'invoice' => __( 'The invoice number', 'bulcommerce' ) ) ), __( 'What the waybill says the parcel contains. Products: names and quantities (shortened to what the courier accepts). Invoice number: the order\'s invoice when one is issued, otherwise the text below.', 'bulcommerce' ) );
						$field( __( 'Description text', 'bulcommerce' ), $input( 'description' ), __( 'Required by couriers. {order} is replaced with the order number.', 'bulcommerce' ) );
						foreach ( array_filter( $profile->specific_fields(), static fn( $f ) => 'parcels' === ( $f['section'] ?? '' ) && 'toggle' !== $f['type'] ) as $key => $spec ) {
							$field( (string) $spec['label'], 'select' === $spec['type'] ? $select( $key, $spec['options'] ) : $input( $key, (string) ( $spec['placeholder'] ?? '' ) ), (string) ( $spec['description'] ?? '' ) );
						}
						?>
					</div>

					<h3 class="bulcom-subhead"><?php esc_html_e( 'Weight and size', 'bulcommerce' ); ?></h3>
					<div class="bulcom-fields bulcom-fields--tidy">
						<?php $field( __( 'Default item weight (kg)', 'bulcommerce' ), $input( 'default_item_weight', '0.5', 'text', 'inputmode="decimal"' ), __( 'Used for products without a weight.', 'bulcommerce' ) ); ?>
						<?php if ( $profile->supports( 'dimensions' ) ) : ?>
							<div class="bulcom-field bulcom-field--wide">
								<span class="bulcom-field__label"><?php esc_html_e( 'Default box (cm)', 'bulcommerce' ); ?></span>
								<div class="bulcom-dims">
									<?php
									foreach ( array( 'default_length' => __( 'Length', 'bulcommerce' ), 'default_width' => __( 'Width', 'bulcommerce' ), 'default_height' => __( 'Height', 'bulcommerce' ) ) as $key => $label ) {
										printf(
											'<label class="bulcom-dim"><span>%1$s</span><input type="text" inputmode="decimal" name="%2$s" value="%3$s"></label>',
											esc_html( $label ),
											esc_attr( $name( $key ) ),
											esc_attr( (string) ( $s[ $key ] ?? '' ) )
										);
									}
									?>
								</div>
								<span class="bulcom-muted"><?php esc_html_e( 'The box size put on every waybill when it is not calculated from the products or entered for the order. Empty = no size.', 'bulcommerce' ); ?></span>
							</div>
							<div class="bulcom-field bulcom-field--wide">
								<label class="bulcom-field__label" for="bulcom-packagings-<?php echo esc_attr( $profile->id() ); ?>"><?php esc_html_e( 'Your packagings', 'bulcommerce' ); ?></label>
								<textarea id="bulcom-packagings-<?php echo esc_attr( $profile->id() ); ?>" class="bulcom-packtable" name="<?php echo esc_attr( $name( 'packagings' ) ); ?>" rows="4" style="width:100%;font-family:monospace" placeholder="<?php echo esc_attr( "Малка кутия = 20x15x10\nГоляма кутия = 40x30x30 + 0.3\nПлик = 35x25x2" ); ?>"><?php echo esc_textarea( (string) ( $s['packagings'] ?? '' ) ); ?></textarea>
								<span class="bulcom-muted"><?php esc_html_e( 'One per line: name = length x width x height in cm, and optionally + the weight of the empty packaging in kg. On an order you choose one in the shipment details: its size goes on the waybill and its weight is added to the products.', 'bulcommerce' ); ?></span>
							</div>
							<?php if ( \BulCommerce\Edition::is_pro() && $profile->supports( 'multi_parcel' ) ) : ?>
								<div class="bulcom-field">
									<label class="bulcom-field__label" for="bulcom-maxparcel-<?php echo esc_attr( $profile->id() ); ?>"><?php esc_html_e( 'Max weight per parcel (kg)', 'bulcommerce' ); ?></label>
									<input type="text" id="bulcom-maxparcel-<?php echo esc_attr( $profile->id() ); ?>" name="<?php echo esc_attr( $name( 'max_parcel_weight' ) ); ?>" value="<?php echo esc_attr( (string) ( $s['max_parcel_weight'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. 20', 'bulcommerce' ); ?>">
									<span class="bulcom-muted"><?php esc_html_e( 'With "Split large orders into several parcels" on, an order heavier than this, or larger than your biggest packaging, is split into more parcels. Empty = split only by the box size.', 'bulcommerce' ); ?></span>
								</div>
							<?php endif; ?>
						<?php endif; ?>
					</div>

					<div class="bulcom-toggles">
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- toggles are built escaped.
						if ( $profile->supports( 'inspection' ) ) {
							echo $toggle( 'allow_inspection', __( 'Receiver may inspect before paying', 'bulcommerce' ) );
						}
						if ( $profile->supports( 'sms' ) ) {
							echo $toggle( 'sms_notification', __( 'SMS notification to the receiver', 'bulcommerce' ) );
						}
						foreach ( array_filter( $profile->specific_fields(), static fn( $f ) => 'parcels' === ( $f['section'] ?? '' ) && 'toggle' === $f['type'] ) as $key => $spec ) {
							echo $toggle( $key, (string) $spec['label'], (string) ( $spec['description'] ?? '' ) );
						}
						echo $toggle( 'variant_attributes', __( 'Always list the variant details', 'bulcommerce' ), __( 'With the products as description: size, colour and other variant details next to each product, also when its name does not contain them.', 'bulcommerce' ) );
						if ( $profile->supports( 'dimensions' ) ) {
							echo $toggle( 'auto_dimensions', __( 'Calculate the box size', 'bulcommerce' ), __( 'Length, width and height of the parcel from the product dimensions (products side by side, stacked). Only when every product has dimensions; can be changed for each order.', 'bulcommerce' ) );
							// Price the checkout with the same calculated box the waybill uses, so the buyer is quoted
							// what the courier bills. A paid-edition option with three modes; the free edition shows
							// it locked. "Only over 7 kg" fits couriers (Speedy) that bill a light parcel by its
							// weight whatever its size, so a light parcel's box would only inflate the quote.
							$acc_help   = __( 'Price the checkout with the box size the waybill will use, so the buyer is quoted what the courier bills. A courier like Speedy charges a parcel up to 7 kg by its weight whatever its size, and a heavier one by the greater of its weight and its volume - so "Only over 7 kg" sends the box only where it changes the price, while "Always" sends it for every parcel. Needs "Calculate the box size" on.', 'bulcommerce' );
							$acc_modes  = array(
								'off'    => __( 'Off', 'bulcommerce' ),
								'over7'  => __( 'Only over 7 kg', 'bulcommerce' ),
								'always' => __( 'Always', 'bulcommerce' ),
							);
							$acc_stored = (string) ( $s['accurate_pricing'] ?? '' );
							$acc_stored = 'yes' === $acc_stored ? 'always' : ( in_array( $acc_stored, array( 'over7', 'always' ), true ) ? $acc_stored : 'off' );
							if ( \BulCommerce\Edition::is_pro() ) {
								$acc_options = '';
								foreach ( $acc_modes as $acc_val => $acc_label ) {
									$acc_options .= '<option value="' . esc_attr( $acc_val ) . '"' . selected( $acc_val, $acc_stored, false ) . '>' . esc_html( $acc_label ) . '</option>';
								}
								echo '<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">' . esc_html__( 'Exact price at the checkout', 'bulcommerce' ) . '</span><span class="bulcom-toggle__help">' . esc_html( $acc_help ) . '</span></span><select name="' . esc_attr( $name( 'accurate_pricing' ) ) . '">' . $acc_options . '</select></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- options escaped above.
							} else {
								echo '<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">' . esc_html__( 'Exact price at the checkout', 'bulcommerce' ) . ' <span class="bulcom-badge bulcom-badge--blue">' . esc_html__( 'Pro', 'bulcommerce' ) . '</span></span><span class="bulcom-toggle__help">' . esc_html( $acc_help ) . '</span></span><select disabled aria-disabled="true" tabindex="-1"><option>' . esc_html( $acc_modes[ $acc_stored ] ?? $acc_modes['off'] ) . '</option></select></label>';
							}
						}
						// Split an order too heavy or too large for one box into several parcels on one waybill, so it
						// is offered instead of hidden. A paid-edition option; the free edition shows it locked.
						if ( $profile->supports( 'multi_parcel' ) ) {
							$split_help = __( 'An order too heavy or too large for one box is split into several parcels on one waybill and still offered, priced as the several parcels the courier carries. Uses your biggest packaging and the per-parcel weight above.', 'bulcommerce' );
							if ( \BulCommerce\Edition::is_pro() ) {
								echo $toggle( 'split_parcels', __( 'Split large orders into several parcels', 'bulcommerce' ), $split_help );
							} else {
								echo '<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">' . esc_html__( 'Split large orders into several parcels', 'bulcommerce' ) . ' <span class="bulcom-badge bulcom-badge--blue">' . esc_html__( 'Pro', 'bulcommerce' ) . '</span></span><span class="bulcom-toggle__help">' . esc_html( $split_help ) . '</span></span><input type="checkbox" class="bulcom-switch" disabled aria-disabled="true" tabindex="-1"></label>';
							}
						}
						// phpcs:enable
						?>
					</div>
				</section>

				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Waybills and tracking', 'bulcommerce' ); ?></h2>
					<div class="bulcom-fields">
						<?php $field( __( 'Create waybill automatically', 'bulcommerce' ), $select( 'auto_create_status', array( 'manual' => __( 'Never - from the order screen', 'bulcommerce' ), 'placed' => __( 'As soon as the order is placed', 'bulcommerce' ), 'processing' => __( 'When the order becomes Processing', 'bulcommerce' ), 'completed' => __( 'When the order becomes Completed', 'bulcommerce' ) ) ), __( 'As soon as the order is placed: the waybill is created while the order is saved, so its number is already in the order e-mails (the checkout waits for the courier a moment longer).', 'bulcommerce' ) ); ?>
						<?php
						$statuses = array( '' => __( 'No change', 'bulcommerce' ) );
						foreach ( function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array() as $key => $label ) {
							$statuses[ substr( (string) $key, 3 ) ] = $label;
						}
						$field( __( 'Order status after the waybill', 'bulcommerce' ), $select( 'status_after_waybill', $statuses ), __( 'The order moves to this status once its waybill is created (completed, cancelled and refunded orders are left as they are).', 'bulcommerce' ) );
						?>
						<?php if ( $profile->supports( 'courier_request' ) ) : ?>
							<?php $field( __( 'Courier pickup - earliest', 'bulcommerce' ), $input( 'courier_from', '10:00', 'text', 'inputmode="numeric" maxlength="5"' ), __( 'Start of the time window sent with a courier request (HH:MM).', 'bulcommerce' ) ); ?>
							<?php $field( __( 'Courier pickup - latest', 'bulcommerce' ), $input( 'courier_to', '17:30', 'text', 'inputmode="numeric" maxlength="5"' ), __( 'End of the time window (HH:MM).', 'bulcommerce' ) ); ?>
						<?php endif; ?>
					</div>
					<div class="bulcom-toggles">
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- toggles are built escaped.
						if ( $profile->supports( 'courier_request' ) ) {
							echo $toggle( 'auto_courier_request', __( 'Request a courier automatically', 'bulcommerce' ), __( 'After a waybill is created, the courier is asked to collect it from your sender address in the time window above. Only when parcels are collected from your address (from an office you hand them in yourself). A courier can also be requested from each order.', 'bulcommerce' ) );
						}
						echo $toggle( 'sync_statuses', __( 'Check shipment statuses every hour', 'bulcommerce' ) );
						echo $toggle( 'complete_on_delivery', __( 'Mark the order Completed when the courier reports it delivered', 'bulcommerce' ) );
						// phpcs:enable
						?>
					</div>
				</section>

				<?php endif; ?>

				<?php // The courier's own logo is chosen in Checkout design; kept here so saving does not clear it. ?>
				<input type="hidden" name="<?php echo esc_attr( $name( 'logo_url' ) ); ?>" value="<?php echo esc_attr( $s['logo_url'] ); ?>">

				<?php if ( $profile->configured() ) : ?>
					<div class="bulcom-savebar bulcom-savebar--sticky">
						<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>"><?php esc_html_e( 'All couriers', 'bulcommerce' ); ?></a>
						<span class="bulcom-savebar__end">
							<?php echo self::wizard_button( $profile ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped. ?>
							<button type="button" class="bulcom-btn bulcom-btn--ghost" data-bulcom-open="<?php echo esc_attr( self::access_modal_id( $profile ) ); ?>"><?php esc_html_e( 'Change the API access', 'bulcommerce' ); ?></button>
							<button class="bulcom-btn"><?php esc_html_e( 'Save the changes', 'bulcommerce' ); ?></button>
						</span>
					</div>
					<?php self::setup_wizard( $profile ); ?>
				<?php endif; ?>
			</form>
		<?php
		// Choosing a courier profile fills the sender fields from it at once, so the merchant sees what
		// will be used before saving. The authorised person is only filled when it is empty — the same
		// rule the save applies, so what is shown is what gets stored.
		wp_print_inline_script_tag(
			"(function(){document.querySelectorAll('[data-bulcom-client-profile]').forEach(function(sel){sel.addEventListener('change',function(){var o=sel.options[sel.selectedIndex];if(!o||!o.value){return;}var scope=sel.closest('form')||document;var f=function(w){return scope.querySelector('[data-bulcom-sender=\"'+w+'\"]');};var n=f('name'),p=f('phone'),a=f('agent');if(n){n.value=o.getAttribute('data-name')||'';}if(p){p.value=o.getAttribute('data-phone')||'';}var m=o.getAttribute('data-mol')||'';if(a&&m&&!a.value.trim()){a.value=m;}});});})();"
		);
		AdminApp::close();
	}
}
