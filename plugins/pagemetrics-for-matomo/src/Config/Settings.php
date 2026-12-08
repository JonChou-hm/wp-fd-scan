<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Config;

final class Settings
{
    private string $matomoUrl;

    private ?string $authToken;

    private ?int $defaultSiteId;

    private bool $downloadTrackingEnabled;

    private bool $aiAssistantTrackingEnabled;

    private int $httpTimeout;

    public static function fromArray(array $data): self
    {
        $settings = new self();
        $settings->matomoUrl = self::sanitizeUrl($data['matomo_url'] ?? '');
        $settings->authToken = self::sanitizeToken($data['auth_token'] ?? '');
        $settings->defaultSiteId = self::sanitizeSiteId($data['default_site_id'] ?? null);
        $settings->downloadTrackingEnabled = filter_var($data['download_tracking_enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $settings->aiAssistantTrackingEnabled = filter_var($data['ai_assistant_tracking_enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $settings->httpTimeout = self::sanitizeTimeout($data['http_timeout'] ?? 3);

        return $settings;
    }

    private function __construct()
    {
        $this->matomoUrl = '';
        $this->authToken = null;
        $this->defaultSiteId = null;
        $this->downloadTrackingEnabled = false;
        $this->aiAssistantTrackingEnabled = false;
        $this->httpTimeout = 3;
    }

    public function toArray(): array
    {
        return [
            'matomo_url' => $this->matomoUrl,
            'auth_token' => $this->authToken,
            'default_site_id' => $this->defaultSiteId,
            'download_tracking_enabled' => $this->downloadTrackingEnabled,
            'ai_assistant_tracking_enabled' => $this->aiAssistantTrackingEnabled,
            'http_timeout' => $this->httpTimeout,
        ];
    }

    public function matomoUrl(): string
    {
        return $this->matomoUrl;
    }

    public function authToken(): ?string
    {
        return $this->authToken;
    }

    public function defaultSiteId(): ?int
    {
        return $this->defaultSiteId;
    }

    public function downloadTrackingEnabled(): bool
    {
        return $this->downloadTrackingEnabled;
    }

    public function aiAssistantTrackingEnabled(): bool
    {
        return $this->aiAssistantTrackingEnabled;
    }

    public function httpTimeout(): int
    {
        return $this->httpTimeout;
    }

    public function isReadyForTracking(): bool
    {
        return $this->matomoUrl !== '' && $this->defaultSiteId !== null && $this->defaultSiteId > 0;
    }

    private static function sanitizeUrl(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = filter_var($value, FILTER_SANITIZE_URL);

        if (!filter_var($value, FILTER_VALIDATE_URL)) {
            return '';
        }

        return $value;
    }

    private static function sanitizeToken(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function sanitizeSiteId($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $intValue = (int) $value;

        return $intValue > 0 ? $intValue : null;
    }

    private static function sanitizeTimeout($value): int
    {
        $timeout = (int) $value;

        if ($timeout <= 0) {
            $timeout = 3;
        }

        if ($timeout > 15) {
            $timeout = 15;
        }

        return $timeout;
    }
}
