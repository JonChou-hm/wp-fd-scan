<?php defined('ABSPATH') or die('No script kiddies please!');


add_action('admin_menu', function () {
    require_once(WPEI_ROOTDIR . 'env.php');
    include_once(WPEI_INC . 'helpers.php');

    global $wpeiPageHook;
    $isDisabled = wpeiIsSiteInactive();

    $wpeiPageHook = add_menu_page(
        esc_html__('Isee products extractor', 'woo_products_extractor'),
        esc_html__('Isee products extractor', 'woo_products_extractor'),
        'administrator',
        'wpei-activation',
        function () {
            include(WPEI_ADMIN . 'pages/activation.php');
        },
        WPEI_ADMIN_STATIC . 'images/logo-24x24.png',
        56
    );

    $activationPageName = $isDisabled
        ? esc_html__('Activation Settings', 'woo_products_extractor')
        : esc_html__('Dashboard', 'woo_products_extractor');
    add_submenu_page(
        'wpei-activation',
        $activationPageName,
        $activationPageName,
        'administrator',
        'wpei-activation'
    );

    // restrict access to other pages if plugin is not activated in isee
    if (!$isDisabled) {
        $wpeiProductsListPageHook = add_submenu_page(
            'wpei-activation',
            esc_html__('Products List Table', 'woo_products_extractor'),
            esc_html__('Products List Table', 'woo_products_extractor'),
            'administrator',
            'wpei-products',
            function () {
                include(WPEI_ADMIN . 'pages/products_list.php');
            }
        );
        $wpeiMCProductsListPageHook = add_submenu_page(
            'wpei-activation',
            esc_html__('Most Clicked Products List Table', 'woo_products_extractor'),
            esc_html__('Most Clicked Products List Table', 'woo_products_extractor'),
            'administrator',
            'wpei-mc-products',
            function () {
                include(WPEI_ADMIN . 'pages/most_clicked_products.php');
            }
        );
        $wpeiSettingsPageHook = add_submenu_page(
            'wpei-activation',
            esc_html__('Settings', 'woo_products_extractor'),
            esc_html__('Settings', 'woo_products_extractor'),
            'administrator',
            'wpei-settings',
            function () {
                include(WPEI_ADMIN . 'pages/settings.php');
            }
        );

        add_action('load-' . $wpeiProductsListPageHook, 'wpeiLoadAdminScripts');
        add_action('load-' . $wpeiMCProductsListPageHook, 'wpeiLoadAdminScripts');
        add_action('load-' . $wpeiSettingsPageHook, 'wpeiProcessAdminSettings');
    }

    add_action('load-' . $wpeiPageHook, 'wpeiProcessAdminSettings');
});

function wpeiProcessAdminSettings()
{
    if ($_POST && wp_verify_nonce($_POST['_wpnonce'], 'wpei_options_nonce')) {
        $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);

        if (isset($_POST['general_options_frm_submit'])) {
            $showDatasheets = isset($_POST['show_datasheets']) ? $_POST['show_datasheets'] : 'off';
            wpeiSaveSettings('show_datasheets', 'wpei_show_datasheets');
            _wpeiShowAdminNotice('success');
        }

        if (isset($_POST['manual_crawl_frm_submit'])) {
            $shopDomain = wpeiGetShopDomain();
            $endpointUrl = $config['API_BASE_URL'];
            $response = wp_remote_post(sprintf("%s/%s", $endpointUrl, "crawler/manualCrawlFromWpPlugin"), array(
                'headers' => [
                    'content-type' => 'application/json',
                    'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
                ],
                'body' => json_encode([
                    'shop_domain' => $shopDomain
                ]),
                'timeout' => 30,
            ));

            if (is_wp_error($response)) {
                if (WPEI_IS_DEV) {
                    error_log(sprintf("[Time:%s, Res: %s]", time(), json_encode($response, JSON_PRETTY_PRINT)));
                }
                _wpeiShowAdminNotice('error');
                return false;
            }

            $responseCode = wp_remote_retrieve_response_code($response);
            if ($responseCode != 200) {
                _wpeiShowAdminNotice('error');
                return false;
            }
            _wpeiShowAdminNotice('successful');
        }

        if (isset($_POST['shop_info_frm_submit'])) {
            $shopDomain = wpeiGetShopDomain();
            $endpointUrl = sprintf("%s/%s", $config['API_BASE_URL'], "sites/shop_info/update",);
            $response = wp_remote_post($endpointUrl, array(
                'headers' => [
                    'content-type' => 'application/json',
                    'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
                ],
                'body' => json_encode([
                    'shop_domain' => $shopDomain,
                    'shopPhone' => sanitize_text_field($_POST['shop_phone']),
                    'shopDesc' => sanitize_text_field($_POST['shop_desc']),
                    'shopSocial' => [
                        'instagram' => sanitize_url($_POST['shop_instagram']),
                        'twitter' => sanitize_url($_POST['shop_twitter']),
                        'telegram' => sanitize_url($_POST['shop_telegram']),
                    ]
                ]),
                'timeout' => 30,
            ));

            if (is_wp_error($response)) {
                if (WPEI_IS_DEV) {
                    error_log(sprintf("[Time:%s, shop_info_frm_submit: %s]", time(), json_encode($response, JSON_PRETTY_PRINT)));
                }
                _wpeiShowAdminNotice('error');
                return false;
            }

            $responseCode = wp_remote_retrieve_response_code($response);
            if ($responseCode != 200) {
                _wpeiShowAdminNotice('error');
                return false;
            }
            _wpeiShowAdminNotice('successful');
        }
    }

    add_action('admin_enqueue_scripts', 'wpeiLoadAdminScripts');
}

