<?php
declare(strict_types=1);

namespace Remotera\Agent;

use Remotera\Agent\Agent\Bootstrap;
use Remotera\Agent\Agent\Support\Environment;
use Remotera\Agent\Agent\Support\Limits;
use Remotera\Agent\Support\LegacyMigration;
use Throwable;

/**
 * Eklenti yaşam döngüsü — kanca ve cron kaydı ([`05`](../../docs/architecture/05-conventions.md) §8.3).
 *
 * **Cron olayı etkinleştirmede kurulur** (`activate`); ayrıca her istekteki `init` kapısı
 * **yalnız eksik olanı** tamamlar (F12). `wp_next_scheduled` kontrolü olmadan her istekte
 * kurmak olayı çoğaltırdı: `wp_schedule_event` aynı kancayı ikinci kez zamanlar ve görev
 * her turda **iki kez** çalışırdı. Aynı kapı, etkinleştirmenin iki kez çağrıldığı
 * durumlarda (ör. güncelleme sonrası) da çoğalmayı engeller.
 *
 * **İki görev** ([`03`] §3.2/§9):
 *
 *   - `CRON_HOOK` → kalp atışı (**5 dakikada bir**; panel `heartbeat.default_interval = 300`
 *     ve `stale_after = 600` bekler — F17).
 *   - `COMMAND_CRON_HOOK` → komut çekme (**5 dakikada bir**): panel komutları **yalnız**
 *     heartbeat yanıtında teslim ettiği için bir kalp atışı tetikler ve yanıttaki komutları
 *     yürütür. Görev saatlik kalsaydı 15 dakikalık komut TTL'i, komut ajana ulaşmadan dolar.
 *
 * Ayrıca `cron_schedules` süzgeciyle `HEARTBEAT_RECURRENCE` tekrarlaması **her istekte**
 * bildirilir: WP-Cron, olayı çalıştırırken tekrar adını bu tablodan çözer.
 *
 * **F12 — etkinleştirme isteğinde tekrarlama bilinmeli.** `wp_schedule_event()` yalnız
 * `wp_get_schedules()`in tanıdığı tekrarlamaları kurar; tanımadığında `false` döner.
 * Etkinleştirme isteğinde `plugins_loaded` **çoktan** geçmiştir, yani `boot()` hiç koşmaz
 * ve süzgeç kayıtlı olmaz. Bu yüzden `cron_schedules` kaydı `registerCronSchedules()`te
 * toplanır ve hem **eklenti dosyası yüklenirken** (`remotera-wp.php`), hem
 * `scheduleCronEvents()`in başında, hem de `boot()`ta çağrılır. Dönüş değeri **asla
 * atılmaz**: `false` görülürse log'lanır ve sonraki isteklerdeki korumalı `init` kapısı
 * olayı yeniden kurmayı dener.
 *
 * **Neden `boot()` içinde iş mantığı yok:** bu sınıf yalnız **kayıt** ve **hata sınırı**
 * yapar. Gerçek iş `Agent\` sınıflarındadır ve grafiği `Agent\Bootstrap` kurar; buraya
 * gömülen bir toplama döngüsü, test edilemeyen ve her istekte çalışan bir yol olurdu.
 *
 * **Hata sınırı:** cron geri çağrıları istisnayı **yutar ve log'lar**. WordPress
 * `do_action` içinden sızan bir istisna isteği yarıda keser; WP-Cron'da bu, o isteğe bağlı
 * **tüm** site cron'unun düşmesi demektir — ajanın kendi hatası siteyi vurmamalıdır.
 */
final class Plugin
{
    /**
     * Kalp atışı kancası. Ad, panelin tanıdığı **kanonik** bir kimlik değildir (panel bu
     * kancayı görmez) — yalnız eklenti içinde benzersizdir.
     */
    public const CRON_HOOK = 'remotera_wp_heartbeat';

    /**
     * Komut çekme kancası ([`03`] §3.2: panel komutları heartbeat yanıtında teslim eder).
     */
    public const COMMAND_CRON_HOOK = 'remotera_wp_command_poll';

