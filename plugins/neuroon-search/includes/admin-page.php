<?php
/**
 * Admin Configuration Page Template
 *
 * WordPress-native design using standard WP admin classes.
 *
 * @package Neuroon_Search
 * @version 3.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

$neuroon_credential_broken = function_exists('neuroon_credential_is_unreadable')
    && neuroon_credential_is_unreadable();
$neuroon_show_connected    = $neuroon_verified && !$neuroon_credential_broken;

$neuroon_shop_info = null;
if ($neuroon_show_connected && !empty($neuroon_api_key)) {
    if (!class_exists('Neuroon_Product_Sync_Manager')) {
        require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
    }
    $neuroon_shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
    if (is_wp_error($neuroon_shop_info) && 'credential_revoked' === $neuroon_shop_info->get_error_code()) {
        $neuroon_verified       = false;
        $neuroon_show_connected = false;
    }
    if (is_wp_error($neuroon_shop_info) || !is_array($neuroon_shop_info)) {
        $neuroon_shop_info = null;
    }
}
$neuroon_revoked_from_panel = !$neuroon_verified && (bool) get_option('neuroon_credential_revoked', false);
?>

<?php Neuroon_Verification::render_onboarding_tip('settings', __('Configure your API Key and sync preferences here. Your products will be automatically kept in sync with Neuroon.', 'neuroon-search')); ?>

<?php if ($neuroon_show_connected) : ?>
    <?php if ($neuroon_verified && !empty($neuroon_api_key) && !$neuroon_shop_info) : ?>
        <div class="neuroon-notice-v2 neuroon-notice-v2--warning neuroon-mb-md">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
            <div class="neuroon-notice-v2-content">
                <p><?php esc_html_e('Could not retrieve plan information. Check your connection and try refreshing the page.', 'neuroon-search'); ?></p>
            </div>
        </div>
    <?php endif; ?>

    <div class="neuroon-card-v2">
        <div class="neuroon-card-v2-header">
            <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('store') ); ?> <?php esc_html_e('Your Store', 'neuroon-search'); ?></h2>
        </div>
        <div class="neuroon-card-v2-body">
            <div class="neuroon-form-group-v2">
                <span class="neuroon-form-label-v2"><?php esc_html_e('Name', 'neuroon-search'); ?></span>
                <div class="neuroon-form-value-v2"><strong><?php echo esc_html($neuroon_shop_info['name'] ?? get_bloginfo('name')); ?></strong></div>
            </div>
            <?php if (!empty($neuroon_shop_info['subscriptionPlanDisplayName'] ?? $neuroon_shop_info['subscriptionPlan'])) : ?>
            <div class="neuroon-form-group-v2">
                <span class="neuroon-form-label-v2"><?php esc_html_e('Plan', 'neuroon-search'); ?></span>
                <div class="neuroon-linea-plan neuroon-form-value-v2">
                    <span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php echo esc_html($neuroon_shop_info['subscriptionPlanDisplayName'] ?? $neuroon_shop_info['subscriptionPlan']); ?></span>
                    <?php if (!empty($neuroon_shop_info['monthlyPrice'])) : ?>
                        <span class="neuroon-text-muted neuroon-text-xs">
                            <?php printf(
                                /* translators: %s: monthly price */
                                esc_html__('€%s/month', 'neuroon-search'),
                                esc_html(number_format_i18n((float) $neuroon_shop_info['monthlyPrice'], 2))
                            ); ?>
                        </span>
                    <?php endif; ?>
                    <?php if (isset($neuroon_shop_info['subscriptionActive']) && !$neuroon_shop_info['subscriptionActive']) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php esc_html_e('Inactive', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($neuroon_shop_info['subscriptionStartsAt']) && ($neuroon_shop_info['subscriptionActive'] ?? true)) : ?>
                        <div class="neuroon-text-muted neuroon-text-xs neuroon-mt-xs">
                            <?php printf(
                                /* translators: %s: subscription start date */
                                esc_html__('Active since %s', 'neuroon-search'),
                                esc_html(wp_date(neuroon_date_only_format(), strtotime($neuroon_shop_info['subscriptionStartsAt'])))
                            ); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if (!empty($neuroon_shop_info['verifiedAt'])) : ?>
            <div class="neuroon-form-group-v2">
                <span class="neuroon-form-label-v2"><?php esc_html_e('Verified', 'neuroon-search'); ?></span>
                <div class="neuroon-text-muted neuroon-text-sm neuroon-form-value-v2">
                    <?php echo esc_html(wp_date(neuroon_date_only_format(), strtotime($neuroon_shop_info['verifiedAt']))); ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($neuroon_shop_info && !Neuroon_Landing_Card::lacks_gem()) : ?>
            <div class="neuroon-form-group-v2">
                <span class="neuroon-form-label-v2"><?php esc_html_e('Products', 'neuroon-search'); ?></span>
                <div>
                    <?php
                    $neuroon_products_count = $neuroon_shop_info['productsCount'] ?? 0;
                    $neuroon_max_products = $neuroon_shop_info['maxProducts'] ?? 0;
                    echo esc_html(number_format_i18n($neuroon_products_count));
                    ?> / <?php echo esc_html(number_format_i18n($neuroon_max_products)); ?>
                    <?php
                    $neuroon_usage_percent = $neuroon_max_products > 0 ? min(100, ($neuroon_products_count / $neuroon_max_products) * 100) : 0;
                    if ($neuroon_usage_percent >= 90) :
                    ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('Almost full', 'neuroon-search'); ?></span>
                    <?php elseif ($neuroon_usage_percent >= 70) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php echo esc_html(round($neuroon_usage_percent)); ?>%</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            <div class="neuroon-form-group-v2">
                <span class="neuroon-form-label-v2"><?php esc_html_e('Domain', 'neuroon-search'); ?></span>
                <div><code><?php echo esc_html(get_site_url()); ?></code></div>
            </div>
            <?php if (!empty($neuroon_shop_id)) : ?>
            <details class="neuroon-form-group-v2">
                <summary><?php esc_html_e('Technical details', 'neuroon-search'); ?></summary>
                <span class="neuroon-form-label-v2"><?php esc_html_e('Shop ID', 'neuroon-search'); ?></span>
                <div><code><?php echo esc_html($neuroon_shop_id); ?></code></div>
            </details>
            <?php endif; ?>

            <div class="neuroon-form-row-v2 neuroon-mt-lg">
                <a href="<?php echo esc_url( neuroon_panel_url( '/dashboard', neuroon_get_api_url() ) ); ?>" class="neuroon-btn-v2 neuroon-btn-v2--primary" target="_blank" rel="noopener noreferrer">
                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('external-link') ); ?>
                    <?php esc_html_e('Go to control panel', 'neuroon-search'); ?>
                    <span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
                </a>
            </div>

            <div class="neuroon-danger-zone">
                <div class="neuroon-danger-zone-text">
                    <strong><?php esc_html_e('Disconnect this store', 'neuroon-search'); ?></strong>
                    <p class="description">
                        <?php esc_html_e('Removes the API key and shop ID from this site and stops all synchronization. Your catalog in the control panel is not deleted.', 'neuroon-search'); ?>
                    </p>
                </div>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="neuroon-inline">
                    <input type="hidden" name="action" value="neuroon_unverify">
                    <?php wp_nonce_field('neuroon_unverify_action', 'neuroon_unverify_nonce'); ?>
                    <input type="hidden" name="neuroon_disconnect" value="1">
                    <button type="submit" name="neuroon_unverify" class="neuroon-btn-v2 neuroon-btn-v2--danger" id="neuroon-disconnect-btn">
                        <?php esc_html_e('Disconnect', 'neuroon-search'); ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- ================================
         PRIVACY & TRACKING (v0.9.0)
         ================================ -->
    <?php
    $neuroon_data_consent_at     = get_option('neuroon_data_processing_consent_at', '');
    $neuroon_tracking_consent    = (bool) get_option('neuroon_tracking_consent', false);
    $neuroon_tracking_consent_at = get_option('neuroon_tracking_consent_at', '');
    ?>
    <div class="neuroon-card-v2">
        <div class="neuroon-card-v2-header">
            <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('shield') ); ?> <?php esc_html_e('Privacy & Tracking', 'neuroon-search'); ?></h2>
        </div>
        <div class="neuroon-card-v2-body">
            <div class="neuroon-form-group-v2">
                <span class="neuroon-form-label-v2"><?php esc_html_e('Search service', 'neuroon-search'); ?></span>
                <div>
                    <span class="neuroon-badge-v2 neuroon-badge-v2--success">
                        <?php esc_html_e('Authorized', 'neuroon-search'); ?>
                    </span>
                    <p class="neuroon-form-help-v2">
                        <?php if (!empty($neuroon_data_consent_at)) : ?>
                            <?php
                            printf(
                                /* translators: %s: timestamp when the store was connected */
                                esc_html__('Recorded on %s. While the store is connected, Neuroon receives your catalogue and your shoppers’ searches. To stop it, disconnect the store.', 'neuroon-search'),
                                esc_html(neuroon_fecha_absoluta_desde_utc($neuroon_data_consent_at))
                            );
                            ?>
                        <?php else : ?>
                            <?php esc_html_e('While the store is connected, Neuroon receives your catalogue and your shoppers’ searches. To stop it, disconnect the store.', 'neuroon-search'); ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="neuroon_save_tracking_consent">
                <?php wp_nonce_field('neuroon_save_tracking_consent_action', 'neuroon_tracking_consent_nonce'); ?>

                <div class="neuroon-form-group-v2">
                    <span class="neuroon-form-label-v2" id="neuroon_tracking_row_label"><?php esc_html_e('Sales tracking', 'neuroon-search'); ?></span>
                    <fieldset class="neuroon-fieldset-reset" aria-labelledby="neuroon_tracking_row_label">
                        <label class="neuroon-consent-label" for="neuroon_tracking_consent_toggle">
                            <input type="checkbox" name="neuroon_tracking_consent" id="neuroon_tracking_consent_toggle"
                                   value="1" aria-describedby="neuroon_tracking_consent_help"
                                   <?php checked($neuroon_tracking_consent); ?> />
                            <span>
                                <strong><?php esc_html_e('Show which sales came from search', 'neuroon-search'); ?></strong>
                            </span>
                        </label>
                        <p class="neuroon-form-help-v2" id="neuroon_tracking_consent_help">
                            <?php esc_html_e('It sets a cookie in your shoppers’ browsers (with a cookie banner, only when they allow statistics) and sends Neuroon the order number, its total and the products found with search. No names, emails or addresses.', 'neuroon-search'); ?>
                        </p>
                        <?php if ($neuroon_tracking_consent && !empty($neuroon_tracking_consent_at)) : ?>
                            <p class="neuroon-form-help-v2">
                                <?php
                                printf(
                                    /* translators: %s: timestamp when consent was granted */
                                    esc_html__('Last updated %s.', 'neuroon-search'),
                                    esc_html(neuroon_fecha_absoluta_desde_utc($neuroon_tracking_consent_at))
                                );
                                ?>
                            </p>
                        <?php endif; ?>
                        <div class="neuroon-mt-lg">
                            <button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--primary">
                                <?php esc_html_e('Save tracking preference', 'neuroon-search'); ?>
                            </button>
                        </div>
                    </fieldset>
                </div>
            </form>

            <?php if (class_exists('\Neuroon\Connector\Connector')) : ?>
                <div class="neuroon-mt-lg">
                <hr class="neuroon-privacy-separator" />
                <div class="neuroon-form-group-v2">
                    <span class="neuroon-form-label-v2"><?php esc_html_e('Customer data', 'neuroon-search'); ?></span>
                    <div>
                        <?php if (\Neuroon\Connector\Connector::consent()->merchant()->is_on()) : ?>
                            <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('On', 'neuroon-search'); ?></span>
                            <p class="neuroon-form-help-v2">
                                <?php
                                printf(
                                    /* translators: %s: timestamp when the merchant accepted sharing customer data */
                                    esc_html__('Shared with Neuroon since %s.', 'neuroon-search'),
                                    esc_html(neuroon_fecha_absoluta_desde_utc((string) \Neuroon\Connector\Connector::consent()->merchant()->accepted_at()))
                                );
                                ?>
                            </p>
                        <?php else : ?>
                            <span class="neuroon-badge-v2 neuroon-badge-v2--neutral"><?php echo esc_html_x('Off', 'state of the customer data switch when it is off', 'neuroon-search'); ?></span>
                            <p class="neuroon-form-help-v2"><?php esc_html_e('Your orders and your customers’ sign-ins stay in your store. Only some Neuroon features need them, such as Neuroon Mail.', 'neuroon-search'); ?></p>
                        <?php endif; ?>
                        <p><a class="neuroon-link-alone" href="<?php echo esc_url(\Neuroon\Connector\Admin\Menu::customer_data_url(\Neuroon\Connector\Admin\Menu::SEARCH)); ?>"><?php esc_html_e('Manage on the connection screen ›', 'neuroon-search'); ?></a></p>
                    </div>
                </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ================================
         SYNC FIELDS CONFIGURATION (v3.0.0)
         ================================ -->
    <?php
    // Note: wc_description removed - description now sent automatically on first sync only
    $neuroon_sync_fields = get_option('neuroon_sync_fields', array(
        'name' => true,
        'price' => true,
        'stock' => true,
        'image' => true,
        'url' => true,
        'category' => true,
        'rating' => true,
        'review_count' => true,
    ));
    ?>
    <div class="neuroon-card-v2">
        <div class="neuroon-card-v2-header">
            <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('list-checks') ); ?> <?php esc_html_e('Fields to Send', 'neuroon-search'); ?></h2>
        </div>
        <div class="neuroon-card-v2-body">
            <p class="neuroon-mt-0"><?php esc_html_e('Select which WooCommerce data to send to Neuroon:', 'neuroon-search'); ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="neuroon_save_sync_fields">
                <?php wp_nonce_field('neuroon_save_sync_fields_action', 'neuroon_sync_fields_nonce'); ?>

                <div class="neuroon-sync-fields-grid" role="group" aria-label="<?php esc_attr_e('Fields to sync', 'neuroon-search'); ?>">
                    <label>
                        <input type="checkbox" name="sync_fields[name]" value="1" <?php checked(!empty($neuroon_sync_fields['name'])); ?>>
                        <strong><?php esc_html_e('Product name', 'neuroon-search'); ?></strong>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[price]" value="1" <?php checked(!empty($neuroon_sync_fields['price'])); ?>>
                        <strong><?php esc_html_e('Price', 'neuroon-search'); ?></strong>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[stock]" value="1" <?php checked(!empty($neuroon_sync_fields['stock'])); ?>>
                        <strong><?php esc_html_e('Stock', 'neuroon-search'); ?></strong>
                        <span class="description"><?php esc_html_e('(quantity or status)', 'neuroon-search'); ?></span>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[image]" value="1" <?php checked(!empty($neuroon_sync_fields['image'])); ?>>
                        <strong><?php esc_html_e('Main image', 'neuroon-search'); ?></strong>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[url]" value="1" <?php checked(!empty($neuroon_sync_fields['url'])); ?>>
                        <strong><?php esc_html_e('Product URL', 'neuroon-search'); ?></strong>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[category]" value="1" <?php checked(!empty($neuroon_sync_fields['category'])); ?>>
                        <strong><?php esc_html_e('Main category', 'neuroon-search'); ?></strong>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[rating]" value="1" <?php checked(!empty($neuroon_sync_fields['rating'])); ?>>
                        <strong><?php esc_html_e('Rating', 'neuroon-search'); ?></strong>
                        <span class="description"><?php esc_html_e('(0-5 stars)', 'neuroon-search'); ?></span>
                    </label>
                    <label>
                        <input type="checkbox" name="sync_fields[review_count]" value="1" <?php checked(!empty($neuroon_sync_fields['review_count'])); ?>>
                        <strong><?php esc_html_e('Number of reviews', 'neuroon-search'); ?></strong>
                    </label>
                </div>

                <!-- Description info (v3.1.0) -->
                <div class="neuroon-card-v2 neuroon-settings-box neuroon-settings-box--highlight">
                    <p><strong><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info') ); ?> <?php esc_html_e('About descriptions', 'neuroon-search'); ?></strong></p>
                    <p>
                        <?php esc_html_e('The WooCommerce description is sent automatically when you first send a product. After that, descriptions are managed from the Neuroon control panel where you can optimize them for semantic search.', 'neuroon-search'); ?>
                    </p>
                </div>

                <div class="neuroon-mt-lg">
                    <button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--primary">
                        <?php esc_html_e('Save field configuration', 'neuroon-search'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================================
         AUTO-SYNC CONFIGURATION (v3.4.0)
         ================================ -->
    <?php
    $neuroon_autosync_enabled = get_option('neuroon_autosync_enabled', true);
    $neuroon_autosync_interval = (int) get_option('neuroon_autosync_interval', 5);
    if ($neuroon_autosync_interval < 5 || $neuroon_autosync_interval > 60 || $neuroon_autosync_interval % 5 !== 0) {
        $neuroon_autosync_interval = 5;
    }

    // Get last sync information
    $neuroon_last_sync_time = get_option('neuroon_last_sync_time', null);
    $neuroon_last_sync_stats = get_transient('neuroon_last_autosync_stats');
    ?>
    <div class="neuroon-card-v2">
        <div class="neuroon-card-v2-header">
            <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?> <?php esc_html_e('Automatic Sending', 'neuroon-search'); ?></h2>
        </div>
        <div class="neuroon-card-v2-body">
            <p class="neuroon-mt-0"><?php esc_html_e('Configure automatic sending of pending products to Neuroon:', 'neuroon-search'); ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="neuroon_save_autosync_settings">
                <?php wp_nonce_field('neuroon_save_autosync_settings_action', 'neuroon_autosync_nonce'); ?>

                <div class="neuroon-form-group-v2" id="neuroon-autosync-settings">
                    <label class="neuroon-form-label-v2"><?php esc_html_e('Status', 'neuroon-search'); ?></label>
                    <div>
                        <label class="neuroon-toggle-v2">
                            <input type="checkbox" name="autosync_enabled" value="1" class="neuroon-toggle-v2-input" role="switch" aria-checked="<?php echo esc_attr($neuroon_autosync_enabled ? 'true' : 'false'); ?>" <?php checked($neuroon_autosync_enabled); ?>>
                            <span class="neuroon-toggle-v2-slider"></span>
                            <span class="neuroon-toggle-v2-label">
                                <?php echo $neuroon_autosync_enabled
                                    ? esc_html__('Enabled', 'neuroon-search')
                                    : esc_html__('Disabled', 'neuroon-search'); ?>
                            </span>
                        </label>
                        <p class="neuroon-form-help-v2">
                            <?php esc_html_e('When enabled, pending products are automatically sent.', 'neuroon-search'); ?>
                        </p>
                    </div>
                </div>
                <div class="neuroon-form-group-v2 neuroon-autosync-interval-row<?php echo esc_attr($neuroon_autosync_enabled ? '' : ' neuroon-disabled-v2'); ?>">
                    <label class="neuroon-form-label-v2" for="autosync_interval"><?php esc_html_e('Interval', 'neuroon-search'); ?></label>
                    <div>
                        <select name="autosync_interval" id="autosync_interval" class="neuroon-select-v2 neuroon-select-v2--md" <?php disabled(!$neuroon_autosync_enabled); ?>>
                            <?php for ($neuroon_i = 5; $neuroon_i <= 60; $neuroon_i += 5) : ?>
                                <option value="<?php echo esc_attr($neuroon_i); ?>" <?php selected($neuroon_autosync_interval, $neuroon_i); ?>>
                                    <?php
                                    if ($neuroon_i === 60) {
                                        esc_html_e('1 hour', 'neuroon-search');
                                    } else {
                                        /* translators: %d: number of minutes */
                                        printf(esc_html(_n('%d minute', '%d minutes', intval($neuroon_i), 'neuroon-search')), intval($neuroon_i));
                                    }
                                    ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <p class="neuroon-form-help-v2">
                            <?php esc_html_e('How often automatic sending runs.', 'neuroon-search'); ?>
                        </p>
                    </div>
                </div>
                <div class="neuroon-form-group-v2">
                    <span class="neuroon-form-label-v2"><?php esc_html_e('Last sending', 'neuroon-search'); ?></span>
                    <div>
                        <?php if ($neuroon_last_sync_time) : ?>
                            <?php
                            $neuroon_last_sync_timestamp = strtotime($neuroon_last_sync_time);
                            ?>
                            <span class="neuroon-last-sync-time">
                                <?php echo wp_kses( neuroon_fecha_relativa($neuroon_last_sync_timestamp), neuroon_admin_allowed_html() ); ?>
                            </span>
                            <?php if ($neuroon_last_sync_stats) : ?>
                                <br>
                                <span class="neuroon-sync-stats neuroon-form-help-v2">
                                    <?php
                                    $neuroon_sent_count = isset($neuroon_last_sync_stats['synced']) ? (int) $neuroon_last_sync_stats['synced'] : 0;
                                    $neuroon_failed_count = isset($neuroon_last_sync_stats['failed']) ? (int) $neuroon_last_sync_stats['failed'] : 0;
                                    echo esc_html(sprintf(
                                        /* translators: 1: products sent phrase, 2: errors phrase */
                                        __('%1$s, %2$s', 'neuroon-search'),
                                        /* translators: %s: number of products sent */
                                        sprintf(_n('%s product sent', '%s products sent', $neuroon_sent_count, 'neuroon-search'), number_format_i18n($neuroon_sent_count)),
                                        /* translators: %s: number of failed products */
                                        sprintf(_n('%s error', '%s errors', $neuroon_failed_count, 'neuroon-search'), number_format_i18n($neuroon_failed_count))
                                    ));
                                    ?>
                                </span>
                            <?php endif; ?>
                        <?php else : ?>
                            <span class="neuroon-no-sync">
                                <?php esc_html_e('Never executed', 'neuroon-search'); ?>
                            </span>
                            <p class="neuroon-form-help-v2">
                                <?php esc_html_e('Automatic sending will run when there are pending products.', 'neuroon-search'); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="neuroon-form-group-v2 neuroon-autosync-batch-row<?php echo esc_attr($neuroon_autosync_enabled ? '' : ' neuroon-disabled-v2'); ?>">
                    <label class="neuroon-form-label-v2" for="neuroon_batch_size"><?php esc_html_e('Batch size', 'neuroon-search'); ?></label>
                    <div>
                        <input type="number" name="neuroon_batch_size" id="neuroon_batch_size"
                               value="<?php echo esc_attr(Neuroon_Constants::get_batch_size()); ?>"
                               min="10" max="500" step="10" class="neuroon-input-v2 neuroon-input-v2--md"
                               aria-describedby="neuroon-batch-size-help">
                        <p id="neuroon-batch-size-help" class="neuroon-form-help-v2">
                            <?php esc_html_e('Products per API request (10-500). Higher values are faster but consume more memory.', 'neuroon-search'); ?>
                        </p>
                    </div>
                </div>

                <div class="neuroon-mt-lg">
                    <button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--primary">
                        <?php esc_html_e('Save auto-sync settings', 'neuroon-search'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php
    wp_add_inline_script('neuroon-common', '
        jQuery(document).ready(function($) {
            $("input[name=\\"autosync_enabled\\"]").on("change", function() {
                var isEnabled = $(this).is(":checked");
                $(this).attr("aria-checked", isEnabled ? "true" : "false");
                var $intervalRow = $(".neuroon-autosync-interval-row");
                var $batchRow = $(".neuroon-autosync-batch-row");
                var $intervalSelect = $("#autosync_interval");
                var $batchInput = $("#neuroon_batch_size");
                var $toggleLabel = $(this).siblings(".neuroon-toggle-v2-label");

                $intervalRow.css("opacity", isEnabled ? 1 : 0.5);
                $batchRow.css("opacity", isEnabled ? 1 : 0.5);
                $intervalSelect.prop("disabled", !isEnabled);
                $batchInput.prop("disabled", !isEnabled);
                $toggleLabel.text(isEnabled
                    ? "' . esc_js(__('Enabled', 'neuroon-search')) . '"
                    : "' . esc_js(__('Disabled', 'neuroon-search')) . '");
            });
        });
    ');
    ?>

<?php else : ?>
    <!-- ================================
         NOT CONNECTED STATE
         ================================ -->

    <?php if ($neuroon_credential_broken) : ?>
        <div id="neuroon-credential-recovery" class="neuroon-notice-v2 neuroon-notice-v2--error" role="alert">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
            <div class="neuroon-notice-v2-content">
                <p>
                    <strong><?php esc_html_e('Your API Key could not be read', 'neuroon-search'); ?></strong>
                </p>
                <p>
                    <?php esc_html_e('This happens when the WordPress security keys (AUTH_KEY salts) change — typically after migrating to a new server or rebuilding the site. Your settings and synchronised products are intact; only the stored key became unreadable.', 'neuroon-search'); ?>
                </p>
                <p>
                    <?php esc_html_e('Enter your API Key below to restore the connection. You do not need to reinstall the plugin.', 'neuroon-search'); ?>
                </p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="neuroon-inline">
                    <input type="hidden" name="action" value="neuroon_unverify">
                    <?php wp_nonce_field('neuroon_unverify_action', 'neuroon_unverify_nonce'); ?>
                    <input type="hidden" name="neuroon_disconnect" value="1">
                    <button type="submit" name="neuroon_unverify" class="neuroon-btn-v2 neuroon-btn-v2--danger neuroon-btn-v2--sm" id="neuroon-disconnect-btn">
                        <?php esc_html_e('Disconnect this store instead', 'neuroon-search'); ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Onboarding Breadcrumb (A.1.4 - v3.7.0) -->
    <?php if ($neuroon_revoked_from_panel) : ?>
        <div id="neuroon-credential-revoked" class="neuroon-notice-v2 neuroon-notice-v2--error" role="alert">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
            <div class="neuroon-notice-v2-content">
                <p>
                    <strong><?php esc_html_e('The key of this store is no longer valid (revoked or expired)', 'neuroon-search'); ?></strong>
                </p>
                <p>
                    <?php esc_html_e('Neuroon no longer accepts this key, so the store is disconnected here and synchronisation has stopped. Reconnect the store to resume it.', 'neuroon-search'); ?>
                </p>
            </div>
        </div>
    <?php endif; ?>
    <?php if (neuroon_connector_has_connect_block() && !Neuroon_Verification::should_show_wizard()) : ?>
        <div class="neuroon-card-v2">
            <div class="neuroon-card-v2-header">
                <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('plug') ); ?> <?php echo esc_html($neuroon_revoked_from_panel ? __('Reconnect to Neuroon', 'neuroon-search') : __('Connect to Neuroon', 'neuroon-search')); ?></h2>
            </div>
            <div class="neuroon-card-v2-body">
                <?php \Neuroon\Connector\Connector::admin()->render_connect_block(); ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!neuroon_connector_has_connect_block()) : ?>
    <div class="neuroon-onboarding-breadcrumb neuroon-onboarding-breadcrumb-v2">
        <div class="neuroon-step neuroon-step-v2 is-completed">
            <span class="neuroon-step-icon neuroon-step-icon-v2"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('check') ); ?></span>
            <span class="neuroon-step-label neuroon-step-label-v2"><?php esc_html_e('Install Plugin', 'neuroon-search'); ?></span>
            <span class="screen-reader-text"><?php esc_html_e('(completed)', 'neuroon-search'); ?></span>
        </div>
        <div class="neuroon-step-connector neuroon-step-connector-v2"></div>
        <div class="neuroon-step neuroon-step-v2 is-current" aria-current="step">
            <span class="neuroon-step-number neuroon-step-number-v2">2</span>
            <span class="neuroon-step-label neuroon-step-label-v2"><?php esc_html_e('Connect API', 'neuroon-search'); ?></span>
            <span class="screen-reader-text"><?php esc_html_e('(current step)', 'neuroon-search'); ?></span>
        </div>
        <div class="neuroon-step-connector neuroon-step-connector-v2"></div>
        <div class="neuroon-step neuroon-step-v2 is-pending">
            <span class="neuroon-step-number neuroon-step-number-v2">3</span>
            <span class="neuroon-step-label neuroon-step-label-v2"><?php esc_html_e('Send products', 'neuroon-search'); ?></span>
            <span class="screen-reader-text"><?php esc_html_e('(not started)', 'neuroon-search'); ?></span>
        </div>
    </div>

    <div class="neuroon-card-v2">
        <div class="neuroon-card-v2-header">
            <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('plug') ); ?> <?php echo esc_html($neuroon_revoked_from_panel ? __('Reconnect to Neuroon', 'neuroon-search') : __('Connect to Neuroon', 'neuroon-search')); ?></h2>
        </div>
        <div class="neuroon-card-v2-body">
            <p class="neuroon-mt-0"><?php esc_html_e('Enter your API Key to enable Neuroon semantic search in your store.', 'neuroon-search'); ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="neuroon_verify">
                <?php wp_nonce_field('neuroon_verify_action', 'neuroon_verify_nonce'); ?>

                <div class="neuroon-form-group-v2">
                    <label class="neuroon-form-label-v2" for="neuroon_api_key"><?php esc_html_e('API Key', 'neuroon-search'); ?></label>
                    <div>
                        <?php if (!empty($neuroon_api_key)) : ?>
                            <div id="neuroon-api-key-error" class="neuroon-notice-v2 neuroon-notice-v2--error" role="alert">
                                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
                                <div class="neuroon-notice-v2-content">
                                    <p>
                                        <strong><?php esc_html_e('Connection lost', 'neuroon-search'); ?></strong>
                                    </p>
                                    <p>
                                        <?php esc_html_e('The store no longer exists in Neuroon or the API Key is invalid. You can retry with the same key or enter a new one.', 'neuroon-search'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="neuroon-retry-actions">
                                <button type="submit" name="neuroon_use_existing_key" value="1" class="neuroon-btn-v2 neuroon-btn-v2--primary">
                                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                                    <?php esc_html_e('Retry with current key', 'neuroon-search'); ?>
                                </button>
                                <button type="button" id="neuroon-show-new-key" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm" aria-expanded="false" aria-controls="neuroon-new-key-section">
                                    <?php esc_html_e('Use a different API Key', 'neuroon-search'); ?>
                                </button>
                            </div>
                            <div id="neuroon-new-key-section" class="neuroon-hidden neuroon-mt-md">
                                <input type="text" id="neuroon_api_key" name="neuroon_api_key"
                                       placeholder="sk_xxxxxxxxxxxxxxxxxxxxxxxxxx"
                                       class="neuroon-input-v2 neuroon-w-full"
                                       aria-label="<?php esc_attr_e('New API Key', 'neuroon-search'); ?>">
                                <button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-mt-sm">
                                    <?php esc_html_e('Connect with new key', 'neuroon-search'); ?>
                                </button>
                            </div>
                        <?php else : ?>
                            <input type="text" id="neuroon_api_key" name="neuroon_api_key"
                                   value="" class="neuroon-input-v2"
                                   placeholder="sk_xxxxxxxxxxxxxxxxxxxxxxxxxx" required
                                   aria-describedby="neuroon-api-key-help"
                                   aria-required="true">
                            <p id="neuroon-api-key-help" class="neuroon-form-help-v2">
                                <?php esc_html_e('Your API Key starts with "sk_". You can find it in your Neuroon dashboard.', 'neuroon-search'); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="neuroon-form-group-v2">
                    <label class="neuroon-form-label-v2"><?php esc_html_e('Current domain', 'neuroon-search'); ?></label>
                    <div>
                        <code><?php echo esc_html(get_site_url()); ?></code>
                        <p class="neuroon-form-help-v2">
                            <?php esc_html_e('This domain must match your store configured in Neuroon.', 'neuroon-search'); ?>
                        </p>
                    </div>
                </div>

                <?php if (empty($neuroon_api_key) && ! get_option('neuroon_data_processing_consent')) : ?>
                <fieldset class="neuroon-form-group-v2 neuroon-consent-fieldset">
                    <legend class="neuroon-form-label-v2"><?php esc_html_e('Data processing consent', 'neuroon-search'); ?></legend>

                    <label class="neuroon-consent-label" for="neuroon_data_consent">
                        <input type="checkbox" name="neuroon_data_consent" id="neuroon_data_consent"
                               value="1" required aria-required="true" />
                        <span>
                            <?php
                            printf(
                                /* translators: 1: Privacy Policy link, 2: Terms of Service link */
                                esc_html__('I authorize Neuroon to receive product data and search queries from this site for indexing and search. See %1$s and %2$s.', 'neuroon-search'),
                                '<a href="https://neuroon.ai/privacy" target="_blank" rel="noopener">' . esc_html__('Privacy Policy', 'neuroon-search') . '</a>',
                                '<a href="https://neuroon.ai/terms" target="_blank" rel="noopener">' . esc_html__('Terms of Service', 'neuroon-search') . '</a>'
                            );
                            ?>
                            <span class="neuroon-required" aria-hidden="true">*</span>
                        </span>
                    </label>

                    <label class="neuroon-consent-label" for="neuroon_tracking_consent">
                        <input type="checkbox" name="neuroon_tracking_consent" id="neuroon_tracking_consent"
                               value="1" />
                        <span>
                            <?php esc_html_e('Enable sales tracking on visitor browsers (optional). When enabled, a small cookie tracks search-to-purchase sales in your dashboard. You can change this anytime in Settings.', 'neuroon-search'); ?>
                        </span>
                    </label>
                </fieldset>
                <?php endif; ?>

                <div class="neuroon-mt-lg">
                    <button type="submit" name="neuroon_verify" class="neuroon-btn-v2 neuroon-btn-v2--primary">
                        <?php esc_html_e('Connect to Neuroon', 'neuroon-search'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php endif; ?>

    <!-- Help Section: Steps -->
    <div class="neuroon-card-v2">
        <div class="neuroon-card-v2-header">
            <h2 class="neuroon-card-v2-title"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('key') ); ?> <?php esc_html_e('How to get your API Key', 'neuroon-search'); ?></h2>
        </div>
        <div class="neuroon-card-v2-body">
            <ol>
                <li>
                    <strong><?php esc_html_e('Go to your Neuroon account', 'neuroon-search'); ?></strong><br>
                    <span class="description"><?php esc_html_e('Log in to your Neuroon account', 'neuroon-search'); ?></span>
                </li>
                <li>
                    <strong><?php esc_html_e('Create or select your store', 'neuroon-search'); ?></strong><br>
                    <span class="description"><?php esc_html_e('Go to store settings', 'neuroon-search'); ?></span>
                </li>
                <li>
                    <strong><?php esc_html_e('Copy the API Key', 'neuroon-search'); ?></strong><br>
                    <span class="description"><?php esc_html_e('You will find it in the integrations section', 'neuroon-search'); ?></span>
                </li>
            </ol>
        </div>
    </div>
<?php endif; ?>

<?php
wp_add_inline_script('neuroon-common', "
document.addEventListener('DOMContentLoaded', function() {
    function setFormBusy(form) {
        var btn = form.querySelector('button[type=\"submit\"], input[type=\"submit\"]');
        if (btn) {
            btn.disabled = true;
            btn.classList.add('is-loading');
            form.setAttribute('aria-busy', 'true');
            if (btn.tagName === 'INPUT') {
                btn.dataset.originalText = btn.value;
                btn.value = btn.value + '...';
            }
        }
    }

    document.querySelectorAll('.neuroon-card-v2 form').forEach(function(form) {
        form.addEventListener('submit', function(event) {
            var submittedForm = this;
            setTimeout(function() {
                if (!event.defaultPrevented) {
                    setFormBusy(submittedForm);
                }
            }, 0);
        });
    });

    // Task 3: Unobtrusive handler for 'Use different API Key' button
    var showNewKeyBtn = document.getElementById('neuroon-show-new-key');
    if (showNewKeyBtn) {
        showNewKeyBtn.addEventListener('click', function() {
            var section = document.getElementById('neuroon-new-key-section');
            if (section) {
                section.classList.remove('neuroon-hidden');
                this.classList.add('neuroon-hidden');
                this.setAttribute('aria-expanded', 'true');
                var input = document.getElementById('neuroon_api_key');
                if (input) input.focus();
            }
        });
    }

    var disconnectBtn = document.getElementById('neuroon-disconnect-btn');
    if (disconnectBtn) {
        disconnectBtn.closest('form').addEventListener('submit', function(e) {
            e.preventDefault();
            var form = this;
            if (window.NeuroonConfirm) {
                NeuroonConfirm({
                    title: '" . esc_js(__('Disconnect from Neuroon', 'neuroon-search')) . "',
                    message: '" . esc_js(__('Your synced product data will be preserved for future reconnection. The search widget will stop working until you reconnect.', 'neuroon-search')) . "',
                    confirmText: '" . esc_js(__('Disconnect', 'neuroon-search')) . "',
                    cancelText: '" . esc_js(__('Cancel', 'neuroon-search')) . "',
                    danger: true,
                    onConfirm: function() { setFormBusy(form); form.submit(); }
                });
            } else {
                if (confirm('" . esc_js(__('Disconnect from Neuroon?', 'neuroon-search')) . "')) {
                    setFormBusy(form);
                    form.submit();
                }
            }
        });
    }
});
");
?>

<!-- Quick Links -->
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h2 class="neuroon-card-v2-title"><?php esc_html_e('Useful links', 'neuroon-search'); ?></h2>
    </div>
    <div class="neuroon-card-v2-body">
        <ul>
            <li>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('book-open') ); ?>
                <a href="https://docs.neuroon.ai" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Documentation', 'neuroon-search'); ?>
                    <span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
                </a>
            </li>
            <li>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('help-circle') ); ?>
                <a href="mailto:soporte@neuroon.ai">
                    <?php esc_html_e('Support', 'neuroon-search'); ?>
                </a>
            </li>
            <li>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('layout') ); ?>
                <a href="<?php echo esc_url( neuroon_panel_url( '/dashboard', neuroon_get_api_url() ) ); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Control panel', 'neuroon-search'); ?>
                    <span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
                </a>
            </li>
        </ul>

        <p class="description">
            <?php printf(
                /* translators: %s: plugin version */
                esc_html__('Neuroon Search v%s', 'neuroon-search'),
                esc_html(NEUROON_VERSION)
            ); ?>
        </p>
    </div>
</div>
