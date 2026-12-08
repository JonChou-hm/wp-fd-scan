<?php
/**
 * One WooCommerce email per subscription event, built from rorder_lite_email_definitions().
 * Required from the woocommerce_email_classes filter, so WC_Email exists.
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rorder_Lite_Email extends WC_Email {

    /** @var array Definition from rorder_lite_email_definitions(). */
    public $def = array();

    /** @var object|null Subscription row being sent. */
    public $subscription = null;

    /** @var array Label => value rows of the details table. */
    public $details = array();

    /** @var array Call to action: url, text. */
    public $button = array();

    /** @var string Default main message. */
    public $default_body = '';

    public function __construct() {
        $this->load_texts();
        $this->id             = $this->def['id'];
        $this->customer_email = empty($this->def['admin']);
        $this->template_base  = RORDER_LITE_CUSTOMER_DIR . 'templates/';
        $this->template_html  = 'emails/rorder-lite-subscription-email.php';
        $this->template_plain = 'emails/plain/rorder-lite-subscription-email.php';
        if (property_exists($this, 'email_group')) {
            $this->email_group = 'reordere-lite';
        }
        foreach (array('customer_name', 'product_name', 'subscription_id', 'next_payment_date', 'amount', 'old_status', 'new_status', 'days', 'end_date', 'my_account_link') as $key) {
            $this->placeholders['{' . $key . '}'] = '';
        }
        parent::__construct();
        if (!$this->customer_email) {
            $this->recipient = $this->get_option('recipient', get_option('admin_email'));
        }
    }

    /** (Re)load the translatable texts, also after switching to the customer's language. */
    public function load_texts() {
        $defs               = rorder_lite_email_definitions();
        $this->def          = $defs[get_class($this)];
        $this->title        = $this->def['title'];
        $this->description  = $this->def['description'];
        $this->default_body = $this->def['body'];
    }

    public function get_default_subject() {
        return $this->def['subject'];
    }

    public function get_default_heading() {
        return $this->def['heading'];
    }

    public function init_form_fields() {
        parent::init_form_fields();
        $fields = array('enabled' => $this->form_fields['enabled']);
        if (!$this->customer_email) {
            $fields['recipient'] = array(
                'title'       => __('Recipient(s)', 'reordere-lite-subcriptions-for-woocommerce'),
                'type'        => 'text',
                /* translators: %s: admin email */
                'description' => sprintf(__('Enter recipients (comma separated) for this email. Defaults to %s.', 'reordere-lite-subcriptions-for-woocommerce'), '<code>' . esc_attr(get_option('admin_email')) . '</code>'),
                'default'     => '',
                'desc_tip'    => true,
            );
        }
        if (!empty($this->def['days'])) {
            $fields['days_before'] = array(
                'title'             => __('Days before renewal', 'reordere-lite-subcriptions-for-woocommerce'),
                'type'              => 'number',
                'description'       => __('Send the reminder this many days before the next payment date.', 'reordere-lite-subcriptions-for-woocommerce'),
                'default'           => '7',
                'custom_attributes' => array('min' => '1', 'max' => '60', 'step' => '1'),
                'desc_tip'          => true,
            );
        }
        $fields['subject'] = $this->form_fields['subject'];
        $fields['heading'] = $this->form_fields['heading'];
        $fields['body']    = array(
            'title'       => __('Email body', 'reordere-lite-subcriptions-for-woocommerce'),
            'type'        => 'textarea',
            'description' => __('Main message. Leave empty to use the default text shown here.', 'reordere-lite-subcriptions-for-woocommerce') . ' ' . sprintf(
                /* translators: %s: placeholders */
                __('Available placeholders: %s', 'reordere-lite-subcriptions-for-woocommerce'),
                implode(', ', array_keys($this->placeholders))
            ),
            'placeholder' => $this->default_body,
            'css'         => 'width:400px; height:140px;',
            'default'     => '',
            'desc_tip'    => true,
        );
        $this->form_fields = array_merge($fields, array_diff_key($this->form_fields, $fields));
    }

    /** Main message with placeholders replaced; escaped for the HTML version. */
    public function get_body($html = true) {
        $raw = trim((string) $this->get_option('body'));
        $raw = '' === $raw ? $this->default_body : $raw;
        if (!$html) {
            return $this->format_string($raw);
        }
        $saved              = $this->placeholders;
        $this->placeholders = array_map('esc_html', $saved);
        $out                = $this->format_string($raw);
        $this->placeholders = $saved;
        return $out;
    }

    /** Fill placeholders, details and button for a subscription. */
    public function prepare($sub, array $extra = array()) {
        $this->subscription = $sub;
        $original = wc_get_order((int) strtok((string) $sub->order_id, ','));
        $this->object = $original ? $original : null; // other plugins' email filters expect an order
        $user = $sub->user_id ? get_userdata($sub->user_id) : false;
        $currency = $original ? $original->get_currency() : get_woocommerce_currency();
        $money = function ($v) use ($currency) {
            return html_entity_decode(wp_strip_all_tags(wc_price((float) $v, array('currency' => $currency))), ENT_QUOTES, 'UTF-8');
        };
        $name = $user && $user->first_name ? $user->first_name : ($original ? $original->get_billing_first_name() : '');
        if (!$name) {
            $name = $user ? $user->display_name : __('there', 'reordere-lite-subcriptions-for-woocommerce');
        }
        if (isset($extra['customer_name'])) {
            $name = (string) $extra['customer_name'];
        }
        if ($this->customer_email) {
            $this->recipient = $user && $user->user_email ? $user->user_email : ($original ? $original->get_billing_email() : '');
        }
        $product  = $sub->product_id ? wc_get_product($sub->product_id) : null;
        $product  = isset($extra['product_name']) ? (string) $extra['product_name'] : ($product ? $product->get_name() : __('Unknown product', 'reordere-lite-subcriptions-for-woocommerce'));
        $schedule = $money($sub->subscription_price) . ' / ' . rorder_lite_schedule_label($sub->subscription_period, $sub->subscription_duration);
        $next     = rorder_lite_date($sub->subscription_end_date);
        $values   = array(
            'customer_name'     => $name,
            'product_name'      => $product,
            'subscription_id'   => (string) $sub->id,
            'next_payment_date' => $next,
            'amount'            => $money($sub->subscription_price),
            'old_status'        => isset($extra['old_status']) ? rorder_lite_status_label($extra['old_status']) : '',
            'new_status'        => rorder_lite_status_label(isset($extra['new_status']) ? $extra['new_status'] : $sub->sub_status),
            'days'              => isset($extra['days']) ? (string) (int) $extra['days'] : '',
            // Cancellation: the paid-through date while pending, otherwise the day it ended.
            'end_date'          => 'pending-cancel' === $sub->sub_status ? $next : rorder_lite_date(time()),
            'my_account_link'   => wc_get_account_endpoint_url('subscriptions'),
        );
        foreach ($values as $key => $value) {
            $this->placeholders['{' . $key . '}'] = $value;
        }

        $rows = array(
            __('Subscription', 'reordere-lite-subcriptions-for-woocommerce')    => '#' . $sub->id,
            __('Product', 'reordere-lite-subcriptions-for-woocommerce')         => $product,
            __('Status', 'reordere-lite-subcriptions-for-woocommerce')          => rorder_lite_status_label($sub->sub_status),
            __('Recurring total', 'reordere-lite-subcriptions-for-woocommerce') => $schedule,
        );
        if (in_array($sub->sub_status, array('active', 'on-hold'), true) && $next) {
            $rows[__('Next payment', 'reordere-lite-subcriptions-for-woocommerce')] = $next;
        } elseif ('pending-cancel' === $sub->sub_status && $next) {
            $rows[__('Access until', 'reordere-lite-subcriptions-for-woocommerce')] = $next;
        }
        if (!$this->customer_email) {
            if ('' !== $values['old_status']) {
                $rows[__('Previous status', 'reordere-lite-subcriptions-for-woocommerce')] = $values['old_status'];
            }
            if (!empty($extra['preview'])) {
                // Preview: synthetic answers only, never a real subscription's survey.
                $reason  = __('It\'s too expensive', 'reordere-lite-subcriptions-for-woocommerce');
                $comment = __('Sample comment', 'reordere-lite-subcriptions-for-woocommerce');
            } else {
                $reason  = (string) reordere_get_subscription_meta($sub->id, 'rorder_lite_cancel_reason', '');
                $comment = (string) reordere_get_subscription_meta($sub->id, 'rorder_lite_cancel_comment', '');
            }
            if (in_array($sub->sub_status, array('pending-cancel', 'cancelled'), true) && ('' !== $reason || '' !== $comment)) {
                $rows[__('Cancellation reason', 'reordere-lite-subcriptions-for-woocommerce')]  = '' !== $reason ? $reason : '-';
                $rows[__('Cancellation comment', 'reordere-lite-subcriptions-for-woocommerce')] = '' !== $comment ? $comment : '-';
            }
            if (!empty($extra['note'])) {
                $rows[__('Details', 'reordere-lite-subcriptions-for-woocommerce')] = (string) $extra['note'];
            }
            $email = !empty($extra['preview']) ? 'jane@example.com' : ($user ? $user->user_email : ($original ? $original->get_billing_email() : ''));
            $rows[__('Customer', 'reordere-lite-subcriptions-for-woocommerce')] = trim(($user ? $user->display_name : ($original ? $original->get_formatted_billing_full_name() : '')) . ($email ? ' <' . $email . '>' : ''));
        }
        $this->details = apply_filters('rorder_lite_email_details', $rows, $sub, $this);
        $this->button  = $this->customer_email
            ? array('url' => rorder_lite_view_url($sub->id), 'text' => __('View my subscription', 'reordere-lite-subcriptions-for-woocommerce'))
            : array('url' => admin_url('admin.php?page=subscriptions&action=edit&subscription_id=' . (int) $sub->id), 'text' => __('View subscription', 'reordere-lite-subcriptions-for-woocommerce'));
    }

    /** Send in the customer's language and log it on the subscription. */
    public function deliver($sub, array $extra = array()) {
        $lang     = $this->customer_email ? rorder_lite_email_language($sub) : array('', '');
        $switched = $lang[0] && $lang[0] !== determine_locale() && switch_to_locale($lang[0]);
        if ($lang[1]) {
            do_action('wpml_switch_language', $lang[1]);
        }
        if ($switched) {
            $this->load_texts();
        }
        $this->prepare($sub, $extra);
        $to   = $this->get_recipient();
        $sent = $to && $this->send($to, $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
        if ($lang[1]) {
            do_action('wpml_switch_language', null);
        }
        if ($switched) {
            restore_previous_locale();
            $this->load_texts();
        }
        rorder_lite_add_note($sub->id, $sent
            /* translators: 1: email title, 2: recipient */
            ? sprintf(__('Email "%1$s" sent to %2$s.', 'reordere-lite-subcriptions-for-woocommerce'), $this->get_title(), $to)
            /* translators: 1: email title, 2: recipient */
            : sprintf(__('Email "%1$s" could not be sent (recipient: %2$s).', 'reordere-lite-subcriptions-for-woocommerce'), $this->get_title(), $to ? $to : '-'), 'email');
        return (bool) $sent;
    }

    public function get_content_html() {
        return $this->render(false);
    }

    public function get_content_plain() {
        return $this->render(true);
    }

    protected function render($plain) {
        if (null === $this->subscription) {
            // WooCommerce > Settings > Emails preview: show sample values instead of empty placeholders.
            $this->prepare((object) array(
                'id' => 1234, 'product_id' => 0, 'order_id' => '', 'user_id' => 0, 'payment_mode' => '',
                'subscription_price' => 19.99, 'subscription_period' => 1, 'subscription_duration' => 'month',
                'subscription_start_date' => gmdate('Y-m-d H:i:s'), 'subscription_end_date' => gmdate('Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS),
                'sub_status' => !empty($this->def['admin']) ? 'pending-cancel' : 'active', 'paused_until' => null,
            ), array('preview' => true, 'old_status' => 'active', 'days' => 7, 'product_name' => __('Sample product', 'reordere-lite-subcriptions-for-woocommerce'), 'customer_name' => __('Jane', 'reordere-lite-subcriptions-for-woocommerce')));
            $this->subscription = null;
        }
        return wc_get_template_html($plain ? $this->template_plain : $this->template_html, array(
            'email_heading'      => $this->get_heading(),
            'additional_content' => $this->get_additional_content(),
            'body'               => $this->get_body(!$plain),
            'details'            => $this->details,
            'button'             => $this->button,
            'sent_to_admin'      => !$this->customer_email,
            'plain_text'         => $plain,
            'email'              => $this,
        ), '', $this->template_base);
    }
}

// One class per email: WooCommerce keys its email list and settings by class.
class Rorder_Lite_Email_Renewal_Reminder extends Rorder_Lite_Email {}
class Rorder_Lite_Email_Cancelled extends Rorder_Lite_Email {}
class Rorder_Lite_Email_Expired extends Rorder_Lite_Email {}
class Rorder_Lite_Email_Stock_Paused extends Rorder_Lite_Email {}
class Rorder_Lite_Email_Stock_Resumed extends Rorder_Lite_Email {}
class Rorder_Lite_Email_Admin_Status_Changed extends Rorder_Lite_Email {}
class Rorder_Lite_Email_Admin_Attention extends Rorder_Lite_Email {}
