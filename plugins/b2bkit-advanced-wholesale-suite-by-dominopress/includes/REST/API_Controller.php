<?php
/**
 * REST API Controller
 *
 * @package B2BKit\REST
 */

namespace B2BKit\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class API_Controller {

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route( 'b2bkit/v1', '/companies', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_companies' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/companies/(?P<id>[\d]+)/credit', array(
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_credit' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/approvals', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_approvals' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/approvals/(?P<id>[\d]+)/action', array(
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'process_approval_action' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/quotes', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_quotes' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/quotes/(?P<id>[\d]+)/messages', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_quote_messages' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_quote_message' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/invoices', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_invoices' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/catalog/categories', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_catalog_categories' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/catalog/rules', array(
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_catalog_rules' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/settings', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_settings' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_settings' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/migration/b2bking/status', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_b2bking_migration_status' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );

		register_rest_route( 'b2bkit/v1', '/migration/b2bking/run', array(
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_b2bking_migration' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			),
		) );
	}

	public function check_permissions() {
		return current_user_can( 'manage_woocommerce' );
	}

	public function get_companies( $request ) {
		global $wpdb;
		$companies = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}b2bkit_companies" );
		return rest_ensure_response( $companies );
	}

	public function update_credit( $request ) {
		$id = $request->get_param( 'id' );
		$amount = floatval( $request->get_param( 'amount' ) ); // Positive to add credit (reduce debt)

		if ( ! $id || ! $amount ) {
			return new \WP_Error( 'invalid_data', 'Missing ID or Amount', array( 'status' => 400 ) );
		}

		global $wpdb;
		// Subtracting amount from balance since balance is what they owe
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}b2bkit_credit_accounts SET balance = balance - %f WHERE company_id = %d", $amount, $id ) );

		return rest_ensure_response( array( 'success' => true ) );
	}

	public function get_approvals( $request ) {
		// Fetch orders with status 'wc-pending-approval'
		$args = array(
			'limit'  => -1,
			'status' => 'pending-approval',
		);
		$orders = wc_get_orders( $args );

		$results = array();
		foreach ( $orders as $order ) {
			$results[] = array(
				'id'          => $order->get_id(),
				'company'     => get_user_meta( $order->get_customer_id(), 'b2bkit_company_id', true ) ?: 'Unknown Company', // Mock fetching real company name
				'buyer'       => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
				'total'       => $order->get_total(),
				'currency'    => $order->get_currency(),
				'date'        => $order->get_date_created()->date( 'Y-m-d H:i:s' ),
			);
		}

		return rest_ensure_response( $results );
	}

