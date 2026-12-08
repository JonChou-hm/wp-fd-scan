<?php

defined( 'ABSPATH' ) || exit;

/**
 * The Settings tab: commission, what earns nothing, the Affiliate Area, shops, old data, import.
 */
class Meow_MWAFF_Admin_Settings {

	private $admin;
	private $core;

	public function __construct( $admin ) {
		$this->admin = $admin;
		$this->core  = $admin->core;
		add_action( 'admin_post_mwaff_settings', array( $this, 'do_settings' ) );
		add_action( 'admin_post_mwaff_cleanup', array( $this, 'do_cleanup' ) );
		add_action( 'admin_post_mwaff_import', array( $this, 'do_import' ) );
	}

	/** Every setting of this tab, grouped by card, with what it does. */
	private function fields() {
		return array(
			'rate'             => array( 'group' => 'commission', 'type' => 'rate', 'label' => __( 'Default commission', 'meow-affiliates' ), 'help' => __( 'For affiliates without their own rate. "Per order" is one fixed amount for each order.', 'meow-affiliates' ) ),
			'cookie_days'      => array( 'group' => 'commission', 'type' => 'number', 'unit' => __( 'days', 'meow-affiliates' ), 'label' => __( 'Cookie', 'meow-affiliates' ), 'help' => __( 'How long after their visit a purchase still earns the commission.', 'meow-affiliates' ) ),
			'last_wins'        => array( 'group' => 'commission', 'type' => 'check', 'label' => __( 'Last affiliate wins', 'meow-affiliates' ), 'help' => __( 'When a visitor comes through two affiliates, the second one gets the sale.', 'meow-affiliates' ) ),
			'pay_after_days'   => array( 'group' => 'commission', 'type' => 'number', 'unit' => __( 'days', 'meow-affiliates' ), 'label' => __( 'Pay after', 'meow-affiliates' ), 'help' => __( 'On the Pay screen, sales older than this are selected for you. Leaves time for refunds.', 'meow-affiliates' ) ),
			'exclude_tax'      => array( 'group' => 'rules', 'type' => 'check', 'label' => __( 'Taxes', 'meow-affiliates' ), 'help' => __( 'No commission on the tax part of an order.', 'meow-affiliates' ) ),
			'exclude_shipping' => array( 'group' => 'rules', 'type' => 'check', 'label' => __( 'Shipping', 'meow-affiliates' ), 'help' => __( 'No commission on shipping costs (WooCommerce).', 'meow-affiliates' ) ),
			'exclude_renewals' => array( 'group' => 'rules', 'type' => 'check', 'label' => __( 'Renewals', 'meow-affiliates' ), 'help' => __( 'No commission when a licence renews (EDD Software Licensing).', 'meow-affiliates' ) ),
			'exclude_upgrades' => array( 'group' => 'rules', 'type' => 'check', 'label' => __( 'Upgrades', 'meow-affiliates' ), 'help' => __( 'No commission on licence upgrades (EDD Software Licensing).', 'meow-affiliates' ) ),
			'reject_on_refund' => array( 'group' => 'rules', 'type' => 'check', 'label' => __( 'Refunds', 'meow-affiliates' ), 'help' => __( 'A refunded order rejects its commission, unless it was already paid out.', 'meow-affiliates' ) ),
			'skip_free_orders' => array( 'group' => 'rules', 'type' => 'check', 'label' => __( 'Free orders', 'meow-affiliates' ), 'help' => __( 'No commission of zero.', 'meow-affiliates' ) ),
			'area_page'        => array( 'group' => 'affiliates', 'type' => 'page', 'label' => __( 'Affiliate Area', 'meow-affiliates' ), 'help' => __( 'The page with the [meow_affiliate_area] shortcode.', 'meow-affiliates' ) ),
			'applications'     => array( 'group' => 'affiliates', 'type' => 'check', 'label' => __( 'Open applications', 'meow-affiliates' ), 'help' => __( 'Logged-in visitors can apply on the Affiliate Area. Off: you add affiliates yourself.', 'meow-affiliates' ) ),
			'approve'          => array( 'group' => 'affiliates', 'type' => 'check', 'label' => __( 'Approve applications', 'meow-affiliates' ), 'help' => __( 'New applications wait for your OK.', 'meow-affiliates' ) ),
			'terms_page'       => array( 'group' => 'affiliates', 'type' => 'page', 'label' => __( 'Terms', 'meow-affiliates' ), 'help' => __( 'Applicants must accept this page. Optional.', 'meow-affiliates' ) ),
			'shop_edd'         => array( 'group' => 'shops', 'type' => 'shop', 'shop' => 'edd' ),
			'shop_woocommerce' => array( 'group' => 'shops', 'type' => 'shop', 'shop' => 'woocommerce' ),
			'delete_data'      => array( 'group' => 'cleanup', 'type' => 'check', 'label' => __( 'Delete everything on uninstall', 'meow-affiliates' ), 'help' => __( 'When the plugin is deleted, its tables and settings go with it. Off: they stay, in case you come back.', 'meow-affiliates' ) ),
		);
	}

