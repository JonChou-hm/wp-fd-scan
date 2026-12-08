<?php defined('ABSPATH') or die('No script kiddies please!');
require_once(WPEI_ROOTDIR . 'env.php');
require_once(WPEI_INC . 'helpers.php');

$isDisabled = wpeiIsSiteInactive();
$submitButtonText = $isDisabled
    ? esc_attr__('Submit and enable site', 'woo_products_extractor')
    : esc_attr__('Check again', 'woo_products_extractor');

// get shop ranking and score
if (!$isDisabled) {
    $config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../../config.json', 'a'), true);
    $shopDomain = wpeiGetShopDomain();
    $endpointUrl = sprintf("%s/%s/%s", $config['API_BASE_URL'], 'sites/site/ranking', $shopDomain);

    if (false == ($result = get_transient('shop_ranking_data'))) {
        $response = wp_remote_get(
            $endpointUrl,
            array(
                'headers' => [
                    'content-type' => 'application/json',
                    'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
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

        $result = json_decode(wp_remote_retrieve_body($response), false);
        set_transient('shop_ranking_data', $result, $config['CACHE_DURATION'] * 3); // cache for 3 days
    }

    $score = $result->data->manual_score;
    $shopRanking = json_decode($result->data->ranking, false);

    $outOfDatePriceRatio = $shopRanking->outOfDatePriceRatio;
    $productsWithImageRatio = $shopRanking->productsWithImageRatio;
    $groupedProductsRatio = $shopRanking->groupedProductsRatio;
    $datasheetsCount = $shopRanking->datasheetsCount;
    $hasEnamad = $shopRanking->hasEnamadScore == 1;
}

?>

<div class="wrap">
    <h2><?= esc_attr__('Registration site in the isee', 'woo_products_extractor') ?></h2>

    <div class="wpei-activation-section" style="grid-template-columns: repeat(<?= $isDisabled ? '1' : '2' ?>, 1fr);">
        <?php if (!$isDisabled): ?>
            <div class="shop-ranking-cont">
                <div class="shop-ranking-cont__header">
                    <h2>
                        <?= __('Your shop ranking:', 'woo_products_extractor') ?>
                        <span style="direction: ltr; unicode-bidi: isolate">
                            <?= esc_html($score); ?>
                        </span>
                    </h2>
                    <p class="star-rating" data-rating="<?= esc_attr($score); ?>"></p>
                </div>

                <div class="shop-ranking-cont__content">
                    <ul>
                        <li class="<?= esc_attr($groupedProductsRatio > 0.25 ? 'checked' : 'not-checked') ?>">
                            <span>
                                <?= esc_html__('Grouped products percent', 'woo_products_extractor'); ?>&nbsp;
                            </span>
                            <?php
                            load_template(WPEI_ADMIN . "/templates/commons/simple-progressbar.php", false, array(
                                'bg_color_type' => 'success',
                                'progress' => round(floatval($groupedProductsRatio) * 100, 2)
                            ));
                            ?>
                        </li>
                        <li class="<?= esc_attr($outOfDatePriceRatio < 0.25 ? 'checked' : 'not-checked') ?>">
                            <span>
                                <?= esc_html__('Out of date price percent', 'woo_products_extractor'); ?>&nbsp;
                            </span>
                            <?php
                            load_template(WPEI_ADMIN . "/templates/commons/simple-progressbar.php", false, array(
                                'bg_color_type' => 'error',
                                'progress' => round(floatval($outOfDatePriceRatio) * 100, 2)
                            ));
                            ?>
                        </li>
                        <li class="<?= esc_attr($productsWithImageRatio > 0.75 ? 'checked' : 'not-checked') ?>">
                            <span>
                                <?= esc_html__('Products with image percent', 'woo_products_extractor'); ?>&nbsp;
                            </span>
                            <?php
                            load_template(WPEI_ADMIN . "/templates/commons/simple-progressbar.php", false, array(
                                'bg_color_type' => 'success',
                                'progress' => round(floatval($productsWithImageRatio) * 100, 2)
                            ));
                            ?>
                        </li>
                        <li class="<?= esc_attr($hasEnamad ? 'checked' : 'not-checked'); ?>">
                            <span>
                                <?php if ($hasEnamad): ?>
                                    <?= esc_html__('Has enamad', 'woo_products_extractor'); ?>
                                <?php else: ?>
                                    <?= esc_html__('Lack of enamad', 'woo_products_extractor'); ?>
                                <?php endif; ?>
                            </span>
                        </li>
                        <li class="<?= esc_attr($datasheetsCount > 0 ? 'checked' : 'not-checked') ?>">
                            <span>
                                <?= esc_html__('Uploaded datasheets count', 'woo_products_extractor'); ?>&nbsp;&equals;
                            </span>
                            <strong>
                                <?= esc_html($datasheetsCount); ?>
                            </strong>
                        </li>
                        <li class="<?= esc_attr($shopRanking->runTypeScore == 1 ? 'checked' : 'not-checked'); ?>">
                            <span>
                                <?= esc_html__('Run type', 'woo_products_extractor'); ?>
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <div class="activation-cont">
            <div class="wpei-notifs">
                <div class="alert" role="alert">
                    <?php if ($isDisabled) : ?>
                        <div class="alert-error">
                            <p>
                                <i class="material-icons">gpp_maybe</i>
                                <?= esc_attr__('Your site has not been submitted to isee!', 'woo_products_extractor') ?>
                            </p>
                        </div>
                    <?php else : ?>
                        <div class="alert-success">
                            <p>
                                <i class="material-icons">verified_user</i>
                                فروشگاه شما در موتور جستجوی آیسی ثبت شده است.
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <form class="wpei-form" method="post">
                <?php wp_nonce_field('wpei-activation-nonce', 'settings_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <td style="text-align: center;">
                                <button class="button button-primary" id="add_shop_btn">
                                    <?= $submitButtonText ?>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </form>
        </div>
    </div>
</div>