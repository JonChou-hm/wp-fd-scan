<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Bundle\SettingBundle\Generator\BuilderiusSettingValueKeyGenerator;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

abstract class AbstractBuilderiusSetting extends ParameterBag implements BuilderiusSettingInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';
    const CONTENT_TYPE_FIELD = 'contentType';
    const DISPLAY_LABEL_FIELD = 'displayLabel';
    const DYNAMIC_DATA_FIELD = 'dynamicData';
    const DYNAMIC_DATA_TYPES_FIELD = 'dynamicDataTypes';
    const PATHS_FIELD = 'paths';
    const SORT_ORDER_FIELD = 'sortOrder';
    const SETTING_COMPONENT_FIELD = 'component';
    const OPTIONS_FIELD = 'options';
    const VALUES_FIELD = 'values';
    const DEFAULT_VALUES_FIELD = 'defaultValues';
    const VALUE_SCHEMA_FIELD = 'schema';
    const VALUE_EXPRESSIONS_FIELD = 'valueExpressions';
    const SHOW_IF_FIELD = 'showIf';
    const FACADES_FIELD = 'facades';
    const TECHNOLOGIES_FIELD = 'technologies';
    const ADD_VALUE_TAG = 'builderius_setting_add_value';

    const DEFAULT_SCHEMA = ['type' => 'string'];

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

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

    public function getContentType(): string
    {
        return $this->get(self::CONTENT_TYPE_FIELD);
    }

    public function setContentType(string $contentType): static
    {
        $this->set(self::CONTENT_TYPE_FIELD, $contentType);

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

    public function isDisplayLabel(): bool
    {
        return (bool)$this->get(self::DISPLAY_LABEL_FIELD, true);
    }

    public function setDisplayLabel(bool $displayLabel): static
    {
        $this->set(self::DISPLAY_LABEL_FIELD, $displayLabel);

        return $this;
    }

    public function getPaths(): array
    {
        return $this->get(self::PATHS_FIELD, []);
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

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);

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

    public function setValues(BuilderiusSettingValuesCollectionInterface $values): static
    {
        $this->resetValues();
        $this->addValues($values);

        return $this;
    }

    public function addValues(BuilderiusSettingValuesCollectionInterface $values): static
    {
        foreach ($values->toArray() as $value) {
            $this->addValue($value);
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getValues(): array
    {
        return $this->get(self::VALUES_FIELD, []);
    }

    /**
     * @inheritDoc
     */
    public function getDefaultValues(?string $for = null): array
    {
        $defaultValuesByPaths = $this->get(self::DEFAULT_VALUES_FIELD, []);
        if ($for === null) {
            return $defaultValuesByPaths['all_all'] ?? [];
        } else {
            $defaultValues = $defaultValuesByPaths[$for] ?? [];
            if(isset($defaultValuesByPaths['all_all'])) {
                foreach ($defaultValuesByPaths['all_all'] as $key => $val) {
                    $defaultValues[$key] = $val;
                }
            }
            $forArr = explode('_', $for);
            if(isset($defaultValuesByPaths[sprintf('%s_all', $forArr[0])])) {
                foreach ($defaultValuesByPaths[sprintf('%s_all', $forArr[0])] as $key => $val) {
                    $defaultValues[$key] = $val;
                }
            }
            if(isset($defaultValuesByPaths[sprintf('all_%s', $forArr[1])])) {
                foreach ($defaultValuesByPaths[sprintf('all_%s', $forArr[1])] as $key => $val) {
                    $defaultValues[$key] = $val;
                }
            }

            return $defaultValues;
        }
    }

    public function resetValues(): static
    {
        $this->set(self::VALUES_FIELD, []);

        return $this;
    }

    public function addValue(BuilderiusSettingValueInterface $value, bool $triggerValueCheck = true): static
    {
        if ($triggerValueCheck) {
            apply_filters(self::ADD_VALUE_TAG, $value, $this);
        }
        $vv = $value->getValue();
        $schema = $this->getValueSchema();
        if (isset($schema['type'])) {
            if (
                $schema['type'] === 'object' &&
                isset($schema['shape']) &&
                is_array($schema['shape'])
            ) {
                foreach (array_keys($schema['shape']) as $subParam) {
                    if (!isset($vv[$subParam])) {
                        $vv[$subParam] = null;
                    }
                }
            } elseif (
                $schema['type'] === 'array' &&
                is_array($vv) &&
                isset($schema['of']) &&
                isset($schema['of']['type']) &&
                $schema['of']['type'] = 'object' &&
                    isset($schema['of']['shape']) &&
                    is_array($schema['of']['shape'])
            ) {
                foreach ($vv as $k => $item) {
                    foreach (array_keys($schema['of']['shape']) as $subParam) {
                        if (!isset($vv[$k][$subParam])) {
                            $vv[$k][$subParam] = null;
                        }
                    }
                }
            }
        } else {
            #TODO: delete after version 1.0.0
            foreach (array_keys($schema) as $param) {
                if (!isset($vv[$param])) {
                    $vv[$param] = null;
                } elseif (
                    $schema[$param]['type'] === 'array' && is_array($vv[$param]) && isset($schema[$param]['of']) &&
                    isset($schema[$param]['of']['type']) && $schema[$param]['of']['type'] = 'object' &&
                        isset($schema[$param]['of']['shape']) && is_array($schema[$param]['of']['shape'])
                ) {
                    foreach ($vv[$param] as $k => $item) {
                        foreach (array_keys($schema[$param]['of']['shape']) as $subParam) {
                            if (!isset($vv[$param][$k][$subParam])) {
                                $vv[$param][$k][$subParam] = null;
                            }
                        }
                    }
                }
            }
        }
        $value->setValue($vv);
        $key = BuilderiusSettingValueKeyGenerator::generate($value);
        $values = $this->get(self::VALUES_FIELD, []);
        $values[$key] = $value;
        $this->set(self::VALUES_FIELD, $values);

        return $this;
    }

    public function addDefaultValues(BuilderiusSettingValuesCollectionInterface $values, $for = []): static
    {
        foreach ($values->toArray() as $value) {
            $this->addDefaultValue($value, $for);
        }

        return $this;
    }

    public function addDefaultValue(BuilderiusSettingValueInterface $value, array $for = []): static
    {
        apply_filters(self::ADD_VALUE_TAG, $value, $this);
        $vv = $value->getValue();
        //$schema = $this->getValueSchema();
        /*foreach (array_keys($schema) as $param) {
            if (!isset($vv[$param])) {
                $vv[$param] = null;
            }
        }*/
        $value->setValue($vv);
        $key = BuilderiusSettingValueKeyGenerator::generate($value);
        $defaultValues = $this->get(self::DEFAULT_VALUES_FIELD, []);
        if (empty($for)) {
            $defaultValues['all_all'][$key] = $value;
        } else {
            foreach ($for as $f) {
                $defaultValues[$f][$key] = $value;
            }
        }

        $this->set(self::DEFAULT_VALUES_FIELD, $defaultValues);

        return $this;
    }

    public function getValueSchema(): array
    {
        $schema = $this->get(self::VALUE_SCHEMA_FIELD);
        if (!$schema) {
            $schema = self::DEFAULT_SCHEMA;
        }

        return $schema;
    }

    public function setValueSchema(array $valueSchema): static
    {
        $this->set(self::VALUE_SCHEMA_FIELD, $valueSchema);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getValueExpressions(): array
    {
        return $this->get(self::VALUE_EXPRESSIONS_FIELD, []);
    }

    /**
     * @inheritDoc
     */
    public function setValueExpressions(array $valueExpressions): static
    {
        $this->set(self::VALUE_EXPRESSIONS_FIELD, $valueExpressions);

        return $this;
    }

    public function addValueExpression(BuilderiusSettingValueExpressionInterface $valueExpression): static
    {
        $valueExpressions = $this->getValueExpressions();
        $valueExpressions[] = $valueExpression;
        $this->set(self::VALUE_EXPRESSIONS_FIELD, $valueExpressions);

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

    /**
     * @inheritDoc
     */
    public function getFacades(): array
    {
        return $this->get(self::FACADES_FIELD, []);
    }

    public function addFacade(BuilderiusSettingFacadeInterface $facade): static
    {
        $facade->setSetting($this);
        $facades = $this->getFacades();
        $facades[$facade->getName()] = $facade;
        $this->set(self::FACADES_FIELD, $facades);

        return $this;
    }

    public function getTechnologies(): array
    {
        return $this->get(self::TECHNOLOGIES_FIELD, ['html']);
    }

    public function setTechnologies(array $technologies): static
    {
        $this->set(self::TECHNOLOGIES_FIELD, $technologies);

        return $this;
    }

    public function addTechnology(string $technology): static
    {
        $technologies = $this->getTechnologies();
        if (!in_array($technology, $technologies)) {
            $technologies[] = $technology;
            $this->set(self::TECHNOLOGIES_FIELD, $technologies);
        }

        return $this;
    }
}