    /**
     * Kalp atışı turunun **özel** WordPress tekrarlaması.
     *
     * Panel sözleşmesi `config/remotera.php` → `heartbeat.default_interval = 300`,
     * `stale_after = 600`dır: nabız 300 sn'de bir gelmezse site 10 dakika sonra `stale`
     * olur. WordPress'in hazır tekrarlamalarında 5 dakika **yoktur** (`hourly`,
     * `twicedaily`, `daily`, `weekly`); `hourly` kurmak, her saatin ~50 dakikasını `stale`
     * geçirmek demekti (canlı sitede ölçüldü: `2026-10-16 15:40:01 online → stale`).
     */
    public const HEARTBEAT_RECURRENCE = 'remotera_wp_five_minutes';

    /**
     * Komut çekme turunun tekrarlaması — kalp atışıyla **aynı** 300 sn'lik aralığı paylaşır.
     *
     * Komut TTL'i **900 sn**dir ([`03`] §8.3) ve panel komutları **yalnız** heartbeat
     * yanıtında teslim eder (§3.2); 900 sn'den uzun bir çekme turu, trafiği az bir sitede
     * komutun ajana ulaşmadan `expired` olması demekti. İki tur aynı takvimi kullandığı için
     * tek bir `cron_schedules` girdisi yeterlidir.
     */
    public const COMMAND_RECURRENCE = self::HEARTBEAT_RECURRENCE;

    /**
     * İşlediğimiz POST eylemleri — `SettingsPage::handlePost`in **kabul ettiği** küme.
     *
     * Kopyalanmış üç dize, yabancı bir `remotera_action` POST'unda `check_admin_referer`ı
     * (ve dolayısıyla `wp_die`ı) çalıştırmamak içindir: başka bir eklentinin formunu
     * "güvenlik doğrulaması başarısız" ile öldürmek kabul edilemez.
     *
     * @var list<string>
     */
    private static $adminActions = array('save', 'disconnect', 'collect', 'preferences');

    /** @var Environment */
    private $environment;

    /** @var Bootstrap|null Tembel: her sayfa yüklemesinde grafiği kurmamak için. */
    private $bootstrap;

    /** @var callable|null `function (string $message): void` */
    private $logger;

    /**
     * @param Environment   $environment
     * @param Bootstrap|null $bootstrap Test/CLI dikişi
     * @param callable|null  $logger    `function (string $message): void`
     */
    public function __construct(Environment $environment, Bootstrap $bootstrap = null, $logger = null)
    {
        $this->environment = $environment;
        $this->bootstrap = $bootstrap;
        $this->logger = $logger;
    }

