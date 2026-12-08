<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use InvalidArgumentException;
use Remotera\Agent\Agent\Support\CanonicalJson;
use Remotera\Agent\Commands\CommandInterface;
use Remotera\Agent\Commands\CommandRefused;
use Remotera\Agent\Commands\Registry;

/**
 * **Beş katmanlı** yürütme ([`03`](../../../docs/architecture/03-agent-protocol.md) §8.2).
 *
 * Sıra bağlayıcıdır ve her katman bir öncekinin sonucuna güvenir:
 *
 * 1. **İmza** — gövdenin kanonik baytları + HMAC; uyuşmazsa `signature_mismatch`.
 * 2. **TTL** — `expires_at` geçmişse `ttl_expired` (imza doğru olsa bile).
 * 3. **Yerel yürütme kaydı** — bu kimlik daha önce çalıştıysa `replay_detected`.
 * 4. **Beyaz liste** — kayıtlı olmayan tip yürütme yolu **yok**: `not_whitelisted`.
 * 5. **Parametre şeması** — şema dışı/eksik/yanlış tip: `invalid_params`. **Float reddedilir**
 *    (§7.1 kural 7: imza bayt eşitliği).
 *
 * **Neden sıra önemli:** imza doğrulanmadan TTL'e bakmak, imzasız bir gövdenin hatasını
 * "süresi geçmiş" diye raporlamak olurdu — saldırgana hangi komutun var olduğunu söyleyen
 * bir yanıt. Kimliği doğrulanmamış bir istek için **tek** doğru cevap `signature_mismatch`tir.
 *
 * **Reddedilen komut kayda geçmez:** `ExecutionLog`a yalnız **çalışan** komut yazılır; aksi
 * hâlde reddedilen bir komutun tekrar teslimi "replay" gibi görünür ve asıl sebep kaybolur.
 *
 * **İki giriş noktası vardır:** `run()` (doğrula + yürüt) ve ayrık `verify()`/`execute()`.
 * Ayrım **protokol gereğidir**: panel yaşam döngüsünde `acked`, "ajan doğruladı" demektir ve
 * komut `POST /commands/{id}/ack` ile onaylanır; onay **doğrulama ile yürütme arasına**
 * girmelidir ([`03`] §8.2). `CommandChannel` bu yüzden iki adımı ayrı çağırır; `run()` iki
 * adımı birleştiren tek çağrılık yoldur (testler ve doğrudan kullanımlar için).
 */
final class CommandRunner
{
    /** @var Registry */
    private $registry;

    /** @var ExecutionLog */
    private $log;

    /**
     * @param Registry     $registry
     * @param ExecutionLog $log
     */
    public function __construct(Registry $registry, ExecutionLog $log)
    {
        $this->registry = $registry;
        $this->log = $log;
    }

    /**
     * Yürütme: **doğrula** (katman 1–5), sonra çalıştır.
     *
     * @param array<string, mixed> $command
     * @param string               $secret  Site token'ının gizli parçası
     * @param int|null             $now
     * @param array<string, mixed> $context Kompozisyon kökünün durumu (ör. `last_collected`)
     * @return array{status: string, result: array<string, mixed>|null, error_code: string|null}
     */
    public function run(array $command, $secret, $now = null, array $context = array())
    {
        $now = $now === null ? time() : (int) $now;

        $rejection = $this->verify($command, $secret, $now);

        if ($rejection !== null) {
            return $rejection;
        }

        return $this->execute($command, $now, $context);
    }

