<?php defined('ABSPATH') or die('No script kiddies please!');

add_action('wp_dashboard_setup', function () {
    $isDisabled = wpeiIsSiteInactive();

    wp_add_dashboard_widget(
        'wpei_crt_chart_dash_widget',
        esc_attr__('CTR Chart', 'woo_products_extractor'),
        'render_crt_chart_widget',
        '',
        array(),
        'side',
        'high'
    );

    if (!$isDisabled) {
        wp_add_dashboard_widget(
            'wpei_most_searched_dash_widget',
            esc_attr__('Most Searched Keywords In Isee', 'woo_products_extractor'),
            'render_most_searched_keywords_widget',
            '',
            array(),
            'side',
            'high'
        );
    }
});

function render_crt_chart_widget($p, $args)
{
    try {
        $isDisabled = wpeiIsSiteInactive();
        if ($isDisabled) {
            include(WPEI_ADMIN . 'templates/activationNotice_template.php');
        } else {
            $data = _fetchChartData();
            include(WPEI_ADMIN . 'templates/ctrChart_template.php');
        }
    } catch (Exception $e) {
        echo '<p style="text-align: center;padding: 15px;"> ' . $e->getMessage() . ' </p>';
    }
}

function render_most_searched_keywords_widget($p, $args)
{
    wp_enqueue_style('wpei_admin_styles', WPEI_ADMIN_STATIC . 'css/styles.css', array(), WPEI_PLUGIN_VERSION);

    try {
        $isDisabled = wpeiIsSiteInactive();
        if (!$isDisabled) {
            $items = _fetchMostSearchedKeywords();
            include(WPEI_ADMIN . 'templates/mostSearchedKeywords_template.php');
        }
    } catch (Exception $e) {
        echo '<p style="text-align: center;padding: 15px;"> ' . $e->getMessage() . ' </p>';
    }
}

function _fetchChartData()
{
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);

    if (false !== ($result = get_transient('cached_chart_data'))) {
        return $result;
    }

    $endpointUrl = $config['API_BASE_URL'] .  '/products/get_site_ctr';
    $shopDomain = wpeiGetShopDomain();
    $response = wp_remote_post($endpointUrl, array(
        'headers' => [
            'content-type' => 'application/json',
            'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
        ],
        'body' => json_encode([
            'domain' => $shopDomain,
        ]),
        'timeout' => 30
    ));

    if (
        is_wp_error($response) ||
        wp_remote_retrieve_response_code($response) != 200
    ) {
        throw new Exception(esc_html__('An unexpected error occurred!', 'woo_products_extractor'), 0);
    }

    $result = json_decode(wp_remote_retrieve_body($response));
    set_transient('cached_chart_data', $result, $config['CACHE_DURATION']);
    return $result;
}

function _fetchMostSearchedKeywords()
{
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../config.json', 'a'), true);
    $iseeBaseUrl = $config['API_BASE_URL'];
    $currencyUnit = wpeiGetWoocommerceCurrency();
    $items = new stdClass();

    $cachedResult = get_transient('cached_most_searched_keywords');
    if ($cachedResult) {
        return $cachedResult;
    } else {
        $endpointUrl = $iseeBaseUrl . '/panel/most-searched-keywords';
        $shopDomain = wpeiGetShopDomain();
        $response = wp_remote_get(
            $endpointUrl,
            array(
                'headers' => [
                    'content-type' => 'application/json',
                    'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
                ],
                'timeout' => 30
            )
        );

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 200) {
            $responseBody = wp_remote_retrieve_body($response);
            $results = json_decode($responseBody, true);
            $items = json_decode($results['data'], false);
            set_transient('cached_most_searched_keywords', $items, $config['CACHE_DURATION']);
        }

        return $items;
    }
}
