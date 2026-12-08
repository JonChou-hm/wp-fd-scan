<?php
/**
 * COD Scale Bridge - Optional Headless Landing Page Canvas Template
 *
 * Used only when a landing page explicitly opts into headless mode
 * (_baha_ecom_landing_headless = '1') and Elementor's native canvas
 * template is not already handling the request.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
		<title><?php echo esc_html( wp_get_document_title() ); ?></title>
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'baha-ecom-headless-landing' ); ?> style="margin:0;padding:0;">
<?php
while ( have_posts() ) :
	the_post();
	the_content();
endwhile;

wp_footer();
?>
</body>
</html>
