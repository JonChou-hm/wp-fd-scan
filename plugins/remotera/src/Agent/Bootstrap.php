<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Admin\Connect;
use Remotera\Agent\Agent\AgentConfig;
use Remotera\Agent\Agent\ConfigRefresher;
use Remotera\Agent\Admin\SettingsPage;
use Remotera\Agent\Agent\Http\Client;
use Remotera\Agent\Agent\Http\Response;
use Remotera\Agent\Agent\Http\RetryPolicy;
use Remotera\Agent\Agent\Http\TransportInterface;
use Remotera\Agent\Agent\Http\WpTransport;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\WpDatabaseProbe;
use Remotera\Agent\Agent\Support\WpLoopbackProbe;
use Remotera\Agent\Collectors\CollectorRegistry;
use Remotera\Agent\Collectors\CoreHealthCollector;
use Remotera\Agent\Collectors\CronCollector;
use Remotera\Agent\Collectors\DatabaseCollector;
use Remotera\Agent\Collectors\FilesystemCollector;
use Remotera\Agent\Collectors\HardeningCollector;
use Remotera\Agent\Collectors\IntegrityCollector;
use Remotera\Agent\Integrity\ChecksumMapClient;
use Remotera\Agent\Integrity\Support\WpHttpFetcher;
use Remotera\Agent\Integrity\Support\WpOptionsStore;
use Remotera\Agent\Collectors\PluginsCollector;
use Remotera\Agent\Collectors\RuntimeCollector;
use Remotera\Agent\Collectors\ThemesCollector;
use Remotera\Agent\Collectors\TranslationsCollector;
use Remotera\Agent\Collectors\UsersCollector;
use Remotera\Agent\Commands\AdminRegistry;
use Remotera\Agent\Commands\Registry;
use Remotera\Agent\Support\Features;
use Remotera\Agent\Support\BlockSizeBudget;

/**
 * **Kompozisyon kökü** — eklentinin üretimdeki nesne grafiği ([`05`] §8.3).
 *
 * **Neden gerekli (F4):** `Heartbeat`, `CollectorRegistry`, `Commands\Registry` ve
 * `CommandRunner` **yalnız testlerde** kuruluyordu. Eklenti etkinleşiyor, cron kancası
 * zamanlanıyor ve panel hiçbir şey almıyordu: kalp atışı yok, snapshot yok, komut sonucu
 * yok. Bu sınıf o boşluğu kapatır.
 *
 * **Grafik bir kez kurulur** (tembel, memoize edilmiş): aynı istek içinde iki `Outbox` ya
 * da iki `Credentials` kurmak, birinin yazdığını diğerinin okumaması demektir. Tembel
 * kurulum keyfî değildir: `Credentials` şifre çözme, `WpTransport` seçenek okuma yapar —
 * bunları **her** sayfa yüklemesinde (yalnız cron'da gereken bir iş için) yapmak,
 * gereksiz I/O olurdu.
 *
 * **WordPress bağımlılıkları gerçektir:** `$wpdb` (`WpDatabaseProbe`), `wp_remote_request`
 * (`WpTransport`), `wp_salt` (`Credentials`), `wp_upload_dir`/`WP_CONTENT_DIR`
 * (`FilesystemCollector`), `wp_options` (`get_option`/`add_option`/`update_option`).
 * Testler yalnız bu fonksiyonları taklit eder; iki dikiş (`$transport`, `$sleep`)
 * enjekte edilebilir — üretimde ikisi de gerçektir.
 *
 * **Kullanılmayan/ölü nesne yoktur:** her servis gerçekten bir yolda kullanılır
 * (`SettingsPage` → ayar ekranı, `Connect` → bağlanma akışı, `CommandChannel` → komut
 * kanalı, `Heartbeat` → kalp atışı).
 *
 * @see \Remotera\Agent\Plugin Kancalar ve cron; grafiği bu sınıftan ister.
 */
final class Bootstrap
{
    /** @var Environment */
    private $environment;

    /** @var TransportInterface|null Test/CLI dikişi; `null` → gerçek `WpTransport`. */
    private $transport;

    /** @var callable İki istek arası bekleme (`Heartbeat`, [`03`] §9.1). */
    private $sleep;

    /**
     * Kurulmuş servisler. Anahtar → nesne; varlığı "kuruldu" demektir.
     *
     * @var array<string, mixed>
     */
    private $services = array();

