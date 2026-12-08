<?php defined('ABSPATH') or die('No script kiddies please!');

$datasheetsData = [];
$canUploadDatasheet = true;

if (is_product()) {
    require_once(WPEI_ROOTDIR . 'env.php');
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../../config.json', 'a'), true);

    // fetch product info 
    global $product;
    $productName = $product->name;
    $endpointUrl = $config['API_BASE_URL'] .  '/products/fetch_product_info';
    $shopDomain = wpeiGetShopDomain();

    $response = wp_remote_post($endpointUrl, array(
        'headers' => [
            'content-type' => 'application/json',
            'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
        ],
        'body' => json_encode([
            'shopDomain' => $shopDomain,
            'productName' => $productName
        ]),
        'timeout' => 30,
    ));
    if (is_wp_error($response)) {
        if (WPEI_IS_DEV) {
            error_log(sprintf("[Time:%s, Get Product Info: %s]", time(), json_encode($response, JSON_PRETTY_PRINT)));
        }
    }

    $responseCode = wp_remote_retrieve_response_code($response);
    if ($responseCode == 404) {
        $canUploadDatasheet = false;
    }

    if ($responseCode == 200) {
        $responseBody = wp_remote_retrieve_body($response);
        $result = json_decode($responseBody, true);
        $attachments = $result['result'];
        if (is_array($attachments)) {
            $datasheets = array_filter($attachments, function ($attachment) {
                return strpos($attachment['group'], 'Datasheets') !== false;
            });
            $datasheetsData = array_map(function ($attachment) {
                return [
                    'name' => $attachment['name'],
                    'link' => $attachment['link'],
                    'size' => $attachment['size'],
                ];
            }, $datasheets);
        }
    }
}

?>

<div class="download-datasheet-tab">
    <?php if (sizeof($datasheetsData) == 0): ?>
        <div class="wpei-alert-info">
            <p style="text-align: inherit;">
                <?= esc_html__('No Datasheet!', 'woo_products_extractor') ?>
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($datasheetsData as $datasheet): ?>
            <div class="download-datasheet-tab-content">
                <div class="rightSide">
                    <small>
                        (<?= number_format(floor(floatval($datasheet['size']) / 1000)) ?> KB)
                    </small>
                    <strong><?= esc_html( $datasheet['name'] ); ?></strong>
                </div>
                <a href="<?= esc_url($datasheet['link']); ?>" target="_blank">
                    <?= esc_html__('Download File', 'woo_products_extractor'); ?>
                </a>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>