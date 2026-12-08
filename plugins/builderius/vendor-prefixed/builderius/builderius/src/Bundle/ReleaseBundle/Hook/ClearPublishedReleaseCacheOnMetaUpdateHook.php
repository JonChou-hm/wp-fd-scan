<?php

namespace Builderius\Bundle\ReleaseBundle\Hook;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;
use Builderius\Bundle\ThemeBundle\Cache\PageCacheKey;

class ClearPublishedReleaseCacheOnMetaUpdateHook extends AbstractAction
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
        $objectId = $args[1];
        /** @var \WP_Post $post */
        $post = get_post($objectId);

        if (!$post || ($post && strpos($post->post_type, 'builderius') === false)) {
            $this->persistentCache->clear(PageCacheKey::PREFIX);
        }
    }
}