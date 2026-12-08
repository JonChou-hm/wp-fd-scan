<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

interface ImportExportCptConfigProvidersProviderInterface
{
    public function addProvider(ImportExportCptConfigProviderInterface $provider): static;

    /**
     * @return ImportExportCptConfigProviderInterface[]
     */
    public function getProviders(): array;

    /**
     * @return ImportExportCptConfigProviderInterface[]
     */
    public function getActiveProviders(): array;

    /**
     * Returns the provider that manages the given post type slug, or null.
     */
    public function getProviderForPostType(string $slug): ?ImportExportCptConfigProviderInterface;

    /**
     * Returns the provider by its plugin name, or null.
     */
    public function getProviderByName(string $pluginName): ?ImportExportCptConfigProviderInterface;

    /**
     * Returns all CPT slugs registered across all active providers.
     *
     * @return string[]
     */
    public function getAllRegisteredPostTypes(): array;

    /**
     * Returns all custom taxonomy slugs registered across all active providers.
     *
     * @return string[]
     */
    public function getAllRegisteredTaxonomies(): array;
}
