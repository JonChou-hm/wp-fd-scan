<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

/**
 * Optional capability for CPT config providers that can also export/import
 * custom taxonomy configurations.
 *
 * Kept separate from ImportExportCptConfigProviderInterface on purpose: the CPT
 * interface is implemented in the Pro plugin, so adding methods to it would
 * fatal any Pro provider that hasn't been updated yet when the free plugin
 * updates first. Providers implement this interface additively when they gain
 * taxonomy support; callers must check `instanceof` before using it.
 */
interface ImportExportTaxonomyConfigProviderInterface
{
    /**
     * Returns an array of custom taxonomy slugs registered by this plugin.
     *
     * @return string[]
     */
    public function getRegisteredTaxonomies(): array;

    /**
     * Exports the taxonomy configuration for the given slug.
     *
     * @return array|null Configuration array, or null if not found.
     */
    public function exportTaxonomyConfig(string $slug): ?array;

    /**
     * Imports a taxonomy configuration on the target site.
     */
    public function importTaxonomyConfig(array $config): bool;

    /**
     * Deletes a taxonomy configuration by its slug.
     */
    public function deleteTaxonomyConfig(string $slug): bool;
}
