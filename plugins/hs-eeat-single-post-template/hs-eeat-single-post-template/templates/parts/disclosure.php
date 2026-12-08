<?php
/**
 * Disclosure notice: sponsorships, affiliate links, free products.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/disclosure.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

defined( 'ABSPATH' ) || exit;
?>
<aside class="eeat-pt-disclosure" aria-label="<?php esc_attr_e( 'Disclosure', 'hs-eeat-single-post-template' ); ?>">
	<p><strong><?php esc_html_e( 'Disclosure:', 'hs-eeat-single-post-template' ); ?></strong> <?php echo esc_html( $args['data']['disclosure'] ); ?></p>
</aside>
