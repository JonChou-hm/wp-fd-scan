<?php

namespace EAEE\Admin;

use EAEE\Services\EafaturaApi;

class DashboardAjax
{
    public static function getStats()
    {
        if (!current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Yetkisiz işlem', 'eafatura-e-arsiv-entegrasyon')]);
        }

        check_ajax_referer('eaee_settings_nonce', 'nonce');


        $period = isset($_POST['period']) ? sanitize_text_field((string)$_POST['period']) : '';
        $period = trim($period);

        $days = isset($_POST['days']) ? absint($_POST['days']) : 0;
        if ($days <= 0) $days = 30;
        if ($days > 365) $days = 365;

        $hasPeriod = false;
        $periodRange = '';
        if ($period !== '' && preg_match('/^(\d{4}-\d{2}-\d{2})_(\d{4}-\d{2}-\d{2})$/', $period, $m)) {
            $start = $m[1];
            $end   = $m[2];
            if (str_replace('-', '', $start) > str_replace('-', '', $end)) {
                [$start, $end] = [$end, $start];
            }
            $periodRange = $start . '_' . $end;
            $hasPeriod = true;
        }

        $suffix = $hasPeriod ? ('p_' . $periodRange) : ('d_' . $days);
        $cache_key = 'eaee_dash_stats_v2_' . get_current_blog_id() . '_' . $suffix;

        $force = isset($_POST['force']) ? (int) $_POST['force'] : 0;

        $cached = get_transient($cache_key);
        if ($force !== 1 && is_array($cached)) {
            wp_send_json_success($cached);
        }

        try {
            $payload = self::fetchFromEafaturaApi($hasPeriod ? $periodRange : null, $days);

            set_transient($cache_key, $payload, 120);
            self::indexCacheKey($cache_key);
            wp_send_json_success($payload);
        } catch (\Throwable $e) {
            wp_send_json_error([
                'message' => $e->getMessage() ?: __('İstatistik verisi alınamadı.', 'eafatura-e-arsiv-entegrasyon')
            ]);
        }
    }

