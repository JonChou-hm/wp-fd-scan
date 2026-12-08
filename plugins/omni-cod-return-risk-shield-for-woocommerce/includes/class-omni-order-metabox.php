<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renders:
 *  1. "Risk of Return & Frequency" column in WooCommerce All Orders table (HPOS & Classic)
 *  2. Prominent Top Banner above order details on the single Order Edit page
 *  3. Fault-Aware "Mark as Returned" tick-box reason form (Customer Fault vs. Non-Customer Fault) + 1-click Revert
 */
class Omni_Order_Metabox {
    public static function get_return_reasons(): array {
        return [
            'customer_fault' => [
                'REFUSED_DELIVERY'      => 'Customer refused to accept parcel at delivery',
                'UNREACHABLE_PHONE'     => 'Customer did not answer courier calls / phone off',
                'DECLINED_COD_PAYMENT'  => 'Customer declined to pay Cash on Delivery',
                'FAKE_OR_WRONG_ADDRESS' => 'Fake order or intentionally invalid address',
            ],
            'non_fault' => [
                'DAMAGED_ITEM'              => 'Item arrived damaged in transit (not customer fault)',
                'WRONG_ITEM_SENT'           => 'Store sent wrong item / size (not customer fault)',
                'COURIER_DELAY_OR_ISSUE'    => 'Courier delayed or failed delivery (not customer fault)',
                'CANCELLED_BEFORE_DISPATCH' => 'Cancelled before dispatch (not customer fault)',
            ],
        ];
    }

    public static function init(): void {
        add_action('add_meta_boxes', [__CLASS__, 'register_metabox']);
        add_action('admin_notices', [__CLASS__, 'render_full_width_order_banner']);
        add_action('admin_post_omni_order_action', [__CLASS__, 'handle_order_action']);

        // Classic Orders Table Column
        add_filter('manage_edit-shop_order_columns', [__CLASS__, 'add_order_column'], 20);
        add_action('manage_shop_order_posts_custom_column', [__CLASS__, 'render_classic_column'], 20, 2);

        // HPOS Orders Table Column (WooCommerce 8+)
        add_filter('manage_woocommerce_page_wc-orders_columns', [__CLASS__, 'add_order_column'], 20);
        add_action('manage_woocommerce_page_wc-orders_custom_column', [__CLASS__, 'render_hpos_column'], 20, 2);
    }

