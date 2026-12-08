<?php
/** Optional Digages role templates and server-side plugin permissions. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function digages_rm_integrations() {
	return array(
		'woodp' => array(
			'label' => __( 'Direct Payments for WooCommerce', 'digages-role-manager' ),
			'files' => array( 'direct-payments-for-woocommerce/digages.php', 'direct-payments-for-woocommerce-pro/digages.php' ),
			'ready' => function_exists( 'digages_direct_orders_page_callback' ) && function_exists( 'wc_get_order' ),
			'actions' => array(
				'woodp_view_payments' => __( 'View Direct Payments', 'digages-role-manager' ),
				'woodp_manage_payments' => __( 'Confirm, Cancel and Update Direct Payments', 'digages-role-manager' ),
				'woodp_delete_payments' => __( 'Trash Direct Payments', 'digages-role-manager' ),
				'woodp_manage_settings' => __( 'Manage Payment Methods and Settings', 'digages-role-manager' ),
			),
		),
		'ddi' => array(
			'label' => __( 'Digages Direct Invoices', 'digages-role-manager' ),
			'files' => array( 'digages-direct-invoices/digages-direct-invoices.php', 'digages-direct-invoices-pro/digages-direct-invoices.php' ),
			'ready' => function_exists( 'digages_direct_invoices_create_invoice_page' ),
			'actions' => array(
				'ddi_view_invoices' => __( 'View Invoices and Download PDFs', 'digages-role-manager' ),
				'ddi_create_invoices' => __( 'Create Invoices and Add Recipients', 'digages-role-manager' ),
				'ddi_edit_invoices' => __( 'Edit Existing Invoices and Recipients', 'digages-role-manager' ),
				'ddi_send_invoices' => __( 'Send Invoices', 'digages-role-manager' ),
				'ddi_delete_invoices' => __( 'Delete Invoices', 'digages-role-manager' ),
				'ddi_change_status' => __( 'Change Invoice Status and Send Receipts', 'digages-role-manager' ),
				'ddi_manage_settings' => __( 'Manage Invoice Settings, Templates and Payment Accounts', 'digages-role-manager' ),
			),
		),
		'engraver' => array(
			'label' => __( 'Digages Engraver', 'digages-role-manager' ),
			'files' => array( 'digages-engraver/digages-engraver.php', 'digages-engraver-pro/digages-engraver.php' ),
			'ready' => function_exists( 'digages_engraver_orders_page' ) && function_exists( 'wc_get_order' ),
			'actions' => array(
				'engraver_view_orders' => __( 'View Engraving Orders and Details', 'digages-role-manager' ),
				'engraver_update_status' => __( 'Mark Engraving Done or Pending', 'digages-role-manager' ),
				'engraver_manage_templates' => __( 'Manage Engraving Templates and Prices', 'digages-role-manager' ),
			),
		),
	);
}

function digages_rm_integration_installed( $integration ) {
	foreach ( $integration['files'] as $file ) {
		if ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			return true;
		}
	}
	return false;
}

add_filter( 'digages_rm_available_actions', function( $actions ) {
	foreach ( digages_rm_integrations() as $key => $integration ) {
		if ( digages_rm_integration_installed( $integration ) || $integration['ready'] ) {
			$actions[ $key ] = array( 'label' => $integration['label'], 'actions' => $integration['actions'] );
		}
	}
	return $actions;
} );

function digages_rm_role_templates() {
	return array(
		'woodp' => array(
			'name' => __( 'Direct Payments Manager', 'digages-role-manager' ),
			'slug' => 'drm_direct_payments_manager',
			'description' => __( 'View, confirm, cancel and update direct payments. No access to the WooCommerce Orders screen, payment settings or deletion.', 'digages-role-manager' ),
			'allowed_menus' => array( 'digages-direct-payments' ),
			'allowed_actions' => array( 'woodp_view_payments', 'woodp_manage_payments' ),
		),
		'ddi' => array(
			'name' => __( 'Invoice Manager', 'digages-role-manager' ),
			'slug' => 'drm_invoice_manager',
			'description' => __( 'View, create and send invoices, add recipients and generate invoice PDFs. No editing existing invoices, deletion, status changes or settings.', 'digages-role-manager' ),
			'allowed_menus' => array( 'digages-direct-invoices', 'digages-direct-invoices-create' ),
			'allowed_actions' => array( 'ddi_view_invoices', 'ddi_create_invoices', 'ddi_send_invoices' ),
		),
		'engraver' => array(
			'name' => __( 'Engraver Packer', 'digages-role-manager' ),
			'slug' => 'drm_engraver_packer',
			'description' => __( 'View engraving orders and their engraving details only. No status changes, template management or price changes.', 'digages-role-manager' ),
			'allowed_menus' => array( 'digages-engraver-orders' ),
			'allowed_actions' => array( 'engraver_view_orders' ),
		),
	);
}

function digages_rm_import_template( $key ) {
	$templates = digages_rm_role_templates();
	$integrations = digages_rm_integrations();
	if ( ! isset( $templates[ $key ] ) || ! digages_rm_integration_installed( $integrations[ $key ] ) ) {
		return new WP_Error( 'missing_plugin', __( 'Install the matching plugin before importing this template.', 'digages-role-manager' ) );
	}
	$data = $templates[ $key ];
	$roles = digages_role_manager_get_roles();
	if ( isset( $roles[ $data['slug'] ] ) || get_role( $data['slug'] ) ) {
		return new WP_Error( 'role_exists', __( 'This role already exists. Edit it in Manage Roles; importing never overwrites a role.', 'digages-role-manager' ) );
	}
	$data += array(
		'template' => $key, 'inherit_role' => '', 'redirect_url' => '',
		'login_redirect' => admin_url( 'admin.php?page=' . $data['allowed_menus'][0] ),
		'color_scheme' => 'default', 'status' => 'active',
		'created' => current_time( 'mysql' ), 'modified' => current_time( 'mysql' ),
	);
	if ( ! add_role( $data['slug'], $data['name'], array( 'read' => true ) ) ) {
		return new WP_Error( 'role_failed', __( 'The role could not be created.', 'digages-role-manager' ) );
	}
	$roles[ $data['slug'] ] = $data;
	digages_role_manager_save_roles( $roles );
	digages_rm_sync_plugin_capabilities();
	digages_role_manager_log( get_current_user_id(), 'imported_role_template', $data['slug'] );
	return $data['slug'];
}

add_action( 'admin_post_digages_rm_import_template', function() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'digages_rm_import_template' );
	$key = isset( $_POST['template'] ) && is_string( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
	$result = digages_rm_import_template( $key );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'back_link' => true ) );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=digages-rm-role-templates&drm_template_imported=1' ) );
	exit;
} );

function digages_rm_render_templates() {
	$integrations = digages_rm_integrations();
	?>
	<div class="digages-rm-card digages-rm-templates" aria-labelledby="digages-rm-templates-title">
		<h2 id="digages-rm-templates-title"><?php esc_html_e( 'Optional Role Templates', 'digages-role-manager' ); ?></h2>
		<p><?php esc_html_e( 'Import only the roles you need, then assign them to users. Plugin permissions work while the matching plugin is active and pause when it is deactivated. Existing roles are never overwritten.', 'digages-role-manager' ); ?></p>
		<?php if ( isset( $_GET['drm_template_imported'] ) ) : ?>
			<p role="status"><?php esc_html_e( 'Role imported. You can customize it in Manage Roles.', 'digages-role-manager' ); ?></p>
		<?php endif; ?>
		<?php foreach ( digages_rm_role_templates() as $key => $template ) :
			$integration = $integrations[ $key ];
			$installed = digages_rm_integration_installed( $integration );
			$exists = get_role( $template['slug'] ) || digages_role_manager_get_role( $template['slug'] );
			?>
			<section class="digages-rm-template">
				<h3><?php echo esc_html( $template['name'] ); ?></h3>
				<p><strong><?php echo esc_html( $integration['label'] ); ?></strong><br>
				<?php echo esc_html( $integration['ready'] ? __( 'Active', 'digages-role-manager' ) : ( $installed ? __( 'Installed — permissions waiting for activation / dependencies', 'digages-role-manager' ) : __( 'Not installed', 'digages-role-manager' ) ) ); ?></p>
				<p><?php echo esc_html( $template['description'] ); ?></p>
				<ul><?php foreach ( $template['allowed_actions'] as $action ) : ?><li><?php echo esc_html( $integration['actions'][ $action ] ); ?></li><?php endforeach; ?></ul>
				<?php if ( $exists ) : ?>
					<p><?php esc_html_e( 'Role already exists.', 'digages-role-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=digages-rm-roles' ) ); ?>"><?php esc_html_e( 'Manage Roles', 'digages-role-manager' ); ?></a></p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="digages_rm_import_template">
						<input type="hidden" name="template" value="<?php echo esc_attr( $key ); ?>">
						<?php wp_nonce_field( 'digages_rm_import_template' ); ?>
						<button class="button button-secondary" <?php disabled( ! $installed ); ?>><?php esc_html_e( 'Import Role', 'digages-role-manager' ); ?></button>
					</form>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
}

/** Render the standalone Role Templates submenu page. */
function digages_role_manager_role_templates_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ) );
	}
	?>
	<div class="wrap digages-rm-wrap">
		<?php
		$digages_rm_page_title = __( 'Role Templates', 'digages-role-manager' );
		include DIGAGES_RM_DIR . 'includes/header2.php';
		digages_rm_render_templates();
		?>
	</div>
	<?php
}

