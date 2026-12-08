<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule\DeliverableComponentSubModuleProviderInterface;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateComponentsContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateInteractiveContextContentProvider;
use Builderius\Bundle\TemplateBundle\Provider\DeliverableTemplateSubModule\DeliverableTemplateSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class HasInteractivityCondition extends AbstractCondition
{
    private BuilderiusTemplateProviderInterface $templateProvider;
    private BuilderiusComponentsProviderInterface $componentsProvider;
    private DeliverableTemplateSubModuleProviderInterface $dtsmProvider;
    private DeliverableComponentSubModuleProviderInterface $dcsmProvider;
    private array $previewConditions = [];
    private array $frontendConditions = [];

    public function setTemplateProvider(BuilderiusTemplateProviderInterface $templateProvider): self
    {
        $this->templateProvider = $templateProvider;
        return $this;
    }

    public function setComponentsProvider(BuilderiusComponentsProviderInterface $componentsProvider): self
    {
        $this->componentsProvider = $componentsProvider;
        return $this;
    }

    public function setDtsmProvider(DeliverableTemplateSubModuleProviderInterface $dtsmProvider): self
    {
        $this->dtsmProvider = $dtsmProvider;
        return $this;
    }

    public function setDcsmProvider(DeliverableComponentSubModuleProviderInterface $dcsmProvider): self
    {
        $this->dcsmProvider = $dcsmProvider;
        return $this;
    }

    public function setPreviewConditions(array $previewConditions): self
    {
        $this->previewConditions = $previewConditions;
        return $this;
    }

    public function setFrontendConditions(array $frontendConditions): self
    {
        $this->frontendConditions = $frontendConditions;
        return $this;
    }

    /**
     * @throws \Exception
     */
    protected function getResult(): bool
    {
        if ($this->isPreview()) {
            $template = $this->templateProvider->getTemplate();
            $commit = $template?->getActiveBranch()?->getActiveCommit();

            return $commit && $this->checkInteractivity($commit);
        }

        if ($this->isFrontend()) {
            $dtsm = $this->dtsmProvider->getTemplateSubModule();
            return $dtsm && $this->checkInteractivity($dtsm);
        }

        return false;
    }

    private function isPreview(): bool
    {
        foreach ($this->previewConditions as $previewCondition) {
            if (!$previewCondition->evaluate()) {
                return false;
            }
        }

        return true;
    }

    private function isFrontend(): bool
    {
        foreach ($this->frontendConditions as $frontendCondition) {
            if (!$frontendCondition->evaluate()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Recursively checks the interactivity of a commit or submodule and its components.
     *
     * @param BuilderiusCommitInterface|BuilderiusDeliverableSubModuleInterface $entity
     * @param array $processedComponents
     * @return bool
     * @throws \Exception
     */
    private function checkInteractivity(
        BuilderiusCommitInterface|BuilderiusDeliverableSubModuleInterface $entity,
        array &$processedComponents = []
    ): bool {
        if (!empty($entity->getContent(BuilderiusTemplateInteractiveContextContentProvider::CONTENT_TYPE))) {
            return true;
        }

        $componentsContent = $entity->getContent(BuilderiusTemplateComponentsContentProvider::CONTENT_TYPE);
        if (is_array($componentsContent)) {
            foreach ($componentsContent as $item) {
                if (!in_array($item['name'], $processedComponents, true)) {
                    $processedComponents[] = $item['name'];

                    $subEntity = $this->resolveSubEntity($item['name']);
                    if ($subEntity && $this->checkInteractivity($subEntity, $processedComponents)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Resolves a component or submodule entity by name.
     *
     * @param string $name
     * @return BuilderiusCommitInterface|BuilderiusDeliverableSubModuleInterface|null
     * @throws \Exception
     */
    private function resolveSubEntity(string $name): BuilderiusCommitInterface|BuilderiusDeliverableSubModuleInterface|null
    {
        return $this->componentsProvider->getComponent($name)?->getActiveBranch()?->getActiveCommit()
            ?? $this->dcsmProvider->getComponentSubModule($name);
    }
}
