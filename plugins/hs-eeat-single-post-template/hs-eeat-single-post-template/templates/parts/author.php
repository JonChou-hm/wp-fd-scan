<?php
/**
 * Author box: photo, name, job title, credentials, bio, expertise and social icons.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/author.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

use HelloSatya\EEATPostTemplate\Data;
use HelloSatya\EEATPostTemplate\Frontend\Frontend;

defined( 'ABSPATH' ) || exit;

$eeat_pt_author     = $args['data']['author'];
$eeat_pt_heading_id = 'eeat-pt-author-' . (int) $args['data']['post_id'];
?>
<section class="eeat-pt-author" aria-labelledby="<?php echo esc_attr( $eeat_pt_heading_id ); ?>">
	<?php if ( '' !== $eeat_pt_author['avatar'] ) : ?>
		<img class="eeat-pt-author__avatar" src="<?php echo esc_url( $eeat_pt_author['avatar'] ); ?>" alt="" width="96" height="96" loading="lazy" decoding="async">
	<?php endif; ?>
	<div class="eeat-pt-author__body">
		<p class="eeat-pt-author__eyebrow"><?php esc_html_e( 'About the author', 'hs-eeat-single-post-template' ); ?></p>
		<h2 class="eeat-pt-author__name" id="<?php echo esc_attr( $eeat_pt_heading_id ); ?>">
			<a href="<?php echo esc_url( '' !== $eeat_pt_author['website'] ? $eeat_pt_author['website'] : $eeat_pt_author['archive_url'] ); ?>"><?php echo esc_html( $eeat_pt_author['name'] ); ?></a>
		</h2>
		<?php if ( '' !== $eeat_pt_author['job_title'] ) : ?>
			<p class="eeat-pt-author__role"><?php echo esc_html( $eeat_pt_author['job_title'] ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $eeat_pt_author['credentials'] ) : ?>
			<p class="eeat-pt-author__credentials"><?php echo esc_html( $eeat_pt_author['credentials'] ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $eeat_pt_author['bio'] ) : ?>
			<div class="eeat-pt-author__bio"><?php echo wp_kses_post( wpautop( $eeat_pt_author['bio'] ) ); ?></div>
		<?php endif; ?>
		<?php if ( $eeat_pt_author['expertise'] ) : ?>
			<p class="eeat-pt-author__expertise">
				<span class="screen-reader-text"><?php esc_html_e( 'Expertise:', 'hs-eeat-single-post-template' ); ?></span>
				<?php foreach ( $eeat_pt_author['expertise'] as $eeat_pt_topic ) : ?>
					<span class="eeat-pt-author__topic"><?php echo esc_html( $eeat_pt_topic ); ?></span>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<?php
		$eeat_pt_links = $eeat_pt_author['profiles'];
		if ( '' !== $eeat_pt_author['website'] ) {
			array_unshift( $eeat_pt_links, $eeat_pt_author['website'] );
		}
		$eeat_pt_links = array_values( array_unique( $eeat_pt_links ) );
		?>
		<?php if ( $eeat_pt_links ) : ?>
			<ul class="eeat-pt-author__social">
				<?php foreach ( $eeat_pt_links as $eeat_pt_link ) : ?>
					<?php
					$eeat_pt_service = Data::social_service( $eeat_pt_link );
					$eeat_pt_label   = $eeat_pt_link === $eeat_pt_author['website']
						? __( 'Website', 'hs-eeat-single-post-template' )
						: Data::url_label( $eeat_pt_link );
					?>
					<li>
						<a class="eeat-pt-icon-button eeat-pt-icon-button--<?php echo esc_attr( $eeat_pt_service ); ?>" href="<?php echo esc_url( $eeat_pt_link ); ?>" rel="me noopener" target="_blank" title="<?php echo esc_attr( $eeat_pt_label ); ?>">
							<?php echo wp_kses( Frontend::icon( $eeat_pt_service ), Frontend::allowed_html() ); ?>
							<span class="screen-reader-text"><?php echo esc_html( $eeat_pt_label ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="eeat-pt-author__more">
			<a href="<?php echo esc_url( $eeat_pt_author['archive_url'] ); ?>">
				<?php
				/* translators: %s: author name. */
				echo esc_html( sprintf( __( 'More posts by %s', 'hs-eeat-single-post-template' ), $eeat_pt_author['name'] ) );
				?>
			</a>
		</p>
	</div>
</section>