    /**
     * **Beş doğrulama katmanı** — yürütmeden **ayrı** ([`03`] §8.2).
     *
     * Ayrım bağlayıcıdır: panel komut yaşam döngüsünde `acked`, "ajan imzayı **doğruladı**"
     * demektir ve `sent → rejected` geçişi **ack'ten önce** olur. Doğrulama ile yürütme tek
     * metotta kalırsa ajan, reddedeceği bir komut için panele "aldım" der ve reddin sebebi
     * (güvenlik olayı) yaşam döngüsünde kaybolur.
     *
     * **Yan etkisi yoktur:** `ExecutionLog`a yazmaz (yürütme kaydı `execute()`te).
     *
     * @param array<string, mixed> $command
     * @param string               $secret
     * @param int|null             $now
     * @return array{status: string, result: null, error_code: string}|null `null` → doğrulandı
     */
    public function verify(array $command, $secret, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        // 1) İmza
        $signatureCheck = $this->verifySignature($command, $secret);

        if ($signatureCheck !== null) {
            return $this->rejected($signatureCheck);
        }

        // 2) TTL
        $expiresAt = isset($command['expires_at']) ? strtotime((string) $command['expires_at']) : false;

        if ($expiresAt === false) {
            return $this->rejected('invalid_params');
        }

        if ($expiresAt < $now) {
            return $this->rejected('ttl_expired');
        }

        $id = (string) $command['id'];

        // 3) Tekrar
        if ($this->log->has($id)) {
            return $this->rejected('replay_detected');
        }

        $type = (string) $command['type'];

        // 4) Beyaz liste
        if (! $this->registry->has($type)) {
            return $this->rejected('not_whitelisted');
        }

        // 5) Parametre şeması
        $paramError = $this->validateParams($this->registry->get($type), $this->params($command));

        if ($paramError !== null) {
            return $this->rejected($paramError);
        }

        return null;
    }

    /**
     * Doğrulanmış komutu çalıştırır ve yürütme kaydını yazar.
     *
     * `verify()` çağrılmadan bu metodu çağırmak **güvenlik açığıdır**; çağıran, doğrulamanın
     * yapıldığını garanti etmelidir (`CommandChannel` bunu yapar).
     *
     * @param array<string, mixed> $command
     * @param int|null             $now
     * @param array<string, mixed> $context
     * @return array{status: string, result: array<string, mixed>|null, error_code: string|null}
     */
    public function execute(array $command, $now = null, array $context = array())
    {
        $now = $now === null ? time() : (int) $now;

        $id = (string) $command['id'];
        $type = (string) $command['type'];
        $handler = $this->registry->get($type);
        $params = $this->params($command);

        $this->log->record($id, $now);

        try {
            $result = $handler->execute($params, array_merge($context, array(
            'id' => $id,
            'type' => $type,
            'now' => $now,
            // Aktör ve nonce denetim için taşınır; komutlar bunlarla **yetki** kararı vermez
            // (yetki panelin işidir, ajanın değil).
                'actor' => isset($command['actor']) ? $command['actor'] : null,
            )));
        } catch (CommandRefused $refused) {
            // Komut **kendi** reddini kanonik bir `error_code` ile bildirdi (ör. `disk_full`).
            // `CommandChannel`ın `Throwable` yakalayıcısı bunu `internal_error`a indirgerdi ve
            // kullanıcı sebebi göremezdi; dönüşüm bu yüzden burada, **tek** yerde yapılır.
            return array(
                'status' => $refused->status(),
                'result' => $refused->result(),
                'error_code' => $refused->errorCode(),
            );
        }

        return array(
            'status' => 'succeeded',
            'result' => is_array($result) ? $result : array(),
            'error_code' => null,
        );
    }

    /**
     * `params` bir **nesnedir** ([`03`] §8.1); çözümleme `stdClass` bırakabilir (imza ham
     * yapı üzerinden doğrulanır, bkz. `verifySignature`). Handler'a düz dizi verilir:
     * şema denetimi ve komut mantığı `is_array` varsayar. Dönüşüm **imzadan sonra** yapılır,
     * yani doğrulanan baytlar değişmez.
     *
     * @param array<string, mixed> $command
     * @return array<string, mixed>
     */
    private function params(array $command)
    {
        if (! isset($command['params'])) {
            return array();
        }

        if ($command['params'] instanceof \stdClass) {
            return get_object_vars($command['params']);
        }

        return is_array($command['params']) ? $command['params'] : array();
    }

