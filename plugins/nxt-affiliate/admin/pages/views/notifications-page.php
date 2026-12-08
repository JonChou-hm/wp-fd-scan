<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Notifications list page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notifications_Page
 */
class NXTAF_Notifications_Page {

	/**
	 * Render the notifications list page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$page_slug    = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_notifications_page_slug();
		$page_title   = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Notifications', 'nxt-affiliate' );
		$filters      = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$list         = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$channels     = isset( $view_data['channels'] ) && is_array( $view_data['channels'] ) ? $view_data['channels'] : array();
		$statuses     = isset( $view_data['statuses'] ) && is_array( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$events       = isset( $view_data['events'] ) && is_array( $view_data['events'] ) ? $view_data['events'] : array();
		$admin_notice = isset( $view_data['admin_notice'] ) && is_array( $view_data['admin_notice'] ) ? $view_data['admin_notice'] : array();
		$items        = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		?>
		<div class="wrap nxtaf-notifications-page">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<hr class="wp-header-end" />

			<?php if ( ! empty( $admin_notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $admin_notice['type'] ? 'error' : 'success' ); ?> is-dismissible">
					<p><?php echo esc_html( $admin_notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<p class="description">
				<?php esc_html_e( 'Review notification delivery history across channels, resend stored snapshots when needed, and keep the log clean for support and audit work.', 'nxt-affiliate' ); ?>
			</p>

			<form class="nxtaf-toolbar" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />
				<div class="nxtaf-toolbar__filters">
					<input
						type="search"
						name="search"
						placeholder="<?php esc_attr_e( 'Search by notification number, recipient, subject, or event', 'nxt-affiliate' ); ?>"
						value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
					/>

					<select name="channel">
						<option value=""><?php esc_html_e( 'Any channel', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $channels as $channel_key => $channel_label ) : ?>
							<option value="<?php echo esc_attr( $channel_key ); ?>" <?php selected( isset( $filters['channel'] ) ? $filters['channel'] : '', $channel_key ); ?>>
								<?php echo esc_html( $channel_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<select name="status">
						<option value=""><?php esc_html_e( 'Any status', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['status'] ) ? $filters['status'] : '', $status_key ); ?>>
								<?php echo esc_html( $status_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<select name="event_key">
						<option value=""><?php esc_html_e( 'Any event', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $events as $event_key => $event_label ) : ?>
							<option value="<?php echo esc_attr( $event_key ); ?>" <?php selected( isset( $filters['event_key'] ) ? $filters['event_key'] : '', $event_key ); ?>>
								<?php echo esc_html( $event_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<input type="date" name="date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
					<input type="date" name="date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'nxt-affiliate' ); ?></button>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></a>
				</div>
			</form>

			<div class="nxtaf-table-wrap">
				<table class="wp-list-table widefat striped table-view-list nxtaf-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Notification', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Date', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Channel', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Event', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Recipient', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Status', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Related Record', 'nxt-affiliate' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'nxt-affiliate' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $items ) ) : ?>
							<tr>
								<td colspan="8" class="nxtaf-empty-state"><?php esc_html_e( 'No notifications matched your current filters.', 'nxt-affiliate' ); ?></td>
							</tr>
						<?php else : ?>
							<?php foreach ( $items as $item ) : ?>
								<?php self::render_row( $item, $page_slug ); ?>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php self::render_pagination( $page_slug, $filters, $list ); ?>
		</div>
		<?php
	}

	/**
	 * Render one notification table row.
	 *
	 * @param array  $item Row data.
	 * @param string $page_slug Page slug.
	 * @return void
	 */
	protected static function render_row( $item, $page_slug ) {
		$notification_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
		$view_url        = add_query_arg(
			array(
				'page'            => $page_slug,
				'action'          => 'view',
				'notification_id' => $notification_id,
			),
			admin_url( 'admin.php' )
		);
		$resend_url      = wp_nonce_url(
			add_query_arg(
				array(
					'action'          => 'nxtaf_resend_notification',
					'notification_id' => $notification_id,
				),
				admin_url( 'admin-post.php' )
			),
			'nxtaf_resend_notification_' . $notification_id
		);
		$delete_url      = wp_nonce_url(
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
		<tr>
			<td>
				<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( isset( $item['notification_number'] ) ? $item['notification_number'] : '' ); ?></a></strong>
				<?php if ( ! empty( $item['subject_snapshot'] ) ) : ?>
					<div class="description"><?php echo esc_html( wp_trim_words( $item['subject_snapshot'], 12, '...' ) ); ?></div>
				<?php endif; ?>
			</td>
			<td>
				<?php echo esc_html( isset( $item['created_at_display'] ) ? $item['created_at_display'] : '' ); ?>
				<?php if ( ! empty( $item['sent_at_display'] ) ) : ?>
					<div class="description">
						<?php
						printf(
							/* translators: %s: sent date */
							esc_html__( 'Sent: %s', 'nxt-affiliate' ),
							esc_html( $item['sent_at_display'] )
						);
						?>
					</div>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( isset( $item['channel_label'] ) ? $item['channel_label'] : '' ); ?></td>
			<td><?php echo esc_html( isset( $item['event_label'] ) ? $item['event_label'] : '' ); ?></td>
			<td><?php echo esc_html( isset( $item['recipient_target'] ) ? $item['recipient_target'] : '' ); ?></td>
			<td>
				<span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( isset( $item['status'] ) ? $item['status'] : '' ); ?>">
					<?php echo esc_html( isset( $item['status_label'] ) ? $item['status_label'] : '' ); ?>
				</span>
				<?php if ( ! empty( $item['last_error_message'] ) ) : ?>
					<div class="description"><?php echo esc_html( $item['last_error_message'] ); ?></div>
				<?php endif; ?>
			</td>
			<td>
				<?php if ( ! empty( $item['related_record_url'] ) ) : ?>
					<a href="<?php echo esc_url( $item['related_record_url'] ); ?>"><?php echo esc_html( isset( $item['related_record_label'] ) ? $item['related_record_label'] : '' ); ?></a>
				<?php else : ?>
					<?php echo esc_html( isset( $item['related_record_label'] ) ? $item['related_record_label'] : ''); ?>
				<?php endif; ?>
			</td>
			<td class="nxtaf-notifications-actions">
				<a class="button button-small" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'nxt-affiliate' ); ?></a>
				<a class="button button-small" href="<?php echo esc_url( $resend_url ); ?>" data-confirm="<?php esc_attr_e( 'Resend this stored notification snapshot?', 'nxt-affiliate' ); ?>"><?php esc_html_e( 'Resend', 'nxt-affiliate' ); ?></a>
				<a class="button button-small button-link-delete" href="<?php echo esc_url( $delete_url ); ?>" data-confirm="<?php esc_attr_e( 'Delete this notification log entry?', 'nxt-affiliate' ); ?>"><?php esc_html_e( 'Delete', 'nxt-affiliate' ); ?></a>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render pagination.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $filters Filters.
	 * @param array  $list Paginated list data.
	 * @return void
	 */
	protected static function render_pagination( $page_slug, $filters, $list ) {
		$total_pages = isset( $list['total_pages'] ) ? max( 1, absint( $list['total_pages'] ) ) : 1;
		$current     = isset( $list['current_page'] ) ? max( 1, absint( $list['current_page'] ) ) : 1;

		if ( $total_pages <= 1 ) {
			return;
		}

		$base_args = $filters;
		unset( $base_args['paged'], $base_args['per_page'], $base_args['date_from_utc'], $base_args['date_to_utc'] );
		?>
		<div class="tablenav">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %d: total items */
						esc_html__( '%d items', 'nxt-affiliate' ),
						isset( $list['total_items'] ) ? absint( $list['total_items'] ) : 0
					);
					?>
				</span>
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( array_merge( array( 'page' => $page_slug, 'paged' => '%#%' ), $base_args ), admin_url( 'admin.php' ) ),
							'format'    => '',
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
							'total'     => $total_pages,
							'current'   => $current,
						)
					)
				);
				?>
			</div>
		</div>
		<?php
	}
}
