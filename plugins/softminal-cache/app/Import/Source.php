<?php

namespace SoftminalCache\App\Import;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * One plugin we can bring settings over from. `read()` looks at what the plugin stored (even if it
 * has since been deactivated) and `map()` turns that into our settings. `map()` is a pure function of
 * the array it is given, so it can be tested with sample data.
 */
interface Source
{
    /** Short stable id, used in the REST API and in saved state. */
    public function id(): string;

    /** Name shown to people. */
    public function name(): string;

    /** Folder of the plugin, to tell whether it is still active. */
    public function folder(): string;

    /**
     * What the plugin stored, or null when it never ran on this site. Never throws.
     *
     * @param callable(string): mixed $option Reads a WordPress option (false when missing).
     * @return array<string, mixed>|null
     */
    public function read(callable $option): ?array;

    /**
     * @param array<string, mixed> $raw What read() returned.
     * @return array{settings: array<string, mixed>, imported: list<string>, skipped: list<string>}
     */
    public function map(array $raw): array;
}
