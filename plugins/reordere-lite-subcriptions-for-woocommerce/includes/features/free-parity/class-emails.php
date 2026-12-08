<?php
/**
 * Email classes of this feature. Required from the woocommerce_email_classes filter, after the customer
 * feature's Rorder_Lite_Email.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rorder_Lite_FP_Email extends Rorder_Lite_Email {

    public function __construct() {
        foreach (array('trial_text', 'retry_date', 'old_amount') as $key) {
            $this->placeholders['{' . $key . '}'] = '';
        }
        parent::__construct();
    }

    public function init_form_fields() {
        parent::init_form_fields();
        if (!empty($this->def['off']) && isset($this->form_fields['enabled'])) {
            $this->form_fields['enabled']['default'] = 'no';
        }
    }

    /** Extra values: amount (paid amount), old_amount, retry_date (timestamp), pay_url. */
    public function prepare($sub, array $extra = array()) {
        parent::prepare($sub, $extra);
        $preview = !empty($extra['preview']);
        $original = $sub->order_id ? wc_get_order((int) strtok((string) $sub->order_id, ',')) : null;
        $currency = $original ? $original->get_currency() : '';
        if (isset($extra['amount'])) {
            $this->placeholders['{amount}'] = rorder_lite_fp_money($extra['amount'], $currency);
        }
        $old = isset($extra['old_amount']) ? $extra['old_amount'] : ($preview ? 17.99 : null);
        $this->placeholders['{old_amount}'] = null === $old ? '' : rorder_lite_fp_money($old, $currency);
        $retry = isset($extra['retry_date']) ? (int) $extra['retry_date'] : ($preview ? time() + 2 * DAY_IN_SECONDS : 0);
        $this->placeholders['{retry_date}'] = $retry ? rorder_lite_date($retry) : '';
        $trial_end = $preview ? 0 : rorder_lite_ts((string) reordere_get_subscription_meta($sub->id, 'rorder_lite_trial_end', ''));
        /* translators: %s: date */
        $this->placeholders['{trial_text}'] = $trial_end > time() ? sprintf(__('Your free trial runs until %s. ', 'reordere-lite-subcriptions-for-woocommerce'), rorder_lite_date($trial_end)) : '';
        if (!empty($extra['pay_url'])) {
            $this->button = array('url' => (string) $extra['pay_url'], 'text' => __('Pay now', 'reordere-lite-subcriptions-for-woocommerce'));
        }
    }
}

class Rorder_Lite_Email_Welcome extends Rorder_Lite_FP_Email {}
class Rorder_Lite_Email_Renewal_Paid extends Rorder_Lite_FP_Email {}
class Rorder_Lite_Email_Payment_Failed extends Rorder_Lite_FP_Email {}
class Rorder_Lite_Email_On_Hold extends Rorder_Lite_FP_Email {}
class Rorder_Lite_Email_Price_Change extends Rorder_Lite_FP_Email {}
