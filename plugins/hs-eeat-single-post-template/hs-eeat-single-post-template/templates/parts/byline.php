<?php
/**
 * Byline: author, job title, dates, reading time, reviewer and editorial policy.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/byline.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

defined( 'ABSPATH' ) || exit;

$eeat_pt_data   = $args['data'];
$eeat_pt_author = $eeat_pt_data['author'];
$eeat_pt_format = get_option( 'date_format' );
?>
<div class="eeat-pt-byline">
	<?php if ( '' !== $eeat_pt_author['avatar'] ) : ?>
		<img class="eeat-pt-byline__avatar" src="<?php echo esc_url( $eeat_pt_author['avatar'] ); ?>" alt="" width="48" height="48" loading="lazy" decoding="async">
	<?php endif; ?>
	<div class="eeat-pt-byline__text">
		<p class="eeat-pt-byline__author">
			<?php
			printf(
				/* translators: %s: author name, linked to their posts. */
				esc_html__( 'By %s', 'hs-eeat-single-post-template' ),
				'<a href="' . esc_url( $eeat_pt_author['archive_url'] ) . '" rel="author">' . esc_html( $eeat_pt_author['name'] ) . '</a>'
			);
			if ( '' !== $eeat_pt_author['job_title'] ) {
				echo ' <span class="eeat-pt-byline__role">' . esc_html( $eeat_pt_author['job_title'] ) . '</span>';
			}
			?>
		</p>
		<p class="eeat-pt-byline__meta">
			<span>
				<?php
				printf(
					/* translators: %s: date the post was published. */
					esc_html__( 'Published %s', 'hs-eeat-single-post-template' ),
					'<time datetime="' . esc_attr( gmdate( 'c', $eeat_pt_data['published'] ) ) . '">' . esc_html( wp_date( $eeat_pt_format, $eeat_pt_data['published'] ) ) . '</time>'
				);
				?>
			</span>
			<?php if ( $eeat_pt_data['show_updated'] ) : ?>
				<span>
					<?php
					printf(
						/* translators: %s: date the post was last updated. */
						esc_html__( 'Updated %s', 'hs-eeat-single-post-template' ),
						'<time datetime="' . esc_attr( gmdate( 'c', $eeat_pt_data['modified'] ) ) . '">' . esc_html( wp_date( $eeat_pt_format, $eeat_pt_data['modified'] ) ) . '</time>'
					);
					?>
				</span>
			<?php endif; ?>
			<?php if ( $eeat_pt_data['reading_time'] ) : ?>
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: reading time in minutes. */
							_n( '%d min read', '%d min read', $eeat_pt_data['reading_time'], 'hs-eeat-single-post-template' ),
							$eeat_pt_data['reading_time']
						)
					);
					?>
				</span>
			<?php endif; ?>
		</p>
		<?php if ( ! empty( $eeat_pt_data['reviewer'] ) || '' !== $eeat_pt_data['policy_url'] ) : ?>
			<p class="eeat-pt-byline__trust">
				<?php if ( ! empty( $eeat_pt_data['reviewer'] ) ) : ?>
					<span class="eeat-pt-byline__review">
						<?php
						$eeat_pt_reviewer = $eeat_pt_data['reviewer'];
						$eeat_pt_name     = '<a href="' . esc_url( $eeat_pt_reviewer['archive_url'] ) . '">' . esc_html( $eeat_pt_reviewer['name'] ) . '</a>';
						if ( '' !== $eeat_pt_reviewer['job_title'] ) {
							$eeat_pt_name .= ', ' . esc_html( $eeat_pt_reviewer['job_title'] );
						}
						echo wp_kses(
							sprintf(
								/* translators: %s: name of the person who reviewed the post, with their job title. */
								__( 'Reviewed by %s', 'hs-eeat-single-post-template' ),
								$eeat_pt_name
							),
							array( 'a' => array( 'href' => true ) )
						);
						?>
					</span>
				<?php endif; ?>
				<?php if ( '' !== $eeat_pt_data['policy_url'] ) : ?>
					<a class="eeat-pt-byline__policy" href="<?php echo esc_url( $eeat_pt_data['policy_url'] ); ?>"><?php echo esc_html( '' !== $eeat_pt_data['policy_label'] ? $eeat_pt_data['policy_label'] : __( 'Editorial policy', 'hs-eeat-single-post-template' ) ); ?></a>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>
</div>
