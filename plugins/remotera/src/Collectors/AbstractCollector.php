<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\Support\BlockEnvelope;

/**
 * Toplayıcıların ortak iskeleti: **düz alan haritası → zarf**.
 *
 * Toplayıcı yalnız "hangi alanı ürettim, hangisini üretemedim" der; zarfı (status,
 * missing, payload) bu sınıf kurar. Böylece `missing[]` kuralı **tek** yerde durur ve
 * alanı üretemeyen bir toplayıcı yanlışlıkla "ok" diyemez.
 *
 * **Sözleşme:** anahtarlar noktalı yol (`active_theme.slug`), değer `null` ise alan
 * **eksiktir**. `null` olmayan değerler iç içe nesneye dönüştürülür; `null`lar payload'a
 * **hiç konmaz**, yalnız `missing[]`e yazılır.
 */
abstract class AbstractCollector implements CollectorInterface
{
    /**
     * "Üretilmiş `null`" işareti ([`03`] §6.2).
     *
     * Bazı alanların **meşru** değeri `null`dur: `is_child = false` olan bir temanın
     * `parent_slug`ı, ya da hiç zamanlanmış olayı olmayan bir sitenin `next_due_at`i.
     * Bunları "eksik" saymak, **her** normal WordPress sitesini kalıcı olarak
     * `incomplete` yapardı — yani "eksik veri" uyarısı anlamını yitirirdi.
     *
     * Bu yüzden toplayıcı `producedNull()` ile "bu alanı ölçtüm, değeri yok" der;
     * `null` yazmak ise "ölçemedim" demektir ve `missing[]`e girer.
     *
     * @var object|null
     */
    private static $producedNull;

    /**
     * @return object
     */
    protected function producedNull()
    {
        if (self::$producedNull === null) {
            self::$producedNull = new \stdClass();
        }

        return self::$producedNull;
    }

    /**
     * @return int
     */
    public function version()
    {
        return 1;
    }

    /**
     * Düz alan haritasından zarf üretir.
     *
     * @param array<string, mixed> $fields  Noktalı yol → değer (`null` = üretilemedi)
     * @param bool                 $scanTruncated
     * @param int|null             $collectedAt
     * @return array<string, mixed>
     */
    protected function buildEnvelope(array $fields, $scanTruncated = false, $collectedAt = null)
    {
        $payload = array();
        $missing = array();

        foreach ($fields as $path => $value) {
            if ($value === null) {
                $missing[] = (string) $path;

                continue;
            }

            if ($value === $this->producedNull()) {
                $this->assign($payload, explode('.', (string) $path), null);

                continue;
            }

            $this->assign($payload, explode('.', (string) $path), $value);
        }

        return BlockEnvelope::ok(
            $this->key(),
            $this->channel(),
            $this->version(),
            $payload,
            $missing,
            BlockEnvelope::collectedAt($collectedAt),
            $scanTruncated
        );
    }

    /**
     * Noktalı yolu iç içe diziye yazar (`a.b` → `['a' => ['b' => …]]`).
     *
     * @param array<string, mixed> $target
     * @param list<string>         $segments
     * @param mixed                $value
     * @return void
     */
    private function assign(array &$target, array $segments, $value)
    {
        $segment = array_shift($segments);

        if ($segments === array()) {
            $target[$segment] = $value;

            return;
        }

        if (! isset($target[$segment]) || ! is_array($target[$segment])) {
            $target[$segment] = array();
        }

        $this->assign($target[$segment], $segments, $value);
    }
}
