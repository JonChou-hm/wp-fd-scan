<?php
/**
 * Chat widget markup partial.
 *
 * How to call it from a theme:
 *
 *     echo MYBOT_Public::get_widget_markup( array( 'theme' => 'dark', 'mode' => 'deep' ) );
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'MYBOT_Public' ) ) {
	return;
}

$mybot_args = isset( $args ) && is_array( $args ) ? $args : array();

$mybot_args = wp_parse_args(
	$mybot_args,
	array(
		'title'    => (string) mybot()->settings->get( 'bot_name' ),
		'height'   => 480,
		'theme'    => 'light',
		'position' => 'inline',
		'mode'     => 'auto',
	)
);

echo MYBOT_Public::get_widget_markup( $mybot_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped internally.
