<?php
/**
 * Plugin Name:         GamiPress - Points CSV Tool
 * Plugin URI:          https://wordpress.org/plugins/gamipress-points-csv-tool/
 * Description:         Tool to import/export points through CSV files.
 * Version:             1.0.1
 * Author:              GamiPress
 * Author URI:          https://gamipress.com/
 * Text Domain:         gamipress-points-csv-tool
 * Domain Path:         /languages/
 * Requires at least:   4.4
 * Tested up to:        6.9
 * License:             GNU AGPL v3.0 (http://www.gnu.org/licenses/agpl.txt)
 *
 * @package             GamiPress\Points_CSV_Tool
 * @author              GamiPress
 * @copyright           Copyright (c) GamiPress
 */

final class GamiPress_Points_CSV_Tool {

    /**
     * @var         GamiPress_Points_CSV_Tool $instance The one true GamiPress_Points_CSV_Tool
     * @since       1.0.0
     */
    private static $instance;

    /**
     * Get active instance
     *
     * @access      public
     * @since       1.0.0
     * @return      object self::$instance The one true GamiPress_Points_CSV_Tool
     */
    public static function instance() {
        if( !self::$instance ) {
            self::$instance = new GamiPress_Points_CSV_Tool();
            self::$instance->constants();
            self::$instance->includes();
            self::$instance->hooks();
            self::$instance->load_textdomain();
        }

        return self::$instance;
    }

    /**
     * Setup plugin constants
     *
     * @access      private
     * @since       1.0.0
     * @return      void
     */
    private function constants() {
        // Plugin version
        define( 'GAMIPRESS_POINTS_CSV_TOOL_VER', '1.0.1' );

        // Plugin path
        define( 'GAMIPRESS_POINTS_CSV_TOOL_DIR', plugin_dir_path( __FILE__ ) );

        // Plugin URL
        define( 'GAMIPRESS_POINTS_CSV_TOOL_URL', plugin_dir_url( __FILE__ ) );
    }

    /**
     * Include plugin files
     *
     * @access      private
     * @since       1.0.0
     * @return      void
     */
    private function includes() {

        if( $this->meets_requirements() ) {

            require_once GAMIPRESS_POINTS_CSV_TOOL_DIR . 'includes/scripts.php';
            require_once GAMIPRESS_POINTS_CSV_TOOL_DIR . 'includes/tool.php';

        }
    }

    /**
     * Setup plugin hooks
     *
     * @access      private
     * @since       1.0.0
     * @return      void
     */
    private function hooks() {
        // Setup our activation and deactivation hooks
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

        add_action( 'admin_notices', array( $this, 'admin_notices' ) );
    }

    /**
     * Activation hook for the plugin.
     *
     * @since  1.0.0
     */
    function activate() {

        if( $this->meets_requirements() ) {

        }

    }

    /**
     * Deactivation hook for the plugin.
     *
     * @since  1.0.0
     */
    function deactivate() {

    }

    /**
     * Plugin admin notices.
     *
     * @since  1.0.0
     */
    public function admin_notices() {

        // This add-on gets deprecated since has been included on 1.6.4, so, let's inform to the user
        if ( class_exists( 'GamiPress' ) && version_compare( GAMIPRESS_VER, '1.6.4', '>=' ) ) : ?>

            <div id="message" class="notice notice-error is-dismissible">
                <p>
                    <?php echo __( 'GamiPress - Points CSV Tool has been included as a built-in tool on GamiPress 1.6.4, so you can deactivate and uninstall this tool.', 'gamipress-points-csv-tool' ); ?>
                </p>
            </div>

        <?php elseif ( ! $this->meets_requirements() && ! defined( 'GAMIPRESS_ADMIN_NOTICES' ) ) : ?>

            <div id="message" class="notice notice-error is-dismissible">
                <p>
                    <?php printf(
                        __( 'GamiPress - Points CSV Tool requires %s in order to work. Please install and activate them.', 'gamipress-points-csv-tool' ),
                        '<a href="https://wordpress.org/plugins/gamipress/" target="_blank">GamiPress</a>'
                    ); ?>
                </p>
            </div>

            <?php define( 'GAMIPRESS_ADMIN_NOTICES', true ); ?>

        <?php endif;

    }

    /**
     * Check if there are all plugin requirements
     *
     * @since  1.0.0
     *
     * @return bool True if installation meets all requirements
     */
    private function meets_requirements() {

        if ( class_exists( 'GamiPress' ) ) {

            // This add-on gets deprecated since has been included on 1.6.4, so, just return true if user didn't update to 1.6.4
            if( version_compare( GAMIPRESS_VER, '1.6.4', '<' ) ) {
                return true;
            } else {
                return false;
            }
        } else {
            return false;
        }

    }

    /**
     * Internationalization
     *
     * @access      public
     * @since       1.0.0
     * @return      void
     */
    public function load_textdomain() {

        // Set filter for language directory
        $lang_dir = GAMIPRESS_POINTS_CSV_TOOL_DIR . '/languages/';
        $lang_dir = apply_filters( 'gamipress_points_csv_tool_languages_directory', $lang_dir );

        // Traditional WordPress plugin locale filter
        $locale = apply_filters( 'plugin_locale', get_locale(), 'gamipress-points-csv-tool' );
        $mofile = sprintf( '%1$s-%2$s.mo', 'gamipress-points-csv-tool', $locale );

        // Setup paths to current locale file
        $mofile_local   = $lang_dir . $mofile;
        $mofile_global  = WP_LANG_DIR . '/gamipress-points-csv-tool/' . $mofile;

        if( file_exists( $mofile_global ) ) {
            // Look in global /wp-content/languages/gamipress/ folder
            load_textdomain( 'gamipress-points-csv-tool', $mofile_global );
        } elseif( file_exists( $mofile_local ) ) {
            // Look in local /wp-content/plugins/gamipress/languages/ folder
            load_textdomain( 'gamipress-points-csv-tool', $mofile_local );
        } else {
            // Load the default language files
            load_plugin_textdomain( 'gamipress-points-csv-tool', false, $lang_dir );
        }

    }

}

/**
 * The main function responsible for returning the one true GamiPress_Points_CSV_Tool instance to functions everywhere
 *
 * @since       1.0.0
 * @return      \GamiPress_Points_CSV_Tool The one true GamiPress_Points_CSV_Tool
 */
function GamiPress_Points_CSV_Tool() {
    return GamiPress_Points_CSV_Tool::instance();
}
add_action( 'plugins_loaded', 'GamiPress_Points_CSV_Tool' );
