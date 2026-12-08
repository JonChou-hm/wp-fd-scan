<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Http;

use Remotera\Agent\Agent\Credentials;

/**
 * Gerçek taşıma: `wp_remote_request` ([`03`](../../../docs/architecture/03-agent-protocol.md) §1).
 *
 * **Ağ hatası `Throwable` atmaz**, `status_code = 0` döner ([TransportInterface]): çağıran
 * her yolda tek sınıflandırma noktası kullanır. `wp_remote_*` bir `WP_Error` döndürürse
 * hata kodu `error` başlığına yazılır — teşhis için, gövdeyi kirletmeden.
 *
 * **Kimlik başlıktan gider, gövdeden değil** ([`03`] §2.2): panel yalnız
 * `Authorization: Bearer <token>` okur. Başlık **depodaki** kimlikten kurulur
 * ([Credentials]); böylece token'ı çağıran her sınıfa taşımak gerekmez ve gövdeye
 * koymakla oluşan sızıntı sınıfı (log, hata kaydı, kuyruk) yapısal olarak kapanır.
 *
 * İstek **kendi** `Authorization` başlığını verdiyse o kazanır: `/connect` akışında token
 * henüz saklanmamıştır (kullanıcı yeni girmiştir).
 *
 * **Yanıt gövdesi sınırlıdır:** panel cevabı küçüktür; sunucu beklenmedik bir şey dönerse
 * belleği şişirmemek için ilk 64 KiB saklanır.
 */
final class WpTransport implements TransportInterface
{
    /** Sözleşme sürümü ([`03`] §1): `X-Remotera-Protocol-Version`. */
    const PROTOCOL_VERSION = 1;

    /** `REMOTERA_WP_VERSION` tanımlı değilse (yalnız test bağlamı) düşülen sürüm. */
    const FALLBACK_AGENT_VERSION = '1.0.0';

    /** @var string */
    private $baseUrl;

    /** @var Credentials */
    private $credentials;

    /**
     * @param string|null      $baseUrl     Panel kökü (ör. `https://panel.example.com`)
     * @param Credentials|null $credentials Kimlik deposu (varsayılan: `remotera_wp_credentials`)
     */
    public function __construct($baseUrl = null, Credentials $credentials = null)
    {
        $this->credentials = $credentials === null ? new Credentials() : $credentials;

        $this->baseUrl = rtrim($this->resolveBaseUrl($baseUrl), '/');
    }

    public function send(Request $request)
    {
        if (! function_exists('wp_remote_request')) {
            return new Response(0, array(), '');
        }

        $args = array(
            'method' => $request->method(),
            'timeout' => 15,
            'redirection' => 0,
            'blocking' => true,
            'headers' => array_merge($this->defaultHeaders(), $this->authHeaders(), $request->headers()),
        );

        // **Gövde yöntemle uyumlu olmalı (canlı bulgu, 2026-10-17).** `GET`e boş bir JSON
        // gövdesi (`[]`) eklemek WordPress'in HTTP katmanında `http_build_query()`e düşer;
        // o fonksiyon **dizi** bekler, gövde ise kodlanmış bir **dize**dir → `TypeError`,
        // istek hiç çıkmaz. `ConfigRefresher`ın `GET /config` çağrısı kalp atışının ilk
        // adımı olduğu için hata **kalp atışını tamamen** düşürüyordu.
        if (! in_array($request->method(), array('GET', 'HEAD'), true)) {
            $args['body'] = $request->encodedBody();
        }

        $response = wp_remote_request($this->baseUrlFor($request).$request->path(), $args);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return new Response(0, array('x-error' => (string) $response->get_error_code()), '');
        }

        $status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;

        $headers = function_exists('wp_remote_retrieve_headers')
            ? $this->flattenHeaders(wp_remote_retrieve_headers($response))
            : array();

        $body = function_exists('wp_remote_retrieve_body')
            ? (string) wp_remote_retrieve_body($response)
            : '';

