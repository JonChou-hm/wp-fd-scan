<?php

/**
 * A document needs a decision from the shop owner.
 *
 * @package Nestero\Fakturownia\Application
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Application;

use Exception;

/**
 * Stops the job without a retry and parks the document for review.
 *
 * Przypadki, w których automat nie może rozstrzygnąć sam: w Fakturowni jest
 * już dokument o tym numerze zamówienia, ale z innym nabywcą albo kwotą; albo
 * Fakturownia mówi, że dokument istnieje, a wyszukiwanie go nie zwraca.
 * Ponawianie nie zmieni odpowiedzi — zmienić ją może tylko człowiek.
 */
final class NeedsReviewException extends Exception
{
    /**
     * @param string   $reason              Kod powodu (np. `oid_conflict`, `oid_exists`).
     * @param int|null $candidate_remote_id Dokument znaleziony w Fakturowni, gdy jest.
     */
    public function __construct( string $message, private readonly string $reason, private readonly ?int $candidate_remote_id = null )
    {
        parent::__construct( $message );
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function candidateRemoteId(): ?int
    {
        return $this->candidate_remote_id;
    }
}
