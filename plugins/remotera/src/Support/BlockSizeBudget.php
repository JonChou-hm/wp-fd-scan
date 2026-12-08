<?php
declare(strict_types=1);
namespace Remotera\Agent\Support;

/**
 * Blok **bayt bütçesi** ve deterministik kırpma (A2 spec §5.5; [`03`] §12).
 *
 * Kanonik sınır tek snapshot bloğu için **2 MiB**'tır ve **iki tarafta** uygulanır. Ajan,
 * gövdeyi üretmeden önce bütçeyi hesaplar: `max_payload_bytes.snapshot × 0.9`. `0.9` "zarf
 * payı"dır: blok sınıra sığsa bile isteğin sarmalayıcısı (`site`, `agent_version`) taşırırdı.
 *
 * **Kırpma iki kapıyla yapılır** (D-01): kanonik **500 öğe tavanı** ([`03`] §12) ve bu bayt
 * bütçesi. Hangisi önce bağlarsa kırpma oradadır; 500 öğe tavanı koleksiyoncuların içinde
 * uygulanır (bkz. `PluginsCollector`/`ThemesCollector`), bu sınıf bayt kapısıdır.
 *
 * **İkili arama:** sığan **en büyük önek** aranır (spec §5.5 kural 3). Her olası öneki
 * kodlamak 5.000 eklentili bir sitede 5.000 `json_encode` demekti; ikili arama ~13 ölçümle
 * aynı sonucu verir ve sonuç **deterministiktir** (aynı girdi → aynı önek → kararlı
 * `payload_hash`).
 *
 * **Değiştirilebilir bütçe:** `413` gelirse ajan bütçeyi `halve()` ile yarıya indirip bloğu
 * **yeniden** toplar ([`03`] §9.2: "bloğu böl, tekrar dene — en fazla 3 kez"). Bu yüzden
 * bütçe tek bir örnektir ve koleksiyoncular ile `Heartbeat` **aynı** örneği paylaşır.
 *
 * **PHP 7.4:** tip bildirimleri, `intdiv`, `array()`; PHP 8 sözdizimi kullanılmaz.
 */
final class BlockSizeBudget
{
    /** Zarf payı: bloğun sığması gereken oran (spec §5.5 kural 1). */
    const HEADROOM = 0.9;

    /** Kanal adı — `config.max_payload_bytes` anahtarı ([`03`] §3.1). */
    const SNAPSHOT_CHANNEL = 'snapshot';

    /** Kanonik sınır: tek snapshot bloğu **2 MiB** ([`03`] §12). */
    const DEFAULT_SNAPSHOT_BYTES = 2097152;

    /** @var int */
    private $maxBytes;

    /** @var int */
    private $budget;

    /**
     * @param int $maxBytes Kanal sınırı (bayt)
     */
    public function __construct($maxBytes = self::DEFAULT_SNAPSHOT_BYTES)
    {
        $maxBytes = (int) $maxBytes;
        $this->maxBytes = $maxBytes > 0 ? $maxBytes : 0;
        $this->budget = $this->compute($this->maxBytes);
    }

    /**
     * Panelin `config` nesnesinden bütçe kurar ([`03`] §3.1).
     *
     * Alan yoksa/geçersizse **kanonik varsayılan** kullanılır: uydurma bir sayı yazmak,
     * sınırı sessizce değiştirirdi.
     *
     * @param array<string, mixed> $config
     * @param string               $channel
     * @return BlockSizeBudget
     */
    public static function fromConfig(array $config, $channel = self::SNAPSHOT_CHANNEL)
    {
        if (isset($config['max_payload_bytes'][$channel]) && is_numeric($config['max_payload_bytes'][$channel])) {
            return new self((int) $config['max_payload_bytes'][$channel]);
        }

        return new self();
    }

    /**
     * @return int
     */
    public function maxBytes()
    {
        return $this->maxBytes;
    }

    /**
     * Bloğun sığması gereken bayt sayısı (`max × 0.9`, aşağı yuvarlanır).
     *
     * @return int
     */
    public function budget()
    {
        return $this->budget;
    }

    /**
     * Bütçeyi yarıya indirir (413 sonrası bir sonraki deneme).
     *
     * @return bool Gerçekten küçüldüyse `true`; sıfırda `false` (daha fazla denemek anlamsız).
     */
    public function halve()
    {
        $halved = intdiv($this->maxBytes, 2);

        if ($halved === $this->maxBytes) {
            return false;
        }

        $this->maxBytes = $halved;
        $this->budget = $this->compute($this->maxBytes);

        return true;
    }

    /**
     * Kodlanmış gövde bütçeye sığıyor mu.
     *
     * @param string $encoded
     * @return bool
     */
    public function fits($encoded)
    {
        return strlen((string) $encoded) <= $this->budget;
    }

    /**
     * Bütçeye sığan **en büyük önek**in öğe sayısı.
     *
     * `$encode` bir önek alır ve **gerçek gövdeyi** (zarf dâhil) döndürür: yalnız `items[]`ı
     * ölçmek, zarf alanlarını (`status`, `missing`, `collected_at`) yok sayar ve panelin
     * gördüğü bayt sayısından küçük bir sayıya göre karar verirdi.
     *
     * @param list<mixed>          $items
     * @param callable             $encode `function (array $prefix): string`
     * @return int 0 … count($items)
     */
    public function largestPrefix(array $items, $encode)
    {
        $low = 0;
        $high = count($items);
        $best = 0;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            $encoded = call_user_func($encode, array_slice($items, 0, $middle));

            if ($this->fits($encoded)) {
                $best = $middle;
                $low = $middle + 1;

                continue;
            }

            $high = $middle - 1;
        }

        return $best;
    }

    /**
     * @param int $maxBytes
     * @return int
     */
    private function compute($maxBytes)
    {
        return (int) floor($maxBytes * self::HEADROOM);
    }
}
