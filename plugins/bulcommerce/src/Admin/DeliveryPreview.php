<?php
/**
 * A static preview of the delivery options, drawn with the same markup and
 * styles as the block checkout (assets/css/delivery.css), for the checkout
 * template and design screens and the setup wizard.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Settings;
use BulCommerce\Shipping\Checkout\CourierBrand;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Methods\OfficeMethod;
use BulCommerce\Shipping\Methods\ProfileMethod;
use BulCommerce\Shipping\PriceTable;

final class DeliveryPreview {

	/**
	 * The delivery options of the preview: the merchant's own methods from the
	 * shipping zones, or an example when no courier method is set up yet.
	 *
	 * @return array<int,array{courier:string,name:string,type:string,type_label:string,time:string,price:int,summary:string,summary_label:string}>
	 */
	public static function sample_rates(): array {
		$rates = self::configured_rates();
		return $rates ?: self::example_rates();
	}

	/** @return array<string,string> type => label */
	private static function type_labels(): array {
		return array(
			'office'  => __( 'to an office', 'bulcommerce' ),
			'locker'  => __( 'to a parcel locker', 'bulcommerce' ),
			'address' => __( 'to an address', 'bulcommerce' ),
		);
	}

	/** One row of the preview. */
	private static function row( string $courier, string $name, string $type, int $price, string $time = '' ): array {
		return array(
			'courier'       => $courier,
			'name'          => $name,
			'type'          => $type,
			'type_label'    => self::type_labels()[ $type ],
			'time'          => $time,
			'price'         => $price,
			'summary'       => self::summary_value( $courier, $type ),
			'summary_label' => 'address' === $type ? __( 'Delivery address', 'bulcommerce' ) : ( 'locker' === $type ? __( 'Selected parcel locker', 'bulcommerce' ) : __( 'Selected office', 'bulcommerce' ) ),
		);
	}

	/**
	 * What the buyer's choice looks like: a real office or parcel locker of this courier in the
	 * shop's own town, or the shop's address for delivery to an address.
	 */
	private static function summary_value( string $courier, string $type ): string {
		$shop = \BulCommerce\Shipping\Checkout\CompactLayout::shop_address();
		$town = trim( (string) $shop['city'] );
		if ( 'address' === $type ) {
			$line = trim( (string) $shop['address'] );
			return '' !== $town && '' !== $line ? $town . ', ' . $line : ( '' !== $town ? $town : __( 'Plovdiv, 10 Maritsa Blvd', 'bulcommerce' ) );
		}
		$profile = CourierProfiles::all()[ $courier ] ?? null;
		if ( $profile && '' !== $town ) {
			$places = $profile->nomenclature();
			$city   = $places->search_cities( $town, 1 )[0] ?? null;
			$office = $city ? ( $places->offices_in_city( (int) $city['id'], 'locker' === $type, 'locker' !== $type )[0] ?? null ) : null;
			if ( $office ) {
				// Written exactly as the checkout writes the buyer's choice.
				$name = (string) $office['name'];
				return 0 === mb_stripos( $name, (string) $city['name'] ) ? $name : $city['name'] . ' - ' . $name;
			}
		}
		return '' !== $town ? $town : __( 'Plovdiv - Centre', 'bulcommerce' );
	}

	/**
	 * The courier methods the merchant has switched on in the shipping zones,
	 * with their own titles, delivery times and the price of their first weight
	 * tier. One row per courier and delivery type, at most four.
	 */
	private static function configured_rates(): array {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return array();
		}
		$zones = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zones[] = new \WC_Shipping_Zone( (int) $data['zone_id'] );
		}
		$zones[] = new \WC_Shipping_Zone( 0 );

		$out      = array();
		$enabled  = CourierProfiles::enabled();
		$fallback = array( 499, 749, 399, 599 );
		foreach ( $zones as $zone ) {
			foreach ( $zone->get_shipping_methods( true ) as $method ) {
				if ( ! $method instanceof ProfileMethod ) {
					continue;
				}
				// Only couriers the merchant has switched on, so the preview offers exactly what the
				// checkout does — not a courier that was turned off but still has an enabled method
				// instance left in a shipping zone.
				if ( ! isset( $enabled[ $method->profile()->id() ] ) ) {
					continue;
				}
				$type = match ( true ) {
					$method instanceof OfficeMethod => OfficeMethod::POINTS_LOCKERS === $method->points() ? 'locker' : 'office',
					default                         => 'address',
				};
				$key = $method->profile()->id() . ':' . $type;
				if ( isset( $out[ $key ] ) ) {
					continue;
				}
				$parsed = PriceTable::parse( (string) $method->get_option( 'prices' ), '' );
				$price  = $parsed['table']->price( 1.0, 0 );
				$title  = trim( (string) $method->get_option( 'title' ) ) ?: $method->get_method_title();
				$out[ $key ] = self::row(
					$method->profile()->id(),
					$title,
					$type,
					null !== $price ? $price : $fallback[ count( $out ) % count( $fallback ) ],
					trim( (string) $method->get_option( 'delivery_time' ) )
				);
			}
		}
		return array_slice( array_values( $out ), 0, 4 );
	}

	/** Shown before any courier method is set up, so the screens are never empty. */
	private static function example_rates(): array {
		$ids = array_keys( CourierProfiles::enabled() );
		foreach ( array( 'econt', 'speedy', 'boxnow', 'pigeon' ) as $fallback ) {
			if ( count( $ids ) >= 3 ) {
				break;
			}
			if ( isset( CourierProfiles::all()[ $fallback ] ) && ! in_array( $fallback, $ids, true ) ) {
				$ids[] = $fallback;
			}
		}
		$prices = array( 499, 749, 399 );
		$out    = array();
		foreach ( array_slice( $ids, 0, 3 ) as $i => $id ) {
			$profile = CourierProfiles::all()[ $id ];
			$type    = $profile->lockers_only() ? 'locker' : ( 1 === $i ? 'address' : 'office' );
			$out[]   = self::row( $id, $profile->name(), $type, $prices[ $i ] );
		}
		return $out;
	}

	/**
	 * @param string $style  cards|tiles|accordion|standard
	 * @param array  $flags  tabs, logos, shadow, mobile
	 */
	public static function render( string $style, array $flags = array(), string $id = '' ): void {
		?>
		<div class="bulcom-preview<?php echo ! empty( $flags['mobile'] ) ? ' is-mobile' : ''; ?>" <?php echo $id ? 'id="' . esc_attr( $id ) . '"' : ''; ?> data-bulcom-preview>
			<p class="bulcom-preview__title"><?php esc_html_e( 'Delivery method', 'bulcommerce' ); ?></p>
			<?php self::options( $style, $flags, $id ); ?>
			<div class="bulcom-preview__total">
				<span><?php esc_html_e( 'Total', 'bulcommerce' ); ?></span>
				<strong><?php echo esc_html( AdminApp::money( self::example_total() ) ); ?></strong>
				<button type="button" class="bulcom-preview__button" tabindex="-1"><?php esc_html_e( 'Place order', 'bulcommerce' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Just the delivery options block (courier list and the chosen option's
	 * picker), without the surrounding preview card or total. Reused by the
	 * checkout-template preview so it shows the real courier choice.
	 *
	 * @param string $style  cards|tiles|accordion|standard
	 * @param array  $flags  tabs, logos, shadow
	 */
	public static function options( string $style, array $flags = array(), string $id = '' ): void {
		$rates   = self::sample_rates();
		$classes = 'bulcom-ds-root bulcom-ds--' . $style . ( ! empty( $flags['logos'] ) ? ' bulcom-ds-logos' : '' ) . ( ! empty( $flags['shadow'] ) ? ' bulcom-ds-shadow' : '' );
		$inside  = in_array( $style, array( 'cards', 'accordion', 'grouped' ), true );
		$tabs    = ! empty( $flags['tabs'] ) && 'standard' !== $style;
		// The option shown as chosen: the first to an office or locker, so the preview shows the office list.
		$chosen  = 0;
		foreach ( $rates as $n => $r ) {
			if ( in_array( $r['type'], array( 'office', 'locker' ), true ) ) {
				$chosen = $n;
				break;
			}
		}
		$types   = array_values( array_intersect( array( 'office', 'locker', 'address' ), array_map( static fn( $r ) => $r['type'], $rates ) ) );
		?>
			<div class="<?php echo esc_attr( $classes ); ?>" data-bulcom-preview-root>
					<?php if ( $tabs ) : ?>
						<div class="bulcom-steps">
							<span class="bulcom-steps__step is-done"><span class="bulcom-steps__num">1</span><?php esc_html_e( 'Where', 'bulcommerce' ); ?></span>
							<span class="bulcom-steps__step is-done"><span class="bulcom-steps__num">2</span><?php esc_html_e( 'Courier', 'bulcommerce' ); ?></span>
						</div>
						<div class="bulcom-tabs">
							<?php foreach ( $types as $n => $type ) : ?>
								<button type="button" class="bulcom-tab" aria-pressed="<?php echo $rates[ $chosen ]['type'] === $type ? 'true' : 'false'; ?>" tabindex="-1">
									<?php echo CourierBrand::icon_html( $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?>
									<span><?php echo esc_html( array( 'office' => __( 'Office', 'bulcommerce' ), 'locker' => __( 'Parcel locker', 'bulcommerce' ), 'address' => __( 'Address', 'bulcommerce' ) )[ $type ] ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<ul class="bulcom-rates">
						<?php
						if ( 'grouped' === $style && ! $tabs ) {
							// Like the checkout's groupByCourier: a courier with more than one delivery type
							// becomes a collapsed header; a courier with one stays a plain row.
							$groups = array();
							foreach ( $rates as $gi => $gr ) {
								$groups[ $gr['courier'] ][] = $gi;
							}
							foreach ( $groups as $gidxs ) {
								if ( count( $gidxs ) < 2 ) {
									self::rate_item( $rates[ $gidxs[0] ], $gidxs[0], $chosen, $id, $style, $inside, 'bulcom-rate-item' );
									continue;
								}
								$open = in_array( $chosen, $gidxs, true );
								self::group_head( $rates[ $gidxs[0] ], count( $gidxs ), $open );
								foreach ( $gidxs as $gi ) {
									self::rate_item( $rates[ $gi ], $gi, $chosen, $id, $style, $inside, 'bulcom-group-item', ! $open );
								}
							}
						} else {
							foreach ( $rates as $i => $rate ) {
								if ( $tabs && $rate['type'] !== $rates[ $chosen ]['type'] ) {
									continue;
								}
								self::rate_item( $rate, $i, $chosen, $id, $style, $inside, 'bulcom-rate-item' );
							}
						}
						?>
					</ul>
					<?php if ( ! $inside && $rates ) : ?>
						<div class="bulcom-rate-panel" style="margin-top:12px" data-bulcom-preview-panel><?php self::picker( $rates[ $chosen ], $id ); ?></div>
					<?php endif; ?>
			</div>
		<?php
	}

	/**
	 * One option row in the preview. $li_class is the plain row class or the group-item class; $hidden
	 * collapses it inside a closed courier group.
	 *
	 * @param array<string,mixed> $rate
	 */
	private static function rate_item( array $rate, int $i, int $chosen, string $id, string $style, bool $inside, string $li_class, bool $hidden = false ): void {
		// Pickup from the shop has its own mark (as the checkout does), not the "store" courier id as a wordmark.
		$logo = \BulCommerce\Shipping\StorePickup\StorePickup::COURIER_ID === $rate['courier']
			? ( CourierBrand::pickup_logo() ?? CourierBrand::logo( $rate['courier'] ) )
			: CourierBrand::logo( $rate['courier'] );
		$meta    = (string) $rate['type_label'];
		$chevron = 'accordion' === $style || ( 'grouped' === $style && 'bulcom-group-item' !== $li_class );
		?>
		<li class="<?php echo esc_attr( $li_class ); ?><?php echo $chosen === $i ? ' is-selected' : ''; ?>" data-bulcom-preview-item<?php echo $hidden ? ' style="display:none"' : ''; ?>>
			<label>
				<input type="radio" name="<?php echo esc_attr( $id . '-rate' ); ?>" <?php checked( $chosen, $i ); ?> tabindex="-1">
				<span class="bulcom-rate">
					<span class="bulcom-rate__radio" aria-hidden="true"></span>
					<span class="bulcom-rate__logo">
						<?php if ( '' !== $logo['url'] ) : ?>
							<img class="bulcom-logo bulcom-logo--image" src="<?php echo esc_url( $logo['url'] ); ?>" alt="">
						<?php else : ?>
							<span class="bulcom-logo bulcom-logo--text" style="color:<?php echo esc_attr( $logo['color'] ); ?>"><?php echo esc_html( $logo['text'] ); ?></span>
						<?php endif; ?>
					</span>
					<span class="bulcom-rate__main"><span class="bulcom-rate__title"><?php echo esc_html( $rate['name'] ); ?></span><span class="bulcom-rate__meta"><?php echo esc_html( $meta ); ?></span></span>
					<?php if ( '' !== (string) $rate['time'] ) : ?>
						<span class="bulcom-rate__time"><?php echo esc_html( $rate['time'] ); ?></span>
					<?php endif; ?>
					<span class="bulcom-rate__side">
						<span class="bulcom-rate__price"><?php echo esc_html( AdminApp::money( $rate['price'] ) ); ?></span>
					</span>
					<?php if ( $chevron ) : ?>
						<?php echo CourierBrand::icon_html( 'chevron', 'bulcom-icon bulcom-rate__chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?>
					<?php endif; ?>
				</span>
			</label>
			<?php if ( $inside && $chosen === $i ) : ?>
				<div class="bulcom-rate-panel" data-bulcom-preview-panel><?php self::picker( $rate, $id ); ?></div>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * The courier header row for the "By courier" style: the courier's logo and name, a count of its
	 * delivery types, and a chevron — the collapsed look the checkout builds with JavaScript.
	 *
	 * @param array<string,mixed> $rate one of the courier's rates, for its logo and name
	 */
	private static function group_head( array $rate, int $count, bool $open ): void {
		$logo = CourierBrand::logo( $rate['courier'] );
		$name = ( CourierProfiles::all()[ $rate['courier'] ] ?? null )?->name() ?: (string) $rate['name'];
		?>
		<li class="bulcom-group-head" data-group="<?php echo esc_attr( (string) $rate['courier'] ); ?>">
			<button type="button" class="bulcom-group-head__btn" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" tabindex="-1">
				<?php if ( '' !== $logo['url'] ) : ?>
					<img class="bulcom-logo bulcom-logo--image" src="<?php echo esc_url( $logo['url'] ); ?>" alt="">
				<?php else : ?>
					<span class="bulcom-logo bulcom-logo--text" style="color:<?php echo esc_attr( $logo['color'] ); ?>"><?php echo esc_html( $logo['text'] ); ?></span>
				<?php endif; ?>
				<span class="bulcom-group-head__name"><?php echo esc_html( $name ); ?></span>
				<?php /* translators: %d: number of delivery types this courier offers */ ?>
				<span class="bulcom-group-head__count"><?php echo esc_html( sprintf( __( '%d delivery options', 'bulcommerce' ), $count ) ); ?></span>
				<?php echo CourierBrand::icon_html( 'chevron', 'bulcom-icon bulcom-group-head__chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?>
			</button>
		</li>
		<?php
	}

	/**
	 * The chosen option's picker as the buyer sees it before choosing: the town, the office search
	 * and a few of the courier's real offices in the shop's town (examples when there are none).
	 * Delivery to an address shows the chosen address instead.
	 */
	private static function picker( array $rate, string $id = '' ): void {
		if ( ! in_array( $rate['type'], array( 'office', 'locker' ), true ) ) {
			self::summary( $rate );
			return;
		}
		$locker  = 'locker' === $rate['type'];
		$shop    = \BulCommerce\Shipping\Checkout\CompactLayout::shop_address();
		$town    = trim( (string) $shop['city'] );
		$profile = CourierProfiles::all()[ $rate['courier'] ] ?? null;
		$city    = null;
		$offices = array();
		if ( $profile && '' !== $town ) {
			$places  = $profile->nomenclature();
			$city    = $places->search_cities( $town, 1 )[0] ?? null;
			$offices = $city ? array_slice( $places->offices_in_city( (int) $city['id'], $locker, ! $locker ), 0, 3 ) : array();
		}
		if ( ! $offices ) {
			$offices = array(
				array( 'name' => __( 'Plovdiv - Centre', 'bulcommerce' ), 'address' => __( 'Plovdiv, 10 Maritsa Blvd', 'bulcommerce' ) ),
				array( 'name' => __( 'Plovdiv - Trakia', 'bulcommerce' ), 'address' => __( 'Plovdiv, 42 Osvobozhdenie Blvd', 'bulcommerce' ) ),
				array( 'name' => __( 'Plovdiv - Kamenitsa', 'bulcommerce' ), 'address' => __( 'Plovdiv, 5 Kapitan Raycho St', 'bulcommerce' ) ),
			);
		}
		$town_label = $city ? $city['name'] . ( ! empty( $city['post_code'] ) ? ' (' . $city['post_code'] . ')' : '' ) : ( '' !== $town ? $town : __( 'Plovdiv (4000)', 'bulcommerce' ) );
		?>
		<div class="bulcom-panel">
			<div class="bulcom-picker">
				<p class="form-row bulcom-city-row">
					<label><?php esc_html_e( 'Town / village', 'bulcommerce' ); ?> <abbr class="required">*</abbr></label>
					<span class="bulcom-search"><?php echo CourierBrand::icon_html( 'search', 'bulcom-icon bulcom-search__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?><input type="text" class="input-text" value="<?php echo esc_attr( $town_label ); ?>" readonly tabindex="-1"></span>
				</p>
				<div class="bulcom-office-row">
					<span class="bulcom-label"><?php echo esc_html( $locker ? __( 'Parcel locker', 'bulcommerce' ) : __( 'Office', 'bulcommerce' ) ); ?> <abbr class="required">*</abbr></span>
					<span class="bulcom-office-tools">
						<span class="bulcom-search"><?php echo CourierBrand::icon_html( 'search', 'bulcom-icon bulcom-search__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?><input type="search" class="input-text" placeholder="<?php echo esc_attr( $locker ? __( 'Search parcel lockers by name or street', 'bulcommerce' ) : __( 'Search offices by name or street', 'bulcommerce' ) ); ?>" readonly tabindex="-1"></span>
						<?php if ( Settings::yes( 'office_near' ) ) : ?>
							<button type="button" class="bulcom-near" tabindex="-1"><?php echo CourierBrand::icon_html( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant SVG markup. ?><?php esc_html_e( 'Nearest to me', 'bulcommerce' ); ?></button>
						<?php endif; ?>
					</span>
					<div class="bulcom-offices">
						<?php foreach ( $offices as $n => $office ) : ?>
							<label class="bulcom-office" data-bulcom-preview-office>
								<input type="radio" name="<?php echo esc_attr( ( $id ?: 'bulcom-preview' ) . '-office' ); ?>" <?php checked( 0, $n ); ?> tabindex="-1">
								<span class="bulcom-office__text">
									<span class="bulcom-office__name"><?php echo esc_html( (string) $office['name'] ); ?></span>
									<span class="bulcom-office__address"><?php echo esc_html( (string) ( $office['address'] ?? '' ) ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	private static function summary( array $rate ): void {
		?>
		<div class="bulcom-panel">
			<div class="bulcom-summary">
				<span class="bulcom-summary__label"><?php echo esc_html( $rate['summary_label'] ); ?></span>
				<span class="bulcom-summary__value"><?php echo esc_html( $rate['summary'] ); ?></span>
				<span class="bulcom-summary__change"><?php esc_html_e( 'Change', 'bulcommerce' ); ?> ›</span>
			</div>
		</div>
		<?php
	}

	/** The newest real amount of the shop, so the preview shows a figure the merchant recognises. */
	private static function example_total(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 29789;
		}
		foreach ( wc_get_orders( array( 'limit' => 10, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' ) ) as $order ) {
			$total = $order instanceof \WC_Order ? (int) round( (float) $order->get_total() * 100 ) : 0;
			if ( $total > 0 ) {
				return $total;
			}
		}
		return 29789;
	}

	/** Current delivery look from the settings. */
	public static function current_flags(): array {
		return array(
			'tabs'   => Settings::yes( 'delivery_tabs' ),
			'logos'  => Settings::yes( 'delivery_logos' ),
			'shadow' => Settings::yes( 'delivery_shadow' ),
		);
	}
}
