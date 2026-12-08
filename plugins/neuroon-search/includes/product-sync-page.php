<?php
/**
 * Product Sync Admin Page Template
 *
 * WordPress-native design using standard WP admin classes.
 * No DataTables - uses native WordPress table styling.
 * v3.1.0 - Description editor removed (managed in Neuroon Dashboard)
 *
 * @package Neuroon_Search
 * @version 3.1.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

$neuroon_send_blocked = Neuroon_Landing_Card::lacks_gem();

if (!function_exists('neuroon_sync_error_catalog')) {
    function neuroon_sync_error_catalog() {
        return array(
            'product_data' => array(
                __('Neuroon did not accept this product. Check its data in WooCommerce and try again.', 'neuroon-search'),
                __('Product data was unavailable when building the sync payload.', 'neuroon-search'),
                __('No valid products to sync.', 'neuroon-search'),
            ),
            'reconnect' => array(
                __('Your shop no longer exists or the API Key is invalid. The plugin has been disconnected. Please verify your domain again.', 'neuroon-search'),
                __('Your shop no longer exists or the API Key is invalid. Please verify your domain again.', 'neuroon-search'),
                __('Could not retrieve your shop settings. Check your connection and try refreshing the page.', 'neuroon-search'),
            ),
            'rate_limited' => array(
                /* translators: %d: number of seconds to wait before retrying */
                __('Too many requests. Please wait %d seconds and try again.', 'neuroon-search'),
                __('Too many requests. Please try again later.', 'neuroon-search'),
                /* translators: %d: HTTP status code returned by the API */
                __('Neuroon API temporarily unavailable (HTTP %d). Retrying...', 'neuroon-search'),
            ),
            'retry_later' => array(
                __('Could not send products to Neuroon. Please try again.', 'neuroon-search'),
                __('Neuroon API returned an unexpected response (could not parse JSON). Please try again.', 'neuroon-search'),
                __('Sync response did not confirm indexing; will retry.', 'neuroon-search'),
                __('Max delete attempts reached. Product may still exist in Neuroon.', 'neuroon-search'),
            ),
        );
    }
}

if (!function_exists('neuroon_sync_error_matches_catalog_entry')) {
    function neuroon_sync_error_matches_catalog_entry($message, $entry) {
        $literals = array_map(
            function ($fragment) {
                return preg_quote($fragment, '/');
            },
            preg_split('/%\d*\$?[ds]/', (string) $entry)
        );

        return preg_match('/^' . implode('.+', $literals) . '$/u', $message) === 1;
    }
}

if (!function_exists('neuroon_sync_error_action_key')) {
    function neuroon_sync_error_action_key($error_message, $catalog = null) {
        $message = trim((string) $error_message);

        if ($message === '') {
            return 'generic';
        }

        if (preg_match('/^\[neuroon:([a-z_]+)\]/', $message, $stable_key) === 1) {
            return $stable_key[1];
        }

        if (preg_match('/^cURL error \d+/i', $message) === 1) {
            return 'network';
        }

        $catalog = is_array($catalog) ? $catalog : neuroon_sync_error_catalog();

        foreach ($catalog as $key => $entries) {
            foreach ((array) $entries as $entry) {
                if (neuroon_sync_error_matches_catalog_entry($message, $entry)) {
                    return $key;
                }
            }
        }

        return 'generic';
    }
}

if (!function_exists('neuroon_sync_error_suggested_action')) {
    function neuroon_sync_error_suggested_action($error_message, $catalog = null) {
        switch (neuroon_sync_error_action_key($error_message, $catalog)) {
            case 'quota':
                return __('Upgrade your plan in Neuroon Dashboard.', 'neuroon-search');
            case 'rate_limited':
                return __('Wait a few minutes and retry.', 'neuroon-search');
            case 'network':
                return __('Check your internet connection.', 'neuroon-search');
            case 'product_data':
                return __('Check the product data in WooCommerce.', 'neuroon-search');
            case 'reconnect':
                return __('Reconnect your store in Settings.', 'neuroon-search');
        }

        return __('Click retry or contact support.', 'neuroon-search');
    }
}

if (!function_exists('neuroon_sync_error_display_message')) {
    function neuroon_sync_error_display_message($error_message) {
        return trim(preg_replace('/^\[neuroon:[a-z_]+\]\s*/', '', (string) $error_message));
    }
}
?>
<h2 class="screen-reader-text"><?php esc_html_e('Products', 'neuroon-search'); ?></h2>
<?php
if (!class_exists('WooCommerce')) {
    ?>
    <div class="neuroon-notice-v2 neuroon-notice-v2--warning">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
        <div class="neuroon-notice-v2-content">
            <p>
                <strong><?php esc_html_e('WooCommerce required', 'neuroon-search'); ?></strong> -
                <?php esc_html_e('Products feature requires WooCommerce to be active.', 'neuroon-search'); ?>
            </p>
        </div>
    </div>
    <?php
    return;
}

$neuroon_verified = get_option('neuroon_verified', false);
if (!$neuroon_verified) {
    ?>
    <div class="neuroon-notice-v2 neuroon-notice-v2--warning">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('lock') ); ?>
        <div class="neuroon-notice-v2-content">
            <p>
                <strong><?php esc_html_e('Connection required', 'neuroon-search'); ?></strong> -
                <?php esc_html_e('Connect your store with Neuroon before sending products.', 'neuroon-search'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=config')); ?>"
                    class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm neuroon-ml-md">
                    <?php esc_html_e('Connect now', 'neuroon-search'); ?>
                </a>
            </p>
        </div>
    </div>
    <?php
    return;
}

Neuroon_Verification::render_onboarding_tip('products', __('Send your WooCommerce products to Neuroon to enable AI-powered search. Select a stat card to filter the table by that status.', 'neuroon-search'), 'package');

// ========================================
// REINSTALL DETECTION (v3.7.0 - Async)
$neuroon_reconciliation_done = get_option('neuroon_reconciliation_done', false);
$neuroon_reconciliation_discarded = get_option('neuroon_reconciliation_discarded', false);
$neuroon_skip_reconciliation_check = $neuroon_reconciliation_done || $neuroon_reconciliation_discarded;

// Pagination parameters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_current_page = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
$neuroon_per_page = 25;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_status_filter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_search_query = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_category_filter = isset($_GET['cat']) ? absint(wp_unslash($_GET['cat'])) : 0;

// Get products from database
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_orderby = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : 'last_sent';
$neuroon_order = (isset($_GET['order']) && strtolower(sanitize_key(wp_unslash($_GET['order']))) === 'asc') ? 'asc' : 'desc';
// phpcs:enable WordPress.Security.NonceVerification.Recommended
if (!in_array($neuroon_orderby, Neuroon_Sync_Display::SORTABLE, true)) {
    $neuroon_orderby = 'last_sent';
}
$neuroon_result = Neuroon_Product_Sync_DB::get_products_paginated($neuroon_current_page, $neuroon_per_page, $neuroon_status_filter, $neuroon_search_query, $neuroon_category_filter, $neuroon_orderby, $neuroon_order);
$neuroon_products = $neuroon_result['products'];
$neuroon_total_items = $neuroon_result['total'];
$neuroon_total_pages = ceil($neuroon_total_items / $neuroon_per_page);

// Get sync stats
$neuroon_sync_stats = Neuroon_Product_Sync_DB::get_sync_stats();
$neuroon_variation_stats = Neuroon_Product_Sync_DB::count_with_variations();
$neuroon_storefront_counts = Neuroon_Product_Sync_DB::count_storefront_syncable();
$neuroon_total_products = $neuroon_storefront_counts['products'];
$neuroon_total_variations = $neuroon_storefront_counts['variations'];
$neuroon_total_syncable = $neuroon_total_products + $neuroon_total_variations;

$neuroon_synced_count = isset($neuroon_sync_stats['synced']) ? intval($neuroon_sync_stats['synced']) : 0;
$neuroon_sent_count = isset($neuroon_sync_stats['sent']) ? intval($neuroon_sync_stats['sent']) : 0;
$neuroon_resending_count = isset($neuroon_sync_stats['queued_ever_sent']) ? intval($neuroon_sync_stats['queued_ever_sent']) : 0;
$neuroon_syncing_count = isset($neuroon_sync_stats['syncing']) ? intval($neuroon_sync_stats['syncing']) : 0;
$neuroon_error_count = intval($neuroon_sync_stats['error'] ?? 0) + intval($neuroon_sync_stats['failed'] ?? 0) + intval($neuroon_sync_stats['error_delete'] ?? 0);
$neuroon_changes_count = isset($neuroon_sync_stats['has_changes']) ? intval($neuroon_sync_stats['has_changes']) : 0;
$neuroon_pending_delete_count = isset($neuroon_sync_stats['pending_delete']) ? intval($neuroon_sync_stats['pending_delete']) : 0;
$neuroon_total_tracked = isset($neuroon_sync_stats['total']) ? intval($neuroon_sync_stats['total']) : 0;
$neuroon_untracked_count = Neuroon_Product_Sync_DB::count_untracked_syncable();
$neuroon_queued_rows = isset($neuroon_sync_stats['queued']) ? intval($neuroon_sync_stats['queued']) : 0;
$neuroon_pending_count = $neuroon_queued_rows + $neuroon_untracked_count;

// Variation breakdown for stats display
$neuroon_products_synced = isset($neuroon_variation_stats['products_synced']) ? intval($neuroon_variation_stats['products_synced']) : 0;
$neuroon_variations_synced = isset($neuroon_variation_stats['variations_synced']) ? intval($neuroon_variation_stats['variations_synced']) : 0;
$neuroon_products_sent = isset($neuroon_variation_stats['products_sent']) ? intval($neuroon_variation_stats['products_sent']) : 0;
$neuroon_variations_sent = isset($neuroon_variation_stats['variations_sent']) ? intval($neuroon_variation_stats['variations_sent']) : 0;
$neuroon_products_error = isset($neuroon_variation_stats['products_error']) ? intval($neuroon_variation_stats['products_error']) : 0;
$neuroon_variations_error = isset($neuroon_variation_stats['variations_error']) ? intval($neuroon_variation_stats['variations_error']) : 0;
$neuroon_products_changed = isset($neuroon_variation_stats['products_changed']) ? intval($neuroon_variation_stats['products_changed']) : 0;
$neuroon_variations_changed = isset($neuroon_variation_stats['variations_changed']) ? intval($neuroon_variation_stats['variations_changed']) : 0;

// Check for permanently failed products (3+ retry attempts)
$neuroon_permanently_failed_count = Neuroon_Product_Sync_Manager::get_permanently_failed_count();

$neuroon_ghost_ids = Neuroon_Product_Sync_DB::get_ghost_product_ids(500);
$neuroon_ghost_count = is_array($neuroon_ghost_ids) ? count($neuroon_ghost_ids) : 0;
$neuroon_sent_excess = max(0, $neuroon_synced_count - $neuroon_total_syncable);
?>

<!-- Permanently Failed Products Warning (v3.6.0) -->
<?php if ($neuroon_permanently_failed_count > 0): ?>
    <div class="neuroon-notice-v2 neuroon-notice-v2--error">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
        <div class="neuroon-notice-v2-content">
            <p>
                <strong><?php esc_html_e('Attention:', 'neuroon-search'); ?></strong>
                <?php printf(
                    /* translators: %d: number of products that have failed 3+ times and need manual review */
                    esc_html(_n(
                        '%d product has failed 3 or more times and requires manual review.',
                        '%d products have failed 3 or more times and require manual review.',
                        $neuroon_permanently_failed_count,
                        'neuroon-search'
                    )),
                    absint($neuroon_permanently_failed_count)
                ); ?>
                <a href="<?php echo esc_url(add_query_arg('status', 'ERROR')); ?>"
                    class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm neuroon-ml-md">
                    <?php esc_html_e('View products', 'neuroon-search'); ?>
                </a>
            </p>
        </div>
    </div>
<?php endif; ?>

<?php
$neuroon_circuit_open = get_transient('neuroon_autosync_circuit_open');
$neuroon_circuit_until = (int) get_option('_transient_timeout_neuroon_autosync_circuit_open', 0);
$neuroon_last_autosync_error = (string) get_option('neuroon_autosync_last_error', '');
$neuroon_last_autosync_error = preg_replace('/^\[neuroon:[a-z_]+\]\s*/', '', $neuroon_last_autosync_error);
$neuroon_consecutive_failures = (int) get_option('neuroon_autosync_consecutive_failures', 0);
if ($neuroon_circuit_open && !$neuroon_send_blocked): ?>
    <div class="neuroon-notice-v2 neuroon-notice-v2--error" id="neuroon-sending-paused">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('pause-circle') ); ?>
        <div class="neuroon-notice-v2-content">
            <p>
                <strong><?php esc_html_e('Automatic sending is paused.', 'neuroon-search'); ?></strong>
                <?php
                if ($neuroon_circuit_until > time()) {
                    printf(
                        /* translators: %s: local time of the next full automatic run */
                        esc_html__('The next full run is at %s.', 'neuroon-search'),
                        esc_html(wp_date(neuroon_time_only_format(), $neuroon_circuit_until))
                    );
                } else {
                    esc_html_e('The next full run happens within a few minutes.', 'neuroon-search');
                }
                ?>
                <?php esc_html_e('Meanwhile every run probes Neuroon with one product, and sending resumes on its own as soon as it is accepted.', 'neuroon-search'); ?>
            </p>
            <?php if ($neuroon_last_autosync_error !== '' && $neuroon_last_autosync_error !== 'unknown'): ?>
            <p class="neuroon-text-muted neuroon-text-sm">
                <strong><?php esc_html_e('Last failure:', 'neuroon-search'); ?></strong>
                <?php echo esc_html($neuroon_last_autosync_error); ?>
            </p>
            <?php endif; ?>
            <p>
                <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm" id="neuroon-retry-all-failed-notice" <?php disabled($neuroon_send_blocked); ?>>
                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                    <?php esc_html_e('Retry now', 'neuroon-search'); ?>
                </button>
            </p>
        </div>
    </div>
