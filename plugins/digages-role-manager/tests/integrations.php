<?php
/**
 * Integration regression checks against an installed WordPress + sibling plugins.
 * Usage: php tests/integrations.php C:/path/to/wp-load.php free|pro [ajax|menus|settings|templates|role-form]
 * Roles and role-manager options are kept in memory. No invoices are sent.
 */
$bootstrap = $argv[1] ?? '';
if ( ! is_file( $bootstrap ) ) { fwrite( STDERR, "Supply wp-load.php path.\n" ); exit( 1 ); }
$edition = $argv[2] ?? 'free';
$mode = $argv[3] ?? 'menus';
define( 'WP_ADMIN', true );
if ( 'ajax' === $mode ) { define( 'DOING_AJAX', true ); }
require_once dirname( $bootstrap ) . '/wp-includes/plugin.php';
$suffix = 'pro' === $edition ? '-pro' : '';
$test_plugins = array(
	'woocommerce/woocommerce.php', 'digages-role-manager/digages-role-manager.php',
	'direct-payments-for-woocommerce' . $suffix . '/digages.php',
	'digages-direct-invoices' . $suffix . '/digages-direct-invoices.php',
	'digages-engraver' . $suffix . '/digages-engraver.php',
);
if ( 'inactive' === $mode ) { $test_plugins = array_slice( $test_plugins, 0, 2 ); }
add_filter( 'pre_option_active_plugins', function() use ( $test_plugins ) { return $test_plugins; } );
add_filter( 'pre_site_option_active_sitewide_plugins', function() { return array(); } );
$memory = array( 'digages_rm_roles' => array(), 'digages_rm_audit_log' => array(), 'digages_rm_alert_emails' => '' );
foreach ( array_keys( $memory ) as $option ) {
	add_filter( 'pre_option_' . $option, function() use ( &$memory, $option ) { return $memory[ $option ]; } );
	add_filter( 'pre_update_option_' . $option, function( $value, $old ) use ( &$memory, $option ) { $memory[ $option ] = $value; return $old; }, 10, 2 );
}
add_filter( 'pre_wp_mail', function() { throw new RuntimeException( 'Tests must never send mail.' ); } );
require $bootstrap;
require_once ABSPATH . 'wp-admin/includes/admin.php';
// Disable role persistence. add_role() still uses the real WP_Roles implementation.
wp_roles()->use_db = false;
function drm_assert( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	echo "PASS: $message\n";
}
function drm_test_user( $slug ) {
	$user = new WP_User();
	$user->ID = 987654321;
	$user->caps = array( $slug => true );
	$user->get_role_caps();
	$GLOBALS['current_user'] = $user;
	return $user;
}
class DRM_Test_Denied extends RuntimeException {}
add_filter( 'wp_die_handler', function() { return function() { throw new DRM_Test_Denied(); }; } );
add_filter( 'wp_die_ajax_handler', function() { return function() { throw new DRM_Test_Denied(); }; } );
function drm_expect_denied( $callback, $message ) {
	ob_start();
	try { $callback(); } catch ( DRM_Test_Denied $e ) { ob_end_clean(); drm_assert( true, $message ); return; }
	ob_end_clean();
	drm_assert( false, $message );
}

