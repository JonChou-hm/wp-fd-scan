<?php
declare(strict_types=1);
namespace Remotera\Agent\Collectors;

use Remotera\Agent\Agent\Support\BlockEnvelope;
use Throwable;

/**
 * Toplayıcı kayıt defteri — **vade kararı** ve **hata izolasyonu**
 * ([`03`](../../../docs/architecture/03-agent-protocol.md) §6.1).
 *
 * İki değişmez:
 *
 * 1. **Vadesi gelmeyen toplayıcı çağrılmaz.** Çağrılsaydı 24 saatlik `filesystem`
 *    taraması her 5 dakikalık kalp atışında koşar ve paylaşımlı sunucuda siteyi
 *    kilitlerdi. Vade, bloğun **son toplanma anı** ile `intervalSeconds()`inden hesaplanır.
 * 2. **Bir toplayıcının hatası diğerlerini düşürmez.** İstisna yakalanır, blok
 *    `unavailable` + `error.code = collector_exception` olur; kalp atışı **yine gider**.
 *    Aksi hâlde tek bir bozuk eklenti tüm izlemeyi sustururdu — sessiz ölümün ta kendisi.
 *
 * **İstisna mesajı sınırlıdır:** `error.message` istisna metnini taşır ama panel yalnız
 * `code`u okur; metin teşhis içindir ve **sır taşımamalıdır** (dosya yolu/DB DSN).
 */
final class CollectorRegistry
{
    /**
     * @var array<string, CollectorInterface>
     */
    private $collectors = array();

    /**
     * @param CollectorInterface $collector
     * @return void
     */
    public function register(CollectorInterface $collector)
    {
        // Anahtar **kanoniktir**: aynı anahtar iki kez kaydedilirse son kayıt kazanır ve
        // sessiz bir çift toplama oluşmaz.
        $this->collectors[$collector->key()] = $collector;
    }

    /**
     * @return array<string, CollectorInterface>
     */
    public function collectors()
    {
        return $this->collectors;
    }

    /**
     * Vadesi gelen toplayıcılar.
     *
     * @param array<string, int> $lastCollected blok anahtarı → son toplanma (unix saniye)
     * @param int|null           $now
     * @return list<CollectorInterface>
     */
    public function due(array $lastCollected, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $due = array();

        foreach ($this->collectors as $key => $collector) {
            $last = isset($lastCollected[$key]) ? (int) $lastCollected[$key] : null;

            if ($last === null) {
                $due[] = $collector;

                continue;
            }

            if ($now - $last >= $collector->intervalSeconds()) {
                $due[] = $collector;
            }
        }

        return $due;
    }

    /**
     * Vadesi gelen blokları toplar. Her blok **kendi** zarfını taşır.
     *
     * **Yalnız `heartbeat` kanalı** ([`03`] §6.2): bu metot kalp atışı gövdesini besler,
     * `filesystem` gibi `snapshot` kanalı blokları `/snapshot` ucundan gider. Süzgeç
     * **toplamadan önce** durur; sonra konulsaydı iki hata doğardı: (1) blok panele yanlış
     * uçtan gider ve panel onu `channel_mismatch` ile `invalid` işaretler, (2) 86400 saniyelik
     * `filesystem` taraması her kalp atışında koşar ve paylaşımlı sunucuda siteyi kilitler.
     *
     * @param array<string, int> $lastCollected
     * @param int|null           $now
     * @return list<array<string, mixed>>
     */
    public function collectDue(array $lastCollected, $now = null)
    {
        $collectedAt = $now === null ? null : (int) $now;
        $envelopes = array();

        foreach ($this->due($lastCollected, $now) as $collector) {
            if ($collector->channel() !== 'heartbeat') {
                continue;
            }

            $envelopes[] = $this->collectOne($collector, $collectedAt);
        }

        return $envelopes;
    }

    /**
     * Tek toplayıcı — istisna **burada** yakalanır.
     *
     * @param CollectorInterface $collector
     * @param int|null           $collectedAt
     * @return array<string, mixed>
     */
    public function collectOne(CollectorInterface $collector, $collectedAt = null)
    {
        try {
            return $collector->collect();
        } catch (Throwable $exception) {
            return BlockEnvelope::unavailable(
                $collector->key(),
                $collector->channel(),
                $collector->version(),
                'collector_exception',
                $this->safeMessage($exception),
                BlockEnvelope::collectedAt($collectedAt)
            );
        }
    }

    /**
     * İstisna mesajı **kırpılır**: panel bunu göstermez, ama log'a düşen uzun bir metin
     * yolu/DSN'i taşıyabilir.
     */
    private function safeMessage(Throwable $exception)
    {
        $message = $exception->getMessage();

        if ($message === '') {
            $message = get_class($exception);
        }

        return function_exists('mb_substr') ? mb_substr($message, 0, 200) : substr($message, 0, 200);
    }
}
