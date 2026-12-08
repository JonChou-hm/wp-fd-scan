<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

abstract class AbstractBuilderiusSettingFacade extends ParameterBag implements BuilderiusSettingFacadeInterface
{
    const TYPE = null;

    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const PATHS_FIELD = 'paths';
    const SORT_ORDER_FIELD = 'sortOrder';
    const DYNAMIC_DATA_FIELD = 'dynamicData';
    const DYNAMIC_DATA_TYPES_FIELD = 'dynamicDataTypes';
    const SHOW_IF_FIELD = 'showIf';
    const SETTING_COMPONENT_FIELD = 'component';
    const OPTIONS_FIELD = 'options';
    const SETTING_FIELD = 'setting';
    const SETTING_TO_FACADE_CONDITION_EXPRESSION_FIELD = 'settingToFacadeConditionExpression';
    const SETTING_TO_FACADE_EXPRESSION_FIELD = 'settingToFacadeExpression';
    const FACADE_TO_SETTING_CONDITION_EXPRESSION_FIELD = 'facadeToSettingConditionExpression';
    const FACADE_TO_SETTING_EXPRESSION_FIELD = 'facadeToSettingExpression';
    const SETTING_BASE_PATH_FIELD = 'settingBasePath';

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getLabel(): string
    {
        return __($this->get(self::LABEL_FIELD), 'builderius');
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function setPaths(array $paths): static
    {
        $this->set(self::PATHS_FIELD, []);
        foreach ($paths as $path) {
            $this->addPath($path);
        }

        return $this;
    }

    public function addPath(BuilderiusSettingPathInterface $path): static
    {
        $key = sprintf(
            '%s.%s.%s',
            $path->getForm()->getName(),
            $path->getTab()->getName(),
            $path->getCategory()->getName()
        );
        $existingPaths = $this->getPaths();
        $existingPaths[$key] = $path;
        $this->set(self::PATHS_FIELD, $existingPaths);

        return $this;
    }

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    /**
     * @inheritDoc
     */
    public function getPaths(): array
    {
        return $this->get(self::PATHS_FIELD, []);
    }

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);

        return $this;
    }

    public function isDynamicDataAllowed(): bool
    {
        return (bool)$this->get(self::DYNAMIC_DATA_FIELD, false);
    }

    public function setDynamicDataAllowed(bool $dynamicData): static
    {
        $this->set(self::DYNAMIC_DATA_FIELD, $dynamicData);

        return $this;
    }

    public function getDynamicDataTypes(): array
    {
        return $this->get(self::DYNAMIC_DATA_TYPES_FIELD, []);
    }

    public function setDynamicDataTypes(array $dynamicDataTypes): static
    {
        $this->set(self::DYNAMIC_DATA_TYPES_FIELD, $dynamicDataTypes);

        return $this;
    }

    public function getShowIf(): string
    {
        return $this->get(self::SHOW_IF_FIELD, true);
    }

    public function setShowIf(string $showIf): static
    {
        $this->set(self::SHOW_IF_FIELD, $showIf);

        return $this;
    }

    public function getSettingComponent(): string
    {
        return $this->get(self::SETTING_COMPONENT_FIELD);
    }

    public function setSettingComponent(string $settingComponent): static
    {
        $this->set(self::SETTING_COMPONENT_FIELD, $settingComponent);

        return $this;
    }

    public function getOptions(): array
    {
        return $this->get(self::OPTIONS_FIELD, []);
    }

    public function setOptions(array $options): static
    {
        $this->set(self::OPTIONS_FIELD, $options);

        return $this;
    }

    public function getSetting(): BuilderiusSettingInterface
    {
        return $this->get(self::SETTING_FIELD);
    }

    public function setSetting(BuilderiusSettingInterface $setting): static
    {
        $this->set(self::SETTING_FIELD, $setting);

        return $this;
    }

    public function setSettingToFacadeConditionExpression(string $conditionExpression): static
    {
        $this->set(self::SETTING_TO_FACADE_CONDITION_EXPRESSION_FIELD, $conditionExpression);

        return $this;
    }

    public function getSettingToFacadeConditionExpression(): ?string
    {
        return $this->get(self::SETTING_TO_FACADE_CONDITION_EXPRESSION_FIELD);
    }

    public function setSettingToFacadeExpression(string $expression): static
    {
        $this->set(self::SETTING_TO_FACADE_EXPRESSION_FIELD, $expression);

        return $this;
    }

    public function getSettingToFacadeExpression(): ?string
    {
        return $this->get(self::SETTING_TO_FACADE_EXPRESSION_FIELD);
    }

    public function setFacadeToSettingConditionExpression(string $conditionExpression): static
    {
        $this->set(self::FACADE_TO_SETTING_CONDITION_EXPRESSION_FIELD, $conditionExpression);

        return $this;
    }

    public function getFacadeToSettingConditionExpression(): ?string
    {
        return $this->get(self::FACADE_TO_SETTING_CONDITION_EXPRESSION_FIELD);
    }

    public function setFacadeToSettingExpression(string $expression): static
    {
        $this->set(self::FACADE_TO_SETTING_EXPRESSION_FIELD, $expression);

        return $this;
    }

    public function getFacadeToSettingExpression(): ?string
    {
        return $this->get(self::FACADE_TO_SETTING_EXPRESSION_FIELD);
    }

    public function setSettingBasePath(string $expression): static
    {
        $this->set(self::SETTING_BASE_PATH_FIELD, $expression);

        return $this;
    }

    public function getSettingBasePath(): ?string
    {
        return $this->get(self::SETTING_BASE_PATH_FIELD);
    }
}
