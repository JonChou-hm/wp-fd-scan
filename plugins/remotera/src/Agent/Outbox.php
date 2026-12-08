<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Agent\Support\Limits;

/**
 * Sınırlı FIFO outbox ([`03`](../../../docs/architecture/03-agent-protocol.md) §9.1).
 *
 * **Kapasite 20 zarf** ve taşmada **en eski düşer**: geçmiş değil **güncel durum**
 * değerlidir. En yeniyi düşürmek, ajanın "şu an ne olduğunu" kaybetmesi demekti.
 *
 * **`autoload = no`** (ilk yazımda `add_option(..., 'no')`): outbox'ı `alloptions`
 * önbelleğine koymak, outbox'ı **kullanmayan** her istekte bu diziyi yükler ve WordPress'i
 * şişirirdi.
 *
 * **`next_attempt_at`**ten önce zarf denenmez: başarısız bir isteği hemen tekrar denemek,
 * paneli daha da yavaşlatır ([`03`] §9.2 üstel geri çekilme).
 */
final class Outbox
{
    /**
     * Varsayılan `wp_options` anahtarı. Sır değildir, çevrilmez.
     */
    const OPTION = 'remotera_wp_outbox';

    /** @var string */
    private $optionName;

    /**
     * @param string|null $optionName
     */
    public function __construct($optionName = null)
    {
        $this->optionName = $optionName === null ? self::OPTION : (string) $optionName;
    }

    public function capacity()
    {
        return Limits::OUTBOX_CAPACITY;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all()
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
     * Yeni zarf ekler (FIFO). Taşmada **en eski** düşer.
     *
     * @param string               $kind
     * @param string               $path
     * @param array<string, mixed> $body
     * @param int|null             $now
     * @param string|null          $id
     * @return array<string, mixed> Yazılan zarf
     */
    public function enqueue($kind, $path, array $body, $now = null, $id = null)
    {
        $now = $now === null ? time() : (int) $now;

        $envelope = array(
            'id' => $id === null ? $this->newId() : (string) $id,
            'kind' => (string) $kind,
            'method' => 'POST',
            'path' => (string) $path,
            'body' => $body,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
            'attempts' => 0,
            'last_error' => null,
            'next_attempt_at' => $now,
        );

        $envelopes = $this->load();
        $envelopes[] = $envelope;

        // Taşma: **en eski** düşer ([`03`] §9.1).
        while (count($envelopes) > Limits::OUTBOX_CAPACITY) {
            array_shift($envelopes);
        }

        $this->persist($envelopes);

        return $envelope;
    }

    /**
     * Şu an denenebilecek zarflar — **en eski önce**.
     *
     * @param int|null $now
     * @return list<array<string, mixed>>
     */
    public function due($now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $due = array();

        foreach ($this->load() as $envelope) {
            $next = isset($envelope['next_attempt_at']) ? (int) $envelope['next_attempt_at'] : 0;

            if ($next <= $now) {
                $due[] = $envelope;
            }
        }

        return $due;
    }

    /**
     * Deneme sonucunu yazar.
     *
     * @param string      $id
     * @param string|null $error
     * @param int|null    $nextAttemptAt `null` → `attempts` artar ama tarih değişmez
     * @return void
     */
    public function markAttempt($id, $error, $nextAttemptAt = null)
    {
        $envelopes = $this->load();

        foreach ($envelopes as $index => $envelope) {
            if ($envelope['id'] !== (string) $id) {
                continue;
            }

            $envelopes[$index]['attempts'] = (int) $envelope['attempts'] + 1;
            $envelopes[$index]['last_error'] = $error === null ? null : (string) $error;

            if ($nextAttemptAt !== null) {
                $envelopes[$index]['next_attempt_at'] = (int) $nextAttemptAt;
            }
        }

        $this->persist(array_values($envelopes));
    }

    /**
     * @param string $id
     * @return void
     */
    public function remove($id)
    {
        $remaining = array();

        foreach ($this->load() as $envelope) {
            if ($envelope['id'] !== (string) $id) {
                $remaining[] = $envelope;
            }
        }

        $this->persist($remaining);
    }

    /**
     * Outbox'ı boşaltır — yalnız **bağlantı kesme** ve testler için.
     *
     * @return void
     */
    public function clear()
    {
        $this->persist(array());
    }

    /**
     * @return array<string, array<string, mixed>> id → zarf
     */
    private function load()
    {
        if (! function_exists('get_option')) {
            return array();
        }

        $stored = get_option($this->optionName, array());

        if (! is_array($stored)) {
            return array();
        }

        return $stored;
    }

    /**
     * @param array<mixed> $envelopes
     * @return void
     */
    private function persist(array $envelopes)
    {
        $normalized = array();

        foreach ($envelopes as $envelope) {
            if (is_array($envelope) && isset($envelope['id'])) {
                $normalized[(string) $envelope['id']] = $envelope;
            }
        }

        if (! function_exists('get_option')) {
            return;
        }

        // İlk yazım `add_option(..., 'no')`: `update_option` **var olmayan** seçeneği
        // `autoload = yes` ile yaratırdı ve outbox her istekte yüklenirdi.
        if (get_option($this->optionName, null) === null && function_exists('add_option')) {
            add_option($this->optionName, $normalized, '', 'no');

            return;
        }

        if (function_exists('update_option')) {
            update_option($this->optionName, $normalized);

            return;
        }

        if (function_exists('add_option')) {
            add_option($this->optionName, $normalized, '', 'no');
        }
    }

    /**
     * @return string
     */
    private function newId()
    {
        // ULID yerine zaman + rastgelelik: ajan PHP 7.4 tabanındadır ve bu kimlik yalnızca
        // **yerel** kuyruk içinde benzersiz olmalıdır (panele gönderilmez).
        return gmdate('YmdHis').'-'.bin2hex(random_bytes(6));
    }
}
