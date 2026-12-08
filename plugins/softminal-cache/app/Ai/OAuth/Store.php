<?php

namespace SoftminalCache\App\Ai\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Where registered apps (clients) and sign-in grants are kept. DbStore is the real one (two tables);
 * unit tests use an in-memory copy. Only keyed hashes of codes and tokens are ever stored.
 *
 * A grant is one connection: it starts "pending" with a one-time code and becomes "active" when the
 * app exchanges the code; it then holds the current access token and refresh token (as hashes) and the
 * hashes of earlier refresh tokens, so a reused one can be recognised. Revoking deletes the row.
 *
 * @phpstan-type Client array{client_id: string, secret_hash: string, name: string, redirect_uris: list<string>, auth_method: string, created: int, last_used: int}
 * @phpstan-type Grant array{grant_id: string, client_id: string, user_id: int, level: string, status: string, resource: string, redirect_uri: string, redirect_given: bool, code_challenge: string, code_hash: string, code_expires: int, access_hash: string, access_expires: int, refresh_hash: string, refresh_expires: int, old_refresh: list<string>, ends: int, created: int, last_used: int}
 */
interface Store
{
    /** @param Client $client */
    public function addClient(array $client): void;

    /** @return Client|null */
    public function client(string $clientId): ?array;

    public function touchClient(string $clientId, int $now): void;

    public function countClients(): int;

    /**
     * The oldest client that never connected, has no sign-in grant (pending or active) and was registered
     * before $createdBefore, so a full list makes room for a new one. Null when none may go.
     */
    public function oldestUnusedClient(int $createdBefore): ?string;

    public function deleteClient(string $clientId): void;

    /** @param Grant $grant */
    public function addGrant(array $grant): void;

    /**
     * The grant whose current code, access token or refresh token has this hash.
     *
     * @param 'code_hash'|'access_hash'|'refresh_hash' $column
     * @return Grant|null
     */
    public function grantBy(string $column, string $hash): ?array;

    /**
     * The grant that once had this refresh token (it was replaced since).
     *
     * @return Grant|null
     */
    public function grantWithOldRefresh(string $hash): ?array;

    /**
     * Change a grant only while it is still as expected (status, current refresh hash): the database
     * does the check and the change in one step, so two requests can never both use the same code or
     * refresh token.
     *
     * @param array<string, int|string|bool|list<string>> $fields
     * @param array<string, string>                        $expect column => value that must still be there
     */
    public function updateGrant(string $grantId, array $fields, array $expect = []): bool;

    public function deleteGrant(string $grantId): bool;

    /**
     * Active grants (connections), oldest first.
     *
     * @return list<Grant>
     */
    public function activeGrants(): array;

    /**
     * Remove what can never be used again: codes not exchanged in time, connections past their end
     * or whose refresh token ran out, apps registered more than $unusedFor seconds ago that never
     * connected, and apps with no connection left that were last used before $idleFor seconds ago.
     */
    public function prune(int $now, int $unusedFor, int $idleFor): void;
}
