<?php

namespace Builderius\Bundle\ReleaseBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Bundle\ThemeBundle\Cache\PageCacheKey;

class ClearPublishedReleaseCacheEventListener
{
    public function __construct(private BuilderiusPersistentObjectCache $persistentCache)
    {
    }

    /**
     * End a publish by putting every cached page out of reach, then removing it.
     *
     * The order is deliberate and the bump is the part that matters. Deleting
     * files cannot close the publish race on its own: a request that started
     * before the delete and finishes after it writes what it rendered, which is
     * the release that has just been replaced, and it keeps it for ten hours.
     * Moving the generation forward means that request's key is one nobody will
     * ask for again - see PageCacheKey::epoch() for the full reasoning.
     *
     * The clear then removes the entries that have just become unreachable. It
     * is housekeeping rather than correctness: without it they would sit there
     * until the directory was cleared for some other reason.
     *
     * This runs LAST on each of its events, below the listeners that rewrite the
     * CSS and JS, so that by the time the generation moves there is nothing left
     * in flight that could still be producing the old release's HTML.
     */
    public function invalidate(): void
    {
        PageCacheKey::bumpEpoch();
        $this->persistentCache->clear(PageCacheKey::PREFIX);
    }
}
