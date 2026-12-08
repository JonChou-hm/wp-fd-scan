<?php
/** Enqueue the isolated public presentation styles in their original cascade order. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class CBAH_Public_Assets {
    /**
     * All selectors are plugin-scoped. The dependency chain preserves specificity
     * and override order from the monolithic 1.8.5 stylesheet.
     *
     * @return void
     */
    public static function enqueue_component_styles() {
        $previous = array();
        $files = array(
            'cbah-dashboard-core.css',
            'cbah-snapshot.css',
            'cbah-ticker.css',
            'cbah-report-components.css',
            'cbah-compatibility.css',
        );
        foreach ( $files as $index => $filename ) {
            $handle = 'cbah-style-' . $index;
            $path = 'public/css/' . $filename;
            wp_enqueue_style( $handle, CBAH_PLUGIN_URL . $path, $previous, cbah_asset_version( $path ) );
            $previous = array( $handle );
        }
        // Preserve the existing handle targeted by inline typography variables.
        wp_register_style( 'cbah-frontend-style', false, $previous, CBAH_VERSION );
        wp_enqueue_style( 'cbah-frontend-style' );
    }
}
