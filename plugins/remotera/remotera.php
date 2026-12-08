<?php
declare(strict_types=1);
/**
 * Plugin Name:       Remotera
 * Plugin URI:        https://remotera.uk/solutions/remotera-wp/
 * Description:       Connects this site to your Remotera panel and pushes signed health, inventory and update data. The panel never connects back to your site.
 * Version:           1.3.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Remotera
 * Author URI:        https://remotera.uk/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       remotera
 *
 * **PHP 7.4 tabanı bağlayıcıdır** ([`AGENTS.md`] §Zorunlu kurallar 3): bu dosyada ve
 * `src/` altında PHP 8 sözdizimi (`match`, `enum`, promoted property, union type,
 * `str_contains`, `?->`, named argument) **kullanılmaz**. `phpcs --standard=PHPCompatibilityWP
 * --runtime-set testVersion 7.4-` bunu ölçer.
 *
 * **Neden kendi autoloader'ı:** eklenti WordPress kurulumuna **kopyalanır**; `vendor/`
 * dizini dağıtılmaz (paketleme Adım 28). Composer'ın autoloader'ı olmadan sınıfları
 * yükleyebilmek için PSR-4 kuralını kendimiz uygularız.
 *
 * **Neden `exit`:** bu dosya doğrudan (WordPress dışında) çağrılırsa hiçbir şey
 * yapmamalıdır; `ABSPATH` tanımsızlığı "WordPress yüklü değil" demektir.
 */

defined('ABSPATH') || exit;

/*
 * **Tek ajan kuralı (2026-11-20).** İki dağıtım aynı sınıf kümesini taşır: WordPress.org
 * dizininden kurulan izleme sürümü (`remotera/`) ve panelden kurulan tam ajan
 * (`remotera-agent/`). İkisi aynı anda etkin olursa PHP `Cannot declare class` ile ölür.
 * Alfabetik sırada `remotera` önce yüklendiği için **bu dosya** geri çekilir: tam ajan
 * etkinse hiçbir sınıf tanımlamadan döner. Tam ajan devre dışı bırakılınca izleme sürümü
 * bir sonraki istekte kendiliğinden devreye girer — kullanıcıya "iki eklenti çakışıyor"
 * hatası gösterilmez.
 */
if (function_exists('get_option') && function_exists('plugin_basename')) {
    $remotera_wp_self = plugin_basename(__FILE__);
    $remotera_wp_other = ($remotera_wp_self === 'remotera-agent/remotera-agent.php')
        ? 'remotera/remotera.php'
        : 'remotera-agent/remotera-agent.php';

    if (in_array($remotera_wp_other, (array) get_option('active_plugins', array()), true)) {
        return;
    }
}

define('REMOTERA_WP_VERSION', '1.3.0');
define('REMOTERA_WP_FILE', __FILE__);
define('REMOTERA_WP_DIR', __DIR__);
define('REMOTERA_WP_MIN_PHP', '7.4');

require_once REMOTERA_WP_DIR.'/src/Autoloader.php';

\Remotera\Agent\Autoloader::register('Remotera\\Agent\\', REMOTERA_WP_DIR.'/src');

/*
 * Eski "remotera Agent" kurulumundan göç: seçenek anahtarları `remotera_agent_*`tan
 * `remotera_wp_*`ya taşınır ve eski cron olayları temizlenir. `plugins_loaded` öncelik 1,
 * çünkü `boot()` öncelik 10'da çalışıp seçenekleri okumaya başlar; daha geç bir kanca
 * göçü "bu istek eski token'ı görmedi" durumuna düşürürdü.
 */
if (function_exists('add_action')) {
    add_action('plugins_loaded', array('\Remotera\Agent\Support\LegacyMigration', 'run'), 1);
}

/*
 * **F12 — özel tekrarlama dosya yüklenirken bildirilir.** WordPress eklenti dosyasını
 * etkinleştirme isteğinde **`plugins_loaded` geçtikten sonra** dahil eder ve etkinleştirme
 * kancasını ondan sonra çalıştırır; yani `boot()` o istekte hiç koşmaz. `cron_schedules`
 * süzgeci burada kayıtlı olmazsa `wp_get_schedules()` `remotera_wp_five_minutes`
 * tekrarlamasını bilmez ve `Plugin::activate()`in `wp_schedule_event()` çağrısı `false`
 * döner (ölçülen kusur). Kayıt idempotenttir: WordPress aynı geri çağrıyı bir kez tutar.
 */
\Remotera\Agent\Plugin::registerCronSchedules();

/*
 * Etkinleştirme olayları kurar, devre dışı bırakma kaldırır. Her istekte kurmak olayı
 * çoğaltırdı (`wp_schedule_event` aynı kancayı ikinci kez zamanlar) ve görev her turda iki
 * kez koşardı; bu yüzden tekrar deneme `Plugin::scheduleCronEvents()`in `wp_next_scheduled`
 * kapısından geçer ve **yalnız eksik olayı** tamamlar (F12).
 */
register_activation_hook(__FILE__, array('\Remotera\Agent\Plugin', 'activate'));
register_deactivation_hook(__FILE__, array('\Remotera\Agent\Plugin', 'deactivate'));

/*
 * `plugins_loaded`: WordPress'in tüm eklentileri yüklendikten sonra. Daha erken bir
 * kanca (`init`) seçilseydi eklenti sırasına bağlı bir kırılganlık doğardı.
 */
add_action('plugins_loaded', static function () {
    $plugin = new \Remotera\Agent\Plugin(new \Remotera\Agent\Agent\Support\Environment());
    $plugin->boot();
});