/** Return a managed role even if another role appears first on the user. */
function digages_rm_user_role_data( $user = null ) {
	$user = $user ?: wp_get_current_user();
	if ( ! $user || in_array( 'administrator', (array) $user->roles, true ) || ! empty( $user->allcaps['administrator'] ) ) {
		return null;
	}
	$roles = digages_role_manager_get_roles();
	foreach ( (array) $user->roles as $slug ) {
		if ( isset( $roles[ $slug ] ) ) {
			return $roles[ $slug ];
		}
	}
	return null;
}

function digages_rm_plugin_action_allowed( $action, $data = null ) {
	$data = null === $data ? digages_rm_user_role_data() : $data;
	if ( ! $data || 'active' !== ( $data['status'] ?? 'active' ) ) {
		return false;
	}
	$family = strstr( $action, '_', true );
	$integrations = digages_rm_integrations();
	return isset( $integrations[ $family ]['actions'][ $action ] ) && $integrations[ $family ]['ready']
		&& in_array( $action, (array) ( $data['allowed_actions'] ?? array() ), true );
}

function digages_rm_sync_plugin_capabilities() {
	foreach ( digages_role_manager_get_roles() as $slug => $data ) {
		$role = get_role( $slug );
		if ( ! $role ) { continue; }
		foreach ( digages_rm_integrations() as $integration ) {
			foreach ( $integration['actions'] as $action => $label ) {
				$cap = 'drm_' . $action;
				$allowed = digages_rm_plugin_action_allowed( $action, $data );
				if ( $allowed && ! $role->has_cap( $cap ) ) { $role->add_cap( $cap ); }
				if ( ! $allowed && isset( $role->capabilities[ $cap ] ) ) { $role->remove_cap( $cap ); }
			}
		}
	}
}
add_action( 'init', 'digages_rm_sync_plugin_capabilities', 20 );

