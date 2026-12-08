<?php
/**
 * Frequently asked questions.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/faq.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

defined( 'ABSPATH' ) || exit;

$eeat_pt_heading_id = 'eeat-pt-faq-' . (int) $args['data']['post_id'];
?>
<section class="eeat-pt-faq" aria-labelledby="<?php echo esc_attr( $eeat_pt_heading_id ); ?>">
	<h2 id="<?php echo esc_attr( $eeat_pt_heading_id ); ?>"><?php esc_html_e( 'Frequently asked questions', 'hs-eeat-single-post-template' ); ?></h2>
	<?php foreach ( $args['data']['faq'] as $eeat_pt_row ) : ?>
		<div class="eeat-pt-faq__item">
			<h3 class="eeat-pt-faq__question"><?php echo esc_html( $eeat_pt_row['q'] ); ?></h3>
			<div class="eeat-pt-faq__answer"><?php echo wp_kses_post( wpautop( $eeat_pt_row['a'] ) ); ?></div>
		</div>
	<?php endforeach; ?>
</section>
