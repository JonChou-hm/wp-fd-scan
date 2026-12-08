<?php
/**
 * Post header of the two-column template: categories, title, summary, author
 * and dates, and the featured image above or below them (setting).
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/header.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). }
 */

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Frontend\Frontend;

defined( 'ABSPATH' ) || exit;

$eeat_pt_post_id    = (int) $args['data']['post_id'];
$eeat_pt_position   = (string) Api::get_setting( 'image_position', 'below' );
$eeat_pt_categories = get_the_category_list( ', ', '', $eeat_pt_post_id );
$eeat_pt_image      = 'none' !== $eeat_pt_position && has_post_thumbnail( $eeat_pt_post_id )
	? '<figure class="eeat-pt-header__image">' . preg_replace( '/\sstyle="[^"]*"/', '', get_the_post_thumbnail( $eeat_pt_post_id, 'large', array( 'fetchpriority' => 'high' ) ) ) . '</figure>'
	: '';
?>
<header class="eeat-pt-header eeat-pt-header--image-<?php echo esc_attr( $eeat_pt_position ); ?>">
	<?php
	if ( 'above' === $eeat_pt_position ) {
		echo wp_kses( $eeat_pt_image, Api::allowed_html() );
	}
	if ( $eeat_pt_categories ) {
		echo '<p class="eeat-pt-header__categories">' . wp_kses_post( $eeat_pt_categories ) . '</p>';
	}
	?>
	<h1 class="eeat-pt-header__title"><?php echo esc_html( wp_strip_all_tags( $args['data']['title'] ) ); ?></h1>
	<?php
	echo wp_kses( Frontend::render_part( 'summary', $eeat_pt_post_id ) . Frontend::render_part( 'byline', $eeat_pt_post_id ), Api::allowed_html() );
	if ( 'below' === $eeat_pt_position ) {
		echo wp_kses( $eeat_pt_image, Api::allowed_html() );
	}
	?>
</header>