function digages_rm_plugin_pages() {
	$pages = array(
		'digages-direct-payments' => 'woodp_view_payments',
		'digages-direct-invoices' => 'ddi_view_invoices',
		'digages-direct-invoices-create' => 'ddi_create_invoices',
		'digages-direct-invoices-settings' => 'ddi_manage_settings',
		'digages-direct-invoices-about' => 'ddi_view_invoices',
		'digages_direct_invoices_onboarding' => 'ddi_manage_settings',
		'digages-engraver-orders' => 'engraver_view_orders',
		'digages-engraver' => 'engraver_manage_templates',
	);
	foreach ( array( 'bank-transfer', 'mobile-money', 'cryptocurrency', 'p2p', 'messages', 'about', 'license', 'currencies', 'workflow', 'payment-methods' ) as $suffix ) {
		$pages[ 'direct-payments-' . $suffix ] = 'woodp_manage_settings';
	}
	return $pages;
}

// Hidden plugin settings pages must also be selectable in the role editor.
add_filter( 'digages_rm_admin_menu_pages', function( $menus ) {
	$integrations = digages_rm_integrations();
	foreach ( digages_rm_plugin_pages() as $slug => $permission ) {
		$family = strstr( $permission, '_', true );
		if ( ! digages_rm_integration_installed( $integrations[ $family ] ) ) { continue; }
		$parent = 'ddi' === $family ? 'digages-direct-invoices' : 'woocommerce';
		if ( ! isset( $menus[ $parent ] ) ) {
			$menus[ $parent ] = array( 'title' => 'ddi' === $family ? $integrations['ddi']['label'] : __( 'WooCommerce', 'digages-role-manager' ), 'slug' => $parent, 'children' => array() );
		}
		if ( ! isset( $menus[ $parent ]['children'][ $slug ] ) ) {
			$menus[ $parent ]['children'][ $slug ] = array( 'title' => ucwords( str_replace( array( '-', '_' ), ' ', $slug ) ), 'slug' => $slug );
		}
	}
	return $menus;
} );

