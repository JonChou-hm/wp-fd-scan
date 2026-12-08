<?php

/**
 * REST route listing the account's departments.
 *
 * @package Nestero\Fakturownia\Rest
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Rest;

use Exception;
use Nestero\Fakturownia\Application\Departments;
use Nestero\Fakturownia\Security\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Feeds the department pickers on the settings screens.
 *
 * Odpowiedź niesie tylko identyfikator i nazwę działu. Ekran ustawień Pro
 * korzysta z tej samej trasy przez skrypt wtyczki bezpłatnej — bez nowej
 * metody w kontrakcie rozszerzeń.
 */
final class DepartmentsController
{
    public function __construct(
        private readonly Departments $departments
    ) {
    }

    /**
     * Register routes.
     */
    public function registerRoutes(): void
    {
        register_rest_route(
            'nestero-fakt/v1',
            '/departments',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'index' ),
                'permission_callback' => static fn (): bool => Capabilities::canManageSettings(),
            )
        );
    }

    /**
     * List departments, or say why the list is not available.
     */
    public function index( WP_REST_Request $request ): WP_REST_Response|WP_Error
    {
        try {
            $departments = $this->departments->all();
        } catch ( Exception $e ) {
            return new WP_Error(
                'nestero_fakt_departments_unavailable',
                __( 'The department list could not be loaded from Fakturownia. You can still type the department ID.', 'nestero-integration-for-fakturownia' ),
                array( 'status' => 502 )
            );
        }

        $rows = array();

        foreach ( $departments as $id => $name ) {
            $rows[] = array(
                'id'   => (int) $id,
                'name' => $name,
            );
        }

        return new WP_REST_Response( array( 'departments' => $rows ), 200 );
    }
}
