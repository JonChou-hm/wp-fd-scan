<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateAcceptableHook;

class BuilderiusCompositeTemplateAcceptableHooksProvider implements BuilderiusTemplateAcceptableHooksProviderInterface
{
    /**
     * @var BuilderiusTemplateAcceptableHooksProviderInterface[]
     */
    private array $providers;

    public function addProvider(BuilderiusTemplateAcceptableHooksProviderInterface $provider): static
    {
        $this->providers[] = $provider;

        return $this;
    }

    public function isAcceptable(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function getAcceptableHooks(): array
    {
        $hooks = [];
        foreach ($this->providers as $provider) {
            if (true === $provider->isAcceptable()) {
                foreach ($provider->getAcceptableHooks() as $hook) {
                    $hooks[$hook->getName()] = $hook;
                }
            }
        }

        return $hooks;
    }
}