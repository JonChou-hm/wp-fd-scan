<div class="pisol-aaot-actions-container">
    <div class="pisol-aaot-action-accordion">
        <div class="pisol-aaot-action-header">
            <label>
                <input type="checkbox" name="pisol_aaot_action_send_telegram" id="pisol_aaot_action_send_telegram" value="1" <?php checked('1', $send_telegram); ?> class="pisol-aaot-action-toggle" />
                <?php esc_html_e('Send Telegram notification when this tag is applied', 'auto-assign-order-tags-for-woocommerce'); ?>
            </label>
        </div>
        
        <div class="pisol-aaot-action-content" style="<?php echo $send_telegram === '1' ? 'display:block;' : 'display:none;'; ?>">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_telegram_message"><?php esc_html_e('Telegram Message', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <?php 
                        $bot_token = get_option('pisol_aaot_telegram_bot_token', '');
                        $channel_id = get_option('pisol_aaot_telegram_channel_id', '');
                        
                        if (empty($bot_token) || empty($channel_id)): 
                        ?>
                            <div class="notice notice-warning inline">
                                <p>
                                    <?php esc_html_e('Telegram bot is not configured. Please configure it in the', 'auto-assign-order-tags-for-woocommerce'); ?> 
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=auto-assign-order-tags-for-woocommerce&tab=default')); ?>" target="_blank">
                                        <?php esc_html_e('plugin settings', 'auto-assign-order-tags-for-woocommerce'); ?>
                                    </a>
                                    <?php esc_html_e('before using this feature.', 'auto-assign-order-tags-for-woocommerce'); ?>
                                </p>
                            </div>
                        <?php else: ?>                            
                            <textarea name="pisol_aaot_telegram_message" id="pisol_aaot_telegram_message" rows="5" class="large-text"><?php echo esc_textarea($telegram_message); ?></textarea>
                            <p class="description"><?php esc_html_e('Available placeholders: {tag_name}, {order_id}, {order_total}, {customer_name}, {order_detail}, {customer_detail}', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="pisol_aaot_telegram_execution_frequency"><?php esc_html_e('Execution Frequency', 'auto-assign-order-tags-for-woocommerce'); ?></label>
                    </th>
                    <td>
                        <select name="pisol_aaot_telegram_execution_frequency" id="pisol_aaot_telegram_execution_frequency" class="regular-text">
                            <option value="always" <?php selected('always', $telegram_execution_frequency); ?>><?php esc_html_e('Execute every time tag is assigned', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                            <option value="once" <?php selected('once', $telegram_execution_frequency); ?>><?php esc_html_e('Execute only once per order', 'auto-assign-order-tags-for-woocommerce'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose if Telegram notification should be sent every time this tag is assigned to an order or only once per order even if tag is removed and reassigned', 'auto-assign-order-tags-for-woocommerce'); ?></p>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>