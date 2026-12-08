<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Returns {

	const CPT = 'hupiko_return';

	private static $tracked_order_id = 0;

	const STATUSES = array(
		'requested' => 'Request Received',
		'awaiting'  => 'Awaiting Product Shipment',
		'received'  => 'Product Received',
		'completed' => 'Return Completed',
		'rejected'  => 'Rejected',
		'cancelled' => 'Withdrawn',
	);

	public static function init() {

		if ( is_admin() ) {
			add_action( 'woocommerce_admin_field_hupiko_returns_page_select', array( __CLASS__, 'render_page_select_field' ) );
			add_action( 'admin_post_hupiko_create_returns_page', array( __CLASS__, 'create_returns_page' ) );

			add_action( 'woocommerce_admin_field_hupiko_checkgrid', array( __CLASS__, 'render_checkgrid_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_returns_statuses', array( __CLASS__, 'sanitize_checkgrid' ), 10, 3 );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_returns_disabled_reasons', array( __CLASS__, 'sanitize_checkgrid' ), 10, 3 );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_returns_notify_users', array( __CLASS__, 'sanitize_checkgrid' ), 10, 3 );

			add_action( 'woocommerce_admin_field_hupiko_textarea_after', array( __CLASS__, 'render_textarea_after_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_returns_custom_reasons', array( __CLASS__, 'sanitize_textarea_after' ), 10, 3 );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_returns_terms', array( __CLASS__, 'sanitize_textarea_after' ), 10, 3 );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_returns_notify_emails', array( __CLASS__, 'sanitize_textarea_after' ), 10, 3 );
		}

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );

		add_action( 'init', array( __CLASS__, 'migrate_status_slugs' ), 20 );

		if ( ! hupiko_on( 'hupiko_returns_enabled' ) ) {
			return;
		}

		add_action( 'init', array( __CLASS__, 'register_cpt' ) );

		add_shortcode( 'hupiko-returnform', array( __CLASS__, 'shortcode_form' ) );

		add_action( 'template_redirect', array( __CLASS__, 'no_cache_for_form' ), 0 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );

		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'order_list_action' ), 10, 2 );

		add_action( 'woocommerce_my_account_my_orders_column_order-status', array( __CLASS__, 'orders_list_status_cell' ) );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'account_return_section' ), 30 );

		add_action( 'woocommerce_track_order', array( __CLASS__, 'mark_tracked_order' ) );
		add_action( 'template_redirect', array( __CLASS__, 'guest_return_page' ) );

		add_action( 'admin_post_hupiko_return_submit', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_nopriv_hupiko_return_submit', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_hupiko_return_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_nopriv_hupiko_return_cancel', array( __CLASS__, 'handle_cancel' ) );

		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_return_link' ), 30, 4 );

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'admin_post_hupiko_return_status', array( __CLASS__, 'handle_status_change' ) );
		add_action( 'admin_post_hupiko_return_update', array( __CLASS__, 'handle_update_details' ) );
		add_action( 'admin_post_hupiko_return_items', array( __CLASS__, 'handle_update_items' ) );

		add_action( 'hupiko_return_notify', array( __CLASS__, 'send_queued_email' ) );

		add_filter( 'woocommerce_email_enabled_customer_refunded_order', array( __CLASS__, 'filter_wc_refund_mail' ) );
		add_filter( 'woocommerce_email_enabled_customer_partially_refunded_order', array( __CLASS__, 'filter_wc_refund_mail' ) );

		add_action( 'hupiko_return_lock_gc', array( __CLASS__, 'gc_submit_lock' ) );

		add_action( 'woocommerce_product_options_advanced', array( __CLASS__, 'product_flag_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product_flag' ) );

		add_action( 'admin_post_hupiko_return_admin_create', array( __CLASS__, 'handle_admin_create' ) );

		add_action( 'admin_post_hupiko_return_bulk_apply', array( __CLASS__, 'handle_bulk_apply' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'order_metabox' ) );
	}

	public static function order_metabox() {
		$screen = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';
		add_meta_box( 'hupiko_returns_box', __( 'Return Requests (Hupiko)', 'hupiko' ), array( __CLASS__, 'render_order_metabox' ), $screen, 'side', 'default' );
	}

	public static function render_order_metabox( $post_or_order ) {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order ) {
			return;
		}
		$returns = self::get_order_returns( $order->get_id() );
		foreach ( $returns as $return ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=hupiko-returns&return_id=' . $return->ID ) ) . '">'
				/* translators: %s: return request number */
				. sprintf( esc_html__( 'Request %s', 'hupiko' ), esc_html( self::format_number( $return->ID ) ) ) . '</a> '
				. wp_kses( self::status_badge( self::get_status( $return->ID ) ), self::badge_allowed_html() ) . '</p>';
		}
		if ( self::returnable_items( $order ) ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=hupiko-returns&action=new&order_id=' . $order->get_id() ) ) . '">' . esc_html__( 'Create return request', 'hupiko' ) . '</a></p>';
		} elseif ( ! $returns ) {
			echo '<p>' . esc_html__( 'No returnable items.', 'hupiko' ) . '</p>';
		}
	}

	const TRANSITIONS = array(

		'requested' => array( 'awaiting', 'received', 'completed', 'rejected', 'cancelled' ),

		'awaiting'  => array( 'received', 'completed', 'rejected', 'requested', 'cancelled' ),
		'received'  => array( 'completed', 'rejected', 'awaiting', 'cancelled' ),

		'rejected'  => array( 'requested' ),
		'cancelled' => array( 'requested' ),
		'completed' => array( 'received', 'awaiting' ),
	);

	public static function migrate_status_slugs() {
		if ( get_option( 'hupiko_returns_slug_v2' ) ) {
			return;
		}
		global $wpdb;
		$wpdb->query( "UPDATE {$wpdb->posts} SET post_status = 'hupiko-awaiting' WHERE post_type = 'hupiko_return' AND post_status = 'hupiko-approved'" );
		$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_status_time_awaiting' WHERE meta_key = '_status_time_approved' AND post_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = 'hupiko_return' )" );
		update_option( 'hupiko_returns_slug_v2', 1 );
	}

	public static function register_cpt() {
		register_post_type( self::CPT, array(
			'labels'          => array( 'name' => __( 'Return Requests', 'hupiko' ), 'singular_name' => __( 'Return Request', 'hupiko' ) ),
			'public'          => false,
			'show_ui'         => false,
			'supports'        => array( 'title' ),
			'capability_type' => 'shop_order',
			'map_meta_cap'    => true,
		) );

		foreach ( self::STATUSES as $key => $label ) {
			register_post_status( 'hupiko-' . $key, array(
				'label'                     => self::status_label( $key ),
				'internal'                  => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => false,
			) );
		}
	}

	public static function all_reasons() {
		return array(
			'vazgectim'          => __( 'I changed my mind (I prefer not to give a reason)', 'hupiko' ),
			'beden_kucuk'        => __( 'The size was too small', 'hupiko' ),
			'beden_buyuk'        => __( 'The size was too large', 'hupiko' ),
			'begenmedim'         => __( 'I did not like it', 'hupiko' ),
			'kalite'             => __( 'I did not like the quality', 'hupiko' ),
			'kusurlu'            => __( 'Received a defective/damaged product', 'hupiko' ),
			'yanlis_urun'        => __( 'Wrong product was sent', 'hupiko' ),
			'eksik_parca'        => __( 'Missing part/accessory', 'hupiko' ),
			'aciklamaya_uymuyor' => __( 'The product does not have the described features', 'hupiko' ),
			'yanlis_siparis'     => __( 'I ordered by mistake', 'hupiko' ),
			'diger'              => __( 'Other', 'hupiko' ),
		);
	}

	public static function custom_reasons() {
		$raw = (string) get_option( 'hupiko_returns_custom_reasons', '' );
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$label = trim( $line );
			if ( '' === $label ) {
				continue;
			}
			$slug = sanitize_title( $label );
			$key  = 'custom_' . ( '' !== $slug ? $slug : substr( md5( $label ), 0, 8 ) );
			$out[ $key ] = $label;
		}
		return $out;
	}

	public static function reasons() {
		$disabled = get_option( 'hupiko_returns_disabled_reasons', array() );
		$disabled = is_array( $disabled ) ? $disabled : array();
		$reasons  = self::all_reasons();
		foreach ( $disabled as $key ) {
			if ( 'vazgectim' !== $key ) {
				unset( $reasons[ $key ] );
			}
		}
		$custom = self::custom_reasons();
		if ( $custom ) {

			if ( isset( $reasons['diger'] ) ) {
				$diger = $reasons['diger'];
				unset( $reasons['diger'] );
				$reasons = $reasons + $custom + array( 'diger' => $diger );
			} else {
				$reasons = $reasons + $custom;
			}
		}
		return $reasons;
	}

	public static function notify_user_options() {
		$options = array();
		if ( ! function_exists( 'get_users' ) ) {
			return $options;
		}
		$users = get_users( array(
			'role__in' => array( 'administrator', 'shop_manager' ),
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		) );
		foreach ( $users as $user ) {
			if ( ! is_email( $user->user_email ) ) {
				continue;
			}
			$options[ (string) $user->ID ] = $user->display_name . ' (' . $user->user_email . ')';
		}
		return $options;
	}

	public static function notify_recipients() {
		$emails = array();
		$users  = get_option( 'hupiko_returns_notify_users', array() );
		foreach ( ( is_array( $users ) ? $users : array() ) as $user_id ) {
			$user = get_userdata( absint( $user_id ) );
			if ( $user && is_email( $user->user_email ) ) {
				$emails[ strtolower( $user->user_email ) ] = $user->user_email;
			}
		}

		foreach ( preg_split( '/[\r\n,;]+/', (string) get_option( 'hupiko_returns_notify_emails', '' ) ) as $raw ) {
			$mail = sanitize_email( trim( $raw ) );
			if ( is_email( $mail ) ) {
				$emails[ strtolower( $mail ) ] = $mail;
			}
		}
		if ( ! $emails ) {
			$emails[] = get_option( 'admin_email' );
		}
		return array_values( $emails );
	}

	public static function defect_reasons() {
		return array( 'kusurlu', 'yanlis_urun', 'eksik_parca', 'aciklamaya_uymuyor' );
	}

	public static function render_checkgrid_field( $value ) {
		$id      = $value['id'];
		$options = ( isset( $value['options'] ) && is_array( $value['options'] ) ) ? $value['options'] : array();
		$mode    = isset( $value['hupiko_mode'] ) ? $value['hupiko_mode'] : 'include';
		$locked  = ( isset( $value['hupiko_locked'] ) && is_array( $value['hupiko_locked'] ) ) ? $value['hupiko_locked'] : array();
		$stored  = is_array( $value['value'] ) ? array_map( 'strval', $value['value'] ) : array();

		$requires = array();
		foreach ( (array) ( $value['custom_attributes'] ?? array() ) as $attr => $attr_value ) {
			if ( 0 === strpos( $attr, 'data-hupiko-' ) ) {
				$requires[ $attr ] = $attr_value;
			}
		}

		?>
		<tr>
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp">
				<fieldset class="hupiko-checkgrid"<?php foreach ( $requires as $attr => $attr_value ) { echo ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"'; } ?>>
					<?php
					foreach ( $options as $key => $label ) {
						$key       = (string) $key;
						$is_locked = in_array( $key, $locked, true );
						$checked   = ( 'exclude' === $mode ) ? ! in_array( $key, $stored, true ) : in_array( $key, $stored, true );
						$checked   = $checked || $is_locked;
						printf(
							'<label class="%1$s"><input type="checkbox" name="%2$s[]" value="%3$s"%4$s%5$s>%6$s<span>%7$s</span></label>',
							$is_locked ? 'is-locked' : '',
							esc_attr( $id ),
							esc_attr( $key ),
							checked( $checked, true, false ),
							disabled( $is_locked, true, false ),

							( $is_locked && $checked ) ? '<input type="hidden" name="' . esc_attr( $id ) . '[]" value="' . esc_attr( $key ) . '">' : '',
							esc_html( $label )
						);
					}
					?>
				</fieldset>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function render_textarea_after_field( $value ) {
		$css      = isset( $value['css'] ) ? $value['css'] : '';
		$requires    = isset( $value['custom_attributes']['data-hupiko-requires'] ) ? (string) $value['custom_attributes']['data-hupiko-requires'] : '';
		$placeholder = ! empty( $value['placeholder'] ) ? (string) $value['placeholder'] : '';
		?>
		<tr>
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp">
				<textarea name="<?php echo esc_attr( $value['id'] ); ?>" id="<?php echo esc_attr( $value['id'] ); ?>" rows="4" style="<?php echo esc_attr( $css ); ?>"<?php if ( '' !== $requires ) { echo ' data-hupiko-requires="' . esc_attr( $requires ) . '"'; } if ( '' !== $placeholder ) { echo ' placeholder="' . esc_attr( $placeholder ) . '"'; } ?>><?php echo esc_textarea( (string) $value['value'] ); ?></textarea>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description" style="margin-top:6px;"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_textarea_after( $sanitized, $option, $raw_value ) {
		return sanitize_textarea_field( (string) $raw_value );
	}

	public static function sanitize_checkgrid( $sanitized, $option, $raw_value ) {
		$keys   = ( isset( $option['options'] ) && is_array( $option['options'] ) ) ? array_map( 'strval', array_keys( $option['options'] ) ) : array();
		$mode   = isset( $option['hupiko_mode'] ) ? $option['hupiko_mode'] : 'include';
		$locked = ( isset( $option['hupiko_locked'] ) && is_array( $option['hupiko_locked'] ) ) ? $option['hupiko_locked'] : array();

		$checked = array();
		if ( is_array( $raw_value ) ) {
			foreach ( $raw_value as $k ) {
				$checked[] = (string) sanitize_key( $k );
			}
		}
		$checked = array_intersect( $keys, $checked );

		if ( 'exclude' === $mode ) {
			return array_values( array_diff( $keys, $checked, $locked ) );
		}
		return array_values( $checked );
	}

	const RESOLUTIONS = array(
		'refund'       => 'Refund',
		'store_credit' => 'Store credit',
		'exchange'     => 'Exchange',
	);

	public static function credit_enabled() {
		return hupiko_on( 'hupiko_returns_credit_enabled' );
	}

	public static function exchange_enabled() {
		return hupiko_on( 'hupiko_returns_exchange_enabled' );
	}

	public static function exchange_targets( $item ) {
		$targets = array( 0 => __( 'Exchange for a new one', 'hupiko' ) );
		if ( ! $item || ! $item->get_variation_id() ) {
			return $targets;
		}
		$parent = wc_get_product( $item->get_product_id() );
		if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
			return $targets;
		}
		foreach ( $parent->get_children() as $variation_id ) {
			if ( $variation_id === $item->get_variation_id() ) {
				continue;
			}
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
				continue;
			}
			$targets[ $variation_id ] = wc_get_formatted_variation( $variation, true, true, false );
		}
		return $targets;
	}

	public static function credit_bonus() {
		return min( 100, absint( get_option( 'hupiko_returns_credit_bonus', 0 ) ) );
	}

	public static function credit_expiry_days() {
		return absint( get_option( 'hupiko_returns_credit_expiry', 0 ) );
	}

	public static function get_resolution( $return_id ) {
		$resolution = (string) get_post_meta( $return_id, '_resolution', true );
		return isset( self::RESOLUTIONS[ $resolution ] ) ? $resolution : 'refund';
	}

	public static function resolution_label( $resolution ) {
		if ( 'store_credit' === $resolution && self::credit_bonus() > 0 ) {
			/* translators: %d: bonus percentage */
			return sprintf( __( 'Store credit (+%%%d bonus)', 'hupiko' ), self::credit_bonus() );
		}
		return self::resolution_base_label( $resolution );
	}

	public static function resolution_base_label( $resolution ) {
		$labels = array(
			'refund'       => __( 'Refund', 'hupiko' ),
			'store_credit' => __( 'Store credit', 'hupiko' ),
			'exchange'     => __( 'Exchange', 'hupiko' ),
		);
		return isset( $labels[ $resolution ] ) ? $labels[ $resolution ] : $labels['refund'];
	}

	public static function product_flag_field() {
		woocommerce_wp_checkbox( array(
			'id'          => '_hupiko_non_returnable',
			'label'       => __( 'Non-returnable', 'hupiko' ),
			'description' => __( 'Withdrawal right exception (hygiene product, made to order, perishable, etc. - Distance Contracts Regulation art. 15). If checked, the customer cannot open a return request for this product.', 'hupiko' ),
		) );
	}

	public static function save_product_flag( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- WC ürün kaydı kendi nonce'unu doğrular.
		$product->update_meta_data( '_hupiko_non_returnable', isset( $_POST['_hupiko_non_returnable'] ) ? 'yes' : 'no' );
	}

	public static function is_non_returnable_product( $product_id ) {
		if ( ! $product_id ) {
			return false;
		}
		if ( 'yes' === get_post_meta( $product_id, '_hupiko_non_returnable', true ) ) {
			return true;
		}
		$parent_id = wp_get_post_parent_id( $product_id );
		return $parent_id && 'yes' === get_post_meta( $parent_id, '_hupiko_non_returnable', true );
	}

	public static function share_timing() {
		return 'instant' === get_option( 'hupiko_returns_share_timing', 'approval' ) ? 'instant' : 'approval';
	}

	public static function shipping_info_text() {
		$carrier = trim( (string) get_option( 'hupiko_returns_carrier', '' ) );
		$code    = trim( (string) get_option( 'hupiko_returns_carrier_code', '' ) );
		if ( '' === $carrier && '' === $code ) {
			return '';
		}
		$text = __( 'Return shipping details: ', 'hupiko' ) . ( '' !== $carrier ? $carrier : __( 'our contracted carrier', 'hupiko' ) );
		if ( '' !== $code ) {
			$text .= __( ' - return code: ', 'hupiko' ) . $code . __( '. Just tell the code at the branch; no label/payment needed', 'hupiko' );
		}
		$text .= __( '. Return shipping cost is covered by us.', 'hupiko' );
		return $text;
	}

	private static function allowed_order_statuses() {
		$statuses = get_option( 'hupiko_returns_statuses', array( 'completed', 'shipped' ) );
		return is_array( $statuses ) && $statuses ? $statuses : array( 'completed', 'shipped' );
	}

	private static function window_days() {
		$days = absint( get_option( 'hupiko_returns_days', 0 ) );
		if ( $days <= 0 ) {

			$days = absint( get_option( 'hupiko_compliance_withdrawal_days', 14 ) );
		}
		return max( 1, $days );
	}

	private static function window_start( $order ) {
		if ( $order->get_date_completed() ) {
			return $order->get_date_completed()->getTimestamp();
		}
		$shipment = (string) $order->get_meta( 'shipment_date' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $shipment ) ) {
			$dt = date_create( substr( $shipment, 0, 10 ) . ' 23:59:59', wp_timezone() );
			if ( $dt ) {
				return $dt->getTimestamp();
			}
		}
		if ( $order->get_date_paid() ) {
			return $order->get_date_paid()->getTimestamp();
		}
		return $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
	}

	public static function order_eligibility( $order, $light = false ) {
		if ( ! $order ) {
			return __( 'Order not found.', 'hupiko' );
		}
		if ( ! in_array( $order->get_status(), self::allowed_order_statuses(), true ) ) {
			return __( 'This order is not yet in a status eligible for a return request.', 'hupiko' );
		}
		$deadline = self::window_start( $order ) + self::window_days() * DAY_IN_SECONDS;
		if ( time() > $deadline ) {
			/* translators: %d: number of days */
			return sprintf( __( 'The return period has expired (%d days from delivery).', 'hupiko' ), self::window_days() );
		}
		if ( ! $light && ! self::returnable_items( $order ) ) {
			return __( 'There are no returnable products left in this order.', 'hupiko' );
		}
		return true;
	}

	public static function returnable_items( $order, $include_non_returnable = false ) {
		$requested = self::requested_quantities( $order->get_id() );
		$items     = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			$non_returnable = self::is_non_returnable_product( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
			if ( $non_returnable && ! $include_non_returnable ) {
				continue;
			}
			$remaining = $item->get_quantity()
				- absint( abs( $order->get_qty_refunded_for_item( $item_id ) ) )
				- ( isset( $requested[ $item_id ] ) ? $requested[ $item_id ] : 0 );
			if ( $remaining > 0 ) {
				$items[ $item_id ] = array(
					'name'      => $item->get_name(),
					'remaining' => $remaining,
				);
				if ( $non_returnable ) {
					$items[ $item_id ]['non_returnable'] = true;
				}
			}
		}
		return $items;
	}

	public static function requested_quantities( $order_id ) {
		$totals = array();
		foreach ( self::get_order_returns( $order_id ) as $return ) {
			if ( in_array( $return->post_status, array( 'hupiko-rejected', 'hupiko-cancelled' ), true ) ) {
				continue;
			}

			if ( get_post_meta( $return->ID, '_refund_id', true ) ) {
				continue;
			}
			foreach ( self::get_items( $return->ID ) as $row ) {
				$totals[ $row['order_item_id'] ] = ( isset( $totals[ $row['order_item_id'] ] ) ? $totals[ $row['order_item_id'] ] : 0 ) + $row['qty'];
			}
		}
		return $totals;
	}

	public static function get_order_returns( $order_id ) {
		return get_posts( array(
			'post_type'      => self::CPT,
			'post_status'    => array_map( static function ( $s ) { return 'hupiko-' . $s; }, array_keys( self::STATUSES ) ),
			'meta_key'       => '_order_id',
			'meta_value'     => (int) $order_id,
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		) );
	}

	public static function get_items( $return_id ) {
		$items = get_post_meta( $return_id, '_items', true );
		return is_array( $items ) ? $items : array();
	}

	public static function get_status( $return_id ) {
		return str_replace( 'hupiko-', '', (string) get_post_status( $return_id ) );
	}

	const MIGRATED_META = '_hupiko_warranty_src';

	public static function is_migrated( $return_id ) {
		return '' !== (string) get_post_meta( $return_id, self::MIGRATED_META, true );
	}

	public static function format_number( $return_id ) {
		return get_option( 'hupiko_returns_number_prefix', 'IADE-' ) . (int) $return_id;
	}

	const LEGACY_STATUSES = array( 'approved' => 'awaiting' );

	public static function status_label( $status ) {
		if ( isset( self::LEGACY_STATUSES[ $status ] ) ) {
			$status = self::LEGACY_STATUSES[ $status ];
		}
		$labels = self::status_labels();
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	public static function status_labels() {
		return array(
			'requested' => __( 'Request Received', 'hupiko' ),
			'awaiting'  => __( 'Awaiting Product Shipment', 'hupiko' ),
			'received'  => __( 'Product Received', 'hupiko' ),
			'completed' => __( 'Return Completed', 'hupiko' ),
			'rejected'  => __( 'Rejected', 'hupiko' ),
			'cancelled' => __( 'Withdrawn', 'hupiko' ),
		);
	}

	public static function localize_log_event( $event ) {
		$slugs = implode( '|', array_merge( array_keys( self::STATUSES ), array_keys( self::LEGACY_STATUSES ) ) );
		return preg_replace_callback(
			'/\(((?:' . $slugs . ')(?:\s*->\s*(?:' . $slugs . '))?)\)/',
			static function ( $m ) {
				return '(' . implode( ' -> ', array_map( array( __CLASS__, 'status_label' ), preg_split( '/\s*->\s*/', $m[1] ) ) ) . ')';
			},
			(string) $event
		);
	}

	public static function add_log( $return_id, $event ) {
		$log   = get_post_meta( $return_id, '_log', true );
		$log   = is_array( $log ) ? $log : array();
		$user  = wp_get_current_user();
		$log[] = array(
			'time'  => current_time( 'mysql' ),
			'user'  => $user->exists() ? $user->user_login : __( 'customer/guest', 'hupiko' ),
			'event' => (string) $event,
		);
		update_post_meta( $return_id, '_log', $log );
	}

	const STATUS_HISTORY_MAX = 50;

	const STATUS_SOURCES = array( 'api', 'admin', 'customer', 'system' );

	private static function status_source( $source = '' ) {
		if ( in_array( $source, self::STATUS_SOURCES, true ) ) {
			return $source;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'api';
		}
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return 'system';
		}
		return current_user_can( 'manage_woocommerce' ) ? 'admin' : 'customer';
	}

	private static function append_status_history( $return_id, $status, $source ) {
		$history   = get_post_meta( $return_id, '_status_history', true );
		$history   = is_array( $history ) ? $history : array();
		$history[] = array(
			'status' => (string) $status,
			'at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'source' => self::status_source( $source ),
		);
		if ( count( $history ) > self::STATUS_HISTORY_MAX ) {
			$history = array_slice( $history, -self::STATUS_HISTORY_MAX );
		}
		update_post_meta( $return_id, '_status_history', $history );
	}

	public static function status_history( $return_id ) {
		$history = get_post_meta( $return_id, '_status_history', true );
		$out     = array();
		foreach ( is_array( $history ) ? $history : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['status'] ) || empty( $row['at'] ) ) {
				continue;
			}
			$out[] = array(
				'status' => (string) $row['status'],
				'at'     => (string) $row['at'],
				'source' => isset( $row['source'] ) && in_array( $row['source'], self::STATUS_SOURCES, true ) ? $row['source'] : 'system',
			);
		}
		return $out;
	}

	private static function write_status( $return_id, $new_status, $source ) {
		wp_update_post( array( 'ID' => $return_id, 'post_status' => 'hupiko-' . $new_status ) );

		update_post_meta( $return_id, '_status_time_' . $new_status, current_time( 'mysql' ) );
		self::append_status_history( $return_id, $new_status, $source );
	}

	public static function create_request( $order, $items, $note = '', $iban = '', $iban_name = '', $args = array() ) {
		if ( empty( $args['skip_eligibility'] ) ) {
			$eligibility = self::order_eligibility( $order );
			if ( true !== $eligibility ) {
				return new WP_Error( 'not_eligible', $eligibility );
			}
		}

		$resolution = isset( $args['resolution'] ) && isset( self::RESOLUTIONS[ $args['resolution'] ] ) ? $args['resolution'] : 'refund';
		$returnable = self::returnable_items( $order, ! empty( $args['allow_non_returnable'] ) );
		$reasons    = self::reasons();
		$clean      = array();
		foreach ( $items as $item_id => $row ) {
			$item_id = absint( $item_id );
			$qty     = isset( $row['qty'] ) ? absint( $row['qty'] ) : 0;
			$reason  = isset( $row['reason'] ) && isset( $reasons[ $row['reason'] ] ) ? $row['reason'] : 'vazgectim';
			if ( $qty < 1 || ! isset( $returnable[ $item_id ] ) ) {
				continue;
			}
			if ( $qty > $returnable[ $item_id ]['remaining'] ) {

				/* translators: 1: product name, 2: returnable quantity */
				return new WP_Error( 'qty_exceeded', sprintf( __( 'Returnable quantity for "%1$s": %2$d.', 'hupiko' ), $returnable[ $item_id ]['name'], $returnable[ $item_id ]['remaining'] ), array( 'item' => $item_id ) );
			}
			$clean_row = array(
				'order_item_id' => $item_id,
				'name'          => $returnable[ $item_id ]['name'],
				'qty'           => $qty,
				'reason'        => $reason,
			);
			if ( 'exchange' === $resolution ) {

				$exchange_to = isset( $row['exchange_to'] ) ? absint( $row['exchange_to'] ) : 0;
				$targets     = self::exchange_targets( $order->get_item( $item_id ) );
				if ( ! isset( $targets[ $exchange_to ] ) ) {
					/* translators: %s: product name */
					return new WP_Error( 'bad_exchange_target', sprintf( __( 'The selected exchange target for "%s" is invalid or out of stock.', 'hupiko' ), $returnable[ $item_id ]['name'] ), array( 'item' => $item_id ) );
				}
				$clean_row['exchange_to']    = $exchange_to;
				$clean_row['exchange_label'] = $targets[ $exchange_to ];
			}
			$clean[] = $clean_row;
		}
		if ( ! $clean ) {
			return new WP_Error( 'no_items', __( 'Select at least one product to return.', 'hupiko' ) );
		}

		$return_id = wp_insert_post( array(
			'post_type'   => self::CPT,
			'post_status' => 'hupiko-requested',
			/* translators: %s: order number */
			'post_title'  => sprintf( __( 'Return Request - Order #%s', 'hupiko' ), $order->get_order_number() ),
		), true );
		if ( is_wp_error( $return_id ) ) {
			return new WP_Error( 'insert_failed', __( 'The request could not be saved, please try again.', 'hupiko' ) );
		}

		update_post_meta( $return_id, '_order_id', $order->get_id() );

		self::append_status_history( $return_id, 'requested', isset( $args['status_source'] ) ? $args['status_source'] : '' );
		update_post_meta( $return_id, '_items', $clean );
		update_post_meta( $return_id, '_resolution', $resolution );
		if ( '' !== $note ) {
			update_post_meta( $return_id, '_customer_note', sanitize_textarea_field( $note ) );
		}
		if ( '' !== $iban ) {
			update_post_meta( $return_id, '_iban', sanitize_text_field( $iban ) );
			update_post_meta( $return_id, '_iban_name', sanitize_text_field( $iban_name ) );
		}
		/* translators: %s: source label */
		$source_txt = ! empty( $args['source'] ) ? sprintf( __( ', source: %s', 'hupiko' ), $args['source'] ) : '';
		/* translators: 1: item count, 2: resolution label, 3: optional source suffix */
		self::add_log( $return_id, sprintf( __( 'Request created (%1$d items, preferred resolution: %2$s%3$s).', 'hupiko' ), count( $clean ), self::resolution_label( $resolution ), $source_txt ) );

		/* translators: %d: return request id */
		$order->add_order_note( sprintf( __( 'Hupiko: return request created (request %s).', 'hupiko' ), self::format_number( $return_id ) ) );

		if ( ! isset( $args['send_confirmation'] ) || $args['send_confirmation'] ) {
			self::send_confirmation( $order, $return_id );
		}

		return $return_id;
	}

	public static function cancel_request( $return_id ) {
		if ( 'requested' !== self::get_status( $return_id ) ) {
			return new WP_Error( 'not_cancellable', __( 'This request can no longer be withdrawn.', 'hupiko' ) );
		}
		self::write_status( $return_id, 'cancelled', 'customer' );
		self::add_log( $return_id, __( 'Request withdrawn by the customer.', 'hupiko' ) );
		return true;
	}

	private static function send_confirmation( $order, $return_id ) {
		$items      = self::get_items( $return_id );
		$resolution = self::get_resolution( $return_id );
		$lines      = array();
		foreach ( $items as $row ) {
			$lines[] = sprintf( '- %s x%d (%s)', $row['name'], $row['qty'], self::reasons()[ $row['reason'] ] )
				. ( 'exchange' === $resolution && isset( $row['exchange_label'] ) ? __( ' -> Exchange: ', 'hupiko' ) . $row['exchange_label'] : '' );
		}
		$info    = self::shipping_info_text();
		$instant = 'instant' === self::share_timing() && '' !== $info;

		if ( 'refund' !== $resolution ) {
			/* translators: %s: resolution label */
			$lines[] = "\n" . sprintf( __( 'Your preferred resolution: %s.', 'hupiko' ), self::resolution_label( $resolution ) );
		}
		/* translators: 1: order number, 2: return request id, 3: requested product lines, 4: shipping/approval info block */
		$body = sprintf(
			__( "Hello,\n\nYour return/withdrawal request for order #%1\$s has been received (request no: %2\$s).\n\nRequested products:\n%3\$s\n\n%4\$s\n\nYou can ask about your request status by replying to this email.", 'hupiko' ),
			$order->get_order_number(),
			self::format_number( $return_id ),
			implode( "\n", $lines ),
			$instant
				? $info . "\n" . __( 'Please ship the product within 3 business days.', 'hupiko' )
				: __( 'When your request is approved, the shipping details for sending your return will be shared with you. Return shipping cost is covered by us.', 'hupiko' )
		);
		if ( $order->get_billing_email() ) {
			/* translators: %s: order number */
			wp_mail( $order->get_billing_email(), sprintf( __( 'Your return request has been received - Order #%s', 'hupiko' ), $order->get_order_number() ), $body );

			do_action( 'hupiko_return_customer_notified', $return_id, 'requested', $order );
		}

		/* translators: 1: order number, 2: request number, 3: customer name, 4: customer email, 5: resolution label, 6: requested product lines, 7: admin link */
		$store_body = sprintf(
			__( "A new return request was created.\n\nOrder: #%1\$s\nRequest no: %2\$s\nCustomer: %3\$s (%4\$s)\nPreferred resolution: %5\$s\n\nRequested products:\n%6\$s\n\nManage: %7\$s", 'hupiko' ),
			$order->get_order_number(),
			self::format_number( $return_id ),
			trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			$order->get_billing_email() ? $order->get_billing_email() : '-',
			self::resolution_label( $resolution ),
			implode( "\n", $lines ),
			admin_url( 'admin.php?page=hupiko-returns&return_id=' . $return_id )
		);

		wp_mail(
			self::notify_recipients(),
			/* translators: 1: order number, 2: return request id */
			sprintf( __( 'New return request - Order #%1$s (request %2$s)', 'hupiko' ), $order->get_order_number(), self::format_number( $return_id ) ),
			$store_body
		);

		do_action( 'hupiko_return_admin_notified', $return_id, $order );
		self::add_log( $return_id, __( 'Confirmation email sent (customer + store).', 'hupiko' ) );
	}

	public static function return_token( $order, $create = true ) {
		$token = (string) $order->get_meta( '_hupiko_return_token' );
		if ( '' === $token && $create ) {
			$token = wp_generate_password( 24, false );
			$order->update_meta_data( '_hupiko_return_token', $token );
			$order->save();
		}
		return $token;
	}

	private static function returns_page_id() {
		$page_id = absint( get_option( 'hupiko_returns_page_id' ) );
		return ( $page_id && 'publish' === get_post_status( $page_id ) ) ? $page_id : 0;
	}

	private static function guest_url( $order, $extra = array() ) {
		$page_id = self::returns_page_id();
		$args    = array_merge( array(
			'order' => $order->get_id(),
			'key'   => self::return_token( $order ),
		), $extra );
		if ( $page_id ) {
			return add_query_arg( $args, get_permalink( $page_id ) );
		}
		$args['hupiko_return'] = $args['order'];
		unset( $args['order'] );
		return add_query_arg( $args, home_url( '/' ) );
	}

	public static function return_url( $order ) {
		if ( is_user_logged_in() && $order->get_user_id() === get_current_user_id() ) {
			return $order->get_view_order_url() . '#hupiko-return';
		}
		return self::guest_url( $order );
	}

	private static function verify_guest_access( $order, $key ) {
		$token = self::return_token( $order, false );
		return '' !== $token && hash_equals( $token, (string) $key );
	}

	public static function guest_return_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page, access is checked with the return token (verify_guest_access).
		if ( ! isset( $_GET['hupiko_return'] ) || self::returns_page_id() ) {
			return;
		}
		$order = wc_get_order( absint( wp_unslash( $_GET['hupiko_return'] ) ) );
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $order || ! self::verify_guest_access( $order, $key ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}
		status_header( 200 );
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {

			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page cache plugins.
		}
		echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
		/* translators: %s: order number */
		echo '<meta name="robots" content="noindex,nofollow"><title>' . esc_html( sprintf( __( 'Return Request - Order #%s', 'hupiko' ), $order->get_order_number() ) ) . '</title>';

		self::register_front_styles();
		wp_add_inline_style( 'hupiko-returns-guest', hupiko_brand_vars_css() );
		wp_print_styles( array( 'hupiko-returns-guest' ) );
		echo '</head><body>';
		/* translators: %s: order number */
		echo '<h2>' . esc_html( sprintf( __( 'Return / Withdrawal Request - Order #%s', 'hupiko' ), $order->get_order_number() ) ) . '</h2>';
		$notice = self::customer_notice( $order );
		if ( $notice ) {
			echo '<p style="padding:10px;border-left:4px solid ' . ( $notice['error'] ? '#b32d2e' : 'var(--hupiko-color,#16a34a)' ) . ';background:' . ( $notice['error'] ? '#fdf0f0' : 'rgba(var(--hupiko-color-rgb,22,163,74),.08)' ) . ';">'
				. esc_html( $notice['text'] ) . '</p>';
		}
		self::render_customer_panel( $order, $key );
		echo '</body></html>';
		exit;
	}

	private static function customer_notice( $order ) {
		$code = isset( $_GET['hupiko_notice'] ) ? sanitize_key( wp_unslash( $_GET['hupiko_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $code ) {
			return null;
		}
		$rid     = isset( $_GET['hupiko_rid'] ) ? absint( wp_unslash( $_GET['hupiko_rid'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$item_id = isset( $_GET['hupiko_item'] ) ? absint( wp_unslash( $_GET['hupiko_item'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		$text     = '';
		$is_error = true;
		switch ( $code ) {
			case 'received':

				if ( $rid && self::CPT === get_post_type( $rid ) && (int) get_post_meta( $rid, '_order_id', true ) === $order->get_id() ) {
					/* translators: %d: return request id */
					$text     = sprintf( __( 'Your return request has been received (request no: %s). A confirmation email has been sent.', 'hupiko' ), self::format_number( $rid ) );
					$is_error = false;
				}
				break;
			case 'duplicate':
				$text     = __( 'Your return request has already been received.', 'hupiko' );
				$is_error = false;
				break;
			case 'withdrawn':
				$text     = __( 'Your return request has been withdrawn.', 'hupiko' );
				$is_error = false;
				break;
			case 'iban_required':
				$text = __( 'Account holder name and IBAN are required for a refund.', 'hupiko' );
				break;
			case 'no_items':
				$text = __( 'Select at least one product to return.', 'hupiko' );
				break;
			case 'insert_failed':
				$text = __( 'The request could not be saved, please try again.', 'hupiko' );
				break;
			case 'not_cancellable':
				$text = __( 'This request can no longer be withdrawn.', 'hupiko' );
				break;
			case 'not_eligible':

				$eligibility = self::order_eligibility( $order );
				$text        = is_string( $eligibility ) ? $eligibility : '';
				break;
			case 'qty_exceeded':
				$returnable = self::returnable_items( $order );
				if ( isset( $returnable[ $item_id ] ) ) {
					/* translators: 1: product name, 2: returnable quantity */
					$text = sprintf( __( 'Returnable quantity for "%1$s": %2$d.', 'hupiko' ), $returnable[ $item_id ]['name'], $returnable[ $item_id ]['remaining'] );
				}
				break;
			case 'bad_exchange_target':
				$item = $order->get_item( $item_id );
				if ( $item ) {
					/* translators: %s: product name */
					$text = sprintf( __( 'The selected exchange target for "%s" is invalid or out of stock.', 'hupiko' ), $item->get_name() );
				}
				break;
			case 'photo_required':
				$text = __( 'You must attach at least 1 photo for defective/damaged/wrong product returns.', 'hupiko' );
				break;
			case 'photo_count':
				/* translators: %d: maximum photo count */
				$text = sprintf( __( 'You can upload at most %d photos.', 'hupiko' ), self::PHOTO_MAX_COUNT );
				break;
			case 'photo_size':
				$text = __( 'Each photo can be at most 2 MB.', 'hupiko' );
				break;
			case 'photo_type':
				$text = __( 'You can only upload jpg and png photos.', 'hupiko' );
				break;
		}
		return '' === $text ? null : array( 'text' => $text, 'error' => $is_error );
	}

	private static function render_customer_notice( $order ) {
		$notice = self::customer_notice( $order );
		if ( ! $notice ) {
			return;
		}
		echo '<div class="woocommerce-' . ( $notice['error'] ? 'error' : 'message' ) . '" role="alert">' . esc_html( $notice['text'] ) . '</div>';
	}

	public static function order_list_action( $actions, $order ) {

		if ( true === self::order_eligibility( $order, true ) ) {
			$actions['hupiko_return'] = array(
				'url'  => $order->get_view_order_url() . '#hupiko-return',
				'name' => __( 'Return Request', 'hupiko' ),
			);
		}
		return $actions;
	}

	public static function orders_list_status_cell( $order ) {
		echo esc_html( wc_get_order_status_name( $order->get_status() ) );

		$returns = self::get_order_returns( $order->get_id() );
		if ( ! $returns ) {
			return;
		}
		$status = self::get_status( end( $returns )->ID );
		$label = self::status_label( $status );
		echo '<br>';
		/* translators: %s: return request status label */
		self::render_status_chip( $status, sprintf( __( 'Return request: %s', 'hupiko' ), $label ) );
	}

	public static function mark_tracked_order( $order_id ) {
		self::$tracked_order_id = absint( $order_id );
	}

	public static function account_return_section( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$is_owner  = is_user_logged_in() && $order->get_user_id() === get_current_user_id();
		$guest_key = '';
		if ( ! $is_owner ) {

			if ( self::$tracked_order_id !== $order->get_id() ) {
				return;
			}
			$guest_key = self::return_token( $order );
		}

		echo '<section id="hupiko-return" style="margin-top:32px;scroll-margin-top:96px;">';
		wc_enqueue_js( "if ( '#hupiko-return' === window.location.hash ) { jQuery( window ).on( 'load', function() { setTimeout( function() { var t = document.getElementById( 'hupiko-return' ); if ( t ) { t.scrollIntoView( { block: 'start' } ); } }, 80 ); } ); }" );
		echo '<h2>' . esc_html__( 'Return / Withdrawal Request', 'hupiko' ) . '</h2>';
		self::render_customer_notice( $order );

		self::render_customer_panel( $order, $guest_key );
		echo '</section>';
	}

	private static function render_customer_panel( $order, $guest_key ) {

		$is_guest   = '' !== $guest_key && self::verify_guest_access( $order, $guest_key );
		$can_cancel = $is_guest || ( is_user_logged_in() && $order->get_user_id() === get_current_user_id() );
		$returns    = self::get_order_returns( $order->get_id() );
		if ( $returns ) {
			foreach ( $returns as $return ) {
				self::render_return_timeline( $return, $can_cancel, $is_guest ? $guest_key : '' );
			}
		}

		$eligibility = self::order_eligibility( $order );
		if ( true === $eligibility ) {
			self::render_form( $order, $guest_key );
		} elseif ( ! $returns ) {
			echo '<p>' . esc_html( $eligibility ) . '</p>';
		}
	}

	private static function step_time( $return_id, $step ) {
		if ( 'requested' === $step ) {
			return get_the_date( 'd.m.Y', $return_id );
		}
		$time = (string) get_post_meta( $return_id, '_status_time_' . $step, true );
		return '' !== $time ? date_i18n( 'd.m.Y', strtotime( $time ) ) : '';
	}

	private static function register_front_styles() {
		wp_register_style( 'hupiko-returns', HUPIKO_URL . 'assets/returns.css', array(), HUPIKO_VERSION );
		wp_register_style( 'hupiko-returns-guest', HUPIKO_URL . 'assets/returns-guest.css', array( 'hupiko-returns' ), HUPIKO_VERSION );
	}

	public static function front_assets() {
		self::register_front_styles();
		wp_enqueue_style( 'hupiko-returns' );
	}

	private static function render_status_chip( $status, $label ) {
		$colors = array(
			'requested' => array( '#fdf6e3', '#8a6100' ),
			'awaiting'  => array( '#fff1e2', '#9a5b00' ),
			'received'  => array( '#eaf2fb', '#1d4f8c' ),
			'completed' => array( '#eef8e8', '#3f6212' ),
			'rejected'  => array( '#fdeeee', '#9f2a2c' ),
			'cancelled' => array( '#f0f0f1', '#5f6570' ),
		);
		$c = isset( $colors[ $status ] ) ? $colors[ $status ] : $colors['requested'];
		echo '<span class="hupiko-return-chip" style="background:' . esc_attr( $c[0] ) . ';color:' . esc_attr( $c[1] ) . ';">'
			. esc_html( $label ) . '</span>';
	}

	private static function render_return_timeline( $return, $can_cancel, $guest_key ) {
		$status = self::get_status( $return->ID );

		if ( 'cancelled' === $status ) {
			$steps = array( 'requested', 'cancelled' );
		} elseif ( 'rejected' === $status ) {

			$steps = array( 'requested' );
			foreach ( array( 'awaiting', 'received' ) as $mid ) {
				if ( '' !== (string) get_post_meta( $return->ID, '_status_time_' . $mid, true ) ) {
					$steps[] = $mid;
				}
			}
			$steps[] = 'rejected';
		} else {
			$steps = array( 'requested', 'awaiting', 'received', 'completed' );
		}
		$current = array_search( $status, $steps, true );

		$names = array();
		foreach ( self::get_items( $return->ID ) as $row ) {
			$names[] = $row['name'] . ' x' . $row['qty'];
		}

		echo '<div class="hupiko-return-card">';
		echo '<div class="hupiko-return-card__head"><div class="hupiko-return-card__meta">';
		echo '<strong>' . esc_html__( 'Request', 'hupiko' ) . ' ' . esc_html( self::format_number( $return->ID ) ) . '</strong>';
		echo '<span class="hupiko-return-products">' . esc_html( implode( ', ', $names ) ) . '</span>';
		echo '</div>';
		self::render_status_chip( $status, self::status_label( $status ) );
		if ( 'requested' === $status && $can_cancel ) {
			$cancel_args = array( 'action' => 'hupiko_return_cancel', 'return_id' => $return->ID );
			if ( '' !== $guest_key ) {
				$cancel_args['key'] = $guest_key;
			}
			$cancel_url = wp_nonce_url( add_query_arg( $cancel_args, admin_url( 'admin-post.php' ) ), 'hupiko_return_cancel_' . $return->ID );

			echo '<a class="hupiko-return-withdraw" href="' . esc_url( $cancel_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Are you sure you want to withdraw your return request?', 'hupiko' ) ) . '\');">' . esc_html__( 'Withdraw', 'hupiko' ) . '</a>';
		}
		echo '</div><ul class="hupiko-rt">';

		foreach ( $steps as $i => $step ) {
			if ( $i === $current ) {
				$state = 'current';
			} elseif ( $i > $current ) {
				$state = 'upcoming';
			} else {

				$reached = ( 'requested' === $step )
					|| '' !== (string) get_post_meta( $return->ID, '_status_time_' . $step, true );
				$state = $reached ? 'done' : 'upcoming';
			}
			$class = 'is-' . $state;
			if ( 'completed' === $step && 'current' === $state ) {

				$class .= ' is-done';
			}
			if ( 'rejected' === $step ) {
				$class .= ' is-danger';
			} elseif ( 'cancelled' === $step ) {
				$class .= ' is-muted';
			}
			$title = self::status_label( $step );
			$time  = 'upcoming' === $state ? '' : self::step_time( $return->ID, $step );

			echo '<li class="' . esc_attr( $class ) . '"><span class="hupiko-rt-title">' . esc_html( $title ) . '</span>';
			if ( '' !== $time ) {
				echo '<time>' . esc_html( $time ) . '</time>';
			}
			self::render_step_body( $return, $step, $state );
			echo '</li>';
		}

		echo '</ul></div>';
	}

	private static function render_step_body( $return, $step, $state ) {
		$info = self::shipping_info_text();

		if ( 'requested' === $step && 'current' === $state ) {

			echo '<p>' . ( self::is_migrated( $return->ID )
				? esc_html__( 'Your request is being reviewed.', 'hupiko' )
				: esc_html__( 'Your request is being reviewed; you will be notified by email once it is answered.', 'hupiko' ) ) . '</p>';
			if ( '' !== $info && 'instant' === self::share_timing() ) {
				echo '<p class="hupiko-rt-shipinfo">' . esc_html( $info ) . '</p>';
			}
			return;
		}

		if ( 'awaiting' === $step && 'upcoming' !== $state ) {
			if ( '' !== $info && 'current' === $state ) {
				echo '<p class="hupiko-rt-shipinfo">' . esc_html( $info ) . '</p>';
			}
			if ( 'current' === $state ) {
				echo '<p>' . esc_html__( 'Once the product reaches us and is inspected, your return will be completed.', 'hupiko' ) . '</p>';
			}
			return;
		}

		if ( 'received' === $step && 'current' === $state ) {
			echo '<p>' . esc_html__( 'Your product has been received and is being inspected; your return will be finalized shortly.', 'hupiko' ) . '</p>';
			return;
		}

		if ( 'completed' === $step ) {
			$coupon_code = (string) get_post_meta( $return->ID, '_coupon_code', true );
			$is_exchange = 'exchange' === get_post_meta( $return->ID, '_refund_mode', true );
			if ( 'current' === $state && '' !== $coupon_code ) {
				echo '<p>' . esc_html__( 'Your store coupon: ', 'hupiko' ) . '<strong>' . esc_html( $coupon_code ) . '</strong></p>';
			} elseif ( 'current' === $state && $is_exchange ) {

				$tracking = get_post_meta( $return->ID, '_exchange_tracking', true );
				if ( is_array( $tracking ) && ! empty( $tracking['tracking_number'] ) ) {
					echo '<p>' . esc_html__( 'Your exchange shipment: ', 'hupiko' ) . '<strong>' . esc_html( trim( $tracking['carrier'] . ' ' . $tracking['tracking_number'] ) ) . '</strong>';
					$link = ! empty( $tracking['tracking_link'] ) ? $tracking['tracking_link']
						: ( class_exists( 'Hupiko_Shipping' ) ? (string) Hupiko_Shipping::tracking_url_for_carrier( $tracking['carrier'], $tracking['tracking_number'] ) : '' );
					if ( '' !== $link ) {
						echo ' - <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'track', 'hupiko' ) . '</a>';
					}
					echo '</p>';
				} else {

					echo '<p>' . ( self::is_migrated( $return->ID )
						? esc_html__( 'Your exchange product is being prepared.', 'hupiko' )
						: esc_html__( 'Your exchange product is being prepared; you will be informed when it is shipped.', 'hupiko' ) ) . '</p>';
				}
			} elseif ( 'current' === $state ) {
				echo '<p>' . esc_html__( 'Your refund has been issued; depending on your payment method, it will appear on your account within 3-10 business days.', 'hupiko' ) . '</p>';
			} elseif ( 'refund' !== self::get_resolution( $return->ID ) ) {
				echo '<p>' . esc_html__( 'Preference: ', 'hupiko' ) . esc_html( self::resolution_label( self::get_resolution( $return->ID ) ) ) . '</p>';
			}
			return;
		}

		if ( 'rejected' === $step && get_post_meta( $return->ID, '_reject_reason', true ) ) {
			echo '<p>' . esc_html( get_post_meta( $return->ID, '_reject_reason', true ) ) . '</p>';
		} elseif ( 'cancelled' === $step ) {
			echo '<p>' . esc_html__( 'The request was withdrawn.', 'hupiko' ) . '</p>';
		}
	}

	public static function no_cache_for_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız bağlam tespiti; erişimi shortcode_form doğrular.
		if ( ! isset( $_GET['order'], $_GET['key'] ) ) {
			return;
		}
		$page_id = self::returns_page_id();
		if ( ! $page_id || ! is_page( $page_id ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page cache plugins.
		}
		nocache_headers();
	}

	public static function shortcode_form() {
		$order_id = isset( $_GET['order'] ) ? absint( wp_unslash( $_GET['order'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		if ( ! $order || ! self::verify_guest_access( $order, $key ) ) {
			return '<p>' . esc_html__( 'This link is invalid or has expired. To create a return request, use the link in your order email; if you are a member, ', 'hupiko' )
				. '<a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'My Account', 'hupiko' ) . '</a>'
				. esc_html__( ' to reach your order details.', 'hupiko' ) . '</p>';
		}

		nocache_headers();

		ob_start();
		echo '<div id="hupiko-return">';
		/* translators: %s: order number */
		echo '<h2>' . esc_html( sprintf( __( 'Return / Withdrawal Request - Order #%s', 'hupiko' ), $order->get_order_number() ) ) . '</h2>';
		self::render_customer_notice( $order );
		self::render_customer_panel( $order, $key );
		echo '</div>';
		return ob_get_clean();
	}

	public static function needs_iban( $order ) {
		return in_array( $order->get_payment_method(), array( 'cod', 'bacs', 'cheque' ), true );
	}

	public static function render_form( $order, $guest_key = '' ) {
		$items = self::returnable_items( $order );
		if ( ! $items ) {
			echo '<p>' . esc_html__( 'There are no returnable products left in this order.', 'hupiko' ) . '</p>';
			return;
		}
		$terms = trim( (string) get_option( 'hupiko_returns_terms', '' ) );
		?>
		<form class="hupiko-return-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'hupiko_return_submit', 'hupiko_return_nonce' ); ?>
			<input type="hidden" name="action" value="hupiko_return_submit">
			<input type="hidden" name="order_id" value="<?php echo (int) $order->get_id(); ?>">
			<?php
 ?>
			<input type="hidden" name="hupiko_form_token" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
			<?php if ( '' !== $guest_key ) : ?>
				<input type="hidden" name="guest_key" value="<?php echo esc_attr( $guest_key ); ?>">
			<?php endif; ?>
			<?php if ( self::credit_enabled() || self::exchange_enabled() ) : ?>
				<?php  ?>
				<p class="hupiko-return-resolution">
					<label for="hupiko_return_resolution" style="font-weight:600;"><?php echo esc_html__( 'How would you like your return resolved?', 'hupiko' ); ?></label>
					<?php  ?>
					<select id="hupiko_return_resolution" name="resolution">
						<option value="refund"><?php echo esc_html( self::resolution_base_label( 'refund' ) ); ?><?php echo esc_html__( ' (to the payment method you used)', 'hupiko' ); ?></option>
						<?php if ( self::credit_enabled() ) : ?>
							<option value="store_credit"><?php echo esc_html( self::resolution_label( 'store_credit' ) ); ?><?php echo esc_html__( ' - single-use coupon', 'hupiko' ); ?><?php
								/* translators: %d: bonus percentage */
								echo self::credit_bonus() > 0 ? esc_html( sprintf( __( ', %d%% bonus', 'hupiko' ), (int) self::credit_bonus() ) ) : '';
								/* translators: %d: number of days */
								echo self::credit_expiry_days() > 0 ? esc_html( sprintf( __( ', valid for %d days', 'hupiko' ), (int) self::credit_expiry_days() ) ) : '';
							?></option>
						<?php endif; ?>
						<?php if ( self::exchange_enabled() ) : ?>
							<option value="exchange"><?php echo esc_html( self::resolution_base_label( 'exchange' ) ); ?><?php echo esc_html__( ' - a new one or a different size/color is sent', 'hupiko' ); ?></option>
						<?php endif; ?>
					</select>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $terms ) : ?>
				<p class="hupiko-return-terms"><?php echo wp_kses_post( $terms ); ?></p>
			<?php endif; ?>
			<div class="hupiko-return-table">
			<table class="woocommerce-table shop_table">
				<?php

 ?>
				<thead><tr><th class="hupiko-col-check"></th><th class="hupiko-col-product"><?php echo esc_html__( 'Product', 'hupiko' ); ?></th><th class="hupiko-col-qty"><?php echo esc_html__( 'Quantity', 'hupiko' ); ?></th><th class="hupiko-col-reason"><?php echo esc_html__( 'Return reason', 'hupiko' ); ?></th><?php if ( self::exchange_enabled() ) : ?><th class="hupiko-exchange-target hupiko-col-exchange" style="display:none;"><?php echo esc_html__( 'Exchange', 'hupiko' ); ?></th><?php endif; ?></tr></thead>
				<tbody>
				<?php foreach ( $items as $item_id => $item ) : ?>
					<tr>
						<td class="hupiko-col-check"><input type="checkbox" name="items[<?php echo (int) $item_id; ?>][selected]" value="1" aria-label="<?php echo esc_attr( $item['name'] ); ?>"></td>
						<td class="hupiko-col-product"><?php echo esc_html( $item['name'] ); ?></td>
						<td class="hupiko-col-qty" data-label="<?php echo esc_attr__( 'Quantity', 'hupiko' ); ?>">
							<select name="items[<?php echo (int) $item_id; ?>][qty]">
								<?php for ( $q = 1; $q <= $item['remaining']; $q++ ) : ?>
									<option value="<?php echo (int) $q; ?>"><?php echo (int) $q; ?></option>
								<?php endfor; ?>
							</select>
						</td>
						<td class="hupiko-col-reason" data-label="<?php echo esc_attr__( 'Return reason', 'hupiko' ); ?>">
							<select name="items[<?php echo (int) $item_id; ?>][reason]">
								<?php foreach ( self::reasons() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
						<?php if ( self::exchange_enabled() ) : ?>
							<td class="hupiko-exchange-target hupiko-col-exchange" data-label="<?php echo esc_attr__( 'Exchange', 'hupiko' ); ?>" style="display:none;">
								<select name="items[<?php echo (int) $item_id; ?>][exchange_to]" aria-label="<?php echo esc_attr__( 'Exchange target', 'hupiko' ); ?>">
									<?php foreach ( self::exchange_targets( $order->get_item( $item_id ) ) as $target_id => $target_label ) : ?>
										<option value="<?php echo (int) $target_id; ?>"><?php echo esc_html( $target_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<p>
				<label for="hupiko_return_note"><?php echo esc_html__( 'Description (optional)', 'hupiko' ); ?></label>
				<textarea id="hupiko_return_note" name="note" rows="3" maxlength="1000"></textarea>
			</p>
			<?php if ( self::photos_enabled() ) : ?>
				<p>
					<label for="hupiko_return_photos"><?php echo esc_html__( 'Photo (required for defective/damaged/wrong product returns)', 'hupiko' ); ?></label>
					<input type="file" id="hupiko_return_photos" name="photos[]" multiple accept=".jpg,.jpeg,.png">
					<?php /* translators: 1: max photo count, 2: max size in MB */ ?>
					<small><?php echo esc_html( sprintf( __( 'At most %1$d photos, jpg/png, each up to %2$d MB.', 'hupiko' ), (int) self::PHOTO_MAX_COUNT, (int) ( self::PHOTO_MAX_BYTES / MB_IN_BYTES ) ) ); ?></small>
				</p>
			<?php endif; ?>
			<?php if ( self::needs_iban( $order ) ) : ?>
				<div class="hupiko-return-iban">
				<p>
					<label for="hupiko_return_iban_name"><?php echo esc_html__( 'Account holder full name', 'hupiko' ); ?> <abbr class="required" title="<?php echo esc_attr__( 'required', 'hupiko' ); ?>">*</abbr></label>
					<input type="text" id="hupiko_return_iban_name" name="iban_name" required>
				</p>
				<p>
					<label for="hupiko_return_iban"><?php echo esc_html__( 'IBAN (for refund)', 'hupiko' ); ?> <abbr class="required" title="<?php echo esc_attr__( 'required', 'hupiko' ); ?>">*</abbr></label>
					<input type="text" id="hupiko_return_iban" name="iban" placeholder="TR__ ____ ____ ____ ____ ____ __" required>
				</p>
				</div>
			<?php endif; ?>
			<?php if ( self::credit_enabled() || self::exchange_enabled() ) : ?>
				<?php
				$inline_js = <<<'HUPIKOJS'
( function () {

					var resolution = document.getElementById( "hupiko_return_resolution" );
					if ( ! resolution ) { return; }
					var form = resolution.form;
					function upd() {
						var value = resolution.value || "refund";
						var iban  = form.querySelector( ".hupiko-return-iban" );
						if ( iban ) {
							iban.style.display = "refund" === value ? "" : "none";
							iban.querySelectorAll( "input" ).forEach( function ( el ) { el.required = ( "refund" === value ); } );
						}
						form.querySelectorAll( ".hupiko-exchange-target" ).forEach( function ( el ) {
							el.style.display = "exchange" === value ? "" : "none";
						} );
					}
					resolution.addEventListener( "change", upd );
					upd();
				} )();
HUPIKOJS;
				wp_print_inline_script_tag( $inline_js );
				?>
			<?php endif; ?>
			<p><button type="submit" id="hupiko_return_submit_btn"><?php echo esc_html__( 'Create Return Request', 'hupiko' ); ?></button></p>
			<?php
			$inline_js = <<<'HUPIKOJS'
( function () {

				var s = document.currentScript, f = s && s.closest( "form" );
				if ( ! f ) { return; }
				f.addEventListener( "submit", function () {
					var b = document.getElementById( "hupiko_return_submit_btn" );
					if ( b ) { setTimeout( function () { b.disabled = true; }, 0 ); }
				} );
			} )();
HUPIKOJS;
			wp_print_inline_script_tag( $inline_js );
			?>
			<p><small><?php echo 'instant' === self::share_timing()
				? esc_html__( 'Return shipping cost is covered by us; when you create your request the return shipping details are shown and sent by email.', 'hupiko' )
				: esc_html__( 'Return shipping cost is covered by us. When your request is approved, the shipping details for sending your return will be shared with you.', 'hupiko' ); ?></small></p>
		</form>
		<?php
	}

	private static function authorize( $order ) {
		$guest_key = isset( $_POST['guest_key'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only called from handle_submit() after the hupiko_return_submit nonce check.
		if ( '' !== $guest_key ) {
			return self::verify_guest_access( $order, $guest_key );
		}
		return is_user_logged_in() && $order->get_user_id() === get_current_user_id();
	}

	private static function redirect_back( $order, $code, $extra = array() ) {
		$args      = array_merge( array( 'hupiko_notice' => $code ), $extra );
		$guest_key = isset( $_POST['guest_key'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only called from handle_submit() after the hupiko_return_submit nonce check.
		if ( '' !== $guest_key ) {
			wp_safe_redirect( self::guest_url( $order, $args ) );
		} else {
			wp_safe_redirect( add_query_arg( $args, $order->get_view_order_url() ) . '#hupiko-return' );
		}
		exit;
	}

	public static function handle_submit() {
		if ( ! isset( $_POST['hupiko_return_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['hupiko_return_nonce'] ) ), 'hupiko_return_submit' ) ) {
			wp_die( esc_html__( 'Session could not be verified, please refresh the page and try again.', 'hupiko' ) );
		}
		$order = wc_get_order( isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0 );
		if ( ! $order || ! self::authorize( $order ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		$raw_items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? map_deep( wp_unslash( $_POST['items'] ), 'sanitize_text_field' ) : array();
		$items     = array();
		foreach ( $raw_items as $item_id => $row ) {
			if ( ! empty( $row['selected'] ) ) {
				$items[ absint( $item_id ) ] = array(
					'qty'         => isset( $row['qty'] ) ? absint( $row['qty'] ) : 1,
					'reason'      => isset( $row['reason'] ) ? sanitize_key( $row['reason'] ) : 'vazgectim',
					'exchange_to' => isset( $row['exchange_to'] ) ? absint( $row['exchange_to'] ) : 0,
				);
			}
		}

		$posted_resolution = isset( $_POST['resolution'] ) ? sanitize_key( wp_unslash( $_POST['resolution'] ) ) : 'refund';
		$resolution        = 'refund';
		if ( 'store_credit' === $posted_resolution && self::credit_enabled() ) {
			$resolution = 'store_credit';
		} elseif ( 'exchange' === $posted_resolution && self::exchange_enabled() ) {
			$resolution = 'exchange';
		}

		$iban      = isset( $_POST['iban'] ) ? sanitize_text_field( wp_unslash( $_POST['iban'] ) ) : '';
		$iban_name = isset( $_POST['iban_name'] ) ? sanitize_text_field( wp_unslash( $_POST['iban_name'] ) ) : '';

		if ( 'refund' === $resolution && self::needs_iban( $order ) && ( '' === $iban || '' === $iban_name ) ) {
			self::redirect_back( $order, 'iban_required' );
		}

		if ( self::photos_enabled() ) {
			$has_defect = (bool) array_intersect( wp_list_pluck( $items, 'reason' ), self::defect_reasons() );
			$photo_ok   = self::validate_photos( self::posted_photos(), $has_defect );
			if ( true !== $photo_ok ) {
				self::redirect_back( $order, $photo_ok->get_error_code() );
			}
		}

		$form_token = isset( $_POST['hupiko_form_token'] ) ? sanitize_key( wp_unslash( $_POST['hupiko_form_token'] ) ) : '';
		if ( '' !== $form_token ) {
			$lock_key = 'hupiko_return_lock_' . $form_token;
			if ( ! add_option( $lock_key, time(), '', 'no' ) ) {
				self::redirect_back( $order, 'duplicate' );
			}

			wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'hupiko_return_lock_gc', array( $lock_key ) );
		}

		$order_lock = 'hupiko_return_lock_order_' . $order->get_id();
		if ( ! add_option( $order_lock, time(), '', 'no' ) ) {
			$lock_ts = (int) get_option( $order_lock );
			if ( ! $lock_ts || $lock_ts > time() - MINUTE_IN_SECONDS ) {
				self::redirect_back( $order, 'duplicate' );
			}
			update_option( $order_lock, time(), 'no' );
		}
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'hupiko_return_lock_gc', array( $order_lock ) );

		$result = self::create_request(
			$order,
			$items,
			isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '',
			$iban,
			$iban_name,
			array( 'resolution' => $resolution, 'status_source' => 'customer' )
		);

		delete_option( $order_lock );

		if ( is_wp_error( $result ) ) {

			$data = (array) $result->get_error_data();
			self::redirect_back( $order, $result->get_error_code(), isset( $data['item'] ) ? array( 'hupiko_item' => (int) $data['item'] ) : array() );
		}
		if ( self::photos_enabled() && isset( $_FILES['photos'] ) ) {
			self::attach_photos( $result, self::posted_photos() );
		}
		self::redirect_back( $order, 'received', array( 'hupiko_rid' => (int) $result ) );
	}

	public static function gc_submit_lock( $lock_key ) {
		if ( is_string( $lock_key ) && 0 === strpos( $lock_key, 'hupiko_return_lock_' ) ) {
			delete_option( $lock_key );
		}
	}

	public static function handle_cancel() {
		$return_id = isset( $_GET['return_id'] ) ? absint( wp_unslash( $_GET['return_id'] ) ) : 0;
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'hupiko_return_cancel_' . $return_id ) ) {
			wp_die( esc_html__( 'Session could not be verified.', 'hupiko' ) );
		}
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order || self::CPT !== get_post_type( $return_id ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		$guest_key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$is_owner    = is_user_logged_in() && $order->get_user_id() === get_current_user_id();
		$is_guest_ok = '' !== $guest_key && self::verify_guest_access( $order, $guest_key );
		if ( ! $is_owner && ! $is_guest_ok ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$result = self::cancel_request( $return_id );

		$args = array( 'hupiko_notice' => is_wp_error( $result ) ? $result->get_error_code() : 'withdrawn' );

		if ( $is_guest_ok && ! $is_owner ) {
			wp_safe_redirect( self::guest_url( $order, $args ) );
		} else {
			wp_safe_redirect( add_query_arg( $args, $order->get_view_order_url() ) . '#hupiko-return' );
		}
		exit;
	}

	const PHOTO_MAX_COUNT = 3;
	const PHOTO_MAX_BYTES = 2097152;

	public static function photos_enabled() {
		return 'yes' === get_option( 'hupiko_returns_photos', 'yes' );
	}

	private static function posted_photos() {
		$out = array( 'name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array() );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- only called from handle_submit(), after its nonce check.
		if ( ! isset( $_FILES['photos']['name'] ) || ! is_array( $_FILES['photos']['name'] ) ) {
			return $out;
		}
		$names = map_deep( $_FILES['photos']['name'], 'sanitize_file_name' );
		foreach ( $names as $i => $name ) {
			$out['name'][ $i ]     = is_string( $name ) ? $name : '';
			$out['type'][ $i ]     = isset( $_FILES['photos']['type'][ $i ] ) ? sanitize_mime_type( (string) $_FILES['photos']['type'][ $i ] ) : '';
			$out['tmp_name'][ $i ] = isset( $_FILES['photos']['tmp_name'][ $i ] ) ? sanitize_text_field( (string) $_FILES['photos']['tmp_name'][ $i ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- $_FILES is not slashed by WordPress; unslashing would break Windows temp paths.
			$out['error'][ $i ]    = isset( $_FILES['photos']['error'][ $i ] ) ? absint( $_FILES['photos']['error'][ $i ] ) : UPLOAD_ERR_NO_FILE;
			$out['size'][ $i ]     = isset( $_FILES['photos']['size'][ $i ] ) ? absint( $_FILES['photos']['size'][ $i ] ) : 0;
		}
		// phpcs:enable
		return $out;
	}

	private static function validate_photos( $files, $has_defect_reason ) {

		$names = isset( $files['name'] ) ? array_filter( (array) $files['name'] ) : array();
		if ( ! $names ) {
			return $has_defect_reason
				? new WP_Error( 'photo_required', __( 'You must attach at least 1 photo for defective/damaged/wrong product returns.', 'hupiko' ) )
				: true;
		}
		if ( count( $names ) > self::PHOTO_MAX_COUNT ) {
			/* translators: %d: maximum photo count */
			return new WP_Error( 'photo_count', sprintf( __( 'You can upload at most %d photos.', 'hupiko' ), self::PHOTO_MAX_COUNT ) );
		}
		foreach ( (array) $files['size'] as $size ) {
			if ( (int) $size > self::PHOTO_MAX_BYTES ) {
				return new WP_Error( 'photo_size', __( 'Each photo can be at most 2 MB.', 'hupiko' ) );
			}
		}
		foreach ( $names as $name ) {
			$type = wp_check_filetype( $name, array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png' ) );
			if ( ! $type['ext'] ) {
				return new WP_Error( 'photo_type', __( 'You can only upload jpg and png photos.', 'hupiko' ) );
			}
		}
		return true;
	}

	private static function attach_photos( $return_id, $files ) {
		if ( empty( $files['name'] ) || ! array_filter( (array) $files['name'] ) ) {
			return;
		}

		$ids   = array();
		$count = min( count( (array) $files['name'] ), self::PHOTO_MAX_COUNT );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( empty( $files['name'][ $i ] ) || UPLOAD_ERR_OK !== (int) $files['error'][ $i ] ) {
				continue;
			}
			$single = array(
				'name'     => sanitize_file_name( $files['name'][ $i ] ),
				'type'     => $files['type'][ $i ],
				'tmp_name' => $files['tmp_name'][ $i ],
				'error'    => $files['error'][ $i ],
				'size'     => $files['size'][ $i ],
			);
			$moved = wp_handle_upload( $single, array(
				'test_form' => false,
				'mimes'     => array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png' ),
			) );
			if ( isset( $moved['error'] ) ) {
				/* translators: %s: upload error message */
				self::add_log( $return_id, sprintf( __( 'Photo could not be uploaded: %s', 'hupiko' ), $moved['error'] ) );
				continue;
			}
			$attachment_id = wp_insert_attachment( array(
				'post_mime_type' => $moved['type'],
				/* translators: %d: return request id */
				'post_title'     => sprintf( __( 'Return photo - request %s', 'hupiko' ), self::format_number( $return_id ) ),
				'post_status'    => 'private',
				'post_parent'    => $return_id,
			), $moved['file'], $return_id );
			if ( ! is_wp_error( $attachment_id ) ) {
				wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $moved['file'] ) );
				$ids[] = $attachment_id;
			}
		}
		if ( $ids ) {
			update_post_meta( $return_id, '_photos', $ids );
			/* translators: %d: number of photos added */
			self::add_log( $return_id, sprintf( __( '%d photos added.', 'hupiko' ), count( $ids ) ) );
		}
	}

	private static function fee_share_factor( $order ) {
		$fees = 0.0;
		foreach ( $order->get_items( 'fee' ) as $fee ) {
			$fees += (float) $fee->get_total() + (float) $fee->get_total_tax();
		}
		if ( ! $fees ) {
			return 1.0;
		}
		$base = 0.0;
		foreach ( $order->get_items() as $item ) {
			$base += (float) $item->get_total() + (float) $item->get_total_tax();
		}
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$base += (float) $ship->get_total() + (float) $ship->get_total_tax();
		}
		return $base > 0 ? 1 + $fees / $base : 1.0;
	}

	private static function cumulative_line_refunds( $order, $rows ) {
		$decimals = wc_get_price_decimals();
		$unit     = pow( 10, -$decimals );
		$to_units = function ( $value ) use ( $unit ) {
			return round( round( (float) $value / $unit, 6 ) );
		};

		$prior_qty   = array();
		$prior_money = array();
		foreach ( $order->get_refunds() as $refund ) {
			foreach ( $refund->get_items() as $refund_item ) {
				$item_id = absint( $refund_item->get_meta( '_refunded_item_id' ) );
				$qty     = absint( abs( (float) $refund_item->get_quantity() ) );
				if ( ! $item_id || ! $qty ) {
					continue;
				}
				$money = array( 'total' => abs( (float) $refund_item->get_total() ) );
				$taxes = $refund_item->get_taxes();
				if ( ! empty( $taxes['total'] ) ) {
					foreach ( $taxes['total'] as $tax_id => $tax_value ) {
						$money[ 'tax_' . $tax_id ] = abs( (float) $tax_value );
					}
				}
				if ( array_sum( $money ) < $unit / 2 ) {
					continue;
				}
				$prior_qty[ $item_id ] = ( isset( $prior_qty[ $item_id ] ) ? $prior_qty[ $item_id ] : 0 ) + $qty;
				foreach ( $money as $key => $value ) {
					$prior_money[ $item_id ][ $key ] = ( isset( $prior_money[ $item_id ][ $key ] ) ? $prior_money[ $item_id ][ $key ] : 0.0 ) + $value;
				}
			}
		}

		$line_items = array();
		$parts      = array();
		foreach ( $rows as $row ) {
			$item_id = $row['order_item_id'];
			$item    = $order->get_item( $item_id );
			if ( ! $item ) {
				continue;
			}
			$item_qty = (int) $item->get_quantity();
			$qty      = min( (int) $row['qty'], $item_qty );
			$before   = isset( $prior_qty[ $item_id ] ) ? $prior_qty[ $item_id ] : 0;
			$ratio    = $item_qty > 0 ? min( $item_qty, $before + $qty ) / $item_qty : 0;
			$line_items[ $item_id ] = array(
				'qty'          => $qty,
				'refund_total' => 0,
				'refund_tax'   => array(),
			);
			$sources = array( 'total' => array( (float) $item->get_total(), (float) $order->get_total_refunded_for_item( $item_id ) ) );
			$item_taxes = $item->get_taxes();
			if ( ! empty( $item_taxes['total'] ) ) {
				foreach ( $item_taxes['total'] as $tax_id => $tax_total ) {
					$line_items[ $item_id ]['refund_tax'][ $tax_id ] = 0;
					$sources[ 'tax_' . $tax_id ] = array( (float) $tax_total, (float) $order->get_tax_refunded_for_item( $item_id, $tax_id ) );
				}
			}
			foreach ( $sources as $key => $source ) {
				list( $full, $refunded_all ) = $source;
				$before_money = isset( $prior_money[ $item_id ][ $key ] ) ? $prior_money[ $item_id ][ $key ] : 0.0;
				$cap          = max( 0, $to_units( $full ) - $to_units( $refunded_all ) );
				$exact        = min( $cap, max( 0, ( $full * $ratio - $before_money ) / $unit ) );
				$parts[]      = array(
					'item'  => $item_id,
					'key'   => $key,
					'exact' => $exact,
					'units' => (int) floor( round( $exact, 6 ) ),
				);
			}
		}

		$target = (int) round( round( array_sum( array_column( $parts, 'exact' ) ), 6 ) );
		$short  = $target - array_sum( array_column( $parts, 'units' ) );
		$order_by_remainder = array_keys( $parts );
		usort(
			$order_by_remainder,
			function ( $a, $b ) use ( $parts ) {
				$diff = ( $parts[ $b ]['exact'] - $parts[ $b ]['units'] ) - ( $parts[ $a ]['exact'] - $parts[ $a ]['units'] );
				return abs( $diff ) > 1e-9 ? ( $diff > 0 ? 1 : -1 ) : $a - $b;
			}
		);
		foreach ( $order_by_remainder as $index ) {
			if ( $short <= 0 ) {
				break;
			}
			if ( $parts[ $index ]['exact'] - $parts[ $index ]['units'] > 1e-9 ) {
				++$parts[ $index ]['units'];
				--$short;
			}
		}

		$amount = 0.0;
		foreach ( $parts as $part ) {
			$value   = wc_format_decimal( $part['units'] * $unit, $decimals );
			$amount += (float) $value;
			if ( 'total' === $part['key'] ) {
				$line_items[ $part['item'] ]['refund_total'] = $value;
			} else {
				$line_items[ $part['item'] ]['refund_tax'][ substr( $part['key'], 4 ) ] = $value;
			}
		}
		foreach ( $line_items as $item_id => $line ) {
			$line_items[ $item_id ]['refund_total'] = wc_format_decimal( $line['refund_total'], $decimals );
		}
		return array(
			'line_items' => $line_items,
			'amount'     => $amount,
		);
	}

	public static function refund_breakdown( $return_id, $include_shipping = false ) {
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order ) {
			return new WP_Error( 'no_order', __( 'Order not found.', 'hupiko' ) );
		}
		$cumulative = self::cumulative_line_refunds( $order, self::get_items( $return_id ) );
		$line_items = $cumulative['line_items'];
		$amount     = $cumulative['amount'];
		if ( $include_shipping ) {
			foreach ( $order->get_items( 'shipping' ) as $ship_id => $ship ) {
				$already = (float) $order->get_total_refunded_for_item( $ship_id, 'shipping' );
				$total   = max( 0, (float) $ship->get_total() - $already );
				if ( $total <= 0 ) {
					continue;
				}
				$taxes      = array();
				$ship_taxes = $ship->get_taxes();
				if ( ! empty( $ship_taxes['total'] ) ) {
					foreach ( $ship_taxes['total'] as $tax_id => $tax_total ) {
						$taxes[ $tax_id ] = wc_format_decimal( (float) $tax_total, wc_get_price_decimals() );
						$amount          += (float) $taxes[ $tax_id ];
					}
				}
				$line_items[ $ship_id ] = array(
					'qty'          => 0,
					'refund_total' => wc_format_decimal( $total, wc_get_price_decimals() ),
					'refund_tax'   => $taxes,
				);
				$amount += $total;
			}
		}

		$fee_share = 0.0;
		$fees      = $order->get_items( 'fee' );
		if ( $fees && $amount > 0 ) {
			$base = 0.0;
			foreach ( $order->get_items() as $order_item ) {
				$base += (float) $order_item->get_total() + (float) $order_item->get_total_tax();
			}
			foreach ( $order->get_items( 'shipping' ) as $ship ) {
				$base += (float) $ship->get_total() + (float) $ship->get_total_tax();
			}
			$fee_refunded = 0.0;
			foreach ( $fees as $fee_id => $fee ) {
				$fee_refunded += (float) $order->get_total_refunded_for_item( $fee_id, 'fee' );
				$fee_taxes     = $fee->get_taxes();
				if ( ! empty( $fee_taxes['total'] ) ) {
					foreach ( array_keys( $fee_taxes['total'] ) as $tax_id ) {
						$fee_refunded += (float) $order->get_tax_refunded_for_item( $fee_id, $tax_id, 'fee' );
					}
				}
			}
			$remaining_base = $base - ( (float) $order->get_total_refunded() - $fee_refunded );
			if ( $remaining_base > 0.005 ) {
				$ratio = $amount >= $remaining_base - 0.01 ? 1.0 : $amount / $remaining_base;
				foreach ( $fees as $fee_id => $fee ) {
					$remaining_fee = (float) $fee->get_total() - (float) $order->get_total_refunded_for_item( $fee_id, 'fee' );
					$share         = 1.0 === $ratio ? $remaining_fee : (float) wc_format_decimal( $remaining_fee * $ratio, wc_get_price_decimals() );
					$taxes         = array();
					$tax_sum       = 0.0;
					$fee_taxes     = $fee->get_taxes();
					if ( ! empty( $fee_taxes['total'] ) ) {
						foreach ( $fee_taxes['total'] as $tax_id => $tax_total ) {
							$remaining_tax = (float) $tax_total - (float) $order->get_tax_refunded_for_item( $fee_id, $tax_id, 'fee' );
							$tax_share     = 1.0 === $ratio ? $remaining_tax : (float) wc_format_decimal( $remaining_tax * $ratio, wc_get_price_decimals() );
							if ( abs( $tax_share ) >= 0.005 ) {
								$taxes[ $tax_id ] = wc_format_decimal( $tax_share, wc_get_price_decimals() );
								$tax_sum         += $tax_share;
							}
						}
					}
					if ( abs( $share ) < 0.005 && ! $taxes ) {
						continue;
					}
					$line_items[ $fee_id ] = array(
						'qty'          => 0,
						'refund_total' => wc_format_decimal( $share, wc_get_price_decimals() ),
						'refund_tax'   => $taxes,
					);
					$fee_share += $share + $tax_sum;
				}
				$amount += $fee_share;
			}
		}
		return array(
			'order'      => $order,
			'line_items' => $line_items,
			'amount'     => wc_format_decimal( $amount, wc_get_price_decimals() ),
			'fee_share'  => wc_format_decimal( $fee_share, wc_get_price_decimals() ),
		);
	}

	public static function is_full_order_return( $return_id ) {
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order ) {
			return false;
		}
		$this_return = array();
		foreach ( self::get_items( $return_id ) as $row ) {
			$this_return[ $row['order_item_id'] ] = $row['qty'];
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			$covered = absint( abs( $order->get_qty_refunded_for_item( $item_id ) ) )
				+ ( isset( $this_return[ $item_id ] ) ? $this_return[ $item_id ] : 0 );
			if ( $covered < $item->get_quantity() ) {
				return false;
			}
		}
		return true;
	}

	private static $suppress_wc_refund_mail = false;

	public static function filter_wc_refund_mail( $enabled ) {
		return self::$suppress_wc_refund_mail ? false : $enabled;
	}

	private static function create_refund_silently( $args ) {
		self::$suppress_wc_refund_mail = true;
		try {
			return wc_create_refund( $args );
		} finally {
			self::$suppress_wc_refund_mail = false;
		}
	}

	public static function process_refund( $return_id, $mode, $restock = false, $include_shipping = false ) {
		if ( 'none' === $mode ) {
			return __( 'No refund record was created (to be processed manually).', 'hupiko' );
		}

		$existing_refund = absint( get_post_meta( $return_id, '_refund_id', true ) );
		if ( $existing_refund ) {
			/* translators: %d: existing WooCommerce refund id */
			return new WP_Error( 'refund_exists', sprintf( __( 'A refund record has already been created for this request (WC refund #%d). A second refund will not be issued; if needed, manage it from the WooCommerce order screen.', 'hupiko' ), $existing_refund ) );
		}
		$breakdown = self::refund_breakdown( $return_id, $include_shipping );
		if ( is_wp_error( $breakdown ) ) {
			return $breakdown;
		}
		if ( (float) $breakdown['amount'] <= 0 ) {
			return new WP_Error( 'zero_amount', __( 'The refund amount could not be calculated (the lines may have already been refunded).', 'hupiko' ) );
		}
		$refund = self::create_refund_silently( array(
			'order_id'       => $breakdown['order']->get_id(),
			'amount'         => $breakdown['amount'],
			/* translators: %d: return request id */
			'reason'         => sprintf( __( 'Hupiko return request %s', 'hupiko' ), self::format_number( $return_id ) ),
			'line_items'     => $breakdown['line_items'],
			'refund_payment' => ( 'gateway' === $mode ),
			'restock_items'  => (bool) $restock,
		) );
		if ( is_wp_error( $refund ) ) {
			/* translators: %s: error message */
			return new WP_Error( 'refund_failed', sprintf( __( 'Refund failed: %s', 'hupiko' ), $refund->get_error_message() ) );
		}
		update_post_meta( $return_id, '_refund_id', $refund->get_id() );
		update_post_meta( $return_id, '_refund_mode', $mode );
		$summary = sprintf(
			/* translators: 1: amount, 2: destination (payment method / external), 3: restock suffix, 4: shipping suffix */
			__( '%1$s refunded (%2$s%3$s%4$s).', 'hupiko' ),
			wp_strip_all_tags( wc_price( $breakdown['amount'], array( 'currency' => $breakdown['order']->get_currency() ) ) ),
			'gateway' === $mode ? __( 'to payment method', 'hupiko' ) : __( 'externally/bank transfer', 'hupiko' ),
			$restock ? __( ', stock restored', 'hupiko' ) : '',
			$include_shipping ? __( ', shipping cost included', 'hupiko' ) : ''
		);
		/* translators: 1: summary, 2: WC refund id */
		self::add_log( $return_id, sprintf( __( 'Refund: %1$s (WC refund #%2$d)', 'hupiko' ), $summary, $refund->get_id() ) );
		return $summary;
	}

	public static function process_store_credit( $return_id, $restock = false, $include_shipping = false ) {

		$existing = (string) get_post_meta( $return_id, '_coupon_code', true );
		if ( '' !== $existing ) {
			/* translators: %s: existing coupon code */
			return new WP_Error( 'coupon_exists', sprintf( __( 'A coupon has already been generated for this request (%s). A second coupon will not be issued; if needed, manage the coupon from WooCommerce > Coupons.', 'hupiko' ), $existing ) );
		}
		$breakdown = self::refund_breakdown( $return_id, $include_shipping );
		if ( is_wp_error( $breakdown ) ) {
			return $breakdown;
		}
		if ( (float) $breakdown['amount'] <= 0 ) {
			return new WP_Error( 'zero_amount', __( 'The coupon amount could not be calculated (the lines may have already been refunded).', 'hupiko' ) );
		}
		$order  = $breakdown['order'];
		$bonus  = self::credit_bonus();
		$total  = wc_format_decimal( (float) $breakdown['amount'] * ( 1 + $bonus / 100 ), wc_get_price_decimals() );
		$expiry = self::credit_expiry_days();
		$coupon = Hupiko_Coupons::create_return_coupon(
			$total,
			$expiry,
			$order->get_billing_email(),
			/* translators: 1: return request id, 2: order number */
			sprintf( __( 'Hupiko return request %1$s store coupon (order #%2$s)', 'hupiko' ), self::format_number( $return_id ), $order->get_order_number() )
		);
		if ( is_wp_error( $coupon ) ) {
			/* translators: %s: error message */
			return new WP_Error( 'coupon_failed', sprintf( __( 'Coupon could not be generated: %s', 'hupiko' ), $coupon->get_error_message() ) );
		}
		$coupon->update_meta_data( '_hupiko_return_id', $return_id );
		$coupon->save();

		$line_items = array();
		foreach ( $breakdown['line_items'] as $item_id => $row ) {
			if ( ! empty( $row['qty'] ) ) {
				$line_items[ $item_id ] = array( 'qty' => $row['qty'], 'refund_total' => 0 );
			}
		}
		/* translators: 1: return request id, 2: coupon code */
		$refund = self::create_refund_silently( array(
			'order_id'       => $order->get_id(),
			'amount'         => 0,
			/* translators: 1: return request number, 2: coupon code */
			'reason'         => sprintf( __( 'Hupiko return request %1$s - store coupon %2$s (no money movement)', 'hupiko' ), self::format_number( $return_id ), $coupon->get_code() ),
			'line_items'     => $line_items,
			'refund_payment' => false,
			'restock_items'  => (bool) $restock,
		) );
		if ( is_wp_error( $refund ) ) {

			$coupon->delete( true );
			/* translators: %s: error message */
			return new WP_Error( 'refund_failed', sprintf( __( 'The 0 TL refund record could not be created: %s', 'hupiko' ), $refund->get_error_message() ) );
		}

		update_post_meta( $return_id, '_refund_id', $refund->get_id() );
		update_post_meta( $return_id, '_refund_mode', 'coupon' );
		update_post_meta( $return_id, '_coupon_id', $coupon->get_id() );
		update_post_meta( $return_id, '_coupon_code', $coupon->get_code() );
		update_post_meta( $return_id, '_coupon_amount', $total );
		update_post_meta( $return_id, '_coupon_expires', $expiry > 0 ? gmdate( 'Y-m-d', strtotime( '+' . $expiry . ' days' ) ) : '' );

		$summary = sprintf(
			/* translators: 1: coupon amount, 2: coupon code, 3: bonus text, 4: restock suffix, 5: shipping suffix */
			__( 'A store coupon worth %1$s was issued: %2$s (%3$s%4$s%5$s).', 'hupiko' ),
			wp_strip_all_tags( wc_price( $total, array( 'currency' => $order->get_currency() ) ) ),
			$coupon->get_code(),
			/* translators: %d: bonus percentage */
			$bonus > 0 ? sprintf( __( '%d%% bonus included', 'hupiko' ), $bonus ) : __( 'no bonus', 'hupiko' ),
			$restock ? __( ', stock restored', 'hupiko' ) : '',
			$include_shipping ? __( ', shipping cost included', 'hupiko' ) : ''
		);
		/* translators: 1: summary, 2: WC refund id */
		self::add_log( $return_id, sprintf( __( 'Store coupon: %1$s (0 TL quantity WC refund record #%2$d)', 'hupiko' ), $summary, $refund->get_id() ) );
		/* translators: 1: return request id, 2: coupon code */
		$order->add_order_note( sprintf( __( 'Hupiko: a store coupon was generated for return request %1$s (%2$s); a 0 TL quantity refund record was opened.', 'hupiko' ), self::format_number( $return_id ), $coupon->get_code() ) );
		return $summary;
	}

	public static function exchange_breakdown( $return_id ) {
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order ) {
			return new WP_Error( 'no_order', __( 'Order not found.', 'hupiko' ) );
		}
		$rows       = array();
		$difference = 0.0;
		$factor     = self::fee_share_factor( $order );
		foreach ( self::get_items( $return_id ) as $row ) {
			$item = $order->get_item( $row['order_item_id'] );
			if ( ! $item ) {
				continue;
			}
			$qty        = min( (int) $row['qty'], max( 1, (int) $item->get_quantity() ) );
			$paid_unit  = $item->get_quantity() > 0 ? $factor * ( (float) $item->get_total() + (float) $item->get_total_tax() ) / $item->get_quantity() : 0.0;
			$target_id  = isset( $row['exchange_to'] ) ? (int) $row['exchange_to'] : 0;
			$product_id = $target_id ? $target_id : ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
			$product    = wc_get_product( $product_id );
			if ( ! $product || ! $product->is_in_stock() ) {
				/* translators: %s: product name */
				return new WP_Error( 'target_unavailable', sprintf( __( 'The exchange product for "%s" is no longer available/in stock.', 'hupiko' ), $row['name'] ) );
			}
			$new_unit    = $target_id ? (float) wc_get_price_including_tax( $product ) : $paid_unit;
			$rows[]      = array(
				'order_item_id' => (int) $row['order_item_id'],
				'product'       => $product,
				'name'          => $row['name'],
				'label'         => isset( $row['exchange_label'] ) ? $row['exchange_label'] : __( 'Exchange for a new one', 'hupiko' ),
				'qty'           => $qty,
				'paid_unit'     => $paid_unit,
				'new_unit'      => $new_unit,
			);
			$difference += ( $new_unit - $paid_unit ) * $qty;
		}
		if ( ! $rows ) {
			return new WP_Error( 'no_items', __( 'Exchange items not found.', 'hupiko' ) );
		}
		return array(
			'order'      => $order,
			'rows'       => $rows,
			'difference' => round( $difference, wc_get_price_decimals() ),
		);
	}

	public static function process_exchange( $return_id, $restock = false, $reduce_stock = true, $source = '' ) {
		if ( 'exchange' === get_post_meta( $return_id, '_refund_mode', true ) ) {
			return new WP_Error( 'exchange_exists', __( 'Exchange has already been processed for this request.', 'hupiko' ) );
		}
		$breakdown = self::exchange_breakdown( $return_id );
		if ( is_wp_error( $breakdown ) ) {
			return $breakdown;
		}
		$order      = $breakdown['order'];
		$difference = (float) $breakdown['difference'];
		$currency   = array( 'currency' => $order->get_currency() );

		$line_items = array();
		foreach ( self::get_items( $return_id ) as $row ) {
			$line_items[ $row['order_item_id'] ] = array( 'qty' => (int) $row['qty'], 'refund_total' => 0 );
		}
		$refund = self::create_refund_silently( array(
			'order_id'       => $order->get_id(),
			/* translators: %d: return request id */
			'reason'         => sprintf( __( 'Hupiko return request %s - exchange (quantity record; no money movement)', 'hupiko' ), self::format_number( $return_id ) ),
			'amount'         => 0,
			'line_items'     => $line_items,
			'refund_payment' => false,
			'restock_items'  => (bool) $restock,
		) );
		if ( is_wp_error( $refund ) ) {
			/* translators: %s: error message */
			return new WP_Error( 'refund_failed', sprintf( __( 'Refund record could not be created: %s', 'hupiko' ), $refund->get_error_message() ) );
		}

		$stock_notes = array();
		$stock_items = array();
		$reduced_any = false;
		$managed_any = false;
		foreach ( $breakdown['rows'] as $row ) {
			$product = $row['product'];
			$managed = (bool) $product->managing_stock();
			$reduced = false;
			if ( $reduce_stock && $managed ) {
				$result  = wc_update_product_stock( $product, $row['qty'], 'decrease' );
				$reduced = false !== $result && null !== $result;
				if ( $reduced ) {
					$stock_notes[] = $product->get_name() . ' x' . (int) $row['qty'];
				}
			}
			$managed_any   = $managed_any || $managed;
			$reduced_any   = $reduced_any || $reduced;
			$stock_items[] = array(
				'order_item_id' => (int) $row['order_item_id'],
				'product_id'    => (int) $product->get_id(),
				'qty'           => (int) $row['qty'],
				'managed'       => $managed,
				'reduced'       => $reduced,
			);
		}
		if ( ! $reduce_stock ) {
			$stock_decision = 'skipped';
		} elseif ( $reduced_any ) {
			$stock_decision = 'reduced';
		} elseif ( $managed_any ) {
			$stock_decision = 'failed';
		} else {
			$stock_decision = 'not_managed';
		}
		update_post_meta( $return_id, '_exchange_stock', array(
			'decision'  => $stock_decision,
			'requested' => (bool) $reduce_stock,
			'source'    => self::status_source( $source ),
			'at'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'items'     => $stock_items,
		) );

		update_post_meta( $return_id, '_refund_id', $refund->get_id() );
		update_post_meta( $return_id, '_refund_mode', 'exchange' );
		update_post_meta( $return_id, '_exchange_difference', (string) $difference );

		$bk_pushed = false;
		if ( class_exists( 'Hupiko_Shipping' ) && 'basitkargo' === Hupiko_Shipping::provider() ) {
			Hupiko_Shipping::bk_send_exchange_webhook( $return_id, $order, $breakdown['rows'] );
			$bk_pushed = true;
		}

		/* translators: %d: number of exchange lines */
		$summary = sprintf( __( 'Exchange approved (%d lines); shipment will be made without creating an order', 'hupiko' ), count( $breakdown['rows'] ) );
		if ( $difference > 0 ) {
			/* translators: %s: price difference amount */
			$summary .= sprintf( __( '; price difference %s is collected from the customer manually (e.g. bank transfer)', 'hupiko' ), wp_strip_all_tags( wc_price( $difference, $currency ) ) );
		} elseif ( $difference < 0 ) {
			/* translators: %s: price difference amount */
			$summary .= sprintf( __( '; price difference %s is paid back to the customer manually (e.g. bank transfer to their IBAN)', 'hupiko' ), wp_strip_all_tags( wc_price( -$difference, $currency ) ) );
		}
		if ( $bk_pushed ) {
			$summary .= __( '; the shipment was sent to the Basit Kargo panel', 'hupiko' );
		}
		if ( $stock_notes ) {
			/* translators: %s: product list */
			$summary .= sprintf( __( '; outgoing stock reduced (%s)', 'hupiko' ), implode( ', ', $stock_notes ) );
		} elseif ( ! $reduce_stock ) {
			$summary .= __( '; outgoing stock left unchanged (admin choice)', 'hupiko' );
		}
		$summary .= ( $restock ? __( '; stock restored', 'hupiko' ) : '' ) . '.';
		/* translators: 1: summary, 2: WC refund id */
		self::add_log( $return_id, sprintf( __( 'Exchange: %1$s (WC refund record #%2$d)', 'hupiko' ), $summary, $refund->get_id() ) );
		/* translators: %d: return request id */
		$order->add_order_note( sprintf( __( 'Hupiko: return request %s completed with exchange (no order created; shipment tracked on the request).', 'hupiko' ), self::format_number( $return_id ) ) );
		return $summary;
	}

	public static function set_exchange_tracking( $return_id, array $fields, $source = '' ) {
		$current = get_post_meta( $return_id, '_exchange_tracking', true );
		$current = is_array( $current ) ? $current : array();
		$clean   = array(
			'carrier'         => sanitize_text_field( isset( $fields['carrier'] ) ? $fields['carrier'] : '' ),
			'tracking_number' => sanitize_text_field( isset( $fields['tracking_number'] ) ? $fields['tracking_number'] : '' ),
			'tracking_link'   => esc_url_raw( isset( $fields['tracking_link'] ) ? $fields['tracking_link'] : '' ),
			'date'            => sanitize_text_field( isset( $fields['date'] ) ? $fields['date'] : current_time( 'Y-m-d' ) ),
		);
		if ( '' === $clean['tracking_number'] ) {
			return false;
		}
		$changed = ! isset( $current['tracking_number'] ) || $current['tracking_number'] !== $clean['tracking_number'];

		if ( $changed ) {
			$clean['saved_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		} elseif ( ! empty( $current['saved_at'] ) ) {
			$clean['saved_at'] = (string) $current['saved_at'];
		}
		update_post_meta( $return_id, '_exchange_tracking', $clean );

		wp_update_post( array( 'ID' => $return_id ) );
		if ( ! $changed ) {
			return false;
		}
		/* translators: 1: carrier, 2: tracking number, 3: optional source suffix */
		self::add_log( $return_id, sprintf( __( 'Exchange shipment tracking saved: %1$s %2$s%3$s', 'hupiko' ), $clean['carrier'], $clean['tracking_number'], '' !== $source ? ' (' . $source . ')' : '' ) );
		if ( self::is_migrated( $return_id ) ) {
			self::add_log( $return_id, __( 'Shipment email not sent: this request was migrated from the old plugin, automatic notifications are disabled for it.', 'hupiko' ) );
		} else {
			self::send_exchange_tracking_email( $return_id, $clean );
		}
		return true;
	}

	private static function send_exchange_tracking_email( $return_id, array $tracking ) {
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order || ! $order->get_billing_email() ) {
			return;
		}
		$no   = $order->get_order_number();
		$link = $tracking['tracking_link'];
		if ( '' === $link && class_exists( 'Hupiko_Shipping' ) ) {
			$link = (string) Hupiko_Shipping::tracking_url_for_carrier( $tracking['carrier'], $tracking['tracking_number'] );
		}
		/* translators: %s: order number */
		$subject = sprintf( __( 'Your exchange product has been shipped - Order #%s', 'hupiko' ), $no );
		/* translators: 1: order number, 2: return request id, 3: carrier, 4: tracking number, 5: optional tracking link line */
		$body = sprintf(
			__( "Hello,\n\nThe exchange product for your return request (request no: %2\$s) on order #%1\$s has been shipped.\n\nCarrier: %3\$s\nTracking no: %4\$s%5\$s", 'hupiko' ),
			$no,
			self::format_number( $return_id ),
			'' !== $tracking['carrier'] ? $tracking['carrier'] : '-',
			$tracking['tracking_number'],
			/* translators: %s: tracking link */
			'' !== $link ? "\n" . sprintf( __( 'Tracking link: %s', 'hupiko' ), $link ) : ''
		);
		wp_mail( $order->get_billing_email(), $subject, $body );
	}

	public static function validate_transition( $return_id, $new_status ) {
		$current = self::get_status( $return_id );
		if ( ! isset( self::TRANSITIONS[ $current ] ) || ! in_array( $new_status, self::TRANSITIONS[ $current ], true ) ) {
			/* translators: 1: current status label, 2: target status label */
			return new WP_Error( 'invalid_transition', sprintf( __( 'Cannot transition from "%1$s" to "%2$s".', 'hupiko' ), self::status_label( $current ), self::status_label( $new_status ) ) );
		}
		return true;
	}

	public static function set_status( $return_id, $new_status, $note = '', $source = '' ) {
		$current = self::get_status( $return_id );
		$valid   = self::validate_transition( $return_id, $new_status );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( 'rejected' === $new_status && '' === trim( $note ) ) {
			return new WP_Error( 'reason_required', __( 'A rejection reason is required (shown to the customer).', 'hupiko' ) );
		}

		if ( 'requested' === $new_status && in_array( $current, array( 'rejected', 'cancelled' ), true ) ) {
			$order_check = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );

			$available   = $order_check ? self::returnable_items( $order_check, true ) : array();
			foreach ( self::get_items( $return_id ) as $row ) {
				$remaining = isset( $available[ $row['order_item_id'] ] ) ? $available[ $row['order_item_id'] ]['remaining'] : 0;
				if ( $row['qty'] > $remaining ) {
					/* translators: %s: product name */
					return new WP_Error( 'qty_taken', sprintf( __( 'The quantity of "%s" has meanwhile been used in another request/refund - the request cannot be reopened.', 'hupiko' ), $row['name'] ) );
				}
			}
		}

		self::write_status( $return_id, $new_status, $source );
		if ( 'requested' === $new_status && 'rejected' === $current ) {
			delete_post_meta( $return_id, '_reject_reason' );
		}
		if ( 'rejected' === $new_status ) {
			update_post_meta( $return_id, '_reject_reason', sanitize_textarea_field( $note ) );
		}
		self::add_log( $return_id, sprintf( '%1$s -> %2$s%3$s', self::status_label( $current ), self::status_label( $new_status ), '' !== trim( $note ) ? ' (' . $note . ')' : '' ) );

		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( $order ) {
			/* translators: 1: return request id, 2: lowercase status label */
			$order->add_order_note( sprintf( __( 'Hupiko: return request %1$s %2$s.', 'hupiko' ), self::format_number( $return_id ), mb_strtolower( self::status_label( $new_status ) ) ) );

			self::cancel_queued_email( $return_id, true );

			$backward   = array(
				'completed' => array( 'received', 'awaiting' ),
				'received'  => array( 'awaiting' ),
			);
			$corrective = ( 'requested' === $new_status )
				|| ( isset( $backward[ $current ] ) && in_array( $new_status, $backward[ $current ], true ) )

				|| ( 'cancelled' === $new_status );
			if ( ! $corrective ) {
				if ( self::is_migrated( $return_id ) ) {

					self::add_log( $return_id, __( 'Customer email not sent: this request was migrated from the old plugin, automatic notifications are disabled for it.', 'hupiko' ) );
				} else {
					self::queue_status_email( $return_id, $new_status, $note );
				}
			}
		}
		return true;
	}

	const NOTIFY_BUFFER = 120;

	private static function queue_status_email( $return_id, $status, $note ) {
		update_post_meta( $return_id, '_pending_email', array(
			'status' => $status,
			'note'   => (string) $note,
			'due'    => time() + self::NOTIFY_BUFFER,
		) );
		wp_schedule_single_event( time() + self::NOTIFY_BUFFER, 'hupiko_return_notify', array( (int) $return_id ) );
		/* translators: 1: status label, 2: minutes */
		self::add_log( $return_id, sprintf( __( 'Customer email queued (%1$s): will be sent in %2$d min; if the status is reverted within this time it will not be sent.', 'hupiko' ), self::status_label( $status ), self::NOTIFY_BUFFER / MINUTE_IN_SECONDS ) );
	}

	private static function cancel_queued_email( $return_id, $log = false ) {
		$pending = get_post_meta( $return_id, '_pending_email', true );
		if ( ! is_array( $pending ) ) {
			return;
		}
		delete_post_meta( $return_id, '_pending_email' );
		wp_clear_scheduled_hook( 'hupiko_return_notify', array( (int) $return_id ) );
		if ( $log ) {
			/* translators: %s: status label */
			self::add_log( $return_id, sprintf( __( 'Pending customer email cancelled (%s): status changed.', 'hupiko' ), self::status_label( $pending['status'] ) ) );
		}
	}

	public static function send_queued_email( $return_id ) {
		$pending = get_post_meta( $return_id, '_pending_email', true );
		if ( ! is_array( $pending ) ) {
			return;
		}
		delete_post_meta( $return_id, '_pending_email' );
		if ( self::get_status( $return_id ) !== $pending['status'] ) {
			/* translators: 1: queued status label, 2: current status label */
			self::add_log( $return_id, sprintf( __( 'Pending email not sent: status changed meanwhile (%1$s -> %2$s).', 'hupiko' ), self::status_label( $pending['status'] ), self::status_label( self::get_status( $return_id ) ) ) );
			return;
		}
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( $order ) {
			self::send_status_email( $order, $return_id, $pending['status'], $pending['note'] );

			do_action( 'hupiko_return_customer_notified', $return_id, $pending['status'], $order );
		}
	}

	public static function update_resolution( $return_id, $resolution, array $targets = array() ) {
		$resolution = isset( self::RESOLUTIONS[ $resolution ] ) ? $resolution : 'refund';
		if ( 'store_credit' === $resolution && ! self::credit_enabled() ) {
			return new WP_Error( 'credit_disabled', __( 'Store credit is turned off in the settings.', 'hupiko' ) );
		}
		if ( 'exchange' === $resolution && ! self::exchange_enabled() ) {
			return new WP_Error( 'exchange_disabled', __( 'Exchange is turned off in the settings.', 'hupiko' ) );
		}

		$old   = self::get_resolution( $return_id );
		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order ) {
			return new WP_Error( 'no_order', __( 'Order not found.', 'hupiko' ) );
		}

		$rows    = self::get_items( $return_id );
		$changed = $old !== $resolution;
		$detail  = array();
		foreach ( $rows as $i => $row ) {
			$item_id = (int) $row['order_item_id'];
			if ( 'exchange' === $resolution ) {
				$target  = isset( $targets[ $item_id ] ) ? absint( $targets[ $item_id ] ) : 0;
				$allowed = self::exchange_targets( $order->get_item( $item_id ) );
				if ( isset( $allowed[ $target ] ) ) {
					$label = $allowed[ $target ];
				} else {

					$alt = $target ? wc_get_product( $target ) : false;
					if ( ! $alt || ! $alt->is_purchasable() || ! $alt->is_in_stock() ) {
						/* translators: %s: product name */
						return new WP_Error( 'bad_exchange_target', sprintf( __( 'The selected exchange target for "%s" is invalid or out of stock.', 'hupiko' ), $row['name'] ) );
					}
					$label = $alt->get_name();
				}
				if ( ! isset( $row['exchange_to'] ) || (int) $row['exchange_to'] !== $target ) {
					$changed = true;
				}
				$rows[ $i ]['exchange_to']    = $target;
				$rows[ $i ]['exchange_label'] = $label;
				$detail[] = $row['name'] . ' -> ' . $label;
			} elseif ( isset( $row['exchange_to'] ) || isset( $row['exchange_label'] ) ) {
				unset( $rows[ $i ]['exchange_to'], $rows[ $i ]['exchange_label'] );
				$changed = true;
			}
		}
		if ( ! $changed ) {
			return 0;
		}

		update_post_meta( $return_id, '_items', array_values( $rows ) );
		update_post_meta( $return_id, '_resolution', $resolution );

		wp_update_post( array( 'ID' => $return_id ) );
		/* translators: 1: old resolution label, 2: new resolution label, 3: optional exchange target list */
		self::add_log( $return_id, sprintf( __( 'Resolution preference changed by admin: %1$s -> %2$s%3$s', 'hupiko' ), self::resolution_label( $old ), self::resolution_label( $resolution ), $detail ? ' (' . implode( ', ', $detail ) . ')' : '' ) );
		return 1;
	}

	public static function update_details( $return_id, $iban, $iban_name ) {
		$fields = array(
			'_iban'      => array( 'IBAN', sanitize_text_field( $iban ) ),
			'_iban_name' => array( __( 'IBAN account holder', 'hupiko' ), sanitize_text_field( $iban_name ) ),
		);
		$changed = 0;
		foreach ( $fields as $meta_key => $pair ) {
			list( $label, $new_value ) = $pair;
			$old_value = (string) get_post_meta( $return_id, $meta_key, true );
			if ( $new_value === $old_value ) {
				continue;
			}
			if ( '' === $new_value ) {
				delete_post_meta( $return_id, $meta_key );
			} else {
				update_post_meta( $return_id, $meta_key, $new_value );
			}
			/* translators: 1: field label, 2: old value, 3: new value */
			self::add_log( $return_id, sprintf( __( '%1$s updated: "%2$s" -> "%3$s"', 'hupiko' ), $label, $old_value, $new_value ) );
			$changed++;
		}
		if ( $changed ) {

			wp_update_post( array( 'ID' => $return_id ) );
		}
		return $changed;
	}

	public static function update_items( $return_id, $items, $source ) {
		$status = self::get_status( $return_id );
		if ( ! in_array( $status, array( 'requested', 'awaiting', 'received' ), true ) ) {
			return new WP_Error( 'invalid_status', __( 'Items can only be edited while the request is in the requested, approved or received status.', 'hupiko' ) );
		}
		if ( ! is_array( $items ) || ! $items ) {
			return new WP_Error( 'empty_items', __( 'Send at least one item; to empty the request entirely, cancel it instead.', 'hupiko' ) );
		}

		$order = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		if ( ! $order ) {
			return new WP_Error( 'invalid_item', __( 'Order not found.', 'hupiko' ) );
		}

		$taken   = self::requested_quantities( $order->get_id() );
		$current = array();
		$own     = ! get_post_meta( $return_id, '_refund_id', true );
		foreach ( self::get_items( $return_id ) as $row ) {
			$item_id             = (int) $row['order_item_id'];
			$current[ $item_id ] = $row;
			if ( $own ) {
				$taken[ $item_id ] = max( 0, ( isset( $taken[ $item_id ] ) ? $taken[ $item_id ] : 0 ) - (int) $row['qty'] );
			}
		}

		$reasons = self::reasons();
		$clean   = array();
		foreach ( $items as $entry ) {
			$item_id    = isset( $entry['order_item_id'] ) ? absint( $entry['order_item_id'] ) : 0;
			$qty        = isset( $entry['qty'] ) ? (int) $entry['qty'] : 0;
			$order_item = $item_id ? $order->get_item( $item_id ) : false;

			if ( ! $order_item instanceof WC_Order_Item_Product || (int) $order_item->get_order_id() !== (int) $order->get_id() || $qty < 1 || isset( $clean[ $item_id ] ) ) {
				return new WP_Error( 'invalid_item', __( 'Invalid item: rows must belong to the order, quantities must be at least 1 and each row may appear only once.', 'hupiko' ) );
			}
			$remaining = $order_item->get_quantity()
				- absint( abs( $order->get_qty_refunded_for_item( $item_id ) ) )
				- ( isset( $taken[ $item_id ] ) ? $taken[ $item_id ] : 0 );
			if ( $remaining < 1 ) {
				/* translators: %s: product name */
				return new WP_Error( 'qty_taken', sprintf( __( 'The quantity of "%s" is fully used by another request/refund.', 'hupiko' ), $order_item->get_name() ) );
			}
			if ( $qty > $remaining ) {
				/* translators: 1: product name, 2: available quantity */
				return new WP_Error( 'qty_exceeds_order', sprintf( __( 'Available quantity for "%1$s": %2$d.', 'hupiko' ), $order_item->get_name(), $remaining ) );
			}
			if ( isset( $current[ $item_id ] ) ) {
				$row        = $current[ $item_id ];
				$row['qty'] = $qty;
			} else {
				$row = array(
					'order_item_id' => $item_id,
					'name'          => $order_item->get_name(),
					'qty'           => $qty,
					'reason'        => isset( $entry['reason'], $reasons[ $entry['reason'] ] ) ? $entry['reason'] : '',
				);
			}
			$clean[ $item_id ] = $row;
		}
		$clean = array_values( $clean );

		if ( $clean == array_values( $current ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- alan sırası aynı kalıptan gelir, gevşek eşitlik yeterli
			return true;
		}

		$summarize = static function ( $rows ) {
			$parts = array();
			foreach ( $rows as $row ) {
				$parts[] = $row['name'] . ' × ' . (int) $row['qty'];
			}
			return implode( ', ', $parts );
		};
		update_post_meta( $return_id, '_items', $clean );
		/* translators: 1: who edited (panel/administrator), 2: old item list, 3: new item list */
		self::add_log( $return_id, sprintf( __( 'Items edited (%1$s): %2$s -> %3$s', 'hupiko' ), $source, $summarize( array_values( $current ) ), $summarize( $clean ) ) );

		wp_update_post( array( 'ID' => $return_id ) );
		return true;
	}

	public static function handle_update_details() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko_return_update' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		$return_id = isset( $_POST['return_id'] ) ? absint( wp_unslash( $_POST['return_id'] ) ) : 0;
		if ( self::CPT !== get_post_type( $return_id ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		if ( isset( $_POST['resolution'] ) ) {
			$targets = array();
			if ( isset( $_POST['resolution_target'] ) && is_array( $_POST['resolution_target'] ) ) {
				$custom = isset( $_POST['resolution_target_custom'] ) && is_array( $_POST['resolution_target_custom'] )
					? array_map( 'absint', wp_unslash( $_POST['resolution_target_custom'] ) ) : array();
				foreach ( array_map( 'sanitize_text_field', wp_unslash( $_POST['resolution_target'] ) ) as $item_id => $target ) {

					if ( '__custom__' === $target ) {
						$target = isset( $custom[ $item_id ] ) ? $custom[ $item_id ] : 0;
					}
					$targets[ absint( $item_id ) ] = absint( $target );
				}
			}
			$result = self::update_resolution( $return_id, sanitize_key( wp_unslash( $_POST['resolution'] ) ), $targets );
			$args   = array( 'page' => 'hupiko-returns', 'return_id' => $return_id );
			if ( is_wp_error( $result ) ) {
				$args = array_merge( $args, self::admin_flash_error( $result->get_error_message() ) );
			} else {
				$args['hupiko_done'] = $result ? 'updated' : 'nochange';
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( isset( $_POST['exchange_tracking_number'] ) ) {

			$carrier = isset( $_POST['exchange_carrier'] ) ? sanitize_text_field( wp_unslash( $_POST['exchange_carrier'] ) ) : '';
			if ( '__other__' === $carrier ) {
				$carrier = isset( $_POST['exchange_carrier_other'] ) ? sanitize_text_field( wp_unslash( $_POST['exchange_carrier_other'] ) ) : '';
			}
			$changed = self::set_exchange_tracking( $return_id, array(
				'carrier'         => $carrier,
				'tracking_number' => sanitize_text_field( wp_unslash( $_POST['exchange_tracking_number'] ) ),
				'tracking_link'   => isset( $_POST['exchange_tracking_link'] ) ? esc_url_raw( wp_unslash( $_POST['exchange_tracking_link'] ) ) : '',
			), __( 'manual entry', 'hupiko' ) );
			wp_safe_redirect( add_query_arg( array(
				'page'        => 'hupiko-returns',
				'return_id'   => $return_id,
				'hupiko_done' => $changed ? 'updated' : 'nochange',
			), admin_url( 'admin.php' ) ) );
			exit;
		}

		$changed = self::update_details(
			$return_id,
			isset( $_POST['iban'] ) ? sanitize_text_field( wp_unslash( $_POST['iban'] ) ) : '',
			isset( $_POST['iban_name'] ) ? sanitize_text_field( wp_unslash( $_POST['iban_name'] ) ) : ''
		);
		wp_safe_redirect( add_query_arg( array(
			'page'        => 'hupiko-returns',
			'return_id'   => $return_id,
			'hupiko_done' => $changed ? 'updated' : 'nochange',
		), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_update_items() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko_return_items' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		$return_id = isset( $_POST['return_id'] ) ? absint( wp_unslash( $_POST['return_id'] ) ) : 0;
		if ( self::CPT !== get_post_type( $return_id ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		$items = array();
		$rows  = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? map_deep( wp_unslash( $_POST['items'] ), 'sanitize_text_field' ) : array();
		foreach ( $rows as $item_id => $row ) {
			if ( ! empty( $row['remove'] ) ) {
				continue;
			}
			$items[] = array(
				'order_item_id' => absint( $item_id ),
				'qty'           => isset( $row['qty'] ) ? absint( $row['qty'] ) : 0,
			);
		}
		$adds = isset( $_POST['add'] ) && is_array( $_POST['add'] ) ? map_deep( wp_unslash( $_POST['add'] ), 'sanitize_text_field' ) : array();
		foreach ( $adds as $item_id => $row ) {
			if ( empty( $row['selected'] ) ) {
				continue;
			}
			$items[] = array(
				'order_item_id' => absint( $item_id ),
				'qty'           => isset( $row['qty'] ) ? absint( $row['qty'] ) : 0,
				'reason'        => isset( $row['reason'] ) ? sanitize_key( $row['reason'] ) : '',
			);
		}

		$result = self::update_items( $return_id, $items, __( 'administrator', 'hupiko' ) );
		$args   = array( 'page' => 'hupiko-returns', 'return_id' => $return_id );
		if ( is_wp_error( $result ) ) {
			$args = array_merge( $args, self::admin_flash_error( $result->get_error_message() ) );
		} else {
			$args['hupiko_done'] = 'updated';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function send_status_email( $order, $return_id, $status, $note ) {
		if ( 'approved' === $status ) {
			$status = 'awaiting';
		}
		$email = $order->get_billing_email();
		if ( ! $email ) {
			return;
		}
		$no = $order->get_order_number();
		switch ( $status ) {
			case 'awaiting':
				$info    = self::shipping_info_text();
				/* translators: %s: order number */
				$subject = sprintf( __( 'You can now ship your return - Order #%s', 'hupiko' ), $no );
				/* translators: 1: order number, 2: return request id, 3: shipping info, 4: optional note block */
				$body    = sprintf(
					__( "Hello,\n\nYour return request (request no: %2\$s) for order #%1\$s has been accepted and is now awaiting your shipment.\n\n%3\$s\n\nPlease ship the product within 3 business days.%4\$s\n\nOnce the product reaches us and is inspected, your return will be completed and you will be informed.", 'hupiko' ),
					$no,
					self::format_number( $return_id ),
					'' !== $info ? $info : __( 'Return shipping details will be sent to you separately. Return shipping cost is covered by us.', 'hupiko' ),
					/* translators: %s: note text */
					'' !== trim( $note ) ? "\n\n" . sprintf( __( 'Note: %s', 'hupiko' ), $note ) : ''
				);
				break;
			case 'received':
				/* translators: %s: order number */
				$subject = sprintf( __( 'Your return product has been received - Order #%s', 'hupiko' ), $no );
				/* translators: 1: order number, 2: return request id, 3: optional note block */
				$body    = sprintf(
					__( "Hello,\n\nThe product for your return request (request no: %2\$s) on order #%1\$s has reached us and is being inspected. You will be notified once your return is finalized.%3\$s", 'hupiko' ),
					$no,
					self::format_number( $return_id ),
					/* translators: %s: note text */
					'' !== trim( $note ) ? "\n\n" . sprintf( __( 'Note: %s', 'hupiko' ), $note ) : ''
				);
				break;
			case 'rejected':
				/* translators: %s: order number */
				$subject = sprintf( __( 'About your return request - Order #%s', 'hupiko' ), $no );
				/* translators: 1: order number, 2: return request id, 3: rejection reason */
				$body    = sprintf(
					__( "Hello,\n\nUnfortunately your return request (request no: %2\$s) for order #%1\$s could not be approved.\n\nReason: %3\$s\n\nYou can reply to this email with your questions.", 'hupiko' ),
					$no,
					self::format_number( $return_id ),
					$note
				);
				break;
			case 'completed':
				/* translators: %s: order number */
				$subject        = sprintf( __( 'Your return has been completed - Order #%s', 'hupiko' ), $no );
				if ( 'exchange' === get_post_meta( $return_id, '_refund_mode', true ) ) {

					$lines = array();
					foreach ( self::get_items( $return_id ) as $row ) {
						$lines[] = sprintf( '- %s x%d -> %s', $row['name'], $row['qty'], isset( $row['exchange_label'] ) ? $row['exchange_label'] : __( 'Exchange for a new one', 'hupiko' ) );
					}
					$diff  = (float) get_post_meta( $return_id, '_exchange_difference', true );
					$extra = "\n\n" . __( 'Your exchange product is being prepared; you will receive the tracking information when it is shipped.', 'hupiko' );
					if ( $diff > 0 ) {
						/* translators: %s: price difference amount */
						$extra .= "\n\n" . sprintf( __( 'Price difference: %s. Our store will contact you to arrange the payment (e.g. bank transfer).', 'hupiko' ), wp_strip_all_tags( wc_price( $diff, array( 'currency' => $order->get_currency() ) ) ) );
					} elseif ( $diff < 0 ) {
						/* translators: %s: price difference amount */
						$extra .= "\n\n" . sprintf( __( 'Price difference in your favor: %s. It will be paid back to you (e.g. by bank transfer to your IBAN).', 'hupiko' ), wp_strip_all_tags( wc_price( -$diff, array( 'currency' => $order->get_currency() ) ) ) );
					}
					/* translators: 1: order number, 2: return request id, 3: item lines, 4: extra block, 5: optional note block */
					$body = sprintf(
						__( "Hello,\n\nYour return request (request no: %2\$s) for order #%1\$s has been completed with an exchange.\n\n%3\$s%4\$s%5\$s", 'hupiko' ),
						$no,
						self::format_number( $return_id ),
						implode( "\n", $lines ),
						$extra,
						/* translators: %s: note text */
						'' !== trim( $note ) ? "\n\n" . sprintf( __( 'Note: %s', 'hupiko' ), $note ) : ''
					);
					break;
				}
				$coupon_code = (string) get_post_meta( $return_id, '_coupon_code', true );
				if ( '' !== $coupon_code ) {

					$coupon_amount  = (float) get_post_meta( $return_id, '_coupon_amount', true );
					$coupon_expires = (string) get_post_meta( $return_id, '_coupon_expires', true );
					/* translators: 1: order number, 2: return request id, 3: coupon code, 4: coupon amount, 5: optional expiry block, 6: optional note block */
					$body           = sprintf(
						__( "Hello,\n\nYour return (request no: %2\$s) for order #%1\$s has been completed.\n\nAs per your preference, your return amount has been defined as a store coupon:\n\nCoupon code: %3\$s\nCoupon amount: %4\$s\n%5\$sThe coupon is single-use, valid on all products on our site, and can be used with this email address when placing an order.%6\$s", 'hupiko' ),
						$no,
						self::format_number( $return_id ),
						$coupon_code,
						wp_strip_all_tags( wc_price( $coupon_amount, array( 'currency' => $order->get_currency() ) ) ),
						/* translators: %s: expiry date */

						/* translators: %s: expiry date */
						'' !== $coupon_expires ? sprintf( __( 'Expiry: %s', 'hupiko' ), date_i18n( 'j F Y', strtotime( $coupon_expires ) - DAY_IN_SECONDS ) ) . "\n" : '',
						/* translators: %s: note text */
						'' !== trim( $note ) ? "\n\n" . sprintf( __( 'Note: %s', 'hupiko' ), $note ) : ''
					);
					break;
				}
				/* translators: 1: order number, 2: return request id, 3: optional note block */
				$body = sprintf(
					__( "Hello,\n\nYour return (request no: %2\$s) for order #%1\$s has been completed.\n\nYour refund amount will be sent to you as soon as possible.%3\$s", 'hupiko' ),
					$no,
					self::format_number( $return_id ),
					/* translators: %s: note text */
					'' !== trim( $note ) ? "\n\n" . sprintf( __( 'Note: %s', 'hupiko' ), $note ) : ''
				);
				break;
			default:
				return;
		}
		wp_mail( $email, $subject, $body );
		/* translators: %s: status slug */
		self::add_log( $return_id, sprintf( __( 'Status email sent to customer (%s).', 'hupiko' ), $status ) );
	}

	public static function handle_status_change() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko_return_status' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		$return_id = isset( $_POST['return_id'] ) ? absint( wp_unslash( $_POST['return_id'] ) ) : 0;
		$status    = isset( $_POST['new_status'] ) ? sanitize_key( wp_unslash( $_POST['new_status'] ) ) : '';

		$note_key = ( 'rejected' === $status ) ? 'note_rejected' : 'note_general';
		$note     = isset( $_POST[ $note_key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $note_key ] ) )
			: ( isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '' );
		if ( self::CPT !== get_post_type( $return_id ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}
		if ( '' === $status ) {
			wp_safe_redirect( add_query_arg( array_merge(
				array( 'page' => 'hupiko-returns', 'return_id' => $return_id ),
				self::admin_flash_error( __( 'Select a status.', 'hupiko' ) )
			), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'completed' === $status ) {
			$valid = self::validate_transition( $return_id, $status );
			if ( is_wp_error( $valid ) ) {
				wp_safe_redirect( add_query_arg( array_merge(
					array( 'page' => 'hupiko-returns', 'return_id' => $return_id ),
					self::admin_flash_error( $valid->get_error_message() )
				), admin_url( 'admin.php' ) ) );
				exit;
			}
			$mode             = isset( $_POST['refund_mode'] ) ? sanitize_key( wp_unslash( $_POST['refund_mode'] ) ) : 'none';
			$restock          = ! empty( $_POST['restock'] );
			$include_shipping = ! empty( $_POST['include_shipping'] );
			$reduce_stock     = ! empty( $_POST['exchange_reduce_stock'] );

			if ( 'auto' === $mode ) {
				$mode             = self::default_completion_mode( $return_id );
				$restock          = false;
				$include_shipping = self::is_full_order_return( $return_id );
				$reduce_stock     = true;
			}
			$summary = self::process_completion( $return_id, $mode, $restock, $include_shipping, $reduce_stock, 'admin' );
			if ( is_wp_error( $summary ) ) {
				wp_safe_redirect( add_query_arg( array_merge(
					array( 'page' => 'hupiko-returns', 'return_id' => $return_id ),
					self::admin_flash_error( $summary->get_error_message() )
				), admin_url( 'admin.php' ) ) );
				exit;
			}
			if ( ! empty( $_POST['returnless'] ) ) {
				$note = self::mark_returnless( $return_id, $note );
			}

		}

		$result = self::set_status( $return_id, $status, $note, 'admin' );

		$args = ! empty( $_POST['hupiko_redirect_list'] )
			? array( 'page' => 'hupiko-returns' )
			: array( 'page' => 'hupiko-returns', 'return_id' => $return_id );
		if ( is_wp_error( $result ) ) {
			$args = array_merge( $args, self::admin_flash_error( $result->get_error_message() ) );
		} else {
			$args['hupiko_done'] = $status;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function process_completion( $return_id, $mode, $restock, $include_shipping, $exchange_reduce_stock = true, $source = '' ) {

		if ( self::is_migrated( $return_id ) ) {

			self::add_log( $return_id, __( 'Migrated request: no refund, coupon or exchange is processed by Hupiko - the money side is handled outside; only the status is recorded as completed.', 'hupiko' ) );
			return '';
		}
		$mode = in_array( $mode, array( 'gateway', 'manual', 'coupon', 'exchange', 'none' ), true ) ? $mode : 'none';
		if ( 'exchange' === $mode ) {
			return self::process_exchange( $return_id, $restock, $exchange_reduce_stock, $source );
		}
		if ( 'coupon' === $mode ) {
			return self::process_store_credit( $return_id, $restock, $include_shipping );
		}
		return self::process_refund( $return_id, $mode, $restock, $include_shipping );
	}

	private static function mark_returnless( $return_id, $note ) {
		update_post_meta( $return_id, '_returnless', 1 );
		return trim( __( 'You do not need to send the product back; you may keep it.', 'hupiko' ) . ( '' !== trim( $note ) ? ' ' . $note : '' ) );
	}

	public static function register_rest() {
		$read_permission = function () {
			return current_user_can( 'manage_woocommerce' );
		};

		register_rest_route( 'hupiko/v1', '/returns', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_list_returns' ),
			'permission_callback' => $read_permission,
			'args'                => array(
				'modified_after' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'page'           => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				'per_page'       => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
			),
		) );

		register_rest_route( 'hupiko/v1', '/returns/(?P<id>\d+)/status', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_update_status' ),
			'permission_callback' => $read_permission,
			'args'                => array(
				'status'               => array( 'required' => true, 'type' => 'string', 'enum' => array_keys( self::STATUSES ) ),
				'note'                 => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ),
				'refund_mode'          => array( 'type' => 'string', 'default' => 'none', 'enum' => array( 'gateway', 'manual', 'coupon', 'exchange', 'none' ) ),
				'restock'              => array( 'type' => 'boolean', 'default' => false ),
				'include_shipping'     => array( 'type' => 'boolean', 'default' => false ),

				'exchange_reduce_stock' => array( 'type' => 'boolean', 'default' => true ),

				'returnless'            => array( 'type' => 'boolean', 'default' => false ),
			),
		) );

		register_rest_route( 'hupiko/v1', '/returns/(?P<id>\d+)/items', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_update_items' ),
			'permission_callback' => $read_permission,
		) );

		if ( hupiko_on( 'hupiko_returns_enabled' ) ) {
			register_rest_route( 'hupiko/v1', '/shipment', array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_exchange_shipment' ),
				'permission_callback' => $read_permission,
				'args'                => array(
					'order_id'        => array( 'required' => true, 'type' => 'integer' ),
					'tracking_number' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'carrier'         => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'tracking_link'   => array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ),
					'shipment_date'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			) );
		}
	}

	public static function rest_exchange_shipment( $request ) {
		$return_id = (int) $request['order_id'];
		if ( self::CPT !== get_post_type( $return_id ) ) {
			return new WP_Error( 'invalid_return', __( 'Return request not found.', 'hupiko' ), array( 'status' => 404 ) );
		}
		self::set_exchange_tracking( $return_id, array(
			'carrier'         => (string) $request['carrier'],
			'tracking_number' => (string) $request['tracking_number'],
			'tracking_link'   => (string) $request['tracking_link'],
			'date'            => (string) $request['shipment_date'],
		), 'Hupiko panel' );
		return rest_ensure_response( array( 'success' => true, 'type' => 'hupiko_return' ) );
	}

	public static function rest_list_returns( $request ) {
		$args = array(
			'post_type'      => self::CPT,
			'post_status'    => array_map( static function ( $s ) { return 'hupiko-' . $s; }, array_keys( self::STATUSES ) ),
			'posts_per_page' => min( 100, max( 1, (int) $request['per_page'] ) ),
			'paged'          => max( 1, (int) $request['page'] ),
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);

		$after = (string) $request['modified_after'];
		if ( '' !== $after ) {
			$ts = strtotime( $after );
			if ( false === $ts ) {
				return new WP_Error( 'invalid_date', __( 'modified_after must be an ISO 8601 date.', 'hupiko' ), array( 'status' => 400 ) );
			}
			$args['date_query'] = array( array(
				'column' => 'post_modified_gmt',
				'after'  => gmdate( 'Y-m-d H:i:s', $ts ),
			) );
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::rest_serialize_return( $post );
		}

		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', (int) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (int) $query->max_num_pages );
		return $response;
	}

	public static function rest_update_status( $request ) {
		if ( ! hupiko_on( 'hupiko_returns_enabled' ) ) {
			return new WP_Error( 'returns_disabled', __( 'The return system is turned off; actions are not accepted.', 'hupiko' ), array( 'status' => 409 ) );
		}
		$post = get_post( (int) $request['id'] );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Return request not found.', 'hupiko' ), array( 'status' => 404 ) );
		}
		$return_id = (int) $post->ID;
		$status    = sanitize_key( $request['status'] );
		$note      = (string) $request['note'];

		if ( 'completed' === $status ) {

			$valid = self::validate_transition( $return_id, $status );
			if ( is_wp_error( $valid ) ) {
				$valid->add_data( array( 'status' => 409 ) );
				return $valid;
			}
			$summary = self::process_completion(
				$return_id,
				sanitize_key( $request['refund_mode'] ),
				(bool) $request['restock'],
				(bool) $request['include_shipping'],
				(bool) $request['exchange_reduce_stock'],
				'api'
			);
			if ( is_wp_error( $summary ) ) {
				$summary->add_data( array( 'status' => 400 ) );
				return $summary;
			}
			if ( (bool) $request['returnless'] ) {
				$note = self::mark_returnless( $return_id, $note );
			}

		}

		$result = self::set_status( $return_id, $status, $note, 'api' );
		if ( is_wp_error( $result ) ) {

			$conflict = in_array( $result->get_error_code(), array( 'invalid_transition', 'qty_taken' ), true );
			$result->add_data( array( 'status' => $conflict ? 409 : 400 ) );
			return $result;
		}

		return rest_ensure_response( self::rest_serialize_return( get_post( $return_id ) ) );
	}

	public static function rest_update_items( $request ) {
		if ( ! hupiko_on( 'hupiko_returns_enabled' ) ) {
			return new WP_Error( 'returns_disabled', __( 'The return system is turned off; actions are not accepted.', 'hupiko' ), array( 'status' => 409 ) );
		}
		$post = get_post( (int) $request['id'] );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return new WP_Error( 'invalid_return', __( 'Return request not found.', 'hupiko' ), array( 'status' => 404 ) );
		}
		$items  = $request['items'];
		$result = self::update_items( (int) $post->ID, is_array( $items ) ? $items : array(), 'panel' );
		if ( is_wp_error( $result ) ) {
			$conflict = in_array( $result->get_error_code(), array( 'invalid_status', 'qty_taken' ), true );
			$result->add_data( array( 'status' => $conflict ? 409 : 422 ) );
			return $result;
		}
		return rest_ensure_response( self::rest_serialize_return( get_post( $post->ID ) ) );
	}

	public static function rest_serialize_return( $post ) {
		$return_id = (int) $post->ID;
		$order_id  = absint( get_post_meta( $return_id, '_order_id', true ) );
		$order     = $order_id ? wc_get_order( $order_id ) : false;

		$items = array();
		foreach ( self::get_items( $return_id ) as $row ) {
			$item_id      = isset( $row['order_item_id'] ) ? (int) $row['order_item_id'] : 0;
			$order_item   = $order ? $order->get_item( $item_id ) : null;
			$product_id   = 0;
			$variation_id = 0;
			$sku          = '';
			if ( $order_item instanceof WC_Order_Item_Product ) {
				$product_id   = (int) $order_item->get_product_id();
				$variation_id = (int) $order_item->get_variation_id();
				$product      = $order_item->get_product();
				$sku          = $product ? (string) $product->get_sku() : '';
			}
			$items[] = array(
				'order_item_id'  => $item_id,
				'product_id'     => $product_id,
				'variation_id'   => $variation_id,
				'sku'            => $sku,
				'name'           => isset( $row['name'] ) ? (string) $row['name'] : '',
				'qty'            => isset( $row['qty'] ) ? (int) $row['qty'] : 0,
				'reason'         => isset( $row['reason'] ) ? (string) $row['reason'] : '',
				'exchange_to'    => isset( $row['exchange_to'] ) ? (int) $row['exchange_to'] : null,
				'exchange_label' => isset( $row['exchange_label'] ) ? (string) $row['exchange_label'] : null,
			);
		}

		$status = self::get_status( $return_id );

		$refund_id   = absint( get_post_meta( $return_id, '_refund_id', true ) );
		$refund_mode = (string) get_post_meta( $return_id, '_refund_mode', true );
		$coupon_code = (string) get_post_meta( $return_id, '_coupon_code', true );
		$ex_diff_raw = get_post_meta( $return_id, '_exchange_difference', true );
		$ex_tracking = get_post_meta( $return_id, '_exchange_tracking', true );
		$ex_stock    = get_post_meta( $return_id, '_exchange_stock', true );
		$reject      = (string) get_post_meta( $return_id, '_reject_reason', true );
		$iban        = (string) get_post_meta( $return_id, '_iban', true );
		$iban_name   = (string) get_post_meta( $return_id, '_iban_name', true );

		$photos = array();
		foreach ( (array) get_post_meta( $return_id, '_photos', true ) as $attachment_id ) {
			$url = wp_get_attachment_url( (int) $attachment_id );
			if ( $url ) {
				$photos[] = $url;
			}
		}

		return array(
			'id'                => $return_id,
			'number'            => self::format_number( $return_id ),
			'status'            => $status,
			'order_id'          => $order_id,
			'date_created_gmt'  => mysql_to_rfc3339( $post->post_date_gmt ),
			'date_modified_gmt' => mysql_to_rfc3339( $post->post_modified_gmt ),
			'resolution'        => self::get_resolution( $return_id ),
			'customer_note'     => (string) get_post_meta( $return_id, '_customer_note', true ),
			'reject_reason'     => '' !== $reject ? $reject : null,
			'items'             => $items,

			'status_history'    => self::status_history( $return_id ),
			'refund_id'         => $refund_id ? $refund_id : null,
			'refund_mode'       => '' !== $refund_mode ? $refund_mode : null,
			'coupon'            => '' !== $coupon_code ? array(
				'code'    => $coupon_code,
				'amount'  => (float) get_post_meta( $return_id, '_coupon_amount', true ),

				'expires' => ( $ce = (string) get_post_meta( $return_id, '_coupon_expires', true ) ) !== '' ? gmdate( 'Y-m-d', strtotime( $ce ) - DAY_IN_SECONDS ) : null,
			) : null,

			'returnless'          => (bool) get_post_meta( $return_id, '_returnless', true ),

			'exchange_difference' => '' !== (string) $ex_diff_raw ? (float) $ex_diff_raw : null,
			'exchange_tracking'   => is_array( $ex_tracking ) && ! empty( $ex_tracking['tracking_number'] ) ? array(
				'carrier'         => (string) $ex_tracking['carrier'],
				'tracking_number' => (string) $ex_tracking['tracking_number'],
				'tracking_link'   => (string) $ex_tracking['tracking_link'],
				'date'            => (string) $ex_tracking['date'],

				'saved_at'        => ! empty( $ex_tracking['saved_at'] ) ? (string) $ex_tracking['saved_at'] : null,
			) : null,

			'exchange_stock'      => self::rest_exchange_stock( $ex_stock ),
			'photos'            => $photos,
			'iban'              => '' !== $iban ? $iban : null,
			'iban_name'         => '' !== $iban_name ? $iban_name : null,
		);
	}

	private static function rest_exchange_stock( $meta ) {
		if ( ! is_array( $meta ) || empty( $meta['decision'] ) ) {
			return null;
		}
		$items = array();
		foreach ( (array) ( $meta['items'] ?? array() ) as $row ) {
			$items[] = array(
				'order_item_id' => (int) ( $row['order_item_id'] ?? 0 ),
				'product_id'    => (int) ( $row['product_id'] ?? 0 ),
				'qty'           => (int) ( $row['qty'] ?? 0 ),
				'managed'       => ! empty( $row['managed'] ),
				'reduced'       => ! empty( $row['reduced'] ),
			);
		}
		return array(
			'decision'  => (string) $meta['decision'],
			'requested' => ! empty( $meta['requested'] ),
			'source'    => (string) ( $meta['source'] ?? '' ),
			'at'        => (string) ( $meta['at'] ?? '' ),
			'items'     => $items,
		);
	}

	const BULK_ACTIONS = array(
		'hupiko_set_awaiting'  => 'awaiting',
		'hupiko_set_received'  => 'received',
		'hupiko_set_completed' => 'completed',
		'hupiko_set_cancelled' => 'cancelled',
	);

	public static function default_completion_mode( $return_id ) {
		$resolution = self::get_resolution( $return_id );
		if ( 'exchange' === $resolution && 'exchange' !== get_post_meta( $return_id, '_refund_mode', true ) ) {
			$bd = self::exchange_breakdown( $return_id );
			if ( ! is_wp_error( $bd ) ) {
				return 'exchange';
			}
		}
		if ( 'store_credit' === $resolution && '' === (string) get_post_meta( $return_id, '_coupon_code', true ) ) {
			return 'coupon';
		}
		$order    = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		$method   = $order ? $order->get_payment_method() : '';
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		if ( isset( $gateways[ $method ] ) && $gateways[ $method ]->supports( 'refunds' ) ) {
			return 'gateway';
		}
		return 'manual';
	}

	public static function complete_with_defaults( $return_id, $note = '', $source = '' ) {
		$valid = self::validate_transition( $return_id, 'completed' );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$summary = self::process_completion(
			$return_id,
			self::default_completion_mode( $return_id ),
			false,
			self::is_full_order_return( $return_id ),
			true,
			$source
		);
		if ( is_wp_error( $summary ) ) {
			return $summary;
		}

		return self::set_status( $return_id, 'completed', $note, $source );
	}

	private static function bulk_key() {
		return 'hupiko_bulk_' . get_current_user_id();
	}

	public static function handle_bulk_actions() {

		$action = isset( $_REQUEST['action'] ) && '-1' !== $_REQUEST['action'] ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- hemen altta doğrulanır.
		if ( ! isset( self::BULK_ACTIONS[ $action ] ) ) {
			$action = isset( $_REQUEST['action2'] ) && '-1' !== $_REQUEST['action2'] ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( ! isset( self::BULK_ACTIONS[ $action ] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		check_admin_referer( 'bulk-hupiko-returns' );

		$ids = array_values( array_filter( array_map( 'absint', (array) ( $_REQUEST['return_ids'] ?? array() ) ), static function ( $id ) {
			return self::CPT === get_post_type( $id );
		} ) );

		$args = array( 'page' => 'hupiko-returns' );

		if ( isset( $_REQUEST['status'] ) ) {
			$args['status'] = sanitize_key( wp_unslash( $_REQUEST['status'] ) );
		}
		if ( $ids ) {
			set_transient( self::bulk_key(), array( 'target' => self::BULK_ACTIONS[ $action ], 'ids' => $ids ), 15 * MINUTE_IN_SECONDS );
			$args['hupiko_bulk'] = 'confirm';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_bulk_apply() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		check_admin_referer( 'hupiko-return-bulk' );

		$pending = get_transient( self::bulk_key() );
		delete_transient( self::bulk_key() );
		if ( isset( $_POST['hupiko_bulk_cancel'] ) || ! is_array( $pending ) || empty( $pending['ids'] ) || ! in_array( $pending['target'], self::BULK_ACTIONS, true ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'hupiko-returns' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		$target = $pending['target'];
		$ok     = 0;
		$skip   = 0;
		foreach ( array_map( 'absint', $pending['ids'] ) as $id ) {
			if ( self::CPT !== get_post_type( $id ) ) {
				continue;
			}

			$result = 'completed' === $target
				? self::complete_with_defaults( $id, '', 'admin' )
				: self::set_status( $id, $target, '', 'admin' );
			if ( is_wp_error( $result ) ) {
				++$skip;
			} else {
				++$ok;
			}
		}

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'hupiko-returns', 'hupiko_bulk_ok' => $ok, 'hupiko_bulk_skip' => $skip ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	private static function render_bulk_confirm( $pending ) {
		$target = $pending['target'];
		$target_label = self::status_label( $target );
		$mode_labels  = array(
			'exchange' => __( 'completes with exchange', 'hupiko' ),
			'coupon'   => __( 'issues a store coupon', 'hupiko' ),
			'gateway'  => __( 'refunds to the payment method', 'hupiko' ),
			'manual'   => __( 'creates a manual refund record', 'hupiko' ),
		);
		$rows = array();
		foreach ( array_map( 'absint', $pending['ids'] ) as $id ) {
			if ( self::CPT !== get_post_type( $id ) ) {
				continue;
			}
			$valid = self::validate_transition( $id, $target );
			$order = wc_get_order( absint( get_post_meta( $id, '_order_id', true ) ) );
			$row   = array(
				'number' => self::format_number( $id ),
				'name'   => $order ? trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) : '',
				'status' => self::get_status( $id ),
				'result' => '',
				'ok'     => ! is_wp_error( $valid ),
			);
			if ( is_wp_error( $valid ) ) {
				/* translators: %s: reason */
				$row['result'] = sprintf( __( 'will be skipped: %s', 'hupiko' ), $valid->get_error_message() );
			} elseif ( 'completed' === $target ) {
				if ( self::is_migrated( $id ) ) {
					$row['result'] = $target_label . ' - ' . __( 'migrated request, no money action is taken', 'hupiko' );
				} else {
					$mode          = self::default_completion_mode( $id );
					$row['result'] = $target_label . ' - ' . $mode_labels[ $mode ];
				}
			} else {
				$row['result'] = $target_label;
			}
			$rows[] = $row;
		}
		$doable = count( array_filter( wp_list_pluck( $rows, 'ok' ) ) );
		?>
		<div class="postbox" style="max-width:760px;">
			<div class="postbox-header"><h2><?php echo esc_html__( 'Bulk action confirmation', 'hupiko' ); ?></h2></div>
			<div class="inside">
				<p>
					<?php
					printf(
						/* translators: 1: action label, 2: applicable count, 3: selected count */
						esc_html__( '"%1$s" will be applied to %2$s of the %3$s selected requests. Nothing has been changed yet - review the list and confirm.', 'hupiko' ),
						'<strong>' . esc_html( $target_label ) . '</strong>',
						'<strong>' . esc_html( number_format_i18n( $doable ) ) . '</strong>',
						esc_html( number_format_i18n( count( $rows ) ) )
					);
					?>
				</p>
				<table class="widefat striped" style="margin:8px 0 14px;">
					<thead><tr>
						<th><?php echo esc_html__( 'Request', 'hupiko' ); ?></th>
						<th><?php echo esc_html__( 'Current status', 'hupiko' ); ?></th>
						<th><?php echo esc_html__( 'Result', 'hupiko' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $row['number'] ); ?></strong><?php echo '' !== $row['name'] ? ' ' . esc_html( $row['name'] ) : ''; ?></td>
								<td><?php echo wp_kses( self::status_badge( $row['status'] ), self::badge_allowed_html() ); ?></td>
								<td<?php echo $row['ok'] ? '' : ' style="color:#996800;"'; ?>><?php echo esc_html( $row['result'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( 'completed' === $target ) : ?>
					<p class="description"><?php echo esc_html__( 'Completing from here applies the request\'s natural resolution automatically (exchange / store coupon / refund record; stock is not restored). Use the detail screen for fine-tuning.', 'hupiko' ); ?></p>
				<?php endif; ?>
				<p class="description"><?php echo esc_html__( 'Forward status changes queue the standard customer emails (with the 2 minute undo window); migrated requests stay silent.', 'hupiko' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;display:flex;gap:10px;align-items:center;">
					<?php wp_nonce_field( 'hupiko-return-bulk' ); ?>
					<input type="hidden" name="action" value="hupiko_return_bulk_apply">
					<button type="submit" class="button button-primary"<?php disabled( 0 === $doable ); ?>><?php echo esc_html__( 'Confirm and apply', 'hupiko' ); ?></button>
					<button type="submit" name="hupiko_bulk_cancel" value="1" class="button"><?php echo esc_html__( 'Cancel', 'hupiko' ); ?></button>
					<span class="description"><?php echo esc_html__( 'The preview expires after 15 minutes.', 'hupiko' ); ?></span>
				</form>
			</div>
		</div>
		<?php
	}

	public static function admin_menu() {
		$pending = 0;
		$counts  = wp_count_posts( self::CPT );
		if ( $counts && isset( $counts->{'hupiko-requested'} ) ) {
			$pending = (int) $counts->{'hupiko-requested'};
		}

		$badge = $pending ? ' <span class="menu-counter count-' . $pending . '"><span class="processing-count">' . number_format_i18n( $pending ) . '</span></span>' : '';
		$hook  = add_submenu_page(
			'woocommerce',
			__( 'Return Requests', 'hupiko' ),
			__( 'Return Requests', 'hupiko' ) . $badge,
			'manage_woocommerce',
			'hupiko-returns',
			array( __CLASS__, 'render_admin_page' )
		);

		add_action( 'load-' . $hook, array( __CLASS__, 'handle_bulk_actions' ) );

		global $submenu;
		if ( isset( $submenu['woocommerce'] ) ) {
			$ours = null;
			foreach ( $submenu['woocommerce'] as $idx => $item ) {
				if ( 'hupiko-returns' === $item[2] ) {
					$ours = $item;
					unset( $submenu['woocommerce'][ $idx ] );
					break;
				}
			}
			if ( null !== $ours ) {
				$reordered = array();
				$inserted  = false;
				foreach ( $submenu['woocommerce'] as $item ) {
					$reordered[] = $item;
					if ( ! $inserted && in_array( $item[2], array( 'wc-orders', 'edit.php?post_type=shop_order' ), true ) ) {
						$reordered[] = $ours;
						$inserted    = true;
					}
				}
				if ( ! $inserted ) {
					$reordered[] = $ours;
				}
				$submenu['woocommerce'] = $reordered;
			}
		}
	}

	public static function admin_assets( $hook ) {
		if ( 'woocommerce_page_hupiko-returns' === $hook ) {
			wp_enqueue_style( 'woocommerce_admin_styles' );

			wp_enqueue_style( 'hupiko-returns-admin', HUPIKO_URL . 'assets/returns-admin.css', array( 'woocommerce_admin_styles' ), HUPIKO_VERSION );

			if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
				wp_enqueue_script( 'wc-enhanced-select' );
			}
		}
	}

	private static function badge_allowed_html() {
		return array(
			'mark' => array( 'class' => true ),
			'span' => array( 'class' => true ),
		);
	}

	public static function status_badge( $status ) {
		$label = self::status_label( $status );
		$map   = array(
			'requested' => 'on-hold',
			'awaiting'  => 'pending',
			'received'  => 'completed',
			'completed' => 'processing',
			'rejected'  => 'failed',
			'cancelled' => 'cancelled',
		);
		$wc = isset( $map[ $status ] ) ? $map[ $status ] : 'pending';
		return '<mark class="order-status status-' . esc_attr( $wc ) . ' hupiko-return-status"><span>' . esc_html( $label ) . '</span></mark>';
	}

	private static function admin_flash_error( $message ) {
		set_transient( 'hupiko_admin_error_' . get_current_user_id(), (string) $message, MINUTE_IN_SECONDS );
		return array( 'hupiko_error' => 1 );
	}

	private static function render_admin_flash_error() {
		if ( ! isset( $_GET['hupiko_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$key = 'hupiko_admin_error_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( ! is_string( $msg ) || '' === $msg ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		$is_new = isset( $_GET['action'] ) && 'new' === sanitize_key( wp_unslash( $_GET['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="wrap woocommerce"><h1 class="wp-heading-inline">' . esc_html__( 'Return Requests', 'hupiko' ) . '</h1>';
		if ( ! $is_new ) {
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=hupiko-returns&action=new' ) ) . '" class="page-title-action">' . esc_html__( 'Create return request', 'hupiko' ) . '</a>';

			echo ' <a href="' . esc_url( Hupiko_Settings::tab_url( 'returns' ) ) . '" class="page-title-action">' . esc_html__( 'Settings', 'hupiko' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		if ( isset( $_GET['hupiko_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$done_key = sanitize_key( wp_unslash( $_GET['hupiko_done'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$done_map = array( 'updated' => __( 'Request details updated (recorded in the event history).', 'hupiko' ), 'nochange' => __( 'No changes made.', 'hupiko' ) );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( isset( $done_map[ $done_key ] ) ? $done_map[ $done_key ] : __( 'Request status updated.', 'hupiko' ) ) . '</p></div>';
		}
		self::render_admin_flash_error();
		if ( isset( $_GET['hupiko_bulk_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- yalnız bildirim sayıları.
			$bulk_ok   = absint( wp_unslash( $_GET['hupiko_bulk_ok'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			$bulk_skip = isset( $_GET['hupiko_bulk_skip'] ) ? absint( wp_unslash( $_GET['hupiko_bulk_skip'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice ' . ( $bulk_ok ? 'notice-success' : 'notice-warning' ) . ' is-dismissible"><p>'
				/* translators: 1: updated count, 2: skipped count */
				. esc_html( sprintf( __( 'Bulk action: %1$s requests were updated, %2$s were skipped (the transition is not allowed from their current status).', 'hupiko' ), number_format_i18n( $bulk_ok ), number_format_i18n( $bulk_skip ) ) )
				. '</p></div>';
		}
		$return_id = isset( $_GET['return_id'] ) ? absint( wp_unslash( $_GET['return_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		$bulk_pending = null;
		if ( isset( $_GET['hupiko_bulk'] ) && 'confirm' === sanitize_key( wp_unslash( $_GET['hupiko_bulk'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- yalnız görünüm seçimi; asıl koşum nonce'lu admin-post'ta.
			$bulk_pending = get_transient( self::bulk_key() );
		}
		if ( $is_new ) {
			self::render_admin_new();
		} elseif ( $return_id && self::CPT === get_post_type( $return_id ) ) {
			self::render_admin_detail( $return_id );
		} elseif ( is_array( $bulk_pending ) && ! empty( $bulk_pending['ids'] ) ) {
			self::render_bulk_confirm( $bulk_pending );
		} else {
			self::render_admin_list();
		}
		echo '</div>';
	}

	private static function render_admin_new() {
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=hupiko-returns' ) ) . '">&larr; ' . esc_html__( 'All requests', 'hupiko' ) . '</a></p>';

		if ( ! $order ) {
			if ( $order_id ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Order not found.', 'hupiko' ) . '</p></div>';
			}
			echo '<div class="postbox" style="max-width:520px;"><div class="postbox-header"><h2>' . esc_html__( 'New Return Request', 'hupiko' ) . '</h2></div><div class="inside">';
			echo '<form method="get"><input type="hidden" name="page" value="hupiko-returns"><input type="hidden" name="action" value="new">';
			echo '<p><label for="hupiko-new-order">' . esc_html__( 'Order number', 'hupiko' ) . '</label><br><input type="number" id="hupiko-new-order" name="order_id" required style="width:160px;"> ';
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Continue', 'hupiko' ) . '</button></p>';
			echo '</form></div></div>';
			return;
		}

		$items = self::returnable_items( $order, true );
		echo '<h2 style="display:flex;align-items:center;gap:12px;">' . esc_html__( 'New Return Request - Order', 'hupiko' ) . ' <a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a></h2>';

		$eligibility = self::order_eligibility( $order );
		if ( true !== $eligibility && $items ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Not eligible:', 'hupiko' ) . '</strong> ' . esc_html( $eligibility )
				. ' ' . esc_html__( 'You can still create a request (accepting a return that came through a customer channel is at the administrator\'s discretion).', 'hupiko' ) . '</p></div>';
		}
		if ( ! $items ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'There are no returnable items in this order (quantities are exhausted).', 'hupiko' ) . '</p></div>';
			return;
		}

		echo '<div class="postbox" style="max-width:760px;"><div class="inside">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'hupiko_return_admin_create' );
		echo '<input type="hidden" name="action" value="hupiko_return_admin_create">';
		echo '<input type="hidden" name="order_id" value="' . (int) $order->get_id() . '">';
		echo '<table class="widefat striped hupiko-return-items"><thead><tr><th></th><th>' . esc_html__( 'Product', 'hupiko' ) . '</th><th style="width:80px;">' . esc_html__( 'Quantity', 'hupiko' ) . '</th><th>' . esc_html__( 'Reason', 'hupiko' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $item_id => $item ) {
			echo '<tr><td style="width:30px;"><input type="checkbox" name="items[' . (int) $item_id . '][selected]" value="1"></td>';
			echo '<td>' . esc_html( $item['name'] )
				. ( empty( $item['non_returnable'] ) ? '' : ' <span style="color:#996800;">(' . esc_html__( 'non-returnable - accepting it is at your discretion', 'hupiko' ) . ')</span>' )
				. '</td><td><select name="items[' . (int) $item_id . '][qty]">';
			for ( $q = 1; $q <= $item['remaining']; $q++ ) {
				echo '<option value="' . (int) $q . '">' . (int) $q . '</option>';
			}
			echo '</select></td><td><select name="items[' . (int) $item_id . '][reason]">';
			foreach ( self::reasons() as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><label>' . esc_html__( 'Source / note (recorded only in the event history)', 'hupiko' ) . '</label><br><input type="text" name="source" placeholder="' . esc_attr__( 'phone / WhatsApp', 'hupiko' ) . '" style="width:100%;"></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Create and approve request', 'hupiko' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'The request starts directly as "Approved"; an approval email containing the return shipping details from the settings is sent to the customer.', 'hupiko' ) . '</p>';
		echo '</form></div></div>';
	}

	public static function handle_admin_create() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko_return_admin_create' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		$order = wc_get_order( isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0 );
		if ( ! $order ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}
		$raw_items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? map_deep( wp_unslash( $_POST['items'] ), 'sanitize_text_field' ) : array();
		$items     = array();
		foreach ( $raw_items as $item_id => $row ) {
			if ( ! empty( $row['selected'] ) ) {
				$items[ absint( $item_id ) ] = array(
					'qty'    => isset( $row['qty'] ) ? absint( $row['qty'] ) : 1,
					'reason' => isset( $row['reason'] ) ? sanitize_key( $row['reason'] ) : 'vazgectim',
				);
			}
		}
		$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$result = self::create_request( $order, $items, '', '', '', array(
			'skip_eligibility'     => true,
			'allow_non_returnable' => true,
			'send_confirmation'    => false,
			'source'               => __( 'administrator', 'hupiko' ) . ( '' !== $source ? ' - ' . $source : '' ),
			'status_source'        => 'admin',
		) );
		if ( ! is_wp_error( $result ) ) {

			self::set_status( $result, 'awaiting', '', 'admin' );
		}
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( array_merge(
				array( 'page' => 'hupiko-returns', 'action' => 'new', 'order_id' => $order->get_id() ),
				self::admin_flash_error( $result->get_error_message() )
			), admin_url( 'admin.php' ) ) );
		} else {
			wp_safe_redirect( add_query_arg( array(
				'page'        => 'hupiko-returns',
				'return_id'   => $result,
				'hupiko_done' => 'created',
			), admin_url( 'admin.php' ) ) );
		}
		exit;
	}

	private static function render_admin_list() {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		$table = new Hupiko_Returns_List_Table();
		$table->prepare_items();
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="hupiko-returns">';
		if ( isset( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		}
		$table->views();
		$table->search_box( __( 'Request no, order no, name or email', 'hupiko' ), 'hupiko-return' );
		$table->display();
		echo '</form>';
		self::print_quick_edit_assets();
	}

	private static function print_quick_edit_assets() {
		$config = array(
			'url'    => admin_url( 'admin-post.php' ),
			'nonce'  => wp_create_nonce( 'hupiko_return_status' ),
			'labels' => array(
				'status' => __( 'New status', 'hupiko' ),
				'pick'   => __( '- Select new status -', 'hupiko' ),
				'note'   => __( 'Note (required when rejecting, otherwise optional)', 'hupiko' ),
				'save'   => __( 'Save', 'hupiko' ),
				'cancel' => __( 'Cancel', 'hupiko' ),
				'hint'   => __( 'Completing from here applies the request\'s natural resolution automatically (exchange / store coupon / refund record; stock is not restored). Use the detail screen for fine-tuning.', 'hupiko' ),
			),
		);
		?>
		<?php

		$inline_vars = array(
			'__HUPIKO_JS_0__' => wp_json_encode( $config ),
		);
		$inline_js = <<<'HUPIKOJS'
		( function () {
			var cfg = __HUPIKO_JS_0__;
			function closeQuick() {
				var open = document.querySelector( '.hupiko-quick-row' );
				if ( open ) { open.remove(); }
			}
			function openQuick( link ) {
				closeQuick();
				var row = link.closest( 'tr' );
				var tr = document.createElement( 'tr' );
				tr.className = 'hupiko-quick-row';
				var td = document.createElement( 'td' );
				td.colSpan = row.children.length;
				var targets;
				try { targets = JSON.parse( link.getAttribute( 'data-targets' ) ); } catch ( e ) { return; }
				var options = '<option value="">' + cfg.labels.pick + '</option>';
				Object.keys( targets ).forEach( function ( key ) {
					options += '<option value="' + key + '">' + targets[ key ] + '</option>';
				} );
				td.innerHTML =
					'<div class="hupiko-quick-fields">'
					+ '<span class="hupiko-quick-title"></span>'
					+ '<label>' + cfg.labels.status + ' <select class="hupiko-quick-status">' + options + '</select></label>'
					+ '<input type="text" class="hupiko-quick-note" placeholder="' + cfg.labels.note + '">'
					+ '<button type="button" class="button button-primary hupiko-quick-save"></button>'
					+ '<button type="button" class="button hupiko-quick-cancel"></button>'
					+ '<p class="description"></p>'
					+ '</div>';
				td.querySelector( '.hupiko-quick-title' ).textContent = link.getAttribute( 'data-number' );
				td.querySelector( '.hupiko-quick-save' ).textContent = cfg.labels.save;
				td.querySelector( '.hupiko-quick-cancel' ).textContent = cfg.labels.cancel;
				td.querySelector( '.description' ).textContent = cfg.labels.hint;
				tr.appendChild( td );
				tr.setAttribute( 'data-return-id', link.getAttribute( 'data-id' ) );
				row.parentNode.insertBefore( tr, row.nextSibling );
			}
			function submitQuick( btn ) {
				var tr = btn.closest( '.hupiko-quick-row' );
				var status = tr.querySelector( '.hupiko-quick-status' ).value;
				if ( ! status ) { tr.querySelector( '.hupiko-quick-status' ).focus(); return; }
				var form = document.createElement( 'form' );
				form.method = 'post';
				form.action = cfg.url;
				var fields = {
					action: 'hupiko_return_status',
					_wpnonce: cfg.nonce,
					return_id: tr.getAttribute( 'data-return-id' ),
					new_status: status,
					note: tr.querySelector( '.hupiko-quick-note' ).value,
					refund_mode: 'auto',
					hupiko_redirect_list: '1'
				};
				Object.keys( fields ).forEach( function ( key ) {
					var input = document.createElement( 'input' );
					input.type = 'hidden';
					input.name = key;
					input.value = fields[ key ];
					form.appendChild( input );
				} );
				document.body.appendChild( form );
				form.submit();
			}
			document.addEventListener( 'click', function ( e ) {
				var link = e.target.closest( '.hupiko-quick-edit' );
				if ( link ) { e.preventDefault(); openQuick( link ); return; }
				if ( e.target.closest( '.hupiko-quick-cancel' ) ) { e.preventDefault(); closeQuick(); return; }
				var save = e.target.closest( '.hupiko-quick-save' );
				if ( save ) { e.preventDefault(); submitQuick( save ); }
			} );
		} )();
HUPIKOJS;
		wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
	}

	private static function render_refund_options( $return_id, $order ) {

		if ( self::is_migrated( $return_id ) ) {
			echo '<p class="description">' . esc_html__( 'Migrated request: no refund, coupon or exchange is processed by Hupiko - the money side is handled outside; only the status is recorded as completed.', 'hupiko' ) . '</p>';
			return;
		}
		$full      = self::is_full_order_return( $return_id );
		$breakdown = self::refund_breakdown( $return_id, $full );
		$amount    = is_wp_error( $breakdown ) ? 0 : $breakdown['amount'];
		$gateways  = $order && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$method    = $order ? $order->get_payment_method() : '';
		$can_gw    = isset( $gateways[ $method ] ) && $gateways[ $method ]->supports( 'refunds' );
		$currency  = $order ? $order->get_currency() : '';

		$resolution    = self::get_resolution( $return_id );
		$coupon_given  = '' !== (string) get_post_meta( $return_id, '_coupon_code', true );
		$show_coupon   = ! $coupon_given && ( self::credit_enabled() || 'store_credit' === $resolution );
		$prefer_coupon = $show_coupon && 'store_credit' === $resolution;
		$bonus         = self::credit_bonus();
		$coupon_total  = wc_format_decimal( (float) $amount * ( 1 + $bonus / 100 ), wc_get_price_decimals() );

		$exchange_bd     = 'exchange' === $resolution
			&& 'exchange' !== get_post_meta( $return_id, '_refund_mode', true )
			? self::exchange_breakdown( $return_id ) : null;
		$show_exchange   = $exchange_bd && ! is_wp_error( $exchange_bd );
		$prefer_exchange = $show_exchange;
		$diff            = $show_exchange ? (float) $exchange_bd['difference'] : 0.0;

		$fee_share = is_wp_error( $breakdown ) || ! isset( $breakdown['fee_share'] ) ? 0.0 : (float) $breakdown['fee_share'];
		echo '<p><strong>' . esc_html__( 'Resolution', 'hupiko' ) . '</strong>' . esc_html__( ' - calculated refund amount: ', 'hupiko' ) . '<strong>' . wp_kses_post( wc_price( $amount, array( 'currency' => $currency ) ) ) . '</strong>'
			. ( $full ? ' <em>' . esc_html__( '(full order return - shipping cost included as legally required)', 'hupiko' ) . '</em>' : '' )

			. ( abs( $fee_share ) >= 0.005 ? ' <em>' . esc_html__( '(the proportional share of the order\'s payment method fee/discount is included)', 'hupiko' ) . '</em>' : '' ) . '</p>';
		echo '<p>' . esc_html__( 'Customer preference: ', 'hupiko' ) . '<strong>' . esc_html( self::resolution_label( $resolution ) ) . '</strong>'
			. ( 'refund' !== $resolution ? ' <em>' . esc_html__( '(the right to a refund remains - if the customer wishes, complete with a refund)', 'hupiko' ) . '</em>' : '' ) . '</p>';
		if ( $exchange_bd && is_wp_error( $exchange_bd ) ) {
			echo '<p style="color:#b32d2e;">' . esc_html__( 'Exchange not possible: ', 'hupiko' ) . esc_html( $exchange_bd->get_error_message() ) . '</p>';
		}

		echo '<p><select name="refund_mode" class="wc-enhanced-select hupiko-refund-mode" style="width:100%;">';
		if ( $show_exchange ) {

			if ( $diff > 0 ) {
				/* translators: %s: price difference amount */
				$diff_label = sprintf( __( 'difference +%s (collect from the customer manually, e.g. bank transfer)', 'hupiko' ), wp_strip_all_tags( wc_price( $diff, array( 'currency' => $currency ) ) ) );
			} elseif ( $diff < 0 ) {
				/* translators: %s: refunded difference amount */
				$diff_label = sprintf( __( 'difference %s is paid back to the customer manually (e.g. bank transfer)', 'hupiko' ), wp_strip_all_tags( wc_price( -$diff, array( 'currency' => $currency ) ) ) );
			} else {
				$diff_label = __( 'no price difference', 'hupiko' );
			}
			echo '<option value="exchange" selected>' . esc_html__( 'Complete with exchange (no order is created) - ', 'hupiko' ) . esc_html( $diff_label ) . '</option>';
		}
		if ( $show_coupon ) {
			echo '<option value="coupon"' . ( $prefer_coupon ? ' selected' : '' ) . '>' . esc_html__( 'Issue store coupon - ', 'hupiko' )
				. esc_html( wp_strip_all_tags( wc_price( $coupon_total, array( 'currency' => $currency ) ) ) )
				/* translators: %d: bonus percentage */
				. ( $bonus > 0 ? esc_html( sprintf( __( ' (%d%% bonus included)', 'hupiko' ), (int) $bonus ) ) : '' ) . '</option>';
		}
		if ( $can_gw ) {
			echo '<option value="gateway">' . esc_html__( 'Automatically refund to payment method (', 'hupiko' ) . esc_html( $order->get_payment_method_title() ) . ')</option>';
		}
		echo '<option value="manual"' . ( $can_gw || $prefer_coupon || $prefer_exchange ? '' : ' selected' ) . '>' . esc_html__( 'Refunded (bank/POS panel)', 'hupiko' ) . '</option>';
		echo '<option value="none">' . esc_html__( 'Do not create a refund record', 'hupiko' ) . '</option>';
		echo '</select></p>';
		echo '<p>';

		echo '<label style="display:block;margin:2px 0;"><input type="checkbox" name="restock" value="1"> ' . esc_html__( 'Restore stock', 'hupiko' ) . '</label>';
		echo '<label style="display:block;margin:2px 0;"><input type="checkbox" name="include_shipping" value="1"' . ( $full ? ' checked' : '' ) . '> ' . esc_html__( 'Also refund the original shipping cost', 'hupiko' ) . '</label>';

		echo '<label style="display:block;margin:2px 0;"><input type="checkbox" name="returnless" value="1"> ' . esc_html__( 'The product stays with the customer (no return shipment required)', 'hupiko' ) . '</label>';
		if ( $show_exchange ) {

			echo '<label class="hupiko-exchange-stock" style="display:block;margin:2px 0;"><input type="checkbox" name="exchange_reduce_stock" value="1" checked> ' . esc_html__( 'Reduce the outgoing exchange product stock', 'hupiko' ) . '</label>';
			wp_print_inline_script_tag( '( function () {
				var mode = document.querySelector( ".hupiko-refund-mode" );
				var box = document.querySelector( ".hupiko-exchange-stock" );
				if ( ! mode || ! box ) { return; }
				function upd() { box.style.display = "exchange" === mode.value ? "" : "none"; }
				mode.addEventListener( "change", upd );
				if ( window.jQuery ) { jQuery( mode ).on( "change", upd ); }
				upd();
			} )();' );
		}
		echo '</p><hr>';
	}

	private static function render_admin_detail( $return_id ) {
		$status  = self::get_status( $return_id );
		$order   = wc_get_order( absint( get_post_meta( $return_id, '_order_id', true ) ) );
		$reasons = self::reasons();

		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=hupiko-returns' ) ) . '">&larr; ' . esc_html__( 'All requests', 'hupiko' ) . '</a></p>';

		if ( self::is_migrated( $return_id ) ) {
			$old_code = (string) get_post_meta( $return_id, '_hupiko_warranty_code', true );
			echo '<div class="notice notice-info inline" style="margin:0 0 12px;"><p>'
				/* translators: %s: old RMA code */
				. sprintf( esc_html__( 'This request was migrated from the WooCommerce Warranty plugin (old RMA code: %s). Migrated requests never send automatic emails or SMS to the customer - not during migration and not on future status changes. If you continue processing this request, inform the customer yourself (phone, WhatsApp or email).', 'hupiko' ), esc_html( '' !== $old_code ? $old_code : '-' ) )
				. '</p></div>';
		}

		$pending = get_post_meta( $return_id, '_pending_email', true );
		if ( is_array( $pending ) ) {
			$remaining = max( 0, (int) $pending['due'] - time() );
			/* translators: %d: minutes */
			$timing = $remaining > 0 ? sprintf( __( 'in ~%d min', 'hupiko' ), (int) ceil( $remaining / MINUTE_IN_SECONDS ) ) : __( 'shortly', 'hupiko' );
			$pending_label = self::status_label( $pending['status'] );
			/* translators: 1: status label, 2: timing text */
			echo '<p class="description" style="color:#646970;margin:0 0 12px;">' . sprintf( esc_html__( 'The "%1$s" email will be sent to the customer %2$s; if you revert the status within this time it will not be sent.', 'hupiko' ), esc_html( $pending_label ), esc_html( $timing ) ) . '</p>';
		}

		echo '<div id="poststuff" class="hupiko-return-columns"><div id="post-body" class="metabox-holder columns-2">';

		echo '<div id="post-body-content">';

		echo '<div class="postbox woocommerce-order-data"><div id="order_data" class="panel">';
		/* translators: %d: return request id */
		echo '<h2 class="woocommerce-order-data__heading">' . sprintf( esc_html__( 'Request %s details', 'hupiko' ), esc_html( self::format_number( $return_id ) ) ) . ' ' . wp_kses( self::status_badge( $status ), self::badge_allowed_html() ) . '</h2>';
		if ( $order ) {
			echo '<p class="woocommerce-order-data__meta order_number">' . esc_html__( 'Order ', 'hupiko' ) . '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>'
				/* translators: %s: creation date */
				. sprintf( esc_html__( ' created on %s.', 'hupiko' ), esc_html( get_the_date( 'j F Y H:i', $return_id ) ) ) . '</p>';
		}
		echo '<div class="order_data_column_container">';

		echo '<div class="order_data_column"><h3>' . esc_html__( 'General', 'hupiko' ) . '</h3><div class="address">';
		if ( $order ) {
			echo '<p><strong>' . esc_html__( 'Order:', 'hupiko' ) . '</strong> <a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a> (' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . ')</p>';
			echo '<p><strong>' . esc_html__( 'Payment method:', 'hupiko' ) . '</strong> ' . esc_html( $order->get_payment_method_title() ? $order->get_payment_method_title() : '-' ) . '</p>';
			$user_id = $order->get_user_id();
			echo '<p><strong>' . esc_html__( 'Customer:', 'hupiko' ) . '</strong> ' . ( $user_id
				? '<a href="' . esc_url( get_edit_user_link( $user_id ) ) . '">' . esc_html( get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : '#' . $user_id ) . '</a>'
				: esc_html__( 'Guest', 'hupiko' ) ) . '</p>';
		}
		echo '<p><strong>' . esc_html__( 'Resolution preference:', 'hupiko' ) . '</strong> ' . esc_html( self::resolution_label( self::get_resolution( $return_id ) ) ) . '</p>';
		$coupon_code = (string) get_post_meta( $return_id, '_coupon_code', true );
		if ( '' !== $coupon_code ) {
			$coupon_id      = absint( get_post_meta( $return_id, '_coupon_id', true ) );
			$coupon_expires = (string) get_post_meta( $return_id, '_coupon_expires', true );
			echo '<p><strong>' . esc_html__( 'Issued coupon:', 'hupiko' ) . '</strong> '
				. ( $coupon_id ? '<a href="' . esc_url( (string) get_edit_post_link( $coupon_id ) ) . '">' . esc_html( $coupon_code ) . '</a>' : esc_html( $coupon_code ) )
				. ' - ' . wp_kses_post( wc_price( (float) get_post_meta( $return_id, '_coupon_amount', true ), array( 'currency' => $order ? $order->get_currency() : '' ) ) )
				. ( '' !== $coupon_expires ? ' (' . esc_html__( 'expiry: ', 'hupiko' ) . esc_html( date_i18n( 'j F Y', strtotime( $coupon_expires ) - DAY_IN_SECONDS ) ) . ')' : '' ) . '</p>';
		}
		if ( 'exchange' === get_post_meta( $return_id, '_refund_mode', true ) ) {
			$ex_diff = (float) get_post_meta( $return_id, '_exchange_difference', true );
			echo '<p><strong>' . esc_html__( 'Exchange:', 'hupiko' ) . '</strong> ' . esc_html__( 'completed without an order', 'hupiko' );
			if ( $ex_diff > 0 ) {
				/* translators: %s: price difference amount */
				echo '<br>' . sprintf( esc_html__( 'Difference to collect from the customer (e.g. bank transfer): %s', 'hupiko' ), wp_kses_post( wc_price( $ex_diff, array( 'currency' => $order ? $order->get_currency() : '' ) ) ) );
			} elseif ( $ex_diff < 0 ) {
				/* translators: %s: price difference amount */
				echo '<br>' . sprintf( esc_html__( 'Difference to pay back to the customer (e.g. bank transfer): %s', 'hupiko' ), wp_kses_post( wc_price( -$ex_diff, array( 'currency' => $order ? $order->get_currency() : '' ) ) ) );
			}
			$ex_tr = get_post_meta( $return_id, '_exchange_tracking', true );
			if ( is_array( $ex_tr ) && ! empty( $ex_tr['tracking_number'] ) ) {
				echo '<br>' . esc_html__( 'Shipment: ', 'hupiko' ) . '<strong>' . esc_html( trim( $ex_tr['carrier'] . ' ' . $ex_tr['tracking_number'] ) ) . '</strong>';
			} else {
				echo '<br><em>' . esc_html__( 'Shipment tracking has not been entered yet.', 'hupiko' ) . '</em>';
			}
			echo '</p>';
		}
		$iban = get_post_meta( $return_id, '_iban', true );
		if ( $iban ) {
			echo '<p><strong>' . esc_html__( 'Return IBAN:', 'hupiko' ) . '</strong> ' . esc_html( get_post_meta( $return_id, '_iban_name', true ) ) . '<br>' . esc_html( $iban ) . '</p>';
		}
		if ( get_post_meta( $return_id, '_returnless', true ) ) {
			echo '<p><strong>' . esc_html__( 'The product stayed with the customer (no return shipment was requested).', 'hupiko' ) . '</strong></p>';
		}
		echo '<p><strong>' . esc_html__( 'Request date:', 'hupiko' ) . '</strong> ' . esc_html( get_the_date( 'j F Y H:i', $return_id ) ) . '</p>';
		$note = get_post_meta( $return_id, '_customer_note', true );
		if ( $note ) {
			echo '<p><strong>' . esc_html__( 'Customer description:', 'hupiko' ) . '</strong> ' . esc_html( $note ) . '</p>';
		}
		$reject = get_post_meta( $return_id, '_reject_reason', true );
		if ( $reject ) {
			echo '<p><strong>' . esc_html__( 'Rejection reason:', 'hupiko' ) . '</strong> ' . esc_html( $reject ) . '</p>';
		}
		echo '</div></div>';

		echo '<div class="order_data_column"><h3>' . esc_html__( 'Invoice', 'hupiko' ) . '</h3><div class="address">';
		if ( $order ) {
			$billing = $order->get_formatted_billing_address();
			echo '<p>' . ( $billing ? wp_kses_post( $billing ) : esc_html__( 'No billing address provided.', 'hupiko' ) ) . '</p>';
			if ( $order->get_billing_email() ) {
				echo '<p><strong>' . esc_html__( 'Email address:', 'hupiko' ) . '</strong><a href="mailto:' . esc_attr( $order->get_billing_email() ) . '">' . esc_html( $order->get_billing_email() ) . '</a></p>';
			}
			if ( $order->get_billing_phone() ) {
				echo '<p><strong>' . esc_html__( 'Phone:', 'hupiko' ) . '</strong><a href="tel:' . esc_attr( $order->get_billing_phone() ) . '">' . esc_html( $order->get_billing_phone() ) . '</a></p>';
			}
			$invoice_type = $order->get_meta( '_billing_invoice_type' );
			if ( $invoice_type ) {
				echo '<p><strong>' . esc_html__( 'Invoice type:', 'hupiko' ) . '</strong> ' . esc_html( 'kurumsal' === $invoice_type ? __( 'Corporate', 'hupiko' ) : __( 'Individual', 'hupiko' ) ) . '</p>';
			}
			if ( $order->get_meta( '_billing_tax_number' ) ) {
				echo '<p><strong>' . esc_html__( 'Turkish ID/Tax No:', 'hupiko' ) . '</strong> ' . esc_html( $order->get_meta( '_billing_tax_number' ) ) . '</p>';
			}
			if ( $order->get_meta( '_billing_tax_office' ) ) {
				echo '<p><strong>' . esc_html__( 'Tax office:', 'hupiko' ) . '</strong> ' . esc_html( $order->get_meta( '_billing_tax_office' ) ) . '</p>';
			}
		}
		echo '</div></div>';

		echo '<div class="order_data_column"><h3>' . esc_html__( 'Shipping', 'hupiko' ) . '</h3><div class="address">';
		if ( $order ) {
			$shipping = $order->get_formatted_shipping_address();
			echo '<p>' . ( $shipping ? wp_kses_post( $shipping ) : esc_html__( 'Same as billing address.', 'hupiko' ) ) . '</p>';
			if ( $order->get_customer_note() ) {
				echo '<p><strong>' . esc_html__( 'Note from customer:', 'hupiko' ) . '</strong> ' . esc_html( $order->get_customer_note() ) . '</p>';
			}
		}
		$shipping_info = self::shipping_info_text();
		if ( '' !== $shipping_info ) {
			echo '<p><strong>' . esc_html__( 'Return shipping details (from settings):', 'hupiko' ) . '</strong> ' . esc_html( $shipping_info ) . '</p>';
		}
		echo '</div></div>';

		echo '<div class="clear"></div></div>';
		echo '</div></div>';

		$currency = $order ? $order->get_currency() : '';
		$total    = 0.0;

		$items_editable = $order && in_array( $status, array( 'requested', 'awaiting', 'received' ), true );
		$current_rows   = self::get_items( $return_id );
		$available      = $items_editable ? self::returnable_items( $order, true ) : array();
		$addable        = $available;
		foreach ( $current_rows as $row ) {
			unset( $addable[ $row['order_item_id'] ] );
		}

		echo '<div class="postbox" id="woocommerce-order-items"><div class="postbox-header"><h2>' . esc_html__( 'Return Items', 'hupiko' ) . '</h2></div><div class="inside">';
		if ( $items_editable ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="hupiko-items-form">';
			wp_nonce_field( 'hupiko_return_items' );
			echo '<input type="hidden" name="action" value="hupiko_return_items">';
			echo '<input type="hidden" name="return_id" value="' . (int) $return_id . '">';
		}
		echo '<div class="woocommerce_order_items_wrapper"><table cellpadding="0" cellspacing="0" class="woocommerce_order_items">';
		echo '<thead><tr><th class="item" colspan="2">' . esc_html__( 'Item', 'hupiko' ) . '</th><th class="item_cost">' . esc_html__( 'Unit', 'hupiko' ) . '</th><th class="quantity">' . esc_html__( 'Quantity', 'hupiko' ) . '</th><th class="line_cost">' . esc_html__( 'Total', 'hupiko' ) . '</th></tr></thead>';
		echo '<tbody id="order_line_items">';
		foreach ( $current_rows as $row ) {
			$item_id     = (int) $row['order_item_id'];
			$item        = $order ? $order->get_item( $item_id ) : false;
			$product     = $item ? $item->get_product() : false;
			$qty         = (int) $row['qty'];
			$unit_amount = 0.0;
			if ( $item && $item->get_quantity() > 0 ) {
				$unit_amount = ( (float) $item->get_total() + (float) $item->get_total_tax() ) / $item->get_quantity();
			}
			$line_amount = $unit_amount * min( $qty, $item ? (int) $item->get_quantity() : $qty );
			$total      += $line_amount;
			echo '<tr class="item">';
			echo '<td class="thumb"><div class="wc-order-item-thumbnail">' . ( $product ? wp_kses_post( $product->get_image( array( 40, 40 ) ) ) : wp_kses_post( wc_placeholder_img( array( 40, 40 ) ) ) ) . '</div></td>';
			echo '<td class="name">';
			if ( $product && $product->get_id() ) {
				$edit_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
				echo '<a href="' . esc_url( (string) get_edit_post_link( $edit_id ) ) . '" class="wc-order-item-name">' . esc_html( $row['name'] ) . '</a>';
			} else {
				echo '<span class="wc-order-item-name">' . esc_html( $row['name'] ) . '</span>';
			}
			if ( $product && $product->get_sku() ) {
				echo '<div class="wc-order-item-sku"><strong>SKU:</strong> ' . esc_html( $product->get_sku() ) . '</div>';
			}
			echo '<table cellspacing="0" class="display_meta"><tbody><tr><th>' . esc_html__( 'Reason:', 'hupiko' ) . '</th><td><p>' . esc_html( isset( $reasons[ $row['reason'] ] ) ? $reasons[ $row['reason'] ] : $row['reason'] ) . '</p></td></tr>';
			if ( isset( $row['exchange_label'] ) ) {
				echo '<tr><th>' . esc_html__( 'Exchange:', 'hupiko' ) . '</th><td><p>' . esc_html( $row['exchange_label'] ) . '</p></td></tr>';
			}
			echo '</tbody></table>';
			if ( $items_editable ) {
				echo '<div class="edit" style="display:none;"><label style="color:#b32d2e;"><input type="checkbox" name="items[' . (int) $item_id . '][remove]" value="1"> ' . esc_html__( 'Remove from the request', 'hupiko' ) . '</label></div>';
			}
			echo '</td>';
			echo '<td class="item_cost" width="1%"><div class="view">' . wp_kses_post( wc_price( $unit_amount, array( 'currency' => $currency ) ) ) . '</div></td>';
			echo '<td class="quantity" width="1%"><div class="view">' . esc_html( '× ' . $qty ) . '</div>';
			if ( $items_editable ) {

				$qty_max = $qty + ( isset( $available[ $item_id ] ) ? (int) $available[ $item_id ]['remaining'] : 0 );
				echo '<div class="edit" style="display:none;"><input type="number" name="items[' . (int) $item_id . '][qty]" value="' . (int) $qty . '" min="1" max="' . (int) $qty_max . '" step="1" style="width:64px;"></div>';
			}
			echo '</td>';
			echo '<td class="line_cost" width="1%"><div class="view">' . wp_kses_post( wc_price( $line_amount, array( 'currency' => $currency ) ) ) . '</div></td>';
			echo '</tr>';
		}

		foreach ( $addable as $item_id => $info ) {
			$item        = $order->get_item( $item_id );
			$product     = $item instanceof WC_Order_Item_Product ? $item->get_product() : false;
			$unit_amount = $item && $item->get_quantity() > 0 ? ( (float) $item->get_total() + (float) $item->get_total_tax() ) / $item->get_quantity() : 0.0;
			echo '<tr class="item hupiko-item-add" style="display:none;background:#fcf9e8;">';
			echo '<td class="thumb"><div class="wc-order-item-thumbnail">' . ( $product ? wp_kses_post( $product->get_image( array( 40, 40 ) ) ) : wp_kses_post( wc_placeholder_img( array( 40, 40 ) ) ) ) . '</div></td>';
			echo '<td class="name"><span class="wc-order-item-name">' . esc_html( $info['name'] ) . '</span>'
				. ( empty( $info['non_returnable'] ) ? '' : ' <span style="color:#996800;">(' . esc_html__( 'non-returnable - accepting it is at your discretion', 'hupiko' ) . ')</span>' );
			echo '<div style="margin-top:4px;"><label><input type="checkbox" name="add[' . (int) $item_id . '][selected]" value="1"> <strong>' . esc_html__( 'Add to the request', 'hupiko' ) . '</strong></label> ';
			echo '<select name="add[' . (int) $item_id . '][reason]" style="margin-left:8px;">';
			foreach ( $reasons as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select></div>';
			echo '</td>';
			echo '<td class="item_cost" width="1%"><div class="view">' . wp_kses_post( wc_price( $unit_amount, array( 'currency' => $currency ) ) ) . '</div></td>';
			echo '<td class="quantity" width="1%"><input type="number" name="add[' . (int) $item_id . '][qty]" value="1" min="1" max="' . (int) $info['remaining'] . '" step="1" style="width:64px;"></td>';
			echo '<td class="line_cost" width="1%">&ndash;</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		echo '<div class="wc-order-data-row wc-order-totals-items"><table class="wc-order-totals"><tbody>';
		echo '<tr><td class="label">' . esc_html__( 'Refund amount (items):', 'hupiko' ) . '</td><td width="1%"></td><td class="total">' . wp_kses_post( wc_price( $total, array( 'currency' => $currency ) ) ) . '</td></tr>';
		echo '</tbody></table><div class="clear"></div></div>';
		if ( $items_editable ) {
			echo '<div class="wc-order-data-row" style="text-align:left;">';
			echo '<button type="button" class="button hupiko-items-edit">' . esc_html__( 'Edit items', 'hupiko' ) . '</button>';
			echo '<span class="hupiko-items-editing" style="display:none;">';
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Save items', 'hupiko' ) . '</button> ';
			echo '<a href="' . esc_url( add_query_arg( array( 'page' => 'hupiko-returns', 'return_id' => $return_id ), admin_url( 'admin.php' ) ) ) . '" class="button">' . esc_html__( 'Cancel', 'hupiko' ) . '</a>';
			echo '<span class="description" style="display:block;margin-top:6px;">' . esc_html__( 'Use this when the package differs from the request (different quantity or product). Refund and stock are later calculated from the edited quantities; no email is sent to the customer.', 'hupiko' ) . '</span>';
			echo '</span></div>';
			echo '</form>';
			wp_print_inline_script_tag( '( function () {
				var form = document.getElementById( "hupiko-items-form" );
				if ( ! form ) { return; }
				var start = form.querySelector( ".hupiko-items-edit" );
				start.addEventListener( "click", function () {
					start.style.display = "none";
					form.querySelectorAll( ".hupiko-items-editing" ).forEach( function ( el ) { el.style.display = ""; } );
					form.querySelectorAll( "tr.hupiko-item-add" ).forEach( function ( el ) { el.style.display = ""; } );
					form.querySelectorAll( "div.edit" ).forEach( function ( el ) {
						el.style.display = "";
						var prev = el.previousElementSibling;
						if ( prev && prev.classList.contains( "view" ) ) { prev.style.display = "none"; }
					} );
				} );
			} )();' );
		}
		echo '</div></div>';

		$photos = get_post_meta( $return_id, '_photos', true );
		if ( is_array( $photos ) && $photos ) {
			echo '<div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Photos', 'hupiko' ) . '</h2></div><div class="inside"><p>';
			foreach ( $photos as $attachment_id ) {
				$full  = wp_get_attachment_url( $attachment_id );
				$thumb = wp_get_attachment_image( $attachment_id, array( 120, 120 ) );
				if ( $full && $thumb ) {
					echo '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener" style="margin-right:8px;">' . wp_get_attachment_image( $attachment_id, array( 120, 120 ) ) . '</a>';
				}
			}
			echo '</p></div></div>';
		}

		$log = get_post_meta( $return_id, '_log', true );
		if ( is_array( $log ) && $log ) {

			$groups = array();
			foreach ( $log as $entry ) {
				$key = $entry['time'] . '|' . $entry['user'];
				if ( ! isset( $groups[ $key ] ) ) {
					$groups[ $key ] = array( 'time' => $entry['time'], 'user' => $entry['user'], 'events' => array() );
				}
				$groups[ $key ]['events'][] = $entry['event'];
			}
			$groups    = array_reverse( $groups );
			$visible   = 5;
			$hidden_ct = max( 0, count( $groups ) - $visible );

			echo '<div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Event History', 'hupiko' ) . '</h2></div><div class="inside"><ul class="order_notes hupiko-log">';
			$i = 0;
			foreach ( $groups as $group ) {
				$i++;
				$hidden = $i > $visible;
				$ts     = strtotime( $group['time'] );
				$lines  = array();
				foreach ( $group['events'] as $ev ) {
					$lines[] = self::localize_log_event( $ev );
				}
				echo '<li class="note' . ( $hidden ? ' hupiko-log-hidden' : '' ) . '"' . ( $hidden ? ' style="display:none;"' : '' ) . '><div class="note_content"><p>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p></div>';
				/* translators: 1: date (HTML abbr element), 2: user name */
				echo '<p class="meta">' . sprintf( esc_html__( '%1$s by %2$s', 'hupiko' ), '<abbr class="exact-date" title="' . esc_attr( $group['time'] ) . '">' . esc_html( date_i18n( 'j F Y H:i', $ts ) ) . '</abbr>', esc_html( $group['user'] ) ) . '</p></li>';
			}
			echo '</ul>';
			if ( $hidden_ct > 0 ) {
				/* translators: %d: number of older, currently hidden event-history entries */
				echo '<p class="hupiko-log-more-wrap"><button type="button" class="button-link hupiko-log-more" aria-expanded="false">' . esc_html( sprintf( __( 'Show older (%d)', 'hupiko' ), $hidden_ct ) ) . '</button></p>';
				wp_print_inline_script_tag( '( function () {
					var btns = document.querySelectorAll( ".hupiko-log-more" );
					btns.forEach( function ( b ) {
						b.addEventListener( "click", function () {
							var box = b.closest( ".inside" );
							if ( box ) { box.querySelectorAll( ".hupiko-log-hidden" ).forEach( function ( el ) { el.style.display = ""; el.classList.remove( "hupiko-log-hidden" ); } ); }
							b.setAttribute( "aria-expanded", "true" );
							var wrap = b.closest( ".hupiko-log-more-wrap" );
							if ( wrap ) { wrap.style.display = "none"; }
						} );
					} );
				} )();' );
			}
			echo '</div></div>';
		}

		echo '</div>';

		echo '<div id="postbox-container-1" class="postbox-container">';

		$next = array_values( self::TRANSITIONS[ $status ] );
		if ( $next ) {

			$opt_label = function ( $target ) use ( $status ) {
				if ( 'requested' === $target ) {
					return 'awaiting' === $status ? __( 'Request Received (undo approval)', 'hupiko' ) : __( 'Request Received (reopen)', 'hupiko' );
				}
				if ( 'cancelled' === $target ) {
					return __( 'Withdrawn (on behalf of the customer)', 'hupiko' );
				}

				if ( 'awaiting' === $target && in_array( $status, array( 'received', 'completed' ), true ) ) {
					return __( 'Awaiting Product Shipment (reopen)', 'hupiko' );
				}
				if ( 'received' === $target && 'completed' === $status ) {
					return __( 'Product Received (reopen)', 'hupiko' );
				}
				return self::status_label( $target );
			};
			$reopen_warn = '';
			if ( 'completed' === $status && 'exchange' === get_post_meta( $return_id, '_refund_mode', true ) ) {
				$reopen_warn = __( ' The 0 TL WC refund record is NOT deleted and the outgoing product stock reduction is NOT reverted; adjust the stock manually if needed.', 'hupiko' );
			} elseif ( 'completed' === $status && get_post_meta( $return_id, '_coupon_id', true ) ) {
				$reopen_warn = __( ' The issued store coupon and the 0 TL WC refund record are NOT deleted; if needed, deactivate the coupon from WooCommerce > Coupons.', 'hupiko' );
			} elseif ( 'completed' === $status && get_post_meta( $return_id, '_refund_id', true ) ) {
				$reopen_warn = __( ' The created WC refund record is NOT deleted; if needed, remove it from the order screen.', 'hupiko' );
			}

			echo '<div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Change Status', 'hupiko' ) . '</h2></div><div class="inside">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'hupiko_return_status' );
			echo '<input type="hidden" name="action" value="hupiko_return_status">';
			echo '<input type="hidden" name="return_id" value="' . (int) $return_id . '">';
			echo '<p><select name="new_status" class="wc-enhanced-select hupiko-status-select" style="width:100%;">';
			echo '<option value="">' . esc_html__( '- Select a new status -', 'hupiko' ) . '</option>';
			foreach ( $next as $target ) {
				echo '<option value="' . esc_attr( $target ) . '">' . esc_html( $opt_label( $target ) ) . '</option>';
			}
			echo '</select></p>';

			if ( in_array( 'completed', $next, true ) ) {
				echo '<div class="hupiko-status-field" data-status="completed" style="display:none;">';
				self::render_refund_options( $return_id, $order );
				echo '</div>';
			}

			if ( in_array( 'rejected', $next, true ) ) {
				echo '<div class="hupiko-status-field" data-status="rejected" style="display:none;">';
				echo '<p><label>' . esc_html__( 'Rejection reason', 'hupiko' ) . ' <strong>' . esc_html__( '(required - shown to the customer)', 'hupiko' ) . '</strong></label><br><textarea name="note_rejected" rows="2" style="width:100%;"></textarea></p>';
				echo '</div>';
			}

			$note_targets = array_values( array_intersect( $next, array( 'awaiting', 'received', 'completed', 'requested' ) ) );
			if ( $note_targets ) {
				echo '<div class="hupiko-status-field" data-status="' . esc_attr( implode( ' ', $note_targets ) ) . '" style="display:none;">';
				echo '<p><label>' . esc_html__( 'Note (optional)', 'hupiko' ) . '</label><br><textarea name="note_general" rows="2" style="width:100%;"></textarea>';
				echo '<span class="description hupiko-note-hint"></span></p>';
				echo '</div>';
			}

			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Update', 'hupiko' ) . '</button></p>';
			echo '</form></div></div>';

			$hints = wp_json_encode( array(
				'awaiting'  => __( 'Added to the approval email; return shipping details are sent automatically from the settings.', 'hupiko' ),
				'received'  => __( 'Added to the "product received" email sent to the customer.', 'hupiko' ),
				'completed' => __( 'Added to the "completed" email sent to the customer.', 'hupiko' ),
				'requested' => __( 'Recorded only in the event history; no email is sent to the customer.', 'hupiko' ) . $reopen_warn,
			) );
			wp_print_inline_script_tag( '( function () {
				var f = document.querySelector( ".hupiko-status-select" );
				if ( ! f ) { return; }
				var hints = ' . $hints . ';
				var fields = document.querySelectorAll( ".hupiko-status-field" );
				function upd() {
					var v = f.value;
					fields.forEach( function ( el ) {
						var on = ( " " + el.getAttribute( "data-status" ) + " " ).indexOf( " " + v + " " ) !== -1;
						el.style.display = on ? "" : "none";
					} );
					var rej = document.querySelector( "textarea[name=note_rejected]" );
					if ( rej ) { rej.required = ( "rejected" === v ); }
					var hint = document.querySelector( ".hupiko-note-hint" );
					if ( hint ) { hint.textContent = hints[ v ] ? " " + hints[ v ] : ""; }
				}
				f.addEventListener( "change", upd );
				if ( window.jQuery ) { jQuery( f ).on( "change", upd ); }
				upd();
			} )();' );
		}

		if ( in_array( $status, array( 'requested', 'awaiting', 'received' ), true ) ) {
			$cur_resolution = self::get_resolution( $return_id );
			$res_options    = array( 'refund' => self::resolution_label( 'refund' ) );
			if ( self::credit_enabled() ) {
				$res_options['store_credit'] = self::resolution_label( 'store_credit' );
			}
			if ( self::exchange_enabled() ) {
				$res_options['exchange'] = self::resolution_label( 'exchange' );
			}
			echo '<div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Customer Preference', 'hupiko' ) . '</h2></div><div class="inside">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'hupiko_return_update' );
			echo '<input type="hidden" name="action" value="hupiko_return_update">';
			echo '<input type="hidden" name="return_id" value="' . (int) $return_id . '">';
			echo '<p><label>' . esc_html__( 'Resolution preference', 'hupiko' ) . '</label><br><select name="resolution" class="hupiko-resolution-edit" style="width:100%;">';
			foreach ( $res_options as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $cur_resolution, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></p>';

			if ( isset( $res_options['exchange'] ) && $order ) {
				echo '<div class="hupiko-resolution-targets"' . ( 'exchange' === $cur_resolution ? '' : ' style="display:none;"' ) . '>';
				foreach ( self::get_items( $return_id ) as $row ) {
					$item_id = (int) $row['order_item_id'];
					$allowed = self::exchange_targets( $order->get_item( $item_id ) );
					$current = isset( $row['exchange_to'] ) ? (int) $row['exchange_to'] : 0;

					$is_custom = $current > 0 && ! isset( $allowed[ $current ] );
					echo '<p class="hupiko-res-target-row"><label>' . esc_html( $row['name'] ) . '</label><br><select name="resolution_target[' . (int) $item_id . ']" class="hupiko-res-target" style="width:100%;">';
					foreach ( $allowed as $target_id => $label ) {
						echo '<option value="' . (int) $target_id . '"' . selected( ! $is_custom && $current === (int) $target_id, true, false ) . '>' . esc_html( $label ) . '</option>';
					}

					echo '<option value="__custom__"' . selected( $is_custom, true, false ) . '>' . esc_html__( 'Another product…', 'hupiko' ) . '</option>';
					echo '</select>';
					echo '<span class="hupiko-res-custom" style="display:' . ( $is_custom ? 'block' : 'none' ) . ';margin-top:6px;">';
					echo '<select class="wc-product-search" name="resolution_target_custom[' . (int) $item_id . ']" style="width:100%;" data-placeholder="' . esc_attr__( 'Search for a product…', 'hupiko' ) . '" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">';
					if ( $is_custom ) {
						$alt = wc_get_product( $current );
						if ( $alt ) {
							echo '<option value="' . (int) $current . '" selected>' . esc_html( $alt->get_formatted_name() ) . '</option>';
						}
					}
					echo '</select></span></p>';
				}
				echo '</div>';
				wp_print_inline_script_tag( '( function () {
					var sel = document.querySelector( ".hupiko-resolution-edit" );
					var box = document.querySelector( ".hupiko-resolution-targets" );
					if ( ! sel || ! box ) { return; }
					function upd() { box.style.display = "exchange" === sel.value ? "" : "none"; }
					sel.addEventListener( "change", upd );
					if ( window.jQuery ) { jQuery( sel ).on( "change", upd ); }
					upd();
					box.querySelectorAll( ".hupiko-res-target" ).forEach( function ( t ) {
						var custom = t.parentNode.querySelector( ".hupiko-res-custom" );
						if ( ! custom ) { return; }
						function tUpd() { custom.style.display = "__custom__" === t.value ? "block" : "none"; }
						t.addEventListener( "change", tUpd );
						if ( window.jQuery ) { jQuery( t ).on( "change", tUpd ); }
					} );
				} )();' );
			}
			echo '<p><button type="submit" class="button">' . esc_html__( 'Update Preference', 'hupiko' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Use after agreeing with the customer (e.g. they were convinced to an exchange, or the target is out of stock and they switched to a refund). The change is recorded in the event history; no email is sent to the customer. Note: a refund may require the IBAN below.', 'hupiko' ) . '</p>';
			echo '</form></div></div>';
		}

		if ( in_array( $status, array( 'requested', 'awaiting', 'received' ), true ) ) {
			echo '<div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Edit Details', 'hupiko' ) . '</h2></div><div class="inside">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'hupiko_return_update' );
			echo '<input type="hidden" name="action" value="hupiko_return_update">';
			echo '<input type="hidden" name="return_id" value="' . (int) $return_id . '">';
			echo '<p><label>' . esc_html__( 'IBAN account holder', 'hupiko' ) . '</label><br><input type="text" name="iban_name" style="width:100%;" value="' . esc_attr( (string) get_post_meta( $return_id, '_iban_name', true ) ) . '"></p>';
			echo '<p><label>IBAN</label><br><input type="text" name="iban" style="width:100%;" value="' . esc_attr( (string) get_post_meta( $return_id, '_iban', true ) ) . '"></p>';
			echo '<p><button type="submit" class="button">' . esc_html__( 'Update Details', 'hupiko' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Changes are recorded in the event history; no email is sent to the customer.', 'hupiko' ) . '</p>';
			echo '</form></div></div>';
		}

		if ( 'exchange' === get_post_meta( $return_id, '_refund_mode', true ) ) {
			$ex_tr       = get_post_meta( $return_id, '_exchange_tracking', true );
			$ex_tr       = is_array( $ex_tr ) ? $ex_tr : array();
			$ex_carrier  = isset( $ex_tr['carrier'] ) ? (string) $ex_tr['carrier'] : '';
			$ex_provider = class_exists( 'Hupiko_Shipping' ) ? Hupiko_Shipping::provider() : '';
			echo '<div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Exchange Shipment', 'hupiko' ) . '</h2></div><div class="inside">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'hupiko_return_update' );
			echo '<input type="hidden" name="action" value="hupiko_return_update">';
			echo '<input type="hidden" name="return_id" value="' . (int) $return_id . '">';
			if ( 'manual' === $ex_provider ) {
				$ex_labels = Hupiko_Shipping::active_carrier_labels();
				$ex_known  = in_array( $ex_carrier, $ex_labels, true );
				echo '<p><label>' . esc_html__( 'Carrier', 'hupiko' ) . '</label><br><select name="exchange_carrier" class="hupiko-ex-carrier" style="width:100%;">';
				echo '<option value="">' . esc_html__( '- Select -', 'hupiko' ) . '</option>';
				foreach ( $ex_labels as $label ) {
					echo '<option value="' . esc_attr( $label ) . '"' . selected( $ex_known && $ex_carrier === $label, true, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '<option value="__other__"' . selected( '' !== $ex_carrier && ! $ex_known, true, false ) . '>' . esc_html__( 'Other…', 'hupiko' ) . '</option>';
				echo '</select>';
				echo '<input type="text" name="exchange_carrier_other" class="hupiko-ex-carrier-other" placeholder="' . esc_attr__( 'Company name', 'hupiko' ) . '" value="' . esc_attr( $ex_known ? '' : $ex_carrier ) . '" style="width:100%;margin-top:6px;display:' . ( ( '' !== $ex_carrier && ! $ex_known ) ? 'block' : 'none' ) . ';">';
				echo '</p>';
				wp_print_inline_script_tag( '( function () {
					var sel = document.querySelector( ".hupiko-ex-carrier" );
					var other = document.querySelector( ".hupiko-ex-carrier-other" );
					if ( ! sel || ! other ) { return; }
					function upd() { other.style.display = "__other__" === sel.value ? "block" : "none"; }
					sel.addEventListener( "change", upd );
					if ( window.jQuery ) { jQuery( sel ).on( "change", upd ); }
				} )();' );
			} else {
				echo '<p><label>' . esc_html__( 'Carrier', 'hupiko' ) . '</label><br><input type="text" name="exchange_carrier" style="width:100%;" value="' . esc_attr( $ex_carrier ) . '"></p>';
			}
			echo '<p><label>' . esc_html__( 'Tracking no', 'hupiko' ) . '</label><br><input type="text" name="exchange_tracking_number" style="width:100%;" value="' . esc_attr( isset( $ex_tr['tracking_number'] ) ? $ex_tr['tracking_number'] : '' ) . '"></p>';
			echo '<p><label>' . esc_html__( 'Tracking link (optional)', 'hupiko' ) . '</label><br><input type="text" name="exchange_tracking_link" style="width:100%;" value="' . esc_attr( isset( $ex_tr['tracking_link'] ) ? $ex_tr['tracking_link'] : '' ) . '"></p>';

			$migrated = self::is_migrated( $return_id );
			echo '<p><button type="submit" class="button button-primary">' . esc_html( $migrated ? __( 'Save', 'hupiko' ) : __( 'Save and email the customer', 'hupiko' ) ) . '</button></p>';
			if ( $migrated ) {
				echo '<p class="description">' . esc_html__( 'This request was migrated from the old plugin: no shipment email is sent to the customer when the tracking changes.', 'hupiko' ) . '</p>';
			} elseif ( 'basitkargo' === $ex_provider ) {
				echo '<p class="description">' . esc_html__( 'The tracking usually arrives from the Basit Kargo panel automatically; use this form only for manual correction. When the tracking number changes, the customer receives a shipment email.', 'hupiko' ) . '</p>';
			} elseif ( 'hupiko' === $ex_provider ) {
				echo '<p class="description">' . esc_html__( 'The tracking usually arrives from the Hupiko panel automatically; use this form only for manual correction. When the tracking number changes, the customer receives a shipment email.', 'hupiko' ) . '</p>';
			} else {
				echo '<p class="description">' . esc_html__( 'When the tracking number changes, the customer receives a shipment email (link is derived automatically from known carriers if left empty).', 'hupiko' ) . '</p>';
			}
			echo '</form></div></div>';
		}

		echo '</div>';
		echo '</div></div>';
	}

	public static function render_page_select_field( $value ) {
		$create_url = wp_nonce_url( admin_url( 'admin-post.php?action=hupiko_create_returns_page' ), 'hupiko-create-returns-page' );
		$requires   = isset( $value['custom_attributes']['data-hupiko-requires'] ) ? (string) $value['custom_attributes']['data-hupiko-requires'] : '';
		?>
		<tr>
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label></th>
			<td class="forminp"<?php if ( '' !== $requires ) { echo ' data-hupiko-requires="' . esc_attr( $requires ) . '"'; } ?>>
				<?php
 ?>
				<span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
					<?php
					wp_dropdown_pages( array(
						'name'              => esc_attr( $value['id'] ),
						'id'                => esc_attr( $value['id'] ),

						'class'             => 'hupiko-page-select',
						'selected'          => absint( $value['value'] ),
						'show_option_none'  => esc_html__( 'Select a page…', 'hupiko' ),
						'option_none_value' => '0',
					) );
					?>
					<a href="<?php echo esc_url( $create_url ); ?>" class="button"><?php echo esc_html__( 'Create new "Return Request" page', 'hupiko' ); ?></a>
				</span>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function create_returns_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-create-returns-page' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}
		$existing = self::returns_page_id();
		if ( $existing ) {
			wp_safe_redirect( add_query_arg( 'hupiko_notice', 'returns_page_exists', Hupiko_Settings::tab_url( 'returns' ) ) );
			exit;
		}
		$page_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __( 'Return Request', 'hupiko' ),
			'post_content' => '[hupiko-returnform]',
		) );
		if ( ! is_wp_error( $page_id ) && $page_id ) {
			update_option( 'hupiko_returns_page_id', $page_id );
		}
		wp_safe_redirect( add_query_arg( 'hupiko_notice', 'returns_page_created', Hupiko_Settings::tab_url( 'returns' ) ) );
		exit;
	}

	public static function open_requests_count() {
		$counts = wp_count_posts( self::CPT );
		$n      = 0;
		foreach ( array( 'hupiko-requested', 'hupiko-awaiting', 'hupiko-received' ) as $st ) {
			if ( $counts && isset( $counts->$st ) ) {
				$n += (int) $counts->$st;
			}
		}
		return $n;
	}

	public static function settings_fields() {

		$section = Hupiko_Settings::current_section();

		$off_note = '';
		if ( ! hupiko_on( 'hupiko_returns_enabled' ) ) {
			$off_note = '<span style="display:block;margin:0 0 12px;padding:8px 12px;border-left:4px solid #dba617;background:#fcf9e8;">'
				. esc_html__( 'The return system is off (it is enabled in the General section); the settings in this section are saved but take effect once the system is turned back on.', 'hupiko' ) . '</span>';
		}

		if ( 'shipping' === $section ) {
			return array(
				array(
					'title' => __( 'Return Shipping', 'hupiko' ),
					'type'  => 'title',
					'desc'  => $off_note . __( 'How the customer ships the product back: your contracted return carrier and code, and when they are shared with the customer.', 'hupiko' ),
					'id'    => 'hupiko_returns_shipping_section',
				),

				array(
					'title'    => __( 'Return carrier', 'hupiko' ),
					'desc'     => __( 'Your contracted return carrier.', 'hupiko' ),
					'hupiko_more' => __( 'Together with the return code, it is shown the moment the customer creates the request and added to confirmation/approval emails.', 'hupiko' ),
					'desc_tip' => false,
					'id'       => 'hupiko_returns_carrier',
					'type'     => 'text',
					'default'  => '',
					'css'      => 'min-width:220px;',
				),
				array(
					'title'    => __( 'Contracted return code', 'hupiko' ),
					'desc'     => __( 'The fixed return code the customer gives at the branch to ship for free.', 'hupiko' ),
					'hupiko_more' => __( 'The fixed return code of your agreement with the carrier: the customer ships for free by telling this code at the branch (no label/payment needed).', 'hupiko' ),
					'desc_tip' => false,
					'id'       => 'hupiko_returns_carrier_code',
					'type'     => 'text',
					'default'  => '',
					'css'      => 'min-width:220px;',
				),
				array(
					'title'    => __( 'Return code sharing time', 'hupiko' ),
					'desc'     => __( 'When should the contracted return code be shown to the customer?', 'hupiko' ),
					'hupiko_more' => __( '"Share after the request is approved": the code is not given until you approve, so it is not distributed unfiltered (safe option). "Share as soon as the request is created": the customer can ship without waiting for approval.', 'hupiko' ),
					'id'       => 'hupiko_returns_share_timing',
					'type'     => 'select',
					'class'    => 'wc-enhanced-select',
					'options'  => array(
						'approval' => __( 'Share after the request is approved', 'hupiko' ),
						'instant'  => __( 'Share as soon as the request is created', 'hupiko' ),
					),
					'default'  => 'approval',
				),
				array( 'type' => 'sectionend', 'id' => 'hupiko_returns_shipping_section' ),
			);
		}

		if ( 'resolutions' === $section ) {
			return array(
				array(
					'title' => __( 'Return Options', 'hupiko' ),
					'type'  => 'title',
					'desc'  => $off_note . __( 'Alternatives you can offer alongside the refund: store coupon and exchange. Legal note: the refund option is always offered and is the default.', 'hupiko' ),
					'id'    => 'hupiko_returns_resolutions_section',
				),
				array(
					'title'    => __( 'Store coupon resolution', 'hupiko' ),
					'desc'     => __( 'Enable', 'hupiko' ),
					'desc_tip' => __( 'The customer can choose a store coupon (store credit) instead of a refund when opening a request.', 'hupiko' ),
					'hupiko_more' => __( 'E.g. a 200 TL discount coupon instead of a 200 TL refund. Legal note: the refund option is always offered and is the default - a coupon is only issued if the customer wishes.', 'hupiko' ),
					'id'       => 'hupiko_returns_credit_enabled',
					'type'     => 'checkbox',
					'default'  => 'no',
				),
				array(
					'title'             => __( 'Coupon bonus (%)', 'hupiko' ),
					'desc'              => __( 'Coupon amount = refund amount + this percentage.', 'hupiko' ),
					'hupiko_more'       => __( 'A bonus that encourages the customer toward the coupon; 0 = no bonus. E.g. with 10%, a 200 TL refund becomes a 220 TL coupon.', 'hupiko' ),
					'id'                => 'hupiko_returns_credit_bonus',
					'type'              => 'number',
					'default'           => '0',
					'css'               => 'width:80px;',
					'custom_attributes' => array( 'min' => 0, 'max' => 100, 'data-hupiko-requires' => 'hupiko_returns_credit_enabled' ),
				),
				array(
					'title'             => __( 'Coupon validity period (days)', 'hupiko' ),
					'desc'              => __( 'The expiry period of the issued coupon. 0 = unlimited.', 'hupiko' ),
					'desc_tip'          => false,
					'id'                => 'hupiko_returns_credit_expiry',
					'type'              => 'number',
					'default'           => '0',
					'css'               => 'width:80px;',
					'custom_attributes' => array( 'min' => 0, 'data-hupiko-requires' => 'hupiko_returns_credit_enabled' ),
				),
				array(
					'title'    => __( 'Exchange resolution', 'hupiko' ),
					'desc'     => __( 'Enable', 'hupiko' ),

				'desc_tip' => __( 'The customer can choose an exchange when opening a request: a new one of the same product or a different size/color.', 'hupiko' ),
				'hupiko_more' => __( 'The exchange shipment is created when the request is completed; a price difference is settled with the customer manually (the store gets in touch, e.g. bank transfer), and if the new product is cheaper the difference is paid back as a refund or coupon. Legal note: the refund option is always offered.', 'hupiko' ),
					'id'       => 'hupiko_returns_exchange_enabled',
					'type'     => 'checkbox',
					'default'  => 'no',
				),
				array( 'type' => 'sectionend', 'id' => 'hupiko_returns_resolutions_section' ),
			);
		}

		$status_options = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$status_options[ str_replace( 'wc-', '', $key ) ] = $label;
		}

		$warn = '';
		if ( ! hupiko_on( 'hupiko_returns_enabled' ) ) {
			$open = self::open_requests_count();
			if ( $open > 0 ) {
				$warn = '<span style="display:block;margin:0 0 12px;padding:8px 12px;border-left:4px solid #b32d2e;background:#fdf0f0;">'
					. esc_html( sprintf(
						/* translators: %d: number of open (requested/awaiting/received) return requests */
						_n(
							'There is %d open return request, but the return system is off and it cannot be managed. Turn the system back on to resolve it.',
							'There are %d open return requests, but the return system is off and they cannot be managed. Turn the system back on to resolve them.',
							$open,
							'hupiko'
						),
						$open
					) ) . '</span>';
			}
		}

		$open_now    = self::open_requests_count();

		$manage_link = '<a class="button hupiko-returns-manage" href="' . esc_url( admin_url( 'admin.php?page=hupiko-returns' ) ) . '" style="display:flex;width:fit-content;align-items:center;gap:8px;margin:0 0 12px;">'
			. esc_html__( 'View Return Requests', 'hupiko' )
			. ( $open_now > 0
				? ' <span class="hk-count" aria-label="' . esc_attr( sprintf(
					/* translators: %d: number of open return requests */
					__( '%d open', 'hupiko' ),
					$open_now
				) ) . '">' . esc_html( number_format_i18n( $open_now ) ) . '</span>'
				: '' )
			. '</a>';
		$fields = array(
			array(
				'title' => __( 'Return Rules', 'hupiko' ),
				'type'  => 'title',
				'desc'  => $manage_link . $warn . __( 'Customers open a return/withdrawal request from My Account > Order detail (guests via the link in their email); requests are managed from the WooCommerce > Return Requests screen. Legal note: the return shipping cost cannot be charged to the customer and withdrawal requires no reason - the module works according to these rules.', 'hupiko' ),
				'id'    => 'hupiko_returns_section',
			),
			array(
				'title'    => __( 'Return management system', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'Turns on the return request system: the customer request form, the admin management screen and the notifications.', 'hupiko' ),
				'hupiko_more' => __( 'Note: while off, the Return Requests menu is hidden and open/pending requests cannot be managed - do not turn the system off while there are open requests.', 'hupiko' ),
				'id'       => 'hupiko_returns_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'   => __( 'Request number prefix', 'hupiko' ),
				'desc'    => __( 'The prefix shown in front of return numbers (e.g. IADE-10385).', 'hupiko' ),
				'hupiko_more' => __( 'Return requests share the same ID pool as orders; this prefix is shown in front of the number on all screens and emails so they can be told apart (e.g. IADE-10385). Leave empty to show the plain number.', 'hupiko' ),
				'id'      => 'hupiko_returns_number_prefix',
				'type'    => 'text',
				'default' => 'IADE-',
				'css'     => 'width:120px;',
			),
			array(
				'title'       => __( 'Returnable order statuses', 'hupiko' ),
				'desc'        => __( 'A request can only be opened for orders in these statuses.', 'hupiko' ),
				'id'          => 'hupiko_returns_statuses',
				'type'        => 'hupiko_checkgrid',
				'hupiko_mode' => 'include',
				'options'     => $status_options,
				'default'     => array( 'completed', 'shipped' ),
			),
			array(
				'title'             => __( 'Return period (days)', 'hupiko' ),
				'desc'              => __( 'How many days the customer can request a return.', 'hupiko' ),
				'hupiko_more'       => __( 'The countdown starts from the order\'s "Completed" (delivery) date; if that date is unknown, the shipment date is used, otherwise the payment/order date - always in the customer\'s favor. Leave blank to use the withdrawal period on the Agreements tab (default 14). The legal minimum is 14 days.', 'hupiko' ),
				'id'                => 'hupiko_returns_days',
				'type'              => 'number',
				'default'           => '14',
				'css'               => 'width:80px;',
				'custom_attributes' => array( 'min' => 14 ),
			),
			array(
				'title'         => __( 'Return reasons', 'hupiko' ),
				'desc'          => __( 'Checked reasons appear on the customer return form.', 'hupiko' ),
				'hupiko_more'   => __( '"I changed my mind" stays on by law (the right to withdraw without reason).', 'hupiko' ),
				'id'            => 'hupiko_returns_disabled_reasons',
				'type'          => 'hupiko_checkgrid',
				'hupiko_mode'   => 'exclude',
				'hupiko_locked' => array( 'vazgectim' ),
				'options'       => self::all_reasons(),
				'default'       => array(),
			),
			array(
				'title'       => __( 'Custom return reasons', 'hupiko' ),
				'desc'        => __( 'One reason per line. These are added to the reason list on the customer return form.', 'hupiko' ),
				'id'          => 'hupiko_returns_custom_reasons',
				'type'        => 'hupiko_textarea_after',
				'default'     => '',
				'css'         => 'min-width:340px;height:90px;',
				'placeholder' => __( "The color looks different from the photos\nIt arrived later than I needed it", 'hupiko' ),
			),
			array(
				'title'    => __( 'Photo upload', 'hupiko' ),
				'desc'     => __( 'Require a photo for defect/damage returns (mandatory)', 'hupiko' ),
				'desc_tip' => __( 'At most 3 photos, jpg/png, each 2MB. Optional for other reasons.', 'hupiko' ),
				'id'       => 'hupiko_returns_photos',
				'type'     => 'checkbox',
				'default'  => 'yes',
			),
			array(
				'title'       => __( 'Return terms text', 'hupiko' ),
				'desc'        => __( 'Shown above the request form (can be left blank).', 'hupiko' ),
				'desc_tip'    => false,
				'id'          => 'hupiko_returns_terms',

				'type'        => 'hupiko_textarea_after',
				'default'     => '',
				'css'         => 'width:100%;max-width:560px;height:80px;',
				'placeholder' => __( 'Please send the product complete with its box, invoice and any accessories. Products with opened packaging cannot be returned for hygiene reasons.', 'hupiko' ),
			),
			array(
				'title'    => __( 'Guest customer return page', 'hupiko' ),
				'desc'     => __( 'Guest customers fill in their return request on this page after clicking the link in their email.', 'hupiko' ),
				'hupiko_more' => __( 'You can set up the page in one click with the Create new "Return Request" page button. The page opens with your site header, menu and footer and comes with the [hupiko-returnform] shortcode inside. It only opens through the valid link in the email; anyone typing the address directly sees an empty page, so it is safe. Members open requests from My Account > Order detail and never see this page.', 'hupiko' ),
				'id'       => 'hupiko_returns_page_id',
				'type'     => 'hupiko_returns_page_select',
				'default'  => 0,
			),
			array(
				'title'       => __( 'Return request notifications', 'hupiko' ),
				'desc'        => __( 'When a new return request is created, the notification email goes to the accounts checked here.', 'hupiko' ),
				'hupiko_more' => sprintf(
					/* translators: %s: the site admin email address */
					__( 'If nothing is checked and no address is written in the "Additional notification addresses" field, it goes to the site admin address (%s).', 'hupiko' ),
					(string) get_option( 'admin_email' )
				),
				'id'          => 'hupiko_returns_notify_users',
				'type'        => 'hupiko_checkgrid',
				'hupiko_mode' => 'include',
				'options'     => self::notify_user_options(),
				'default'     => array(),
			),
			array(
				'title'       => __( 'Additional notification addresses', 'hupiko' ),
				'desc'        => __( 'One address per line; commas also work.', 'hupiko' ),
				'hupiko_more' => __( 'Use this for addresses that have no user account on the site (e.g. a shared returns or warehouse mailbox). They receive the notification together with the accounts checked in the "Return request notifications" field.', 'hupiko' ),
				'desc_tip'    => false,
				'id'          => 'hupiko_returns_notify_emails',
				'type'        => 'hupiko_textarea_after',
				'default'     => '',
				'css'         => 'min-width:340px;height:70px;',
				'placeholder' => __( "returns@yourstore.com\nwarehouse@yourstore.com", 'hupiko' ),
			),
			array( 'type' => 'sectionend', 'id' => 'hupiko_returns_section' ),
		);

		foreach ( $fields as &$field ) {
			$id = isset( $field['id'] ) ? $field['id'] : '';
			if ( '' === $id || 'hupiko_returns_enabled' === $id || 'hupiko_returns_section' === $id ) {
				continue;
			}
			if ( isset( $field['type'] ) && in_array( $field['type'], array( 'title', 'sectionend' ), true ) ) {
				continue;
			}
			if ( ! isset( $field['custom_attributes'] ) || ! is_array( $field['custom_attributes'] ) ) {
				$field['custom_attributes'] = array();
			}
			if ( ! isset( $field['custom_attributes']['data-hupiko-requires'] ) ) {
				$field['custom_attributes']['data-hupiko-requires'] = 'hupiko_returns_enabled';
			}
		}
		unset( $field );

		return $fields;
	}

	public static function email_return_link( $order, $sent_to_admin, $plain_text, $email ) {
		if ( $sent_to_admin || ! $order || ! $email ) {
			return;
		}
		if ( ! in_array( $email->id, array( 'customer_completed_order', 'hupiko_shipped' ), true ) ) {
			return;
		}
		if ( true !== self::order_eligibility( $order ) ) {
			return;
		}
		$url = self::return_url( $order );
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'To create a return / withdrawal request: ', 'hupiko' ) . esc_url_raw( $url ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text email: esc_url would HTML-encode the link.
		} else {
			echo '<p style="margin:16px 0;"><a href="' . esc_url( $url ) . '">' . esc_html__( 'Create a return / withdrawal request', 'hupiko' ) . '</a> ' . esc_html__( '(return shipping cost is covered by us)', 'hupiko' ) . '</p>';
		}
	}
}

if ( is_admin() ) {
	add_action( 'admin_init', static function () {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		if ( class_exists( 'Hupiko_Returns_List_Table' ) ) {
			return;
		}

		class Hupiko_Returns_List_Table extends WP_List_Table {

			public function __construct() {

				parent::__construct( array( 'singular' => 'hupiko-return', 'plural' => 'hupiko-returns', 'ajax' => false ) );
			}

			public function get_columns() {
				return array(
					'cb'      => '<input type="checkbox" />',
					'talep'   => __( 'Request', 'hupiko' ),
					'tarih'   => __( 'Date', 'hupiko' ),
					'durum'   => __( 'Status', 'hupiko' ),
					'siparis' => __( 'Order', 'hupiko' ),
					'urunler' => __( 'Products', 'hupiko' ),
					'tutar'   => __( 'Amount', 'hupiko' ),
				);
			}

			public function column_cb( $item ) {
				return '<input type="checkbox" name="return_ids[]" value="' . (int) $item->ID . '">';
			}

			public function get_bulk_actions() {
				$actions = array();
				foreach ( Hupiko_Returns::BULK_ACTIONS as $key => $status ) {
					/* translators: %s: status label */
					$actions[ $key ] = sprintf( __( 'Change status to "%s"', 'hupiko' ), Hupiko_Returns::status_label( $status ) );
				}
				return $actions;
			}

			protected function get_sortable_columns() {

				return array(
					'tarih' => array( 'ID', true ),
					'tutar' => array( 'tutar', false ),
				);
			}

			protected function extra_tablenav( $which ) {
				if ( 'top' !== $which ) {
					return;
				}
				$from = isset( $_GET['date_from'] ) ? self::clean_date( sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$to   = isset( $_GET['date_to'] ) ? self::clean_date( sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				echo '<div class="alignleft actions hupiko-date-filter">';
				echo '<input type="date" name="date_from" value="' . esc_attr( $from ) . '" aria-label="' . esc_attr__( 'Start date', 'hupiko' ) . '"> ';
				echo '<span aria-hidden="true">-</span> ';
				echo '<input type="date" name="date_to" value="' . esc_attr( $to ) . '" aria-label="' . esc_attr__( 'End date', 'hupiko' ) . '"> ';
				echo '<button type="submit" class="button">' . esc_html__( 'Filter', 'hupiko' ) . '</button>';
				echo '</div>';
			}

			private static function clean_date( $raw ) {
				$raw = trim( (string) $raw );
				if ( '' === $raw ) {
					return '';
				}
				$d = DateTime::createFromFormat( 'Y-m-d', $raw );
				return ( $d && $d->format( 'Y-m-d' ) === $raw ) ? $raw : '';
			}

			protected function get_views() {
				$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$counts = wp_count_posts( Hupiko_Returns::CPT );
				$base   = admin_url( 'admin.php?page=hupiko-returns' );
				$total  = 0;
				$views  = array();
				foreach ( Hupiko_Returns::STATUSES as $key => $label ) {
					$count  = $counts && isset( $counts->{'hupiko-' . $key} ) ? (int) $counts->{'hupiko-' . $key} : 0;
					$total += $count;
					$views[ $key ] = '<a href="' . esc_url( add_query_arg( 'status', $key, $base ) ) . '"' . ( $filter === $key ? ' class="current"' : '' ) . '>'
						. esc_html( Hupiko_Returns::status_label( $key ) ) . ' <span class="count">(' . $count . ')</span></a>';
				}
				return array_merge(
					array( 'all' => '<a href="' . esc_url( $base ) . '"' . ( '' === $filter ? ' class="current"' : '' ) . '>' . esc_html__( 'All', 'hupiko' ) . ' <span class="count">(' . $total . ')</span></a>' ),
					$views
				);
			}

			public function prepare_items() {
				$filter   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$search   = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$order    = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification
				$per_page = 20;
				$paged    = $this->get_pagenum();
				$date_from = isset( $_GET['date_from'] ) ? self::clean_date( sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$date_to   = isset( $_GET['date_to'] ) ? self::clean_date( sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

				$args = array(
					'post_type'      => Hupiko_Returns::CPT,
					'post_status'    => $filter && isset( Hupiko_Returns::STATUSES[ $filter ] )
						? 'hupiko-' . $filter
						: array_map( static function ( $s ) { return 'hupiko-' . $s; }, array_keys( Hupiko_Returns::STATUSES ) ),
					'posts_per_page' => $per_page,
					'paged'          => $paged,
					'orderby'        => 'ID',
					'order'          => $order,
				);

				if ( '' !== $date_from || '' !== $date_to ) {
					$dq = array( 'inclusive' => true, 'column' => 'post_date' );
					if ( '' !== $date_from ) {
						$dq['after'] = $date_from;
					}
					if ( '' !== $date_to ) {
						$dq['before'] = $date_to;
					}
					$args['date_query'] = array( $dq );
				}

				$needle = ltrim( $search, '#' );
				$prefix = trim( (string) get_option( 'hupiko_returns_number_prefix', 'IADE-' ) );
				if ( '' !== $prefix && 0 === stripos( $needle, $prefix ) ) {
					$needle = substr( $needle, strlen( $prefix ) );
				}
				if ( '' !== $needle && ctype_digit( $needle ) ) {
					$ids = array( (int) $needle );

					$all_statuses = array_map( static function ( $s ) { return 'hupiko-' . $s; }, array_keys( Hupiko_Returns::STATUSES ) );
					$by_order = get_posts( array(
						'post_type'      => Hupiko_Returns::CPT,
						'post_status'    => $all_statuses,
						'meta_key'       => '_order_id',
						'meta_value'     => (int) $needle,
						'fields'         => 'ids',
						'posts_per_page' => -1,
					) );

					$by_code = get_posts( array(
						'post_type'      => Hupiko_Returns::CPT,
						'post_status'    => $all_statuses,
						'meta_key'       => '_hupiko_warranty_code',
						'meta_value'     => $needle,
						'fields'         => 'ids',
						'posts_per_page' => -1,
					) );
					$args['post__in'] = array_merge( $ids, $by_order ? $by_order : array(), $by_code ? $by_code : array(), array( 0 ) );
				} elseif ( '' !== $search ) {

					$all_statuses = array_map( static function ( $s ) { return 'hupiko-' . $s; }, array_keys( Hupiko_Returns::STATUSES ) );
					$by_text = get_posts( array(
						'post_type'      => Hupiko_Returns::CPT,
						'post_status'    => $all_statuses,
						's'              => $search,
						'fields'         => 'ids',
						'posts_per_page' => -1,
					) );

					$order_ids = array();
					if ( class_exists( 'WC_Data_Store' ) ) {
						$order_store = WC_Data_Store::load( 'order' );
						if ( is_callable( array( $order_store, 'search_orders' ) ) ) {
							$order_ids = $order_store->search_orders( $search );
						}
					}
					$by_customer = array();
					if ( ! empty( $order_ids ) ) {
						$by_customer = get_posts( array(
							'post_type'      => Hupiko_Returns::CPT,
							'post_status'    => $all_statuses,
							'fields'         => 'ids',
							'posts_per_page' => -1,
							'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- yalnız elle tetiklenen iade admin araması
								array(
									'key'     => '_order_id',
									'value'   => array_map( 'intval', (array) $order_ids ),
									'compare' => 'IN',
								),
							),
						) );
					}
					$args['post__in'] = array_merge(
						$by_text ? $by_text : array(),
						$by_customer ? $by_customer : array(),
						array( 0 )
					);
				}

				$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				if ( 'tutar' === $orderby ) {

					$all_args                   = $args;
					$all_args['posts_per_page'] = -1;
					$all_args['orderby']        = 'ID';
					$all_args['order']          = 'ASC';
					unset( $all_args['paged'] );
					$all_query = new WP_Query( $all_args );
					$posts     = $all_query->posts;
					$dir       = 'ASC' === $order ? 1 : -1;
					usort( $posts, function ( $a, $b ) use ( $dir ) {
						$cmp = $this->amount_for( $a ) <=> $this->amount_for( $b );
						if ( 0 === $cmp ) {
							$cmp = (int) $a->ID <=> (int) $b->ID;
						}
						return $dir * $cmp;
					} );
					$total       = count( $posts );
					$this->items = array_slice( $posts, ( $paged - 1 ) * $per_page, $per_page );
					$this->set_pagination_args( array(
						'total_items' => $total,
						'per_page'    => $per_page,
						'total_pages' => (int) ceil( $total / $per_page ),
					) );
				} else {
					$query       = new WP_Query( $args );
					$this->items = $query->posts;
					$this->set_pagination_args( array(
						'total_items' => $query->found_posts,
						'per_page'    => $per_page,
						'total_pages' => $query->max_num_pages,
					) );
				}
				$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'talep' );
			}

			public function no_items() {
				echo esc_html__( 'No return requests found.', 'hupiko' );
			}

				private function order_for( $item ) {
					static $cache = array();
					if ( ! array_key_exists( $item->ID, $cache ) ) {
						$cache[ $item->ID ] = wc_get_order( absint( get_post_meta( $item->ID, '_order_id', true ) ) );
					}
					return $cache[ $item->ID ];
				}

				private function amount_for( $item ) {
					$order = $this->order_for( $item );
					if ( ! $order ) {
						return 0.0;
					}
					$amount = 0.0;
					foreach ( Hupiko_Returns::get_items( $item->ID ) as $row ) {
						$order_item = $order->get_item( $row['order_item_id'] );
						if ( $order_item && $order_item->get_quantity() > 0 ) {
							$amount += ( (float) $order_item->get_total() + (float) $order_item->get_total_tax() )
								* min( (int) $row['qty'], (int) $order_item->get_quantity() ) / $order_item->get_quantity();
						}
					}
					return $amount;
				}

				public function column_default( $item, $column ) {
					switch ( $column ) {
					case 'tarih':

						$timestamp = get_post_timestamp( $item );
						$shown     = ( time() - $timestamp ) < DAY_IN_SECONDS
							/* translators: %s: human-readable time difference */
							? sprintf( __( '%s ago', 'hupiko' ), human_time_diff( $timestamp ) )
							: date_i18n( 'j F Y', $timestamp );
						return '<time title="' . esc_attr( date_i18n( 'j F Y H:i', $timestamp ) ) . '">' . esc_html( $shown ) . '</time>';
					case 'siparis':
						$order = $this->order_for( $item );
						return $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' : '-';
					case 'urunler':
						$names = array();
						foreach ( Hupiko_Returns::get_items( $item->ID ) as $row ) {
							$names[] = esc_html( $row['name'] . ' x' . $row['qty'] );
						}
						return implode( '<br>', $names );
					case 'tutar':
						$order = $this->order_for( $item );
						if ( ! $order ) {
							return '-';
						}
						return wp_kses_post( wc_price( $this->amount_for( $item ), array( 'currency' => $order->get_currency() ) ) );
					case 'durum':
						return Hupiko_Returns::status_badge( Hupiko_Returns::get_status( $item->ID ) );
				}
				return '';
			}

			public function column_talep( $item ) {
				$detail  = admin_url( 'admin.php?page=hupiko-returns&return_id=' . $item->ID );
				$order   = $this->order_for( $item );
				$name    = $order ? trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) : '';
				$actions = array( 'view' => '<a href="' . esc_url( $detail ) . '">' . esc_html__( 'View', 'hupiko' ) . '</a>' );

				$status  = Hupiko_Returns::get_status( $item->ID );
				$targets = array();
				foreach ( Hupiko_Returns::TRANSITIONS[ $status ] ?? array() as $t ) {
					$targets[ $t ] = Hupiko_Returns::status_label( $t );
				}
				if ( $targets ) {
					$actions['quick'] = '<a href="#" class="hupiko-quick-edit" data-id="' . (int) $item->ID . '"'
						. ' data-number="' . esc_attr( Hupiko_Returns::format_number( $item->ID ) ) . '"'
						. ' data-targets="' . esc_attr( wp_json_encode( $targets ) ) . '">' . esc_html__( 'Quick Edit', 'hupiko' ) . '</a>';
				}
				if ( $order ) {
					$actions['order'] = '<a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Go to order', 'hupiko' ) . '</a>';
				}
				return '<a class="row-title" href="' . esc_url( $detail ) . '"><strong>' . esc_html( Hupiko_Returns::format_number( $item->ID ) ) . ( '' !== $name ? ' ' . esc_html( $name ) : '' ) . '</strong></a>' . $this->row_actions( $actions );
			}
		}
	} );
}
