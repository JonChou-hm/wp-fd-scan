<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity;

use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Integrity\Support\FileSystem;

/**
 * Çekirdek dosya taraması: harita ↔ yerel (A4 spec §5.4, §5.6).
 *
 * ## Üç sınıf, üç **gerçek** sayı
 *
 * `mismatched` (hash farklı), `missing` (dosya yok), `extra` (haritada yok, çekirdek
 * dizininde var). Her sınıfın listesi **kırpılır** (en fazla 500 öğe) ama sayacı
 * (`*_total`) **asla** kırpılmaz: liste **örnektir**, sayı kaynağı değildir. Kırpılan
 * listeden sayı üretmek "3 dosya kontrol edildi, 900 dosya farklı" gibi **imkânsız**
 * kayıtlar üretirdi ([`03`] §6.2, C-05).
 *
 * ## Örnekleme **deterministiktir**
 *
 * `sample_ratio < 1` ise dosyalar yol listesi sıralandıktan sonra
 * `hash('sha256', $path) % 1000 < ratio × 1000` ile seçilir: **rastgelelik yoktur**, aynı
 * ayarda aynı küme taranır. Rastgele seçim, aynı dosyanın bir turda "farklı" bir turda
 * "temiz" görünmesine yol açardı — bulgu tekrarı (kriter 7) da bozulurdu.
 *
 * ## Hash karşılaştırması
 *
 * WordPress haritası bir dosya için **birden çok** kabul edilmiş hash taşıyabilir (sürüm
 * yükseltmelerinde eski dosyalar). Bu yüzden karşılaştırma "hash **listede var mı"dır;
 * tek hash'e eşitlik aramak, meşru dosyaları ihlal gibi gösterirdi.
 */
final class CoreFileScanner
{
    /** Liste başına en fazla öğe ([`03`] §12, A-10) — sınır **tek** yerde tanımlıdır. */
    const MAX_ITEMS = Limits::ARRAY_ITEMS_MAX;

    /** Çekirdek dizinleri — `extra` yalnız **buralarda** aranır. */
    const CORE_DIRECTORIES = array('wp-admin', 'wp-includes');

    /** @var FileSystem */
    private $files;

    /** @var callable */
    private $clock;

    /**
     * @param FileSystem    $files
     * @param callable|null $clock
     */
    public function __construct(FileSystem $files, $clock = null)
    {
        $this->files = $files;
        $this->clock = $clock === null ? 'time' : $clock;
    }

    /**
     * @param array<string, mixed> $map          Göreli yol → kabul edilmiş hash(ler)
     * @param string               $root         WordPress kök dizini (mutlak)
     * @param string               $sampleRatio  Panel `config`inden, **string** (ör. "1.000")
     * @param int|null             $deadline     Zaman bütçesi (unix sn); `null` = sınırsız
     * @return array{
     *     files_total: int, files_checked: int,
     *     mismatched: list<string>, mismatched_total: int,
     *     missing: list<string>, missing_total: int,
     *     extra: list<string>, extra_total: int,
     *     mismatch_details: list<array{path: string, expected_hashes: list<string>, actual_hash: string|null, size_bytes: int|null}>,
     *     missing_details: list<array{path: string, expected_hashes: list<string>, actual_hash: null, size_bytes: null}>,
     *     extra_details: list<array{path: string, expected_hashes: list<string>, actual_hash: string|null, size_bytes: int|null}>,
     *     sampled: bool, sample_ratio: string, truncated: bool, duration_ms: int
     * }
     */
    public function scan(array $map, $root, $sampleRatio, $deadline = null)
    {
        $startedAt = (int) call_user_func($this->clock);
        $ratio = $this->ratio($sampleRatio);

        $paths = array_keys($map);
        sort($paths, SORT_STRING);

        $sampled = $ratio < 1.0;
        $selected = array();

        foreach ($paths as $path) {
            if (! $sampled || $this->selected($path, $ratio)) {
                $selected[] = $path;
            }
        }

        $mismatched = array();
        $mismatchedDetails = array();
        $missing = array();
        $missingDetails = array();
        $checked = 0;
        $truncated = false;

        foreach ($selected as $path) {
            // Zaman bütçesi dolduysa **kısmi** sonuç döner: bulgular kısmi kapsamla üretilir.
            if ($deadline !== null && (int) call_user_func($this->clock) >= $deadline) {
                $truncated = true;

                break;
            }

            $absolute = rtrim((string) $root, '/').'/'.$path;
            $checked++;

            if (! $this->files->exists($absolute)) {
                $missing[] = $path;
                $missingDetails[] = array(
                    'path' => $path,
                    'expected_hashes' => $this->expectedHashes($map[$path]),
                    'actual_hash' => null,
                    'size_bytes' => null,
                );

                continue;
            }

            $actual = $this->files->md5($absolute);

            if (! $this->matches($map[$path], $actual)) {
                $mismatched[] = $path;
                $mismatchedDetails[] = array(
                    'path' => $path,
                    'expected_hashes' => $this->expectedHashes($map[$path]),
                    'actual_hash' => $actual,
                    'size_bytes' => $this->files->size($absolute),
                );
            }
        }

        $extra = $this->extra($map, $root, $deadline);
        $extraDetails = array();

        foreach (array_slice($extra['paths'], 0, self::MAX_ITEMS) as $path) {
            $absolute = rtrim((string) $root, '/').'/'.$path;
            $extraDetails[] = array(
                'path' => $path,
                'expected_hashes' => array(),
                'actual_hash' => $this->files->md5($absolute),
                'size_bytes' => $this->files->size($absolute),
            );
        }

        if ($extra['truncated']) {
            $truncated = true;
        }

        return array(
            // `files_total` **tüm** haritadır: örnekleme kapsamı daraltır, gerçeği değiştirmez.
            'files_total' => count($paths),
            'files_checked' => $checked,
            'mismatched' => array_slice($mismatched, 0, self::MAX_ITEMS),
            'mismatched_total' => count($mismatched),
            'missing' => array_slice($missing, 0, self::MAX_ITEMS),
            'missing_total' => count($missing),
            'extra' => array_slice($extra['paths'], 0, self::MAX_ITEMS),
            'extra_total' => count($extra['paths']),
            /*
             * Hash + boyut (2026-11-14): içerik **gönderilmez** ([`04`] §8). Kullanıcı
             * bulgu detayında "beklenen md5 / mevcut md5 / boyut" görebilsin diye
             * yalnız bu üç alan taşınır; `wp-config.php` ve eklenti içerikleri yoktur.
             */
            'mismatch_details' => array_slice($mismatchedDetails, 0, self::MAX_ITEMS),
            'missing_details' => array_slice($missingDetails, 0, self::MAX_ITEMS),
            'extra_details' => array_slice($extraDetails, 0, self::MAX_ITEMS),
            'sampled' => $sampled,
            'sample_ratio' => number_format($ratio, 3, '.', ''),
            'truncated' => $truncated || count($mismatched) > self::MAX_ITEMS || count($missing) > self::MAX_ITEMS || count($extra['paths']) > self::MAX_ITEMS,
            'duration_ms' => max(0, (int) call_user_func($this->clock) - $startedAt) * 1000,
        );
    }