/** Read only GET/POST, never cookies, when identifying a privileged operation. */
function digages_rm_request_value( $key ) {
	$value = $_POST[ $key ] ?? $_GET[ $key ] ?? '';
	return is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '';
}

function digages_rm_plugin_ajax_actions() {
	$map = array(
		'get_order_details' => 'woodp_view_payments', 'confirm_order' => 'woodp_manage_payments', 'cancel_order' => 'woodp_manage_payments',
		'digages_engraver_view_order' => 'engraver_view_orders', 'digages_engraver_mark_done' => 'engraver_update_status',
		'digages_engraver_toggle_active' => 'engraver_manage_templates', 'digages_engraver_delete_template' => 'engraver_manage_templates',
	);
	foreach ( array( 'save_payment_method', 'upload_payment_image', 'delete_payment_method', 'toggle_payment_method', 'save_setup', 'load_setup' ) as $suffix ) {
		$map[ 'digages_woodp_' . $suffix ] = 'woodp_manage_settings';
	}
	$ddi = array(
		'get_invoice' => 'view_invoices', 'download_pdf' => 'view_invoices', 'get_pdf_html' => 'view_invoices',
		'upload_generated_pdf' => 'send_invoices', 'preview_email' => 'create_invoices',
		'get_customers' => 'create_invoices', 'get_payment_account' => 'create_invoices', 'get_woo_products' => 'create_invoices',
		'save_invoice' => digages_rm_request_value( 'edit_id' ) ? 'edit_invoices' : 'create_invoices',
		'save_customer' => digages_rm_request_value( 'customer_id' ) ? 'edit_invoices' : 'create_invoices',
		'send_invoice' => 'send_invoices', 'send_sample_invoice' => 'send_invoices',
		'delete_invoice' => 'delete_invoices', 'change_status' => 'change_status',
	);
	foreach ( array( 'save_settings', 'save_account_tabs', 'save_payment_account', 'delete_payment_account', 'sync_payment_accounts', 'upload_logo', 'upload_pdf_texture', 'remove_logo', 'save_onboarding_state', 'save_onboarding_business_info', 'save_template_editor', 'send_test_email', 'preview_template_page', 'download_template_pdf_sample' ) as $suffix ) {
		$ddi[ $suffix ] = 'manage_settings';
	}
	$bulk = digages_rm_request_value( 'bulk_action' );
	$ddi['bulk_action'] = 'delete' === $bulk ? 'delete_invoices' : ( in_array( $bulk, array( 'view_invoice', 'download_receipt' ), true ) ? 'view_invoices' : 'change_status' );
	foreach ( $ddi as $suffix => $permission ) { $map[ 'digages_direct_invoices_' . $suffix ] = 'ddi_' . $permission; }
	return $map;
}