    /**
     * Kancaları kaydeder. WordPress fonksiyonları yoksa **sessizce** döner: sınıf CLI
     * testlerinde de yüklenir.
     */
    public function boot()
    {
        if (! function_exists('add_action')) {
            return;
        }

        add_action(self::CRON_HOOK, array($this, 'runHeartbeat'));
        add_action(self::COMMAND_CRON_HOOK, array($this, 'runCommandPoll'));
        // **F12 — korumalı yeniden deneme:** `wp_schedule_event()` bir istekte `false`
        // döndüyse olay eksik kalır; `init` her istekte koşar ve `wp_next_scheduled` kapısı
        // sayesinde yalnız eksik olanı kurar (asla çoğaltmaz).
        add_action('init', array($this, 'scheduleCronEvents'));
        /*
         * §9.4 **istek tetikli yedek yol**: WP-Cron bir arka plan servisi değildir;
         * trafiği olmayan sitede olaylar birikir ve ajan hiç konuşmaz. `shutdown`
         * kancası, kimlik bağlıyken ve aralık geçmişken bir tur çalıştırır.
         */
        add_action('shutdown', array($this, 'maybeRunRequestHeartbeat'), 99);
        add_action('admin_menu', array($this, 'registerAdminMenu'));
        /*
         * Eklenti satırında **Ayarlar** ve **Dokümanlar ve sözleşmeler** bağlantıları.
         * Ürün sayfası ve hukuki belgeler tek adreste durur ([`Links`]); kullanıcı
         * WordPress.org'dan kurduktan sonra sözleşmelere **ekranın içinden** ulaşabilmeli.
         * `plugin_basename()` yoksa (WP dışı CLI testleri) filtre **kaydedilmez**.
         */
        if (function_exists('plugin_basename') && defined('REMOTERA_WP_FILE')) {
            add_filter(
                'plugin_action_links_'.plugin_basename(REMOTERA_WP_FILE),
                array('\Remotera\Agent\Admin\Links', 'actionLinks')
            );
        }
        /*
         * **Sertleştirme düzeltmeleri (2026-11-20).** `hardening.apply` artık `mu-plugins`
         * altına dosya yazmaz (WordPress.org incelemesi bunu reddediyor); yalnız
         * `wp_options` işareti bırakır. Süzgeç her istekte burada bağlanır; işaret yoksa
         * tek bir `get_option` okuması dışında hiçbir maliyet yoktur.
         *
         * Anahtar `Hardening\FixRegistry::optionName('xmlrpc')` ile aynıdır; izleme
         * sürümünde `FixRegistry` pakette olmadığı için ad burada **sabit** yazılır.
         */
        if (function_exists('get_option') && function_exists('add_filter')
            && (int) get_option('remotera_wp_fix_xmlrpc', 0) === 1) {
            add_filter('xmlrpc_enabled', '__return_false');
        }

        add_action('admin_init', array($this, 'handleAdminPost'));
        /*
         * 1.1.x'ten yükseltme bilgi notu. Yalnız göç sırasında eski eklenti kapatıldıysa
         * ve yalnız bir kez gösterilir (`maybeRenderNotice` bayrağı okur ve siler).
         */
        add_action('admin_notices', array(LegacyMigration::class, 'maybeRenderNotice'));
        // Özel tekrarlama **her istekte** bildirilir: WP-Cron, olayı çalıştırırken tekrar
        // adını bu tablodan çözer; yalnız etkinleştirmede kaydetmek, olayı "bilinmeyen
        // tekrarlama" ile düşürürdü.
        self::registerCronSchedules();
    }

    /**
     * `cron_schedules` süzgecini kaydeder (**idempotent**, F12).
     *
     * WordPress aynı geri çağrıyı aynı öncelikte **bir kez** tutar; bu yüzden üç ayrı
     * yerden (eklenti dosyası, `boot()`, `scheduleCronEvents()`) çağrılması süzgeci
     * çoğaltmaz. Kayıt **dosya yüklenirken** yapıldığı için etkinleştirme isteğinde de
     * (`plugins_loaded` geçmişken) tekrarlama bilinir.
     *
     * @return void
     */
    public static function registerCronSchedules()
    {
        if (! function_exists('add_filter')) {
            return;
        }

        add_filter('cron_schedules', array(__CLASS__, 'addCronSchedules'));
    }

    /**
     * `cron_schedules` süzgeci: **5 dakikalık** komut çekme tekrarlamasını ekler.
     *
     * Girdinin **saf** fonksiyonudur (durum tutmaz), bu yüzden `static`tir: hem eklenti
     * dosyasından hem `boot()`tan hem de etkinleştirme yolundan aynı geri çağrı kaydedilir.
     *
     * @param mixed $schedules
     * @return array<string, mixed>
     */
    public static function addCronSchedules($schedules)
    {
        $schedules = is_array($schedules) ? $schedules : array();

        $schedules[self::HEARTBEAT_RECURRENCE] = array(
            'interval' => Limits::HEARTBEAT_INTERVAL_SECONDS,
            'display' => __('Every 5 minutes', 'remotera'),
        );

        return $schedules;
    }

