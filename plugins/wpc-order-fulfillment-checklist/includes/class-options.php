<?php
defined( 'ABSPATH' ) || exit;

class Wpcfc_Options {
    protected static $instance = null;
    protected static $default_steps = [];
    public static $page_hook = '';

    public static function get_instance() {
        if ( ! self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    function __construct() {
        add_action( 'init', [ $this, 'init' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_menu', [ $this, 'admin_menu' ] );
    }

    function init() {
        // Default checklist steps — translatable labels
        self::$default_steps = apply_filters( 'wpcfc_default_steps', [
                [
                        'id'    => 'verify_stock',
                        'label' => esc_html__( 'Verify stock availability', 'wpc-order-fulfillment-checklist' ),
                ],
                [
                        'id'    => 'print_slip',
                        'label' => esc_html__( 'Print packing slip', 'wpc-order-fulfillment-checklist' ),
                ],
                [
                        'id'    => 'pack_items',
                        'label' => esc_html__( 'Pack items', 'wpc-order-fulfillment-checklist' ),
                ],
                [
                        'id'    => 'contact_shipper',
                        'label' => esc_html__( 'Contact shipper', 'wpc-order-fulfillment-checklist' ),
                ],
                [
                        'id'    => 'hand_off',
                        'label' => esc_html__( 'Hand off to shipper', 'wpc-order-fulfillment-checklist' ),
                ],
                [
                        'id'    => 'tracking_code',
                        'label' => esc_html__( 'Enter tracking code', 'wpc-order-fulfillment-checklist' ),
                ],
        ] );
    }

    function register_settings() {
        register_setting( 'wpcfc_settings', 'wpcfc_settings', [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );
    }

    function admin_menu() {
        self::$page_hook = add_submenu_page(
                'wpclever',
                esc_html__( 'WPC Order Fulfillment Checklist', 'wpc-order-fulfillment-checklist' ),
                esc_html__( 'Order Fulfillment Checklist', 'wpc-order-fulfillment-checklist' ),
                'manage_options',
                'wpcfc',
                [ $this, 'admin_menu_content' ]
        );
    }

    function admin_menu_content() {
        $settings     = self::get_settings();
        $steps        = self::get_steps();
        $custom_steps = isset( $settings['steps'] ) && is_array( $settings['steps'] )
                ? $settings['steps']
                : $steps;
        ?>
        <div class="wpclever_settings_page wrap">
            <div class="wpclever_settings_page_header">
                <a class="wpclever_settings_page_header_logo" href="https://wpclever.net/"
                   target="_blank" title="Visit wpclever.net"></a>
                <div class="wpclever_settings_page_header_text">
                    <div class="wpclever_settings_page_title"><?php echo esc_html__( 'WPC Order Fulfillment Checklist', 'wpc-order-fulfillment-checklist' ) . ' ' . esc_html( WPCFC_VERSION ) . ' ' . ( defined( 'WPCFC_PREMIUM' ) ? '<span class="premium" style="display: none">' . esc_html__( 'Premium', 'wpc-order-fulfillment-checklist' ) . '</span>' : '' ); ?></div>
                    <div class="wpclever_settings_page_desc about-text">
                        <p>
                            <?php printf( /* translators: stars */ esc_html__( 'Thank you for using our plugin! If you are satisfied, please reward it a full five-star %s rating.', 'wpc-order-fulfillment-checklist' ), '<span style="color:#ffb900">&#9733;&#9733;&#9733;&#9733;&#9733;</span>' ); ?>
                            <br/>
                            <a href="<?php echo esc_url( WPCFC_REVIEWS ); ?>"
                               target="_blank"><?php esc_html_e( 'Reviews', 'wpc-order-fulfillment-checklist' ); ?></a>
                            |
                            <a href="<?php echo esc_url( WPCFC_CHANGELOG ); ?>"
                               target="_blank"><?php esc_html_e( 'Changelog', 'wpc-order-fulfillment-checklist' ); ?></a>
                            |
                            <a href="<?php echo esc_url( WPCFC_DISCUSSION ); ?>"
                               target="_blank"><?php esc_html_e( 'Discussion', 'wpc-order-fulfillment-checklist' ); ?></a>
                        </p>
                    </div>
                </div>
            </div>
            <h2></h2>
            <?php if ( isset( $_GET['settings-updated'] ) && sanitize_text_field( wp_unslash( $_GET['settings-updated'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e( 'Settings updated.', 'wpc-order-fulfillment-checklist' ); ?></p>
                </div>
            <?php } ?>
            <div class="wpclever_settings_page_nav">
                <h2 class="nav-tab-wrapper">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpcfc' ) ); ?>"
                       class="nav-tab nav-tab-active">
                        <?php esc_html_e( 'Settings', 'wpc-order-fulfillment-checklist' ); ?>
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-kit' ) ); ?>"
                       class="nav-tab">
                        <?php esc_html_e( 'Essential Kit', 'wpc-order-fulfillment-checklist' ); ?>
                    </a>
                </h2>
            </div>
            <div class="wpclever_settings_page_content">
                <form method="post" action="options.php">
                    <?php settings_fields( 'wpcfc_settings' ); ?>
                    <table class="form-table">
                        <!-- General settings -->
                        <tr class="heading">
                            <th colspan="2">
                                <?php esc_html_e( 'General', 'wpc-order-fulfillment-checklist' ); ?>
                            </th>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Sequential mode', 'wpc-order-fulfillment-checklist' ); ?></th>
                            <td>
                                <select name="wpcfc_settings[sequential]">
                                    <option value="no" <?php selected( $settings['sequential'] ?? 'no', 'no' ); ?>><?php esc_html_e( 'No', 'wpc-order-fulfillment-checklist' ); ?></option>
                                    <option value="yes" <?php selected( $settings['sequential'] ?? 'no', 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-order-fulfillment-checklist' ); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e( 'When enabled, checking a step automatically checks all previous steps, and unchecking a step automatically unchecks all following steps.', 'wpc-order-fulfillment-checklist' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Auto-reset on new order', 'wpc-order-fulfillment-checklist' ); ?></th>
                            <td>
                                <select name="wpcfc_settings[auto_reset]">
                                    <option value="no" <?php selected( $settings['auto_reset'] ?? 'no', 'no' ); ?>><?php esc_html_e( 'No', 'wpc-order-fulfillment-checklist' ); ?></option>
                                    <option value="yes" <?php selected( $settings['auto_reset'] ?? 'no', 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-order-fulfillment-checklist' ); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e( 'Reset checklist automatically when order status changes back to Processing.', 'wpc-order-fulfillment-checklist' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Show progress in order list', 'wpc-order-fulfillment-checklist' ); ?></th>
                            <td>
                                <select name="wpcfc_settings[show_in_list]">
                                    <option value="yes" <?php selected( $settings['show_in_list'] ?? 'yes', 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-order-fulfillment-checklist' ); ?></option>
                                    <option value="no" <?php selected( $settings['show_in_list'] ?? 'yes', 'no' ); ?>><?php esc_html_e( 'No', 'wpc-order-fulfillment-checklist' ); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e( 'Show a compact progress bar in the WooCommerce orders list.', 'wpc-order-fulfillment-checklist' ); ?></p>
                            </td>
                        </tr>

                        <!-- Checklist Steps -->
                        <tr class="heading">
                            <th>
                                <?php esc_html_e( 'Checklist Steps', 'wpc-order-fulfillment-checklist' ); ?>
                            </th>
                            <td>
                                <?php esc_html_e( 'Customize the steps that appear in every order\'s fulfillment checklist.', 'wpc-order-fulfillment-checklist' ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Steps', 'wpc-order-fulfillment-checklist' ); ?></th>
                            <td>
                                <div id="wpcfc-steps-wrapper">
                                    <?php foreach ( $custom_steps as $index => $step ) {
                                        $step_id    = sanitize_key( $step['id'] ?? 'step_' . $index );
                                        $step_label = sanitize_text_field( $step['label'] ?? '' );
                                        ?>
                                        <div class="wpcfc-step-row" data-index="<?php echo esc_attr( $index ); ?>">
                                            <span class="dashicons dashicons-menu wpcfc-step-handle"></span>
                                            <input type="hidden"
                                                   name="wpcfc_settings[steps][<?php echo esc_attr( $index ); ?>][id]"
                                                   value="<?php echo esc_attr( $step_id ); ?>"/>
                                            <input type="text"
                                                   name="wpcfc_settings[steps][<?php echo esc_attr( $index ); ?>][label]"
                                                   value="<?php echo esc_attr( $step_label ); ?>"
                                                   placeholder="<?php esc_attr_e( 'Step label...', 'wpc-order-fulfillment-checklist' ); ?>"
                                                   class="regular-text"/>
                                            <button type="button" class="wpcfc-remove-step"
                                                    title="<?php esc_attr_e( 'Remove step', 'wpc-order-fulfillment-checklist' ); ?>">
                                                <span class="dashicons dashicons-no-alt"></span>
                                            </button>
                                        </div>
                                    <?php } ?>
                                </div>
                                <div class="wpcfc-steps-actions">
                                    <button type="button" id="wpcfc-add-step" class="button">
                                        <span class="dashicons dashicons-plus-alt2"></span>
                                        <?php esc_html_e( 'Add Step', 'wpc-order-fulfillment-checklist' ); ?>
                                    </button>
                                    <button type="button" id="wpcfc-reset-steps" class="button">
                                        <span class="dashicons dashicons-image-rotate"></span>
                                        <?php esc_html_e( 'Reset to Default', 'wpc-order-fulfillment-checklist' ); ?>
                                    </button>
                                </div>
                                <p class="description wpcfc-steps-description">
                                    <?php esc_html_e( 'Drag to reorder steps. Each step label will appear as a checkbox in the order checklist.', 'wpc-order-fulfillment-checklist' ); ?>
                                </p>
                            </td>
                        </tr>

                        <!-- Submit -->
                        <tr class="submit">
                            <th colspan="2">
                                <?php submit_button(); ?>
                            </th>
                        </tr>
                    </table>
                </form>
            </div><!-- /.wpclever_settings_page_content -->
            <?php
            // Pass dynamic data (step count + default steps) to settings.js
            wp_add_inline_script(
                'wpcfc-settings',
                'var wpcfc_step_data = ' . wp_json_encode( [
                    'step_index'    => count( $custom_steps ),
                    'default_steps' => $steps,
                ] ) . ';',
                'before'
            );
            ?>
        </div>
        <?php
    }

    public static function get_settings() {
        return (array) get_option( 'wpcfc_settings', [] );
    }

    public static function get_steps() {
        $settings = self::get_settings();

        // Return custom steps if set, otherwise default steps
        if ( ! empty( $settings['steps'] ) && is_array( $settings['steps'] ) ) {
            return $settings['steps'];
        }

        return self::$default_steps;
    }

    public static function sanitize_settings( $input ) {
        $sanitized = [];

        if ( isset( $input['auto_reset'] ) ) {
            $sanitized['auto_reset'] = sanitize_key( $input['auto_reset'] );
        }

        if ( isset( $input['show_in_list'] ) ) {
            $sanitized['show_in_list'] = sanitize_key( $input['show_in_list'] );
        }

        if ( isset( $input['sequential'] ) ) {
            $sanitized['sequential'] = sanitize_key( $input['sequential'] );
        }

        if ( isset( $input['steps'] ) && is_array( $input['steps'] ) ) {
            $sanitized['steps'] = [];

            foreach ( $input['steps'] as $step ) {
                $label = sanitize_text_field( $step['label'] ?? '' );

                if ( ! empty( $label ) ) {
                    $sanitized['steps'][] = [
                            'id'    => sanitize_key( $step['id'] ?? 'step_' . uniqid() ),
                            'label' => $label,
                    ];
                }
            }
        }

        return $sanitized;
    }
}

new Wpcfc_Options();
