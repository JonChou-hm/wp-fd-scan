<?php
/**
 * Plugin Name: Velta Quantity Deals for WooCommerce
 * Description: Create quantity-based percentage discounts for selected WooCommerce products.
 * Version: 1.1.0
 * Author: Velta Developer
 * Author URI: https://fiverr.com/velta_developer
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: velta-quantity-deals-for-woocommerce
 * Requires Plugins: woocommerce
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

final class VQD_Quantity_Deals {
	const OPTION = 'vqd_quantity_deals';
	const COUPON_PREFIX = 'vqd-auto-';
	const SESSION_SIGNATURE = 'vqd_auto_coupon_signature';

	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	public function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_notice' ) );
			return;
		}

		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_post_vqd_save_rule', array( $this, 'save_rule' ) );
		add_action( 'admin_post_vqd_delete_rule', array( $this, 'delete_rule' ) );
		add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'product_notices' ), 15 );
		// Apply native WooCommerce discounts before cart totals are calculated.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_discounts' ), 20 );
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'refresh_session' ), 20 );
		add_filter( 'woocommerce_get_shop_coupon_data', array( $this, 'coupon_data' ), 5, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( $this, 'validate_coupon' ), 20, 3 );
		add_filter( 'woocommerce_coupon_is_valid_for_product', array( $this, 'validate_coupon_product' ), 20, 4 );
		add_filter( 'woocommerce_cart_totals_coupon_label', array( $this, 'coupon_label' ), 10, 2 );
		add_filter( 'woocommerce_coupon_sort', array( $this, 'coupon_sort' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'coupons_notice' ) );
	}

	public function woocommerce_notice() {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Velta Quantity Deals requires WooCommerce to be active.', 'velta-quantity-deals-for-woocommerce' ) . '</p></div>';
	}

	public function admin_menu() {
		add_submenu_page( 'woocommerce', __( 'Quantity Deals', 'velta-quantity-deals-for-woocommerce' ), __( 'Quantity Deals', 'velta-quantity-deals-for-woocommerce' ), 'manage_woocommerce', 'velta-quantity-deals', array( $this, 'admin_page' ) );
	}

	private function rules() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	private function is_spanish() {
		return 0 === strpos( determine_locale(), 'es_' );
	}

	private function text( $english, $spanish ) {
		return $this->is_spanish() ? $spanish : $english;
	}

	public function admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$editing = array();
		$edit_rule_id = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		$edit_nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( $edit_rule_id && wp_verify_nonce( $edit_nonce, 'vqd_edit_rule_' . $edit_rule_id ) ) {
			$rules = $this->rules();
			$editing = isset( $rules[ $edit_rule_id ] ) ? $rules[ $edit_rule_id ] : array();
		}
		$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC', 'return' => 'objects' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Velta Quantity Deals', 'velta-quantity-deals-for-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Set discounts for groups of products. A rule counts all qualifying product quantities together.', 'velta-quantity-deals-for-woocommerce' ); ?></p>
			<p><?php esc_html_e( 'Deals are applied automatically as WooCommerce coupons. Enable coupons in WooCommerce settings. Exclusive coupons and Square-native discount codes cannot be combined with quantity deals.', 'velta-quantity-deals-for-woocommerce' ); ?></p>
			<?php $saved_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; ?>
			<?php if ( isset( $_GET['vqd_saved'] ) && wp_verify_nonce( $saved_nonce, 'vqd_saved_notice' ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rule saved.', 'velta-quantity-deals-for-woocommerce' ); ?></p></div><?php endif; ?>
			<h2><?php echo $editing ? esc_html__( 'Edit rule', 'velta-quantity-deals-for-woocommerce' ) : esc_html__( 'Add a rule', 'velta-quantity-deals-for-woocommerce' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'vqd_save_rule' ); ?><input type="hidden" name="action" value="vqd_save_rule"><input type="hidden" name="rule_id" value="<?php echo esc_attr( isset( $editing['id'] ) ? $editing['id'] : '' ); ?>">
				<table class="form-table" role="presentation"><tbody>
					<tr><th><label for="vqd_name"><?php esc_html_e( 'Rule name', 'velta-quantity-deals-for-woocommerce' ); ?></label></th><td><input class="regular-text" id="vqd_name" name="name" required value="<?php echo esc_attr( $editing['name'] ?? '' ); ?>"></td></tr>
					<tr><th><label for="vqd_quantity"><?php esc_html_e( 'Required quantity', 'velta-quantity-deals-for-woocommerce' ); ?></label></th><td><input id="vqd_quantity" name="quantity" type="number" min="1" required value="<?php echo esc_attr( $editing['quantity'] ?? 2 ); ?>"> <span><?php esc_html_e( 'eligible items', 'velta-quantity-deals-for-woocommerce' ); ?></span></td></tr>
					<tr><th><label for="vqd_discount"><?php esc_html_e( 'Discount', 'velta-quantity-deals-for-woocommerce' ); ?></label></th><td><input id="vqd_discount" name="discount" type="number" min="0.01" max="100" step="0.01" required value="<?php echo esc_attr( $editing['discount'] ?? 25 ); ?>"> %</td></tr>
					<tr><th><label for="vqd_products"><?php esc_html_e( 'Eligible products', 'velta-quantity-deals-for-woocommerce' ); ?></label></th><td><select id="vqd_products" name="products[]" multiple required size="10" style="min-width:360px;max-width:100%;"><?php foreach ( $products as $product ) : ?><option value="<?php echo esc_attr( $product->get_id() ); ?>" <?php selected( in_array( $product->get_id(), array_map( 'absint', $editing['products'] ?? array() ), true ) ); ?>><?php echo esc_html( $product->get_name() . ' (#' . $product->get_id() . ')' ); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e( 'Hold Ctrl (Windows) or Command (Mac) to select multiple products.', 'velta-quantity-deals-for-woocommerce' ); ?></p></td></tr>
					<tr><th><label for="vqd_message_en"><?php esc_html_e( 'Product page message (English)', 'velta-quantity-deals-for-woocommerce' ); ?></label></th><td><textarea class="large-text" rows="2" id="vqd_message_en" name="message_en" placeholder="Buy 2 items and get 25% off!"><?php echo esc_textarea( $editing['message_en'] ?? '' ); ?></textarea><p class="description"><?php esc_html_e( 'Leave empty to use an automatic message.', 'velta-quantity-deals-for-woocommerce' ); ?></p></td></tr>
					<tr><th><label for="vqd_message_es"><?php esc_html_e( 'Product page message (Spanish)', 'velta-quantity-deals-for-woocommerce' ); ?></label></th><td><textarea class="large-text" rows="2" id="vqd_message_es" name="message_es" placeholder="¡Si compras 2 obtienes un 25% de descuento!"><?php echo esc_textarea( $editing['message_es'] ?? '' ); ?></textarea></td></tr>
				</tbody></table>
				<?php submit_button( $editing ? __( 'Update rule', 'velta-quantity-deals-for-woocommerce' ) : __( 'Add rule', 'velta-quantity-deals-for-woocommerce' ) ); ?>
			</form>
			<h2><?php esc_html_e( 'Your rules', 'velta-quantity-deals-for-woocommerce' ); ?></h2>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Name', 'velta-quantity-deals-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Condition', 'velta-quantity-deals-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Products', 'velta-quantity-deals-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Actions', 'velta-quantity-deals-for-woocommerce' ); ?></th></tr></thead><tbody>
			<?php foreach ( $this->rules() as $rule ) : ?><tr><td><?php echo esc_html( $rule['name'] ); ?></td><td><?php
			/* translators: 1: required eligible item quantity, 2: percentage discount. */
			echo esc_html( sprintf( __( '%1$d items → %2$s%% off', 'velta-quantity-deals-for-woocommerce' ), $rule['quantity'], $rule['discount'] ) );
			?></td><td><?php echo esc_html( count( $rule['products'] ) ); ?></td><td><a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'page' => 'velta-quantity-deals', 'edit' => $rule['id'] ), admin_url( 'admin.php' ) ), 'vqd_edit_rule_' . $rule['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'velta-quantity-deals-for-woocommerce' ); ?></a> | <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'vqd_delete_rule', 'rule_id' => $rule['id'] ), admin_url( 'admin-post.php' ) ), 'vqd_delete_rule_' . $rule['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this rule?', 'velta-quantity-deals-for-woocommerce' ) ); ?>');"><?php esc_html_e( 'Delete', 'velta-quantity-deals-for-woocommerce' ); ?></a></td></tr><?php endforeach; ?>
			<?php if ( ! $this->rules() ) : ?><tr><td colspan="4"><?php esc_html_e( 'No rules yet.', 'velta-quantity-deals-for-woocommerce' ); ?></td></tr><?php endif; ?></tbody></table>
		</div><?php
	}

	public function save_rule() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'vqd_save_rule' ) ) wp_die( esc_html__( 'You are not allowed to do that.', 'velta-quantity-deals-for-woocommerce' ) );
		$id = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';
		$discount = isset( $_POST['discount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['discount'] ) ) : 0;
		$rule = array( 'id' => $id ?: uniqid( 'rule_', false ), 'name' => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 'quantity' => max( 1, absint( $_POST['quantity'] ?? 1 ) ), 'discount' => min( 100, max( 0.01, $discount ) ), 'products' => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['products'] ?? array() ) ) ) ) ), 'message_en' => sanitize_textarea_field( wp_unslash( $_POST['message_en'] ?? '' ) ), 'message_es' => sanitize_textarea_field( wp_unslash( $_POST['message_es'] ?? '' ) ) );
		$rules = $this->rules(); $rules[ $rule['id'] ] = $rule; update_option( self::OPTION, $rules );
		wp_safe_redirect( add_query_arg( array( 'page' => 'velta-quantity-deals', 'vqd_saved' => 1, '_wpnonce' => wp_create_nonce( 'vqd_saved_notice' ) ), admin_url( 'admin.php' ) ) ); exit;
	}

	public function delete_rule() {
		$id = sanitize_key( wp_unslash( $_GET['rule_id'] ?? '' ) );
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( $nonce, 'vqd_delete_rule_' . $id ) ) wp_die( esc_html__( 'You are not allowed to do that.', 'velta-quantity-deals-for-woocommerce' ) );
		$rules = $this->rules(); unset( $rules[ $id ] ); update_option( self::OPTION, $rules );
		wp_safe_redirect( add_query_arg( array( 'page' => 'velta-quantity-deals', 'vqd_saved' => 1, '_wpnonce' => wp_create_nonce( 'vqd_saved_notice' ) ), admin_url( 'admin.php' ) ) ); exit;
	}

	public function product_notices() {
		global $product; if ( ! $product ) return;
		foreach ( $this->rules() as $rule ) {
			if ( ! in_array( $product->get_id(), array_map( 'absint', $rule['products'] ), true ) ) continue;
			$message = $this->is_spanish() ? $rule['message_es'] : $rule['message_en'];
			if ( ! $message ) $message = $this->text( sprintf( 'Buy %1$d items and get %2$s%% off!', $rule['quantity'], $rule['discount'] ), sprintf( '¡Si compras %1$d obtienes un %2$s%% de descuento!', $rule['quantity'], $rule['discount'] ) );
			echo '<div class="woocommerce-info vqd-notice">' . esc_html( $message ) . '</div>';
		}
	}

	/**
	 * A rule counts units across its selected parent product IDs. When rules
	 * overlap, retain the highest qualifying rate for each product, as in 1.0.1.
	 * Use disjoint product groups so automatic coupons never stack on each other.
	 */
	private function coupon_groups( $cart ) {
		$quantities = array();
		foreach ( $cart->get_cart_contents() as $item ) {
			$id  = absint( $item['product_id'] ?? 0 );
			$qty = (float) ( $item['quantity'] ?? 0 );
			if ( $id && $qty > 0 ) {
				$quantities[ $id ] = ( $quantities[ $id ] ?? 0 ) + $qty;
			}
		}

		$best_rates = array();
		foreach ( $this->rules() as $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule['quantity'], $rule['discount'], $rule['products'] ) ) {
				continue;
			}
			$ids  = array_unique( array_filter( array_map( 'absint', (array) $rule['products'] ) ) );
			// Store rates as integer hundredths of a percent for stable coupon codes.
			$rate = (int) round( min( 100, max( 0, (float) $rule['discount'] ) ) * 100 );
			$qty  = 0;
			foreach ( $ids as $id ) {
				$qty += $quantities[ $id ] ?? 0;
			}
			if ( $rate <= 0 || $qty < max( 1, absint( $rule['quantity'] ) ) ) {
				continue;
			}
			foreach ( $ids as $id ) {
				if ( isset( $quantities[ $id ] ) ) {
					$best_rates[ $id ] = max( $best_rates[ $id ] ?? 0, $rate );
				}
			}
		}

		$groups = array();
		foreach ( $best_rates as $id => $rate ) {
			$code = self::COUPON_PREFIX . $rate;
			if ( ! isset( $groups[ $code ] ) ) {
				$groups[ $code ] = array( 'amount' => $rate / 100, 'product_ids' => array() );
			}
			$groups[ $code ]['product_ids'][] = $id;
		}
		ksort( $groups );
		foreach ( $groups as &$group ) {
			sort( $group['product_ids'], SORT_NUMERIC );
		}
		unset( $group );
		return $groups;
	}

	private function is_auto_code( $code ) {
		return is_string( $code ) && 0 === strpos( strtolower( $code ), self::COUPON_PREFIX );
	}

	/** Keep customer-entered coupons. Honor individual-use coupons and Square codes. */
	private function ordinary_codes( $cart ) {
		return array_values( array_filter( $cart->get_applied_coupons(), function ( $code ) {
			return ! $this->is_auto_code( $code );
		} ) );
	}

	private function allows_deals( $cart ) {
		if ( ! wc_coupons_enabled() ) {
			return false;
		}
		foreach ( $this->ordinary_codes( $cart ) as $code ) {
			// Square-native discount codes cannot be combined with WooCommerce coupons.
			if ( WC()->session && WC()->session->get( '_square_discount_code_id_' . $code ) ) {
				return false;
			}
			if ( class_exists( '\WooCommerce\Square\Utilities\Coupon_Utility' ) &&
				is_callable( array( '\WooCommerce\Square\Utilities\Coupon_Utility', 'is_square_discount_codes_enabled' ) ) &&
				is_callable( array( '\WooCommerce\Square\Utilities\Coupon_Utility', 'get_square_discount_code_id_by_code' ) ) &&
				\WooCommerce\Square\Utilities\Coupon_Utility::is_square_discount_codes_enabled() &&
				\WooCommerce\Square\Utilities\Coupon_Utility::get_square_discount_code_id_by_code( $code ) ) {
				return false;
			}
			if ( ( new WC_Coupon( $code ) )->get_individual_use() ) {
				return false;
			}
		}
		return true;
	}

	private function desired_groups( $cart ) {
		$groups = $this->coupon_groups( $cart );
		return $groups && $this->allows_deals( $cart ) ? $groups : array();
	}

	/** Create request-local, virtual native percentage coupons. No DB writes. */
	public function coupon_data( $data, $code ) {
		if ( ! $this->is_auto_code( $code ) ) {
			return $data;
		}
		$code = strtolower( $code );
		$cart = WC()->cart;
		$groups = $cart instanceof WC_Cart ? $this->coupon_groups( $cart ) : array();
		// Reserved codes without a matching rule are zero-value and fail validation.
		$group = $groups[ $code ] ?? array( 'amount' => 0, 'product_ids' => array( 0 ) );
		return array(
			'discount_type' => 'percent',
			'amount' => $group['amount'],
			'product_ids' => $group['product_ids'],
			'individual_use' => false,
			'exclude_sale_items' => false,
			'free_shipping' => false,
			'description' => $this->text( 'Quantity deal discount', 'Descuento por cantidad' ),
		);
	}

	/** Never grant a discount solely because someone types or replays a code. */
	public function validate_coupon( $valid, $coupon, $discounts ) {
		$code = strtolower( $coupon->get_code() );
		if ( ! $this->is_auto_code( $code ) ) {
			return $valid;
		}
		$cart = $discounts->get_object();
		if ( ! $valid || ! $cart instanceof WC_Cart ) {
			return false;
		}
		$groups = $this->desired_groups( $cart );
		return isset( $groups[ $code ] ) &&
			abs( (float) $coupon->get_amount() - $groups[ $code ]['amount'] ) < 0.000001;
	}

	/** Verify each product against the live cart, including variable parents. */
	public function validate_coupon_product( $valid, $product, $coupon, $values ) {
		$code = strtolower( $coupon->get_code() );
		if ( ! $this->is_auto_code( $code ) ) {
			return $valid;
		}
		if ( ! $valid || ! $product instanceof WC_Product ) {
			return false;
		}
		$cart = WC()->cart;
		$groups = $cart instanceof WC_Cart ? $this->coupon_groups( $cart ) : array();
		$id = absint( $product->get_parent_id() ?: $product->get_id() );
		return isset( $groups[ $code ] ) && in_array( $id, $groups[ $code ]['product_ids'], true );
	}

	public function coupon_label( $label, $coupon ) {
		$code = strtolower( $coupon->get_code() );
		if ( ! $this->is_auto_code( $code ) ) {
			return $label;
		}
		$rate = (int) substr( $code, strlen( self::COUPON_PREFIX ) ) / 100;
		return sprintf( '%s (%s%%)', $this->text( 'Quantity deal discount', 'Descuento por cantidad' ), wc_format_localized_decimal( $rate ) );
	}

	public function coupon_sort( $sort, $coupon ) {
		// Apply quantity deals first when the store uses sequential discounts.
		return $this->is_auto_code( $coupon->get_code() ) ? -1 : $sort;
	}

	private function signature( $groups, $codes ) {
		return hash( 'sha256', serialize( array( '1.1.0', $groups, $codes ) ) );
	}

	/** Invalidate old negative-fee or obsolete-rule totals without clearing carts. */
	public function refresh_session( $cart ) {
		if ( ! $cart instanceof WC_Cart || ! WC()->session || ! $cart->get_cart_contents() ) {
			return;
		}
		$groups = $this->desired_groups( $cart );
		$codes  = array_merge( array_keys( $groups ), $this->ordinary_codes( $cart ) );
		if ( $codes !== array_values( $cart->get_applied_coupons() ) ||
			$this->signature( $groups, $codes ) !== WC()->session->get( self::SESSION_SIGNATURE ) ) {
			// WC_Cart_Session will recalculate totals after this hook returns.
			WC()->session->set( 'cart_totals', null );
		}
	}

	public function apply_discounts( $cart ) {
		if ( ! $cart instanceof WC_Cart || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		$groups = $this->desired_groups( $cart );
		$codes = array_merge( array_keys( $groups ), $this->ordinary_codes( $cart ) );
		// Setting the list is intentional: apply_coupon()/remove_coupon() fire
		// actions which can re-enter calculate_totals() while it is running.
		if ( $codes !== array_values( $cart->get_applied_coupons() ) ) {
			$cart->set_applied_coupons( $codes );
		}
		if ( WC()->cart === $cart && WC()->session ) {
			WC()->session->set( self::SESSION_SIGNATURE, $this->signature( $groups, $codes ) );
		}
	}

	public function coupons_notice() {
		if ( current_user_can( 'manage_woocommerce' ) && ! wc_coupons_enabled() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $this->text( 'Velta Quantity Deals requires WooCommerce coupons to be enabled (WooCommerce > Settings > General > Enable coupons). Quantity deals are currently inactive.', 'Velta Quantity Deals necesita que los cupones de WooCommerce esten activados (WooCommerce > Ajustes > General > Activar cupones). Los descuentos por cantidad estan inactivos.' ) ) . '</p></div>';
		}
	}
}

new VQD_Quantity_Deals();
