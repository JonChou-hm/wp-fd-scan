<?php
/**
 * LoyaltyX Setup Wizard Integration
 */

namespace DDWCPointsAndRewards\Includes\Admin;

defined( 'ABSPATH' ) || exit();

use DevDiggers\Framework\Includes\DDFW_Form_Field;
use DevDiggers\Framework\Includes\DDFW_Setup_Wizard;

/**
 * DDWCPR_Setup_Wizard class
 */
class DDWCPR_Setup_Wizard {

    /**
     * Constructor
     */
    public function __construct() {
        $slug = 'loyaltyx-points-and-rewards-for-woocommerce';
        if ( ! get_option( 'ddfw_setup_wizard_completed_' . $slug ) ) {
            // Check if plugin is already configured by checking for existing options.
            if ( get_option( '_ddwcpr_enabled' ) ) {
                update_option( 'ddfw_setup_wizard_completed_' . $slug, true );
            }
        }
        new DDFW_Setup_Wizard( $this->get_wizard_config() );
    }

    /**
     * Get the wizard configuration
     *
     * @return array
     */
    public function get_wizard_config() {
        return [
            'plugin_slug'    => 'loyaltyx-points-and-rewards-for-woocommerce',
            'plugin_file'    => 'loyaltyx-points-and-rewards-for-woocommerce/functions.php',
            'dashboard_page' => 'ddwcpr-dashboard',
            'redirect_url'   => admin_url( 'admin.php?page=ddwcpr-dashboard' ),
            'brand'        => [
                'name' => esc_html__( 'LoyaltyX', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                'description' => esc_html__( "Welcome to LoyaltyX - Points and Rewards for WooCommerce! We're excited to have you on board. Please follow the steps below to configure the plugin and start rewarding your customers.", 'loyaltyx-points-and-rewards-for-woocommerce' ),
                'logo' => '<svg width="32" height="32" viewBox="0 0 30 30" fill="none" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="15" cy="15" r="14" fill="var(--ddfw-tab-background-color)"/>
                    <rect x="7" y="12" width="16" height="11" rx="2" fill="var(--ddfw-tab-background-color)" stroke="var(--ddfw-primary-color)" stroke-width="1.5"/>
                    <rect x="7" y="9" width="16" height="4" rx="1" fill="var(--ddfw-tab-background-color)" stroke="var(--ddfw-primary-color)" stroke-width="1"/>
                    <rect x="14" y="9" width="2" height="14" fill="var(--ddfw-primary-color)"/>
                    <path d="M12 9C10 7 10 6 11 5C12 4 13.5 5 15 7C16.5 5 18 4 19 5C20 6 20 7 18 9H12Z" fill="var(--ddfw-primary-color)"/>
                    <path d="M22 8.8L22.8 10.5L24.5 10.7L23.1 11.9L23.5 13.6L22 12.8L20.5 13.6L20.9 11.9L19.5 10.7L21.2 10.5L22 8.8Z" fill="#ffffff" stroke="var(--ddfw-primary-color)" stroke-width="2"/>
                </svg>',
            ],
            'steps'        => [
                'welcome'   => [
                    'label'         => esc_html__( 'Welcome', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'view_callback' => [ $this, 'welcome_view' ],
                ],
                'general'   => [
                    'label'         => esc_html__( 'General Settings', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'title'         => esc_html__( 'Basic Configuration', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'description'   => esc_html__( 'Start by enabling the points program and defining your points branding.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'view_callback' => [ $this, 'general_settings_view' ],
                    'save_callback' => [ $this, 'general_settings_save' ],
                ],
                'rules'   => [
                    'label'         => esc_html__( 'Points Rules', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'view_callback' => [ $this, 'rules_settings_view' ],
                    'save_callback' => [ $this, 'rules_settings_save' ],
                ],
                'ready'     => [
                    'label'             => esc_html__( 'Ready!', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'ready_title'       => esc_html__( 'Congratulations! Your loyalty program is ready.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                    'ready_description' => esc_html__( 'You can always adjust these settings and configure more advanced rules from the plugin dashboard.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                ],
            ],
        ];
    }

    /**
     * Welcome view
     * 
     * @return void
     */
    public function welcome_view() {
        ?>
        <div class="ddfw-setup-wizard-ready ddfw-setup-wizard-onboarding">
            <div class="ddfw-success-icon-wrap">
                <svg class="ddfw-success-svg" width="100" height="100" viewBox="0 0 30 30" fill="none" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="15" cy="15" r="14" fill="var(--ddfw-tab-background-color)"/>
                    <rect x="7" y="12" width="16" height="11" rx="2" fill="var(--ddfw-tab-background-color)" stroke="var(--ddfw-primary-color)" stroke-width="1.5"/>
                    <rect x="7" y="9" width="16" height="4" rx="1" fill="var(--ddfw-tab-background-color)" stroke="var(--ddfw-primary-color)" stroke-width="1"/>
                    <rect x="14" y="9" width="2" height="14" fill="var(--ddfw-primary-color)"/>
                    <path d="M12 9C10 7 10 6 11 5C12 4 13.5 5 15 7C16.5 5 18 4 19 5C20 6 20 7 18 9H12Z" fill="var(--ddfw-primary-color)"/>
                    <path d="M22 8.8L22.8 10.5L24.5 10.7L23.1 11.9L23.5 13.6L22 12.8L20.5 13.6L20.9 11.9L19.5 10.7L21.2 10.5L22 8.8Z" fill="#ffffff" stroke="var(--ddfw-primary-color)" stroke-width="2"/>
                </svg>
            </div>
            <h2 class="ddfw-setup-wizard-ready-title"><?php esc_html_e( 'Welcome to LoyaltyX!', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h2>
            <p class="ddfw-setup-wizard-ready-desc">
                <?php esc_html_e( 'We\'re excited to have you on board. Let\'s quickly set up your loyalty program so you can start rewarding your customers and growing your sales.', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?>
            </p>
        </div>
        <?php
    }

    /**
     * General settings view
     * 
     * @return void
     */
    public function general_settings_view() {
        ?>
        <div class="ddfw-fields-section">
            <table class="form-table">
                <tbody>
                    <?php
                    $fields = [
                        [
                            'type'           => 'checkbox',
                            'label'          => esc_html__( 'Enable/Disable', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'checkbox_label' => esc_html__( 'Enable WooCommerce Points and Rewards', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'description'    => esc_html__( 'This allows the module functionality to be used on the frontend.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'id'             => 'ddwcpr-enabled',
                            'name'           => '_ddwcpr_enabled',
                            'value'          => get_option( '_ddwcpr_enabled', 'yes' ),
                        ],
                        [
                            'type'        => 'text',
                            'label'       => esc_html__( 'Singular Label', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'description' => esc_html__( 'Singular label for points (e.g., Point, Coin).', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'id'          => 'ddwcpr-points-singlular-label',
                            'name'        => '_ddwcpr_points_singlular_label',
                            'value'       => get_option( '_ddwcpr_points_singlular_label', 'Point' ),
                        ],
                        [
                            'type'        => 'text',
                            'label'       => esc_html__( 'Plural Label', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'description' => esc_html__( 'Plural label for points (e.g., Points, Coins).', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'id'          => 'ddwcpr-points-plural-label',
                            'name'        => '_ddwcpr_points_plural_label',
                            'value'       => get_option( '_ddwcpr_points_plural_label', 'Points' ),
                        ],
                    ];

                    foreach ( $fields as $field ) {
                        DDFW_Form_Field::display_form_field( $field );
                    }
                    ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Rules settings view
     * 
     * @return void
     */
    public function rules_settings_view() {
        ?>
        <div class="ddfw-fields-section">
            <div class="ddfw-fields-section-header">
                <h3><?php esc_html_e( 'Earning Rules', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h3>
                <p><?php esc_html_e( 'Define how customers will earn points in your store.', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></p>
            </div>
            <table class="form-table">
                <tbody>
                    <?php
                    $earning_fields = [
                        [
                            'type'          => 'two_input_columns',
                            'label'         => esc_html__( 'Earn Points', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'description'   => sprintf( esc_html__( 'You can override this by creating %sadvanced rules%s.', 'loyaltyx-points-and-rewards-for-woocommerce' ), '<a href="' . admin_url( 'admin.php?page=ddwcpr-dashboard&menu=points-rules' ) . '" target="_blank">', '</a>' ),
                            'after_field_text' => '<p class="description"><i>' . esc_html__( 'Set a global default value for points earned per currency unit spent.', 'loyaltyx-points-and-rewards-for-woocommerce' ) . '</i></p>',
                            'columns'       => [
                                [
                                    'prefix'      => esc_html__( 'For each', 'loyaltyx-points-and-rewards-for-woocommerce' ) . '&nbsp;',
                                    'type'        => 'number',
                                    'id'          => 'ddwcpr-points-earning-per-amount',
                                    'name'        => '_ddwcpr_points_earning_per_amount',
                                    'value'       => get_option( '_ddwcpr_points_earning_per_amount', 10 ),
                                    'min'         => 0,
                                    'suffix'      => '&nbsp;' . get_woocommerce_currency_symbol() . '(' . get_woocommerce_currency() . ')' . '&nbsp;',
                                    'wrapper'     => 'span',
                                ],
                                [
                                    'type'        => 'number',
                                    'id'          => 'ddwcpr-points-earning-value',
                                    'name'        => '_ddwcpr_points_earning_value',
                                    'value'       => get_option( '_ddwcpr_points_earning_value', 1 ),
                                    'min'         => 0,
                                    'suffix'      => '&nbsp;' . esc_html__( 'Points', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                                    'wrapper'     => 'span',
                                ],
                            ],
                        ],
                    ];

                    foreach ( $earning_fields as $field ) {
                        DDFW_Form_Field::display_form_field( $field );
                    }
                    ?>
                </tbody>
            </table>
        </div>

        <div class="ddfw-fields-section ddwcpr-setup-wizard-rules-section">
            <div class="ddfw-fields-section-header">
                <h3><?php esc_html_e( 'Redemption Rules', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></h3>
                <p><?php esc_html_e( 'Set the value of points when customers redeem them for discounts.', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></p>
            </div>
            <table class="form-table">
                <tbody>
                    <?php
                    $redeeming_fields = [
                        [
                            'type'          => 'two_input_columns',
                            'label'         => esc_html__( 'Redeem Points', 'loyaltyx-points-and-rewards-for-woocommerce' ),
                            'description'   => sprintf( esc_html__( 'You can override this by creating %sadvanced rules%s.', 'loyaltyx-points-and-rewards-for-woocommerce' ), '<a href="' . admin_url( 'admin.php?page=ddwcpr-dashboard&menu=points-rules&tab=points-redeeming' ) . '" target="_blank">', '</a>' ),
                            'after_field_text' => '<p class="description"><i>' . esc_html__( 'Set the base rate of points when customers choose to redeem them at checkout.', 'loyaltyx-points-and-rewards-for-woocommerce' ) . '</i></p>',
                            'columns'       => [
                                [
                                    'prefix'      => esc_html__( 'For each', 'loyaltyx-points-and-rewards-for-woocommerce' ) . '&nbsp;',
                                    'type'        => 'number',
                                    'id'          => 'ddwcpr-points-redeeming-value',
                                    'name'        => '_ddwcpr_points_redeeming_value',
                                    'value'       => get_option( '_ddwcpr_points_redeeming_value', 100 ),
                                    'min'         => 0,
                                    'suffix'      => '&nbsp;' . esc_html__( 'Points', 'loyaltyx-points-and-rewards-for-woocommerce' ) . '&nbsp;=&nbsp;',
                                    'wrapper'     => 'span',
                                ],
                                [
                                    'type'        => 'number',
                                    'id'          => 'ddwcpr-points-redeeming-amount',
                                    'name'        => '_ddwcpr_points_redeeming_amount',
                                    'value'       => get_option( '_ddwcpr_points_redeeming_amount', 1 ),
                                    'min'         => 0,
                                    'suffix'      => '&nbsp;' . get_woocommerce_currency_symbol() . '(' . get_woocommerce_currency() . ')',
                                    'wrapper'     => 'span',
                                ],
                            ],
                        ],
                    ];

                    foreach ( $redeeming_fields as $field ) {
                        DDFW_Form_Field::display_form_field( $field );
                    }
                    ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Save settings handlers
     * 
     * @param array $form_data Form data array.
     * @return bool True if save successful, false otherwise.
     */
    public function general_settings_save( $form_data ) { return $this->save_fields( $form_data ); }

    /**
     * Save rules settings
     * 
     * @param array $form_data Form data array.
     * @return bool True if save successful, false otherwise.
     */
    public function rules_settings_save( $form_data ) { return $this->save_fields( $form_data ); }

    /**
     * Generic save helper
     * 
     * @param array $form_data Form data array.
     * @return bool True if save successful, false otherwise.
     */
    private function save_fields( $form_data ) {
        // The JS now explicitly sends unchecked checkboxes with empty values,
        // so we can simply save all submitted fields directly.
        foreach ( $form_data as $field ) {
            if ( strpos( $field['name'], '_ddwcpr_' ) === 0 ) {
                update_option( $field['name'], sanitize_text_field( $field['value'] ) );
            }
        }

        return true;
    }
}
