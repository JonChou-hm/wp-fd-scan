<?php

namespace Builderius\Bundle\TemplateBundle\Location\Registry;

use Builderius\Bundle\TemplateBundle\Location\BuilderiusTemplateLocationInterface;

interface BuilderiusTemplateLocationsRegistryInterface
{
    /**
     * @return BuilderiusTemplateLocationInterface[]
     */
    public function getLocations(): array;

    public function getLocation(string $name): ?BuilderiusTemplateLocationInterface;

    public function hasLocation(string $name): bool;
}
