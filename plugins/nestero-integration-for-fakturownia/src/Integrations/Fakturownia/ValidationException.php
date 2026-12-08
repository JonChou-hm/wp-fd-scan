<?php

/**
 * Fakturownia rejected the document data (HTTP 422).
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;

/**
 * The API refused the data — retrying the same payload gives the same answer.
 *
 * Wcześniej 422 był zwykłym wyjątkiem i wracał w ponowieniach przez dobę,
 * a kolizja `oid_unique` („ten dokument już istnieje") wyglądała tak samo jak
 * każdy inny błąd.
 */
final class ValidationException extends Exception
{
    /**
     * @param array<string, array<int, string>> $fields Pole => komunikaty z API.
     */
    public function __construct( string $message, private readonly array $fields = array() )
    {
        parent::__construct( $message, 422 );
    }

    /**
     * Field errors returned by the API.
     *
     * @return array<string, array<int, string>>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * Whether the API complained about the given field.
     */
    public function hasField( string $field ): bool
    {
        return isset( $this->fields[ $field ] );
    }
}