drm_assert( array() === digages_role_manager_get_roles(), 'No automatic template imports' );
if ( 'settings' === $mode ) {
	drm_test_user( 'administrator' );
	ob_start(); digages_role_manager_settings_page(); $html = ob_get_clean();
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	$xpath = new DOMXPath( $dom );
	drm_assert( 1 === $xpath->query( '//form' )->length, 'Settings renders only its settings form' );
	drm_assert( false === strpos( $html, 'Optional Role Templates' ), 'Role templates removed from Settings' );
	drm_assert( 0 === count( digages_role_manager_get_roles() ), 'Viewing Settings does not create roles' );
	echo "Completed settings rendering checks.\n";
	exit;
}
if ( 'templates' === $mode ) {
	drm_test_user( 'administrator' );
	ob_start(); digages_role_manager_role_templates_page(); $html = ob_get_clean();
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	$xpath = new DOMXPath( $dom );
	drm_assert( 3 === $xpath->query( '//section[contains(@class,"digages-rm-template")]' )->length, 'Three role templates render on the standalone page' );
	drm_assert( false !== strpos( $html, 'Role Templates' ), 'Role Templates page header rendered' );
	drm_assert( false === strpos( $html, '(WOODP)' ) && false === strpos( $html, '(DDI)' ), 'Product labels omit abbreviations' );
	drm_assert( 0 === count( digages_role_manager_get_roles() ), 'Viewing Role Templates does not create roles' );
	echo "Completed role template rendering checks.\n";
	exit;
}
if ( 'role-form' === $mode ) {
	drm_test_user( 'administrator' );
	$_GET = array();
	ob_start(); digages_role_manager_edit_role_page(); $html = ob_get_clean();
	drm_assert( false !== strpos( $html, 'id="digages-rm-user-select-wrap"' ), 'User multiselect rendered on role form' );
	drm_assert( false !== strpos( $html, 'name="assigned_users[]"' ) || false !== strpos( $html, 'No users are available for assignment.' ), 'Assignable user options rendered' );
	echo "Completed role form rendering checks.\n";
	exit;
}
if ( 'inactive' === $mode ) {
	foreach ( digages_rm_role_templates() as $key => $template ) {
		$slug = digages_rm_import_template( $key );
		drm_assert( $template['slug'] === $slug, "$key installed but inactive template can be imported" );
		drm_test_user( $slug );
		foreach ( $template['allowed_actions'] as $action ) { drm_assert( ! current_user_can( 'drm_' . $action ), "$action unavailable while dependency inactive" ); }
	}
	echo "Completed inactive dependency checks.\n";
	exit;
}
foreach ( digages_rm_role_templates() as $key => $template ) {
	$slug = digages_rm_import_template( $key );
	drm_assert( $template['slug'] === $slug, "$key template imported" );
	drm_assert( is_wp_error( digages_rm_import_template( $key ) ), "$key duplicate import refused" );
	$user = drm_test_user( $slug );
	drm_assert( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'edit_shop_orders' ), "$key has no broad admin or order capabilities" );
	foreach ( $template['allowed_actions'] as $action ) { drm_assert( current_user_can( 'drm_' . $action ), "$action capability available" ); }
}
drm_assert( ! digages_role_manager_is_allowed_admin_slug( 'digages-engraver', array( 'digages-engraver-orders' ) ), 'Orders slug does not authorize templates' );
drm_assert( ! digages_role_manager_is_allowed_admin_slug( 'digages-direct-invoices-settings', array( 'digages-direct-invoices' ) ), 'Invoices slug does not authorize settings' );

if ( 'full-menu' === $mode ) {
	$key = $argv[4] ?? 'woodp';
	$template = digages_rm_role_templates()[ $key ];
	drm_test_user( $template['slug'] );
	$_GET = array( 'page' => $template['allowed_menus'][0] ); $_POST = array();
	$GLOBALS['pagenow'] = 'admin.php';
	$GLOBALS['plugin_page'] = $_GET['page'];
	$GLOBALS['typenow'] = '';
	$GLOBALS['taxnow'] = '';
	set_current_screen( $_GET['page'] );
	try { require ABSPATH . 'wp-admin/menu.php'; } catch ( Throwable $e ) { fwrite( STDERR, $e->getMessage() . "\n" . $e->getTraceAsString() . "\n" ); exit( 1 ); }
	drm_assert( user_can_access_admin_page(), "$key passes WordPress admin page access" );
	foreach ( $GLOBALS['submenu'] as $parent => $items ) {
		foreach ( $items as $item ) {
			drm_assert( in_array( $item[2], $template['allowed_menus'], true ), "$key visible submenu: " . $item[2] );
		}
	}
	drm_assert( ! current_user_can( 'edit_shop_orders' ), "$key retains no WooCommerce order access after full menu setup" );
	echo "Completed $edition full-menu $key checks.\n";
	exit;
}