<?php elseif ($neuroon_consecutive_failures >= 3 && !$neuroon_send_blocked): ?>
    <div class="neuroon-notice-v2 neuroon-notice-v2--warning" id="neuroon-sending-struggling">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('clock') ); ?>
        <div class="neuroon-notice-v2-content">
            <p>
                <strong><?php esc_html_e('Automatic sending is struggling:', 'neuroon-search'); ?></strong>
                <?php printf(
                    /* translators: %d: number of consecutive automatic runs that failed */
                    esc_html__('the last %d automatic runs failed. The next attempt happens within a few minutes; if it keeps failing, sending pauses and you will read it here.', 'neuroon-search'),
                    absint($neuroon_consecutive_failures)
                ); ?>
            </p>
            <?php if ($neuroon_last_autosync_error !== '' && $neuroon_last_autosync_error !== 'unknown'): ?>
            <p class="neuroon-text-muted neuroon-text-sm">
                <strong><?php esc_html_e('Last failure:', 'neuroon-search'); ?></strong>
                <?php echo esc_html($neuroon_last_autosync_error); ?>
            </p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- First-time User Welcome CTA (A.2.1 - v3.7.0) -->
<?php if (Neuroon_Landing_Card::shows_first_send_welcome($neuroon_sync_stats, $neuroon_total_products, $neuroon_send_blocked)): ?>
    <div class="neuroon-first-sync-cta neuroon-first-sync-cta-v2">
        <div class="neuroon-first-sync-icon neuroon-first-sync-icon-v2">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('puzzle') ); ?>
        </div>
        <div class="neuroon-first-sync-content neuroon-first-sync-content-v2">
            <h3><?php esc_html_e('Welcome! Your store is connected.', 'neuroon-search'); ?></h3>
            <p>
                <?php printf(
                    /* translators: %d: number of products ready to send to Neuroon */
                    esc_html__('You have %d products ready to send to Neuroon.', 'neuroon-search'),
                    absint($neuroon_total_syncable)
                ); ?>
            </p>
            <button type="button" id="neuroon-sync-all-first"
                class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--lg" <?php disabled($neuroon_send_blocked); ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
                <?php esc_html_e('Send all products', 'neuroon-search'); ?>
            </button>
            <p class="description">
                <?php esc_html_e('This may take a few minutes depending on the number of products.', 'neuroon-search'); ?>
            </p>
        </div>
    </div>
<?php endif; ?>

<!-- Verification Banner (v3.7.0 - shown while checking reconciliation status) -->
<?php if (!$neuroon_skip_reconciliation_check): ?>
    <div id="neuroon-checking-banner" class="neuroon-checking-banner neuroon-checking-banner-v2">
        <div class="neuroon-checking-content neuroon-checking-content-v2">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw', 'neuroon-spin') ); ?>
            <span><?php esc_html_e('Checking status...', 'neuroon-search'); ?></span>
        </div>
    </div>
<?php endif; ?>

