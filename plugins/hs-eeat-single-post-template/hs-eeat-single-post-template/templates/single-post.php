<?php
/**
 * Two-column single post template for classic themes
 * (Placement: Replace the single post template).
 *
 * Left: header (title, summary, author and dates, featured image), disclosure,
 * content, FAQ, sources, author box and comments. Right: a sticky table of
 * contents, share buttons and related posts. Uses the theme's header and
 * footer. Block themes use the block template from src/Blocks/Blocks.php.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/single-post.php.
 *
 * @package HelloSatya\EEATPostTemplate
 */

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Frontend\Frontend;

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="eeat-pt-single eeat-pt-layout">
	<?php
	while ( have_posts() ) :
		the_post();
		$eeat_pt_post_id = get_the_ID();
		$eeat_pt_sidebar = Frontend::render_group( 'sidebar', $eeat_pt_post_id );
		?>
		<div class="eeat-pt-main">
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'eeat-pt-article' ); ?>>
				<?php
				echo wp_kses(
					Frontend::render_part( 'header', $eeat_pt_post_id )
					. Frontend::render_part( 'toc', $eeat_pt_post_id )
					. Frontend::render_part( 'disclosure', $eeat_pt_post_id ),
					Api::allowed_html()
				);
				?>

				<div class="eeat-pt-content entry-content">
					<?php
					the_content();
					wp_link_pages();
					?>
				</div>

				<?php echo wp_kses( Frontend::render_group( 'after-content', $eeat_pt_post_id ), Api::allowed_html() ); ?>

				<?php
				$eeat_pt_tags = get_the_tag_list( '', ', ' );
				if ( $eeat_pt_tags && ! is_wp_error( $eeat_pt_tags ) ) {
					echo '<p class="eeat-pt-tags">' . wp_kses_post( $eeat_pt_tags ) . '</p>';
				}
				?>
			</article>
		</div>

		<?php if ( '' !== $eeat_pt_sidebar ) : ?>
			<aside class="eeat-pt-sidebar" aria-label="<?php esc_attr_e( 'Post sidebar', 'hs-eeat-single-post-template' ); ?>">
				<?php echo wp_kses( $eeat_pt_sidebar, Api::allowed_html() ); ?>
			</aside>
		<?php endif; ?>

		<div class="eeat-pt-comments">
			<?php
			the_post_navigation();

			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</div>
		<?php
	endwhile;
	?>
</main>
<?php
get_footer();
