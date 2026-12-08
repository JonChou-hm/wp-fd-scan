<?php
namespace Builderius\Bundle\TemplateBundle\Location\Registry;

use Builderius\Bundle\TemplateBundle\Location\BuilderiusTemplateLocationInterface;

class BuilderiusTemplateLocationsRegistry implements BuilderiusTemplateLocationsRegistryInterface
{
    private array $locations = [];
    private int $priorityCounter = 0;

    public function addLocation(BuilderiusTemplateLocationInterface $location): static
    {
        $this->locations[] = [
            'location' => $location,
            'priority' => $this->priorityCounter++,
        ];

        return $this;
    }

    public function getLocations(): array
    {
        usort($this->locations, function ($a, $b) {
            return $b['priority'] <=> $a['priority'];
        });

        return array_map(fn($entry) => $entry['location'], $this->locations);
    }

    public function getLocation(string $name): ?BuilderiusTemplateLocationInterface
    {
        foreach ($this->locations as $entry) {
            if ($entry['location']->getName() === $name) {
                return $entry['location'];
            }
        }

        return null;
    }

    public function hasLocation(string $name): bool
    {
        foreach ($this->locations as $entry) {
            if ($entry['location']->getName() === $name) {
                return true;
            }
        }

        return false;
    }
}
