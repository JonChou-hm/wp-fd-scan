<?php
/**
 * Settings page class.
 *
 * Handles the admin settings page for configuring the Woocommerce settings
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Admin
 * @since      1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Floating widget settings page class.
 *
 * Manages the settings page for floating widget configuration.
 *
 * @since 1.0.0
 */
class Magexchat_Woocommerce {
	/**
	 * Initialize the class and set up hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		if ( ! $this->magexchat_is_woocommerce_active() ) {
			return;
		}
		add_action( 'init', array( $this, 'magexchat_display_woocommerce_button' ) );
	}

	/**
	 * Display woocommerce button.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_display_woocommerce_button() {
		$woocommerce_settings = get_option( 'magexchat_woocommerce_settings', array() );
		$woocommerce_position = $woocommerce_settings['magexchat_woocommerce_position'] ?? '';

		switch ( $woocommerce_position ) {
			case 'after-add-to-cart':
				add_action(
					'woocommerce_after_add_to_cart_button',
					array( $this, 'magexchat_render_chat_button' )
				);
				break;
		}
	}

	/**
	 * Render chat button.
	 *
	 * @since 1.0.0
	 */
	public function magexchat_render_chat_button() {
		// Get product and SKU for filtering.
		global $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce core global, not ours to prefix.
		if ( ! $product ) {
			$product = wc_get_product( get_the_ID() );
		}
		$product_sku = $product ? $product->get_sku() : '';

		$woocommerce_settings = get_option( 'magexchat_woocommerce_settings', array() );
		$woocommerce_enabled  = $woocommerce_settings['magexchat_woocommerce_enabled'] ? $woocommerce_settings['magexchat_woocommerce_enabled'] : 'off';
		if ( 'on' !== $woocommerce_enabled ) {
			return;
		}
		$woocommerce_selected_agents = $woocommerce_settings['magexchat_woocommerce_selected_agents'] ?? '';
		if ( ! empty( $woocommerce_selected_agents ) ) {

			ob_start();
			?>
			<div class="magexchat-pro-woocommerce-chat-button">
				
				<?php
				/**
				 * Fires before rendering a woocommerce chat button.
				 */
				do_action( 'magexchat_before_woocommerce_chat_button' );
				?>
		
				<div class="magexchat-woocommerce-chat-button-inner">
					<?php foreach ( $woocommerce_selected_agents as $agent_id ) : ?>
		
						<?php
						$exclude_agent = apply_filters(
							'magexchat_woocommerce_exclude_agent_by_sku',
							false,
							$agent_id,
							$product_sku,
							$product
						);

						if ( $exclude_agent ) {
							continue;
						}

						$is_agent_available = Magexchat_Agent_Timing::magexchat_is_agent_online_now( $agent_id );

						$is_agent_available_text = $is_agent_available
							? esc_html__( 'Online', 'magexchat-multi-agent-chat' )
							: esc_html__( 'Offline', 'magexchat-multi-agent-chat' );

						$is_agent_available_class = $is_agent_available
							? 'magexchat-online'
							: 'magexchat-offline';

						$data = array(
							'agent_name'               => esc_html( get_the_title( $agent_id ) ),
							'agent_button_label'       => esc_html(
								get_post_meta( $agent_id, 'magexchat_label', true )
								? get_post_meta( $agent_id, 'magexchat_label', true )
								: __( 'Chat with me', 'magexchat-multi-agent-chat' )
							),
							'agent_phone'              => esc_attr( get_post_meta( $agent_id, 'magexchat_number', true ) ),
							'agent_predefined_text'    => esc_html(
								get_post_meta( $agent_id, 'magexchat_predefined_text', true )
							),
							'agent_button_shape'       => esc_attr(
								get_post_meta( $agent_id, 'magexchat_shape', true ) ? get_post_meta( $agent_id, 'magexchat_shape', true ) : 'magexchat-square'
							),
							'agent_avatar'             => esc_url( get_post_meta( $agent_id, 'magexchat_avatar', true ) ),
							'agent_offline_text'       => esc_html(
								get_post_meta( $agent_id, 'magexchat_offline', true )
							),
							'is_agent_available'       => $is_agent_available,
							'is_agent_available_text'  => $is_agent_available_text,
							'is_agent_available_class' => esc_attr( $is_agent_available_class ),
						);

						$this->magexchat_button_style( $data );
						?>

					<?php endforeach; ?>
				</div>

				<?php
				/**
				 * Fires after rendering a woocommerce chat button.
				 */
				do_action( 'magexchat_after_woocommerce_chat_button' );
				?>

			</div>
			<?php

			echo wp_kses_post( ob_get_clean() );
		}
	}
	/**
	 * Check if WooCommerce is active.
	 *
	 * @since 1.0.0
	 * @return bool True if WooCommerce is active, false otherwise.
	 */
	private function magexchat_is_woocommerce_active() {
		if ( class_exists( 'WooCommerce' ) ) {
			return true;
		}
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active_plugins = array_merge(
				$active_plugins,
				array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
			);
		}
		return in_array( 'woocommerce/woocommerce.php', $active_plugins, true );
	}


	/**
	 * Render button style.
	 *
	 * @since 1.0.0
	 * @param array $data The data array.
	 * @example
	 * $data = array(
	 *  'agent_name' => 'John Doe',
	 *  'agent_phone' => '1234567890',
	 *  'agent_predefined_text' => 'Hello, how are you?',
	 *  'agent_avatar' => 'https://example.com/avatar.jpg',
	 *  'agent_button_shape' => 'square',
	 *  'is_agent_available' => true,
	 *  'is_agent_available_text' => 'Online',
	 *  'is_agent_available_class' => 'magexchat-online',
	 *  'agent_button_label' => 'Chat with me',
	 *  'agent_offline_text' => 'Offline',
	 * );
	 */
	public static function magexchat_button_style( $data = array() ) {
		if ( ! empty( $data ) ) {
			$agent_name               = $data['agent_name'] ?? '';
			$agent_phone              = $data['agent_phone'] ?? '';
			$agent_predefined_text    = $data['agent_predefined_text'] ?? '';
			$agent_avatar             = $data['agent_avatar'] ?? '';
			$agent_button_shape       = $data['agent_button_shape'] ?? 'magexchat-square';
			$is_agent_available       = $data['is_agent_available'] ?? false;
			$is_agent_available_text  = $data['is_agent_available_text'] ?? '';
			$is_agent_available_class = $data['is_agent_available_class'] ?? '';
			$agent_button_label       = $data['agent_button_label'] ?? '';
			$agent_offline_text       = $data['agent_offline_text'] ?? '';

			$button_classes   = array();
			$button_classes[] = $is_agent_available_class;
			$button_classes[] = $agent_button_shape;
			$button_classes[] = $agent_avatar ? 'magexchat-avatar' : 'magexchat-no-avatar';
			$status_class     = $is_agent_available ? 'magexchat-online' : 'magexchat-offline';

			?>
			<div class="magexchat-button-wrap">
				<a href="#" class="magexchat-button <?php echo ( isset( $button_classes ) && ! empty( $button_classes ) ) ? esc_attr( implode( ' ', $button_classes ) ) : ''; ?>" data-phone="<?php echo esc_attr( $agent_phone ); ?>" data-agentname="<?php echo esc_attr( $agent_name ); ?>" data-predefinedtext="<?php echo esc_attr( $agent_predefined_text ); ?>">
					<div class="magexchat-button-icon">
						<?php if ( $agent_avatar ) { ?>
							<img src="<?php echo esc_url( $agent_avatar ); ?>" alt="<?php echo esc_attr( $agent_name ); ?>" width="80" height="80">
						<?php } ?>
					</div>
					<div class="magexchat-button-info">
						<div class="magexchat-button-info-inner">
							<div class="magexchat-btn-agent-name"><?php echo esc_html( $agent_name ); ?><span class="magexchat-btn-agent-avail <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $is_agent_available_text ); ?></span></div>
							<div class="magexchat-btn-agent-text">
								<?php echo esc_html( $agent_button_label ); ?>
							</div>
							<?php if ( ! $is_agent_available ) { ?>
							<div class="magexchat-btn-agent-status">
								<?php echo esc_html( $agent_offline_text ); ?>
							</div>
							<?php } ?>
						</div>
					</div>
				</a>
			</div>
			<?php
		}
	}
}