<!-- Reconciliation Banner (v3.2.0 - shown after reinstall, now hidden by default) -->
<?php if (!$neuroon_skip_reconciliation_check): ?>
    <div id="neuroon-reconciliation-banner"
        class="neuroon-reconciliation-banner neuroon-reconciliation-banner-v2 neuroon-hidden"
        role="region" aria-label="<?php esc_attr_e('Reconciliation', 'neuroon-search'); ?>" aria-live="polite">
        <div class="neuroon-reconciliation-content neuroon-reconciliation-content-v2">
            <div id="neuroon-reconciliation-initial" class="neuroon-reconciliation-initial-v2">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('cloud-check', 'neuroon-reconciliation-icon neuroon-reconciliation-icon-v2') ); ?>
                <div class="neuroon-reconciliation-text neuroon-reconciliation-text-v2">
                    <h3><?php esc_html_e('Restore products needed', 'neuroon-search'); ?></h3>
                    <p id="neuroon-reconciliation-products-text">
                        <?php esc_html_e('We detected products in your Neuroon account that are not registered locally.', 'neuroon-search'); ?>
                    </p>

                    <!-- A.3.3: Preview de reconciliación (v3.7.0) -->
                    <div class="neuroon-reconciliation-preview-v2">
                        <p>
                            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info') ); ?>
                            <?php esc_html_e('What will restore do?', 'neuroon-search'); ?>
                        </p>
                        <ul>
                            <li><?php esc_html_e('Will mark existing products as "Sent" in your local table', 'neuroon-search'); ?>
                            </li>
                            <li><?php esc_html_e('Will NOT re-upload or modify data in Neuroon', 'neuroon-search'); ?></li>
                            <li><?php esc_html_e('Will preserve all optimized descriptions', 'neuroon-search'); ?></li>
                        </ul>
                    </div>

                    <p class="neuroon-reconciliation-note neuroon-reconciliation-note-v2">
                        <?php esc_html_e('This usually happens after reinstalling the plugin.', 'neuroon-search'); ?></p>
                    <p class="neuroon-reconciliation-warning-v2">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
                        <?php esc_html_e('Automatic sending is paused until you complete or discard restore.', 'neuroon-search'); ?>
                    </p>
                </div>
                <div class="neuroon-reconciliation-actions neuroon-reconciliation-actions-v2">
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary" id="neuroon-start-reconciliation">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                        <?php esc_html_e('Start restore', 'neuroon-search'); ?>
                    </button>
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-discard-reconciliation">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('x-circle') ); ?>
                        <?php esc_html_e('Discard', 'neuroon-search'); ?>
                    </button>
                </div>
            </div>

            <div id="neuroon-reconciliation-progress" class="neuroon-reconciliation-progress-v2 neuroon-hidden">
                <div class="neuroon-reconciliation-progress-wrap neuroon-reconciliation-progress-wrap-v2">
                    <div class="neuroon-progress-v2-bar">
                        <div class="neuroon-progress-v2-fill" id="neuroon-reconciliation-progress-bar"
                            role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"
                            aria-label="<?php esc_attr_e('Reconciliation progress', 'neuroon-search'); ?>"></div>
                    </div>
                    <p class="neuroon-progress-text" id="neuroon-reconciliation-progress-text">
                        <?php esc_html_e('Starting restore...', 'neuroon-search'); ?>
                    </p>
                </div>
            </div>

            <div id="neuroon-reconciliation-result" class="neuroon-reconciliation-result-v2 neuroon-hidden">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('check-circle', 'neuroon-reconciliation-icon neuroon-reconciliation-icon-v2 is-success') ); ?>
                <div class="neuroon-reconciliation-text neuroon-reconciliation-text-v2">
                    <h3><?php esc_html_e('Restore completed', 'neuroon-search'); ?></h3>
                    <p id="neuroon-reconciliation-result-text"></p>
                </div>
                <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary" id="neuroon-reconciliation-close">
                    <?php esc_html_e('Got it', 'neuroon-search'); ?>
                </button>
            </div>

            <div id="neuroon-reconciliation-error" class="neuroon-reconciliation-error-v2 neuroon-hidden">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle', 'neuroon-reconciliation-icon neuroon-reconciliation-icon-v2 is-error') ); ?>
                <div class="neuroon-reconciliation-text neuroon-reconciliation-text-v2">
                    <h3><?php esc_html_e('Restore error', 'neuroon-search'); ?></h3>
                    <p id="neuroon-reconciliation-error-text"></p>
                </div>
                <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-reconciliation-retry">
                    <?php esc_html_e('Retry', 'neuroon-search'); ?>
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($neuroon_ghost_count > 0): ?>
    <div id="neuroon-ghost-banner"
        class="neuroon-reconciliation-banner neuroon-reconciliation-banner-v2"
        role="region" aria-label="<?php esc_attr_e('Deleted products pending cleanup', 'neuroon-search'); ?>" aria-live="polite"
        data-ghost-count="<?php echo esc_attr($neuroon_ghost_count); ?>">
        <div class="neuroon-reconciliation-content neuroon-reconciliation-content-v2">
            <div class="neuroon-reconciliation-initial-v2">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle', 'neuroon-reconciliation-icon neuroon-reconciliation-icon-v2 is-error') ); ?>
                <div class="neuroon-reconciliation-text neuroon-reconciliation-text-v2">
                    <h3><?php esc_html_e('Deleted products still visible in search', 'neuroon-search'); ?></h3>
                    <p id="neuroon-ghost-banner-text">
                        <?php
                        /* translators: %d: number of orphaned products visible in search */
                        $neuroon_ghost_msg = _n(
                            'There is %d product that no longer exists in your store but still appears when your customers search. Delete it to keep your search results clean.',
                            'There are %d products that no longer exist in your store but still appear when your customers search. Delete them to keep your search results clean.',
                            (int) $neuroon_ghost_count,
                            'neuroon-search'
                        );
                        printf(esc_html($neuroon_ghost_msg), (int) $neuroon_ghost_count);
                        ?>
                    </p>
                </div>
                <div class="neuroon-reconciliation-actions neuroon-reconciliation-actions-v2">
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline" id="neuroon-ghost-view" aria-expanded="false" aria-controls="neuroon-ghost-list">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('eye') ); ?>
                        <?php esc_html_e('View products', 'neuroon-search'); ?>
                    </button>
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary" id="neuroon-ghost-cleanup">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('trash-2') ); ?>
                        <?php
                        printf(
                            /* translators: %d: number of products to clean */
                            esc_html__('Delete %d product(s)', 'neuroon-search'),
                            (int) $neuroon_ghost_count
                        );
                        ?>
                    </button>
                </div>
            </div>
            <div id="neuroon-ghost-list" class="neuroon-ghost-list neuroon-hidden" role="region" aria-label="<?php esc_attr_e('List of products to delete', 'neuroon-search'); ?>" data-ghost-page="1" data-ghost-per-page="25">
                <?php
                $neuroon_ghost_page = 1;
                $neuroon_ghost_per_page = 25;
                $neuroon_ghost_details = Neuroon_Product_Sync_DB::get_ghost_product_details($neuroon_ghost_per_page, 0);
                $neuroon_ghost_total_pages = max(1, (int) ceil($neuroon_ghost_count / $neuroon_ghost_per_page));
                ?>
                <div class="neuroon-ghost-table-wrap">
                <table class="neuroon-ghost-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Product ID', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Type', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Last sent to Neuroon', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Previous status', 'neuroon-search'); ?></th>
                            <th scope="col" aria-label="<?php esc_attr_e('Actions', 'neuroon-search'); ?>"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ((array) $neuroon_ghost_details as $neuroon_ghost) : ?>
                            <tr data-ghost-id="<?php echo esc_attr($neuroon_ghost->product_id); ?>">
                                <td><?php echo esc_html('#' . $neuroon_ghost->product_id); ?></td>
                                <td><?php echo $neuroon_ghost->is_variation ? esc_html__('Variation', 'neuroon-search') : esc_html__('Product', 'neuroon-search'); ?></td>
                                <td><?php $neuroon_ghost_sent_at = $neuroon_ghost->last_synced_at ? neuroon_fecha_absoluta_desde_utc($neuroon_ghost->last_synced_at) : ''; echo $neuroon_ghost_sent_at ? esc_html($neuroon_ghost_sent_at) : '&mdash;'; ?></td>
                                <td><?php echo esc_html($neuroon_ghost->status); ?></td>
                                <td>
                                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-ghost-row-delete" data-ghost-id="<?php echo esc_attr($neuroon_ghost->product_id); ?>">
                                        <?php esc_html_e('Delete', 'neuroon-search'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <nav class="neuroon-ghost-pagination" aria-label="<?php esc_attr_e('Deleted products pagination', 'neuroon-search'); ?>" data-total-pages="<?php echo esc_attr($neuroon_ghost_total_pages); ?>" data-total-rows="<?php echo esc_attr($neuroon_ghost_count); ?>">
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-ghost-prev" disabled aria-label="<?php esc_attr_e('Previous page', 'neuroon-search'); ?>">
                        <?php esc_html_e('« Previous', 'neuroon-search'); ?>
                    </button>
                    <span class="neuroon-ghost-page-indicator" role="status" aria-live="polite">
                        <?php
                        printf(
                            /* translators: 1: current page, 2: total pages, 3: total rows */
                            esc_html__('Page %1$d of %2$d (%3$d products)', 'neuroon-search'),
                            (int) $neuroon_ghost_page,
                            (int) $neuroon_ghost_total_pages,
                            (int) $neuroon_ghost_count
                        );
                        ?>
                    </span>
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-ghost-next" <?php disabled($neuroon_ghost_total_pages <= 1); ?> aria-label="<?php esc_attr_e('Next page', 'neuroon-search'); ?>">
                        <?php esc_html_e('Next »', 'neuroon-search'); ?>
                    </button>
                </nav>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$neuroon_unpublished_total = Neuroon_Product_Sync_DB::get_unpublished_indexed_count();
if ($neuroon_unpublished_total > 0):
    $neuroon_unpublished_per_page = 25;
    $neuroon_unpublished_details = Neuroon_Product_Sync_DB::get_unpublished_indexed_details($neuroon_unpublished_per_page, 0);
    $neuroon_unpublished_pages = max(1, (int) ceil($neuroon_unpublished_total / $neuroon_unpublished_per_page));
?>
    <div id="neuroon-unpublished-banner" class="neuroon-reconciliation-banner neuroon-reconciliation-banner-v2" role="region" aria-label="<?php esc_attr_e('Unpublished products indexed', 'neuroon-search'); ?>" data-unpublished-count="<?php echo esc_attr($neuroon_unpublished_total); ?>">
        <div class="neuroon-reconciliation-content neuroon-reconciliation-content-v2">
            <div class="neuroon-reconciliation-initial-v2">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info', 'neuroon-reconciliation-icon neuroon-reconciliation-icon-v2 is-info') ); ?>
                <div class="neuroon-reconciliation-text neuroon-reconciliation-text-v2">
                    <h3><?php esc_html_e('Unpublished products still indexed', 'neuroon-search'); ?></h3>
                    <p id="neuroon-unpublished-banner-text">
                        <?php
                        /* translators: %d: number of unpublished products still indexed in Neuroon */
                        $neuroon_unpublished_msg = _n(
                            'There is %d product indexed in Neuroon that is not published in your store (draft, private, or pending). It may appear in searches. Publish it from WooCommerce or remove it from Neuroon.',
                            'There are %d products indexed in Neuroon that are not published in your store (draft, private, or pending). They may appear in searches. Publish them from WooCommerce or remove them from Neuroon.',
                            (int) $neuroon_unpublished_total,
                            'neuroon-search'
                        );
                        printf(esc_html($neuroon_unpublished_msg), (int) $neuroon_unpublished_total);
                        ?>
                    </p>
                </div>
                <div class="neuroon-reconciliation-actions neuroon-reconciliation-actions-v2">
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline" id="neuroon-unpublished-view" aria-expanded="false" aria-controls="neuroon-unpublished-list">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('eye') ); ?>
                        <?php esc_html_e('View products', 'neuroon-search'); ?>
                    </button>
                </div>
            </div>
            <div id="neuroon-unpublished-list" class="neuroon-ghost-list neuroon-hidden" role="region" data-unpublished-page="1" data-unpublished-per-page="<?php echo esc_attr($neuroon_unpublished_per_page); ?>">
                <div class="neuroon-ghost-toolbar">
                    <span id="neuroon-unpublished-selected-count" role="status" aria-live="polite"></span>
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--danger neuroon-btn-v2--sm" id="neuroon-unpublished-remove-selected" disabled>
                        <?php esc_html_e('Remove selected from Neuroon', 'neuroon-search'); ?>
                    </button>
                </div>
                <div class="neuroon-ghost-table-wrap">
                <table class="neuroon-ghost-table">
                    <thead>
                        <tr>
                            <th scope="col" class="neuroon-ghost-col-check">
                                <input type="checkbox" id="neuroon-unpublished-select-page" aria-label="<?php esc_attr_e('Select every product on this page', 'neuroon-search'); ?>">
                            </th>
                            <th scope="col"><?php esc_html_e('ID', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Name', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('WC status', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Last sent', 'neuroon-search'); ?></th>
                            <th scope="col" class="neuroon-ghost-col-action"><?php esc_html_e('Action', 'neuroon-search'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ((array) $neuroon_unpublished_details as $neuroon_u) :
                            $neuroon_u_is_variation = !empty($neuroon_u->is_variation);
                            $neuroon_u_blocking = $neuroon_u->post_status !== 'publish'
                                ? $neuroon_u->post_status
                                : ((isset($neuroon_u->parent_post_status) && $neuroon_u->parent_post_status) ? $neuroon_u->parent_post_status : $neuroon_u->post_status);
                            $neuroon_u_status_object = get_post_status_object($neuroon_u_blocking);
                            $neuroon_u_status_label = ($neuroon_u_status_object && !empty($neuroon_u_status_object->label)) ? $neuroon_u_status_object->label : $neuroon_u_blocking;
                            $neuroon_u_edit_target = ($neuroon_u_is_variation && !empty($neuroon_u->parent_product_id)) ? (int) $neuroon_u->parent_product_id : (int) $neuroon_u->product_id;
                        ?>
                            <tr data-unpublished-id="<?php echo esc_attr($neuroon_u->product_id); ?>">
                                <td class="neuroon-ghost-col-check">
                                    <input type="checkbox" class="neuroon-unpublished-row-check" value="<?php echo esc_attr($neuroon_u->product_id); ?>" aria-label="<?php
                                        /* translators: %s: product name */
                                        echo esc_attr(sprintf(__('Select %s', 'neuroon-search'), $neuroon_u->post_title ? $neuroon_u->post_title : '#' . $neuroon_u->product_id));
                                    ?>">
                                </td>
                                <td><?php echo esc_html('#' . $neuroon_u->product_id); ?></td>
                                <td>
                                    <a href="<?php echo esc_url(get_edit_post_link($neuroon_u_edit_target)); ?>" target="_blank" rel="noopener noreferrer">
                                        <?php echo esc_html($neuroon_u->post_title ? $neuroon_u->post_title : '#' . $neuroon_u->product_id); ?>
                                    </a>
                                </td>
                                <td><span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php echo esc_html($neuroon_u_status_label); ?></span></td>
                                <td><?php $neuroon_u_sent_at = $neuroon_u->last_synced_at ? neuroon_fecha_absoluta_desde_utc($neuroon_u->last_synced_at) : ''; echo $neuroon_u_sent_at ? esc_html($neuroon_u_sent_at) : '&mdash;'; ?></td>
                                <td class="neuroon-ghost-col-action">
                                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-btn-v2--sm neuroon-unpublished-row-delete" data-unpublished-id="<?php echo esc_attr($neuroon_u->product_id); ?>">
                                        <?php esc_html_e('Remove from Neuroon', 'neuroon-search'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <nav class="neuroon-ghost-pagination" aria-label="<?php esc_attr_e('Unpublished products pagination', 'neuroon-search'); ?>" data-total-pages="<?php echo esc_attr($neuroon_unpublished_pages); ?>" data-total-rows="<?php echo esc_attr($neuroon_unpublished_total); ?>">
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-unpublished-prev" disabled>
                        <?php esc_html_e('« Previous', 'neuroon-search'); ?>
                    </button>
                    <span class="neuroon-unpublished-page-indicator" role="status" aria-live="polite">
                        <?php
                        /* translators: 1: current page, 2: total pages, 3: total rows */
                        $neuroon_unpublished_page_label = __('Page %1$d of %2$d (%3$d products)', 'neuroon-search');
                        printf(
                            esc_html($neuroon_unpublished_page_label),
                            1,
                            (int) $neuroon_unpublished_pages,
                            (int) $neuroon_unpublished_total
                        );
                        ?>
                    </span>
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-unpublished-next" <?php disabled($neuroon_unpublished_pages <= 1); ?>>
                        <?php esc_html_e('Next »', 'neuroon-search'); ?>
                    </button>
                </nav>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Quota Info (A.2.2 - v3.7.0, Updated v3.10.0 for clarity) -->
<?php
$neuroon_shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
$neuroon_show_quota = !is_wp_error($neuroon_shop_info) && isset($neuroon_shop_info['maxProducts']);

$neuroon_quota_percent = 0;
$neuroon_show_quota_alert = false;
if ($neuroon_show_quota && $neuroon_shop_info['maxProducts'] > 0) {
    $neuroon_indexed_count = $neuroon_shop_info['indexedProductsCount'] ?? 0;
    $neuroon_quota_percent = min(100, ($neuroon_indexed_count / $neuroon_shop_info['maxProducts']) * 100);
    $neuroon_show_quota_alert = $neuroon_quota_percent >= 80;
}
?>

<?php if ($neuroon_show_quota_alert && !get_transient('neuroon_quota_dismissed')): ?>
    <div class="neuroon-quota-alert neuroon-quota-alert-v2 <?php echo $neuroon_quota_percent >= 95 ? 'is-critical' : ''; ?>"
        role="alert" id="neuroon-quota-alert">
        <?php
        $neuroon_quota_icon = $neuroon_quota_percent >= 95 ? 'alert-triangle' : 'pie-chart';
        echo wp_kses_post( Neuroon_Verification::get_lucide_icon($neuroon_quota_icon) );
        ?>
        <div class="neuroon-quota-alert-content neuroon-quota-alert-content-v2">
            <strong>
                <?php
                if ($neuroon_quota_percent >= 100) {
                    esc_html_e('Monthly limit reached!', 'neuroon-search');
                } elseif ($neuroon_quota_percent >= 95) {
                    esc_html_e('Monthly limit almost reached!', 'neuroon-search');
                } else {
                    printf(
                        /* translators: %d: percentage of monthly update quota used */
                        esc_html__('You have used %d%% of your monthly updates', 'neuroon-search'),
                        absint(round($neuroon_quota_percent))
                    );
                }
                ?>
            </strong>
            <span class="neuroon-quota-alert-detail neuroon-quota-alert-detail-v2">
                <?php
                printf(
                    /* translators: %1$s: used product count, %2$s: max product count, %3$d: percentage used */
                    esc_html__('%1$s / %2$s updates (%3$d%% used)', 'neuroon-search'),
                    esc_html(number_format_i18n($neuroon_shop_info['indexedProductsCount'] ?? 0)),
                    esc_html(number_format_i18n($neuroon_shop_info['maxProducts'])),
                    absint(round($neuroon_quota_percent))
                );
                ?>
            </span>
        </div>
        <a href="<?php echo esc_url( neuroon_panel_url( '/dashboard/billing', neuroon_get_api_url() ) ); ?>"
            class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm neuroon-quota-alert-button-v2" target="_blank" rel="noopener noreferrer">
            <?php esc_html_e('Upgrade Plan', 'neuroon-search'); ?>
            <span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
        </a>
        <button type="button" class="neuroon-notice-dismiss" id="neuroon-dismiss-quota"
            aria-label="<?php esc_attr_e('Dismiss notification', 'neuroon-search'); ?>">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('x', 'neuroon-icon-sm') ); ?>
        </button>
    </div>
    <?php
    wp_enqueue_script(
        'neuroon-quota-dismiss',
        NEUROON_PLUGIN_URL . 'assets/js/quota-dismiss.js',
        array(),
        NEUROON_VERSION,
        true
    );
    wp_localize_script('neuroon-quota-dismiss', 'NeuroonQuotaDismiss', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('neuroon_sync_nonce'),
    ));
    ?>
<?php endif; ?>

<?php if ($neuroon_show_quota): ?>
    <div class="neuroon-quota-info neuroon-quota-info-v2">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('trending-up') ); ?>
        <strong><?php esc_html_e('Plan:', 'neuroon-search'); ?></strong>
        <?php echo esc_html($neuroon_shop_info['subscriptionPlanDisplayName'] ?? $neuroon_shop_info['subscriptionPlan']); ?>
        <span aria-hidden="true" class="neuroon-separator-v2"> | </span>
        <strong
            title="<?php esc_attr_e('Total products in Neuroon', 'neuroon-search'); ?>"><?php esc_html_e('In Neuroon:', 'neuroon-search'); ?></strong>
        <?php echo esc_html(number_format_i18n($neuroon_shop_info['productsCount'] ?? 0)); ?>
        <span aria-hidden="true" class="neuroon-separator-v2"> | </span>
        <strong
            title="<?php esc_attr_e('Total products + variations in your store', 'neuroon-search'); ?>"><?php esc_html_e('In store:', 'neuroon-search'); ?></strong>
        <?php echo esc_html(number_format_i18n($neuroon_total_syncable)); ?>
        <small>(<?php
            /* translators: %1$d: number of parent products, %2$d: number of variations */
            printf(esc_html__('%1$d + %2$d var.', 'neuroon-search'), (int) $neuroon_total_products, (int) $neuroon_total_variations);
        ?>)</small>
        <?php
        $neuroon_expansion = Neuroon_Product_Sync_Manager::combination_expansion_summary();
        $neuroon_expansion_extra = max(0, (int) $neuroon_expansion['combinations'] - (int) $neuroon_expansion['variations']);
        if ($neuroon_expansion_extra > 0) :
            /* translators: %d: number of combinations for sale beyond the variations of the store */
            $neuroon_expansion_text = sprintf(_n('+ %d combination', '+ %d combinations', $neuroon_expansion_extra, 'neuroon-search'), $neuroon_expansion_extra);
            ?>
        <small><?php echo esc_html($neuroon_expansion_text); ?></small>
        <?php endif; ?>
        &nbsp;
        <button type="button" id="neuroon-refresh-plan-inline" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--xs" style="vertical-align: middle;">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('rotate-cw') ); ?>
            <?php esc_html_e('Refresh', 'neuroon-search'); ?>
        </button>
    </div>
<?php endif; ?>

<!-- API Health Indicator (C.3.2 - v3.8.0) -->
<?php
$neuroon_api_health = 'unknown';
$neuroon_api_health_message = '';
if ($neuroon_show_quota && !is_wp_error($neuroon_shop_info)) {
    $neuroon_api_health = 'healthy';
    $neuroon_api_health_message = __('API connected successfully', 'neuroon-search');
} elseif (is_wp_error($neuroon_shop_info)) {
    $neuroon_api_health = 'error';
    $neuroon_api_health_message = $neuroon_shop_info->get_error_message();
}
?>
<div class="neuroon-api-health neuroon-api-health-v2 is-<?php echo esc_attr($neuroon_api_health); ?>" role="status"
    aria-live="polite">
    <?php 
    $neuroon_health_icon = $neuroon_api_health === 'healthy' ? 'check-circle' : ($neuroon_api_health === 'error' ? 'alert-triangle' : 'info');
    echo wp_kses_post( Neuroon_Verification::get_lucide_icon($neuroon_health_icon) ); 
    ?>
    <span class="neuroon-api-health-text">
        <?php /* translators: placeholder */
        if ($neuroon_api_health === 'healthy') {
            esc_html_e('API: Connected', 'neuroon-search');
        } elseif ($neuroon_api_health === 'error') {
            /* translators: %s: API error message */
            printf(esc_html__('API: Error - %s', 'neuroon-search'), esc_html($neuroon_api_health_message));
        } else {
            esc_html_e('API: Checking...', 'neuroon-search');
        }
        ?>
    </span>
</div>