    public static function refreshCodLive()
    {
        if (!current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Yetkisiz işlem', 'eafatura-e-arsiv-entegrasyon')]);
        }

        check_ajax_referer('eaee_settings_nonce', 'nonce');

        $company = isset($_POST['company']) ? sanitize_key((string) $_POST['company']) : '';
        if (!in_array($company, ['mng', 'aras', 'yurtici'], true)) {
            wp_send_json_error([
                'message' => __('Geçersiz kargo firması.', 'eafatura-e-arsiv-entegrasyon')
            ]);
        }
        $cooldown_key = 'eaee_cod_live_last_run_' . get_current_blog_id() . '_' . $company;
        $last_run = get_transient($cooldown_key);

        if ($last_run && (time() - (int) $last_run) < 86400) {
            wp_send_json_error([
                'message' => __('Bu kargo firması için canlı güncelleme günde yalnızca bir kez yapılabilir.', 'eafatura-e-arsiv-entegrasyon')
            ]);
        }


        $url = 'https://www.eafatura.com/cr-cod-process/' . rawurlencode($company) . '?live=1';
        $res = wp_remote_get($url, [
            'timeout'   => 60,
            'sslverify' => true,
            'headers'   => [
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($res)) {
            wp_send_json_error([
                'message' => $res->get_error_message() ?: __('Canlı güncelleme sırasında sunucuya ulaşılamadı.', 'eafatura-e-arsiv-entegrasyon')
            ]);
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = wp_remote_retrieve_body($res);
        $json = json_decode($body, true);

        if (!is_array($json)) {
            wp_send_json_error([
                'message' => __('Canlı güncelleme sunucusundan geçersiz yanıt alındı.', 'eafatura-e-arsiv-entegrasyon')
            ]);
        }

        if ($code >= 400 || empty($json['success'])) {
            $message = is_string($json['message'] ?? null)
                ? $json['message']
                : __('Canlı güncelleme tamamlanamadı.', 'eafatura-e-arsiv-entegrasyon');

            wp_send_json_error([
                'message' => $message,
                'remote'  => $json,
            ]);
        }

        self::clearDashboardCache();
        set_transient($cooldown_key, time(), 86400);

        wp_send_json_success([
            'message' => is_string($json['message'] ?? null)
                ? $json['message']
                : __('Canlı güncelleme tamamlandı.', 'eafatura-e-arsiv-entegrasyon'),
            'remote' => $json,
        ]);
    }

    /**
     * Backend’den dashboard stats çeker.
     * - period varsa: /dashboard-stats?period=YYYY-MM
     * - yoksa: /dashboard-stats?days=xx (eski)
     */
    private static function fetchFromEafaturaApi(?string $periodRange, int $days): array
    {
        if ($periodRange) {
            $res = EafaturaApi::getDashboardStatsByPeriod($periodRange);
        } else {
            $res = EafaturaApi::getDashboardStatsByDays($days);
        }
        if (is_wp_error($res)) {
            throw new \RuntimeException($res->get_error_message());
        }

        $body = is_array($res['json'] ?? null) ? $res['json'] : [];

        if (isset($body['success']) && $body['success'] === false) {
            $msg = (is_string($body['message'] ?? null) && $body['message'] !== '') ? $body['message'] : ($res['error'] ?? 'API hata');
            throw new \RuntimeException($msg);
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : null;
        if (!is_array($data)) {
            $msg = (is_string($body['message'] ?? null) && $body['message'] !== '')
                ? $body['message']
                : ($res['error'] ?? __('İstatistik verisi alınamadı.', 'eafatura-e-arsiv-entegrasyon'));
            throw new \RuntimeException($msg);
        }

        return self::normalizePayload($data);
    }


    private static function normalizePayload(array $data): array
    {
        $out = [];

        if (is_array($data['period'] ?? null)) {
            $out['period'] = $data['period'];
        } elseif (is_array($data['range'] ?? null)) {
            // geriye dönük tolerans
            $out['period'] = $data['range'];
        }

        $inv = is_array($data['invoice'] ?? null) ? $data['invoice'] : [];
        $out['invoice'] = [
            'cnt'       => (int)($inv['cnt'] ?? $inv['count'] ?? 0),
            'sum_base'  => (float)($inv['sum_base'] ?? $inv['base_total'] ?? 0),
            'sum_vat'   => (float)($inv['sum_vat'] ?? $inv['vat_total'] ?? 0),
            'sum_total' => (float)($inv['sum_total'] ?? $inv['grand_total'] ?? 0),
        ];
        $ship = is_array($data['shipping'] ?? null) ? $data['shipping'] : [];
        $cod  = is_array($ship['cod'] ?? null)
            ? $ship['cod']
            : (is_array($ship['commission'] ?? null)
                ? $ship['commission']
                : (is_array($ship['cod_commission'] ?? null) ? $ship['cod_commission'] : []));

        $out['shipping'] = [
            'enabled'   => (bool)($ship['enabled'] ?? false),
            'cnt'       => (int)($ship['cnt'] ?? $ship['count'] ?? $ship['ship_count'] ?? 0),
            'sum_vat'   => (float)($ship['sum_vat'] ?? $ship['vat_total'] ?? $ship['cost_tax_total'] ?? 0),
            'sum_total' => (float)($ship['sum_total'] ?? $ship['grand_total'] ?? $ship['cost_total'] ?? 0),
            'cod'       => [
                'cash_total'  => (float)($cod['cash_total'] ?? $cod['sum_cash'] ?? $cod['nakit'] ?? 0),
                'card_total'  => (float)($cod['card_total'] ?? $cod['sum_card'] ?? $cod['kart'] ?? 0),
                'grand_total' => (float)($cod['grand_total'] ?? $cod['sum_total'] ?? $cod['total'] ?? 0),
            ],
        ];

        return $out;
    }

    public static function clearDashboardCache(): void
    {
        $idx = get_option('eaee_dash_stats_index', []);
        if (!is_array($idx)) $idx = [];

        foreach ($idx as $k) {
            if (is_string($k) && (strpos($k, 'eaee_dash_stats_') === 0 || strpos($k, 'eaee_dash_stats_v2_') === 0)) {
                delete_transient($k);
            }
        }
        delete_option('eaee_dash_stats_index');

        $blogId = get_current_blog_id();
        $now = new \DateTime('first day of this month');

        for ($i = 0; $i < 12; $i++) {
            $y = $now->format('Y');
            $m = $now->format('m');
            $lastDay = $now->format('t');

            $periodRange = "{$y}-{$m}-01_{$y}-{$m}-{$lastDay}";
            $suffix = 'p_' . $periodRange;

            delete_transient('eaee_dash_stats_' . $blogId . '_' . $suffix);
            delete_transient('eaee_dash_stats_v2_' . $blogId . '_' . $suffix);

            $now->modify('-1 month');
        }

        foreach ([7, 14, 30, 60, 90, 365] as $days) {
            delete_transient('eaee_dash_stats_' . $blogId . '_d_' . $days);
            delete_transient('eaee_dash_stats_v2_' . $blogId . '_d_' . $days);
        }
    }

    private static function indexCacheKey(string $cacheKey): void
    {
        $idx = get_option('eaee_dash_stats_index', []);
        if (!is_array($idx)) $idx = [];

        if (!in_array($cacheKey, $idx, true)) {
            $idx[] = $cacheKey;
            update_option('eaee_dash_stats_index', $idx, false);
        }
    }
}
