<?php
/**
 * Zozonest_Admin Class
 */

namespace Zeventra\Admin;

use Zeventra\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Init {

    private static $_instance = null;

    public $helper;

    public static function get_instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

    public function __construct() {
        $this->helper = new Helper();
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_menu', [ $this, 'rearrange_admin_menu' ], 999 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
    }

    public function rearrange_admin_menu() {
        global $submenu;

        $parent = 'zeventra';

        if ( isset( $submenu[ $parent ] ) ) {

            $order = array(
                'zeventra',
                'zeventra-settings',
                'zozo-event-available-shortcodes',
            );

            $ordered = array();

            foreach ( $order as $slug ) {
                foreach ( $submenu[ $parent ] as $key => $item ) {

                    if ( isset( $item[2] ) && $item[2] === $slug ) {
                        $ordered[] = $item;
                        unset( $submenu[ $parent ][ $key ] );
                        break;
                    }
                }
            }

            $submenu[ $parent ] = $ordered;
        }
    }

    public function add_admin_menu() {
        add_menu_page(
            __( 'Zeventra', 'zeventra' ),
            __( 'Zeventra', 'zeventra' ),
            'manage_event_settings',
            'zeventra',
            array( $this, 'render_event_builder_admin_page' ),
            ZEVENTRA_PLUGIN_URL . 'admin/assets/images/icon.png',
            18
        );
        add_submenu_page(
            'zeventra',
            __( 'Dashboard', 'zeventra' ),
            __( 'Dashboard', 'zeventra' ),
            'manage_options',
            'zeventra',
            array( $this, 'render_event_builder_admin_page' )
        );
    }

    public function enqueue_admin_assets( $hook ) {
        wp_enqueue_style( 'zozo-ec-admin-icon', ZEVENTRA_PLUGIN_URL . 'admin/assets/css/admin-icon.css', [], ZEVENTRA_VERSION );

        if ( strpos( $hook, 'zeventra' ) !== false ) {
            if ( ! wp_style_is( 'wp-color-picker', 'enqueued' ) ) {
                wp_enqueue_style( 'wp-color-picker' );
            }

            if ( ! wp_script_is( 'wp-color-picker', 'enqueued' ) ) {
                wp_enqueue_script( 'wp-color-picker' );
            }

            if ( function_exists( 'wp_enqueue_media' ) ) {
                wp_enqueue_media();
            }

            wp_enqueue_style( 'zozo-ec-admin-styles', ZEVENTRA_PLUGIN_URL . 'admin/assets/css/admin-style.css', [], ZEVENTRA_VERSION );

            wp_enqueue_script( 'zozo-ec-color-alpha', ZEVENTRA_PLUGIN_URL . 'admin/assets/js/wp-color-picker-alpha.min.js', array( 'wp-color-picker' ), '3.0.4', true );
            wp_enqueue_script( 'zozo-ec-admin', ZEVENTRA_PLUGIN_URL . 'admin/assets/js/admin-script.js', array( 'jquery' ), ZEVENTRA_VERSION, true );
            wp_enqueue_script( 'zozo-ec-plugin-options', ZEVENTRA_PLUGIN_URL . 'admin/assets/js/plugin-options.js', array( 'jquery' ), ZEVENTRA_VERSION, true );
        }

        if ( $hook == 'post-new.php' || $hook == 'post.php' || $hook == 'zozo_booking_page_zozo-booking-dashboard' ) {
            wp_enqueue_style( 'zozo-ec-admin-styles', ZEVENTRA_PLUGIN_URL . 'admin/assets/css/admin-style.css', [], ZEVENTRA_VERSION );
            wp_enqueue_script( 'zozo-ec-admin', ZEVENTRA_PLUGIN_URL . 'admin/assets/js/admin-script.js', array( 'jquery' ), ZEVENTRA_VERSION, true );
        }
    }

    public function render_event_builder_admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            if ( current_user_can( 'manage_event_settings' ) ) {
                wp_safe_redirect( admin_url( 'admin.php?page=zeventra-settings' ) );
                exit;
            }

            wp_die( esc_html__( 'You do not have permission to access this page.', 'zeventra' ) );
        }

        $screen = get_current_screen();
        $current_page = $screen->base;
        ?>
            <div class="wrap zozo-admin-wrap">
                <div class="zozo-eventbuilder-settings-wrap">
                    <div class="zozo-eventbuilder-header-bar">
                        <div class="zozo-eventbuilder-header-left">
                            <div class="eventbuilder-admin-logo-inline">
                                <img src="<?php echo esc_url( ZEVENTRA_PLUGIN_URL . 'admin/assets/images/icon.png' ); ?>" alt="<?php echo esc_attr__( 'Zeventra', 'zeventra' ); ?>">
					        </div>
                            <h6 class="title">
                                <?php esc_html_e( 'Zeventra', 'zeventra' ); ?>
                                <span class="eventbuilder-version"><?php echo esc_html( ZEVENTRA_VERSION ); ?></span>
                            </h6>
                        </div>
                        <div class="zozo-eventbuilder-header-right">
                            <div class="nav-theme-options">
                                <?php $this->helper->render_admin_nav_links( $current_page ); ?>
                            </div>
                        </div>
                    </div>
                    <div class="zozo-eventbuilder-inner-wrap">
                        <div class="zozo-eventbuilder-content-wrap">
                            <div class="welcome-message">
                                <h6><?php esc_html_e( 'Welcome to Zeventra!', 'zeventra' ); ?></h6>
                                <p><?php esc_html_e( 'Thank you for using our plugin. We hope you enjoy our plugin!', 'zeventra' ); ?></p>
                            </div>
                            <div class="eventbuilder-tab">
                                <div class="container">
                                    <div class="row">
                                        <div class="col-6 mb-4">
						    				<div class="media admin-box">
						    					<div class="admin-box-icon mr-3">
						    						<span class="dashicons dashicons-admin-page"></span>								
						    					</div>
						    					<div class="media-body admin-box-info">
						    						<h3 class="admin-box-title"><?php esc_html_e( 'Documention', 'zeventra' ); ?></h3>
						    						<div class="admin-box-content">
						    							<?php esc_html_e( 'Get started by spending some time with the documentation.', 'zeventra' ); ?>
						    						</div>
						    						<a href="<?php echo esc_url( 'https://zeventra.zozothemes.com/docs/documentation/introduction/' );?> " class="eventbuilder-secondary-submit btn-default" target="__blank"><?php esc_html_e( 'Go Here', 'zeventra' ); ?></a>
						    					</div>
						    				</div>
						    			</div><!-- .col -->
                                         <div class="col-6 mb-4">
                                            <div class="media admin-box">
                                                <div class="admin-box-icon mr-3">
                                                    <span class="dashicons dashicons-desktop"></span>								
                                                </div>
                                                <div class="media-body admin-box-info">
                                                    <h3 class="admin-box-title"><?php esc_html_e( 'Live Demos', 'zeventra' ); ?></h3>
                                                    <div class="admin-box-content">
                                                        <?php esc_html_e( 'Check how they look and function on live websites.', 'zeventra' ); ?>
                                                    </div>
                                                    <a href="<?php echo esc_url( 'https://zeventra.zozothemes.com/' );?>" class="eventbuilder-secondary-submit btn-default" target="_blank">
                                                        <?php esc_html_e( 'Go Here', 'zeventra' ); ?>
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <div class="footer-section">Thanks for choosing our plugin by <a href="https://zozothemes.com">Zozothemes!</a></div>
                    </div>
                </div>
                </div>
            </div>
        <?php
    }
}

Init::get_instance();