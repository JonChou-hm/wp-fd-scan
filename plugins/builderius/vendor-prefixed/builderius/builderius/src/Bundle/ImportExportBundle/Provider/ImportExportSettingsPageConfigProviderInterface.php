<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

/**
 * Optional capability for CPT config providers that can also export/import
 * settings page configurations along with the option values they store.
 *
 * Kept separate from ImportExportCptConfigProviderInterface for the same reason
 * as ImportExportTaxonomyConfigProviderInterface: the CPT interface is
 * implemented in the Pro plugin, so adding methods to it would fatal any Pro
 * provider that hasn't been updated yet when the free plugin updates first.
 * Providers implement this interface additively; callers must check `instanceof`
 * before using it.
 *
 * Without this, a release carrying a field group bound to a settings page
 * imports the fields but not the page or its values, and every dynamic data var
 * reading that option resolves to empty on the target site.
 */
interface ImportExportSettingsPageConfigProviderInterface
{
    /**
     * Returns the settings pages managed by this plugin.
     *
     * @return array<array{id: string, title: string}>
     */
    public function getSettingsPages(): array;

    /**
     * Exports a settings page configuration, including its stored option values.
     *
     * @return array|null Configuration array, or null if not found.
     */
    public function exportSettingsPageConfig(string $identifier): ?array;

    /**
     * Imports a settings page configuration on the target site.
     */
    public function importSettingsPageConfig(array $config): bool;

    /**
     * Deletes a settings page by its identifier.
     */
    public function deleteSettingsPageConfig(string $identifier): bool;
}