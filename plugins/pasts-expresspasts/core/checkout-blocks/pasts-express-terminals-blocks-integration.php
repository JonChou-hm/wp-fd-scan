<?php
if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Class for integrating with WooCommerce Blocks
 */
class Pasts_Express_Terminals_Blocks_Integration implements IntegrationInterface
{
    private function get_block_assets_dir()
    {
        return PASTS_EXPRESS_DIR . 'assets/blocks/';
    }

    private function get_block_scripts_url()
    {
        return PASTS_EXPRESS_URL . 'assets/blocks/';
    }

    /**
     * The name of the integration.
     *
     * @return string
     */
    public function get_name()
    {
        return 'post';
    }

    /**
     * When called invokes any initialization/setup for the integration.
     */
    public function initialize()
    {
        require_once PASTS_EXPRESS_DIR . 'core/checkout-blocks/pasts-express-terminals-extend-store-endpoint.php';
        $this->register_post_terminals_block_frontend_scripts();
        $this->register_post_terminals_block_editor_scripts();
//        $this->register_post_terminals_block_editor_styles();
        $this->register_main_integration();
    }

    /**
     * Registers the main JS file required to add filters and Slot/Fills.
     */
    private function register_main_integration()
    {
        $script_path = $this->get_block_assets_dir() . 'index.js';
        $script_url = $this->get_block_scripts_url() . 'index.js';

        $script_asset_path = $this->get_block_assets_dir() . 'index.asset.php';

        $script_asset = file_exists($script_asset_path)
            ? require $script_asset_path
            : array(
                'dependencies' => array(),
                'version'      => $this->get_file_version($script_path),
            );

        wp_register_script(
            'pasts-express-terminals-blocks-integration',
            $script_url,
            $script_asset['dependencies'],
            $script_asset['version'],
            true
        );

        wp_set_script_translations(
            'pasts-express-terminals-blocks-integration',
            'pasts-expresspasts',
            PASTS_EXPRESS_DIR . 'languages'
        );
    }

    /**
     * Returns an array of script handles to enqueue in the frontend context.
     *
     * @return string[]
     */
    public function get_script_handles()
    {
        return array('pasts-express-terminals-blocks-integration', 'pasts-express-terminals-block-frontend');
    }

    /**
     * Returns an array of script handles to enqueue in the editor context.
     *
     * @return string[]
     */
    public function get_editor_script_handles()
    {
        return array('pasts-express-terminals-blocks-integration', 'pasts-express-terminals-block-editor');
    }

    /**
     * An array of key, value pairs of data made available to the block on the client side.
     *
     * @return array
     */
    public function get_script_data()
    {
        return array(
            'ajax_url'         => admin_url('admin-ajax.php'),
            'post_plugin_url'  => PASTS_EXPRESS_URL,
            'text_select_pt'   => Pasts_Express_Core::get_checkout_location_label('post_pt', __('Select terminal', 'pasts-expresspasts')),
            'text_select_po'   => Pasts_Express_Core::get_checkout_location_label('post_po', __('Select Post Customer Service Locations', 'pasts-expresspasts')),
            'not_found'        => __('Place not found', 'pasts-expresspasts'),
            'get_address_list' => __('Get address list', 'pasts-expresspasts'),
            'select'           => __('Select', 'pasts-expresspasts'),
            'please_select_pt' => __('Please select parcel terminal.', 'pasts-expresspasts'),
            'please_select_po' => __('Please select Post Customer Service Locations.', 'pasts-expresspasts'),
        );
    }

    public function register_post_terminals_block_editor_styles()
    {
        $style_path = $this->get_block_assets_dir() . 'style-post-terminals-block.css';

        $style_url = plugins_url($style_path, __FILE__);
        wp_enqueue_style(
            'pasts-express-terminals-block',
            $style_url,
            array(),
            $this->get_file_version($style_path)
        );
    }

    public function register_post_terminals_block_editor_scripts()
    {
        $script_path = $this->get_block_assets_dir() . 'pasts-express-terminals-block.js';
        $script_url = $this->get_block_scripts_url() . 'pasts-express-terminals-block.js';
        $script_asset_path = $this->get_block_assets_dir() . 'pasts-express-terminals-block.asset.php';
        $script_asset = file_exists($script_asset_path)
            ? require $script_asset_path
            : array(
                'dependencies' => array(),
                'version'      => $this->get_file_version($script_asset_path),
            );

        wp_register_script(
            'pasts-express-terminals-block-editor',
            $script_url,
            $script_asset['dependencies'],
            $script_asset['version'],
            true
        );

        wp_set_script_translations(
            'pasts-express-terminals-block-editor',
            'pasts-expresspasts',
            PASTS_EXPRESS_DIR . 'languages'
        );
    }

    public function register_post_terminals_block_frontend_scripts()
    {
        $script_path = $this->get_block_assets_dir() . 'pasts-express-terminals-block-frontend.js';
        $script_url = $this->get_block_scripts_url() . 'pasts-express-terminals-block-frontend.js';
        $script_asset_path = $this->get_block_assets_dir() . 'pasts-express-terminals-block-frontend.asset.php';

        $script_asset = file_exists($script_asset_path)
            ? require $script_asset_path
            : array(
                'dependencies' => array(),
                'version'      => $this->get_file_version($script_asset_path),
            );

        wp_register_script(
            'pasts-express-terminals-block-frontend',
            $script_url,
            $script_asset['dependencies'],
            $script_asset['version'],
            true
        );

        wp_set_script_translations(
            'pasts-express-terminals-block-frontend',
            'pasts-expresspasts',
            PASTS_EXPRESS_DIR . 'languages'
        );
    }

    /**
     * Get the file modified time as a cache buster if we're in dev mode.
     *
     * @param string $file Local path to the file.
     * @return string The cache buster value to use for the given file.
     */
    protected function get_file_version($file)
    {
        if (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG && file_exists($file)) {
            return filemtime($file);
        }
        return PASTS_EXPRESS_VERSION;
    }
}
