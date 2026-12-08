<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

interface ImportExportCptConfigProviderInterface
{
    /**
     * Internal plugin identifier (e.g. 'acf', 'metabox').
     */
    public function getPluginName(): string;

    /**
     * Human-readable plugin label (e.g. 'Advanced Custom Fields Pro').
     */
    public function getPluginLabel(): string;

    /**
     * Whether the plugin is installed and active.
     */
    public function isActive(): bool;

    /**
     * Returns an array of CPT slugs registered by this plugin.
     *
     * @return string[]
     */
    public function getRegisteredPostTypes(): array;

    /**
     * Exports the CPT configuration for the given slug.
     *
     * @return array|null Configuration array, or null if not found.
     */
    public function exportCptConfig(string $slug): ?array;

    /**
     * Imports a CPT configuration on the target site.
     */
    public function importCptConfig(array $config): bool;

    /**
     * Returns field groups managed by this plugin.
     *
     * @return array<array{id: string, title: string}>
     */
    public function getFieldGroups(): array;

    /**
     * Exports a field group configuration.
     */
    public function exportFieldGroupConfig(string $identifier): ?array;

    /**
     * Imports a field group configuration on the target site.
     */
    public function importFieldGroupConfig(array $config): bool;

    /**
     * Deletes a field group by its identifier.
     */
    public function deleteFieldGroup(string $identifier): bool;

    /**
     * Deletes a CPT configuration by its slug.
     */
    public function deleteCptConfig(string $slug): bool;
}
