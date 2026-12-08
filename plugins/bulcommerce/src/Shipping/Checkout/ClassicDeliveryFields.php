<?php
/**
 * Courier locality / office / address selection on the classic checkout.
 *
 * The selection lives in the WooCommerce session while the buyer shops, is
 * added to the shipping package (so prices are recalculated when it changes),
 * validated on place-order, and stored on the order.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Settings;
use BulCommerce\Shipping\Admin\ShipmentEditor;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\Methods\OfficeMethod;
use BulCommerce\Shipping\Methods\ProfileMethod;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Support\Context;

final class ClassicDeliveryFields {

	private const SESSION = 'bulcom_delivery';

	public function register(): void {
		add_filter( 'woocommerce_cart_shipping_packages', array( $this, 'add_selection_to_packages' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'remember_selection' ) );
		// Place-order: store the posted selection before WooCommerce recalculates totals.
		add_action( 'woocommerce_checkout_process', array( $this, 'remember_posted_selection' ) );
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'render' ) );
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'render_note' ), 20 );
		// The picker sits in the customer-details column, where the address would be; the order
		// table beside it is too narrow for a locality search and an office list.
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'render_slot' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'slot_fragment' ) );
		// With the options in that section, the order table keeps one line: the chosen delivery and its price.
		add_filter( 'woocommerce_locate_template', array( $this, 'shipping_row_template' ), 20, 2 );
		// WooCommerce's newer "Shipment" heading is not translated everywhere yet: one package is simply the delivery.
		add_filter( 'woocommerce_shipping_package_name', static fn( $name, $index = 0 ) => 'Shipment' === $name ? __( 'Delivery', 'bulcommerce' ) : $name, 10, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
	}

	/** The chosen courier method instance, if one of ours is selected for any package. */
	public static function chosen_method(): ?ProfileMethod {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->shipping() ) {
			return null;
		}
		$chosen = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		// Loading a shipping method is uncached in WooCommerce and this runs once per rate.
		static $memo = array( 'key' => null, 'method' => null );
		$key = implode( '|', array_map( 'strval', $chosen ) );
		if ( $memo['key'] === $key ) {
			return $memo['method'];
		}
		$memo = array(
			'key'    => $key,
			'method' => self::find_chosen_method( $chosen ),
		);
		return $memo['method'];
	}

	/** @param array<int|string,mixed> $chosen */
	private static function find_chosen_method( array $chosen ): ?ProfileMethod {
		foreach ( $chosen as $rate ) {
			$rate = (string) $rate;
			if ( ! str_starts_with( $rate, 'bulcom_' ) ) {
				continue;
			}
			[ $method_id, $instance ] = array_pad( explode( ':', $rate ), 2, 0 );
			$method = \WC_Shipping_Zones::get_shipping_method( (int) $instance );
			if ( $method instanceof ProfileMethod && $method->id === $method_id && ! \BulCommerce\Shipping\ShippingModule::method_uses_wc_address( $method_id ) ) {
				return $method;
			}
		}
		return null;
	}

	/**
	 * Distinct plugin courier methods chosen across the cart's packages. One
	 * order gets one waybill, so all packages sent by courier must use the same one.
	 *
	 * @param string[]|null $rates chosen rate ids ("method:instance"); the session's by default
	 * @return string[]
	 */
	public static function chosen_courier_methods( ?array $rates = null ): array {
		if ( null === $rates ) {
			$rates = function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		}
		$ids = array();
		foreach ( $rates as $rate ) {
			$method_id = explode( ':', (string) $rate )[0];
			if ( str_starts_with( $method_id, 'bulcom_' ) ) {
				$ids[ $method_id ] = true;
			}
		}
		return array_keys( $ids );
	}

	public static function mixed_couriers_message(): string {
		return __( 'Your order ships in several parcels: please choose the same courier delivery for all of them.', 'bulcommerce' );
	}

	/**
	 * Everything that changes a courier price or availability goes into the
	 * package, because WooCommerce caches rates by package contents.
	 */
	public function add_selection_to_packages( array $packages ): array {
		$all     = function_exists( 'WC' ) && WC()->session ? WC()->session->get( self::SESSION ) : null;
		$payment = function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get( 'chosen_payment_method' ) : '';
		$context = Context::is_block_cart_context() ? 'store' : 'classic';

		// Each courier has its own locality and office ids: keep one selection per courier.
		$per_courier = array();
		foreach ( is_array( $all ) ? $all : array() as $courier => $selection ) {
			if ( is_array( $selection ) ) {
				$per_courier[ (string) $courier ] = array(
					'city_id'     => (int) ( $selection['city_id'] ?? 0 ),
					'office_code' => (string) ( $selection['office_code'] ?? '' ),
				);
			}
		}
		// Couriers set to price without waiting for their own destination get a stand-in one, so the
		// buyer compares real prices side by side instead of one price and four table estimates.
		$per_courier = SharedDestination::fill( $per_courier, $packages );
		ksort( $per_courier );

		foreach ( $packages as $i => $package ) {
			$packages[ $i ]['bulcom_delivery'] = $per_courier;
			$packages[ $i ]['bulcom_cod']      = 'cod' === $payment;
			// Whether the buyer is paying for the order now rather than at the door. A courier set to
			// "the receiver pays" can be told to charge the delivery in such an order, and the price
			// then differs by payment method, so it belongs in the package WooCommerce hashes its
			// rates by. Nothing chosen yet is not "paying now": until a method is picked the delivery
			// is quoted the way it is paid at the door, which is what the shop set.
			$packages[ $i ]['bulcom_prepaid']  = '' !== $payment && ! \BulCommerce\Nra\AuditSettings::is_cod_method( $payment );
			$packages[ $i ]['bulcom_ctx']      = $context;
			$packages[ $i ]['bulcom_multi']    = count( $packages ) > 1;
		}
		return $packages;
	}

	public function remember_posted_selection(): void {
		$this->store_selection( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
	}

	/** @param string $post_data urlencoded checkout form */
	public function remember_selection( $post_data ): void {
		parse_str( (string) $post_data, $data );
		// The page has the customer-details slot: the order table must not show the picker a second time.
		self::$slot = ! empty( $data['bulcom_slot'] );
		$this->store_selection( $data );
	}

	/** @return array<string,string> the short address fields and their labels, in order */
	public static function address_detail_labels(): array {
		return array(
			'number'    => __( 'No.', 'bulcommerce' ),
			'block'     => __( 'Block', 'bulcommerce' ),
			'entrance'  => __( 'Entrance', 'bulcommerce' ),
			'floor'     => __( 'Floor', 'bulcommerce' ),
			'apartment' => __( 'Apartment', 'bulcommerce' ),
		);
	}

	/**
	 * The posted delivery choice. Every field the body reads is listed: left off, static analysis takes the
	 * key for one that can never be there and reasons the checks around it away.
	 *
	 * @param array{bulcom_courier?:string,bulcom_city_id?:int|string,bulcom_city_label?:string,bulcom_office_code?:string,bulcom_office_label?:string,bulcom_address_line?:string,bulcom_address?:mixed,bulcom_city_plain?:string,bulcom_post_code?:string} $data
	 */
	public function store_selection( array $data ): void {
		if ( ! WC()->session ) {
			return;
		}
		$courier = (string) ( $data['bulcom_courier'] ?? '' );
		if ( '' === $courier || ! array_key_exists( $courier, \BulCommerce\Shipping\CourierProfiles::all() ) ) {
			return;
		}
		$current = $this->selection( $courier );
		$city_id = isset( $data['bulcom_city_id'] ) ? absint( $data['bulcom_city_id'] ) : (int) ( $current['city_id'] ?? 0 );
		$office  = isset( $data['bulcom_office_code'] ) ? sanitize_text_field( (string) $data['bulcom_office_code'] ) : (string) ( $current['office_code'] ?? '' );
		if ( (int) ( $current['city_id'] ?? 0 ) !== $city_id && '' !== $office ) {
			// A different locality invalidates the office: the form still posts the one chosen in the old list.
			$found = \BulCommerce\Shipping\CourierProfiles::get( $courier )->nomenclature()->office( $office );
			if ( ! isset( $data['bulcom_office_code'] ) || ! $found || (int) $found['city_id'] !== $city_id ) {
				$office = '';
			}
		}
		$all             = WC()->session->get( self::SESSION );
		$all             = is_array( $all ) ? $all : array();
		// The address typed in parts (street chosen from the courier's list, number, block…) is kept with
		// its one-line form; a line alone (older forms) is kept as it is.
		// Whether the parts form was sent at all, as against sent empty. Emptied on purpose it must clear the
		// stored address, not fall back to it: otherwise a buyer who types an address, thinks better of it and
		// clears every field passes validation on the address they just erased, and the waybill is printed for it.
		$sent_parts = isset( $data['bulcom_address'] );
		$parts      = $sent_parts ? \BulCommerce\Shipping\AddressParts::clean( $data['bulcom_address'] ) : ( isset( $data['bulcom_address_line'] ) ? array() : (array) ( $current['address'] ?? array() ) );
		// A street id belongs to one town of one courier: chosen elsewhere (the town changed since,
		// or it came from another courier's list), the street is only its name.
		$origin = is_array( $data['bulcom_address'] ?? null ) ? $data['bulcom_address'] : array();
		$moved  = isset( $origin['for_city'] ) ? $city_id !== (int) $origin['for_city'] : (int) ( $current['city_id'] ?? 0 ) !== $city_id;
		$other  = isset( $origin['for_courier'] ) && (string) $origin['for_courier'] !== $courier;
		if ( $parts && ( $moved || $other ) ) {
			$parts['street_id'] = 0;
		}
		$all[ $courier ] = array(
			'city_id'      => $city_id,
			'office_code'  => $office,
			'address'      => $parts,
			'address_line' => $parts ? \BulCommerce\Shipping\AddressParts::line( $parts ) : ( isset( $data['bulcom_address_line'] ) ? sanitize_text_field( (string) $data['bulcom_address_line'] ) : ( $sent_parts ? '' : (string) ( $current['address_line'] ?? '' ) ) ),
			'city_label'   => isset( $data['bulcom_city_label'] ) ? sanitize_text_field( (string) $data['bulcom_city_label'] ) : ( (int) ( $current['city_id'] ?? 0 ) === $city_id ? (string) ( $current['city_label'] ?? '' ) : '' ),
		);
		$same_city = (int) ( $current['city_id'] ?? 0 ) === $city_id;
		foreach ( array( 'city_plain' => 'bulcom_city_plain', 'post_code' => 'bulcom_post_code' ) as $key => $field ) {
			if ( isset( $data[ $field ] ) ) {
				$all[ $courier ][ $key ] = sanitize_text_field( (string) $data[ $field ] );
			} elseif ( $same_city && isset( $current[ $key ] ) ) {
				$all[ $courier ][ $key ] = (string) $current[ $key ];
			}
		}
		if ( isset( $data['bulcom_office_label'] ) ) {
			$all[ $courier ]['office_label'] = sanitize_text_field( (string) $data['bulcom_office_label'] );
		} elseif ( (string) ( $current['office_code'] ?? '' ) === $office && isset( $current['office_label'] ) ) {
			$all[ $courier ]['office_label'] = (string) $current['office_label'];
		}
		WC()->session->set( self::SESSION, $all );
	}

	/** The selection is kept per courier, because locality and office ids differ between couriers. */
	public function selection( ?string $courier = null ): array {
		$courier ??= self::chosen_method()?->courier_id() ?? '';
		$all       = function_exists( 'WC' ) && WC()->session ? WC()->session->get( self::SESSION ) : null;
		return is_array( $all ) && is_array( $all[ $courier ] ?? null ) ? $all[ $courier ] : array();
	}

	/** Whether the picker is shown in the customer-details column on this checkout (not in the order table). */
	private static bool $slot = false;

	/** True while the section prints its list of options (their labels then always get the plugin's markup). */
	private static bool $listing = false;

	public static function listing(): bool {
		return self::$listing;
	}

	/** Located path of WooCommerce's shipping row, for the cases the short row hands back to it. */
	public static string $original_shipping_row = '';

	/**
	 * Whether the order table should show the one-line delivery row. WooCommerce caches the
	 * located template path in a persistent group, so the filter below runs only on the first
	 * miss and the chosen file can be served on a page it was not chosen for — the cart, above
	 * all. The template asks this instead of trusting that the filter ran.
	 */
	public static function short_row_applies(): bool {
		return self::$slot && ! ( function_exists( 'is_cart' ) && is_cart() );
	}

	/** WooCommerce's own shipping row, found without this class's filter in the way. */
	public static function woocommerce_shipping_row(): string {
		if ( '' !== self::$original_shipping_row ) {
			return self::$original_shipping_row;
		}
		$theme = locate_template( array( WC()->template_path() . 'cart/cart-shipping.php', 'cart/cart-shipping.php' ) );
		return $theme ?: WC()->plugin_path() . '/templates/cart/cart-shipping.php';
	}

	/**
	 * @param string $template
	 * @param string $name
	 */
	public function shipping_row_template( $template, $name = '' ) {
		if ( 'cart/cart-shipping.php' !== $name || ! self::short_row_applies() ) {
			return $template;
		}
		self::$original_shipping_row = (string) $template;
		return BULCOMMERCE_DIR . 'templates/checkout/shipping-row.php';
	}

	/** The delivery section in the customer-details column, refreshed with the order table. */
	public function render_slot(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() || ! WC()->cart->show_shipping() ) {
			return;
		}
		self::$slot = true;
		echo $this->slot_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while rendering.
	}

	/**
	 * @param array<string,string> $fragments
	 * @return array<string,string>
	 */
	public function slot_fragment( $fragments ) {
		if ( ! is_array( $fragments ) || ! self::$slot ) {
			return $fragments;
		}
		$fragments['.bulcom-delivery-slot'] = $this->slot_html();
		return $fragments;
	}

	private function slot_html(): string {
		$method = self::chosen_method();
		ob_start();
		echo '<div class="bulcom-delivery-slot' . ( DeliveryDisplay::styled() ? '' : ' bulcom-delivery-slot--list' ) . '"><input type="hidden" name="bulcom_slot" value="1">';
		// Until the address allows delivery options the section stays empty; the order table shows WooCommerce's message.
		$packages = WC()->cart && WC()->cart->needs_shipping() && WC()->cart->show_shipping() ? WC()->shipping()->get_packages() : array();
		if ( ! array_filter( $packages, static fn( $package ) => ! empty( $package['rates'] ) ) ) {
			echo '</div>';
			return (string) ob_get_clean();
		}
		echo '<h3 class="bulcom-delivery-slot__title">' . esc_html__( 'Delivery method', 'bulcommerce' ) . '</h3>';
		foreach ( $packages as $index => $package ) {
			$rates = (array) ( $package['rates'] ?? array() );
			if ( count( $packages ) > 1 ) {
				/* translators: %d: package number */
				echo '<p class="bulcom-delivery-slot__package">' . esc_html( sprintf( __( 'Parcel %d', 'bulcommerce' ), $index + 1 ) ) . '</p>';
			}
			if ( ! $rates ) {
				echo '<p class="bulcom-delivery-slot__empty">' . wp_kses_post(
					apply_filters(
						'woocommerce_no_shipping_available_html', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook: themes and plugins must keep working on this list.
						__( 'There are no delivery options for this address. Check the address or contact us.', 'bulcommerce' )
					)
				) . '</p>';
				continue;
			}
			$chosen = wc_get_chosen_shipping_method_for_package( $index, $package );
			// The same list WooCommerce prints (inputs, labels, hooks), so its checkout script and the plugin's styles apply.
			self::$listing = true;
			echo '<ul id="shipping_method" class="woocommerce-shipping-methods">';
			foreach ( $rates as $rate ) {
				$id = sanitize_title( $rate->id );
				echo '<li>';
				if ( count( $rates ) > 1 ) {
					printf( '<input type="radio" name="shipping_method[%1$d]" data-index="%1$d" id="shipping_method_%1$d_%2$s" value="%3$s" class="shipping_method" %4$s />', (int) $index, esc_attr( $id ), esc_attr( $rate->id ), checked( $rate->id, $chosen, false ) );
				} else {
					printf( '<input type="hidden" name="shipping_method[%1$d]" data-index="%1$d" id="shipping_method_%1$d_%2$s" value="%3$s" class="shipping_method" />', (int) $index, esc_attr( $id ), esc_attr( $rate->id ) );
				}
				printf( '<label for="shipping_method_%1$d_%2$s">%3$s</label>', (int) $index, esc_attr( $id ), wc_cart_totals_shipping_method_label( $rate ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's label function escapes.
				do_action( 'woocommerce_after_shipping_rate', $rate, $index ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, fired where WooCommerce fires it.
				echo '</li>';
			}
			echo '</ul>';
			self::$listing = false;
		}
		if ( $method && ! DeliveryDisplay::picker_inside() ) {
			$title = ShipmentRequest::TO_OFFICE === $method->destination_type()
				? ( $method instanceof OfficeMethod && ! $method->includes_offices() ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Delivery office', 'bulcommerce' ) )
				: __( 'Delivery address', 'bulcommerce' );
			echo '<p class="bulcom-delivery-slot__subtitle">' . esc_html( $title ) . ' <span class="bulcom-delivery-slot__courier">· ' . esc_html( $method->profile()->name() ) . '</span></p>';
			$this->render_panel( $method, DeliveryDisplay::styled() );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	public function render(): void {
		$method = self::chosen_method();
		if ( ! $method || DeliveryDisplay::picker_inside() || self::$slot ) {
			return; // cards and rows carry the picker inside the chosen option; the slot carries it otherwise
		}
		$profile = $method->profile();
		?>
		<tr class="bulcom-delivery">
			<th><?php echo esc_html( ShipmentRequest::TO_OFFICE === $method->destination_type() ? ( $method instanceof OfficeMethod && ! $method->includes_offices() ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Delivery office', 'bulcommerce' ) ) : __( 'Delivery address', 'bulcommerce' ) ); ?></th>
			<td><?php $this->render_panel( $method, DeliveryDisplay::styled() ); ?></td>
		</tr>
		<?php
	}

	/** The note under the delivery options, when a courier delivery is chosen (classic checkout). */
	public function render_note(): void {
		$note = DeliveryDisplay::payment_note();
		if ( '' === $note || ! self::chosen_method() ) {
			return;
		}
		printf(
			'<tr class="bulcom-ds-note-row"><td colspan="2"><span class="bulcom-ds-note">%s</span></td></tr>',
			esc_html( $note )
		);
	}

	/**
	 * The locality search with the office list or street field for a courier method.
	 *
	 * @param bool $collapse show a complete selection as a one-line summary with a "Change" button
	 */
	public function render_panel( ProfileMethod $method, bool $collapse ): void {
		$profile   = $method->profile();
		$places    = $profile->nomenclature();
		$selection = $this->selection( $method->courier_id() );
		$city      = ! empty( $selection['city_id'] ) ? $places->city( (int) $selection['city_id'] ) : null;
		$summary   = $collapse ? DeliveryDisplay::summary( $method, $selection ) : null;
		$lockers   = $method instanceof OfficeMethod && ! $method->includes_offices(); // a lockers-only method
		$panel_id  = 'bulcom-picker-' . $method->courier_id();
		$loc_url   = rest_url( 'bulcom/v1/' . $method->courier_id() . '/localities' );
		if ( $method instanceof OfficeMethod ) {
			// The town search lists only towns that actually have a point of this method's kind: a
			// lockers-only method only towns with a locker, an office-only method only towns with an
			// office. A both-kinds method keeps every town (1,1 filters nothing).
			$loc_url = add_query_arg(
				array(
					'lockers' => $method->includes_lockers() ? '1' : '0',
					'offices' => $method->includes_offices() ? '1' : '0',
				),
				$loc_url
			);
		}
		?>
		<div class="bulcom-panel" data-courier="<?php echo esc_attr( $method->courier_id() ); ?>">
			<input type="hidden" name="bulcom_courier" value="<?php echo esc_attr( $method->courier_id() ); ?>">
			<?php if ( $summary ) : ?>
				<div class="bulcom-summary" data-locker="<?php echo $summary['locker'] ? '1' : '0'; ?>">
					<span class="bulcom-summary__label"><?php echo esc_html( $summary['label'] ); ?></span>
					<span class="bulcom-summary__value"><?php echo esc_html( $summary['value'] ); ?></span>
					<button type="button" class="bulcom-summary__change" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>"><?php esc_html_e( 'Change', 'bulcommerce' ); ?> ›</button>
				</div>
			<?php endif; ?>
			<div class="bulcom-picker" id="<?php echo esc_attr( $panel_id ); ?>" <?php echo $summary ? 'hidden' : ''; ?>>
				<p class="form-row bulcom-city-row">
					<label for="bulcom_city_search"><?php esc_html_e( 'Town / village', 'bulcommerce' ); ?> <abbr class="required">*</abbr></label>
					<span class="bulcom-search">
						<?php echo CourierBrand::icon_html( 'search', 'bulcom-icon bulcom-search__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?>
						<input type="text" id="bulcom_city_search" class="input-text" autocomplete="off" placeholder="<?php esc_attr_e( 'Start typing, e.g. Plovdiv', 'bulcommerce' ); ?>"
							value="<?php echo esc_attr( $city ? $city['name'] . ( $city['post_code'] ? ' (' . $city['post_code'] . ')' : '' ) : '' ); ?>"
							data-endpoint="<?php echo esc_url( $loc_url ); ?>">
					</span>
					<input type="hidden" name="bulcom_city_id" id="bulcom_city_id" value="<?php echo esc_attr( (string) ( $city['id'] ?? '' ) ); ?>">
					<span class="bulcom-city-results" role="listbox" hidden></span>
				</p>
				<?php if ( ShipmentRequest::TO_OFFICE === $method->destination_type() ) : ?>
					<?php $offices = $city ? $places->offices_in_city( (int) $city['id'], $method instanceof OfficeMethod && $method->includes_lockers(), ! $method instanceof OfficeMethod || $method->includes_offices() ) : array(); ?>
					<?php if ( ! $city && $profile->map_inline() ) : ?>
						<?php // Before a town is chosen: every office on the map, a pin gives the town and the office. ?>
						<div class="bulcom-map-inline bulcom-map-inline--all" data-bulcom-map-all="<?php echo esc_url( add_query_arg( 'rate', rawurlencode( $method->id . ':' . $method->get_instance_id() ), rest_url( 'bulcom/v1/' . $method->courier_id() . '/map' ) ) ); ?>"></div>
					<?php endif; ?>
					<?php if ( $city ) : ?>
						<div class="bulcom-office-row">
							<span class="bulcom-label"><?php echo esc_html( $lockers ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Office', 'bulcommerce' ) ); ?> <abbr class="required">*</abbr></span>
							<?php if ( ! $offices ) : ?>
								<em><?php echo esc_html( $lockers ? __( 'There is no parcel locker in this locality. Choose a nearby town or another delivery option.', 'bulcommerce' ) : __( 'There is no office in this locality. Choose a nearby town or delivery to address.', 'bulcommerce' ) ); ?></em>
							<?php else : ?>
								<?php $has_coords = (bool) array_filter( $offices, static fn( $o ) => isset( $o['lat'], $o['lng'] ) ); ?>
								<?php $show_map = $has_coords && $profile->yes( 'office_map' ) && ! $profile->map_inline(); ?>
								<?php $show_near = $has_coords && Settings::yes( 'office_near' ); ?>
								<?php // The tools line only when it has something in it: with both buttons off and few offices, it would be an empty gap. ?>
								<?php if ( count( $offices ) > 5 || $show_map || $show_near ) : ?>
									<span class="bulcom-office-tools">
										<?php if ( count( $offices ) > 5 ) : ?>
											<span class="bulcom-search">
												<?php echo CourierBrand::icon_html( 'search', 'bulcom-icon bulcom-search__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?>
												<input type="search" class="input-text bulcom-office-filter" autocomplete="off" placeholder="<?php echo esc_attr( $lockers ? __( 'Search parcel lockers by name or street', 'bulcommerce' ) : __( 'Search offices by name or street', 'bulcommerce' ) ); ?>" aria-controls="bulcom_office_code">
											</span>
										<?php endif; ?>
										<?php if ( $show_map ) : ?>
											<button type="button" class="bulcom-near bulcom-map-open"><?php echo CourierBrand::icon_html( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?><?php esc_html_e( 'View on map', 'bulcommerce' ); ?></button>
										<?php endif; ?>
										<?php if ( $show_near ) : ?>
											<button type="button" class="bulcom-near"><?php echo CourierBrand::icon_html( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?><?php esc_html_e( 'Nearest to me', 'bulcommerce' ); ?></button>
										<?php endif; ?>
									</span>
								<?php endif; ?>
								<?php if ( $has_coords && $profile->map_inline() ) : ?>
									<div class="bulcom-map-inline" data-bulcom-map-inline></div>
								<?php endif; ?>
								<div class="bulcom-offices" id="bulcom_office_code" role="radiogroup" aria-label="<?php echo esc_attr( $lockers ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Office', 'bulcommerce' ) ); ?>">
									<?php foreach ( $offices as $office ) : ?>
										<?php $note = trim( (string) ( $office['note'] ?? '' ) ); ?>
										<label class="bulcom-office" data-locker="<?php echo $office['is_locker'] ? '1' : '0'; ?>" data-search="<?php echo esc_attr( mb_strtolower( $office['name'] . ' ' . $office['address'] . ' ' . $note ) ); ?>"<?php echo isset( $office['lat'], $office['lng'] ) ? ' data-lat="' . esc_attr( (string) $office['lat'] ) . '" data-lng="' . esc_attr( (string) $office['lng'] ) . '"' : ''; ?>>
											<input type="radio" name="bulcom_office_code" value="<?php echo esc_attr( $office['code'] ); ?>" <?php checked( $office['code'], (string) ( $selection['office_code'] ?? '' ) ); ?>>
											<span class="bulcom-office__text">
												<span class="bulcom-office__name"><?php echo esc_html( $office['name'] ) . ( $office['is_locker'] && ! $lockers ? ' <span class="bulcom-office__tag">' . esc_html__( 'Locker', 'bulcommerce' ) . '</span>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both parts escaped. ?></span>
												<span class="bulcom-office__address"><?php echo esc_html( $office['address'] ); ?></span>
												<?php if ( '' !== $note ) : ?>
													<?php // How to find it and when it is open, as the courier words it ("24/7 — in the New Avenue centre"). ?>
													<span class="bulcom-office__note"><?php echo esc_html( $note ); ?></span>
												<?php endif; ?>
											</span>
											<span class="bulcom-office__km"></span>
										</label>
									<?php endforeach; ?>
									<p class="bulcom-offices__empty" hidden><?php esc_html_e( 'Nothing matches your search.', 'bulcommerce' ); ?></p>
								</div>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				<?php else : ?>
					<?php
					// A line saved before the address came in parts is shown as the street.
					$parts = (array) ( $selection['address'] ?? array() ) ?: array( 'street' => (string) ( $selection['address_line'] ?? '' ) );
					// A courier without a street list (Sameday, foreign addresses) takes the street as free
					// text: a plain field, not a search box whose suggestions never arrive. The input is the
					// same either way - only the search wrapper (icon and results list) is added when there is
					// a list to suggest from.
					$has_streets  = $method->profile()->provides_streets();
					$street_field = sprintf(
						'<input type="text" class="input-text" id="bulcom_address_street" name="bulcom_address[street]" value="%s" autocomplete="off" placeholder="%s">',
						esc_attr( (string) ( $parts['street'] ?? '' ) ),
						esc_attr__( 'e.g. bul. Vitosha or Mladost 1', 'bulcommerce' )
					);
					?>
					<div class="bulcom-address"<?php echo $has_streets ? ' data-endpoint="' . esc_url( rest_url( 'bulcom/v1/' . $method->courier_id() . '/streets' ) ) . '"' : ''; ?> data-city="<?php echo esc_attr( (string) ( $city['id'] ?? '' ) ); ?>">
						<p class="form-row bulcom-street-row">
							<label for="bulcom_address_street"><?php esc_html_e( 'Street or quarter', 'bulcommerce' ); ?> <abbr class="required">*</abbr></label>
							<?php if ( $has_streets ) : ?>
								<span class="bulcom-search">
									<?php echo CourierBrand::icon_html( 'search', 'bulcom-icon bulcom-search__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?>
									<?php echo $street_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr values above. ?>
								</span>
							<?php else : ?>
								<?php echo $street_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr values above. ?>
							<?php endif; ?>
							<input type="hidden" name="bulcom_address[street_id]" value="<?php echo esc_attr( (string) ( $parts['street_id'] ?? '' ) ); ?>" data-bulcom-street-id>
							<input type="hidden" name="bulcom_address[kind]" value="<?php echo esc_attr( (string) ( $parts['kind'] ?? '' ) ); ?>" data-bulcom-street-kind>
							<input type="hidden" name="bulcom_address[for_city]" value="<?php echo esc_attr( (string) ( $city['id'] ?? '' ) ); ?>">
							<input type="hidden" name="bulcom_address[for_courier]" value="<?php echo esc_attr( $method->courier_id() ); ?>">
							<?php if ( $has_streets ) : ?>
								<span class="bulcom-city-results bulcom-street-results" role="listbox" hidden></span>
							<?php endif; ?>
						</p>
						<div class="bulcom-address-details">
							<?php foreach ( self::address_detail_labels() as $key => $label ) : ?>
								<p class="form-row">
									<label for="<?php echo esc_attr( 'bulcom_address_' . $key ); ?>"><?php echo esc_html( $label ); ?></label>
									<input type="text" class="input-text" id="<?php echo esc_attr( 'bulcom_address_' . $key ); ?>" name="<?php echo esc_attr( 'bulcom_address[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) ( $parts[ $key ] ?? '' ) ); ?>" maxlength="10" autocomplete="off">
								</p>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Checks for every courier delivery, including couriers that use the WooCommerce
	 * address: one courier for all packages, cash on delivery only when the courier
	 * carries everything and within its limit, and a phone the courier can use.
	 *
	 * @param string[]|null $rates chosen rate ids; the session's by default
	 */
	public static function common_checks( string $phone, string $payment, int $total_minor, \WP_Error $errors, ?array $rates = null ): void {
		if ( null === $rates ) {
			$rates = function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		}
		$couriers = self::chosen_courier_methods( $rates );
		if ( ! $couriers ) {
			return;
		}
		if ( count( $couriers ) > 1 ) {
			$errors->add( 'validation', self::mixed_couriers_message(), array( 'id' => 'shipping_method' ) );
			return;
		}
		$profile = \BulCommerce\Shipping\CourierProfiles::all()[ preg_match( '/^bulcom_([a-z0-9]+)_/', $couriers[0], $m ) ? $m[1] : '' ] ?? null;
		if ( ! $profile ) {
			return;
		}
		if ( 'cod' === $payment ) {
			$others = array_filter( $rates, static fn( $rate ) => ! str_starts_with( (string) $rate, 'bulcom_' ) );
			if ( LockerPayment::locker_refuses_cod() ) {
				$errors->add( 'validation', __( 'Nothing can be paid at a parcel locker, so an order delivered to one is paid in advance: cash on delivery is not available.', 'bulcommerce' ), array( 'id' => 'payment_method' ) );
			} elseif ( CodRules::refused_for_cart() ) {
				$errors->add( 'validation', __( 'Cash on delivery is not available with this delivery option. Please choose another payment method.', 'bulcommerce' ), array( 'id' => 'payment_method' ) );
			} elseif ( $others ) {
				$errors->add( 'validation', __( 'Cash on delivery is possible only when all parcels of the order go with the same courier. Choose the courier for every parcel or another payment method.', 'bulcommerce' ), array( 'id' => 'payment_method' ) );
			} elseif ( null !== $profile->max_cod_minor() && $total_minor >= $profile->max_cod_minor() ) {
				/* translators: %s: courier */
				$errors->add( 'validation', sprintf( __( 'The order total is above what %s collects on delivery. Please choose another payment method.', 'bulcommerce' ), $profile->name() ), array( 'id' => 'payment_method' ) );
			}
		}
		if ( $profile->needs_international_phone() && null === \BulCommerce\Shipping\Phone::international( $phone ) ) {
			/* translators: %s: courier */
			$errors->add( 'validation', sprintf( __( 'Please enter a valid mobile phone number (e.g. 0888 123 456); %s sends the locker code to it.', 'bulcommerce' ), $profile->name() ), array( 'id' => 'billing_phone' ) );
		}
	}

	public function validate( array $data, \WP_Error $errors ): void {
		$total = function_exists( 'WC' ) && WC()->cart ? \BulCommerce\Vat\Money::to_minor( (float) WC()->cart->get_total( 'edit' ) ) : 0;
		$count = count( $errors->get_error_codes() ) ? count( $errors->get_error_messages() ) : 0;
		self::common_checks( (string) ( $data['billing_phone'] ?? '' ), (string) ( $data['payment_method'] ?? '' ), $total, $errors );
		if ( count( $errors->get_error_messages() ) > $count ) {
			return;
		}
		$method = self::chosen_method();
		if ( ! $method ) {
			// A courier picker rate is chosen but its method no longer resolves (the zone method was changed
			// or re-created since it was picked): stop the order here — as the block checkout does — instead
			// of letting it complete with no office/address and failing only at the waybill.
			//
			// Only the picker methods: pickup from the shop and the shop's own delivery are ours as well and
			// resolve to no picker method on purpose, so testing the "bulcom_" prefix refused every one of
			// those orders.
			$chosen = function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
			foreach ( $chosen as $rate ) {
				if ( \BulCommerce\Shipping\ShippingModule::method_needs_picker( (string) $rate ) ) {
					$errors->add( 'validation', __( 'This delivery option is no longer available. Please choose your delivery method again.', 'bulcommerce' ), array( 'id' => 'shipping_method' ) );
					break;
				}
			}
			return;
		}
		$places    = $method->profile()->nomenclature();
		$selection = $this->selection( $method->courier_id() );
		$city      = ! empty( $selection['city_id'] ) ? $places->city( (int) $selection['city_id'] ) : null;
		$phone     = (string) ( $data['billing_phone'] ?? '' );

		if ( ! $city ) {
			$errors->add( 'validation', __( 'Please choose your town or village from the list for courier delivery.', 'bulcommerce' ), array( 'id' => 'bulcom_city_search' ) );
			return;
		}
		if ( ShipmentRequest::TO_OFFICE === $method->destination_type() ) {
			$office  = $places->office( (string) ( $selection['office_code'] ?? '' ) );
			if ( ! $office || $office['city_id'] !== (int) $city['id'] || ( $method instanceof OfficeMethod && ! $method->offers( $office ) ) ) {
				$errors->add( 'validation', $method instanceof OfficeMethod && ! $method->includes_offices() ? __( 'Please choose a parcel locker.', 'bulcommerce' ) : __( 'Please choose a courier office.', 'bulcommerce' ), array( 'id' => 'bulcom_office_code' ) );
			}
		} elseif ( ! empty( $selection['address'] ) ? ! \BulCommerce\Shipping\AddressParts::complete( (array) $selection['address'] ) : mb_strlen( trim( (string) ( $selection['address_line'] ?? '' ) ) ) < 4 ) {
			$errors->add( 'validation', __( 'Please enter the street or quarter, and the number or block, for courier delivery.', 'bulcommerce' ), array( 'id' => 'bulcom_address_street' ) );
		}
	}

	/**
	 * The delivery the buyer has chosen so far, as it stands right now.
	 *
	 * The same answer the order is saved with, but available while the checkout is still being filled
	 * in - which is what the compact checkout needs to be able to show the address it will write.
	 */
	public static function current_delivery(): ?Delivery {
		$method = self::chosen_method();
		if ( ! $method ) {
			return null;
		}
		$places    = $method->profile()->nomenclature();
		$selection = ( new self() )->selection( $method->courier_id() );
		$city      = $places->city( (int) ( $selection['city_id'] ?? 0 ) );
		$to_office = ShipmentRequest::TO_OFFICE === $method->destination_type();
		$office    = $to_office ? $places->office( (string) ( $selection['office_code'] ?? '' ) ) : null;
		if ( ! $city || ( $to_office && ! $office ) ) {
			return null;
		}
		return new Delivery(
			$method->courier_id(),
			$method->destination_type(),
			(int) $city['id'],
			$city['name'],
			// A town with several post codes has none of its own (BOX NOW): the office's is used.
			(string) ( $city['post_code'] ?: ( $office['post_code'] ?? '' ) ),
			$office['code'] ?? '',
			$office['name'] ?? '',
			$to_office ? '' : (string) ( $selection['address_line'] ?? '' ),
			'BG',
			'',
			$to_office ? array() : (array) ( $selection['address'] ?? array() ),
			! empty( $office['is_locker'] )
		);
	}

	public function save( \WC_Order $order, array $data ): void {
		$method = self::chosen_method();
		if ( ! $method ) {
			// A reused order (failed earlier attempt) must not keep a delivery for another method.
			$order->delete_meta_data( Delivery::ORDER_META );
			return;
		}
		$delivery = self::current_delivery();
		if ( ! $delivery ) {
			// An office delivery without a resolved office is never persisted: a waybill built from it
			// would fail later with a cryptic error. validate() blocks this on the classic checkout; this
			// guards every other path (a reused order, a method desync).
			if ( ShipmentRequest::TO_OFFICE === $method->destination_type() ) {
				$order->delete_meta_data( Delivery::ORDER_META );
			}
			return;
		}
		$order->update_meta_data( Delivery::ORDER_META, $delivery->to_array() );
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			// Only the courier's own line: a second package delivered by another method
			// must not be labelled with this office. Stale labels of it are cleared.
			if ( ! $item instanceof \WC_Order_Item_Shipping || $item->get_method_id() !== $method->id ) {
				continue;
			}
			foreach ( ShipmentEditor::LABEL_KEYS as $label_key ) {
				$item->delete_meta_data( $label_key );
			}
			$item->update_meta_data( ShipmentRequest::TO_OFFICE === $delivery->type ? ( $delivery->is_locker ? 'Автомат' : 'Офис' ) : 'Адрес', $delivery->summary() );
		}
	}

	public function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || has_block( 'woocommerce/checkout' ) ) {
			return;
		}
		wp_enqueue_script( 'bulcom-courier-checkout', BULCOMMERCE_URL . 'assets/js/courier-checkout.js', array_merge( array( 'jquery' ), DeliveryDisplay::map_script_deps() ), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-courier-checkout',
			'bulcomCourier',
			array(
				'noResults' => __( 'No matching locality', 'bulcommerce' ),
				/* translators: %s: region (province) of a locality in the town suggestions */
				'region'    => __( ', %s province', 'bulcommerce' ),
				'error'     => __( 'Localities could not be loaded. Please try again.', 'bulcommerce' ),
			) + DeliveryDisplay::script_strings()
		);
	}
}
