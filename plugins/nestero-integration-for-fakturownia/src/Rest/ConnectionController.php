<?php

/**
 * REST controller for the connection check.
 *
 * @package Nestero\Fakturownia\Rest
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Rest;

use Nestero\Fakturownia\Application\ConnectionStatus;
use Nestero\Fakturownia\Domain\Validation\ConnectionInput;
use Nestero\Fakturownia\Infrastructure\Settings\Settings;
use Nestero\Fakturownia\Security\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Backs the "Check now" / "Test connection" buttons.
 *
 * GET sprawdza zapisane dane i odświeża status na pulpicie. POST sprawdza dane
 * wpisane w formularzu ustawień — bez zapisu i bez cache — żeby wynik testu
 * dotyczył tego, co użytkownik widzi w polach.
 *
 * Trasa zapisu połączenia (`/connection/settings`) zniknęła: interfejs z niej
 * nie korzystał, a omijała walidację tokenu i jego przywracanie po nieudanym
 * teście, które ma formularz ustawień. Odpowiedź nie niesie treści z API.
 */
final class ConnectionController
{
    public function __construct(
        private readonly ConnectionStatus $connectionStatus,
        private readonly Settings $settings
    ) {
    }

    /**
     * Register routes.
     */
    public function registerRoutes(): void
    {
        register_rest_route(
            'nestero-fakt/v1',
            '/connection/test',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'test' ),
                    'permission_callback' => array( $this, 'checkPermission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'testDetails' ),
                    'permission_callback' => array( $this, 'checkPermission' ),
                    'args'                => array(
                        'subdomain' => array(
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => static fn ( $value ): string => ConnectionInput::sanitizeSubdomain( sanitize_text_field( (string) $value ) ),
                        ),
                        'token'     => array(
                            'type'              => 'string',
                            'default'           => '',
                            'sanitize_callback' => static fn ( $value ): string => sanitize_text_field( (string) $value ),
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Check the saved connection and refresh the cached status.
     */
    public function test( WP_REST_Request $request ): WP_REST_Response|WP_Error
    {
        $throttled = $this->throttled();

        if ( $throttled !== null ) {
            return $throttled;
        }

        return $this->respond(
            $this->connectionStatus->refresh(),
            __( 'The connection works.', 'nestero-integration-for-fakturownia' )
        );
    }

    /**
     * Check the details typed in the settings form, without saving them.
     */
    public function testDetails( WP_REST_Request $request ): WP_REST_Response|WP_Error
    {
        $subdomain = (string) $request->get_param( 'subdomain' );
        $token     = (string) $request->get_param( 'token' );
        $problem   = ConnectionInput::problem( $subdomain, $token, $token === '' ? 'saved' : '', $this->settings->subdomain() );

        if ( $problem !== null ) {
            return new WP_Error( 'nestero_fakt_invalid_details', $problem, array( 'status' => 400 ) );
        }

        $throttled = $this->throttled();

        if ( $throttled !== null ) {
            return $throttled;
        }

        return $this->respond(
            $this->connectionStatus->probe( $subdomain, $token ),
            __( 'These details work. Save the settings to keep them.', 'nestero-integration-for-fakturownia' )
        );
    }

    /**
     * One outbound probe per user every few seconds.
     *
     * Test blokuje żądanie do upływu timeoutu (do 120 s) — seria kliknięć
     * trzymałaby tyle samo otwartych połączeń do Fakturowni.
     */
    private function throttled(): ?WP_Error
    {
        $key = 'nestero_fakt_probe_' . get_current_user_id();

        if ( get_transient( $key ) ) {
            return new WP_Error(
                'nestero_fakt_too_many_checks',
                __( 'The connection was checked a moment ago — wait a few seconds before trying again.', 'nestero-integration-for-fakturownia' ),
                array( 'status' => 429 )
            );
        }

        set_transient( $key, 1, 5 );

        return null;
    }

    /**
     * Permission check.
     */
    public function checkPermission(): bool
    {
        return Capabilities::canManageSettings();
    }

    /**
     * Status as a REST answer: only the state and a message for the user.
     *
     * @param array<string, mixed> $status
     */
    private function respond( array $status, string $success_message ): WP_REST_Response|WP_Error
    {
        if ( ! empty( $status['ok'] ) ) {
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'state'   => (string) $status['state'],
                    'message' => $success_message,
                ),
                200
            );
        }

        return new WP_Error(
            'nestero_fakt_' . sanitize_key( (string) $status['state'] ),
            sanitize_text_field( wp_specialchars_decode( (string) $status['message'], ENT_QUOTES ) ),
            array(
                'status' => 400,
                'state'  => (string) $status['state'],
            )
        );
    }
}
