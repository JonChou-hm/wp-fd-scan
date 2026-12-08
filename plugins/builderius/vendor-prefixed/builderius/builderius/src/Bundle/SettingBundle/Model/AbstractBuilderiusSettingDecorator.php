<?php

namespace Builderius\Bundle\SettingBundle\Model;

abstract class AbstractBuilderiusSettingDecorator implements BuilderiusSettingInterface
{
    public function __construct(protected BuilderiusSettingInterface $setting)
    {
    }

    public function __call($name, $arguments)
    {
        if ($arguments) {
            return call_user_func_array([$this->setting, $name], $arguments);
        } else {
            return call_user_func([$this->setting, $name]);
        }
    }

    public function getName(): string
    {
        return $this->setting->getName();
    }

    public function setName(string $name): static
    {
        $this->setting->setName($name);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->setting->getLabel();
    }

    public function setLabel(string $label): static
    {
        $this->setting->setLabel($label);

        return $this;
    }

    public function getContentType(): string
    {
        return $this->setting->getContentType();
    }

    public function setContentType(string $contentType): static
    {
        $this->setting->setContentType($contentType);

        return $this;
    }

    public function isDynamicDataAllowed(): bool
    {
        return $this->setting->isDynamicDataAllowed();
    }

    public function setDynamicDataAllowed(bool $dynamicData): static
    {
        $this->setting->setDynamicDataAllowed($dynamicData);

        return $this;
    }

    public function getDynamicDataTypes(): array
    {
        return $this->setting->getDynamicDataTypes();
    }

    public function setDynamicDataTypes(array $dynamicDataTypes): static
    {
        $this->setting->setDynamicDataTypes($dynamicDataTypes);

        return $this;
    }

    public function isDisplayLabel(): bool
    {
        return $this->setting->isDisplayLabel();
    }

    public function setDisplayLabel(bool $displayLabel): static
    {
        $this->setting->setDisplayLabel($displayLabel);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getPaths(): array
    {
        return $this->setting->getPaths();
    }

    /**
     * @inheritDoc
     */
    public function setPaths(array $paths): static
    {
        $this->setting->setPaths($paths);

        return $this;
    }

    public function addPath(BuilderiusSettingPathInterface $path): static
    {
        $this->setting->addPath($path);

        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->setting->getSortOrder();
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->setting->setSortOrder($sortOrder);

        return $this;
    }

    public function getSettingComponent(): string
    {
        return $this->setting->getSettingComponent();
    }

    public function setSettingComponent(string $settingComponent): static
    {
        $this->setting->setSettingComponent($settingComponent);

        return $this;
    }

    public function getOptions(): array
    {
        return $this->setting->getOptions();
    }

    public function setOptions(array $options): static
    {
        $this->setting->setOptions($options);

        return $this;
    }

    public function setValues(BuilderiusSettingValuesCollectionInterface $values): static
    {
        $this->setting->setValues($values);

        return $this;
    }

    public function addValues(BuilderiusSettingValuesCollectionInterface $values): static
    {
        $this->setting->addValues($values);

        return $this;
    }

    public function addValue(BuilderiusSettingValueInterface $value, bool $triggerValueCheck = true): static
    {
        $this->setting->addValue($value, $triggerValueCheck);

        return $this;
    }

    public function addDefaultValues(BuilderiusSettingValuesCollectionInterface $values, array $for = []): static
    {
        $this->setting->addDefaultValues($values, $for);

        return $this;
    }

    public function addDefaultValue(BuilderiusSettingValueInterface $value, array $for = []): static
    {
        $this->setting->addDefaultValue($value, $for);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getValues(): array
    {
        return $this->setting->getValues();
    }

    /**
     * @inheritDoc
     */
    public function getDefaultValues(?string $for = null): array
    {
        return $this->setting->getDefaultValues($for);
    }

    public function resetValues(): static
    {
        $this->setting->resetValues();

        return $this;
    }

    public function getValueSchema(): array
    {
        return $this->setting->getValueSchema();
    }

    public function setValueSchema(array $valueSchema): static
    {
        $this->setting->setValueSchema($valueSchema);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getValueExpressions(): array
    {
        return $this->setting->getValueExpressions();
    }

    /**
     * @inheritDoc
     */
    public function setValueExpressions(array $valueExpressions): static
    {
        $this->setting->setValueExpressions($valueExpressions);

        return $this;
    }

    public function addValueExpression(BuilderiusSettingValueExpressionInterface $valueExpression): static
    {
        $this->setting->addValueExpression($valueExpression);

        return $this;
    }

    public function getShowIf(): string
    {
        return $this->setting->getShowIf();
    }

    public function setShowIf(string $showIf): static
    {
        $this->setting->setShowIf($showIf);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFacades(): array
    {
        return $this->setting->getFacades();
    }

    public function addFacade(BuilderiusSettingFacadeInterface $facade): static
    {
        $this->setting->addFacade($facade);

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->setting->getTechnologies();
    }

    public function addTechnology(string $technology): static
    {
        $this->setting->addTechnology($technology);

        return $this;
    }

    public function setTechnologies(array $technologies): static
    {
        $this->setting->setTechnologies($technologies);

        return $this;
    }
}