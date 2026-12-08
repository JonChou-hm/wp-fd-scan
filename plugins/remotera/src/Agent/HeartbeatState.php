<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

/**
 * Kalp atışı durumunun **kalıcılığı** ([`03`](../../../docs/architecture/03-agent-protocol.md) §9).
 *
 * `Heartbeat::tick()` durumu **dışarıdan** alır ve güncellenmiş hâlini döner (sapma 194):
 * döngü saf ve test edilebilir kalır, depolama kararı buraya — kompozisyon köküne — aittir.
 * Saklanan iki şey:
 *
 *   1. **`last_sent_at`** — son **başarılı** gönderim anı. Vade kapısı buna bakar; yazılmazsa
 *      her cron turu yeniden gönderir.
 *   2. **`last_collected`** — blok başına son **toplanma** anı. `filesystem`ın 86400 saniyelik
 *      aralığı buna dayanır; yazılmazsa 24 saatlik tarama her turda koşar.
 *
 * **`autoload = no`** (outbox ve yürütme kaydıyla aynı gerekçe; [`03`] §9.1): bu seçenekler
 * yalnız cron turunda ve ayar ekranında okunur. `alloptions` önbelleğine girmeleri, bu
 * veriyi **kullanmayan** her istekte diziyi yüklemek olurdu.
 *
 * **Seçenek adları kanoniktir:** `uninstall.php` "tüm verileri sil" dendiğinde bunları
 * silebilmeli ([`04`] §5). Yeni bir ad uydurmak, silinemeyen bir artık bırakırdı.
 *
 * **Bozuk kayıt vadeyi sıfırlamaz:** `last_collected` içindeki sayısal olmayan değerler
 * **atılır**. Atılmasaydı `0`a çevrilir, blok "1970'te toplandı" sanılır ve her turda
 * yeniden toplanırdı; `last_sent_at` için de aynısı geçerlidir.
 */
final class HeartbeatState
{
    /** Son **başarılı** gönderim anı (unix saniye). Sır değildir, çevrilmez. */
    const OPTION_LAST_SENT = 'remotera_wp_last_sent_at';

    /** Blok anahtarı → son toplanma anı (unix saniye). */
    const OPTION_LAST_COLLECTED = 'remotera_wp_last_collected';

    /** @var string */
    private $lastSentOption;

    /** @var string */
    private $lastCollectedOption;

    /**
     * @param string|null $lastSentOption
     * @param string|null $lastCollectedOption
     */
    public function __construct($lastSentOption = null, $lastCollectedOption = null)
    {
        $this->lastSentOption = $lastSentOption === null ? self::OPTION_LAST_SENT : (string) $lastSentOption;
        $this->lastCollectedOption = $lastCollectedOption === null
            ? self::OPTION_LAST_COLLECTED
            : (string) $lastCollectedOption;
    }

    /**
     * `Heartbeat::tick()`in beklediği durum ([`03`] §9.1).
     *
     * @return array{last_sent_at: int|null, last_collected: array<string, int>}
     */
    public function load()
    {
        return array(
            'last_sent_at' => $this->loadLastSent(),
            'last_collected' => $this->loadLastCollected(),
        );
    }

    /**
     * `tick()`in döndürdüğü durumu yazar.
     *
     * @param array<string, mixed> $state
     * @return void
     */
    public function save(array $state)
    {
        $lastSent = isset($state['last_sent_at']) && is_numeric($state['last_sent_at'])
            ? (int) $state['last_sent_at']
            : 0;

        $lastCollected = isset($state['last_collected']) && is_array($state['last_collected'])
            ? $state['last_collected']
            : array();

        $this->put($this->lastSentOption, $lastSent);
        $this->put($this->lastCollectedOption, $this->sanitize($lastCollected));
    }

    /**
     * @return int|null
     */
    private function loadLastSent()
    {
        if (! function_exists('get_option')) {
            return null;
        }

        $stored = get_option($this->lastSentOption, null);

        // Hiç gönderilmemiş (`0`/`''`) → `null`: "1970'te gönderdim" demek, vade kapısını
        // sessizce açık bırakırdı.
        if (! is_numeric($stored) || (int) $stored <= 0) {
            return null;
        }

        return (int) $stored;
    }

    /**
     * @return array<string, int>
     */
    private function loadLastCollected()
    {
        if (! function_exists('get_option')) {
            return array();
        }

        $stored = get_option($this->lastCollectedOption, array());

        return is_array($stored) ? $this->sanitize($stored) : array();
    }

    /**
     * @param array<mixed> $collected
     * @return array<string, int>
     */
    private function sanitize(array $collected)
    {
        $clean = array();

        foreach ($collected as $key => $value) {
            if (! is_numeric($value) || (int) $value <= 0) {
                continue;
            }

            $clean[(string) $key] = (int) $value;
        }

        return $clean;
    }

    /**
     * @param string $name
     * @param mixed  $value
     * @return void
     */
    private function put($name, $value)
    {
        if (! function_exists('get_option')) {
            return;
        }

        // İlk yazım `add_option(..., 'no')`: `update_option` **var olmayan** seçeneği
        // `autoload = yes` ile yaratırdı ve durum her istekte yüklenirdi.
        if (get_option($name, null) === null && function_exists('add_option')) {
            add_option($name, $value, '', 'no');

            return;
        }

        if (function_exists('update_option')) {
            update_option($name, $value);
        }
    }
}
