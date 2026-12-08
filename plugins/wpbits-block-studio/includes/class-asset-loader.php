<?php

/**
 * Asset Loader Class
 *
 * Loads and manages CSS/JS assets for the plugin.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Asset Loader class.
 */
class Asset_Loader {
    use Traits\Singleton;
    /**
     * Plugin version for cache busting.
     *
     * @var string
     */
    private $version;

    /**
     * Plugin URL.
     *
     * @var string
     */
    private $plugin_url;

    /**
     * Initialize the class.
     */
    protected function init() {
        $this->version = ( defined( 'WPBS_VERSION' ) ? WPBS_VERSION : '1.0.0' );
        $this->plugin_url = plugin_dir_url( __DIR__ );
        add_action( 'admin_enqueue_scripts', array($this, 'load_admin_assets') );
        add_action( 'enqueue_block_editor_assets', array($this, 'load_editor_assets') );
        add_action( 'wp_enqueue_scripts', array($this, 'load_frontend_assets') );
    }

    /**
     * Load admin assets.
     *
     * @param string $hook Current admin page hook.
     */
    public function load_admin_assets( $hook ) {
        // Only load on plugin pages.
        if ( strpos( $hook, 'wpbits-block-studio' ) === false ) {
            return;
        }
        // Load React admin app.
        $asset_file_path = plugin_dir_path( __DIR__ ) . 'build/admin-asset.php';
        if ( file_exists( $asset_file_path ) ) {
            $asset = (include $asset_file_path);
        } else {
            $asset = array(
                'dependencies' => array(
                    'wp-element',
                    'wp-components',
                    'wp-i18n',
                    'wp-api-fetch'
                ),
                'version'      => $this->version,
            );
        }
        // Enqueue WordPress Media Library (needed for wp.media in IconPicker).
        wp_enqueue_media();
        wp_enqueue_code_editor( array(
            'type' => 'application/json',
        ) );
        $css_settings = array();
        // Enqueue admin script.
        wp_enqueue_script(
            'wpbs-admin',
            $this->plugin_url . 'build/admin.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );
        // Enqueue admin styles.
        wp_enqueue_style(
            'wpbs-admin-styles',
            $this->plugin_url . 'build/admin.css',
            array('wp-components'),
            $this->version
        );
        // Localize script with data.
        wp_localize_script( 'wpbs-admin', 'wpbsData', array(
            'apiUrl'            => rest_url( 'wpbs/v1' ),
            'nonce'             => wp_create_nonce( 'wp_rest' ),
            'pluginUrl'         => $this->plugin_url,
            'adminUrl'          => admin_url(),
            'page'              => $this->get_current_page( $hook ),
            'cssEditorSettings' => $css_settings,
        ) );
        // Set script translations.
        wp_set_script_translations( 'wpbs-admin', 'wpbits-block-studio', plugin_dir_path( __DIR__ ) . 'languages' );
    }

    /**
     * Load block editor assets.
     */
    public function load_editor_assets() {
        // Load WPBS helper functions for unified Twig templates
        wp_enqueue_script(
            'wpbs-helpers',
            $this->plugin_url . 'assets/js/wpbs-helpers.js',
            array('wp-data', 'wp-element'),
            $this->version,
            true
        );
        // Load editor preview styles if needed.
        $editor_styles_path = plugin_dir_path( __DIR__ ) . 'assets/css/editor-styles.css';
        if ( file_exists( $editor_styles_path ) ) {
            wp_enqueue_style(
                'wpbs-editor-preview',
                $this->plugin_url . 'assets/css/editor-styles.css',
                array(),
                $this->version
            );
        }
        // Load block preview script if needed.
        $preview_script_path = plugin_dir_path( __DIR__ ) . 'assets/js/block-preview.js';
        if ( file_exists( $preview_script_path ) ) {
            wp_enqueue_script(
                'wpbs-block-preview',
                $this->plugin_url . 'assets/js/block-preview.js',
                array(
                    'wp-blocks',
                    'wp-element',
                    'wp-components',
                    'wpbs-helpers'
                ),
                $this->version,
                true
            );
        }
    }

    /**
     * Load frontend assets.
     */
    public function load_frontend_assets() {
        // Load WPBS helper functions for unified Twig templates on frontend
        wp_enqueue_script(
            'wpbs-helpers',
            $this->plugin_url . 'assets/js/wpbs-helpers.js',
            array('wp-data', 'wp-element'),
            $this->version,
            true
        );
        // Load frontend styles for generated blocks if needed.
        // This is optional - generated blocks will have their own styles.
    }

    /**
     * Register block styles for a generated block.
     *
     * @param string $block_name Block name (namespace/slug).
     * @param string $style_path Path to the style file.
     */
    public function register_block_styles( $block_name, $style_path ) {
        if ( !file_exists( $style_path ) ) {
            return;
        }
        $handle = 'wpbs-block-' . sanitize_key( str_replace( '/', '-', $block_name ) );
        wp_register_style(
            $handle,
            $style_path,
            array(),
            filemtime( $style_path )
        );
        // Enqueue for the block.
        add_action( 'enqueue_block_assets', function () use($handle) {
            wp_enqueue_style( $handle );
        } );
    }

    /**
     * Get current admin page identifier.
     *
     * @param string $hook Current admin page hook.
     * @return string Page identifier.
     */
    private function get_current_page( $hook ) {
        if ( strpos( $hook, 'wpbits-block-studio-manage' ) !== false ) {
            return 'create';
        } elseif ( strpos( $hook, 'wpbits-block-studio-settings' ) !== false ) {
            return 'settings';
        }
        return 'dashboard';
    }

    /**
     * Enqueue specific asset.
     *
     * @param string $handle Asset handle.
     * @param string $type Asset type (script or style).
     * @param string $path Asset path relative to plugin.
     * @param array  $dependencies Asset dependencies.
     */
    public function enqueue_asset(
        $handle,
        $type,
        $path,
        $dependencies = array()
    ) {
        $url = $this->plugin_url . $path;
        if ( 'script' === $type ) {
            wp_enqueue_script(
                $handle,
                $url,
                $dependencies,
                $this->version,
                true
            );
        } elseif ( 'style' === $type ) {
            wp_enqueue_style(
                $handle,
                $url,
                $dependencies,
                $this->version
            );
        }
    }

    /**
     * Dequeue specific asset.
     *
     * @param string $handle Asset handle.
     * @param string $type Asset type (script or style).
     */
    public function dequeue_asset( $handle, $type ) {
        if ( 'script' === $type ) {
            wp_dequeue_script( $handle );
        } elseif ( 'style' === $type ) {
            wp_dequeue_style( $handle );
        }
    }

}