    /**
     * Haritada olmayan **çekirdek** dosyaları.
     *
     * Yalnız `wp-admin`, `wp-includes` ve **kök dizindeki dosyalar** taranır: `wp-content`
     * kullanıcıya aittir ve oradaki her dosyayı "beklenmeyen" saymak **yanlış ihlal**
     * üretirdi (T-17 ruhu).
     *
     * @param array<string, mixed> $map
     * @param string               $root
     * @param int|null             $deadline
     * @return array{paths: list<string>, truncated: bool}
     */
    private function extra(array $map, $root, $deadline)
    {
        $list = array();

        foreach ($this->files->filesIn($root) as $relative) {
            $list[] = SubjectKey::relative($relative, $root);
        }

        foreach (self::CORE_DIRECTORIES as $directory) {
            foreach ($this->files->filesUnder(rtrim((string) $root, '/').'/'.$directory) as $relative) {
                $list[] = SubjectKey::relative($relative, $root);
            }
        }

        sort($list, SORT_STRING);

        $extra = array();
        $truncated = false;

        foreach ($list as $path) {
            if ($deadline !== null && (int) call_user_func($this->clock) >= $deadline) {
                $truncated = true;

                break;
            }

            if ($path !== '' && ! array_key_exists($path, $map)) {
                $extra[] = $path;
            }
        }

        return array('paths' => $extra, 'truncated' => $truncated);
    }

    /**
     * @param mixed  $expected Haritanın o yol için verdiği hash(ler)
     * @param string|null $actual
     * @return bool
     */
    private function matches($expected, $actual)
    {
        if ($actual === null) {
            // Okunamayan dosya "eşleşti" sayılamaz: ölçülemeyen iyi değildir.
            return false;
        }

        $accepted = is_array($expected) ? $expected : array($expected);

        foreach ($accepted as $hash) {
            if (is_string($hash) && strcasecmp($hash, (string) $actual) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * WordPress haritasının kabul ettiği hash(ler); yalnız string ve boş olmayanlar.
     *
     * @param mixed $expected
     * @return list<string>
     */
    private function expectedHashes($expected)
    {
        $values = is_array($expected) ? $expected : array($expected);
        $hashes = array();

        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                $hashes[] = $value;
            }
        }

        return array_values(array_unique($hashes));
    }

    /**
     * `sample_ratio` **string** taşınır (C-06): float olsaydı `payload_hash` platforma göre
     * değişirdi. Burada string → oran çevrimi tek yerde yapılır.
     *
     * @param string $sampleRatio
     * @return float
     */
    private function ratio($sampleRatio)
    {
        $ratio = (float) str_replace(',', '.', (string) $sampleRatio);

        if ($ratio >= 1.0) {
            return 1.0;
        }

        return $ratio <= 0.0 ? 1.0 : $ratio;
    }

    /**
     * Deterministik seçim: aynı yol + aynı oran → **aynı** karar.
     *
     * @param string $path
     * @param float  $ratio
     * @return bool
     */
    private function selected($path, $ratio)
    {
        $bucket = hexdec(substr(hash('sha256', $path), 0, 8)) % 1000;

        return $bucket < (int) round($ratio * 1000);
    }
}
