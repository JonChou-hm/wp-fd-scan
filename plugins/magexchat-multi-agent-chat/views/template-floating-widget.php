<?php
/**
 * Floating WhatsApp chat widget template.
 *
 * Responsible for rendering the frontend floating chat widget
 * and listing available WhatsApp agents.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Views
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! Magexchat_Front_Floating_Widget::magexchat_is_enable() ) {
	return;
}

$magexchat_selected_agents = get_option( 'magexchat_selected_agents', array() );
if ( empty( $magexchat_selected_agents ) ) {
	return;
}

$magexchat_floating_widget_design  = get_option( 'magexchat_floating_widget_design', array() );
$magexchat_floating_widget_display = get_option( 'magexchat_floating_widget_display', array() );

$magexchat_show_offline_agent = ! empty( $magexchat_floating_widget_display['magexchat_show_offline'] ) ? 1 : 0;
$magexchat_widget_title       = ! empty( $magexchat_floating_widget_design['magexchat_widget_title'] ) ? wp_kses_post( $magexchat_floating_widget_design['magexchat_widget_title'] ) : esc_html__( 'Start a Conversation', 'magexchat-multi-agent-chat' );
$magexchat_widget_subtitle    = $magexchat_floating_widget_design['magexchat_widget_subtitle'] ?? '';
$magexchat_widget_custom_icon = ! empty( $magexchat_floating_widget_design['magexchat_widget_icon'] ) ? esc_url( $magexchat_floating_widget_design['magexchat_widget_icon'] ) : esc_url( MAGEXCHAT_PLUGIN_URL . 'assets/images/whatsapp.png' );
$magexchat_show_widget_label  = $magexchat_floating_widget_design['magexchat_show_widget_label'] ?? '1';
$magexchat_widget_label       = $magexchat_floating_widget_design['magexchat_widget_label'] ?? '';
$magexchat_response_text      = $magexchat_floating_widget_design['magexchat_response_text'] ?? '';
$magexchat_widget_icon        = $magexchat_floating_widget_design['magexchat_widget_icon'] ?? '';
$magexchat_widget_position    = ! empty( $magexchat_floating_widget_design['magexchat_widget_position'] ) ? esc_html( $magexchat_floating_widget_design['magexchat_widget_position'] ) : 'right';

$magexchat_display_class = '';
if ( ( $magexchat_floating_widget_display['magexchat_display_desktop'] ?? 'on' ) === 'off' ) {
	$magexchat_display_class .= ' magexchat-hide-on-desktop';
}
if ( ( $floating_widget_display['magexchat_display_mobile'] ?? 'on' ) === 'off' ) {
	$magexchat_display_class .= ' magexchat-hide-on-mobile';
}

$magexchat_display_class .= ' magexchat-align-' . $magexchat_widget_position;

?>

<div class="magexchat-chat-widget<?php echo esc_attr( $magexchat_display_class ); ?>" role="complementary" aria-label="<?php esc_attr_e( 'WhatsApp chat widget', 'magexchat-multi-agent-chat' ); ?>">

	<div class="magexchat-chat-window" id="magexchat-chatWindow" role="dialog" aria-modal="true" aria-labelledby="magexchat-chat-title" aria-hidden="true">

		<div class="magexchat-chat-header">
			<img class="magexchat-widget-icon"
				src="<?php echo esc_url( $magexchat_widget_custom_icon ); ?>"
				alt="<?php esc_attr_e( 'Magexchat', 'magexchat-multi-agent-chat' ); ?>"
				role="presentation">

			<div class="magexchat-chat-head" id="magexchat-chat-title">
				<h3><?php echo wp_kses_post( $magexchat_widget_title ); ?></h3>
				<?php if ( $magexchat_widget_subtitle ) : ?>
					<p><?php echo wp_kses_post( $magexchat_widget_subtitle ); ?></p>
				<?php endif; ?>
			</div>

			<button class="magexchat-close-btn" id="magexchat-closeBtn" aria-label="<?php esc_attr_e( 'Close chat', 'magexchat-multi-agent-chat' ); ?>" type="button">
				<span aria-hidden="true">&times;</span>
			</button>
		</div>

		<div class="magexchat-chat-body" role="region" aria-label="<?php esc_attr_e( 'Available agents', 'magexchat-multi-agent-chat' ); ?>">

			<?php if ( $magexchat_response_text ) : ?>
				<div class="magexchat-chat-response-text">
					<p><?php echo wp_kses_post( $magexchat_response_text ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			$magexchat_rendered_agents = 0;
			/**
			 * Fires before rendering a agent list entry.
			 *
			 * @since 1.0.0
			 */
			do_action( 'magexchat_before_chat_agent_list' );

			foreach ( $magexchat_selected_agents as $magexchat_agent_id ) :

				$magexchat_is_online = Magexchat_Agent_Timing::magexchat_is_agent_online_now( $magexchat_agent_id );

				if ( ! $magexchat_show_offline_agent && ! $magexchat_is_online ) {
					continue;
				}

				++$magexchat_rendered_agents;

				$magexchat_status_text  = $magexchat_is_online ? esc_html__( 'Online', 'magexchat-multi-agent-chat' ) : esc_html__( 'Offline', 'magexchat-multi-agent-chat' );
				$magexchat_status_class = $magexchat_is_online ? 'magexchat-online' : 'magexchat-offline';

				$magexchat_agent_name     = get_the_title( $magexchat_agent_id );
				$magexchat_avatar         = get_post_meta( $magexchat_agent_id, 'magexchat_avatar', true );
				$magexchat_dept           = get_post_meta( $magexchat_agent_id, 'magexchat_dept', true );
				$magexchat_phone          = get_post_meta( $magexchat_agent_id, 'magexchat_number', true );
				$magexchat_pre_text       = get_post_meta( $magexchat_agent_id, 'magexchat_predefined_text', true );
				$magexchat_offline_tx     = get_post_meta( $magexchat_agent_id, 'magexchat_offline', true );
				$magexchat_default_avatar = apply_filters(
					'magexchat_default_agent_avatar',
					MAGEXCHAT_PLUGIN_URL . 'assets/images/whatsapp-default.png'
				);
				$magexchat_avatar  = $magexchat_avatar ? esc_url( $magexchat_avatar ) : esc_url( $magexchat_default_avatar );
				?>

				<?php
				// Build accessible label for agent button.
				$magexchat_agent_aria_label = sprintf(
					/* translators: 1: Agent name, 2: Status (Online/Offline), 3: Department */
					esc_html__( 'Chat with %1$s, %2$s, %3$s', 'magexchat-multi-agent-chat' ),
					esc_html( $magexchat_agent_name ),
					esc_html( $magexchat_status_text ),
					esc_html( $magexchat_dept )
				);
				?>
				<div class="magexchat-support-member <?php echo esc_attr( "$magexchat_status_class" ); ?>"
					role="button"
					tabindex="0"
					aria-label="<?php echo esc_attr( $magexchat_agent_aria_label ); ?>"
					data-phone="<?php echo esc_attr( $magexchat_phone ); ?>"
					data-agentname="<?php echo esc_attr( $magexchat_agent_name ); ?>"
					data-predefinedtext="<?php echo esc_attr( $magexchat_pre_text ); ?>">
					<?php
					/**
					 * Fires before rendering a agent entry.
					 *
					 * @since 1.0.0
					 * @param int $agent_id Agent post ID.
					 */
					do_action( 'magexchat_before_chat_agent', $magexchat_agent_id );
					?>
					<div class="magexchat-support-member-inner">
						<img src="<?php echo esc_url( $magexchat_avatar ); ?>" alt="<?php echo esc_attr( $magexchat_agent_name ); ?>" class="magexchat-member-avatar" role="presentation">

						<div class="magexchat-member-info">
							<div class="magexchat-member-name">
								<span class="magexchat-member-name-text"><?php echo esc_html( $magexchat_agent_name ); ?></span>
								<span class="magexchat-agent-status <?php echo esc_attr( $magexchat_status_class ); ?>" aria-label="<?php echo esc_attr( $magexchat_status_text ); ?>">
									<span aria-hidden="true"><?php echo esc_html( $magexchat_status_text ); ?></span>
								</span>
							</div>

							<div
								class="magexchat-member-role"
								aria-label="
									<?php
										echo esc_attr(
											sprintf(
												/* translators: %s: Agent department name. */
												esc_html__( 'Department: %s', 'magexchat-multi-agent-chat' ),
												esc_html( $magexchat_dept )
											)
										);
									?>
								"
							><?php echo esc_html( $magexchat_dept ); ?></div>

							<?php if ( ! $magexchat_is_online && $magexchat_offline_tx ) : ?>
								<div class="magexchat-member-status" role="status" aria-live="polite"><?php echo esc_html( $magexchat_offline_tx ); ?></div>
							<?php endif; ?>
						</div>
					</div>
					<?php
					/**
					 * Fires after rendering a agent entry.
					 *
					 * @since 1.0.0
					 * @param int $agent_id Agent post ID.
					 */
					do_action( 'magexchat_after_chat_agent', $magexchat_agent_id );
					?>
				</div>

				<?php
			endforeach;
			if ( 0 === $magexchat_rendered_agents ) :
				?>
				<p class="magexchat-no-agents" role="status" aria-live="polite">
					<?php esc_html_e( 'No agents are currently available.', 'magexchat-multi-agent-chat' ); ?>
				</p>
			<?php endif; ?>

			<?php
			/**
			 * Fires after rendering a agent list entry.
			 *
			 * @since 1.0.0
			 */
			do_action( 'magexchat_after_chat_agent_list' );
			?>

		</div>
	</div>

	<button class="magexchat-chat-toggle" id="magexchat-chatToggle" 
		aria-label="<?php esc_attr_e( 'Open WhatsApp chat', 'magexchat-multi-agent-chat' ); ?>"
		aria-expanded="false"
		aria-controls="magexchat-chatWindow"
		type="button">
		<img src="<?php echo esc_url( ! empty( $magexchat_widget_icon ) ? $magexchat_widget_icon : MAGEXCHAT_PLUGIN_URL . 'assets/images/whatsapp.png' ); ?>" alt="<?php esc_attr_e( 'Magexchatx', 'magexchat-multi-agent-chat' ); ?>" role="presentation" aria-hidden="true" >
		<span class="screen-reader-text"><?php esc_html_e( 'Open WhatsApp chat', 'magexchat-multi-agent-chat' ); ?></span>
	</button>

	<?php if ( '1' === $magexchat_show_widget_label && $magexchat_widget_label ) : ?>
		<div class="magexchat-chat-tooltip" id="magexchat-chatTooltip" role="tooltip" aria-hidden="true">
			<?php echo wp_kses_post( $magexchat_widget_label ); ?>
		</div>
	<?php endif; ?>

</div>
