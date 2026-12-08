<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Woocommerce {
    /** @var Settings */
    private $settings;

    /** @var Logger|null */
    private $logger;

    /** @var Observations|null */
    private $observations;

    public function __construct(Settings $settings, ?Logger $logger = null, ?Observations $observations = null) {
        $this->settings = $settings;
        $this->logger = $logger;
        $this->observations = $observations;

        // Server-side hooks for logging & reliability.
        add_action('woocommerce_add_to_cart', [$this, 'hook_add_to_cart'], 10, 6);
        add_action('woocommerce_thankyou', [$this, 'hook_thankyou'], 10, 1);
        add_action('woocommerce_payment_complete', [$this, 'hook_reliable_purchase'], 10, 1);
        add_action('woocommerce_order_status_processing', [$this, 'hook_reliable_purchase'], 10, 1);
        add_action('woocommerce_order_status_completed', [$this, 'hook_reliable_purchase'], 10, 1);
        add_action('woocommerce_checkout_process', [$this, 'hook_begin_checkout']);
        add_action('woocommerce_checkout_create_order', [$this, 'capture_order_attribution'], 20, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$this, 'capture_store_api_session_context'], 20, 2);
        add_action('woocommerce_checkout_create_order', [$this, 'classify_new_customer'], 30, 2);
        add_action('woocommerce_order_refunded', [$this, 'hook_refund'], 10, 2);
        add_action('woocommerce_order_status_failed', [$this, 'hook_payment_failure'], 10, 1);
        add_action('add_meta_boxes', [$this, 'register_order_attribution_meta_box']);
        add_action('add_meta_boxes_woocommerce_page_wc-orders', [$this, 'register_order_attribution_meta_box']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_post_pbggl_dispatch_browser_refunds', [$this, 'dispatch_browser_refunds']);
        add_action('wp_ajax_pbggl_confirm_purchase_browser', [$this, 'confirm_purchase_browser']);
        add_action('wp_ajax_nopriv_pbggl_confirm_purchase_browser', [$this, 'confirm_purchase_browser']);
        add_action('wp_ajax_pbggl_confirm_refund_browser', [$this, 'confirm_refund_browser']);
        add_action('pbggl_render_admin_tab', [$this, 'render_refund_dispatcher'], 15, 2);
    }

    public function enqueue_admin_assets($hook = ''): void {
        $hook = is_string($hook) ? $hook : '';
        if (!in_array($hook, ['post.php', 'post-new.php', 'woocommerce_page_wc-orders'], true)) {
            return;
        }
        wp_register_style('pbggl-order-attribution', false, [], PBGGL_VERSION);
        wp_enqueue_style('pbggl-order-attribution');
        wp_add_inline_style('pbggl-order-attribution', '.pbggl-order-attr{font-size:12px}.pbggl-order-attr h4{margin:10px 0 6px}.pbggl-order-attr dl{margin:0}.pbggl-order-attr dt{font-weight:600;margin-top:7px}.pbggl-order-attr dd{margin:1px 0 0;word-break:break-word}.pbggl-order-attr code{white-space:normal}.pbggl-order-attr-empty{color:#646970}');
    }

    public function hook_begin_checkout(): void {
        $this->log_event('begin_checkout');
        $this->maybe_fire_logic_events();
    }

    public function hook_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data): void {
        $pid = (int)($variation_id ?: $product_id);
        $product = wc_get_product($pid);
        if (!$product) {
            $this->log_event('add_to_cart');
            return;
        }
        $item = $this->map_product_to_item($product);
        $item['quantity'] = (int)$quantity;
        $payload = [
            'event' => 'add_to_cart',
            'ecommerce' => [
                'currency' => $this->get_currency(),
                'value' => (float)($item['price'] ?? 0) * (int)$quantity,
                'items' => [$item],
            ],
        ];
        $this->log_event('add_to_cart', $payload, ['product_id' => $pid, 'value' => (float)($payload['ecommerce']['value'] ?? 0), 'currency' => $this->get_currency()]);
        $this->bump_stat('add_to_cart', $pid, (int)$quantity);
    }

    public function hook_thankyou($order_id): void {
        $this->handle_purchase($order_id, false);
    }

    /**
     * Recover purchases when the shopper never reaches the thank-you page.
     * Multiple WooCommerce hooks are intentional; the stable event ID and queue
     * uniqueness make the operation idempotent.
     */
    public function hook_reliable_purchase($order_id): void {
        $this->handle_purchase($order_id, true);
    }

    private function handle_purchase($order_id, bool $require_paid): void {
        $order = $order_id ? wc_get_order($order_id) : null;
        if (!$order instanceof \WC_Order) return;
        if (!$this->is_online_checkout_order($order)) return;
        if ($require_paid && !$order->is_paid()) return;

        update_option('pbggl_last_purchase_seen_ts', time(), false);

        // Log purchase + update insights.
        $payload = $this->map_order_to_purchase_event($order);
        $this->store_order_profit_value($order, (float)($payload['ecommerce']['value'] ?? 0));
        $event_id = $this->get_or_create_purchase_event_id($order);
        if ($this->observations instanceof Observations) {
            $this->observations->record(
                'purchase',
                $event_id,
                'woocommerce',
                'observed',
                (int)$order->get_id(),
                0,
                ['currency' => $order->get_currency(), 'value' => (float)$order->get_total()]
            );
        }
        if ((string)$order->get_meta('_pbggl_purchase_server_logged', true) !== $event_id) {
            $this->log_event('purchase', $payload, ['order_id' => $order->get_id(), 'value' => (float)($payload['ecommerce']['value'] ?? 0), 'currency' => (string)($payload['ecommerce']['currency'] ?? '')]);
            foreach ($order->get_items() as $it) {
                $pid = (int)$it->get_product_id();
                $qty = (int)$it->get_quantity();
                if ($pid) $this->bump_stat('purchase', $pid, $qty);
            }
            $order->update_meta_data('_pbggl_purchase_server_logged', $event_id);
            $order->save();
        }

        // Shadow/Measurement Protocol tracking is queued and retried.
        $this->maybe_send_shadow_purchase($order, $payload);
    }

    private function is_online_checkout_order(\WC_Order $order): bool {
        $created_via = sanitize_key((string)$order->get_created_via());
        return in_array($created_via, ['checkout', 'store-api'], true);
    }

    public function hook_refund($order_id, $refund_id): void {
        if ((int)$this->settings->get('event_refund', 1) !== 1) {
            return;
        }
        $order = wc_get_order($order_id);
        $refund = wc_get_order($refund_id);
        if (!$order instanceof \WC_Order || !$refund instanceof \WC_Order_Refund) {
            return;
        }
        $event_id = 'pbggl_refund_' . (int)$refund_id;
        if ((string)$refund->get_meta('_pbggl_refund_observed', true) === $event_id) {
            return;
        }
        $payload = $this->build_refund_payload($order, $refund, $event_id);
        if ($this->observations instanceof Observations) {
            $this->observations->record('refund', $event_id, 'woocommerce', 'observed', (int)$order_id, 0, [
                'currency' => $order->get_currency(),
                'value' => abs((float)$refund->get_amount()),
                'refund_id' => (int)$refund_id,
            ]);
        }
        $refund->update_meta_data('_pbggl_refund_observed', $event_id);
        $refund->save();
        do_action('pbggl_refund_observed', $order, $refund, $payload);
    }

    public function build_refund_payload(\WC_Order $order, \WC_Order_Refund $refund, string $event_id = ''): array {
        if ($event_id === '') {
            $event_id = 'pbggl_refund_' . (int)$refund->get_id();
        }
        $payload = [
            'event' => 'refund',
            'ecommerce' => [
                'transaction_id' => (string)$order->get_order_number(),
                'event_id' => $event_id,
                'currency' => (string)$order->get_currency(),
                'value' => abs((float)$refund->get_amount()),
            ],
        ];
        $items = [];
        $index = 1;
        foreach ($refund->get_items() as $refund_item) {
            if (!$refund_item instanceof \WC_Order_Item_Product) {
                continue;
            }
            $product = $refund_item->get_product();
            if (!$product instanceof \WC_Product) {
                continue;
            }
            $quantity = abs((int)$refund_item->get_quantity());
            $item = $this->map_product_to_item($product, $index++);
            if ($quantity > 0) {
                $item['quantity'] = $quantity;
            }
            $line_total = abs((float)$refund_item->get_total());
            if ($line_total > 0 && $quantity > 0) {
                $item['price'] = $line_total / $quantity;
            }
            $items[] = $item;
        }
        if (!empty($items)) {
            $payload['ecommerce']['items'] = $items;
        }
        return $payload;
    }

    public function render_refund_dispatcher(string $tab, Settings $settings): void {
        if ($tab !== 'verify' || !current_user_can('manage_woocommerce') || (int)$settings->get('event_refund', 1) !== 1) {
            return;
        }
        $pending = $this->pending_browser_refunds(50);
        $gtm_id = strtoupper(trim((string)$settings->get('gtm_id', '')));
        echo '<hr><h2>' . esc_html__('Browser Refund Dispatcher', 'ggl-suite') . '</h2>';
        echo '<p>' . esc_html__('WooCommerce refunds occur in the administration area, where the storefront container is not normally loaded. This authenticated dispatcher opens a minimal browser page, loads your configured GTM container, and pushes each pending refund to the data layer. Pro Purchase Protection can deliver refunds automatically server-side instead.', 'ggl-suite') . '</p>';
        echo '<p><strong>' . esc_html(sprintf(_n('%d refund is waiting for browser dispatch.', '%d refunds are waiting for browser dispatch.', count($pending), 'ggl-suite'), count($pending))) . '</strong></p>';
        if (empty($pending)) {
            return;
        }
        if (!preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id)) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__('Configure a valid GTM container ID before dispatching refunds.', 'ggl-suite') . '</p></div>';
            return;
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" target="_blank"><input type="hidden" name="action" value="pbggl_dispatch_browser_refunds">';
        wp_nonce_field('pbggl_dispatch_browser_refunds');
        submit_button(__('Dispatch Pending Refunds in Browser', 'ggl-suite'), 'primary', 'submit', false);
        echo '</form>';
    }

    public function dispatch_browser_refunds(): void {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_dispatch_browser_refunds');
        $gtm_id = strtoupper(trim((string)$this->settings->get('gtm_id', '')));
        if (!preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id)) {
            wp_die(esc_html__('A valid GTM container ID is required.', 'ggl-suite'));
        }
        $pending = $this->pending_browser_refunds(50);
        $payloads = [];
        $confirmations = [];
        foreach ($pending as $refund) {
            $order = wc_get_order((int)$refund->get_parent_id());
            if (!$order instanceof \WC_Order) {
                continue;
            }
            $event_id = (string)$refund->get_meta('_pbggl_refund_observed', true);
            $payloads[] = $this->build_refund_payload($order, $refund, $event_id);
            $confirmations[] = ['refund_id' => (int)$refund->get_id(), 'event_id' => $event_id];
            $refund->update_meta_data('_pbggl_refund_browser_dispatch_started', time());
            $refund->save();
            if ($this->observations instanceof Observations) {
                $this->observations->update_status($event_id, 'browser_dispatch_started');
            }
        }
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_option('blog_charset', 'UTF-8'));
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>' . esc_html__('GGL Suite Refund Dispatcher', 'ggl-suite') . '</title></head><body style="font:16px/1.5 system-ui,sans-serif;max-width:760px;margin:48px auto;padding:0 24px">';
        echo '<h1>' . esc_html__('Refund browser dispatcher', 'ggl-suite') . '</h1><p id="pbggl-status">' . esc_html__('Pushing refund payloads and waiting for confirmation…', 'ggl-suite') . '</p>';
        echo '<button type="button" onclick="window.close()">' . esc_html__('Close this window', 'ggl-suite') . '</button>';
        echo '<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push({"gtm.start":Date.now(),event:"gtm.js"});</script>';
        echo '<script async src="' . esc_url('https://www.googletagmanager.com/gtm.js?id=' . rawurlencode($gtm_id)) . '"></script>';
        echo '<script>(function(p,c){var status=document.getElementById("pbggl-status"),remaining=p.length,done=[];if(!remaining){status.textContent="No pending refunds were found.";return;}p.forEach(function(e,i){window.setTimeout(function(){window.dataLayer.push(e);done.push(c[i]);remaining--;if(remaining===0){var b=new URLSearchParams();b.set("action","pbggl_confirm_refund_browser");b.set("nonce",' . wp_json_encode(wp_create_nonce('pbggl_confirm_refund_browser')) . ');b.set("confirmations",JSON.stringify(done));fetch(' . wp_json_encode(admin_url('admin-ajax.php')) . ',{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8"},body:b.toString(),keepalive:true}).then(function(r){if(!r.ok)throw new Error();return r.json();}).then(function(){status.textContent="Refund payloads were pushed and confirmed.";}).catch(function(){status.textContent="Payloads were pushed, but confirmation failed. You can safely run the dispatcher again.";});}},i*100);});})(' . wp_json_encode($payloads, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ',' . wp_json_encode($confirmations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
        echo '</body></html>';
        exit;
    }

    public function confirm_refund_browser(): void {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Access denied.', 'ggl-suite')], 403);
        }
        check_ajax_referer('pbggl_confirm_refund_browser', 'nonce');
        $raw = isset($_POST['confirmations']) ? wp_unslash($_POST['confirmations']) : '';
        $items = json_decode((string)$raw, true);
        if (!is_array($items) || count($items) > 50) {
            wp_send_json_error(['message' => __('Invalid confirmation payload.', 'ggl-suite')], 400);
        }
        $confirmed = 0;
        foreach ($items as $item) {
            $refund_id = absint($item['refund_id'] ?? 0);
            $event_id = sanitize_text_field((string)($item['event_id'] ?? ''));
            $refund = $refund_id ? wc_get_order($refund_id) : null;
            if (!$refund instanceof \WC_Order_Refund || $event_id === '' || !hash_equals((string)$refund->get_meta('_pbggl_refund_observed', true), $event_id)) {
                continue;
            }
            $refund->update_meta_data('_pbggl_refund_browser_emitted', $event_id);
            $refund->update_meta_data('_pbggl_refund_browser_emitted_ts', time());
            $refund->delete_meta_data('_pbggl_refund_browser_dispatch_started');
            $refund->save();
            if ($this->observations instanceof Observations) {
                $this->observations->update_status($event_id, 'browser_confirmed');
            }
            $confirmed++;
        }
        wp_send_json_success(['confirmed' => $confirmed]);
    }

    private function pending_browser_refunds(int $limit): array {
        if (!function_exists('wc_get_orders')) {
            return [];
        }
        $refunds = wc_get_orders([
            'type' => 'shop_order_refund',
            'status' => array_keys(wc_get_order_statuses()),
            'limit' => max(1, min(50, $limit)),
            'return' => 'objects',
            'orderby' => 'date',
            'order' => 'ASC',
        ]);
        return array_values(array_filter((array)$refunds, static function ($refund): bool {
            return $refund instanceof \WC_Order_Refund
                && (string)$refund->get_meta('_pbggl_refund_observed', true) !== ''
                && (string)$refund->get_meta('_pbggl_refund_browser_emitted', true) === '';
        }));
    }

    public function hook_payment_failure($order_id): void {
        if ((int)$this->settings->get('event_payment_failure', 1) !== 1) {
            return;
        }
        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            return;
        }
        $event_id = $this->payment_failure_event_id($order, true);
        if ($this->observations instanceof Observations) {
            $this->observations->record('ggl_payment_failure', $event_id, 'woocommerce', 'observed', (int)$order_id, 0, [
                'currency' => $order->get_currency(),
                'value' => (float)$order->get_total(),
            ]);
        }
        do_action('pbggl_payment_failure_observed', $order, [
            'event' => 'ggl_payment_failure',
            'transaction_id' => (string)$order->get_order_number(),
            'payment_method' => (string)$order->get_payment_method(),
        ]);
    }

    public function classify_new_customer(\WC_Order $order, $data = null): void {
        if ((string)$order->get_meta('_pbggl_new_customer', true) !== '') {
            return;
        }
        $args = [
            'limit' => 1,
            'return' => 'ids',
            'status' => array_keys(wc_get_order_statuses()),
        ];
        if ($order->get_customer_id()) {
            $args['customer_id'] = (int)$order->get_customer_id();
        } elseif ($order->get_billing_email()) {
            $args['billing_email'] = (string)$order->get_billing_email();
        } else {
            $order->update_meta_data('_pbggl_new_customer', 'unknown');
            return;
        }
        $previous = wc_get_orders($args);
        $order->update_meta_data('_pbggl_new_customer', empty($previous) ? 'yes' : 'no');
    }

    public function capture_order_attribution(\WC_Order $order, $data = null): void {
        $this->capture_ga_session_context($order);
        if (!$this->is_attribution_enabled()) {
            return;
        }
        $first = $this->read_attribution_cookie('pbggl_first_touch');
        $last = $this->read_attribution_cookie('pbggl_last_touch');
        foreach (['first' => $first, 'last' => $last] as $prefix => $touch) {
            if (empty($touch)) {
                continue;
            }
            foreach ($touch as $key => $value) {
                if (!is_scalar($value)) {
                    continue;
                }
                $order->update_meta_data('_pbggl_attr_' . $prefix . '_' . sanitize_key($key), sanitize_text_field((string)$value));
            }
        }
        foreach ($this->get_request_attribution_context($first, $last) as $key => $value) {
            if ($value !== '') {
                $order->update_meta_data('_pbggl_attr_' . sanitize_key($key), sanitize_text_field((string)$value));
            }
        }
    }

    /** Capture GA session continuity for WooCommerce Blocks/Store API orders. */
    public function capture_store_api_session_context(\WC_Order $order, $request = null): void {
        $this->capture_ga_session_context($order);
    }

    public function register_order_attribution_meta_box(): void {
        if (!function_exists('wc_get_order')) {
            return;
        }

        $screens = ['shop_order'];
        if (function_exists('wc_get_page_screen_id')) {
            $screens[] = wc_get_page_screen_id('shop-order');
        }
        $screens = array_values(array_unique(array_filter($screens)));

        foreach ($screens as $screen) {
            add_meta_box(
                'pbggl_order_attribution',
                'PluginBros attribution',
                [$this, 'render_order_attribution_meta_box'],
                $screen,
                'side',
                'default'
            );
        }
    }

    public function render_order_attribution_meta_box($order_or_post): void {
        $order = $this->resolve_admin_order($order_or_post);
        if (!$order instanceof \WC_Order) {
            echo '<p class="description">Order attribution is unavailable for this screen.</p>';
            return;
        }

        $groups = $this->get_order_attribution_display_groups($order);
        $has_data = false;
        foreach ($groups as $group) {
            if (!empty($group['rows'])) {
                $has_data = true;
                break;
            }
        }

        echo '<div class="pbggl-order-attr">';

        if (!$has_data) {
            echo '<p class="pbggl-order-attr-empty">No PluginBros attribution data was captured for this order.</p>';
            echo '<p class="description">Attribution is stored when attribution capture is enabled before checkout and the visitor has first-touch or last-touch data.</p>';
            echo '</div>';
            return;
        }

        foreach ($groups as $group) {
            if (empty($group['rows'])) {
                continue;
            }
            echo '<h4>' . esc_html($group['title']) . '</h4>';
            echo '<dl>';
            foreach ($group['rows'] as $row) {
                echo '<dt>' . esc_html($row['label']) . '</dt>';
                echo '<dd>' . wp_kses_post($this->format_order_attribution_value((string)$row['value'])) . '</dd>';
            }
            echo '</dl>';
        }

        echo '</div>';
    }

    public function cron_health_check(): void {
        if ((int)$this->settings->get('logging_enabled', 0) !== 1) return;
        if ((int)$this->settings->get('health_monitor_enabled', 0) !== 1) return;

        $hours = max(1, (int)$this->settings->get('health_monitor_hours', 12));
        $last = (int)get_option('pbggl_last_purchase_ts', 0);
        if ($last <= 0) return;
        $age = time() - $last;
        if ($age < ($hours * HOUR_IN_SECONDS)) return;

        $last_alert = (int)get_option('pbggl_last_health_alert_ts', 0);
        if ($last_alert > 0 && $last_alert > (time() - ($hours * HOUR_IN_SECONDS))) return;

        $to = trim((string)$this->settings->get('health_monitor_email', ''));
        if ($to === '') $to = (string)get_option('admin_email');

        $subject = '[PluginBros GGL Suite] Purchase events missing';
        $msg = "We haven't seen a purchase event in the last {$hours} hours.\n\n" .
               "Last purchase seen: " . gmdate('c', $last) . "\n" .
               "Site: " . home_url() . "\n\n" .
               "Tip: open your site as admin with ?" . $this->settings->get('debug_param','pbggl_debug') . "=1 and confirm purchase events still fire.";
        wp_mail($to, $subject, $msg);

        // Prevent spamming: wait at least one cycle.
        update_option('pbggl_last_health_alert_ts', time(), false);
    }

    public function enqueue_assets(): void {
        if (!$this->is_data_layer_output_enabled() || !$this->is_wc_active()) {
            return;
        }

        $wc_script_path = PBGGL_PLUGIN_DIR . 'assets/js/pbggl-wc.js';
        $wc_script_ver = is_readable($wc_script_path) ? (string)filemtime($wc_script_path) : PBGGL_VERSION;
        wp_register_script('pbggl-wc', PBGGL_PLUGIN_URL . 'assets/js/pbggl-wc.js', ['pbggl-frontend'], $wc_script_ver, true);
        wp_enqueue_script('pbggl-wc');

        $enhanced_enabled = (int)$this->settings->get('enhanced_conversions_enabled', 0) === 1
            && $this->settings->has_legal_basis();

        $conf = [
            'restUrl' => esc_url_raw(rest_url('pbggl/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'currency' => $this->get_currency(),
            'events' => [
                'view_item' => (int)$this->settings->get('event_view_item', 1),
                'view_item_list' => (int)$this->settings->get('event_view_item_list', 1),
                'select_item' => (int)$this->settings->get('event_select_item', 1),
                'add_to_cart' => (int)$this->settings->get('event_add_to_cart', 1),
                'remove_from_cart' => (int)$this->settings->get('event_remove_from_cart', 1),
                'drawer_surface' => (int)$this->settings->get('event_drawer_surface', 1),
                'drawer_cart_click' => (int)$this->settings->get('event_drawer_cart_click', 1),
                'drawer_checkout_click' => (int)$this->settings->get('event_drawer_checkout_click', 1),
                'view_cart' => (int)$this->settings->get('event_view_cart', 1),
                'begin_checkout' => (int)$this->settings->get('event_begin_checkout', 1),
                'add_shipping_info' => (int)$this->settings->get('event_add_shipping_info', 1),
                'add_payment_info' => (int)$this->settings->get('event_add_payment_info', 1),
                'purchase' => (int)$this->settings->get('event_purchase', 1),
                'checkout_error' => (int)$this->settings->get('event_checkout_error', 1),
                'payment_failure' => (int)$this->settings->get('event_payment_failure', 1),
            ],
            'list' => [
                'name' => $this->get_list_name(),
                'id' => sanitize_title($this->get_list_name()),
                'items' => $this->get_loop_items(),
                'serverEmitted' => (function_exists('is_shop') && is_shop())
                    || (function_exists('is_product_category') && is_product_category())
                    || (function_exists('is_product_tag') && is_product_tag())
                    || (function_exists('is_search') && is_search()),
            ],
            'currentItem' => $this->current_product_item(),
            'cart' => [
                'value' => $this->get_cart_value(),
                'items' => $this->include_cart_contents() ? $this->get_cart_items() : [],
            ],
            'enhanced' => [
                'enabled' => $enhanced_enabled,
                'pushEvent' => $enhanced_enabled && (int)$this->settings->get('enhanced_conversions_push_event', 1) === 1,
                'captureClientSide' => $enhanced_enabled && (int)$this->settings->get('ecommerce_customer_data_enabled', 0) === 1 && (int)$this->settings->get('enhanced_conversions_capture_client_side', 1) === 1,
            ],
            'googleRemarketing' => [
                'enabled' => $this->is_google_ads_remarketing_enabled(),
            ],
            'payload' => [
                'includeCartContents' => (int)$this->settings->get('ecommerce_cart_contents_enabled', 1) === 1,
                'includeOrderItems' => (int)$this->settings->get('ecommerce_order_items_enabled', 1) === 1,
                'includeOrderDetails' => (int)$this->settings->get('ecommerce_order_details_enabled', 1) === 1,
                'includeCustomerData' => (int)$this->settings->get('ecommerce_customer_data_enabled', 0) === 1,
            ],
            'purchaseAck' => $this->purchase_ack_config(),
        ];

        wp_add_inline_script('pbggl-wc', 'window.PBGGL = window.PBGGL || {}; window.PBGGL.wc = ' . wp_json_encode($conf) . ';', 'before');
    }

    private function purchase_ack_config(): array {
        if (!function_exists('is_order_received_page') || !is_order_received_page()) {
            return ['enabled' => false];
        }
        $order_id = absint(get_query_var('order-received'));
        if (!$order_id && isset($_GET['key'])) {
            $order_id = wc_get_order_id_by_order_key(sanitize_text_field(wp_unslash($_GET['key'])));
        }
        $order = $order_id ? wc_get_order($order_id) : null;
        if (!$order instanceof \WC_Order) {
            return ['enabled' => false];
        }
        return [
            'enabled' => true,
            'url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('pbggl_confirm_purchase_browser'),
            'orderId' => (int)$order->get_id(),
            'orderKey' => (string)$order->get_order_key(),
            'eventId' => $this->get_or_create_purchase_event_id($order),
        ];
    }

    public function confirm_purchase_browser(): void {
        check_ajax_referer('pbggl_confirm_purchase_browser', 'nonce');
        $order_id = absint($_POST['order_id'] ?? 0);
        $order_key = sanitize_text_field(wp_unslash($_POST['order_key'] ?? ''));
        $event_id = sanitize_text_field(wp_unslash($_POST['event_id'] ?? ''));
        $order = $order_id ? wc_get_order($order_id) : null;
        if (!$order instanceof \WC_Order || $order_key === '' || $event_id === '') {
            wp_send_json_error(['message' => __('Invalid purchase confirmation.', 'ggl-suite')], 400);
        }
        if (!hash_equals((string)$order->get_order_key(), $order_key) || !hash_equals($this->get_or_create_purchase_event_id($order), $event_id)) {
            wp_send_json_error(['message' => __('Purchase confirmation did not match.', 'ggl-suite')], 403);
        }
        $order->update_meta_data('_pbggl_purchase_browser_confirmed', $event_id);
        $order->update_meta_data('_pbggl_purchase_browser_confirmed_ts', time());
        $order->save();
        if ($this->observations instanceof Observations) {
            $this->observations->update_status($event_id, 'browser_confirmed');
        }
        wp_send_json_success(['confirmed' => true]);
    }

    public function render_page_events(): void {
        if (!$this->is_data_layer_output_enabled() || !$this->is_wc_active()) {
            return;
        }
        $context_order = null;

        // Product detail.
        if ((int)$this->settings->get('event_view_item', 1) === 1 && function_exists('is_product') && is_product()) {
            global $product;
            if ($product instanceof \WC_Product) {
                $payload = [
                    'event' => 'view_item',
                    'ecommerce' => [
                        'currency' => $this->get_currency(),
                        'value' => (float) wc_get_price_to_display($product),
                        'items' => [$this->map_product_to_item($product)],
                    ],
                ];
                if ($this->is_google_ads_remarketing_enabled()) {
                    $payload['google_tag_params'] = $this->get_google_remarketing_params($payload['ecommerce']['items'], (float)$payload['ecommerce']['value'], 'product');
                }
                $this->print_datalayer_push($payload);
            }
        }

        // Item lists.
        if ((int)$this->settings->get('event_view_item_list', 1) === 1 && (is_shop() || is_product_category() || is_product_tag() || is_search())) {
            $items = $this->get_loop_items();
            if (!empty($items)) {
                $payload = [
                    'event' => 'view_item_list',
                    'ecommerce' => [
                        'currency' => $this->get_currency(),
                        'items' => $items,
                        'item_list_name' => $this->get_list_name(),
                    ],
                ];
                $this->print_datalayer_push($payload);
            }
        }

        // Cart page.
        if (function_exists('is_cart') && is_cart()) {
            if ((int)$this->settings->get('event_view_cart', 1) === 1) {
                $payload = [
                    'event' => 'view_cart',
                    'ecommerce' => [
                        'currency' => $this->get_currency(),
                        'value' => $this->get_cart_value(),
                    ],
                ];
                if ($this->include_cart_contents()) {
                    $payload['ecommerce']['items'] = $this->get_cart_items();
                }
                if ($this->is_google_ads_remarketing_enabled()) {
                    $payload['google_tag_params'] = $this->get_google_remarketing_params((array)($payload['ecommerce']['items'] ?? []), (float)$payload['ecommerce']['value'], 'cart');
                }
                $cart_entry = $this->get_cart_entry_context(['drawer_cart']);
                if (!empty($cart_entry)) {
                    $payload = array_merge($payload, $cart_entry);
                }
                $this->print_datalayer_push($payload);
                if (!empty($cart_entry)) {
                    $this->print_cart_entry_cleanup();
                }
            }
        }

        // Checkout page.
        if (function_exists('is_checkout') && is_checkout() && !is_order_received_page()) {
            if ((int)$this->settings->get('event_begin_checkout', 1) === 1) {
                $payload = [
                    'event' => 'begin_checkout',
                    'ecommerce' => [
                        'currency' => $this->get_currency(),
                        'value' => $this->get_cart_value(),
                        'coupon' => $this->get_applied_coupon(),
                    ],
                ];
                if ($this->include_cart_contents()) {
                    $payload['ecommerce']['items'] = $this->get_cart_items();
                }

                $user_data = $this->get_user_data_for_checkout();
                if (!empty($user_data)) {
                    $payload['user_data'] = $user_data;
                }
                if ($this->is_google_ads_remarketing_enabled()) {
                    $payload['google_tag_params'] = $this->get_google_remarketing_params((array)($payload['ecommerce']['items'] ?? []), (float)$payload['ecommerce']['value'], 'cart');
                }
                $cart_entry = $this->get_cart_entry_context(['drawer_checkout', 'full_cart']);
                if (!empty($cart_entry)) {
                    $payload = array_merge($payload, $cart_entry);
                }
                $this->print_datalayer_push($payload);
                if (!empty($cart_entry)) {
                    $this->print_cart_entry_cleanup();
                }
            }
        }

        // Thank you page purchase.
        if ((int)$this->settings->get('event_purchase', 1) === 1 && function_exists('is_order_received_page') && is_order_received_page()) {
            $order_id = absint(get_query_var('order-received'));
            if (!$order_id && isset($_GET['key'])) {
                $order_id = wc_get_order_id_by_order_key(sanitize_text_field(wp_unslash($_GET['key'])));
            }
            $order = $order_id ? wc_get_order($order_id) : null;
            if ($order instanceof \WC_Order) {
                $context_order = $order;
                if ($this->should_allow_purchase($order)) {
                    if (!$this->is_order_browser_purchase_tracked($order)) {
                        $payload = $this->map_order_to_purchase_event($order);
                        $this->print_datalayer_push($payload);
                        $google_ads = $this->map_order_to_google_ads_event($order, $payload);
                        if (!empty($google_ads)) {
                            $this->print_datalayer_push($google_ads);
                        }
                        foreach ($this->map_order_to_extra_google_ads_events($order, $payload) as $extra_google_ads) {
                            $this->print_datalayer_push($extra_google_ads);
                        }
                        $this->mark_order_browser_purchase_tracked($order);
                        if ($this->observations instanceof Observations) {
                            $this->observations->update_status($this->get_or_create_purchase_event_id($order), 'browser_emitted');
                        }
                    }
                }
            }
        }

        if (
            (int)$this->settings->get('event_payment_failure', 1) === 1
            && function_exists('is_checkout_pay_page')
            && is_checkout_pay_page()
        ) {
            $failed_order_id = absint(get_query_var('order-pay'));
            $failed_order = $failed_order_id ? wc_get_order($failed_order_id) : null;
            if ($failed_order instanceof \WC_Order && $failed_order->has_status('failed')) {
                $failure_id = $this->payment_failure_event_id($failed_order);
                if ((string)$failed_order->get_meta('_pbggl_payment_failure_browser_emitted', true) !== $failure_id) {
                    $this->print_datalayer_push([
                        'event' => 'ggl_payment_failure',
                        'event_id' => $failure_id,
                        'order_id' => (int)$failed_order->get_id(),
                        'checkout_stage' => 'payment',
                        'payment_gateway' => sanitize_key((string)$failed_order->get_payment_method()),
                        'error_category' => 'payment_failed',
                        'retry_state' => 'payment_retry_available',
                        'timestamp' => time(),
                    ]);
                    $failed_order->update_meta_data('_pbggl_payment_failure_browser_emitted', $failure_id);
                    $failed_order->save();
                }
            }
        }

        $context = $this->get_context_for_page($context_order);
        $this->maybe_fire_custom_events($context);
    }

    public function filter_cart_remove_link(string $link, string $cart_item_key): string {
        if (!$this->is_wc_active()) {
            return $link;
        }
        $cart = WC()->cart;
        if (!$cart) {
            return $link;
        }
        $item = $cart->get_cart_item($cart_item_key);
        if (empty($item['product_id'])) {
            return $link;
        }
        $pid = (int)$item['product_id'];
        $vid = !empty($item['variation_id']) ? (int)$item['variation_id'] : 0;
        $qty = !empty($item['quantity']) ? (int)$item['quantity'] : 1;
        // Add attributes for JS.
        return str_replace('<a ', '<a data-pbggl-product-id="' . esc_attr($pid) . '" data-pbggl-variation-id="' . esc_attr($vid) . '" data-pbggl-qty="' . esc_attr($qty) . '" ', $link);
    }

    private function print_datalayer_push(array $payload): void {
        wp_print_inline_script_tag('window.dataLayer=window.dataLayer||[];(window.PBGGL&&window.PBGGL.push?window.PBGGL.push:function(p){window.dataLayer.push(p);})(' . wp_json_encode($payload) . ');');
    }

    private function get_cart_entry_context(array $allowed_methods): array {
        if (empty($_COOKIE['pbggl_cart_entry'])) {
            return [];
        }
        $decoded = rawurldecode((string)wp_unslash($_COOKIE['pbggl_cart_entry']));
        $context = json_decode($decoded, true);
        if (!is_array($context)) {
            return [];
        }
        $method = sanitize_key((string)($context['method'] ?? ''));
        $timestamp = absint($context['timestamp'] ?? 0);
        $flow_id = sanitize_text_field((string)($context['flow_id'] ?? ''));
        if (!in_array($method, $allowed_methods, true) || $timestamp <= 0 || abs(time() - $timestamp) > 600) {
            return [];
        }
        $result = ['cart_entry_method' => $method];
        if ($flow_id !== '') {
            $result['drawer_flow_id'] = substr($flow_id, 0, 64);
        }
        return $result;
    }

    private function print_cart_entry_cleanup(): void {
        wp_print_inline_script_tag("try{sessionStorage.removeItem('pbggl_cart_entry');}catch(e){}document.cookie='pbggl_cart_entry=; Max-Age=0; Path=/; SameSite=Lax';");
    }

    private function map_product_to_item(\WC_Product $product, int $index = 1): array {
        $id = (int)$product->get_id();
        $parent_id = $product->is_type('variation') ? $product->get_parent_id() : 0;
        $context_id = $this->get_taxonomy_context_product_id($product);

        $brand = $this->get_brand_for_product($context_id);

        $cats = wc_get_product_category_list($context_id, ' > ', '', '');
        $price = (float) wc_get_price_to_display($product);

        $item = [
            'item_id' => (string)$id,
            'item_name' => $product->get_name(),
            'affiliation' => get_bloginfo('name'),
            'currency' => $this->get_currency(),
            'price' => $price,
            'quantity' => 1,
            'index' => $index,
        ];

        if ($parent_id) {
            $item['item_group_id'] = (string)$parent_id;
        }
        if ($brand) {
            $item['item_brand'] = $brand;
        }
        if ($cats) {
            // Best-effort split into category levels.
            $levels = array_map('trim', explode('>', wp_strip_all_tags($cats)));
            foreach ($levels as $i => $lvl) {
                if ($i === 0) $item['item_category'] = $lvl;
                if ($i === 1) $item['item_category2'] = $lvl;
                if ($i === 2) $item['item_category3'] = $lvl;
                if ($i === 3) $item['item_category4'] = $lvl;
                if ($i === 4) $item['item_category5'] = $lvl;
            }
        }

        // Variation attributes as item_variant.
        if ($product->is_type('variation')) {
            $attrs = $product->get_attributes();
            $variant_parts = [];
            foreach ($attrs as $k => $v) {
                if (!is_scalar($v)) {
                    continue;
                }
                $variant_parts[] = $this->format_attribute_value((string)$k, (string)$v);
            }
            $item['item_variant'] = trim(implode(' / ', array_filter($variant_parts)));
        }

        // SKU.
        $sku = $product->get_sku();
        if (!$sku && $parent_id) {
            $parent = $this->get_parent_product($product);
            if ($parent instanceof \WC_Product) {
                $sku = $parent->get_sku();
            }
        }
        if ($sku) {
            $item['item_sku'] = $sku;
        }

        return $item;
    }

    private function get_parent_product(\WC_Product $product): ?\WC_Product {
        if (!$product->is_type('variation')) {
            return null;
        }
        $parent_id = (int)$product->get_parent_id();
        if ($parent_id <= 0) {
            return null;
        }
        $parent = wc_get_product($parent_id);
        return $parent instanceof \WC_Product ? $parent : null;
    }

    private function get_taxonomy_context_product_id(\WC_Product $product): int {
        if ($product->is_type('variation')) {
            $parent_id = (int)$product->get_parent_id();
            if ($parent_id > 0) {
                return $parent_id;
            }
        }
        return (int)$product->get_id();
    }

    private function format_attribute_value(string $attribute, string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $taxonomy = $attribute;
        if (strpos($taxonomy, 'attribute_') === 0) {
            $taxonomy = substr($taxonomy, 10);
        }
        if (strpos($taxonomy, 'pa_') !== 0 && taxonomy_exists('pa_' . $taxonomy)) {
            $taxonomy = 'pa_' . $taxonomy;
        }

        if (taxonomy_exists($taxonomy)) {
            $term = get_term_by('slug', $value, $taxonomy);
            if ($term && !is_wp_error($term)) {
                return (string)$term->name;
            }
        }

        return $value;
    }

    private function get_brand_for_product(int $product_id): string {
        $source = (string)$this->settings->get('brand_source', 'taxonomy');
        if ($source === 'meta') {
            $key = trim((string)$this->settings->get('brand_meta_key', ''));
            if ($key !== '') {
                $val = get_post_meta($product_id, $key, true);
                if (is_string($val) && $val !== '') {
                    return $val;
                }
                if (is_array($val) && !empty($val)) {
                    // Some ACF fields may return arrays.
                    $first = reset($val);
                    if (is_string($first)) {
                        return $first;
                    }
                }
            }
            return '';
        }

        $taxonomy = trim((string)$this->settings->get('brand_taxonomy', 'product_brand'));
        if ($taxonomy === '' || !taxonomy_exists($taxonomy)) {
            return '';
        }
        $terms = get_the_terms($product_id, $taxonomy);
        if (is_array($terms) && !empty($terms)) {
            return (string) $terms[0]->name;
        }
        return '';
    }

    private function get_user_data_for_checkout(): array {
        $data = [];
        if (
            (int)$this->settings->get('enhanced_conversions_enabled', 0) === 1
            && (int)$this->settings->get('enhanced_conversions_capture_checkout', 1) === 1
            && $this->settings->has_legal_basis()
            && function_exists('WC')
            && WC()->customer
        ) {
            $customer = WC()->customer;
            $data = $this->hash_user_data([
                'email' => $customer->get_billing_email(),
                'phone' => $customer->get_billing_phone(),
                'first_name' => $customer->get_billing_first_name(),
                'last_name' => $customer->get_billing_last_name(),
                'street' => $customer->get_billing_address_1(),
                'city' => $customer->get_billing_city(),
                'region' => $customer->get_billing_state(),
                'postal_code' => $customer->get_billing_postcode(),
                'country' => $customer->get_billing_country(),
            ]);
        }
        return (array)apply_filters('pbggl_checkout_user_data', $data, $this);
    }

    private function get_user_data_for_order(\WC_Order $order): array {
        $data = [];
        if (
            (int)$this->settings->get('enhanced_conversions_enabled', 0) === 1
            && (int)$this->settings->get('enhanced_conversions_capture_thankyou', 1) === 1
            && $this->settings->has_legal_basis()
        ) {
            $data = $this->hash_user_data([
                'email' => $order->get_billing_email(),
                'phone' => $order->get_billing_phone(),
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'street' => trim($order->get_billing_address_1() . ' ' . $order->get_billing_address_2()),
                'city' => $order->get_billing_city(),
                'region' => $order->get_billing_state(),
                'postal_code' => $order->get_billing_postcode(),
                'country' => $order->get_billing_country(),
            ]);
        }
        return (array)apply_filters('pbggl_order_user_data', $data, $order, $this);
    }

    private function is_attribution_enabled(): bool {
        return (int)$this->settings->get('attribution_enabled', 0) === 1 && $this->settings->has_legal_basis();
    }

    private function is_google_ads_purchase_enabled(): bool {
        return (int)$this->settings->get('google_ads_enabled', 0) === 1
            && $this->settings->has_legal_basis();
    }

    private function is_google_ads_enhanced_conversions_enabled(): bool {
        return (int)$this->settings->get('enhanced_conversions_enabled', 0) === 1
            && (int)$this->settings->get('google_ads_enhanced_conversions', 0) === 1
            && $this->settings->has_legal_basis();
    }

    private function is_google_ads_remarketing_enabled(): bool {
        return (int)$this->settings->get('google_ads_remarketing_enabled', 0) === 1
            && $this->settings->has_legal_basis();
    }

    private function hash_user_data(array $raw): array {
        // Google expects normalized SHA-256 identifiers, with country/postcode
        // left in normalized plaintext inside the address object.
        $out = [];
        if (!empty($raw['email'])) {
            $out['sha256_email_address'] = $this->sha256_email((string)$raw['email']);
        }
        if (!empty($raw['phone'])) {
            $phone_hash = $this->sha256_phone((string)$raw['phone'], (string)($raw['country'] ?? ''));
            if ($phone_hash !== '') {
                $out['sha256_phone_number'] = $phone_hash;
            }
        }
        $first = !empty($raw['first_name']) ? $this->sha256_generic((string)$raw['first_name']) : '';
        $last = !empty($raw['last_name']) ? $this->sha256_generic((string)$raw['last_name']) : '';
        $country = !empty($raw['country']) ? strtoupper(trim((string)$raw['country'])) : '';
        $postal = !empty($raw['postal_code']) ? strtoupper(trim((string)$raw['postal_code'])) : '';
        if ($first && $last && $country && $postal) {
            $out['address'] = [
                'sha256_first_name' => $first,
                'sha256_last_name' => $last,
                'postal_code' => $postal,
                'country' => $country,
            ];
            if (!empty($raw['street'])) {
                $out['address']['sha256_street'] = $this->sha256_generic((string)$raw['street']);
            }
            if (!empty($raw['city'])) {
                $out['address']['city'] = strtolower(trim((string)$raw['city']));
            }
            if (!empty($raw['region'])) {
                $out['address']['region'] = strtolower(trim((string)$raw['region']));
            }
        }
        return $out;
    }

    private function sha256_email(string $email): string {
        $v = strtolower(trim($email));
        return $v ? hash('sha256', $v) : '';
    }

    private function sha256_phone(string $phone, string $country = ''): string {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (!$digits) {
            return '';
        }
        if (strpos(trim($phone), '+') !== 0) {
            $prefixes = [
                'US' => '1', 'CA' => '1', 'GB' => '44', 'BE' => '32', 'NL' => '31',
                'DE' => '49', 'FR' => '33', 'ES' => '34', 'IT' => '39', 'AT' => '43',
                'CH' => '41', 'IE' => '353', 'DK' => '45', 'SE' => '46', 'NO' => '47',
                'FI' => '358', 'AU' => '61', 'NZ' => '64',
            ];
            $country = strtoupper($country);
            if (!isset($prefixes[$country])) {
                return '';
            }
            $digits = $prefixes[$country] . ltrim($digits, '0');
        }
        return hash('sha256', '+' . $digits);
    }

    private function sha256_generic(string $value): string {
        $v = strtolower(trim(preg_replace('/\s+/', ' ', $value)));
        return $v ? hash('sha256', $v) : '';
    }

    private function get_loop_items(): array {
        global $wp_query;
        if (!$wp_query || empty($wp_query->posts)) {
            return [];
        }
        $items = [];
        $index = 1;
        foreach ($wp_query->posts as $post) {
            if ($post instanceof \WP_Post && $post->post_type === 'product') {
                $p = wc_get_product($post->ID);
                if ($p instanceof \WC_Product) {
                    $items[] = $this->map_product_to_item($p, $index);
                    $index++;
                    if ($index > 40) {
                        break; // avoid huge payloads
                    }
                }
            }
        }
        return $items;
    }

    private function current_product_item(): array {
        if (!function_exists('is_product') || !is_product()) {
            return [];
        }
        global $product;
        return $product instanceof \WC_Product ? $this->map_product_to_item($product) : [];
    }

    private function get_cart_items(): array {
        if (!WC()->cart) {
            return [];
        }
        $items = [];
        $index = 1;
        foreach (WC()->cart->get_cart() as $cart_item) {
            if (empty($cart_item['data']) || !($cart_item['data'] instanceof \WC_Product)) {
                continue;
            }
            /** @var \WC_Product $product */
            $product = $cart_item['data'];
            $item = $this->map_product_to_item($product, $index);
            $item['quantity'] = (int)($cart_item['quantity'] ?? 1);
            $items[] = $item;
            $index++;
        }
        return $items;
    }

    private function get_cart_value(): float {
        if (!WC()->cart) {
            return 0.0;
        }
        return (float) WC()->cart->get_total('edit');
    }

    private function get_currency(): string {
        $override = trim((string)$this->settings->get('currency', ''));
        if ($override) {
            return $override;
        }
        return function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'EUR';
    }

    private function get_applied_coupon(): string {
        if (!WC()->cart) {
            return '';
        }
        $coupons = WC()->cart->get_applied_coupons();
        return !empty($coupons) ? (string) $coupons[0] : '';
    }

    private function get_list_name(): string {
        if (is_shop()) return 'Shop';
        if (is_product_category()) {
            $obj = get_queried_object();
            return $obj && !empty($obj->name) ? (string)$obj->name : 'Category';
        }
        if (is_search()) return 'Search results';
        return 'Product list';
    }

    private function map_order_to_purchase_event(\WC_Order $order): array {
        $items = $this->include_order_items() ? $this->get_order_items($order) : [];

        $value = $this->compute_value_for_order($order);
        $event_id = $this->get_or_create_purchase_event_id($order);
        $payload = [
            'event' => 'purchase',
            'ecommerce' => [
                'transaction_id' => (string) $order->get_order_number(),
                'event_id' => $event_id,
                'currency' => $order->get_currency(),
                'value' => (float) $value,
            ],
        ];
        if ($this->include_order_details()) {
            $payload['ecommerce']['affiliation'] = get_bloginfo('name');
            $payload['ecommerce']['tax'] = (float) $order->get_total_tax();
            $payload['ecommerce']['shipping'] = (float) $order->get_shipping_total();
            $payload['ecommerce']['coupon'] = $order->get_coupon_codes() ? implode(',', $order->get_coupon_codes()) : '';
        }
        if (!empty($items)) {
            $payload['ecommerce']['items'] = $items;
        }

        if ($this->is_google_ads_remarketing_enabled()) {
            $payload['google_tag_params'] = $this->get_google_remarketing_params($items, (float)$value, 'purchase');
        }

        $user_data = $this->get_user_data_for_order($order);
        if (!empty($user_data)) {
            $payload['user_data'] = $user_data;
        }

        return $payload;
    }

    private function get_order_items(\WC_Order $order): array {
        $items = [];
        $index = 1;
        foreach ($order->get_items() as $item) {
            if (!$item instanceof \WC_Order_Item_Product) {
                continue;
            }
            $product = $item->get_product();
            if (!$product instanceof \WC_Product) {
                continue;
            }
            $mapped = $this->map_product_to_item($product, $index);
            $mapped['quantity'] = (int) $item->get_quantity();
            $mapped['price'] = (float) $order->get_item_total($item, false);
            $items[] = $mapped;
            $index++;
        }
        return $items;
    }

    private function include_cart_contents(): bool {
        return (int)$this->settings->get('ecommerce_cart_contents_enabled', 1) === 1;
    }

    private function include_order_items(): bool {
        return (int)$this->settings->get('ecommerce_order_items_enabled', 1) === 1;
    }

    private function include_order_details(): bool {
        return (int)$this->settings->get('ecommerce_order_details_enabled', 1) === 1;
    }

    private function map_order_to_google_ads_event(\WC_Order $order, array $purchase_payload): array {
        if (!$this->is_google_ads_purchase_enabled()) {
            return [];
        }
        $conversion_id = trim((string)$this->settings->get('google_ads_conversion_id', ''));
        $label = trim((string)$this->settings->get('google_ads_purchase_label', ''));
        if ($conversion_id === '' || $label === '') {
            return [];
        }
        $ecom = isset($purchase_payload['ecommerce']) && is_array($purchase_payload['ecommerce']) ? $purchase_payload['ecommerce'] : [];
        $payload = [
            'event' => 'google_ads_purchase',
            'send_to' => $conversion_id . '/' . $label,
            'value' => (float)($ecom['value'] ?? $order->get_total()),
            'currency' => (string)($ecom['currency'] ?? $order->get_currency()),
            'transaction_id' => (string)$order->get_order_number(),
            'event_id' => (string)($ecom['event_id'] ?? $this->get_or_create_purchase_event_id($order)),
            'new_customer' => (string)$order->get_meta('_pbggl_new_customer', true) === 'yes',
        ];
        if (!empty($purchase_payload['user_data']) && $this->is_google_ads_enhanced_conversions_enabled()) {
            $payload['user_data'] = $purchase_payload['user_data'];
        }
        if ($this->is_google_ads_remarketing_enabled()) {
            $payload['google_tag_params'] = $this->get_google_remarketing_params((array)($ecom['items'] ?? []), (float)$payload['value'], 'purchase');
        }
        foreach (['gclid', 'gbraid', 'wbraid'] as $click_key) {
            $click_value = $this->first_non_empty([
                'last' => (string)$order->get_meta('_pbggl_attr_last_' . $click_key, true),
                'first' => (string)$order->get_meta('_pbggl_attr_first_' . $click_key, true),
            ], ['last', 'first']);
            if ($click_value !== '') {
                $payload[$click_key] = $click_value;
            }
        }
        return $payload;
    }

    private function map_order_to_extra_google_ads_events(\WC_Order $order, array $purchase_payload): array {
        return (array)apply_filters('pbggl_extra_google_ads_events', [], $order, $purchase_payload, $this);
    }

    private function get_google_remarketing_params(array $items, float $value, string $page_type): array {
        $ids = [];
        foreach ($items as $item) {
            if (is_array($item) && !empty($item['item_id'])) {
                $ids[] = (string)$item['item_id'];
            }
        }
        return [
            'ecomm_prodid' => count($ids) === 1 ? $ids[0] : $ids,
            'ecomm_pagetype' => $page_type,
            'ecomm_totalvalue' => $value,
            'google_business_vertical' => 'retail',
        ];
    }

    private function compute_value_for_order(\WC_Order $order): float {
        $revenue = (float)$order->get_total();
        return (float)apply_filters('pbggl_order_conversion_value', $revenue, $order, $this);
    }

    private function category_rule_percent_for_product(int $product_id): float {
        $json = (string)$this->settings->get('category_margin_rules_json', '');
        if (!$json) return (float)$this->settings->get('fixed_margin_percent', 40);
        $rules = json_decode($json, true);
        if (!is_array($rules)) return (float)$this->settings->get('fixed_margin_percent', 40);
        $terms = get_the_terms($product_id, 'product_cat');
        $slugs = [];
        if (is_array($terms)) {
            foreach ($terms as $t) {
                if (!empty($t->slug)) $slugs[] = (string)$t->slug;
            }
        }
        foreach ($rules as $r) {
            if (!is_array($r)) continue;
            $cat = isset($r['category']) ? (string)$r['category'] : '';
            $pct = isset($r['percent']) ? (float)$r['percent'] : null;
            if ($cat && $pct !== null && in_array($cat, $slugs, true)) {
                return (float)$pct;
            }
        }
        return (float)$this->settings->get('fixed_margin_percent', 40);
    }

    private function log_event(string $event, array $payload = [], array $ctx = []): void {
        if (!$this->settings->has_legal_basis()) return;
        if ((int)$this->settings->get('logging_enabled', 0) !== 1) return;
        $allowed_events = $this->get_logged_event_names();
        if (!empty($allowed_events) && !in_array($event, $allowed_events, true)) return;
        if ($this->logger instanceof Logger) {
            $this->logger->log($event, $payload, $ctx);
        }

        if ($event === 'purchase') {
            update_option('pbggl_last_purchase_ts', time(), false);
        }
    }

    private function get_logged_event_names(): array {
        $raw = trim((string)$this->settings->get('logging_event_names', 'purchase,add_to_cart,begin_checkout'));
        if ($raw === '') {
            return [];
        }
        $events = array_filter(array_map('trim', explode(',', $raw)));
        return array_values(array_unique(array_filter(array_map('sanitize_key', $events))));
    }

    private function bump_stat(string $type, int $product_id, int $qty): void {
        if (!$this->settings->has_legal_basis()) return;
        if ((int)$this->settings->get('logging_enabled', 0) !== 1) return;
        $stats = get_option('pbggl_product_stats', ['add_to_cart'=>[], 'purchase'=>[]]);
        if (!is_array($stats)) $stats = ['add_to_cart'=>[], 'purchase'=>[]];
        if (!isset($stats[$type]) || !is_array($stats[$type])) $stats[$type] = [];
        $stats[$type][$product_id] = (int)($stats[$type][$product_id] ?? 0) + max(0, $qty);
        $stats['_ts'] = time();
        update_option('pbggl_product_stats', $stats, false);
    }

    private function maybe_send_shadow_purchase(\WC_Order $order, array $payload): void {
        do_action('pbggl_maybe_send_shadow_purchase', $order, $payload, $this);
    }

    public function build_measurement_protocol_payload(\WC_Order $order, array $payload): array {
        $ecom = $payload['ecommerce'] ?? [];
        $measurement = [
            'client_id' => $this->get_client_id_for_order($order),
            'events' => [
                [
                    'name' => 'purchase',
                    'params' => [
                        'transaction_id' => (string)($ecom['transaction_id'] ?? $order->get_order_number()),
                        'currency' => (string)($ecom['currency'] ?? $order->get_currency()),
                        'value' => (float)($ecom['value'] ?? $order->get_total()),
                        'tax' => (float)($ecom['tax'] ?? $order->get_total_tax()),
                        'shipping' => (float)($ecom['shipping'] ?? $order->get_shipping_total()),
                        'items' => (array)($ecom['items'] ?? []),
                        'event_id' => (string)($ecom['event_id'] ?? $this->get_or_create_purchase_event_id($order)),
                        'session_id' => $this->get_session_id_for_order($order),
                        'engagement_time_msec' => 1,
                    ],
                ],
            ],
        ];
        if (!empty($payload['user_data']) && Entitlements::can('track.server_enhanced_conversions')) {
            $measurement['user_data'] = $payload['user_data'];
        }
        return $measurement;
    }

    private function get_client_id_for_order(\WC_Order $order): string {
        $stored = (string)$order->get_meta('_pbggl_ga_client_id', true);
        if (preg_match('/^\d+\.\d+$/', $stored)) {
            return $stored;
        }
        if (!empty($_COOKIE['_ga'])) {
            $parts = explode('.', sanitize_text_field(wp_unslash($_COOKIE['_ga'])));
            if (count($parts) >= 4) {
                return $parts[count($parts)-2] . '.' . $parts[count($parts)-1];
            }
        }
        $customer_id = (string)$order->get_customer_id();
        if ($customer_id !== '') {
            return $customer_id . '.' . $order->get_id();
        }
        $created = $order->get_date_created();
        $timestamp = $created ? $created->getTimestamp() : $order->get_id();
        return (string)$order->get_id() . '.' . (string)$timestamp;
    }

    private function get_session_id_for_order(\WC_Order $order): int {
        $stored = (int)$order->get_meta('_pbggl_ga_session_id', true);
        if ($stored > 0) {
            return $stored;
        }
        $created = $order->get_date_created();
        return $created ? $created->getTimestamp() : time();
    }

    private function capture_ga_session_context(\WC_Order $order): void {
        if (!$this->settings->has_legal_basis()) {
            return;
        }
        if (!empty($_COOKIE['_ga'])) {
            $parts = explode('.', sanitize_text_field(wp_unslash($_COOKIE['_ga'])));
            if (count($parts) >= 4) {
                $client_id = $parts[count($parts) - 2] . '.' . $parts[count($parts) - 1];
                if (preg_match('/^\d+\.\d+$/', $client_id)) {
                    $order->update_meta_data('_pbggl_ga_client_id', $client_id);
                }
            }
        }
        $cookie_names = array_keys($_COOKIE);
        $measurement_id = strtoupper(trim((string)$this->settings->get('ga4_measurement_id', '')));
        if (preg_match('/^G-([A-Z0-9]+)$/', $measurement_id, $matches)) {
            $preferred_cookie = '_ga_' . $matches[1];
            $cookie_names = array_values(array_unique(array_merge([$preferred_cookie], $cookie_names)));
        }
        foreach ($cookie_names as $cookie_name) {
            if (strpos((string)$cookie_name, '_ga_') !== 0) {
                continue;
            }
            if (!isset($_COOKIE[$cookie_name])) {
                continue;
            }
            $value = sanitize_text_field(wp_unslash((string)$_COOKIE[$cookie_name]));
            if (preg_match('/^GS\d+\.\d+\.(?:s)?(\d+)/', $value, $matches)) {
                $order->update_meta_data('_pbggl_ga_session_id', (int)$matches[1]);
                break;
            }
        }
    }

    private function get_or_create_purchase_event_id(\WC_Order $order): string {
        $event_id = (string)$order->get_meta('_pbggl_purchase_event_id', true);
        if ($event_id === '') {
            $legacy = (string)$order->get_meta('_pbggl_event_id', true);
            $fingerprint = hash_hmac(
                'sha256',
                (string)$order->get_id() . '|' . (string)$order->get_order_key(),
                wp_salt('nonce')
            );
            $event_id = $legacy !== '' ? $legacy : 'pbggl_' . $order->get_id() . '_' . substr($fingerprint, 0, 16);
            $order->update_meta_data('_pbggl_purchase_event_id', $event_id);
            $order->save();
        }
        return $event_id;
    }

    private function payment_failure_event_id(\WC_Order $order, bool $renew = false): string {
        $event_id = $renew ? '' : (string)$order->get_meta('_pbggl_payment_failure_event_id', true);
        if ($event_id === '') {
            $event_id = 'pbggl_payment_failure_' . (int)$order->get_id() . '_' . wp_generate_password(8, false, false);
            $order->update_meta_data('_pbggl_payment_failure_event_id', $event_id);
            $order->save();
        }
        return $event_id;
    }

    private function is_order_browser_purchase_tracked(\WC_Order $order): bool {
        return (string)$order->get_meta('_pbggl_purchase_browser_tracked', true) === $this->get_or_create_purchase_event_id($order);
    }

    private function mark_order_browser_purchase_tracked(\WC_Order $order): void {
        $order->update_meta_data('_pbggl_purchase_browser_tracked', $this->get_or_create_purchase_event_id($order));
        $order->update_meta_data('_pbggl_purchase_browser_tracked_ts', time());
        $order->save();
    }

    private function store_order_profit_value(\WC_Order $order, float $value): void {
        $order->update_meta_data('_pbggl_conversion_value', $value);
        $order->update_meta_data('_pbggl_value_mode', (string)$this->settings->get('value_mode', 'revenue'));
        $order->save();
    }

    private function resolve_admin_order($order_or_post): ?\WC_Order {
        if ($order_or_post instanceof \WC_Order) {
            return $order_or_post;
        }
        if ($order_or_post instanceof \WP_Post) {
            $order = wc_get_order($order_or_post->ID);
            return $order instanceof \WC_Order ? $order : null;
        }
        $order_id = 0;
        if (isset($_GET['id'])) {
            $order_id = absint(wp_unslash($_GET['id']));
        } elseif (isset($_GET['post'])) {
            $order_id = absint(wp_unslash($_GET['post']));
        }
        if ($order_id <= 0) {
            return null;
        }
        $order = wc_get_order($order_id);
        return $order instanceof \WC_Order ? $order : null;
    }

    private function get_order_attribution_display_groups(\WC_Order $order): array {
        return [
            [
                'title' => 'Summary',
                'rows' => $this->get_order_attribution_summary_rows($order),
            ],
            [
                'title' => 'First touch',
                'rows' => $this->get_order_attribution_touch_rows($order, 'first'),
            ],
            [
                'title' => 'Last touch',
                'rows' => $this->get_order_attribution_touch_rows($order, 'last'),
            ],
            [
                'title' => 'Technical',
                'rows' => $this->get_order_attribution_rows($order, [
                    '_pbggl_attr_user_agent' => 'User agent',
                ]),
            ],
        ];
    }

    private function get_order_attribution_touch_rows(\WC_Order $order, string $prefix): array {
        $labels = [
            'source' => 'Source',
            'medium' => 'Medium',
            'campaign' => 'Campaign',
            'content' => 'Content',
            'term' => 'Term',
            'landing_page' => 'Landing page',
            'referrer' => 'Referrer',
            'timestamp' => 'Captured at',
            'utm_source' => 'UTM source',
            'utm_medium' => 'UTM medium',
            'utm_campaign' => 'UTM campaign',
            'utm_term' => 'UTM term',
            'utm_content' => 'UTM content',
            'gclid' => 'gclid',
            'gbraid' => 'gbraid',
            'wbraid' => 'wbraid',
            'fbclid' => 'fbclid',
        ];

        $keys = [];
        foreach ($labels as $key => $label) {
            $keys['_pbggl_attr_' . $prefix . '_' . $key] = $label;
        }
        return $this->get_order_attribution_rows($order, $keys);
    }

    private function get_order_attribution_summary_rows(\WC_Order $order): array {
        $summary = $this->derive_order_attribution_summary($order);
        $rows = [];
        foreach ([
            'source' => 'Source',
            'medium' => 'Medium',
            'campaign' => 'Campaign',
            'content' => 'Content',
            'term' => 'Term',
            'source_type' => 'Source type',
            'landing_page' => 'Landing page',
            'referrer' => 'Referrer',
            'click_id' => 'Click ID',
        ] as $key => $label) {
            if (isset($summary[$key]) && $summary[$key] !== '') {
                $rows[] = ['label' => $label, 'value' => (string)$summary[$key]];
            }
        }

        return array_merge($rows, $this->get_order_attribution_rows($order, [
            '_pbggl_attr_conversion_path' => 'Conversion path',
            '_pbggl_attr_device_type' => 'Device type',
            '_pbggl_attr_browser' => 'Browser',
            '_pbggl_attr_os' => 'Operating system',
            '_pbggl_attr_country' => 'Country',
            '_pbggl_attr_ip_hash' => 'IP hash',
        ]));
    }

    private function derive_order_attribution_summary(\WC_Order $order): array {
        $touch = [];
        foreach (['last', 'first'] as $prefix) {
            $candidate = $this->get_order_touch_values($order, $prefix);
            if (!empty(array_filter($candidate, 'strlen'))) {
                $touch = $candidate;
                break;
            }
        }

        $stored_source = (string)$order->get_meta('_pbggl_attr_source', true);
        $stored_medium = (string)$order->get_meta('_pbggl_attr_medium', true);
        $stored_campaign = (string)$order->get_meta('_pbggl_attr_campaign', true);
        $stored_content = (string)$order->get_meta('_pbggl_attr_content', true);
        $stored_term = (string)$order->get_meta('_pbggl_attr_term', true);
        $stored_source_type = (string)$order->get_meta('_pbggl_attr_source_type', true);
        $stored_landing_page = (string)$order->get_meta('_pbggl_attr_landing_page', true);
        $stored_referrer = (string)$order->get_meta('_pbggl_attr_referrer', true);
        $stored_click_id = (string)$order->get_meta('_pbggl_attr_click_id', true);

        if ($stored_source !== '' || $stored_medium !== '' || $stored_campaign !== '' || $stored_landing_page !== '') {
            return [
                'source' => $stored_source,
                'medium' => $stored_medium,
                'campaign' => $stored_campaign,
                'content' => $stored_content,
                'term' => $stored_term,
                'source_type' => $stored_source_type,
                'landing_page' => $stored_landing_page,
                'referrer' => $stored_referrer,
                'click_id' => $stored_click_id,
            ];
        }

        return $this->derive_touch_attribution_summary($touch);
    }

    private function get_order_touch_values(\WC_Order $order, string $prefix): array {
        $values = [];
        foreach (['landing_page','referrer','timestamp','utm_source','utm_medium','utm_campaign','utm_term','utm_content','gclid','gbraid','wbraid','fbclid'] as $key) {
            $values[$key] = (string)$order->get_meta('_pbggl_attr_' . $prefix . '_' . $key, true);
        }
        $derived = $this->derive_touch_attribution_summary($values);
        foreach ([
            'source' => 'source',
            'medium' => 'medium',
            'campaign' => 'utm_campaign',
            'content' => 'utm_content',
            'term' => 'utm_term',
        ] as $target => $source_key) {
            if ($target === 'source' || $target === 'medium') {
                $values[$target] = $derived[$target] ?? '';
            } else {
                $values[$target] = $values[$source_key] ?? '';
            }
        }
        return $values;
    }

    private function get_order_attribution_rows(\WC_Order $order, array $keys): array {
        $rows = [];
        foreach ($keys as $meta_key => $label) {
            $value = (string)$order->get_meta($meta_key, true);
            if ($value === '') {
                continue;
            }
            $rows[] = [
                'label' => (string)$label,
                'value' => $value,
            ];
        }
        return $rows;
    }

    private function format_order_attribution_value(string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $value)) {
            return '<a href="' . esc_url($value) . '" target="_blank" rel="noopener noreferrer">' . esc_html($value) . '</a>';
        }
        if (strlen($value) > 120) {
            return '<code>' . esc_html($value) . '</code>';
        }
        return esc_html($value);
    }

    private function read_attribution_cookie(string $name): array {
        if (empty($_COOKIE[$name])) {
            return [];
        }
        $raw = sanitize_textarea_field(wp_unslash((string)$_COOKIE[$name]));
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $decoded = json_decode(rawurldecode($raw), true);
        }
        return is_array($decoded) ? $this->sanitize_attribution_context($decoded) : [];
    }

    private function get_request_attribution_context(array $first, array $last): array {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash((string)$_SERVER['HTTP_USER_AGENT'])), 0, 500) : '';
        $ip = $this->get_request_ip();
        $first_landing = isset($first['landing_page']) ? (string)$first['landing_page'] : '';
        $last_landing = isset($last['landing_page']) ? (string)$last['landing_page'] : '';
        $first_source = isset($first['utm_source']) ? (string)$first['utm_source'] : (isset($first['referrer']) ? (string)$first['referrer'] : '');
        $last_source = isset($last['utm_source']) ? (string)$last['utm_source'] : (isset($last['referrer']) ? (string)$last['referrer'] : '');
        $summary = $this->derive_touch_attribution_summary(!empty($last) ? $last : $first);

        return array_merge([
            'user_agent' => $ua,
            'device_type' => $this->detect_device_type($ua),
            'browser' => $this->detect_browser($ua),
            'os' => $this->detect_os($ua),
            'country' => $this->detect_country_from_headers(),
            'ip_hash' => $ip !== '' ? hash_hmac('sha256', $ip, wp_salt('auth')) : '',
            'conversion_path' => $this->build_conversion_path($first_landing, $first_source, $last_landing, $last_source),
        ], $summary);
    }

    private function derive_touch_attribution_summary(array $touch): array {
        $utm_source = isset($touch['utm_source']) ? trim((string)$touch['utm_source']) : '';
        $utm_medium = isset($touch['utm_medium']) ? trim((string)$touch['utm_medium']) : '';
        $referrer = isset($touch['referrer']) ? trim((string)$touch['referrer']) : '';
        $landing_page = isset($touch['landing_page']) ? trim((string)$touch['landing_page']) : '';
        $click_id = $this->first_non_empty($touch, ['gclid', 'gbraid', 'wbraid', 'fbclid']);

        $source = $utm_source;
        $medium = $utm_medium;
        $source_type = 'direct';

        if ($source === '') {
            if (!empty($touch['gclid']) || !empty($touch['gbraid']) || !empty($touch['wbraid'])) {
                $source = 'google';
                $source_type = 'paid_search';
            } elseif (!empty($touch['fbclid'])) {
                $source = 'facebook';
                $source_type = 'paid_social';
            } elseif ($referrer !== '') {
                $source = $this->get_host_from_url($referrer);
                $source_type = 'referral';
            } else {
                $source = 'direct';
            }
        }

        if ($medium === '') {
            if (!empty($touch['gclid']) || !empty($touch['gbraid']) || !empty($touch['wbraid'])) {
                $medium = 'cpc';
            } elseif (!empty($touch['fbclid'])) {
                $medium = 'paid_social';
            } elseif ($referrer !== '') {
                $medium = 'referral';
            } else {
                $medium = '(none)';
            }
        }

        if ($utm_source !== '' || $utm_medium !== '') {
            $source_type = $this->classify_source_type($source, $medium);
        }

        return [
            'source' => $source,
            'medium' => $medium,
            'campaign' => isset($touch['utm_campaign']) ? trim((string)$touch['utm_campaign']) : '',
            'content' => isset($touch['utm_content']) ? trim((string)$touch['utm_content']) : '',
            'term' => isset($touch['utm_term']) ? trim((string)$touch['utm_term']) : '',
            'source_type' => $source_type,
            'landing_page' => $landing_page,
            'referrer' => $referrer,
            'click_id' => $click_id,
        ];
    }

    private function first_non_empty(array $values, array $keys): string {
        foreach ($keys as $key) {
            if (!empty($values[$key])) {
                return (string)$values[$key];
            }
        }
        return '';
    }

    private function get_host_from_url(string $url): string {
        $host = wp_parse_url($url, PHP_URL_HOST);
        return is_string($host) && $host !== '' ? strtolower($host) : $url;
    }

    private function classify_source_type(string $source, string $medium): string {
        $medium = strtolower($medium);
        if (in_array($medium, ['cpc', 'ppc', 'paid', 'paid_search'], true)) {
            return 'paid_search';
        }
        if (in_array($medium, ['paid_social', 'social_paid'], true)) {
            return 'paid_social';
        }
        if (in_array($medium, ['organic', 'seo'], true)) {
            return 'organic';
        }
        if ($medium === 'email') {
            return 'email';
        }
        if ($medium === 'referral') {
            return 'referral';
        }
        return $source === 'direct' ? 'direct' : 'campaign';
    }

    private function get_request_ip(): string {
        $candidates = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_REAL_IP',
            'HTTP_X_FORWARDED_FOR',
            'REMOTE_ADDR',
        ];
        foreach ($candidates as $key) {
            if (empty($_SERVER[$key])) {
                continue;
            }
            $value = sanitize_text_field(wp_unslash((string)$_SERVER[$key]));
            $parts = explode(',', $value);
            $ip = trim((string)reset($parts));
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return '';
    }

    private function detect_country_from_headers(): string {
        foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_APPENGINE_COUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_X_COUNTRY_CODE'] as $key) {
            if (!empty($_SERVER[$key])) {
                $header = sanitize_text_field(wp_unslash((string)$_SERVER[$key]));
                $country = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $header), 0, 2));
                if ($country !== '') {
                    return $country;
                }
            }
        }
        return '';
    }

    private function sanitize_attribution_context(array $data): array {
        $out = [];
        foreach ($data as $key => $value) {
            $clean_key = sanitize_key((string)$key);
            if ($clean_key === '') {
                continue;
            }
            if (is_array($value)) {
                $out[$clean_key] = $this->sanitize_attribution_context($value);
                continue;
            }
            $value = is_scalar($value) ? (string)$value : '';
            if (in_array($clean_key, ['landing_page', 'page_url', 'referrer'], true)) {
                $out[$clean_key] = esc_url_raw($value);
            } else {
                $out[$clean_key] = sanitize_text_field($value);
            }
        }
        return $out;
    }

    private function detect_device_type(string $ua): string {
        if ($ua === '') {
            return '';
        }
        if (preg_match('/tablet|ipad|playbook|silk/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/mobile|iphone|ipod|android.*mobile|blackberry|iemobile|opera mini/i', $ua)) {
            return 'mobile';
        }
        return 'desktop';
    }

    private function detect_browser(string $ua): string {
        if ($ua === '') {
            return '';
        }
        $map = [
            'Edg' => 'Edge',
            'OPR' => 'Opera',
            'Chrome' => 'Chrome',
            'Firefox' => 'Firefox',
            'Safari' => 'Safari',
            'MSIE' => 'Internet Explorer',
            'Trident' => 'Internet Explorer',
        ];
        foreach ($map as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                if ($needle === 'Safari' && stripos($ua, 'Chrome') !== false) {
                    continue;
                }
                return $label;
            }
        }
        return 'Other';
    }

    private function detect_os(string $ua): string {
        if ($ua === '') {
            return '';
        }
        $map = [
            'Windows NT' => 'Windows',
            'Android' => 'Android',
            'iPhone' => 'iOS',
            'iPad' => 'iPadOS',
            'Mac OS X' => 'macOS',
            'Linux' => 'Linux',
        ];
        foreach ($map as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                return $label;
            }
        }
        return 'Other';
    }

    private function build_conversion_path(string $first_landing, string $first_source, string $last_landing, string $last_source): string {
        $first_label = $first_source !== '' ? $first_source : ($first_landing !== '' ? $first_landing : 'direct');
        $last_label = $last_source !== '' ? $last_source : ($last_landing !== '' ? $last_landing : 'direct');
        if ($first_label === $last_label) {
            return substr($first_label, 0, 500);
        }
        return substr($first_label . ' > ' . $last_label, 0, 500);
    }

    private function should_allow_purchase(\WC_Order $order): bool {
        if ((int)$this->settings->get('event_logic_enabled', 0) !== 1) return true;
        $rules = $this->get_event_logic_rules();
        if (empty($rules)) return true;

        $context = $this->get_context_for_order($order);

        foreach ($rules as $r) {
            if (!is_array($r)) continue;
            $if = isset($r['if']) && is_array($r['if']) ? $r['if'] : [];
            $then = isset($r['then']) && is_array($r['then']) ? $r['then'] : [];
            if (empty($then)) continue;

            if ($this->rule_matches($if, $context)) {
                if (array_key_exists('allow_purchase', $then)) {
                    return (bool)$then['allow_purchase'];
                }
            }
        }
        return true;
    }

    private function maybe_fire_logic_events(): void {
        // Placeholder for future no-code rule builder.
        // In v0.5 we keep rules focused on suppressing/allowing purchase.
    }

    private function maybe_fire_custom_events(array $context): void {
        if ((int)$this->settings->get('event_logic_enabled', 0) !== 1) return;

        $rules = $this->get_event_logic_rules();
        if (empty($rules)) return;

        foreach ($rules as $r) {
            if (!is_array($r)) continue;
            $if = isset($r['if']) && is_array($r['if']) ? $r['if'] : [];
            $then = isset($r['then']) && is_array($r['then']) ? $r['then'] : [];
            if (empty($then)) continue;

            if (!$this->rule_matches($if, $context)) continue;
            if (!empty($then['fire_event'])) {
                $event_name = trim((string)$then['fire_event']);
                if ($event_name !== '') {
                    $payload = [
                        'event' => $event_name,
                        'pbggl_context' => $context,
                    ];
                    $this->print_datalayer_push($payload);
                }
            }
        }
    }

    private function get_event_logic_rules(): array {
        $json = (string)$this->settings->get('event_logic_json', '');
        if (!$json) return [];
        $rules = json_decode($json, true);
        if (!is_array($rules)) {
            return [];
        }
        return $rules;
    }

    private function rule_matches(array $if, array $context): bool {
        $page_type = isset($context['page_type']) ? (string)$context['page_type'] : '';
        $page_slug = isset($context['page_slug']) ? (string)$context['page_slug'] : '';
        $brand = isset($context['brand']) ? (string)$context['brand'] : '';
        $product_id = isset($context['product_id']) ? (int)$context['product_id'] : 0;
        $cart_total = isset($context['cart_total']) ? (float)$context['cart_total'] : 0.0;
        $cats = isset($context['category_slugs']) && is_array($context['category_slugs']) ? $context['category_slugs'] : [];

        if (!empty($if['page_type']) && $if['page_type'] !== 'any') {
            if (strcasecmp((string)$if['page_type'], $page_type) !== 0) {
                return false;
            }
        }
        if (!empty($if['page_slug'])) {
            if (strcasecmp((string)$if['page_slug'], $page_slug) !== 0) {
                return false;
            }
        }
        if (!empty($if['category'])) {
            $needle = (string)$if['category'];
            if (empty($cats) || !in_array($needle, $cats, true)) {
                return false;
            }
        }
        if (!empty($if['brand'])) {
            if ($brand === '' || strcasecmp((string)$if['brand'], $brand) !== 0) {
                return false;
            }
        }
        if (!empty($if['brand_is'])) {
            if ($brand === '' || strcasecmp((string)$if['brand_is'], $brand) !== 0) {
                return false;
            }
        }
        if (!empty($if['brand_not'])) {
            if ($brand !== '' && strcasecmp((string)$if['brand_not'], $brand) === 0) {
                return false;
            }
        }
        if (!empty($if['product_id'])) {
            if ((int)$if['product_id'] !== $product_id) {
                return false;
            }
        }
        if (isset($if['cart_total_gt'])) {
            if ($cart_total <= (float)$if['cart_total_gt']) {
                return false;
            }
        }
        if (isset($if['cart_total_lt'])) {
            if ($cart_total >= (float)$if['cart_total_lt']) {
                return false;
            }
        }
        if (isset($if['cart_total_min'])) {
            if ($cart_total < (float)$if['cart_total_min']) {
                return false;
            }
        }
        if (isset($if['cart_total_max'])) {
            if ($cart_total > (float)$if['cart_total_max']) {
                return false;
            }
        }
        return true;
    }

    private function get_context_for_page(?\WC_Order $order = null): array {
        $context = [
            'page_type' => 'other',
            'page_slug' => '',
            'product_id' => 0,
            'category_slugs' => [],
            'brand' => '',
            'cart_total' => 0.0,
        ];

        if (function_exists('is_front_page') && is_front_page()) {
            $context['page_type'] = 'home';
        }
        if (function_exists('is_shop') && is_shop()) {
            $context['page_type'] = 'shop';
        }
        if (function_exists('is_search') && is_search()) {
            $context['page_type'] = 'search';
        }
        if (function_exists('is_cart') && is_cart()) {
            $context['page_type'] = 'cart';
        }
        if (function_exists('is_checkout') && is_checkout() && !is_order_received_page()) {
            $context['page_type'] = 'checkout';
        }
        if (function_exists('is_order_received_page') && is_order_received_page()) {
            $context['page_type'] = 'thankyou';
        }
        if (function_exists('is_product') && is_product()) {
            $context['page_type'] = 'product';
            global $product;
            if ($product instanceof \WC_Product) {
                $context['product_id'] = (int)$product->get_id();
                $context['page_slug'] = (string)$product->get_slug();
                $context['brand'] = $this->get_brand_for_product($context['product_id']);
                $context['category_slugs'] = $this->get_product_category_slugs($context['product_id']);
            }
        }
        if (function_exists('is_product_category') && is_product_category()) {
            $context['page_type'] = 'category';
            $obj = get_queried_object();
            if ($obj && !empty($obj->slug)) {
                $context['page_slug'] = (string)$obj->slug;
                $context['category_slugs'] = [(string)$obj->slug];
            }
        }
        if ($context['page_type'] === 'other') {
            if (is_page()) {
                $context['page_type'] = 'page';
                $context['page_slug'] = (string)get_post_field('post_name', get_queried_object_id());
            } elseif (is_single()) {
                $context['page_type'] = 'post';
                $context['page_slug'] = (string)get_post_field('post_name', get_queried_object_id());
            }
        }

        $context['cart_total'] = $this->get_cart_value();
        if ($context['cart_total'] <= 0.0 && $order instanceof \WC_Order) {
            $context['cart_total'] = (float)$order->get_total();
        }

        return $context;
    }

    private function get_context_for_order(\WC_Order $order): array {
        $context = $this->get_context_for_page($order);
        $context['page_type'] = 'thankyou';
        $context['cart_total'] = (float)$order->get_total();

        foreach ($order->get_items() as $it) {
            $pid = (int)$it->get_product_id();
            if ($pid) {
                $context['product_id'] = $pid;
                if ($context['brand'] === '') {
                    $context['brand'] = $this->get_brand_for_product($pid);
                }
                $cats = $this->get_product_category_slugs($pid);
                $context['category_slugs'] = array_values(array_unique(array_merge($context['category_slugs'], $cats)));
            }
        }

        return $context;
    }

    private function get_product_category_slugs(int $product_id): array {
        $terms = get_the_terms($product_id, 'product_cat');
        $slugs = [];
        if (is_array($terms)) {
            foreach ($terms as $t) {
                if (!empty($t->slug)) {
                    $slugs[] = (string)$t->slug;
                }
            }
        }
        return $slugs;
    }


    private function is_enabled(): bool {
        return (int)$this->settings->get('enabled', 1) === 1;
    }

    private function is_data_layer_output_enabled(): bool {
        if ((int)$this->settings->get('data_layer_enabled', 1) !== 1) {
            return false;
        }

        return $this->is_enabled() || (int)$this->settings->get('data_layer_without_gtm_enabled', 0) === 1;
    }

    private function is_wc_active(): bool {
        return class_exists('WooCommerce') && function_exists('WC');
    }
}
