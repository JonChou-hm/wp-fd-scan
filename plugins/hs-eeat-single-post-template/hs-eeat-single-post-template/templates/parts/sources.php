<?php
/**
 * Sources and references.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/sources.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

defined( 'ABSPATH' ) || exit;

$eeat_pt_heading_id = 'eeat-pt-sources-' . (int) $args['data']['post_id'];
?>
<section class="eeat-pt-sources" aria-labelledby="<?php echo esc_attr( $eeat_pt_heading_id ); ?>">
	<h2 id="<?php echo esc_attr( $eeat_pt_heading_id ); ?>"><?php esc_html_e( 'Sources', 'hs-eeat-single-post-template' ); ?></h2>
	<ol>
		<?php foreach ( $args['data']['sources'] as $eeat_pt_source ) : ?>
			<li><a href="<?php echo esc_url( $eeat_pt_source['url'] ); ?>"><?php echo esc_html( $eeat_pt_source['title'] ); ?></a></li>
		<?php endforeach; ?>
	</ol>
</section>
