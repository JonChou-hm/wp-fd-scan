<?php

namespace Builderius\Bundle\BuilderBundle\Condition;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostIdFactory;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostIdFactory;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsBuilderInnerPreviewModeCondition extends AbstractCondition
{
    private BuilderiusTemplateFromPostIdFactory $templateFromPostIdFactory;
    private BuilderiusComponentFromPostIdFactory $componentFromPostIdFactory;
    private BuilderiusRuntimeObjectCache $cache;

    public function setTemplateFromPostIdFactory(
        BuilderiusTemplateFromPostIdFactory $templateFromPostIdFactory
    ): static
    {
        $this->templateFromPostIdFactory = $templateFromPostIdFactory;

        return $this;
    }

    public function setComponentFromPostIdFactory(
        BuilderiusComponentFromPostIdFactory $componentFromPostIdFactory
    ): static
    {
        $this->componentFromPostIdFactory = $componentFromPostIdFactory;

        return $this;
    }

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    protected function getResult(): bool
    {
        if (
            !array_key_exists('builderius_inner_preview', $_GET) ||
            !array_key_exists('entity_id', $_GET) ||
            empty($_GET['entity_id'])
        ) {
            return false;
        }
        $entity = $this->cache->get('builderius_builder_inner_preview_entity');
        if ($entity && $entity->getId() == $_GET['entity_id'] && ($entity instanceof BuilderiusTemplateInterface
                || $entity instanceof BuilderiusComponentInterface) ) {
            return true;
        } else {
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
                update_post_meta(
                    $template->getId(),
                    'recent_applicant_url',
                    $this->getCurrentApplicantUrl()
                );
                $this->cache->set('builderius_builder_inner_preview_entity', $template);
                return true;
            }
            $component = $this->componentFromPostIdFactory->createComponent($_GET['entity_id']);
            if ($component instanceof BuilderiusComponentInterface) {
                update_post_meta(
                    $component->getId(),
                    'recent_applicant_url',
                    $this->getCurrentApplicantUrl()
                );
                $this->cache->set('builderius_builder_inner_preview_entity', $component);
                return true;
            }

            return false;
        }
    }

    private function getCurrentApplicantUrl(): string
    {
        $params = $_GET;
        unset($params['builderius_inner_preview']);
        unset($params['entity_id']);
        unset($params['wrapper_id']);
        $path = explode('?', $_SERVER['REQUEST_URI'])[0];

        return (!empty($_SERVER['HTTPS']) ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . $path . (!empty($params) ? '?' . http_build_query($params) : '');
    }
}