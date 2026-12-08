<?php
/**
 * Reports Tab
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

// Get statistics
global $wpdb;
$res_table = $wpdb->prefix . 'mozzeno_stock_reservation';

$stats = array(
    'active'    => 0,
    'expired'   => 0,
    'confirmed' => 0,
    'released'  => 0,
);

// Active reservations
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$stats['active'] = (int) $wpdb->get_var(
    $wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE status = %s AND expiry_date > NOW()',
        $res_table,
        'active'
    )
);

// Expired (need cleanup)
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$stats['expired'] = (int) $wpdb->get_var(
    $wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE status = %s AND expiry_date <= NOW()',
        $res_table,
        'active'
    )
);

// Confirmed
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$stats['confirmed'] = (int) $wpdb->get_var(
    $wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE status = %s',
        $res_table,
        'confirmed'
    )
);

// Released
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$stats['released'] = (int) $wpdb->get_var(
    $wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE status = %s',
        $res_table,
        'released'
    )
);

// Last execution
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$last_execution = $wpdb->get_var(
    $wpdb->prepare(
        'SELECT MAX(updated_at) FROM %i WHERE status = %s AND release_reason = %s',
        $res_table,
        'released',
        'expired'
    )
);

if ($last_execution) {
    $last_execution = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($last_execution));
} else {
    $last_execution = __('Never', 'mozzeno-installment-payment');
}
?>

<div class="mozzeno-reports-wrap">
    <h2><?php esc_html_e('Stock reservation statistics', 'mozzeno-installment-payment'); ?></h2>
    
    <div class="mozzeno-stats-grid">
        <div class="mozzeno-stat-card stat-active">
            <div class="stat-icon">📦</div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['active']); ?></div>
                <div class="stat-label"><?php esc_html_e('Active reservations', 'mozzeno-installment-payment'); ?></div>
            </div>
        </div>
        
        <div class="mozzeno-stat-card stat-expired">
            <div class="stat-icon">⏰</div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['expired']); ?></div>
                <div class="stat-label"><?php esc_html_e('Expired (cleanup needed)', 'mozzeno-installment-payment'); ?></div>
            </div>
        </div>
        
        <div class="mozzeno-stat-card stat-confirmed">
            <div class="stat-icon">✅</div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['confirmed']); ?></div>
                <div class="stat-label"><?php esc_html_e('Confirmed', 'mozzeno-installment-payment'); ?></div>
            </div>
        </div>
        
        <div class="mozzeno-stat-card stat-released">
            <div class="stat-icon">🔓</div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['released']); ?></div>
                <div class="stat-label"><?php esc_html_e('Released', 'mozzeno-installment-payment'); ?></div>
            </div>
        </div>
    </div>
    
    <div class="mozzeno-cron-status">
        <h3><?php esc_html_e('Automatic stock cleanup (Cron)', 'mozzeno-installment-payment'); ?></h3>
        
        <div class="mozzeno-info-box">
            <div class="info-row">
                <span class="info-label"><?php esc_html_e('Last run:', 'mozzeno-installment-payment'); ?></span>
                <span class="info-value"><?php echo esc_html($last_execution); ?></span>
            </div>
            
            <?php
            $next_scheduled = wp_next_scheduled('mozzeno_cleanup_expired_stock');
            if ($next_scheduled) {
                $next_run = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $next_scheduled);
                ?>
                <div class="info-row">
                    <span class="info-label"><?php esc_html_e('Next run:', 'mozzeno-installment-payment'); ?></span>
                    <span class="info-value"><?php echo esc_html($next_run); ?></span>
                </div>
                <?php
            } else {
                ?>
                <div class="info-row error">
                    <span class="info-label"><?php esc_html_e('Status:', 'mozzeno-installment-payment'); ?></span>
                    <span class="info-value"><?php esc_html_e('The cron job is not scheduled. Please deactivate and reactivate the plugin.', 'mozzeno-installment-payment'); ?></span>
                </div>
                <?php
            }
            ?>
            
            <div class="info-row">
                <span class="info-label"><?php esc_html_e('Cron command:', 'mozzeno-installment-payment'); ?></span>
                <div class="info-value">
                    <code class="mozzeno-cron-command">0 */6 * * * php /var/www/html/wp-cron.php</code>
                    <p class="description">
                        <?php esc_html_e('Add this command to your server crontab (runs every 6 hours):', 'mozzeno-installment-payment'); ?>
                    </p>
                    <code class="mozzeno-cron-command">
                        0 */6 * * * php <?php echo esc_html(ABSPATH); ?>wp-cron.php
                    </code>
                </div>
            </div>
        </div>
        
        <div class="notice notice-info inline">
            <p>
                <strong>ℹ️ <?php esc_html_e('What is this?', 'mozzeno-installment-payment'); ?></strong><br>
                <?php esc_html_e('The cron job automatically releases stock for expired mozzeno payment reservations. This prevents stock from staying blocked indefinitely when customers abandon payment.', 'mozzeno-installment-payment'); ?>
            </p>
        </div>
    </div>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
