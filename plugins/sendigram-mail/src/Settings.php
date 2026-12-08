<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail;

/**
 * Typed wrapper over the sendigram_mail_settings option.
 * The single source of truth for the option shape; the rest of the code
 * never touches the raw array keys directly.
 */
class Settings
{
    /** @var string */
    private const OPTION = 'sendigram_mail_settings';

    public function getApiKey(): string
    {
        return (string) ($this->all()['api_key'] ?? '');
    }

    /**
     * Returns the API key masked for display: bullets plus the last 4 characters.
     * The raw key is never exposed to the frontend; the server masks it here.
     */
    public function getMaskedApiKey(): string
    {
        $key = $this->getApiKey();
        $len = strlen($key);

        if ($len === 0) {
            return '';
        }
        if ($len <= 4) {
            return str_repeat('•', $len);
        }

        return str_repeat('•', 8) . substr($key, -4);
    }

    /**
     * Returns the configured API base URL, or the SENDIGRAM_MAIL_API_BASE
     * constant when none is stored. The constant stays the "live" default:
     * users who never customized the URL pick up a changed default on upgrade.
     */
    public function getApiBaseUrl(): string
    {
        $stored = (string) ($this->all()['api_base_url'] ?? '');
        if ($stored !== '') {
            return $stored;
        }

        return defined('SENDIGRAM_MAIL_API_BASE') ? SENDIGRAM_MAIL_API_BASE : '';
    }

    /**
     * Persists only the base URL key; leaves api_key/connection_active intact.
     */
    public function saveApiBaseUrl(string $url): void
    {
        $data = $this->all();
        $data['api_base_url'] = $url;
        update_option(self::OPTION, $data);
    }

    /**
     * Records the result of the most recent sync run (count + unix time),
     * for display on the connection screen.
     */
    public function saveLastSync(int $count, int $time): void
    {
        $data = $this->all();
        $data['last_sync'] = ['count' => $count, 'time' => $time];
        update_option(self::OPTION, $data);
    }

    /**
     * @return array{count:int,time:int}|array{}
     */
    public function getLastSync(): array
    {
        $last = $this->all()['last_sync'] ?? [];

        return is_array($last) ? $last : [];
    }

    public function isConnected(): bool
    {
        return (bool) ($this->all()['connection_active'] ?? false);
    }

    /**
     * Persists both fields atomically (one update_option write).
     */
    public function save(string $apiKey, bool $connected): void
    {
        $data = $this->all();
        $data['api_key'] = $apiKey;
        $data['connection_active'] = $connected;
        update_option(self::OPTION, $data);
    }

    /**
     * Full reset of the connection: clears the key and the active flag.
     */
    public function disconnect(): void
    {
        $this->save('', false);
    }

    /**
     * @return array<string,mixed>
     */
    private function all(): array
    {
        $data = get_option(self::OPTION, []);

        return is_array($data) ? $data : [];
    }
}
