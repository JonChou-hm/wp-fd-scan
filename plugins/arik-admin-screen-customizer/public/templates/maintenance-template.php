<?php
/**
 * The template for displaying the maintenance mode page.
 *
 * This template is loaded by the ArikASC_Features class.
 * All variables are passed to this template from the arikasc_maintenance_mode_page() method.
 *
 * @since      2.0.0
 * @package    ArikASC
 *
 * @var string $heading       The page heading.
 * @var string $message       The main content.
 * @var string $footer_text   The footer text.
 * @var string $logo_url      The logo URL.
 * @var string $logo_alt      The logo alt text.
 * @var string $logo_position The logo alignment.
 * @var string $bg_color      The background color.
 * @var string $bg_image_url  The background image URL.
 * @var string $bg_position   The background position.
 * @var string $bg_size       The background size.
 * @var string $bg_repeat     The background repeat.
 * @var string $body_class    Extra body classes.
 * @var string $footer_class  Footer classes.
 * @var string $social_html   Pre-escaped social links markup.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Guard against the template being loaded without its variables.
$heading       = isset( $heading ) ? $heading : '';
$message       = isset( $message ) ? $message : '';
$footer_text   = isset( $footer_text ) ? $footer_text : '';
$logo_url      = isset( $logo_url ) ? $logo_url : '';
$logo_alt      = isset( $logo_alt ) ? $logo_alt : '';
$logo_position = isset( $logo_position ) ? $logo_position : 'center';
$bg_color      = isset( $bg_color ) ? $bg_color : '';
$bg_image_url  = isset( $bg_image_url ) ? $bg_image_url : '';
$bg_position   = isset( $bg_position ) ? $bg_position : 'center center';
$bg_size       = isset( $bg_size ) ? $bg_size : 'cover';
$bg_repeat     = isset( $bg_repeat ) ? $bg_repeat : 'no-repeat';
$body_class    = isset( $body_class ) ? $body_class : 'arikasc-maintenance';
$footer_class  = isset( $footer_class ) ? $footer_class : 'arikasc-maintenance-footer';
$social_html   = isset( $social_html ) ? $social_html : '';

if ( '' === $logo_alt ) {
	$logo_alt = get_bloginfo( 'name', 'display' );
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php echo esc_html( get_bloginfo( 'name', 'display' ) . ' — ' . __( 'Maintenance', 'arik-admin-screen-customizer' ) ); ?></title>
	<?php wp_head(); ?>
	<style>
		body.arikasc-maintenance {
			<?php if ( '' !== $bg_color ) : ?>
				background-color: <?php echo esc_attr( $bg_color ); ?>;
			<?php endif; ?>
			<?php if ( '' !== $bg_image_url ) : ?>
				background-image: url("<?php echo esc_url( $bg_image_url ); ?>");
				background-position: <?php echo esc_attr( $bg_position ); ?>;
				background-size: <?php echo esc_attr( $bg_size ); ?>;
				background-repeat: <?php echo esc_attr( $bg_repeat ); ?>;
			<?php endif; ?>
		}
	</style>
</head>
<body <?php body_class( $body_class ); ?>>
	<main class="arikasc-maintenance-container">
		<?php if ( '' !== $logo_url ) : ?>
		<div class="arikasc-maintenance-logo align-<?php echo esc_attr( $logo_position ); ?>">
			<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $logo_alt ); ?>">
		</div>
		<?php endif; ?>

		<h1><?php echo esc_html( $heading ); ?></h1>

		<div class="arikasc-maintenance-content">
			<?php echo wp_kses_post( wpautop( $message ) ); ?>
		</div>

		<?php if ( '' !== $social_html ) : ?>
		<ul class="arikasc-maintenance-socials">
			<?php echo $social_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped during generation. ?>
		</ul>
		<?php endif; ?>
	</main>

	<footer class="<?php echo esc_attr( $footer_class ); ?>">
		<p><?php echo wp_kses_post( $footer_text ); ?></p>
	</footer>
	<?php wp_footer(); ?>
</body>
</html>
