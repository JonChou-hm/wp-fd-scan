<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusPersistentObjectCache;
use Builderius\Bundle\ThemeBundle\Cache\PageCacheKey;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;
use Builderius\Symfony\Component\Cache\CacheItem;
use Builderius\Symfony\Component\Templating\EngineInterface;

class ThemeFrontendLateTemplateChangingHook extends AbstractFilter
{
    /**
     * @var string
     */
    private $templatePath;

    /**
     * @var EngineInterface
     */
    private $templatingEngine;

    /**
     * @var BuilderiusPersistentObjectCache
     */
    private $persistentCache;

    /**
     * @param string $templatePath
     * @return $this
     */
    public function setTemplatePath(string $templatePath)
    {
        $this->templatePath = $templatePath;

        return $this;
    }

    /**
     * @param EngineInterface $templatingEngine
     * @return $this
     */
    public function setTemplatingEngine(EngineInterface $templatingEngine)
    {
        $this->templatingEngine = $templatingEngine;

        return $this;
    }

    /**
     * @param BuilderiusPersistentObjectCache $persistentCache
     * @return $this
     */
    public function setPersistentCache(BuilderiusPersistentObjectCache $persistentCache)
    {
        $this->persistentCache = $persistentCache;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $html = $this->templatingEngine->render($this->templatePath);
        // Every reason not to store this is PageCacheKey's to give. Deciding it
        // here, as this hook used to, is what let a page rendered as somebody
        // else reach the public cache.
        if (PageCacheKey::shouldStore($_SERVER, $_COOKIE, http_response_code())) {
            $key = PageCacheKey::forRequest((string)($_SERVER['REQUEST_URI'] ?? ''), $_COOKIE);
            if ($key !== null) {
                try {
                    /** @var CacheItem $cachedItem */
                    $cachedItem = $this->persistentCache->getItem($key);
                    $cachedItem->set($html);
                    $cachedItem->expiresAfter(\DateInterval::createFromDateString('10 hours'));

                    $this->persistentCache->save($cachedItem);
                } catch (\Throwable $e) {
                    $test = $e;
                }
            }
        }

        echo $html;
        exit;
    }

}
