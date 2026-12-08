<?php
/**
 * "Recent changes": what was applied to this site, with Undo.
 *
 * Read from this site's own database and undone here, so it is shown whether or
 * not the site is connected to the service and whether or not an audit exists.
 * Included from dashboard.php.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.
?>
<section class="smseo-card">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Recent changes', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>
	<?php
	$applied = SMSEO_DB::recent_applied( 6 );
	if ( ! $applied ) :
		?>
		<p class="smseo-muted"><?php esc_html_e( 'Nothing applied yet.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php else : ?>
		<ul class="smseo-applied-list">
			<?php foreach ( $applied as $row ) : ?>
				<?php
				// A category or tag page is recorded with its term, not a post:
				// get_the_title(0) printed nothing and the row had no name.
				$term = empty( $row['term_id'] ) ? null : get_term( (int) $row['term_id'] );
				if ( $term && ! is_wp_error( $term ) ) {
					$row_name = $term->name;
					$row_link = get_edit_term_link( $term );
				} else {
					$row_name = get_the_title( (int) $row['post_id'] );
					$row_link = get_edit_post_link( (int) $row['post_id'] );
				}
				if ( '' === trim( (string) $row_name ) ) {
					// A page with an empty title (rds-persian.ca's error page):
					// its address says which page it is.
					$row_path = $row['post_id'] ? wp_parse_url( (string) get_permalink( (int) $row['post_id'] ), PHP_URL_PATH ) : '';
					$row_name = $row_path ? urldecode( $row_path ) : __( '(no title)', 'studiometa-seo-audit-fix' );
				}
				?>
				<li>
					<a href="<?php echo esc_url( (string) $row_link ); ?>">
						<?php echo esc_html( $row_name ); ?>
					</a>
					<span class="smseo-tag"><?php echo esc_html( SMSEO_Report::field_label( $row['field'] ) ); ?></span>
					<?php if ( ! empty( $row['rolled_back_at'] ) ) : ?>
						<span class="smseo-tag smseo-tag-muted"><?php esc_html_e( 'undone', 'studiometa-seo-audit-fix' ); ?></span>
					<?php elseif ( 'auto_apply' === $row['applied_by'] ) : ?>
						<span class="smseo-tag smseo-tag-muted"><?php esc_html_e( 'automatic', 'studiometa-seo-audit-fix' ); ?></span>
					<?php endif; ?>
					<?php if ( empty( $row['rolled_back_at'] ) ) : ?>
						<button type="button" class="smseo-link-btn" data-smseo-undo="<?php echo (int) $row['id']; ?>">
							<?php esc_html_e( 'Undo', 'studiometa-seo-audit-fix' ); ?>
						</button>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
