<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Notification detail page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notification_View_Page
 */
class NXTAF_Notification_View_Page {

	/**
	 * Render the notification detail page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$page_slug           = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_notifications_page_slug();
		$page_title          = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'View Notification', 'nxt-affiliate' );
		$context             = isset( $view_data['context'] ) && is_array( $view_data['context'] ) ? $view_data['context'] : array();
		$notification        = isset( $context['notification'] ) && is_array( $context['notification'] ) ? $context['notification'] : array();
		$parent_notification = isset( $context['parent_notification'] ) && is_array( $context['parent_notification'] ) ? $context['parent_notification'] : array();
		$admin_notice        = isset( $view_data['admin_notice'] ) && is_array( $view_data['admin_notice'] ) ? $view_data['admin_notice'] : array();
		$notification_id     = isset( $notification['id'] ) ? absint( $notification['id'] ) : 0;
		$back_url            = add_query_arg( array( 'page' => $page_slug ), admin_url( 'admin.php' ) );
		$resend_url          = wp_nonce_url(
			add_query_arg(
				array(
					'action'          => 'nxtaf_resend_notification',
					'notification_id' => $notification_id,
				),
				admin_url( 'admin-post.php' )
			),
			'nxtaf_resend_notification_' . $notification_id
		);
		$delete_url          = wp_nonce_url(
			add_query_arg(
				array(
					'action'          => 'nxtaf_delete_notification',
					'notification_id' => $notification_id,
				),
				admin_url( 'admin-post.php' )
			),
			'nxtaf_delete_notification_' . $notification_id
		);
		?>
		<div class="wrap nxtaf-notification-view-page">
			<div class="nxtaf-payments-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description"><?php esc_html_e( 'Review the stored notification snapshot, delivery metadata, and resend history for this event.', 'nxt-affiliate' ); ?></p>
				</div>
				<div class="nxtaf-payments-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Notifications', 'nxt-affiliate' ); ?></a>
					<?php if ( ! empty( $notification['can_resend'] ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( $resend_url ); ?>" data-confirm="<?php esc_attr_e( 'Resend this stored notification snapshot?', 'nxt-affiliate' ); ?>"><?php esc_html_e( 'Resend', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
					<a class="button button-link-delete" href="<?php echo esc_url( $delete_url ); ?>" data-confirm="<?php esc_attr_e( 'Delete this notification log entry?', 'nxt-affiliate' ); ?>"><?php esc_html_e( 'Delete', 'nxt-affiliate' ); ?></a>
				</div>
			</div>

			<?php if ( ! empty( $admin_notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $admin_notice['type'] ? 'error' : 'success' ); ?> is-dismissible">
					<p><?php echo esc_html( $admin_notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="nxtaf-payments-sections">
				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-payments-grid">
						<?php self::render_detail_row( __( 'Notification', 'nxt-affiliate' ), isset( $notification['notification_number'] ) ? $notification['notification_number'] : '' ); ?>
						<?php self::render_detail_row( __( 'Channel', 'nxt-affiliate' ), isset( $notification['channel_label'] ) ? $notification['channel_label'] : '' ); ?>
						<?php self::render_detail_row( __( 'Event', 'nxt-affiliate' ), isset( $notification['event_label'] ) ? $notification['event_label'] : '' ); ?>
						<?php self::render_status_row( __( 'Status', 'nxt-affiliate' ), isset( $notification['status'] ) ? $notification['status'] : '', isset( $notification['status_label'] ) ? $notification['status_label'] : __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Recipient', 'nxt-affiliate' ), isset( $notification['recipient_target'] ) ? $notification['recipient_target'] : '' ); ?>
						<?php self::render_detail_row( __( 'Created', 'nxt-affiliate' ), isset( $notification['created_at_display'] ) ? $notification['created_at_display'] : '' ); ?>
						<?php self::render_detail_row( __( 'Sent At', 'nxt-affiliate' ), isset( $notification['sent_at_display'] ) ? $notification['sent_at_display'] : '', __( 'Not sent yet', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Attempts', 'nxt-affiliate' ), isset( $notification['attempt_count'] ) ? (string) $notification['attempt_count'] : '0' ); ?>
						<?php self::render_detail_row( __( 'Related Record', 'nxt-affiliate' ), isset( $notification['related_record_label'] ) ? $notification['related_record_label'] : '' ); ?>
						<?php self::render_detail_row( __( 'Content Type', 'nxt-affiliate' ), isset( $notification['content_type'] ) ? $notification['content_type'] : '' ); ?>
					</div>
					<?php if ( ! empty( $parent_notification ) ) : ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: parent notification number */
								esc_html__( 'This log was created as a resend of %s.', 'nxt-affiliate' ),
								esc_html( isset( $parent_notification['notification_number'] ) ? $parent_notification['notification_number'] : '' )
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $notification['last_error_message'] ) ) : ?>
						<div class="notice notice-error inline"><p><?php echo esc_html( $notification['last_error_message'] ); ?></p></div>
					<?php endif; ?>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Subject', 'nxt-affiliate' ); ?></h2>
					<p><?php echo esc_html( isset( $notification['subject_snapshot'] ) ? $notification['subject_snapshot'] : '' ); ?></p>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Rendered Message', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-notification-preview">
						<?php
						if ( 'text/plain' === ( isset( $notification['content_type'] ) ? $notification['content_type'] : 'text/html' ) ) {
							echo '<pre>' . esc_html( isset( $notification['message_text_snapshot'] ) ? $notification['message_text_snapshot'] : '' ) . '</pre>';
						} else {
							echo wp_kses_post( isset( $notification['message_html_snapshot'] ) ? $notification['message_html_snapshot'] : '' );
						}
						?>
					</div>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one label/value pair.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $fallback Fallback value.
	 * @return void
	 */
	protected static function render_detail_row( $label, $value, $fallback = '' ) {
		?>
		<div class="nxtaf-payments-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div><?php echo esc_html( '' !== (string) $value ? (string) $value : $fallback ); ?></div>
		</div>
		<?php
	}

	/**
	 * Render a status badge row.
	 *
	 * @param string $label Label.
	 * @param string $status Status key.
	 * @param string $status_label Status label.
	 * @return void
	 */
	protected static function render_status_row( $label, $status, $status_label ) {
		?>
		<div class="nxtaf-payments-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div><span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_label ); ?></span></div>
		</div>
		<?php
	}
}
