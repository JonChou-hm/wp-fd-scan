<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_render_manage_forms() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'digages_direct_payment';
    $forms = get_option('digages_dp_saved_forms', []);

    // Handle Bulk Actions: Duplicate & Delete
    if (isset($_POST['digages_desktop_form_submitted']) && wp_verify_nonce($_POST['_wpnonce'], 'digages_bulk_action')) {
        $bulk_action = sanitize_text_field($_POST['bulk_action']);
        $selected_forms = array_map('sanitize_text_field', $_POST['form_id'] ?? []);

        if ($bulk_action && !empty($selected_forms)) {
            if ($bulk_action === 'duplicate') {
                foreach ($selected_forms as $form_id) {
                    if (isset($forms[$form_id])) {
                        $original = $forms[$form_id];
                        $new_id = uniqid(); // Unique ID for new form
                        $new_name = $original['name'] . ' (Copy)';

                        // Avoid name collision
                        $counter = 1;
                        while (isset($forms[$new_id]) || in_array($new_name, wp_list_pluck($forms, 'name'), true)) {
                            $new_id = uniqid();
                            $new_name = $original['name'] . " (Copy {$counter})";
                            $counter++;
                        }

                        $forms[$new_id] = $original;
                        $forms[$new_id]['name'] = $new_name;
                    }
                }
                update_option('digages_dp_saved_forms', $forms);
                echo '<div class="notice notice-success is-dismissible"><p>Forms duplicated successfully.</p></div>';

            } elseif ($bulk_action === 'delete') {
                foreach ($selected_forms as $form_id) {
                    unset($forms[$form_id]);
                    // Optional: Clear cache
                    wp_cache_delete('digages_direct_total_amount_' . $form_id, 'digages_direct');
                    wp_cache_delete('digages_direct_total_records_' . $form_id, 'digages_direct');
                }
                update_option('digages_dp_saved_forms', $forms);
                echo '<div class="notice notice-success is-dismissible"><p>Forms deleted successfully.</p></div>';
            }
        }
    }

    // Pagination
    $per_page = 10;
    $current_page = max(1, intval($_GET['paged'] ?? 1));
    $offset = ($current_page - 1) * $per_page;
    $total_forms = count($forms);
    $total_pages = max(1, ceil($total_forms / $per_page));
    $paged_forms = array_slice($forms, $offset, $per_page, true);
    
