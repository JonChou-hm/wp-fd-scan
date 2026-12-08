<?php defined('ABSPATH') or die('No script kiddies please!');

$config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../../config.json', 'a'), true);
$currentTab = isset($_GET['tab'])  ? $_GET['tab'] : 'general-settings';
$shopDomain = wpeiGetShopDomain();
?>

<div class="wrap">
    <h1>
        <?= esc_html__('Settings', 'woo_products_extractor') ?>
    </h1>
    <?php settings_errors(); ?>

    <div class="nav-tab-wrapper">
        <a href="?page=wpei-settings&amp;tab=general-settings" class="nav-tab <?= $currentTab === 'general-settings' ? 'active' : '' ?>">
            <?= esc_html__('General Settings', 'woo_products_extractor') ?>
        </a>
        <a href="?page=wpei-settings&amp;tab=shop-info" class="nav-tab <?= $currentTab === 'shop-info' ? 'active' : '' ?>">
            <?= esc_html__('Edit Shop Info', 'woo_products_extractor') ?>
        </a>
    </div>

    <?php if ($currentTab === 'general-settings'): ?>
        <form method="post" action="" name="general_options_frm">
            <?php wp_nonce_field('wpei_options_nonce') ?>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="show_datasheets">
                                <?= esc_html__('Show datasheets links in product page', 'woo_products_extractor') ?>
                            </label>
                        </th>
                        <td>
                            <input type="checkbox" id="show_datasheets" name="show_datasheets"
                                <?= get_option('wpei_show_datasheets') == 'on' ? 'checked' : '' ?>>
                        </td>
                    </tr>
                </tbody>
            </table>
            <input type="submit" class="button button-primary" name="general_options_frm_submit" value="<?= esc_attr__('Submit', 'woo_products_extractor') ?>">
        </form>

        <hr><br>

        <h2>
            <?= esc_html__('Manual Crawl', 'woo_products_extractor') ?>
        </h2>

        <form method="post" action="" name="manual_crawl_frm">
            <?php wp_nonce_field('wpei_options_nonce') ?>
            <input type="submit" class="button button-primary" name="manual_crawl_frm_submit" id="manual_crawl_frm_submit" value="<?= esc_attr__('Run', 'woo_products_extractor') ?>" onclick="return confirm('آیا مطمئن هستید که می خواهید خزش دستی را اجرا کنید؟')">
            <p style="user-select: none;">
                <small>
                    ⚠ در هر روز تنها 1 بار امکان درخواست خزش وجود دارد.
                </small>
            </p>
        </form>
    <?php elseif ($currentTab === 'shop-info'): ?>
        <?php
        $endpointUrl = sprintf("%s/%s/%s", $config['API_BASE_URL'], "sites/shop_info_by_domain", $shopDomain);
        $response = wp_remote_get($endpointUrl, array(
            'headers' => [
                'content-type' => 'application/json',
                'Authorization' => sprintf("%s %s", "Basic", getenv("ISEE_API_BASE_TOKEN"))
            ],
            'timeout' => 15,
        ));

        if (is_wp_error($response) ||  wp_remote_retrieve_response_code($response) != 200) {
            if (WPEI_IS_DEV) {
                error_log(sprintf("[Time:%s, fetch-shop-info: %s]", time(), json_encode($response, JSON_PRETTY_PRINT)));
            }
            echo '<div class="alert">
            <p><strong>خطا در برقراری ارتباط با سرور</strong></p>
            </div>';
            return;
        }
        $shopInfo = json_decode(wp_remote_retrieve_body($response), false);
        ?>

        <form method="post" action="" name="shop_info_frm">
            <?php wp_nonce_field('wpei_options_nonce') ?>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="shop_phone">
                                <?= esc_html__('Phone Number', 'woo_products_extractor') ?>
                            </label>
                        </th>
                        <td>
                            <input type="text" class="regular-text" id="shop_phone" name="shop_phone"
                                value="<?= esc_attr($shopInfo->phone); ?>" placeholder="<?= esc_html__('Phone Number', 'woo_products_extractor') ?>">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="shop_desc">
                                <?= esc_html__('Shop Description', 'woo_products_extractor') ?>
                            </label>
                        </th>
                        <td>
                            <textarea class="regular-text" id="shop_desc" name="shop_desc" rows="5" placeholder="<?= esc_html__('Shop Short Description', 'woo_products_extractor') ?>"><?= esc_attr($shopInfo->description); ?></textarea>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="shop_social_networks">
                                <?= esc_html__('Shop Social Networks', 'woo_products_extractor') ?>
                            </label>
                        </th>
                    </tr>
                    <tr>
                        <td scope="row">
                            <label for="shop_telegram">تلگرام</label>
                        </td>
                        <td class="flex-row">
                            <input type="text" class="regular-text" id="shop_telegram" name="shop_telegram" placeholder="تلگرام" value="<?= esc_url($shopInfo->social_media->telegram) ?>">
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <label for="shop_instagram">اینستاگرام</label>
                        </td>
                        <td>
                            <input type="text" class="regular-text" id="shop_instagram" name="shop_instagram" placeholder="اینستاگرام" value="<?= esc_url($shopInfo->social_media->instagram) ?>">
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <label for="shop_twitter">توییتر</label>
                        </td>
                        <td>
                            <input type="text" class="regular-text" id="shop_twitter" name="shop_twitter" placeholder="توییتر" value="<?= esc_url($shopInfo->social_media->twitter) ?>">
                        </td>
                    </tr>
                </tbody>
            </table>
            <input type="submit" class="button button-primary" name="shop_info_frm_submit" value="<?= esc_attr__('Submit', 'woo_products_extractor') ?>">
        </form>
    <?php endif; ?>
</div>