	public function do_settings() {
		$this->admin->guard( 'settings' );
		$save = array();
		foreach ( $this->fields() as $key => $field ) {
			$value = $this->admin->posted( $key );
			if ( 'check' === $field['type'] || 'shop' === $field['type'] ) {
				$save[ $key ] = '' !== $value;
			} elseif ( 'page' === $field['type'] ) {
				$save[ $key ] = absint( $value );
			} elseif ( 'rate' === $field['type'] ) {
				$save['rate']      = max( 0, (float) $value );
				$save['rate_type'] = 'flat' === $this->admin->posted( 'rate_type' ) ? 'flat' : 'percentage';
			} else {
				$save[ $key ] = max( 0, (int) $value );
			}
		}
		$save['cookie_days'] = max( 1, $save['cookie_days'] );
		$this->core->update_options( $save );
		$this->admin->redirect( array( 'tab' => 'settings', 'notice' => 'saved' ) );
	}

	public function do_cleanup() {
		$this->admin->guard( 'cleanup' );
		global $wpdb;
		$years = min( 3, max( 1, absint( $this->admin->posted( 'years', 3 ) ) ) );
		$done  = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE referral_id = 0 AND created < %s", $wpdb->mwaff_visits, $this->before( $years ) ) );
		$this->admin->redirect( array( 'tab' => 'settings', 'notice' => 'cleaned', 'n' => $done ) );
	}

	public function do_import() {
		$this->admin->guard( 'import' );
		$importer = new Meow_MWAFF_Importer( $this->core );
		$result   = $importer->run( sanitize_key( $this->admin->posted( 'source' ) ) );
		if ( is_wp_error( $result ) ) {
			$this->admin->redirect( array( 'tab' => 'settings', 'notice' => 'import-fail' ) );
		}
		$this->admin->redirect( array( 'notice' => 'imported', 'n' => $result['affiliates'] ) );
	}

