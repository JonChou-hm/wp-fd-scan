<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

interface StateRepositoryInterface
{
    public function find(string $slug): ?StateRecord;

    public function save(StateRecord $record): void;

    /** @return StateRecord[] Lowest trust score first; unscored rows last. */
    public function all(): array;

    /** @return string[] */
    public function slugs(): array;

    public function setMuted(string $slug, bool $muted): void;

    public function delete(string $slug): void;
}