// Prepare and run the query
$count = is_array($forms) ? count($forms) : 0;

    if ($count >2)
    {

    $digages_page_title = 'Forms <span class="digage_addnewspace"><span type="button" class="trddbtnot22tr digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" > <i class="bi bi-plus"></i> Add new</span></span>';

    }
    else
    {

    $digages_page_title = 'Forms <span class="digage_addnewspace"><span type="button" class="trddbtnot22tr digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="addform" id="add-new-form"> <i class="bi bi-plus"></i> Add new</span></span>';

    }
    
    $image_url = plugins_url('../../assets/img/formcopy.svg', __FILE__);

    include_once(plugin_dir_path(__FILE__) . '../settings/header.php'); 
    ?>

    <div class="tumaz-direct-container">
        <div class="wrap">
            <form method="post" id="digages-forms-table">
                <?php wp_nonce_field('digages_bulk_action'); ?>

                <!-- Bulk Actions & Pagination -->
                <div class="tablenav top">
                    <div class="alignleft bulkactions">
                        <select name="bulk_action" id="bulk-action-selector-top">
                            <option value="">Bulk Actions</option>
                            <option value="duplicate">Duplicate</option>
                            <option value="delete">Delete</option>
                        </select>
                        <input type="submit" class="button action digagespageaq" name="digages_desktop_form_submitted" value="Apply">
                    </div>

                    <?php 
    if ($count >2)
    {
    $digages_add_form = ' ';
    }
    else
    {
    $digages_add_form = 'data-target="addform" id="add-new-form"'; 
    }
    ?>

                    <div class="alignleft">
                        <span class="digages_dp_date_filter"></span> 
                        <button type="button" class="button digagespageaq digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" <?php echo $digages_add_form; ?> ><i class="bi bi-plus"></i> Add new</button>
                    </div>

                    <div class="tablenav-pages">
                        <span class="displaying-num"><?php echo esc_html($total_forms); ?> items</span>
                        <span class="pagination-links">
                            <?php
                            $base_url = remove_query_arg('paged');
                            ?>
                            <?php if ($current_page > 1): ?>
                                <a href="<?php echo esc_url(add_query_arg('paged', $current_page - 1, $base_url)); ?>">
                                    <span class="tablenav-pages-navspan button digagespagea" aria-hidden="true">&lsaquo;</span>
                                </a>
                                <a href="<?php echo esc_url(add_query_arg('paged', 1, $base_url)); ?>">
                                    <span class="tablenav-pages-navspan button digagespagea" aria-hidden="true">&laquo;</span>
                                </a>
                            <?php else: ?>
                                <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span>
                                <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>
                            <?php endif; ?>

                            <?php echo esc_html($current_page); ?> of <?php echo esc_html($total_pages); ?>

                            <?php if ($current_page < $total_pages): ?>
                                <a href="<?php echo esc_url(add_query_arg('paged', $current_page + 1, $base_url)); ?>">
                                    <span class="next-page button digagespagea" aria-hidden="true">&rsaquo;</span>
                                </a>
                                <a href="<?php echo esc_url(add_query_arg('paged', $total_pages, $base_url)); ?>">
                                    <span class="last-page button digagespagea" aria-hidden="true">&raquo;</span>
                                </a>
                            <?php else: ?>
                                <span class="next-page button disabled" aria-hidden="true">&rsaquo;</span>
                                <span class="last-page button disabled" aria-hidden="true">&raquo;</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <br class="clear" />
                </div>

                <!-- Forms Table -->
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th width="40px"><input type="checkbox" id="select-all" /></th>
                            <th><?php esc_html_e('Title', 'direct-payments-wp'); ?></th>
                            <th><?php esc_html_e('Volume', 'direct-payments-wp'); ?></th>
                            <th><?php esc_html_e('Amount', 'direct-payments-wp'); ?></th>
                            <th><?php esc_html_e('Shortcode', 'direct-payments-wp'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="form-list">
                        <?php if (!empty($paged_forms)): ?>
                            <?php foreach ($paged_forms as $form_id => $form_data): ?>
                                <?php
                                $cache_key_amount = 'digages_direct_total_amount_' . $form_id;
                                $cache_key_count = 'digages_direct_total_records_' . $form_id;

                                $total_amount = wp_cache_get($cache_key_amount, 'digages_direct');
                                $total_records = wp_cache_get($cache_key_count, 'digages_direct');

                                if (false === $total_amount || false === $total_records) {
                                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                                    $total_amount = $wpdb->get_var(
                                        $wpdb->prepare(
                                            "SELECT SUM(amount) FROM %i WHERE `digages_form_id` = %s",
                                            $table_name,
                                            $form_id
                                        )
                                    );
                                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                                    $total_records = $wpdb->get_var(
                                        $wpdb->prepare(
                                            "SELECT COUNT(*) FROM %i WHERE `digages_form_id` = %s",
                                            $table_name,
                                            $form_id
                                        )
                                    );

                                    wp_cache_set($cache_key_amount, $total_amount, 'digages_direct', 300);
                                    wp_cache_set($cache_key_count, $total_records, 'digages_direct', 300);
                                }

                                include_once(plugin_dir_path(__FILE__) . '../../functions/getcurrency.php');
                                $currency = wp_kses_post($form_data['fields']['currency']);
                                $currencysign = digages_get_currency_sign($currency);
                                ?>
                                <tr>
                                    <td style="padding-left: 18px;"><input type="checkbox" name="form_id[]" value="<?php echo esc_attr($form_id); ?>" /></td>
                                    <td>
                                        <strong><?php echo esc_html($form_data['name']); ?></strong>
                                        <div class="row-actions">
                                            <span class="edit edit-form eedtbt digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="addform" id="add-new-form"
                                                  data-id="<?php echo esc_attr($form_id); ?>"
                                                  data-name="<?php echo esc_html($form_data['name']); ?>"
                                                  data-amount="<?php echo esc_html($form_data['fields']['amount']); ?>"
                                                  data-submit-text="<?php echo esc_html($form_data['fields']['submit_text']); ?>"
                                                  data-redirect-url="<?php echo esc_html($form_data['fields']['redirect_url']); ?>"
                                                  data-currency="<?php echo esc_html($form_data['fields']['currency']); ?>"
                                                  data-phone="<?php echo $form_data['fields']['phone'] ? 'true' : 'false'; ?>"
                                                  data-description="<?php echo $form_data['fields']['description'] ? 'true' : 'false'; ?>">
                                                Edit
                                            </span> |
                                            <span class="eedtbt">
                                                <?php
                                                $url = add_query_arg(
                                                    array(
                                                        'form_id' => $form_id,
                                                        '_wpnonce' => wp_create_nonce('pagination_nonce'),
                                                    ),
                                                    admin_url('admin.php?page=direct-payment-view-form')
                                                );
                                                ?>
                                                <a href="<?php echo esc_url($url); ?>">View</a>
                                            </span> |
                                            <span class="delete delete-form edeletbt" data-id="<?php echo esc_attr($form_id); ?>">
                                                Delete
                                            </span>
                                        </div>
                                    </td>
                                    <td><?php echo $total_records > 0 ? esc_html(number_format($total_records)) : '-'; ?></td>
                                    <td><?php echo $total_amount > 0 ? wp_kses_post($currencysign . number_format((float)$total_amount, 2)) : '-'; ?></td>
                                    <td>
                                        <span class="copy-target">[digagesdp_form id="<?php echo esc_attr($form_id); ?>"]</span>
                                        <span class="copy-trigger"><img src="<?php echo esc_url($image_url); ?>" alt="Copy" /></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5">
                                    <div class="container text-center digages_no_recordstable">
                                        <div class="rowt rowt-colts-1">
                                            <div class="colt">Start by adding a direct payments form below<br/><br/></div>
                                            <div class="colt">
                                                <button type="button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="addform" id="add-new-form">
                                                    <i class="bi bi-plus"></i> Add new
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th><input type="checkbox" id="select-all" /></th>
                            <th><?php esc_html_e('Title', 'direct-payments-wp'); ?></th>
                            <th><?php esc_html_e('Volume', 'direct-payments-wp'); ?></th>
                            <th><?php esc_html_e('Amount', 'direct-payments-wp'); ?></th>
                            <th><?php esc_html_e('Shortcode', 'direct-payments-wp'); ?></th>
                        </tr>
                    </tfoot>
                </table>
            </form>
        </div>
    </div>

    <?php
    include_once(plugin_dir_path(__FILE__) . 'pop.php');
    wp_enqueue_script('payment-methodsxs', plugin_dir_url(__FILE__) . '../../assets/js/adminformidcopy.js', array('jquery'), time(), true);
    ?>
    
    <?php
}