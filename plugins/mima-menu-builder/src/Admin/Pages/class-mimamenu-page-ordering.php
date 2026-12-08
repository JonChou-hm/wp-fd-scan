<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Page_Ordering {

    public function handle_post() {
        if (!mimamenu_user_can_manage_plugin()) {
            return;
        }

        if (empty($_POST['mimamenu_ordering_save'])) {
            return;
        }

        check_admin_referer('mimamenu_ordering_save', 'mimamenu_ordering_nonce');

        $settings = MimaMenu_Orders_Service::update_settings($_POST);

        // Auto-create Checkout page when ordering is enabled.
        MimaMenu_Orders_Service::ensure_checkout_page();
        MimaMenu_Orders_Service::ensure_order_status_page();

        // Checkout fields (simple repeater)
        $fields = isset($_POST['fields']) && is_array($_POST['fields']) ? map_deep(wp_unslash($_POST['fields']), 'sanitize_text_field') : [];
        $fields_clean = [];
        foreach ($fields as $f) {
            if (!is_array($f)) continue;
            $k = isset($f['key']) ? sanitize_key($f['key']) : '';
            if ($k === '') continue;
            $fields_clean[] = [
                'key' => $k,
                'label' => isset($f['label']) ? sanitize_text_field($f['label']) : ucfirst($k),
                'type' => isset($f['type']) ? sanitize_key($f['type']) : 'text',
                'required' => !empty($f['required']) ? 1 : 0,
                'enabled' => !isset($f['enabled']) || !empty($f['enabled']) ? 1 : 0,
            ];
        }
        if ($fields_clean) {
            MimaMenu_Orders_Service::update_checkout_fields($fields_clean);
        }

        // Zones
        $zones = isset($_POST['zones']) && is_array($_POST['zones']) ? map_deep(wp_unslash($_POST['zones']), 'sanitize_text_field') : [];
        $zones_clean = [];
        foreach ($zones as $z) {
            if (!is_array($z)) continue;
            $name = isset($z['zone_name']) ? sanitize_text_field($z['zone_name']) : '';
            if ($name === '') continue;
            $zones_clean[] = [
                'zone_name' => $name,
                'fee' => isset($z['fee']) ? (float) $z['fee'] : 0,
                'is_active' => !isset($z['is_active']) || !empty($z['is_active']) ? 1 : 0,
            ];
        }
        MimaMenu_Orders_Service::upsert_zones($zones_clean);

        wp_safe_redirect(add_query_arg('ezm_notice', 'saved', menu_page_url('mimamenu_ordering', false)));
        exit;
    }


    public function render() {
        if (!mimamenu_user_can_manage_plugin()) {
            echo '<div class="notice notice-error"><p>Access denied.</p></div>';
            return;
        }

        $settings = MimaMenu_Orders_Service::get_settings();
        $fields = MimaMenu_Orders_Service::get_checkout_fields();
        $zones = MimaMenu_Orders_Service::list_zones();

        $payment_methods = MimaMenu_Orders_Service::get_payment_methods();

        ?>
        <div class="wrap mimamenu-page-wrap">
            <div class="mimamenu-page-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__('Ordering', 'mima-menu-builder'); ?></h1>
                    <div class="mimamenu-subhint"><?php echo esc_html__('Configure ordering, delivery zones, payment methods and checkout fields.', 'mima-menu-builder'); ?></div>
                </div>
                <div class="mimamenu-toolbar">
                    <button type="submit" form="em-ordering-form" class="em-btn em-btn-primary">Save</button>
                </div>
            </div>

            <form method="post" id="em-ordering-form">
                <?php wp_nonce_field('mimamenu_ordering_save', 'mimamenu_ordering_nonce'); ?>
                <input type="hidden" name="mimamenu_ordering_save" value="1">

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Enable</div>
                    <label class="em-field-inline"><input type="checkbox" name="enabled" value="1" <?php checked(!empty($settings['enabled'])); ?>> Enable Ordering</label>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Order types</div>
                    <div class="em-row">
                        <label class="em-field-inline"><input type="checkbox" name="allow_delivery" value="1" <?php checked(!empty($settings['allow_delivery'])); ?>> Delivery</label>
                        <label class="em-field-inline"><input type="checkbox" name="allow_pickup" value="1" <?php checked(!empty($settings['allow_pickup'])); ?>> Pickup</label>
                    </div>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Minimum order</div>
                    <label class="em-field-inline"><input type="checkbox" name="min_order_enabled" value="1" <?php checked(!empty($settings['min_order_enabled'])); ?>> Enable minimum order</label>
                    <div class="em-row" style="margin-top:10px;">
                        <input class="regular-text" type="number" step="0.01" name="min_order_amount" value="<?php echo esc_attr($settings['min_order_amount']); ?>" placeholder="Minimum subtotal">
                    </div>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Tax</div>
                    <label class="em-field-inline"><input type="checkbox" name="tax_enabled" value="1" <?php checked(!empty($settings['tax_enabled'])); ?>> Enable tax</label>
                    <div class="em-row" style="margin-top:10px;">
                        <select name="tax_type">
                            <option value="percent" <?php selected($settings['tax_type'], 'percent'); ?>>Percent</option>
                            <option value="fixed" <?php selected($settings['tax_type'], 'fixed'); ?>>Fixed</option>
                        </select>
                        <input type="number" step="0.01" name="tax_value" value="<?php echo esc_attr($settings['tax_value']); ?>" placeholder="Tax value">
                    </div>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Tip</div>
                    <label class="em-field-inline"><input type="checkbox" name="tip_enabled" value="1" <?php checked(!empty($settings['tip_enabled'])); ?>> Enable tip</label>
                    <div class="em-row" style="margin-top:10px;">
                        <select name="tip_type">
                            <option value="percent" <?php selected($settings['tip_type'], 'percent'); ?>>Percent</option>
                            <option value="fixed" <?php selected($settings['tip_type'], 'fixed'); ?>>Fixed</option>
                        </select>
                        <input type="number" step="0.01" name="tip_value" value="<?php echo esc_attr($settings['tip_value']); ?>" placeholder="Tip value">
                    </div>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Delivery fee</div>
                    <div class="em-row">
                        <select name="delivery_fee_mode">
                            <option value="zone" <?php selected($settings['delivery_fee_mode'], 'zone'); ?>>By zone</option>
                            <option value="fixed" <?php selected($settings['delivery_fee_mode'], 'fixed'); ?>>Fixed</option>
                        </select>
                        <input type="number" step="0.01" name="delivery_fee_fixed" value="<?php echo esc_attr($settings['delivery_fee_fixed']); ?>" placeholder="Fixed delivery fee">
                    </div>

                    <div class="em-section-title" style="margin-top:12px;">Delivery zones</div>
                    <div class="mimamenu-table-wrap" style="margin-top:10px;">
                    <table class="wp-list-table widefat striped" id="em-zones-table">
                    <thead><tr><th>Zone name</th><th>Fee</th><th>Active</th><th></th></tr></thead>
                    <tbody>
                    <?php
                    $z_index = 0;
                    foreach ((array)$zones as $z):
                        ?>
                        <tr>
                            <td><input type="text" name="zones[<?php echo esc_attr($z_index); ?>][zone_name]" value="<?php echo esc_attr($z->zone_name); ?>"></td>
                            <td><input type="number" step="0.01" name="zones[<?php echo esc_attr($z_index); ?>][fee]" value="<?php echo esc_attr($z->fee); ?>"></td>
                            <td><input type="checkbox" name="zones[<?php echo esc_attr($z_index); ?>][is_active]" value="1" <?php checked(!empty($z->is_active)); ?>></td>
                            <td><button type="button" class="em-btn em-btn-sm em-red em-row-remove">Remove</button></td>
                        </tr>
                        <?php
                        $z_index++;
                    endforeach;
                    ?>
                    </tbody>
                </table>
                </div>
                <p style="margin:10px 0 0;"><button type="button" class="em-btn em-btn-sm em-blue" id="em-add-zone">Add zone</button></p>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Payment methods</div>
                    <div class="mimamenu-table-wrap" style="margin-top:10px;">
                    <table class="wp-list-table widefat striped" id="em-payment-methods-table">
                    <thead><tr><th>Key</th><th>Label</th><th>Description</th><th>Delivery</th><th>Pickup</th><th>Enabled</th><th></th></tr></thead>
                    <tbody>
                    <?php $pm_index = 0; foreach ((array) $payment_methods as $method): ?>
                        <tr>
                            <td><input type="text" name="payment_methods[<?php echo esc_attr($pm_index); ?>][key]" value="<?php echo esc_attr($method['key']); ?>"></td>
                            <td><input type="text" name="payment_methods[<?php echo esc_attr($pm_index); ?>][label]" value="<?php echo esc_attr($method['label']); ?>"></td>
                            <td><input type="text" name="payment_methods[<?php echo esc_attr($pm_index); ?>][description]" value="<?php echo esc_attr($method['description']); ?>"></td>
                            <td><input type="checkbox" name="payment_methods[<?php echo esc_attr($pm_index); ?>][delivery_enabled]" value="1" <?php checked(!empty($method['delivery_enabled'])); ?>></td>
                            <td><input type="checkbox" name="payment_methods[<?php echo esc_attr($pm_index); ?>][pickup_enabled]" value="1" <?php checked(!empty($method['pickup_enabled'])); ?>></td>
                            <td><input type="checkbox" name="payment_methods[<?php echo esc_attr($pm_index); ?>][enabled]" value="1" <?php checked(!empty($method['enabled'])); ?>></td>
                            <td><button type="button" class="em-btn em-btn-sm em-red em-row-remove">Remove</button></td>
                        </tr>
                    <?php $pm_index++; endforeach; ?>
                    </tbody>
                    </table>
                    </div>
                    <p style="margin:10px 0 0;"><button type="button" class="em-btn em-btn-sm em-blue" id="em-add-payment-method">Add payment method</button></p>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Checkout fields</div>
                    <div class="mimamenu-table-wrap" style="margin-top:10px;">
                    <table class="wp-list-table widefat striped" id="em-fields-table">
                    <thead><tr><th>Key</th><th>Label</th><th>Type</th><th>Required</th><th>Enabled</th><th></th></tr></thead>
                    <tbody>
                    <?php
                    $f_index = 0;
                    foreach ((array)$fields as $f):
                        ?>
                        <tr>
                            <td><input type="text" name="fields[<?php echo esc_attr($f_index); ?>][key]" value="<?php echo esc_attr($f['key']); ?>"></td>
                            <td><input type="text" name="fields[<?php echo esc_attr($f_index); ?>][label]" value="<?php echo esc_attr($f['label']); ?>"></td>
                            <td>
                                <select name="fields[<?php echo esc_attr($f_index); ?>][type]">
                                    <?php foreach (['text','tel','email','textarea','number'] as $t): ?>
                                        <option value="<?php echo esc_attr($t); ?>" <?php selected($f['type'], $t); ?>><?php echo esc_html($t); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="checkbox" name="fields[<?php echo esc_attr($f_index); ?>][required]" value="1" <?php checked(!empty($f['required'])); ?>></td>
                            <td><input type="checkbox" name="fields[<?php echo esc_attr($f_index); ?>][enabled]" value="1" <?php checked(!empty($f['enabled'])); ?>></td>
                            <td><button type="button" class="em-btn em-btn-sm em-red em-row-remove">Remove</button></td>
                        </tr>
                        <?php
                        $f_index++;
                    endforeach;
                    ?>
                    </tbody>
                </table>
                </div>
                <p style="margin:10px 0 0;"><button type="button" class="em-btn em-btn-sm em-blue" id="em-add-field">Add field</button></p>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Polling interval (admin)</div>
                    <div class="em-row">
                        <input type="number" name="poll_interval" value="<?php echo esc_attr($settings['poll_interval']); ?>" min="3" max="60"> <span class="em-muted">seconds</span>
                    </div>
                </div>

                <div class="mimamenu-card">
                    <div class="mimamenu-card-title">Shortcodes</div>
                    <p>Create a “Thank you” page and place this shortcode:</p>
                    <code>[mima_menu_thankyou]</code>
                    <p style="margin-top:10px;">Create an “Order status” page and place this shortcode:</p>
                    <code>[mima_menu_order_status]</code>
                </div>
            </form>
        </div>

        <script>
        (function(){
            function addRow(tableId, html){
                var tbody = document.querySelector(tableId + ' tbody');
                if (!tbody) return;
                var tr = document.createElement('tr');
                tr.innerHTML = html;
                tbody.appendChild(tr);
            }

            document.addEventListener('click', function(e){
                if (e.target && e.target.classList.contains('em-row-remove')) {
                    e.preventDefault();
                    var tr = e.target.closest('tr');
                    if (tr) tr.remove();
                }
            });

            var addZone = document.getElementById('em-add-zone');
            if (addZone) {
                addZone.addEventListener('click', function(){
                    var idx = document.querySelectorAll('#em-zones-table tbody tr').length;
                    addRow('#em-zones-table',
                        '<td><input type="text" name="zones['+idx+'][zone_name]" value=""></td>' +
                        '<td><input type="number" step="0.01" name="zones['+idx+'][fee]" value="0"></td>' +
                        '<td><input type="checkbox" name="zones['+idx+'][is_active]" value="1" checked></td>' +
                        '<td><button type="button" class="em-btn em-btn-sm em-red em-row-remove">Remove</button></td>'
                    );
                });
            }

            var addField = document.getElementById('em-add-field');
            if (addField) {
                addField.addEventListener('click', function(){
                    var idx = document.querySelectorAll('#em-fields-table tbody tr').length;
                    addRow('#em-fields-table',
                        '<td><input type="text" name="fields['+idx+'][key]" value=""></td>' +
                        '<td><input type="text" name="fields['+idx+'][label]" value=""></td>' +
                        '<td><select name="fields['+idx+'][type]">' +
                            '<option value="text">text</option>' +
                            '<option value="tel">tel</option>' +
                            '<option value="email">email</option>' +
                            '<option value="textarea">textarea</option>' +
                            '<option value="number">number</option>' +
                        '</select></td>' +
                        '<td><input type="checkbox" name="fields['+idx+'][required]" value="1"></td>' +
                        '<td><input type="checkbox" name="fields['+idx+'][enabled]" value="1" checked></td>' +
                        '<td><button type="button" class="em-btn em-btn-sm em-red em-row-remove">Remove</button></td>'
                    );
                });
            }


            var addPaymentMethod = document.getElementById('em-add-payment-method');
            if (addPaymentMethod) {
                addPaymentMethod.addEventListener('click', function(){
                    var idx = document.querySelectorAll('#em-payment-methods-table tbody tr').length;
                    addRow('#em-payment-methods-table',
                        '<td><input type="text" name="payment_methods['+idx+'][key]" value=""></td>' +
                        '<td><input type="text" name="payment_methods['+idx+'][label]" value=""></td>' +
                        '<td><input type="text" name="payment_methods['+idx+'][description]" value=""></td>' +
                        '<td><input type="checkbox" name="payment_methods['+idx+'][delivery_enabled]" value="1" checked></td>' +
                        '<td><input type="checkbox" name="payment_methods['+idx+'][pickup_enabled]" value="1"></td>' +
                        '<td><input type="checkbox" name="payment_methods['+idx+'][enabled]" value="1" checked></td>' +
                        '<td><button type="button" class="em-btn em-btn-sm em-red em-row-remove">Remove</button></td>'
                    );
                });
            }
        })();
        </script>
        <?php
    }
}
