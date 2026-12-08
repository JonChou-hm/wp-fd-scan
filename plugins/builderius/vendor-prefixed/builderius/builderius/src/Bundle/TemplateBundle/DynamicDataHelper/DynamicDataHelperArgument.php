<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

use Builderius\Bundle\TemplateBundle\Location\Provider\LocationConditionArgumentsProviderInterface;
use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class DynamicDataHelperArgument extends ParameterBag implements DynamicDataHelperArgumentInterface
{
    const NAME_FIELD = 'name';
    const TYPE_FIELD = 'type';
    const VALUE_LIST_FIELD = 'valueList';
    const VALUE_LIST_PROVIDER_FIELD = 'valueListProvider';
    const VALUE_FIELD = 'value';
    const PLACEHOLDER_FIELD = 'placeholder';
    const ENUM_FIELD = 'enum';

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getType(): string
    {
        return $this->get(self::TYPE_FIELD);
    }

    public function setType(string $type): static
    {
        $this->set(self::TYPE_FIELD, $type);

        return $this;
    }

    public function getValue(): mixed
    {
        return $this->get(self::VALUE_FIELD);
    }

    public function setValue(mixed $value): static
    {
        $this->set(self::VALUE_FIELD, $value);

        return $this;
    }

    public function getValueList(): ?array
    {
        $valueList = $this->get(self::VALUE_LIST_FIELD, []);
        if (empty($valueList)) {
            $provider = $this->get(self::VALUE_LIST_PROVIDER_FIELD);
            if($provider) {
                $valueList = $provider->getArguments();
            }
        }

        return $valueList;
    }

    public function setValueList(array $valueList): static
    {
        $this->set(self::VALUE_LIST_FIELD, $valueList);

        return $this;
    }

    public function setValueListProvider(LocationConditionArgumentsProviderInterface $valueListProvider): static
    {
        $this->set(self::VALUE_LIST_PROVIDER_FIELD, $valueListProvider);

        return $this;
    }

    public function getPlaceholder(): string
    {
        return $this->get(self::PLACEHOLDER_FIELD, '');
    }

    public function setPlaceholder(string $placeholder): static
    {
        $this->set(self::PLACEHOLDER_FIELD, $placeholder);

        return $this;
    }

    public function isEnum(): bool
    {
        return (bool)$this->get(self::ENUM_FIELD, false);
    }

    public function setEnum(bool $enum): static
    {
        $this->set(self::ENUM_FIELD, $enum);

        return $this;
    }
}