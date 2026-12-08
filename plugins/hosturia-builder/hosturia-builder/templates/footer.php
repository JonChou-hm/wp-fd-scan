<?php
/**
 * Footer for classic themes without builder support: the builder's footer
 * template and the document end (the theme's footer.php is skipped).
 *
 * @package Hosturia\Builder
 */

defined( 'ABSPATH' ) || exit;

$hosturia_builder_container = \Hosturia\Builder\Core\Plugin::container();
if ( null !== $hosturia_builder_container ) {
	echo wp_kses( (string) $hosturia_builder_container->get( \Hosturia\Builder\ThemeBuilder\LocationRenderer::class )->html( 'footer' ), \Hosturia\Builder\Rendering\AllowedHtml::tags() );
}

wp_footer();
?>
</body>
</html>