	public function process_approval_action( $request ) {
		$order_id = $request->get_param( 'id' );
		$action   = $request->get_param( 'action' ); // 'approve' or 'reject'

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'invalid_order', 'Invalid Order ID', array( 'status' => 404 ) );
		}

		if ( 'approve' === $action ) {
			$order->update_status( 'processing', __( 'Order approved by B2B Administrator.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		} elseif ( 'reject' === $action ) {
			$order->update_status( 'cancelled', __( 'Order rejected by B2B Administrator.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) );
		} else {
			return new \WP_Error( 'invalid_action', 'Invalid Action', array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	public function get_quotes( $request ) {
		global $wpdb;
		$quotes = $wpdb->get_results( "SELECT q.*, c.name as company_name FROM {$wpdb->prefix}b2bkit_quotes q LEFT JOIN {$wpdb->prefix}b2bkit_companies c ON q.company_id = c.id ORDER BY q.created_at DESC" );
		return rest_ensure_response( $quotes );
	}

	public function get_quote_messages( $request ) {
		$quote_id = $request->get_param( 'id' );
		global $wpdb;
		$messages = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}b2bkit_messages WHERE quote_id = %d ORDER BY created_at ASC", $quote_id ) );
		return rest_ensure_response( $messages );
	}

	public function add_quote_message( $request ) {
		$quote_id = $request->get_param( 'id' );
		$message  = sanitize_textarea_field( $request->get_param( 'message' ) );

		if ( empty( $message ) ) {
			return new \WP_Error( 'empty_message', 'Message cannot be empty', array( 'status' => 400 ) );
		}

		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'b2bkit_messages',
			array(
				'quote_id'   => $quote_id,
				'sender_id'  => get_current_user_id(),
				'message'    => $message,
			),
			array( '%d', '%d', '%s' )
		);

		return rest_ensure_response( array( 'success' => true ) );
	}

	public function get_invoices( $request ) {
		global $wpdb;
		$invoices = $wpdb->get_results( "SELECT i.*, c.name as company_name FROM {$wpdb->prefix}b2bkit_invoices i LEFT JOIN {$wpdb->prefix}b2bkit_companies c ON i.company_id = c.id ORDER BY i.due_date DESC" );
		return rest_ensure_response( $invoices );
	}

	public function get_catalog_categories( $request ) {
		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		) );

		$formatted = array();
		if ( ! is_wp_error( $categories ) ) {
			foreach ( $categories as $cat ) {
				$formatted[] = array(
					'id'   => $cat->term_id,
					'name' => $cat->name,
					'slug' => $cat->slug,
				);
			}
		}

		return rest_ensure_response( $formatted );
	}

	public function save_catalog_rules( $request ) {
		$group_id = (int) $request->get_param( 'group_id' );
		$hidden_categories = $request->get_param( 'hidden_categories' ); // Array of category IDs

		if ( ! $group_id ) {
			return new \WP_Error( 'missing_data', 'Group ID is required', array( 'status' => 400 ) );
		}

		global $wpdb;
		
		// Very simple implementation: Delete existing hide_category rules for this group, then insert new ones.
		// In a full production plugin, we would use the Rule_Engine API to create formal rules.
		// Since we have direct DB access here, we will create a rule per category.
		
		// Find any existing visibility rule for this group
		$rule_id = $wpdb->get_var( $wpdb->prepare( "
			SELECT r.id FROM {$wpdb->prefix}b2bkit_rules r
			JOIN {$wpdb->prefix}b2bkit_rule_conditions rc ON r.id = rc.rule_id
			WHERE r.type = 'visibility' AND rc.type = 'customer_group' AND rc.value = %s
		", (string) $group_id ) );

		if ( ! $rule_id ) {
			$wpdb->insert( "{$wpdb->prefix}b2bkit_rules", array(
				'name' => "Visibility for Group " . $group_id,
				'type' => 'visibility',
				'priority' => 10
			) );
			$rule_id = $wpdb->insert_id;

			$wpdb->insert( "{$wpdb->prefix}b2bkit_rule_conditions", array(
				'rule_id'  => $rule_id,
				'type'     => 'customer_group',
				'operator' => 'equals',
				'value'    => (string) $group_id
			) );
		}

		// Delete existing hide_category actions for this rule
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}b2bkit_rule_actions WHERE rule_id = %d AND type = 'hide_category'", $rule_id ) );

		// Insert new ones
		if ( is_array( $hidden_categories ) ) {
			foreach ( $hidden_categories as $cat_id ) {
				$wpdb->insert( "{$wpdb->prefix}b2bkit_rule_actions", array(
					'rule_id' => $rule_id,
					'type'    => 'hide_category',
					'value'   => (string) $cat_id
				) );
			}
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Get B2BKit store settings with defaults.
	 */
	public function get_settings() {
		$defaults = array(
			// Main Settings
			'operating_mode'          => 'hybrid', // hybrid, b2b_only
			'enable_quotes'           => true,
			'enable_offers'           => true,
			'enable_purchase_lists'   => true,
			'enable_bulk_order'       => true,
			'enable_subaccounts'      => true,
			'enable_invoices'         => true,

			// Access Restriction
			'guest_access_mode'       => 'none', // none, hide_prices, hide_shop, force_login, quote_only
			'restricted_redirect_url' => '/my-account/',
			'price_replace_text'      => 'Login to view wholesale prices',
			'hide_cart_button_guests' => false,

			// Registration
			'enable_role_dropdown'    => true,
			'registration_at_checkout'=> true,
			'existing_users_can_apply'=> true,
			'manual_approval_all'     => false,
			'default_group'           => 'wholesale',
			'auto_login_registered'   => false,

			// Bulk Order Form
			'bulk_theme'              => 'indigo', // classic, indigo, clean
			'bulk_show_images'        => true,
			'bulk_search_sku'         => true,
			'bulk_enable_csv'         => true,
			'bulk_per_page'           => 20,

			// Tiered Pricing
			'show_price_range_archive'=> true,
			'tier_calculation_mode'   => 'percentage', // percentage, fixed
			'highlight_active_tier'   => true,
			'clickable_table_rows'    => true,
			'show_discount_badge'     => true,

			// Quotes & Offers
			'cart_quote_button'       => 'b2b_only', // disabled, b2b_only, guests_b2b, everyone
			'quote_button_text'       => 'Request a Custom Quote',
			'hide_prices_in_quote_mode'=> false,
			'single_use_offers'       => true,

			// Subaccounts
			'enable_company_hierarchy'=> true,
			'allow_subaccount_orders' => true,
			'require_order_approval'  => true,
			'default_spending_limit'  => 5000,
			'subaccount_view_orders'  => true,

			// Invoices & Documents
			'auto_generate_pdf'       => true,
			'company_name'            => get_bloginfo( 'name' ),
			'company_vat_id'          => '',
			'company_address'         => '',
			'payment_terms'           => 'Net 30 days upon invoice receipt.',
			'invoice_footer_notes'    => 'Thank you for your business.',

			// Language & Labels
			'label_quote_btn'         => 'Request a Custom Quote',
			'label_wholesale_badge'   => 'Wholesale Exclusive',
			'label_tiered_title'      => 'Volume Pricing Matrix',
			'label_pending_notice'    => 'Your wholesale account is currently under review by our compliance team.',

			// Advanced & VIES
			'enable_vies_vat'         => true,
			'auto_tax_exempt_valid_vat'=> true,
			'cache_price_rules'       => true,
		);

		$saved = get_option( 'b2bkit_settings', array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

		return rest_ensure_response( $settings );
	}

	/**
	 * Save B2BKit store settings.
	 */
	public function save_settings( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) || ! is_array( $params ) ) {
			return new \WP_Error( 'invalid_data', 'No settings data provided', array( 'status' => 400 ) );
		}

		$current = get_option( 'b2bkit_settings', array() );
		$updated = array_merge( is_array( $current ) ? $current : array(), $params );

		update_option( 'b2bkit_settings', $updated );

		return rest_ensure_response( array(
			'success'  => true,
			'message'  => 'Settings saved successfully',
			'settings' => $updated,
		) );
	}

	/**
	 * Scan database for existing B2BKing data to migrate.
	 */
	public function get_b2bking_migration_status() {
		global $wpdb;

		// Check B2BKing groups
		$groups_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('b2bking_group', 'b2bking_grule')" );
		if ( ! $groups_count ) {
			$groups_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'b2bking_group'" );
		}

		// Check B2BKing dynamic rules
		$rules_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'b2bking_rule'" );

		// Check B2BKing custom roles
		$roles_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'b2bking_custom_role'" );

		// Check B2BKing custom fields
		$fields_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'b2bking_custom_field'" );

		// Check B2BKing conversations and offers
		$conversations_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('b2bking_conversation', 'b2bking_offer')" );

		// Check B2BKing users
		$users_count = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key IN ('b2bking_b2buser', 'b2bking_customergroup', 'b2bking_parent_user')" );

		$total = $groups_count + $rules_count + $roles_count + $fields_count + $conversations_count + $users_count;

		return rest_ensure_response( array(
			'detected'            => $total > 0,
			'total_items'         => $total,
			'groups_count'        => $groups_count,
			'rules_count'         => $rules_count,
			'roles_count'         => $roles_count,
			'fields_count'        => $fields_count,
			'conversations_count' => $conversations_count,
			'users_count'         => $users_count,
		) );
	}

	/**
	 * Run 1-Click Migration from B2BKing to B2BKit.
	 */
	public function run_b2bking_migration() {
		global $wpdb;
		$imported = array(
			'users'  => 0,
			'fields' => 0,
			'roles'  => 0,
		);

		// 1. Migrate Users & User Meta
		$b2b_users = $wpdb->get_results( "
			SELECT DISTINCT user_id FROM {$wpdb->usermeta} 
			WHERE meta_key IN ('b2bking_b2buser', 'b2bking_customergroup', 'b2bking_parent_user')
		" );

		if ( ! empty( $b2b_users ) ) {
			foreach ( $b2b_users as $row ) {
				$uid = (int) $row->user_id;

				$group = get_user_meta( $uid, 'b2bking_customergroup', true );
				if ( $group ) {
					update_user_meta( $uid, 'b2bkit_group', sanitize_text_field( $group ) );
				}
				update_user_meta( $uid, 'b2bkit_customer_status', 'approved' );

				$parent = get_user_meta( $uid, 'b2bking_parent_user', true );
				if ( $parent ) {
					update_user_meta( $uid, 'b2bkit_parent_account', absint( $parent ) );
				}

				$vat = get_user_meta( $uid, 'b2bking_vat_number', true );
				if ( $vat ) {
					update_user_meta( $uid, 'b2bkit_vat_number', sanitize_text_field( $vat ) );
				}

				$imported['users']++;
			}
		}

		// 2. Migrate Custom Fields
		$field_posts = get_posts( array(
			'post_type'      => 'b2bking_custom_field',
			'posts_per_page' => -1,
			'post_status'    => 'any',
		) );

		if ( ! empty( $field_posts ) ) {
			$existing_fields = get_option( 'b2bkit_custom_fields', array() );
			if ( ! is_array( $existing_fields ) ) {
				$existing_fields = array();
			}

			foreach ( $field_posts as $fp ) {
				$existing_fields[] = array(
					'id'       => $fp->ID,
					'label'    => $fp->post_title,
					'type'     => get_post_meta( $fp->ID, 'b2bking_custom_field_type', true ) ?: 'text',
					'required' => get_post_meta( $fp->ID, 'b2bking_custom_field_required', true ) === 'yes',
				);
				$imported['fields']++;
			}
			update_option( 'b2bkit_custom_fields', $existing_fields );
		}

		// 3. Migrate Registration Roles
		$role_posts = get_posts( array(
			'post_type'      => 'b2bking_custom_role',
			'posts_per_page' => -1,
			'post_status'    => 'any',
		) );

		if ( ! empty( $role_posts ) ) {
			$roles_data = get_option( 'b2bkit_registration_roles', array() );
			if ( ! is_array( $roles_data ) ) {
				$roles_data = array();
			}

			foreach ( $role_posts as $rp ) {
				$roles_data[] = array(
					'id'            => $rp->ID,
					'title'         => $rp->post_title,
					'auto_approval' => get_post_meta( $rp->ID, 'b2bking_custom_role_approval', true ) === 'auto',
				);
				$imported['roles']++;
			}
			update_option( 'b2bkit_registration_roles', $roles_data );
		}

		return rest_ensure_response( array(
			'success'  => true,
			'message'  => 'B2BKing data migrated successfully into B2BKit!',
			'imported' => $imported,
		) );
	}
}

