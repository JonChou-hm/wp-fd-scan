<?php
use EVPD\Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$id          = wp_unique_id( 'evpdPosts-' );
$evpd_align  = ! empty( $attributes['align'] ) ? sanitize_html_class( $attributes['align'] ) : '';
$evpd_posts_query = Query::get_posts_query( $attributes['query'] ?? [] );
?>
<div
	<?php echo wp_kses(
		get_block_wrapper_attributes( [
			'class' => $evpd_align ? "align$evpd_align" : ''
		] ),
		[ 'class' => true ]
	); ?>
	id='<?php echo esc_attr( $id ); ?>'
>
	<?php if ( $evpd_posts_query->have_posts() ) : ?>
		<div class="evpdPosts">
			<div class="evpdGrid">
				<?php while ( $evpd_posts_query->have_posts() ) : $evpd_posts_query->the_post(); ?>
					<article class="evpdArticle">
						<?php if ( has_post_thumbnail() ) : ?>
							<div class="evpdFeatImg">
								<a href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
									<?php the_post_thumbnail( 'medium_large' ); ?>
								</a>
							</div>
						<?php endif; ?>

						<div class="evpdContent">
							<?php
							$evpd_terms = get_the_category();
							if ( ! empty( $evpd_terms ) && ! is_wp_error( $evpd_terms ) ) : ?>
								<div class="evpdBadge">
									<a href="<?php echo esc_url( get_category_link( $evpd_terms[0]->term_id ) ); ?>">
										<?php echo esc_html( $evpd_terms[0]->name ); ?>
									</a>
								</div>
							<?php endif; ?>

							<h3 class="evpdTitle">
								<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
							</h3>

							<div class="evpdMeta">
								<span class="evpdMetaDate"><?php echo esc_html( get_the_date() ); ?></span>
								<span class="evpdMetaSep">·</span>
								<span class="evpdMetaAuthor"><?php echo esc_html( get_the_author() ); ?></span>
							</div>

							<div class="evpdExcerpt">
								<?php echo esc_html( wp_trim_words( get_the_excerpt(), 20, '...' ) ); ?>
							</div>

							<div class="evpdReadMore">
								<a href="<?php the_permalink(); ?>">
									<?php esc_html_e( 'Read More', 'envision-posts-design' ); ?> &rarr;
								</a>
							</div>
						</div>
					</article>
				<?php endwhile; wp_reset_postdata(); ?>
			</div>
		</div>
	<?php else : ?>
		<p class="evpdNoResults"><?php esc_html_e( 'No posts found.', 'envision-posts-design' ); ?></p>
	<?php endif; ?>
</div>
