<div class="pisol-aaot-actions-container">
    <div class="pisol-aaot-action-accordion">
        <div class="pisol-aaot-action-header">
            <label>
                <input type="checkbox" name="pisol_aaot_action_send_email" id="pisol_aaot_action_send_email" value="1" <?php checked('1', $send_email); ?> class="pisol-aaot-action-toggle" />
                <?php esc_html_e('Send email notification when this tag is applied', 'auto-assign-order-tags-for-woocommerce'); ?>
            </label>
        </div>
        
        <div class="pisol-aaot-action-content" style="<?php echo $send_email === '1' ? 'display:block;' : 'display:none;'; ?>">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_email_recipient"><?php esc_html_e('Email Recipient', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <input type="text" name="pisol_aaot_email_recipient" id="pisol_aaot_email_recipient" value="<?php echo esc_attr($email_recipient); ?>" class="regular-text" placeholder="<?php esc_attr_e('e.g. admin@example.com, {billing_email}', 'auto-assign-order-tags-for-woocommerce'); ?>" />
                        <p class="description"><?php esc_html_e('Enter email address(es) separated by commas, You can use {billing_email} to send to the customer\'s email address as well', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_email_subject"><?php esc_html_e('Email Subject', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <input type="text" name="pisol_aaot_email_subject" id="pisol_aaot_email_subject" value="<?php echo esc_attr($email_subject); ?>" class="regular-text" />
                        <p class="description"><?php esc_html_e('Available placeholders: {tag_name}, {order_id}', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_email_message"><?php esc_html_e('Email Message', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <textarea name="pisol_aaot_email_message" id="pisol_aaot_email_message" rows="5" class="large-text"><?php echo esc_textarea($email_message); ?></textarea>
                        <p class="description"><?php esc_html_e('Available placeholders: {tag_name}, {order_id}, {order_total}, {customer_name}, {order_detail}, {customer_detail}', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_email_execution_frequency"><?php esc_html_e('Execution Frequency', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <select name="pisol_aaot_email_execution_frequency" id="pisol_aaot_email_execution_frequency" class="regular-text">
                            <option value="always" <?php selected('always', $email_execution_frequency); ?>><?php esc_html_e('Execute every time tag is assigned', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                            <option value="once" <?php selected('once', $email_execution_frequency); ?>><?php esc_html_e('Execute only once per order', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose if email should be sent every time this tag is assigned to an order or only once per order even if tag is removed and reassigned', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>