<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Commands\Registry;
use Remotera\Agent\Collectors\CollectorRegistry;

/**
 * **İlk tarama isteği** — panelin `/connect` yanıtındaki `initial_snapshot_required` bayrağı
 * ([`03`](../../../docs/architecture/03-agent-protocol.md) §3.1; ölçülen ürün hatası **F9**).
 *
 * **Panel `collect.snapshot` komutunu kuyruğa almaz:** ilk taramayı ajan **kendisi**
 * gönderecektir ([`ConnectController`]: "komut yazmak bir sonraki heartbeat turunu beklemek
 * olurdu"). Ajan tarafında bu bayrağı tüketen kod yoktu; ölçümde bağlantıdan sonra
 * `/snapshot` isteği sayısı **0** kaldı, yani `filesystem` bloğu ve `content.*` metrikleri
 * hiç oluşmadı.
 *
 * **Neden admin isteği içinde gönderilmez:** tarama pahalıdır (bütçeli dizin dolaşması) ve
 * kullanıcının ayar formu POST'unu saniyelerce bekletirdi. İstek **kalıcı** yazılır ve bir
 * sonraki **zamanlanmış** çalıştırmada gönderilir.
 *
 * **Neden `collect.snapshot` komutu üzerinden:** gönderim yolu **tek** olmalıdır. Komut
 * kanalı, `Heartbeat::sendNow` ile `POST /snapshot`ı, kanal denetimini (`snapshot` kanalı
 * dışındaki blok bu uçtan **gitmez**) ve outbox/retry kurallarını zaten uygular; ikinci bir
 * gönderim yolu yazmak bu kuralların sessizce ayrışması demekti.
 *
 * `autoload = no` (outbox ve yürütme kaydıyla aynı gerekçe; [`03`] §9.1): bu seçenek yalnız
 * cron turunda okunur.
 */
final class InitialSnapshot
{
    /** Panelin beklediği ilk taramanın **kalıcı** işareti. */
    const OPTION = 'remotera_wp_initial_snapshot_pending';

    /** `collect.snapshot` — beyaz listedeki kanonik tip ([`03`] §8.1). */
    const COMMAND = 'collect.snapshot';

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
     * İlk taramayı **ister**: bayrak kalıcı yazılır, gönderim sonraki tura kalır.
     *
     * @return void
     */
    public function request()
    {
        if (! function_exists('get_option')) {
            return;
        }

        // İlk yazım `add_option(..., 'no')`: `update_option` **var olmayan** seçeneği
        // `autoload = yes` ile yaratır ve durum her istekte yüklenirdi.
        if (get_option($this->optionName, null) === null && function_exists('add_option')) {
            add_option($this->optionName, 1, '', 'no');

            return;
        }

        if (function_exists('update_option')) {
            update_option($this->optionName, 1);
        }
    }

    /**
     * @return bool
     */
    public function isPending()
    {
        if (! function_exists('get_option')) {
            return false;
        }

        return (bool) get_option($this->optionName, false);
    }

    /**
     * Bayrağı temizler (gönderim denendiğinde).
     *
     * @return void
     */
    public function forget()
    {
        if (function_exists('delete_option')) {
            delete_option($this->optionName);
        }
    }

    /**
     * Bekleyen ilk taramayı **gerçek** gönderim yolundan yollar.
     *
     * Yalnız **`snapshot` kanalındaki** bloklar toplanır: kanal, bloğun tanımının parçasıdır
     * ([`03`] §6.2) ve bir bloğu yanlış uçtan göndermek protokol ihlalidir.
     *
     * Bayrak, deneme **yapıldıktan sonra** temizlenir: blok teslim edildiyse veya outbox'a
     * girdiyse veri kaybolmaz (`Heartbeat::sendNow`), yeniden denemek ise aynı taramayı her
     * turda tekrarlamak olurdu. Gönderim **istisna atarsa** bayrak yerinde kalır.
     *
     * @param Registry          $commands   Beyaz liste (`collect.snapshot`)
     * @param CollectorRegistry $collectors Kanal bilgisinin kaynağı
     * @param int|null          $now
     * @return array<string, array<string, mixed>> Blok anahtarı → komut sonucu
     */
    public function send(Registry $commands, CollectorRegistry $collectors, $now = null)
    {
        $results = array();

        if (! $this->isPending()) {
            return $results;
        }

        if (! $commands->has(self::COMMAND)) {
            // Beyaz liste kaydı yoksa **uydurma** bir gönderim yolu açılmaz ([`AGENTS.md`]);
            // bayrak yerinde kalır ve eksiklik görünür olur.
            return $results;
        }

        $command = $commands->get(self::COMMAND);

        foreach ($collectors->collectors() as $key => $collector) {
            if ($collector->channel() !== 'snapshot') {
                continue;
            }

            // `force = true`: panel ilk taramayı **şimdi** ister; vade kapısı bu isteğin
            // konusu değildir.
            $results[(string) $key] = $command->execute(
                array('block' => (string) $key, 'force' => true),
                array('now' => $now === null ? time() : (int) $now, 'last_collected' => array())
            );
        }

        $this->forget();

        return $results;
    }
}
