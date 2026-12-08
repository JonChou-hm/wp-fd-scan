<?php
/**
 * R2 (F2.5): the list this release's noindex/nofollow activation notice
 * links to — every published post carrying migrated _abds_seo_noindex or
 * _abds_seo_nofollow meta, so the site owner can see exactly what's about
 * to (or already did) start taking effect before dismissing the notice.
 * Registered with a null parent slug (ABDS_SEO_Admin::add_menu_pages()) —
 * deliberately no nav entry, reached only from the notice's own link; this
 * doesn't violate §104 (no dead UI), since §104 is about nav items, and
 * this page intentionally isn't one.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( function () {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination GET param; absint() clamps it regardless of what's in the query string.
	$paged = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;

	$query = ABDS_SEO_Noindex_Activation::affected_posts_query( $paged );
	?>
	<div class="wrap abds-seo-wrap">
		<h1><?php esc_html_e( 'ABDS SEO — Pages Affected by Noindex/Nofollow Activation', 'abds-seo' ); ?></h1>

		<div class="abds-seo-bento">
			<section class="abds-seo-bento-card abds-seo-bento-card--full">
				<p class="abds-seo-bento-card__desc">
					<?php esc_html_e( 'These pages carry noindex/nofollow settings stored during a previous SEO plugin migration. As of this update, ABDS SEO applies them for real on the live site.', 'abds-seo' ); ?>
				</p>

				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Title', 'abds-seo' ); ?></th>
							<th><?php esc_html_e( 'Type', 'abds-seo' ); ?></th>
							<th><?php esc_html_e( 'Noindex', 'abds-seo' ); ?></th>
							<th><?php esc_html_e( 'Nofollow', 'abds-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $query->have_posts() ) : ?>
							<tr>
								<td colspan="4"><?php esc_html_e( 'No affected pages.', 'abds-seo' ); ?></td>
							</tr>
						<?php else : ?>
							<?php
							while ( $query->have_posts() ) :
								$query->the_post();
								$post_id = get_the_ID();
								?>
								<tr>
									<td>
										<a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>">
											<?php echo esc_html( get_the_title( $post_id ) ); ?>
										</a>
									</td>
									<td><?php echo esc_html( get_post_type( $post_id ) ); ?></td>
									<td><?php echo '1' === get_post_meta( $post_id, '_abds_seo_noindex', true ) ? esc_html__( 'Yes', 'abds-seo' ) : esc_html__( 'No', 'abds-seo' ); ?></td>
									<td><?php echo '1' === get_post_meta( $post_id, '_abds_seo_nofollow', true ) ? esc_html__( 'Yes', 'abds-seo' ) : esc_html__( 'No', 'abds-seo' ); ?></td>
								</tr>
							<?php endwhile; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<?php if ( $query->max_num_pages > 1 ) : ?>
					<div class="tablenav">
						<div class="tablenav-pages">
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'    => add_query_arg( 'paged', '%#%' ),
										'format'  => '',
										'current' => $paged,
										'total'   => (int) $query->max_num_pages,
									)
								)
							);
							?>
						</div>
					</div>
				<?php endif; ?>
			</section>
		</div>

		<?php wp_reset_postdata(); ?>
	</div>
	<?php
} )();
