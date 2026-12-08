<?php

namespace JobMonetizer\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Admin {

    public function init(): void {
        add_filter( 'plugin_action_links_' . JOBMO_PLUGIN_BASENAME, [ $this, 'add_settings_link' ] );
    }

    public function add_settings_link( array $links ): array {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=job-monetizer' ) ),
            esc_html__( 'Settings', 'job-monetizer' )
        );
        array_unshift( $links, $settings_link );
        return $links;
    }
}
