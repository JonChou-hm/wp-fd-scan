<?php

/**
 * Cached connection status for the admin dashboard.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;
use Nestero\Fakturownia\Infrastructure\Settings\Credentials;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Integrations\Fakturownia\AuthException;
use Nestero\Fakturownia\Integrations\Fakturownia\FakturowniaProvider;

/**
 * Checks and caches the Fakturownia API connection status.
 *
 * Status ma cztery stany (FR-C-05), bo każdy wymaga innej reakcji sklepu:
 * `connected`, `auth_error` (popraw token), `unavailable` (API/sieć — czekaj),
 * `not_configured` (jeszcze nic nie ustawiono).
 */
final class ConnectionStatus
{
    public const STATE_CONNECTED      = 'connected';
    public const STATE_AUTH_ERROR     = 'auth_error';
    public const STATE_UNAVAILABLE    = 'unavailable';
    public const STATE_NOT_CONFIGURED = 'not_configured';
    public const STATE_UNKNOWN        = 'unknown';

    /**
     * Background job refreshing the cached status.
     */
    public const REFRESH_HOOK = 'nestero_fakt_refresh_connection';

    private const TRANSIENT_NAME = 'nestero_fakt_connection_status';

    /**
     * How long a check result stays valid.
     *
     * Godzina: status odświeża też dobowa kontrola, przycisk „Sprawdź teraz" i
     * każdy zapis ustawień połączenia. Krótszy czas oznaczał zapytanie do API
     * przy prawie każdym wejściu na pulpit.
     */
    private const TTL_SECONDS = HOUR_IN_SECONDS;

    public function __construct(
        private readonly FakturowniaProvider $provider,
        private readonly ?Settings $settings = null,
        private readonly ?Credentials $credentials = null
    ) {
    }

    /**
     * Cached status without ever calling the API from the current request.
     *
     * Pulpit nie może czekać na Fakturownię: przy niedostępnym API render
     * wisiał do upływu timeoutu (domyślnie 15 s). Bez świeżego wyniku zwracamy
     * stan „sprawdzanie" i zlecamy sprawdzenie w tle.
     *
     * @return array<string, mixed>
     */
    public function cachedStatus(): array
    {
        $cached = get_transient( self::TRANSIENT_NAME );

        if ( is_array( $cached ) && isset( $cached['ok'], $cached['message'], $cached['checked_at'], $cached['state'] ) ) {
            return $cached;
        }

        if ( ! $this->isConfigured() ) {
            return $this->check();
        }

        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( self::REFRESH_HOOK, array(), 'nestero_fakt', true );
        }

        return array(
            'ok'         => false,
            'state'      => self::STATE_UNKNOWN,
            'message'    => __( 'The connection is being checked in the background. Refresh the page in a moment or use "Check now".', 'nestero-integration-for-fakturownia' ),
            'checked_at' => 0,
        );
    }

    /**
     * Run a fresh connection check and cache the result.
     *
     * @return array<string, mixed>
     */
    public function refresh(): array
    {
        $status = $this->check();

        set_transient( self::TRANSIENT_NAME, $status, self::TTL_SECONDS );

        return $status;
    }

    /**
     * Clear cached status.
     */
    public function clear(): void
    {
        delete_transient( self::TRANSIENT_NAME );
    }

    /**
     * Check details typed in the form, without saving or caching them.
     *
     * @param string $subdomain Subdomena po sanityzacji.
     * @param string $token     Token z formularza; pusty znaczy „zapisany".
     * @return array<string, mixed>
     */
    public function probe( string $subdomain, string $token ): array
    {
        $token = $token !== '' ? $token : ( $this->credentials !== null ? $this->credentials->getToken() : '' );

        if ( $subdomain === '' || $token === '' ) {
            return $this->notConfigured();
        }

        return $this->evaluate(
            function () use ( $subdomain, $token ): void {
                $this->provider->testConnectionWith( $subdomain, $token );
            }
        );
    }

    /**
     * Run the connection check.
     *
     * @return array<string, mixed>
     */
    private function check(): array
    {
        if ( ! $this->isConfigured() ) {
            return $this->notConfigured();
        }

        return $this->evaluate(
            function (): void {
                $this->provider->testConnection();
            }
        );
    }

    /**
     * Status for missing details.
     *
     * @return array<string, mixed>
     */
    private function notConfigured(): array
    {
        return array(
            'ok'         => false,
            'state'      => self::STATE_NOT_CONFIGURED,
            'message'    => __( 'The connection is not configured — enter the subdomain and the API token.', 'nestero-integration-for-fakturownia' ),
            'checked_at' => time(),
        );
    }

    /**
     * Turn one API call into one of the four connection states.
     *
     * @param callable(): void $call Wywołanie API rzucające wyjątkiem przy błędzie.
     * @return array<string, mixed>
     */
    private function evaluate( callable $call ): array
    {
        try {
            $call();

            return array(
                'ok'         => true,
                'state'      => self::STATE_CONNECTED,
                'message'    => __( 'The connection to Fakturownia works.', 'nestero-integration-for-fakturownia' ),
                'checked_at' => time(),
            );
        } catch ( AuthException $e ) {
            return array(
                'ok'         => false,
                'state'      => self::STATE_AUTH_ERROR,
                'message'    => __( 'Wrong token or missing permissions — generate a new API code in your Fakturownia panel.', 'nestero-integration-for-fakturownia' ),
                'checked_at' => time(),
            );
        } catch ( Exception $e ) {
            return array(
                'ok'         => false,
                'state'      => self::STATE_UNAVAILABLE,
                'message'    => $e->getMessage(),
                'checked_at' => time(),
            );
        }
    }

    /**
     * Whether subdomain and token are present at all.
     */
    private function isConfigured(): bool
    {
        $settings    = $this->settings ?? new Settings();
        $credentials = $this->credentials;

        if ( $settings->subdomain() === '' ) {
            return false;
        }

        return $credentials === null || $credentials->getToken() !== '';
    }
}
