<div class="pisol-aaot-actions-container">
    <div class="pisol-aaot-action-accordion">
        <div class="pisol-aaot-action-header">
            <label>
                <input type="checkbox" name="pisol_aaot_action_send_webhook" id="pisol_aaot_action_send_webhook" value="1" <?php checked('1', $send_webhook); ?> class="pisol-aaot-action-toggle" />
                <?php esc_html_e('Send webhook notification when this tag is applied', 'auto-assign-order-tags-for-woocommerce'); ?>
            </label>
        </div>
        
        <div class="pisol-aaot-action-content" style="<?php echo $send_webhook === '1' ? 'display:block;' : 'display:none;'; ?>">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_webhook_url"><?php esc_html_e('Webhook URL', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <input type="url" name="pisol_aaot_webhook_url" id="pisol_aaot_webhook_url" value="<?php echo esc_attr($webhook_url); ?>" class="regular-text" />
                        <p class="description"><?php esc_html_e('Enter the full URL where the order data should be sent', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_webhook_custom_headers"><?php esc_html_e('Custom Headers', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <textarea name="pisol_aaot_webhook_custom_headers" id="pisol_aaot_webhook_custom_headers" rows="3" class="large-text"><?php echo esc_textarea($webhook_custom_headers); ?></textarea>
                        <p class="description"><?php esc_html_e('Optional. Enter custom headers in JSON format. Example: {"X-Custom-Header": "value"}', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>                
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_webhook_execution_frequency"><?php esc_html_e('Execution Frequency', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <select name="pisol_aaot_webhook_execution_frequency" id="pisol_aaot_webhook_execution_frequency" class="regular-text">
                            <option value="always" <?php selected('always', $webhook_execution_frequency); ?>><?php esc_html_e('Execute every time tag is assigned', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                            <option value="once" <?php selected('once', $webhook_execution_frequency); ?>><?php esc_html_e('Execute only once per order', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose if webhook should be sent every time this tag is assigned to an order or only once per order even if tag is removed and reassigned', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <?php esc_html_e('Include Data', 'auto-assign-order-tags-for-woocommerce'); ?>
                    </th>
                    <td>
                        <fieldset>
                            <label>
                                <input type="checkbox" name="pisol_aaot_webhook_include_items" value="1" <?php checked('1', $webhook_include_items); ?> />
                                <?php esc_html_e('Include order items', 'auto-assign-order-tags-for-woocommerce'); ?>
                            </label>
                            <br>
                            <label>
                                <input type="checkbox" name="pisol_aaot_webhook_include_customer" value="1" <?php checked('1', $webhook_include_customer); ?> />
                                <?php esc_html_e('Include customer data', 'auto-assign-order-tags-for-woocommerce'); ?>
                            </label>
                            <br>
                            <label>
                                <input type="checkbox" name="pisol_aaot_webhook_include_billing" value="1" <?php checked('1', $webhook_include_billing); ?> />
                                <?php esc_html_e('Include billing data', 'auto-assign-order-tags-for-woocommerce'); ?>
                            </label>
                            <br>
                            <label>
                                <input type="checkbox" name="pisol_aaot_webhook_include_shipping" value="1" <?php checked('1', $webhook_include_shipping); ?> />
                                <?php esc_html_e('Include shipping data', 'auto-assign-order-tags-for-woocommerce'); ?>
                            </label>
                            <br>
                            <label>
                                <input type="checkbox" name="pisol_aaot_webhook_include_tags" value="1" <?php checked('1', $webhook_include_tags); ?> />
                                <?php esc_html_e('Include all assigned tags', 'auto-assign-order-tags-for-woocommerce'); ?>
                            </label>
                        </fieldset>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>