<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostIdFactory;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostIdFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;
use Builderius\Symfony\Component\Templating\EngineInterface;

class ThemeTemplateChangingForBuilderInnerPreviewHook extends AbstractFilter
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
     * @var BuilderiusRuntimeObjectCache
     */
    private $cache;

    /**
     * @var BuilderiusTemplateFromPostIdFactory
     */
    private $templateFromPostIdFactory;

    /**
     * @var BuilderiusComponentFromPostIdFactory
     */
    private $componentFromPostIdFactory;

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
     * @param BuilderiusRuntimeObjectCache $cache
     * @return $this
     */
    public function setCache(BuilderiusRuntimeObjectCache $cache)
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * @param BuilderiusTemplateFromPostIdFactory $templateFromPostIdFactory
     * @return $this
     */
    public function setTemplateFromPostIdFactory(BuilderiusTemplateFromPostIdFactory $templateFromPostIdFactory)
    {
        $this->templateFromPostIdFactory = $templateFromPostIdFactory;

        return $this;
    }

    /**
     * @param BuilderiusComponentFromPostIdFactory $componentFromPostIdFactory
     * @return $this
     */
    public function setComponentFromPostIdFactory(BuilderiusComponentFromPostIdFactory $componentFromPostIdFactory)
    {
        $this->componentFromPostIdFactory = $componentFromPostIdFactory;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $originalTemplate = $args[0];
        if (isset($_GET['entity_id']) && !empty($_GET['entity_id'])) {
            $entity = $this->cache->get('builderius_builder_inner_preview_entity');
            if ($entity && $entity->getId() == $_GET['entity_id'] && ($entity instanceof BuilderiusTemplateInterface || $entity instanceof BuilderiusComponentInterface)) {
                if (!defined('BUILDERIUS_DEVELOPMENT_MODE') || !BUILDERIUS_DEVELOPMENT_MODE) {
                    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
                }
                if ($entity instanceof BuilderiusTemplateInterface) {
                    if ($entity->getType() !== 'hook') {
                        echo $this->templatingEngine->render($this->templatePath);

                        return null;
                    } else {
                        if ('filter' === $entity->getHookType()) {
                            add_filter(
                                $entity->getHook(),
                                function () {
                                    return '<div id="builderiusBuilder" class="builderiusContent"></div>';
                                },
                                $entity->getSortOrder(),
                                $entity->getHookAcceptedArgs()
                            );
                        } elseif ('action' === $entity->getHookType()) {
                            if ($entity->isClearExistingHooks()) {
                                remove_all_actions($entity->getHook());
                            }
                            add_action(
                                $entity->getHook(),
                                function () {
                                    echo '<div id="builderiusBuilder" class="builderiusContent"></div>';
                                },
                                $entity->getSortOrder(),
                                $entity->getHookAcceptedArgs()
                            );
                        }
                    }
                } elseif ($entity instanceof BuilderiusComponentInterface) {
                    echo $this->templatingEngine->render($this->templatePath);

                    return null;
                }
            } else {
                // Handle case when cache entity doesn't exist - create and cache it
                if (array_key_exists('wrapper_id', $_GET) && !empty($_GET['wrapper_id'])) {
                    $template = $this->templateFromPostIdFactory->createTemplate($_GET['wrapper_id']);
                    if ($template instanceof BuilderiusTemplateInterface) {
                        $this->cache->set('builderius_builder_inner_preview_wrapper', $template);
                    }
                    $component = $this->componentFromPostIdFactory->createComponent($_GET['wrapper_id']);
                    if ($component instanceof BuilderiusComponentInterface) {
                        $this->cache->set('builderius_builder_inner_preview_wrapper', $component);
                    }
                }
                
                $template = $this->templateFromPostIdFactory->createTemplate($_GET['entity_id']);
                if ($template instanceof BuilderiusTemplateInterface) {
                    $this->cache->set('builderius_builder_inner_preview_entity', $template);
                    
                    if (!defined('BUILDERIUS_DEVELOPMENT_MODE') || !BUILDERIUS_DEVELOPMENT_MODE) {
                        error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
                    }
                    
                    if ($template->getType() !== 'hook') {
                        echo $this->templatingEngine->render($this->templatePath);
                        return null;
                    } else {
                        if ('filter' === $template->getHookType()) {
                            add_filter(
                                $template->getHook(),
                                function () {
                                    return '<div id="builderiusBuilder" class="builderiusContent"></div>';
                                },
                                $template->getSortOrder(),
                                $template->getHookAcceptedArgs()
                            );
                        } elseif ('action' === $template->getHookType()) {
                            if ($template->isClearExistingHooks()) {
                                remove_all_actions($template->getHook());
                            }
                            add_action(
                                $template->getHook(),
                                function () {
                                    echo '<div id="builderiusBuilder" class="builderiusContent"></div>';
                                },
                                $template->getSortOrder(),
                                $template->getHookAcceptedArgs()
                            );
                        }
                    }
                } else {
                    $component = $this->componentFromPostIdFactory->createComponent($_GET['entity_id']);
                    if ($component instanceof BuilderiusComponentInterface) {
                        $this->cache->set('builderius_builder_inner_preview_entity', $component);
                        
                        if (!defined('BUILDERIUS_DEVELOPMENT_MODE') || !BUILDERIUS_DEVELOPMENT_MODE) {
                            error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
                        }
                        
                        echo $this->templatingEngine->render($this->templatePath);
                        return null;
                    }
                }
            }
        }

        return $originalTemplate;
    }
}