        return new Response($status, $headers, substr($body, 0, 65536));
    }

    /**
     * İsteğin gideceği taban adres — **F7**.
     *
     * Sıra: isteğin açık `baseUrl`i → kurucuda çözülen taban → (boşsa) **gönderim anında**
     * yeniden çözüm.
     *
     * **Neden gönderim anında yeniden çözüm:** `/connect` isteği kimlik **yazılmadan**
     * önce atılır ve aynı süreçte kurulmuş taşımanın taban adresi boştur. Gönderim anında
     * bakmazsak, başarılı bağlanmadan sonra aynı süreçte atılan bir istek **göreli** adrese
     * gider ve WordPress onu reddeder ("A valid URL was not provided.").
     *
     * @param Request $request
     * @return string
     */
    private function baseUrlFor(Request $request)
    {
        $override = $request->baseUrl();

        if ($override !== null && trim($override) !== '') {
            return rtrim($override, '/');
        }

        if ($this->baseUrl !== '') {
            return $this->baseUrl;
        }

        return rtrim($this->resolveBaseUrl(null), '/');
    }

    /**
     * Taban adresin **tek** kaynağı: açık argüman → `wp_option` → depodaki panel adresi.
     *
     * Depo son çare **değil**, eşit bir kaynaktır: `/connect` panel adresini kimlikle
     * birlikte yazar, ayrı bir seçenek beklemek iki kaynağın sessizce ayrışmasına
     * (boş taban adres → istek hiç gitmez) yol açardı ([`03`] §2.3).
     *
     * @param string|null $baseUrl
     * @return string
     */
    private function resolveBaseUrl($baseUrl)
    {
        if ($baseUrl !== null && trim((string) $baseUrl) !== '') {
            return (string) $baseUrl;
        }

        if (function_exists('get_option')) {
            $option = (string) get_option('remotera_wp_panel_url', '');

            if (trim($option) !== '') {
                return $option;
            }
        }

        $stored = $this->credentials->panelUrl();

        return $stored === null ? '' : $stored;
    }

    /**
     * `wp_remote_retrieve_headers()`in döndürdüğü başlıkları **uyarı üretmeden** düz
     * `array<string, string>`e çevirir — **F11** ([`03`] §1).
     *
     * WordPress başlıkları bir `WP_Http_Headers` nesnesi olarak döner; başlıklar
     * **korumalı** bir `$data` özelliğinde durur. `(array)` cast'i bu yüzden tek anahtarı
     * `"\0*\0data"` olan ve **değeri dizi** olan bir dizi üretir: her yanıtta "Array to
     * string conversion" uyarısı doğar ve **hiçbir başlık adıyla okunamaz** — yani
     * `Response::retryAfterSeconds()` `Retry-After`ı asla göremez ve panelin `429`da
     * verdiği geri çekilme yok sayılır. Eski WordPress sürümleri düz dizi döndürür.
     *
     * Çok değerli bir başlığın değeri **dizidir** (`Cache-Control: no-store, max-age=0`
     * gibi); kanonik gösterim virgülle birleştirmedir.
     *
     * @param mixed $headers
     * @return array<string, string>
     */
    private function flattenHeaders($headers)
    {
        if (is_object($headers)) {
            if (method_exists($headers, 'getAll')) {
                // `WP_Http_Headers` (WP 5.9+) — kanonik okuyucu.
                $headers = $headers->getAll();
            } elseif ($headers instanceof \Traversable) {
                $headers = iterator_to_array($headers);
            } else {
                $headers = get_object_vars($headers);
            }
        }

        if (! is_array($headers)) {
            return array();
        }

        $flat = array();

        foreach ($headers as $name => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_map(static function ($part) {
                    return (string) $part;
                }, $value));
            } elseif (is_object($value) && ! method_exists($value, '__toString')) {
                // Adıyla okunamayan bir değeri `(string)`e zorlamak yine uyarı üretirdi.
                $value = '';
            }

            $flat[(string) $name] = (string) $value;
        }

        return $flat;
    }

    /**
     * @return array<string, string>
     */
    private function defaultHeaders()
    {
        return array(
            'Content-Type' => 'application/json',
            // Sürüm başlıkları ([`03`] §1): ürün sürümü (SemVer) ve sözleşme sürümü ayrıdır.
            'X-Remotera-Agent-Version' => $this->agentVersion(),
            'X-Remotera-Protocol-Version' => (string) self::PROTOCOL_VERSION,
        );
    }

    /**
     * Ajan ürün sürümü: eklenti sabitinden, yoksa (yalnız test bağlamı) düşülen sürümden.
     *
     * @return string
     */
    private function agentVersion()
    {
        return defined('REMOTERA_WP_VERSION') ? (string) REMOTERA_WP_VERSION : self::FALLBACK_AGENT_VERSION;
    }

    /**
     * Depodaki token'dan `Authorization` başlığı.
     *
     * Token **yoksa başlık da yoktur**: `Bearer ` gibi boş bir değer göndermek, panelin
     * onu geçersiz token sanıp `401` dönmesine ve hatanın "bağlantı yok" yerine "token
     * bozuk" görünmesine yol açardı.
     *
     * @return array<string, string>
     */
    private function authHeaders()
    {
        $token = $this->credentials->token();

        if ($token === null || trim($token) === '') {
            return array();
        }

        return array('Authorization' => 'Bearer '.$token);
    }
}
