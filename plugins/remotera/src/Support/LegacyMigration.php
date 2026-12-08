<?php
declare(strict_types=1);

namespace Remotera\Agent\Support;

/**
 * Eski "remotera Agent" kurulumundan "Remotera"ya geçiş.
 *
 * Eklenti 1.2.0'da slug, text domain ve seçenek önekini değiştirdi. Sahadaki kurulumlar
 * (1.1.x) token'ı `remotera_agent_credentials`, panel adresini `remotera_agent_config`
 * altında tutuyor; bunlar taşınmazsa kullanıcı yeni eklentiyi kurduğunda **bağlantıyı
 * kaybeder** ve panelde ikinci bir site kaydı açmak zorunda kalır.
 *
 * Üç iş yapılır ve hepsi **idempotenttir**:
 *
 *   1. Yeni anahtar boşsa eski değer kopyalanır. Eski anahtar **silinmez**: kullanıcı
 *      eski sürüme dönerse ayarları yerinde bulur; `uninstall.php` ikisini birlikte siler.
 *   2. Eski cron olayları temizlenir. Aksi hâlde eski eklenti pasifken bile WordPress
 *      zamanlanmış `remotera_agent_heartbeat` olayını çalıştırmaya devam eder ve sınıf
 *      bulunamadığı için sessizce ölür — ya da iki eklenti de aktifse çift nabız atılır.
 *   3. Eski eklenti hâlâ aktifse **yalnız etkinleştirme anında** devre dışı bırakılır;
 *      iki ajan aynı token'la aynı siteyi iki kez raporlamamalıdır. Bu, bir başka
 *      eklentinin rızası olmadan kapatılması değildir: aynı ürünün eski sürümüdür.
 *
 * Göç bir kez koşar (`remotera_wp_legacy_migrated`). Bayrak yazılmadan önce her adım
 * tekrar çalıştırılabilir olduğundan yarıda kalan bir istek veri bozmaz.
 */
final class LegacyMigration
{
    /** Göçün tamamlandığını işaretleyen seçenek. */
    const FLAG = 'remotera_wp_legacy_migrated';

    /** 1.2.0 öncesi seçenek öneki. */
    const OLD_PREFIX = 'remotera_agent_';

    /** 1.2.0 ve sonrası seçenek öneki. */
    const NEW_PREFIX = 'remotera_wp_';

    /** Eski eklentinin bilinen giriş dosyası (paket her zaman bu klasör adıyla kurulur). */
    const LEGACY_PLUGIN = 'remotera-agent/remotera-agent.php';

    /** "Eski eklenti kapatıldı" bilgi notunun gösterileceği seçenek. */
    const NOTICE_OPTION = 'remotera_wp_legacy_notice';

    /**
     * Taşınacak seçenekler — sıra önemsizdir, hepsi bağımsızdır.
     *
     * @var list<string>
     */
    private static $keys = array(
        'config',
        'credentials',
        'outbox',
        'execution_log',
        'forced_blocks',
        'last_collected',
        'last_sent_at',
        'initial_snapshot_pending',
        'delete_data',
    );

    /**
     * Göçü çalıştırır. WordPress dışında (test/CLI) sessizce döner.
     *
     * @return void
     */
    public static function run()
    {
        if (! function_exists('get_option') || ! function_exists('add_option')) {
            return;
        }

        if (get_option(self::FLAG) !== false) {
            return;
        }

        foreach (self::$keys as $key) {
            $value = get_option(self::OLD_PREFIX.$key, self::missing());

            if ($value === self::missing()) {
                continue;
            }

            // Yeni anahtar zaten doluysa **üzerine yazılmaz**: kullanıcı yeni eklentide
            // yeniden bağlanmışsa o token eski token'dan daha günceldir.
            if (get_option(self::NEW_PREFIX.$key, self::missing()) !== self::missing()) {
                continue;
            }

            add_option(self::NEW_PREFIX.$key, $value, '', 'no');
        }

        self::clearLegacyCron();

        if (function_exists('delete_transient')) {
            delete_transient('remotera_agent_hb_lock');
            delete_transient('remotera_agent_requests_triggered');
        }

        /*
         * Eski eklenti **yalnız yönetim isteğinde** kapatılır: ön yüzde etkin eklenti
         * listesini değiştirmek, kullanıcının hiç görmediği bir istekte durum değiştirmek
         * olurdu. Yönetim isteği değilse bayrak yazılmaz; göç bir sonraki yönetim
         * isteğinde tekrar denenir (adımlar idempotenttir).
         */
        if (self::legacyPluginActive()) {
            if (! function_exists('is_admin') || ! is_admin()) {
                return;
            }

            self::deactivateLegacyPlugin();
        }

        update_option(self::FLAG, defined('REMOTERA_WP_VERSION') ? REMOTERA_WP_VERSION : '1.2.0', false);
    }

