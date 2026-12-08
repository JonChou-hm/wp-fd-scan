<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class BeforeSetupThemeHook extends AbstractFilter
{
    private BuilderiusRuntimeObjectCache $cache;

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args): void
    {
        global $wp_filter;
        foreach ($wp_filter as $fName => $fHook) {
            $this->cache->set(sprintf('%s_before', $fName), $fHook);
        }
    }
}