function wpeiSaveSettings($inputName, $optionName)
{
    $value = sanitize_text_field($_POST[$inputName]);
    update_option($optionName, $value);
    return $value;
}

function _wpeiShowAdminNotice($type)
{
    switch ($type) {
        case 'successful':
            add_action('admin_notices', function () {
                echo '<div class="notice notice-success do-not-send-emails-if-notice is-dismissible">
                <p><strong>عملیات با موفقیت انجام شد</strong></p>
                </div>';
            });
            break;
        case 'success':
            add_action('admin_notices', function () {
                echo '<div class="notice notice-success do-not-send-emails-if-notice is-dismissible">
                <p><strong>تنظیمات ذخیره شد.</strong></p>
                </div>';
            });
            break;
        case 'error':
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error do-not-send-emails-if-notice is-dismissible">
                <p><strong>خطا در انجام عملیات</strong></p>
                </div>';
            });
            break;
    }
}

function wpeiLoadAdminScripts()
{
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);

    add_thickbox();
    wp_enqueue_media();
    wp_enqueue_style('wpei_toastr_css', WPEI_ADMIN_STATIC . 'lib/toastr.min.css', array(), '2.1.3');
    wp_enqueue_style('wpei_admin_styles', WPEI_ADMIN_STATIC . 'css/styles.css', array(), WPEI_PLUGIN_VERSION);
    wp_enqueue_script('wpei_toastr_js', WPEI_ADMIN_STATIC . 'lib/toastr.min.js', array(), '2.1.3');
    wp_enqueue_script('wpei_chart_module', WPEI_ADMIN_STATIC . 'js/chart-module.js', array(), WPEI_PLUGIN_VERSION);
    wp_enqueue_script('wpei_chart_js', WPEI_ADMIN_STATIC . 'lib/chart.umd.js', array(), '4.4.1');
    wp_enqueue_script('wpei_admin_scripts', WPEI_ADMIN_STATIC . 'js/admin_scripts.js', array('jquery'), WPEI_PLUGIN_VERSION, true);
    wp_localize_script('wpei_admin_scripts', 'WPEI_ADMIN_AJAX', array(
        'AJAX_URL' => admin_url('admin-ajax.php'),
        'SECURITY' => wp_create_nonce(getenv('ADMIN_AJAX_SECURITY')),
        'SUBMIT_BTN_TEXT' => esc_attr__('Check again', 'woo_products_extractor'),
        'SITE_PRODUCTS_CTR' => esc_attr__('Site products ctr', 'woo_products_extractor'),
        'NO_DATA' => esc_attr__('There is no available product to display!', 'woo_products_extractor'),
        'ISEE_BASE_URL' => $config['ISEE_BASE_URL'],
        'VIEW' => esc_attr__('View', 'woo_products_extractor'),
        'UNEXPECTED_ERROR' => esc_attr__('An unexpected error occurred!', 'woo_products_extractor'),
        'REQUEST_TIMEOUT' => 30000,
    ));
}
