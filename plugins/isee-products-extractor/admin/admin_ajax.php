<?php defined('ABSPATH') or die('No script kiddies please!');

/**
 * Add site to isee 
 * @return object
 */
function wpeiAddSiteToIseeCallback()
{
    require_once(WPEI_ROOTDIR . 'env.php');
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);
    $apiUrl = $config['API_BASE_URL'];

    if (
        !current_user_can('administrator')
        || !wp_verify_nonce($_POST['nonce'], 'wpei-activation-nonce')
        || !check_ajax_referer(getenv('ADMIN_AJAX_SECURITY'), 'security')
    ) {
        wp_send_json_error([
            'message' => 'Forbidden!'
        ], 403);
        exit;
    }

    $checkStatus = unserialize(get_option('site_status_in_isee'));
    if (boolval($checkStatus) && $checkStatus['site_id'] !== '') {
        wp_send_json_error([
            'message' => esc_attr__('Your site has already been registered!', 'woo_products_extractor')
        ], 200);
        exit;
    }

    $siteUrl = wp_parse_url(get_site_url());
    $shopDomain = str_replace('www.', '', $siteUrl['host']);
    $response = wp_remote_post(
        "{$apiUrl}/crawler/add-update-site-by-plugin",
        array(
            'headers' => [
                'content-type' => 'application/json',
            ],
            'body' => json_encode([
                'title' => get_bloginfo(),
                'currency' => 'تومان',
                'disabled' => true,
                'domain' => $shopDomain,
                'link' => sprintf('%s://%s', $siteUrl['scheme'], $siteUrl['host']),
                'logo' => 1,
                'city_id' => 1,
                'price_is_not_update' => false,
            ]),
            'timeout' => 30,
        )
    );

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error([
            'message' => esc_attr__("Error in registering the store in IC! \n Please try again.", 'woo_products_extractor')
        ], 200);
        exit;
    }

    $result = json_decode(wp_remote_retrieve_body($response), true);
    update_option('site_status_in_isee', serialize([
        'has_checked' => 1,
        'site_id' => $result['site_id']
    ]));

    wp_send_json_success([
        'message' => esc_attr__('The operation was done successfully.', 'woo_products_extractor')
    ], 200);
    exit;
}
add_action('wp_ajax_addSiteToIsee', 'wpeiAddSiteToIseeCallback');

/**
 * Get product minimum prices in isee base on product_name
 * @return object
 */
function wpeiGetMinPricesCallback()
{
    require_once(WPEI_ROOTDIR . 'env.php');
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);

    if (
        !current_user_can('administrator')
        || !wp_verify_nonce($_POST['nonce'], 'wpei-products-list-nonce')
        || !check_ajax_referer(getenv('ADMIN_AJAX_SECURITY'), 'security')
    ) {
        wp_send_json_error([
            'message' => 'Forbidden!'
        ], 403);
        exit;
    }

    $endpointUrl = $config['API_BASE_URL'] . '/products/get_cheaper_products';
    $refPid = sanitize_text_field($_POST['ref_pid']);

    $response = wp_remote_post(
        $endpointUrl,
        array(
            'headers' => [
                'content-type' => 'application/json',
            ],
            'body' => json_encode([
                'ref_pid' => $refPid
            ]),
            'timeout' => 30,
        )
    );

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error([
            'message' => esc_attr__("Error in fetching data! \n Please try again.", 'woo_products_extractor')
        ], 200);
        exit;
    }

    $result = json_decode(wp_remote_retrieve_body($response), true);
    wp_send_json_success($result, 200);
    exit;
}
add_action('wp_ajax_getMinPrices', 'wpeiGetMinPricesCallback');

