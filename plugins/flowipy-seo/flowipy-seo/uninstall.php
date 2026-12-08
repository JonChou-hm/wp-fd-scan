<?php
/**
 * Removes plugin data when the plugin is deleted from WordPress.
 *
 * @package flowipy-seo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'flowipy_seo_connection' );
