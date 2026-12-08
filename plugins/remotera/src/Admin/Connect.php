<?php
declare(strict_types=1);
namespace Remotera\Agent\Admin;

use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\Credentials;
use Remotera\Agent\Agent\Heartbeat;
use Remotera\Agent\Agent\Outbox;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\SiteToken;
use Remotera\Agent\Agent\Http\TransportInterface;
use Remotera\Agent\Agent\Http\Request;

/**
 * Bağlanma akışı: `POST /api/v1/agent/connect` ([`03`](../../../docs/architecture/03-agent-protocol.md) §2).
 *
 * Panel token'ı **bu turda** üretir ve yanıtta `initial_snapshot_required` ile "ilk tam
 * tarama" ister. Akış üç durumu ayırır:
 *
 * 1. **Biçim hatası** — token deseni tutmuyorsa **ağa hiç çıkılmaz** (kullanıcı yazım hatasını
 *    anında görür; gereksiz istek atılmaz).
 * 2. **Başarı** — kimlik kaydedilir, ilk tarama turu başlar.
 * 3. **Başarısızlık** — kimlik **kaydedilmez**, **outbox korunur** ve durum ekranda görünür.
 *    Outbox'ı temizlemek, bağlantı hatasında henüz gönderilmemiş ölçümleri yok etmek olurdu.
 */
final class Connect
{
    const PATH = '/api/v1/agent/connect';

    /** Sözleşme sürümü ([`03`] §1). */
    const PROTOCOL_VERSION = 1;

    /** `REMOTERA_WP_VERSION` tanımlı değilse (yalnız test bağlamı) düşülen sürüm. */
    const FALLBACK_AGENT_VERSION = '1.0.0';

    /** @var Credentials */
    private $credentials;

    /** @var TransportInterface */
    private $transport;

    /** @var Outbox */
    private $outbox;

    /** @var Environment */
    private $environment;

    /** @var array<string, mixed>|null */
    private $site;

    /** @var AgentConfig|null Panel `config` nesnesinin deposu ([`03`] §3.1). */
    private $config;

    /**
     * @param Credentials           $credentials
     * @param TransportInterface    $transport
     * @param Outbox                $outbox
     * @param Environment           $environment
     * @param array<string, mixed>|null $site Kimlik gövdesi (testte dizi)
     * @param AgentConfig|null      $config
     */
    public function __construct(
        Credentials $credentials,
        TransportInterface $transport,
        Outbox $outbox,
        Environment $environment,
        array $site = null,
        AgentConfig $config = null
    ) {
        $this->credentials = $credentials;
        $this->transport = $transport;
        $this->outbox = $outbox;
        $this->environment = $environment;
        $this->site = $site;
        $this->config = $config;
    }

