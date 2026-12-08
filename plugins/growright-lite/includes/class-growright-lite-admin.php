<?php
defined( 'ABSPATH' ) || exit;

// GroWright Lite stores operational data in plugin-owned custom tables. Direct queries are intentional,
// request-scoped, and must reflect current inventory/order state rather than an object cache.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// Read-only admin GET parameters select views and filters; every mutating handler verifies a nonce.
// phpcs:disable WordPress.Security.NonceVerification.Recommended

final class GroWright_Lite_Admin {
	private array $pages = array(
		'dashboard' => 'Dashboard', 'customers' => 'Customers', 'products' => 'Products',
		'inventory' => 'Inventory', 'orders' => 'Orders', 'settings' => 'Settings',
	);

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_menu' ), 80 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_growright_lite_save', array( $this, 'save' ) );
		add_action( 'admin_post_growright_lite_delete', array( $this, 'delete' ) );
		add_action( 'admin_post_growright_lite_admin_order', array( $this, 'admin_order_save' ) );
		add_action( 'admin_post_growright_lite_settings_save', array( $this, 'settings_save' ) );
		add_action( 'admin_post_growright_lite_pull_orders', array( $this, 'pull_orders' ) );
		add_action( 'admin_post_growright_lite_print_order', array( $this, 'print_order' ) );
		add_action( 'admin_post_growright_lite_order_pending', array( $this, 'order_pending' ) );
		add_action( 'wp_ajax_growright_lite_save_order_sort', array( $this, 'save_order_sort' ) );
		add_action( 'wp_ajax_growright_lite_order_products', array( $this, 'order_products' ) );
		add_action( 'wp_ajax_growright_lite_order_dates', array( $this, 'order_dates' ) );
		add_action( 'wp_ajax_growright_lite_inventory_bin_save', array( $this, 'inventory_bin_save' ) );
		add_action( 'wp_ajax_growright_lite_admin_cart', array( $this, 'admin_cart' ) );
		add_action( 'wp_ajax_growright_lite_delivery_save', array( $this, 'delivery_save' ) );
		add_action( 'wp_ajax_growright_lite_sort_terms', array( $this, 'sort_terms' ) );
		add_action( 'wp_ajax_growright_lite_user_search', array( $this, 'user_search' ) );
		add_action( 'wp_ajax_growright_lite_route_search', array( $this, 'route_search' ) );
		add_filter( 'manage_users_columns', array( $this, 'user_columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'user_column_value' ), 10, 3 );
	}

	public function menu(): void {
		add_menu_page( 'GroWright Lite', 'GroWright Lite', 'manage_growright_lite', 'growright-lite', array( $this, 'render' ), 'dashicons-palmtree', 81 );
		foreach ( $this->pages as $slug => $label ) {
			$menu_slug = 'dashboard' === $slug ? 'growright-lite' : 'growright-lite-' . $slug;
			add_submenu_page( 'growright-lite', 'GroWright Lite ' . $label, $label, 'manage_growright_lite', $menu_slug, array( $this, 'render' ) );
		}
	}

	public function admin_bar_menu( WP_Admin_Bar $admin_bar ): void {
		if ( ! current_user_can( 'manage_growright_lite' ) ) return;
		$admin_bar->add_node( array( 'id' => 'growright-lite', 'title' => 'GroWright Lite', 'href' => admin_url( 'admin.php?page=growright-lite' ) ) );
		foreach ( $this->pages as $slug => $label ) {
			$url = 'dashboard' === $slug ? admin_url( 'admin.php?page=growright-lite' ) : admin_url( 'admin.php?page=growright-lite-' . $slug );
			$admin_bar->add_node( array( 'id' => 'growright-lite-' . $slug, 'parent' => 'growright-lite', 'title' => esc_html( $label ), 'href' => $url ) );
		}
	}

	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, 'growright-lite' ) ) return;
		wp_enqueue_style( 'growright-lite-admin', GROWRIGHT_LITE_URL . 'assets/admin.css', array(), GROWRIGHT_LITE_VERSION );
		add_thickbox();
		wp_enqueue_media();
		wp_enqueue_script( 'growright-lite-admin', GROWRIGHT_LITE_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), GROWRIGHT_LITE_VERSION, true );
		$settings=get_option('growright_lite_settings',array());wp_localize_script( 'growright-lite-admin', 'GroWrightLiteAdmin', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'api' => rest_url( 'growright-lite/v1/' ), 'restNonce' => wp_create_nonce( 'wp_rest' ), 'nonce' => wp_create_nonce( 'growright_lite_admin_ajax' ), 'currency' => get_option( 'woocommerce_currency_symbol', '$' ), 'orderSort' => $this->order_sort_preferences(), 'allowOutOfStock' => !empty($settings['admin_allow_out_of_stock']) ) );
	}

	private function section(): string {
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? 'growright-lite' ) );
		return 'growright-lite' === $page ? 'dashboard' : str_replace( 'growright-lite-', '', $page );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_growright_lite' ) ) wp_die( esc_html__( 'Access denied.', 'growright-lite' ) );
		$section = $this->section();
		echo '<div class="wrap growright"><div class="gr-head"><div><h1>GroWright Lite</h1><p>Core nursery operations for customers, products, inventory, and orders.</p></div><span class="gr-version">v' . esc_html( GROWRIGHT_LITE_VERSION ) . '</span></div>';
		if ( isset( $_GET['gr_notice'] ) ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['gr_notice'] ) ) ) . '</p></div>';
		if ( 'dashboard' === $section ) $this->dashboard();
		elseif ( 'customers' === $section ) { $tab=sanitize_key(wp_unslash($_GET['tab']??'customers'));$this->crud_page(in_array($tab,array('customers','routes'),true)?$tab:'customers'); }
		elseif ( 'products' === $section ) { $tab=sanitize_key(wp_unslash($_GET['tab']??'products'));$this->crud_page(in_array($tab,array('products','categories','sizes'),true)?$tab:'products'); }
		elseif ( 'inventory' === $section ) $this->inventory();
		elseif ( 'orders' === $section ) { $tab=sanitize_key(wp_unslash($_GET['tab']??'orders'));if('create'===$tab)$this->create_order_page();elseif('edit'===$tab)$this->edit_order_page(absint(wp_unslash($_GET['order_id']??0)));else$this->orders($tab); }
		elseif ( 'settings' === $section ) $this->settings();
		echo '</div>';
	}

	private function dashboard(): void {
		global $wpdb;
		$cards = array(
			'Active Products' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE active=1', GroWright_Lite_DB::table( 'products' ) ) ),
			'Units Available' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(quantity),0) FROM %i', GroWright_Lite_DB::table( 'inventory_bins' ) ) ),
			'Open Orders' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status NOT IN ('delivered','cancelled')", GroWright_Lite_DB::table( 'orders' ) ) ),
			'Active Customers' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE active=1', GroWright_Lite_DB::table( 'customers' ) ) ),
		);
		echo '<div class="gr-cards">'; foreach ( $cards as $k=>$v ) echo '<div class="gr-card"><span>'.esc_html($k).'</span><strong>'.esc_html(number_format_i18n($v)).'</strong></div>'; echo '</div>';
		echo '<div class="gr-panel"><h2>Quick start</h2><div class="gr-actions"><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=growright-lite-products&action=new')).'">Add product</a><a class="button" href="'.esc_url(admin_url('admin.php?page=growright-lite-customers&action=new')).'">Add customer</a><a class="button" href="'.esc_url(admin_url('admin.php?page=growright-lite-orders&tab=create')).'">Create order</a></div><p>Add the <strong>GroWright Lite Customer Portal</strong> or <strong>GroWright Lite Availability</strong> block to any WordPress page.</p></div>';
	}

	private function schema( string $type ): array {
		return array(
			'products'=>array('sku'=>'SKU','common_name'=>'Common Name','botanical_name'=>'Botanical Name','category'=>'Category','size'=>'Size','image_id'=>'Product Image','units_per_case'=>'Retail Units','wholesale_price'=>'Wholesale Price','retail_price'=>'Retail Price','cost'=>'Cost','active'=>'Active'),
			'categories'=>array('name'=>'Category Name','slug'=>'Slug','sort_order'=>'Sort Order','active'=>'Active'),
			'sizes'=>array('name'=>'Size Name','slug'=>'Slug','sort_order'=>'Sort Order','group_price'=>'Group Price','base_cost'=>'Base Cost','active'=>'Active'),
			'customers'=>array('name'=>'Company Name','email'=>'Email','phone'=>'Phone','billing_address'=>'Billing Address','shipping_address'=>'Shipping Address','route_id'=>'Delivery Route','active'=>'Active'),
			'routes'=>array('name'=>'Route Name','delivery_days'=>'Delivery Days','frequency'=>'Frequency','schedule_anchor'=>'Biweekly Start Date','active'=>'Active'),
		)[$type];
	}

	private function table_for( string $type ): string { return $type; }
	private function label_for( string $type ): string { return array( 'categories'=>'Categories', 'sizes'=>'Sizes', 'routes'=>'Delivery Routes' )[$type] ?? $this->pages[$type]; }
	private function list_url( string $type ): string { if(in_array($type,array('categories','sizes'),true))return admin_url('admin.php?page=growright-lite-products&tab='.$type);if('routes'===$type)return admin_url('admin.php?page=growright-lite-customers&tab=routes');return admin_url('admin.php?page=growright-lite-'.$type); }
	private function product_tabs( string $active ): void { echo '<nav class="nav-tab-wrapper gr-product-tabs">';foreach(array('products'=>'Products','categories'=>'Categories','sizes'=>'Sizes')as$key=>$label)echo '<a class="nav-tab '.($active===$key?'nav-tab-active':'').'" href="'.esc_url($this->list_url($key)).'">'.esc_html($label).'</a>';echo '</nav>'; }
	private function customer_tabs( string $active ): void { echo '<nav class="nav-tab-wrapper gr-product-tabs">';foreach(array('customers'=>'Customers','routes'=>'Delivery Routes')as$key=>$label)echo '<a class="nav-tab '.($active===$key?'nav-tab-active':'').'" href="'.esc_url($this->list_url($key)).'">'.esc_html($label).'</a>';echo '</nav>'; }
	private function delivery_day_names( string $days ): string { $names=array('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday');$out=array();foreach(array_filter(explode(',',$days),fn($v)=>''!==$v)as$day){$index=(int)$day;if(isset($names[$index]))$out[]=$names[$index];}return implode(', ',$out); }
	private function list_sort_preferences( string $type ): array {
		$key = 'growright_lite_' . $type . '_sort';
		if ( isset( $_GET['gr_sort1'] ) ) {
			$sorts = array();
			for ( $i = 1; $i <= 3; $i++ ) {
				$sorts[] = sanitize_key( wp_unslash( $_GET[ 'gr_sort' . $i ] ?? 'none' ) );
			}
		} else {
			$sorts = get_user_meta( get_current_user_id(), $key, true );
			if ( ! is_array( $sorts ) ) {
				$sorts = array( 'name', 'none', 'none' );
			}
		}
		return array_pad( array_slice( $sorts, 0, 3 ), 3, 'none' );
	}

	private function list_filters( string $type ): void {
		global $wpdb;
		$page        = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
		$search      = sanitize_text_field( wp_unslash( $_GET['gr_search'] ?? '' ) );
		$active      = sanitize_text_field( wp_unslash( $_GET['gr_active'] ?? ( 'customers' === $type ? '1' : 'all' ) ) );
		$saved_sorts = in_array( $type, array( 'products', 'inventory' ), true )
			? $this->list_sort_preferences( $type )
			: array( 'name', 'none', 'none' );

		echo '<form class="gr-list-filters" method="get"><input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		if ( isset( $_GET['tab'] ) ) {
			echo '<input type="hidden" name="tab" value="' . esc_attr( sanitize_key( wp_unslash( $_GET['tab'] ) ) ) . '">';
		}
		echo '<label>Search<input type="search" name="gr_search" value="' . esc_attr( $search ) . '" placeholder="' .
			esc_attr( 'customers' === $type ? 'Company, email, phone, or address' : 'Product title, botanical name, or SKU' ) .
			'"></label>';

		if ( in_array( $type, array( 'products', 'inventory' ), true ) ) {
			foreach ( array( 'category' => 'Category', 'size' => 'Size' ) as $key => $label ) {
				$values = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT %i FROM %i WHERE %i<>'' ORDER BY %i",
						$key,
						GroWright_Lite_DB::table( 'products' ),
						$key,
						$key
					)
				);
				$current = sanitize_text_field( wp_unslash( $_GET[ 'gr_' . $key ] ?? '' ) );
				echo '<label>' . esc_html( $label ) . '<select name="gr_' . esc_attr( $key ) . '"><option value="">All ' . esc_html( $label ) . 's</option>';
				foreach ( $values as $value ) {
					echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $value ) . '</option>';
				}
				echo '</select></label>';
			}
			$stock = sanitize_key( wp_unslash( $_GET['gr_stock'] ?? 'all' ) );
			echo '<label>Stock status<select name="gr_stock"><option value="all" ' . selected( $stock, 'all', false ) . '>All</option><option value="in" ' .
				selected( $stock, 'in', false ) . '>In stock</option><option value="out" ' . selected( $stock, 'out', false ) . '>Out of stock</option></select></label>';
		}

		if ( 'customers' === $type ) {
			$routes = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id,name FROM %i ORDER BY name',
					GroWright_Lite_DB::table( 'routes' )
				)
			);
			$route_filter = sanitize_text_field( wp_unslash( $_GET['gr_route'] ?? '' ) );
			echo '<label>Delivery Route<select name="gr_route"><option value="">All routes</option><option value="none" ' .
				selected( $route_filter, 'none', false ) . '>No route</option>';
			foreach ( $routes as $route ) {
				echo '<option value="' . esc_attr( $route->id ) . '" ' .
					selected( $route_filter, (string) $route->id, false ) . '>' . esc_html( $route->name ) . '</option>';
			}
			echo '</select></label>';
		}

		echo '<label>Active<select name="gr_active"><option value="all" ' . selected( $active, 'all', false ) . '>All</option><option value="1" ' .
			selected( $active, '1', false ) . '>Active</option><option value="0" ' . selected( $active, '0', false ) . '>Inactive</option></select></label>';

		if ( in_array( $type, array( 'products', 'inventory' ), true ) ) {
			foreach ( array( 1 => 'First sort', 2 => 'Second sort', 3 => 'Third sort' ) as $level => $label ) {
				$selected_sort = sanitize_key( wp_unslash( $_GET[ 'gr_sort' . $level ] ?? $saved_sorts[ $level - 1 ] ) );
				echo '<label>' . esc_html( $label ) . '<select name="gr_sort' . esc_attr( $level ) . '"><option value="none" ' .
					selected( $selected_sort, 'none', false ) . '>None</option><option value="name" ' .
					selected( $selected_sort, 'name', false ) . '>Name</option><option value="category" ' .
					selected( $selected_sort, 'category', false ) . '>Category</option><option value="size" ' .
					selected( $selected_sort, 'size', false ) . '>Size</option></select></label>';
			}
		}

		echo '<button class="button button-primary">Apply</button><a class="button" href="' .
			esc_url( admin_url( 'admin.php?page=' . $page . ( 'products' === $type ? '&tab=products' : '' ) ) ) .
			'">Reset</a></form>';
	}

	private function crud_page( string $type ): void {
		global $wpdb;
		$table  = GroWright_Lite_DB::table( $this->table_for( $type ) );
		$schema = $this->schema( $type );
		$id     = absint( wp_unslash( $_GET['id'] ?? 0 ) );
		$action = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) );

		if ( in_array( $type, array( 'products', 'categories', 'sizes' ), true ) ) {
			$this->product_tabs( $type );
		}
		if ( in_array( $type, array( 'customers', 'routes' ), true ) ) {
			$this->customer_tabs( $type );
		}

		if ( 'new' === $action || ( 'edit' === $action && $id ) ) {
			$row = $id
				? $wpdb->get_row(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE id=%d',
						$table,
						$id
					),
					ARRAY_A
				)
				: array();
			$this->form( $type, $schema, $row );
			return;
		}

		if ( 'products' === $type ) {
			$search   = sanitize_text_field( wp_unslash( $_GET['gr_search'] ?? '' ) );
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$active   = sanitize_text_field( wp_unslash( $_GET['gr_active'] ?? 'all' ) );
			$active   = in_array( $active, array( '0', '1', 'all' ), true ) ? $active : 'all';
			$category = sanitize_text_field( wp_unslash( $_GET['gr_category'] ?? '' ) );
			$size     = sanitize_text_field( wp_unslash( $_GET['gr_size'] ?? '' ) );
			$stock    = sanitize_key( wp_unslash( $_GET['gr_stock'] ?? 'all' ) );
			$stock    = in_array( $stock, array( 'all', 'in', 'out' ), true ) ? $stock : 'all';
			$bins     = GroWright_Lite_DB::table( 'inventory_bins' );

			$saved_sorts = $this->list_sort_preferences( 'products' );
			$map = array( 'name' => 'common_name', 'category' => 'category', 'size' => 'size' );
			$sort_columns = array();
			for ( $level = 1; $level <= 3; $level++ ) {
				$sort = sanitize_key( wp_unslash( $_GET[ 'gr_sort' . $level ] ?? $saved_sorts[ $level - 1 ] ) );
				if ( 'none' === $sort ) {
					break;
				}
				if ( isset( $map[ $sort ] ) && ! in_array( $map[ $sort ], $sort_columns, true ) ) {
					$sort_columns[] = $map[ $sort ];
				}
			}

			if ( $sort_columns ) {
				$sort_columns = array_pad( $sort_columns, 3, 'id' );
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT t.* FROM %i t
						 WHERE (%s='' OR (t.common_name LIKE %s OR t.botanical_name LIKE %s OR t.sku LIKE %s))
						 AND (%s='all' OR t.active=%d)
						 AND (%s='' OR t.category=%s)
						 AND (%s='' OR t.size=%s)
						 AND (%s='all'
						      OR (%s='in' AND (SELECT COALESCE(SUM(quantity),0) FROM %i WHERE product_id=t.id)>0)
						      OR (%s='out' AND (SELECT COALESCE(SUM(quantity),0) FROM %i WHERE product_id=t.id)<=0))
						 ORDER BY %i,%i,%i LIMIT 250",
						$table,
						$search, $like, $like, $like,
						$active, ( '1' === $active ? 1 : 0 ),
						$category, $category,
						$size, $size,
						$stock, $stock, $bins, $stock, $bins,
						$sort_columns[0], $sort_columns[1], $sort_columns[2]
					),
					ARRAY_A
				);
			} else {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT t.* FROM %i t
						 WHERE (%s='' OR (t.common_name LIKE %s OR t.botanical_name LIKE %s OR t.sku LIKE %s))
						 AND (%s='all' OR t.active=%d)
						 AND (%s='' OR t.category=%s)
						 AND (%s='' OR t.size=%s)
						 AND (%s='all'
						      OR (%s='in' AND (SELECT COALESCE(SUM(quantity),0) FROM %i WHERE product_id=t.id)>0)
						      OR (%s='out' AND (SELECT COALESCE(SUM(quantity),0) FROM %i WHERE product_id=t.id)<=0))
						 ORDER BY t.id DESC LIMIT 250",
						$table,
						$search, $like, $like, $like,
						$active, ( '1' === $active ? 1 : 0 ),
						$category, $category,
						$size, $size,
						$stock, $stock, $bins, $stock, $bins
					),
					ARRAY_A
				);
			}
		} elseif ( 'customers' === $type ) {
			$search = sanitize_text_field( wp_unslash( $_GET['gr_search'] ?? '' ) );
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$active = sanitize_text_field( wp_unslash( $_GET['gr_active'] ?? '1' ) );
			$active = in_array( $active, array( '0', '1', 'all' ), true ) ? $active : '1';
			$route_filter = sanitize_text_field( wp_unslash( $_GET['gr_route'] ?? '' ) );
			$route_mode = 'all';
			$route_id = 0;
			if ( 'none' === $route_filter ) {
				$route_mode = 'none';
			} elseif ( ctype_digit( $route_filter ) ) {
				$route_mode = 'id';
				$route_id = (int) $route_filter;
			}
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT t.* FROM %i t
					 WHERE (%s='' OR (t.name LIKE %s OR t.email LIKE %s OR t.phone LIKE %s OR t.billing_address LIKE %s OR t.shipping_address LIKE %s))
					 AND (%s='all' OR t.active=%d)
					 AND (%s='all' OR (%s='none' AND t.route_id IS NULL) OR (%s='id' AND t.route_id=%d))
					 ORDER BY t.name LIMIT 250",
					$table,
					$search, $like, $like, $like, $like, $like,
					$active, ( '1' === $active ? 1 : 0 ),
					$route_mode, $route_mode, $route_mode, $route_id
				),
				ARRAY_A
			);
		} elseif ( in_array( $type, array( 'categories', 'sizes' ), true ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT t.* FROM %i t ORDER BY t.sort_order,t.name LIMIT 250', $table ),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT t.* FROM %i t ORDER BY t.id DESC LIMIT 250', $table ),
				ARRAY_A
			);
		}

		echo '<div class="gr-toolbar"><div><h2>' . esc_html( $this->label_for( $type ) ) . '</h2>' .
			( in_array( $type, array( 'categories', 'sizes' ), true ) ? '<p>Drag rows to change the dropdown order.</p>' : '' ) .
			'</div><a class="button button-primary" href="' . esc_url( add_query_arg( 'action', 'new' ) ) . '">Add New</a></div>';
		if ( in_array( $type, array( 'products', 'customers' ), true ) ) {
			$this->list_filters( $type );
		}
		echo '<div class="gr-table-wrap"><table class="widefat striped ' .
			( in_array( $type, array( 'categories', 'sizes' ), true ) ? 'gr-sortable-terms' : '' ) .
			'"><thead><tr>';

		$shown = array_slice( $schema, 0, 5, true );
		if ( isset( $schema['active'] ) && ! isset( $shown['active'] ) ) {
			$shown['active'] = $schema['active'];
		}
		if ( in_array( $type, array( 'categories', 'sizes' ), true ) ) {
			echo '<th class="gr-handle-col"></th>';
		}
		foreach ( $shown as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>';
		}
		echo '<th>Actions</th></tr></thead><tbody data-type="' . esc_attr( $type ) . '">';

		foreach ( $rows as $row ) {
			echo '<tr data-id="' . esc_attr( $row['id'] ) . '">';
			if ( in_array( $type, array( 'categories', 'sizes' ), true ) ) {
				echo '<td class="gr-drag-handle"><span class="dashicons dashicons-menu"></span></td>';
			}
			foreach ( array_keys( $shown ) as $key ) {
				$value = $row[ $key ] ?? '';
				if ( 'active' === $key ) {
					$value = (int) $value ? 'Yes' : 'No';
				}
				if ( 'routes' === $type && 'delivery_days' === $key ) {
					$value = $this->delivery_day_names( (string) $value );
				}
				if ( 'routes' === $type && 'frequency' === $key ) {
					$value = ucfirst( (string) $value );
				}
				echo '<td>' . esc_html( $value ) . '</td>';
			}
			$delete_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=growright_lite_delete&type=' . rawurlencode( $type ) . '&id=' . (int) $row['id'] ),
				'growright_lite_delete_' . (int) $row['id']
			);
			echo '<td><a href="' . esc_url( add_query_arg( array( 'action' => 'edit', 'id' => $row['id'] ) ) ) .
				'">Edit</a> · <a class="gr-delete" href="' . esc_url( $delete_url ) . '">Delete</a></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="6">No records yet.</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private function form(string $type,array $schema,array $row):void{
		global $wpdb;$choices=array();
		if('products'===$type){$choices['category']=$wpdb->get_col($wpdb->prepare('SELECT name FROM %i WHERE active=1 ORDER BY sort_order,name',GroWright_Lite_DB::table('categories')));$choices['size']=$wpdb->get_col($wpdb->prepare('SELECT name FROM %i WHERE active=1 ORDER BY sort_order,name',GroWright_Lite_DB::table('sizes')));}
		echo '<div class="gr-panel"><h2>'.esc_html(($row?'Edit ':'Add ').$this->label_for($type)).'</h2><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="growright_lite_save"><input type="hidden" name="type" value="'.esc_attr($type).'"><input type="hidden" name="id" value="'.esc_attr($row['id']??0).'">';wp_nonce_field('growright_lite_save_'.$type);echo '<div class="gr-form-grid">';
		foreach($schema as$key=>$label){$v=$row[$key]??('active'===$key?1:'');$textarea=str_contains($key,'address')||'notes'===$key;echo '<label><span>'.esc_html($label).'</span>';
			if('customers'===$type&&'route_id'===$key){$route=$v?$wpdb->get_row($wpdb->prepare('SELECT id,name FROM %i WHERE id=%d',GroWright_Lite_DB::table('routes'),(int)$v)):false;echo '<input type="hidden" class="gr-route-id" name="data[route_id]" value="'.esc_attr($v).'"><input type="search" class="gr-route-search" autocomplete="off" placeholder="Search route name" value="'.esc_attr($route?$route->name:'').'"><div class="gr-route-results"></div><small class="gr-route-selected">'.($route?'Selected: '.esc_html($route->name):'No route selected.').'</small>';
			}elseif('routes'===$type&&'delivery_days'===$key){$selected=array_filter(explode(',',(string)$v));echo '<span class="gr-day-options">';foreach(array('0'=>'Sunday','1'=>'Monday','2'=>'Tuesday','3'=>'Wednesday','4'=>'Thursday','5'=>'Friday','6'=>'Saturday')as$day=>$name)echo '<label><input type="checkbox" name="data[delivery_days][]" value="'.esc_attr($day).'" '.checked(in_array($day,$selected,true),true,false).'> '.esc_html($name).'</label>';echo '</span>';
			}elseif('routes'===$type&&'frequency'===$key){echo '<select name="data[frequency]"><option value="weekly" '.selected($v?:'weekly','weekly',false).'>Weekly</option><option value="biweekly" '.selected($v,'biweekly',false).'>Biweekly</option></select>';
			}elseif('routes'===$type&&'schedule_anchor'===$key){echo '<input type="date" name="data[schedule_anchor]" value="'.esc_attr($v).'"><small class="gr-field-help">For biweekly routes, choose any date in the first active delivery week.</small>';
			}elseif('image_id'===$key){$preview=$v?wp_get_attachment_image((int)$v,'thumbnail',false,array('class'=>'gr-media-preview')):'';echo '<input type="hidden" class="gr-media-id" name="data[image_id]" value="'.esc_attr($v).'"><span class="gr-media-preview-wrap">'.wp_kses_post($preview).'</span><span class="gr-media-actions"><button type="button" class="button gr-media-select">Choose Image</button> <button type="button" class="button-link-delete gr-media-remove">Remove</button></span>';
			}elseif(isset($choices[$key])){echo '<select name="data['.esc_attr($key).']" required><option value="">Select '.esc_html(strtolower($label)).'</option>';foreach($choices[$key]as$choice)echo '<option value="'.esc_attr($choice).'" '.selected($v,$choice,false).'>'.esc_html($choice).'</option>';echo '</select>';if(!$choices[$key])echo '<small class="gr-field-help">Create an active '.esc_html(strtolower($label)).' first.</small>';
			}elseif($textarea)echo '<textarea name="data['.esc_attr($key).']">'.esc_textarea($v).'</textarea>';
			elseif('active'===$key)echo '<select name="data[active]"><option value="1" '.selected($v,1,false).'>Yes</option><option value="0" '.selected($v,0,false).'>No</option></select>';
			else{$itype=str_ends_with($key,'date')?'date':(str_contains($key,'price')||str_contains($key,'quantity')||str_contains($key,'limit')||'cost'===$key||'sort_order'===$key?'number':'text');echo '<input type="'.esc_attr($itype).'" '.('number'===$itype?'step="0.01"':'').' name="data['.esc_attr($key).']" value="'.esc_attr($v).'">';}
			echo '</label>';}
		echo '</div>';
		if('customers'===$type){$connections=array();if(!empty($row['id'])){$links=GroWright_Lite_DB::table('customer_users');$connections=$wpdb->get_results($wpdb->prepare('SELECT cu.user_id,GROUP_CONCAT(cu.access_role) roles,u.display_name,u.user_email FROM %i cu JOIN %i u ON u.ID=cu.user_id WHERE cu.customer_id=%d GROUP BY cu.user_id,u.display_name,u.user_email ORDER BY u.display_name',$links,$wpdb->users,(int)$row['id']));}echo '<div class="gr-connections"><h3>WordPress User Access</h3><p>Connect one or more users and choose what each user may access.</p><div class="gr-user-picker"><input type="search" class="gr-user-search" autocomplete="off" placeholder="Search name, username, or email"><div class="gr-user-results"></div></div><div class="gr-connection-list">';foreach($connections as$connection){$roles=explode(',',$connection->roles);$this->connection_row((int)$connection->user_id,$connection->display_name,$connection->user_email,$roles);}echo '</div></div>';$requirements=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE active=1 ORDER BY name',GroWright_Lite_DB::table('document_requirements')),ARRAY_A);$uploaded=array();if(!empty($row['id']))foreach($wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE customer_id=%d',GroWright_Lite_DB::table('customer_documents'),(int)$row['id']),ARRAY_A)as$document)$uploaded[(int)$document['requirement_id']]=$document;echo '<div class="gr-connections"><h3>Customer Documents</h3><div class="gr-document-list">';foreach($requirements as$requirement){$document=$uploaded[(int)$requirement['id']]??array();$link=!empty($document['attachment_id'])?wp_get_attachment_link((int)$document['attachment_id'],'',false,true,'View current upload'):'';echo '<label><strong>'.esc_html($requirement['name']).'</strong><input type="file" name="customer_documents['.esc_attr($requirement['id']).']">'.($link?'<span>'.wp_kses_post($link).(!empty($document['expires_at'])?' · Expires '.esc_html($document['expires_at']):' · No expiration').'</span>':'<span>Not uploaded</span>').'</label>';}if(!$requirements)echo '<p>No active document requirements are configured in Settings → Customers.</p>';echo '</div></div>';}
		echo '<p><button class="button button-primary">Save</button> <a class="button" href="'.esc_url($this->list_url($type)).'">Cancel</a></p></form></div>';
	}

	private function connection_row(int $user_id,string $name,string $email,array $roles):void{echo '<div class="gr-connection-row" data-user-id="'.esc_attr($user_id).'"><div><strong>'.esc_html($name).'</strong><small>'.esc_html($email).'</small></div><label><input type="checkbox" name="connections['.esc_attr($user_id).'][]" value="account" '.checked(in_array('account',$roles,true),true,false).'> Account</label><label><input type="checkbox" name="connections['.esc_attr($user_id).'][]" value="ordering" '.checked(in_array('ordering',$roles,true),true,false).'> Ordering</label><button type="button" class="button-link-delete gr-remove-connection">Remove</button></div>';}

	public function save(): void {
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_die( 'Access denied' );
		}

		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		check_admin_referer( 'growright_lite_save_' . $type );

		$allowed = array( 'products', 'categories', 'sizes', 'customers', 'routes' );
		if ( ! in_array( $type, $allowed, true ) ) {
			wp_die( 'Invalid type' );
		}

		$raw = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? map_deep( wp_unslash( $_POST['data'] ), 'sanitize_textarea_field' ) : array();
		if ( 'routes' === $type && ! isset( $raw['delivery_days'] ) ) {
			$raw['delivery_days'] = array();
		}
		if ( 'routes' === $type && empty( $raw['schedule_anchor'] ) ) {
			$raw['schedule_anchor'] = current_time( 'Y-m-d' );
		}

		$data = array();
		foreach ( $raw as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_array( $value ) ) {
				$data[ $key ] = implode( ',', array_map( 'absint', $value ) );
			} else {
				$data[ $key ] = str_contains( $key, 'address' ) || 'notes' === $key
					? sanitize_textarea_field( $value )
					: sanitize_text_field( $value );
			}
		}

		if ( isset( $data['image_id'] ) ) {
			$data['image_id'] = absint( $data['image_id'] ) ?: null;
		}
		if ( 'sizes' === $type && array_key_exists( 'group_price', $data ) && '' === $data['group_price'] ) {
			$data['group_price'] = null;
		}
		if ( isset( $data['route_id'] ) ) {
			$data['route_id'] = absint( $data['route_id'] ) ?: null;
		}
		if ( in_array( $type, array( 'categories', 'sizes' ), true ) ) {
			$data['slug'] = sanitize_title( $data['slug'] ?: $data['name'] );
		}

		$now   = current_time( 'mysql' );
		$table = GroWright_Lite_DB::table( $this->table_for( $type ) );
		$id    = absint( wp_unslash( $_POST['id'] ?? 0 ) );
		if ( in_array( $type, array( 'products', 'categories', 'sizes', 'customers' ), true ) ) {
			$data['updated_at'] = $now;
		}
		if ( ! $id && in_array( $type, array( 'products', 'categories', 'sizes', 'customers' ), true ) ) {
			$data['created_at'] = $now;
		}

		global $wpdb;
		if ( $id ) {
			$wpdb->update( $table, $data, array( 'id' => $id ) );
		} else {
			$wpdb->insert( $table, $data );
			$id = (int) $wpdb->insert_id;
		}

		if ( 'customers' === $type && $id ) {
			$links = GroWright_Lite_DB::table( 'customer_users' );
			$wpdb->delete( $links, array( 'customer_id' => $id ) );
			$connections = isset( $_POST['connections'] ) && is_array( $_POST['connections'] )
				? map_deep( wp_unslash( $_POST['connections'] ), 'sanitize_key' )
				: array();
			foreach ( $connections as $user_id => $roles ) {
				$user_id = absint( $user_id );
				foreach ( (array) $roles as $role ) {
					$role = sanitize_key( $role );
					if ( $user_id && in_array( $role, array( 'account', 'ordering' ), true ) ) {
						$wpdb->insert(
							$links,
							array(
								'customer_id' => $id,
								'user_id'     => $user_id,
								'access_role' => $role,
								'created_at'  => $now,
							)
						);
					}
				}
			}

			// WordPress media_handle_upload() performs the upload validation; raw file metadata must remain intact.
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$files = isset( $_FILES['customer_documents'] ) && is_array( $_FILES['customer_documents'] )
				? $_FILES['customer_documents']
				: array();
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$this->save_customer_documents( $id, get_current_user_id(), $files );
		}

		wp_safe_redirect( add_query_arg( 'gr_notice', rawurlencode( 'Saved successfully.' ), $this->list_url( $type ) ) );
		exit;
	}

	private function save_customer_documents( int $customer_id, int $user_id, array $files ): void {
		if ( empty( $files['name'] ) || ! is_array( $files['name'] ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		global $wpdb;
		$requirements = GroWright_Lite_DB::table( 'document_requirements' );
		$documents    = GroWright_Lite_DB::table( 'customer_documents' );

		foreach ( $files['name'] as $requirement_id => $name ) {
			$requirement_id = absint( $requirement_id );
			$error = isset( $files['error'][ $requirement_id ] ) ? absint( $files['error'][ $requirement_id ] ) : UPLOAD_ERR_NO_FILE;
			if ( ! $requirement_id || ! $name || UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}

			$requirement = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id=%d AND active=1',
					$requirements,
					$requirement_id
				),
				ARRAY_A
			);
			if ( ! $requirement ) {
				continue;
			}

			$_FILES['growright_lite_customer_document'] = array(
				'name'     => sanitize_file_name( (string) $name ),
				'type'     => sanitize_text_field( (string) ( $files['type'][ $requirement_id ] ?? '' ) ),
				'tmp_name' => (string) ( $files['tmp_name'][ $requirement_id ] ?? '' ),
				'error'    => $error,
				'size'     => absint( $files['size'][ $requirement_id ] ?? 0 ),
			);
			$attachment = media_handle_upload( 'growright_lite_customer_document', 0 );
			unset( $_FILES['growright_lite_customer_document'] );
			if ( is_wp_error( $attachment ) ) {
				continue;
			}

			$expires = (int) $requirement['expiration_days']
				? wp_date( 'Y-m-d', time() + (int) $requirement['expiration_days'] * DAY_IN_SECONDS )
				: '';
			$now = current_time( 'mysql' );
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO %i (customer_id,requirement_id,attachment_id,expires_at,uploaded_by,created_at,updated_at) VALUES (%d,%d,%d,NULLIF(%s,''),%d,%s,%s) ON DUPLICATE KEY UPDATE attachment_id=VALUES(attachment_id),expires_at=VALUES(expires_at),uploaded_by=VALUES(uploaded_by),updated_at=VALUES(updated_at)",
					$documents,
					$customer_id,
					$requirement_id,
					$attachment,
					$expires,
					$user_id,
					$now,
					$now
				)
			);
		}
	}

	public function delete():void{if(!current_user_can('manage_growright_lite'))wp_die('Access denied');$id=absint(wp_unslash($_GET['id']??0));check_admin_referer('growright_lite_delete_'.$id);$type=sanitize_key(wp_unslash($_GET['type']??''));if(!in_array($type,array('products','categories','sizes','customers','routes'),true))wp_die('Invalid type');global$wpdb;if('customers'===$type)$wpdb->delete(GroWright_Lite_DB::table('customer_users'),array('customer_id'=>$id));$wpdb->delete(GroWright_Lite_DB::table($this->table_for($type)),array('id'=>$id));wp_safe_redirect(add_query_arg('gr_notice',rawurlencode('Deleted.'),$this->list_url($type)));exit;}

	private function inventory(): void {
		global $wpdb;

		$products_table = GroWright_Lite_DB::table( 'products' );
		$columns_table  = GroWright_Lite_DB::table( 'inventory_columns' );
		$bins_table     = GroWright_Lite_DB::table( 'inventory_bins' );

		$columns = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE active=1 ORDER BY sort_order,id',
				$columns_table
			)
		);

		$prefs = $this->list_sort_preferences( 'inventory' );
		$map = array( 'name' => 'common_name', 'category' => 'category', 'size' => 'size' );
		$order_columns = array();
		foreach ( $prefs as $pref ) {
			if ( 'none' === $pref ) {
				break;
			}
			if ( isset( $map[ $pref ] ) && ! in_array( $map[ $pref ], $order_columns, true ) ) {
				$order_columns[] = $map[ $pref ];
			}
		}
		if ( ! $order_columns ) {
			$order_columns[] = 'common_name';
		}
		$order_columns = array_pad( $order_columns, 3, 'id' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY %i,%i,%i',
				$products_table,
				$order_columns[0],
				$order_columns[1],
				$order_columns[2]
			),
			ARRAY_A
		);

		$bin_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id,column_id,quantity FROM %i',
				$bins_table
			)
		);
		$bins = array();
		foreach ( $bin_rows as $bin ) {
			$bins[ (int) $bin->product_id ][ (int) $bin->column_id ] = (int) $bin->quantity;
		}

		$alloc = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.product_id,SUM(oi.quantity) quantity FROM %i oi JOIN %i o ON o.id=oi.order_id WHERE o.status IN ('submitted','confirmed') GROUP BY oi.product_id",
				GroWright_Lite_DB::table( 'order_items' ),
				GroWright_Lite_DB::table( 'orders' )
			)
		);
		$allocated = array();
		foreach ( $alloc as $row ) {
			$allocated[ (int) $row->product_id ] = (int) $row->quantity;
		}

		echo '<div class="gr-toolbar"><div><h2>Inventory</h2><p>Changes save automatically. Orders reserve from the first inventory column and continue by column order.</p></div></div>';
		$this->list_filters( 'inventory' );
		echo '<div class="gr-table-wrap"><table class="widefat striped gr-inventory-table gr-bin-table"><thead><tr><th>SKU</th><th>Product</th><th>Size</th>';
		foreach ( $columns as $column ) {
			echo '<th>' . esc_html( $column->name ) . '</th>';
		}
		echo '<th>Allocated</th><th>Available</th></tr></thead><tbody>';

		$search       = strtolower( sanitize_text_field( wp_unslash( $_GET['gr_search'] ?? '' ) ) );
		$category     = sanitize_text_field( wp_unslash( $_GET['gr_category'] ?? '' ) );
		$size         = sanitize_text_field( wp_unslash( $_GET['gr_size'] ?? '' ) );
		$stock_filter = sanitize_key( wp_unslash( $_GET['gr_stock'] ?? 'all' ) );
		$active       = sanitize_text_field( wp_unslash( $_GET['gr_active'] ?? 'all' ) );

		foreach ( $rows as $row ) {
			if ( $search && ! str_contains( strtolower( $row['common_name'] . ' ' . $row['botanical_name'] . ' ' . $row['sku'] ), $search ) ) {
				continue;
			}
			if ( $category && $row['category'] !== $category ) {
				continue;
			}
			if ( $size && $row['size'] !== $size ) {
				continue;
			}

			$total = 0;
			foreach ( $columns as $column ) {
				$total += (int) ( $bins[ (int) $row['id'] ][ (int) $column->id ] ?? 0 );
			}
			if ( 'in' === $stock_filter && $total <= 0 ) {
				continue;
			}
			if ( 'out' === $stock_filter && $total > 0 ) {
				continue;
			}
			if ( in_array( $active, array( '0', '1' ), true ) && (int) $active !== (int) $row['active'] ) {
				continue;
			}

			echo '<tr><td>' . esc_html( $row['sku'] ) . '</td><td><strong>' . esc_html( $row['common_name'] ) .
				'</strong><small>' . esc_html( $row['category'] ) . '</small></td><td>' . esc_html( $row['size'] ) . '</td>';
			foreach ( $columns as $column ) {
				$qty = (int) ( $bins[ (int) $row['id'] ][ (int) $column->id ] ?? 0 );
				echo '<td><input class="small-text gr-bin-quantity" type="number" min="0" step="1" value="' . esc_attr( $qty ) .
					'" data-product="' . esc_attr( $row['id'] ) . '" data-column="' . esc_attr( $column->id ) .
					'"><span class="gr-save-state"></span></td>';
			}
			$allocated_qty = (int) ( $allocated[ (int) $row['id'] ] ?? 0 );
			echo '<td>' . esc_html( $allocated_qty ) . '</td><td><strong>' . esc_html( $total ) . '</strong></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public function inventory_bin_save(): void {
		check_ajax_referer( 'growright_lite_admin_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_send_json_error( array( 'message' => 'Access denied' ), 403 );
		}
		global $wpdb;
		$product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );
		$column_id  = absint( wp_unslash( $_POST['column_id'] ?? 0 ) );
		$quantity   = absint( wp_unslash( $_POST['quantity'] ?? 0 ) );
		if ( ! $product_id || ! $column_id ) {
			wp_send_json_error( array( 'message' => 'Invalid inventory cell' ), 400 );
		}
		$table = GroWright_Lite_DB::table( 'inventory_bins' );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (product_id,column_id,quantity,updated_at) VALUES (%d,%d,%d,%s) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity),updated_at=VALUES(updated_at)',
				$table,
				$product_id,
				$column_id,
				$quantity,
				current_time( 'mysql' )
			)
		);
		wp_send_json_success( array( 'quantity' => $quantity ) );
	}

	public function sort_terms(): void {
		check_ajax_referer( 'growright_lite_admin_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
		}
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		if ( ! in_array( $type, array( 'categories', 'sizes' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid list.' ), 400 );
		}
		$ids = array_map( 'absint', (array) wp_unslash( $_POST['ids'] ?? array() ) );
		global $wpdb;
		$table = GroWright_Lite_DB::table( $type );
		foreach ( $ids as $position => $id ) {
			if ( $id ) {
				$wpdb->update( $table, array( 'sort_order' => $position ), array( 'id' => $id ) );
			}
		}
		wp_send_json_success();
	}

	public function user_search(): void {
		check_ajax_referer( 'growright_lite_admin_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );
		if ( strlen( $term ) < 2 ) {
			wp_send_json_success( array() );
		}
		$users = get_users(
			array(
				'number'         => 12,
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			)
		);
		global $wpdb;
		$customers = GroWright_Lite_DB::table( 'customers' );
		$links     = GroWright_Lite_DB::table( 'customer_users' );
		$results   = array();
		foreach ( $users as $user ) {
			$company = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT c.name FROM %i c JOIN %i cu ON cu.customer_id=c.id WHERE cu.user_id=%d LIMIT 1',
					$customers,
					$links,
					$user->ID
				)
			);
			$results[] = array(
				'id'      => $user->ID,
				'name'    => $user->display_name,
				'login'   => $user->user_login,
				'email'   => $user->user_email,
				'company' => $company ?: '',
			);
		}
		wp_send_json_success( $results );
	}

	public function route_search(): void {
		check_ajax_referer( 'growright_lite_admin_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_send_json_error( array(), 403 );
		}
		$term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );
		if ( strlen( $term ) < 1 ) {
			wp_send_json_success( array() );
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $term ) . '%';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id,name,delivery_days,frequency FROM %i WHERE active=1 AND name LIKE %s ORDER BY name LIMIT 12',
				GroWright_Lite_DB::table( 'routes' ),
				$like
			)
		);
		$results = array_map(
			fn( $row ) => array(
				'id'        => $row->id,
				'name'      => $row->name,
				'days'      => $this->delivery_day_names( $row->delivery_days ),
				'frequency' => ucfirst( $row->frequency ),
			),
			$rows
		);
		wp_send_json_success( $results );
	}

	public function user_columns(array $columns):array{$columns['growright_lite_company']='GroWright Company';return $columns;}
	public function user_column_value(string $value,string $column,int $user_id):string{if('growright_lite_company'!==$column)return$value;global$wpdb;$customers=GroWright_Lite_DB::table('customers');$links=GroWright_Lite_DB::table('customer_users');$rows=$wpdb->get_results($wpdb->prepare("SELECT c.name,GROUP_CONCAT(cu.access_role ORDER BY cu.access_role SEPARATOR ', ') roles FROM %i c JOIN %i cu ON cu.customer_id=c.id WHERE cu.user_id=%d GROUP BY c.id,c.name ORDER BY c.name",$customers,$links,$user_id));if(!$rows)return'—';return implode('<br>',array_map(fn($r)=>'<strong>'.esc_html($r->name).'</strong> <small>('.esc_html($r->roles).')</small>',$rows));}

	private function order_tabs(string $active):void{echo '<nav class="nav-tab-wrapper gr-product-tabs">';foreach(array('create'=>'Create Order','orders'=>'Open Orders','processing'=>'Processing Orders','completed'=>'Completed Orders')as$key=>$label)echo '<a class="nav-tab '.($key===$active?'nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page=growright-lite-orders'.('orders'===$key?'':'&tab='.$key))).'">'.esc_html($label).'</a>';echo '</nav>';}
	private function order_sort_preferences():array{$saved=get_user_meta(get_current_user_id(),'growright_lite_order_sort',true);$allowed=array('none','name','category','size');$saved=is_array($saved)?array_values($saved):array();if(!$saved)$saved=array('name','none','none');$out=array();for($i=0;$i<3;$i++)$out[]=(isset($saved[$i])&&in_array($saved[$i],$allowed,true))?$saved[$i]:($i===0?'name':'none');return$out;}
	public function save_order_sort():void{check_ajax_referer('growright_lite_admin_ajax','nonce');if(!is_user_logged_in())wp_send_json_error(array(),403);$allowed=array('none','name','category','size');$sort=array_values((array)map_deep(wp_unslash($_POST['sort']??array()),'sanitize_key'));$clean=array();for($i=0;$i<3;$i++)$clean[]=(isset($sort[$i])&&in_array(sanitize_key($sort[$i]),$allowed,true))?sanitize_key($sort[$i]):'none';update_user_meta(get_current_user_id(),'growright_lite_order_sort',$clean);wp_send_json_success($clean);}

	public function order_products():void{
		check_ajax_referer('growright_lite_admin_ajax','nonce');
		if(!current_user_can('manage_growright_lite'))wp_send_json_error(array('message'=>'Access denied.'),403);
		global$wpdb;$products_table=GroWright_Lite_DB::table('products');$inventory_table=GroWright_Lite_DB::table('inventory_bins');
		$sizes_table=GroWright_Lite_DB::table('sizes');$products=$wpdb->get_results($wpdb->prepare("SELECT p.id,p.sku,p.common_name,p.botanical_name,p.category,p.size,p.units_per_case,COALESCE(s.group_price,p.wholesale_price) wholesale_price FROM %i p LEFT JOIN %i s ON s.name=p.size WHERE p.active=1 ORDER BY p.common_name,p.size",$products_table,$sizes_table),ARRAY_A);
		if(null===$products)wp_send_json_error(array('message'=>'The products database query failed.'),500);
		$stock_rows=$wpdb->get_results($wpdb->prepare('SELECT product_id,quantity FROM %i',$inventory_table),ARRAY_A);$stock=array();
		foreach((array)$stock_rows as$row){$id=(int)$row['product_id'];if(!isset($stock[$id]))$stock[$id]=0;$stock[$id]+=(int)$row['quantity'];}
		foreach($products as&$product)$product['available']=$stock[(int)$product['id']]??0;unset($product);wp_send_json_success($products);
	}

	public function order_dates():void{
		check_ajax_referer('growright_lite_admin_ajax','nonce');
		if(!current_user_can('manage_growright_lite'))wp_send_json_error(array('message'=>'Access denied.'),403);
		global$wpdb;$customer_id=absint(wp_unslash($_GET['customer_id']??0));$customers=GroWright_Lite_DB::table('customers');$routes=GroWright_Lite_DB::table('routes');
		$customer=$wpdb->get_row($wpdb->prepare("SELECT id,name,route_id,active FROM %i WHERE id=%d",$customers,$customer_id));
		if(!$customer)wp_send_json_error(array('message'=>'Customer could not be found.'),404);
		if(!(int)$customer->active)wp_send_json_error(array('message'=>'This customer is not active.'),400);
		if(!(int)$customer->route_id)wp_send_json_error(array('message'=>'No delivery route is assigned to this customer.'),400);
		$route=$wpdb->get_row($wpdb->prepare("SELECT id,name,delivery_days,frequency,schedule_anchor,active FROM %i WHERE id=%d",$routes,(int)$customer->route_id));
		if(!$route)wp_send_json_error(array('message'=>'The assigned delivery route no longer exists.'),400);
		if(!(int)$route->active)wp_send_json_error(array('message'=>'The assigned route “'.$route->name.'” is not active.'),400);
		$dates=GroWright_Lite_DB::requested_dates_for_customer($customer_id,24);
		if(!$dates)wp_send_json_error(array('message'=>'The active route “'.$route->name.'” has no usable delivery days.'),400);
		wp_send_json_success(array('dates'=>$dates,'route'=>$route->name));
	}

	public function admin_cart():void{check_ajax_referer('growright_lite_admin_ajax','nonce');if(!current_user_can('manage_growright_lite'))wp_send_json_error(array('message'=>'Access denied'),403);global$wpdb;GroWright_Lite_DB::expire_carts();$customer_id=absint(wp_unslash($_POST['customer_id']??0));$product_id=absint(wp_unslash($_POST['product_id']??0));$quantity=absint(wp_unslash($_POST['quantity']??0));if(!$customer_id||!$product_id)wp_send_json_error(array('message'=>'Select a customer first.'),400);$carts=GroWright_Lite_DB::table('carts');$items=GroWright_Lite_DB::table('cart_items');$cart_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE user_id=%d AND customer_id=%d AND status='active' ORDER BY id DESC LIMIT 1",$carts,get_current_user_id(),$customer_id));$minutes=max(1,(int)(get_option('growright_lite_settings',array())['cart_hold_minutes']??30));$expires=gmdate('Y-m-d H:i:s',time()+$minutes*60);if(!$cart_id){$now=current_time('mysql');$wpdb->insert($carts,array('user_id'=>get_current_user_id(),'customer_id'=>$customer_id,'status'=>'active','expires_at'=>$expires,'created_at'=>$now,'updated_at'=>$now));$cart_id=(int)$wpdb->insert_id;}$item_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE cart_id=%d AND product_id=%d",$items,$cart_id,$product_id));if($item_id)GroWright_Lite_DB::release_sources('cart',$item_id);if(!$quantity){if($item_id)$wpdb->delete($items,array('id'=>$item_id));$missing=0;}else{if(!$item_id){$wpdb->insert($items,array('cart_id'=>$cart_id,'product_id'=>$product_id,'quantity'=>$quantity,'unavailable'=>0));$item_id=(int)$wpdb->insert_id;}else$wpdb->update($items,array('quantity'=>$quantity),array('id'=>$item_id));$missing=GroWright_Lite_DB::reserve_bins($product_id,$quantity,'cart',$item_id);$wpdb->update($items,array('unavailable'=>$missing),array('id'=>$item_id));}$wpdb->update($carts,array('expires_at'=>$expires,'updated_at'=>current_time('mysql')),array('id'=>$cart_id));wp_send_json_success(array('unavailable'=>$missing,'expires_at'=>$expires));}
	private function create_order_page():void{$this->order_form();}
	private function edit_order_page( int $order_id ): void {
		global $wpdb;
		$order = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id=%d',
				GroWright_Lite_DB::table( 'orders' ),
				$order_id
			),
			ARRAY_A
		);
		if ( ! $order ) {
			$this->order_tabs( 'orders' );
			echo '<div class="notice notice-error"><p>Order not found.</p></div>';
			return;
		}
		$items = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id,product_id,quantity,line_comment FROM %i WHERE order_id=%d',
				GroWright_Lite_DB::table( 'order_items' ),
				$order_id
			),
			ARRAY_A
		);
		$cart     = array();
		$comments = array();
		foreach ( $items as $item ) {
			$product_id = (int) $item['product_id'];
			$cart[ $product_id ] = (int) $item['quantity'];
			$comments[ $product_id ] = (string) ( $item['line_comment'] ?? '' );
		}
		$this->order_form( $order, $cart, $comments );
	}

	private function order_form( array $order = array(), array $cart = array(), array $comments = array() ): void {
		global $wpdb;
		$editing = ! empty( $order['id'] );
		$this->order_tabs( $editing ? 'edit' : 'create' );
		$customers = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id,name FROM %i WHERE active=1 ORDER BY name',
				GroWright_Lite_DB::table( 'customers' )
			)
		);

		echo '<form class="gr-admin-order" data-cart="' . esc_attr( wp_json_encode( $cart ) ) .
			'" data-comments="' . esc_attr( wp_json_encode( $comments ) ) .
			'" data-requested-date="' . esc_attr( $order['requested_date'] ?? '' ) .
			'" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'"><input type="hidden" name="action" value="growright_lite_admin_order"><input type="hidden" name="order_id" value="' .
			esc_attr( $order['id'] ?? 0 ) . '">';
		wp_nonce_field( 'growright_lite_admin_order' );

		echo '<div class="gr-order-customer"><label><span>Customer</span><select name="customer_id" class="gr-order-customer-select" required><option value="">Select customer</option>';
		foreach ( $customers as $customer ) {
			echo '<option value="' . esc_attr( $customer->id ) . '" ' .
				selected( (int) ( $order['customer_id'] ?? 0 ), (int) $customer->id, false ) . '>' .
				esc_html( $customer->name ) . '</option>';
		}
		echo '</select></label><label><span>PO Number</span><input name="po_number" value="' .
			esc_attr( $order['po_number'] ?? '' ) .
			'"></label><label><span>Requested Date</span><select name="requested_date" class="gr-requested-date" required disabled><option value="">' .
			esc_html( $editing ? 'Loading route dates…' : 'Select a customer first' ) .
			'</option></select><small class="gr-date-help"></small></label></div>';

		$this->order_browser_controls();

		echo '<div class="gr-message">Loading products…</div><div class="gr-admin-catalog"></div><div class="gr-admin-cart"><div class="gr-cart-heading"><h3>Order Summary</h3><strong class="gr-admin-order-total">' .
			esc_html( get_option( 'woocommerce_currency_symbol', '$' ) ) .
			'0.00</strong></div><div class="gr-admin-cart-lines">No items selected.</div><div class="gr-admin-item-inputs"></div><label><span>Notes</span><textarea name="notes">' .
			esc_textarea( $order['notes'] ?? '' ) .
			'</textarea></label><button class="button button-primary button-large" type="submit">' .
			esc_html( $editing ? 'Update Order' : 'Create Order' ) .
			'</button></div></form>';
	}

	private function order_browser_controls(): void {
		echo '<div class="gr-order-browser"><div class="gr-order-filters"><label>Search by title<input type="search" class="gr-order-search" placeholder="Search product title"></label><label>Category<select class="gr-category-filter"><option value="">All categories</option></select></label><label>Size<select class="gr-size-filter"><option value="">All sizes</option></select></label><label>Stock status<select class="gr-stock-filter"><option value="all">All</option><option value="in">In stock</option><option value="out">Out of stock</option></select></label></div><div class="gr-order-sorts"><label>First sort<select class="gr-sort" data-level="0"><option value="none">None</option><option value="name">Name</option><option value="category">Category</option><option value="size">Size</option></select></label><label>Second sort<select class="gr-sort" data-level="1"><option value="none">None</option><option value="name">Name</option><option value="category">Category</option><option value="size">Size</option></select></label><label>Third sort<select class="gr-sort" data-level="2"><option value="none">None</option><option value="name">Name</option><option value="category">Category</option><option value="size">Size</option></select></label></div></div>';
	}

	public function admin_order_save(): void {
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_die( 'Access denied' );
		}
		check_admin_referer( 'growright_lite_admin_order' );

		global $wpdb;
		$order_id    = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
		$customer_id = absint( wp_unslash( $_POST['customer_id'] ?? 0 ) );
		$customer    = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE id=%d AND active=1',
				GroWright_Lite_DB::table( 'customers' ),
				$customer_id
			)
		);
		$items         = (array) map_deep( wp_unslash( $_POST['items'] ?? array() ), 'sanitize_text_field' );
		$item_comments = (array) map_deep( wp_unslash( $_POST['item_comments'] ?? array() ), 'sanitize_textarea_field' );
		$requested     = sanitize_text_field( wp_unslash( $_POST['requested_date'] ?? '' ) );
		$valid_dates   = array_column( GroWright_Lite_DB::requested_dates_for_customer( $customer_id, 24 ), 'value' );
		$existing      = $order_id
			? $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id=%d',
					GroWright_Lite_DB::table( 'orders' ),
					$order_id
				)
			)
			: null;

		if ( $existing && ! in_array( (string) $existing->requested_date, $valid_dates, true ) ) {
			$valid_dates[] = (string) $existing->requested_date;
		}
		if ( ! $customer || ! $items || ! in_array( $requested, $valid_dates, true ) ) {
			wp_die( 'Select an active customer, a valid route delivery date, and at least one product.' );
		}

		$settings = get_option( 'growright_lite_settings', array() );
		$number   = $existing
			? $existing->order_number
			: ( ( $settings['order_prefix'] ?? 'GR' ) . '-' . gmdate( 'ymd' ) . '-' . wp_rand( 1000, 9999 ) );
		$now = current_time( 'mysql' );

		$order_data = array(
			'customer_id'    => $customer_id,
			'requested_date' => $requested,
			'po_number'      => sanitize_text_field( wp_unslash( $_POST['po_number'] ?? '' ) ),
			'notes'          => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
			'updated_at'     => $now,
		);

		if ( $existing ) {
			$old_items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id,product_id,quantity FROM %i WHERE order_id=%d',
					GroWright_Lite_DB::table( 'order_items' ),
					$order_id
				)
			);
			foreach ( $old_items as $old_item ) {
				GroWright_Lite_DB::release_sources( 'order', (int) $old_item->id );
			}
			$wpdb->update( GroWright_Lite_DB::table( 'orders' ), $order_data, array( 'id' => $order_id ) );
			$wpdb->delete( GroWright_Lite_DB::table( 'order_items' ), array( 'order_id' => $order_id ) );
		} else {
			$order_data += array(
				'order_number' => $number,
				'status'       => 'submitted',
				'created_by'   => get_current_user_id(),
				'created_at'   => $now,
			);
			$wpdb->insert( GroWright_Lite_DB::table( 'orders' ), $order_data );
			$order_id = (int) $wpdb->insert_id;
		}

		$subtotal = 0.0;
		foreach ( $items as $product_id => $quantity ) {
			$product_id = absint( $product_id );
			$quantity   = absint( $quantity );
			if ( ! $product_id || ! $quantity ) {
				continue;
			}

			$product = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT p.*,COALESCE(s.group_price,p.wholesale_price) effective_price FROM %i p LEFT JOIN %i s ON s.name=p.size WHERE p.id=%d AND p.active=1',
					GroWright_Lite_DB::table( 'products' ),
					GroWright_Lite_DB::table( 'sizes' ),
					$product_id
				)
			);
			if ( ! $product ) {
				continue;
			}

			$line      = $quantity * (float) ( $product->effective_price ?? $product->wholesale_price );
			$subtotal += $line;
			$wpdb->insert(
				GroWright_Lite_DB::table( 'order_items' ),
				array(
					'order_id'     => $order_id,
					'product_id'   => $product_id,
					'description'  => trim( $product->common_name . ' ' . $product->size ),
					'line_comment' => sanitize_textarea_field( $item_comments[ $product_id ] ?? '' ),
					'quantity'     => $quantity,
					'unit_price'   => ( $product->effective_price ?? $product->wholesale_price ),
					'line_total'   => $line,
				)
			);
			$order_item_id = (int) $wpdb->insert_id;
			$cart_item = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ci.id FROM %i ci JOIN %i c ON c.id=ci.cart_id WHERE c.user_id=%d AND c.customer_id=%d AND c.status='active' AND ci.product_id=%d ORDER BY c.id DESC LIMIT 1",
					GroWright_Lite_DB::table( 'cart_items' ),
					GroWright_Lite_DB::table( 'carts' ),
					get_current_user_id(),
					$customer_id,
					$product_id
				)
			);
			if ( $cart_item ) {
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i (order_item_id,product_id,column_id,quantity) SELECT %d,%d,column_id,quantity FROM %i WHERE cart_item_id=%d',
						GroWright_Lite_DB::table( 'order_item_sources' ),
						$order_item_id,
						$product_id,
						GroWright_Lite_DB::table( 'cart_item_sources' ),
						$cart_item
					)
				);
				$wpdb->delete( GroWright_Lite_DB::table( 'cart_item_sources' ), array( 'cart_item_id' => $cart_item ) );
			} else {
				GroWright_Lite_DB::reserve_bins( $product_id, $quantity, 'order', $order_item_id );
			}
		}

		$wpdb->update(
			GroWright_Lite_DB::table( 'orders' ),
			array( 'subtotal' => $subtotal, 'total' => $subtotal ),
			array( 'id' => $order_id )
		);
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status='submitted',updated_at=%s WHERE user_id=%d AND customer_id=%d AND status='active'",
				GroWright_Lite_DB::table( 'carts' ),
				current_time( 'mysql' ),
				get_current_user_id(),
				$customer_id
			)
		);

		wp_safe_redirect(
			admin_url(
				'admin.php?page=growright-lite-orders&gr_notice=' .
				rawurlencode( 'Order ' . $number . ( $existing ? ' updated.' : ' created.' ) )
			)
		);
		exit;
	}

	private function order_status_titles():array{$defaults=array('draft'=>'Draft','submitted'=>'Submitted','confirmed'=>'Confirmed','processing'=>'Processing','delivered'=>'Delivered','cancelled'=>'Cancelled');$settings=get_option('growright_lite_settings',array());$saved=is_array($settings['order_status_titles']??null)?$settings['order_status_titles']:array();foreach($defaults as$key=>$title)if(!empty($saved[$key]))$defaults[$key]=sanitize_text_field($saved[$key]);return$defaults;}
	private function orders( string $tab = 'orders' ): void {
		global $wpdb;
		$allowed = array( 'orders', 'processing', 'completed' );
		if ( ! in_array( $tab, $allowed, true ) ) {
			$tab = 'orders';
		}
		$this->order_tabs( $tab );

		$orders_table    = GroWright_Lite_DB::table( 'orders' );
		$customers_table = GroWright_Lite_DB::table( 'customers' );

		if ( 'orders' === $tab ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.*,c.name customer_name FROM %i o LEFT JOIN %i c ON c.id=o.customer_id WHERE o.status IN ('draft','submitted','confirmed') ORDER BY o.id DESC LIMIT 250",
					$orders_table,
					$customers_table
				),
				ARRAY_A
			);
		} elseif ( 'processing' === $tab ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.*,c.name customer_name FROM %i o LEFT JOIN %i c ON c.id=o.customer_id WHERE o.status='processing' ORDER BY o.id DESC LIMIT 250",
					$orders_table,
					$customers_table
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.*,c.name customer_name FROM %i o LEFT JOIN %i c ON c.id=o.customer_id WHERE o.status IN ('delivered','cancelled') ORDER BY o.id DESC LIMIT 250",
					$orders_table,
					$customers_table
				),
				ARRAY_A
			);
		}
		$titles = $this->order_status_titles();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		if ( 'orders' === $tab ) {
			echo '<input type="hidden" name="action" value="growright_lite_pull_orders">';
			wp_nonce_field( 'growright_lite_pull_orders' );
		}
		echo '<div class="gr-toolbar"><h2>' .
			esc_html( 'orders' === $tab ? 'Open Orders' : ucfirst( $tab ) . ' Orders' ) .
			'</h2>' . ( 'orders' === $tab ? '<button class="button button-primary">Create Pull Sheets</button>' : '' ) .
			'</div><div class="gr-table-wrap"><table class="widefat striped"><thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Requested</th><th>Delivery</th>' .
			( 'orders' === $tab ? '<th>Pull Number</th>' : '' ) .
			'<th>Total</th></tr></thead><tbody>';

		$allowed_delivery_html = array(
			'select' => array(
				'class'      => true,
				'data-order' => true,
			),
			'option' => array(
				'value'    => true,
				'selected' => true,
			),
			'span' => array(
				'class' => true,
			),
		);

		foreach ( $rows as $row ) {
			$edit = admin_url( 'admin.php?page=growright-lite-orders&tab=edit&order_id=' . (int) $row['id'] );
			$print = wp_nonce_url(
				admin_url( 'admin-post.php?action=growright_lite_print_order&order_id=' . (int) $row['id'] ),
				'growright_lite_print_order_' . (int) $row['id']
			);
			$links = '<a href="' . esc_url( $edit ) . '">Edit</a> · <a target="_blank" href="' . esc_url( $print ) . '">Print</a>';
			if ( 'processing' === $tab ) {
				$pending = wp_nonce_url(
					admin_url( 'admin-post.php?action=growright_lite_order_pending&order_id=' . (int) $row['id'] ),
					'growright_lite_order_pending_' . (int) $row['id']
				);
				$links .= ' · <a href="' . esc_url( $pending ) . '">Move to Pending</a>';
			}

			$status   = $titles[ $row['status'] ] ?? ucwords( $row['status'] );
			$delivery = esc_html( $row['delivery_date'] ?: ( 'next_available' === $row['delivery_schedule'] ? 'Next Available' : 'Not Set' ) );
			if ( 'orders' === $tab ) {
				$schedule = $row['delivery_schedule'] ?? 'not_set';
				$options  = '<option value="not_set" ' . selected( $schedule, 'not_set', false ) . '>Not Set</option>';
				foreach ( GroWright_Lite_DB::requested_dates_for_customer( (int) $row['customer_id'], 100 ) as $date ) {
					$options .= '<option value="' . esc_attr( $date['value'] ) . '" ' .
						selected( (string) $row['delivery_date'], $date['value'], false ) . '>' .
						esc_html( $date['label'] ) . '</option>';
				}
				$options .= '<option value="next_available" ' . selected( $schedule, 'next_available', false ) . '>Next Available</option>';
				$delivery = '<select class="gr-delivery-select" data-order="' . esc_attr( (int) $row['id'] ) . '">' .
					$options . '</select><span class="gr-save-state"></span>';
			}

			echo '<tr><td><strong>' . esc_html( $row['order_number'] ) . '</strong> · ' .
				wp_kses_post( $links ) .
				'</td><td>' . esc_html( $row['customer_name'] ) .
				'</td><td>' . esc_html( $status ) .
				'</td><td>' . esc_html( $row['requested_date'] ) .
				'</td><td>' . wp_kses( $delivery, $allowed_delivery_html ) . '</td>' .
				( 'orders' === $tab
					? '<td><input class="small-text" name="pull[' . (int) $row['id'] . ']" value="' . esc_attr( $row['pull_number'] ?? '' ) . '" placeholder="Pull #"></td>'
					: '' ) .
				'<td>$' . esc_html( number_format_i18n( (float) $row['total'], 2 ) ) . '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="7">No orders in this tab.</td></tr>';
		}
		echo '</tbody></table></div></form>';
	}

	public function delivery_save(): void {
		check_ajax_referer( 'growright_lite_admin_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
		}
		global $wpdb;
		$order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
		$choice   = sanitize_text_field( wp_unslash( $_POST['delivery'] ?? 'not_set' ) );
		$order    = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id,customer_id FROM %i WHERE id=%d',
				GroWright_Lite_DB::table( 'orders' ),
				$order_id
			)
		);
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ), 404 );
		}

		$data = array( 'updated_at' => current_time( 'mysql' ) );
		if ( 'not_set' === $choice ) {
			$data['delivery_date']     = null;
			$data['delivery_schedule'] = 'not_set';
		} elseif ( 'next_available' === $choice ) {
			$data['delivery_date']     = null;
			$data['delivery_schedule'] = 'next_available';
			$data['status']            = 'confirmed';
		} else {
			$valid = array_column(
				GroWright_Lite_DB::requested_dates_for_customer( (int) $order->customer_id, 100 ),
				'value'
			);
			if ( ! in_array( $choice, $valid, true ) ) {
				wp_send_json_error( array( 'message' => 'That date is not available for this route.' ), 400 );
			}
			$data['delivery_date']     = $choice;
			$data['delivery_schedule'] = 'date';
			$data['status']            = 'confirmed';
		}

		$wpdb->update( GroWright_Lite_DB::table( 'orders' ), $data, array( 'id' => $order_id ) );
		$title = isset( $data['status'] )
			? ( $this->order_status_titles()[ $data['status'] ] ?? ucfirst( $data['status'] ) )
			: '';
		wp_send_json_success(
			array(
				'status'       => $data['status'] ?? null,
				'status_title' => $title,
			)
		);
	}

	public function order_pending():void{if(!current_user_can('manage_growright_lite'))wp_die('Access denied');$id=absint(wp_unslash($_GET['order_id']??0));check_admin_referer('growright_lite_order_pending_'.$id);global$wpdb;$wpdb->update(GroWright_Lite_DB::table('orders'),array('status'=>'submitted','pull_number'=>'','updated_at'=>current_time('mysql')),array('id'=>$id));wp_safe_redirect(admin_url('admin.php?page=growright-lite-orders&tab=processing&gr_notice='.rawurlencode('Order moved back to Pending.')));exit;}
	private function enqueue_print_assets():void{wp_enqueue_style('growright-lite-print',GROWRIGHT_LITE_URL.'assets/print.css',array(),GROWRIGHT_LITE_VERSION);wp_enqueue_script('growright-lite-print',GROWRIGHT_LITE_URL.'assets/print.js',array(),GROWRIGHT_LITE_VERSION,false);}
	public function print_order(): void {
		$id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) );
		check_admin_referer( 'growright_lite_print_order_' . $id );
		if ( ! $id || ! is_user_logged_in() ) {
			wp_die( 'Access denied' );
		}

		global $wpdb;
		$order = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT o.*,c.name customer_name,c.shipping_address FROM %i o LEFT JOIN %i c ON c.id=o.customer_id WHERE o.id=%d',
				GroWright_Lite_DB::table( 'orders' ),
				GroWright_Lite_DB::table( 'customers' ),
				$id
			),
			ARRAY_A
		);
		if ( ! $order ) {
			wp_die( 'Order not found' );
		}

		if ( ! current_user_can( 'manage_growright_lite' ) ) {
			$allowed = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE customer_id=%d AND user_id=%d',
					GroWright_Lite_DB::table( 'customer_users' ),
					$order['customer_id'],
					get_current_user_id()
				)
			);
			if ( ! $allowed ) {
				wp_die( 'Access denied' );
			}
		}

		$items = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT oi.*,p.common_name,p.size FROM %i oi LEFT JOIN %i p ON p.id=oi.product_id WHERE oi.order_id=%d ORDER BY p.size,p.common_name',
				GroWright_Lite_DB::table( 'order_items' ),
				GroWright_Lite_DB::table( 'products' ),
				$id
			),
			ARRAY_A
		);

		$groups = array();
		foreach ( $items as $item ) {
			$groups[ $item['size'] ?: 'No Size' ][] = $item;
		}

		$settings = get_option( 'growright_lite_settings', array() );
		$header = ! empty( $settings['print_header_image_id'] )
			? wp_get_attachment_image_url( (int) $settings['print_header_image_id'], 'large' )
			: '';

		$this->enqueue_print_assets();
		echo '<!doctype html><html><head><meta charset="utf-8"><title>' . esc_html( $order['order_number'] ) . '</title>';
		wp_print_styles( array( 'growright-lite-print' ) );
		wp_print_scripts( array( 'growright-lite-print' ) );
		echo '</head><body class="gr-print-order"><button type="button" class="print">Print</button>';
		if ( $header ) {
			echo '<img class="header" src="' . esc_url( $header ) . '" alt="">';
		}
		echo '<div class="packing"><div class="company"><h1>' . esc_html( $order['customer_name'] ) . '</h1><p>' .
			nl2br( esc_html( $order['shipping_address'] ) ) . '</p>';
		if ( $order['notes'] ) {
			echo '<h3>Notes</h3><div class="notes">' . nl2br( esc_html( $order['notes'] ) ) . '</div>';
		}
		echo '</div>';

		foreach ( $groups as $size => $rows ) {
			$prices = array();
			$size_quantity = 0;
			echo '<div class="size"><h3>' . esc_html( $size ) . '</h3>';
			foreach ( $rows as $row ) {
				$size_quantity += (int) $row['quantity'];
				$price = number_format( (float) $row['unit_price'], 2, '.', '' );
				$prices[ $price ] = ( $prices[ $price ] ?? 0 ) + (int) $row['quantity'];
				echo '<div class="line"><span><strong>' . esc_html( (int) $row['quantity'] ) . '</strong> ' .
					esc_html( $row['common_name'] ?: $row['description'] ) .
					'</span><span class="qty">$' . esc_html( number_format_i18n( (float) $row['unit_price'], 2 ) ) . '</span></div>';
			}
			$price_list = array();
			foreach ( $prices as $price => $quantity ) {
				$price_list[] = number_format_i18n( $quantity ) . ' @ $' . number_format_i18n( (float) $price, 2 );
			}
			echo '<div class="size-total">' .
				esc_html( number_format_i18n( $size_quantity ) . ' items · ' . implode( ' · ', $price_list ) ) .
				'</div></div>';
		}
		echo '</div></body></html>';
		exit;
	}

	public function pull_orders():void{
		if(!current_user_can('manage_growright_lite'))wp_die('Access denied');
		check_admin_referer('growright_lite_pull_orders');
		global$wpdb;
		$pulls=(array)map_deep(wp_unslash($_POST['pull']??array()),'sanitize_text_field');
		$ids=array();
		foreach($pulls as$id=>$number){
			$id=absint($id);$number=sanitize_text_field($number);
			if(!$id||''===$number)continue;
			$wpdb->update(GroWright_Lite_DB::table('orders'),array('pull_number'=>$number,'status'=>'processing','updated_at'=>current_time('mysql')),array('id'=>$id));$ids[]=$id;
		}
		if(!$ids)wp_die('Assign at least one pull number.');
		$orders = array();
		$items  = array();
		foreach ( $ids as $order_id ) {
			$order = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT o.*,c.name customer_name,c.shipping_address FROM %i o LEFT JOIN %i c ON c.id=o.customer_id WHERE o.id=%d',
					GroWright_Lite_DB::table( 'orders' ),
					GroWright_Lite_DB::table( 'customers' ),
					$order_id
				),
				ARRAY_A
			);
			if ( $order ) {
				$orders[] = $order;
			}
			$order_items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT oi.*,o.pull_number,p.common_name,p.size,COALESCE(sz.sort_order,999999) size_sort FROM %i oi JOIN %i o ON o.id=oi.order_id LEFT JOIN %i p ON p.id=oi.product_id LEFT JOIN %i sz ON sz.name=p.size WHERE oi.order_id=%d ORDER BY size_sort,p.size,p.common_name',
					GroWright_Lite_DB::table( 'order_items' ),
					GroWright_Lite_DB::table( 'orders' ),
					GroWright_Lite_DB::table( 'products' ),
					GroWright_Lite_DB::table( 'sizes' ),
					$order_id
				),
				ARRAY_A
			);
			$items = array_merge( $items, $order_items );
		}
		usort(
			$orders,
			static function ( array $a, array $b ): int {
				$pull_compare = strnatcasecmp( (string) $a['pull_number'], (string) $b['pull_number'] );
				return 0 !== $pull_compare ? $pull_compare : ( (int) $a['id'] <=> (int) $b['id'] );
			}
		);
		$master=array();$by_order=array();
		foreach($items as$i){
			$size=$i['size']?:'No Size';$key=(int)$i['product_id'].'|'.$i['description'].'|'.$i['unit_price'];
			if(!isset($master[$size][$key]))$master[$size][$key]=array('name'=>$i['common_name']?:$i['description'],'quantity'=>0,'orders'=>array(),'comments'=>array());
			$master[$size][$key]['quantity']+=(int)$i['quantity'];
			$order_detail=(int)$i['quantity'].' #'.$i['pull_number'];if(!empty($i['line_comment'])){$order_detail.=' — '.$i['line_comment'];$master[$size][$key]['comments'][]='#'.$i['pull_number'].' — '.$i['line_comment'];}
			$master[$size][$key]['orders'][]=$order_detail;$by_order[(int)$i['order_id']][$size][]=$i;
		}
		$s=get_option('growright_lite_settings',array());$header=!empty($s['print_header_image_id'])?wp_get_attachment_image_url((int)$s['print_header_image_id'],'large'):'';
		$this->enqueue_print_assets();echo '<!doctype html><html><head><meta charset="utf-8"><title>GroWright Pull Documents</title>';wp_print_styles(array('growright-lite-print'));wp_print_scripts(array('growright-lite-print'));echo '</head><body class="gr-print-pulls"><button type="button" class="print">Print</button>';
		echo '<section class="sheet"><h1>Master Pull List</h1>';foreach($master as$size=>$rows){echo '<h2>'.esc_html($size).'</h2>';foreach($rows as$row){echo '<div class="line"><span class="qty">'.esc_html($row['quantity']).'</span><strong>'.esc_html($row['name']).'</strong><small class="line-comment">'.esc_html(implode(' · ',$row['orders'])).'</small></div>';}}echo '</section>';
		foreach($orders as$order){echo '<section class="sheet">'.($header?'<img class="header" src="'.esc_url($header).'" alt="">':'').'<div class="packing"><div class="company"><h1>'.esc_html($order['customer_name']).'</h1><p>'.nl2br(esc_html($order['shipping_address'])).'</p>'.($order['notes']?'<h3>Notes</h3><div class="notes">'.nl2br(esc_html($order['notes'])).'</div>':'').'</div>';foreach(($by_order[(int)$order['id']]??array())as$size=>$rows){$prices=array();$size_quantity=0;echo '<div class="size"><h3>'.esc_html($size).'</h3>';foreach($rows as$row){$size_quantity+=(int)$row['quantity'];$price=number_format((float)$row['unit_price'],2,'.','');$prices[$price]=($prices[$price]??0)+(int)$row['quantity'];echo '<div class="line"><span><strong>'.esc_html((int)$row['quantity']).'</strong> '.esc_html($row['common_name']?:$row['description']).'</span><span class="qty">$'.esc_html(number_format_i18n((float)$row['unit_price'],2)).'</span></div>';}$price_list=array();foreach($prices as$price=>$quantity)$price_list[]=number_format_i18n($quantity).' @ $'.number_format_i18n((float)$price,2);echo '<div class="size-total">'.esc_html(number_format_i18n($size_quantity).' items · '.implode(' · ',$price_list)).'</div></div>';}echo '</div></section>';}
		echo '</body></html>';exit;
	}

	private function settings():void{
        $s = get_option( 'growright_lite_settings', array() );
        $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'orders' ) );
        $tabs = array( 'products' => 'Products', 'customers' => 'Customers', 'orders' => 'Orders' );
        if ( ! isset( $tabs[$tab] ) ) $tab = 'orders';
        echo '<div class="gr-panel"><h2>Settings</h2><nav class="nav-tab-wrapper gr-settings-tabs">';
        foreach ( $tabs as $key => $label ) echo '<a class="nav-tab '.($key===$tab?'nav-tab-active':'').'" href="'.esc_url(admin_url('admin.php?page=growright-lite-settings&tab='.$key)).'">'.esc_html($label).'</a>';
        echo '</nav><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="growright_lite_settings_save"><input type="hidden" name="settings_tab" value="'.esc_attr($tab).'">';
        wp_nonce_field( 'growright_lite_settings_save' );
        if ( 'products' === $tab ) {
            $id = (int) ( $s['availability_print_header_id'] ?? 0 );
            echo '<section class="gr-settings-section"><h3>Printable Availability</h3><table class="form-table"><tr><th>Product details</th><td><label><input type="checkbox" name="print_show_botanical" value="1" '.checked(!array_key_exists('print_show_botanical',$s)||!empty($s['print_show_botanical']),true,false).'> Show botanical name</label><br><label><input type="checkbox" name="print_show_quantity" value="1" '.checked(!array_key_exists('print_show_quantity',$s)||!empty($s['print_show_quantity']),true,false).'> Show quantity available</label></td></tr><tr><th>Document header</th><td><input type="hidden" class="gr-media-id" name="availability_print_header_id" value="'.esc_attr($id).'"><span class="gr-media-preview-wrap">'.($id?wp_get_attachment_image($id,'medium',false,array('class'=>'gr-media-preview')):'').'</span><span class="gr-media-actions"><button type="button" class="button gr-media-select">Choose Header Image</button> <button type="button" class="button-link-delete gr-media-remove">Remove</button></span></td></tr></table></section><section class="gr-settings-section"><h3>Online Availability</h3><table class="form-table"><tr><th>Public price visibility</th><td><label><input type="checkbox" name="prices_logged_in_only" value="1" '.checked(!empty($s['prices_logged_in_only']),true,false).'> Show product prices only to logged-in users</label></td></tr><tr><th>Product details</th><td><label><input type="checkbox" name="online_show_botanical" value="1" '.checked(!array_key_exists('online_show_botanical',$s)||!empty($s['online_show_botanical']),true,false).'> Show botanical name</label><br><label><input type="checkbox" name="online_show_quantity" value="1" '.checked(!array_key_exists('online_show_quantity',$s)||!empty($s['online_show_quantity']),true,false).'> Show quantity available</label></td></tr></table></section>';
        } elseif ( 'customers' === $tab ) {
            global $wpdb;
            $docs = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY active DESC,name', GroWright_Lite_DB::table( 'document_requirements' ) ), ARRAY_A );
            echo '<section class="gr-settings-section"><h3>Customer Checkout Access</h3><table class="form-table"><tr><th>Self registration</th><td><label><input type="checkbox" name="customer_self_registration" value="1" '.checked(!empty($s['customer_self_registration']),true,false).'> Allow customers to register themselves. This also enables WordPress user registration.</label></td></tr><tr><th>Guest checkout</th><td><label><input type="checkbox" name="customer_guest_checkout" value="1" '.checked(!empty($s['customer_guest_checkout']),true,false).'> Allow customers to place orders without a WordPress account.</label></td></tr></table><p>New registered customers and guests enter their company, contact, billing, and shipping information during checkout. Registered customers are linked to the customer record they create.</p></section>';
            echo '<section class="gr-settings-section"><h3>Customer Document Uploads</h3><p>Create the documents customers must upload. Enter 0 days for no expiration.</p><table class="widefat striped"><thead><tr><th>Document</th><th>Expires After</th><th>Active</th></tr></thead><tbody>';
            foreach ( $docs as $doc ) echo '<tr><td><input class="regular-text" name="document_requirements['.esc_attr($doc['id']).'][name]" value="'.esc_attr($doc['name']).'"></td><td><input class="small-text" type="number" min="0" step="1" name="document_requirements['.esc_attr($doc['id']).'][expiration_days]" value="'.esc_attr($doc['expiration_days']).'"> days</td><td><input type="checkbox" name="document_requirements['.esc_attr($doc['id']).'][active]" value="1" '.checked(!empty($doc['active']),true,false).'></td></tr>';
            echo '<tr><td><input class="regular-text" name="new_document_requirement[name]" placeholder="New document name"></td><td><input class="small-text" type="number" min="0" step="1" name="new_document_requirement[expiration_days]" value="0"> days</td><td><input type="checkbox" name="new_document_requirement[active]" value="1" checked></td></tr></tbody></table></section>';
        } else {
            $titles = $this->order_status_titles();
            $editable = (array) ( $s['customer_edit_statuses'] ?? array() );
            $header_id = (int) ( $s['print_header_image_id'] ?? 0 );
            echo '<section class="gr-settings-section"><h3>Admin Ordering</h3><table class="form-table">';
            foreach ( $titles as $key => $title ) echo '<tr><th>'.esc_html(ucfirst($key)).' status</th><td><input type="text" name="order_status_titles['.esc_attr($key).']" value="'.esc_attr($title).'" class="regular-text"><label class="gr-status-edit"><input type="checkbox" name="customer_edit_statuses[]" value="'.esc_attr($key).'" '.checked(in_array($key,$editable,true),true,false).'> Customer may edit orders in this status</label></td></tr>';
            echo '<tr><th>Future ordering window</th><td><input type="number" min="1" max="104" name="future_order_weeks" value="'.esc_attr((int)($s['future_order_weeks']??8)).'"> weeks</td></tr><tr><th>Admin out-of-stock ordering</th><td><label><input type="checkbox" name="admin_allow_out_of_stock" value="1" '.checked(!empty($s['admin_allow_out_of_stock']),true,false).'> Allow on admin order pages</label></td></tr></table></section><section class="gr-settings-section"><h3>Customer Ordering</h3><table class="form-table"><tr><th>Cart hold time</th><td><input type="number" min="1" name="cart_hold_minutes" value="'.esc_attr((int)($s['cart_hold_minutes']??30)).'"> minutes<br><label><input type="checkbox" name="customer_show_cart_timer" value="1" '.checked(!empty($s['customer_show_cart_timer']),true,false).'> Show the cart expiration countdown on customer order pages</label></td></tr><tr><th>Customer edit lockout</th><td><input type="number" min="0" name="customer_edit_lock_hours" value="'.esc_attr((int)($s['customer_edit_lock_hours']??24)).'"> hours before delivery</td></tr></table></section><section class="gr-settings-section"><h3>Printable Orders</h3><table class="form-table"><tr><th>Document header</th><td><input type="hidden" class="gr-media-id" name="print_header_image_id" value="'.esc_attr($header_id).'"><span class="gr-media-preview-wrap">'.($header_id?wp_get_attachment_image($header_id,'medium',false,array('class'=>'gr-media-preview')):'').'</span><span class="gr-media-actions"><button type="button" class="button gr-media-select">Choose Header Image</button> <button type="button" class="button-link-delete gr-media-remove">Remove</button></span></td></tr></table></section>';
        }
        echo '<p class="submit"><button class="button button-primary">Save '.esc_html($tabs[$tab]).' Settings</button></p></form></div>';
    }

	public function settings_save():void{
        if ( ! current_user_can( 'manage_growright_lite' ) ) wp_die( 'Access denied' );
        check_admin_referer( 'growright_lite_settings_save' );
        $s = get_option( 'growright_lite_settings', array() );
        $tab = sanitize_key( wp_unslash( $_POST['settings_tab'] ?? 'orders' ) );
        if ( 'products' === $tab ) {
            foreach ( array('prices_logged_in_only','print_show_botanical','print_show_quantity','online_show_botanical','online_show_quantity') as $key ) $s[$key] = ! empty( $_POST[$key] );
            $s['availability_print_header_id'] = absint( wp_unslash( $_POST['availability_print_header_id'] ?? 0 ) );
        } elseif ( 'customers' === $tab ) {
            global $wpdb;
            $s['customer_self_registration'] = ! empty( $_POST['customer_self_registration'] );
            $s['customer_guest_checkout'] = ! empty( $_POST['customer_guest_checkout'] );
            update_option( 'users_can_register', $s['customer_self_registration'] ? 1 : 0 );
            $table = GroWright_Lite_DB::table( 'document_requirements' );
            $now = current_time( 'mysql' );
            $requirements = isset( $_POST['document_requirements'] ) && is_array( $_POST['document_requirements'] ) ? map_deep( wp_unslash( $_POST['document_requirements'] ), 'sanitize_text_field' ) : array();
            foreach ( $requirements as $id => $row ) {
                $id = absint( $id );
                $name = sanitize_text_field( wp_unslash( $row['name'] ?? '' ) );
                if ( $id && $name ) $wpdb->update( $table, array( 'name'=>$name, 'expiration_days'=>absint($row['expiration_days']??0), 'active'=>!empty($row['active'])?1:0, 'updated_at'=>$now ), array( 'id'=>$id ) );
            }
            $new = isset( $_POST['new_document_requirement'] ) && is_array( $_POST['new_document_requirement'] ) ? map_deep( wp_unslash( $_POST['new_document_requirement'] ), 'sanitize_text_field' ) : array();
            $name = sanitize_text_field( wp_unslash( $new['name'] ?? '' ) );
            if ( $name ) $wpdb->insert( $table, array( 'name'=>$name, 'expiration_days'=>absint($new['expiration_days']??0), 'active'=>!empty($new['active'])?1:0, 'created_at'=>$now, 'updated_at'=>$now ) );
        } elseif ( 'orders' === $tab ) {
            $s['admin_allow_out_of_stock'] = ! empty( $_POST['admin_allow_out_of_stock'] );
            $s['customer_show_cart_timer'] = ! empty( $_POST['customer_show_cart_timer'] );
            $s['future_order_weeks'] = max( 1, min( 104, absint( wp_unslash( $_POST['future_order_weeks'] ?? 8 ) ) ) );
            $s['cart_hold_minutes'] = max( 1, absint( wp_unslash( $_POST['cart_hold_minutes'] ?? 30 ) ) );
            $s['customer_edit_lock_hours'] = absint( wp_unslash( $_POST['customer_edit_lock_hours'] ?? 24 ) );
            $s['customer_inventory_display'] = 'sum';
            $s['print_header_image_id'] = absint( wp_unslash( $_POST['print_header_image_id'] ?? 0 ) );
            $allowed = array( 'draft','submitted','confirmed','processing','delivered','cancelled' );
            $s['customer_edit_statuses'] = array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) wp_unslash( $_POST['customer_edit_statuses'] ?? array() ) ) ) );
            $raw = (array) map_deep( wp_unslash( $_POST['order_status_titles'] ?? array() ), 'sanitize_text_field' );
            $titles = array();
            foreach ( $allowed as $key ) $titles[$key] = sanitize_text_field( $raw[$key] ?? ucfirst($key) ) ?: ucfirst($key);
            $s['order_status_titles'] = $titles;
        } else {
            wp_die( 'Invalid settings tab.' );
        }
        update_option( 'growright_lite_settings', $s );
        wp_safe_redirect( admin_url( 'admin.php?page=growright-lite-settings&tab='.$tab.'&gr_notice='.rawurlencode('Settings saved.') ) );
        exit;
    }
}