    /**
     * @param Environment|null          $environment
     * @param TransportInterface|null   $transport Test dikişi
     * @param callable|null             $sleep     `function (int $microseconds): void`
     */
    public function __construct(Environment $environment = null, TransportInterface $transport = null, $sleep = null)
    {
        $this->environment = $environment === null ? new Environment() : $environment;
        $this->transport = $transport;
        // Üretimde iki istek arası **en az** 250 ms beklenir ([`03`] §9.1): arka arkaya
        // istek atmak panelin kayan pencere hız sınırını (`429`) tetikler.
        $this->sleep = $sleep === null
            ? static function ($microseconds) {
                usleep((int) $microseconds);
            }
            : $sleep;
    }

    /**
     * @return Environment
     */
    public function environment()
    {
        return $this->environment;
    }

    /**
     * A1'in **beş** toplayıcısı ve A2'nin `plugins` toplayıcısı, tek kayıt defterinde
     * ([`03`] §6.2).
     *
     * Tek defter: `collect.snapshot` snapshot bloğunu, kalp atışı heartbeat bloklarını
     * aynı yerden bulur; iki ayrı defter, bir bloğun birinde olup diğerinde olmaması
     * demekti.
     *
     * @return CollectorRegistry
     */
    public function collectors()
    {
        if (! isset($this->services['collectors'])) {
            $environment = $this->environment;
            $database = new WpDatabaseProbe();
            $budget = $this->snapshotBudget();

            $registry = new CollectorRegistry();
            // **Aralıklar panel `config`inden gelir** ([`03`] §3.1): her toplayıcıya aynı
            // örnek verilir. Panel bir aralığı değiştirdiğinde ajan güncellenmeden uyar.
            $config = $this->agentConfig();

            $registry->register(new CoreHealthCollector($environment, $database, null, $config));
            $registry->register(new RuntimeCollector(null, $config));
            $registry->register(new DatabaseCollector($database, $config));
            $registry->register(new CronCollector(new WpLoopbackProbe(), null, null, null, $config));
            $registry->register(new FilesystemCollector(null, null, null, null, $config));
            $registry->register(new PluginsCollector(null, $environment, null, $budget, $config));
            $registry->register(new ThemesCollector(null, $budget, $config, $environment));
            $registry->register(new TranslationsCollector($config));
            // A4 (spec §5.2): `users` bloğu — rol sayıları + yönetici adları (gizlilik kapısı).
            $registry->register(new UsersCollector(null, $config));
            // A4 · Adım 19 (spec §5.3): `hardening` — kod tanımlı katalog, float yasak.
            $registry->register(new HardeningCollector(null, $config));
            /*
             * A4 · Adım 20 (spec §5.4; karar A-04): checksum haritasını **ajan** indirir ve
             * `wp_options`ta `autoload = no` önbellekler. Panel müşteri sitesine bağlanmaz.
             */
            $registry->register(new IntegrityCollector(
                $environment,
                new ChecksumMapClient(new WpHttpFetcher(), new WpOptionsStore(), $config->checksumUrl(), $config->integrityTimeoutSeconds()),
                null,
                $config
            ));

            $this->services['collectors'] = $registry;
        }

        return $this->services['collectors'];
    }

    /**
     * Panel `config` nesnesinin deposu ([`03`] §3.1; A2 spec §5.6/§6.7).
     *
     * **Tek örnek:** bağlanma yanıtı yazar, aralık okuyan toplayıcılar ve `/config`
     * tazeleyicisi okur. İki örnek, birinin yazdığını diğerinin görmemesi demekti.
     *
     * @return AgentConfig
     */
    public function agentConfig()
    {
        return $this->once('agent_config', static function () {
            return new AgentConfig();
        });
    }

    /**
     * `GET /config` tazeleyicisi ([`03`] §3.6): 24 saatte bir + `429` sonrası.
     *
     * @return ConfigRefresher
     */
    public function configRefresher()
    {
        return $this->once('config_refresher', function () {
            return new ConfigRefresher($this->client(), $this->agentConfig(), $this->environment);
        });
    }

