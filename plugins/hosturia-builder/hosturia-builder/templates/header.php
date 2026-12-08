<?php
/**
 * Header for classic themes without builder support: the document start
 * and the builder's header template (the theme's header.php is skipped).
 *
 * @package Hosturia\Builder
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
wp_body_open();

$hosturia_builder_container = \Hosturia\Builder\Core\Plugin::container();
if ( null !== $hosturia_builder_container ) {
	echo wp_kses( (string) $hosturia_builder_container->get( \Hosturia\Builder\ThemeBuilder\LocationRenderer::class )->html( 'header' ), \Hosturia\Builder\Rendering\AllowedHtml::tags() );
}
