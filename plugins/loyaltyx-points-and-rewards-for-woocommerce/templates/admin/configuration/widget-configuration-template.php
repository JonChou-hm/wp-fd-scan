<?php
/**
 * Rewards Widget Configuration template class
 *
 * @package WooCommerce Points and Rewards
 * @version 1.0.0
 */

namespace DDWCPointsAndRewards\Templates\Admin\Configuration;

use DevDiggers\Framework\Includes\DDFW_Layout;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCPR_Widget_Configuration_Template' ) ) {
	/**
	 * Rewards Widget Configuration template class
	 */
	class DDWCPR_Widget_Configuration_Template {
		/**
		 * Construct
		 *
		 * @param array $ddwcpr_configuration Configuration.
		 */
		public function __construct( $ddwcpr_configuration ) {
			$args = [
				[
					'header' => [
						'heading'     => esc_html__( 'Launcher', 'loyaltyx-points-and-rewards-for-woocommerce' ),
						'description' => esc_html__( 'Control where the floating rewards launcher appears and how customers can open their loyalty summary.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
					],
					'fields' => [
						[
							'type'           => 'checkbox',
							'label'          => esc_html__( 'Enable/Disable', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'checkbox_label' => esc_html__( 'Enable Floating Rewards Widget', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description'    => esc_html__( 'Show a branded floating rewards widget on the storefront.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'             => 'ddwcpr-widget-enabled',
							'value'          => $ddwcpr_configuration['widget_enabled'],
						],
						[
							'type'              => 'select',
							'label'             => esc_html__( 'Visibility [Pro]', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description'       => esc_html__( 'Choose the devices where the widget should be visible.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'                => 'ddwcpr-widget-visibility',
							'value'             => 'all',
							'options'           => [
								'all'     => esc_html__( 'Mobile and Desktop', 'loyaltyx-points-and-rewards-for-woocommerce' ),
								'mobile'  => esc_html__( 'Mobile Only', 'loyaltyx-points-and-rewards-for-woocommerce' ),
								'desktop' => esc_html__( 'Desktop Only', 'loyaltyx-points-and-rewards-for-woocommerce' ),
								'hidden'  => esc_html__( 'Do not show', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							],
							'class'             => 'ddfw-upgrade-to-pro-tag-wrapper',
							'custom_attributes' => [
								'disabled' => 'disabled',
							],
						],
						[
							'type'              => 'radio',
							'label'             => esc_html__( 'Position [Pro]', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description'       => esc_html__( 'Choose which side of the storefront the launcher should sit on.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'                => 'ddwcpr-widget-position',
							'value'             => 'right',
							'options'           => [
								'left'  => esc_html__( 'Left', 'loyaltyx-points-and-rewards-for-woocommerce' ),
								'right' => esc_html__( 'Right', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							],
							'class'             => 'ddfw-upgrade-to-pro-tag-wrapper',
							'custom_attributes' => [
								'disabled' => 'disabled',
							],
						],
						[
							'type'        => 'number',
							'label'       => esc_html__( 'Side Spacing', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'Distance from the selected side in pixels.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-side-spacing',
							'value'       => $ddwcpr_configuration['widget_side_spacing'],
						],
						[
							'type'        => 'number',
							'label'       => esc_html__( 'Bottom Spacing', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'Distance from the bottom of the screen in pixels.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-bottom-spacing',
							'value'       => $ddwcpr_configuration['widget_bottom_spacing'],
						],
						[
							'type'              => 'image',
							'label'             => esc_html__( 'Launcher Icon [Pro]', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description'       => esc_html__( 'Optional custom icon shown inside the launcher button.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'                => 'ddwcpr-widget-launcher-icon',
							'class'             => 'ddfw-upgrade-to-pro-tag-wrapper',
							'custom_attributes' => [
								'disabled' => 'disabled',
							],
						],
						[
							'type'        => 'text',
							'label'       => esc_html__( 'Launcher Label', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'Text shown beside the gift icon on the launcher button.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-launcher-label',
							'value'       => $ddwcpr_configuration['widget_launcher_label'],
						],
					],
				],
				[
					'header' => [
						'heading'     => esc_html__( 'Content', 'loyaltyx-points-and-rewards-for-woocommerce' ),
						'description' => esc_html__( 'Customize the customer-facing copy and quick action labels inside the rewards widget.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
					],
					'fields' => [
						[
							'type'        => 'text',
							'label'       => esc_html__( 'Guest Heading', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The main title visitors see when they haven\'t logged in yet.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-guest-heading',
							'value'       => $ddwcpr_configuration['widget_guest_heading'],
						],
						[
							'type'        => 'textarea',
							'label'       => esc_html__( 'Guest Description', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'A short message inviting guests to join your loyalty program.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-guest-description',
							'value'       => $ddwcpr_configuration['widget_guest_description'],
						],
						[
							'type'        => 'text',
							'label'       => esc_html__( 'Logged-in Heading', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The greeting shown to logged-in users. Use {user_name} to show the customer name.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-logged-in-heading',
							'value'       => $ddwcpr_configuration['widget_logged_in_heading'],
						],
						[
							'type'        => 'text',
							'label'       => esc_html__( 'Earn Label', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The text on the button or tab where customers find ways to earn points.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-earn-label',
							'value'       => $ddwcpr_configuration['widget_earn_label'],
						],
						[
							'type'        => 'text',
							'label'       => esc_html__( 'Redeem Label', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The text on the button or tab where customers can turn points into rewards.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-redeem-label',
							'value'       => $ddwcpr_configuration['widget_redeem_label'],
						],
						[
							'type'        => 'text',
							'label'       => esc_html__( 'Rewards Label', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The text on the button or tab showing the customer\'s available coupons.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-rewards-label',
							'value'       => $ddwcpr_configuration['widget_rewards_label'],
						],
					],
				],
				[
					'header' => [
						'heading'     => esc_html__( 'Design', 'loyaltyx-points-and-rewards-for-woocommerce' ),
						'description' => esc_html__( 'Tune the widget colors and optional logo to match your LoyaltyX storefront branding.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
					],
					'fields' => [
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Primary Color', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The main color used for buttons, icons, and highlights across the widget.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-primary-color',
							'value'       => $ddwcpr_configuration['widget_primary_color'],
						],
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Primary Text Color', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The color of the text that sits on top of your primary color elements.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-primary-text-color',
							'value'       => $ddwcpr_configuration['widget_primary_text_color'],
						],
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Widget Background', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The overall background color of the rewards panel.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-background-color',
							'value'       => $ddwcpr_configuration['widget_background_color'],
						],
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Text Color', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The main color for titles and descriptions inside the widget.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-text-color',
							'value'       => $ddwcpr_configuration['widget_text_color'],
						],
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Muted Text Color', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'A softer color used for less important details like dates or secondary info.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-muted-text-color',
							'value'       => $ddwcpr_configuration['widget_muted_text_color'],
						],
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Action Card Background', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The background color for individual task and reward cards.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-card-background-color',
							'value'       => $ddwcpr_configuration['widget_card_background_color'],
						],
						[
							'type'        => 'colorpicker',
							'label'       => esc_html__( 'Border Color', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'The color of the thin lines that separate sections and cards.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'          => 'ddwcpr-widget-border-color',
							'value'       => $ddwcpr_configuration['widget_border_color'],
						],
						[
							'type'              => 'checkbox',
							'label'             => esc_html__( 'Branding [Pro]', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'checkbox_label'    => esc_html__( 'Show Powered by LoyaltyX', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description'       => esc_html__( 'Show a small "Powered by LoyaltyX" link at the bottom of your widget.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'                => 'ddwcpr-widget-show-branding',
							'value'             => 'yes',
							'class'             => 'ddfw-upgrade-to-pro-tag-wrapper',
							'custom_attributes' => [
								'disabled' => 'disabled',
							],
						],
						[
							'type'              => 'image',
							'label'             => esc_html__( 'Logo [Pro]', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'description' => esc_html__( 'Optional logo shown in the top of the widget panel.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'id'                => 'ddwcpr-widget-logo',
							'class'             => 'ddfw-upgrade-to-pro-tag-wrapper',
							'custom_attributes' => [
								'disabled' => 'disabled',
							],
						],
					],
				],
			];

			$layout = new DDFW_Layout();
			$layout->get_form_section_layout( $args, 'ddwcpr-widget-configuration-fields' );

			$this->ddwcpr_render_widget_preview();
		}

		/**
		 * Render widget preview
		 */
		public function ddwcpr_render_widget_preview() {
			?>
			<div id="ddwcpr-widget-live-preview-marker" style="display:none;"></div>
			<?php
		}
	}
}
