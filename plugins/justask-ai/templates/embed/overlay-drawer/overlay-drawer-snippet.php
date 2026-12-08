<?php

/**
 * Overlay Drawer embed template.
 *
 * @var array $args
 */

use ChatmanDesign\JustAskWP\{Admin, Core};

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$overlay_location = Admin::get_option( 'overlay_location', 'app_settings' ) ?? 'right';
$side_class       = "justask-overlay-drawer--{$overlay_location}";
?>
<div class="<?php echo \esc_attr( "justask-overlay-drawer $side_class" ); ?>">
	<div class="justask-overlay-drawer__drawer">
		<iframe class="justask-overlay-drawer__iframe" src="<?php echo \esc_url( Core::get_app_url() ); ?>"></iframe>
		<a class="justask-overlay-drawer__close-button" href="#" title="Close Chat" aria-label="Close Chat" role="button">✕</a>
	</div>
</div>
