<?php

namespace EAEE\Services;

use EAEE\Logging\Logger;
use EAEE\Repository\Options;

if (!defined('ABSPATH')) exit;

class ProductTrends
{
    public const OPTION          = 'eaee_product_trends';
    public const OPTION_ENABLED  = 'eaee_product_trends_enabled';
    public const CRON_HOOK       = 'eaee_product_trends_refresh';
    public const CRON_HOOK_NOW   = 'eaee_product_trends_refresh_now';
    public const BACKOFF         = 'eaee_product_trends_backoff';

    public const STALE_AFTER = 12 * HOUR_IN_SECONDS;
    public const MAX_AGE = 3 * DAY_IN_SECONDS;
    public const BACKOFF_SECONDS = 30 * MINUTE_IN_SECONDS;

    private const SUPPORTED_KEY_VERSION = 2;
    private const FETCH_LIMIT           = 300;
    private const FETCH_DAYS            = 30;
    private const HARVEST_ORDERS        = 300;
    private const ORDER_CHIPS           = 2;
    private const CRITICAL_DAYS         = 7;
    private const LOW_DAYS              = 14;
    private const MAX_PRODUCTS          = 500;
    private const TRENDS                = ['up', 'down', 'stable', 'new', 'stopped'];
    private const BADGE_TRENDS          = ['up', 'down', 'new'];

    private static $loaded = false;

