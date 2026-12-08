<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

/**
 * Yerel yürütme kaydı — **tekrar koruması** ([`03`](../../../docs/architecture/03-agent-protocol.md) §8.2/§10).
 *
 * Panel aynı komutu iki kez teslim edebilir (ağ hatası, outbox tekrarı). Komut
 * **idempotent değildir**: `collect.snapshot` ikinci kez çalışırsa iki kez gönderim olur ve
 * panel `duplicate` işaretler — ama yedek/geri yükleme gibi yan etkili komutlarda (A5) bu
 * **kabul edilemez**. Bu yüzden ajan son **100** komut kimliğini tutar.
 *
 * **Son 100:** sınırsız büyüyen bir liste `wp_options`ı şişirir; 100, panelin TTL penceresi
 * (15 dk) içinde tekrar teslim edebileceği komut sayısının çok üstündedir.
 *
 * Saklama `autoload = no`dur (outbox ile aynı gerekçe): bu liste yalnız komut yürütmede okunur.
 */
final class ExecutionLog
{
    const OPTION = 'remotera_wp_execution_log';

    /** @var int */
    const MAX_ENTRIES = 100;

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
     * @return list<array{id: string, at: int}>
     */
    public function entries()
    {
        $stored = $this->load();

        return array_values($stored);
    }

    /**
     * @return int
     */
    public function count()
    {
        return count($this->load());
    }

    /**
     * @param string $id
     * @return bool
     */
    public function has($id)
    {
        return isset($this->load()[(string) $id]);
    }

    /**
     * @param string   $id
     * @param int|null $now
     * @return void
     */
    public function record($id, $now = null)
    {
        $entries = $this->load();
        $entries[(string) $id] = array(
            'id' => (string) $id,
            'at' => $now === null ? time() : (int) $now,
        );

        // En eski kayıtlar düşer: liste **sınırlı** kalır.
        while (count($entries) > self::MAX_ENTRIES) {
            array_shift($entries);
        }

        $this->persist($entries);
    }

    /**
     * @return array<string, array{id: string, at: int}>
     */
    private function load()
    {
        if (! function_exists('get_option')) {
            return array();
        }

        $stored = get_option($this->optionName, array());

        return is_array($stored) ? $stored : array();
    }

    /**
     * @param array<string, mixed> $entries
     * @return void
     */
    private function persist(array $entries)
    {
        if (! function_exists('get_option')) {
            return;
        }

        if (get_option($this->optionName, null) === null && function_exists('add_option')) {
            add_option($this->optionName, $entries, '', 'no');

            return;
        }

        if (function_exists('update_option')) {
            update_option($this->optionName, $entries);
        }
    }
}
