<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

class ImportExportCptConfigProvidersProvider implements ImportExportCptConfigProvidersProviderInterface
{
    /**
     * @var ImportExportCptConfigProviderInterface[]
     */
    private array $providers = [];

    public function addProvider(ImportExportCptConfigProviderInterface $provider): static
    {
        $this->providers[$provider->getPluginName()] = $provider;

        return $this;
    }

    public function getProviders(): array
    {
        return $this->providers;
    }

    public function getActiveProviders(): array
    {
        return array_filter($this->providers, fn(ImportExportCptConfigProviderInterface $p) => $p->isActive());
    }

    public function getProviderForPostType(string $slug): ?ImportExportCptConfigProviderInterface
    {
        foreach ($this->providers as $provider) {
            if (in_array($slug, $provider->getRegisteredPostTypes(), true)) {
                return $provider;
            }
        }

        return null;
    }

    public function getProviderByName(string $pluginName): ?ImportExportCptConfigProviderInterface
    {
        return $this->providers[$pluginName] ?? null;
    }

    public function getAllRegisteredPostTypes(): array
    {
        $types = [];
        foreach ($this->getActiveProviders() as $provider) {
            $types = array_merge($types, $provider->getRegisteredPostTypes());
        }

        return array_unique($types);
    }

    public function getAllRegisteredTaxonomies(): array
    {
        $taxonomies = [];
        foreach ($this->getActiveProviders() as $provider) {
            // Taxonomy support is optional — a Pro provider that hasn't been
            // updated yet won't implement the taxonomy interface.
            if (!$provider instanceof ImportExportTaxonomyConfigProviderInterface) {
                continue;
            }
            $taxonomies = array_merge($taxonomies, $provider->getRegisteredTaxonomies());
        }

        return array_unique($taxonomies);
    }
}
