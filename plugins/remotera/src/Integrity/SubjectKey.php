<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity;

/**
 * Bütünlük bulgusunun **dosya anahtarı** — ajan tarafı (spec §3.4 C-04).
 *
 * ## Ajan **normalize eder**, kısaltmaz
 *
 * Gönderilen liste yolları **göreli** olmalıdır: mutlak yol sunucunun dizin yapısını
 * (kullanıcı adı, kurulum yolu) sızdırır ve iki farklı kurulumda aynı dosya iki farklı
 * anahtar olur. Ajan bu yüzden kök dizini kırpar, `\` → `/` çevirir ve baştaki `./`/`/`
 * işaretlerini temizler.
 *
 * **190 karakter kısaltması burada YAPILMAZ:** `subject_slug` sınırı
 * `security_findings` kolonunun sınırıdır ve kısaltma kuralı (`~` + `sha1` eki) panelde
 * **tek** yerde yaşar (`App\Domains\Security\Support\IntegritySubjectKey`). Aynı kuralı
 * iki tarafta yazmak, bir gün ayrıştığında **aynı dosyanın iki farklı bulgu** olmasına yol
 * açardı.
 */
final class SubjectKey
{
    /**
     * Mutlak yolu köke göre **göreli** ve normalleştirilmiş hâle getirir.
     *
     * @param string $absolutePath
     * @param string $root
     * @return string
     */
    public static function relative($absolutePath, $root)
    {
        $path = str_replace('\\', '/', (string) $absolutePath);
        $root = rtrim(str_replace('\\', '/', (string) $root), '/');

        if ($root !== '' && strpos($path, $root.'/') === 0) {
            $path = substr($path, strlen($root) + 1);
        }

        while (strpos($path, './') === 0) {
            $path = substr($path, 2);
        }

        return ltrim($path, '/');
    }
}
