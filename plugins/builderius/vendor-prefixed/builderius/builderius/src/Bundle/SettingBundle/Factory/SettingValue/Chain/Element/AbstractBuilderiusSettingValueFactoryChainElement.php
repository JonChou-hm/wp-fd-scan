<?php

namespace Builderius\Bundle\SettingBundle\Factory\SettingValue\Chain\Element;

use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValueInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValuesCollection;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValuesCollectionInterface;
use Exception;

abstract class AbstractBuilderiusSettingValueFactoryChainElement implements BuilderiusSettingValueFactoryInterface
{
    private ?BuilderiusSettingValueFactoryInterface $successor = null;

    public function setSuccessor(BuilderiusSettingValueFactoryInterface $successor): static
    {
        $this->successor = $successor;

        return $this;
    }

    protected function getSuccessor(): ?BuilderiusSettingValueFactoryInterface
    {
        return $this->successor;
    }

    /**
     * @throws Exception
     */
    public function create(array $arguments): ?BuilderiusSettingValueInterface
    {
        if (!isset($arguments[BuilderiusSettingValue::VALUE_FIELD])) {
            throw new Exception('Missing required argument "value" for creating BuilderiusSettingValue');
        }
        if ($this->isApplicable($arguments)) {
            return $this->createValue($arguments);
        }

        return $this->getSuccessor()?->create($arguments);
    }

    /**
     * @throws Exception
     */
    public function createCollection(array $arguments): ?BuilderiusSettingValuesCollectionInterface
    {
        $values = [];
        foreach ($arguments as $data) {
            $settingValue = $this->create($data);
            $values[] = $settingValue;
        }

        return new BuilderiusSettingValuesCollection($values);
    }

    abstract protected function createValue(array $arguments): ?BuilderiusSettingValueInterface;

    abstract protected function isApplicable(array $arguments): bool;
}