<!-- Stats Cards Premium -->
<div class="neuroon-stats-grid-premium" role="region"
    aria-label="<?php esc_attr_e('Product statistics', 'neuroon-search'); ?>">
    <!-- Total Syncable -->
    <div class="neuroon-stat-card-premium">
        <div class="neuroon-stat-icon-premium icon-total">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('package') ); ?>
        </div>
        <span class="neuroon-stat-value-premium"><?php /* translators: placeholder */ echo esc_html(number_format_i18n($neuroon_total_syncable)); ?></span>
        <span class="neuroon-stat-label-premium"><?php esc_html_e('Total syncable', 'neuroon-search'); ?></span>
        <span class="neuroon-stat-breakdown-premium">
            <?php
                /* translators: %s: formatted number of parent products */
                $neuroon_products_text = sprintf(_n('%s product', '%s products', absint($neuroon_total_products), 'neuroon-search'), number_format_i18n(absint($neuroon_total_products)));
                /* translators: %s: formatted number of variations */
                $neuroon_variations_text = sprintf(_n('%s variation', '%s variations', absint($neuroon_total_variations), 'neuroon-search'), number_format_i18n(absint($neuroon_total_variations)));
                echo esc_html($neuroon_products_text . ' + ' . $neuroon_variations_text);
            ?>
        </span>
        <?php foreach (Neuroon_Product_Sync_Manager::combination_expansion_lines(Neuroon_Product_Sync_Manager::combination_expansion_summary()) as $neuroon_family_line) : ?>
        <span class="neuroon-stat-breakdown-premium"><?php echo esc_html($neuroon_family_line); ?></span>
        <?php endforeach; ?>
    </div>

    <!-- Sent -->
    <div class="neuroon-stat-card-premium" data-filter-status="SYNCED" tabindex="0" role="button" style="cursor: pointer;">
        <div class="neuroon-stat-icon-premium icon-sent">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('check-circle-2') ); ?>
        </div>
        <span
            class="neuroon-stat-value-premium value-success" data-stat="synced"><?php echo esc_html(number_format_i18n($neuroon_sent_count)); ?></span>
        <span class="neuroon-stat-label-premium"><?php esc_html_e('Sent', 'neuroon-search'); ?></span>
        <?php if ($neuroon_variations_sent > 0): ?>
            <span class="neuroon-stat-breakdown-premium">
                <?php printf(
                    /* translators: 1: number of products, 2: number of variations */
                    esc_html__('%1$d prod. + %2$d var.', 'neuroon-search'),
                    absint($neuroon_products_sent),
                    absint($neuroon_variations_sent)
                ); ?>
            </span>
        <?php endif; ?>
        <span class="neuroon-stat-breakdown-premium" data-stat="resending-note"><?php echo esc_html(Neuroon_Sync_Stats::resending_note($neuroon_resending_count)); ?></span>
        <?php if ($neuroon_ghost_count > 0): ?>
            <a href="#neuroon-ghost-banner" id="neuroon-ghost-caption" class="neuroon-stat-breakdown-premium neuroon-stat-breakdown-premium--warn">
                <?php
                /* translators: %d: number of ghost products already deleted but still indexed */
                $neuroon_ghost_caption = _n(
                    '(includes %d already deleted product)',
                    '(includes %d already deleted products)',
                    (int) $neuroon_ghost_count,
                    'neuroon-search'
                );
                printf(esc_html($neuroon_ghost_caption), (int) $neuroon_ghost_count);
                ?>
            </a>
        <?php else:
            $neuroon_unpublished_count = Neuroon_Product_Sync_DB::get_unpublished_indexed_count();
            if ($neuroon_unpublished_count > 0):
        ?>
            <a href="#neuroon-unpublished-banner" id="neuroon-unpublished-caption" class="neuroon-stat-breakdown-premium neuroon-stat-breakdown-premium--info">
                <?php
                /* translators: %d: number of unpublished products still indexed */
                $neuroon_unpublished_caption = _n(
                    '(includes %d unpublished product)',
                    '(includes %d unpublished products)',
                    (int) $neuroon_unpublished_count,
                    'neuroon-search'
                );
                printf(esc_html($neuroon_unpublished_caption), (int) $neuroon_unpublished_count);
                ?>
            </a>
        <?php endif; endif; ?>
    </div>

    <!-- Needs Update -->
    <div class="neuroon-stat-card-premium" data-filter-status="HAS_CHANGES" tabindex="0" role="button" style="cursor: pointer;">
        <div class="neuroon-stat-icon-premium icon-update">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
        </div>
        <span
            class="neuroon-stat-value-premium value-warning" data-stat="has_changes"><?php echo esc_html(number_format_i18n($neuroon_changes_count)); ?></span>
        <span
            class="neuroon-stat-label-premium"><?php esc_html_e('Needs update', 'neuroon-search'); ?></span>
        <?php if ($neuroon_variations_changed > 0): ?>
            <span class="neuroon-stat-breakdown-premium">
                <?php printf(
                    /* translators: 1: number of products, 2: number of variations */
                    esc_html__('%1$d prod. + %2$d var.', 'neuroon-search'),
                    absint($neuroon_products_changed),
                    absint($neuroon_variations_changed)
                ); ?>
            </span>
        <?php endif; ?>
    </div>

    <!-- Errors -->
    <div class="neuroon-stat-card-premium neuroon-stat-card-clickable"
            id="neuroon-error-stat-card" role="button" tabindex="0"
            aria-expanded="false" aria-controls="neuroon-error-panel"
            style="cursor: pointer;">
        <div class="neuroon-stat-icon-premium icon-error">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
        </div>
        <span
            class="neuroon-stat-value-premium value-error<?php echo $neuroon_error_count > 0 ? ' has-errors' : ''; ?>" data-stat="error"><?php echo esc_html(number_format_i18n($neuroon_error_count)); ?></span>
        <span class="neuroon-stat-label-premium"><?php esc_html_e('Errors', 'neuroon-search'); ?></span>
        <?php if ($neuroon_error_count > 0): ?>
            <span class="neuroon-stat-breakdown-premium">
                <?php esc_html_e('Click to view details', 'neuroon-search'); ?>
            </span>
        <?php elseif ($neuroon_variations_error > 0): ?>
            <span class="neuroon-stat-breakdown-premium">
                <?php printf(
                    /* translators: 1: number of products, 2: number of variations */
                    esc_html__('%1$d prod. + %2$d var.', 'neuroon-search'),
                    absint($neuroon_products_error),
                    absint($neuroon_variations_error)
                ); ?>
            </span>
        <?php endif; ?>
    </div>

    <!-- Pending Delete -->
    <div class="neuroon-stat-card-premium" data-filter-status="PENDING_DELETE" tabindex="0" role="button" style="cursor: pointer;">
        <div class="neuroon-stat-icon-premium icon-delete">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('trash-2') ); ?>
        </div>
        <span
            class="neuroon-stat-value-premium"><?php echo esc_html(number_format_i18n($neuroon_pending_delete_count)); ?></span>
        <span class="neuroon-stat-label-premium"><?php esc_html_e('Pending delete', 'neuroon-search'); ?></span>
    </div>

    <!-- Pending -->
    <div class="neuroon-stat-card-premium" data-filter-status="PENDING" tabindex="0" role="button" style="cursor: pointer;">
        <div class="neuroon-stat-icon-premium icon-pending">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('clock') ); ?>
        </div>
        <span class="neuroon-stat-value-premium" data-stat="pending"><?php echo esc_html(number_format_i18n($neuroon_pending_count)); ?></span>
        <span class="neuroon-stat-label-premium"><?php esc_html_e('Pending', 'neuroon-search'); ?></span>
        <?php if ($neuroon_untracked_count > 0): ?>
        <span class="neuroon-stat-sub-premium">
            <?php
            /* translators: %s: formatted number of published products the plugin has not queued yet */
            printf(esc_html(_n('%s product not queued yet', '%s products not queued yet', $neuroon_untracked_count, 'neuroon-search')), esc_html(number_format_i18n(absint($neuroon_untracked_count))));
            ?>
        </span>
        <?php endif; ?>
    </div>
</div>
<!-- Error Details Panel -->
<div id="neuroon-error-panel" class="neuroon-card-v2 neuroon-mt-lg neuroon-hidden">
    <div class="neuroon-error-panel-header">
        <h3 class="neuroon-error-panel-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
            <?php
                /* translators: %d: number of sync errors */
                printf(esc_html__('Sync Errors (%d)', 'neuroon-search'), (int) $neuroon_error_count);
            ?>
        </h3>
        <div class="neuroon-error-panel-actions">
            <button type="button" id="neuroon-retry-all-errors" class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm" <?php disabled($neuroon_send_blocked); ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                <?php esc_html_e('Retry All', 'neuroon-search'); ?>
            </button>
            <button type="button" id="neuroon-refresh-plan" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('rotate-cw') ); ?>
                <?php esc_html_e('Refresh Plan', 'neuroon-search'); ?>
            </button>
        </div>
    </div>
    <div id="neuroon-error-list" class="neuroon-error-panel-list" tabindex="0" role="region" aria-label="<?php esc_attr_e('Scrollable error list', 'neuroon-search'); ?>">
        <table class="widefat striped neuroon-error-panel-table">
            <thead>
                <tr>
                    <th scope="col" style="width: 60px;"><?php esc_html_e('ID', 'neuroon-search'); ?></th>
                    <th scope="col"><?php esc_html_e('Product', 'neuroon-search'); ?></th>
                    <th scope="col"><?php esc_html_e('Error', 'neuroon-search'); ?></th>
                    <th scope="col" style="width: 80px;"><?php esc_html_e('Retries', 'neuroon-search'); ?></th>
                    <th scope="col" style="width: 80px;"><?php esc_html_e('Actions', 'neuroon-search'); ?></th>
                </tr>
            </thead>
            <tbody id="neuroon-error-table-body">
                <tr><td colspan="5" style="text-align: center; padding: 20px;"><?php esc_html_e('Loading...', 'neuroon-search'); ?></td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Last Activity Info (A.4.1 + C.2.4 - v3.7.0) -->
<?php
$neuroon_last_sync_time = get_option('neuroon_last_sync_time', null);
$neuroon_last_sync_stats = get_transient('neuroon_last_autosync_stats');
$neuroon_last_drift_stats = get_transient('neuroon_last_drift_check_stats');
$neuroon_autosync_enabled = get_option('neuroon_autosync_enabled', true);
?>
<div class="neuroon-activity-info neuroon-activity-info-v2">
    <!-- Last Sync (C.2.4) -->
    <div class="neuroon-activity-item neuroon-activity-item-v2">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('calendar') ); ?>
        <span
            class="neuroon-activity-label neuroon-activity-label-v2"><?php esc_html_e('Last sent:', 'neuroon-search'); ?></span>
        <?php if ($neuroon_last_sync_time): ?>
            <?php
            /* translators: placeholder */
            $neuroon_last_sync_timestamp = strtotime($neuroon_last_sync_time);
            $neuroon_time_ago = human_time_diff($neuroon_last_sync_timestamp, time());
            ?>
            <span class="neuroon-activity-value neuroon-activity-value-v2">
                <?php /* translators: %s: human-readable time span, e.g. "5 minutes" */ printf(esc_html__('%s ago', 'neuroon-search'), esc_html($neuroon_time_ago)); ?>
                <?php if ($neuroon_last_sync_stats): ?>
                    <span class="neuroon-activity-stats neuroon-activity-stats-v2">
                        (<?php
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
                            if (!empty($neuroon_last_sync_stats['unconfirmed'])) {
                                /* translators: %d: number of products Neuroon received but did not confirm */
                                printf(esc_html__(', %d unconfirmed', 'neuroon-search'), (int) $neuroon_last_sync_stats['unconfirmed']);
                            }
                            if (!empty($neuroon_last_sync_stats['deferred'])) {
                                /* translators: %d: number of products returned to the queue because Neuroon could not be reached */
                                printf(esc_html__(', %d back in queue', 'neuroon-search'), (int) $neuroon_last_sync_stats['deferred']);
                            }
                            if (!empty($neuroon_last_sync_stats['source'])) {
                                echo ' · ' . esc_html($neuroon_last_sync_stats['source'] === 'manual' ? __('manual', 'neuroon-search') : __('automatic', 'neuroon-search'));
                            }
                        ?>)
                    </span>
                <?php endif; ?>
            </span>
        <?php else: ?>
            <span
                class="neuroon-activity-value neuroon-activity-value-v2 is-muted"><?php esc_html_e('Never', 'neuroon-search'); ?></span>
        <?php endif; ?>
    </div>

    <!-- Last Drift Detection (A.4.1) -->
    <div class="neuroon-activity-item neuroon-activity-item-v2">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('search') ); ?>
        <span
            class="neuroon-activity-label neuroon-activity-label-v2"><?php esc_html_e('Last check for updates:', 'neuroon-search'); ?></span>
        <?php if ($neuroon_last_drift_stats && !empty($neuroon_last_drift_stats['timestamp'])): ?>
            <?php
            /* translators: placeholder */
            $neuroon_drift_timestamp = strtotime($neuroon_last_drift_stats['timestamp']);
            $neuroon_drift_time_ago = human_time_diff($neuroon_drift_timestamp, time());
            ?>
            <span class="neuroon-activity-value neuroon-activity-value-v2">
                <?php /* translators: %s: human-readable time span, e.g. "5 minutes" */ printf(esc_html__('%s ago', 'neuroon-search'), esc_html($neuroon_drift_time_ago)); ?>
                <span class="neuroon-activity-stats neuroon-activity-stats-v2">
                    (<?php
                        /* translators: %1$d: number of products checked, %2$d: number of products with changes */
                        printf(esc_html__('%1$d checked, %2$d changes', 'neuroon-search'),
                            isset($neuroon_last_drift_stats['checked']) ? (int) $neuroon_last_drift_stats['checked'] : 0,
                            isset($neuroon_last_drift_stats['with_changes']) ? (int) $neuroon_last_drift_stats['with_changes'] : 0
                        );
                    ?>)
                </span>
            </span>
        <?php else: ?>
            <span
                class="neuroon-activity-value neuroon-activity-value-v2 is-muted"><?php esc_html_e('Never', 'neuroon-search'); ?></span>
        <?php endif; ?>
    </div>

    <!-- Auto-sync Status -->
    <div class="neuroon-activity-item neuroon-activity-item-v2">
        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('zap') ); ?>
        <span
            class="neuroon-activity-label neuroon-activity-label-v2"><?php esc_html_e('Automatic:', 'neuroon-search'); ?></span>
        <?php if ($neuroon_autosync_enabled): ?>
            <span class="neuroon-activity-badge-v2 is-success">
                <?php esc_html_e('Active', 'neuroon-search'); ?>
            </span>
        <?php else: ?>
            <span class="neuroon-activity-badge-v2 is-warning">
                <?php esc_html_e('Inactive', 'neuroon-search'); ?>
            </span>
        <?php endif; ?>
    </div>