function digages_rm_request_permission() {
	if ( wp_doing_ajax() ) {
		$map = digages_rm_plugin_ajax_actions();
		return $map[ digages_rm_request_value( 'action' ) ] ?? '';
	}
	$pages = digages_rm_plugin_pages();
	$page = digages_rm_request_value( 'page' );
	if ( 'digages-direct-invoices-create' === $page && digages_rm_request_value( 'edit' ) ) { return 'ddi_edit_invoices'; }
	if ( 'digages-engraver-orders' === $page && isset( $_GET['digages_bulk_apply'] ) ) { return 'engraver_update_status'; }
	if ( 'digages-direct-payments' === $page && isset( $_POST['digages_desktop_form_submitted'] ) ) {
		return 'trash' === digages_rm_request_value( 'bulk_action' ) ? 'woodp_delete_payments' : 'woodp_manage_payments';
	}
	return $pages[ $page ] ?? '';
}

function digages_rm_family_for_file( $file ) {
	$file = wp_normalize_path( $file );
	foreach ( digages_rm_integrations() as $family => $integration ) {
		foreach ( $integration['files'] as $plugin ) {
			$root = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR . '/' . dirname( $plugin ) ) );
			if ( 0 === strpos( $file, $root ) ) { return $family; }
		}
	}
	return '';
}

/** Bridge legacy broad checks only at the plugin's own call site, never globally. */
function digages_rm_plugin_cap_bridge( $allcaps, $caps, $args, $user ) {
	$data = digages_rm_user_role_data( $user );
	if ( ! $data ) { return $allcaps; }
	$requested = $args[0] ?? '';
	if ( 0 === strpos( $requested, 'drm_' ) ) {
		$action = substr( $requested, 4 );
		$allcaps[ $requested ] = digages_rm_plugin_action_allowed( $action, $data );
		return $allcaps;
	}
	if ( ! in_array( $requested, array( 'manage_options', 'manage_woocommerce' ), true ) ) { return $allcaps; }
	$trace = debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 16 );
	$pages = digages_rm_plugin_pages();
	foreach ( $trace as $frame ) {
		// WordPress checks menu registration capabilities inside its own functions.
		if ( in_array( $frame['function'], array( 'add_menu_page', 'add_submenu_page' ), true ) && ! empty( $frame['file'] ) && digages_rm_family_for_file( $frame['file'] ) ) {
			$slug = $frame['args'][ 'add_menu_page' === $frame['function'] ? 3 : 4 ] ?? '';
			$action = $pages[ $slug ] ?? '';
			$allcaps[ $requested ] = $action && digages_rm_plugin_action_allowed( $action, $data );
			return $allcaps;
		}
	}
	foreach ( $trace as $i => $frame ) {
		if ( 'current_user_can' !== $frame['function'] ) { continue; }
		$family = digages_rm_family_for_file( $frame['file'] ?? '' );
		$caller = $trace[ $i + 1 ]['function'] ?? '';
		$permission = digages_rm_request_permission();
		// Page checks and AJAX permission checks only. Onboarding, Stripe and
		// "is administrator" helpers must retain their real broad capability.
		$page_callbacks = array( 'digages_direct_invoices_invoices_page', 'digages_direct_invoices_create_invoice_page', 'digages_direct_invoices_settings_page', 'digages_engraver_template_form_page', 'digages_engraver_orders_page', 'digages_woodp_render_payment_methods_page', 'digages_woodp_handle_form_submission', 'digages_woodp_save_payment_methods_instructions' );
		$ajax_check = wp_doing_ajax() && ( 'digages_direct_invoices_verify_admin_capability' === $caller || ( $caller && false !== has_action( 'wp_ajax_' . digages_rm_request_value( 'action' ), $caller ) ) );
		if ( $family && 0 === strpos( $permission, $family . '_' ) && ( $ajax_check || in_array( $caller, $page_callbacks, true ) ) ) {
			$allcaps[ $requested ] = digages_rm_plugin_action_allowed( $permission, $data );
		}
		break;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'digages_rm_plugin_cap_bridge', 20, 4 );