    /**
     * @param string $panelUrl
     * @param string $token
     * @return array{ok: bool, code: string, message: string, initial_snapshot_required: bool, status: int}
     */
    public function attempt($panelUrl, $token)
    {
        $panelUrl = rtrim(trim((string) $panelUrl), '/');

        /*
         * **URL olarak temizlenir (2026-11-20):** WordPress.org incelemesi, adresin yalnız
         * `trim` + "http ile başlıyor mu" kontrolünden geçtiğini işaretledi. `esc_url_raw`
         * geçersiz karakterleri atar, şemayı doğrular; ardından şema+host kapısı gelir.
         * Adres bu noktadan sonra hem saklanır hem istekte kullanılır — tek temizlik noktası.
         */
        if (function_exists('esc_url_raw')) {
            $panelUrl = rtrim((string) esc_url_raw($panelUrl, array('http', 'https')), '/');
        }

        $token = trim((string) $token);

        if (! $this->isValidToken($token)) {
            // **Ağa çıkmadan** reddedilir: yazım hatası için istek atmak, panelin hız
            // sınırını kullanıcının kendi hatasıyla doldurmak olurdu.
            return $this->failure('invalid_token_format', 'Token bicimi gecersiz.');
        }

        if (! $this->isHttpUrl($panelUrl)) {
            return $this->failure('invalid_panel_url', 'Panel adresi gecersiz.');
        }

        $response = $this->transport->send(new Request(
            'POST',
            self::PATH,
            $this->connectPayload(),
            // `/connect`te token **henüz saklanmadı**: başlık kullanıcının girdiği
            // değerden kurulur. Diğer uçlarda başlık depodaki kimlikten gelir
            // (`WpTransport`), çünkü gövdeye koymak sırrı log'lara sızdırırdı.
            array('Authorization' => 'Bearer '.$token),
            // **F7:** taşımanın taban adresi bu anda **boştur** (kimlik daha yeni yazıldı);
            // adres bu yüzden istekle birlikte **mutlak** olarak taşınır. Aksi hâlde istek
            // `/api/v1/agent/connect` gibi göreli bir adrese gider ve WordPress onu
            // `http_request_failed` / "A valid URL was not provided." ile reddeder.
            $panelUrl
        ));

        if (! $response->isSuccess()) {
            // Kimlik **yazılmaz** ve outbox **korunur** (§2). Durum kodu sonuçla birlikte
            // döner: ekran onu **görünür** kılar (**F8**) — 401 ile 503 aynı şey değildir.
            return $this->failure('connect_failed', 'Panele baglanilamadi ('.$response->statusCode().').', $response->statusCode());
        }

        $body = $response->json();
        // **Zarf:** kanonik başarı yanıtı `{"data": {…}, "meta": {…}}`tır ([`03`] §1/§3.1) ve
        // `initial_snapshot_required` **`data`nın içindedir**. Alanı üst düzeyden okumak,
        // bayrağı **hiçbir zaman** göremezdi (panel her bağlantıda `true` dönse bile) —
        // ölçülen F9'un ajan tarafındaki ikinci katmanı budur. Düz gövde biçimi geriye dönük
        // uyumluluk için kabul edilir.
        $data = isset($body['data']) && is_array($body['data']) ? $body['data'] : $body;
        $initial = ! empty($data['initial_snapshot_required']);

        // Panel yeni bir token döndürdüyse **o** saklanır (`03` §2: token panelde üretilir).
        $effective = isset($data['token']) && is_string($data['token']) ? $data['token'] : $token;

        $this->credentials->store($panelUrl, $effective);

        // **Aralıkların tek doğruluk kaynağı** bağlanma yanıtındaki `config`tir ([`03`] §3.1).
        // Saklanmazsa ajan yedek aralıklarla çalışır ve panel aralığı değiştirse bile bunu
        // hiç öğrenemezdi (`GET /config` yalnız 24 saatte bir sorulur).
        if ($this->config !== null && isset($data['config']) && is_array($data['config']) && $data['config'] !== array()) {
            $this->config->store($data['config']);
        }

        return array(
            'ok' => true,
            'code' => 'connected',
            'message' => 'Baglanti kuruldu.',
            'initial_snapshot_required' => $initial,
            'status' => $response->statusCode(),
        );
    }

    /**
     * Bağlantıyı keser; outbox **silinmez** (gönderilmemiş ölçümler kullanıcının verisidir).
     *
     * @return bool
     */
    public function disconnect()
    {
        return $this->credentials->forget();
    }

    /**
     * Token **kanonik** biçimde mi ([`03`] §2.1)?
     *
     * Ayrıştırma **tek** yerde yaşar: `Agent\Support\SiteToken` (panelin
     * `SiteToken::PATTERN`iyle aynı kalıp). Burada ikinci bir regex tutmak, iki kod
     * yolunun sessizce ayrışması demekti — biri kabul ederken diğeri reddeder ve hata
     * "geçersiz token" gibi görünür.
     *
     * @param string $token
     * @return bool
     */
    public function isValidToken($token)
    {
        return SiteToken::parse($token) !== null;
    }

    /**
     * `/connect` gövdesi — panelin `ConnectRequest` şemasına **birebir** uyar ([`03`] §3.1):
     * üst düzey `agent_version` + `protocol_version`, ve `site.url` (`site_url` **değil**).
     *
     * **Token gövdede taşınmaz:** kimlik `Authorization: Bearer <token>` başlığındadır
     * ([`03`] §2.2). Gövdeye koymak, sırrı log'lara ve hata kayıtlarına sızdırırdı.
     *
     * @return array<string, mixed>
     */
    private function connectPayload()
    {
        $source = $this->site === null ? $this->environmentSite() : $this->site;

        return array(
            'agent_version' => $this->agentVersion($source),
            'protocol_version' => self::PROTOCOL_VERSION,
            'site' => $this->canonicalSite($source),
        );
    }