</div>

<!-- Actions Bar -->
<div class="tablenav top">
    <div class="alignleft actions">
        <!-- Filters (C.1.3 - v3.8.0: Added category filter + ARIA) -->
        <form method="get" action="" class="neuroon-button-toolbar" role="search"
            aria-label="<?php esc_attr_e('Filter products', 'neuroon-search'); ?>">
            <input type="hidden" name="page" value="neuroon-search">
            <input type="hidden" name="tab" value="sync">
            <input type="hidden" name="orderby" value="<?php echo esc_attr($neuroon_orderby); ?>">
            <input type="hidden" name="order" value="<?php echo esc_attr($neuroon_order); ?>">

            <label for="neuroon-status-filter" class="screen-reader-text"><?php esc_html_e('Filter by status', 'neuroon-search'); ?></label>
            <select name="status" id="neuroon-status-filter" class="neuroon-select-v2 neuroon-select-v2--auto">
                <option value="" <?php selected($neuroon_status_filter, ''); ?>>
                    <?php esc_html_e('All statuses', 'neuroon-search'); ?></option>
                <option value="SYNCED" <?php selected($neuroon_status_filter, 'SYNCED'); ?>>
                    <?php esc_html_e('Sent', 'neuroon-search'); ?></option>
                <option value="PENDING" <?php selected($neuroon_status_filter, 'PENDING'); ?>>
                    <?php esc_html_e('Pending', 'neuroon-search'); ?></option>
                <option value="HAS_CHANGES" <?php selected($neuroon_status_filter, 'HAS_CHANGES'); ?>>
                    <?php esc_html_e('Needs update', 'neuroon-search'); ?></option>
                <option value="ERROR" <?php selected($neuroon_status_filter, 'ERROR'); ?>>
                    <?php esc_html_e('With errors', 'neuroon-search'); ?></option>
                <option value="PENDING_DELETE" <?php selected($neuroon_status_filter, 'PENDING_DELETE'); ?>>
                    <?php esc_html_e('Pending delete', 'neuroon-search'); ?></option>
            </select>

            <!-- Category Filter (C.1.3 - v3.8.0) -->
            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
            $neuroon_category_filter = isset($_GET['cat']) ? absint(wp_unslash($_GET['cat'])) : 0;
            $neuroon_categories = get_terms(array(
                'taxonomy' => 'product_cat',
                'hide_empty' => true,
                'orderby' => 'name',
            ));
            $neuroon_category_options = array();
            if (!is_wp_error($neuroon_categories)) {
                foreach ($neuroon_categories as $neuroon_cat) {
                    if ((int) $neuroon_cat->count === 0) {
                        continue;
                    }
                    $neuroon_path = array($neuroon_cat->name);
                    foreach (get_ancestors($neuroon_cat->term_id, 'product_cat', 'taxonomy') as $neuroon_ancestor_id) {
                        $neuroon_ancestor = get_term($neuroon_ancestor_id, 'product_cat');
                        if ($neuroon_ancestor && !is_wp_error($neuroon_ancestor)) {
                            array_unshift($neuroon_path, $neuroon_ancestor->name);
                        }
                    }
                    $neuroon_category_options[] = array(
                        'id' => (int) $neuroon_cat->term_id,
                        'label' => implode(' › ', $neuroon_path),
                        'count' => (int) $neuroon_cat->count,
                    );
                }
                usort($neuroon_category_options, function($a, $b) {
                    return strnatcasecmp($a['label'], $b['label']);
                });
            }
            if (!empty($neuroon_category_options)):
                ?>
                <label for="neuroon-category-filter" class="screen-reader-text"><?php esc_html_e('Filter by category', 'neuroon-search'); ?></label>
                <select name="cat" id="neuroon-category-filter" class="neuroon-select-v2 neuroon-select-v2--auto">
                    <option value="0"><?php esc_html_e('All categories', 'neuroon-search'); ?></option>
                    <?php foreach ($neuroon_category_options as $neuroon_cat_option): ?>
                        <option value="<?php echo esc_attr($neuroon_cat_option['id']); ?>" <?php selected($neuroon_category_filter, $neuroon_cat_option['id']); ?>>
                            <?php echo esc_html($neuroon_cat_option['label']); ?> (<?php echo esc_html($neuroon_cat_option['count']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <!-- Search -->
            <input type="search" name="s" class="neuroon-input-v2 neuroon-input-v2--auto"
                value="<?php echo esc_attr($neuroon_search_query); ?>"
                placeholder="<?php esc_attr_e('Search products...', 'neuroon-search'); ?>"
                aria-label="<?php esc_attr_e('Search products', 'neuroon-search'); ?>">

            <button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--secondary">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('filter') ); ?>
                <?php esc_html_e('Filter', 'neuroon-search'); ?>
            </button>
        </form>
    </div>

<?php if ($neuroon_send_blocked) : ?>
    <div class="neuroon-notice-v2 neuroon-notice-v2--warning">
        <div class="neuroon-notice-v2-content">
            <p><?php echo esc_html(Neuroon_Product_Sync_Ajax::search_not_active_message()); ?></p>
        </div>
    </div>
<?php endif; ?>
    <div class="alignright neuroon-flex-row-v2">
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-detect-changes">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('search') ); ?>
            <?php esc_html_e('Check for updates', 'neuroon-search'); ?>
        </button>
        <?php if ($neuroon_error_count > 0): ?>
            <!-- A.5.3: Retry All Failed button (v3.7.0) -->
            <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-retry-all-failed" <?php disabled($neuroon_send_blocked); ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                <?php
                    /* translators: %d: number of failed products to retry */
                    printf(esc_html__('Retry %d failed', 'neuroon-search'), (int) $neuroon_error_count);
                ?>
            </button>
        <?php endif; ?>
        <?php if ($neuroon_changes_count > 0): ?>
            <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary" id="neuroon-sync-changes" <?php disabled($neuroon_send_blocked); ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
                <?php
                    /* translators: %d: number of updates ready to send */
                    printf(esc_html__('Send %d updates', 'neuroon-search'), (int) $neuroon_changes_count);
                ?>
            </button>
        <?php else: ?>
            <?php
            // UX P1: when there's nothing syncable (0 publishable WC products
            // OR everything already SYNCED with no pending changes), do not
            // present "Send all" as an actionable primary CTA — clicking it
            // produces a confusing "No products to sync" error notice.
            $neuroon_send_all_disabled = ($neuroon_total_syncable === 0)
                || ($neuroon_pending_count === 0 && $neuroon_changes_count === 0 && $neuroon_error_count === 0);
            ?>
            <button type="button"
                class="neuroon-btn-v2 neuroon-btn-v2--primary"
                id="neuroon-sync-all"
                <?php echo ($neuroon_send_all_disabled || $neuroon_send_blocked) ? 'disabled aria-disabled="true"' : ''; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
                <?php if ($neuroon_send_all_disabled): ?>
                    <?php esc_html_e('Up to date', 'neuroon-search'); ?>
                <?php else: ?>
                    <?php esc_html_e('Send all', 'neuroon-search'); ?>
                <?php endif; ?>
            </button>
        <?php endif; ?>
    </div>

    <br class="clear">
</div>

<!-- Info banner removed - actions are in the toolbar -->

<!-- Sync Progress (hidden by default) - C.1.1 v3.7.0 -->
<div id="neuroon-sync-progress" class="neuroon-progress-v2 neuroon-hidden">
    <div class="neuroon-progress-v2-header">
        <span id="neuroon-sync-progress-text" class="neuroon-progress-v2-text" aria-live="polite" aria-atomic="true">
            <?php esc_html_e('Preparing...', 'neuroon-search'); ?>
        </span>
        <button type="button" id="neuroon-cancel-sync" class="neuroon-btn-v2 neuroon-btn-v2--secondary">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('x-circle') ); ?>
            <?php esc_html_e('Cancel', 'neuroon-search'); ?>
        </button>
    </div>
    <div class="neuroon-progress-v2-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"
        aria-label="<?php esc_attr_e('Sync progress', 'neuroon-search'); ?>" id="neuroon-progress-container">
        <div class="neuroon-progress-v2-fill" id="neuroon-sync-progress-bar" style="width: 0%;"></div>
    </div>
</div>

<!-- Products Table (C.4 - v3.8.0: ARIA attributes) -->
<form id="neuroon-products-form" method="post">
    <!-- Table wrapper for mobile horizontal scrolling (WCAG responsive) -->
    <div class="neuroon-table-wrapper-v2">
    <table class="neuroon-table-v2 wp-list-table widefat fixed striped" id="neuroon-products-table" role="grid"
        aria-label="<?php esc_attr_e('Products table', 'neuroon-search'); ?>">
        <thead>
            <tr>
                <th scope="col" class="manage-column column-cb check-column">
                    <label class="neuroon-check-target"><input type="checkbox" id="cb-select-all"
                        aria-label="<?php esc_attr_e('Select all products', 'neuroon-search'); ?>"></label>
                </th>
                <th class="manage-column column-image neuroon-col-image" scope="col">
                    <?php esc_html_e('Img', 'neuroon-search'); ?></th>
                <?php
                $neuroon_sort_headers = array(
                    'name' => array('class' => 'column-title', 'label' => __('Product', 'neuroon-search')),
                    'last_sent' => array('class' => 'column-status neuroon-col-status', 'label' => __('Status', 'neuroon-search')),
                );
                foreach ($neuroon_sort_headers as $neuroon_sort_key => $neuroon_sort_header):
                    $neuroon_is_sorted = ($neuroon_orderby === $neuroon_sort_key);
                    $neuroon_next_order = ($neuroon_is_sorted && $neuroon_order === 'desc') ? 'asc' : 'desc';
                    $neuroon_sort_url = add_query_arg(array('orderby' => $neuroon_sort_key, 'order' => $neuroon_next_order, 'paged' => 1));
                    $neuroon_aria_sort = $neuroon_is_sorted ? ($neuroon_order === 'asc' ? 'ascending' : 'descending') : 'none';
                    ?>
                <th class="manage-column <?php echo esc_attr($neuroon_sort_header['class']); ?> sortable neuroon-sortable<?php echo $neuroon_is_sorted ? ' sorted ' . esc_attr($neuroon_order) : ''; ?>" scope="col" aria-sort="<?php echo esc_attr($neuroon_aria_sort); ?>">
                    <a href="<?php echo esc_url($neuroon_sort_url); ?>" class="neuroon-sort-link">
                        <span><?php echo esc_html($neuroon_sort_header['label']); ?></span>
                        <span class="sorting-indicator" aria-hidden="true"></span>
                    </a>
                </th>
                <?php endforeach; ?>
                <th class="manage-column column-actions neuroon-col-actions" scope="col">
                    <?php esc_html_e('Actions', 'neuroon-search'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($neuroon_products)):
                $neuroon_empty_messages = array(
                    'ERROR'              => __('No products with errors.', 'neuroon-search'),
                    'PENDING'            => __('No products pending sync.', 'neuroon-search'),
                    'SYNCED'             => __('No synced products yet.', 'neuroon-search'),
                    'NOT_SYNCED'         => __('All products have been sent.', 'neuroon-search'),
                    'HAS_CHANGES'        => __('No products need updates.', 'neuroon-search'),
                    'PENDING_DELETE'     => __('No products pending deletion.', 'neuroon-search'),
                );
                $neuroon_empty_msg = isset($neuroon_empty_messages[$neuroon_status_filter]) ? $neuroon_empty_messages[$neuroon_status_filter] : __('No products found.', 'neuroon-search');
            ?>
                <tr>
                    <td colspan="5" class="neuroon-text-center neuroon-empty-row-v2">
                        <?php echo esc_html($neuroon_empty_msg); ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($neuroon_products as $neuroon_product):
                    $neuroon_wc_product = wc_get_product($neuroon_product->product_id);
                    if (!$neuroon_wc_product)
                        continue;

                    // Get image
                    $neuroon_image_url = '';
                    $neuroon_image_id = $neuroon_wc_product->get_image_id();
                    if ($neuroon_image_id) {
                        $neuroon_image_url = wp_get_attachment_image_url($neuroon_image_id, 'thumbnail');
                    }

                    $neuroon_is_variable = $neuroon_wc_product->get_type() === 'variable';
                    $neuroon_variation_count = 0;
                    if ($neuroon_is_variable) {
                        $neuroon_variation_count = Neuroon_Product_Sync_DB::count_variations_for_product($neuroon_product->product_id);
                    }

                    $neuroon_badge = Neuroon_Sync_Display::row_badge($neuroon_product->status, !empty($neuroon_product->has_changes));
                    $neuroon_status_class = $neuroon_badge['class'];
                    $neuroon_status_label = $neuroon_badge['label'];

                    $neuroon_has_changes = !empty($neuroon_product->has_changes);
                    $neuroon_row_class = $neuroon_has_changes ? 'neuroon-has-changes' : '';
                    if ($neuroon_is_variable) {
                        $neuroon_row_class .= ' neuroon-product-variable';
                    }
                    ?>
                    <tr data-product-id="<?php echo esc_attr($neuroon_product->product_id); ?>"
                        class="<?php /* translators: placeholder */ echo esc_attr(trim($neuroon_row_class)); ?>" <?php echo $neuroon_is_variable ? ' tabindex="0"' : ''; ?>>
                        <th scope="row" class="check-column">
                            <label class="neuroon-check-target"><input type="checkbox" name="product_ids[]" value="<?php echo esc_attr($neuroon_product->product_id); ?>"
                                class="neuroon-product-cb<?php echo $neuroon_is_variable ? ' neuroon-parent-checkbox' : ''; ?>"
                                data-product-id="<?php echo esc_attr($neuroon_product->product_id); ?>"
                                aria-label="<?php
                                    /* translators: %s: product name */
                                    echo esc_attr(sprintf( esc_html__('Select %s', 'neuroon-search'), $neuroon_wc_product->get_name()));
                                ?>"></label>
                        </th>
                        <td class="column-image">
                            <?php if ($neuroon_image_url): ?>
                                <img src="<?php echo esc_url($neuroon_image_url); ?>"
                                     alt="<?php echo esc_attr($neuroon_wc_product->get_name()); ?>"
                                     class="neuroon-product-thumb">
                            <?php else: ?>
                                <span class="neuroon-thumb-placeholder">
                                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('package', 'neuroon-thumb-placeholder-icon') ); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="column-title">
                            <?php if ($neuroon_is_variable && $neuroon_variation_count > 0): ?>
                                <button type="button" class="neuroon-toggle-variations" aria-expanded="false"
                                    aria-controls="variations-<?php echo esc_attr($neuroon_product->product_id); ?>"
                                    aria-label="<?php
                                        /* translators: %1$d: number of variants, %2$s: parent product name */
                                        echo esc_attr(sprintf( esc_html__('Show %1$d variants of %2$s', 'neuroon-search'), $neuroon_variation_count, $neuroon_wc_product->get_name()));
                                    ?>">
                                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('chevron-right', 14) ); ?>
                                </button>
                            <?php endif; ?>
                            <a href="<?php echo esc_url(admin_url('post.php?post=' . $neuroon_product->product_id . '&action=edit')); ?>"
                                target="_blank">
                                <strong><?php echo esc_html($neuroon_wc_product->get_name()); ?></strong>
                            </a>
                            <?php if ($neuroon_is_variable && $neuroon_variation_count > 0): ?>
                                <span
                                    class="neuroon-variation-count"><?php
                                        /* translators: %d: number of product variants */
                                        printf(esc_html(_n('%d variant', '%d variants', $neuroon_variation_count, 'neuroon-search')), (int) $neuroon_variation_count);
                                    ?></span>
                            <?php endif; ?>
                            <?php if ($neuroon_wc_product->get_sku()): ?>
                                <br><small class="neuroon-text-muted"><?php /* translators: %s: product SKU */ printf(esc_html__('SKU: %s', 'neuroon-search'), esc_html($neuroon_wc_product->get_sku())); ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="column-status">
                            <span
                                class="neuroon-badge-v2 <?php echo esc_attr($neuroon_status_class); ?>"><?php echo esc_html($neuroon_status_label); ?></span>
                            <?php
                            // Variation status indicators (v3.12.0).
                            // Show badges when variations have errors, changes, or are pending.
                            if ($neuroon_is_variable):
                                $neuroon_var_errors = isset($neuroon_product->variations_with_errors) ? (int) $neuroon_product->variations_with_errors : 0;
                                $neuroon_var_changes = isset($neuroon_product->variations_with_changes) ? (int) $neuroon_product->variations_with_changes : 0;
                                $neuroon_var_pending = isset($neuroon_product->variations_pending) ? (int) $neuroon_product->variations_pending : 0;

                                if ($neuroon_var_errors > 0): ?>
                                    <span class="neuroon-badge-v2 neuroon-badge-v2--error neuroon-badge-v2--small"
                                        title="<?php
                                            /* translators: %d: number of variations with errors */
                                            printf(esc_attr__('%d variation(s) with errors', 'neuroon-search'), (int) $neuroon_var_errors);
                                        ?>"
                                        aria-label="<?php
                                            /* translators: %d: number of variations with errors */
                                            printf(esc_attr__('%d variation(s) with errors', 'neuroon-search'), (int) $neuroon_var_errors);
                                        ?>">
                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-circle') ); ?>
                                        <?php
                                            /* translators: %d: number of variations with errors */
                                            printf(esc_html(_n('%d var. error', '%d var. errors', $neuroon_var_errors, 'neuroon-search')), (int) $neuroon_var_errors);
                                        ?>
                                    </span>
                                <?php elseif ($neuroon_var_changes > 0): ?>
                                    <span class="neuroon-badge-v2 neuroon-badge-v2--warning neuroon-badge-v2--small"
                                        title="<?php
                                            /* translators: %d: number of variations needing update */
                                            printf(esc_attr__('%d variation(s) need update', 'neuroon-search'), (int) $neuroon_var_changes);
                                        ?>"
                                        aria-label="<?php
                                            /* translators: %d: number of variations needing update */
                                            printf(esc_attr__('%d variation(s) need update', 'neuroon-search'), (int) $neuroon_var_changes);
                                        ?>">
                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                                        <?php
                                            /* translators: %d: number of variations with pending changes */
                                            printf(esc_html(_n('%d var. change', '%d var. changes', $neuroon_var_changes, 'neuroon-search')), (int) $neuroon_var_changes);
                                        ?>
                                    </span>
                                <?php elseif ($neuroon_var_pending > 0): ?>
                                    <span class="neuroon-badge-v2 neuroon-badge-v2--info neuroon-badge-v2--small"
                                        title="<?php
                                            /* translators: %d: number of variations pending sync */
                                            printf(esc_attr__('%d variation(s) pending', 'neuroon-search'), (int) $neuroon_var_pending);
                                        ?>"
                                        aria-label="<?php
                                            /* translators: %d: number of variations pending sync */
                                            printf(esc_attr__('%d variation(s) pending', 'neuroon-search'), (int) $neuroon_var_pending);
                                        ?>">
                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('clock') ); ?>
                                        <?php
                                            /* translators: %s: formatted number of variations pending sync */
                                            printf(esc_html(_n('%s variation pending', '%s variations pending', (int) $neuroon_var_pending, 'neuroon-search')), esc_html(number_format_i18n((int) $neuroon_var_pending)));
                                        ?>
                                    </span>
                                <?php endif;
                            endif;
                            ?>
                            <?php
                            // A.5.5: Product sync history info (v3.8.0)
                            $neuroon_show_history = !empty($neuroon_product->last_synced_at) || !empty($neuroon_product->sync_attempts);
                            if ($neuroon_show_history):
                                $neuroon_history_parts = array();
                                if (!empty($neuroon_product->last_synced_at)) {
                                    $neuroon_sync_timestamp = strtotime($neuroon_product->last_synced_at);
                                    $neuroon_sync_time_ago = human_time_diff($neuroon_sync_timestamp, time());
                                    /* translators: %s: human-readable time span, e.g. "5 minutes" */
                                    $neuroon_history_parts[] = sprintf( esc_html__('%s ago', 'neuroon-search'), $neuroon_sync_time_ago);
                                }
                                if (!empty($neuroon_product->sync_attempts) && $neuroon_product->sync_attempts > 0) {
                                    /* translators: %d: number of attempts */
                                    $neuroon_history_parts[] = sprintf(_n('%d attempt', '%d attempts', $neuroon_product->sync_attempts, 'neuroon-search'), $neuroon_product->sync_attempts);
                                }
                                ?>
                                <br>
                                <small class="neuroon-sync-history neuroon-sync-history-v2"
                                    title="<?php echo esc_attr(implode(' | ', $neuroon_history_parts)); ?>">
                                    <?php echo esc_html(implode(' · ', $neuroon_history_parts)); ?>
                                </small>
                            <?php endif; ?>
                            <?php
                            if (($neuroon_product->status === 'ERROR' || $neuroon_product->status === 'FAILED') && !empty($neuroon_product->error_message)):
                                $neuroon_error_msg = neuroon_sync_error_display_message($neuroon_product->error_message);
                                $neuroon_suggested_action = neuroon_sync_error_suggested_action($neuroon_product->error_message);
                                ?>
                                <div class="neuroon-error-detail-v2">
                                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle', 'neuroon-error-icon-v2') ); ?>
                                    <span class="neuroon-error-msg-text"><?php echo esc_html($neuroon_error_msg); ?></span>
                                </div>
                                <small class="neuroon-error-action neuroon-error-action-v2">
                                    <?php echo esc_html($neuroon_suggested_action); ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td class="column-actions">
                            <div class="neuroon-action-buttons" role="group"
                                aria-label="<?php esc_attr_e('Product actions', 'neuroon-search'); ?>">
                                <?php if ($neuroon_has_changes): ?>
                                    <!-- Product has changes: show eye icon to view diff -->
                                    <button type="button"
                                        class="neuroon-btn-v2 neuroon-btn-v2--icon neuroon-btn-v2--warning neuroon-view-diff-btn"
                                        data-id="<?php echo esc_attr($neuroon_product->product_id); ?>"
                                        aria-label="<?php esc_attr_e('View differences', 'neuroon-search'); ?>">
                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('eye') ); ?>
                                        <span
                                            class="screen-reader-text"><?php esc_html_e('View differences', 'neuroon-search'); ?></span>
                                    </button>
                                <?php else: ?>
                                    <!-- No changes: show normal sync button -->
                                    <button type="button"
                                        class="neuroon-btn-v2 neuroon-btn-v2--icon neuroon-btn-v2--secondary neuroon-sync-btn"
                                        data-id="<?php echo esc_attr($neuroon_product->product_id); ?>"
                                        <?php disabled($neuroon_send_blocked); ?>
                                        aria-label="<?php esc_attr_e('Send to Neuroon', 'neuroon-search'); ?>">
                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
                                        <span
                                            class="screen-reader-text"><?php esc_html_e('Send to Neuroon', 'neuroon-search'); ?></span>
                                    </button>
                                <?php endif; ?>
                                <!-- View description in Neuroon (read-only) -->
                                <button type="button"
                                    class="neuroon-btn-v2 neuroon-btn-v2--icon neuroon-btn-v2--secondary neuroon-view-desc-btn"
                                    data-id="<?php echo esc_attr($neuroon_product->product_id); ?>"
                                    aria-label="<?php esc_attr_e('View description in Neuroon', 'neuroon-search'); ?>">
                                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('file-text') ); ?>
                                    <span
                                        class="screen-reader-text"><?php esc_html_e('View description in Neuroon', 'neuroon-search'); ?></span>
                                </button>
                                <a href="<?php echo esc_url(admin_url('post.php?post=' . $neuroon_product->product_id . '&action=edit')); ?>"
                                    class="neuroon-btn-v2 neuroon-btn-v2--icon neuroon-btn-v2--secondary" target="_blank"
                                    rel="noopener"
                                    aria-label="<?php esc_attr_e('Edit in WooCommerce (opens in new tab)', 'neuroon-search'); ?>">
                                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('edit') ); ?>
                                    <span
                                        class="screen-reader-text"><?php esc_html_e('Edit in WooCommerce', 'neuroon-search'); ?></span>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php
                    // Render variations container for variable products
                    if ($neuroon_is_variable && $neuroon_variation_count > 0):
                        $neuroon_variations = Neuroon_Product_Sync_DB::get_variations_for_display($neuroon_product->product_id);
                        /* translators: placeholder */
                        ?>
                        <tr class="neuroon-variations-container neuroon-variations-container-v2"
                            id="variations-<?php echo esc_attr($neuroon_product->product_id); ?>" hidden>
                            <td colspan="5" class="neuroon-variations-wrapper neuroon-variations-wrapper-v2">
                                <div class="neuroon-variations-list neuroon-variations-list-v2" role="group"
                                    aria-label="<?php
                                        /* translators: %s: parent product name */
                                        echo esc_attr(sprintf( esc_html__('Variants of %s', 'neuroon-search'), $neuroon_wc_product->get_name()));
                                    ?>">
                                    <?php foreach ($neuroon_variations as $neuroon_variation):
                                        $neuroon_var_product = wc_get_product($neuroon_variation->product_id);
                                        if (!$neuroon_var_product)
                                            continue;

                                        // Get variation attributes (with null check)
                                        $neuroon_attributes = $neuroon_var_product->get_variation_attributes();
                                        if (!is_array($neuroon_attributes)) {
                                            $neuroon_attributes = array();
                                        }
                                        $neuroon_attr_labels = array();
                                        foreach ($neuroon_attributes as $neuroon_attr_name => $neuroon_attr_value) {
                                            if (!empty($neuroon_attr_value)) {
                                                $neuroon_attr_label = wc_attribute_label(str_replace('attribute_', '', $neuroon_attr_name));
                                                $neuroon_attr_labels[] = $neuroon_attr_label . ': ' . $neuroon_attr_value;
                                            }
                                        }

                                        // Variation image
                                        $neuroon_var_image_url = '';
                                        $neuroon_var_image_id = $neuroon_var_product->get_image_id();
                                        if ($neuroon_var_image_id) {
                                            $neuroon_var_image_url = wp_get_attachment_image_url($neuroon_var_image_id, 'thumbnail');
                                        } elseif ($neuroon_image_url) {
                                            $neuroon_var_image_url = $neuroon_image_url; // Use parent image
                                        }

                                        // Variation status badge
                                        $neuroon_var_status_class = 'neuroon-badge-v2--info';
                                        $neuroon_var_status_label = __('Not sent', 'neuroon-search');
                                        $neuroon_var_has_changes = !empty($neuroon_variation->has_changes);

                                        if ($neuroon_var_has_changes) {
                                            $neuroon_var_status_class = 'neuroon-badge-v2--warning';
                                            $neuroon_var_status_label = __('Needs update', 'neuroon-search');
                                        } else {
                                            switch ($neuroon_variation->status) {
                                                case 'SYNCED':
                                                    $neuroon_var_status_class = 'neuroon-badge-v2--success';
                                                    $neuroon_var_status_label = __('Sent', 'neuroon-search');
                                                    break;
                                                case 'ERROR':
                                                case 'FAILED':
                                                    $neuroon_var_status_class = 'neuroon-badge-v2--error';
                                                    $neuroon_var_status_label = __('Error', 'neuroon-search');
                                                    break;
                                                case 'SYNCING':
                                                case 'PROCESSING':
                                                    $neuroon_var_status_class = 'neuroon-badge-v2--info';
                                                    $neuroon_var_status_label = __('Sending...', 'neuroon-search');
                                                    break;
                                            }
                                        }
                                        ?>
                                        <div class="neuroon-variation neuroon-variation-v2"
                                            data-variation-id="<?php echo esc_attr($neuroon_variation->product_id); ?>"
                                            data-parent-id="<?php echo esc_attr($neuroon_product->product_id); ?>">
                                            <div class="neuroon-variation-connector neuroon-variation-connector-v2" aria-hidden="true">
                                            </div>
                                            <div class="neuroon-variation-checkbox neuroon-variation-checkbox-v2">
                                                <label class="neuroon-check-target"><input type="checkbox" name="product_ids[]"
                                                    value="<?php echo esc_attr($neuroon_variation->product_id); ?>"
                                                    class="neuroon-product-cb neuroon-child-checkbox"
                                                    data-product-id="<?php echo esc_attr($neuroon_variation->product_id); ?>"
                                                    data-parent-id="<?php echo esc_attr($neuroon_product->product_id); ?>"
                                                    aria-label="<?php
                                                        /* translators: %s: variation attributes (e.g. "Color: Red, Size: M") */
                                                        echo esc_attr(sprintf( esc_html__('Select variant %s', 'neuroon-search'), implode(', ', $neuroon_attr_labels)));
                                                    ?>"></label>
                                            </div>
                                            <div class="neuroon-variation-image neuroon-variation-image-v2">
                                                <?php if ($neuroon_var_image_url): ?>
                                                    <img src="<?php echo esc_url($neuroon_var_image_url); ?>"
                                                         alt="<?php echo esc_attr(sprintf(
                                                             /* translators: %1$s: parent product name, %2$s: variation attributes */
                                                             __('%1$s - %2$s', 'neuroon-search'),
                                                             $neuroon_wc_product->get_name(),
                                                             implode(', ', $neuroon_attr_labels)
                                                         )); ?>"
                                                         width="40" height="40">
                                                <?php else: ?>
                                                    <span class="neuroon-thumb-placeholder neuroon-thumb-placeholder--sm">
                                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('package', 'neuroon-thumb-placeholder-icon') ); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="neuroon-variation-details neuroon-variation-details-v2">
                                                <div class="neuroon-variation-attributes neuroon-variation-attributes-v2">
                                                    <?php foreach ($neuroon_attr_labels as $neuroon_label): ?>
                                                        <span
                                                            class="neuroon-attribute neuroon-attribute-v2"><?php echo esc_html($neuroon_label); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                                <?php if ($neuroon_var_product->get_sku()): ?>
                                                    <div class="neuroon-variation-meta neuroon-variation-meta-v2">
                                                        <span class="neuroon-sku neuroon-sku-v2"><?php /* translators: %s: product SKU */ printf(esc_html__('SKU: %s', 'neuroon-search'), esc_html($neuroon_var_product->get_sku())); ?></span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="neuroon-variation-status neuroon-variation-status-v2">
                                                <span
                                                    class="neuroon-badge-v2 <?php echo esc_attr($neuroon_var_status_class); ?>"><?php echo esc_html($neuroon_var_status_label); ?></span>
                                            </div>
                                            <div class="neuroon-variation-actions neuroon-variation-actions-v2">
                                                <?php if ($neuroon_var_has_changes): ?>
                                                    <!-- Variation has changes: show eye icon to view diff -->
                                                    <button type="button"
                                                        class="neuroon-btn-v2 neuroon-btn-v2--icon neuroon-btn-v2--warning neuroon-view-diff-btn"
                                                        data-id="<?php echo esc_attr($neuroon_variation->product_id); ?>"
                                                        aria-label="<?php esc_attr_e('View differences', 'neuroon-search'); ?>"
                                                        title="<?php esc_attr_e('View differences', 'neuroon-search'); ?>">
                                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('eye') ); ?>
                                                    </button>
                                                <?php else: ?>
                                                    <!-- No changes: show normal sync button -->
                                                    <button type="button"
                                                        class="neuroon-btn-v2 neuroon-btn-v2--icon neuroon-btn-v2--secondary neuroon-sync-btn"
                                                        data-id="<?php echo esc_attr($neuroon_variation->product_id); ?>"
                                                        <?php disabled($neuroon_send_blocked); ?>
                                                        aria-label="<?php esc_attr_e('Send', 'neuroon-search'); ?>"
                                                        title="<?php esc_attr_e('Send', 'neuroon-search'); ?>">
                                                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    </div><!-- /.neuroon-table-wrapper-v2 -->
