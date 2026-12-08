<?php
/**
 * Related posts: newest posts from the same categories.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/related.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args {
 *     @type array     $data    Data::for_post().
 *     @type WP_Post[] $posts   Related posts.
 *     @type string    $context "sidebar" or "inline".
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="eeat-pt-related eeat-pt-related--<?php echo esc_attr( $args['context'] ); ?>" aria-label="<?php esc_attr_e( 'Related posts', 'hs-eeat-single-post-template' ); ?>">
	<p class="eeat-pt-sidebar__title"><?php esc_html_e( 'Related posts', 'hs-eeat-single-post-template' ); ?></p>
	<ul class="eeat-pt-related__list">
		<?php foreach ( $args['posts'] as $eeat_pt_related ) : ?>
			<li class="eeat-pt-related__item">
				<a class="eeat-pt-related__link" href="<?php echo esc_url( get_permalink( $eeat_pt_related ) ); ?>">
					<?php if ( has_post_thumbnail( $eeat_pt_related ) ) : ?>
						<?php
						// Some themes add an inline style to post thumbnails; the layout sizes them itself.
						echo wp_kses_post(
							(string) preg_replace(
								'/\sstyle="[^"]*"/',
								'',
								get_the_post_thumbnail(
									$eeat_pt_related,
									'thumbnail',
									array(
										'class'   => 'eeat-pt-related__image',
										'alt'     => '',
										'loading' => 'lazy',
									)
								)
							)
						);
						?>
					<?php endif; ?>
					<span class="eeat-pt-related__text">
						<span class="eeat-pt-related__title"><?php echo esc_html( get_the_title( $eeat_pt_related ) ); ?></span>
						<time class="eeat-pt-related__date" datetime="<?php echo esc_attr( get_the_date( 'c', $eeat_pt_related ) ); ?>"><?php echo esc_html( get_the_date( '', $eeat_pt_related ) ); ?></time>
					</span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
