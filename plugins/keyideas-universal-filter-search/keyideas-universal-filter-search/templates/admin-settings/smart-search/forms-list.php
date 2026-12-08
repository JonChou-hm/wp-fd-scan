<?php
/**
 * Smart Search: search forms list.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, mixed>> $forms      Search form rows (id, name, shortcode, is_active, is_theme_replacement, updated_at, edit_url).
 *     @type string                           $action_url admin-post.php URL for list actions.
 *     @type string                           $page_url   Smart Search admin URL without a tab.
 * }
 */

defined( 'ABSPATH' ) || exit;

?>

<?php
$kufs_create_form = static function ( $button_class ) use ( $args ) {
	?>
	<form method="post" action="<?php echo esc_url( $args['action_url'] ); ?>">
		<?php wp_nonce_field( 'kufs_search_form_action' ); ?>
		<input type="hidden" name="action" value="kufs_search_form_action" />
		<input type="hidden" name="form_action" value="create" />
		<button type="submit" class="<?php echo esc_attr( $button_class ); ?>"><?php esc_html_e( 'Create search form', 'keyideas-universal-filter-search' ); ?></button>
	</form>
	<?php
};
?>
<div class="kufs-search-forms" data-kufs-search-form-list>
	<?php if ( empty( $args['forms'] ) ) : ?>
		<div class="kufs-empty-state">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<h3 class="kufs-card-title"><?php esc_html_e( 'No search forms yet', 'keyideas-universal-filter-search' ); ?></h3>
			<p class="kufs-card-description"><?php esc_html_e( 'Create a search form to get a shortcode you can place anywhere on your site.', 'keyideas-universal-filter-search' ); ?></p>
			<div class="kufs-empty-state__actions">
				<?php $kufs_create_form( 'kufs-btn-primary' ); ?>
			</div>
		</div>
	<?php else : ?>
		<div class="kufs-overview-card__header">
			<div>
				<h2 class="kufs-card-title"><?php esc_html_e( 'Search forms', 'keyideas-universal-filter-search' ); ?></h2>
				<p class="kufs-card-description">
					<?php
					printf(
						/* translators: %d: search form count. */
						esc_html( _n( '%d search form. Paste its shortcode where you want the search box.', '%d search forms. Paste a shortcode where you want that search box.', count( $args['forms'] ), 'keyideas-universal-filter-search' ) ),
						count( $args['forms'] )
					);
					?>
				</p>
			</div>
			<div class="kufs-overview-card__actions">
				<?php $kufs_create_form( 'kufs-btn-secondary' ); ?>
			</div>
		</div>

		<table class="widefat kufs-table kufs-search-forms__table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Search form', 'keyideas-universal-filter-search' ); ?></th>
					<th><?php esc_html_e( 'Shortcode', 'keyideas-universal-filter-search' ); ?></th>
					<th><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></th>
					<th><?php esc_html_e( 'Updated', 'keyideas-universal-filter-search' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'keyideas-universal-filter-search' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $args['forms'] as $kufs_form ) : ?>
					<tr>
						<td class="kufs-table__cell--title">
							<a href="<?php echo esc_url( $kufs_form['edit_url'] ); ?>" data-kufs-smart-search-nav><strong><?php echo esc_html( $kufs_form['name'] ); ?></strong></a>
							<?php if ( $kufs_form['is_theme_replacement'] ) : ?>
								<br /><span class="kufs-badge kufs-badge--success"><?php esc_html_e( 'Replaces theme search', 'keyideas-universal-filter-search' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<span class="kufs-shortcode">
								<code><?php echo esc_html( $kufs_form['shortcode'] ); ?></code>
								<button type="button" class="kufs-shortcode__copy" data-kufs-copy="<?php echo esc_attr( $kufs_form['shortcode'] ); ?>"><?php esc_html_e( 'Copy', 'keyideas-universal-filter-search' ); ?></button>
							</span>
						</td>
						<td>
							<button
								type="button"
								class="kufs-status-switch<?php echo $kufs_form['is_active'] ? ' is-active' : ''; ?>"
								role="switch"
								aria-checked="<?php echo $kufs_form['is_active'] ? 'true' : 'false'; ?>"
								data-kufs-search-form-status
								data-form-id="<?php echo esc_attr( (string) $kufs_form['id'] ); ?>"
							>
								<span class="kufs-status-switch__track" aria-hidden="true"><span></span></span>
								<span class="kufs-status-switch__label" data-kufs-status-label><?php echo $kufs_form['is_active'] ? esc_html__( 'Active', 'keyideas-universal-filter-search' ) : esc_html__( 'Inactive', 'keyideas-universal-filter-search' ); ?></span>
							</button>
						</td>
						<td class="kufs-table__cell--nowrap" data-kufs-updated-at><?php echo esc_html( $kufs_form['updated_at'] ); ?></td>
						<td>
							<div class="kufs-search-forms__actions">
								<a class="kufs-btn-secondary" href="<?php echo esc_url( $kufs_form['edit_url'] ); ?>" data-kufs-smart-search-nav><?php esc_html_e( 'Edit', 'keyideas-universal-filter-search' ); ?></a>
								<form method="post" action="<?php echo esc_url( $args['action_url'] ); ?>">
									<?php wp_nonce_field( 'kufs_search_form_action' ); ?>
									<input type="hidden" name="action" value="kufs_search_form_action" />
									<input type="hidden" name="form_action" value="duplicate" />
									<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $kufs_form['id'] ); ?>" />
									<button type="submit" class="kufs-btn-secondary"><?php esc_html_e( 'Duplicate', 'keyideas-universal-filter-search' ); ?></button>
								</form>
								<form method="post" action="<?php echo esc_url( $args['action_url'] ); ?>" data-kufs-search-form-delete>
									<?php wp_nonce_field( 'kufs_search_form_action' ); ?>
									<input type="hidden" name="action" value="kufs_search_form_action" />
									<input type="hidden" name="form_action" value="delete" />
									<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $kufs_form['id'] ); ?>" />
									<button type="submit" class="kufs-btn-secondary kufs-btn-danger"><?php esc_html_e( 'Delete', 'keyideas-universal-filter-search' ); ?></button>
								</form>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
