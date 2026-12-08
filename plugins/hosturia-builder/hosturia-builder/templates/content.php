<?php
/**
 * Classic themes: the theme's header and footer around a builder content
 * template (single, archive, search, 404).
 *
 * @package Hosturia\Builder
 */

defined( 'ABSPATH' ) || exit;

get_header();

$hosturia_builder_container = \Hosturia\Builder\Core\Plugin::container();
if ( null !== $hosturia_builder_container ) {
	echo wp_kses( $hosturia_builder_container->get( \Hosturia\Builder\ThemeBuilder\ContentTemplateLoader::class )->main_html(), \Hosturia\Builder\Rendering\AllowedHtml::tags() );
}

get_footer();
