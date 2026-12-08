<?php
/**
 * Restock rules configuration template.
 *
 * @package DevDiggers Waitlist for WooCommerce
 */

namespace DDWCWaitingList\Templates\Admin\Configuration;

use DDWCWaitingList\Includes\DDWCWL_Admin_Dashboard;
use DevDiggers\Framework\Includes\DDFW_Layout;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCWL_Restock_Configuration_Template' ) ) {
	/**
	 * Restock rules configuration template class.
	 */
	class DDWCWL_Restock_Configuration_Template {
		/**
		 * Construct.
		 */
		public function __construct() {
			global $ddwcwl_waiting_list;

			$args = [
				[
					'header' => [
						'heading'     => esc_html__( 'Restock Emails', 'devdiggers-waitlist-for-woocommerce' ),
						'description' => esc_html__( 'When stock returns, waiting customers are emailed in the background in batches, first come first served. Works for every stock change: product edits, imports, the REST API, refunds and cancelled orders.', 'devdiggers-waitlist-for-woocommerce' ),
					],
					'fields' => [
						[
							'type'           => 'checkbox',
							'label'          => esc_html__( 'Automatic Emails', 'devdiggers-waitlist-for-woocommerce' ),
							'checkbox_label' => esc_html__( 'Email waiting customers automatically when stock returns', 'devdiggers-waitlist-for-woocommerce' ),
							'description'    => esc_html__( 'Turn off to send restock emails yourself from the Products screen.', 'devdiggers-waitlist-for-woocommerce' ),
							'id'             => 'ddwcwl-mail-automatically',
							'value'          => $ddwcwl_waiting_list['mail_automatically'],
						],
						[
							'type'              => 'number',
							'label'             => esc_html__( 'Emails per Batch', 'devdiggers-waitlist-for-woocommerce' ),
							'description'       => esc_html__( 'How many customers are emailed in each background batch. Lower it if your mail server limits how many emails you can send at once. Default: 50.', 'devdiggers-waitlist-for-woocommerce' ),
							'id'                => 'ddwcwl-batch-size',
							'value'             => $ddwcwl_waiting_list['batch_size'],
							'custom_attributes' => [
								'min'  => '1',
								'max'  => '500',
								'step' => '1',
							],
						],
					],
				],
				[
					'header'            => [
						'heading'     => esc_html__( 'Smart Restock Rules', 'devdiggers-waitlist-for-woocommerce' ),
						'description' => esc_html__( 'Decide how much stock should trigger emails.', 'devdiggers-waitlist-for-woocommerce' ),
					],
					'after_header_html' => ddfw_get_upgrade_to_pro_section(
						DDWCWL_Admin_Dashboard::ddwcwl_get_upgrade_args(
							'restock-rules',
							esc_html__( 'Match restock emails to the stock you actually have', 'devdiggers-waitlist-for-woocommerce' ),
							esc_html__( 'Pro adds rules for when and how many customers to email, so 3 units never trigger 200 emails.', 'devdiggers-waitlist-for-woocommerce' ),
							[
								esc_html__( 'Minimum stock level before anyone is emailed', 'devdiggers-waitlist-for-woocommerce' ),
								esc_html__( 'Customers emailed per unit that comes back; the rest stay in line', 'devdiggers-waitlist-for-woocommerce' ),
							]
						)
					),
				],
				[
					'header'            => [
						'heading'     => esc_html__( 'Early Access Window', 'devdiggers-waitlist-for-woocommerce' ),
						'description' => esc_html__( 'Reward the people who waited.', 'devdiggers-waitlist-for-woocommerce' ),
					],
					'after_header_html' => ddfw_get_upgrade_to_pro_section(
						DDWCWL_Admin_Dashboard::ddwcwl_get_upgrade_args(
							'early-access',
							esc_html__( 'Give your waiting list first dibs on every restock', 'devdiggers-waitlist-for-woocommerce' ),
							esc_html__( 'Pro reserves the product for notified customers for the hours you choose. Everyone else can still join the waiting list, then the product opens to all automatically.', 'devdiggers-waitlist-for-woocommerce' ),
							[
								esc_html__( 'Only customers who got the email can buy during the window', 'devdiggers-waitlist-for-woocommerce' ),
								esc_html__( 'A clear "Reserved until" notice on the product page', 'devdiggers-waitlist-for-woocommerce' ),
								esc_html__( 'Opens to everyone on its own when the window ends', 'devdiggers-waitlist-for-woocommerce' ),
							]
						)
					),
				],
			];

			( new DDFW_Layout() )->get_form_section_layout( $args, 'ddwcwl-restock-configuration-fields' );
		}
	}
}
