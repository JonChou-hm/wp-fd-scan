<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity\Support;

/**
 * Çekirdek dosya sistemi erişimi (A4 spec §5.4).
 *
 * Arayüz iki işi ayırır: **hash** (dosya içeriği) ve **listeleme** (beklenmeyen dosyalar).
 * Testler gerçek disk olmadan senaryo kurabilsin diye enjekte edilir; üretimde
 * `md5_file` ve `RecursiveDirectoryIterator` kullanılır.
 */
interface FileSystem
{
    /**
     * @param string $absolutePath
     * @return bool
     */
    public function exists($absolutePath);

    /**
     * Dosyanın MD5'i (WordPress checksum biçimi). Okunamazsa `null`.
     *
     * @param string $absolutePath
     * @return string|null
     */
    public function md5($absolutePath);

    /**
     * Dosya boyutu (bayt). Okunamazsa `null` — `0` "boş dosya"dır, "bilinmiyor" değil.
     *
     * @param string $absolutePath
     * @return int|null
     */
    public function size($absolutePath);

    /**
     * Dizin altındaki **dosyaların** göreli yolları (dizinler değil), sıralı.
     *
     * @param string $absoluteDirectory
     * @return list<string>
     */
    public function filesUnder($absoluteDirectory);

    /**
     * Kök dizindeki **dosyalar** (alt dizinler değil), sıralı.
     *
     * @param string $absoluteDirectory
     * @return list<string>
     */
    public function filesIn($absoluteDirectory);
}
