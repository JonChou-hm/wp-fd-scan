<?php
/**
 * Audit log list screen.
 *
 * @var \ThunayAuditTrailMonitor\Domain\Queries\AuditLogSearchResult $result
 * @var array<int, string>                              $actorNames
 * @var array<int, string>                              $users
 * @var array<string, string>                           $filters
 * @var array<string, string>                           $eventTypeOptions
 * @var array<string, string>                           $resourceTypeOptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template variables are scoped to the including controller method.
?>
<div class="wrap thunay-audit-trail-monitor">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Audit Log', 'thunay-audit-trail-monitor' ); ?></h1>

	<?php
	$csvExportUrl  = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'export',
				'format' => 'csv',
			)
		),
		'thunay_audit_trail_export'
	);
	$jsonExportUrl = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'export',
				'format' => 'json',
			)
		),
		'thunay_audit_trail_export'
	);
	?>
	<a href="<?php echo esc_url( $csvExportUrl ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'thunay-audit-trail-monitor' ); ?></a>
	<a href="<?php echo esc_url( $jsonExportUrl ); ?>" class="page-title-action"><?php esc_html_e( 'Export JSON', 'thunay-audit-trail-monitor' ); ?></a>

	<form method="get" class="thunay-audit-trail-monitor__filters">
		<input type="hidden" name="page" value="thunay-audit-trail-monitor" />

		<div class="thunay-audit-trail-monitor__filters-row">
			<label>
				<span><?php esc_html_e( 'From', 'thunay-audit-trail-monitor' ); ?></span>
				<input type="date" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>" />
			</label>

			<label>
				<span><?php esc_html_e( 'To', 'thunay-audit-trail-monitor' ); ?></span>
				<input type="date" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>" />
			</label>

			<label>
				<span><?php esc_html_e( 'User', 'thunay-audit-trail-monitor' ); ?></span>
				<select name="actor_id">
					<option value=""><?php esc_html_e( 'All users', 'thunay-audit-trail-monitor' ); ?></option>
					<?php foreach ( $users as $userId => $userLogin ) : ?>
						<option value="<?php echo esc_attr( (string) $userId ); ?>" <?php selected( $filters['actor_id'], (string) $userId ); ?>>
							<?php echo esc_html( $userLogin ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label>
				<span><?php esc_html_e( 'Event', 'thunay-audit-trail-monitor' ); ?></span>
				<select name="event_type">
					<option value=""><?php esc_html_e( 'All events', 'thunay-audit-trail-monitor' ); ?></option>
					<?php foreach ( $eventTypeOptions as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['event_type'], $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label>
				<span><?php esc_html_e( 'Resource', 'thunay-audit-trail-monitor' ); ?></span>
				<select name="resource_type">
					<option value=""><?php esc_html_e( 'All resources', 'thunay-audit-trail-monitor' ); ?></option>
					<?php foreach ( $resourceTypeOptions as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['resource_type'], $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label>
				<span><?php esc_html_e( 'Resource ID', 'thunay-audit-trail-monitor' ); ?></span>
				<input type="number" name="resource_id" value="<?php echo esc_attr( $filters['resource_id'] ); ?>" min="0" />
			</label>

			<label>
				<span><?php esc_html_e( 'Search', 'thunay-audit-trail-monitor' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $filters['s'] ); ?>" />
			</label>

			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'thunay-audit-trail-monitor' ); ?></button>
			<a class="button" href="<?php echo esc_url( remove_query_arg( array( 's', 'date_from', 'date_to', 'actor_id', 'event_type', 'resource_type', 'resource_id', 'paged' ) ) ); ?>">
				<?php esc_html_e( 'Reset', 'thunay-audit-trail-monitor' ); ?>
			</a>
		</div>
	</form>

	<table class="wp-list-table widefat fixed striped thunay-audit-trail-monitor__table">
		<thead>
			<tr>
				<th scope="col" class="column-id"><?php esc_html_e( 'ID', 'thunay-audit-trail-monitor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'thunay-audit-trail-monitor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actor', 'thunay-audit-trail-monitor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Event', 'thunay-audit-trail-monitor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Resource', 'thunay-audit-trail-monitor' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Description', 'thunay-audit-trail-monitor' ); ?></th>
				<th scope="col" class="column-ip"><?php esc_html_e( 'IP', 'thunay-audit-trail-monitor' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $result->items() === array() ) : ?>
			<tr>
				<td colspan="7"><?php esc_html_e( 'No audit entries found.', 'thunay-audit-trail-monitor' ); ?></td>
			</tr>
		<?php endif; ?>

		<?php foreach ( $result->items() as $log ) : ?>
			<?php
			$actorId = $log->actor()->id();

			if ( $log->actor()->isUser() && $actorId !== null ) {
				$actorLabel = $actorNames[ $actorId ] ?? ( '#' . $actorId );
			} else {
				$actorLabel = $log->actor()->type()->value;
			}

			$resourceLabel = $log->resourceType()->value();
			if ( $log->resourceId() !== null ) {
				$resourceLabel .= ' #' . $log->resourceId();
			}

			$detailUrl = admin_url( 'admin.php?page=thunay-audit-trail-monitor&action=view&id=' . $log->id() );
			?>
			<tr>
				<td class="column-id">
					<a href="<?php echo esc_url( $detailUrl ); ?>"><?php echo esc_html( (string) $log->id() ); ?></a>
				</td>
				<td><?php echo esc_html( get_date_from_gmt( $log->createdAt()->format( 'Y-m-d H:i:s' ) ) ); ?></td>
				<td><?php echo esc_html( $actorLabel ); ?></td>
				<td><code><?php echo esc_html( $log->eventType()->value() ); ?></code></td>
				<td><?php echo esc_html( $resourceLabel ); ?></td>
				<td class="column-description"><?php echo esc_html( $log->description() ); ?></td>
				<td class="column-ip"><?php echo esc_html( $log->ipAddress() ?? '—' ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $result->totalPages() > 1 ) : ?>
		<div class="tablenav">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					echo esc_html(
						sprintf(
						/* translators: %s: total number of entries. */
							_n( '%s entry', '%s entries', $result->total(), 'thunay-audit-trail-monitor' ),
							number_format_i18n( $result->total() )
						)
					);
					?>
				</span>

				<span class="pagination-links">
					<?php if ( $result->hasPrevious() ) : ?>
						<a class="prev-page button" href="<?php echo esc_url( add_query_arg( 'paged', $result->page() - 1 ) ); ?>">&lsaquo;</a>
					<?php endif; ?>

					<span class="paging-input">
						<span class="tablenav-paging-text">
							<?php
							echo esc_html(
								sprintf(
									'%d / %d',
									$result->page(),
									max( 1, $result->totalPages() )
								)
							);
							?>
						</span>
					</span>

					<?php if ( $result->hasNext() ) : ?>
						<a class="next-page button" href="<?php echo esc_url( add_query_arg( 'paged', $result->page() + 1 ) ); ?>">&rsaquo;</a>
					<?php endif; ?>
				</span>
			</div>
		</div>
	<?php endif; ?>
</div>
