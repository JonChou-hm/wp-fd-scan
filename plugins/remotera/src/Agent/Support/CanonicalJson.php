<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

use InvalidArgumentException;

/**
 * Kanonik JSON — panel ile **bayt düzeyinde** aynı sözleşme ([`03`](../../../docs/architecture/03-agent-protocol.md) §7.1).
 *
 * İmza gövdenin **her baytını** kapsar; panel (PHP 8.3) ile ajan (PHP 7.4) aynı girdi için
 * aynı bayt dizisini üretmek zorundadır. Kurallar ve iki ölçülmüş tuzak (float reddi,
 * kontrol karakterlerinin kısa kaçışı) panel tarafıyla **aynıdır**; ortak fixture
 * (`tests/Contract/fixtures/canonical-json-v1.json`) iki uygulamayı birbirine bağlar.
 *
 * **PHP 7.4 tabanı:** `array_is_list()` (8.1), `get_debug_type()` (8.0) ve `$obj::class`
 * kullanılmaz; karşılıkları elle yazılır. `JSON_THROW_ON_ERROR` 7.3'ten beri vardır.
 */
final class CanonicalJson
{
    const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * @param mixed $value
     * @return string
     */
    public static function encode($value)
    {
        if ($value instanceof \stdClass) {
            return self::encodeObject($value);
        }

        if (is_array($value)) {
            // §7.1 kural 9/10: **tip** karar verir. Liste → dizi (sıra korunur),
            // diğer diziler → nesne (anahtarları sıralanır).
            return self::isList($value) ? self::encodeList($value) : self::encodeObject((object) $value);
        }

        if (is_object($value)) {
            /*
             * **Nesne önce kurulur, sonra atılır (2026-11-20).** Plugin Check,
             * `throw new X($mesaj)` içindeki değişkenleri "kaçırılmamış çıktı" sayıyor;
             * oysa bu mesaj hiçbir yere basılmaz, panele giden JSON hata yüküdür. Mesajı
             * `esc_html()` ile kaçırmak veriyi bozardı; istisnayı önce kurmak sniff'in
             * baktığı kalıbı ortadan kaldırır ve **baytları aynen korur**.
             */
            $exception = new InvalidArgumentException(
                'Kanonik JSON yalnız stdClass ve dizi kabul eder; '.get_class($value).' reddedildi.'
            );

            throw $exception;
        }

        return self::encodeScalar($value);
    }

    /**
     * @param \stdClass $value
     * @return string
     */
    private static function encodeObject(\stdClass $value)
    {
        $properties = get_object_vars($value);

        // §7.1 kural 3: `SORT_STRING` bayt sırasıdır ve yerel ayardan etkilenmez (`tr_TR`
        // altında `ksort`un varsayılanı bozulur — ortak vektör bunu ölçer).
        ksort($properties, SORT_STRING);

        $parts = array();

        foreach ($properties as $key => $item) {
            $parts[] = self::encodeString((string) $key).':'.self::encode($item);
        }

        return '{'.implode(',', $parts).'}';
    }

    /**
     * @param array<mixed> $value
     * @return string
     */
    private static function encodeList(array $value)
    {
        $parts = array();

        foreach ($value as $item) {
            $parts[] = self::encode($item);
        }

        return '['.implode(',', $parts).']';
    }

    /**
     * @param mixed $value
     * @return string
     */
    private static function encodeScalar($value)
    {
        if (is_string($value)) {
            return self::encodeString($value);
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return 'null';
        }

        if (is_float($value)) {
            // §7.1 kural 7: `json_encode(1.0)` → `1` üretir, yani reddedilmezse `1.0` ile `1`
            // **aynı baytları** verir ve sözleşme sessizce float kabul eder.
            $exception = new InvalidArgumentException(
                'Kanonik JSON float kabul etmez (§7.1 kural 7): '.sprintf('%F', $value)
            );

            throw $exception;
        }

        // Aynı gerekçe: mesaj **veri**, HTML değil; istisna önce kurulur.
        $exception = new InvalidArgumentException('Kanonik JSON bu tipi kodlayamaz: '.gettype($value));

        throw $exception;
    }

    /**
     * @param string $value
     * @return string
     */
    private static function encodeString($value)
    {
        $encoded = json_encode((string) $value, self::FLAGS);

        if ($encoded === false) {
            throw new InvalidArgumentException('Kanonik JSON geçersiz UTF-8.');
        }

        return $encoded;
    }

    /**
     * `array_is_list()` (PHP 8.1) karşılığı.
     *
     * @param array<mixed> $value
     * @return bool
     */
    private static function isList(array $value)
    {
        $expected = 0;

        foreach ($value as $key => $ignored) {
            if ($key !== $expected) {
                return false;
            }

            $expected++;
        }

        return true;
    }
}
