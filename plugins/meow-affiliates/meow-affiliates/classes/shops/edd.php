<?php

defined( 'ABSPATH' ) || exit;

/**
 * Easy Digital Downloads (3.0 and later).
 */
class Meow_MWAFF_Shops_EDD extends Meow_MWAFF_Shops_Shop {

	public function id() {
		return 'edd';
	}

	public function name() {
		return 'Easy Digital Downloads';
	}

	public function is_available() {
		return function_exists( 'edd_get_order' );
	}

	public function hooks() {
		add_action( 'edd_insert_payment', array( $this, 'on_order_created' ), 10, 2 );
		add_action( 'edd_complete_purchase', array( $this, 'on_order_paid' ) );
		add_action( 'edd_update_payment_status', array( $this, 'on_status_change' ), 10, 2 );
		add_action( 'edd_payment_delete', array( $this, 'on_order_gone' ) );
		add_action( 'add_meta_boxes_download', array( $this, 'add_product_box' ) );
		add_action( 'save_post_download', array( $this, 'save_product_box' ) );
	}

	public function order_url( $order_id ) {
		return admin_url( 'edit.php?post_type=download&page=edd-payment-history&view=view-order-details&id=' . (int) $order_id );
	}

	/** The checkout has just created the order: the visitor's cookies are still here to read. */
	public function on_order_created( $order_id, $order_data ) {
		$order = edd_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$with_tax = ! $this->core->get_option( 'exclude_tax' );
		$lines    = array();
		foreach ( (array) ( isset( $order_data['cart_details'] ) ? $order_data['cart_details'] : array() ) as $item ) {
			$options = isset( $item['item_number']['options'] ) ? (array) $item['item_number']['options'] : array();
			// Software Licensing marks renewals and upgrades on the cart item.
			if ( ( ! empty( $options['is_renewal'] ) && $this->core->get_option( 'exclude_renewals' ) ) || ( ! empty( $options['is_upgrade'] ) && $this->core->get_option( 'exclude_upgrades' ) ) ) {
				continue;
			}
			$lines[] = array(
				'product_id' => (int) $item['id'],
				'name'       => (string) $item['name'],
				'base'       => (float) $item['price'] - ( $with_tax ? 0 : (float) ( isset( $item['tax'] ) ? $item['tax'] : 0 ) ),
			);
		}
		$this->place( $order_id, $order->email, $lines, $order->currency );
	}

	public function on_order_paid( $order_id ) {
		$this->confirm( $order_id );
	}

	public function on_status_change( $order_id, $new_status ) {
		if ( 'refunded' === $new_status && ! $this->core->get_option( 'reject_on_refund' ) ) {
			return;
		}
		if ( in_array( $new_status, array( 'refunded', 'revoked', 'failed', 'abandoned', 'trash' ), true ) ) {
			$this->cancel( $order_id );
		}
	}

	public function on_order_gone( $order_id ) {
		$this->cancel( $order_id );
	}

	/** Our own box on the download screen: it does not depend on how EDD lays out its editor. */
	public function add_product_box() {
		add_meta_box( 'mwaff-product', __( 'Affiliates', 'meow-affiliates' ), array( $this, 'product_box' ), 'download', 'side' );
	}

	public function product_box( $post ) {
		wp_nonce_field( 'mwaff_product', 'mwaff_product_nonce' );
		?>
		<p>
			<label for="mwaff_rate"><?php esc_html_e( 'Affiliate rate (%)', 'meow-affiliates' ); ?></label><br>
			<input type="number" step="any" min="0" max="100" class="small-text" id="mwaff_rate" name="mwaff_rate" value="<?php echo esc_attr( get_post_meta( $post->ID, self::RATE_META, true ) ); ?>">
			<br><span class="description"><?php esc_html_e( 'Empty: the affiliate\'s own rate, or the default one.', 'meow-affiliates' ); ?></span>
		</p>
		<p>
			<label><input type="checkbox" name="mwaff_no_commission" value="1" <?php checked( (bool) get_post_meta( $post->ID, self::DISABLED_META, true ) ); ?>>
			<?php esc_html_e( 'Never earns a commission', 'meow-affiliates' ); ?></label>
		</p>
		<?php
	}

	public function save_product_box( $post_id ) {
		if ( ! isset( $_POST['mwaff_product_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['mwaff_product_nonce'] ), 'mwaff_product' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$rate = isset( $_POST['mwaff_rate'] ) ? sanitize_text_field( wp_unslash( $_POST['mwaff_rate'] ) ) : '';
		if ( '' === $rate || ! is_numeric( $rate ) ) {
			delete_post_meta( $post_id, self::RATE_META );
		} else {
			update_post_meta( $post_id, self::RATE_META, min( 100, max( 0, (float) $rate ) ) );
		}
		if ( empty( $_POST['mwaff_no_commission'] ) ) {
			delete_post_meta( $post_id, self::DISABLED_META );
		} else {
			update_post_meta( $post_id, self::DISABLED_META, 1 );
		}
	}
}
