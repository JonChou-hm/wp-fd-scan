<?php

namespace Builderius\Bundle\ThemeBundle\Boot;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Bundle\ThemeBundle\Cache\PageCacheKey;
use Builderius\Swoop\Bundle\KernelBundle\Boot\BootServiceInterface;
use Builderius\Symfony\Component\Cache\CacheItem;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;

class ThemeFrontendEarlyTemplateChanging implements BootServiceInterface
{
    /**
     * @inheritDoc
     */
    public function boot(ContainerInterface $container): void
    {
        if (!PageCacheKey::canServe($_SERVER, $_COOKIE)) {
            return;
        }

        $key = PageCacheKey::forRequest((string)($_SERVER['REQUEST_URI'] ?? ''), $_COOKIE);
        if ($key === null) {
            return;
        }

        try {
            /** @var BuilderiusPersistentObjectCache $persistentCache */
            $persistentCache = $container->get('builderius.cache.persistent');
            /** @var CacheItem $cachedItem */
            $cachedItem = $persistentCache->getItem($key);
            $value = $cachedItem->get();
            if (null !== $value) {
                echo $value;
                exit;
            }
        } catch (\Throwable) {
        }
    }
}
