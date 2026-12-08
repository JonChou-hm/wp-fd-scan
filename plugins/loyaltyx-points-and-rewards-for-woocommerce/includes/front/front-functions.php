<?php
/**
 * This file handles all front end action callbacks.
 *
 * @package WooCommerce Points and Rewards
 * @version 1.0.0
 */

namespace DDWCPointsAndRewards\Includes\Front;

use DDWCPointsAndRewards\Helper\Rule\DDWCPR_Rule_Helper;
use DDWCPointsAndRewards\Helper\Point\DDWCPR_Point_Helper;
use DDWCPointsAndRewards\Helper\Log\DDWCPR_Log_Helper;
use DDWCPointsAndRewards\Helper\Reward\DDWCPR_Reward_Helper;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCPR_Front_Functions' ) ) {    
	/**
	 * Front functions class
	 */
	class DDWCPR_Front_Functions {
		/**
		 * Configuration Variable
		 *
		 * @var array
		 */
		protected $ddwcpr_configuration;

		/**
		 * Rule Helper Variable
		 *
		 * @var object
		 */
		protected $rule_helper;

		/**
		 * Construct
		 * 
		 * @param array $ddwcpr_configuration
		 */
		public function __construct( $ddwcpr_configuration ) {
			$this->ddwcpr_configuration = $ddwcpr_configuration;
			$this->rule_helper          = new DDWCPR_Rule_Helper( $ddwcpr_configuration );
		}

		/**
		 * Add woocommerce menu function
		 *
		 * @param array $items
		 * @return array
		 */
		public function ddwcpr_add_woocommerce_menu( $items ) {
			$customer_logout_endpoint = get_option( 'woocommerce_logout_endpoint' );

			// Remove the logout menu item.
			if ( ! empty( $items[ $customer_logout_endpoint ] ) ) {
				$logout = $items[ $customer_logout_endpoint ];
				unset( $items[ $customer_logout_endpoint ] );
			}

			// Insert your custom endpoint.
			$items[ $this->ddwcpr_configuration['my_account_endpoint'] ] = $this->ddwcpr_configuration['my_account_endpoint_title'];

			// Insert back the logout item.
			if ( ! empty( $logout ) ) {
				$items[ $customer_logout_endpoint ] = $logout;
			}

			return $items;
		}

		/**
		 * Add Query Vars function
		 *
		 * @param array $vars
		 * @return array
		 */
		public function ddwcpr_add_query_vars( $vars ) {
			$vars[] = $this->ddwcpr_configuration['my_account_endpoint'];
			return $vars;
		}

		/**
		 * Add my account endpoint content function
		 *
		 * @return void
		 */
		public function ddwcpr_add_my_account_endpoint_content() {
			echo do_shortcode( $this->ddwcpr_configuration['points_dashboard_shortcode'] );
		}

		/**
		 * Change Endpoint Title function
		 *
		 * @param string $title
		 * @return string
		 */
		public function ddwcpr_change_endpoint_title( $title ) {
			global $wp_query;

			// New page title.
			if ( is_main_query() && in_the_loop() && is_account_page() ) {
				if ( isset( $wp_query->query_vars[ $this->ddwcpr_configuration['my_account_endpoint'] ] ) ) {
					$title = $this->ddwcpr_configuration['my_account_endpoint_title'];
				}
			}

			return $title;
		}

		/**
		 * Remove Sidebar from custom menu page function
		 *
		 * @param array $sidebars_widgets
		 * @return array
		 */
		public function ddwcpr_remove_sidebar_from_custom_menu_page( $sidebars_widgets ) {
			global $wp_query;

			if ( isset( $wp_query->query_vars[ $this->ddwcpr_configuration['my_account_endpoint'] ] ) && empty( $this->ddwcpr_configuration['enable_widgets_my_account_endpoint'] ) && is_account_page() ) {
				return [ false ];
			}

			return $sidebars_widgets;
		}

		/**
		 * Points Dashboard shortcode content function
		 * 
		 * @return string
		 */
		public function ddwcpr_get_points_dashboard_shortcode_content( $shortcode_args = [] ) {
			$this->ddwcpr_enqueue_front_scripts();
			ob_start();
			require DDWCPR_PLUGIN_FILE . 'templates/shortcodes/points-dashboard.php';
			return ob_get_clean();
		}

		/**
		 * Get available points value shortcode content function
		 * 
		 * @return string
		 */
		public function ddwcpr_get_available_points_value_shortcode_content() {
			$point_helper            = new DDWCPR_Point_Helper( $ddwcpr_configuration );
			$available_redeem_points = $point_helper->ddwcpr_get_user_available_points( get_current_user_id() );
			return $available_redeem_points;
		}

		/**
		 * Front scripts enqueue function
		 *
		 * @return void
		 */
		public function ddwcpr_front_scripts() {
			wp_register_style( 'ddwcpr-front-style', DDWCPR_PLUGIN_URL . 'assets/css/front.css', [], filemtime( DDWCPR_PLUGIN_FILE . 'assets/css/front.css' ) );
			wp_register_script( 'ddwcpr-front-script', DDWCPR_PLUGIN_URL . 'assets/js/front.js', ['jquery'], filemtime( DDWCPR_PLUGIN_FILE . 'assets/js/front.js' ) );
			wp_register_style( 'ddwcpr-widget-style', DDWCPR_PLUGIN_URL . 'assets/css/widget.css', [], filemtime( DDWCPR_PLUGIN_FILE . 'assets/css/widget.css' ) );
			wp_register_script( 'ddwcpr-widget-script', DDWCPR_PLUGIN_URL . 'assets/js/widget.js', [], filemtime( DDWCPR_PLUGIN_FILE . 'assets/js/widget.js' ) );

			wp_localize_script(
				'ddwcpr-front-script',
				'ddwcprFrontObject',
				[
					'ajax' => [
						'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
						'ajaxNonce' => wp_create_nonce( 'ddwcpr-nonce' ),
					],
					'i18n' => [
						'copied' => esc_html__( 'Copied', 'loyaltyx-points-and-rewards-for-woocommerce' ),
					],
					'ddwcpr_configuration' => $this->ddwcpr_configuration,
				]
			);

			wp_localize_script(
				'ddwcpr-widget-script',
				'ddwcprWidgetObject',
				[
					'i18n' => [
						'copied' => esc_html__( 'Copied', 'loyaltyx-points-and-rewards-for-woocommerce' ),
					],
				]
			);

			$custom_css = "
				:root {
					--ddwcpr-details-icon-color                   : " . esc_html( $this->ddwcpr_configuration['details_icon_color'] ) . ";
					--ddwcpr-details-icon-wrapper-background-color: " . esc_html( $this->ddwcpr_configuration['details_icon_wrapper_background_color'] ) . ";
					--ddwcpr-card-background-color                : " . esc_html( $this->ddwcpr_configuration['details_card_background_color'] ) . ";
					--ddwcpr-border-color                         : " . esc_html( $this->ddwcpr_configuration['details_card_border_color'] ) . ";
					--ddwcpr-card-text-color                      : " . esc_html( $this->ddwcpr_configuration['details_card_text_color'] ) . ";
					--ddwcpr-card-points-value-color              : " . esc_html( $this->ddwcpr_configuration['details_card_value_color'] ) . ";
					--ddwcpr-primary-color                        : " . esc_html( $this->ddwcpr_configuration['details_card_value_color'] ) . ";
					--ddwcpr-progress-bar-background-color        : " . esc_html( $this->ddwcpr_configuration['layout_level_progress_bar_background_color'] ) . ";
					--ddwcpr-progress-bar-color                   : " . esc_html( $this->ddwcpr_configuration['layout_level_progress_bar_color'] ) . ";
					--ddwcpr-table-header-text-color              : " . esc_html( $this->ddwcpr_configuration['layout_table_header_text_color'] ) . ";
					--ddwcpr-table-header-background-color        : " . esc_html( $this->ddwcpr_configuration['layout_table_header_background_color'] ) . ";
					--ddwcpr-rule-icons-wrapper-background-color  : " . esc_html( $this->ddwcpr_configuration['layout_rule_icons_wrapper_background_color'] ) . ";
				}
			";

			// wp_enqueue_style( 'ddwcpr-front-inline-style', true );
			wp_add_inline_style( 'ddwcpr-front-style', $custom_css );

			global $wp_query;

			if ( is_account_page() && isset( $wp_query->query_vars[ $this->ddwcpr_configuration['my_account_endpoint'] ] ) ) {
				wp_enqueue_style( 'ddwcpr-front-style' );
				wp_enqueue_script( 'ddwcpr-front-script' );
			}
		}

		/**
		 * Enqueue front scripts function
		 *
		 * @return void
		 */
		public function ddwcpr_enqueue_front_scripts() {
			wp_enqueue_style( 'ddwcpr-front-style' );
			wp_enqueue_script( 'ddwcpr-front-script' );
		}

		/**
		 * Display earning points message function
		 *
		 * @return void
		 */
		public function ddwcpr_display_earning_points_message() {
			$points = $this->rule_helper->ddwcpr_calculate_earning_points_by_product_id( get_the_ID() );

			if ( $points <= 0 ) {
				return; 
			}

			$this->ddwcpr_enqueue_front_scripts();

			if ( is_product() ) {
				$message = $this->ddwcpr_configuration['points_message']['product_page']['message'];
			}

			$this->rule_helper->ddwcpr_get_display_points_earning_message( $points, $message, 'product' );
		}

		/**
		 * Display earning points message on products loop function
		 *
		 * @return void
		 */
		public function ddwcpr_display_earning_points_message_product_loop() {
			$points = $this->rule_helper->ddwcpr_calculate_earning_points_by_product_id( get_the_ID() );

			if ( $points <= 0 ) {
				return; 
			}

			$this->ddwcpr_enqueue_front_scripts();

			$message = $this->ddwcpr_configuration['points_message']['shop_page']['message'];

			$this->rule_helper->ddwcpr_get_display_points_earning_message( $points, $message, 'shop' );
		}

		/**
		 * Display earning points message on cart or checkout function
		 *
		 * @return void
		 */
		public function ddwcpr_display_earning_points_message_on_cart_or_checkout() {
			$points = $this->rule_helper->ddwcpr_calculate_cart_earning_points();

			if ( $points <= 0 ) {
				return; 
			}

			$this->ddwcpr_enqueue_front_scripts();

			if ( is_cart() ) {
				$message = $this->ddwcpr_configuration['points_message']['cart_page']['points_earning']['message'];
			} elseif ( is_checkout() ) {
				$message = $this->ddwcpr_configuration['points_message']['checkout_page']['points_earning']['message'];
			}

			$this->rule_helper->ddwcpr_get_display_points_earning_message( $points, $message );
		}

		/**
		 * Display redeeming points message on cart or checkout function
		 *
		 * @return void
		 */
		public function ddwcpr_display_redeeming_points_message_on_cart_or_checkout() {
			if ( ! is_user_logged_in() ) {
				return;
			}

			$this->ddwcpr_enqueue_front_scripts();

			if ( is_cart() ) {
				$message = $this->ddwcpr_configuration['points_message']['cart_page']['points_redeeming']['message'];
			} elseif ( is_checkout() ) {
				$message = $this->ddwcpr_configuration['points_message']['checkout_page']['points_redeeming']['message'];
			}

			$this->rule_helper->ddwcpr_get_display_points_redeeming_message( $message );
		}

		/**
		 * Display earning points message on order page function
		 *
		 * @return void
		 */
		public function ddwcpr_display_earning_points_message_on_view_order_page( $order_id ) {
			$order = wc_get_order( $order_id );

			$points = $this->rule_helper->ddwcpr_calculate_order_earning_points( $order );

			if ( $points <= 0 ) {
				return; 
			}

			$this->ddwcpr_enqueue_front_scripts();

			$message = $this->ddwcpr_configuration['points_message']['view_order_page']['message'];

			$this->rule_helper->ddwcpr_get_display_points_earning_message( $points, $message );
		}

		/**
		 * Handle WP loaded function
		 *
		 * @return void
		 */
		public function ddwcpr_handle_wp_loaded() {
			if ( ! empty( $_POST['ddwcpr_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ddwcpr_nonce'] ) ), 'ddwcpr_nonce_action' ) ) {
				if ( ! empty( $_POST['ddwcpr_redeem_button_submit'] ) ) {
					$reward_helper = new DDWCPR_Reward_Helper( $this->ddwcpr_configuration );
					$reward_helper->ddwcpr_create_coupon_reward();
				}

				if ( ! empty( $_POST['ddwcpr_apply_reward_points_submit'] ) ) {
					$coupon_code = ! empty( $_POST['ddwcpr_coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['ddwcpr_coupon_code'] ) ) : '';
					$reward_helper = new DDWCPR_Reward_Helper( $this->ddwcpr_configuration );
					$reward_helper->ddwcpr_apply_reward_points_to_cart( $coupon_code );
				}

				if ( ! empty( $_POST['ddwcpr_global_points_conversion_submit'] ) ) {
					$reward_helper = new DDWCPR_Reward_Helper( $this->ddwcpr_configuration );
					$result = $reward_helper->ddwcpr_global_points_conversion_to_coupon();

					if ( is_wp_error( $result ) ) {
						wc_add_notice( $result->get_error_message(), 'error' );
						wp_safe_redirect( add_query_arg( null, null ) );
						exit;
					}
				}
			}
		}

		public function ddwcpr_enqueue_widget_scripts() {
			wp_enqueue_style( 'ddwcpr-widget-style' );
			wp_enqueue_script( 'ddwcpr-widget-script' );

			?>
			<style>
				:root {
					--ddwcpr-widget-primary-color     : <?php echo esc_html( $this->ddwcpr_configuration['widget_primary_color'] ); ?>;
					--ddwcpr-widget-primary-text-color: <?php echo esc_html( $this->ddwcpr_configuration['widget_primary_text_color'] ); ?>;
					--ddwcpr-widget-background-color  : <?php echo esc_html( $this->ddwcpr_configuration['widget_background_color'] ); ?>;
					--ddwcpr-widget-text-color        : <?php echo esc_html( $this->ddwcpr_configuration['widget_text_color'] ); ?>;
					--ddwcpr-widget-muted-text-color  : <?php echo esc_html( $this->ddwcpr_configuration['widget_muted_text_color'] ); ?>;
					--ddwcpr-widget-card-background-color: <?php echo esc_html( $this->ddwcpr_configuration['widget_card_background_color'] ); ?>;
					--ddwcpr-widget-border-color      : <?php echo esc_html( $this->ddwcpr_configuration['widget_border_color'] ); ?>;
					--ddwcpr-widget-side-spacing      : <?php echo esc_html( absint( $this->ddwcpr_configuration['widget_side_spacing'] ) ); ?>px;
					--ddwcpr-widget-bottom-spacing    : <?php echo esc_html( absint( $this->ddwcpr_configuration['widget_bottom_spacing'] ) ); ?>px;
				}
			</style>
			<?php
		}
		public function ddwcpr_render_rewards_widget_icon( $icon = 'gift' ) {
			$icons = self::ddwcpr_get_widget_icons();

			echo wp_kses( $icons[ $icon ] ?? $icons['gift'], [
				'svg'  => [
					'viewBox'     => true,
					'viewbox'     => true,
					'aria-hidden' => true,
					'focusable'   => true,
				],
				'path' => [
					'd' => true,
				],
			] );
		}
		public function ddwcpr_get_widget_rule_points_text( $rule, $additional_data ) {
			if ( 'points_conversion' === $rule['type'] && ! empty( $additional_data['points_value'] ) && ! empty( $additional_data['discount_value'] ) ) {
				return sprintf( esc_html__( '%1$d %2$s = %3$s', 'loyaltyx-points-and-rewards-for-woocommerce' ), $additional_data['points_value'], ddwcpr_get_points_label( $additional_data['points_value'] ), wc_price( $additional_data['discount_value'] ) );
			}

			if ( ! empty( $additional_data['points_type'] ) && 'fixed_points_based_on_amount' === $additional_data['points_type'] ) {
				return sprintf( esc_html__( '+%1$d %2$s for every %3$s', 'loyaltyx-points-and-rewards-for-woocommerce' ), $additional_data['points_value'], ddwcpr_get_points_label( $additional_data['points_value'] ), wc_price( $additional_data['points_per_amount'] ) );
			}

			if ( ! empty( $additional_data['points_type'] ) && 'percentage_points' === $additional_data['points_type'] ) {
				return sprintf( esc_html__( '+%1$s%% as %2$s', 'loyaltyx-points-and-rewards-for-woocommerce' ), $additional_data['points_value'], ddwcpr_get_points_label( $additional_data['points_value'] ) );
			}

			if ( ! empty( $additional_data['points_value'] ) ) {
				$prefix = in_array( $rule['type'], [ 'fixed_discount', 'percentage_discount' ], true ) ? '-' : '+';
				return sprintf( esc_html__( '%1$s%2$d %3$s', 'loyaltyx-points-and-rewards-for-woocommerce' ), $prefix, $additional_data['points_value'], ddwcpr_get_points_label( $additional_data['points_value'] ) );
			}

			return '';
		}
		public function ddwcpr_render_widget_rule_icon( $rule ) {
			$icon_url = ! empty( $rule['icon'] ) ? wp_get_attachment_url( $rule['icon'] ) : ddwcpr_get_rules_icon( $rule['type'] );
			?>
			<span class="ddwcpr-widget-rule-icon">
				<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php echo esc_attr( $rule['name'] ); ?>" />
			</span>
			<?php
		}

		/**
		 * Render the earn content for the widget.
		 * 
		 * @param mixed $user
		 * @param mixed $user_id
		 * @return void
		 */
		public function ddwcpr_render_widget_earn_content( $user, $user_id ) {
			$rule_helper    = new DDWCPR_Rule_Helper( $this->ddwcpr_configuration );
			$log_helper     = new DDWCPR_Log_Helper( $this->ddwcpr_configuration );
			$earning_rules  = $rule_helper->ddwcpr_get_earning_rules( [
				'per_page'     => 100,
				'offset'       => 0,
				'status'       => 'active',
				'current_date' => current_time( 'Y-m-d' ),
				'orderby'      => 'priority',
				'order'        => 'ASC',
			] );
			$visible_rules  = 0;
			$referral_rule  = false;
			$signup_rule    = false;

			?>
			<h4 class="ddwcpr-widget-section-title"><?php esc_html_e( 'Ways to earn', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h4>
			<div class="ddwcpr-widget-rule-list">
				<?php
				if ( ! empty( $earning_rules ) ) {
					foreach ( $earning_rules as $rule ) {
						if ( 'hide' === $rule['show'] ) {
							continue;
						}

						if ( 'referral' === $rule['type'] ) {
							$referral_rule = $rule;
						}

						if ( 'signup' === $rule['type'] ) {
							$signup_rule = $rule;
						}

						++$visible_rules;
						$additional_data = maybe_unserialize( $rule['additional_data'] );
						$points_text     = $this->ddwcpr_get_widget_rule_points_text( $rule, $additional_data );
						?>
						<div class="ddwcpr-widget-rule-card">
							<div class="ddwcpr-widget-rule-card-header">
								<?php $this->ddwcpr_render_widget_rule_icon( $rule ); ?>
								<?php if ( $points_text ) : ?>
									<span class="ddwcpr-widget-points-badge"><?php echo wp_kses_post( $points_text ); ?></span>
								<?php endif; ?>
							</div>
							<h4><?php echo esc_html( $rule['name'] ); ?></h4>
							<p><?php echo esc_html( $rule['description'] ); ?></p>
							<div class="ddwcpr-widget-card-action">
								<?php if ( 'daily_login' === $rule['type'] ) : ?>
									<?php if ( ! $log_helper->ddwcpr_check_daily_login_log_exists( $user_id, current_time( 'Y-m-d' ) ) ) : ?>
										<form method="post">
											<?php wp_nonce_field( 'ddwcpr_nonce_action', 'ddwcpr_nonce' ); ?>
											<input type="hidden" name="ddwcpr_rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>" />
											<button class="ddwcpr-widget-button" type="submit" name="ddwcpr_claim_points_submit" value="submit"><?php esc_html_e( 'Claim Points', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></button>
										</form>
									<?php else : ?>
										<button class="ddwcpr-widget-button" disabled><?php esc_html_e( 'Claimed', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></button>
									<?php endif; ?>
								<?php elseif ( 'referral' === $rule['type'] ) : ?>
									<a class="ddwcpr-widget-button ddwcpr-widget-secondary-link" href="#ddwcpr-widget-referral"><?php esc_html_e( 'View Referral Link', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></a>
								<?php elseif ( 'birthday' === $rule['type'] && empty( get_user_meta( $user_id, '_ddwcpr_birthday', true ) ) ) : ?>
									<a class="ddwcpr-widget-button ddwcpr-widget-secondary-link" href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-account' ) ); ?>"><?php esc_html_e( 'Set Birthday', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></a>
								<?php elseif ( in_array( $rule['type'], [ 'purchase_amount', 'product_purchase', 'review_submission' ], true ) ) : ?>
									<a class="ddwcpr-widget-button ddwcpr-widget-secondary-link" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Shop Now', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></a>
								<?php else : ?>
									<button class="ddwcpr-widget-button" disabled><?php esc_html_e( 'Available', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></button>
								<?php endif; ?>
							</div>
						</div>
						<?php
					}
				}

				if ( ! $visible_rules ) {
					?>
					<p class="ddwcpr-widget-empty-state"><?php esc_html_e( 'No earning methods are available right now.', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></p>
					<?php
				}
				?>
			</div>
			<?php
		}

		/**
		 * Render the redeem content for the widget.
		 * 
		 * @param mixed $user
		 * @return void
		 */
		public function ddwcpr_render_widget_redeem_content( $user ) {
			$rule_helper     = new DDWCPR_Rule_Helper( $this->ddwcpr_configuration );
			$redeeming_rules = $rule_helper->ddwcpr_get_redeeming_rules( [
				'per_page'     => 100,
				'offset'       => 0,
				'status'       => 'active',
				'current_date' => current_time( 'Y-m-d' ),
				'orderby'      => 'priority',
				'order'        => 'ASC',
			] );
			$visible_rules   = 0;
			?>
			<h4 class="ddwcpr-widget-section-title"><?php esc_html_e( 'Redeem rewards', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h4>
			<div class="ddwcpr-widget-rule-list">
				<?php
				if ( ! empty( $redeeming_rules ) ) {
					foreach ( $redeeming_rules as $rule ) {
						if ( 'hide' === $rule['show'] ) {
							continue;
						}

						++$visible_rules;
						$additional_data = maybe_unserialize( $rule['additional_data'] );
						$points_text     = $this->ddwcpr_get_widget_rule_points_text( $rule, $additional_data );
						?>
						<div class="ddwcpr-widget-rule-card">
							<div class="ddwcpr-widget-rule-card-header">
								<?php $this->ddwcpr_render_widget_rule_icon( $rule ); ?>
								<?php if ( $points_text ) : ?>
									<span class="ddwcpr-widget-points-badge"><?php echo wp_kses_post( $points_text ); ?></span>
								<?php endif; ?>
							</div>
							<h4><?php echo esc_html( $rule['name'] ); ?></h4>
							<p><?php echo wp_kses_post( $rule['description'] ); ?></p>
							<form method="post" class="ddwcpr-widget-card-action">
								<?php if ( 'points_conversion' === $rule['type'] && ! empty( $additional_data['points_value'] ) ) : ?>
									<div class="ddwcpr-points-conversion-inputs">
										<input type="number" class="ddwcpr-points-conversion-input" name="ddwcpr_points_conversion_input" value="<?php echo esc_attr( $additional_data['points_value'] ); ?>" data-conversion-rate="<?php echo esc_attr( $additional_data['discount_value'] / $additional_data['points_value'] ); ?>" />
										=
										<div class="ddwcpr-points-conversion-amount">
											<span class="ddwcpr-points-conversion-amount-value"><?php echo esc_html( $additional_data['discount_value'] ); ?></span>
											<span>&nbsp;<?php echo esc_html( get_woocommerce_currency() ); ?></span>
										</div>
									</div>
								<?php endif; ?>
								<?php wp_nonce_field( 'ddwcpr_nonce_action', 'ddwcpr_nonce' ); ?>
								<input type="hidden" name="ddwcpr_rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>" />
								<button class="ddwcpr-widget-button" type="submit" name="ddwcpr_redeem_button_submit" value="submit"><?php esc_html_e( 'Redeem Now', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></button>
							</form>
						</div>
						<?php
					}
				}

				if ( ! $visible_rules ) {
					$this->ddwcpr_render_widget_global_redeem_card();
				}
				?>
			</div>
			<?php
		}

		/**
		 * Render the global redeem card for the widget.
		 * 
		 * @return void
		 */
		public function ddwcpr_render_widget_global_redeem_card() {
			$points_value = ! empty( $this->ddwcpr_configuration['points_redeeming_value'] ) ? absint( $this->ddwcpr_configuration['points_redeeming_value'] ) : 1;
			$amount_value = ! empty( $this->ddwcpr_configuration['points_redeeming_amount'] ) ? floatval( $this->ddwcpr_configuration['points_redeeming_amount'] ) : 1;
			$min_points   = ! empty( $this->ddwcpr_configuration['points_redeeming_min_points'] ) ? absint( $this->ddwcpr_configuration['points_redeeming_min_points'] ) : 0;
			$max_points   = ! empty( $this->ddwcpr_configuration['points_redeeming_max_points'] ) ? absint( $this->ddwcpr_configuration['points_redeeming_max_points'] ) : '';
			$icon_url     = ddwcpr_get_rules_icon( 'points_conversion' );
			?>
			<div class="ddwcpr-widget-rule-card">
				<div class="ddwcpr-widget-rule-card-header">
					<span class="ddwcpr-widget-rule-icon">
						<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php esc_attr_e( 'Points Conversion', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?>" />
					</span>
					<span class="ddwcpr-widget-points-badge"><?php echo wp_kses_post( sprintf( esc_html__( '%1$d %2$s = %3$s', 'loyaltyx-points-and-rewards-for-woocommerce' ), $points_value, ddwcpr_get_points_label( $points_value ), wc_price( $amount_value ) ) ); ?></span>
				</div>
				<h4><?php esc_html_e( 'Points Conversion', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h4>
				<p><?php esc_html_e( 'Redeem your points for a coupon you can apply to your cart.', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></p>
				<form method="post" class="ddwcpr-widget-card-action">
					<div class="ddwcpr-points-conversion-inputs">
						<input type="number" class="ddwcpr-points-conversion-input" name="ddwcpr_points_conversion_input" min="<?php echo esc_attr( $min_points ); ?>" max="<?php echo esc_attr( $max_points ); ?>" value="<?php echo esc_attr( $min_points ? $min_points : $points_value ); ?>" data-conversion-rate="<?php echo esc_attr( $amount_value / $points_value ); ?>" />
						=
						<div class="ddwcpr-points-conversion-amount">
							<span class="ddwcpr-points-conversion-amount-value"><?php echo esc_html( $min_points ? $min_points * $amount_value / $points_value : $amount_value ); ?></span>
							<span>&nbsp;<?php echo esc_html( get_woocommerce_currency() ); ?></span>
						</div>
					</div>
					<?php wp_nonce_field( 'ddwcpr_nonce_action', 'ddwcpr_nonce' ); ?>
					<input type="hidden" name="ddwcpr_global_points_conversion" value="1" />
					<button class="ddwcpr-widget-button" type="submit" name="ddwcpr_global_points_conversion_submit" value="submit"><?php esc_html_e( 'Redeem Now', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></button>
				</form>
			</div>
			<?php
		}

		/**
		 * Render the rewards content for the widget.
		 * 
		 * @param mixed $user_id
		 * @return void
		 */
		public function ddwcpr_render_widget_rewards_content( $user_id ) {
			$reward_helper = new DDWCPR_Reward_Helper( $this->ddwcpr_configuration );
			$rewards       = $reward_helper->ddwcpr_get_coupon_rewards( [
				'user_id'  => $user_id,
				'per_page' => 10,
				'offset'   => 0,
			] );
			?>
			<h4 class="ddwcpr-widget-section-title"><?php esc_html_e( 'Your rewards', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h4>
			<div class="ddwcpr-widget-rewards-list">
				<?php
				if ( ! empty( $rewards ) ) {
					foreach ( $rewards as $reward ) {
						?>
						<div class="ddwcpr-widget-reward-card">
							<div class="ddwcpr-widget-reward-card-header">
								<h4><?php echo esc_html( $reward['type'] ); ?></h4>
								<span class="ddwcpr-widget-status ddwcpr-widget-status-<?php echo esc_attr( $reward['status'] ); ?>"><?php echo esc_html( ddwcpr_get_translation( $reward['status'] ) ); ?></span>
							</div>
							<div class="ddwcpr-widget-coupon-code"><?php ddwcpr_get_copy_text_field( $reward['code'], 16 ); ?></div>
							<div class="ddwcpr-widget-reward-meta">
								<span><?php esc_html_e( 'Created', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?><strong><?php echo esc_html( $reward['date_created'] ); ?></strong></span>
								<span><?php esc_html_e( 'Expiry', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?><strong><?php echo esc_html( $reward['expiry'] ? $reward['expiry'] : esc_html__( 'Never', 'loyaltyx-points-and-rewards-for-woocommerce' ) ); ?></strong></span>
							</div>
							<?php if ( 'active' === $reward['status'] ) : ?>
								<form method="post" class="ddwcpr-apply-reward-form">
									<?php wp_nonce_field( 'ddwcpr_nonce_action', 'ddwcpr_nonce' ); ?>
									<input type="hidden" name="ddwcpr_coupon_code" value="<?php echo esc_attr( $reward['code'] ); ?>" />
									<button type="submit" class="ddwcpr-apply-reward-button" name="ddwcpr_apply_reward_points_submit" value="yes"><?php esc_html_e( 'Apply to Cart', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></button>
								</form>
							<?php endif; ?>
						</div>
						<?php
					}
				} else {
					?>
					<p class="ddwcpr-widget-empty-state"><?php esc_html_e( 'No rewards yet. Redeem points to create your first coupon.', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></p>
					<?php
				}
				?>
			</div>
			<?php
		}
		public function ddwcpr_render_rewards_widget() {
			if ( is_admin() ) {
				return;
			}

			$this->ddwcpr_enqueue_widget_scripts();

			$position_class   = 'ddwcpr-widget-right';
			$visibility_class = 'ddwcpr-widget-visibility-all';
			$is_logged_in     = is_user_logged_in();
			$user             = wp_get_current_user();
			$user_name        = $is_logged_in ? ( $user->display_name ? $user->display_name : $user->user_login ) : '';
			$account_url      = wc_get_page_permalink( 'myaccount' );
			$launcher_icon    = '';
			$logo_url         = '';
			$points           = 0;
			$progress         = 0;

			if ( $is_logged_in ) {
				$point_helper  = new DDWCPR_Point_Helper( $this->ddwcpr_configuration );
				$points        = $point_helper->ddwcpr_get_user_available_points( get_current_user_id() );
				$earned_points = $point_helper->ddwcpr_get_user_earned_points( get_current_user_id() );
			}
			?>
			<div class="ddwcpr-rewards-widget <?php echo esc_attr( $position_class . ' ' . $visibility_class ); ?>" data-ddwcpr-rewards-widget>
				<div class="ddwcpr-rewards-widget-panel" aria-hidden="true">
					<div class="ddwcpr-rewards-widget-header">
						<span class="ddwcpr-rewards-widget-logo">
							<?php $this->ddwcpr_render_rewards_widget_icon( 'gift' ); ?>
						</span>
						<button type="button" class="ddwcpr-rewards-widget-close" aria-label="<?php esc_attr_e( 'Close rewards widget', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?>">
							<?php $this->ddwcpr_render_rewards_widget_icon( 'close' ); ?>
						</button>
					</div>

					<?php if ( $is_logged_in ) : ?>
						<div class="ddwcpr-rewards-widget-hero">
							<div>
								<h3><?php echo esc_html( str_replace( '{user_name}', $user_name, $this->ddwcpr_configuration['widget_logged_in_heading'] ) ); ?></h3>
							</div>
							<p><strong><?php echo esc_html( $points ); ?></strong> <?php echo esc_html( ddwcpr_get_points_label( $points ) ); ?></p>
						</div>
						<div class="ddwcpr-rewards-widget-overview" data-widget-overview>
							<div class="ddwcpr-rewards-widget-actions">
								<button type="button" data-widget-overview-trigger="earn">
									<?php $this->ddwcpr_render_rewards_widget_icon( 'earn' ); ?>
									<span><?php echo esc_html( $this->ddwcpr_configuration['widget_earn_label'] ); ?></span>
									<?php $this->ddwcpr_render_rewards_widget_icon( 'arrow' ); ?>
								</button>
								<button type="button" data-widget-overview-trigger="redeem">
									<?php $this->ddwcpr_render_rewards_widget_icon( 'redeem' ); ?>
									<span><?php echo esc_html( $this->ddwcpr_configuration['widget_redeem_label'] ); ?></span>
									<?php $this->ddwcpr_render_rewards_widget_icon( 'arrow' ); ?>
								</button>
							</div>
							<button type="button" class="ddwcpr-rewards-widget-wide-link" data-widget-overview-trigger="rewards">
								<?php $this->ddwcpr_render_rewards_widget_icon( 'gift' ); ?>
								<span><?php echo esc_html( $this->ddwcpr_configuration['widget_rewards_label'] ); ?></span>
								<?php $this->ddwcpr_render_rewards_widget_icon( 'arrow' ); ?>
							</button>
						</div>
						<div class="ddwcpr-rewards-widget-detail" data-widget-detail>
						<div class="ddwcpr-rewards-widget-tabs" role="tablist">
							<button type="button" class="ddwcpr-rewards-widget-tab ddwcpr-active" data-widget-tab-trigger="earn">
								<?php $this->ddwcpr_render_rewards_widget_icon( 'earn' ); ?>
								<span><?php echo esc_html( $this->ddwcpr_configuration['widget_earn_label'] ); ?></span>
							</button>
							<button type="button" class="ddwcpr-rewards-widget-tab" data-widget-tab-trigger="redeem">
								<?php $this->ddwcpr_render_rewards_widget_icon( 'redeem' ); ?>
								<span><?php echo esc_html( $this->ddwcpr_configuration['widget_redeem_label'] ); ?></span>
							</button>
							<button type="button" class="ddwcpr-rewards-widget-tab" data-widget-tab-trigger="rewards">
								<?php $this->ddwcpr_render_rewards_widget_icon( 'gift' ); ?>
								<span><?php echo esc_html( $this->ddwcpr_configuration['widget_rewards_label'] ); ?></span>
							</button>
						</div>
						<div class="ddwcpr-rewards-widget-content">
							<div class="ddwcpr-rewards-widget-tab-panel ddwcpr-active" data-widget-tab="earn">
								<?php $this->ddwcpr_render_widget_earn_content( $user, get_current_user_id() ); ?>
							</div>
							<div class="ddwcpr-rewards-widget-tab-panel" data-widget-tab="redeem">
								<?php $this->ddwcpr_render_widget_redeem_content( $user ); ?>
							</div>
							<div class="ddwcpr-rewards-widget-tab-panel" data-widget-tab="rewards">
								<?php $this->ddwcpr_render_widget_rewards_content( get_current_user_id() ); ?>
							</div>
						</div>
						</div>
					<?php else : ?>
						<div class="ddwcpr-rewards-widget-guest">
							<h3><?php echo esc_html( $this->ddwcpr_configuration['widget_guest_heading'] ); ?></h3>
							<p><?php echo esc_html( $this->ddwcpr_configuration['widget_guest_description'] ); ?></p>
							<a href="<?php echo esc_url( $account_url ); ?>"><?php esc_html_e( 'Join Now', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></a>
							<small>
								<?php esc_html_e( 'Already have an account?', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?>
								<a href="<?php echo esc_url( $account_url ); ?>"><?php esc_html_e( 'Sign in', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></a>
							</small>
						</div>
					<?php endif; ?>

					<div class="ddwcpr-rewards-widget-branding">
						<?php esc_html_e( 'Powered by', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?>
						<strong><a href="https://devdiggers.com/product/woocommerce-points-and-rewards/" target="_blank"><?php esc_html_e( 'LoyaltyX', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></a></strong>
					</div>
				</div>
				<button type="button" class="ddwcpr-rewards-widget-launcher" aria-expanded="false" aria-label="<?php esc_attr_e( 'Open rewards widget', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?>">
					<?php $this->ddwcpr_render_rewards_widget_icon( 'gift' ); ?>
					<span><?php echo esc_html( $this->ddwcpr_configuration['widget_launcher_label'] ); ?></span>
				</button>
			</div>
			<?php
		}

		/**
		 * Get widget icons function
		 *
		 * @return array
		 */
		public static function ddwcpr_get_widget_icons() {
			return [
				'gift'   => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 12v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5A2.5 2.5 0 1 1 10 4.5C10 6 12 7 12 7z"/><path d="M12 7h4.5A2.5 2.5 0 1 0 14 4.5C14 6 12 7 12 7z"/></svg>',
				'earn'   => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7H14a3.5 3.5 0 0 1 0 7H6"/></svg>',
				'redeem' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 12v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M7 7a2.5 2.5 0 0 1 5 0"/><path d="M12 7a2.5 2.5 0 0 1 5 0"/></svg>',
				'arrow'  => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg>',
				'close'  => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>',
			];
		}
	}
}
