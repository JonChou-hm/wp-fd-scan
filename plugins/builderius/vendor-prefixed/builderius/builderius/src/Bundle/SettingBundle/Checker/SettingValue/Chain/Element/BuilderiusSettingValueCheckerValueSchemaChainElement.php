<?php

namespace Builderius\Bundle\SettingBundle\Checker\SettingValue\Chain\Element;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;
use Builderius\Respect\Validation\Factory;
use Builderius\Respect\Validation\Rules\AbstractComposite;
use Builderius\Respect\Validation\Validatable;
use Builderius\Respect\Validation\Validator as v;

class BuilderiusSettingValueCheckerValueSchemaChainElement extends AbstractBuilderiusSettingValueCheckerChainElement
{
    /**
     * @throws \Exception
     */
    protected function checkValue(
        BuilderiusSettingValueInterface $settingValue,
        BuilderiusSettingInterface $setting
    ): bool
    {
        $value = $settingValue->getValue();
        $valueSchema = $setting->getValueSchema();
        if (isset($valueSchema['root'])) {
            $valueSchema = $valueSchema['root'];
        }

        Factory::setDefaultInstance(
            (new Factory())
                ->withRuleNamespace('Builderius\\Bundle\\SettingBundle\\Validation\\Rule')
                ->withExceptionNamespace('Builderius\\Bundle\\SettingBundle\\Validation\\Exception')
        );
        $this->validateValue($value, $setting->getName(), $valueSchema);

        return true;
    }

    /**
     * @throws \Exception
     */
    private function validateValue (mixed $value, string $settingName, array $valueSchema): void
    {
        if (!is_array($value)) {
            $this->validateScalar($value, $settingName, $valueSchema);
        } else {
            if (!in_array($valueSchema['type'], ['mixed', 'array', 'object'])) {
                throw new \Exception(
                    sprintf(
                        'Setting value is not applicable to schema.
                         Problem found in setting "%s"',
                        $settingName
                    )
                );
            }
            if ($valueSchema['type'] === 'object') {
                $this->validateObject($value, $settingName, $valueSchema);
            } elseif ($valueSchema['type'] === 'array') {
                $this->validateArray($value, $settingName, $valueSchema);
            }
        }
    }

    /**
     * @throws \Exception
     */
    private function validateScalar (mixed $value, string $settingName, array $valueSchema): void
    {
        if (in_array($valueSchema['type'], ['array', 'object'])) {
            throw new \Exception(
                sprintf(
                    'Setting value is not applicable to schema.
                         Problem found in setting "%s"',
                    $settingName
                )
            );
        }
        if (!empty($valueSchema['validators'])) {
            /** @var AbstractComposite $compositeValidator */
            $compositeValidator = v::allOf(v::{$valueSchema['type'] . 'Type'}());
            foreach ($valueSchema['validators'] as $validator) {
                if (!empty($validator['params'])) {
                    /** @var Validatable $attrValidator */
                    $attrValidator = forward_static_call_array(
                        [v::class, $validator['type']],
                        $validator['params']
                    );
                } else {
                    $attrValidator = forward_static_call(
                        [v::class, $validator['type']]
                    );
                }
                if (!empty($validator['message'])) {
                    $attrValidator->setTemplate($validator['message']);
                }
                $compositeValidator->addRule($attrValidator);
            }
            $compositeValidator->assert($value);
        }

    }

    /**
     * @throws \Exception
     */
    private function validateObject (mixed $value, string $settingName, array $valueSchema): void
    {
        if (!empty($valueSchema['validators'])) {
            /** @var AbstractComposite $compositeValidator */
            $compositeValidator = v::allOf(v::objectType());
            foreach ($valueSchema['validators'] as $validator) {
                if (!empty($validator['params'])) {
                    /** @var Validatable $attrValidator */
                    $attrValidator = forward_static_call_array(
                        [v::class, $validator['type']],
                        $validator['params']
                    );
                } else {
                    $attrValidator = forward_static_call(
                        [v::class, $validator['type']]
                    );
                }
                if (!empty($validator['message'])) {
                    $attrValidator->setTemplate($validator['message']);
                }
                $compositeValidator->addRule($attrValidator);
            }
            $compositeValidator->assert($value);
        }
        if (isset($valueSchema['shape'])) {
            $shape = $valueSchema['shape'];
            foreach ($value as $key => $propVal) {
                if ($propVal !== null && isset($shape[$key])) {
                    $this->validateValue($propVal, $settingName, $shape[$key]);
                }
            }
        }
    }

    /**
     * @throws \Exception
     */
    private function validateArray (array $value, string $settingName, array $valueSchema): void
    {
        if (!empty($valueSchema['validators'])) {
            /** @var AbstractComposite $compositeValidator */
            $compositeValidator = v::allOf(v::arrayType());
            foreach ($valueSchema['validators'] as $validator) {
                if (!empty($validator['params'])) {
                    /** @var Validatable $attrValidator */
                    $attrValidator = forward_static_call_array(
                        [v::class, $validator['type']],
                        $validator['params']
                    );
                } else {
                    $attrValidator = forward_static_call(
                        [v::class, $validator['type']]
                    );
                }
                if (!empty($validator['message'])) {
                    $attrValidator->setTemplate($validator['message']);
                }
                $compositeValidator->addRule($attrValidator);
            }
            $compositeValidator->assert($value);
        }
        foreach ($value as $itemVal) {
            if (isset($valueSchema['of']['type'])) {
                $this->validateValue($itemVal, $settingName, $valueSchema['of']);
            }
        }
    }
}
