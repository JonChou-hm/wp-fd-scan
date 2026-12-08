<?php

/**
 * Read access to document records for extensions.
 *
 * @package Nestero\Fakturownia\Api
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Api;

use Nestero\Fakturownia\Infrastructure\Persistence\InvoiceRepository;

/**
 * The slice of the document table an extension is allowed to use.
 *
 * Repozytorium zostaje wewnętrzne: ma metody, które zakładają wiedzę o stanach
 * i kolejce, i będzie się zmieniać razem z wtyczką. Rozszerzenie potrzebuje
 * czterech odczytów i jednego zapisu — dokładnie tyle tu jest. Wiersze powstają
 * i są domykane przez `Api::enqueueDocument()`, nie przez rozszerzenie.
 */
final class DocumentsGateway
{
    public function __construct( private readonly InvoiceRepository $repository )
    {
    }

    /**
     * Document for an order, by kind and refund.
     *
     * @return array<string, mixed>|null
     */
    public function findByOrder( int $order_id, string $document_kind = 'vat', int $refund_id = 0 ): ?array
    {
        return $this->repository->findByOrder( $order_id, $document_kind, $refund_id );
    }

    /**
     * Every document recorded for an order, oldest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllByOrder( int $order_id ): array
    {
        return $this->repository->findAllByOrder( $order_id );
    }

    /**
     * Single record by local ID.
     *
     * @return array<string, mixed>|null
     */
    public function findById( int $id ): ?array
    {
        return $this->repository->findById( $id );
    }

    /**
     * Documents issued against a parent document, oldest first.
     *
     * Korekty do jednego zamówienia tworzą łańcuch — kolejna liczy się od stanu
     * po poprzednich, więc rozszerzenie musi znać je wszystkie.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByParent( int $parent_invoice_row_id ): array
    {
        return $this->repository->findByParent( $parent_invoice_row_id );
    }

    /**
     * Documents matching a filter, page by page.
     *
     * Eksport i raport przechodzą po tysiącach wierszy — muszą brać je porcjami,
     * a nie ładować całą tabelę do pamięci. Filtry są te same, co na ekranie
     * Dokumentów: `state`, `document_kind`, `source`, `order_id`, `search`,
     * `date_from`, `date_to`, `gov_status`.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function find(
        array $filters = array(),
        string $orderby = 'created_at',
        string $order = 'DESC',
        int $per_page = 20,
        int $offset = 0
    ): array {
        return $this->repository->findPaginated( $filters, $orderby, $order, $per_page, $offset );
    }

    /**
     * Find the next batch after a `(created_at, id)` cursor.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findAfterCursor( array $filters = array(), ?string $created_at = null, int $id = 0, int $limit = 500 ): array
    {
        return $this->repository->findAfterCursor( $filters, $created_at, $id, $limit );
    }

    /**
     * How many documents match a filter.
     *
     * @param array<string, mixed> $filters
     */
    public function count( array $filters = array() ): int
    {
        return $this->repository->countFiltered( $filters );
    }

    /**
     * Point a document at the one it corrects.
     *
     * Jedyny zapis, jakiego rozszerzenie potrzebuje: resztę wiersza wypełnia
     * wtyczka bezpłatna po odpowiedzi Fakturowni.
     */
    public function linkParent( int $document_id, int $parent_invoice_row_id ): void
    {
        $this->repository->update(
            $document_id,
            array( 'parent_invoice_row_id' => $parent_invoice_row_id )
        );
    }
}
