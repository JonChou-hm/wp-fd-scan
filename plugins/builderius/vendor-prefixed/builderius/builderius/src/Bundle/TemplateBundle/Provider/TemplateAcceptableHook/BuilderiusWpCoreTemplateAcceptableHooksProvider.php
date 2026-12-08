<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateAcceptableHook;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateAcceptableHookInterface;

class BuilderiusWpCoreTemplateAcceptableHooksProvider implements BuilderiusTemplateAcceptableHooksProviderInterface
{
    /**
     * @var BuilderiusTemplateAcceptableHookInterface[]
     */
    private array $hooks = [];

    public function addHook(BuilderiusTemplateAcceptableHookInterface $hook): static
    {
        $this->hooks[] = $hook;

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
        return $this->hooks;
    }
}