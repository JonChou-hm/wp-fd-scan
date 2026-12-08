<?php
/**
 * Overview admin page markup: status tiles, Setup Guide, recent filter sets and quick actions.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, string>> $tiles           Status tiles (label, value, detail, link, url).
 *     @type array<int, array<string, mixed>>  $setup_steps     Setup Guide steps (title, description, button, url, done, optional, open).
 *     @type int                               $steps_done      Required steps done.
 *     @type int                               $steps_total     Required steps.
 *     @type string                            $plan_html       "Your plan" card markup, already escaped, or ''.
 *     @type string                            $filter_sets_url Filter sets URL.
 *     @type array<int, array<string, mixed>>  $recent_sets     Recent filter sets.
 *     @type array<int, array<string, string>> $quick_actions   Quick action links (label, url).
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_progress = $args['steps_total'] > 0 ? (int) round( $args['steps_done'] / $args['steps_total'] * 100 ) : 0;
?>
<div class="kufs-ov-tiles">
	<?php foreach ( $args['tiles'] as $kufs_tile ) : ?>
		<a class="kufs-ov-tile" href="<?php echo esc_url( $kufs_tile['url'] ); ?>">
			<span class="kufs-ov-tile__label"><?php echo esc_html( $kufs_tile['label'] ); ?></span>
			<span class="kufs-ov-tile__value">
				<?php echo esc_html( $kufs_tile['value'] ); ?>
				<?php if ( '' !== $kufs_tile['detail'] ) : ?>
					<small><?php echo esc_html( $kufs_tile['detail'] ); ?></small>
				<?php endif; ?>
			</span>
			<span class="kufs-ov-tile__link"><?php echo esc_html( $kufs_tile['link'] ); ?> <span aria-hidden="true">&rarr;</span></span>
		</a>
	<?php endforeach; ?>
</div>

<section class="kufs-ov-card kufs-ov-guide" aria-labelledby="kufs-ov-guide-title">
	<div class="kufs-ov-guide__head">
		<h2 id="kufs-ov-guide-title" class="kufs-ov-card__title"><?php esc_html_e( 'Setup Guide', 'keyideas-universal-filter-search' ); ?></h2>
		<span class="kufs-ov-guide__count">
			<?php
			/* translators: 1: steps done, 2: total steps. */
			echo esc_html( sprintf( __( '%1$d of %2$d done', 'keyideas-universal-filter-search' ), $args['steps_done'], $args['steps_total'] ) );
			?>
		</span>
	</div>
	<div class="kufs-ov-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $kufs_progress ); ?>" aria-labelledby="kufs-ov-guide-title">
		<span style="width: <?php echo esc_attr( (string) $kufs_progress ); ?>%"></span>
	</div>
	<p class="kufs-ov-card__desc"><?php esc_html_e( 'Finish these steps to get filters and search live on your store. Click a step to open it.', 'keyideas-universal-filter-search' ); ?></p>

	<ol class="kufs-ov-steps">
		<?php foreach ( $args['setup_steps'] as $kufs_index => $kufs_step ) : ?>
			<li class="kufs-ov-step<?php echo $kufs_step['done'] ? ' is-done' : ''; ?>">
				<details<?php echo $kufs_step['open'] ? ' open' : ''; ?>>
					<summary class="kufs-ov-step__summary">
						<span class="kufs-ov-step__num" aria-hidden="true">
							<?php if ( $kufs_step['done'] ) : ?>
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M5 12l5 5 9-10"></path></svg>
							<?php else : ?>
								<?php echo esc_html( (string) ( $kufs_index + 1 ) ); ?>
							<?php endif; ?>
						</span>
						<span class="kufs-ov-step__title"><?php echo esc_html( $kufs_step['title'] ); ?></span>
						<span class="kufs-ov-step__state">
							<?php
							if ( $kufs_step['done'] ) {
								esc_html_e( 'Done', 'keyideas-universal-filter-search' );
							} elseif ( $kufs_step['optional'] ) {
								esc_html_e( 'Optional', 'keyideas-universal-filter-search' );
							}
							?>
						</span>
						<svg class="kufs-ov-step__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"></path></svg>
					</summary>
					<div class="kufs-ov-step__body">
						<div>
							<p><?php echo esc_html( $kufs_step['description'] ); ?></p>
							<a class="kufs-btn-primary" href="<?php echo esc_url( $kufs_step['url'] ); ?>"><?php echo esc_html( $kufs_step['button'] ); ?></a>
						</div>
					</div>
				</details>
			</li>
		<?php endforeach; ?>
	</ol>
