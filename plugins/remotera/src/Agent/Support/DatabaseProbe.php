<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * Veritabanı **şema istatistikleri** probu ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.2 `database` bloğu).
 *
 * **Gizlilik sınırı:** ajan veritabanından **satır verisi okumaz** ([`04`] §8). Bu arayüz
 * bunu yapısal olarak imkânsız kılar: metotların **hepsi** sayı ya da tablo adı döner —
 * satır, kullanıcı, e-posta veya içerik döndüren bir metot **yoktur**.
 *
 * Sorguların kendisi `WpDatabaseProbe::queries()` içinde **beyaz listededir** ve
 * `DatabaseCollectorTest` bu listeyi denetler (`SELECT *` yasak, izinli kümeler dışına
 * çıkılamaz). Sayıları toplamak için `$wpdb` üzerinden toplayıcıya SQL yazdırmak yerine
 * probun kullanılması, bu denetimi ölçülebilir kılar.
 */
interface DatabaseProbe
{
    /**
     * @return string Sunucu imzası (ör. `MySQL 8.0.36` / `MariaDB 10.11`)
     */
    public function server();

    /**
     * @return string Sürüm numarası
     */
    public function version();

    /**
     * @return int|null Bayt cinsinden toplam veritabanı boyutu
     */
    public function sizeBytes();

    /**
     * @return int|null Tablo sayısı
     */
    public function tableCount();

    /**
     * @return int|null `autoload` seçeneğinin bayt cinsinden boyutu
     */
    public function autoloadBytes();

    /**
     * @return int|null `autoload` seçenek sayısı
     */
    public function autoloadCount();

    /**
     * @return int|null Toplam revizyon satırı sayısı
     */
    public function revisionsCount();

    /**
     * @return int|null Süresi geçmiş transient sayısı
     */
    public function expiredTransientsCount();

    /**
     * @return array{name: string, bytes: int}|null En büyük tablo
     */
    public function largestTable();
}
