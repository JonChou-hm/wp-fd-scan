<?php

namespace EssentialBlocks\Admin;

use PriyoMukul\WPNotice\Notices;
use EssentialBlocks\Utils\Helper;
use EssentialBlocks\Utils\ImageValidator;
use EssentialBlocks\Utils\Settings;
use PriyoMukul\WPNotice\Utils\CacheBank;
use EssentialBlocks\Traits\HasSingletone;
use EssentialBlocks\Dependencies\Insights;
use PriyoMukul\WPNotice\Utils\NoticeRemover;
use EssentialBlocks\Admin\PointerNotices;

// use EssentialBlocks\Dependencies\WPNotice\Notices;

class Admin {

    use HasSingletone;

    /**
     * Notice queue refresh key for upsell notices. Changing it resets their
     * start/expire once; it must not follow the plugin version.
     */
    const UPSELL_NOTICE_REFRESH = 'wporg-2026-10';

    /**
     * Last moment of the Black Friday 2026 campaign (site time).
     */
    const BF_CAMPAIGN2026_END = '11:59:59pm 14th December, 2026';

    /**
     * Whether the Black Friday 2026 campaign is running.
     *
     * @return bool
     */
    public static function bf_campaign2026_running() {
        return intval( current_time( 'timestamp' ) ) <= strtotime( self::BF_CAMPAIGN2026_END );
    }

    /**
     * Plugin Usage Insight
     *
     * @var Insights|null
     */
    private $insights = null;
    private static $cache_bank;

    /**
     * This plugin's notice system, set by notices().
     *
     * @var Notices|null
     */
    private $notices_app = null;

    public function __construct() {
        $this->plugin_usage_insights();

        require_once ESSENTIAL_BLOCKS_DIR_PATH . 'includes/Dependencies/wpnotice.php';

        self::$cache_bank = CacheBank::get_instance();

        // Remove OLD notice from 1.0.0 (if other WPDeveloper plugin has notice)
        NoticeRemover::get_instance( '1.0.0' );

        // Initialize Pointer Notices
        PointerNotices::get_instance();

        // Register example pointer notices
        add_action( 'admin_init', array( $this, 'register_pointer_notices' ) );

        add_action( 'init', array( $this, 'notices' ) );

        add_action( 'admin_menu', array( $this, 'admin_menu' ) );

        // Update message for showing notice for new release
        add_action( 'in_plugin_update_message-essential-blocks/essential-blocks.php', array( $this, 'plugin_update' ), 10, 2 );

        add_filter( 'block_categories_all', array( $this, 'register_category' ), 99, 2 );

        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

        add_action( 'wp_ajax_save_eb_admin_options', array( $this, 'save' ) );
        add_action( 'wp_ajax_get_eb_admin_options', array( $this, 'get' ) );
        add_action( 'wp_ajax_eb_save_quick_toolbar_blocks', array( $this, 'eb_save_quick_toolbar_blocks' ) );
        add_action( 'wp_ajax_hide_pattern_library', array( $this, 'hide_pattern_library' ) );
        add_action( 'wp_ajax_reset_eb_admin_options', array( $this, 'reset' ) );
        add_action( 'wp_ajax_get_eb_admin_templates', array( $this, 'templates' ) );
        add_action( 'wp_ajax_get_eb_admin_template_count', array( $this, 'template_count' ) );
        add_action( 'wp_ajax_eb_admin_promotion', array( $this, 'eb_admin_promotion' ) );
        add_action( 'plugin_action_links', array( $this, 'eb_menu_action_links' ), 10, 2 );
        add_action( 'eb_admin_page_setting', array( $this, 'eb_show_admin_menu_notice' ) );
        add_action( 'in_admin_header', array( $this, 'remove_admin_notice' ), 99 );

        // Redirect after Plugin is updated
        add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
        add_action( 'admin_init', array( $this, 'enable_notices' ), 11 );
        add_action( 'admin_footer', array( $this, 'eb_whats_new_notice' ) );
    }

    public function enable_notices() {
        // called plugin insights
        // $this->plugin_usage_insights();

        $this->clear_stuck_notice_pause();

        try {
            $this->notices();
        } catch ( \Exception $e ) {
            unset( $e );
        }
    }

    /**
     * Older wp-notice copies passed time() + TTL as the transient expiration,
     * so dismissing any notice paused every notice for ~56 years instead of
     * 10 hours. Drop a pause that outlives the intended window.
     *
     * @return void
     */
    private function clear_stuck_notice_pause() {
        $timeout = (int) get_option( '_transient_timeout_wpnotice_priority_time_expired' );

        if ( $timeout > time() + 10 * HOUR_IN_SECONDS ) {
            delete_transient( 'wpnotice_priority_time_expired' );
        }
    }

    public function maybe_redirect() {
        // Do not redirect AJAX requests
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return;
        }

