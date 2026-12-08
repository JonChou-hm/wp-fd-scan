<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin screens: WooCommerce > Checkout Rules.
 */
class CARTCOCH_Admin {

	const SLUG = 'cartcoch-rules';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_cartcoch_save_rule', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_cartcoch_delete_rule', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_cartcoch_toggle_rule', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CARTCOCH_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Rules', 'cart-condition-checkout-rules-for-woocommerce' ) . '</a>' );
		return $links;
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Checkout Rules', 'cart-condition-checkout-rules-for-woocommerce' ),
			__( 'Checkout Rules', 'cart-condition-checkout-rules-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'cartcoch-admin', CARTCOCH_URL . 'assets/admin.js', array( 'jquery', 'wc-enhanced-select' ), CARTCOCH_VERSION, true );
		wp_enqueue_style( 'cartcoch-admin', CARTCOCH_URL . 'assets/admin.css', array(), CARTCOCH_VERSION );
	}

	private static function guard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cart-condition-checkout-rules-for-woocommerce' ), 403 );
		}
	}

	public static function handle_save() {
		self::guard();
		check_admin_referer( 'cartcoch_save_rule' );
		$id = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';
		if ( '' === $id || ! CARTCOCH_Rules::get( $id ) ) {
			$id = CARTCOCH_Rules::new_id();
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in CARTCOCH_Rules::sanitize().
		$raw = isset( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array();
		CARTCOCH_Rules::upsert( CARTCOCH_Rules::sanitize( wp_slash( $raw ), $id ) );
		wp_safe_redirect( self::url( array( 'saved' => 1 ) ) );
		exit;
	}

	public static function handle_delete() {
		self::guard();
		$id = isset( $_GET['rule_id'] ) ? sanitize_key( wp_unslash( $_GET['rule_id'] ) ) : '';
		check_admin_referer( 'cartcoch_delete_' . $id );
		CARTCOCH_Rules::delete( $id );
		wp_safe_redirect( self::url( array( 'deleted' => 1 ) ) );
		exit;
	}

	public static function handle_toggle() {
		self::guard();
		$id = isset( $_GET['rule_id'] ) ? sanitize_key( wp_unslash( $_GET['rule_id'] ) ) : '';
		check_admin_referer( 'cartcoch_toggle_' . $id );
		$rule = CARTCOCH_Rules::get( $id );
		if ( $rule ) {
			$rule['enabled'] = empty( $rule['enabled'] ) ? 1 : 0;
			CARTCOCH_Rules::upsert( $rule );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen selector.
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		echo '<div class="wrap cartcoch-wrap"><h1>' . esc_html__( 'Checkout Rules', 'cart-condition-checkout-rules-for-woocommerce' ) . '</h1>';
		if ( '' !== $edit ) {
			self::render_form( 'new' === $edit ? null : CARTCOCH_Rules::get( $edit ) );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	private static function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Rule saved.', 'cart-condition-checkout-rules-for-woocommerce' ) . '</p></div>';
		}
		if ( isset( $_GET['deleted'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Rule deleted.', 'cart-condition-checkout-rules-for-woocommerce' ) . '</p></div>';
		}
		// phpcs:enable
		$rules   = CARTCOCH_Rules::all();
		$actions = CARTCOCH_Rules::actions();
		echo '<p>' . esc_html__( 'Rules run on the classic checkout and on the Cart and Checkout blocks. Every enabled rule is checked on each cart update.', 'cart-condition-checkout-rules-for-woocommerce' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::url( array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Add rule', 'cart-condition-checkout-rules-for-woocommerce' ) . '</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Rule', 'cart-condition-checkout-rules-for-woocommerce' ) . '</th><th>' . esc_html__( 'Action', 'cart-condition-checkout-rules-for-woocommerce' ) . '</th><th>' . esc_html__( 'Conditions', 'cart-condition-checkout-rules-for-woocommerce' ) . '</th><th>' . esc_html__( 'Status', 'cart-condition-checkout-rules-for-woocommerce' ) . '</th><th></th></tr></thead><tbody>';
		if ( empty( $rules ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No rules yet.', 'cart-condition-checkout-rules-for-woocommerce' ) . '</td></tr>';
		}
		foreach ( $rules as $rule ) {
			$id = $rule['id'];
			echo '<tr><td><strong><a href="' . esc_url( self::url( array( 'edit' => $id ) ) ) . '">' . esc_html( $rule['title'] ) . '</a></strong></td>';
			echo '<td>' . esc_html( isset( $actions[ $rule['action'] ] ) ? $actions[ $rule['action'] ] : $rule['action'] ) . '</td>';
			echo '<td>' . esc_html( count( $rule['conditions'] ) ) . '</td>';
			$toggle = wp_nonce_url( admin_url( 'admin-post.php?action=cartcoch_toggle_rule&rule_id=' . $id ), 'cartcoch_toggle_' . $id );
			echo '<td><a href="' . esc_url( $toggle ) . '">' . ( ! empty( $rule['enabled'] ) ? esc_html__( 'Enabled', 'cart-condition-checkout-rules-for-woocommerce' ) : esc_html__( 'Disabled', 'cart-condition-checkout-rules-for-woocommerce' ) ) . '</a></td>';
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=cartcoch_delete_rule&rule_id=' . $id ), 'cartcoch_delete_' . $id );
			echo '<td><a class="submitdelete" href="' . esc_url( $del ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this rule?', 'cart-condition-checkout-rules-for-woocommerce' ) ) . '\');">' . esc_html__( 'Delete', 'cart-condition-checkout-rules-for-woocommerce' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/** Choices for each list type: value => label. */
	private static function choices( $type ) {
		$out = array();
		switch ( $type ) {
			case 'category':
				$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
				if ( ! is_wp_error( $terms ) ) {
					foreach ( $terms as $t ) {
						$out[ (string) $t->term_id ] = $t->name;
					}
				}
				break;
			case 'country':
				$out = WC()->countries->get_countries();
				break;
			case 'shipping_zone':
				$out['0'] = __( 'Locations not covered by your other zones', 'cart-condition-checkout-rules-for-woocommerce' );
				foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
					$out[ (string) $zone['id'] ] = $zone['zone_name'];
				}
				break;
			case 'user_role':
				$out['guest'] = __( 'Guest (not logged in)', 'cart-condition-checkout-rules-for-woocommerce' );
				foreach ( wp_roles()->roles as $key => $role ) {
					$out[ $key ] = translate_user_role( $role['name'] );
				}
				break;
			case 'shipping_method':
				foreach ( WC()->shipping()->get_shipping_methods() as $key => $method ) {
					$out[ $key ] = $method->get_method_title();
				}
				break;
		}
		return $out;
	}

	private static function render_form( $rule ) {
		$is_new = null === $rule;
		if ( $is_new ) {
			$rule = array(
				'id'         => '',
				'title'      => '',
				'enabled'    => 1,
				'action'     => 'hide_shipping',
				'match'      => 'all',
				'targets'    => array(),
				'fee'        => array( 'label' => '', 'type' => 'fixed', 'amount' => '', 'taxable' => 0 ),
				'conditions' => array(),
			);
		}
		$types  = CARTCOCH_Conditions::types();
		$ops    = CARTCOCH_Conditions::operators();
		$list   = array( 'in', 'not_in' );
		$num    = array( 'lt', 'lte', 'gt', 'gte', 'eq' );
		$ship   = array();
		foreach ( WC()->shipping()->get_shipping_methods() as $key => $method ) {
			$ship[ $key ] = $method->get_method_title();
		}
		$pay = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $key => $gw ) {
			$pay[ $key ] = $gw->get_method_title() ? $gw->get_method_title() : $key;
		}
		?>
		<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All rules', 'cart-condition-checkout-rules-for-woocommerce' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cartcoch-form">
			<input type="hidden" name="action" value="cartcoch_save_rule" />
			<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>" />
			<?php wp_nonce_field( 'cartcoch_save_rule' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="cartcoch-title"><?php esc_html_e( 'Rule name', 'cart-condition-checkout-rules-for-woocommerce' ); ?></label></th>
					<td><input type="text" id="cartcoch-title" class="regular-text" name="rule[title]" value="<?php echo esc_attr( $rule['title'] ); ?>" /></td></tr>
				<tr><th><?php esc_html_e( 'Enabled', 'cart-condition-checkout-rules-for-woocommerce' ); ?></th>
					<td><label><input type="checkbox" name="rule[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?> /> <?php esc_html_e( 'Rule is active', 'cart-condition-checkout-rules-for-woocommerce' ); ?></label></td></tr>
				<tr><th><label for="cartcoch-action"><?php esc_html_e( 'What it does', 'cart-condition-checkout-rules-for-woocommerce' ); ?></label></th>
					<td><select id="cartcoch-action" name="rule[action]">
						<?php foreach ( CARTCOCH_Rules::actions() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $rule['action'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
				<tr class="cartcoch-act cartcoch-act-hide_shipping"><th><label><?php esc_html_e( 'Shipping methods to hide', 'cart-condition-checkout-rules-for-woocommerce' ); ?></label></th>
					<td><select multiple class="wc-enhanced-select" style="min-width:300px" name="rule[targets][]" data-act="hide_shipping" data-placeholder="<?php esc_attr_e( 'Pick at least one method type', 'cart-condition-checkout-rules-for-woocommerce' ); ?>">
						<?php foreach ( $ship as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( 'hide_shipping' === $rule['action'] && in_array( (string) $k, $rule['targets'], true ) ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Applies to every instance of the chosen method type, in every zone.', 'cart-condition-checkout-rules-for-woocommerce' ); ?></p></td></tr>
				<tr class="cartcoch-act cartcoch-act-hide_payment"><th><label><?php esc_html_e( 'Payment gateways to hide', 'cart-condition-checkout-rules-for-woocommerce' ); ?></label></th>
					<td><select multiple class="wc-enhanced-select" style="min-width:300px" name="rule[targets][]" data-act="hide_payment" data-placeholder="<?php esc_attr_e( 'Pick at least one gateway', 'cart-condition-checkout-rules-for-woocommerce' ); ?>">
						<?php foreach ( $pay as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( 'hide_payment' === $rule['action'] && in_array( (string) $k, $rule['targets'], true ) ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
				<tr class="cartcoch-act cartcoch-act-add_fee"><th><?php esc_html_e( 'Fee', 'cart-condition-checkout-rules-for-woocommerce' ); ?></th>
					<td>
						<input type="text" name="rule[fee][label]" placeholder="<?php esc_attr_e( 'Label shown to customer', 'cart-condition-checkout-rules-for-woocommerce' ); ?>" value="<?php echo esc_attr( $rule['fee']['label'] ); ?>" />
						<input type="number" step="0.01" min="0" name="rule[fee][amount]" style="width:100px" value="<?php echo esc_attr( $rule['fee']['amount'] ); ?>" />
						<select name="rule[fee][type]">
							<option value="fixed" <?php selected( $rule['fee']['type'], 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'cart-condition-checkout-rules-for-woocommerce' ); ?></option>
							<option value="percent" <?php selected( $rule['fee']['type'], 'percent' ); ?>><?php esc_html_e( '% of cart subtotal', 'cart-condition-checkout-rules-for-woocommerce' ); ?></option>
						</select>
						<label><input type="checkbox" name="rule[fee][taxable]" value="1" <?php checked( ! empty( $rule['fee']['taxable'] ) ); ?> /> <?php esc_html_e( 'Taxable', 'cart-condition-checkout-rules-for-woocommerce' ); ?></label>
					</td></tr>
				<tr><th><?php esc_html_e( 'Conditions', 'cart-condition-checkout-rules-for-woocommerce' ); ?></th>
					<td>
						<p><?php esc_html_e( 'Apply when', 'cart-condition-checkout-rules-for-woocommerce' ); ?>
							<select name="rule[match]">
								<option value="all" <?php selected( $rule['match'], 'all' ); ?>><?php esc_html_e( 'all conditions match', 'cart-condition-checkout-rules-for-woocommerce' ); ?></option>
								<option value="any" <?php selected( $rule['match'], 'any' ); ?>><?php esc_html_e( 'any condition matches', 'cart-condition-checkout-rules-for-woocommerce' ); ?></option>
							</select></p>
						<div id="cartcoch-conditions">
							<?php foreach ( $rule['conditions'] as $i => $c ) { self::render_condition_row( $i, $c, $types, $ops ); } ?>
						</div>
						<p><button type="button" class="button" id="cartcoch-add-condition"><?php esc_html_e( 'Add condition', 'cart-condition-checkout-rules-for-woocommerce' ); ?></button></p>
						<p class="description"><?php esc_html_e( 'With no conditions the rule always applies. "Chosen shipping method" is available for payment and fee rules only.', 'cart-condition-checkout-rules-for-woocommerce' ); ?></p>
					</td></tr>
			</table>
			<?php submit_button( __( 'Save rule', 'cart-condition-checkout-rules-for-woocommerce' ) ); ?>
		</form>
		<template id="cartcoch-row-template"><?php self::render_condition_row( '__i__', array( 'type' => 'product', 'op' => 'in', 'value' => array() ), $types, $ops ); ?></template>
		<?php
	}

	private static function render_condition_row( $i, $c, $types, $ops ) {
		$name = 'rule[conditions][' . $i . ']';
		?>
		<div class="cartcoch-cond">
			<select class="cartcoch-type" name="<?php echo esc_attr( $name ); ?>[type]">
				<?php foreach ( $types as $k => $t ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" data-kind="<?php echo esc_attr( $t['kind'] ); ?>" <?php selected( $c['type'], $k ); ?>><?php echo esc_html( $t['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<select class="cartcoch-op" name="<?php echo esc_attr( $name ); ?>[op]">
				<?php foreach ( $ops as $k => $label ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" data-kind="<?php echo esc_attr( in_array( $k, array( 'in', 'not_in' ), true ) ? 'list' : 'number' ); ?>" <?php selected( $c['op'], $k ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="cartcoch-values">
				<?php
				foreach ( $types as $k => $t ) {
					$active = $c['type'] === $k;
					$val    = $active ? $c['value'] : ( 'list' === $t['kind'] ? array() : '' );
					echo '<span class="cartcoch-val cartcoch-val-' . esc_attr( $k ) . '" data-type="' . esc_attr( $k ) . '"' . ( $active ? '' : ' style="display:none"' ) . '>';
					if ( 'number' === $t['kind'] ) {
						echo '<input type="number" step="any" min="0" ' . ( $active ? '' : 'disabled ' ) . 'name="' . esc_attr( $name ) . '[value]" value="' . esc_attr( $active ? $val : '' ) . '" />';
					} elseif ( 'product' === $k ) {
						echo '<select class="wc-product-search" multiple style="min-width:280px" ' . ( $active ? '' : 'disabled ' ) . 'name="' . esc_attr( $name ) . '[value][]" data-placeholder="' . esc_attr__( 'Search products', 'cart-condition-checkout-rules-for-woocommerce' ) . '" data-action="woocommerce_json_search_products_and_variations">';
						foreach ( (array) $val as $pid ) {
							$p = wc_get_product( (int) $pid );
							if ( $p ) {
								echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ) . '</option>';
							}
						}
						echo '</select>';
					} elseif ( 'coupon' === $k ) {
						echo '<input type="text" class="cartcoch-coupon" ' . ( $active ? '' : 'disabled ' ) . 'name="' . esc_attr( $name ) . '[value][]" value="' . esc_attr( implode( ',', (array) $val ) ) . '" placeholder="' . esc_attr__( 'Coupon code', 'cart-condition-checkout-rules-for-woocommerce' ) . '" />';
					} else {
						echo '<select class="wc-enhanced-select" multiple style="min-width:280px" ' . ( $active ? '' : 'disabled ' ) . 'name="' . esc_attr( $name ) . '[value][]">';
						foreach ( self::choices( $k ) as $ck => $label ) {
							echo '<option value="' . esc_attr( $ck ) . '"' . selected( in_array( (string) $ck, array_map( 'strval', (array) $val ), true ), true, false ) . '>' . esc_html( $label ) . '</option>';
						}
						echo '</select>';
					}
					echo '</span>';
				}
				?>
			</span>
			<button type="button" class="button-link cartcoch-remove" aria-label="<?php esc_attr_e( 'Remove condition', 'cart-condition-checkout-rules-for-woocommerce' ); ?>">&times;</button>
		</div>
		<?php
	}
}
