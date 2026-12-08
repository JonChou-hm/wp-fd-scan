<?php
declare(strict_types=1);

namespace Remotera\Agent\Agent\Support;

/**
 * Ajan tarafındaki **sayısal sınırlar** ([`03`](../../../docs/architecture/03-agent-protocol.md) §12).
 *
 * **Neden ayrı sınıf:** bu sayılar protokolün parçasıdır (kırpma sınırları, tarama bütçesi).
 * Toplayıcıların içine serpiştirilselerdi, biri değişip diğerleri eskir ve "kırpıldı"
 * bilgisi (`scan_truncated`) sınırın gerçek değeriyle uyuşmazdı.
 *
 * **Neden panelin `config/remotera.php`ı değil:** ajan ayrı bir üründür ve sahada binlerce
 * kurulumda çalışır; panel onun tarama bütçesini yönetemez. Panelin sınırı **kendi**
 * tarafındadır ([`05`](../../../docs/architecture/05-conventions.md) §2).
 */
final class Limits
{
    /** `php_disabled_functions` listesi bu sayıda kırpılır (§12). */
    const DISABLED_FUNCTIONS_MAX = 50;

    /** Genel dizi kırpma sınırı (§12: dizi başına en fazla 500 öğe). */
    const ARRAY_ITEMS_MAX = 500;

    /**
     * Dosya sistemi taraması için **duvar saati** bütçesi (saniye).
     *
     * Bütçe aşılırsa tarama **durdurulur** ve `scan_truncated = true` yazılır. Sessiz
     * kırpma yasaktır: yarısı taranmış bir boyut, gerçek boyuttan küçük görünür ve
     * kullanıcı diskinin dolduğunu **fark etmez**.
     */
    const FILESYSTEM_SCAN_BUDGET_SECONDS = 10;

    /**
     * Bir cron olayı "gecikmiş" sayılmadan önce tanınan **ek süre** (saniye).
     *
     * WordPress cronu **istek geldikçe** tetiklenir: olayın saatinden birkaç saniye sonra
     * çalışması normaldir ve gecikme sayılmamalıdır. Değer, panelin kendi bayatlama
     * eşiğiyle (`scheduler_stalled_minutes = 5`) aynıdır — iki taraf aynı olaya aynı
     * sözcüğü kullanır.
     */
    const CRON_OVERDUE_GRACE_SECONDS = 300;

    /** Outbox kapasitesi ([`03`] §9.1): taşmada **en eski** düşer. */
    const OUTBOX_CAPACITY = 20;

    /** Boşaltma bütçesi (saniye): PHP `max_execution_time` aşılmamalı ([`03`] §9.1). */
    const DRAIN_BUDGET_SECONDS = 20;

    /** İki istek arasındaki en küçük boşluk (ms) — hız sınırını kazara aşmamak için. */
    const MIN_REQUEST_GAP_MS = 250;

    /**
     * Kalp atışı aralığı (saniye) — **panelin sözleşmesi**.
     *
     * `config/remotera.php`: `heartbeat.default_interval = 300`, `stale_after = 600`.
     * Ajanın cron tekrarlaması bu aralıktan uzun olursa nabız iki tur arasında kesilir ve
     * panel siteyi `stale` gösterir; `stale_after`ın **yarısından** büyük bir aralık,
     * gecikmiş tek bir turu doğrudan bayatlığa çevirir.
     */
    const HEARTBEAT_INTERVAL_SECONDS = 300;

    /**
     * Komut çekme turunun cron aralığı (saniye) — kalp atışıyla **aynı** takvim.
     *
     * Komut TTL'i **900 sn**dir ([`03`] §8.3) ve panel komutları **yalnız heartbeat
     * yanıtında** teslim eder (§3.2). Çekme turu 900 sn'den uzun olursa trafiği az bir
     * sitede komut, ajana ulaşmadan `expired` olur. 300 sn, TTL boyunca **üç** teslim
     * şansı bırakır (§8.3: "Heartbeat 300 sn olduğundan 3 tur şans tanır") ve panelin
     * kalp atışı beklentisiyle aynı sayıdır.
     */
    const COMMAND_POLL_INTERVAL_SECONDS = self::HEARTBEAT_INTERVAL_SECONDS;

    /** Üstel geri çekilmenin tabanı (saniye) ve tavanı ([`03`] §9.2). */
    const RETRY_BASE_SECONDS = 60;
    const RETRY_MAX_SECONDS = 3600;

    /** Jitter yüzdesi: aynı anda düşen binlerce ajan panele aynı saniyede yüklenmesin. */
    const RETRY_JITTER_PERCENT = 20;

    /** Bu denemeden sonra ajan **stalled** işaretlenir ([`03`] §9.2). */
    const RETRY_MAX_ATTEMPTS = 12;

    /** `413` sonrası blok bölme denemesi üst sınırı ([`03`] §13.3). */
    const MAX_SPLIT_ATTEMPTS = 3;

    /** Cron loopback isteğinin zaman aşımı (saniye). */
    const LOOPBACK_TIMEOUT_SECONDS = 5;

    /**
     * WordPress çekirdek drop-in dosyaları — `dropins` alanı bu adlardan **var olanları** listeler.
     *
     * @return list<string>
     */
    public static function dropinFiles()
    {
        return array(
            'advanced-cache.php',
            'object-cache.php',
            'db.php',
            'maintenance.php',
            'sunrise.php',
        );
    }
}