    /**
     * İmzayı doğrular. Hata kodu döner ya da `null` (imza geçerli).
     *
     * @param array<string, mixed> $command
     * @param string               $secret
     * @return string|null
     */
    private function verifySignature(array $command, $secret)
    {
        if (! is_string($secret) || $secret === '') {
            return 'signature_mismatch';
        }

        $signed = array();

        foreach (self::signedKeys() as $key) {
            if (! array_key_exists($key, $command)) {
                return 'signature_mismatch';
            }

            $signed[$key] = $command[$key];
        }

        // **Fazladan anahtar** imzaya girseydi iki taraf farklı baytlar üretirdi; panele
        // "yalnız bu 7 anahtar" sözleşmesi ([`03`] §7.1 kural 2) burada da geçerlidir.
        // `signature` alanı imzanın **dışındadır** (kendini imzalamaz) ve tek istisnadır.
        foreach (array_keys($command) as $key) {
            if ($key === 'signature') {
                continue;
            }

            if (! in_array($key, self::signedKeys(), true)) {
                return 'signature_mismatch';
            }
        }

        $signature = isset($command['signature']) ? (string) $command['signature'] : '';

        try {
            $canonical = CanonicalJson::encode($signed);
        } catch (InvalidArgumentException $exception) {
            return 'invalid_params';
        }

        $expected = hash_hmac('sha256', $canonical, (string) $secret);

        return hash_equals($expected, $signature) ? null : 'signature_mismatch';
    }

    /**
     * @param CommandInterface     $handler
     * @param array<string, mixed> $params
     * @return string|null
     */
    private function validateParams(CommandInterface $handler, array $params)
    {
        $schema = $handler->schema();

        // Şemada olmayan parametre **sessizce yok sayılmaz**: yazım hatası (`blok`) komutu
        // çalıştırır ama beklenen işi yapmaz — bu, sessiz bir yanlış başarıdır.
        foreach (array_keys($params) as $name) {
            if (! isset($schema[$name])) {
                return 'invalid_params';
            }
        }

        foreach ($schema as $name => $rule) {
            $required = isset($rule['required']) ? (bool) $rule['required'] : false;

            if (! array_key_exists($name, $params)) {
                if ($required) {
                    return 'invalid_params';
                }

                continue;
            }

            $value = $params[$name];
            $type = isset($rule['type']) ? (string) $rule['type'] : 'string';

            // Kanonik şema gösterimi `string|null` olabilir ([`03`] §8.1: `version: string|null`
            // → `null` "**en son** sürüm"). `null`, "eksik" değil **geçerli bir değerdir**:
            // onu yanlış tip saymak, panelin her güncellemede gönderdiği değeri reddetmekti
            // (canlı E2E'de ölçüldü — bulgu 4).
            $nullable = false;

            if (substr($type, -5) === '|null') {
                $nullable = true;
                $type = substr($type, 0, -5);
            }

            if ($value === null) {
                if ($nullable) {
                    continue;
                }

                return 'invalid_params';
            }

            // **Float reddi** (§7.1 kural 7): `bool` ve `int` için `is_float` önce sorulur,
            // çünkü `is_int(1.0)` false olsa da `true`/`false` karşılaştırmaları gevşektir.
            if ($type === 'string' && ! is_string($value)) {
                return 'invalid_params';
            }

            if ($type === 'bool' && ! is_bool($value)) {
                return 'invalid_params';
            }

            if ($type === 'int' && ! is_int($value)) {
                return 'invalid_params';
            }

            if ($type === 'list' && ! is_array($value)) {
                return 'invalid_params';
            }

            if (is_float($value)) {
                return 'invalid_params';
            }

            if (isset($rule['max']) && is_array($value) && count($value) > (int) $rule['max']) {
                return 'invalid_params';
            }

            if (isset($rule['values'])) {
                if (is_string($value) && ! in_array($value, $rule['values'], true)) {
                    return 'invalid_params';
                }

                /*
                 * **Listeler için de kapalı küme** (A4 Adım 21): `list` tipinde `values`
                 * yok sayılsaydı, bilinmeyen bir blok adı şemayı geçer ve `execute`ın içinde
                 * "yok sayılır"dı — sessiz yanlış başarı. Küme **iki tarafta** kapalıdır.
                 */
                if (is_array($value)) {
                    foreach ($value as $item) {
                        if (! is_string($item) || ! in_array($item, $rule['values'], true)) {
                            return 'invalid_params';
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param string $code
     * @return array{status: string, result: null, error_code: string}
     */
    private function rejected($code)
    {
        return array('status' => 'rejected', 'result' => null, 'error_code' => (string) $code);
    }

    /**
     * @return list<string>
     */
    public static function signedKeys()
    {
        return array('actor', 'expires_at', 'id', 'issued_at', 'nonce', 'params', 'type');
    }
}