    /**
     * Etkinleştirme: zamanlanmış olayları **bir kez** kurar ve gerekli seçenekleri yazar.
     *
     * **F12:** etkinleştirme isteğinde `plugins_loaded` çoktan geçmiştir; yani `boot()`
     * bu istekte koşmaz. İş `scheduleCronEvents()`e devredilir: o metot özel tekrarlamayı
     * **kendisi** bildirir, `wp_schedule_event()`in dönüş değerini **okur** ve `false`
     * gördüğünde log'lar. Loglama test edilebilir bir dikiş (`$logger`) üzerinden
     * yapıldığı için burada bir örnek kurulur; WordPress cron API'sinden başka durum yoktur.
     */
    public static function activate()
    {
        /*
         * Göç burada **çağrılmaz**: 1.1.x ayarlarının taşınması `plugins_loaded`
         * (öncelik 1) üzerinden ilk istekte olur. Etkinleştirme isteğinde
         * `plugins_loaded` çoktan geçmiştir; burada çalıştırmak, aynı işi iki farklı
         * yaşam döngüsünde tutmak ve her ikisini de test etmek demekti. Eski eklentinin
         * kapatılması da göçün parçasıdır (yalnız yönetim isteğinde).
         */
        $plugin = new self(new Environment());
        $plugin->scheduleCronEvents();
    }

    /**
     * Zamanlanmış olayları kurar; **yalnız eksik ya da yanlış tekrarlamalı** olanları (F12, F17).
     *
     * Etkinleştirmede bir kez, ayrıca `init` kancasıyla **her istekte** çağrılır. Üç kapı
     * vardır:
     *
     *   1. `wp_next_scheduled($hook) !== false` **ve** olayın tekrarlaması doğruysa
     *      **dokunulmaz** (`wp_schedule_event` aynı kancayı ikinci kez zamanlar ve görev her
     *      turda iki kez koşardı).
     *   2. **F17 — yanlış tekrarlama göçü:** olay kurulu ama tekrarlaması beklenenden farklıysa
     *      (ör. düzeltme öncesinde kurulmuş `hourly` kalp atışı), `wp_next_scheduled` kapısı
     *      onu sonsuza dek yerinde tutardı ve kadans düzeltmesi sahada **hiç** etkili olmazdı.
     *      Olay önce **temizlenir** (çoğalma olmasın), sonra doğru tekrarlamayla kurulur.
     *   3. `wp_schedule_event()` `false` dönerse hata **log'lanır** ve sonraki istekte yeniden
     *      denenir. Dönüş değerini atmak, F12'yi görünmez yapan şeydi.
     *
     * **Kalp atışı 5 dakikada bir kurulur** (`HEARTBEAT_RECURRENCE`): panel sözleşmesi
     * `heartbeat.default_interval = 300`, `stale_after = 600`dır (`config/remotera.php`).
     * `hourly` kurmak, siteyi her saatin ~50 dakikasında `stale` gösterirdi (canlı sitede
     * ölçüldü: `2026-10-16 15:40:01 online → stale`). Kadans **gerçek aralığı** verir; karar
     * yine `Heartbeat::isDue` vade kapısındadır (daha sık tetiklenmek fazladan istek atmaz).
     *
     * **Komut çekme de 5 dakikada bir kurulur** (`COMMAND_RECURRENCE`): komut TTL'i 900
     * sn'dir ve görev saatlik kalırsa trafiği az bir sitede komut ajana ulaşmadan
     * `expired` olur ([`03`] §8.3). İki tur aynı takvimi paylaşır.
     *
     * @return void
     */
    public function scheduleCronEvents()
    {
        if (! function_exists('wp_next_scheduled') || ! function_exists('wp_schedule_event')) {
            return;
        }

        // Etkinleştirme isteğinde `plugins_loaded` geçmiş olabilir: tekrarlamayı burada
        // **açıkça** bildir; `wp_schedule_event()` onu ancak böyle tanır (F12).
        self::registerCronSchedules();

        $recurrences = array(self::CRON_HOOK => self::HEARTBEAT_RECURRENCE, self::COMMAND_CRON_HOOK => self::COMMAND_RECURRENCE);
        $offset = 1;

        foreach ($recurrences as $hook => $recurrence) {
            if (wp_next_scheduled($hook) !== false) {
                if (! $this->hasWrongRecurrence($hook, $recurrence)) {
                    continue;
                }

                // Yanlış tekrarlama: önce temizle, sonra doğru takvimle kur (F17).
                if (function_exists('wp_clear_scheduled_hook')) {
                    wp_clear_scheduled_hook($hook);
                }
            }

            // İlk çalıştırma **hemen** değil: etkinleştirme anında panel isteği atmak,
            // kullanıcıyı eklenti etkinleştirme ekranında bekletirdi.
            $scheduled = wp_schedule_event(time() + 60 * $offset, $recurrence, $hook);
            $offset++;

            if ($scheduled === false) {
                $this->reportSchedulingFailure($hook, $recurrence);
            }
        }
    }

