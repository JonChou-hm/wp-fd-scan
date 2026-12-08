<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Http;

/**
 * Panelin cevabı ([`03`] §4/§9.2).
 *
 * `retryAfterSeconds()` **iki biçimi** de kabul eder (HTTP standardı): saniye sayısı
 * (`Retry-After: 30`) ve HTTP tarihi. Yalnız sayıyı desteklemek, tarih gönderen bir
 * proxy'nin arkasında ajanı **yanlış** zamanda yeniden denemeye iter.
 */
final class Response
{
    /** @var int */
    private $statusCode;

    /** @var array<string, string> */
    private $headers;

    /** @var string */
    private $body;

    /**
     * @param int                   $statusCode
     * @param array<string, string> $headers
     * @param string                $body
     */
    public function __construct($statusCode, array $headers = array(), $body = '')
    {
        $this->statusCode = (int) $statusCode;

        $normalized = array();
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = (string) $value;
        }

        $this->headers = $normalized;
        $this->body = (string) $body;
    }

    public function statusCode()
    {
        return $this->statusCode;
    }

    public function isSuccess()
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    public function body()
    {
        return $this->body;
    }

    /**
     * @return array<string, mixed>
     */
    public function json()
    {
        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : array();
    }

    /**
     * `meta.server_time` — saat kayması teşhisi ([`05`] §9).
     *
     * @return string|null
     */
    public function serverTime()
    {
        $payload = $this->json();

        if (isset($payload['meta']['server_time']) && is_string($payload['meta']['server_time'])) {
            return $payload['meta']['server_time'];
        }

        return null;
    }

    /**
     * @return string|null
     */
    public function header($name)
    {
        $key = strtolower((string) $name);

        return isset($this->headers[$key]) ? $this->headers[$key] : null;
    }

    /**
     * @return int|null Saniye
     */
    public function retryAfterSeconds()
    {
        $raw = $this->header('retry-after');

        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $raw = trim($raw);

        if (ctype_digit($raw)) {
            return (int) $raw;
        }

        $timestamp = strtotime($raw);

        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - time());
    }
}
