<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Gift_Unlocks {

	const TYPES = array( 'gift', 'shipping' );

	public static function init() {

		if ( hupiko_on( 'hupiko_bundles_unlocks_enabled' ) ) {
			add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'block_hidden_gift' ), 20, 4 );
		}

		add_filter( 'woocommerce_coupon_validate_minimum_amount', array( __CLASS__, 'coupon_minimum_without_gifts' ), 10, 3 );
		if ( ! is_admin() ) {
			add_action( 'woocommerce_before_cart', array( __CLASS__, 'render_cart_rewards' ) );
			add_action( 'wc_ajax_hupiko_cart_rewards', array( __CLASS__, 'cart_rewards_endpoint' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'cart_rewards_assets' ), 99999 );

			add_shortcode( 'hupiko-giftachievements', array( __CLASS__, 'shortcode_unlocks' ) );

			add_action( 'wc_ajax_hupiko_bundles_unlocks', array( __CLASS__, 'ajax_unlocks' ) );
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			add_action( 'woocommerce_admin_field_hupiko_unlocks_accordion', array( __CLASS__, 'render_unlocks_field' ) );
			return;
		}

		if ( ! hupiko_on( 'hupiko_bundles_unlocks_enabled' ) ) {
			return;
		}

		if ( 'shortcode' !== get_option( 'hupiko_bundles_unlocks_placement', 'auto' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_on_product' ), 32 );
			add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'render_on_product' ), 4 );
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_assets' ) );

		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'mark_shipping_packages' ), 20 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'free_shipping_rates' ), 100, 2 );

		add_filter( 'woocommerce_cart_shipping_method_full_label', array( __CLASS__, 'free_shipping_label' ), 20, 2 );
	}

	public static function block_hidden_gift( $passed, $product_id, $quantity = 1, $variation_id = 0 ) {
		if ( ! $passed || ! self::is_gift_only( $product_id, $variation_id ) ) {
			return $passed;
		}

		if ( WC()->session ) {
			wc_add_notice( __( 'This product is only given as a gift and cannot be bought on its own.', 'hupiko' ), 'error' );
		}
		return false;
	}

	public static function is_gift_only( $product_id, $variation_id = 0 ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) ) {
			return false;
		}
		$ids = array_filter( array( (int) $product->get_id(), (int) $variation_id ) );
		foreach ( self::unlocks() as $row ) {
			if ( 'gift' === $row['type'] && in_array( (int) $row['product'], $ids, true ) ) {
				return true;
			}
		}
		return false;
	}

	public static function free_shipping_label( $label, $method ) {
		if ( $method instanceof WC_Shipping_Rate && '' !== (string) ( $method->get_meta_data()['_hupiko_unlock_shipping'] ?? '' ) ) {
			$label .= ': <span class="hupiko-unlock-free-ship">' . esc_html__( 'Free', 'hupiko' ) . '</span>';
		}
		return $label;
	}

	public static function reached_shipping_threshold( $cart = null ) {
		if ( ! hupiko_on( 'hupiko_bundles_unlocks_enabled' ) ) {
			return 0.0;
		}
		$cart = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		if ( ! $cart || $cart->is_empty() ) {
			return 0.0;
		}
		$amounts = array();
		foreach ( self::unlocks() as $row ) {
			if ( 'shipping' === $row['type'] ) {
				$amounts[] = (float) $row['amount'];
			}
		}
		if ( ! $amounts ) {
			return 0.0;
		}
		$eligible = self::eligible_subtotal( $cart );
		sort( $amounts );
		foreach ( $amounts as $amount ) {
			if ( $eligible >= $amount ) {
				return $amount;
			}
		}
		return 0.0;
	}

	public static function mark_shipping_packages( $packages ) {
		if ( ! is_array( $packages ) || ! $packages ) {
			return $packages;
		}
		$reached = self::reached_shipping_threshold();
		foreach ( $packages as $key => $package ) {
			if ( is_array( $package ) ) {
				$packages[ $key ]['hupiko_unlock_shipping'] = $reached > 0 ? wc_format_decimal( $reached ) : '';
			}
		}
		return $packages;
	}

	public static function free_shipping_rates( $rates, $package ) {
		if ( ! is_array( $rates ) || empty( $package['hupiko_unlock_shipping'] ) ) {
			return $rates;
		}
		foreach ( $rates as $rate ) {
			if ( ! $rate instanceof WC_Shipping_Rate ) {
				continue;
			}
			if ( in_array( $rate->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
				continue;
			}
			if ( (float) $rate->get_cost() <= 0 ) {
				continue;
			}
			$rate->set_cost( 0 );
			$taxes = $rate->get_taxes();
			$rate->set_taxes( is_array( $taxes ) ? array_map( '__return_zero', $taxes ) : array() );

			$rate->add_meta_data( '_hupiko_unlock_shipping', (string) $package['hupiko_unlock_shipping'] );
		}
		return $rates;
	}

	public static function unlocks() {
		$rows = get_option( 'hupiko_bundles_unlocks', array() );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$row = (array) $row;
			if ( array_key_exists( 'enabled', $row ) && empty( $row['enabled'] ) ) {
				continue;
			}
			$amount  = isset( $row['amount'] ) ? (float) $row['amount'] : 0;
			$type    = (string) ( $row['type'] ?? '' );
			$product = absint( $row['product'] ?? 0 );
			if ( $amount <= 0 || ! in_array( $type, self::TYPES, true ) ) {
				continue;
			}
			if ( 'gift' === $type && ! $product ) {
				continue;
			}
			$out[] = array(
				'amount'  => $amount,
				'type'    => $type,
				'product' => $product,
				'label'   => (string) ( $row['label'] ?? '' ),
			);
		}
		usort( $out, function ( $a, $b ) {
			return $a['amount'] <=> $b['amount'];
		} );
		return $out;
	}

	public static function unlocks_rows() {
		$rows = self::unlocks();
		if ( ! $rows || ! hupiko_on( 'hupiko_bundles_unlocks_enabled' ) ) {
			return array();
		}
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['unlocked'] = false;
		}
		return $rows;
	}

	public static function unlocks_state() {
		return self::ladder_steps( true );
	}

	public static function state_flags() {
		$flags = array();
		foreach ( self::ladder_steps( true ) as $step ) {
			$flags[ $step['key'] ] = (bool) $step['unlocked'];
		}
		return (object) $flags;
	}

	public static function current_subtotal() {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return 0.0;
		}
		WC()->cart->calculate_totals();
		return self::eligible_subtotal( WC()->cart );
	}

	public static function coupon_base( $cart ) {
		$sum  = (float) $cart->get_displayed_subtotal();
		$incl = $cart->display_prices_including_tax();
		foreach ( $cart->get_cart() as $item ) {
			$role = Hupiko_Bundles::item_role( $item );

			$line = round( (float) ( $item['line_subtotal'] ?? 0 ), wc_get_price_decimals() ) + ( $incl ? (float) ( $item['line_subtotal_tax'] ?? 0 ) : 0.0 );
			if ( 'gift' === $role || 'unlock' === $role ) {
				$sum -= $line;
				continue;
			}

			$pre = Hupiko_Bundles::pre_gift_amount( $item );
			if ( null !== $pre ) {
				$sum += $pre - $line;
			}
		}
		return max( 0.0, round( $sum, wc_get_price_decimals() ) );
	}

	public static function coupon_minimum_without_gifts( $invalid, $coupon, $subtotal ) {
		$min = (float) $coupon->get_minimum_amount();
		if ( $min <= 0 || ! self::is_cart_subtotal( $subtotal ) ) {
			return $invalid;
		}
		return $min > self::coupon_base( WC()->cart );
	}

	private static function is_cart_subtotal( $subtotal ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return false;
		}
		return abs( (float) $subtotal - (float) WC()->cart->get_displayed_subtotal() ) <= 0.01;
	}

	public static function ladder_steps( $with_state = false, $with_free = false ) {
		$cart = ( $with_state && function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() ) ? WC()->cart : null;
		if ( $cart ) {
			$cart->calculate_totals();
		}
		$paid  = $cart ? self::eligible_subtotal( $cart ) : 0.0;
		$cbase = $cart ? self::coupon_base( $cart ) : 0.0;

		$defaults = array(
			'gift'     => __( 'Free Gift', 'hupiko' ),
			'shipping' => __( 'Free Shipping', 'hupiko' ),
		);
		$steps = array();
		foreach ( self::unlocks_rows() as $row ) {
			$label = '' !== $row['label'] ? $row['label'] : $defaults[ $row['type'] ];

			$name = $label;
			if ( '' === $row['label'] && 'gift' === $row['type'] ) {
				$gift = wc_get_product( $row['product'] );
				$name = $gift ? $gift->get_name() : $label;
			}
			$steps[] = array_merge( $row, array(

				'key'      => 'u:' . $row['type'] . ':' . (int) $row['product'] . ':' . (float) $row['amount'],
				'kind'     => $row['type'],
				'label'    => $label,
				'name'     => $name,
				'have'     => $paid,
				'unlocked' => $cart ? $paid >= $row['amount'] : false,
			) );
		}

		if ( class_exists( 'Hupiko_Coupons' ) && Hupiko_Coupons::auto_active() ) {
			$discounts = $cart ? new WC_Discounts( $cart ) : null;

			$best = $cart ? Hupiko_Coupons::best_auto_coupon( $cart ) : null;
			foreach ( Hupiko_Coupons::advertisable_coupons() as $entry ) {
				$min = max( 0.0, (float) $entry['min'] );
				if ( $min <= 0 && ! $with_free ) {
					continue;
				}
				$coupon = $entry['coupon'];
				$state  = 'locked';
				if ( $cart ) {
					if ( $cart->has_discount( $entry['code'] ) ) {
						$state = 'applied';
					} else {

						$below = $cbase < $min;
						if ( $below ) {
							add_filter( 'woocommerce_coupon_validate_minimum_amount', '__return_false', 999 );
						}
						$valid = ! is_wp_error( $discounts->is_coupon_valid( $coupon ) );
						if ( $below ) {
							remove_filter( 'woocommerce_coupon_validate_minimum_amount', '__return_false', 999 );
						}
						if ( ! $valid ) {
							continue;
						}
						if ( ! $below ) {
							if ( $entry['code'] === $best || Hupiko_Coupons::is_shipping_only( $coupon ) ) {
								$state = 'usable';
							} elseif ( null !== $best ) {
								$state = 'superseded';
							} else {

								$state = 'conflict';
							}
						}
					}
				}
				$steps[] = array(
					'key'      => 'c:' . $entry['code'],
					'kind'     => 'coupon',
					'type'     => 'coupon',
					'amount'   => $min,
					'have'     => $cbase,

					'unlocked' => in_array( $state, array( 'applied', 'usable', 'superseded' ), true ),
					'label'    => html_entity_decode( wp_strip_all_tags( Hupiko_Coupons::coupon_amount_label( $coupon ) ), ENT_QUOTES, 'UTF-8' ),
					'name'     => html_entity_decode( wp_strip_all_tags( Hupiko_Coupons::coupon_amount_label( $coupon ) ), ENT_QUOTES, 'UTF-8' ),
					'product'  => 0,
					'code'     => $entry['code'],
					'last_day' => (int) $entry['last_day'],
					'coupon'   => $coupon,
					'state'    => $state,
				);
			}
		}

		usort( $steps, function ( $a, $b ) {
			if ( $a['amount'] !== $b['amount'] ) {
				return $a['amount'] <=> $b['amount'];
			}
			return ( 'coupon' === $b['kind'] ) <=> ( 'coupon' === $a['kind'] );
		} );
		return $steps;
	}

	public static function progress_info( $steps ) {
		$dots  = array_values( array_filter( $steps, function ( $s ) {
			return $s['amount'] > 0;
		} ) );
		$count = count( $dots );
		$next  = null;
		$index = 0;
		foreach ( $dots as $i => $step ) {

			if ( ! $step['unlocked'] && (float) $step['amount'] - (float) $step['have'] > 0.005 ) {
				$next  = $step;
				$index = $i;
				break;
			}
		}
		$checkpoints = array();
		foreach ( $dots as $i => $step ) {
			$checkpoints[] = array(
				'percent'  => $count > 0 ? (int) round( ( $i + 1 ) / $count * 100 ) : 0,
				'unlocked' => (bool) $step['unlocked'],
				'key'      => (string) ( $step['key'] ?? '' ),
			);
		}
		$percent = 100;
		if ( null !== $next && $count > 0 ) {
			$prev    = $index > 0 ? (float) $dots[ $index - 1 ]['amount'] : 0.0;
			$span    = max( (float) $next['amount'] - $prev, 0.01 );
			$frac    = min( 1.0, max( 0.0, ( (float) $next['have'] - $prev ) / $span ) );
			$percent = (int) floor( ( $index + $frac ) / $count * 100 );
		}
		return array(
			'percent'     => min( 100, max( 0, $percent ) ),
			'label'       => null === $next
				? '🎁 ' . esc_html__( 'All cart rewards unlocked!', 'hupiko' )
				: '🎁 ' . wp_kses_post( sprintf(
					/* translators: 1: ödülün adı (ör. "Ücretsiz Kargo", "150 TL indirim"), 2: kalan tutar */
					__( '%2$s more for %1$s', 'hupiko' ),
					'<strong>' . esc_html( $next['name'] ) . '</strong>',
					wc_price( max( 0.0, (float) $next['amount'] - (float) $next['have'] ) )
				) ),
			'all'         => ( null === $next ),
			'next_key'    => null === $next ? '' : (string) $next['key'],
			'left'        => null === $next ? 0.0 : max( 0.0, (float) $next['amount'] - (float) $next['have'] ),
			'left_html'   => null === $next ? '' : wc_price( max( 0.0, (float) $next['amount'] - (float) $next['have'] ) ),
			'checkpoints' => $checkpoints,
		);
	}

	public static function eligible_subtotal( $cart ) {

		return Hupiko_Bundles::with_pre_gift_prices( $cart, function () use ( $cart ) {
			return self::eligible_subtotal_now( $cart );
		} );
	}

	private static function eligible_subtotal_now( $cart ) {
		$sum  = 0.0;
		$keys = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			$role = Hupiko_Bundles::item_role( $item );
			if ( 'gift' === $role || 'unlock' === $role ) {
				continue;
			}
			$sum         += (float) $item['data']->get_price() * (int) $item['quantity'];
			$keys[ $key ] = true;
		}

		if ( $sum > 0 && $cart->get_applied_coupons() ) {
			$discounts = new WC_Discounts( $cart );
			foreach ( $cart->get_applied_coupons() as $code ) {

				if ( class_exists( 'Hupiko_Coupons' ) && Hupiko_Coupons::is_auto_code( $code ) ) {
					continue;
				}
				$discounts->apply_coupon( new WC_Coupon( $code ), false );
			}
			foreach ( $discounts->get_discounts_by_item() as $key => $amount ) {
				if ( isset( $keys[ $key ] ) ) {
					$sum -= (float) $amount;
				}
			}
		}

		return max( 0.0, round( $sum, wc_get_price_decimals() ) );
	}

	public static function sync_unlocks( $cart ) {
		if ( ! hupiko_on( 'hupiko_bundles_unlocks_enabled' ) ) {
			return;
		}
		$rows = self::unlocks();
		if ( ! $rows ) {
			return;
		}

		$eligible = self::eligible_subtotal( $cart );

		$earned = array();
		foreach ( $rows as $row ) {
			if ( 'gift' === $row['type'] && $row['product'] && $eligible >= $row['amount'] ) {
				$earned[ $row['product'] ] = $row['amount'];
			}
		}

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( 'unlock' !== Hupiko_Bundles::item_role( $item ) ) {
				continue;
			}
			$pid = (int) $item['hupiko_bundle_unlock']['product'];
			if ( ! isset( $earned[ $pid ] ) ) {
				Hupiko_Bundles::$internal_removal = true;
				$cart->remove_cart_item( $key );
				Hupiko_Bundles::$internal_removal = false;
				continue;
			}
			$cart->cart_contents[ $key ]['data']->set_price( Hupiko_Bundles::gift_unit_price( $pid ) );
			if ( 1 !== (int) $item['quantity'] ) {
				$cart->set_quantity( $key, 1, false );
			}
			$cart->cart_contents[ $key ]['hupiko_bundle_unlock']['amount'] = $earned[ $pid ];
			unset( $earned[ $pid ] );
		}

		foreach ( $earned as $pid => $amount ) {
			$p = wc_get_product( $pid );

			if ( ! $p || ! $p->is_purchasable() || ! $p->is_in_stock() || ! $p->has_enough_stock( 1 ) || $p->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
				continue;
			}

			$price_now = static function ( $item ) {
				if ( ! empty( $item['hupiko_bundle_unlock'] ) && isset( $item['data'] ) && $item['data'] instanceof WC_Product ) {
					$item['data']->set_price( Hupiko_Bundles::gift_unit_price( (int) ( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] ) ) );
				}
				return $item;
			};
			add_filter( 'woocommerce_add_cart_item', $price_now, 1 );
			$cart->add_to_cart( $pid, 1, 0, array(), array(
				'hupiko_bundle_unlock' => array(
					'product' => $pid,
					'amount'  => $amount,
				),
			) );
			remove_filter( 'woocommerce_add_cart_item', $price_now, 1 );
			$added_any = true;
		}

		if ( ! empty( $added_any ) ) {
			$now = self::eligible_subtotal( $cart );
			foreach ( $cart->get_cart() as $key => $item ) {
				if ( 'unlock' === Hupiko_Bundles::item_role( $item ) && (float) ( $item['hupiko_bundle_unlock']['amount'] ?? 0 ) > $now ) {
					Hupiko_Bundles::$internal_removal = true;
					$cart->remove_cart_item( $key );
					Hupiko_Bundles::$internal_removal = false;
				}
			}
		}
	}

	public static function enqueue_rewards_js() {
		$js = HUPIKO_DIR . 'assets/rewards.js';
		wp_enqueue_script( 'hupiko-rewards', HUPIKO_URL . 'assets/rewards.js', array(), is_readable( $js ) ? (string) filemtime( $js ) : HUPIKO_VERSION, true );
	}

	public static function frontend_assets() {
		Hupiko_Bundles::enqueue_styles();
	}

	public static function render_on_product() {
		static $done = false;

		if ( $done || ! is_product() || ! self::unlocks_rows() ) {
			return;
		}
		$done = true;

		Hupiko_Bundles::enqueue_assets();
		self::enqueue_rewards_js();
		echo '<div class="hupiko-bundles is-ready hupiko-bundles-unlocks-only">';
		self::render_unlocks_bar( false );
		echo '</div>';
	}

	public static function shortcode_unlocks() {

		if ( function_exists( 'is_cart' ) && is_cart() ) {
			if ( self::$cart_rewards_hooked ) {
				return '';
			}
			self::$cart_rewards_shortcode = true;
			return self::cart_rewards_html();
		}
		return self::unlocks_block( true );
	}

	private static function unlocks_block( $with_state ) {
		Hupiko_Bundles::enqueue_assets();
		self::enqueue_rewards_js();
		ob_start();
		self::render_unlocks_bar( $with_state );
		$bar = ob_get_clean();
		if ( '' === trim( $bar ) ) {
			return '';
		}
		return '<div class="hupiko-bundles is-ready hupiko-bundles-unlocks-only">' . $bar . '</div>';
	}

	private static function print_unlock_icon( $type ) {
		if ( 'shipping' === $type ) {
			echo '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 6.5h12v10h-12z"/><path d="M13.5 9.5H18l3 3.2v3.8h-4.5"/><circle cx="6" cy="17.8" r="1.8"/><circle cx="17" cy="17.8" r="1.8"/></svg>';
			return;
		}
		if ( 'coupon' === $type ) {
			echo '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5V6.5a1.5 1.5 0 0 1 1.5-1.5h15A1.5 1.5 0 0 1 21 6.5v2a3.5 3.5 0 0 0 0 7v2a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-2a3.5 3.5 0 0 0 0-7Z"/><path d="m9.5 14.5 5-5"/><circle cx="9.7" cy="9.7" r=".6" fill="currentColor"/><circle cx="14.3" cy="14.3" r=".6" fill="currentColor"/></svg>';
			return;
		}
		if ( 'lock' === $type ) {
			echo '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8.2 10.5V7.4a3.8 3.8 0 0 1 7.6 0v3.1"/><circle cx="12" cy="15.3" r="1.3" fill="currentColor" stroke="none"/></svg>';
			return;
		}

		echo '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="9" width="17" height="11" rx="1.5"/><path d="M3.5 12.5h17"/><path d="M12 9v11"/><path d="M12 9c-1.8 0-4.4-.6-4.4-2.6C7.6 4.9 9 4.2 10 4.6c1.3.5 2 2.6 2 4.4 0-1.8.7-3.9 2-4.4 1-.4 2.4.3 2.4 1.8C16.4 8.4 13.8 9 12 9Z"/></svg>';
	}

	private static function render_unlocks_bar( $with_state = false, $context = 'product' ) {
		$is_cart = 'cart' === $context;
		$state   = self::ladder_steps( $with_state, $is_cart );
		if ( ! $state ) {
			return;
		}

		$show_progress = ! $is_cart && 'yes' === get_option( 'hupiko_bundles_unlocks_progress', 'yes' );
		$progress      = self::progress_info( $state );

		if ( $is_cart ) {
			$action = array();
			$rest   = array();
			foreach ( $state as $row ) {
				if ( 'coupon' === $row['kind'] && 'usable' === ( $row['state'] ?? '' ) ) {
					$action[] = $row;
				} else {
					$rest[] = $row;
				}
			}
			$state = array_merge( $action, $rest );
		}
		$hdr_class     = $show_progress || $is_cart ? ' hb-has-progress' : '';
		?>
		<div class="hb-unlocks<?php echo esc_attr( $hdr_class ); ?>"<?php echo $is_cart ? '' : ' data-hupiko-hydrate="1"'; ?>>
			<div class="hb-unlocks-title">🎁 <?php echo esc_html__( 'Gift Achievements', 'hupiko' ); ?></div>
			<?php if ( $show_progress ) : ?>
				<div class="hb-unlock-progress">
					<span class="hb-unlock-progress-label"><?php echo wp_kses( $progress['label'], Hupiko_Bundles::allowed_html() ); ?></span>
					<span class="hb-unlock-progress-track">
						<span class="hb-unlock-progress-fill" style="width:<?php echo (int) $progress['percent']; ?>%"></span>
						<?php foreach ( $progress['checkpoints'] as $cp ) : ?>
							<span class="hb-unlock-progress-dot<?php echo $cp['unlocked'] ? ' is-unlocked' : ''; ?><?php echo $cp['key'] === $progress['next_key'] ? ' is-next' : ''; ?>" data-step="<?php echo esc_attr( $cp['key'] ); ?>" style="left:<?php echo (int) $cp['percent']; ?>%">
								<svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6.5"/></svg>
							</span>
						<?php endforeach; ?>
					</span>
				</div>
			<?php endif; ?>
			<div class="hb-unlocks-vp">
				<div class="hb-unlocks-cards">
					<?php foreach ( $state as $row ) :
						$is_coupon    = 'coupon' === $row['kind'];
						$gift_product = 'gift' === $row['kind'] ? wc_get_product( $row['product'] ) : null;
						$coupon_state = $is_coupon ? $row['state'] : '';
						$is_next      = $row['key'] === $progress['next_key'];
						$is_action    = $is_cart && 'usable' === $coupon_state;
						$classes      = 'hb-unlock hb-unlock--' . $row['kind'] . ( $row['unlocked'] ? ' is-unlocked' : ' is-locked' ) . ( $is_next ? ' is-next' : '' ) . ( $is_action ? ' is-action' : '' );
						?>
						<div class="<?php echo esc_attr( $classes ); ?>" data-step="<?php echo esc_attr( $row['key'] ); ?>">
							<div class="hb-unlock-top">
								<span class="hb-unlock-media">
									<?php if ( $gift_product ) : ?>
										<?php echo wp_kses( Hupiko_Bundles::thumb_html( $gift_product ), Hupiko_Bundles::allowed_html() ); ?>
									<?php else : ?>
										<?php self::print_unlock_icon( $row['kind'] ); ?>
									<?php endif; ?>
								</span>
								<span class="hb-unlock-text">
									<span class="hb-unlock-label"><?php echo esc_html( $row['label'] ); ?>
										<?php if ( $gift_product && (float) wc_get_price_to_display( $gift_product ) > 0 ) : ?>
											<del><?php echo wp_kses_post( wc_price( wc_get_price_to_display( $gift_product ) ) ); ?></del>
										<?php endif; ?>
									</span>
									<span class="hb-unlock-when"><?php
									if ( $row['amount'] > 0 ) {
										/* translators: %s: tutar */
										echo wp_kses_post( sprintf( __( '%s and above', 'hupiko' ), wc_price( $row['amount'] ) ) );
									} else {
										echo esc_html__( 'On every cart', 'hupiko' );
									}
									?></span>
								</span>
							</div>
							<div class="hb-unlock-div" aria-hidden="true"></div>
							<div class="hb-unlock-bottom">
								<span class="hb-unlock-locked"><?php
								if ( $is_cart && 'conflict' === $coupon_state ) {
									echo esc_html__( 'Cannot be combined with the coupon in your cart.', 'hupiko' );
								} else {
									self::print_unlock_icon( 'lock' );
									echo ' ' . esc_html__( 'Locked', 'hupiko' );
								}
								?></span>
								<span class="hb-unlock-left"><?php
								/* translators: %s: kalan tutar */
								echo wp_kses_post( sprintf( __( '%s to go', 'hupiko' ), '<b>' . ( $is_next ? wc_price( $progress['left'] ) : '' ) . '</b>' ) );
								?></span>
								<span class="hb-unlock-pill"><?php echo esc_html__( 'Next', 'hupiko' ); ?></span>
								<span class="hb-unlock-done"><?php
								if ( $is_cart && 'applied' === $coupon_state ) {
									echo '✓ ' . esc_html__( 'Applied', 'hupiko' );
								} elseif ( $is_cart && 'superseded' === $coupon_state ) {
									echo esc_html__( 'A higher tier applies instead', 'hupiko' );
								} elseif ( $is_cart && 'usable' === $coupon_state ) {

									?><form method="post" class="hb-unlock-use">
										<input type="hidden" name="woocommerce-cart-nonce" value="<?php echo esc_attr( wp_create_nonce( 'woocommerce-cart' ) ); ?>">
										<input type="hidden" name="coupon_code" value="<?php echo esc_attr( $row['code'] ); ?>">
										<button type="submit" name="apply_coupon" value="1" class="button"><?php echo esc_html__( 'Use coupon', 'hupiko' ); ?></button>
									</form><?php
								} else {
									echo '✓ ' . esc_html__( 'Unlocked!', 'hupiko' );
								}
								?></span>
								<?php if ( $is_coupon && ! empty( $row['last_day'] ) ) : ?>
									<span class="hb-unlock-lastday"><?php
									/* translators: %s: kuponun son geçerli günü (gün.ay) */
									echo esc_html( sprintf( __( 'Last day: %s', 'hupiko' ), wp_date( 'd.m', (int) $row['last_day'] ) ) );
									?></span>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<button type="button" class="hb-unlocks-nav prev" aria-label="<?php echo esc_attr__( 'Previous rewards', 'hupiko' ); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
				<button type="button" class="hb-unlocks-nav next" aria-label="<?php echo esc_attr__( 'More rewards', 'hupiko' ); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
			</div>
		</div>
		<?php
	}

	public static function cart_rewards_assets() {
		if ( ! function_exists( 'is_cart' ) || ! is_cart() || ! self::cart_rewards_active() ) {
			return;
		}
		Hupiko_Bundles::enqueue_styles();

		self::enqueue_rewards_js();
		wp_register_script( 'hupiko-cart-rewards', false, array( 'jquery', 'hupiko-rewards' ), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-cart-rewards' );
		wp_add_inline_script( 'hupiko-cart-rewards', self::cart_rewards_js() );
	}

	private static function cart_placement() {
		$v = (string) get_option( 'hupiko_bundles_unlocks_cart_placement', 'auto' );
		return in_array( $v, array( 'auto', 'shortcode', 'off' ), true ) ? $v : 'auto';
	}

	private static function cart_rewards_active() {
		if ( 'off' === self::cart_placement() ) {
			return false;
		}
		$on_unlocks = hupiko_on( 'hupiko_bundles_unlocks_enabled' ) && self::unlocks();
		$on_coupons = class_exists( 'Hupiko_Coupons' ) && Hupiko_Coupons::auto_active();
		return $on_unlocks || $on_coupons;
	}

	public static function render_cart_rewards() {

		if ( 'auto' !== self::cart_placement() || self::$cart_rewards_shortcode || self::$cart_rewards_hooked ) {
			return;
		}
		self::$cart_rewards_hooked = true;
		echo self::cart_rewards_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_unlocks_bar her parçayı kendisi kaçırır.
	}

	private static $cart_rewards_shortcode = false;
	private static $cart_rewards_hooked    = false;

	private static function cart_rewards_html() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! self::cart_rewards_active() ) {
			return '';
		}
		Hupiko_Bundles::enqueue_styles();
		ob_start();
		echo '<div class="hupiko-rewards-wrap">';
		self::print_cart_rewards_inner();
		echo '</div>';
		return (string) ob_get_clean();
	}

	private static function print_cart_rewards_inner() {
		if ( WC()->cart->is_empty() ) {
			return;
		}
		ob_start();
		self::render_unlocks_bar( true, 'cart' );
		$bar = ob_get_clean();
		if ( '' === trim( $bar ) ) {
			return;
		}
		echo '<div class="hupiko-bundles is-ready hupiko-bundles-unlocks-only hupiko-rewards">';
		echo $bar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_unlocks_bar her parçayı kendisi kaçırır.
		echo '</div>';
	}

	public static function cart_rewards_endpoint() {
		if ( ! WC()->cart ) {
			wp_die();
		}
		echo '<div class="hupiko-rewards-wrap">';
		self::print_cart_rewards_inner();
		echo '</div>';
		wp_die();
	}

	private static function cart_rewards_js() {
		$inline_vars = array(
			'__HUPIKO_JS_0__' => wp_json_encode( WC_AJAX::get_endpoint( 'hupiko_cart_rewards' ) ),
		);
		$inline_js = <<<'HUPIKOJS'
		( function () {
			if ( window.hupikoRewardsBound || ! window.jQuery ) { return; }
			window.hupikoRewardsBound = true;
			var url = __HUPIKO_JS_0__;
			var busy = false, again = false, timer = null;
			function refresh() {
				if ( busy ) { again = true; return; }
				busy = true;
				window.jQuery.get( url, function ( html ) {
					var doc = document.implementation.createHTMLDocument( '' );
					doc.documentElement.innerHTML = html;
					var fresh = doc.querySelector( '.hupiko-rewards-wrap' );
					var cur   = document.querySelector( '.hupiko-rewards-wrap' );
					if ( cur && fresh ) {
						var node = document.importNode( fresh, true );
						cur.replaceWith( node );
						if ( window.hupikoRewardsStrip ) { window.hupikoRewardsStrip( node ); }
					}
				} ).always( function () {
					busy = false;
					if ( again ) { again = false; refresh(); }
				} );
			}
			window.jQuery( document.body ).on( 'updated_cart_totals updated_wc_div', function () {
				clearTimeout( timer );
				timer = setTimeout( refresh, 60 );
			} );
		} )();
HUPIKOJS;
		return (string) strtr( $inline_js, $inline_vars );
	}

	public static function settings_sections() {
		return array(
			'unlocks' => __( 'Gift Achievements', 'hupiko' ),
		);
	}

	public static function admin_rows() {
		$raw = get_option( 'hupiko_bundles_unlocks', array() );
		$raw = is_array( $raw ) ? array_values( $raw ) : array();
		$out = array();
		foreach ( $raw as $row ) {
			$row  = (array) $row;
			$type = (string) ( $row['type'] ?? '' );
			if ( ! in_array( $type, self::TYPES, true ) ) {
				continue;
			}
			$out[] = array(
				'amount'  => (float) ( $row['amount'] ?? 0 ),
				'type'    => $type,
				'product' => absint( $row['product'] ?? 0 ),
				'label'   => (string) ( $row['label'] ?? '' ),

				'enabled' => ! array_key_exists( 'enabled', $row ) || ! empty( $row['enabled'] ),
				'raw'     => $row,
			);
		}

		usort( $out, function ( $a, $b ) {
			return $a['amount'] <=> $b['amount'];
		} );
		return $out;
	}

	public static function reward_text( $type, $product_id ) {
		if ( 'shipping' === $type ) {
			return __( 'Free shipping', 'hupiko' );
		}
		$gp = $product_id ? wc_get_product( $product_id ) : null;
		/* translators: %s: hediye ürün adı */
		return $gp ? sprintf( __( 'Gift: %s', 'hupiko' ), $gp->get_name() ) : __( 'Free gift', 'hupiko' );
	}

	public static function row_problem( $row ) {
		if ( (float) $row['amount'] <= 0 ) {
			return __( 'No cart amount is set, so this level never opens.', 'hupiko' );
		}
		if ( 'gift' === $row['type'] && ( ! $row['product'] || ! wc_get_product( $row['product'] ) ) ) {
			return __( 'No gift product is picked, so this level adds no gift.', 'hupiko' );
		}
		if ( 'gift' === $row['type'] ) {
			$gift = wc_get_product( $row['product'] );
			if ( $gift->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
				return __( 'The gift is a product with options; pick one specific variation instead, otherwise no gift is added.', 'hupiko' );
			}
			if ( ! $gift->is_in_stock() ) {
				return __( 'The gift product is out of stock, so no gift is added until it is back in stock.', 'hupiko' );
			}
		}
		return '';
	}

	public static function row_status( $row, $enabled = null ) {
		if ( '' !== self::row_problem( $row ) ) {
			return 'incomplete';
		}
		$enabled = null === $enabled ? $row['enabled'] : $enabled;
		return ( $enabled && hupiko_on( 'hupiko_bundles_unlocks_enabled' ) ) ? 'active' : 'inactive';
	}

	public static function hub_rows() {
		$rows = array();
		foreach ( self::admin_rows() as $i => $row ) {
			$reward = self::reward_text( $row['type'], $row['product'] );
			$price  = hupiko_money( $row['amount'] );
			$rows[] = array(
				'index'  => (int) $i,
				'amount' => (float) $row['amount'],
				'kind'   => $row['type'],
				'name'   => '' !== trim( $row['label'] ) ? trim( $row['label'] ) : $reward,
				'scope'  => __( 'Whole cart', 'hupiko' ),
				/* translators: 1: eşik tutarı, 2: ödül adı */
				'offer'  => $row['amount'] > 0 ? sprintf( __( '%1$s and above: %2$s', 'hupiko' ), $price, $reward ) : $reward,
				'status' => self::row_status( $row ),
				'warn'   => self::row_problem( $row ),
			);
		}
		return $rows;
	}

	public static function settings_fields() {
		if ( 'unlocks' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		return array_merge( array(
			array(
				'title' => __( 'Gift Achievements', 'hupiko' ),
				'type'  => 'title',

				'desc'  => Hupiko_Settings::flow_notice()
					. __( 'When to use this: to give a gift when the cart total passes a threshold.', 'hupiko' ) . ' '
					. __( 'When the cart reaches a level\'s amount, the customer gets its reward: a gift product or free shipping. Progress cards show on product pages.', 'hupiko' )
					. ' ' . Hupiko_Discounts_Hub::see_also( 'unlocks' ),
				'id'    => 'hupiko_bundles_unlocks_section',
				'hupiko_preview' => 'gift-unlocks.webp',
			),
			array(

				'title'    => __( 'Gift achievements', 'hupiko' ),
				'desc'     => __( 'Turn on cart gifts', 'hupiko' ),
				'desc_tip' => __( 'When off, no level works: no gift is added, shipping is not made free and no cards are shown.', 'hupiko' ),
				'id'       => 'hupiko_bundles_unlocks_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Achievement levels', 'hupiko' ),
				'desc'              => __( 'Each panel is one level, listed by amount. Example: 500 TL gift product, 750 TL free shipping.', 'hupiko' ),

				'id'                => 'hupiko_bundles_unlocks',
				'type'              => 'hupiko_unlocks_accordion',

				'hupiko_search'     => array(
					array( __( 'Combining', 'hupiko' ), 'hupiko_bundles_unlocks_section-description' ),
				),

				'default'           => array(),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_bundles_unlocks_enabled' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_bundles_unlocks_section',
			),
		) );
	}

	public static function display_fields() {
		return array(
			array(
				'title' => __( 'Cart Rewards', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'How the cart rewards bar (cart gifts and automatic coupons together) is shown on product pages and the cart page.', 'hupiko' ),
				'id'    => 'hupiko_bundles_unlocks_display_section',
				'hupiko_preview' => 'cart-rewards.webp',
			),
			array(

				'title'       => __( 'Product page placement', 'hupiko' ),
				'desc'        => __( 'With "Manual", the bar only appears where you add the [hupiko-giftachievements] shortcode.', 'hupiko' ),
				'id'          => 'hupiko_bundles_unlocks_placement',
				'type'        => 'select',
				'default'     => 'auto',
				'options'     => array(
					'auto'      => __( 'Automatic (on all product pages)', 'hupiko' ),

					'shortcode' => __( 'Manual (shortcode)', 'hupiko' ),
				),
			),
			array(

				'title'   => __( 'Cart page placement', 'hupiko' ),
				'desc'    => __( 'Automatic shows the cards above the cart table. If your cart page is built with a page builder, choose "Manual" and add the [hupiko-giftachievements] shortcode to that layout.', 'hupiko' ),
				'id'      => 'hupiko_bundles_unlocks_cart_placement',
				'type'    => 'select',
				'default' => 'auto',
				'options' => array(
					'auto'      => __( 'Automatic (above the cart table)', 'hupiko' ),
					'shortcode' => __( 'Manual (shortcode)', 'hupiko' ),
					'off'       => __( 'Do not show on the cart page', 'hupiko' ),
				),
			),
			array(
				'title'       => __( 'Progress bar', 'hupiko' ),
				'desc'        => __( 'Show a progress bar above the reward cards on product pages', 'hupiko' ),
				'desc_tip'    => __( 'A bar showing the amount left to the next reward, filling as the cart grows.', 'hupiko' ),
				'hupiko_more' => __( 'It names the next reward with the exact amount left ("120 TL more for Free Shipping"), fills as the cart grows, moves to the next level once one is unlocked and updates without a page reload. Automatic coupons with a minimum cart total appear on the same bar.', 'hupiko' ),
				'id'          => 'hupiko_bundles_unlocks_progress',
				'type'        => 'checkbox',
				'default'     => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_bundles_unlocks_display_section',
			),
		);
	}

	public static function render_unlocks_field( $value ) {

		$rows = self::admin_rows();
		$raw  = array();
		foreach ( $rows as $row ) {
			$raw[] = $row['raw'];
		}

		$requires = '';
		if ( ! empty( $value['custom_attributes']['data-hupiko-requires'] ) ) {
			$requires = ' data-hupiko-requires="' . esc_attr( $value['custom_attributes']['data-hupiko-requires'] ) . '"';
		}

		$field_id  = $value['id'];
		$panels    = array();
		$master_on = hupiko_on( 'hupiko_bundles_unlocks_enabled' );
		foreach ( $rows as $i => $row ) {
			$amount = $row['amount'];
			$label  = $row['label'];
			$reward = self::reward_text( $row['type'], $row['product'] );
			$price  = hupiko_money( $amount );

			if ( '' !== $label ) {
				$title = $label;
			} elseif ( $amount > 0 ) {
				$title = $reward;
			} else {
				$title = sprintf( /* translators: %d: eşik sırası */ __( 'Level %d', 'hupiko' ), (int) $i + 1 );
			}

			if ( $amount <= 0 ) {
				$offer = '';
			} elseif ( '' !== $label ) {
				/* translators: 1: eşik tutarı, 2: ödül adı */
				$offer = sprintf( __( '%1$s and above: %2$s', 'hupiko' ), $price, $reward );
			} else {
				/* translators: %s: eşik tutarı */
				$offer = sprintf( __( '%s and above', 'hupiko' ), $price );
			}

			$problem  = self::row_problem( $row );
			$panels[] = array(
				'title'       => $title,

				'status'      => self::row_status( $row ),
				'status_on'   => self::row_status( $row, true ),
				'status_off'  => '' !== $problem ? 'incomplete' : 'inactive',
				'status_note' => $problem,
				'offer'       => $offer,
				'enabled'     => $row['enabled'],
			);
		}

		Hupiko_Rule_Accordion::render_simple_field( array(
			'field_id'     => $field_id,
			'anchor'       => 'unlock',
			'title'        => $value['title'],
			'desc'         => $value['desc'] ?? '',
			'max'          => Hupiko_Bundles::MAX_UNLOCKS,
			'delete_label' => __( 'Delete level', 'hupiko' ),
			'new_title'    => __( '+ New level', 'hupiko' ),
			'new_note'     => __( 'Set a cart amount, pick a reward and name the level, then save. Empty panels are not saved.', 'hupiko' ),
			'rows'         => $panels,
			'body'         => function ( $i, $is_new, $name ) use ( $raw, $requires ) {
				$row        = $is_new ? array() : (array) ( $raw[ $i ] ?? array() );
				$type       = ( isset( $row['type'] ) && in_array( $row['type'], self::TYPES, true ) ) ? $row['type'] : 'gift';
				$amount     = ( isset( $row['amount'] ) && (float) $row['amount'] > 0 ) ? wc_format_localized_decimal( $row['amount'] ) : '';
				$product_id = absint( $row['product'] ?? 0 );
				$product    = $product_id ? wc_get_product( $product_id ) : false;
				$label      = (string) ( $row['label'] ?? '' );
				$type_ctrl  = 'hupiko-unlock-type-' . (int) $i;

				$show = static function ( $types ) use ( $type ) {
					echo ' data-unlock-show="' . esc_attr( $types ) . '"' . ( in_array( $type, explode( ' ', $types ), true ) ? '' : ' hidden' );
				};
				?>
				<div class="hupiko-rule-nums">
					<?php Hupiko_Rule_Accordion::field_open( __( 'Cart amount (TL)', 'hupiko' ) ); ?>
						<input type="number" min="0" step="0.01" placeholder="0"<?php Hupiko_Bundles::echo_attrs( $requires ); ?>
							name="<?php echo esc_attr( $name ); ?>[amount]" value="<?php echo esc_attr( $amount ); ?>" style="width:140px;">
					<?php Hupiko_Rule_Accordion::field_close(); ?>

					<?php Hupiko_Rule_Accordion::field_open( __( 'Reward', 'hupiko' ) ); ?>
						<select class="hupiko-unlock-type" id="<?php echo esc_attr( $type_ctrl ); ?>" name="<?php echo esc_attr( $name ); ?>[type]"<?php Hupiko_Bundles::echo_attrs( $requires ); ?>>
							<option value="gift" <?php selected( $type, 'gift' ); ?>><?php echo esc_html__( 'Free gift', 'hupiko' ); ?></option>
							<option value="shipping" <?php selected( $type, 'shipping' ); ?>><?php echo esc_html__( 'Free shipping', 'hupiko' ); ?></option>
						</select>
						<?php  ?>
						<p class="description"<?php $show( 'gift' ); ?>><?php echo esc_html__( 'The gift product is added to the cart free of charge and removed again if the cart drops below the amount. Its value is shared out over the paid items, so no order line is 0 and the customer pays the same total.', 'hupiko' ); ?></p>
						<p class="description"<?php $show( 'shipping' ); ?>><?php echo esc_html__( 'Shipping becomes free at checkout once the amount is reached.', 'hupiko' ); ?></p>
					<?php Hupiko_Rule_Accordion::field_close(); ?>
				</div>

				<?php  ?>
				<div class="hupiko-unlock-show-wrap"<?php $show( 'gift' ); ?>>
				<?php Hupiko_Rule_Accordion::field_open( __( 'Gift product', 'hupiko' ) ); ?>
					<select class="wc-product-search" name="<?php echo esc_attr( $name ); ?>[product]"
						style="width:100%;max-width:480px;" data-placeholder="<?php echo esc_attr__( 'Search for a product…', 'hupiko' ); ?>"
						data-action="woocommerce_json_search_products" data-allow_clear="true">
						<?php if ( $product ) : ?>
							<option value="<?php echo (int) $product_id; ?>" selected><?php echo esc_html( $product->get_formatted_name() ); ?></option>
						<?php endif; ?>
					</select>
				<?php Hupiko_Rule_Accordion::field_close(); ?>
				</div>

				<?php Hupiko_Rule_Accordion::field_open( __( 'Card text', 'hupiko' ) ); ?>
					<input type="text"<?php Hupiko_Bundles::echo_attrs( $requires ); ?>
						name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $label ); ?>"
						style="min-width:300px;" placeholder="<?php echo esc_attr__( 'Free Gift', 'hupiko' ); ?>">
				<?php Hupiko_Rule_Accordion::field_close( __( 'Shown on the card and used as the panel name. Leave empty to use the reward name.', 'hupiko' ) ); ?>

				<?php  ?>
				<div class="hupiko-rule-combine">
					<span class="hupiko-rule-label hupiko-rule-combine-title"><?php echo esc_html__( 'Combining', 'hupiko' ); ?></span>
					<?php Hupiko_Rule_Accordion::field_open( __( 'With coupons', 'hupiko' ) ); ?>
						<p class="hupiko-rule-combine-text"><?php echo esc_html__( 'Checked after coupon discounts, except the automatic coupons: a 1,100 TL cart with a 200 TL code entered by the customer counts as 900 TL, so a 1,000 TL level stays closed.', 'hupiko' ); ?></p>
					<?php Hupiko_Rule_Accordion::field_close(); ?>
					<?php Hupiko_Rule_Accordion::field_open( __( 'With campaigns', 'hupiko' ) ); ?>
						<p class="hupiko-rule-combine-text"><?php echo esc_html__( 'Counted with campaign and Buy More Pay Less prices, not list prices.', 'hupiko' ); ?></p>
					<?php Hupiko_Rule_Accordion::field_close(); ?>
					<div class="hupiko-unlock-show-wrap"<?php $show( 'shipping' ); ?>>
					<?php Hupiko_Rule_Accordion::field_open( __( 'With shipping methods', 'hupiko' ) ); ?>
						<p class="hupiko-rule-combine-text"><?php echo esc_html__( 'Paid shipping methods drop to 0, their tax too; store pickup is not affected. Separate from the WooCommerce free shipping threshold.'
, 'hupiko' ); ?></p>
					<?php Hupiko_Rule_Accordion::field_close(); ?>
					</div>
					<?php echo wp_kses_post( Hupiko_Discounts_Hub::payment_combine_note() ); ?>
				</div>
				<?php self::print_type_script(); ?>
				<?php
			},
		) );
	}

	private static function print_type_script() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$inline_js = <<<'HUPIKOJS'
		jQuery( function ( $ ) {
			$( document ).on( 'change', '.hupiko-rules-flat select.hupiko-unlock-type', function () {
				var v = this.value;
				$( this ).closest( '.hupiko-rule-body' ).find( '[data-unlock-show]' ).each( function () {
					this.hidden = ( ' ' + this.getAttribute( 'data-unlock-show' ) + ' ' ).indexOf( ' ' + v + ' ' ) < 0;
				} );
				$( this ).closest( '.hupiko-rule-body' ).find( '.select2-container' ).each( function () {
					if ( parseInt( this.style.width, 10 ) < 40 ) { this.style.width = '100%'; }
				} );

			} );
		} );
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	public static function ajax_unlocks() {
		$steps = self::ladder_steps( true );
		$flags = array();
		foreach ( $steps as $step ) {
			$flags[ $step['key'] ] = (bool) $step['unlocked'];
		}
		wp_send_json_success( array(
			'unlocks'  => (object) $flags,

			'progress' => self::progress_info( $steps ),
		) );
	}
}
