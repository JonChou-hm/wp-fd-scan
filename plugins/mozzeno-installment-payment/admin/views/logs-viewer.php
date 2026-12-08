<?php
/**
 * Logs Viewer Page
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file included in a method scope; variables are local, not global.

// Handle clear logs action
if (isset($_POST['mozzeno_clear_logs']) && check_admin_referer('mozzeno_clear_logs_nonce')) {
    Mozzeno_Logger::clear_all_logs();
    echo '<div class="notice notice-success"><p>' . esc_html__('All logs have been cleared.', 'mozzeno-installment-payment') . '</p></div>';
}

// Get filter parameters
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading filter/pagination GET params for admin display, not processing form data.
$level_filter = isset($_GET['level']) ? sanitize_text_field(wp_unslash($_GET['level'])) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$page_num = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1;
$per_page = 50;
$offset   = ($page_num - 1) * $per_page;

// Check if table exists
global $wpdb;
$table_name = $wpdb->prefix . 'mozzeno_log';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$table_exists = $wpdb->get_var(
    $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name))
) === $table_name;

if (!$table_exists) {
    echo '<div class="wrap mozzeno-logs-wrap">';
    echo '<h1>' . esc_html__('mozzeno Logs', 'mozzeno-installment-payment') . '</h1>';
    echo '<div class="notice notice-error"><p>';
    echo esc_html__('The logs table does not exist. Please deactivate and reactivate the plugin to create the tables.', 'mozzeno-installment-payment');
    echo '</p></div>';
    echo '</div>';
    return;
}

// Get logs
$logs = Mozzeno_Logger::get_logs(array(
    'level' => $level_filter,
    'limit' => $per_page,
    'offset' => $offset,
));

$total_logs = Mozzeno_Logger::get_log_count($level_filter);
$total_pages = ceil($total_logs / $per_page);
?>

<div class="wrap mozzeno-logs-wrap">
    <h1><?php esc_html_e('mozzeno Logs', 'mozzeno-installment-payment'); ?></h1>
    
    <div class="notice notice-info inline" style="margin: 15px 0;">
        <p>
            <strong><?php esc_html_e('Total logs:', 'mozzeno-installment-payment'); ?></strong> <?php echo esc_html((string) $total_logs); ?>
            <?php if ($level_filter) : ?>
                (<?php echo esc_html($level_filter); ?>)
            <?php endif; ?>
        </p>
    </div>
    
    <div class="mozzeno-logs-filters">
        <form method="get">
            <input type="hidden" name="page" value="mozzeno-logs">
            
            <div class="filter-group">
                <label for="level"><?php esc_html_e('Filter by Level:', 'mozzeno-installment-payment'); ?></label>
                <select name="level" id="level">
                    <option value=""><?php esc_html_e('All Levels', 'mozzeno-installment-payment'); ?></option>
                    <option value="DEBUG" <?php selected($level_filter, 'DEBUG'); ?>>DEBUG</option>
                    <option value="INFO" <?php selected($level_filter, 'INFO'); ?>>INFO</option>
                    <option value="WARNING" <?php selected($level_filter, 'WARNING'); ?>>WARNING</option>
                    <option value="ERROR" <?php selected($level_filter, 'ERROR'); ?>>ERROR</option>
                    <option value="CRITICAL" <?php selected($level_filter, 'CRITICAL'); ?>>CRITICAL</option>
                </select>
            </div>
            
            <button type="submit" class="button"><?php esc_html_e('Filter', 'mozzeno-installment-payment'); ?></button>
            <a href="?page=mozzeno-logs" class="button"><?php esc_html_e('Reset', 'mozzeno-installment-payment'); ?></a>
        </form>
        
        <form method="post" style="display: inline-block; margin-left: 20px;">
            <?php wp_nonce_field('mozzeno_clear_logs_nonce'); ?>
            <button type="submit" name="mozzeno_clear_logs" class="button button-secondary" onclick="return confirm(<?php echo wp_json_encode(__('Are you sure you want to clear all logs?', 'mozzeno-installment-payment')); ?>);">
                <?php esc_html_e('Clear All Logs', 'mozzeno-installment-payment'); ?>
            </button>
        </form>
    </div>
    
    <?php if (empty($logs)) : ?>
        <div class="mozzeno-empty-logs">
            <p><?php esc_html_e('No logs found.', 'mozzeno-installment-payment'); ?></p>
        </div>
    <?php else : ?>
        <div class="mozzeno-logs-table">
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 10%;"><?php esc_html_e('Level', 'mozzeno-installment-payment'); ?></th>
                        <th style="width: 15%;"><?php esc_html_e('Date', 'mozzeno-installment-payment'); ?></th>
                        <th style="width: 50%;"><?php esc_html_e('Message', 'mozzeno-installment-payment'); ?></th>
                        <th style="width: 10%;"><?php esc_html_e('Order ID', 'mozzeno-installment-payment'); ?></th>
                        <th style="width: 15%;"><?php esc_html_e('Context', 'mozzeno-installment-payment'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log) : ?>
                        <tr>
                            <td>
                                <span class="log-level log-level-<?php echo esc_attr(strtolower($log->level)); ?>">
                                    <?php echo esc_html($log->level); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html($log->created_at); ?></td>
                            <td><?php echo esc_html($log->message); ?></td>
                            <td>
                                <?php if ($log->id_order) : ?>
                                    <a href="<?php echo esc_url(admin_url('post.php?post=' . $log->id_order . '&action=edit')); ?>">
                                        #<?php echo esc_html((string) $log->id_order); ?>
                                    </a>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($log->context)) : ?>
                                    <details>
                                        <summary><?php esc_html_e('View', 'mozzeno-installment-payment'); ?></summary>
                                        <pre style="font-size: 11px; max-height: 200px; overflow: auto;"><?php echo esc_html($log->context); ?></pre>
                                    </details>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if ($total_pages > 1) : ?>
            <div class="mozzeno-logs-pagination">
                <?php
                $pagination_args = array(
                    'base' => add_query_arg('paged', '%#%'),
                    'format' => '',
                    'current' => $page_num,
                    'total' => $total_pages,
                    'prev_text' => '&laquo;',
                    'next_text' => '&raquo;',
                );
                echo wp_kses_post(
                    paginate_links($pagination_args)
                );
                ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