/** Replace menu requirements with narrow capabilities before WP builds navigation. */
add_action( 'admin_menu', function() {
	$data = digages_rm_user_role_data();
	if ( ! $data ) { return; }
	global $menu, $submenu;
	$pages = digages_rm_plugin_pages();
	// WooCommerce removes submenu index 0 as its assumed automatic parent.
	// For staff without order access, that entry can be our first real page.
	$woo_pages = array(
		'digages-direct-payments' => array( __( 'Direct Payments', 'digages-role-manager' ), 'digages_direct_orders_page_callback' ),
		'digages-engraver-orders' => array( __( 'Engraver Orders', 'digages-role-manager' ), 'digages_engraver_orders_page' ),
		'digages-engraver' => array( __( 'Engraver', 'digages-role-manager' ), 'digages_engraver_templates_page' ),
	);
	foreach ( $woo_pages as $slug => $page ) {
		if ( ! function_exists( $page[1] ) || ! digages_rm_plugin_action_allowed( $pages[ $slug ], $data ) ) { continue; }
		$found = false;
		foreach ( (array) ( $submenu['woocommerce'] ?? array() ) as $item ) {
			if ( $item[2] === $slug ) { $found = true; break; }
		}
		if ( ! $found ) { add_submenu_page( 'woocommerce', $page[0], $page[0], 'drm_' . $pages[ $slug ], $slug, $page[1] ); }
	}
	foreach ( (array) $menu as $index => $item ) {
		if ( isset( $pages[ $item[2] ] ) ) { $menu[ $index ][1] = 'drm_' . $pages[ $item[2] ]; }
		if ( 'woocommerce' === $item[2] && ( digages_rm_plugin_action_allowed( 'woodp_view_payments', $data ) || digages_rm_plugin_action_allowed( 'engraver_view_orders', $data ) || digages_rm_plugin_action_allowed( 'engraver_manage_templates', $data ) ) ) {
			$menu[ $index ][1] = 'read';
		}
	}
	foreach ( (array) $submenu as $parent => $items ) {
		foreach ( $items as $index => $item ) {
			if ( isset( $pages[ $item[2] ] ) ) { $submenu[ $parent ][ $index ][1] = 'drm_' . $pages[ $item[2] ]; }
		}
	}
}, 998 );

function digages_rm_deny_plugin_request( $permission ) {
	digages_role_manager_log( get_current_user_id(), 'blocked_action:' . $permission, digages_rm_request_value( 'action' ) ?: digages_rm_request_value( 'page' ) );
	digages_role_manager_send_alert( get_current_user_id(), $permission );
	$message = __( 'You are not permitted to perform this plugin action.', 'digages-role-manager' );
	if ( wp_doing_ajax() ) { wp_send_json_error( array( 'message' => $message ), 403 ); }
	wp_die( esc_html( $message ), '', array( 'response' => 403, 'back_link' => true ) );
}

