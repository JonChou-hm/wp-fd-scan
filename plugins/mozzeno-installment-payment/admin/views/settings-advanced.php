<?php
/**
 * Advanced Settings Tab
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_woocommerce')) {
    wp_die(esc_html__('Unauthorized access', 'mozzeno-installment-payment'));
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file included in a method scope; variables are local, not global.
$excluded_categories = get_option('mozzeno_excluded_categories', '');
$allowed_countries = get_option('mozzeno_allowed_countries', '');
$stock_hours = get_option('mozzeno_stock_reservation_hours', '72');
$auto_release = get_option('mozzeno_auto_release_stock', '1');
$release_statuses = get_option('mozzeno_stock_release_statuses', 'loan_application.cancelled,loan.declined,loan.cancelled');

$categories = Mozzeno_Admin::get_product_categories();
$countries = Mozzeno_Admin::get_countries();

$selected_categories = !empty($excluded_categories) ? explode(',', $excluded_categories) : array();
$selected_countries = !empty($allowed_countries) ? explode(',', $allowed_countries) : array();
$selected_statuses = !empty($release_statuses) ? explode(',', $release_statuses) : array();
?>

<form method="post" action="options.php">
    <?php settings_fields('mozzeno_advanced_settings'); ?>
    
    <h2><?php esc_html_e('Business Rules', 'mozzeno-installment-payment'); ?></h2>
    
    <div class="notice notice-info inline">
        <p><?php esc_html_e('Advanced settings for fine-tuning mozzeno integration. Leave empty to allow all categories/countries.', 'mozzeno-installment-payment'); ?></p>
    </div>
    
    <table class="form-table">
        <tbody>
            <!-- Excluded Categories -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_excluded_categories"><?php esc_html_e('Excluded Categories', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <select name="mozzeno_excluded_categories_select[]" id="mozzeno_excluded_categories" class="mozzeno-select2" multiple>
                        <?php foreach ($categories as $category) : ?>
                            <option value="<?php echo esc_attr($category['id']); ?>" <?php echo in_array($category['id'], $selected_categories) ? 'selected' : ''; ?>>
                                <?php echo esc_html($category['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="mozzeno_excluded_categories" id="mozzeno_excluded_categories_hidden" value="<?php echo esc_attr($excluded_categories); ?>">
                    <p class="description">
                        <?php esc_html_e('Select product categories to exclude from mozzeno financing. Products in these categories will not show mozzeno as a payment option.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Allowed Countries -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_allowed_countries"><?php esc_html_e('Allowed Countries', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <select name="mozzeno_allowed_countries_select[]" id="mozzeno_allowed_countries" class="mozzeno-select2" multiple>
                        <?php foreach ($countries as $country) : ?>
                            <option value="<?php echo esc_attr($country['code']); ?>" <?php echo in_array($country['code'], $selected_countries) ? 'selected' : ''; ?>>
                                <?php echo esc_html($country['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="mozzeno_allowed_countries" id="mozzeno_allowed_countries_hidden" value="<?php echo esc_attr($allowed_countries); ?>">
                    <p class="description">
                        <?php esc_html_e('Restrict mozzeno to specific countries. Leave empty to allow all countries.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
    
    <h2><?php esc_html_e('Stock Management', 'mozzeno-installment-payment'); ?></h2>
    
    <table class="form-table">
        <tbody>
            <!-- Stock Release Statuses (moved to top for better grouping) -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_stock_release_statuses"><?php esc_html_e('Stock release statuses', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <select name="mozzeno_stock_release_statuses_select[]" id="mozzeno_stock_release_statuses" class="mozzeno-select2" multiple>
                        <option value="loan_application.cancelled" <?php echo in_array('loan_application.cancelled', $selected_statuses) ? 'selected' : ''; ?>>
                            <?php esc_html_e('Application cancelled', 'mozzeno-installment-payment'); ?>
                        </option>
                        <option value="loan.declined" <?php echo in_array('loan.declined', $selected_statuses) ? 'selected' : ''; ?>>
                            <?php esc_html_e('Application declined', 'mozzeno-installment-payment'); ?>
                        </option>
                        <option value="loan.cancelled" <?php echo in_array('loan.cancelled', $selected_statuses) ? 'selected' : ''; ?>>
                            <?php esc_html_e('Application completed and cancelled', 'mozzeno-installment-payment'); ?>
                        </option>
                    </select>
                    <input type="hidden" name="mozzeno_stock_release_statuses" id="mozzeno_stock_release_statuses_hidden" value="<?php echo esc_attr($release_statuses); ?>">
                    <p class="description">
                        <?php esc_html_e('Select loan statuses which trigger immediate stock release (uses webhooks).', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Auto Release Stock -->
            <tr>
                <th scope="row">
                    <label for="mozzeno_auto_release_stock"><?php esc_html_e('Automatic stock release', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <label class="mozzeno-toggle-switch">
                        <input type="checkbox" name="mozzeno_auto_release_stock" id="mozzeno_auto_release_stock" value="1" <?php checked($auto_release, '1'); ?>>
                        <span class="mozzeno-toggle-slider"></span>
                        <span class="mozzeno-toggle-label">
                            <?php echo $auto_release === '1' ? esc_html__('Enabled', 'mozzeno-installment-payment') : esc_html__('Disabled', 'mozzeno-installment-payment'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Enable automatic stock release for expired reservations. Beware: stock will be released regardless of the related loan application status; a minimum of 72 hours is recommended.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
            
            <!-- Stock Reservation Hours -->
            <tr class="mozzeno-conditional-field" data-depends-on="mozzeno_auto_release_stock">
                <th scope="row">
                    <label for="mozzeno_stock_reservation_hours"><?php esc_html_e('Stock reservation duration (hours)', 'mozzeno-installment-payment'); ?></label>
                </th>
                <td>
                    <input type="number" name="mozzeno_stock_reservation_hours" id="mozzeno_stock_reservation_hours" value="<?php echo esc_attr($stock_hours); ?>" min="1" class="small-text">
                    <span><?php esc_html_e('Hours', 'mozzeno-installment-payment'); ?></span>
                    <p class="description">
                        <?php esc_html_e('Maximum hours to hold stock while waiting for loan approval. After this period, stock is automatically released by the cron job.', 'mozzeno-installment-payment'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
    
    <h2><?php esc_html_e('Automatic stock cleanup (Cron)', 'mozzeno-installment-payment'); ?></h2>
    
    <div class="mozzeno-cron-info">
        <div class="notice notice-info inline">
            <p>
                <strong><?php esc_html_e('What is this?', 'mozzeno-installment-payment'); ?></strong><br>
                <?php esc_html_e('The cron job automatically releases stock for expired mozzeno payment reservations. This prevents stock from staying blocked indefinitely when customers abandon payment.', 'mozzeno-installment-payment'); ?>
            </p>
        </div>
        
        <?php
        $next_scheduled = wp_next_scheduled('mozzeno_cleanup_expired_stock');
        if ($next_scheduled) {
            $next_run = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $next_scheduled);
            echo '<p><strong>' . esc_html__('Next scheduled run:', 'mozzeno-installment-payment') . '</strong> ' . esc_html($next_run) . '</p>';
        } else {
            echo '<p class="mozzeno-warning">' . esc_html__('The cron job is not scheduled. Please deactivate and reactivate the plugin.', 'mozzeno-installment-payment') . '</p>';
        }
        ?>
        
        <div style="margin-top: 15px;">
            <button type="button" id="mozzeno-test-cron" class="button button-secondary">
                <span class="dashicons dashicons-update" style="margin-top: 3px;"></span>
                <?php esc_html_e('Test cron now', 'mozzeno-installment-payment'); ?>
            </button>
            <span id="mozzeno-cron-result" style="margin-left: 10px;"></span>
        </div>
    </div>
    
    <?php submit_button(); ?>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