</form>

<!-- Pagination -->
<?php /* translators: placeholder */ if ($neuroon_total_pages > 1): ?>
    <nav aria-label="<?php esc_attr_e('Product pagination', 'neuroon-search'); ?>">
    <div class="tablenav bottom">
        <div class="tablenav-pages">
            <span
                class="displaying-num"><?php
                    /* translators: %s: number of items, formatted */
                    echo esc_html(sprintf(_n('%s item', '%s items', $neuroon_total_items, 'neuroon-search'), esc_html(number_format_i18n($neuroon_total_items))));
                ?></span>
            <span class="pagination-links">
                <?php
                $neuroon_base_url = add_query_arg(array(
                    'page' => 'neuroon-search',
                    'tab' => 'sync',
                    'status' => $neuroon_status_filter,
                    's' => $neuroon_search_query,
                    'cat' => $neuroon_category_filter,
                ), admin_url('admin.php'));

                // First page
                if ($neuroon_current_page > 1) {
                    echo '<a class="first-page neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--secondary" href="' . esc_url(add_query_arg('paged', 1, $neuroon_base_url)) . '" aria-label="' . esc_attr__('First page', 'neuroon-search') . '">&laquo;</a>';
                    echo '<a class="prev-page neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--secondary" href="' . esc_url(add_query_arg('paged', $neuroon_current_page - 1, $neuroon_base_url)) . '" aria-label="' . esc_attr__('Previous page', 'neuroon-search') . '">&lsaquo;</a>';
                } else {
                    echo '<span class="tablenav-pages-navspan neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--disabled" aria-disabled="true" tabindex="-1">&laquo;</span>';
                    echo '<span class="tablenav-pages-navspan neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--disabled" aria-disabled="true" tabindex="-1">&lsaquo;</span>';
                }

                /* translators: %1$d: current page number, %2$d: total pages */
                echo '<span class="paging-input" aria-label="' . esc_attr(sprintf( esc_html__('Page %1$d of %2$d', 'neuroon-search'), $neuroon_current_page, $neuroon_total_pages)) . '">' . esc_html($neuroon_current_page) . ' / ' . esc_html($neuroon_total_pages) . '</span>';

                // Last page
                if ($neuroon_current_page < $neuroon_total_pages) {
                    echo '<a class="next-page neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--secondary" href="' . esc_url(add_query_arg('paged', $neuroon_current_page + 1, $neuroon_base_url)) . '" aria-label="' . esc_attr__('Next page', 'neuroon-search') . '">&rsaquo;</a>';
                    echo '<a class="last-page neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--secondary" href="' . esc_url(add_query_arg('paged', $neuroon_total_pages, $neuroon_base_url)) . '" aria-label="' . esc_attr__('Last page', 'neuroon-search') . '">&raquo;</a>';
                } else {
                    echo '<span class="tablenav-pages-navspan neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--disabled" aria-disabled="true" tabindex="-1">&rsaquo;</span>';
                    echo '<span class="tablenav-pages-navspan neuroon-btn-v2 neuroon-btn-v2--sm neuroon-btn-v2--disabled" aria-disabled="true" tabindex="-1">&raquo;</span>';
                }
                ?>
            </span>
        </div>
        <br class="clear">
    </div>
    </nav>
