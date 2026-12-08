<?php defined('ABSPATH') or die('No script kiddies please!');

$config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../../config.json', 'a'), true);
$iseeBaseUrl = $config['ISEE_BASE_URL'];

?>

<div class="most-searched-keywords-container">
    <?php if (sizeof((array) $items) === 0) : ?>
        <p class="no-data-found">
            <?= esc_attr__('There is no data to display!', 'woo_products_extractor');
            ?>
        </p>
    <?php else : ?>
        <ul class="two-col-grid">
            <?php foreach ($items as $item) :
                $keyword = $item->search_query;
                $searchUrl = sprintf(
                    '%s/products?filters=%s&offset=0',
                    $iseeBaseUrl,
                    urlencode(json_encode(['search_phrase' => $keyword]))
                );
            ?>
                <li>
                    <a href="<?= esc_url($searchUrl); ?>" target="_blank">
                        <strong><?= esc_attr($keyword); ?></strong>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>