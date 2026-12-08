<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Http;

/**
 * Ajanın panele gönderdiği istek ([`03`](../../../docs/architecture/03-agent-protocol.md) §1).
 *
 * Gövde **dizidir**; JSON kodlaması transport katmanında yapılır. Böylece "imzalanan bayt"
 * ile "gönderilen bayt" ayrımı tek noktada kalır (imza Adım 27'de gelir ve **kanonik**
 * kodlayıcıyı kullanır).
 *
 * **`baseUrl` — mutlak adres** (F7): istek, taşımanın taban adresini **geçersiz
 * kılabilir**. `/connect` bunu kullanır, çünkü o anda kimlik deposu **tanım gereği**
 * boştur (kullanıcı adresi ve token'ı daha yeni yazmıştır) ve taşıma bu yüzden göreli bir
 * adrese giderdi; WordPress şemasız URL'i reddeder. Adres **istekle birlikte** taşınır —
 * böylece taşıma hangi panel adresinden kurulmuş olursa olsun doğru yere gidilir.
 */
final class Request
{
    /** @var string */
    private $method;

    /** @var string */
    private $path;

    /** @var array<string, mixed> */
    private $body;

    /** @var array<string, string> */
    private $headers;

    /** @var string|null */
    private $baseUrl;

    /**
     * @param string                $method
     * @param string                $path
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     * @param string|null           $baseUrl Panel kökü (ör. `https://panel.example.com`)
     */
    public function __construct($method, $path, array $body = array(), array $headers = array(), $baseUrl = null)
    {
        $this->method = strtoupper((string) $method);
        $this->path = (string) $path;
        $this->body = $body;
        $this->headers = $headers;
        $this->baseUrl = $baseUrl === null ? null : (string) $baseUrl;
    }

    public function method()
    {
        return $this->method;
    }

    public function path()
    {
        return $this->path;
    }

    /**
     * @return array<string, mixed>
     */
    public function body()
    {
        return $this->body;
    }

    /**
     * @return array<string, string>
     */
    public function headers()
    {
        return $this->headers;
    }

    /**
     * İsteğin **mutlak** panel kökü; `null` → taşımanın kendi taban adresi kullanılır.
     *
     * @return string|null
     */
    public function baseUrl()
    {
        return $this->baseUrl;
    }

    /**
     * @return string
     */
    public function encodedBody()
    {
        $encoded = json_encode($this->body);

        // Gövde kodlanamazsa bu bir programlama hatasıdır; sessizce boş gövde göndermek
        // panele "boş kalp atışı" yazardı.
        return is_string($encoded) ? $encoded : '{}';
    }
}
