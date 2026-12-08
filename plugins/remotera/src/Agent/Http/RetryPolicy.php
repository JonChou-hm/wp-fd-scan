<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Http;

use Remotera\Agent\Agent\Support\Limits;

/**
 * Yeniden deneme sınıflandırması ([`03`](../../../docs/architecture/03-agent-protocol.md) §9.2).
 *
 * **Kritik ayrım:** `400`, `401`, `403`, `410`, `422` **retry edilmez**. Bunlar hata değil
 * **durum** bildirimidir; retry etmek panele anlamsız yük bindirir ve ajanı sonsuz bir
 * döngüde tutar. Gövde **düşürülür** (`401`/`410` ayrıca admin bildirimi üretir: token
 * iptal edilmiş ya da komut düşmüş olabilir).
 *
 * **Jitter** ([`03`] §9.2): aynı anda düşen binlerce ajan panele aynı saniyede yüklenmesin
 * diye gecikme ±%20 oynatılır. Rastgelelik **enjekte edilir** — test deterministik kalır.
 */
final class RetryPolicy
{
    /**
     * Retry **edilmeyen** durum kodları ([`03`] §9.2 tablo).
     *
     * @var array<int, string>
     */
    private static $noRetry = array(
        400 => 'malformed_request',
        401 => 'invalid_token',
        403 => 'forbidden',
        410 => 'gone',
        422 => 'validation_failed',
    );

    /**
     * @var callable|null 0..1 arası rastgele kaynak (test için enjekte edilir)
     */
    private $random;

    /**
     * @param callable|null $random
     */
    public function __construct($random = null)
    {
        $this->random = $random;
    }

    /**
     * @param string $code
     * @return bool
     */
    public static function isNoRetryStatus($code)
    {
        return isset(self::$noRetry[(int) $code]);
    }

    /**
     * Kararı verir.
     *
     * @param int      $statusCode      `0` → ağ hatası
     * @param int      $attempts        Bu istek için **önceki** deneme sayısı
     * @param int|null $retryAfter      `Retry-After` (saniye)
     * @param int      $splitAttempts   Bu gövde için yapılmış bölme denemesi
     * @return array{action: string, delay_seconds: int|null, admin_notice: bool, error: string}
     */
    public function decide($statusCode, $attempts = 0, $retryAfter = null, $splitAttempts = 0)
    {
        $statusCode = (int) $statusCode;
        $attempts = (int) $attempts;

        if ($statusCode === 0) {
            return $this->backoffOrStall($attempts, 'network_error');
        }

        if (isset(self::$noRetry[$statusCode])) {
            return array(
                'action' => 'drop',
                'delay_seconds' => null,
                // Token iptali ve düşmüş kaynak **insana** söylenmelidir; diğerleri
                // (bozuk gövde, şema hatası) ajanın kendi hatasıdır ve ekrana taşınmaz.
                'admin_notice' => $statusCode === 401 || $statusCode === 410,
                'error' => self::$noRetry[$statusCode],
            );
        }

        if ($statusCode === 413) {
            if ($splitAttempts >= Limits::MAX_SPLIT_ATTEMPTS) {
                return array(
                    'action' => 'drop',
                    'delay_seconds' => null,
                    'admin_notice' => false,
                    'error' => 'payload_too_large',
                );
            }

            // Bölme **anında** denenir: beklemek gövdeyi küçültmez.
            return array(
                'action' => 'split',
                'delay_seconds' => 0,
                'admin_notice' => false,
                'error' => 'payload_too_large',
            );
        }

        if ($statusCode === 429) {
            $delay = $retryAfter === null ? $this->backoffSeconds($attempts) : max(0, (int) $retryAfter);

            // `Retry-After` **söylediği süre** beklenir; üstüne jitter eklenmez, çünkü
            // panelin verdiği süre bir tavsiye değil **sınırdır**.
            return array(
                'action' => 'retry',
                'delay_seconds' => $delay,
                'admin_notice' => false,
                'error' => 'rate_limited',
            );
        }

        if ($statusCode >= 500) {
            return $this->backoffOrStall($attempts, 'internal_error');
        }

        // Tanınmayan 4xx: gövde düşürülür. "Bilinmeyen" bir durum kodunu retry etmek,
        // panele anlamsız yük bindirmenin en kolay yoludur.
        return array(
            'action' => 'drop',
            'delay_seconds' => null,
            'admin_notice' => false,
            'error' => $statusCode >= 400 && $statusCode < 500 ? 'unexpected_client_error' : 'unexpected_status',
        );
    }

    /**
     * Üstel geri çekilme: `60 × 2^n` + jitter %20, tavan 1 saat ([`03`] §9.2).
     *
     * @param int $attempts
     * @return int|null
     */
    public function backoffSeconds($attempts)
    {
        $attempts = max(0, (int) $attempts);

        // Taşmayı önlemek için üs **kırpılır**: `2^40` gibi bir değer `PHP_INT_MAX`e
        // taşar ve gecikme negatife dönerdi.
        $exponent = min($attempts, 20);
        $base = Limits::RETRY_BASE_SECONDS * (2 ** $exponent);
        $base = min($base, Limits::RETRY_MAX_SECONDS);

        $jitter = 1 + ($this->jitterRatio() * (Limits::RETRY_JITTER_PERCENT / 100));

        return (int) round(min($base * $jitter, Limits::RETRY_MAX_SECONDS * 1.2));
    }

    /**
     * @param int    $attempts
     * @param string $error
     * @return array{action: string, delay_seconds: int|null, admin_notice: bool, error: string}
     */
    private function backoffOrStall($attempts, $error)
    {
        if ($attempts + 1 >= Limits::RETRY_MAX_ATTEMPTS) {
            // "Durmuş" ajan **görünür** olmalıdır ([`03`] §9.2): sessizce başarısız olan bir
            // ajan, kullanıcının "sitem izleniyor" sanmasına yol açar.
            return array(
                'action' => 'stalled',
                'delay_seconds' => null,
                'admin_notice' => true,
                'error' => $error,
            );
        }

        return array(
            'action' => 'retry',
            'delay_seconds' => $this->backoffSeconds($attempts),
            'admin_notice' => false,
            'error' => $error,
        );
    }

    /**
     * `-1..1` arası jitter oranı (enjekte edilen kaynak yoksa `mt_rand`).
     *
     * @return float
     */
    private function jitterRatio()
    {
        if (is_callable($this->random)) {
            $value = (float) call_user_func($this->random);
        } elseif (function_exists('wp_rand')) {
            $value = wp_rand(0, 1000) / 1000;
        } else {
            // WordPress dışı (test/CLI) bağlam: `random_int` kriptografik ve PHP 7.4'te var.
            $value = random_int(0, 1000) / 1000;
        }

        return ($value * 2) - 1;
    }
}
