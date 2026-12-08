<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

class AvailableSingularsProvider extends AbstractLocationConditionArgumentsProvider
{
    /**
     * @var LocationConditionArgumentsProviderInterface[]
     */
    private array $providers = [];

    public function addProvider(LocationConditionArgumentsProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    public function getArguments(): array
    {
        $result = [];
        $seen = [];
        
        foreach ($this->providers as $provider) {
            $arguments = $provider->getArguments();
            foreach ($arguments as $argument) {
                // Use the value as key to avoid duplicates
                $key = $argument['value'] ?? null;
                if ($key !== null && !isset($seen[$key])) {
                    $seen[$key] = true;
                    $result[] = $argument;
                }
            }
        }

        return $this->sort($result);
    }
}
