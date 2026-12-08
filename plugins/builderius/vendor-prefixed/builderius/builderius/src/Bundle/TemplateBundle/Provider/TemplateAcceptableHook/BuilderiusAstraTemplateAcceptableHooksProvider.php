<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateAcceptableHook;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateAcceptableHookInterface;

class BuilderiusAstraTemplateAcceptableHooksProvider implements BuilderiusTemplateAcceptableHooksProviderInterface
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
        $theme = wp_get_theme();

        if ( 'Astra' === $theme->get('Name') || 'astra' === $theme->template ) {
            return true;
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function getAcceptableHooks(): array
    {
        return $this->hooks;
    }
}