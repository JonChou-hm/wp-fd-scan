<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Each checked file's last known state. A component is 'core',
 * 'plugin:<slug>', 'theme:<stylesheet>' or 'uploads'; a path is relative to
 * that component's root. A row: hash, source ('official' or 'baseline'),
 * state ('ok', 'changed', 'added', 'missing' or 'expected'), version, checked.
 */
interface FileRepositoryInterface
{
    /** @return array{hash: string, source: string, state: string, version: string, checked: int}|null */
    public function get(string $component, string $path): ?array;

    public function put(string $component, string $path, array $row): void;

    /** @return array<string, array> path => row */
    public function forComponent(string $component): array;

    public function deleteComponent(string $component): void;

    /**
     * Forgets one file. An unexpected file that is gone is fixed, not
     * missing; OwnerTrail Pro also calls this once it has quarantined one.
     *
     * @since 1.3.0
     */
    public function delete(string $component, string $path): void;
}
