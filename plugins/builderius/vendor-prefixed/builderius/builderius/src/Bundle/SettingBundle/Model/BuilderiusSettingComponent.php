<?php

namespace Builderius\Bundle\SettingBundle\Model;

use Builderius\Bundle\SettingBundle\Factory\BuilderiusSettingComponentOptionFactory;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusSettingComponent extends ParameterBag implements BuilderiusSettingComponentInterface
{
    const NAME_FIELD = 'name';
    const ACCEPTABLE_OPTIONS_FIELD = 'acceptable_options';

    const ACCEPTABLE_TYPES = ['boolean', 'integer', 'double', 'string', 'array', 'object'];

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);
        
        return $this;
    }

    public function getAcceptableOptions(): array
    {
        return $this->get(self::ACCEPTABLE_OPTIONS_FIELD, []);
    }

    /**
     * @throws \Exception
     */
    public function setAcceptableOptions(array $options): static
    {
        $settingOptions = [];
        foreach ($options as $name => $arguments) {
            if (!in_array($arguments['type'], self::ACCEPTABLE_TYPES)) {
                throw new \Exception(
                    sprintf(
                        'There is not correct option type for "%s" setting. Acceptable types are "%s", but "%s" given',
                        $this->getName(),
                        implode('", "', self::ACCEPTABLE_TYPES),
                        $arguments['type']
                    )
                );
            }
            $arguments['name'] = $name;
            $settingOptions[$name] = BuilderiusSettingComponentOptionFactory::create($arguments);
        }
        $this->set(
            self::ACCEPTABLE_OPTIONS_FIELD,
            array_merge($this->getAcceptableOptions(), $settingOptions)
        );

        return $this;
    }

    /**
     * @throws \Exception
     */
    public function addAcceptableOption(string $name, array $arguments): static
    {
        $arguments['name'] = $name;
        $settingOptions = $this->getAcceptableOptions();
        $settingOptions[$name] = BuilderiusSettingComponentOptionFactory::create($arguments);
        $this->set(self::ACCEPTABLE_OPTIONS_FIELD, $settingOptions);
        
        return $this;
    }
}