    /**
     * Eski eklenti aktifse kapatır. **Yalnız etkinleştirmede** çağrılır.
     *
     * @return bool Kapatıldıysa `true`.
     */
    public static function deactivateLegacyPlugin()
    {
        if (! self::legacyPluginActive()) {
            return false;
        }

        if (! function_exists('deactivate_plugins')) {
            $plugin_api = defined('ABSPATH') ? ABSPATH.'wp-admin/includes/plugin.php' : '';

            if ($plugin_api === '' || ! is_file($plugin_api)) {
                return false;
            }

            require_once $plugin_api;
        }

        if (! function_exists('deactivate_plugins')) {
            return false;
        }

        deactivate_plugins(self::LEGACY_PLUGIN, true);

        if (function_exists('update_option')) {
            update_option(self::NOTICE_OPTION, '1', false);
        }

        return true;
    }

    /**
     * Eski eklenti hâlâ aktif mi? (`is_plugin_active` ön yüzde yüklü olmayabilir.)
     *
     * @return bool
     */
    public static function legacyPluginActive()
    {
        if (! function_exists('is_plugin_active')) {
            $plugin_api = defined('ABSPATH') ? ABSPATH.'wp-admin/includes/plugin.php' : '';

            if ($plugin_api === '' || ! is_file($plugin_api)) {
                return false;
            }

            require_once $plugin_api;
        }

        return function_exists('is_plugin_active') && is_plugin_active(self::LEGACY_PLUGIN);
    }

    /**
     * Bir kez gösterilecek bilgi notu: eklenti kendi kendine kapanmadıysa kullanıcı
     * neden iki tane "Remotera" gördüğünü anlamalı.
     *
     * @return void
     */
    public static function maybeRenderNotice()
    {
        if (! function_exists('get_option') || get_option(self::NOTICE_OPTION) !== '1') {
            return;
        }

        if (function_exists('current_user_can') && ! current_user_can('activate_plugins')) {
            return;
        }

        if (function_exists('delete_option')) {
            delete_option(self::NOTICE_OPTION);
        }

        echo '<div class="notice notice-info is-dismissible"><p>'
            .esc_html__(
                'Remotera replaced the previous Remotera Agent plugin and kept its connection settings. The old plugin was deactivated so your site is not reported twice.',
                'remotera'
            )
            .'</p></div>';
    }

    /**
     * Eski cron olaylarını temizler.
     *
     * @return void
     */
    private static function clearLegacyCron()
    {
        if (! function_exists('wp_clear_scheduled_hook')) {
            return;
        }

        wp_clear_scheduled_hook('remotera_agent_heartbeat');
        wp_clear_scheduled_hook('remotera_agent_command_poll');
    }

    /**
     * "Seçenek yok" ile "değeri `false`" ayrımı için benzersiz bir nöbetçi.
     *
     * `get_option($key, null)` bir gün `false` kaydedilmiş bir seçenekle karışırdı:
     * `remotera_agent_delete_data` gerçekten `false` olabilir ve o durumda da taşınmalıdır.
     *
     * @return object
     */
    private static function missing()
    {
        static $sentinel = null;

        if ($sentinel === null) {
            $sentinel = new \stdClass();
        }

        return $sentinel;
    }
}
