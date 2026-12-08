<?php
/**
 * Member Management Module
 *
 * Handles user table extension, admin actions, and export.
 *
 * @package MemberMagix
 */

declare(strict_types=1);

namespace MemberMagix\Module;

if (!defined('ABSPATH')) {
    exit;
}

class MemberManagement {
    /**
     * Initialize module: hooks for user table, admin actions, export.
     */
    public static function init(): void {
        // Extend users table
        add_filter('manage_users_columns', [__CLASS__, 'add_user_columns']);
        add_action('manage_users_custom_column', [__CLASS__, 'render_user_columns'], 10, 3);
        add_filter('manage_users_sortable_columns', [__CLASS__, 'make_columns_sortable']);

        // Admin actions
        add_action('admin_action_mmax_export_users', [__CLASS__, 'export_users_csv']);

        // Admin menu — keep submenu for backward compatibility with URLs and export action
        add_action('admin_menu', [__CLASS__, 'add_admin_menu']);

        // Search functionality
        add_action('pre_user_query', [__CLASS__, 'extend_user_search']);

        // Bulk actions
        add_filter('bulk_actions-users', [__CLASS__, 'add_bulk_actions']);
        add_filter('handle_bulk_actions-users', [__CLASS__, 'handle_bulk_actions'], 10, 3);

        // Admin notices
        add_action('admin_notices', [__CLASS__, 'admin_notices']);
    }

    /**
     * Add custom columns to users table.
     *
     * @param array $columns
     * @return array
     */
    public static function add_user_columns($columns): array {
        $columns['mmax_terms_accepted'] = __('Terms Accepted', 'membermagix');
        $columns['mmax_membership_level'] = __('Membership Level', 'membermagix');
        $columns['mmax_registration_date'] = __('Registration Date', 'membermagix');
        $columns['mmax_last_login'] = __('Last Login', 'membermagix');
        return $columns;
    }

    /**
     * Render custom columns in users table.
     *
     * @param string $value
     * @param string $column_name
     * @param int $user_id
     * @return string
     */
    public static function render_user_columns($value, $column_name, $user_id): string {
        switch ($column_name) {
            case 'mmax_terms_accepted':
                $has_terms = \MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user_id);
                $terms_date = \MemberMagix\Helper\MMAX_Helpers::get_terms_acceptance_date($user_id);
                
                if ($has_terms && $terms_date) {
                    return sprintf(
                        '<span class="dashicons dashicons-yes-alt mmax-status-icon success" title="%s"></span> %s',
                        esc_attr__('Terms accepted', 'membermagix'),
                        esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($terms_date))
                    );
                } else {
                    return '<span class="dashicons dashicons-no-alt mmax-status-icon error" title="Not accepted"></span> ' .
                           '<span class="mmax-status-icon neutral">' . esc_html__('Free', 'membermagix') . '</span>';
                }

            case 'mmax_membership_level':
                return '<span style="color: #666;">' . esc_html(apply_filters('mmax_user_membership_label', __('Free', 'membermagix'), $user_id)) . '</span>';

            case 'mmax_registration_date':
                $user = get_user_by('ID', $user_id);
                if ($user) {
                    return \MemberMagix\Helper\MMAX_Helpers::format_date($user->user_registered, 'M j, Y');
                }
                return '';