/** Inspect registered handlers so unmapped private plugin endpoints fail closed. */
function digages_rm_private_plugin_handler( $hook ) {
	global $wp_filter;
	if ( empty( $wp_filter[ $hook ] ) ) { return false; }
	foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			try {
				$fn = $callback['function'];
				$reflection = is_array( $fn ) ? new ReflectionMethod( $fn[0], $fn[1] ) : new ReflectionFunction( $fn );
				if ( digages_rm_family_for_file( $reflection->getFileName() ?: '' ) ) { return true; }
			} catch ( Throwable $e ) { continue; }
		}
	}
	return false;
}

function digages_rm_guard_plugin_request() {
	$data = digages_rm_user_role_data();
	if ( ! $data ) { return; }
	$permission = digages_rm_request_permission();
	$action = digages_rm_request_value( 'action' );
	if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && ( ! is_string( $_REQUEST['action'] ) || wp_unslash( $_REQUEST['action'] ) !== $action ) ) {
		digages_rm_deny_plugin_request( 'ambiguous_action' );
	}
	if ( wp_doing_ajax() && ! $permission ) {
		$public_actions = array(
			'digages_engraver_upload_image', 'digages_direct_payment_report_woodp',
			'digages_update_order_status', 'digages_upload_screenshot', 'digages_upload_screenshot_skip', 'digages_resend_order_email', 'digages_add_order_to_cart',
			'digages_woodp_select_popup_record', 'digages_crypto_get_price_ajax', 'digages_check_currency_availability', 'digages_fetch_payment_methods', 'digages_send_p2p_confirmation', 'digages_send_p2p_confirmation_skip',
			'digages_direct_invoices_customer_payment_sent', 'digages_direct_invoices_public_start_woocommerce_checkout',
			'digages_direct_invoices_stripe_create_intent', 'digages_direct_invoices_stripe_create_setup_intent', 'digages_direct_invoices_stripe_confirm_setup_intent', 'digages_direct_invoices_stripe_confirm_payment', 'digages_direct_invoices_stripe_cancel_recurring',
		);
		// Some legacy licensing endpoints also have nopriv hooks. Only known
		// customer-facing endpoints are exempt from staff admin restrictions.
		if ( ! in_array( $action, $public_actions, true ) && digages_rm_private_plugin_handler( 'wp_ajax_' . $action ) ) { digages_rm_deny_plugin_request( 'unmapped_plugin_action' ); }
		return;
	}
	global $pagenow;
	if ( 'admin-post.php' === $pagenow && ! has_action( 'admin_post_nopriv_' . $action ) && digages_rm_private_plugin_handler( 'admin_post_' . $action ) ) {
		digages_rm_deny_plugin_request( 'unmapped_plugin_action' );
	}
	if ( ! $permission ) { return; }
	if ( ! digages_rm_plugin_action_allowed( $permission, $data ) ) { digages_rm_deny_plugin_request( $permission ); }
	if ( ! wp_doing_ajax() && ! empty( $data['allowed_menus'] ) && ! in_array( digages_rm_request_value( 'page' ), $data['allowed_menus'], true ) ) { digages_rm_deny_plugin_request( $permission ); }
	// Legacy WOODP handlers accept arbitrary WooCommerce order IDs. Restrict
	// both details and mutations to orders actually paid through WOODP.
	if ( 0 === strpos( $permission, 'woodp_' ) && 'woodp_manage_settings' !== $permission ) {
		if ( wp_doing_ajax() ) {
			// get_order_details reads GET; confirmation/cancellation read POST.
			// Match the handler exactly when both sources contain an ID.
			$id = 'get_order_details' === $action ? ( $_GET['id'] ?? 0 ) : ( $_POST['id'] ?? 0 );
			$ids = array( $id );
		} else {
			$ids = (array) ( $_POST['post'] ?? array() );
		}
		foreach ( $ids as $id ) {
			$order = is_scalar( $id ) ? wc_get_order( absint( $id ) ) : false;
			if ( ! digages_rm_order_in_scope( $order, 'woodp' ) ) { digages_rm_deny_plugin_request( $permission ); }
		}
	}
	if ( 'digages_engraver_view_order' === $action && wp_doing_ajax() ) {
		$order = wc_get_order( absint( digages_rm_request_value( 'order_id' ) ) );
		if ( ! digages_rm_order_in_scope( $order, 'engraver', absint( digages_rm_request_value( 'item_id' ) ) ) ) { digages_rm_deny_plugin_request( $permission ); }
	}
	if ( 'digages_direct_invoices_upload_generated_pdf' === $action && 'receipt' === digages_rm_request_value( 'type' ) && ! digages_rm_plugin_action_allowed( 'ddi_change_status', $data ) ) {
		digages_rm_deny_plugin_request( 'ddi_change_status' );
	}
}
add_action( 'admin_init', 'digages_rm_guard_plugin_request', -999 );

