<?php

defined( 'ABSPATH' ) || exit;

final class PromoTix_Embed_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct( 'promotix_embed_widget', __( 'PromoTix Events & Checkout', 'promotix-event-tickets' ), array( 'description' => __( 'Displays the PromoTix event calendar or a featured checkout.', 'promotix-event-tickets' ) ) );
	}

	public function widget( $args, $instance ): void {
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! empty( $instance['title'] ) ) echo $args['before_title'] . esc_html( $instance['title'] ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ( $instance['content'] ?? 'calendar' ) === 'checkout' ) {
			echo PromoTix_Embed::instance()->render( array( 'eventId' => $instance['event_id'] ?? '', 'mode' => $instance['mode'] ?? 'inline' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo PromoTix_Embed::instance()->render_calendar( array( 'columns' => 1, 'action' => ( $instance['mode'] ?? 'modal' ) === 'link' ? 'link' : 'modal' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function form( $instance ): void {
		$title = sanitize_text_field( $instance['title'] ?? '' );
		$content = ( $instance['content'] ?? 'calendar' ) === 'checkout' ? 'checkout' : 'calendar';
		$mode = in_array( $instance['mode'] ?? '', array( 'inline', 'modal', 'link' ), true ) ? $instance['mode'] : 'inline';
		$event_id = PromoTix_Embed::sanitize_event_id( $instance['event_id'] ?? '' );
		$events = PromoTix_Embed::event_options();
		?><p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'promotix-event-tickets' ); ?></label><input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $title ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'content' ) ); ?>"><?php esc_html_e( 'Content:', 'promotix-event-tickets' ); ?></label><select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'content' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'content' ) ); ?>"><option value="calendar" <?php selected( $content, 'calendar' ); ?>><?php esc_html_e( 'Event calendar', 'promotix-event-tickets' ); ?></option><option value="checkout" <?php selected( $content, 'checkout' ); ?>><?php esc_html_e( 'Featured checkout', 'promotix-event-tickets' ); ?></option></select></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'event_id' ) ); ?>"><?php esc_html_e( 'Checkout event:', 'promotix-event-tickets' ); ?></label><select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'event_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'event_id' ) ); ?>"><option value=""><?php esc_html_e( 'Select an event', 'promotix-event-tickets' ); ?></option><?php foreach ( $events as $value => $label ) echo '<option value="' . esc_attr( $value ) . '" ' . selected( $event_id, $value, false ) . '>' . esc_html( $label ) . '</option>'; ?></select></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'mode' ) ); ?>"><?php esc_html_e( 'Display:', 'promotix-event-tickets' ); ?></label><select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'mode' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'mode' ) ); ?>"><?php foreach ( array( 'inline' => __( 'Inline', 'promotix-event-tickets' ), 'modal' => __( 'Button / modal', 'promotix-event-tickets' ), 'link' => __( 'Button / new page', 'promotix-event-tickets' ) ) as $value => $label ) echo '<option value="' . esc_attr( $value ) . '" ' . selected( $mode, $value, false ) . '>' . esc_html( $label ) . '</option>'; ?></select></p><?php
	}

	public function update( $new_instance, $old_instance ): array {
		return array( 'title' => sanitize_text_field( $new_instance['title'] ?? '' ), 'content' => ( $new_instance['content'] ?? '' ) === 'checkout' ? 'checkout' : 'calendar', 'event_id' => PromoTix_Embed::sanitize_event_id( $new_instance['event_id'] ?? '' ), 'mode' => in_array( $new_instance['mode'] ?? '', array( 'inline', 'modal', 'link' ), true ) ? $new_instance['mode'] : 'inline' );
	}
}
