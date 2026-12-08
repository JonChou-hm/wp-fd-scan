<?php
/**
 * Server render of the pegfx/switcher block.
 *
 * @package PegFX
 */

defined( 'ABSPATH' ) || exit;

$pegfx_switcher = \PegFX\Plugin::instance()?->switcher();
if ( null !== $pegfx_switcher ) {
	echo $pegfx_switcher->render( get_block_wrapper_attributes( array( 'class' => 'pegfx-switcher' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Switcher::render().
}
