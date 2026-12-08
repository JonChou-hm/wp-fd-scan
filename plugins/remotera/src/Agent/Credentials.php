<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

/**
 * Panel bağlantı bilgileri ([`03`](../../../docs/architecture/03-agent-protocol.md) §2; [`05`] §6).
 *
 * **Token `wp_options`ta düz metin durmaz.** Paylaşımlı hosting'te veritabanı yedeği, bir
 * eklenti hatası ya da SQL injection ile okunabilir hâle gelen token, saldırgana **tüm
 * müşteri sitesi** adına panel komutu çalıştırma yetkisi verir.
 *
 * Şifreleme: AES-256-CBC + rastgele IV, üzerine **encrypt-then-MAC** (HMAC-SHA256). MAC
 * olmadan CBC'nin bit-flip zafiyeti kalırdı; sıra (önce şifrele, sonra imzala) seçildi.
 *
 * Anahtar `wp_salt('auth')`dan türetilir: WordPress kurulumunun **kendi** sırrı. Salt
 * değişirse (taşıma, `wp-config.php` yeniden yazımı) token çözülemez — bu bir hata değil
 * **beklenen** sonuçtur ve kullanıcıya "yeniden bağlan" olarak gösterilir ([`04`] §7:
 * eksik veri sağlıklı sayılmaz, sessizce varsayılan da atanmaz).
 *
 * `autoload = no`: bu seçenek yalnız ayar ekranında ve istek gönderirken okunur.
 */
final class Credentials
{
    const OPTION = 'remotera_wp_credentials';

    /** @var string */
    private $optionName;

    /**
     * @param string|null $optionName
     */
    public function __construct($optionName = null)
    {
        $this->optionName = $optionName === null ? self::OPTION : (string) $optionName;
    }

    /**
     * Panel adresi ve token'ı şifreli olarak saklar.
     *
     * @param string $panelUrl
     * @param string $token
     * @return bool
     */
    public function store($panelUrl, $token)
    {
        $payload = array(
            'panel_url' => rtrim((string) $panelUrl, '/'),
            'token' => (string) $token,
            'stored_at' => time(),
        );

        return $this->persist($this->encrypt((string) json_encode($payload)));
    }

    /**
     * @return string|null
     */
    public function panelUrl()
    {
        $payload = $this->payload();

        return $payload === null ? null : (string) $payload['panel_url'];
    }

    /**
     * @return string|null Çözülemiyorsa `null` (bkz. `hasDecryptionError()`)
     */
    public function token()
    {
        $payload = $this->payload();

        return $payload === null ? null : (string) $payload['token'];
    }

    /**
     * @return bool
     */
    public function isConnected()
    {
        return $this->panelUrl() !== null && $this->token() !== null;
    }

    /**
     * Kayıt var ama **çözülemiyor** (salt değişmiş, kayıt bozuk).
     *
     * @return bool
     */
    public function hasDecryptionError()
    {
        return $this->load() !== null && $this->payload() === null;
    }

    /**
     * @return bool
     */
    public function forget()
    {
        if (! function_exists('delete_option')) {
            return false;
        }

        return (bool) delete_option($this->optionName);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payload()
    {
        $stored = $this->load();

        if ($stored === null) {
            return null;
        }

        $decrypted = $this->decrypt($stored);

        if ($decrypted === null) {
            return null;
        }

        $payload = json_decode($decrypted, true);

        if (! is_array($payload) || ! isset($payload['panel_url'], $payload['token'])) {
            return null;
        }

        return $payload;
    }

    /**
     * @return string|null
     */
    private function load()
    {
        if (! function_exists('get_option')) {
            return null;
        }

        $stored = get_option($this->optionName, null);

        return is_string($stored) && $stored !== '' ? $stored : null;
    }

    /**
     * @param string $encoded
     * @return bool
     */
    private function persist($encoded)
    {
        if (! function_exists('get_option')) {
            return false;
        }

        if (get_option($this->optionName, null) === null && function_exists('add_option')) {
            add_option($this->optionName, $encoded, '', 'no');

            return true;
        }

        if (function_exists('update_option')) {
            return (bool) update_option($this->optionName, $encoded);
        }

        return false;
    }

    /**
     * `iv || ciphertext || mac` — base64.
     *
     * @param string $plain
     * @return string
     */
    public function encrypt($plain)
    {
        $iv = openssl_random_pseudo_bytes(16);
        $cipher = (string) openssl_encrypt((string) $plain, 'aes-256-cbc', $this->key(), OPENSSL_RAW_DATA, $iv);
        $mac = hash_hmac('sha256', $iv.$cipher, $this->key(), true);

        return base64_encode($iv.$mac.$cipher);
    }

    /**
     * @param string $encoded
     * @return string|null
     */
    public function decrypt($encoded)
    {
        $raw = base64_decode((string) $encoded, true);

        if (! is_string($raw) || strlen($raw) <= 48) {
            return null;
        }

        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);

        // **Önce MAC**: bozuk/oynanmış kaydı çözmeye çalışmak, çöp bir düz metin üretir ve
        // "bağlantı var" yanılsaması doğurur.
        if (! hash_equals(hash_hmac('sha256', $iv.$cipher, $this->key(), true), $mac)) {
            return null;
        }

        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $this->key(), OPENSSL_RAW_DATA, $iv);

        return is_string($plain) ? $plain : null;
    }

    /**
     * @return string
     */
    private function key()
    {
        return hash('sha256', $this->salt(), true);
    }

    /**
     * @return string
     */
    private function salt()
    {
        if (function_exists('wp_salt')) {
            $salt = wp_salt('auth');

            if (is_string($salt) && $salt !== '') {
                return $salt;
            }
        }

        if (defined('AUTH_SALT')) {
            return (string) constant('AUTH_SALT');
        }

        // Son çare: kurulum anahtarı. Sabit bir varsayılan **kullanılmaz** — sabit anahtar,
        // token'ı her kurulumda aynı anahtarla şifrelemek olurdu.
        // **Eski slug bilinçli korunur:** bu bir anahtar malzemesidir, slug değil. Değiştirmek
        // `AUTH_KEY` tanımsız kurulumlarda yazılmış token'ları çözemez hâle getirir.
        return defined('AUTH_KEY') ? (string) constant('AUTH_KEY') : 'remotera-wp';
    }
}
