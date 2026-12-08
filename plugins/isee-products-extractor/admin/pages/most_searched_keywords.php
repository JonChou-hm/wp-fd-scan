<?php defined('ABSPATH') or die('No script kiddies please!');

include_once(WPEI_INC . 'helpers.php');
$config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../../config.json', 'a'), true);
$iseeBaseUrl = $config['ISEE_BASE_URL'];
$currencyUnit = wpeiGetWoocommerceCurrency();
$items = new stdClass();

$cachedResult = get_transient('cached_most_searched_keywords');
if (boolval($cachedResult)) {
    $items = $cachedResult;
} else {
    $endpointUrl = $config['API_BASE_URL'] . '/panel/most-searched-keywords';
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
}
?>

<section class="wpei-products-list">
    <h1 class="wp-heading-inline">
        <?= esc_attr__('Most Searched Keywords List Table', 'woo_products_extractor') ?>
    </h1>
    <br>

    <table class="wp-list-table widefat fixed striped table-view-list isee-products">
        <thead>
            <tr>
                <th scope="col" id="title" class="manage-column column-title column-primary">
                    <?= esc_attr__('Keyword', 'woo_products_extractor') ?>
                </th>
                <th scope="col" class="manage-column column-most-searched">
                    <a href="#">
                        <?= esc_attr__('Search In Isee', 'woo_products_extractor') ?>
                    </a>
                </th>
            </tr>
        </thead>
        <tbody id="the-list">
            <?php if (sizeof((array) $items) === 0) : ?>
                <tr>
                    <td colspan="7" style="text-align: center;padding: 15px;">
                        <?= esc_attr__('There is no data to display!', 'woo_products_extractor');
                        ?>
                    </td>
                </tr>
            <?php else : ?>
                <?php foreach ($items as $item) :
                    $keyword = $item->search_query;
                    $searchUrl = sprintf(
                        '%s/products?filters=%s&offset=0',
                        $iseeBaseUrl,
                        urlencode(json_encode(['search_phrase' => $keyword]))
                    );
                ?>
                    <tr>
                        <td class="title column-title has-row-actions column-primary page-title">
                            <strong>
                                <?= esc_html($keyword) ?>
                            </strong>
                        </td>
                        <td>
                            <a href="<?= esc_url($searchUrl); ?>" target="_blank">
                                <span class="dashicons dashicons-search"></span>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>