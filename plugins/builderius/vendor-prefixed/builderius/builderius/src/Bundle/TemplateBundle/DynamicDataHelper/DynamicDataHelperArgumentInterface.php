<?php

namespace Builderius\Bundle\TemplateBundle\DynamicDataHelper;

use Builderius\Bundle\TemplateBundle\Location\Provider\LocationConditionArgumentsProviderInterface;

interface DynamicDataHelperArgumentInterface
{
    public function getName(): string;

    public function setName(string $name): DynamicDataHelperArgumentInterface;

    public function getType(): string;

    public function setType(string $type): DynamicDataHelperArgumentInterface;

    public function getValue(): mixed;

    public function setValue(mixed $value): DynamicDataHelperArgumentInterface;

    public function getValueList(): ?array;

    public function setValueList(array $valueList): DynamicDataHelperArgumentInterface;

    public function setValueListProvider(
        LocationConditionArgumentsProviderInterface $valueListProvider
    ): DynamicDataHelperArgumentInterface;

    public function getPlaceholder(): string;

    public function setPlaceholder(string $placeholder): DynamicDataHelperArgumentInterface;

    public function isEnum(): bool;

    public function setEnum(bool $enum): DynamicDataHelperArgumentInterface;
}