</section>

<div class="kufs-ov-columns">
	<section class="kufs-ov-card kufs-ov-recent" aria-labelledby="kufs-ov-recent-title">
		<div class="kufs-ov-card__head">
			<h2 id="kufs-ov-recent-title" class="kufs-ov-card__title"><?php esc_html_e( 'Recent filter sets', 'keyideas-universal-filter-search' ); ?></h2>
			<a href="<?php echo esc_url( $args['filter_sets_url'] ); ?>"><?php esc_html_e( 'View all', 'keyideas-universal-filter-search' ); ?></a>
		</div>

		<?php if ( empty( $args['recent_sets'] ) ) : ?>
			<p class="kufs-ov-card__desc"><?php esc_html_e( 'No filter sets have been saved yet. Use the setup wizard to generate a starter set.', 'keyideas-universal-filter-search' ); ?></p>
		<?php else : ?>
			<div class="kufs-ov-table-wrap">
				<table class="kufs-ov-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name', 'keyideas-universal-filter-search' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Filters', 'keyideas-universal-filter-search' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Updated', 'keyideas-universal-filter-search' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'keyideas-universal-filter-search' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $args['recent_sets'] as $kufs_set ) : ?>
							<?php
							$kufs_edit_url = add_query_arg(
								array(
									'kufs_action'   => 'edit',
									'filter_set_id' => absint( $kufs_set['id'] ),
								),
								$args['filter_sets_url']
							);
							$kufs_is_active = 'active' === $kufs_set['status'];
							?>
							<tr>
								<td><a class="kufs-ov-table__name" href="<?php echo esc_url( $kufs_edit_url ); ?>"><?php echo esc_html( $kufs_set['name'] ); ?></a></td>
								<td><?php echo esc_html( (string) absint( $kufs_set['filter_count'] ) ); ?></td>
								<td><span class="kufs-ov-badge<?php echo $kufs_is_active ? ' is-active' : ''; ?>"><?php echo esc_html( $kufs_is_active ? __( 'Active', 'keyideas-universal-filter-search' ) : __( 'Inactive', 'keyideas-universal-filter-search' ) ); ?></span></td>
								<td class="kufs-ov-table__muted"><?php echo esc_html( $kufs_set['updated_at'] ); ?></td>
								<td class="kufs-ov-table__actions"><a class="kufs-btn-secondary" href="<?php echo esc_url( $kufs_edit_url ); ?>"><?php esc_html_e( 'Edit', 'keyideas-universal-filter-search' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="kufs-ov-card kufs-ov-actions" aria-labelledby="kufs-ov-actions-title">
		<h2 id="kufs-ov-actions-title" class="kufs-ov-card__title"><?php esc_html_e( 'Quick actions', 'keyideas-universal-filter-search' ); ?></h2>
		<div class="kufs-ov-actions__list">
			<?php foreach ( $args['quick_actions'] as $kufs_action ) : ?>
				<a class="kufs-ov-actions__item" href="<?php echo esc_url( $kufs_action['url'] ); ?>"><?php echo esc_html( $kufs_action['label'] ); ?> <span aria-hidden="true">&rarr;</span></a>
			<?php endforeach; ?>
		</div>
	</section>
</div>

<?php
if ( '' !== $args['plan_html'] ) {
	echo $args['plan_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by the escaped plan/overview-plan template.
}
?>
