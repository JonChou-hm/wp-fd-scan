<?php

/**
 * Sending to Fakturownia is paused on this copy of the site.
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;

/**
 * The site runs under another address or outside production.
 *
 * Rzucany przed każdym zapisem w Fakturowni (dokument, klient, e-mail, zmiana
 * statusu). Odczyt — test połączenia, PDF — działa dalej.
 */
final class SiteMovedException extends Exception
{
    /**
     * @param string $reason `site_moved` albo `non_production`.
     */
    public function __construct( string $message, private readonly string $reason )
    {
        parent::__construct( $message );
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
