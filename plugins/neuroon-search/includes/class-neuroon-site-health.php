<?php
/**
 * WordPress Site Health integration for Neuroon Search.
 *
 * Registers diagnostic checks in Tools > Site Health to surface
 * API connectivity, WooCommerce availability, cron status,
 * conversion failures and product sync health.
 *
 * @package    Neuroon_Search
 * @subpackage Neuroon_Search/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Site_Health {

    /**
     * Register the Site Health filter.
     *
     * Called unconditionally so checks are visible even when
     * WooCommerce is not active (the WooCommerce test itself
     * will flag that).
     */
    public static function init() {
        add_filter('site_status_tests', array(__CLASS__, 'register_tests'));
    }

    /**
     * Register all Neuroon direct tests.
     *
     * @param array $tests Existing Site Health tests.
     * @return array Modified tests array.
     */
    public static function register_tests($tests) {
        $tests['direct']['neuroon_api_connection'] = array(
            'label' => __('Neuroon API Connection', 'neuroon-search'),
            'test'  => array(__CLASS__, 'test_api_connection'),
        );

        $tests['direct']['neuroon_woocommerce_active'] = array(
            'label' => __('WooCommerce Active', 'neuroon-search'),
            'test'  => array(__CLASS__, 'test_woocommerce_active'),
        );

        $tests['direct']['neuroon_wp_cron'] = array(
            'label' => __('WP-Cron Status', 'neuroon-search'),
            'test'  => array(__CLASS__, 'test_wp_cron'),
        );

        $tests['direct']['neuroon_failed_conversions'] = array(
            'label' => __('Neuroon Conversion Failures', 'neuroon-search'),
            'test'  => array(__CLASS__, 'test_failed_conversions'),
        );

        $tests['direct']['neuroon_sync_health'] = array(
            'label' => __('Neuroon Product Sync Health', 'neuroon-search'),
            'test'  => array(__CLASS__, 'test_sync_health'),
        );

        return $tests;
    }

    // ------------------------------------------------------------------
    // Individual tests
    // ------------------------------------------------------------------

    /**
     * Test 1: API connection and shop verification status.
     *
     * @return array Site Health result.
     */
    public static function test_api_connection() {
        $result = array(
            'label'       => __('Neuroon API is reachable and shop is verified', 'neuroon-search'),
            'status'      => 'good',
            'badge'       => array(
                'label' => __('Neuroon Search', 'neuroon-search'),
                'color' => 'blue',
            ),
            'description' => '<p>' . esc_html__('Your store is verified and the Neuroon API responds correctly.', 'neuroon-search') . '</p>',
            'actions'     => '',
            'test'        => 'neuroon_api_connection',
        );

        $verified = get_option('neuroon_verified', false);

        if (!$verified) {
            $result['label']       = __('Neuroon shop is not verified yet', 'neuroon-search');
            $result['status']      = 'recommended';
            $result['badge']['color'] = 'orange';
            $result['description'] = '<p>' . esc_html__('Your store has not been verified with Neuroon. Go to the Neuroon Search settings page to enter your API Key and verify your domain.', 'neuroon-search') . '</p>';
            $result['actions']     = sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url(admin_url('admin.php?page=neuroon-search')),
                esc_html__('Go to Neuroon Settings', 'neuroon-search')
            );
            return $result;
        }

        // Shop is verified -- try to reach the API.
        if (class_exists('Neuroon_Product_Sync_Manager')) {
            $shop_info = Neuroon_Product_Sync_Manager::get_shop_info();

            if (is_wp_error($shop_info)) {
                $result['label']       = __('Neuroon API is unreachable', 'neuroon-search');
                $result['status']      = 'critical';
                $result['badge']['color'] = 'red';
                $result['description'] = '<p>' . esc_html(
                    sprintf(
                        /* translators: %s: API error message returned by Neuroon */
                        __('Your store is verified but the Neuroon API could not be reached: %s', 'neuroon-search'),
                        $shop_info->get_error_message()
                    )
                ) . '</p>';
                $result['actions'] = sprintf(
                    '<p><a href="%s">%s</a></p>',
                    esc_url(admin_url('admin.php?page=neuroon-search')),
                    esc_html__('Check Neuroon Settings', 'neuroon-search')
                );
            }
        }

        return $result;
    }

    /**
     * Test 2: WooCommerce active.
     *
     * @return array Site Health result.
     */
    public static function test_woocommerce_active() {
        $result = array(
            'label'       => __('WooCommerce is active', 'neuroon-search'),
            'status'      => 'good',
            'badge'       => array(
                'label' => __('Neuroon Search', 'neuroon-search'),
                'color' => 'blue',
            ),
            'description' => '<p>' . esc_html__('WooCommerce is active and Neuroon Search can synchronize your products.', 'neuroon-search') . '</p>',
            'actions'     => '',
            'test'        => 'neuroon_woocommerce_active',
        );

        $woo_active = class_exists('Neuroon_Dependency_Checker')
            ? Neuroon_Dependency_Checker::is_woocommerce_active()
            : class_exists('WooCommerce');

        if (!$woo_active) {
            $result['label']       = __('WooCommerce is not active', 'neuroon-search');
            $result['status']      = 'critical';
            $result['badge']['color'] = 'red';
            $result['description'] = '<p>' . esc_html__('WooCommerce is required for Neuroon Search to synchronize and search your products. Please install and activate WooCommerce.', 'neuroon-search') . '</p>';
            $result['actions']     = sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url(admin_url('plugin-install.php?s=woocommerce&tab=search&type=term')),
                esc_html__('Install WooCommerce', 'neuroon-search')
            );
        }

        return $result;
    }

    /**
     * Test 3: WP-Cron enabled.
     *
     * @return array Site Health result.
     */
    public static function test_wp_cron() {
        $result = array(
            'label'       => __('WP-Cron is enabled', 'neuroon-search'),
            'status'      => 'good',
            'badge'       => array(
                'label' => __('Neuroon Search', 'neuroon-search'),
                'color' => 'blue',
            ),
            'description' => '<p>' . esc_html__('WP-Cron is enabled. Neuroon auto-sync, retries and scheduled tasks will work correctly.', 'neuroon-search') . '</p>',
            'actions'     => '',
            'test'        => 'neuroon_wp_cron',
        );

        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            $result['label']       = __('WP-Cron is disabled', 'neuroon-search');
            $result['status']      = 'recommended';
            $result['badge']['color'] = 'orange';
            $result['description'] = '<p>' . esc_html__('DISABLE_WP_CRON is set to true. Neuroon auto-sync retries and scheduled background tasks rely on WP-Cron. If you are using a system cron job as a replacement this is fine; otherwise consider enabling WP-Cron.', 'neuroon-search') . '</p>';
        }

        return $result;
    }

    /**
     * Test 4: Accumulated conversion failures.
     *
     * @return array Site Health result.
     */
    public static function test_failed_conversions() {
        $result = array(
            'label'       => __('No failed conversion events', 'neuroon-search'),
            'status'      => 'good',
            'badge'       => array(
                'label' => __('Neuroon Search', 'neuroon-search'),
                'color' => 'blue',
            ),
            'description' => '<p>' . esc_html__('There are no accumulated sales tracking failures.', 'neuroon-search') . '</p>',
            'actions'     => '',
            'test'        => 'neuroon_failed_conversions',
        );

        $failed = get_option('neuroon_failed_conversions', array());
        $count  = is_array($failed) ? count($failed) : 0;

        if ($count > 5) {
            $result['label']       = sprintf(
                /* translators: %d: number of failed conversion events */
                __('%d failed conversion events', 'neuroon-search'),
                $count
            );
            $result['status']      = 'critical';
            $result['badge']['color'] = 'red';
            $result['description'] = '<p>' . esc_html(
                sprintf(
                    /* translators: %d: number of conversion events that could not be sent */
                    __('There are %d conversion events that could not be sent to the Neuroon API. This may indicate a persistent connectivity issue. Check your API key and server outbound connectivity.', 'neuroon-search'),
                    $count
                )
            ) . '</p>';
            $result['actions'] = sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url(admin_url('admin.php?page=neuroon-search')),
                esc_html__('Check Neuroon Settings', 'neuroon-search')
            );
        } elseif ($count > 0) {
            $result['label']       = sprintf(
                /* translators: %d: number of failed conversion events pending retry */
                __('%d failed conversion event(s) pending retry', 'neuroon-search'),
                $count
            );
            $result['status']      = 'recommended';
            $result['badge']['color'] = 'orange';
            $result['description'] = '<p>' . esc_html(
                sprintf(
                    /* translators: %d: number of conversion events awaiting retry */
                    __('There are %d conversion events awaiting retry. These will be retried automatically via WP-Cron. If the count keeps growing, check your API connectivity.', 'neuroon-search'),
                    $count
                )
            ) . '</p>';
        }

        return $result;
    }

    /**
     * Test 5: Product sync health.
     *
     * @return array Site Health result.
     */
    public static function test_sync_health() {
        $result = array(
            'label'       => __('Product sync is healthy', 'neuroon-search'),
            'status'      => 'good',
            'badge'       => array(
                'label' => __('Neuroon Search', 'neuroon-search'),
                'color' => 'blue',
            ),
            'description' => '<p>' . esc_html__('No products are stuck in an error state.', 'neuroon-search') . '</p>',
            'actions'     => '',
            'test'        => 'neuroon_sync_health',
        );

        if (!class_exists('Neuroon_Product_Sync_DB')) {
            $result['description'] = '<p>' . esc_html__('Product sync database is not available. WooCommerce may not be active.', 'neuroon-search') . '</p>';
            return $result;
        }

        $stats = Neuroon_Product_Sync_DB::get_sync_stats();

        $error_count = isset($stats['error']) ? (int) $stats['error'] : 0;
        $failed_count = isset($stats['failed']) ? (int) $stats['failed'] : 0;
        $stuck = $error_count + $failed_count;

        if ($stuck > 0) {
            $result['label']       = sprintf(
                /* translators: %d: number of products in error state */
                __('%d product(s) in error state', 'neuroon-search'),
                $stuck
            );
            $result['status']      = 'recommended';
            $result['badge']['color'] = 'orange';
            $result['description'] = '<p>' . esc_html(
                sprintf(
                    /* translators: %d: number of products in error or failed state */
                    __('There are %d product(s) in an error or failed state. These products are not synchronized with Neuroon. Go to the Products tab in Neuroon settings to review and retry.', 'neuroon-search'),
                    $stuck
                )
            ) . '</p>';
            $result['actions'] = sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url(admin_url('admin.php?page=neuroon-search&tab=products')),
                esc_html__('Review Products', 'neuroon-search')
            );
        }

        return $result;
    }
}
