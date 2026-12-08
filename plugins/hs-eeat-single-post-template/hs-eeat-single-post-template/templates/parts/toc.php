<?php
/**
 * Table of contents, built from the post's headings.
 *
 * In the sidebar it is a sticky list; in the post column (small screens, or
 * "Inside the post content") it folds into a "Contents" toggle.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/toc.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args {
 *     @type array  $data     Data::for_post().
 *     @type array  $headings Data::headings(): level, text, id.
 *     @type string $context  "sidebar" or "inline".
 * }
 */

use HelloSatya\EEATPostTemplate\Api;

defined( 'ABSPATH' ) || exit;

$eeat_pt_label = __( 'Table of contents', 'hs-eeat-single-post-template' );
$eeat_pt_title = __( 'On this page', 'hs-eeat-single-post-template' );

ob_start();
?>
<ol class="eeat-pt-toc__list">
	<?php foreach ( $args['headings'] as $eeat_pt_heading ) : ?>
		<li class="eeat-pt-toc__item eeat-pt-toc__item--h<?php echo (int) $eeat_pt_heading['level']; ?>">
			<a href="#<?php echo esc_attr( $eeat_pt_heading['id'] ); ?>"><?php echo esc_html( $eeat_pt_heading['text'] ); ?></a>
		</li>
	<?php endforeach; ?>
</ol>
<?php
$eeat_pt_list = (string) ob_get_clean();

if ( 'sidebar' === $args['context'] ) :
	?>
	<nav class="eeat-pt-toc eeat-pt-toc--sidebar" aria-label="<?php echo esc_attr( $eeat_pt_label ); ?>">
		<p class="eeat-pt-sidebar__title"><?php echo esc_html( $eeat_pt_title ); ?></p>
		<?php echo wp_kses( $eeat_pt_list, Api::allowed_html() ); ?>
	</nav>
<?php else : ?>
	<nav class="eeat-pt-toc eeat-pt-toc--inline" aria-label="<?php echo esc_attr( $eeat_pt_label ); ?>">
		<details>
			<summary><?php echo esc_html( $eeat_pt_title ); ?></summary>
			<?php echo wp_kses( $eeat_pt_list, Api::allowed_html() ); ?>
		</details>
	</nav>
	<?php
endif;