    /**
     * Kurulu olayın tekrarlaması beklenenden **farklı** mı (F17).
     *
     * `wp_get_scheduled_event()` yoksa (çok eski WordPress ya da CLI test bağlamı) `false`
     * döner: durum **bilinmiyorken** kurulu olaya dokunulmaz — mevcut kapı davranışı korunur.
     *
     * **Bozuk kayıt = yanlış kayıt.** `schedule` alanı `null`/boş/`false` ise (tek-seferlik
     * olaya dönüşmüş ya da bozulmuş kayıt) bu "bilinmiyor" değil **bozuk**tur: bizim
     * kancamızın tekrarlaması beklenen addan **farklıdır**, o yüzden göç edilir. Aksi hâlde
     * `isset()` kapısı (`null`da `false`) bozuk olayı sonsuza dek yerinde tutardı ve kadans
     * düzeltmesi o sitelerde hiç etkili olmazdı — kapı yalnız **alan hiç yokken** susar.
     *
     * @param string $hook
     * @param string $recurrence
     * @return bool
     */
    private function hasWrongRecurrence($hook, $recurrence)
    {
        if (! function_exists('wp_get_scheduled_event')) {
            return false;
        }

        $event = wp_get_scheduled_event($hook);

        if (! is_object($event)) {
            return false;
        }

        $schedule = property_exists($event, 'schedule') ? $event->schedule : null;

        return (string) $schedule !== (string) $recurrence;
    }

    /**
     * Devre dışı bırakma: zamanlanmış olayları **kaldırır**.
     *
     * Kaldırılmasaydı, eklenti silindikten sonra WordPress kancayı çağırmaya devam eder ve
     * tanımsız bir geri çağırma hatası üretirdi.
     */
    public static function deactivate()
    {
        if (! function_exists('wp_clear_scheduled_hook')) {
            return;
        }

        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_clear_scheduled_hook(self::COMMAND_CRON_HOOK);
    }

    /**
     * Cron geri çağrısı: bir kalp atışı turu ([`03`] §9).
     *
     * Durum (`last_sent_at` + blok başına `last_collected`) **`wp_options`tan** okunur ve
     * güncellenmiş hâli geri yazılır; depolamanın yeri burasıdır, `Heartbeat` saftır.
     *
     * **Bağlantı yoksa hiçbir şey yapılmaz:** token olmadan istek atmak, boş bir adrese
     * gitmek ve hatayı "ağ hatası" gibi göstermek olurdu.
     *
     * @param int|null $now Test/CLI enjeksiyonu; `null` → sistem saati.
     * @return void
     */
    /** İstek tetikli turun kilidi (`wp_options`, `autoload = no`). */
    const REQUEST_HB_LOCK = 'remotera_wp_hb_lock';

    /** Kilit ömrü: kilitli tur çökerse 60 sn sonra yeniden denenebilir. */
    const REQUEST_HB_LOCK_TTL = 60;

    /** Kaç kez istek tetikli tur çalıştı — operatör "cron mu, istek mi" sorusunu görsün. */
    const REQUEST_HB_COUNTER = 'remotera_wp_requests_triggered';