function wpeiShowGroupingSuggestions()
{
    require_once(WPEI_ROOTDIR . 'env.php');
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);

    if (
        !current_user_can('administrator')
        || !wp_verify_nonce($_POST['nonce'], 'wpei-ask-grouping-nonce')
        || !check_ajax_referer(getenv('ADMIN_AJAX_SECURITY'), 'security')
    ) {
        wp_send_json_error([
            'message' => 'Forbidden!'
        ], 403);
        exit;
    }

    // fetch relevant reference products
    $input = trim(sanitize_text_field($_POST['input']));
    $endpointUrl = sprintf("%s/%s/%s", $config['API_BASE_URL'], 'suggestions/ask_for_grouping', $input);
    $response = wp_remote_get(
        $endpointUrl,
        array(
            'headers' => [
                'content-type' => 'application/json',
            ],
            'timeout' => 15,
        )
    );
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error([
            'message' => esc_attr__("Error in fetching data! \n Please try again.", 'woo_products_extractor')
        ], 500);
        exit;
    }
    $products = json_decode(wp_remote_retrieve_body($response), true);

    wp_send_json_success($products, 200);
    exit(0);
}
add_action('wp_ajax_showGroupingSuggestions', 'wpeiShowGroupingSuggestions');

function wpeiAskForGrouping()
{
    require_once(WPEI_ROOTDIR . 'env.php');
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);

    if (
        !current_user_can('administrator')
        || !wp_verify_nonce($_POST['nonce'], 'wpei-ask-grouping-nonce')
        || !check_ajax_referer(getenv('ADMIN_AJAX_SECURITY'), 'security')
    ) {
        wp_send_json_error([
            'message' => 'Forbidden!'
        ], 403);
        exit;
    }

    // request payload
    $sourceProductName = sanitize_text_field($_POST['payload']['source_product_name']);
    $targetProductName = sanitize_text_field($_POST['payload']['target_product_name']);
    $siteUrl = wp_parse_url(get_site_url());
    $shopDomain = str_replace('www.', '', $siteUrl['host']);

    $apiUrl = $config['API_BASE_URL'];
    $response = wp_remote_post(
        "{$apiUrl}/products/ask_for_grouping",
        array(
            'headers' => [
                'content-type' => 'application/json',
                'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
            ],
            'body' => json_encode([
                'sourceProductName' => $sourceProductName,
                'targetProductName' => $targetProductName,
                'shopDomain' => $shopDomain,
            ]),
            'timeout' => 30,
        )
    );
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        wp_send_json_error([
            'message' => esc_attr__("Error in operation!", 'woo_products_extractor')
        ], 500);
        exit;
    }

    wp_send_json_success([
        'source' => $sourceProductName,
        'target' => $targetProductName,
    ], 200);
    exit(0);
}
add_action('wp_ajax_askForGrouping', 'wpeiAskForGrouping');


function wpeiUploadDatasheetCallback()
{
    require_once(WPEI_ROOTDIR . 'env.php');
    require_once(WPEI_INC . 'helpers.php');

    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);
    $apiUrl = $config['API_BASE_URL'];
    $shopDomain = wpeiGetShopDomain();

    if (
        !current_user_can('administrator')
        || !wp_verify_nonce($_POST['nonce'], 'wpei-upload-datasheet-nonce')
        || !check_ajax_referer(getenv('ADMIN_AJAX_SECURITY'), 'security')
    ) {
        wp_send_json_error([
            'message' => 'Forbidden!'
        ], 403);
        exit;
    }

    $productName = sanitize_text_field($_POST['product_name']);
    $fileName = sanitize_text_field($_POST['pdf_name']);
    $fileUrl = sanitize_url($_POST['pdf_url']);
    if (!$fileName || !$fileUrl) {
        wp_send_json_error([
            'message' => 'Bad request!'
        ], 400);
        exit;
    }

    $response = wp_remote_post(
        "{$apiUrl}/datasheets/upload-datasheet/wp",
        array(
            'headers' => [
                'content-type' => 'application/json',
                'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
            ],
            'body' => json_encode([
                'domain' => $shopDomain,
                'product_name' => $productName,
                'file_name' => $fileName,
                'file_url' => $fileUrl,
            ]),
            'timeout' => 30,
        )
    );

    $responseCode = wp_remote_retrieve_response_code($response);
    if (is_wp_error($response) || $responseCode !== 200) {
        wp_send_json_error([
            'message' => 'Error in uploading file to remote server!'
        ], 500);
        exit;
    }

    wp_send_json_success(wp_remote_retrieve_body($response));
    exit(0);
}
add_action('wp_ajax_uploadDatasheet', 'wpeiUploadDatasheetCallback');
