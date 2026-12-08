<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

/**
 * Komut **yürütmeyi reddetti** ve sebebi kanonik bir `error_code`dur ([`03`] §3.5.1).
 *
 * **Neden istisna:** `CommandRunner::execute()` normalde `succeeded` döner. Bir komutun
 * "yapamam" demesi için üç seçenek vardı: (a) `result` içine sahte bir durum alanı koymak,
 * (b) her komutun kendi sonuç zarfını üretmesi, (c) istisna. (a) ve (b) durum/`error_code`
 * eşlemesini komutlara dağıtırdı; `CommandChannel`ın `Throwable` yakalayıcısı ise her reddi
 * `internal_error`a indirger ve **sebebi kaybederdi** (`disk_full` ≠ `internal_error`).
 * İstisna, durumu **tek** yerde (`CommandRunner`) zarfa çevirir.
 *
 * `rejected`/`unsupported`/`failed` **terminal**dir ([`03`] §3.5): panel bunları görünce
 * komutu kapatır ve kullanıcıya `error_code` ile birlikte gösterir.
 */
final class CommandRefused extends \RuntimeException
{
    /** @var string */
    private $status;

    /** @var string */
    private $errorCode;

    /** @var array<string, mixed> */
    private $result;

    /**
     * @param array<string, mixed> $result
     */
    private function __construct($status, $errorCode, array $result)
    {
        parent::__construct('Komut reddedildi: '.$status.' ('.$errorCode.')');

        $this->status = (string) $status;
        $this->errorCode = (string) $errorCode;
        $this->result = $result;
    }

    /**
     * @param array<string, mixed> $result
     * @return self
     */
    public static function rejected($errorCode, array $result = array())
    {
        return new self('rejected', $errorCode, $result);
    }

    /**
     * @param array<string, mixed> $result
     * @return self
     */
    public static function unsupported($errorCode, array $result = array())
    {
        return new self('unsupported', $errorCode, $result);
    }

    /**
     * @param array<string, mixed> $result
     * @return self
     */
    public static function failed($errorCode, array $result = array())
    {
        return new self('failed', $errorCode, $result);
    }

    /**
     * @return string
     */
    public function status()
    {
        return $this->status;
    }

    /**
     * @return string
     */
    public function errorCode()
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function result()
    {
        return $this->result;
    }
}
