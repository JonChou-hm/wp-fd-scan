<?php

namespace EAEE\Admin;

use EAEE\Logging\Logger;
use EAEE\Services\ProductTrends;

if (!defined('ABSPATH')) exit;

class ProductTrendsCard
{
    public const ACTION = 'eaee_trends_refresh';

    public static function render(): string
    {
        if (!ProductTrends::isEnabled()) {
            return '';
        }

        try {
            return self::build();
        } catch (\Throwable $e) {
            if (class_exists(Logger::class)) {
                Logger::log('error', 'Ürün trendi kartı çizilemedi: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]);
            }

            return '';
        }
    }

    public static function handleRefresh(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Bu işlem için yetkiniz yok.', 'eafatura-e-arsiv-entegrasyon'), '', ['response' => 403]);
        }

        check_admin_referer(self::ACTION);

        $ok = ProductTrends::isEnabled() && ProductTrends::refresh();

        wp_safe_redirect(add_query_arg('eaee_trends', $ok ? 'ok' : 'fail', admin_url('admin.php?page=eafatura')));
        exit;
    }

    private static function build(): string
    {
        $result = isset($_GET['eaee_trends']) ? sanitize_key(wp_unslash($_GET['eaee_trends'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- yalnızca bildirim metni
        $h = ProductTrends::highlights(5);

        $html  = '<div class="ea-card eaee-tr-card" id="eaee-product-trends">';
        $html .= '<div class="ea-card-header"><div class="ea-card-header-main">';
        $html .= '<h2>' . esc_html__('Ürün Trendleri', 'eafatura-e-arsiv-entegrasyon') . '</h2>';
        $html .= '<p>' . esc_html(self::subtitle($h)) . '</p>';
        $html .= '</div><div class="ea-card-header-actions">' . self::refreshForm() . '</div></div>';
        $html .= '<div class="ea-card-body">';

        if ($result === 'ok') {
            $html .= '<div class="eaee-tr-notice is-ok">' . esc_html__('Ürün trendi güncellendi.', 'eafatura-e-arsiv-entegrasyon') . '</div>';
        } elseif ($result === 'fail') {
            $html .= '<div class="eaee-tr-notice is-fail">' . esc_html__('Ürün trendi şu an güncellenemedi. Lisansınızı ve internet bağlantınızı kontrol edin; ayrıntı için Hata İzleme sayfasına bakın.', 'eafatura-e-arsiv-entegrasyon') . '</div>';
        }

        if ($h === null) {
            $html .= '<p class="eaee-tr-empty">' . esc_html__('Ürün trendi henüz hazır değil. Veri günde 2 kez otomatik güncellenir; hemen görmek için "Şimdi Güncelle"ye basın.', 'eafatura-e-arsiv-entegrasyon');
            if (get_transient(ProductTrends::BACKOFF)) {
                $html .= ' ' . esc_html__('Son deneme başarısız oldu, bir süre sonra otomatik olarak yeniden denenecek.', 'eafatura-e-arsiv-entegrasyon');
            }

            return $html . '</p></div></div>';
        }

        $risky = 0;
        foreach ($h['rising'] as $row) {
            if (isset($row['stock']) && in_array($row['stock']['level'], ['out', 'critical'], true)) {
                $risky++;
            }
        }
        if ($risky > 0) {
            /* translators: %d: stoğu azalan yükselen ürün sayısı */
            $html .= '<div class="eaee-tr-alert">⚠ ' . esc_html(sprintf(_n('Yükselen %d ürününüzün stoğu azalıyor veya tükendi.', 'Yükselen %d ürününüzün stoğu azalıyor veya tükendi.', $risky, 'eafatura-e-arsiv-entegrasyon'), $risky)) . '</div>';
        }

        $html .= '<div class="eaee-tr-columns">';
        $html .= self::column(__('Yükselenler', 'eafatura-e-arsiv-entegrasyon'), 'up', $h['rising'], __('Şu an belirgin şekilde yükselen ürün yok.', 'eafatura-e-arsiv-entegrasyon'));
        $html .= self::column(__('Düşenler', 'eafatura-e-arsiv-entegrasyon'), 'down', $h['falling'], __('Şu an belirgin şekilde düşen ürün yok.', 'eafatura-e-arsiv-entegrasyon'));
        $html .= '</div>';
        $html .= '<p class="eaee-tr-note">' . esc_html__('Yalnızca WooCommerce faturalarınızdan hesaplanır; yeterli satış verisi olan ürünler listelenir. Stok bilgisi, ürününüzde stok yönetimi açıksa gösterilir ve güncel satış hızıyla kaç gün yeteceği tahmin edilir.', 'eafatura-e-arsiv-entegrasyon') . '</p>';

        return $html . '</div></div>';
    }

    /** @param array<string,mixed>|null $h */
    private static function subtitle(?array $h): string
    {
        if ($h === null) {
            return __('Hangi ürünleriniz yükseliyor, hangileri düşüyor?', 'eafatura-e-arsiv-entegrasyon');
        }

        $period = $h['period'];
        $text = (!empty($period['current']) && !empty($period['previous'])) ? $period['current'] . ' ↔ ' . $period['previous'] : '';
        if (!empty($period['partial']) && (int) ($period['days'] ?? 0) > 0) {
            /* translators: %d: gün sayısı */
            $text .= ' ' . sprintf(__('(ayın ilk %d günü)', 'eafatura-e-arsiv-entegrasyon'), (int) $period['days']);
        }
        if (!empty($h['fetched_at'])) {
            /* translators: %s: geçen süre (ör. 3 saat) */
            $text .= ($text !== '' ? ' · ' : '') . sprintf(__('Güncellendi: %s önce', 'eafatura-e-arsiv-entegrasyon'), human_time_diff((int) $h['fetched_at'], time()));
        }

        return $text;
    }

    private static function refreshForm(): string
    {
        $html  = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        $html .= '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        $html .= wp_nonce_field(self::ACTION, '_wpnonce', true, false);
        $html .= '<button type="submit" class="ea-button is-secondary"><span class="dashicons dashicons-update"></span> ' . esc_html__('Şimdi Güncelle', 'eafatura-e-arsiv-entegrasyon') . '</button>';

        return $html . '</form>';
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    private static function column(string $title, string $direction, array $rows, string $empty): string
    {
        $html = '<div class="eaee-tr-col is-' . esc_attr($direction) . '"><h3>' . esc_html($title) . '</h3>';

        if ($rows === []) {
            return $html . '<p class="eaee-tr-empty">' . esc_html($empty) . '</p></div>';
        }

        $html .= '<ul class="eaee-tr-list">';
        foreach ($rows as $row) {
            $html .= self::row($row, $direction);
        }

        return $html . '</ul></div>';
    }

    /** @param array<string,mixed> $row */
    private static function row(array $row, string $direction): string
    {
        $name = $row['name'] !== '' ? $row['name'] : __('Ürün', 'eafatura-e-arsiv-entegrasyon');

        if ($row['trend'] === 'new') {
            $badge = '★ ' . __('Yeni', 'eafatura-e-arsiv-entegrasyon');
        } elseif ($row['trend'] === 'stopped') {
            $badge = '■ ' . __('Satış durdu', 'eafatura-e-arsiv-entegrasyon');
        } else {
            $badge = ($row['trend'] === 'up' ? '▲ ' : '▼ ') . '%' . ProductTrends::formatPercent(abs((float) $row['percent']));
        }

        $meta = [];
        if ($row['share'] > 0) {
            /* translators: %s: yüzde */
            $meta[] = sprintf(__('Ciro payı %s', 'eafatura-e-arsiv-entegrasyon'), '%' . number_format_i18n($row['share'], 1));
        }
        /* translators: 1: bu dönem cirosu, 2: önceki dönem cirosu */
        $meta[] = sprintf(__('%1$s ₺ (önceki: %2$s ₺)', 'eafatura-e-arsiv-entegrasyon'), number_format_i18n((float) $row['revenue'], 0), number_format_i18n((float) $row['previous'], 0));

        $html  = '<li class="eaee-tr-row">';
        $html .= '<div class="eaee-tr-main"><span class="eaee-tr-name">' . esc_html($name) . '</span>';
        $html .= '<span class="eaee-tr-meta">' . esc_html(implode(' · ', $meta)) . '</span></div>';
        $html .= '<div class="eaee-tr-side"><span class="eaee-tr-badge is-' . esc_attr($row['trend']) . '">' . esc_html($badge) . '</span>';

        if (isset($row['stock']) && is_array($row['stock'])) {
            $stock = $row['stock'];
            if ($direction !== 'up' && $stock['level'] !== 'out') {
                $stock['level'] = 'ok';
            }
            $html .= '<span class="eaee-tr-stock is-' . esc_attr($direction === 'up' ? $stock['level'] : ($stock['level'] === 'out' ? 'out' : 'info')) . '">' . esc_html(ProductTrends::stockText($stock)) . '</span>';
        }

        return $html . '</div></li>';
    }
}