<?php endif; ?>

<!-- Bulk Actions Bar (hidden by default) -->
<div id="neuroon-bulk-bar" class="neuroon-bulk-bar-v2">
    <div class="neuroon-bulk-bar-v2-count">
        <strong><span id="neuroon-selected-count" aria-live="polite" aria-atomic="true">0</span></strong>
        <?php esc_html_e('of', 'neuroon-search'); ?>
        <span id="neuroon-total-count">0</span>
        <span id="neuroon-selected-label"><?php esc_html_e('selected products', 'neuroon-search'); ?></span>
    </div>
    <div class="neuroon-bulk-bar-v2-actions">
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary" id="neuroon-bulk-sync" <?php disabled($neuroon_send_blocked); ?>>
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
            <?php esc_html_e('Send selected', 'neuroon-search'); ?>
        </button>
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-bulk-clear">
            <?php esc_html_e('Clear', 'neuroon-search'); ?>
        </button>
    </div>
</div>

<!-- Description Editor Modal - REMOVED (v3.1.0) -->
<!-- Description is now managed 100% in Neuroon Dashboard -->

<!-- Diff Modal (v3.0) -->
<div id="neuroon-diff-modal" class="neuroon-modal-v2 neuroon-hidden" role="dialog" aria-modal="true"
    aria-labelledby="neuroon-diff-modal-title">
    <div class="neuroon-modal-v2-overlay"></div>
    <div class="neuroon-modal-v2-content neuroon-modal-v2--wide">
        <div class="neuroon-modal-v2-header">
            <h2 id="neuroon-diff-modal-title" class="neuroon-modal-v2-title">
                <?php esc_html_e('Differences found', 'neuroon-search'); ?></h2>
            <button type="button" class="neuroon-modal-v2-close neuroon-modal-close"
                aria-label="<?php esc_attr_e('Close modal', 'neuroon-search'); ?>">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('x-circle') ); ?>
            </button>
        </div>
        <div class="neuroon-modal-v2-body">
            <div id="neuroon-diff-loading" class="neuroon-loading-v2">
                <span class="spinner is-active"></span>
                <p><?php esc_html_e('Loading differences...', 'neuroon-search'); ?></p>
            </div>
            <div id="neuroon-diff-content" class="neuroon-hidden">
                <p class="neuroon-diff-intro">
                    <?php esc_html_e('The following fields have different values between WooCommerce and Neuroon:', 'neuroon-search'); ?>
                </p>
                <table class="neuroon-table-v2 neuroon-diff-table" aria-label="<?php esc_attr_e('Field comparison between WooCommerce and Neuroon', 'neuroon-search'); ?>">
                    <thead>
                        <tr>
                            <th scope="col" class="neuroon-col-field"><?php esc_html_e('Field', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('WooCommerce (source)', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Neuroon (current)', 'neuroon-search'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="neuroon-diff-tbody">
                        <!-- Diff rows will be inserted here -->
                    </tbody>
                </table>
                <p class="neuroon-diff-note">
                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info') ); ?>
                    <?php esc_html_e('When sending, WooCommerce data will overwrite Neuroon data.', 'neuroon-search'); ?>
                </p>
            </div>
            <div id="neuroon-diff-error" class="neuroon-hidden" role="alert">
                <p class="neuroon-error-message"></p>
            </div>
        </div>
        <div class="neuroon-modal-v2-footer">
            <a href="#" id="neuroon-diff-edit-btn" class="neuroon-btn-v2 neuroon-btn-v2--secondary" target="_blank">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('edit') ); ?>
                <?php esc_html_e('Edit in WooCommerce', 'neuroon-search'); ?>
                <span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
            </a>
            <button type="button"
                class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-modal-cancel"><?php esc_html_e('Close', 'neuroon-search'); ?></button>
            <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--primary" id="neuroon-diff-sync-btn" <?php disabled($neuroon_send_blocked); ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('send') ); ?>
                <?php esc_html_e('Send to Neuroon', 'neuroon-search'); ?>
            </button>
        </div>
    </div>
</div>

<!-- Description Viewer Modal (v3.1.0 - Read-Only) -->
<div id="neuroon-desc-view-modal" class="neuroon-modal-v2 neuroon-hidden" role="dialog" aria-modal="true"
    aria-labelledby="neuroon-desc-view-title">
    <div class="neuroon-modal-v2-overlay"></div>
    <div class="neuroon-modal-v2-content">
        <div class="neuroon-modal-v2-header">
            <h2 id="neuroon-desc-view-title" class="neuroon-modal-v2-title">
                <?php esc_html_e('Description in Neuroon', 'neuroon-search'); ?></h2>
            <button type="button" class="neuroon-modal-v2-close neuroon-modal-close"
                aria-label="<?php esc_attr_e('Close modal', 'neuroon-search'); ?>">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('x-circle') ); ?>
            </button>
        </div>
        <div class="neuroon-modal-v2-body">
            <div id="neuroon-desc-view-loading" class="neuroon-loading-v2">
                <span class="spinner is-active"></span>
                <p><?php esc_html_e('Loading description...', 'neuroon-search'); ?></p>
            </div>
            <div id="neuroon-desc-view-content" class="neuroon-hidden">
                <div class="neuroon-desc-view-wrap">
                    <textarea id="neuroon-desc-view-text" rows="4" readonly
                        class="neuroon-input-v2 neuroon-readonly-textarea"
                        aria-label="<?php esc_attr_e('Product description', 'neuroon-search'); ?>"></textarea>
                </div>
                <p class="neuroon-desc-view-info">
                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info') ); ?>
                    <?php esc_html_e('This description comes from the Neuroon control panel. Open it there to make changes.', 'neuroon-search'); ?>
                </p>
            </div>
            <div id="neuroon-desc-view-not-synced" class="neuroon-empty-v2 neuroon-hidden">
                <div class="neuroon-empty-v2-icon"><?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('upload-cloud') ); ?></div>
                <p class="neuroon-empty-v2-description"><?php esc_html_e('This product has not been sent to Neuroon yet.', 'neuroon-search'); ?></p>
            </div>
            <div id="neuroon-desc-view-error" class="neuroon-hidden" role="alert">
                <p class="neuroon-error-message"></p>
            </div>
        </div>
        <div class="neuroon-modal-v2-footer">
            <button type="button"
                class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-modal-cancel"><?php esc_html_e('Close', 'neuroon-search'); ?></button>
            <a href="#" id="neuroon-desc-view-dashboard-btn" class="neuroon-btn-v2 neuroon-btn-v2--primary"
                target="_blank">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('external-link') ); ?>
                <?php esc_html_e('Open control panel', 'neuroon-search'); ?>
                <span class="screen-reader-text"><?php esc_html_e('(opens in new tab)', 'neuroon-search'); ?></span>
            </a>
        </div>
    </div>
