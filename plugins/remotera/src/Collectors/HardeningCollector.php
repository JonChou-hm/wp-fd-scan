<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Support\BlockEnvelope;
use Remotera\Agent\Hardening\CheckRegistry;
use Throwable;

/**
 * `hardening` bloğu (A4 spec §5.3; [`04`] §5).
 *
 * Blok: `hardening` · kanal **snapshot** · aralık **3600 sn** · şema sürümü **1**.
 * Payload: `checks[]` (`key`, `pass`, `value`, `expected`) + `checks_count`.
 *
 * ## Beş değişmez
 *
 * 1. **Float yasak** (C-06): `value`/`expected` yalnız `bool|int|string|null`dur. Bir
 *    kontrol float üretirse **string'e** çevrilir ve çevrim `number_format($v, 3, '.', '')`
 *    ile yapılır — `(string)` **kullanılmaz**, çünkü yerel ayar ondalık ayırıcıyı `,` yapar
 *    ve `payload_hash` ülkeye göre değişirdi.
 * 2. **Sıra sabit**: kontroller `CheckRegistry::keys()` sırasıyla yürütülür → `payload_hash`
 *    kararlıdır ([`03`] §7.4 kural 10).
 * 3. **Parite**: anahtar kümesi panel `HardeningRuleCatalog` ile birebir (contract testi).
 * 4. **Tavan 60** (E-17): aşılırsa kesilir ve `scan_truncated = true`.
 * 5. **Hata izolasyonu**: her kontrol kendi `try/catch`indedir; düşen kontrol
 *    `pass = null` + `missing[]`e `checks.{key}` yazılır ve blok `incomplete` olur —
 *    **"geçti" varsayılmaz** ([`03`] §6.1). Diğer kontroller **yine** raporlanır: tek bir
 *    bozuk kontrol bütün sertleştirme raporunu susturmamalıdır.
 */
final class HardeningCollector extends AbstractCollector
{
    /** Panelin kabul ettiği kontrol tavanı (E-17). */
    const MAX_CHECKS = 60;

    /** @var CheckRegistry */
    private $registry;

    /** @var AgentConfig|null */
    private $config;

    /**
     * @param CheckRegistry|null $registry
     * @param AgentConfig|null   $config
     */
    public function __construct(CheckRegistry $registry = null, AgentConfig $config = null)
    {
        $this->registry = $registry === null ? new CheckRegistry() : $registry;
        $this->config = $config;
    }

    public function key()
    {
        return 'hardening';
    }

    public function channel()
    {
        return 'snapshot';
    }

    /**
     * @return int
     */
    public function intervalSeconds()
    {
        $configured = $this->config === null ? null : $this->config->intervalFor('hardening');

        return $configured === null ? AgentConfig::fallbackIntervalFor('hardening') : $configured;
    }

    public function collect()
    {
        $keys = $this->registry->keys();
        $truncated = false;

        if (count($keys) > self::MAX_CHECKS) {
            $keys = array_slice($keys, 0, self::MAX_CHECKS);
            $truncated = true;
        }

        $checks = array();
        $missing = array();

        foreach ($keys as $key) {
            try {
                $value = $this->registry->run($key);
            } catch (Throwable $error) {
                // Hata izolasyonu: kontrol düştü, blok **düşmez**.
                $value = null;
            }

            $expected = $this->registry->expected($key);

            if ($value === null) {
                $missing[] = 'checks.'.$key;
            }

            $checks[] = array(
                'key' => $key,
                // `null` **üçüncü** hâldir: ne geçti ne kaldı — "ölçülemedi".
                'pass' => $value === null ? null : $this->scalar($value) === $this->scalar($expected),
                'value' => $this->scalar($value),
                'expected' => $this->scalar($expected),
            );
        }

        $payload = array(
            'checks' => $checks,
            'checks_count' => count($checks),
        );

        return BlockEnvelope::ok(
            $this->key(),
            $this->channel(),
            $this->version(),
            $payload,
            $missing,
            BlockEnvelope::collectedAt(null),
            $truncated
        );
    }

    /**
     * Float'ı **string'e** çevirir (C-06); diğer skalarları olduğu gibi bırakır.
     *
     * Ölçülemeyen (`null`) ve skalar olmayan değerler `null` döner: dizi/nesne taşımak
     * `payload_hash`i ve panelin şema denetimini bozardı.
     *
     * @param mixed $value
     * @return bool|int|string|null
     */
    private function scalar($value)
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value) || is_int($value) || is_string($value)) {
            return $value;
        }

        if (is_float($value)) {
            // Yerel ayar tuzağı: `(string) 0.5` bazı yerellerde "0,5" olur.
            return number_format($value, 3, '.', '');
        }

        return null;
    }
}
