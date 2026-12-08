<?php

namespace Builderius\Bundle\ReleaseBundle\Hook;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;
use Builderius\Bundle\ThemeBundle\Cache\PageCacheKey;

class ClearPublishedReleaseCacheOnCleanTermCacheHook extends AbstractAction
{
    /**
     * @var BuilderiusPersistentObjectCache
     */
    private $persistentCache;

    /**
     * @param BuilderiusPersistentObjectCache $persistentCache
     * @return $this
     */
    public function setPersistentCache(BuilderiusPersistentObjectCache $persistentCache)
    {
        $this->persistentCache = $persistentCache;

        return $this;
    }

    public function getFunction(...$args)
    {
        $this->persistentCache->clear(PageCacheKey::PREFIX);
    }
}