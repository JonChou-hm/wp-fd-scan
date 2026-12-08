<?php
/**
 * Logs view (SPEC §39, §112).
 *
 * @package WPNewsSync\Receiver
 *
 * @var array<string, mixed> $filters Active filters.
 * @var array{items: array<int, array<string, mixed>>, total: int, pages: int} $result Page of results.
 * @var int                  $paged   Current page.
 */

use WPNewsSync\Receiver\Admin;

defined( 'ABSPATH' ) || exit;
?>
<h1><?php esc_html_e( 'Import logs', 'kloos-newsroom-sync-receiver' ); ?></h1>

<form method="get" class="wns-filters">
	<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_LOGS ); ?>">

	<label for="wns-f-source"><?php esc_html_e( 'Source site', 'kloos-newsroom-sync-receiver' ); ?></label>
	<input type="text" id="wns-f-source" name="source" class="regular-text code" value="<?php echo esc_attr( $filters['source_site'] ); ?>">

	<label for="wns-f-level"><?php esc_html_e( 'Level', 'kloos-newsroom-sync-receiver' ); ?></label>
	<select id="wns-f-level" name="level">
		<option value=""><?php esc_html_e( 'Any', 'kloos-newsroom-sync-receiver' ); ?></option>
		<?php foreach ( array( 'info', 'warning', 'error' ) as $level ) : ?>
			<option value="<?php echo esc_attr( $level ); ?>" <?php selected( $filters['level'], $level ); ?>><?php echo esc_html( $level ); ?></option>
		<?php endforeach; ?>
	</select>

	<label for="wns-f-status"><?php esc_html_e( 'Status', 'kloos-newsroom-sync-receiver' ); ?></label>
	<input type="text" id="wns-f-status" name="status" class="small-text" value="<?php echo esc_attr( $filters['status'] ); ?>" placeholder="failed">

	<label for="wns-f-operation"><?php esc_html_e( 'Operation', 'kloos-newsroom-sync-receiver' ); ?></label>
	<select id="wns-f-operation" name="operation">
		<option value=""><?php esc_html_e( 'Any', 'kloos-newsroom-sync-receiver' ); ?></option>
		<?php foreach ( array( 'publish', 'update', 'delete' ) as $operation ) : ?>
			<option value="<?php echo esc_attr( $operation ); ?>" <?php selected( $filters['operation'], $operation ); ?>><?php echo esc_html( $operation ); ?></option>
		<?php endforeach; ?>
	</select>

	<label for="wns-f-post"><?php esc_html_e( 'Central post ID', 'kloos-newsroom-sync-receiver' ); ?></label>
	<input type="number" id="wns-f-post" name="post_id" min="0" class="small-text" value="<?php echo $filters['central_post_id'] ? esc_attr( (string) $filters['central_post_id'] ) : ''; ?>">

	<label for="wns-f-request"><?php esc_html_e( 'Request ID', 'kloos-newsroom-sync-receiver' ); ?></label>
	<input type="text" id="wns-f-request" name="request_id" class="regular-text code" value="<?php echo esc_attr( $filters['request_id'] ); ?>">

	<label for="wns-f-from"><?php esc_html_e( 'From', 'kloos-newsroom-sync-receiver' ); ?></label>
	<input type="date" id="wns-f-from" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>">
	<label for="wns-f-to"><?php esc_html_e( 'To', 'kloos-newsroom-sync-receiver' ); ?></label>
	<input type="date" id="wns-f-to" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>">

	<?php submit_button( __( 'Filter', 'kloos-newsroom-sync-receiver' ), 'secondary', '', false, array( 'id' => 'wns-submit-filter' ) ); ?>
	<a href="<?php echo esc_url( Admin::url( Admin::PAGE_LOGS ) ); ?>"><?php esc_html_e( 'Reset', 'kloos-newsroom-sync-receiver' ); ?></a>
</form>

<?php if ( ! $result['items'] ) : ?>
	<p><?php esc_html_e( 'Nothing matches.', 'kloos-newsroom-sync-receiver' ); ?></p>
<?php else : ?>
	<table class="wp-list-table widefat striped">
		<caption class="screen-reader-text"><?php esc_html_e( 'Import log', 'kloos-newsroom-sync-receiver' ); ?></caption>
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Time', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Level', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Source', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Central post', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Local post', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Operation', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'HTTP', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Duration', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Message', 'kloos-newsroom-sync-receiver' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $result['items'] as $row ) : ?>
			<?php
			$local = (int) $row['local_post_id'];
			$link  = $local > 0 && current_user_can( 'edit_post', $local ) ? get_edit_post_link( $local ) : '';
			?>
			<tr>
				<td><?php echo esc_html( Admin::local_time( $row['created_at'] ) ); ?></td>
				<td><span class="wns-badge wns-badge--<?php echo esc_attr( 'error' === $row['level'] ? 'error' : ( 'warning' === $row['level'] ? 'warning' : 'ok' ) ); ?>"><?php echo esc_html( $row['level'] ); ?></span></td>
				<td><?php echo esc_html( $row['source_site'] ); ?></td>
				<td><?php echo esc_html( (int) $row['central_post_id'] > 0 ? (string) $row['central_post_id'] : "\u{2013}" ); ?></td>
				<td>
					<?php if ( $link ) : ?>
						<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( (string) $local ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $local > 0 ? (string) $local : "\u{2013}" ); ?>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( $row['operation'] ); ?></td>
				<td><?php echo esc_html( (int) $row['http_status'] > 0 ? (string) $row['http_status'] : "\u{2013}" ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (int) $row['duration_ms'] ) ); ?> ms</td>
				<td>
					<?php echo esc_html( $row['message'] ); ?>
					<?php if ( '' !== $row['request_id'] ) : ?>
						<br><span class="description">ID: <code><?php echo esc_html( $row['request_id'] ); ?></code></span>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>

<?php if ( $result['pages'] > 1 ) : ?>
	<div class="tablenav bottom"><div class="tablenav-pages">
		<span class="displaying-num"><?php echo esc_html( sprintf( /* translators: %s: number of rows. */ _n( '%s item', '%s items', $result['total'], 'kloos-newsroom-sync-receiver' ), number_format_i18n( $result['total'] ) ) ); ?></span>
		<?php
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $result['pages'],
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				)
			)
		);
		?>
	</div></div>
<?php endif; ?>
