<?php
/**
 * wp-admin > Marketplace: overview, sellers, withdrawals, reports (CSV), settings.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class JVMK_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_jvmk_vendor_action', array( __CLASS__, 'vendor_action' ) );
		add_action( 'admin_post_jvmk_withdrawal_action', array( __CLASS__, 'withdrawal_action' ) );
		add_action( 'admin_post_jvmk_add_seller', array( __CLASS__, 'add_seller' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'seller_box' ) );
		add_action( 'save_post_product', array( __CLASS__, 'seller_box_save' ), 10, 2 );
	}

	/**
	 * "Seller" box on the product edit screen - assign any product to a seller.
	 */
	public static function seller_box() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		add_meta_box( 'jvmk-seller', __( 'Marketplace seller', 'joyvo-marketplace' ), array( __CLASS__, 'seller_box_render' ), 'product', 'side', 'high' );
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Product.
	 */
	public static function seller_box_render( $post ) {
		wp_nonce_field( 'jvmk_seller_box', 'jvmk_seller_box_nonce' );
		$current = (int) $post->post_author;
		echo '<select name="jvmk_seller" style="width:100%"><option value="0">' . esc_html__( 'The marketplace (no seller)', 'joyvo-marketplace' ) . '</option>';
		foreach ( self::vendors() as $id ) {
			echo '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $current, $id, false ) . '>' . esc_html( JVMK_Vendor::store_name( $id ) ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Sales of this product go to this seller, at their commission rate.', 'joyvo-marketplace' ) . '</p>';
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Product.
	 * @param WP_Post $post    Post.
	 */
	public static function seller_box_save( $post_id, $post ) {
		if ( ! isset( $_POST['jvmk_seller_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jvmk_seller_box_nonce'] ) ), 'jvmk_seller_box' ) ) {
			return;
		}
		// Who gets a product's earnings is a marketplace decision: editing the product is not enough, the user must run the
		// marketplace (the same capability as the Sellers and Withdrawals screens). Anyone else leaves the seller as it is.
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( self::CAP ) || wp_is_post_revision( $post_id ) || ! isset( $_POST['jvmk_seller'] ) ) {
			return;
		}
		$seller = absint( $_POST['jvmk_seller'] );
		$author = $seller && JVMK_Vendor::is_vendor( $seller ) ? $seller : get_current_user_id();
		if ( (int) $post->post_author !== $author ) {
			remove_action( 'save_post_product', array( __CLASS__, 'seller_box_save' ), 10 );
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_author' => $author,
				)
			);
			add_action( 'save_post_product', array( __CLASS__, 'seller_box_save' ), 10, 2 );
		}
	}

	/**
	 * Make an existing user a seller (approved), from the Sellers screen.
	 */
	public static function add_seller() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'jvmk_add_seller' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
		$who   = sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) );
		$store = sanitize_text_field( wp_unslash( $_POST['store'] ?? '' ) );
		$user  = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
		$back  = admin_url( 'admin.php?page=jvmk-sellers' );
		if ( ! $user || '' === $store ) {
			wp_safe_redirect( add_query_arg( 'jvmk_err', 1, $back ) );
			exit;
		}
		JVMK_Vendor::make_vendor( $user->ID, $store );
		JVMK_Vendor::set_status( $user->ID, 'active' );
		do_action( 'jvmk_vendor_approved', $user->ID );
		wp_safe_redirect( add_query_arg( 'jvmk_done', 1, $back ) );
		exit;
	}

	/**
	 * Styles on our screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'jvmk' ) ) {
			wp_enqueue_style( 'jvmk-admin', JVMK_URL . 'assets/jvmk-admin.css', array(), JVMK_VERSION );
			// 1.3.1 - on a phone each table row stacks into a card; this names every value after its column (owner 2026-10-11).
			wp_register_script( 'jvmk-admin', false, array(), JVMK_VERSION, true );
			wp_enqueue_script( 'jvmk-admin' );
			wp_add_inline_script( 'jvmk-admin', "document.querySelectorAll('.wrap table.widefat').forEach(function(t){var h=[].map.call(t.querySelectorAll('thead th'),function(th){return th.textContent.trim();});t.querySelectorAll('tbody tr').forEach(function(r){[].forEach.call(r.children,function(td,i){if(h[i]&&!td.hasAttribute('colspan')){td.setAttribute('data-label',h[i]);}});});});" );
		}
	}

	/**
	 * The menu, with a count of things waiting.
	 */
	public static function menu() {
		$waiting = count( self::vendors( 'pending' ) ) + count( JVMK_Ledger::withdrawals( 0, 'pending' ) );
		$badge   = $waiting ? ' <span class="awaiting-mod">' . (int) $waiting . '</span>' : '';
		add_menu_page( __( 'Marketplace', 'joyvo-marketplace' ), __( 'Marketplace', 'joyvo-marketplace' ) . $badge, self::CAP, 'jvmk', array( __CLASS__, 'page_overview' ), 'dashicons-store', 56 );
		add_submenu_page( 'jvmk', __( 'Overview', 'joyvo-marketplace' ), __( 'Overview', 'joyvo-marketplace' ), self::CAP, 'jvmk', array( __CLASS__, 'page_overview' ) );
		add_submenu_page( 'jvmk', __( 'Sellers', 'joyvo-marketplace' ), __( 'Sellers', 'joyvo-marketplace' ), self::CAP, 'jvmk-sellers', array( __CLASS__, 'page_sellers' ) );
		add_submenu_page( 'jvmk', __( 'Withdrawals', 'joyvo-marketplace' ), __( 'Withdrawals', 'joyvo-marketplace' ), self::CAP, 'jvmk-withdrawals', array( __CLASS__, 'page_withdrawals' ) );
		add_submenu_page( 'jvmk', __( 'Reports', 'joyvo-marketplace' ), __( 'Reports', 'joyvo-marketplace' ), self::CAP, 'jvmk-reports', array( __CLASS__, 'page_reports' ) );
		add_submenu_page( 'jvmk', __( 'Settings', 'joyvo-marketplace' ), __( 'Settings', 'joyvo-marketplace' ), self::CAP, 'jvmk-settings', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Sellers by status.
	 *
	 * @param string $status '' = all.
	 * @return int[]
	 */
	private static function vendors( $status = '' ) {
		$args = array(
			'role'   => JVMK_ROLE,
			'fields' => 'ID',
			'number' => 1000,
		);
		$ids  = get_users( $args );
		if ( ! $status ) {
			return array_map( 'intval', $ids );
		}
		return array_values( array_filter( array_map( 'intval', $ids ), fn( $id ) => JVMK_Vendor::status( $id ) === $status ) );
	}

	/**
	 * Totals over rows.
	 *
	 * @param array $rows Ledger rows.
	 * @return array{gross:float,commission:float,net:float,orders:int}
	 */
	private static function totals( $rows ) {
		$t = array(
			'gross'      => 0.0,
			'commission' => 0.0,
			'net'        => 0.0,
			'orders'     => 0,
		);
		$o = array();
		foreach ( $rows as $r ) {
			$t['gross']      += (float) $r['gross'];
			$t['commission'] += (float) $r['commission'];
			$t['net']        += (float) $r['net'];
			$o[ $r['order_id'] ] = 1;
		}
		$t['orders'] = count( $o );
		return $t;
	}

	/**
	 * Overview: totals, a 30-day chart, what is waiting.
	 */
	public static function page_overview() {
		$rows30 = JVMK_Ledger::rows( 0, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) );
		$t30    = self::totals( $rows30 );
		$tall   = self::totals( JVMK_Ledger::rows() );
		$days   = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$days[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0.0;
		}
		foreach ( $rows30 as $r ) {
			$d = substr( $r['created_at'], 0, 10 );
			if ( isset( $days[ $d ] ) ) {
				$days[ $d ] += (float) $r['gross'];
			}
		}
		$max = max( 1, max( $days ) );
		echo '<div class="wrap jvmk-admin"><h1>' . esc_html__( 'Marketplace', 'joyvo-marketplace' ) . '</h1><div class="jvmk-cards">';
		foreach ( array(
			array( __( 'Sales, last 30 days', 'joyvo-marketplace' ), wc_price( $t30['gross'] ) ),
			array( __( 'Your commission, last 30 days', 'joyvo-marketplace' ), wc_price( $t30['commission'] ) ),
			array( __( 'Orders, last 30 days', 'joyvo-marketplace' ), (string) $t30['orders'] ),
			array( __( 'Commission, all time', 'joyvo-marketplace' ), wc_price( $tall['commission'] ) ),
			array( __( 'Active sellers', 'joyvo-marketplace' ), (string) count( self::vendors( 'active' ) ) ),
			array( __( 'Waiting for you', 'joyvo-marketplace' ), (string) ( count( self::vendors( 'pending' ) ) + count( JVMK_Ledger::withdrawals( 0, 'pending' ) ) ) ),
		) as $c ) {
			echo '<div class="jvmk-stat"><span>' . esc_html( $c[0] ) . '</span><strong>' . wp_kses_post( $c[1] ) . '</strong></div>';
		}
		echo '</div><h2>' . esc_html__( 'Sales by day', 'joyvo-marketplace' ) . '</h2><div class="jvmk-chart">';
		foreach ( $days as $d => $v ) {
			$h = (int) round( 100 * $v / $max );
			echo '<span title="' . esc_attr( $d . ': ' . wp_strip_all_tags( wc_price( $v ) ) ) . '" style="height:' . esc_attr( (string) max( 2, $h ) ) . '%"></span>';
		}
		echo '</div>';
		$pending = self::vendors( 'pending' );
		if ( $pending ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=jvmk-sellers&status=pending' ) ) . '">' . esc_html( sprintf( /* translators: %d: count */ _n( '%d seller waiting for approval', '%d sellers waiting for approval', count( $pending ), 'joyvo-marketplace' ), count( $pending ) ) ) . '</a></p>';
		}
		do_action( 'jvmk_admin_overview_bottom' );
		echo '</div>';
	}

	/**
	 * Sellers: approve, disable, commission rate.
	 */
	public static function page_sellers() {
		$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ids    = self::vendors( in_array( $filter, array( 'pending', 'active', 'disabled' ), true ) ? $filter : '' );
		echo '<div class="wrap jvmk-admin"><h1>' . esc_html__( 'Sellers', 'joyvo-marketplace' ) . '</h1>';
		self::admin_notice();
		echo '<ul class="subsubsub">';
		foreach ( array(
			''         => __( 'All', 'joyvo-marketplace' ),
			'pending'  => __( 'Waiting', 'joyvo-marketplace' ),
			'active'   => __( 'Active', 'joyvo-marketplace' ),
			'disabled' => __( 'Disabled', 'joyvo-marketplace' ),
		) as $k => $label ) {
			echo '<li><a class="' . esc_attr( $k === $filter ? 'current' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=jvmk-sellers' . ( $k ? '&status=' . $k : '' ) ) ) . '">' . esc_html( $label ) . '</a> | </li>';
		}
		echo '</ul><br class="clear"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jvmk-inline jvmk-add-seller">';
		wp_nonce_field( 'jvmk_add_seller' );
		echo '<input type="hidden" name="action" value="jvmk_add_seller" /><strong>' . esc_html__( 'Add a seller', 'joyvo-marketplace' ) . '</strong> ';
		echo '<input type="text" name="user" required placeholder="' . esc_attr__( 'Username or email of an existing user', 'joyvo-marketplace' ) . '" class="regular-text" /> ';
		echo '<input type="text" name="store" required placeholder="' . esc_attr__( 'Store name', 'joyvo-marketplace' ) . '" /> <button class="button button-primary">' . esc_html__( 'Add seller', 'joyvo-marketplace' ) . '</button></form>';
		if ( ! empty( $_GET['jvmk_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-error"><p>' . esc_html__( 'No user with that username or email, or no store name.', 'joyvo-marketplace' ) . '</p></div>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Store', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Owner', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Sales', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Balance', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Commission %', 'joyvo-marketplace' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $ids ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No sellers here yet.', 'joyvo-marketplace' ) . '</td></tr>';
		}
		foreach ( $ids as $id ) {
			$u      = get_userdata( $id );
			$t      = self::totals( JVMK_Ledger::rows( $id ) );
			$b      = JVMK_Ledger::balance( $id );
			$status = JVMK_Vendor::status( $id );
			echo '<tr><td><strong>' . esc_html( JVMK_Vendor::store_name( $id ) ) . '</strong><br><a href="' . esc_url( JVMK_Vendor::store_url( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View store', 'joyvo-marketplace' ) . '</a></td>';
			echo '<td>' . esc_html( $u ? $u->user_email : '' ) . '</td><td>' . esc_html( ucfirst( $status ) ) . '</td><td>' . wp_kses_post( wc_price( $t['gross'] ) ) . '</td><td>' . wp_kses_post( wc_price( $b['withdrawable'] ) ) . '</td><td>';
			// Pro sets a rate per seller here (jvmk_admin_seller_rate_cell); free shows the marketplace rate.
			echo wp_kses( (string) apply_filters( 'jvmk_admin_seller_rate_cell', esc_html( number_format_i18n( JVMK_Vendor::rate( $id ), 1 ) . '%' ), $id ), array( 'form' => array( 'method' => true, 'action' => true, 'class' => true ), 'input' => array( 'type' => true, 'name' => true, 'value' => true, 'step' => true, 'min' => true, 'max' => true, 'placeholder' => true, 'class' => true, 'id' => true ), 'button' => array( 'class' => true ) ) ) . '</td><td>';
			foreach ( array(
				'approve' => array( __( 'Approve', 'joyvo-marketplace' ), 'active' !== $status ),
				'disable' => array( __( 'Disable', 'joyvo-marketplace' ), 'disabled' !== $status ),
			) as $do => $cfg ) {
				if ( ! $cfg[1] ) {
					continue;
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jvmk-inline">';
				wp_nonce_field( 'jvmk_vendor_action' );
				echo '<input type="hidden" name="action" value="jvmk_vendor_action" /><input type="hidden" name="vendor" value="' . esc_attr( (string) $id ) . '" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" /><button class="button' . ( 'approve' === $do ? ' button-primary' : '' ) . '">' . esc_html( $cfg[0] ) . '</button></form> ';
			}
			do_action( 'jvmk_admin_seller_actions', $id );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		do_action( 'jvmk_admin_sellers_after' );
		echo '</div>';
	}

	/**
	 * Withdrawals: approve, mark paid, reject.
	 */
	public static function page_withdrawals() {
		$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows   = JVMK_Ledger::withdrawals( 0, 'all' === $filter ? '' : $filter );
		echo '<div class="wrap jvmk-admin"><h1>' . esc_html__( 'Withdrawals', 'joyvo-marketplace' ) . '</h1>';
		self::admin_notice();
		do_action( 'jvmk_admin_withdrawals_top' );
		echo '<ul class="subsubsub">';
		foreach ( array(
			'pending'  => __( 'Waiting', 'joyvo-marketplace' ),
			'approved' => __( 'Approved', 'joyvo-marketplace' ),
			'paid'     => __( 'Paid', 'joyvo-marketplace' ),
			'rejected' => __( 'Rejected', 'joyvo-marketplace' ),
			'all'      => __( 'All', 'joyvo-marketplace' ),
		) as $k => $label ) {
			echo '<li><a class="' . esc_attr( $k === $filter ? 'current' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=jvmk-withdrawals&status=' . $k ) ) . '">' . esc_html( $label ) . '</a> | </li>';
		}
		echo '</ul><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Store', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Amount', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Pay to', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'joyvo-marketplace' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'Nothing here.', 'joyvo-marketplace' ) . '</td></tr>';
		}
		foreach ( $rows as $w ) {
			echo '<tr><td>' . esc_html( mysql2date( get_option( 'date_format' ), $w['created_at'] ) ) . '</td><td>' . esc_html( JVMK_Vendor::store_name( (int) $w['vendor_id'] ) ) . '</td><td>' . wp_kses_post( wc_price( $w['amount'] ) ) . '</td><td>' . esc_html( strtoupper( $w['method'] ) ) . ': ' . esc_html( (string) $w['details'] ) . '</td><td>' . esc_html( ucfirst( $w['status'] ) ) . '</td><td>';
			if ( in_array( $w['status'], array( 'pending', 'approved' ), true ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jvmk-inline">';
				wp_nonce_field( 'jvmk_withdrawal_action' );
				echo '<input type="hidden" name="action" value="jvmk_withdrawal_action" /><input type="hidden" name="id" value="' . esc_attr( (string) $w['id'] ) . '" />';
				echo '<input type="text" name="note" placeholder="' . esc_attr__( 'Note to the seller (optional)', 'joyvo-marketplace' ) . '" /> ';
				if ( 'pending' === $w['status'] ) {
					echo '<button class="button" name="do" value="approved">' . esc_html__( 'Approve', 'joyvo-marketplace' ) . '</button> ';
				}
				echo '<button class="button button-primary" name="do" value="paid">' . esc_html__( 'Mark paid', 'joyvo-marketplace' ) . '</button> <button class="button" name="do" value="rejected">' . esc_html__( 'Reject', 'joyvo-marketplace' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'Pay the seller first (PayPal or bank transfer), then mark it paid - the amount comes off their balance.', 'joyvo-marketplace' ) . '</p></div>';
	}

	/**
	 * Reports: per seller, last 7 or 30 days (Pro: 90 days, all time, CSV).
	 */
	public static function page_reports() {
		$days  = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$since = $days ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '';
		echo '<div class="wrap jvmk-admin"><h1>' . esc_html__( 'Reports', 'joyvo-marketplace' ) . '</h1><p>';
		$ranges = (array) apply_filters( 'jvmk_admin_report_ranges', array(   // Pro adds 90 days and all time
			7  => __( '7 days', 'joyvo-marketplace' ),
			30 => __( '30 days', 'joyvo-marketplace' ),
		) );
		$days   = isset( $ranges[ $days ] ) ? $days : 30;
		$since  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		foreach ( $ranges as $d => $label ) {
			echo '<a class="button' . ( $d === $days ? ' button-primary' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=jvmk-reports&days=' . $d ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		do_action( 'jvmk_admin_reports_tools', $days );   // Pro: Download CSV
		echo '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Store', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Orders', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Sales', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Your commission', 'joyvo-marketplace' ) . '</th><th>' . esc_html__( 'Seller earnings', 'joyvo-marketplace' ) . '</th></tr></thead><tbody>';
		$sum = array(
			'gross'      => 0.0,
			'commission' => 0.0,
			'net'        => 0.0,
			'orders'     => 0,
		);
		foreach ( self::vendors() as $id ) {
			$t = self::totals( JVMK_Ledger::rows( $id, $since ) );
			if ( ! $t['orders'] ) {
				continue;
			}
			foreach ( $sum as $k => $v ) {
				$sum[ $k ] = $v + $t[ $k ];
			}
			echo '<tr><td>' . esc_html( JVMK_Vendor::store_name( $id ) ) . '</td><td>' . esc_html( (string) $t['orders'] ) . '</td><td>' . wp_kses_post( wc_price( $t['gross'] ) ) . '</td><td>' . wp_kses_post( wc_price( $t['commission'] ) ) . '</td><td>' . wp_kses_post( wc_price( $t['net'] ) ) . '</td></tr>';
		}
		echo '</tbody><tfoot><tr><th>' . esc_html__( 'Total', 'joyvo-marketplace' ) . '</th><th>' . esc_html( (string) $sum['orders'] ) . '</th><th>' . wp_kses_post( wc_price( $sum['gross'] ) ) . '</th><th>' . wp_kses_post( wc_price( $sum['commission'] ) ) . '</th><th>' . wp_kses_post( wc_price( $sum['net'] ) ) . '</th></tr></tfoot></table></div>';
	}

	/**
	 * Settings.
	 */
	public static function register_settings() {
		register_setting(
			'jvmk',
			JVMK_OPT,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'JVMK_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		$s = JVMK_Settings::all();
		flush_rewrite_rules( false ); // The store base may have changed.
		?>
		<div class="wrap jvmk-admin"><h1><?php esc_html_e( 'Marketplace settings', 'joyvo-marketplace' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'jvmk' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Commission', 'joyvo-marketplace' ); ?></th><td><input type="number" step="0.1" min="0" max="100" name="<?php echo esc_attr( JVMK_OPT ); ?>[commission]" value="<?php echo esc_attr( (string) $s['commission'] ); ?>" class="small-text" /> % <p class="description"><?php esc_html_e( 'What the marketplace keeps from each sale, for every seller.', 'joyvo-marketplace' ); ?></p></td></tr>
				<tr><th><?php esc_html_e( 'New sellers', 'joyvo-marketplace' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( JVMK_OPT ); ?>[require_approval]" value="1" <?php checked( $s['require_approval'] ); ?> /> <?php esc_html_e( 'Approve each new seller before they can sell', 'joyvo-marketplace' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'New products', 'joyvo-marketplace' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( JVMK_OPT ); ?>[review_products]" value="1" <?php checked( $s['review_products'] ); ?> /> <?php esc_html_e( 'Review each new seller product before it goes live', 'joyvo-marketplace' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'Clearing period', 'joyvo-marketplace' ); ?></th><td><input type="number" min="0" max="90" name="<?php echo esc_attr( JVMK_OPT ); ?>[clearing_days]" value="<?php echo esc_attr( (string) $s['clearing_days'] ); ?>" class="small-text" /> <?php esc_html_e( 'days after an order completes before sellers can withdraw', 'joyvo-marketplace' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Smallest withdrawal', 'joyvo-marketplace' ); ?></th><td><input type="number" step="0.01" min="0" name="<?php echo esc_attr( JVMK_OPT ); ?>[min_withdraw]" value="<?php echo esc_attr( (string) $s['min_withdraw'] ); ?>" class="small-text" /></td></tr>
				<tr><th><?php esc_html_e( 'Payout methods', 'joyvo-marketplace' ); ?></th><td>
					<label><input type="checkbox" name="<?php echo esc_attr( JVMK_OPT ); ?>[methods][]" value="paypal" <?php checked( in_array( 'paypal', $s['methods'], true ) ); ?> /> PayPal</label><br>
					<label><input type="checkbox" name="<?php echo esc_attr( JVMK_OPT ); ?>[methods][]" value="bank" <?php checked( in_array( 'bank', $s['methods'], true ) ); ?> /> <?php esc_html_e( 'Bank transfer', 'joyvo-marketplace' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'Store address', 'joyvo-marketplace' ); ?></th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" name="<?php echo esc_attr( JVMK_OPT ); ?>[store_base]" value="<?php echo esc_attr( $s['store_base'] ); ?>" class="regular-text" style="width:10em" /><code>/store-name/</code></td></tr>
				<?php do_action( 'jvmk_settings_rows', $s );   // Pro: commission by category, CRM, the Joyvo key ?>
			</table>
			<?php submit_button(); ?>
		</form>
		<p><?php esc_html_e( 'Shortcodes: [jvmk_seller_dashboard] (the seller dashboard page, created for you) and [jvmk_stores] (a directory of every store).', 'joyvo-marketplace' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Approve / disable / commission.
	 */
	public static function vendor_action() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'jvmk_vendor_action' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
		$id = absint( $_POST['vendor'] ?? 0 );
		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( $id && JVMK_Vendor::is_vendor( $id ) ) {
			if ( 'approve' === $do ) {
				JVMK_Vendor::set_status( $id, 'active' );
				do_action( 'jvmk_vendor_approved', $id );
			} elseif ( 'disable' === $do ) {
				JVMK_Vendor::set_status( $id, 'disabled' );
			} else {
				do_action( 'jvmk_admin_vendor_action', $do, $id );   // Pro: the seller's own rate
			}
		}
		wp_safe_redirect( add_query_arg( 'jvmk_done', 1, wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=jvmk-sellers' ) ) );
		exit;
	}

	/**
	 * Decide a withdrawal.
	 */
	public static function withdrawal_action() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'jvmk_withdrawal_action' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'joyvo-marketplace' ) );
		}
		JVMK_Ledger::decide_withdrawal( absint( $_POST['id'] ?? 0 ), sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ), sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) );
		wp_safe_redirect( add_query_arg( 'jvmk_done', 1, wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=jvmk-withdrawals' ) ) );
		exit;
	}

	/**
	 * "Done." after an action.
	 */
	private static function admin_notice() {
		if ( ! empty( $_GET['jvmk_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Done.', 'joyvo-marketplace' ) . '</p></div>';
		}
	}
}
