<?php

/**
 * Ürün Yönetimi Sayfası
 */

if (!defined('ABSPATH')) exit;

function eaee_render_product_management_page()
{
    $nonce    = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    $nonce_ok = ($nonce && wp_verify_nonce($nonce, 'eaee_product_management'));

    $paged = isset($_GET['paged']) ? max(1, intval(wp_unslash($_GET['paged']))) : 1;

    // Only accept filter/search inputs when nonce is valid; otherwise fall back to safe defaults.
    $search_term   = ($nonce_ok && isset($_GET['s'])) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $filter_status = ($nonce_ok && isset($_GET['status'])) ? sanitize_key(wp_unslash($_GET['status'])) : 'all';

    // Pre-sanitize the "page" param for safe reuse in the hidden field below.
    $page_param = isset($_REQUEST['page']) ? sanitize_key(wp_unslash($_REQUEST['page'])) : '';

    $products_per_page = 20;

    $args = [
        'post_type'      => 'product',
        'posts_per_page' => $products_per_page,
        'paged'          => $paged,
        's'              => $search_term,
        'orderby'        => 'title',
        'order'          => 'ASC'
    ];

    $trendyol_meta_key = '_eaee_trendyol_id';

    // Filtreleme mantığı
    if ($filter_status === 'mapped') {
        $args['meta_query'] = [
            ['key' => $trendyol_meta_key, 'value' => '', 'compare' => '!=']
        ];
    } elseif ($filter_status === 'unmapped') {
        $args['meta_query'] = [
            'relation' => 'OR',
            ['key' => $trendyol_meta_key, 'compare' => 'NOT EXISTS'],
            ['key' => $trendyol_meta_key, 'value' => '', 'compare' => '=']
        ];
    }

    $product_query = new WP_Query($args);
    $taxes_enabled = function_exists('wc_tax_enabled') && wc_tax_enabled();
?>
    <div class="wrap eaee-premium-ui">
        <div class="eaee-header">
            <div class="header-content">
                <h1><?php esc_html_e('Ürün Yönetimi', 'eafatura-e-arsiv-entegrasyon'); ?></h1>
                <p><?php esc_html_e('Gerekliyse, ürün KDV oranlarınızı belirleyin..', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                <div class="eaee-info-message">
                    <p>
                        <?php esc_html_e('Bu sayfa genel olarak, KDV oranlarını kendi sitesinde hesaplamayan ve satışını yaptığı ürünleri farklı KDV oranlarına sahip olan satıcılar tarafından kullanılır.', 'eafatura-e-arsiv-entegrasyon'); ?>
                    </p>
                    <p>
                        <?php esc_html_e('Ayrıca, Trendyol\'da satış yapıyorsanız ve ürününüzün Trendyol\'daki yorumlarını websitenize çekmek istiyorsanız ürününüzün Trendyol ID değerini eşleştirerek bu işlemi gerçekleştirebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?>
                    </p>
                </div>

                <div class="eaee-legend">
                    <div class="eaee-legend-item">
                        <span class="dashicons dashicons-saved"></span>
                        <span><?php esc_html_e('Değeri Kaydet', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                    </div>
                    <div class="eaee-legend-item">
                        <span class="dashicons dashicons-trash"></span>
                        <span><?php esc_html_e('Değeri Sil', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                    </div>
                    <div class="eaee-legend-item">
                        <span class="dashicons dashicons-external"></span>
                        <span><?php esc_html_e('Yorumları Getir', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div id="eaee-mapping-app" class="eaee-card">
            <div class="eaee-card-header">
                <form method="get" class="eaee-filters">
                    <?php wp_nonce_field('eaee_product_management'); ?>
                    <input type="hidden" name="page" value="<?php echo esc_attr($page_param); ?>">
                    <div class="eaee-search-box">
                        <span class="dashicons dashicons-search"></span>
                        <input type="search" name="s" value="<?php echo esc_attr($search_term); ?>" placeholder="Ürün adı veya SKU ara...">
                    </div>
                    <div class="eaee-status-filter">
                        <select name="status">
                            <option value="all" <?php selected($filter_status, 'all'); ?>>Tüm Ürünler</option>
                            <option value="unmapped" <?php selected($filter_status, 'unmapped'); ?>>Eksik ID</option>
                            <option value="mapped" <?php selected($filter_status, 'mapped'); ?>>Kayıtlı ID</option>
                        </select>
                    </div>
                    <button type="submit" class="button button-secondary"><?php esc_html_e('Filtrele', 'eafatura-e-arsiv-entegrasyon'); ?></button>
                </form>
            </div>

            <div class="eaee-table-container">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th class="column-product"><?php esc_html_e('Ürün (WooCommerce)', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                            <th class="column-tax-rate"><?php esc_html_e('KDV Oranı (%)', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                            <th class="column-trendyol"><?php esc_html_e('Trendyol ID', 'eafatura-e-arsiv-entegrasyon'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="eaee-mapping-table-body">
                        <?php if ($product_query->have_posts()) : ?>
                            <?php while ($product_query->have_posts()) : $product_query->the_post(); ?>
                                <?php
                                $product = wc_get_product(get_the_ID());
                                if (!$product) continue;

                                $trendyol_id = get_post_meta($product->get_id(), $trendyol_meta_key, true);
                                $tax_rate = get_post_meta($product->get_id(), '_eaee_tax_rate', true);
                                ?>
                                <tr data-product-id="<?php echo esc_attr($product->get_id()); ?>">
                                    <td class="column-product" data-colname="Ürün">
                                        <div class="product-info">
                                            <?php echo wp_kses_post($product->get_image('thumbnail', ['class' => 'product-thumb'])); ?>
                                            <div class="product-details">
                                                <a href="<?php echo esc_url(get_edit_post_link($product->get_id())); ?>" target="_blank">
                                                    <strong><?php echo esc_html($product->get_name()); ?></strong>
                                                </a>
                                                <small>SKU: <?php echo esc_html($product->get_sku() ?: 'N/A'); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="column-tax-rate" data-colname="KDV Oranı">
                                        <?php if ($taxes_enabled): ?>
                                            <div class="eaee-disabled-note" style="font-size:11px;color:#a00;margin-bottom:4px;">
                                                Vergi sistemi aktif. Manuel KDV kapalıdır.
                                            </div>
                                        <?php endif; ?>
                                        <div class="eaee-input-group">
                                            <input type="number" class="eaee-input tax-input" name="tax_rate" value="<?php echo esc_attr($tax_rate); ?>" placeholder="Örn: 20" <?php disabled($taxes_enabled, true); ?>>
                                            <button type="button" class="button-icon eaee-save-field" data-field="tax_rate" title="Kaydet"><span class="dashicons dashicons-saved"></span></button>
                                            <button type="button" class="button-icon eaee-delete-field is-danger" data-field="tax_rate" title="Sil"><span class="dashicons dashicons-trash"></span></button>
                                        </div>
                                    </td>
                                    <td class="column-trendyol" data-colname="Trendyol ID">
                                        <div class="eaee-input-group">
                                            <input type="text" class="eaee-input" name="trendyol_id" value="<?php echo esc_attr($trendyol_id); ?>" placeholder="Boş">
                                            <button type="button" class="button-icon eaee-save-field" data-field="trendyol_id" title="Kaydet"><span class="dashicons dashicons-saved"></span></button>
                                            <button type="button" class="button-icon eaee-delete-field is-danger" data-field="trendyol_id" title="Sil"><span class="dashicons dashicons-trash"></span></button>
                                            <button type="button" class="button-icon eaee-action-market" data-field="trendyol_id" data-marketplace="trendyol" title="İncelemeleri Çek" disabled><span class="dashicons dashicons-external"></span></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr class="no-items">
                                <td colspan="3"><?php esc_html_e('Filtrelerinize uygun ürün bulunamadı.', 'eafatura-e-arsiv-entegrasyon'); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($product_query->max_num_pages > 1): ?>
                <div class="eaee-card-footer">
                    <div class="eaee-pagination">
                        <?php
                        echo wp_kses_post(paginate_links([
                            'base'      => add_query_arg(array('paged' => '%#%', '_wpnonce' => wp_create_nonce('eaee_product_management'))),
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $product_query->max_num_pages,
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                            'type'      => 'plain',
                        ]));
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php
    wp_reset_postdata();
}
