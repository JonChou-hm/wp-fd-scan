<?php
/**
 * Product Sync Hooks
 * Detects product changes and marks them for re-sync
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';

class Neuroon_Product_Sync_Hooks
{

    public static function register_hooks()
    {
        add_action('admin_notices', array(__CLASS__, 'show_sync_notices'));
        add_action('admin_init', array(__CLASS__, 'log_unreadable_credential_once'));
        add_action('admin_init', array(__CLASS__, 'recheck_credential_on_neuroon_screens'));
        add_action('admin_init', array('Neuroon_Families_Reconciler', 'reconcile'));

        if (!class_exists('Neuroon_Dependency_Checker') || !Neuroon_Dependency_Checker::is_woocommerce_active()) {
            return;
        }

        add_action('woocommerce_update_product', array(__CLASS__, 'on_product_updated'), 10, 1);
        add_action('woocommerce_update_product_variation', array(__CLASS__, 'on_product_updated'), 10, 1);
        add_action('woocommerce_new_product', array(__CLASS__, 'on_product_created'), 10, 1);
        add_action('woocommerce_new_product_variation', array(__CLASS__, 'on_product_created'), 10, 1);
        add_action('before_delete_post', array(__CLASS__, 'on_product_deleted'), 5, 1);
        add_action('woocommerce_product_set_stock', array(__CLASS__, 'on_stock_changed'), 10, 1);
        add_action('woocommerce_variation_set_stock', array(__CLASS__, 'on_stock_changed'), 10, 1);
        add_action('transition_post_status', array(__CLASS__, 'on_status_change'), 10, 3);

        add_action('woocommerce_save_product_variation', array(__CLASS__, 'on_variation_saved'), 10, 2);
        add_action('woocommerce_delete_product_variation', array(__CLASS__, 'on_variation_deleted'), 10, 1);
    }

    /**
     * Handle product update
     */
    private static $processed_ids = array();

    public static function on_product_updated($product_id)
    {
        if (class_exists('Neuroon_Product_Importer') && Neuroon_Product_Importer::is_importing()) {
            return;
        }

        if (isset(self::$processed_ids[$product_id])) {
            return;
        }
        self::$processed_ids[$product_id] = true;

        $post_type = get_post_type($product_id);
        if ($post_type !== 'product' && $post_type !== 'product_variation') {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (get_transient('neuroon_syncing_from_api_' . $product_id)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Product {$product_id} update ignored (syncing from API)");
            }
            return;
        }

        $sync_status = Neuroon_Product_Sync_DB::get_product_status($product_id);
        if (!$sync_status) {
            return;
        }

        $product = wc_get_product($product_id);
        if ($product) {
            $current_type = $product->get_type();
            $stored_type = $sync_status->product_type;

            if ($stored_type && $stored_type !== $current_type) {
                if ($stored_type === 'variable' && $current_type === 'simple') {
                    $count = Neuroon_Product_Sync_DB::mark_variations_for_delete($product_id);
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        neuroon_log("Neuroon: Product {$product_id} changed from variable to simple. {$count} variations marked for delete.");
                    }
                }
            }

            Neuroon_Product_Sync_DB::update_product_type($product_id, $current_type);
        }

        if ($sync_status->status === 'SYNCED') {
            Neuroon_Product_Sync_DB::update_status($product_id, 'PENDING');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Product {$product_id} marked for re-sync (was modified)");
            }
        } elseif ($sync_status->status === 'ERROR') {
            Neuroon_Product_Sync_DB::reset_retry_count($product_id);
            Neuroon_Product_Sync_DB::update_status($product_id, 'PENDING');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Product {$product_id} re-queued for sync (was modified while in ERROR state)");
            }
        } elseif ($sync_status->status === 'SYNCING') {
            Neuroon_Product_Sync_DB::set_has_changes($product_id, true);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Product {$product_id} modified while SYNCING, flagged for re-sync after completion");
            }
        } elseif ($sync_status->status === 'NOT_SYNCED'
            && self::retired_row_is_storefront_visible($product_id, $product)) {
            Neuroon_Product_Sync_DB::update_status($product_id, 'PENDING');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Product {$product_id} edited while retired from the index, marked for re-sync");
            }
        }
    }

    private static function retired_row_is_storefront_visible($product_id, $product)
    {
        if (!Neuroon_Product_Sync_Manager::is_product_publicly_visible($product_id)) {
            return false;
        }

        $parent_id = ($product && $product->is_type('variation')) ? $product->get_parent_id() : 0;
        if ($parent_id) {
            return Neuroon_Product_Sync_Manager::is_product_publicly_visible($parent_id);
        }

        return true;
    }

    /**
     * Handle new product creation
     */
    public static function on_product_created($product_id)
    {
        if (class_exists('Neuroon_Product_Importer') && Neuroon_Product_Importer::is_importing()) {
            return;
        }

        $post_type = get_post_type($product_id);
        if ($post_type !== 'product' && $post_type !== 'product_variation') {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Only queue publicly visible products (published, no password)
        // Drafts, private, and password-protected products are not queued
        // They will be queued when published via on_status_change()
        if (!Neuroon_Product_Sync_Manager::is_product_publicly_visible($product_id)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: New product {$product_id} not queued (not publicly visible)");
            }
            return;
        }

        // Auto-queue new products for sync if auto-sync is enabled (default: true)
        if (get_option('neuroon_autosync_enabled', true)) {
            if ($post_type === 'product_variation') {
                $parent_id = wp_get_post_parent_id($product_id);
                Neuroon_Product_Sync_DB::upsert_product_with_parent($product_id, 'PENDING', $parent_id, true);
            } else {
                Neuroon_Product_Sync_DB::upsert_product($product_id, 'PENDING');
            }
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: New product {$product_id} queued for auto-sync");
            }
        } else {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: New product {$product_id} created (auto-sync disabled)");
            }
        }
    }

    /**
     * Handle product deletion
     */
    public static function on_product_deleted($post_id)
    {
        $post_type = get_post_type($post_id);
        if ($post_type !== 'product' && $post_type !== 'product_variation') {
            return;
        }

        self::retire_deleted_combinations($post_id, $post_type);

        $had_variations = Neuroon_Product_Sync_DB::get_variations_by_parent($post_id);
        if (!empty($had_variations)) {
            $count = Neuroon_Product_Sync_DB::mark_variations_for_delete($post_id);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Parent {$post_id} deleted. {$count} variations processed for cascade delete.");
            }
        }

        self::mark_deleted_sync_row($post_id);
    }

    private static function retire_deleted_combinations($post_id, $post_type)
    {
        if ('product' === $post_type) {
            Neuroon_Combination_Index::retire($post_id);
            Neuroon_Product_Sync_Manager::forget_family_counts($post_id);
            return;
        }

        Neuroon_Combination_Index::retire((int) get_post_field('post_parent', $post_id), $post_id);
    }

    private static function mark_deleted_sync_row($post_id)
    {
        $sync_status = Neuroon_Product_Sync_DB::get_product_status($post_id);

        if (!$sync_status) {
            return;
        }

        if (Neuroon_Product_Sync_DB::was_ever_synced($sync_status)) {
            Neuroon_Product_Sync_DB::update_status($post_id, 'PENDING_DELETE');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log(sprintf(
                    'Neuroon: Product %d marked for deletion (was %s)',
                    $post_id,
                    $sync_status->status
                ));
            }
        } else {
            Neuroon_Product_Sync_DB::delete_product($post_id);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Product {$post_id} removed from sync table (was never synced)");
            }
        }
    }

    /**
     * Handle stock changes
     */
    public static function on_stock_changed($product)
    {
        $product_id = $product->get_id();
        self::on_product_updated($product_id);
    }

    public static function on_status_change($new_status, $old_status, $post)
    {
        $ignored = !in_array($post->post_type, array('product', 'product_variation'), true)
            || $new_status === $old_status
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE);

        if ($ignored) {
            return;
        }

        $product_id = $post->ID;
        $leaves_storefront = self::leaves_storefront($new_status);

        if ($post->post_type === 'product') {
            self::cascade_variations_for_status($product_id, $old_status, $new_status, $leaves_storefront);
        }

        if ($leaves_storefront) {
            self::retire_combinations_leaving_storefront($post);
        }

        $sync_status = Neuroon_Product_Sync_DB::get_product_status($product_id);

        if (!$sync_status) {
            return;
        }

        self::settle_sync_row_for_status($product_id, $old_status, $new_status, $sync_status);
    }

    private static function unpublished_statuses()
    {
        return array('draft', 'private', 'pending', 'auto-draft', 'future');
    }

    private static function leaves_storefront($new_status)
    {
        return $new_status === 'trash' || in_array($new_status, self::unpublished_statuses(), true);
    }

    private static function cascade_variations_for_status($product_id, $old_status, $new_status, $leaves_storefront)
    {
        if ($leaves_storefront) {
            $cascaded = Neuroon_Product_Sync_DB::mark_variations_for_delete($product_id);
            if ($cascaded > 0 && defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Parent {$product_id} left the storefront ({$old_status} -> {$new_status}), {$cascaded} variations marked for deletion");
            }
        } elseif ($new_status === 'publish') {
            $restored = Neuroon_Product_Sync_DB::restore_variations_from_delete($product_id);
            if ($restored > 0 && defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Parent {$product_id} published again, {$restored} variations restored for re-sync");
            }
        }
    }

    private static function retire_combinations_leaving_storefront($post)
    {
        if ($post->post_type === 'product_variation') {
            Neuroon_Combination_Index::retire((int) $post->post_parent, $post->ID);
            return;
        }

        Neuroon_Combination_Index::retire($post->ID);
        Neuroon_Product_Sync_Manager::forget_family_counts($post->ID);
    }

    private static function settle_sync_row_for_status($product_id, $old_status, $new_status, $sync_status)
    {
        if ($new_status === 'trash') {
            self::mark_deleted_if_synced($product_id, $sync_status, "Neuroon: Product {$product_id} trashed, marked for deletion");
        } elseif ($old_status === 'trash') {
            self::mark_row_status($product_id, 'PENDING', "Neuroon: Product {$product_id} restored from trash, marked for re-sync");
        } elseif ($new_status === 'publish' && $sync_status->status === 'NOT_SYNCED') {
            self::mark_row_status($product_id, 'PENDING', "Neuroon: Product {$product_id} republished after index removal, marked for re-sync");
        } elseif (in_array($new_status, self::unpublished_statuses(), true)) {
            self::mark_deleted_if_synced($product_id, $sync_status, sprintf(
                'Neuroon: Product %d unpublished (%s → %s), marked for deletion from Neuroon',
                $product_id,
                $old_status,
                $new_status
            ));
        } elseif (in_array($sync_status->status, array('SYNCED', 'PENDING_DELETE', 'ERROR_DELETE'), true)) {
            self::mark_row_status($product_id, 'PENDING', sprintf(
                'Neuroon: Product %d status changed (%s → %s), marked for re-sync',
                $product_id,
                $old_status,
                $new_status
            ));
        }
    }

    private static function mark_deleted_if_synced($product_id, $sync_status, $log_message)
    {
        if (Neuroon_Product_Sync_DB::was_ever_synced($sync_status)) {
            self::mark_row_status($product_id, 'PENDING_DELETE', $log_message);
        }
    }

    private static function mark_row_status($product_id, $status, $log_message)
    {
        Neuroon_Product_Sync_DB::update_status($product_id, $status);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            neuroon_log($log_message);
        }
    }

    /**
     * Show admin notices about sync status
     */
    public static function log_unreadable_credential_once()
    {
        if (!neuroon_credential_is_unreadable()) {
            delete_transient('neuroon_unreadable_credential_logged');
            return;
        }

        if (get_transient('neuroon_unreadable_credential_logged')) {
            return;
        }

        if (file_exists(NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
            Neuroon_Activity_Logger::log(
                'key_unreadable',
                __('The stored API Key could not be decrypted. Search is disabled on the storefront until the key is re-entered.', 'neuroon-search'),
                array(),
                'error'
            );
        }

        set_transient('neuroon_unreadable_credential_logged', 1, DAY_IN_SECONDS);
    }

    public static function recheck_credential_on_neuroon_screens()
    {
        if (!is_admin() || wp_doing_ajax() || !current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'neuroon') !== 0 || !get_option('neuroon_verified', false) || neuroon_credential_is_unreadable()) {
            return;
        }

        if (get_transient('neuroon_credential_rechecked')) {
            return;
        }

        set_transient('neuroon_credential_rechecked', 1, MINUTE_IN_SECONDS);
        $shop_info = Neuroon_Product_Sync_Manager::get_shop_info(true);
        Neuroon_Product_Sync_Manager::remember_gem_state(Neuroon_Product_Sync_Manager::gem_state_of($shop_info));
    }

    private static function announceable_pending_count($pending_count)
    {
        if ($pending_count <= 0 || !get_option('neuroon_verified') || Neuroon_Product_Sync_Manager::store_lacks_gem()) {
            return 0;
        }

        return $pending_count;
    }

    public static function show_sync_notices()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (empty($page) || strpos($page, 'neuroon') !== 0) {
            return;
        }

        if (neuroon_credential_is_unreadable()) {
            ?>
            <div class="notice notice-error neuroon-notice-v2 neuroon-notice-v2--error">
                <div class="neuroon-notice-v2-content">
                    <p>
                        <strong><?php esc_html_e('Neuroon: the stored API Key can no longer be decrypted.', 'neuroon-search'); ?></strong>
                        <?php esc_html_e('This usually happens after rotating the WordPress AUTH_KEY salt. Please re-enter your API Key in Settings to restore the connection.', 'neuroon-search'); ?>
                    </p>
                </div>
            </div>
            <?php
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';
        if ('neuroon-search' !== $page) {
            return;
        }
        if ('' === $tab) {
            $tab = get_option('neuroon_verified') ? 'sync' : 'config';
        }
        if ($tab === 'sync' || $tab === 'products') {
            return;
        }

        if (get_transient('neuroon_reconciliation_notice')) {
            return;
        }

        $cache_key = 'neuroon_pending_count';
        $pending_count = get_transient($cache_key);
        if ($pending_count === false) {
            $pending_count = Neuroon_Product_Sync_DB::count_by_status('PENDING');
            set_transient($cache_key, $pending_count, MINUTE_IN_SECONDS);
        }

        $pending_count = self::announceable_pending_count($pending_count);

        if ($pending_count > 0) {
            ?>
            <div class="notice notice-info is-dismissible neuroon-notice-v2 neuroon-notice-v2--info neuroon-notice-v2--dismissible">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info') ); ?>
                <div class="neuroon-notice-v2-content">
                    <p>
                        <strong><?php esc_html_e('Neuroon:', 'neuroon-search'); ?></strong>
                        <?php
                        printf(
                            esc_html(
                                /* translators: %d: number of products pending synchronization */
                                _n(
                                    'You have %d product pending synchronization.',
                                    'You have %d products pending synchronization.',
                                    $pending_count,
                                    'neuroon-search'
                                )
                            ),
                            (int) $pending_count
                        );
                        ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=sync')); ?>" class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm neuroon-ml-md">
                            <?php esc_html_e('Go to Products', 'neuroon-search'); ?>
                        </a>
                    </p>
                </div>
            </div>
            <?php
        }

        $error_count = get_transient('neuroon_error_count');
        if ($error_count === false) {
            $error_count = Neuroon_Product_Sync_DB::count_by_status('ERROR');
            set_transient('neuroon_error_count', $error_count, MINUTE_IN_SECONDS);
        }
        if ($error_count > 0) {
            ?>
            <div class="notice notice-error is-dismissible neuroon-notice-v2 neuroon-notice-v2--error neuroon-notice-v2--dismissible">
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-circle') ); ?>
                <div class="neuroon-notice-v2-content">
                    <p>
                        <strong><?php esc_html_e('Neuroon:', 'neuroon-search'); ?></strong>
                        <?php
                        printf(
                            esc_html(
                                /* translators: %d: number of products that failed to sync */
                                _n(
                                    '%d product failed to sync.',
                                    '%d products failed to sync.',
                                    $error_count,
                                    'neuroon-search'
                                )
                            ),
                            (int) $error_count
                        );
                        ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=sync')); ?>" class="neuroon-btn-v2 neuroon-btn-v2--outline neuroon-btn-v2--sm neuroon-ml-md">
                            <?php esc_html_e('View Errors', 'neuroon-search'); ?>
                        </a>
                    </p>
                </div>
            </div>
            <?php
        }
    }

    // ========================================
    // VARIATION HANDLERS (v4.0.0)
    // ========================================

    public static function on_variation_saved($variation_id, $loop_index)
    {
        $variation = wc_get_product($variation_id);
        if (!$variation || !$variation->is_type('variation')) {
            return;
        }

        $parent_id = $variation->get_parent_id();
        $sync_status = Neuroon_Product_Sync_DB::get_product_status($variation_id);

        if ($sync_status && $sync_status->status === 'SYNCED') {
            Neuroon_Product_Sync_DB::update_status($variation_id, 'PENDING');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} marked for re-sync");
            }
        } elseif ($sync_status && $sync_status->status === 'ERROR') {
            Neuroon_Product_Sync_DB::reset_retry_count($variation_id);
            Neuroon_Product_Sync_DB::update_status($variation_id, 'PENDING');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} re-queued (was modified while in ERROR)");
            }
        } elseif ($sync_status && $sync_status->status === 'SYNCING') {
            Neuroon_Product_Sync_DB::set_has_changes($variation_id, true);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} modified while SYNCING, flagged for re-sync after completion");
            }
        } elseif ($sync_status && $sync_status->status === 'NOT_SYNCED'
            && self::retired_row_is_storefront_visible($variation_id, $variation)) {
            Neuroon_Product_Sync_DB::update_status($variation_id, 'PENDING');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} edited while retired from the index, marked for re-sync");
            }
        } elseif (!$sync_status && get_option('neuroon_autosync_enabled', true)) {
            Neuroon_Product_Sync_DB::upsert_product_with_parent(
                $variation_id,
                'PENDING',
                $parent_id,
                true
            );
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: New variation {$variation_id} queued for sync");
            }
        } elseif ($sync_status && $sync_status->status === 'PENDING' && (empty($sync_status->is_variation) || empty($sync_status->parent_product_id))) {
            Neuroon_Product_Sync_DB::upsert_product_with_parent(
                $variation_id,
                'PENDING',
                $parent_id,
                true
            );
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} backfilled with parent linkage");
            }
        }

        $parent_sync = Neuroon_Product_Sync_DB::get_product_status($parent_id);
        if ($parent_sync && $parent_sync->status === 'SYNCED') {
            Neuroon_Product_Sync_DB::set_has_changes($parent_id, true);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Parent {$parent_id} flagged for re-sync (variation {$variation_id} changed)");
            }
        }
    }

    public static function on_variation_deleted($variation_id)
    {
        Neuroon_Combination_Index::retire((int) get_post_field('post_parent', $variation_id), (int) $variation_id);

        $sync_status = Neuroon_Product_Sync_DB::get_product_status($variation_id);

        if (Neuroon_Product_Sync_DB::was_ever_synced($sync_status)) {
            Neuroon_Product_Sync_DB::update_status($variation_id, 'PENDING_DELETE');
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} marked for deletion");
            }
        } elseif ($sync_status) {
            Neuroon_Product_Sync_DB::delete_product($variation_id);
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Variation {$variation_id} removed from sync table");
            }
        }
    }
}
