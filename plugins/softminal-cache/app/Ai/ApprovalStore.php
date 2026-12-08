<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Where approval requests are kept. ApprovalDbStore is the real one (table smch_ai_approvals); unit
 * tests use an in-memory copy with the same rules.
 *
 * Status: waiting → approved → running → done | failed, or waiting → denied, or waiting | approved →
 * expired. Every change of status is a conditional update (only while the row still has the expected
 * status and, where asked, has not run out), so two calls at once can never both use one approval.
 *
 * @phpstan-type Request array{id: int, created: int, token_id: string, token_name: string, user_id: int, tool: string, args_hash: string, input: string, summary: string, details: list<string>, status: string, expires: int, decided: int, decided_by: int, used: int, result: string}
 */
interface ApprovalStore
{
    /**
     * @param array<string, mixed> $row A Request without its id.
     * @return int The new id (0 when it could not be stored).
     */
    public function add(array $row): int;

    /** @return Request|null */
    public function find(int $id): ?array;

    /**
     * The newest request of this connection for this tool and these arguments.
     *
     * @return Request|null
     */
    public function latest(string $tokenId, string $tool, string $hash): ?array;

    /** Waiting requests of one connection ('' = all connections) that have not run out. */
    public function countWaiting(string $tokenId, int $now): int;

    /** Requests one connection filed since a time. */
    public function countSince(string $tokenId, int $since): int;

    /**
     * Change a request only while it still has the expected values (and, with $aliveAt, while it
     * has not run out at that time). True when the row was changed.
     *
     * @param array<string, int|string> $fields
     * @param array<string, int|string> $expect
     */
    public function update(int $id, array $fields, array $expect, int $aliveAt = 0): bool;

    /**
     * Waiting and approved requests past their time become expired; a run that started more than
     * Approvals::RUN_LIMIT seconds ago without reporting back becomes failed.
     */
    public function expire(int $now): void;

    /**
     * Newest first.
     *
     * @param list<string> $statuses Empty = any status.
     * @return list<Request>
     */
    public function list(array $statuses, int $limit): array;

    /** Finished requests created before $before go, and all but the newest $keep. Waiting ones stay. */
    public function prune(int $before, int $keep): void;
}