    /**
     * Snapshot bloklarının **paylaşılan** bayt bütçesi ([`03`] §12; A2 spec §5.5).
     *
     * Tek örnek olması şarttır: `413` sonrası `Heartbeat` bütçeyi `halve()` ile küçültür ve
     * bloğu yeniden toplar; koleksiyoncular ancak **aynı** örneği okursa küçülme etki eder.
     * Sınır şimdilik kanonik varsayılandır (2 MiB); Adım 8 panel `config`ini bağlar.
     *
     * @return BlockSizeBudget
     */
    public function snapshotBudget()
    {
        return $this->once('snapshot_budget', static function () {
            return new BlockSizeBudget();
        });
    }

    /**
     * @return Credentials
     */
    public function credentials()
    {
        return $this->once('credentials', static function () {
            return new Credentials();
        });
    }

    /**
     * Taşıma: panel kökü **saklanan kimlik bilgisinden** okunur.
     *
     * `WpTransport`a `$credentials->panelUrl()` verilir; `null` bırakılsaydı sınıf
     * `remotera_wp_panel_url` seçeneğine düşerdi — o seçeneği **hiçbir** kod yazmıyor,
     * yani istek boş bir adrese gider ve hata "ağ yok" gibi görünürdü.
     *
     * **`/connect` istisnası (F7):** bağlanma anında depo **tanım gereği boştur**, yani bu
     * taşımanın taban adresi de boştur. `Connect`, kullanıcının yazdığı **mutlak** adresi
     * istekle birlikte taşır (`Request::baseUrl()`) ve `WpTransport` onu taban adresin
     * önüne koyar. Başarılı bağlanmadan sonra depo dolduğu için sonraki **her** istek
     * saklanan adresten gider.
     *
     * @return TransportInterface
     */
    public function transport()
    {
        if ($this->transport !== null) {
            return $this->transport;
        }

        return $this->once('transport', function () {
            return new WpTransport($this->credentials()->panelUrl());
        });
    }

    /**
     * @return Client
     */
    public function client()
    {
        return $this->once('client', function () {
            return new Client($this->transport());
        });
    }

    /**
     * @return Outbox
     */
    public function outbox()
    {
        return $this->once('outbox', static function () {
            return new Outbox();
        });
    }

    /**
     * @return ForcedBlocks
     */
    public function forcedBlocks()
    {
        return $this->once('forced_blocks', static function () {
            return new ForcedBlocks();
        });
    }

    /**
     * @return ExecutionLog
     */
    public function executionLog()
    {
        return $this->once('execution_log', static function () {
            return new ExecutionLog();
        });
    }

    /**
     * @return HeartbeatState
     */
    public function heartbeatState()
    {
        return $this->once('heartbeat_state', static function () {
            return new HeartbeatState();
        });
    }

    /**
     * Panelin istediği **ilk taramanın** kalıcı işareti (**F9**, [`03`] §3.1).
     *
     * @return InitialSnapshot
     */
    public function initialSnapshot()
    {
        return $this->once('initial_snapshot', static function () {
            return new InitialSnapshot();
        });
    }

    /**
     * Kalp atışı döngüsü ([`03`] §9).
     *
     * **Komut kanalı buraya bağlanır:** panel komutları **yalnız** heartbeat yanıtında
     * teslim eder (§3.2), yani teslim edilen her yanıt işlenmelidir — yoksa komut panelin
     * TTL'i (15 dk) içinde hiç ulaşmaz ve sessizce `expired` olur. Dikiş **tembel bir
     * kapanış**tır: `CommandChannel` → `CommandRunner` → `Commands\Registry` → `Heartbeat`
     * zinciri dairesel olurdu, kapanış bu döngüyü kırar.
     *
     * @return Heartbeat
     */
    public function heartbeat()
    {
        return $this->once('heartbeat', function () {
            $bootstrap = $this;

            return new Heartbeat(
                $this->environment,
                $this->collectors(),
                $this->client(),
                $this->outbox(),
                new RetryPolicy(),
                // Saat sistem saatidir: `collected_at`/`next_attempt_at` **gerçek** zamana
                // bağlıdır (panel saat otoritesidir, ajan saatini düzeltmez).
                null,
                $this->sleep,
                $this->forcedBlocks(),
                null,
                static function (Response $response) use ($bootstrap) {
                    $bootstrap->commandChannel()->handle($response);
                },
                // `413` yolunda koleksiyoncularla **aynı** bütçe örneği paylaşılır.
                $this->snapshotBudget(),
                // `429` → `/config` tazelemesi işaretlenir ([`03`] §3.6).
                static function () use ($bootstrap) {
                    $bootstrap->configRefresher()->noteRateLimited();
                }
            );
        });
    }

