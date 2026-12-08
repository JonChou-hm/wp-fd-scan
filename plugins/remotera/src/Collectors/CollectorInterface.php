<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

/**
 * Toplayıcı sözleşmesi ([`03`](../../../docs/architecture/03-agent-protocol.md) §6).
 *
 * Bir toplayıcı **tam olarak bir blok** üretir ve şunları bildirir:
 *   - `key()` — kanonik blok anahtarı (`core`, `runtime`, …),
 *   - `channel()` — `heartbeat` | `snapshot`,
 *   - `intervalSeconds()` — bloğun kanonik aralığı ([`03`] §6.2),
 *   - `version()` — blok şema sürümü,
 *   - `collect()` — zarf (bkz. [Support\BlockEnvelope]).
 *
 * **Neden aralık toplayıcının kendisinde:** vade kararı, bloğun **kendi** aralığına göre
 * verilir (`database` 900 sn, `filesystem` 86400 sn). Kayıt defterine sabit bir liste
 * koymak, aralığı iki yere yazmak olurdu.
 *
 * **İstisna atma hakkı vardır:** kayıt defteri istisnayı yakalar ve bloğu `unavailable`
 * yapar; diğer bloklar **etkilenmez**. Bu yüzden toplayıcı kendi hatasını "yutmaz".
 */
interface CollectorInterface
{
    /**
     * @return string
     */
    public function key();

    /**
     * @return string `heartbeat` | `snapshot`
     */
    public function channel();

    /**
     * @return int saniye
     */
    public function intervalSeconds();

    /**
     * @return int
     */
    public function version();

    /**
     * @return array<string, mixed> Blok zarfı
     */
    public function collect();
}
