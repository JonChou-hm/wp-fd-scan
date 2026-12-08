<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Discounts_Hub {

	const STATS_KEY = 'hupiko_discounts_hub_stats';

	public static function init() {
		if ( is_admin() ) {
			add_action( 'woocommerce_admin_field_hupiko_discounts_list', array( __CLASS__, 'render_list_field' ) );
			add_action( 'woocommerce_admin_field_hupiko_discounts_combine', array( __CLASS__, 'render_combine_field' ) );
		}
	}

	public static function settings_sections() {
		return array(
			'overview' => __( 'Overview', 'hupiko' ),
		);
	}

	public static function settings_fields() {
		if ( 'overview' !== Hupiko_Settings::current_section() ) {
			return array();
		}
		$fields = array(
			array(
				'title' => '',
				'type'  => 'title',
				'desc'  => '',
				'id'    => 'hupiko_discounts_overview',
			),
			array(
				'type' => 'hupiko_discounts_list',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_discounts_overview',
			),
		);
		if ( class_exists( 'Hupiko_Bundles' ) ) {
			$fields[] = array(
				'title' => __( 'Shared Settings', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Settings that apply to more than one discount type.', 'hupiko' ),
				'id'    => 'hupiko_discounts_shared',
			);
			$fields[] = Hupiko_Bundles::exclude_tags_field();
			$fields[] = Hupiko_Bundles::price_rounding_field();
			$fields[] = array(
				'type' => 'sectionend',
				'id'   => 'hupiko_discounts_shared',
			);
		}

		if ( class_exists( 'Hupiko_Gift_Unlocks' ) ) {
			$fields = array_merge( $fields, Hupiko_Gift_Unlocks::display_fields() );
		}
		$fields[] = array(
			'title' => '',
			'type'  => 'title',
			'desc'  => '',
			'id'    => 'hupiko_discounts_combine',
		);
		$fields[] = array(
			'type' => 'hupiko_discounts_combine',
		);
		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'hupiko_discounts_combine',
		);
		return $fields;
	}

	public static function section_link( $section, $target = '' ) {
		$url = add_query_arg( 'section', $section, Hupiko_Settings::tab_url( 'discounts' ) );
		return '' !== $target ? $url . '#' . $target : $url;
	}

	public static function see_also( $current ) {
		$all   = array(
			'general'      => __( 'Campaigns', 'hupiko' ),
			'offers'       => __( 'Buy More Pay Less', 'hupiko' ),
			'unlocks'      => __( 'Gift Achievements', 'hupiko' ),
			'coupons_auto' => __( 'Automatic Coupons', 'hupiko' ),
		);
		$links = array();
		foreach ( $all as $section => $label ) {
			if ( $section !== $current ) {
				$links[] = '<a href="' . esc_url( self::section_link( $section ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		$links = array_pad( array_slice( $links, 0, 3 ), 3, '' );
		/* translators: %1$s, %2$s, %3$s: links to the other discount mechanics. */
		return sprintf( __( 'See also the other discount mechanics: %1$s, %2$s and %3$s.', 'hupiko' ), $links[0], $links[1], $links[2] );
	}

	public static function combine_link( $section, $target, $label, $tab = 'discounts' ) {
		$url = 'discounts' === $tab
			? self::section_link( $section, $target )
			: add_query_arg( 'section', $section, Hupiko_Settings::tab_url( $tab ) ) . '#' . $target;
		return ' <a href="' . esc_url( $url ) . '" data-hupiko-target="' . esc_attr( $target ) . '">' . esc_html( $label ) . '</a>';
	}

	public static function payment_combine_note() {
		return '<p class="description hupiko-rule-combine-foot">'
			. esc_html__( 'A payment method discount or fee comes last, on the total including shipping.', 'hupiko' )
			. self::combine_link( 'fees', 'hupiko_checkout_payment_fees', __( 'Payment method fees and discounts', 'hupiko' ), 'checkout' )
			. '</p>';
	}

	public static function rows() {
		$stats = self::stats();
		$rows  = array();

		if ( class_exists( 'Hupiko_Campaigns' ) ) {
			foreach ( Hupiko_Campaigns::hub_rows() as $r ) {
				$target = Hupiko_Rule_Accordion::anchor_id( 'campaign', $r['id'] );
				$rows[] = $r + array(
					'kind'   => 'campaign',
					'type'   => __( 'Campaign', 'hupiko' ),
					'target' => $target,
					'url'    => self::section_link( 'general', $target ),
					'stats'  => $stats['campaign'][ (string) $r['id'] ] ?? array( 'orders' => 0, 'revenue' => 0.0, 'discount' => 0.0 ),
				);
			}
		}
		if ( class_exists( 'Hupiko_Bundles' ) ) {
			foreach ( Hupiko_Bundles::hub_rows() as $r ) {
				$target = Hupiko_Rule_Accordion::anchor_id( 'bundle', $r['id'] );
				$rows[] = $r + array(
					'kind'   => 'bundle',
					'type'   => __( 'Buy More Pay Less', 'hupiko' ),
					'target' => $target,
					'url'    => self::section_link( 'offers', $target ),

					'stats'  => $stats['bundle'][ (string) $r['id'] ] ?? array( 'orders' => 0, 'discount' => 0.0 ),
				);
			}
		}
		if ( class_exists( 'Hupiko_Gift_Unlocks' ) ) {
			foreach ( Hupiko_Gift_Unlocks::hub_rows() as $r ) {
				$target = Hupiko_Rule_Accordion::anchor_id( 'unlock', $r['index'] );
				$key    = self::amount_key( $r['amount'] );
				$s      = array( 'orders' => (int) ( $stats[ 'shipping' === $r['kind'] ? 'unlock_ship' : 'unlock_gift' ][ $key ] ?? 0 ) );
				$rows[] = array_merge( $r, array(
					'reward' => $r['kind'],
					'kind'   => 'unlock',
					'type'   => __( 'Cart Gift', 'hupiko' ),
					'target' => $target,
					'url'    => self::section_link( 'unlocks', $target ),
					'stats'  => $s,
				) );
			}
		}
		if ( class_exists( 'Hupiko_Coupons' ) ) {
			foreach ( Hupiko_Coupons::hub_rows() as $r ) {
				$code   = strtolower( (string) $r['code'] );
				$rows[] = $r + array(
					'kind'   => 'coupon',
					'type'   => __( 'Automatic coupon', 'hupiko' ),
					'target' => 'hupiko_coupons_auto_code',
					'url'    => self::section_link( 'coupons_auto', 'hupiko_coupons_auto_code' ),
					'stats'  => '' === $code ? null : ( $stats['coupon'][ $code ] ?? array( 'orders' => 0, 'discount' => 0.0 ) ),
				);
			}
		}
		if ( class_exists( 'Hupiko_Checkout' ) ) {
			foreach ( Hupiko_Checkout::payment_hub_rows() as $r ) {
				$s = array( 'orders' => 0, 'amount' => 0.0 );
				foreach ( $r['labels'] as $label ) {
					if ( isset( $stats['fee'][ $label ] ) ) {
						$s['orders'] += (int) $stats['fee'][ $label ]['orders'];
						$s['amount'] += (float) $stats['fee'][ $label ]['amount'];
					}
				}
				unset( $r['labels'] );
				$rows[] = $r + array(
					'type'   => 'discount' === $r['fee_kind'] ? __( 'Payment method discount', 'hupiko' ) : __( 'Payment method surcharge', 'hupiko' ),
					'target' => 'hupiko_checkout_payment_fees',
					'url'    => add_query_arg( 'section', 'fees', Hupiko_Settings::tab_url( 'checkout' ) ) . '#hupiko_checkout_payment_fees',
					'stats'  => $s,
				);
			}
		}
		return $rows;
	}

	public static function new_targets() {
		return array(
			array( __( 'Percentage discount (campaign)', 'hupiko' ), self::section_link( 'general', Hupiko_Rule_Accordion::anchor_id( 'campaign', 'new' ) ), Hupiko_Rule_Accordion::anchor_id( 'campaign', 'new' ) ),
			array( __( 'Buy More Pay Less', 'hupiko' ), self::section_link( 'offers', Hupiko_Rule_Accordion::anchor_id( 'bundle', 'new' ) ), Hupiko_Rule_Accordion::anchor_id( 'bundle', 'new' ) ),
			array( __( 'Cart gift', 'hupiko' ), self::section_link( 'unlocks', Hupiko_Rule_Accordion::anchor_id( 'unlock', 'new' ) ), Hupiko_Rule_Accordion::anchor_id( 'unlock', 'new' ) ),
			array( __( 'Automatic coupon', 'hupiko' ), self::section_link( 'coupons_auto', 'hupiko_coupons_auto_code' ), 'hupiko_coupons_auto_code' ),
			array( __( 'Generate coupons in bulk', 'hupiko' ), self::section_link( 'coupons_bulk', 'hupiko-bulk-form' ), 'hupiko-bulk-form' ),
			array( __( 'Payment method fee/discount', 'hupiko' ), add_query_arg( 'section', 'fees', Hupiko_Settings::tab_url( 'checkout' ) ) . '#hupiko_checkout_payment_fees', 'hupiko_checkout_payment_fees' ),
			array( __( 'Free shipping threshold', 'hupiko' ), admin_url( 'admin.php?page=wc-settings&tab=shipping' ), '' ),
		);
	}

	private static function amount_key( $amount ) {
		return wc_format_decimal( (float) $amount, 2 );
	}

	private static function money( $amount ) {
		return hupiko_money( $amount );
	}

	public static function stats() {
		$cached = get_transient( self::STATS_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$hpos  = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$oj    = $hpos
			? "JOIN {$wpdb->prefix}wc_orders o ON o.id = oi.order_id AND o.type = 'shop_order' AND o.status IN ('wc-processing','wc-completed','wc-on-hold') AND o.date_created_gmt >= %s"
			: "JOIN {$wpdb->posts} o ON o.ID = oi.order_id AND o.post_type = 'shop_order' AND o.post_status IN ('wc-processing','wc-completed','wc-on-hold') AND o.post_date_gmt >= %s";
		$oi    = "{$wpdb->prefix}woocommerce_order_items oi";
		$im    = "{$wpdb->prefix}woocommerce_order_itemmeta";
		$meta  = function ( $alias, $key, $left = false ) use ( $im ) {
			return ( $left ? 'LEFT JOIN' : 'JOIN' ) . " {$im} {$alias} ON {$alias}.order_item_id = oi.order_item_id AND {$alias}.meta_key = '" . esc_sql( $key ) . "'";
		};
		$out = array(
			'campaign'    => array(),
			'bundle'      => array(),
			'packs'       => array( 'orders' => 0, 'discount' => null, 'untracked' => 0 ),
			'unlock_gift' => array(),
			'unlock_ship' => array(),
			'coupon'      => array(),
			'fee'         => array(),
		);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names from $wpdb, JOIN fragments built from constant meta keys (esc_sql), all values via prepare().
		$cmp_joins = $meta( 'mrule', '_hupiko_campaign_rule' ) . ' '
			. $meta( 'mqty', '_qty' ) . ' '
			. $meta( 'mtotal', '_line_total' ) . ' '
			. $meta( 'mtax', '_line_tax', true ) . ' '
			. $meta( 'mcat', '_hupiko_line_catalog_price', true ) . ' '
			. $meta( 'mcmp', '_hupiko_line_campaign_price', true );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT mrule.meta_value AS rule_id, COUNT(DISTINCT oi.order_id) AS orders,
				COALESCE(SUM(mtotal.meta_value + 0), 0) + COALESCE(SUM(mtax.meta_value + 0), 0) AS revenue,
				SUM(CASE WHEN mcat.meta_value IS NULL OR mcmp.meta_value IS NULL THEN 1 ELSE 0 END) AS missing,
				COALESCE(SUM((mcat.meta_value - mcmp.meta_value) * mqty.meta_value), 0) AS discount
			FROM {$oi} {$cmp_joins}
			{$oj}
			GROUP BY mrule.meta_value",
			$since
		) );
		foreach ( (array) $rows as $r ) {
			$out['campaign'][ (string) absint( $r->rule_id ) ] = array(
				'orders'   => (int) $r->orders,
				'revenue'  => round( (float) $r->revenue, 2 ),
				'discount' => (int) $r->missing > 0 ? null : round( (float) $r->discount, 2 ),
			);
		}

		$gross_ok  = ! wc_tax_enabled() || wc_prices_include_tax();
		$pack_cols = "COUNT(DISTINCT oi.order_id) AS orders,
				SUM(CASE WHEN mbase.meta_value IS NULL OR munit.meta_value IS NULL THEN 1 ELSE 0 END) AS missing,
				COALESCE(SUM((mbase.meta_value - munit.meta_value) * mqty.meta_value), 0) AS discount";
		$pack_joins = $meta( 'mrole', '_hupiko_bundle_role' ) . ' '
			. $meta( 'mqty', '_qty' ) . ' '
			. $meta( 'mtier', '_hupiko_bundle_tier', true ) . ' '
			. $meta( 'mbase', '_hupiko_bundle_base_price', true ) . ' '
			. $meta( 'munit', '_hupiko_bundle_unit_price', true ) . ' '
			. $meta( 'mbrule', '_hupiko_bundle_rule', true );
		$pack_from  = "FROM {$oi} {$pack_joins}
			{$oj}
			WHERE mrole.meta_value = 'item' AND (mtier.meta_value + 0) > 1";
		$pack_amount = function ( $r ) use ( $gross_ok ) {
			return ( (int) $r->missing > 0 || ! $gross_ok ) ? null : round( (float) $r->discount, 2 );
		};
		$pack = $wpdb->get_row( $wpdb->prepare(
			"SELECT {$pack_cols},
				COUNT(DISTINCT CASE WHEN mbrule.meta_value IS NULL THEN oi.order_id END) AS untracked
			{$pack_from}",
			$since
		) );
		if ( $pack ) {
			$out['packs']['orders']    = (int) $pack->orders;
			$out['packs']['discount']  = $pack_amount( $pack );
			$out['packs']['untracked'] = (int) $pack->untracked;
		}
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT mbrule.meta_value AS rule_id, {$pack_cols}
			{$pack_from} AND mbrule.meta_value IS NOT NULL
			GROUP BY mbrule.meta_value",
			$since
		) );
		foreach ( (array) $rows as $r ) {
			$out['bundle'][ (string) absint( $r->rule_id ) ] = array(
				'orders'   => (int) $r->orders,
				'discount' => $pack_amount( $r ),
			);
		}

		foreach ( array(
			'unlock_gift' => array( 'line_item', '_hupiko_bundle_unlock' ),
			'unlock_ship' => array( 'shipping', '_hupiko_unlock_shipping' ),
		) as $bucket => $def ) {
			$mu_join = $meta( 'mu', $def[1] );
			$rows    = $wpdb->get_results( $wpdb->prepare(
				"SELECT mu.meta_value AS amount, COUNT(DISTINCT oi.order_id) AS orders
				FROM {$oi} {$mu_join}
				{$oj}
				WHERE oi.order_item_type = %s
				GROUP BY mu.meta_value",
				$since,
				$def[0]
			) );
			foreach ( (array) $rows as $r ) {
				$key                    = self::amount_key( $r->amount );
				$out[ $bucket ][ $key ] = (int) ( $out[ $bucket ][ $key ] ?? 0 ) + (int) $r->orders;
			}
		}

		$cpn_joins = $meta( 'md', 'discount_amount', true ) . ' ' . $meta( 'mdt', 'discount_amount_tax', true );
		$rows      = $wpdb->get_results( $wpdb->prepare(
			"SELECT LOWER(oi.order_item_name) AS code, COUNT(DISTINCT oi.order_id) AS orders,
				COALESCE(SUM(md.meta_value + 0), 0) + COALESCE(SUM(mdt.meta_value + 0), 0) AS discount
			FROM {$oi} {$cpn_joins}
			{$oj}
			WHERE oi.order_item_type = 'coupon'
			GROUP BY LOWER(oi.order_item_name)",
			$since
		) );
		foreach ( (array) $rows as $r ) {
			$out['coupon'][ (string) $r->code ] = array( 'orders' => (int) $r->orders, 'discount' => round( (float) $r->discount, 2 ) );
		}

		$fee_joins = $meta( 'mt', '_line_total', true ) . ' ' . $meta( 'mtx', '_line_tax', true );
		$rows      = $wpdb->get_results( $wpdb->prepare(
			"SELECT oi.order_item_name AS name, COUNT(DISTINCT oi.order_id) AS orders,
				COALESCE(SUM(mt.meta_value + 0), 0) + COALESCE(SUM(mtx.meta_value + 0), 0) AS amount
			FROM {$oi} {$fee_joins}
			{$oj}
			WHERE oi.order_item_type = 'fee'
			GROUP BY oi.order_item_name",
			$since
		) );
		foreach ( (array) $rows as $r ) {
			$out['fee'][ (string) $r->name ] = array( 'orders' => (int) $r->orders, 'amount' => round( (float) $r->amount, 2 ) );
		}
		// phpcs:enable

		set_transient( self::STATS_KEY, $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function stats_lines( $row ) {
		$s = $row['stats'];
		if ( null === $s ) {
			return array();
		}
		/* translators: %d: sipariş sayısı */
		$lines = array( sprintf( _n( '%d order', '%d orders', (int) $s['orders'], 'hupiko' ), (int) $s['orders'] ) );
		if ( (int) $s['orders'] < 1 ) {
			return $lines;
		}
		$parts = array();
		if ( isset( $s['revenue'] ) ) {
			/* translators: %s: tutar */
			$parts[] = sprintf( __( '%s revenue', 'hupiko' ), self::money( $s['revenue'] ) );
		}
		if ( array_key_exists( 'discount', $s ) && null !== $s['discount'] ) {
			/* translators: %s: tutar */
			$parts[] = sprintf( _x( '%s discount', 'discounts hub amount', 'hupiko' ), self::money( $s['discount'] ) );
		}
		if ( isset( $s['amount'] ) ) {
			$amount  = (float) $s['amount'];
			$parts[] = $amount < 0
				/* translators: %s: formatted amount */
				? sprintf( _x( '%s discount', 'discounts hub amount', 'hupiko' ), self::money( abs( $amount ) ) )
				/* translators: %s: formatted amount */
				: sprintf( _x( '%s surcharge', 'discounts hub amount', 'hupiko' ), self::money( $amount ) );
		}
		if ( $parts ) {
			$lines[] = implode( ' · ', $parts );
		}
		return $lines;
	}

	public static function render_list_field( $value ) {
		$rows        = self::rows();
		$new_targets = self::new_targets();
		$stats       = self::stats();
		$has_bundles = false;
		foreach ( $rows as $row ) {
			if ( 'bundle' === $row['kind'] ) {
				$has_bundles = true;
				break;
			}
		}

		$packs = $stats['packs'] + array( 'untracked' => 0 );
		echo '</table>';
		?>
		<div class="hupiko-hub">
			<?php  ?>
			<?php $new_menu = function () use ( $new_targets ) { ?>
				<details class="hupiko-hub-new">
					<summary class="button button-primary"><?php echo esc_html__( '+ New discount', 'hupiko' ); ?><svg class="hupiko-hub-new-caret" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
					<ul class="hupiko-hub-menu">
						<?php
						$total = count( $new_targets );
						foreach ( $new_targets as $i => $target ) {

							echo '<li' . ( $i === $total - 2 ? ' class="hupiko-hub-menu-sep"' : '' ) . '><a href="' . esc_url( $target[1] ) . '"'
								. ( '' !== $target[2] ? ' data-hupiko-target="' . esc_attr( $target[2] ) . '"' : '' )
								. '>' . esc_html( $target[0] ) . '</a></li>';
						}
						?>
					</ul>
				</details>
			<?php }; ?>
			<div class="hupiko-hub-top">
				<p class="hupiko-hub-intro"><?php echo esc_html__( 'All your discounts in one list. Click a row to open that discount.', 'hupiko' ); ?></p>
				<?php if ( $rows ) {
					$new_menu();
				} ?>
			</div>

			<?php if ( ! $rows ) : ?>
				<?php  ?>
				<div class="hupiko-hub-empty hk-empty">
					<span class="hk-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/></svg></span>
					<p class="hk-empty-title"><?php echo esc_html__( 'No discounts yet', 'hupiko' ); ?></p>
					<p class="hk-empty-desc"><?php echo esc_html__( 'Start with a campaign, a Buy More Pay Less rule or a cart gift.', 'hupiko' ); ?></p>
					<div class="hk-empty-action"><?php $new_menu(); ?></div>
				</div>
			<?php else : ?>
				<?php
				$cols = array(
					'name'   => _x( 'Name', 'discounts hub list column', 'hupiko' ),
					'type'   => _x( 'Type', 'discounts hub list column', 'hupiko' ),
					'scope'  => __( 'Scope', 'hupiko' ),
					'offer'  => __( 'Rate / Offer', 'hupiko' ),
					'status' => __( 'Status', 'hupiko' ),
					'stats'  => __( 'Last 30 Days', 'hupiko' ),
				);
				?>
				<div class="hk-table-card">
				<table class="hk-table hupiko-hub-table">
					<thead>
						<tr>
							<?php foreach ( $cols as $ckey => $clabel ) : ?>
								<th class="hupiko-hub-col-<?php echo esc_attr( $ckey ); ?>"><?php echo esc_html( $clabel ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) :
							$lines = self::stats_lines( $row );
							$warn  = (string) ( $row['warn'] ?? '' );
							$note  = '' !== (string) ( $row['warn_short'] ?? '' ) ? (string) $row['warn_short'] : $warn;
							?>
							<tr data-href="<?php echo esc_url( $row['url'] ); ?>" class="hupiko-hub-row is-<?php echo esc_attr( $row['status'] ); ?>">
								<td class="hupiko-hub-col-name" data-label="<?php echo esc_attr( $cols['name'] ); ?>">
									<a class="hupiko-hub-name" href="<?php echo esc_url( $row['url'] ); ?>" data-hupiko-target="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
									<?php if ( '' !== $note ) : ?>
										<span class="hupiko-hub-warn<?php echo 'incomplete' === $row['status'] ? ' is-error' : ''; ?>"<?php echo $note !== $warn ? ' data-hk-tip="' . esc_attr( $warn ) . '"' : ''; ?>><span class="dashicons dashicons-warning" aria-hidden="true"></span> <?php echo esc_html( $note ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php echo esc_attr( $cols['type'] ); ?>"><?php echo esc_html( $row['type'] ); ?></td>
								<td data-label="<?php echo esc_attr( $cols['scope'] ); ?>"><?php echo esc_html( $row['scope'] ); ?></td>
								<td data-label="<?php echo esc_attr( $cols['offer'] ); ?>"><?php echo '' !== (string) $row['offer'] ? esc_html( $row['offer'] ) : '-'; ?></td>
								<td data-label="<?php echo esc_attr( $cols['status'] ); ?>"><?php echo wp_kses_post( Hupiko_Rule_Accordion::status_chip( $row['status'], $warn ) ); ?></td>
								<td class="hupiko-hub-col-stats" data-label="<?php echo esc_attr( $cols['stats'] ); ?>">
									<?php if ( ! $lines ) : ?>
										<span data-hk-tip="<?php echo esc_attr__( 'Not tracked for this discount.', 'hupiko' ); ?>">-</span>
									<?php else : ?>
										<span class="hupiko-hub-stat-main"><?php echo esc_html( $lines[0] ); ?></span>
										<?php if ( isset( $lines[1] ) ) : ?>
											<span class="hupiko-hub-stat-sub"><?php echo esc_html( $lines[1] ); ?></span>
										<?php endif; ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<p class="hupiko-hub-foot hk-footnote">
					<?php
					echo esc_html__( 'Last 30 Days: processing, completed and on-hold orders; amounts include VAT. Discount amounts come only from orders that recorded price details; older orders are counted without an amount. Refreshes every 5 minutes.', 'hupiko' );

					if ( $has_bundles && (int) $packs['untracked'] > 0 ) {
						echo ' ';
						if ( null !== $packs['discount'] ) {
							/* translators: 1: sipariş sayısı, 2: indirim tutarı */
							echo esc_html( sprintf( _n( 'Older Buy More Pay Less orders did not record their rule and are not counted in the rows; all rules together, older orders included: %1$d order, %2$s discount.', 'Older Buy More Pay Less orders did not record their rule and are not counted in the rows; all rules together, older orders included: %1$d orders, %2$s discount.', (int) $packs['orders'], 'hupiko' ), (int) $packs['orders'], self::money( $packs['discount'] ) ) );
						} else {
							/* translators: %d: sipariş sayısı */
							echo esc_html( sprintf( _n( 'Older Buy More Pay Less orders did not record their rule and are not counted in the rows; all rules together, older orders included: %d order.', 'Older Buy More Pay Less orders did not record their rule and are not counted in the rows; all rules together, older orders included: %d orders.', (int) $packs['orders'], 'hupiko' ), (int) $packs['orders'] ) );
						}
					}
					?>
				</p>
			<?php endif; ?>

			<div class="hupiko-hub-bridges">
				<div class="hupiko-hub-bridge">
					<strong><?php echo esc_html__( 'Free shipping threshold', 'hupiko' ); ?></strong>
					<?php
					printf(
						/* translators: %s: link to WooCommerce shipping settings. */
						esc_html__( 'The free shipping threshold amount itself is set in %s, not here.', 'hupiko' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'WooCommerce > Settings > Shipping', 'hupiko' ) . '</a>'
					);
					?>
				</div>
			</div>
		</div>
		<?php
		$inline_js = <<<'HUPIKOJS'
			jQuery( function ( $ ) {
				$( document ).on( 'click', '.hupiko-hub-table tbody tr[data-href]', function ( e ) {
					if ( $( e.target ).closest( 'a' ).length ) {
						return;
					}
					var link = $( this ).find( 'a.hupiko-hub-name' )[ 0 ];
					if ( link ) {
						link.click();
					}
				} );
				$( document ).on( 'click', function ( e ) {
					if ( ! $( e.target ).closest( '.hupiko-hub-new' ).length || $( e.target ).closest( '.hupiko-hub-menu a' ).length ) {
						$( '.hupiko-hub-new[open]' ).removeAttr( 'open' );
					}
				} );
			} );
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
		?>
		<?php
		echo '<table class="form-table">';
	}

	public static function render_combine_field( $value ) {
		echo '</table>';
		?>
		<details class="hupiko-hub-combine">
			<summary><?php echo esc_html__( 'How do discounts combine?', 'hupiko' ); ?></summary>
			<div class="hupiko-hub-combine-body">
				<ol>
					<?php  ?>
					<li><?php echo esc_html__( 'Campaigns (a category, tag or site-wide percentage) lower the product price; each product gets the first matching rule in the list. On products that already have a sale price, the campaign applies on top of the sale price by default. A rule set to calculate from the list price gives the lower of the two prices; a rule that excludes products on sale skips them, and the next matching rule below it applies instead.', 'hupiko' ); ?></li>
					<?php  ?>
					<li><?php echo esc_html__( 'Buy More Pay Less tiers and campaigns do not stack by default: an item gets whichever is better for the customer, the tier discount or the campaign price. If the campaign\'s "Apply to Buy More Pay Less too" box is checked, the tier is calculated on top of the campaign price.', 'hupiko' ); ?>
						<?php  ?>
						<?php echo esc_html__( 'A fixed price per unit tier never goes below the campaign price on top of it: the customer pays the fixed price or the campaign price, whichever is lower, even with that box checked.', 'hupiko' ); ?></li>
					<li><?php echo esc_html__( 'Cart gifts look at the cart subtotal (after coupon discounts except the automatic coupons, before shipping; gifts excluded); once a threshold opens it grants a gift or free shipping (the shipping charge drops to 0).', 'hupiko' ); ?></li>
					<li><?php echo esc_html__( 'Coupons apply on top of the discounted prices, campaign prices included: with a 30% campaign and a 20% coupon, a 200 TL product drops to 140 TL and then to 112 TL. Where the coupon guard is on (per rule, default under Buy More Pay Less Settings), percentage coupons skip Buy More Pay Less items.', 'hupiko' ); ?></li>
					<li><?php echo esc_html__( 'The payment method fee/discount applies last, on the complete total including VAT and shipping.', 'hupiko' ); ?></li>
				</ol>
				<p class="hupiko-hub-ship-note"><?php echo esc_html__( 'Each discount form ends with a Combining section that shows these rules for that discount.', 'hupiko' ); ?>
					<?php echo esc_html__( 'The free shipping threshold is defined in WooCommerce\'s own shipping zones.', 'hupiko' ); ?></p>

			</div>
		</details>
		<?php
		echo '<table class="form-table">';
	}
}
