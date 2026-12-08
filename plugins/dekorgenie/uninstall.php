<?php
/**
 * Uninstall DekorGenie Embed — remove plugin options.
 *
 * @package DekorGenie_Embed
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'dekorgenie_embed_settings' );
