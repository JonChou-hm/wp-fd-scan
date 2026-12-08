<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if ( ! function_exists( 'rorder_assets_url' ) ) {
    /**
     * Return the full URL to the assets folder.
     *
     * @param string $path Optional. Sub-path inside the assets folder.
     * @return string Full asset URL.
     */
    function rorder_assets_url( $path = '' ) {
        return plugin_dir_url( dirname( __FILE__ ) ) . 'assets/' . $path;
    }
}
