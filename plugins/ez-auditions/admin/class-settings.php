<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Settings {

    /**
     * Get the configured public audition page ID.
     *
     * @return int
     */
    public static function get_public_page_id() {

        return intval(
            get_option(
                'ezau_public_page_id',
                0
            )
        );

    }

    /**
     * Get the configured public audition page URL.
     *
     * @return string
     */
    public static function get_public_page_url() {

        $page_id =
            self::get_public_page_id();

        if ( ! $page_id ) {

            return '';

        }

        return get_permalink(
            $page_id
        );

    }
    
    /**
     * Get the configured frontend style mode.
     *
     * @return string
     */
    public static function get_style_mode() {

        return get_option(
            'ezau_style_mode',
            'ezauditions'
        );

    }
    
    /**
     * Determine whether the plugin stylesheet should be loaded.
     *
     * @return bool
     */
    public static function use_plugin_styles() {

        return
            'ezauditions' ===
            self::get_style_mode();

    }

}