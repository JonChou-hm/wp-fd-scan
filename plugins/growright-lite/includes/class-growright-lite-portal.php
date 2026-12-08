<?php
defined( 'ABSPATH' ) || exit;

// GroWright Lite stores operational data in plugin-owned custom tables. Direct queries are intentional,
// request-scoped, and must reflect current inventory/order state rather than an object cache.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// Read-only portal GET parameters select customer/view/filter state; uploads verify a nonce.
// phpcs:disable WordPress.Security.NonceVerification.Recommended

final class GroWright_Lite_Portal {
	public function __construct( bool $hooks = true ) { if ( $hooks ) { add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) ); add_action( 'admin_post_growright_lite_customer_document_upload', array( $this, 'customer_document_upload' ) ); } }
	public function assets(): void {
		wp_enqueue_style( 'growright-lite-portal', GROWRIGHT_LITE_URL . 'assets/portal.css', array(), GROWRIGHT_LITE_ASSET_VERSION );
		wp_enqueue_script( 'growright-lite-portal', GROWRIGHT_LITE_URL . 'assets/portal.js', array(), filemtime( GROWRIGHT_LITE_DIR . 'assets/portal.js' ), false );
		wp_script_add_data( 'growright-lite-portal', 'strategy', 'defer' );
		$s = get_option( 'growright_lite_settings', array() );
		wp_localize_script(
			'growright-lite-portal',
			'GroWrightLitePortal',
			array(
				'api'             => rest_url( 'growright-lite/v1/' ),
				'nonce'           => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'loggedIn'        => is_user_logged_in(),
				'selfRegistration'=> ! empty( $s['customer_self_registration'] ),
				'guestCheckout'   => ! empty( $s['customer_guest_checkout'] ),
				'loginUrl'        => wp_login_url( get_permalink() ),
				'registerUrl'     => wp_registration_url(),
				'currency'        => get_option( 'woocommerce_currency_symbol', '$' ),
				'printCss'        => GROWRIGHT_LITE_URL . 'assets/availability-print.css',
				'settings'        => array(
					'onlineBotanical' => ! array_key_exists( 'online_show_botanical', $s ) || ! empty( $s['online_show_botanical'] ),
					'onlineQuantity'  => ! array_key_exists( 'online_show_quantity', $s ) || ! empty( $s['online_show_quantity'] ),
					'printBotanical'  => ! array_key_exists( 'print_show_botanical', $s ) || ! empty( $s['print_show_botanical'] ),
					'printQuantity'   => ! array_key_exists( 'print_show_quantity', $s ) || ! empty( $s['print_show_quantity'] ),
					'printHeader'     => ! empty( $s['availability_print_header_id'] ) ? wp_get_attachment_image_url( (int) $s['availability_print_header_id'], 'large' ) : '',
					'inventoryDisplay'=> $s['customer_inventory_display'] ?? 'sum',
					'showCartTimer'   => ! empty( $s['customer_show_cart_timer'] ),
				),
			)
		);
	}

	private function page_url( string $type ): string {
		$id=(int)get_option('growright_lite_'.$type.'_page_id');
		$url=$id?get_permalink($id):false;
		return $url?:home_url('/'.str_replace('_','-',$type).'/');
	}

	public function dashboard_markup( string $heading='Customer Dashboard' ): string {
		if(!is_user_logged_in())return '<div class="gr-portal"><p>Please <a href="'.esc_url(wp_login_url(get_permalink())).'">log in</a> to view your account.</p></div>';
		global $wpdb;
		$ct=GroWright_Lite_DB::table('customers');$ut=GroWright_Lite_DB::table('customer_users');
		$accounts=$wpdb->get_results($wpdb->prepare("SELECT c.*,u.access_roles FROM %i c JOIN (SELECT customer_id,GROUP_CONCAT(DISTINCT access_role) access_roles FROM %i WHERE user_id=%d GROUP BY customer_id) u ON u.customer_id=c.id WHERE c.active=1 ORDER BY c.name",$ct,$ut,get_current_user_id()),ARRAY_A);
		wp_enqueue_style('growright-lite-portal');
		if(!$accounts)return '<div class="gr-portal gr-dashboard"><h2>'.esc_html($heading).'</h2><p>No active customer account is connected to this login.</p></div>';
		$ids=array_map('intval',array_column($accounts,'id'));$selected=absint(wp_unslash($_GET['growright_lite_customer']??0));if(!in_array($selected,$ids,true))$selected=$ids[0];
		$customer=current(array_filter($accounts,fn($r)=>(int)$r['id']===$selected));$roles=array_filter(explode(',',(string)($customer['access_roles']??'')));$can_order=in_array('ordering',$roles,true);$can_account=in_array('account',$roles,true);
		$view=sanitize_key(wp_unslash($_GET['growright_lite_customer_view']??'dashboard'));$allowed_views=array('dashboard');if($can_order)$allowed_views[]='orders';if($can_account)$allowed_views[]='uploads';if(!in_array($view,$allowed_views,true))$view='dashboard';
		$s=get_option('growright_lite_settings',array());$editable=(array)($s['customer_edit_statuses']??array());$cutoff=time()+max(0,(int)($s['customer_edit_lock_hours']??24))*3600;
		$create=apply_filters('growright_lite_create_order_url',$this->page_url('create_order'));$edit_page=apply_filters('growright_lite_edit_order_url',$this->page_url('edit_order'));
		$base_args=array('growright_lite_customer'=>$selected);$tabs='<nav class="gr-customer-tabs">';foreach($accounts as$a)$tabs.='<a class="'.((int)$a['id']===$selected?'active':'').'" href="'.esc_url(add_query_arg(array('growright_lite_customer'=>(int)$a['id'],'growright_lite_customer_view'=>'dashboard'))).'">'.esc_html($a['name']).'</a>';$tabs.='</nav>';
		$subtabs='<nav class="gr-customer-tabs gr-customer-subtabs"><a class="'.('dashboard'===$view?'active':'').'" href="'.esc_url(add_query_arg($base_args+array('growright_lite_customer_view'=>'dashboard'))).'">Dashboard</a>';if($can_order)$subtabs.='<a class="'.('orders'===$view?'active':'').'" href="'.esc_url(add_query_arg($base_args+array('growright_lite_customer_view'=>'orders'))).'">Orders</a>';if($can_account)$subtabs.='<a class="'.('uploads'===$view?'active':'').'" href="'.esc_url(add_query_arg($base_args+array('growright_lite_customer_view'=>'uploads'))).'">Uploads</a>';$subtabs.='</nav>';
		if('uploads'===$view){add_thickbox();$requirements=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE active=1 ORDER BY name',GroWright_Lite_DB::table('document_requirements')),ARRAY_A);$existing=array();foreach($wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE customer_id=%d',GroWright_Lite_DB::table('customer_documents'),$selected),ARRAY_A)as$document)$existing[(int)$document['requirement_id']]=$document;$content='<section class="gr-customer-info"><h3>'.esc_html($customer['name']).' Documents</h3><div class="gr-document-list">';foreach($requirements as$requirement){$document=$existing[(int)$requirement['id']]??array();$status='Not uploaded';if(!empty($document['attachment_id'])){$document_url=wp_get_attachment_url((int)$document['attachment_id']);$view_url=add_query_arg(array('TB_iframe'=>'true','width'=>1000,'height'=>700),$document_url);$status='<a class="thickbox" href="'.esc_url($view_url).'" title="'.esc_attr($requirement['name']).'">View uploaded document</a>'.(!empty($document['expires_at'])?' · Expires '.esc_html(wp_date('M j, Y',strtotime($document['expires_at']))):' · No expiration');}$content.='<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="growright_lite_customer_document_upload"><input type="hidden" name="customer_id" value="'.esc_attr($selected).'"><input type="hidden" name="requirement_id" value="'.esc_attr($requirement['id']).'"><input type="hidden" name="redirect_to" value="'.esc_attr(add_query_arg(array('growright_lite_customer'=>$selected,'growright_lite_customer_view'=>'uploads'),get_permalink())).'">'.wp_nonce_field('growright_lite_customer_document_'.$selected.'_'.$requirement['id'],'_wpnonce',true,false).'<strong>'.esc_html($requirement['name']).'</strong><span>'.$status.'</span><input type="file" name="document" required><button class="gr-submit">Upload</button></form>';}if(!$requirements)$content.='<p>No documents are currently required.</p>';$content.='</div></section>';return'<div class="gr-portal gr-dashboard"><h2>'.esc_html($heading).'</h2>'.$tabs.$subtabs.$content.'</div>';}
		if('orders'===$view)return $this->dashboard_orders_markup($heading,$tabs,$subtabs,$selected,$editable,$cutoff,$create,$edit_page);
		return '<div class="gr-portal gr-dashboard"><h2>'.esc_html($heading).'</h2>'.$tabs.$subtabs.'<section class="gr-customer-info"><h3>'.esc_html($customer['name']).'</h3><p><strong>Email:</strong> '.esc_html($customer['email']?:'Not set').'<br><strong>Phone:</strong> '.esc_html($customer['phone']?:'Not set').'<br><strong>Billing address:</strong> '.nl2br(esc_html($customer['billing_address']?:'Not set')).'<br><strong>Shipping address:</strong> '.nl2br(esc_html($customer['shipping_address']?:'Not set')).'</p></section></div>';
	}

	private function dashboard_orders_markup(
		string $heading,
		string $tabs,
		string $subtabs,
		int $customer_id,
		array $editable,
		int $cutoff,
		string $create,
		string $edit_page
	): string {
		global $wpdb;
		$orders_table = GroWright_Lite_DB::table( 'orders' );
		$allowed_per_page = array( 10, 50, 100 );
		$per_page = absint( wp_unslash( $_GET['growright_lite_per_page'] ?? 10 ) );
		if ( ! in_array( $per_page, $allowed_per_page, true ) ) {
			$per_page = 10;
		}
		$page = max( 1, absint( wp_unslash( $_GET['growright_lite_orders_page'] ?? 1 ) ) );

		$date_from = sanitize_text_field( wp_unslash( $_GET['growright_lite_date_from'] ?? '' ) );
		$date_to   = sanitize_text_field( wp_unslash( $_GET['growright_lite_date_to'] ?? '' ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
			$date_from = '';
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
			$date_to = '';
		}

		if ( $date_from && $date_to ) {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE customer_id=%d AND created_at >= %s AND created_at <= %s',
					$orders_table, $customer_id, $date_from . ' 00:00:00', $date_to . ' 23:59:59'
				)
			);
		} elseif ( $date_from ) {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE customer_id=%d AND created_at >= %s',
					$orders_table, $customer_id, $date_from . ' 00:00:00'
				)
			);
		} elseif ( $date_to ) {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE customer_id=%d AND created_at <= %s',
					$orders_table, $customer_id, $date_to . ' 23:59:59'
				)
			);
		} else {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE customer_id=%d', $orders_table, $customer_id )
			);
		}
		$pages  = max( 1, (int) ceil( $total / $per_page ) );
		$page   = min( $page, $pages );
		$offset = ( $page - 1 ) * $per_page;

		if ( $date_from && $date_to ) {
			$orders = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE customer_id=%d AND created_at >= %s AND created_at <= %s ORDER BY created_at DESC,id DESC LIMIT %d OFFSET %d',
					$orders_table, $customer_id, $date_from . ' 00:00:00', $date_to . ' 23:59:59', $per_page, $offset
				), ARRAY_A
			);
		} elseif ( $date_from ) {
			$orders = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE customer_id=%d AND created_at >= %s ORDER BY created_at DESC,id DESC LIMIT %d OFFSET %d',
					$orders_table, $customer_id, $date_from . ' 00:00:00', $per_page, $offset
				), ARRAY_A
			);
		} elseif ( $date_to ) {
			$orders = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE customer_id=%d AND created_at <= %s ORDER BY created_at DESC,id DESC LIMIT %d OFFSET %d',
					$orders_table, $customer_id, $date_to . ' 23:59:59', $per_page, $offset
				), ARRAY_A
			);
		} else {
			$orders = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE customer_id=%d ORDER BY created_at DESC,id DESC LIMIT %d OFFSET %d',
					$orders_table, $customer_id, $per_page, $offset
				), ARRAY_A
			);
		}
		$rows         = '';
		foreach ( $orders as $order ) {
			$delivery = $order['delivery_date'] ? strtotime( $order['delivery_date'] . ' 00:00:00' ) : 0;
			$can_edit = in_array( $order['status'], $editable, true )
				&& 'next_available' !== ( $order['delivery_schedule'] ?? '' )
				&& ( ! $delivery || $delivery > $cutoff );
			$print = wp_nonce_url(
				admin_url( 'admin-post.php?action=growright_lite_print_order&order_id=' . (int) $order['id'] ),
				'growright_lite_print_order_' . (int) $order['id']
			);
			$links = '<a target="_blank" href="' . esc_url( $print ) . '">Print order</a>';
			if ( $can_edit ) {
				$links = '<a href="' . esc_url(
					add_query_arg(
						array(
							'growright_lite_customer'   => $customer_id,
							'growright_lite_edit_order' => (int) $order['id'],
						),
						$edit_page
					)
				) . '">Edit order</a> · ' . $links;
			}
			$rows .= '<tr><td>' . esc_html( $order['order_number'] ) . '</td><td>' .
				esc_html( wp_date( get_option( 'date_format' ), strtotime( $order['created_at'] ) ) ) .
				'</td><td>' . esc_html( ucwords( $order['status'] ) ) . '</td><td>' .
				esc_html( $order['requested_date'] ?: 'Not set' ) . '</td><td>' .
				wp_kses_post( $links ) . '</td></tr>';
		}
		if ( ! $rows ) {
			$rows = '<tr><td colspan="5">No orders found.</td></tr>';
		}

		$filter_args = array( 'growright_lite_customer' => $customer_id, 'growright_lite_customer_view' => 'orders' );
		$filter = '<form class="gr-order-filters" method="get">' .
			'<input type="hidden" name="growright_lite_customer" value="' . esc_attr( $customer_id ) . '">' .
			'<input type="hidden" name="growright_lite_customer_view" value="orders">' .
			'<label>From <input type="date" name="growright_lite_date_from" value="' . esc_attr( $date_from ) . '"></label>' .
			'<label>To <input type="date" name="growright_lite_date_to" value="' . esc_attr( $date_to ) . '"></label>' .
			'<label>Per page <select name="growright_lite_per_page">';
		foreach ( $allowed_per_page as $size ) {
			$filter .= '<option value="' . esc_attr( $size ) . '" ' . selected( $per_page, $size, false ) . '>' . esc_html( $size ) . '</option>';
		}
		$filter .= '</select></label><button type="submit">Apply</button></form>';

		$pagination = '';
		if ( $pages > 1 ) {
			$pagination = '<nav class="gr-pagination">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$pagination .= '<a class="' . ( $i === $page ? 'active' : '' ) . '" href="' .
					esc_url( add_query_arg( $filter_args + array(
						'growright_lite_date_from'   => $date_from,
						'growright_lite_date_to'     => $date_to,
						'growright_lite_per_page'    => $per_page,
						'growright_lite_orders_page' => $i,
					) ) ) . '">' . esc_html( $i ) . '</a>';
			}
			$pagination .= '</nav>';
		}

		return '<div class="gr-portal gr-dashboard"><h2>' . esc_html( $heading ) . '</h2>' .
			$tabs . $subtabs .
			'<div class="gr-order-list-head"><a class="gr-submit" href="' . esc_url( $create ) . '">Create Order</a></div>' .
			$filter .
			'<div class="gr-table-wrap"><table><thead><tr><th>Order</th><th>Placed</th><th>Status</th><th>Requested</th><th>Actions</th></tr></thead><tbody>' .
			$rows . '</tbody></table></div>' . $pagination . '</div>';
	}

	public function customer_document_upload():void{if(!is_user_logged_in())auth_redirect();$customer_id=absint(wp_unslash($_POST['customer_id']??0));$requirement_id=absint(wp_unslash($_POST['requirement_id']??0));check_admin_referer('growright_lite_customer_document_'.$customer_id.'_'.$requirement_id);global$wpdb;$access=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE customer_id=%d AND user_id=%d AND access_role='account'",GroWright_Lite_DB::table('customer_users'),$customer_id,get_current_user_id()));$requirement=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d AND active=1',GroWright_Lite_DB::table('document_requirements'),$requirement_id),ARRAY_A);if(!$access||!$requirement)wp_die('Access denied.');if(empty($_FILES['document']['name']))wp_die('Choose a document.');require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';$attachment=media_handle_upload('document',0);if(is_wp_error($attachment))wp_die(esc_html($attachment->get_error_message()));$expires=(int)$requirement['expiration_days']?wp_date('Y-m-d',time()+(int)$requirement['expiration_days']*DAY_IN_SECONDS):'';$now=current_time('mysql');$table=GroWright_Lite_DB::table('customer_documents');$wpdb->query($wpdb->prepare("INSERT INTO %i (customer_id,requirement_id,attachment_id,expires_at,uploaded_by,created_at,updated_at) VALUES (%d,%d,%d,NULLIF(%s,''),%d,%s,%s) ON DUPLICATE KEY UPDATE attachment_id=VALUES(attachment_id),expires_at=VALUES(expires_at),uploaded_by=VALUES(uploaded_by),updated_at=VALUES(updated_at)",$table,$customer_id,$requirement_id,$attachment,$expires,get_current_user_id(),$now,$now));$redirect=wp_validate_redirect(esc_url_raw(wp_unslash($_POST['redirect_to']??'')),get_permalink());wp_safe_redirect(add_query_arg('document_uploaded',1,$redirect));exit;}

	public function availability_markup(string $h='Current Availability'):string{wp_enqueue_style('growright-lite-portal');wp_enqueue_script('growright-lite-portal');return '<div class="gr-portal" data-mode="availability"><div class="gr-portal-head"><h2>'.esc_html($h).'</h2><button type="button" class="gr-print-availability">Print Availability</button></div><label class="gr-image-toggle"><input type="checkbox" class="gr-show-images"> Show product images</label>'.$this->order_browser_controls().'<div class="gr-message">Loading availability…</div><div class="gr-catalog"></div></div>';}
	public function portal_markup( string $h = 'Create Order' ): string {
		$s = get_option( 'growright_lite_settings', array() );
		$self_registration = ! empty( $s['customer_self_registration'] );
		$guest_checkout = ! empty( $s['customer_guest_checkout'] );
		$logged_in = is_user_logged_in();
		$has_ordering_account = false;

		if ( $logged_in ) {
			global $wpdb;
			$has_ordering_account = (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT u.id FROM %i u JOIN %i c ON c.id=u.customer_id WHERE u.user_id=%d AND u.access_role='ordering' AND c.active=1 LIMIT 1",
					GroWright_Lite_DB::table( 'customer_users' ),
					GroWright_Lite_DB::table( 'customers' ),
					get_current_user_id()
				)
			);
		}

		if ( ! $logged_in && ! $guest_checkout ) {
			$links = '<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a>';
			if ( $self_registration ) {
				$links .= ' or <a href="' . esc_url( wp_registration_url() ) . '">register</a>';
			}
			return '<div class="gr-portal"><p>Please ' . $links . ' to place an order.</p></div>';
		}

		if ( $logged_in && ! $has_ordering_account && ! $self_registration ) {
			return '<div class="gr-portal"><p>Your login does not have ordering permission. Contact the nursery to connect your account.</p></div>';
		}

		wp_enqueue_style( 'growright-lite-portal' );
		wp_enqueue_script( 'growright-lite-portal' );
		$edit = absint( wp_unslash( $_GET['growright_lite_edit_order'] ?? 0 ) );
		$notice = '';
		if ( ! $logged_in ) {
			$notice = '<div class="gr-checkout-access-note">Checking out as a guest. <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Log in</a>' . ( $self_registration ? ' or <a href="' . esc_url( wp_registration_url() ) . '">register</a>' : '' ) . ' to keep account access to future orders.</div>';
		} elseif ( ! $has_ordering_account ) {
			$notice = '<div class="gr-checkout-access-note">Complete your customer details below. Your GroWright customer account will be created and linked to this WordPress login when you submit the order.</div>';
		}

		return '<div class="gr-portal" data-mode="order" data-edit-order="' . esc_attr( $edit ) . '" data-logged-in="' . ( $logged_in ? '1' : '0' ) . '">' . $notice .
			'<div class="gr-portal-head"><div><h2>' . esc_html( $edit ? 'Edit Order' : $h ) . '</h2><p>Live wholesale availability</p></div><div class="gr-order-head-actions"><span class="gr-cart-timer" hidden></span><label class="gr-image-toggle"><input type="checkbox" class="gr-show-images"> Show product images</label></div></div>' .
			'<section class="gr-order-step gr-catalog-step">' . $this->order_browser_controls() . '<div class="gr-message">Loading availability…</div><div class="gr-catalog"></div><div class="gr-order-step-actions"><button type="button" class="gr-submit gr-view-cart">View Cart <span class="gr-cart-count">(0)</span></button></div></section>' .
			'<section class="gr-order-step gr-cart-step" hidden><div class="gr-cart">' .
			'<div class="gr-checkout-grid"><section class="gr-checkout-customer"><h3>Customer Details</h3><p class="gr-customer-help">These details are saved with your customer record when the order is submitted.</p><label class="gr-customer-account-wrap">Customer Account<select class="gr-customer" disabled><option value="">New customer</option></select></label><div class="gr-customer-fields"><label>Company / Customer Name<input class="gr-customer-name" autocomplete="organization" required></label><label>Email<input class="gr-customer-email" type="email" autocomplete="email" required></label><label>Phone<input class="gr-customer-phone" type="tel" autocomplete="tel"></label><label>Billing Address<textarea class="gr-customer-billing" autocomplete="billing street-address"></textarea></label><label>Shipping Address<textarea class="gr-customer-shipping" autocomplete="shipping street-address" required></textarea></label></div></section>' .
			'<section class="gr-checkout-order"><h3>Order Details</h3><div class="gr-order-meta"><label>PO Number<input class="gr-po"></label><label>Requested Date<select class="gr-date" disabled><option value="">Delivery date will be scheduled</option></select><small class="gr-date-help"></small></label></div><label>Order Notes<textarea class="gr-notes"></textarea></label></section></div>' .
			'<div class="gr-cart-heading"><div><h3>Your Cart</h3><small>Estimated total</small></div><strong class="gr-cart-total">$0.00</strong></div><div class="gr-cart-warning" hidden>Item quantities changed for some products when this cart was restored. Needs attention items are listed first and will submit at the available quantity.</div><div class="gr-cart-lines">No items selected.</div><div class="gr-cart-actions"><button type="button" class="gr-cart-back">Continue Shopping</button><button type="button" class="gr-submit gr-order-submit">' . ( $edit ? 'Update Order' : 'Submit Order' ) . '</button></div></div></section></div>';
	}
	private function order_browser_controls():string{$o='<option value="none">None</option><option value="name">Name</option><option value="category">Category</option><option value="size">Size</option>';return '<div class="gr-order-browser"><div class="gr-order-filters"><label>Search by title<input type="search" class="gr-search"></label><label>Category<select class="gr-category-filter"><option value="">All categories</option></select></label><label>Size<select class="gr-size-filter"><option value="">All sizes</option></select></label><label>Stock status<select class="gr-stock-filter"><option value="all">All</option><option value="in">In stock</option><option value="out">Out of stock</option></select></label></div><div class="gr-order-sorts"><label>First sort<select class="gr-sort" data-level="0">'.$o.'</select></label><label>Second sort<select class="gr-sort" data-level="1">'.$o.'</select></label><label>Third sort<select class="gr-sort" data-level="2">'.$o.'</select></label></div></div>';}
}