if ( 'ajax' === $mode ) {
	drm_test_user( 'drm_invoice_manager' );
	foreach ( array( 'get_invoice', 'get_customers', 'save_invoice', 'save_customer', 'send_invoice', 'get_pdf_html', 'upload_generated_pdf' ) as $action ) {
		$_GET = array(); $_POST = array( 'action' => 'digages_direct_invoices_' . $action );
		digages_rm_guard_plugin_request();
		digages_direct_invoices_verify_admin_capability();
		drm_assert( true, "DDI $action guard and native capability check allow" );
	}
	foreach ( array( 'delete_invoice', 'change_status', 'save_settings', 'save_payment_account' ) as $action ) {
		$_POST = array( 'action' => 'digages_direct_invoices_' . $action );
		drm_expect_denied( 'digages_rm_guard_plugin_request', "DDI $action blocked before handler" );
	}
	$_POST = array( 'action' => 'digages_direct_invoices_save_invoice', 'edit_id' => 'existing' );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'DDI existing invoice update blocked' );
	$_POST = array( 'action' => 'digages_direct_invoices_save_customer', 'customer_id' => 1 );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'DDI existing recipient update blocked' );
	$_POST = array( 'action' => 'digages_direct_invoices_bulk_action', 'bulk_action' => 'status_completed' );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'DDI bulk status change blocked' );
	drm_test_user( 'drm_engraver_packer' );
	$_POST = array( 'action' => 'digages_engraver_view_order' );
	drm_assert( digages_rm_plugin_action_allowed( digages_rm_request_permission() ), 'Engraver details permission allowed' );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'Engraver missing order or item rejected' );
	foreach ( array( 'mark_done', 'toggle_active', 'delete_template' ) as $action ) {
		$_POST = array( 'action' => 'digages_engraver_' . $action );
		drm_expect_denied( 'digages_rm_guard_plugin_request', "Engraver $action blocked" );
	}
	drm_test_user( 'drm_direct_payments_manager' );
	$_POST = array( 'action' => 'confirm_order', 'id' => 0 );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'WOODP invalid order rejected' );
	$_POST = array( 'action' => 'digages_woodp_save_payment_method' );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'WOODP payment settings rejected' );
	if ( 'pro' === $edition ) {
		$_POST = array( 'action' => 'digages_update_activation_key' );
		drm_expect_denied( 'digages_rm_guard_plugin_request', 'Legacy public license endpoint blocked for staff' );
	}
} else {
	foreach ( digages_rm_role_templates() as $key => $template ) {
		drm_test_user( $template['slug'] );
		$_GET = array( 'page' => $template['allowed_menus'][0] ); $_POST = array();
		$GLOBALS['menu'] = array(); $GLOBALS['submenu'] = array();
		$GLOBALS['_registered_pages'] = array(); $GLOBALS['_parent_pages'] = array();
		$GLOBALS['_wp_submenu_nopriv'] = array(); $GLOBALS['_wp_menu_nopriv'] = array();
		$GLOBALS['admin_page_hooks'] = array();
		// Register real plugin menus and a minimal WooCommerce parent as WP does.
		add_menu_page( 'WooCommerce', 'WooCommerce', 'edit_others_shop_orders', 'woocommerce' );
		digages_direct_payments_menu();
		digages_direct_invoices_register_menu();
		digages_engraver_register_menus();
		// Run only Role Manager's late menu callbacks.
		foreach ( $GLOBALS['wp_filter']['admin_menu']->callbacks[998] as $callback ) { call_user_func( $callback['function'] ); }
		digages_role_manager_restrict_menus();
		$visible = array();
		foreach ( $GLOBALS['submenu'] as $items ) { foreach ( $items as $item ) { $visible[] = $item[2]; } }
		foreach ( $template['allowed_menus'] as $page ) {
			drm_assert( in_array( $page, $visible, true ), "$key menu $page retained" );
			$parent = 'ddi' === $key ? 'digages-direct-invoices' : 'woocommerce';
			$hook = get_plugin_page_hookname( $page, $parent );
			drm_assert( isset( $GLOBALS['_registered_pages'][ $hook ] ) && has_action( $hook ), "$key page callback registered" );
		}
		drm_assert( ! in_array( 'digages-direct-invoices-settings', $visible, true ) && ! in_array( 'digages-engraver', $visible, true ), "$key settings and templates hidden" );
		digages_rm_guard_plugin_request();
	}
	drm_test_user( 'drm_engraver_packer' );
	$_GET = array( 'page' => 'digages-engraver-orders', 'digages_bulk_apply' => 'Apply', 'bulk_action' => 'mark_done' );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'Engraver GET bulk mutation blocked' );
	$_GET = array( 'page' => 'digages-engraver' );
	drm_expect_denied( 'digages_rm_guard_plugin_request', 'Engraver template direct URL blocked' );
}

$data = $memory['digages_rm_roles']['drm_invoice_manager'];
$data['status'] = 'inactive';
drm_assert( ! digages_rm_plugin_action_allowed( 'ddi_send_invoices', $data ), 'Disabled role loses plugin permissions' );
$order = new WC_Order();
$order->set_payment_method( 'bacs' );
drm_assert( ! digages_rm_order_in_scope( $order, 'woodp' ), 'Ordinary WooCommerce order is outside WOODP scope' );
$order->set_payment_method( 'digages_direct_payments' );
drm_assert( digages_rm_order_in_scope( $order, 'woodp' ), 'WOODP order is in scope' );
$item = new WC_Order_Item_Product();
$item->set_id( 987654 );
$order->add_item( $item );
drm_assert( ! digages_rm_order_in_scope( $order, 'engraver', 987654 ), 'Non-engraved item is outside Engraver scope' );
$item->add_meta_data( '_digages_engraver_data', array( 'text' => 'Test' ) );
drm_assert( digages_rm_order_in_scope( $order, 'engraver', 987654 ), 'Engraved item is in scope' );
echo "Completed $edition $mode regression checks.\n";
