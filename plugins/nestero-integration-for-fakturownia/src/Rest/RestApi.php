<?php

/**
 * REST API bootstrap.
 *
 * @package Nestero\Fakturownia\Rest
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Rest;

use Nestero\Fakturownia\Container;

/**
 * Registers plugin REST routes.
 */
final class RestApi
{
    public function register(): void
    {
        add_action( 'rest_api_init', array( $this, 'registerRoutes' ) );
    }

    /**
     * Register REST routes.
     *
     * Admin renderuje się klasycznym PHP — REST zostaje tylko tam, gdzie UI
     * faktycznie go używa (test połączenia, lista działów). Webhook Fakturowni
     * obsługuje wersja Pro (synchronizacja KSeF).
     */
    public function registerRoutes(): void
    {
        ( new ConnectionController( Container::getInstance()->connectionStatus(), Container::getInstance()->settings() ) )->registerRoutes();
        ( new DepartmentsController( Container::getInstance()->departments() ) )->registerRoutes();
    }
}
