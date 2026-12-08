<?php
/**
 * Saved filter sets table and publishing checklist sidebar.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, mixed>> $rows       Prepared filter set rows.
 *     @type int                              $total      Total saved filter set count.
 *     @type string                           $new_url    Manual editor URL, when included.
 *     @type string                           $setup_url  Setup wizard admin URL.
 * }
 */

defined( 'ABSPATH' ) || exit;
$kufs_can_configure = true;
?>
<div class="kufs-content-with-sidebar">
	<div class="kufs-overview-card" data-kufs-filter-set-list>
		<div class="kufs-overview-card__header">
			<div>
				<h2 class="kufs-card-title"><?php esc_html_e( 'Saved filter sets', 'keyideas-universal-filter-search' ); ?></h2>
				<p class="kufs-card-description">
					<?php
					printf(
						/* translators: %d: filter set count. */
						esc_html( _n( '%d set available for product archives.', '%d sets available for product archives.', $args['total'], 'keyideas-universal-filter-search' ) ),
						absint( $args['total'] )
					);
					?>
				</p>
			</div>
			<div class="kufs-overview-card__actions">
				<?php if ( $kufs_can_configure ) : ?>
					<a class="kufs-btn-secondary" href="<?php echo esc_url( $args['new_url'] ); ?>"><?php esc_html_e( 'Create filter set', 'keyideas-universal-filter-search' ); ?></a>
				<?php else : ?>
					<button type="button" class="kufs-btn-secondary" disabled><?php esc_html_e( 'Create filter set', 'keyideas-universal-filter-search' ); ?></button>
				<?php endif; ?>
			</div>
		</div>

		<?php
?>
		<?php if ( empty( $args['rows'] ) ) : ?>
			<div class="kufs-empty-state">
				<span class="dashicons dashicons-filter" aria-hidden="true"></span>
				<h3 class="kufs-card-title"><?php esc_html_e( 'No filter sets yet', 'keyideas-universal-filter-search' ); ?></h3>
				<p class="kufs-card-description"><?php esc_html_e( 'Create a filter set yourself, or use the setup wizard to generate a starter set from detected WooCommerce sources.', 'keyideas-universal-filter-search' ); ?></p>
				<div class="kufs-empty-state__actions">
					<?php if ( $kufs_can_configure ) : ?>
						<a class="kufs-btn-primary" href="<?php echo esc_url( $args['new_url'] ); ?>"><?php esc_html_e( 'Create filter set', 'keyideas-universal-filter-search' ); ?></a>
					<?php endif; ?>
					<a class="kufs-btn-secondary" href="<?php echo esc_url( $args['setup_url'] ); ?>"><?php esc_html_e( 'Use setup wizard', 'keyideas-universal-filter-search' ); ?></a>
				</div>
			</div>
		<?php else : ?>
			<table class="widefat kufs-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Filter set', 'keyideas-universal-filter-search' ); ?></th>
						<th><?php esc_html_e( 'Assignment', 'keyideas-universal-filter-search' ); ?></th>
						<th><?php esc_html_e( 'Filters', 'keyideas-universal-filter-search' ); ?></th>
						<th><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'keyideas-universal-filter-search' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'keyideas-universal-filter-search' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $args['rows'] as $kufs_row ) : ?>
						<tr>
							<td class="kufs-table__cell--title"><?php if ( $kufs_can_configure ) : ?><a href="<?php echo esc_url( $kufs_row['edit_url'] ); ?>"><?php endif; ?><strong><?php echo esc_html( $kufs_row['name'] ); ?></strong><?php if ( $kufs_can_configure ) : ?></a><?php endif; ?></td>
							<td class="kufs-table__cell--nowrap"><?php echo esc_html( $kufs_row['assignment_label'] ); ?></td>
							<td><span class="kufs-badge kufs-badge--neutral"><?php echo esc_html( (string) $kufs_row['filter_count'] ); ?></span></td>
							<td>
								<?php if ( $kufs_row['is_virtual'] ) : ?>
									<span class="kufs-badge kufs-badge--neutral"><?php esc_html_e( 'Not saved', 'keyideas-universal-filter-search' ); ?></span>
								<?php else : ?>
									<button
										type="button"
										class="kufs-status-switch<?php echo $kufs_row['is_active'] ? ' is-active' : ''; ?>"
										role="switch"
										aria-checked="<?php echo $kufs_row['is_active'] ? 'true' : 'false'; ?>"
										data-kufs-status-switch
										data-filter-set-id="<?php echo esc_attr( (string) $kufs_row['id'] ); ?>"
										data-status="<?php echo esc_attr( $kufs_row['is_active'] ? 'active' : 'inactive' ); ?>"
									>
										<span class="kufs-status-switch__track" aria-hidden="true"><span></span></span>
										<span class="kufs-status-switch__label" data-kufs-status-label><?php echo esc_html( $kufs_row['is_active'] ? __( 'Active', 'keyideas-universal-filter-search' ) : __( 'Inactive', 'keyideas-universal-filter-search' ) ); ?></span>
									</button>
								<?php endif; ?>
							</td>
							<td><span data-kufs-updated-at><?php echo esc_html( $kufs_row['updated_at'] ); ?></span></td>
							<td>
								<?php if ( $kufs_can_configure ) : ?>
									<a class="kufs-btn-secondary" href="<?php echo esc_url( $kufs_row['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'keyideas-universal-filter-search' ); ?></a>
								<?php else : ?>
									<button type="button" class="kufs-btn-secondary" disabled><?php esc_html_e( 'Edit', 'keyideas-universal-filter-search' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<aside>
		<div class="kufs-overview-card">
			<h2 class="kufs-card-title"><?php esc_html_e( 'Publishing checklist', 'keyideas-universal-filter-search' ); ?></h2>
			<ul class="kufs-checklist">
				<li class="kufs-checklist__item">
					<span class="dashicons dashicons-yes" aria-hidden="true"></span>
					<span class="kufs-checklist-description"><?php esc_html_e( 'Keep at least one active set for product archives.', 'keyideas-universal-filter-search' ); ?></span>
				</li>
				<li class="kufs-checklist__item">
					<span class="dashicons dashicons-yes" aria-hidden="true"></span>
					<span class="kufs-checklist-description"><?php esc_html_e( 'Use category assignments when archive filters need to differ.', 'keyideas-universal-filter-search' ); ?></span>
				</li>
				<li class="kufs-checklist__item">
					<span class="dashicons dashicons-yes" aria-hidden="true"></span>
					<span class="kufs-checklist-description"><?php esc_html_e( 'Run a scan after adding product attributes or terms.', 'keyideas-universal-filter-search' ); ?></span>
				</li>
			</ul>
		</div>
	</aside>
</div>
