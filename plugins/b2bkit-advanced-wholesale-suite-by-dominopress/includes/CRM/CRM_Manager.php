<?php
namespace B2BKit\CRM;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CRM_Manager {

	public function init() {
		// Restrict orders view to only orders attributed to the sales rep
		add_filter( 'pre_get_posts', array( $this, 'restrict_orders_for_sales_reps' ) );
		
		// Add CRM Dashboard menu
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
	}

	public function restrict_orders_for_sales_reps( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		global $typenow;
		if ( 'shop_order' !== $typenow ) {
			return;
		}

		if ( current_user_can( 'b2bkit_sales_rep' ) && ! current_user_can( 'manage_options' ) ) {
			// User is ONLY a sales rep
			$meta_query = $query->get( 'meta_query' );
			if ( ! is_array( $meta_query ) ) {
				$meta_query = array();
			}

			$meta_query[] = array(
				'key'   => '_b2bkit_sales_rep_id',
				'value' => get_current_user_id(),
			);

			$query->set( 'meta_query', $meta_query );
		}
	}

	public function register_menu() {
		add_menu_page(
			__( 'B2B CRM', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'B2B CRM', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'b2bkit_sales_rep', // Capability: only sales reps (and admins who have this cap) can see it
			'b2bkit-crm',
			array( $this, 'render_dashboard' ),
			'dashicons-groups',
			56
		);
	}

	public function render_dashboard() {
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Sales CRM Dashboard', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></h1>
			<hr class="wp-header-end">
			
			<div class="welcome-panel">
				<div class="welcome-panel-content">
					<h2><?php esc_html_e( 'Welcome to your CRM Dashboard', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></h2>
					<p class="about-description"><?php esc_html_e( 'Manage your assigned companies and track their orders.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></p>
				</div>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Company Name', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th><?php esc_html_e( 'Primary Contact', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th><?php esc_html_e( 'Total Orders', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<!-- Placeholder data representing companies assigned to this rep -->
					<tr>
						<td>ABC Corp</td>
						<td>John Doe</td>
						<td>14</td>
						<td><a href="#" class="button"><?php esc_html_e( 'View Details', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></a></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}
}