	private function before( $years ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( '-' . (int) $years . ' years' ) );
	}

	public function render() {
		$fields = $this->fields();
		$groups = array(
			'commission' => array( __( 'Commission', 'meow-affiliates' ), 'money-alt' ),
			'rules'      => array( __( 'No commission on', 'meow-affiliates' ), 'dismiss' ),
			'affiliates' => array( __( 'Affiliates', 'meow-affiliates' ), 'groups' ),
			'shops'      => array( __( 'Shops', 'meow-affiliates' ), 'cart' ),
			'cleanup'    => array( __( 'Data', 'meow-affiliates' ), 'database' ),
		);
		$this->admin->form_start( 'settings' );
		?>
			<div class="maff-cards">
			<?php foreach ( array( array( 'commission', 'affiliates', 'shops' ), array( 'rules', 'cleanup' ) ) as $column ) : ?>
				<div class="maff-col">
				<?php foreach ( $column as $group ) : ?>
					<section class="mhq-panel maff-card">
						<h3><span class="dashicons dashicons-<?php echo esc_attr( $groups[ $group ][1] ); ?>"></span><?php echo esc_html( $groups[ $group ][0] ); ?></h3>
						<?php
						foreach ( $fields as $key => $field ) {
							if ( $field['group'] === $group ) {
								$this->row( $key, $field );
							}
						}
						if ( 'affiliates' === $group ) {
							echo '<div class="maff-row"><div class="maff-row-text"><label>' . esc_html__( 'Affiliate links', 'meow-affiliates' ) . '</label><p>' . esc_html__( 'Add this to the address of any page, with the affiliate\'s ID.', 'meow-affiliates' ) . '</p></div><div class="maff-row-control"><code>?' . esc_html( $this->core->tracking->variable() ) . '=ID</code></div></div>';
						}
						if ( 'cleanup' === $group ) {
							$this->data_rows();
						}
						?>
					</section>
				<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			</div>
			<div class="maff-savebar"><button class="button button-primary"><?php esc_html_e( 'Save settings', 'meow-affiliates' ); ?></button></div>
		</form>
		<?php
		// The Data buttons post through these forms (their form="…" attribute): a form cannot sit inside the settings form.
		$this->admin->form_start( 'cleanup', '', array( 'id' => 'mwaff-cleanup' ) );
		echo '</form>';
		$this->admin->form_start( 'import', '', array( 'id' => 'mwaff-import' ) );
		echo '</form>';
	}

	private function row( $key, $field ) {
		$value = $this->core->get_option( $key );
		if ( 'shop' === $field['type'] ) {
			$shop           = $this->core->shops[ $field['shop'] ];
			$field['label'] = $shop->name();
			$field['help']  = $shop->is_available() ? __( 'Orders from referred visitors earn a commission.', 'meow-affiliates' ) : __( 'Not active on this site.', 'meow-affiliates' );
		}
		echo '<div class="maff-row"><div class="maff-row-text"><label for="mwaff-' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label><p>' . esc_html( $field['help'] ) . '</p></div><div class="maff-row-control">';
		if ( 'check' === $field['type'] || 'shop' === $field['type'] ) {
			echo wp_kses( $this->admin->switch_html( $key, $value ), Meow_MWAFF_Admin::HTML );
		} elseif ( 'page' === $field['type'] ) {
			wp_dropdown_pages( array( 'name' => esc_attr( $key ), 'id' => 'mwaff-' . esc_attr( $key ), 'selected' => (int) $value, 'show_option_none' => esc_html__( 'None', 'meow-affiliates' ), 'option_none_value' => 0 ) );
		} else {
			echo '<span class="maff-num"><input type="number" step="' . ( 'rate' === $field['type'] ? 'any' : '1' ) . '" min="0" id="mwaff-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( 'rate' === $field['type'] ? (float) $value : (int) $value ) . '">';
			if ( 'rate' === $field['type'] ) {
				$type = $this->core->get_option( 'rate_type' );
				echo '<select name="rate_type" aria-label="' . esc_attr__( 'Rate type', 'meow-affiliates' ) . '"><option value="percentage"' . selected( $type, 'percentage', false ) . '>%</option><option value="flat"' . selected( $type, 'flat', false ) . '>' . esc_html__( 'per order', 'meow-affiliates' ) . '</option></select>';
			} else {
				echo '<em>' . esc_html( $field['unit'] ) . '</em>';
			}
			echo '</span>';
		}
		echo '</div></div>';
	}

	/** Old visits to delete, what can be imported, and how big it all is. */
	private function data_rows() {
		global $wpdb;
		$size = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'mwaff_' ) . '%' ) );
		?>
		<div class="maff-row"><div class="maff-row-text"><label for="mwaff-cleanup-years"><?php esc_html_e( 'Visits that did not become a sale', 'meow-affiliates' ); ?></label><p><?php esc_html_e( 'Deleted for good. Totals per affiliate stay; the charts go back 3 years, so a shorter limit empties their oldest months.', 'meow-affiliates' ); ?></p></div>
			<div class="maff-row-control maff-cleanup">
				<select id="mwaff-cleanup-years" name="years" form="mwaff-cleanup">
					<?php foreach ( array( 3, 2, 1 ) as $years ) : ?>
						<?php $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE referral_id = 0 AND created < %s", $wpdb->mwaff_visits, $this->before( $years ) ) ); ?>
						<option value="<?php echo (int) $years; ?>"><?php /* translators: 1: number of years. 2: number of visits. */ echo esc_html( sprintf( _n( 'Older than %1$s year (%2$s)', 'Older than %1$s years (%2$s)', $years, 'meow-affiliates' ), $years, number_format_i18n( $count ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button" form="mwaff-cleanup" data-confirm="<?php esc_attr_e( 'Delete these visits for good? This cannot be undone.', 'meow-affiliates' ); ?>"><?php esc_html_e( 'Delete', 'meow-affiliates' ); ?></button>
			</div></div>
		<?php
		$importer = new Meow_MWAFF_Importer( $this->core );
		$names    = array( 'affiliate_wp_' => 'AffiliateWP', 'meow_aff_' => __( 'Meow Affiliates (earlier version)', 'meow-affiliates' ) );
		foreach ( $importer->can_import() ? $importer->sources() : array() as $source => $counts ) :
			?>
			<div class="maff-row"><div class="maff-row-text"><label><?php /* translators: %s: the name of another affiliate plugin. */ echo esc_html( sprintf( __( 'Import from %s', 'meow-affiliates' ), $names[ $source ] ) ); ?></label>
				<p><?php /* translators: 1 to 4: numbers. */ echo esc_html( sprintf( __( '%1$s affiliates, %2$s referrals, %3$s visits, %4$s payouts, and the settings. IDs are kept, so existing links keep working. Nothing is removed from the other plugin.', 'meow-affiliates' ), number_format_i18n( $counts['affiliates'] ), number_format_i18n( $counts['referrals'] ), number_format_i18n( $counts['visits'] ), number_format_i18n( $counts['payouts'] ) ) ); ?></p></div>
				<div class="maff-row-control"><button class="button" form="mwaff-import" name="source" value="<?php echo esc_attr( $source ); ?>"><?php esc_html_e( 'Import', 'meow-affiliates' ); ?></button></div></div>
		<?php endforeach; ?>
		<div class="maff-row"><div class="maff-row-text"><label><?php esc_html_e( 'Size', 'meow-affiliates' ); ?></label><p><?php esc_html_e( 'The four tables together. Payouts and sales are your money records: never deleted here.', 'meow-affiliates' ); ?></p></div>
			<div class="maff-row-control"><strong><?php echo esc_html( size_format( $size, 1 ) ); ?></strong></div></div>
		<?php
	}
}