    public static function add_order_column(array $columns): array {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'order_status') {
                $new['omni_cod_risk'] = __('Risk of Return & Frequency', 'omni-cod-return-risk-shield-for-woocommerce');
            }
        }
        if (!isset($new['omni_cod_risk'])) {
            $new['omni_cod_risk'] = __('Risk of Return & Frequency', 'omni-cod-return-risk-shield-for-woocommerce');
        }
        return $new;
    }

    public static function render_classic_column(string $column, int $post_id): void {
        if ($column !== 'omni_cod_risk') {
            return;
        }
        $order = wc_get_order($post_id);
        if ($order) {
            self::render_risk_card($order, true);
        }
    }

    public static function render_hpos_column(string $column, $order): void {
        if ($column !== 'omni_cod_risk') {
            return;
        }
        if (!$order instanceof WC_Order) {
            $order = wc_get_order($order);
        }
        if ($order) {
            self::render_risk_card($order, true);
        }
    }

    public static function register_metabox(): void {
        $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')
            && wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
            ? wc_get_page_screen_id('shop-order')
            : 'shop_order';

        add_meta_box(
            'omni_cod_risk_box',
            __('Omni COD Risk of Return & Returns Frequency', 'omni-cod-return-risk-shield-for-woocommerce'),
            [__CLASS__, 'render_box'],
            $screen,
            'side',
            'high'
        );
    }

    /**
     * Renders a sleek, full-width horizontal COD Risk Assessment bar directly ABOVE the Order card
     * on both WooCommerce HPOS (wc-orders&action=edit) and Classic (post.php?post=...&action=edit) screens.
     */
    public static function render_full_width_order_banner(): void {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $order_id = 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check to identify the current WP Admin order edit screen.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check to identify the current WP Admin order edit screen.
        $action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order ID lookup on WP Admin edit screen.
        $hpos_id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only classic order post ID lookup on WP Admin edit screen.
        $classic_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;

        if ($page === 'wc-orders' && $action === 'edit' && $hpos_id > 0) {
            $order_id = $hpos_id;
        } elseif ($action === 'edit' && $classic_id > 0 && get_post_type($classic_id) === 'shop_order') {
            $order_id = $classic_id;
        }
        if ($order_id <= 0) {
            return;
        }
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $risk       = (string) $order->get_meta('_omni_risk_level') ?: 'UNSCORED';
        $riskLabel  = (string) $order->get_meta('_omni_risk_label') ?: ($risk === 'HIGH' ? 'High Risk of Return' : ($risk === 'MEDIUM' ? 'Moderate Risk' : ($risk === 'LOW' ? 'Low Risk' : 'Not Checked Yet')));
        $defaultFreq = $risk === 'UNSCORED' ? 'Click Check Risk to assess this buyer' : 'No previous customer-fault returns';
        $freq       = (string) $order->get_meta('_omni_returns_frequency') ?: $defaultFreq;
        $sim        = (bool) $order->get_meta('_omni_is_simulation');
        $isReturned = (bool) $order->get_meta('_omni_is_returned_rto');
        $retReason  = (string) $order->get_meta('_omni_return_reason_label');
        $retFault   = (bool) $order->get_meta('_omni_return_is_customer_fault');
        $cCode      = (string) $order->get_meta('_omni_phone_country_code') ?: 'LK';
        $cName      = (string) $order->get_meta('_omni_phone_country_name') ?: 'Sri Lanka';

        $accent = $risk === 'HIGH' ? '#dc2626' : ($risk === 'MEDIUM' ? '#d97706' : ($risk === 'LOW' ? '#059669' : '#64748b'));
        $bg     = $risk === 'HIGH' ? '#fee2e2' : ($risk === 'MEDIUM' ? '#fef3c7' : ($risk === 'LOW' ? '#d1fae5' : '#f1f5f9'));
        $fg     = $risk === 'HIGH' ? '#b91c1c' : ($risk === 'MEDIUM' ? '#b45309' : ($risk === 'LOW' ? '#047857' : '#475569'));
        $oid    = $order->get_id();

        echo '<div id="omni-order-top-banner" style="margin:14px 20px 10px 0;padding:14px 18px;background:#ffffff;border:1px solid #e2e8f0;border-left:4px solid ' . esc_attr($accent) . ';border-radius:10px;box-shadow:0 1px 3px rgba(15,23,42,.05);font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">';
        echo '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">';

        // Left: Status, Country, Frequency
        echo '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;">';
        echo '<span style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#64748b;">Omni COD Risk</span>';
        echo '<span style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-weight:700;font-size:12px;background:' . esc_attr($bg) . ';color:' . esc_attr($fg) . ';">' . esc_html($riskLabel) . '</span>';
        echo '<span style="display:inline-flex;align-items:center;padding:3px 8px;border-radius:6px;font-weight:600;font-size:11px;background:#f1f5f9;color:#334155;">' . esc_html($cCode . ' · ' . $cName) . '</span>';
        if ($sim) {
            echo '<span style="display:inline-flex;align-items:center;padding:3px 8px;border-radius:999px;font-weight:700;font-size:10px;background:#fef3c7;color:#92400e;">STAGING SIM</span>';
        }
        if ($isReturned) {
            $rb = $retFault ? '#dc2626' : '#475569';
            echo '<span style="display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-weight:700;font-size:11px;background:' . esc_attr($rb) . ';color:#ffffff;">RETURNED' . ($retFault ? ' (Customer Fault)' : ' (Non-Fault)') . '</span>';
        }
        echo '<span style="font-size:12px;color:#334155;border-left:1px solid #e2e8f0;padding-left:10px;"><strong>Returns Frequency:</strong> ' . esc_html($freq) . '</span>';
        if ($isReturned && $retReason !== '') {
            echo '<span style="font-size:12px;color:#64748b;">(' . esc_html($retReason) . ')</span>';
        }
        echo '</div>';

        // Right: Action buttons
        echo '<div style="display:flex;align-items:center;gap:8px;">';
        echo '<a href="' . esc_url(self::build_action_url($oid, 'check')) . '" class="button button-small" style="border-radius:6px;">' . ($risk === 'UNSCORED' ? 'Check Risk' : 'Refresh Risk') . '</a>';
        if (!$isReturned) {
            echo '<button type="button" class="button button-small" style="border-radius:6px;color:#b91c1c;border-color:#fca5a5;background:#fff5f5;font-weight:600;" onclick="var p=document.getElementById(\'omni-return-reasons-panel\');p.style.display=p.style.display===\'none\'?\'grid\':\'none\';">Mark Order as Returned &#9662;</button>';
        } else {
            echo '<a href="' . esc_url(self::build_action_url($oid, 'revert_returned')) . '" class="button button-small" style="border-radius:6px;" onclick="return confirm(\'Revert Return status on this order?\');">Revert Return</a>';
        }
        echo '</div>';
        echo '</div>';

        // Expandable 2-Column Fault-Aware Return Reasons Grid
        if (!$isReturned) {
            $reasons = self::get_return_reasons();
            echo '<div id="omni-return-reasons-panel" style="display:none;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px;margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;">';

            echo '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:10px 12px;">';
            echo '<div style="font-weight:700;color:#b91c1c;font-size:11px;text-transform:uppercase;letter-spacing:.03em;margin-bottom:6px;">Customer Fault (Updates Risk Score across Omni Network)</div>';
            foreach ($reasons['customer_fault'] as $code => $lbl) {
                echo '<a href="' . esc_url(self::build_action_url($oid, 'mark_returned', $code)) . '" style="display:block;padding:5px 8px;margin-bottom:4px;border-radius:6px;background:#ffffff;border:1px solid #fee2e2;text-decoration:none;color:#0f172a;font-size:12px;" onclick="return confirm(\'Mark returned: ' . esc_js($lbl) . '?\');">&#9744; ' . esc_html($lbl) . '</a>';
            }
            echo '</div>';

            echo '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">';
            echo '<div style="font-weight:700;color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:.03em;margin-bottom:6px;">Not Customer Fault (Store Analytics Only — Does NOT Penalize Buyer)</div>';
            foreach ($reasons['non_fault'] as $code => $lbl) {
                echo '<a href="' . esc_url(self::build_action_url($oid, 'mark_returned', $code)) . '" style="display:block;padding:5px 8px;margin-bottom:4px;border-radius:6px;background:#ffffff;border:1px solid #e2e8f0;text-decoration:none;color:#334155;font-size:12px;" onclick="return confirm(\'Mark returned (non-customer fault): ' . esc_js($lbl) . '?\');">&#9744; ' . esc_html($lbl) . '</a>';
            }
            echo '</div>';

            echo '</div>';
        }

        echo '</div>';
    }

    private static function build_action_url(int $order_id, string $op, string $reason_code = ''): string {
        $url = admin_url('admin-post.php?action=omni_order_action&order_id=' . $order_id . '&op=' . $op);
        if ($reason_code !== '') {
            $url .= '&reason_code=' . urlencode($reason_code);
        }
        return wp_nonce_url($url, 'omni_order_action_' . $order_id);
    }

    private static function render_risk_card(WC_Order $order, bool $compact = false): void {
        $risk       = (string) $order->get_meta('_omni_risk_level') ?: 'UNSCORED';
        $riskLabel  = (string) $order->get_meta('_omni_risk_label') ?: ($risk === 'HIGH' ? 'High Risk of Return' : ($risk === 'MEDIUM' ? 'Moderate Risk' : ($risk === 'LOW' ? 'Low Risk' : 'Not Checked Yet')));
        $defaultFreq = $risk === 'UNSCORED' ? 'Click Check Risk to assess' : 'No previous customer-fault returns';
        $freq       = (string) $order->get_meta('_omni_returns_frequency') ?: $defaultFreq;
        $sim        = (bool) $order->get_meta('_omni_is_simulation');
        $isReturned = (bool) $order->get_meta('_omni_is_returned_rto');
        $retReason  = (string) $order->get_meta('_omni_return_reason_label');
        $retFault   = (bool) $order->get_meta('_omni_return_is_customer_fault');
        $cCode      = (string) $order->get_meta('_omni_phone_country_code') ?: 'LK';
        $cName      = (string) $order->get_meta('_omni_phone_country_name') ?: 'Sri Lanka';

        $bg = $risk === 'HIGH' ? '#fee2e2' : ($risk === 'MEDIUM' ? '#fef3c7' : ($risk === 'LOW' ? '#d1fae5' : '#f1f5f9'));
        $fg = $risk === 'HIGH' ? '#b91c1c' : ($risk === 'MEDIUM' ? '#b45309' : ($risk === 'LOW' ? '#047857' : '#475569'));

        echo '<div style="font-family:system-ui,sans-serif;font-size:12px;line-height:1.45;">';
        echo '<div style="display:flex;flex-wrap:wrap;gap:5px;align-items:center;margin-bottom:4px;">';
        echo '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-weight:700;font-size:11px;background:' . esc_attr($bg) . ';color:' . esc_attr($fg) . ';">' . esc_html($riskLabel) . '</span>';
        echo '<span style="display:inline-block;padding:2px 6px;border-radius:6px;font-weight:600;font-size:10px;background:#f1f5f9;color:#334155;">' . esc_html($cCode . ' · ' . $cName) . '</span>';
        if ($sim) {
            echo '<span style="display:inline-block;padding:2px 6px;border-radius:999px;font-weight:700;font-size:10px;background:#fef3c7;color:#92400e;">STAGING SIM</span>';
        }
        if ($isReturned) {
            $rb = $retFault ? '#dc2626' : '#475569';
            echo '<span style="display:inline-block;padding:2px 6px;border-radius:999px;font-weight:700;font-size:10px;background:' . esc_attr($rb) . ';color:#ffffff;">RETURNED' . ($retFault ? ' (Customer Fault)' : ' (Non-Fault)') . '</span>';
        }
        echo '</div>';
        echo '<div style="font-size:11px;color:#334155;margin-bottom:6px;"><strong>Returns Frequency:</strong> ' . esc_html($freq) . '</div>';
        if ($isReturned && $retReason !== '') {
            echo '<div style="font-size:11px;color:#64748b;margin-bottom:6px;">Reason: ' . esc_html($retReason) . '</div>';
        }

        $oid = $order->get_id();
        echo '<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">';
        if ($risk === 'UNSCORED') {
            echo '<a href="' . esc_url(self::build_action_url($oid, 'check')) . '" class="button button-small">Check Risk</a>';
        }
        if (!$isReturned) {
            if ($compact) {
                $editUrl = $order->get_edit_order_url() . '#omni_cod_risk_box';
                echo '<a href="' . esc_url($editUrl) . '" class="button button-small" style="color:#dc2626;border-color:#fca5a5;">Mark as Returned...</a>';
            } else {
                $reasons = self::get_return_reasons();
                echo '<details style="width:100%;margin-top:4px;">';
                echo '<summary class="button button-small" style="color:#dc2626;border-color:#fca5a5;cursor:pointer;">Mark Order as Returned</summary>';
                echo '<div style="margin-top:8px;padding:10px;border:1px solid #e2e8f0;border-radius:8px;background:#ffffff;">';
                echo '<p style="margin:0 0 6px;font-weight:700;color:#b91c1c;font-size:11px;">Customer Fault (Updates Risk Score across Omni Network):</p>';
                foreach ($reasons['customer_fault'] as $code => $lbl) {
                    echo '<div style="margin-bottom:4px;"><a href="' . esc_url(self::build_action_url($oid, 'mark_returned', $code)) . '" style="text-decoration:none;color:#0f172a;font-size:11px;" onclick="return confirm(\'Mark returned: ' . esc_js($lbl) . '?\');">&#9744; ' . esc_html($lbl) . '</a></div>';
                }
                echo '<p style="margin:8px 0 6px;font-weight:700;color:#475569;font-size:11px;">Not Customer Fault (Store Analytics Only — Does NOT Penalize Buyer):</p>';
                foreach ($reasons['non_fault'] as $code => $lbl) {
                    echo '<div style="margin-bottom:4px;"><a href="' . esc_url(self::build_action_url($oid, 'mark_returned', $code)) . '" style="text-decoration:none;color:#475569;font-size:11px;" onclick="return confirm(\'Mark returned (non-customer fault): ' . esc_js($lbl) . '?\');">&#9744; ' . esc_html($lbl) . '</a></div>';
                }
                echo '</div></details>';
            }
        } else {
            echo '<a href="' . esc_url(self::build_action_url($oid, 'revert_returned')) . '" class="button button-small" onclick="return confirm(\'Revert Return status on this order?\');">Revert Return</a>';
        }
        echo '</div>';
        echo '</div>';
    }

    public static function render_box($post_or_order): void {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order($post_or_order->ID);
        if (!$order) {
            return;
        }
        self::render_risk_card($order, false);
    }

    public static function handle_order_action(): void {
        if (!current_user_can('edit_shop_orders')) {
            wp_die('Unauthorized');
        }
        $order_id    = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        $op          = isset($_GET['op']) ? sanitize_key($_GET['op']) : '';
        $reason_code = isset($_GET['reason_code']) ? sanitize_text_field(wp_unslash($_GET['reason_code'])) : 'REFUSED_DELIVERY';
        check_admin_referer('omni_order_action_' . $order_id);

        $order = wc_get_order($order_id);
        if ($order) {
            if ($op === 'check') {
                omni_ingest_wc_order($order, true);
            } elseif ($op === 'mark_returned' || $op === 'revert_returned') {
                $action = $op === 'mark_returned' ? 'MARK_RETURNED' : 'REVERT_RETURNED';
                $res = Omni_API_Client::post('/v1/plugin/orders/return-status', [
                    'external_order_id' => (string) $order->get_id(),
                    'omni_order_id'     => (string) $order->get_meta('_omni_order_id'),
                    'customer_phone'    => (string) $order->get_billing_phone(),
                    'action'            => $action,
                    'reason_code'       => $reason_code,
                ]);
                if (!is_wp_error($res) && !empty($res['success'])) {
                    $order->update_meta_data('_omni_is_returned_rto', !empty($res['is_returned_rto']));
                    $order->update_meta_data('_omni_return_is_customer_fault', !empty($res['return_is_customer_fault']));
                    $order->update_meta_data('_omni_return_reason_label', sanitize_text_field($reason_code));
                    if (isset($res['risk_level'])) {
                        $order->update_meta_data('_omni_risk_level', sanitize_text_field($res['risk_level']));
                    }
                    if (isset($res['risk_label'])) {
                        $order->update_meta_data('_omni_risk_label', sanitize_text_field($res['risk_label']));
                    }
                    if (isset($res['returns_frequency'])) {
                        $order->update_meta_data('_omni_returns_frequency', sanitize_text_field($res['returns_frequency']));
                    }
                    $order->add_order_note($action === 'MARK_RETURNED'
                        ? 'Omni COD Risk Shield: Marked as Returned (' . $reason_code . ').'
                        : 'Omni COD Risk Shield: Return status reverted.');
                    $order->save();
                }
            }
        }

        $redirect = wp_get_referer() ?: admin_url('edit.php?post_type=shop_order');
        wp_safe_redirect($redirect);
        exit;
    }
}
