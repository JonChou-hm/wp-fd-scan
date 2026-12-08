<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Template;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use WP_Post;

abstract class AbstractBuilderiusTemplateProvider implements BuilderiusTemplateProviderInterface
{
    protected BuilderiusTemplateFromPostFactory $builderiusTemplateFromPostFactory;

    protected BuilderiusRuntimeObjectCache $cache;

    private ?BuilderiusTemplateProviderInterface $successor = null;

    public function setSuccessor(BuilderiusTemplateProviderInterface $provider): static
    {
        $this->successor = $provider;

        return $this;
    }

    protected function getSuccessor(): ?BuilderiusTemplateProviderInterface
    {
        return $this->successor;
    }

    abstract protected function provideTemplatePost(): ?WP_Post;

    public function provideTemplate(): ?BuilderiusTemplateInterface
    {
        $template = $this->cache->get('builderius_template');
        if (false === $template) {
            $template = null;
            if ($templatePost = $this->provideTemplatePost()) {
                $template = $this->builderiusTemplateFromPostFactory
                    ->createTemplate($templatePost);
            }
            $this->cache->set('builderius_template', $template);
        }

        return $template;
    }

    public function getTemplatePost(): ?WP_Post
    {
        $templatePost = $this->provideTemplatePost();
        if (!$templatePost && $this->getSuccessor()) {
            return $this->successor->getTemplatePost();
        }

        return $templatePost;
    }

    public function getTemplate(): ?BuilderiusTemplateInterface
    {
        $template = $this->provideTemplate();
        if (!$template && $this->getSuccessor()) {
            return $this->successor->getTemplate();
        }

        return $template;
    }
}