function digages_rm_order_in_scope( $order, $family, $item_id = 0 ) {
	if ( ! $order instanceof WC_Order ) { return false; }
	if ( 'woodp' === $family ) { return 'digages_direct_payments' === $order->get_payment_method(); }
	if ( 'engraver' === $family && $item_id ) {
		foreach ( $order->get_items() as $item ) {
			if ( $item_id === $item->get_id() && $item->get_meta( '_digages_engraver_data' ) ) { return true; }
		}
	}
	return false;
}

/** Cosmetic controls follow the same server-side permissions, including popups. */
add_action( 'admin_head', function() {
	$data = digages_rm_user_role_data();
	$pages = digages_rm_plugin_pages();
	if ( ! $data || ! isset( $pages[ digages_rm_request_value( 'page' ) ] ) ) { return; }
	$rules = array(
		'engraver_update_status' => '.digages-mark-done, .digages-engraver-wrap select[name="bulk_action"], .digages-engraver-wrap input[name="digages_bulk_apply"]',
		'ddi_edit_invoices' => 'a[href*="page=digages-direct-invoices-create"][href*="edit="], #ddi-edit-customer-btn',
		'ddi_change_status' => '.ddi-quick-status, .ddi-popup-status-select, .ddi-popup-apply-status, .ddi-row-send-receipt, .ddi-popup-send-receipt, .ddi-row-send-reminder, .ddi-popup-send-reminder, select[id^="ddi-bulk-action"] option[value^="status_"], select[id^="ddi-bulk-action"] option[value="send_receipt"], select[id^="ddi-bulk-action"] option[value="send_reminder"]',
		'ddi_delete_invoices' => 'select[id^="ddi-bulk-action"] option[value="delete"]',
		'ddi_send_invoices' => '#ddi-send-email, #ddi-send-whatsapp, #ddi-send-telegram, .ddi-popup-send-channel',
		'woodp_delete_payments' => 'select[name="bulk_action"] option[value="trash"]',
	);
	$selectors = array();
	foreach ( $rules as $permission => $selector ) {
		if ( ! digages_rm_plugin_action_allowed( $permission, $data ) ) { $selectors[] = $selector; }
	}
	foreach ( $pages as $slug => $permission ) {
		if ( ! digages_rm_plugin_action_allowed( $permission, $data ) || ( ! empty( $data['allowed_menus'] ) && ! in_array( $slug, $data['allowed_menus'], true ) ) ) {
			$selectors[] = 'a[href$="page=' . $slug . '"], a[href*="page=' . $slug . '&"]';
		}
	}
	if ( $selectors ) {
		// All selectors are fixed strings or fixed slugs from the registry above.
		echo '<style id="digages-rm-plugin-controls">' . implode( ',', $selectors ) . '{display:none!important}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
} );

add_filter( 'woocommerce_prevent_admin_access', function( $prevent ) {
	$data = digages_rm_user_role_data();
	if ( $data && 'active' === ( $data['status'] ?? 'active' ) && digages_role_manager_role_needs_admin_access( $data ) ) { return false; }
	return $prevent;
} );
