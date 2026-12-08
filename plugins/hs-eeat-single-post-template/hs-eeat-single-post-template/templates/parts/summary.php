<?php
/**
 * Summary under the title: the post's own summary, or else its excerpt.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/summary.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

defined( 'ABSPATH' ) || exit;
?>
<p class="eeat-pt-summary"><?php echo esc_html( $args['data']['summary'] ); ?></p>
