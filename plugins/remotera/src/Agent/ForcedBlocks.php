<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

/**
 * "Şimdi topla" isteği ([`03`](../../../docs/architecture/03-agent-protocol.md) §8.1 `collect.blocks`).
 *
 * `collect.blocks` **ayrı istek açmaz**: zorlanan heartbeat blokları bir sonraki kalp atışı
 * gövdesine eklenir. Bu yüzden arada bir **yer** gerekir: kullanıcı "Şimdi Tara"ya bastığında
 * komut çalışır, blok(lar) burada bekler ve sıradaki `Heartbeat::tick()` onları **tüketir**.
 *
 * `autoload = no` (outbox ve yürütme kaydıyla aynı gerekçe): bu liste yalnız kalp atışında okunur.
 * Tüketici `pull()` çağrısı listeyi **boşaltır**: aynı blok iki kez gönderilmez.
 */
final class ForcedBlocks
{
    const OPTION = 'remotera_wp_forced_blocks';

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
     * @return list<string>
     */
    public function all()
    {
        if (! function_exists('get_option')) {
            return array();
        }

        $stored = get_option($this->optionName, array());

        if (! is_array($stored)) {
            return array();
        }

        return array_values(array_unique(array_map('strval', $stored)));
    }

    /**
     * @param list<string> $keys
     * @return void
     */
    public function push(array $keys)
    {
        $merged = array_values(array_unique(array_merge($this->all(), array_map('strval', $keys))));

        $this->persist($merged);
    }

    /**
     * Listeyi döner **ve boşaltır** ([`03`] §8.1: bir sonraki heartbeat'e eklenir).
     *
     * @return list<string>
     */
    public function pull()
    {
        $keys = $this->all();
        $this->persist(array());

        return $keys;
    }

    /**
     * @param list<string> $keys
     * @return void
     */
    private function persist(array $keys)
    {
        if (! function_exists('get_option')) {
            return;
        }

        if (get_option($this->optionName, null) === null && function_exists('add_option')) {
            add_option($this->optionName, $keys, '', 'no');

            return;
        }

        if (function_exists('update_option')) {
            update_option($this->optionName, $keys);
        }
    }
}