    public static function init(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'refresh']);
        add_action(self::CRON_HOOK_NOW, [self::class, 'refresh']);
        add_action('admin_init', [self::class, 'syncSchedule']);
        add_action('admin_post_eaee_trends_refresh', [\EAEE\Admin\ProductTrendsCard::class, 'handleRefresh']);
    }

    public static function isEnabled(): bool
    {
        return get_option(self::OPTION_ENABLED, 'yes') === 'yes' && Options::getLicenseId() !== '';
    }

    public static function syncSchedule(): void
    {
        try {
            $scheduled = wp_next_scheduled(self::CRON_HOOK);

            if (self::isEnabled()) {
                if (!$scheduled) {
                    wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'twicedaily', self::CRON_HOOK);
                }
            } elseif ($scheduled) {
                self::unschedule();
            }
        } catch (\Throwable $e) {
            self::logFailure('syncSchedule', $e);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_clear_scheduled_hook(self::CRON_HOOK_NOW);
    }

    public static function purge(): void
    {
        self::unschedule();
        delete_option(self::OPTION);
        delete_transient(self::BACKOFF);
        self::$loaded = false;
    }

    public static function onToggled(bool $enabled): void
    {
        if ($enabled) {
            self::syncSchedule();
            self::requestRefresh();
        } else {
            self::purge();
        }
    }

    public static function requestRefresh(): void
    {
        delete_transient(self::BACKOFF);

        if (!wp_next_scheduled(self::CRON_HOOK_NOW)) {
            wp_schedule_single_event(time() + 10, self::CRON_HOOK_NOW);
        }
    }

    public static function maybeRefresh(): void
    {
        try {
            if (!self::isEnabled() || get_transient(self::BACKOFF)) {
                return;
            }

            $data = get_option(self::OPTION);
            $fetched_at = is_array($data) ? (int) ($data['fetched_at'] ?? 0) : 0;
            if ($fetched_at > 0 && (time() - $fetched_at) < self::STALE_AFTER) {
                return;
            }

            if (!wp_next_scheduled(self::CRON_HOOK_NOW)) {
                wp_schedule_single_event(time() + 10, self::CRON_HOOK_NOW);
            }
        } catch (\Throwable $e) {
            self::logFailure('maybeRefresh', $e);
        }
    }

    public static function refresh(): bool
    {
        try {
            return self::doRefresh();
        } catch (\Throwable $e) {
            self::logFailure('refresh', $e);
            set_transient(self::BACKOFF, 1, self::BACKOFF_SECONDS);

            return false;
        }
    }

    private static function doRefresh(): bool
    {
        if (!self::isEnabled()) {
            return false;
        }

        $res = EafaturaApi::getProductTrends(self::FETCH_LIMIT, self::FETCH_DAYS);

        if (!is_array($res) || empty($res['ok'])) {
            return self::fail('Sunucu yanıtı alınamadı: ' . (is_array($res) ? (string) ($res['error'] ?? '') : ''));
        }

        $data = $res['json']['data'] ?? null;
        if (!is_array($data)) {
            return self::fail('Geçersiz yanıt (data yok).');
        }

        if ((int) ($data['key_version'] ?? 0) !== self::SUPPORTED_KEY_VERSION) {
            return self::fail('Desteklenmeyen ürün anahtarı sürümü: ' . (string) ($data['key_version'] ?? '?') . ' (eklentiyi güncelleyin).');
        }

        $payload = self::sanitizePayload($data);
        if ($payload === null) {
            return self::fail('Yanıt doğrulanamadı.');
        }

        try {
            $payload['ids'] = self::harvestProductIds($payload['products'], $payload['aliases']);
        } catch (\Throwable $e) {
            self::logFailure('harvestProductIds', $e);
            $payload['ids'] = [];
        }

        update_option(self::OPTION, $payload, false);
        delete_transient(self::BACKOFF);
        self::$loaded = false;

        return true;
    }

    private static function harvestProductIds(array $products, array $aliases): array
    {
        $ids = [];

        foreach ($aliases as $product_id => $key) {
            if (isset($products[$key])) {
                $ids[$key] = (int) $product_id;
            }
        }

        if (!function_exists('wc_get_orders')) {
            return $ids;
        }

        $orders = wc_get_orders(['limit' => self::HARVEST_ORDERS, 'orderby' => 'date', 'order' => 'DESC']);
        foreach ($orders as $order) {
            if (!is_object($order) || !method_exists($order, 'get_items')) {
                continue;
            }
            foreach ($order->get_items('line_item') as $item) {
                foreach (self::candidateKeys(['aliases' => $aliases], $item) as $key) {
                    if (isset($products[$key]) && !isset($ids[$key])) {
                        $ids[$key] = self::itemProductId($item);
                        break;
                    }
                }
            }
        }

        return array_filter($ids);
    }

    private static function itemProductId($item): int
    {
        $variation = method_exists($item, 'get_variation_id') ? (int) $item->get_variation_id() : 0;
        $product   = method_exists($item, 'get_product_id') ? (int) $item->get_product_id() : 0;

        return $variation > 0 ? $variation : $product;
    }

    private static function fail(string $message): bool
    {
        set_transient(self::BACKOFF, 1, self::BACKOFF_SECONDS);

        if (class_exists(Logger::class)) {
            Logger::log('error', 'Ürün trendi güncellenemedi: ' . $message);
        }

        return false;
    }

    private static function logFailure(string $where, \Throwable $e): void
    {
        try {
            if (class_exists(Logger::class)) {
                Logger::log('error', 'Ürün trendi hatası (' . $where . '): ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]);
            }
        } catch (\Throwable $ignored) {
        }
    }

    public static function sanitizePayload(array $data): ?array
    {
        if (!isset($data['products']) || !is_array($data['products'])) {
            return null;
        }

        $products = [];
        foreach (array_slice($data['products'], 0, self::MAX_PRODUCTS) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $key = self::cleanKey($row['key'] ?? '');
            $trend = (string) ($row['trend'] ?? '');
            if ($key === '' || !in_array($trend, self::TRENDS, true)) {
                continue;
            }

            $percent = $row['revenue_percent'] ?? null;
            $products[$key] = [
                'name'     => mb_substr(sanitize_text_field((string) ($row['name'] ?? '')), 0, 120),
                'trend'    => $trend,
                'percent'  => is_numeric($percent) ? round((float) $percent, 1) : null,
                'share'    => round(max(0.0, (float) ($row['revenue_share'] ?? 0)), 1),
                'revenue'  => round((float) ($row['revenue'] ?? 0), 2),
                'previous' => round((float) ($row['revenue_previous'] ?? 0), 2),
                'quantity' => round(max(0.0, (float) ($row['quantity'] ?? 0)), 3),
                'quantity_previous' => round(max(0.0, (float) ($row['quantity_previous'] ?? 0)), 3),
                'enough'   => !empty($row['enough_data']),
            ];
        }

        $aliases = [];
        if (isset($data['aliases']) && is_array($data['aliases'])) {
            foreach (array_slice($data['aliases'], 0, self::MAX_PRODUCTS, true) as $product_id => $key) {
                $key = self::cleanKey($key);
                if ($key !== '' && ctype_digit((string) $product_id)) {
                    $aliases[(string) $product_id] = $key;
                }
            }
        }

        $period = is_array($data['period'] ?? null) ? $data['period'] : [];
        $current = is_array($period['current'] ?? null) ? $period['current'] : [];
        $previous = is_array($period['previous'] ?? null) ? $period['previous'] : [];
        $days = isset($period['days']) ? (int) $period['days'] : 0;
        if ($days <= 0 && !empty($current['start']) && !empty($current['end'])) {
            $days = (int) round((strtotime((string) $current['end']) - strtotime((string) $current['start'])) / DAY_IN_SECONDS);
        }

        return [
            'fetched_at' => time(),
            'period'     => [
                'current'  => sanitize_text_field((string) ($current['label'] ?? '')),
                'previous' => sanitize_text_field((string) ($previous['label'] ?? '')),
                'partial'  => !empty($period['is_partial']),
                'days'     => max(0, min(92, $days)),
                'window'   => (($period['window'] ?? '') === 'rolling') ? 'rolling' : 'month',
            ],
            'products'   => $products,
            'aliases'    => $aliases,
        ];
    }

    private static function cleanKey($key): string
    {
        $key = is_scalar($key) ? (string) $key : '';

        return preg_match('/^[a-z0-9]{1,190}$/', $key) ? $key : '';
    }

    public static function get(): ?array
    {
        if (self::$loaded === false) {
            $data = get_option(self::OPTION);
            self::$loaded = (
                is_array($data)
                && isset($data['products'], $data['fetched_at'])
                && is_array($data['products'])
                && (time() - (int) $data['fetched_at']) <= self::MAX_AGE
            ) ? $data : null;
        }

        return self::$loaded;
    }

    public static function normalizeKey(string $name): string
    {
        $s = strtr($name, [
            'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
            'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
        ]);
        $s = mb_strtolower($s, 'UTF-8');
        $s = (string) preg_replace('/[^a-z0-9]+/', ' ', $s);
        $s = mb_substr(trim((string) preg_replace('/\s+/', ' ', $s)), 0, 190, 'UTF-8');

        return (string) preg_replace('/[^a-z0-9]+/', '', $s);
    }

    private static function candidateKeys(array $data, $item): array
    {
        $keys = [];

        $product_id = method_exists($item, 'get_product_id') ? (int) $item->get_product_id() : 0;
        if ($product_id > 0 && isset($data['aliases'][(string) $product_id])) {
            $keys[] = $data['aliases'][(string) $product_id];
        }

        $name = method_exists($item, 'get_name') ? (string) $item->get_name() : '';
        if ($name !== '') {
            $keys[] = self::normalizeKey($name);
            if (stripos($name, 'span') !== false) {
                $keys[] = self::normalizeKey(str_ireplace('span', '', $name));
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    public static function entriesForOrder($order): array
    {
        $data = self::get();
        if ($data === null || !is_object($order) || !method_exists($order, 'get_items')) {
            return [];
        }

        $found = [];
        foreach ($order->get_items('line_item') as $item) {
            foreach (self::candidateKeys($data, $item) as $key) {
                if (!isset($data['products'][$key])) {
                    continue;
                }

                $entry = $data['products'][$key];
                if ($entry['enough'] && in_array($entry['trend'], self::BADGE_TRENDS, true) && !isset($found[$key])) {
                    $found[$key] = $entry + ['key' => $key, 'product_id' => self::itemProductId($item)];
                }
                break;
            }
        }

        uasort($found, static function (array $a, array $b): int {
            return (abs($b['revenue'] - $b['previous']) <=> abs($a['revenue'] - $a['previous'])) ?: strcmp($a['key'], $b['key']);
        });

        return array_values($found);
    }

    public static function stockInfo(int $product_id, array $entry, int $days): ?array
    {
        if ($product_id <= 0 || !function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($product_id);
        if (!is_object($product)) {
            return null;
        }

        $qty = method_exists($product, 'get_stock_quantity') ? $product->get_stock_quantity() : null;
        $managed = method_exists($product, 'managing_stock') ? (bool) $product->managing_stock() : false;

        if (!$managed || $qty === null) {
            $in_stock = method_exists($product, 'is_in_stock') ? (bool) $product->is_in_stock() : true;

            return $in_stock ? null : ['qty' => 0.0, 'days_left' => null, 'level' => 'out'];
        }

        $qty = (float) $qty;
        if ($qty <= 0) {
            return ['qty' => 0.0, 'days_left' => null, 'level' => 'out'];
        }

        $daily = ($days > 0) ? ((float) ($entry['quantity'] ?? 0)) / $days : 0.0;
        $days_left = $daily > 0 ? (int) floor($qty / $daily) : null;
        $low_amount = method_exists($product, 'get_low_stock_amount') ? (float) $product->get_low_stock_amount() : 0.0;

        if (($days_left !== null && $days_left <= self::CRITICAL_DAYS) || ($low_amount > 0 && $qty <= $low_amount)) {
            $level = 'critical';
        } elseif ($days_left !== null && $days_left <= self::LOW_DAYS) {
            $level = 'low';
        } else {
            $level = 'ok';
        }

        return ['qty' => $qty, 'days_left' => $days_left, 'level' => $level];
    }

    public static function highlights(int $limit = 5): ?array
    {
        $data = self::get();
        if ($data === null) {
            return null;
        }

        $days = (int) ($data['period']['days'] ?? 0);
        $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];
        $rising = [];
        $falling = [];

        foreach ($data['products'] as $key => $entry) {
            if (!$entry['enough']) {
                continue;
            }

            $entry += ['key' => (string) $key, 'delta' => round($entry['revenue'] - $entry['previous'], 2), 'product_id' => (int) ($ids[$key] ?? 0)];
            if ($entry['trend'] === 'up' || $entry['trend'] === 'new') {
                $rising[] = $entry;
            } elseif ($entry['trend'] === 'down' || $entry['trend'] === 'stopped') {
                $falling[] = $entry;
            }
        }

        usort($rising, static fn(array $a, array $b): int => ($b['delta'] <=> $a['delta']) ?: strcmp($a['key'], $b['key']));
        usort($falling, static fn(array $a, array $b): int => ($a['delta'] <=> $b['delta']) ?: strcmp($a['key'], $b['key']));

        $limit = max(1, $limit);
        $attach = static function (array $rows) use ($days): array {
            foreach ($rows as &$row) {
                $row['stock'] = $row['product_id'] > 0 ? self::stockInfo($row['product_id'], $row, $days) : null;
            }

            return $rows;
        };

        return [
            'rising'     => $attach(array_slice($rising, 0, $limit)),
            'falling'    => $attach(array_slice($falling, 0, $limit)),
            'period'     => $data['period'],
            'fetched_at' => (int) $data['fetched_at'],
            'total'      => count($data['products']),
        ];
    }

    public static function renderBadge($order): string
    {
        try {
            return self::buildBadge($order);
        } catch (\Throwable $e) {
            self::logFailure('renderBadge', $e);

            return self::emptyCell();
        }
    }

    private static function emptyCell(): string
    {
        return '<span class="eaee-trend-none" aria-hidden="true">—</span>';
    }

    private static function buildBadge($order): string
    {
        $entries = self::entriesForOrder($order);
        if ($entries === []) {
            return self::emptyCell();
        }

        $period = self::get()['period'] ?? [];
        $days = (int) ($period['days'] ?? 0);
        $html = '<span class="eaee-trends">';

        foreach (array_slice($entries, 0, self::ORDER_CHIPS) as $entry) {
            $stock = in_array($entry['trend'], ['up', 'new'], true) ? self::stockInfo((int) $entry['product_id'], $entry, $days) : null;
            $html .= self::chip($entry, $period, $stock);
        }

        $rest = count($entries) - self::ORDER_CHIPS;
        if ($rest > 0) {
            /* translators: %d: gösterilmeyen diğer trendli ürün sayısı */
            $html .= '<span class="eaee-trend-more" title="' . esc_attr(sprintf(__('Bu siparişte yükselişte/düşüşte olan %d ürün daha var.', 'eafatura-e-arsiv-entegrasyon'), $rest)) . '">+' . (int) $rest . '</span>';
        }

        return $html . '</span>';
    }

    private static function chip(array $entry, array $period, ?array $stock): string
    {
        $name = $entry['name'] !== '' ? $entry['name'] : __('Ürün', 'eafatura-e-arsiv-entegrasyon');

        $main = $entry['trend'] === 'new'
            ? '★ ' . __('Yeni', 'eafatura-e-arsiv-entegrasyon')
            : ($entry['trend'] === 'up' ? '▲ ' : '▼ ') . '%' . self::formatPercent(abs((float) $entry['percent']));

        $short = mb_strlen($name, 'UTF-8') > 22 ? mb_substr($name, 0, 21, 'UTF-8') . '…' : $name;

        $html  = '<span class="eaee-trend is-' . esc_attr($entry['trend']) . '" title="' . esc_attr(self::tooltip($entry, $name, $period, $stock)) . '">';
        $html .= '<span class="eaee-trend-main">' . esc_html($main) . '</span>';
        $html .= '<span class="eaee-trend-name">' . esc_html($short) . '</span>';

        if ($stock !== null && in_array($stock['level'], ['out', 'critical', 'low'], true)) {
            $html .= '<span class="eaee-trend-stock is-' . esc_attr($stock['level']) . '">' . esc_html(self::stockText($stock)) . '</span>';
        }

        return $html . '</span>';
    }

    public static function stockText(array $stock): string
    {
        if ($stock['level'] === 'out') {
            return '⚠ ' . __('Stokta yok', 'eafatura-e-arsiv-entegrasyon');
        }

        $qty = floor($stock['qty']) == $stock['qty'] ? (string) (int) $stock['qty'] : number_format_i18n($stock['qty'], 1);
        /* translators: %s: stok adedi */
        $text = sprintf(__('Stok %s', 'eafatura-e-arsiv-entegrasyon'), $qty);
        if ($stock['days_left'] !== null) {
            /* translators: %d: gün sayısı */
            $text .= ' · ' . sprintf(__('~%d gün yeter', 'eafatura-e-arsiv-entegrasyon'), $stock['days_left']);
        }

        return ($stock['level'] === 'critical' ? '⚠ ' : '') . $text;
    }

    /**
     * @param array<string,mixed>      $entry
     * @param array<string,mixed>      $period
     * @param array<string,mixed>|null $stock
     */
    private static function tooltip(array $entry, string $name, array $period, ?array $stock): string
    {
        $range = (!empty($period['current']) && !empty($period['previous'])) ? ' (' . $period['current'] . ' ↔ ' . $period['previous'] . ')' : '';
        $text = [];

        if ($entry['trend'] === 'new') {
            /* translators: %s: ürün adı */
            $text[] = sprintf(__('%s: önceki dönemde satışı yoktu, bu dönem satılmaya başladı.', 'eafatura-e-arsiv-entegrasyon'), $name) . $range;
        } elseif ($entry['trend'] === 'up') {
            /* translators: 1: ürün adı, 2: yüzde */
            $text[] = sprintf(__('%1$s: önceki döneme göre ciro %2$s arttı.', 'eafatura-e-arsiv-entegrasyon'), $name, '%' . self::formatPercent(abs((float) $entry['percent']))) . $range;
        } else {
            /* translators: 1: ürün adı, 2: yüzde */
            $text[] = sprintf(__('%1$s: önceki döneme göre ciro %2$s azaldı.', 'eafatura-e-arsiv-entegrasyon'), $name, '%' . self::formatPercent(abs((float) $entry['percent']))) . $range;
        }

        if (!empty($period['partial']) && (int) ($period['days'] ?? 0) > 0) {
            /* translators: %d: gün sayısı */
            $text[] = sprintf(__('Karşılaştırma ayın ilk %d günüyle yapıldı.', 'eafatura-e-arsiv-entegrasyon'), (int) $period['days']);
        }

        if ($entry['share'] > 0) {
            /* translators: %s: yüzde */
            $text[] = sprintf(__('Bu ürünün WooCommerce faturalarındaki ciro payı: %s.', 'eafatura-e-arsiv-entegrasyon'), '%' . number_format_i18n($entry['share'], 1));
        }

        if (current_user_can('manage_options')) {
            /* translators: 1: bu dönem cirosu, 2: önceki dönem cirosu */
            $text[] = sprintf(
                __('Ciro: %1$s ₺ (önceki dönem: %2$s ₺).', 'eafatura-e-arsiv-entegrasyon'),
                number_format_i18n((float) $entry['revenue'], 2),
                number_format_i18n((float) $entry['previous'], 2)
            );
        }

        if ($stock !== null) {
            $text[] = self::stockText($stock) . '.';
        }

        return implode("\n", $text);
    }

    public static function formatPercent(float $value): string
    {
        if ($value >= 1000) {
            return '1.000+';
        }

        return number_format_i18n($value, $value >= 10 ? 0 : 1);
    }
}