    /**
     * §9.4 — istek tetikli yedek yol.
     *
     * **Neden:** WP-Cron her istekte `wp-cron.php`'ye loopback atarak "çalışır"; trafiği
     * olmayan sitede olaylar birikir, kalp atışı hiç gitmez ve panel siteyi `stale` görür.
     * Kullanıcı `DISABLE_WP_CRON` açtığında da aynı sessizlik olur (sahada ölçüldü:
     * 2026-11-05).
     *
     * **Sınırlar (bilinçli):** yalnız bağlıysa ve aralık geçtiyse; tur başına tek deneme
     * (atomik `add_option` kilidi); `WP_ENVIRONMENT_TYPE=local` ise hiç; yanıt istemciye
     * **önce** gönderilir (`fastcgi_finish_request` / LSAPI eşdeğeri).
     *
     * **Protokol değişmez:** aynı `/heartbeat` ucu, aynı imza.
     *
     * @return void
     */
    public function maybeRunRequestHeartbeat()
    {
        if (defined('WP_ENVIRONMENT_TYPE') && constant('WP_ENVIRONMENT_TYPE') === 'local') {
            return;
        }

        try {
            $bootstrap = $this->bootstrap();

            if (! $bootstrap->credentials()->isConnected()) {
                return;
            }

            $interval = (int) $bootstrap->agentConfig()->intervalFor('heartbeat');
            $interval = $interval > 0 ? $interval : 300;
            $last = (int) get_option('remotera_wp_last_sent_at', 0);

            if ($last > 0 && (time() - $last) < $interval) {
                return;
            }

            if (! $this->acquireRequestLock()) {
                return;
            }

            // Yanıtı **önce** gönder: ziyaretçi ajanın turunu beklemesin.
            $this->finishRequest();

            $this->runHeartbeat();

            update_option(self::REQUEST_HB_COUNTER, (int) get_option(self::REQUEST_HB_COUNTER, 0) + 1, false);
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }
    }

    /**
     * Atomik kilit: `add_option` aynı anahtar varsa `false` döner. Ölü kilit (60 sn)
     * yeniden sahiplenilir; aksi hâlde bir çökme yedek yolu kalıcı olarak kapatırdı.
     *
     * @return bool
     */
    private function acquireRequestLock()
    {
        $now = time();

        if (add_option(self::REQUEST_HB_LOCK, $now, '', 'no')) {
            return true;
        }

        $held = (int) get_option(self::REQUEST_HB_LOCK, 0);

        if ($held > 0 && ($now - $held) < self::REQUEST_HB_LOCK_TTL) {
            return false;
        }

        update_option(self::REQUEST_HB_LOCK, $now, false);

        return true;
    }

    /**
     * Yanıtı istemciye gönderir, betiği sürdürür. Desteklenmiyorsa hiçbir şey yapmaz.
     *
     * @return void
     */
    private function finishRequest()
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();

