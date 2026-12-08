<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * Ajan token'ının **biçimi** ([`03`](../../../docs/architecture/03-agent-protocol.md) §2.1).
 *
 * Panelin kanonik biçimi `SiteToken` (`app/Domains/Sites/Support/SiteToken.php`) ile
 * **aynıdır**:
 *
 * ```
 * rmt_{live|test}.{keyId: 16 base62}.{secret: 48 base62}
 * ```
 *
 * **Neden ajan tarafında da gerekli:** iki ayrı şey bu biçime bağlıdır ve ikisi de
 * yanlış yapılırsa hata **sessizdir**:
 *
 *   1. **Kimlik doğrulama başlığı** (`Authorization: Bearer <token>`) — F2'nin konusu;
 *      panel token'ın tamamını bekler.
 *   2. **Komut imzası** — panel komutu `sites.token_secret`, yani token'ın **48 karakterlik
 *      sır parçası** ile imzalar (`IssueCommand` → `SignCommand::sign`). Bütün token'ı
 *      anahtar sanmak, panelin **her** komutunu `signature_mismatch` yapardı; bu da panelde
 *      *kritik güvenlik olayı* olarak görünür ([`03`] §3.5.1) — yani gerçek bir arıza,
 *      sahte bir saldırı gibi raporlanırdı.
 *
 * Ayrıştırma **katıdır** (paneldeki gibi): fazladan/eksik parça, kısa `keyId`/`secret` veya
 * base62 dışı karakter reddedilir. Gevşek bir `explode` "biçim geçerli" ile "token geçerli"
 * ayrımını yok ederdi.
 */
final class SiteToken
{
    /** Panelin kanonik kalıbı — iki kod tabanında **aynı** olmalıdır. */
    const PATTERN = '/^rmt_(live|test)\.([0-9A-Za-z]{16})\.([0-9A-Za-z]{48})$/';

    /**
     * @param mixed $value
     * @return array{environment: string, key_id: string, secret: string}|null
     */
    public static function parse($value)
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        if (preg_match(self::PATTERN, $value, $matches) !== 1) {
            return null;
        }

        return array(
            'environment' => (string) $matches[1],
            'key_id' => (string) $matches[2],
            'secret' => (string) $matches[3],
        );
    }

    /**
     * Komut imzası için gereken sır parçası.
     *
     * `null` → token kanonik biçimde değil. Çağıran **uydurmamalıdır**: eski biçim bir
     * token'la imza doğrulanamaz ve her komut `signature_mismatch` olur.
     *
     * @param mixed $value
     * @return string|null
     */
    public static function secret($value)
    {
        $parsed = self::parse($value);

        return $parsed === null ? null : $parsed['secret'];
    }
}