    /**
     * Kimlik gövdesinin **kaynağı** — WordPress'ten okunan yedi kanonik alan.
     *
     * @return array<string, mixed>
     */
    private function environmentSite()
    {
        return array(
            'url' => $this->environment->siteUrl(),
            'home_url' => $this->environment->homeUrl(),
            'locale' => $this->environment->locale(),
            'is_multisite' => $this->environment->isMultisite(),
            'platform' => $this->environment->platform(),
            'wp_version' => $this->environment->wpVersion(),
            'php_version' => $this->environment->phpVersion(),
        );
    }

    /**
     * Kanonik `site` nesnesi.
     *
     * Kaynak (`Identity`/`Environment`) adresi `site_url` adıyla taşır; sözleşme `url`
     * ister. Eşleme **tek** yerde yapılır — iki yerde yapmak, birinin güncellenip
     * diğerinin eskimesi (ve 422) demektir.
     *
     * @param array<string, mixed> $source
     * @return array<string, mixed>
     */
    private function canonicalSite(array $source)
    {
        $url = null;

        foreach (array('url', 'site_url') as $key) {
            if (isset($source[$key])) {
                $url = $source[$key];
                break;
            }
        }

        return array(
            'url' => $url,
            'home_url' => isset($source['home_url']) ? $source['home_url'] : null,
            'locale' => isset($source['locale']) ? $source['locale'] : null,
            // `null` **korunur** (bilinmiyor ≠ false); panel alanı nullable doğrular.
            'is_multisite' => isset($source['is_multisite']) ? (bool) $source['is_multisite'] : null,
            'platform' => isset($source['platform']) ? $source['platform'] : null,
            'wp_version' => isset($source['wp_version']) ? $source['wp_version'] : null,
            'php_version' => isset($source['php_version']) ? $source['php_version'] : null,
        );
    }

    /**
     * Ajan ürün sürümü: kimlik gövdesinden, yoksa eklenti sabitinden.
     *
     * @param array<string, mixed> $source
     * @return string
     */
    private function agentVersion(array $source)
    {
        if (isset($source['agent_version']) && is_string($source['agent_version']) && $source['agent_version'] !== '') {
            return $source['agent_version'];
        }

        return defined('REMOTERA_WP_VERSION') ? (string) REMOTERA_WP_VERSION : self::FALLBACK_AGENT_VERSION;
    }

    /**
     * @param string   $code
     * @param string   $message
     * @param int|null $status HTTP durum kodu (ağ hatasında `0`)
     * @return array{ok: bool, code: string, message: string, initial_snapshot_required: bool, status: int|null}
     */
    private function failure($code, $message, $status = null)
    {
        return array(
            'ok' => false,
            'code' => (string) $code,
            'message' => (string) $message,
            'initial_snapshot_required' => false,
            'status' => $status === null ? null : (int) $status,
        );
    }
    /**
     * Adres gerçekten `http`/`https` ve bir host taşıyor mu?
     *
     * `strpos($url, 'http') === 0` kapısı `httpfoo://…` gibi değerleri geçiriyordu; şema
     * ayrıştırılarak doğrulanır. `esc_url_raw` çağrısı WordPress dışı bağlamlarda (CLI,
     * test) yoksa bu kapı tek başına da yeterlidir.
     *
     * @param string $url
     * @return bool
     */
    private function isHttpUrl($url)
    {
        $url = trim((string) $url);

        /*
         * **`wp_parse_url()` kullanılır (2026-11-20):** Plugin Check, ham `parse_url()`u
         * "PHP sürümleri arasında tutarsız çıktı" gerekçesiyle ERROR olarak işaretliyor.
         * WordPress yoksa (CLI/test) ayrıştırıcıya hiç gerek yok: şema + yetkili kısım
         * desenle doğrulanır.
         */
        if (function_exists('wp_parse_url')) {
            $parts = wp_parse_url($url);

            if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
                return false;
            }

            $scheme = strtolower((string) $parts['scheme']);

            return ($scheme === 'http' || $scheme === 'https') && (string) $parts['host'] !== '';
        }

        return preg_match('#^https?://[^/?\#\s]+#i', $url) === 1;
    }
}