            return;
        }

        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }

    public function runHeartbeat($now = null)
    {
        // **Bekçi önce çalışır:** yarım kalmış bir güncelleme varsa site, heartbeat
        // göndermeden önce toparlanır (spec §5.8). Sıra bağlayıcıdır: toparlanma sonucu
        // aynı turda bildirilebilir.
        $this->recoverUpdates($now);

        try {
            $bootstrap = $this->bootstrap();

            if (! $bootstrap->credentials()->isConnected()) {
                return;
            }

            // Aralıkların tek doğruluk kaynağı panel `config`idir ([`03`] §3.1): 24 saat
            // geçtiyse ya da bir `429` işaretlediyse `GET /config` sorulur. Kendi kendini
            // kapılar; başarısız olursa **kayıtlı** yapılandırma korunur.
            $bootstrap->configRefresher()->maybeRefresh($now);

            $this->sendPendingInitialSnapshot($bootstrap, $now);

            $state = $bootstrap->heartbeatState()->load();
            $result = $bootstrap->heartbeat()->tick($state, $now);

            $bootstrap->heartbeatState()->save($result['state']);
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }
    }

    /**
     * Cron geri çağrısı: komut kanalı turu ([`03`] §3.2/§8).
     *
     * Panel komutları yalnız heartbeat yanıtında teslim ettiği için bu tur bir kalp atışı
     * tetikler; yanıttaki komutlar `CommandRunner`dan (beyaz liste + imza + TTL + replay)
     * geçer ve sonuçları panele bildirilir. Yürütme **kalp atışı yanıtına bağlıdır**:
     * ayrı bir çekme ucu yoktur.
     *
     * @param int|null $now
     * @return void
     */
    public function runCommandPoll($now = null)
    {
        try {
            $bootstrap = $this->bootstrap();

            // Panelin istediği ilk tarama **burada** gönderilir (F9): komut çekme turu en sık
            // çalışan turdur (5 dk), yani ilk tarama en kısa sürede panele ulaşır.
            $this->sendPendingInitialSnapshot($bootstrap, $now);

            $bootstrap->commandChannel()->poll($now);
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }
    }

    /**
     * Çökme sonrası toparlanma turu (spec §5.8).
     *
     * **Hata sınırı aynıdır** (bkz. cron geri çağrıları): toparlanmadaki bir istisna
     * heartbeat'i düşürmemelidir — siteyi ayakta tutan şey kalp atışıdır, geri yükleme
     * değil. İstisna yutulur ve **log'lanır**.
     *
     * @param int|null $now
     * @return void
     */
    private function recoverUpdates($now = null)
    {
        // İzleme sürümünde güncelleme motoru **pakette yoktur**; bu tur hiçbir şey yapmaz.
        if (! \Remotera\Agent\Support\Features::hasUpdates()) {
            return;
        }

        try {
            $bootstrap = $this->bootstrap();
            $recovery = $bootstrap->updateRecovery();

            $recovery->run();

            $pending = $recovery->consumePendingResult();

            if ($pending !== null) {
                $bootstrap->commandChannel()->reportRecovery($pending);
            }
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }
    }

    /**
     * `initial_snapshot_required` nedeniyle bekleyen ilk taramayı yollar (**F9**).
     *
     * **Admin isteğinde değil, zamanlanmış turda:** tarama pahalıdır (bütçeli dizin
     * dolaşması); kullanıcının form POST'unu bekletmek yanlış olurdu. Bayrak
     * `SettingsPage::handlePost('save')` tarafından yazılır.
     *
     * **Yerel ortam kapısı burada da geçerlidir** ([`03`] §9.3): kazara bir geliştirme
     * sitesinin üretim paneline tam tarama basması engellenir. Bayrak **silinmez**, yani
     * site üretime alındığında tarama kendiliğinden gider.
     *
     * @param Bootstrap $bootstrap
     * @param int|null  $now
     * @return void
     */
    private function sendPendingInitialSnapshot(Bootstrap $bootstrap, $now = null)
    {
        if (! $bootstrap->credentials()->isConnected()) {
            return;
        }

        $sending = $bootstrap->heartbeat()->sendingState();

        if ($sending['disabled']) {
            return;
        }

        $bootstrap->initialSnapshot()->send($bootstrap->commands(), $bootstrap->collectors(), $now);
    }

    /**
     * Ayar ekranını kaydeder (`manage_options` kapısı ekranın kendisindedir).
     *
     * @return void
     */
    public function registerAdminMenu()
    {
        $this->bootstrap()->settingsPage()->register();
    }

    /**
     * Ayar ekranının POST'unu işler ([`04`] §5).
     *
     * Yalnız **kendi** eylemlerimiz için çağrılır ([`$adminActions`]): yabancı bir POST'ta
     * nonce doğrulaması çalıştırmak, başka bir eklentinin formunu `wp_die` ile öldürürdü.
     *
     * **Sonuç atılmaz (F8):** `handlePost()`in dönüş değeri ekrana verilir. Atıldığında
     * başarılı ve başarısız bağlanma **ayırt edilemiyordu** — kullanıcı için "hiçbir şey
     * olmadı" görüntüsü doğuyordu.
     *
     * @return void
     */
    public function handleAdminPost()
    {
        if (! function_exists('wp_verify_nonce') || ! function_exists('wp_unslash')) {
            return;
        }

        /*
         * **Nonce kapısı en başta (2026-11-20).** Önceki sürüm "bizim formumuz mu" sorusunu
         * nonce'tan önce soruyordu; Plugin Check bunu "nonce'suz form verisi işleme" olarak
         * işaretledi ve satır içi `phpcs:ignore` bu taramada etkisiz kaldı. Artık doğrulama
         * ilk kapıdır: yabancı bir formun nonce'ı bu eyleme uymaz, `wp_verify_nonce()`
         * `false` döner ve istek **sessizce** yok sayılır — `wp_die` yok, yani başka bir
         * eklentinin formu öldürülmez (tasarımın asıl amacı korunur).
         */
        if (! wp_verify_nonce(
            isset($_POST['_wpnonce']) ? (string) wp_unslash($_POST['_wpnonce']) : '',
            \Remotera\Agent\Admin\SettingsPage::ACTION
        )) {
            return;
        }

        if (! isset($_POST['remotera_action'])) {
            return;
        }

        $action = is_string($_POST['remotera_action']) ? (string) $_POST['remotera_action'] : '';

        if (function_exists('sanitize_key')) {
            $action = sanitize_key(wp_unslash($action));
        }

        if (! in_array($action, self::$adminActions, true)) {
            return;
        }

        try {
            // Süper küreseller **slash'lenmiş** gelir; ters slash'ları temizlemeden okumak,
            // token'ı bozup "bağlanamadı" hatası üretebilir.
            $post = wp_unslash($_POST);

            $page = $this->bootstrap()->settingsPage();

            // Dönüş değeri **okunur** ve ekranda gösterilmek üzere saklanır (F8).
            $page->recordResult($page->handlePost(is_array($post) ? $post : array()));
        } catch (Throwable $exception) {
            $this->reportFailure($exception);
        }
    }

    /**
     * Grafiği döner (tembel, bir kez).
     *
     * @return Bootstrap
     */
    private function bootstrap()
    {
        if ($this->bootstrap === null) {
            $this->bootstrap = new Bootstrap($this->environment);
        }

        return $this->bootstrap;
    }

    /**
     * WP-Cron'a istisna sızdırmaz: **log'lar** ([`03`] §9.2 "durmuş ajan görünür olmalı").
     *
     * Mesaj sınırlıdır ve **sır taşımaz**: sınıf adı + istisna metni (kırpılmış). Yığın
     * izi yazılmaz — log'lar paylaşımlı hosting'te dosya yollarını taşıyabilir.
     *
     * @param Throwable $exception
     * @return void
     */
    private function reportFailure(Throwable $exception)
    {
        $message = 'remotera-wp: '.get_class($exception).': ';

        if (function_exists('mb_substr')) {
            $message .= mb_substr($exception->getMessage(), 0, 200);
        } else {
            $message .= substr($exception->getMessage(), 0, 200);
        }

        $this->log($message);
    }

    /**
     * `wp_schedule_event()` `false` döndüğünde hatayı **görünür** kılar (F12).
     *
     * Sessiz başarısızlık tam olarak bu kusuru görünmez yapan şeydi: dönüş değeri
     * atıldığı için olay hiç kurulmamış olsa bile hiçbir iz kalmıyordu. Mesaj kancayı ve
     * tekrarlamayı söyler; `error_log()` WordPress'te `WP_DEBUG_LOG` ile
     * `wp-content/debug.log`a düşer. Olay kurulamadığı sürece sonraki isteklerde yeniden
     * log'lanır — **tekrarlayan kayıt bilinçlidir**, kalıcı bir yapılandırma hatasının
     * görünmemesindense gürültülü olması yeğdir.
     *
     * @param string $hook
     * @param string $recurrence
     * @return void
     */
    private function reportSchedulingFailure($hook, $recurrence)
    {
        $this->log(
            'remotera-agent: wp_schedule_event() returned false for '.$hook.
            ' ('.$recurrence.'); the event was not scheduled and will be retried on the next request.'
        );
    }

    /**
     * Enjekte edilen logger varsa ona, yoksa `error_log()`a yazar.
     *
     * @param string $message
     * @return void
     */
    private function log($message)
    {
        if (is_callable($this->logger)) {
            call_user_func($this->logger, $message);

            return;
        }

        if (function_exists('error_log')) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Bu bir hata ayıklama izi değil, cron geri çağrısı hata sınırının **tek** günlük çıkışıdır; sessiz ölümü görünür kılar.
            error_log($message);
        }
    }
}