    /**
     * Beyaz liste ([`03`] §8.1): A1'in **üç** komutu; genel amaçlı çalıştırıcı yok.
     *
     * @return Registry
     */
    public function commands()
    {
        return $this->once('commands', function () {
            /*
             * **Paket ayrımı (2026-11-20):** WordPress.org dizinine giden izleme sürümünde
             * yönetim komutları (güncelleme, yedek, sertleştirme, onarım) **pakette yoktur**;
             * orada yalnız okuma komutları kurulur. Tam ajanda kayıt `AdminRegistry`de yaşar.
             */
            if (! Features::hasRemoteAdministration()) {
                return Registry::withReadOnlyCommands(
                    $this->collectors(),
                    $this->heartbeat(),
                    $this->forcedBlocks()
                );
            }

            /*
             * A5 ([`05`] §3.4): beyaz liste **üç yerde birlikte** güncellenir. Komutlar
             * yalnız kompozisyon kökü gerçek bağımlılıkları verebiliyorsa kaydedilir;
             * veremiyorsa `not_whitelisted` **görünür** kalır (sessiz yarım yol yok).
             */
            return AdminRegistry::full(
                $this->collectors(),
                $this->heartbeat(),
                $this->forcedBlocks(),
                $this->a5Services(),
                $this->environment
            );
        });
    }

    /**
     * A5 komutlarının kompozisyon kökü — yollar ve kimlik WordPress'ten okunur.
     *
     * @return \Remotera\Agent\Backup\A5Services
     */
    public function a5Services()
    {
        return $this->once('a5_services', function () {
            $credentials = $this->credentials();
            $token = $credentials->token();
            $wpdb = isset($GLOBALS['wpdb']) ? $GLOBALS['wpdb'] : null;

            return new \Remotera\Agent\Backup\A5Services(
                defined('ABSPATH') ? rtrim((string) ABSPATH, '/') : '',
                defined('WP_CONTENT_DIR') ? (string) WP_CONTENT_DIR : '',
                $credentials->panelUrl() === null ? '' : (string) $credentials->panelUrl(),
                array(),
                $wpdb,
                $token === null ? '' : (string) $token
            );
        });
    }

    /**
     * @return CommandRunner
     */
    public function commandRunner()
    {
        return $this->once('command_runner', function () {
            return new CommandRunner($this->commands(), $this->executionLog());
        });
    }

    /**
     * @return CommandChannel
     */
    public function commandChannel()
    {
        return $this->once('command_channel', function () {
            return new CommandChannel(
                $this->client(),
                $this->commandRunner(),
                $this->credentials(),
                $this->heartbeat(),
                $this->heartbeatState()
            );
        });
    }

    /**
     * Çökme sonrası toparlanma (spec §5.8) — kompozisyon kökünde **tek** örnek.
     *
     * @return \Remotera\Agent\Update\UpdateRecovery
     */
    public function updateRecovery()
    {
        return $this->once('update_recovery', function () {
            return new \Remotera\Agent\Update\UpdateRecovery(
                new \Remotera\Agent\Update\StagingArchive(),
                \Remotera\Agent\Update\UpdateRecovery::OPTION,
                null,
                $this->agentConfig()
            );
        });
    }

    /**
     * @return Connect
     */
    public function connect()
    {
        return $this->once('connect', function () {
            return new Connect(
                $this->credentials(),
                $this->transport(),
                $this->outbox(),
                $this->environment,
                null,
                // Bağlanma yanıtındaki `config` saklanır ([`03`] §3.1).
                $this->agentConfig()
            );
        });
    }

    /**
     * @return SettingsPage
     */
    public function settingsPage()
    {
        return $this->once('settings_page', function () {
            return new SettingsPage(
                $this->credentials(),
                $this->connect(),
                $this->outbox(),
                $this->environment,
                $this->heartbeat(),
                $this->heartbeatState(),
                $this->initialSnapshot()
            );
        });
    }

    /**
     * Servisi **bir kez** kurar.
     *
     * @param string   $key
     * @param callable $factory
     * @return mixed
     */
    private function once($key, $factory)
    {
        if (! array_key_exists($key, $this->services)) {
            $this->services[$key] = call_user_func($factory);
        }

        return $this->services[$key];
    }
}