            case 'mmax_last_login':
                $last_login = get_user_meta($user_id, 'mmax_last_login', true);
                if ($last_login) {
                    $decrypted = \MemberMagix\Helper\MMAX_Encryption::decrypt_user_meta($last_login);
                    if (is_array($decrypted) && isset($decrypted['date'])) {
                        return esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($decrypted['date']));
                    }
                }
                return '<span class="mmax-status-icon neutral">' . esc_html__('Never', 'membermagix') . '</span>';

            default:
                return $value;
        }
    }

    /**
     * Make columns sortable.
     *
     * @param array $columns
     * @return array
     */
    public static function make_columns_sortable($columns): array {
        $columns['mmax_terms_accepted'] = 'mmax_terms_accepted';
        $columns['mmax_registration_date'] = 'user_registered';
        return $columns;
    }

    /**
     * Add admin menu for member management.
     */
    public static function add_admin_menu(): void {
        add_submenu_page(
            'mmax-settings',
            __('Members', 'membermagix'),
            __('Members', 'membermagix'),
            'manage_options',
            'mmax-member-management',
            [__CLASS__, 'render_admin_page']
        );
    }

    /**
     * Render admin page.
     */
    public static function render_admin_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin page routing, nonce checked per-action.
        $action = sanitize_key(wp_unslash($_GET['action'] ?? ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $user_id = absint($_GET['user_id'] ?? 0);

        switch ($action) {
            case 'edit_terms':
                self::render_edit_terms_page($user_id);
                break;
            default:
                self::render_member_list_page();
                break;
        }
    }

    /**
     * Render member list page.
     */
    public static function render_member_list_page(): void {
        $per_page = 50;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination parameter.
        $paged = max(1, absint($_GET['paged'] ?? 1));
        $offset = ($paged - 1) * $per_page;

        // Get paginated users
        $user_query = new \WP_User_Query([
            'number' => $per_page,
            'offset' => $offset,
            'orderby' => 'registered',
            'order' => 'DESC',
            'count_total' => true,
        ]);

        $users = $user_query->get_results();
        $total_users = $user_query->get_total();

        // Stats use total counts (lightweight query)
        $stats = [
            'total' => $total_users,
            'terms_accepted' => 0,
            'terms_not_accepted' => 0,
        ];

        foreach ($users as $user) {
            if (\MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user->ID)) {
                $stats['terms_accepted']++;
            } else {
                $stats['terms_not_accepted']++;
            }
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('MemberMagix Members', 'membermagix'); ?></h1>

            <div class="mmax-stats-grid">
                <div class="mmax-stat-card">
                    <h3 class="total-members"><?php esc_html_e('Total Members', 'membermagix'); ?></h3>
                    <p><?php echo esc_html($stats['total']); ?></p>
                </div>

                <div class="mmax-stat-card">
                    <h3 class="terms-accepted"><?php esc_html_e('Terms Accepted', 'membermagix'); ?></h3>
                    <p><?php echo esc_html($stats['terms_accepted']); ?></p>
                </div>

                <div class="mmax-stat-card">
                    <h3 class="terms-not-accepted"><?php esc_html_e('Terms Not Accepted', 'membermagix'); ?></h3>
                    <p><?php echo esc_html($stats['terms_not_accepted']); ?></p>
                </div>
            </div>

            <div class="mmax-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?action=mmax_export_users&_wpnonce=' . wp_create_nonce('mmax_export_users'))); ?>"
                   class="button button-primary">
                    <?php esc_html_e('Export to CSV', 'membermagix'); ?>
                </a>

                <a href="<?php echo esc_url(admin_url('users.php')); ?>" class="button">
                    <?php esc_html_e('View All Users', 'membermagix'); ?>
                </a>
            </div>

            <div class="mmax-member-list">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('User', 'membermagix'); ?></th>
                            <th><?php esc_html_e('Email', 'membermagix'); ?></th>
                            <th><?php esc_html_e('Membership Level', 'membermagix'); ?></th>
                            <th><?php esc_html_e('Terms Accepted', 'membermagix'); ?></th>
                            <th><?php esc_html_e('Registration Date', 'membermagix'); ?></th>
                            <th><?php esc_html_e('Last Login', 'membermagix'); ?></th>
                            <th><?php esc_html_e('Actions', 'membermagix'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($user->display_name); ?></strong>
                                    <br>
                                    <small><?php echo esc_html($user->user_login); ?></small>
                                </td>
                                <td><?php echo esc_html($user->user_email); ?></td>
                                <td>
                                    <span style="color:#666;"><?php echo esc_html(apply_filters('mmax_user_membership_label', __('Free', 'membermagix'), $user->ID)); ?></span>
                                </td>
                                <td>
                                    <?php
                                    $has_terms = \MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user->ID);
                                    $terms_date = \MemberMagix\Helper\MMAX_Helpers::get_terms_acceptance_date($user->ID);

                                    if ($has_terms && $terms_date) {
                                        echo '<span class="dashicons dashicons-yes-alt mmax-status-icon success"></span> ';
                                        echo esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($terms_date));
                                    } else {
                                        echo '<span class="dashicons dashicons-no-alt mmax-status-icon error" title="Not accepted"></span> ';
                                        esc_html_e('Not accepted', 'membermagix');
                                    }
                                    ?>
                                </td>
                                <td><?php echo esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($user->user_registered)); ?></td>
                                <td>
                                    <?php
                                    $last_login = get_user_meta($user->ID, 'mmax_last_login', true);
                                    if ($last_login) {
                                        $decrypted = \MemberMagix\Helper\MMAX_Encryption::decrypt_user_meta($last_login);
                                        if (is_array($decrypted) && isset($decrypted['date'])) {
                                            echo esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($decrypted['date']));
                                        } else {
                                            esc_html_e('Never', 'membermagix');
                                        }
                                    } else {
                                        esc_html_e('Never', 'membermagix');
                                    }
                                    ?>
                                </td>
                                <td>
                                    <a href="<?php echo esc_url(admin_url('user-edit.php?user_id=' . $user->ID)); ?>"
                                       class="button button-small">
                                        <?php esc_html_e('Edit', 'membermagix'); ?>
                                    </a>

                                    <a href="<?php echo esc_url(admin_url('admin.php?page=mmax-member-management&action=edit_terms&user_id=' . $user->ID . '&_wpnonce=' . wp_create_nonce('mmax_edit_terms'))); ?>"
                                       class="button button-small">
                                        <?php esc_html_e('Edit Terms', 'membermagix'); ?>
                                    </a>
                                    <?php do_action('mmax_member_row_actions', $user); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php
                $total_pages = ceil($total_users / $per_page);
                if ($total_pages > 1) {
                    echo '<div class="tablenav"><div class="tablenav-pages">';
                    echo wp_kses_post(paginate_links([
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'prev_text' => '&laquo;',
                        'next_text' => '&raquo;',
                        'total' => $total_pages,
                        'current' => $paged,
                    ]));
                    echo '</div></div>';
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render edit terms page.
     */
    public static function render_edit_terms_page(int $user_id): void {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'mmax_edit_terms')) {
            wp_die(esc_html__('Security check failed.', 'membermagix'));
        }

        $user = get_user_by('ID', $user_id);
        if (!$user) {
            wp_die(esc_html__('User not found.', 'membermagix'));
        }

        $has_terms = \MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user_id);
        $terms_date = \MemberMagix\Helper\MMAX_Helpers::get_terms_acceptance_date($user_id);

        if ($_POST && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mmax_edit_terms_nonce'] ?? '')), 'mmax_edit_terms_action')) {
            $action = isset($_POST['terms_action']) ? sanitize_text_field(wp_unslash($_POST['terms_action'])) : '';
            
            if ($action === 'accept') {
                $terms_data = [
                    'accepted' => true,
                    'date' => current_time('mysql'),
                    'ip' => \MemberMagix\Helper\MMAX_Helpers::get_client_ip(),
                    'admin_edited' => true,
                    'admin_user' => get_current_user_id(),
                ];
                $encrypted_terms = \MemberMagix\Helper\MMAX_Encryption::encrypt_user_meta($terms_data);
                update_user_meta($user_id, 'mmax_terms_accepted', $encrypted_terms);
                
                \MemberMagix\Helper\MMAX_Helpers::log_admin_action('terms_accepted_admin', [
                    'user_id' => $user_id,
                    'admin_user' => get_current_user_id(),
                ]);
                
                echo '<div class="notice notice-success"><p>' . esc_html__('Terms acceptance updated successfully!', 'membermagix') . '</p></div>';
            } elseif ($action === 'revoke') {
                delete_user_meta($user_id, 'mmax_terms_accepted');
                
                \MemberMagix\Helper\MMAX_Helpers::log_admin_action('terms_revoked_admin', [
                    'user_id' => $user_id,
                    'admin_user' => get_current_user_id(),
                ]);
                
                echo '<div class="notice notice-success"><p>' . esc_html__('Terms acceptance revoked successfully!', 'membermagix') . '</p></div>';
            }
            
            $has_terms = \MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user_id);
            $terms_date = \MemberMagix\Helper\MMAX_Helpers::get_terms_acceptance_date($user_id);
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Edit Terms Acceptance', 'membermagix'); ?></h1>
            
            <div class="mmax-user-info">
                <h2><?php echo esc_html($user->display_name); ?></h2>
                <p><strong><?php esc_html_e('Email:', 'membermagix'); ?></strong> <?php echo esc_html($user->user_email); ?></p>
                <p><strong><?php esc_html_e('Username:', 'membermagix'); ?></strong> <?php echo esc_html($user->user_login); ?></p>
                <p><strong><?php esc_html_e('Registration Date:', 'membermagix'); ?></strong> <?php echo esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($user->user_registered)); ?></p>
            </div>

            <div class="mmax-terms-status">
                <h3><?php esc_html_e('Terms & Conditions Status', 'membermagix'); ?></h3>
                
                <?php if ($has_terms && $terms_date): ?>
                    <p class="terms-accepted">
                        <span class="dashicons dashicons-yes-alt mmax-status-icon success"></span>
                        <?php esc_html_e('Terms accepted on:', 'membermagix'); ?> 
                        <?php echo esc_html(\MemberMagix\Helper\MMAX_Helpers::format_date($terms_date)); ?>
                    </p>
                <?php else: ?>
                    <p class="terms-not-accepted">
                        <span class="dashicons dashicons-no-alt mmax-status-icon error"></span>
                        <?php esc_html_e('Terms not accepted', 'membermagix'); ?>
                    </p>
                <?php endif; ?>

                <form method="post">
                    <?php wp_nonce_field('mmax_edit_terms_action', 'mmax_edit_terms_nonce'); ?>
                    
                    <p>
                        <label>
                            <input type="radio" name="terms_action" value="accept" <?php checked(!$has_terms); ?> />
                            <?php esc_html_e('Accept terms on behalf of user', 'membermagix'); ?>
                        </label>
                    </p>
                    
                    <p>
                        <label>
                            <input type="radio" name="terms_action" value="revoke" <?php checked($has_terms); ?> />
                            <?php esc_html_e('Revoke terms acceptance', 'membermagix'); ?>
                        </label>
                    </p>
                    
                    <p>
                        <input type="submit" class="button button-primary" value="<?php esc_attr_e('Update Terms Status', 'membermagix'); ?>" />
                        <a href="<?php echo esc_url(admin_url('admin.php?page=mmax-member-management')); ?>" class="button">
                            <?php esc_html_e('Cancel', 'membermagix'); ?>
                        </a>
                    </p>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Sanitize a value for safe CSV output (prevent formula injection).
     *
     * @param mixed $value
     * @return string
     */
    private static function sanitize_csv_field($value): string {
        $value = (string) $value;
        if (isset($value[0]) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            $value = "'" . $value;
        }
        return $value;
    }

    /**
     * Export users to CSV.
     */
    public static function export_users_csv(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'membermagix'));
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'mmax_export_users')) {
            wp_die(esc_html__('Security check failed.', 'membermagix'));
        }

        $users = get_users([
            'number' => -1,
            'orderby' => 'registered',
            'order' => 'DESC',
        ]);

        $filename = 'mmax-members-' . gmdate('Y-m-d') . '.csv';

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing CSV to php://output.
        $output = fopen('php://output', 'w');
        
        // CSV headers
        fputcsv($output, [
            __('User ID', 'membermagix'),
            __('Username', 'membermagix'),
            __('Display Name', 'membermagix'),
            __('Email', 'membermagix'),
            __('Membership Level', 'membermagix'),
            __('Subscription Status', 'membermagix'),
            __('Registration Date', 'membermagix'),
            __('Terms Accepted', 'membermagix'),
            __('Terms Acceptance Date', 'membermagix'),
            __('Last Login', 'membermagix'),
        ]);

        foreach ($users as $user) {
            $has_terms = \MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user->ID);
            $terms_date = \MemberMagix\Helper\MMAX_Helpers::get_terms_acceptance_date($user->ID);
            
            $last_login = get_user_meta($user->ID, 'mmax_last_login', true);
            $last_login_date = '';
            if ($last_login) {
                $decrypted = \MemberMagix\Helper\MMAX_Encryption::decrypt_user_meta($last_login);
                if (is_array($decrypted) && isset($decrypted['date'])) {
                    $last_login_date = $decrypted['date'];
                }
            }

            // Membership level and subscription status — add-ons can filter these.
            $membership_level = apply_filters('mmax_user_membership_label', __('Free', 'membermagix'), $user->ID);
            $subscription_status = apply_filters('mmax_user_subscription_status', __('N/A', 'membermagix'), $user->ID);

            fputcsv($output, array_map([__CLASS__, 'sanitize_csv_field'], [
                $user->ID,
                $user->user_login,
                $user->display_name,
                $user->user_email,
                $membership_level,
                $subscription_status,
                $user->user_registered,
                $has_terms ? __('Yes', 'membermagix') : __('No', 'membermagix'),
                $terms_date ?: '',
                $last_login_date ?: __('Never', 'membermagix'),
            ]));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Writing CSV to php://output.
        fclose($output);
        exit;
    }

    /**
     * Extend user search to include MMAX data.
     */
    public static function extend_user_search($query): void {
        if (!is_admin()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WP core user search parameter.
        $search_term = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
        if (empty($search_term)) {
            return;
        }

        // Add meta query for terms acceptance
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for member search.
        $meta_query = [
            'relation' => 'OR',
            [
                'key' => 'mmax_terms_accepted',
                'value' => $search_term,
                'compare' => 'LIKE',
            ],
        ];

        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for member search.
        $query->set('meta_query', $meta_query);
    }

    /**
     * Add bulk actions.
     *
     * @param array $actions
     * @return array
     */
    public static function add_bulk_actions($actions): array {
        $actions['mmax_export_selected'] = __('Export Selected to CSV', 'membermagix');
        $actions['mmax_accept_terms'] = __('Accept Terms for Selected', 'membermagix');
        $actions['mmax_revoke_terms'] = __('Revoke Terms for Selected', 'membermagix');
        return $actions;
    }

    /**
     * Handle bulk actions.
     *
     * @param string $redirect_to
     * @param string $action
     * @param array $user_ids
     * @return string
     */
    public static function handle_bulk_actions($redirect_to, $action, $user_ids): string {
        if (!current_user_can('manage_options')) {
            return $redirect_to;
        }

        switch ($action) {
            case 'mmax_export_selected':
                self::export_selected_users_csv($user_ids);
                break;
                
            case 'mmax_accept_terms':
                foreach ($user_ids as $user_id) {
                    $terms_data = [
                        'accepted' => true,
                        'date' => current_time('mysql'),
                        'ip' => \MemberMagix\Helper\MMAX_Helpers::get_client_ip(),
                        'admin_edited' => true,
                        'admin_user' => get_current_user_id(),
                    ];
                    $encrypted_terms = \MemberMagix\Helper\MMAX_Encryption::encrypt_user_meta($terms_data);
                    update_user_meta($user_id, 'mmax_terms_accepted', $encrypted_terms);
                }
                $redirect_to = add_query_arg('mmax_bulk_terms_accepted', count($user_ids), $redirect_to);
                break;
                
            case 'mmax_revoke_terms':
                foreach ($user_ids as $user_id) {
                    delete_user_meta($user_id, 'mmax_terms_accepted');
                }
                $redirect_to = add_query_arg('mmax_bulk_terms_revoked', count($user_ids), $redirect_to);
                break;
        }

        return $redirect_to;
    }

    /**
     * Export selected users to CSV.
     */
    public static function export_selected_users_csv($user_ids): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'membermagix'));
        }

        $users = get_users([
            'include' => $user_ids,
            'orderby' => 'registered',
            'order' => 'DESC',
        ]);

        $filename = 'mmax-selected-members-' . gmdate('Y-m-d') . '.csv';

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing CSV to php://output.
        $output = fopen('php://output', 'w');
        
        // CSV headers
        fputcsv($output, [
            __('User ID', 'membermagix'),
            __('Username', 'membermagix'),
            __('Display Name', 'membermagix'),
            __('Email', 'membermagix'),
            __('Registration Date', 'membermagix'),
            __('Terms Accepted', 'membermagix'),
            __('Terms Acceptance Date', 'membermagix'),
        ]);

        foreach ($users as $user) {
            $has_terms = \MemberMagix\Helper\MMAX_Helpers::has_accepted_terms($user->ID);
            $terms_date = \MemberMagix\Helper\MMAX_Helpers::get_terms_acceptance_date($user->ID);

            fputcsv($output, array_map([__CLASS__, 'sanitize_csv_field'], [
                $user->ID,
                $user->user_login,
                $user->display_name,
                $user->user_email,
                $user->user_registered,
                $has_terms ? __('Yes', 'membermagix') : __('No', 'membermagix'),
                $terms_date ?: '',
            ]));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Writing CSV to php://output.
        fclose($output);
        exit;
    }

    /**
     * Display admin notices.
     */
    public static function admin_notices(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin notice from redirect.
        if (isset($_GET['mmax_bulk_terms_accepted'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $count = absint($_GET['mmax_bulk_terms_accepted']);
            echo '<div class="notice notice-success is-dismissible"><p>' .
                 /* translators: %d: number of users */
                 sprintf(esc_html__('Terms accepted for %d users.', 'membermagix'), intval($count)) .
                 '</p></div>';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin notice from redirect.
        if (isset($_GET['mmax_bulk_terms_revoked'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $count = absint($_GET['mmax_bulk_terms_revoked']);
            echo '<div class="notice notice-success is-dismissible"><p>' .
                 /* translators: %d: number of users */
                 sprintf(esc_html__('Terms revoked for %d users.', 'membermagix'), intval($count)) .
                 '</p></div>';
        }
    }
} 