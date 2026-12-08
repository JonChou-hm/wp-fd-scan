<?php
/*
FlipEm
Copyright (c) 2026 Andrei Petcu
Author: Andrei Petcu <hello@andreipetcu.com>
License: GNU General Public License v2.0 (GPLv2)
❤︎: FFF
*/

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'flipem_defaults' );

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	$flipem_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	if ( ! empty( $flipem_site_ids ) ) {
		foreach ( $flipem_site_ids as $flipem_site_id ) {
			switch_to_blog( (int) $flipem_site_id );
			delete_option( 'flipem_defaults' );
			restore_current_blog();
		}
	}
}