</div>

<div id="neuroon-aria-live" role="status" aria-live="polite" aria-atomic="true" class="screen-reader-text"></div>

<!-- Confirmation Modal -->
<div id="neuroon-confirm-modal" class="neuroon-modal-v2" style="display:none" role="dialog" aria-modal="true" aria-labelledby="neuroon-confirm-title" aria-describedby="neuroon-confirm-message">
    <div class="neuroon-modal-v2-overlay"></div>
    <div class="neuroon-modal-v2-content" style="max-width:480px">
        <div class="neuroon-modal-v2-header"><h2 id="neuroon-confirm-title"></h2></div>
        <div class="neuroon-modal-v2-body"><p id="neuroon-confirm-message"></p></div>
        <div class="neuroon-modal-v2-footer">
            <button id="neuroon-confirm-cancel" class="neuroon-btn-v2 neuroon-btn-v2--outline" type="button"></button>
            <button id="neuroon-confirm-ok" class="neuroon-btn-v2 neuroon-btn-v2--primary" type="button"></button>
        </div>
    </div>
</div>

<!-- Script Data (passed via wp_localize_script for WP.org compliance) -->
<?php
wp_localize_script('neuroon-product-sync', 'neuroonSync', array(
    'ajaxUrl'             => admin_url('admin-ajax.php'),
    'nonce'               => wp_create_nonce('neuroon_sync_nonce'),
    'driftNonce'          => wp_create_nonce('neuroon_manual_drift_check'),
    'quotaPercent'        => $neuroon_quota_percent,
    'storeTotal'          => (int) $neuroon_total_syncable,
    'checkReconciliation' => !$neuroon_skip_reconciliation_check,
    'gemMissing'          => (bool) $neuroon_send_blocked,
    'i18n'                => array(
        'searchNotActive'            => Neuroon_Product_Sync_Ajax::search_not_active_message(),
        'syncing'                    => __('Sending...', 'neuroon-search'),
        'syncComplete'               => __('Sending completed', 'neuroon-search'),
        /* translators: %s: number of products in the store. */
        'inStore'                    => __('In your store: %s', 'neuroon-search'),
        /* translators: %s: number of products the search can find. */
        'searchable'                 => __('Searchable: %s', 'neuroon-search'),
        /* translators: %s: number of products that do not fit in the plan. */
        'notFitting'                 => __('Do not fit in your plan: %s', 'neuroon-search'),
        /* translators: %s: number of products with errors. */
        'errorsCount'                => __('Errors: %s', 'neuroon-search'),
        'notMeasured'                => __('not measured', 'neuroon-search'),
        'syncError'                  => __('Sending error', 'neuroon-search'),
        'syncCancelled'              => __('Sending cancelled', 'neuroon-search'),
        'syncInterrupted'            => __('Sync was interrupted', 'neuroon-search'),
        'confirmSyncAll'             => __('Send all products?', 'neuroon-search'),
        'confirmSyncSelected'        => __('Send selected products?', 'neuroon-search'),
        'confirmSyncChanges'         => __('Send products with changes?', 'neuroon-search'),
        'confirmTitle'               => __('Confirm', 'neuroon-search'),
        'confirmOk'                  => __('Send', 'neuroon-search'),
        'confirmCancelOk'            => __('Yes, cancel', 'neuroon-search'),
        'cancel'                     => __('Cancel', 'neuroon-search'),
        'ghostTypeProduct'           => __('Product', 'neuroon-search'),
        'ghostTypeVariation'         => __('Variation', 'neuroon-search'),
        'ghostDelete'                => __('Delete', 'neuroon-search'),
        /* translators: 1: current page, 2: total pages, 3: total rows */
        'ghostPageIndicator'         => __('Page %1$d of %2$d (%3$d products)', 'neuroon-search'),
        'unpublishedRemove'          => __('Remove from Neuroon', 'neuroon-search'),
        /* translators: %d: number of selected products */
        'unpublishedSelectedCount'   => __('%d selected', 'neuroon-search'),
        'selectedLabelOne'           => __('selected product', 'neuroon-search'),
        'selectedLabelMany'          => __('selected products', 'neuroon-search'),
        'pluralLocale'               => str_replace('_', '-', determine_locale()),
        /* translators: %d: number of unpublished products still indexed in Neuroon */
        'unpublishedBannerText'      => __('There are %d products indexed in Neuroon that are not published in your store (draft, private, or pending). They may appear in searches. Publish them from WooCommerce or remove them from Neuroon.', 'neuroon-search'),
        /* translators: 1: current page, 2: total pages, 3: total rows */
        'unpublishedPageIndicator'   => __('Page %1$d of %2$d (%3$d products)', 'neuroon-search'),
        'genericError'               => __('Error', 'neuroon-search'),
        'rateLimited'                => __('Too many requests. Please slow down and try again in a minute.', 'neuroon-search'),
        'unauthorized'               => __('Authentication failed. Verify your API key in Settings.', 'neuroon-search'),
        'serverError'                => __('The Neuroon server returned an error. Please try again shortly.', 'neuroon-search'),
        'badRequest'                 => __('The request was rejected. Please refresh and try again.', 'neuroon-search'),
        'circuitBreakerPausedSoon'   => __('Sync paused after too many errors. Will retry automatically shortly.', 'neuroon-search'),
        'productRetried'             => __('Product queued for retry', 'neuroon-search'),
        /* translators: %d: number of orphaned sync rows marked for deletion */
        'ghostCleanupDone'           => __('Marked %d orphaned sync rows for deletion.', 'neuroon-search'),
        'preparing'                  => __('Preparing to send...', 'neuroon-search'),
        'products'                   => __('products', 'neuroon-search'),
        'of'                         => __('of', 'neuroon-search'),
        'sent'                       => __('sent', 'neuroon-search'),
        'checked'                    => __('checked', 'neuroon-search'),
        'minutes'                    => __('min', 'neuroon-search'),
        'detecting'                  => __('Checking for updates...', 'neuroon-search'),
        'detectComplete'             => __('Check completed', 'neuroon-search'),
        'detectError'                => __('Error checking for updates', 'neuroon-search'),
        'changesFound'               => __('updates found', 'neuroon-search'),
        'noChanges'                  => __('No updates needed', 'neuroon-search'),
        'noProductsChecked'          => __('No products to check', 'neuroon-search'),
        'processing'                 => __('Processing...', 'neuroon-search'),
        'cancelling'                 => __('Cancelling...', 'neuroon-search'),
        'descViewTitle'              => __('Description in Neuroon', 'neuroon-search'),
        'loadingDesc'                => __('Loading description...', 'neuroon-search'),
        'descViewError'              => __('Error loading description', 'neuroon-search'),
        'noDescription'              => __('This product has no description in Neuroon.', 'neuroon-search'),
        'openDashboard'              => __('Open control panel', 'neuroon-search'),
        'diffTitle'                  => __('Differences', 'neuroon-search'),
        'loadingDiff'                => __('Loading differences...', 'neuroon-search'),
        'diffError'                  => __('Error loading differences', 'neuroon-search'),
        'noDiff'                     => __('No differences detected', 'neuroon-search'),
        'syncToNeuroon'              => __('Send to Neuroon', 'neuroon-search'),
        'fieldName'                  => __('Name', 'neuroon-search'),
        'fieldPrice'                 => __('Price', 'neuroon-search'),
        'fieldSalePrice'             => __('Sale Price', 'neuroon-search'),
        'fieldDescription'           => __('Description', 'neuroon-search'),
        'fieldStock'                 => __('Stock', 'neuroon-search'),
        'fieldUrl'                   => __('URL', 'neuroon-search'),
        'fieldImageUrl'              => __('Image', 'neuroon-search'),
        'fieldCategory'              => __('Category', 'neuroon-search'),
        'fieldCategories'            => __('Categories', 'neuroon-search'),
        'fieldTags'                  => __('Tags', 'neuroon-search'),
        'timeoutError'               => __('Request timed out. Please try again.', 'neuroon-search'),
        'networkError'               => __('Network error', 'neuroon-search'),
        'errorPrefix'                => __('Error', 'neuroon-search'),
        'errors'                     => __('errors', 'neuroon-search'),
        'dismiss'                    => __('Dismiss', 'neuroon-search'),
        'actions'                    => __('Actions', 'neuroon-search'),
        'retry'                      => __('Retry', 'neuroon-search'),
        'stop'                       => __('Stop', 'neuroon-search'),
        'retrying'                   => __('Retrying...', 'neuroon-search'),
        'confirmRetryFailed'         => __('Retry all failed products?', 'neuroon-search'),
        'confirmCancelSync'          => __('Cancel the sync in progress?', 'neuroon-search'),
        /* translators: %s: number of detected products */
        'reconciliationProductsText' => __('We detected %s products in your Neuroon account that are not registered locally.', 'neuroon-search'),
        'reconciling'                => __('Restoring...', 'neuroon-search'),
        /* translators: %1$d: current page number, %2$d: total pages */
        'reconcileProgress'          => __('Processing page %1$d of %2$d...', 'neuroon-search'),
        'reconcileComplete'          => __('Restore completed', 'neuroon-search'),
        'reconcileError'             => __('Error during restore', 'neuroon-search'),
        /* translators: %1$d: number of products restored, %2$d: number of products needing updates */
        'reconcileResult'            => __('%1$d products restored, %2$d need updates', 'neuroon-search'),
        'confirmDiscard'             => __("Are you sure you want to discard restore?\n\nIf you continue, automatic sending will be enabled and could create duplicate products in Neuroon.", 'neuroon-search'),
        'discardTitle'               => __('Discard restore', 'neuroon-search'),
        'discardOk'                  => __('Discard', 'neuroon-search'),
        'discardSuccess'             => __('Restore discarded. Automatic sending has been reactivated.', 'neuroon-search'),
        'discardError'               => __('Error discarding restore', 'neuroon-search'),
        'queueError'                 => __('Queue error', 'neuroon-search'),
        'fetchError'                 => __('Error fetching products', 'neuroon-search'),
        'noSelection'                => __('No products selected', 'neuroon-search'),
        'noChangesProducts'          => __('No products with changes', 'neuroon-search'),
        'noProducts'                 => __('No products to send', 'neuroon-search'),
        'noFailedProducts'           => __('No failed products', 'neuroon-search'),
        'variationsHidden'           => __('Variants hidden', 'neuroon-search'),
        /* translators: %d: number of variants shown */
        'variationsShown'            => __('%d variants shown', 'neuroon-search'),
        'variationsEmpty'            => __('No variants available', 'neuroon-search'),
        /* translators: %d: number of variants selected */
        'variationsSelected'         => __('%d variants selected', 'neuroon-search'),
        /* translators: %d: number of variants deselected */
        'variationsDeselected'       => __('%d variants deselected', 'neuroon-search'),
        'loading'                    => __('Loading...', 'neuroon-search'),
        'noErrorsFound'              => __('No errors found', 'neuroon-search'),
        'failedToLoadErrors'         => __('Failed to load errors', 'neuroon-search'),
        'unknownError'               => __('Unknown error', 'neuroon-search'),
        'errorsRequeued'             => __('Errors re-queued', 'neuroon-search'),
        'failedRetryErrors'          => __('Failed to retry errors', 'neuroon-search'),
        'planRefreshed'              => __('Plan refreshed', 'neuroon-search'),
        'failedRefreshPlan'          => __('Failed to refresh plan', 'neuroon-search'),
        'quotaExceeded'              => __('Your plan limit has been reached. Please upgrade your plan or refresh plan info.', 'neuroon-search'),
        'syncAllFailed'              => __('All products failed to send. Check your API Key and connection.', 'neuroon-search'),
        'noProductsToSync'           => __('No products found to send. Add products in WooCommerce first.', 'neuroon-search'),
        'syncCancelledInfo'          => __('Sync cancelled.', 'neuroon-search'),
        'productsReverted'           => __('products reverted to pending.', 'neuroon-search'),
        'circuitBreakerPaused'       => __('Sync paused after too many errors. Will retry automatically in {mins} minutes.', 'neuroon-search'),
        'checkSettings'              => __('Check Settings', 'neuroon-search'),
        'syncCompleted'              => __('Sending completed', 'neuroon-search'),
    ),
    'settingsUrl'         => admin_url('admin.php?page=neuroon-search&tab=config'),
));
?>