        if ( get_transient( 'essential_block_maybe_whatsnew_redirect' ) == true ) {
            delete_transient( 'essential_block_maybe_whatsnew_redirect' );

            if ( ! is_multisite() ) {
                wp_safe_redirect( add_query_arg( array( 'page' => 'welcome-essential-blocks' ), admin_url( 'admin.php' ) ) );
            }
        }
    }

    public function admin_menu() {
        $eb_version = get_option( 'essential_blocks_version' );

        $menu_notice = ( $this->menu_notice_should_show() ) ? '<span class="eb-menu-notice">1</span>' : '';
        add_menu_page(
            __( 'Essential Blocks', 'essential-blocks' ),
            /* translators: 1: notice number */
            sprintf( __( 'Essential Blocks %s', 'essential-blocks' ), $menu_notice ),
            'activate_plugins',
            'essential-blocks',
            array( $this, 'admin_page' ),
            ESSENTIAL_BLOCKS_ADMIN_URL . 'assets/images/eb-icon-21x21.svg',
            60
        );

        // Welcome Page
        add_submenu_page(
            '',
            'Welcome Page',
            'Welcome Page',
            'activate_plugins',
            'welcome-essential-blocks',
            array( $this, 'welcome_page' )
        );
    }

    public function admin_page() {
        Helper::views( 'admin', array() );
    }

    public function welcome_page() {
        Helper::views( 'welcome', array() );
    }

    /**
     * Menu Action Links
     *
     * @since 4.1.0
     */
    public function eb_menu_action_links( $links, $file ) {
        if ( ESSENTIAL_BLOCKS_PLUGIN_BASENAME === $file ) {
            $settings_links = sprintf(
                '<a href="%1$s">Settings</a>',
                admin_url( 'admin.php?page=essential-blocks' )
            );

            array_unshift( $links, $settings_links );
            // have to change the Go Pro Text and url after 04 Dec 2025
            if ( ! class_exists( 'EssentialBlocks\Pro\Plugin' ) ) {
                $go_pro_link = sprintf(
                    '<a target="_blank" href="%1$s"><strong style="color:#CF4CDD;display: inline-block;">Upgrade to Pro</strong></a>',
                    ESSENTIAL_BLOCKS_UPGRADE_PRO_URL
                );
                array_push( $links, $go_pro_link );
            }
        }

        return $links;
    }

    /**
     * Register Block Category
     */
    public function register_category( $categories, $post ) {
        // Add another category only if Essential Pro Block is not active
        if ( ! defined( 'ESSENTIAL_BLOCKS_IS_PRO_ACTIVE' ) || ! ESSENTIAL_BLOCKS_IS_PRO_ACTIVE ) {
            array_unshift( $categories, array(
                'slug' => 'essential-blocks-pro',
                'title' => __( 'Essential Blocks Pro', 'essential-blocks' ),
                'icon' => ESSENTIAL_BLOCKS_ICON
            ) );
        }

        array_unshift( $categories, array(
            'slug' => 'essential-blocks',
            'title' => __( 'Essential Blocks', 'essential-blocks' ),
            'icon' => ESSENTIAL_BLOCKS_ICON
        ) );

        return $categories;
    }

    /**
     * Update message for showing notice for new release
     */
    public function plugin_update( $plugin_data, $new_data ) {
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        $upgrade_notice = false;
        if ( isset( $new_data->upgrade_notice ) ) {
            $upgrade_notice = $new_data->upgrade_notice;
        }

        Helper::version_update_warning( $plugin_data[ 'Version' ], $plugin_data[ 'new_version' ], $upgrade_notice );
    }

    /**
     * WP Insights Integration
     */
    public function plugin_usage_insights() {
        $this->insights = Insights::get_instance(
            ESSENTIAL_BLOCKS_FILE,
            array(
                'opt_in' => true,
                'goodbye_form' => true,
                'item_id' => 'fa45e4a52a650579e98c'
            )
        );

        add_action( 'admin_init', function () {
            $this->insights->set_notice_options(
                array(
                    'notice' => __( 'Congratulations, you’ve successfully installed <strong>Essential Blocks for Gutenberg</strong>. We got <strong>2500+ FREE Gutenberg ready Templates</strong> waiting for you <span class="gift-icon">&#127873;</span>', 'essential-blocks' ),
                    'extra_notice' => __(
                        'We collect non-sensitive diagnostic data and plugin usage information: your site URL, WordPress & PHP version, plugins & themes and the admin email address. This data lets us make sure this plugin always stays compatible with the most popular plugins and themes. Nothing is sent unless you opt in, and you can opt out any time by deactivating the plugin.',
                        'essential-blocks'
                    ),
                    'yes' => __( 'Send me FREE Templates', 'essential-blocks' ),
                    'no' => __( 'I don\'t want FREE Templates', 'essential-blocks' )
                )
            );
        } );

        $this->insights->init();
    }

    /**
     * Admin notices for Review and others.
     *
     * @return void
     */
    public function notices() {
        global $pagenow;
        if ( 'post.php' === $pagenow || 'post-new.php' === $pagenow || 'site-editor.php' === $pagenow ) {
            return;
        }
        $notices = new Notices(
            array(
                'id' => 'essential_blocks',
                'storage_key' => 'notices',
                'lifetime' => 3,
                'priority' => 3,
                'stylesheet_url' => ESSENTIAL_BLOCKS_URL . 'assets/css/notices.css',
                'styles' => ESSENTIAL_BLOCKS_URL . 'assets/css/notices.css'
                // 'dev_mode' => true
            )
        );

        /**
         * Upsell notices stay on our own screens plus Dashboard / Plugins,
         * for admins only, and expire instead of returning on every update.
         * Bump self::UPSELL_NOTICE_REFRESH to reset the queue on purpose.
         */
        $upsell_screens = array( 'dashboard', 'plugins', 'toplevel_page_essential-blocks' );

        $this->notices_app = $notices;

        /**
         * Black Friday Campaign 2026 Notice
         *
         * While it runs, it is the only notice Essential Blocks registers.
         * The notice system prints only the first notice in its queue (by
         * start date) and never tries the next one, so a registered notice
         * that is merely hidden can block this one. The other notices come
         * back on their own once the campaign ends.
         */
        $bf_campaign2026_end     = strtotime( self::BF_CAMPAIGN2026_END );
        $bf_campaign2026_running = self::bf_campaign2026_running();

        $bf_campaign2026_message = '<p class="eb_notice_content" style="margin-top: 0; margin-bottom: 10px;">🛍️ <strong>Black Friday Sale:</strong> Build faster on Gutenberg with 70+ PRO blocks &amp; 3,000+ ready templates – <strong>now up to 40% OFF!</strong></p>
        <a class="button button-primary" href="https://essential-blocks.com/bfcm2026/admin-notice" target="_blank" style="background-color: #5252DC; border-color: #5252DC; border-radius: 6px; font-size: 14px; font-weight: 500;" >Upgrade To Pro Now</a>
        <a class="button button-secondary" href="https://essential-blocks.com/bfcm2026/admin-notice-ltd" target="_blank" style="color: #171717; background-color: #EFEFEF; border-color: #D1D1D1; border-radius: 6px; font-size: 14px; font-weight: 500;">Give Me LIFETIME Access</a>
        <button data-dismiss="true" class="dismiss-btn button button-link" style="color: #424242; font-size: 14px; text-decoration: underline;">' . esc_html__( 'I Want To Pay Full Price', 'essential-blocks' ) . '</button>';
        $bf_campaign2026_notice = array(
            'thumbnail' => ESSENTIAL_BLOCKS_URL . 'assets/images/eb-logo-full.svg',
            'html' => $bf_campaign2026_message
        );

        //Black Friday Campaign 2026 Notice Add
        $notices->add(
            'bf_campaign2026',
            $bf_campaign2026_notice,
            array(
                // A minute in the past, not "now": the notice is hidden while
                // time() <= start, so a start of now could make show() differ
                // between hooks of one request. A new queue entry is only picked
                // up on the next request, so after an update the first load
                // shows the popup and the notice follows from the second load.
                'start' => $notices->time() - MINUTE_IN_SECONDS,
                'expire' => $bf_campaign2026_end,
                'classes' => 'eb-notice put-dismiss-notice',
                'dismissible' => true,
                'refresh' => self::UPSELL_NOTICE_REFRESH,
                'screens' => $upsell_screens,
                'capability' => 'manage_options',
                'do_action' => 'eb_bf2026_campaign',
                // Closing the Black Friday pointer declines the offer too.
                'display_if' => ! ESSENTIAL_BLOCKS_IS_PRO_ACTIVE && ! self::is_bf_campaign2026_pointer_closed()
            )
        );

        /**
         * Early bird specials
         */
        $early_bird_message = '<p class="eb_notice_content" style="margin-top: 0; margin-bottom: 10px;">🔥 Essential Blocks PRO: Get access to premium Gutenberg blocks, features & website templates</p>
        <a class="button button-primary" href="https://essential-blocks.com/eb-pro-upgrade" target="_blank">Upgrade to PRO Now</a>
        <button data-dismiss="true" class="dismiss-btn button button-secondary">' . esc_html__( 'Dismiss', 'essential-blocks' ) . '</button>';
        $early_bird_notice = array(
            'thumbnail' => ESSENTIAL_BLOCKS_URL . 'assets/images/eb-logo-full.svg',
            'html' => $early_bird_message
        );

        //Early bird Notice Add
        if ( ! $bf_campaign2026_running ) {
            $notices->add(
                'early_bird',
                $early_bird_notice,
                array(
                    'start' => $notices->strtotime( '+1 days' ),
                    'expire' => $notices->strtotime( '+31 days' ),
                    'classes' => 'eb-notice put-dismiss-notice',
                    'dismissible' => true,
                    'refresh' => self::UPSELL_NOTICE_REFRESH,
                    'screens' => $upsell_screens,
                    'capability' => 'manage_options',
                    'do_action' => 'eb_early_bird_campaign',
                    'display_if' => ! ESSENTIAL_BLOCKS_IS_PRO_ACTIVE
                )
            );
        }

        /**
         * Review Notice
         *
         * @var mixed $message
         */

        $message = __(
            'We hope you\'re enjoying Essential Block for Gutenberg! Could you please do us a BIG favor and give it a 5-star rating on WordPress to help us spread the word and boost our motivation?',
            'essential-blocks'
        );

        $_review_notice = array(
            'thumbnail' => ESSENTIAL_BLOCKS_URL . 'assets/images/eb-logo-full.svg',
            'html' => '<p>' . $message . '</p>',
            'links' => array(
                'later' => array(
                    'link' => 'https://wordpress.org/support/plugin/essential-blocks/reviews/#new-post',
                    'label' => __( 'Sure, you deserve it!', 'essential-blocks' ),
                    'icon_class' => 'dashicons dashicons-external',
                    'attributes' => array(
                        'target' => '_blank',
                        'class' => 'btn'
                        // 'data-dismiss' => false
                    )
                ),
                'allready' => array(
                    'label' => __( 'I already did', 'essential-blocks' ),
                    'icon_class' => 'dashicons dashicons-smiley',
                    'attributes' => array(
                        'data-dismiss' => true
                    )
                ),
                'maybe_later' => array(
                    'label' => __( 'Maybe Later', 'essential-blocks' ),
                    'icon_class' => 'dashicons dashicons-calendar-alt',
                    'attributes' => array(
                        'data-later' => true,
                        'class' => 'dismiss-btn'
                    )
                ),
                'support' => array(
                    'link' => 'https://wpdeveloper.com/support',
                    'attributes' => array(
                        'target' => '_blank'
                    ),
                    'label' => __( 'I need help', 'essential-blocks' ),
                    'icon_class' => 'dashicons dashicons-sos'
                ),
                'never_show_again' => array(
                    'label' => __( 'Never show again', 'essential-blocks' ),
                    'icon_class' => 'dashicons dashicons-dismiss',
                    'attributes' => array(
                        'data-dismiss' => true
                    )
                )
            )
        );

        // Review Notice Add
        if ( ! $bf_campaign2026_running ) {
            $notices->add(
                'review',
                $_review_notice,
                array(
                    'start' => $notices->strtotime( '+7 days' ),
                    // 'start'       => $notices->time(),
                    'recurrence' => 15,
                    'dismissible' => true,
                    'refresh' => ESSENTIAL_BLOCKS_VERSION,
                    'screens' => array(
                        'dashboard',
                        'plugins',
                        'themes',
                        'edit-page',
                        'edit-post',
                        'users',
                        'tools',
                        'options-general',
                        'nav-menus'
                    )
                )
            );
        }

        /**
         * Opt-In Notice
         */
        if ( null != $this->insights && ! $bf_campaign2026_running ) {
            $notices->add(
                'opt_in',
                array( $this->insights, 'notice' ),
                array(
                    'classes' => 'updated put-dismiss-notice',
                    'start' => $notices->strtotime( '+2 days' ),
                    // 'start'       => $notices->time(),
                    'expire' => $notices->strtotime( '+32 days' ),
                    'dismissible' => true,
                    'refresh' => self::UPSELL_NOTICE_REFRESH,
                    'screens' => $upsell_screens,
                    'capability' => 'manage_options',
                    'do_action' => 'wpdeveloper_notice_clicked_for_essential-blocks',
                    'display_if' => ! ESSENTIAL_BLOCKS_IS_PRO_ACTIVE
                )
            );
        }

        self::$cache_bank->create_account( $notices );
        self::$cache_bank->calculate_deposits( $notices );
    }

    public function enqueue_styles( $hook ) {
        wpdev_essential_blocks()->assets->enqueue( 'menu', 'css/eb-menu.css' );
        $this->eb_admin_inline_css();
        if ( 'toplevel_page_essential-blocks' !== $hook ) {
            return;
        }

        wpdev_essential_blocks()->assets->enqueue( 'admin', 'css/admin.css' );
        wpdev_essential_blocks()->assets->enqueue( 'admin-custom', 'admin/dashboard/admin.css' );
    }

    public function enqueue_scripts( $hook ) {
        wp_enqueue_script( 'jquery' );

        wpdev_essential_blocks()->assets->register( 'admin-controls-util', 'admin/controls/controls.js', array(
            'regenerator-runtime',
            'essential-blocks-blocks-localize'
        ) );

        wpdev_essential_blocks()->assets->register_optional( 'babel-bundle', 'vendors/js/bundle.babel.js' );
        wpdev_essential_blocks()->assets->register( 'vendor-bundle', 'vendors/js/bundles.js', array( 'essential-blocks-babel-bundle', 'essential-blocks-blocks-localize' ) );
        wpdev_essential_blocks()->assets->register( 'flv', 'js/react-player/flv.min.js' );
        wpdev_essential_blocks()->assets->register( 'dash', 'js/react-player/dash.all.min.js' );
        wpdev_essential_blocks()->assets->register( 'hls', 'js/react-player/hls.min.js' );

        if ( 'toplevel_page_essential-blocks' !== $hook ) {
            return;
        }
        wpdev_essential_blocks()->assets->enqueue(
            'admin',
            'admin/dashboard/admin.js',
            array(
                'lodash',
                'essential-blocks-vendor-bundle',
                'essential-blocks-admin-controls-util',
                'essential-blocks-hls',
                'essential-blocks-flv',
                'essential-blocks-dash',
                'regenerator-runtime'
            )
        );

        wpdev_essential_blocks()->assets->enqueue( 'eb-admin', 'js/admin.js', [ 'essential-blocks-blocks-localize' ] );
    }

    /**
     * AJAX Save function
     */
    public function save() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        if ( isset( $_POST[ 'type' ] ) ) {
            $type  = trim( sanitize_text_field( $_POST[ 'type' ] ) );
            $key   = isset( $_POST[ 'key' ] ) ? trim( sanitize_text_field( $_POST[ 'key' ] ) ) : '';
            $value = isset( $_POST[ 'value' ] ) ? trim( sanitize_text_field( $_POST[ 'value' ] ) ) : '';

            $settings = Settings::get_instance();

            switch ( $type ) {
                case 'settings':
                    /**
                     * Save blocks Settings options
                     */
                    $updated = $settings->save_eb_settings( $key, $value );
                    wp_send_json_success( $updated );
                    break;

                case 'enable_disable':
                    /**
                     * Save Enable/disable blocks options
                     */
                    $value   = json_decode( wp_unslash( $value ), true );
                    $updated = $settings->save_blocks_option( $value );
                    wp_send_json_success( $updated );
                    break;
                case 'write_with_ai':
                    /**
                     * Save blocks write_with_ai options
                     */
                    $value = json_decode( wp_unslash( $value ) );

                    // Use AI integration class for validation and saving
                    if ( class_exists( 'EssentialBlocks\Integrations\AI\AI' ) ) {
                        $result = \EssentialBlocks\Integrations\AI\AI::validate_and_save_ai_settings( $value );

                        if ( ! $result[ 'success' ] ) {
                            wp_send_json_error( array(
                                'message'    => $result[ 'message' ],
                                'type'       => $result[ 'type' ],
                                'error_type' => $result[ 'error_type' ] ?? '',
                                'model'      => $result[ 'model' ] ?? ''
                            ) );
                            return;
                        }

                        wp_send_json_success( $result[ 'data' ] );
                    } else {
                        // Fallback to direct save if AI class not available
                        $updated = $settings->save_eb_write_with_ai( $value );
                        wp_send_json_success( $updated );
                    }
                    break;
                default:
                    wp_send_json_error( __( 'Something went wrong regarding saving options data.', 'essential-blocks' ) );
            }
        } else {
            wp_send_json_error( __( 'Something went wrong regarding saving options data.', 'essential-blocks' ) );
        }
    }

    /**
     * AJAX Reset function
     */
    public function reset() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        if ( isset( $_POST[ 'type' ] ) ) {
            $type = trim( sanitize_text_field( $_POST[ 'type' ] ) );
            $key  = isset( $_POST[ 'key' ] ) ? trim( sanitize_text_field( $_POST[ 'key' ] ) ) : '';

            $settings = Settings::get_instance();

            switch ( $type ) {
                case 'settings':
                    /**
                     * Reset blocks Settings options
                     */
                    $updated = $settings->reset_eb_settings( $key );
                    wp_send_json_success( $updated );
                    break;

                case 'enable_disable':
                    /**
                     * Reset Enable/disable blocks options
                     */

                    break;
                default:
                    wp_send_json_error( __( 'Something went wrong regarding reset options data.', 'essential-blocks' ) );
            }
        } else {
            wp_send_json_error( __( 'Something went wrong regarding reset options data.', 'essential-blocks' ) );
        }
    }

    /**
     * AJAX Get function for get data from Options Table
     */
    public function get() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        if ( isset( $_POST[ 'key' ] ) ) {
            $key = trim( sanitize_text_field( $_POST[ 'key' ] ) );
            if ( str_contains( $key, 'eb_' ) ) {
                $settings = Settings::get_instance();
                $data     = $settings->get( $key );
                if ( 'eb_write_with_ai' === strtolower( $key ) ) {
                    $data = Settings::mask_ai_api_key( $data ); // Never send the full key to the browser.
                }

                if ( $data ) {
                    wp_send_json_success( wp_unslash( $data ) );
                } else {
                    wp_send_json_error( __( 'Invalid Key', 'essential-blocks' ) );
                }
            } else {
                wp_send_json_error( __( 'Invalid Key', 'essential-blocks' ) );
            }
        } else {
            wp_send_json_error( __( 'Something went wrong regarding getting options data.', 'essential-blocks' ) );
        }
    }

    /**
     * AJAX Get function for set hide pattern library in editor
     */
    public function hide_pattern_library() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        // Site-wide setting: only administrators may change it.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        $save = update_option( ESSENTIAL_BLOCKS_HIDE_PATTERN_LIBRARY, true );
        if ( $save ) {
            wp_send_json_success( __( 'Settings Updated Successfully', 'essential-blocks' ) );
        } else {
            wp_send_json_error( __( 'Couldn\'t Save Settings Data', 'essential-blocks' ) );
        }
    }

    /**
     * AJAX Get Templately Templates
     */
    public function templates() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }

        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized!', 'essential-blocks' ) );
        }

        $headers = array(
            'Content-Type' => 'application/json'
        );
        $query = '{
			packs(plan_type: 0, per_page: 8){
			  data{
				id
				name
				thumbnail,
				price,
                slug,
                rating
                downloads
			  }
			}
		  }';
        $response = wp_remote_post(
            'https://app.templately.com/api/plugin',
            array(
                'timeout' => 30,
                'headers' => $headers,
                'body' => wp_json_encode(
                    array(
                        'query' => $query
                    )
                )
            )
        );
        if ( $response ) {
            wp_send_json_success( $response );
        } else {
            wp_send_json_error( __( 'Something went wrong regarding getting data.', 'essential-blocks' ) );
        }
    }

    /**
     * AJAX Get Templately Templates
     */
    public function template_count() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized!', 'essential-blocks' ) );
        }

        $headers = array(
            'Content-Type' => 'application/json'
        );
        $query = '{
			getCounts {
                key
                value
            }
		  }';
        $response = wp_remote_post(
            'https://app.templately.com/api/plugin',
            array(
                'timeout' => 30,
                'headers' => $headers,
                'body' => wp_json_encode(
                    array(
                        'query' => $query
                    )
                )
            )
        );
        if ( $response ) {
            wp_send_json_success( $response );
        } else {
            wp_send_json_error( __( 'Something went wrong regarding getting data.', 'essential-blocks' ) );
        }
    }

    /**
     * show menu notice
     *
     * @return boolean
     */
    public function menu_notice_should_show() {
        return ( get_option( 'eb_admin_menu_notice' ) < EB_ADMIN_MENU_FLAG && get_option( 'eb_admin_promotion' ) < EB_PROMOTION_FLAG );
    }

    public function eb_admin_inline_css() {
        // On the EB dashboard only Essential Blocks' own notices are shown, in
        // its notice region; other plugins' notices are hidden by the dashboard
        // styles (src/admin/dashboard/scss/_shell.scss, shell/NoticeRegion.js).
        if ( $this->menu_notice_should_show() ) {
            $custom_css = "
                #toplevel_page_essential-blocks .wp-submenu .wp-first-item .eb-menu-notice {
                    display: none !important;
                }
                #toplevel_page_essential-blocks > a ,
                #toplevel_page_essential-blocks > a:hover {
                    color:#f0f0f1 !important;
                    background: #5E2EFF !important;
                }
				#toplevel_page_essential-blocks .eb-menu-notice {
                    display:block !important;
                }";
            wp_add_inline_style( 'admin-bar', $custom_css );
        }
    }

    public function eb_admin_promotion() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        $update_promotion = update_option( 'eb_admin_promotion', EB_PROMOTION_FLAG );
        if ( $update_promotion ) {
            wp_send_json_success( array( 'success' => true ) );
        } else {
            wp_send_json_error( __( 'Something went wrong regarding getting data.', 'essential-blocks' ) );
        }
    }

    //eb_write_with_ai
    public function eb_write_with_ai() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        if ( isset( $_POST[ 'prompt' ] ) ) {
            $prompt = sanitize_textarea_field( $_POST[ 'prompt' ] );

            $content_for = isset( $_POST[ 'content_for' ] ) ? $_POST[ 'content_for' ] : 'writePageContent';

            $overwrite = false;
            if ( isset( $_POST[ 'overwrite' ] ) ) {
                $overwrite = rest_sanitize_boolean( $_POST[ 'overwrite' ] );
            }

            // Include the OpenAI class
            require_once ESSENTIAL_BLOCKS_DIR_PATH . 'includes/Admin/OpenAI.php';

            // Initialize the OpenAI class
            $openai = new OpenAI();

            // Generate content using OpenAI with the complete prompt
            $response = $openai->generate_content( $prompt, $content_for );

            if ( $response[ 'success' ] ) {
                wp_send_json_success( array(
                    'content' => $response[ 'content' ],
                    'usage' => $response[ 'usage' ],
                    'overwrite' => $overwrite
                ) );
            } else {
                wp_send_json_error( array(
                    'message' => $response[ 'message' ],
                    'response' => isset( $response[ 'response' ] ) ? $response[ 'response' ] : null
                ) );
            }
        } else {
            wp_send_json_error( __( 'Prompt is required', 'essential-blocks' ) );
        }
    }

    //eb_generate_image_with_ai
    public function eb_generate_image_with_ai() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( __( 'You do not have permission to upload files!', 'essential-blocks' ) );
        }

        if ( isset( $_POST[ 'prompt' ] ) ) {
            $prompt             = sanitize_textarea_field( $_POST[ 'prompt' ] );
            $model              = isset( $_POST[ 'model' ] ) ? sanitize_text_field( $_POST[ 'model' ] ) : 'dall-e-3';
            $size               = isset( $_POST[ 'size' ] ) ? sanitize_text_field( $_POST[ 'size' ] ) : '1024x1024';
            $quality            = isset( $_POST[ 'quality' ] ) ? sanitize_text_field( $_POST[ 'quality' ] ) : 'standard';
            $style              = isset( $_POST[ 'style' ] ) ? sanitize_text_field( $_POST[ 'style' ] ) : 'vivid';
            $background         = isset( $_POST[ 'background' ] ) ? sanitize_textarea_field( $_POST[ 'background' ] ) : '';
            $output_format      = isset( $_POST[ 'output_format' ] ) ? sanitize_text_field( $_POST[ 'output_format' ] ) : 'png';
            $output_compression = isset( $_POST[ 'output_compression' ] ) ? sanitize_text_field( $_POST[ 'output_compression' ] ) : 'standard';
            $image_count        = isset( $_POST[ 'image_count' ] ) ? intval( $_POST[ 'image_count' ] ) : 4; // New parameter for number of images

            // Include the OpenAI class
            require_once ESSENTIAL_BLOCKS_DIR_PATH . 'includes/Admin/OpenAI.php';

            // Initialize the OpenAI class
            $openai = new OpenAI();

            // Generate image using OpenAI
            $response = $openai->generate_image( $prompt, $model, $size, $quality, $style, 'writePageContent', $background, $output_format, $output_compression, $image_count );

            if ( $response[ 'success' ] ) {
                wp_send_json_success( array(
                    'images' => $response[ 'images' ],
                    'usage' => isset( $response[ 'usage' ] ) ? $response[ 'usage' ] : null
                ) );
            } else {
                wp_send_json_error( array(
                    'message' => $response[ 'message' ],
                    'response' => isset( $response[ 'response' ] ) ? $response[ 'response' ] : null
                ) );
            }
        } else {
            wp_send_json_error( __( 'Prompt is required', 'essential-blocks' ) );
        }
    }

    //eb_save_ai_generated_image
    public function eb_save_ai_generated_image() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( __( 'You are not authorized to upload files!', 'essential-blocks' ) );
        }

        // Check if we have either image_url or image_b64 along with prompt
        if ( ( isset( $_POST[ 'image_url' ] ) || isset( $_POST[ 'image_b64' ] ) ) && isset( $_POST[ 'prompt' ] ) ) {
            $image_url   = isset( $_POST[ 'image_url' ] ) ? esc_url_raw( $_POST[ 'image_url' ] ) : null;
            $image_b64   = isset( $_POST[ 'image_b64' ] ) ? sanitize_text_field( $_POST[ 'image_b64' ] ) : null;
            $prompt      = sanitize_textarea_field( $_POST[ 'prompt' ] );
            $title       = isset( $_POST[ 'title' ] ) ? sanitize_text_field( $_POST[ 'title' ] ) : $prompt;
            $alt_tag     = isset( $_POST[ 'alt_tag' ] ) ? sanitize_text_field( $_POST[ 'alt_tag' ] ) : $prompt;
            $caption     = isset( $_POST[ 'caption' ] ) ? sanitize_text_field( $_POST[ 'caption' ] ) : '';
            $description = isset( $_POST[ 'description' ] ) ? sanitize_text_field( $_POST[ 'description' ] ) : '';

            $image_body = '';

            // Handle URL format
            if ( $image_url ) {
                // Download the image from validated URL
                $image_data = wp_safe_remote_get( $image_url, array(
                    'timeout' => 30,
                    'redirection' => 3,
                    'user-agent' => 'Essential Blocks/' . ESSENTIAL_BLOCKS_VERSION,
                    'headers' => array(
                        'Accept' => 'image/*'
                    )
                ) );

                if ( is_wp_error( $image_data ) ) {
                    wp_send_json_error( array(
                        'message' => __( 'Failed to download image from URL.', 'essential-blocks' )
                    ) );
                    return;
                }

                // Validate response
                $response_code = wp_remote_retrieve_response_code( $image_data );
                if ( 200 !== $response_code ) {
                    wp_send_json_error( array(
                        'message' => __( 'Invalid response from image URL.', 'essential-blocks' )
                    ) );
                    return;
                }

                $image_body = wp_remote_retrieve_body( $image_data );
            }
            // Handle base64 format
            elseif ( $image_b64 ) {
                // Decode base64 image data
                $image_body = base64_decode( $image_b64 );

                if ( false === $image_body ) {
                    wp_send_json_error( array(
                        'message' => __( 'Failed to decode base64 image data.', 'essential-blocks' )
                    ) );
                    return;
                }
            }

            if ( empty( $image_body ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Image data is empty.', 'essential-blocks' )
                ) );
                return;
            }

            // Security: Validate image content and size
            if ( ! ImageValidator::is_valid( $image_body ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Invalid image content provided.', 'essential-blocks' )
                ) );
                return;
            }

            // Detect image format and set appropriate extension and MIME type
            $image_info = getimagesizefromstring( $image_body );
            if ( ! $image_info ) {
                wp_send_json_error( array(
                    'message' => __( 'Unable to determine image format.', 'essential-blocks' )
                ) );
                return;
            }

            $mime_type = $image_info[ 'mime' ];

            // Security: Only allow specific image MIME types
            $allowed_mime_types = array(
                'image/jpeg',
                'image/png',
                'image/webp',
                'image/gif'
            );

            if ( ! in_array( $mime_type, $allowed_mime_types, true ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Unsupported image format.', 'essential-blocks' )
                ) );
                return;
            }

            // Determine file extension based on MIME type
            $extension = 'png'; // default
            switch ( $mime_type ) {
                case 'image/jpeg':
                    $extension = 'jpg';
                    break;
                case 'image/png':
                    $extension = 'png';
                    break;
                case 'image/webp':
                    $extension = 'webp';
                    break;
                case 'image/gif':
                    $extension = 'gif';
                    break;
            }

            // Generate filename with proper extension
            $filename = 'ai-generated-' . sanitize_title( substr( $title ?: $prompt, 0, 50 ) ) . '-' . time() . '.' . $extension;

            // Upload to WordPress media library
            $upload = wp_upload_bits( $filename, null, $image_body );

            if ( $upload[ 'error' ] ) {
                wp_send_json_error( array(
                    'message' => $upload[ 'error' ]
                ) );
                return;
            }

            // Create attachment
            $attachment = array(
                'post_mime_type' => $mime_type,
                'post_title' => $title,
                'post_content' => $description,
                'post_excerpt' => $caption,
                'post_status' => 'inherit'
            );

            $attachment_id = wp_insert_attachment( $attachment, $upload[ 'file' ] );

            if ( is_wp_error( $attachment_id ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Failed to create attachment.', 'essential-blocks' )
                ) );
                return;
            }

            // Generate attachment metadata
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attachment_data = wp_generate_attachment_metadata( $attachment_id, $upload[ 'file' ] );
            wp_update_attachment_metadata( $attachment_id, $attachment_data );

            // Set alt text
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_tag );

            // Get attachment URL
            $attachment_url = wp_get_attachment_url( $attachment_id );

            wp_send_json_success( array(
                'attachment_id' => $attachment_id,
                'url' => $attachment_url,
                'alt' => $alt_tag,
                'title' => $title,
                'caption' => $caption,
                'description' => $description
            ) );
        } else {
            wp_send_json_error( __( 'Image data (URL or base64) and prompt are required', 'essential-blocks' ) );
        }
    }

    /**
     * update menu notice flag
     */
    public function eb_show_admin_menu_notice() {
        $get_option = get_option( 'eb_admin_menu_notice' );
        if ( get_option( 'eb_admin_menu_notice' ) < EB_ADMIN_MENU_FLAG ) {
            update_option( 'eb_admin_menu_notice', EB_ADMIN_MENU_FLAG, false );
        }
    }

    public function remove_admin_notice() {
        $current_screen = get_current_screen();
        if ( 'toplevel_page_essential-blocks' == $current_screen->id ) {
            // Added admin notice which is basically uses for display new promotion message
            if ( get_option( 'eb_admin_promotion' ) < EB_PROMOTION_FLAG ) {
                add_action( 'admin_notices', array( $this, 'promotion_message_on_admin_screen' ), 1 );
            }
        }
    }

    public function eb_save_quick_toolbar_blocks() {
        if ( ! isset( $_POST[ 'admin_nonce' ] ) || ! wp_verify_nonce( sanitize_key( $_POST[ 'admin_nonce' ] ), 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized to save this!', 'essential-blocks' ) );
        }

        if ( isset( $_POST[ 'value' ] ) ) {
            $value = isset( $_POST[ 'value' ] ) ? json_decode( stripslashes( $_POST[ 'value' ] ), true ) : '';

            $settings = Settings::get_instance();
            $updated  = $settings->save( 'eb_quick_toolbar_allowed_blocks', $value );
            wp_send_json_success( $updated );
        } else {
            wp_send_json_error( __( 'Something went wrong regarding saving options data.', 'essential-blocks' ) );
        }
    }

    /**
     * Show promotion message
     *
     * @return void
     */
    public function promotion_message_on_admin_screen() {
        $custom_cursor_url = esc_url( ESSENTIAL_BLOCKS_SITE_URL . 'demo/custom-cursor/' );

        $message_template = __(
            "<p><i>📣</i> <strong>Essential Blocks 6.5.0</strong> and <strong>Essential Blocks PRO 3.3.0</strong> have been released. The latest update introduces the new PRO feature, <strong><a target='_blank' href='%1\$s'>Custom Cursor</a></strong>, to help you design eye-catching, interactive effects on your website.</p>",
            "essential-blocks"
        );

        $message = sprintf( $message_template, $custom_cursor_url );

        // The close control is a real button placed after the message
        // (DOM order = visual order).
        ?>
        <div id="eb-admin-promotion-message" class="eb-admin-promotion-message">
            <?php echo wp_kses_post( $message ); ?>
            <button type="button" class="e-notice__dismiss eb-admin-promotion-close" aria-label="<?php esc_attr_e( 'Dismiss', 'essential-blocks' ); ?>">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>
        <?php
    }

    public function eb_whats_new_notice() {
        if ( wp_doing_ajax() ) {
            return;
        }

        if ( $this->is_whats_new_pending() ) {
            delete_transient( 'essential_block_whats_new_notice' );

            // The Black Friday offer shows once per page. Where its notice
            // is printed, the popup would repeat it and cover the notice
            // buttons, so it is skipped there.
            $bf_offer = $this->is_bf_campaign2026_offer_for_user();
            if ( $bf_offer && $this->is_bf_campaign2026_notice_printed() ) {
                return;
            }

            $view_path = ESSENTIAL_BLOCKS_DIR_PATH . 'includes/Admin/whats-new-notice.php';

            // While Black Friday runs, the popup carries the offer instead,
            // for the same admins the Black Friday pointer is meant for.
            $eb_whats_new = array();
            if ( $bf_offer ) {
                $eb_whats_new = array(
                    'title'       => esc_html__( 'Black Friday for Gutenberg Lovers', 'essential-blocks' ),
                    'description' => esc_html__( 'Up to 40% off Essential Blocks Pro. Unlock advanced 70+ Gutenberg blocks and AI writing to build without limits.', 'essential-blocks' ),
                    'button'      => esc_html__( 'Unlock Offer', 'essential-blocks' ),
                    'url'         => esc_url( 'https://essential-blocks.com/bfcm-wp-admin-pointer' )
                );
            }

            if ( file_exists( $view_path ) ) {
                include $view_path;
            }
        }
    }

    /**
     * Register pointer notices for Essential Blocks
     *
     * @return void
     */
    public function register_pointer_notices() {
        // Example: Welcome pointer for new users (hidden when pro is active)
        PointerNotices::register( 'ebbf2026_deal', array(
            'target' => '#toplevel_page_essential-blocks',
            'content' => '<h3>' . __( 'Black Friday for Gutenberg Lovers', 'essential-blocks' ) . '</h3>' .
            '<p>' . __( 'Up to 40% off Essential Blocks Pro. Unlock advanced 70+ Gutenberg blocks and AI writing to build without limits.', 'essential-blocks' ) . '</p>',
            'edge' => 'left',
            'align' => 'center',
            'buttonText' => __( 'Unlock Offer', 'essential-blocks' ),
            'buttonLink' => 'https://essential-blocks.com/bfcm-wp-admin-pointer',
            'screen' => array( 'index.php', 'toplevel_page_essential-blocks', 'plugins.php' ),
            'capability' => 'activate_plugins',
            'hide_when_pro_active' => true,
            'priority' => 3, // Essential Blocks priority
            'expires' => '2026-12-14 23:59:59',
            'display_if' => array( $this, 'show_bf_campaign2026_pointer' )
        ) );
    }

    /**
     * The Black Friday pointer is shown only where the Black Friday notice
     * is not printed, and never once that notice is declined.
     *
     * @return bool
     */
    public function show_bf_campaign2026_pointer() {
        if ( $this->is_bf_campaign2026_declined() ) {
            return false;
        }

        $notice = $this->get_bf_campaign2026_notice();

        if ( $notice && $this->is_notice_printed( $notice ) ) {
            return false;
        }

        // The what's-new popup carries the same offer on this load and
        // sits at the same menu item: show only one of them.
        return ! $this->is_whats_new_pending();
    }

    /**
     * Whether the once-after-update what's-new popup is queued.
     *
     * @return bool
     */
    private function is_whats_new_pending() {
        // Without a persistent object cache the stored `true` comes back as "1".
        return ! wp_doing_ajax() && (bool) get_transient( 'essential_block_whats_new_notice' );
    }

    /**
     * Whether the current admin is a Black Friday target: campaign running,
     * Pro inactive, notice not declined.
     *
     * @return bool
     */
    private function is_bf_campaign2026_offer_for_user() {
        return self::bf_campaign2026_running() && ! ESSENTIAL_BLOCKS_IS_PRO_ACTIVE && ! $this->is_bf_campaign2026_declined();
    }

    /**
     * Whether the Black Friday notice is printed on the current screen.
     *
     * @return bool
     */
    private function is_bf_campaign2026_notice_printed() {
        $notice = $this->get_bf_campaign2026_notice();

        return $notice ? $this->is_notice_printed( $notice ) : false;
    }

    /**
     * Whether the current admin declined the Black Friday notice.
     *
     * @return bool
     */
    private function is_bf_campaign2026_declined() {
        if ( self::is_bf_campaign2026_pointer_closed() ) {
            return true;
        }

        $notice = $this->get_bf_campaign2026_notice();

        return $notice ? $notice->dismiss->is_dismissed() : false;
    }

    /**
     * Whether the current admin closed the Black Friday pointer.
     * Same user meta PointerNotices writes on close.
     *
     * @return bool
     */
    private static function is_bf_campaign2026_pointer_closed() {
        return (bool) get_user_meta( get_current_user_id(), '_eb_pointer_ebbf2026_deal_dismissed', true );
    }

    /**
     * @return \PriyoMukul\WPNotice\Notice|null
     */
    private function get_bf_campaign2026_notice() {
        // Read the list first: Notices exposes it through __get only.
        $notices = $this->notices_app ? $this->notices_app->notices : array();

        return isset( $notices['bf_campaign2026'] ) ? $notices['bf_campaign2026'] : null;
    }

    /**
     * Whether the notice system prints this notice on the current screen.
     * Mirrors CacheBank::notices(): one plugin's notices win, and a
     * shared priority transient pauses all of them. notices() runs on
     * both init and admin_init, so the winning account can be an earlier
     * instance of ours: compare ids, not objects.
     *
     * @param \PriyoMukul\WPNotice\Notice $notice
     * @return bool
     */
    private function is_notice_printed( $notice ) {
        if ( ! $notice->show() || get_transient( 'wpnotice_priority_time_expired' ) ) {
            return false;
        }

        $bank = CacheBank::get_instance();
        $winner = method_exists( $bank, 'get' ) ? $bank->get() : false;

        return $winner && $winner->id === $this->notices_app->id;
    }
}
